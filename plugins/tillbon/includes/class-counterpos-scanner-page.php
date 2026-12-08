<?php
/**
 * The scanner test screen.
 *
 * Almost every problem with a barcode till is really a problem with the
 * scanner: it sends no Enter, it sends two codes glued together, or it is
 * still set to a US keyboard so the digits arrive as punctuation. None of
 * that is visible from the till screen, where a bad scan just looks like an
 * unknown article.
 *
 * So this page shows exactly what arrived: the characters, the time between
 * the keystrokes, whether an Enter followed, and what the till makes of it
 * all. It then says what to change, and can change it. One screen that turns
 * a support call into something the shopkeeper solves alone.
 *
 * @package CounterPOS
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the scanner test page.
 */
class CounterPOS_Scanner_Page {

	const SLUG = 'counter-pos-scanner';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Load the assets on this screen only.
	 *
	 * @param string $hook Current admin page.
	 */
	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, self::SLUG ) ) {
			return;
		}

		$s = CounterPOS_Settings::all();

		wp_enqueue_style( 'counter-pos', COUNTERPOS_URL . 'assets/counterpos.css', array(), COUNTERPOS_VERSION );
		wp_enqueue_script( 'counter-pos-scan', COUNTERPOS_URL . 'assets/counterpos-scan.js', array(), COUNTERPOS_VERSION, true );
		wp_enqueue_script( 'counter-pos-scanner', COUNTERPOS_URL . 'assets/counterpos-scanner.js', array( 'counter-pos-scan' ), COUNTERPOS_VERSION, true );

		$profielen = array();
		foreach ( CounterPOS_Settings::profiles() as $sleutel => $profiel ) {
			$profielen[ $sleutel ] = array(
				'label'  => $profiel['label'],
				'suffix' => $profiel['suffix'],
				'gap'    => $profiel['gap'],
			);
		}

		wp_localize_script(
			'counter-pos-scanner',
			'counterPOSScanner',
			array(
				'root'     => esc_url_raw( rest_url( CounterPOS_REST::NS ) ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'gap'      => (int) $s['scan_gap'],
				'chunk'    => (int) $s['chunk_length'],
				'layout'   => (string) $s['keyboard_layout'],
				'profile'  => (string) $s['scanner_profile'],
				'profiles' => $profielen,
				'site'     => array(
					'plugin' => COUNTERPOS_VERSION,
					'wp'     => get_bloginfo( 'version' ),
					'locale' => determine_locale(),
				),
				'i18n'     => array(
					'waiting'      => __( 'Waiting for a scan...', 'tillbon' ),
					'received'     => __( 'What arrived', 'tillbon' ),
					'reads'        => __( 'What the till reads', 'tillbon' ),
					'length'       => __( 'Length', 'tillbon' ),
					/* translators: %d: number of characters. */
					'characters'   => __( '%d characters', 'tillbon' ),
					'ending'       => __( 'Ending', 'tillbon' ),
					'endEnter'     => __( 'Enter', 'tillbon' ),
					'endTab'       => __( 'Tab', 'tillbon' ),
					'endNone'      => __( 'nothing, closed on the pause', 'tillbon' ),
					'speed'        => __( 'Speed', 'tillbon' ),
					/* translators: 1: shortest gap in ms, 2: longest gap in ms. */
					'between'      => __( '%1$d to %2$d ms between keystrokes', 'tillbon' ),
					'article'      => __( 'Article', 'tillbon' ),
					'unknown'      => __( 'No article carries this code', 'tillbon' ),
					'checking'     => __( 'Looking it up...', 'tillbon' ),
					'allWell'      => __( 'Nothing to change. This scanner is set up correctly.', 'tillbon' ),
					'findings'     => __( 'What I notice', 'tillbon' ),
					'fixLayout'    => __( 'The digits arrived as punctuation, so the scanner is still set to a US keyboard. The till repairs this by itself, so you can carry on. Better still is to set the scanner to your own keyboard with the configuration barcode in its manual, because then every other program gets it right too.', 'tillbon' ),
					'fixMixed'     => __( 'Some characters look like a US keyboard on an AZERTY computer, but not all of them, so the automatic repair left the code alone. Set the keyboard layout in the settings to the line that matches your computer.', 'tillbon' ),
					/* translators: 1: slowest gap in ms, 2: current scan pause in ms, 3: suggested pause in ms. */
					'fixGap'       => __( 'The scanner paused up to %1$d ms between keystrokes while the scan pause is %2$d ms. A long code can be cut in half by that. Raise the pause to %3$d ms.', 'tillbon' ),
					/* translators: 1: fastest gap in ms, 2: current scan pause in ms, 3: suggested pause in ms. */
					'fixGapHigh'   => __( 'This scanner is quick: at most %1$d ms between keystrokes. The scan pause of %2$d ms is safe but makes the till wait that long after every scan. %3$d ms would feel snappier.', 'tillbon' ),
					/* translators: %s: scanner brand and model. */
					'fixSuffix'    => __( 'A %1$s normally sends an Enter after each scan and this one sent nothing. It still works, because the till closes the code off on the pause, but the setting has been changed at some point.', 'tillbon' ),
					'fixNoSuffix'  => __( 'This scanner sends no Enter. That is fine, the till does not need one.', 'tillbon' ),
					'fixSuffixOk'  => __( 'The scanner sends an Enter, so each scan is closed off immediately.', 'tillbon' ),
					/* translators: 1: number of characters that arrived, 2: the usual barcode length. */
					'fixGlued'     => __( 'This looks like two codes stuck together: %1$d characters, which is exactly twice %2$d. Lower the scan pause, or fill in %2$d as the fixed barcode length.', 'tillbon' ),
					'apply'        => __( 'Apply these settings', 'tillbon' ),
					'applying'     => __( 'Saving...', 'tillbon' ),
					'applied'      => __( 'Saved.', 'tillbon' ),
					'failed'       => __( 'That did not work. Nothing has been changed.', 'tillbon' ),
					'history'      => __( 'Earlier scans', 'tillbon' ),
					'support'      => __( 'Copy for support', 'tillbon' ),
					'copied'       => __( 'Copied.', 'tillbon' ),
				),
			)
		);
	}

	/**
	 * Render the page.
	 */
	public static function render() {
		if ( ! counterpos_can_use() ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'tillbon' ) );
		}
		?>
		<div class="wrap cp-wrap">
			<?php // Notices from other plugins go above this line instead of inside our header. ?>
			<hr class="wp-header-end">
			<h1><?php esc_html_e( 'Test your scanner', 'tillbon' ); ?></h1>
			<p class="cp-lead">
				<?php esc_html_e( 'Scan any article. Nothing is sold and nothing is changed: this screen only shows what your scanner actually sends, and tells you whether anything needs adjusting.', 'tillbon' ); ?>
			</p>

			<div id="cp-scanner-target" class="cp-panel cp-scan-target">
				<div class="cp-scan-live" id="cp-scan-live">&nbsp;</div>
				<p class="cp-scan-hint" id="cp-scan-hint"><?php esc_html_e( 'Waiting for a scan...', 'tillbon' ); ?></p>
			</div>

			<div id="cp-scanner-result" class="cp-panel" hidden></div>
			<div id="cp-scanner-findings" class="cp-panel" hidden></div>
			<div id="cp-scanner-history" class="cp-panel" hidden></div>
		</div>
		<?php
	}
}
