<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE `dealers` MODIFY `closed_pipeline_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `dealers` MODIFY `subscription_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `email_templates` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `error_logs` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `error_logs` MODIFY `user_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `job_cards` MODIFY `contact_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `job_cards_extras` MODIFY `send_to_technician_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `job_cards_extras` MODIFY `technician_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `notes` MODIFY `vehicle_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `pages` MODIFY `date_published` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `pages` MODIFY `parent_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `parts_purchases_lines` MODIFY `part_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `sales_extras` MODIFY `trade_vehicle_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `schedule_time_logs` MODIFY `updated_by_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `schedules` MODIFY `job_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `schedules` MODIFY `user_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `subscriptions` MODIFY `trial_end` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `users` MODIFY `date` datetime NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `category_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `dealer_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `model_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `supplier_id` int(11) NULL DEFAULT NULL");
        DB::statement("ALTER TABLE `vehicles` MODIFY `vat_type_id` int(11) NULL DEFAULT NULL");
    }

    public function down(): void
    {
        // This migration intentionally does not restore the legacy non-null defaults.
    }
};