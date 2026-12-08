<?php
/**
 * Occurrence-scoped ticket inventory.
 *
 * Core owns the inventory primitive; Pro decides when/how occurrences are
 * generated. Each occurrence gets an independent stock ledger so recurring
 * events cannot consume inventory from another occurrence.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Occurrence_Inventory {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_occurrence_inventory';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE {$table_sql} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            event_id bigint(20) unsigned NOT NULL,
            occurrence_id bigint(20) unsigned NOT NULL,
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
            currency varchar(8) NOT NULL DEFAULT 'USD',
            sales_start datetime NULL,
            sales_end datetime NULL,
            visibility varchar(30) NOT NULL DEFAULT 'always_visible',
            status varchar(20) NOT NULL DEFAULT 'active',
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY occurrence_ticket (occurrence_id, ticket_key),
            KEY event_occurrence (event_id, occurrence_id),
            KEY availability (occurrence_id, available),
            KEY status (occurrence_id, status)
        ) {$charset};";
        dbDelta($sql);
        return true;
    }

    public static function find($occurrence_id, $ticket_key = '', $ticket_name = '', $include_inactive = false) {
        global $wpdb;
        $occurrence_id = absint($occurrence_id);
        if ($ticket_key !== '') {
            $ticket_key = sanitize_key($ticket_key);
            if ($include_inactive) {
                return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND ticket_key=%s LIMIT 1',self::table(),$occurrence_id,$ticket_key));
            }
            return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND ticket_key=%s AND status=%s LIMIT 1',self::table(),$occurrence_id,$ticket_key,'active'));
        }
        if ($ticket_name !== '') {
            $ticket_name = sanitize_text_field($ticket_name);
            if ($include_inactive) {
                return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND ticket_name=%s LIMIT 1',self::table(),$occurrence_id,$ticket_name));
            }
            return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND ticket_name=%s AND status=%s LIMIT 1',self::table(),$occurrence_id,$ticket_name,'active'));
        }
        if ($include_inactive) {
            return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d LIMIT 1',self::table(),$occurrence_id));
        }
        return $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND status=%s LIMIT 1',self::table(),$occurrence_id,'active'));
    }

    public static function all_for_occurrence($occurrence_id, $include_inactive = false) {
        global $wpdb;
        $occurrence_id = absint($occurrence_id);
        if ($include_inactive) {
            return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d ORDER BY category_name ASC, id ASC',self::table(),$occurrence_id));
        }
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE occurrence_id=%d AND status=%s ORDER BY category_name ASC, id ASC',self::table(),$occurrence_id,'active'));
    }

    /**
     * Materialize occurrence stock from the event-level ticket definitions.
     * Existing sold/reserved quantities are preserved when an occurrence is
     * edited or its inherited capacity is recalculated.
     */
    public static function ensure($event_id, $occurrence_id, $override_capacity = null) {
        $event_id = absint($event_id);
        $occurrence_id = absint($occurrence_id);
        if (!$event_id || !$occurrence_id) return false;

        $source = EVQRA_Ticket_Inventory::all_for_event($event_id, true);
        if (!$source) {
            $raw = get_post_meta($event_id, '_evqra_ticket_data', true);
            $tickets = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($tickets)) {
                EVQRA_Ticket_Inventory::sync_event($event_id, $tickets);
                $source = EVQRA_Ticket_Inventory::all_for_event($event_id, true);
            }
        }
        if (!$source) return false;

        global $wpdb;
        $table = self::table();
        $now = current_time('mysql', true);
        $active_keys = [];

        foreach ($source as $ticket) {
            if ($ticket->status !== 'active') continue;
            $key = sanitize_key($ticket->ticket_key);
            if ($key === '') continue;
            $active_keys[] = $key;
            $existing = self::find($occurrence_id, $key, '', true);

            $sold = $existing ? (int)$existing->sold : 0;
            $reserved = $existing ? (int)$existing->reserved : 0;
            $base_capacity = max(0, (int)$ticket->capacity);
            // Occurrence capacity is an aggregate event constraint. Ticket rows
            // keep their own capacity here; aggregate enforcement belongs to the
            // reservation transaction so mixed-ticket checkout remains atomic.
            $capacity = max($sold + $reserved, $base_capacity);

            $data = [
                'event_id'=>$event_id,
                'occurrence_id'=>$occurrence_id,
                'ticket_key'=>$key,
                'ticket_name'=>sanitize_text_field($ticket->ticket_name),
                'category_name'=>sanitize_text_field($ticket->category_name),
                'capacity'=>$capacity,
                'available'=>max(0, $capacity - $sold - $reserved),
                'reserved'=>$reserved,
                'sold'=>$sold,
                'min_qty'=>max(1,(int)$ticket->min_qty),
                'max_qty'=>max(1,(int)$ticket->max_qty),
                'price'=>max(0,(float)$ticket->price),
                'currency'=>strtoupper(sanitize_text_field($ticket->currency)),
                'sales_start'=>$ticket->sales_start ?: null,
                'sales_end'=>$ticket->sales_end ?: null,
                'visibility'=>sanitize_key($ticket->visibility),
                'status'=>'active',
                'updated_at'=>$now,
            ];

            if ($existing) {

                $wpdb->update($table, $data, ['id'=>(int)$existing->id]);
            } else {
                $data['created_at'] = $now;

                $wpdb->insert($table, $data, [
                    '%d','%d','%s','%s','%s','%d','%d','%d','%d','%d','%d',
                    '%f','%s','%s','%s','%s','%s','%s','%s'
                ]);
            }
        }

        if ($active_keys) {
            $active_ticket_keys = implode(',', array_map('sanitize_key', $active_keys));
            $wpdb->query($wpdb->prepare(
                'UPDATE %i SET status=\'inactive\', updated_at=%s WHERE occurrence_id=%d AND status=\'active\' AND FIND_IN_SET(ticket_key,%s)=0',
                $table,
                $now,
                $occurrence_id,
                $active_ticket_keys
            ));
        }

        return self::all_for_occurrence($occurrence_id, false);
    }

    public static function reserve($id, $quantity) {
        global $wpdb;
        $quantity = max(1, absint($quantity));
        $table = self::table();

        $wpdb->query('START TRANSACTION');
        try {

            $row = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM %i WHERE id=%d AND status='active' FOR UPDATE",
                $table,
                absint($id)
            ));
            if (!$row || (int)$row->available < $quantity) {

                $wpdb->query('ROLLBACK');
                return false;
            }

            $updated = $wpdb->query($wpdb->prepare(
                "UPDATE %i SET available=available-%d, reserved=reserved+%d, updated_at=%s WHERE id=%d AND status='active' AND available >= %d",
                $table,
                $quantity,
                $quantity,
                current_time('mysql', true),
                absint($id),
                $quantity
            ));
            if ($updated !== 1) {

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

    public static function confirm($id, $quantity) {
        global $wpdb;
        $quantity = max(1, absint($quantity));


        return (bool)$wpdb->query($wpdb->prepare(

            "UPDATE %i SET reserved=reserved-%d, sold=sold+%d, updated_at=%s WHERE id=%d AND reserved >= %d",
            self::table(), $quantity, $quantity, current_time('mysql', true), absint($id), $quantity
        ));
    }

    public static function release($id, $quantity) {
        global $wpdb;
        $quantity = max(1, absint($quantity));


        return (bool)$wpdb->query($wpdb->prepare(

            "UPDATE %i SET reserved=reserved-%d, available=available+%d, updated_at=%s WHERE id=%d AND reserved >= %d",
            self::table(), $quantity, $quantity, current_time('mysql', true), absint($id), $quantity
        ));
    }

    public static function cancel_sale($id, $quantity) {
        global $wpdb;
        $quantity = max(1, absint($quantity));


        return (bool)$wpdb->query($wpdb->prepare(

            "UPDATE %i SET sold=sold-%d, available=available+%d, updated_at=%s WHERE id=%d AND sold >= %d",
            self::table(), $quantity, $quantity, current_time('mysql', true), absint($id), $quantity
        ));
    }
}