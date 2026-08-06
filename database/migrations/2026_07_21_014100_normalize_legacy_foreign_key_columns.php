<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `api_logs` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `applied_costs` MODIFY `cost_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `applied_costs` MODIFY `date_applied` timestamp NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `dealers` MODIFY `subscription_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `error_logs` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `error_logs` MODIFY `user_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `job_cards` MODIFY `contact_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `job_cards` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `links` MODIFY `contact_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `links` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `notes` MODIFY `vehicle_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `pages` MODIFY `date_published` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `pages` MODIFY `parent_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `parts_purchases_lines` MODIFY `part_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `parts_sales` MODIFY `contact_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `parts_sales` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales` MODIFY `customer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales` MODIFY `vehicle_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales_extras` MODIFY `trade_vehicle_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales_extras` MODIFY `vat_type_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `schedules` MODIFY `job_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `subscriptions` MODIFY `trial_end` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `date_bought` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `supplier_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `vat_type_id` int(11) NULL DEFAULT NULL");
    }

    public function down(): void
    {
        // This migration intentionally does not restore the legacy non-null defaults.
    }
};