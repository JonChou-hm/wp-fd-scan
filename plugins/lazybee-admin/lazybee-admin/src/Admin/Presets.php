<?php
/**
 * Settings templates.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Provides the templates a site can start from.
 *
 * The tiers are derived from the `risk` and `manual` keys of the switch
 * definitions, so there is no separate list of switches per template.
 * Applying a template only fills the settings form; nothing is stored until
 * the form is saved.
 *
 * @since 0.5.0
 */
final class Presets {

	/**
	 * Tier that holds the switches without a risk marker.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	const CAREFUL = 'careful';

	/**
	 * Tier that adds the switches marked as high risk.
	 *
	 * @since 0.5.0
	 * @var string
	 */
	const STRICT  = 'strict';

	/**
	 * Returns the switches a template sets, grouped by option group.
	 *
	 * The Careful tier takes every switch without a risk marker, the Strict tier
	 * adds those marked `risk => high`. A switch marked `manual` removes
	 * something the site can do and is part of no template.
	 *
	 * @since 0.5.0
	 *
	 * @param string $tier Either self::CAREFUL or self::STRICT.
	 * @return array<string,array<int,string>> Option keys grouped by option group.
	 */
	public static function keys( $tier ) {

		$out = array();

		foreach ( SettingsPage::switch_definitions() as $group => $switches ) {

			foreach ( $switches as $key => $meta ) {

				if ( ! empty( $meta['manual'] ) ) {
					continue; // A manual switch is never part of a template.
				}

				$risky = isset( $meta['risk'] ) && 'high' === $meta['risk'];

				if ( $risky && self::STRICT !== $tier ) {
					continue;
				}

				$out[ $group ][] = $key;
			}
		}

		return $out;
	}

	/**
	 * Returns the templates in the order they are offered.
	 *
	 * @since 0.5.0
	 *
	 * @return array<string,array{label:string,description:string,icon:string}> Templates keyed by tier.
	 */
	public static function all() {

		return array(
			self::CAREFUL => array(
				'label'       => __( 'Careful', 'lazybee-admin' ),
				'description' => __( 'Everything that only removes output nobody asked for: version tags, discovery links, emoji scripts, editor clutter. Safe on any site - none of it changes how pages render.', 'lazybee-admin' ),
				'icon'        => 'heroicons:outline:shield-check',
			),
			self::STRICT  => array(
				'label'       => __( 'Strict', 'lazybee-admin' ),
				'description' => __( 'The above plus the switches that trim what the front end loads - block stylesheets, global styles, jQuery Migrate. The bigger win, and the one worth testing: a theme relying on any of it will look different.', 'lazybee-admin' ),
				'icon'        => 'heroicons:outline:bolt',
			),
		);
	}

	/**
	 * Counts the switches a template sets and those excluded from every template.
	 *
	 * @since 0.5.0
	 *
	 * @param string $tier Either self::CAREFUL or self::STRICT.
	 * @return array{sets:int,skipped:int} Number of switches set and number of manual switches.
	 */
	public static function size( $tier ) {

		$sets = 0;

		foreach ( self::keys( $tier ) as $keys ) {
			$sets += count( $keys );
		}

		$skipped = 0;

		foreach ( SettingsPage::switch_definitions() as $switches ) {
			foreach ( $switches as $meta ) {
				if ( ! empty( $meta['manual'] ) ) {
					$skipped++;
				}
			}
		}

		return array(
			'sets'    => $sets,
			'skipped' => $skipped,
		);
	}
}
