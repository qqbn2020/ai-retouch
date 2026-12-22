<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->json('params')->nullable()->after('capabilities')->comment('批次级默认参数，作用于本批所有图片');
            $table->unsignedInteger('total_tasks')->default(0)->after('failed_images');
            $table->unsignedInteger('success_tasks')->default(0)->after('total_tasks');
            $table->unsignedInteger('failed_tasks')->default(0)->after('success_tasks');
            $table->string('review_status', 20)->default('pending')->after('status')->comment('pending/approved/rejected');
            $table->text('notes')->nullable()->after('name');
            $table->timestamp('started_at')->nullable()->after('operator_id');
            $table->timestamp('finished_at')->nullable()->after('started_at');
        });
    }

    public function down(): void
    {
        Schema::table('batches', function (Blueprint $table) {
            $table->dropColumn([
                'params', 'total_tasks', 'success_tasks', 'failed_tasks',
                'review_status', 'notes', 'started_at', 'finished_at',
            ]);
        });
    }
};
