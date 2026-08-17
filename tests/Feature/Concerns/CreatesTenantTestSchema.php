<?php

namespace Tests\Feature\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesTenantTestSchema
{
    protected function createTenantTestSchema(): void
    {
        Schema::dropAllTables();

        Schema::create('dealers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->json('address')->nullable();
            $table->string('email')->unique();
            $table->string('contact_number');
            $table->string('status')->default('active');
            $table->json('invoice')->nullable();
            $table->string('currency', 3)->nullable();
        });

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('password_reset_required')->default(false);
            $table->string('status')->default('active');
            $table->string('admin_status')->nullable();
            $table->string('permissions')->nullable();
            $table->string('type')->nullable();
            $table->foreignId('dealer_id')->nullable();
            $table->boolean('can_access_admin')->default(false);
            $table->json('admin_permissions')->nullable();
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

        Schema::create('contacts', function (Blueprint $table): void {
            $table->id();
            $table->string('kind')->default('person');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email');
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

        Schema::create('leads', function (Blueprint $table): void {
            $table->id();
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
            $table->string('type')->default('used vehicle');
            $table->string('ready_for_sale')->default('no');
            $table->decimal('vat', 10, 2)->default(0);
            $table->decimal('total_cost', 10, 2)->default(0);
            $table->decimal('total_cost_inc_vat', 10, 2)->nullable();
            $table->boolean('archive')->default(false);
            $table->string('archive_reason', 100)->nullable();
            $table->string('archive_by', 100)->nullable();
            $table->foreignId('type_id')->nullable();
        });

        Schema::create('vehicle_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->string('image')->nullable();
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
            $table->string('price_check')->default('orange');
            $table->json('features')->nullable();
            $table->string('emissions')->nullable();
            $table->string('owners')->nullable();
            $table->string('doors')->nullable();
            $table->string('bhp')->nullable();
            $table->string('mpg')->nullable();
            $table->string('seats')->nullable();
            $table->string('transmission')->nullable();
            $table->json('exciting_features')->nullable();
        });

        Schema::create('models', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('make');
        });

        Schema::create('vehicle_types', function (Blueprint $table): void {
            $table->id();
            $table->string('type');
            $table->foreignId('dealer_id');
            $table->string('status')->default('active');
            $table->string('name')->nullable();
        });

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->integer('order')->default(0);
        });

        Schema::create('vat_types', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->decimal('rate', 4, 2)->default(0);
            $table->string('status')->default('active');
            $table->string('type')->default('purchases');
            $table->boolean('parts')->default(false);
            $table->boolean('include_in_tax_report')->default(true);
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

        Schema::create('integrations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('dealer_id');
            $table->string('name');
            $table->text('value')->nullable();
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

        Schema::create('quotes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('lead_id');
        });

        Schema::create('reminders', function (Blueprint $table): void {
            $table->id();
            $table->nullableMorphs('linked_object');
        });

        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable();
        });

        Schema::create('job_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->nullable();
            $table->foreignId('vehicle_id')->nullable();
        });

        Schema::create('applied_costs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id')->nullable();
        });

        Schema::create('vehicle_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('vehicle_id');
        });

        Schema::create('parts_purchases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->nullable();
        });

        Schema::create('parts_sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->nullable();
        });
    }
}
