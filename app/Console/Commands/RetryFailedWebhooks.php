<?php

namespace App\Console\Commands;

use App\Services\WebhookDispatcher;
use Illuminate\Console\Command;

class RetryFailedWebhooks extends Command
{
    protected $signature = 'webhook:retry-failed {--limit=50}';
    protected $description = '重试失败的 Webhook 投递';

    public function handle(WebhookDispatcher $dispatcher): int
    {
        $count = $dispatcher->retryPending((int) $this->option('limit'));
        $this->info("已重试 {$count} 条 Webhook 投递");

        return self::SUCCESS;
    }
}
