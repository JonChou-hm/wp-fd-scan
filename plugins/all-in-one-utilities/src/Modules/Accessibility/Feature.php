<?php
/**
 * Accessibility behavior.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\Accessibility;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Each of the four toggles is independent -- enabling this module's
 * section never changes behavior by itself (matching the Disable
 * Unnecessary Features module's own convention).
 */
final class Feature {

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public function register(): void {

		if ( $this->enabled( 'remove_tag_cloud_titles' ) ) {
			add_filter( 'wp_generate_tag_cloud', array( $this, 'strip_tag_cloud_titles' ) );
		}

		if ( $this->enabled( 'visible_focus' ) || $this->enabled( 'underline_links' ) ) {
			add_action( 'wp_head', array( $this, 'print_css' ) );
		}

		if ( $this->enabled( 'skip_link' ) ) {
			add_action( 'wp_body_open', array( $this, 'print_skip_link' ) );
		}
	}

	/**
	 * Strip `title="..."` attributes from tag/category cloud links (added
	 * by older WordPress versions and by some themes and plugins).
	 *
	 * The cloud is a string by default but an array of links when it's
	 * requested with `format => array`, so both are handled; anything
	 * else is passed through untouched.
	 *
	 * @param mixed $cloud Generated tag cloud: HTML, or an array of link HTML.
	 * @return mixed
	 */
	public function strip_tag_cloud_titles( $cloud ) {

		$strip = static function ( $html ) {
			return is_string( $html ) ? (string) preg_replace( '/\s+title="[^"]*"/', '', $html ) : $html;
		};

		return is_array( $cloud ) ? array_map( $strip, $cloud ) : $strip( $cloud );
	}

	/**
	 * Print the CSS for whichever of the two CSS-based toggles are on.
	 *
	 * @return void
	 */
	public function print_css(): void {

		$rules = '';

		if ( $this->enabled( 'visible_focus' ) ) {
			$rules .= 'a:focus-visible, button:focus-visible, input:focus-visible, textarea:focus-visible, select:focus-visible { outline: 3px solid #2271b1 !important; outline-offset: 2px !important; }';
		}

		if ( $this->enabled( 'underline_links' ) ) {
			$rules .= ':is(.entry-content, .post-content, .wp-block-post-content) a:not(.wp-block-button__link, .button) { text-decoration: underline !important; }';
		}

		if ( '' === $rules ) {
			return;
		}

		echo '<style id="aiou-accessibility-css">' . $rules . '</style>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a fixed, hardcoded CSS string with no user input.
	}

	/**
	 * Print the skip-to-content link, first thing after <body>.
	 *
	 * Themes name their main region differently (#main, #content,
	 * #site-content, a bare <main>), and many already print a skip link
	 * of their own (block themes get one from core). So a small script
	 * points the link at the page's actual main region, giving it an id
	 * if it has none, and removes the link when the page already has a
	 * working skip link or has no main region to skip to.
	 *
	 * @return void
	 */
	public function print_skip_link(): void {
		?>
		<a class="aiou-skip-link screen-reader-text" href="#main"><?php esc_html_e( 'Skip to content', 'all-in-one-utilities' ); ?></a>
		<script>
		( function () {
			var link = document.currentScript.previousElementSibling;
			document.addEventListener( 'DOMContentLoaded', function () {
				var existing = Array.prototype.some.call( document.querySelectorAll( 'a[href^="#"]' ), function ( a ) {
					var href = a.getAttribute( 'href' );
					return a !== link && href.length > 1 && /skip/i.test( a.className + ' ' + a.textContent ) && document.getElementById( href.slice( 1 ) );
				} );
				var target = document.querySelector( 'main, [role="main"], #main, #content, #site-content' );
				if ( existing || ! target ) {
					link.remove();
					return;
				}
				if ( ! target.id ) {
					target.id = 'aiou-main-content';
				}
				if ( ! target.hasAttribute( 'tabindex' ) ) {
					target.setAttribute( 'tabindex', '-1' );
				}
				link.setAttribute( 'href', '#' + target.id );
			} );
		} )();
		</script>
		<style>.aiou-skip-link{position:absolute;left:-9999px;top:1em;z-index:100000;padding:0.8em 1.2em;background:#fff;color:#000;}.aiou-skip-link:focus{left:1em;}</style>
		<?php
	}

	/**
	 * Whether one of the toggles is on.
	 *
	 * @param string $field_id Field id.
	 * @return bool
	 */
	private function enabled( string $field_id ): bool {
		return (bool) aiou()->settings()->get_value( 'performance', 'accessibility', $field_id, 0 );
	}
}
