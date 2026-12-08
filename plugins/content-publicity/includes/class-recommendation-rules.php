<?php
/**
 * Maps scan signals to recommendation card visibility.
 *
 * @package ContentVisibility
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Recommendation display rules engine.
 */
final class Content_Visibility_Recommendation_Rules {

	public const MODE_CONTEXTUAL = 'contextual';
	public const MODE_NEUTRAL    = 'neutral';

	/**
	 * @return array<string, list<string>>
	 */
	private static function card_flag_map(): array {
		return array(
			Content_Visibility_Recommendations::CARD_AI_LIVE_CHAT => array(
				'missing_faqs',
				'weak_support_content',
				'repeated_buyer_questions',
				'product_questions',
				'visitor_answer_gaps',
			),
			Content_Visibility_Recommendations::CARD_TURBO => array(
				'performance_visibility',
				'heavy_pages',
				'slow_content',
				'large_media',
				'render_blocking_assets',
				'crawl_accessibility_page_weight',
			),
			Content_Visibility_Recommendations::CARD_WOO_TOOLBOX => array(
				'product_pages_detected',
				'checkout_content_detected',
				'cart_pages_detected',
				'product_faqs_detected',
				'store_content_gaps',
			),
		);
	}

	/**
	 * Evaluates which cards to show and which heading to use.
	 *
	 * @param list<string> $flags Scan signal identifiers.
	 * @return array{
	 *     mode: string,
	 *     heading: string,
	 *     cards: list<array{id: string, title: string, description: string, url: string, button_text: string}>
	 * }
	 */
	public static function evaluate( array $flags, bool $woocommerce_active ): array {
		$all_cards     = Content_Visibility_Recommendations::get_all_cards();
		$flag_lookup   = array_fill_keys( $flags, true );
		$matching_ids  = array();

		foreach ( self::card_flag_map() as $card_id => $card_flags ) {
			foreach ( $card_flags as $flag ) {
				if ( isset( $flag_lookup[ $flag ] ) ) {
					$matching_ids[] = $card_id;
					break;
				}
			}
		}

		if ( $woocommerce_active ) {
			$matching_ids[] = Content_Visibility_Recommendations::CARD_WOO_TOOLBOX;
		}

		$matching_ids = array_values( array_unique( $matching_ids ) );

		if ( empty( $matching_ids ) ) {
			return array(
				'mode'    => self::MODE_NEUTRAL,
				'heading' => __( 'Other Free and Paid Tools from Sitetrail', 'content-publicity' ),
				'cards'   => array_values( $all_cards ),
			);
		}

		$cards = array();

		foreach ( $matching_ids as $card_id ) {
			if ( isset( $all_cards[ $card_id ] ) ) {
				$cards[] = $all_cards[ $card_id ];
			}
		}

		return array(
			'mode'    => self::MODE_CONTEXTUAL,
			'heading' => __( 'Recommended Sitetrail Tools', 'content-publicity' ),
			'cards'   => $cards,
		);
	}
}
