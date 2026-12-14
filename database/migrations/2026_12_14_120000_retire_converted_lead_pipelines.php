<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->string('status', 35)->default('active')->change());

        DB::transaction(function (): void {
            $retired = DB::table('job_card_pipelines')->where('entity', 'lead')
                ->where(function (Builder $query): void {
                    $query->where('board', 'converted')->orWhere(function (Builder $seed): void {
                        $seed->where('board', 'closed')->where('name', 'Converted')->where('display_order', 1)
                            ->where('colour', '#63C5D7')->where('is_default', false);
                    });
                });

            DB::table('leads')->whereExists(
                (clone $retired)->selectRaw('1')->whereColumn('id', 'leads.pipeline_id')->whereColumn('dealer_id', 'leads.dealer_id'),
            )->update(['pipeline_id' => null, 'pipeline_order' => 0]);

            $retired->update(['board' => 'converted', 'status' => 'deleted', 'is_default' => false]);
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->string('status', 35)->default('open')->change());
    }
};
