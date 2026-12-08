<?php
/**
 * robots.txt rules that mirror the gate's policy (polite bots stop asking;
 * impolite ones get blocked by the gate anyway).
 *
 * @package CrawlBrake
 */

defined( 'ABSPATH' ) || exit;

/**
 * Robots rules.
 */
class CrawlBrake_Robots {

	/**
	 * Hook.
	 */
	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'filter' ), 20, 2 );
	}

	/**
	 * Append rules.
	 *
	 * @param string $output Existing robots.txt.
	 * @param bool   $public Whether the site is public.
	 * @return string
	 */
	public static function filter( $output, $public ) {
		$settings = CrawlBrake_Settings::all();
		if ( ! $public || empty( $settings['robots_rules'] ) ) {
			return $output;
		}
		return rtrim( (string) $output ) . "\n\n" . self::rules( $settings ) . "\n";
	}

	/**
	 * Build rules text.
	 *
	 * @param array $settings Settings.
	 * @return string
	 */
	public static function rules( array $settings ) {
		$lines   = array( '# CrawlBrake: keep crawlers away from expensive, uncacheable URLs' );
		$lines[] = 'User-agent: *';
		foreach ( self::expensive_disallows( $settings ) as $rule ) {
			$lines[] = 'Disallow: ' . $rule;
		}

		foreach ( array( 'ai_training', 'ai_search', 'seo' ) as $cat ) {
			if ( 'block' !== $settings[ 'policy_' . $cat ] ) {
				continue;
			}
			$tokens = CrawlBrake_Bots::robot_tokens_for( $cat );
			if ( ! $tokens ) {
				continue;
			}
			$lines[] = '';
			$lines[] = '# CrawlBrake: ' . $cat;
			foreach ( $tokens as $token ) {
				$lines[] = 'User-agent: ' . $token;
			}
			$lines[] = 'Disallow: /';
		}

		return implode( "\n", $lines );
	}

	/**
	 * Disallow patterns for enabled protections.
	 *
	 * @param array $settings Settings.
	 * @return string[]
	 */
	public static function expensive_disallows( array $settings ) {
		$rules = array();
		if ( ! empty( $settings['protect_cart'] ) ) {
			$rules[] = '/*?*add-to-cart=';
			$rules[] = '/*?*add_to_wishlist=';
			$rules[] = '/*?*remove_item=';
			$rules[] = '/*?*wc-ajax=';
			$rules[] = '/wp-json/wc/store/';
			foreach ( CrawlBrake_Request::woo_page_paths() as $path ) {
				$rules[] = $path;
			}
		}
		if ( ! empty( $settings['protect_filters'] ) ) {
			foreach ( array( 'filter_', 'query_type_', 'orderby=', 'min_price=', 'max_price=', 'rating_filter=' ) as $p ) {
				$rules[] = '/*?*' . $p;
			}
		}
		if ( ! empty( $settings['protect_search'] ) ) {
			$rules[] = '/*?s=';
			$rules[] = '/*&s=';
			$rules[] = '/search/';
		}
		if ( ! empty( $settings['protect_comments'] ) ) {
			$rules[] = '/*?*replytocom=';
		}
		return array_values( array_unique( $rules ) );
	}
}
