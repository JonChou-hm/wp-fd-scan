<?php
/**
 * REST: Setup Wizard and Get Started (docs/redevelopment/PLAN.md Phase 11).
 *
 *   GET  smart-swatches/v1/onboarding                 → { state, checklist, links }
 *   POST smart-swatches/v1/onboarding { patch }       → { state, checklist, links }   (step, resume, answers, dismissed, …)
 *   POST smart-swatches/v1/onboarding/restart         → fresh wizard run (Help menu "Run Setup Wizard")
 *   GET  smart-swatches/v1/wizard                     → { scenario, attributes, state }
 *   POST smart-swatches/v1/wizard/types { types, colorFill, imgFill } → { updated, errors, job }
 *   POST smart-swatches/v1/wizard/create { name, type, terms }        → created attribute
 *   POST smart-swatches/v1/wizard/finish { prodOn, shopOn, convImg, convBtn } → { state }
 *   POST smart-swatches/v1/wizard/plugins/{key}     → { key, status }  (More Tools: install + activate one)
 *   GET  smart-swatches/v1/jobs/{id}                  → progress
 *   POST smart-swatches/v1/jobs/{id}/run              → progress after one more batch
 *
 * Settings screen capability (Core\Capabilities), plus WooCommerce's `manage_product_terms` for the
 * steps that change attributes and terms, and `install_plugins` + `activate_plugins` for More Tools.
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Rest;

use ShapedPlugin\SmartSwatches\Domain\Onboarding;
use ShapedPlugin\SmartSwatches\Domain\RecommendedPlugins;
use ShapedPlugin\SmartSwatches\Domain\SetupWizard;
use ShapedPlugin\SmartSwatches\Domain\StoreAttributes;
use ShapedPlugin\SmartSwatches\Domain\SwatchJobs;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Onboarding endpoint.
 */
final class OnboardingController {

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes() {
		$ns     = SettingsController::REST_NAMESPACE;
		$manage = array( SettingsController::class, 'permission' );
		$terms  = array( __CLASS__, 'can_edit_store' );
		register_rest_route(
			$ns,
			'/onboarding',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( __CLASS__, 'get_state' ),
					'permission_callback' => $manage,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( __CLASS__, 'update_state' ),
					'permission_callback' => $manage,
					'args'                => array(
						'patch' => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/onboarding/restart',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'restart' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			$ns,
			'/wizard',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_wizard' ),
				'permission_callback' => $manage,
			)
		);
		register_rest_route(
			$ns,
			'/wizard/types',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_types' ),
				'permission_callback' => $terms,
				'args'                => array(
					'types' => array(
						'type'     => 'object',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			$ns,
			'/wizard/create',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'create' ),
				'permission_callback' => $terms,
			)
		);
		register_rest_route(
			$ns,
			'/wizard/finish',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'finish' ),
				// Finish saves the Display step's settings.
				'permission_callback' => array( SettingsController::class, 'save_permission' ),
			)
		);
		register_rest_route(
			$ns,
			'/wizard/plugins/(?P<key>[a-z]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'install_plugin' ),
				'permission_callback' => array( __CLASS__, 'can_install_plugins' ),
			)
		);
		register_rest_route(
			$ns,
			'/jobs/(?P<id>[a-z0-9]+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'get_job' ),
				'permission_callback' => $terms,
			)
		);
		register_rest_route(
			$ns,
			'/jobs/(?P<id>[a-z0-9]+)/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'run_job' ),
				'permission_callback' => $terms,
			)
		);
	}

	/**
	 * Settings capability plus WooCommerce's attribute capability.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_edit_store() {
		$manage = SettingsController::permission();
		if ( true !== $manage ) {
			return $manage;
		}
		return AttributesController::can_edit_attributes();
	}

	/**
	 * Settings capability plus the plugin capabilities (More Tools).
	 *
	 * @return bool|WP_Error
	 */
	public static function can_install_plugins() {
		$manage = SettingsController::permission();
		if ( true !== $manage ) {
			return $manage;
		}
		if ( ! RecommendedPlugins::can_install() ) {
			return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to install plugins on this site.', 'smart-swatches' ), array( 'status' => rest_authorization_required_code() ) );
		}
		return true;
	}

	/**
	 * State, Get Started steps and the links the screens need.
	 *
	 * @param array|null $state State (current one when null).
	 * @return array
	 */
	private static function payload( $state = null ) {
		$first = '';
		foreach ( StoreAttributes::all() as $attribute ) {
			if ( 'select' !== $attribute['type'] ) {
				$first = $attribute['taxonomy'];
				break;
			}
		}
		$state = null === $state ? Onboarding::get() : $state;
		return array(
			'state'     => $state,
			// Steps of the run to resume ("Pick up at step {n} of {steps}"), More Tools only when offered.
			'steps'     => null === $state['resume'] ? 0 : count( Onboarding::STEPS['existing'] ) - ( RecommendedPlugins::offered() ? 0 : 1 ),
			'checklist' => Onboarding::checklist(),
			'links'     => array(
				'wizard'      => admin_url( 'admin.php?page=ssp-setup' ),
				// "Run the Setup Wizard" from the start (the nonce makes it a fresh run).
				'wizardFresh' => \ShapedPlugin\SmartSwatches\Admin\SetupWizardPage::url( true ),
				'attributes'  => admin_url( 'edit.php?post_type=product&page=product_attributes' ),
				'terms'       => '' !== $first ? admin_url( 'edit-tags.php?taxonomy=' . $first . '&post_type=product' ) : admin_url( 'edit.php?post_type=product&page=product_attributes' ),
				'product'     => SetupWizard::store_url(),
				'settings'    => admin_url( 'admin.php?page=ssp_settings#tab=general' ),
			),
		);
	}

	/**
	 * GET /onboarding.
	 *
	 * @return array
	 */
	public static function get_state() {
		return self::payload();
	}

	/**
	 * POST /onboarding.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function update_state( WP_REST_Request $request ) {
		$patch = (array) $request['patch'];
		// The wizard's own results come from the endpoints that produce them.
		unset( $patch['results'] );
		return self::payload( Onboarding::update( $patch ) );
	}

	/**
	 * POST /onboarding/restart.
	 *
	 * @return array
	 */
	public static function restart() {
		return self::payload( Onboarding::restart() );
	}

	/**
	 * GET /wizard: the scenario is decided on the first visit of a run and kept.
	 *
	 * @return array
	 */
	public static function get_wizard() {
		$state = Onboarding::get();
		$patch = array();
		if ( '' === $state['scenario'] ) {
			$patch['scenario'] = Onboarding::detect_scenario();
		}
		// Until the run reaches the Display step, its answers follow the store's settings (they may
		// have changed since the run began): Finish never turns off what the admin did not touch.
		if ( $state['step'] < Onboarding::step_index( 'display' ) ) {
			$patch['answers'] = SetupWizard::display_answers();
		}
		if ( $patch ) {
			$state = Onboarding::update( $patch );
		}
		return array(
			'scenario'   => $state['scenario'],
			'attributes' => SetupWizard::attributes(),
			'plugins'    => RecommendedPlugins::offered(),
			'state'      => $state,
			'links'      => self::payload( $state )['links'],
		);
	}

	/**
	 * POST /wizard/types: save the types, then start the fill job (if anything to do).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function save_types( WP_REST_Request $request ) {
		$types = array();
		foreach ( (array) $request['types'] as $id => $type ) {
			$types[ (int) $id ] = sanitize_key( $type );
		}
		$color_fill = 'manual' === $request['colorFill'] ? 'manual' : 'match';
		$image_fill = 'manual' === $request['imgFill'] ? 'manual' : 'variation';
		$result     = SetupWizard::apply_types( $types );

		$previous = Onboarding::get()['results'];
		if ( ! empty( $previous['job'] ) ) {
			delete_option( SwatchJobs::PREFIX . sanitize_key( $previous['job'] ) );
		}
		$job = SwatchJobs::create( SetupWizard::jobs( $types, $color_fill, $image_fill ) );
		Onboarding::update(
			array(
				'answers' => array(
					'types'     => $types,
					'colorFill' => $color_fill,
					'imgFill'   => $image_fill,
				),
				'results' => array( 'job' => $job['id'] ),
			)
		);
		return $result + array( 'job' => $job );
	}

	/**
	 * POST /wizard/create.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function create( WP_REST_Request $request ) {
		$created = SetupWizard::create( (string) $request['name'], sanitize_key( (string) $request['type'] ), (array) $request['terms'] );
		if ( is_wp_error( $created ) ) {
			return $created;
		}
		Onboarding::update( array( 'results' => array( 'created' => $created ) ) );
		return $created;
	}

	/**
	 * POST /wizard/finish: settings from the Display step; the wizard is done.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function finish( WP_REST_Request $request ) {
		$answers = array(
			'prodOn'  => (bool) $request['prodOn'],
			'shopOn'  => (bool) $request['shopOn'],
			'convImg' => (bool) $request['convImg'],
			'convBtn' => (bool) $request['convBtn'],
		);
		$saved   = SetupWizard::finish( $answers );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$state = Onboarding::update(
			array(
				'answers' => $answers,
				'done'    => true,
				'resume'  => null,
				'step'    => Onboarding::step_index( 'plugins' ),
			)
		);
		return self::payload( $state );
	}

	/**
	 * POST /wizard/plugins/{key}: install (when missing) and activate one recommended plugin.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function install_plugin( WP_REST_Request $request ) {
		return RecommendedPlugins::install( (string) $request['key'] );
	}

	/**
	 * GET /jobs/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function get_job( WP_REST_Request $request ) {
		$job = SwatchJobs::get( $request['id'] );
		return $job ? SwatchJobs::progress( $job ) : self::missing();
	}

	/**
	 * POST /jobs/{id}/run.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	public static function run_job( WP_REST_Request $request ) {
		$progress = SwatchJobs::run( $request['id'] );
		return $progress ? $progress : self::missing();
	}

	/**
	 * Unknown job.
	 *
	 * @return WP_Error
	 */
	private static function missing() {
		return new WP_Error( 'ssw_job_not_found', __( 'That job no longer exists.', 'smart-swatches' ), array( 'status' => 404 ) );
	}
}
