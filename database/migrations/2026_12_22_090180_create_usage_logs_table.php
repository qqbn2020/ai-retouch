<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('store_id')->nullable()->index();
            $table->foreignId('task_id')->nullable()->index();
            $table->string('capability_code', 50)->index();
            $table->foreignId('ai_provider_id')->nullable()->index();
            $table->string('model_id', 100)->nullable();
            $table->decimal('cost', 10, 4)->default(0)->comment('成本');
            $table->decimal('charge', 10, 2)->default(0)->comment('向租户计费金额');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->boolean('success')->default(true);
            $table->date('stat_date')->index()->comment('统计日期');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_logs');
    }
};
