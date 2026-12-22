<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 50)->unique();
            $table->string('description', 500)->nullable();
            $table->string('endpoint', 500);
            $table->string('auth_type', 20)->default('api_key')->comment('api_key/bearer/oauth2');
            $table->text('credentials_encrypted')->nullable()->comment('加密后的密钥');
            $table->string('region', 50)->nullable();
            $table->string('env', 20)->default('production')->comment('production/sandbox');
            $table->string('status', 20)->default('active')->comment('active/inactive/error');
            $table->unsignedTinyInteger('priority')->default(100);
            $table->unsignedSmallInteger('timeout_seconds')->default(30);
            $table->unsignedTinyInteger('retry_times')->default(2);
            $table->unsignedInteger('rate_limit_per_minute')->default(60);
            $table->unsignedTinyInteger('concurrency_limit')->default(5);
            $table->unsignedTinyInteger('circuit_breaker_threshold')->default(5);
            $table->timestamp('last_health_check_at')->nullable();
            $table->string('health_status', 20)->default('unknown');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_providers');
    }
};
