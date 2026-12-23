<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('billing_plan_id')->index();
            $table->foreignId('order_id')->nullable()->unique()->comment('来源订单，保证支付回调幂等');
            $table->string('status', 20)->default('active')->comment('active/expired/cancelled');
            $table->unsignedBigInteger('quota_total')->default(0);
            $table->unsignedBigInteger('quota_used')->default(0);
            $table->decimal('amount', 10, 2)->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->json('snapshot')->nullable()->comment('购买时套餐快照');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
