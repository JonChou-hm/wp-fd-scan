<?php
/**
 * Products › Attributes › Configure terms with Smart Swatches (docs/redevelopment/PLAN.md Phase 9;
 * appendix C §2–§4).
 *
 * WordPress's term screen stays the page (its list table, AJAX add form and edit form keep working,
 * also without JavaScript). Smart Swatches adds:
 * - the swatch fields of the attribute's type to the Add and Edit term forms (colour, second colour,
 *   image, tooltip text and image as plain inputs), saved with their own nonce into the 1.x term meta
 *   through Domain\TermSwatch, which merges: keys of other swatch types are never removed;
 * - a Preview column (server-rendered) for colour and image attributes;
 * - resources/js/admin/terms (bundle `admin/terms`): the design's swatch card, colour picker, tone
 *   strip and auto-naming, media picker, empty state, and the Pro Bulk Add / Bulk Edit buttons.
 *
 * Dual colours, Bulk Add and Bulk Edit are Smart Swatches Pro features (Core\Edition).
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Admin;

use ShapedPlugin\SmartSwatches\Core\Assets;
use ShapedPlugin\SmartSwatches\Core\Edition;
use ShapedPlugin\SmartSwatches\Domain\TermStore;
use ShapedPlugin\SmartSwatches\Domain\TermSwatch;
use ShapedPlugin\SmartSwatches\Rest\SettingsController;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Term screens.
 */
final class TermsScreen {

	/**
	 * Posted field group and nonce.
	 */
	const FIELD = 'ssw_term';
	const NONCE = 'ssw_term_nonce';

	/**
	 * Swatch kinds that get a Preview column.
	 */
	const PREVIEW_KINDS = array( 'colour', 'image' );

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_taxonomy_hooks' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
	}

	/**
	 * Form, save and column hooks of every attribute taxonomy.
	 */
	public static function register_taxonomy_hooks() {
		foreach ( wc_get_attribute_taxonomies() as $attribute ) {
			$taxonomy = wc_attribute_taxonomy_name( $attribute->attribute_name );
			add_action( "{$taxonomy}_add_form_fields", array( __CLASS__, 'render_add_fields' ) );
			add_action( "{$taxonomy}_edit_form_fields", array( __CLASS__, 'render_edit_fields' ), 10, 2 );
			add_action( "created_{$taxonomy}", array( __CLASS__, 'save' ), 10, 1 );
			add_action( "edited_{$taxonomy}", array( __CLASS__, 'save' ), 10, 1 );
			add_filter( "manage_edit-{$taxonomy}_columns", array( __CLASS__, 'columns' ) );
			add_filter( "manage_{$taxonomy}_custom_column", array( __CLASS__, 'column' ), 10, 3 );
		}
	}

	/**
	 * The attribute behind a taxonomy, as the term screens describe it.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array|null TermStore::attribute().
	 */
	public static function attribute_of( $taxonomy ) {
		$id = wc_attribute_taxonomy_id_by_name( $taxonomy );
		if ( ! $id ) {
			return null;
		}
		$store = TermStore::for_attribute( $id );
		return is_wp_error( $store ) ? null : $store->attribute();
	}

	/**
	 * Which swatch fields an attribute's terms have.
	 *
	 * @param array $attribute TermStore::attribute().
	 * @return array { color, image, tooltip, tooltip_image }
	 */
	public static function parts( array $attribute ) {
		$tooltip = $attribute['tooltip'];
		return array(
			'color'         => 'colour' === $attribute['kind'],
			'image'         => 'image' === $attribute['kind'],
			'tooltip'       => in_array( $tooltip, array( 'text', 'text_image' ), true ),
			'tooltip_image' => in_array( $tooltip, array( 'image', 'text_image' ), true ),
		);
	}

	/**
	 * Field labels.
	 *
	 * @return array
	 */
	private static function labels() {
		return array(
			'color'         => __( 'Set Term Color', 'smart-swatches' ),
			'image'         => __( 'Add Term Image', 'smart-swatches' ),
			'tooltip_image' => __( 'Tooltip Image', 'smart-swatches' ),
			'tooltip'       => __( 'Tooltip Text', 'smart-swatches' ),
		);
	}

	/**
	 * Add form: the swatch card after WordPress's fields.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public static function render_add_fields( $taxonomy ) {
		$attribute = self::attribute_of( $taxonomy );
		if ( ! $attribute ) {
			return;
		}
		$parts = self::parts( $attribute );
		if ( ! in_array( true, $parts, true ) ) {
			return;
		}
		$empty = array_fill_keys( array( 'color', 'color2', 'image', 'tooltip', 'tooltip_image' ), '' ) + array( 'dual' => false );
		echo '<div class="ssw-term-card__rule" aria-hidden="true"></div>';
		echo '<div class="ssw-term-card" data-ssw-term-card="add">';
		echo '<div class="ssw-term-card__head"><span class="ssw-term-card__brand">' . esc_html__( 'Smart Swatches', 'smart-swatches' ) . '</span></div>';
		echo '<div class="ssw-term-card__body">';
		foreach ( self::labels() as $key => $label ) {
			if ( empty( $parts[ $key ] ) ) {
				continue;
			}
			echo '<div class="form-field ssw-term-field" data-ssw-field="' . esc_attr( $key ) . '">';
			echo '<label for="ssw-term-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label>';
			self::control( $key, $empty );
			echo '</div>';
		}
		echo '</div>';
		wp_nonce_field( self::FIELD, self::NONCE );
		echo '</div>';
	}

	/**
	 * Edit form: one row per swatch field.
	 *
	 * @param \WP_Term $term     Term.
	 * @param string   $taxonomy Taxonomy.
	 */
	public static function render_edit_fields( $term, $taxonomy ) {
		$attribute = self::attribute_of( $taxonomy );
		if ( ! $attribute ) {
			return;
		}
		$parts  = self::parts( $attribute );
		$values = TermSwatch::get( $term->term_id, $taxonomy );
		$first  = true;
		foreach ( self::labels() as $key => $label ) {
			if ( empty( $parts[ $key ] ) ) {
				continue;
			}
			echo '<tr class="form-field ssw-term-field" data-ssw-field="' . esc_attr( $key ) . '"><th scope="row"><label for="ssw-term-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
			self::control( $key, $values );
			if ( $first ) {
				wp_nonce_field( self::FIELD, self::NONCE );
				$first = false;
			}
			echo '</td></tr>';
		}
	}

	/**
	 * A plain control (the script draws the design's controls over it).
	 *
	 * @param string $key    color|image|tooltip|tooltip_image.
	 * @param array  $values Current values.
	 */
	private static function control( $key, array $values ) {
		$name = self::FIELD . '[' . $key . ']';
		if ( 'color' === $key ) {
			echo '<span class="ssw-term-colors">';
			if ( Edition::is_pro() ) {
				$dual = ! empty( $values['dual'] );
				echo '<select name="' . esc_attr( self::FIELD ) . '[color_type]" aria-label="' . esc_attr__( 'Color Type', 'smart-swatches' ) . '">';
				echo '<option value="single"' . selected( $dual, false, false ) . '>' . esc_html__( 'Single', 'smart-swatches' ) . '</option>';
				echo '<option value="dual"' . selected( $dual, true, false ) . '>' . esc_html__( 'Dual', 'smart-swatches' ) . '</option>';
				echo '</select> ';
			}
			echo '<input type="text" id="ssw-term-color" name="' . esc_attr( $name ) . '" value="' . esc_attr( $values['color'] ) . '" placeholder="#RRGGBB" maxlength="7" size="9" /> ';
			if ( Edition::is_pro() ) {
				echo '<input type="text" name="' . esc_attr( self::FIELD ) . '[color2]" value="' . esc_attr( $values['color2'] ) . '" placeholder="#RRGGBB" maxlength="7" size="9" aria-label="' . esc_attr__( 'Second color', 'smart-swatches' ) . '" />';
			}
			echo '</span>';
			return;
		}
		$placeholder = 'tooltip' === $key ? '' : 'https://';
		echo '<input type="' . ( 'tooltip' === $key ? 'text' : 'url' ) . '" id="ssw-term-' . esc_attr( $key ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $values[ $key ] ) . '" placeholder="' . esc_attr( $placeholder ) . '" />';
	}

	/**
	 * Save the swatch fields posted by the Add (AJAX or not) or Edit term form.
	 *
	 * @param int $term_id Term id.
	 */
	public static function save( $term_id ) {
		if ( ! isset( $_POST[ self::FIELD ], $_POST[ self::NONCE ] ) || ! is_array( $_POST[ self::FIELD ] ) ) {
			return; // Terms created elsewhere (REST, CLI, product editor) post nothing.
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST[ self::NONCE ] ) ), self::FIELD ) || ! current_user_can( 'manage_product_terms' ) ) { // phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's capability.
			return;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			return;
		}
		$posted = map_deep( wp_unslash( $_POST[ self::FIELD ] ), 'sanitize_text_field' );
		$values = array_intersect_key( $posted, array_flip( array( 'color', 'color2', 'image', 'tooltip', 'tooltip_image' ) ) );
		if ( isset( $posted['color'], $posted['color_type'] ) ) {
			$values['dual'] = 'dual' === $posted['color_type']; // Single drops the second colour.
		}
		TermSwatch::save( $term_id, $term->taxonomy, $values, true );
	}

	/**
	 * Preview column, after the checkbox (colour and image attributes).
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$taxonomy  = $screen && $screen->taxonomy ? $screen->taxonomy : ( isset( $_REQUEST['taxonomy'] ) ? wc_sanitize_taxonomy_name( wp_unslash( $_REQUEST['taxonomy'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- column list only.
		$attribute = $taxonomy ? self::attribute_of( $taxonomy ) : null;
		if ( ! $attribute || ! in_array( $attribute['kind'], self::PREVIEW_KINDS, true ) ) {
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'cb' === $key ) {
				$out['ssw_preview'] = __( 'Preview', 'smart-swatches' );
			}
		}
		return isset( $out['ssw_preview'] ) ? $out : array( 'ssw_preview' => __( 'Preview', 'smart-swatches' ) ) + $out;
	}

	/**
	 * Preview cell: the term's swatch chip.
	 *
	 * @param string $content Content.
	 * @param string $column  Column.
	 * @param int    $term_id Term id.
	 * @return string
	 */
	public static function column( $content, $column, $term_id ) {
		if ( 'ssw_preview' !== $column ) {
			return $content;
		}
		$term = get_term( $term_id );
		if ( ! $term || is_wp_error( $term ) ) {
			return $content;
		}
		return self::chip( TermSwatch::get( $term_id, $term->taxonomy ), $term->name );
	}

	/**
	 * A swatch chip (28 px): colour, two-tone split, image, or the empty grey disc.
	 *
	 * @param array  $swatch TermSwatch::get().
	 * @param string $name   Term name.
	 * @return string
	 */
	public static function chip( array $swatch, $name ) {
		if ( '' !== $swatch['image'] ) {
			return '<span class="ssw-chip is-image" role="img" aria-label="' . esc_attr( $name ) . '" style="' . esc_attr( 'background-image:url("' . TermSwatch::css_url( $swatch['image'] ) . '")' ) . '"></span>';
		}
		if ( '' === $swatch['color'] ) {
			return '<span class="ssw-chip is-empty" role="img" aria-label="' . esc_attr__( 'No swatch', 'smart-swatches' ) . '"></span>';
		}
		$background = '' !== $swatch['color2']
			? 'linear-gradient(135deg,' . $swatch['color'] . ' 50%,' . $swatch['color2'] . ' 50%)'
			: $swatch['color'];
		return '<span class="ssw-chip is-colour" role="img" aria-label="' . esc_attr( $name ) . '" style="background:' . esc_attr( $background ) . '"></span>';
	}


	/**
	 * The current term screen's attribute (Configure terms or Edit term), or null.
	 *
	 * @param string $hook_suffix Admin page hook.
	 * @return array|null
	 */
	private static function current_attribute( $hook_suffix ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only screen detection.
		if ( in_array( $hook_suffix, array( 'edit-tags.php', 'term.php' ), true ) && isset( $_GET['taxonomy'] ) ) {
			// Not sanitize_key(): it strips non-ASCII, so a `pa_סירוס` taxonomy would become `pa_`.
			$taxonomy = wc_sanitize_taxonomy_name( wp_unslash( $_GET['taxonomy'] ) );
			return taxonomy_is_product_attribute( $taxonomy ) ? self::attribute_of( $taxonomy ) : null;
		}
		// phpcs:enable
		return null;
	}

	/**
	 * Enqueue the term screens' scripts.
	 *
	 * @param string $hook_suffix Admin page hook.
	 */
	public static function enqueue( $hook_suffix ) {
		$attribute = self::current_attribute( $hook_suffix );
		if ( ! $attribute ) {
			return;
		}
		wp_enqueue_media();
		Assets::enqueue(
			'admin/terms',
			array(
				'attribute' => $attribute,
				'parts'     => self::parts( $attribute ),
				'restPath'  => '/' . SettingsController::REST_NAMESPACE . '/attributes/' . $attribute['id'] . '/terms',
				'termsUrl'  => admin_url( 'edit-tags.php?taxonomy=' . $attribute['slug'] . '&post_type=product' ),
				'editing'   => 'term.php' === $hook_suffix,
			)
		);
	}


	/**
	 * `admin_body_class`.
	 *
	 * @param string $classes Classes.
	 * @return string
	 */
	public static function body_class( $classes ) {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && $screen->taxonomy && taxonomy_is_product_attribute( $screen->taxonomy ) ) {
			return $classes . ' ssw-terms-screen';
		}
		return $classes;
	}
}
