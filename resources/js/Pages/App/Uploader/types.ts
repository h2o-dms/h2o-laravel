export interface UploaderVehicle {
    id: number; registration: string; stock_number: number; display_name: string; make: string; model: string;
    colour: string | null; derivative: string | null; odometer: number | null; odometer_type: string;
    retail_price: number; website_price: number | null; image: string | null; advertise: boolean;
    key_location: string | number | null; days_in_stock: number | null; status_label: string;
    url: string; vehicle_url: string;
}
export interface PhotoCollection {
    revision: string;
    items: Array<{ name: string; url: string | null }>;
}
