export interface ExtractedInvoiceLine {
    description?: string | null;
    code?: string | null;
    quantity?: number | string | null;
    unitNet?: number | string | null;
    net?: number | string | null;
    retailPrice?: number | string | null;
    vatRate?: number | string | null;
    deliveryNote?: string | null;
}

export interface ExtractedInvoice {
    supplier?: string | null;
    reference?: string | null;
    date?: string | null;
    currency?: string | null;
    total?: number | string | null;
    net?: number | string | null;
    vat?: number | string | null;
    registration?: string | null;
    vin?: string | null;
    make?: string | null;
    model?: string | null;
    trim?: string | null;
    lines?: ExtractedInvoiceLine[];
}

export interface IncomingInvoicePrefill {
    id: number;
    revision: number;
    filename: string;
    review_url: string;
    pdf_url: string;
    vehicle_vat_url?: string | null;
    draft: ExtractedInvoice;
    part_matches?: Record<string, { id: number; code: string; name: string } | null>;
    can_create_parts?: boolean;
}
