<?php

namespace App\Sales\Financials;

final class SaleFinancialCalculation
{
    /**
     * @param  array<string, int>  $amounts
     */
    public function __construct(
        public readonly SaleFinancialInput $input,
        public readonly array $amounts,
        public readonly int $version,
    ) {}

    /** @return array<string, int|string|null> */
    public function toDatabase(): array
    {
        $values = [
            'vat_type_id' => $this->input->vatTypeId,
            'currency' => $this->input->currency,
            'jurisdiction' => $this->input->jurisdiction,
            'vat_scheme' => $this->input->vatScheme->value,
            'sale_vat_rate' => $this->input->saleVatRate,
            'margin_vat_rate' => $this->input->marginVatRate,
            'calculation_version' => $this->version,
            'input_hash' => hash('sha256', json_encode($this->input->toArray(), JSON_THROW_ON_ERROR)),
        ];

        foreach ($this->amounts as $key => $cents) {
            $values[$key] = DecimalMoney::decimal($cents);
        }

        return $values;
    }
}
