<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('open_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('api_client_id')->nullable()->index();
            $table->string('path', 500)->comment('存储相对路径或可访问 URL');
            $table->string('original_name', 200)->nullable();
            $table->string('sha256', 64)->nullable()->index();
            $table->string('mime_type', 50)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('open_assets');
    }
};
