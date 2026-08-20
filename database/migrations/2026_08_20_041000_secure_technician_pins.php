<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('users')
            ->whereNotNull('pin')
            ->where('pin', '!=', '')
            ->where('type', '!=', 'technician')
            ->update(['pin' => null]);

        DB::table('users')
            ->where('type', 'technician')
            ->whereNotNull('pin')
            ->where('pin', '!=', '')
            ->orderBy('id')
            ->chunkById(100, function ($users): void {
                foreach ($users as $user) {
                    $pin = (string) $user->pin;

                    if (Str::startsWith($pin, ['$2y$', '$argon2'])) {
                        continue;
                    }

                    DB::table('users')
                        ->where('id', $user->id)
                        ->update(['pin' => Hash::make($pin)]);
                }
            });
    }

    public function down(): void
    {
        // Hashed PINs cannot be safely restored to plaintext.
    }
};
