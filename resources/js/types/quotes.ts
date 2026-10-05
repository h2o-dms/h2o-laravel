export type QuoteTradeIn = Record<string, string | number | null> & { reg: string };

export interface QuoteWorkflow {
    conversion: { type: string; id: number; url: string | null } | null;
    convert_url: string | null; contact_url: string | null; contact_matches_url: string;
    contact: { id: number; name: string } | null;
    can_sale: boolean; can_job: boolean; can_parts: boolean;
    vehicles: { id: number; name: string }[];
    salespeople: { id: number; name: string }[]; salesperson_id: number | null;
    vat_types: { id: number; name: string; scheme: string }[];
    trade_in_vehicle_types: { id: number; name: string }[];
    trade_in_vat_types: { id: number; name: string }[];
}
