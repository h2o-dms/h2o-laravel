<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\Reminder;
use App\Models\ReminderUser;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Tests\TestCase;

class ReminderRelationshipsTest extends TestCase
{
    public function test_reminder_has_expected_owner_relations_and_casts(): void
    {
        $reminder = new Reminder;

        $this->assertInstanceOf(BelongsTo::class, $reminder->dealer());
        $this->assertSame('dealer_id', $reminder->dealer()->getForeignKeyName());

        $this->assertInstanceOf(BelongsToMany::class, $reminder->assignedUsers());
        $this->assertSame('reminder_user', $reminder->assignedUsers()->getTable());
        $this->assertSame('reminder_id', $reminder->assignedUsers()->getForeignPivotKeyName());
        $this->assertSame('user_id', $reminder->assignedUsers()->getRelatedPivotKeyName());

        $this->assertInstanceOf(BelongsTo::class, $reminder->createdByUser());
        $this->assertSame('created_by_user_id', $reminder->createdByUser()->getForeignKeyName());

        $this->assertSame('datetime', $reminder->getCasts()['due_at']);
        $this->assertSame('boolean', $reminder->getCasts()['email_notifications']);
        $this->assertSame('datetime', $reminder->getCasts()['email_sent_at']);
    }

    public function test_linked_object_is_polymorphic_with_legacy_aliases(): void
    {
        $relation = (new Reminder)->linkedObject();

        $this->assertInstanceOf(MorphTo::class, $relation);
        $this->assertSame('linked_object_type', $relation->getMorphType());
        $this->assertSame('linked_object_id', $relation->getForeignKeyName());
        $this->assertSame([
            'vehicle' => Vehicle::class,
            'sale' => Sale::class,
            'jobcard' => JobCard::class,
            'contact' => Contact::class,
            'lead' => Lead::class,
            'quote' => Quote::class,
        ], Relation::morphMap());
    }

    public function test_users_and_dealer_expose_reminder_collections(): void
    {
        $this->assertInstanceOf(HasMany::class, (new Dealer)->reminders());
        $this->assertSame('dealer_id', (new Dealer)->reminders()->getForeignKeyName());

        $this->assertInstanceOf(BelongsToMany::class, (new User)->assignedReminders());
        $this->assertSame('reminder_user', (new User)->assignedReminders()->getTable());
        $this->assertSame('user_id', (new User)->assignedReminders()->getForeignPivotKeyName());
        $this->assertSame('reminder_id', (new User)->assignedReminders()->getRelatedPivotKeyName());

        $this->assertInstanceOf(HasMany::class, (new User)->createdReminders());
        $this->assertSame('created_by_user_id', (new User)->createdReminders()->getForeignKeyName());
    }

    public function test_reminder_user_is_a_non_incrementing_pivot(): void
    {
        $assignment = new ReminderUser;

        $this->assertSame('reminder_user', $assignment->getTable());
        $this->assertFalse($assignment->getIncrementing());
        $this->assertFalse($assignment->usesTimestamps());
        $this->assertInstanceOf(BelongsTo::class, $assignment->reminder());
        $this->assertInstanceOf(BelongsTo::class, $assignment->user());
    }

    public function test_every_supported_linked_model_exposes_reminders(): void
    {
        foreach ([new Vehicle, new Sale, new JobCard, new Contact, new Lead] as $model) {
            $relation = $model->reminders();

            $this->assertInstanceOf(MorphMany::class, $relation);
            $this->assertSame('linked_object_type', $relation->getMorphType());
            $this->assertSame('linked_object_id', $relation->getForeignKeyName());
        }
    }
}
