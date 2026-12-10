<?php
/**
 * RafflePress abilities for the WordPress Abilities API (WordPress 6.9 or later).
 *
 * The abilities let automation tools and AI agents run RafflePress tasks. Each ability
 * uses the same code and the same capability filter as the matching admin screen.
 *
 * @package RafflePress
 */

// Prevent direct file access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// These hooks fire only on WordPress 6.9 or later, so the wp_register_ability*() calls never run on older versions.
add_action( 'wp_abilities_api_categories_init', 'rafflepress_lite_register_ability_category' );
add_action( 'wp_abilities_api_init', 'rafflepress_lite_register_abilities' );

/**
 * Register the RafflePress ability category.
 */
function rafflepress_lite_register_ability_category() {
	wp_register_ability_category(
		'rafflepress',
		array(
			'label'       => __( 'RafflePress', 'rafflepress' ),
			'description' => __( 'RafflePress giveaways, contestants and winners.', 'rafflepress' ),
		)
	);
}

/**
 * Register the RafflePress abilities.
 */
function rafflepress_lite_register_abilities() {
	$giveaway_statuses   = array( 'draft', 'upcoming', 'running', 'ended', 'disabled', 'archived' );
	$read_only           = array(
		'readonly'    => true,
		'destructive' => false,
		'idempotent'  => true,
	);
	$giveaway_row_schema = array(
		'type'       => 'object',
		'properties' => array(
			'id'          => array( 'type' => 'integer' ),
			'name'        => array( 'type' => 'string' ),
			'template'    => array(
				'type'        => 'string',
				'description' => __( 'The giveaway template ID, for example basic_giveaway.', 'rafflepress' ),
			),
			'status'      => array(
				'type' => 'string',
				'enum' => $giveaway_statuses,
			),
			'active'      => array( 'type' => 'boolean' ),
			'starts'      => array(
				'type'        => array( 'string', 'null' ),
				'description' => __( 'The start date in UTC (ISO 8601). Null for a draft.', 'rafflepress' ),
			),
			'ends'        => array(
				'type'        => array( 'string', 'null' ),
				'description' => __( 'The end date in UTC (ISO 8601). Null for a draft.', 'rafflepress' ),
			),
			'entries'     => array( 'type' => 'integer' ),
			'contestants' => array( 'type' => 'integer' ),
			'winners'     => array( 'type' => 'integer' ),
			'url'         => array( 'type' => 'string' ),
			'edit_url'    => array( 'type' => 'string' ),
		),
	);

	wp_register_ability(
		'rafflepress/get-status',
		array(
			'label'               => __( 'Get RafflePress Status', 'rafflepress' ),
			'description'         => __( 'Get the RafflePress version, the build (pro or lite), the licence state and the number of giveaways in each dashboard view.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				// No properties key: core reads properties as an array, so an empty object crashes on any input key.
				'type' => array( 'object', 'null' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'version', 'build', 'license_active', 'giveaways' ),
				'properties' => array(
					'version'        => array( 'type' => 'string' ),
					'build'          => array(
						'type' => 'string',
						'enum' => array( 'pro', 'lite' ),
					),
					'license_active' => array( 'type' => 'boolean' ),
					'license_name'   => array( 'type' => 'string' ),
					'giveaways'      => array(
						'type'        => 'object',
						'description' => __( 'The giveaway count in each dashboard view.', 'rafflepress' ),
						'properties'  => array(
							'all'           => array( 'type' => 'integer' ),
							'running'       => array( 'type' => 'integer' ),
							'upcoming'      => array( 'type' => 'integer' ),
							'ended'         => array( 'type' => 'integer' ),
							'needs_winners' => array( 'type' => 'integer' ),
							'archived'      => array( 'type' => 'integer' ),
						),
					),
				),
			),
			'execute_callback'    => 'rafflepress_lite_ability_get_status',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => $read_only,
			),
		)
	);

	wp_register_ability(
		'rafflepress/list-giveaways',
		array(
			'label'               => __( 'List Giveaways', 'rafflepress' ),
			'description'         => __( 'List the RafflePress giveaways, newest first, with their status, dates, entry count, contestant count and links. The view filter uses the same rules as the dashboard views.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => array( 'object', 'null' ),
				'properties' => array(
					'view'     => array(
						'type'        => 'string',
						'enum'        => array( 'all', 'running', 'upcoming', 'ended', 'needs_winners', 'archived' ),
						'description' => __( 'The dashboard view to list. "all" lists every giveaway that is not archived. Default: all.', 'rafflepress' ),
					),
					'page'     => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'description' => __( 'The page number. Default: 1.', 'rafflepress' ),
					),
					'per_page' => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 100,
						'description' => __( 'The number of giveaways on each page. Default: 20.', 'rafflepress' ),
					),
				),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'giveaways', 'total', 'page', 'pages' ),
				'properties' => array(
					'giveaways' => array(
						'type'  => 'array',
						'items' => $giveaway_row_schema,
					),
					'total'     => array( 'type' => 'integer' ),
					'page'      => array( 'type' => 'integer' ),
					'pages'     => array( 'type' => 'integer' ),
				),
			),
			'execute_callback'    => 'rafflepress_lite_ability_list_giveaways',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => $read_only,
			),
		)
	);

	$giveaway_detail_schema                           = $giveaway_row_schema;
	$giveaway_detail_schema['required']               = array( 'id', 'name', 'status', 'prizes', 'entry_actions', 'winners_list' );
	$giveaway_detail_schema['properties']['timezone'] = array( 'type' => 'string' );
	$giveaway_detail_schema['properties']['prizes']   = array(
		'type'  => 'array',
		'items' => array(
			'type'       => 'object',
			'properties' => array(
				'name'        => array( 'type' => 'string' ),
				'description' => array( 'type' => 'string' ),
				'image'       => array( 'type' => 'string' ),
			),
		),
	);
	$giveaway_detail_schema['properties']['entry_actions'] = array(
		'type'  => 'array',
		'items' => array(
			'type'       => 'object',
			'properties' => array(
				'id'     => array( 'type' => 'string' ),
				'type'   => array( 'type' => 'string' ),
				'name'   => array( 'type' => 'string' ),
				'points' => array( 'type' => 'string' ),
			),
		),
	);
	$giveaway_detail_schema['properties']['winners_list'] = array(
		'type'  => 'array',
		'items' => array(
			'type'       => 'object',
			'properties' => array(
				'contestant_id' => array( 'type' => 'integer' ),
				'name'          => array( 'type' => 'string' ),
				'email'         => array( 'type' => 'string' ),
			),
		),
	);

	wp_register_ability(
		'rafflepress/get-giveaway',
		array(
			'label'               => __( 'Get Giveaway', 'rafflepress' ),
			'description'         => __( 'Get one RafflePress giveaway: its status, dates, timezone, prizes, entry actions, counts and winners.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
				),
				'required'   => array( 'id' ),
			),
			'output_schema'       => $giveaway_detail_schema,
			'execute_callback'    => 'rafflepress_lite_ability_get_giveaway',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => $read_only,
			),
		)
	);

	wp_register_ability(
		'rafflepress/create-giveaway',
		array(
			'label'               => __( 'Create Giveaway', 'rafflepress' ),
			'description'         => __( 'Create a draft giveaway from the Classic Giveaway template, as the dashboard does. Set the dates with rafflepress/update-giveaway. Add entry actions and design the giveaway in the builder at edit_url.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'name' => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 250,
					),
				),
				'required'   => array( 'name' ),
			),
			'output_schema'       => $giveaway_row_schema + array( 'required' => array( 'id', 'name', 'edit_url' ) ),
			'execute_callback'    => 'rafflepress_lite_ability_create_giveaway',
			'permission_callback' => 'rafflepress_lite_ability_can_create',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => false,
				),
			),
		)
	);

	// Lite sets the dates only, as its builder does. The start and end times and the timezone are Pro features there.
	$date_pattern = '^[0-9]{4}-[0-9]{2}-[0-9]{2}$';
	$update_text  = __( 'Change the name, the prize text or the dates of a giveaway. Pass starts and ends together, in the format YYYY-MM-DD. Fields that you do not pass keep their value.', 'rafflepress' );
	$update_props = array();

	wp_register_ability(
		'rafflepress/update-giveaway',
		array(
			'label'               => __( 'Update Giveaway', 'rafflepress' ),
			'description'         => $update_text,
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => $update_props + array(
					'id'       => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'name'     => array(
						'type'      => 'string',
						'minLength' => 1,
						'maxLength' => 250,
					),
					'prizes'   => array(
						'type'        => 'array',
						'maxItems'    => 20,
						'description' => __( 'The prize text, in prize order. Item 1 changes prize 1. An item after the last prize adds a prize.', 'rafflepress' ),
						'items'       => array(
							'type'       => 'object',
							'properties' => array(
								'name'        => array( 'type' => 'string' ),
								'description' => array(
									'type'        => 'string',
									'description' => __( 'HTML is allowed.', 'rafflepress' ),
								),
							),
						),
					),
					'starts'   => array(
						'type'    => 'string',
						'pattern' => $date_pattern,
					),
					'ends'     => array(
						'type'    => 'string',
						'pattern' => $date_pattern,
					),
				),
				'required'   => array( 'id' ),
			),
			'output_schema'       => $giveaway_row_schema + array( 'required' => array( 'id', 'name', 'status' ) ),
			'execute_callback'    => 'rafflepress_lite_ability_update_giveaway',
			'permission_callback' => 'rafflepress_lite_ability_can_edit',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'rafflepress/set-giveaway-status',
		array(
			'label'               => __( 'Set Giveaway Status', 'rafflepress' ),
			'description'         => __( 'Start a scheduled giveaway now, end a running giveaway now, or turn a giveaway on or off. A disabled giveaway does not show to visitors.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'id'     => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'action' => array(
						'type' => 'string',
						'enum' => array( 'start', 'end', 'enable', 'disable' ),
					),
				),
				'required'   => array( 'id', 'action' ),
			),
			'output_schema'       => $giveaway_row_schema + array( 'required' => array( 'id', 'status', 'active' ) ),
			'execute_callback'    => 'rafflepress_lite_ability_set_giveaway_status',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => false,
					'idempotent'  => true,
				),
			),
		)
	);

	wp_register_ability(
		'rafflepress/list-contestants',
		array(
			'label'               => __( 'List Contestants', 'rafflepress' ),
			'description'         => __( 'List the contestants of a giveaway, winners first, with their email, name, status and entry count.', 'rafflepress' ),
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => array(
					'giveaway_id' => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'filter'      => array(
						'type'        => 'string',
						'enum'        => array( 'all', 'confirmed', 'unconfirmed', 'invalid', 'winners' ),
						'description' => __( 'Default: all.', 'rafflepress' ),
					),
					'page'        => array(
						'type'    => 'integer',
						'minimum' => 1,
					),
					'per_page'    => array(
						'type'        => 'integer',
						'minimum'     => 1,
						'maximum'     => 100,
						'description' => __( 'Default: 20.', 'rafflepress' ),
					),
				),
				'required'   => array( 'giveaway_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'contestants', 'total', 'page', 'pages' ),
				'properties' => array(
					'contestants' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'id'         => array( 'type' => 'integer' ),
								'email'      => array( 'type' => 'string' ),
								'name'       => array( 'type' => 'string' ),
								'status'     => array(
									'type' => 'string',
									'enum' => array( 'confirmed', 'unconfirmed', 'invalid' ),
								),
								'winner'     => array( 'type' => 'boolean' ),
								'entries'    => array( 'type' => 'integer' ),
								'created_at' => array( 'type' => 'string' ),
							),
						),
					),
					'total'       => array( 'type' => 'integer' ),
					'page'        => array( 'type' => 'integer' ),
					'pages'       => array( 'type' => 'integer' ),
				),
			),
			'execute_callback'    => 'rafflepress_lite_ability_list_contestants',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => $read_only,
			),
		)
	);

	$pick_winners_properties = array(
		'giveaway_id' => array(
			'type'    => 'integer',
			'minimum' => 1,
		),
	);
	$pick_winners_text       = __( 'Pick 1 random winner for an ended giveaway from its confirmed and unconfirmed contestants, as the dashboard does. It refuses a giveaway that has not ended. Each entry is one chance. A contestant who already won cannot win again.', 'rafflepress' );

	wp_register_ability(
		'rafflepress/pick-winners',
		array(
			'label'               => __( 'Pick Winners', 'rafflepress' ),
			'description'         => $pick_winners_text,
			'category'            => 'rafflepress',
			'input_schema'        => array(
				'type'       => 'object',
				'properties' => $pick_winners_properties,
				'required'   => array( 'giveaway_id' ),
			),
			'output_schema'       => array(
				'type'       => 'object',
				'required'   => array( 'winners' ),
				'properties' => array(
					'winners' => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => array(
								'contestant_id' => array( 'type' => 'integer' ),
								'entry_id'      => array( 'type' => 'integer' ),
								'name'          => array( 'type' => 'string' ),
								'email'         => array( 'type' => 'string' ),
							),
						),
					),
				),
			),
			'execute_callback'    => 'rafflepress_lite_ability_pick_winners',
			'permission_callback' => 'rafflepress_lite_ability_can_view',
			'meta'                => array(
				'show_in_rest' => true,
				'mcp'          => array( 'public' => true ),
				'annotations'  => array(
					'readonly'    => false,
					'destructive' => true,
					'idempotent'  => false,
				),
			),
		)
	);

}

// -----------------------------------------------------------------------------
// Permissions: the same capability filters as the admin screens.
// -----------------------------------------------------------------------------

/**
 * The dashboard capability. It gates the RafflePress menu and the giveaway and contestant screens.
 *
 * @return bool
 */
function rafflepress_lite_ability_can_view() {
	return current_user_can( apply_filters( 'rafflepress_menu_capability', 'edit_others_posts' ) );
}

/**
 * The capability of the dashboard Add New action.
 *
 * @return bool
 */
function rafflepress_lite_ability_can_create() {
	return current_user_can( apply_filters( 'rafflepress_create_giveaway_capability', 'edit_others_posts' ) );
}

/**
 * The capability of the giveaway builder save.
 *
 * @return bool
 */
function rafflepress_lite_ability_can_edit() {
	return current_user_can( apply_filters( 'rafflepress_builder_capability', 'edit_others_posts' ) );
}


// -----------------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------------

/**
 * Prepare an ability run. Create or upgrade the tables as wp-admin does, because a site that
 * WP-CLI set up may have no tables yet. Then load the admin handler files. These files load
 * only in wp-admin. A REST request is not wp-admin.
 */
function rafflepress_lite_ability_prepare() {
	rafflepress_lite_db();
	require_once RAFFLEPRESS_PLUGIN_PATH . 'app/giveaway.php';
	require_once RAFFLEPRESS_PLUGIN_PATH . 'app/entry.php';
}

/**
 * Get a giveaway row with its counts.
 *
 * @param int $id The giveaway ID.
 * @return object|null
 */
function rafflepress_lite_ability_get_giveaway_row( $id ) {
	global $wpdb;
	$sql = rafflepress_lite_ability_giveaway_select_sql() . ' WHERE g.id = %d';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct query on a custom RafflePress table (no core API); real-time data. The SQL is fixed text and $wpdb->prefix. Each value goes through prepare().
	return $wpdb->get_row( $wpdb->prepare( $sql, $id ) );
}

/**
 * The SELECT of a giveaway row with its entry, contestant and winner counts.
 *
 * @return string
 */
function rafflepress_lite_ability_giveaway_select_sql() {
	global $wpdb;
	$giveaways   = $wpdb->prefix . 'rafflepress_giveaways';
	$entries     = $wpdb->prefix . 'rafflepress_entries';
	$contestants = $wpdb->prefix . 'rafflepress_contestants';

	return "SELECT g.*,
		(SELECT COUNT(*) FROM $entries e WHERE e.giveaway_id = g.id AND e.deleted_at IS NULL) AS entries_count,
		(SELECT COUNT(*) FROM $contestants c WHERE c.giveaway_id = g.id) AS contestants_count,
		(SELECT COUNT(*) FROM $contestants c WHERE c.giveaway_id = g.id AND c.winner = 1) AS winners_count
		FROM $giveaways g";
}

/**
 * Get a UTC timestamp from a giveaway date column.
 *
 * @param string|null $value The column value.
 * @return int|false False for an empty date.
 */
function rafflepress_lite_ability_timestamp( $value ) {
	if ( empty( $value ) || '0000-00-00 00:00:00' === $value ) {
		return false;
	}
	return strtotime( $value . ' UTC' );
}

/**
 * Get the status of a giveaway row. The rules are the same as the dashboard status column.
 *
 * @param object $row The giveaway row.
 * @return string draft, upcoming, running, ended, disabled or archived.
 */
function rafflepress_lite_ability_giveaway_status( $row ) {
	if ( ! empty( $row->deleted_at ) ) {
		return 'archived';
	}
	if ( empty( $row->active ) ) {
		return 'disabled';
	}
	$starts = rafflepress_lite_ability_timestamp( $row->starts );
	$ends   = rafflepress_lite_ability_timestamp( $row->ends );
	if ( ! $starts || ! $ends ) {
		return 'draft';
	}
	if ( time() < $starts ) {
		return 'upcoming';
	}
	if ( time() < $ends ) {
		return 'running';
	}
	return 'ended';
}

/**
 * Format a giveaway row for an ability response.
 *
 * @param object $row The giveaway row with its counts.
 * @return array
 */
function rafflepress_lite_ability_format_giveaway( $row ) {
	$id     = absint( $row->id );
	$starts = rafflepress_lite_ability_timestamp( $row->starts );
	$ends   = rafflepress_lite_ability_timestamp( $row->ends );

	return array(
		'id'          => $id,
		'name'        => (string) $row->name,
		'template'    => (string) $row->giveawaytemplate_id,
		'status'      => rafflepress_lite_ability_giveaway_status( $row ),
		'active'      => ! empty( $row->active ),
		'starts'      => ( $starts && $ends ) ? gmdate( 'c', $starts ) : null,
		'ends'        => ( $starts && $ends ) ? gmdate( 'c', $ends ) : null,
		'entries'     => absint( $row->entries_count ),
		'contestants' => absint( $row->contestants_count ),
		'winners'     => absint( $row->winners_count ),
		'url'         => add_query_arg(
			array(
				'rafflepress_page' => 'rafflepress_render',
				'rafflepress_id'   => $id,
			),
			home_url( '/' )
		),
		'edit_url'    => admin_url( 'admin.php?page=rafflepress_lite_builder&id=' . $id . '#/setup/' . $id ),
	);
}

/**
 * The error for a giveaway ID that does not exist.
 *
 * @return WP_Error
 */
function rafflepress_lite_ability_not_found() {
	return new WP_Error( 'rafflepress_giveaway_not_found', __( 'The giveaway does not exist.', 'rafflepress' ), array( 'status' => 404 ) );
}

/**
 * Get the page number and the page size from an ability input.
 *
 * @param array $input The ability input.
 * @return int[] The page and the page size.
 */
function rafflepress_lite_ability_paging( $input ) {
	$page     = ! empty( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
	$per_page = ! empty( $input['per_page'] ) ? min( 100, max( 1, absint( $input['per_page'] ) ) ) : 20;
	return array( $page, $per_page );
}

// -----------------------------------------------------------------------------
// Execute callbacks
// -----------------------------------------------------------------------------

/**
 * Execute rafflepress/get-status.
 *
 * @return array
 */
function rafflepress_lite_ability_get_status() {
	rafflepress_lite_ability_prepare();

	$giveaways = array();
	foreach ( rafflepress_lite_giveaway_get_views() as $view => $count ) {
		$giveaways[ $view ] = absint( $count );
	}

	return array(
		'version'        => RAFFLEPRESS_VERSION,
		'build'          => RAFFLEPRESS_BUILD,
		'license_active' => (bool) get_option( 'rafflepress_a', false ),
		'license_name'   => (string) get_option( 'rafflepress_license_name', '' ),
		'giveaways'      => $giveaways,
	);
}

/**
 * Execute rafflepress/list-giveaways.
 *
 * @param array|null $input The ability input.
 * @return array
 */
function rafflepress_lite_ability_list_giveaways( $input = null ) {
	global $wpdb;
	rafflepress_lite_ability_prepare();
	$input                 = is_array( $input ) ? $input : array();
	list( $page, $per_page ) = rafflepress_lite_ability_paging( $input );
	$contestants           = $wpdb->prefix . 'rafflepress_contestants';

	// The same conditions as the dashboard views in rafflepress_lite_giveaway_get_views().
	$ended = 'g.deleted_at IS NULL AND UTC_TIMESTAMP() > g.ends AND g.active = 1';
	$views = array(
		'all'           => 'g.deleted_at IS NULL',
		'running'       => 'g.deleted_at IS NULL AND UTC_TIMESTAMP() > g.starts AND UTC_TIMESTAMP() < g.ends AND g.active = 1',
		'upcoming'      => 'g.deleted_at IS NULL AND UTC_TIMESTAMP() < g.starts AND g.active = 1',
		'ended'         => $ended,
		'needs_winners' => $ended . " AND g.giveawaytemplate_id IN ('basic_giveaway','basic-giveaway') AND NOT EXISTS (SELECT 1 FROM $contestants c WHERE c.giveaway_id = g.id AND c.winner = 1)",
		'archived'      => 'g.deleted_at IS NOT NULL',
	);
	$view  = ( ! empty( $input['view'] ) && isset( $views[ $input['view'] ] ) ) ? $input['view'] : 'all';
	$where = ' WHERE ' . $views[ $view ];

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct query on a custom RafflePress table (no core API); real-time data. The SQL is fixed text and $wpdb->prefix. Each value goes through prepare().
	$total = absint( $wpdb->get_var( 'SELECT COUNT(*) FROM ' . $wpdb->prefix . 'rafflepress_giveaways g' . $where ) );

	$sql = rafflepress_lite_ability_giveaway_select_sql() . $where . ' ORDER BY g.created_at DESC, g.id DESC LIMIT %d OFFSET %d';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct query on a custom RafflePress table (no core API); real-time data. The SQL is fixed text and $wpdb->prefix. Each value goes through prepare().
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $per_page, ( $page - 1 ) * $per_page ) );

	return array(
		'giveaways' => array_map( 'rafflepress_lite_ability_format_giveaway', $rows ),
		'total'     => $total,
		'page'      => $page,
		'pages'     => (int) ceil( $total / $per_page ),
	);
}

/**
 * Execute rafflepress/get-giveaway.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_get_giveaway( $input ) {
	global $wpdb;
	rafflepress_lite_ability_prepare();
	$row = rafflepress_lite_ability_get_giveaway_row( absint( $input['id'] ) );
	if ( empty( $row ) ) {
		return rafflepress_lite_ability_not_found();
	}

	$settings = json_decode( (string) $row->settings );
	$data     = rafflepress_lite_ability_format_giveaway( $row );

	$data['timezone'] = ( is_object( $settings ) && ! empty( $settings->timezone ) && is_string( $settings->timezone ) ) ? $settings->timezone : 'UTC';

	$data['prizes'] = array();
	if ( is_object( $settings ) && ! empty( $settings->prizes ) && is_array( $settings->prizes ) ) {
		foreach ( $settings->prizes as $prize ) {
			if ( ! is_object( $prize ) ) {
				continue;
			}
			$data['prizes'][] = array(
				'name'        => isset( $prize->name ) && is_string( $prize->name ) ? $prize->name : '',
				'description' => isset( $prize->description ) && is_string( $prize->description ) ? $prize->description : '',
				'image'       => isset( $prize->image ) && is_string( $prize->image ) ? $prize->image : '',
			);
		}
	}

	$data['entry_actions'] = array();
	if ( is_object( $settings ) && ! empty( $settings->entry_options ) && is_array( $settings->entry_options ) ) {
		foreach ( $settings->entry_options as $action ) {
			if ( ! is_object( $action ) ) {
				continue;
			}
			$data['entry_actions'][] = array(
				'id'     => isset( $action->id ) && is_scalar( $action->id ) ? (string) $action->id : '',
				'type'   => isset( $action->type ) && is_scalar( $action->type ) ? (string) $action->type : '',
				'name'   => isset( $action->name ) && is_scalar( $action->name ) ? (string) $action->name : '',
				'points' => isset( $action->value ) && is_scalar( $action->value ) ? (string) $action->value : '',
			);
		}
	}

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct query on a custom RafflePress table (no core API); real-time data.
	$winners              = $wpdb->get_results( $wpdb->prepare( 'SELECT id, fname, lname, email FROM ' . $wpdb->prefix . 'rafflepress_contestants WHERE giveaway_id = %d AND winner = 1 ORDER BY id', $data['id'] ) );
	$data['winners_list'] = array();
	foreach ( $winners as $winner ) {
		$data['winners_list'][] = array(
			'contestant_id' => absint( $winner->id ),
			'name'          => trim( $winner->fname . ' ' . $winner->lname ),
			'email'         => (string) $winner->email,
		);
	}

	return $data;
}

/**
 * Execute rafflepress/create-giveaway.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_create_giveaway( $input ) {
	rafflepress_lite_ability_prepare();

	$name = sanitize_text_field( $input['name'] );
	if ( '' === $name ) {
		return new WP_Error( 'rafflepress_invalid_name', __( 'Enter a giveaway name.', 'rafflepress' ), array( 'status' => 400 ) );
	}

	// The dashboard stores basic_giveaway when the user picks the Classic Giveaway template.
	$giveaway = rafflepress_lite_insert_giveaway( $name, 'basic_giveaway' );
	if ( is_wp_error( $giveaway ) ) {
		return $giveaway;
	}

	return rafflepress_lite_ability_format_giveaway( rafflepress_lite_ability_get_giveaway_row( $giveaway['id'] ) );
}

/**
 * Execute rafflepress/update-giveaway.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_update_giveaway( $input ) {
	global $wpdb;
	rafflepress_lite_ability_prepare();

	$id  = absint( $input['id'] );
	$row = rafflepress_lite_ability_get_giveaway_row( $id );
	if ( empty( $row ) ) {
		return rafflepress_lite_ability_not_found();
	}

	$settings = json_decode( (string) $row->settings );
	if ( ! is_object( $settings ) ) {
		$settings = new stdClass();
	}
	$stored = json_decode( (string) $row->settings, true );
	$data   = array();

	if ( isset( $input['name'] ) ) {
		$data['name'] = sanitize_text_field( $input['name'] );
		if ( '' === $data['name'] ) {
			return new WP_Error( 'rafflepress_invalid_name', __( 'Enter a giveaway name.', 'rafflepress' ), array( 'status' => 400 ) );
		}
	}

	if ( isset( $input['prizes'] ) ) {
		$prizes = ( isset( $settings->prizes ) && is_array( $settings->prizes ) ) ? array_values( $settings->prizes ) : array();
		foreach ( $input['prizes'] as $i => $prize_input ) {
			if ( ! isset( $prizes[ $i ] ) || ! is_object( $prizes[ $i ] ) ) {
				$prizes[ $i ] = (object) array(
					'name'        => '',
					'description' => '',
					'image'       => '',
					'video'       => '',
				);
			}
			foreach ( array( 'name', 'description' ) as $key ) {
				if ( isset( $prize_input[ $key ] ) ) {
					$prizes[ $i ]->$key = (string) $prize_input[ $key ];
				}
			}
		}
		$settings->prizes = $prizes;
	}

	if ( isset( $input['starts'] ) || isset( $input['ends'] ) || isset( $input['timezone'] ) ) {
		if ( ! isset( $input['starts'], $input['ends'] ) ) {
			return new WP_Error( 'rafflepress_invalid_dates', __( 'Pass starts and ends together.', 'rafflepress' ), array( 'status' => 400 ) );
		}

		$timezone = ( ! empty( $settings->timezone ) && is_string( $settings->timezone ) ) ? $settings->timezone : 'UTC';
		if ( ! in_array( $timezone, timezone_identifiers_list( DateTimeZone::ALL_WITH_BC ), true ) ) {
			return new WP_Error( 'rafflepress_invalid_timezone', __( 'The timezone is not a PHP timezone, for example America/New_York.', 'rafflepress' ), array( 'status' => 400 ) );
		}

		// The builder stores the local date and the local time apart. The columns hold the UTC time.
		$local = array();
		foreach ( array( 'starts', 'ends' ) as $field ) {
			$parts = explode( ' ', $input[ $field ] );
			$date  = $parts[0];
			$time  = $field . '_time';
			// Lite has no time input. It keeps the stored time, as its builder does.
			$time = isset( $parts[1] ) ? $parts[1] : ( ( isset( $settings->$time ) && is_string( $settings->$time ) ) ? $settings->$time : '' );
			if ( ! checkdate( (int) substr( $date, 5, 2 ), (int) substr( $date, 8, 2 ), (int) substr( $date, 0, 4 ) ) ) {
				return new WP_Error( 'rafflepress_invalid_dates', __( 'A date is not valid.', 'rafflepress' ), array( 'status' => 400 ) );
			}
			// The same date text as the builder save: the date, the time and the timezone.
			$timestamp = strtotime( $date . ' ' . $time . ' ' . $timezone );
			if ( ! $timestamp ) {
				return new WP_Error( 'rafflepress_invalid_dates', __( 'A date is not valid.', 'rafflepress' ), array( 'status' => 400 ) );
			}
			$local[ $field ] = array( $date, $time, $timestamp );
		}
		if ( $local['ends'][2] <= $local['starts'][2] ) {
			return new WP_Error( 'rafflepress_invalid_dates', __( 'The end must be after the start.', 'rafflepress' ), array( 'status' => 400 ) );
		}

		$settings->starts      = $local['starts'][0];
		$settings->starts_time = $local['starts'][1];
		$settings->ends        = $local['ends'][0];
		$settings->ends_time   = $local['ends'][1];
		$settings->timezone    = $timezone;
		$data['starts']        = gmdate( 'Y-m-d H:i:s', $local['starts'][2] );
		$data['ends']          = gmdate( 'Y-m-d H:i:s', $local['ends'][2] );
	}

	// The same rule as the builder save: only an administrator who may post unfiltered HTML saves raw HTML.
	if ( ! ( current_user_can( 'unfiltered_html' ) && current_user_can( 'administrator' ) ) ) {
		$settings = rafflepress_lite_sanitize_untrusted_settings( $settings, is_array( $stored ) ? $stored : array() );
	}
	$data['settings'] = wp_json_encode( $settings );

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct query on a custom RafflePress table (no core API); real-time data or write op, so object caching is not applied.
	$result = $wpdb->update( $wpdb->prefix . 'rafflepress_giveaways', $data, array( 'id' => $id ), null, array( '%d' ) );
	if ( false === $result ) {
		return new WP_Error( 'rafflepress_update_failed', __( 'The giveaway was not saved. Please try again.', 'rafflepress' ), array( 'status' => 500 ) );
	}

	return rafflepress_lite_ability_format_giveaway( rafflepress_lite_ability_get_giveaway_row( $id ) );
}

/**
 * Execute rafflepress/set-giveaway-status.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_set_giveaway_status( $input ) {
	rafflepress_lite_ability_prepare();

	$id     = absint( $input['id'] );
	$action = $input['action'];
	$row    = rafflepress_lite_ability_get_giveaway_row( $id );
	if ( empty( $row ) ) {
		return rafflepress_lite_ability_not_found();
	}

	$status = rafflepress_lite_ability_giveaway_status( $row );
	if ( 'archived' === $status ) {
		return new WP_Error( 'rafflepress_giveaway_archived', __( 'The giveaway is archived. Restore it on the dashboard first.', 'rafflepress' ), array( 'status' => 409 ) );
	}

	if ( 'start' === $action || 'end' === $action ) {
		$starts = rafflepress_lite_ability_timestamp( $row->starts );
		$ends   = rafflepress_lite_ability_timestamp( $row->ends );
		if ( ! $starts || ! $ends ) {
			return new WP_Error( 'rafflepress_giveaway_draft', __( 'The giveaway has no dates. Set them with rafflepress/update-giveaway first.', 'rafflepress' ), array( 'status' => 409 ) );
		}
		if ( 'start' === $action && time() >= $ends ) {
			return new WP_Error( 'rafflepress_giveaway_ended', __( 'The giveaway has ended. Set a later end date with rafflepress/update-giveaway first.', 'rafflepress' ), array( 'status' => 409 ) );
		}
		if ( 'end' === $action && time() < $starts ) {
			return new WP_Error( 'rafflepress_giveaway_not_started', __( 'The giveaway has not started.', 'rafflepress' ), array( 'status' => 409 ) );
		}
		// A start of a running giveaway changes nothing. An end of an ended giveaway changes nothing.
		$already = ( 'start' === $action ) ? time() >= $starts : time() >= $ends;
		if ( $already ) {
			return rafflepress_lite_ability_format_giveaway( $row );
		}
	}

	$result = rafflepress_lite_set_giveaway_status( $id, $action );
	if ( is_wp_error( $result ) ) {
		return $result;
	}

	return rafflepress_lite_ability_format_giveaway( rafflepress_lite_ability_get_giveaway_row( $id ) );
}

/**
 * Execute rafflepress/list-contestants.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_list_contestants( $input ) {
	global $wpdb;
	rafflepress_lite_ability_prepare();
	$giveaway_id = absint( $input['giveaway_id'] );
	if ( ! rafflepress_lite_ability_get_giveaway_row( $giveaway_id ) ) {
		return rafflepress_lite_ability_not_found();
	}

	list( $page, $per_page ) = rafflepress_lite_ability_paging( $input );
	$contestants           = $wpdb->prefix . 'rafflepress_contestants';
	$entries               = $wpdb->prefix . 'rafflepress_entries';

	// The same filters as the Contestants screen. "all" includes invalid contestants there too.
	$filters = array(
		'all'         => '',
		'confirmed'   => " AND c.status = 'confirmed'",
		'unconfirmed' => " AND c.status = 'unconfirmed'",
		'invalid'     => " AND c.status = 'invalid'",
		'winners'     => ' AND c.winner = 1',
	);
	$filter  = ( ! empty( $input['filter'] ) && isset( $filters[ $input['filter'] ] ) ) ? $input['filter'] : 'all';
	$where   = ' WHERE c.giveaway_id = %d' . $filters[ $filter ];

	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct query on a custom RafflePress table (no core API); real-time data. The SQL is fixed text and $wpdb->prefix. Each value goes through prepare().
	$total = absint( $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $contestants c" . $where, $giveaway_id ) ) );

	$sql = "SELECT c.id, c.email, c.fname, c.lname, c.status, c.winner, c.created_at,
		(SELECT COUNT(*) FROM $entries e WHERE e.contestant_id = c.id AND e.deleted_at IS NULL) AS entries_count
		FROM $contestants c" . $where . ' ORDER BY c.winner DESC, c.created_at DESC, c.id DESC LIMIT %d OFFSET %d';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Direct query on a custom RafflePress table (no core API); real-time data. The SQL is fixed text and $wpdb->prefix. Each value goes through prepare().
	$rows = $wpdb->get_results( $wpdb->prepare( $sql, $giveaway_id, $per_page, ( $page - 1 ) * $per_page ) );

	$list = array();
	foreach ( $rows as $row ) {
		$list[] = array(
			'id'         => absint( $row->id ),
			'email'      => (string) $row->email,
			'name'       => trim( $row->fname . ' ' . $row->lname ),
			'status'     => (string) $row->status,
			'winner'     => ! empty( $row->winner ),
			'entries'    => absint( $row->entries_count ),
			'created_at' => gmdate( 'c', strtotime( $row->created_at . ' UTC' ) ),
		);
	}

	return array(
		'contestants' => $list,
		'total'       => $total,
		'page'        => $page,
		'pages'       => (int) ceil( $total / $per_page ),
	);
}

/**
 * Execute rafflepress/pick-winners.
 *
 * @param array $input The ability input.
 * @return array|WP_Error
 */
function rafflepress_lite_ability_pick_winners( $input ) {
	global $wpdb;
	rafflepress_lite_ability_prepare();

	$giveaway_id = absint( $input['giveaway_id'] );
	$row         = rafflepress_lite_ability_get_giveaway_row( $giveaway_id );
	if ( ! $row ) {
		return rafflepress_lite_ability_not_found();
	}
	// The dashboard offers the draw only for an ended giveaway.
	if ( 'ended' !== rafflepress_lite_ability_giveaway_status( $row ) ) {
		return new WP_Error( 'rafflepress_giveaway_not_ended', __( 'This giveaway has not ended yet. You can pick winners after it ends.', 'rafflepress' ), array( 'status' => 409 ) );
	}

	// Lite draws 1 winner from confirmed and unconfirmed contestants, as its dashboard does.
	$number_of_winners = 1;
	$qualified         = 'unconfirmed';

	$drawn = rafflepress_lite_draw_winners( $giveaway_id, $number_of_winners, $qualified );
	if ( empty( $drawn ) ) {
		return new WP_Error( 'rafflepress_no_eligible_contestants', __( 'No contestant can win. The giveaway has no entries from contestants who have not won yet.', 'rafflepress' ), array( 'status' => 409 ) );
	}

	$winners = array();
	foreach ( $drawn as $winner ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Direct query on a custom RafflePress table (no core API); real-time data.
		$contestant = $wpdb->get_row( $wpdb->prepare( 'SELECT fname, lname, email FROM ' . $wpdb->prefix . 'rafflepress_contestants WHERE id = %d', $winner->contestant_id ) );
		$winners[]  = array(
			'contestant_id' => absint( $winner->contestant_id ),
			'entry_id'      => absint( $winner->entry_id ),
			'name'          => $contestant ? trim( $contestant->fname . ' ' . $contestant->lname ) : '',
			'email'         => $contestant ? (string) $contestant->email : '',
		);
	}

	return array( 'winners' => $winners );
}

