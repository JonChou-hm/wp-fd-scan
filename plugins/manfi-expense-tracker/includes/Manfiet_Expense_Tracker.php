<?php
if (!defined('ABSPATH')) {
    exit;
}

class Manfiet_Expense_Tracker {
    public function __construct() {
        self::maybe_install();
        new Manfiet_Expense_API();
        new Manfiet_Expense_Admin_Menu();
    }

    public static function maybe_install() {
        if (get_option('manfiet_db_version') !== MANFIET_EXPENSE_TRACKER_VERSION) {
            self::install();
            update_option('manfiet_db_version', MANFIET_EXPENSE_TRACKER_VERSION);
        }
    }

    // Create Custom Tables on Activation & Updates
    public static function install() {
        global $wpdb;
        $table_expenses = $wpdb->prefix . 'manfiet_expenses';
        $table_categories = $wpdb->prefix . 'manfiet_expense_categories';
        $table_tags = $wpdb->prefix . 'manfiet_expense_tags';
        $table_income = $wpdb->prefix . 'manfiet_income';
        $table_income_categories = $wpdb->prefix . 'manfiet_income_categories';
        $table_income_tags = $wpdb->prefix . 'manfiet_income_tags';
        $charset_collate = $wpdb->get_charset_collate();
    
        // Expense Table
        $sql1 = "CREATE TABLE $table_expenses (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            category varchar(100) NOT NULL,
            amount decimal(10,2) NOT NULL,
            date date NOT NULL,
            tags longtext,
            recurring_interval varchar(20) DEFAULT NULL,
            remark text,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY date (date)
        ) $charset_collate;";
    
        // Categories Table
        $sql2 = "CREATE TABLE $table_categories (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            category_name varchar(100) NOT NULL,
            parent_id int(11) NOT NULL DEFAULT 0,
            description text,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY parent_id (parent_id)
        ) $charset_collate;";

        // Expense Tags Table
        $sql3 = "CREATE TABLE $table_tags (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            tag_name varchar(100) NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id)
        ) $charset_collate;";

        // Income Table
        $sql4 = "CREATE TABLE $table_income (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            source_type varchar(30) NOT NULL DEFAULT 'manual',
            source_ref_id int(11) DEFAULT NULL,
            source_item_id varchar(50) DEFAULT NULL,
            category_id int(11) NOT NULL DEFAULT 0,
            category varchar(100) NOT NULL,
            amount decimal(10,2) NOT NULL,
            date date NOT NULL,
            tags longtext,
            remark text,
            recurring_interval varchar(20) DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY date (date),
            KEY source_type (source_type),
            KEY source_ref_id (source_ref_id),
            KEY source_item_id (source_item_id)
        ) $charset_collate;";

        // Income Categories Table
        $sql5 = "CREATE TABLE $table_income_categories (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            category_name varchar(100) NOT NULL,
            parent_id int(11) NOT NULL DEFAULT 0,
            description text,
            account_code varchar(20) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id),
            KEY parent_id (parent_id)
        ) $charset_collate;";

        // Income Tags Table
        $sql6 = "CREATE TABLE $table_income_tags (
            id int(11) NOT NULL AUTO_INCREMENT,
            user_id int(11) NOT NULL,
            tag_name varchar(100) NOT NULL,
            PRIMARY KEY  (id),
            KEY user_id (user_id)
        ) $charset_collate;";
    
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta([$sql1, $sql2, $sql3, $sql4, $sql5, $sql6]);
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Install-time schema checks/updates operate on plugin-owned tables derived from trusted $wpdb prefix.

        $source_item_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_income} LIKE %s", 'source_item_id'));
        if (!$source_item_exists) {
            $wpdb->query("ALTER TABLE {$table_income} ADD COLUMN source_item_id VARCHAR(50) NULL AFTER source_ref_id");
            $wpdb->query("ALTER TABLE {$table_income} ADD KEY source_item_id (source_item_id)");
        }

        $tags_column_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_expenses} LIKE %s", 'tags'));
        if (!$tags_column_exists) {
            $wpdb->query("ALTER TABLE {$table_expenses} ADD COLUMN tags LONGTEXT NULL");
        }

        $remark_column_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_expenses} LIKE %s", 'remark'));
        if (!$remark_column_exists) {
            $wpdb->query("ALTER TABLE {$table_expenses} ADD COLUMN remark TEXT NULL");
        }

        $parent_column_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_categories} LIKE %s", 'parent_id'));
        if (!$parent_column_exists) {
            $wpdb->query("ALTER TABLE {$table_categories} ADD COLUMN parent_id INT NOT NULL DEFAULT 0");
        }

        $description_column_exists = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table_categories} LIKE %s", 'description'));
        if (!$description_column_exists) {
            $wpdb->query("ALTER TABLE {$table_categories} ADD COLUMN description TEXT NULL");
        }

        $parent_index_exists = $wpdb->get_var($wpdb->prepare("SHOW INDEX FROM {$table_categories} WHERE Key_name = %s", 'parent_id'));
        if (!$parent_index_exists) {
            $wpdb->query("ALTER TABLE {$table_categories} ADD KEY parent_id (parent_id)");
        }

        // Seed default Income Categories if table is empty
        $income_cat_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_income_categories}");
        if ($income_cat_count === 0) {
            $default_income_cats = [
                ['Service Revenue', '4100', 'Service charges and project revenue'],
                ['Product Sales', '4200', 'Direct product and physical goods sales'],
                ['Invoice Payments', '4300', 'Client payments received against invoices'],
                ['Consulting', '4400', 'Consultancy and advisory fees'],
                ['Other Revenue', '4000', 'General or miscellaneous business income'],
            ];
            $seed_user_id = get_current_user_id() ?: 1;
            foreach ($default_income_cats as $cat) {
                $wpdb->insert(
                    $table_income_categories,
                    [
                        'user_id' => $seed_user_id,
                        'category_name' => $cat[0],
                        'account_code' => $cat[1],
                        'description' => $cat[2],
                        'parent_id' => 0,
                    ],
                    ['%d', '%s', '%s', '%s', '%d']
                );
            }
        }

        // Seed default Income Tags if table is empty
        $income_tag_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table_income_tags}");
        if ($income_tag_count === 0) {
            $default_income_tags = [
                'Invoice Payment',
                'Client Retainer',
                'Direct Sale',
                'Bank Transfer',
                'bKash',
                'Cash',
                'Recurring',
            ];
            $seed_user_id = get_current_user_id() ?: 1;
            foreach ($default_income_tags as $tag_name) {
                $wpdb->insert(
                    $table_income_tags,
                    [
                        'user_id' => $seed_user_id,
                        'tag_name' => $tag_name,
                    ],
                    ['%d', '%s']
                );
            }
        }
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, PluginCheck.Security.DirectDB.UnescapedDBParameter
    
        if (!wp_next_scheduled('manfiet_process_recurring_expenses')) {
            wp_schedule_event(time(), 'daily', 'manfiet_process_recurring_expenses');
        }
    
        if (!wp_next_scheduled('manfiet_check_budget_alert')) {
            wp_schedule_event(time(), 'weekly', 'manfiet_check_budget_alert');
        }
    }
 
}
