<?php
/**
 * Standalone self-test for the pure matching functions in Fepo_Gdpr_Tracker_List.
 *
 * No WP bootstrap needed — the pure functions (host_matches, html_contains_tracker)
 * have zero WP dependencies. We define ABSPATH so the class file's guard passes,
 * then require it directly.
 *
 * Run: php wp-plugin/fepo-gdpr-scanner/tests/test-matching.php
 * Exit 0 on success, exit 1 on any failure.
 */

// Define ABSPATH so the ABSPATH guard in the class file passes.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../../' );
}

// Minimal stubs for WP functions the class file might reference at
// load-time (it doesn't — but defensive guard just in case).
// The pure functions themselves have NO WP calls.

require_once __DIR__ . '/../includes/class-tracker-list.php';
require_once __DIR__ . '/../includes/class-scanner.php';

// ── Test helpers ──────────────────────────────────────────────────────────────

$passed = 0;
$failed = 0;

function assert_true( $value, $description ) {
    global $passed, $failed;
    if ( $value === true ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (got " . var_export( $value, true ) . ", expected true)\n";
        $failed++;
    }
}

function assert_false( $value, $description ) {
    global $passed, $failed;
    if ( $value === false ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (got " . var_export( $value, true ) . ", expected false)\n";
        $failed++;
    }
}

// ── Tests: host_matches() ────────────────────────────────────────────────────

echo "\n=== host_matches() ===\n";

assert_true(
    Fepo_Gdpr_Tracker_List::host_matches( 'www.googletagmanager.com', 'googletagmanager.com' ),
    'subdomain match: www.googletagmanager.com matches googletagmanager.com'
);

assert_false(
    Fepo_Gdpr_Tracker_List::host_matches( 'nicht-googletagmanager.evil.com', 'googletagmanager.com' ),
    'substring FP guard: nicht-googletagmanager.evil.com must NOT match googletagmanager.com'
);

assert_true(
    Fepo_Gdpr_Tracker_List::host_matches( 'googletagmanager.com', 'googletagmanager.com' ),
    'exact match: googletagmanager.com matches googletagmanager.com'
);

assert_false(
    Fepo_Gdpr_Tracker_List::host_matches( 'evil.com', 'googletagmanager.com' ),
    'unrelated domain does not match'
);

assert_true(
    Fepo_Gdpr_Tracker_List::host_matches( 'static.ads-twitter.com', 'ads-twitter.com' ),
    'subdomain with hyphenated domain matches'
);

assert_false(
    Fepo_Gdpr_Tracker_List::host_matches( 'notgoogle-analytics.com', 'google-analytics.com' ),
    'domain that ends differently must not match (no dot prefix)'
);

assert_true(
    Fepo_Gdpr_Tracker_List::host_matches( 'sub.sub.connect.facebook.net', 'connect.facebook.net' ),
    'deep subdomain matches'
);

// ── Tests: html_contains_tracker() — domain branch ──────────────────────────

echo "\n=== html_contains_tracker() — domain branch ===\n";

// GTM tracker definition.
$gtm_tracker = array(
    'domain'   => 'googletagmanager.com',
    'label'    => 'Google Tag Manager',
    'category' => 'tag_manager',
    'severity' => 'critical',
);

// HTML containing a GTM script tag.
$html_with_gtm = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script src="//www.googletagmanager.com/gtm.js?id=GTM-XXXX"></script>
</head>
<body><p>Hello world</p></body>
</html>
HTML;

assert_true(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_gtm, $gtm_tracker ),
    'GTM detected in HTML with //www.googletagmanager.com/gtm.js'
);

// HTML with GA tracker.
$ga_tracker = array(
    'domain'   => 'google-analytics.com',
    'label'    => 'Google Analytics',
    'category' => 'analytics',
    'severity' => 'high',
);

$html_without_ga = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script>var x = 'analytics-disabled.example.com';</script>
</head>
<body><p>No analytics here</p></body>
</html>
HTML;

// The string 'analytics-disabled.example.com' contains 'analytics' but NOT
// as a host matching 'google-analytics.com' — must return false.
assert_false(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_without_ga, $ga_tracker ),
    'analytics-disabled.example.com must NOT trigger google-analytics.com match (no FP)'
);

// HTML that actually has GA.
$html_with_ga = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script async src="https://www.google-analytics.com/analytics.js"></script>
</head>
<body></body>
</html>
HTML;

assert_true(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_ga, $ga_tracker ),
    'google-analytics.com detected in HTML with https://www.google-analytics.com/analytics.js'
);

// Facebook Pixel.
$fb_tracker = array(
    'domain'   => 'connect.facebook.net',
    'label'    => 'Facebook Pixel',
    'category' => 'advertising',
    'severity' => 'critical',
);

$html_with_fb = <<<'HTML'
<!DOCTYPE html>
<html>
<body>
<script>
!function(f,b,e,v,n,t,s){/* FB Pixel code */}(window, document,'script',
'https://connect.facebook.net/en_US/fbevents.js');
</script>
</body>
</html>
HTML;

assert_true(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_fb, $fb_tracker ),
    'Facebook Pixel detected via https://connect.facebook.net/en_US/fbevents.js'
);

// ── Tests: html_contains_tracker() — url_patterns branch (Matomo) ───────────

echo "\n=== html_contains_tracker() — url_patterns branch (Matomo) ===\n";

$matomo_tracker = array(
    // No 'domain' key — Matomo self-hosted uses the site's own domain.
    'url_patterns' => array( '/matomo.js', '/matomo.php', '/piwik.js', '/piwik.php' ),
    'label'        => 'Matomo (Self-Hosted)',
    'category'     => 'analytics',
    'severity'     => 'high',
);

$html_with_matomo = <<<'HTML'
<!DOCTYPE html>
<html>
<head>
<script src="/matomo.js"></script>
</head>
<body></body>
</html>
HTML;

assert_true(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_matomo, $matomo_tracker ),
    'Matomo detected via url_pattern /matomo.js in src attribute'
);

// Classic Matomo/Piwik snippet where the src is a concatenated string ending in /piwik.js —
// the literal '/piwik.js' appears in the HTML source, so the url_pattern matches.
$html_with_piwik = <<<'HTML'
<!DOCTYPE html>
<html>
<body>
<script>
var u="//analytics.example.com";
_paq.push(['setTrackerUrl', u+'/piwik.php']);
_paq.push(['setSiteId', '1']);
var d=document, g=d.createElement('script'), s=d.getElementsByTagName('script')[0];
g.type='text/javascript'; g.async=true; g.src=u+'/piwik.js'; s.parentNode.insertBefore(g,s);
</script>
</body>
</html>
HTML;

assert_true(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_piwik, $matomo_tracker ),
    'Matomo (piwik legacy) detected via url_pattern /piwik.js in concatenated src'
);

$html_no_matomo = <<<'HTML'
<!DOCTYPE html>
<html>
<body>
<p>This page uses Google Analytics only.</p>
<script async src="https://www.google-analytics.com/analytics.js"></script>
</body>
</html>
HTML;

assert_false(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_no_matomo, $matomo_tracker ),
    'Matomo NOT detected when only GA is present'
);

// Edge case: domain-based tracker with no 'domain' and no 'url_patterns'.
$empty_tracker = array(
    'label'    => 'Unknown Tool',
    'category' => 'unknown',
    'severity' => 'medium',
);

assert_false(
    Fepo_Gdpr_Tracker_List::html_contains_tracker( $html_with_gtm, $empty_tracker ),
    'Tracker with neither domain nor url_patterns always returns false'
);

// ── Plugin-Detector: only ACTIVE plugins, never installed-but-inactive ────────
// Regression guard for the false-positive where get_plugins() (all installed)
// was used instead of active_plugins (actually running). Scenario: Site Kit is
// active, MonsterInsights is installed but NOT active → only Site Kit may show.

if ( ! function_exists( 'get_option' ) ) {
    function get_option( $k, $d = array() ) {
        if ( 'active_plugins' === $k ) {
            return array( 'google-site-kit/google-site-kit.php' ); // only Site Kit active
        }
        return $d;
    }
}
if ( ! function_exists( 'is_multisite' ) ) {
    function is_multisite() {
        return false;
    }
}
if ( ! function_exists( 'get_site_option' ) ) {
    function get_site_option( $k, $d = array() ) {
        return $d;
    }
}
// Deliberately define get_plugins() to return BOTH (installed) — proves the
// detector no longer relies on it (MonsterInsights must NOT leak through).
if ( ! function_exists( 'get_plugins' ) ) {
    function get_plugins() {
        return array(
            'google-site-kit/google-site-kit.php'                => array(),
            'google-analytics-for-wordpress/googleanalytics.php' => array(), // installed, NOT active
        );
    }
}

require_once __DIR__ . '/../includes/class-plugin-detector.php';

echo "\n=== Plugin-Detector (active only) ===\n";

$detected_plugins = Fepo_Gdpr_Plugin_Detector::detect_tracker_plugins();
$detected_joined  = strtolower( implode( '|', $detected_plugins ) );

assert_true(
    ( strpos( $detected_joined, 'site kit' ) !== false || strpos( $detected_joined, 'sitekit' ) !== false ),
    'Plugin-Detector reports ACTIVE Site Kit'
);
assert_true(
    ( strpos( $detected_joined, 'monster' ) === false ),
    'Plugin-Detector does NOT report installed-but-inactive MonsterInsights'
);

// ── Tests: Fepo_Gdpr_Scanner_Engine::compute_status_level() ──────────────────
// Pure function, no WP stubs needed. Tests all three levels.

function assert_equals( $expected, $actual, $description ) {
    global $passed, $failed;
    if ( $expected === $actual ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (expected " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . ")\n";
        $failed++;
    }
}

echo "\n=== compute_status_level() ===\n";

// Case 1: no trackers → green (regardless of CMP/jurisdiction).
assert_equals(
    'green',
    Fepo_Gdpr_Scanner_Engine::compute_status_level( false, false, null ),
    'green: no trackers found'
);

// Case 2: trackers found + CMP detected + non-DACH jurisdiction → yellow.
assert_equals(
    'yellow',
    Fepo_Gdpr_Scanner_Engine::compute_status_level( true, true, null ),
    'yellow: trackers + CMP present, non-DACH'
);

// Case 3: trackers found + no CMP → red.
assert_equals(
    'red',
    Fepo_Gdpr_Scanner_Engine::compute_status_level( true, false, null ),
    'red: trackers found, no CMP detected'
);

// Case 4: trackers found + CMP present BUT DACH jurisdiction → still red
// (DSGVO stricter; static scan can't confirm CMP actually blocks pre-consent).
assert_equals(
    'red',
    Fepo_Gdpr_Scanner_Engine::compute_status_level( true, true, 'dach' ),
    'red: trackers + CMP found but DACH jurisdiction raises to red'
);

// ── Summary ──────────────────────────────────────────────────────────────────

echo "\n";
echo "Results: {$passed} passed, {$failed} failed.\n";

if ( $failed > 0 ) {
    echo "SOME TESTS FAILED\n";
    exit( 1 );
}

echo "ALL TESTS PASSED\n";
exit( 0 );
