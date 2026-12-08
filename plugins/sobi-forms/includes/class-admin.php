<?php
/**
 * Admin settings, submissions list, and dashboard notices.
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * WordPress admin UI for SobiForms settings and submissions.
 */
class Sobiforms_Admin {

	const SUBMISSIONS_INBOX_PER_PAGE = 50;

	/** Cap for Kanban board fetch (grouped client-side by status). */
	const SUBMISSIONS_INBOX_KANBAN_PER_PAGE = 200;

	public static function init() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_menu', array( __CLASS__, 'register_menus' ) );
		add_action( 'admin_menu', array( __CLASS__, 'adjust_forms_submenu_for_onboarding' ), 999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'nginx_upload_security_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_legacy_resources_page' ), 1 );
		add_action( 'admin_init', array( __CLASS__, 'handle_dismiss_nginx_upload_notice' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_download_submission_file' ) );
		add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'admin_body_class' ) );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Add review + Pro upgrade links on the Plugins screen (after View details).
	 *
	 * @param string[] $plugin_meta Plugin row meta links.
	 * @param string   $plugin_file Plugin basename.
	 * @return string[]
	 */
	public static function plugin_row_meta( $plugin_meta, $plugin_file ) {
		if ( SOBIFORMS_BASENAME !== $plugin_file ) {
			return $plugin_meta;
		}

		if ( Sobiforms_Branding::hide_promotional_ui() ) {
			return $plugin_meta;
		}

		$reviews_url = Sobiforms_Marketing_Urls::wporg_reviews_url( 'plugins-list' );
		$plugin_meta[] = sprintf(
			'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
			esc_url( $reviews_url ),
			esc_html__( 'Rate us on WordPress', 'sobi-forms' )
		);

		$pro_installed = defined( 'SOBIFORMS_PRO_VERSION' ) || class_exists( 'Sobiforms_Pro_Bootstrap', false );
		if ( ! $pro_installed ) {
			$plugin_meta[] = sprintf(
				'<a href="%s" target="_blank" rel="noopener noreferrer">%s</a>',
				esc_url( Sobiforms_Marketing_Urls::pro_learn_more_url( 'plugins-list' ) ),
				esc_html__( 'Upgrade to Sobi Forms Pro', 'sobi-forms' )
			);
		}

		return $plugin_meta;
	}

	/**
	 * Add body classes for full-bleed admin screens.
	 *
	 * @param string $classes Space-separated admin body classes.
	 * @return string
	 */
	public static function admin_body_class( $classes ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( '' !== $page && 0 === strpos( $page, 'sobiforms' ) ) {
			$classes .= ' sobiforms-admin-screen';
		}
		if ( 'sobiforms-submissions' === $page ) {
			$classes .= ' sobiforms-inbox-screen';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $classes;
	}

	public static function register_menus() {
		if ( ! Sobiforms_Capabilities::can_access_admin_menu() ) {
			return;
		}

		$unread         = Sobiforms_Submission_Store::get_cached_unread_count();
		$unread_badge   = self::format_unread_menu_badge( $unread );
		$brand_name     = Sobiforms_Branding::get_display_name();
		$parent_slug    = Sobiforms_Capabilities::menu_parent_slug();
		$parent_cap     = Sobiforms_Capabilities::menu_parent_capability();
		$can_subs       = Sobiforms_Capabilities::can_manage_submissions();
		$can_forms      = Sobiforms_Capabilities::can_manage_forms();
		$can_settings   = current_user_can( 'manage_options' );

		$parent_title = $brand_name;
		$parent_cb    = null;
		if ( 'sobiforms-submissions' === $parent_slug ) {
			$parent_title .= $unread_badge;
			$parent_cb     = array( __CLASS__, 'render_submissions_page' );
		} elseif ( 'sobiforms-forms' === $parent_slug ) {
			$parent_cb = array( 'Sobiforms_Forms_Admin', 'render_list_page' );
		} else {
			$parent_cb = array( 'Sobiforms_Apps_Admin', 'render_page' );
		}

		add_menu_page(
			$brand_name,
			$parent_title,
			$parent_cap,
			$parent_slug,
			$parent_cb,
			'dashicons-email-alt',
			58
		);

		if ( $can_subs ) {
			add_submenu_page(
				$parent_slug,
				__( 'Inbox', 'sobi-forms' ),
				__( 'Inbox', 'sobi-forms' ) . $unread_badge,
				Sobiforms_Capabilities::CAP_SUBMISSIONS,
				'sobiforms-submissions',
				array( __CLASS__, 'render_submissions_page' )
			);
		}

		if ( $can_forms ) {
			$forms_menu_label = self::get_forms_submenu_label();
			add_submenu_page(
				$parent_slug,
				$forms_menu_label,
				$forms_menu_label,
				Sobiforms_Capabilities::CAP_FORMS,
				'sobiforms-forms',
				array( 'Sobiforms_Forms_Admin', 'render_list_page' )
			);
		}

		if ( $can_settings ) {
			add_submenu_page(
				$parent_slug,
				__( 'Settings', 'sobi-forms' ),
				__( 'Settings', 'sobi-forms' ),
				'manage_options',
				'sobiforms-settings',
				array( 'Sobiforms_Apps_Admin', 'render_page' )
			);
		}
	}

	/**
	 * Submenu label for Forms — onboarding CTA when no forms exist yet.
	 *
	 * @return string
	 */
	private static function get_forms_submenu_label() {
		if ( Sobiforms_Form_Repository::count() > 0 ) {
			return __( 'Forms', 'sobi-forms' );
		}

		return __( 'Add form', 'sobi-forms' );
	}

	/**
	 * Point the Forms submenu at the builder when the site has no forms yet.
	 */
	public static function adjust_forms_submenu_for_onboarding() {
		if ( Sobiforms_Form_Repository::count() > 0 ) {
			return;
		}

		global $submenu;

		if ( ! isset( $submenu['sobiforms-submissions'] ) || ! is_array( $submenu['sobiforms-submissions'] ) ) {
			return;
		}

		foreach ( $submenu['sobiforms-submissions'] as $index => $item ) {
			if ( ! isset( $item[2] ) || 'sobiforms-forms' !== $item[2] ) {
				continue;
			}

			// Keep slug as `sobiforms-forms` — mutating it (e.g. appending &action=edit) breaks
			// WordPress admin page access checks (user_can_access_admin_page).
			$submenu['sobiforms-submissions'][ $index ][0] = self::get_forms_submenu_label();
			break;
		}
	}

	/**
	 * Dashboard widget: recent unread submissions (wp-admin home).
	 */
	public static function register_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget(
			'sobiforms_unread_submissions',
			sprintf(
				/* translators: %s: plugin display name */
				__( '%s — Unread submissions', 'sobi-forms' ),
				Sobiforms_Branding::get_display_name()
			),
			array( __CLASS__, 'render_dashboard_unread_widget' )
		);
	}

	/**
	 * Render unread submissions list for the dashboard widget.
	 */
	public static function render_dashboard_unread_widget() {
		if ( Sobiforms_Form_Repository::count() === 0 ) {
			?>
			<p><?php esc_html_e( 'No forms yet.', 'sobi-forms' ); ?></p>
			<p class="sobiforms-dashboard-create-actions">
				<a href="<?php echo esc_url( Sobiforms_Forms_Admin::new_form_blank_url() ); ?>" class="button button-primary">
					<?php esc_html_e( 'Add Form', 'sobi-forms' ); ?>
				</a>
				<a href="<?php echo esc_url( Sobiforms_Forms_Admin::forms_list_url() ); ?>" class="button">
					<?php esc_html_e( 'Add from template', 'sobi-forms' ); ?>
				</a>
			</p>
			<?php
			return;
		}

		$widget_limit  = 8;
		$unread_filter = array( 'unread' => '1' );
		$submissions   = Sobiforms_Submission_Store::get_list( 0, $widget_limit, '', true );
		$count_unread  = Sobiforms_Submission_Store::get_cached_unread_count();

		$forms_map = array();
		foreach ( Sobiforms_Form_Repository::get_all_light() as $form ) {
			$forms_map[ $form['id'] ] = $form['title'];
		}

		if ( empty( $submissions ) ) {
			$all_url = self::submissions_page_url( array(), array() );
			printf(
				'<p>%s</p>',
				wp_kses_post(
					sprintf(
						/* translators: %s: submissions admin URL */
						__( 'All caught up! No unread submissions. <a href="%s">View all submissions</a>', 'sobi-forms' ),
						esc_url( $all_url )
					)
				)
			);
			return;
		}

		echo '<ul class="sobiforms-dashboard-unread">';
		foreach ( $submissions as $row ) {
			$row_id     = absint( $row['id'] );
			$form_title = isset( $forms_map[ (int) $row['form_id'] ] ) ? $forms_map[ (int) $row['form_id'] ] : '—';
			// Open default inbox (not Unread tab): selecting marks read, so Unread would empty.
			$detail_url = self::submission_detail_url( $row_id, array(), array() );
			?>
			<li>
				<a href="<?php echo esc_url( $detail_url ); ?>">
					<?php echo esc_html( self::submission_row_title( $row ) ); ?>
				</a>
				<span class="sobiforms-dashboard-unread__meta">
					<?php echo esc_html( $form_title ); ?>
					<span aria-hidden="true"> · </span>
					<?php echo esc_html( self::dashboard_widget_date_display( $row['created_at'] ) ); ?>
				</span>
			</li>
			<?php
		}
		echo '</ul>';

		$footer_url = self::submissions_page_url( array(), $unread_filter );
		if ( $count_unread > $widget_limit ) {
			$footer_text = sprintf(
				/* translators: %s: number of unread submissions */
				__( 'View all %s unread', 'sobi-forms' ),
				number_format_i18n( $count_unread )
			);
		} else {
			$footer_text = __( 'View all unread', 'sobi-forms' );
		}

		printf(
			'<p class="sub"><a href="%s">%s</a></p>',
			esc_url( $footer_url ),
			esc_html( $footer_text )
		);
	}

	/**
	 * Compact relative date for inbox list and dashboard widget.
	 *
	 * Today (site timezone): time only (G:i). Same year: day + short month (j M).
	 * Older years: short month + year (M Y).
	 *
	 * @param string $mysql_datetime Row created_at (site-local mysql datetime).
	 * @return string
	 */
	private static function submission_relative_date_display( $mysql_datetime ) {
		if ( empty( $mysql_datetime ) ) {
			return '';
		}

		$timezone = wp_timezone();
		$datetime = date_create( $mysql_datetime, $timezone );
		if ( ! $datetime ) {
			return '';
		}

		$now = new DateTime( 'now', $timezone );
		if ( $datetime->format( 'Y-m-d' ) === $now->format( 'Y-m-d' ) ) {
			return date_i18n( 'G:i', $datetime->getTimestamp() );
		}

		if ( $datetime->format( 'Y' ) === $now->format( 'Y' ) ) {
			return date_i18n( 'j M', $datetime->getTimestamp() );
		}

		return date_i18n( 'M Y', $datetime->getTimestamp() );
	}

	/**
	 * Compact date for dashboard widget rows (narrow columns).
	 *
	 * @param string $mysql_datetime Row created_at (site-local mysql datetime).
	 * @return string
	 */
	private static function dashboard_widget_date_display( $mysql_datetime ) {
		return self::submission_relative_date_display( $mysql_datetime );
	}

	/**
	 * Secure admin download for submission file fields.
	 */
	public static function handle_download_submission_file() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Verified below.
		if ( ! isset( $_GET['sobiforms_download_file'] ) ) {
			return;
		}

		if ( ! Sobiforms_Capabilities::can_manage_submissions() ) {
			wp_die( esc_html__( 'You do not have permission to download this file.', 'sobi-forms' ) );
		}

		$submission_id = isset( $_GET['submission_id'] ) ? absint( $_GET['submission_id'] ) : 0;
		$field_id      = isset( $_GET['field_id'] ) ? sanitize_key( wp_unslash( $_GET['field_id'] ) ) : '';

		if ( ! $submission_id || '' === $field_id ) {
			wp_die( esc_html__( 'Invalid download request.', 'sobi-forms' ) );
		}

		check_admin_referer( 'sobiforms_download_file_' . $submission_id );

		$row = Sobiforms_Submission_Store::get_by_id( $submission_id );
		if ( ! $row || empty( $row['values'][ $field_id ] ) ) {
			wp_die( esc_html__( 'File not found.', 'sobi-forms' ) );
		}

		$item = $row['values'][ $field_id ];
		if ( 'file' !== ( $item['type'] ?? '' ) || empty( $item['relative_path'] ) ) {
			wp_die( esc_html__( 'File not found.', 'sobi-forms' ) );
		}

		$relative_path = (string) $item['relative_path'];
		if ( ! Sobiforms_File_Upload::relative_path_matches_submission( $relative_path, (int) $row['form_id'], $submission_id ) ) {
			wp_die( esc_html__( 'File not found.', 'sobi-forms' ) );
		}

		$path = Sobiforms_File_Upload::resolve_absolute_path( $relative_path );
		if ( ! $path || ! is_readable( $path ) ) {
			wp_die( esc_html__( 'File not found.', 'sobi-forms' ) );
		}

		$filename = sanitize_file_name( $item['original_name'] ?? basename( $path ) );
		$mime     = ! empty( $item['mime'] ) ? sanitize_mime_type( $item['mime'] ) : 'application/octet-stream';

		nocache_headers();
		header( 'Content-Type: ' . $mime );
		header( 'X-Content-Type-Options: nosniff' );
		header(
			'Content-Disposition: attachment; filename="' . str_replace( array( '"', "\r", "\n" ), '', $filename ) . '"'
		);
		header( 'Content-Length: ' . (string) filesize( $path ) );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		readfile( $path );
		exit;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Parse inbox filter query args from a request bucket (GET/POST/AJAX).
	 *
	 * @param array $bucket Raw request values.
	 * @return array
	 */
	public static function parse_inbox_filter_args( $bucket ) {
		$args = array();

		if ( isset( $bucket['sobiforms_form_id'] ) ) {
			$form_id = absint( $bucket['sobiforms_form_id'] );
			if ( $form_id > 0 ) {
				$args['sobiforms_form_id'] = $form_id;
			}
		}

		if ( isset( $bucket['s'] ) && '' !== $bucket['s'] ) {
			$args['s'] = sanitize_text_field( wp_unslash( $bucket['s'] ) );
		}

		if ( isset( $bucket['unread'] ) && '1' === $bucket['unread'] ) {
			$args['unread'] = '1';
		}

		if ( isset( $bucket['starred'] ) && '1' === $bucket['starred'] ) {
			$args['starred'] = '1';
		}

		if ( isset( $bucket['spam'] ) && '1' === $bucket['spam'] ) {
			$args['spam'] = '1';
		}

		if ( isset( $bucket['read'] ) && '1' === $bucket['read'] ) {
			$args['read'] = '1';
		}

		if ( isset( $bucket['not_starred'] ) && '1' === $bucket['not_starred'] ) {
			$args['not_starred'] = '1';
		}

		if ( isset( $bucket['trashed'] ) && '1' === $bucket['trashed'] ) {
			$args['trashed'] = '1';
		}

		if ( isset( $bucket['tag'] ) ) {
			$tag_id = absint( $bucket['tag'] );
			if ( $tag_id > 0 ) {
				$args['tag'] = $tag_id;
			}
		}

		if ( isset( $bucket['status'] ) ) {
			$status = Sobiforms_Submission_Statuses::parse_filter( $bucket['status'] );
			if ( '' !== $status ) {
				$args['status'] = $status;
			}
		}

		if ( isset( $bucket['paged'] ) ) {
			$paged = absint( $bucket['paged'] );
			if ( $paged > 1 ) {
				$args['paged'] = $paged;
			}
		}

		if ( isset( $bucket['layout'] ) && 'kanban' === sanitize_key( (string) $bucket['layout'] ) ) {
			$args['layout'] = 'kanban';
			unset( $args['paged'], $args['status'] );
		}

		return $args;
	}

	private static function get_submissions_filter_args( $source = 'get' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.NonceVerification.Recommended -- Filter preservation for admin URLs.
		$bucket = ( 'post' === strtolower( $source ) ) ? $_POST : $_GET;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// URL uses view=kanban; AJAX posts layout=kanban.
		if ( is_array( $bucket ) && empty( $bucket['layout'] ) && isset( $bucket['view'] ) && 'kanban' === sanitize_key( wp_unslash( (string) $bucket['view'] ) ) ) {
			$bucket['layout'] = 'kanban';
		}

		return self::parse_inbox_filter_args( $bucket );
	}

	/**
	 * Normalized inbox list filter flags from query args.
	 *
	 * @param array $filter_args Filter query args.
	 * @return array
	 */
	public static function get_inbox_filter_state( $filter_args ) {
		return array(
			'form_id'          => isset( $filter_args['sobiforms_form_id'] ) ? absint( $filter_args['sobiforms_form_id'] ) : 0,
			'search'           => isset( $filter_args['s'] ) ? $filter_args['s'] : '',
			'unread_only'      => isset( $filter_args['unread'] ) && '1' === $filter_args['unread'],
			'starred_only'     => isset( $filter_args['starred'] ) && '1' === $filter_args['starred'],
			'spam_only'        => isset( $filter_args['spam'] ) && '1' === $filter_args['spam'],
			'read_only'        => isset( $filter_args['read'] ) && '1' === $filter_args['read'],
			'not_starred_only' => isset( $filter_args['not_starred'] ) && '1' === $filter_args['not_starred'],
			'trashed_only'     => isset( $filter_args['trashed'] ) && '1' === $filter_args['trashed'],
			'tag_id'           => isset( $filter_args['tag'] ) ? absint( $filter_args['tag'] ) : 0,
			'status_filter'    => isset( $filter_args['status'] ) ? Sobiforms_Submission_Statuses::parse_filter( $filter_args['status'] ) : '',
		);
	}

	/**
	 * Whether the inbox list is scoped by form, search, or a view filter.
	 *
	 * @param array $state Normalized filter state.
	 * @return bool
	 */
	private static function submissions_inbox_filters_active( $state ) {
		return $state['form_id'] > 0
			|| '' !== $state['search']
			|| $state['unread_only']
			|| $state['starred_only']
			|| $state['spam_only']
			|| $state['read_only']
			|| $state['not_starred_only']
			|| $state['trashed_only']
			|| $state['tag_id'] > 0
			|| '' !== ( $state['status_filter'] ?? '' );
	}

	/**
	 * URL that clears all inbox filters.
	 *
	 * @return string
	 */
	private static function submissions_inbox_reset_filters_url() {
		return self::submissions_page_url( array(), array() );
	}

	/**
	 * Active inbox view slug for toolbar highlighting.
	 *
	 * @param array $state Normalized filter state.
	 * @return string
	 */
	private static function get_inbox_active_view( $state ) {
		if ( $state['trashed_only'] ) {
			return 'trashed';
		}
		if ( $state['spam_only'] ) {
			return 'spam';
		}
		if ( $state['starred_only'] ) {
			return 'starred';
		}
		if ( $state['not_starred_only'] ) {
			return 'not_starred';
		}
		if ( $state['unread_only'] ) {
			return 'unread';
		}
		if ( $state['read_only'] ) {
			return 'read';
		}
		return 'all';
	}

	/**
	 * Build inbox filter URL for a view slug.
	 *
	 * @param string $view_slug   all|read|unread|starred|not_starred|spam|not_spam.
	 * @param array  $view_base   Preserved form + search args.
	 * @return string
	 */
	private static function inbox_view_url( $view_slug, $view_base = array() ) {
		$args = array_merge( array( 'page' => 'sobiforms-submissions' ), $view_base );

		switch ( $view_slug ) {
			case 'read':
				$args['read'] = '1';
				break;
			case 'unread':
				$args['unread'] = '1';
				break;
			case 'starred':
				$args['starred'] = '1';
				break;
			case 'not_starred':
				$args['not_starred'] = '1';
				break;
			case 'spam':
				$args['spam'] = '1';
				break;
			case 'trashed':
				$args['trashed'] = '1';
				break;
			case 'not_spam':
				break;
			default:
				break;
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}


	/**
	 * Build submissions admin URL preserving list filters.
	 *
	 * @param array      $extra       Extra query args.
	 * @param array|null $filter_args Explicit filter args; defaults to current request.
	 * @return string
	 */
	private static function submissions_page_url( $extra = array(), $filter_args = null ) {
		if ( null === $filter_args ) {
			$filter_args = self::get_submissions_filter_args();
		}

		$args = array_merge(
			array( 'page' => 'sobiforms-submissions' ),
			$filter_args,
			$extra
		);

		if ( isset( $args['paged'] ) && absint( $args['paged'] ) <= 1 ) {
			unset( $args['paged'] );
		}

		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * URL for a single submission detail screen.
	 *
	 * @param int        $submission_id Submission ID.
	 * @param array      $extra         Extra query args.
	 * @param array|null $filter_args   Explicit filter args; defaults to current request.
	 * @return string
	 */
	private static function submission_detail_url( $submission_id, $extra = array(), $filter_args = null ) {
		return self::submissions_page_url(
			array_merge(
				array( 'sobiforms_submission_id' => absint( $submission_id ) ),
				$extra
			),
			$filter_args
		);
	}

	/**
	 * Primary list label for a submission row.
	 *
	 * @param array $row Submission row.
	 * @return string
	 */
	public static function inbox_row_title( $row ) {
		return self::submission_row_title( $row );
	}

	/**
	 * @param string $mysql_datetime Row created_at.
	 * @return string
	 */
	public static function inbox_relative_date( $mysql_datetime ) {
		return self::submission_relative_date_display( $mysql_datetime );
	}

	/**
	 * Locale-aware calendar date (medium style), e.g. "27 oct. 2026" / "Oct 27, 2026".
	 *
	 * @param string $mysql_datetime Site-local MySQL datetime.
	 * @return string
	 */
	public static function format_locale_date( $mysql_datetime ) {
		return self::format_locale_datetime_parts( $mysql_datetime, false );
	}

	/**
	 * Locale-aware date + short time for tooltips.
	 *
	 * @param string $mysql_datetime Site-local MySQL datetime.
	 * @return string
	 */
	public static function format_locale_datetime( $mysql_datetime ) {
		return self::format_locale_datetime_parts( $mysql_datetime, true );
	}

	/**
	 * @param string $mysql_datetime Site-local MySQL datetime.
	 * @param bool   $with_time      Include short time.
	 * @return string
	 */
	private static function format_locale_datetime_parts( $mysql_datetime, $with_time ) {
		$mysql_datetime = (string) $mysql_datetime;
		if ( '' === $mysql_datetime || '0000-00-00 00:00:00' === $mysql_datetime ) {
			return '';
		}

		$timezone = wp_timezone();
		$datetime = date_create( $mysql_datetime, $timezone );
		if ( ! $datetime ) {
			return '';
		}

		if ( class_exists( 'IntlDateFormatter' ) ) {
			$locale = str_replace( '_', '-', determine_locale() );
			// Always pass [date, time] — a lone MEDIUM constant can still emit a time.
			$format = array(
				IntlDateFormatter::MEDIUM,
				$with_time ? IntlDateFormatter::SHORT : IntlDateFormatter::NONE,
			);
			// formatObject keeps the DateTime's own zone (avoids Intl rejecting WP offset IDs like "+00:00").
			$formatted = IntlDateFormatter::formatObject( $datetime, $format, $locale );
			if ( false !== $formatted && '' !== $formatted ) {
				return $formatted;
			}
		}

		$timestamp = $datetime->getTimestamp();
		if ( $with_time ) {
			return wp_date(
				trim( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ),
				$timestamp
			);
		}

		return wp_date( get_option( 'date_format' ), $timestamp );
	}

	/**
	 * @param array $row Submission row.
	 * @return bool
	 */
	public static function inbox_has_source( $row ) {
		return self::submission_has_source( $row );
	}

	private static function submission_row_title( $row ) {
		$title_parts = array_filter( array( $row['name'] ?? '', $row['email'] ?? '' ) );
		if ( ! empty( $title_parts ) ) {
			return implode( ' — ', $title_parts );
		}

		return sprintf(
			/* translators: %d: submission ID */
			__( 'Submission #%d', 'sobi-forms' ),
			absint( $row['id'] )
		);
	}

	/**
	 * Whether a submission has frozen source page metadata.
	 *
	 * @param array $row Submission row.
	 * @return bool
	 */
	private static function submission_has_source( $row ) {
		$title = trim( (string) ( $row['source_title'] ?? '' ) );
		$path  = trim( (string) ( $row['source_path'] ?? '' ) );
		return '' !== $title || '' !== $path;
	}

	public static function nginx_upload_security_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		if ( ! Sobiforms_File_Upload::should_show_nginx_upload_security_notice() ) {
			return;
		}

		$docs_url    = Sobiforms_Marketing_Urls::docs_url( 'nginx-upload-notice' );
		$dismiss_url = wp_nonce_url(
			add_query_arg( 'sobiforms_dismiss_nginx_upload_notice', '1' ),
			'sobiforms_dismiss_nginx_upload_notice'
		);

		printf(
			'<div class="notice notice-error"><p>%s</p><p><a href="%s" target="_blank" rel="noopener noreferrer">%s</a> · <a href="%s">%s</a></p></div>',
			esc_html__(
				'Sobi Forms: your server appears to be running Nginx, and uploaded submission files may be reachable directly over the web. Add a deny rule for wp-content/uploads/sobiforms/ in your Nginx config.',
				'sobi-forms'
			),
			esc_url( $docs_url ),
			esc_html__( 'View documentation', 'sobi-forms' ),
			esc_url( $dismiss_url ),
			esc_html__( 'Dismiss for one week', 'sobi-forms' )
		);
	}

	/**
	 * Redirect legacy Resources page (`page=sobiforms`) to Settings home.
	 */
	public static function maybe_redirect_legacy_resources_page() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Admin screen routing only.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'sobiforms' !== $page ) {
			return;
		}

		wp_safe_redirect( Sobiforms_Apps_Admin::page_url() );
		exit;
	}

	/**
	 * Dismiss the Nginx upload security notice for the current user.
	 */
	public static function handle_dismiss_nginx_upload_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified via check_admin_referer() below.
		if ( empty( $_GET['sobiforms_dismiss_nginx_upload_notice'] ) ) {
			return;
		}

		check_admin_referer( 'sobiforms_dismiss_nginx_upload_notice' );

		update_user_meta( get_current_user_id(), 'sobiforms_dismiss_nginx_upload_notice', time() );

		wp_safe_redirect( remove_query_arg( 'sobiforms_dismiss_nginx_upload_notice', wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}

	/**
	 * WordPress-style pending count bubble for unread submissions.
	 *
	 * @param int $count Unread count.
	 * @return string
	 */
	private static function format_unread_menu_badge( $count ) {
		if ( $count <= 0 ) {
			return '';
		}

		return sprintf(
			' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
			(int) $count,
			esc_html( number_format_i18n( $count ) )
		);
	}

	/**
	 * Human-readable mail delivery status for admin lists.
	 *
	 * @param string $status Raw status slug.
	 * @return string
	 */
	public static function mail_status_label( $status ) {
		$labels = array(
			'sent'    => __( 'Sent', 'sobi-forms' ),
			'failed'  => __( 'Failed', 'sobi-forms' ),
			'pending' => __( 'Pending', 'sobi-forms' ),
			'skipped' => __( 'No email', 'sobi-forms' ),
		);

		return $labels[ $status ] ?? ucfirst( $status );
	}

	public static function enqueue_assets( $hook ) {
		// Admin screen hooks use the `sobiforms-*` menu slug prefix (not the plugin folder name).
		if ( false === strpos( $hook, 'sobiforms' ) ) {
			return;
		}

		$admin_css_path = SOBIFORMS_PATH . 'assets/css/admin.css';
		$admin_css_ver  = file_exists( $admin_css_path ) ? (string) filemtime( $admin_css_path ) : SOBIFORMS_VERSION;
		wp_enqueue_style( 'sobiforms-admin', SOBIFORMS_URL . 'assets/css/admin.css', array(), $admin_css_ver );

		$inbox_hooks = array(
			'toplevel_page_sobiforms-submissions',
			'sobiforms-submissions_page_sobiforms-submissions',
		);
		if ( in_array( $hook, $inbox_hooks, true ) ) {
			self::enqueue_inbox_assets();
		}

		$list_hooks = array(
			'toplevel_page_sobiforms-submissions',
			'sobiforms-submissions_page_sobiforms-submissions',
			'sobiforms-submissions_page_sobiforms-forms',
		);
		if ( in_array( $hook, $list_hooks, true ) ) {
			wp_enqueue_script( 'common' );
		}
	}

	/**
	 * Settings home — recommendation / help / Pro mini-cards.
	 */
	public static function render_settings_home() {
		$cards = self::get_settings_home_cards();
		if ( empty( $cards ) ) {
			return;
		}
		?>
		<div class="sobiforms-settings-home">
			<div class="sobiforms-settings-home__cards">
				<?php foreach ( $cards as $card ) : ?>
					<?php self::render_settings_home_card( $card ); ?>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Cards for Settings home (pending recommendations first, then help / Pro).
	 *
	 * @return array<int, array{variant: string, icon: string, title: string, description: string, url: string, external?: bool}>
	 */
	private static function get_settings_home_cards() {
		$cards = array();

		if ( ! Sobiforms_Turnstile::is_active() ) {
			$cards[] = array(
				'variant'     => 'recommend',
				'icon'        => 'shield',
				'title'       => __( 'Improve spam protection', 'sobi-forms' ),
				'description' => __( 'Enable Cloudflare Turnstile for invisible bot protection.', 'sobi-forms' ),
				'url'         => Sobiforms_Apps_Admin::page_url(
					array(
						'app' => 'spam-protection',
						'tab' => 'cloudflare',
					)
				),
				'external'    => false,
			);
		}

		if ( null === Sobiforms_Smtp::get_active_account() ) {
			$cards[] = array(
				'variant'     => 'recommend',
				'icon'        => 'mail',
				'title'       => __( 'Improve email deliverability', 'sobi-forms' ),
				'description' => __( 'Send form mail through your SMTP server instead of PHP mail.', 'sobi-forms' ),
				'url'         => Sobiforms_Apps_Admin::page_url( array( 'app' => 'smtp' ) ),
				'external'    => false,
			);
		}

		if ( Sobiforms_Branding::hide_promotional_ui() ) {
			return $cards;
		}

		$placement = 'settings-home';
		$cards[]   = array(
			'variant'     => 'help',
			'icon'        => 'file-text',
			'title'       => __( 'Documentation', 'sobi-forms' ),
			'description' => __( 'Guides and setup for forms, inbox, and settings.', 'sobi-forms' ),
			'url'         => Sobiforms_Marketing_Urls::docs_url( $placement ),
			'external'    => true,
		);
		$cards[]   = array(
			'variant'     => 'help',
			'icon'        => 'life-buoy',
			'title'       => __( 'Support forum', 'sobi-forms' ),
			'description' => __( 'Ask questions and get help from the community.', 'sobi-forms' ),
			'url'         => Sobiforms_Marketing_Urls::wporg_forum_url( $placement ),
			'external'    => true,
		);

		if ( self::is_pro_licensed() ) {
			$support_email = self::pro_support_email();
			$cards[]       = array(
				'variant'     => 'help',
				'icon'        => 'mail',
				'title'       => __( 'Priority Support', 'sobi-forms' ),
				'description' => __( 'Billing, licensing, and technical help for Pro customers.', 'sobi-forms' ),
				'url'         => 'mailto:' . $support_email,
				'external'    => false,
			);
		}

		$cards[] = array(
			'variant'     => 'help',
			'icon'        => 'tags',
			'title'       => __( 'Submit an idea', 'sobi-forms' ),
			'description' => __( 'Tell us what would make Sobi Forms better for you.', 'sobi-forms' ),
			'url'         => Sobiforms_Marketing_Urls::roadmap_submit_url( $placement ),
			'external'    => true,
		);
		$cards[] = array(
			'variant'     => 'help',
			'icon'        => 'star-empty',
			'title'       => __( 'Rate on WordPress.org', 'sobi-forms' ),
			'description' => __( 'A quick review helps others find the plugin.', 'sobi-forms' ),
			'url'         => Sobiforms_Marketing_Urls::wporg_reviews_url( $placement ),
			'external'    => true,
		);

		if ( ! self::is_pro_licensed() ) {
			$cards[] = array(
				'variant'     => 'pro',
				'icon'        => 'crown',
				'title'       => __( 'Get Pro', 'sobi-forms' ),
				'description' => __( 'Client portal, inbox CRM, white label, and smarter automations.', 'sobi-forms' ),
				'url'         => Sobiforms_Marketing_Urls::pro_learn_more_url( $placement ),
				'external'    => true,
			);
		}

		return $cards;
	}

	/**
	 * @param array{variant: string, icon: string, title: string, description: string, url: string, external?: bool} $card Card data.
	 */
	private static function render_settings_home_card( $card ) {
		$variant     = isset( $card['variant'] ) ? (string) $card['variant'] : 'help';
		$is_external = ! empty( $card['external'] );
		$classes     = 'sobiforms-settings-card sobiforms-settings-card--' . sanitize_html_class( $variant );
		?>
		<a
			class="<?php echo esc_attr( $classes ); ?>"
			href="<?php echo esc_url( $card['url'] ); ?>"
			<?php if ( $is_external ) : ?>
				target="_blank" rel="noopener noreferrer"
			<?php endif; ?>
		>
			<span class="sobiforms-settings-card__icon" aria-hidden="true">
				<?php Sobiforms_Admin_Icons::render( $card['icon'], array( 'size' => 18 ) ); ?>
			</span>
			<span class="sobiforms-settings-card__title"><?php echo esc_html( $card['title'] ); ?></span>
			<span class="sobiforms-settings-card__desc"><?php echo esc_html( $card['description'] ); ?></span>
		</a>
		<?php
	}

	/**
	 * Whether the current site has an active Pro license.
	 *
	 * @return bool
	 */
	private static function is_pro_licensed() {
		if ( class_exists( 'Sobiforms_Pro_Bootstrap' ) ) {
			return Sobiforms_Pro_Bootstrap::is_licensed();
		}

		return (bool) apply_filters( 'sobiforms_pro_is_licensed', false );
	}

	/**
	 * Pro support inbox for licensed sites.
	 *
	 * @return string
	 */
	private static function pro_support_email() {
		/**
		 * Filter the Pro support email shown in admin UI.
		 *
		 * @param string $email Support inbox address.
		 */
		return sanitize_email( (string) apply_filters( 'sobiforms_support_email', 'pro@sobiforms.com' ) );
	}

	public static function render_submissions_page() {
		if ( ! Sobiforms_Capabilities::can_manage_submissions() ) {
			return;
		}

		self::render_submissions_inbox_shell();
	}

	/**
	 * Shared inbox data: filters, counts, submissions, forms map, selection.
	 *
	 * @return array
	 */
	public static function get_submissions_inbox_context( $filter_args = null, $selected_id = null ) {
		if ( null === $filter_args ) {
			$filter_args = self::get_submissions_filter_args();
		}

		if ( null === $selected_id ) {
			$selected_id = (int) filter_input( INPUT_GET, 'sobiforms_submission_id', FILTER_VALIDATE_INT );
		} else {
			$selected_id = absint( $selected_id );
		}

		$actor            = Sobiforms_Inbox_Actor::current();
		$allowed_form_ids = $actor ? $actor->get_allowed_form_ids() : null;

		$state          = self::get_inbox_filter_state( $filter_args );
		$filter_form_id = $state['form_id'];
		$search         = $state['search'];
		$unread_only    = $state['unread_only'];
		$starred_only   = $state['starred_only'];
		$spam_only      = $state['spam_only'];
		$read_only      = $state['read_only'];
		$not_starred_only = $state['not_starred_only'];
		$trashed_only     = $state['trashed_only'];
		$tag_id           = $state['tag_id'];
		$status_filter    = $state['status_filter'];

		$layout = isset( $filter_args['layout'] ) ? sanitize_key( (string) $filter_args['layout'] ) : '';
		$is_kanban = ( 'kanban' === $layout );

		// Kanban columns replace the status chip filter — fetch across statuses.
		if ( $is_kanban ) {
			$status_filter = '';
			unset( $filter_args['status'] );
		}

		$per_page = $is_kanban
			? self::SUBMISSIONS_INBOX_KANBAN_PER_PAGE
			: self::SUBMISSIONS_INBOX_PER_PAGE;
		$paged       = $is_kanban
			? 1
			: ( isset( $filter_args['paged'] ) ? absint( $filter_args['paged'] ) : 1 );
		if ( $is_kanban ) {
			$filter_args['layout'] = 'kanban';
			unset( $filter_args['paged'], $filter_args['status'] );
		}
		$counts      = Sobiforms_Submission_Store::get_inbox_counts(
			$filter_form_id,
			$search,
			$unread_only,
			$starred_only,
			$spam_only,
			$read_only,
			$not_starred_only,
			$trashed_only,
			$tag_id,
			$status_filter,
			$allowed_form_ids
		);
		$items_total = $counts['items_total'];
		$total_pages = max( 1, (int) ceil( $items_total / $per_page ) );
		$paged       = min( max( 1, $paged ), $total_pages );
		$offset      = ( $paged - 1 ) * $per_page;

		if ( $paged > 1 ) {
			$filter_args['paged'] = $paged;
		} else {
			unset( $filter_args['paged'] );
		}

		$submissions = Sobiforms_Submission_Store::get_list(
			$filter_form_id,
			$per_page,
			$search,
			$unread_only,
			$starred_only,
			$spam_only,
			$offset,
			$read_only,
			$not_starred_only,
			$trashed_only,
			$tag_id,
			false,
			$status_filter,
			$allowed_form_ids
		);
		$count_all           = $counts['count_all'];
		$count_unread        = $counts['count_unread'];
		$count_read          = $counts['count_read'];
		$count_starred       = $counts['count_starred'];
		$count_spam          = $counts['count_spam'];
		$count_trashed       = $counts['count_trashed'];
		$forms               = Sobiforms_Form_Repository::get_all_light();
		if ( is_array( $allowed_form_ids ) ) {
			$forms = array_values(
				array_filter(
					$forms,
					static function ( $form ) use ( $allowed_form_ids ) {
						return in_array( (int) $form['id'], $allowed_form_ids, true );
					}
				)
			);
		}
		$forms_map           = array();
		$total_submissions   = $counts['total_submissions'];

		foreach ( $forms as $form ) {
			$forms_map[ $form['id'] ] = $form['title'];
		}

		$selected_row     = null;
		$selected_invalid = false;
		if ( $selected_id > 0 ) {
			$selected_row = Sobiforms_Submission_Store::get_by_id( $selected_id );
			if ( ! $selected_row ) {
				$selected_invalid = true;
				$selected_id      = 0;
			} elseif ( $actor && ! $actor->can_access_form( (int) $selected_row['form_id'] ) ) {
				$selected_invalid = true;
				$selected_id      = 0;
				$selected_row     = null;
			} elseif (
				! Sobiforms_Submission_Store::id_matches_inbox_filters(
					$selected_id,
					$filter_form_id,
					$search,
					$unread_only,
					$starred_only,
					$spam_only,
					$read_only,
					$not_starred_only,
					$trashed_only,
					$tag_id,
					$status_filter,
					$allowed_form_ids
				)
			) {
				// Selection is outside the active filters — clear detail, keep list empty-state.
				$selected_id  = 0;
				$selected_row = null;
			}
		}

		return array(
			'filter_args'      => $filter_args,
			'filter_form_id'   => $filter_form_id,
			'search'           => $search,
			'unread_only'      => $unread_only,
			'starred_only'     => $starred_only,
			'spam_only'        => $spam_only,
			'read_only'        => $read_only,
			'not_starred_only' => $not_starred_only,
			'trashed_only'     => $trashed_only,
			'tag_id'           => $tag_id,
			'status_filter'    => $status_filter,
			'filters_active'   => self::submissions_inbox_filters_active( $state ),
			'active_view'      => self::get_inbox_active_view( $state ),
			'selected_id'      => $selected_id,
			'selected_row'     => $selected_row,
			'selected_invalid' => $selected_invalid,
			'submissions'      => $submissions,
			'items_total'      => $items_total,
			'paged'            => $paged,
			'per_page'         => $per_page,
			'total_pages'      => $total_pages,
			'list_range_start' => $items_total > 0 ? $offset + 1 : 0,
			'list_range_end'   => $items_total > 0 ? min( $offset + count( $submissions ), $items_total ) : 0,
			'count_all'        => $count_all,
			'count_unread'     => $count_unread,
			'count_read'       => $count_read,
			'count_starred'    => $count_starred,
			'count_spam'       => $count_spam,
			'count_trashed'    => $count_trashed,
			'total_submissions' => $total_submissions,
			'forms'            => $forms,
			'forms_map'        => $forms_map,
		);
	}

	/**
	 * Submissions inbox: filters + split list/detail layout.
	 */
	/**
	 * Enqueue React inbox bundle on the submissions screen.
	 */
	private static function enqueue_inbox_assets() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$script_path = SOBIFORMS_PATH . 'build/admin-inbox/index.tsx.js';
		$asset_path  = SOBIFORMS_PATH . 'build/admin-inbox/index.tsx.asset.php';

		if ( ! file_exists( $script_path ) ) {
			return;
		}

		$asset = file_exists( $asset_path )
			? include $asset_path
			: array(
				'dependencies' => array(),
				'version'      => SOBIFORMS_VERSION,
			);

		wp_enqueue_style(
			'sobiforms-inbox',
			SOBIFORMS_URL . 'build/admin-inbox/index.tsx.css',
			array( 'sobiforms-admin' ),
			$asset['version']
		);

		wp_enqueue_script(
			'sobiforms-inbox',
			SOBIFORMS_URL . 'build/admin-inbox/index.tsx.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations( 'sobiforms-inbox', 'sobi-forms', SOBIFORMS_PATH . 'languages' );
		}

		wp_localize_script(
			'sobiforms-inbox',
			'sobiformsInbox',
			Sobiforms_Admin_Inbox_Ajax::get_bootstrap_config()
		);
	}

	private static function render_submissions_inbox_shell() {
		$script_path = SOBIFORMS_PATH . 'build/admin-inbox/index.tsx.js';

		if ( ! file_exists( $script_path ) ) {
			?>
			<div class="wrap">
				<div class="notice notice-error">
					<p><?php esc_html_e( 'Inbox assets are not built. Run npm run build in the plugin directory.', 'sobi-forms' ); ?></p>
				</div>
			</div>
			<?php
			return;
		}
		?>
		<div class="wrap sobiforms-admin-list sobiforms-submissions-inbox-page">
			<div id="sobiforms-inbox-root" class="sobiforms-submissions-inbox-root"></div>
		</div>
		<?php
	}


	/**
	 * Localized "N item(s)" label for admin list tables.
	 *
	 * @param int $count Row count.
	 * @return string
	 */
	public static function format_list_item_count( $count ) {
		return sprintf(
			/* translators: %s: number of list items */
			_n( '%s item', '%s items', $count, 'sobi-forms' ),
			number_format_i18n( $count )
		);
	}


}
