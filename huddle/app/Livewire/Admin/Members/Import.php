<?php

namespace App\Livewire\Admin\Members;

use App\Models\MemberImport;
use App\Services\Membership\MemberImporter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

#[Title('Import members')]
class Import extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $upload = null;

    public ?int $importId = null;

    public string $dateFormat = 'd/m/Y';

    public bool $overwriteBlanks = false;

    /** @var array<string, string> */
    public array $columnMap = [];

    /** @var list<string> */
    public array $headers = [];

    /** @var list<array<string, mixed>> */
    public array $preview = [];

    /** @var list<string> */
    public array $fileErrors = [];

    /** @var array<string, mixed>|null */
    public ?array $result = null;

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('members.import'), 403);
    }

    public function updatedUpload(MemberImporter $importer): void
    {
        $this->validate([
            'upload' => ['required', 'file', 'mimes:csv,txt', 'max:'.(int) config('membership.import_max_kilobytes', 1024)],
        ]);

        $contents = file_get_contents($this->upload->getRealPath());
        if ($contents === false || str_contains($contents, "\0")) {
            $this->addError('upload', __('The file is not a valid CSV.'));

            return;
        }

        $path = 'member-imports/'.Str::uuid().'.csv';
        Storage::disk('local')->put($path, $contents);

        $import = MemberImport::query()->create([
            'user_id' => auth()->id(),
            'original_filename' => $this->upload->getClientOriginalName(),
            'stored_path' => $path,
            'status' => 'uploaded',
            'date_format' => $this->dateFormat,
            'overwrite_blanks' => $this->overwriteBlanks,
            'expires_at' => now()->addHours((int) config('membership.import_retention_hours', 24)),
        ]);

        $parsed = $importer->parse($import);
        $this->importId = $import->id;
        $this->headers = $parsed['headers'];
        $this->columnMap = $importer->automaticMap($parsed['headers']);
        $this->fileErrors = $parsed['file_errors'];
        $this->preview = [];
        $this->result = null;
    }

    public function preview(MemberImporter $importer): void
    {
        $import = $this->storedImport();
        $import->date_format = $this->dateFormat;
        $import->column_map = $this->columnMap;
        $import->overwrite_blanks = $this->overwriteBlanks;
        $import->save();

        $preview = $importer->preview($import);
        $this->headers = $preview['headers'];
        $this->preview = $preview['preview'];
        $this->fileErrors = $preview['errors'];
    }

    public function confirm(MemberImporter $importer): void
    {
        $import = $this->storedImport();
        $import->date_format = $this->dateFormat;
        $import->column_map = $this->columnMap;
        $import->overwrite_blanks = $this->overwriteBlanks;
        $import->save();

        $this->result = $importer->confirm($import, auth()->user());
        $this->preview = [];
        session()->flash('status', __('Import confirmed.'));
    }

    public function render()
    {
        return view('livewire.admin.members.import', [
            'fields' => MemberImporter::FIELDS,
        ]);
    }

    private function storedImport(): MemberImport
    {
        return MemberImport::query()
            ->where('user_id', auth()->id())
            ->findOrFail($this->importId);
    }
}
