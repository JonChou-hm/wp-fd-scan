<?php
/**
 * Page tests: A/B tests of a product page's title, short description or badge,
 * started and stopped in Ad-Efficiency after an approver's yes.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Off until the site owner turns Page tests on in Settings > Ad-Efficiency.
 *
 * Ad-Efficiency's servers send the running tests (REST, POST /page-tests) and
 * read the counts back (GET /page-tests). The plugin sends nothing anywhere by
 * itself.
 *
 * On the page of a product under test, a visitor gets a first-party cookie with
 * a random number (no personal data) and so always sees the same version: half
 * the visitors see the page as it is (A), half see B. With the WP Consent API
 * active and no consent to statistics, the visitor sees A, gets no cookie and
 * is not counted. Store staff and bots are not counted either.
 *
 * Counted per test, day and version: visitors (once each), adds to cart of the
 * product, and paid orders that hold the product, with their value. Nothing
 * about the visitor or the order is kept beyond those numbers (and, on the
 * order, which version each test showed until it is paid).
 *
 * The page's text is changed only as the page shows it: the product itself, its
 * name in the cart and orders, and its feeds are untouched.
 */
class AEFF_Page_Tests {

	/**
	 * The running tests, as Ad-Efficiency sent them.
	 */
	const OPTION = 'aeff_page_tests';

	/**
	 * The counts table (without the prefix), its schema version and option.
	 */
	const TABLE             = 'aeff_page_test_counts';
	const DB_VERSION        = '1';
	const DB_VERSION_OPTION = 'aeff_page_tests_db_version';

	/**
	 * The visitor's random number, and the tests already counted for them.
	 */
	const COOKIE      = 'aeff_pt';
	const SEEN_COOKIE = 'aeff_pt_seen';

	/**
	 * How long a visitor keeps their version (days).
	 */
	const COOKIE_DAYS = 90;

	/**
	 * At most this many tests run at once; the counts are kept this many days.
	 */
	const MAX_TESTS = 20;
	const KEEP_DAYS = 120;

	/**
	 * An order's count claimed (the option's name, with the order ID), kept this many days.
	 */
	const CLAIM_PREFIX = 'aeff_pt_paid_';
	const CLAIM_DAYS   = 30;

	/**
	 * What may be tested, and the longest text of each.
	 */
	const LIMITS = array(
		'title'       => 150,
		'description' => 600,
		'badge'       => 32,
	);

	/**
	 * The test shown on this request: array( test, variant ), or null.
	 *
	 * @var array|null
	 */
	private static $current = null;

	/**
	 * Whether the site owner turned page tests on (and WooCommerce is there).
	 *
	 * @return bool
	 */
	public static function enabled() {
		return (bool) AEFF_Settings::get( 'page_tests' ) && class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}

	/**
	 * Hook in, when turned on.
	 */
	public static function hook() {
		add_action( AEFF_Claims::CRON_HOOK, AEFF_Guard::wrap( array( __CLASS__, 'cleanup' ), 'page_tests_cleanup' ) );
		if ( ! self::enabled() ) {
			return;
		}
		self::maybe_install();
		add_action( 'template_redirect', AEFF_Guard::wrap( array( __CLASS__, 'on_page' ), 'page_tests_page' ), 5 );
		add_filter( 'the_title', AEFF_Guard::wrap( array( __CLASS__, 'title' ), 'page_tests_title' ), 20, 2 );
		add_filter( 'woocommerce_short_description', AEFF_Guard::wrap( array( __CLASS__, 'short_description' ), 'page_tests_description' ), 20 );
		add_action( 'woocommerce_single_product_summary', AEFF_Guard::wrap( array( __CLASS__, 'badge' ), 'page_tests_badge' ), 6 );
		add_action( 'woocommerce_add_to_cart', AEFF_Guard::wrap( array( __CLASS__, 'on_add_to_cart' ), 'page_tests_cart' ), 20, 2 );
		add_action( 'woocommerce_checkout_order_processed', AEFF_Guard::wrap( array( __CLASS__, 'on_order' ), 'page_tests_order' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', AEFF_Guard::wrap( array( __CLASS__, 'on_order' ), 'page_tests_order_blocks' ), 20, 1 );
		add_action( 'woocommerce_payment_complete', AEFF_Guard::wrap( array( __CLASS__, 'paid' ), 'page_tests_paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', AEFF_Guard::wrap( array( __CLASS__, 'paid' ), 'page_tests_processing' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', AEFF_Guard::wrap( array( __CLASS__, 'paid' ), 'page_tests_completed' ), 20, 1 );
	}

	/**
	 * The counts table's name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	/**
	 * Create the counts table when its version is not this one.
	 */
	public static function maybe_install() {
		if ( self::DB_VERSION === get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table = self::table();
		dbDelta(
			"CREATE TABLE {$table} (
  test_id char(19) NOT NULL,
  day date NOT NULL,
  variant char(1) NOT NULL,
  visitors int(10) unsigned NOT NULL DEFAULT 0,
  carts int(10) unsigned NOT NULL DEFAULT 0,
  orders int(10) unsigned NOT NULL DEFAULT 0,
  revenue_minor bigint(20) unsigned NOT NULL DEFAULT 0,
  PRIMARY KEY  (test_id,day,variant),
  KEY day (day)
) {$wpdb->get_charset_collate()};"
		);
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION, true );
	}

	/**
	 * The running tests, keyed by product ID.
	 *
	 * @return array
	 */
	public static function tests() {
		$tests = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( is_array( $tests ) ? $tests : array() as $t ) {
			if ( is_array( $t ) && isset( $t['product_id'] ) ) {
				$out[ (int) $t['product_id'] ] = $t;
			}
		}
		return $out;
	}

	/**
	 * Check the running tests Ad-Efficiency sent: array( tests ) when every one
	 * is well formed, or null. One test per product and per ID. A test whose
	 * product is no longer there is left out (not an error).
	 *
	 * @param mixed $tests Tests.
	 * @return array|null
	 */
	public static function clean( $tests ) {
		if ( ! is_array( $tests ) || count( $tests ) > self::MAX_TESTS || array_values( $tests ) !== $tests ) {
			return null;
		}
		$out      = array();
		$products = array();
		$ids      = array();
		foreach ( $tests as $t ) {
			if ( ! is_array( $t ) || array_diff( array_keys( $t ), array( 'id', 'product_id', 'element', 'text', 'split' ) ) ) {
				return null;
			}
			if ( ! isset( $t['id'], $t['product_id'], $t['element'], $t['text'] ) || ! is_string( $t['id'] ) || ! preg_match( '/^pt_[0-9a-f]{16}$/', $t['id'] ) ) {
				return null;
			}
			$pid = is_int( $t['product_id'] ) ? $t['product_id'] : ( is_string( $t['product_id'] ) && preg_match( '/^[1-9][0-9]{0,19}$/', $t['product_id'] ) ? (int) $t['product_id'] : 0 );
			if ( $pid <= 0 || isset( $products[ $pid ] ) || isset( $ids[ $t['id'] ] ) ) {
				return null;
			}
			if ( ! is_string( $t['element'] ) || ! isset( self::LIMITS[ $t['element'] ] ) || ! is_string( $t['text'] ) ) {
				return null;
			}
			$text = trim( preg_replace( '/\s+/u', ' ', $t['text'] ) );
			if ( '' === $text || mb_strlen( $text ) > self::LIMITS[ $t['element'] ] ) {
				return null;
			}
			$split = isset( $t['split'] ) ? $t['split'] : 50;
			if ( ! is_int( $split ) || $split < 10 || $split > 90 ) {
				return null;
			}
			$products[ $pid ] = true;
			$ids[ $t['id'] ]  = true;
			$product          = wc_get_product( $pid );
			if ( ! $product || $product->is_type( 'variation' ) ) {
				// A product deleted (or never a page of its own) since the test started: the test is left out, and
				// the answer's list says so; the other tests still run or stop as asked.
				continue;
			}
			$out[] = array(
				'id'         => $t['id'],
				'product_id' => $pid,
				'element'    => $t['element'],
				'text'       => $text,
				'split'      => $split,
			);
		}
		return $out;
	}

	/**
	 * Replace the running tests.
	 *
	 * @param array $tests Tests, as clean() returned them.
	 */
	public static function set( array $tests ) {
		self::maybe_install();
		$before = array_keys( self::tests() );
		update_option( self::OPTION, $tests, true );
		// The pages of products whose test started or stopped: purged from the page caches that offer it, so
		// visitors get the right version (and are counted) from now on.
		$after = array();
		foreach ( $tests as $t ) {
			$after[] = (int) $t['product_id'];
		}
		foreach ( array_unique( array_merge( $before, $after ) ) as $pid ) {
			clean_post_cache( (int) $pid );
			do_action( 'litespeed_purge_post', (int) $pid ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
			if ( function_exists( 'rocket_clean_post' ) ) {
				rocket_clean_post( (int) $pid );
			}
		}
	}

	/**
	 * Page tests turned off: no test runs any more (turning them on again does
	 * not bring old tests back; Ad-Efficiency sends the running ones).
	 */
	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * The counts since a day (Y-m-d), by test, day and version.
	 *
	 * @param string $since Day.
	 * @return array
	 */
	public static function counts( $since ) {
		global $wpdb;
		self::maybe_install();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table; read on Ad-Efficiency's request only.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT test_id, day, variant, visitors, carts, orders, revenue_minor FROM %i WHERE day >= %s ORDER BY test_id, day, variant LIMIT 5000', self::table(), $since ), ARRAY_A );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[] = array(
				'test_id'       => (string) $r['test_id'],
				'day'           => (string) $r['day'],
				'variant'       => (string) $r['variant'],
				'visitors'      => (int) $r['visitors'],
				'carts'         => (int) $r['carts'],
				'orders'        => (int) $r['orders'],
				'revenue_minor' => (int) $r['revenue_minor'],
			);
		}
		return $out;
	}

	/**
	 * Counts older than KEEP_DAYS go (the daily cleanup).
	 */
	public static function cleanup() {
		global $wpdb;
		if ( self::DB_VERSION !== get_option( self::DB_VERSION_OPTION ) ) {
			return;
		}
		$before = gmdate( 'Y-m-d', time() - self::KEEP_DAYS * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE day < %s', self::table(), $before ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own claim rows, older than CLAIM_DAYS (the value is when).
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND CAST(option_value AS UNSIGNED) < %d LIMIT 1000", $wpdb->esc_like( self::CLAIM_PREFIX ) . '%', time() - self::CLAIM_DAYS * DAY_IN_SECONDS ) );
	}

	/**
	 * Add to one day's counts of a test and version.
	 *
	 * @param string $test_id Test.
	 * @param string $variant a or b.
	 * @param string $column  visitors, carts or orders.
	 * @param int    $revenue Value of an order, in the currency's smallest unit.
	 */
	private static function add( $test_id, $variant, $column, $revenue = 0 ) {
		global $wpdb;
		$columns = array( 'visitors', 'carts', 'orders' );
		if ( ! in_array( $column, $columns, true ) || ! in_array( $variant, array( 'a', 'b' ), true ) ) {
			return;
		}
		$add = array();
		foreach ( $columns as $c ) {
			$add[ $c ] = $c === $column ? 1 : 0;
		}
		$day     = gmdate( 'Y-m-d' );
		$revenue = max( 0, (int) $revenue );
		$table   = self::table();
		$update  = 'UPDATE %i SET visitors = visitors + %d, carts = carts + %d, orders = orders + %d, revenue_minor = revenue_minor + %d WHERE test_id = %s AND day = %s AND variant = %s';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- A counter in the plugin's own table; the query is a constant, prepared here.
		$done = $wpdb->query( $wpdb->prepare( $update, $table, $add['visitors'], $add['carts'], $add['orders'], $revenue, $test_id, $day, $variant ) );
		if ( $done ) {
			return;
		}
		// The day's first count. A row added meanwhile by another visit wins, and this count is added to it.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
		$added = $wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (test_id, day, variant, visitors, carts, orders, revenue_minor) VALUES (%s, %s, %s, %d, %d, %d, %d)', $table, $test_id, $day, $variant, $add['visitors'], $add['carts'], $add['orders'], $revenue ) );
		if ( ! $added ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- As above.
			$wpdb->query( $wpdb->prepare( $update, $table, $add['visitors'], $add['carts'], $add['orders'], $revenue, $test_id, $day, $variant ) );
		}
	}

	/**
	 * Whether this visit may be in a test: not a bot, not the shop's staff, and
	 * consent to statistics where the WP Consent API asks for it.
	 *
	 * @return bool
	 */
	private static function may_count() {
		if ( function_exists( 'wp_has_consent' ) && ! wp_has_consent( 'statistics' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own capabilities: the shop's staff are not counted.
		if ( is_user_logged_in() && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'edit_products' ) ) ) {
			return false;
		}
		$agent = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		return '' !== $agent && ! preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|preview|headless|lighthouse/i', $agent );
	}

	/**
	 * The visitor's random number, from their cookie.
	 *
	 * @return string
	 */
	private static function visitor() {
		$v = isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
		return preg_match( '/^[0-9a-f]{32}$/', $v ) ? $v : '';
	}

	/**
	 * The tests the visitor was already counted in.
	 *
	 * @return array
	 */
	private static function seen() {
		$v   = isset( $_COOKIE[ self::SEEN_COOKIE ] ) ? sanitize_text_field( wp_unslash( $_COOKIE[ self::SEEN_COOKIE ] ) ) : '';
		$ids = array();
		foreach ( explode( '.', $v ) as $id ) {
			if ( preg_match( '/^pt_[0-9a-f]{16}$/', $id ) ) {
				$ids[] = $id;
			}
		}
		return array_slice( array_unique( $ids ), -self::MAX_TESTS );
	}

	/**
	 * The version a visitor sees of a test: the same every time.
	 *
	 * @param string $visitor Visitor.
	 * @param array  $test    Test.
	 * @return string a or b
	 */
	public static function variant( $visitor, array $test ) {
		$n = hexdec( substr( md5( $visitor . '|' . $test['id'] ), 0, 7 ) ) % 100;
		return $n < (int) $test['split'] ? 'b' : 'a';
	}

	/**
	 * A cookie of ours: first party, over HTTPS when the site is, not for scripts.
	 *
	 * @param string $name  Name.
	 * @param string $value Value.
	 */
	private static function cookie( $name, $value ) {
		if ( headers_sent() ) {
			return;
		}
		setcookie(
			$name,
			$value,
			array(
				'expires'  => time() + self::COOKIE_DAYS * DAY_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Lax',
			)
		);
		$_COOKIE[ $name ] = $value;
	}

	/**
	 * The page of a product under test: the visitor's version, the page kept out
	 * of page caches (each visitor sees their own), and the visitor counted once.
	 */
	public static function on_page() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$tests = self::tests();
		$pid   = (int) get_queried_object_id();
		if ( ! isset( $tests[ $pid ] ) ) {
			return;
		}
		$test = $tests[ $pid ];
		// Every visitor of this page sees their own version: no page cache may keep one for all.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The constant page cache plugins read.
		}
		do_action( 'litespeed_control_set_nocache', 'Ad-Efficiency page test' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own action.
		nocache_headers();
		if ( ! self::may_count() ) {
			self::$current = array( $test, 'a' );
			return;
		}
		$visitor = self::visitor();
		if ( '' === $visitor ) {
			$visitor = bin2hex( random_bytes( 16 ) );
			self::cookie( self::COOKIE, $visitor );
		}
		$variant       = self::variant( $visitor, $test );
		self::$current = array( $test, $variant );
		$seen          = self::seen();
		if ( ! in_array( $test['id'], $seen, true ) ) {
			$seen[] = $test['id'];
			self::cookie( self::SEEN_COOKIE, implode( '.', array_slice( $seen, -self::MAX_TESTS ) ) );
			self::add( $test['id'], $variant, 'visitors' );
		}
	}

	/**
	 * Version B's text for this element, on the page of the product under test.
	 *
	 * @param string $element Element.
	 * @param int    $post_id Post the text is for.
	 * @return string|null
	 */
	private static function b_text( $element, $post_id ) {
		if ( ! self::$current || 'b' !== self::$current[1] ) {
			return null;
		}
		$test = self::$current[0];
		if ( $element !== $test['element'] || (int) $post_id !== (int) $test['product_id'] ) {
			return null;
		}
		return $test['text'];
	}

	/**
	 * The product's title on its own page (the main one only, not menus or
	 * related products, and nowhere else).
	 *
	 * @param string $title   Title.
	 * @param int    $post_id Post.
	 * @return string
	 */
	public static function title( $title, $post_id = 0 ) {
		if ( ! in_the_loop() || ! is_main_query() || (int) get_queried_object_id() !== (int) $post_id ) {
			return $title;
		}
		$b = self::b_text( 'title', $post_id );
		return null === $b ? $title : esc_html( $b );
	}

	/**
	 * The short description on the product's page.
	 *
	 * @param string $text Short description.
	 * @return string
	 */
	public static function short_description( $text ) {
		global $product;
		$id = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : get_queried_object_id();
		$b  = self::b_text( 'description', $id );
		return null === $b ? $text : wpautop( esc_html( $b ) );
	}

	/**
	 * The badge, under the title, for version B only.
	 */
	public static function badge() {
		global $product;
		$id = is_object( $product ) && method_exists( $product, 'get_id' ) ? $product->get_id() : 0;
		$b  = self::b_text( 'badge', $id );
		if ( null === $b ) {
			return;
		}
		echo '<p class="aeff-badge"><span style="display:inline-block;padding:.15em .7em;border:1px solid currentColor;border-radius:999px;font-size:.8em;line-height:1.6">' . esc_html( $b ) . '</span></p>';
	}

	/**
	 * An add to cart of a product under test, by a visitor counted in it.
	 *
	 * @param string $key        Cart item key.
	 * @param int    $product_id Product.
	 */
	public static function on_add_to_cart( $key, $product_id ) {
		$tests = self::tests();
		$pid   = (int) $product_id;
		if ( ! isset( $tests[ $pid ] ) || ! self::may_count() ) {
			return;
		}
		$visitor = self::visitor();
		if ( '' === $visitor || ! in_array( $tests[ $pid ]['id'], self::seen(), true ) ) {
			return;
		}
		self::add( $tests[ $pid ]['id'], self::variant( $visitor, $tests[ $pid ] ), 'carts' );
	}

	/**
	 * An order that holds products under test, by a visitor counted in them:
	 * which version each test showed, and the value of its products' lines, kept
	 * on the order. Counted only once the order is paid (paid()).
	 *
	 * @param mixed $order Order, or its ID.
	 */
	public static function on_order( $order ) {
		$order = is_object( $order ) ? $order : wc_get_order( $order );
		if ( ! $order || ! method_exists( $order, 'get_items' ) || $order->get_meta( '_aeff_page_tests' ) ) {
			return;
		}
		$tests   = self::tests();
		$visitor = self::visitor();
		if ( ! $tests || '' === $visitor || ! self::may_count() ) {
			return;
		}
		$seen     = self::seen();
		$per_test = array();
		foreach ( $order->get_items() as $item ) {
			$pid = method_exists( $item, 'get_product_id' ) ? (int) $item->get_product_id() : 0;
			if ( isset( $tests[ $pid ] ) && in_array( $tests[ $pid ]['id'], $seen, true ) ) {
				$id = $tests[ $pid ]['id'];
				if ( ! isset( $per_test[ $id ] ) ) {
					$per_test[ $id ] = array( self::variant( $visitor, $tests[ $pid ] ), 0.0 );
				}
				$per_test[ $id ][1] += (float) $item->get_total();
			}
		}
		if ( ! $per_test ) {
			return;
		}
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		$parts    = array();
		foreach ( $per_test as $id => $v ) {
			$parts[] = $id . ':' . $v[0] . ':' . max( 0, (int) round( $v[1] * pow( 10, $decimals ) ) );
		}
		$order->update_meta_data( '_aeff_page_tests', implode( ',', $parts ) );
		$order->save_meta_data();
		if ( $order->is_paid() ) {
			self::paid( $order );
		}
	}

	/**
	 * An order paid (or moved to processing or completed): its page tests
	 * counted, once.
	 *
	 * @param mixed $order Order, or its ID.
	 */
	public static function paid( $order ) {
		$order = is_object( $order ) ? $order : wc_get_order( $order );
		if ( ! $order || ! method_exists( $order, 'get_meta' ) || $order->get_meta( '_aeff_page_tests_counted' ) ) {
			return;
		}
		$kept = (string) $order->get_meta( '_aeff_page_tests' );
		if ( '' === $kept ) {
			return;
		}
		// Claimed first, in one step (an option name is unique): two requests for the same payment at once (a
		// gateway's webhook and the return page) count it once. The claim goes after CLAIM_DAYS (cleanup()).
		if ( ! add_option( self::CLAIM_PREFIX . (int) $order->get_id(), (string) time(), '', false ) ) {
			return;
		}
		$order->update_meta_data( '_aeff_page_tests_counted', '1' );
		$order->save_meta_data();
		foreach ( explode( ',', $kept ) as $part ) {
			if ( preg_match( '/^(pt_[0-9a-f]{16}):([ab]):([0-9]{1,15})$/', $part, $m ) ) {
				self::add( $m[1], $m[2], 'orders', (int) $m[3] );
			}
		}
	}
}
