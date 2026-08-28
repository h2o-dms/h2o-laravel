<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'financial_document_id')) {
            Schema::table('sales', function (Blueprint $table): void {
                $table->foreignId('financial_document_id')->nullable()->after('id');
                $table->unique('financial_document_id', 'sales_financial_document_unique');
                $table->foreign('financial_document_id', 'sales_financial_document_foreign')
                    ->references('id')
                    ->on('financial_documents')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'financial_document_id')) {
            Schema::table('sales', function (Blueprint $table): void {
                $table->dropForeign('sales_financial_document_foreign');
                $table->dropUnique('sales_financial_document_unique');
                $table->dropColumn('financial_document_id');
            });
        }
    }
};
