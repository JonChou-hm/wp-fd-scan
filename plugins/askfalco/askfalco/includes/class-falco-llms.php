<?php
/**
 * /llms.txt and /llms-full.txt at the site root.
 *
 * AI crawlers look for llms.txt at the root of the domain; a WordPress page
 * at /llms-txt/ is not found. Falco keeps two pages (slugs llms-txt and
 * full-llms-txt) up to date at every publication; this class serves their
 * content as text/plain at the root.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Falco_Llms {

	const MAP = array(
		'llms.txt'      => 'llms-txt',
		'llms-full.txt' => 'full-llms-txt',
	);

	public static function init() {
		add_action( 'init', array( __CLASS__, 'add_rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		// WordPress would answer /llms.txt with a 301 to /llms.txt/ (canonical
		// trailing slash): crawlers asking for the file never got it.
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_trailing_slash' ) );
	}

	/** The path asked for, when it is one of our two files; '' otherwise. */
	private static function requested_file() {
		$which = get_query_var( 'falco_llms' );
		// Only through the rewrite rule: with "Plain" permalinks the web server
		// answers /llms.txt itself, before WordPress runs (and Falco does not
		// connect such sites, see Falco_Connection::handle_connect()).
		return ( $which && isset( self::MAP[ $which ] ) ) ? $which : '';
	}

	public static function no_trailing_slash( $redirect_url ) {
		return self::requested_file() ? false : $redirect_url;
	}

	public static function add_rewrite() {
		add_rewrite_rule( '^llms\.txt$', 'index.php?falco_llms=llms.txt', 'top' );
		add_rewrite_rule( '^llms-full\.txt$', 'index.php?falco_llms=llms-full.txt', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = 'falco_llms';
		return $vars;
	}

	public static function serve() {
		$which = self::requested_file();
		if ( ! $which ) {
			return;
		}
		if ( '1' !== get_option( 'falco_llms_enabled', '1' ) ) {
			// Switch off: a plain 404. Returning would let WordPress render
			// the front page with 200 for an unknown query var.
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
			return;
		}

		$page = get_page_by_path( self::MAP[ $which ], OBJECT, 'page' );
		if ( ! $page || 'publish' !== $page->post_status ) {
			status_header( 404 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo "llms.txt not generated yet.\n";
			exit;
		}

		$content = $page->post_content;
		$content = preg_replace( '/^\s*<pre[^>]*>/i', '', $content );
		$content = preg_replace( '/<\/pre>\s*$/i', '', $content );
		$content = html_entity_decode( wp_strip_all_tags( $content ), ENT_QUOTES, 'UTF-8' );

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Cache-Control: public, max-age=3600' );
		echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text body, tags stripped above
		exit;
	}
}
