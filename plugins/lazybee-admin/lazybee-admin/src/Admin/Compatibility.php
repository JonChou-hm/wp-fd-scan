<?php
/**
 * Compatibility notices for the settings page.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Admin;

use Lazybee\Admin\Settings;
use Lazybee\Core\Settings\PageRenderer;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Detects combinations of settings that do not work the way they read.
 *
 * The rules only produce notices next to the switch that resolves them. No
 * setting is changed automatically.
 *
 * @since 0.5.0
 */
final class Compatibility {

	/**
	 * Returns the compatibility rules.
	 *
	 * `on` is a list of [ group, key, expected ] conditions that all have to
	 * hold for the rule to apply. `section` names the section that holds the
	 * switch resolving the conflict. A rule with an `inline` key is shown inside
	 * that switch's card instead of above the section.
	 *
	 * @since 0.5.0
	 *
	 * @return array<int,array> Rule definitions.
	 */
	private static function rules() {

		return array(

			/*
			 * With separate Core block assets enabled, WordPress prints one
			 * stylesheet per block and never enqueues `wp-block-library`, so
			 * dequeueing that handle has no effect.
			 */
			array(
				'id'      => 'separate-assets-block-library',
				'section' => 'performance',
				'variant' => 'info',
				// Shown in the row of the switch that has no effect.
				'inline'  => 'disable_block_library_css',
				'on'      => array(
					array( 'performance', 'enable_separate_core_block_assets', true ),
				),
				'message' => __( 'No effect while "Enable separate Core block assets" is on: WordPress then loads one stylesheet per block.', 'lazybee-admin' ),
			),

			/*
			 * The `xmlrpc_enabled` filter only gates the XML-RPC methods that
			 * need authentication. The pingback method needs none and stays
			 * reachable.
			 */
			array(
				'id'      => 'xmlrpc-pingbacks',
				'section' => 'security',
				'variant' => 'warning',
				'on'      => array(
					array( 'security', 'disable_xmlrpc', true ),
					array( 'security', 'disable_pingbacks', false ),
				),
				'message' => __( 'Disabling XML-RPC does not stop pingbacks. The pingback method needs no authentication and stays reachable. Enable "Disable pingbacks" too if that is what you intended.', 'lazybee-admin' ),
			),

		);
	}

	/**
	 * Returns the notice a switch currently carries.
	 *
	 * Uses the same rules and conditions as the section notices and returns the
	 * applying rule whose `inline` key names the switch.
	 *
	 * @since 0.17.0
	 *
	 * @param string $section Section key.
	 * @param string $key     Setting key within the section.
	 * @return array{message:string,variant:string}|null Notice, or null if no rule applies.
	 */
	public static function for_switch( $section, $key ) {

		foreach ( self::for_section( $section ) as $rule ) {

			if ( isset( $rule['inline'] ) && $rule['inline'] === $key ) {
				return array(
					'message' => $rule['message'],
					'variant' => $rule['variant'],
				);
			}
		}

		return null;
	}

	/**
	 * Returns the rules that currently apply to a section.
	 *
	 * @since 0.5.0
	 *
	 * @param string $section Section key.
	 * @return array<int,array> Applying rule definitions.
	 */
	public static function for_section( $section ) {

		$found = array();

		foreach ( self::rules() as $rule ) {

			if ( $rule['section'] !== $section ) {
				continue;
			}

			foreach ( $rule['on'] as $condition ) {
				list( $group, $key, $expected ) = $condition;

				if ( Settings::is_enabled( $group, $key ) !== $expected ) {
					continue 2;
				}
			}

			$found[] = $rule;
		}

		return $found;
	}

	/**
	 * Renders the notices of a section.
	 *
	 * The notices use `role="status"` because they describe a saved
	 * configuration and must not interrupt a screen reader on every page load.
	 *
	 * @since 0.5.0
	 *
	 * @param string $section Section key.
	 */
	public static function render( $section ) {

		$rules = array_filter(
			self::for_section( $section ),
			static function ( $rule ) {
				return empty( $rule['inline'] );
			}
		);

		if ( ! $rules ) {
			return;
		}

		echo '<div class="lazybee-admin-compat">';

		foreach ( $rules as $rule ) {

			printf( '<div class="lbee-alert lbee-alert--%s" role="status">', esc_attr( $rule['variant'] ) );

			// The icon is referenced by its alias, so a change in the icon system
			// applies here as well.
			PageRenderer::icon(
				'warning' === $rule['variant'] ? 'warning' : 'info',
				'lbee-alert__icon'
			);

			printf( '<span>%s</span></div>', esc_html( $rule['message'] ) );
		}

		echo '</div>';
	}
}
