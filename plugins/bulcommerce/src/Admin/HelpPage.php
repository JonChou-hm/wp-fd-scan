<?php
/**
 * BulCommerce → Help: setup wizard, diagnostics (courier connections, local
 * courier data, scheduled jobs, server) and the system information to send
 * with a support request.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Install\Schema;
use BulCommerce\Settings;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\ShippingModule;

final class HelpPage {

	public const SLUG = 'bulcom-help';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_post_bulcom_diagnostic_report', array( $this, 'report' ) );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Help', 'bulcommerce' ), __( 'Help', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	/** @return array<string,string> label => value (no secrets) */
	public static function system_info(): array {
		global $wpdb;
		$hpos    = class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$yes     = __( 'yes', 'bulcommerce' );
		$no      = __( 'no', 'bulcommerce' );
		$block   = class_exists( \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::class ) && \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default();
		$https   = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$openssl = extension_loaded( 'openssl' );

		$info = array(
			__( 'Plugin version', 'bulcommerce' )       => BULCOMMERCE_VERSION . ( \BulCommerce\Edition::is_pro() ? ' Pro' : '' ),
			'WooCommerce'                                 => defined( 'WC_VERSION' ) ? WC_VERSION : '-',
			'WordPress'                                   => get_bloginfo( 'version' ),
			'PHP'                                         => PHP_VERSION,
			__( 'Database', 'bulcommerce' )             => $wpdb->db_server_info(),
			__( 'PHP memory limit', 'bulcommerce' )     => (string) ini_get( 'memory_limit' ),
			__( 'Order storage', 'bulcommerce' )        => $hpos ? 'HPOS' : __( 'WordPress posts', 'bulcommerce' ),
			__( 'Store currency', 'bulcommerce' )       => \BulCommerce\Store::currency(),
			__( 'Site language', 'bulcommerce' )        => get_locale(),
			__( 'Plugin language', 'bulcommerce' )      => AdminApp::language() ?: __( 'Automatic', 'bulcommerce' ),
			__( 'Time zone', 'bulcommerce' )            => wp_timezone_string(),
			/* translators: 1: whether the site is served over HTTPS, 2: whether the PHP OpenSSL extension is present */
			__( 'Secure connection', 'bulcommerce' )    => sprintf( __( 'HTTPS %1$s, OpenSSL %2$s', 'bulcommerce' ), $https ? $yes : $no, $openssl ? $yes : $no ),
			__( 'Active theme', 'bulcommerce' )         => self::theme_info(),
			__( 'Block checkout', 'bulcommerce' )       => $block ? $yes : $no,
			__( 'Checkout layout', 'bulcommerce' )      => Settings::get( 'checkout_layout' ) . ' / ' . Settings::get( 'delivery_style' ),
			__( 'Couriers enabled', 'bulcommerce' )     => implode( ', ', array_map( static fn( $p ) => $p->name(), CourierProfiles::enabled() ) ) ?: '-',
		);

		// The key non-secret settings of each enabled courier, one line each: often the quickest way to
		// see a configuration that a courier refuses (payer, cash-on-delivery options, locker COD).
		foreach ( CourierProfiles::enabled() as $profile ) {
			/* translators: %s: courier name */
			$info[ sprintf( __( '%s settings', 'bulcommerce' ), $profile->name() ) ] = self::courier_settings( $profile );
		}

		$info[ __( 'Live prices refused', 'bulcommerce' ) ] = \BulCommerce\Shipping\QuoteFailures::summary();
		$info[ __( 'Payment methods', 'bulcommerce' ) ] = self::payment_methods();
		$info['WP-Cron']                                 = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? __( 'disabled (a server cron job must run it)', 'bulcommerce' ) : __( 'enabled', 'bulcommerce' );
		$info[ __( 'Related plugins', 'bulcommerce' ) ]  = self::related_plugins();
		return $info;
	}

	/** The active theme with its version, naming the parent when a child theme is in use. */
	private static function theme_info(): string {
		if ( ! function_exists( 'wp_get_theme' ) ) {
			return '-';
		}
		$theme = wp_get_theme();
		$name  = trim( $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' ) );
		$parent = $theme->parent();
		if ( $parent ) {
			/* translators: %s: the parent theme name and version */
			$name .= ' ' . sprintf( __( '(child of %s)', 'bulcommerce' ), trim( $parent->get( 'Name' ) . ' ' . $parent->get( 'Version' ) ) );
		}
		return '' !== $name ? $name : '-';
	}

	/** The enabled payment methods by their checkout titles; nothing secret. */
	private static function payment_methods(): string {
		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $g ) => 'yes' === $g->enabled ) : array();
		return implode( ', ', array_map( static fn( $g ) => wp_strip_all_tags( (string) $g->get_title() ), $gateways ) ) ?: '-';
	}

	/** A courier's non-secret key settings, plus when its localities and offices were last refreshed. */
	private static function courier_settings( \BulCommerce\Shipping\CourierProfile $profile ): string {
		$parts = array();
		foreach ( array( 'payer', 'cod_include_shipping', 'cod_at_lockers', 'cod_processing', 'return_payer', 'home_delivery' ) as $key ) {
			$value = $profile->get( $key );
			if ( '' !== $value ) {
				$parts[] = $key . '=' . $value;
			}
		}
		if ( ! $profile->uses_wc_address() ) {
			$places = $profile->nomenclature();
			if ( $places->loaded() ) {
				/* translators: %s: a date */
				$parts[] = sprintf( __( 'data %s', 'bulcommerce' ), gmdate( 'Y-m-d', $places->synced_at() ) );
			} else {
				$parts[] = __( 'data not loaded', 'bulcommerce' );
			}
		}
		return $parts ? implode( ', ', $parts ) : '-';
	}

	/** Active plugins that touch payment, delivery, the checkout, caching or optimisation - the usual sources of a conflict. */
	private static function related_plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$self     = plugin_basename( BULCOMMERCE_FILE );
		$keywords = array( 'stripe', 'paypal', 'mypos', 'borica', 'payment', 'checkout', 'cart', 'shipping', 'courier', 'speedy', 'econt', 'boxnow', 'box now', 'cash on delivery', 'cache', 'rocket', 'litespeed', 'autoptimize', 'cdn', 'optimiz', 'wpml', 'polylang' );
		$hits     = array();
		foreach ( array_unique( $active ) as $file ) {
			if ( $file === $self || 'woocommerce/woocommerce.php' === $file || ! isset( $all[ $file ] ) ) {
				continue; // our own plugin and WooCommerce core are already listed above.
			}
			$haystack = strtolower( $file . ' ' . ( $all[ $file ]['Name'] ?? '' ) );
			foreach ( $keywords as $keyword ) {
				if ( str_contains( $haystack, $keyword ) ) {
					$hits[] = trim( ( $all[ $file ]['Name'] ?? $file ) . ' ' . ( $all[ $file ]['Version'] ?? '' ) );
					break;
				}
			}
		}
		return $hits ? implode( ', ', $hits ) : '-';
	}

	public static function system_text(): string {
		$lines = array( 'BulCommerce - ' . home_url() );
		foreach ( self::system_info() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		return implode( "\n", $lines );
	}

	/**
	 * @return array<int,array{level:string,title:string,detail:string}> level ok|warn|error
	 */
	public static function diagnose(): array {
		$checks = array();
		$add    = static function ( string $level, string $title, string $detail = '' ) use ( &$checks ): void {
			$checks[] = compact( 'level', 'title', 'detail' );
		};

		$engine = Schema::engine_problem();
		$add( $engine ? 'error' : 'ok', __( 'Document tables', 'bulcommerce' ), $engine ?: __( 'The document tables are in place and transactional.', 'bulcommerce' ) );

		$memory = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );
		$add( $memory > 0 && $memory < 256 * MB_IN_BYTES ? 'warn' : 'ok', __( 'PHP memory', 'bulcommerce' ), sprintf( /* translators: %s: memory limit */ __( 'Limit %s. Loading courier localities needs at least 256 MB.', 'bulcommerce' ), (string) ini_get( 'memory_limit' ) ) );

		$currency = \BulCommerce\Store::currency(); // whichever shop this is: a FluentCart-only shop has no WooCommerce to ask.
		$add( in_array( $currency, array( 'EUR', 'BGN' ), true ) ? 'ok' : 'warn', __( 'Store currency', 'bulcommerce' ), 'EUR' === $currency ? __( 'Euro.', 'bulcommerce' ) : sprintf( /* translators: %s: currency */ __( 'The store sells in %s. Bulgarian invoices are in euro since 2026.', 'bulcommerce' ), $currency ) );

		// Whether the hourly check is late was all this asked, which meant that a check which was
		// never scheduled at all - no courier set to track, or none with its access entered -
		// reported that everything was in order. That is the one screen a shop owner opens when
		// parcels stop moving, and it was telling them to look elsewhere. Reported by a merchant
		// whose statuses never changed on either of his two shops.
		$cron_off = defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON;
		$next     = wp_next_scheduled( ShippingModule::STATUS_CRON );
		$late     = $next && $next < time() - HOUR_IN_SECONDS;
		$jobs     = __( 'Scheduled jobs', 'bulcommerce' );
		if ( ! $next && ShippingModule::any_courier_tracks() ) {
			// Wanted and not there: something took it away, or it was never put back after an
			// update. Saving a courier's settings schedules it again, and if it does not stay,
			// the site's scheduled work is not running at all.
			$add( 'error', $jobs, __( 'The hourly shipment status check is not scheduled, so a parcel keeps the status it had when its waybill was made until you refresh the order by hand. Open any courier and press Save; if the check does not appear here afterwards, WP-Cron is not running on this site and a server cron job is needed.', 'bulcommerce' ) );
		} elseif ( ! $next ) {
			$add( 'warn', $jobs, __( 'No courier is set to check shipment statuses every hour, so a parcel keeps the status it had when its waybill was made until you refresh the order by hand. The switch is "Check shipment statuses every hour", in each courier\'s settings.', 'bulcommerce' ) );
		} else {
			$add( $late ? 'warn' : 'ok', $jobs, $late ? __( 'The hourly shipment status check is more than an hour late: WP-Cron does not run. Set up a server cron job.', 'bulcommerce' ) : ( $cron_off ? __( 'WP-Cron is disabled in wp-config.php; make sure a server cron job runs wp-cron.php.', 'bulcommerce' ) : __( 'WP-Cron runs the status checks and courier data updates.', 'bulcommerce' ) ) );
		}

		$gateways = function_exists( 'WC' ) && WC()->payment_gateways() ? array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $g ) => 'yes' === $g->enabled ) : array();
		$add( $gateways ? 'ok' : 'error', __( 'Payment methods', 'bulcommerce' ), $gateways ? implode( ', ', array_map( static fn( $g ) => wp_strip_all_tags( (string) $g->get_title() ), $gateways ) ) : __( 'No payment method is enabled: buyers cannot place orders.', 'bulcommerce' ) );

		$seller = '' !== Settings::get( 'seller_name' ) && \BulCommerce\Company\EikValidator::is_valid( Settings::get( 'seller_eik' ) );
		$add( $seller ? 'ok' : 'warn', __( 'Seller details', 'bulcommerce' ), $seller ? Settings::get( 'seller_name' ) : __( 'Company name and a valid EIK are needed before documents are issued.', 'bulcommerce' ) );

		$profiles = CourierProfiles::enabled();
		if ( ! $profiles ) {
			$add( 'warn', __( 'Couriers', 'bulcommerce' ), __( 'No courier is enabled.', 'bulcommerce' ) );
		}
		foreach ( $profiles as $profile ) {
			/* translators: %s: courier */
			$title = sprintf( __( '%s connection', 'bulcommerce' ), $profile->name() );
			if ( ! $profile->has_credentials() ) {
				$add( 'error', $title, __( 'API access is not entered.', 'bulcommerce' ) );
				continue;
			}
			$started = microtime( true );
			try {
				$message = $profile->probe();
				$add( 'ok', $title, $message . ' · ' . sprintf( /* translators: %d: milliseconds */ __( '%d ms', 'bulcommerce' ), (int) round( ( microtime( true ) - $started ) * 1000 ) ) );
			} catch ( CourierError $e ) {
				$add( 'error', $title, $e->getMessage() );
			}
			if ( ! $profile->uses_wc_address() ) {
				$places = $profile->nomenclature();
				$fatal  = $places->last_fatal();
				/* translators: %s: courier */
				$data_title = sprintf( __( '%s localities and offices', 'bulcommerce' ), $profile->name() );
				if ( $fatal ) {
					$add( 'error', $data_title, $fatal['message'] );
				} elseif ( ! $places->loaded() ) {
					$add( 'warn', $data_title, __( 'Not loaded yet: open the courier settings and load them.', 'bulcommerce' ) );
				} else {
					$add( $places->synced_at() < time() - 14 * DAY_IN_SECONDS ? 'warn' : 'ok', $data_title, $profile->data_summary() );
				}
			}
		}
		return $checks;
	}

	/** Diagnostic report as a text file (no passwords or keys). */
	public function report(): void {
		AdminApp::guard();
		check_admin_referer( 'bulcom_diagnostic_report' );
		$lines = array( self::system_text(), '' );
		foreach ( self::diagnose() as $check ) {
			$lines[] = strtoupper( $check['level'] ) . ' - ' . $check['title'] . ': ' . $check['detail'];
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="bulcommerce-diagnostics-' . gmdate( 'Y-m-d' ) . '.txt"' );
		echo implode( "\n", $lines ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text download.
		exit;
	}

	/**
	 * The deliveries a courier would not price, in the courier's own words.
	 *
	 * The checkout keeps such a delivery on offer with no price rather than taking it away, which is
	 * right for the buyer and says nothing to the merchant. This is where it is said: which method,
	 * what the courier answered, when, and how long it has been going on.
	 */
	private static function render_quote_failures(): void {
		$failures = \BulCommerce\Shipping\QuoteFailures::recent();
		if ( ! $failures ) {
			return;
		}
		?>
		<section class="bulcom-card">
			<h2><?php esc_html_e( 'Deliveries without a price', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted" style="margin-bottom:12px">
				<?php esc_html_e( 'The courier was asked for a price and refused. The delivery is still offered at the checkout - with "not calculated yet" where the price would be, or the price table when it has a tier for the parcel - so these orders are not lost; the courier prices them on the waybill. This is what it answered:', 'bulcommerce' ); ?>
			</p>
			<?php foreach ( $failures as $row ) : ?>
				<div class="bulcom-check bulcom-check--warn">
					<span class="bulcom-check__mark" aria-hidden="true"><?php echo Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
					<div>
						<strong><?php echo esc_html( $row['title'] ); ?></strong>
						<span>
							<?php echo esc_html( $row['message'] ); ?>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: date and time of the last refusal, 2: the date it started */
									__( 'Last on %1$s, since %2$s.', 'bulcommerce' ),
									wp_date( 'd.m.Y H:i', (int) $row['time'] ),
									wp_date( 'd.m.Y', (int) $row['since'] )
								)
							);
							?>
						</span>
					</div>
				</div>
			<?php endforeach; ?>
			<p class="bulcom-muted" style="margin-top:12px">
				<?php esc_html_e( 'A method that prices again drops off this list by itself.', 'bulcommerce' ); ?>
			</p>
		</section>
		<?php
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$run = isset( $_GET['diagnose'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['diagnose'] ) ), 'bulcom_diagnose' );
		AdminApp::open( self::SLUG );
		$setup  = ( new DashboardData() )->setup();
		$checks = array(
			'seller'    => array( __( 'Seller details and a valid EIK', 'bulcommerce' ), SettingsPage::section_url( 'company' ) ),
			'vat'       => array( __( 'VAT number (if VAT-registered)', 'bulcommerce' ), SettingsPage::section_url( 'company' ) ),
			'documents' => array( __( 'Documents issued automatically', 'bulcommerce' ), SettingsPage::section_url( 'documents' ) ),
			'couriers'  => array( __( 'At least one courier enabled', 'bulcommerce' ), AdminApp::url( \BulCommerce\Shipping\Admin\CourierSettingsPage::SLUG ) ),
			'nra'       => array( __( 'NRA e-shop number (for the audit file)', 'bulcommerce' ), AdminApp::url( NraAuditPage::SLUG ) ),
		);
		$ready  = count( array_filter( $setup ) );
		?>
		<section class="bulcom-card" style="margin-top:0">
			<h2><?php esc_html_e( 'Setup', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted" style="margin:-6px 0 10px">
				<?php
				echo esc_html(
					count( $setup ) === $ready
						? __( 'Everything the plugin needs to work is in place.', 'bulcommerce' )
						: sprintf(
							/* translators: 1: how many are done, 2: how many there are */
							__( '%1$d of %2$d done. Each line opens the screen it is set on.', 'bulcommerce' ),
							$ready,
							count( $setup )
						)
				);
				?>
			</p>
			<?php foreach ( $setup as $key => $done ) : ?>
				<div class="bulcom-check<?php echo $done ? '' : ' bulcom-check--warn'; ?>">
					<span class="bulcom-check__mark"><?php echo Icon::svg( $done ? 'check' : 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
					<div><strong><a href="<?php echo esc_url( $checks[ $key ][1] ); ?>"><?php echo esc_html( $checks[ $key ][0] ); ?></a></strong></div>
				</div>
			<?php endforeach; ?>
		</section>

		<div class="bulcom-grid bulcom-grid--kpi">
			<section class="bulcom-card bulcom-help-card">
				<span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'wand', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<h2><?php esc_html_e( 'Setup wizard', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Couriers, delivery methods for Bulgaria, API access and the look of the checkout - step by step.', 'bulcommerce' ); ?></p>
				<a href="<?php echo esc_url( AdminApp::url( SetupWizard::SLUG ) ); ?>"><?php esc_html_e( 'Open the wizard', 'bulcommerce' ); ?> →</a>
			</section>
			<section class="bulcom-card bulcom-help-card">
				<span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'activity', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<h2><?php esc_html_e( 'Diagnostics', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Checks the courier connections, their local data, scheduled jobs and the server settings.', 'bulcommerce' ); ?></p>
				<a href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'diagnose' => wp_create_nonce( 'bulcom_diagnose' ) ) ) . '#diagnostics' ); ?>"><?php esc_html_e( 'Run the check', 'bulcommerce' ); ?> →</a>
			</section>
			<section class="bulcom-card bulcom-help-card">
				<span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'doc', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<h2><?php esc_html_e( 'Documents and reports', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Numbering, the document archive, the NRA audit file and the Microinvest export.', 'bulcommerce' ); ?></p>
				<a href="<?php echo esc_url( SettingsPage::section_url( 'documents' ) ); ?>"><?php esc_html_e( 'Open', 'bulcommerce' ); ?> →</a>
			</section>
			<section class="bulcom-card bulcom-help-card">
				<span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'swap', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<h2><?php esc_html_e( 'Import / Export', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Transfer the complete configuration: settings, courier credentials and options, cash on delivery and the delivery methods in the shipping zones. As a JSON file.', 'bulcommerce' ); ?></p>
				<a href="<?php echo esc_url( AddonsPage::settings_url( 'import_export' ) ); ?>"><?php esc_html_e( 'Open', 'bulcommerce' ); ?> →</a>
			</section>
			<section class="bulcom-card bulcom-help-card">
				<span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'phone', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
				<h2><?php esc_html_e( 'Support request', 'bulcommerce' ); ?></h2>
				<p><?php esc_html_e( 'Write to wpsupporting, the makers of BulCommerce, and attach the diagnostic report: it lists versions, settings and check results, without passwords or keys.', 'bulcommerce' ); ?></p>
				<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_diagnostic_report' ), 'bulcom_diagnostic_report' ) ); ?>"><?php esc_html_e( 'Download the report', 'bulcommerce' ); ?> →</a>
				<a href="<?php echo esc_url( \BulCommerce\Support\Links::CONTACT ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Contact support', 'bulcommerce' ); ?> →</a>
				<a href="<?php echo esc_url( 'mailto:' . \BulCommerce\Support\Links::EMAIL ); ?>"><?php echo esc_html( \BulCommerce\Support\Links::EMAIL ); ?> →</a>
			</section>
		</div>

		<?php self::render_quote_failures(); ?>

		<div class="bulcom-grid bulcom-grid--2">
			<section class="bulcom-card" id="diagnostics">
				<h2><?php esc_html_e( 'Diagnostics', 'bulcommerce' ); ?></h2>
				<?php if ( ! $run ) : ?>
					<p class="bulcom-muted" style="margin-bottom:12px"><?php esc_html_e( 'The check contacts each enabled courier once; it takes a few seconds.', 'bulcommerce' ); ?></p>
					<a class="bulcom-btn" href="<?php echo esc_url( AdminApp::url( self::SLUG, array( 'diagnose' => wp_create_nonce( 'bulcom_diagnose' ) ) ) . '#diagnostics' ); ?>"><?php esc_html_e( 'Run the check', 'bulcommerce' ); ?></a>
				<?php else : ?>
					<?php foreach ( self::diagnose() as $check ) : ?>
						<div class="bulcom-check<?php echo 'ok' === $check['level'] ? '' : ' bulcom-check--' . esc_attr( $check['level'] ); ?>">
							<span class="bulcom-check__mark" aria-hidden="true"><?php echo Icon::svg( 'ok' === $check['level'] ? 'check' : ( 'warn' === $check['level'] ? 'alert' : 'x' ), 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<div><strong><?php echo esc_html( $check['title'] ); ?></strong><span><?php echo esc_html( $check['detail'] ); ?></span></div>
						</div>
					<?php endforeach; ?>
				<?php endif; ?>
			</section>
			<section class="bulcom-card">
				<h2><?php esc_html_e( 'System information', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted" style="margin-bottom:12px"><?php esc_html_e( 'Having a problem? Please send us this information with your question - it helps us assist you faster. It holds no passwords or keys.', 'bulcommerce' ); ?></p>
				<textarea readonly hidden data-bulcom-copy-source="system"><?php echo esc_textarea( self::system_text() ); ?></textarea>
				<p style="display:flex;gap:8px;flex-wrap:wrap;margin:0 0 14px">
					<button type="button" class="bulcom-btn" data-bulcom-copy="system"><?php echo Icon::svg( 'copy', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'Copy for support', 'bulcommerce' ); ?></button>
					<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_diagnostic_report' ), 'bulcom_diagnostic_report' ) ); ?>"><?php esc_html_e( 'Download diagnostic report', 'bulcommerce' ); ?></a>
				</p>
				<details class="bulcom-details">
					<summary><?php esc_html_e( 'Show the details', 'bulcommerce' ); ?></summary>
					<dl class="bulcom-kv" style="margin-top:12px">
						<?php foreach ( self::system_info() as $label => $value ) : ?>
							<dt><?php echo esc_html( $label ); ?></dt><dd><?php echo esc_html( $value ); ?></dd>
						<?php endforeach; ?>
					</dl>
				</details>
			</section>
		</div>

		<?php
		printf(
			'<p class="bulcom-muted" style="margin:14px 0 0">%1$s <a href="%2$s">%3$s</a></p>',
			esc_html__( 'What the Electronic Commerce Act and the Consumer Protection Act ask of an online shop, and what is missing here, has a screen of its own.', 'bulcommerce' ),
			esc_url( \BulCommerce\Admin\AddonsPage::settings_url( 'law' ) ),
			esc_html__( 'What the law asks of an online shop', 'bulcommerce' )
		);
		?>
		<?php
		AdminApp::close();
	}
}
