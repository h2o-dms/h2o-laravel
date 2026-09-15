<?php

namespace App\Sales;

enum VehicleSaleStatus: string
{
    case AwaitingInvoice = 'awaiting invoice';
    case AwaitingApproval = 'awaiting approval';
    case Sold = 'sold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::AwaitingInvoice => self::AwaitingApproval,
            self::AwaitingApproval => self::Sold,
            default => null,
        };
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::AwaitingInvoice, self::AwaitingApproval], true);
    }

    public static function allowsTransition(?string $current, string $target): bool
    {
        $targetStatus = self::tryFrom($target);

        if ($targetStatus === null) {
            return false;
        }

        if ($current === null) {
            return $targetStatus === self::AwaitingInvoice;
        }

        $currentStatus = self::tryFrom($current);

        return $currentStatus?->isEditable() === true
            && ($targetStatus === $currentStatus || $targetStatus === $currentStatus->next());
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function options(): array
    {
        return array_map(
            static fn (self $status): array => ['value' => $status->value, 'label' => $status->label()],
            self::cases(),
        );
    }

    /** @return array<int, array{value:string,label:string}> */
    public static function editableOptions(): array
    {
        return collect(self::cases())
            ->reject(fn (self $status): bool => $status === self::Cancelled)
            ->map(fn (self $status): array => ['value' => $status->value, 'label' => $status->label()])
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return array<int, string> */
    public static function editableValues(): array
    {
        return array_column(self::editableOptions(), 'value');
    }
}
