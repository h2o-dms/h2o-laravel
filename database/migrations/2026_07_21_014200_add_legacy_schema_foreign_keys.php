<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absences', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'absences_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'absences_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('api_logs', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'api_logs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->foreign('cost_id', 'applied_costs_cost_id_foreign')
                ->references('id')
                ->on('costs')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'applied_costs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'applied_costs_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('automations', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'automations_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('breaks', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'breaks_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'categories_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('contact_deposits', function (Blueprint $table): void {
            $table->foreign('contact_id', 'contact_deposits_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'contact_deposits_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'contact_deposits_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'contacts_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('contents', function (Blueprint $table): void {
            $table->foreign('site_id', 'contents_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->foreign('author_id', 'conversation_messages_author_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('conversation_id', 'conversation_messages_conversation_id_foreign')
                ->references('id')
                ->on('conversations')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('conversation_user', function (Blueprint $table): void {
            $table->foreign('conversation_id', 'conversation_user_conversation_id_foreign')
                ->references('id')
                ->on('conversations')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'conversation_user_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'conversations_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('costs', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'costs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('custom_categories', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'custom_categories_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('custom_fields', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'custom_fields_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('dealers', function (Blueprint $table): void {
            $table->foreign('subscription_id', 'dealers_subscription_id_foreign')
                ->references('id')
                ->on('subscriptions')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('email_templates', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'email_templates_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('error_logs', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'error_logs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'error_logs_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('finance_companies', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'finance_companies_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('integrations', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'integrations_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_card_pipelines', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'job_card_pipelines_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'job_card_pipelines_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreign('contact_id', 'job_cards_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'job_cards_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('job_card_pipeline_id', 'job_cards_job_card_pipeline_id_foreign')
                ->references('id')
                ->on('job_card_pipelines')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('job_card_work_category_id', 'job_cards_job_card_work_category_id_foreign')
                ->references('id')
                ->on('job_card_work_categories')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'job_cards_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('warranty_partner_id', 'job_cards_warranty_partner_id_foreign')
                ->references('id')
                ->on('finance_companies')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_documents', function (Blueprint $table): void {
            $table->foreign('created_by_id', 'job_cards_documents_created_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'job_cards_documents_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('job_card_id', 'job_cards_documents_job_card_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_extras', function (Blueprint $table): void {
            $table->foreign('approved_by_id', 'job_cards_extras_approved_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('id', 'job_cards_extras_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('send_to_approval_by_id', 'job_cards_extras_send_to_approval_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('send_to_technician_id', 'job_cards_extras_send_to_technician_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('technician_id', 'job_cards_extras_technician_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_faults', function (Blueprint $table): void {
            $table->foreign('job_card_id', 'job_cards_faults_job_card_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->foreign('job_card_id', 'job_cards_lines_job_card_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_logs', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'job_cards_logs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('job_card_id', 'job_cards_logs_job_card_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_notes_carried_out', function (Blueprint $table): void {
            $table->foreign('job_id', 'job_cards_notes_carried_out_job_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_notes_outstanding', function (Blueprint $table): void {
            $table->foreign('job_id', 'job_cards_notes_outstanding_job_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_notifications', function (Blueprint $table): void {
            $table->foreign('closed_by_id', 'job_cards_notifications_closed_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'job_cards_notifications_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_templates', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'job_cards_templates_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('job_cards_vehicle_details', function (Blueprint $table): void {
            $table->foreign('job_card_id', 'job_cards_vehicle_details_job_card_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('keyboards', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'keyboards_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('lead_vehicles', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'lead_vehicles_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('lead_id', 'lead_vehicles_lead_id_foreign')
                ->references('id')
                ->on('leads')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'lead_vehicles_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->foreign('customer_id', 'leads_customer_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'leads_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('salesperson_id', 'leads_salesperson_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('links', function (Blueprint $table): void {
            $table->foreign('contact_id', 'links_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'links_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'links_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('menus', function (Blueprint $table): void {
            $table->foreign('site_id', 'menus_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('meta_data', function (Blueprint $table): void {
            $table->foreign('site_id', 'meta_data_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'notes_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'notes_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('opening_times', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'opening_times_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('overheads_transactions', function (Blueprint $table): void {
            $table->foreign('contact_id', 'overheads_transactions_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'overheads_transactions_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('overheads_transactions_documents', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'overheads_transactions_documents_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('transaction_id', 'overheads_transactions_documents_transaction_id_foreign')
                ->references('id')
                ->on('overheads_transactions')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('overheads_transactions_lines', function (Blueprint $table): void {
            $table->foreign('overhead_id', 'overheads_transactions_lines_overhead_id_foreign')
                ->references('id')
                ->on('costs')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('transaction_id', 'overheads_transactions_lines_transaction_id_foreign')
                ->references('id')
                ->on('overheads_transactions')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('page_checks', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'page_checks_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'page_checks_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->foreign('layout_id', 'pages_layout_id_foreign')
                ->references('id')
                ->on('layouts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('parent_id', 'pages_parent_id_foreign')
                ->references('id')
                ->on('pages')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('site_id', 'pages_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'parts_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('last_supplier_id', 'parts_last_supplier_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->foreign('id', 'parts_extras_id_foreign')
                ->references('id')
                ->on('parts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->foreign('contact_id', 'parts_purchases_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'parts_purchases_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->foreign('part_id', 'parts_purchases_lines_part_id_foreign')
                ->references('id')
                ->on('parts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('purchase_id', 'parts_purchases_lines_purchase_id_foreign')
                ->references('id')
                ->on('parts_purchases')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->foreign('contact_id', 'parts_sales_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'parts_sales_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('quote_id', 'parts_sales_quote_id_foreign')
                ->references('id')
                ->on('quotes')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->foreign('part_id', 'parts_sales_lines_part_id_foreign')
                ->references('id')
                ->on('parts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('sale_id', 'parts_sales_lines_sale_id_foreign')
                ->references('id')
                ->on('parts_sales')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'quotes_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('lead_id', 'quotes_lead_id_foreign')
                ->references('id')
                ->on('leads')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('quotes_lines', function (Blueprint $table): void {
            $table->foreign('quote_id', 'quotes_lines_quote_id_foreign')
                ->references('id')
                ->on('quotes')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('reminder_user', function (Blueprint $table): void {
            $table->foreign('reminder_id', 'reminder_user_reminder_id_foreign')
                ->references('id')
                ->on('reminders')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'reminder_user_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('reminders', function (Blueprint $table): void {
            $table->foreign('created_by_user_id', 'reminders_created_by_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'reminders_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'reports_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->foreign('customer_id', 'sales_customer_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'sales_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('salesperson_id', 'sales_salesperson_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'sales_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('sales_extras', function (Blueprint $table): void {
            $table->foreign('id', 'sales_extras_id_foreign')
                ->references('id')
                ->on('sales')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('trade_vehicle_id', 'sales_extras_trade_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vat_type_id', 'sales_extras_vat_type_id_foreign')
                ->references('id')
                ->on('vat_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('schedule_time_logs', function (Blueprint $table): void {
            $table->foreign('event_id', 'schedule_time_logs_event_id_foreign')
                ->references('id')
                ->on('schedules')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('updated_by_id', 'schedule_time_logs_updated_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'schedule_time_logs_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('schedules', function (Blueprint $table): void {
            $table->foreign('completed_by_id', 'schedules_completed_by_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'schedules_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('job_id', 'schedules_job_id_foreign')
                ->references('id')
                ->on('job_cards')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'schedules_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('site_aliases', function (Blueprint $table): void {
            $table->foreign('site_id', 'site_aliases_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'subscriptions_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('plan_id', 'subscriptions_plan_id_foreign')
                ->references('id')
                ->on('plans')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('system_email_templates', function (Blueprint $table): void {
            $table->foreign('site_id', 'system_email_templates_site_id_foreign')
                ->references('id')
                ->on('sites')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('target_hours', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'target_hours_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'target_hours_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'users_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vat_types', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'vat_types_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicle_documents', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'vehicle_documents_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'vehicle_documents_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicle_extras', function (Blueprint $table): void {
            $table->foreign('id', 'vehicle_extras_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('trade_in_contact_id', 'vehicle_extras_trade_in_contact_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicle_logs', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'vehicle_logs_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('user_id', 'vehicle_logs_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_id', 'vehicle_logs_vehicle_id_foreign')
                ->references('id')
                ->on('vehicles')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicle_type_logs', function (Blueprint $table): void {
            $table->foreign('user_id', 'vehicle_type_logs_user_id_foreign')
                ->references('id')
                ->on('users')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vehicle_type_id', 'vehicle_type_logs_vehicle_type_id_foreign')
                ->references('id')
                ->on('vehicle_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicle_types', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'vehicle_types_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->foreign('category_id', 'vehicles_category_id_foreign')
                ->references('id')
                ->on('categories')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('dealer_id', 'vehicles_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('model_id', 'vehicles_model_id_foreign')
                ->references('id')
                ->on('models')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('supplier_id', 'vehicles_supplier_id_foreign')
                ->references('id')
                ->on('contacts')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('type_id', 'vehicles_type_id_foreign')
                ->references('id')
                ->on('vehicle_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();

            $table->foreign('vat_type_id', 'vehicles_vat_type_id_foreign')
                ->references('id')
                ->on('vat_types')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });

        Schema::table('views', function (Blueprint $table): void {
            $table->foreign('dealer_id', 'views_dealer_id_foreign')
                ->references('id')
                ->on('dealers')
                ->cascadeOnUpdate()
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('views', function (Blueprint $table): void {
            $table->dropForeign('views_dealer_id_foreign');
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropForeign('vehicles_category_id_foreign');
            $table->dropForeign('vehicles_dealer_id_foreign');
            $table->dropForeign('vehicles_model_id_foreign');
            $table->dropForeign('vehicles_supplier_id_foreign');
            $table->dropForeign('vehicles_type_id_foreign');
            $table->dropForeign('vehicles_vat_type_id_foreign');
        });

        Schema::table('vehicle_types', function (Blueprint $table): void {
            $table->dropForeign('vehicle_types_dealer_id_foreign');
        });

        Schema::table('vehicle_type_logs', function (Blueprint $table): void {
            $table->dropForeign('vehicle_type_logs_user_id_foreign');
            $table->dropForeign('vehicle_type_logs_vehicle_type_id_foreign');
        });

        Schema::table('vehicle_logs', function (Blueprint $table): void {
            $table->dropForeign('vehicle_logs_dealer_id_foreign');
            $table->dropForeign('vehicle_logs_user_id_foreign');
            $table->dropForeign('vehicle_logs_vehicle_id_foreign');
        });

        Schema::table('vehicle_extras', function (Blueprint $table): void {
            $table->dropForeign('vehicle_extras_id_foreign');
            $table->dropForeign('vehicle_extras_trade_in_contact_id_foreign');
        });

        Schema::table('vehicle_documents', function (Blueprint $table): void {
            $table->dropForeign('vehicle_documents_dealer_id_foreign');
            $table->dropForeign('vehicle_documents_vehicle_id_foreign');
        });

        Schema::table('vat_types', function (Blueprint $table): void {
            $table->dropForeign('vat_types_dealer_id_foreign');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign('users_dealer_id_foreign');
        });

        Schema::table('target_hours', function (Blueprint $table): void {
            $table->dropForeign('target_hours_dealer_id_foreign');
            $table->dropForeign('target_hours_user_id_foreign');
        });

        Schema::table('system_email_templates', function (Blueprint $table): void {
            $table->dropForeign('system_email_templates_site_id_foreign');
        });

        Schema::table('subscriptions', function (Blueprint $table): void {
            $table->dropForeign('subscriptions_dealer_id_foreign');
            $table->dropForeign('subscriptions_plan_id_foreign');
        });

        Schema::table('site_aliases', function (Blueprint $table): void {
            $table->dropForeign('site_aliases_site_id_foreign');
        });

        Schema::table('schedules', function (Blueprint $table): void {
            $table->dropForeign('schedules_completed_by_id_foreign');
            $table->dropForeign('schedules_dealer_id_foreign');
            $table->dropForeign('schedules_job_id_foreign');
            $table->dropForeign('schedules_user_id_foreign');
        });

        Schema::table('schedule_time_logs', function (Blueprint $table): void {
            $table->dropForeign('schedule_time_logs_event_id_foreign');
            $table->dropForeign('schedule_time_logs_updated_by_id_foreign');
            $table->dropForeign('schedule_time_logs_user_id_foreign');
        });

        Schema::table('sales_extras', function (Blueprint $table): void {
            $table->dropForeign('sales_extras_id_foreign');
            $table->dropForeign('sales_extras_trade_vehicle_id_foreign');
            $table->dropForeign('sales_extras_vat_type_id_foreign');
        });

        Schema::table('sales', function (Blueprint $table): void {
            $table->dropForeign('sales_customer_id_foreign');
            $table->dropForeign('sales_dealer_id_foreign');
            $table->dropForeign('sales_salesperson_id_foreign');
            $table->dropForeign('sales_vehicle_id_foreign');
        });

        Schema::table('reports', function (Blueprint $table): void {
            $table->dropForeign('reports_dealer_id_foreign');
        });

        Schema::table('reminders', function (Blueprint $table): void {
            $table->dropForeign('reminders_created_by_user_id_foreign');
            $table->dropForeign('reminders_dealer_id_foreign');
        });

        Schema::table('reminder_user', function (Blueprint $table): void {
            $table->dropForeign('reminder_user_reminder_id_foreign');
            $table->dropForeign('reminder_user_user_id_foreign');
        });

        Schema::table('quotes_lines', function (Blueprint $table): void {
            $table->dropForeign('quotes_lines_quote_id_foreign');
        });

        Schema::table('quotes', function (Blueprint $table): void {
            $table->dropForeign('quotes_dealer_id_foreign');
            $table->dropForeign('quotes_lead_id_foreign');
        });

        Schema::table('parts_sales_lines', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_lines_part_id_foreign');
            $table->dropForeign('parts_sales_lines_sale_id_foreign');
        });

        Schema::table('parts_sales', function (Blueprint $table): void {
            $table->dropForeign('parts_sales_contact_id_foreign');
            $table->dropForeign('parts_sales_dealer_id_foreign');
            $table->dropForeign('parts_sales_quote_id_foreign');
        });

        Schema::table('parts_purchases_lines', function (Blueprint $table): void {
            $table->dropForeign('parts_purchases_lines_part_id_foreign');
            $table->dropForeign('parts_purchases_lines_purchase_id_foreign');
        });

        Schema::table('parts_purchases', function (Blueprint $table): void {
            $table->dropForeign('parts_purchases_contact_id_foreign');
            $table->dropForeign('parts_purchases_dealer_id_foreign');
        });

        Schema::table('parts_extras', function (Blueprint $table): void {
            $table->dropForeign('parts_extras_id_foreign');
        });

        Schema::table('parts', function (Blueprint $table): void {
            $table->dropForeign('parts_dealer_id_foreign');
            $table->dropForeign('parts_last_supplier_id_foreign');
        });

        Schema::table('pages', function (Blueprint $table): void {
            $table->dropForeign('pages_layout_id_foreign');
            $table->dropForeign('pages_parent_id_foreign');
            $table->dropForeign('pages_site_id_foreign');
        });

        Schema::table('page_checks', function (Blueprint $table): void {
            $table->dropForeign('page_checks_dealer_id_foreign');
            $table->dropForeign('page_checks_user_id_foreign');
        });

        Schema::table('overheads_transactions_lines', function (Blueprint $table): void {
            $table->dropForeign('overheads_transactions_lines_overhead_id_foreign');
            $table->dropForeign('overheads_transactions_lines_transaction_id_foreign');
        });

        Schema::table('overheads_transactions_documents', function (Blueprint $table): void {
            $table->dropForeign('overheads_transactions_documents_dealer_id_foreign');
            $table->dropForeign('overheads_transactions_documents_transaction_id_foreign');
        });

        Schema::table('overheads_transactions', function (Blueprint $table): void {
            $table->dropForeign('overheads_transactions_contact_id_foreign');
            $table->dropForeign('overheads_transactions_dealer_id_foreign');
        });

        Schema::table('opening_times', function (Blueprint $table): void {
            $table->dropForeign('opening_times_dealer_id_foreign');
        });

        Schema::table('notes', function (Blueprint $table): void {
            $table->dropForeign('notes_dealer_id_foreign');
            $table->dropForeign('notes_vehicle_id_foreign');
        });

        Schema::table('meta_data', function (Blueprint $table): void {
            $table->dropForeign('meta_data_site_id_foreign');
        });

        Schema::table('menus', function (Blueprint $table): void {
            $table->dropForeign('menus_site_id_foreign');
        });

        Schema::table('links', function (Blueprint $table): void {
            $table->dropForeign('links_contact_id_foreign');
            $table->dropForeign('links_dealer_id_foreign');
            $table->dropForeign('links_vehicle_id_foreign');
        });

        Schema::table('leads', function (Blueprint $table): void {
            $table->dropForeign('leads_customer_id_foreign');
            $table->dropForeign('leads_dealer_id_foreign');
            $table->dropForeign('leads_salesperson_id_foreign');
        });

        Schema::table('lead_vehicles', function (Blueprint $table): void {
            $table->dropForeign('lead_vehicles_dealer_id_foreign');
            $table->dropForeign('lead_vehicles_lead_id_foreign');
            $table->dropForeign('lead_vehicles_vehicle_id_foreign');
        });

        Schema::table('keyboards', function (Blueprint $table): void {
            $table->dropForeign('keyboards_dealer_id_foreign');
        });

        Schema::table('job_cards_vehicle_details', function (Blueprint $table): void {
            $table->dropForeign('job_cards_vehicle_details_job_card_id_foreign');
        });

        Schema::table('job_cards_templates', function (Blueprint $table): void {
            $table->dropForeign('job_cards_templates_dealer_id_foreign');
        });

        Schema::table('job_cards_notifications', function (Blueprint $table): void {
            $table->dropForeign('job_cards_notifications_closed_by_id_foreign');
            $table->dropForeign('job_cards_notifications_dealer_id_foreign');
        });

        Schema::table('job_cards_notes_outstanding', function (Blueprint $table): void {
            $table->dropForeign('job_cards_notes_outstanding_job_id_foreign');
        });

        Schema::table('job_cards_notes_carried_out', function (Blueprint $table): void {
            $table->dropForeign('job_cards_notes_carried_out_job_id_foreign');
        });

        Schema::table('job_cards_logs', function (Blueprint $table): void {
            $table->dropForeign('job_cards_logs_dealer_id_foreign');
            $table->dropForeign('job_cards_logs_job_card_id_foreign');
        });

        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->dropForeign('job_cards_lines_job_card_id_foreign');
        });

        Schema::table('job_cards_faults', function (Blueprint $table): void {
            $table->dropForeign('job_cards_faults_job_card_id_foreign');
        });

        Schema::table('job_cards_extras', function (Blueprint $table): void {
            $table->dropForeign('job_cards_extras_approved_by_id_foreign');
            $table->dropForeign('job_cards_extras_id_foreign');
            $table->dropForeign('job_cards_extras_send_to_approval_by_id_foreign');
            $table->dropForeign('job_cards_extras_send_to_technician_id_foreign');
            $table->dropForeign('job_cards_extras_technician_id_foreign');
        });

        Schema::table('job_cards_documents', function (Blueprint $table): void {
            $table->dropForeign('job_cards_documents_created_by_id_foreign');
            $table->dropForeign('job_cards_documents_dealer_id_foreign');
            $table->dropForeign('job_cards_documents_job_card_id_foreign');
        });

        Schema::table('job_cards', function (Blueprint $table): void {
            $table->dropForeign('job_cards_contact_id_foreign');
            $table->dropForeign('job_cards_dealer_id_foreign');
            $table->dropForeign('job_cards_job_card_pipeline_id_foreign');
            $table->dropForeign('job_cards_job_card_work_category_id_foreign');
            $table->dropForeign('job_cards_vehicle_id_foreign');
            $table->dropForeign('job_cards_warranty_partner_id_foreign');
        });

        Schema::table('job_card_pipelines', function (Blueprint $table): void {
            $table->dropForeign('job_card_pipelines_dealer_id_foreign');
            $table->dropForeign('job_card_pipelines_user_id_foreign');
        });

        Schema::table('integrations', function (Blueprint $table): void {
            $table->dropForeign('integrations_dealer_id_foreign');
        });

        Schema::table('finance_companies', function (Blueprint $table): void {
            $table->dropForeign('finance_companies_dealer_id_foreign');
        });

        Schema::table('error_logs', function (Blueprint $table): void {
            $table->dropForeign('error_logs_dealer_id_foreign');
            $table->dropForeign('error_logs_user_id_foreign');
        });

        Schema::table('email_templates', function (Blueprint $table): void {
            $table->dropForeign('email_templates_dealer_id_foreign');
        });

        Schema::table('dealers', function (Blueprint $table): void {
            $table->dropForeign('dealers_subscription_id_foreign');
        });

        Schema::table('custom_fields', function (Blueprint $table): void {
            $table->dropForeign('custom_fields_dealer_id_foreign');
        });

        Schema::table('custom_categories', function (Blueprint $table): void {
            $table->dropForeign('custom_categories_dealer_id_foreign');
        });

        Schema::table('costs', function (Blueprint $table): void {
            $table->dropForeign('costs_dealer_id_foreign');
        });

        Schema::table('conversations', function (Blueprint $table): void {
            $table->dropForeign('conversations_dealer_id_foreign');
        });

        Schema::table('conversation_user', function (Blueprint $table): void {
            $table->dropForeign('conversation_user_conversation_id_foreign');
            $table->dropForeign('conversation_user_user_id_foreign');
        });

        Schema::table('conversation_messages', function (Blueprint $table): void {
            $table->dropForeign('conversation_messages_author_id_foreign');
            $table->dropForeign('conversation_messages_conversation_id_foreign');
        });

        Schema::table('contents', function (Blueprint $table): void {
            $table->dropForeign('contents_site_id_foreign');
        });

        Schema::table('contacts', function (Blueprint $table): void {
            $table->dropForeign('contacts_dealer_id_foreign');
        });

        Schema::table('contact_deposits', function (Blueprint $table): void {
            $table->dropForeign('contact_deposits_contact_id_foreign');
            $table->dropForeign('contact_deposits_dealer_id_foreign');
            $table->dropForeign('contact_deposits_user_id_foreign');
        });

        Schema::table('categories', function (Blueprint $table): void {
            $table->dropForeign('categories_dealer_id_foreign');
        });

        Schema::table('breaks', function (Blueprint $table): void {
            $table->dropForeign('breaks_dealer_id_foreign');
        });

        Schema::table('automations', function (Blueprint $table): void {
            $table->dropForeign('automations_dealer_id_foreign');
        });

        Schema::table('applied_costs', function (Blueprint $table): void {
            $table->dropForeign('applied_costs_cost_id_foreign');
            $table->dropForeign('applied_costs_dealer_id_foreign');
            $table->dropForeign('applied_costs_vehicle_id_foreign');
        });

        Schema::table('api_logs', function (Blueprint $table): void {
            $table->dropForeign('api_logs_dealer_id_foreign');
        });

        Schema::table('absences', function (Blueprint $table): void {
            $table->dropForeign('absences_dealer_id_foreign');
            $table->dropForeign('absences_user_id_foreign');
        });
    }
};