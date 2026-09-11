<?php

namespace Tests\Unit;

use App\Models\Apr;
use App\Models\Dealer;
use App\Models\Lead;
use App\Models\LeadDocument;
use App\Models\Quote;
use App\Models\QuoteTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Tests\TestCase;

class QuoteDomainRelationshipsTest extends TestCase
{
    public function test_quote_configuration_has_expected_casts_and_relations(): void
    {
        $quote = new Quote;
        $dealer = new Dealer;
        $apr = new Apr;

        self::assertSame('integer', $quote->getCasts()['apr_id']);
        self::assertSame('integer', $quote->getCasts()['number']);
        self::assertSame('integer', $quote->getCasts()['version']);
        self::assertSame('datetime', $quote->getCasts()['printed_at']);
        self::assertSame('datetime', $quote->getCasts()['sent_at']);
        self::assertBelongsTo($quote->apr(), Apr::class, 'apr_id');
        self::assertHasMany($apr->quotes(), Quote::class, 'apr_id');
        self::assertSame('array', $dealer->getCasts()['quote']);
    }

    public function test_quote_templates_are_dealer_owned_and_cast_lines(): void
    {
        $template = new QuoteTemplate;

        self::assertSame('quote_templates', $template->getTable());
        self::assertSame('array', $template->getCasts()['lines']);
        self::assertBelongsTo($template->dealer(), Dealer::class, 'dealer_id');
        self::assertHasMany((new Dealer)->quoteTemplates(), QuoteTemplate::class, 'dealer_id');
    }

    public function test_lead_documents_have_expected_owner_relations_and_casts(): void
    {
        $document = new LeadDocument;

        self::assertSame('lead_documents', $document->getTable());
        self::assertSame('datetime', $document->getCasts()['created']);
        self::assertSame('integer', $document->getCasts()['size']);
        self::assertBelongsTo($document->lead(), Lead::class, 'lead_id');
        self::assertBelongsTo($document->dealer(), Dealer::class, 'dealer_id');
        self::assertBelongsTo($document->createdBy(), User::class, 'created_by_id');
        self::assertHasMany((new Lead)->leadDocuments(), LeadDocument::class, 'lead_id');
        self::assertHasMany((new Dealer)->leadDocuments(), LeadDocument::class, 'dealer_id');
        self::assertHasMany((new User)->createdLeadDocuments(), LeadDocument::class, 'created_by_id');
    }

    private static function assertBelongsTo(
        BelongsTo $relation,
        string $relatedClass,
        string $foreignKey,
    ): void {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }

    private static function assertHasMany(
        HasMany $relation,
        string $relatedClass,
        string $foreignKey,
    ): void {
        self::assertSame($relatedClass, $relation->getRelated()::class);
        self::assertSame($foreignKey, $relation->getForeignKeyName());
    }
}
