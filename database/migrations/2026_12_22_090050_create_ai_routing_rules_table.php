<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_routing_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('为空表示全局默认');
            $table->foreignId('store_id')->nullable()->index();
            $table->string('capability_code', 50)->index();
            $table->string('scene', 50)->nullable()->comment('wedding/portrait/id_photo');
            $table->string('strategy', 20)->default('priority')->comment('priority/weighted/round_robin');
            $table->json('rules')->comment('[{"provider_id":1,"model_id":"x","weight":100,"priority":1}]');
            $table->string('fallback_action', 20)->default('original')->comment('original/manual/fail');
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_routing_rules');
    }
};
