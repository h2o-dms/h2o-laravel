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
        });

        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->nullable();
        });

        Schema::create('job_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contact_id')->nullable();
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
