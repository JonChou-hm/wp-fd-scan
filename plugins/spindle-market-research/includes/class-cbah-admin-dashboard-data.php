<?php
/**
 * Research Hub dashboard data provider.
 *
 * Gathers everything the admin dashboard view needs. No HTML is generated here.
 *
 * @package SpindleMarketResearch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class CBAH_Admin_Dashboard_Data {

	/**
	 * Research content types, in dashboard order.
	 *
	 * @return string[]
	 */
	public static function get_content_types() {
		return array( 'cbah_market_report', 'cbah_equity', 'cbah_sector', 'cbah_macro', 'cbah_corporate', 'cbah_dividend', 'cbah_fixed_income' );
	}

	/**
	 * @return array{subtitle:string,tv_symbols:array,categories:array,published_this_week:int,recent_posts:WP_Query}
	 */
	public function get_data() {
		$types = self::get_content_types();

		$week_query = new WP_Query( array(
			'post_type'      => $types,
			'post_status'    => 'publish',
			'date_query'     => array( array( 'after' => '1 week ago' ) ),
			'fields'         => 'ids',
			'posts_per_page' => 1,
		) );

		$recent_posts = new WP_Query( array(
			'post_type'      => $types,
			'posts_per_page' => 6,
			'orderby'        => 'modified',
			'order'          => 'DESC',
		) );

		return array(
			'subtitle'            => $this->get_subtitle(),
			'tv_symbols'          => $this->get_tradingview_symbols(),
			'categories'          => $this->get_categories(),
			'published_this_week' => (int) $week_query->found_posts,
			'recent_posts'        => $recent_posts,
		);
	}

	/**
	 * Greeting line for the current user.
	 */
	private function get_subtitle() {
		$user = wp_get_current_user();
		$name = ! empty( $user->user_firstname ) ? $user->user_firstname : $user->display_name;
		$hour = (int) current_time( 'G' );

		if ( $hour < 12 ) {
			$greeting = __( 'Good morning', 'spindle-market-research' );
		} elseif ( $hour < 17 ) {
			$greeting = __( 'Good afternoon', 'spindle-market-research' );
		} else {
			$greeting = __( 'Good evening', 'spindle-market-research' );
		}

		return sprintf(
			/* translators: 1: greeting, 2: user name, 3: date. */
			__( '%1$s, %2$s. Your research overview for %3$s.', 'spindle-market-research' ),
			$greeting,
			$name,
			current_time( 'l, F j, Y' )
		);
	}

	/**
	 * One card per research type with its published count.
	 *
	 * @return array<string,array>
	 */
	private function get_categories() {
		$definitions = array(
			'cbah_market_report' => array( __( 'Daily Market Reports', 'spindle-market-research' ), 'dashicons-chart-bar', __( 'Daily NGX market reports, movers and file downloads.', 'spindle-market-research' ) ),
			'cbah_equity'        => array( __( 'Equity Research', 'spindle-market-research' ), 'dashicons-analytics', __( 'In-depth company and stock analysis.', 'spindle-market-research' ) ),
			'cbah_sector'        => array( __( 'Sector Reports', 'spindle-market-research' ), 'dashicons-category', __( 'Industry and sector outlooks.', 'spindle-market-research' ) ),
			'cbah_macro'         => array( __( 'Economic & Macro', 'spindle-market-research' ), 'dashicons-welcome-widgets-menus', __( 'Macroeconomic and fiscal policy overviews.', 'spindle-market-research' ) ),
			'cbah_corporate'     => array( __( 'Corporate Results', 'spindle-market-research' ), 'dashicons-portfolio', __( 'Public company earnings results.', 'spindle-market-research' ) ),
			'cbah_dividend'      => array( __( 'Dividend Tracker', 'spindle-market-research' ), 'dashicons-money-alt', __( 'Historical and upcoming dividend payouts.', 'spindle-market-research' ) ),
			'cbah_fixed_income'  => array( __( 'Fixed Income', 'spindle-market-research' ), 'dashicons-chart-area', __( 'Bond lists and Treasury Bill instruments.', 'spindle-market-research' ) ),
		);

		$categories = array();
		foreach ( $definitions as $type => $definition ) {
			$counts              = wp_count_posts( $type );
			$categories[ $type ] = array(
				'title'     => $definition[0],
				'icon'      => $definition[1],
				'desc'      => $definition[2],
				'published' => isset( $counts->publish ) ? (int) $counts->publish : 0,
			);
		}

		return $categories;
	}

	/**
	 * Ticker symbols from the latest published report only (never mixed across dates).
	 *
	 * @return array
	 */
	private function get_tradingview_symbols() {
		$movers  = ( new CBAH_Market_Analytics() )->get_latest_market_movers();
		$symbols = array();

		foreach ( array( 'gainers', 'losers' ) as $list ) {
			if ( empty( $movers[ $list ] ) || ! is_array( $movers[ $list ] ) ) {
				continue;
			}
			foreach ( array_slice( $movers[ $list ], 0, 5 ) as $row ) {
				if ( empty( $row['ticker'] ) ) {
					continue;
				}
				$symbols[] = array(
					'description' => $row['ticker'],
					'proName'     => 'NSENG:' . str_replace( ' ', '', strtoupper( trim( $row['ticker'] ) ) ),
				);
			}
		}

		return $symbols;
	}
}
