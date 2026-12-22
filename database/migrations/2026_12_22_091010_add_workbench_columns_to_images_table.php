<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->default(0)->after('batch_id');
            $table->string('review_status', 20)->default('pending')->after('status')->comment('pending/approved/rejected');
            $table->string('review_note', 500)->nullable()->after('review_status');
            $table->text('note')->nullable()->after('review_note')->comment('团队协作备注');
            $table->text('error_message')->nullable()->after('result_path');
            $table->timestamp('finished_at')->nullable()->after('error_message');
        });
    }

    public function down(): void
    {
        Schema::table('images', function (Blueprint $table) {
            $table->dropColumn([
                'sort_order', 'review_status', 'review_note', 'note',
                'error_message', 'finished_at',
            ]);
        });
    }
};
