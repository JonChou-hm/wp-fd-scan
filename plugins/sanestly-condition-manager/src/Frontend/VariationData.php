<?php
/**
 * Variation payload and script enqueue.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Frontend;

use Sanestly\ConditionManager\Condition\ConditionRegistry;
use Sanestly\ConditionManager\Condition\ConditionResolver;
use Sanestly\ConditionManager\Support\Assets;
use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Adds condition key/label to variation data and enqueues classic variation JS.
 */
final class VariationData {

	/** @var ConditionResolver */
	private $resolver;

	/** @var ConditionRegistry */
	private $registry;

	/** @var Assets */
	private $assets;

	/**
	 * @param ConditionResolver $resolver Resolver.
	 * @param ConditionRegistry $registry Registry.
	 * @param Assets            $assets   Assets.
	 */
	public function __construct( ConditionResolver $resolver, ConditionRegistry $registry, Assets $assets ) {
		$this->resolver = $resolver;
		$this->registry = $registry;
		$this->assets   = $assets;
	}

	/**
	 * @return void
	 */
	public function register() {
		add_filter( 'woocommerce_available_variation', array( $this, 'extend_variation' ), 10, 3 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * @param array<string, mixed> $data      Variation data.
	 * @param WC_Product           $product   Parent.
	 * @param WC_Product           $variation Variation.
	 * @return array<string, mixed>
	 */
	public function extend_variation( $data, $product, $variation ) {
		unset( $product );
		if ( ! is_array( $data ) ) {
			return $data;
		}
		$condition              = $this->resolver->resolve( $variation );
		$data['sncm_condition'] = array(
			'key'   => $condition ? $condition->key() : '',
			'label' => $condition ? $condition->label() : '',
			'show'  => (bool) $condition,
		);
		return $data;
	}

	/**
	 * @return void
	 */
	public function enqueue() {
		if ( ! function_exists( 'is_product' ) || ! is_product() || ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		global $product;
		$wc_product = ( isset( $product ) && $product instanceof WC_Product ) ? $product : null;
		if ( ! $wc_product instanceof WC_Product ) {
			$wc_product = wc_get_product( get_queried_object_id() );
		}
		if ( ! $wc_product instanceof WC_Product || ! $wc_product->is_type( 'variable' ) ) {
			return;
		}
		$parent_condition = $this->resolver->resolve( $wc_product );
		$sanitizer        = new Sanitizer( $this->registry );
		$settings         = $sanitizer->get_settings();
		$this->assets->enqueue_variation_script(
			array(
				'parent' => array(
					'key'   => $parent_condition ? $parent_condition->key() : '',
					'label' => $parent_condition ? $parent_condition->label() : '',
					'show'  => (bool) $parent_condition,
				),
				'label'  => (string) $settings['frontend_label'],
			)
		);
	}
}
