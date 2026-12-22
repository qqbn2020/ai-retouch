<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks', function (Blueprint $table) {
            $table->id();
            $table->string('task_no', 50)->unique();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('batch_id')->nullable()->index()->comment('单图任务可为空');
            $table->foreignId('image_id')->nullable()->index()->comment('单图任务可为空');
            $table->string('capability_code', 50)->index();
            $table->foreignId('ai_provider_id')->nullable()->index();
            $table->string('model_id', 100)->nullable();
            $table->json('params')->nullable()->comment('本次调用实际参数');
            $table->string('status', 20)->default('created')->index()->comment('created/queued/dispatching/processing/succeeded/failed/cancelled/retrying');
            $table->unsignedTinyInteger('retry_count')->default(0);
            $table->unsignedTinyInteger('max_retries')->default(3);
            $table->decimal('cost', 10, 4)->default(0)->comment('本次调用成本');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->text('error_message')->nullable();
            $table->json('request_summary')->nullable()->comment('请求摘要，敏感信息脱敏');
            $table->json('response_summary')->nullable();
            $table->string('idempotency_key', 100)->nullable()->unique()->comment('第三方幂等键');
            $table->string('webhook_event', 50)->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks');
    }
};
