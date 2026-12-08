<?php
namespace Academy\Classes;

use Academy\Admin\Settings\Base as SettingsBase;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SettingsLog extends ExportBase {

	/**
	 * Reserved key carrying the add-on on/off map (`slug => bool`) inside an
	 * export file and an uploaded file. It is never a real setting.
	 */
	const ADDONS_KEY = '__addons';

	/**
	 * Add-on on/off map as stored by the Add-ons screen.
	 *
	 * @return array<string, bool>
	 */
	private static function get_addons_state() {
		return (array) json_decode( get_option( ACADEMY_ADDONS_SETTINGS_NAME, '{}' ), true );
	}

	/**
	 * Reserved key carrying what Academy Pro owned on the site the file came
	 * from: `active` (was Pro on), `addons` (Pro-only add-on slugs) and `keys`
	 * (setting keys Pro registers). Like ADDONS_KEY it is never a real setting;
	 * it lets another site tell Pro data apart from core data.
	 */
	const PRO_KEY = '__pro';

	/**
	 * Slugs of the add-ons that only exist in Academy Pro — its add-on folders
	 * minus the ones core also ships (woocommerce, certificates, ...), which
	 * share a single on/off toggle with core.
	 *
	 * @return string[]
	 */
	private static function get_pro_addon_slugs() {
		global $wp_filter;

		$slugs = array();

		// An add-on's slug is the one on the Add-ons screen, which is not always
		// its folder name (`grade_book` vs `grade-book`). Every add-on registers
		// `academy/addons/activated_{slug}` at load, whether or not it is on, so
		// the slugs whose only listeners live in Academy Pro are Pro-only.
		if ( \Academy\Helper::is_active_academy_pro() ) {
			$prefix = 'academy/addons/activated_';
			foreach ( (array) $wp_filter as $tag => $hook ) {
				if ( 0 !== strpos( (string) $tag, $prefix ) || ! isset( $hook->callbacks ) ) {
					continue;
				}
				$from_pro   = false;
				$from_other = false;
				foreach ( $hook->callbacks as $callbacks ) {
					foreach ( $callbacks as $callback ) {
						if ( self::is_pro_callback( $callback['function'] ) ) {
							$from_pro = true;
						} else {
							$from_other = true;
						}
					}
				}
				// Shared slugs (woocommerce, certificates, ...) also have a core listener.
				if ( $from_pro && ! $from_other ) {
					$slugs[] = substr( (string) $tag, strlen( $prefix ) );
				}
			}
		}//end if

		// Folder names, for add-ons that don't register a listener — both
		// spellings, since folders use hyphens and some slugs use underscores.
		if ( defined( 'ACADEMY_PRO_ADDONS_DIR_PATH' ) && defined( 'ACADEMY_ADDONS_DIR_PATH' ) ) {
			$pro  = array_map( 'basename', (array) glob( ACADEMY_PRO_ADDONS_DIR_PATH . '*', GLOB_ONLYDIR ) );
			$core = array_map( 'basename', (array) glob( ACADEMY_ADDONS_DIR_PATH . '*', GLOB_ONLYDIR ) );
			foreach ( array_diff( $pro, $core, array( 'storeengine' ) ) as $dir ) {
				$slugs[] = $dir;
				$slugs[] = str_replace( '-', '_', $dir );
			}
		}

		return array_values( array_unique( $slugs ) );
	}

	/**
	 * Whether a hook callback is defined inside the Academy Pro plugin folder.
	 *
	 * @param mixed $callback A WP_Hook callback `function` entry.
	 */
	private static function is_pro_callback( $callback ) {
		try {
			if ( is_array( $callback ) ) {
				$ref = new \ReflectionMethod( $callback[0], $callback[1] );
			} elseif ( is_string( $callback ) && false !== strpos( $callback, '::' ) ) {
				$ref = new \ReflectionMethod( $callback );
			} else {
				$ref = new \ReflectionFunction( $callback );
			}
			$file = wp_normalize_path( (string) $ref->getFileName() );
		} catch ( \ReflectionException $e ) {
			return false;
		}

		return 0 === strpos( $file, trailingslashit( wp_normalize_path( WP_PLUGIN_DIR ) ) . 'academy-pro/' );
	}

	/**
	 * Setting keys that only exist because Academy Pro is on: the default data
	 * with and without Pro's own filter callbacks, compared.
	 *
	 * @return string[]
	 */
	private static function get_pro_setting_keys() {
		global $wp_filter;

		if ( ! \Academy\Helper::is_active_academy_pro() ) {
			return array();
		}

		$keys = array();
		$hook = 'academy/admin/settings/base_default_data';

		// Pro only hooks its default settings on admin requests (is_admin()), so
		// on REST / CLI requests its filter is not registered — ask its settings
		// class for the defaults directly.
		if ( class_exists( '\AcademyPro\Admin\Settings' ) ) {
			$pro_defaults = ( new \AcademyPro\Admin\Settings() )->settings_default_data( array() );
			$keys         = is_array( $pro_defaults ) ? array_keys( $pro_defaults ) : array();
		}

		// Whatever else Pro (and its add-ons) registered on the filter.
		if ( ! empty( $wp_filter[ $hook ] ) ) {
			$original = $wp_filter[ $hook ];
			$with_pro = SettingsBase::get_default_data();

			$stripped = clone $original;
			foreach ( $stripped->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $id => $callback ) {
					if ( self::is_pro_callback( $callback['function'] ) ) {
						unset( $stripped->callbacks[ $priority ][ $id ] );
					}
				}
			}

			$wp_filter[ $hook ] = $stripped; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			try {
				$without_pro = SettingsBase::get_default_data();
			} finally {
				$wp_filter[ $hook ] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			}

			$keys = array_merge( $keys, array_diff( array_keys( $with_pro ), array_keys( $without_pro ) ) );
		}//end if

		return array_values( array_unique( $keys ) );
	}

	/**
	 * What an export records about Academy Pro on this site.
	 *
	 * @return array{active: bool, addons: string[], keys: string[]}
	 */
	private static function get_pro_meta() {
		return array(
			'active' => \Academy\Helper::is_active_academy_pro(),
			'addons' => self::get_pro_addon_slugs(),
			'keys'   => self::get_pro_setting_keys(),
		);
	}

	/**
	 * Compares a settings payload (from an uploaded file) with this
	 * site: a conflict is Pro having been active where it was made while it is
	 * not active here, so its add-ons and settings cannot work on this site.
	 *
	 * @param array $settings Parsed payload, may still carry the reserved keys.
	 *
	 * @return array{has_conflict: bool, file_pro_active: bool, site_pro_active: bool, addons: string[], keys: string[]}
	 */
	public static function analyze_pro( array $settings ) {
		$site_pro = \Academy\Helper::is_active_academy_pro();
		$meta     = isset( $settings[ self::PRO_KEY ] ) && is_array( $settings[ self::PRO_KEY ] ) ? $settings[ self::PRO_KEY ] : null;

		// Files from before Pro was recorded: fall back to what this site knows.
		$pro_addons = $meta ? (array) ( $meta['addons'] ?? array() ) : self::get_pro_addon_slugs();
		$pro_keys   = $meta ? (array) ( $meta['keys'] ?? array() ) : self::get_pro_setting_keys();
		$pro_addons = array_map( 'sanitize_key', array_filter( $pro_addons, 'is_string' ) );
		$pro_keys   = array_filter( $pro_keys, 'is_string' );

		$file_addons = isset( $settings[ self::ADDONS_KEY ] ) && is_array( $settings[ self::ADDONS_KEY ] ) ? $settings[ self::ADDONS_KEY ] : array();
		$used_addons = array();
		foreach ( $pro_addons as $slug ) {
			if ( ! empty( $file_addons[ $slug ] ) ) {
				$used_addons[] = $slug;
			}
		}
		$used_keys = array_values( array_intersect( $pro_keys, array_keys( $settings ) ) );

		$file_pro = $meta ? ! empty( $meta['active'] ) : ( $used_addons || $used_keys );

		return array(
			'has_conflict'    => ! $site_pro && $file_pro,
			'file_pro_active' => (bool) $file_pro,
			'site_pro_active' => $site_pro,
			'addons'          => $used_addons,
			'keys'            => $used_keys,
		);
	}

	/**
	 * Removes everything Pro owned from a payload when Pro is off here, and
	 * drops the reserved Pro marker either way.
	 *
	 * @param array $settings Parsed payload.
	 *
	 * @return array{0: array, 1: array} The cleaned payload and the analysis.
	 */
	private static function strip_pro_data( array $settings ) {
		$analysis = self::analyze_pro( $settings );
		$meta     = isset( $settings[ self::PRO_KEY ] ) && is_array( $settings[ self::PRO_KEY ] ) ? $settings[ self::PRO_KEY ] : null;
		unset( $settings[ self::PRO_KEY ] );

		if ( ! $analysis['site_pro_active'] ) {
			$pro_addons = $meta ? (array) ( $meta['addons'] ?? array() ) : self::get_pro_addon_slugs();
			$pro_keys   = $meta ? (array) ( $meta['keys'] ?? array() ) : self::get_pro_setting_keys();

			foreach ( $pro_keys as $key ) {
				unset( $settings[ $key ] );
			}
			if ( isset( $settings[ self::ADDONS_KEY ] ) && is_array( $settings[ self::ADDONS_KEY ] ) ) {
				$settings[ self::ADDONS_KEY ] = array_diff_key( $settings[ self::ADDONS_KEY ], array_flip( array_map( 'sanitize_key', array_filter( $pro_addons, 'is_string' ) ) ) );
			}
		}

		return array( $settings, $analysis );
	}

	/**
	 * Credentials that never leave the site in an export file. An import that
	 * carries them (older files) still applies them only when non-empty, so a
	 * blank value can never wipe the key saved here.
	 *
	 * @return string[]
	 */
	public static function get_secret_keys() {
		return apply_filters(
			'academy/settings_log/secret_keys',
			array( 'chatgpt_api_key', 'recaptcha_v2_secret_key', 'recaptcha_v3_secret_key', 'facebook_app_secret' )
		);
	}

	/**
	 * Whether a setting holds a credential. Add-ons save their settings in the
	 * same option, so besides the listed keys any key named like a credential
	 * (`*_secret`, `*_secret_key`, `*_api_key`, `*_access_token`,
	 * `*_private_key`) is treated as one too. Public keys (`*_site_key`,
	 * `*_client_id`) and lookalikes (`password_reset_page`) don't match.
	 *
	 * @param string|int $key Setting key.
	 * @return bool
	 */
	public static function is_secret_key( $key ) {
		$key = (string) $key;
		if ( in_array( $key, (array) self::get_secret_keys(), true ) ) {
			return true;
		}
		return (bool) preg_match( '/(?:^|_)(?:secret|secret_key|api_key|access_token|private_key)$/', $key );
	}

	/**
	 * Cleans an imported payload the way the Settings screen does on save: keys
	 * in the core schema (`Ajax\Settings::get_sanitize_schema()`) get their own
	 * type; any other key (add-on / Pro settings) is coerced to the type of
	 * its default value, or of the value itself when there is no default.
	 *
	 * @param array $settings Payload about to be saved.
	 * @return array
	 */
	private static function sanitize_settings( array $settings ) {
		$schema   = \Academy\Ajax\Settings::get_sanitize_schema();
		$defaults = SettingsBase::get_default_data();
		$clean    = array();

		foreach ( $settings as $key => $value ) {
			if ( ! is_string( $key ) || ! preg_match( '/^[A-Za-z0-9_]+$/', $key ) ) {
				continue;
			}
			if ( isset( $schema[ $key ] ) ) {
				$clean += Sanitizer::sanitize_payload( array( $key => $schema[ $key ] ), array( $key => $value ) );
				continue;
			}
			$clean[ $key ] = self::sanitize_by_type( $value, array_key_exists( $key, $defaults ) ? $defaults[ $key ] : $value );
		}

		return $clean;
	}

	/**
	 * Coerces a value to the type of a reference value.
	 *
	 * @param mixed $value     Imported value.
	 * @param mixed $reference Default value (or the value itself) giving the type.
	 * @return mixed
	 */
	private static function sanitize_by_type( $value, $reference ) {
		if ( is_bool( $reference ) ) {
			return Sanitizer::sanitize_checkbox_field( $value );
		}
		if ( is_int( $reference ) || is_float( $reference ) ) {
			return is_numeric( $value ) ? 0 + $value : $reference;
		}
		if ( is_array( $value ) ) {
			return Sanitizer::sanitize_array_field( $value );
		}
		if ( is_array( $reference ) ) {
			return $reference;
		}
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		// HTML or multi-line text: keep safe markup and line breaks. Plain text
		// goes through sanitize_text_field(), like a normal save, so URLs and
		// "&" survive unencoded.
		if ( false !== strpos( $value, '<' ) || false !== strpos( $value, "\n" ) ) {
			return wp_kses_post( $value );
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Settings holding the ID of a page / post on the site they came from, with
	 * the post type that ID must have here ('' = any post).
	 *
	 * @return array<string, array{type: string, multiple: bool}>
	 */
	private static function get_post_reference_keys() {
		return apply_filters(
			'academy/settings_log/post_reference_keys',
			array(
				'course_page'                               => array(
					'type' => 'page',
					'multiple' => false
				),
				'frontend_dashboard_page'                   => array(
					'type' => 'page',
					'multiple' => false
				),
				'lessons_page'                              => array(
					'type' => 'page',
					'multiple' => false
				),
				'frontend_instructor_reg_page'              => array(
					'type' => 'page',
					'multiple' => false
				),
				'frontend_student_reg_page'                 => array(
					'type' => 'page',
					'multiple' => false
				),
				'password_reset_page'                       => array(
					'type' => 'page',
					'multiple' => false
				),
				'tutor_booking_page'                        => array(
					'type' => 'page',
					'multiple' => false
				),
				'academy_primary_certificate_id'            => array(
					'type' => '',
					'multiple' => false
				),
				'after_registration_auto_enroll_courses_id' => array(
					'type' => 'academy_courses',
					'multiple' => true
				),
				'academy_maintenance_course_ids'            => array(
					'type' => 'academy_courses',
					'multiple' => true
				),
			)
		);
	}

	/**
	 * Whether a post ID exists here with the expected type.
	 *
	 * @param mixed  $id   Post ID from the uploaded payload.
	 * @param string $type Expected post type, or '' for any.
	 * @return bool
	 */
	private static function post_reference_exists( $id, $type ) {
		$id = absint( $id );
		if ( ! $id ) {
			return false;
		}
		$post_type = get_post_type( $id );
		return $post_type && ( '' === $type || $type === $post_type );
	}

	/**
	 * Drops page / course references that don't exist on this site, so an
	 * import can't point a setting at a missing (or unrelated) post. A dropped
	 * key keeps the value already saved here.
	 *
	 * @param array $settings Parsed payload.
	 *
	 * @return array{0: array, 1: string[]} The payload and the dropped keys.
	 */
	private static function drop_missing_references( array $settings ) {
		$dropped = array();

		foreach ( self::get_post_reference_keys() as $key => $rule ) {
			if ( ! array_key_exists( $key, $settings ) ) {
				continue;
			}
			$value = $settings[ $key ];

			if ( $rule['multiple'] ) {
				if ( ! is_array( $value ) ) {
					continue;
				}
				$kept = array();
				foreach ( $value as $item ) {
					// Course pickers store either a bare ID or {value, label}.
					$id = is_array( $item ) ? ( $item['value'] ?? 0 ) : $item;
					if ( self::post_reference_exists( $id, $rule['type'] ) ) {
						$kept[] = $item;
					}
				}
				if ( count( $kept ) !== count( $value ) ) {
					$dropped[] = $key;
				}
				$settings[ $key ] = $kept;
				continue;
			}

			// Empty means "not set" — nothing to point at a missing post.
			if ( '' === $value || 0 === $value || '0' === $value || null === $value ) {
				continue;
			}
			if ( ! self::post_reference_exists( $value, $rule['type'] ) ) {
				unset( $settings[ $key ] );
				$dropped[] = $key;
			}
		}//end foreach

		return array( $settings, $dropped );
	}

	/**
	 * Keys in the file this version of Academy doesn't know, and which the
	 * import therefore leaves out.
	 *
	 * @param array $settings Parsed payload.
	 * @return string[]
	 */
	private static function get_unknown_keys( array $settings ) {
		// Keys this site already stores are its own (including older ones no
		// longer in the defaults), so a file from this site is never flagged.
		$known    = array_merge( array_keys( SettingsBase::get_default_data() ), array_keys( (array) SettingsBase::get_saved_data() ) );
		$reserved = array( self::ADDONS_KEY, self::PRO_KEY );
		$unknown  = array_diff( array_keys( $settings ), $known, $reserved );

		return array_values( array_map( 'strval', $unknown ) );
	}

	/**
	 * Dry run for the import screen: what in the file cannot be imported as-is
	 * on this site. `needs_confirmation` is true when the user should be told
	 * before anything is written.
	 *
	 * @param mixed $settings Parsed payload.
	 * @return array|\WP_Error
	 */
	public static function check_import( $settings ) {
		if ( ! is_array( $settings ) || empty( $settings ) ) {
			return new \WP_Error( 'academy_settings_log_invalid_import', __( 'The uploaded settings file is invalid or empty.', 'academy' ), array( 'status' => 400 ) );
		}

		$report = self::analyze_pro( $settings );

		list( $without_pro ) = self::strip_pro_data( $settings );
		list( , $dropped )   = self::drop_missing_references( $without_pro );

		$report['missing_references'] = $dropped;
		$report['unknown_keys']       = self::get_unknown_keys( $without_pro );
		$report['needs_confirmation'] = $report['has_conflict'] || $dropped || $report['unknown_keys'];

		return $report;
	}

	/**
	 * Everything an export records: the saved settings (add-on
	 * settings live in the same option) plus which add-ons are switched on and
	 * what Academy Pro owned here.
	 */
	private static function get_snapshot_data() {
		$settings                     = SettingsBase::get_saved_data();
		$settings[ self::ADDONS_KEY ] = self::get_addons_state();
		$settings[ self::PRO_KEY ]    = self::get_pro_meta();
		return $settings;
	}

	/**
	 * Switches on the add-ons an import had on. It only ever turns
	 * add-ons on — ones already on stay on and none is switched off — and an
	 * add-on whose required plugin or conflict check fails is skipped and
	 * reported rather than breaking the whole restore.
	 *
	 * @param mixed $addons The `__addons` map from the file.
	 *
	 * @return array{activated: string[], skipped: array<string, string>}
	 */
	private static function restore_addons( $addons ) {
		$report = array(
			'activated' => array(),
			'skipped'   => array(),
		);

		if ( ! is_array( $addons ) ) {
			return $report;
		}

		$saved    = self::get_addons_state();
		$required = \Academy\Addons::get_required_plugins();

		foreach ( $addons as $slug => $enabled ) {
			$slug = is_string( $slug ) ? sanitize_key( $slug ) : '';
			if ( '' === $slug || ! $enabled || ! empty( $saved[ $slug ] ) ) {
				continue;
			}

			// Only add-ons this site knows: one that registered its activation
			// hook at load, or one already in the saved on/off map.
			if ( ! has_action( "academy/addons/activated_{$slug}" ) && ! array_key_exists( $slug, $saved ) ) {
				$report['skipped'][ $slug ] = __( 'This addon is not available on this site.', 'academy' );
				continue;
			}

			$error = \Academy\Addons::get_activation_error( $slug );
			if ( ! $error && isset( $required[ $slug ] ) && ! \Academy\Addons::are_requirements_met( $required[ $slug ] ) ) {
				$error = __( 'A plugin required by this addon is not active.', 'academy' );
			}
			if ( $error ) {
				$report['skipped'][ $slug ] = $error;
				continue;
			}

			$saved[ $slug ]        = true;
			$report['activated'][] = $slug;
		}//end foreach

		if ( $report['activated'] ) {
			update_option( ACADEMY_ADDONS_SETTINGS_NAME, wp_json_encode( $saved ) );
			// Later code in this request reads the add-ons from here.
			$GLOBALS['academy_addons'] = json_decode( wp_json_encode( $saved ) );
			// Same as switching one on by hand: that choice wins over switching it
			// back on later when a plugin it needs is reactivated.
			$switched_off = (array) get_option( \Academy\Addons::SWITCHED_OFF_OPTION, array() );
			if ( array_intersect( $switched_off, $report['activated'] ) ) {
				update_option( \Academy\Addons::SWITCHED_OFF_OPTION, array_values( array_diff( $switched_off, $report['activated'] ) ), false );
			}
			foreach ( $report['activated'] as $slug ) {
				do_action( "academy/addons/activated_{$slug}", true );
			}
		}

		return $report;
	}

	/**
	 * File name for the settings export: academy-settings-{Y-m-d-H-i-s}.csv,
	 * stamped in the site's timezone, e.g. academy-settings-2026-11-09-16-30-05.csv.
	 */
	private static function build_file_name() {
		return 'academy-settings-' . wp_date( 'Y-m-d-H-i-s' ) . '.csv';
	}

	/**
	 * Maps a settings array to the flat `key,value` row shape the shared
	 * ExportBase CSV writer (used by the existing Course/Lesson export)
	 * expects — one row per setting, each value JSON-encoded so arrays,
	 * objects, booleans and numbers all round-trip through `parse_csv_file()`
	 * without loss.
	 *
	 * @param array $settings Settings payload.
	 * @return array[]
	 */
	private static function get_settings_for_export( array $settings ) {
		$rows = array();
		foreach ( $settings as $key => $value ) {
			$rows[] = array(
				'key'   => $key,
				'value' => wp_json_encode( $value ),
			);
		}
		return $rows;
	}

	/**
	 * Renders a settings array as CSV text via the same ExportBase writer
	 * (fputcsv-based, same escaping) the Course/Lesson exports already use.
	 *
	 * @param array $settings Settings payload.
	 * @return string
	 */
	private static function settings_to_csv( array $settings ) {
		// Credentials stay on this site.
		foreach ( array_keys( $settings ) as $key ) {
			if ( self::is_secret_key( $key ) ) {
				unset( $settings[ $key ] );
			}
		}
		return ( new self() )->array_to_csv_string( self::get_settings_for_export( $settings ) );
	}

	/**
	 * Reads an uploaded settings CSV the same way the existing
	 * `Lesson::import_lessons()` ajax handler reads its CSV: fopen + fgetcsv
	 * over the raw uploaded file, first row as header. Returns false only
	 * when the file itself can't be opened.
	 *
	 * @param string $tmp_path Uploaded file's tmp_name.
	 * @return array|false
	 */
	public static function parse_csv_file( $tmp_path ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- uploaded tmp_name; WP_Filesystem would require FTP creds.
		$handle = fopen( $tmp_path, 'r' );
		if ( false === $handle ) {
			return false;
		}

		$header   = null;
		$settings = array();

		// phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition, Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
		while ( false !== ( $item = fgetcsv( $handle ) ) ) {
			if ( null === $header ) {
				$header = array_map( 'strtolower', $item );
				continue;
			}

			// A blank line or a row with the wrong column count would make
			// array_combine() throw on PHP 8; skip it instead.
			if ( count( $item ) !== count( $header ) ) {
				continue;
			}

			$row = array_combine( $header, $item );
			if ( empty( $row['key'] ) ) {
				continue;
			}

			$decoded                 = json_decode( $row['value'] ?? '', true );
			$settings[ $row['key'] ] = ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : ( $row['value'] ?? '' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pairs with the fopen() above.
		fclose( $handle );

		return $settings;
	}

	/**
	 * The current settings as a downloadable CSV. Nothing is stored: the file is
	 * built from the live settings and handed straight back.
	 *
	 * @return array{file_name: string, csv: string}
	 */
	public static function export() {
		return array(
			'file_name' => self::build_file_name(),
			'csv'       => self::settings_to_csv( self::get_snapshot_data() ),
		);
	}

	/**
	 * Applies an imported settings payload (already parsed from the uploaded
	 * CSV by parse_csv_file()). Unknown keys — from a newer/older Academy LMS
	 * export — are dropped rather than written verbatim, so an incompatible
	 * file can't corrupt the settings option with keys this version doesn't
	 * recognise.
	 *
	 * @param mixed $settings Parsed payload.
	 * @return array|\WP_Error
	 */
	public static function import( $settings ) {
		if ( ! is_array( $settings ) || empty( $settings ) ) {
			return new \WP_Error( 'academy_settings_log_invalid_import', __( 'The uploaded settings file is invalid or empty.', 'academy' ), array( 'status' => 400 ) );
		}

		// Pro-only add-ons and settings are left out when Pro is off here, so
		// the import cannot enable anything that conflicts with this site.
		list( $settings, $pro_report ) = self::strip_pro_data( $settings );

		// Never let a blank credential wipe the one saved on this site.
		// A credential that isn't a plain string is invalid; drop that too.
		foreach ( $settings as $key => $value ) {
			if ( self::is_secret_key( $key ) && ( ! is_scalar( $value ) || '' === trim( (string) $value ) ) ) {
				unset( $settings[ $key ] );
			}
		}

		// Page / course IDs that don't exist here keep their current value.
		list( $settings, $missing_references ) = self::drop_missing_references( $settings );
		$unknown_keys                          = self::get_unknown_keys( $settings );

		// Switch the exported add-ons on first, so their settings below are
		// restored along with them.
		$addons = $settings[ self::ADDONS_KEY ] ?? null;
		unset( $settings[ self::ADDONS_KEY ] );
		$addons_report = self::restore_addons( $addons );

		$known_keys = array_keys( SettingsBase::get_default_data() );
		$filtered   = array_intersect_key( $settings, array_flip( $known_keys ) );

		// An add-on only registers its setting keys while it is on at load time, so
		// the ones just switched on above are not in the defaults yet in this
		// request. Their keys are kept (and only then), so their settings aren't lost.
		if ( $addons_report['activated'] ) {
			foreach ( array_diff_key( $settings, array_flip( $known_keys ) ) as $key => $value ) {
				if ( is_string( $key ) && preg_match( '/^[A-Za-z0-9_]+$/', $key ) ) {
					$filtered[ $key ] = $value;
				}
			}
		}

		if ( empty( $filtered ) && empty( $addons_report['activated'] ) ) {
			return new \WP_Error( 'academy_settings_log_unrecognized_import', __( 'The uploaded file does not contain any recognizable Academy LMS settings.', 'academy' ), array( 'status' => 400 ) );
		}

		// Same cleaning as a save from the Settings screen.
		$filtered = self::sanitize_settings( $filtered );

		if ( ! empty( $filtered ) ) {
			SettingsBase::save_settings( $filtered );
		}

		// Listeners (Pro, add-ons) expect the whole settings form, as on a normal
		// save, and fall back to defaults for any key missing from it. Hand them
		// everything now stored, so keys the file didn't carry (credentials
		// stripped from the export, for one) keep their saved values.
		do_action( 'academy/admin/after_save_settings', true, 'base', SettingsBase::get_saved_data() );

		return array(
			'addons'  => $addons_report,
			'pro'     => $pro_report,
			'skipped' => array(
				'missing_references' => $missing_references,
				'unknown_keys'       => $unknown_keys,
			),
		);
	}

	public static function reset() {
		$default_data = SettingsBase::get_default_data();

		update_option( ACADEMY_SETTINGS_NAME, wp_json_encode( $default_data ) );

		do_action( 'academy/admin/after_save_settings', true, 'base', $default_data );

		return $default_data;
	}
}
