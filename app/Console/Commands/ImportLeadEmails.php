<?php

namespace App\Console\Commands;

use App\Integrations\DealerIntegrationSettings;
use App\Leads\InboundEmail\LeadMailboxClient;
use App\Leads\InboundEmail\ProcessInboundLeadEmail;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportLeadEmails extends Command
{
    protected $signature = 'leads:import-emails {--dealer= : Import one dealer only} {--limit=100 : Maximum unread messages per dealer}';

    protected $description = 'Import unread lead emails from each dealer IMAP inbox';

    public function handle(
        DealerIntegrationSettings $settings,
        LeadMailboxClient $mailbox,
        ProcessInboundLeadEmail $processor,
    ): int {
        $dealerOption = $this->option('dealer');
        $dealerIds = filled($dealerOption)
            ? [(int) $dealerOption]
            : $settings->configuredImapDealerIds();
        $limit = max(1, min(1000, (int) $this->option('limit')));
        $failed = 0;
        $processed = 0;

        foreach ($dealerIds as $dealerId) {
            $account = $settings->imapAccount($dealerId);
            if (! $account) {
                $this->components->warn("Dealer {$dealerId}: IMAP is inactive or incomplete.");

                continue;
            }

            $lock = Cache::lock("lead-email-import:dealer:{$dealerId}", 300);
            if (! $lock->get()) {
                $this->components->info("Dealer {$dealerId}: another import is already running.");

                continue;
            }

            try {
                $count = $mailbox->consume(
                    $account,
                    fn ($message): bool => $processor->handle($dealerId, $message),
                    $limit,
                );
                $processed += $count;
                $this->components->info("Dealer {$dealerId}: {$count} message(s) processed.");
            } catch (Throwable $exception) {
                Log::withContext(['dealer_id' => $dealerId]);
                report($exception);
                $failed++;
                $this->components->error("Dealer {$dealerId}: import failed.");
            } finally {
                Log::withoutContext(['dealer_id']);
                $lock->release();
            }
        }

        $this->components->info("Lead email import complete: {$processed} processed, {$failed} dealer(s) failed.");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
