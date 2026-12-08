<?php
/**
 * Tam Rank™ — where the stored page sources live.
 *
 * From 1.3.9 to 1.3.12 the last fetched page source of a post (schema
 * detection, content analysis, link graph) was kept in post meta, about 600 KB
 * per scanned post and up to 1 MB. WordPress loads all meta of a post at once
 * (update_meta_cache()), so every query that loaded posts carried those copies
 * along: ten posts on a blog index meant megabytes of HTML nobody read, and the
 * audit page ran out of memory. From 1.3.13 the copy has its own table, read
 * only by the code that asks for it. The fetch time stays in post meta
 * (TAMRANK_RENDERED_SOURCE_AT_META): a few bytes, and the link graph and the
 * freshness rules read it as before.
 *
 * The copies left in post meta by earlier versions are moved or removed in
 * portions after the update (cleanup_batch()): one that a reader could still
 * use (it has a fetch time and is newer than the last theme switch or theme or
 * plugin update) moves to the table inside the database, the rest is deleted.
 * Until that is done, a post without a row here is still read from post meta,
 * one key only, so nothing changes for the readers in between.
 *
 * From table version 1.1.0 a copy is stored compressed (zsource), in the
 * format of MySQL's COMPRESS(): four bytes little-endian length, then a zlib
 * stream. PHP writes it with gzcompress(), the cleanup writes it with
 * COMPRESS() inside the database, and both read back with gzuncompress().
 * Rows written before that (source, plain) stay readable and are compressed in
 * portions after the update. Without zlib a copy is stored plain, as before.
 * A version that only knows the source column reads a compressed row as no
 * copy and fetches the page again.
 *
 * From table version 1.2.0 (1.3.14) a copy is the page as the analyses read
 * it, not the whole response: the scripts and styles of the head go (slim()). It is stored in
 * zsource as SLIM_MAGIC, four bytes little-endian length, then a zlib stream.
 * The magic starts with a zero length, so 1.3.13 reads such a row as no copy
 * and fetches the page again instead of reading it wrongly. Rows of 1.3.13
 * (whole pages, plain or compressed) stay readable and are slimmed in portions
 * after the update (slim_batch()).
 *
 * Copies no reader can use any more are removed once a day, in portions
 * (expire_batch(), rule in is_expired()).
 *
 * @package TamRank
 * @since 1.3.13
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Rendered_Source_Store
{
    /** Schema version of the table. */
    const DB_VERSION = '1.2.0';

    /** Option holding the installed schema version. */
    const DB_VERSION_OPTION = 'tam_rank_rendered_sources_db_version';

    /** Post meta key of the copies before 1.3.13. */
    const LEGACY_META = '_tamrank_schema_rendered_source';

    /** Option set while copies in post meta are left to clean up: '1', absent when done. */
    const CLEANUP_OPTION = 'tamrank_rendered_source_cleanup';

    /** Option with the Unix time the cleanup last made progress. */
    const CLEANUP_PROGRESS_OPTION = 'tamrank_rendered_source_cleanup_at';

    /** Option set once any page source was ever stored on this site. */
    const EVER_OPTION = 'tamrank_rendered_source_ever';

    /** Option set while plain rows in the table are left to compress: '1', absent when done. */
    const COMPRESS_OPTION = 'tamrank_rendered_source_compress';

    /** Rows per compressing UPDATE: at most ~20 MB of copies per statement. */
    const COMPRESS_ROWS = 20;

    /** Cron hook that runs the cleanup. */
    const CRON_HOOK = 'tamrank_rendered_source_cleanup';

    /** Rows per DELETE: at most ~20 MB of copies per statement. */
    const CLEANUP_ROWS = 20;

    /**
     * Start of a slimmed copy in zsource. A zero length first, so a version
     * that only knows the 1.1.0 format reads it as no copy (1.3.14).
     */
    const SLIM_MAGIC = "\0\0\0\0S"; // 5 bytes; slim_batch() compares LEFT(zsource, 5).

    /** Option with the post ID the slimming of 1.3.13 rows has reached; absent when done. */
    const SLIM_OPTION = 'tamrank_rendered_source_slim';

    /** Rows read per slimming step: up to 1 MB each, read and written by PHP. */
    const SLIM_ROWS = 10;

    /** Option with the Unix time the last full pass over expired copies ended (autoloaded). */
    const EXPIRE_AT_OPTION = 'tamrank_rendered_source_expired_at';

    /** Option with the post ID the running pass over expired copies has reached; absent between passes. */
    const EXPIRE_CURSOR_OPTION = 'tamrank_rendered_source_expire_cursor';

    /** Rows looked at per expiry step (only IDs and times are read). */
    const EXPIRE_ROWS = 500;

    /** Last read of this request, so a second read of the same post is free. */
    private static $last = array('id' => 0, 'html' => null);

    /** Whether the table is known to exist in this request. */
    private static $ready = null;

    /** Whether the table has the zsource column, per request. */
    private static $zcol = null;

    /** Whether the database's COMPRESS() matches gzuncompress(), per request. */
    private static $db_compress = null;

    /**
     * Fully qualified table name.
     *
     * @return string
     */
    public static function table()
    {
        global $wpdb;

        return $wpdb->prefix . 'tam_rank_rendered_sources';
    }

    /**
     * Hooks. Called once from the plugin bootstrap.
     */
    public static function init()
    {
        add_action(self::CRON_HOOK, array(__CLASS__, 'run_cron'));
        add_action('deleted_post', array(__CLASS__, 'forget_post'));
        add_action('admin_init', array(__CLASS__, 'admin_tick'));
        if ((get_option(self::CLEANUP_OPTION) || get_option(self::COMPRESS_OPTION) || false !== get_option(self::SLIM_OPTION, false) || self::expire_due())
            && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time(), self::CRON_HOOK);
        }
    }

    /**
     * Create the table when the stored schema version is behind, and plan the
     * cleanup of copies in post meta when there are any.
     *
     * @return bool True when the table was installed in this call.
     */
    public static function maybe_install()
    {
        $installed = (string) get_option(self::DB_VERSION_OPTION, '0');
        if (version_compare($installed, self::DB_VERSION, '>=')) {
            return false;
        }

        global $wpdb;
        $table = self::table();
        $charset_collate = $wpdb->get_charset_collate();
        // source: same column type as meta_value, for a plain copy (rows from
        // table version 1.0.0, or a host without zlib). zsource: the
        // compressed copy, bytes only.
        $sql = "CREATE TABLE $table (
            post_id bigint(20) unsigned NOT NULL,
            source longtext NOT NULL,
            zsource longblob NULL,
            PRIMARY KEY  (post_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table schema creation via dbDelta().

        self::$ready = null;
        self::$zcol = null;
        if (!self::table_exists() || !self::has_zsource()) {
            self::$ready = null;
            return false;
        }
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
        self::arm_cleanup_if_needed();
        if ('0' !== $installed && version_compare($installed, '1.2.0', '<')) {
            // Rows of table 1.0.0 (plain) and 1.1.0 (compressed) hold whole
            // pages: slimming handles both, so 1.0.0 rows skip the separate
            // compressing step.
            delete_option(self::COMPRESS_OPTION);
            self::arm_slim();
        }

        return true;
    }

    /**
     * Does the table have the zsource column (table version 1.1.0)?
     *
     * @return bool
     */
    private static function has_zsource()
    {
        if (null !== self::$zcol) {
            return self::$zcol;
        }
        global $wpdb;
        $table = self::table();
        $suppress = $wpdb->suppress_errors(true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- schema probe of the own table, only the prefix-built name is interpolated
        $col = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM {$table} LIKE %s", 'zsource'));
        $wpdb->suppress_errors($suppress);
        self::$zcol = ('zsource' === $col);

        return self::$zcol;
    }

    /**
     * Can PHP write and read compressed copies here?
     *
     * @return bool
     */
    public static function can_compress()
    {
        return function_exists('gzcompress') && function_exists('gzuncompress') && self::has_zsource();
    }

    /**
     * A copy in the stored format: length, then a zlib stream (as COMPRESS()).
     *
     * @param string $html Source.
     * @return string|false
     */
    private static function encode($html)
    {
        $z = gzcompress($html, 6);

        return false === $z ? false : pack('V', strlen($html)) . $z;
    }

    /**
     * Is this zsource value a slimmed copy (1.3.14)?
     *
     * @param mixed $blob Stored bytes.
     * @return bool
     */
    private static function is_slim_blob($blob)
    {
        return is_string($blob) && 0 === strncmp($blob, self::SLIM_MAGIC, strlen(self::SLIM_MAGIC));
    }

    /**
     * The part of a fetched page the analyses read (1.3.14).
     *
     * Removes what no reader of a copy uses: the script and style blocks in
     * the head, except JSON-LD (the external-FAQ check reads those) and
     * blocks with markup or a builder shortcode inside (the regex-based schema
     * builders match those on a whole page). Everything else stays as it was:
     * the body with its scripts (a FAQ match can run across one), the head's
     * title, meta and link tags (the FAQ builder reads across them),
     * comments, noscript, svg and whitespace. So the content extraction, the schema readers, the main
     * content of the read layer and the header/footer split of the link graph
     * see the same document (tests/rendered-source-slim-1314-harness.php).
     *
     * A regular expression, no DOM: it runs on every stored fetch of up to a
     * few hundred kilobytes. When the expression gives up (backtrack limit),
     * the page is kept whole.
     *
     * @param string $html Page source.
     * @return string
     */
    public static function slim($html)
    {
        $html = (string) $html;
        if ('' === $html) {
            return $html;
        }

        // Only inside the head: a script in the body can sit between the words
        // a schema builder matches across (FAQ on three of 26 real pages).
        if (!preg_match('~<head(?=[\s>/])[^>]*+>~i', $html, $m, PREG_OFFSET_CAPTURE)) {
            return $html;
        }
        $start = $m[0][1] + strlen($m[0][0]);
        $end   = stripos($html, '</head', $start);
        if (false === $end) {
            return $html;
        }
        // Tokens in document order, so a comment that mentions <script> is
        // left alone, as the HTML parser leaves it. A scan with strpos, not
        // one expression over the whole head: a script of a megabyte would
        // run into the backtrack limit.
        $src  = substr($html, $start, $end - $start);
        $head = '';
        $pos  = 0;
        while (preg_match('~<!--|<(script|style)(?=[\s>/])([^>]*+)>~i', $src, $o, PREG_OFFSET_CAPTURE, $pos)) {
            $at = $o[0][1];
            if ('<!--' === $o[0][0]) {
                $close = strpos($src, '-->', $at + 4);
                $stop  = false === $close ? strlen($src) : $close + 3;
                $head .= substr($src, $pos, $stop - $pos);
                $pos   = $stop;
                continue;
            }
            $tag   = strtolower($o[1][0]);
            $open  = $at + strlen($o[0][0]);
            $close = stripos($src, '</' . $tag, $open);
            if (false === $close || !preg_match('~\G</' . $tag . '\s*>~i', $src, $c, 0, $close)) {
                // Unclosed: leave the rest as it is.
                break;
            }
            $stop  = $close + strlen($c[0]);
            $head .= substr($src, $pos, $at - $pos);
            $head .= self::slim_token(array(substr($src, $at, $stop - $at), $tag, $o[2][0], substr($src, $open, $close - $open)));
            $pos   = $stop;
        }
        $head .= substr($src, $pos);

        return substr($html, 0, $start) . $head . substr($html, $end);
    }

    /**
     * slim(): keep a comment, JSON-LD and blocks with markup, drop other scripts and styles.
     *
     * @param array $m Match.
     * @return string
     */
    public static function slim_token($m)
    {
        if (empty($m[1])) {
            return $m[0];
        }
        if ('script' === strtolower($m[1]) && preg_match('~\btype\s*=\s*["\']?\s*application/ld\+json~i', $m[2])) {
            return $m[0];
        }
        // Markup or a shortcode inside a script (a template string with an
        // <img>, say) is read by the regex-based schema builders on a whole
        // page: such a block stays, so their outcome does not change.
        if (isset($m[3]) && (false !== strpos($m[3], '<') || preg_match('~\[(?:et_pb_|vc_|fusion_)~i', $m[3]))) {
            return $m[0];
        }

        return '';
    }

    /**
     * Read a compressed copy back. A copy that does not unpack to its stated
     * length reads as none.
     *
     * @param string $blob Stored bytes.
     * @return string|null
     */
    private static function decode($blob)
    {
        if (!is_string($blob) || strlen($blob) < 5 || !function_exists('gzuncompress')) {
            return null;
        }
        if (self::is_slim_blob($blob)) {
            $blob = substr($blob, strlen(self::SLIM_MAGIC));
            if (strlen($blob) < 5) {
                return null;
            }
        }
        $len = unpack('V', substr($blob, 0, 4));
        $len = (int) $len[1];
        if ($len <= 0) {
            return null;
        }
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a damaged copy reads as none, without a warning per read
        $html = @gzuncompress(substr($blob, 4), $len);

        return (is_string($html) && strlen($html) === $len) ? $html : null;
    }

    /**
     * Does the table exist?
     *
     * @return bool
     */
    private static function table_exists()
    {
        if (null !== self::$ready) {
            return self::$ready;
        }
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema probe
        self::$ready = ($table === $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))));

        return self::$ready;
    }

    /**
     * Is the table there to read and write?
     *
     * Checked once per request that uses a source, not taken from the stored
     * version alone: a site moved or restored with only the core tables keeps
     * the option and loses the table. Then the table is created again.
     *
     * @return bool
     */
    public static function ready()
    {
        if (null !== self::$ready) {
            return self::$ready;
        }
        if (self::table_exists()) {
            return true;
        }
        if ('0' !== (string) get_option(self::DB_VERSION_OPTION, '0')) {
            delete_option(self::DB_VERSION_OPTION);
            self::$ready = null;
            self::maybe_install();
        }

        return (bool) self::$ready;
    }

    /**
     * The stored source of a post, regardless of its age.
     *
     * @param int $post_id Post ID.
     * @return string|null Source, or null when none is stored.
     */
    public static function get($post_id)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return null;
        }
        if (self::$last['id'] === $post_id) {
            return self::$last['html'];
        }

        global $wpdb;
        $html = null;
        if (self::ready()) {
            $table = self::table();
            $cols = self::has_zsource() ? 'source, zsource' : 'source, NULL AS zsource';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, only the prefix-built name and a fixed column list are interpolated; a copy stays out of the object cache on purpose
            $row = $wpdb->get_row($wpdb->prepare("SELECT {$cols} FROM {$table} WHERE post_id = %d", $post_id));
            if ($row) {
                $html = (is_string($row->zsource) && '' !== $row->zsource) ? self::decode($row->zsource) : null;
                if (null === $html && is_string($row->source) && '' !== $row->source) {
                    $html = $row->source;
                }
            }
        }
        if (null === $html && self::legacy_pending()) {
            $html = self::legacy_get($post_id);
        }
        $html = (is_string($html) && '' !== $html) ? $html : null;

        self::$last = array('id' => $post_id, 'html' => $html);

        return $html;
    }

    /**
     * Is a source stored for this post? Asks without reading it.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function exists($post_id)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return false;
        }
        if (self::$last['id'] === $post_id) {
            return null !== self::$last['html'];
        }
        global $wpdb;
        if (self::ready()) {
            $table = self::table();
            // A compressed copy counts only where it can be read back.
            $where = self::can_compress() ? "(source <> '' OR LENGTH(zsource) > 4)" : "source <> ''";
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, only the prefix-built name and a fixed condition are interpolated; one existence check
            if ($wpdb->get_var($wpdb->prepare("SELECT post_id FROM {$table} WHERE post_id = %d AND {$where}", $post_id))) {
                return true;
            }
        }
        if (!self::legacy_pending()) {
            return false;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one key of one post, deliberately not through update_meta_cache()
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND meta_value <> '' LIMIT 1", $post_id, self::LEGACY_META));
    }

    /**
     * Store a source, replacing what was there. The caller passes it slimmed
     * (tamrank_store_rendered_source() does); it is stored as given.
     *
     * @param int    $post_id Post ID.
     * @param string $html    Source.
     * @return bool Whether it was stored.
     */
    public static function put($post_id, $html)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !is_string($html) || '' === $html) {
            return false;
        }
        if (!self::ready() && !self::maybe_install()) {
            return false;
        }

        global $wpdb;
        $ok = false;
        $blob = self::can_compress() ? self::encode($html) : false;
        if (false !== $blob) {
            $blob = self::SLIM_MAGIC . $blob;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; a source stays out of the object cache on purpose
            $ok = false !== $wpdb->replace(self::table(), array('post_id' => $post_id, 'source' => '', 'zsource' => $blob), array('%d', '%s', '%s'));
        }
        if (!$ok) {
            // Without zlib, or a database that refused the bytes: plain, as before 1.1.0.
            $plain = self::has_zsource() ? array('post_id' => $post_id, 'source' => $html, 'zsource' => null) : array('post_id' => $post_id, 'source' => $html);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; a source stays out of the object cache on purpose
            $ok = false !== $wpdb->replace(self::table(), $plain, array('%d', '%s', '%s'));
        }
        self::$last = array('id' => 0, 'html' => null);
        if (!$ok) {
            return false;
        }
        if (self::legacy_pending()) {
            delete_post_meta($post_id, self::LEGACY_META);
        }
        if (!get_option(self::EVER_OPTION)) {
            update_option(self::EVER_OPTION, '1', false);
        }

        return true;
    }

    /**
     * Remove the stored source of a post.
     *
     * @param int $post_id Post ID.
     */
    public static function delete($post_id)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0) {
            return;
        }
        self::$last = array('id' => 0, 'html' => null);
        if (self::ready()) {
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; a source of up to 1 MB stays out of the object cache on purpose
            $wpdb->delete(self::table(), array('post_id' => $post_id), array('%d'));
        }
        // A copy from before 1.3.13 that the cleanup has not reached yet.
        delete_post_meta($post_id, self::LEGACY_META);
    }

    /**
     * A deleted post takes its source with it, as its post meta did.
     *
     * @param int $post_id Post ID.
     */
    public static function forget_post($post_id)
    {
        $post_id = (int) $post_id;
        if ($post_id <= 0 || !self::ready()) {
            return;
        }
        self::$last = array('id' => 0, 'html' => null);
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- own table; a source of up to 1 MB stays out of the object cache on purpose
        $wpdb->delete(self::table(), array('post_id' => $post_id), array('%d'));
    }

    /**
     * Has this site ever stored a page source? A fetch that never worked is
     * told apart from one that failed this once (schema cards).
     *
     * @return bool
     */
    public static function ever_stored()
    {
        if (get_option(self::EVER_OPTION)) {
            return true;
        }
        global $wpdb;
        if (self::ready()) {
            $table = self::table();
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, only the prefix-built name is interpolated; one existence check
            if ($wpdb->get_var("SELECT post_id FROM {$table} LIMIT 1")) {
                return true;
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed existence check
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", self::LEGACY_META));
    }

    /**
     * Are there copies in post meta left to clean up?
     *
     * @return bool
     */
    public static function legacy_pending()
    {
        return (bool) get_option(self::CLEANUP_OPTION);
    }

    /**
     * One post's copy from before 1.3.13, read past the meta cache: a full
     * meta load of that post is exactly what this class avoids.
     *
     * @param int $post_id Post ID.
     * @return string|null
     */
    private static function legacy_get($post_id)
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one key of one post, deliberately not through update_meta_cache()
        $html = $wpdb->get_var($wpdb->prepare("SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id ASC LIMIT 1", (int) $post_id, self::LEGACY_META));

        return is_string($html) ? $html : null;
    }

    /**
     * Plan the cleanup when post meta holds copies. Also catches copies that
     * an older version wrote after a downgrade and a new update.
     *
     * @return bool Whether a cleanup is pending.
     */
    public static function arm_cleanup_if_needed()
    {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed existence check
        $any = $wpdb->get_var($wpdb->prepare("SELECT meta_id FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1", self::LEGACY_META));
        if (!$any) {
            return self::legacy_pending();
        }
        if (!get_option(self::EVER_OPTION)) {
            update_option(self::EVER_OPTION, '1', false);
        }
        if (!self::legacy_pending()) {
            update_option(self::CLEANUP_OPTION, '1', true);
            update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
        }
        if (function_exists('wp_next_scheduled') && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time(), self::CRON_HOOK);
        }

        return true;
    }

    /**
     * Cron: clean up for most of a request, then plan the next portion.
     */
    public static function run_cron()
    {
        $limit = (int) ini_get('max_execution_time');
        $budget = $limit > 0 ? min(20, max(2, (int) floor($limit / 2))) : 20;
        $start = microtime(true);
        $result = self::cleanup_batch((float) $budget);
        if ($result['done'] && !$result['busy']) {
            $left = (float) $budget - (microtime(true) - $start);
            $result = self::compress_batch(max(1.0, $left));
        }
        if ($result['done'] && !$result['busy']) {
            $left = (float) $budget - (microtime(true) - $start);
            $result = self::slim_batch(max(1.0, $left));
        }
        if ($result['done'] && !$result['busy'] && self::expire_due()) {
            $left = (float) $budget - (microtime(true) - $start);
            $result = self::expire_batch(max(1.0, $left));
        }
        if (!$result['done'] && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time() + 30, self::CRON_HOOK);
        }
    }

    /**
     * Admin page loads: look for copies an older version wrote (after a
     * downgrade), one indexed lookup on meta_key. And when the cleanup is pending but cron has not
     * moved it for 15 minutes (a host that blocks loopback requests), do one
     * short portion here.
     */
    public static function admin_tick()
    {
        if (wp_doing_ajax() || !self::ready()) {
            return;
        }
        $cleanup = self::arm_cleanup_if_needed();
        $compress = (bool) get_option(self::COMPRESS_OPTION);
        $slim = false !== get_option(self::SLIM_OPTION, false);
        if (!$cleanup && !$compress && !$slim) {
            // Expired copies: once a day by cron. When that has not run for
            // two days (no loopback), a short portion here.
            if ((int) get_option(self::EXPIRE_AT_OPTION, 0) < time() - 2 * DAY_IN_SECONDS
                && (int) get_option(self::CLEANUP_PROGRESS_OPTION, 0) < time() - 15 * MINUTE_IN_SECONDS) {
                self::expire_batch(1.0);
            }
            return;
        }
        if ((int) get_option(self::CLEANUP_PROGRESS_OPTION, 0) < time() - 15 * MINUTE_IN_SECONDS) {
            if ($cleanup) {
                self::cleanup_batch(1.0);
            } elseif ($compress) {
                self::compress_batch(1.0);
            } else {
                self::slim_batch(1.0);
            }
        }
    }

    /**
     * Move or remove copies in post meta for at most $seconds.
     *
     * Per portion of CLEANUP_ROWS rows: a copy a reader could still use (it
     * has a fetch time not older than the last theme switch or theme or plugin
     * update, see tamrank_rendered_source_is_fresh() and the link graph's
     * read_rendered_copy()) is copied to the table inside the database, without
     * PHP ever holding it, unless the table already has a newer one for that
     * post. Then the rows are deleted. Every step can run twice without harm:
     * INSERT IGNORE keeps what is there, a DELETE of a deleted row is a no-op.
     * A database lock keeps two runners (cron and an admin request) apart.
     *
     * @param float $seconds Time budget.
     * @return array{done:bool,moved:int,deleted:int,busy:bool}
     */
    public static function cleanup_batch($seconds = 20.0)
    {
        global $wpdb;
        $result = array('done' => false, 'moved' => 0, 'deleted' => 0, 'busy' => false);

        if (!self::legacy_pending()) {
            $result['done'] = true;
            return $result;
        }
        if (!self::ready()) {
            return $result;
        }

        $lock = self::db_lock(false);
        if ('0' === $lock) {
            $result['busy'] = true;
            return $result;
        }

        $table = self::table();
        $deadline = microtime(true) + max(0.1, (float) $seconds);
        $since = (int) get_option(defined('TAMRANK_RENDERED_SOURCE_SINCE_OPTION') ? TAMRANK_RENDERED_SOURCE_SINCE_OPTION : 'tamrank_rendered_source_since', 0);
        $at_key = defined('TAMRANK_RENDERED_SOURCE_AT_META') ? TAMRANK_RENDERED_SOURCE_AT_META : '_tamrank_rendered_source_at';
        // Moved copies are compressed inside the database when its COMPRESS()
        // gives what gzuncompress() reads back, else they move plain.
        $packed = self::db_compress_ok();
        $as_read = self::as_read_sql('meta_value');

        try {
            do {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time cleanup of post meta and the own table; only prefix-built table names and intval'd ID lists are interpolated, values bind via prepare()
                $rows = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT meta_id, post_id FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY meta_id ASC LIMIT %d",
                    self::LEGACY_META,
                    self::CLEANUP_ROWS
                ));
                if (empty($rows)) {
                    $result['done'] = true;
                    break;
                }

                $meta_ids = array();
                $post_ids = array();
                foreach ($rows as $row) {
                    $meta_ids[] = (int) $row->meta_id;
                    $post_ids[(int) $row->post_id] = true;
                }
                $post_ids = array_keys($post_ids);

                $post_sql = implode(',', array_map('intval', $post_ids));
                $times = array();
                foreach ((array) $wpdb->get_results($wpdb->prepare(
                    "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ({$post_sql})",
                    $at_key
                )) as $at) {
                    $times[(int) $at->post_id] = (int) $at->meta_value;
                }

                $seen = array();
                $failed = false;
                $kept = array();
                foreach ($rows as $row) {
                    $pid = (int) $row->post_id;
                    // The first row per post is the one get_post_meta( ..., true ) returned.
                    if (isset($seen[$pid])) {
                        continue;
                    }
                    $seen[$pid] = true;
                    $at = isset($times[$pid]) ? $times[$pid] : 0;
                    if ($at > 0 && $at >= $since) {
                        $copied = $packed
                            ? $wpdb->query($wpdb->prepare(
                                "INSERT IGNORE INTO {$table} (post_id, source, zsource) SELECT post_id, '', COMPRESS({$as_read}) FROM {$wpdb->postmeta} WHERE meta_id = %d AND meta_value <> ''",
                                (int) $row->meta_id
                            ))
                            : $wpdb->query($wpdb->prepare(
                                "INSERT IGNORE INTO {$table} (post_id, source) SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_id = %d AND meta_value <> ''",
                                (int) $row->meta_id
                            ));
                        if (false === $copied) {
                            // Not in the table: the copy stays in post meta,
                            // with every row of its post, and the next run
                            // tries again (1.3.14; until 1.3.13 the DELETE below
                            // removed it anyway).
                            $failed = true;
                            $kept[$pid] = true;
                            continue;
                        }
                        $result['moved'] += (int) $copied;
                    }
                }

                if ($failed) {
                    $meta_ids = array();
                    foreach ($rows as $row) {
                        if (!isset($kept[(int) $row->post_id])) {
                            $meta_ids[] = (int) $row->meta_id;
                        }
                    }
                }
                if (empty($meta_ids)) {
                    break;
                }
                $meta_sql = implode(',', array_map('intval', $meta_ids));
                $deleted = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_id IN ({$meta_sql})", self::LEGACY_META));
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                if (false === $deleted) {
                    break;
                }
                $result['deleted'] += (int) $deleted;
                foreach ($post_ids as $pid) {
                    wp_cache_delete($pid, 'post_meta');
                }
                update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
                if ($failed) {
                    // The rows that stayed would be picked first again: wait
                    // for the next run instead of retrying in a loop.
                    break;
                }
            } while (microtime(true) < $deadline);
        } finally {
            if ('1' === $lock) {
                self::db_lock(true);
            }
        }

        self::$last = array('id' => 0, 'html' => null);
        if ($result['done']) {
            delete_option(self::CLEANUP_OPTION);
            if (get_option(self::COMPRESS_OPTION) || false !== get_option(self::SLIM_OPTION, false)) {
                update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
            } else {
                delete_option(self::CLEANUP_PROGRESS_OPTION);
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
        }

        return $result;
    }

    /**
     * Plan compressing the plain rows in the table (written by table version
     * 1.0.0). Only when PHP and the database can do it; otherwise those rows
     * simply stay plain and readable.
     *
     * @return bool Whether compressing is pending.
     */
    public static function arm_compress_if_needed()
    {
        if (!self::ready() || !self::db_compress_ok()) {
            return false;
        }
        global $wpdb;
        $table = self::table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- own table, only the prefix-built name is interpolated; one existence check after the update
        $any = $wpdb->get_var("SELECT post_id FROM {$table} WHERE source <> '' LIMIT 1");
        if (!$any) {
            delete_option(self::COMPRESS_OPTION);
            return false;
        }
        update_option(self::COMPRESS_OPTION, '1', true);
        update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
        if (function_exists('wp_next_scheduled') && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time(), self::CRON_HOOK);
        }

        return true;
    }

    /**
     * Compress plain rows of the table for at most $seconds, inside the
     * database: PHP never holds the copies. Each portion is one UPDATE of
     * COMPRESS_ROWS rows; running it twice is harmless (a compressed row has
     * an empty source and is not picked again).
     *
     * @param float $seconds Time budget.
     * @return array{done:bool,compressed:int,busy:bool}
     */
    public static function compress_batch($seconds = 20.0)
    {
        global $wpdb;
        $result = array('done' => false, 'compressed' => 0, 'busy' => false);
        if (!get_option(self::COMPRESS_OPTION)) {
            $result['done'] = true;
            return $result;
        }
        if (!self::ready()) {
            return $result;
        }
        if (!self::db_compress_ok()) {
            // Nothing to gain here; the plain rows stay readable.
            delete_option(self::COMPRESS_OPTION);
            $result['done'] = true;
            return $result;
        }
        $lock = self::db_lock(false);
        if ('0' === $lock) {
            $result['busy'] = true;
            return $result;
        }

        $table = self::table();
        $as_read = self::as_read_sql('source');
        $deadline = microtime(true) + max(0.1, (float) $seconds);
        try {
            do {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time compression of the own table; only the prefix-built table name, a fixed CONVERT() and intval'd IDs are interpolated
                $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT post_id FROM {$table} WHERE source <> '' ORDER BY post_id ASC LIMIT %d",
                    self::COMPRESS_ROWS
                )));
                if (empty($ids)) {
                    $result['done'] = true;
                    break;
                }
                $id_sql = implode(',', $ids);
                $n = $wpdb->query("UPDATE {$table} SET zsource = COMPRESS({$as_read}), source = '' WHERE post_id IN ({$id_sql}) AND source <> ''");
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                if (false === $n) {
                    break;
                }
                $result['compressed'] += (int) $n;
                update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
            } while (microtime(true) < $deadline);
        } finally {
            if ('1' === $lock) {
                self::db_lock(true);
            }
        }

        self::$last = array('id' => 0, 'html' => null);
        if ($result['done']) {
            delete_option(self::COMPRESS_OPTION);
            if (!self::legacy_pending() && false === get_option(self::SLIM_OPTION, false)) {
                delete_option(self::CLEANUP_PROGRESS_OPTION);
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
        }

        return $result;
    }

    /**
     * Plan slimming the rows written before table version 1.2.0 (whole
     * pages). Runs from the first row on; a pass that has nothing to do ends
     * after one step.
     *
     * @return bool Whether slimming is pending.
     */
    public static function arm_slim()
    {
        if (!self::ready()) {
            return false;
        }
        update_option(self::SLIM_OPTION, '0', true);
        update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
        if (function_exists('wp_next_scheduled') && !wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_single_event(time(), self::CRON_HOOK);
        }

        return true;
    }

    /**
     * Slim the rows of 1.3.13 (whole pages, plain or compressed) for at most
     * $seconds (1.3.14).
     *
     * Walks the table once in post ID order, SLIM_ROWS rows per step. A row
     * already slimmed is skipped; a row no reader can use any more
     * (is_expired()) is removed; any other row is replaced by slim() of its
     * page, stored as put() would. Each write only applies while the row is
     * still in the old format, so a copy stored in the meantime is never
     * overwritten with an older one. A database lock keeps two runners apart.
     *
     * @param float $seconds Time budget.
     * @return array{done:bool,slimmed:int,expired:int,busy:bool}
     */
    public static function slim_batch($seconds = 20.0)
    {
        global $wpdb;
        $result = array('done' => false, 'slimmed' => 0, 'expired' => 0, 'busy' => false);
        $cursor = get_option(self::SLIM_OPTION, false);
        if (false === $cursor) {
            $result['done'] = true;
            return $result;
        }
        if (!self::ready()) {
            return $result;
        }
        $lock = self::db_lock(false);
        if ('0' === $lock) {
            $result['busy'] = true;
            return $result;
        }

        $table    = self::table();
        $cursor   = (int) $cursor;
        $deadline = microtime(true) + max(0.1, (float) $seconds);
        $magic    = self::SLIM_MAGIC;
        try {
            do {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- one-time conversion of the own table; only the prefix-built table name and a fixed condition are interpolated, values bind via prepare()
                $rows = (array) $wpdb->get_results($wpdb->prepare(
                    "SELECT post_id, source, zsource FROM {$table} WHERE post_id > %d ORDER BY post_id ASC LIMIT %d",
                    $cursor,
                    self::SLIM_ROWS
                ));
                if (empty($rows)) {
                    $result['done'] = true;
                    break;
                }
                $ids = array();
                foreach ($rows as $row) {
                    $ids[] = (int) $row->post_id;
                }
                $expired = self::expired_ids($ids);
                foreach ($rows as $row) {
                    $pid = (int) $row->post_id;
                    $cursor = $pid;
                    if (self::is_slim_blob($row->zsource)) {
                        continue;
                    }
                    if (isset($expired[$pid])) {
                        self::mark_ever();
                        $n = $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE post_id = %d AND (zsource IS NULL OR LEFT(zsource, 5) <> %s)", $pid, $magic));
                        $result['expired'] += (int) $n;
                        continue;
                    }
                    $html = (is_string($row->zsource) && '' !== $row->zsource) ? self::decode($row->zsource) : null;
                    if (null === $html && is_string($row->source) && '' !== $row->source) {
                        $html = $row->source;
                    }
                    if (null === $html) {
                        continue;
                    }
                    $html = self::slim($html);
                    $blob = self::can_compress() ? self::encode($html) : false;
                    if (false !== $blob) {
                        $n = $wpdb->query($wpdb->prepare("UPDATE {$table} SET source = '', zsource = %s WHERE post_id = %d AND (zsource IS NULL OR LEFT(zsource, 5) <> %s)", $magic . $blob, $pid, $magic));
                    } elseif ($html !== $row->source) {
                        $n = $wpdb->query($wpdb->prepare("UPDATE {$table} SET source = %s WHERE post_id = %d AND (zsource IS NULL OR LEFT(zsource, 5) <> %s)", $html, $pid, $magic));
                    } else {
                        $n = 0;
                    }
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                    $result['slimmed'] += (int) $n;
                }
                update_option(self::SLIM_OPTION, (string) $cursor, true);
                update_option(self::CLEANUP_PROGRESS_OPTION, time(), false);
                unset($rows);
            } while (microtime(true) < $deadline);
        } finally {
            if ('1' === $lock) {
                self::db_lock(true);
            }
        }

        self::$last = array('id' => 0, 'html' => null);
        if ($result['done']) {
            delete_option(self::SLIM_OPTION);
            if (!self::legacy_pending() && !get_option(self::COMPRESS_OPTION)) {
                delete_option(self::CLEANUP_PROGRESS_OPTION);
                wp_clear_scheduled_hook(self::CRON_HOOK);
            }
        }

        return $result;
    }

    /**
     * Is a pass over expired copies due (last full pass a day ago or more)?
     *
     * @return bool
     */
    public static function expire_due()
    {
        return false !== get_option(self::EXPIRE_CURSOR_OPTION, false)
            || (int) get_option(self::EXPIRE_AT_OPTION, 0) < time() - DAY_IN_SECONDS;
    }

    /**
     * Can no reader use a copy fetched at $fetched_at any more?
     *
     * The union of what the readers accept. The analyses, the schema readers
     * and the unverified flag read a copy only while it is fresh
     * (tamrank_rendered_source_is_fresh(): fetch time known, not older than
     * the last theme switch or theme or plugin update, not older than the
     * maximum age of 7 days). The link graph has no maximum age: it reads a
     * copy that is newer than that same switch or update and newer than the
     * post's last edit (TamRank_Link_Graph::read_rendered_copy()). A copy is
     * expired when neither holds, and stays expired: the switch time, the
     * last edit and the age only grow, and a new fetch writes a new row.
     *
     * @param int $fetched_at       Fetch time, 0 when unknown.
     * @param int $modified         Post's last edit (GMT, Unix time), or false when unknown.
     * @param int $since            Last theme switch or theme or plugin update.
     * @param int $max_age          Maximum age in seconds, 0 for none.
     * @param int $now              Now.
     * @return bool
     */
    public static function is_expired($fetched_at, $modified, $since, $max_age, $now)
    {
        $fetched_at = (int) $fetched_at;
        if ($fetched_at <= 0 || $fetched_at < (int) $since) {
            return true;
        }
        $fresh_age = $max_age <= 0 || $fetched_at >= $now - $max_age;
        $graph     = false === $modified || $fetched_at >= (int) $modified;

        return !$fresh_age && !$graph;
    }

    /**
     * Which of these rows hold a copy no reader can use? Also a row whose
     * post is gone.
     *
     * @param int[] $ids Post IDs with a row.
     * @return array<int,true>
     */
    private static function expired_ids(array $ids)
    {
        global $wpdb;
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids)) {
            return array();
        }
        $at_key  = defined('TAMRANK_RENDERED_SOURCE_AT_META') ? TAMRANK_RENDERED_SOURCE_AT_META : '_tamrank_rendered_source_at';
        $since   = (int) get_option(defined('TAMRANK_RENDERED_SOURCE_SINCE_OPTION') ? TAMRANK_RENDERED_SOURCE_SINCE_OPTION : 'tamrank_rendered_source_since', 0);
        $max_age = (int) apply_filters('tamrank_rendered_source_max_age', 7 * DAY_IN_SECONDS); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the plugin's own filter, see tamrank_rendered_source_is_fresh()
        $now     = time();
        $id_sql  = implode(',', $ids);

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- IDs and times only; intval'd ID list interpolated, the key binds via prepare()
        $posts = array();
        foreach ((array) $wpdb->get_results("SELECT ID, post_modified_gmt FROM {$wpdb->posts} WHERE ID IN ({$id_sql})") as $p) {
            $posts[(int) $p->ID] = $p->post_modified_gmt;
        }
        $times = array();
        foreach ((array) $wpdb->get_results($wpdb->prepare(
            "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ({$id_sql}) ORDER BY meta_id ASC",
            $at_key
        )) as $at) {
            // The first row per post is the one get_post_meta( ..., true ) returns.
            if (!isset($times[(int) $at->post_id])) {
                $times[(int) $at->post_id] = (int) $at->meta_value;
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        $out = array();
        foreach ($ids as $id) {
            if (!isset($posts[$id])) {
                $out[$id] = true;
                continue;
            }
            // Read exactly as the link graph does: strtotime( post_modified_gmt . ' UTC' ).
            $modified = strtotime($posts[$id] . ' UTC');
            if (self::is_expired(isset($times[$id]) ? $times[$id] : 0, $modified, $since, $max_age, $now)) {
                $out[$id] = true;
            }
        }

        return $out;
    }

    /**
     * Keep "a copy was ever stored" true once rows go (schema cards tell a
     * fetch that never worked apart from one that failed once).
     */
    private static function mark_ever()
    {
        if (!get_option(self::EVER_OPTION)) {
            update_option(self::EVER_OPTION, '1', false);
        }
    }

    /**
     * Remove copies no reader can use any more, for at most $seconds.
     *
     * One pass over the table in post ID order, EXPIRE_ROWS rows per step,
     * reading only IDs and times; the pass resumes where it stopped and ends
     * by noting the time, after which the next one is due a day later. Just
     * before a DELETE the fetch times are read again, so a copy stored in the
     * meantime stays.
     *
     * @param float $seconds Time budget.
     * @return array{done:bool,expired:int,busy:bool}
     */
    public static function expire_batch($seconds = 20.0)
    {
        global $wpdb;
        $result = array('done' => false, 'expired' => 0, 'busy' => false);
        if (!self::ready()) {
            return $result;
        }
        $lock = self::db_lock(false);
        if ('0' === $lock) {
            $result['busy'] = true;
            return $result;
        }

        $table    = self::table();
        $cursor   = (int) get_option(self::EXPIRE_CURSOR_OPTION, 0);
        $deadline = microtime(true) + max(0.1, (float) $seconds);
        try {
            do {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- cache upkeep of the own table; only the prefix-built table name and intval'd ID lists are interpolated, values bind via prepare()
                $ids = array_map('intval', (array) $wpdb->get_col($wpdb->prepare(
                    "SELECT post_id FROM {$table} WHERE post_id > %d ORDER BY post_id ASC LIMIT %d",
                    $cursor,
                    self::EXPIRE_ROWS
                )));
                if (empty($ids)) {
                    $result['done'] = true;
                    break;
                }
                $cursor  = end($ids);
                $expired = self::expired_ids($ids);
                if (!empty($expired)) {
                    self::mark_ever();
                    // The row version is noted first, then the fetch times are
                    // asked again: a copy stored since the first look has a new
                    // fetch time and stays. put() takes no lock, so a copy
                    // stored after this second look changes its row, and the
                    // DELETE only removes the version it checked (1.3.14,
                    // Greptile 4436933057).
                    $exp_sql = implode(',', array_map('intval', array_keys($expired)));
                    $version = array();
                    foreach ((array) $wpdb->get_results("SELECT post_id, MD5(CONCAT(source, IFNULL(zsource, ''))) AS v FROM {$table} WHERE post_id IN ({$exp_sql})") as $row) {
                        $version[(int) $row->post_id] = (string) $row->v;
                    }
                    foreach (array_keys(self::expired_ids(array_keys($expired))) as $gone_id) {
                        if (!isset($version[$gone_id])) {
                            continue;
                        }
                        $n = $wpdb->query($wpdb->prepare(
                            "DELETE FROM {$table} WHERE post_id = %d AND MD5(CONCAT(source, IFNULL(zsource, ''))) = %s",
                            $gone_id,
                            $version[$gone_id]
                        ));
                        if (false !== $n) {
                            $result['expired'] += (int) $n;
                        }
                    }
                }
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                update_option(self::EXPIRE_CURSOR_OPTION, (string) $cursor, false);
            } while (microtime(true) < $deadline);
        } finally {
            if ('1' === $lock) {
                self::db_lock(true);
            }
        }

        self::$last = array('id' => 0, 'html' => null);
        if ($result['done']) {
            delete_option(self::EXPIRE_CURSOR_OPTION);
            update_option(self::EXPIRE_AT_OPTION, time(), true);
        }

        return $result;
    }

    /**
     * A column as this connection receives it, for COMPRESS(): the bytes a
     * plain read returns, so the compressed copy unpacks to the same string.
     *
     * @param string $column Column name (fixed in code).
     * @return string SQL expression.
     */
    private static function as_read_sql($column)
    {
        global $wpdb;
        $charset = preg_replace('/[^a-z0-9_]/', '', strtolower((string) $wpdb->charset));

        return '' === $charset ? $column : "CONVERT({$column} USING {$charset})";
    }

    /**
     * Does the database's COMPRESS() give bytes that gzuncompress() reads back
     * here? Asked once per request; false without zlib in PHP, on a database
     * without COMPRESS() (SQLite) or when the round trip differs.
     *
     * @return bool
     */
    private static function db_compress_ok()
    {
        if (null !== self::$db_compress) {
            return self::$db_compress;
        }
        self::$db_compress = false;
        if (!self::can_compress()) {
            return false;
        }
        global $wpdb;
        $probe = 'TamRank <p>é ' . str_repeat('ab ', 40) . '</p> ';
        $suppress = $wpdb->suppress_errors(true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a function probe, not a data read
        $blob = $wpdb->get_var($wpdb->prepare('SELECT COMPRESS(%s)', $probe));
        $wpdb->suppress_errors($suppress);
        self::$db_compress = ($probe === self::decode($blob));

        return self::$db_compress;
    }

    /**
     * Take (no wait) or release the cleanup's database lock.
     *
     * @param bool $release True to release.
     * @return string|null '1' or '0' as the database answers, null without GET_LOCK.
     */
    private static function db_lock($release)
    {
        global $wpdb;
        $name = 'tr_rs_cleanup_' . substr(hash('sha256', (defined('DB_NAME') ? DB_NAME : '') . ':' . $wpdb->prefix), 0, 40);
        $suppress = $wpdb->suppress_errors(true);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock call, not a data read
        $got = $release
            ? $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name))
            : $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 0)', $name));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->suppress_errors($suppress);

        return null === $got ? null : (string) $got;
    }
}
