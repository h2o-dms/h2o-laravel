import type { PageProps } from '@inertiajs/core';

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    dealer_id: number | null;
    operational_role: string | null;
    access_level: string | null;
    can_access_admin: boolean;
    admin_permissions: string[];
}

export interface AuthProps {
    area: 'app' | 'admin';
    user: AuthUser | null;
    can: {
        admin_view_dealers: boolean;
        admin_manage_plans: boolean;
        admin_manage_mail: boolean;
        admin_manage_branding: boolean;
        admin_manage_catalogue: boolean;
        admin_manage_dealer_imports: boolean;
        admin_manage_dealers: boolean;
        view_contacts: boolean;
        create_contacts: boolean;
        view_costs: boolean;
        manage_costs: boolean;
        view_leads: boolean;
        create_leads: boolean;
        view_parts: boolean;
        manage_parts: boolean;
        view_part_purchases: boolean;
        create_part_purchases: boolean;
        view_part_sales: boolean;
        create_part_sales: boolean;
        view_financial_documents: boolean;
        view_overheads: boolean;
        create_overheads: boolean;
        view_quotes: boolean;
        create_quotes: boolean;
        view_job_cards: boolean;
        view_technician_job_cards: boolean;
        view_scheduler: boolean;
        view_vehicle_sales: boolean;
        create_vehicle_sales: boolean;
        view_vehicles: boolean;
        create_vehicles: boolean;
        manage_views: boolean;
        manage_uploader: boolean;
        manage_integrations: boolean;
        manage_users: boolean;
        manage_technicians: boolean;
        manage_vat_rates: boolean;
        manage_payment_partners: boolean;
        manage_job_card_pipelines: boolean;
        manage_health_checks: boolean;
        manage_keyboards: boolean;
        manage_stock_lists: boolean;
        manage_vehicle_categories: boolean;
        manage_custom_fields: boolean;
        manage_email_templates: boolean;
        manage_dealer_info: boolean;
        manage_targets: boolean;
        view_reports: boolean;
        view_profit_loss: boolean;
        view_performance_dashboard: boolean;
        manage_automations: boolean;
        view_reminders: boolean;
        use_chat: boolean;
    };
    home_url: string;
    logout_url: string;
}

export interface DealerProps {
    onboarding_pending?: boolean;
    id: number;
    name: string;
    currency: string | null;
    icon_url: string | null;
}

export interface AppPageProps extends PageProps {
    branding: { system_icon_url: string | null };
    auth: AuthProps;
    dealer: DealerProps | null;
    xero_connected: boolean;
    impersonation: {
        active: boolean;
        stop_url: string;
    } | null;
    flash: {
        status: string | null;
        error: string | null;
        temporary_password: string | null;
        temporary_password_for: string | null;
        xero_export: { url: string; review_url: string | null } | null;
        xero_review_url: string | null;
    };
    locale: {
        timezone: string;
    };
    communications: {
        notifications: {
            unread_count: number;
            latest: InternalNotification[];
        };
        chat_unread_count: number;
    };
}

export interface InternalNotification {
    id: number;
    type: string;
    title: string;
    body: string | null;
    link: string | null;
    data: Record<string, unknown>;
    read_at: string | null;
    created_at: string;
}
