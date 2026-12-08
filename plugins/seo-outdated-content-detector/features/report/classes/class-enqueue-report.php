<?php

namespace SEO_OCD\features\report;

defined( 'ABSPATH' ) || exit;

class Enqueue_Report {

	public static function init(): void {
		// List all JS files related to the report feature
		$scripts = array(
			'report-table.js',
			'SEOContentDecayReport.js',
			'ReportDataManager.js',
			'ReportTableRenderer.js',
			'ReportFilterBar.js',
			'ReportTypes.js',
			'utils/ReportHelpers.js',
		);

		foreach ( $scripts as $script ) {
			\SEO_OCD\common\Enqueue::register_script( $script, array(), true );
		}

		\SEO_OCD\common\Enqueue::register_style( 'report-table.css' );
	}
}
