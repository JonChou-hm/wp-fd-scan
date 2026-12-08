<?php
/**
 * The single description of the database this plugin expects.
 *
 * WHY THIS FILE EXISTS
 * --------------------
 * Until 4.7.1 the same column was described in up to four places: the
 * CREATE TABLE inside YATOON_Activator::install_schema(), a repair map a few
 * hundred lines below it, another repair map in yatoon_run_migrations(), and
 * the required-column list the completion check compared against. Nothing kept
 * those four copies in step, and each individual repair step also stored a
 * one-shot "already done" marker in wp_options. The moment a release added a
 * column to a table whose repair step had already finished, the step refused to
 * run and the completion check refused to pass -- a state no site could get out
 * of, which surfaced to the owner as "database updates could not be completed"
 * and (wrongly) blamed database privileges.
 *
 * So: one manifest, used for both halves of the job.
 *
 *   reconcile() adds whatever is missing.
 *   audit()     reports whatever is still missing, from the same data.
 *
 * Neither half has a marker, a version gate or an early return, so a column
 * that goes missing for any reason -- a restore from an older dump, a staging
 * clone, a release that shipped an incomplete migration -- is repaired on the
 * next run instead of becoming permanent.
 *
 * WHAT THIS FILE DOES NOT DO
 * --------------------------
 * It never drops or narrows anything. It creates no tables either: table
 * creation stays with install_schema() and the create_* steps, which are
 * already idempotent. Data migrations (moving values between columns, back
 * filling, de-duplicating) stay in their own steps, because their success or
 * failure says nothing about whether the schema is correct.
 *
 * @since 4.7.1
 */
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class YATOON_Schema_Manifest {

    /**
     * Bump when this manifest changes. Deliberately independent of the plugin
     * version so an unreleased build can correct the schema without forcing a
     * public version number.
     */
    const REVISION = '27'; // 4.14.2: feature tables joined the manifest.

    /** Tables that must exist. Suffixes, without the WordPress prefix. */
    public static function tables() {
        return array(
            'yatoon_services',
            'yatoon_service_options',
            'yatoon_staff',
            'yatoon_staff_services',
            'yatoon_staff_time_off_requests',
            'yatoon_bookings',
            'yatoon_booking_options',
            'yatoon_locations',
            'yatoon_clients',
            'yatoon_contact_messages',
            'yatoon_waitlist',
            'yatoon_customer_favorites',
            'yatoon_reviews',
            'yatoon_recurring',
            'yatoon_service_images',
            'yatoon_form_fields',
            'yatoon_packages',
            'yatoon_package_redemptions',
            'yatoon_gift_cards',
            'yatoon_gift_card_transactions',
            'yatoon_change_requests',
            'yatoon_calendar_event_map',
            'yatoon_schedules',
            'yatoon_staff_sessions',
        );
    }

    /**
     * Columns every install must have, beyond the original base tables.
     *
     * The value is the tail of an ADD COLUMN statement. An `AFTER x` clause is
     * a preference, not a requirement: add_column() retries without it when the
     * anchor column does not exist, because column order never affects
     * behaviour and a failed ALTER used to leave the site permanently broken.
     *
     * The bookings entries come from yatoon_booking_required_column_definitions()
     * so that manifest stays the one place those 26 columns are described.
     *
     * @return array<string,array<string,string>> table suffix => column => definition
     */

    /**
     * Columns of the per-feature tables.
     *
     * 4.14.2: the manifest described the 8 core tables, while the other ~50
     * feature tables each repaired themselves (or did not). A column missing
     * from one of those is exactly the failure that is hardest to see: wpdb
     * insert() simply returns false and the feature silently does nothing.
     *
     * These tables are deliberately NOT listed in tables(): a site that has
     * never used a feature should not be told its database is incomplete.
     * reconcile() and audit() both skip a table that does not exist, so a
     * feature table is repaired only once it is actually there.
     *
     * Generated from the CREATE TABLE statements that ship in this build.
     * AUTO_INCREMENT and key definitions are excluded on purpose.
     *
     * @since 4.14.2
     * @return array<string,array<string,string>>
     */
    public static function feature_columns() {
        return array(
            'yatoon_audit_log' => array(
                'actor_id'    => 'bigint(20) DEFAULT NULL',
                'context'     => 'longtext DEFAULT NULL',
                'created_at'  => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'event'       => 'varchar(80) NOT NULL',
                'message'     => 'text NOT NULL',
                'object_id'   => 'bigint(20) DEFAULT NULL',
                'object_type' => "varchar(40) DEFAULT ''",
            ),
            'yatoon_booking_stages' => array(
                'booking_id' => 'bigint unsigned NOT NULL',
                'stages'     => 'longtext NOT NULL',
            ),
            'yatoon_checkouts' => array(
                'alerted_at'           => 'datetime NULL',
                'amount_minor'         => 'bigint NOT NULL DEFAULT 0',
                'check_attempts'       => 'int unsigned NOT NULL DEFAULT 0',
                'created_at'           => 'datetime NOT NULL',
                'currency'             => "varchar(3) NOT NULL DEFAULT ''",
                'email_hash'           => 'varchar(64) NOT NULL',
                'expires_at'           => 'datetime NOT NULL',
                'holds'                => 'longtext NOT NULL',
                'ip_hash'              => "varchar(64) NOT NULL DEFAULT ''",
                'last_check_code'      => "varchar(64) NOT NULL DEFAULT ''",
                'next_check_at'        => 'datetime NULL',
                'payload'              => 'longtext NOT NULL',
                'payload_hash'         => 'varchar(64) NOT NULL',
                'payment_id'           => "varchar(128) NOT NULL DEFAULT ''",
                'provider'             => "varchar(12) NOT NULL DEFAULT ''",
                'provider_payload'     => 'longtext NULL',
                'reference'            => 'varchar(64) NOT NULL',
                'refund_id'            => "varchar(255) NOT NULL DEFAULT ''",
                'refund_next_check_at' => 'datetime NULL',
                'refund_notify'        => 'tinyint unsigned NOT NULL DEFAULT 0',
                'refund_status'        => "varchar(16) NOT NULL DEFAULT ''",
                'state'                => "varchar(24) NOT NULL DEFAULT 'draft'",
                'token_hash'           => 'varchar(64) NOT NULL',
                'updated_at'           => 'datetime NOT NULL',
            ),
            'yatoon_client_looks' => array(
                'booking_id'          => 'bigint(20) DEFAULT NULL',
                'client_id'           => 'bigint(20) NOT NULL',
                'created_at'          => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'created_by'          => 'bigint(20) DEFAULT NULL',
                'notes'               => 'text',
                'reference_image_url' => 'varchar(500) DEFAULT NULL',
                'result_image_url'    => 'varchar(500) DEFAULT NULL',
                'service_id'          => 'bigint(20) DEFAULT NULL',
                'staff_id'            => 'bigint(20) DEFAULT NULL',
                'updated_at'          => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'visit_date'          => 'datetime DEFAULT NULL',
            ),
            'yatoon_client_merges' => array(
                'actor'          => 'varchar(40) NOT NULL',
                'created_at'     => 'datetime NOT NULL',
                'customer_email' => "varchar(255) NOT NULL DEFAULT ''",
                'customer_phone' => "varchar(50) NOT NULL DEFAULT ''",
                'operation_id'   => 'varchar(36) NOT NULL',
                'request_hash'   => 'varchar(64) NOT NULL',
                'snapshot'       => 'longtext NOT NULL',
                'source_id'      => 'bigint(20) NOT NULL',
                'target_id'      => 'bigint(20) NOT NULL',
            ),
            'yatoon_contact_messages' => array(
                'created_at' => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'ip_address' => 'varchar(45)',
                'message'    => 'text NOT NULL',
                'name'       => 'varchar(255) NOT NULL',
                'phone'      => 'varchar(50) NOT NULL',
                'status'     => "varchar(20) DEFAULT 'new'",
            ),
            'yatoon_day_closes' => array(
                'close_date'    => 'date NOT NULL',
                'closed_at'     => 'datetime NOT NULL',
                'closed_by'     => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'counted_cash'  => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'difference'    => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'expected_cash' => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'location_id'   => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'net_collected' => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'note'          => 'text NULL',
                'opening_float' => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'paid_out'      => 'decimal(12,2) NOT NULL DEFAULT 0.00',
                'snapshot'      => 'longtext NULL',
            ),
            'yatoon_finance_ledger' => array(
                'amount'     => 'decimal(10,2) NOT NULL DEFAULT 0',
                'booking_id' => 'bigint(20) DEFAULT NULL',
                'created_at' => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'created_by' => 'bigint(20) DEFAULT NULL',
                'entry_type' => 'varchar(30) NOT NULL',
                'method'     => "varchar(40) DEFAULT ''",
                'note'       => 'text DEFAULT NULL',
                'reference'  => "varchar(255) DEFAULT ''",
            ),
            'yatoon_funnel_events' => array(
                'client_timezone' => "varchar(100) DEFAULT ''",
                'created_at'      => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'error_code'      => "varchar(100) DEFAULT ''",
                'event'           => 'varchar(50) NOT NULL',
                'location_id'     => 'bigint(20) DEFAULT NULL',
                'service_id'      => 'bigint(20) DEFAULT NULL',
                'session_hash'    => 'varchar(64) NOT NULL',
                'staff_id'        => 'bigint(20) DEFAULT NULL',
            ),
            'yatoon_gift_cards' => array(
                'amount'          => 'decimal(10,2) NOT NULL DEFAULT 0.00',
                'balance'         => 'decimal(10,2) NOT NULL DEFAULT 0.00',
                'balance_after'   => 'decimal(10,2) NOT NULL DEFAULT 0.00',
                'booking_id'      => 'bigint(20) unsigned DEFAULT NULL',
                'code'            => "varchar(32) NOT NULL DEFAULT ''",
                'created_at'      => 'datetime NOT NULL DEFAULT CURRENT_TIMESTAMP',
                'expires_at'      => 'date DEFAULT NULL',
                'gift_card_id'    => 'bigint(20) unsigned NOT NULL',
                'initial_amount'  => 'decimal(10,2) NOT NULL DEFAULT 0.00',
                'message'         => 'text DEFAULT NULL',
                'note'            => "varchar(255) NOT NULL DEFAULT ''",
                'purchased_by'    => "varchar(255) NOT NULL DEFAULT ''",
                'purchased_email' => "varchar(255) NOT NULL DEFAULT ''",
                'recipient_email' => "varchar(255) NOT NULL DEFAULT ''",
                'recipient_name'  => "varchar(255) NOT NULL DEFAULT ''",
                'status'          => "varchar(20) NOT NULL DEFAULT 'active'",
                'type'            => "varchar(20) NOT NULL DEFAULT 'redeem'",
            ),
            'yatoon_group_attendees' => array(
                'amount_due'     => 'decimal(10,2) NOT NULL DEFAULT 0',
                'created_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'customer_email' => 'varchar(255) NOT NULL',
                'customer_name'  => 'varchar(255) NOT NULL',
                'customer_phone' => "varchar(60) DEFAULT ''",
                'manage_token'   => 'varchar(64) NOT NULL',
                'notes'          => 'text DEFAULT NULL',
                'payment_status' => "varchar(30) NOT NULL DEFAULT 'unpaid'",
                'seats'          => 'int(11) NOT NULL DEFAULT 1',
                'session_id'     => 'bigint(20) NOT NULL',
                'status'         => "varchar(20) NOT NULL DEFAULT 'confirmed'",
                'updated_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_group_sessions' => array(
                'booking_timezone' => "varchar(100) DEFAULT ''",
                'capacity'         => 'int(11) NOT NULL DEFAULT 1',
                'created_at'       => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'end_time'         => 'datetime NOT NULL',
                'location_id'      => 'bigint(20) NOT NULL DEFAULT 0',
                'notes'            => 'text DEFAULT NULL',
                'price'            => 'decimal(10,2) NOT NULL DEFAULT 0',
                'service_id'       => 'bigint(20) NOT NULL',
                'staff_id'         => 'bigint(20) NOT NULL',
                'start_time'       => 'datetime NOT NULL',
                'status'           => "varchar(20) NOT NULL DEFAULT 'active'",
                'title'            => 'varchar(255) NOT NULL',
                'updated_at'       => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_identity_links' => array(
                'account_id'          => 'bigint(20) NOT NULL DEFAULT 0',
                'account_type'        => 'varchar(20) NOT NULL',
                'created_at'          => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'external_account_id' => "varchar(255) DEFAULT ''",
                'last_login_at'       => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'provider'            => 'varchar(20) NOT NULL',
                'provider_subject'    => 'varchar(255) NOT NULL',
                'verified_email'      => "varchar(255) DEFAULT ''",
            ),
            'yatoon_import_batch_rows' => array(
                'action'       => "varchar(12) NOT NULL DEFAULT 'created'",
                'batch_id'     => 'bigint(20) NOT NULL',
                'previous'     => 'longtext DEFAULT NULL',
                'target_id'    => 'bigint(20) NOT NULL DEFAULT 0',
                'target_table' => "varchar(64) NOT NULL DEFAULT ''",
            ),
            'yatoon_import_batches' => array(
                'created_at'   => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'created_by'   => 'bigint(20) NOT NULL DEFAULT 0',
                'entity'       => "varchar(32) NOT NULL DEFAULT ''",
                'file_name'    => "varchar(255) NOT NULL DEFAULT ''",
                'rows_created' => 'int(11) NOT NULL DEFAULT 0',
                'rows_skipped' => 'int(11) NOT NULL DEFAULT 0',
                'rows_updated' => 'int(11) NOT NULL DEFAULT 0',
                'source'       => "varchar(32) NOT NULL DEFAULT ''",
                'status'       => "varchar(20) NOT NULL DEFAULT 'imported'",
            ),
            'yatoon_invoices' => array(
                'due_at'         => 'datetime DEFAULT NULL',
                'invoice_number' => 'varchar(40) NOT NULL',
                'issued_at'      => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'order_id'       => 'bigint(20) NOT NULL',
                'paid_at'        => 'datetime DEFAULT NULL',
                'public_token'   => 'varchar(64) NOT NULL',
                'status'         => "varchar(30) DEFAULT 'open'",
            ),
            'yatoon_jobs' => array(
                'attempts'     => 'int(11) DEFAULT 0',
                'available_at' => 'datetime NOT NULL',
                'completed_at' => 'datetime DEFAULT NULL',
                'created_at'   => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'job_type'     => 'varchar(60) NOT NULL',
                'last_error'   => 'text DEFAULT NULL',
                'locked_at'    => 'datetime DEFAULT NULL',
                'payload'      => 'longtext NOT NULL',
                'status'       => "varchar(20) DEFAULT 'pending'",
                'updated_at'   => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_notification_log' => array(
                'channel'        => "varchar(20) NOT NULL DEFAULT 'email'",
                'created_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'error_message'  => 'text DEFAULT NULL',
                'recipient_hash' => "varchar(64) DEFAULT ''",
                'status'         => "varchar(30) NOT NULL DEFAULT 'attempted'",
                'subject'        => "varchar(255) DEFAULT ''",
            ),
            'yatoon_order_items' => array(
                'booking_id' => 'bigint(20) DEFAULT NULL',
                'item_type'  => "varchar(30) DEFAULT 'service'",
                'line_total' => 'decimal(12,2) DEFAULT 0',
                'metadata'   => 'longtext DEFAULT NULL',
                'name'       => 'varchar(255) NOT NULL',
                'order_id'   => 'bigint(20) NOT NULL',
                'quantity'   => 'decimal(10,2) DEFAULT 1',
                'unit_price' => 'decimal(12,2) DEFAULT 0',
            ),
            'yatoon_orders' => array(
                'balance_due'        => 'decimal(12,2) DEFAULT 0',
                'created_at'         => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'currency'           => "varchar(10) DEFAULT 'USD'",
                'customer_email'     => "varchar(255) DEFAULT ''",
                'customer_name'      => "varchar(255) DEFAULT ''",
                'customer_phone'     => "varchar(60) DEFAULT ''",
                'discount_total'     => 'decimal(12,2) DEFAULT 0',
                'order_number'       => 'varchar(40) NOT NULL',
                'paid_total'         => 'decimal(12,2) DEFAULT 0',
                'primary_booking_id' => 'bigint(20) NOT NULL',
                'refunded_total'     => 'decimal(12,2) DEFAULT 0',
                'source_key'         => 'varchar(100) NOT NULL',
                'status'             => "varchar(30) DEFAULT 'open'",
                'subtotal'           => 'decimal(12,2) DEFAULT 0',
                'tax_total'          => 'decimal(12,2) DEFAULT 0',
                'tip_total'          => 'decimal(12,2) DEFAULT 0',
                'total'              => 'decimal(12,2) DEFAULT 0',
                'updated_at'         => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_payments' => array(
                'amount'               => 'decimal(12,2) NOT NULL DEFAULT 0',
                'booking_id'           => 'bigint(20) DEFAULT NULL',
                'created_at'           => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'created_by'           => 'bigint(20) DEFAULT NULL',
                'idempotency_key'      => 'varchar(100) DEFAULT NULL',
                'method'               => "varchar(40) DEFAULT ''",
                'note'                 => 'text DEFAULT NULL',
                'order_id'             => 'bigint(20) NOT NULL',
                'parent_payment_id'    => 'bigint(20) DEFAULT NULL',
                'payment_type'         => "varchar(30) DEFAULT 'payment'",
                'provider'             => "varchar(40) DEFAULT ''",
                'provider_reference'   => "varchar(255) DEFAULT ''",
                'provider_status'      => "varchar(40) DEFAULT ''",
                'refund_next_check_at' => 'datetime NULL',
            ),
            'yatoon_performance' => array(
                'action_name'        => 'varchar(80) NOT NULL',
                'bottleneck'         => "varchar(32) DEFAULT 'application'",
                'created_at'         => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'diagnostic_version' => 'tinyint(3) DEFAULT 0',
                'duration_ms'        => 'int(11) NOT NULL',
                'memory_mb'          => 'decimal(8,2) DEFAULT 0',
                'payload_kb'         => 'decimal(10,2) DEFAULT 0',
                'query_count'        => 'int(11) DEFAULT 0',
                'remote_ms'          => 'int(11) DEFAULT 0',
                'remote_provider'    => "varchar(32) DEFAULT 'none'",
                'response_code'      => 'int(11) DEFAULT 200',
            ),
            'yatoon_resource_services' => array(
                'quantity_required' => 'int(11) NOT NULL DEFAULT 1',
                'resource_id'       => 'bigint(20) NOT NULL',
                'service_id'        => 'bigint(20) NOT NULL',
            ),
            'yatoon_resources' => array(
                'capacity'    => 'int(11) NOT NULL DEFAULT 1',
                'created_at'  => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'is_active'   => 'tinyint(1) NOT NULL DEFAULT 1',
                'location_id' => 'bigint(20) NOT NULL DEFAULT 0',
                'name'        => 'varchar(255) NOT NULL',
                'updated_at'  => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_staff_location_rules' => array(
                'created_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP',
                'hours_json'     => 'longtext DEFAULT NULL',
                'is_active'      => 'tinyint(1) NOT NULL DEFAULT 1',
                'location_id'    => 'bigint(20) NOT NULL',
                'price_override' => 'decimal(10,2) DEFAULT NULL',
                'service_id'     => 'bigint(20) NOT NULL DEFAULT 0',
                'staff_id'       => 'bigint(20) NOT NULL',
                'updated_at'     => 'datetime DEFAULT CURRENT_TIMESTAMP',
            ),
            'yatoon_staff_shifts' => array(
                'break_until'  => 'datetime NULL DEFAULT NULL',
                'clock_in_at'  => 'datetime NULL DEFAULT NULL',
                'clock_out_at' => 'datetime NULL DEFAULT NULL',
                'location_id'  => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'position'     => 'int(11) NOT NULL DEFAULT 0',
                'staff_id'     => 'bigint(20) unsigned NOT NULL',
                'turn_adjust'  => 'decimal(6,2) NOT NULL DEFAULT 0.00',
                'work_date'    => 'date NOT NULL',
            ),
            'yatoon_time_punches' => array(
                'clock_in'      => 'datetime NOT NULL',
                'clock_in_utc'  => 'datetime NULL DEFAULT NULL',
                'clock_out'     => 'datetime NULL DEFAULT NULL',
                'clock_out_utc' => 'datetime NULL DEFAULT NULL',
                'created_at'    => 'datetime NOT NULL',
                'created_by'    => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'edited_at'     => 'datetime NULL DEFAULT NULL',
                'edited_by'     => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'in_source'     => "varchar(20) NOT NULL DEFAULT 'desk'",
                'location_id'   => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'note'          => "varchar(255) NOT NULL DEFAULT ''",
                'original_in'   => 'datetime NULL DEFAULT NULL',
                'original_out'  => 'datetime NULL DEFAULT NULL',
                'out_source'    => "varchar(20) NOT NULL DEFAULT ''",
                'staff_id'      => 'bigint(20) unsigned NOT NULL',
                'time_zone'     => "varchar(64) NOT NULL DEFAULT ''",
                'work_date'     => 'date NOT NULL',
            ),
            'yatoon_walkins' => array(
                'checked_in_at'      => 'datetime NOT NULL',
                'client_id'          => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'counts_turn'        => 'tinyint(1) NOT NULL DEFAULT 1',
                'created_by'         => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'customer_email'     => "varchar(100) NOT NULL DEFAULT ''",
                'customer_name'      => "varchar(120) NOT NULL DEFAULT ''",
                'customer_phone'     => "varchar(50) NOT NULL DEFAULT ''",
                'duration_minutes'   => 'int(11) NOT NULL DEFAULT 30',
                'expected_end_at'    => 'datetime NULL DEFAULT NULL',
                'finished_at'        => 'datetime NULL DEFAULT NULL',
                'hold_staff_id'      => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'location_id'        => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'note'               => "varchar(255) NOT NULL DEFAULT ''",
                'notified_next_at'   => 'datetime NULL DEFAULT NULL',
                'notified_ready_at'  => 'datetime NULL DEFAULT NULL',
                'public_token'       => "varchar(40) NOT NULL DEFAULT ''",
                'requested_staff_id' => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'service_ids'        => "varchar(255) NOT NULL DEFAULT ''",
                'service_label'      => "varchar(255) NOT NULL DEFAULT ''",
                'sms_ok'             => 'tinyint(1) NOT NULL DEFAULT 0',
                'source'             => "varchar(12) NOT NULL DEFAULT 'desk'",
                'staff_id'           => 'bigint(20) unsigned NOT NULL DEFAULT 0',
                'started_at'         => 'datetime NULL DEFAULT NULL',
                'status'             => "varchar(20) NOT NULL DEFAULT 'waiting'",
                'turn_value'         => 'decimal(4,2) NOT NULL DEFAULT 1.00',
                'work_date'          => 'date NOT NULL',
            ),
        );
    }

    public static function columns() {
        $bookings = array();
        if ( function_exists( 'yatoon_booking_required_column_definitions' ) ) {
            $bookings = yatoon_booking_required_column_definitions();
        }

        $bookings = array_merge(
            $bookings,
            array(
                // Square / Google linkage and multi-service grouping.
                'google_event_id'       => 'varchar(255) DEFAULT NULL',
                'group_booking_id'      => 'varchar(36) DEFAULT NULL',
                'square_price_pending'  => 'tinyint(1) DEFAULT NULL',
                'varies_deposit'        => 'decimal(10,2) DEFAULT NULL',
                'service_order'         => 'tinyint(3) DEFAULT 0',
                'is_any_staff'          => 'tinyint(1) DEFAULT 0',
                'gender_preference'     => "varchar(12) NOT NULL DEFAULT 'any'",
                // Tax and invoicing (4.4.3). Nullable so historic rows keep
                // whatever they were actually charged.
                'tax_rate'              => 'decimal(6,3) DEFAULT NULL',
                'tax_amount'            => 'decimal(12,2) DEFAULT NULL',
                'net_amount'            => 'decimal(12,2) DEFAULT NULL',
                'tax_inclusive'         => 'tinyint(1) DEFAULT 0',
                'invoice_number'        => 'varchar(40) DEFAULT NULL',
                'invoice_issued_at'     => 'datetime DEFAULT NULL',
                // Tips, custom fields, package redemption.
                'tip_amount'            => "decimal(10,2) NOT NULL DEFAULT 0.00 AFTER total_price",
                'custom_field_values'   => 'longtext DEFAULT NULL AFTER notes',
                'package_redemption_id' => 'bigint(20) unsigned DEFAULT NULL AFTER custom_field_values',
                // 4.9.0: when the customer completed the pre-visit form.
                'intake_completed_at'   => 'datetime DEFAULT NULL',
                // 4.9.0: where an online booking came from (Instagram, Google...).
                'booking_source'        => "varchar(40) NOT NULL DEFAULT ''",
            )
        );

        return array_replace_recursive( self::feature_columns(), array(
            'yatoon_bookings' => $bookings,
            'yatoon_services' => array(
                'is_addon_only'       => 'tinyint(1) NOT NULL DEFAULT 0 AFTER is_active',
                'require_policy'      => 'tinyint(1) DEFAULT 0 AFTER is_active',
                'require_consent'     => 'tinyint(1) DEFAULT 0 AFTER require_policy',
                'allow_staff_select'  => 'tinyint(1) DEFAULT 1 AFTER require_consent',
                'allow_design_upload' => 'tinyint(1) DEFAULT 0 AFTER allow_staff_select',
                'buffer_before_min'   => 'int(11) DEFAULT 0 AFTER allow_design_upload',
                'buffer_after_min'    => 'int(11) DEFAULT 0 AFTER buffer_before_min',
                'processing_time_min' => 'int(11) DEFAULT 0 AFTER buffer_after_min',
                'cleanup_time_min'    => 'int(11) DEFAULT 0 AFTER processing_time_min',
                'min_lead_time_min'   => 'int(11) DEFAULT 0 AFTER cleanup_time_min',
                'image_url'           => "varchar(500) DEFAULT '' AFTER min_lead_time_min",
                'estimated_cost'      => 'decimal(10,2) NOT NULL DEFAULT 0 AFTER price',
                'is_featured'         => 'tinyint(1) NOT NULL DEFAULT 0',
                // 4.9.0: optional colour for calendar cards ('' = none).
                'calendar_color'      => "varchar(7) DEFAULT ''",
                // NULL means "use the shop default rate". A stored 0 means the
                // service is deliberately zero-rated.
                'tax_rate'            => 'decimal(6,3) DEFAULT NULL',
            ),
            'yatoon_service_options' => array(
                'group_name'  => 'varchar(100) DEFAULT NULL AFTER is_required',
                'badge_label' => "varchar(50) DEFAULT '' AFTER group_name",
            ),
            'yatoon_staff' => array(
                'gender'             => "varchar(12) NOT NULL DEFAULT 'unspecified'",
                'calendar_color'     => "varchar(20) DEFAULT '' AFTER image_url",
                'portal_pin'         => "varchar(255) DEFAULT '' AFTER sort_order",
                'portal_pin_lookup'  => "varchar(64) DEFAULT '' AFTER portal_pin",
                'portal_role'        => "varchar(20) DEFAULT 'staff' AFTER sort_order",
                'portal_permissions' => "varchar(255) DEFAULT 'view_schedule,update_status,view_clients,send_messages,request_time_off' AFTER sort_order",
            ),
            'yatoon_staff_services' => array(
                'duration_minutes'          => 'int(11) DEFAULT NULL AFTER service_id',
                'option_duration_overrides' => 'longtext DEFAULT NULL AFTER duration_minutes',
                'price_override'            => 'decimal(10,2) DEFAULT NULL AFTER duration_minutes',
            ),
            'yatoon_clients' => array(
                'preferences'    => 'text DEFAULT NULL AFTER allergies',
                'loyalty_points' => 'int(11) NOT NULL DEFAULT 0',
                'vip_override'   => "varchar(12) NOT NULL DEFAULT 'auto' AFTER tags",
                'gender_preference' => "varchar(10) NOT NULL DEFAULT 'any' AFTER preferences", // 22: saved technician gender preference (4.11.0)
            ),
            'yatoon_waitlist' => array(
                'location_id'      => 'bigint(20) NOT NULL DEFAULT 0 AFTER staff_id',
                'notified_at'      => 'datetime DEFAULT NULL AFTER notified',
                'matched_date'     => 'date DEFAULT NULL AFTER notified_at',
                'matched_time'     => 'varchar(50) DEFAULT NULL AFTER matched_date',
                'matched_start_at' => 'varchar(100) DEFAULT NULL AFTER matched_time',
                'claim_token'      => 'varchar(64) DEFAULT NULL AFTER matched_start_at',
                'claim_expires_at' => 'datetime DEFAULT NULL AFTER claim_token',
                'claim_status'     => 'varchar(20) DEFAULT NULL AFTER claim_expires_at',
            ),
            'yatoon_locations' => array(
                'slug'         => "varchar(255) NOT NULL DEFAULT ''",
                'email'        => "varchar(255) NOT NULL DEFAULT ''",
                'description'  => 'text',
                'color_accent' => "varchar(20) NOT NULL DEFAULT ''",
                'is_default'   => 'tinyint(1) NOT NULL DEFAULT 0',
            ),
        ) );
    }

    /**
     * Indexes the runtime depends on for correctness or for not table-scanning.
     *
     * `unique` is honoured only when the index does not already exist; an index
     * is never rebuilt, because a UNIQUE index cannot be added to a table that
     * already contains duplicates and silently dropping customer rows to make a
     * schema change fit is never acceptable. The duplicate-resolution work
     * stays in yatoon_payment_reference_unique_migration() and
     * yatoon_booking_slot_guard_migration(), which check first and report.
     *
     * @return array<string,array<string,array{columns:string,unique:bool}>>
     */
    public static function indexes() {
        return array(
            'yatoon_bookings' => array(
                'staff_schedule'    => array( 'columns' => '(staff_id, start_time, status)', 'unique' => false ),
                'location_schedule' => array( 'columns' => '(location_id, start_time, status)', 'unique' => false ),
                'status_start'      => array( 'columns' => '(status, start_time)', 'unique' => false ),
                'reminder_due'      => array( 'columns' => '(reminder_sent, start_time, status)', 'unique' => false ),
                'customer_email'    => array( 'columns' => '(customer_email)', 'unique' => false ),
                'customer_phone'    => array( 'columns' => '(customer_phone)', 'unique' => false ),
                'client_reference'  => array( 'columns' => '(client_reference)', 'unique' => false ),
                'review_requested'  => array( 'columns' => '(review_requested)', 'unique' => false ),
                'group_booking_id'  => array( 'columns' => '(group_booking_id)', 'unique' => false ),
                'wc_hold_due'       => array( 'columns' => '(payment_status, status, created_at_gmt)', 'unique' => false ),
            ),
            'yatoon_staff' => array(
                'portal_pin_lookup' => array( 'columns' => '(portal_pin_lookup)', 'unique' => false ),
            ),
            'yatoon_clients' => array(
                'customer_phone' => array( 'columns' => '(customer_phone)', 'unique' => false ),
            ),
            'yatoon_waitlist' => array(
                'claim_expiry'    => array( 'columns' => '(claim_status, claim_expires_at)', 'unique' => false ),
                'location_request'=> array( 'columns' => '(location_id, service_id, preferred_date, status)', 'unique' => false ),
            ),
        );
    }

    // -- reconcile ----------------------------------------------------------

    /**
     * Bring the database up to the manifest. Never drops anything.
     *
     * @since 4.7.1
     * @return array{added:string[],failed:string[]}
     */
    public static function reconcile() {
        $added  = array();
        $failed = array();

        foreach ( self::columns() as $table => $columns ) {
            $full = self::full( $table );
            if ( ! self::table_exists( $full ) ) {
                continue; // creating tables is install_schema()'s job.
            }
            foreach ( $columns as $column => $definition ) {
                if ( self::column_exists( $full, $column ) ) {
                    continue;
                }
                if ( self::add_column( $full, $column, $definition ) ) {
                    $added[] = 'column: ' . $full . '.' . $column;
                } else {
                    $failed[] = 'column: ' . $full . '.' . $column;
                }
            }
        }

        foreach ( self::indexes() as $table => $indexes ) {
            $full = self::full( $table );
            if ( ! self::table_exists( $full ) ) {
                continue;
            }
            foreach ( $indexes as $name => $spec ) {
                if ( self::index_exists( $full, $name ) ) {
                    continue;
                }
                if ( ! self::index_columns_exist( $full, $spec['columns'] ) ) {
                    $failed[] = 'index: ' . $full . '.' . $name;
                    continue;
                }
                if ( self::add_index( $full, $name, $spec ) ) {
                    $added[] = 'index: ' . $full . '.' . $name;
                } else {
                    $failed[] = 'index: ' . $full . '.' . $name;
                }
            }
        }

        if ( $added && function_exists( 'yatoon_safe_log' ) ) {
            yatoon_safe_log( 'Yatoon schema reconcile added: ' . implode( ', ', $added ) );
        }

        return array( 'added' => $added, 'failed' => $failed );
    }

    /**
     * Read-only check. Same data as reconcile(), so the two can never disagree.
     *
     * @since 4.7.1
     * @return array{tables:string[],columns:string[],indexes:string[]}
     */
    public static function audit() {
        $missing = array( 'tables' => array(), 'columns' => array(), 'indexes' => array() );

        foreach ( self::tables() as $table ) {
            $full = self::full( $table );
            if ( ! self::table_exists( $full ) ) {
                $missing['tables'][] = $full;
            }
        }

        foreach ( self::columns() as $table => $columns ) {
            $full = self::full( $table );
            if ( ! self::table_exists( $full ) ) {
                continue; // already reported as a missing table.
            }
            foreach ( array_keys( $columns ) as $column ) {
                if ( ! self::column_exists( $full, $column ) ) {
                    $missing['columns'][] = $full . '.' . $column;
                }
            }
        }

        foreach ( self::indexes() as $table => $indexes ) {
            $full = self::full( $table );
            if ( ! self::table_exists( $full ) ) {
                continue;
            }
            foreach ( array_keys( $indexes ) as $name ) {
                if ( ! self::index_exists( $full, $name ) ) {
                    $missing['indexes'][] = $full . '.' . $name;
                }
            }
        }

        global $wpdb;
        foreach ( array( 'slot_guard', 'deposit_intent_id' ) as $name ) {
            $table = self::full( 'yatoon_bookings' );
            if ( ! $wpdb->get_var( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name=%s AND Non_unique=0", $name ) ) ) {
                $missing['indexes'][] = $table . '.' . $name;
            }
        }
        return $missing;
    }

    /**
     * Flatten audit() into the labelled list the notice and the diagnostics
     * screen both print.
     *
     * @since 4.7.1
     * @param array|null $audit
     * @return string[]
     */
    public static function flatten( $audit = null ) {
        $audit = is_array( $audit ) ? $audit : self::audit();
        $out   = array();
        foreach ( (array) $audit['tables'] as $item ) {
            $out[] = 'table: ' . $item;
        }
        foreach ( (array) $audit['columns'] as $item ) {
            $out[] = 'column: ' . $item;
        }
        foreach ( (array) $audit['indexes'] as $item ) {
            $out[] = 'index: ' . $item;
        }
        return $out;
    }

    // -- primitives ---------------------------------------------------------

    /** @return string */
    public static function full( $suffix ) {
        global $wpdb;
        return $wpdb->prefix . preg_replace( '/[^a-z0-9_]/i', '', (string) $suffix );
    }

    /** @return bool */
    public static function table_exists( $full ) {
        global $wpdb;
        return $full === yatoon_db_get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $full ) );
    }

    /** @return bool */
    public static function column_exists( $full, $column ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier is built from the fixed manifest above.
        return (bool) yatoon_db_get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$full}` LIKE %s", $column ) );
    }

    /** @return bool */
    public static function index_exists( $full, $key_name ) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- identifier is built from the fixed manifest above.
        return (bool) yatoon_db_get_var( $wpdb->prepare( "SHOW INDEX FROM `{$full}` WHERE Key_name = %s", $key_name ) );
    }

    /**
     * An index over a column that does not exist yet cannot be created; say so
     * instead of issuing an ALTER that is guaranteed to fail.
     *
     * @return bool
     */
    private static function index_columns_exist( $full, $columns ) {
        foreach ( explode( ',', trim( (string) $columns, "() \t" ) ) as $column ) {
            $column = trim( $column );
            if ( '' !== $column && ! self::column_exists( $full, $column ) ) {
                return false;
            }
        }
        return true;
    }

    /**
     * Add one column, falling back to "at the end of the table" when the
     * requested anchor is missing.
     *
     * Column order is cosmetic; a site that lost the anchor column used to get
     * a failed ALTER and a permanent error notice out of it.
     *
     * @return bool
     */
    public static function add_column( $full, $column, $definition ) {
        global $wpdb;
        $definition = trim( (string) $definition );

        $anchor = '';
        if ( preg_match( '/\s+AFTER\s+`?([A-Za-z0-9_]+)`?\s*$/i', $definition, $match ) ) {
            $anchor = $match[1];
        }
        if ( $anchor && ! self::column_exists( $full, $anchor ) ) {
            $definition = preg_replace( '/\s+AFTER\s+`?[A-Za-z0-9_]+`?\s*$/i', '', $definition );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- identifiers and definitions come from the fixed manifest above.
        if ( false !== yatoon_db_query( "ALTER TABLE `{$full}` ADD COLUMN `{$column}` {$definition}" ) ) {
            return true;
        }

        // Some hosts reject the anchor for reasons of their own (a column that
        // exists but is hidden behind a view, a generated column). Retry plain.
        if ( $anchor ) {
            $plain = preg_replace( '/\s+AFTER\s+`?[A-Za-z0-9_]+`?\s*$/i', '', $definition );
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- see above.
            if ( false !== yatoon_db_query( "ALTER TABLE `{$full}` ADD COLUMN `{$column}` {$plain}" ) ) {
                return true;
            }
        }

        if ( function_exists( 'yatoon_safe_log' ) ) {
            yatoon_safe_log( 'Yatoon schema: could not add ' . $full . '.' . $column . ': ' . $wpdb->last_error );
        }
        return self::column_exists( $full, $column );
    }

    /** @return bool */
    private static function add_index( $full, $name, $spec ) {
        global $wpdb;
        $unique = ! empty( $spec['unique'] ) ? 'UNIQUE ' : '';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- identifiers come from the fixed manifest above.
        if ( false !== yatoon_db_query( "ALTER TABLE `{$full}` ADD {$unique}INDEX `{$name}` {$spec['columns']}" ) ) {
            return true;
        }
        if ( function_exists( 'yatoon_safe_log' ) ) {
            yatoon_safe_log( 'Yatoon schema: could not add index ' . $full . '.' . $name . ': ' . $wpdb->last_error );
        }
        return self::index_exists( $full, $name );
    }
}
