<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->string('kind', 20)->default('person')->after('id')->index();
        });

        DB::table('contacts')
            ->select(['id', 'first_name', 'last_name', 'name'])
            ->whereNotNull('name')
            ->where('name', '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($contacts): void {
                $companyIds = $contacts
                    ->filter(function (object $contact): bool {
                        $companyName = mb_strtolower(trim((string) $contact->name));
                        $personName = mb_strtolower(trim(implode(' ', array_filter([
                            $contact->first_name,
                            $contact->last_name,
                        ]))));

                        return $companyName !== '' && $companyName !== $personName;
                    })
                    ->pluck('id');

                if ($companyIds->isNotEmpty()) {
                    DB::table('contacts')->whereIn('id', $companyIds)->update(['kind' => 'company']);
                }
            });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropIndex(['kind']);
            $table->dropColumn('kind');
        });
    }
};
