<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('batch_id')->index();
            $table->string('original_path', 500);
            $table->string('original_name', 200);
            $table->string('sha256', 64)->nullable()->index()->comment('原图哈希，用于去重');
            $table->string('mime_type', 50)->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('result_path', 500)->nullable();
            $table->string('thumbnail_path', 500)->nullable();
            $table->string('status', 20)->default('pending')->comment('pending/processing/succeeded/failed');
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('images');
    }
};
