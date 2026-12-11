<?php

namespace App\Livewire\Accreditations;

use App\Models\Accreditation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Accreditations')]
class Index extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    #[Url]
    public string $tab = 'browse';

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: 'name')]
    public string $sortBy = 'name';

    #[Url(except: 'asc')]
    public string $sortDirection = 'asc';

    public function mount(): void
    {
        if (! in_array($this->tab, ['browse', 'mentors'], true)) {
            $this->tab = 'browse';
        }

        if (! in_array($this->sortBy, ['name', 'holders', 'mentors', 'held'], true)) {
            $this->sortBy = 'name';
        }

        if (! in_array($this->sortDirection, ['asc', 'desc'], true)) {
            $this->sortDirection = 'asc';
        }
    }

    public function updatedTab(string $value): void
    {
        if (! in_array($value, ['browse', 'mentors'], true)) {
            $this->tab = 'browse';
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function sort(string $column): void
    {
        $allowed = ['name', 'holders', 'mentors', 'held'];

        if (! in_array($column, $allowed, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = $column === 'name' ? 'asc' : 'desc';
        }

        $this->resetPage();
    }

    public function viewAccreditation(int $accreditationId)
    {
        $accreditation = Accreditation::query()
            ->where('is_active', true)
            ->findOrFail($accreditationId);

        return $this->redirect(route('accreditations.show', $accreditation), navigate: true);
    }

    #[Computed]
    public function accreditations()
    {
        $query = Accreditation::query()
            ->where('is_active', true)
            ->withCount([
                'mentors',
                'assignments as active_holders_count' => fn (Builder $query) => $query->where('is_active', true),
            ])
            ->withExists([
                'assignments as held_by_me' => fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->where('user_id', Auth::id()),
            ]);

        $this->applySearch($query);
        $this->applySorting($query);

        return $query->paginate(self::PER_PAGE);
    }

    #[Computed]
    public function mentors(): Collection
    {
        $search = trim($this->search);

        return User::query()
            ->whereHas(
                'mentoredAccreditations',
                fn (Builder $query) => $query->where('is_active', true),
            )
            ->with([
                'mentoredAccreditations' => fn ($query) => $query
                    ->where('is_active', true)
                    ->orderBy('name'),
            ])
            ->when($search !== '', function (Builder $query) use ($search) {
                $like = '%'.$search.'%';

                $query->where(function (Builder $inner) use ($like) {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas(
                            'mentoredAccreditations',
                            fn (Builder $accreditationQuery) => $accreditationQuery
                                ->where('is_active', true)
                                ->where('name', 'like', $like),
                        );
                });
            })
            ->orderBy('name')
            ->get();
    }

    public function render()
    {
        return view('livewire.accreditations.index');
    }

    protected function applySearch(Builder $query): void
    {
        $search = trim($this->search);

        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';

        $query->where(function (Builder $inner) use ($like) {
            $inner->where('name', 'like', $like)
                ->orWhere('description', 'like', $like)
                ->orWhereHas('mentors', fn (Builder $mentorQuery) => $mentorQuery->where('name', 'like', $like))
                ->orWhereHas(
                    'assignments',
                    fn (Builder $assignmentQuery) => $assignmentQuery
                        ->where('is_active', true)
                        ->whereHas('user', fn (Builder $userQuery) => $userQuery->where('name', 'like', $like)),
                );
        });
    }

    protected function applySorting(Builder $query): void
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        match ($this->sortBy) {
            'holders' => $query->orderBy('active_holders_count', $direction)->orderBy('name'),
            'mentors' => $query->orderBy('mentors_count', $direction)->orderBy('name'),
            'held' => $query->orderBy('held_by_me', $direction)->orderBy('name'),
            default => $query->orderBy('name', $direction),
        };

        $query->orderBy('id');
    }
}
