<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Services\AuditLogger;
use App\Support\SpreadsheetFormula;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MemberExportController extends Controller
{
    public function __invoke(Request $request, AuditLogger $audit): StreamedResponse
    {
        abort_unless($request->user()?->can('members.export'), 403);

        $ids = array_values(array_filter(array_map('intval', (array) $request->session()->pull('member_export_ids', []))));
        abort_if($ids === [], 404);

        $members = Member::query()
            ->with('assignments.membershipRenewal')
            ->whereIn('id', $ids)
            ->orderBy('membership_number')
            ->get();

        $audit->record($request->user(), 'members.exported', null, [
            'count' => $members->count(),
            'member_ids' => $members->modelKeys(),
        ]);

        $headers = [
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
            'lifecycle',
            'renewal_eligibility',
            'coverage',
            'account',
        ];

        return response()->streamDownload(function () use ($members, $headers): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $headers);

            foreach ($members as $member) {
                fputcsv($handle, array_map(
                    fn (mixed $value): string => SpreadsheetFormula::escape($value),
                    [
                        $member->membership_number,
                        $member->name,
                        $member->date_of_birth?->toDateString(),
                        $member->email,
                        $member->telephone,
                        $member->address_line_1,
                        $member->address_line_2,
                        $member->locality,
                        $member->region,
                        $member->postal_code,
                        $member->country,
                        $member->emergency_contact_name,
                        $member->emergency_contact_relationship,
                        $member->emergency_contact_telephone,
                        $member->lifecycle,
                        $member->renewal_eligibility,
                        $member->coverageLabel(),
                        $member->user_id ? 'linked' : 'unlinked',
                    ],
                ));
            }

            fclose($handle);
        }, 'members-'.now()->format('Y-m-d').'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
