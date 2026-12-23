<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('client_request_id', 100)->nullable()->after('idempotency_key')
                ->comment('开放平台幂等键（来自 X-AIGC-Idempotency-Key）');
            $table->string('replayed_from', 50)->nullable()->after('client_request_id')
                ->comment('重放来源任务号');
            $table->index(['tenant_id', 'client_request_id'], 'tasks_tenant_client_request_idx');
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex('tasks_tenant_client_request_idx');
            $table->dropColumn(['client_request_id', 'replayed_from']);
        });
    }
};
