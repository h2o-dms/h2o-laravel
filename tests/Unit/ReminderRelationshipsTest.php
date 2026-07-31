<?php

namespace Tests\Unit;

use App\Models\Contact;
use App\Models\Dealer;
use App\Models\JobCard;
use App\Models\Lead;
use App\Models\Reminder;
use App\Models\Sale;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

        $this->assertInstanceOf(BelongsTo::class, $reminder->forUser());
        $this->assertSame('for_user_id', $reminder->forUser()->getForeignKeyName());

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
        ], Relation::morphMap());
    }

    public function test_users_and_dealer_expose_reminder_collections(): void
    {
        $this->assertInstanceOf(HasMany::class, (new Dealer)->reminders());
        $this->assertSame('dealer_id', (new Dealer)->reminders()->getForeignKeyName());

        $this->assertInstanceOf(HasMany::class, (new User)->assignedReminders());
        $this->assertSame('for_user_id', (new User)->assignedReminders()->getForeignKeyName());

        $this->assertInstanceOf(HasMany::class, (new User)->createdReminders());
        $this->assertSame('created_by_user_id', (new User)->createdReminders()->getForeignKeyName());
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
