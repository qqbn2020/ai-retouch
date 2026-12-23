<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index()->comment('NULL 为平台公共组合');
            $table->string('code', 50);
            $table->string('name', 100);
            $table->string('scene', 50)->nullable()->comment('wedding/portrait/id_photo');
            $table->json('capabilities')->comment('能力编码组合，按顺序链式执行');
            $table->json('params')->nullable()->comment('组合级默认参数');
            $table->json('template_ids')->nullable()->comment('绑定的素材模板 ID');
            $table->decimal('price', 10, 2)->default(0);
            $table->string('cover_path', 500)->nullable();
            $table->string('description', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_packages');
    }
};
