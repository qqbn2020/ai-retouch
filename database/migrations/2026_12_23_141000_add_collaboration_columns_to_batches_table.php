<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->unsignedTinyInteger('priority')->default(100)->after('status')
                ->comment('批次优先级，数值越小越优先，1-255');
            $table->timestamp('paused_at')->nullable()->after('finished_at')
                ->comment('暂停时间，非空表示队列中该批次的 Job 暂缓执行');
            $table->foreignId('assigned_to')->nullable()->after('operator_id')
                ->comment('分配给的修图师 user_id');
        });
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn(['priority', 'paused_at', 'assigned_to']);
        });
    }
};
