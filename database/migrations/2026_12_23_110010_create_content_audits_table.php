<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->nullable()->index();
            $table->foreignId('image_id')->nullable()->index();
            $table->foreignId('batch_id')->nullable()->index();
            $table->foreignId('customer_id')->nullable()->index();
            $table->string('source', 100)->default('workbench')->comment('workbench/customer_upload/open_api/manual');
            $table->string('subject', 500)->comment('被审核的图片路径/URL');
            $table->string('decision', 20)->default('pass')->comment('pass/review/reject');
            $table->decimal('score', 5, 4)->nullable();
            $table->json('labels')->nullable()->comment('命中的敏感类别/关键词');
            $table->string('mode', 20)->default('local');
            $table->string('provider', 50)->nullable();
            $table->json('raw')->nullable()->comment('第三方响应摘要');
            $table->string('status', 20)->default('done')->comment('done/pending_handled');
            $table->foreignId('handled_by')->nullable();
            $table->timestamp('handled_at')->nullable();
            $table->string('handle_note', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_audits');
    }
};
