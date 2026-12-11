<?php

namespace App\Console\Commands;

use App\Models\MemberImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PruneMemberImportsCommand extends Command
{
    protected $signature = 'membership:prune-imports';

    protected $description = 'Delete expired membership import files';

    public function handle(): int
    {
        $removed = 0;

        MemberImport::query()
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', now())
            ->each(function (MemberImport $import) use (&$removed): void {
                if (filled($import->stored_path)) {
                    Storage::disk('local')->delete($import->stored_path);
                    $removed++;
                }

                if ($import->status === 'confirmed') {
                    $import->forceFill(['stored_path' => null])->save();
                } else {
                    $import->delete();
                }
            });

        $this->info('Removed '.$removed.' import files.');

        return self::SUCCESS;
    }
}
