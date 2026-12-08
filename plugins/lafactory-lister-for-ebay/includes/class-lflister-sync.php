<?php
/**
 * Synchronization engine for the cron, the stock sync, the order import and
 * the listing statuses.
 */

defined('ABSPATH') || exit;

class LFLISTER_Mutation_Busy_Exception extends \RuntimeException {}
class LFLISTER_Selection_Conflict_Exception extends \RuntimeException {}
class LFLISTER_Reconcile_Preview_Exception extends \RuntimeException
{
    private $ajax_code;
    private $http_status;

    public function __construct(string $message, string $ajax_code, int $http_status)
    {
        parent::__construct($message, $http_status);
        $this->ajax_code = $ajax_code;
        $this->http_status = $http_status;
    }

    public function ajax_code(): string
    {
        return $this->ajax_code;
    }

    public function http_status(): int
    {
        return $this->http_status;
    }
}

class LFLISTER_Sync
{
    /** @var array<string,string> Reentrant locks held by this PHP request. */
    private static $mutation_locks = [];

    /**
     * Parse an exact positive-ID selection. One malformed member rejects the
     * whole request so a mixed selection can never mutate a silent subset.
     */
    public static function strict_positive_ids($values): array
    {
        if (!is_array($values)) {
            throw new \UnexpectedValueException(
                esc_html__('Every selected ID must be a positive integer.', 'lafactory-lister-for-ebay')
            );
        }
        $ids = [];
        foreach ($values as $value) {
            $valid = is_int($value)
                ? $value > 0
                : (is_string($value)
                    && preg_match('/^[1-9][0-9]*$/D', $value)
                    && strlen($value) <= 19
                    && (string)(int)$value === $value);
            if (!$valid) {
                throw new \UnexpectedValueException(
                    esc_html__('Every selected ID must be a positive integer.', 'lafactory-lister-for-ebay')
                );
            }
            $ids[(int)$value] = (int)$value;
        }
        return array_values($ids);
    }

    /** Parse one exact positive scalar ID without PHP prefix casting. */
    public static function strict_single_positive_id($value): int
    {
        $ids = self::strict_positive_ids([$value]);
        return $ids[0];
    }

    /** Optional ID parser: only an actual zero/empty value means no selection. */
    public static function strict_optional_positive_id($value): int
    {
        if ($value === null || $value === '' || $value === 0 || $value === '0') {
            return 0;
        }
        return self::strict_single_positive_id($value);
    }

    /** Exact parser for eBay opaque IDs such as order identifiers. */
    public static function strict_opaque_ids($values): array
    {
        if (!is_array($values)) {
            throw new \UnexpectedValueException(
                esc_html__('Every selected eBay ID has an invalid format.', 'lafactory-lister-for-ebay')
            );
        }
        $ids = [];
        foreach ($values as $value) {
            if ((!is_string($value) && !is_int($value))
                || !preg_match('/^[A-Za-z0-9][A-Za-z0-9!._:@-]{0,127}$/D', (string)$value)
            ) {
                throw new \UnexpectedValueException(
                    esc_html__('Every selected eBay ID has an invalid format.', 'lafactory-lister-for-ebay')
                );
            }
            $id = (string)$value;
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /** Exact numeric eBay ItemID parser, kept as strings to avoid overflow. */
    public static function strict_ebay_item_ids($values): array
    {
        if (!is_array($values)) {
            throw new \UnexpectedValueException(
                esc_html__('Every selected eBay ItemID must contain 1 to 32 digits.', 'lafactory-lister-for-ebay')
            );
        }
        $ids = [];
        foreach ($values as $value) {
            if ((!is_string($value) && !is_int($value))
                || !preg_match('/^[0-9]{1,32}$/D', (string)$value)
            ) {
                throw new \UnexpectedValueException(
                    esc_html__('Every selected eBay ItemID must contain 1 to 32 digits.', 'lafactory-lister-for-ebay')
                );
            }
            $id = (string)$value;
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /** Account-level scope shared by Trading and REST eBay mutations. */
    public static function claim_account_mutation(int $account_id, bool $sandbox = false): ?string
    {
        $scope = $account_id > 0
            ? 'account:' . $account_id
            : 'legacy:' . ($sandbox ? 'sandbox' : 'production');
        return self::claim_mutation_lock($scope);
    }

    /** Stable conflict contract for AJAX, REST, CLI and internal callers. */
    public static function mutation_busy_result(): array
    {
        return [
            'ok'          => false,
            'status'      => self::STATUS_WARNING,
            'code'        => 'mutation_busy',
            'http_status' => 409,
            'error'       => __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay'),
        ];
    }

    /**
     * Atomically claim a short-lived mutation scope.
     *
     * The row is created by an INSERT IGNORE on the unique option_name index,
     * so two PHP workers cannot both win. add_option() was not enough: it
     * checks with get_option() and then writes INSERT ... ON DUPLICATE KEY
     * UPDATE, so a second worker in that window overwrote the row and was
     * told it held the lock too. The shutdown release also runs through
     * wp_die(), which is how AJAX responses terminate.
     */
    public static function claim_mutation_lock(string $scope, int $ttl = 900): ?string
    {
        $scope = trim($scope);
        if ($scope === '') {
            return null;
        }

        $key = '_lflister_mutation_lock_' . md5($scope);
        if (isset(self::$mutation_locks[$key])) {
            $token = self::$mutation_locks[$key];
            if (!self::renew_mutation_lock($key, $token, $ttl)) {
                unset(self::$mutation_locks[$key]);
                return null;
            }
            return $token;
        }

        $token = function_exists('wp_generate_uuid4')
            ? wp_generate_uuid4()
            : uniqid('lflister-', true);
        $payload = [
            'token'   => $token,
            'expires' => time() + max(30, min(1800, $ttl)),
        ];
        $claimed = self::insert_lock_row($key, $payload);
        if (!$claimed) {
            $current = get_option($key, []);
            if (!is_array($current) || (int)($current['expires'] ?? 0) < time()) {
                global $wpdb;
                $deleted = $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                    $key,
                    maybe_serialize($current)
                ));
                if ($deleted === 1) {
                    wp_cache_delete($key, 'options');
                    $claimed = self::insert_lock_row($key, $payload);
                }
            }
        }
        if (!$claimed) {
            return null;
        }

        if (!self::renew_mutation_lock($key, $token, $ttl)) {
            return null;
        }

        self::$mutation_locks[$key] = $token;
        register_shutdown_function(static function () use ($scope, $token): void {
            self::release_mutation_lock($scope, $token);
        });
        return $token;
    }

    /**
     * Create the lock row only if it does not exist: true when THIS call
     * created it. The option caches are cleared either way, so the next
     * get_option() reads the row the database holds.
     */
    private static function insert_lock_row(string $key, array $payload): bool
    {
        global $wpdb;
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- the WordPress options table, named by $wpdb; prepare() cannot bind an identifier.
        $inserted = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            $key,
            maybe_serialize($payload)
        ));
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter
        wp_cache_delete($key, 'options');
        $notoptions = wp_cache_get('notoptions', 'options');
        if (is_array($notoptions) && isset($notoptions[$key])) {
            unset($notoptions[$key]);
            wp_cache_set('notoptions', $notoptions, 'options');
        }
        return $inserted === 1;
    }

    /** Renew and fence a reentrant lock against its persisted token. */
    private static function renew_mutation_lock(string $key, string $token, int $ttl): bool
    {
        $current = get_option($key, []);
        $stored = is_array($current) ? (string)($current['token'] ?? '') : '';
        $now = time();
        if ($stored === ''
            || !hash_equals($stored, $token)
            || (int)($current['expires'] ?? 0) <= $now
        ) {
            return false;
        }

        $renewed = $current;
        $renewed['expires'] = $now + max(30, min(1800, $ttl));
        global $wpdb;
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            maybe_serialize($renewed),
            $key,
            maybe_serialize($current)
        ));
        if ($updated === false) {
            return false;
        }

        wp_cache_delete($key, 'options');
        $verified = get_option($key, []);
        $verified_token = is_array($verified) ? (string)($verified['token'] ?? '') : '';
        return is_array($verified)
            && $verified_token !== ''
            && hash_equals($verified_token, $token)
            && (int)($verified['expires'] ?? 0) >= (int)$renewed['expires'];
    }

    public static function release_mutation_lock(string $scope, string $token): void
    {
        $key = '_lflister_mutation_lock_' . md5(trim($scope));
        $current = get_option($key, []);
        $stored = is_array($current) ? (string)($current['token'] ?? '') : '';
        if ($stored !== '' && hash_equals($stored, $token)) {
            global $wpdb;
            $deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s",
                $key,
                maybe_serialize($current)
            ));
            if ($deleted === 1) {
                wp_cache_delete($key, 'options');
            }
        }
        if ((self::$mutation_locks[$key] ?? '') === $token) {
            unset(self::$mutation_locks[$key]);
        }
    }

    /**
     * Main cron entry point.
     *
     * Scheduling belongs to WP-Cron, so a manual run always executes.
     * $trigger is written to the log so an automatic run and a manual one can
     * be told apart, and the returned report gives the screen the figures of
     * the run it just started.
     *
     * @param string $trigger Value written to the `action` column of the log.
     * @return array ['status','products_synced','orders_imported','duration_ms',
     *                'errors' => string[], 'details' => string[], 'log_id']
     */
    public static function cron_sync(string $trigger = 'cron_sync'): array
    {
        $started = time();
        $trigger = $trigger !== '' ? $trigger : 'cron_sync';
        // Run-level lock: two overlapping runs (a slow run and the next
        // WP-Cron spawn, or a click during a run) would both walk the whole
        // table and push the same quantities twice.
        $run_lock = self::claim_mutation_lock('cron_sync', 1800);
        if ($run_lock === null) {
            $skip_msg = 'Skipped: another sync run is still in progress.';
            $skip_log_id = self::log_event($trigger, self::STATUS_SKIPPED, $skip_msg, ['started' => $started]);
            return [
                'status'          => self::STATUS_SKIPPED,
                'products_synced' => 0,
                'orders_imported' => 0,
                'duration_ms'     => 0,
                'errors'          => [],
                'warnings'        => [],
                'details'         => [$skip_msg],
                'log_id'          => (int)$skip_log_id,
            ];
        }
        // Millisecond clock: whole seconds would show every sub-second run
        // as 0 ms and hide a sync that slows down.
        $t0 = microtime(true);
        global $wpdb;
        $log_table = LFLISTER_DB::table('sync_log');

        $log_id = LFLISTER_DB::insert($log_table, [
            'action'  => $trigger,
            'status'  => self::STATUS_RUNNING,
            'started' => $started,
        ]);
        $log_id = (int)$wpdb->insert_id;

        // A fatal error, a timeout or a kill would leave this row 'running'
        // forever. The shutdown closer marks the row as an error unless the
        // normal path below has already finalized it, then releases the lock.
        $run_state = ['open' => true];
        register_shutdown_function(static function () use (&$run_state, $log_id, $log_table, $t0, $run_lock): void {
            if (empty($run_state['open'])) {
                return;
            }
            $run_state['open'] = false;
            global $wpdb;
            $last = function_exists('error_get_last') ? error_get_last() : null;
            $why = (is_array($last) && !empty($last['message']))
                ? sprintf('Run aborted: %s in %s:%d', (string)$last['message'], (string)($last['file'] ?? ''), (int)($last['line'] ?? 0))
                : 'Run aborted before completion (process stopped).';
            if ($log_id > 0 && $wpdb instanceof \wpdb) {
                $wpdb->update($log_table, [
                    'status'      => self::STATUS_ERROR,
                    'errors'      => $why,
                    'finished'    => time(),
                    'duration_ms' => (int)round((microtime(true) - $t0) * 1000),
                ], ['id' => $log_id, 'status' => self::STATUS_RUNNING]);
            }
            self::release_mutation_lock('cron_sync', $run_lock);
        });

        $products_synced = 0;
        $orders_imported = 0;
        $errors = [];
        $warnings = [];
        $details = [];

        // The final status is derived from what happened, not from the
        // absence of an exception. Whether an account is connected decides
        // between "nothing to do" and "done".
        $has_accounts = class_exists('LFLISTER_OAuth') && !empty(LFLISTER_OAuth::get_accounts());

        // `lflister_sync_direction` (Settings page and setup wizard) gates:
        // push (stock, out of stock, auto-relist) : off in 'ebay_to_woo'
        // import eBay orders                      : off in 'woo_to_ebay'
        // The listing status pull always runs: it is not a data transfer but
        // upkeep of our own registry (a listing can change state at any
        // time), and auto-relist depends on it.
        $direction = sanitize_key((string) get_option('lflister_sync_direction', 'bidirectional'));
        if (!in_array($direction, ['woo_to_ebay', 'ebay_to_woo', 'bidirectional'], true)) {
            $direction = 'bidirectional';
        }
        $may_push = ($direction !== 'ebay_to_woo');
        $may_pull = ($direction !== 'woo_to_ebay');

        try {
            // 1. Import orders FIRST, so the shop stock already reflects eBay
            // sales before anything leaves for eBay. Pushing first would raise
            // a quantity eBay had just decremented, from a WooCommerce stock
            // no order had decremented yet, and make the last unit buyable
            // again.
            if (!$may_pull) {
                $details[] = 'Order import skipped: sync direction is Woo -> eBay';
            } elseif (LFLISTER_Settings::get('sync_orders_cron') === 'Y') {
                $import_days = (int)LFLISTER_Settings::get('orders_import_days', 30);
                $import_result = LFLISTER_Import::import_orders($import_days, 'cron');
                $orders_imported = $import_result['imported'];
                if (!empty($import_result['errors'])) {
                    $errors = array_merge($errors, $import_result['errors']);
                }
                // What prevents the import without being a failure goes to
                // `details`, so `errors` carries only real failures. The fact
                // stays visible in the log.
                foreach (($import_result['notices'] ?? []) as $notice) {
                    $details[] = 'Order import: ' . $notice;
                }
            }

            // 1b. Pull listing statuses from eBay on every tick, BEFORE the
            // push: the pull refreshes the quantity mirror, and the push skips
            // a listing whose mirror already holds the shop's quantity, so a
            // quantity changed on eBay (Seller Hub) waited for the next tick.
            // A listing can change state at any time, and a daily pull would
            // keep a listing ended on eBay Active locally for up to 24 hours.
            $status_report = null;
            $ended = self::sync_listing_statuses($status_report);
            // An account whose token is dead pulls nothing. Its failure colors
            // the run instead of hiding behind STATUS_OK.
            foreach ((array)($status_report['errors'] ?? []) as $line) {
                $errors[] = 'Status pull: ' . $line;
            }
            foreach ((array)($status_report['warnings'] ?? []) as $line) {
                $warnings[] = 'Status pull deferred: ' . $line;
            }
            if ($ended > 0) {
                // Information, not an error: marking listings Ended is the
                // sync doing its job, so it must not color the run red.
                $details[] = "Status pull: {$ended} listing(s) marked Ended";
            }
            // autoload=false: `lflister_last_status_sync` and `lflister_last_cron_run`
            // are read only by the cron, so they must not be loaded on every
            // front and admin request.
            update_option('lflister_last_status_sync', time(), false);

            // 1c. Listings whose product left the shop (deleted or trashed)
            // while eBay refused the end. After the status pull, so a listing
            // eBay already reports closed costs no call; a push, so the sync
            // direction gates it like the hooks that started it.
            if ($may_push) {
                try {
                    $removed = self::end_listings_of_removed_products();
                    if ($removed['candidates'] > 0) {
                        $details[] = sprintf(
                            'Removed products: %d listing(s) ended, %d refused by eBay, %d deferred to the next run.',
                            $removed['ended'], $removed['failed'], $removed['deferred']
                        );
                    }
                    foreach ($removed['errors'] as $line) {
                        $errors[] = 'Removed products: ' . $line;
                    }
                    foreach ($removed['warnings'] as $line) {
                        $warnings[] = 'Removed products deferred: ' . $line;
                    }
                } catch (\Throwable $e) {
                    $errors[] = 'Removed products: ' . $e->getMessage();
                }
            }

            // 2. Sync inventory (push WC stock to eBay)
            if (!$may_push) {
                // Neither an error nor silence: the run says why it pushed
                // nothing, otherwise the merchant assumes a failure.
                $details[] = 'Inventory push skipped: sync direction is eBay -> Woo';
            } elseif (LFLISTER_Settings::get('sync_inventory') === 'Y') {
                $stock_report = null;
                $synced = self::sync_all_inventory($stock_report);
                $products_synced = $synced;

                // Name what the template switches held back, otherwise
                // "the template is disabled" and "the cron found nothing"
                // produce the same empty log.
                if (!empty($stock_report['blocked'])) {
                    $blocked_parts = [];
                    $blocked_total = 0;
                    foreach ($stock_report['blocked'] as $blocked_key => $blocked_n) {
                        [$b_tpl, $b_reason] = explode('|', (string)$blocked_key, 2);
                        $blocked_total += $blocked_n;
                        $blocked_parts[] = sprintf(
                            '%s: %s x%d',
                            self::sync_gate_template_name((int)$b_tpl),
                            self::price_skip_label($b_reason),
                            $blocked_n
                        );
                    }
                    $details[] = sprintf(
                        'Stock sync: %d listing(s) pushed, %d active listing(s) held back by template switches. %s',
                        $synced, $blocked_total, implode(' | ', $blocked_parts)
                    );
                } else {
                    $details[] = sprintf(
                        'Stock sync: %d listing(s) pushed over %d active listing(s), no template switch held anything back.',
                        $synced, (int)($stock_report['total'] ?? 0)
                    );
                }
                if (!empty($stock_report['busy'])) {
                    $warnings[] = sprintf(
                        'Stock sync deferred %d listing(s): the selected eBay account is busy.',
                        (int)$stock_report['busy']
                    );
                    foreach ((array)($stock_report['warnings'] ?? []) as $line) {
                        $details[] = 'Stock sync deferred: ' . $line;
                    }
                }
                if (!empty($stock_report['failed'])) {
                    foreach ((array)($stock_report['errors'] ?? []) as $line) {
                        $errors[] = 'Stock sync: ' . $line;
                    }
                }
            }

            // 2b. Price realignment, so a changed template markup reaches
            // published listings. The compared price is the EXPECTED price
            // (Woo price x current markup, converted to the row's marketplace
            // currency, rounded), not the last pushed price. This is a push,
            // so the sync direction gates it like the rest.
            if (!$may_push) {
                $details[] = 'Price sync skipped: sync direction is eBay -> Woo';
            } else {
                try {
                    $pr = self::sync_listing_prices(false, self::PRICE_SYNC_PER_RUN);
                    $skip_parts = [];
                    foreach ($pr['skipped'] as $reason => $n) {
                        $skip_parts[] = self::price_skip_label((string)$reason) . " x{$n}";
                    }
                    // Never silent: a run that reprices nothing says why.
                    $details[] = sprintf(
                        'Price sync: %d repriced, %d failed, %d deferred to next run over %d listing(s) off the expected price.%s',
                        $pr['repriced'], $pr['failed'], $pr['deferred'], $pr['candidates'],
                        $skip_parts ? ' Skipped: ' . implode(' | ', $skip_parts) . '.' : ''
                    );
                    foreach ($pr['log'] as $line) {
                        if (strpos($line, 'FAILED ') === 0) {
                            $errors[] = 'Price sync: ' . $line;
                        } elseif (strpos($line, 'BUSY ') === 0) {
                            $warnings[] = 'Price sync deferred: ' . $line;
                            $details[] = 'Price sync deferred: ' . $line;
                        } else {
                            $details[] = 'Price sync: ' . $line;
                        }
                    }
                } catch (\Throwable $e) {
                    $errors[] = 'Price sync crashed: ' . $e->getMessage();
                }

                // 2c. Title realignment. `sync_title` is unchecked by default:
                // this block does nothing until a merchant checks it.
                try {
                    $tr = self::sync_listing_titles(false, self::TITLE_SYNC_PER_RUN);
                    $title_skips = [];
                    foreach ($tr['skipped'] as $reason => $n) {
                        $title_skips[] = self::title_skip_label((string)$reason) . " x{$n}";
                    }
                    $details[] = sprintf(
                        'Title sync: %d retitled, %d failed, %d deferred to next run over %d listing(s) off the expected title.%s',
                        $tr['retitled'], $tr['failed'], $tr['deferred'], $tr['candidates'],
                        $title_skips ? ' Skipped: ' . implode(' | ', $title_skips) . '.' : ''
                    );
                    foreach ($tr['log'] as $line) {
                        if (strpos($line, 'FAILED ') === 0) {
                            $errors[] = 'Title sync: ' . $line;
                        } elseif (strpos($line, 'BUSY ') === 0) {
                            $warnings[] = 'Title sync deferred: ' . $line;
                            $details[] = 'Title sync deferred: ' . $line;
                        } else {
                            $details[] = 'Title sync: ' . $line;
                        }
                    }
                } catch (\Throwable $e) {
                    $errors[] = 'Title sync crashed: ' . $e->getMessage();
                }

                // Per-template push timestamp.
                //
                // `listings.last_sync` cannot show that a template switch is
                // honored: the status pull (inbound read from eBay) rewrites it
                // for every active listing, disabled templates included. This
                // option is written only for templates the AUTOMATIC loop was
                // allowed to process.
                $gates_now = self::sync_gates(true);
                $covered   = $wpdb->get_col("SELECT DISTINCT template_id FROM {$wpdb->prefix}lflister_listings WHERE status = 'Active'") ?: [];
                foreach ($covered as $covered_tpl) {
                    $covered_tpl = (int)$covered_tpl;
                    if ($covered_tpl > 0 && !empty($gates_now[$covered_tpl]['enabled'])) {
                        update_option('lflister_last_push_tpl_' . $covered_tpl, time(), false);
                    }
                }
            }

            // 3. Check low stock (it can end listings, so it is a push). It is
            // a stock push, so "Sync inventory to eBay" off holds it too.
            if ($may_push && LFLISTER_Settings::get('sync_inventory') !== 'Y') {
                $details[] = 'Low stock check skipped: Sync inventory to eBay is off';
            } elseif ($may_push) {
                // An EndItem refused by eBay (disconnected or expired account
                // included) is reported in the run, not only in the PHP log.
                $oos_report = self::check_low_stock();
                foreach ((array)($oos_report['errors'] ?? []) as $line) {
                    $errors[] = 'Low stock: ' . $line;
                }
                if (!empty($oos_report['ended'])) {
                    $details[] = sprintf('Low stock: %d listing(s) ended', (int)$oos_report['ended']);
                }
            }

            // 5. Auto-relist. Its report goes to the `details` column, not to
            // `errors`: an auto-relist with 0 relists is a success, not a
            // failure. It is never silent either: "0 relisted" and "the block
            // did not run" produce two different lines.
            // Relisting is a push. In 'ebay_to_woo' the merchant asked that
            // nothing leaves from here.
            if ($may_push) {
                $details = array_merge($details, self::auto_relist());
            } else {
                $details[] = 'Auto-relist skipped: sync direction is eBay -> Woo';
            }

            // A failure reported by a subsystem (the order import of one
            // account, for example) shows in the status, not only in a text
            // field.
            if (!empty($errors)) {
                $status = self::STATUS_ERROR;
            } elseif (!empty($warnings)) {
                $status = self::STATUS_WARNING;
            } elseif (!$has_accounts) {
                // Nothing to do: no eBay account is connected. This is not a
                // success (nothing was synced) and not a failure either.
                $status = self::STATUS_SKIPPED;
                $details[] = 'Nothing to do: no eBay account is connected yet';
            } else {
                $status = self::STATUS_OK;
            }
        } catch (\Throwable $e) {
            // Catch \Throwable: an \Error (TypeError, undefined method) would
            // escape an \Exception catch and leave the row 'running'.
            $errors[] = $e->getMessage();
            $status = self::STATUS_ERROR;
        }

        $duration_ms = (int)round((microtime(true) - $t0) * 1000);

        $wpdb->update($log_table, [
            'status'          => $status,
            'products_synced' => $products_synced,
            'orders_imported' => $orders_imported,
            'errors'          => implode("\n", $errors),
            // Cap: the auto-relist report has one line per candidate. With
            // thousands of ended listings the TEXT column would overflow
            // silently (MySQL truncation), so truncate here and say so.
            'details'         => self::cap_details($details),
            'finished'        => time(),
            'duration_ms'     => $duration_ms,
        ], ['id' => $log_id]);

        // autoload=false, see lflister_last_status_sync above.
        update_option('lflister_last_cron_run', $started, false);

        // The row is finalized, the shutdown closer has nothing left to do,
        // and the next tick may run.
        $run_state['open'] = false;
        self::release_mutation_lock('cron_sync', $run_lock);

        // The report goes back to the caller. The cron ignores it (it has the
        // log); the screen uses it to show what the merchant's click did.
        return [
            'status'          => (string)$status,
            'products_synced' => (int)$products_synced,
            'orders_imported' => (int)$orders_imported,
            'duration_ms'     => $duration_ms,
            'errors'          => array_values($errors),
            'warnings'        => array_values($warnings),
            'details'         => array_values($details),
            'log_id'          => (int)$log_id,
        ];
    }

    /**
     * Truncate the run report for the `details` column (TEXT = 64 KB).
     * Keeps the leading lines (the summary) and states how many were cut:
     * a silent truncation would make the run look shorter than it was.
     */
    private static function cap_details(array $lines, int $max = 60000): string
    {
        $out = implode("\n", $lines);
        if (strlen($out) <= $max) return $out;
        $kept = [];
        $len  = 0;
        foreach ($lines as $l) {
            if ($len + strlen($l) + 1 > $max - 120) break;
            $kept[] = $l;
            $len += strlen($l) + 1;
        }
        $kept[] = sprintf('... %d more line(s) truncated (details column cap)',
            count($lines) - count($kept));
        return implode("\n", $kept);
    }

    /**
     * Compute the qty to push to eBay for a listing+stock, respecting the
     * template quantity cap.
     */
    public static function cap_qty_by_template(array $listing, array $template, int $real_stock): int
    {
        $cap = $real_stock;
        if (!empty($listing['ebay_quantity_override']) && (int)$listing['ebay_quantity_override'] > 0) {
            $cap = (int)$listing['ebay_quantity_override'];
        } elseif (!empty($template['ebay_quantity_override']) && (int)$template['ebay_quantity_override'] > 0) {
            $cap = (int)$template['ebay_quantity_override'];
        } elseif (($template['qty_mode'] ?? 'auto') === 'fixed') {
            $cap = max(1, (int)($template['qty_fixed'] ?? 1));
        }
        return max(0, min($cap, $real_stock));
    }

    /**
     * Stock changes not yet pushed to eBay.
     *
     * Saving a product pushes nothing immediately: the next sync run catches
     * up. This reader feeds the notice on the product edit screen.
     *
     * A gap between the shop stock and `ebay_quantity` is NOT necessarily a
     * delay: a template can cap the eBay quantity on purpose (stock 100,
     * eBay 1, to sell one unit at a time). The check therefore compares with
     * the EXPECTED quantity from cap_qty_by_template(), the same rule the
     * sync itself applies.
     *
     * @return array<int,array{ebay_item_id:string,site_id:int,current:int,expected:int}>
     */
    public static function pending_stock_push(int $product_id): array
    {
        global $wpdb;

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.ebay_quantity, l.template_id,
                    l.ebay_quantity_override AS listing_override,
                    t.qty_mode, t.qty_fixed, t.ebay_quantity_override AS tpl_override,
                    COALESCE(t.site_id, 0) AS site_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
              WHERE l.product_id = %d AND l.status = 'Active' AND l.ebay_item_id <> ''",
            $product_id
        ), ARRAY_A);

        if (empty($rows)) {
            return [];
        }

        $product = wc_get_product($product_id);
        if (!$product) {
            return [];
        }
        // Unmanaged stock means unlimited: only availability matters, not
        // quantity. Same rule as sync_all_inventory, otherwise the notice
        // would report a delay on every product without stock management.
        $eff = LFLISTER_Export::effective_stock($product);

        $pending = [];
        foreach ($rows as $r) {
            // A multi-variation listing is judged on what its push sends, one
            // quantity per SKU, before the parent's own stock is read, as in
            // sync_all_inventory.
            $var_state = self::variation_push_state($product_id, (int)$r['template_id'], (int)$r['id'], (string)$r['ebay_item_id']);
            if ($var_state !== null) {
                $expected = $var_state['total'];
                if ($expected === (int)$r['ebay_quantity']
                    && self::variation_signature_matches($product_id, (int)$r['id'], $var_state['signature'])) {
                    continue;
                }
            } else {
                if ($eff === null) {
                    continue;
                }
                $expected = self::cap_qty_by_template(
                    ['ebay_quantity_override' => $r['listing_override']],
                    [
                        'qty_mode'               => $r['qty_mode'],
                        'qty_fixed'              => $r['qty_fixed'],
                        'ebay_quantity_override' => $r['tpl_override'],
                    ],
                    (int)$eff
                );
                if ($expected === (int)$r['ebay_quantity']) {
                    continue;
                }
            }
            $pending[] = [
                'ebay_item_id' => (string)$r['ebay_item_id'],
                'site_id'      => (int)$r['site_id'],
                'current'      => (int)$r['ebay_quantity'],
                'expected'     => $expected,
            ];
        }
        return $pending;
    }

    /** Maximum number of listings of removed products ended per cron run. */
    const REMOVED_PRODUCT_ENDS_PER_RUN = 50;

    /**
     * End the Active listings whose product left the shop: deleted, or in
     * the trash. The delete and trash hooks end them at once; when eBay
     * refuses (10007 "System error", a busy account), the row stays Active
     * and this pass is the one that asks again. The stock push cannot: it
     * walks products, and a deleted product has none left to read. A
     * listing eBay closed in the meantime answers 1047, which
     * LFLISTER_Export::end_listing_by_id() reads as ended.
     *
     * @return array{candidates:int,ended:int,failed:int,deferred:int,errors:string[],warnings:string[]}
     */
    public static function end_listings_of_removed_products(int $limit = self::REMOVED_PRODUCT_ENDS_PER_RUN): array
    {
        global $wpdb;
        $report = ['candidates' => 0, 'ended' => 0, 'failed' => 0, 'deferred' => 0, 'errors' => [], 'warnings' => []];
        $rows = $wpdb->get_results(
            "SELECT l.id, l.ebay_item_id, l.product_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->posts} p ON p.ID = l.product_id
              WHERE l.status = 'Active' AND l.ebay_item_id <> '' AND l.product_id > 0
                AND (p.ID IS NULL OR p.post_status = 'trash')
              ORDER BY l.id",
            ARRAY_A
        ) ?: [];
        $report['candidates'] = count($rows);
        foreach ($rows as $row) {
            if ($report['ended'] + $report['failed'] >= max(0, $limit)) {
                $report['deferred']++;
                continue;
            }
            $result = LFLISTER_Export::end_listing_by_id((int)$row['id']);
            if (!empty($result['ok'])) {
                $report['ended']++;
                continue;
            }
            $line = sprintf(
                'Item %s (listing #%d, product #%d left the shop): %s',
                (string)$row['ebay_item_id'],
                (int)$row['id'],
                (int)$row['product_id'],
                implode('; ', (array)($result['errors'] ?? [])) ?: 'eBay did not confirm the end.'
            );
            if ((string)($result['code'] ?? '') === 'mutation_busy') {
                $report['deferred']++;
                $report['warnings'][] = $line;
                continue;
            }
            $report['failed']++;
            $report['errors'][] = $line;
        }
        return $report;
    }

    /**
     * Sync all active listings' quantities from WC to eBay.
     *
     * @param array|null $report What the template switches held back, so the
     *                           cron log names it instead of a bare 0.
     *                           ['blocked' => [ 'tplId|reason' => n ], 'total' => n]
     */
    public static function sync_all_inventory(?array &$report = null): int
    {
        // Capability guard: every mutation checks current_user_can().
        $allowed = current_user_can('manage_lflister')
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI);
        if (!$allowed) {
            throw new \RuntimeException(esc_html('Permission denied: manage_lflister required.'));
        }
        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');
        // JOIN the template for its quantity cap: the raw WC quantity must
        // not override qty_fixed.
        $listings = $wpdb->get_results(
            "SELECT l.id, l.product_id, l.template_id, l.ebay_item_id, l.ebay_quantity,
                    l.ebay_quantity_override AS listing_override,
                    t.qty_mode, t.qty_fixed, t.ebay_quantity_override AS tpl_override,
                    COALESCE(t.account_id, 0) AS account_id, t.site_id AS tpl_site_id
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
             WHERE l.status = 'Active'",
            ARRAY_A
        );

        $synced = 0;
        $report = ['blocked' => [], 'busy' => 0, 'busy_listing_ids' => [], 'failed' => 0, 'warnings' => [], 'errors' => [], 'total' => count($listings)];
        foreach ($listings as $listing) {
            // The right to push is decided per LISTING: the template carries
            // the switch, and a product can be published by several templates.
            $gate_reason = self::sync_skip_reason((int)$listing['template_id'], 'stock');
            if ($gate_reason !== '') {
                $gate_key = (int)$listing['template_id'] . '|' . $gate_reason;
                $report['blocked'][$gate_key] = ($report['blocked'][$gate_key] ?? 0) + 1;
                continue;
            }
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;
            // A multi-variation listing is judged on what its push sends, one
            // quantity per SKU, before the parent's own stock is read: a
            // variable parent that does not manage stock would otherwise skip
            // it, and a redistribution across sizes with the same total would
            // never be pushed.
            $var_state = self::variation_push_state(
                (int)$listing['product_id'],
                (int)$listing['template_id'],
                (int)$listing['id'],
                (string)$listing['ebay_item_id']
            );
            if ($var_state !== null) {
                $qty_to_push = $var_state['total'];
                $in_sync = (int)$listing['ebay_quantity'] === $qty_to_push
                    && self::variation_signature_matches((int)$listing['product_id'], (int)$listing['id'], $var_state['signature']);
            } else {
                // Never read get_stock_quantity() ?? 0: a product that does not
                // manage stock returns null, and quantity 0 ends the listing.
                //
                // Unmanaged stock means unlimited: only is_in_stock() matters.
                // Available product: leave eBay alone. Unavailable product: 0,
                // which ends the listing, as intended.
                $eff = LFLISTER_Export::effective_stock($product);
                if ($eff === null) {
                    if ($product->is_in_stock()) continue;
                    $eff = 0;
                }
                $wc_qty = (int)$eff;
                $tpl = [
                    'qty_mode' => $listing['qty_mode'],
                    'qty_fixed' => $listing['qty_fixed'],
                    'ebay_quantity_override' => $listing['tpl_override'],
                ];
                $listing_row = ['ebay_quantity_override' => $listing['listing_override']];
                $qty_to_push = self::cap_qty_by_template($listing_row, $tpl, $wc_qty);
                $in_sync = (int)$listing['ebay_quantity'] === $qty_to_push;
            }
            if (!$in_sync) {
                $res = self::push_qty([
                    'listing_id'   => (int)$listing['id'],
                    'ebay_item_id' => $listing['ebay_item_id'],
                    'product_id'   => (int)$listing['product_id'],
                    'template_id'  => (int)$listing['template_id'],
                    'account_id'   => (int)($listing['account_id'] ?? 0),
                    'site_id'      => isset($listing['tpl_site_id']) ? (int)$listing['tpl_site_id'] : null,
                ], $qty_to_push);
                // action='ended': end_products already set status='Ended' and
                // last_sync. Do NOT write ebay_quantity=$qty_to_push as if the
                // listing were still live; align the mirror with reality
                // (0 available, listing closed).
                if ($res['action'] === 'ended') {
                    $wpdb->update($tbl_l, ['ebay_quantity' => 0], ['id' => (int)$listing['id']]);
                    $synced++;
                } elseif ($res['ok']) {
                    $wpdb->update($tbl_l, [
                        // What reached eBay: the sum of the SKUs for a
                        // multi-variation listing.
                        'ebay_quantity' => (int)($res['quantity'] ?? $qty_to_push),
                        'last_sync'     => time(),
                    ], [
                        'id' => (int)$listing['id'],
                        'ebay_item_id' => (string)$listing['ebay_item_id'],
                    ]);
                    if ($var_state !== null) {
                        self::remember_variation_signature((int)$listing['product_id'], (int)$listing['id'], $var_state['signature']);
                    }
                    $synced++;
                } elseif ($res['action'] === 'busy') {
                    $report['busy']++;
                    $report['busy_listing_ids'][] = (int)$listing['id'];
                    $report['warnings'][] = sprintf(
                        'Item %s: %s',
                        (string)$listing['ebay_item_id'],
                        (string)$res['error']
                    );
                } else {
                    $report['failed']++;
                    $report['errors'][] = sprintf(
                        'Item %s: %s',
                        (string)$listing['ebay_item_id'],
                        (string)($res['error'] ?: 'Inventory update failed.')
                    );
                }
            }
        }

        return $synced;
    }

    /**
     * Safe options exposed to the manual sync dialog.
     * No token is sent to the browser and no eBay API is called.
     */
    public static function manual_sync_options(): array
    {
        if (!current_user_can('manage_woocommerce')) {
            throw new \RuntimeException(esc_html__('Permission denied.', 'lafactory-lister-for-ebay'));
        }

        global $wpdb;
        $accounts = [];
        foreach (LFLISTER_OAuth::get_accounts() as $account) {
            $account_id = (int)($account['account_id'] ?? 0);
            if ($account_id <= 0) {
                continue;
            }
            $label = trim((string)($account['seller_id'] ?? ''));
            if ($label === '') {
                $label = trim((string)($account['label'] ?? ''));
            }
            if ($label === '') {
                $label = '#' . $account_id;
            }
            $mode = strtoupper((string)($account['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P';
            $accounts[] = [
                'account_id' => $account_id,
                'label'      => $label,
                'mode'       => $mode,
                'is_default' => (string)($account['is_default'] ?? 'N') === 'Y',
            ];
        }

        $rows = $wpdb->get_results(
            "SELECT l.product_id, t.account_id, COUNT(l.id) AS listings
               FROM {$wpdb->prefix}lflister_listings l
               INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE l.status = 'Active'
                AND l.ebay_item_id > 0
                AND t.account_id > 0
              GROUP BY t.account_id, l.product_id
              ORDER BY t.account_id ASC, l.product_id ASC",
            ARRAY_A
        ) ?: [];

        $products = [];
        foreach ($rows as $row) {
            $product_id = (int)($row['product_id'] ?? 0);
            $product = $product_id > 0 ? wc_get_product($product_id) : null;
            if (!$product) {
                continue;
            }
            $stock = LFLISTER_Export::effective_stock($product);
            $products[] = [
                'account_id' => (int)$row['account_id'],
                'product_id' => $product_id,
                'title'      => (string)$product->get_name(),
                'sku'        => (string)$product->get_sku(),
                'quantity'   => $stock === null ? null : (int)$stock,
                'listings'   => (int)$row['listings'],
            ];
        }

        $default_id = 0;
        foreach ($accounts as $account) {
            if ($account['is_default']) {
                $default_id = (int)$account['account_id'];
                break;
            }
        }
        if ($default_id <= 0 && !empty($accounts)) {
            $default_id = (int)$accounts[0]['account_id'];
        }

        return [
            'accounts'           => $accounts,
            'products'           => $products,
            'default_account_id' => $default_id,
        ];
    }

    // =====================================================================
    // PRICE SYNC - the eBay price follows the EXPECTED price, not the last push
    // =====================================================================
    //
    // A changed template markup must reach listings already published,
    // otherwise a merchant who lowers a margin keeps overpriced listings
    // while every sync reports OK.
    //
    // The expected price is computed on the row's ACTUAL marketplace, never
    // on the template's: eBay can serve a listing on another site and in
    // another currency than the template states, and judging it on the
    // template would push a price in the wrong currency.

    /** Difference below which two prices are equal (rounding noise). */
    const PRICE_EPSILON = 0.005;

    /** Maximum number of listings repriced per cron run. */
    const PRICE_SYNC_PER_RUN = 10;

    /**
     * Maximum number of listings RETITLED per cron run. One ReviseItem per
     * listing (titles have no batch call), so lower than the price cap:
     * renaming a shop product must not trigger dozens of Trading calls in
     * one tick.
     */
    const TITLE_SYNC_PER_RUN = 5;

    // =========================================================================
    // THE FOUR SYNC SWITCHES OF A TEMPLATE
    // =========================================================================
    //
    // sync_enabled (master), sync_price, sync_stock, sync_title.
    //
    // They govern the AUTOMATIC sync, in the Woo -> eBay direction: the cron
    // and the stock hooks.
    // They do NOT govern explicit merchant actions (Publish, Revise, Sync
    // buttons). Those calls pass `$trigger = 'manual'`.
    // They do NOT govern the inbound read from eBay
    // (`sync_listing_statuses`). That is not a transfer from Woo, it is the
    // mirror; turning it off would keep an ended listing displayed as Active
    // forever and starve auto-relist of candidates.
    // `listings.last_sync` therefore still moves for a disabled template;
    // the per-template push timestamp is the option `lflister_last_push_tpl_<id>`.

    /**
     * State of the four switches, for every template, in one query.
     *
     * @param bool $reload true after a template save within the same request
     */
    public static function sync_gates(bool $reload = false): array
    {
        static $gates = null;
        if ($gates !== null && !$reload) {
            return $gates;
        }

        global $wpdb;
        $gates = [];
        $rows  = $wpdb->get_results(
            "SELECT template_id, name, sync_enabled, sync_price, sync_stock, sync_title FROM {$wpdb->prefix}lflister_templates",
            ARRAY_A
        ) ?: [];
        foreach ($rows as $row) {
            // Defaults match the schema and the checkboxes: price/stock on
            // unless explicitly N, title off unless Y.
            $on = (($row['sync_enabled'] ?? 'Y') !== 'N');
            $gates[(int)$row['template_id']] = [
                'template_id' => (int)$row['template_id'],
                'name'        => (string)$row['name'],
                'enabled'     => $on,
                'price'       => $on && (($row['sync_price'] ?? 'Y') !== 'N'),
                'stock'       => $on && (($row['sync_stock'] ?? 'Y') !== 'N'),
                'title'       => $on && (($row['sync_title'] ?? 'N') === 'Y'),
            ];
        }

        return $gates;
    }

    /**
     * Why the automatic sync may not push this channel.
     *
     * @param int    $template_id 0 = orphan listing, no rule to apply
     * @param string $channel     'price' | 'stock' | 'title'
     * @return string '' = allowed, otherwise 'sync_disabled' | 'sync_<channel>_off'
     */
    public static function sync_skip_reason(int $template_id, string $channel): string
    {
        if ($template_id <= 0) {
            return '';
        }
        $gates = self::sync_gates();
        if (!isset($gates[$template_id])) {
            return '';
        }
        if (!$gates[$template_id]['enabled']) {
            return 'sync_disabled';
        }
        return empty($gates[$template_id][$channel]) ? 'sync_' . $channel . '_off' : '';
    }

    /** Boolean shortcut over sync_skip_reason(), the single decision point. */
    public static function sync_allows(int $template_id, string $channel): bool
    {
        return self::sync_skip_reason($template_id, $channel) === '';
    }

    /** Display name of a template, for sync logs. */
    public static function sync_gate_template_name(int $template_id): string
    {
        $gates = self::sync_gates();
        return isset($gates[$template_id])
            ? sprintf('#%d %s', $template_id, $gates[$template_id]['name'])
            : sprintf('#%d', $template_id);
    }

    /**
     * Price state of every Active listing: what eBay holds, what it should
     * hold, and, when they differ, whether we may change it. READ ONLY: no
     * eBay call, no write.
     *
     * @param array $filter ['template_id'=>int, 'listing_ids'=>int[],
     *                       'drifted_only'=>bool]
     */
    public static function price_drift_rows(array $filter = []): array
    {
        global $wpdb;
        $tpl_filter = !empty($filter['template_id']) ? (int)$filter['template_id'] : 0;
        $ids        = !empty($filter['listing_ids']) ? array_map('intval', (array)$filter['listing_ids']) : [];
        $use_ids    = $ids ? 1 : 0;
        if (!$ids) {
            $ids = [0];
        }
        $args = array_merge([$tpl_filter, $tpl_filter, $use_ids], $ids);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id,
                    l.ebay_price, l.currency, l.site_id AS listing_site_id,
                    t.name AS template_name, t.site_id AS tpl_site_id,
                    t.price_markup_type, t.price_markup_value, t.price_rounding,
                    t.sync_price, COALESCE(t.account_id, 0) AS account_id
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = 'Active' AND l.ebay_item_id > 0
               AND (%d = 0 OR l.template_id = %d)
               AND (%d = 0 OR l.id IN (" . implode(',', array_fill(0, count($ids), '%d')) . "))
             ORDER BY l.template_id, l.id",
            $args
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $product = wc_get_product((int)$row['product_id']);
            // get_price() is the EFFECTIVE price (sale included): what the
            // customer pays in the shop, hence the base of the rule.
            $row['store_price'] = $product ? (float)$product->get_price() : 0.0;
            $row['product_name'] = $product ? $product->get_name() : '';

            $site_id  = LFLISTER_Pricing::listing_site_id($row);
            $expected = LFLISTER_Pricing::expected_listing_price($row);
            $actual   = (float)$row['ebay_price'];
            $delta    = round($expected - $actual, 2);

            $row['site_id']       = $site_id;
            $row['site_currency'] = $site_id === null ? '' : LFLISTER_Settings::site_currency($site_id);
            $row['expected']      = $expected;
            $row['actual']        = $actual;
            $row['delta']         = $delta;
            $row['drifted']       = ($expected > 0 && abs($delta) > self::PRICE_EPSILON);

            // An OBSERVED gap and a CORRECTABLE gap are different things:
            // the first is shown even when the second is not allowed, so the
            // merchant sees what the sync refuses to touch.
            $reason = '';
            if (!$product) {
                $reason = 'no_product';
            } elseif ($site_id === null) {
                $reason = 'unknown_marketplace';
            } elseif (empty($row['template_id'])) {
                $reason = 'no_template';
            } elseif (empty($filter['manual'])
                && ($gate = self::sync_skip_reason((int)$row['template_id'], 'price')) !== '') {
                // Same decision point as stock and title, so the master
                // switch applies too.
                $reason = $gate;
            } elseif ((float)$row['store_price'] <= 0) {
                $reason = 'no_shop_price';
            } elseif ($expected <= 0) {
                $reason = 'expected_zero';
            } elseif ($actual <= 0) {
                $reason = 'no_ebay_price';
            }
            $row['skip_reason'] = $reason;
            $row['eligible']    = ($reason === '' && $row['drifted']);

            if (!empty($filter['drifted_only']) && !$row['drifted']) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /**
     * The next $limit rows of a capped run, round robin: from the first id
     * after the one the previous run stopped at, wrapping around. Taking the
     * first rows every time let listings that fail on every run fill the cap
     * forever while the others were deferred for good.
     *
     * @param array<int,array> $rows rows carrying an `id`
     */
    private static function take_round_robin(array $rows, int $limit, string $cursor_option): array
    {
        $cursor = (int)get_option($cursor_option, 0);
        usort($rows, static function (array $a, array $b) use ($cursor): int {
            return [(int)$a['id'] <= $cursor, (int)$a['id']] <=> [(int)$b['id'] <= $cursor, (int)$b['id']];
        });
        $taken = array_slice($rows, 0, $limit);
        if ($taken) {
            update_option($cursor_option, (int)$taken[count($taken) - 1]['id'], false);
        }
        return $taken;
    }

    /** Readable label for a skip reason. */
    public static function price_skip_label(string $reason): string
    {
        $map = [
            'no_product'          => 'skipped: the WooCommerce product no longer exists',
            'unknown_marketplace' => 'skipped: marketplace unknown, the target currency cannot be derived',
            'no_template'         => 'skipped: orphan listing, no template carries the markup rule',
            // Reasons from the four template sync switches.
            'sync_disabled'       => 'skipped: automatic sync is off for this template',
            'sync_price_off'      => 'skipped: the template has price sync turned off',
            'sync_stock_off'      => 'skipped: the template has quantity sync turned off',
            'sync_title_off'      => 'skipped: the template has title sync turned off',
            'no_shop_price'       => 'skipped: the shop price is 0',
            'expected_zero'       => 'skipped: the expected price computes to 0',
            'no_ebay_price'       => 'skipped: no known eBay price to compare against',
            // Last guard before the write.
            'already_at_expected_price' => 'skipped: eBay already carries this price, no call sent',
        ];
        return $map[$reason] ?? $reason;
    }

    /**
     * Realign the price of listings that drifted.
     *
     * @param bool  $dry_run true = return the plan without calling eBay
     * @param int   $limit   0 = no cap
     * @return array ['candidates','repriced','failed','deferred','skipped','plan','log']
     */
    public static function sync_listing_prices(bool $dry_run = true, int $limit = 0, array $filter = []): array
    {
        $allowed = current_user_can('manage_lflister')
            || current_user_can('manage_woocommerce')
            || current_user_can('lflister_sync_listings')
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI);
        if (!$allowed) {
            throw new \RuntimeException(esc_html('Permission denied: manage_lflister required.'));
        }

        global $wpdb;
        $report = [
            'candidates' => 0, 'repriced' => 0, 'failed' => 0, 'deferred' => 0,
            'busy'       => 0, 'busy_ids' => [],
            'skipped'    => [], 'plan' => [], 'log' => [], 'changed_ids' => [],
            'failed_ids' => [],
        ];

        $rows = self::price_drift_rows($filter + ['drifted_only' => true]);
        $report['candidates'] = count($rows);

        $todo = [];
        foreach ($rows as $row) {
            if ($row['skip_reason'] !== '') {
                $r = $row['skip_reason'];
                $report['skipped'][$r] = ($report['skipped'][$r] ?? 0) + 1;
                continue;
            }
            $todo[] = $row;
        }

        // Overflow is DEFERRED and reported, never skipped silently: a
        // silent truncation reads as "everything is covered".
        if ($limit > 0 && count($todo) > $limit) {
            $report['deferred'] = count($todo) - $limit;
            $todo = self::take_round_robin($todo, $limit, 'lflister_price_sync_cursor');
        }

        foreach ($todo as $row) {
            $report['plan'][] = [
                'id'           => (int)$row['id'],
                'ebay_item_id' => (string)$row['ebay_item_id'],
                'product_id'   => (int)$row['product_id'],
                'product_name' => (string)$row['product_name'],
                'currency'     => (string)$row['site_currency'],
                // Strings: PHP serializes floats with 17 significant digits,
                // and "from: 19.989999999999998" is unreadable in a plan that
                // is reviewed BEFORE allowing an eBay write.
                'from'         => number_format((float)$row['actual'], 2, '.', ''),
                'to'           => number_format((float)$row['expected'], 2, '.', ''),
            ];
        }

        if ($dry_run || empty($todo)) {
            return $report;
        }

        $tbl_l = LFLISTER_DB::table('listings');
        foreach ($todo as $row) {
            $item_id = (string)$row['ebay_item_id'];
            $price   = round((float)$row['expected'], 2);

            // Re-sending a price eBay already carries changes nothing: eBay
            // answers "revision is redundant" (21917092) and still counts the
            // call against the seller's daily quota.
            //
            // The selection above keeps only drifted rows, so this test should
            // never trigger. It stays as the last guard right before the write,
            // in case an upstream filter is loosened.
            if (abs((float)$row['actual'] - $price) < 0.005) {
                $report['skipped']['already_at_expected_price']
                    = ($report['skipped']['already_at_expected_price'] ?? 0) + 1;
                \LFLister\Api\ApiClient::debugLog(sprintf(
                    'price sync item=%s : eBay already carries %.2f, no ReviseInventoryStatus sent',
                    $item_id, $price
                ));
                continue;
            }

            try {
                // No fallback to the default account: writing to the wrong
                // seller is worse than writing nothing. A template left on
                // "Default account" goes to the single connected account, as
                // the stock push does.
                $account_id = \LFLISTER_OAuth::listing_account_id((int)$row['account_id']);
                if ($account_id <= 0) {
                    throw new \RuntimeException(esc_html('no exact eBay account for this listing'));
                }
                if (self::claim_mutation_lock('account:' . $account_id) === null) {
                    $report['busy']++;
                    $report['busy_ids'][] = (int)$row['id'];
                    $report['log'][] = sprintf('BUSY item=%s: another mutation owns account #%d', $item_id, $account_id);
                    continue;
                }
                $client = \LFLister\Api\ApiClient::fromAccount(
                    $account_id, null, (int)$row['site_id']
                );
                // One price per variation SKU when the listing holds
                // variations, four per call, as eBay allows.
                $variation_prices = self::variation_prices(
                    (int)$row['product_id'],
                    (int)($row['template_id'] ?? 0),
                    (string)($row['currency'] ?? '')
                );
                if ($variation_prices !== null) {
                    // A variation without a price has no eBay price: a
                    // StartPrice of 0.00 makes eBay refuse its whole chunk.
                    $variation_prices = array_values(array_filter($variation_prices, static function (array $price_row): bool {
                        return (float)$price_row['price'] > 0;
                    }));
                    foreach (array_chunk($variation_prices, 4) as $price_chunk) {
                        $price_statuses = [];
                        foreach ($price_chunk as $price_row) {
                            $price_statuses[] = [
                                'ItemID'     => $item_id,
                                'SKU'        => (string)$price_row['sku'],
                                'StartPrice' => number_format((float)$price_row['price'], 2, '.', ''),
                            ];
                        }
                        $client->request('ReviseInventoryStatus', ['InventoryStatus' => $price_statuses]);
                    }
                    self::remember_variation_price_signature(
                        (int)$row['product_id'],
                        (int)$row['id'],
                        $item_id,
                        self::variation_price_signature($variation_prices)
                    );
                } else {
                    $client->request('ReviseInventoryStatus', [
                        'InventoryStatus' => [
                            'ItemID'     => $item_id,
                            'StartPrice' => number_format($price, 2, '.', ''),
                        ],
                    ]);
                }
                // The local mirror changes only after eBay confirms.
                $updated = $wpdb->update($tbl_l, [
                    'ebay_price' => $price,
                    'last_sync'  => time(),
                ], ['id' => (int)$row['id']]);
                if ($updated === false) {
                    throw new \RuntimeException(esc_html('eBay accepted the price, but the local mirror update failed.'));
                }
                $report['repriced']++;
                $report['changed_ids'][] = (int)$row['id'];
                $report['log'][] = sprintf(
                    'REPRICED item=%s product=%d %s %.2f -> %.2f (shop %.2f, %s)',
                    $item_id, (int)$row['product_id'], (string)$row['site_currency'],
                    (float)$row['actual'], $price, (float)$row['store_price'],
                    (string)$row['template_name']
                );
            } catch (\Throwable $e) {
                $report['failed']++;
                $report['failed_ids'][] = (int)$row['id'];
                $report['log'][] = sprintf(
                    'FAILED item=%s product=%d %.2f -> %.2f : %s',
                    $item_id, (int)$row['product_id'],
                    (float)$row['actual'], $price, $e->getMessage()
                );
                lflister_log(sprintf(
                    '[LaFactory Lister WC][price-sync] item=%s reprice %.2f -> %.2f refused: %s',
                    $item_id, (float)$row['actual'], $price, $e->getMessage()
                ));
            }
        }

        return $report;
    }

    // =========================================================================
    // TITLE SYNC
    // =========================================================================
    //
    // The cron pushes quantity and price; titles are pushed only when
    // `sync_title` is checked on the template.
    //
    // The checkbox is off by default (schema: sync_title DEFAULT 'N'), so
    // nothing is sent until a merchant opts in: no mass revision arms itself.

    /**
     * Title state of every Active listing: what eBay shows, what the template
     * expects, and, when they differ, whether we may change it. READ ONLY, no
     * eBay call.
     */
    public static function title_drift_rows(array $filter = []): array
    {
        global $wpdb;
        $tpl_filter = !empty($filter['template_id']) ? (int)$filter['template_id'] : 0;
        $ids        = !empty($filter['listing_ids']) ? array_map('intval', (array)$filter['listing_ids']) : [];
        $use_ids    = $ids ? 1 : 0;
        if (!$ids) {
            $ids = [0];
        }
        $args = array_merge([$tpl_filter, $tpl_filter, $use_ids], $ids);

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id,
                    l.title AS ebay_title, l.site_id AS listing_site_id,
                    t.name AS template_name, t.site_id AS tpl_site_id,
                    t.title_prefix, t.title_suffix, COALESCE(t.account_id, 0) AS account_id
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = 'Active' AND l.ebay_item_id > 0
               AND (%d = 0 OR l.template_id = %d)
               AND (%d = 0 OR l.id IN (" . implode(',', array_fill(0, count($ids), '%d')) . "))
             ORDER BY l.template_id, l.id",
            $args
        ), ARRAY_A) ?: [];

        $out = [];
        foreach ($rows as $row) {
            $product = wc_get_product((int)$row['product_id']);
            // The SAME builder as publish and revise: two definitions of the
            // right title would make the sync correct a gap it invented itself.
            $expected = $product
                ? LFLISTER_Export::build_title(
                    ['product' => $product->get_name()],
                    ['title_prefix' => $row['title_prefix'] ?? '', 'title_suffix' => $row['title_suffix'] ?? '']
                )
                : '';
            $actual = trim((string)($row['ebay_title'] ?? ''));

            $row['product_name'] = $product ? $product->get_name() : '';
            $row['site_id']      = LFLISTER_Pricing::listing_site_id($row);
            $row['expected']     = $expected;
            $row['actual']       = $actual;
            $row['drifted']      = ($expected !== '' && $actual !== '' && $expected !== $actual);

            $reason = '';
            if (!$product) {
                $reason = 'no_product';
            } elseif ($row['site_id'] === null) {
                $reason = 'unknown_marketplace';
            } elseif (empty($row['template_id'])) {
                $reason = 'no_template';
            } elseif (empty($filter['manual'])
                && ($gate = self::sync_skip_reason((int)$row['template_id'], 'title')) !== '') {
                $reason = $gate;
            } elseif (LFLISTER_OAuth::listing_account_id((int)$row['account_id']) <= 0) {
                $reason = 'template_without_account';
            } elseif ($expected === '') {
                $reason = 'expected_empty';
            } elseif ($actual === '') {
                // The mirror has no title yet, so there is nothing to compare.
                // The next status pull, which reads the ActiveList, fills it.
                $reason = 'no_ebay_title';
            }
            $row['skip_reason'] = $reason;
            $row['eligible']    = ($reason === '' && $row['drifted']);

            if (!empty($filter['drifted_only']) && !$row['drifted']) {
                continue;
            }
            $out[] = $row;
        }

        return $out;
    }

    /** Readable label for a title skip reason. */
    public static function title_skip_label(string $reason): string
    {
        $map = [
            'template_without_account' => 'skipped: the template carries no eBay account',
            'expected_empty'           => 'skipped: the shop product has no name to push',
            'no_ebay_title'            => 'skipped: no known eBay title to compare against',
        ];
        // Reasons shared by the three channels already have a label: one
        // vocabulary for the whole sync.
        return $map[$reason] ?? self::price_skip_label($reason);
    }

    /**
     * Revise one explicit eBay listing title and update the mirror only after
     * eBay acknowledges the exact account/item mutation.
     */
    public static function revise_listing_title(int $listing_id, string $title): array
    {
        self::assert_sync_context();
        $title = mb_substr(trim(wp_strip_all_tags($title)), 0, 80);
        if ($listing_id <= 0 || $title === '') {
            return [
                'ok' => false,
                'code' => 'invalid_request',
                'http_status' => 422,
                'error' => __('A listing and a non-empty title are required.', 'lafactory-lister-for-ebay'),
            ];
        }

        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.status, l.title, COALESCE(NULLIF(l.site_id, 0), t.site_id, 0) AS site_id, COALESCE(t.account_id, 0) AS account_id FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id WHERE l.id = %d",
            $listing_id
        ), ARRAY_A);
        if (!$row || trim((string)$row['ebay_item_id']) === '') {
            return [
                'ok' => false,
                'code' => 'selection_conflict',
                'http_status' => 409,
                'error' => __('The selected listing no longer exists or has no eBay ItemID.', 'lafactory-lister-for-ebay'),
            ];
        }
        if (strcasecmp((string)$row['status'], 'Active') !== 0) {
            return [
                'ok' => false,
                'code' => 'domain_conflict',
                'http_status' => 409,
                'error' => __('Only an active eBay listing can be retitled.', 'lafactory-lister-for-ebay'),
            ];
        }
        if (hash_equals((string)$row['title'], $title)) {
            return [
                'ok' => true,
                'code' => 'noop',
                'listing_id' => $listing_id,
                'title' => $title,
                'remote_updated' => false,
                'local_updated' => false,
                'message' => __('The listing already has this title.', 'lafactory-lister-for-ebay'),
            ];
        }

        $item_id = (string)$row['ebay_item_id'];
        $account_id = \LFLISTER_OAuth::listing_account_id((int)$row['account_id']);
        if ($account_id <= 0) {
            return [
                'ok' => false,
                'code' => 'missing_account',
                'http_status' => 422,
                'error' => __('No exact eBay account is linked to this listing.', 'lafactory-lister-for-ebay'),
            ];
        }
        if (self::claim_mutation_lock('account:' . $account_id) === null) {
            return self::mutation_busy_result();
        }

        try {
            $client = \LFLister\Api\ApiClient::fromAccount(
                $account_id,
                null,
                (int)$row['site_id']
            );
            $client->request('ReviseItem', [
                'Item' => [
                    'ItemID' => $item_id,
                    'Title' => $title,
                ],
            ]);
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'code' => 'remote_error',
                'http_status' => LFLISTER_HTTP_UPSTREAM_FAILED,
                'listing_id' => $listing_id,
                'remote_updated' => false,
                'local_updated' => false,
                'error' => $e->getMessage(),
            ];
        }

        $updated = $wpdb->update(
            $tbl_l,
            ['title' => $title, 'last_sync' => time()],
            ['id' => $listing_id, 'ebay_item_id' => $item_id],
            ['%s', '%d'],
            ['%d', '%s']
        );
        if ($updated === false) {
            return [
                'ok' => false,
                'partial' => true,
                'code' => 'local_update_failed',
                'http_status' => 207,
                'listing_id' => $listing_id,
                'title' => $title,
                'remote_updated' => true,
                'local_updated' => false,
                'error' => __('eBay accepted the title, but the local mirror could not be saved.', 'lafactory-lister-for-ebay'),
            ];
        }

        return [
            'ok' => true,
            'code' => 'revised',
            'listing_id' => $listing_id,
            'title' => $title,
            'account_id' => $account_id,
            'ebay_item_id' => $item_id,
            'remote_updated' => true,
            'local_updated' => true,
            'message' => __('The title was confirmed by eBay.', 'lafactory-lister-for-ebay'),
        ];
    }

    /**
     * Realign the title of listings that drifted.
     *
     * One ReviseItem per listing: titles have no batch call in the Trading
     * API, hence a lower per-run cap than for prices.
     */
    public static function sync_listing_titles(bool $dry_run = true, int $limit = 0, array $filter = []): array
    {
        $allowed = current_user_can('manage_lflister')
            || current_user_can('manage_woocommerce')
            || current_user_can('lflister_sync_listings')
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI);
        if (!$allowed) {
            throw new \RuntimeException(esc_html('Permission denied: manage_lflister required.'));
        }

        global $wpdb;
        $report = [
            'candidates' => 0, 'retitled' => 0, 'failed' => 0, 'deferred' => 0,
            'busy'       => 0, 'busy_ids' => [],
            'skipped'    => [], 'plan' => [], 'log' => [], 'changed_ids' => [],
            'failed_ids' => [],
        ];

        $rows = self::title_drift_rows($filter + ['drifted_only' => true]);
        $report['candidates'] = count($rows);

        $todo = [];
        foreach ($rows as $row) {
            if ($row['skip_reason'] !== '') {
                $reason = $row['skip_reason'];
                $report['skipped'][$reason] = ($report['skipped'][$reason] ?? 0) + 1;
                continue;
            }
            $todo[] = $row;
        }

        // Overflow is DEFERRED and reported, never skipped silently.
        if ($limit > 0 && count($todo) > $limit) {
            $report['deferred'] = count($todo) - $limit;
            $todo = self::take_round_robin($todo, $limit, 'lflister_title_sync_cursor');
        }

        foreach ($todo as $row) {
            $report['plan'][] = [
                'id'           => (int)$row['id'],
                'ebay_item_id' => (string)$row['ebay_item_id'],
                'product_id'   => (int)$row['product_id'],
                'template_id'  => (int)$row['template_id'],
                'from'         => (string)$row['actual'],
                'to'           => (string)$row['expected'],
            ];
        }

        if ($dry_run || empty($todo)) {
            return $report;
        }

        $tbl_l = LFLISTER_DB::table('listings');
        foreach ($todo as $row) {
            $item_id = (string)$row['ebay_item_id'];
            $title   = (string)$row['expected'];
            try {
                $account_id = \LFLISTER_OAuth::listing_account_id((int)$row['account_id']);
                if ($account_id <= 0) {
                    throw new \RuntimeException(esc_html('no exact eBay account for this listing'));
                }
                if (self::claim_mutation_lock('account:' . $account_id) === null) {
                    $report['busy']++;
                    $report['busy_ids'][] = (int)$row['id'];
                    $report['log'][] = sprintf('BUSY item=%s: another mutation owns account #%d', $item_id, $account_id);
                    continue;
                }
                $client = \LFLister\Api\ApiClient::fromAccount(
                    $account_id, null, (int)$row['site_id']
                );
                $client->request('ReviseItem', [
                    'Item' => [
                        'ItemID' => $item_id,
                        'Title'  => $title,
                    ],
                ]);
                // The local mirror changes only after eBay confirms. Without
                // this write, the next tick would see the same drift and push
                // the same title forever.
                $updated = $wpdb->update($tbl_l, [
                    'title'     => mb_substr($title, 0, 255),
                    'last_sync' => time(),
                ], ['id' => (int)$row['id']]);
                if ($updated === false) {
                    throw new \RuntimeException(esc_html('eBay accepted the title, but the local mirror update failed.'));
                }
                $report['retitled']++;
                $report['changed_ids'][] = (int)$row['id'];
                $report['log'][] = sprintf(
                    'RETITLED item=%s product=%d "%s" -> "%s" (%s)',
                    $item_id, (int)$row['product_id'], (string)$row['actual'], $title,
                    (string)$row['template_name']
                );
            } catch (\Throwable $e) {
                $report['failed']++;
                $report['failed_ids'][] = (int)$row['id'];
                $report['log'][] = sprintf(
                    'FAILED item=%s product=%d "%s" -> "%s" : %s',
                    $item_id, (int)$row['product_id'], (string)$row['actual'], $title, $e->getMessage()
                );
                lflister_log(sprintf(
                    '[LaFactory Lister WC][title-sync] item=%s retitle refused: %s',
                    $item_id, $e->getMessage()
                ));
            }
        }

        return $report;
    }

    /**
     * Sync a single product's stock to eBay (ReviseInventoryStatus).
     * Applies template cap (qty_fixed / ebay_quantity_override) like AddItem.
     *
     * @param string $trigger 'auto' = cron and stock hooks, subject to the
     *                        template switches. 'manual' = the merchant
     *                        clicked, so the action runs. See the section
     *                        above self::sync_gates().
     */
    public static function sync_product_stock(
        int $product_id,
        int $new_qty,
        string $trigger = 'auto',
        int $scope_account_id = 0,
        array $scope_listing_ids = [],
        ?array &$operation_report = null,
        bool $variation_listings_only = false
    ): bool
    {
        $operation_report = [
            'attempted'          => 0,
            'changed'            => 0,
            'failed'             => 0,
            'busy'               => 0,
            'noop'               => 0,
            'skipped'            => 0,
            'changed_listing_ids' => [],
            'failed_listing_ids'  => [],
            'busy_listing_ids'    => [],
            'noop_listing_ids'    => [],
            'skipped_listing_ids' => [],
            'remote_changed_local_failed_listing_ids' => [],
            'errors'             => [],
        ];
        // Capability guard: every mutation checks current_user_can().
        // A stock change made by WooCommerce itself (checkout, refund, REST)
        // carries no admin capability and must still reach eBay.
        $allowed = current_user_can('manage_lflister')
            || current_user_can('manage_woocommerce')
            || current_user_can('lflister_sync_listings')
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI)
            || doing_action('woocommerce_product_set_stock')
            || doing_action('woocommerce_variation_set_stock')
            || doing_action('woocommerce_product_set_stock_status')
            || doing_action('woocommerce_variation_set_stock_status');
        if (!$allowed) {
            throw new \RuntimeException(esc_html('Permission denied: manage_lflister required.'));
        }
        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');
        $scope_listing_ids = self::strict_positive_ids($scope_listing_ids);
        $use_scope_ids = !empty($scope_listing_ids) ? 1 : 0;
        $scope_ids     = $use_scope_ids ? $scope_listing_ids : [0];
        $scope_account = $scope_account_id > 0 ? $scope_account_id : 0;
        $args = array_merge([$product_id, $scope_account, $scope_account, $use_scope_ids], $scope_ids);
        $listings = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, t.qty_mode, t.qty_fixed,
                       t.ebay_quantity_override AS tpl_override,
                       COALESCE(t.account_id, 0) AS account_id, t.site_id AS tpl_site_id
                  FROM {$wpdb->prefix}lflister_listings l
                  LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
                 WHERE l.product_id = %d AND l.status = 'Active'
                   AND (%d = 0 OR t.account_id = %d)
                   AND (%d = 0 OR l.id IN (" . implode(',', array_fill(0, count($scope_ids), '%d')) . "))",
            ...$args
        ), ARRAY_A);

        if (empty($listings)) return false;

        $synced = false;
        foreach ($listings as $listing) {
            // Second check, deliberately redundant with the filter in
            // sync_all_inventory(). This path also serves the WooCommerce
            // stock hooks (sale, refund, edit), which are NOT the cron:
            // without it, a template with sync_enabled = N would still push
            // its quantity on every order.
            if ($trigger === 'auto'
                && self::sync_skip_reason((int)$listing['template_id'], 'stock') !== ''
            ) {
                $operation_report['skipped']++;
                $operation_report['skipped_listing_ids'][] = (int)$listing['id'];
                continue;
            }
            $tpl = [
                'qty_mode' => $listing['qty_mode'],
                'qty_fixed' => $listing['qty_fixed'],
                'ebay_quantity_override' => $listing['tpl_override'],
            ];
            $qty_to_push = self::cap_qty_by_template($listing, $tpl, $new_qty);
            $qty_before  = (int)($listing['ebay_quantity'] ?? 0);
            // A multi-variation listing compares what its push sends: the
            // sum of its SKUs, and which SKU holds what.
            $var_state = self::variation_push_state($product_id, (int)$listing['template_id'], (int)$listing['id'], (string)$listing['ebay_item_id']);
            $in_sync = $var_state !== null
                ? $qty_before === $var_state['total']
                    && self::variation_signature_matches($product_id, (int)$listing['id'], $var_state['signature'])
                : $qty_before === $qty_to_push;
            if ($var_state !== null) {
                $qty_to_push = $var_state['total'];
            } elseif ($variation_listings_only) {
                // The caller has no quantity for an item-level listing (an
                // unmanaged parent still in stock): it is left as it is.
                $operation_report['noop']++;
                $operation_report['noop_listing_ids'][] = (int)$listing['id'];
                continue;
            }
            // Skip when eBay already has this quantity (Trading call quota).
            if ($in_sync) {
                $operation_report['noop']++;
                $operation_report['noop_listing_ids'][] = (int)$listing['id'];
                continue;
            }
            $listing_account_id = LFLISTER_OAuth::listing_account_id((int)($listing['account_id'] ?? 0));
            if ($listing_account_id <= 0) {
                $operation_report['failed']++;
                $operation_report['failed_listing_ids'][] = (int)$listing['id'];
                $operation_report['errors'][] = sprintf(
                    'Item %s: no exact eBay account is linked to this listing.',
                    (string)$listing['ebay_item_id']
                );
                continue;
            }
            if (self::claim_mutation_lock('account:' . $listing_account_id) === null) {
                $operation_report['busy']++;
                $operation_report['busy_listing_ids'][] = (int)$listing['id'];
                $operation_report['errors'][] = sprintf(
                    'Item %s: another eBay mutation is already running for this account.',
                    (string)$listing['ebay_item_id']
                );
                continue;
            }

            $operation_report['attempted']++;
            $res = self::push_qty([
                'listing_id'   => (int)$listing['id'],
                'ebay_item_id' => $listing['ebay_item_id'],
                'product_id'   => $product_id,
                'template_id'  => (int)$listing['template_id'],
                'account_id'   => $listing_account_id,
                'site_id'      => isset($listing['tpl_site_id']) ? (int)$listing['tpl_site_id'] : null,
            ], $qty_to_push);
            if ($res['ok']) {
                // 'ended' = the listing was ENDED (qty 0 = out of stock,
                // business rule). end_products already wrote status + last_sync.
                $local_where = [
                    'id'           => (int)$listing['id'],
                    'ebay_item_id' => (string)$listing['ebay_item_id'],
                ];
                // A multi-variation push sends one quantity per SKU, so what
                // reached eBay is their sum, not the capped parent total.
                $pushed_qty = (int)($res['quantity'] ?? $qty_to_push);
                if ($res['action'] === 'ended') {
                    $local_updated = $wpdb->update($tbl_l, ['ebay_quantity' => 0], $local_where);
                } else {
                    $local_updated = $wpdb->update($tbl_l, [
                        'ebay_quantity' => $pushed_qty,
                        'last_sync'     => time(),
                    ], $local_where);
                }
                $stored_listing = $wpdb->get_row($wpdb->prepare(
                    "SELECT status, ebay_quantity FROM {$wpdb->prefix}lflister_listings WHERE id = %d AND ebay_item_id = %s",
                    (int)$listing['id'],
                    (string)$listing['ebay_item_id']
                ), ARRAY_A);
                $local_confirmed = $stored_listing
                    && (int)$stored_listing['ebay_quantity'] === ($res['action'] === 'ended' ? 0 : $pushed_qty)
                    && ($res['action'] !== 'ended' || (string)$stored_listing['status'] === 'Ended');
                if ($local_confirmed && $var_state !== null && $res['action'] !== 'ended') {
                    self::remember_variation_signature($product_id, (int)$listing['id'], $var_state['signature']);
                }
                if ($local_updated === false || !$local_confirmed) {
                    $operation_report['failed']++;
                    $operation_report['failed_listing_ids'][] = (int)$listing['id'];
                    $operation_report['remote_changed_local_failed_listing_ids'][] = (int)$listing['id'];
                    $operation_report['errors'][] = sprintf(
                        'Item %s: eBay accepted the quantity, but the local mirror could not be confirmed.',
                        (string)$listing['ebay_item_id']
                    );
                    continue;
                }
                // Trace each stock push to the stock change log.
                if ($qty_before !== $qty_to_push && method_exists('LFLISTER_DB', 'log_stock_change')) {
                    LFLISTER_DB::log_stock_change(
                        $product_id,
                        (string)$listing['ebay_item_id'],
                        $qty_before,
                        $qty_to_push,
                        wp_doing_cron() ? 'cron' : 'manual'
                    );
                }
                $operation_report['changed']++;
                $operation_report['changed_listing_ids'][] = (int)$listing['id'];
                $synced = true;
            } else {
                $operation_report['failed']++;
                $operation_report['failed_listing_ids'][] = (int)$listing['id'];
                $operation_report['errors'][] = sprintf('Item %s: %s',
                    (string)$listing['ebay_item_id'], (string)($res['error'] ?? 'eBay refused the quantity update'));
            }
        }

        return $synced;
    }

    /**
     * Refresh an exact, server-validated listing scope from eBay.
     *
     * This is intentionally GetItem-based. A manual selection must never run a
     * global status pull, touch another account, or infer Ended from a missing
     * pagination row.
     */
    public static function refresh_selected_from_ebay(int $account_id, array $listing_ids): array
    {
        if (!current_user_can('manage_woocommerce') && !current_user_can('lflister_sync_listings')) {
            throw new \RuntimeException(esc_html__('Permission denied.', 'lafactory-lister-for-ebay'));
        }

        global $wpdb;
        $listing_ids = self::strict_positive_ids($listing_ids);
        $report = [
            'attempted'                   => 0,
            'changed'                     => 0,
            'unchanged'                   => 0,
            'failed'                      => 0,
            'ended'                       => 0,
            'active'                      => 0,
            'verified_listing_ids'        => [],
            'verified_active_listing_ids' => [],
            'ended_listing_ids'           => [],
            'failed_listing_ids'          => [],
            'changed_listing_ids'         => [],
            'changed_product_ids'         => [],
            'errors'                      => [],
        ];
        if ($account_id <= 0 || empty($listing_ids)) {
            return $report;
        }

        $account = LFLISTER_OAuth::get_account($account_id);
        if (!$account) {
            throw new \InvalidArgumentException(esc_html__('The selected eBay account no longer exists.', 'lafactory-lister-for-ebay'));
        }
        $mode = strtoupper((string)($account['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P';
        $tbl_l = LFLISTER_DB::table('listings');
        $args = array_merge([$account_id], $listing_ids);
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*, COALESCE(l.site_id, t.site_id, 0) AS resolved_site_id
               FROM {$wpdb->prefix}lflister_listings l
               INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE t.account_id = %d
                AND l.id IN ("
            . implode(',', array_fill(0, count($listing_ids), '%d'))
            . ")
                AND l.ebay_item_id > 0
              ORDER BY l.id ASC",
            ...$args
        ), ARRAY_A) ?: [];
        $by_id = [];
        foreach ($rows as $row) {
            $by_id[(int)$row['id']] = $row;
        }

        foreach ($listing_ids as $listing_id) {
            $report['attempted']++;
            if (!isset($by_id[$listing_id])) {
                $report['failed']++;
                $report['failed_listing_ids'][] = $listing_id;
                $report['errors'][] = sprintf(
                    /* translators: %d: listing ID */
                    __('Listing #%d does not belong to the selected eBay account.', 'lafactory-lister-for-ebay'), (int)$listing_id);
                continue;
            }

            $row = $by_id[$listing_id];
            $item_id = (string)$row['ebay_item_id'];
            $site_id = (int)$row['resolved_site_id'];
            try {
                $client = \LFLister\Api\ApiClient::fromAccount($account_id, null, $site_id);
                $response = $client->requestRaw('GetItem', [
                    'ItemID'      => $item_id,
                    'DetailLevel' => 'ReturnAll',
                    'OutputSelector' => [
                        'ItemID', 'Title', 'StartPrice', 'Quantity',
                        'QuantityAvailable', 'SellingStatus', 'ListingDetails',
                        'Currency',
                    ],
                ]);
                $item = $response->Item ?? null;
                $returned_item_id = trim((string)($item->ItemID ?? ''));
                $remote_status = trim((string)($item->SellingStatus->ListingStatus ?? ''));
                if (!$item || $returned_item_id !== trim($item_id) || $remote_status === '') {
                    throw new \RuntimeException(esc_html('GetItem did not return the exact requested listing and status.'));
                }

                // "Active" long past its end date is ended (LFLISTER_Lineage::is_live).
                $status = LFLISTER_Lineage::item_is_live((string)$item_id, $remote_status, LFLISTER_Export::parse_ebay_time($item->ListingDetails->EndTime ?? null))
                    ? 'Active' : 'Ended';
                $quantity = isset($item->QuantityAvailable)
                    ? (int)$item->QuantityAvailable
                    : max(0, (int)($item->Quantity ?? 0) - (int)($item->SellingStatus->QuantitySold ?? 0));
                $price = (float)($item->SellingStatus->CurrentPrice ?? $item->StartPrice ?? 0);
                $currency = strtoupper((string)(
                    $item->SellingStatus->CurrentPrice['currencyID']
                    ?? $item->StartPrice['currencyID']
                    ?? $item->Currency
                    ?? ''
                ));
                $end_time = LFLISTER_Export::parse_ebay_time($item->ListingDetails->EndTime ?? null);
                if ($status === 'Ended' && $end_time <= 0) {
                    $end_time = time();
                }
                $fields = [
                    'status'        => $status,
                    'ebay_quantity' => $quantity,
                    'last_sync'     => time(),
                ];
                if ($price > 0) {
                    $fields['ebay_price'] = $price;
                }
                if ($currency !== '') {
                    $fields['currency'] = substr($currency, 0, 3);
                }
                $title = trim((string)($item->Title ?? ''));
                if ($title !== '') {
                    $fields['title'] = mb_substr($title, 0, 255);
                }
                if ($end_time > 0) {
                    $fields['listing_end'] = $end_time;
                }
                $view_url = trim((string)($item->ListingDetails->ViewItemURL ?? ''));
                if ($view_url !== '' && LFLISTER_Export::view_url_matches_mode($view_url, $mode)) {
                    $fields['ebay_url'] = substr($view_url, 0, 512);
                }

                $changed = false;
                foreach ($fields as $field => $value) {
                    if ($field !== 'last_sync' && (string)($row[$field] ?? '') !== (string)$value) {
                        $changed = true;
                        break;
                    }
                }
                if ($wpdb->update($tbl_l, $fields, ['id' => $listing_id]) === false) {
                    throw new \RuntimeException(esc_html('Unable to update the local listing mirror.'));
                }
                $report['verified_listing_ids'][] = $listing_id;
                if ($status === 'Active') {
                    $report['verified_active_listing_ids'][] = $listing_id;
                } else {
                    $report['ended_listing_ids'][] = $listing_id;
                }
                $report[$status === 'Active' ? 'active' : 'ended']++;
                if ($changed) {
                    $report['changed']++;
                    $report['changed_listing_ids'][] = $listing_id;
                    $report['changed_product_ids'][] = (int)$row['product_id'];
                } else {
                    $report['unchanged']++;
                }
            } catch (\Throwable $e) {
                $report['failed']++;
                $report['failed_listing_ids'][] = $listing_id;
                $report['errors'][] = sprintf('Item %s: %s', $item_id, $e->getMessage());
            }
        }

        $report['changed_product_ids'] = array_values(array_unique(array_map(
            'intval',
            $report['changed_product_ids']
        )));
        foreach ([
            'verified_listing_ids',
            'verified_active_listing_ids',
            'ended_listing_ids',
            'failed_listing_ids',
            'changed_listing_ids',
        ] as $id_field) {
            $report[$id_field] = array_values(array_unique(array_map(
                'intval',
                $report[$id_field]
            )));
        }
        return $report;
    }

    /**
     * Sync only the confirmed products for one specific account.
     * The scope is recomputed on the server, without trusting the rows the
     * browser displayed.
     */
    public static function manual_sync_selected(
        int $account_id,
        array $product_ids,
        array $restrict_listing_ids = []
    ): array
    {
        if (!current_user_can('manage_woocommerce') && !current_user_can('lflister_sync_listings')) {
            throw new \RuntimeException(esc_html__('Permission denied.', 'lafactory-lister-for-ebay'));
        }

        $product_ids = self::strict_positive_ids($product_ids);
        if ($account_id <= 0 || empty($product_ids)) {
            throw new \InvalidArgumentException(esc_html__('Select an eBay account and at least one product.', 'lafactory-lister-for-ebay'));
        }

        $account = LFLISTER_OAuth::get_account($account_id);
        if (!$account) {
            throw new \InvalidArgumentException(esc_html__('The selected eBay account no longer exists.', 'lafactory-lister-for-ebay'));
        }
        if (empty($account['access_token']) && empty($account['refresh_token'])) {
            throw new \InvalidArgumentException(esc_html__('The selected eBay account is not connected.', 'lafactory-lister-for-ebay'));
        }
        if (self::claim_mutation_lock('account:' . $account_id) === null) {
            throw new LFLISTER_Mutation_Busy_Exception(
                esc_html__('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay'),
                409
            );
        }

        global $wpdb;
        $restrict_listing_ids = self::strict_positive_ids($restrict_listing_ids);
        $use_restrict = !empty($restrict_listing_ids) ? 1 : 0;
        $restrict_ids = $use_restrict ? $restrict_listing_ids : [0];
        $args = array_merge([$account_id], $product_ids, [$use_restrict], $restrict_ids);
        $initial_rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.product_id
               FROM {$wpdb->prefix}lflister_listings l
               INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE t.account_id = %d
                AND l.product_id IN (" . implode(',', array_fill(0, count($product_ids), '%d')) . ")
                AND l.status = 'Active' AND l.ebay_item_id > 0
                AND (%d = 0 OR l.id IN (" . implode(',', array_fill(0, count($restrict_ids), '%d')) . "))
              ORDER BY l.product_id ASC, l.id ASC",
            ...$args
        ), ARRAY_A) ?: [];
        if (empty($initial_rows)) {
            throw new \InvalidArgumentException(esc_html__('No active listing belongs to this account and product selection.', 'lafactory-lister-for-ebay'));
        }

        $initial_listing_to_product = [];
        foreach ($initial_rows as $initial_row) {
            $initial_listing_to_product[(int)$initial_row['id']] = (int)$initial_row['product_id'];
        }
        $found_product_ids = array_values(array_unique(array_values($initial_listing_to_product)));
        sort($found_product_ids, SORT_NUMERIC);
        $expected_product_ids = $product_ids;
        sort($expected_product_ids, SORT_NUMERIC);
        if ($found_product_ids !== $expected_product_ids) {
            throw new LFLISTER_Selection_Conflict_Exception(
                esc_html__('At least one selected product has no active listing in this eBay account. Nothing was synchronized.', 'lafactory-lister-for-ebay'),
                409
            );
        }
        if (!empty($restrict_listing_ids)) {
            $found_listing_ids = array_keys($initial_listing_to_product);
            sort($found_listing_ids, SORT_NUMERIC);
            $expected_listing_ids = $restrict_listing_ids;
            sort($expected_listing_ids, SORT_NUMERIC);
            if ($found_listing_ids !== $expected_listing_ids) {
                throw new LFLISTER_Selection_Conflict_Exception(
                    esc_html__('At least one selected listing is missing, inactive or belongs to another eBay account. Nothing was synchronized.', 'lafactory-lister-for-ebay'),
                    409
                );
            }
        }
        $requested_product_ids = $expected_product_ids;
        $started = time();
        $t0 = microtime(true);
        $pull_report = self::refresh_selected_from_ebay(
            $account_id,
            array_keys($initial_listing_to_product)
        );
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.product_id
               FROM {$wpdb->prefix}lflister_listings l
               INNER JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
              WHERE t.account_id = %d
                AND l.product_id IN (" . implode(',', array_fill(0, count($product_ids), '%d')) . ")
                AND l.status = 'Active' AND l.ebay_item_id > 0
                AND (%d = 0 OR l.id IN (" . implode(',', array_fill(0, count($restrict_ids), '%d')) . "))
              ORDER BY l.product_id ASC, l.id ASC",
            ...$args
        ), ARRAY_A) ?: [];
        $verified_active = array_flip(array_map(
            'intval',
            (array)($pull_report['verified_active_listing_ids'] ?? [])
        ));
        $rows = array_values(array_filter($rows, static function (array $row) use ($verified_active): bool {
            return isset($verified_active[(int)$row['id']]);
        }));
        $scoped = [];
        $listing_to_product = [];
        foreach ($rows as $row) {
            $pid = (int)$row['product_id'];
            $scoped[$pid][] = (int)$row['id'];
            $listing_to_product[(int)$row['id']] = $pid;
        }

        $errors = array_values((array)($pull_report['errors'] ?? []));
        $verified_listing_ids = array_values(array_unique(array_map(
            'intval',
            (array)($pull_report['verified_listing_ids'] ?? [])
        )));
        $verified_product_ids = [];
        foreach ($verified_listing_ids as $verified_listing_id) {
            if (isset($initial_listing_to_product[$verified_listing_id])) {
                $verified_product_ids[] = $initial_listing_to_product[$verified_listing_id];
            }
        }
        $verified_product_ids = array_values(array_unique($verified_product_ids));
        $processed = count($verified_product_ids);
        $failed_listing_ids = array_values(array_unique(array_map(
            'intval',
            (array)($pull_report['failed_listing_ids'] ?? [])
        )));
        $changed_products = array_fill_keys(
            array_map('intval', (array)($pull_report['changed_product_ids'] ?? [])),
            true
        );
        $direction = sanitize_key((string)get_option('lflister_sync_direction', 'bidirectional'));
        $may_push = $direction !== 'ebay_to_woo';
        $stock_totals = [
            'attempted' => 0, 'changed' => 0, 'failed' => 0, 'noop' => 0, 'skipped' => 0,
            'changed_listing_ids' => [], 'failed_listing_ids' => [],
            'noop_listing_ids' => [], 'skipped_listing_ids' => [],
            'remote_changed_local_failed_listing_ids' => [],
        ];
        $price_report = [
            'candidates' => 0, 'repriced' => 0, 'failed' => 0,
            'deferred' => 0, 'skipped' => [], 'plan' => [], 'log' => [],
            'changed_ids' => [], 'failed_ids' => [],
        ];
        $title_report = [
            'candidates' => 0, 'retitled' => 0, 'failed' => 0,
            'deferred' => 0, 'skipped' => [], 'plan' => [], 'log' => [],
            'changed_ids' => [], 'failed_ids' => [],
        ];

        if ($may_push) {
            foreach ($scoped as $product_id => $listing_ids) {
                $product = wc_get_product((int)$product_id);
                if (!$product) {
                    $errors[] = sprintf(
                        /* translators: %d: WooCommerce product ID */
                        __('Product #%d no longer exists.', 'lafactory-lister-for-ebay'),
                        (int)$product_id
                    );
                    $failed_listing_ids = array_merge($failed_listing_ids, $listing_ids);
                    continue;
                }
                $stock = LFLISTER_Export::effective_stock($product);
                if ($stock === null) {
                    $stock = $product->is_in_stock() ? null : 0;
                }
                try {
                    if ($stock !== null) {
                        $stock_report = [];
                        self::sync_product_stock(
                            (int)$product_id,
                            (int)$stock,
                            'manual',
                            $account_id,
                            $listing_ids,
                            $stock_report
                        );
                        foreach (['attempted', 'changed', 'failed', 'noop', 'skipped'] as $metric) {
                            $stock_totals[$metric] += (int)($stock_report[$metric] ?? 0);
                        }
                        foreach ([
                            'changed_listing_ids',
                            'failed_listing_ids',
                            'noop_listing_ids',
                            'skipped_listing_ids',
                            'remote_changed_local_failed_listing_ids',
                        ] as $id_field) {
                            $stock_totals[$id_field] = array_merge(
                                $stock_totals[$id_field],
                                (array)($stock_report[$id_field] ?? [])
                            );
                        }
                        $failed_listing_ids = array_merge(
                            $failed_listing_ids,
                            (array)($stock_report['failed_listing_ids'] ?? [])
                        );
                        if ((int)($stock_report['changed'] ?? 0) > 0) {
                            $changed_products[(int)$product_id] = true;
                        }
                        foreach ((array)($stock_report['errors'] ?? []) as $stock_error) {
                            $errors[] = sprintf(
                                /* translators: %1$d: product ID, %2$s: error message */
                                __('Product #%1$d: %2$s', 'lafactory-lister-for-ebay'), (int)$product_id,
                                esc_html((string)$stock_error));
                        }
                    }
                } catch (\Throwable $e) {
                    $errors[] = sprintf(
                        /* translators: 1: WooCommerce product ID, 2: error */
                        __('Product #%1$d: %2$s', 'lafactory-lister-for-ebay'), (int)$product_id,
                        esc_html($e->getMessage()));
                    $failed_listing_ids = array_merge($failed_listing_ids, $listing_ids);
                }
            }

            $all_listing_ids = array_keys($listing_to_product);
            if (!empty($all_listing_ids)) {
                $price_report = self::sync_listing_prices(false, 0, [
                    'listing_ids' => $all_listing_ids,
                    'manual'      => true,
                ]);
                $title_report = self::sync_listing_titles(false, 0, [
                    'listing_ids' => $all_listing_ids,
                    'manual'      => true,
                ]);
                foreach (array_merge($price_report['changed_ids'] ?? [], $title_report['changed_ids'] ?? []) as $listing_id) {
                    if (isset($listing_to_product[(int)$listing_id])) {
                        $changed_products[$listing_to_product[(int)$listing_id]] = true;
                    }
                }
                $failed_listing_ids = array_merge(
                    $failed_listing_ids,
                    (array)($price_report['failed_ids'] ?? []),
                    (array)($title_report['failed_ids'] ?? [])
                );
                foreach ([$price_report, $title_report] as $channel_report) {
                    foreach ((array)($channel_report['log'] ?? []) as $line) {
                        if (strpos((string)$line, 'FAILED ') === 0) {
                            $errors[] = (string)$line;
                        }
                    }
                }
            }
        } else {
            $stock_totals['skipped'] = count($rows);
        }
        $changed = count($changed_products);
        $failed_listing_ids = array_values(array_unique(array_map('intval', $failed_listing_ids)));
        foreach ([
            'changed_listing_ids',
            'failed_listing_ids',
            'noop_listing_ids',
            'skipped_listing_ids',
            'remote_changed_local_failed_listing_ids',
        ] as $id_field) {
            $stock_totals[$id_field] = array_values(array_unique(array_map(
                'intval',
                $stock_totals[$id_field]
            )));
        }

        $duration_ms = (int)round((microtime(true) - $t0) * 1000);
        $status = empty($errors)
            ? self::STATUS_OK
            : (!empty($verified_listing_ids) ? self::STATUS_WARNING : self::STATUS_ERROR);
        $mode = strtoupper((string)($account['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P';
        $label = trim((string)($account['seller_id'] ?? $account['label'] ?? ''));
        if ($label === '') {
            $label = '#' . $account_id;
        }
        $details = sprintf(
            /* translators: 1: products, 2: listings, 3: seller, 4: environment */
            __('Selected sync: %1$d product(s), %2$d listing(s), account %3$s (%4$s).', 'lafactory-lister-for-ebay'), count($requested_product_ids),
            count($initial_rows),
            esc_html($label),
            esc_html($mode === 'S' ? __('Sandbox', 'lafactory-lister-for-ebay') : __('Production', 'lafactory-lister-for-ebay')));
        $pull_details = sprintf(
            /* translators: %1$d: listings checked, %2$d: local changes, %3$d: listings ended, %4$d: errors */
            __('eBay pull: %1$d checked, %2$d local mirror change(s), %3$d ended, %4$d error(s).', 'lafactory-lister-for-ebay'),
            (int)($pull_report['attempted'] ?? 0),
            (int)($pull_report['changed'] ?? 0),
            (int)($pull_report['ended'] ?? 0),
            (int)($pull_report['failed'] ?? 0)
        );
        $channel_details = $may_push
            ? sprintf(
                /* translators: %1$d: listings with a stock change, %2$d: listings with a price change, %3$d: listings with a title change */
                __('Woo push: stock on %1$d listing(s), price on %2$d listing(s), title on %3$d listing(s).', 'lafactory-lister-for-ebay'),
                (int)$stock_totals['changed'],
                (int)($price_report['repriced'] ?? 0),
                (int)($title_report['retitled'] ?? 0)
            )
            : __('Woo push skipped: sync direction is eBay to Woo.', 'lafactory-lister-for-ebay');

        LFLISTER_DB::insert(LFLISTER_DB::table('sync_log'), [
            'action'           => 'manual_sync_selected',
            'status'           => $status,
            'products_synced'  => $changed,
            'orders_imported'  => 0,
            'errors'           => implode("\n", $errors),
            'details'          => $details . ' ' . $pull_details . ' ' . $channel_details,
            'started'          => $started,
            'finished'         => time(),
            'duration_ms'      => $duration_ms,
        ]);

        return [
            'status'               => $status,
            'products_requested'   => count($requested_product_ids),
            'products_processed'   => $processed,
            'products_synced'      => $changed,
            'listings_requested'   => count($initial_rows),
            'listings_processed'   => count($verified_listing_ids),
            'verified_listing_ids' => $verified_listing_ids,
            'ended_listing_ids'    => array_values(array_unique(array_map(
                'intval',
                (array)($pull_report['ended_listing_ids'] ?? [])
            ))),
            'failed_listing_ids'   => $failed_listing_ids,
            'orders_imported'      => 0,
            'duration_ms'        => $duration_ms,
            'log_id'             => (int)$wpdb->insert_id,
            'errors'             => $errors,
            'details'            => [$details, $pull_details, $channel_details],
            'account_id'         => $account_id,
            'account_mode'       => $mode,
            'listings_scoped'    => count($initial_rows),
            'changes'            => [
                'ebay_pull'      => $pull_report,
                'stock'          => $stock_totals,
                'price_listings' => (int)($price_report['repriced'] ?? 0),
                'title_listings' => (int)($title_report['retitled'] ?? 0),
            ],
        ];
    }

    /**
     * The price of EACH variation of a multi-variation listing.
     *
     * The twin of variation_inventory(), for the same reason: an ItemID-level
     * StartPrice cannot address an item that holds one price per variation.
     * The markup is the template's, as build_variations_xml() applies it at
     * publish time.
     *
     * @param string $currency The currency the listing carries on eBay. A
     *                         listing keeps the currency it was published in,
     *                         so its prices are computed in it and not in the
     *                         template's current one. Empty: the template's.
     * @return array<int,array{sku:string,price:float}>|null
     */
    private static function variation_prices(int $product_id, int $template_id, string $currency = ''): ?array
    {
        if ($product_id <= 0 || $template_id <= 0 || !function_exists('wc_get_product')) {
            return null;
        }
        $template = class_exists('LFLISTER_Templates') ? LFLISTER_Templates::get($template_id) : null;
        if (!$template || (string)($template['use_variations'] ?? 'N') !== 'Y') {
            return null;
        }
        if ($currency !== '') {
            $template = array_merge($template, ['currency' => $currency]);
        }
        $product = wc_get_product($product_id);
        if (!$product || !$product->is_type('variable')) {
            return null;
        }

        $rows = [];
        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product($child_id);
            if (!$variation || !LFLISTER_Export::variation_is_listable($variation)) {
                continue;
            }
            $sku = trim((string)$variation->get_sku());
            if ($sku === '') {
                continue;
            }
            $rows[] = [
                'sku'   => $sku,
                'price' => round((float)LFLISTER_Pricing::calculate((float)$variation->get_price(), $template), 2),
            ];
        }

        return $rows ?: null;
    }

    /**
     * Push a multi-variation listing, price AND quantity, per SKU.
     *
     * The price drift detector compares the listing price against the PARENT
     * product, so it cannot see a variation whose own price changed. This runs
     * on the product save, which is where a merchant edits a variation, and
     * sends both fields in the same InventoryStatus, which eBay accepts and
     * which keeps the call count down.
     *
     * The template switches apply per SKU as they do to a simple listing: a
     * frozen price channel sends no StartPrice, a frozen stock channel no
     * Quantity, and a SKU left with neither is not sent at all.
     *
     * @param string[] $frozen_channels 'price' and/or 'stock'
     * @return array{ok:bool,pushed:int,error:string,variation_listing:bool} pushed = variations sent
     */
    public static function sync_variation_listing(array $listing, int $account_id, array $frozen_channels = []): array
    {
        $product_id  = (int)($listing['product_id'] ?? 0);
        $template_id = (int)($listing['template_id'] ?? 0);
        $item_id     = (string)($listing['ebay_item_id'] ?? '');
        $out = ['ok' => true, 'pushed' => 0, 'error' => '', 'variation_listing' => false];
        $listing_id  = (int)($listing['id'] ?? 0);

        self::seed_published_variation_skus(
            $product_id,
            $template_id,
            $listing_id,
            $item_id,
            $account_id,
            isset($listing['site_id']) ? (int)$listing['site_id'] : null
        );
        $quantities = self::variation_inventory($product_id, $template_id, $listing_id, $item_id);
        if ($quantities === null || $item_id === '' || $account_id <= 0) {
            return $out;
        }
        // A multi-variation listing: its price and quantity live per SKU, so
        // the caller keeps them out of any item-level ReviseItem.
        $out['variation_listing'] = true;
        $send_price = !in_array('price', $frozen_channels, true);
        $send_stock = !in_array('stock', $frozen_channels, true);
        $prices = $send_price
            ? (self::variation_prices($product_id, $template_id, (string)($listing['currency'] ?? '')) ?: [])
            : [];
        $price_by_sku = [];
        foreach ($prices as $price_row) {
            $price_by_sku[(string)$price_row['sku']] = (float)$price_row['price'];
        }

        $statuses = [];
        foreach ($quantities as $quantity_row) {
            $sku = (string)$quantity_row['sku'];
            $status = [
                'ItemID' => $item_id,
                'SKU'    => $sku,
            ];
            if ($send_stock) {
                $status['Quantity'] = (int)$quantity_row['qty'];
            }
            if (isset($price_by_sku[$sku]) && $price_by_sku[$sku] > 0) {
                $status['StartPrice'] = number_format($price_by_sku[$sku], 2, '.', '');
            }
            if (!isset($status['Quantity']) && !isset($status['StartPrice'])) {
                continue;
            }
            $statuses[] = $status;
        }
        if (empty($statuses)) {
            return $out;
        }

        try {
            $client = \LFLister\Api\ApiClient::fromAccount(
                $account_id,
                null,
                isset($listing['site_id']) ? (int)$listing['site_id'] : null
            );
            foreach (array_chunk($statuses, 4) as $chunk) {
                $client->request('ReviseInventoryStatus', ['InventoryStatus' => $chunk]);
            }
            $out['pushed'] = count($statuses);
            // What eBay now holds per SKU, read by the stock sync and by the
            // template realign to judge this listing variation by variation.
            if ($listing_id > 0) {
                self::remember_published_variation_skus($product_id, $listing_id, $item_id, array_column($statuses, 'SKU'));
                if ($send_stock) {
                    self::remember_variation_signature($product_id, $listing_id, self::variation_qty_signature($quantities));
                }
                if ($send_price) {
                    self::remember_variation_price_signature($product_id, $listing_id, $item_id, self::variation_price_signature($prices));
                }
            }
        } catch (\Exception $e) {
            $out['ok'] = false;
            $out['error'] = $e->getMessage();
        }

        return $out;
    }

    /**
     * What a stock push of a multi-variation listing sends: the sum of its
     * per-SKU quantities and a signature of which SKU holds what. Null for any
     * other listing.
     *
     * @return array{total:int,signature:string}|null
     */
    private static function variation_push_state(int $product_id, int $template_id, int $listing_id = 0, string $item_id = ''): ?array
    {
        $variations = self::variation_inventory($product_id, $template_id, $listing_id, $item_id);
        if ($variations === null) {
            return null;
        }
        $total = 0;
        foreach ($variations as $variation_row) {
            $total += (int)$variation_row['qty'];
        }
        return ['total' => $total, 'signature' => self::variation_qty_signature($variations)];
    }

    /**
     * Which SKU holds which quantity, as one string.
     *
     * @param array<int,array{sku:string,qty:int}> $variations
     */
    private static function variation_qty_signature(array $variations): string
    {
        $by_sku = [];
        foreach ($variations as $variation_row) {
            $by_sku[(string)$variation_row['sku']] = (int)$variation_row['qty'];
        }
        ksort($by_sku);
        return md5((string)wp_json_encode($by_sku));
    }

    /**
     * Which SKU carries which price, as one string. A price of 0 is never sent
     * to eBay, so it is not part of what eBay holds.
     *
     * @param array<int,array{sku:string,price:float}> $prices
     */
    private static function variation_price_signature(array $prices): string
    {
        $by_sku = [];
        foreach ($prices as $price_row) {
            if ((float)$price_row['price'] > 0) {
                $by_sku[(string)$price_row['sku']] = number_format((float)$price_row['price'], 2, '.', '');
            }
        }
        ksort($by_sku);
        return md5((string)wp_json_encode($by_sku));
    }

    /**
     * Do the per-SKU quantities eBay last confirmed for this listing match
     * these? Null when no push recorded them yet.
     */
    private static function variation_quantities_match(int $product_id, int $listing_id, string $signature): ?bool
    {
        $stored = (string)get_post_meta($product_id, '_lflister_var_qty_sig_' . $listing_id, true);
        return $stored === '' ? null : $stored === $signature;
    }

    /**
     * Do the per-SKU prices eBay last confirmed for this listing match these?
     * Null when no push recorded them for its CURRENT ItemID: a relist sends
     * every variation price again under a new ItemID, so a signature left by
     * the previous item says nothing about it.
     */
    private static function variation_prices_match(int $product_id, int $listing_id, string $item_id, string $signature): ?bool
    {
        $stored = (string)get_post_meta($product_id, '_lflister_var_price_sig_' . $listing_id, true);
        if ($item_id === '' || strpos($stored, $item_id . ':') !== 0) {
            return null;
        }
        return $stored === $item_id . ':' . $signature;
    }

    private static function remember_variation_price_signature(int $product_id, int $listing_id, string $item_id, string $signature): void
    {
        if ($product_id > 0 && $listing_id > 0 && $item_id !== '') {
            update_post_meta($product_id, '_lflister_var_price_sig_' . $listing_id, $item_id . ':' . $signature);
        }
    }

    /** The per-SKU quantities last confirmed by eBay for this listing, as a signature. */
    private static function variation_signature_matches(int $product_id, int $listing_id, string $signature): bool
    {
        return (string)get_post_meta($product_id, '_lflister_var_qty_sig_' . $listing_id, true) === $signature;
    }

    private static function remember_variation_signature(int $product_id, int $listing_id, string $signature): void
    {
        update_post_meta($product_id, '_lflister_var_qty_sig_' . $listing_id, $signature);
    }

    /**
     * The variation SKUs eBay holds on this listing, as its publication and
     * the per-SKU pushes eBay accepted left them. Empty when none was recorded
     * for its CURRENT ItemID: a relist publishes its own set under a new one.
     *
     * @return string[]
     */
    private static function published_variation_skus(int $product_id, int $listing_id, string $item_id): array
    {
        if ($product_id <= 0 || $listing_id <= 0 || $item_id === '') {
            return [];
        }
        $stored = get_post_meta($product_id, '_lflister_var_skus_' . $listing_id, true);
        if (!is_array($stored) || (string)($stored['item'] ?? '') !== $item_id) {
            return [];
        }
        return array_values(array_filter(array_map('strval', (array)($stored['skus'] ?? [])), 'strlen'));
    }

    /**
     * Learn the variation SKUs eBay holds on a multi-variation listing that
     * no push recorded yet (a listing published before the record existed).
     * Without them, a variation the shop disabled since is skipped and keeps
     * its quantity on eBay. One GetItem, only when the record is missing for
     * the CURRENT ItemID, a failed read is not repeated for the same listing and ItemID in the same request. Any
     * failure keeps the empty list: the push goes on without it.
     *
     * Reserved to the paths that push to eBay. Previews and comparisons call
     * variation_inventory() alone and stay offline.
     */
    private static function seed_published_variation_skus(int $product_id, int $template_id, int $listing_id, string $item_id, int $account_id, ?int $site_id): void
    {
        static $attempted = [];
        if ($product_id <= 0 || $listing_id <= 0 || $item_id === '' || $item_id === '0' || $account_id <= 0) {
            return;
        }
        $key = $listing_id . ':' . $item_id;
        if (isset($attempted[$key])) {
            return;
        }
        $stored = get_post_meta($product_id, '_lflister_var_skus_' . $listing_id, true);
        if (is_array($stored) && (string)($stored['item'] ?? '') === $item_id) {
            return;
        }
        if (self::variation_inventory($product_id, $template_id) === null) {
            return;
        }
        try {
            $client = \LFLister\Api\ApiClient::fromAccount($account_id, null, $site_id);
            $response = $client->requestRaw('GetItem', [
                'ItemID'         => $item_id,
                'OutputSelector' => ['ItemID', 'Variations'],
            ]);
            if (!isset($response->Item) || (string)($response->Item->ItemID ?? '') !== $item_id) {
                throw new \RuntimeException('GetItem did not return the exact requested listing.');
            }
            $skus = [];
            foreach ($response->Item->Variations->Variation ?? [] as $variation) {
                $skus[] = (string)($variation->SKU ?? '');
            }
            self::remember_published_variation_skus($product_id, $listing_id, $item_id, $skus, true);
        } catch (\Throwable $e) {
            $attempted[$key] = true;
            lflister_log(sprintf(
                '[LaFactory Lister WC] variation SKUs of item %s, product %d, could not be read from eBay: %s',
                $item_id, $product_id, $e->getMessage()
            ));
        }
    }

    /**
     * Record variation SKUs eBay holds on this listing. They join the SKUs
     * already recorded for the same ItemID, and stay: eBay keeps a variation
     * that has sales on the item, so a SKU the shop withdraws must still be
     * sent its quantity 0. $replace starts a new set, for a publication.
     *
     * @param string[] $skus
     */
    public static function remember_published_variation_skus(int $product_id, int $listing_id, string $item_id, array $skus, bool $replace = false): void
    {
        if ($product_id <= 0 || $listing_id <= 0 || $item_id === '' || $item_id === '0') {
            return;
        }
        $known = $replace ? [] : self::published_variation_skus($product_id, $listing_id, $item_id);
        foreach ($skus as $sku) {
            $sku = trim((string)$sku);
            if ($sku !== '') {
                $known[] = $sku;
            }
        }
        $known = array_values(array_unique($known));
        sort($known, SORT_STRING);
        // Slashed: update_post_meta() unslashes, and a SKU may carry a backslash.
        update_post_meta($product_id, '_lflister_var_skus_' . $listing_id, wp_slash(['item' => $item_id, 'skus' => $known]));
    }

    /**
     * The quantity of EACH variation of a multi-variation listing.
     *
     * A variable product published with `use_variations` is ONE eBay item that
     * carries one quantity per variation SKU. eBay refuses an ItemID-level
     * quantity on such an item, so a size sold out in WooCommerce would keep
     * its eBay quantity and oversell. ReviseInventoryStatus accepts a SKU
     * beside the ItemID, which is the only way to move one variation.
     *
     * Returns null when the listing is NOT a multi-variation one, so the plain
     * ItemID path applies.
     *
     * With the listing named ($listing_id, $item_id), a SKU eBay holds on it
     * that the shop does not offer (variation disabled or deleted) comes
     * back at quantity 0. Left out, it would stay buyable on eBay at its last
     * quantity.
     *
     * @return array<int,array{sku:string,qty:int}>|null
     */
    private static function variation_inventory(int $product_id, int $template_id, int $listing_id = 0, string $item_id = ''): ?array
    {
        if ($product_id <= 0 || $template_id <= 0 || !function_exists('wc_get_product')) {
            return null;
        }
        $template = class_exists('LFLISTER_Templates') ? LFLISTER_Templates::get($template_id) : null;
        if (!$template || (string)($template['use_variations'] ?? 'N') !== 'Y') {
            return null;
        }
        $product = wc_get_product($product_id);
        if (!$product || !$product->is_type('variable')) {
            return null;
        }

        $rows = [];
        foreach ($product->get_children() as $child_id) {
            $variation = wc_get_product($child_id);
            // Same rule as the publication: a disabled variation was never
            // sent to eBay.
            if (!$variation || !LFLISTER_Export::variation_is_listable($variation)) {
                continue;
            }
            $sku = trim((string)$variation->get_sku());
            if ($sku === '') {
                // Without a SKU the variation cannot be named to eBay.
                continue;
            }
            $stock = LFLISTER_Export::variation_stock($variation);
            $rows[] = [
                'sku' => $sku,
                // The template switches cap a variation exactly as they cap a
                // simple product: the cap is a quantity, not a total.
                'qty' => self::cap_qty_by_template(
                    ['ebay_quantity_override' => 0],
                    [
                        'qty_mode'               => $template['qty_mode'] ?? 'auto',
                        'qty_fixed'              => $template['qty_fixed'] ?? 1,
                        'ebay_quantity_override' => $template['ebay_quantity_override'] ?? 0,
                    ],
                    max(0, $stock)
                ),
            ];
        }

        $offered = array_flip(array_column($rows, 'sku'));
        foreach (self::published_variation_skus($product_id, $listing_id, $item_id) as $published_sku) {
            if (!isset($offered[$published_sku])) {
                $rows[] = ['sku' => $published_sku, 'qty' => 0];
            }
        }

        return $rows ?: null;
    }

    /**
     * Send one quantity per variation SKU, four at a time.
     *
     * eBay accepts at most 4 InventoryStatus per ReviseInventoryStatus, the
     * same limit bulk_revise_inventory() respects. A refused chunk stops the
     * push and is reported: a half-pushed listing that reads as a success
     * leaves a sold-out size buyable.
     *
     * @param array<int,array{sku:string,qty:int}> $variations
     */
    private static function push_variation_qty(array $ctx, int $account_id, array $variations, int $total): array
    {
        $item_id    = (string)($ctx['ebay_item_id'] ?? '');
        $product_id = (int)($ctx['product_id'] ?? 0);
        $site_id    = isset($ctx['site_id']) ? (int)$ctx['site_id'] : null;

        try {
            $client = \LFLister\Api\ApiClient::fromAccount($account_id, null, $site_id);
            foreach (array_chunk($variations, 4) as $chunk) {
                $statuses = [];
                foreach ($chunk as $chunk_row) {
                    $statuses[] = [
                        'ItemID'   => $item_id,
                        'SKU'      => (string)$chunk_row['sku'],
                        'Quantity' => (int)$chunk_row['qty'],
                    ];
                }
                $client->request('ReviseInventoryStatus', ['InventoryStatus' => $statuses]);
            }
            self::remember_published_variation_skus(
                $product_id,
                (int)($ctx['listing_id'] ?? 0),
                $item_id,
                array_column($variations, 'sku')
            );
            return [
                'ok'         => true,
                'action'     => 'revised',
                'error'      => '',
                'quantity'   => $total,
                'variations' => count($variations),
            ];
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            lflister_log(sprintf(
                '[LaFactory Lister WC] ReviseInventoryStatus (variations) failed for %s, product %d: %s',
                $item_id, $product_id, $msg
            ));
            return ['ok' => false, 'action' => 'failed', 'error' => $msg];
        }
    }

    /**
     * Push one listing quantity to eBay.
     *
     * Business rule: listings are paid, so an out-of-stock product has no
     * place online. A quantity of 0 is therefore never PUSHED, it ENDS the
     * listing:
     * - eBay refuses Quantity=0 (error 515 "quantity must be greater than
     *   zero") unless the seller enabled Out-of-Stock Control;
     * - enabling it would be worse: the listing stays ONLINE, and billed,
     *   for an unsellable product.
     * EndItem is the only correct behavior.
     *
     * Safety net: if eBay still refuses a quantity (515 or a "greater than 0"
     * message), fall back to EndItem and LOG it, instead of returning false
     * and leaving a sellable listing without stock.
     *
     * @return array{ok:bool, action:string, error:string}
     *         action = 'revised' | 'ended' | 'failed' | 'skipped' | 'busy'
     */
    private static function push_qty(array $ctx, int $qty): array
    {
        $listing_id  = (int)($ctx['listing_id'] ?? 0);
        $item_id     = (string)($ctx['ebay_item_id'] ?? '');
        $product_id  = (int)($ctx['product_id'] ?? 0);
        $template_id = (int)($ctx['template_id'] ?? 0);
        $account_id  = (int)($ctx['account_id'] ?? 0);
        $site_id     = isset($ctx['site_id']) ? (int)$ctx['site_id'] : null;

        $account_id = LFLISTER_OAuth::listing_account_id($account_id);
        if ($account_id <= 0) {
            return [
                'ok' => false,
                'action' => 'skipped',
                'error' => 'No exact eBay account is linked to item ' . $item_id . '.',
            ];
        }
        if (self::claim_mutation_lock('account:' . $account_id) === null) {
            return [
                'ok' => false,
                'action' => 'busy',
                'error' => 'Another eBay mutation is already running for this account.',
            ];
        }

        // A multi-variation listing is driven variation by variation.
        // Its total decides only whether the listing stays online at all.
        self::seed_published_variation_skus($product_id, $template_id, $listing_id, $item_id, $account_id, $site_id);
        $variations = self::variation_inventory($product_id, $template_id, $listing_id, $item_id);
        if ($variations !== null) {
            $total = 0;
            foreach ($variations as $variation_row) {
                $total += (int)$variation_row['qty'];
            }
            if ($total <= 0) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][oos] item=%s product=%d : every variation is out of stock -> EndItem',
                    $item_id, $product_id
                ));
                return self::end_listing_ctx($product_id, $template_id, $item_id, 'qty0_policy', $listing_id);
            }
            return self::push_variation_qty($ctx, $account_id, $variations, $total);
        }

        if ($qty <= 0) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][oos] item=%s product=%d : qty 0 requested -> EndItem (paid listing, unsellable product)',
                $item_id, $product_id
            ));
            return self::end_listing_ctx($product_id, $template_id, $item_id, 'qty0_policy', $listing_id);
        }

        try {
            // Route by the account that owns the listing (its token and its
            // sandbox or production environment).
            // Exact account and environment only. A deleted or orphaned
            // account is a refusal, never a fallback to the default seller.
            $client = \LFLister\Api\ApiClient::fromAccount($account_id, null, $site_id);
            $client->request('ReviseInventoryStatus', [
                'InventoryStatus' => [
                    'ItemID'   => $item_id,
                    'Quantity' => $qty,
                ],
            ]);
            return ['ok' => true, 'action' => 'revised', 'error' => ''];
        } catch (\Exception $e) {
            $msg = $e->getMessage();
            lflister_log("[LaFactory Lister WC] ReviseInventoryStatus failed for {$item_id}: " . $msg);
            if (self::is_zero_qty_refusal($e)) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][oos] item=%s product=%d : eBay refused the quantity (%s) -> fallback EndItem',
                    $item_id, $product_id, mb_substr($msg, 0, 120, 'UTF-8')
                ));
                $res = self::end_listing_ctx($product_id, $template_id, $item_id, 'error_515_fallback', $listing_id);
                $res['error'] = $msg;
                return $res;
            }
            return ['ok' => false, 'action' => 'failed', 'error' => $msg];
        }
    }

    /**
     * What a buyer can still buy on an eBay item. GetItem sends no
     * QuantityAvailable, and its Quantity still counts the units sold.
     *
     * @param \SimpleXMLElement|null $item
     */
    private static function available_qty($item, int $missing): int
    {
        if ($item === null) {
            return $missing;
        }
        if (isset($item->QuantityAvailable)) {
            return (int)$item->QuantityAvailable;
        }
        if (!isset($item->Quantity)) {
            return $missing;
        }
        return max(0, (int)$item->Quantity - (int)($item->SellingStatus->QuantitySold ?? 0));
    }

    /**
     * Does eBay refuse this quantity because it is 0? Code 515 on
     * ApiException, or the message when the code is not propagated (the error
     * sometimes arrives nested in a container with no root ErrorCode).
     */
    private static function is_zero_qty_refusal(\Exception $e): bool
    {
        if ((int)$e->getCode() === 515) return true;
        $m = strtolower($e->getMessage());
        return strpos($m, 'greater than 0') !== false
            || strpos($m, 'greater than zero') !== false
            || strpos($m, 'quantity must be') !== false;
    }

    /**
     * End the listing (EndItem) and sync the local row. Delegates to
     * LFLISTER_Export::end_products, which routes by account and writes
     * status='Ended' + last_sync.
     */
    private static function end_listing_ctx(
        int $product_id,
        int $template_id,
        string $item_id,
        string $why,
        int $listing_id = 0
    ): array
    {
        if ($product_id <= 0 || $template_id <= 0) {
            return ['ok' => false, 'action' => 'failed',
                    'error' => "cannot end item {$item_id}: missing product/template context"];
        }
        try {
            $res = LFLISTER_Export::end_products(
                [$product_id],
                $template_id,
                $listing_id > 0 ? [$listing_id] : []
            );
        } catch (\Throwable $e) {
            return ['ok' => false, 'action' => 'failed', 'error' => $e->getMessage()];
        }
        if (!empty($res['ended'])) {
            lflister_log("[LaFactory Lister WC][oos] item={$item_id} ended ({$why})");
            return ['ok' => true, 'action' => 'ended', 'error' => ''];
        }
        return ['ok' => false, 'action' => 'failed',
                'error' => implode('; ', (array)($res['errors'] ?? [])) ?: 'EndItem failed'];
    }

    /**
     * Bulk revise inventory (price + qty).
     *
     *   1. Scoped per account. The account of EACH item is derived from its
     *      listing (listings.template_id -> templates.account_id), so an item
     *      of a secondary or sandbox account is revised with its own token and
     *      endpoint, not the default account's.
     *   2. Chunks of 4. eBay accepts at most 4 InventoryStatus per
     *      ReviseInventoryStatus call.
     *   3. Local persistence. ebay_price/ebay_quantity/last_sync are updated
     *      for the items actually pushed (a call without exception confirms),
     *      so the grid does not keep showing the old price.
     *   4. Item level only. A multi-variation listing carries one quantity and
     *      one price per variation SKU: eBay refuses an ItemID-level value on
     *      it (error 21916736), and one value cannot be split between its
     *      variations. Such an update is refused here, nothing is sent.
     *
     * @return array Exact report of confirmed and refused items.
     */
    public static function bulk_revise_inventory(array $updates): array
    {
        self::assert_sync_context();
        $report = [
            'ok' => true,
            'partial' => false,
            'code' => '',
            'requested' => count($updates),
            'confirmed' => 0,
            'failed' => 0,
            'errors' => [],
            'results' => [],
        ];
        if (empty($updates)) return $report;

        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');
        $fail = static function (int $listing_id, string $code, string $message) use (&$report): void {
            $report['failed']++;
            $report['errors'][] = $message;
            $report['results'][] = [
                'ok' => false,
                'listing_id' => $listing_id,
                'code' => $code,
                'error' => $message,
            ];
        };
        $confirm = static function (int $listing_id, string $action = 'revised') use (&$report): void {
            $report['confirmed']++;
            $report['results'][] = [
                'ok' => true,
                'listing_id' => $listing_id,
                'code' => $action,
            ];
        };

        // Mutation identity is the local listing row. ItemID alone is not a
        // durable key across Sandbox and Production accounts.
        $requested_by_id = [];
        foreach ($updates as $update) {
            $listing_id = (int)($update['id'] ?? $update['listing_id'] ?? 0);
            if ($listing_id <= 0) {
                $fail(0, 'invalid_listing_id', __('A bulk inventory update has no listing ID.', 'lafactory-lister-for-ebay'));
                continue;
            }
            $requested_by_id[$listing_id] = $update;
        }
        if (empty($requested_by_id)) {
            $report['ok'] = false;
            $report['code'] = 'invalid_request';
            $report['errors'] = array_values(array_unique($report['errors']));
            return $report;
        }

        $listing_ids = array_map('intval', array_keys($requested_by_id));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id, COALESCE(t.account_id, 0) AS account_id, COALESCE(l.site_id, t.site_id, 0) AS site_id FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE l.id IN ("
            . implode(',', array_fill(0, count($listing_ids), '%d'))
            . ")",
            ...$listing_ids
        ), ARRAY_A) ?: [];
        $row_by_id = [];
        foreach ($rows as $row) $row_by_id[(int)$row['id']] = $row;

        $by_scope = [];
        foreach ($requested_by_id as $listing_id => $update) {
            $row = $row_by_id[$listing_id] ?? null;
            if (!$row) {
                /* translators: %d: listing ID */
                $fail($listing_id, 'listing_not_found', sprintf(__('Listing #%d no longer exists.', 'lafactory-lister-for-ebay'), (int)$listing_id));
                continue;
            }
            $requested_item_id = trim((string)($update['ebay_item_id'] ?? ''));
            $stored_item_id = trim((string)$row['ebay_item_id']);
            if ($stored_item_id === '' || ($requested_item_id !== '' && $requested_item_id !== $stored_item_id)) {
                /* translators: %d: listing ID */
                $fail($listing_id, 'selection_conflict', sprintf(__('Listing #%d no longer matches the selected eBay ItemID.', 'lafactory-lister-for-ebay'), (int)$listing_id));
                continue;
            }
            $account_id = LFLISTER_OAuth::listing_account_id((int)$row['account_id']);
            $site_id = (int)$row['site_id'];
            if ($account_id <= 0) {
                /* translators: %d: local listing ID */
                $fail($listing_id, 'missing_account', sprintf(__('Listing #%d has no exact eBay account.', 'lafactory-lister-for-ebay'), (int)$listing_id));
                continue;
            }
            if (!array_key_exists('quantity', $update) && !array_key_exists('price', $update)) {
                /* translators: %d: listing ID */
                $fail($listing_id, 'invalid_request', sprintf(__('Listing #%d has no price or quantity update.', 'lafactory-lister-for-ebay'), (int)$listing_id));
                continue;
            }
            // The same test as the stock push: what it drives per SKU, this
            // path never sends at item level, a quantity of 0 included.
            if (self::variation_inventory((int)$row['product_id'], (int)$row['template_id'], $listing_id, $stored_item_id) !== null) {
                $fail($listing_id, 'variation_listing', sprintf(
                    /* translators: %d: listing ID */
                    __('Listing #%d has variations: one quantity and one price cannot be split between them, and eBay refuses them. Its stock and prices follow each variation of the WooCommerce product, by its SKU.', 'lafactory-lister-for-ebay'),
                    (int)$listing_id
                ));
                continue;
            }
            $update['id'] = $listing_id;
            $update['ebay_item_id'] = $stored_item_id;
            $update['_account_id'] = $account_id;
            $update['_site_id'] = $site_id;
            $by_scope[$account_id . '|' . $site_id][] = $update;
        }

        foreach ($by_scope as $scope_updates) {
            $account_id = (int)$scope_updates[0]['_account_id'];
            $site_id = (int)$scope_updates[0]['_site_id'];
            if (self::claim_mutation_lock('account:' . $account_id) === null) {
                foreach ($scope_updates as $update) {
                    $fail((int)$update['id'], 'mutation_busy', __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay'));
                }
                continue;
            }
            try {
                $client = \LFLister\Api\ApiClient::fromAccount($account_id, null, $site_id);
            } catch (\Throwable $e) {
                foreach ($scope_updates as $update) $fail((int)$update['id'], 'client_error', $e->getMessage());
                continue;
            }

            $batchable = [];
            foreach ($scope_updates as $update) {
                if (array_key_exists('quantity', $update) && (int)$update['quantity'] <= 0) {
                    $end = LFLISTER_Export::end_listing_by_id((int)$update['id']);
                    if (!empty($end['ok']) && !empty($end['local_ended'])) {
                        $confirm((int)$update['id'], 'ended');
                    } else {
                        $messages = array_values(array_filter(array_map('strval', (array)($end['errors'] ?? []))));
                        $fail(
                            (int)$update['id'],
                            (string)($end['code'] ?? 'remote_error'),
                            $messages ? implode(' | ', $messages) : __('The listing end was not confirmed.', 'lafactory-lister-for-ebay')
                        );
                    }
                    continue;
                }
                $batchable[] = $update;
            }

            // eBay accepts at most four InventoryStatus entries per call.
            foreach (array_chunk($batchable, 4) as $chunk) {
                $body = ['InventoryStatus' => []];
                foreach ($chunk as $update) {
                    $item = ['ItemID' => (string)$update['ebay_item_id']];
                    if (array_key_exists('quantity', $update)) $item['Quantity'] = (int)$update['quantity'];
                    if (array_key_exists('price', $update)) $item['StartPrice'] = number_format((float)$update['price'], 2, '.', '');
                    $body['InventoryStatus'][] = $item;
                }
                try {
                    $client->request('ReviseInventoryStatus', $body);
                } catch (\Throwable $e) {
                    foreach ($chunk as $update) $fail((int)$update['id'], 'ebay_request_failed', $e->getMessage());
                    continue;
                }

                foreach ($chunk as $update) {
                    $fields = ['last_sync' => time()];
                    if (array_key_exists('price', $update)) $fields['ebay_price'] = number_format((float)$update['price'], 2, '.', '');
                    if (array_key_exists('quantity', $update)) $fields['ebay_quantity'] = (int)$update['quantity'];
                    $saved = $wpdb->update($tbl_l, $fields, [
                        'id' => (int)$update['id'],
                        'ebay_item_id' => (string)$update['ebay_item_id'],
                    ]);
                    if ($saved === false) {
                        $fail((int)$update['id'], 'local_update_failed', __('eBay accepted the inventory update, but the local mirror could not be saved.', 'lafactory-lister-for-ebay'));
                        continue;
                    }
                    $confirm((int)$update['id']);
                }
            }
        }

        $report['errors'] = array_values(array_unique(array_filter(array_map('strval', $report['errors']))));
        $report['ok'] = $report['failed'] === 0 && $report['confirmed'] === $report['requested'];
        $report['partial'] = $report['confirmed'] > 0 && !$report['ok'];
        if (!$report['ok']) {
            $failure_codes = array_values(array_unique(array_map(
                static function (array $result): string { return empty($result['ok']) ? (string)($result['code'] ?? 'remote_error') : ''; },
                $report['results']
            )));
            $failure_codes = array_values(array_filter($failure_codes));
            $report['code'] = count($failure_codes) === 1 ? $failure_codes[0] : 'remote_error';
            if ($report['code'] === 'variation_listing' && !$report['partial']) {
                // Refused here, eBay was never asked: not an upstream failure.
                $report['http_status'] = 422;
            }
        }
        return $report;
    }
    /**
     * Cap-safe context guard reused by every mutating sync method.
     * Allows: authenticated user with cap, WP-Cron, WP-CLI. Denies otherwise.
     */
    private static function assert_sync_context(): void
    {
        // The same people as sync_product_stock(): every plugin screen and
        // AJAX action is open to manage_woocommerce, so a Shop Manager who
        // may publish and end must not hit a 500 on bulk edit, inline edits,
        // audit or a manual sync.
        $allowed = current_user_can('manage_lflister')
            || current_user_can('manage_woocommerce')
            || current_user_can('lflister_sync_listings')
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI);
        if (!$allowed) {
            throw new \RuntimeException(esc_html('Permission denied: manage_lflister required.'));
        }
    }

    /**
     * Pull listing statuses from eBay to detect manually ended listings.
     *
     * Multi-account: iterates over LFLISTER_OAuth::get_accounts() and uses
     * ApiClient::fromAccount() with each account's own OAuth token, so the
     * listings of a secondary account are seen by GetMyeBaySelling instead of
     * staying Active forever.
     *
     * Local rows are matched to live listings through template.account_id.
     * UPDATEs are scoped to the current account, so an auth failure on one
     * account never ends the listings of another.
     *
     * Also calls cleanup_duplicate_listings at the end, to end the
     * (product_id, template_id) groups with several simultaneous Active rows.
     *
     * Returns int = total ended (all accounts + duplicates).
     */
    public static function sync_listing_statuses(?array &$report = null): int
    {
        // Per-account failures are returned to the caller, so the run status
        // reflects them.
        $report = ['errors' => [], 'warnings' => []];
        self::assert_sync_context();
        global $wpdb;
        $tbl_listings = LFLISTER_DB::table('listings');

        $accounts = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
        if (empty($accounts)) {
            lflister_log('[LaFactory Lister WC] sync_listing_statuses ABORT : no oauth accounts connected');
            return 0;
        }

        $has_seller_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='seller_id'"
        );
        // Per-listing site_id.
        $has_site_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='site_id'"
        );

        $total_ended = 0;
        $revived = 0;
        $processed_account_ids = [];

        foreach ($accounts as $acc) {
            $account_id = (int)($acc['account_id'] ?? 0);
            $seller_id  = (string)($acc['seller_id'] ?? '');
            // The account mode, to judge the host of the URLs eBay returns
            // (see LFLISTER_Export::view_url_matches_mode).
            $listing_mode = (string)($acc['listing_mode'] ?? '');
            if (!$account_id) continue;

            // Local listings scoped to this account through the template
            // that points to it.
            $db_active = $wpdb->get_results($wpdb->prepare(
                "SELECT l.id, l.ebay_item_id, l.ebay_quantity, l.ebay_price, l.currency, l.listing_end, l.ebay_url, l.title FROM {$wpdb->prefix}lflister_listings l INNER JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE l.status = 'Active' AND t.account_id = %d",
                $account_id
            ), ARRAY_A) ?: [];

            // Rows this account owns that are NOT Active locally. The loop
            // below walks only $db_active, so a listing that eBay reports
            // alive while our row says Ended must be picked up here, or the
            // merchant keeps an item on sale that WooCommerce does not show.
            $db_inactive = $wpdb->get_results($wpdb->prepare(
                "SELECT l.id, l.ebay_item_id, l.status FROM {$wpdb->prefix}lflister_listings l INNER JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE l.status <> 'Active' AND t.account_id = %d AND l.ebay_item_id IS NOT NULL AND l.ebay_item_id <> ''",
                $account_id
            ), ARRAY_A) ?: [];

            // Both empty means this account has nothing to reconcile at all;
            // asking eBay would spend a quota call to learn nothing.
            if (empty($db_active) && empty($db_inactive)) continue;
            if (self::claim_mutation_lock('account:' . $account_id) === null) {
                lflister_log('[LaFactory Lister WC] sync_listing_statuses account=' . $account_id . ' deferred: mutation busy');
                $report['warnings'][] = sprintf('account #%d: another eBay mutation is running, nothing pulled', $account_id);
                continue;
            }
            $processed_account_ids[$account_id] = $account_id;

            try {
                $client = \LFLister\Api\ApiClient::fromAccount($account_id);
            } catch (\Throwable $e) {
                lflister_log("[LaFactory Lister WC] sync_listing_statuses ApiClient account=$account_id : " . $e->getMessage());
                $report['errors'][] = sprintf('account #%d: no usable eBay client, nothing pulled (%s)', $account_id, $e->getMessage());
                continue;
            }

            $ebay_active_ids = [];
            $ebay_active_qty = []; // Live qty per item (mirror refresh).
            // Live price per item. A row published by a path that does not
            // set ebay_price (import, partial reconcile) would otherwise keep
            // NULL while the listing runs at a real price.
            $ebay_active_price = [];
            // ActiveList carries ListingDetails->EndTime: the cheapest source,
            // one page dates 200 listings without any extra GetItem.
            $ebay_active_end = [];
            // ViewItemURL, the canonical URL served by eBay. It is kept ONLY
            // when its host matches the account mode: ActiveList can serve a
            // www.ebay.com URL for a sandbox listing, and that link is a 404.
            $ebay_active_url = [];
            // Live currency, read from the same node as the price.
            $ebay_active_currency = [];
            // Live TITLE, already present in this response. Without a title
            // mirror, title drift cannot be detected.
            $ebay_active_title = [];
            $page = 1;
            $total_pages = 1;
            $api_call_succeeded = false;
            // Any failed page voids the inventory: otherwise every listing on
            // the unread pages would look absent and could be closed.
            $page_failure = '';

            do {
                try {
                    // GetMyeBaySelling ActiveList, not GetSellerList.
                    // GetSellerList is bound to a 120-day window on the
                    // CREATION date: an active listing started more than 120
                    // days ago falls out of the window and would be marked
                    // Ended, while a recently ended listing created inside the
                    // window would still look active.
                    // ActiveList returns exactly the active listings.
                    $response = $client->requestRaw('GetMyeBaySelling', [
                        'ActiveList' => [
                            'Include'    => 'true',
                            'Pagination' => ['EntriesPerPage' => 200, 'PageNumber' => $page],
                            'Sort'       => 'TimeLeft',
                        ],
                    ]);
                    $api_call_succeeded = true;

                    if (!empty($response->ActiveList->ItemArray->Item)) {
                        foreach ($response->ActiveList->ItemArray->Item as $item) {
                            $iid = (string)$item->ItemID;
                            // Listed, yet refused by eBay as ended: never reopened.
                            if (LFLISTER_Lineage::ended_by_ebay($iid)) {
                                continue;
                            }
                            $ebay_active_ids[$iid] = true;
                            // QuantityAvailable = remaining (what ReviseInventoryStatus drives).
                            $ebay_active_qty[$iid] = self::available_qty($item, -1);
                            // CurrentPrice = what the buyer currently sees
                            // (StartPrice if the listing was never revised).
                            $ebay_active_price[$iid] = (float)(
                                $item->SellingStatus->CurrentPrice ?? $item->StartPrice ?? -1
                            );
                            // The price CURRENCY, from the same node. A price
                            // without its currency means nothing: comparing
                            // 21.00 SGD with an expected 17.00 USD invents a
                            // gap that does not exist.
                            $ebay_active_currency[$iid] = strtoupper((string)(
                                $item->SellingStatus->CurrentPrice['currencyID']
                                ?? $item->StartPrice['currencyID'] ?? ''
                            ));
                            // The title eBay DISPLAYS. The raw product name
                            // written at publish time lacks the template
                            // prefix and suffix and the 80-character eBay
                            // limit, so it does not describe what is online.
                            $ebay_active_title[$iid] = trim((string)($item->Title ?? ''));
                            // Live end date, free here. Falls back to TimeLeft
                            // (always present, the request sorts on it) when
                            // the short response omits ListingDetails.
                            $lend = LFLISTER_Export::parse_ebay_time(
                                $item->ListingDetails->EndTime ?? null
                            );
                            if ($lend <= 0) {
                                $lend = LFLISTER_Export::end_time_from_time_left($item->TimeLeft ?? null);
                            }
                            $ebay_active_end[$iid] = $lend;
                            $lurl = (string)($item->ListingDetails->ViewItemURL ?? '');
                            $ebay_active_url[$iid] =
                                LFLISTER_Export::view_url_matches_mode($lurl, $listing_mode) ? $lurl : '';
                        }
                    }

                    $total_pages = (int)($response->ActiveList->PaginationResult->TotalNumberOfPages ?? 1);
                    $page++;
                } catch (\Exception $e) {
                    lflister_log("[LaFactory Lister WC] sync_listing_statuses account=$account_id GetMyeBaySelling p$page FAIL: " . $e->getMessage());
                    $page_failure = sprintf('GetMyeBaySelling page %d of %d failed: %s', $page, $total_pages, $e->getMessage());
                    break;
                }
            } while ($page <= $total_pages);

            // If NO page succeeded, the API is down or auth failed for THIS
            // account. Do NOT mark its listings Ended. Skip to the next
            // account without affecting the others.
            if (!$api_call_succeeded) {
                lflister_log("[LaFactory Lister WC] sync_listing_statuses ABORT account=$account_id : 0 successful API page");
                $report['errors'][] = sprintf('account #%d: status pull aborted, %s', $account_id,
                    $page_failure !== '' ? $page_failure : 'no API page succeeded');
                continue;
            }
            // A partial inventory is not an inventory. Rows seen
            // on the pages that did load still get their mirror refreshed below,
            // but no absent row is asked, closed or expired from an incomplete
            // list: every one of them keeps its status until the next tick.
            $inventory_complete = ($page_failure === '');
            if (!$inventory_complete) {
                lflister_log("[LaFactory Lister WC] sync_listing_statuses account=$account_id : incomplete ActiveList, Ended writes suspended for this run ($page_failure)");
                $report['errors'][] = sprintf('account #%d: incomplete status pull, no listing closed (%s)', $account_id, $page_failure);
            }

            // eBay decides whether a listing is alive, in BOTH
            // directions. A row closed here while the item is still on sale
            // there is the worse half of the drift: the merchant keeps selling
            // something WooCommerce has stopped tracking, so stock and price
            // stop being pushed to a live item. Only ever on a complete
            // inventory, for the same reason a partial list closes nothing.
            $account_revived = 0;
            if ($inventory_complete && !empty($db_inactive)) {
                // An ItemID already tracked by an Active row is alive here:
                // the inactive row is a second copy of the same listing (the
                // duplicate cleanup ends such a copy locally), and reopening
                // it would track the item twice.
                $tracked_active = [];
                foreach ($db_active as $listing) {
                    $tracked_active[(string)$listing['ebay_item_id']] = true;
                }
                foreach ($db_inactive as $row) {
                    $iid = (string)$row['ebay_item_id'];
                    if (!isset($ebay_active_ids[$iid])) continue;
                    if (isset($tracked_active[$iid])) continue;
                    $tracked_active[$iid] = true;
                    $fields = ['status' => 'Active', 'last_sync' => time()];
                    $lq = $ebay_active_qty[$iid] ?? -1;
                    if ($lq >= 0) $fields['ebay_quantity'] = $lq;
                    $lp = $ebay_active_price[$iid] ?? -1.0;
                    if ($lp > 0) $fields['ebay_price'] = $lp;
                    $wpdb->update($tbl_listings, $fields, ['id' => (int)$row['id']]);
                    $revived++;
                    $account_revived++;
                    lflister_log(sprintf(
                        '[LaFactory Lister WC] sync_listing_statuses account=%d : listing %s was %s here and Active on eBay, reopened',
                        $account_id, $iid, (string)$row['status']
                    ));
                }
                if ($account_revived > 0) {
                    $report['warnings'][] = sprintf(
                        'account #%d: %d listing(s) were closed here while still live on eBay, reopened',
                        $account_id, $account_revived
                    );
                }
            }

            // Cap on GetItem confirmations per account per run (quota).
            $getitem_budget = 50;
            // A reconciliation run is never silent: without these counters,
            // "the mirror was refreshed" and "the loop did nothing" leave the
            // same (empty) trace.
            $qty_refreshed = 0;
            $price_refreshed = 0;
            $currency_refreshed = 0;
            $end_refreshed = 0;
            $url_refreshed = 0;
            $title_refreshed = 0;
            $stamped = 0;
            // What the GetItem branch learned, so the expiry
            // loop below never closes a row eBay just reported alive, nor a
            // row it could not ask about (budget exhausted, GetItem failed).
            $confirmed_alive = [];
            $getitem_unresolved = []; // item id => budget | failed | no_status | incomplete_list
            foreach ($db_active as $listing) {
                $iid = (string)$listing['ebay_item_id'];
                if (isset($ebay_active_ids[$iid])) {
                    // Still active: refresh the qty mirror if the quantity
                    // changed directly on eBay (external drift). Otherwise the
                    // quota-saving skip in the stock push would believe eBay
                    // is up to date and never correct it.
                    //
                    // eBay just confirmed the listing is alive: this is a
                    // reconciliation, so last_sync is stamped even when nothing
                    // changed (the verified fact is "row confirmed up to date",
                    // not "row modified").
                    $fields = ['last_sync' => time()];
                    $lq = $ebay_active_qty[$iid] ?? -1;
                    if ($lq >= 0 && $lq !== (int)$listing['ebay_quantity']) {
                        $fields['ebay_quantity'] = $lq;
                        $qty_refreshed++;
                    }
                    // The mirror follows eBay for price as for qty.
                    $lp = $ebay_active_price[$iid] ?? -1.0;
                    if ($lp > 0 && ($listing['ebay_price'] === null
                        || abs((float)$listing['ebay_price'] - $lp) > 0.01)) {
                        $fields['ebay_price'] = $lp;
                        $price_refreshed++;
                    }
                    // The currency follows eBay like the price. Without it,
                    // price realignment would compare amounts in two
                    // different currencies.
                    $lc = $ebay_active_currency[$iid] ?? '';
                    if ($lc !== '' && $lc !== strtoupper((string)($listing['currency'] ?? ''))) {
                        $fields['currency'] = $lc;
                        $currency_refreshed++;
                    }
                    // The end date follows eBay like price and quantity.
                    // 60s tolerance: an EndTime derived from TimeLeft moves by
                    // a few seconds on every tick, which is noise, not a change.
                    $le = $ebay_active_end[$iid] ?? 0;
                    if ($le > 0 && abs((int)($listing['listing_end'] ?? 0) - $le) > 60) {
                        $fields['listing_end'] = $le;
                        $end_refreshed++;
                    }
                    // eBay's canonical URL, once it passed the host check.
                    // It takes precedence over a locally derived one.
                    $lu = (string)($ebay_active_url[$iid] ?? '');
                    if ($lu !== '' && $lu !== (string)($listing['ebay_url'] ?? '')) {
                        $fields['ebay_url'] = substr($lu, 0, 512);
                        $url_refreshed++;
                    }
                    // The title follows eBay like price and qty.
                    $lt = (string)($ebay_active_title[$iid] ?? '');
                    if ($lt !== '' && $lt !== (string)($listing['title'] ?? '')) {
                        $fields['title'] = mb_substr($lt, 0, 255);
                        $title_refreshed++;
                    }
                    $stamped++;
                    $wpdb->update($tbl_listings, $fields, ['id' => $listing['id']]);
                    continue;
                }
                // Absent from the ActiveList: do NOT end blindly (propagation
                // lag, pagination gaps). Confirm with GetItem.
                if (!$inventory_complete) {
                    // Absent from a list that is missing pages
                    // means nothing. No GetItem spent, no Ended written.
                    $getitem_unresolved[$iid] = 'incomplete_list';
                    continue;
                }
                $confirmed_ended = null;
                $gi_end = 0;
                if ($getitem_budget > 0) {
                    $getitem_budget--;
                    try {
                        $gi = $client->requestRaw('GetItem', [
                            'ItemID'         => $iid,
                            // ListingDetails in the OutputSelector: this GetItem
                            // is already paid for in quota, and without it the
                            // row would turn Ended without an end date.
                            'OutputSelector' => ['ItemID', 'SellingStatus', 'Quantity', 'QuantityAvailable', 'ListingDetails'],
                        ]);
                        $gi_end = LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->EndTime ?? null);
                        $ls = (string)($gi->Item->SellingStatus->ListingStatus ?? '');
                        if ($ls !== '') {
                            $confirmed_ended = !LFLISTER_Lineage::item_is_live((string)$iid, $ls, $gi_end);
                            if (!$confirmed_ended) {
                                $confirmed_alive[$iid] = true;
                                // ActiveList pagination gap: the listing is
                                // alive. Same reconciliation as above:
                                // last_sync, quantity and price.
                                $fields = ['last_sync' => time()];
                                $giq = self::available_qty($gi->Item, -1);
                                if ($giq >= 0 && $giq !== (int)$listing['ebay_quantity']) {
                                    $fields['ebay_quantity'] = $giq;
                                    $qty_refreshed++;
                                }
                                $gip = (float)($gi->Item->SellingStatus->CurrentPrice ?? -1);
                                if ($gip > 0 && ($listing['ebay_price'] === null
                                    || abs((float)$listing['ebay_price'] - $gip) > 0.01)) {
                                    $fields['ebay_price'] = $gip;
                                    $price_refreshed++;
                                }
                                if ($gi_end > 0 && abs((int)($listing['listing_end'] ?? 0) - $gi_end) > 60) {
                                    $fields['listing_end'] = $gi_end;
                                    $end_refreshed++;
                                }
                                // GetItem is the most reliable URL source: it
                                // is the only call that returns the right host
                                // in sandbox.
                                $giu = (string)($gi->Item->ListingDetails->ViewItemURL ?? '');
                                if ($giu !== '' && $giu !== (string)($listing['ebay_url'] ?? '')
                                    && LFLISTER_Export::view_url_matches_mode($giu, $listing_mode)) {
                                    $fields['ebay_url'] = substr($giu, 0, 512);
                                    $url_refreshed++;
                                }
                                $stamped++;
                                $wpdb->update($tbl_listings, $fields, ['id' => $listing['id']]);
                            }
                        }
                    } catch (\Throwable $e) {
                        $confirmed_ended = null;
                        $gi_end = 0;
                        // Name the refused item, so a purged or foreign item
                        // burning the budget on every tick can be seen.
                        $getitem_unresolved[$iid] = 'failed';
                        lflister_log("[LaFactory Lister WC] sync_listing_statuses account=$account_id GetItem item=$iid FAIL: " . $e->getMessage());
                    }
                    if ($confirmed_ended === null && !isset($getitem_unresolved[$iid])) {
                        $getitem_unresolved[$iid] = 'no_status';
                    }
                } else {
                    // Not asked this run, deferred to the next tick.
                    $getitem_unresolved[$iid] = 'budget';
                }
                if ($confirmed_ended === true) {
                    // eBay's end date is authoritative. When GetItem gives
                    // none, stamp the moment eBay CONFIRMED the end: off by a
                    // few hours, but the row becomes visible to the purge. The
                    // log tells the two cases apart, so an estimate is never
                    // passed off as eBay data.
                    $end_ts = $gi_end > 0 ? (int)$gi_end : time();
                    if ($gi_end <= 0) {
                        lflister_log(sprintf(
                            '[LaFactory Lister WC][listing_end] item=%s ended without EndTime from eBay, stamped at confirmation time %d',
                            $iid, $end_ts
                        ));
                    }
                    $wpdb->update($tbl_listings, [
                        'status'      => 'Ended',
                        'listing_end' => $end_ts,
                        'last_sync'   => time(),
                    ], ['id' => $listing['id']]);
                    $total_ended++;
                }
                // null/false: keep Active, retry on the next tick.
            }

            lflister_log(sprintf(
                '[LaFactory Lister WC] sync_listing_statuses account=%d : %d row(s) confirmed alive (last_sync stamped), %d qty refreshed, %d price refreshed, %d end date refreshed, %d url refreshed, %d title refreshed, live_active=%d, db_active=%d',
                $account_id, $stamped, $qty_refreshed, $price_refreshed, $end_refreshed,
                $url_refreshed, $title_refreshed, count($ebay_active_ids), count($db_active)
            ));
            // What was NOT judged this run, by reason. These rows
            // stay Active on purpose and are asked again on the next tick.
            if (!empty($getitem_unresolved)) {
                $unresolved_by_reason = array_count_values($getitem_unresolved);
                ksort($unresolved_by_reason);
                $unresolved_parts = [];
                foreach ($unresolved_by_reason as $u_reason => $u_n) {
                    $unresolved_parts[] = $u_reason . ' x' . $u_n;
                }
                lflister_log(sprintf(
                    '[LaFactory Lister WC] sync_listing_statuses account=%d : %d absent row(s) kept Active, not judged this run (%s), %d absent row(s) confirmed alive by GetItem',
                    $account_id, count($getitem_unresolved), implode(', ', $unresolved_parts), count($confirmed_alive)
                ));
            }

            // Backfill site_id per listing. GetMyeBaySelling/ActiveList does
            // NOT return <Site>, so the real marketplace is confirmed through
            // GetItem. Capped per account per run (Trading quota): listings
            // with a NULL site converge over several ticks.
            if ($has_site_col) {
                $site_budget = 40;
                $null_site_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT l.id, l.ebay_item_id FROM {$wpdb->prefix}lflister_listings l INNER JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE l.site_id IS NULL AND l.ebay_item_id > 0 AND l.status = 'Active' AND t.account_id = %d ORDER BY l.id DESC LIMIT %d",
                    $account_id,
                    $site_budget
                ), ARRAY_A) ?: [];
                foreach ((array)$null_site_rows as $nrow) {
                    try {
                        $gi = $client->requestRaw('GetItem', [
                            // + ListingDetails: same call, same quota, and it
                            // also returns the exact listing URL along with
                            // its marketplace.
                            'ItemID'         => (string)$nrow['ebay_item_id'],
                            'OutputSelector' => ['ItemID', 'Site', 'ListingDetails'],
                        ]);
                        $nurl = (string)($gi->Item->ListingDetails->ViewItemURL ?? '');
                        if ($nurl !== ''
                            && LFLISTER_Export::view_url_matches_mode($nurl, (string)$listing_mode)) {
                            $wpdb->update($tbl_listings, ['ebay_url' => substr($nurl, 0, 512)],
                                ['id' => (int)$nrow['id']]);
                        }
                        $site_name = isset($gi->Item->Site) ? (string)$gi->Item->Site : '';
                        $resolved  = LFLISTER_DB::site_id_from_name($site_name);
                    } catch (\Throwable $e) {
                        $resolved = null;
                    }
                    if ($resolved !== null) {
                        $wpdb->update($tbl_listings, ['site_id' => $resolved], ['id' => (int)$nrow['id']]);
                    }
                }
            }

            // EXPIRY.
            //
            // A listing that reached its end date must not stay 'Active' in
            // the grid and in the `db_active` count forever. Our own end paths
            // write 'Ended', so 'Active' with a past end date can only come
            // from a natural end.
            //
            // Three guards, because this rule closes listings:
            // 1. nothing if no API page succeeded (guaranteed above by the
            // `continue` on $api_call_succeeded);
            // 2. never a listing present in this run's ActiveList: eBay says
            // it is currently online, which beats a stored date. This protects GTC
            // listings, whose end date eBay pushes back on every renewal;
            // 3. account scope, like the rest of this loop.
            $expired_closed = 0;
            $expired_skipped = 0;
            foreach ($db_active as $listing) {
                $iid = (string)$listing['ebay_item_id'];
                if (isset($ebay_active_ids[$iid])) {
                    continue;
                }
                // This loop reads the listing_end loaded at the
                // start of the run and nothing reopens an Ended row. A row eBay
                // just confirmed alive, a row the GetItem budget never reached,
                // a row whose GetItem failed, and every absent row of an
                // incomplete inventory keep their status: next tick asks again.
                if (isset($confirmed_alive[$iid]) || isset($getitem_unresolved[$iid])) {
                    $expired_skipped++;
                    continue;
                }
                $lend = (int)($listing['listing_end'] ?? 0);
                if ($lend > 0 && $lend < time()) {
                    // The `status = 'Active'` clause matters: the GetItem loop
                    // above may already have closed this row, and counting it
                    // again would make the total wrong.
                    $closed = $wpdb->update($tbl_listings, [
                        'status'    => 'Ended',
                        'last_sync' => time(),
                    ], ['id' => (int)$listing['id'], 'status' => 'Active']);
                    if ($closed) {
                        $expired_closed++;
                        $total_ended++;
                    }
                }
            }
            if ($expired_closed > 0) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][listing_end] account=%d : %d listing(s) closed because their end date had passed',
                    $account_id, $expired_closed
                ));
            }
            if ($expired_skipped > 0) {
                lflister_log(sprintf(
                    '[LaFactory Lister WC][listing_end] account=%d : %d absent listing(s) left Active by the expiry rule (confirmed alive, not asked, or unanswered this run)',
                    $account_id, $expired_skipped
                ));
            }
        }

        // Detect and end duplicates (same product_id+template_id with more
        // than one Active row). Capped at 50 per run to protect the quota.
        // Ending is a push: with the direction eBay -> Woo the run refuses
        // every push, so the duplicates are only counted, never ended.
        if (!empty($processed_account_ids)) {
            $may_end = sanitize_key((string)get_option('lflister_sync_direction', 'bidirectional')) !== 'ebay_to_woo';
            $dup = self::cleanup_duplicate_listings(array_values($processed_account_ids), !$may_end, 50);
            if ($may_end) {
                $total_ended += (int)($dup['ended'] ?? 0);
            }
        }

        $report['revived'] = $revived;

        return $total_ended;
    }

    /**
     * Backfill missing listing end dates from eBay.
     *
     * Rows stored without an end date are invisible to the purge and to the
     * expiry rule. This method reads the end date from eBay, row by row
     * (GetItem, read only), and returns a report with counts.
     *
     * Dry-run by default: count before writing, because usable dates WAKE UP
     * auto-relist (new "expired" candidates) and ENABLE the purge on those
     * rows.
     *
     * @param bool $dry_run true = no UPDATE, return what would be written
     * @param int  $limit   GetItem cap (Trading quota)
     * @param bool $include_ended false = date only Active rows
     */
    public static function backfill_listing_end(bool $dry_run = true, int $limit = 100, bool $include_ended = true): array
    {
        self::assert_sync_context();
        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');

        $statuses = $include_ended ? ['Active', 'Ended'] : ['Active'];
        $limit    = max(1, min(500, $limit));

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.id, l.ebay_item_id, l.status, l.listing_start, l.listing_end,
                    COALESCE(t.account_id, 0) AS account_id,
                    COALESCE(l.site_id, t.site_id, 0) AS site_id
               FROM {$wpdb->prefix}lflister_listings l
               LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
              WHERE (l.listing_end IS NULL OR l.listing_end = 0)
                AND l.ebay_item_id > 0
                AND l.status IN ("
            . implode(',', array_fill(0, count($statuses), '%s'))
            . ")
              ORDER BY l.id DESC
              LIMIT %d",
            ...array_merge($statuses, [$limit])
        ), ARRAY_A);

        $report = [
            'dry_run'        => $dry_run,
            'limit'          => $limit,
            'scanned'        => count((array)$rows),
            'dated'          => 0,
            'still_undated'  => 0,
            'gone'           => 0,
            'errors'         => [],
            'log'            => [],
            'undated_before' => (int)$wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE (listing_end IS NULL OR listing_end = 0) AND ebay_item_id > 0"
            ),
        ];

        $clients = [];
        foreach ((array)$rows as $r) {
            $iid = (string)$r['ebay_item_id'];
            $ck  = (int)$r['account_id'] . ':' . (int)$r['site_id'];
            if (!isset($clients[$ck])) {
                try {
                    // A listing without a known account is never sent on
                    // behalf of the default account.
                    $ck_account = \LFLISTER_OAuth::resolve_account_id(
                        (int)$r['account_id'],
                        'sync audit (item ' . $iid . ')'
                    );
                    if ($ck_account < 0) {
                        throw new \RuntimeException(esc_html((string)($GLOBALS['_lflister_last_ebay_error'] ?? 'ambiguous eBay account')));
                    }
                    $clients[$ck] = \LFLister\Api\ApiClient::fromSettings((int)$r['site_id'], null, $ck_account);
                } catch (\Throwable $e) {
                    $clients[$ck] = false;
                    $report['errors'][] = 'account ' . (int)$r['account_id'] . ': ' . $e->getMessage();
                }
            }
            if ($clients[$ck] === false) {
                $report['still_undated']++;
                $report['log'][] = sprintf('SKIP item=%s : no api client for account %d', $iid, (int)$r['account_id']);
                continue;
            }

            try {
                $gi = $clients[$ck]->requestRaw('GetItem', [
                    'ItemID'         => $iid,
                    // eBay Trading API fields.
                    'OutputSelector' => ['ItemID', 'ListingDetails', 'SellingStatus'],
                ]);
            } catch (\Throwable $e) {
                $msg  = $e->getMessage();
                $gone = (stripos($msg, 'cannot be accessed') !== false)
                     || (stripos($msg, 'has been deleted') !== false)
                     || (stripos($msg, 'Invalid item ID') !== false);
                if ($gone) {
                    $report['gone']++;
                    $report['log'][] = sprintf('GONE item=%s : eBay no longer has this listing', $iid);
                } else {
                    $report['still_undated']++;
                    $report['errors'][] = $iid . ': ' . mb_substr($msg, 0, 120, 'UTF-8');
                }
                continue;
            }

            $end   = LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->EndTime ?? null);
            $start = LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->StartTime ?? null);
            if ($end <= 0) {
                $report['still_undated']++;
                $report['log'][] = sprintf('NO DATE item=%s : eBay returned no EndTime', $iid);
                continue;
            }

            $fields = ['listing_end' => $end];
            if ($start > 0 && (int)$r['listing_start'] <= 0) {
                $fields['listing_start'] = $start;
            }
            if (!$dry_run) {
                $wpdb->update($tbl_l, $fields, ['id' => (int)$r['id']]);
            }
            $report['dated']++;
            $report['log'][] = sprintf('%s item=%s status=%s end=%s',
                $dry_run ? 'WOULD DATE' : 'DATED', $iid, (string)$r['status'],
                gmdate('Y-m-d H:i:s', $end) . ' UTC');
        }

        $report['undated_after'] = (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE (listing_end IS NULL OR listing_end = 0) AND ebay_item_id > 0"
        );

        lflister_log(sprintf(
            '[LaFactory Lister WC][backfill_listing_end] dry_run=%s scanned=%d dated=%d still_undated=%d gone=%d (undated %d -> %d)',
            $dry_run ? 'yes' : 'no', $report['scanned'], $report['dated'],
            $report['still_undated'], $report['gone'],
            $report['undated_before'], $report['undated_after']
        ));

        return $report;
    }

    /**
     * Detect and end duplicate listings, orphan-aware and verify-first.
     *
     * A duplicate = several status=Active rows in the listings table for the
     * same (product_id, MARKETPLACE, account). On eBay that means N distinct
     * ItemIDs live in parallel, which the duplicate listings policy can
     * sanction and which confuses the merchant.
     *
     *   1. ORPHAN-AWARE, grouped by MARKETPLACE. The table has a UNIQUE KEY
     *      (product_id, template_id), so a real duplicate is the same product
     *      on the same site under two different template_ids (or an orphan
     *      row with template_id=0). LEFT JOIN + marketplace resolution in
     *      PHP, then grouping by (product_id, resolved site, account).
     *
     *   2. VERIFY-FIRST. GetItem on each ItemID (quota budget). One row is
     *      kept (live first, otherwise best provenance: templated/recent). A
     *      live loser gets EndItem, then Ended locally; a loser already
     *      offline is Ended locally without an API call. The last survivor
     *      is never touched.
     *
     *   3. THE MARKETPLACE COMES FROM THE TEMPLATE, NOT FROM THE ROW.
     *      `l.site_id` can contradict the template that published the
     *      listing, which would split one duplicate into two groups. Order:
     *      the row's template, then the product's template, then the row
     *      itself (orphans whose product has no template).
     *
     *   4. A DUPLICATE WITH TWO PRICES IS NOT FOR THE MACHINE TO DECIDE.
     *      Keeping "the first live one" would let chance decide the price.
     *      When the live members of a group disagree on price, nothing is
     *      ended: the group goes to `operator_review`. Duplicates with the
     *      same price are still cleaned. `$force_ambiguous` lifts this guard
     *      for an explicit run.
     *
     * Quota caps: $getitem_budget GetItem per run, $max_to_end EndItem per run.
     *
     * @param array $scope_account_ids  Restrict to rows resolved to these accounts.
     * @param bool  $dry_run            true = report only, no API/DB write.
     * @param int   $max_to_end         Max number of listings ended per run.
     * @param bool  $force_ambiguous    true = also end groups whose prices
     *                                  diverge (merchant decision).
     * @return array  ['groups','to_end','ended','dry_run','details','operator_review']
     */
    public static function cleanup_duplicate_listings(
        array $scope_account_ids = [],
        bool $dry_run = false,
        int $max_to_end = 50,
        bool $force_ambiguous = false
    ): array {
        self::assert_sync_context();
        global $wpdb;
        $tbl_listings = LFLISTER_DB::table('listings');

        $has_site_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='site_id'"
        );

        // Load ALL Active rows (orphans included), resolve site_id and
        // account_id in PHP on 3 levels, then group by (product_id, resolved
        // site). Orphans (template_id=0) sort after templated rows, most
        // recent first, so a templated row is kept.
        if ($has_site_col) {
            $rows = $wpdb->get_results(
                "SELECT l.id, l.product_id, l.ebay_item_id, l.template_id,
                        l.listing_start, l.last_sync, l.ebay_price, l.site_id AS listing_site_id,
                        t.site_id    AS template_site_id,
                        t.account_id AS template_account_id
                 FROM {$wpdb->prefix}lflister_listings l
                 LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
                 WHERE l.status = 'Active' AND l.ebay_item_id > 0
                 ORDER BY l.product_id ASC, (l.template_id = 0) ASC,
                          l.listing_start DESC, l.last_sync DESC, l.id DESC",
                ARRAY_A
            ) ?: [];
        } else {
            $rows = $wpdb->get_results(
                "SELECT l.id, l.product_id, l.ebay_item_id, l.template_id,
                        l.listing_start, l.last_sync, l.ebay_price, NULL AS listing_site_id,
                        t.site_id    AS template_site_id,
                        t.account_id AS template_account_id
                 FROM {$wpdb->prefix}lflister_listings l
                 LEFT JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
                 WHERE l.status = 'Active' AND l.ebay_item_id > 0
                 ORDER BY l.product_id ASC, (l.template_id = 0) ASC,
                          l.listing_start DESC, l.last_sync DESC, l.id DESC",
                ARRAY_A
            ) ?: [];
        }

        // Map product_id -> [site, account] of the product's default template
        // (postmeta _lflister_template_id), to resolve orphan rows.
        $prod_tpl = [];
        $pids = array_values(array_unique(array_map(fn($r) => (int)$r['product_id'], $rows)));
        if (!empty($pids)) {
            $maps = $wpdb->get_results($wpdb->prepare(
                "SELECT pm.post_id AS product_id, t.site_id, t.account_id
                 FROM {$wpdb->postmeta} pm
                 JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = CAST(pm.meta_value AS UNSIGNED)
                 WHERE pm.meta_key = '_lflister_template_id' AND pm.post_id IN ("
                . implode(',', array_fill(0, count($pids), '%d'))
                . ")",
                ...$pids
            ), ARRAY_A) ?: [];
            foreach ($maps as $m) {
                $prod_tpl[(int)$m['product_id']] = [
                    'site'    => $m['site_id'] !== null ? (int)$m['site_id'] : null,
                    'account' => $m['account_id'] !== null ? (int)$m['account_id'] : null,
                ];
            }
        }

        $scope   = array_map('intval', $scope_account_ids);
        $grouped = [];
        foreach ($rows as $r) {
            // Marketplace resolution by actual RELIABILITY. A listing's site
            // is decided at AddItem, so by the template that published it.
            // `l.site_id` is a derived field that can contradict its own
            // template, and trusting it first would create ghost groups that
            // hide a real duplicate.
            // 1. site of the ROW's template (publishing authority),
            // 2. site of the template LINKED TO THE PRODUCT (_lflister_template_id),
            // 3. site stored on the row, last resort for an orphan whose
            // product has no template.
            // site_id 0 (US) is a VALID value, hence the !== null tests.
            $pid = (int)$r['product_id'];
            if ($r['template_site_id'] !== null) {
                $site = (int)$r['template_site_id'];
            } elseif (isset($prod_tpl[$pid]) && $prod_tpl[$pid]['site'] !== null) {
                $site = $prod_tpl[$pid]['site'];
            } elseif ($r['listing_site_id'] !== null) {
                $site = (int)$r['listing_site_id'];
            } else {
                continue; // Unknown marketplace: cannot be deduplicated.
            }

            // Resolved account that drives the API call.
            $acc = null;
            if ($r['template_account_id'] !== null) {
                $acc = (int)$r['template_account_id'];
            } elseif (isset($prod_tpl[$pid]) && $prod_tpl[$pid]['account'] !== null) {
                $acc = $prod_tpl[$pid]['account'];
            }
            // "Default account" (0) is the single connected account, as for the
            // stock push: left at 0, one seller would split into two groups.
            if ($acc !== null) {
                $acc = LFLISTER_OAuth::listing_account_id($acc);
            }
            if (!empty($scope) && ($acc === null || !in_array($acc, $scope, true))) {
                continue;
            }

            // Two accounts (production and sandbox, or two sellers) may
            // legitimately list the same product on the same site.
            $key = $pid . '|' . $site . '|' . ($acc === null ? 'none' : (int)$acc);
            $grouped[$key][] = [
                'id'           => (int)$r['id'],
                'ebay_item_id' => (string)$r['ebay_item_id'],
                'template_id'  => (int)$r['template_id'],
                'site_id'      => $site,
                'account_id'   => $acc,
                'db_price'     => $r['ebay_price'] !== null ? (float)$r['ebay_price'] : null,
            ];
        }

        $dup_groups = array_filter($grouped, fn($g) => count($g) > 1);

        $stats = [
            'groups'  => count($dup_groups),
            'to_end'  => 0,
            'ended'   => 0,
            'dry_run' => $dry_run,
            'details' => [],
            // Groups the machine refuses to decide on its own.
            'operator_review' => [],
        ];

        $getitem_budget = 80;
        $total_to_end   = 0;
        $clients        = []; // ApiClient + credentials memoized per "account|site".

        foreach ($dup_groups as $group_key => $group_rows) {
            if ($total_to_end >= $max_to_end) break;
            $group_pid = (int)explode('|', $group_key)[0];

            // GetItem on each ItemID: true=live, false=offline, null=unknown.
            // The live price is read TOO: it decides whether the machine may
            // settle the group (guard below).
            $live  = [];
            $price = [];
            foreach ($group_rows as $row) {
                $price[$row['id']] = $row['db_price']; // Fallback when GetItem returns nothing.
                if ($row['account_id'] === null) { $live[$row['id']] = null; continue; }
                if ($getitem_budget <= 0)        { $live[$row['id']] = null; continue; }
                $getitem_budget--;
                $ck = $row['account_id'] . '|' . $row['site_id'];
                try {
                    if (!isset($clients[$ck])) {
                        $cl = \LFLister\Api\ApiClient::fromAccount(
                            (int)$row['account_id'], null, (int)$row['site_id']
                        );
                        $clients[$ck] = ['client' => $cl, 'creds' => $cl->credentialsXml()];
                    }
                    $gi = $clients[$ck]['client']->requestRaw('GetItem', [
                        'ItemID'         => (string)$row['ebay_item_id'],
                        'OutputSelector' => ['ItemID', 'SellingStatus', 'StartPrice', 'ListingDetails'],
                    ]);
                    $ls = (string)($gi->Item->SellingStatus->ListingStatus ?? '');
                    $live[$row['id']] = ($ls !== '')
                        ? LFLISTER_Lineage::item_is_live((string)$row['ebay_item_id'], $ls, LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->EndTime ?? null))
                        : null;
                    $sp = (string)($gi->Item->StartPrice ?? '');
                    if ($sp !== '') {
                        $price[$row['id']] = (float)$sp;
                    }
                } catch (\Throwable $e) {
                    $live[$row['id']] = null;
                }
            }

            // Decision guard. Two live listings of the same product on the
            // same marketplace at TWO PRICES are a business decision, not an
            // automatic cleanup. Report it to the merchant and touch nothing.
            $live_prices = [];
            foreach ($group_rows as $row) {
                if ($live[$row['id']] !== true) continue;
                $p = $price[$row['id']];
                if ($p === null) continue;
                $live_prices[number_format((float)$p, 2, '.', '')] = true;
            }
            if (!$force_ambiguous && count($live_prices) > 1) {
                $stats['operator_review'][] = [
                    'reason'     => 'price_divergence',
                    'product_id' => $group_pid,
                    'site_id'    => (int)$group_rows[0]['site_id'],
                    'prices'     => array_keys($live_prices),
                    'listings'   => array_map(static function ($row) use ($live, $price) {
                        return [
                            'ebay_item_id' => (string)$row['ebay_item_id'],
                            'template_id'  => (int)$row['template_id'],
                            'live'         => $live[$row['id']],
                            'price'        => $price[$row['id']],
                        ];
                    }, array_values($group_rows)),
                ];
                continue;
            }

            // Survivor: first live row (already sorted best provenance
            // first), otherwise the best provenance (rows[0]).
            $keep = null;
            foreach ($group_rows as $row) {
                if ($live[$row['id']] === true) { $keep = $row; break; }
            }
            if ($keep === null) $keep = $group_rows[0];

            $detail = [
                'product_id' => $group_pid,
                'site_id'    => (int)$keep['site_id'],
                'kept'       => (string)$keep['ebay_item_id'],
                'kept_tpl'   => (int)$keep['template_id'],
                'kept_price' => $price[$keep['id']],
                'ended_ebay' => [],
                'ended_db'   => [],
                'skipped'    => [],
            ];

            foreach ($group_rows as $row) {
                if ($row['id'] === $keep['id']) continue;
                if ($total_to_end >= $max_to_end) break;
                $verdict = $live[$row['id']];
                if ($verdict === null) {
                    $detail['skipped'][] = (string)$row['ebay_item_id'];
                    continue;
                }
                // Two rows on the survivor's ItemID are one listing tracked
                // twice: EndItem on it would end the listing kept.
                $ends_on_ebay = $verdict === true && (string)$row['ebay_item_id'] !== (string)$keep['ebay_item_id'];
                if ($dry_run) {
                    $total_to_end++;
                    if ($ends_on_ebay) $detail['ended_ebay'][] = (string)$row['ebay_item_id'];
                    else               $detail['ended_db'][]   = (string)$row['ebay_item_id'];
                    continue;
                }
                if ($ends_on_ebay && $row['account_id'] !== null) {
                    // A live loser is locally ended only after EndItem ACK or
                    // an explicit eBay already-ended response.
                    $account_id = (int)$row['account_id'];
                    $ck  = $account_id . '|' . $row['site_id'];
                    $iid = (string)$row['ebay_item_id'];
                    if (self::claim_mutation_lock('account:' . $account_id) === null) {
                        $detail['skipped'][] = $iid;
                        $detail['end_errors'][] = $iid . ': mutation busy';
                        continue;
                    }
                    try {
                        $creds = $clients[$ck]['creds'] ?? '';
                        $xml = '<?xml version="1.0" encoding="utf-8"?>'
                            . '<EndItemRequest xmlns="urn:ebay:apis:eBLBaseComponents">'
                            . $creds
                            . '<ItemID>' . htmlspecialchars($iid, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</ItemID>'
                            . '<EndingReason>NotAvailable</EndingReason>'
                            . '</EndItemRequest>';
                        [$remote_ok, $remote_response] = $clients[$ck]['client']->rawRequest(
                            'EndItem',
                            $xml,
                            (int)$row['site_id']
                        );
                        if (!$remote_ok && !LFLISTER_Export::end_response_is_ended($remote_response)) {
                            $detail['skipped'][] = $iid;
                            $detail['end_errors'][] = $iid . ': eBay did not confirm EndItem';
                            continue;
                        }
                    } catch (\Throwable $e) {
                        $detail['skipped'][] = $iid;
                        $detail['end_errors'][] = $iid . ': ' . $e->getMessage();
                        continue;
                    }
                    $detail['ended_ebay'][] = $iid;
                } else {
                    // A loser already absent remotely can be ended locally.
                    $detail['ended_db'][] = (string)$row['ebay_item_id'];
                }
                $updated = $wpdb->update($tbl_listings, [
                    'status'      => 'Ended',
                    'listing_end' => time(),
                    'last_sync'   => time(),
                ], ['id' => (int)$row['id']]);
                $stored_status = (string)$wpdb->get_var($wpdb->prepare(
                    "SELECT status FROM {$wpdb->prefix}lflister_listings WHERE id = %d",
                    (int)$row['id']
                ));
                if ($updated === false || $stored_status !== 'Ended') {
                    $detail['end_errors'][] = (string)$row['ebay_item_id'] . ': local mirror update failed';
                    continue;
                }
                $stats['ended']++;
                $total_to_end++;
            }

            $stats['details'][] = $detail;
        }
        $stats['to_end'] = $total_to_end;
        return $stats;
    }

    /**
     * Audit local DB <-> live eBay. Read-only.
     *
     * For each connected account (LFLISTER_OAuth::get_accounts), queries eBay
     * (GetMyeBaySelling ActiveList, paginated), lists the live active
     * listings and compares them with the listings table: live_only /
     * db_only_active / qty_mismatch / price_mismatch.
     *
     * sync_listing_statuses only reconciles statuses (Active/Ended), not
     * qty/price. When the plugin is the only tool writing listings, any
     * DB/live gap is a defect, so the audit fails hard.
     *
     * @return array  ['verdict'=>'OK|FAIL|ERROR', 'accounts'=>[...]]
     */
    public static function audit_sync(): array
    {
        self::assert_sync_context();
        global $wpdb;
        $accounts = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
        if (empty($accounts)) {
            return ['ts' => gmdate('c'), 'verdict' => 'ERROR',
                    'summary' => 'no oauth accounts connected', 'accounts' => []];
        }
        $has_seller_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='seller_id'"
        );
        $global_fail = false;
        $audit = [];
        foreach ($accounts as $acc) {
            $entry = [
                'account_id' => (int)($acc['account_id'] ?? 0),
                'seller_id'  => (string)($acc['seller_id'] ?? ''),
                'site_id'    => (int)($acc['site_id'] ?? 0),
                'is_default' => (string)($acc['is_default'] ?? 'N') === 'Y' ? 1 : 0,
                'live_active' => 0, 'live_qty_total' => 0, 'db_active' => 0,
                'live_only_item_ids' => [], 'db_only_active_ids' => [],
                'qty_mismatches' => [], 'price_mismatches' => [], 'errors' => [],
            ];
            // The local side is scoped to this account (by seller_id when
            // available, otherwise through the template's account_id, like
            // sync_listing_statuses). The live side is scoped to the account
            // by construction (GetMyeBaySelling uses one token), so an
            // unscoped local count would report drift that does not exist.
            // An audit that cries wolf is worse than no audit.
            //
            // db_active_unscoped keeps the table-wide count, so the
            // difference is visible in the report.
            if ($has_seller_col && $entry['seller_id']) {
                $entry['db_scope'] = 'seller_id';
                $db_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT id, ebay_item_id, status, ebay_quantity, ebay_price, listing_end FROM {$wpdb->prefix}lflister_listings WHERE seller_id = %s",
                    $entry['seller_id']), ARRAY_A);
            } else {
                $entry['db_scope'] = 'template.account_id';
                $db_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT l.id, l.ebay_item_id, l.status, l.ebay_quantity, l.ebay_price, l.listing_end FROM {$wpdb->prefix}lflister_listings l JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE t.account_id = %d",
                    $entry['account_id']), ARRAY_A);
            }
            // Table-wide count, all accounts together, for comparison.
            $entry['db_active_unscoped'] = (int)$wpdb->get_var(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings WHERE status = 'Active'"
            );
            $db_by_item = [];
            foreach ($db_rows as $r) {
                $db_by_item[(string)$r['ebay_item_id']] = $r;
                if ($r['status'] === 'Active') $entry['db_active']++;
            }
            // Audit only the environment of the account's listing_mode. A
            // user OAuth token is valid in one environment only; querying the
            // other one would only add 'Validation of the authentication token
            // failed' errors to the report. 'P' = production only, 'S' (or
            // default) = sandbox only.
            $envs_tried = [];
            $live_by_item = [];
            $audit_envs  = (($acc['listing_mode'] ?? 'S') === 'P') ? [false] : [true];
            foreach ($audit_envs as $force_sandbox) {
                $env_label = $force_sandbox ? 'sandbox' : 'prod';
                try {
                    $client = \LFLister\Api\ApiClient::fromAccount(
                        $entry['account_id'], $force_sandbox, (int)$entry['site_id']
                    );
                } catch (\Throwable $e) {
                    $entry['errors'][] = "ApiClient {$env_label}: " . $e->getMessage();
                    continue;
                }
                $env_count = 0;
                for ($page = 1; $page <= 20; $page++) {
                    try {
                        $resp = $client->requestRaw('GetMyeBaySelling', [
                            'ActiveList' => ['Include' => 'true',
                                'Pagination' => ['EntriesPerPage' => 200, 'PageNumber' => $page],
                                'Sort' => 'TimeLeft'],
                        ]);
                    } catch (\Throwable $e) {
                        $entry['errors'][] = "GetMyeBaySelling {$env_label} p{$page}: " . $e->getMessage();
                        $global_fail = true;
                        break;
                    }
                    if (!empty($resp->ActiveList->ItemArray->Item)) {
                        foreach ($resp->ActiveList->ItemArray->Item as $it) {
                            $iid = (string)$it->ItemID;
                            if (LFLISTER_Lineage::ended_by_ebay($iid)) {
                                $entry['refused_as_ended_ids'][] = $iid;
                                continue;
                            }
                            $live_by_item[$iid] = [
                                'env'   => $env_label,
                                'qty'   => self::available_qty($it, 0),
                                'price' => (float)($it->SellingStatus->CurrentPrice ?? ($it->StartPrice ?? 0)),
                            ];
                            $env_count++;
                        }
                    }
                    $total = (int)($resp->ActiveList->PaginationResult->TotalNumberOfPages ?? 1);
                    if ($page >= $total) break;
                }
                $envs_tried[$env_label] = $env_count;
            }
            $entry['envs_tried'] = $envs_tried;
            $entry['live_active']    = count($live_by_item);
            $entry['live_qty_total'] = array_sum(array_map(fn($x) => $x['qty'], $live_by_item));
            foreach ($live_by_item as $iid => $it) {
                if (!isset($db_by_item[$iid]) || $db_by_item[$iid]['status'] !== 'Active') {
                    $entry['live_only_item_ids'][] = ['ebay_item_id' => $iid, 'env' => $it['env']];
                    continue;
                }
                $row = $db_by_item[$iid];
                if ((int)$row['ebay_quantity'] !== (int)$it['qty']) {
                    $entry['qty_mismatches'][] = ['ebay_item_id' => $iid, 'env' => $it['env'],
                        'db_qty' => (int)$row['ebay_quantity'], 'live_qty' => (int)$it['qty']];
                }
                // The ActiveList carries no price for a multi-variation
                // listing: 0 is unknown (eBay's floor is 0.99), not a gap.
                if ((float)$it['price'] > 0 && abs((float)$row['ebay_price'] - (float)$it['price']) > 0.01) {
                    $entry['price_mismatches'][] = ['ebay_item_id' => $iid, 'env' => $it['env'],
                        'db_price' => (float)$row['ebay_price'], 'live_price' => (float)$it['price']];
                }
            }
            // "Active locally, absent from eBay's ActiveList" covers several
            // situations. Each row is probed (GetItem, capped budget) and the
            // result is NAMED, so the screen shows a readable reason:
            // expired                  - end date passed, the listing ran its course
            // live_outside_active_list - eBay says it is live: inconsistency on eBay's side
            // gone                     - eBay does not know it: real local drift
            // unverified               - budget exhausted or call failed, no conclusion
            $probe_budget = 25;
            $probe_client = null;
            $acc_sandbox  = (($acc['listing_mode'] ?? 'S') !== 'P');
            foreach ($db_by_item as $iid => $row) {
                if ($row['status'] !== 'Active' || isset($live_by_item[$iid])) {
                    continue;
                }
                $item = [
                    'ebay_item_id' => (string)$iid,
                    'verdict'      => 'unverified',
                    'listing_end'  => (int)($row['listing_end'] ?? 0),
                    'ebay_status'  => '',
                ];

                if ($probe_client === null) {
                    try {
                        $probe_client = \LFLister\Api\ApiClient::fromAccount(
                            $entry['account_id'], $acc_sandbox, (int)$entry['site_id']
                        );
                    } catch (\Throwable $e) {
                        $probe_client = false;
                        $entry['errors'][] = 'ApiClient probe: ' . $e->getMessage();
                    }
                }

                if ($probe_client && $probe_budget > 0) {
                    $probe_budget--;
                    try {
                        $gi = $probe_client->requestRaw('GetItem', [
                            'ItemID'         => (string)$iid,
                            'OutputSelector' => ['ItemID', 'SellingStatus', 'ListingDetails'],
                        ]);
                        $end = LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->EndTime ?? null);
                        $item['ebay_status'] = (string)($gi->Item->SellingStatus->ListingStatus ?? '');
                        if ($end > 0) {
                            $item['listing_end']   = $end;
                            $item['ebay_end_time'] = (string)($gi->Item->ListingDetails->EndTime ?? '');
                        }
                        if ($end > 0 && $end < time()) {
                            $item['verdict'] = 'expired';
                        } elseif ($item['ebay_status'] === 'Active') {
                            $item['verdict'] = 'live_outside_active_list';
                        } elseif ($item['ebay_status'] !== '') {
                            $item['verdict'] = 'gone';
                        }
                        // These listings are outside the ActiveList price
                        // comparison, so their price is compared here, or
                        // price_mismatches would look clean without checking them.
                        $live_price = (float)($gi->Item->SellingStatus->CurrentPrice
                            ?? ($gi->Item->StartPrice ?? 0));
                        if ($live_price > 0
                            && abs((float)$row['ebay_price'] - $live_price) > 0.01) {
                            $entry['price_mismatches'][] = [
                                'ebay_item_id' => (string)$iid,
                                'env'          => $acc_sandbox ? 'sandbox' : 'prod',
                                'db_price'     => (float)$row['ebay_price'],
                                'live_price'   => $live_price,
                                'source'       => 'GetItem',
                            ];
                        }
                    } catch (\Throwable $e) {
                        $msg  = $e->getMessage();
                        $gone = (stripos($msg, 'cannot be accessed') !== false)
                             || (stripos($msg, 'has been deleted') !== false)
                             || (stripos($msg, 'Invalid item ID') !== false);
                        $item['verdict'] = $gone ? 'gone' : 'unverified';
                        $item['error']   = mb_substr($msg, 0, 120, 'UTF-8');
                    }
                } elseif ($probe_budget <= 0) {
                    $item['error'] = 'probe budget exhausted';
                }

                // Fallback without a call: a past local end date is enough to
                // say "expired", even when eBay could not be asked.
                if ($item['verdict'] === 'unverified'
                    && $item['listing_end'] > 0 && $item['listing_end'] < time()) {
                    $item['verdict'] = 'expired';
                }

                $entry['db_only_active_ids'][] = $item;
            }
            if ($entry['live_only_item_ids'] || $entry['db_only_active_ids']
                || $entry['qty_mismatches'] || $entry['price_mismatches'] || $entry['errors']) {
                $global_fail = true;
            }
            $entry['total_live_only'] = count($entry['live_only_item_ids']);
            $entry['total_db_only']   = count($entry['db_only_active_ids']);
            $entry['live_only_item_ids'] = array_slice($entry['live_only_item_ids'], 0, 50);
            $entry['db_only_active_ids'] = array_slice($entry['db_only_active_ids'], 0, 50);
            $entry['qty_mismatches']     = array_slice($entry['qty_mismatches'], 0, 50);
            $entry['price_mismatches']   = array_slice($entry['price_mismatches'], 0, 50);

            // The ItemID must be clickable and point where the listing
            // ACTUALLY lives: sandbox and production use different domains.
            $acc_env = $acc_sandbox ? 'sandbox' : 'prod';
            foreach (['live_only_item_ids', 'db_only_active_ids'] as $bucket_key) {
                foreach ($entry[$bucket_key] as &$bucket_item) {
                    $env = (string)($bucket_item['env'] ?? $acc_env);
                    $bucket_item['env'] = $env;
                    $bucket_item['url'] = ($env === 'sandbox'
                        ? 'https://www.sandbox.ebay.com/itm/'
                        : 'https://www.ebay.com/itm/') . (string)$bucket_item['ebay_item_id'];
                }
                unset($bucket_item);
            }

            $audit[] = $entry;
        }

        // Rows that could NOT be attached to an account must show. A row whose
        // template_id joins no template (orphans imported with template_id=0)
        // falls outside every account's scope; hiding it would skew the totals
        // the other way.
        $unscoped = (int)$wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings l LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE l.ebay_item_id > 0 AND t.template_id IS NULL"
        );

        // Internal consistency check. An Active row whose site_id contradicts
        // its template's is a data anomaly that can hide a real duplicate. It
        // is ALWAYS counted and named in the summary. It deliberately does not
        // change the global `verdict`: it is a local data defect, not a
        // DB <-> eBay gap.
        $site_mismatch = self::listing_site_id_mismatches(50);

        return ['ts' => gmdate('c'), 'verdict' => $global_fail ? 'FAIL' : 'OK',
            'summary' => sprintf(
                '%d account(s) audited, fail=%s, unscoped_listings=%d, site_id_mismatches=%d',
                count($audit), $global_fail ? 'true' : 'false', $unscoped,
                $site_mismatch['count']),
            'unscoped_listings' => $unscoped,
            'site_id_mismatches' => $site_mismatch,
            'accounts' => $audit];
    }

    /**
     * Active rows whose site_id contradicts their template.
     *
     * A listing is published BY a template, on that template's marketplace.
     * A row of a site_id=0 template that carries site_id 216 is an internal
     * contradiction: one of the two fields is wrong, and it is the row's
     * (a derived field).
     *
     * This is not cosmetic: grouping duplicates on this field would let a
     * wrong site_id hide a real duplicate.
     *
     * Read-only: this REPORTS, it does not correct. Rewriting the site_id of a
     * live row stays a manual merchant action.
     *
     * @param int $limit  Max number of detailed rows returned.
     * @return array ['count' => int, 'rows' => array]
     */
    public static function listing_site_id_mismatches(int $limit = 50): array
    {
        global $wpdb;

        $has_site_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='site_id'"
        );
        if (!$has_site_col) {
            return ['count' => 0, 'rows' => []];
        }

        $rows = $wpdb->get_results(
            "SELECT l.id, l.product_id, l.ebay_item_id, l.template_id,
                    l.site_id AS listing_site_id, t.site_id AS template_site_id,
                    t.account_id, t.name AS template_name
             FROM {$wpdb->prefix}lflister_listings l
             JOIN {$wpdb->prefix}lflister_templates t ON t.template_id = l.template_id
             WHERE l.status = 'Active' AND l.ebay_item_id > 0
               AND l.site_id IS NOT NULL AND t.site_id IS NOT NULL
               AND l.site_id <> t.site_id
             ORDER BY l.product_id ASC",
            ARRAY_A
        ) ?: [];

        return [
            'count' => count($rows),
            'rows'  => array_map(static function ($r) {
                return [
                    'listing_id'       => (int)$r['id'],
                    'product_id'       => (int)$r['product_id'],
                    'ebay_item_id'     => (string)$r['ebay_item_id'],
                    'template_id'      => (int)$r['template_id'],
                    'template_name'    => (string)$r['template_name'],
                    'account_id'       => (int)$r['account_id'],
                    'listing_site_id'  => (int)$r['listing_site_id'],
                    'template_site_id' => (int)$r['template_site_id'],
                ];
            }, array_slice($rows, 0, max(1, $limit))),
        ];
    }

    /**
     * Verify every ItemID from a confirmation against the exact account.
     *
     * This is deliberately GetItem-based. A selected ItemID must never be
     * inferred from a later GetMyeBaySelling page or silently disappear.
     */
    private static function verify_reconcile_item_ids(int $account_id, array $item_ids): array
    {
        $report = [
            'requested_item_ids'  => array_values($item_ids),
            'verified_item_ids'   => [],
            'unresolved_item_ids' => [],
            'failed_item_ids'     => [],
            'errors'              => [],
            'details'             => [],
        ];
        $account = LFLISTER_OAuth::get_account($account_id);
        if ($account_id <= 0 || !$account) {
            $report['failed_item_ids'] = array_values($item_ids);
            $report['errors'][] = __('The selected eBay account no longer exists.', 'lafactory-lister-for-ebay');
            return $report;
        }

        try {
            $client = \LFLister\Api\ApiClient::fromAccount(
                $account_id,
                null,
                (int)($account['site_id'] ?? 0)
            );
        } catch (\Throwable $e) {
            $report['failed_item_ids'] = array_values($item_ids);
            $report['errors'][] = $e->getMessage();
            return $report;
        }

        foreach ($item_ids as $item_id) {
            try {
                $response = $client->requestRaw('GetItem', [
                    'ItemID'      => $item_id,
                    'DetailLevel' => 'ReturnAll',
                    'OutputSelector' => [
                        'ItemID',
                        'SellingStatus',
                        'ListingDetails',
                    ],
                ]);
                $item = $response->Item ?? null;
                $returned_item_id = trim((string)($item->ItemID ?? ''));
                $remote_status = trim((string)($item->SellingStatus->ListingStatus ?? ''));
                if (!$item || $returned_item_id !== (string)$item_id || $remote_status === '') {
                    throw new \RuntimeException(esc_html('GetItem did not return the exact selected listing.'));
                }
                if (!LFLISTER_Lineage::item_is_live((string)$item_id, $remote_status, LFLISTER_Export::parse_ebay_time($item->ListingDetails->EndTime ?? null))) {
                    $report['unresolved_item_ids'][] = (string)$item_id;
                    $report['details'][] = [
                        'ebay_item_id' => (string)$item_id,
                        'reason'       => 'not_active',
                    ];
                    continue;
                }
                $report['verified_item_ids'][] = (string)$item_id;
            } catch (\Throwable $e) {
                $report['failed_item_ids'][] = (string)$item_id;
                $report['errors'][] = sprintf('Item %s: %s', (string)$item_id, $e->getMessage());
                $report['details'][] = [
                    'ebay_item_id' => (string)$item_id,
                    'reason'       => 'get_item_failed',
                    'error'        => $e->getMessage(),
                ];
            }
        }

        foreach (['verified_item_ids', 'unresolved_item_ids', 'failed_item_ids'] as $field) {
            $report[$field] = array_values(array_unique(array_map('strval', $report[$field])));
        }
        return $report;
    }

    /**
     * Reconcile live eBay listings into the local mirror.
     *
     * A confirmed whitelist first receives one exact GetItem per ItemID. The
     * enumerated implementation then persists only the verified active subset,
     * and this wrapper makes every stale or failed choice explicit.
     */
    public static function reconcile_live_listings(
        int $account_id = 0,
        bool $dry_run = false,
        array $only_item_ids = []
    ): array {
        $only_item_ids = self::strict_ebay_item_ids($only_item_ids);

        if ($dry_run) {
            return self::reconcile_live_listings_enumerated($account_id, true, $only_item_ids);
        }
        if (empty($only_item_ids)) {
            throw new \InvalidArgumentException(
                esc_html__('A non-preview reconciliation requires at least one confirmed eBay ItemID.', 'lafactory-lister-for-ebay')
            );
        }

        self::assert_sync_context();
        if (self::claim_mutation_lock('account:' . $account_id) === null) {
            throw new \InvalidArgumentException(
                esc_html__('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay')
            );
        }
        $verification = self::verify_reconcile_item_ids($account_id, $only_item_ids);
        $verified = (array)$verification['verified_item_ids'];
        if (empty($verified)) {
            $status = self::STATUS_ERROR;
            return [
                'ts'                  => gmdate('c'),
                'dry_run'             => false,
                'status'              => $status,
                'partial'             => false,
                'requested_item_ids'  => $only_item_ids,
                'verified_item_ids'   => [],
                'changed_item_ids'    => [],
                'unchanged_item_ids'  => [],
                'unresolved_item_ids' => (array)$verification['unresolved_item_ids'],
                'failed_item_ids'     => (array)$verification['failed_item_ids'],
                'errors'              => (array)$verification['errors'],
                'accounts'            => [[
                    'account_id'       => $account_id,
                    'inserted'         => 0,
                    'reactivated'      => 0,
                    'errors'           => (array)$verification['errors'],
                    'details'          => (array)$verification['details'],
                    'requested_item_ids'  => $only_item_ids,
                    'verified_item_ids'   => [],
                    'changed_item_ids'    => [],
                    'unchanged_item_ids'  => [],
                    'unresolved_item_ids' => (array)$verification['unresolved_item_ids'],
                    'failed_item_ids'     => (array)$verification['failed_item_ids'],
                ]],
                'summary' => 'no confirmed listing was eligible for reconciliation',
            ];
        }

        $report = self::reconcile_live_listings_enumerated($account_id, false, $verified);
        $changed = [];
        $unchanged = [];
        $unresolved = (array)$verification['unresolved_item_ids'];
        $failed = (array)$verification['failed_item_ids'];
        $errors = (array)$verification['errors'];
        foreach ((array)($report['accounts'] ?? []) as $index => $entry) {
            $entry_changed = array_values(array_unique(array_map(
                'strval',
                (array)($entry['changed_item_ids'] ?? [])
            )));
            $entry_unresolved = array_values(array_unique(array_map(
                'strval',
                (array)($entry['unresolved_item_ids'] ?? [])
            )));
            $entry_unchanged = array_values(array_unique(array_map(
                'strval',
                (array)($entry['unchanged_item_ids'] ?? [])
            )));
            $entry_failed = array_values(array_unique(array_map(
                'strval',
                (array)($entry['failed_item_ids'] ?? [])
            )));
            $changed = array_merge($changed, $entry_changed);
            $unchanged = array_merge($unchanged, $entry_unchanged);
            $unresolved = array_merge($unresolved, $entry_unresolved);
            $failed = array_merge($failed, $entry_failed);
            $errors = array_merge($errors, (array)($entry['errors'] ?? []));
            $report['accounts'][$index]['requested_item_ids'] = $only_item_ids;
            $report['accounts'][$index]['verified_item_ids'] = $verified;
            $report['accounts'][$index]['changed_item_ids'] = $entry_changed;
            $report['accounts'][$index]['unchanged_item_ids'] = $entry_unchanged;
            $report['accounts'][$index]['unresolved_item_ids'] = $entry_unresolved;
            $report['accounts'][$index]['failed_item_ids'] = $entry_failed;
        }

        $changed = array_values(array_unique(array_map('strval', $changed)));
        $unchanged = array_values(array_unique(array_map('strval', $unchanged)));
        $failed = array_values(array_unique(array_map('strval', $failed)));
        $unresolved = array_values(array_unique(array_merge(
            array_map('strval', $unresolved),
            array_diff(array_map('strval', $verified), $changed, $unchanged, $failed)
        )));
        $has_problem = !empty($errors) || !empty($failed) || !empty($unresolved);
        $report['status'] = $has_problem
            ? ((!empty($changed) || !empty($unchanged)) ? self::STATUS_WARNING : self::STATUS_ERROR)
            : self::STATUS_OK;
        $report['partial'] = $report['status'] === self::STATUS_WARNING;
        $report['requested_item_ids'] = $only_item_ids;
        $report['verified_item_ids'] = array_values(array_unique(array_map('strval', $verified)));
        $report['changed_item_ids'] = $changed;
        $report['unchanged_item_ids'] = $unchanged;
        $report['unresolved_item_ids'] = $unresolved;
        $report['failed_item_ids'] = $failed;
        $report['errors'] = array_values(array_unique(array_map('strval', $errors)));
        return $report;
    }

    /**
     * Reconcile active eBay listings with the plugin's listings table. For
     * each live ItemID missing from LFLISTER_DB::table('listings'): GetItem, then
     * SKU, then match the WooCommerce product SKU, then resolve template_id
     * through LFLISTER_DB::table('template_products'), then INSERT.
     *
     * Removing a listing locally without EndItem (for example "Remove from
     * DB" or "Unassign template") leaves it live on eBay but invisible in the
     * plugin. This brings such listings back.
     *
     * @param int   $account_id    0 = all accounts
     * @param bool  $dry_run       true = no INSERT, only return the report
     * @param array $only_item_ids whitelist of ItemIDs to process (empty = all)
     * @return array report { ts, dry_run, accounts: [...] }
     */
    private static function reconcile_live_listings_enumerated(int $account_id = 0, bool $dry_run = false, array $only_item_ids = []): array
    {
        self::assert_sync_context();
        global $wpdb;
        $tbl_listings = LFLISTER_DB::table('listings');
        $tbl_tpl_prod = LFLISTER_DB::table('template_products');

        $accounts = class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : [];
        if ($account_id > 0) {
            $accounts = array_values(array_filter($accounts, fn($a) => (int)($a['account_id'] ?? 0) === $account_id));
        }
        $report = ['ts' => gmdate('c'), 'dry_run' => $dry_run, 'accounts' => []];
        if (empty($accounts)) {
            $report['summary'] = 'no oauth accounts connected';
            return $report;
        }

        $has_seller_col = (bool)$wpdb->get_var(
            "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='{$wpdb->prefix}lflister_listings' AND COLUMN_NAME='seller_id'"
        );

        foreach ($accounts as $acc) {
            $entry = [
                'account_id'          => (int)($acc['account_id'] ?? 0),
                'label'               => (string)($acc['label'] ?? ''),
                'site_id'             => (int)($acc['site_id'] ?? 0),
                'inserted'            => 0,
                'would_insert'        => 0,
                'reactivated'         => 0,
                'would_reactivate'    => 0,
                'skipped_no_match'    => 0,
                'changed_item_ids'    => [],
                'unchanged_item_ids'  => [],
                'unresolved_item_ids' => [],
                'failed_item_ids'     => [],
                'envs_tried'          => [],
                'errors'              => [],
                'details'             => [],
                'dry_run'             => $dry_run,
            ];

            // 1) Fetch live listings.
            // One environment, from account.listing_mode. A user OAuth token
            // is valid in one environment only; querying the other one gives
            // false authentication errors. 'P' = production only, 'S' (or
            // default) = sandbox.
            $live_by_item = [];
            $envs_to_try  = (($acc['listing_mode'] ?? 'S') === 'P') ? [false] : [true];
            foreach ($envs_to_try as $force_sandbox) {
                $env_label = $force_sandbox ? 'sandbox' : 'prod';
                try {
                    $client = \LFLister\Api\ApiClient::fromAccount(
                        $entry['account_id'], $force_sandbox, $entry['site_id']
                    );
                } catch (\Throwable $e) {
                    $entry['errors'][] = "ApiClient {$env_label}: " . $e->getMessage();
                    continue;
                }
                $env_count = 0;
                for ($page = 1; $page <= 20; $page++) {
                    try {
                        $resp = $client->requestRaw('GetMyeBaySelling', [
                            'ActiveList' => ['Include' => 'true',
                                'Pagination' => ['EntriesPerPage' => 200, 'PageNumber' => $page],
                                'Sort' => 'TimeLeft'],
                        ]);
                    } catch (\Throwable $e) {
                        $entry['errors'][] = "GetMyeBaySelling {$env_label} p{$page}: " . $e->getMessage();
                        break;
                    }
                    if (!empty($resp->ActiveList->ItemArray->Item)) {
                        foreach ($resp->ActiveList->ItemArray->Item as $it) {
                            $iid = (string)$it->ItemID;
                            if (LFLISTER_Lineage::ended_by_ebay($iid)) {
                                continue;
                            }
                            $live_by_item[$iid] = ['env' => $env_label, 'client' => $client];
                            $env_count++;
                        }
                    }
                    $tp = (int)($resp->ActiveList->PaginationResult->TotalNumberOfPages ?? 1);
                    if ($page >= $tp) break;
                    if ($page === 20) {
                        $entry['errors'][] = sprintf(
                            /* translators: %1$s: eBay environment, Production or Sandbox, %2$d: number of pages */
                            __('GetMyeBaySelling %1$s: preview incomplete (%2$d pages, 20-page safety limit)', 'lafactory-lister-for-ebay'), esc_html($env_label),
                            (int)$tp);
                    }
                }
                $entry['envs_tried'][$env_label] = $env_count;
            }

            // 2) Existing rows for this exact account. The template owns the
            // account/environment scope, never the mutable seller label alone.
            $db_rows = $wpdb->get_results($wpdb->prepare(
                "SELECT l.id, l.ebay_item_id, l.product_id, l.template_id, l.status FROM {$wpdb->prefix}lflister_listings l JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id WHERE t.account_id = %d",
                $entry['account_id']
            ), ARRAY_A) ?: [];
            $db_by_item = [];
            foreach ($db_rows as $db_row) {
                $db_by_item[(string)$db_row['ebay_item_id']] = $db_row;
            }

            // 3) Default template_id for this account.
            $fallback_tpl = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d AND status = 'A' ORDER BY (site_id = %d) DESC, template_id ASC LIMIT 1",
                $entry['account_id'], $entry['site_id']
            ));

            // 4) Missing rows are inserted. Locally Ended rows that eBay still
            // reports Active are refreshed and reactivated in place.
            $live_only = array_values(array_filter(array_keys($live_by_item), static function ($iid) use ($db_by_item) {
                return !isset($db_by_item[(string)$iid])
                    || (string)($db_by_item[(string)$iid]['status'] ?? '') !== 'Active';
            }));
            if (!empty($only_item_ids)) {
                $allow = array_flip(array_map('strval', $only_item_ids));
                $live_only = array_filter($live_only, fn($iid) => isset($allow[(string)$iid]));
                foreach (array_keys($allow) as $selected_item_id) {
                    if (!isset($live_by_item[$selected_item_id])) {
                        $entry['failed_item_ids'][] = (string)$selected_item_id;
                        $entry['details'][] = [
                            'ebay_item_id' => (string)$selected_item_id,
                            'reason'       => 'missing_from_active_list',
                        ];
                    } elseif (isset($db_by_item[$selected_item_id])
                        && (string)$db_by_item[$selected_item_id]['status'] === 'Active'
                    ) {
                        $entry['unchanged_item_ids'][] = (string)$selected_item_id;
                        $entry['details'][] = [
                            'ebay_item_id' => (string)$selected_item_id,
                            'reason'       => 'already_active',
                        ];
                    }
                }
            }

            foreach ($live_only as $iid) {
                $existing = $db_by_item[(string)$iid] ?? null;
                $client = $live_by_item[$iid]['client'];
                try {
                    $resp = $client->requestRaw('GetItem', [
                        'ItemID'         => $iid,
                        'DetailLevel'    => 'ReturnAll',
                        // 'Site' gives the actual marketplace (for example
                        // 'Singapore'), mapped to a numeric site_id.
                        // 'ListingDetails' dates the reconciled row. Without
                        // it the row would be stored with listing_start=0
                        // and listing_end=0, invisible to both the expiry
                        // rule and the purge of Ended rows.
                        // These are eBay Trading API field names (GetItem
                        // OutputSelector).
                        'OutputSelector' => ['ItemID', 'SKU', 'Title', 'StartPrice', 'Quantity', 'QuantityAvailable', 'SellingStatus', 'PrimaryCategory', 'Currency', 'Site', 'ListingDetails', 'ListingType'],
                    ]);
                } catch (\Throwable $e) {
                    $entry['errors'][] = "GetItem {$iid}: " . $e->getMessage();
                    $entry['failed_item_ids'][] = (string)$iid;
                    $entry['details'][] = [
                        'ebay_item_id' => (string)$iid,
                        'reason'       => 'get_item_failed',
                        'error'        => $e->getMessage(),
                    ];
                    continue;
                }
                $item = $resp->Item ?? null;
                if (!$item || trim((string)($item->ItemID ?? '')) !== (string)$iid) {
                    $entry['errors'][] = "GetItem {$iid}: no exact Item in response";
                    $entry['failed_item_ids'][] = (string)$iid;
                    $entry['details'][] = [
                        'ebay_item_id' => (string)$iid,
                        'reason'       => 'get_item_mismatch',
                    ];
                    continue;
                }
                $remote_status = trim((string)($item->SellingStatus->ListingStatus ?? ''));
                if (!LFLISTER_Lineage::item_is_live((string)$iid, $remote_status, LFLISTER_Export::parse_ebay_time($item->ListingDetails->EndTime ?? null))) {
                    $entry['unresolved_item_ids'][] = (string)$iid;
                    $entry['details'][] = [
                        'ebay_item_id' => (string)$iid,
                        'reason'       => 'not_active',
                    ];
                    continue;
                }

                $sku   = trim((string)($item->SKU ?? ''));
                $title = (string)($item->Title ?? '');
                $price = (float)($item->SellingStatus->CurrentPrice ?? $item->StartPrice ?? 0);
                $qty   = self::available_qty($item, 0);
                $cur   = (string)($item->Currency ?? 'USD');

                // Read the actual site from GetItem.Site and map it to the
                // numeric eBay ID. Otherwise template resolution level 1
                // (account + site) would use the account's default site and
                // attach, for example, a Singapore listing to a US template.
                $site_str = (string)($item->Site ?? '');
                $site_map = [
                    'US' => 0, 'UnitedStates' => 0,
                    'Canada' => 2, 'CanadaFR' => 210,
                    'UK' => 3, 'UnitedKingdom' => 3,
                    'Australia' => 15,
                    'France' => 71,
                    'Germany' => 77,
                    'Italy' => 101,
                    'Spain' => 186,
                    'Singapore' => 216,
                    'HongKong' => 201,
                    'Malaysia' => 207,
                    'Philippines' => 211,
                    'Ireland' => 205,
                    'Netherlands' => 146,
                    'Poland' => 212,
                    'Belgium' => 23, 'BelgiumFR' => 23, 'BelgiumNL' => 123,
                    'Austria' => 16,
                    'Switzerland' => 193,
                ];
                // eBay sends SiteCodeType values (Belgium_French, CanadaFrench,
                // eBayMotors) the inline map lacks: the shared resolver first.
                $live_site_id = LFLISTER_DB::site_id_from_name($site_str) ?? $site_map[$site_str] ?? (int)$entry['site_id'];

                // ONE base row for the preview. The eBay data is set here,
                // once, and each branch below only adds its verdict, so no
                // branch can forget the price, quantity or site_id.
                $detail_base = [
                    'ebay_item_id' => $iid,
                    'sku'          => $sku,
                    'title'        => mb_substr($title, 0, 80),
                    'price'        => $price,
                    'qty'          => $qty,
                    'currency'     => $cur,
                    'site_id'      => $live_site_id,
                    'product_id'   => 0,
                    'template_id'  => 0,
                    'action'       => $existing ? 'reactivate' : 'insert',
                    'reason'       => '',
                ];

                // Resolve product_id : SKU -> wp_postmeta._sku, then legacy hint.
                $product_id = $existing ? (int)$existing['product_id'] : 0;
                if (!$product_id && $sku !== '') {
                    $product_id = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value = %s LIMIT 1",
                        $sku
                    ));
                }
                $template_id = $existing ? (int)$existing['template_id'] : 0;
                if (!$product_id) {
                    $legacy = $wpdb->get_row($wpdb->prepare(
                        "SELECT product_id, template_id FROM {$wpdb->prefix}lflister_template_products WHERE ebay_item_id = %s LIMIT 1",
                        $iid
                    ), ARRAY_A);
                    if ($legacy) {
                        $product_id  = (int)$legacy['product_id'];
                        $template_id = (int)$legacy['template_id'];
                    }
                }

                // Third path: exact title match on posts.post_title when the
                // SKU is empty AND there is no legacy hint. Several matches:
                // skip with reason='title_ambiguous' for manual resolution.
                if (!$product_id && $title !== '') {
                    $title_matches = $wpdb->get_col($wpdb->prepare(
                        "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'product' "
                        . "AND post_status = 'publish' AND post_title = %s LIMIT 5",
                        $title
                    ));
                    if (count($title_matches) === 1) {
                        $product_id = (int)$title_matches[0];
                    } elseif (count($title_matches) > 1) {
                        $entry['skipped_no_match']++;
                        $entry['unresolved_item_ids'][] = (string)$iid;
                        $entry['details'][] = array_merge($detail_base, [
                            'reason' => 'title_ambiguous (' . count($title_matches) . ' matches)',
                        ]);
                        continue;
                    }
                }

                if (!$product_id) {
                    $entry['skipped_no_match']++;
                    $entry['unresolved_item_ids'][] = (string)$iid;
                    $entry['details'][] = array_merge($detail_base, ['reason' => 'no_product_match']);
                    continue;
                }

                if (!$template_id) {
                    // 4 resolution levels:
                    // 1) template_products + account + site (site = LIVE
                    // site from the GetItem response, not the account default)
                    // 2) template_products + account
                    // 3) products meta _lflister_template_id
                    // 4) fallback_tpl
                    $env_site = $live_site_id;
                    $template_id = (int)$wpdb->get_var($wpdb->prepare(
                        "SELECT tp.template_id FROM {$wpdb->prefix}lflister_template_products tp JOIN {$wpdb->prefix}lflister_templates t ON tp.template_id = t.template_id WHERE tp.product_id = %d AND t.account_id = %d AND t.site_id = %d ORDER BY tp.template_id ASC LIMIT 1",
                        $product_id, $entry['account_id'], $env_site
                    ));
                    if (!$template_id) {
                        $template_id = (int)$wpdb->get_var($wpdb->prepare(
                            "SELECT tp.template_id FROM {$wpdb->prefix}lflister_template_products tp JOIN {$wpdb->prefix}lflister_templates t ON tp.template_id = t.template_id WHERE tp.product_id = %d AND t.account_id = %d ORDER BY tp.template_id ASC LIMIT 1",
                            $product_id, $entry['account_id']
                        ));
                    }
                    if (!$template_id) {
                        $template_id = (int)get_post_meta($product_id, '_lflister_template_id', true) ?: $fallback_tpl;
                    }
                }

                if (!$template_id) {
                    $entry['skipped_no_match']++;
                    $entry['unresolved_item_ids'][] = (string)$iid;
                    $entry['details'][] = array_merge($detail_base, [
                        'product_id' => $product_id,
                        'reason'     => 'no_template',
                    ]);
                    continue;
                }

                if (!$existing) {
                    $conflict = $wpdb->get_row($wpdb->prepare(
                        "SELECT id, ebay_item_id, status FROM {$wpdb->prefix}lflister_listings
                          WHERE product_id = %d AND template_id = %d
                          ORDER BY id ASC LIMIT 1",
                        $product_id,
                        $template_id
                    ), ARRAY_A);
                    if ($conflict) {
                        $entry['unresolved_item_ids'][] = (string)$iid;
                        $entry['details'][] = array_merge($detail_base, [
                            'product_id'              => $product_id,
                            'template_id'             => $template_id,
                            'reason'                  => 'product_template_conflict',
                            'conflict_listing_id'     => (int)$conflict['id'],
                            'conflict_ebay_item_id'   => (string)$conflict['ebay_item_id'],
                            'conflict_listing_status' => (string)$conflict['status'],
                        ]);
                        continue;
                    }
                }

                // Actual dates of the live listing.
                $live_start = LFLISTER_Export::parse_ebay_time($item->ListingDetails->StartTime ?? null);
                $live_end   = LFLISTER_Export::parse_ebay_time($item->ListingDetails->EndTime ?? null);
                $listing_type = trim((string)($item->ListingType ?? 'FixedPriceItem'));
                if ($listing_type === '') {
                    $listing_type = 'FixedPriceItem';
                }
                $view_url = trim((string)($item->ListingDetails->ViewItemURL ?? ''));
                $account_mode = strtoupper((string)($acc['listing_mode'] ?? 'P')) === 'S' ? 'S' : 'P';
                if ($view_url !== '' && !LFLISTER_Export::view_url_matches_mode($view_url, $account_mode)) {
                    $view_url = '';
                }

                $row = [
                    'ebay_item_id'  => $iid,
                    'product_id'    => $product_id,
                    'template_id'   => $template_id,
                    'site_id'       => $live_site_id,
                    'status'        => 'Active',
                    'listing_type'  => mb_substr($listing_type, 0, 32),
                    'currency'      => $cur,
                    'ebay_price'    => $price,
                    'ebay_quantity' => $qty,
                    'listing_start' => $live_start,
                    'listing_end'   => $live_end,
                    'last_sync'     => time(),
                    'ebay_url'      => mb_substr($view_url, 0, 512),
                    'title'         => mb_substr($title, 0, 255),
                ];
                if ($has_seller_col) {
                    $row['seller_id'] = (string)($acc['seller_id'] ?? '');
                }

                if (!$dry_run) {
                    $transaction = $wpdb->query('START TRANSACTION') !== false;
                    try {
                        if (!$transaction) {
                            throw new \RuntimeException(esc_html('Unable to start a database transaction.'));
                        }
                        if ($existing) {
                            $updated = $wpdb->update($tbl_listings, $row, ['id' => (int)$existing['id']]);
                            if ($updated === false) {
                                throw new \RuntimeException(esc_html('Unable to reactivate local listing ' . $iid . '.'));
                            }
                        } else {
                            $inserted = $wpdb->insert($tbl_listings, $row);
                            if ($inserted === false) {
                                throw new \RuntimeException(esc_html('Unable to insert local listing ' . $iid . '.'));
                            }
                        }

                        $association_exists = (bool)$wpdb->get_var($wpdb->prepare(
                            "SELECT 1 FROM {$wpdb->prefix}lflister_template_products
                              WHERE template_id = %d AND product_id = %d",
                            $template_id,
                            $product_id
                        ));
                        if ($association_exists) {
                            $association_saved = $wpdb->update(
                                $tbl_tpl_prod,
                                ['ebay_item_id' => $iid],
                                ['template_id' => $template_id, 'product_id' => $product_id]
                            );
                        } else {
                            $association_saved = $wpdb->insert($tbl_tpl_prod, [
                                'ebay_item_id' => $iid,
                                'template_id'  => $template_id,
                                'product_id'   => $product_id,
                            ]);
                        }
                        if ($association_saved === false) {
                            throw new \RuntimeException(esc_html('Unable to preserve the template association for ' . $iid . '.'));
                        }

                        $stored_listing = $wpdb->get_row($wpdb->prepare(
                            "SELECT id, product_id, template_id, status
                               FROM {$wpdb->prefix}lflister_listings
                              WHERE ebay_item_id = %s
                                AND product_id = %d
                                AND template_id = %d
                              LIMIT 1",
                            $iid,
                            $product_id,
                            $template_id
                        ), ARRAY_A);
                        $stored_association_item_id = (string)$wpdb->get_var($wpdb->prepare(
                            "SELECT ebay_item_id FROM {$wpdb->prefix}lflister_template_products
                              WHERE template_id = %d AND product_id = %d",
                            $template_id,
                            $product_id
                        ));
                        $expected_listing_id = $existing ? (int)$existing['id'] : (int)($stored_listing['id'] ?? 0);
                        if (!$stored_listing
                            || $expected_listing_id <= 0
                            || (int)$stored_listing['id'] !== $expected_listing_id
                            || (int)$stored_listing['product_id'] !== $product_id
                            || (int)$stored_listing['template_id'] !== $template_id
                            || (string)$stored_listing['status'] !== 'Active'
                            || $stored_association_item_id !== (string)$iid
                        ) {
                            throw new \RuntimeException(esc_html('The local reconciliation write could not be verified for ' . $iid . '.'));
                        }
                        if ($wpdb->query('COMMIT') === false) {
                            throw new \RuntimeException(esc_html('Unable to commit local reconciliation for ' . $iid . '.'));
                        }
                    } catch (\Throwable $e) {
                        if ($transaction) {
                            $wpdb->query('ROLLBACK');
                        }
                        $entry['failed_item_ids'][] = (string)$iid;
                        $entry['errors'][] = "Persist {$iid}: " . $e->getMessage();
                        $entry['details'][] = array_merge($detail_base, [
                            'product_id'  => $product_id,
                            'template_id' => $template_id,
                            'reason'      => 'persistence_failed',
                            'error'       => $e->getMessage(),
                        ]);
                        continue;
                    }

                    if ($existing) {
                        $entry['reactivated']++;
                    } else {
                        $entry['inserted']++;
                    }
                    $entry['changed_item_ids'][] = (string)$iid;
                    // Rebuild the product's template meta from the table, like
                    // every other path, so `_lflister_template_id` and
                    // `_lflister_template_ids` stay consistent.
                    LFLISTER_Templates::refresh_product_template_cache($product_id);
                } else {
                    if ($existing) $entry['would_reactivate']++;
                    else $entry['would_insert']++;
                }

                $entry['details'][] = array_merge($detail_base, [
                    'product_id'  => $product_id,
                    'template_id' => $template_id,
                ]);
            }

            foreach (['changed_item_ids', 'unchanged_item_ids', 'unresolved_item_ids', 'failed_item_ids'] as $id_field) {
                $entry[$id_field] = array_values(array_unique(array_map('strval', $entry[$id_field])));
            }
            $report['accounts'][] = $entry;
        }
        $report['summary'] = sprintf('%d account(s) reconciled (dry_run=%s)',
            count($report['accounts']), $dry_run ? 'true' : 'false');
        return $report;
    }

    /**
     * Check low stock and apply OOS action.
     */
    public static function check_low_stock(): array
    {
        $threshold = (int)LFLISTER_Settings::get('low_stock_threshold', 0);
        // Fallback matches LFLISTER_Settings::DEFAULTS, so the declared default
        // and the applied default agree when the option is not saved yet.
        $oos_action = LFLISTER_Settings::get('oos_action', 'end');

        // What eBay refused, per listing, goes back to the caller.
        $out = ['ended' => 0, 'errors' => []];
        if ($threshold <= 0 && $oos_action === 'keep') return $out;

        global $wpdb;
        $listings = $wpdb->get_results(
            "SELECT l.*, COALESCE(t.account_id, 0) AS account_id, t.site_id AS tpl_site_id
             FROM {$wpdb->prefix}lflister_listings l
             LEFT JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
             WHERE l.status = 'Active'",
            ARRAY_A
        );

        foreach ($listings as $listing) {
            // Ending a listing for stock IS a stock push, so the template
            // switches apply here as in the stock hook and sync_all_inventory().
            if (self::sync_skip_reason((int)$listing['template_id'], 'stock') !== '') {
                continue;
            }
            $product = wc_get_product((int)$listing['product_id']);
            if (!$product) continue;

            // NEVER infer "out of stock" from get_stock_quantity() alone: a
            // product that does not manage stock (manage_stock=no) returns
            // null, and out of stock ends the listing. Read the effective
            // stock: null = unmanaged, only is_in_stock() counts.
            $stock = LFLISTER_Export::effective_stock($product);
            if ($stock !== null && $product->is_type('variable')) {
                // effective_stock() sums the managed variations only; the
                // stock push sends an unmanaged in-stock variation as 1
                // (variation_stock()). Counted the same way here, or a
                // listing whose managed SKUs are at 0 is ended while its
                // unmanaged SKU is still for sale.
                foreach ($product->get_children() as $vid) {
                    $var = wc_get_product($vid);
                    if ($var && !$var->managing_stock() && $var->is_in_stock()
                        && LFLISTER_Export::variation_is_listable($var)) {
                        $stock++;
                    }
                }
            }
            if ($stock === null) {
                if ($product->is_in_stock()) continue; // Sellable, leave it alone.
                $stock = 0;
            }
            if ($stock > $threshold) continue;

            // Business rule: ONLY 'keep' keeps the listing online. Any other
            // value ENDS it.
            //
            // Listings are paid, and an out-of-stock product has no place
            // online. Setting the quantity to 0 removes nothing: either eBay
            // refuses it (error 515), or the seller enabled Out-of-Stock
            // Control and the listing stays ONLINE, billed, for an unsellable
            // product. 'zero_qty' is still accepted as a stored value but is
            // routed to EndItem, and the setting label says so.
            //
            // Unknown or empty values matter as much as the named ones: they
            // must end the listing, not leave it online by accident.
            if ($oos_action === 'keep') {
                continue;
            }
            try {
                $res = LFLISTER_Export::end_products(
                    [(int)$listing['product_id']], (int)$listing['template_id']
                );
            } catch (\Throwable $e) {
                // One refused listing must not abort the sweep.
                $res = ['ended' => [], 'errors' => [$e->getMessage()]];
            }
            if (!empty($res['ended'])) {
                $wpdb->update(LFLISTER_DB::table('listings'),
                    ['ebay_quantity' => 0], ['id' => $listing['id']]);
                $out['ended']++;
            }
            foreach ((array)($res['errors'] ?? []) as $oos_error) {
                $out['errors'][] = sprintf('item %s: %s', (string)$listing['ebay_item_id'], (string)$oos_error);
            }
            lflister_log(sprintf(
                '[LaFactory Lister WC][oos] product=%d : oos_action=%s -> EndItem (ended=%d, errors=%d)',
                (int)$listing['product_id'], $oos_action === '' ? '(empty)' : $oos_action,
                count((array)($res['ended'] ?? [])), count((array)($res['errors'] ?? []))
            ));
        }
        return $out;
    }

    // =====================================================================
    // AUTO-RELIST
    // =====================================================================

    /**
     * Auto-relist candidates.
     *
     * A fixed-price listing with quantity 1 that sells is ENDED by eBay
     * (unless the seller enabled out-of-stock control, which keeps it online
     * at quantity 0), and sync_listing_statuses sets the local row to
     * status='Ended'. Candidates therefore include 'Ended' rows, not only
     * 'Active' rows at quantity 0.
     *
     * What the DB CANNOT tell: WHY a row is 'Ended'. Every end path writes
     * the SAME 'Ended' value:
     * - eBay ends the listing because it sold,
     * - LFLISTER_Export::end_products (End button, bulk End, OOS action),
     * - a manual End in the eBay UI.
     * There is no end_reason column. Blindly widening to 'Ended' would also
     * relist what was stopped ON PURPOSE, or listings eBay has purged.
     *
     * Hence the conservative rule: relist ONLY what eBay confirms as sold.
     * GetItem (read only) gives the two signals missing locally:
     * SellingStatus/QuantitySold (>= 1 = sold) and ListingDetails/EndingReason
     * (returned ONLY when the seller ended the listing early). A row that
     * cannot be verified is NOT relisted.
     *
     * @param int  $template_id   0 = all templates
     * @param bool $verify_live   false = no eBay call (raw candidates)
     * @param int  $verify_budget GetItem cap per run (Trading quota)
     * @param bool $use_cache     false = ignore the memoized eBay verdicts
     * @return array<int, array>  one entry per candidate, decision included
     */
    public static function get_relist_candidates(int $template_id = 0, bool $verify_live = true, int $verify_budget = 80, bool $use_cache = true): array
    {
        global $wpdb;
        $tbl_l = LFLISTER_DB::table('listings');

        $now_ts = time();
        // The order of $params follows the %d placeholders in the SQL: the
        // expiry threshold appears in the WHERE before the template filter.
        $tpl_filter = $template_id > 0 ? $template_id : 0;
        $params = [$now_ts, $tpl_filter, $tpl_filter];

        // Three candidate pools:
        // - 'Active' + qty 0: seller with out-of-stock control, the listing
        //   is still online.
        // - 'Active' + past `listing_end`: the listing ended on its own
        //   (duration elapsed); our own end paths write 'Ended', not
        //   'Active'. Limited to 'Active' rows on purpose: a past end date
        //   says nothing useful about a row already 'Ended'.
        // - 'Ended': the real state after a sale on an account without OOS
        //   control. Every such row asks eBay (GetItem) WHY it ended before
        //   being relisted.
        //
        // The quantity filter applies to 'Active' rows only. On an ended
        // listing `ebay_quantity` keeps the PUBLISHED quantity (written by
        // LFLISTER_Export::save_listing_record and never reset by
        // sync_listing_statuses, which only touches `status`), so a
        // quantity-1 listing that sold ends with ebay_quantity = 1 and must
        // stay in the pool: "one unit online, relist after each sale" is the
        // nominal case.
        //
        // `t.status = 'A'` in addition to `auto_relist = 'Y'`: a stopped
        // template is never relisted. The gate would refuse anyway, but a
        // candidate that shows up only to be refused clutters the report and
        // looks like a pending relist.
        // l.* rather than a column list: `locked`, `relist_attempts` and
        // `last_relist_at` come from a migration, and an install that does
        // not have them yet would break the whole query.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT l.*,
                       t.name AS template_name, t.status AS template_status,
                       t.account_id, t.site_id AS template_site_id,
                       t.auto_relist_qty, t.relist_min_stock
                FROM {$wpdb->prefix}lflister_listings l
                JOIN {$wpdb->prefix}lflister_templates t ON l.template_id = t.template_id
                WHERE t.auto_relist = 'Y'
                  AND t.status = 'A'
                  AND t.deleted_at IS NULL
                  AND (
                        (l.status = 'Active' AND l.ebay_quantity = 0)
                        OR (l.status = 'Active' AND l.listing_end > 0 AND l.listing_end < %d)
                        OR  l.status = 'Ended'
                      )
                  AND (%d = 0 OR l.template_id = %d)
                ORDER BY l.id",
            ...$params
        ), ARRAY_A);

        $accounts = [];
        foreach ((class_exists('LFLISTER_OAuth') ? (LFLISTER_OAuth::get_accounts() ?: []) : []) as $a) {
            $accounts[(int)($a['account_id'] ?? 0)] = $a;
        }

        $candidates = [];
        foreach ((array)$rows as $r) {
            $relist_qty = max(1, (int)($r['auto_relist_qty'] ?? 1));
            $min_stock  = max(0, (int)($r['relist_min_stock'] ?? 0));
            $product    = wc_get_product((int)$r['product_id']);
            // Unmanaged stock means unlimited, not 0. Otherwise the
            // `wc_stock >= relist_qty + min_stock` threshold would never be
            // met for a product without stock management, with a false
            // "insufficient_stock (wc=0)" reason.
            $wc_stock_eff  = $product ? LFLISTER_Export::effective_stock($product) : 0;
            $stock_unmanaged = ($wc_stock_eff === null);
            $wc_stock      = $stock_unmanaged ? 0 : (int)$wc_stock_eff;
            $r_account  = LFLISTER_OAuth::listing_account_id((int)$r['account_id']);
            $acc        = $accounts[$r_account] ?? [];

            $c = [
                'id'                  => (int)$r['id'],
                'ebay_item_id'        => (string)$r['ebay_item_id'],
                'product_id'          => (int)$r['product_id'],
                'product_name'        => $product ? $product->get_name() : '',
                'template_id'         => (int)$r['template_id'],
                'template_name'       => (string)($r['template_name'] ?? ''),
                'account_id'          => $r_account,
                'listing_mode'        => (string)($acc['listing_mode'] ?? 'S'),
                'site_id'             => (int)$r['template_site_id'],
                'db_status'           => (string)$r['status'],
                // Local end date + expiry verdict. An Active row whose end
                // date passed was not stopped, it expired: a different relist
                // reason from an out-of-stock, and the report says so.
                'listing_end'         => (int)($r['listing_end'] ?? 0),
                'expired_local'       => ((string)$r['status'] === 'Active'
                                          && (int)($r['listing_end'] ?? 0) > 0
                                          && (int)($r['listing_end'] ?? 0) < $now_ts),
                'wc_stock'            => $stock_unmanaged ? null : $wc_stock,
                'stock_unmanaged'     => $stock_unmanaged,
                'relist_qty'          => $relist_qty,
                'min_stock'           => $min_stock,
                'ebay_listing_status' => '',
                'ebay_qty_sold'       => null,
                'ebay_ending_reason'  => '',
                'decision'            => 'skip',
                'reason'              => '',
            ];

            // -- Local guards: no API call, protects the quota ---------------
            $attempts = (int)($r['relist_attempts'] ?? 0);
            if ((int)$r['ebay_item_id'] <= 0) {
                $c['reason'] = 'no_ebay_item_id';
            } elseif (!$product) {
                $c['reason'] = 'wc_product_missing';
            } elseif (!empty($r['locked'])) {
                $c['reason'] = 'listing_locked';
            } elseif (($r['template_status'] ?? 'A') !== 'A') {
                $c['reason'] = 'template_disabled';
            } elseif ($attempts >= 5) {
                // Beyond 5 failures, stop retrying.
                $c['reason'] = 'max_relist_attempts';
            } elseif (!LFLISTER_Export::product_is_publishable($product)) {
                // Business rule: listings are paid, an out-of-stock product
                // has no place online.
                $c['reason'] = 'product_not_publishable ('
                    . LFLISTER_Export::publish_refusal_reason($product) . ')';
            } elseif (!$stock_unmanaged && $wc_stock < ($relist_qty + $min_stock)) {
                $c['reason'] = sprintf('insufficient_stock (wc=%d, need=%d)', $wc_stock, $relist_qty + $min_stock);
            } elseif ($r_account <= 0) {
                $c['reason'] = 'template_without_account';
            } elseif ($r['status'] === 'Active' && (int)$r['ebay_quantity'] === 0) {
                // Out-of-stock control: the listing is STILL online, so there
                // is no ambiguity about the reason.
                $c['decision'] = 'relist';
                $c['reason']   = 'oos_control_qty0';
            } else {
                // Includes the expiry pool (Active + past end date): the
                // local date is NOT enough to decide. A renewed GTC listing,
                // or a stale date the sync has not refreshed yet, gives the
                // same local signal. Only eBay decides, through the same
                // GetItem as Ended rows.
                $c['reason'] = 'pending_ebay_check';
            }
            $candidates[] = $c;
        }

        if (!$verify_live) {
            return $candidates;
        }

        // -- eBay verification of pending rows (1 GetItem per candidate) ----
        //
        // Memoization is required (WP transients). Without it, this block
        // costs 1 GetItem per candidate on EVERY cron tick, forever: many
        // candidates are listings eBay has PURGED, whose verdict never
        // changes but which stay in the DB. Final verdicts are memoized for
        // 30 days, transient ones for 1 hour, and real failures (auth,
        // network, quota) are not cached.
        $clients = [];
        foreach ($candidates as &$c) {
            if ($c['reason'] !== 'pending_ebay_check') {
                continue;
            }

            $cache_key = 'lflister_relist_verdict_' . $c['ebay_item_id'];
            if ($use_cache) {
                $cached = get_transient($cache_key);
                if (is_array($cached) && isset($cached['reason'])) {
                    $c['ebay_listing_status'] = (string)($cached['listing_status'] ?? '');
                    $c['ebay_qty_sold']       = $cached['qty_sold'] ?? null;
                    $c['ebay_ending_reason']  = (string)($cached['ending_reason'] ?? '');
                    $c['decision']            = (string)($cached['decision'] ?? 'skip');
                    $c['reason']              = (string)$cached['reason'] . ' [cached]';
                    continue;
                }
            }

            if ($verify_budget <= 0) {
                $c['reason'] = 'ebay_unverified (budget exhausted)';
                continue;
            }
            $ck = $c['account_id'] . ':' . $c['site_id'];
            if (!isset($clients[$ck])) {
                try {
                    $clients[$ck] = \LFLister\Api\ApiClient::fromAccount(
                        $c['account_id'], null, $c['site_id']
                    );
                } catch (\Throwable $e) {
                    $clients[$ck] = false;
                }
            }
            if ($clients[$ck] === false) {
                $c['reason'] = 'ebay_unverified (no api client)';
                continue;
            }

            $verify_budget--;
            $ttl = 0; // 0 = not memoized (transient failure).
            try {
                $gi = $clients[$ck]->requestRaw('GetItem', [
                    'ItemID'         => $c['ebay_item_id'],
                    'OutputSelector' => ['ItemID', 'SellingStatus', 'ListingDetails'],
                ]);
            } catch (\Throwable $e) {
                $msg  = $e->getMessage();
                $gone = (stripos($msg, 'cannot be accessed') !== false)
                     || (stripos($msg, 'has been deleted') !== false)
                     || (stripos($msg, 'Invalid item ID') !== false);
                if ($gone) {
                    // Final verdict: the listing does not exist on eBay, it
                    // can never be relisted under this ItemID.
                    $c['reason'] = 'ebay_listing_gone';
                    $ttl = 30 * DAY_IN_SECONDS;
                } else {
                    $c['reason'] = 'ebay_unverified (' . mb_substr($msg, 0, 80, 'UTF-8') . ')';
                }
                if ($ttl > 0) self::cache_relist_verdict($cache_key, $c, $ttl);
                continue;
            }

            // This GetItem is already paid for in quota and carries
            // ListingDetails, so it also DATES the row. Otherwise a candidate
            // with a stale local date stays a candidate forever and spends a
            // GetItem every time the memo expires.
            $gi_end = LFLISTER_Export::parse_ebay_time($gi->Item->ListingDetails->EndTime ?? null);
            if ($gi_end > 0 && abs($c['listing_end'] - $gi_end) > 60) {
                $wpdb->update($tbl_l, ['listing_end' => $gi_end], ['id' => $c['id']]);
                $c['listing_end'] = $gi_end;
                $c['expired_local'] = ($gi_end < $now_ts);
            }

            $c['ebay_listing_status'] = (string)($gi->Item->SellingStatus->ListingStatus ?? '');
            $c['ebay_qty_sold']       = isset($gi->Item->SellingStatus->QuantitySold)
                ? (int)$gi->Item->SellingStatus->QuantitySold : null;
            $c['ebay_ending_reason']  = (string)($gi->Item->ListingDetails->EndingReason ?? '');

            if ($c['ebay_listing_status'] === '') {
                $c['reason'] = 'ebay_unverified (no ListingStatus)';
            } elseif (LFLISTER_Lineage::item_is_live((string)$c['ebay_item_id'], $c['ebay_listing_status'], $gi_end)) {
                // The local row is stale: the listing is still running. This
                // is not a relist, it is a status to resync.
                $c['reason'] = 'still_active_on_ebay';
                $ttl = HOUR_IN_SECONDS;
            } elseif ($c['ebay_qty_sold'] === null || $c['ebay_qty_sold'] < 1) {
                // A listing 'Active' locally, whose end date passed, that
                // eBay reports ended WITHOUT EndingReason (so not stopped by
                // the seller) and without a sale, simply REACHED ITS
                // DURATION: our end paths write 'Ended', and a manual end
                // fills EndingReason. It is relisted.
                if (!empty($c['expired_local']) && $c['ebay_ending_reason'] === '') {
                    $c['decision'] = 'relist';
                    $c['reason']   = 'expired_duration';
                    $ttl = HOUR_IN_SECONDS;
                } else {
                    $c['reason'] = 'ended_without_sale (qty_sold='
                        . wp_json_encode($c['ebay_qty_sold']) . ')';
                    $ttl = 30 * DAY_IN_SECONDS;
                }
            } elseif ($c['ebay_ending_reason'] !== ''
                      && strcasecmp($c['ebay_ending_reason'], 'Sold') !== 0) {
                // EndingReason is returned ONLY when the seller ended the
                // listing early: a deliberate stop, so it is not reopened.
                $c['reason'] = 'ended_manually (' . $c['ebay_ending_reason'] . ')';
                $ttl = 30 * DAY_IN_SECONDS;
            } else {
                $c['decision'] = 'relist';
                $c['reason']   = 'sold_out (qty_sold=' . $c['ebay_qty_sold'] . ')';
                $ttl = HOUR_IN_SECONDS;
            }
            if ($ttl > 0) self::cache_relist_verdict($cache_key, $c, $ttl);
        }
        unset($c);

        return $candidates;
    }

    /**
     * Memoize the eBay verdict of a relist candidate (WP transient).
     * Cleared together with the other plugin transients (_transient_lflister_%).
     */
    private static function cache_relist_verdict(string $cache_key, array $c, int $ttl): void
    {
        set_transient($cache_key, [
            'listing_status' => $c['ebay_listing_status'],
            'qty_sold'       => $c['ebay_qty_sold'],
            'ending_reason'  => $c['ebay_ending_reason'],
            'decision'       => $c['decision'],
            'reason'         => $c['reason'],
        ], $ttl);
    }

    /**
     * Run (or simulate) auto-relist.
     *
     * Never silent: the report ALWAYS carries the detail of every decision,
     * including when nothing is relisted. "0 relisted" and "the block did
     * not run" must never produce the same log line.
     *
     * @param bool $dry_run     true = no publish call to eBay
     * @param int  $template_id 0 = all
     * @param int  $limit       0 = no cap on real relists
     * @param bool $use_cache   false = force eBay re-verification
     */
    public static function run_auto_relist(bool $dry_run = true, int $template_id = 0, int $limit = 0, bool $use_cache = true): array
    {
        self::assert_sync_context();
        global $wpdb;

        // Verification budget deliberately low for real runs (the memo
        // converges to 0 calls within a few ticks) and larger for a dry run.
        $candidates = self::get_relist_candidates($template_id, true, $dry_run ? 120 : 25, $use_cache);

        $report = [
            'dry_run'    => $dry_run,
            'candidates' => $candidates,
            'relisted'   => 0,
            'failed'     => 0,
            'skipped'    => 0,
            'reasons'    => [],
            'log'        => [],
        ];

        foreach ($candidates as $c) {
            // A memoized verdict falls in the SAME bucket as the same fresh
            // verdict, otherwise the log summary splits across runs.
            $bucket = preg_replace('/\s*(\(.*|\[cached\])$/', '', $c['reason']);
            $report['reasons'][$bucket] = ($report['reasons'][$bucket] ?? 0) + 1;
        }

        $now  = time();
        $done = 0;
        foreach ($candidates as $c) {
            if ($c['decision'] !== 'relist') {
                $report['skipped']++;
                $report['log'][] = sprintf('item %s, product %d "%s", template %d - %s',
                    $c['ebay_item_id'], $c['product_id'], $c['product_name'],
                    $c['template_id'], self::relist_reason_label((string)$c['reason']));
                continue;
            }
            if ($limit > 0 && $done >= $limit) {
                $report['skipped']++;
                $report['log'][] = sprintf(
                    'item %s, product %d "%s", template %d - deferred to the next run: this run already handled %d listing(s), its cap',
                    $c['ebay_item_id'], $c['product_id'], $c['product_name'], $c['template_id'], $limit);
                continue;
            }
            if ($dry_run) {
                $report['log'][] = sprintf(
                    'WOULD RELIST item %s, product %d "%s", template %d, quantity %d (WooCommerce stock %s) - %s',
                    $c['ebay_item_id'], $c['product_id'], $c['product_name'],
                    $c['template_id'], $c['relist_qty'],
                    $c['wc_stock'] === null ? 'unmanaged' : (string)$c['wc_stock'],
                    self::relist_reason_label((string)$c['reason']));
                $done++;
                continue;
            }

            // Exponential backoff between two real attempts.
            $attempts = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT relist_attempts FROM {$wpdb->prefix}lflister_listings WHERE id = %d", $c['id']));
            $last     = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT last_relist_at FROM {$wpdb->prefix}lflister_listings WHERE id = %d", $c['id']));
            $cooldown = $attempts > 0 ? min(3600, (int)pow(2, $attempts) * 60) : 0;
            if ($last > 0 && ($now - $last) < $cooldown) {
                $report['skipped']++;
                $report['log'][] = sprintf('SKIP item=%s : backoff (%ds left)',
                    $c['ebay_item_id'], $cooldown - ($now - $last));
                continue;
            }

            $template = LFLISTER_Templates::get($c['template_id']);
            if (empty($template)) {
                $report['failed']++;
                $report['log'][] = sprintf('FAIL item=%s : template #%d vanished',
                    $c['ebay_item_id'], $c['template_id']);
                continue;
            }

            // Gate verdict right before the call, re-reading the template
            // status FROM THE DB. A stop decided while the cron was running
            // must be seen here, not in the $template array loaded a few
            // seconds earlier.
            $gate_now = LFLISTER_Export::publication_gate(
                (int)$c['template_id'], (int)$c['product_id']
            );
            if (!$gate_now['allowed']) {
                $report['skipped']++;
                $report['log'][] = sprintf('SKIP item=%s : %s (%s)',
                    $c['ebay_item_id'], $gate_now['code'], $gate_now['message']);
                continue;
            }

            // Re-read the stock right before the call: the eBay verification
            // may have taken time, and the dry run may be old.
            // effective_stock(), not get_stock_quantity() ?? 0: a product that
            // does not manage stock returns null, and treating it as 0 would
            // fail "stock >= relist_qty" for every unlimited product.
            $product_now = wc_get_product($c['product_id']);
            $stock_raw   = $product_now ? LFLISTER_Export::effective_stock($product_now) : 0;
            $unmanaged   = ($stock_raw === null);
            $stock_now   = $unmanaged ? PHP_INT_MAX : (int)$stock_raw;
            if (!$product_now || $stock_now < ($c['relist_qty'] + $c['min_stock'])) {
                $report['skipped']++;
                $report['log'][] = sprintf('SKIP item=%s : stock check failed before relist (wc=%s, need=%d)',
                    $c['ebay_item_id'], $unmanaged ? 'unmanaged' : (string)$stock_now,
                    $c['relist_qty'] + $c['min_stock']);
                continue;
            }

            $ok = false;
            try {
                // Default 'auto' origin: a cron confirms nothing.
                $res = LFLISTER_Export::export_products($template, [$c['product_id']]);
                $ok  = is_array($res) ? empty($res['errors']) : (bool)$res;
            } catch (\Throwable $e) {
                $report['log'][] = 'RELIST THROW item=' . $c['ebay_item_id'] . ' : ' . $e->getMessage();
            }

            // Same writer as the manual path. $log = false: the cron_sync
            // run already logs every candidate in `details`.
            self::record_relist_outcome((int)$c['id'], $ok, 'auto', '', false);

            if ($ok) {
                $report['relisted']++;
                $report['log'][] = sprintf('RELISTED item %s, product %d "%s", template %d, quantity %d - %s',
                    $c['ebay_item_id'], $c['product_id'], $c['product_name'],
                    $c['template_id'], $c['relist_qty'],
                    self::relist_reason_label((string)$c['reason']));
            } else {
                $report['failed']++;
                $report['log'][] = sprintf('FAILED item %s, product %d "%s", template %d - eBay refused the relist',
                    $c['ebay_item_id'], $c['product_id'], $c['product_name'], $c['template_id']);
            }
            $done++;
        }

        return $report;
    }

    /**
     * Cron wrapper: runs auto-relist and returns the log lines to write to
     * the sync_log. Never a silent run.
     *
     * @return string[]
     */
    private static function auto_relist(): array
    {
        try {
            $r = self::run_auto_relist(false);
        } catch (\Throwable $e) {
            return ['Auto-relist crashed: ' . $e->getMessage()];
        }
        // Plain-language reasons instead of internal slugs: the merchant
        // must not have to read the code to know why a listing was not
        // relisted.
        $reason_parts = [];
        foreach ($r['reasons'] as $reason => $n) {
            $reason_parts[] = self::relist_reason_label((string)$reason) . " x{$n}";
        }
        $lines = [sprintf('Auto-relist: %d relisted, %d failed, %d skipped over %d candidate(s).%s',
            $r['relisted'], $r['failed'], $r['skipped'], count($r['candidates']),
            $reason_parts ? ' Why: ' . implode(' | ', $reason_parts) . '.' : '')];
        foreach ($r['log'] as $line) {
            $lines[] = 'Auto-relist: ' . $line;
        }
        return $lines;
    }

    /**
     * Turn a machine auto-relist reason into a readable sentence.
     *
     * The slug stays the grouping key of the report; this sentence is what
     * goes to the sync log.
     *
     * @param  string $reason  raw reason, technical suffix included
     * @return string          self-contained sentence, no internal jargon
     */
    public static function relist_reason_label(string $reason): string
    {
        $cached = (strpos($reason, '[cached]') !== false);
        $bare   = trim((string)preg_replace('/\s*\[cached\]$/', '', $reason));
        $detail = '';
        if (preg_match('/^([a-z_]+)\s*\((.*)\)$/s', $bare, $m)) {
            $slug   = $m[1];
            $detail = $m[2];
        } else {
            $slug = $bare;
        }

        $labels = [
            'no_ebay_item_id'          => 'skipped: this row carries no eBay item ID',
            'wc_product_missing'       => 'skipped: the WooCommerce product no longer exists',
            'listing_locked'           => 'skipped: the listing is locked',
            'template_disabled'        => 'skipped: the template is stopped, nothing is relisted while it is stopped',
            'max_relist_attempts'      => 'skipped: too many failed relist attempts on this listing',
            'product_not_publishable'  => 'skipped: the product cannot be published right now',
            'insufficient_stock'       => 'skipped: no stock left to list once the inventory reserve is kept',
            'template_without_account' => 'skipped: the template has no eBay account attached',
            'pending_ebay_check'       => 'skipped: eBay was not asked why this listing ended',
            'ebay_unverified'          => 'skipped: eBay could not be asked why this listing ended',
            'ebay_listing_gone'        => 'skipped: eBay no longer has this listing, it can never be relisted under this item ID',
            'still_active_on_ebay'     => 'skipped: eBay still reports this listing as active, the local row is stale',
            'ended_without_sale'       => 'skipped: eBay reports the listing ended without a sale',
            'ended_manually'           => 'skipped: the listing was ended on purpose by the seller',
            'oos_control_qty0'         => 'relisted: out-of-stock control left it online at quantity zero',
            'expired_local'            => 'relisted: its end date had passed',
            'expired_duration'         => 'relisted: it reached the end of its duration, not stopped by the seller',
            'sold_out'                 => 'relisted: eBay confirms it sold out',
        ];

        $text = $labels[$slug] ?? ('skipped: ' . str_replace('_', ' ', $slug));
        if ($detail !== '') {
            $text .= ' (' . $detail . ')';
        }
        if ($cached) {
            $text .= ' [verdict memorised from an earlier eBay check]';
        }
        return $text;
    }

    // -----------------------------------------------------------------
    // ONE status vocabulary for lflister_sync_log.
    //
    // Writers and readers must agree on the status values, otherwise a
    // successful run written as 'success' reads as an error on screen.
    //
    // These constants are the single source. Every writer uses them, every
    // reader goes through the SQL fragments / classify() below.
    // -----------------------------------------------------------------
    const STATUS_RUNNING = 'running';
    const STATUS_OK      = 'ok';
    const STATUS_WARNING = 'warning';
    const STATUS_ERROR   = 'error';

    /**
     * "Nothing to do", which is neither a success nor a failure.
     *
     * A cron tick on an install with no connected eBay account synced
     * nothing and missed nothing: it LOOKED, and there was nothing to do.
     * Without this status the run would have to claim 'ok' (inflating the
     * success rate) or fall into the error bucket.
     */
    const STATUS_SKIPPED = 'skipped';

    /** Stored values that mean STATUS_OK. */
    const STATUS_OK_ALIASES = ['ok', 'success'];

    /** Stored values that mean STATUS_SKIPPED. */
    const STATUS_SKIPPED_ALIASES = ['skipped', 'noop'];

    /**
     * `status` is the ONLY source of truth for classification.
     *
     * The `errors` column is TEXT: it explains, it does not judge. A row with
     * `status = ok` and a note in `errors` is a success. WRITERS are
     * responsible for setting the right status, see cron_sync() and
     * log_event(), which derive their status from what actually happened.
     *
     *   running : status = 'running'
     *   ok      : status IN ('ok','success')
     *   skipped : status IN ('skipped','noop')   -- nothing to do
     *   warning : status = 'warning'
     *   error   : everything else ('error' and any unknown status)
     *
     * The five buckets partition the log: every row falls in exactly one
     * bucket.
     */
    const SQL_TRUE_RUNNING = "(COALESCE(status,'') = 'running')";
    const SQL_TRUE_OK      = "(COALESCE(status,'') IN ('ok','success'))";
    const SQL_TRUE_SKIPPED = "(COALESCE(status,'') IN ('skipped','noop'))";
    const SQL_TRUE_WARNING = "(COALESCE(status,'') = 'warning')";
    const SQL_TRUE_ERROR   = "(NOT " . self::SQL_TRUE_RUNNING
                           . " AND NOT " . self::SQL_TRUE_OK
                           . " AND NOT " . self::SQL_TRUE_SKIPPED
                           . " AND NOT " . self::SQL_TRUE_WARNING . ")";

    /**
     * PHP version of the SQL rule above. Same verdict, same buckets.
     *
     * Views call this instead of their own test, so a badge can never
     * contradict the Status column next to it.
     *
     * The `errors` column does not affect the verdict. A `status = ok` row
     * with a note in `errors` returns STATUS_OK, never STATUS_ERROR.
     *
     * @param  array $row lflister_sync_log row (status)
     * @return string one of the STATUS_* constants
     */
    public static function classify(array $row): string
    {
        $status = strtolower(trim((string)($row['status'] ?? '')));

        if ($status === self::STATUS_RUNNING) return self::STATUS_RUNNING;
        if ($status === self::STATUS_WARNING) return self::STATUS_WARNING;
        if (in_array($status, self::STATUS_OK_ALIASES, true)) {
            return self::STATUS_OK;
        }
        if (in_array($status, self::STATUS_SKIPPED_ALIASES, true)) {
            return self::STATUS_SKIPPED;
        }
        return self::STATUS_ERROR;
    }

    /**
     * Placeholder values of the log filters shared by get_logs() and
     * get_stats(), in the order of the literal clauses in their queries.
     * Both queries carry the same WHERE text.
     * Each clause is neutralised by a placeholder when its filter is unset.
     * Status mode: 0 none, 1 ok, 2 skipped, 3 running, 4 warning, 5 error.
     *
     * @param array $filters status, date_from, date_to, action, action_like, search.
     * @return array Flat list of values.
     */
    private static function logs_filter_args(array $filters): array
    {
        global $wpdb;

        $status = isset($filters['status']) ? (string)$filters['status'] : '';
        $mode   = 0;
        if ($status === self::STATUS_OK || $status === 'success') {
            $mode = 1;
        } elseif (in_array($status, self::STATUS_SKIPPED_ALIASES, true)) {
            $mode = 2;
        } elseif ($status === self::STATUS_RUNNING) {
            $mode = 3;
        } elseif ($status === self::STATUS_WARNING) {
            $mode = 4;
        } elseif ($status === self::STATUS_ERROR) {
            $mode = 5;
        }

        $bounds = [];
        foreach (['date_from', 'date_to'] as $key) {
            $ts = 0;
            if (!empty($filters[$key])) {
                $val = $filters[$key];
                $ts  = is_numeric($val) ? (int)$val : (int)strtotime((string)$val);
            }
            $ts       = $ts > 0 ? $ts : 0;
            $bounds[] = $ts;
            $bounds[] = $ts;
        }

        $action      = !empty($filters['action']) ? (string)$filters['action'] : '';
        $action_like = !empty($filters['action_like'])
            ? '%' . $wpdb->esc_like((string)$filters['action_like']) . '%'
            : '';
        $search      = !empty($filters['search'])
            ? '%' . $wpdb->esc_like((string)$filters['search']) . '%'
            : '';

        $ok      = self::STATUS_OK_ALIASES;
        $skipped = self::STATUS_SKIPPED_ALIASES;

        return array_merge(
            [$mode],
            [$mode], $ok,
            [$mode], $skipped,
            [$mode, self::STATUS_RUNNING],
            [$mode, self::STATUS_WARNING],
            [$mode, self::STATUS_RUNNING], $ok, $skipped, [self::STATUS_WARNING],
            $bounds,
            [$action, $action, $action_like, $action_like, $search, $search, $search]
        );
    }

    /**
     * Get sync logs with pagination.
     */
    public static function get_logs(array $params = []): array
    {
        global $wpdb;

        $per_page = max(1, (int)($params['per_page'] ?? 20));
        $page     = max(1, (int)($params['page'] ?? 1));
        $offset   = ($page - 1) * $per_page;

        $where_args = self::logs_filter_args($params);

        $total = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_sync_log
             WHERE (%d = 0
                 OR (%d = 1 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 2 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 3 AND COALESCE(status,'') = %s)
                 OR (%d = 4 AND COALESCE(status,'') = %s)
                 OR (%d = 5 AND NOT (COALESCE(status,'') = %s)
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') = %s)))
              AND (%d = 0 OR started >= %d) AND (%d = 0 OR started <= %d)
              AND (%s = '' OR action = %s)
              AND (%s = '' OR action LIKE %s)
              AND (%s = '' OR (action LIKE %s OR errors LIKE %s))",
            $where_args
        ));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_sync_log
             WHERE (%d = 0
                 OR (%d = 1 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 2 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 3 AND COALESCE(status,'') = %s)
                 OR (%d = 4 AND COALESCE(status,'') = %s)
                 OR (%d = 5 AND NOT (COALESCE(status,'') = %s)
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') = %s)))
              AND (%d = 0 OR started >= %d) AND (%d = 0 OR started <= %d)
              AND (%s = '' OR action = %s)
              AND (%s = '' OR action LIKE %s)
              AND (%s = '' OR (action LIKE %s OR errors LIKE %s))
             ORDER BY started DESC LIMIT %d OFFSET %d",
            array_merge($where_args, [$per_page, $offset])
        ), ARRAY_A);

        return [
            'items'    => $rows ?: [],
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
            'pages'    => (int)ceil($total / $per_page),
        ];
    }

    /**
     * Sync log aggregates over the WHOLE filtered set.
     *
     * Computing the success rate from $result['items'] would only cover the
     * current page and change with pagination. One aggregate query here,
     * with the same status rule and the same WHERE as get_logs().
     *
     * @param array $filters same keys as get_logs() (status, date_from,
     *                       date_to, action, search).
     * @return array{ok:int,skipped:int,warnings:int,errors:int,running:int,products:int,orders:int,total:int}
     */
    public static function get_stats(array $filters = []): array
    {
        global $wpdb;

        $where_args = self::logs_filter_args($filters);

        $bucket_args = array_merge(
            [self::STATUS_RUNNING],
            self::STATUS_OK_ALIASES,
            self::STATUS_SKIPPED_ALIASES,
            [self::STATUS_WARNING]
        );
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT
                    COUNT(*) AS total,
                    SUM(CASE WHEN (COALESCE(status,'') = %s) THEN 1 ELSE 0 END) AS running,
                    SUM(CASE WHEN (COALESCE(status,'') IN (%s,%s)) THEN 1 ELSE 0 END) AS ok,
                    SUM(CASE WHEN (COALESCE(status,'') IN (%s,%s)) THEN 1 ELSE 0 END) AS skipped,
                    SUM(CASE WHEN (COALESCE(status,'') = %s) THEN 1 ELSE 0 END) AS warnings,
                    SUM(CASE WHEN (NOT (COALESCE(status,'') = %s)
                                   AND NOT (COALESCE(status,'') IN (%s,%s))
                                   AND NOT (COALESCE(status,'') IN (%s,%s))
                                   AND NOT (COALESCE(status,'') = %s)) THEN 1 ELSE 0 END) AS errors,
                    SUM(products_synced) AS products,
                    SUM(orders_imported) AS orders
                FROM {$wpdb->prefix}lflister_sync_log
               WHERE (%d = 0
                 OR (%d = 1 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 2 AND COALESCE(status,'') IN (%s,%s))
                 OR (%d = 3 AND COALESCE(status,'') = %s)
                 OR (%d = 4 AND COALESCE(status,'') = %s)
                 OR (%d = 5 AND NOT (COALESCE(status,'') = %s)
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') IN (%s,%s))
                            AND NOT (COALESCE(status,'') = %s)))
              AND (%d = 0 OR started >= %d) AND (%d = 0 OR started <= %d)
              AND (%s = '' OR action = %s)
              AND (%s = '' OR action LIKE %s)
              AND (%s = '' OR (action LIKE %s OR errors LIKE %s))",
            array_merge(
                [self::STATUS_RUNNING],
                self::STATUS_OK_ALIASES,
                self::STATUS_SKIPPED_ALIASES,
                [self::STATUS_WARNING],
                $bucket_args,
                $where_args
            )
        ), ARRAY_A);

        return [
            'ok'       => (int)($row['ok'] ?? 0),
            // Fifth bucket. "Nothing to do" is neither a success nor a
            // failure, and it is counted separately so the buckets always
            // add up to the total.
            'skipped'  => (int)($row['skipped'] ?? 0),
            'warnings' => (int)($row['warnings'] ?? 0),
            'errors'   => (int)($row['errors'] ?? 0),
            'running'  => (int)($row['running'] ?? 0),
            'products' => (int)($row['products'] ?? 0),
            'orders'   => (int)($row['orders'] ?? 0),
            'total'    => (int)($row['total'] ?? 0),
        ];
    }

    /**
     * Daily log activity, aggregated IN THE DATABASE.
     *
     * A "last 14 days" chart fed by one page of paginated rows cannot be
     * right, so the aggregation covers the whole window.
     *
     * `started` is a unix integer: bounds are integers and grouping uses
     * FROM_UNIXTIME, never DATE(started), which returns NULL.
     *
     * @param  int $days number of days, today included
     * @return array list ordered from oldest to newest:
     *               [ ['date'=>'Y-m-d','label'=>'M j','ok'=>int,'skipped'=>int,
     *                  'warning'=>int,'error'=>int,'running'=>int,'total'=>int], ... ]
     */
    public static function get_daily_activity(int $days = 14): array
    {
        global $wpdb;
        $days  = max(1, min(365, $days));

        // Days are the site's days (Settings > General > Timezone). The SQL
        // shifts `started` by the site offset itself: FROM_UNIXTIME would
        // use the database session time zone, which WordPress never sets.
        $tz     = wp_timezone();
        $offset = (int)$tz->getOffset(new DateTimeImmutable('now', $tz));
        $today  = new DateTimeImmutable('today', $tz);
        $from   = $today->modify('-' . ($days - 1) . ' days')->getTimestamp();
        $to     = $today->modify('+1 day')->getTimestamp() - 1;

        // Skeleton: every day exists, even empty. A day missing from the SQL
        // result renders a zero bar, not a gap.
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $ts  = $today->modify('-' . $i . ' days')->getTimestamp();
            $key = wp_date('Y-m-d', $ts);
            $out[$key] = [
                'date'    => $key,
                'label'   => wp_date('M j', $ts),
                'ok'      => 0,
                'skipped' => 0,
                'warning' => 0,
                'error'   => 0,
                'running' => 0,
                'total'   => 0,
            ];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DATE(DATE_ADD('1970-01-01', INTERVAL started + %d SECOND)) AS d,
                    COUNT(*) AS total,
                    SUM(CASE WHEN (COALESCE(status,'') IN (%s,%s)) THEN 1 ELSE 0 END) AS ok_cnt,
                    SUM(CASE WHEN (COALESCE(status,'') IN (%s,%s)) THEN 1 ELSE 0 END) AS skip_cnt,
                    SUM(CASE WHEN (COALESCE(status,'') = %s) THEN 1 ELSE 0 END) AS warn_cnt,
                    SUM(CASE WHEN (COALESCE(status,'') = %s) THEN 1 ELSE 0 END) AS run_cnt,
                    SUM(CASE WHEN (NOT (COALESCE(status,'') = %s)
                                   AND NOT (COALESCE(status,'') IN (%s,%s))
                                   AND NOT (COALESCE(status,'') IN (%s,%s))
                                   AND NOT (COALESCE(status,'') = %s)) THEN 1 ELSE 0 END) AS err_cnt
               FROM {$wpdb->prefix}lflister_sync_log
              WHERE started BETWEEN %d AND %d
              GROUP BY d
              ORDER BY d ASC",
            array_merge(
                [$offset],
                self::STATUS_OK_ALIASES,
                self::STATUS_SKIPPED_ALIASES,
                [self::STATUS_WARNING, self::STATUS_RUNNING],
                [self::STATUS_RUNNING],
                self::STATUS_OK_ALIASES,
                self::STATUS_SKIPPED_ALIASES,
                [self::STATUS_WARNING],
                [$from, $to]
            )
        ), ARRAY_A);

        foreach ((array)$rows as $r) {
            $key = (string)$r['d'];
            if (!isset($out[$key])) continue;
            $out[$key]['ok']      = (int)$r['ok_cnt'];
            $out[$key]['skipped'] = (int)$r['skip_cnt'];
            $out[$key]['warning'] = (int)$r['warn_cnt'];
            $out[$key]['error']   = (int)$r['err_cnt'];
            $out[$key]['running'] = (int)$r['run_cnt'];
            $out[$key]['total']   = (int)$r['total'];
        }

        return array_values($out);
    }

    /**
     * 7 days x 24 hours matrix of run frequency, aggregated IN THE DATABASE.
     *
     * Built from the whole window, not from the current page of log rows,
     * so the heatmap does not change with pagination.
     *
     * @param  int $days window depth
     * @return array [7][24] of integers, index 0 = Monday
     */
    public static function get_hour_heatmap(int $days = 28): array
    {
        global $wpdb;
        $days  = max(1, min(365, $days));
        // Site days and hours, as in get_daily_activity().
        $tz     = wp_timezone();
        $offset = (int)$tz->getOffset(new DateTimeImmutable('now', $tz));
        $from   = (new DateTimeImmutable('today', $tz))->modify('-' . ($days - 1) . ' days')->getTimestamp();

        $heat = array_fill(0, 7, array_fill(0, 24, 0));

        // WEEKDAY() returns 0 = Monday, the index the view expects.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT WEEKDAY(DATE_ADD('1970-01-01', INTERVAL started + %d SECOND)) AS dow,
                    HOUR(DATE_ADD('1970-01-01', INTERVAL started + %d SECOND))    AS h,
                    COUNT(*)                                                     AS c
               FROM {$wpdb->prefix}lflister_sync_log
              WHERE started >= %d
              GROUP BY dow, h",
            $offset, $offset, $from
        ), ARRAY_A);

        foreach ((array)$rows as $r) {
            $d = (int)$r['dow'];
            $h = (int)$r['h'];
            if ($d < 0 || $d > 6 || $h < 0 || $h > 23) continue;
            $heat[$d][$h] = (int)$r['c'];
        }

        return $heat;
    }

    /**
     * Single writer of the sync log.
     *
     * Two rules, enforced here and nowhere else:
     *  1. The status vocabulary comes from the STATUS_* constants.
     *  2. `errors` receives ONLY errors. A success message
     *     ("template #1 stopped: 1 ended, 0 failed") goes to `details`, so
     *     a successful action is never shown in red on the Sync Logs page.
     *
     * @param string $action  short key (relist_manual, stop_template, ...)
     * @param string $status  a STATUS_* constant
     * @param string $message human text; routed to errors or details
     *                        depending on the status bucket
     * @param array  $extra   extra columns (products_synced,
     *                        orders_imported, duration_ms, details, errors)
     * @return int id of the inserted row, 0 if the insert failed
     */
    public static function log_event(string $action, string $status, string $message = '', array $extra = []): int
    {
        global $wpdb;

        $status = strtolower(trim($status));
        if (!in_array($status, [self::STATUS_RUNNING, self::STATUS_OK,
                                self::STATUS_SKIPPED, self::STATUS_WARNING,
                                self::STATUS_ERROR], true)) {
            // A status outside the vocabulary is a programming error: store
            // it as an error so it SHOWS, and say so in the log.
            lflister_log('[LaFactory Lister WC][sync-log] unknown status "' . $status . '" for action ' . $action);
            $status = self::STATUS_ERROR;
        }

        $bucket   = self::classify(['status' => $status, 'errors' => '']);
        $is_bad   = ($bucket === self::STATUS_ERROR || $bucket === self::STATUS_WARNING);
        $now      = time();

        $row = [
            'action'          => substr($action, 0, 64),
            'status'          => $status,
            'products_synced' => (int)($extra['products_synced'] ?? 0),
            'orders_imported' => (int)($extra['orders_imported'] ?? 0),
            'errors'          => (string)($extra['errors'] ?? ($is_bad ? $message : '')),
            'details'         => (string)($extra['details'] ?? ($is_bad ? '' : $message)),
            'started'         => (int)($extra['started'] ?? $now),
            'finished'        => (int)($extra['finished'] ?? $now),
            'duration_ms'     => (int)($extra['duration_ms'] ?? 0),
        ];

        // `status` is the only judge, so a writer may not say "ok" while
        // passing an error text that nobody would read. The run is promoted
        // to error, and the inconsistency is logged.
        if (trim($row['errors']) !== ''
            && in_array($bucket, [self::STATUS_OK, self::STATUS_SKIPPED], true)) {
            lflister_log(sprintf(
                '[LaFactory Lister WC][sync-log] action %s reported "%s" but carried an error text, promoted to %s',
                $action, $status, self::STATUS_ERROR
            ));
            $row['status'] = self::STATUS_ERROR;
        }

        // A warning keeps its message in `errors` (it reports a problem),
        // while other context, when provided, stays in `details`.
        $ok = LFLISTER_DB::insert(LFLISTER_DB::table('sync_log'), $row);
        return $ok ? (int)$wpdb->insert_id : 0;
    }

    /**
     * Single writer of a relist outcome.
     *
     * Both the AUTOMATIC path (auto_relist) and the MANUAL path (AJAX
     * lflister_publish_product) go through here, so relist_attempts,
     * last_relist_at and the sync log are updated the same way.
     *
     * The `max_relist_attempts` guard (see auto_relist) reads
     * relist_attempts, so manual relists refused by eBay must raise the
     * counter too.
     *
     * @param int    $listing_id lflister_listings row
     * @param bool   $ok         outcome of the eBay call
     * @param string $origin     'auto' (cron) or 'manual' (human click)
     * @param string $note       context for the log
     * @param bool   $log        false for the cron: the cron_sync run already
     *                           writes the full auto-relist report in its
     *                           `details` column, one more row per candidate
     *                           would duplicate it.
     * @return void
     */
    public static function record_relist_outcome(int $listing_id, bool $ok, string $origin = 'auto', string $note = '', bool $log = true, int $duration_ms = 0): void
    {
        global $wpdb;
        if ($listing_id <= 0) return;

        $table = LFLISTER_DB::table('listings');
        $row   = $wpdb->get_row($wpdb->prepare(
            "SELECT id, ebay_item_id, product_id, relist_attempts FROM {$wpdb->prefix}lflister_listings WHERE id = %d",
            $listing_id
        ), ARRAY_A);
        if (!$row) return;

        $attempts = (int)($row['relist_attempts'] ?? 0);
        $wpdb->update($table,
            $ok ? ['relist_attempts' => 0,             'last_relist_at' => time()]
                : ['relist_attempts' => $attempts + 1, 'last_relist_at' => time()],
            ['id' => $listing_id]
        );

        if (!$log) return;

        self::log_event(
            'relist_' . ($origin === 'manual' ? 'manual' : 'auto'),
            $ok ? self::STATUS_OK : self::STATUS_ERROR,
            sprintf('listing #%d (item %s, product %d) relist %s [origin=%s]%s',
                $listing_id,
                (string)($row['ebay_item_id'] ?? '-'),
                (int)($row['product_id'] ?? 0),
                $ok ? 'succeeded' : 'failed',
                $origin,
                $note !== '' ? ' : ' . $note : ''),
            // A relist is an AddItem on eBay: record its real duration.
            ['products_synced' => $ok ? 1 : 0, 'duration_ms' => $duration_ms]
        );
    }

    /**
     * Detect published listings whose stored values diverge from the current
     * template (price/qty/title) and offer a ReviseInventoryStatus realign.
     *
     * A multi-variation listing (`per_sku`) is judged and pushed variation by
     * variation: eBay refuses an item-level price or quantity on it, so the
     * bulk revision would only refuse it.
     * - quantity: the stock sync's test, the sum of the per-SKU quantities
     *   against the mirror, and which SKU holds what once a push recorded it;
     * - price: the per-SKU prices eBay last confirmed for this ItemID; before
     *   any push recorded them, the parent price against the mirror, which is
     *   the price sync's test.
     *
     * @return array {
     *   ts, dry_run, template_id,
     *   divergent: [ {listing_id, ebay_item_id, product_id, fields:{title?,price?,qty?},
     *                 per_sku?, variations?:[{sku,qty,price}]}, ... ],
     *   would_revise|revised, errors
     * }
     */
    public static function reconcile_template_drift(int $template_id, bool $dry_run = true): array
    {
        global $wpdb;
        $tpl = class_exists('LFLISTER_Templates') ? LFLISTER_Templates::get($template_id) : null;
        if (!$tpl) {
            return ['ts' => gmdate('c'), 'dry_run' => $dry_run, 'template_id' => $template_id,
                    'error' => 'template not found'];
        }

        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}lflister_listings
             WHERE template_id = %d AND status = 'Active'",
            $template_id
        ), ARRAY_A);

        $divergent = [];
        $targets = [];
        foreach ($rows as $row) {
            $product = wc_get_product((int)$row['product_id']);
            if (!$product) continue;

            $listing_id     = (int)$row['id'];
            $item_id        = (string)$row['ebay_item_id'];
            $listing_currency = (string)($row['currency'] ?? '');
            // Priced in the currency the listing carries on eBay: a template
            // currency changed since its publication applies to new listings.
            $listing_tpl    = $listing_currency !== '' ? array_merge($tpl, ['currency' => $listing_currency]) : $tpl;
            $expected_price = (float)LFLISTER_Pricing::calculate((float)$product->get_price(), $listing_tpl);
            $price_drift    = abs($expected_price - (float)$row['ebay_price']) > 0.005;
            $quantities     = self::variation_inventory((int)$row['product_id'], $template_id, $listing_id, $item_id);
            $var_state      = null;
            $variations     = [];
            if ($quantities !== null) {
                $expected_qty = 0;
                foreach ($quantities as $quantity_row) {
                    $expected_qty += (int)$quantity_row['qty'];
                }
                $var_state = ['total' => $expected_qty, 'signature' => self::variation_qty_signature($quantities)];
                $qty_drift = $expected_qty !== (int)$row['ebay_quantity']
                    || self::variation_quantities_match((int)$row['product_id'], $listing_id, $var_state['signature']) === false;
                $prices = self::variation_prices((int)$row['product_id'], $template_id, $listing_currency) ?: [];
                $prices_match = self::variation_prices_match(
                    (int)$row['product_id'], $listing_id, $item_id, self::variation_price_signature($prices)
                );
                if ($prices_match !== null) {
                    $price_drift = !$prices_match;
                }
                $price_by_sku = [];
                foreach ($prices as $price_row) {
                    $price_by_sku[(string)$price_row['sku']] = (float)$price_row['price'];
                }
                foreach ($quantities as $quantity_row) {
                    $sku = (string)$quantity_row['sku'];
                    // A string: PHP serializes floats with 17 significant
                    // digits, and 13.199999999999999 is unreadable in a preview.
                    $variations[] = [
                        'sku'   => $sku,
                        'qty'   => (int)$quantity_row['qty'],
                        'price' => isset($price_by_sku[$sku]) ? number_format($price_by_sku[$sku], 2, '.', '') : null,
                    ];
                }
            } else {
                // The expected quantity is what the plugin WOULD SEND
                // (listing_qty), not the raw stock. This avoids false gaps for
                // a product without stock management (null is not 0) and for
                // a template in qty_fixed mode.
                $expected_qty = LFLISTER_Export::listing_qty(
                    LFLISTER_Export::build_product_data($product, $tpl), $tpl
                );
                $qty_drift = $expected_qty !== (int)$row['ebay_quantity'];
            }
            $expected_title = self::compute_title($product, $tpl);

            $diff = [];
            if ($price_drift) {
                $diff['price'] = ['was' => (float)$row['ebay_price'], 'now' => $expected_price];
            }
            if ($qty_drift) {
                $diff['qty'] = ['was' => (int)$row['ebay_quantity'], 'now' => $expected_qty];
            }
            if ($expected_title !== '' && trim($expected_title) !== trim((string)($row['title'] ?? ''))) {
                $diff['title'] = ['was' => (string)($row['title'] ?? ''), 'now' => $expected_title];
            }

            if ($diff) {
                $entry = [
                    'listing_id'   => $listing_id,
                    'ebay_item_id' => $item_id,
                    'product_id'   => (int)$row['product_id'],
                    'fields'       => $diff,
                ];
                if ($var_state !== null) {
                    $entry['per_sku'] = true;
                    $entry['variations'] = $variations;
                    $targets[$listing_id] = ['row' => $row, 'state' => $var_state, 'price' => $expected_price];
                }
                $divergent[] = $entry;
            }
        }

        $report = [
            'ts'          => gmdate('c'),
            'dry_run'     => $dry_run,
            'template_id' => $template_id,
            'divergent'   => $divergent,
            'errors'      => [],
        ];

        if ($dry_run || empty($divergent)) {
            $report['would_revise'] = count($divergent);
            return $report;
        }

        // Apply : ReviseInventoryStatus batch (lightweight, no title revise here).
        $updates = [];
        $per_sku = [];
        foreach ($divergent as $d) {
            $iid = $d['ebay_item_id'];
            $price = $d['fields']['price']['now'] ?? null;
            $qty   = $d['fields']['qty']['now'] ?? null;
            if ($price === null && $qty === null) continue;
            if (!empty($d['per_sku'])) {
                $per_sku[] = $targets[(int)$d['listing_id']];
                continue;
            }
            // Only the fields that drifted: bulk_revise_inventory() reads a
            // present key as a value, and a null quantity would end the listing.
            $update = ['id' => (int)$d['listing_id'], 'ebay_item_id' => $iid];
            if ($price !== null) {
                $update['price'] = $price;
            }
            if ($qty !== null) {
                $update['quantity'] = $qty;
            }
            $updates[] = $update;
        }
        // Empty, it still checks the caller's right to mutate.
        $revision = self::bulk_revise_inventory($updates);
        if ($per_sku) {
            foreach ($per_sku as $target) {
                $result = self::realign_variation_listing($target['row'], $tpl, $target['state'], $target['price']);
                $revision['requested']++;
                $revision['results'][] = $result;
                if (!empty($result['ok'])) {
                    $revision['confirmed']++;
                } else {
                    $revision['failed']++;
                    $revision['errors'][] = (string)$result['error'];
                }
            }
            $revision['errors'] = array_values(array_unique(array_filter(array_map('strval', $revision['errors']))));
            $revision['ok'] = $revision['failed'] === 0 && $revision['confirmed'] === $revision['requested'];
            $revision['partial'] = $revision['confirmed'] > 0 && !$revision['ok'];
            $failure_codes = [];
            foreach ($revision['results'] as $result) {
                if (empty($result['ok'])) {
                    $failure_codes[(string)($result['code'] ?? 'remote_error')] = true;
                }
            }
            $revision['code'] = $revision['ok'] ? '' : (count($failure_codes) === 1 ? (string)key($failure_codes) : 'remote_error');
        }
        $report['revised'] = (int)($revision['confirmed'] ?? 0);
        $report['errors'] = array_values(array_unique(array_merge(
            $report['errors'],
            (array)($revision['errors'] ?? [])
        )));
        $report['revision'] = $revision;
        return $report;
    }

    /**
     * Realign one multi-variation listing, price and quantity per SKU, under
     * its account's mutation lock, as bulk_revise_inventory() does for a
     * single listing. The mirror moves only once eBay acknowledged every
     * chunk; a listing with every variation sold out is ended, as the stock
     * push ends it.
     *
     * @param array $row   lflister_listings row
     * @param array $tpl   its template
     * @param array $state {total:int, signature:string} of its variations
     * @return array{ok:bool,listing_id:int,code:string,error?:string,variations?:int}
     */
    private static function realign_variation_listing(array $row, array $tpl, array $state, float $expected_price): array
    {
        global $wpdb;
        $listing_id = (int)$row['id'];
        $item_id    = (string)$row['ebay_item_id'];
        $refused = static function (string $code, string $message) use ($listing_id): array {
            return ['ok' => false, 'listing_id' => $listing_id, 'code' => $code, 'error' => $message];
        };

        $account_id = LFLISTER_OAuth::listing_account_id((int)($tpl['account_id'] ?? 0));
        if ($account_id <= 0) {
            /* translators: %d: local listing ID */
            return $refused('missing_account', sprintf(__('Listing #%d has no exact eBay account.', 'lafactory-lister-for-ebay'), $listing_id));
        }
        if (self::claim_mutation_lock('account:' . $account_id) === null) {
            return $refused('mutation_busy', __('Another eBay mutation is already running for this account.', 'lafactory-lister-for-ebay'));
        }

        if ((int)$state['total'] <= 0) {
            $end = LFLISTER_Export::end_listing_by_id($listing_id);
            if (!empty($end['ok']) && !empty($end['local_ended'])) {
                return ['ok' => true, 'listing_id' => $listing_id, 'code' => 'ended'];
            }
            $messages = array_values(array_filter(array_map('strval', (array)($end['errors'] ?? []))));
            return $refused(
                (string)($end['code'] ?? 'remote_error'),
                $messages ? implode(' | ', $messages) : __('The listing end was not confirmed.', 'lafactory-lister-for-ebay')
            );
        }

        $listing = $row;
        $listing['site_id'] = (int)($row['site_id'] ?? $tpl['site_id'] ?? 0);
        $push = self::sync_variation_listing($listing, $account_id);
        if (empty($push['ok'])) {
            return $refused('ebay_request_failed', (string)$push['error']);
        }
        if (empty($push['variation_listing']) || (int)$push['pushed'] <= 0) {
            /* translators: %d: listing ID */
            return $refused('invalid_request', sprintf(__('Listing #%d has no price or quantity update.', 'lafactory-lister-for-ebay'), $listing_id));
        }

        $fields = ['ebay_quantity' => (int)$state['total'], 'last_sync' => time()];
        if ($expected_price > 0) {
            // The parent price, as the price sync writes it after its own
            // per-SKU push: the two judges then read the same mirror.
            $fields['ebay_price'] = number_format($expected_price, 2, '.', '');
        }
        $saved = $wpdb->update(LFLISTER_DB::table('listings'), $fields, ['id' => $listing_id, 'ebay_item_id' => $item_id]);
        if ($saved === false) {
            return $refused('local_update_failed', __('eBay accepted the inventory update, but the local mirror could not be saved.', 'lafactory-lister-for-ebay'));
        }
        return ['ok' => true, 'listing_id' => $listing_id, 'code' => 'revised_variations', 'variations' => (int)$push['pushed']];
    }

    /**
     * Compute the title a listing should have for a given product + template:
     * the title the export sends, from the one builder that writes it.
     */
    private static function compute_title($product, array $tpl): string
    {
        return LFLISTER_Export::build_title(['product' => $product->get_name()], $tpl);
    }

    /**
     * Clean old sync logs.
     */
    public static function clean_logs(int $days = 30): int
    {
        global $wpdb;
        return (int)$wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}lflister_sync_log WHERE started < %d",
            time() - $days * 86400
        ));
    }

    /**
     * Get dashboard data.
     *
     * The indicators are scoped to the requested account, so the header that
     * names one account never shows the figures of all accounts.
     *
     * Link: listings.template_id -> templates.account_id, the same chain as
     * the reconciliation. The listings table has no account column.
     *
     * @param int $account_id 0 = all accounts.
     */
    public static function get_dashboard_data(int $account_id = 0): array
    {
        global $wpdb;

        $account_id = max(0, (int)$account_id);

        $orders_table = LFLISTER_DB::table('orders');
        $pending_orders = 0;
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $orders_table)) === $orders_table) {
            // The bell's definition of "to ship", both status vocabularies.
            if ($account_id > 0) {
                $pending_orders = (int)$wpdb->get_var($wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_orders
                    WHERE shipped_at IS NULL AND LOWER(COALESCE(order_status,'')) NOT IN ('shipped','fulfilled','cancelled','canceled','cancelledbybuyer','completed','complete','refunded')
                      AND status = 'active' AND account_id = %d LIMIT 1000",
                    $account_id
                ));
            } else {
                $pending_orders = (int)$wpdb->get_var(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_orders
                    WHERE shipped_at IS NULL AND LOWER(COALESCE(order_status,'')) NOT IN ('shipped','fulfilled','cancelled','canceled','cancelledbybuyer','completed','complete','refunded')
                      AND status = 'active' LIMIT 1000"
                );
            }
        }

        // Real listing counts per day for the last 7 days (by last_sync timestamp)
        $daily_counts = [];
        for ($i = 6; $i >= 0; $i--) {
            $day_start = strtotime('today -' . $i . ' days');
            $day_end   = $day_start + 86399;
            // Same scope as the KPIs, otherwise the chart contradicts the
            // figure right above it.
            $count = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
                  WHERE last_sync BETWEEN %d AND %d
                    AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
                $day_start, $day_end, $account_id, $account_id
            ));
            $daily_counts[] = $count;
        }

        // Sync activity (products synced per day)
        $sync_daily = [];
        for ($i = 6; $i >= 0; $i--) {
            $day_start = strtotime('today -' . $i . ' days');
            $day_end   = $day_start + 86399;
            // Both 'ok' and 'success' count: inventory checks write 'success'.
            $synced = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COALESCE(SUM(products_synced), 0) FROM {$wpdb->prefix}lflister_sync_log
                  WHERE started BETWEEN %d AND %d AND (COALESCE(status,'') IN (%s,%s))",
                array_merge([$day_start, $day_end], self::STATUS_OK_ALIASES)
            ));
            $sync_daily[] = $synced;
        }

        // Error count for error rate widget (the dashboard ATTENTION card).
        // Counts only runs whose STATUS says they failed, ignoring the
        // `errors` column, so a successful action that left a note is never
        // reported as a sync error.
        $errors_7d = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_sync_log WHERE started > %d
               AND (NOT (COALESCE(status,'') = %s)
                    AND NOT (COALESCE(status,'') IN (%s,%s))
                    AND NOT (COALESCE(status,'') IN (%s,%s))
                    AND NOT (COALESCE(status,'') = %s))",
            array_merge(
                [strtotime('-7 days'), self::STATUS_RUNNING],
                self::STATUS_OK_ALIASES,
                self::STATUS_SKIPPED_ALIASES,
                [self::STATUS_WARNING]
            )
        ));

        // Total product assignments
        $total_assigned = (int)$wpdb->get_var("SELECT COUNT(DISTINCT product_id) FROM {$wpdb->prefix}lflister_template_products");

        $listing_counts = [];
        foreach (['active_count' => 'Active', 'ended_count' => 'Ended', 'pending_count' => 'Pending'] as $key => $listing_status) {
            $listing_counts[$key] = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
                  WHERE status = %s
                    AND (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
                $listing_status, $account_id, $account_id
            ));
        }

        $total_listings = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_listings
              WHERE (%d = 0 OR template_id IN (SELECT template_id FROM {$wpdb->prefix}lflister_templates WHERE account_id = %d))",
            $account_id, $account_id
        ));

        $templates_count = (int)$wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->prefix}lflister_templates
              WHERE deleted_at IS NULL AND (%d = 0 OR account_id = %d)",
            $account_id, $account_id
        ));

        return [
            'account_id'      => $account_id,
            // True when an account is selected, so the screen can mark the
            // counters the data cannot always attach to an account (pending
            // orders) instead of letting them read like the others.
            'scoped_by_account' => $account_id > 0,
            'active_count'    => $listing_counts['active_count'],
            'ended_count'     => $listing_counts['ended_count'],
            'total_listings'  => $total_listings,
            'pending_count'   => $listing_counts['pending_count'],
            'templates_count' => $templates_count,
            'last_sync'       => get_option('lflister_last_cron_run', 0),
            'is_connected'    => LFLISTER_OAuth::is_connected(),
            'sync_interval'   => LFLISTER_Settings::get('sync_interval'),
            'pending_orders'  => $pending_orders,
            'daily_counts'    => $daily_counts,
            'sync_daily'      => $sync_daily,
            'errors_7d'       => $errors_7d,
            'total_assigned'  => $total_assigned,
        ];
    }
}
