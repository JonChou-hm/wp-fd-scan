<?php
/**
 * Tools > Site Health tests, and spotting other plugins that also make llms.txt.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Three Site Health tests: llms.txt is served, no other llms.txt feature is on, AI search tools can read the site.
 */
class LLMs_Ledger_Health {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'site_status_tests', array( __CLASS__, 'tests' ) );
	}

	/**
	 * Other plugins whose own llms.txt feature is switched on.
	 *
	 * @return string[] Plugin names.
	 */
	public static function conflicts() {
		$found = array();
		$yoast = get_option( 'wpseo', array() );
		if ( defined( 'WPSEO_VERSION' ) && is_array( $yoast ) && ! empty( $yoast['enable_llms_txt'] ) ) {
			$found[] = 'Yoast SEO';
		}
		$modules = get_option( 'rank_math_modules', array() );
		if ( class_exists( 'RankMath' ) && is_array( $modules ) && in_array( 'llms-txt', $modules, true ) ) {
			$found[] = 'Rank Math';
		}
		/**
		 * Filters the names of other active plugins whose llms.txt feature is on.
		 *
		 * @param string[] $found Plugin names.
		 */
		return array_values( array_unique( (array) apply_filters( 'llms_ledger_conflicts', $found ) ) );
	}

	/**
	 * Registers the tests.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public static function tests( $tests ) {
		$tests['direct']['llms_ledger_file']      = array(
			'label' => __( 'llms.txt is published', 'llms-ledger' ),
			'test'  => array( __CLASS__, 'test_file' ),
		);
		$tests['direct']['llms_ledger_conflicts'] = array(
			'label' => __( 'Only one plugin makes llms.txt', 'llms-ledger' ),
			'test'  => array( __CLASS__, 'test_conflicts' ),
		);
		$tests['direct']['llms_ledger_crawlers']  = array(
			'label' => __( 'AI search tools can read your site', 'llms-ledger' ),
			'test'  => array( __CLASS__, 'test_crawlers' ),
		);
		return $tests;
	}

	/**
	 * A result in Site Health's shape.
	 *
	 * @param string $test        Test id.
	 * @param string $status      good, recommended or critical.
	 * @param string $label       Heading.
	 * @param string $description Plain-text explanation.
	 * @param string $action_url  Link to fix it (optional).
	 * @param string $action      Link text.
	 * @return array
	 */
	private static function result( $test, $status, $label, $description, $action_url = '', $action = '' ) {
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => __( 'AI search', 'llms-ledger' ),
				'color' => 'good' === $status ? 'blue' : 'orange',
			),
			'description' => '<p>' . esc_html( $description ) . '</p>',
			'actions'     => '' !== $action_url ? sprintf( '<p><a href="%s">%s</a></p>', esc_url( $action_url ), esc_html( $action ) ) : '',
			'test'        => $test,
		);
	}

	/**
	 * The llms.txt address answers with this plugin's file.
	 *
	 * @return array
	 */
	public static function test_file() {
		$settings = LLMs_Ledger_Settings::get();
		$fix      = LLMs_Ledger_Admin::url();
		if ( empty( $settings['setup_done'] ) ) {
			return self::result( 'llms_ledger_file', 'recommended', __( 'Your llms.txt isn\'t set up yet', 'llms-ledger' ), __( 'AI assistants read llms.txt to learn what your site is about. The guided setup takes about two minutes.', 'llms-ledger' ), $fix, __( 'Set up llms.txt', 'llms-ledger' ) );
		}
		if ( empty( $settings['enabled'] ) ) {
			return self::result( 'llms_ledger_file', 'good', __( 'llms.txt is turned off', 'llms-ledger' ), __( 'You turned off the llms.txt file in LLMs Ledger. Turn it back on any time.', 'llms-ledger' ) );
		}
		switch ( LLMs_Ledger_Admin::served_by() ) {
			case 'plugin':
				return self::result( 'llms_ledger_file', 'good', __( 'Your llms.txt is published', 'llms-ledger' ), __( 'AI assistants can read a summary of your site at your llms.txt address, and it updates itself when you change your content.', 'llms-ledger' ) );
			case 'other':
				return self::result( 'llms_ledger_file', 'recommended', __( 'Something else is answering at your llms.txt address', 'llms-ledger' ), __( 'Visitors don\'t get the llms.txt this plugin builds. Usually it\'s an old llms.txt file in your site\'s main folder or another plugin\'s llms.txt feature.', 'llms-ledger' ), $fix, __( 'See what to do', 'llms-ledger' ) );
			case 'missing':
				return self::result( 'llms_ledger_file', 'recommended', __( 'Your llms.txt address shows "not found"', 'llms-ledger' ), __( 'Your web server isn\'t passing /llms.txt to WordPress, so AI assistants can\'t read it.', 'llms-ledger' ), $fix, __( 'See what to do', 'llms-ledger' ) );
			default:
				return self::result( 'llms_ledger_file', 'good', __( 'llms.txt is turned on', 'llms-ledger' ), __( 'Your site couldn\'t load its own llms.txt address to double-check it (common behind firewalls). Open it in your browser to be sure.', 'llms-ledger' ) );
		}
	}

	/**
	 * No other plugin's llms.txt feature is on.
	 *
	 * @return array
	 */
	public static function test_conflicts() {
		$others = self::conflicts();
		if ( ! $others ) {
			return self::result( 'llms_ledger_conflicts', 'good', __( 'Only one plugin makes your llms.txt', 'llms-ledger' ), __( 'No other llms.txt feature is turned on.', 'llms-ledger' ) );
		}
		return self::result(
			'llms_ledger_conflicts',
			'recommended',
			/* translators: %s: plugin names, such as Yoast SEO. */
			sprintf( __( '%s also makes an llms.txt', 'llms-ledger' ), implode( ', ', $others ) ),
			__( 'Two plugins making the same file leads to confusion about which one visitors get. Turn off the llms.txt option in the other plugin\'s settings and keep this one, or deactivate this plugin.', 'llms-ledger' )
		);
	}

	/**
	 * AI search crawlers aren't blocked by robots.txt (training crawlers are a free choice, so they're only mentioned).
	 *
	 * @return array
	 */
	public static function test_crawlers() {
		$access  = LLMs_Ledger_Crawlers::access();
		$bots    = LLMs_Ledger_Crawlers::bots();
		$search  = array();
		$unknown = true;
		foreach ( $access as $token => $state ) {
			if ( 'unknown' !== $state ) {
				$unknown = false;
			}
			if ( in_array( $state, array( 'blocked', 'blocked_here' ), true ) && 'search' === $bots[ $token ]['kind'] ) {
				$search[] = $token;
			}
		}
		$fix = LLMs_Ledger_Admin::crawlers_url();
		if ( $unknown ) {
			return self::result( 'llms_ledger_crawlers', 'good', __( 'AI crawler access couldn\'t be checked', 'llms-ledger' ), __( 'Your site couldn\'t load its own robots.txt (common behind firewalls).', 'llms-ledger' ), $fix, __( 'See AI crawlers', 'llms-ledger' ) );
		}
		if ( $search ) {
			return self::result(
				'llms_ledger_crawlers',
				'recommended',
				__( 'Some AI search tools can\'t read your site', 'llms-ledger' ),
				/* translators: %s: crawler names. */
				sprintf( __( 'Your robots.txt blocks %s. Those tools fetch pages to answer questions and link to sources, so blocking them keeps your site out of their answers. (Blocking training crawlers like GPTBot is a separate choice.)', 'llms-ledger' ), implode( ', ', $search ) ),
				$fix,
				__( 'See AI crawlers', 'llms-ledger' )
			);
		}
		return self::result( 'llms_ledger_crawlers', 'good', __( 'AI search tools can read your site', 'llms-ledger' ), __( 'Your robots.txt lets ChatGPT, Claude and Perplexity search tools read your pages.', 'llms-ledger' ), $fix, __( 'See AI crawlers', 'llms-ledger' ) );
	}
}
