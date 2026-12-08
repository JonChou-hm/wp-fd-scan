<?php
/**
 * Collect only local, coarse environment metadata.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

use Automattic\WooCommerce\Utilities\OrderUtil;
use Throwable;

final class SupportEnvironment {
	/** @return array<string, string> */
	public function collect(): array {
		global $wp_version;
		$values = array(
			'plugin'      => DUKKANKIT_VERSION,
			'wordpress'   => $wp_version,
			'woocommerce' => defined( 'WC_VERSION' ) ? WC_VERSION : '',
			'php'         => PHP_VERSION,
			'locale'      => get_locale(),
		);
		try {
			if ( class_exists( OrderUtil::class ) ) {
				$values['hpos'] = OrderUtil::custom_orders_table_usage_is_enabled() ? 'enabled' : 'disabled';
			}
			$post = function_exists( 'wc_get_page_id' ) ? get_post( wc_get_page_id( 'checkout' ) ) : null;
			if ( $post ) {
				$values['checkout'] = has_block( 'woocommerce/checkout', $post ) ? 'blocks' : ( has_shortcode( $post->post_content, 'woocommerce_checkout' ) ? 'classic' : 'unknown' );
			}
			$values = array_merge( $values, $this->license() );
		} catch ( Throwable $error ) {
			if ( function_exists( 'wc_get_logger' ) ) {
				wc_get_logger()->warning(
					'support_diagnostics.collection_failed',
					array(
						'source'    => 'dukkankit',
						'component' => 'support_diagnostics',
						'version'   => DUKKANKIT_VERSION,
					)
				);
			}
		}
		return SupportReport::normalize( $values );
	}

	/** @return array<string, string> */
	private function license(): array {
		$sdk    = dk_freemius();
		$result = array(
			'build'       => $sdk->is_premium() ? 'premium' : 'free',
			'plan'        => 'unknown',
			'entitlement' => 'unknown',
		);
		// get_site() and _get_license() return SDK-local records; never sync or call a plan endpoint.
		$site = $sdk->get_site();
		if ( ! is_object( $site ) ) {
			return array_merge(
				$result,
				array(
					'plan'        => 'free',
					'entitlement' => 'free',
				)
			);
		}
		$plans   = array(
			62786 => 'free',
			62787 => 'pro',
			62795 => 'business',
		);
		$license = $sdk->_get_license();
		// A historical trial must not override the installation's paid license.
		$matching_license = is_object( $license ) && (int) $license->plan_id === (int) $site->plan_id;
		$trial            = ! empty( $site->trial_plan_id ) && ! empty( $site->trial_ends ) && ( $sdk->is_trial() || ! $matching_license );
		$plan_id          = $trial ? (int) $site->trial_plan_id : (int) $site->plan_id;
		$result['plan']   = $plans[ $plan_id ] ?? 'unknown';
		if ( 'unknown' === $result['plan'] ) {
			return $result;
		}
		if ( 'free' === $result['plan'] ) {
			$result['entitlement'] = 'free';
		} elseif ( ! $site->is_active ) {
			$result['entitlement'] = 'inactive';
		} elseif ( $trial ) {
			$expires               = strtotime( $site->trial_ends . ' UTC' );
			$result['entitlement'] = false === $expires ? 'unknown' : ( $expires <= time() ? 'expired' : 'trial' );
		} elseif ( is_object( $license ) && (int) $license->plan_id === $plan_id ) {
			$expires = null === $license->expiration ? null : strtotime( $license->expiration . ' UTC' );
			if ( false !== $expires ) {
				$result['entitlement'] = null !== $expires && $expires <= time() ? 'expired' : ( $sdk->has_active_valid_license( false ) ? 'active' : 'inactive' );
			}
		}
		return $result;
	}
}
