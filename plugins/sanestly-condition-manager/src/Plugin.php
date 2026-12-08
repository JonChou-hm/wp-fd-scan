<?php
/**
 * Plugin service assembly.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager;

use Sanestly\ConditionManager\Admin\Notices;
use Sanestly\ConditionManager\Admin\ProductFields;
use Sanestly\ConditionManager\Admin\ProductListColumn;
use Sanestly\ConditionManager\Admin\QuickBulkEdit;
use Sanestly\ConditionManager\Admin\Settings;
use Sanestly\ConditionManager\Admin\VariationFields;
use Sanestly\ConditionManager\Condition\ConditionMeta;
use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Condition\ConditionResolver;
use Sanestly\ConditionManager\Frontend\ConditionRenderer;
use Sanestly\ConditionManager\Frontend\StructuredData;
use Sanestly\ConditionManager\Frontend\VariationData;
use Sanestly\ConditionManager\Infrastructure\WooCommerceGuard;
use Sanestly\ConditionManager\Support\Assets;
use Sanestly\ConditionManager\Support\Sanitizer;

defined( 'ABSPATH' ) || exit;

/**
 * Wires domain, admin, and frontend services.
 */
final class Plugin {

	/** @var ConditionRegistry|null */
	private $registry;

	/** @var ConditionResolver|null */
	private $resolver;

	/**
	 * Boot the plugin after plugins_loaded.
	 *
	 * @return void
	 */
	public function boot() {
		$guard = new WooCommerceGuard();
		if ( ! $guard->is_woocommerce_active() ) {
			$notices = new Notices();
			$notices->register_missing_woocommerce();
			return;
		}

		$this->registry = ConditionRegistry::boot_defaults();
		/**
		 * Fires after built-in conditions are registered; allows Pro/extensions to add conditions.
		 *
		 * @param ConditionRegistry $registry Registry instance.
		 */
		$filtered = apply_filters( 'sncm_conditions', $this->registry->all() );
		$this->registry->replace_from_filter( $filtered );

		$meta           = new ConditionMeta();
		$sanitizer      = new Sanitizer( $this->registry );
		$this->resolver = new ConditionResolver( $this->registry, $meta, $sanitizer );

		$meta->register();

		( new Settings( $this->registry, $sanitizer ) )->register();
		( new ProductFields( $this->registry, $meta, $sanitizer ) )->register();
		( new VariationFields( $this->registry, $meta, $sanitizer ) )->register();
		( new QuickBulkEdit( $this->registry, $meta, $sanitizer ) )->register();
		( new ProductListColumn( $this->resolver ) )->register();
		( new Notices() )->register_unknown_condition_warnings( $this->registry, $meta );

		$assets = new Assets();
		( new ConditionRenderer( $this->resolver, $sanitizer ) )->register();
		( new VariationData( $this->resolver, $this->registry, $assets ) )->register();
		( new StructuredData( $this->resolver ) )->register();

		/**
		 * Fires when Condition Manager has fully booted with WooCommerce present.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'sncm_loaded', $this );
	}

	/**
	 * @return ConditionRegistry|null
	 */
	public function registry() {
		return $this->registry;
	}

	/**
	 * @return ConditionResolver|null
	 */
	public function resolver() {
		return $this->resolver;
	}
}
