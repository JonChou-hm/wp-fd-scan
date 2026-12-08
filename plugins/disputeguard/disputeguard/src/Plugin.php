<?php
/**
 * Plugin bootstrap and service wiring.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce;

use DisputeGuard\WooCommerce\Admin\Notices;
use DisputeGuard\WooCommerce\Admin\OrderMetabox;
use DisputeGuard\WooCommerce\Admin\SettingsPage;
use DisputeGuard\WooCommerce\Api\Client;
use DisputeGuard\WooCommerce\Collect\ActivityTracker;
use DisputeGuard\WooCommerce\Collect\CheckoutSignals;
use DisputeGuard\WooCommerce\Collect\LoginHistory;
use DisputeGuard\WooCommerce\Connect\ConnectController;
use DisputeGuard\WooCommerce\Events\EventQueue;
use DisputeGuard\WooCommerce\Evidence\DownloadHistory;
use DisputeGuard\WooCommerce\Evidence\EvidenceBuilder;
use DisputeGuard\WooCommerce\Evidence\EvidenceController;
use DisputeGuard\WooCommerce\Evidence\OrderLocator;
use DisputeGuard\WooCommerce\Mapping\OrderMapper;
use DisputeGuard\WooCommerce\Mapping\PaymentDetector;
use DisputeGuard\WooCommerce\Mapping\ShipmentTracking;
use DisputeGuard\WooCommerce\Privacy\Privacy;
use DisputeGuard\WooCommerce\Support\InstallSource;
use DisputeGuard\WooCommerce\Support\PolicyPages;
use DisputeGuard\WooCommerce\Sync\Backfill;
use DisputeGuard\WooCommerce\Sync\OrderSync;
use DisputeGuard\WooCommerce\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Main plugin class.
 */
final class Plugin {

	const MIN_WC_VERSION = '8.0';

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	public $settings;

	/**
	 * Logger.
	 *
	 * @var Logger
	 */
	public $logger;

	/**
	 * API client.
	 *
	 * @var Client
	 */
	public $client;

	/**
	 * Queue.
	 *
	 * @var Queue
	 */
	public $queue;

	/**
	 * Event queue.
	 *
	 * @var EventQueue
	 */
	public $events;

	/**
	 * Order mapper.
	 *
	 * @var OrderMapper
	 */
	public $mapper;

	/**
	 * Order sync.
	 *
	 * @var OrderSync
	 */
	public $order_sync;

	/**
	 * Backfill.
	 *
	 * @var Backfill
	 */
	public $backfill;

	/**
	 * Connect controller.
	 *
	 * @var ConnectController
	 */
	public $connect;

	/**
	 * Evidence builder.
	 *
	 * @var EvidenceBuilder
	 */
	public $evidence;

	/**
	 * Singleton accessor.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * plugins_loaded: boot when WooCommerce is available.
	 */
	public static function boot(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! defined( 'WC_VERSION' ) || version_compare( WC_VERSION, self::MIN_WC_VERSION, '<' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'woocommerce_missing_notice' ) );
			return;
		}
		self::instance()->init();
	}

	/**
	 * Admin notice when WooCommerce is missing or too old.
	 */
	public static function woocommerce_missing_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-error"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: %s: minimum WooCommerce version. */
					__( 'DisputeGuard for WooCommerce requires WooCommerce %s or newer to be installed and active. DisputeGuard is inactive until then.', 'disputeguard' ),
					self::MIN_WC_VERSION
				)
			)
		);
	}

	/**
	 * Build services and register hooks.
	 */
	private function init(): void {
		$this->settings = new Settings();
		$this->logger   = new Logger();
		$this->client   = new Client( $this->settings, $this->logger );
		$this->queue    = new Queue();
		$this->events   = new EventQueue( $this->settings, $this->client, $this->logger, $this->queue );

		$payments       = new PaymentDetector();
		$tracking       = new ShipmentTracking();
		$policies       = new PolicyPages();
		$this->mapper   = new OrderMapper( $payments, $tracking );
		$logins         = new LoginHistory( $this->settings, $this->events );
		$locator        = new OrderLocator();
		$notices        = new Notices();
		$this->evidence = new EvidenceBuilder( $this->mapper, $payments, $tracking, $logins, new DownloadHistory(), $policies, $this->settings );

		$this->order_sync = new OrderSync( $this->settings, $this->client, $this->mapper, $this->queue, $this->logger );
		$this->backfill   = new Backfill( $this->settings, $this->client, $this->mapper, $this->queue, $this->logger );
		$this->connect    = new ConnectController( $this->settings, $this->client, $notices, $this->queue, $this->logger );

		$this->events->register();
		$this->order_sync->register();
		$this->backfill->register();
		$this->connect->register();
		$locator->register();
		$logins->register();
		( new CheckoutSignals( $this->settings, $this->events, $policies ) )->register();
		( new ActivityTracker( $this->settings, $this->events, $tracking, $this->order_sync ) )->register();
		( new EvidenceController( $this->settings, $locator, $this->evidence, $this->client, $this->queue, $this->logger ) )->register();
		( new Privacy( $logins ) )->register();

		if ( is_admin() ) {
			( new SettingsPage( $this->settings, $this->connect, $this->backfill, $this->logger, $notices ) )->register();
			( new OrderMetabox( $this->settings, $this->client, $this->order_sync, $notices ) )->register();
			add_action(
				'admin_notices',
				static function () use ( $notices ) {
					if ( current_user_can( Config::CAPABILITY ) ) {
						$notices->render();
					}
				}
			);
		}

		add_action( 'admin_init', array( $this, 'maybe_upgrade' ) );

		/**
		 * Fires after DisputeGuard for WooCommerce has booted.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'disputeguard_loaded', $this );
	}

	/**
	 * After an update, re-send plugin/platform versions and the callback URL.
	 */
	public function maybe_upgrade(): void {
		$stored = (string) get_option( Settings::OPTION_DB_VERSION, '' );
		if ( Config::version() === $stored ) {
			return;
		}
		update_option( Settings::OPTION_DB_VERSION, Config::version() );

		if ( $this->settings->is_connected() ) {
			$this->queue->enqueue( ConnectController::REGISTER_HOOK );
		}
	}

	/**
	 * Activation: seed defaults and note where the store found the plugin.
	 */
	public static function activate(): void {
		add_option( Settings::OPTION_SETTINGS, Settings::defaults() );
		InstallSource::record();
	}

	/**
	 * Deactivation: stop background jobs.
	 */
	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( '', array(), Config::AS_GROUP );
		}
		delete_transient( ConnectController::STATUS_CACHE );

		// Jobs are gone, so a running backfill can never finish; mark it cancelled.
		$state = get_option( Backfill::OPTION );
		if ( is_array( $state ) && isset( $state['status'] ) && 'running' === $state['status'] ) {
			$state['status']      = 'cancelled';
			$state['finished_at'] = time();
			update_option( Backfill::OPTION, $state, false );
		}
	}
}
