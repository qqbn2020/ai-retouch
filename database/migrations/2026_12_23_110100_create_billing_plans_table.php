<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('NULL 为平台公共套餐');
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('type', 20)->default('package')->comment('package/recharge/per_use');
            $table->unsignedBigInteger('quota')->default(0)->comment('赠送修图额度（张）');
            $table->decimal('price', 10, 2)->default(0);
            $table->string('currency', 3)->default('CNY');
            $table->unsignedInteger('validity_days')->default(365)->comment('订阅有效天数');
            $table->json('capabilities')->nullable()->comment('套餐包含的能力编码');
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('active')->comment('active/inactive');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('billing_plans');
    }
};
