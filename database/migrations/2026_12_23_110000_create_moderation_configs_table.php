<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('moderation_configs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('NULL 为全局默认');
            $table->boolean('enabled')->default(true);
            $table->string('mode', 20)->default('local')->comment('local/third_party/both');
            $table->string('provider', 50)->nullable()->comment('审核服务商编码');
            $table->string('endpoint', 500)->nullable();
            $table->string('auth_type', 20)->default('api_key')->comment('api_key/bearer/none');
            $table->text('credentials_encrypted')->nullable()->comment('加密存储，不回显明文');
            $table->json('request_template')->nullable()->comment('请求体模板，{{image_url}} 等占位符');
            $table->json('response_mapping')->nullable()->comment('decision/score/labels 的取值路径');
            $table->json('rules')->nullable()->comment('本地规则：关键词、MIME、大小限制');
            $table->string('reject_action', 20)->default('block')->comment('block/review');
            $table->string('failure_action', 20)->default('review');
            $table->timestamps();

            $table->unique(['tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('moderation_configs');
    }
};
