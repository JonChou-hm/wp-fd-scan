<?php
defined( 'ABSPATH' ) || exit;

final class TickTagGO_TM_Plugin {
	private static $screen = '';
	public static function boot() {
		add_action( 'init', array( __CLASS__, 'translations' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'script_tag' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_notice' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'erasers' ) );
		add_action( 'deleted_user', array( __CLASS__, 'deleted_user' ) );
	}

	public static function table() {
		global $wpdb;
		// Keep predecessor storage identity; activation never copies or clears tasks.
		return $wpdb->prefix . 'donext_tm_workspaces'; }

	public static function translations() {
		$locale   = determine_locale();
		$language = explode( '_', $locale )[0];
		$fallback = array(
			'ja' => 'ja',
			'ko' => 'ko_KR',
			'hi' => 'hi_IN',
			'es' => 'es_ES',
			'zh' => 'zh_CN',
			'ar' => 'ar',
			'pt' => 'pt_PT',
			'fr' => 'fr_FR',
			'de' => 'de_DE',
			'vi' => 'vi',
			'th' => 'th',
			'id' => 'id_ID',
		);
		$path     = dirname( TICKTAGGO_TM_FILE ) . '/languages/ticktaggo-task-manager-';
		// Respect site/community translations; provide a bundled regional fallback.
		if ( ! file_exists( WP_LANG_DIR . '/plugins/ticktaggo-task-manager-' . $locale . '.mo' ) ) {
			if ( file_exists( $path . $locale . '.mo' ) ) {
				load_textdomain( 'ticktaggo-task-manager', $path . $locale . '.mo', $locale ); } elseif ( isset( $fallback[ $language ] ) && $locale !== 'zh_TW' && $locale !== 'zh_HK' ) {
							load_textdomain( 'ticktaggo-task-manager', $path . $fallback[ $language ] . '.mo', $locale ); }
		}
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$table   = self::table();
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE $table (\nuser_id bigint(20) unsigned NOT NULL,\ntoken varchar(36) NOT NULL,\npayload longtext DEFAULT NULL,\nupdated_at datetime NOT NULL,\nPRIMARY KEY  (user_id)\n) $charset;" );
		update_option( 'donext_tm_schema', '1', false );
	}

	private static function ensure() {
		if ( get_option( 'donext_tm_schema' ) !== '1' ) {
			self::install(); }
	}

	public static function menu() {
		self::$screen = add_menu_page( __( 'TickTagGO Task Manager', 'ticktaggo-task-manager' ), 'TickTagGO', 'read', 'ticktaggo-task-manager', array( __CLASS__, 'page' ), plugin_dir_url( TICKTAGGO_TM_FILE ) . 'assets/menu-icon.svg', 58 ); }

	public static function messages() {
		return require dirname( TICKTAGGO_TM_FILE ) . '/includes/messages.php';
	}

	private static function templates( $locale ) {
		$language  = explode( '_', $locale )[0];
		$supported = array( 'ja', 'en', 'ko', 'hi', 'es', 'zh', 'ar', 'pt', 'fr', 'de', 'vi', 'th', 'id' );
		$language  = in_array( $language, $supported, true ) && ! in_array( $locale, array( 'zh_TW', 'zh_HK' ), true ) ? $language : 'en';
		$base      = dirname( TICKTAGGO_TM_FILE ) . '/assets/templates/';
		$templates = json_decode( file_get_contents( $base . $language . '.json' ), true );
		// Bundled templates already contain complete native translations. Only a
		// WordPress.org community catalog may override them; the older bundled
		// core messages must not replace the newer UI wording.
		if ( ! file_exists( WP_LANG_DIR . '/plugins/ticktaggo-task-manager-' . $locale . '.mo' ) ) {
			return $templates;
		}

		$english   = json_decode( file_get_contents( $base . 'en.json' ), true );
		$community = require dirname( TICKTAGGO_TM_FILE ) . '/includes/ui-translations.php';
		foreach ( $english as $key => $value ) {
			$translated = self::community_template( $value, $community );
			if ( null !== $translated ) {
				$templates[ $key ] = $translated;
			}
		}

		return $templates;
	}
	private static function community_template( $value, $community ) {
		$complete   = true;
		$changed    = false;
		$text       = static function ( $raw, $attribute = false ) use ( $community, &$complete, &$changed ) {
			$source = trim( $raw );
			if ( ! preg_match( '/[A-Za-z]/', preg_replace( '/\{v\d+\}/', '', $source ) ) || in_array( $source, array( 'TickTagGO', 'TickTag', 'GO', 'TG', 'A', 'FLOW MAP', 'TASK NOTE', 'CHECK. TAG. GO.', 'WORDPRESS WORKSPACE' ), true ) ) {
				return $raw;
			}
			$translated = $community[ $source ] ?? $source;
			preg_match_all( '/\{v\d+\}/', $source, $before );
			preg_match_all( '/\{v\d+\}/', $translated, $after );
			$before = array_unique( $before[0] );
			$after  = array_unique( $after[0] );
			sort( $before );
			sort( $after );
			if ( $translated === $source || $before !== $after ) {
				$complete = false;
				return $raw;
			}
			$changed = true;
			return str_replace( $source, $attribute ? esc_attr( $translated ) : esc_html( $translated ), $raw );
		};
		$attributes = static function ( $markup ) use ( $text ) {
			return preg_replace_callback(
				'/((?:aria-label|title|placeholder)=")([^"]+)(")/',
				static function ( $match ) use ( $text ) {
					return $match[1] . $text( $match[2], true ) . $match[3];
				},
				$markup
			);
		};
		if ( false !== strpos( $value, '<' ) ) {
			$parts = preg_split( '/(<[^>]+>)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
			foreach ( $parts as &$part ) {
				$part = str_starts_with( $part, '<' ) ? $attributes( $part ) : $text( $part );
			}
			$value = implode( '', $parts );
		} elseif ( preg_match( '/(?:aria-|data-|maxlength|class=)/', $value ) ) {
			$value = $attributes( $value );
		} else {
			$value = $text( $value );
		}
		// Keep the complete native template until all its text is translated.
		return $complete && $changed ? $value : null;
	}

	public static function assets( $hook ) {
		if ( $hook !== self::$screen ) {
			return;
		}
		self::ensure();
		$base = plugin_dir_url( TICKTAGGO_TM_FILE );
		wp_enqueue_style( 'ticktaggo-tm', $base . 'assets/admin.css', array(), TICKTAGGO_TM_VERSION );
		wp_enqueue_script( 'ticktaggo-tm-app', $base . 'assets/workspace.js', array(), TICKTAGGO_TM_VERSION, true );
	}

	private static function configuration() {
		$base     = plugin_dir_url( TICKTAGGO_TM_FILE );
		$locale   = get_user_locale();
		$language = explode( '_', $locale )[0];
		return array(
			'endpoint'  => rest_url( 'ticktaggo-tm/v1/workspace' ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'locale'    => str_replace( '_', '-', $locale ),
			'rtl'       => $language === 'ar' || is_rtl(),
			'messages'  => self::messages(),
			'templates' => self::templates( $locale ),
			'name'      => wp_get_current_user()->display_name,
			'icon'      => $base . 'assets/icon.png',
			'css'       => $base . 'assets/admin.css?ver=' . TICKTAGGO_TM_VERSION,
			'maxBytes'  => TickTagGO_TM_Schema::MAX_BYTES,
		);
	}

	public static function script_tag( $tag, $handle, $src ) {
		if ( 'ticktaggo-tm-app' !== $handle ) {
			return $tag;
		}
		// Exclude only our self-contained script from Rocket Loader. The
		// attribute must precede src; matching src does not depend on an ID.
		return preg_replace_callback(
			'/<script\b(?=[^>]*\bsrc=)[^>]*>/',
			static function ( $match ) {
				$opening = preg_replace( '/\s+data-cfasync=([\x22\x27]).*?\1/', '', $match[0] );
				return str_replace( '<script', '<script data-cfasync="false"', $opening );
			},
			$tag,
			1
		);
	}

	public static function page() {
		if ( ! current_user_can( 'read' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ticktaggo-task-manager' ) ); }

		$config = self::configuration();
		require dirname( TICKTAGGO_TM_FILE ) . '/includes/admin-view.php';
	}

	public static function routes() {
		register_rest_route(
			'ticktaggo-tm/v1',
			'/workspace',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'read' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( __CLASS__, 'save' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					'methods'             => 'DELETE',
					'callback'            => array( __CLASS__, 'clear' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
			)
		);
	}

	public static function permission( $request ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			return new WP_Error( 'ticktaggo_auth', __( 'Please sign in to WordPress again.', 'ticktaggo-task-manager' ), array( 'status' => 401 ) ); }

		$nonce = sanitize_text_field( wp_unslash( (string) $request->get_header( 'X-WP-Nonce' ) ) );
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'ticktaggo_auth', __( 'Please sign in to WordPress again.', 'ticktaggo-task-manager' ), array( 'status' => 403 ) ); }

		// Never accept a user-selected owner, even for administrator accounts.
		foreach ( array( 'user_id', 'owner', 'user' ) as $key ) {
			if ( $request->has_param( $key ) ) {
					return new WP_Error( 'ticktaggo_owner', 'Owner parameters are not supported.', array( 'status' => 400 ) ); }
		}

		self::ensure();
		return true;
	}

	private static function row( $user_id ) {
		global $wpdb;
		self::ensure();
		// A fresh custom-table read is required for optimistic concurrency and privacy erasure.
	 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		return $wpdb->get_row( $wpdb->prepare( 'SELECT token,payload FROM %i WHERE user_id=%d', self::table(), $user_id ), ARRAY_A );
	}

	private static function response( $data ) {
		$r = new WP_REST_Response( $data );
		$r->header( 'Cache-Control', 'private, no-store, max-age=0' );
		return $r; }

	public static function read() {
		$row   = self::row( get_current_user_id() );
		$value = $row && $row['payload'] ? json_decode( $row['payload'], true ) : array(
			'state' => null,
			'prefs' => new stdClass(),
		);
		if ( ! is_array( $value ) ) {
			return new WP_Error( 'ticktaggo_storage', 'Stored workspace is invalid. Restore an exported backup.', array( 'status' => 500 ) ); }

		return self::response(
			array(
				'token' => $row ? $row['token'] : 'new',
				'state' => $value['state'],
				'prefs' => $value['prefs'],
			)
		);
	}

	private static function body( $request, $allowed ) {
		if ( strlen( $request->get_body() ) > TickTagGO_TM_Schema::MAX_BYTES ) {
			return new WP_Error( 'ticktaggo_limit', 'Workspace exceeds the 2 MiB limit.', array( 'status' => 413 ) ); }

		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), $allowed ) || ! is_string( $body['token'] ?? null ) || ( $body['token'] !== 'new' && ! preg_match( '/\A[0-9a-f-]{36}\z/', $body['token'] ) ) ) {
			return new WP_Error( 'ticktaggo_invalid', 'Invalid request.', array( 'status' => 400 ) ); }

		return $body;
	}

	public static function save( $request ) {
		$body = self::body( $request, array( 'token', 'state', 'prefs' ) );
		if ( is_wp_error( $body ) ) {
			return $body; }

		try {
			$state = TickTagGO_TM_Schema::workspace( $body['state'] ?? null );
			$prefs = TickTagGO_TM_Schema::preferences( $body['prefs'] ?? null, $state ); } catch ( InvalidArgumentException $e ) {
					return new WP_Error( 'ticktaggo_invalid', 'Invalid or oversized workspace.', array( 'status' => 400 ) ); }

			return self::replace(
				$body['token'],
				wp_json_encode(
					array(
						'state' => $state,
						'prefs' => $prefs,
					)
				)
			);
	}

	public static function clear( $request ) {
		$body = self::body( $request, array( 'token' ) );
		return is_wp_error( $body ) ? $body : self::replace( $body['token'], null ); }

	private static function replace( $expected, $payload ) {
		global $wpdb;
		$user  = get_current_user_id();
		$token = wp_generate_uuid4();
		$table = self::table();
		if ( $expected === 'new' ) {
			// Custom table has a unique owner key; insertion must atomically reject a competing tab.
		 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$ok = $wpdb->insert(
				$table,
				array(
					'user_id'    => $user,
					'token'      => $token,
					'payload'    => $payload,
					'updated_at' => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%s', '%s' )
			);
		} else {
			// No WordPress object API provides an atomic token-guarded update to this custom table.
			if ( null === $payload ) {
			 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET token=%s,payload=NULL,updated_at=%s WHERE user_id=%d AND token=%s', $table, $token, current_time( 'mysql', true ), $user, $expected ) );
			} else {
			 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
				$ok = $wpdb->query( $wpdb->prepare( 'UPDATE %i SET token=%s,payload=%s,updated_at=%s WHERE user_id=%d AND token=%s', $table, $token, $payload, current_time( 'mysql', true ), $user, $expected ) );
			}
		}

		if ( $ok !== 1 ) {
			$row = self::row( $user );
			if ( ( $row && $row['token'] !== $expected ) || ( ! $row && $expected !== 'new' ) ) {
				return new WP_Error( 'ticktaggo_conflict', __( 'Another window changed your tasks. Export a copy, then reload.', 'ticktaggo-task-manager' ), array( 'status' => 409 ) ); }

			return new WP_Error( 'ticktaggo_storage', 'Workspace could not be saved.', array( 'status' => 500 ) );
		}

		return self::response( array( 'token' => $token ) );
	}

	public static function privacy_notice() {
		wp_add_privacy_policy_content( 'TickTagGO Task Manager', wpautop( __( 'TickTagGO stores each signed-in user’s task workspace and view preferences in this WordPress site’s database. Task data is transmitted to this site when reading or saving; it is not encrypted by this plugin in the database. Site administrators, database operators and backups may have access. No task data is sent to the plugin developer and no telemetry is included. Password-protected .ticktaggo files are encrypted in the browser; file passwords are not sent to the server or stored permanently. Files manually saved to Google Drive are handled by that service. Deactivation and plugin removal preserve server data. Users can delete their own workspace in Files & settings. WordPress privacy export/erasure and user deletion are supported. Existing server backups and exported files must be managed separately.', 'ticktaggo-task-manager' ) ) );
	}

	public static function exporters( $list ) {
		$list['ticktaggo-tm'] = array(
			'exporter_friendly_name' => 'TickTagGO Task Manager',
			'callback'               => array( __CLASS__, 'privacy_export' ),
		);
		return $list; }

	public static function erasers( $list ) {
		$list['ticktaggo-tm'] = array(
			'eraser_friendly_name' => 'TickTagGO Task Manager',
			'callback'             => array( __CLASS__, 'privacy_erase' ),
		);
		return $list; }

	public static function privacy_export( $email, $page = 1 ) {
		$user = get_user_by( 'email', $email );
		$row  = $user ? self::row( $user->ID ) : null;
		$data = array();
		if ( $row && $row['payload'] && (int) $page === 1 ) {
			$data[] = array(
				'group_id'    => 'ticktaggo-tm',
				'group_label' => 'TickTagGO Task Manager',
				'item_id'     => 'ticktaggo-workspace-' . $user->ID,
				'data'        => array(
					array(
						'name'  => __( 'Task workspace and preferences', 'ticktaggo-task-manager' ),
						'value' => esc_html( $row['payload'] ),
					),
				),
			); }

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	public static function privacy_erase( $email, $page = 1 ) {
		global $wpdb;
		$user     = get_user_by( 'email', $email );
		$row      = $user ? self::row( $user->ID ) : null;
		$removed  = false;
		$messages = array();
		if ( $row ) {
			// Privacy erasure must immediately remove this user's custom-table data.
		 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok      = $wpdb->delete( self::table(), array( 'user_id' => $user->ID ), array( '%d' ) );
			$removed = false !== $ok;
			if ( ! $removed ) {
					$messages[] = __( 'Workspace deletion failed. Please retry.', 'ticktaggo-task-manager' ); }
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => ! empty( $messages ),
			'messages'       => $messages,
			'done'           => true,
		);
	}

	public static function deleted_user( $user_id ) {
		global $wpdb;
		// WordPress user deletion must immediately remove this user's custom-table data.
	 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ), array( '%d' ) );
	}
}
