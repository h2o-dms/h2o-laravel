<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('job_card_pipelines')->where('display_order', 0)->update(['display_order' => DB::raw('id')]);
    }

    public function down(): void {}
};
