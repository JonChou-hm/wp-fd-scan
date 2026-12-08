<?php
/**
 * Main plugin / service container.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector;

use Webkul\SalesforceConnector\Accounts\Account_Repository;
use Webkul\SalesforceConnector\Accounts\OAuth;
use Webkul\SalesforceConnector\Accounts\Token_Manager;
use Webkul\SalesforceConnector\Api\Client;
use Webkul\SalesforceConnector\Core\Crypto;
use Webkul\SalesforceConnector\Core\Extension_Registry;
use Webkul\SalesforceConnector\Core\Feature_Registry;
use Webkul\SalesforceConnector\Core\Settings;
use Webkul\SalesforceConnector\Feeds\Feed_Repository;
use Webkul\SalesforceConnector\Feeds\Feed_Runner;
use Webkul\SalesforceConnector\Feeds\Field_Sources;
use Webkul\SalesforceConnector\Logs\Log_Repository;
use Webkul\SalesforceConnector\Logs\Logger;
use Webkul\SalesforceConnector\Sync\Object_Map;
use Webkul\SalesforceConnector\Sync\Order_Events;
use Webkul\SalesforceConnector\Sync\Product_Sync;
use Webkul\SalesforceConnector\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Boots every service and exposes them to extensions through typed getters.
 *
 * Getters on this class are part of the public extension API (stable within a major
 * WKSFC_EXTENSION_API version). Internal classes may change; extensions should prefer hooks.
 */
final class Plugin {

	/**
	 * Singleton.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Lazily created services.
	 *
	 * @var array<string,object>
	 */
	private $services = array();

	/**
	 * API clients per account id.
	 *
	 * @var array<int,Client>
	 */
	private $clients = array();

	/**
	 * Whether boot() ran.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Instance accessor.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register all hooks. Runs on plugins_loaded.
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		Installer::maybe_upgrade();

		add_action( 'init', array( $this, 'register_features' ), 5 );

		$this->queue()->register();
		$this->order_events()->register();
		$this->product_sync()->register();
		( new Logs\Log_Retention() )->register();
		( new Rest\Rest_Bootstrap() )->register();

		if ( is_admin() ) {
			( new Admin\Admin_Bootstrap() )->register();
		}

		/**
		 * Fires once Lite has booted. Extensions (e.g. Pro) register themselves here via
		 * wksfc()->extensions()->register().
		 *
		 * @since 1.0.0
		 * @param Plugin $plugin Service container.
		 */
		do_action( 'wksfc_loaded', $this );

		/**
		 * Fires after `wksfc_loaded`, once every extension had the chance to register.
		 *
		 * @since 1.0.0
		 * @param Extension_Registry $extensions Registry.
		 */
		do_action( 'wksfc_extensions_ready', $this->extensions() );
	}

	/**
	 * Register Lite's feature catalogue (labels need translations, so this runs on init).
	 */
	public function register_features() {
		Core\Feature_Catalog::register( $this->features() );

		/**
		 * Register additional features.
		 *
		 * @since 1.0.0
		 * @param Feature_Registry $registry Registry.
		 */
		do_action( 'wksfc_register_features', $this->features() );
	}

	/**
	 * Generic service getter.
	 *
	 * @param string   $id      Service id.
	 * @param callable $factory Factory.
	 * @return mixed
	 */
	private function service( $id, $factory ) {
		if ( ! isset( $this->services[ $id ] ) ) {
			$this->services[ $id ] = $factory();
		}
		return $this->services[ $id ];
	}

	/** @return Settings */
	public function settings() {
		return $this->service( 'settings', static fn() => new Settings() );
	}

	/** @return Crypto */
	public function crypto() {
		return $this->service( 'crypto', static fn() => new Crypto() );
	}

	/** @return Feature_Registry */
	public function features() {
		return $this->service( 'features', fn() => new Feature_Registry( $this->extensions() ) );
	}

	/** @return Extension_Registry */
	public function extensions() {
		return $this->service( 'extensions', static fn() => new Extension_Registry() );
	}

	/** @return Account_Repository */
	public function accounts() {
		return $this->service( 'accounts', fn() => new Account_Repository( $this->crypto() ) );
	}

	/** @return Token_Manager */
	public function tokens() {
		return $this->service( 'tokens', fn() => new Token_Manager( $this->accounts() ) );
	}

	/** @return OAuth */
	public function oauth() {
		return $this->service( 'oauth', fn() => new OAuth( $this->accounts(), $this->tokens() ) );
	}

	/** @return Feed_Repository */
	public function feeds() {
		return $this->service( 'feeds', static fn() => new Feed_Repository() );
	}

	/** @return Field_Sources */
	public function field_sources() {
		return $this->service( 'field_sources', static fn() => new Field_Sources() );
	}

	/** @return Object_Map */
	public function object_map() {
		return $this->service( 'object_map', static fn() => new Object_Map() );
	}

	/** @return Log_Repository */
	public function log_repository() {
		return $this->service( 'log_repository', static fn() => new Log_Repository() );
	}

	/** @return Logger */
	public function logger() {
		return $this->service( 'logger', fn() => new Logger( $this->log_repository(), $this->settings() ) );
	}

	/** @return Queue */
	public function queue() {
		return $this->service( 'queue', static fn() => new Queue() );
	}

	/** @return Feed_Runner */
	public function runner() {
		return $this->service( 'runner', static fn() => new Feed_Runner() );
	}

	/** @return Order_Events */
	public function order_events() {
		return $this->service( 'order_events', static fn() => new Order_Events() );
	}

	/** @return Product_Sync */
	public function product_sync() {
		return $this->service( 'product_sync', static fn() => new Product_Sync() );
	}

	/**
	 * Salesforce REST client for an account.
	 *
	 * @param int $account_id Account id.
	 * @return Client|\WP_Error
	 */
	public function client( $account_id ) {
		$account_id = (int) $account_id;
		if ( ! isset( $this->clients[ $account_id ] ) ) {
			$account = $this->accounts()->get( $account_id );
			if ( ! $account ) {
				return new \WP_Error( 'wksfc_account_not_found', __( 'Salesforce account not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
			}
			$this->clients[ $account_id ] = new Client( $account, $this->tokens() );
		}
		return $this->clients[ $account_id ];
	}

	/**
	 * Drop a cached client (after reconnect / credential change).
	 *
	 * @param int $account_id Account id.
	 */
	public function forget_client( $account_id ) {
		unset( $this->clients[ (int) $account_id ] );
	}
}
