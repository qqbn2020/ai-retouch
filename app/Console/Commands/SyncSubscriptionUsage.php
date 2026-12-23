<?php

namespace App\Console\Commands;

use App\Services\Billing\BillingService;
use Illuminate\Console\Command;

class SyncSubscriptionUsage extends Command
{
    protected $signature = 'billing:sync-usage {--tenant= : 只同步指定租户}';

    protected $description = '把租户已用修图额度分摊到有效订阅，保证套餐用量口径一致';

    public function handle(BillingService $billing): int
    {
        $updated = $billing->syncSubscriptionUsage($this->option('tenant') ? (int) $this->option('tenant') : null);
        $this->info("已同步 {$updated} 条订阅用量");

        return self::SUCCESS;
    }
}
