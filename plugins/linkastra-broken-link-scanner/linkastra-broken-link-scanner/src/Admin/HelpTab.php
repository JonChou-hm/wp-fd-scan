<?php
/**
 * Help tab: status meanings, WP-CLI, reliable background scanning, privacy.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Cli\Command;
use Linkastra\BrokenLinkScanner\Http\LinkChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Help renderer.
 */
final class HelpTab {

	/**
	 * Render.
	 *
	 * @return void
	 */
	public function render() {
		echo '<div class="linkastra-help">';

		echo '<h2>' . esc_html__( 'What the statuses mean', 'linkastra-broken-link-scanner' ) . '</h2><dl class="linkastra-glossary">';
		foreach ( array( 'broken', 'server_error', 'blocked', 'unverified', 'redirect_ok', 'ok', 'skipped', 'ignored' ) as $status ) {
			echo '<dt><span class="linkastra-badge linkastra-badge--' . esc_attr( $status ) . '">' . esc_html( Labels::status( $status ) ) . '</span></dt><dd>' . esc_html( Labels::status_help( $status ) ) . '</dd>';
		}
		echo '</dl>';

		$this->render_cli();
		$this->render_cron();

		echo '<h2>' . esc_html__( 'Privacy', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<p>' . esc_html__( 'Linkastra runs entirely on your server. It sends no data to the plugin author or any analytics service.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<p>' . esc_html__( 'To check a link, your server sends a short request (HEAD, or a GET limited to 32 KB) to the website the link points to — the same request a visitor\'s browser would make when following it. That website sees your server\'s IP address and this User-Agent:', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<pre><code>' . esc_html( LinkChecker::user_agent() ) . '</code></pre>';
		echo '<p>' . esc_html__( 'No cookies, logins or visitor data are sent. Results are stored in your own database and deleted when you uninstall the plugin (unless you turn that off in Settings).', 'linkastra-broken-link-scanner' ) . '</p>';

		echo '</div>';
	}

	/**
	 * WP-CLI command reference.
	 *
	 * @return void
	 */
	private function render_cli() {
		$cmd  = 'wp ' . Command::NAME;
		$rows = array(
			$cmd . ' scan'                    => __( 'Start a scan and run it to completion in the terminal (add --background to queue it for WP-Cron instead).', 'linkastra-broken-link-scanner' ),
			$cmd . ' status'                  => __( 'Show the current scan and the latest counts.', 'linkastra-broken-link-scanner' ),
			$cmd . ' pause'                   => __( 'Pause the running scan.', 'linkastra-broken-link-scanner' ),
			$cmd . ' resume'                  => __( 'Resume a paused scan.', 'linkastra-broken-link-scanner' ),
			$cmd . ' cancel'                  => __( 'Cancel the running scan.', 'linkastra-broken-link-scanner' ),
			$cmd . ' recheck --status=broken' => __( 'Recheck links with a status (broken, unverified, server_error, …).', 'linkastra-broken-link-scanner' ),
			$cmd . ' report'                  => __( 'List links from the latest scan (use --status and --format=csv|json).', 'linkastra-broken-link-scanner' ),
		);

		echo '<h2>' . esc_html__( 'WP-CLI commands', 'linkastra-broken-link-scanner' ) . '</h2>';
		echo '<p>' . esc_html__( 'Run one command at a time; type each on its own line.', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<table class="widefat striped linkastra-cli"><thead><tr><th scope="col">' . esc_html__( 'Command', 'linkastra-broken-link-scanner' ) . '</th><th scope="col">' . esc_html__( 'What it does', 'linkastra-broken-link-scanner' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $command => $what ) {
			echo '<tr><td><code>' . esc_html( $command ) . '</code></td><td>' . esc_html( $what ) . '</td></tr>';
		}
		echo '</tbody></table>';
		/* translators: %s: command, e.g. "wp linkastra-scanner --help". */
		echo '<p>' . esc_html( sprintf( __( 'All options: %s', 'linkastra-broken-link-scanner' ), $cmd . ' --help' ) ) . '</p>';
	}

	/**
	 * Real-cron instructions.
	 *
	 * @return void
	 */
	private function render_cron() {
		echo '<h2>' . esc_html__( 'Reliable background scanning', 'linkastra-broken-link-scanner' ) . '</h2>';
		self::cron_instructions();
	}

	/**
	 * Real-cron instructions body (also shown on the Dashboard).
	 *
	 * @return void
	 */
	public static function cron_instructions() {
		echo '<p>' . esc_html__( 'WordPress runs scheduled tasks (WP-Cron) only when someone visits the site. On quiet sites, scans can pause for hours (they also advance while the Linkastra screen is open). Ask your host to run WordPress\' scheduled tasks every 5 minutes with a real cron job, for example:', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<pre><code>*/5 * * * * cd ' . esc_html( untrailingslashit( ABSPATH ) ) . ' &amp;&amp; wp cron event run --due-now &gt;/dev/null 2&gt;&amp;1</code></pre>';
		echo '<p>' . esc_html__( 'Then add define( \'DISABLE_WP_CRON\', true ); to wp-config.php so visits no longer trigger cron. Without WP-CLI, the cron job can request wp-cron.php instead:', 'linkastra-broken-link-scanner' ) . '</p>';
		echo '<pre><code>*/5 * * * * curl -s ' . esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ) . ' &gt;/dev/null</code></pre>';
	}
}
