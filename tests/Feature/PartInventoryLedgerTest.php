<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Models\Part;
use App\Models\User;
use App\Parts\PartInventoryLedger;
use App\Parts\PartMovementType;
use App\Sales\Financials\MoneyBreakdown;
use DateTimeImmutable;
use DomainException;
use Tests\Feature\Concerns\CreatesTenantTestSchema;
use Tests\TestCase;

class PartInventoryLedgerTest extends TestCase
{
    use CreatesTenantTestSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createTenantTestSchema();
    }

    public function test_movement_updates_stock_and_snapshots_cost_once(): void
    {
        $dealer = Dealer::factory()->create();
        $user = User::factory()->forDealer($dealer)->create();
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'LEDGER-1',
            'name' => 'Ledger part',
            'stock' => '5.000',
        ]);
        $ledger = new PartInventoryLedger;

        $movement = $ledger->post(
            part: $part,
            type: PartMovementType::RetailSale,
            quantity: '-2.250',
            idempotencyKey: 'part-sale-line:55',
            occurredAt: new DateTimeImmutable('2026-08-20 10:00:00'),
            unitCost: new MoneyBreakdown('10.00', '2.30', '12.30'),
            unitCostVatRate: '23.00',
            sourceType: 'part_sale',
            sourceId: 12,
            sourceLineId: 55,
            postedBy: $user,
        );

        self::assertSame('-2.250', $movement->quantity);
        self::assertSame('2.750', $movement->balance_after);
        self::assertSame('10.00', $movement->unit_cost_net);
        self::assertSame('2.30', $movement->unit_cost_vat);
        self::assertSame('12.30', $movement->unit_cost_gross);
        self::assertSame('2.750', $part->refresh()->stock);
        self::assertNotNull($part->last_sold);

        $sameMovement = $ledger->post(
            part: $part,
            type: PartMovementType::RetailSale,
            quantity: '-2.250',
            idempotencyKey: 'part-sale-line:55',
            occurredAt: new DateTimeImmutable('2026-08-20 10:00:00'),
        );

        self::assertSame($movement->id, $sameMovement->id);
        self::assertSame('2.750', $part->refresh()->stock);
        $this->assertDatabaseCount('part_inventory_movements', 1);
    }

    public function test_movement_cannot_exceed_the_allowed_negative_balance(): void
    {
        $dealer = Dealer::factory()->create();
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'LEDGER-2',
            'name' => 'Protected stock',
            'stock' => '1.000',
        ]);

        $this->expectException(DomainException::class);

        (new PartInventoryLedger)->post(
            part: $part,
            type: PartMovementType::RetailSale,
            quantity: '-1.500',
            idempotencyKey: 'part-sale-line:56',
            occurredAt: new DateTimeImmutable('2026-08-20 10:00:00'),
        );
    }

    public function test_configured_tolerance_can_allow_a_controlled_negative_balance(): void
    {
        $dealer = Dealer::factory()->create();
        $part = Part::query()->create([
            'dealer_id' => $dealer->id,
            'status' => 'active',
            'code' => 'LEDGER-3',
            'name' => 'Tolerance stock',
            'stock' => '1.000',
        ]);

        (new PartInventoryLedger)->post(
            part: $part,
            type: PartMovementType::RetailSale,
            quantity: '-1.500',
            idempotencyKey: 'part-sale-line:57',
            occurredAt: new DateTimeImmutable('2026-08-20 10:00:00'),
            minimumBalance: '-2.000',
        );

        self::assertSame('-0.500', $part->refresh()->stock);
    }
}
