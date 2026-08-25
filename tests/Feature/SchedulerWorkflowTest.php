<?php

namespace Tests\Feature;

use App\Models\User;
use App\Scheduler\SaveScheduleEntry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

final class SchedulerWorkflowTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createTenantTestSchema();
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->text('instructions')->nullable();
            $table->text('job_description')->nullable();
        });
        Schema::create('job_cards_faults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->text('description');
        });
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_id');
            $table->foreignId('user_id');
            $table->timestamp('created_date');
            $table->timestamp('start');
            $table->unsignedInteger('length');
            $table->text('details')->nullable();
            $table->string('status')->default('active');
            $table->foreignId('completed_by_id')->nullable();
        });
    }

    public function test_scheduler_stores_utc_and_allows_technician_overlap(): void
    {
        $actor = $this->records();
        $save = app(SaveScheduleEntry::class);
        $payload = ['job_card_id' => 50, 'technician_id' => 11, 'start' => '2026-08-25T10:30', 'length' => 90, 'details' => 'Service', 'status' => 'active'];

        $first = $save->handle($payload, $actor);
        $second = $save->handle([...$payload, 'details' => 'Overlapping task'], $actor);

        $this->assertSame('2026-08-25 09:30:00', $first->start->format('Y-m-d H:i:s'));
        $this->assertSame($first->start->toDateTimeString(), $second->start->toDateTimeString());
        $this->assertDatabaseCount('schedules', 2);
    }

    private function records(): User
    {
        DB::table('dealers')->insert(['id' => 1, 'name' => 'Dealer', 'email' => 'dealer@example.test', 'contact_number' => '1']);
        DB::table('users')->insert([
            ['id' => 10, 'name' => 'Service Manager', 'email' => 'manager@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'service manager', 'type' => 'service manager', 'dealer_id' => 1],
            ['id' => 11, 'name' => 'Technician', 'email' => 'tech@example.test', 'password' => 'x', 'status' => 'active', 'permissions' => 'technician', 'type' => 'technician', 'dealer_id' => 1],
        ]);
        DB::table('job_cards')->insert(['id' => 50, 'dealer_id' => 1, 'number' => 100, 'status' => 'active']);

        return User::query()->findOrFail(10);
    }
}
