<?php
/**
 * Adds a Qalyze test to Tools > Site Health > Status — a screen many admins already
 * check regularly, so the score is visible even to those who never open the
 * dashboard widget or the plugin's own settings page.
 *
 * @package Qalyze_Scanner
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Qalyze_Site_Health {

	/**
	 * Registers the Site Health test.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'register_test' ) );
	}

	/**
	 * Adds our test to the "direct" (synchronous) group.
	 *
	 * @param array $tests Existing Site Health tests.
	 * @return array
	 */
	public static function register_test( $tests ) {
		$tests['direct']['qalyze_score'] = array(
			'label' => __( 'Qalyze website score', 'qalyze-website-scanner' ),
			'test'  => array( __CLASS__, 'run_test' ),
		);
		return $tests;
	}

	/**
	 * Runs the test and returns a Site Health result array.
	 *
	 * @return array
	 */
	public static function run_test() {
		$result = array(
			'label'       => __( 'Qalyze website score', 'qalyze-website-scanner' ),
			'status'      => 'recommended',
			'badge'       => array(
				'label' => Qalyze_Branding::display_name(),
				'color' => 'blue',
			),
			'description' => '',
			'actions'     => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=qalyze-scanner' ) ),
				esc_html__( 'View full results', 'qalyze-website-scanner' )
			),
			'test'        => 'qalyze_score',
		);

		$scan_id = get_option( 'qalyze_scan_id', '' );
		if ( empty( $scan_id ) ) {
			$result['label']       = __( 'Qalyze has not scanned your site yet', 'qalyze-website-scanner' );
			$result['description'] = '<p>' . __( "Run your first scan to see your website's score for performance, security, SEO, accessibility, and legal compliance.", 'qalyze-website-scanner' ) . '</p>';
			return $result;
		}

		$scan = Qalyze_Api::get_scan( $scan_id );
		if ( is_wp_error( $scan ) || ! isset( $scan['status'] ) ) {
			$result['label']       = __( 'Could not reach Qalyze', 'qalyze-website-scanner' );
			$result['description'] = '<p>' . __( 'Qalyze could not be reached to check your score. Please try again later.', 'qalyze-website-scanner' ) . '</p>';
			return $result;
		}

		if ( 'COMPLETED' !== $scan['status'] ) {
			$result['label']       = __( 'Qalyze scan in progress', 'qalyze-website-scanner' );
			$result['description'] = '<p>' . __( 'Your latest scan is still running. Check back shortly.', 'qalyze-website-scanner' ) . '</p>';
			return $result;
		}

		$score          = isset( $scan['overallScore'] ) ? (int) $scan['overallScore'] : 0;
		$critical_count = 0;
		if ( isset( $scan['issues'] ) && is_array( $scan['issues'] ) ) {
			foreach ( $scan['issues'] as $issue ) {
				if ( isset( $issue['severity'] ) && 'CRITICAL' === $issue['severity'] ) {
					++$critical_count;
				}
			}
		}

		$result['label'] = sprintf(
			/* translators: %d: score out of 100 */
			__( 'Your Qalyze website score is %d out of 100', 'qalyze-website-scanner' ),
			$score
		);

		if ( $score >= 90 ) {
			$result['status'] = 'good';
		} elseif ( $score >= 75 ) {
			$result['status'] = 'recommended';
		} else {
			$result['status'] = 'critical';
		}

		$result['description'] = '<p>' . ( $critical_count > 0
			? esc_html(
				sprintf(
					/* translators: %d: number of critical issues found */
					_n(
						'%d critical issue was found on your site.',
						'%d critical issues were found on your site.',
						$critical_count,
						'qalyze-website-scanner'
					),
					$critical_count
				)
			)
			: esc_html__( 'No critical issues were found on your site.', 'qalyze-website-scanner' ) ) . '</p>';

		return $result;
	}
}
