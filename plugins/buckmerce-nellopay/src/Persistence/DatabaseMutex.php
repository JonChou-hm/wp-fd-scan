<?php

declare(strict_types=1);

namespace Buckmerce\NelloPay\Persistence;

use Buckmerce\NelloPay\Exception\PersistenceException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Advisory locks are connection state and must never be cached.

/**
 * Connection-bound advisory lock (MySQL GET_LOCK). Unlike a TTL lease, a slow
 * but live worker cannot lose it to a timer; it is released automatically if
 * the worker's database connection dies.
 *
 * Only MySQL's own answers count: 1 is the lock, 0 is another connection holding it. Anything
 * else is a database that does not lock (a SQLite drop-in answers GET_LOCK without locking
 * anything) and is never reported as "busy" or "held" (ADR-0023).
 */
final class DatabaseMutex
{
    /** @var array<string, bool> Reject re-entrant acquisition on this connection. */
    private static array $held = array();
    private string $name = '';

    /** @throws PersistenceException when the database cannot provide a lock at all (fail closed). */
    public function acquire(string $resource): bool
    {
        global $wpdb;
        $database = $wpdb->get_var('SELECT DATABASE()');
        if (! is_string($database) || '' === $database) {
            throw new PersistenceException('Database context unavailable.');
        }
        // MySQL lock names are limited to 64 characters; hash keeps them short and site-scoped.
        $name = 'bmnp_' . substr(hash('sha256', $database . ':' . $wpdb->prefix . ':buckmerce-nellopay:' . $resource), 0, 48);
        if (isset(self::$held[$name])) {
            return false;
        }
        $quiet = $wpdb->suppress_errors(true);
        $result = self::answer($wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name)));
        $wpdb->suppress_errors($quiet);
        if ('0' === $result) {
            return false;
        }
        if ('1' !== $result) {
            throw new PersistenceException('Database mutex unavailable.');
        }
        self::$held[$name] = true;
        $this->name = $name;
        return true;
    }

    /** @throws PersistenceException */
    public function assert_owned(): void
    {
        global $wpdb;
        if ('' === $this->name) {
            throw new PersistenceException('Database mutex ownership lost.');
        }
        $quiet = $wpdb->suppress_errors(true);
        $owner = self::answer($wpdb->get_var($wpdb->prepare('SELECT IS_USED_LOCK(%s) = CONNECTION_ID()', $this->name)));
        $wpdb->suppress_errors($quiet);
        if ('1' !== $owner) {
            throw new PersistenceException('Database mutex ownership lost.');
        }
    }

    /**
     * The answer of the lock statement that just ran, as text; null when the database gave none.
     * The callers turn a missing answer into an exception and keep WordPress from printing the
     * database error as well: a statement the database cannot run must not become output of an
     * activation request.
     */
    private static function answer(mixed $result): ?string
    {
        global $wpdb;
        return '' !== $wpdb->last_error || ! is_scalar($result) ? null : (string) $result;
    }

    public function release(): void
    {
        global $wpdb;
        if ('' === $this->name) {
            return;
        }
        $quiet = $wpdb->suppress_errors(true);
        $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $this->name));
        $wpdb->suppress_errors($quiet);
        unset(self::$held[$this->name]);
        $this->name = '';
    }

    /**
     * Run $callback while holding the lock.
     *
     * @template T
     * @param callable(self): T $callback
     * @return T
     * @throws \Buckmerce\NelloPay\Exception\PaymentAttemptBusyException
     */
    public static function with(string $resource, callable $callback)
    {
        $mutex = new self();
        if (! $mutex->acquire($resource)) {
            throw new \Buckmerce\NelloPay\Exception\PaymentAttemptBusyException('Another request is processing this payment. Please retry shortly.');
        }
        try {
            return $callback($mutex);
        } finally {
            $mutex->release();
        }
    }

    public static function payment_resource(int $order_id): string
    {
        return 'payment:' . $order_id;
    }
}
