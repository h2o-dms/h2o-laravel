<?php

namespace App\Support;

final class LegacyForeignKeyRules
{
    /**
     * @return array<string, string>
     */
    public static function belongsToOverrides(): array
    {
        return [
            'conversation_messages.author_id' => 'users',
            'contents.site_id' => 'sites',
            'dealers.subscription_id' => 'subscriptions',
            'job_cards.job_card_pipeline_id' => 'job_card_pipelines',
            'job_cards.job_card_work_category_id' => 'job_card_work_categories',
            'job_cards.warranty_partner_id' => 'finance_companies',
            'job_cards_documents.created_by_id' => 'users',
            'job_cards_notes_carried_out.job_id' => 'job_cards',
            'job_cards_notes_outstanding.job_id' => 'job_cards',
            'job_cards_notifications.closed_by_id' => 'users',
            'job_cards_extras.approved_by_id' => 'users',
            'job_cards_extras.send_to_approval_by_id' => 'users',
            'job_cards_extras.technician_id' => 'users',
            'lead_documents.created_by_id' => 'users',
            'lead_documents.dealer_id' => 'dealers',
            'lead_documents.lead_id' => 'leads',
            'lead_emails.dealer_id' => 'dealers',
            'lead_emails.lead_id' => 'leads',
            'schedules.job_id' => 'job_cards',
            'schedules.completed_by_id' => 'users',
            'schedule_time_logs.job_card_id' => 'job_cards',
            'schedule_time_logs.updated_by_id' => 'users',
            'leads.customer_id' => 'contacts',
            'leads.salesperson_id' => 'users',
            'sales.customer_id' => 'contacts',
            'sales.salesperson_id' => 'users',
            'sales_extras.trade_vehicle_id' => 'vehicles',
            'subscriptions.plan_id' => 'plans',
            'targets.dealer_id' => 'dealers',
            'targets.field_id' => 'target_fields',
            'targets.user_id' => 'users',
            'vehicles.model_id' => 'models',
            'vehicles.salesperson_id' => 'users',
            'vehicles.supplier_id' => 'contacts',
            'vehicles.type_id' => 'vehicle_types',
            'vehicle_extras.trade_in_contact_id' => 'contacts',
            'vehicle_type_logs.vehicle_type_id' => 'vehicle_types',
            'pages.parent_id' => 'pages',
            'parts.last_supplier_id' => 'contacts',
            'parts_purchases_lines.purchase_id' => 'parts_purchases',
            'parts_sales_lines.sale_id' => 'parts_sales',
            'quote_templates.dealer_id' => 'dealers',
            'quotes.apr_id' => 'aprs',
            'reminder_user.reminder_id' => 'reminders',
            'reminder_user.user_id' => 'users',
            'reminders.created_by_user_id' => 'users',
            'overheads_transactions_lines.overhead_id' => 'costs',
            'overheads_transactions_lines.transaction_id' => 'overheads_transactions',
            'overheads_transactions_documents.transaction_id' => 'overheads_transactions',
        ];
    }

    /**
     * @return array<int, string>
     */
    public static function ignoredForeignKeys(): array
    {
        return [
            'contacts.xero_id',
            'contact_deposits.xero_id',
            'dealers.stripe_id',
            'error_logs.line_id',
            'error_logs.object_id',
            'error_logs.public_id',
            'finance_companies.xero_id',
            'job_cards.xero_id',
            'job_cards_lines.link_id',
            'job_cards_lines.item_id',
            'job_cards_vehicle_details.job_card_id',
            'lead_emails.dealer_id',
            'lead_emails.lead_id',
            'opening_times.group_id',
            'overheads_transactions.xero_id',
            'parts_purchases.xero_id',
            'parts_sales.legacy_credited_sale_id',
            'parts_sales.xero_id',
            'quotes_lines.link_id',
            'quotes_lines.item_id',
            'reminders.linked_object_id',
            'redirects.type_id',
            'sales.xero_id',
            'schedule_time_logs.job_card_id',
            'schedule_time_logs.updated_by_id',
            'schedule_time_logs.user_id',
            'target_hours.group_id',
            'targets.split_id',
            'vehicles.xero_id',
            'vehicles.salesperson_id',
        ];
    }

    /**
     * @return array<int, array{table:string, column:string, references:string, references_column:string}>
     */
    public static function extraForeignKeys(): array
    {
        return [
            ['table' => 'vehicle_extras', 'column' => 'id', 'references' => 'vehicles', 'references_column' => 'id'],
            ['table' => 'sales_extras', 'column' => 'id', 'references' => 'sales', 'references_column' => 'id'],
            ['table' => 'job_cards_extras', 'column' => 'id', 'references' => 'job_cards', 'references_column' => 'id'],
            ['table' => 'parts_extras', 'column' => 'id', 'references' => 'parts', 'references_column' => 'id'],
            ['table' => 'job_cards_vehicle_details', 'column' => 'job_card_id', 'references' => 'job_cards', 'references_column' => 'id'],
            ['table' => 'targets', 'column' => 'dealer_id', 'references' => 'dealers', 'references_column' => 'id'],
            ['table' => 'targets', 'column' => 'field_id', 'references' => 'target_fields', 'references_column' => 'id'],
            ['table' => 'targets', 'column' => 'user_id', 'references' => 'users', 'references_column' => 'id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function orphanCleanupStrategies(): array
    {
        return [
            'api_logs.dealer_id' => 'delete_orphan_rows',
            'automations.dealer_id' => 'delete_orphan_rows',
            'conversation_messages.author_id' => 'nullify_invalid_references',
            'conversation_user.user_id' => 'delete_orphan_rows',
            'dealers.subscription_id' => 'nullify_invalid_references',
            'email_templates.dealer_id' => 'delete_orphan_rows',
            'error_logs.dealer_id' => 'delete_orphan_rows',
            'job_cards_extras.id' => 'delete_orphan_rows',
            'job_cards_faults.job_card_id' => 'delete_orphan_rows',
            'job_cards_lines.job_card_id' => 'delete_orphan_rows',
            'job_cards_logs.job_card_id' => 'delete_orphan_rows',
            'lead_documents.created_by_id' => 'nullify_invalid_references',
            'lead_documents.dealer_id' => 'delete_orphan_rows',
            'lead_documents.lead_id' => 'delete_orphan_rows',
            'lead_emails.dealer_id' => 'delete_orphan_rows',
            'lead_emails.lead_id' => 'nullify_invalid_references',
            'parts_purchases_lines.part_id' => 'nullify_invalid_references',
            'quote_templates.dealer_id' => 'delete_orphan_rows',
            'quotes.apr_id' => 'nullify_invalid_references',
            'reports.dealer_id' => 'delete_orphan_rows',
            'reminder_user.reminder_id' => 'delete_orphan_rows',
            'reminder_user.user_id' => 'delete_orphan_rows',
            'reminders.created_by_user_id' => 'delete_orphan_rows',
            'reminders.dealer_id' => 'delete_orphan_rows',
            'sales_extras.id' => 'delete_orphan_rows',
            'schedule_time_logs.job_card_id' => 'delete_orphan_rows',
            'schedule_time_logs.updated_by_id' => 'delete_orphan_rows',
            'schedule_time_logs.user_id' => 'delete_orphan_rows',
            'schedules.job_id' => 'nullify_invalid_references',
            'targets.dealer_id' => 'delete_orphan_rows',
            'targets.field_id' => 'delete_orphan_rows',
            'targets.user_id' => 'nullify_invalid_references',
            'vehicles.dealer_id' => 'delete_orphan_rows',
            'vehicles.salesperson_id' => 'nullify_invalid_references',
            'views.dealer_id' => 'delete_orphan_rows',
        ];
    }

    public static function orphanCleanupStrategy(string $table, string $column): ?string
    {
        return self::orphanCleanupStrategies()["{$table}.{$column}"] ?? null;
    }

    public static function shouldRestrictOnUpdate(string $table, string $column): bool
    {
        return in_array("{$table}.{$column}", [
            'targets.user_id',
        ], true);
    }
}
