<?php
/**
 * Text domain for translation.
 *
 * @since      1.0.0
 *
 * @package    VCffw
 * @subpackage VCffw\Core
 */

namespace VCffw\Core;

class Vcffw_I18n {


	/**
	 * Text domain for translation.
	 *
	 * @since    1.0.0
	 */
	public function vcffw_load_plugin_textdomain() {

		vcffw_load_plugin_textdomain(
			'vcffw',
			false,
			WP360VIEW_PLUGIN_DIR . '/languages/'
		);
	}
}
