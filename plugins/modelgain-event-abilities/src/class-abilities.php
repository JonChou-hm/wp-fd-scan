<?php
/**
 * WordPress Abilities API integration.
 *
 * @package ModelGainEventAbilities
 */

namespace ModelGain\WordPress\EventAbilities;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the bounded event ability surface.
 */
final class Abilities {
	/**
	 * Ability category.
	 */
	const CATEGORY = 'modelgain-events';

	/**
	 * Ability names.
	 */
	const SEARCH   = 'modelgain-events/search-events';
	const GET      = 'modelgain-events/get-event';
	const UPCOMING = 'modelgain-events/get-upcoming-events';
	const UPDATE   = 'modelgain-events/update-event';

	/**
	 * Event service.
	 *
	 * @var EventService
	 */
	private $service;

	/**
	 * Settings.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Constructor.
	 *
	 * @param EventService $service Event service.
	 * @param Settings     $settings Settings.
	 */
	public function __construct( EventService $service, Settings $settings ) {
		$this->service  = $service;
		$this->settings = $settings;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	/**
	 * Register category.
	 *
	 * @return void
	 */
	public function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}

		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'ModelGain Events', 'modelgain-event-abilities' ),
				'description' => __( 'Safe, canonical event-management abilities.', 'modelgain-event-abilities' ),
			)
		);
	}

	/**
	 * Register the four bounded abilities.
	 *
	 * @return void
	 */
	public function register_abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}

		$this->register_search();
		$this->register_get();
		$this->register_upcoming();
		$this->register_update();
	}

	/**
	 * Return declared ability names.
	 *
	 * @return array<int,string>
	 */
	public static function names() {
		return array( self::SEARCH, self::GET, self::UPCOMING, self::UPDATE );
	}

	/**
	 * Register search.
	 *
	 * @return void
	 */
	private function register_search() {
		if ( $this->ability_exists( self::SEARCH ) ) {
			return;
		}

		wp_register_ability(
			self::SEARCH,
			array(
				'label'               => __( 'Search events', 'modelgain-event-abilities' ),
				'description'         => __( 'Search The Events Calendar events using bounded event-domain filters.', 'modelgain-event-abilities' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->search_input_schema(),
				'output_schema'       => $this->collection_schema(),
				'execute_callback'    => function ( $input ) {
					return $this->observe(
						self::SEARCH,
						'search',
						0,
						function () use ( $input ) {
							return $this->service->search( is_array( $input ) ? $input : array() );
						}
					);
				},
				'permission_callback' => function () {
					return $this->service->provider()->is_available() && current_user_can( 'read' );
				},
				'meta'                => $this->meta( true, true ),
			)
		);
	}

	/**
	 * Register get.
	 *
	 * @return void
	 */
	private function register_get() {
		if ( $this->ability_exists( self::GET ) ) {
			return;
		}

		wp_register_ability(
			self::GET,
			array(
				'label'               => __( 'Get event', 'modelgain-event-abilities' ),
				'description'         => __( 'Get one event in the canonical ModelGain event shape.', 'modelgain-event-abilities' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->id_input_schema(),
				'output_schema'       => $this->event_schema(),
				'execute_callback'    => function ( $input ) {
					$event_id = is_array( $input ) && isset( $input['id'] ) ? absint( $input['id'] ) : 0;
					return $this->observe(
						self::GET,
						'read',
						$event_id,
						function () use ( $input ) {
							return $this->service->get( is_array( $input ) ? $input : array() );
						}
					);
				},
				'permission_callback' => function ( $input ) {
					$event_id = is_array( $input ) && isset( $input['id'] ) ? absint( $input['id'] ) : 0;
					return $this->service->provider()->can_read_event( $event_id );
				},
				'meta'                => $this->meta( true, true ),
			)
		);
	}

	/**
	 * Register upcoming.
	 *
	 * @return void
	 */
	private function register_upcoming() {
		if ( $this->ability_exists( self::UPCOMING ) ) {
			return;
		}

		wp_register_ability(
			self::UPCOMING,
			array(
				'label'               => __( 'Get upcoming events', 'modelgain-event-abilities' ),
				'description'         => __( 'Return a bounded list of upcoming events.', 'modelgain-event-abilities' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->upcoming_input_schema(),
				'output_schema'       => $this->collection_schema(),
				'execute_callback'    => function ( $input ) {
					return $this->observe(
						self::UPCOMING,
						'upcoming',
						0,
						function () use ( $input ) {
							return $this->service->upcoming( is_array( $input ) ? $input : array() );
						}
					);
				},
				'permission_callback' => function () {
					return $this->service->provider()->is_available() && current_user_can( 'read' );
				},
				'meta'                => $this->meta( true, true ),
			)
		);
	}

	/**
	 * Register update.
	 *
	 * @return void
	 */
	private function register_update() {
		if ( $this->ability_exists( self::UPDATE ) ) {
			return;
		}

		wp_register_ability(
			self::UPDATE,
			array(
				'label'               => __( 'Update event', 'modelgain-event-abilities' ),
				'description'         => __( 'Update a small allow-list of event fields and return the stored event.', 'modelgain-event-abilities' ),
				'category'            => self::CATEGORY,
				'input_schema'        => $this->update_input_schema(),
				'output_schema'       => $this->event_schema(),
				'execute_callback'    => function ( $input ) {
					$event_id = is_array( $input ) && isset( $input['id'] ) ? absint( $input['id'] ) : 0;
					return $this->observe(
						self::UPDATE,
						'update',
						$event_id,
						function () use ( $input ) {
							return $this->service->update( is_array( $input ) ? $input : array() );
						}
					);
				},
				'permission_callback' => function ( $input ) {
					$event_id = is_array( $input ) && isset( $input['id'] ) ? absint( $input['id'] ) : 0;
					return $this->service->provider()->update_available()
						&& $this->service->provider()->can_edit_event( $event_id );
				},
				'meta'                => $this->meta( false, false ),
			)
		);
	}

	/**
	 * Ability metadata.
	 *
	 * @param bool $is_readonly Read-only hint.
	 * @param bool $idempotent Idempotency hint.
	 * @return array<string,mixed>
	 */
	private function meta( $is_readonly, $idempotent ) {
		$exposed = $this->settings->external_exposure_enabled();

		return array(
			'public'       => $exposed,
			'show_in_rest' => $exposed,
			'mcp'          => array(
				'public' => $exposed,
			),
			'annotations'  => array(
				'readonly'    => (bool) $is_readonly,
				'destructive' => $is_readonly ? false : null,
				'idempotent'  => (bool) $idempotent,
			),
		);
	}

	/**
	 * Whether an ability already exists.
	 *
	 * @param string $name Ability name.
	 * @return bool
	 */
	private function ability_exists( $name ) {
		return function_exists( 'wp_has_ability' ) && wp_has_ability( $name );
	}

	/**
	 * Execute and emit bounded local observability metadata.
	 *
	 * @param string   $ability_name Ability name.
	 * @param string   $operation Operation.
	 * @param int      $entity_id Entity ID.
	 * @param callable $callback Execution callback.
	 * @return mixed
	 */
	private function observe( $ability_name, $operation, $entity_id, callable $callback ) {
		$started = microtime( true );
		$result  = call_user_func( $callback );
		$success = ! is_wp_error( $result );
		$class   = $success ? 'success' : 'error';

		if ( is_wp_error( $result ) ) {
			$class = sanitize_key( (string) $result->get_error_code() );
		} elseif ( 0 === $entity_id && is_array( $result ) && isset( $result['id'] ) ) {
			$entity_id = absint( $result['id'] );
		}

		/**
		 * Fires after one ModelGain Event Ability executes.
		 *
		 * Payload intentionally excludes prompts, request arguments, result bodies,
		 * event content and credentials.
		 *
		 * @param array<string,mixed> $event Bounded execution metadata.
		 */
		do_action(
			'modelgain_event_abilities_executed',
			array(
				'ability_name' => $ability_name,
				'provider'     => TecProvider::ID,
				'operation'    => $operation,
				'entity_id'    => absint( $entity_id ),
				'result_class' => $class,
				'success'      => $success,
				'duration_ms'  => max( 0, (int) round( ( microtime( true ) - $started ) * 1000 ) ),
			)
		);

		return $result;
	}

	/**
	 * Canonical event JSON schema.
	 *
	 * @return array<string,mixed>
	 */
	private function event_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'id', 'title', 'status', 'start_at', 'end_at', 'timezone', 'all_day', 'website', 'permalink' ),
			'properties'           => array(
				'id'        => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'title'     => array( 'type' => 'string' ),
				'status'    => array( 'type' => 'string' ),
				'start_at'  => array( 'type' => 'string' ),
				'end_at'    => array( 'type' => 'string' ),
				'timezone'  => array( 'type' => 'string' ),
				'all_day'   => array( 'type' => 'boolean' ),
				'website'   => array( 'type' => 'string' ),
				'permalink' => array( 'type' => 'string' ),
			),
		);
	}

	/**
	 * Event collection JSON schema.
	 *
	 * @return array<string,mixed>
	 */
	private function collection_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'items', 'count', 'limit', 'page' ),
			'properties'           => array(
				'items' => array(
					'type'  => 'array',
					'items' => $this->event_schema(),
				),
				'count' => array(
					'type'    => 'integer',
					'minimum' => 0,
				),
				'limit' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => TecProvider::MAX_LIMIT,
				),
				'page'  => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * Search input schema.
	 *
	 * @return array<string,mixed>
	 */
	private function search_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'search'        => array(
					'type'      => 'string',
					'maxLength' => 200,
				),
				'starts_after'  => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
				'starts_before' => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
				'status'        => array(
					'type' => 'string',
					'enum' => array( 'publish', 'draft', 'pending' ),
				),
				'limit'         => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => TecProvider::MAX_LIMIT,
					'default' => 10,
				),
				'page'          => array(
					'type'    => 'integer',
					'minimum' => 1,
					'default' => 1,
				),
			),
		);
	}

	/**
	 * ID input schema.
	 *
	 * @return array<string,mixed>
	 */
	private function id_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'id' ),
			'properties'           => array(
				'id' => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		);
	}

	/**
	 * Upcoming input schema.
	 *
	 * @return array<string,mixed>
	 */
	private function upcoming_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'properties'           => array(
				'from'  => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
				'limit' => array(
					'type'    => 'integer',
					'minimum' => 1,
					'maximum' => TecProvider::MAX_LIMIT,
					'default' => 10,
				),
			),
		);
	}

	/**
	 * Update input schema.
	 *
	 * @return array<string,mixed>
	 */
	private function update_input_schema() {
		return array(
			'type'                 => 'object',
			'additionalProperties' => false,
			'required'             => array( 'id' ),
			'properties'           => array(
				'id'       => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'title'    => array(
					'type'      => 'string',
					'minLength' => 1,
					'maxLength' => 512,
				),
				'status'   => array(
					'type' => 'string',
					'enum' => array( 'publish', 'draft', 'pending' ),
				),
				'website'  => array(
					'type'      => 'string',
					'maxLength' => 2048,
				),
				'start_at' => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
				'end_at'   => array(
					'type'      => 'string',
					'maxLength' => 64,
				),
				'timezone' => array(
					'type'      => 'string',
					'maxLength' => 100,
				),
			),
		);
	}
}
