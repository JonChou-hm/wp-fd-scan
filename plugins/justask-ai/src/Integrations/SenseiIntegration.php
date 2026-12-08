<?php

namespace ChatmanDesign\JustAskWP\Integrations;
use ChatmanDesign\JustAskWP\Core;

class SenseiIntegration {

	public static function init(): void {
		\add_action( 'plugins_loaded', [ __CLASS__, 'on_plugins_loaded' ] );
	}

	public static function on_plugins_loaded(): void {
		if ( class_exists( 'Sensei_Main' ) || class_exists( 'Sensei' ) ) {
			\add_filter( Core::prefix( 'export_excluded_post_types' ), [ __CLASS__, 'on_export_excluded_post_types' ] );
			\add_filter( Core::prefix( 'export_post_types' ), [ __CLASS__, 'on_export_post_types' ] );
		}
	} // on_plugins_loaded()

	public static function on_export_excluded_post_types( array $types ): array {
		$types[] = 'certificate';

		return $types;
	} // on_export_excluded_post_types()

	public static function on_export_post_types( array $types ): array {
		$types += [
			'lesson' => 'Lessons',
			'course' => 'Courses',
		];

		return $types;
	} // on_export_excluded_post_types()
} // class
