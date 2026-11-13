<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('integrations')
            ->where('name', 'intXeroRefreshToken')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->where('value', 'not like', 'encrypted:%')
            ->where('value', 'not like', 'enc:v1:%')
            ->eachById(function (object $row): void {
                DB::table('integrations')->where('id', $row->id)->where('value', $row->value)
                    ->update(['value' => 'encrypted:'.Crypt::encryptString($row->value)]);
            });
    }

    public function down(): void {}
};
