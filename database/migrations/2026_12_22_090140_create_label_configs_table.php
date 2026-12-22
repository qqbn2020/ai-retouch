<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('label_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('为空表示全局默认');
            $table->boolean('explicit_enabled')->default(true)->comment('显式标识开关');
            $table->string('explicit_text', 100)->default('AI生成合成');
            $table->string('explicit_position', 20)->default('bottom_right')->comment('bottom_right/bottom_left/top_right/top_left');
            $table->unsignedTinyInteger('explicit_font_size')->default(24);
            $table->string('explicit_color', 20)->default('#FFFFFF');
            $table->boolean('implicit_enabled')->default(true)->comment('隐式标识开关');
            $table->json('implicit_fields')->nullable()->comment('元数据字段：属性、服务提供者编码、内容编号');
            $table->string('provider_code', 100)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('label_configs');
    }
};
