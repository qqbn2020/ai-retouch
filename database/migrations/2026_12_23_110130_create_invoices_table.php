<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_no', 50)->nullable()->unique();
            $table->foreignId('tenant_id')->index();
            $table->foreignId('order_id')->nullable()->index();
            $table->decimal('amount', 10, 2);
            $table->string('title', 200)->comment('发票抬头');
            $table->string('tax_no', 50)->nullable()->comment('税号');
            $table->string('type', 20)->default('company')->comment('personal/company/vat');
            $table->string('status', 20)->default('pending')->comment('pending/issued/cancelled');
            $table->string('email', 150)->nullable();
            $table->string('address', 300)->nullable();
            $table->string('file_path', 500)->nullable()->comment('电子发票文件');
            $table->string('remark', 500)->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
