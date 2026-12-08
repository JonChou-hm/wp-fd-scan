<?php
/**
 * Custom Code module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\CustomCode;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Admin\Settings\SettingsRegistry;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Built after inspecting "Simple Custom CSS and JS", "Simple CSS", and
 * "Add Admin CSS" -- the first two are near-duplicates of each other (a
 * frontend CSS/JS editor), and the third is the same idea scoped to
 * wp-admin instead; this is one module covering all three rather than
 * three separate ones, with a much smaller surface than any of them (no
 * custom post type or per-snippet management -- one CSS field and one JS
 * field per side, matching what a single site actually needs).
 *
 * The three textarea fields deliberately do *not* use the registry's
 * default 'textarea' sanitizer (`sanitize_textarea_field()`, which runs
 * `wp_strip_all_tags()` -- it would mangle any JS containing HTML markup
 * in a string literal, e.g. `el.innerHTML = '<div>...'`). Instead they
 * use a custom sanitizer that passes the value through unchanged, the
 * same trust model WordPress core itself uses for its own Customizer
 * "Additional CSS" field (`sanitize_callback => 'wp_unslash'` -- raw
 * passthrough), and with core's same gate: that field needs `edit_css`,
 * which maps to `unfiltered_html`, so here a user without
 * `unfiltered_html` (any site admin on multisite, or everyone when
 * DISALLOW_UNFILTERED_HTML is set) can't change the code -- a save or
 * settings import keeps the stored value. Otherwise `manage_options`
 * would be enough to put arbitrary script on every page.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'custom_code';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$this->register_settings( aiou()->settings() );

		( new Feature() )->register();
	}

	/**
	 * Register the "Custom Code" tab.
	 *
	 * @param SettingsRegistry $settings The settings registry.
	 * @return void
	 */
	private function register_settings( SettingsRegistry $settings ): void {

		$settings->add_tab(
			'custom_code',
			__( 'Custom Code', 'all-in-one-utilities' ),
			__( 'Add custom CSS or JavaScript to your site, or custom CSS to wp-admin, without editing your theme.', 'all-in-one-utilities' ),
			60
		);

		$settings->add_section(
			'custom_code',
			'code',
			__( 'Custom Code', 'all-in-one-utilities' ),
			'',
			10
		);

		$raw_sanitize = static function ( string $field_id ): \Closure {
			return static function ( $value ) use ( $field_id ): string {

				if ( ! current_user_can( 'unfiltered_html' ) ) {
					return (string) aiou_get_setting( 'custom_code', 'code', $field_id, '' );
				}

				return is_string( $value ) ? $value : '';
			};
		};

		$settings->add_field(
			'custom_code',
			'code',
			new Field(
				'enabled',
				__( 'Enable custom code', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Output the custom code below', 'all-in-one-utilities' ) ),
				null, // sanitize.
				null, // doc.
				10
			)
		);

		$settings->add_field(
			'custom_code',
			'code',
			new Field(
				'frontend_css',
				__( 'Frontend CSS', 'all-in-one-utilities' ),
				'code',
				'',
				array(
					'language'    => 'css',
					'rows'        => 14,
					'label_above' => true,
					'description' => __( 'Added inside a <style> tag in the page <head>, on every frontend page.', 'all-in-one-utilities' ),
					'depends_on'  => 'enabled',
				),
				$raw_sanitize( 'frontend_css' ),
				null, // doc.
				20
			)
		);

		$settings->add_field(
			'custom_code',
			'code',
			new Field(
				'frontend_js',
				__( 'Frontend JavaScript', 'all-in-one-utilities' ),
				'code',
				'',
				array(
					'language'    => 'javascript',
					'rows'        => 14,
					'label_above' => true,
					'description' => __( 'Added inside a <script> tag just before </body>, on every frontend page.', 'all-in-one-utilities' ),
					'depends_on'  => 'enabled',
				),
				$raw_sanitize( 'frontend_js' ),
				new Doc(
					__( 'Frontend JavaScript', 'all-in-one-utilities' ),
					'', // short.
					'', // detailed.
					array(), // examples.
					array( __( 'This runs on every frontend page view for every visitor. A mistake here can break your site\'s frontend -- test on a staging site first if possible.', 'all-in-one-utilities' ) )
				),
				30
			)
		);

		$settings->add_field(
			'custom_code',
			'code',
			new Field(
				'admin_css',
				__( 'Admin area CSS', 'all-in-one-utilities' ),
				'code',
				'',
				array(
					'language'    => 'css',
					'rows'        => 14,
					'label_above' => true,
					'description' => __( 'Added inside a <style> tag in the wp-admin <head>, for every logged-in user.', 'all-in-one-utilities' ),
					'depends_on'  => 'enabled',
				),
				$raw_sanitize( 'admin_css' ),
				null, // doc.
				40
			)
		);
	}
}
