<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ([
            'quote_info' => fn (Blueprint $table) => $table->text('quote_info')->nullable(),
            'cost_id' => fn (Blueprint $table) => $table->unsignedBigInteger('cost_id')->nullable(),
            'cost_quantity' => fn (Blueprint $table) => $table->decimal('cost_quantity', 5, 2)->default(1),
        ] as $column => $add) {
            if (! Schema::hasColumn('health_items', $column)) {
                Schema::table('health_items', $add);
            }
        }
        if (! Schema::hasColumn('quotes_lines', 'health_severity')) {
            Schema::table('quotes_lines', fn (Blueprint $table) => $table->string('health_severity', 10)->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('quotes_lines', fn (Blueprint $table) => $table->dropColumn('health_severity'));
        Schema::table('health_items', fn (Blueprint $table) => $table->dropColumn(['quote_info', 'cost_id', 'cost_quantity']));
    }
};
