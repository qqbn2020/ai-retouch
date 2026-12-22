<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->string('payment_no', 50)->unique();
            $table->foreignId('order_id')->index();
            $table->foreignId('tenant_id')->index();
            $table->string('channel', 30)->comment('wechat/alipay/offline');
            $table->decimal('amount', 10, 2);
            $table->string('status', 20)->default('pending')->comment('pending/succeeded/failed/refunded');
            $table->string('trade_no', 100)->nullable()->comment('第三方交易号');
            $table->json('raw_data')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
