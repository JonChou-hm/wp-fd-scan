<?php
/**
 * Plugin Name:       Citedon Connector
 * Plugin URI:        https://citedon.com/wordpress
 * Description:       Makes your site agent-ready for AI search. Fetches the agent-ready JSON-LD your Citedon project generates and merges it additively into Yoast or Rank Math (or emits it on its own), then reports back so Citedon can verify it. The brain stays on the Citedon server: this plugin only applies and reports. Additive, idempotent, reversible.
 * Version:           1.4.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Citedon
 * Author URI:        https://citedon.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       citedon-connector
 * Domain Path:       /languages
 *
 * Functions are prefixed `citedon_conn_` so this can coexist with the throwaway
 * citedon-augment-spike plugin (which defines its own citedon_* helpers) without redeclaring.
 */

if (!defined('ABSPATH')) exit;

const CITEDON_CONN_VERSION        = '1.4.0';
const CITEDON_CONN_OPT_ENABLED    = 'citedon_enabled';
const CITEDON_CONN_OPT_CORE_URL   = 'citedon_core_url';
const CITEDON_CONN_OPT_SITE_KEY   = 'citedon_site_key';
const CITEDON_CONN_OPT_PROJECT_ID = 'citedon_project_id';
const CITEDON_CONN_CACHE_TTL      = 3600; // artifacts change rarely; cache to keep front-end fast

// Single-instance schema types: never add a second one if the host graph already has it.
const CITEDON_CONN_SINGLE_TYPES = ['FAQPage', 'BreadcrumbList', 'Organization', 'WebSite', 'MerchantReturnPolicy'];

// Security whitelist (WS10): the ONLY schema.org @types this plugin will merge into your site. Any
// node carrying a type outside this set, an HTML/script-looking string, or an abusive shape is
// dropped at the fetch boundary (citedon_conn_sanitize_artifacts) before any merge path sees it.
// This mirrors the core's serve-side gate (lib/engine/artifact-safety.ts) so the rule holds at both
// ends of the wire even if the core were compromised or an artifact were poisoned.
const CITEDON_CONN_ALLOWED_TYPES = [
    'FAQPage', 'Question', 'Answer', 'BreadcrumbList', 'ListItem', 'Organization',
    'WebSite', 'WebPage', 'Product', 'Offer', 'MerchantReturnPolicy', 'SearchAction',
    'EntryPoint', 'ImageObject', 'PostalAddress', 'ContactPoint',
];
const CITEDON_CONN_MAX_DEPTH  = 8;
const CITEDON_CONN_MAX_STRING = 5000;
const CITEDON_CONN_MAX_ARRAY  = 200;
const CITEDON_CONN_MAX_KEYS   = 60;

// ---------------- i18n + privacy ----------------

// WordPress.org loads translations automatically for the plugin slug since WP 4.6, so a manual
// textdomain loader is not needed. The text domain equals the slug ('citedon-connector').

// Suggested privacy-policy text so site owners can disclose the data this connector sends to the
// Citedon service. Surfaces under Settings, Privacy, Policy guide.
add_action('admin_init', function () {
    if (!function_exists('wp_add_privacy_policy_content')) return;
    $text = __('Citedon Connector sends this site address and the addresses of pages being rendered, together with your Citedon site key, to the Citedon service (https://citedon.com) in order to fetch and verify agent-ready structured data for your pages. No page content or visitor data is sent. See the Citedon privacy policy at https://citedon.com/privacy and terms at https://citedon.com/terms.', 'citedon-connector');
    wp_add_privacy_policy_content('Citedon Connector', wpautop(wp_kses_post($text)));
});

// ---------------- config ----------------

function citedon_conn_enabled(): bool {
    // Default ON: a fresh install is enabled so the owner does not have to remember the checkbox.
    // Safe because consent lives on the CORE (write_mode=approval): the connector only ever applies
    // recommendations the owner has APPROVED in the dashboard, and it no-ops with no key/config.
    $v = get_option(CITEDON_CONN_OPT_ENABLED, '1');
    return $v === '1' || $v === 1 || $v === true;
}
function citedon_conn_core_url(): string {
    return rtrim((string) get_option(CITEDON_CONN_OPT_CORE_URL, ''), '/');
}
function citedon_conn_site_key(): string {
    return (string) get_option(CITEDON_CONN_OPT_SITE_KEY, '');
}
function citedon_conn_log(string $msg): void {
    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug logging, gated on WP_DEBUG.
    if (defined('WP_DEBUG') && WP_DEBUG) error_log('[citedon-connector] ' . $msg);
}

// WS10: the core URL must be HTTPS so the bearer site key is never sent in plaintext. Plain http is
// allowed ONLY for local development hosts (localhost / loopback / *.local / the wp-env bridge), so
// production traffic is always encrypted while local testing still works.
function citedon_conn_core_url_allowed(string $url): bool {
    if ($url === '') return false;
    $parts = wp_parse_url($url);
    if (empty($parts['scheme']) || empty($parts['host'])) return false;
    $scheme = strtolower($parts['scheme']);
    $host = strtolower($parts['host']);
    if ($scheme === 'https') return true;
    if ($scheme === 'http') {
        $local = ['localhost', '127.0.0.1', '::1', 'host.docker.internal'];
        if (in_array($host, $local, true)) return true;
        if (substr($host, -6) === '.local') return true;
    }
    return false;
}

// Canonical URL of the page being rendered. Matched against the core's query.target_url.
function citedon_conn_current_url(): string {
    if (is_singular()) {
        $p = get_permalink(get_queried_object_id());
        if ($p) return $p;
    }
    return home_url('/');
}

// ---------------- core API (fetch + report) ----------------

// Fetch the FULL artifact-endpoint response for a page (both the apply set and the dry-run preview
// set), sanitized and cached ONCE. The single artifact endpoint returns both keys, so apply and
// preview share one HTTP call and one cache entry. Positive and a short negative cache so a slow or
// unreachable core never blocks page rendering. Shape: ['artifacts' => [...], 'previewArtifacts' => [...]].
function citedon_conn_fetch_response(string $page_url): array {
    $core = citedon_conn_core_url();
    $key  = citedon_conn_site_key();
    if (!$core || !$key) return ['artifacts' => [], 'previewArtifacts' => []];
    if (!citedon_conn_core_url_allowed($core)) { // refuse a non-HTTPS endpoint set out-of-band
        citedon_conn_log('refusing insecure core URL: ' . $core);
        return ['artifacts' => [], 'previewArtifacts' => []];
    }

    $cache_key = 'citedon_art_' . md5($page_url);
    $cached = get_transient($cache_key);
    if ($cached !== false) {
        if (is_array($cached) && isset($cached['artifacts'])) return $cached;
        return ['artifacts' => [], 'previewArtifacts' => []]; // legacy/negative cache shape
    }

    $resp = wp_remote_get($core . '/api/core/v1/artifact?url=' . rawurlencode($page_url), [
        'headers' => ['Authorization' => 'Bearer ' . $key],
        'timeout' => 5,
    ]);
    if (is_wp_error($resp) || (int) wp_remote_retrieve_response_code($resp) !== 200) {
        citedon_conn_log('artifact fetch failed for ' . $page_url . ': ' .
            (is_wp_error($resp) ? $resp->get_error_message() : (int) wp_remote_retrieve_response_code($resp)));
        $empty = ['artifacts' => [], 'previewArtifacts' => []];
        set_transient($cache_key, $empty, 300); // brief negative cache
        return $empty;
    }
    $body = json_decode(wp_remote_retrieve_body($resp), true);
    $artifacts = (is_array($body) && isset($body['artifacts']) && is_array($body['artifacts'])) ? $body['artifacts'] : [];
    $previews  = (is_array($body) && isset($body['previewArtifacts']) && is_array($body['previewArtifacts'])) ? $body['previewArtifacts'] : [];
    // WS10: whitelist + scrub BOTH sets at the trust boundary BEFORE caching, so no merge path (apply
    // OR dry-run) and no cache entry can ever hold an unsafe node, even if the core were compromised.
    $payload = [
        'artifacts'        => citedon_conn_sanitize_artifacts($artifacts),
        'previewArtifacts' => citedon_conn_sanitize_artifacts($previews),
    ];
    set_transient($cache_key, $payload, CITEDON_CONN_CACHE_TTL);
    return $payload;
}

// The apply set: the approval-gated artifacts the core wants merged into the page. Reads the cached
// single-call response.
function citedon_conn_fetch_artifacts(string $page_url): array {
    $payload = citedon_conn_fetch_response($page_url);
    return isset($payload['artifacts']) && is_array($payload['artifacts']) ? $payload['artifacts'] : [];
}

// The dry-run preview set: the suggested (not-yet-approved) artifacts, served for the diff ONLY and
// NEVER emitted into the page. Reads the SAME cached response as apply, so no extra HTTP call.
function citedon_conn_fetch_preview_artifacts(string $page_url): array {
    $payload = citedon_conn_fetch_response($page_url);
    return isset($payload['previewArtifacts']) && is_array($payload['previewArtifacts']) ? $payload['previewArtifacts'] : [];
}

// ---------------- artifact safety (WS10) ----------------

// Reject C0 control characters (other than tab/newline/carriage-return) that could smuggle parser
// tricks into a value.
function citedon_conn_has_control_chars(string $s): bool {
    return (bool) preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $s);
}

// A string value must not look like markup or an active-content URI. The core never emits HTML in a
// value, so any match means the node is poisoned.
function citedon_conn_string_safe(string $s): bool {
    if (strlen($s) > CITEDON_CONN_MAX_STRING) return false;
    if (citedon_conn_has_control_chars($s)) return false;
    if (preg_match('/<\s*\/?\s*[A-Za-z!]/', $s)) return false;            // <tag, </tag, <!--
    if (preg_match('/(javascript|vbscript|data\s*:\s*text\/html)\s*:/i', $s)) return false;
    return true;
}

// Recursively validate a decoded JSON-LD value: bounded shape, safe strings, whitelisted @types,
// well-formed keys. Conservative: any failure fails the whole subtree.
function citedon_conn_value_safe($v, int $depth): bool {
    if ($depth > CITEDON_CONN_MAX_DEPTH) return false;
    if ($v === null || is_bool($v) || is_int($v) || is_float($v)) return true;
    if (is_string($v)) return citedon_conn_string_safe($v);
    if (!is_array($v)) return false;

    // List (sequential) vs associative (object). array_is_list exists in PHP 8.1+; fall back.
    $is_list = function_exists('array_is_list') ? array_is_list($v) : ($v === array_values($v));
    if ($is_list) {
        if (count($v) > CITEDON_CONN_MAX_ARRAY) return false;
        foreach ($v as $item) {
            if (!citedon_conn_value_safe($item, $depth + 1)) return false;
        }
        return true;
    }

    if (count($v) > CITEDON_CONN_MAX_KEYS) return false;
    foreach ($v as $k => $val) {
        if (!is_string($k) || !preg_match('/^(@type|@id|@context|[A-Za-z][A-Za-z0-9_-]*)$/', $k)) return false;
        if ($k === '@type') {
            $types = is_array($val) ? $val : [$val];
            foreach ($types as $t) {
                if (!is_string($t) || !in_array($t, CITEDON_CONN_ALLOWED_TYPES, true)) return false;
            }
            continue;
        }
        if (!citedon_conn_value_safe($val, $depth + 1)) return false;
    }
    return true;
}

function citedon_conn_node_safe($node): bool {
    return is_array($node) && citedon_conn_value_safe($node, 0);
}

// Drop unsafe nodes and patches from every artifact; drop an artifact that has nothing safe left.
function citedon_conn_sanitize_artifacts(array $arts): array {
    $clean = [];
    foreach ($arts as $art) {
        if (!is_array($art)) continue;

        $nodes = (isset($art['nodes']) && is_array($art['nodes'])) ? $art['nodes'] : [];
        $art['nodes'] = array_values(array_filter($nodes, 'citedon_conn_node_safe'));

        if (!empty($art['patch']) && is_array($art['patch'])) {
            $tt = $art['patch']['targetType'] ?? null;
            $props = $art['patch']['properties'] ?? null;
            $ok = is_string($tt) && in_array($tt, CITEDON_CONN_ALLOWED_TYPES, true)
                && is_array($props) && citedon_conn_value_safe($props, 0);
            if (!$ok) unset($art['patch']);
        }

        if (empty($art['nodes']) && empty($art['patch'])) continue; // nothing safe to apply
        $clean[] = $art;
    }
    return $clean;
}

// Report a merged fix back to the core (writes applied_fixes + enqueues a verification scan).
// Guarded by an option so each (recommendation, method) is reported once.
function citedon_conn_report_applied(string $rec_id, string $method, string $page, array $before, array $after): bool {
    $core = citedon_conn_core_url();
    $key  = citedon_conn_site_key();
    if (!$core || !$key || !$rec_id) return false;
    if (!citedon_conn_core_url_allowed($core)) return false; // never POST the key to a non-HTTPS endpoint

    $guard = 'citedon_reported_' . md5($rec_id . '|' . $method);
    if (get_option($guard)) return true; // already reported

    $resp = wp_remote_post($core . '/api/core/v1/applied', [
        'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
        'timeout' => 8,
        'body'    => wp_json_encode([
            'recommendationId' => $rec_id,
            'method'           => $method,
            'page'             => $page,
            'beforeSnapshot'   => $before,
            'afterSnapshot'    => $after,
        ]),
    ]);
    $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
    if ($code === 200 || $code === 201) {
        update_option($guard, time(), false);
        return true;
    }
    citedon_conn_log('applied report failed for ' . $rec_id . ': ' . ($code ?: ($resp instanceof WP_Error ? $resp->get_error_message() : 'err')));
    return false;
}

// Tell the core a pre-publish guard REFUSED to apply a rec (nothing went live). POSTs to the same
// /applied endpoint with outcome 'blocked'; the core records the reason and does not create an
// applied_fix or enqueue a scan. Throttling lives at the call site (a per-rec transient).
function citedon_conn_report_blocked(string $rec_id, string $reason, string $method, string $page): bool {
    $core = citedon_conn_core_url();
    $key  = citedon_conn_site_key();
    if (!$core || !$key || !$rec_id) return false;
    if (!citedon_conn_core_url_allowed($core)) return false; // never POST the key to a non-HTTPS endpoint

    $resp = wp_remote_post($core . '/api/core/v1/applied', [
        'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
        'timeout' => 8,
        'body'    => wp_json_encode([
            'recommendationId' => $rec_id,
            'method'           => $method,
            'outcome'          => 'blocked',
            'blockReason'      => $reason,
            'page'             => $page,
        ]),
    ]);
    $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
    if ($code === 200 || $code === 201) return true;
    citedon_conn_log('blocked report failed for ' . $rec_id . ': ' . ($code ?: ($resp instanceof WP_Error ? $resp->get_error_message() : 'err')));
    return false;
}

// Report the REAL dry-run before/after diff the plugin computed for a SUGGESTED rec (F3). POSTs to
// /preview (no consent guard server-side: nothing is applied). Throttling lives at the call site.
function citedon_conn_report_preview(string $rec_id, array $before, array $after): bool {
    $core = citedon_conn_core_url();
    $key  = citedon_conn_site_key();
    if (!$core || !$key || !$rec_id) return false;
    if (!citedon_conn_core_url_allowed($core)) return false; // never POST the key to a non-HTTPS endpoint

    $resp = wp_remote_post($core . '/api/core/v1/preview', [
        'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
        'timeout' => 8,
        'body'    => wp_json_encode([
            'recommendationId' => $rec_id,
            'beforeSnapshot'   => $before,
            'afterSnapshot'    => $after,
        ]),
    ]);
    $code = is_wp_error($resp) ? 0 : (int) wp_remote_retrieve_response_code($resp);
    if ($code === 200 || $code === 201) return true;
    citedon_conn_log('preview report failed for ' . $rec_id . ': ' . ($code ?: ($resp instanceof WP_Error ? $resp->get_error_message() : 'err')));
    return false;
}

// ---------------- merge helpers ----------------

function citedon_conn_node_primary_type(array $node) {
    $t = $node['@type'] ?? null;
    return is_array($t) ? ($t[0] ?? null) : $t;
}

function citedon_conn_graph_has_type(array $graph, $type): bool {
    foreach ($graph as $node) {
        if (!is_array($node)) continue;
        $t = $node['@type'] ?? null;
        $ts = is_array($t) ? $t : [$t];
        if (in_array($type, $ts, true)) return true;
    }
    return false;
}

// Mirror of the core graph-validity spec (planning/20): a merged @graph must not contain more than
// one of a singleton type, and every node must be an object carrying an @type. Render-time,
// fail-safe. Returns [valid(bool), reason(string|null)].
function citedon_conn_graph_validity(array $graph): array {
    $counts = [];
    foreach ($graph as $node) {
        if (!is_array($node)) return [false, 'a graph node is not an object'];
        $t = $node['@type'] ?? null;
        $types = is_array($t) ? $t : ($t === null ? [] : [$t]);
        if (!$types) return [false, 'a graph node has no @type'];
        foreach ($types as $tt) {
            $tt = (string) $tt;
            $counts[$tt] = ($counts[$tt] ?? 0) + 1;
        }
    }
    foreach (CITEDON_CONN_SINGLE_TYPES as $st) {
        if (($counts[$st] ?? 0) > 1) return [false, 'would duplicate ' . $st];
    }
    return [true, null];
}

// Rec-ids the core has revoked (auto-rollback or manual revert). Polled on a short TTL so a revert
// takes effect within ~90s even while the 1h artifact cache is still warm. Cached negative too.
function citedon_conn_revoked_ids(): array {
    $core = citedon_conn_core_url();
    $key  = citedon_conn_site_key();
    if (!$core || !$key || !citedon_conn_core_url_allowed($core)) return [];
    $cached = get_transient('citedon_revoked');
    if ($cached !== false) return is_array($cached) ? $cached : [];
    $resp = wp_remote_get($core . '/api/core/v1/revocations', [
        'headers' => ['Authorization' => 'Bearer ' . $key],
        'timeout' => 4,
    ]);
    $ids = [];
    if (!is_wp_error($resp) && (int) wp_remote_retrieve_response_code($resp) === 200) {
        $body = json_decode(wp_remote_retrieve_body($resp), true);
        if (is_array($body) && isset($body['revokedRecommendationIds']) && is_array($body['revokedRecommendationIds'])) {
            $ids = array_map('strval', $body['revokedRecommendationIds']);
        }
    }
    set_transient('citedon_revoked', $ids, 90);
    return $ids;
}

// Apply a patch additively to the first host node of the patch's target @type. Adds an absent
// property, unions list-like values (e.g. sameAs), and NEVER overwrites a property the host
// already declares (safety: additive only). Mutates $container by reference. Returns:
//   'applied' = a property was merged in
//   'noop'    = the target node exists but already satisfies the patch (nothing to add)
//   'absent'  = no node of the target type exists (caller falls back to the standalone node)
function citedon_conn_apply_patch(array &$container, array $patch): string {
    $targetType = $patch['targetType'] ?? null;
    $props = $patch['properties'] ?? null;
    if (!$targetType || !is_array($props)) return 'absent';

    foreach ($container as $key => $node) {
        if (!is_array($node)) continue;
        $t = $node['@type'] ?? null;
        $ts = is_array($t) ? $t : [$t];
        if (!in_array($targetType, $ts, true)) continue;

        $changed = false;
        foreach ($props as $pk => $pv) {
            if (!array_key_exists($pk, $node)) {
                $node[$pk] = $pv; // add absent property
                $changed = true;
            } elseif (is_array($pv)) {
                // union list-like values into the existing value
                $existing = $node[$pk];
                if ($existing === null) {
                    $list = [];
                } elseif (is_array($existing) && (function_exists('array_is_list') ? array_is_list($existing) : ($existing === array_values($existing)))) {
                    $list = $existing;
                } else {
                    $list = [$existing];
                }
                foreach ($pv as $item) {
                    if (!in_array($item, $list, true)) {
                        $list[] = $item;
                        $changed = true;
                    }
                }
                if ($changed) $node[$pk] = $list;
            }
            // scalar/object already present: do NOT overwrite (additive, safe)
        }
        if ($changed) {
            $container[$key] = $node;
            return 'applied';
        }
        return 'noop';
    }
    return 'absent';
}

// The artifacts (and their recommendation ids) the core wants on the current page.
function citedon_conn_artifacts_for_current(): array {
    if (!citedon_conn_enabled()) return [];
    return citedon_conn_fetch_artifacts(citedon_conn_current_url());
}

// Stash applied (recommendationId, method) pairs for this request; reported on shutdown so the
// HTTP callback never adds latency to the rendered response.
function citedon_conn_remember_applied(string $rec_id, string $method): void {
    if (!isset($GLOBALS['citedon_conn_applied'])) $GLOBALS['citedon_conn_applied'] = [];
    $GLOBALS['citedon_conn_applied'][$rec_id] = $method;
}

// Stash a rec the pre-publish guard refused (it would have broken the graph), with its reason.
// Reported on shutdown (throttled) so the dashboard can show "could not apply safely".
function citedon_conn_remember_blocked(string $rec_id, string $reason, string $method): void {
    if (!isset($GLOBALS['citedon_conn_blocked'])) $GLOBALS['citedon_conn_blocked'] = [];
    $GLOBALS['citedon_conn_blocked'][$rec_id] = ['reason' => $reason, 'method' => $method];
}

const CITEDON_CONN_SNAP_MAX_NODES = 60;

// A bounded, size-safe summary of a JSON-LD @graph (list of nodes): the node count plus the present
// @types and @ids. Sent as the before/after snapshot on the applied report so the dashboard can show
// the real result without ever shipping an unbounded graph (the applied endpoint caps snapshots).
function citedon_conn_snapshot_graph(array $graph): array {
    $types = [];
    $ids = [];
    $n = 0;
    foreach ($graph as $node) {
        if (!is_array($node)) continue;
        if ($n++ >= CITEDON_CONN_SNAP_MAX_NODES) break;
        $t = $node['@type'] ?? null;
        if (is_array($t)) { foreach ($t as $x) $types[] = (string) $x; }
        elseif ($t !== null) { $types[] = (string) $t; }
        if (isset($node['@id'])) $ids[] = (string) $node['@id'];
    }
    return ['nodeCount' => count($graph), 'types' => array_values(array_unique($types)), 'ids' => $ids];
}

// Stash the page's before/after graph summaries for the shutdown report. Keeps the earliest before
// and the latest after across whatever integration path ran this request.
function citedon_conn_set_snapshots(array $before, array $after): void {
    if (!isset($GLOBALS['citedon_conn_snap'])) {
        $GLOBALS['citedon_conn_snap'] = ['before' => $before, 'after' => $after];
    } else {
        $GLOBALS['citedon_conn_snap']['after'] = $after;
    }
}

// Merge the fetched artifacts into a list-shaped @graph. Patch-kind artifacts merge into the
// matching host node (additively); full-node artifacts are appended without duplicating a
// single-instance type the host already emits. Records what we changed for the shutdown report.
function citedon_conn_merge_into_graph(array $graph, string $method): array {
    $revoked = citedon_conn_revoked_ids();
    foreach (citedon_conn_artifacts_for_current() as $art) {
        $rec_id = isset($art['recommendationId']) ? (string) $art['recommendationId'] : '';
        if ($rec_id && in_array($rec_id, $revoked, true)) continue; // fast-path rollback

        $before = $graph; // snapshot to roll back this single artifact if it breaks validity
        $applied = false;

        if (!empty($art['patch']) && is_array($art['patch'])) {
            $res = citedon_conn_apply_patch($graph, $art['patch']);
            if ($res === 'applied') {
                $applied = true;
            } elseif ($res === 'noop') {
                continue; // host already satisfies this fix; nothing to add or report
            }
            // 'absent' -> fall through and append the standalone node(s)
        }

        if (!$applied) {
            $nodes = (isset($art['nodes']) && is_array($art['nodes'])) ? $art['nodes'] : [];
            foreach ($nodes as $node) {
                if (!is_array($node)) continue;
                $type = citedon_conn_node_primary_type($node);
                if ($type && in_array($type, CITEDON_CONN_SINGLE_TYPES, true) && citedon_conn_graph_has_type($graph, $type)) {
                    continue; // no duplication / idempotent
                }
                $graph[] = $node;
                $applied = true;
            }
        }

        if ($applied) {
            list($ok, $reason) = citedon_conn_graph_validity($graph);
            if (!$ok) {
                $graph = $before; // fail-safe: drop just this artifact, keep the good ones
                if ($rec_id) citedon_conn_remember_blocked($rec_id, $reason ?? 'validation failed', $method);
                continue;
            }
            if ($rec_id) citedon_conn_remember_applied($rec_id, $method);
        }
    }
    return $graph;
}

// Compute the REAL before/after the previewArtifacts would produce, WITHOUT emitting them. Called
// inside the same filter as apply (the only place the host graph exists), on a discarded copy.
// Throttled (the diff is reported once per cache window on shutdown).
function citedon_conn_compute_previews(array $host_graph): void {
    $arts = citedon_conn_fetch_preview_artifacts(citedon_conn_current_url());
    if (!$arts) return;
    if (!isset($GLOBALS['citedon_conn_previews'])) $GLOBALS['citedon_conn_previews'] = [];
    foreach ($arts as $art) {
        $rec_id = isset($art['recommendationId']) ? (string) $art['recommendationId'] : '';
        if (!$rec_id) continue;
        $copy = $host_graph; // dry-run on a discarded copy; never returned/emitted
        if (!empty($art['patch']) && is_array($art['patch'])) {
            citedon_conn_apply_patch($copy, $art['patch']);
        } else {
            $nodes = (isset($art['nodes']) && is_array($art['nodes'])) ? $art['nodes'] : [];
            foreach ($nodes as $node) { if (is_array($node)) $copy[] = $node; }
        }
        $GLOBALS['citedon_conn_previews'][$rec_id] = [
            'before' => citedon_conn_snapshot_graph($host_graph),
            'after'  => citedon_conn_snapshot_graph($copy),
        ];
    }
}

// ---------------- SEO plugin integration ----------------

// Yoast: augment the assembled @graph (a list).
add_filter('wpseo_schema_graph', function ($graph, $context = null) {
    if (!is_array($graph) || !citedon_conn_enabled()) return $graph;
    citedon_conn_compute_previews($graph); // dry-run diff on the pre-merge host graph (not emitted)
    $merged = citedon_conn_merge_into_graph($graph, 'augment-yoast');
    citedon_conn_set_snapshots(citedon_conn_snapshot_graph($graph), citedon_conn_snapshot_graph($merged));
    return $merged;
}, 20, 2);

// Rank Math: augment its json_ld data (an assoc array). RM only emits a usable graph once it is
// configured; if it is installed-but-not-configured we WARN rather than silently no-op, so the
// gate is visible (planning/03 finding).
add_filter('rank_math/json_ld', function ($data, $jsonld = null) {
    if (!is_array($data) || !citedon_conn_enabled()) return $data;
    if (class_exists('RankMath\\Helper') && method_exists('RankMath\\Helper', 'is_configured') && !\RankMath\Helper::is_configured()) {
        citedon_conn_log('Rank Math present but is_configured() is false; not augmenting. Configure Rank Math to enable agent-ready schema.');
        return $data;
    }
    $original_data = $data; // defense in depth: the unmerged host data to fall back to if the final graph is invalid
    $list = array_values($data);
    citedon_conn_compute_previews($list); // dry-run diff on the pre-merge host graph (not emitted)
    $before_snap = citedon_conn_snapshot_graph($list);
    $revoked = citedon_conn_revoked_ids();
    foreach (citedon_conn_artifacts_for_current() as $art) {
        $rec_id = isset($art['recommendationId']) ? (string) $art['recommendationId'] : '';
        if ($rec_id && in_array($rec_id, $revoked, true)) continue; // fast-path rollback

        $before_data = $data; // snapshot to roll back this single artifact if it breaks validity
        $applied = false;

        if (!empty($art['patch']) && is_array($art['patch'])) {
            $res = citedon_conn_apply_patch($data, $art['patch']);
            if ($res === 'applied') {
                $applied = true;
            } elseif ($res === 'noop') {
                continue; // host already satisfies this fix
            }
            // 'absent' -> fall through and append the standalone node(s)
        }

        if (!$applied) {
            $nodes = (isset($art['nodes']) && is_array($art['nodes'])) ? $art['nodes'] : [];
            foreach ($nodes as $i => $node) {
                if (!is_array($node)) continue;
                $type = citedon_conn_node_primary_type($node);
                if ($type && in_array($type, CITEDON_CONN_SINGLE_TYPES, true) && citedon_conn_graph_has_type($list, $type)) continue;
                // Keyed insert; RM may strip foreign @ids, so the node is recognized later by its
                // content signature, not @id (planning/03).
                $sig = isset($art['signature']) ? (string) $art['signature'] : ('citedon-' . $i);
                $data[$sig] = $node;
                $list[] = $node;
                $applied = true;
            }
        }

        if ($applied) {
            list($ok, $reason) = citedon_conn_graph_validity(array_values($data));
            if (!$ok) {
                // fail-safe: drop just this artifact, keep the good ones already merged
                $data = $before_data;
                $list = array_values($data);
                if ($rec_id) citedon_conn_remember_blocked($rec_id, $reason ?? 'validation failed', 'augment-rankmath');
                continue;
            }
            if ($rec_id) citedon_conn_remember_applied($rec_id, 'augment-rankmath');
        }
    }
    citedon_conn_set_snapshots($before_snap, citedon_conn_snapshot_graph(array_values($data)));
    if (!citedon_conn_graph_validity(array_values($data))[0]) {
        return $original_data; // defense in depth: never emit an invalid merged graph
    }
    return $data;
}, 20, 2);

// Own-output mode: only when neither SEO plugin owns a graph. Build the graph from scratch using
// the SAME merge logic (full-node append with type dedup, plus patch-merge), so own-output gets
// the same no-duplication and additive-patch behavior as the augment paths.
add_action('wp_head', function () {
    if (!citedon_conn_enabled()) return;
    if (defined('WPSEO_VERSION') || class_exists('RankMath')) return;
    citedon_conn_compute_previews([]); // dry-run diff against an empty host graph (not emitted)
    $graph = citedon_conn_merge_into_graph([], 'own-graph');
    if (!$graph) return;
    citedon_conn_set_snapshots(citedon_conn_snapshot_graph([]), citedon_conn_snapshot_graph($graph));
    $doc = ['@context' => 'https://schema.org', '@graph' => $graph];
    echo "\n<script type=\"application/ld+json\">" . wp_json_encode($doc) . "</script>\n";
}, 99);

// Report what we merged, after the response is flushed (no added front-end latency).
add_action('shutdown', function () {
    $applied  = $GLOBALS['citedon_conn_applied']  ?? [];
    $blocked  = $GLOBALS['citedon_conn_blocked']  ?? [];
    $previews = $GLOBALS['citedon_conn_previews'] ?? [];
    if (!$applied && !$blocked && !$previews) return;
    $page = citedon_conn_current_url();
    $snap = $GLOBALS['citedon_conn_snap'] ?? null;
    $before = $snap ? $snap['before'] : ['note' => 'pre-augment graph'];
    $after  = $snap ? $snap['after']  : ['note' => 'citedon node merged'];

    // Applied: once-only (the applied report itself is option-guarded inside the reporter).
    foreach ($applied as $rec_id => $method) {
        citedon_conn_report_applied((string) $rec_id, (string) $method, $page, $before, $after);
    }

    // Blocked outcomes: tell the core a guard refused a rec (throttled per cache window).
    foreach ($blocked as $rec_id => $info) {
        $guard = 'citedon_blocked_' . md5((string) $rec_id);
        if (get_transient($guard)) continue;
        $ok = citedon_conn_report_blocked((string) $rec_id, (string) $info['reason'], (string) $info['method'], $page);
        if ($ok) set_transient($guard, 1, CITEDON_CONN_CACHE_TTL);
    }
    // Previews: report the real dry-run diff (throttled per cache window).
    foreach ($previews as $rec_id => $diff) {
        $guard = 'citedon_preview_' . md5($rec_id);
        if (get_transient($guard)) continue;
        $ok = citedon_conn_report_preview((string) $rec_id, $diff['before'], $diff['after']);
        if ($ok) set_transient($guard, 1, CITEDON_CONN_CACHE_TTL);
    }
}, 1);

// Diagnostics marker so tests can read which mode ran.
add_action('wp_head', function () {
    $mode = defined('WPSEO_VERSION') ? 'yoast' : (class_exists('RankMath') ? 'rankmath' : 'own-output');
    echo "\n<!-- citedon-connector: mode=" . esc_html($mode) . ' enabled=' . (citedon_conn_enabled() ? '1' : '0') . " -->\n";
}, 1);

// ---------------- admin settings screen ----------------

function citedon_conn_sanitize_bool($v): string {
    return ($v === '1' || $v === 1 || $v === 'on' || $v === true) ? '1' : '0';
}

// Validate + normalize the core URL on save: standard URL sanitization, then reject anything that
// is not HTTPS (or a permitted local-dev host). A rejected value surfaces a settings error and the
// previous value is kept, rather than silently storing an insecure endpoint (WS10).
function citedon_conn_sanitize_core_url($v): string {
    $url = rtrim(esc_url_raw((string) $v, ['http', 'https']), '/');
    if ($url !== '' && !citedon_conn_core_url_allowed($url)) {
        add_settings_error(
            CITEDON_CONN_OPT_CORE_URL,
            'citedon_core_url_insecure',
            __('Core URL must use HTTPS (http is only allowed for local development hosts). Your change was not saved.', 'citedon-connector')
        );
        return citedon_conn_core_url(); // keep the existing value
    }
    return $url;
}

add_action('admin_menu', function () {
    add_options_page(
        __('Citedon Connector', 'citedon-connector'),
        __('Citedon', 'citedon-connector'),
        'manage_options',
        'citedon-connector',
        'citedon_conn_render_settings'
    );
});

// Enqueue the tiny site-key Show/Hide toggle, scoped to the Citedon settings page only.
add_action('admin_enqueue_scripts', function ($hook) {
    if ($hook !== 'settings_page_citedon-connector') return;
    wp_enqueue_script('citedon-conn-admin', plugins_url('js/citedon-admin.js', __FILE__), [], CITEDON_CONN_VERSION, true);
});

add_action('admin_init', function () {
    register_setting('citedon_conn', CITEDON_CONN_OPT_CORE_URL, ['sanitize_callback' => 'citedon_conn_sanitize_core_url']);
    register_setting('citedon_conn', CITEDON_CONN_OPT_SITE_KEY, ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('citedon_conn', CITEDON_CONN_OPT_PROJECT_ID, ['sanitize_callback' => 'sanitize_text_field']);
    register_setting('citedon_conn', CITEDON_CONN_OPT_ENABLED, ['sanitize_callback' => 'citedon_conn_sanitize_bool']);
});

function citedon_conn_render_settings(): void {
    if (!current_user_can('manage_options')) return;
    $notice = get_transient('citedon_conn_notice');
    if ($notice) delete_transient('citedon_conn_notice');
    ?>
    <div class="wrap">
        <h1><?php echo esc_html__('Citedon Connector', 'citedon-connector'); ?></h1>
        <p><?php echo esc_html__('Applies the agent-ready schema your Citedon project generates, then reports it back so the WATCH can verify it. The brain stays on the Citedon core; this plugin only applies and reports.', 'citedon-connector'); ?></p>
        <?php
            $cc_core = citedon_conn_core_url();
            $cc_pid  = (string) get_option(CITEDON_CONN_OPT_PROJECT_ID, '');
            $cc_base = $cc_core !== '' ? $cc_core : 'https://citedon.com';
            $cc_dash = $cc_base . '/dashboard/projects' . ($cc_pid !== '' ? '/' . rawurlencode($cc_pid) : '');
        ?>
        <div class="notice notice-info inline" style="margin:12px 0;padding:10px 12px;max-width:760px;">
            <p style="margin:0 0 6px;"><strong><?php echo esc_html__('Where do I find these?', 'citedon-connector'); ?></strong></p>
            <ol style="margin:0 0 0 18px;">
                <li>
                    <?php
                    printf(
                        /* translators: %s: link to the Citedon dashboard Projects page. */
                        esc_html__('Open your %s, then your project.', 'citedon-connector'),
                        '<a href="' . esc_url($cc_dash) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Citedon dashboard, Projects', 'citedon-connector') . '</a>'
                    );
                    ?>
                </li>
                <li>
                    <?php
                    printf(
                        /* translators: 1: "Connect WordPress" card name, 2: "Issue key" button name. */
                        esc_html__('In the %1$s card, click %2$s.', 'citedon-connector'),
                        '<strong>' . esc_html__('Connect WordPress', 'citedon-connector') . '</strong>',
                        '<strong>' . esc_html__('Issue key', 'citedon-connector') . '</strong>'
                    );
                    ?>
                </li>
                <li><?php echo esc_html__('Copy the Core URL, Site key, and Project ID shown there into the fields below, then Save.', 'citedon-connector'); ?></li>
            </ol>
        </div>
        <?php if (is_array($notice)): ?>
            <div class="notice notice-<?php echo esc_attr($notice['type']); ?>"><p><?php echo esc_html($notice['msg']); ?></p></div>
        <?php endif; ?>
        <form method="post" action="options.php">
            <?php settings_fields('citedon_conn'); ?>
            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row"><label for="cc_core"><?php echo esc_html__('Core URL', 'citedon-connector'); ?></label></th>
                    <td><input name="<?php echo esc_attr(CITEDON_CONN_OPT_CORE_URL); ?>" id="cc_core" type="url" class="regular-text" value="<?php echo esc_attr(citedon_conn_core_url()); ?>" placeholder="https://citedon.com"></td>
                </tr>
                <tr>
                    <th scope="row"><label for="cc_key"><?php echo esc_html__('Site key', 'citedon-connector'); ?></label></th>
                    <td>
                        <input name="<?php echo esc_attr(CITEDON_CONN_OPT_SITE_KEY); ?>" id="cc_key" type="password" class="regular-text" value="<?php echo esc_attr(citedon_conn_site_key()); ?>" autocomplete="off">
                        <button type="button" class="button button-secondary" id="cc_key_toggle" aria-label="<?php echo esc_attr__('Show or hide the site key', 'citedon-connector'); ?>" data-show="<?php echo esc_attr__('Show', 'citedon-connector'); ?>" data-hide="<?php echo esc_attr__('Hide', 'citedon-connector'); ?>" style="margin-left:4px;vertical-align:top;"><?php echo esc_html__('Show', 'citedon-connector'); ?></button>
                        <p class="description"><?php echo esc_html__('Issued in your Citedon dashboard (Projects). Shown once.', 'citedon-connector'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row"><label for="cc_proj"><?php echo esc_html__('Project ID', 'citedon-connector'); ?></label></th>
                    <td><input name="<?php echo esc_attr(CITEDON_CONN_OPT_PROJECT_ID); ?>" id="cc_proj" type="text" class="regular-text" value="<?php echo esc_attr(get_option(CITEDON_CONN_OPT_PROJECT_ID, '')); ?>"></td>
                </tr>
                <tr>
                    <th scope="row"><?php echo esc_html__('Enabled', 'citedon-connector'); ?></th>
                    <td><label><input name="<?php echo esc_attr(CITEDON_CONN_OPT_ENABLED); ?>" type="checkbox" value="1" <?php checked(citedon_conn_enabled()); ?>> <?php echo esc_html__('Apply Citedon agent-ready schema to this site', 'citedon-connector'); ?></label></td>
                </tr>
            </table>
            <?php submit_button(__('Save settings', 'citedon-connector')); ?>
        </form>
        <hr>
        <h2><?php echo esc_html__('Test connection', 'citedon-connector'); ?></h2>
        <p><?php echo esc_html__('Verify the site key reaches the Citedon core.', 'citedon-connector'); ?></p>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="citedon_conn_test">
            <?php wp_nonce_field('citedon_conn_test'); ?>
            <?php submit_button(__('Test connection', 'citedon-connector'), 'secondary'); ?>
        </form>
    </div>
    <?php
}

add_action('admin_post_citedon_conn_test', function () {
    if (!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to do this.', 'citedon-connector'));
    check_admin_referer('citedon_conn_test');

    $core = citedon_conn_core_url();
    $key = citedon_conn_site_key();
    $type = 'error';
    $msg = __('Set a core URL and site key first.', 'citedon-connector');

    if ($core && $key) {
        $resp = wp_remote_post($core . '/api/core/v1/connect', [
            'headers' => ['Authorization' => 'Bearer ' . $key, 'Content-Type' => 'application/json'],
            'timeout' => 8,
            'body'    => '{}',
        ]);
        if (is_wp_error($resp)) {
            /* translators: %s: connection error message. */
            $msg = sprintf(__('Connection failed: %s', 'citedon-connector'), $resp->get_error_message());
        } else {
            $code = (int) wp_remote_retrieve_response_code($resp);
            $body = json_decode(wp_remote_retrieve_body($resp), true);
            if ($code === 200 && !empty($body['projectId'])) {
                $type = 'success';
                /* translators: 1: project id, 2: project domain. */
                $msg = sprintf(__('Connected to project %1$s (%2$s).', 'citedon-connector'), sanitize_text_field($body['projectId']), sanitize_text_field($body['domain'] ?? ''));
                if (!get_option(CITEDON_CONN_OPT_PROJECT_ID)) {
                    update_option(CITEDON_CONN_OPT_PROJECT_ID, sanitize_text_field($body['projectId']), false);
                }
            } else {
                /* translators: %d: HTTP status code. */
                $msg = sprintf(__('Core rejected the key (HTTP %d).', 'citedon-connector'), $code);
            }
        }
    }

    set_transient('citedon_conn_notice', ['type' => $type, 'msg' => $msg], 30);
    wp_safe_redirect(admin_url('options-general.php?page=citedon-connector'));
    exit;
});

// ---------------- lifecycle ----------------

// A "Settings" shortcut on the Plugins list row.
add_filter('plugin_action_links_' . plugin_basename(__FILE__), function ($links) {
    $url = admin_url('options-general.php?page=citedon-connector');
    array_unshift($links, '<a href="' . esc_url($url) . '">' . esc_html__('Settings', 'citedon-connector') . '</a>');
    return $links;
});

// On deactivation, drop the cached artifacts so a re-activation starts clean. Settings are kept
// (the user likely re-enables); full removal happens in uninstall.php.
register_deactivation_hook(__FILE__, 'citedon_conn_clear_artifact_caches');
function citedon_conn_clear_artifact_caches(): void {
    global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off bulk transient cleanup on deactivation; literal LIKE patterns, no user input, caching not applicable.
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_citedon_art_%' OR option_name LIKE '_transient_timeout_citedon_art_%' OR option_name LIKE '_transient_citedon_revoked%' OR option_name LIKE '_transient_timeout_citedon_revoked%'");
}
