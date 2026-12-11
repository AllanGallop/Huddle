<?php

namespace App\Livewire\Admin\Members;

use App\Models\Member;
use App\Services\Membership\MemberRegistrar;
use App\Services\Membership\MembershipRate;
use App\Services\Membership\RenewalService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Membership register')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $coverage = '';

    #[Url]
    public string $lifecycle = '';

    #[Url]
    public string $eligibility = '';

    #[Url]
    public string $account = '';

    /** @var array<int> */
    public array $selected = [];

    public bool $showModal = false;

    public string $name = '';

    public string $email = '';

    public string $telephone = '';

    public string $date_of_birth = '';

    public string $address_line_1 = '';

    public string $locality = '';

    public string $postal_code = '';

    public string $paid_method = 'cash';

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('members.manage'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function members()
    {
        $today = now()->toDateString();

        return Member::query()
            ->with(['user', 'assignments.membershipRenewal', 'renewals.payments'])
            ->when($this->search !== '', function (Builder $query): void {
                $like = '%'.trim($this->search).'%';
                $query->where(function (Builder $inner) use ($like): void {
                    $inner->where('name', 'like', $like)
                        ->orWhere('membership_number', 'like', $like)
                        ->orWhere('email', 'like', $like);
                });
            })
            ->when($this->lifecycle !== '', fn (Builder $query) => $query->where('lifecycle', $this->lifecycle))
            ->when($this->eligibility !== '', fn (Builder $query) => $query->where('renewal_eligibility', $this->eligibility))
            ->when($this->account === 'linked', fn (Builder $query) => $query->whereNotNull('user_id'))
            ->when($this->account === 'unlinked', fn (Builder $query) => $query->whereNull('user_id'))
            ->when($this->coverage === 'current', function (Builder $query) use ($today): void {
                $query->where('lifecycle', Member::LIFECYCLE_CURRENT)
                    ->whereHas('assignments.membershipRenewal', function (Builder $period) use ($today): void {
                        $period->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today);
                    });
            })
            ->when($this->coverage === 'future', function (Builder $query) use ($today): void {
                $query->whereHas('assignments.membershipRenewal', fn (Builder $period) => $period->whereDate('start_date', '>', $today))
                    ->whereDoesntHave('assignments.membershipRenewal', function (Builder $period) use ($today): void {
                        $period->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today);
                    });
            })
            ->when($this->coverage === 'none', fn (Builder $query) => $query->whereDoesntHave('assignments'))
            ->when($this->coverage === 'restricted', fn (Builder $query) => $query->whereIn('lifecycle', [
                Member::LIFECYCLE_SUSPENDED,
                Member::LIFECYCLE_TERMINATED,
                Member::LIFECYCLE_DECEASED,
            ]))
            ->orderBy('name')
            ->paginate(25);
    }

    public function openCreate(): void
    {
        $this->reset(['name', 'email', 'telephone', 'date_of_birth', 'address_line_1', 'locality', 'postal_code']);
        $this->showModal = true;
    }

    public function save(MemberRegistrar $registrar): void
    {
        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'telephone' => ['nullable', 'string', 'max:50'],
            'date_of_birth' => ['nullable', 'date'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'locality' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:32'],
        ]);

        $registrar->create($validated, [], auth()->user());
        $this->showModal = false;
        session()->flash('status', __('Member created.'));
    }

    public function markPaid(int $memberId, RenewalService $renewals, MembershipRate $rates): void
    {
        abort_unless(auth()->user()?->can('members.payments'), 403);
        $this->validate([
            'paid_method' => ['required', Rule::in(['cash', 'bank_transfer', 'card_reader'])],
        ]);

        $period = $rates->payablePeriod() ?? $rates->currentPeriod();
        abort_unless($period !== null, 404);

        $member = Member::query()->findOrFail($memberId);
        $renewals->markPaid($member, $period, auth()->user(), $this->paid_method);
        session()->flash('status', __(':name is marked as paid.', ['name' => $member->name]));
    }

    public function exportSelected(): mixed
    {
        abort_unless(auth()->user()?->can('members.export'), 403);
        abort_if($this->selected === [], 422);

        session(['member_export_ids' => $this->selected]);

        return redirect()->route('membership.members.export');
    }

    public function render()
    {
        $rates = app(MembershipRate::class);

        return view('livewire.admin.members.index', [
            'lifecycles' => Member::LIFECYCLES,
            'paymentPeriod' => $rates->payablePeriod() ?? $rates->currentPeriod(),
            'rates' => $rates,
        ]);
    }
}
