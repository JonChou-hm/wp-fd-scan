<?php
/**
 * Admin: product fields, variation fields, settings page and list column.
 *
 * @package Labelpijl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Admin class.
 */
class Labelpijl_Admin {

	const NONCE = 'labelpijl_save';

	/**
	 * Hook up.
	 */
	public function __construct() {
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'fields' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'variation_fields' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_filter( 'manage_edit-product_columns', array( $this, 'column' ) );
		add_action( 'manage_product_posts_custom_column', array( $this, 'column_value' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( LABELPIJL_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Scale choices.
	 *
	 * @return array
	 */
	public static function scale_options() {
		return array(
			'ag'    => __( 'A to G (current labels)', 'labelpijl' ),
			'appp'  => __( 'A+++ to D (older labels)', 'labelpijl' ),
			'appg'  => __( 'A+++ to G (heaters, water heaters)', 'labelpijl' ),
			'tyres' => __( 'A to E (tyres)', 'labelpijl' ),
		);
	}

	/**
	 * Class choices across all scales.
	 *
	 * @return array
	 */
	public static function class_options() {
		$out = array( '' => __( 'None', 'labelpijl' ) );
		foreach ( Labelpijl_Eprel::SCALES['appg'] as $c ) {
			$out[ $c ] = $c;
		}
		return $out;
	}

	/**
	 * Clean a submitted set of fields.
	 *
	 * @param array $raw Raw values (reg, gtin, class, scale).
	 * @return array
	 */
	public static function clean( $raw ) {
		$scale = isset( $raw['scale'] ) && isset( Labelpijl_Eprel::SCALES[ $raw['scale'] ] ) ? $raw['scale'] : 'ag';
		$class = isset( $raw['class'] ) ? (string) $raw['class'] : '';
		return array(
			'reg'   => Labelpijl_Eprel::sanitize_reg( $raw['reg'] ?? '' ),
			'gtin'  => Labelpijl_Eprel::sanitize_gtin( $raw['gtin'] ?? '' ),
			'class' => Labelpijl_Eprel::valid_class( $scale, $class ) ? $class : '',
			'scale' => $scale,
		);
	}

	/**
	 * Fields on the General tab.
	 */
	public function fields() {
		global $post;
		echo '<div class="options_group labelpijl-fields">';
		wp_nonce_field( self::NONCE, 'labelpijl_nonce' );
		woocommerce_wp_text_input(
			array(
				'id'          => Labelpijl_Plugin::META_REG,
				'label'       => __( 'EPREL registration number', 'labelpijl' ),
				'desc_tip'    => true,
				'description' => __( 'The number under the QR code on the energy label. You can also paste the EPREL QR link.', 'labelpijl' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => Labelpijl_Plugin::META_GTIN,
				'label'       => __( 'EAN / GTIN', 'labelpijl' ),
				'desc_tip'    => true,
				'description' => __( 'Optional. Leave empty to use the product GTIN field from WooCommerce.', 'labelpijl' ),
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => Labelpijl_Plugin::META_SCALE,
				'label'   => __( 'Label scale', 'labelpijl' ),
				'options' => self::scale_options(),
			)
		);
		woocommerce_wp_select(
			array(
				'id'      => Labelpijl_Plugin::META_CLASS,
				'label'   => __( 'Energy class', 'labelpijl' ),
				'options' => self::class_options(),
			)
		);
		if ( $post && get_post_meta( $post->ID, Labelpijl_Plugin::META_REG, true ) ) {
			$reg = (string) get_post_meta( $post->ID, Labelpijl_Plugin::META_REG, true );
			echo '<p class="form-field"><a href="' . esc_url( Labelpijl_Eprel::product_url( $reg ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Check this number in the EU product registry', 'labelpijl' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Save simple/parent product fields.
	 *
	 * @param WC_Product $product Product.
	 */
	public function save( $product ) {
		if ( ! isset( $_POST['labelpijl_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['labelpijl_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		$v = self::clean(
			array(
				'reg'   => isset( $_POST[ Labelpijl_Plugin::META_REG ] ) ? sanitize_text_field( wp_unslash( $_POST[ Labelpijl_Plugin::META_REG ] ) ) : '',
				'gtin'  => isset( $_POST[ Labelpijl_Plugin::META_GTIN ] ) ? sanitize_text_field( wp_unslash( $_POST[ Labelpijl_Plugin::META_GTIN ] ) ) : '',
				'class' => isset( $_POST[ Labelpijl_Plugin::META_CLASS ] ) ? sanitize_text_field( wp_unslash( $_POST[ Labelpijl_Plugin::META_CLASS ] ) ) : '',
				'scale' => isset( $_POST[ Labelpijl_Plugin::META_SCALE ] ) ? sanitize_key( wp_unslash( $_POST[ Labelpijl_Plugin::META_SCALE ] ) ) : '',
			)
		);
		self::store( $product, $v );
	}

	/**
	 * Write cleaned values to product meta.
	 *
	 * @param WC_Product $product Product.
	 * @param array      $v       Clean values.
	 */
	public static function store( $product, $v ) {
		$map = array(
			'reg'   => Labelpijl_Plugin::META_REG,
			'gtin'  => Labelpijl_Plugin::META_GTIN,
			'class' => Labelpijl_Plugin::META_CLASS,
			'scale' => Labelpijl_Plugin::META_SCALE,
		);
		foreach ( $map as $k => $meta ) {
			if ( '' === $v[ $k ] ) {
				$product->delete_meta_data( $meta );
			} else {
				$product->update_meta_data( $meta, $v[ $k ] );
			}
		}
	}

	/**
	 * Variation fields.
	 *
	 * @param int     $loop      Index.
	 * @param array   $data      Data.
	 * @param WP_Post $variation Variation post.
	 */
	public function variation_fields( $loop, $data, $variation ) {
		if ( 0 === $loop ) {
			wp_nonce_field( self::NONCE, 'labelpijl_var_nonce' );
		}
		$fields = array(
			'reg'  => __( 'EPREL registration number (leave empty to use the parent)', 'labelpijl' ),
			'gtin' => __( 'EAN / GTIN', 'labelpijl' ),
		);
		foreach ( $fields as $k => $label ) {
			woocommerce_wp_text_input(
				array(
					'id'            => "labelpijl_{$k}_{$loop}",
					'name'          => "labelpijl_{$k}[{$loop}]",
					'label'         => $label,
					'value'         => get_post_meta( $variation->ID, '_labelpijl_' . $k, true ),
					'wrapper_class' => 'form-row form-row-first',
				)
			);
		}
		woocommerce_wp_select(
			array(
				'id'            => "labelpijl_class_{$loop}",
				'name'          => "labelpijl_class[{$loop}]",
				'label'         => __( 'Energy class (leave on None to use the parent)', 'labelpijl' ),
				'options'       => self::class_options(),
				'value'         => get_post_meta( $variation->ID, Labelpijl_Plugin::META_CLASS, true ),
				'wrapper_class' => 'form-row form-row-last',
			)
		);
	}

	/**
	 * Save variation fields.
	 *
	 * @param int $variation_id Variation ID.
	 * @param int $i            Loop index.
	 */
	public function save_variation( $variation_id, $i ) {
		if ( ! isset( $_POST['labelpijl_var_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['labelpijl_var_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		$get       = static function ( $k ) use ( $i ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified above.
			return isset( $_POST[ 'labelpijl_' . $k ][ $i ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'labelpijl_' . $k ][ $i ] ) ) : '';
		};
		$variation = wc_get_product( $variation_id );
		if ( ! $variation ) {
			return;
		}
		$parent     = wc_get_product( $variation->get_parent_id() );
		$scale      = $parent ? (string) $parent->get_meta( Labelpijl_Plugin::META_SCALE ) : 'ag';
		$v          = self::clean(
			array(
				'reg'   => $get( 'reg' ),
				'gtin'  => $get( 'gtin' ),
				'class' => $get( 'class' ),
				'scale' => $scale ? $scale : 'ag',
			)
		);
		$v['scale'] = ''; // Variations always use the parent scale.
		self::store( $variation, $v );
		$variation->save();
	}

	/**
	 * Settings page under WooCommerce.
	 */
	public function menu() {
		add_submenu_page( 'woocommerce', __( 'Energy labels', 'labelpijl' ), __( 'Energy labels', 'labelpijl' ), 'manage_woocommerce', 'labelpijl', array( $this, 'page' ) );
	}

	/**
	 * Register settings.
	 */
	public function register_settings() {
		register_setting(
			'labelpijl',
			Labelpijl_Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
			)
		);
	}

	/**
	 * Sanitize settings.
	 *
	 * @param mixed $in Input.
	 * @return array
	 */
	public static function sanitize_settings( $in ) {
		$in = is_array( $in ) ? $in : array();
		return array(
			'single_priority' => in_array( (int) ( $in['single_priority'] ?? 11 ), array( 6, 11, 21, 31 ), true ) ? (int) $in['single_priority'] : 11,
			'show_loop'       => empty( $in['show_loop'] ) ? 0 : 1,
			'show_cart'       => empty( $in['show_cart'] ) ? 0 : 1,
			'label_format'    => in_array( $in['label_format'] ?? '', array( 'PNG', 'SVG' ), true ) ? $in['label_format'] : 'PNG',
			'fiche_lang'      => ( 'auto' === ( $in['fiche_lang'] ?? 'auto' ) || in_array( $in['fiche_lang'] ?? '', Labelpijl_Eprel::LANGS, true ) ) ? ( $in['fiche_lang'] ?? 'auto' ) : 'auto',
			'fallback_lang'   => in_array( $in['fallback_lang'] ?? '', Labelpijl_Eprel::LANGS, true ) ? $in['fallback_lang'] : 'EN',
		);
	}

	/**
	 * Settings page.
	 */
	public function page() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s    = Labelpijl_Plugin::settings();
		$name = Labelpijl_Plugin::OPTION;
		$pos  = array(
			6  => __( 'Under the title', 'labelpijl' ),
			11 => __( 'Next to the price', 'labelpijl' ),
			21 => __( 'Under the short description', 'labelpijl' ),
			31 => __( 'Under the add to cart button', 'labelpijl' ),
		);
		echo '<div class="wrap"><h1>' . esc_html__( 'Energy labels', 'labelpijl' ) . '</h1>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'labelpijl' );
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th scope="row"><label for="labelpijl-pos">' . esc_html__( 'Position on the product page', 'labelpijl' ) . '</label></th><td><select id="labelpijl-pos" name="' . esc_attr( $name ) . '[single_priority]">';
		foreach ( $pos as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '"' . selected( (int) $s['single_priority'], $k, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		foreach ( array(
			'show_loop' => __( 'Show the arrow in shop and category pages', 'labelpijl' ),
			'show_cart' => __( 'Show the energy class in the cart and checkout', 'labelpijl' ),
		) as $k => $l ) {
			echo '<tr><th scope="row">' . esc_html( $l ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $name . '[' . $k . ']' ) . '" value="1"' . checked( (int) $s[ $k ], 1, false ) . '> ' . esc_html__( 'On', 'labelpijl' ) . '</label></td></tr>';
		}
		echo '<tr><th scope="row"><label for="labelpijl-fmt">' . esc_html__( 'Label image format', 'labelpijl' ) . '</label></th><td><select id="labelpijl-fmt" name="' . esc_attr( $name ) . '[label_format]">';
		foreach ( array( 'PNG', 'SVG' ) as $f ) {
			echo '<option value="' . esc_attr( $f ) . '"' . selected( $s['label_format'], $f, false ) . '>' . esc_html( $f ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="labelpijl-lang">' . esc_html__( 'Product information sheet language', 'labelpijl' ) . '</label></th><td><select id="labelpijl-lang" name="' . esc_attr( $name ) . '[fiche_lang]"><option value="auto">' . esc_html__( 'Same as the shop visitor (site language)', 'labelpijl' ) . '</option>';
		foreach ( Labelpijl_Eprel::LANGS as $l ) {
			echo '<option value="' . esc_attr( $l ) . '"' . selected( $s['fiche_lang'], $l, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr>';
		echo '<tr><th scope="row"><label for="labelpijl-fb">' . esc_html__( 'Fallback language', 'labelpijl' ) . '</label></th><td><select id="labelpijl-fb" name="' . esc_attr( $name ) . '[fallback_lang]">';
		foreach ( Labelpijl_Eprel::LANGS as $l ) {
			echo '<option value="' . esc_attr( $l ) . '"' . selected( $s['fallback_lang'], $l, false ) . '>' . esc_html( $l ) . '</option>';
		}
		echo '</select></td></tr></table>';
		submit_button();
		echo '</form>';
		echo '<h2>' . esc_html__( 'Bulk import', 'labelpijl' ) . '</h2><p>' . esc_html__( 'Use the WooCommerce product CSV importer with these columns:', 'labelpijl' ) . ' <code>Meta: _labelpijl_reg</code>, <code>Meta: _labelpijl_class</code>, <code>Meta: _labelpijl_scale</code>, <code>Meta: _labelpijl_gtin</code>.</p>';
		echo '<p>' . esc_html__( 'Labels and product information sheets are loaded by the visitor\'s browser from the EU product registry when the visitor opens them. This plugin does not send any data from your site.', 'labelpijl' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Product list column.
	 *
	 * @param array $cols Columns.
	 * @return array
	 */
	public function column( $cols ) {
		$cols['labelpijl'] = __( 'Energy class', 'labelpijl' );
		return $cols;
	}

	/**
	 * Column value.
	 *
	 * @param string $col Column.
	 * @param int    $id  Post ID.
	 */
	public function column_value( $col, $id ) {
		if ( 'labelpijl' !== $col ) {
			return;
		}
		$class = (string) get_post_meta( $id, Labelpijl_Plugin::META_CLASS, true );
		$reg   = (string) get_post_meta( $id, Labelpijl_Plugin::META_REG, true );
		if ( $class && $reg ) {
			echo esc_html( $class ) . ' <a href="' . esc_url( Labelpijl_Eprel::product_url( $reg ) ) . '" target="_blank" rel="noopener">' . esc_html( $reg ) . '</a>';
		} elseif ( $class || $reg ) {
			echo '<span style="color:#b32d2e">' . esc_html__( 'Incomplete', 'labelpijl' ) . '</span>';
		} else {
			echo '&ndash;';
		}
	}

	/**
	 * Settings link on the plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=labelpijl' ) ) . '">' . esc_html__( 'Settings', 'labelpijl' ) . '</a>' );
		return $links;
	}
}
