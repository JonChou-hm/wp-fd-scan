<?php
/**
 * Suggested text for the site's privacy policy (Settings → Privacy → Policy Guide).
 *
 * @package Linkastra\BrokenLinkScanner
 */

namespace Linkastra\BrokenLinkScanner\Admin;

use Linkastra\BrokenLinkScanner\Http\LinkChecker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's privacy policy suggestion with WordPress core.
 */
final class Privacy {

	/**
	 * Hook into admin_init (the hook core documents for wp_add_privacy_policy_content).
	 *
	 * @return void
	 */
	public static function register() {
		add_action( 'admin_init', array( self::class, 'add_policy_content' ) );
	}

	/**
	 * Add the suggested text. Core shows it in the Privacy Policy Guide.
	 *
	 * @return void
	 */
	public static function add_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		wp_add_privacy_policy_content( 'Linkastra - Broken Link Scanner', self::content() );
	}

	/**
	 * Suggested policy text (HTML, escaped).
	 *
	 * @return string
	 */
	public static function content() {
		$html  = '<h2>' . esc_html__( 'Broken link checks', 'linkastra-broken-link-scanner' ) . '</h2>';
		$html .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Linkastra - Broken Link Scanner does not collect any data about your visitors or users. You may not need to add anything to your policy; the text below explains what the plugin does if you want to mention it.', 'linkastra-broken-link-scanner' ) . '</p>';
		$html .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'linkastra-broken-link-scanner' ) . ' </strong>';
		$html .= esc_html__( 'This website periodically checks the links in its published content to find broken ones. To do this, our server sends a short request to each linked website, the same request a browser makes when following a link. The linked website receives our server\'s IP address and a User-Agent that identifies this website. No information about you, your visit or your account is sent, and no cookies are used. The check results (link addresses and their status) are stored only in this website\'s database.', 'linkastra-broken-link-scanner' ) . '</p>';
		$html .= '<p class="privacy-policy-tutorial">' . esc_html__( 'User-Agent sent with each check:', 'linkastra-broken-link-scanner' ) . ' <code>' . esc_html( LinkChecker::user_agent() ) . '</code></p>';

		return $html;
	}
}
