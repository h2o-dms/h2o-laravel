<?php

namespace Tests\Unit;

use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\ConversationUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Database\Eloquent\SoftDeletes;
use Tests\TestCase;

class ConversationRelationshipsTest extends TestCase
{
    public function test_conversation_participants_use_the_custom_pivot_and_expected_keys(): void
    {
        $relation = (new Conversation)->participants();

        self::assertInstanceOf(BelongsToMany::class, $relation);
        self::assertSame('conversation_user', $relation->getTable());
        self::assertSame('conversation_id', $relation->getForeignPivotKeyName());
        self::assertSame('user_id', $relation->getRelatedPivotKeyName());
        self::assertSame(ConversationUser::class, $relation->getPivotClass());
        self::assertContains('last_read_at', $relation->getPivotColumns());
    }

    public function test_user_conversations_reverse_the_pivot_keys(): void
    {
        $relation = (new User)->conversations();

        self::assertSame('user_id', $relation->getForeignPivotKeyName());
        self::assertSame('conversation_id', $relation->getRelatedPivotKeyName());
        self::assertSame(ConversationUser::class, $relation->getPivotClass());
    }

    public function test_message_relations_and_soft_delete_contract_are_explicit(): void
    {
        $message = new ConversationMessage;

        self::assertSame('author_id', $message->author()->getForeignKeyName());
        self::assertSame('conversation_id', $message->conversation()->getForeignKeyName());
        self::assertContains(SoftDeletes::class, class_uses_recursive($message));
    }

    public function test_conversation_user_is_a_non_incrementing_pivot(): void
    {
        $membership = new ConversationUser;

        self::assertInstanceOf(Pivot::class, $membership);
        self::assertSame('conversation_user', $membership->getTable());
        self::assertFalse($membership->getIncrementing());
        self::assertFalse($membership->usesTimestamps());
    }
}
