<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_no', 50)->unique();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('order_id')->index();
            $table->foreignId('payment_id')->nullable()->index();
            $table->decimal('amount', 10, 2);
            $table->string('reason', 500)->nullable();
            $table->string('status', 20)->default('pending')->comment('pending/approved/rejected/succeeded/failed');
            $table->string('channel', 30)->nullable();
            $table->string('trade_no', 100)->nullable()->comment('渠道退款单号');
            $table->json('raw')->nullable();
            $table->foreignId('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refunds');
    }
};
