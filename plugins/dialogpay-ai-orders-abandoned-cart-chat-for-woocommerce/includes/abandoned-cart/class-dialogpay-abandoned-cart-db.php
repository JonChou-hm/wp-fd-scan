<?php
if (!defined('ABSPATH')) {
    exit;
}

class Dialogpay_Abandoned_Cart_DB
{
    private static $table_name = 'dialogpay_abandoned_carts';

    /**
     * Get the full table name with the WordPress prefix.
     */
    public static function get_table_name()
    {
        global $wpdb;
        return $wpdb->prefix . self::$table_name;
    }

    /**
     * Create the custom table for abandoned carts.
     */
    public static function create_table()
    {
        global $wpdb;
        $table_name = self::get_table_name();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            customer_id bigint(20) DEFAULT 0 NOT NULL,
            customer_email varchar(100) DEFAULT '' NOT NULL,
            customer_phone varchar(50) DEFAULT '' NOT NULL,
            customer_details longtext NOT NULL,
            cart_details longtext NOT NULL,
            status varchar(50) DEFAULT 'abandoned' NOT NULL,
            created_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at datetime DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY session_id (session_id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        update_option('dialogpay_abandoned_cart_db_version', '1.0');
    }

    /**
     * Check if table needs to be created or updated.
     */
    public static function maybe_create_table()
    {
        if (get_option('dialogpay_abandoned_cart_db_version') !== '1.0') {
            self::create_table();
        }
    }

    /**
     * Insert or update an abandoned cart record.
     */
    public static function save_cart($session_id, $customer_id, $customer_email, $customer_phone, $customer_details, $cart_details, $status = 'abandoned')
    {
        global $wpdb;
        $table_name = self::get_table_name();

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table_name WHERE session_id = %s", $session_id));

        // If we already have email/phone in DB, and the incoming one is empty, keep the existing one
        if ($existing) {
            if (empty($customer_email) && !empty($existing->customer_email)) {
                $customer_email = $existing->customer_email;
            }
            if (empty($customer_phone) && !empty($existing->customer_phone)) {
                $customer_phone = $existing->customer_phone;
            }

            // For customer details, merge them if possible
            $existing_details = json_decode($existing->customer_details, true);
            if (is_array($existing_details) && is_array($customer_details)) {
                $customer_details = array_filter(array_merge($existing_details, array_filter($customer_details)));
            } elseif (empty($customer_details) && !empty($existing->customer_details)) {
                $customer_details = $existing->customer_details;
            }
        }

        $data = [
            'session_id' => $session_id,
            'customer_id' => $customer_id,
            'customer_email' => $customer_email,
            'customer_phone' => $customer_phone,
            'customer_details' => is_string($customer_details) ? $customer_details : wp_json_encode($customer_details),
            'cart_details' => is_string($cart_details) ? $cart_details : wp_json_encode($cart_details),
            'status' => $status,
            'updated_at' => current_time('mysql')
        ];

        $format = ['%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s'];

        if ($existing) {
            $wpdb->update($table_name, $data, ['id' => $existing->id], $format, ['%d']);
            return $existing->id;
        } else {
            $data['created_at'] = current_time('mysql');
            $format[] = '%s';
            $wpdb->insert($table_name, $data, $format);
            return $wpdb->insert_id;
        }
    }

    /**
     * Mark a cart as recovered.
     */
    public static function recover_cart($session_id)
    {
        global $wpdb;
        $table_name = self::get_table_name();
        $wpdb->update(
            $table_name,
            ['status' => 'recovered', 'updated_at' => current_time('mysql')],
            ['session_id' => $session_id],
            ['%s', '%s'],
            ['%s']
        );
    }

    /**
     * Get all abandoned carts.
     */
    public static function get_all($limit = 50, $offset = 0, $search = '', $status = '')
    {
        global $wpdb;
        $table_name = self::get_table_name();
        
        $where = "WHERE 1=1";
        $params = [];
        
        if (!empty($status)) {
            $where .= " AND status = %s";
            $params[] = $status;
        }
        
        if (!empty($search)) {
            $where .= " AND (customer_email LIKE %s OR customer_phone LIKE %s OR customer_details LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $params[] = $limit;
        $params[] = $offset;
        
        $sql = "SELECT * FROM $table_name $where ORDER BY updated_at DESC LIMIT %d OFFSET %d";
        
        return $wpdb->get_results($wpdb->prepare($sql, $params));
    }
    
    /**
     * Get the total count of abandoned carts.
     */
    public static function get_total_count($search = '', $status = '')
    {
        global $wpdb;
        $table_name = self::get_table_name();
        
        $where = "WHERE 1=1";
        $params = [];
        
        if (!empty($status)) {
            $where .= " AND status = %s";
            $params[] = $status;
        }
        
        if (!empty($search)) {
            $where .= " AND (customer_email LIKE %s OR customer_phone LIKE %s OR customer_details LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $sql = "SELECT COUNT(id) FROM $table_name $where";
        
        if (!empty($params)) {
            return (int) $wpdb->get_var($wpdb->prepare($sql, $params));
        } else {
            return (int) $wpdb->get_var($sql);
        }
    }
}
