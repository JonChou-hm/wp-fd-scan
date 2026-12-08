<?php
/**
 * Front-end markup shared by the shortcode, the block and the Elementor widget.
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the gallery button, link, embed and the client access box.
 */
final class Photoproof_Render {

	const LAYOUTS    = array( 'grid', 'button', 'link' );
	const ALIGNMENTS = array( 'left', 'center', 'right' );

	/**
	 * Clean up attributes from any source (shortcode, block, widget).
	 *
	 * @param array $atts Raw attributes.
	 * @return array Sanitized attributes.
	 */
	public static function sanitize_atts( $atts ) {
		$atts = wp_parse_args(
			is_array( $atts ) ? $atts : array(),
			array(
				'gallery' => '',
				'layout'  => 'button',
				'label'   => '',
				'height'  => 720,
				'align'   => 'left',
				'newtab'  => 'yes',
			)
		);

		$layout = sanitize_key( (string) $atts['layout'] );
		$align  = sanitize_key( (string) $atts['align'] );
		$newtab = strtolower( sanitize_text_field( (string) $atts['newtab'] ) );

		return array(
			'gallery' => Photoproof_API::parse_gallery( $atts['gallery'] ),
			'layout'  => in_array( $layout, self::LAYOUTS, true ) ? $layout : 'button',
			'label'   => mb_substr( sanitize_text_field( (string) $atts['label'] ), 0, 80 ),
			'height'  => max( 300, min( 2000, (int) $atts['height'] ) ),
			'align'   => in_array( $align, self::ALIGNMENTS, true ) ? $align : 'left',
			'newtab'  => ! in_array( $newtab, array( 'no', 'false', '0', '' ), true ),
		);
	}

	/**
	 * Enqueue the front-end stylesheet (a few lines, only on pages that use the plugin).
	 *
	 * @return void
	 */
	public static function enqueue_style() {
		wp_enqueue_style( 'photoproof', PHOTOPROOF_URL . 'assets/css/photoproof.css', array(), PHOTOPROOF_VERSION );
	}

	/**
	 * A visible note for people who can edit the page, nothing at all for visitors.
	 *
	 * @param string $message Already translated message.
	 * @return string
	 */
	private static function editor_notice( $message ) {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return '';
		}
		self::enqueue_style();
		return '<p class="photoproof-notice">' . esc_html( $message ) . '</p>';
	}

	/**
	 * Render a gallery: embed, button or link.
	 *
	 * @param array $raw Raw attributes.
	 * @return string HTML, escaped.
	 */
	public static function gallery( $raw ) {
		$atts = self::sanitize_atts( $raw );
		if ( '' === $atts['gallery'] ) {
			return self::editor_notice( __( 'photoproof.io: choose a gallery for this block, for example [photoproof gallery="smith-wedding-ab12cd"]. Only people who can edit this page see this note.', 'proovora-client-galleries' ) );
		}

		self::enqueue_style();
		$url   = Photoproof_API::gallery_url( $atts['gallery'] );
		$label = '' !== $atts['label'] ? $atts['label'] : __( 'View your gallery', 'proovora-client-galleries' );
		$rel   = $atts['newtab'] ? ' target="_blank" rel="noopener noreferrer"' : '';

		if ( 'grid' === $atts['layout'] ) {
			$out  = '<div class="photoproof-embed">';
			$out .= '<iframe class="photoproof-embed__frame" src="' . esc_url( $url ) . '"';
			$out .= ' title="' . esc_attr( __( 'Client gallery on photoproof.io', 'proovora-client-galleries' ) ) . '"';
			$out .= ' style="height:' . (int) $atts['height'] . 'px"';
			$out .= ' loading="lazy" referrerpolicy="strict-origin-when-cross-origin"';
			$out .= ' sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-popups-to-escape-sandbox allow-downloads"></iframe>';
			$out .= '<p class="photoproof-embed__fallback"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open the gallery in a new tab', 'proovora-client-galleries' ) . '</a></p>';
			$out .= '</div>';
			return $out;
		}

		if ( 'link' === $atts['layout'] ) {
			return '<p class="photoproof-link-wrap photoproof-align-' . esc_attr( $atts['align'] ) . '"><a class="photoproof-link" href="' . esc_url( $url ) . '"' . $rel . '>' . esc_html( $label ) . '</a></p>';
		}

		return '<div class="photoproof-button-wrap photoproof-align-' . esc_attr( $atts['align'] ) . '">'
			. '<a class="photoproof-button" href="' . esc_url( $url ) . '"' . $rel . '>'
			. '<span class="photoproof-button__label">' . esc_html( $label ) . '</span>'
			. '<span class="photoproof-button__arrow" aria-hidden="true">&rarr;</span></a></div>';
	}

	/**
	 * Render the client access box: one field for a gallery link or code.
	 *
	 * @param array $raw Raw attributes: title, button, placeholder.
	 * @return string HTML, escaped.
	 */
	public static function login( $raw ) {
		$atts        = wp_parse_args(
			is_array( $raw ) ? $raw : array(),
			array(
				'title'       => '',
				'button'      => '',
				'placeholder' => '',
			)
		);
		$title       = '' !== $atts['title'] ? sanitize_text_field( (string) $atts['title'] ) : __( 'Client gallery access', 'proovora-client-galleries' );
		$button      = '' !== $atts['button'] ? sanitize_text_field( (string) $atts['button'] ) : __( 'Open gallery', 'proovora-client-galleries' );
		$placeholder = '' !== $atts['placeholder'] ? sanitize_text_field( (string) $atts['placeholder'] ) : __( 'Gallery link or code', 'proovora-client-galleries' );

		self::enqueue_style();

		$error = Photoproof_Login::current_error();
		// The first box on a page gets the id the error redirect jumps to.
		static $count = 0;
		$id           = 0 === $count ? 'photoproof-login' : 'photoproof-login-' . $count;
		++$count;

		$out  = '<div class="photoproof-login" id="' . esc_attr( $id ) . '">';
		$out .= '<form class="photoproof-login__form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$out .= '<h3 class="photoproof-login__title">' . esc_html( $title ) . '</h3>';
		if ( '' !== $error ) {
			$out .= '<p class="photoproof-login__error" role="alert">' . esc_html( $error ) . '</p>';
		}
		$out .= '<label class="photoproof-login__label" for="' . esc_attr( $id ) . '-field">' . esc_html__( 'Paste the link your photographer sent you, or type the gallery code.', 'proovora-client-galleries' ) . '</label>';
		$out .= '<input class="photoproof-login__field" type="text" id="' . esc_attr( $id ) . '-field" name="photoproof_gallery" required maxlength="300" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="' . esc_attr( $placeholder ) . '" />';
		$out .= '<input type="hidden" name="action" value="' . esc_attr( Photoproof_Login::ACTION ) . '" />';
		$out .= '<input type="hidden" name="photoproof_return" value="' . esc_attr( self::current_path() ) . '" />';
		$out .= wp_nonce_field( Photoproof_Login::ACTION, 'photoproof_nonce', true, false );
		$out .= '<button class="photoproof-button photoproof-login__submit" type="submit"><span class="photoproof-button__label">' . esc_html( $button ) . '</span><span class="photoproof-button__arrow" aria-hidden="true">&rarr;</span></button>';
		$out .= '</form></div>';
		return $out;
	}

	/**
	 * Path and query of the current page (without our own error flag), so a failed lookup can come back to it.
	 *
	 * @return string
	 */
	private static function current_path() {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) ) {
			return '/';
		}

		$uri = sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) );
		$uri = esc_url_raw( $uri );
		$uri = remove_query_arg( 'photoproof_error', $uri );

		$path  = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$query = wp_parse_url( $uri, PHP_URL_QUERY );
		$uri   = $path . ( is_string( $query ) && '' !== $query ? '?' . $query : '' );

		if ( '' === $path || '/' !== substr( $path, 0, 1 ) || 0 === strpos( $path, '//' ) ) {
			return '/';
		}

		return $uri;
	}
}
