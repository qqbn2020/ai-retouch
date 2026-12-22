<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('customer_id')->index();
            $table->foreignId('batch_id')->nullable()->index();
            $table->foreignId('order_id')->nullable()->index();
            $table->unsignedTinyInteger('rating')->comment('1-5 星');
            $table->string('title', 100)->nullable();
            $table->text('content')->nullable();
            $table->json('images')->nullable();
            $table->string('status', 20)->default('visible')->comment('visible/hidden');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
