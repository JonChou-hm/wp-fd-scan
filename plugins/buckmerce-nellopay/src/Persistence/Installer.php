<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

use Buckmerce\NelloPay\Exception\DatabaseLocksUnsupportedException;
use Buckmerce\NelloPay\Exception\PersistenceException;
use Buckmerce\NelloPay\Logging\Logger;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection of plugin-owned tables must read the live database.

/**
 * Creates and verifies the plugin-owned schema. The plugin never reads,
 * migrates or deletes tables owned by any other plugin.
 *
 * Installation is idempotent: dbDelta() creates or completes the tables of the current
 * version, schema_is_valid() verifies the result, and only then is the version stored.
 * Running install() twice is harmless. Future schema versions add forward-only steps here.
 *
 * The stored version also says that the database gave the installer a named lock it verifiably
 * owned — the lock every payment relies on. A database without one gets no tables and no
 * version, and the plugin stays out of every request there (ADR-0023).
 */
final class Installer
{
    public const SCHEMA_VERSION = '1';
    public const OPTION = 'buckmerce_nellopay_schema_version';

    public static function events_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'buckmerce_nellopay_events';
    }

    public static function locks_table(): string
    {
        global $wpdb;
        return $wpdb->prefix . 'buckmerce_nellopay_payment_locks';
    }

    /** @return list<string> Every plugin-owned table (uninstall cleanup uses the same list). */
    public static function tables(): array
    {
        return array(self::events_table(), self::locks_table());
    }

    /**
     * The activation hook. It never ends in a fatal error: whatever keeps the schema from being
     * installed is recorded, and Plugin::register() repeats the installation on the next request
     * and explains the problem on the admin screens.
     */
    public static function activate(): void
    {
        try {
            self::install();
        } catch (\Throwable $exception) {
            ( new Logger() )->log('error', 'schema_install_failed', array(
                'error_code' => $exception instanceof DatabaseLocksUnsupportedException ? 'database_locks_unsupported' : Logger::fingerprint($exception->getMessage()),
            ));
        }
    }

    /**
     * @return bool False when another request is installing the schema right now: nothing was
     *              done here, and the next request finds the schema current.
     * @throws DatabaseLocksUnsupportedException when the database provides no named lock.
     * @throws PersistenceException when the tables could not be created or verified.
     */
    public static function install(): bool
    {
        global $wpdb;
        // One installation at a time, under the kind of lock that fences every payment. The
        // ownership check tells a real lock from a database that only answers GET_LOCK.
        $mutex = new DatabaseMutex();
        try {
            if (! $mutex->acquire('schema-install')) {
                return false;
            }
            $mutex->assert_owned();
        } catch (PersistenceException $exception) {
            $mutex->release();
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Chained previous exception for diagnostics; the message is a fixed string.
            throw new DatabaseLocksUnsupportedException('The database provides no named lock.', 0, $exception);
        }
        $events = self::events_table();
        $locks = self::locks_table();
        $charset_collate = $wpdb->get_charset_collate();
        $events_sql = "CREATE TABLE {$events} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		event_key char(64) NOT NULL,
		checkout_id varchar(64) NOT NULL,
		reference_id varchar(64) NULL,
		provider_status varchar(40) NOT NULL,
		order_id bigint(20) unsigned NULL,
		event_data longtext NOT NULL,
		status varchar(20) NOT NULL,
		owner_token char(64) NULL,
		lease_expires_at datetime NULL,
		attempts smallint(5) unsigned NOT NULL DEFAULT 0,
		error_code varchar(64) NULL,
		provider_modified_at datetime NULL,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		processed_at datetime NULL,
		PRIMARY KEY  (id),
		UNIQUE KEY event_key (event_key),
		KEY status_lease (status,lease_expires_at),
		KEY checkout_id (checkout_id),
		KEY order_status (order_id,status),
		KEY created_at (created_at)
		) {$charset_collate};";
        $locks_sql = "CREATE TABLE {$locks} (
		order_id bigint(20) unsigned NOT NULL,
		environment varchar(16) NOT NULL,
		status varchar(16) NOT NULL,
		owner_token char(64) NULL,
		lease_expires_at datetime NULL,
		attempts smallint(5) unsigned NOT NULL DEFAULT 0,
		attempt_id char(32) NULL,
		snapshot_hash char(64) NULL,
		checkout_id varchar(64) NULL,
		redirect_url text NULL,
		reconcile_after datetime NULL,
		error_code varchar(64) NULL,
		payment_state varchar(32) NULL,
		account_fp char(16) NULL,
		created_at datetime NOT NULL,
		updated_at datetime NOT NULL,
		PRIMARY KEY  (order_id),
		KEY status_lease (status,lease_expires_at),
		KEY checkout_id (checkout_id),
		KEY reconcile (status,reconcile_after),
		KEY payment_state (payment_state)
		) {$charset_collate};";
        try {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
            dbDelta($events_sql);
            dbDelta($locks_sql);
            if (! self::schema_is_valid()) {
                throw new PersistenceException('Database schema verification failed.');
            }
            update_option(self::OPTION, self::SCHEMA_VERSION, true);
        } finally {
            $mutex->release();
        }
        return true;
    }

    public static function schema_is_current(): bool
    {
        return self::SCHEMA_VERSION === get_option(self::OPTION, '');
    }

    /** Verifies every column and index the runtime relies on for idempotency and leasing. */
    public static function schema_is_valid(): bool
    {
        global $wpdb;
        $required = array(
            self::events_table() => array(
                'columns' => array('id', 'event_key', 'checkout_id', 'reference_id', 'provider_status', 'order_id', 'event_data', 'status', 'owner_token', 'lease_expires_at', 'attempts', 'error_code', 'provider_modified_at', 'created_at', 'updated_at', 'processed_at'),
                // The same update delivered twice must be one row.
                'unique' => array('PRIMARY' => array('id'), 'event_key' => array('event_key')),
            ),
            self::locks_table() => array(
                'columns' => array('order_id', 'environment', 'status', 'owner_token', 'lease_expires_at', 'attempts', 'attempt_id', 'snapshot_hash', 'checkout_id', 'redirect_url', 'reconcile_after', 'error_code', 'payment_state', 'account_fp', 'created_at', 'updated_at'),
                // One reservation per order makes concurrent acquisition atomic.
                'unique' => array('PRIMARY' => array('order_id')),
            ),
        );
        foreach ($required as $table => $spec) {
            if ($table !== $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
                return false;
            }
            $columns = $wpdb->get_results($wpdb->prepare('SHOW COLUMNS FROM %i', $table), ARRAY_A);
            if (! is_array($columns) || array() !== array_diff($spec['columns'], array_column($columns, 'Field'))) {
                return false;
            }
            $indexes = $wpdb->get_results($wpdb->prepare('SHOW INDEX FROM %i', $table), ARRAY_A);
            if (! is_array($indexes)) {
                return false;
            }
            foreach ($spec['unique'] as $name => $index_columns) {
                $found = array();
                foreach ($indexes as $index) {
                    if ($name === ($index['Key_name'] ?? '') && '0' === (string) ($index['Non_unique'] ?? '1')) {
                        $found[(int) $index['Seq_in_index']] = (string) $index['Column_name'];
                    }
                }
                ksort($found);
                if (array_values($found) !== $index_columns) {
                    return false;
                }
            }
        }
        return true;
    }
}
