<?php

namespace App\Models;

use App\Models\Concerns\BelongsToDealer;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToDealer, HasFactory, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = true;

    protected $hidden = [
        'password',
        'admin_password',
        'auth_code',
        'admin_auth_code',
        'admin_login_hash',
        'pin',
    ];

    protected function casts(): array
    {
        return [
            'admin_date' => 'datetime',
            'admin_permissions' => 'array',
            'archived_at' => 'datetime',
            'can_access_admin' => 'boolean',
            'chat_email_notifications' => 'boolean',
            'date' => 'datetime',
            'display_order' => 'integer',
            'legacy_details' => 'array',
            'password_reset_required' => 'boolean',
            'password_reset_at' => 'datetime',
        ];
    }

    public function canAccessApp(): bool
    {
        return $this->normalizeValue($this->status) === 'active'
            && ! is_null($this->dealer_id)
            && $this->dealer?->status === 'active';
    }

    public function canAccessAdmin(): bool
    {
        return (bool) $this->can_access_admin
            && $this->normalizeValue($this->admin_status) === 'active';
    }

    public function accessLevel(): ?string
    {
        return $this->normalizeValue($this->permissions)
            ?? $this->normalizeValue($this->type);
    }

    public function operationalRole(): ?string
    {
        return $this->normalizeValue($this->type)
            ?? $this->normalizeValue($this->permissions);
    }

    public function isDealerAdministrator(): bool
    {
        return $this->accessLevel() === 'administrator';
    }

    public function isSuperAdmin(): bool
    {
        return $this->accessLevel() === 'super admin';
    }

    public function hasOperationalPermission(array|string $permissions = []): bool
    {
        if (! $this->canAccessApp()) {
            return false;
        }

        if ($this->isDealerAdministrator() || $this->isSuperAdmin()) {
            return true;
        }

        $requested = $this->normalizePermissionList($permissions);

        if ($requested === []) {
            return false;
        }

        $accessLevel = $this->accessLevel();

        return $accessLevel !== null && in_array($accessLevel, $requested, true);
    }

    public function hasAdminPermission(array|string $permissions = []): bool
    {
        if (! $this->canAccessAdmin()) {
            return false;
        }

        $requested = $this->normalizePermissionList($permissions);

        if ($requested === []) {
            return true;
        }

        $granted = $this->normalizePermissionList($this->admin_permissions ?? []);

        if ($granted === [] || in_array('*', $granted, true)) {
            return true;
        }

        return (bool) array_intersect($granted, $requested);
    }

    public function generateAdminLoginHash(?string $sessionId = null, ?string $userAgent = null): string
    {
        $parts = [
            $this->legacy_admin_id ?: $this->id,
            $sessionId ?: session()->getId(),
            $userAgent ?: request()?->userAgent(),
        ];

        return base64_encode(implode('.', array_filter($parts, static fn (mixed $value): bool => filled($value))));
    }

    /**
     * @return array<int, string>
     */
    protected function normalizePermissionList(array|string|null $permissions): array
    {
        if (is_null($permissions)) {
            return [];
        }

        if (is_string($permissions)) {
            $trimmed = trim($permissions);

            if ($trimmed === '') {
                return [];
            }

            $decoded = json_decode($trimmed, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $permissions = $decoded;
            } else {
                $permissions = str_contains($trimmed, ',')
                    ? explode(',', $trimmed)
                    : [$trimmed];
            }
        }

        return collect($permissions)
            ->map(fn (mixed $permission): ?string => $this->normalizeValue($permission))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    protected function normalizeValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = strtolower(trim($value));

        return $value === '' ? null : $value;
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class, 'user_id', 'id');
    }

    public function archivedBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'archived_by_user_id', 'id');
    }

    public function approvedJobCardExtras(): HasMany
    {
        return $this->hasMany(JobCardExtra::class, 'approved_by_id', 'id');
    }

    public function assignedReminders(): BelongsToMany
    {
        return $this->belongsToMany(
            Reminder::class,
            'reminder_user',
            'user_id',
            'reminder_id',
        )
            ->using(ReminderUser::class);
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class);
    }

    public function authoredConversationMessages(): HasMany
    {
        return $this->hasMany(ConversationMessage::class, 'author_id', 'id');
    }

    public function authoredNotes(): HasMany
    {
        return $this->hasMany(Note::class, 'author_user_id', 'id');
    }

    public function closedJobCardNotifications(): HasMany
    {
        return $this->hasMany(JobCardNotification::class, 'closed_by_id', 'id');
    }

    public function completedSchedules(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class, 'completed_by_id', 'id');
    }

    public function contactDeposits(): HasMany
    {
        return $this->hasMany(ContactDeposit::class, 'user_id', 'id');
    }

    public function conversationMemberships(): HasMany
    {
        return $this->hasMany(ConversationUser::class, 'user_id', 'id');
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(
            Conversation::class,
            'conversation_user',
            'user_id',
            'conversation_id',
        )
            ->using(ConversationUser::class)
            ->withPivot('last_read_at');
    }

    public function createdJobCardDocuments(): HasMany
    {
        return $this->hasMany(JobCardDocument::class, 'created_by_id', 'id');
    }

    public function createdLeadDocuments(): HasMany
    {
        return $this->hasMany(LeadDocument::class, 'created_by_id', 'id');
    }

    public function uploadedDocuments(): HasMany
    {
        return $this->hasMany(Document::class, 'uploaded_by_user_id', 'id');
    }

    public function createdReminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'created_by_user_id', 'id');
    }

    public function dealer(): BelongsTo
    {
        return $this->belongsTo(Dealer::class, 'dealer_id', 'id');
    }

    public function errorLogs(): HasMany
    {
        return $this->hasMany(ErrorLog::class, 'user_id', 'id');
    }

    public function jobCardExtrasAsTechnician(): HasMany
    {
        return $this->hasMany(JobCardExtra::class, 'technician_id', 'id');
    }

    public function jobCardExtrasSentToApproval(): HasMany
    {
        return $this->hasMany(JobCardExtra::class, 'send_to_approval_by_id', 'id');
    }

    public function jobCardPipelines(): HasMany
    {
        return $this->hasMany(JobCardPipeline::class, 'user_id', 'id');
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class, 'salesperson_id', 'id');
    }

    public function pageChecks(): HasMany
    {
        return $this->hasMany(PageCheck::class, 'user_id', 'id');
    }

    public function passwordResetBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'password_reset_by_user_id', 'id');
    }

    public function reminderAssignments(): HasMany
    {
        return $this->hasMany(ReminderUser::class, 'user_id', 'id');
    }

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'salesperson_id', 'id');
    }

    public function assignedVehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'salesperson_id', 'id');
    }

    public function savedViews(): HasMany
    {
        return $this->hasMany(SavedView::class, 'owner_id', 'id');
    }

    public function sharedViews(): BelongsToMany
    {
        return $this->belongsToMany(SavedView::class, 'view_user', 'user_id', 'view_id');
    }

    public function scheduleEntries(): HasMany
    {
        return $this->hasMany(ScheduleEntry::class, 'user_id', 'id');
    }

    public function scheduleTimeLogs(): HasMany
    {
        return $this->hasMany(ScheduleTimeLog::class, 'user_id', 'id');
    }

    public function targetHours(): HasMany
    {
        return $this->hasMany(TargetHour::class, 'user_id', 'id');
    }

    public function targets(): HasMany
    {
        return $this->hasMany(Target::class, 'user_id', 'id');
    }

    public function viewPreferences(): HasMany
    {
        return $this->hasMany(UserViewPreference::class, 'user_id', 'id');
    }

    public function updatedScheduleTimeLogs(): HasMany
    {
        return $this->hasMany(ScheduleTimeLog::class, 'updated_by_id', 'id');
    }

    public function vehicleLogs(): HasMany
    {
        return $this->hasMany(VehicleLog::class, 'user_id', 'id');
    }

    public function postedVehicleSupplierCreditNotes(): HasMany
    {
        return $this->hasMany(VehicleSupplierCreditNote::class, 'posted_by_user_id', 'id');
    }

    public function vehicleTypeLogs(): HasMany
    {
        return $this->hasMany(VehicleTypeLog::class, 'user_id', 'id');
    }
}
