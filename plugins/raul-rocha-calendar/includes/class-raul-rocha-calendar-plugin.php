<?php
/**
 * Main plugin orchestrator.
 *
 * @package RaulRochaCalendar_Calendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Coordinates dependency loading and hook registration.
 */
final class RaulRochaCalendar_Plugin {
	/**
	 * Singleton instance.
	 *
	 * @var RaulRochaCalendar_Plugin|null
	 */
	private static ?RaulRochaCalendar_Plugin $instance = null;

	/**
	 * Hook loader.
	 *
	 * @var RaulRochaCalendar_Loader
	 */
	private RaulRochaCalendar_Loader $loader;

	/**
	 * Returns the singleton instance.
	 */
	public static function get_instance(): RaulRochaCalendar_Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		$this->load_dependencies();
		$this->loader = new RaulRochaCalendar_Loader();
		$this->define_hooks();
	}

	/**
	 * Loads required classes and helpers.
	 */
	private function load_dependencies(): void {
		require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/helpers.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-loader.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-assets.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'includes/class-raul-rocha-calendar-rest-meta.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/events/class-raul-rocha-calendar-events-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/venues/class-raul-rocha-calendar-venues-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/organizers/class-raul-rocha-calendar-organizers-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/calendars/class-raul-rocha-calendars-cpt.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/calendars/class-raul-rocha-calendar-renderer.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/filters/class-raul-rocha-calendar-basic-filters.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/shortcodes/class-raul-rocha-calendar-shortcode.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'public/class-raul-rocha-calendar-single-event.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/events/class-raul-rocha-calendar-events-meta.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/venues/class-raul-rocha-calendar-venues-meta.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/organizers/class-raul-rocha-calendar-organizers-meta.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/calendars/class-raul-rocha-calendar-calendars-meta.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/events/class-raul-rocha-calendar-events-query.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/events/class-raul-rocha-calendar-events-view-model.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'public/class-raul-rocha-calendar-event-schema.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'modules/ical/class-raul-rocha-calendar-ical-generator.php';
		require_once RAUL_ROCHA_CALENDAR_PATH . 'admin/class-raul-rocha-calendar-admin-columns.php';
	}

	/**
	 * Registers plugin hooks.
	 */
	private function define_hooks(): void {
		$assets             = new RaulRochaCalendar_Assets();
		$rest_meta          = new RaulRochaCalendar_REST_Meta();
		$events_cpt         = new RaulRochaCalendar_Events_CPT();
		$events_meta        = new RaulRochaCalendar_Events_Meta();
		$venues_cpt         = new RaulRochaCalendar_Venues_CPT();
		$venues_meta        = new RaulRochaCalendar_Venues_Meta();
		$organizers_cpt     = new RaulRochaCalendar_Organizers_CPT();
		$organizers_meta    = new RaulRochaCalendar_Organizers_Meta();
		$calendars_cpt      = new RaulRochaCalendar_Calendars_CPT();
		$calendars_meta     = new RaulRochaCalendar_Calendars_Meta();
		$calendar_shortcode = new RaulRochaCalendar_Calendar_Shortcode();
		$single_event       = new RaulRochaCalendar_Single_Event();
		$event_schema       = new RaulRochaCalendar_Event_Schema();
		$ical_generator     = new RaulRochaCalendar_Ical_Generator();
		$admin_columns      = new RaulRochaCalendar_Admin_Columns();

		$this->loader->add_action( 'wp_enqueue_scripts', $assets, 'register_public_assets', 10, 0 );
		$this->loader->add_action( 'wp_enqueue_scripts', $assets, 'enqueue_public_assets', 20, 0 );
		$this->loader->add_action( 'admin_enqueue_scripts', $assets, 'register_admin_assets', 10, 0 );
		$this->loader->add_action( 'admin_enqueue_scripts', $assets, 'enqueue_admin_assets' );

		$this->loader->add_action( 'init', $events_cpt, 'register_post_type' );
		$this->loader->add_action( 'init', $events_cpt, 'register_taxonomies' );
		$this->loader->add_action( 'init', $venues_cpt, 'register_post_type' );
		$this->loader->add_action( 'init', $organizers_cpt, 'register_post_type' );
		$this->loader->add_action( 'init', $calendars_cpt, 'register_post_type' );
		$this->loader->add_action( 'init', $calendar_shortcode, 'register_shortcode' );
		$this->loader->add_action( 'init', $rest_meta, 'register_meta', 20, 0 );

		$this->loader->add_filter( 'template_include', $single_event, 'load_single_event_template' );
		$this->loader->add_action( 'wp_head', $event_schema, 'render_event_schema', 20, 0 );
		$this->loader->add_filter( 'query_vars', $ical_generator, 'register_query_vars' );
		$this->loader->add_action( 'template_redirect', $ical_generator, 'handle_ical_download', 0, 0 );

		$this->loader->add_action( 'add_meta_boxes', $events_meta, 'add_meta_boxes' );
		$this->loader->add_action( 'save_post_' . RaulRochaCalendar_Events_CPT::POST_TYPE, $events_meta, 'save_event_meta', 10, 3 );
		$this->loader->add_filter( 'wp_insert_post_data', $events_meta, 'require_start_date_before_publish', 10, 2 );
		$this->loader->add_action( 'admin_notices', $events_meta, 'render_admin_notices' );
		$this->loader->add_action( 'add_meta_boxes', $venues_meta, 'add_meta_boxes' );
		$this->loader->add_action( 'save_post_' . RaulRochaCalendar_Venues_CPT::POST_TYPE, $venues_meta, 'save_venue_meta', 10, 3 );

		$this->loader->add_action( 'add_meta_boxes', $organizers_meta, 'add_meta_boxes' );
		$this->loader->add_action( 'save_post_' . RaulRochaCalendar_Organizers_CPT::POST_TYPE, $organizers_meta, 'save_organizer_meta', 10, 3 );

		$this->loader->add_action( 'add_meta_boxes', $calendars_meta, 'add_meta_boxes' );
		$this->loader->add_action( 'save_post_' . RaulRochaCalendar_Calendars_CPT::POST_TYPE, $calendars_meta, 'save_calendar_meta', 10, 3 );

		$this->loader->add_filter( 'manage_' . RaulRochaCalendar_Events_CPT::POST_TYPE . '_posts_columns', $admin_columns, 'event_columns' );
		$this->loader->add_action( 'manage_' . RaulRochaCalendar_Events_CPT::POST_TYPE . '_posts_custom_column', $admin_columns, 'render_event_column', 10, 2 );
		$this->loader->add_filter( 'manage_edit-' . RaulRochaCalendar_Events_CPT::POST_TYPE . '_sortable_columns', $admin_columns, 'sortable_event_columns' );
		$this->loader->add_filter( 'request', $admin_columns, 'sort_event_columns' );
		$this->loader->add_filter( 'manage_' . RaulRochaCalendar_Venues_CPT::POST_TYPE . '_posts_columns', $admin_columns, 'venue_columns' );
		$this->loader->add_action( 'manage_' . RaulRochaCalendar_Venues_CPT::POST_TYPE . '_posts_custom_column', $admin_columns, 'render_venue_column', 10, 2 );
		$this->loader->add_filter( 'manage_' . RaulRochaCalendar_Organizers_CPT::POST_TYPE . '_posts_columns', $admin_columns, 'organizer_columns' );
		$this->loader->add_action( 'manage_' . RaulRochaCalendar_Organizers_CPT::POST_TYPE . '_posts_custom_column', $admin_columns, 'render_organizer_column', 10, 2 );
		$this->loader->add_filter( 'manage_' . RaulRochaCalendar_Calendars_CPT::POST_TYPE . '_posts_columns', $admin_columns, 'calendar_columns' );
		$this->loader->add_action( 'manage_' . RaulRochaCalendar_Calendars_CPT::POST_TYPE . '_posts_custom_column', $admin_columns, 'render_calendar_column', 10, 2 );
	}

	/**
	 * Executes registered hooks.
	 */
	public function run(): void {
		$this->loader->run();
	}
}
