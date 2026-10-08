export interface ProfitLossRow {
    label: string;
    total: number;
    sales: number;
    service: number;
    children?: ProfitLossRow[];
}

export type ProfitLossDepartment = 'all' | 'sales' | 'service' | 'compare';
