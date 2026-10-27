import type { CustomFieldDefinition } from './custom-fields';

export interface NamedVehicleOption {
    id: number;
    name: string;
}

export interface ModelOption {
    id: number;
    make: string;
    name: string;
}

export interface VehicleTypeOption extends NamedVehicleOption {
    type: string;
}

export interface VatOption extends NamedVehicleOption {
    rate: number;
    scheme?: string;
}

export interface KeyboardOption extends NamedVehicleOption {
    positions: number;
}

export interface VehicleFormOptions {
    models: ModelOption[];
    vehicle_types: VehicleTypeOption[];
    stock_lists: NamedVehicleOption[];
    vat_types: VatOption[];
    keyboards: KeyboardOption[];
    fuel_types: string[];
    body_types: string[];
    salespeople: NamedVehicleOption[];
}

export interface TradeInVehicleFormData {
    id: number | null;
    registration: string;
    chassis: string;
    model_id: number | null;
    make_name: string;
    model_name: string;
    trim: string;
    reg_book: string;
    date_bought: string;
    vat_type_id: number | null;
    vehicle_type_id: number | null;
    category_id: number | null;
    price_check: string;
    salesperson_id: number | null;
    purchase_price: number;
    sticker_price: number;
    ready_for_sale: boolean;
    colour: string;
    engine: string;
    emissions: string;
    body: string;
    year: number | null;
    first_reg: string | null;
    nct_expiry: string | null;
    fuel: string;
    odometer: number;
    odometer_type: string;
    key_location: number | null;
    key_position: number | null;
    advertise: boolean;
    imported: boolean;
    import_data: {
        original_registration?: string;
        currency?: string;
        price?: number | null;
        exchange_rate?: number | null;
    };
    owners: number | null;
    doors: number | null;
    bhp: number | null;
    mpg: number | null;
    seats: number | null;
    transmission: string;
    custom_fields: Record<string, string | null>;
}

export interface TradeInSetup {
    enabled: boolean;
    vehicle: Omit<TradeInVehicleFormData, 'custom_fields'>;
    options: VehicleFormOptions;
    motorcheck: {
        enabled: boolean;
        lookup_url: string;
    };
    custom_fields: CustomFieldDefinition[];
}
