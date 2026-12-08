<?php
/**
 * "Fiscal" tab of the product data box and the fiscal fields of each
 * variation (an empty variation field uses the value of the product).
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product edit screen.
 */
class Dotes_Fiscal_Product_Panel {

	/**
	 * Hooks.
	 */
	public static function init() {
		/**
		 * Filters whether Dotes Fiscal adds its fields to the product screen.
		 *
		 * @param bool $enabled Default true.
		 */
		if ( ! apply_filters( 'dotes_fiscal_product_fields_enabled', true ) ) {
			return;
		}
		add_filter( 'woocommerce_product_data_tabs', array( __CLASS__, 'tab' ) );
		add_action( 'woocommerce_product_data_panels', array( __CLASS__, 'panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( __CLASS__, 'save_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( __CLASS__, 'variation_fields' ), 20, 3 );
		add_action( 'woocommerce_admin_process_variation_object', array( __CLASS__, 'save_variation' ), 10, 2 );
		add_action( 'admin_notices', array( __CLASS__, 'problems_notice' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'styles' ) );
	}

	/**
	 * Adds the tab.
	 *
	 * @param array<string,array> $tabs Tabs.
	 * @return array<string,array>
	 */
	public static function tab( $tabs ) {
		$tabs['dotes_fiscal'] = array(
			'label'    => __( 'Fiscal', 'dotes-fiscal' ),
			'target'   => 'dotes_fiscal_product_data',
			'class'    => array( 'show_if_simple', 'show_if_variable' ),
			'priority' => 65,
		);
		return $tabs;
	}

	/**
	 * Stylesheet of the product edit screen (tab icon and field layout).
	 */
	public static function styles() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && 'product' === $screen->id ) {
			dotes_fiscal_enqueue_products_style();
		}
	}

	/**
	 * Panel of the tab.
	 */
	public static function panel() {
		global $product_object;

		$values = $product_object instanceof WC_Product ? Dotes_Fiscal_Fields::own_values( $product_object ) : array();

		echo '<div id="dotes_fiscal_product_data" class="panel woocommerce_options_panel hidden">';
		echo '<div class="options_group">';
		foreach ( Dotes_Fiscal_Fields::definitions() as $key => $field ) {
			$value = $values[ $key ] ?? '';
			$id    = 'dotes_fiscal_' . $key;
			$name  = 'dotes_fiscal[' . $key . ']';

			if ( 'checkbox' === $field['type'] ) {
				woocommerce_wp_checkbox(
					array(
						'id'          => $id,
						'name'        => $name,
						'label'       => $field['label'],
						'description' => $field['help'],
						'desc_tip'    => true,
						'value'       => 'yes' === $value ? 'yes' : 'no',
						'cbvalue'     => 'yes',
					)
				);
				continue;
			}

			if ( 'select' === $field['type'] ) {
				woocommerce_wp_select(
					array(
						'id'          => $id,
						'name'        => $name,
						'label'       => $field['label'],
						'description' => $field['help'],
						'desc_tip'    => true,
						'value'       => $value,
						'options'     => array( '' => __( '— Not set —', 'dotes-fiscal' ) ) + Dotes_Fiscal_Fields::options( $key ),
					)
				);
				continue;
			}

			woocommerce_wp_text_input(
				array(
					'id'          => $id,
					'name'        => $name,
					'label'       => $field['label'],
					'description' => $field['help'],
					'desc_tip'    => true,
					'value'       => 'ncm' === $key ? Dotes_Fiscal_Ncm::format( $value ) : $value,
					'placeholder' => $field['placeholder'] ?? '',
				)
			);
			if ( 'ncm' === $key ) {
				self::ncm_description( $value );
			} elseif ( 'cclasstrib' === $key ) {
				self::cclasstrib_description( $value, $values['ncm'] ?? '' );
			}
		}
		echo '</div></div>';
	}

	/**
	 * Official description of the saved NCM, under the field.
	 *
	 * @param string $ncm NCM.
	 */
	private static function ncm_description( $ncm ) {
		$text = '' !== $ncm ? Dotes_Fiscal_Ncm::describe( $ncm ) : '';
		echo '<p class="form-field dotes-fiscal-ncm-desc"><span>';
		if ( '' !== $text ) {
			echo esc_html( $text );
		} elseif ( '' !== $ncm ) {
			echo esc_html( 'format' === Dotes_Fiscal_Ncm::check( $ncm ) ? __( 'The NCM must have 8 digits.', 'dotes-fiscal' ) : __( 'This NCM is not in the official table in force. Check the code with your accountant.', 'dotes-fiscal' ) );
		}
		echo ' <a href="' . esc_url( dotes_fiscal_page_url( 'catalog' ) ) . '" target="_blank">' . esc_html__( 'Find a code', 'dotes-fiscal' ) . '</a>';
		echo '</span></p>';
	}

	/**
	 * Official description and CST of the saved classification, or its
	 * problem, under the field.
	 *
	 * @param string $code Classification.
	 * @param string $ncm  NCM of the product.
	 */
	private static function cclasstrib_description( $code, $ncm ) {
		$problem = Dotes_Fiscal_Cclasstrib::problem( $code, $ncm );
		echo '<p class="form-field dotes-fiscal-ncm-desc"><span>';
		if ( '' !== $problem ) {
			echo '<strong>' . esc_html( $problem ) . '</strong>';
		} elseif ( '' !== $code ) {
			echo esc_html( Dotes_Fiscal_Cclasstrib::describe( $code ) );
		}
		echo ' <a href="' . esc_url( dotes_fiscal_page_url( 'catalog' ) . '#dotes-fiscal-cclasstrib-search' ) . '" target="_blank">' . esc_html__( 'Find a classification', 'dotes-fiscal' ) . '</a>';
		echo '</span></p>';
	}

	/**
	 * Saves the tab of a simple or variable product. The nonce was checked by
	 * WordPress before this hook runs.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public static function save_product( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce (product edit form).
		$posted = isset( $_POST['dotes_fiscal'] ) && is_array( $_POST['dotes_fiscal'] ) ? map_deep( wp_unslash( $_POST['dotes_fiscal'] ), 'sanitize_text_field' ) : null;
		if ( null === $posted ) {
			return;
		}
		$posted['fcp'] = ! empty( $posted['fcp'] ) ? 'yes' : 'no';
		$problems      = self::apply( $product, $posted );

		if ( $problems ) {
			set_transient( 'dotes_fiscal_problems_' . get_current_user_id(), $problems, 60 );
		}
	}

	/**
	 * Fields of a variation.
	 *
	 * @param int     $loop           Index of the variation.
	 * @param array   $variation_data Data (unused).
	 * @param WP_Post $variation      Variation post.
	 */
	public static function variation_fields( $loop, $variation_data, $variation ) {
		$product = wc_get_product( $variation->ID );
		if ( ! $product ) {
			return;
		}
		$own    = Dotes_Fiscal_Fields::own_values( $product );
		$parent = wc_get_product( $product->get_parent_id() );
		$parent = $parent ? Dotes_Fiscal_Fields::own_values( $parent ) : array();
		$side   = 'first';

		echo '<div class="dotes-fiscal-variation">';
		echo '<h4>' . esc_html__( 'Fiscal data', 'dotes-fiscal' ) . ' <small>' . esc_html__( '(empty fields use the values of the product, except the GTIN)', 'dotes-fiscal' ) . '</small></h4>';
		foreach ( Dotes_Fiscal_Fields::definitions() as $key => $field ) {
			$args = array(
				'id'            => 'dotes_fiscal_' . $key . '_' . $loop,
				'name'          => 'dotes_fiscal_variation[' . $loop . '][' . $key . ']',
				'label'         => $field['label'],
				'description'   => $field['help'],
				'desc_tip'      => true,
				'value'         => 'ncm' === $key ? Dotes_Fiscal_Ncm::format( $own[ $key ] ) : $own[ $key ],
				'wrapper_class' => 'form-row form-row-' . $side,
			);
			$side = 'first' === $side ? 'last' : 'first';
			$inherited = Dotes_Fiscal_Fields::inherits( $key ) ? (string) ( $parent[ $key ] ?? '' ) : '';

			if ( 'text' === $field['type'] ) {
				if ( '' !== $inherited ) {
					/* translators: %s: value of the product. */
					$args['placeholder'] = sprintf( __( 'Inherits from the product: %s', 'dotes-fiscal' ), 'ncm' === $key ? Dotes_Fiscal_Ncm::format( $inherited ) : $inherited );
				} else {
					$args['placeholder'] = $field['placeholder'] ?? '';
				}
				woocommerce_wp_text_input( $args );
				continue;
			}

			if ( 'checkbox' === $field['type'] ) {
				$options = array(
					'yes' => __( 'Yes', 'dotes-fiscal' ),
					'no'  => __( 'No', 'dotes-fiscal' ),
				);
			} else {
				$options = Dotes_Fiscal_Fields::options( $key );
			}
			/* translators: %s: value of the product. */
			$same            = '' !== $inherited ? sprintf( __( 'Same as the product (%s)', 'dotes-fiscal' ), $options[ $inherited ] ?? $inherited ) : __( 'Same as the product', 'dotes-fiscal' );
			$args['options'] = array( '' => $same ) + $options;
			woocommerce_wp_select( $args );
		}
		$effective = Dotes_Fiscal_Fields::effective_values( $product );
		$problem   = Dotes_Fiscal_Cclasstrib::problem( (string) $effective['cclasstrib'], (string) $effective['ncm'] );
		if ( '' !== $problem ) {
			echo '<p class="form-row form-row-full dotes-fiscal-ncm-desc"><strong>' . esc_html( $problem ) . '</strong></p>';
		}
		echo '</div>';
	}

	/**
	 * Saves the fields of a variation (nonce checked by WooCommerce).
	 *
	 * @param WC_Product_Variation $variation Variation being saved.
	 * @param int                  $index     Index of the variation in the form.
	 */
	public static function save_variation( $variation, $index ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce (save_variations AJAX).
		if ( ! isset( $_POST['dotes_fiscal_variation'][ $index ] ) || ! is_array( $_POST['dotes_fiscal_variation'][ $index ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce (save_variations AJAX).
		$posted = map_deep( wp_unslash( $_POST['dotes_fiscal_variation'][ $index ] ), 'sanitize_text_field' );
		self::apply( $variation, $posted );
	}

	/**
	 * Writes the submitted fields on a product object (saved by the caller).
	 *
	 * @param WC_Product           $product Product or variation.
	 * @param array<string,string> $posted  Submitted values (missing keys are left as they are).
	 * @return string[] Problems found.
	 */
	public static function apply( $product, $posted ) {
		$problems = array();
		foreach ( Dotes_Fiscal_Fields::definitions() as $key => $field ) {
			if ( ! array_key_exists( $key, $posted ) ) {
				continue;
			}
			$problem = '';
			$value   = Dotes_Fiscal_Fields::sanitize( $key, $posted[ $key ], $problem );
			if ( '' === $value ) {
				$product->delete_meta_data( $field['meta'] );
			} else {
				$product->update_meta_data( $field['meta'], $value );
			}
			if ( '' !== $problem ) {
				$problems[] = $field['label'] . ': ' . $problem;
			}
		}

		// The classification against the NCM in effect (a variation may inherit either).
		if ( array_key_exists( 'ncm', $posted ) || array_key_exists( 'cclasstrib', $posted ) ) {
			$values = Dotes_Fiscal_Fields::effective_values( $product );
			$code   = (string) ( $values['cclasstrib'] ?? '' );
			if ( Dotes_Fiscal_Cclasstrib::is_well_formed( $code ) ) {
				$problem = Dotes_Fiscal_Cclasstrib::problem( $code, (string) $values['ncm'] );
				if ( '' !== $problem ) {
					$definitions = Dotes_Fiscal_Fields::definitions();
					$problems[]  = $definitions['cclasstrib']['label'] . ': ' . $problem;
				}
			}
		}
		return $problems;
	}

	/**
	 * Problems of the last save, on the product screen.
	 */
	public static function problems_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}
		$key      = 'dotes_fiscal_problems_' . get_current_user_id();
		$problems = get_transient( $key );
		if ( ! is_array( $problems ) || ! $problems ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-warning is-dismissible"><p><strong>' . esc_html__( 'Dotes Fiscal: the product was saved, but check these fiscal fields:', 'dotes-fiscal' ) . '</strong></p><ul class="dotes-fiscal-problems">';
		foreach ( $problems as $problem ) {
			echo '<li>' . esc_html( $problem ) . '</li>';
		}
		echo '</ul></div>';
	}
}
