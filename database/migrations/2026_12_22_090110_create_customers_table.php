<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->string('name', 100);
            $table->string('phone', 30)->nullable();
            $table->string('openid', 100)->nullable()->comment('微信 openid');
            $table->string('unionid', 100)->nullable();
            $table->string('avatar', 500)->nullable();
            $table->string('status', 20)->default('active');
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['tenant_id', 'openid']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customers');
    }
};
