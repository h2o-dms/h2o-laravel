<?php

namespace App\Admin;

use App\Models\AdminAuditLog;
use App\Models\Dealer;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

final class AdminAuditLogger
{
    /** @param array<string, mixed> $metadata */
    public function record(
        Request $request,
        string $action,
        Model|string|null $subject = null,
        ?Dealer $dealer = null,
        array $metadata = [],
    ): AdminAuditLog {
        $actor = $request->user('admin');

        return AdminAuditLog::query()->create([
            'actor_user_id' => $actor instanceof User ? $actor->getKey() : null,
            'dealer_id' => $dealer?->getKey(),
            'action' => $action,
            'subject_type' => $subject instanceof Model ? $subject::class : $subject,
            'subject_id' => $subject instanceof Model ? $subject->getKey() : null,
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
        ]);
    }
}
