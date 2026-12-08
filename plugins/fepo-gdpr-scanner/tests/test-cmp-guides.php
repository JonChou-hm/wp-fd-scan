<?php
/**
 * Standalone self-test for Fepo_Gdpr_Cmp_Guides.
 *
 * Pure logic — no WP bootstrap needed. ABSPATH defined so the class guard passes.
 *
 * Run: php wp-plugin/fepo-gdpr-scanner/tests/test-cmp-guides.php
 * Exit 0 on success, exit 1 on any failure.
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../../' );
}

// WP i18n stubs — pure CLI has no WordPress; __() returns the source string.
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = null ) { return $text; }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = null ) { return $text; }
}

require_once __DIR__ . '/../includes/class-cmp-guides.php';

// ── Test helpers ──────────────────────────────────────────────────────────────

$passed = 0;
$failed = 0;

function assert_equals_g( $expected, $actual, $description ) {
    global $passed, $failed;
    if ( $expected === $actual ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (expected " . var_export( $expected, true ) . ", got " . var_export( $actual, true ) . ")\n";
        $failed++;
    }
}

function assert_true_g( $value, $description ) {
    global $passed, $failed;
    if ( $value === true ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (got " . var_export( $value, true ) . ", expected true)\n";
        $failed++;
    }
}

function assert_null_g( $value, $description ) {
    global $passed, $failed;
    if ( null === $value ) {
        echo "  PASS: {$description}\n";
        $passed++;
    } else {
        echo "  FAIL: {$description} (expected null, got " . var_export( $value, true ) . ")\n";
        $failed++;
    }
}

// ── Tests ─────────────────────────────────────────────────────────────────────

echo "\n=== Fepo_Gdpr_Cmp_Guides::get() — specific guides (original 5) ===\n";

// Borlabs Cookie — specific guide with verified vendor URL + EN principle.
$borlabs = Fepo_Gdpr_Cmp_Guides::get( 'borlabs-cookie' );
assert_equals_g( 'https://borlabs.io/kb/setting-up-borlabs-cookie/', $borlabs['vendor_url'], 'borlabs-cookie vendor_url correct' );
assert_equals_g( 'Borlabs Cookie', $borlabs['name'], 'borlabs-cookie name correct' );
assert_true_g(
    strpos( $borlabs['principle'], 'For Borlabs Cookie to load trackers only after consent' ) === 0,
    'borlabs-cookie principle starts with EN source string'
);
assert_equals_g( 'Open Borlabs guide ↗', $borlabs['vendor_label'], 'borlabs-cookie vendor_label EN' );

// Complianz.
$complianz = Fepo_Gdpr_Cmp_Guides::get( 'complianz' );
assert_equals_g( 'https://complianz.io/documentation/configuration/', $complianz['vendor_url'], 'complianz vendor_url correct' );
assert_equals_g( 'Complianz', $complianz['name'], 'complianz name correct' );
assert_true_g(
    strpos( $complianz['principle'], 'For Complianz to load trackers only after consent' ) === 0,
    'complianz principle starts with EN source string'
);
assert_equals_g( 'Open Complianz guide ↗', $complianz['vendor_label'], 'complianz vendor_label EN' );

// CookieYes.
$cookieyes = Fepo_Gdpr_Cmp_Guides::get( 'cookieyes' );
assert_equals_g( 'https://www.cookieyes.com/documentation/', $cookieyes['vendor_url'], 'cookieyes vendor_url correct' );
assert_equals_g( 'CookieYes', $cookieyes['name'], 'cookieyes name correct' );
assert_true_g(
    strpos( $cookieyes['principle'], 'For CookieYes to load trackers only after consent' ) === 0,
    'cookieyes principle starts with EN source string'
);
assert_equals_g( 'Open CookieYes guide ↗', $cookieyes['vendor_label'], 'cookieyes vendor_label EN' );

// Real Cookie Banner.
$rcb = Fepo_Gdpr_Cmp_Guides::get( 'real-cookie-banner' );
assert_equals_g( 'https://devowl.io/knowledge-base/', $rcb['vendor_url'], 'real-cookie-banner vendor_url correct' );
assert_equals_g( 'Real Cookie Banner', $rcb['name'], 'real-cookie-banner name correct' );
assert_true_g(
    strpos( $rcb['principle'], 'For Real Cookie Banner to load trackers only after consent' ) === 0,
    'real-cookie-banner principle starts with EN source string'
);
assert_equals_g( 'Open Real Cookie Banner guide ↗', $rcb['vendor_label'], 'real-cookie-banner vendor_label EN' );

// Cookiebot.
$cookiebot = Fepo_Gdpr_Cmp_Guides::get( 'cookiebot' );
assert_equals_g( 'https://support.cookiebot.com/hc/en-us/', $cookiebot['vendor_url'], 'cookiebot vendor_url correct' );
assert_equals_g( 'Cookiebot', $cookiebot['name'], 'cookiebot name correct' );
assert_true_g(
    strpos( $cookiebot['principle'], 'For Cookiebot to load trackers only after consent' ) === 0,
    'cookiebot principle starts with EN source string'
);
assert_equals_g( 'Open Cookiebot guide ↗', $cookiebot['vendor_label'], 'cookiebot vendor_label EN' );

echo "\n=== Fepo_Gdpr_Cmp_Guides::get() — 8 new specific guides ===\n";

// Usercentrics — new specific guide.
$u = Fepo_Gdpr_Cmp_Guides::get( 'usercentrics' );
assert_equals_g( 'https://usercentrics.com/knowledge-hub/', $u['vendor_url'], 'usercentrics vendor_url correct' );
assert_equals_g( 'Usercentrics', $u['name'], 'usercentrics name correct' );
assert_true_g(
    strpos( $u['principle'], 'For Usercentrics to load trackers only after consent' ) === 0,
    'usercentrics principle starts with EN source string'
);
assert_equals_g( 'Open Usercentrics guide ↗', $u['vendor_label'], 'usercentrics vendor_label EN' );

// OneTrust — new specific guide.
$o = Fepo_Gdpr_Cmp_Guides::get( 'onetrust' );
assert_equals_g( 'https://www.onetrust.com/products/cookie-consent/', $o['vendor_url'], 'onetrust vendor_url correct' );
assert_equals_g( 'OneTrust', $o['name'], 'onetrust name correct' );
assert_true_g(
    strpos( $o['principle'], 'For OneTrust to load trackers only after consent' ) === 0,
    'onetrust principle starts with EN source string'
);
assert_equals_g( 'Open OneTrust guide ↗', $o['vendor_label'], 'onetrust vendor_label EN' );

// CookieHub — new specific guide.
$ch = Fepo_Gdpr_Cmp_Guides::get( 'cookiehub' );
assert_equals_g( 'https://docs.cookiehub.com/', $ch['vendor_url'], 'cookiehub vendor_url correct' );
assert_equals_g( 'CookieHub', $ch['name'], 'cookiehub name correct' );
assert_true_g(
    strpos( $ch['principle'], 'For CookieHub to load trackers only after consent' ) === 0,
    'cookiehub principle starts with EN source string'
);
assert_equals_g( 'Open CookieHub guide ↗', $ch['vendor_label'], 'cookiehub vendor_label EN' );

// Iubenda — new specific guide.
$i = Fepo_Gdpr_Cmp_Guides::get( 'iubenda' );
assert_equals_g( 'https://www.iubenda.com/en/help/', $i['vendor_url'], 'iubenda vendor_url correct' );
assert_equals_g( 'Iubenda', $i['name'], 'iubenda name correct' );
assert_true_g(
    strpos( $i['principle'], 'For iubenda to load trackers only after consent' ) === 0,
    'iubenda principle starts with EN source string'
);
assert_equals_g( 'Open Iubenda guide ↗', $i['vendor_label'], 'iubenda vendor_label EN' );

// Quantcast Choice — new specific guide.
$q = Fepo_Gdpr_Cmp_Guides::get( 'quantcast' );
assert_equals_g( 'https://help.quantcast.com/', $q['vendor_url'], 'quantcast vendor_url correct' );
assert_equals_g( 'Quantcast Choice', $q['name'], 'quantcast name correct' );
assert_true_g(
    strpos( $q['principle'], 'For Quantcast Choice to load trackers only after consent' ) === 0,
    'quantcast principle starts with EN source string'
);
assert_equals_g( 'Open Quantcast Choice guide ↗', $q['vendor_label'], 'quantcast vendor_label EN' );

// Didomi — new specific guide.
$d = Fepo_Gdpr_Cmp_Guides::get( 'didomi' );
assert_equals_g( 'https://support.didomi.io/', $d['vendor_url'], 'didomi vendor_url correct' );
assert_equals_g( 'Didomi', $d['name'], 'didomi name correct' );
assert_true_g(
    strpos( $d['principle'], 'For Didomi to load trackers only after consent' ) === 0,
    'didomi principle starts with EN source string'
);
assert_equals_g( 'Open Didomi guide ↗', $d['vendor_label'], 'didomi vendor_label EN' );

// Consentmanager — new specific guide.
$cm = Fepo_Gdpr_Cmp_Guides::get( 'consentmanager' );
assert_equals_g( 'https://help.consentmanager.net/', $cm['vendor_url'], 'consentmanager vendor_url correct' );
assert_equals_g( 'Consentmanager', $cm['name'], 'consentmanager name correct' );
assert_true_g(
    strpos( $cm['principle'], 'For Consentmanager to load trackers only after consent' ) === 0,
    'consentmanager principle starts with EN source string'
);
assert_equals_g( 'Open Consentmanager guide ↗', $cm['vendor_label'], 'consentmanager vendor_label EN' );

// Osano — new specific guide.
$os = Fepo_Gdpr_Cmp_Guides::get( 'osano' );
assert_equals_g( 'https://docs.osano.com/', $os['vendor_url'], 'osano vendor_url correct' );
assert_equals_g( 'Osano', $os['name'], 'osano name correct' );
assert_true_g(
    strpos( $os['principle'], 'For Osano to load trackers only after consent' ) === 0,
    'osano principle starts with EN source string'
);
assert_equals_g( 'Open Osano guide ↗', $os['vendor_label'], 'osano vendor_label EN' );

echo "\n=== Fepo_Gdpr_Cmp_Guides::get() — no-link CMPs stay generic ===\n";

// CookieFirst — 403, no link.
$cf = Fepo_Gdpr_Cmp_Guides::get( 'cookiefirst' );
assert_null_g( $cf['vendor_url'], 'cookiefirst (403) stays generic, no link' );

// Termly — 403, no link.
$t = Fepo_Gdpr_Cmp_Guides::get( 'termly' );
assert_null_g( $t['vendor_url'], 'termly (403) stays generic, no link' );

// SourcePoint — 403, no link.
$sp = Fepo_Gdpr_Cmp_Guides::get( 'sourcepoint' );
assert_null_g( $sp['vendor_url'], 'sourcepoint (403) stays generic, no link' );

// CCM19 — 404, no link.
$ccm = Fepo_Gdpr_Cmp_Guides::get( 'ccm19.de' );
assert_null_g( $ccm['vendor_url'], 'ccm19.de (404) stays generic, no link' );

echo "\n=== Fepo_Gdpr_Cmp_Guides::get() — generic fallback ===\n";

// Unknown slug → generic fallback.
$unknown = Fepo_Gdpr_Cmp_Guides::get( 'some-unknown-cmp' );
assert_null_g( $unknown['vendor_url'], 'unknown slug returns null vendor_url (no invented link)' );
assert_equals_g( 'some-unknown-cmp', $unknown['name'], 'unknown slug echoes slug as name' );
assert_true_g(
    strlen( $unknown['principle'] ) > 20,
    'unknown slug returns non-trivial generic principle text'
);
assert_true_g(
    strpos( $unknown['principle'], 'Check in your cookie banner' ) === 0,
    'generic principle starts with EN source string'
);
assert_equals_g( 'Open documentation ↗', $unknown['vendor_label'], 'generic vendor_label EN' );

// erfunden-xyz → generic.
$x = Fepo_Gdpr_Cmp_Guides::get( 'erfunden-xyz' );
assert_null_g( $x['vendor_url'], 'erfunden-xyz returns null vendor_url' );

// Empty string slug.
$empty_slug = Fepo_Gdpr_Cmp_Guides::get( '' );
assert_null_g( $empty_slug['vendor_url'], 'empty slug returns null vendor_url' );

// ── Summary ───────────────────────────────────────────────────────────────────

echo "\n";
echo "Results: {$passed} passed, {$failed} failed.\n";

if ( $failed > 0 ) {
    echo "SOME TESTS FAILED\n";
    exit( 1 );
}

echo "ALL TESTS PASSED\n";
exit( 0 );
