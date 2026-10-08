<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('reports')->whereNull('created_by_user_id')->orderBy('id')
            ->chunkById(250, function ($reports): void {
                $ids = $reports->pluck('created_by')->map(fn ($id): string => trim((string) $id))
                    ->filter(fn (string $id): bool => ctype_digit($id))->unique()->all();
                $users = DB::table('users')->whereIn('id', $ids)->get(['id', 'dealer_id'])->keyBy('id');
                foreach ($reports as $report) {
                    $legacyId = trim((string) $report->created_by);
                    $creator = ctype_digit($legacyId) ? $users->get((int) $legacyId) : null;
                    if ($creator && (int) $creator->dealer_id === (int) $report->dealer_id) {
                        DB::table('reports')->where('id', $report->id)->whereNull('created_by_user_id')
                            ->update(['created_by_user_id' => $creator->id]);
                    }
                }
            });
    }

    public function down(): void
    {
        // Recovered ownership links remain valid and should survive a rollback.
    }
};
