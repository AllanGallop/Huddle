<?php

namespace App\Livewire\Forms\Manage;

use App\Models\Form;
use Livewire\Attributes\Computed;
use Livewire\Component;

class Submissions extends Component
{
    public Form $form;

    public function mount(Form $form): void
    {
        $this->authorize('manage', $form);

        $this->form = $form;
    }

    public function title(): string
    {
        return $this->form->title.' — '.__('Responses');
    }

    #[Computed]
    public function submissions()
    {
        return $this->form->submissions()
            ->with('user')
            ->orderByDesc('submitted_at')
            ->get();
    }

    public function render()
    {
        return view('livewire.forms.manage.submissions');
    }
}
