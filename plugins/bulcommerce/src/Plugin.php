<?php
/**
 * Bootstraps the plugin once WooCommerce is available.
 *
 * @package BulCommerce
 */

namespace BulCommerce;

final class Plugin {

	public static function boot(): void {
		// The plugin's language can differ from the site's (Settings → Plugin language).
		$language = Settings::language();
		if ( '' !== $language ) {
			add_filter( 'plugin_locale', static fn( $locale, $domain = '' ) => 'bulcommerce' === $domain ? $language : $locale, 10, 2 );
			if ( 'en_US' === $language ) {
				add_filter( 'load_translation_file', static fn( $file, $domain = '' ) => 'bulcommerce' === $domain ? '' : $file, 10, 2 );
				add_filter( 'load_textdomain_mofile', static fn( $file, $domain = '' ) => 'bulcommerce' === $domain ? '' : $file, 10, 2 );
			}
		}
		// The bundled Bulgarian translation. On a Bulgarian site WordPress 6.5+ finds and loads the
		// plugin's own languages/bulcommerce-bg_BG file by itself, on the first string of the request, so a
		// request that prints none never parses the ~400 KB file. It is force-loaded only where that
		// just-in-time path cannot work: when the plugin is made to speak a language the site itself does
		// not, and when WordPress switches language (an e-mail to a customer in the site's language — the
		// switch unloads it and would then look only in wp-content/languages).
		add_action( 'init', array( self::class, 'maybe_load_translation' ), 0 );
		add_action( 'change_locale', array( self::class, 'load_translation' ) );
		// It ships as a PHP translation file only, whatever format a site prefers for others.
		add_filter( 'translation_file_format', static fn( $format, $domain = '' ) => 'bulcommerce' === $domain ? 'php' : $format, 10, 2 );

		// A shop to serve: WooCommerce, FluentCart, or both. Without either there is nothing to invoice
		// and nothing to ship, and the plugin says so rather than registering itself against a shop that
		// is not there.
		if ( ! Store::any() ) {
			add_action(
				'admin_notices',
				static function () {
					if ( current_user_can( 'activate_plugins' ) ) {
						echo '<div class="notice notice-error"><p>' . esc_html__( 'BulCommerce needs WooCommerce or FluentCart to be installed and active.', 'bulcommerce' ) . '</p></div>';
					}
				}
			);
			return;
		}

		// Every screen of this plugin asks for "manage_woocommerce", which is WooCommerce's own capability:
		// it adds it to the administrator and the shop manager when it is installed. On a shop that has
		// never had WooCommerce nobody holds it, and the whole plugin would be invisible to its own
		// owner. So while there is no WooCommerce, whoever may manage the site may manage this plugin.
		// With WooCommerce present nothing is granted and its own roles decide, exactly as before.
		if ( ! Store::has_woo() ) {
			add_filter(
				'user_has_cap',
				static function ( $caps ) {
					if ( is_array( $caps ) && ! empty( $caps['manage_options'] ) ) {
						$caps['manage_woocommerce'] = true;
					}
					return $caps;
				}
			);
			// And the people the shop's owner has appointed in FluentCart itself: its manager runs the
			// store, its worker sends the parcels. Neither holds a WordPress shop capability, so without
			// this the staff hired to do the shipping cannot even see this plugin. See Staff.
			if ( Store::has_fluent() ) {
				FluentCart\Staff::register();
			}
		}

		// The upgrade itself is 26 KB of table definitions and migrations, and on all but one request
		// after an update there is nothing for it to do. Asked here through the two-line version check,
		// so that file is read on the request that actually upgrades.
		if ( ! Install\SchemaVersion::current() ) {
			Install\Schema::maybe_upgrade();
		}
		add_action( 'admin_init', array( self::class, 'resume_jobs' ) ); // after a deactivation
		add_action( 'admin_notices', array( self::class, 'missing_extensions_notice' ) );
		Install\NumberingCheck::register();

		Support\Alerts::register();
		// By name, not built: the risk check answers a checkout, an order screen and a waybill, so it is
		// read when one of those happens rather than on every page of the shop.
		Risk\RiskCheckHooks::register();
		Risk\RiskCheckHooks::register_own();
		// The Viewer stays registered whatever the documents switch says: it is what opens a document, and
		// the ones issued before it was turned off must still open. Automation registers either way too
		// and decides for itself — it has one duty that is not about issuing (see its register()).
		( new Documents\Automation() )->register();
		// The switch that lets a shop try everything out without spending a document number. Registered
		// whatever the documents switch says, like the Viewer above: it is what explains an order with no
		// document on it, and the warning that demo mode is still on must not depend on another setting.
		( new Documents\DemoMode() )->register();
		( new Vat\DigitalServices() )->register();
		( new Vat\EuVatRegime() )->register();
		( new Vat\EuDistanceThreshold() )->register();
		( new Documents\Viewer() )->register();
		if ( Settings::documents_enabled() ) {
			( new Documents\EmailAttachments() )->register();
		}
		Fiscal\FiscalModuleHooks::register();
		Fiscal\FiscalModuleHooks::register_own();
		( new Accounting\AccountantDigest() )->register();
		( new Accounting\DocumentCopies() )->register();
		( new Checkout\ClassicCompanyFields() )->register();
		if ( Settings::documents_enabled() ) {
			( new Company\CompanyLookupController() )->register(); // the EIK lookup behind the invoice fields
		}
		( new Checkout\BlocksCompanyFields() )->register();
		Checkout\CheckoutFormHooks::register();
		// Nothing to deliver, nothing to ask: only when the shop has turned that on.
		if ( Checkout\NoDeliveryAddress::enabled() ) {
			Checkout\NoDeliveryAddress::register();
		}
		Checkout\CheckoutFormHooks::register_own();
		( new Checkout\BlockBulgarian() )->register();
		( new Checkout\CartDelivery() )->register();
		// The free-delivery threshold is read from every shipping zone, so it is kept and forgotten
		// when the shop changes its shipping. Registered for the admin too: that is where it changes.
		Checkout\FreeShipping::register();
		( new Checkout\CartDrawer() )->register();
		// The class name, not an instance: naming a class in a hook does not load its file, so the side
		// cart's REST controller is read when a REST request arrives rather than on every page view.
		add_action( 'rest_api_init', array( Checkout\CartSuggestions::class, 'add_routes' ) );
		( new Checkout\MinimumOrder() )->register();
		Shipping\Tracking\TrackingPage::register();
		( new Shipping\Tracking\TrackingMail() )->register();
		Orders\Withdrawal\WithdrawalPage::register();
		( new Stripe\StripeModule() )->register();

		// The paid edition, only when this build ships pro/. Registered BEFORE the shipping module on
		// purpose: it adds the paid couriers to the registry (euShipments) through
		// bulcommerce_courier_profiles, and ShippingModule::register() reads the courier registry (the
		// enabled couriers' auto-create status) at register time and caches it. Were Pro to load after,
		// that cache would freeze without euShipments and constructing its shipping method later (e.g. on
		// WooCommerce → Settings → Shipping) would fatally fail with "Unknown courier". Explicit here —
		// not a side effect of another module — so the boot sequence shows that Pro loads and when.
		if ( Edition::is_pro() ) {
			Pro\ProModule::register();
		}

		Shipping\ShippingModule::register();

		// FluentCart beside WooCommerce: its own couriers, its own checkout, out of the same courier
		// accounts and the same towns and offices. It registers itself only when FluentCart is really
		// there, and nothing outside its folder knows it exists.
		//
		// After the shipping module, and so after Pro, for the same reason Pro goes before it: FluentCart
		// has already said it is loaded by the time this runs, so this hands it the couriers on the spot -
		// and reading the courier registry is what freezes it. Done any earlier, it would freeze without
		// the paid couriers in it, and a shop with FluentCart and a euShipments method in a zone would
		// then meet a fatal "Unknown courier" on its WooCommerce checkout.
		( new FluentCart\Module() )->register();
		// A courier method added to a zone joins the cash-on-delivery whitelist on its own. Registered
		// here, not behind the admin-screen gate below: the zone editor saves through AJAX or REST.
		Checkout\CodGateway::watch();
		Account\FreeLicense::register();
		// Guard decides at register time whether it is on, and that needs the network key — which the paid
		// edition (above) and the free account (just above) answer through a filter. Registered after both,
		// so the key is there to read; earlier, Guard found no key and never hooked the checkout.
		Guard\GuardHooks::register();
		Guard\GuardHooks::register_own();
		( new Admin\SettingsBackup() )->register();
		// Outside the admin check on purpose: the toolbar is on the front of the shop too, which is where a
		// merchant looking at their own checkout wants the settings for it.
		( new Admin\AdminBar() )->register();

		if ( is_admin() ) {
			// Not every admin request renders a plugin screen. admin-ajax.php fires only admin_init and
			// wp_ajax_{action}; admin-post.php only admin_init and admin_post_{action}; neither fires
			// admin_menu or the screen hooks. So register in three tiers by what the request can reach.
			// A mis-detected request type can only over-register a few screen controllers, never drop a
			// handler — the handlers are in the first two tiers, not behind the screen check. $pagenow is
			// set in wp-includes/vars.php, loaded before plugins_loaded, so it is reliable here.
			$ajax   = wp_doing_ajax();
			$screen = ! $ajax && 'admin-post.php' !== ( $GLOBALS['pagenow'] ?? '' );

			// Reached on AJAX: the two screens with wp_ajax handlers and the product field whose variation
			// save is itself an AJAX call. Cheap and harmless to keep on the other request types too.
			( new Stripe\Admin\StripeSettingsPage() )->register(); // wp_ajax_bulcom_stripe_test / _reveal
			( new Admin\CustomerInsight() )->register();           // wp_ajax_bulcom_customer_orders
			( new Admin\ProductVatField() )->register();           // woocommerce_save_product_variation (AJAX)
			( new Documents\DocumentPreview() )->register();       // wp_ajax_bulcom_document_preview

			// Carry an admin_post_{action} handler or an admin_init duty: needed on admin-post.php and on a
			// real admin page, never on AJAX.
			if ( ! $ajax ) {
				( new Admin\AdminApp() )->register();
				( new Admin\SettingsPage() )->register();
				( new Admin\CodPage() )->register();
				( new Checkout\CodGateway() )->register();
				( new Admin\CheckoutDesignPage() )->register();
				( new Admin\CheckoutTemplatesPage() )->register();
				( new Admin\AddonsPage() )->register();
				( new Admin\ImportExport() )->register();
				( new Admin\PluginImport() )->register();
				( new Admin\DataTransfer() )->register();
				( new Shipping\Admin\CourierWizard() )->register();
				( new Admin\HelpPage() )->register();
				( new Admin\NraAuditPage() )->register();
				// The fiscal receipts of FluentCart sales, on a screen of ours: its order screen takes no
				// box from a plugin, and without one there is no way to print from the shop's own computer.
				if ( FluentCart\Admin\ReceiptsPage::available() ) {
					( new FluentCart\Admin\ReceiptsPage() )->register();
				}
				( new Accounting\MicroinvestPage() )->register();
				( new Accounting\ArchivePage() )->register();
				( new Admin\DashboardPage() )->register();
				( new Admin\SetupWizard() )->register();
				( new Admin\OrderPanel() )->register();
			}

			// Only a real admin page renders these: the price-table field, the About and upgrade screens
			// and the plugins-list links. Nothing here fires on admin-ajax.php or admin-post.php.
			if ( $screen ) {
				( new Shipping\Admin\PriceTableField() )->register();
				// Said where a product is made virtual or downloadable, which is where the question of
				// asking for an address arises - whatever the setting currently says.
				Checkout\NoDeliveryAddress::register_product_hint();
				( new Admin\AboutPage() )->register();
				( new Admin\ProPage() )->register();
				add_filter( 'plugin_action_links_' . plugin_basename( BULCOMMERCE_FILE ), array( self::class, 'action_links' ) );
				add_filter( 'plugin_row_meta', array( Support\Links::class, 'row_meta' ), 10, 2 );
			}
		}
	}

	/**
	 * The PHP extensions the documents need: mbstring (text in the PDFs and exports), zlib (compressed PDF
	 * streams) and dom (the NRA audit file). Without one, a PDF or the audit file fails with a fatal error
	 * deep in a cron job or an e-mail — said here instead, where the admin can act on it.
	 */
	public static function missing_extensions_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$missing = array();
		if ( ! function_exists( 'mb_strtolower' ) || ! function_exists( 'mb_convert_encoding' ) ) {
			$missing[] = 'mbstring';
		}
		if ( ! function_exists( 'gzcompress' ) ) {
			$missing[] = 'zlib';
		}
		if ( ! class_exists( '\DOMDocument' ) ) {
			$missing[] = 'dom';
		}
		if ( ! $missing ) {
			return;
		}
		/* translators: %s: comma-separated list of PHP extensions */
		echo '<div class="notice notice-error"><p>' . esc_html( sprintf( __( 'BulCommerce needs the PHP extensions %s, which this server does not have: invoices, PDFs, exports or the NRA audit file will fail until they are installed. Ask your host to enable them.', 'bulcommerce' ), implode( ', ', $missing ) ) ) . '</p></div>';
	}

	/**
	 * Force-load the bundled translation only when WordPress's own just-in-time loader cannot: the plugin
	 * is set to a language the site is not running in (the just-in-time loader looks the file up under the
	 * site's own locale, so a forced language would never find it). Otherwise do nothing and let WordPress
	 * load the file on the first string.
	 */
	public static function maybe_load_translation(): void {
		// Point WordPress's just-in-time loader at the bundled file so it finds it on the first string,
		// whatever the WordPress version's auto-detection does — without parsing the ~400 KB file now.
		$registry = $GLOBALS['wp_textdomain_registry'] ?? null;
		if ( is_object( $registry ) && method_exists( $registry, 'set_custom_path' ) ) {
			$registry->set_custom_path( 'bulcommerce', BULCOMMERCE_DIR . 'languages' );
		}
		$wanted = Settings::language();
		// Forced to a different language than the site: compare the two-letter language, not the region.
		if ( '' !== $wanted && ! str_starts_with( determine_locale(), substr( $wanted, 0, 2 ) ) ) {
			self::load_translation();
		}
	}

	/** The plugin's own Bulgarian translation, when the plugin is to speak Bulgarian. */
	/** @param string $switched_to the language WordPress switched to (change_locale), if it did */
	public static function load_translation( $switched_to = '' ): void {
		$running = is_string( $switched_to ) && '' !== $switched_to ? $switched_to : determine_locale();
		$wanted  = Settings::language() ?: $running;
		if ( ! str_starts_with( $wanted, 'bg' ) ) {
			return; // English is the language the plugin is written in
		}
		// A translation the shop customised — Loco Translate saves the plugin's Bulgarian as
		// bulcommerce-bg_BG.* in wp-content/languages/plugins — takes over the bundled one. Only a
		// compiled file is loadable (.mo, or the fast .l10n.php WordPress 6.5+ derives from the .mo
		// path); a .po is source only. If none loads, the plugin's own Bulgarian is used.
		$custom = WP_LANG_DIR . '/plugins/bulcommerce-bg_BG.mo';
		$loaded = false;
		if ( is_readable( $custom ) || is_readable( WP_LANG_DIR . '/plugins/bulcommerce-bg_BG.l10n.php' ) ) {
			// Loaded under the locale WordPress runs in, not under bg_BG: WordPress keeps translations
			// per locale and looks them up under its own, so on an English site (plugin forced to
			// Bulgarian) a translation loaded as bg_BG would never be found.
			$loaded = load_textdomain( 'bulcommerce', $custom, $running );
		}
		if ( ! $loaded ) {
			load_textdomain( 'bulcommerce', BULCOMMERCE_DIR . 'languages/bulcommerce-bg_BG.mo', $running );
		}
	}

	/** Scheduled jobs stop with the plugin; they are scheduled again when it runs. */
	/** @param bool $network_wide deactivated for the whole network: every site's jobs are set aside */
	public static function deactivate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() && function_exists( 'get_sites' ) ) {
			foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate_site();
				restore_current_blog();
			}
			return;
		}
		self::deactivate_site();
	}

	private static function deactivate_site(): void {
		Shipping\ShippingModule::unschedule();
		// wp_unschedule_hook(): every event of the hook, also those scheduled with arguments
		// (wp_clear_scheduled_hook() without them leaves those).
		foreach ( array( Accounting\AccountantDigest::CRON, Guard\GuardReporter::SCAN_HOOK, 'bulcom_pro_license_check', 'bulcom_pro_license_check_now', 'bulcom_borica_reconcile', 'bulcom_dsk_reconcile', 'bulcom_export_cron', Vat\EuDistanceThreshold::RECHECK_HOOK ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		$paused = array();
		foreach ( array( 'bulcom_fiscal_auto_print', Accounting\DocumentCopies::HOOK, Shipping\ShippingModule::CREATE_HOOK, Risk\RiskCheck::REPORT_HOOK ) as $hook ) {
			// Queued work has no listener while the plugin is off: it would be run and marked done.
			// It is kept aside and queued again when the plugin runs (a paid order still gets its receipt).
			if ( function_exists( 'as_get_scheduled_actions' ) ) {
				foreach ( (array) as_get_scheduled_actions( array( 'hook' => $hook, 'status' => 'pending', 'per_page' => 500 ) ) as $action ) {
					if ( is_object( $action ) && method_exists( $action, 'get_args' ) ) {
						$paused[] = array( $hook, (array) $action->get_args() );
					}
				}
			}
			wp_unschedule_hook( $hook );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( $hook );
			}
		}
		if ( $paused ) {
			// Added to what an earlier deactivation set aside and nobody resumed yet.
			$earlier = get_option( self::PAUSED_JOBS );
			$all     = array_merge( is_array( $earlier ) ? $earlier : array(), $paused );
			update_option( self::PAUSED_JOBS, array_values( array_unique( $all, SORT_REGULAR ) ), false );
		}
	}

	/** Work queued before the plugin was deactivated. */
	public const PAUSED_JOBS = 'bulcom_paused_jobs';

	/** Queues again what deactivation set aside. */
	public static function resume_jobs(): void {
		$paused = get_option( self::PAUSED_JOBS );
		if ( ! is_array( $paused ) || ! function_exists( 'as_enqueue_async_action' ) ) {
			return;
		}
		delete_option( self::PAUSED_JOBS );
		foreach ( $paused as $job ) {
			if ( is_array( $job ) && isset( $job[0], $job[1] ) && is_string( $job[0] ) && str_starts_with( $job[0], 'bulcom' ) ) {
				as_enqueue_async_action( $job[0], (array) $job[1], 'bulcommerce' );
			}
		}
	}

	public static function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . Admin\SettingsPage::SLUG ) ) . '">' . esc_html__( 'Settings', 'bulcommerce' ) . '</a>' );
		return $links;
	}
}
