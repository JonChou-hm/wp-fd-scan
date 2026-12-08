<?php
/**
 * Locally bundled Sitetrail product recommendation cards.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recommendation card registry and toolkit presentation.
 */
final class Content_Visibility_Recommendations {

	public const CARD_STUDIO        = 'sitetrail-studio';
	public const CARD_AI_LIVE_CHAT    = 'ai-live-chat-pro';
	public const CARD_TURBO           = 'sitetrail-turbo';
	public const CARD_WOO_TOOLBOX     = 'woo-toolbox';

	public const BADGE_FOR_SITE = 'site';
	public const BADGE_FOR_SCAN = 'scan';

	/**
	 * @return array<string, array{id: string, title: string, description: string, url: string, button_text: string, icon: string}>
	 */
	public static function get_all_cards(): array {
		$cards = array(
			self::CARD_STUDIO       => array(
				'id'          => self::CARD_STUDIO,
				'title'       => __( 'PR, SEO & AI Search Studio', 'content-publicity' ),
				'description' => __(
					'Plan and organize PR, SEO, and AI search campaigns from your WordPress dashboard.',
					'content-publicity'
				),
				'url'         => 'https://www.sitetrail.com/plugins/studio/',
				'button_text' => __( 'View Sitetrail Studio', 'content-publicity' ),
				'video_url'   => 'https://www.youtube.com/watch?v=lfnPqJJ_4_I',
				'icon'        => 'dashicons-edit-page',
			),
			self::CARD_AI_LIVE_CHAT => array(
				'id'          => self::CARD_AI_LIVE_CHAT,
				'title'       => __( 'AI Live Chat PRO', 'content-publicity' ),
				'description' => __(
					'Turn your website knowledge into a self-hosted AI assistant for WordPress and WooCommerce visitors.',
					'content-publicity'
				),
				'url'         => 'https://www.sitetrail.com/plugins/ai-live-chat-pro/',
				'button_text' => __( 'View AI Live Chat PRO', 'content-publicity' ),
				'icon'        => 'dashicons-format-chat',
			),
			self::CARD_TURBO      => array(
				'id'          => self::CARD_TURBO,
				'title'       => __( 'Sitetrail Turbo', 'content-publicity' ),
				'description' => __(
					'Improve performance, caching and Core Web Vitals so important content loads faster.',
					'content-publicity'
				),
				'url'         => 'https://www.sitetrail.com/plugins/turbo/',
				'button_text' => __( 'View Sitetrail Turbo', 'content-publicity' ),
				'icon'        => 'dashicons-performance',
			),
			self::CARD_WOO_TOOLBOX => array(
				'id'          => self::CARD_WOO_TOOLBOX,
				'title'       => __( 'Woo Toolbox', 'content-publicity' ),
				'description' => __(
					'Add practical WooCommerce enhancements for product pages, checkout workflows, invoices, exports and store operations.',
					'content-publicity'
				),
				'url'         => 'https://www.sitetrail.com/plugins/woo-toolbox/',
				'button_text' => __( 'View Woo Toolbox', 'content-publicity' ),
				'icon'        => 'dashicons-cart',
			),
		);

		/**
		 * Filter recommendation cards before display.
		 *
		 * @param array<string, array<string, string>> $cards Card registry.
		 */
		return apply_filters( 'content_visibility_recommendation_cards', $cards );
	}

	/**
	 * Fixed display order for the dashboard toolkit strip.
	 *
	 * @return list<array{id: string, title: string, description: string, url: string, button_text: string, icon: string}>
	 */
	public static function get_toolkit_cards(): array {
		$all_cards = self::get_all_cards();
		$order     = array(
			self::CARD_STUDIO,
			self::CARD_AI_LIVE_CHAT,
			self::CARD_TURBO,
			self::CARD_WOO_TOOLBOX,
		);
		$cards     = array();

		foreach ( $order as $card_id ) {
			if ( isset( $all_cards[ $card_id ] ) ) {
				$cards[] = $all_cards[ $card_id ];
			}
		}

		return $cards;
	}

	/**
	 * Toolkit section heading.
	 */
	public static function get_toolkit_heading(): string {
		return __( 'Sitetrail Visibility Toolkit', 'content-publicity' );
	}

	/**
	 * Toolkit section subtitle.
	 */
	public static function get_toolkit_subtitle(): string {
		return __(
			'Optional tools from Sitetrail that help improve different parts of website visibility. Content Visibility works fully without installing anything else.',
			'content-publicity'
		);
	}

	/**
	 * Mandatory disclaimer shown with toolkit cards.
	 */
	public static function get_intro_copy(): string {
		return __(
			'These tools are optional. Content Visibility works fully without installing anything else.',
			'content-publicity'
		);
	}

	/**
	 * Builds the dashboard toolkit view with optional contextual badges.
	 *
	 * @param list<string> $flags Scan signal identifiers.
	 * @return array{
	 *     heading: string,
	 *     subtitle: string,
	 *     disclaimer: string,
	 *     cards: list<array{id: string, title: string, description: string, url: string, button_text: string, icon: string, badge: string|null, badge_label: string|null}>
	 * }
	 */
	public static function evaluate_toolkit_view( array $flags, bool $woocommerce_active ): array {
		$cards      = self::get_toolkit_cards();
		$highlights = self::resolve_toolkit_highlights( $flags, $woocommerce_active );

		foreach ( $cards as $index => $card ) {
			$card_id = (string) ( $card['id'] ?? '' );
			if ( ! isset( $highlights[ $card_id ] ) ) {
				$cards[ $index ]['badge']       = null;
				$cards[ $index ]['badge_label'] = null;
				continue;
			}

			$cards[ $index ]['badge']       = $highlights[ $card_id ]['type'];
			$cards[ $index ]['badge_label'] = $highlights[ $card_id ]['label'];
		}

		return array(
			'heading'    => self::get_toolkit_heading(),
			'subtitle'   => self::get_toolkit_subtitle(),
			'disclaimer' => self::get_intro_copy(),
			'cards'      => $cards,
		);
	}

	/**
	 * @return array<string, array{type: string, label: string}>
	 */
	private static function resolve_toolkit_highlights( array $flags, bool $woocommerce_active ): array {
		$flag_lookup = array_fill_keys( $flags, true );
		$highlights  = array();

		$ai_flags = array(
			'missing_faqs',
			'weak_support_content',
			'repeated_buyer_questions',
			'product_questions',
			'visitor_answer_gaps',
		);
		if ( self::flags_match( $flag_lookup, $ai_flags ) ) {
			$highlights[ self::CARD_AI_LIVE_CHAT ] = self::badge_for_scan();
		}

		$performance_flags = array(
			'performance_visibility',
			'heavy_pages',
			'slow_content',
			'large_media',
			'render_blocking_assets',
			'crawl_accessibility_page_weight',
		);
		if ( self::flags_match( $flag_lookup, $performance_flags ) ) {
			$highlights[ self::CARD_TURBO ] = self::badge_for_scan();
		}

		$store_flags = array(
			'product_pages_detected',
			'checkout_content_detected',
			'cart_pages_detected',
			'product_faqs_detected',
			'store_content_gaps',
		);
		if ( $woocommerce_active ) {
			$highlights[ self::CARD_WOO_TOOLBOX ] = self::badge_for_site();
		} elseif ( self::flags_match( $flag_lookup, $store_flags ) ) {
			$highlights[ self::CARD_WOO_TOOLBOX ] = self::badge_for_scan();
		}

		return $highlights;
	}

	/**
	 * @param array<string, true> $flag_lookup Active flags keyed by identifier.
	 * @param list<string>        $needles     Flag identifiers to match.
	 */
	private static function flags_match( array $flag_lookup, array $needles ): bool {
		foreach ( $needles as $flag ) {
			if ( isset( $flag_lookup[ $flag ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return array{type: string, label: string}
	 */
	private static function badge_for_site(): array {
		return array(
			'type'  => self::BADGE_FOR_SITE,
			'label' => __( 'Recommended for this site', 'content-publicity' ),
		);
	}

	/**
	 * @return array{type: string, label: string}
	 */
	private static function badge_for_scan(): array {
		return array(
			'type'  => self::BADGE_FOR_SCAN,
			'label' => __( 'Recommended for this scan', 'content-publicity' ),
		);
	}
}
