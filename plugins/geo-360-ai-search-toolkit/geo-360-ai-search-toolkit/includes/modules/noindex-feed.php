<?php
/**
 * Module: keep RSS/Atom feeds out of search indexes.
 *
 * Feeds are XML and have no <head>, so the only accepted signal is the X-Robots-Tag header.
 * "follow" keeps crawlers following links in the feed.
 *
 * @package GEO_360_AI_Search_Toolkit
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends the noindex header on feed requests.
 */
function gk360_feed_noindex() {
	if ( is_feed() && ! headers_sent() ) {
		header( 'X-Robots-Tag: noindex, follow', true );
	}
}
add_action( 'template_redirect', 'gk360_feed_noindex', 1 );
