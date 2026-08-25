<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();

        DB::unprepared(<<<'SQL'
CREATE TABLE `contents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(255) NOT NULL,
  `plugin` varchar(255) DEFAULT NULL,
  `page` varchar(255) DEFAULT NULL,
  `details` text DEFAULT NULL,
  `status` varchar(12) NOT NULL DEFAULT 'on',
  `order` int(11) NOT NULL DEFAULT 0,
  `position` varchar(255) NOT NULL DEFAULT '[0]',
  `site_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `dashboards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order` int(11) NOT NULL,
  `plugin` varchar(255) DEFAULT NULL,
  `widget` varchar(255) NOT NULL,
  `settings` varchar(1000) DEFAULT '{}',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `dealers` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `address` varchar(2000) NOT NULL DEFAULT '{}',
  `email` varchar(255) NOT NULL,
  `contact_number` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `stripe_id` varchar(255) DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `default_payment` varchar(255) DEFAULT NULL,
  `invoice` varchar(2000) NOT NULL DEFAULT '{}',
  `simi` int(1) DEFAULT 0,
  `subscription_id` int(11) NOT NULL DEFAULT 0,
  `price_check` int(11) NOT NULL DEFAULT 15,
  `closed_pipeline_enabled` int(11) NOT NULL DEFAULT 0,
  `lifts` int(11) DEFAULT 0,
  `ready_for_sale` varchar(4) NOT NULL DEFAULT 'no',
  `stock_balance` varchar(5) NOT NULL DEFAULT 'no',
  `currency` varchar(3) NOT NULL DEFAULT 'EUR',
  `multi_address` varchar(2200) NOT NULL DEFAULT '{}',
  `warranty_doc_path` varchar(300) DEFAULT NULL,
  `active_period_start` date DEFAULT NULL,
  `active_period_end` date DEFAULT NULL,
  `part_sale_tolerance` int(11) NOT NULL DEFAULT 0,
  `parts_depreciation` varchar(2000) NOT NULL DEFAULT '{}',
  `sales_sheet` int(11) NOT NULL DEFAULT 0,
  `tan` varchar(15) DEFAULT NULL,
  `tech_profile_data` varchar(5) NOT NULL DEFAULT 'off',
  PRIMARY KEY (`id`),
  UNIQUE KEY `dealerEmail` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `absences` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `type` varchar(100) DEFAULT NULL,
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `start_time` time DEFAULT NULL,
  `end_time` time DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `api_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` timestamp NOT NULL DEFAULT current_timestamp(),
  `dealer_id` int(11) NOT NULL,
  `ip` varchar(15) NOT NULL,
  `request` text NOT NULL,
  `response` text NOT NULL,
  `status` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `applied_costs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `cost_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `amount` decimal(10,2) NOT NULL,
  `vat` decimal(10,2) NOT NULL,
  `date_applied` timestamp NOT NULL DEFAULT current_timestamp(),
  `applied_by` varchar(255) NOT NULL,
  `vat_rate` decimal(4,2) NOT NULL,
  `description_line` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `aprs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `periods` varchar(2000) DEFAULT '{}',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `automations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `section` varchar(35) NOT NULL,
  `title` varchar(255) NOT NULL,
  `rules` varchar(3000) NOT NULL DEFAULT '[]',
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `actions` varchar(3000) NOT NULL DEFAULT '[]',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `breaks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `day` int(1) NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `order` int(11) DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `contacts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `first_name` varchar(255) NOT NULL,
  `last_name` varchar(255) NOT NULL,
  `email` varchar(255) NOT NULL,
  `phone_number` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `dealer_id` int(11) NOT NULL,
  `address` varchar(2000) NOT NULL DEFAULT '{}',
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `gdpr` varchar(2000) NOT NULL DEFAULT '{}',
  `comms` varchar(2000) NOT NULL DEFAULT '{}',
  `type` varchar(35) NOT NULL DEFAULT 'supplier',
  `custom` varchar(2000) NOT NULL DEFAULT '{}',
  `xero_id` varchar(255) DEFAULT NULL,
  `mobile` varchar(255) DEFAULT NULL,
  `name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `contact_deposits` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `user_name` varchar(100) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `note` varchar(25) DEFAULT NULL,
  `cost_code` varchar(50) NOT NULL,
  `bank_code` varchar(50) DEFAULT NULL,
  `bank_name` varchar(255) DEFAULT NULL,
  `xero_id` varchar(100) DEFAULT NULL,
  `xero_invoice_number` varchar(100) DEFAULT NULL,
  `xero_status` varchar(30) NOT NULL DEFAULT 'not_sent',
  `status` varchar(30) NOT NULL DEFAULT 'active',
  `created` datetime NOT NULL DEFAULT current_timestamp(),
  `sent` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `depositDealer` (`dealer_id`),
  KEY `depositContact` (`contact_id`),
  KEY `depositUser` (`user_id`),
  KEY `depositXeroStatus` (`xero_status`),
  KEY `depositStatus` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `conversations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `type` enum('direct','group') NOT NULL DEFAULT 'direct',
  `dealer_id` int(11) NOT NULL,
  `status` enum('active','archived','deleted') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `sys_dealer_conversations_dealer_IDX` (`dealer_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `conversation_messages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `author_id` int(11) NOT NULL,
  `conversation_id` int(11) NOT NULL,
  `content` text NOT NULL,
  `type` enum('text','file','image','tag') NOT NULL DEFAULT 'text',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `edited_at` timestamp NULL DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sys_dealer_conversations_messages_authorId_IDX` (`author_id`) USING BTREE,
  KEY `sys_dealer_conversations_messages_conversationId_IDX` (`conversation_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `conversation_user` (
  `user_id` int(11) NOT NULL,
  `conversation_id` int(11) NOT NULL,
  `last_read_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`conversation_id`,`user_id`),
  KEY `sys_dealer_conversations_users_userId_IDX` (`user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `costs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `dealer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `description` varchar(2000) NOT NULL,
  `default_amount` decimal(10,2) NOT NULL,
  `vat_rate` decimal(4,2) NOT NULL,
  `xero_code` varchar(255) DEFAULT '200',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `custom_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `category` varchar(100) NOT NULL,
  `status` varchar(100) DEFAULT 'active',
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `custom_fields` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `name` varchar(255) NOT NULL,
  `section` varchar(255) NOT NULL,
  `type` varchar(255) NOT NULL,
  `category` varchar(255) NOT NULL,
  `options` varchar(2000) NOT NULL DEFAULT '[]',
  `required` varchar(5) NOT NULL DEFAULT 'no',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `content` text NOT NULL,
  `reply_address` varchar(255) DEFAULT NULL,
  `alias` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `finance_companies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `address` varchar(1000) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `phone_number` varchar(100) DEFAULT NULL,
  `send_invoice` varchar(3) DEFAULT '',
  `xero_id` varchar(255) DEFAULT NULL,
  `warranty` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `integrations` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `value` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `date` datetime DEFAULT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(255) NOT NULL,
  `contact_id` int(11) NOT NULL DEFAULT 0,
  `registration` varchar(255) DEFAULT NULL,
  `contact_name` varchar(255) DEFAULT NULL,
  `contact_email` varchar(255) DEFAULT NULL,
  `contact_phone` varchar(255) DEFAULT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `number` int(11) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `priority` int(11) NOT NULL,
  `legacy_type_id` int(11) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `vehicle_make` varchar(255) NOT NULL,
  `vehicle_trim` varchar(255) NOT NULL,
  `address` varchar(1000) DEFAULT NULL,
  `vehicle_vin` varchar(255) DEFAULT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `vehicle_model` varchar(255) DEFAULT NULL,
  `archived` int(11) NOT NULL DEFAULT 0,
  `vehicle_engine` varchar(10) DEFAULT NULL,
  `vehicle_fuel` varchar(50) DEFAULT NULL,
  `date_first_reg` date DEFAULT NULL,
  `job_card_pipeline_id` int(11) DEFAULT NULL,
  `job_card_work_category_id` int(11) DEFAULT NULL,
  `previous_registration` varchar(100) DEFAULT NULL,
  `warranty_partner_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_card_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `file` varchar(255) NOT NULL,
  `mime` varchar(50) DEFAULT NULL,
  `size` int(11) DEFAULT NULL,
  `created` datetime DEFAULT current_timestamp(),
  `created_by_id` int(11) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `docJobcard` (`job_card_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_extras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `collection` datetime DEFAULT NULL,
  `technician_id` int(11) NOT NULL DEFAULT 0,
  `odometer` int(11) DEFAULT NULL,
  `odometer_type` varchar(255) DEFAULT NULL,
  `instructions` text DEFAULT NULL,
  `next_service` timestamp NULL DEFAULT NULL,
  `next_service_odometer` int(11) DEFAULT NULL,
  `next_service_odometer_type` varchar(255) DEFAULT NULL,
  `final_check` varchar(255) DEFAULT NULL,
  `final_check_date` timestamp NULL DEFAULT NULL,
  `claim_number` varchar(255) DEFAULT NULL,
  `promotion_used` varchar(255) DEFAULT NULL,
  `annual_mileage` varchar(255) DEFAULT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `xero_tracking` longtext DEFAULT NULL,
  `technician_name` varchar(255) DEFAULT NULL,
  `files` varchar(1000) NOT NULL DEFAULT '[]',
  `sent_to_technician` tinyint(1) NOT NULL DEFAULT 0,
  `approved_by_id` int(5) DEFAULT NULL,
  `send_to_approval_by_id` int(5) DEFAULT NULL,
  `job_description` varchar(2000) DEFAULT NULL,
  `tyres_info` varchar(200) DEFAULT NULL,
  `advisor_notes` varchar(2000) DEFAULT NULL,
  `send_to_technician_date` datetime DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_faults` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_card_id` int(11) NOT NULL,
  `description` varchar(1000) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `item_type` varchar(35) NOT NULL,
  `description` varchar(1000) NOT NULL,
  `qty` decimal(5,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `vat` decimal(4,2) NOT NULL,
  `discount` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `job_card_id` int(11) NOT NULL,
  `code` varchar(255) NOT NULL,
  `processed` int(11) NOT NULL DEFAULT 0,
  `order` int(11) NOT NULL DEFAULT 0,
  `additional_description` varchar(10000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `sys_dealer_job_cards_lines_lineJobcard_IDX` (`job_card_id`,`item_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_logs` (
  `user` varchar(100) DEFAULT NULL,
  `event` varchar(100) DEFAULT NULL,
  `date` datetime DEFAULT NULL,
  `job_card_id` int(11) NOT NULL,
  `new_data` text DEFAULT NULL,
  `updated_data` text DEFAULT NULL,
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_notes_carried_out` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(11) NOT NULL,
  `description` varchar(1000) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_notes_outstanding` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `job_id` int(11) NOT NULL,
  `description` varchar(2000) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) DEFAULT NULL,
  `message` text DEFAULT NULL,
  `is_active` tinyint(4) DEFAULT 1,
  `closed_by_id` int(11) DEFAULT NULL,
  `closed_at` datetime DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_card_pipelines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  `status` varchar(20) DEFAULT 'active',
  `user_id` int(11) DEFAULT NULL,
  `is_default` tinyint(1) DEFAULT 0,
  `job_status` varchar(10) DEFAULT 'active',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `lines` text NOT NULL,
  `faults` text DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_cards_vehicle_details` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `mileage` varchar(100) DEFAULT NULL,
  `rf` varchar(100) DEFAULT NULL,
  `lf` varchar(100) DEFAULT NULL,
  `rr` varchar(100) DEFAULT NULL,
  `lr` varchar(100) DEFAULT NULL,
  `spare` varchar(100) DEFAULT NULL,
  `nut_location` varchar(100) DEFAULT NULL,
  `fb` varchar(100) DEFAULT NULL,
  `rb` varchar(100) DEFAULT NULL,
  `oil_type` varchar(100) DEFAULT NULL,
  `oil_amount` varchar(100) DEFAULT NULL,
  `ad_blue_amount` varchar(100) DEFAULT NULL,
  `job_card_id` int(11) NOT NULL,
  `tyre_size` varchar(100) DEFAULT NULL,
  `gear_oil` varchar(100) DEFAULT NULL,
  `coolant_amount` varchar(100) DEFAULT NULL,
  `odometer_type` varchar(10) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `keyboards` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `positions` int(11) NOT NULL DEFAULT 10,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `leads` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `customer_id` int(11) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `first_name` varchar(100) NOT NULL,
  `last_name` varchar(100) DEFAULT NULL,
  `phone_number` varchar(35) DEFAULT NULL,
  `salesperson_id` int(11) DEFAULT NULL,
  `type` varchar(35) NOT NULL DEFAULT 'open',
  `address` varchar(2000) DEFAULT '{}',
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `custom` varchar(2000) DEFAULT '{}',
  `mobile_number` varchar(35) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `sys_dealer_leads_leadDealer_IDX` (`dealer_id`) USING BTREE,
  KEY `sys_dealer_leads_leadSalesperson_IDX` (`salesperson_id`) USING BTREE,
  KEY `sys_dealer_leads_leadType_IDX` (`type`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `lead_vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `lead_id` int(11) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `registration` varchar(100) NOT NULL,
  `make` varchar(100) NOT NULL,
  `model` varchar(100) NOT NULL,
  `trim` varchar(100) DEFAULT NULL,
  `saved` timestamp NOT NULL DEFAULT current_timestamp(),
  `custom` varchar(2000) DEFAULT NULL,
  `image` varchar(255) DEFAULT NULL,
  `status` varchar(15) DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `sys_dealer_lead_vehicles_leadVehicleDealer_Lead_IDX` (`dealer_id`,`lead_id`,`saved`) USING BTREE,
  KEY `sys_dealer_lead_vehicles_leadVehicleDealer_Vehicle_IDX` (`dealer_id`,`vehicle_id`,`saved`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `links` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `registration` varchar(255) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `make` varchar(255) NOT NULL,
  `model` varchar(255) NOT NULL,
  `trim` varchar(255) DEFAULT NULL,
  `saved` timestamp NOT NULL DEFAULT current_timestamp(),
  `vin` varchar(255) DEFAULT NULL,
  `vehicle_id` int(11) DEFAULT NULL,
  `previous_registration` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `linkRegistration` (`registration`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `models` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `make` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `notes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `date` timestamp NOT NULL DEFAULT current_timestamp(),
  `vehicle_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `content` varchar(2000) NOT NULL,
  `by` varchar(255) NOT NULL,
  `type` varchar(35) NOT NULL DEFAULT 'general',
  `contact` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `opening_times` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `title` int(11) DEFAULT NULL,
  `start` datetime DEFAULT NULL,
  `end` datetime DEFAULT NULL,
  `notes` varchar(100) DEFAULT NULL,
  `color` varchar(100) DEFAULT NULL,
  `group_id` varchar(20) DEFAULT NULL,
  `type` varchar(100) NOT NULL DEFAULT 'open',
  `status` varchar(100) NOT NULL DEFAULT 'active',
  `duration` decimal(5,2) DEFAULT 0.00,
  `date` datetime DEFAULT NULL,
  `repeat` enum('none','daily','weekdays','weekends','saturday','sunday') DEFAULT 'none',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `overheads_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `added_by` varchar(255) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `contact_name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `xero_tracking` longtext DEFAULT NULL,
  `update_date` datetime DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `sys_dealer_overheads_transactions_transactId_IDX` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `overheads_transactions_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL DEFAULT 0,
  `name` varchar(255) NOT NULL,
  `file` varchar(255) DEFAULT NULL,
  `mime` varchar(50) DEFAULT NULL,
  `size` int(11) DEFAULT NULL,
  `created` datetime DEFAULT current_timestamp(),
  `created_by_id` int(11) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `overheads_transactions_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `transaction_id` int(11) NOT NULL,
  `overhead_name` varchar(255) NOT NULL,
  `description` varchar(2000) DEFAULT NULL,
  `qty` int(11) NOT NULL DEFAULT 1,
  `overhead_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `vat_rate` decimal(4,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `xero_code` varchar(255) DEFAULT '200',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `page_checks` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) DEFAULT NULL,
  `page` varchar(150) DEFAULT NULL,
  `dealer_id` int(11) DEFAULT NULL,
  `timestamp` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `code` varchar(255) NOT NULL,
  `name` varchar(255) NOT NULL,
  `stock` decimal(10,3) NOT NULL DEFAULT 0.000,
  `last_sold` timestamp NULL DEFAULT NULL,
  `last_bought` timestamp NULL DEFAULT NULL,
  `last_supplier_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts_extras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `stock` int(11) NOT NULL DEFAULT 0,
  `replacement_code` varchar(255) DEFAULT NULL,
  `bin_number` varchar(255) DEFAULT NULL,
  `cost_price` decimal(10,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `retail_vat` decimal(4,2) NOT NULL DEFAULT 23.00,
  `service_vat` decimal(4,2) NOT NULL DEFAULT 13.50,
  `custom` varchar(2000) NOT NULL DEFAULT '{}',
  `xero_p_code` varchar(255) DEFAULT '200',
  `xero_s_code` varchar(255) DEFAULT '205',
  `retail_price` decimal(10,2) NOT NULL,
  `xero_c_code` varchar(100) DEFAULT '205',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts_purchases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `added_by` varchar(255) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `contact_name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `xero_id` varchar(255) DEFAULT '200',
  `reference` varchar(255) DEFAULT NULL,
  `type` varchar(32) NOT NULL DEFAULT 'invoice',
  `xero_tracking` longtext DEFAULT NULL,
  `updated_date` datetime DEFAULT current_timestamp(),
  `total` decimal(10,2) NOT NULL,
  `vat` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts_purchases_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `purchase_id` int(11) NOT NULL,
  `part_code` varchar(255) NOT NULL,
  `description` varchar(255) NOT NULL,
  `qty` int(11) NOT NULL,
  `part_id` int(11) NOT NULL,
  `cost` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `additional_description` varchar(255) DEFAULT NULL,
  `xero_code` varchar(100) DEFAULT NULL,
  `vat` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts_sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `date` timestamp NULL DEFAULT NULL,
  `total` decimal(10,2) NOT NULL,
  `vat` decimal(10,2) NOT NULL,
  `added_by` varchar(255) NOT NULL,
  `contact_id` int(11) NOT NULL,
  `contact_name` varchar(255) NOT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `xero_tracking` longtext DEFAULT NULL,
  `is_quote` tinyint(1) DEFAULT 0,
  `xero_code` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `parts_sales_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sale_id` int(11) NOT NULL,
  `part_id` int(11) NOT NULL,
  `qty` decimal(10,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `vat` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `description` varchar(255) NOT NULL,
  `part_code` varchar(255) NOT NULL,
  `discount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `additional_description` varchar(100) DEFAULT NULL,
  `xero_c_code` varchar(100) DEFAULT '205',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `job_card_work_categories` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(100) NOT NULL,
  `legacy_dealer_id` int(11) DEFAULT NULL,
  `status` varchar(100) NOT NULL DEFAULT 'active',
  `job_status` varchar(20) NOT NULL DEFAULT 'active',
  `mandatory` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product` varchar(100) NOT NULL,
  `nickname` varchar(100) DEFAULT NULL,
  `interval` varchar(100) DEFAULT NULL,
  `amount` float NOT NULL,
  `currency` varchar(5) DEFAULT 'eur',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `quotes` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `added_by` varchar(255) NOT NULL,
  `lead_id` int(11) NOT NULL,
  `lead_name` varchar(255) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `reference` varchar(255) DEFAULT NULL,
  `update_date` datetime DEFAULT current_timestamp(),
  `note` varchar(1000) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`),
  UNIQUE KEY `sys_dealer_quotes_quoteId_IDX` (`id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `quotes_lines` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `item_id` int(11) NOT NULL,
  `item_type` varchar(35) NOT NULL,
  `description` varchar(1000) NOT NULL,
  `qty` decimal(5,2) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `vat` decimal(4,2) NOT NULL,
  `discount` decimal(10,2) NOT NULL,
  `total` decimal(10,2) NOT NULL,
  `quote_id` int(11) NOT NULL,
  `code` varchar(255) NOT NULL,
  `order` int(11) NOT NULL DEFAULT 0,
  `additional_description` varchar(10000) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `reminders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `created_by_user_id` int(11) NOT NULL,
  `title` varchar(100) NOT NULL,
  `notes` text DEFAULT NULL,
  `linked_object_type` enum('vehicle','sale','jobcard','contact','lead') DEFAULT NULL,
  `linked_object_id` int(11) DEFAULT NULL,
  `linked_object_label` varchar(255) DEFAULT NULL,
  `due_at` timestamp NULL DEFAULT NULL,
  `email_notifications` tinyint(4) NOT NULL DEFAULT 0,
  `email_sent_at` timestamp NULL DEFAULT NULL,
  `status` enum('active','completed','archived','deleted') NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  KEY `reminders_dealerId_forUserId_status_IDX` (`dealer_id`,`status`) USING BTREE,
  KEY `reminders_dealerId_status_dueDate_IDX` (`dealer_id`,`status`,`due_at`) USING BTREE,
  KEY `reminders_createdByUserId_IDX` (`created_by_user_id`) USING BTREE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `reminder_user` (
  `reminder_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  PRIMARY KEY (`reminder_id`,`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `reports` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `section` varchar(35) NOT NULL,
  `created_date` datetime NOT NULL DEFAULT current_timestamp(),
  `created_by` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `fields` varchar(3000) NOT NULL DEFAULT '[]',
  `rules` text NOT NULL,
  `share` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `sales` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `date` datetime DEFAULT NULL,
  `expected_date` datetime DEFAULT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'booked',
  `retail_price` decimal(10,2) NOT NULL,
  `discount` decimal(10,2) NOT NULL,
  `salesperson_id` int(11) DEFAULT NULL,
  `vat` decimal(10,2) NOT NULL,
  `costs` decimal(10,2) NOT NULL,
  `net_profit` decimal(10,2) NOT NULL,
  `gross_profit` decimal(10,2) NOT NULL,
  `costs_vat` decimal(10,2) NOT NULL,
  `customer_id` int(11) NOT NULL,
  `customer_name` varchar(255) NOT NULL,
  `parts` decimal(10,2) NOT NULL,
  `parts_vat` decimal(10,2) NOT NULL,
  `salesperson_name` varchar(255) DEFAULT NULL,
  `net_invoice` decimal(10,2) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  `days` int(11) DEFAULT NULL,
  `key_terms` varchar(2000) DEFAULT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `gross_net_profit` decimal(10,2) NOT NULL DEFAULT 0.00,
  `finance_subsidy` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `sales_extras` (
  `id` int(11) NOT NULL,
  `date_recorded` timestamp NOT NULL DEFAULT current_timestamp(),
  `recorded_by` varchar(255) NOT NULL,
  `vat_type_id` int(11) NOT NULL,
  `vat_scheme` varchar(35) NOT NULL DEFAULT 'margin',
  `odometer` varchar(255) DEFAULT NULL,
  `warranty_expiry` datetime DEFAULT NULL,
  `payment_method` varchar(255) DEFAULT NULL,
  `odometer_type` varchar(35) NOT NULL DEFAULT 'km',
  `trade_in` varchar(3) NOT NULL DEFAULT 'no',
  `trade_vehicle_id` int(11) NOT NULL DEFAULT 0,
  `custom_fields` varchar(3000) NOT NULL DEFAULT '{}',
  `invoiced_method` varchar(2000) NOT NULL DEFAULT '{}',
  `deposit_payments` varchar(1000) NOT NULL DEFAULT '{}',
  `xero_tracking` longtext DEFAULT NULL,
  `company` varchar(100) DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `schedules` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `job_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `start` datetime NOT NULL,
  `length` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `details` varchar(200) DEFAULT NULL,
  `completed_by_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `schedule_time_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `job_card_id` int(11) NOT NULL,
  `start` timestamp NOT NULL DEFAULT current_timestamp(),
  `end` datetime DEFAULT NULL,
  `updated_by_id` int(11) NOT NULL,
  `status` varchar(100) DEFAULT 'pending',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `status` varchar(100) NOT NULL DEFAULT 'active',
  `plan_id` int(11) NOT NULL,
  `trial_end` datetime NOT NULL,
  `period_start` datetime NOT NULL,
  `period_end` datetime NOT NULL,
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `target_hours` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `description` varchar(100) DEFAULT NULL,
  `start` datetime NOT NULL,
  `end` datetime NOT NULL,
  `color` varchar(100) DEFAULT NULL,
  `group_id` varchar(100) DEFAULT NULL,
  `type` varchar(100) DEFAULT NULL,
  `notes` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vat_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `rate` decimal(4,2) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `scheme` varchar(35) NOT NULL DEFAULT 'qualifying',
  `type` varchar(35) NOT NULL DEFAULT 'purchases',
  `parts` tinyint(1) DEFAULT 0,
  `parts_type` varchar(20) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicles` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `model_id` int(11) NOT NULL,
  `trim` varchar(255) NOT NULL,
  `registration` varchar(255) NOT NULL,
  `chassis` varchar(255) NOT NULL,
  `reg_book` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL,
  `purchase_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `vat_type_id` int(11) NOT NULL,
  `dealer_id` int(11) NOT NULL,
  `date_bought` datetime NOT NULL DEFAULT current_timestamp(),
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `added_by` varchar(255) NOT NULL,
  `stock_number` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `sticker_price` decimal(10,2) NOT NULL,
  `category_id` int(11) NOT NULL DEFAULT 0,
  `make_name` varchar(255) NOT NULL,
  `model_name` varchar(255) NOT NULL,
  `supplier_name` varchar(255) NOT NULL,
  `type` varchar(25) NOT NULL DEFAULT 'used',
  `ready_for_sale` varchar(35) NOT NULL DEFAULT 'no',
  `vat` decimal(10,2) NOT NULL,
  `xero_id` varchar(255) DEFAULT NULL,
  `total_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_cost_inc_vat` decimal(10,2) DEFAULT NULL,
  `archive` tinyint(1) DEFAULT 0,
  `archive_reason` varchar(100) DEFAULT NULL,
  `archive_by` varchar(100) DEFAULT NULL,
  `type_id` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicle_documents` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `vehicle_id` int(11) NOT NULL,
  `name` varchar(255) NOT NULL,
  `file` varchar(255) NOT NULL,
  `mime` varchar(50) DEFAULT NULL,
  `size` int(11) DEFAULT NULL,
  `created` datetime DEFAULT current_timestamp(),
  `created_by_id` int(11) DEFAULT NULL,
  `dealer_id` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `docVehicle` (`vehicle_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicle_extras` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `colour` varchar(255) NOT NULL,
  `engine` varchar(255) NOT NULL,
  `image` varchar(255) DEFAULT NULL,
  `body` varchar(255) NOT NULL,
  `first_reg` datetime DEFAULT NULL,
  `nct_expiry` datetime DEFAULT NULL,
  `stocking_balance` varchar(10) DEFAULT NULL,
  `stock_provision` varchar(10) DEFAULT NULL,
  `year` int(11) DEFAULT NULL,
  `fuel` varchar(35) NOT NULL,
  `odometer` int(11) NOT NULL,
  `odometer_type` varchar(35) NOT NULL,
  `key_location` int(11) NOT NULL,
  `key_position` int(11) NOT NULL,
  `advertise` varchar(10) NOT NULL DEFAULT 'no',
  `imported` varchar(10) NOT NULL,
  `import_data` varchar(2000) NOT NULL DEFAULT '{}',
  `custom` varchar(2000) NOT NULL DEFAULT '{}',
  `trade_in` varchar(255) NOT NULL DEFAULT 'no',
  `key_location_text` varchar(255) DEFAULT NULL,
  `trade_in_contact_id` int(11) DEFAULT NULL,
  `price_check` varchar(10) NOT NULL DEFAULT 'orange',
  `last_check` date DEFAULT NULL,
  `vehicle_description` varchar(3000) DEFAULT NULL,
  `features` varchar(10000) NOT NULL DEFAULT '{}',
  `inc_vat_price_api` decimal(10,2) DEFAULT NULL,
  `finance_option_api` varchar(2000) DEFAULT '{}',
  `emissions` varchar(11) DEFAULT NULL,
  `mpg` varchar(3) DEFAULT NULL,
  `owners` varchar(2) DEFAULT NULL,
  `doors` varchar(2) DEFAULT NULL,
  `bhp` varchar(5) DEFAULT NULL,
  `seats` varchar(2) DEFAULT NULL,
  `road_tax` varchar(4) DEFAULT NULL,
  `tax_class` varchar(100) DEFAULT NULL,
  `transmission` varchar(11) DEFAULT NULL,
  `vehicle_api` varchar(400) DEFAULT NULL,
  `xero_tracking` longtext DEFAULT NULL,
  `exciting_features` varchar(10000) NOT NULL DEFAULT '{}',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicle_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `vehicle_id` int(11) NOT NULL,
  `vehicle_stock_number` varchar(64) NOT NULL DEFAULT '',
  `vehicle_registration` varchar(64) NOT NULL DEFAULT '',
  `vehicle_name` varchar(255) NOT NULL DEFAULT '',
  `field` varchar(64) NOT NULL,
  `field_label` varchar(255) NOT NULL DEFAULT '',
  `value_type` varchar(32) NOT NULL DEFAULT 'text',
  `event` varchar(32) NOT NULL DEFAULT 'updated',
  `old_data` text DEFAULT NULL,
  `new_data` text DEFAULT NULL,
  `old_value` varchar(64) NOT NULL DEFAULT '',
  `new_value` varchar(64) NOT NULL DEFAULT '',
  `user_id` int(11) NOT NULL DEFAULT 0,
  `user` varchar(255) NOT NULL DEFAULT '',
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `vehicle_lookup` (`dealer_id`,`vehicle_id`),
  KEY `stock_lookup` (`vehicle_stock_number`),
  KEY `field_lookup` (`field`),
  KEY `field_label_lookup` (`field_label`),
  KEY `value_type_lookup` (`value_type`),
  KEY `user_lookup` (`user_id`),
  KEY `report_lookup` (`dealer_id`,`field`,`date`),
  KEY `date_lookup` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicle_types` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `type` varchar(100) NOT NULL,
  `dealer_id` int(11) DEFAULT NULL,
  `status` varchar(100) NOT NULL DEFAULT 'active',
  `xero_p_code` varchar(100) DEFAULT NULL,
  `xero_s_code` varchar(100) DEFAULT NULL,
  `name` varchar(100) DEFAULT NULL,
  `include_current_stock_calc` tinyint(1) NOT NULL DEFAULT 1,
  `include_days_in_stock_calc` tinyint(1) NOT NULL DEFAULT 1,
  `include_vehicle_stock_calc` tinyint(1) NOT NULL DEFAULT 1,
  `include_retail_average_calc` tinyint(1) NOT NULL DEFAULT 1,
  `include_sold_days_in_stock_calc` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `vehicle_type_logs` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `action` varchar(100) NOT NULL,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `data` varchar(1000) DEFAULT NULL,
  `vehicle_type_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `views` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `dealer_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `created_by` varchar(255) NOT NULL,
  `created_date` timestamp NOT NULL DEFAULT current_timestamp(),
  `section` varchar(255) NOT NULL,
  `fields` varchar(2000) NOT NULL DEFAULT '{}',
  `share` varchar(255) DEFAULT '[]',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `system_email_templates` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `subject` varchar(255) NOT NULL,
  `content` text DEFAULT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `site_id` int(11) NOT NULL,
  `from` varchar(255) NOT NULL,
  `reply` varchar(255) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `error_logs` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` varchar(40) NOT NULL,
  `code` int(11) NOT NULL DEFAULT 500,
  `date` datetime NOT NULL DEFAULT current_timestamp(),
  `dealer_id` int(11) NOT NULL DEFAULT 0,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `user_name` varchar(255) NOT NULL DEFAULT '',
  `section` varchar(120) NOT NULL DEFAULT '',
  `subsection` varchar(120) NOT NULL DEFAULT '',
  `object_type` varchar(120) NOT NULL DEFAULT '',
  `object_id` varchar(120) NOT NULL DEFAULT '',
  `object_key` varchar(120) NOT NULL DEFAULT '',
  `method` varchar(20) NOT NULL DEFAULT '',
  `host` varchar(255) NOT NULL DEFAULT '',
  `uri` varchar(500) NOT NULL DEFAULT '',
  `referrer` varchar(500) NOT NULL DEFAULT '',
  `message` text NOT NULL,
  `public_message` varchar(255) NOT NULL DEFAULT '',
  `file` varchar(500) NOT NULL DEFAULT '',
  `line_id` int(11) NOT NULL DEFAULT 0,
  `request_data` longtext DEFAULT NULL,
  `trace` longtext DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `public_lookup` (`public_id`),
  KEY `dealer_lookup` (`dealer_id`,`date`),
  KEY `user_lookup` (`user_id`,`date`),
  KEY `object_lookup` (`object_type`,`object_id`),
  KEY `section_lookup` (`section`,`subsection`,`date`),
  KEY `date_lookup` (`date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `layouts` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `structure` text NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `menus` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `items` text DEFAULT NULL,
  `position` varchar(1000) DEFAULT '[]',
  `status` varchar(3) NOT NULL DEFAULT 'on',
  `site_id` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `meta_data` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `content` text DEFAULT NULL,
  `site_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `urls` text DEFAULT NULL,
  `location` varchar(35) NOT NULL DEFAULT 'header',
  `cookie_type` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `new_dealer_requests` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `requirer` varchar(100) NOT NULL,
  `name` varchar(100) NOT NULL,
  `email` varchar(100) NOT NULL,
  `phone` varchar(100) NOT NULL,
  `created` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'new',
  `link` varchar(255) DEFAULT NULL,
  `date` timestamp NOT NULL DEFAULT current_timestamp(),
  `icon` varchar(30) DEFAULT NULL,
  `type` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `options` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `value` varchar(1000) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `optionTitle` (`title`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `pages` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `permalink` varchar(255) NOT NULL,
  `description` varchar(255) DEFAULT NULL,
  `status` varchar(3) NOT NULL DEFAULT 'on',
  `menu_display` varchar(3) NOT NULL DEFAULT 'yes',
  `layout_id` int(11) NOT NULL,
  `seo` varchar(1000) NOT NULL DEFAULT '{}',
  `parent_id` int(11) NOT NULL DEFAULT 0,
  `order` int(11) NOT NULL DEFAULT 0,
  `protected` int(11) NOT NULL DEFAULT 0,
  `site_id` int(11) NOT NULL,
  `date_published` datetime NOT NULL,
  `date_modified` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `body_class` varchar(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `push_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `subscription` text NOT NULL,
  `types` varchar(1000) NOT NULL DEFAULT '[]',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `redirects` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `source` varchar(255) NOT NULL,
  `target` varchar(255) NOT NULL,
  `type_id` int(11) NOT NULL DEFAULT 301,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `redirectSource` (`source`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `sites` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `title` varchar(255) NOT NULL,
  `domain` varchar(255) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'unpublished',
  `theme` varchar(255) NOT NULL DEFAULT 'default',
  `force_ssl` int(11) NOT NULL DEFAULT 0,
  `force_redirect` int(11) NOT NULL DEFAULT 0,
  `force_www` int(11) NOT NULL DEFAULT 0,
  `username` varchar(255) DEFAULT NULL,
  `password` varchar(255) DEFAULT NULL,
  `seo` varchar(1000) NOT NULL DEFAULT '{}',
  `maintenance_mode` varchar(10) NOT NULL DEFAULT 'off',
  PRIMARY KEY (`id`),
  UNIQUE KEY `siteDomain` (`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `site_aliases` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `domain` varchar(255) NOT NULL,
  `site_id` int(11) NOT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  PRIMARY KEY (`id`),
  UNIQUE KEY `aliasDomain` (`domain`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TABLE `users` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `legacy_user_id` int(11) DEFAULT NULL,
  `legacy_admin_id` int(11) DEFAULT NULL,
  `name` varchar(255) NOT NULL,
  `admin_name` varchar(255) DEFAULT NULL,
  `email` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `password_reset_required` tinyint(1) NOT NULL DEFAULT 0,
  `admin_password` varchar(255) DEFAULT NULL,
  `status` varchar(35) NOT NULL DEFAULT 'active',
  `admin_status` varchar(35) DEFAULT NULL,
  `auth_code` varchar(255) DEFAULT NULL,
  `admin_auth_code` varchar(255) DEFAULT NULL,
  `permissions` varchar(255) DEFAULT NULL,
  `type` varchar(255) DEFAULT NULL,
  `dealer_id` int(11) DEFAULT NULL,
  `first_name` varchar(255) DEFAULT NULL,
  `last_name` varchar(255) DEFAULT NULL,
  `landing_page` varchar(255) DEFAULT NULL,
  `colour` varchar(50) DEFAULT NULL,
  `border` varchar(50) DEFAULT NULL,
  `pin` varchar(255) DEFAULT NULL,
  `display_order` int(11) DEFAULT NULL,
  `favourite_1_name` varchar(255) DEFAULT NULL,
  `favourite_1_url` varchar(500) DEFAULT NULL,
  `favourite_2_name` varchar(255) DEFAULT NULL,
  `favourite_2_url` varchar(500) DEFAULT NULL,
  `favourite_3_name` varchar(255) DEFAULT NULL,
  `favourite_3_url` varchar(500) DEFAULT NULL,
  `favourite_4_name` varchar(255) DEFAULT NULL,
  `favourite_4_url` varchar(500) DEFAULT NULL,
  `favourite_5_name` varchar(255) DEFAULT NULL,
  `favourite_5_url` varchar(500) DEFAULT NULL,
  `legacy_details` text DEFAULT NULL,
  `can_access_admin` tinyint(1) NOT NULL DEFAULT 0,
  `admin_permissions` varchar(1000) NOT NULL DEFAULT '[]',
  `admin_login_hash` varchar(255) DEFAULT NULL,
  `date` datetime DEFAULT NULL,
  `admin_date` datetime DEFAULT NULL,
  `ip_address` varchar(40) DEFAULT NULL,
  `admin_ip_address` varchar(40) DEFAULT NULL,
  `holidays` varchar(100) DEFAULT NULL,
  `absences` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_email_unique` (`email`),
  UNIQUE KEY `users_legacy_user_id_unique` (`legacy_user_id`),
  UNIQUE KEY `users_legacy_admin_id_unique` (`legacy_admin_id`),
  KEY `users_dealer_id_index` (`dealer_id`),
  KEY `users_can_access_admin_index` (`can_access_admin`),
  KEY `users_password_reset_required_index` (`password_reset_required`)
) ENGINE=InnoDB DEFAULT CHARSET=latin1 COLLATE=latin1_swedish_ci;
SQL);

        Schema::enableForeignKeyConstraints();
    }

    public function down(): void
    {
        Schema::disableForeignKeyConstraints();

        Schema::dropIfExists('users');
        Schema::dropIfExists('site_aliases');
        Schema::dropIfExists('sites');
        Schema::dropIfExists('redirects');
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('pages');
        Schema::dropIfExists('options');
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('new_dealer_requests');
        Schema::dropIfExists('meta_data');
        Schema::dropIfExists('menus');
        Schema::dropIfExists('layouts');
        Schema::dropIfExists('error_logs');
        Schema::dropIfExists('system_email_templates');
        Schema::dropIfExists('views');
        Schema::dropIfExists('vehicle_type_logs');
        Schema::dropIfExists('vehicle_types');
        Schema::dropIfExists('vehicle_logs');
        Schema::dropIfExists('vehicle_extras');
        Schema::dropIfExists('vehicle_documents');
        Schema::dropIfExists('vehicles');
        Schema::dropIfExists('vat_types');
        Schema::dropIfExists('target_hours');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('schedule_time_logs');
        Schema::dropIfExists('schedules');
        Schema::dropIfExists('sales_extras');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('reminder_user');
        Schema::dropIfExists('reminders');
        Schema::dropIfExists('quotes_lines');
        Schema::dropIfExists('quotes');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('job_card_work_categories');
        Schema::dropIfExists('parts_sales_lines');
        Schema::dropIfExists('parts_sales');
        Schema::dropIfExists('parts_purchases_lines');
        Schema::dropIfExists('parts_purchases');
        Schema::dropIfExists('parts_extras');
        Schema::dropIfExists('parts');
        Schema::dropIfExists('page_checks');
        Schema::dropIfExists('overheads_transactions_lines');
        Schema::dropIfExists('overheads_transactions_documents');
        Schema::dropIfExists('overheads_transactions');
        Schema::dropIfExists('opening_times');
        Schema::dropIfExists('notes');
        Schema::dropIfExists('models');
        Schema::dropIfExists('links');
        Schema::dropIfExists('lead_vehicles');
        Schema::dropIfExists('leads');
        Schema::dropIfExists('keyboards');
        Schema::dropIfExists('job_cards_vehicle_details');
        Schema::dropIfExists('job_cards_templates');
        Schema::dropIfExists('job_card_pipelines');
        Schema::dropIfExists('job_cards_notifications');
        Schema::dropIfExists('job_cards_notes_outstanding');
        Schema::dropIfExists('job_cards_notes_carried_out');
        Schema::dropIfExists('job_cards_logs');
        Schema::dropIfExists('job_cards_lines');
        Schema::dropIfExists('job_cards_faults');
        Schema::dropIfExists('job_cards_extras');
        Schema::dropIfExists('job_cards_documents');
        Schema::dropIfExists('job_cards');
        Schema::dropIfExists('integrations');
        Schema::dropIfExists('finance_companies');
        Schema::dropIfExists('email_templates');
        Schema::dropIfExists('custom_fields');
        Schema::dropIfExists('custom_categories');
        Schema::dropIfExists('costs');
        Schema::dropIfExists('conversation_user');
        Schema::dropIfExists('conversation_messages');
        Schema::dropIfExists('conversations');
        Schema::dropIfExists('contact_deposits');
        Schema::dropIfExists('contacts');
        Schema::dropIfExists('categories');
        Schema::dropIfExists('breaks');
        Schema::dropIfExists('automations');
        Schema::dropIfExists('aprs');
        Schema::dropIfExists('applied_costs');
        Schema::dropIfExists('api_logs');
        Schema::dropIfExists('absences');
        Schema::dropIfExists('dealers');
        Schema::dropIfExists('dashboards');
        Schema::dropIfExists('contents');

        Schema::enableForeignKeyConstraints();
    }
};
