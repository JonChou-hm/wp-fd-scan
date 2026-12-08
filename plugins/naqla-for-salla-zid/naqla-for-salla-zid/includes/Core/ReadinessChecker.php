<?php
/**
 * Post-Migration GCC & Saudi Store Launch Readiness Auditor.
 *
 * Audits SSL, GCC currency, Arabic RTL, permalinks, WebP support, VAT/Taxes, and regional payment gateways.
 *
 * @package NaqlaSallaZid\Core
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReadinessChecker {

	/**
	 * Run 7 essential post-migration checks for Saudi & GCC WooCommerce stores.
	 *
	 * @return array{score: int, checks: array<int, array{id: string, title: string, pass: bool, detail: string}>}
	 */
	public static function audit(): array {
		$checks = array();

		// 1. HTTPS SSL.
		$ssl      = is_ssl() || str_starts_with( home_url(), 'https://' );
		$checks[] = array(
			'id'     => 'ssl',
			'title'  => __( 'HTTPS / SSL Security', 'naqla-for-salla-zid' ),
			'pass'   => $ssl,
			'detail' => $ssl ? __( 'Store runs over HTTPS.', 'naqla-for-salla-zid' ) : __( 'Enable SSL before activating Mada, Apple Pay, or Tabby.', 'naqla-for-salla-zid' ),
		);

		// 2. WooCommerce Currency.
		$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '';
		$gcc_cur  = in_array( $currency, array( 'SAR', 'AED', 'KWD', 'QAR', 'BHD', 'OMR', 'EGP', 'JOD' ), true );
		$checks[] = array(
			'id'     => 'currency',
			'title'  => __( 'Regional Store Currency', 'naqla-for-salla-zid' ),
			'pass'   => $gcc_cur,
			'detail' => '' !== $currency ? sprintf( '%s (%s)', $currency, $gcc_cur ? __( 'Arab/GCC currency configured', 'naqla-for-salla-zid' ) : __( 'Verify store currency in WooCommerce Settings', 'naqla-for-salla-zid' ) ) : __( 'WooCommerce inactive', 'naqla-for-salla-zid' ),
		);

		// 3. Pretty Permalinks.
		$perma    = '' !== (string) get_option( 'permalink_structure', '' );
		$checks[] = array(
			'id'     => 'permalinks',
			'title'  => __( 'SEO-Friendly Permalinks', 'naqla-for-salla-zid' ),
			'pass'   => $perma,
			'detail' => $perma ? __( 'Pretty permalinks active (required for 301 Redirects).', 'naqla-for-salla-zid' ) : __( 'Switch Permalinks from Plain to Post Name for 301 SEO Redirects.', 'naqla-for-salla-zid' ),
		);

		// 4. WebP Image Support.
		$webp     = function_exists( 'imagewebp' ) || ( class_exists( 'Imagick' ) && ! empty( \Imagick::queryFormats( 'WEBP' ) ) );
		$checks[] = array(
			'id'     => 'webp',
			'title'  => __( 'Server WebP Image Optimization', 'naqla-for-salla-zid' ),
			'pass'   => $webp,
			'detail' => $webp ? __( 'Server supports automatic WebP conversion.', 'naqla-for-salla-zid' ) : __( 'GD/Imagick WebP not detected — original JPG/PNG will be kept.', 'naqla-for-salla-zid' ),
		);

		// 5. ZipArchive for native .xlsx reading.
		$xlsx     = class_exists( 'ZipArchive' ) && function_exists( 'simplexml_load_string' );
		$checks[] = array(
			'id'     => 'xlsx',
			'title'  => __( 'Native Excel (.xlsx) Reader Support', 'naqla-for-salla-zid' ),
			'pass'   => $xlsx,
			'detail' => $xlsx ? __( 'ZipArchive & SimpleXML enabled — raw Salla/Zid Excel files ready.', 'naqla-for-salla-zid' ) : __( 'Enable PHP zip extension to upload .xlsx files directly (CSV works anytime).', 'naqla-for-salla-zid' ),
		);

		// 6. Taxes / VAT enabled.
		$vat_on   = 'yes' === (string) get_option( 'woocommerce_calc_taxes', 'no' );
		$checks[] = array(
			'id'     => 'vat',
			'title'  => __( 'VAT / Tax Calculation (15% KSA / 5% UAE)', 'naqla-for-salla-zid' ),
			'pass'   => $vat_on,
			'detail' => $vat_on ? __( 'WooCommerce Taxes enabled.', 'naqla-for-salla-zid' ) : __( 'Enable Taxes in WooCommerce if your store is VAT-registered.', 'naqla-for-salla-zid' ),
		);

		// 7. Payment Gateways active.
		$gateways_ok = false;
		$gw_names    = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->get_available_payment_gateways() as $gw ) {
				$gw_names[] = $gw->get_title();
			}
			$gateways_ok = count( $gw_names ) > 0;
		}
		$checks[] = array(
			'id'     => 'gateways',
			'title'  => __( 'Active Payment Gateways', 'naqla-for-salla-zid' ),
			'pass'   => $gateways_ok,
			'detail' => $gateways_ok ? implode( ', ', array_slice( $gw_names, 0, 4 ) ) : __( 'Configure Moyasar, Tap, PayTabs, Tabby, Tamara, or COD before launch.', 'naqla-for-salla-zid' ),
		);

		$passed = count( array_filter( $checks, static fn( array $c ): bool => $c['pass'] ) );
		$score  = (int) round( ( $passed / count( $checks ) ) * 100 );

		return array(
			'score'  => $score,
			'checks' => $checks,
		);
	}
}
