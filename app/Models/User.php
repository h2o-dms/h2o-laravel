<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $table = 'users';

    protected $guarded = [];

    public $timestamps = false;

    protected $hidden = [
        'password',
        'auth_code',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'datetime',
        ];
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class, 'user_id', 'id');
    }

    public function approvedJobCardExtras(): HasMany
    {
        return $this->hasMany(JobCardExtra::class, 'approved_by_id', 'id');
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

    public function createdJobCardDocuments(): HasMany
    {
        return $this->hasMany(JobCardDocument::class, 'created_by_id', 'id');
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

    public function jobCardExtrasSentToTechnician(): HasMany
    {
        return $this->hasMany(JobCardExtra::class, 'send_to_technician_id', 'id');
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

    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class, 'salesperson_id', 'id');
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

    public function updatedScheduleTimeLogs(): HasMany
    {
        return $this->hasMany(ScheduleTimeLog::class, 'updated_by_id', 'id');
    }

    public function vehicleLogs(): HasMany
    {
        return $this->hasMany(VehicleLog::class, 'user_id', 'id');
    }

    public function vehicleTypeLogs(): HasMany
    {
        return $this->hasMany(VehicleTypeLog::class, 'user_id', 'id');
    }
}