<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class EZAU_Installer {

    /**
     * Create or update the database tables.
     *
     * @param bool $update_version Whether to update the stored DB version.
     * @return bool
     */
    private static function create_tables( $update_version = true )
    {

        global $wpdb;

        require_once ABSPATH .
            'wp-admin/includes/upgrade.php';

        $charset_collate =
            $wpdb->get_charset_collate();

        $events_table =
            $wpdb->prefix .
            'ezau_events';

        $sql = "CREATE TABLE {$events_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            title VARCHAR(255) NOT NULL,
            description TEXT NULL,
            location VARCHAR(255) NULL,
            public_page_id BIGINT UNSIGNED NULL,
            reservation_page_mode VARCHAR(20) NOT NULL DEFAULT 'create',
            signup_open DATETIME NULL,
            signup_close DATETIME NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'draft',
            created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated DATETIME NULL,
            PRIMARY KEY  (id)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }
        
        $event_settings_table =
            $wpdb->prefix .
            'ezau_event_settings';

        $sql = "CREATE TABLE {$event_settings_table} (
            event_id BIGINT UNSIGNED NOT NULL,
            show_event_title TINYINT(1) NOT NULL DEFAULT 0,
            show_description TINYINT(1) NOT NULL DEFAULT 1,
            show_room_names TINYINT(1) NOT NULL DEFAULT 1,
            show_reserved_names TINYINT(1) NOT NULL DEFAULT 0,
            show_phone TINYINT(1) NOT NULL DEFAULT 1,
            require_phone TINYINT(1) NOT NULL DEFAULT 1,
            show_notes TINYINT(1) NOT NULL DEFAULT 0,
            allow_cancellation TINYINT(1) NOT NULL DEFAULT 1,
            allow_changes TINYINT(1) NOT NULL DEFAULT 0,
            require_email_verification TINYINT(1) NOT NULL DEFAULT 1,
            created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated DATETIME NULL,
            PRIMARY KEY  (event_id)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }

        $rooms_table =
            $wpdb->prefix .
            'ezau_rooms';

        $sql = "CREATE TABLE {$rooms_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT NULL,
            sort_order INT NOT NULL DEFAULT 0,
            active TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY  (id),
            KEY event_id (event_id)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }

        $slots_table =
            $wpdb->prefix .
            'ezau_slots';

        $sql = "CREATE TABLE {$slots_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            room_id BIGINT UNSIGNED NOT NULL,
            slot_time DATETIME NOT NULL,
            duration_minutes INT NOT NULL DEFAULT 10,
            status VARCHAR(20) NOT NULL DEFAULT 'available',
            PRIMARY KEY  (id),
            KEY room_id (room_id),
            KEY room_status (room_id, status)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }

        $reservations_table =
            $wpdb->prefix .
            'ezau_reservations';

        $sql = "CREATE TABLE {$reservations_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_id BIGINT UNSIGNED NOT NULL,
            event_title VARCHAR(255) NOT NULL,
            event_location VARCHAR(255) NULL,
            room_id BIGINT UNSIGNED NOT NULL,
            room_name VARCHAR(255) NOT NULL,
            slot_id BIGINT UNSIGNED NOT NULL,
            slot_time DATETIME NOT NULL,
            duration_minutes INT NOT NULL DEFAULT 10,
            first_name VARCHAR(100) NOT NULL,
            last_name VARCHAR(100) NOT NULL,
            email VARCHAR(255) NULL,
            phone VARCHAR(50) NULL,
            notes TEXT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'confirmed',
            reservation_token CHAR(32) NOT NULL,
            created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            confirmed_at DATETIME NULL,
            cancelled_at DATETIME NULL,
            expired_at DATETIME NULL,
            PRIMARY KEY  (id),
            KEY event_id (event_id),
            KEY room_id (room_id),
            KEY slot_id (slot_id),
            UNIQUE KEY reservation_token (reservation_token),
            KEY event_status (event_id, status),
            KEY room_status (room_id, status),
            KEY slot_status (slot_id, status),
            KEY status_created (status, created)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }

        $activity_table =
            $wpdb->prefix .
            'ezau_activity';

        $sql = "CREATE TABLE {$activity_table} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            activity_time DATETIME NOT NULL,
            activity_type VARCHAR(50) NOT NULL,
            event_id bigint(20) unsigned NOT NULL DEFAULT 0,
            event_name VARCHAR(255) DEFAULT NULL,
            description TEXT NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            KEY activity_time (activity_time),
            KEY activity_type (activity_type),
            KEY event_id (event_id)
        ) {$charset_collate};";

        if ( ! self::run_db_delta( $sql ) ) {

            return false;

        }

        if ( ! self::verify_schema() ) {

            return false;

        }

        if ( $update_version ) {

            update_option(
                'ezau_db_version',
                EZAU_DB_VERSION
            );

        }

        return true;

    }

    /**
     * Run dbDelta() and report database errors to the caller.
     *
     * @param string $sql CREATE TABLE statement.
     * @return bool
     */
    private static function run_db_delta( $sql )
    {

        global $wpdb;

        require_once ABSPATH .
            'wp-admin/includes/upgrade.php';

        $wpdb->last_error = '';

        dbDelta(
            $sql
        );

        return '' === $wpdb->last_error;

    }

    /**
     * Repair duplicate reservation tokens before enforcing uniqueness.
     *
     * @return bool
     */
    private static function repair_duplicate_reservation_tokens()
    {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';

        $duplicates =
                    $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT reservation_token
                     FROM %i
                     GROUP BY reservation_token
                     HAVING COUNT(*) > 1",
                    $table
                )
            );

        if ( null === $duplicates ) {

            return false;

        }

        foreach ( $duplicates as $token ) {

            $ids =
                $wpdb->get_col(
                    $wpdb->prepare(
                        "SELECT id
                         FROM %i
                         WHERE reservation_token = %s
                         ORDER BY id ASC",
                        $table,
                        $token
                    )
                );

            if ( count( $ids ) < 2 ) {

                continue;

            }

            array_shift( $ids );

            foreach ( $ids as $id ) {

                $new_token =
                    self::generate_reservation_token();

                $attempts = 0;

                while (
                    self::reservation_token_exists( $new_token, $id ) &&
                    $attempts < 5
                ) {

                    $new_token =
                        self::generate_reservation_token();

                    $attempts++;

                }

                if ( self::reservation_token_exists( $new_token, $id ) ) {

                    return false;

                }

                $result =
                    $wpdb->update(
                        $table,
                        array(
                            'reservation_token' => $new_token,
                        ),
                        array(
                            'id' => intval( $id ),
                        ),
                        array(
                            '%s',
                        ),
                        array(
                            '%d',
                        )
                    );

                if ( false === $result ) {

                    return false;

                }

            }

        }

        return true;

    }

    /**
     * Determine whether a reservation token already exists.
     *
     * @param string $token Reservation token.
     * @param int    $exclude_id Reservation ID to ignore.
     * @return bool
     */
    private static function reservation_token_exists(
        $token,
        $exclude_id = 0
    ) {

        global $wpdb;

        $table =
            $wpdb->prefix .
            'ezau_reservations';

        if ( $exclude_id ) {

            return (bool) $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT id
                     FROM %i
                     WHERE reservation_token = %s
                     AND id != %d
                     LIMIT 1",
                    $table,
                    $token,
                    intval( $exclude_id )
                )
            );

        }

        return (bool) $wpdb->get_var(
        $wpdb->prepare(
                "SELECT id
                 FROM %i
                 WHERE reservation_token = %s
                 LIMIT 1",
                $table,
                $token
            )
        );

    }

    /**
     * Generate a reservation token for migration repair.
     *
     * @return string
     */
    private static function generate_reservation_token()
    {

        return bin2hex(
            random_bytes(
                16
            )
        );

    }

    /**
     * Determine whether a plugin table exists.
     *
     * @param string $suffix Table name without the WordPress prefix.
     * @return bool
     */
    private static function table_exists( $suffix )
    {

        global $wpdb;

        $table =
            $wpdb->prefix .
            $suffix;

        $found =
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like( $table )
                )
            );

        return $table === $found;

    }

/**
 * Verify the schema elements required by the current DB version.
 *
 * @return bool
 */
private static function verify_schema()
{

    global $wpdb;

    $tables = array(
        $wpdb->prefix . 'ezau_events',
        $wpdb->prefix . 'ezau_event_settings',
        $wpdb->prefix . 'ezau_rooms',
        $wpdb->prefix . 'ezau_slots',
        $wpdb->prefix . 'ezau_reservations',
        $wpdb->prefix . 'ezau_activity',
    );

    foreach ( $tables as $table ) {

        $exists =
            $wpdb->get_var(
                $wpdb->prepare(
                    'SHOW TABLES LIKE %s',
                    $wpdb->esc_like( $table )
                )
            );

        if ( $table !== $exists ) {

            return false;

        }

    }

    $indexes = array(

        array(
            'table'  => $wpdb->prefix . 'ezau_slots',
            'name'   => 'room_status',
            'unique' => false,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_reservations',
            'name'   => 'reservation_token',
            'unique' => true,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_reservations',
            'name'   => 'event_status',
            'unique' => false,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_reservations',
            'name'   => 'room_status',
            'unique' => false,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_reservations',
            'name'   => 'slot_status',
            'unique' => false,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_reservations',
            'name'   => 'status_created',
            'unique' => false,
        ),

        array(
            'table'  => $wpdb->prefix . 'ezau_activity',
            'name'   => 'event_id',
            'unique' => false,
        ),

    );

    foreach ( $indexes as $index ) {

        $rows =
            $wpdb->get_results(
                $wpdb->prepare(
                    "SHOW INDEX FROM %i WHERE Key_name = %s",
                    $index['table'],
                    $index['name']
                )
            );

        if ( empty( $rows ) ) {

            return false;

        }

        if ( $index['unique'] ) {

            $unique =
                true;

            foreach ( $rows as $row ) {

                if (
                    0 !== intval(
                        $row->Non_unique
                    )
                ) {

                    $unique =
                        false;

                    break;

                }

            }

            if ( ! $unique ) {

                return false;

            }

        }

    }

    $column =
        $wpdb->get_row(
            "SHOW COLUMNS FROM {$wpdb->prefix}ezau_event_settings
             LIKE 'show_event_title'"
        );

    if (
        ! $column ||
        '0' !== (string) $column->Default
    ) {

        return false;

    }

    $column =
        $wpdb->get_row(
            "SHOW COLUMNS FROM {$wpdb->prefix}ezau_event_settings
             LIKE 'require_phone'"
        );

    if (
        ! $column ||
        '1' !== (string) $column->Default
    ) {

        return false;

    }

    $reservation_columns = array(
        'event_id',
        'event_title',
        'event_location',
        'room_id',
        'room_name',
        'slot_id',
        'slot_time',
        'duration_minutes',
        'confirmed_at',
        'cancelled_at',
        'expired_at',
    );

    foreach ( $reservation_columns as $reservation_column ) {

        $column =
            $wpdb->get_row(
                $wpdb->prepare(
                    "SHOW COLUMNS FROM {$wpdb->prefix}ezau_reservations LIKE %s",
                    $reservation_column
                )
            );

        if ( ! $column ) {

            return false;

        }

    }

    return true;

}

    /**
     * Run when the plugin is activated.
     */
    public static function activate()
    {

        if (
            ! get_option(
                'ezau_install_time'
            )
        ) {

            add_option(
                'ezau_install_time',
                time()
            );

        }

        $installed =
            get_option(
                'ezau_db_version',
                '0'
            );

        if (
            version_compare(
                $installed,
                '1.0.8',
                '<'
            ) &&
            self::table_exists(
                'ezau_reservations'
            )
        ) {

            if ( ! self::repair_duplicate_reservation_tokens() ) {

                return;

            }

        }

        self::create_tables( true );

    }

    /**
     * Upgrade the database schema if needed.
     */
    public static function maybe_upgrade()
    {

        $installed =
            get_option(
                'ezau_db_version',
                '0'
            );

        if (
            version_compare(
                $installed,
                EZAU_DB_VERSION,
                '<'
            )
        ) {

            if (
                version_compare(
                    $installed,
                    '1.0.8',
                    '<'
                )
            ) {

                if ( ! self::repair_duplicate_reservation_tokens() ) {

                    return;

                }

            }

            if ( self::create_tables( false ) ) {

                update_option(
                    'ezau_db_version',
                    EZAU_DB_VERSION
                );

            }

        }

    }

}