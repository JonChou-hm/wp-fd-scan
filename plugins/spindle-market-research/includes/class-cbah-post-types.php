<?php
/**
 * Research content type registration.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the plugin's seven research content types.
 *
 * Menus and the admin dashboard live in CBAH_Admin_Dashboard; public URL slugs
 * and legacy redirects live in CBAH_Legacy_Urls.
 */
class CBAH_Post_Types {

	public function register_structures() {
		
		// Research content types.
		$registries = array(
			'cbah_market_report'  => array( 'singular' => __( 'Daily Market', 'spindle-market-research' ), 'plural' => __( 'Daily Market Reports', 'spindle-market-research' ) ),
			'cbah_equity'         => array( 'singular' => __( 'Equity Research', 'spindle-market-research' ), 'plural' => __( 'Equity Research', 'spindle-market-research' ) ),
			'cbah_sector'         => array( 'singular' => __( 'Sector Report', 'spindle-market-research' ), 'plural' => __( 'Sector Reports', 'spindle-market-research' ) ),
			'cbah_macro'          => array( 'singular' => __( 'Economic & Macro', 'spindle-market-research' ), 'plural' => __( 'Economic & Macro', 'spindle-market-research' ) ),
			'cbah_corporate'      => array( 'singular' => __( 'Corporate Result', 'spindle-market-research' ), 'plural' => __( 'Corporate Results', 'spindle-market-research' ) ),
			'cbah_dividend'       => array( 'singular' => __( 'Dividend Record', 'spindle-market-research' ), 'plural' => __( 'Dividend Tracker', 'spindle-market-research' ) ),
			// Individual Bonds/Bills entries, one post per instrument, so the
			// most recent instruments can be queried directly across every
			// Daily Market Report they were entered on, instead of being tied
			// to whichever single report post is currently the latest one.
			'cbah_fixed_income'   => array( 'singular' => __( 'Fixed Income Instrument', 'spindle-market-research' ), 'plural' => __( 'Fixed Income', 'spindle-market-research' ) ),
		);

		// Register every type under the Research Hub menu.
		foreach ( $registries as $key => $props ) {
			register_post_type( $key, array(
				'labels' => array(
					'name'               => $props['plural'],
					'singular_name'      => $props['singular'],
					'all_items'          => $props['plural'], 
					/* translators: %s: content type name. */
					'add_new_item'       => sprintf( __( 'Add New %s', 'spindle-market-research' ), $props['singular'] ),
					/* translators: %s: content type name. */
					'edit_item'          => sprintf( __( 'Edit %s', 'spindle-market-research' ), $props['singular'] ),
					/* translators: %s: content type name. */
					'search_items'       => sprintf( __( 'Search %s', 'spindle-market-research' ), $props['plural'] ),
				),
				'public'             => true,
				// Explicit rather than left to the 'public' => true defaults: this
				// research content is intended to be publicly browsable, queryable,
				// included in search, and listed in nav menus/REST, same as the
				// implicit defaults, but stated outright for clarity and review.
				'publicly_queryable'  => true,
				'exclude_from_search' => false,
				'show_ui'             => true,
				'show_in_nav_menus'   => true,
				'has_archive'        => true,
				'show_in_menu'       => CBAH_Admin_Dashboard::MENU_SLUG,
				'show_in_rest'       => true,
				'supports'           => array( 'title', 'editor', 'thumbnail', 'excerpt' ),
				'rewrite'            => array( 'slug' => CBAH_Legacy_Urls::get_slug( $key ) ),
			));
		}
	}
}
