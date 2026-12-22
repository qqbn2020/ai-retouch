<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_capabilities', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique()->comment('能力编码：cutout/body_shape/...');
            $table->string('name', 100);
            $table->string('category', 50)->comment('基础/人像/场景/特效');
            $table->string('description', 500)->nullable();
            $table->json('default_params')->nullable();
            $table->json('param_schema')->nullable()->comment('前端参数表单 schema');
            $table->string('icon', 100)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 20)->default('active');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_capabilities');
    }
};
