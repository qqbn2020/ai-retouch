<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->string('batch_no', 50)->unique();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('store_id')->index();
            $table->foreignId('order_id')->nullable()->index();
            $table->foreignId('customer_id')->nullable()->index();
            $table->foreignId('preset_id')->nullable();
            $table->string('name', 100);
            $table->string('scene', 50)->nullable()->comment('wedding/portrait/id_photo');
            $table->json('capabilities')->comment('本批次要执行的能力列表');
            $table->unsignedInteger('total_images')->default(0);
            $table->unsignedInteger('success_images')->default(0);
            $table->unsignedInteger('failed_images')->default(0);
            $table->string('status', 20)->default('created')->comment('created/processing/completed/failed/cancelled');
            $table->foreignId('operator_id')->nullable()->comment('创建人 user_id');
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batches');
    }
};
