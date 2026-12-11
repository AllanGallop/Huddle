<?php

namespace App\Console\Commands;

use App\Services\Gdpr\MemberErasureService;
use Illuminate\Console\Command;

class ApplyErasureMarkersCommand extends Command
{
    protected $signature = 'gdpr:apply-erasure-markers';

    protected $description = 'Re-apply erasure markers so restored backup rows do not stay live';

    public function handle(MemberErasureService $erasure): int
    {
        $count = $erasure->applyMarkers();
        $this->info('Anonymised '.$count.' restored member records.');

        return self::SUCCESS;
    }
}
