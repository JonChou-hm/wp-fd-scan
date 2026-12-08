<?php
/**
 * Feature: disable the "WordPress" spelling correction.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Content;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Stops WordPress rewriting "Wordpress" to "WordPress" in output.
 *
 * @since 0.8.0
 */
final class DisableCapitalPDangit implements FeatureInterface {

	/**
	 * Removes capital_P_dangit() from every filter Core adds it to.
	 *
	 * The priorities must match the registrations in
	 * wp-includes/default-filters.php, because remove_filter() only matches a
	 * callback at the same priority.
	 *
	 * @since 0.8.0
	 */
	public function register() {

		foreach ( array( 'the_content', 'the_title', 'wp_title', 'document_title' ) as $filter ) {
			remove_filter( $filter, 'capital_P_dangit', 11 );
		}

		remove_filter( 'comment_text', 'capital_P_dangit', 31 );
		remove_filter( 'widget_text_content', 'capital_P_dangit', 11 );
	}
}
