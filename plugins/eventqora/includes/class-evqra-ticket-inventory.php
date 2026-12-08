<?php
/**
 * Transaction-safe ticket inventory backed by a dedicated table.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Ticket_Inventory {
    public static function table() { global $wpdb; return $wpdb->prefix . 'evqra_ticket_inventory'; }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table_sql} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id bigint(20) unsigned NOT NULL,
            ticket_key varchar(191) NOT NULL,
            ticket_name varchar(191) NOT NULL,
            category_name varchar(191) NOT NULL DEFAULT '',
            capacity bigint(20) unsigned NOT NULL DEFAULT 0,
            available bigint(20) unsigned NOT NULL DEFAULT 0,
            reserved bigint(20) unsigned NOT NULL DEFAULT 0,
            sold bigint(20) unsigned NOT NULL DEFAULT 0,
            min_qty bigint(20) unsigned NOT NULL DEFAULT 1,
            max_qty bigint(20) unsigned NOT NULL DEFAULT 10,
            price decimal(18,4) NOT NULL DEFAULT 0,
            currency varchar(3) NOT NULL DEFAULT 'USD',
            sales_start datetime NULL,
            sales_end datetime NULL,
            visibility varchar(30) NOT NULL DEFAULT 'always_visible',
            status varchar(20) NOT NULL DEFAULT 'active',
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY event_ticket (event_id, ticket_key),
            KEY event_id (event_id),
            KEY availability (event_id, available),
            KEY status (event_id, status)
        ) {$charset};";
        dbDelta($sql);
    }

    public static function sync_event($event_id, $tickets) {
        global $wpdb;
        $table = self::table();
        
        if (!is_array($tickets)) return;
        $active_keys = [];
        foreach ($tickets as $cat_index => $category) {
            $category_name = sanitize_text_field($category['category_name'] ?? '');
            foreach (($category['types'] ?? []) as $type_index => $type) {
                $name = sanitize_text_field($type['name'] ?? '');
                if ($name === '') continue;
                $key = sanitize_key($type['key'] ?? ('ticket-' . $cat_index . '-' . $type_index . '-' . substr(md5($name), 0, 8)));
                $active_keys[] = $key;
                $existing = self::find_by_key($event_id, $key, true);
                $sold = $existing ? (int) $existing->sold : 0;
                $reserved = $existing ? (int) $existing->reserved : 0;
                $requested_capacity = max(0, (int) ($type['qty'] ?? 0));
                $capacity = max($requested_capacity, $sold + $reserved);
                $available = max(0, $capacity - $sold - $reserved);
                $min_qty = max(1, (int) ($type['min_qty'] ?? 1));
                $default_max = $requested_capacity > 0 ? max(10, $requested_capacity) : 10;
                $max_qty = max($min_qty, (int) ($type['max_qty'] ?? $default_max));
                if ($max_qty > $capacity && $capacity > 0) $max_qty = max($min_qty, $capacity);
                $visibility = sanitize_key($type['visibility'] ?? 'always_visible');
                if (!in_array($visibility, ['always_visible','logged_in_users','guests_only','admin_only','sales_open_only','before_event_start','after_event_end'], true)) $visibility = 'always_visible';

                $data = [
                    'event_id' => $event_id, 'ticket_key' => $key, 'ticket_name' => $name,
                    'category_name' => $category_name, 'capacity' => $capacity, 'available' => $available,
                    'reserved' => $reserved, 'sold' => $sold, 'min_qty' => $min_qty, 'max_qty' => $max_qty,
                    'price' => max(0, (float) ($type['price'] ?? 0)),
                    'currency' => strtoupper(sanitize_text_field(get_option('evqra_currency', 'USD'))),
                    'sales_start' => self::normalize_datetime($type['start'] ?? ''),
                    'sales_end' => self::normalize_datetime($type['end'] ?? ''),
                    'visibility' => $visibility, 'status' => 'active',
                    'updated_at' => current_time('mysql', true),
                ];
                $formats = ['%d','%s','%s','%s','%d','%d','%d','%d','%d','%d','%f','%s','%s','%s','%s','%s','%s'];

                if ($existing) {
                    $wpdb->update($table, $data, ['id' => (int) $existing->id], $formats, ['%d']);
                } else {
                    $wpdb->insert($table, $data, $formats);
                }
            }
        }
        if ($active_keys) {
            $active_keys_csv = implode(',', $active_keys);
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status='inactive', updated_at=%s WHERE event_id=%d AND status='active' AND FIND_IN_SET(ticket_key, %s) = 0",
                $table,
                current_time('mysql', true),
                (int) $event_id,
                $active_keys_csv
            ));
        } else {
            $wpdb->query($wpdb->prepare(
                "UPDATE %i SET status='inactive', updated_at=%s WHERE event_id=%d",
                $table,
                current_time('mysql', true),
                (int) $event_id
            ));
        }
    }

    private static function normalize_datetime($value) {
        if (!$value) return null;
        $value = str_replace('T', ' ', sanitize_text_field($value));
        return preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/', $value) ? $value . (strlen($value) === 16 ? ':00' : '') : null;
    }

    public static function find_by_id($inventory_id, $include_inactive = false) {
        global $wpdb;
        $table = self::table();
        $inventory_id = absint($inventory_id);
        if ($include_inactive) {
            return $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM %i WHERE id=%d LIMIT 1',
                $table,
                $inventory_id
            ));
        }
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE id=%d AND status=%s LIMIT 1',
            $table,
            $inventory_id,
            'active'
        ));
    }

    public static function find_by_key($event_id, $ticket_key, $include_inactive = false) {
        global $wpdb; $table = self::table();
        $event_id = absint($event_id);
        $ticket_key = sanitize_key($ticket_key);
        if ($include_inactive) {
            return $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM %i WHERE event_id=%d AND ticket_key=%s LIMIT 1',
                $table,
                $event_id,
                $ticket_key
            ));
        }
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE event_id=%d AND ticket_key=%s AND status=%s LIMIT 1',
            $table,
            $event_id,
            $ticket_key,
            'active'
        ));
    }

    public static function find($event_id, $ticket_name, $include_inactive = false) {
        global $wpdb; $table = self::table();
        $event_id = absint($event_id);
        $ticket_name = sanitize_text_field($ticket_name);
        if ($include_inactive) {
            return $wpdb->get_row($wpdb->prepare(
                'SELECT * FROM %i WHERE event_id=%d AND ticket_name=%s LIMIT 1',
                $table,
                $event_id,
                $ticket_name
            ));
        }
        return $wpdb->get_row($wpdb->prepare(
            'SELECT * FROM %i WHERE event_id=%d AND ticket_name=%s AND status=%s LIMIT 1',
            $table,
            $event_id,
            $ticket_name,
            'active'
        ));
    }

    public static function all_for_event($event_id, $include_inactive = false) {
        global $wpdb; $table = self::table();
        $event_id = absint($event_id);
        if ($include_inactive) {
            return $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM %i WHERE event_id=%d ORDER BY category_name ASC, id ASC',
                $table,
                $event_id
            ));
        }
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM %i WHERE event_id=%d AND status=%s ORDER BY category_name ASC, id ASC',
            $table,
            $event_id,
            'active'
        ));
    }

    public static function reserve($id, $quantity) {
        global $wpdb; $table = self::table();
        $quantity = max(1, (int) $quantity);
        $wpdb->query('START TRANSACTION');
        try {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status='active' FOR UPDATE", $table, $id));
            if (!$row || (int)$row->available < $quantity) { $wpdb->query('ROLLBACK'); return false; }
            $updated = $wpdb->query($wpdb->prepare("UPDATE %i SET available=available-%d, reserved=reserved+%d, updated_at=%s WHERE id=%d AND status='active' AND available >= %d", $table, $quantity, $quantity, current_time('mysql', true), $id, $quantity));
            if (!$updated) { $wpdb->query('ROLLBACK'); return false; }
            $wpdb->query('COMMIT'); return true;
        } catch (Throwable $e) { $wpdb->query('ROLLBACK'); return false; }
    }

    public static function confirm($id, $quantity) {
        global $wpdb; $table = self::table();
        $quantity = max(1, (int) $quantity);
        return (bool) $wpdb->query($wpdb->prepare("UPDATE %i SET reserved=GREATEST(reserved-%d,0), sold=sold+%d, updated_at=%s WHERE id=%d AND reserved >= %d", $table, $quantity, $quantity, current_time('mysql', true), $id, $quantity));
    }

    public static function release($id, $quantity) {
        global $wpdb; $table = self::table();
        $quantity = max(1, (int) $quantity);
        return (bool) $wpdb->query($wpdb->prepare("UPDATE %i SET reserved=GREATEST(reserved-%d,0), available=available+%d, updated_at=%s WHERE id=%d AND reserved >= %d", $table, $quantity, $quantity, current_time('mysql', true), $id, $quantity));
    }

    /**
     * Restore sold inventory after a confirmed booking is cancelled.
     * The operation is idempotent at the SQL boundary by requiring sufficient sold quantity.
     */
    public static function cancel_sale($id, $quantity) {
        global $wpdb;
        $table = self::table();
        
        $quantity = max(1, (int) $quantity);
        $wpdb->query('START TRANSACTION');
        try {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND status IN ('active','inactive') FOR UPDATE", $table, $id));
            if (!$row || (int) $row->sold < $quantity) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET sold=sold-%d, available=available+%d, updated_at=%s WHERE id=%d AND sold >= %d",
                $table,
                $quantity,
                $quantity,
                current_time('mysql', true),
                $id,
                $quantity
            ));
            if (!$updated) {
                $wpdb->query('ROLLBACK');
                return false;
            }
            $wpdb->query('COMMIT');
            return true;
        } catch (Throwable $e) {
            $wpdb->query('ROLLBACK');
            return false;
        }
    }
}
