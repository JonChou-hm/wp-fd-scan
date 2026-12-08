<?php
/**
 * Build profile resolver.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Commercial;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the active build profile without external calls.
 */
final class BuildProfileResolver {
	/**
	 * Resolve the active profile.
	 *
	 * @param mixed $configured_profile Optional explicit profile value.
	 */
	public function resolve( $configured_profile = null ): BuildProfile {
		if ( null === $configured_profile && defined( 'TWOOTWOCODE_ZSF_BUILD_PROFILE' ) ) {
			$configured_profile = constant( 'TWOOTWOCODE_ZSF_BUILD_PROFILE' );
		}

		if ( ! is_scalar( $configured_profile ) ) {
			return BuildProfile::free();
		}

		return BuildProfile::from_string( (string) $configured_profile );
	}
}
