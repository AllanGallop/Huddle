<?php

namespace App\Services\Gdpr;

use App\Models\Member;
use App\Models\PrivacyExport;
use App\Models\PrivacyRequest;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Storage;

class PrivacyPackageService
{
    public function __construct(
        private MemberPrivacyData $data,
        private AuditLogger $audit,
    ) {}

    public function prepare(Member $member, User $actor, ?PrivacyRequest $request = null): PrivacyExport
    {
        $payload = [
            'notice' => 'This is a review package. It is not a complete response to a privacy request until a person has reviewed it.',
            'manifest' => $this->data->manifest(),
            'data' => $this->data->forMember($member),
        ];

        $path = 'privacy-exports/'.now()->format('YmdHis').'-'.$member->id.'.json';
        Storage::disk('local')->put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $export = PrivacyExport::query()->create([
            'privacy_request_id' => $request?->id,
            'member_id' => $member->id,
            'user_id' => $member->user_id,
            'stored_path' => $path,
            'manifest' => $this->data->manifest(),
            'expires_at' => now()->addDays((int) config('gdpr.export_retention_days', 30)),
        ]);

        $this->audit->record($actor, 'privacy.package_prepared', $export, [
            'member_id' => $member->id,
            'request_id' => $request?->id,
        ]);

        return $export;
    }

    /**
     * @param  list<string>  $redactions
     */
    public function review(PrivacyExport $export, User $actor, array $redactions = []): PrivacyExport
    {
        $export->forceFill([
            'reviewed_by' => $actor->id,
            'reviewed_at' => now(),
            'redactions' => $redactions,
        ])->save();

        $this->audit->record($actor, 'privacy.package_reviewed', $export, [
            'redactions' => $redactions,
        ]);

        return $export;
    }
}
