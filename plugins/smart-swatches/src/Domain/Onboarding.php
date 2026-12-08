<?php
/**
 * Setup Wizard and Get Started state (docs/redevelopment/PLAN.md Phase 11; appendix C §7.8, B §4.4),
 * in option `smart_swatches_onboarding`:
 *
 * Keys of the state:
 * - done: wizard finished (hides the Get Started card);
 * - step: last step reached (index in the scenario's steps, self::STEPS);
 * - resume: step to reopen after "Exit setup" (null when nothing to resume);
 * - scenario: 'existing' or 'new' (decided when the wizard starts);
 * - answers: types, colorFill, imgFill, prodOn, shopOn, convImg, convBtn, create;
 * - results: job, colors { matched, unmatched }, images { linked }, created;
 * - viewed: an admin opened a product page with swatches (Get Started step 3);
 * - dismissed: Get Started card dismissed;
 * - finished: Get Started card closed after all three steps.
 *
 * Get Started steps 1 and 2 are read from the store each time (an attribute with a swatch type, a
 * term with a colour or image), so they are right however the store got there.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

use ShapedPlugin\SmartSwatches\Core\Capabilities;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding state.
 */
final class Onboarding {

	/**
	 * Option name.
	 */
	const OPTION = 'smart_swatches_onboarding';

	/**
	 * Wizard steps per scenario. "plugins" (More Tools) is skipped on the page when nothing is offered
	 * (Domain\RecommendedPlugins); the saved indexes always refer to these lists.
	 */
	const STEPS = array(
		'existing' => array( 'welcome', 'attrs', 'display', 'plugins', 'done' ),
		'new'      => array( 'welcome', 'create', 'display', 'plugins', 'done' ),
	);

	/**
	 * Index of a step (the same in both scenarios).
	 *
	 * @param string $name Step name.
	 * @return int
	 */
	public static function step_index( $name ) {
		return (int) array_search( $name, self::STEPS['existing'], true );
	}

	/**
	 * Default answers (appendix D §10.1).
	 *
	 * @return array
	 */
	public static function default_answers() {
		return array(
			'types'     => array(),
			'colorFill' => 'match',
			'imgFill'   => 'variation',
			'prodOn'    => true,
			'shopOn'    => true,
			'convImg'   => false,
			'convBtn'   => true,
			'create'    => array(
				'name'  => '',
				'type'  => 'color',
				'terms' => array(),
			),
		);
	}

	/**
	 * Empty state.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'done'      => false,
			'step'      => 0,
			'resume'    => null,
			'scenario'  => '',
			'answers'   => self::default_answers(),
			'results'   => array(),
			'viewed'    => false,
			'dismissed' => false,
			'finished'  => false,
		);
	}

	/**
	 * Current state.
	 *
	 * @return array
	 */
	public static function get() {
		$stored           = get_option( self::OPTION, array() );
		$stored           = is_array( $stored ) ? $stored : array();
		$state            = array_merge( self::defaults(), $stored );
		$state['answers'] = array_merge( self::default_answers(), is_array( $state['answers'] ) ? $state['answers'] : array() );
		return $state;
	}

	/**
	 * Merge a patch of known keys and save.
	 *
	 * @param array $patch Keys of self::defaults().
	 * @return array New state.
	 */
	public static function update( array $patch ) {
		$state = self::get();
		foreach ( array_intersect_key( $patch, self::defaults() ) as $key => $value ) {
			if ( 'answers' === $key ) {
				$state['answers'] = self::answers( array_merge( $state['answers'], is_array( $value ) ? $value : array() ) );
			} elseif ( in_array( $key, array( 'done', 'viewed', 'dismissed', 'finished' ), true ) ) {
				$state[ $key ] = (bool) $value;
			} elseif ( 'step' === $key ) {
				$state['step'] = max( 0, min( self::step_index( 'done' ), (int) $value ) );
			} elseif ( 'resume' === $key ) {
				// Done is never resumed: the step before it at most.
				$state['resume'] = null === $value ? null : max( 0, min( self::step_index( 'done' ) - 1, (int) $value ) );
			} elseif ( 'scenario' === $key ) {
				// A string key only: an array here was a fatal "Illegal offset type".
				$state['scenario'] = is_string( $value ) && isset( self::STEPS[ $value ] ) ? $value : '';
			} elseif ( 'results' === $key && is_array( $value ) ) {
				$state['results'] = array_merge( $state['results'], $value );
			}
		}
		update_option( self::OPTION, $state, false );
		return $state;
	}

	/**
	 * Start the wizard afresh (Help menu "Run Setup Wizard"). Get Started progress is kept.
	 *
	 * @return array
	 */
	public static function restart() {
		$state = self::get();
		return self::save(
			array_merge(
				self::defaults(),
				array(
					'done'      => $state['done'],
					'viewed'    => $state['viewed'],
					'dismissed' => $state['dismissed'],
					'finished'  => $state['finished'],
				)
			)
		);
	}

	/**
	 * Replace the state.
	 *
	 * @param array $state State.
	 * @return array
	 */
	private static function save( array $state ) {
		update_option( self::OPTION, $state, false );
		return $state;
	}

	/**
	 * Clean answers.
	 *
	 * @param array $answers Answers.
	 * @return array
	 */
	private static function answers( array $answers ) {
		$types = array();
		foreach ( (array) $answers['types'] as $id => $type ) {
			// Only string type names: an array key lookup with a browser-sent array is a fatal TypeError.
			if ( is_string( $type ) && isset( AttributeTypes::labels()[ $type ] ) ) {
				$types[ (int) $id ] = (string) $type;
			}
		}
		$create = is_array( $answers['create'] ) ? $answers['create'] : array();
		$terms  = array();
		foreach ( isset( $create['terms'] ) ? (array) $create['terms'] : array() as $term ) {
			$term = TermStore::scalar_fields( $term );
			$name = isset( $term['name'] ) ? sanitize_text_field( (string) $term['name'] ) : '';
			if ( '' !== $name ) {
				$terms[] = array(
					'name'  => $name,
					'color' => isset( $term['color'] ) ? (string) TermSwatch::hex( $term['color'] ) : '',
				);
			}
		}
		return array(
			'types'     => $types,
			'colorFill' => 'manual' === $answers['colorFill'] ? 'manual' : 'match',
			'imgFill'   => 'manual' === $answers['imgFill'] ? 'manual' : 'variation',
			'prodOn'    => (bool) $answers['prodOn'],
			'shopOn'    => (bool) $answers['shopOn'],
			'convImg'   => (bool) $answers['convImg'],
			'convBtn'   => (bool) $answers['convBtn'],
			'create'    => array(
				'name'  => isset( $create['name'] ) ? sanitize_text_field( (string) $create['name'] ) : '',
				'type'  => isset( $create['type'] ) && in_array( $create['type'], array( 'color', 'image', 'label' ), true ) ? $create['type'] : 'color',
				'terms' => $terms,
			),
		);
	}

	/**
	 * Get Started steps: { types, terms, view } (appendix B §4.4).
	 *
	 * @return array
	 */
	public static function checklist() {
		$types = false;
		foreach ( StoreAttributes::all() as $attribute ) {
			if ( 'select' !== $attribute['type'] ) {
				$types = true;
				break;
			}
		}
		return array(
			'types' => $types,
			'terms' => self::has_term_swatch(),
			'view'  => (bool) self::get()['viewed'],
		);
	}

	/**
	 * Whether any attribute term has a colour or an image.
	 *
	 * @return bool
	 */
	private static function has_term_swatch() {
		global $wpdb;
		// A non-empty serialized colour or image (`s:0:""` is empty).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one small read on the settings screen.
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key LIKE %s AND meta_value REGEXP %s LIMIT 1",
				$wpdb->esc_like( 'ssp_attribute_options_' ) . '%',
				'"(single_color|smart_swatch_image)";s:[1-9]'
			)
		);
		return null !== $found;
	}

	/**
	 * Scenario for a new wizard run: a store with attributes, or a brand-new one.
	 *
	 * @return string
	 */
	public static function detect_scenario() {
		return wc_get_attribute_taxonomies() ? 'existing' : 'new';
	}

	/**
	 * Get Started step 3: someone who manages the store opened a product page that shows swatches
	 * (called by Render\SwatchRenderer; one option read per request at most).
	 */
	public static function viewed_product_page() {
		static $checked = false;
		if ( $checked || ! is_user_logged_in() || ! Capabilities::can_manage() ) {
			return;
		}
		$checked = true;
		if ( ! self::get()['viewed'] ) {
			self::update( array( 'viewed' => true ) );
		}
	}
}
