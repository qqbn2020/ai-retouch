<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('presets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('为空表示平台预置');
            $table->string('name', 100);
            $table->string('scene', 50)->nullable();
            $table->json('capabilities')->comment('能力组合与顺序');
            $table->json('params')->nullable()->comment('各能力默认参数');
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('presets');
    }
};
