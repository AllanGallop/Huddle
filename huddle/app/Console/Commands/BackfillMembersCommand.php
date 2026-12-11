<?php

namespace App\Console\Commands;

use App\Services\Membership\MemberBackfill;
use Illuminate\Console\Command;

class BackfillMembersCommand extends Command
{
    protected $signature = 'members:backfill {--dry-run : Report the changes without writing them}';

    protected $description = 'Create member records for users who already have a membership assignment';

    public function handle(MemberBackfill $backfill): int
    {
        $report = $backfill->apply((bool) $this->option('dry-run'));

        $this->line($this->option('dry-run') ? 'Dry run' : 'Applied');
        $this->line('Users without membership: '.$report['users_without_membership']);
        $this->line('Members to create: '.count($report['created']));
        $this->line('Placeholder rows skipped: '.count($report['skipped_placeholder']));
        $this->line('Ambiguous assignments: '.count($report['ambiguous']));

        foreach ($report['created'] as $row) {
            $this->line(sprintf(
                'user %d %s number %s',
                $row['user_id'],
                $row['name'],
                $row['membership_number'] ?? '(assigned on apply)',
            ));
        }

        foreach ($report['ambiguous'] as $row) {
            $this->warn(sprintf('user %d assignment %d: %s', $row['user_id'], $row['assignment_id'], $row['reason']));
        }

        return self::SUCCESS;
    }
}
