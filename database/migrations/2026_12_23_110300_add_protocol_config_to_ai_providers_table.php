<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            $table->json('protocol_config')->nullable()->after('credentials_encrypted')
                ->comment('通用 HTTP 适配器协议配置：鉴权、submit/query/health 模板与响应映射');
        });
    }

    public function down(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            $table->dropColumn('protocol_config');
        });
    }
};
