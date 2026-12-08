<?php
/**
 * Storefront condition block renderer.
 *
 * @package Sanestly\ConditionManager
 */

namespace Sanestly\ConditionManager\Frontend;

use Sanestly\ConditionManager\Condition\Condition;
use Sanestly\ConditionManager\Condition\ConditionResolver;
use Sanestly\ConditionManager\Support\Sanitizer;
use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Renders `.sncm-product-condition` at the configured public hook.
 */
final class ConditionRenderer {

	/** @var ConditionResolver */
	private $resolver;

	/** @var Sanitizer */
	private $sanitizer;

	/**
	 * @param ConditionResolver $resolver Resolver.
	 * @param Sanitizer         $sanitizer Sanitizer.
	 */
	public function __construct( ConditionResolver $resolver, Sanitizer $sanitizer ) {
		$this->resolver  = $resolver;
		$this->sanitizer = $sanitizer;
	}

	/**
	 * @return void
	 */
	public function register() {
		$settings = $this->sanitizer->get_settings();
		$mapped   = DisplayPositionMap::resolve( (string) $settings['display_position'] );
		add_action( $mapped['hook'], array( $this, 'render' ), (int) $mapped['priority'] );
	}

	/**
	 * @return void
	 */
	public function render() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		global $product;
		if ( ! $product instanceof WC_Product ) {
			return;
		}
		$html = $this->build_html( $product );
		if ( '' === $html ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside build_html.
		echo $html;
	}

	/**
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public function build_html( WC_Product $product ) {
		$condition = $this->resolver->resolve( $product );
		$settings  = $this->sanitizer->get_settings();
		$view      = $this->view_model( $condition, $product, $settings );
		if ( empty( $view['show'] ) ) {
			return '';
		}
		$label_html = '';
		if ( '' !== $view['label'] ) {
			$label_html = '<span class="sncm-product-condition__label">' . esc_html( $view['label'] ) . '</span> ';
		}
		return '<div class="sncm-product-condition" data-sncm-condition-block="1">'
			. $label_html
			. '<span class="sncm-product-condition__value">' . esc_html( $view['value'] ) . '</span>'
			. '</div>';
	}

	/**
	 * @param Condition|null       $condition Condition.
	 * @param WC_Product           $product   Product.
	 * @param array<string, mixed> $settings  Settings.
	 * @return array{show:bool,label:string,value:string,key:string}
	 */
	public function view_model( $condition, WC_Product $product, array $settings ) {
		$view = array(
			'show'  => false,
			'label' => isset( $settings['frontend_label'] ) ? (string) $settings['frontend_label'] : '',
			'value' => '',
			'key'   => '',
		);
		if ( $condition instanceof Condition ) {
			$view['show']  = true;
			$view['value'] = $condition->label();
			$view['key']   = $condition->key();
		}
		/**
		 * Filters the display view model before HTML is built.
		 *
		 * @param array      $view    View model.
		 * @param WC_Product $product Product.
		 */
		$filtered = apply_filters( 'sncm_display_view_model', $view, $product );
		if ( ! is_array( $filtered ) ) {
			return $view;
		}
		return array(
			'show'  => ! empty( $filtered['show'] ),
			'label' => isset( $filtered['label'] ) ? (string) $filtered['label'] : '',
			'value' => isset( $filtered['value'] ) ? (string) $filtered['value'] : '',
			'key'   => isset( $filtered['key'] ) ? (string) $filtered['key'] : '',
		);
	}
}
