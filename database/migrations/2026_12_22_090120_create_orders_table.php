<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no', 50)->unique();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('store_id')->index();
            $table->foreignId('customer_id')->nullable()->index();
            $table->string('type', 30)->comment('package/recharge/per_use');
            $table->unsignedInteger('quantity')->default(1)->comment('购买张数或套餐份数');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->string('status', 20)->default('pending')->comment('pending/paid/cancelled/refunded');
            $table->string('payment_method', 30)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->json('snapshot')->nullable()->comment('下单时套餐/价格快照');
            $table->string('remark', 500)->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
