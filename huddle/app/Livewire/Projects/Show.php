<?php

namespace App\Livewire\Projects;

use App\Mail\ProjectInvoiceMail;
use App\Mail\ProjectProformaMail;
use App\Mail\ProjectQuoteMail;
use App\Models\Customer;
use App\Models\Project;
use App\Models\ProjectCategory;
use App\Models\ProjectComment;
use App\Models\ProjectImage;
use App\Models\ProjectVolunteer;
use App\Models\User;
use App\Services\ProjectDocumentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Livewire\Component;
use Livewire\WithFileUploads;

class Show extends Component
{
    use WithFileUploads;

    public Project $project;

    public string $comment = '';

    public ?int $replyingTo = null;

    public $photo;

    public bool $showEditModal = false;

    public string $name = '';

    public string $description = '';

    public string $project_status = 'draft';

    public bool $volunteer_required = false;

    public ?int $leader_id = null;

    public ?int $adminVolunteerUserId = null;

    public ?int $editingVolunteerId = null;

    public ?int $editVolunteerUserId = null;

    public int $activeImageIndex = 0;

    public bool $showImageModal = false;

    public ?string $due_date = null;

    public ?int $customer_id = null;

    public string $financial_status = '';

    public string $quote_amount = '';

    public string $invoice_amount = '';

    public string $deposit_amount = '';

    public string $payment_amount = '';

    public string $quote_notes = '';

    public string $invoice_notes = '';

    /** @var array<int, array{description: string, quantity: string, unit_price: string}> */
    public array $lineItems = [];

    /** @var array<int, bool> */
    public array $expandedLineItems = [];

    public string $activeTab = 'overview';

    public string $documentEmail = '';

    /** @var array<int> */
    public array $assignedCategoryIds = [];

    public function mount(Project $project): void
    {
        $this->project = $project->load(['leader', 'creator', 'categories', 'customer', 'lineItems']);
        $this->redactCustomerContactIfNeeded();

        if (Auth::user()->canManageProjectFinancials($this->project)) {
            $this->fillFinancialFields();
            $this->documentEmail = $this->project->customer?->email
                ?: $this->project->leader?->email
                ?: Auth::user()->email;
        }
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, ['overview', 'finance'], true)) {
            return;
        }

        if ($tab === 'finance' && ! $this->canManageFinancials) {
            return;
        }

        $this->activeTab = $tab;
    }

    public function title(): string
    {
        return $this->project->name;
    }

    #[Computed]
    public function canManageProject(): bool
    {
        return Auth::user()->canManageProject($this->project);
    }

    #[Computed]
    public function isAdmin(): bool
    {
        return Auth::user()->isAdmin();
    }

    #[Computed]
    public function canManageFinancials(): bool
    {
        return Auth::user()->canManageProjectFinancials($this->project);
    }

    #[Computed]
    public function canViewCustomerContact(): bool
    {
        return Auth::user()->canViewCustomerContact($this->project);
    }

    #[Computed]
    public function users()
    {
        return User::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function categories()
    {
        return ProjectCategory::query()->orderBy('name')->get();
    }

    #[Computed]
    public function customers()
    {
        return Customer::query()
            ->orderBy('name')
            ->get(['id', 'name', 'type']);
    }

    #[Computed]
    public function availableVolunteerUsers()
    {
        $assignedIds = $this->project->volunteers()->pluck('user_id');

        return User::query()
            ->whereNotIn('id', $assignedIds)
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    #[Computed]
    public function comments()
    {
        return $this->project->topLevelComments()
            ->with(['user', 'replies.user'])
            ->latest()
            ->get();
    }

    #[Computed]
    public function images()
    {
        return $this->project->images()->latest()->get();
    }

    #[Computed]
    public function volunteers()
    {
        return $this->project->volunteers()->with(['user.membershipRenewalAssignments.membershipRenewal'])->get();
    }

    #[Computed]
    public function isVolunteering(): bool
    {
        return $this->project->volunteers()
            ->where('user_id', Auth::id())
            ->exists();
    }

    #[Computed]
    public function activeImage(): ?ProjectImage
    {
        $images = $this->images;

        if ($images->isEmpty()) {
            return null;
        }

        $index = min($this->activeImageIndex, $images->count() - 1);

        return $images[$index];
    }

    public function setActiveImage(int $index): void
    {
        if ($index >= 0 && $index < $this->images->count()) {
            $this->activeImageIndex = $index;
        }
    }

    public function nextImage(): void
    {
        $count = $this->images->count();

        if ($count > 0) {
            $this->activeImageIndex = ($this->activeImageIndex + 1) % $count;
        }
    }

    public function previousImage(): void
    {
        $count = $this->images->count();

        if ($count > 0) {
            $this->activeImageIndex = ($this->activeImageIndex - 1 + $count) % $count;
        }
    }

    public function openImageModal(): void
    {
        if ($this->activeImage) {
            $this->showImageModal = true;
        }
    }

    public function closeImageModal(): void
    {
        $this->showImageModal = false;
    }

    protected function clampActiveImageIndex(): void
    {
        $count = $this->images->count();

        if ($count === 0) {
            $this->activeImageIndex = 0;

            return;
        }

        if ($this->activeImageIndex >= $count) {
            $this->activeImageIndex = $count - 1;
        }
    }

    public function openEditModal(): void
    {
        $this->authorizeManageProject();

        $this->name = $this->project->name;
        $this->description = $this->project->description;
        $this->project_status = $this->project->project_status;
        $this->volunteer_required = $this->project->volunteer_required;
        $this->leader_id = $this->project->leader_id;
        $this->due_date = $this->project->due_date?->format('Y-m-d');
        $this->customer_id = $this->project->customer_id;
        $this->assignedCategoryIds = $this->project->categories->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->showEditModal = true;
    }

    public function closeEditModal(): void
    {
        $this->showEditModal = false;
        $this->resetValidation();
    }

    public function updateProject(): void
    {
        $this->authorizeManageProject();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'project_status' => ['required', 'in:'.implode(',', Project::STATUSES)],
            'volunteer_required' => ['boolean'],
            'leader_id' => ['required', 'exists:users,id'],
            'due_date' => ['nullable', 'date'],
            'customer_id' => ['nullable', 'exists:customers,id'],
            'assignedCategoryIds' => ['array'],
            'assignedCategoryIds.*' => ['integer', 'exists:project_categories,id'],
        ]);

        $categoryIds = $validated['assignedCategoryIds'] ?? [];
        unset($validated['assignedCategoryIds']);
        $validated['customer_id'] = $validated['customer_id'] ?: null;

        $this->project->update($validated);
        $this->project->categories()->sync($categoryIds);
        $this->project->load(['leader', 'creator', 'categories', 'customer']);
        $this->redactCustomerContactIfNeeded();

        if ($this->canManageFinancials) {
            $this->due_date = $this->project->due_date?->format('Y-m-d');
            if ($this->project->customer?->email) {
                $this->documentEmail = $this->project->customer->email;
            }
        }

        $this->closeEditModal();
    }

    public function saveFinancials(): void
    {
        $this->authorizeFinancials();

        $validated = $this->validate([
            'due_date' => ['nullable', 'date'],
            'financial_status' => ['nullable', 'string', 'in:,'.implode(',', Project::FINANCIAL_STATUSES)],
            'quote_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'invoice_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'deposit_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'payment_amount' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'quote_notes' => ['nullable', 'string', 'max:5000'],
            'invoice_notes' => ['nullable', 'string', 'max:5000'],
            'lineItems' => ['array', 'max:50'],
            'lineItems.*.description' => ['nullable', 'string', 'max:255'],
            'lineItems.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'lineItems.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ]);

        $lines = collect($this->lineItems)
            ->filter(fn (array $item) => filled($item['description'] ?? null))
            ->values();

        $data = [
            'due_date' => $validated['due_date'] ?: null,
            'financial_status' => $validated['financial_status'] ?: null,
            'quote_amount' => $validated['quote_amount'] !== '' ? $validated['quote_amount'] : null,
            'invoice_amount' => $validated['invoice_amount'] !== '' ? $validated['invoice_amount'] : null,
            'deposit_amount' => $validated['deposit_amount'] !== '' ? $validated['deposit_amount'] : null,
            'payment_amount' => $validated['payment_amount'] !== '' ? $validated['payment_amount'] : null,
            'quote_notes' => $validated['quote_notes'] ?: null,
            'invoice_notes' => $validated['invoice_notes'] ?: null,
        ];

        if ($lines->isNotEmpty()) {
            $total = $this->lineItemsSubtotal();
            $data['quote_amount'] = $total;
            $data['invoice_amount'] = $total;
        }

        $this->syncFinancialTimestamps($data);

        DB::transaction(function () use ($data, $lines) {
            $this->project->update($data);
            $this->project->lineItems()->delete();

            foreach ($lines as $index => $item) {
                $this->project->lineItems()->create([
                    'description' => $item['description'],
                    'quantity' => ($item['quantity'] ?? '') !== '' ? $item['quantity'] : 1,
                    'unit_price' => ($item['unit_price'] ?? '') !== '' ? $item['unit_price'] : 0,
                    'sort_order' => $index,
                ]);
            }
        });

        $this->project->refresh();
        $this->project->load('lineItems');
        $this->fillFinancialFields();

        session()->flash('status', __('Financial details saved.'));
    }

    public function emailQuote(): void
    {
        $this->sendDocumentEmail('quote');
    }

    public function emailInvoice(): void
    {
        $this->sendDocumentEmail('invoice');
    }

    public function emailProforma(): void
    {
        $this->sendDocumentEmail('proforma');
    }

    protected function sendDocumentEmail(string $type): void
    {
        $this->authorizeFinancials();

        $this->validate([
            'documentEmail' => ['required', 'email'],
        ]);

        if ($type === 'quote') {
            if (! $this->project->quote_amount) {
                $this->addError('documentEmail', __('Set a quote amount before sending.'));

                return;
            }

            $documents = app(ProjectDocumentService::class);
            $pdf = $documents->quotePdf($this->project);
            Mail::to($this->documentEmail)->send(new ProjectQuoteMail(
                $this->project,
                $pdf->output(),
                $documents->quoteFilename($this->project),
            ));
            session()->flash('status', __('Quote PDF sent to :email.', ['email' => $this->documentEmail]));

            return;
        }

        if (! $this->project->invoice_amount) {
            $this->addError('documentEmail', __('Set an invoice amount before sending.'));

            return;
        }

        $documents = app(ProjectDocumentService::class);

        if ($type === 'proforma') {
            $pdf = $documents->proformaPdf($this->project);
            Mail::to($this->documentEmail)->send(new ProjectProformaMail(
                $this->project,
                $pdf->output(),
                $documents->proformaFilename($this->project),
            ));
            session()->flash('status', __('Proforma invoice PDF sent to :email.', ['email' => $this->documentEmail]));

            return;
        }

        $pdf = $documents->invoicePdf($this->project);
        Mail::to($this->documentEmail)->send(new ProjectInvoiceMail(
            $this->project,
            $pdf->output(),
            $documents->invoiceFilename($this->project),
        ));
        session()->flash('status', __('Invoice PDF sent to :email.', ['email' => $this->documentEmail]));
    }

    protected function fillFinancialFields(): void
    {
        $this->due_date = $this->project->due_date?->format('Y-m-d');
        $this->financial_status = $this->project->financial_status ?? '';
        $this->quote_amount = $this->project->quote_amount !== null ? (string) $this->project->quote_amount : '';
        $this->invoice_amount = $this->project->invoice_amount !== null ? (string) $this->project->invoice_amount : '';
        $this->deposit_amount = $this->project->deposit_amount !== null ? (string) $this->project->deposit_amount : '';
        $this->payment_amount = $this->project->payment_amount !== null ? (string) $this->project->payment_amount : '';
        $this->quote_notes = $this->project->quote_notes ?? '';
        $this->invoice_notes = $this->project->invoice_notes ?? '';
        $this->lineItems = $this->project->lineItems
            ->map(fn ($item) => [
                'description' => $item->description,
                'quantity' => $item->formattedQuantity(),
                'unit_price' => number_format((float) $item->unit_price, 2, '.', ''),
            ])
            ->all();
        $this->expandedLineItems = [];
    }

    public function addLineItem(): void
    {
        $this->authorizeFinancials();

        $this->lineItems[] = [
            'description' => '',
            'quantity' => '1',
            'unit_price' => '',
        ];
        $this->expandedLineItems[array_key_last($this->lineItems)] = true;
    }

    public function removeLineItem(int $index): void
    {
        $this->authorizeFinancials();

        unset($this->lineItems[$index], $this->expandedLineItems[$index]);
        $this->lineItems = array_values($this->lineItems);
        $this->expandedLineItems = array_values($this->expandedLineItems);
    }

    public function toggleLineItem(int $index): void
    {
        $this->authorizeFinancials();

        $this->expandedLineItems[$index] = ! ($this->expandedLineItems[$index] ?? false);
    }

    public function lineItemIsExpanded(int $index): bool
    {
        return (bool) ($this->expandedLineItems[$index] ?? false);
    }

    public function hasEnteredLineItems(): bool
    {
        foreach ($this->lineItems as $item) {
            if (filled($item['description'] ?? null)) {
                return true;
            }
        }

        return false;
    }

    public function lineItemsSubtotal(): float
    {
        $total = 0;

        foreach ($this->lineItems as $item) {
            if (blank($item['description'] ?? null)) {
                continue;
            }

            $quantity = ($item['quantity'] ?? '') !== '' ? (float) $item['quantity'] : 1;
            $price = ($item['unit_price'] ?? '') !== '' ? (float) $item['unit_price'] : 0;
            $total += $quantity * $price;
        }

        return round($total, 2);
    }

    public function lineItemAmount(int $index): float
    {
        $item = $this->lineItems[$index] ?? [];
        $quantity = ($item['quantity'] ?? '') !== '' ? (float) $item['quantity'] : 0;
        $price = ($item['unit_price'] ?? '') !== '' ? (float) $item['unit_price'] : 0;

        return round($quantity * $price, 2);
    }

    protected function syncFinancialTimestamps(array &$data): void
    {
        $status = $data['financial_status'] ?? null;

        if ($status === 'quoted' && ! $this->project->quoted_at) {
            $data['quoted_at'] = now();
        }

        if ($status === 'invoiced' && ! $this->project->invoiced_at) {
            $data['invoiced_at'] = now();
        }

        if ($status === 'deposit_paid' && ! $this->project->deposit_paid_at) {
            $data['deposit_paid_at'] = now();
        }

        if ($status === 'paid' && ! $this->project->paid_at) {
            $data['paid_at'] = now();
        }
    }

    public function deleteProject(): void
    {
        $this->authorizeManageProject();

        $project = $this->project;

        DB::transaction(function () use ($project): void {
            foreach ($project->images as $image) {
                Storage::disk($image->storageDisk())->delete($image->image_url);
            }

            $project->images()->delete();
            $project->volunteers()->delete();

            // Child comments first (self-referencing parent_comment_id FK).
            ProjectComment::query()
                ->where('project_id', $project->id)
                ->whereNotNull('parent_comment_id')
                ->delete();
            $project->comments()->delete();

            DB::table('project_tasks')->where('project_id', $project->id)->delete();

            $project->delete();
        });

        $this->redirect(route('projects.index'), navigate: true);
    }

    public function addComment(): void
    {
        $this->validate([
            'comment' => ['required', 'string', 'max:5000'],
        ]);

        if ($this->replyingTo) {
            ProjectComment::query()
                ->where('project_id', $this->project->id)
                ->whereNull('parent_comment_id')
                ->findOrFail($this->replyingTo);
        }

        ProjectComment::create([
            'project_id' => $this->project->id,
            'user_id' => Auth::id(),
            'parent_comment_id' => $this->replyingTo,
            'comment' => $this->comment,
        ]);

        $this->reset('comment', 'replyingTo');
        unset($this->comments);
    }

    public function startReply(int $commentId): void
    {
        $this->replyingTo = $commentId;
        $this->resetValidation();
    }

    public function cancelReply(): void
    {
        $this->replyingTo = null;
        $this->resetValidation();
    }

    public function updatedPhoto(): void
    {
        if ($this->photo) {
            $this->uploadImage();
        }
    }

    public function uploadImage(): void
    {
        $this->authorize('uploadImage', $this->project);

        $this->validate([
            'photo' => ['required', 'image', 'max:5120'],
        ]);

        $disk = 'local';
        $path = $this->photo->store('projects/'.$this->project->id, $disk);

        ProjectImage::create([
            'project_id' => $this->project->id,
            'image_url' => $path,
            'disk' => $disk,
        ]);

        $this->project->unsetRelation('images');
        $this->reset('photo');
        unset($this->images, $this->activeImage);
        $this->activeImageIndex = max(0, $this->images->count() - 1);
    }

    public function deleteImage(int $imageId): void
    {
        $this->authorize('uploadImage', $this->project);

        $image = ProjectImage::query()
            ->where('project_id', $this->project->id)
            ->findOrFail($imageId);

        Storage::disk($image->storageDisk())->delete($image->image_url);
        $image->delete();

        unset($this->images, $this->activeImage);
        $this->clampActiveImageIndex();
    }

    public function toggleVolunteer(): void
    {
        $existing = ProjectVolunteer::query()
            ->where('project_id', $this->project->id)
            ->where('user_id', Auth::id())
            ->first();

        if ($existing) {
            $existing->delete();
        } else {
            ProjectVolunteer::create([
                'project_id' => $this->project->id,
                'user_id' => Auth::id(),
            ]);
        }

        unset($this->volunteers, $this->isVolunteering, $this->availableVolunteerUsers);
    }

    public function addVolunteer(): void
    {
        $this->authorizeAdmin();

        $this->validate([
            'adminVolunteerUserId' => ['required', 'exists:users,id'],
        ]);

        ProjectVolunteer::firstOrCreate([
            'project_id' => $this->project->id,
            'user_id' => $this->adminVolunteerUserId,
        ]);

        $this->reset('adminVolunteerUserId');
        unset($this->volunteers, $this->isVolunteering, $this->availableVolunteerUsers);
    }

    public function startEditVolunteer(int $volunteerId): void
    {
        $this->authorizeAdmin();

        $volunteer = ProjectVolunteer::query()
            ->where('project_id', $this->project->id)
            ->findOrFail($volunteerId);

        $this->editingVolunteerId = $volunteer->id;
        $this->editVolunteerUserId = $volunteer->user_id;
    }

    public function cancelEditVolunteer(): void
    {
        $this->editingVolunteerId = null;
        $this->editVolunteerUserId = null;
        $this->resetValidation();
    }

    public function updateVolunteer(): void
    {
        $this->authorizeAdmin();

        $this->validate([
            'editVolunteerUserId' => ['required', 'exists:users,id'],
        ]);

        $volunteer = ProjectVolunteer::query()
            ->where('project_id', $this->project->id)
            ->findOrFail($this->editingVolunteerId);

        $alreadyAssigned = ProjectVolunteer::query()
            ->where('project_id', $this->project->id)
            ->where('user_id', $this->editVolunteerUserId)
            ->where('id', '!=', $volunteer->id)
            ->exists();

        if ($alreadyAssigned) {
            $this->addError('editVolunteerUserId', __('This user is already a volunteer on this project.'));

            return;
        }

        $volunteer->update(['user_id' => $this->editVolunteerUserId]);

        $this->cancelEditVolunteer();
        unset($this->volunteers, $this->isVolunteering, $this->availableVolunteerUsers);
    }

    public function removeVolunteer(int $volunteerId): void
    {
        $this->authorizeAdmin();

        ProjectVolunteer::query()
            ->where('project_id', $this->project->id)
            ->findOrFail($volunteerId)
            ->delete();

        unset($this->volunteers, $this->isVolunteering, $this->availableVolunteerUsers);
    }

    protected function authorizeManageProject(): void
    {
        $this->authorize('update', $this->project);
    }

    protected function authorizeAdmin(): void
    {
        $this->authorize('manageVolunteers', $this->project);
    }

    protected function authorizeFinancials(): void
    {
        $this->authorize('manageFinancials', $this->project);
    }

    protected function redactCustomerContactIfNeeded(): void
    {
        if ($this->project->customer && ! Auth::user()->canViewCustomerContact($this->project)) {
            $this->project->customer->hideContactDetails();
        }
    }

    public function render()
    {
        $this->project->loadMissing('customer');
        $this->redactCustomerContactIfNeeded();

        return view('livewire.projects.show');
    }
}
