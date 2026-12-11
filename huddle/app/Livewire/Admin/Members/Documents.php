<?php

namespace App\Livewire\Admin\Members;

use App\Models\MembershipDocument;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Membership documents')]
class Documents extends Component
{
    public string $document_key = '';

    public string $version = '';

    public string $title = '';

    public string $body = '';

    public string $url = '';

    public bool $required_for_renewal = true;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('members.manage'), 403);
    }

    public function save(): void
    {
        $validated = $this->validate([
            'document_key' => ['required', 'string', 'max:100'],
            'version' => ['required', 'string', 'max:50'],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:20000'],
            'url' => ['nullable', 'url', 'max:2048'],
            'required_for_renewal' => ['boolean'],
        ]);

        MembershipDocument::query()->create([
            ...$validated,
            'is_active' => true,
        ]);

        $this->reset(['document_key', 'version', 'title', 'body', 'url']);
        $this->required_for_renewal = true;
        session()->flash('status', __('Document version saved.'));
    }

    public function render()
    {
        return view('livewire.admin.members.documents', [
            'documents' => MembershipDocument::query()->orderBy('document_key')->orderByDesc('id')->get(),
        ]);
    }
}
