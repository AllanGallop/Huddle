<?php

namespace App\Livewire\Admin\Gdpr;

use App\Models\AuditEvent;
use App\Models\Member;
use App\Models\PrivacyExport;
use App\Models\PrivacyRequest;
use App\Models\PrivacyRetentionRule;
use App\Models\User;
use App\Services\Gdpr\MemberErasureService;
use App\Services\Gdpr\PrivacyPackageService;
use App\Services\Gdpr\RetentionReviewer;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Privacy')]
class Index extends Component
{
    public string $section = 'quality';

    public string $request_type = 'access';

    public ?int $request_member_id = null;

    public ?int $request_user_id = null;

    public string $received_on = '';

    public string $verification_status = 'unverified';

    public ?int $owner_user_id = null;

    public string $due_adjustment_reason = '';

    public string $request_status = PrivacyRequest::OPEN;

    public string $rule_category = 'members';

    public string $rule_clock = 'created_at';

    public int $rule_days = 365;

    public ?int $erasure_member_id = null;

    public bool $erase_account = false;

    public string $erasure_justification = '';

    public bool $erasure_confirmed = false;

    /** @var array<string, mixed>|null */
    public ?array $erasurePreview = null;

    public string $hold_reason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('gdpr.manage'), 403);
        $this->received_on = now()->toDateString();
    }

    public function saveRequest(): void
    {
        $validated = $this->validate([
            'request_type' => ['required', Rule::in(PrivacyRequest::TYPES)],
            'request_member_id' => ['nullable', 'exists:members,id'],
            'request_user_id' => ['nullable', 'exists:users,id'],
            'received_on' => ['required', 'date'],
            'verification_status' => ['required', Rule::in(['unverified', 'verified', 'failed'])],
            'owner_user_id' => ['nullable', 'exists:users,id'],
            'due_adjustment_reason' => ['nullable', 'string', 'max:1000'],
            'request_status' => ['required', Rule::in([
                PrivacyRequest::OPEN,
                PrivacyRequest::IN_PROGRESS,
                PrivacyRequest::COMPLETED,
                PrivacyRequest::REJECTED,
            ])],
        ]);

        $due = Carbon::parse($validated['received_on'])->addDays((int) config('gdpr.request_due_days', 30));

        $request = PrivacyRequest::query()->create([
            'type' => $validated['request_type'],
            'member_id' => $validated['request_member_id'],
            'user_id' => $validated['request_user_id'],
            'received_on' => $validated['received_on'],
            'verification_status' => $validated['verification_status'],
            'owner_user_id' => $validated['owner_user_id'],
            'due_on' => $due->toDateString(),
            'due_adjustment_reason' => $validated['due_adjustment_reason'] ?: null,
            'status' => $validated['request_status'],
            'completed_on' => $validated['request_status'] === PrivacyRequest::COMPLETED ? now()->toDateString() : null,
        ]);

        $request->events()->create([
            'actor_user_id' => auth()->id(),
            'event' => 'recorded',
            'note' => $validated['due_adjustment_reason'] ?: null,
        ]);

        session()->flash('status', __('Privacy request recorded. The due date is :date.', ['date' => $due->toFormattedDateString()]));
    }

    public function preparePackage(int $memberId, PrivacyPackageService $packages): void
    {
        $member = Member::query()->findOrFail($memberId);
        $packages->prepare($member, auth()->user());
        session()->flash('status', __('A private review package was prepared. It is not a complete response until someone reviews it.'));
    }

    public function reviewPackage(int $exportId, PrivacyPackageService $packages): void
    {
        $export = PrivacyExport::query()->findOrFail($exportId);
        $packages->review($export, auth()->user(), []);
        session()->flash('status', __('Package marked as reviewed. It can now be downloaded by an authorised person.'));
    }

    public function saveRule(): void
    {
        $this->validate([
            'rule_category' => ['required', 'string', 'max:100'],
            'rule_clock' => ['required', Rule::in(['created_at', 'imported_at', 'details_confirmed_at'])],
            'rule_days' => ['required', 'integer', 'min:1'],
        ]);

        PrivacyRetentionRule::query()->create([
            'category' => $this->rule_category,
            'clock_event' => $this->rule_clock,
            'days' => $this->rule_days,
            'enabled' => false,
        ]);

        session()->flash('status', __('Retention rule saved. It stays inactive until it is approved.'));
    }

    public function approveRule(int $ruleId): void
    {
        abort_unless(auth()->user()?->can('gdpr.retention'), 403);
        $rule = PrivacyRetentionRule::query()->findOrFail($ruleId);
        $rule->forceFill([
            'enabled' => true,
            'approved_by' => auth()->id(),
            'approved_at' => now(),
        ])->save();
        session()->flash('status', __('Retention rule approved. It only fills the review queue.'));
    }

    public function holdMember(int $memberId, RetentionReviewer $retention): void
    {
        $this->validate(['hold_reason' => ['required', 'string', 'max:255']]);
        $retention->hold(Member::query()->findOrFail($memberId), $this->hold_reason, auth()->user());
        session()->flash('status', __('Retention hold recorded.'));
    }

    public function decide(int $memberId, string $decision, RetentionReviewer $retention): void
    {
        abort_unless(auth()->user()?->can('gdpr.retention'), 403);
        $rule = PrivacyRetentionRule::query()->where('enabled', true)->whereNotNull('approved_at')->firstOrFail();
        $retention->decide($rule, Member::query()->findOrFail($memberId), $decision, 'Recorded by an administrator.', auth()->user());
        session()->flash('status', __('Retention decision recorded. Nothing was deleted automatically.'));
    }

    public function previewErasure(MemberErasureService $erasure): void
    {
        $this->validate(['erasure_member_id' => ['required', 'exists:members,id']]);
        $this->erasurePreview = $erasure->preview(Member::query()->findOrFail($this->erasure_member_id), $this->erase_account);
    }

    public function confirmErasure(MemberErasureService $erasure): void
    {
        abort_unless(auth()->user()?->can('gdpr.retention'), 403);
        $this->validate([
            'erasure_member_id' => ['required', 'exists:members,id'],
            'erasure_justification' => ['required', 'string', 'max:1000'],
            'erasure_confirmed' => ['accepted'],
        ]);

        $erasure->erase(
            Member::query()->findOrFail($this->erasure_member_id),
            auth()->user(),
            $this->erasure_justification,
            $this->erase_account,
        );
        $this->erasurePreview = null;
        $this->erasure_confirmed = false;
        session()->flash('status', __('Erasure completed. Personal details were removed and an erasure marker was stored.'));
    }

    public function render(RetentionReviewer $retention)
    {
        $missing = Member::query()
            ->where(function ($query): void {
                foreach (config('membership.required_fields', []) as $field) {
                    $query->orWhereNull($field)->orWhere($field, '');
                }
            })
            ->count();

        return view('livewire.admin.gdpr.index', [
            'missingCount' => $missing,
            'duplicateCount' => Member::query()
                ->whereNotNull('date_of_birth')
                ->select('name', 'date_of_birth')
                ->groupBy('name', 'date_of_birth')
                ->havingRaw('COUNT(*) > 1')
                ->get()
                ->count(),
            'unconfirmedCount' => Member::query()->whereNull('details_confirmed_at')->whereNull('erased_at')->count(),
            'importedCount' => Member::query()->whereNotNull('import_source')->whereNull('details_confirmed_at')->count(),
            'requests' => PrivacyRequest::query()->with(['member', 'owner'])->latest()->limit(50)->get(),
            'rules' => PrivacyRetentionRule::query()->latest()->get(),
            'due' => $retention->preview(),
            'exports' => PrivacyExport::query()->latest()->limit(20)->get(),
            'audit' => AuditEvent::query()->latest('id')->limit(50)->get(),
            'members' => Member::query()->orderBy('name')->limit(200)->get(['id', 'name', 'membership_number']),
            'users' => User::query()->orderBy('name')->limit(200)->get(['id', 'name']),
        ]);
    }
}
