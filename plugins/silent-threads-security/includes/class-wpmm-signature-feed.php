<?php
if (!defined('ABSPATH')) exit;

class WPMM_Signature_Feed {

    const OPTION         = 'wpmm_sig_feed';
    const CRON_HOOK      = 'wpmm_signature_feed_sync';
    const REVIEW_PREFIX  = '[Live signature - review before acting] ';
    const MAX_SIGNATURES = 2000;
    const MAX_PATTERN    = 2000;
    const SEVERITIES     = ['critical', 'high', 'medium', 'low'];

    protected static $cache = null;
    protected static $disabled = [];

    public static function init() {
        add_action(self::CRON_HOOK, [__CLASS__, 'sync']);
        add_action('admin_post_wpmm_feed_sync_now', [__CLASS__, 'handle_sync_now']);
        if (did_action('init')) self::ensure_scheduled(); else add_action('init', [__CLASS__, 'ensure_scheduled'], 20);
    }

    public static function ensure_scheduled() {
        if (!wp_next_scheduled(self::CRON_HOOK)) wp_schedule_event(time() + 5 * MINUTE_IN_SECONDS, 'twicedaily', self::CRON_HOOK);
    }

    public static function reset_cache() {
        self::$cache = null;
        self::$disabled = [];
    }

    public static function status() {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    public static function signatures() {
        if (self::$cache !== null) return self::$cache;
        $s = self::status();
        self::$cache = isset($s['signatures']) && is_array($s['signatures']) ? $s['signatures'] : [];
        return self::$cache;
    }

    protected static function record_error($message) {
        $s = self::status();
        $s['last_error'] = $message;
        $s['checked_at'] = time();
        update_option(self::OPTION, $s, false);
        return new WP_Error('wpmm_feed', $message);
    }

    public static function sync() {
        if (!class_exists('WPMM_License') || !WPMM_License::is_valid()) return self::record_error('An active license is required to receive signature updates.');
        if (!WPMM_License::public_key_configured()) return self::record_error('Signature updates need the release signing key, which is not configured.');

        $current = self::status();
        $have = (int) ($current['version'] ?? 0);
        $res = WPMM_License::api_request('/feed/signatures', ['have_version' => $have, 'have_audience' => (string) ($current['audience'] ?? ''), 'accepts_paid' => (bool) apply_filters('wpmm_feed_accept_paid', false, 'signatures')]);
        if (is_wp_error($res)) return self::record_error($res->get_error_message());

        if (!empty($res['up_to_date'])) {
            $current['checked_at'] = time();
            $current['last_error'] = '';
            update_option(self::OPTION, $current, false);
            return true;
        }

        $payload = isset($res['payload']) && is_string($res['payload']) ? $res['payload'] : '';
        $sig = isset($res['signature']) && is_string($res['signature']) ? $res['signature'] : '';
        if ($payload === '' || $sig === '') return self::record_error('The signature feed response was incomplete.');
        if (strlen($payload) > 2 * 1024 * 1024) return self::record_error('The signature feed was larger than allowed.');
        if (!WPMM_License::verify_release_signature('wpmm-feed|signatures|' . $payload, $sig)) {
            return self::record_error('The signature feed was not signed by the official release key and was ignored.');
        }

        $feed = json_decode($payload, true);
        if (!is_array($feed) || ($feed['feed'] ?? '') !== 'signatures' || !isset($feed['version'], $feed['signatures']) || !is_array($feed['signatures'])) {
            return self::record_error('The signature feed format was not recognised.');
        }
        $version = (int) $feed['version'];
        $audience = ($feed['audience'] ?? '') === 'paid' ? 'paid' : 'free';
        // Free and paid feeds are numbered separately: after a plan change the other feed is taken as new.
        $same_feed = (string) (self::status()['audience'] ?? '') === $audience;
        if ($same_feed && $version <= $have) return self::record_error('An older or repeated signature feed was received and ignored.');

        // A paid feed is accepted when the Pro add-on confirms a paid licence (same filter as the other feeds).
        if ($audience === 'paid' && !(bool) apply_filters('wpmm_feed_accept_paid', false, 'signatures')) {
            return self::record_error('A paid-plan signature feed was received on a site without a paid plan and was ignored.');
        }
        if (count($feed['signatures']) > self::MAX_SIGNATURES) return self::record_error('The signature feed contained too many signatures.');

        $valid = []; $skipped = [];
        foreach ($feed['signatures'] as $raw) {
            $checked = self::validate_signature($raw);
            if (is_string($checked)) { $skipped[] = $checked; continue; }
            $valid[] = $checked;
        }

        $state = [
            'version'      => $version,
            'audience'     => $audience,
            'published_at' => sanitize_text_field((string) ($feed['published_at'] ?? '')),
            'fetched_at'   => time(),
            'checked_at'   => time(),
            'signatures'   => $valid,
            'skipped'      => array_slice($skipped, 0, 20),
            'previous_version' => $have,
            'last_error'   => '',
        ];
        update_option(self::OPTION, $state, false);
        self::$cache = null;
        if (class_exists('WPMM_Activity_Log')) {
            WPMM_Activity_Log::log('signature_feed_updated', 'version ' . $version, count($valid) . ' live signature(s) loaded' . ($skipped ? ', ' . count($skipped) . ' skipped as unsafe or invalid' : '') . '.');
        }
        return true;
    }

    public static function validate_signature($raw) {
        if (!is_array($raw)) return 'not an object';
        $id = (string) ($raw['id'] ?? '');
        if (!preg_match('/^[A-Za-z0-9_.\-]{1,64}$/', $id)) return 'invalid id';
        $pattern = (string) ($raw['pattern'] ?? '');
        if ($pattern === '' || strlen($pattern) > self::MAX_PATTERN) return $id . ': pattern missing or too long';
        if (!preg_match('/^(.).+\1([a-zA-Z]*)$/s', $pattern, $pm) || strpos($pm[2], 'e') !== false) return $id . ': pattern delimiters or modifiers not allowed';
        if (!self::regex_is_safe($pattern)) return $id . ': pattern failed the safety test';
        $severity = strtolower((string) ($raw['severity'] ?? ''));
        if (!in_array($severity, self::SEVERITIES, true)) return $id . ': invalid severity';
        $reason = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', wp_check_invalid_utf8((string) ($raw['reason'] ?? ''), true)));
        if ($reason === '' || mb_strlen($reason) > 300) return $id . ': reason missing or too long';
        return [
            'id'          => $id,
            'pattern'     => $pattern,
            'severity'    => $severity,
            'reason'      => $reason,
            'mode'        => ($raw['mode'] ?? '') === 'enforce' ? 'enforce' : 'report',
            'run_on_core' => !empty($raw['run_on_core']),
        ];
    }

    public static function regex_is_safe($pattern) {
        $old_bt = ini_get('pcre.backtrack_limit');
        $old_rec = ini_get('pcre.recursion_limit');
        @ini_set('pcre.backtrack_limit', '200000');
        @ini_set('pcre.recursion_limit', '20000');
        $ok = @preg_match($pattern, '') !== false && preg_last_error() === PREG_NO_ERROR;
        if ($ok) {
            $probes = [str_repeat('a', 20000) . '!', str_repeat('ab', 8000) . "\n<?php eval(\$x); ?>", str_repeat("<?php \$v='" . str_repeat('A', 60) . "'; ", 300)];
            foreach ($probes as $probe) {
                if (@preg_match($pattern, $probe) === false || preg_last_error() !== PREG_NO_ERROR) { $ok = false; break; }
            }
        }
        @ini_set('pcre.backtrack_limit', (string) $old_bt);
        @ini_set('pcre.recursion_limit', (string) $old_rec);
        return $ok;
    }

    public static function match($content, $is_core = false) {
        $findings = [];
        foreach (self::signatures() as $s) {
            if (isset(self::$disabled[$s['id']])) continue;
            if ($is_core && empty($s['run_on_core'])) continue;
            $r = @preg_match($s['pattern'], $content, $m, PREG_OFFSET_CAPTURE);
            if ($r === false || preg_last_error() !== PREG_NO_ERROR) { self::$disabled[$s['id']] = true; continue; }
            if (!$r) continue;
            $report_only = $s['mode'] !== 'enforce';
            $findings[] = [
                'severity'     => $s['severity'],
                'reason'       => ($report_only ? self::REVIEW_PREFIX : '') . $s['reason'],
                'snippet'      => WPMM_Detector::extract_snippet($content, (int) $m[0][1]),
                'source'       => 'feed',
                'signature_id' => $s['id'],
                'report_only'  => $report_only,
            ];
        }
        return $findings;
    }

    public static function is_review_finding($reason) {
        return strpos((string) $reason, self::REVIEW_PREFIX) === 0;
    }

    public static function handle_sync_now() {
        if (!current_user_can('manage_options')) wp_die('You do not have permission to do this.');
        check_admin_referer('wpmm_feed_sync_now');
        $r = self::sync();
        $args = ['page' => 'wpmm-dashboard', 'view' => 'malware-scanner', 'wpmm_feed' => is_wp_error($r) ? 'error' : 'ok'];
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')));
        exit;
    }

    public static function render_status_card() {
        if (!current_user_can('manage_options')) return;
        $s = self::status();
        $live = count(self::signatures());
        $builtin = class_exists('WPMM_Detector') ? count(WPMM_Detector::get_rules()) : 0;
        $paid = false;
        $when = !empty($s['fetched_at']) ? human_time_diff((int) $s['fetched_at'], time()) . ' ago' : 'not yet';
        ?>
        <div class="wpmm2-card wpmm-s-7ec42e6">
            <div class="wpmm-s-3f9f96c">
                <div class="wpmm2-card-title wpmm-s-a58b070">Malware signatures</div>
                <div class="wpmm2-text-secondary wpmm-s-3044b60">
                    <?php echo (int) $builtin; ?> built-in<?php if ($live): ?> + <strong><?php echo (int) $live; ?> live</strong> (feed version <?php echo (int) ($s['version'] ?? 0); ?>, updated <?php echo esc_html($when); ?>)<?php else: ?> - live signatures: <?php echo esc_html($when === 'not yet' ? 'not received yet' : 'none in your feed'); ?><?php endif; ?>.
                    <?php if (!empty($s['last_error'])): ?><br><span class="wpmm-s-0c118ea">Last update attempt: <?php echo esc_html($s['last_error']); ?></span><?php endif; ?>
                </div>
            </div>
            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <?php wp_nonce_field('wpmm_feed_sync_now'); ?>
                <input type="hidden" name="action" value="wpmm_feed_sync_now">
                <button type="submit" class="wpmm2-btn">Check for new signatures</button>
            </form>
        </div>
        <?php
    }
}
