<?php

namespace App\Livewire\Accreditations;

use App\Models\Accreditation;
use App\Models\AccreditationAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Show extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    public Accreditation $accreditation;

    #[Url(as: 'mentor', except: '')]
    public string $mentorSearch = '';

    #[Url(as: 'q', except: '')]
    public string $memberSearch = '';

    #[Url(except: 'name')]
    public string $sortBy = 'name';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    public function mount(Accreditation $accreditation): void
    {
        abort_unless($accreditation->is_active, 404);

        $this->accreditation = $accreditation;
        $this->normalizeSort();
    }

    public function title(): string
    {
        return $this->accreditation->name;
    }

    public function updatingMemberSearch(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        $allowed = ['name', 'accredited_at'];

        if (! in_array($column, $allowed, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = $column === 'accredited_at' ? 'desc' : 'asc';
        }

        $this->resetPage();
    }

    #[Computed]
    public function heldByViewer(): bool
    {
        return $this->accreditation->assignments()
            ->where('is_active', true)
            ->where('user_id', Auth::id())
            ->exists();
    }

    #[Computed]
    public function holderCount(): int
    {
        return $this->accreditation->assignments()
            ->where('is_active', true)
            ->count();
    }

    #[Computed]
    public function mentorCount(): int
    {
        return $this->accreditation->mentors()->count();
    }

    #[Computed]
    public function mentors()
    {
        $search = trim($this->mentorSearch);

        return $this->accreditation->mentors()
            ->when($search !== '', fn (Builder $query) => $query->where('users.name', 'like', '%'.$search.'%'))
            ->orderBy('users.name')
            ->get();
    }

    #[Computed]
    public function holders()
    {
        $search = trim($this->memberSearch);
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        $query = AccreditationAssignment::query()
            ->where('accreditation_id', $this->accreditation->id)
            ->where('is_active', true)
            ->whereHas('user')
            ->with('user')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $like = '%'.$search.'%';

                $query->whereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', $like));
            });

        if ($this->sortBy === 'accredited_at') {
            $query->orderBy('created_at', $direction);
        } else {
            $query->orderBy(
                User::query()
                    ->select('name')
                    ->whereColumn('users.id', 'accreditation_assignments.user_id'),
                $direction,
            );
        }

        return $query->orderBy('id')->paginate(self::PER_PAGE);
    }

    public function render()
    {
        abort_unless($this->accreditation->is_active, 404);

        return view('livewire.accreditations.show');
    }

    protected function normalizeSort(): void
    {
        if (! in_array($this->sortBy, ['name', 'accredited_at'], true)) {
            $this->sortBy = 'name';
        }

        if (! in_array($this->sortDirection, ['asc', 'desc'], true)) {
            $this->sortDirection = 'asc';
        }
    }
}
