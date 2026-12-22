<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('customer_id')->nullable()->index();
            $table->string('channel', 30)->comment('internal/sms/wechat/email');
            $table->string('type', 50)->comment('task_completed/batch_completed/quota_low...');
            $table->string('title', 200);
            $table->text('content')->nullable();
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('pending')->comment('pending/sent/failed');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
