<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('batch_id')->index();
            $table->foreignId('customer_id')->index();
            $table->string('revision_no', 50)->unique();
            $table->text('reason')->comment('返修原因');
            $table->json('image_ids')->nullable()->comment('指定返修的图片 ID');
            $table->string('status', 20)->default('pending')->comment('pending/processing/done/rejected');
            $table->text('handled_note')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revisions');
    }
};
