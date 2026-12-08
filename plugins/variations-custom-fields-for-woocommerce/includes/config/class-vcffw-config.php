<?php
/**
 * Define the config const
 *
 * @since      1.0.0
 *
 * @package    VCffw
 * @subpackage VCffw\Config
 */

namespace VCffw\Config;

// If this file is called directly, abort.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Vcffw_Config {

	const PLUGIN_NAME = 'Vcffw';
	const PLUGIN_VERSION = '1.0';
	const WC_MIN_PLUGIN_VERSION = '1.0';
	const WC_TAB_NAME = 'test';
}
