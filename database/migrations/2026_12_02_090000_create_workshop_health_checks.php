<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('dealers', 'health_check_enabled')) {
            Schema::table('dealers', fn (Blueprint $table) => $table->boolean('health_check_enabled')->default(false));
        }
        if (! Schema::hasColumn('job_cards_templates', 'health_check_id')) {
            Schema::table('job_cards_templates', fn (Blueprint $table) => $table->integer('health_check_id')->default(0));
        }
        if (! Schema::hasTable('health_items')) {
            Schema::create('health_items', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('dealer_id')->default(0);
                $table->string('title');
                $table->string('section', 100)->default('');
                $table->integer('display_order')->default(0);
                $table->string('status', 35)->default('active');
                $table->index(['dealer_id', 'status', 'display_order']);
            });
        }
        if (! Schema::hasTable('health_checks')) {
            Schema::create('health_checks', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('dealer_id');
                $table->string('name');
                $table->longText('items');
                $table->string('status', 35)->default('active');
                $table->index(['dealer_id', 'status']);
            });
        }
        if (! Schema::hasTable('job_cards_health')) {
            Schema::create('job_cards_health', function (Blueprint $table): void {
                $table->increments('id');
                $table->integer('job_card_id')->unique();
                $table->integer('dealer_id');
                $table->integer('health_check_id')->default(0);
                $table->string('name')->default('');
                $table->integer('technician_id')->default(0);
                $table->longText('items');
                $table->dateTime('completed_at')->nullable();
                $table->integer('quote_id')->default(0);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('job_cards_health');
        Schema::dropIfExists('health_checks');
        Schema::dropIfExists('health_items');
        Schema::table('job_cards_templates', fn (Blueprint $table) => $table->dropColumn('health_check_id'));
        Schema::table('dealers', fn (Blueprint $table) => $table->dropColumn('health_check_enabled'));
    }
};
