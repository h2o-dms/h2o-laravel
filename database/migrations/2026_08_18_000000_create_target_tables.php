<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('target_fields')) {
            Schema::create('target_fields', function (Blueprint $table): void {
                $table->integer('id', autoIncrement: true);
                $table->string('name', 50);
                $table->enum('type', ['sales', 'service', 'parts', 'aftersales']);
                $table->enum('unit', ['units', 'currency', 'hours', 'percentage']);
                $table->enum('calculation', ['sum', 'mean', 'median', 'mode', 'min', 'max'])->nullable();
                $table->enum('status', ['active', 'archived', 'deleted'])->default('active');
            });
        }

        if (! Schema::hasTable('targets')) {
            Schema::create('targets', function (Blueprint $table): void {
                $table->integer('id', autoIncrement: true);
                $table->integer('dealer_id');
                $table->year('year');
                $table->smallInteger('month');
                $table->integer('field_id');
                $table->integer('user_id')->nullable();
                $table->integer('split_id');
                $table->decimal('value', 10, 2)->default(0);

                // MySQL unique indexes treat NULL values as distinct. This keeps the
                // legacy aggregate user (0) unique after it is normalized to NULL.
                $table->integer('user_dimension_key')
                    ->storedAs('COALESCE(user_id, 0)');

                $table->index('dealer_id');
                $table->index('field_id');
                $table->index('user_id');
                $table->unique(
                    ['dealer_id', 'year', 'month', 'field_id', 'user_dimension_key', 'split_id'],
                    'targets_dimension_unique',
                );
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('targets');
        Schema::dropIfExists('target_fields');
    }
};
