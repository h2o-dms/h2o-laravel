<?php

namespace Tests\Feature\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesTenantTestSchema
{
    protected function createTestSchedules(): void
    {
        Schema::create('schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_id');
            $table->foreignId('user_id');
            $table->timestamp('created_date');
            $table->timestamp('start');
            $table->integer('length');
            $table->string('status')->default('active');
            $table->string('details')->nullable();
            $table->foreignId('completed_by_id')->nullable();
        });
    }

    protected function createTenantTestSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('dealers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->json('address')->nullable();
            $table->string('email')->unique();
            $table->string('email_sender_mode', 30)->default('dealer');
            $table->string('reply_to_name')->nullable();
            $table->string('reply_to_email')->nullable();
            $table->string('contact_number');
            $table->string('status')->default('active');
            $table->boolean('simi')->default(false);
            $table->unsignedTinyInteger('sales_sheet')->default(0);
            $table->boolean('closed_pipeline_enabled')->default(false);
            $table->boolean('onboarding_pending')->default(false);
            $table->json('invoice')->nullable();
            $table->json('quote')->nullable();
            $table->string('dashboard_settings', 2000)->default('{}');
            $table->string('currency', 3)->nullable();
            $table->integer('part_sale_tolerance')->default(0);
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->integer('price_check')->default(15);
            $table->integer('lifts')->default(0);
            $table->string('ready_for_sale')->default('no');
            $table->string('stock_balance')->default('no');
            $table->json('multi_address')->nullable();
            $table->string('warranty_doc_path', 300)->nullable();
            $table->date('active_period_start')->nullable();
            $table->date('active_period_end')->nullable();
            $table->json('parts_depreciation')->nullable();
            $table->string('tan', 15)->nullable();
            $table->string('tech_profile_data', 5)->default('off');
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('admin_name')->nullable();
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('password_reset_required')->default(false);
            $table->string('status')->default('active');
            $table->string('admin_status')->nullable();
            $table->string('admin_password')->nullable();
            $table->string('permissions')->nullable();
            $table->string('type')->nullable();
            $table->foreignId('dealer_id')->nullable();
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('landing_page')->nullable();
            $table->boolean('chat_email_notifications')->default(true);
            $table->string('colour', 50)->nullable();
            $table->string('pin')->nullable();
            $table->integer('display_order')->nullable();
            foreach (range(1, 5) as $index) {
                $table->string("favourite_{$index}_name")->nullable();
                $table->string("favourite_{$index}_url", 500)->nullable();
            }
            $table->json('legacy_details')->nullable();
            $table->boolean('can_access_admin')->default(false);
            $table->json('admin_permissions')->nullable();
            $table->string('ip_address', 40)->nullable();
            $table->timestamp('date')->nullable();
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by_user_id')->nullable();
            $table->timestamp('password_reset_at')->nullable();
            $table->foreignId('password_reset_by_user_id')->nullable();
        });

        (require database_path('migrations/2026_11_11_120000_create_dealer_lift_history_table.php'))->up();
        (require database_path('migrations/2026_11_11_130000_create_part_stock_values_table.php'))->up();

        Schema::create('opening_times', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->integer('title')->nullable();
            $table->dateTime('start')->nullable();
            $table->dateTime('end')->nullable();
            $table->string('notes', 100)->nullable();
            $table->string('color', 100)->nullable();
            $table->string('group_id', 20)->nullable();
            $table->string('type', 100)->default('open');
            $table->string('status', 100)->default('active');
            $table->decimal('duration', 5, 2)->default(0);
            $table->dateTime('date')->nullable();
            $table->string('repeat')->default('none');
        });

        Schema::create('breaks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->unsignedTinyInteger('day');
            $table->time('start_time');
            $table->time('end_time');
        });

        Schema::create('mail_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->string('mailer', 35)->default('smtp');
            $table->string('host')->nullable();
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('scheme', 20)->nullable();
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->string('from_name');
            $table->string('from_address');
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamps();
        });

        (require database_path('migrations/2026_11_12_110000_add_dealer_welcome_template_to_mail_settings.php'))->up();

        Schema::create('admin_audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_user_id')->nullable();
            $table->foreignId('dealer_id')->nullable();
            $table->string('action', 100);
            $table->string('subject_type', 100)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('owner_id')->nullable();
            $table->string('title');
            $table->string('listing_key', 50);
            $table->json('columns')->nullable();
            $table->string('visibility', 20)->default('private');
            $table->boolean('is_system')->default(false);
            $table->boolean('is_default')->default(false);
            $table->string('status')->default('active');
            $table->string('legacy_created_by')->default('System');
            $table->string('legacy_section')->default('');
            $table->json('legacy_fields')->nullable();
            $table->json('legacy_share')->nullable();
            $table->timestamps();
        });

        Schema::create('view_user', function (Blueprint $table): void {
            $table->foreignId('view_id');
            $table->foreignId('user_id');
            $table->primary(['view_id', 'user_id']);
        });

        Schema::create('user_view_preferences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('listing_key', 50);
            $table->foreignId('view_id')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'listing_key']);
        });

        Schema::create('reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('section', 35);
            $table->dateTime('created_date')->nullable();
            $table->string('created_by');
            $table->foreignId('created_by_user_id')->nullable();
            $table->string('status', 35)->default('active');
            $table->boolean('is_system')->default(false);
            $table->json('fields');
            $table->json('rules');
            $table->json('share')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        (require database_path('migrations/2026_10_15_150000_create_report_exports_table.php'))->up();

        Schema::create('automations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('created_by_user_id')->nullable();
            $table->string('section', 35);
            $table->string('title');
            $table->json('rules');
            $table->string('status', 35)->default('active');
            $table->json('actions');
            $table->timestamp('last_run_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('automation_id');
            $table->string('trigger', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 190)->nullable();
            $table->boolean('matched')->default(false);
            $table->string('status', 35)->default('pending');
            $table->json('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('automation_scheduled_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('automation_id');
            $table->foreignId('automation_run_id')->nullable();
            $table->string('action', 80);
            $table->string('subject_type', 80)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('dedupe_key', 190)->unique();
            $table->json('payload');
            $table->timestamp('due_at');
            $table->string('status', 35)->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('executed_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
        });

        Schema::create('custom_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('status')->default('active');
            $table->string('name');
            $table->string('section');
            $table->string('type')->default('text');
            $table->string('category')->default('General');
            $table->json('options')->nullable();
            $table->string('required')->default('no');
        });

        Schema::create('custom_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 100);
            $table->string('status', 100)->default('active');
            $table->foreignId('dealer_id');
        });

        Schema::create('email_templates', function (Blueprint $table): void {
            $table->string('channel', 10)->default('email');
            $table->id();
            $table->string('name');
            $table->foreignId('dealer_id');
            $table->string('subject');
            $table->text('content');
            $table->string('reply_address')->nullable();
            $table->string('alias', 100)->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('kind')->default('person');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
            $table->string('alt_email')->nullable();
            $table->string('phone_number');
            $table->string('status')->default('contact');
            $table->foreignId('dealer_id');
            $table->json('address')->nullable();
            $table->timestamp('created_date')->nullable();
            $table->json('gdpr')->nullable();
            $table->json('comms')->nullable();
            $table->string('type')->default('customer');
            $table->json('custom')->nullable();
            $table->string('xero_id')->nullable();
            $table->string('mobile')->nullable();
            $table->string('name')->nullable();
        });

        (require database_path('migrations/2026_10_05_020000_create_xero_syncs.php'))->up();

        Schema::create('contact_deposits', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('contact_id');
            $table->foreignId('user_id');
            $table->string('user_name', 100)->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('note', 50)->nullable();
            $table->string('cost_code', 50);
            $table->string('bank_code', 50)->nullable();
            $table->string('bank_name')->nullable();
            $table->string('xero_id', 100)->nullable();
            $table->string('xero_invoice_number', 100)->nullable();
            $table->string('xero_status', 30)->default('not_sent');
            $table->string('status', 30)->default('active');
            $table->dateTime('created')->useCurrent();
            $table->dateTime('sent')->nullable();
            $table->uuid('request_uuid')->nullable();
            $table->unique(['dealer_id', 'request_uuid']);
        });

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
            $table->integer('pipeline_id')->nullable();
            $table->integer('pipeline_order')->default(0);
            $table->foreignId('customer_id')->nullable();
            $table->foreignId('dealer_id');
            $table->string('email')->nullable();
            $table->string('first_name')->default('');
            $table->string('last_name')->nullable();
            $table->string('phone_number')->nullable();
            $table->foreignId('salesperson_id')->nullable();
            $table->string('status')->default('open');
            $table->string('source')->nullable();
            $table->json('address')->nullable();
            $table->timestamp('created_date')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->json('custom')->nullable();
            $table->string('mobile_number')->default('');
        });

        Schema::create('vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('salesperson_id')->nullable();
            $table->foreignId('model_id')->nullable();
            $table->string('registration');
            $table->string('chassis')->default('');
            $table->string('make_name');
            $table->string('model_name');
            $table->string('trim')->default('');
            $table->string('status')->default('stock');
            $table->string('reg_book')->default('');
            $table->decimal('purchase_price', 10, 2)->default(0);
            $table->foreignId('vat_type_id')->nullable();
            $table->timestamp('date_bought')->nullable();
            $table->timestamp('created_date')->nullable();
            $table->string('added_by')->default('');
            $table->integer('stock_number')->default(0);
            $table->foreignId('supplier_id')->nullable();
            $table->decimal('sticker_price', 10, 2)->default(0);
            $table->foreignId('category_id')->nullable();
            $table->string('supplier_name')->default('');
            $table->string('supplier_reference')->nullable();
            $table->string('type')->default('used vehicle');
            $table->string('ready_for_sale')->default('no');
            $table->decimal('vat', 10, 2)->default(0);
            $table->string('xero_id')->nullable();
            $table->decimal('total_cost', 10, 2)->default(0);
            $table->decimal('total_cost_inc_vat', 10, 2)->nullable();
            $table->boolean('archive')->default(false);
            $table->string('archive_reason', 100)->nullable();
            $table->string('archive_by', 100)->nullable();
            $table->foreignId('type_id')->nullable();
        });

        Schema::create('vehicle_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('dealer_id');
            $table->unsignedInteger('vehicle_id');
            $table->string('vehicle_stock_number', 64)->default('');
            $table->string('vehicle_registration', 64)->default('');
            $table->string('vehicle_name')->default('');
            $table->string('field', 64);
            $table->string('field_label')->default('');
            $table->string('value_type', 32)->default('text');
            $table->string('event', 32)->default('updated');
            $table->text('old_data')->nullable();
            $table->text('new_data')->nullable();
            $table->string('old_value', 64)->default('');
            $table->string('new_value', 64)->default('');
            $table->unsignedInteger('user_id')->default(0);
            $table->string('user')->default('');
            $table->dateTime('date')->useCurrent();
        });

        Schema::create('vehicle_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->string('image')->nullable();
            $table->json('images')->nullable();
            $table->integer('year')->nullable();
            $table->string('colour')->default('');
            $table->string('engine')->default('');
            $table->string('body')->default('');
            $table->timestamp('first_reg')->nullable();
            $table->timestamp('nct_expiry')->nullable();
            $table->string('fuel')->default('');
            $table->integer('odometer')->default(0);
            $table->string('odometer_type')->default('km');
            $table->integer('key_location')->default(0);
            $table->integer('key_position')->default(0);
            $table->string('advertise')->default('no');
            $table->string('imported')->default('no');
            $table->json('import_data')->nullable();
            $table->json('custom')->nullable();
            $table->string('trade_in')->default('no');
            $table->string('key_location_text')->nullable();
            $table->foreignId('trade_in_contact_id')->nullable();
            $table->string('price_check')->default('orange');
            $table->date('last_check')->nullable();
            $table->string('vehicle_description', 3000)->nullable();
            $table->json('features')->nullable();
            $table->decimal('inc_vat_price_api', 10, 2)->nullable();
            $table->json('finance_option_api')->nullable();
            $table->string('emissions')->nullable();
            $table->string('owners')->nullable();
            $table->string('doors')->nullable();
            $table->string('bhp')->nullable();
            $table->string('mpg')->nullable();
            $table->string('seats')->nullable();
            $table->string('road_tax')->nullable();
            $table->string('tax_class')->nullable();
            $table->string('transmission')->nullable();
            $table->json('vehicle_api')->nullable();
            $table->json('xero_tracking')->nullable();
            $table->decimal('stocking_balance', 10, 2)->nullable();
            $table->decimal('stock_provision', 10, 2)->nullable();
            $table->json('exciting_features')->nullable();
        });

        Schema::create('models', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('make');
        });
        (require database_path('migrations/2026_11_11_140000_add_dealer_vehicle_catalogue.php'))->up();

        Schema::create('vehicle_types', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->foreignId('dealer_id');
            $table->string('status')->default('active');
            $table->string('name')->nullable();
            $table->string('xero_p_code', 100)->nullable();
            $table->string('xero_s_code', 100)->nullable();
            $table->boolean('include_current_stock_calc')->default(true);
            $table->boolean('include_days_in_stock_calc')->default(true);
            $table->boolean('include_vehicle_stock_calc')->default(true);
            $table->boolean('include_retail_average_calc')->default(true);
            $table->boolean('include_sold_days_in_stock_calc')->default(true);
        });

        Schema::create('vehicle_type_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id');
            $table->string('action', 100);
            $table->timestamp('date')->nullable();
            $table->json('data')->nullable();
            $table->foreignId('vehicle_type_id');
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->integer('order')->default(0);
            $table->string('status')->default('active');
        });

        Schema::create('plans', function (Blueprint $table): void {
            $table->id();
            $table->string('product');
            $table->string('nickname')->nullable();
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->string('interval')->nullable();
            $table->decimal('amount', 10, 2)->default(0);
            $table->string('currency', 5)->default('eur');
            $table->string('status', 35)->default('active');
        });

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->string('status')->default('active');
            $table->foreignId('plan_id');
            $table->timestamp('trial_end')->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('dealer_id');
        });

        Schema::create('vat_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->decimal('rate', 4, 2)->default(0);
            $table->string('status')->default('active');
            $table->string('scheme')->default('qualifying');
            $table->string('type')->default('purchases');
            $table->boolean('parts')->default(false);
            $table->string('parts_type')->nullable();
            $table->json('cost_categories')->nullable();
            $table->boolean('applies_to_vehicles')->default(false);
            $table->boolean('include_in_tax_report')->default(true);
            $table->foreignId('replacement_of_id')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('archived_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('keyboards', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->foreignId('dealer_id');
            $table->integer('positions')->default(10);
            $table->string('status')->default('active');
        });

        Schema::create('options', function (Blueprint $table): void {
            $table->id();
            $table->string('title')->unique();
            $table->text('value')->nullable();
        });

        Schema::create('lead_emails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('message_id')->nullable();
            $table->string('provider', 35)->nullable();
            $table->string('from_address')->nullable();
            $table->string('reply_to_address')->nullable();
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->foreignId('lead_id')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->string('status', 15)->default('imported');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('failure_reason')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->unique(['dealer_id', 'message_id']);
        });

        Schema::create('integrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->text('value')->nullable();
        });

        Schema::create('payment_partners', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->string('status')->default('active');
            $table->text('address')->nullable();
            $table->string('email', 100)->nullable();
            $table->string('phone_number', 100)->nullable();
            $table->boolean('supports_sales_finance')->default(false);
            $table->boolean('supports_warranty_claims')->default(false);
            $table->string('xero_contact_id')->nullable();
            $table->timestamps();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->foreignId('archived_by_user_id')->nullable();
        });

        Schema::create('lead_vehicles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id');
            $table->foreignId('dealer_id');
            $table->foreignId('vehicle_id')->nullable();
            $table->string('registration');
            $table->string('make');
            $table->string('model');
            $table->string('trim')->nullable();
            $table->timestamp('saved')->nullable();
            $table->json('custom')->nullable();
            $table->string('image')->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('lead_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id');
            $table->string('name');
            $table->string('file');
            $table->string('mime', 50)->nullable();
            $table->integer('size')->nullable();
            $table->timestamp('created')->nullable();
            $table->foreignId('created_by_id')->nullable();
            $table->foreignId('dealer_id');
        });

        Schema::create('notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->nullableMorphs('notable');
            $table->text('content');
            $table->foreignId('author_user_id')->nullable();
            $table->string('author_name')->nullable();
            $table->string('type')->default('general');
            $table->string('status')->default('active');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('aprs', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->json('periods')->nullable();
        });

        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 10)->default('sales');
            $table->string('converted_type', 10)->nullable();
            $table->integer('converted_id')->nullable();
            $table->text('trade_in')->nullable();
            $table->unsignedBigInteger('number')->default(0);
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 35)->default('draft');
            $table->date('document_date')->nullable();
            $table->timestamp('date')->nullable();
            $table->string('added_by');
            $table->foreignId('lead_id');
            $table->string('lead_name');
            $table->json('lead_address_snapshot')->nullable();
            $table->string('lead_email_snapshot')->nullable();
            $table->string('lead_phone_snapshot')->nullable();
            $table->foreignId('dealer_id');
            $table->string('xero_id')->nullable();
            $table->string('reference')->nullable();
            $table->timestamp('update_date')->nullable();
            $table->string('note', 1000)->default('');
            $table->string('currency_code', 3)->nullable();
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->foreignId('apr_id')->nullable();
            $table->string('apr_name_snapshot')->nullable();
            $table->json('apr_periods_snapshot')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->dateTime('printed_at')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'number', 'version']);
        });

        Schema::create('quotes_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('item_id')->nullable();
            $table->string('item_type', 35);
            $table->string('description', 1000);
            $table->decimal('qty', 12, 3);
            $table->decimal('price', 14, 2);
            $table->decimal('vat', 5, 2);
            $table->decimal('discount', 5, 2);
            $table->decimal('total', 14, 2);
            $table->foreignId('quote_id');
            $table->string('code')->default('');
            $table->integer('order')->default(0);
            $table->text('additional_description')->nullable();
            $table->decimal('quantity', 12, 3)->default(1);
            $table->decimal('unit_price_net', 14, 2)->default(0);
            $table->decimal('discount_rate', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->foreignId('vat_type_id')->nullable();
            $table->decimal('net_amount', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->string('item_code_snapshot')->nullable();
            $table->string('item_description_snapshot', 1000)->default('');
            $table->text('additional_description_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('quote_templates', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->foreignId('dealer_id');
            $table->string('status', 35)->default('active');
            $table->json('lines');
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('documentable_type', 50);
            $table->unsignedBigInteger('documentable_id');
            $table->string('category', 35)->default('attachment');
            $table->string('name');
            $table->string('storage_disk', 50)->default('local');
            $table->string('storage_key');
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('reminders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('created_by_user_id');
            $table->string('title', 100);
            $table->text('notes')->nullable();
            $table->nullableMorphs('linked_object');
            $table->string('linked_object_label')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->boolean('email_notifications')->default(false);
            $table->timestamp('email_sent_at')->nullable();
            $table->string('status')->default('active');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('reminder_user', function (Blueprint $table): void {
            $table->foreignId('reminder_id');
            $table->foreignId('user_id');
            $table->primary(['reminder_id', 'user_id']);
        });

        Schema::create('reminder_email_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reminder_id');
            $table->foreignId('user_id');
            $table->string('status')->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['reminder_id', 'user_id']);
        });

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('type')->default('direct');
            $table->string('direct_key', 50)->nullable();
            $table->foreignId('dealer_id');
            $table->foreignId('created_by_user_id')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();
            $table->unique(['dealer_id', 'direct_key']);
        });

        Schema::create('conversation_user', function (Blueprint $table): void {
            $table->foreignId('user_id');
            $table->foreignId('conversation_id');
            $table->timestamp('last_read_at')->nullable();
            $table->primary(['conversation_id', 'user_id']);
        });

        Schema::create('conversation_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('author_id')->nullable();
            $table->foreignId('conversation_id');
            $table->text('content');
            $table->string('type')->default('text');
            $table->timestamp('created_at')->nullable();
            $table->timestamp('edited_at')->nullable();
            $table->timestamp('deleted_at')->nullable();
        });

        Schema::create('conversation_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('message_id')->unique();
            $table->string('disk')->default('local');
            $table->string('storage_key');
            $table->string('original_name');
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamps();
        });

        Schema::create('user_notifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('user_id');
            $table->string('type');
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link', 1000)->nullable();
            $table->json('data')->nullable();
            $table->string('dedupe_key')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'dedupe_key']);
        });

        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_user_id')->nullable();
            $table->string('cancellation_reason', 1000)->nullable();
            $table->foreignId('vehicle_id');
            $table->timestamp('date')->nullable();
            $table->timestamp('expected_date')->nullable();
            $table->string('status')->default('awaiting invoice');
            $table->decimal('retail_price', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->foreignId('salesperson_id')->nullable();
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('costs', 10, 2)->default(0);
            $table->decimal('net_profit', 10, 2)->default(0);
            $table->decimal('gross_profit', 10, 2)->default(0);
            $table->decimal('costs_vat', 10, 2)->default(0);
            $table->foreignId('customer_id')->nullable();
            $table->foreignId('payment_partner_id')->nullable();
            $table->json('finance_details')->nullable();
            $table->string('customer_name')->default('');
            $table->decimal('parts', 10, 2)->default(0);
            $table->decimal('parts_vat', 10, 2)->default(0);
            $table->string('salesperson_name')->nullable();
            $table->decimal('net_invoice', 10, 2)->nullable();
            $table->foreignId('dealer_id');
            $table->integer('days')->nullable();
            $table->string('key_terms', 2000)->nullable();
            $table->string('xero_id')->nullable();
            $table->decimal('gross_net_profit', 10, 2)->default(0);
            $table->decimal('finance_subsidy', 10, 2)->default(0);
        });

        Schema::create('sales_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->timestamp('date_recorded')->nullable();
            $table->string('recorded_by')->default('');
            $table->foreignId('vat_type_id')->nullable();
            $table->string('vat_scheme')->default('margin');
            $table->string('odometer')->nullable();
            $table->timestamp('warranty_expiry')->nullable();
            $table->string('payment_method')->nullable();
            $table->string('odometer_type')->default('km');
            $table->string('trade_in')->default('no');
            $table->foreignId('trade_vehicle_id')->nullable();
            $table->json('custom_fields')->nullable();
            $table->json('invoiced_method')->nullable();
            $table->json('deposit_payments')->nullable();
            $table->json('xero_tracking')->nullable();
            $table->string('company')->nullable();
            $table->json('sale_costs')->nullable();
            $table->longText('sale_accessories')->nullable();
        });

        Schema::create('sale_charges', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->nullable();
            $table->foreignId('dealer_id')->nullable();
            $table->foreignId('vat_type_id')->nullable();
            $table->string('description')->default('');
            $table->decimal('net_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('status', 35)->default('active');
            $table->timestamps();
        });

        Schema::create('sale_financials', function (Blueprint $table): void {
            $table->foreignId('sale_id')->primary();
            $table->foreignId('dealer_id');
            $table->foreignId('vat_type_id')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->string('jurisdiction', 2)->default('IE');
            $table->string('vat_scheme', 20)->default('margin');
            $table->decimal('sale_vat_rate', 5, 2)->default(0);
            $table->decimal('margin_vat_rate', 5, 2)->default(0);

            foreach ([
                'vehicle_retail_gross',
                'sale_charges_net',
                'sale_charges_vat',
                'sale_charges_gross',
                'invoice_net',
                'invoice_vat',
                'invoice_gross',
                'purchase_net',
                'purchase_vat',
                'purchase_gross',
                'taxes_and_charges_net',
                'taxes_and_charges_vat',
                'taxes_and_charges_gross',
                'warranty_cost_net',
                'warranty_cost_vat',
                'warranty_cost_gross',
                'administration_cost_net',
                'administration_cost_vat',
                'administration_cost_gross',
                'reconditioning_cost_net',
                'reconditioning_cost_vat',
                'reconditioning_cost_gross',
                'aftersales_cost_net',
                'aftersales_cost_vat',
                'aftersales_cost_gross',
                'parts_cost_net',
                'parts_cost_vat',
                'parts_cost_gross',
                'other_cost_net',
                'other_cost_vat',
                'other_cost_gross',
                'total_cost_net',
                'total_cost_vat',
                'total_cost_gross',
                'taxable_vehicle_gross',
                'taxable_margin',
                'vehicle_output_vat',
                'margin_vat',
                'accounting_gross_profit',
                'accounting_net_profit',
                'actual_net_profit',
                'finance_subsidy',
                'profit_including_finance_subsidy',
            ] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }

            $table->unsignedSmallInteger('calculation_version')->default(1);
            $table->string('input_hash', 64)->default('test');
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('invoice_locked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('job_card_pipelines', function (Blueprint $table): void {
            $table->id();
            $table->string('entity', 20)->default('jobcard');
            $table->string('board', 20)->nullable();
            $table->string('colour', 7)->nullable();
            $table->integer('display_order')->default(0);
            $table->string('name', 100)->nullable();
            $table->foreignId('dealer_id');
            $table->string('status', 20)->default('active');
            $table->foreignId('user_id')->nullable();
            $table->boolean('is_default')->default(false);
            $table->string('job_status', 10)->nullable()->default('active');
        });

        Schema::create('job_cards', function (Blueprint $table): void {
            $table->boolean('archived')->default(false);
            $table->unsignedBigInteger('closed_work_category_id')->nullable();
            $table->id();
            $table->foreignId('dealer_id')->nullable();
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('vehicle_id')->nullable();
            $table->foreignId('warranty_partner_id')->nullable();
            $table->foreignId('job_card_pipeline_id')->nullable();
            $table->timestamp('date')->nullable();
            $table->timestamp('created_date')->nullable();
            $table->string('created_by')->nullable();
            $table->string('registration')->nullable();
            $table->string('contact_name')->nullable();
            $table->unsignedInteger('number')->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('priority')->nullable();
            $table->string('status')->default('active');
        });

        Schema::create('job_card_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_card_id');
            $table->foreignId('actor_user_id')->nullable();
            $table->string('actor_name_snapshot');
            $table->string('action', 80);
            $table->string('category', 35);
            $table->string('summary', 500);
            $table->json('changes')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('job_cards_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('item_id')->nullable();
            $table->string('item_type');
            $table->decimal('qty', 10, 3)->default(0);
            $table->foreignId('vat_type_id')->nullable();
        });

        Schema::create('costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('category');
            $table->string('category_key', 35)->default('other');
            $table->string('status')->default('active');
            $table->string('name');
            $table->text('description');
            $table->decimal('default_amount', 10, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->foreignId('purchase_vat_type_id')->nullable();
            $table->foreignId('sales_vat_type_id')->nullable();
            $table->foreignId('overhead_vat_type_id')->nullable();
            $table->string('xero_code')->nullable();
            $table->boolean('is_internal_warranty')->default(false);
            $table->timestamps();
        });

        Schema::create('applied_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id')->nullable();
            $table->foreignId('cost_id')->nullable();
            $table->foreignId('vehicle_id')->nullable();
            $table->string('status')->default('active');
            $table->decimal('amount', 10, 2)->default(0);
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->timestamp('date_applied')->nullable();
            $table->string('applied_by')->default('');
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->foreignId('vat_type_id')->nullable();
            $table->string('description_line')->nullable();
            $table->string('cost_name_snapshot')->nullable();
            $table->string('cost_category_key_snapshot', 35)->default('other');
            $table->string('cost_category_snapshot')->nullable();
            $table->boolean('is_internal_warranty_snapshot')->default(false);
            $table->text('cost_description_snapshot')->nullable();
            $table->string('xero_code_snapshot')->nullable();
            $table->foreignId('created_by_user_id')->nullable();
            $table->foreignId('updated_by_user_id')->nullable();
            $table->timestamp('reversed_at')->nullable();
            $table->foreignId('reversed_by_user_id')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->timestamps();
        });

        Schema::create('parts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('status')->default('active');
            $table->string('code');
            $table->string('name');
            $table->decimal('stock', 10, 3)->default(0);
            $table->timestamp('last_sold')->nullable();
            $table->timestamp('last_bought')->nullable();
            $table->foreignId('last_supplier_id')->nullable();
            $table->timestamps();
        });

        Schema::create('parts_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->integer('stock')->default(0);
            $table->string('replacement_code')->nullable();
            $table->string('bin_number')->nullable();
            $table->decimal('cost_price', 10, 2)->default(0);
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('retail_vat', 5, 2)->default(23);
            $table->decimal('service_vat', 5, 2)->default(13.5);
            $table->foreignId('retail_vat_type_id')->nullable();
            $table->foreignId('service_vat_type_id')->nullable();
            $table->json('custom')->nullable();
            $table->string('xero_p_code')->nullable();
            $table->string('xero_s_code')->nullable();
            $table->decimal('retail_price', 10, 2)->default(0);
            $table->string('xero_c_code')->nullable();
            $table->timestamps();
        });

        Schema::create('part_inventory_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('part_id');
            $table->string('movement_type', 35);
            $table->decimal('quantity', 12, 3);
            $table->decimal('balance_after', 12, 3);
            $table->decimal('unit_cost_net', 14, 2)->nullable();
            $table->decimal('unit_cost_vat_rate', 5, 2)->nullable();
            $table->decimal('unit_cost_vat', 14, 2)->nullable();
            $table->decimal('unit_cost_gross', 14, 2)->nullable();
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->unsignedBigInteger('source_line_id')->nullable();
            $table->string('idempotency_key');
            $table->timestamp('occurred_at');
            $table->foreignId('posted_by_user_id')->nullable();
            $table->string('notes', 500)->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'idempotency_key']);
        });

        Schema::create('vehicle_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id');
            $table->string('name');
            $table->string('file');
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('created')->nullable();
            $table->foreignId('created_by_id')->nullable();
            $table->foreignId('dealer_id');
        });

        Schema::create('parts_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id')->nullable();
            $table->date('document_date');
            $table->string('added_by');
            $table->foreignId('supplier_id');
            $table->string('supplier_name_snapshot');
            $table->json('supplier_address_snapshot')->nullable();
            $table->string('supplier_email_snapshot')->nullable();
            $table->string('supplier_phone_snapshot')->nullable();
            $table->foreignId('dealer_id');
            $table->string('xero_id')->nullable();
            $table->string('legacy_xero_reference')->nullable();
            $table->decimal('legacy_net_total', 14, 2)->nullable();
            $table->decimal('legacy_vat_total', 14, 2)->nullable();
            $table->string('supplier_reference')->nullable();
            $table->string('type')->default('invoice');
            $table->unsignedBigInteger('number')->nullable();
            $table->string('status')->default('posted');
            $table->foreignId('credited_purchase_id')->nullable();
            $table->json('xero_tracking')->nullable();
            $table->timestamp('legacy_updated_at')->nullable();
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('parts_purchases_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('purchase_id');
            $table->foreignId('part_id');
            $table->foreignId('credited_purchase_line_id')->nullable();
            $table->string('part_code_snapshot');
            $table->string('description_snapshot');
            $table->string('additional_description_snapshot')->nullable();
            $table->string('bin_number_snapshot')->nullable();
            $table->decimal('qty', 12, 3);
            $table->decimal('unit_cost_net', 14, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->foreignId('vat_type_id')->nullable();
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->string('xero_code_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('parts_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id')->nullable();
            $table->string('document_type', 35)->default('invoice');
            $table->string('status', 35)->default('posted');
            $table->unsignedBigInteger('number')->nullable();
            $table->foreignId('credited_sale_id')->nullable();
            $table->date('document_date')->nullable();
            $table->decimal('legacy_header_total', 14, 2)->default(0);
            $table->decimal('legacy_header_vat', 14, 2)->default(0);
            $table->string('added_by');
            $table->foreignId('customer_id')->nullable();
            $table->string('customer_name_snapshot');
            $table->json('customer_address_snapshot')->nullable();
            $table->string('customer_email_snapshot')->nullable();
            $table->string('customer_phone_snapshot')->nullable();
            $table->foreignId('dealer_id');
            $table->string('legacy_document_number')->nullable();
            $table->string('xero_id')->nullable();
            $table->string('legacy_xero_reference')->nullable();
            $table->string('reference')->nullable();
            $table->json('xero_tracking')->nullable();
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by_user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('parts_sales_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('part_sale_id');
            $table->foreignId('part_id');
            $table->foreignId('credited_part_sale_line_id')->nullable();
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_price_net', 14, 2);
            $table->decimal('unit_price_after_discount_net', 14, 2);
            $table->decimal('legacy_vat_value', 14, 2)->default(0);
            $table->decimal('legacy_net_amount', 14, 2)->default(0);
            $table->string('description_snapshot');
            $table->string('part_code_snapshot');
            $table->decimal('discount_rate', 5, 2)->default(0);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->foreignId('vat_type_id')->nullable();
            $table->decimal('net_amount', 14, 2)->default(0);
            $table->decimal('vat_amount', 14, 2)->default(0);
            $table->decimal('gross_amount', 14, 2)->default(0);
            $table->decimal('unit_cost_net_snapshot', 14, 2)->nullable();
            $table->string('additional_description_snapshot', 1000)->nullable();
            $table->string('xero_code_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('document_sequences', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('family', 50);
            $table->unsignedBigInteger('next_number')->default(1);
            $table->timestamps();
            $table->unique(['dealer_id', 'family']);
        });

        Schema::create('financial_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('family', 50);
            $table->string('direction', 20);
            $table->string('document_type', 35);
            $table->unsignedBigInteger('number');
            $table->string('status', 35)->default('posted');
            $table->date('document_date');
            $table->foreignId('counterparty_id')->nullable();
            $table->string('counterparty_name_snapshot');
            $table->json('counterparty_address_snapshot')->nullable();
            $table->string('counterparty_email_snapshot')->nullable();
            $table->string('counterparty_phone_snapshot')->nullable();
            $table->string('reference')->nullable();
            $table->string('currency', 3)->default('EUR');
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->foreignId('credited_document_id')->nullable();
            $table->string('source_type', 50);
            $table->unsignedBigInteger('source_id');
            $table->string('xero_id')->nullable();
            $table->string('xero_sync_status', 35)->default('not_synced');
            $table->text('xero_sync_error')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by_user_id')->nullable();
            $table->timestamps();
            $table->unique(['dealer_id', 'family', 'number']);
            $table->unique(['source_type', 'source_id']);
        });

        Schema::create('financial_document_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id');
            $table->string('source_line_type', 50);
            $table->unsignedBigInteger('source_line_id');
            $table->foreignId('credited_line_id')->nullable();
            $table->foreignId('catalogue_item_id')->nullable();
            $table->string('catalogue_item_type', 50)->nullable();
            $table->string('code_snapshot')->nullable();
            $table->string('description_snapshot', 2000);
            $table->decimal('quantity', 12, 3);
            $table->decimal('unit_amount_net', 14, 2);
            $table->decimal('discount_amount', 14, 2)->default(0);
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->string('xero_code_snapshot')->nullable();
            $table->timestamps();
            $table->unique(['source_line_type', 'source_line_id']);
        });

        Schema::create('vehicle_sale_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('sale_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('reason', 1000);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->boolean('is_full_credit')->default(false);
            $table->timestamp('posted_at');
            $table->foreignId('posted_by_user_id');
            $table->timestamps();
        });

        Schema::create('vehicle_sale_credit_note_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_sale_credit_note_id');
            $table->foreignId('financial_document_line_id');
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->timestamps();
        });

        Schema::create('vehicle_supplier_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('vehicle_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->foreignId('supplier_id');
            $table->foreignId('vat_type_id');
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('supplier_reference')->nullable();
            $table->string('reason', 1000);
            $table->decimal('vat_rate', 5, 2);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->timestamp('posted_at');
            $table->foreignId('posted_by_user_id');
            $table->timestamps();
            $table->unique('vehicle_id');
        });

        Schema::create('job_card_credit_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->foreignId('job_card_id');
            $table->foreignId('financial_document_id')->nullable();
            $table->unsignedBigInteger('number');
            $table->date('document_date');
            $table->string('reason', 1000);
            $table->decimal('net_total', 14, 2);
            $table->decimal('vat_total', 14, 2);
            $table->decimal('gross_total', 14, 2);
            $table->timestamp('posted_at');
            $table->foreignId('posted_by_user_id');
            $table->timestamps();
        });

        Schema::create('job_card_credit_note_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_credit_note_id');
            $table->foreignId('job_card_line_id');
            $table->decimal('quantity', 12, 3);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->boolean('return_to_stock')->default(false);
            $table->foreignId('inventory_movement_id')->nullable();
            $table->timestamps();
        });

        Schema::create('overheads_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('financial_document_id')->nullable();
            $table->string('document_type', 35)->default('invoice');
            $table->unsignedBigInteger('number')->nullable();
            $table->foreignId('credited_transaction_id')->nullable();
            $table->dateTime('date');
            $table->string('added_by');
            $table->foreignId('contact_id');
            $table->string('contact_name');
            $table->json('contact_address_snapshot')->nullable();
            $table->string('contact_email_snapshot')->nullable();
            $table->string('contact_phone_snapshot')->nullable();
            $table->foreignId('dealer_id');
            $table->string('xero_id')->nullable();
            $table->string('reference')->nullable();
            $table->string('status', 35)->default('posted');
            $table->json('xero_tracking')->nullable();
            $table->decimal('net_total', 14, 2)->default(0);
            $table->decimal('vat_total', 14, 2)->default(0);
            $table->decimal('gross_total', 14, 2)->default(0);
            $table->string('xero_sync_status', 35)->default('not_synced');
            $table->text('xero_sync_error')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('posted_by_user_id')->nullable();
            $table->timestamp('update_date')->nullable();
            $table->timestamps();
        });

        Schema::create('overheads_transactions_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transaction_id');
            $table->foreignId('credited_transaction_line_id')->nullable();
            $table->string('overhead_name');
            $table->string('description', 2000)->nullable();
            $table->decimal('qty', 12, 3);
            $table->foreignId('overhead_id');
            $table->decimal('amount', 14, 2);
            $table->decimal('vat_rate', 5, 2);
            $table->foreignId('vat_type_id')->nullable();
            $table->decimal('total', 14, 2);
            $table->decimal('net_amount', 14, 2);
            $table->decimal('vat_amount', 14, 2);
            $table->decimal('gross_amount', 14, 2);
            $table->string('xero_code')->nullable();
            $table->timestamps();
        });

        Schema::create('overheads_transactions_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('transaction_id');
            $table->string('name');
            $table->string('file')->nullable();
            $table->string('storage_disk')->nullable();
            $table->string('storage_path')->nullable();
            $table->string('mime')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->timestamp('created')->nullable();
            $table->foreignId('created_by_id')->nullable();
            $table->foreignId('dealer_id');
            $table->timestamps();
        });

        Schema::create('emails', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->unsignedBigInteger('person')->nullable();
            $table->enum('person_type', ['contact', 'lead', 'user'])->nullable();
            $table->string('to');
            $table->string('to_name');
            $table->string('reply_to')->nullable();
            $table->string('c_c')->nullable();
            $table->string('subject');
            $table->text('content');
            $table->enum('status', ['unsent', 'sent', 'error', 'deleted'])->default('unsent');
            $table->dateTime('send_at')->nullable()->useCurrent();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->string('unique')->unique();
            $table->string('attachment')->nullable();
            $table->index(['status', 'send_at']);
            $table->index(['person_type', 'person']);
        });
        (require database_path('migrations/2026_10_06_100000_add_client_workshop_features.php'))->up();
        (require database_path('migrations/2026_10_14_130000_normalize_correspondence_email_columns.php'))->up();
        (require database_path('migrations/2026_10_14_180000_add_uploaded_attachments_to_emails.php'))->up();
        (require database_path('migrations/2026_11_02_120000_prepare_legacy_transaction_fields.php'))->up();
        (require database_path('migrations/2026_11_09_110000_add_vehicle_demo_links.php'))->up();
        (require database_path('migrations/2026_11_12_100000_track_customer_contact_activity.php'))->up();
    }
}
