<?php

namespace App\Console\Commands;

use App\Services\PlatformSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PruneAuditLogs extends Command
{
    protected $signature = 'audit:prune {--dry-run : Show how many records would be removed}';

    protected $description = 'Remove audit records older than the platform retention setting (0 = keep forever)';

    public function handle(PlatformSettings $settings): int
    {
        $days = (int) $settings->get('audit_retention_days', 0);
        if ($days <= 0) {
            $this->info('Retention is set to keep audit records forever; nothing removed.');

            return self::SUCCESS;
        }
        $query = DB::table('audit_logs')->where('created_at', '<', now()->subDays($days));
        $count = (clone $query)->count();
        if ($this->option('dry-run')) {
            $this->info("{$count} record(s) older than {$days} days would be removed.");

            return self::SUCCESS;
        }
        $query->delete(); // deliberate, operator-initiated, driven by the retention setting (the Eloquent model refuses deletes)
        $this->info("Removed {$count} audit record(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
