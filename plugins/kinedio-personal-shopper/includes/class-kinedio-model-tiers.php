<?php
/**
 * Model performance tiers (economy / balanced / premium) and runtime resolution.
 *
 * The admin stores a tier key in the `kinedio_model` option instead of a concrete Claude
 * model id. At runtime the tier is resolved to the model id assigned here. Storing the tier
 * (not the model) means that swapping the model behind a tier in this file updates every
 * store automatically, without the merchant having to re-save the settings page.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Model_Tiers
 */
class Kinedio_Model_Tiers {

	/**
	 * Default tier used when nothing valid is stored.
	 */
	const DEFAULT_TIER = 'balanced';

	/**
	 * Tier catalog: tier key => metadata (model id + display info).
	 *
	 * @return array<string,array<string,string>>
	 */
	public static function get_tiers() {
		$tiers = array(
			'economy'  => array(
				'label'       => __( 'Economy — fastest, lowest cost', 'kinedio-personal-shopper' ),
				'model_id'    => 'claude-haiku-4-5-20251001',
				'model_label' => 'Claude Haiku 4.5',
				'speed'       => __( 'Very fast', 'kinedio-personal-shopper' ),
				'quality'     => __( 'Good', 'kinedio-personal-shopper' ),
				'cost'        => __( '$1 / MTok input · $5 / MTok output', 'kinedio-personal-shopper' ),
				'best'        => __( 'For quick and cost-efficient replies when absolute quality is less critical.', 'kinedio-personal-shopper' ),
			),
			'balanced' => array(
				'label'       => __( 'Balanced — best quality/cost ratio (recommended)', 'kinedio-personal-shopper' ),
				'model_id'    => 'claude-sonnet-5',
				'model_label' => 'Claude Sonnet 5',
				'speed'       => __( 'Fast', 'kinedio-personal-shopper' ),
				'quality'     => __( 'Very high', 'kinedio-personal-shopper' ),
				'cost'        => __( '$2 / MTok input · $10 / MTok output', 'kinedio-personal-shopper' ),
				'best'        => __( 'Best default choice for most stores: quality, reliability and cost balance.', 'kinedio-personal-shopper' ),
			),
			'premium'  => array(
				'label'       => __( 'Premium — maximum intelligence', 'kinedio-personal-shopper' ),
				'model_id'    => 'claude-opus-5',
				'model_label' => 'Claude Opus 5',
				'speed'       => __( 'Slow', 'kinedio-personal-shopper' ),
				'quality'     => __( 'Excellent', 'kinedio-personal-shopper' ),
				'cost'        => __( '$5 / MTok input · $25 / MTok output', 'kinedio-personal-shopper' ),
				'best'        => __( 'For the most complex requests where reasoning quality matters most.', 'kinedio-personal-shopper' ),
			),
		);

		/**
		 * Filter the model tier catalog.
		 *
		 * @param array<string,array<string,string>> $tiers Tier catalog.
		 */
		return apply_filters( 'kinedio_model_tiers', $tiers );
	}

	/**
	 * Valid tier keys.
	 *
	 * @return array<int,string>
	 */
	public static function tier_keys() {
		return array_keys( self::get_tiers() );
	}

	/**
	 * Normalize a stored value to a valid tier key.
	 *
	 * @param mixed $value Stored value.
	 * @return string Valid tier key.
	 */
	public static function sanitize_tier( $value ) {
		$value = (string) $value;
		$tiers = self::get_tiers();
		return isset( $tiers[ $value ] ) ? $value : self::DEFAULT_TIER;
	}

	/**
	 * Currently selected tier (from the `kinedio_model` option).
	 *
	 * @return string
	 */
	public static function get_selected_tier() {
		return self::sanitize_tier( get_option( 'kinedio_model', self::DEFAULT_TIER ) );
	}

	/**
	 * Concrete Claude model id for the currently selected tier.
	 *
	 * @return string
	 */
	public static function get_selected_model_id() {
		$tiers = self::get_tiers();
		$tier  = self::get_selected_tier();
		return isset( $tiers[ $tier ]['model_id'] ) ? (string) $tiers[ $tier ]['model_id'] : 'claude-sonnet-5';
	}
}
