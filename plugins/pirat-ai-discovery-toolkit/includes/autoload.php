<?php
// Copyright (c) 2026 Ilja Hynek / P-I-R-@-T™
if (!defined('ABSPATH')) {
    exit;
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'AIST\\';

    if (strpos($class, $prefix) !== 0) {
        return;
    }

    $relative = substr($class, strlen($prefix));
	// DEV204 classes use WordPress class filenames; existing class paths remain unchanged.
	$dev204_class_files = array(
		'Core\\StorageMigration'    => 'Core\\class-storagemigration',
		'Support\\PublicExports'    => 'Support\\class-publicexports',
		'Support\\StorageHttpGuard' => 'Support\\class-storagehttpguard',
	);

	$relative = $dev204_class_files[ $relative ] ?? $relative;
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, $relative);

    if (!defined('AIST_PLUGIN_DIR')) {
        return;
    }

    $pluginDir = (string) constant('AIST_PLUGIN_DIR');
    $file = $pluginDir . 'includes' . DIRECTORY_SEPARATOR . $relative . '.php';

    if (file_exists($file)) {
        require_once $file;
    }
});
