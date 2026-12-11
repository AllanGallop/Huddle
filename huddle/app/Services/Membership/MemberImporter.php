<?php

namespace App\Services\Membership;

use App\Models\Member;
use App\Models\MemberImport;
use App\Models\MembershipRenewal;
use App\Models\User;
use App\Services\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class MemberImporter
{
    public const FIELDS = [
        'membership_number',
        'name',
        'date_of_birth',
        'email',
        'telephone',
        'address_line_1',
        'address_line_2',
        'locality',
        'region',
        'postal_code',
        'country',
        'emergency_contact_name',
        'emergency_contact_relationship',
        'emergency_contact_telephone',
        'joined_on',
        'lifecycle',
        'period_name',
    ];

    public function __construct(
        private MemberRegistrar $members,
        private MembershipAssignmentService $assignments,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{headers: list<string>, preview: list<array<string, mixed>>, errors: list<string>}
     */
    public function preview(MemberImport $import): array
    {
        $parsed = $this->parse($import);
        $import->summary = [
            'headers' => $parsed['headers'],
            'preview' => $parsed['rows'],
            'errors' => $parsed['file_errors'],
        ];
        $import->status = 'previewed';
        $import->save();

        return [
            'headers' => $parsed['headers'],
            'preview' => $parsed['rows'],
            'errors' => $parsed['file_errors'],
        ];
    }

    /**
     * @return array{created: int, updated: int, skipped: int, assigned: int, rows: list<array<string, mixed>>}
     */
    public function confirm(MemberImport $import, User $actor): array
    {
        $parsed = $this->parse($import);
        $result = [
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
            'assigned' => 0,
            'rows' => [],
        ];

        $usersBefore = User::query()->count();

        foreach ($parsed['rows'] as $row) {
            if ($row['errors'] !== []) {
                $result['skipped']++;
                $result['rows'][] = $row;

                continue;
            }

            DB::transaction(function () use ($row, $import, $actor, &$result): void {
                $values = $row['values'];
                $member = Member::query()
                    ->where('membership_number', $values['membership_number'])
                    ->lockForUpdate()
                    ->first();

                $contact = array_intersect_key($values, array_flip(Member::CONTACT_FIELDS));

                if ($member === null) {
                    $member = $this->members->create($contact, [
                        'membership_number' => $values['membership_number'],
                        'lifecycle' => $values['lifecycle'] ?? Member::LIFECYCLE_CURRENT,
                        'import_source' => $import->original_filename,
                        'imported_at' => now(),
                    ], $actor);
                    $result['created']++;
                } else {
                    $this->members->updateContact($member, $contact, $actor, (bool) $import->overwrite_blanks);

                    if (filled($values['lifecycle'] ?? null)) {
                        $member->forceFill(['lifecycle' => $values['lifecycle']])->save();
                    }

                    $member->forceFill([
                        'import_source' => $import->original_filename,
                        'imported_at' => now(),
                    ])->save();
                    $result['updated']++;
                }

                if (filled($values['period_name'] ?? null)) {
                    $period = MembershipRenewal::query()
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($values['period_name'])])
                        ->first();

                    if ($period !== null) {
                        $this->assignments->assign($member, $period);
                        $result['assigned']++;
                    }
                }

                $result['rows'][] = [
                    'line' => $row['line'],
                    'membership_number' => $member->membership_number,
                    'errors' => [],
                    'warnings' => $row['warnings'],
                ];
            });
        }

        if (User::query()->count() !== $usersBefore) {
            throw new RuntimeException('Import must not create accounts.');
        }

        if (filled($import->stored_path)) {
            Storage::disk('local')->delete($import->stored_path);
        }

        $import->forceFill([
            'status' => 'confirmed',
            'stored_path' => null,
            'summary' => $result,
        ])->save();

        $this->audit->record($actor, 'members.imported', $import, [
            'created' => $result['created'],
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ]);

        return $result;
    }

    /**
     * @return array{headers: list<string>, rows: list<array<string, mixed>>, file_errors: list<string>}
     */
    public function parse(MemberImport $import): array
    {
        $fileErrors = [];
        $path = $import->stored_path;

        if ($path === null || ! Storage::disk('local')->exists($path)) {
            return ['headers' => [], 'rows' => [], 'file_errors' => [__('The uploaded file is no longer available.')]];
        }

        $contents = Storage::disk('local')->get($path);
        if (str_contains($contents, "\0")) {
            return ['headers' => [], 'rows' => [], 'file_errors' => [__('The file is not a valid CSV.')]];
        }

        $contents = preg_replace('/^\xEF\xBB\xBF/', '', $contents) ?? $contents;
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $contents);
        rewind($handle);

        $headerRow = fgetcsv($handle);
        if ($headerRow === false) {
            fclose($handle);

            return ['headers' => [], 'rows' => [], 'file_errors' => [__('The file has no header row.')]];
        }

        $headers = array_map(fn (mixed $header): string => $this->normaliseHeader((string) $header), $headerRow);
        $map = $import->column_map ?: $this->automaticMap($headers);
        $maxRows = (int) config('membership.import_max_rows', 2000);
        $rows = [];
        $line = 1;
        $seenNumbers = [];

        while (($data = fgetcsv($handle)) !== false) {
            $line++;

            if ($this->isBlank($data)) {
                continue;
            }

            if (count($rows) >= $maxRows) {
                $fileErrors[] = __('The file exceeds the row limit of :count.', ['count' => $maxRows]);
                break;
            }

            $record = $this->mapRow($headers, $data, $map);
            $errors = [];
            $warnings = [];

            if (! filled($record['membership_number'] ?? null)) {
                $errors[] = __('A membership number is required.');
            } else {
                $number = trim((string) $record['membership_number']);
                $record['membership_number'] = $number;

                if (isset($seenNumbers[$number])) {
                    $errors[] = __('This membership number is repeated in the file.');
                }

                $seenNumbers[$number] = true;

                $sameNumber = Member::query()->where('membership_number', $number)->count();
                if ($sameNumber > 1) {
                    $errors[] = __('This membership number matches more than one existing record.');
                }
            }

            foreach (['date_of_birth', 'joined_on'] as $dateField) {
                if (! filled($record[$dateField] ?? null)) {
                    $record[$dateField] = null;

                    continue;
                }

                $parsed = $this->parseDate((string) $record[$dateField], $import->date_format);
                if ($parsed === null) {
                    $errors[] = __('":field" is not a valid date.', ['field' => $dateField]);
                    $record[$dateField] = null;
                } else {
                    $record[$dateField] = $parsed;
                }
            }

            if (filled($record['lifecycle'] ?? null) && ! in_array($record['lifecycle'], Member::LIFECYCLES, true)) {
                $errors[] = __('Lifecycle must be one of: :values.', ['values' => implode(', ', Member::LIFECYCLES)]);
            }

            if (filled($record['email'] ?? null)) {
                $email = mb_strtolower(trim((string) $record['email']));
                $record['email'] = $email;
                $sharedInFile = collect($rows)->contains(
                    fn (array $existing): bool => ($existing['values']['email'] ?? null) === $email
                        && ($existing['values']['membership_number'] ?? null) !== ($record['membership_number'] ?? null),
                );
                $sharedStored = Member::query()
                    ->whereRaw('LOWER(email) = ?', [$email])
                    ->when(
                        filled($record['membership_number'] ?? null),
                        fn ($query) => $query->where('membership_number', '!=', $record['membership_number']),
                    )
                    ->exists();

                if ($sharedInFile || $sharedStored) {
                    $warnings[] = __('This email address is shared with another membership. The records will not be merged.');
                }
            }

            if (filled($record['period_name'] ?? null)) {
                $periodExists = MembershipRenewal::query()
                    ->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $record['period_name'])])
                    ->exists();

                if (! $periodExists) {
                    $errors[] = __('The membership period ":name" does not exist.', ['name' => $record['period_name']]);
                }
            }

            if (! filled($record['membership_number'] ?? null) && filled($record['name'] ?? null)) {
                $warnings[] = __('Rows are never matched on name, date of birth, or email alone.');
            }

            $rows[] = [
                'line' => $line,
                'values' => $record,
                'errors' => $errors,
                'warnings' => $warnings,
            ];
        }

        fclose($handle);

        return [
            'headers' => $headers,
            'rows' => $rows,
            'file_errors' => $fileErrors,
        ];
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    public function automaticMap(array $headers): array
    {
        $map = [];

        foreach (self::FIELDS as $field) {
            if (in_array($field, $headers, true)) {
                $map[$field] = $field;
            }
        }

        return $map;
    }

    public function normaliseHeader(string $header): string
    {
        $header = trim(preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header);
        $header = mb_strtolower($header);
        $header = str_replace([' ', '-'], '_', $header);

        return preg_replace('/_+/', '_', $header) ?? $header;
    }

    /**
     * @param  list<string|null>  $data
     */
    private function isBlank(array $data): bool
    {
        foreach ($data as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<string|null>  $data
     * @param  array<string, string>  $map
     * @return array<string, string|null>
     */
    private function mapRow(array $headers, array $data, array $map): array
    {
        $byHeader = [];

        foreach ($headers as $index => $header) {
            $byHeader[$header] = isset($data[$index]) ? trim((string) $data[$index]) : '';
        }

        $record = [];

        foreach (self::FIELDS as $field) {
            $header = $map[$field] ?? null;
            $record[$field] = $header !== null ? ($byHeader[$header] ?? null) : null;
            if ($record[$field] === '') {
                $record[$field] = null;
            }
        }

        return $record;
    }

    private function parseDate(string $value, string $format): ?string
    {
        $value = trim($value);

        try {
            $date = Carbon::createFromFormat($format, $value);
        } catch (\Throwable) {
            return null;
        }

        if ($date === false) {
            return null;
        }

        $errors = Carbon::getLastErrors();
        if (is_array($errors) && (($errors['warning_count'] ?? 0) > 0 || ($errors['error_count'] ?? 0) > 0)) {
            return null;
        }

        return $date->toDateString();
    }
}
