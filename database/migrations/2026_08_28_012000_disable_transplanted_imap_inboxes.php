<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $configuredDealerIds = DB::table('integrations')
            ->where('name', 'intImapUsername')
            ->whereNotNull('value')
            ->where('value', '<>', '')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('integrations as imap_status')
                    ->whereColumn('imap_status.dealer_id', 'integrations.dealer_id')
                    ->where('imap_status.name', 'intImapStatus');
            })
            ->pluck('dealer_id');

        foreach ($configuredDealerIds as $dealerId) {
            DB::table('integrations')->updateOrInsert(
                ['dealer_id' => $dealerId, 'name' => 'intImapStatus'],
                ['value' => 'inactive'],
            );
        }
    }

    public function down(): void
    {
        // Imported inboxes must be re-enabled explicitly after rollback as well.
    }
};
