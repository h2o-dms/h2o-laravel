<?php

namespace App\Jobs;

use App\Mail\ReminderDueMail;
use App\Models\ReminderEmailDelivery;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendReminderDueEmail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $deliveryId) {}

    public function uniqueId(): string
    {
        return (string) $this->deliveryId;
    }

    public function handle(): void
    {
        $delivery = ReminderEmailDelivery::query()->with(['reminder.dealer', 'user'])->findOrFail($this->deliveryId);
        if ($delivery->status === 'sent' || $delivery->reminder->status !== 'active') {
            return;
        }

        $delivery->increment('attempts');
        Mail::to($delivery->user->email)->send(new ReminderDueMail($delivery->reminder, $delivery->user));
        $delivery->update(['status' => 'sent', 'sent_at' => now('UTC'), 'error' => null]);

        if (! $delivery->reminder->emailDeliveries()->where('status', '!=', 'sent')->exists()) {
            $delivery->reminder->update(['email_sent_at' => now('UTC')]);
        }
    }

    public function failed(?Throwable $exception): void
    {
        ReminderEmailDelivery::query()->whereKey($this->deliveryId)->update([
            'status' => 'failed',
            'error' => $exception?->getMessage(),
        ]);
    }
}
