<?php

namespace Tests\Feature\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

trait CreatesJobCardWorkflowSchema
{
    protected function createWorkflowSchema(): void
    {
        Schema::table('job_cards', function (Blueprint $table): void {
            $table->foreignId('job_card_work_category_id')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('contact_phone')->nullable();
            $table->string('vehicle_make')->default('');
            $table->string('vehicle_model')->nullable();
            $table->string('vehicle_trim')->default('');
            $table->string('vehicle_vin')->nullable();
            $table->string('vehicle_engine', 10)->nullable();
            $table->string('vehicle_fuel', 50)->nullable();
            $table->date('date_first_reg')->nullable();
            $table->string('previous_registration')->nullable();
            $table->text('address')->nullable();
            $table->boolean('archived')->default(false);
            $table->string('xero_id')->nullable();
            $table->integer('legacy_type_id')->nullable();
        });
        Schema::table('job_cards_lines', function (Blueprint $table): void {
            $table->string('description')->default('');
            $table->decimal('price', 10, 2)->default(0);
            $table->decimal('vat', 5, 2)->default(0);
            $table->decimal('discount', 5, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->string('code')->default('');
            $table->boolean('processed')->default(false);
            $table->integer('order')->default(0);
            $table->text('additional_description')->nullable();
        });
        Schema::create('job_cards_extras', function (Blueprint $table): void {
            $table->foreignId('id')->primary();
            $table->foreignId('technician_id')->default(0);
            $table->string('technician_name')->nullable();
            $table->integer('odometer')->nullable();
            $table->string('odometer_type')->nullable();
            $table->text('instructions')->nullable();
            $table->timestamp('next_service')->nullable();
            $table->integer('next_service_odometer')->nullable();
            $table->string('next_service_odometer_type')->nullable();
            $table->string('claim_number')->nullable();
            $table->string('reference')->nullable();
            $table->text('job_description')->nullable();
            $table->text('advisor_notes')->nullable();
            $table->text('files')->default('[]');
            $table->boolean('sent_to_technician')->default(false);
            $table->timestamp('send_to_technician_date')->nullable();
        });
        Schema::create('job_cards_faults', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->text('description');
        });
        Schema::create('job_cards_notes_carried_out', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_id');
            $table->string('description', 1000);
        });
        Schema::create('job_cards_notes_outstanding', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_id');
            $table->string('description', 2000)->nullable();
        });
        Schema::create('job_cards_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('dealer_id');
            $table->string('user')->nullable();
            $table->string('event');
            $table->timestamp('date');
            $table->text('new_data')->nullable();
            $table->text('updated_data')->nullable();
        });
        Schema::create('job_cards_vehicle_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            foreach (['mileage', 'odometer_type', 'tyre_size', 'lf', 'rf', 'lr', 'rr', 'spare', 'nut_location', 'fb', 'rb', 'oil_type', 'oil_amount', 'gear_oil', 'coolant_amount', 'ad_blue_amount'] as $column) {
                $table->string($column)->nullable();
            }
        });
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
        Schema::create('schedule_time_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->foreignId('user_id');
            $table->timestamp('start');
            $table->timestamp('end')->nullable();
            $table->foreignId('updated_by_id');
            $table->string('status')->default('pending');
        });
        Schema::create('job_cards_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('job_card_id');
            $table->string('name');
            $table->string('file');
            $table->string('mime')->nullable();
            $table->integer('size')->nullable();
            $table->timestamp('created')->nullable();
            $table->foreignId('created_by_id')->nullable();
            $table->foreignId('dealer_id');
        });
    }
}
