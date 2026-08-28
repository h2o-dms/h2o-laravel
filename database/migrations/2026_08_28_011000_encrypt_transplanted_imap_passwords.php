<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('integrations')
            ->where('name', 'intImapPassword')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->orderBy('id')
            ->each(function (object $integration): void {
                if (str_starts_with((string) $integration->value, 'encrypted:')) {
                    return;
                }

                DB::table('integrations')->where('id', $integration->id)->update([
                    'value' => 'encrypted:'.Crypt::encryptString((string) $integration->value),
                ]);
            });
    }

    public function down(): void
    {
        // Secrets remain encrypted on rollback.
    }
};
