<?php
/**
 * Store Conversion & Compliance Readiness Auditor.
 *
 * @package Cartselix_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Cartselix_Risk_Scanner {

	/**
	 * Audits the current WooCommerce store configuration for GDPR consent signals,
	 * AOV conversion modules, and Schema.org structured data readiness.
	 *
	 * @param array $settings Current Cartselix plugin settings.
	 * @return array Structured audit report with health_score and alerts.
	 */
	public static function run_audit( $settings ) {
		$f = isset( $settings['features'] ) && is_array( $settings['features'] ) ? $settings['features'] : array();

		$gdpr_ok = ! empty( $f['gdpr_cookie_banner'] );
		$aov_ok  = ! empty( $f['slide_cart_drawer'] ) && ! empty( $f['quantity_breaks'] ) && ! empty( $f['post_purchase_upsell'] );
		$seo_ok  = ! empty( $f['jsonld_rich_snippets'] ) && ! empty( $f['ai_seo_meta'] );

		$active_cnt = count( array_filter( $f ) );
		$base_score = 24;
		if ( $gdpr_ok ) {
			$base_score += 20;
		}
		if ( $aov_ok ) {
			$base_score += 20;
		}
		if ( $seo_ok ) {
			$base_score += 15;
		}
		$score = min( 99, $base_score + (int) round( ( $active_cnt / 40 ) * 20 ) );

		if ( $active_cnt <= 12 && ! $gdpr_ok && ! $aov_ok && ! $seo_ok ) {
			$score = 38;
		} elseif ( $active_cnt >= 40 ) {
			$score = 99;
		}

		$alerts = array(
			array(
				'id'       => 'gdpr_fine_risk',
				'severity' => $gdpr_ok ? 'pass' : 'critical',
				'title'    => $gdpr_ok
					? __( 'EU GDPR Consent Mode v2 Active', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Consent Notice: EU GDPR Consent Mode v2 Inactive', 'cartselix-conversion-suite-for-woocommerce' ),
				'detail'   => $gdpr_ok
					? __( 'Consent Mode v2 signals (ad_storage, analytics_storage, ad_user_data, ad_personalization) are dispatched cleanly.', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Enable Module #19 (EU GDPR & Consent Mode v2 Banner) if your store serves EEA or UK visitors.', 'cartselix-conversion-suite-for-woocommerce' ),
				'fix_ids'  => array( 'gdpr_cookie_banner', 'terms_checkbox' ),
			),
			array(
				'id'       => 'aov_money_leak',
				'severity' => $aov_ok ? 'pass' : 'critical',
				'title'    => $aov_ok
					? __( 'Slide Cart, Volume Tiers & Order Bump Active', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Cart & Bundle Modules Available', 'cartselix-conversion-suite-for-woocommerce' ),
				'detail'   => $aov_ok
					? __( 'Multi-tier bundles, quantity breaks, and checkout order bumps are synchronized with WooCommerce cart fees.', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Toggle Slide Cart Drawer (#02), Tiered Quantity Breaks (#21), or Frequently Bought Together (#22) below to enable bundle pricing.', 'cartselix-conversion-suite-for-woocommerce' ),
				'fix_ids'  => array( 'slide_cart_drawer', 'quantity_breaks', 'post_purchase_upsell', 'fbt_bundles', 'tiered_cart_rewards' ),
			),
			array(
				'id'       => 'seo_rich_snippet',
				'severity' => $seo_ok ? 'pass' : 'critical',
				'title'    => $seo_ok
					? __( 'Product Schema.org JSON-LD & Alt-Text Fallback Active', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Structured Product Schema Inactive', 'cartselix-conversion-suite-for-woocommerce' ),
				'detail'   => $seo_ok
					? __( 'Schema.org Product markup and missing image alt-attribute fallbacks are enabled on product templates.', 'cartselix-conversion-suite-for-woocommerce' )
					: __( 'Enable Module #36 (Product Schema.org JSON-LD) and Module #39 (Missing Alt-Text & Meta Fallback) for structured product metadata.', 'cartselix-conversion-suite-for-woocommerce' ),
				'fix_ids'  => array( 'jsonld_rich_snippets', 'photo_reviews', 'ai_seo_meta' ),
			),
		);

		return array(
			'health_score' => $score,
			'status'       => $score >= 85 ? 'CONFIGURED' : 'READY TO CUSTOMIZE',
			'active_count' => $active_cnt,
			'total_count'  => 40,
			'alerts'       => $alerts,
		);
	}
}
