<?php
/**
 * Reservation lifecycle for ticket inventory. Keeps temporary holds durable,
 * idempotent, and independent from the booking post itself.
 */
if (!defined('ABSPATH')) { exit; }

final class EVQRA_Ticket_Reservation {
    private const CACHE_GROUP = 'evqra_ticket_reservations';
    private const CACHE_TTL = 60;

    public const ACTIVE = 'active';
    public const CONFIRMED = 'confirmed';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'evqra_ticket_reservations';
    }

    public static function install() {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $table = self::table();
        $table_sql = esc_sql($table);
        $charset = $wpdb->get_charset_collate();
        $sql = "CREATE TABLE `{$table_sql}` (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            booking_id bigint(20) unsigned NOT NULL,
            inventory_id bigint(20) unsigned NOT NULL,
            inventory_scope varchar(20) NOT NULL DEFAULT 'event',
            quantity bigint(20) unsigned NOT NULL DEFAULT 1,
            status varchar(20) NOT NULL DEFAULT 'active',
            expires_at datetime NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY booking_inventory (booking_id, inventory_id, inventory_scope),
            KEY inventory_status (inventory_id, status),
            KEY expires_status (status, expires_at)
        ) {$charset};";
        dbDelta($sql);
    }

    public static function create($booking_id, $inventory_id, $quantity, $expires_at) {
        global $wpdb;
        $booking_id = absint($booking_id);
        $inventory_id = absint($inventory_id);
        $quantity = max(1, absint($quantity));
        if (!$booking_id || !$inventory_id) return false;
        $now = current_time('mysql', true);
        $scope = 'event';
        if (class_exists('EVQRA_Occurrence_Inventory') && $wpdb->get_var($wpdb->prepare('SELECT id FROM %i WHERE id=%d LIMIT 1',EVQRA_Occurrence_Inventory::table(),$inventory_id))) $scope='occurrence';
        $result = $wpdb->insert(self::table(), [
            'booking_id' => $booking_id,
            'inventory_id' => $inventory_id,
            'inventory_scope' => $scope,
            'quantity' => $quantity,
            'status' => self::ACTIVE,
            'expires_at' => $expires_at,
            'created_at' => $now,
            'updated_at' => $now,
        ], ['%d','%d','%s','%d','%s','%s','%s','%s']);
        if (!$result) return false;
        $reservation_id = (int) $wpdb->insert_id;
        self::clear_booking_cache($booking_id);
        return $reservation_id;
    }

    /**
     * Atomically reserve every line in a mixed-ticket booking.
     *
     * Inventory rows are locked in deterministic ID order. No partial hold can
     * survive a failure, and the reservation rows are created in the same DB
     * transaction as the inventory updates.
     */
    public static function reserve_all($booking_id, $lines, $expires_at) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id || !is_array($lines) || !$lines) return false;

        $normalized = [];
        foreach ($lines as $line) {
            $inventory_id = absint($line['inventory_id'] ?? 0);
            $quantity = absint($line['quantity'] ?? 0);
            $scope = sanitize_key($line['inventory_scope'] ?? 'event');
            if (!in_array($scope, ['event','occurrence'], true)) $scope='event';
            if (!$inventory_id || $quantity < 1) return false;
            $key = $scope . ':' . $inventory_id;
            if (!isset($normalized[$key])) $normalized[$key] = ['id'=>$inventory_id,'scope'=>$scope,'quantity'=>0];
            $normalized[$key]['quantity'] += $quantity;
        }
        if (!$normalized) return false;

        uksort($normalized, static function($a,$b){ return strnatcmp($a,$b); });
        $table = self::table();
        // Self-heal only when the reservation table is genuinely missing.
        // Running dbDelta() on every checkout can attempt redundant ALTER TABLE
        // operations against an already-correct unique index.
        $table_exists = $wpdb->get_var($wpdb->prepare(
            'SHOW TABLES LIKE %s',
            $wpdb->esc_like($table)
        ));
        if ($table_exists !== $table) {
            self::install();
        }
        $event_inventory_table = EVQRA_Ticket_Inventory::table();
        $event_inventory_table_sql = esc_sql($event_inventory_table);
        $occurrence_inventory_table = class_exists('EVQRA_Occurrence_Inventory') ? EVQRA_Occurrence_Inventory::table() : '';
        $occurrence_inventory_table_sql = esc_sql($occurrence_inventory_table);
        $now = current_time('mysql', true);


        $wpdb->query('START TRANSACTION');
        try {
            // Mixed-ticket checkout is governed by each ticket inventory row.
            // Do not apply the occurrence aggregate effective_capacity here:
            // ticket types have independent capacities, while the whole mixed
            // checkout remains atomic because every inventory row is locked and
            // all reservation rows are committed in one transaction.
            foreach ($normalized as $line) {
                $inventory_id = $line['id'];
                $scope = $line['scope'];
                $quantity = $line['quantity'];
                $inventory_table = ($scope === 'occurrence' && $occurrence_inventory_table) ? $occurrence_inventory_table : $event_inventory_table;

                $row = $wpdb->get_row($wpdb->prepare('SELECT id, available, status FROM %i WHERE id=%d FOR UPDATE', $inventory_table, $inventory_id));
                if (!$row || $row->status !== 'active' || (int) $row->available < $quantity) {

                    $wpdb->query('ROLLBACK');
                    return false;
                }


                $updated = $wpdb->query($wpdb->prepare(

                    "UPDATE %i
                     SET available=available-%d, reserved=reserved+%d, updated_at=%s
                     WHERE id=%d AND status='active' AND available >= %d",
                    $inventory_table, $quantity, $quantity, $now, $inventory_id, $quantity
                ));
                if ($updated !== 1) {

                    $wpdb->query('ROLLBACK');
                    return false;
                }


                $inserted = $wpdb->insert($table, [
                    'booking_id' => $booking_id,
                    'inventory_id' => $inventory_id,
                    'inventory_scope' => $scope,
                    'quantity' => $quantity,
                    'status' => self::ACTIVE,
                    'expires_at' => $expires_at,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], ['%d','%d','%s','%d','%s','%s','%s','%s']);
                if (!$inserted) {

                    $wpdb->query('ROLLBACK');
                    if (defined('WP_DEBUG') && WP_DEBUG && !empty($wpdb->last_error)) {
        EVQRA_Core::debug_log( 'EventQora reservation insert failed: ' . $wpdb->last_error);
                    }
                    return false;
                }
            }


            if ($wpdb->query('COMMIT') === false) {
                if (defined('WP_DEBUG') && WP_DEBUG && !empty($wpdb->last_error)) {
        EVQRA_Core::debug_log( 'EventQora reservation commit failed: ' . $wpdb->last_error);
                }
                return false;
            }
            update_post_meta($booking_id, '_evqra_reservation_expires_at', $expires_at);
            return true;
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');
            return false;
        }
    }

    public static function find_active_all($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id) return [];
        $cache_key = 'active_all_' . $booking_id;
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        if (is_array($cached)) return $cached;
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE booking_id=%d AND status=%s ORDER BY id ASC", self::table(), $booking_id, self::ACTIVE));
        wp_cache_set($cache_key, $rows, self::CACHE_GROUP, self::CACHE_TTL);
        return $rows;
    }

    public static function has_active($booking_id) {
        return !empty(self::find_active_all($booking_id));
    }

    public static function extend_all($booking_id, $seconds = 900) {
        global $wpdb;
        $rows = self::find_active_all($booking_id);
        if (!$rows) return false;
        $expires = gmdate('Y-m-d H:i:s', time() + max(60, absint($seconds)));
        $updated = true;
        foreach ($rows as $row) {
            $result = $wpdb->query($wpdb->prepare("UPDATE %i SET expires_at=%s, updated_at=%s WHERE id=%d AND status=%s", self::table(), $expires, current_time('mysql', true), (int)$row->id, self::ACTIVE));
            if ($result === false) $updated = false;
        }
        if ($updated) update_post_meta($booking_id, '_evqra_reservation_expires_at', $expires);
        return $updated;
    }

    public static function confirm_all($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id) return false;
        $table = self::table();
        $table_sql = $table;
        $event_inventory_table = EVQRA_Ticket_Inventory::table();
        $occurrence_inventory_table = class_exists('EVQRA_Occurrence_Inventory') ? EVQRA_Occurrence_Inventory::table() : '';
        $rows = self::find_active_all($booking_id);
        if (!$rows) {
            $latest = self::find_for_booking($booking_id);
            return $latest && $latest->status === self::CONFIRMED ? 'already_confirmed' : false;
        }

        usort($rows, static function ($a, $b) { return (int) $a->inventory_id <=> (int) $b->inventory_id; });

        // Payment capture and webhook fulfillment may already own the database
        // transaction. Use a savepoint in that case so inventory confirmation
        // participates in the caller's atomic operation instead of committing
        // independently.
        static $transaction_depth = 0;

        $in_transaction = (int) $wpdb->get_var('SELECT @@session.in_transaction') === 1;
        $savepoint = '';
        $owns_transaction = false;
        if ($in_transaction) {
            $transaction_depth++;
            $savepoint = sanitize_key('evqra_reservation_confirm_' . absint($transaction_depth));
            if (false === $wpdb->query($wpdb->prepare('SAVEPOINT %i', $savepoint))) {
                $transaction_depth--;
                return false;
            }
        } else {

            if (false === $wpdb->query('START TRANSACTION')) return false;
            $owns_transaction = true;
        }

        $rollback = static function () use ($wpdb, $owns_transaction, $savepoint) {
            if ($owns_transaction) {

                $wpdb->query('ROLLBACK');
            } elseif ($savepoint) {
                $wpdb->query($wpdb->prepare('ROLLBACK TO SAVEPOINT %i', $savepoint));
                $wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i', $savepoint));
            }
        };
        $commit = static function () use ($wpdb, $owns_transaction, $savepoint) {

            if ($owns_transaction) return false !== $wpdb->query('COMMIT');
            // Savepoint name is generated internally and sanitized by construction.


            return $savepoint ? false !== $wpdb->query($wpdb->prepare('RELEASE SAVEPOINT %i', $savepoint)) : true;
        };

        try {
            foreach ($rows as $row) {
                $inventory_id = absint($row->inventory_id);
                $quantity = max(1, absint($row->quantity));
                $inventory_table = (($row->inventory_scope ?? 'event') === 'occurrence' && $occurrence_inventory_table) ? $occurrence_inventory_table : $event_inventory_table;

                $inventory = $wpdb->get_row($wpdb->prepare('SELECT id, reserved FROM %i WHERE id=%d FOR UPDATE', $inventory_table, $inventory_id));
                if (!$inventory || (int) $inventory->reserved < $quantity) {
                    $rollback();
                    if ($savepoint) $transaction_depth--;
                    return false;
                }
            }

            foreach ($rows as $row) {
                $inventory_table = (($row->inventory_scope ?? 'event') === 'occurrence' && $occurrence_inventory_table) ? $occurrence_inventory_table : $event_inventory_table;
                $quantity = max(1, absint($row->quantity));

                $updated = $wpdb->query($wpdb->prepare(

                    "UPDATE %i
                     SET reserved=reserved-%d, sold=sold+%d, updated_at=%s
                     WHERE id=%d AND reserved >= %d",
                    $inventory_table, $quantity, $quantity, current_time('mysql', true), absint($row->inventory_id), $quantity
                ));
                if ($updated !== 1) {
                    $rollback();
                    if ($savepoint) $transaction_depth--;
                    return false;
                }


                $updated = $wpdb->query($wpdb->prepare(

                    "UPDATE %i SET status=%s, expires_at=NULL, updated_at=%s
                     WHERE id=%d AND status=%s",
                    $table, self::CONFIRMED, current_time('mysql', true), absint($row->id), self::ACTIVE
                ));
                if ($updated !== 1) {
                    $rollback();
                    if ($savepoint) $transaction_depth--;
                    return false;
                }
            }

            if (!$commit()) {
                $rollback();
                if ($savepoint) $transaction_depth--;
                return false;
            }
            if ($savepoint) $transaction_depth--;
            delete_post_meta($booking_id, '_evqra_reservation_expires_at');
            self::clear_booking_cache($booking_id);
            return true;
        } catch (Throwable $e) {
            $rollback();
            if ($savepoint) $transaction_depth--;
            return false;
        }
    }

    public static function release_all($booking_id, $status = self::CANCELLED) {
        global $wpdb;
        $booking_id = absint($booking_id);
        $status = in_array($status, [self::EXPIRED, self::CANCELLED], true) ? $status : self::CANCELLED;
        if (!$booking_id) return false;
        $table = self::table();
        $event_inventory_table = EVQRA_Ticket_Inventory::table();
        $occurrence_inventory_table = class_exists('EVQRA_Occurrence_Inventory') ? EVQRA_Occurrence_Inventory::table() : '';
        $rows = self::find_active_all($booking_id);
        if (!$rows) return 'already_released';

        usort($rows, static function ($a, $b) { return (int) $a->inventory_id <=> (int) $b->inventory_id; });

        $wpdb->query('START TRANSACTION');
        try {
            foreach ($rows as $row) {
                $inventory_table = (($row->inventory_scope ?? 'event') === 'occurrence' && $occurrence_inventory_table) ? $occurrence_inventory_table : $event_inventory_table;

                $inventory = $wpdb->get_row($wpdb->prepare('SELECT id, reserved FROM %i WHERE id=%d FOR UPDATE', $inventory_table, absint($row->inventory_id)));
                if (!$inventory || (int) $inventory->reserved < max(1, absint($row->quantity))) {

                    $wpdb->query('ROLLBACK');
                    return false;
                }
            }

            foreach ($rows as $row) {
                $quantity = max(1, absint($row->quantity));
                $inventory_table = (($row->inventory_scope ?? 'event') === 'occurrence' && $occurrence_inventory_table) ? $occurrence_inventory_table : $event_inventory_table;

                $updated = $wpdb->query($wpdb->prepare(

                    "UPDATE %i
                     SET reserved=reserved-%d, available=available+%d, updated_at=%s
                     WHERE id=%d AND reserved >= %d",
                    $inventory_table, $quantity, $quantity, current_time('mysql', true), absint($row->inventory_id), $quantity
                ));
                if ($updated !== 1) {

                    $wpdb->query('ROLLBACK');
                    return false;
                }


                $updated = $wpdb->query($wpdb->prepare(

                    "UPDATE %i SET status=%s, expires_at=NULL, updated_at=%s
                     WHERE id=%d AND status=%s",
                    $table, $status, current_time('mysql', true), absint($row->id), self::ACTIVE
                ));
                if ($updated !== 1) {

                    $wpdb->query('ROLLBACK');
                    return false;
                }
            }


            $wpdb->query('COMMIT');
            delete_post_meta($booking_id, '_evqra_reservation_expires_at');
            self::clear_booking_cache($booking_id);
            return true;
        } catch (Throwable $e) {

            $wpdb->query('ROLLBACK');
            return false;
        }
    }

    public static function find_active($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id) return null;
        $cache_key = 'active_' . $booking_id;
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        if ($cached !== false) return $cached;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE booking_id=%d AND status=%s LIMIT 1", self::table(), $booking_id, self::ACTIVE));
        wp_cache_set($cache_key, $row ?: null, self::CACHE_GROUP, self::CACHE_TTL);
        return $row;
    }

    public static function find_for_booking($booking_id) {
        global $wpdb;
        $booking_id = absint($booking_id);
        if (!$booking_id) return null;
        $cache_key = 'latest_' . $booking_id;
        $cached = wp_cache_get($cache_key, self::CACHE_GROUP);
        if ($cached !== false) return $cached;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE booking_id=%d ORDER BY id DESC LIMIT 1", self::table(), $booking_id));
        wp_cache_set($cache_key, $row ?: null, self::CACHE_GROUP, self::CACHE_TTL);
        return $row;
    }

    public static function extend($booking_id, $seconds = 900) {
        global $wpdb;
        $booking_id = absint($booking_id);
        $seconds = max(60, absint($seconds));
        $reservation = self::find_active($booking_id);
        if (!$reservation) return false;
        $expires = gmdate('Y-m-d H:i:s', time() + $seconds);
        $updated = $wpdb->query($wpdb->prepare("UPDATE %i SET expires_at=%s, updated_at=%s WHERE id=%d AND status=%s", self::table(), $expires, current_time('mysql', true), (int) $reservation->id, self::ACTIVE));
        if ($updated) {
            update_post_meta($booking_id, '_evqra_reservation_expires_at', $expires);
            self::clear_booking_cache($booking_id);
        }
        return (bool) $updated;
    }

    public static function confirm($booking_id) {
        return self::confirm_all($booking_id);
    }

    public static function release($booking_id, $status = self::CANCELLED) {
        return self::release_all($booking_id, $status);
    }

    public static function expire_due($limit = 100) {
        global $wpdb;
        $now = current_time('mysql', true);
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE status=%s AND expires_at IS NOT NULL AND expires_at <= %s ORDER BY id ASC LIMIT %d", self::table(), self::ACTIVE, $now, absint($limit)));
        foreach ($rows as $row) {
            self::release((int) $row->booking_id, self::EXPIRED);
            if (class_exists('EVQRA_Booking_State_Machine')) {
                EVQRA_Booking_State_Machine::transition((int) $row->booking_id, EVQRA_Booking_State_Machine::EXPIRED, ['source'=>'reservation_expiry']);
            } else {
                update_post_meta((int) $row->booking_id, '_evqra_booking_status', 'expired');
            }
            update_post_meta((int) $row->booking_id, '_evqra_payment_status', 'expired');
            if (class_exists('EVQRA_Event_Bus')) EVQRA_Event_Bus::dispatch('reservation.expired', ['booking_id'=>(int)$row->booking_id,'reservation_id'=>(int)$row->id], 'core');
            delete_post_meta((int) $row->booking_id, '_evqra_reservation_expires_at');
        }
        return count($rows);
    }

    private static function clear_booking_cache($booking_id) {
        $booking_id = absint($booking_id);
        if (!$booking_id) return;
        wp_cache_delete('active_all_' . $booking_id, self::CACHE_GROUP);
        wp_cache_delete('active_' . $booking_id, self::CACHE_GROUP);
        wp_cache_delete('latest_' . $booking_id, self::CACHE_GROUP);
    }
}