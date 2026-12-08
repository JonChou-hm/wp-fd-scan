<?php
if (!defined('ABSPATH')) { exit; }

/**
 * Booking line items. One booking can contain multiple ticket types.
 */
final class EVQRA_Booking_Item_Manager {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_booking_items';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table_sql} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            event_id bigint(20) unsigned NOT NULL,
            inventory_id bigint(20) unsigned NOT NULL,
            ticket_key varchar(191) NOT NULL,
            ticket_name varchar(191) NOT NULL,
            unit_price decimal(18,4) NOT NULL DEFAULT 0,
            quantity bigint(20) unsigned NOT NULL DEFAULT 1,
            subtotal decimal(18,4) NOT NULL DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY booking_inventory (booking_id, inventory_id),
            KEY booking_id (booking_id),
            KEY event_id (event_id),
            KEY inventory_id (inventory_id),
            KEY ticket_key (event_id, ticket_key)
        ) {$charset};";
        dbDelta($sql);
        return self::verify_schema();
    }

    public static function verify_schema() {
        global $wpdb;
        $table = self::table();
        $table_sql = esc_sql($table);
        $exists = (int)$wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = %s',
            $table
        )) === 1;
        if (!$exists) return false;
        $columns = $wpdb->get_col($wpdb->prepare(
            'SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = %s',
            $table
        ));
        foreach (['id','booking_id','event_id','inventory_id','ticket_key','ticket_name','unit_price','quantity','subtotal','created_at','updated_at'] as $column) {
            if (!in_array($column, $columns, true)) return false;
        }
        return true;
    }

    public static function create($booking_id, $event_id, $inventory_id, $ticket_key, $ticket_name, $unit_price, $quantity) {
        global $wpdb;
        if (!self::verify_schema()) return false;
        $booking_id = absint($booking_id);
        $event_id = absint($event_id);
        $inventory_id = absint($inventory_id);
        $quantity = max(1, absint($quantity));
        $unit_price = round((float)$unit_price, 4);
        $subtotal = round($unit_price * $quantity, 4);
        if (!$booking_id || !$event_id || !$inventory_id) return false;
        $now = current_time('mysql', true);
        $ok = $wpdb->insert(self::table(), [
            'booking_id'=>$booking_id,
            'event_id'=>$event_id,
            'inventory_id'=>$inventory_id,
            'ticket_key'=>sanitize_key($ticket_key),
            'ticket_name'=>sanitize_text_field($ticket_name),
            'unit_price'=>$unit_price,
            'quantity'=>$quantity,
            'subtotal'=>$subtotal,
            'created_at'=>$now,
            'updated_at'=>$now,
        ], ['%d','%d','%d','%s','%s','%f','%d','%f','%s','%s']);
        return $ok ? (int)$wpdb->insert_id : false;
    }

    public static function get_by_booking($booking_id) {
        global $wpdb;
        if (!self::verify_schema()) return [];
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE booking_id = %d ORDER BY id ASC',
            self::table(),
            absint($booking_id)
        ));
    }

    public static function delete_by_booking($booking_id) {
        global $wpdb;
        if (!self::verify_schema()) return;
        $wpdb->delete(self::table(), ['booking_id'=>absint($booking_id)], ['%d']);
    }

    public static function total($booking_id) {
        global $wpdb;
        if (!self::verify_schema()) return 0.0;
        return (float)$wpdb->get_var($wpdb->prepare(
            'SELECT COALESCE(SUM(subtotal), 0) FROM %i WHERE booking_id = %d',
            self::table(),
            absint($booking_id)
        ));
    }
}

