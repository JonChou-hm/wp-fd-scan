<?php
/**
 * The built in manual.
 *
 * The text lives in /docs as one Markdown file per locale, so a translator
 * only has to copy a file and write; no code and no gettext tooling.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the help page.
 */
class CounterPOS_Help {

	const SLUG = 'counter-pos-help';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Load the shared stylesheet on this page.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}
		wp_enqueue_style( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.css', array(), COUNTERPOS_VERSION );
	}

	/**
	 * The documentation file for the current language.
	 *
	 * Falls back the same way the translations do: exact locale, then any
	 * regional variant of the same language, then English.
	 *
	 * @return string Absolute path, or an empty string.
	 */
	public static function file() {
		$map    = COUNTERPOS_DIR . 'docs/';
		$locale = determine_locale();

		$kandidaten = array( $locale );
		if ( strlen( $locale ) > 2 ) {
			$kandidaten[] = substr( $locale, 0, 2 );
		}
		$kandidaten[] = 'en_US';

		foreach ( $kandidaten as $naam ) {
			if ( is_readable( $map . $naam . '.md' ) ) {
				return $map . $naam . '.md';
			}
		}

		// A two letter file for the same language, such as nl.md for nl_BE.
		if ( function_exists( 'glob' ) ) {
			foreach ( (array) glob( $map . substr( $locale, 0, 2 ) . '*.md' ) as $gevonden ) {
				return $gevonden;
			}
		}

		return '';
	}

	/**
	 * Turn the small Markdown subset used in the docs into HTML.
	 *
	 * Deliberately not a full parser: headings, paragraphs, lists, bold,
	 * inline code, links and rules are all the manual needs, and anything
	 * else would be one more thing to get wrong with untrusted text.
	 *
	 * @param string $tekst Markdown source.
	 * @return string Safe HTML.
	 */
	public static function render( $tekst ) {
		$uit    = '';
		$lijst  = false;
		$regels = preg_split( '/\r\n|\r|\n/', (string) $tekst );

		foreach ( $regels as $regel ) {
			$kaal = trim( $regel );

			if ( '' === $kaal ) {
				if ( $lijst ) {
					$uit  .= "</ul>\n";
					$lijst = false;
				}
				continue;
			}

			if ( '---' === $kaal ) {
				if ( $lijst ) {
					$uit  .= "</ul>\n";
					$lijst = false;
				}
				$uit .= "<hr>\n";
				continue;
			}

			if ( preg_match( '/^(#{1,4})\s+(.*)$/', $kaal, $m ) ) {
				if ( $lijst ) {
					$uit  .= "</ul>\n";
					$lijst = false;
				}
				$niveau = min( 4, strlen( $m[1] ) ) + 1;
				$uit   .= '<h' . $niveau . '>' . self::inline( $m[2] ) . '</h' . $niveau . ">\n";
				continue;
			}

			if ( preg_match( '/^[-*]\s+(.*)$/', $kaal, $m ) ) {
				if ( ! $lijst ) {
					$uit  .= "<ul>\n";
					$lijst = true;
				}
				$uit .= '<li>' . self::inline( $m[1] ) . "</li>\n";
				continue;
			}

			if ( $lijst ) {
				$uit  .= "</ul>\n";
				$lijst = false;
			}
			$uit .= '<p>' . self::inline( $kaal ) . "</p>\n";
		}

		if ( $lijst ) {
			$uit .= "</ul>\n";
		}

		return $uit;
	}

	/**
	 * Bold, code and links inside a line.
	 *
	 * @param string $tekst One line of Markdown.
	 * @return string Safe HTML.
	 */
	private static function inline( $tekst ) {
		$veilig = esc_html( $tekst );

		$veilig = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $veilig );
		$veilig = preg_replace( '/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $veilig );
		// After bold, or this would eat the asterisks of bold text.
		$veilig = preg_replace( '/(?<![\w*])\*([^*\n]+)\*(?![\w*])/', '<em>$1</em>', $veilig );
		$veilig = preg_replace_callback(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			static function ( $m ) {
				return '<a href="' . esc_url( $m[2] ) . '" target="_blank" rel="noopener">' . $m[1] . '</a>';
			},
			$veilig
		);

		return $veilig;
	}

	/**
	 * The page.
	 */
	public static function page() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to use the till.', 'tillbon' ) );
		}

		$bestand = self::file();
		?>
		<div class="wrap cp-wrap">
			<?php // Notices from other plugins go above this line instead of inside our header. ?>
			<hr class="wp-header-end">
			<div class="cp-top">
				<h1 class="cp-title"><?php esc_html_e( 'Tillbon manual', 'tillbon' ); ?></h1>
				<span class="cp-status">v<?php echo esc_html( COUNTERPOS_VERSION ); ?></span>
			</div>

			<div class="cp-doc">
				<?php
				if ( $bestand ) {
					// The file ships with the plugin and is rendered through a
					// parser that escapes everything first.
					echo wp_kses_post( self::render( file_get_contents( $bestand ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				} else {
					echo '<p>' . esc_html__( 'The manual could not be found.', 'tillbon' ) . '</p>';
				}
				?>
			</div>
		</div>
		<?php
	}
}
