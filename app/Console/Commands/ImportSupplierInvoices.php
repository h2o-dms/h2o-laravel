<?php

namespace App\Console\Commands;

use App\Invoices\IncomingInvoices;
use App\Invoices\ReadSupplierInvoice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\IMAP;

final class ImportSupplierInvoices extends Command
{
    protected $signature = 'invoices:import-supplier-pdfs';

    protected $description = 'Read supplier PDFs from enabled inboxes and prepare them for manual approval';

    public function handle(IncomingInvoices $invoices, ReadSupplierInvoice $reader): int
    {
        $lock = Cache::lock('supplier-invoice-inboxes', 900);
        if (! $lock->get()) {
            return self::SUCCESS;
        }
        try {
            $inboxes = DB::table('invoice_inboxes')->join('dealers', 'dealers.id', '=', 'invoice_inboxes.dealer_id')
                ->where('invoice_inboxes.enabled', true)->where('dealers.status', 'active')
                ->get(['invoice_inboxes.dealer_id', 'invoice_inboxes.address', 'invoice_inboxes.folder']);
            if ($inboxes->isEmpty()) {
                return self::SUCCESS;
            }

            $error = false;
            if (config('invoice-inbox.imap_user')) {
                try {
                    $client = $this->connect();
                    $client->connect();
                    try {
                        $token = (string) config('invoice-inbox.route_token');
                        $routes = $inboxes->whereNull('folder')->pluck('dealer_id', 'address')->all();
                        $folders = $inboxes->whereNotNull('folder')->pluck('dealer_id', 'folder')->all();
                        if ($routes && preg_match('/\A[a-f0-9]{64}\z/', $token) === 1 && ! isset($folders['INBOX'])) {
                            $folders['INBOX'] = null;
                        } elseif ($routes) {
                            $this->components->warn('Routed invoice addresses require a routing token and an unassigned INBOX folder.');
                            $error = true;
                        }
                        foreach ($folders as $name => $dealer) {
                            try {
                                $this->scan($client, (string) $name, $dealer, $routes, $token, $invoices);
                            } catch (Throwable $exception) {
                                $this->components->warn('A supplier invoice folder could not be read. Its messages remain in the mailbox.');
                                logger()->warning('Supplier invoice folder failed.', ['dealer_id' => $dealer, 'failure' => $exception::class]);
                                $error = true;
                            }
                        }
                    } finally {
                        $client->disconnect();
                    }
                } catch (Throwable $exception) {
                    $this->components->warn('Supplier invoice mailbox could not be reached.');
                    logger()->warning('Supplier invoice mailbox failed.', ['failure' => $exception::class]);
                    $error = true;
                }
            }
            if (config('invoice-inbox.openai_key')) {
                $rows = DB::table('incoming_invoices')->whereIn('dealer_id', $inboxes->pluck('dealer_id'))
                    ->where('status', 'queued')->orderBy('id')->limit(5)->get(['id', 'dealer_id', 'revision']);
                foreach ($rows as $row) {
                    $reader->handle($row);
                }
            }

            return $error ? self::FAILURE : self::SUCCESS;
        } finally {
            $lock->release();
        }
    }

    private function connect(): Client
    {
        $config = config('invoice-inbox');
        $account = ['host' => $config['imap_host'], 'username' => $config['imap_user'], 'password' => $config['imap_password']];
        if ($config['google_refresh_token']) {
            $response = Http::asForm()->connectTimeout(10)->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'refresh_token', 'client_id' => $config['google_client_id'],
                'client_secret' => $config['google_client_secret'], 'refresh_token' => $config['google_refresh_token'],
            ])->throw()->json();
            $account['host'] = 'imap.gmail.com';
            $account['password'] = $response['access_token'] ?? throw new RuntimeException('Missing Google access token.');
            $account['authentication'] = 'oauth';
        }

        return (new ClientManager)->make($account + [
            'protocol' => 'imap', 'port' => 993, 'encryption' => 'ssl', 'validate_cert' => true, 'timeout' => 20,
        ]);
    }

    private function scan(Client $client, string $name, ?int $dealer, array $routes, string $token, IncomingInvoices $invoices): void
    {
        $folder = $client->getFolderByPath($name) ?? throw new RuntimeException('Invoice folder was not found.');
        $status = $folder->status();
        $validity = (int) ($status['uidvalidity'] ?? 0);
        $next = (int) ($status['uidnext'] ?? 0);
        if (! $validity || ! $next) {
            throw new RuntimeException('Invoice folder identifiers unavailable.');
        }
        $account = config('invoice-inbox');
        $host = $account['google_refresh_token'] ? 'imap.gmail.com' : $account['imap_host'];
        $key = hash('sha256', strtolower($host)."\0".strtolower($account['imap_user'])."\0".$name);
        $last = (int) DB::table('invoice_mailbox_cursors')->where('folder_key', $key)->where('uid_validity', $validity)->value('last_uid');
        $end = min($last + 2000, $next - 1);
        if ($end <= $last) {
            return;
        }

        $range = ($last + 1).':'.$end;
        $uids = $folder->query()->setSequence(IMAP::ST_UID)->where('CUSTOM UID '.$range)->search()->sort(SORT_NUMERIC)->take(10);
        foreach ($uids as $uid) {
            $uid = (int) $uid;
            $sizes = (array) $client->getConnection()->sizes($uid)->validatedData();
            $size = (int) ($sizes[$uid] ?? 0);
            if ($size > 30_000_000) {
                $this->components->warn('A supplier invoice email exceeds 30 MB. Retrieve it directly from the mailbox.');
            } elseif ($size > 0) {
                $message = $folder->query()->leaveUnread()->getMessageByUid($uid);
                $recipient = $dealer === null ? $this->routedRecipient($message->getHeader()?->raw ?? '', $token) : null;
                $target = $dealer ?? ($routes[$recipient ?? ''] ?? null);
                if ($target !== null) {
                    foreach ($message->getAttachments() as $attachment) {
                        $invoices->receive((int) $target, (string) $attachment->getName(), (string) $attachment->getContent(), $dealer === null ? null : $name, true, $recipient);
                    }
                }
            }
            $last = $uid;
            $this->advance($key, $validity, $last);
        }
        if ($uids->count() < 10 && $end > $last) {
            $this->advance($key, $validity, $end);
        }
    }

    private function advance(string $key, int $validity, int $uid): void
    {
        DB::table('invoice_mailbox_cursors')->upsert([[
            'folder_key' => $key, 'uid_validity' => $validity, 'last_uid' => $uid,
        ]], ['folder_key'], ['uid_validity', 'last_uid']);
    }

    private function routedRecipient(string $headers, string $token): ?string
    {
        $headers = preg_replace('/\r?\n[ \t]+/', ' ', $headers);
        if (preg_match_all('/^X-H2O-Invoice-Route:[ \t]*([^\r\n]*)/mi', $headers, $stamp) !== 1
            || ! hash_equals($token, trim($stamp[1][0]))
            || preg_match_all('/^X-Gm-Original-To:[ \t]*([^\r\n]*)/mi', $headers, $address) !== 1) {
            return null;
        }

        return strtolower(trim($address[1][0]));
    }
}
