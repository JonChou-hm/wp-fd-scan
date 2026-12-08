<?php
/**
 * Uninstall handler for 2o2code Spamless Forms.
 *
 * @package ZeroSpamForms
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$twootwocode_zsf_autoload = __DIR__ . '/vendor/autoload.php';

if ( file_exists( $twootwocode_zsf_autoload ) ) {
	require_once $twootwocode_zsf_autoload;
} else {
	$twootwocode_zsf_uninstall_files = array(
		__DIR__ . '/src/Engine/SettingsSnapshot.php',
		__DIR__ . '/src/Core/Settings/SettingsRepository.php',
		__DIR__ . '/src/Logging/EventStoreInterface.php',
		__DIR__ . '/src/Logging/EventRetentionService.php',
		__DIR__ . '/src/Logging/SpamEvent.php',
		__DIR__ . '/src/Logging/OptionEventStore.php',
		__DIR__ . '/src/Core/Uninstaller.php',
	);

	foreach ( $twootwocode_zsf_uninstall_files as $twootwocode_zsf_uninstall_file ) {
		if ( file_exists( $twootwocode_zsf_uninstall_file ) ) {
			require_once $twootwocode_zsf_uninstall_file;
		}
	}
}

if ( class_exists( \TwoOTwoCode\ZeroSpamForms\Core\Uninstaller::class ) ) {
	\TwoOTwoCode\ZeroSpamForms\Core\Uninstaller::uninstall();
}
