<?php
/**
 * Field helpers for the settings screens.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Field helpers for the settings screens.
 */
trait AriSEO_Admin_Fields {

	/**
	 * Field name.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( $key ) {
		return AriSEO_Options::OPTION . '[' . $key . ']';
	}

	/**
	 * Open a card.
	 *
	 * @param string $title Title.
	 * @param string $intro Intro.
	 * @param string $id    Optional id.
	 */
	private static function card( $title, $intro = '', $id = '' ) {
		echo '<section class="ariseo-card"' . ( $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><h2>' . esc_html( $title ) . '</h2>';
		if ( $intro ) {
			echo '<p class="ariseo-intro">' . wp_kses_post( $intro ) . '</p>';
		}
	}

	/**
	 * Close a card.
	 */
	private static function end_card() {
		echo '</section>';
	}

	/**
	 * Text field row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help text.
	 * @param array  $opts  Options: vars (bool), placeholder, type, class.
	 */
	private static function text( $key, $label, $help = '', $opts = array() ) {
		$id    = 'ariseo-' . $key;
		$value = AriSEO_Options::get( $key, '' );
		$type  = isset( $opts['type'] ) ? $opts['type'] : 'text';
		echo '<div class="ariseo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- extra_attributes() escapes every value with esc_attr().
		echo '<input type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '" class="' . esc_attr( isset( $opts['class'] ) ? $opts['class'] : 'regular-text' ) . '"' . ( isset( $opts['placeholder'] ) ? ' placeholder="' . esc_attr( $opts['placeholder'] ) . '"' : '' ) . ( ! empty( $opts['vars'] ) ? ' data-ariseo-vars="1"' : '' ) . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . self::extra_attributes( $opts ) . ' />';
		if ( ! empty( $opts['vars'] ) ) {
			self::var_chips( $id );
		}
		if ( $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Optional input attributes: autocomplete, maxlength, inputmode.
	 *
	 * @param array $opts Options.
	 * @return string
	 */
	private static function extra_attributes( $opts ) {
		$out = '';
		foreach ( array( 'autocomplete', 'maxlength', 'inputmode', 'min', 'max' ) as $attr ) {
			if ( isset( $opts[ $attr ] ) ) {
				$out .= ' ' . $attr . '="' . esc_attr( (string) $opts[ $attr ] ) . '"';
			}
		}
		return $out;
	}

	/**
	 * Textarea row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 * @param array  $opts  Options: rows, vars, placeholder, code.
	 */
	private static function textarea( $key, $label, $help = '', $opts = array() ) {
		$id = 'ariseo-' . $key;
		echo '<div class="ariseo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<textarea id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" rows="' . esc_attr( isset( $opts['rows'] ) ? $opts['rows'] : 3 ) . '" class="large-text' . ( ! empty( $opts['code'] ) ? ' code' : '' ) . '"' . ( isset( $opts['placeholder'] ) ? ' placeholder="' . esc_attr( $opts['placeholder'] ) . '"' : '' ) . ( ! empty( $opts['vars'] ) ? ' data-ariseo-vars="1"' : '' ) . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . ( ! empty( $opts['disabled'] ) ? ' disabled' : '' ) . '>' . esc_textarea( (string) AriSEO_Options::get( $key, '' ) ) . '</textarea>';
		if ( ! empty( $opts['vars'] ) ) {
			self::var_chips( $id );
		}
		if ( $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Toggle row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function toggle( $key, $label, $help = '' ) {
		$id = 'ariseo-' . $key;
		echo '<div class="ariseo-field ariseo-toggle">';
		echo '<input type="hidden" name="' . esc_attr( self::name( $key ) ) . '" value="0" />';
		echo '<input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="1"' . checked( (bool) AriSEO_Options::get( $key ), true, false ) . ( $help ? ' aria-describedby="' . esc_attr( $id ) . '-help"' : '' ) . ' />';
		echo '<label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		if ( $help ) {
			echo '<p class="description" id="' . esc_attr( $id ) . '-help">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Select row.
	 *
	 * @param string $key     Key.
	 * @param string $label   Label.
	 * @param array  $choices value => label.
	 * @param string $help    Help.
	 */
	private static function select( $key, $label, $choices, $help = '' ) {
		$id      = 'ariseo-' . $key;
		$current = (string) AriSEO_Options::get( $key, '' );
		echo '<div class="ariseo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '">';
		foreach ( $choices as $value => $text ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Image picker row.
	 *
	 * @param string $key   Key.
	 * @param string $label Label.
	 * @param string $help  Help.
	 */
	private static function image( $key, $label, $help = '' ) {
		$id  = 'ariseo-' . $key;
		$val = absint( AriSEO_Options::get( $key, 0 ) );
		$src = $val ? wp_get_attachment_image_url( $val, 'medium' ) : '';
		echo '<div class="ariseo-field ariseo-image" data-ariseo-image="1"><span class="ariseo-label" id="' . esc_attr( $id ) . '-label">' . esc_html( $label ) . '</span>';
		echo '<input type="hidden" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $val ) . '" />';
		echo '<div class="ariseo-image-preview">' . ( $src ? '<img src="' . esc_url( $src ) . '" alt="" />' : '' ) . '</div>';
		echo '<button type="button" class="button ariseo-image-pick" aria-describedby="' . esc_attr( $id ) . '-label">' . esc_html__( 'Choose image', 'ariseo' ) . '</button> ';
		echo '<button type="button" class="button-link ariseo-image-clear"' . ( $val ? '' : ' hidden' ) . '>' . esc_html__( 'Remove', 'ariseo' ) . '</button>';
		if ( $help ) {
			echo '<p class="description">' . wp_kses_post( $help ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Variable chips under a template field.
	 *
	 * @param string $target Input id.
	 */
	private static function var_chips( $target ) {
		$common = array( '%title%', '%sep%', '%sitename%', '%tagline%', '%page%', '%excerpt%', '%category%', '%term%', '%author%', '%date%', '%currentyear%', '%pt_plural%' );
		$all    = AriSEO_Vars::catalogue();
		echo '<div class="ariseo-vars" data-target="' . esc_attr( $target ) . '">';
		foreach ( $common as $var ) {
			echo '<button type="button" class="ariseo-var" title="' . esc_attr( isset( $all[ $var ] ) ? $all[ $var ] : '' ) . '">' . esc_html( $var ) . '</button>';
		}
		echo '</div>';
	}
}
