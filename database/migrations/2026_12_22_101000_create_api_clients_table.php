<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->string('name', 100);
            $table->string('app_key', 64)->unique();
            $table->string('app_secret_encrypted', 500);
            $table->json('scopes')->nullable()->comment('授权范围，如 task.create/task.read/batch.read');
            $table->boolean('sandbox')->default(false)->comment('沙箱客户端只能访问沙箱接口');
            $table->string('status', 20)->default('active')->comment('active/disabled');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_clients');
    }
};
