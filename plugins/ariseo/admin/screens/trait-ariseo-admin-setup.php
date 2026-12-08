<?php
/**
 * The five-step setup.
 *
 * Part of AriSEO_Admin, kept in its own file so each screen is easy to find.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * The five-step setup.
 */
trait AriSEO_Admin_Setup {

	/**
	 * Setup steps.
	 *
	 * @return array number => label.
	 */
	public static function setup_steps() {
		return array(
			1 => __( 'Your site', 'ariseo' ),
			2 => __( 'Business details', 'ariseo' ),
			3 => __( 'Sharing', 'ariseo' ),
			4 => __( 'Old SEO data', 'ariseo' ),
			5 => __( 'Finish', 'ariseo' ),
		);
	}

	/**
	 * URL of a setup step.
	 *
	 * @param int $step Step.
	 * @return string
	 */
	public static function setup_url( $step ) {
		return admin_url( 'admin.php?page=' . self::SLUG . '&tab=setup&step=' . (int) $step );
	}

	/**
	 * Render the setup screen.
	 */
	private static function setup() {
		$steps = self::setup_steps();
		$step  = isset( $_GET['step'] ) ? absint( $_GET['step'] ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- navigation only.
		$step  = min( count( $steps ), max( 1, $step ) );

		echo '<nav class="ariseo-steps" aria-label="' . esc_attr__( 'Setup steps', 'ariseo' ) . '"><ol>';
		foreach ( $steps as $n => $label ) {
			$state = $n < $step ? 'is-done' : ( $n === $step ? 'is-current' : '' );
			echo '<li class="' . esc_attr( $state ) . '"' . ( $n === $step ? ' aria-current="step"' : '' ) . '>';
			echo $n < $step ? '<a href="' . esc_url( self::setup_url( $n ) ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label );
			echo '</li>';
		}
		echo '</ol></nav>';
		settings_errors();

		$back = $step > 1 ? '<a class="button" href="' . esc_url( self::setup_url( $step - 1 ) ) . '">' . esc_html__( 'Back', 'ariseo' ) . '</a> ' : '';
		$skip = '<a class="button-link ariseo-skip" href="' . esc_url( self::setup_url( $step + 1 ) ) . '">' . esc_html__( 'Skip this step', 'ariseo' ) . '</a>';

		if ( $step <= 3 ) {
			// Saved by options.php like every other tab; afterwards it returns to the next step.
			echo '<form method="post" action="options.php" class="ariseo-form ariseo-setup">';
			echo '<input type="hidden" name="option_page" value="' . esc_attr( self::SLUG ) . '" /><input type="hidden" name="action" value="update" />';
			wp_nonce_field( self::SLUG . '-options', '_wpnonce', false );
			echo '<input type="hidden" name="_wp_http_referer" value="' . esc_attr( wp_make_link_relative( self::setup_url( $step + 1 ) ) ) . '" />';
			if ( 1 === $step ) {
				self::identity_card();
			} elseif ( 2 === $step ) {
				self::local_card();
			} else {
				self::sharing_card();
			}
			echo '<div class="ariseo-savebar">' . $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			submit_button( __( 'Save and continue', 'ariseo' ), 'primary', 'submit', false );
			echo ' ' . $skip . '</div></form>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			return;
		}

		if ( 4 === $step ) {
			self::import_card();
			$redirects = AriSEO_Redirects::import_sources();
			if ( $redirects ) {
				self::card( __( 'Redirects', 'ariseo' ), __( 'Your old plugin also has redirects. Bring them over so old links keep working.', 'ariseo' ) );
				echo '<ul class="ariseo-list">';
				foreach ( $redirects as $source ) {
					/* translators: 1: plugin name, 2: number of redirects */
					echo '<li>' . esc_html( sprintf( _n( '%1$s: %2$s redirect', '%1$s: %2$s redirects', $source['count'], 'ariseo' ), $source['label'], number_format_i18n( $source['count'] ) ) ) . '</li>';
				}
				echo '</ul><p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG . '&tab=redirects' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Import redirects (opens in a new tab)', 'ariseo' ) . '</a></p>';
				self::end_card();
			}
			echo '<div class="ariseo-savebar">' . $back . '<a class="button button-primary" href="' . esc_url( self::setup_url( 5 ) ) . '">' . esc_html__( 'Continue', 'ariseo' ) . '</a></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			return;
		}

		self::card( __( 'Tell search engines about your site', 'ariseo' ) );
		echo '<ol class="ariseo-finish">';
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			echo '<li class="is-warn"><strong>' . esc_html__( 'Search engines are blocked.', 'ariseo' ) . '</strong> <a href="' . esc_url( admin_url( 'options-reading.php' ) ) . '">' . esc_html__( 'Change this in Settings → Reading', 'ariseo' ) . '</a></li>';
		}
		$conflicts = AriSEO_Compat::active();
		if ( $conflicts ) {
			/* translators: %s: plugin names */
			echo '<li class="is-warn"><strong>' . esc_html( sprintf( __( 'Deactivate %s when you are happy with the import.', 'ariseo' ), implode( ', ', $conflicts ) ) ) . '</strong> ' . esc_html__( 'AriSEO stays paused while another SEO plugin is active.', 'ariseo' ) . ' <a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Go to Plugins', 'ariseo' ) . '</a></li>';
		}
		if ( AriSEO_Sitemap::enabled() ) {
			$sitemap = AriSEO_Sitemap::url( 'index' );
			echo '<li>' . esc_html__( 'Your sitemap:', 'ariseo' ) . ' <code>' . esc_html( $sitemap ) . '</code> <button type="button" class="button button-small ariseo-copy" data-copy-text="' . esc_attr( $sitemap ) . '">' . esc_html__( 'Copy', 'ariseo' ) . '</button></li>';
			echo '<li>' . esc_html__( 'Add it in Google Search Console under Sitemaps, and in Bing Webmaster Tools.', 'ariseo' ) . ' <a href="https://search.google.com/search-console/sitemaps" target="_blank" rel="noopener">Google Search Console</a> · <a href="https://www.bing.com/webmasters/sitemaps" target="_blank" rel="noopener">Bing Webmaster Tools</a></li>';
		}
		echo '<li>' . esc_html__( 'Open a few important pages and fill in the SEO title, description and focus keyphrase in the AriSEO box under the editor.', 'ariseo' ) . '</li>';
		echo '</ol>';
		self::end_card();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ariseo-savebar">';
		wp_nonce_field( 'ariseo_setup_done' );
		echo '<input type="hidden" name="action" value="ariseo_setup_done" />' . $back; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		submit_button( __( 'Finish setup', 'ariseo' ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Mark setup as finished (or hidden).
	 */
	public static function setup_done() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'ariseo' ) );
		}
		check_admin_referer( 'ariseo_setup_done' );
		$skip = ! empty( $_REQUEST['skip'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- nonce checked above.
		update_option( self::SETUP_DONE, $skip ? 'hidden' : 'done', false );
		$msg = get_option( self::SETUP_DONE ) ? ( $skip ? 'setup_hidden' : 'setup_done' ) : 'setup_error';
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&ariseo_msg=' . $msg ) );
		exit;
	}
}
