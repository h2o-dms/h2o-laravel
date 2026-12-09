<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('xero_account_lists')) {
            return;
        }

        Schema::create('xero_account_lists', function (Blueprint $table): void {
            $table->unsignedBigInteger('dealer_id');
            $table->uuid('tenant_id');
            $table->string('scope', 32);
            $table->mediumText('codes');
            $table->primary(['dealer_id', 'tenant_id', 'scope']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xero_account_lists');
    }
};
