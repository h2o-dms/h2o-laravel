<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('lead_emails')->where(function ($query): void {
            $query->whereNull('dealer_id')->orWhere('dealer_id', '<=', 0);
        })->delete();

        DB::table('lead_emails')->whereNotExists(function ($query): void {
            $query->selectRaw('1')->from('dealers')->whereColumn('dealers.id', 'lead_emails.dealer_id');
        })->delete();

        DB::table('lead_emails')->where(function ($query): void {
            $query->where('lead_id', '<=', 0)->orWhereNotExists(function ($leads): void {
                $leads->selectRaw('1')->from('leads')->whereColumn('leads.id', 'lead_emails.lead_id');
            })->orWhereExists(function ($leads): void {
                $leads->selectRaw('1')->from('leads')
                    ->whereColumn('leads.id', 'lead_emails.lead_id')
                    ->whereColumn('leads.dealer_id', '<>', 'lead_emails.dealer_id');
            });
        })->update(['lead_id' => null]);

        DB::table('vehicles')->where(function ($query): void {
            $query->where('salesperson_id', '<=', 0)->orWhereNotExists(function ($users): void {
                $users->selectRaw('1')->from('users')->whereColumn('users.id', 'vehicles.salesperson_id');
            })->orWhereExists(function ($users): void {
                $users->selectRaw('1')->from('users')
                    ->whereColumn('users.id', 'vehicles.salesperson_id')
                    ->whereColumn('users.dealer_id', '<>', 'vehicles.dealer_id');
            });
        })->update(['salesperson_id' => null]);

        Schema::table('lead_emails', function (Blueprint $table): void {
            $table->integer('dealer_id')->nullable(false)->change();
            $table->foreign('dealer_id', 'lead_emails_dealer_id_foreign')->references('id')->on('dealers')->restrictOnDelete();
            $table->foreign('lead_id', 'lead_emails_lead_id_foreign')->references('id')->on('leads')->nullOnDelete();
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->foreign('salesperson_id', 'vehicles_salesperson_id_foreign')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('lead_emails', function (Blueprint $table): void {
            $table->dropForeign('lead_emails_dealer_id_foreign');
            $table->dropForeign('lead_emails_lead_id_foreign');
            $table->integer('dealer_id')->nullable()->change();
        });

        Schema::table('vehicles', function (Blueprint $table): void {
            $table->dropForeign('vehicles_salesperson_id_foreign');
        });
    }
};
