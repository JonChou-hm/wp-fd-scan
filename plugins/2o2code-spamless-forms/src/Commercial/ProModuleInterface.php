<?php
/**
 * Commercial module contract.
 *
 * @package ZeroSpamForms
 */

namespace TwoOTwoCode\ZeroSpamForms\Commercial;

use TwoOTwoCode\ZeroSpamForms\Commercial\Licensing\LicenseProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Contract for future commercial modules.
 */
interface ProModuleInterface {
	/**
	 * Register a future commercial module.
	 *
	 * @param FeatureRegistry          $feature_registry Feature registry.
	 * @param LicenseProviderInterface $license_provider License provider.
	 */
	public function register( FeatureRegistry $feature_registry, LicenseProviderInterface $license_provider ): void;
}
