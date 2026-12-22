<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_provider_capabilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_provider_id')->index();
            $table->string('capability_code', 50)->index();
            $table->string('model_id', 100)->comment('第三方模型标识');
            $table->string('model_name', 100)->nullable();
            $table->json('params')->nullable()->comment('默认调用参数');
            $table->decimal('unit_price', 10, 4)->default(0)->comment('单次调用成本');
            $table->string('currency', 10)->default('CNY');
            $table->unsignedInteger('max_image_size')->nullable()->comment('最大图片尺寸 KB');
            $table->json('supported_formats')->nullable();
            $table->unsignedInteger('avg_duration_ms')->nullable();
            $table->unsignedTinyInteger('quality_score')->nullable()->comment('质量评分 1-10');
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->unique(['ai_provider_id', 'capability_code', 'model_id'], 'provider_cap_model_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_provider_capabilities');
    }
};
