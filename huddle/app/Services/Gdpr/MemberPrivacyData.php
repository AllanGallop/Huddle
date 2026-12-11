<?php

namespace App\Services\Gdpr;

use App\Models\Member;
use App\Models\User;
use App\Services\UserDataExportService;

class MemberPrivacyData
{
    public function __construct(private UserDataExportService $users) {}

    /**
     * @return array<string, mixed>
     */
    public function forMember(Member $member, bool $includeLinkedUser = true): array
    {
        $member->load([
            'assignments.membershipRenewal',
            'renewals.period',
            'renewals.acknowledgements',
            'communicationPreferences',
            'payments.adjustments',
            'user',
        ]);

        $payload = [
            'member' => [
                'membership_number' => $member->membership_number,
                'name' => $member->name,
                'date_of_birth' => $member->date_of_birth?->toDateString(),
                'email' => $member->email,
                'telephone' => $member->telephone,
                'address' => [
                    'line_1' => $member->address_line_1,
                    'line_2' => $member->address_line_2,
                    'locality' => $member->locality,
                    'region' => $member->region,
                    'postal_code' => $member->postal_code,
                    'country' => $member->country,
                ],
                'emergency_contact' => [
                    'name' => $member->emergency_contact_name,
                    'relationship' => $member->emergency_contact_relationship,
                    'telephone' => $member->emergency_contact_telephone,
                ],
                'joined_on' => $member->joined_on?->toDateString(),
                'lifecycle' => $member->lifecycle,
                'renewal_eligibility' => $member->renewal_eligibility,
                'renewal_restriction_reason' => $member->renewal_restriction_reason,
                'details_confirmed_at' => $member->details_confirmed_at?->toIso8601String(),
                'import_source' => $member->import_source,
                'imported_at' => $member->imported_at?->toIso8601String(),
            ],
            'coverage' => $member->assignments->map(fn ($assignment) => [
                'period' => $assignment->membershipRenewal?->name,
                'start_date' => $assignment->membershipRenewal?->start_date?->toDateString(),
                'end_date' => $assignment->membershipRenewal?->end_date?->toDateString(),
            ])->values()->all(),
            'renewals' => $member->renewals->map(fn ($renewal) => [
                'period' => $renewal->period?->name,
                'state' => $renewal->state,
                'method' => $renewal->method,
                'details_confirmed_at' => $renewal->details_confirmed_at?->toIso8601String(),
                'completed_at' => $renewal->completed_at?->toIso8601String(),
                'donation_minor' => $renewal->donation_minor,
                'acknowledgements' => $renewal->acknowledgements->map(fn ($acknowledgement) => [
                    'document_key' => $acknowledgement->document_key,
                    'document_version' => $acknowledgement->document_version,
                    'acknowledged_at' => $acknowledgement->acknowledged_at?->toIso8601String(),
                    'method' => $acknowledgement->method,
                ])->values()->all(),
            ])->values()->all(),
            'communication_preferences' => $member->communicationPreferences->map(fn ($preference) => [
                'purpose' => $preference->purpose,
                'granted' => $preference->granted,
                'version' => $preference->version,
                'granted_at' => $preference->granted_at?->toIso8601String(),
                'withdrawn_at' => $preference->withdrawn_at?->toIso8601String(),
            ])->values()->all(),
            'payments' => $member->payments->map(fn ($payment) => [
                'kind' => $payment->kind,
                'method' => $payment->method,
                'amount_minor' => $payment->amount_minor,
                'currency' => $payment->currency,
                'status' => $payment->status,
                'reference' => $payment->reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'adjustments' => $payment->adjustments->map(fn ($adjustment) => [
                    'amount_minor' => $adjustment->amount_minor,
                    'reason' => $adjustment->reason,
                ])->values()->all(),
            ])->values()->all(),
        ];

        if ($includeLinkedUser && $member->user instanceof User) {
            $payload['linked_account'] = $this->users->export($member->user);
        }

        return $payload;
    }

    /**
     * Sources a generated package can and cannot claim to cover.
     *
     * @return array{included: list<string>, not_included: list<string>}
     */
    public function manifest(): array
    {
        return [
            'included' => [
                'member',
                'coverage',
                'renewals',
                'acknowledgements',
                'communication_preferences',
                'payments',
                'linked_account_profile_and_activity',
            ],
            'not_included' => [
                'database_backups',
                'server_and_mail_logs',
                'sumup_cardholder_data',
                'email_mailboxes',
                'paper_records',
            ],
        ];
    }
}
