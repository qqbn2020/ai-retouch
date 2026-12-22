<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->string('name', 100);
            $table->string('url', 500);
            $table->string('secret', 200)->nullable()->comment('验签密钥');
            $table->json('events')->comment('订阅的事件列表');
            $table->string('status', 20)->default('active');
            $table->unsignedTinyInteger('retry_times')->default(3);
            $table->timestamp('last_triggered_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhooks');
    }
};
