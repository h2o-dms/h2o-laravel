export interface ImportedPurchasePart {
    code: string;
    name: string;
    retail_vat: string;
    service_vat: string;
}

export interface PurchaseCsvLine {
    row: number;
    part_id: number | null;
    part_code: string;
    part_name: string;
    qty: string;
    unit_cost_net: string;
    vat_rate: string;
    additional_description: string;
    retail_price: string;
    new_part: ImportedPurchasePart | null;
    source_net: string;
    calculated_net: string;
    rounding_difference: string;
}
