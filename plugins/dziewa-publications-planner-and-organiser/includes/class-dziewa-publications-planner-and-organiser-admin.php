<?php
/**
 * Strona w kokpicie: kalendarz tygodniowy.
 *
 * @package DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Ekran administracyjny.
 */
class DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Admin {

	/**
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Admin ?page= slug (add_posts_page).
	 */
	public const PAGE_SLUG = 'dziewa-publications-planner-and-organiser';

	/**
	 * URL query: dpc_m = Y-m-d (any day in that week).
	 */
	public const Q_WEEK = 'dpc_m';

	/**
	 * Category filter: term ID.
	 */
	public const Q_CAT = 'dpc_cat';

	/**
	 * GET _wpnonce action when reading calendar navigation query args (week / category).
	 */
	private const CALENDAR_NAV_NONCE_ACTION = 'dziewa_publications_planner_calendar_nav';

	/**
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'admin_init', array( $this, 'maybe_redirect_legacy_screen' ), 0 );
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
	}

	/**
	 * Klasa body — spójne stylowanie ekranu (inna niż lista wpisów).
	 *
	 * @param string $classes Klasy.
	 * @return string
	 */
	public function body_class( $classes ) {
		if ( ! function_exists( 'get_current_screen' ) ) {
			return $classes;
		}
		$screen = get_current_screen();
		if ( $screen && ( 'post_page_' . self::PAGE_SLUG ) === $screen->id ) {
			$classes .= ' dpc-calendar-screen';
		}
		return $classes;
	}

	/**
	 * Redirect old ?page=dziewa-publication-calendar bookmarks to the current slug.
	 *
	 * @return void
	 */
	public function maybe_redirect_legacy_screen() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		if ( ! isset( $_GET['page'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$page = sanitize_text_field( wp_unslash( (string) $_GET['page'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'dziewa-publication-calendar' !== $page ) {
			return;
		}
		if ( ! isset( $GLOBALS['pagenow'] ) || 'edit.php' !== $GLOBALS['pagenow'] ) {
			return;
		}
		$allowed = array( self::Q_WEEK, self::Q_CAT, 'kp_m', 'kp_cat' );
		$query   = array(
			'page' => self::PAGE_SLUG,
		);
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Legacy bookmark: allowlisted GET keys only, sanitized; redirect URL gets fresh nonce. User verified via edit_posts above.
		foreach ( $allowed as $key ) {
			if ( ! isset( $_GET[ $key ] ) ) {
				continue;
			}
			if ( self::Q_WEEK === $key || 'kp_m' === $key ) {
				$query[ $key ] = sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) );
			} else {
				$query[ $key ] = (string) absint( wp_unslash( $_GET[ $key ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$url = add_query_arg( $query, admin_url( 'edit.php' ) );
		$url = add_query_arg( '_wpnonce', wp_create_nonce( self::CALENDAR_NAV_NONCE_ACTION ), $url );
		wp_safe_redirect( $url, 301 );
		exit;
	}

	/**
	 * Rejestracja strony w menu Wpisy.
	 */
	public function register_menu() {
		add_posts_page(
			'DZIEWA Publications Planner and Organiser', // phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- Brand name stays in English (not translated).
			__( 'DZIEWA Publications Planner', 'dziewa-publications-planner-and-organiser' ),
			'edit_posts',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Adres ekranu kalendarza; null = pomiń dany parametr.
	 *
	 * @param string|null $week_ymd Week: any Y-m-d; null = current (URL without dpc_m).
	 * @param int|null    $cat_id  Filtr; null/0 = wszystkie.
	 * @return string
	 */
	public static function build_calendar_url( $week_ymd = null, $cat_id = null ) {
		$b = admin_url( 'edit.php?page=' . self::PAGE_SLUG );
		if ( $week_ymd ) {
			$b = add_query_arg( self::Q_WEEK, $week_ymd, $b );
		}
		$c = null !== $cat_id ? (int) $cat_id : 0;
		if ( $c > 0 ) {
			$b = add_query_arg( self::Q_CAT, $c, $b );
		}
		return add_query_arg( '_wpnonce', wp_create_nonce( self::CALENDAR_NAV_NONCE_ACTION ), $b );
	}

	/**
	 * Verify _wpnonce for calendar GET navigation (week / category parameters).
	 *
	 * @return bool
	 */
	private static function verify_calendar_nav_nonce() {
		if ( ! isset( $_GET['_wpnonce'] ) ) {
			return false;
		}
		return (bool) wp_verify_nonce(
			sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ),
			self::CALENDAR_NAV_NONCE_ACTION
		);
	}

	/**
	 * Pobierz początek bieżącego / wybranego tygodnia (pon. 00:00).
	 *
	 * @return int Unix
	 */
	public static function resolve_week_start() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified when week query args are present.
		$raw_get = '';
		if ( isset( $_GET[ self::Q_WEEK ] ) ) {
			$raw_get = sanitize_text_field( wp_unslash( (string) $_GET[ self::Q_WEEK ] ) );
		}
		if ( '' === $raw_get && isset( $_GET['kp_m'] ) ) {
			$raw_get = sanitize_text_field( wp_unslash( (string) $_GET['kp_m'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( '' !== $raw_get && ! self::verify_calendar_nav_nonce() ) {
			return DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_start_monday();
		}
		if ( '' !== $raw_get ) {
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw_get ) ) {
				$dt = DateTime::createFromFormat( 'Y-m-d', $raw_get, wp_timezone() );
				if ( $dt instanceof DateTime ) {
					return DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_start_monday( (int) $dt->getTimestamp() );
				}
			}
		}
		return DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_start_monday();
	}

	/**
	 * @return int 0 = brak.
	 */
	public static function resolve_filter_cat() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce verified when category query arg is present.
		$key = self::Q_CAT;
		if ( ! isset( $_GET[ $key ] ) && isset( $_GET['kp_cat'] ) ) {
			$key = 'kp_cat';
		}
		if ( ! isset( $_GET[ $key ] ) ) {
			return 0;
		}
		if ( ! self::verify_calendar_nav_nonce() ) {
			return 0;
		}
		$n = absint( wp_unslash( $_GET[ $key ] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( $n < 0 ) {
			return 0;
		}
		$t = get_term( $n, 'category' );
		return ( $t && ! is_wp_error( $t ) ) ? (int) $n : 0;
	}

	/**
	 * Czy bieżący request to ekran kalendarza (nie tylko $hook — różnice wtyczek / WP).
	 *
	 * @param string $hook Z admin_enqueue_scripts.
	 * @return bool
	 */
	private function is_calendar_screen( $hook ) {
		$expected = 'post_page_' . self::PAGE_SLUG;
		if ( $expected === $hook ) {
			return true;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Screen detection only.
		if ( ! isset( $_GET['page'] ) || sanitize_text_field( wp_unslash( (string) $_GET['page'] ) ) !== self::PAGE_SLUG ) {
			return false;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		return isset( $GLOBALS['pagenow'] ) && 'edit.php' === $GLOBALS['pagenow'];
	}

	/**
	 * Minimalne style tabeli — działają nawet gdy plik .css nie załaduje się z sieci (widefat + layout).
	 *
	 * @return string
	 */
	private function get_inline_base_css() {
		return '.dpc-panels{display:flex;flex-direction:column;gap:1rem;align-items:stretch;}'
			. '.dpc-week-panel--current{padding:.75rem;border:2px solid #2271b1;border-radius:10px;background:#f0f6fc;box-shadow:0 4px 14px rgba(34,113,177,.14)}'
			. '.dpc-week-panel--current .dpc-week-outer{min-height:min(28vh,15rem);}'
			. '.dpc-week-panel--adjacent{padding:.55rem;border:1px solid #dcdcde;border-left:4px solid #8c8f97;border-radius:8px;background:#f6f7f7;}'
			. '.dpc-week-strip{display:flex;flex-direction:column;align-items:stretch;gap:.32rem;width:100%;}'
			. '.dpc-week-outer{flex:1 1 auto;width:100%;min-width:0;max-width:100%;overflow-x:auto;-webkit-overflow-scrolling:touch;}'
			. '.dpc-preview-week-frame{display:block;box-sizing:border-box;width:100%;height:auto;max-height:min(85vh,52rem);overflow:auto;resize:vertical;-webkit-overflow-scrolling:touch;}'
			. '.dpc-preview-week-frame .dpc-week-outer{overflow-x:visible;}'
			. '.dpc-sidebar{width:100%;}'
			. 'table.dpc-week-table{table-layout:fixed!important;width:100%!important;border-collapse:separate;border-spacing:0;}'
			. 'table.dpc-week-table th,table.dpc-week-table td{vertical-align:top;border:1px solid #c3c4c7;}'
			. 'table.dpc-week-table .dpc-th-inner{display:flex;align-items:baseline;justify-content:space-between;gap:.35rem;}'
			. 'table.dpc-week-table th.dpc-th--today,table.dpc-week-table td.dpc-td--today{box-shadow:inset 0 0 0 2px #72a0d0;}';
	}

	/**
	 * @param string $hook Suffix strony.
	 */
	public function enqueue( $hook ) {
		if ( ! $this->is_calendar_screen( $hook ) ) {
			return;
		}
		$css_rel  = 'admin/calendar.css';
		$css_path = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . $css_rel;
		$css_ver  = is_readable( $css_path ) ? (string) filemtime( $css_path ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_style(
			'dziewa-publications-planner-and-organiser',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . $css_rel,
			array( 'dashicons' ),
			$css_ver
		);
		wp_add_inline_style(
			'dziewa-publications-planner-and-organiser',
			wp_strip_all_tags( $this->get_inline_base_css(), true )
		);
		$js_rest_api_path = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/dziewa-publications-planner-admin-rest-api.js';
		$js_rest_api_ver  = is_readable( $js_rest_api_path ) ? (string) filemtime( $js_rest_api_path ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-rest-api',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/dziewa-publications-planner-admin-rest-api.js',
			array( 'jquery', 'wp-api-fetch' ),
			$js_rest_api_ver,
			true
		);
		$js_ver = is_readable( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-dnd.js' ) ? (string) filemtime( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-dnd.js' ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_script( 'jquery-ui-draggable' );
		wp_enqueue_script( 'jquery-ui-droppable' );
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-dnd',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/calendar-dnd.js',
			array( 'jquery', 'jquery-ui-draggable', 'jquery-ui-droppable', 'dziewa-publications-planner-and-organiser-rest-api' ),
			$js_ver,
			true
		);
		$js_modal_ver = is_readable( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-modal.js' ) ? (string) filemtime( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-modal.js' ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-modal',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/calendar-modal.js',
			array( 'jquery', 'jquery-ui-autocomplete', 'dziewa-publications-planner-and-organiser-dnd' ),
			$js_modal_ver,
			true
		);
		$js_week_nav_ver = is_readable( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-week-nav.js' ) ? (string) filemtime( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-week-nav.js' ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-week-nav',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/calendar-week-nav.js',
			array(),
			$js_week_nav_ver,
			true
		);
		$l10n = array(
			'root'     => esc_url_raw( rest_url( 'dziewa-publications-planner-and-organiser/v1' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'ajaxErr'  => esc_html( __( 'Something went wrong.', 'dziewa-publications-planner-and-organiser' ) ),
		);
		wp_localize_script( 'dziewa-publications-planner-and-organiser-dnd', 'dziewaPublicationsPlannerDnd', $l10n );
		wp_localize_script(
			'dziewa-publications-planner-and-organiser-modal',
			'dziewaPublicationsPlannerModal',
			array(
				'root'  => $l10n['root'],
				'nonce' => $l10n['nonce'],
				'saveErr'      => esc_html( __('Could not save.', 'dziewa-publications-planner-and-organiser') ),
				'dupErr'       => esc_html( __('Could not create a copy.', 'dziewa-publications-planner-and-organiser') ),
				'dupOk'        => esc_html( __('Copy created. Reloading…', 'dziewa-publications-planner-and-organiser') ),
				'trashErr'     => esc_html( __('Could not move to trash.', 'dziewa-publications-planner-and-organiser') ),
				'trashConfirm' => esc_html( __('Move this post to trash?', 'dziewa-publications-planner-and-organiser') ),
			)
		);
		$js_adj_lazy_ver = is_readable( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-adj-week-lazy.js' ) ? (string) filemtime( DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/calendar-adj-week-lazy.js' ) : DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_VERSION;
		wp_enqueue_script(
			'dziewa-publications-planner-and-organiser-adj-lazy',
			DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_URL . 'admin/calendar-adj-week-lazy.js',
			array( 'wp-api-fetch', 'dziewa-publications-planner-and-organiser-dnd' ),
			$js_adj_lazy_ver,
			true
		);
		wp_localize_script(
			'dziewa-publications-planner-and-organiser-adj-lazy',
			'dziewaPublicationsPlannerAdjLazy',
			array(
				'loadErr' => esc_html( __('Could not load week preview.', 'dziewa-publications-planner-and-organiser') ),
			)
		);
	}

	/**
	 * Ostatnie szkice (do kolumn: przeciągnij, aby ustawić termin w danym dniu).
	 *
	 * @return WP_Post[]
	 */
	public static function get_unscheduled_drafts() {
		$q = get_posts(
			array(
				'post_type'              => 'post',
				'post_status'            => 'draft',
				'posts_per_page'         => 20,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_meta_cache' => false,
			)
		);
		return is_array( $q ) ? $q : array();
	}

	/**
	 * Render ekranu.
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'includes/class-dziewa-publications-planner-and-organiser-item-render.php';
		$week_start = self::resolve_week_start();
		$week_end   = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_end_sunday( $week_start );
		$cat_id     = self::resolve_filter_cat();
		$posts      = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::get_posts_for_range( $week_start, $week_end, 'post', $cat_id );
		$all_ids    = array_map( 'intval', wp_list_pluck( $posts, 'ID' ) );
		if ( ! empty( $all_ids ) ) {
			update_object_term_cache( $all_ids, 'post' );
		}
		$by_day         = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::group_by_day( $posts );
		$columns        = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::get_week_columns( $week_start );
		$unscheduled    = self::get_unscheduled_drafts();
		$category_list  = get_terms(
			array(
				'taxonomy'               => 'category',
				'hide_empty'             => false,
				'update_term_meta_cache' => true,
			)
		);
		if ( is_wp_error( $category_list ) ) {
			$category_list = array();
		}
		$cat_filter_lbl = '';
		if ( $cat_id > 0 ) {
			$tt = get_term( (int) $cat_id, 'category' );
			$cat_filter_lbl = ( is_object( $tt ) && ! is_wp_error( $tt ) && isset( $tt->name ) ) ? (string) $tt->name : '';
		}

		$prev = new DateTime( 'now', wp_timezone() );
		$prev->setTimestamp( (int) $week_start );
		$prev->modify( '-7 day' );
		$next = new DateTime( 'now', wp_timezone() );
		$next->setTimestamp( (int) $week_start );
		$next->modify( '+7 day' );

		$cat_param = $cat_id > 0 ? $cat_id : null;
		$week_m    = ( new DateTime( 'now', wp_timezone() ) );
		$week_m->setTimestamp( (int) $week_start );
		$week_m_ymd = $week_m->format( 'Y-m-d' );

		$url_today    = self::build_calendar_url( null, $cat_param );
		$url_prev     = self::build_calendar_url( $prev->format( 'Y-m-d' ), $cat_param );
		$url_next     = self::build_calendar_url( $next->format( 'Y-m-d' ), $cat_param );
		$url_all_cats = self::build_calendar_url( $week_m_ymd, null );
		$label_week   = wp_date( 'j F Y', (int) $week_start, wp_timezone() )
			. ' – '
			. wp_date( 'j F Y', (int) $week_end, wp_timezone() );

		$week_prev_start = (int) $week_start - 7 * DAY_IN_SECONDS;
		$week_next_start = (int) $week_start + 7 * DAY_IN_SECONDS;
		$week_prev_end   = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_end_sunday( $week_prev_start );
		$week_next_end   = DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_Week_Query::week_end_sunday( $week_next_start );

		$label_week_prev_ui = wp_date( 'j F Y', (int) $week_prev_start, wp_timezone() )
			. ' – '
			. wp_date( 'j F Y', (int) $week_prev_end, wp_timezone() );
		$label_week_next_ui = wp_date( 'j F Y', (int) $week_next_start, wp_timezone() )
			. ' – '
			. wp_date( 'j F Y', (int) $week_next_end, wp_timezone() );

		$week_prev_monday_ymd = $prev->format( 'Y-m-d' );
		$week_next_monday_ymd = $next->format( 'Y-m-d' );

		require_once DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_PATH . 'admin/view-week.php';

		DZIEWA_PUBLICATIONS_PLANNER_AND_ORGANISER_render_week_view(
			compact(
				'week_start',
				'week_end',
				'cat_id',
				'posts',
				'by_day',
				'columns',
				'unscheduled',
				'category_list',
				'cat_filter_lbl',
				'week_m_ymd',
				'url_today',
				'url_prev',
				'url_next',
				'url_all_cats',
				'label_week',
				'label_week_prev_ui',
				'label_week_next_ui',
				'week_prev_monday_ymd',
				'week_next_monday_ymd'
			)
		);
	}
}
