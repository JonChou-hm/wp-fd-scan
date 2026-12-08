<?php
/**
 * Sentrixa Site Profile: ONE place for the facts about a site and its business (name, contact details, address,
 * social profiles, Search Console / webmaster codes ...) that every Sentrixa plugin shares.
 *
 * This file is copied verbatim into every Sentrixa plugin (includes/sentrixa-profile.php) by
 * plugin-tools/sync-shared.sh. The canonical source is plugin-tools/shared/sentrixa-profile.php: never edit a copy.
 * When several plugins ship different versions, the highest version is the one that runs.
 *
 * Data lives in the option `sentrixa_profile`. Anything can read it with sentrixa_profile_get( 'phone' ).
 *
 * A plugin joins the ecosystem with ONE call in its main file (after requiring this file):
 *
 *   sentrixa_profile_register( 'sentrixa-seo', SXSEO_VERSION, array(
 *       'fields' => array( 'booking_url' => array( 'label' => 'Booking page', 'group' => 'contact', 'type' => 'url' ) ),
 *       'import' => 'my_function_returning_legacy_values',   // callable: array( shared_key => value ), read-only
 *       'uses'   => array( 'phone', 'email', 'booking_url' ), // shown on the settings page
 *   ) );
 *
 * - fields: any NEW data this plugin needs. They are added to the shared file and the settings page.
 * - import: runs once per installed plugin version (so also after every update). Whatever the plugin already
 *   holds is copied into the shared profile, but only into fields that are still empty: nothing is overwritten.
 * - To keep a plugin's own settings screen working, wrap its settings with sentrixa_profile_overlay() on read and
 *   call sentrixa_profile_push() on save; both take a map of array( local_key => shared_key ).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* ---------------------------------------------------------------------------------------------------------------
 * Part 1: tiny, frozen bootstrap. Runs from every copy; must stay compatible with all versions.
 * ------------------------------------------------------------------------------------------------------------ */

if ( ! function_exists( 'sentrixa_profile_register' ) ) {

	/**
	 * Join the shared profile.
	 *
	 * @param string $slug    Plugin slug.
	 * @param string $version Plugin version (a changed version re-runs the import).
	 * @param array  $args    fields, import, uses (see file header).
	 */
	function sentrixa_profile_register( $slug, $version, array $args = array() ) {
		global $sentrixa_profile_queue;
		if ( class_exists( 'Sentrixa_Profile', false ) ) {
			Sentrixa_Profile::register( $slug, $version, $args );
			return;
		}
		if ( ! is_array( $sentrixa_profile_queue ) ) {
			$sentrixa_profile_queue = array();
		}
		$sentrixa_profile_queue[ $slug ] = array( $slug, $version, $args );
	}

	/** Load the highest-versioned copy of the library (once). */
	function sentrixa_profile_select() {
		global $sentrixa_profile_copies;
		if ( defined( 'SENTRIXA_PROFILE_SELECTING' ) || ! is_array( $sentrixa_profile_copies ) || ! $sentrixa_profile_copies ) {
			return;
		}
		uksort( $sentrixa_profile_copies, 'version_compare' );
		$path = end( $sentrixa_profile_copies );
		define( 'SENTRIXA_PROFILE_SELECTING', true );
		if ( is_readable( $path ) ) {
			require $path; // Runs Part 1 again (harmless), then Part 2.
		}
	}
}

global $sentrixa_profile_copies;
if ( ! is_array( $sentrixa_profile_copies ) ) {
	$sentrixa_profile_copies = array();
}
$sentrixa_profile_copies['1.0.0'] = __FILE__; // Version of THIS copy.

if ( ! defined( 'SENTRIXA_PROFILE_SELECTING' ) ) {
	if ( did_action( 'plugins_loaded' ) ) {
		sentrixa_profile_select(); // Plugin loaded late (e.g. during activation): resolve now.
	} elseif ( ! has_action( 'plugins_loaded', 'sentrixa_profile_select' ) ) {
		add_action( 'plugins_loaded', 'sentrixa_profile_select', 0 );
	}
	return;
}

/* ---------------------------------------------------------------------------------------------------------------
 * Part 2: the library proper (only the selected copy gets here).
 * ------------------------------------------------------------------------------------------------------------ */

// Everything below sits inside ONE conditional block on purpose: PHP hoists unconditional top-level classes and
// functions at compile time, which would make a second copy of this file fatal with "cannot redeclare".
if ( ! class_exists( 'Sentrixa_Profile', false ) ) {

define( 'SENTRIXA_PROFILE_VERSION', '1.0.0' );

class Sentrixa_Profile {

	const OPTION = 'sentrixa_profile';
	const META   = 'sentrixa_profile_meta'; // array( 'imports' => slug => version, 'seeded' => bool )
	const SLUG   = 'sentrixa-site';

	/** @var array|null */
	private static $values = null;
	/** @var array|null */
	private static $fields = null;
	/** @var array slug => array( version, import, uses ) */
	private static $plugins = array();
	/** @var array key => definition added by plugins */
	private static $extra = array();

	public static function init() {
		global $sentrixa_profile_queue;
		add_action( 'init', array( __CLASS__, 'run_imports' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_sentrixa_profile_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		if ( is_array( $sentrixa_profile_queue ) ) {
			foreach ( $sentrixa_profile_queue as $q ) {
				self::register( $q[0], $q[1], $q[2] );
			}
			$sentrixa_profile_queue = array();
		}
	}

	public static function flush() {
		self::$values = null;
	}

	/* ----------------------------------------------------------------------------------------- definitions */

	public static function groups() {
		return array(
			'identity'  => array( __( 'Business', 'sentrixa-connector-for-my-music-staff' ), __( 'Who the site belongs to. Used for page titles, structured data and sharing.', 'sentrixa-connector-for-my-music-staff' ) ),
			'contact'   => array( __( 'Contact', 'sentrixa-connector-for-my-music-staff' ), __( 'How customers reach the business.', 'sentrixa-connector-for-my-music-staff' ) ),
			'address'   => array( __( 'Address and location', 'sentrixa-connector-for-my-music-staff' ), __( 'Leave blank for an online-only business.', 'sentrixa-connector-for-my-music-staff' ) ),
			'social'    => array( __( 'Social profiles', 'sentrixa-connector-for-my-music-staff' ), __( 'Public profile addresses and handles.', 'sentrixa-connector-for-my-music-staff' ) ),
			'webmaster' => array( __( 'Search engines and webmaster tools', 'sentrixa-connector-for-my-music-staff' ), __( 'Verification codes and properties shared by every Sentrixa plugin.', 'sentrixa-connector-for-my-music-staff' ) ),
		);
	}

	/** Core field definitions. Types: text url email tel textarea lines image select gsc (Search Console property). */
	private static function core_fields() {
		return array(
			'business_name'   => array( 'group' => 'identity', 'type' => 'text', 'label' => __( 'Business name', 'sentrixa-connector-for-my-music-staff' ) ),
			'legal_name'      => array( 'group' => 'identity', 'type' => 'text', 'label' => __( 'Legal name', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Registered company name, if different.', 'sentrixa-connector-for-my-music-staff' ) ),
			'business_type'   => array( 'group' => 'identity', 'type' => 'select', 'label' => __( 'Business type', 'sentrixa-connector-for-my-music-staff' ), 'options' => array(
				'Organization'        => 'Organization',
				'LocalBusiness'       => 'Local business',
				'ProfessionalService' => 'Professional service',
				'Store'               => 'Shop',
				'Restaurant'          => 'Restaurant or cafe',
				'EducationalOrganization' => 'School, club or tutor',
				'NGO'                 => 'Charity or NGO',
				'Corporation'         => 'Corporation',
				'Person'              => 'Person',
			) ),
			'description'     => array( 'group' => 'identity', 'type' => 'textarea', 'label' => __( 'What the business does', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'One or two plain sentences.', 'sentrixa-connector-for-my-music-staff' ) ),
			'logo'            => array( 'group' => 'identity', 'type' => 'image', 'label' => __( 'Logo address', 'sentrixa-connector-for-my-music-staff' ) ),
			'default_image'   => array( 'group' => 'identity', 'type' => 'image', 'label' => __( 'Default sharing image', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Used when a page has no image of its own.', 'sentrixa-connector-for-my-music-staff' ) ),
			'services'        => array( 'group' => 'identity', 'type' => 'lines', 'label' => __( 'Services or products', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'One per line.', 'sentrixa-connector-for-my-music-staff' ) ),
			'knows_about'     => array( 'group' => 'identity', 'type' => 'text', 'label' => __( 'Topics you are expert in', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Comma separated.', 'sentrixa-connector-for-my-music-staff' ) ),
			'area'            => array( 'group' => 'identity', 'type' => 'text', 'label' => __( 'Areas served', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Comma separated.', 'sentrixa-connector-for-my-music-staff' ) ),
			'phone'           => array( 'group' => 'contact', 'type' => 'tel', 'label' => __( 'Phone', 'sentrixa-connector-for-my-music-staff' ) ),
			'email'           => array( 'group' => 'contact', 'type' => 'email', 'label' => __( 'Public email', 'sentrixa-connector-for-my-music-staff' ) ),
			'hours'           => array( 'group' => 'contact', 'type' => 'lines', 'label' => __( 'Opening hours', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'One per line, e.g. Mo-Fr 09:00-17:30', 'sentrixa-connector-for-my-music-staff' ) ),
			'price_range'     => array( 'group' => 'contact', 'type' => 'text', 'label' => __( 'Price range', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'e.g. ££', 'sentrixa-connector-for-my-music-staff' ) ),
			'street'          => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Street address', 'sentrixa-connector-for-my-music-staff' ) ),
			'city'            => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Town or city', 'sentrixa-connector-for-my-music-staff' ) ),
			'region'          => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'County or region', 'sentrixa-connector-for-my-music-staff' ) ),
			'postcode'        => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Postcode', 'sentrixa-connector-for-my-music-staff' ) ),
			'country'         => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Country code', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Two letters, e.g. GB.', 'sentrixa-connector-for-my-music-staff' ) ),
			'lat'             => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Latitude', 'sentrixa-connector-for-my-music-staff' ) ),
			'lng'             => array( 'group' => 'address', 'type' => 'text', 'label' => __( 'Longitude', 'sentrixa-connector-for-my-music-staff' ) ),
			'profiles'        => array( 'group' => 'social', 'type' => 'lines', 'label' => __( 'Profile addresses', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'One full web address per line (Facebook, Instagram, LinkedIn, YouTube ...).', 'sentrixa-connector-for-my-music-staff' ) ),
			'twitter_site'    => array( 'group' => 'social', 'type' => 'text', 'label' => __( 'X / Twitter handle', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'e.g. @yourbusiness', 'sentrixa-connector-for-my-music-staff' ) ),
			'fb_app_id'       => array( 'group' => 'social', 'type' => 'text', 'label' => __( 'Facebook app ID', 'sentrixa-connector-for-my-music-staff' ) ),
			'gsc_property'    => array( 'group' => 'webmaster', 'type' => 'gsc', 'label' => __( 'Search Console property', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'The exact property in Google Search Console: https://example.com/ for a URL-prefix property, or sc-domain:example.com for a domain property.', 'sentrixa-connector-for-my-music-staff' ) ),
			'google_verification'    => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Google verification code', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'The content value of the google-site-verification tag.', 'sentrixa-connector-for-my-music-staff' ) ),
			'bing_verification'      => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Bing verification code', 'sentrixa-connector-for-my-music-staff' ) ),
			'yandex_verification'    => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Yandex verification code', 'sentrixa-connector-for-my-music-staff' ) ),
			'baidu_verification'     => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Baidu verification code', 'sentrixa-connector-for-my-music-staff' ) ),
			'pinterest_verification' => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Pinterest verification code', 'sentrixa-connector-for-my-music-staff' ) ),
			'facebook_verification'  => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'Facebook domain verification', 'sentrixa-connector-for-my-music-staff' ) ),
			'indexnow_key'           => array( 'group' => 'webmaster', 'type' => 'text', 'label' => __( 'IndexNow key', 'sentrixa-connector-for-my-music-staff' ), 'help' => __( 'Generated automatically; change only if you already use one.', 'sentrixa-connector-for-my-music-staff' ) ),
		);
	}

	/** Every known field (core + plugin-added + filter). */
	public static function fields() {
		if ( null === self::$fields ) {
			$all = self::core_fields();
			foreach ( self::$extra as $k => $def ) {
				if ( ! isset( $all[ $k ] ) ) {
					$all[ $k ] = $def;
				}
			}
			$all = apply_filters( 'sentrixa_profile_fields', $all );
			foreach ( $all as $k => $def ) {
				$all[ $k ] = array_merge( array( 'group' => 'other', 'type' => 'text', 'label' => $k, 'help' => '' ), (array) $def );
			}
			self::$fields = $all;
		}
		return self::$fields;
	}

	/* ----------------------------------------------------------------------------------------- registration */

	public static function register( $slug, $version, array $args = array() ) {
		$slug = sanitize_key( $slug );
		if ( ! empty( $args['fields'] ) && is_array( $args['fields'] ) ) {
			foreach ( $args['fields'] as $k => $def ) {
				$k = sanitize_key( $k );
				if ( '' !== $k && is_array( $def ) && ! isset( self::$extra[ $k ] ) ) {
					self::$extra[ $k ] = $def;
				}
			}
			self::$fields = null;
		}
		self::$plugins[ $slug ] = array(
			'version' => (string) $version,
			'import'  => isset( $args['import'] ) ? $args['import'] : null,
			'uses'    => isset( $args['uses'] ) ? array_values( (array) $args['uses'] ) : array(),
		);
		if ( did_action( 'init' ) >= 1 && ! doing_action( 'init' ) ) {
			self::run_imports(); // Registered late (activation request): import straight away.
		}
	}

	/**
	 * Pull each plugin's existing data into the shared profile, once per plugin version. Never overwrites.
	 */
	public static function run_imports() {
		$meta    = get_option( self::META, array() );
		$meta    = is_array( $meta ) ? $meta : array();
		$done    = isset( $meta['imports'] ) && is_array( $meta['imports'] ) ? $meta['imports'] : array();
		$changed = false;
		$patch   = array();
		$have    = self::all();
		$fields  = self::fields();

		foreach ( self::$plugins as $slug => $p ) {
			if ( isset( $done[ $slug ] ) && $done[ $slug ] === $p['version'] ) {
				continue;
			}
			if ( is_callable( $p['import'] ) ) {
				$found = call_user_func( $p['import'] );
				if ( is_array( $found ) ) {
					foreach ( $found as $k => $v ) {
						if ( isset( $fields[ $k ] ) && '' === (string) ( $have[ $k ] ?? '' ) && ! isset( $patch[ $k ] ) ) {
							$clean = self::clean( $k, $v );
							if ( '' !== $clean ) {
								$patch[ $k ] = $clean;
							}
						}
					}
				}
			}
			$done[ $slug ] = $p['version'];
			$changed       = true;
		}

		if ( $changed && empty( $meta['seeded'] ) ) {
			// After plugins have had their say, fill what WordPress itself already knows.
			$seed = array(
				'business_name' => get_bloginfo( 'name' ),
				'email'         => get_option( 'admin_email' ),
				'country'       => 'GB',
			);
			$logo = get_theme_mod( 'custom_logo' );
			if ( $logo ) {
				$seed['logo'] = (string) wp_get_attachment_image_url( $logo, 'full' );
			}
			foreach ( $seed as $k => $v ) {
				if ( '' === (string) ( $have[ $k ] ?? '' ) && ! isset( $patch[ $k ] ) && '' !== self::clean( $k, $v ) ) {
					$patch[ $k ] = self::clean( $k, $v );
				}
			}
			$meta['seeded'] = 1;
		}

		if ( $patch ) {
			self::set( $patch );
		}
		if ( $changed ) {
			$meta['imports'] = $done;
			update_option( self::META, $meta, false );
		}
	}

	/* ----------------------------------------------------------------------------------------- data */

	public static function all() {
		if ( null === self::$values ) {
			$saved        = get_option( self::OPTION, array() );
			self::$values = is_array( $saved ) ? $saved : array();
		}
		return self::$values;
	}

	public static function get( $key, $default = '' ) {
		$all = self::all();
		return isset( $all[ $key ] ) && '' !== $all[ $key ] ? $all[ $key ] : $default;
	}

	/** Newline-separated field as an array. */
	public static function lines( $key ) {
		return array_values( array_filter( array_map( 'trim', preg_split( '/\r\n|\r|\n/', (string) self::get( $key ) ) ) ) );
	}

	/** Merge a partial update. Unknown keys are ignored. */
	public static function set( array $patch ) {
		$fields = self::fields();
		$cur    = self::all();
		$out    = $cur;
		foreach ( $patch as $k => $v ) {
			if ( isset( $fields[ $k ] ) ) {
				$out[ $k ] = self::clean( $k, $v );
			}
		}
		if ( $out !== $cur ) {
			update_option( self::OPTION, $out, true );
			self::flush();
			do_action( 'sentrixa_profile_updated', $out, $cur );
		}
	}

	private static function clean( $key, $v ) {
		$f    = self::fields();
		$type = isset( $f[ $key ] ) ? $f[ $key ]['type'] : 'text';
		$v    = is_scalar( $v ) ? (string) $v : '';
		switch ( $type ) {
			case 'gsc':
				$v = trim( $v );
				return 0 === strpos( $v, 'sc-domain:' ) ? 'sc-domain:' . preg_replace( '/[^a-z0-9.\-]/i', '', substr( $v, 10 ) ) : esc_url_raw( $v );
			case 'url':
			case 'image':
				return esc_url_raw( trim( $v ) );
			case 'email':
				return sanitize_email( $v );
			case 'lines':
				return implode( "\n", array_filter( array_map( 'sanitize_text_field', preg_split( '/\r\n|\r|\n/', $v ) ) ) );
			case 'textarea':
				return sanitize_textarea_field( $v );
			case 'select':
				$opts = isset( $f[ $key ]['options'] ) ? array_keys( (array) $f[ $key ]['options'] ) : array();
				return in_array( $v, $opts, true ) ? $v : '';
			default:
				return sanitize_text_field( $v );
		}
	}

	/** Which registered plugins say they use a field. */
	private static function used_by( $key ) {
		$out = array();
		foreach ( self::$plugins as $slug => $p ) {
			if ( in_array( $key, $p['uses'], true ) ) {
				$out[] = ucwords( str_replace( array( 'sentrixa-', '-' ), array( '', ' ' ), $slug ) );
			}
		}
		return $out;
	}

	/* ----------------------------------------------------------------------------------------- admin page */

	public static function menu() {
		add_options_page( __( 'Sentrixa site profile', 'sentrixa-connector-for-my-music-staff' ), __( 'Sentrixa site', 'sentrixa-connector-for-my-music-staff' ), 'manage_options', self::SLUG, array( __CLASS__, 'render' ) );
	}

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$fields = self::fields();
		$vals   = self::all();
		$groups = self::groups();
		foreach ( $fields as $def ) {
			if ( ! isset( $groups[ $def['group'] ] ) ) {
				$groups[ $def['group'] ] = array( ucfirst( $def['group'] ), '' );
			}
		}
		echo '<div class="wrap"><h1>' . esc_html__( 'Sentrixa site profile', 'sentrixa-connector-for-my-music-staff' ) . '</h1>';
		echo '<p>' . esc_html__( 'Enter your details once. Every Sentrixa plugin on this site reads them from here, so you never type the same thing twice.', 'sentrixa-connector-for-my-music-staff' ) . '</p>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display flag only.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Saved.', 'sentrixa-connector-for-my-music-staff' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="sentrixa_profile_save">';
		wp_nonce_field( 'sentrixa_profile_save' );
		foreach ( $groups as $gk => $g ) {
			$rows = array_filter( $fields, function ( $d ) use ( $gk ) {
				return $d['group'] === $gk;
			} );
			if ( ! $rows ) {
				continue;
			}
			echo '<h2>' . esc_html( $g[0] ) . '</h2>';
			if ( $g[1] ) {
				echo '<p class="description">' . esc_html( $g[1] ) . '</p>';
			}
			echo '<table class="form-table" role="presentation">';
			foreach ( $rows as $k => $d ) {
				$v   = isset( $vals[ $k ] ) ? (string) $vals[ $k ] : '';
				$id  = 'sxp_' . $k;
				$nm  = 'sxp[' . $k . ']';
				$use = self::used_by( $k );
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $d['label'] ) . '</label></th><td>';
				if ( 'textarea' === $d['type'] || 'lines' === $d['type'] ) {
					echo '<textarea class="large-text" rows="' . ( 'lines' === $d['type'] ? 4 : 3 ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $nm ) . '">' . esc_textarea( $v ) . '</textarea>';
				} elseif ( 'select' === $d['type'] ) {
					echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $nm ) . '"><option value=""></option>';
					foreach ( (array) $d['options'] as $ov => $ol ) {
						echo '<option value="' . esc_attr( $ov ) . '"' . selected( $v, $ov, false ) . '>' . esc_html( $ol ) . '</option>';
					}
					echo '</select>';
				} else {
					$it = in_array( $d['type'], array( 'url', 'email', 'tel' ), true ) ? $d['type'] : ( 'image' === $d['type'] ? 'url' : 'text' );
					echo '<input class="regular-text" type="' . esc_attr( $it ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $nm ) . '" value="' . esc_attr( $v ) . '">';
				}
				if ( ! empty( $d['help'] ) ) {
					echo '<p class="description">' . esc_html( $d['help'] ) . '</p>';
				}
				if ( $use ) {
					/* translators: %s: list of plugin names. */
					echo '<p class="description">' . esc_html( sprintf( __( 'Used by: %s', 'sentrixa-connector-for-my-music-staff' ), implode( ', ', $use ) ) ) . '</p>';
				}
				echo '</td></tr>';
			}
			echo '</table>';
		}
		submit_button();
		echo '</form></div>';
	}

	public static function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'sentrixa-connector-for-my-music-staff' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'sentrixa_profile_save' );
		$in = isset( $_POST['sxp'] ) && is_array( $_POST['sxp'] ) ? wp_unslash( $_POST['sxp'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- cleaned per field in set().
		self::set( $in );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SLUG, 'saved' => 1 ), admin_url( 'options-general.php' ) ) );
		exit;
	}

	/* ----------------------------------------------------------------------------------------- REST (admins) */

	public static function rest() {
		register_rest_route( 'sentrixa/v1', '/profile', array(
			array(
				'methods'             => 'GET',
				'permission_callback' => array( __CLASS__, 'can' ),
				'callback'            => array( __CLASS__, 'rest_get' ),
			),
			array(
				'methods'             => 'POST',
				'permission_callback' => array( __CLASS__, 'can' ),
				'callback'            => array( __CLASS__, 'rest_set' ),
			),
		) );
	}

	public static function can() {
		return current_user_can( 'manage_options' );
	}

	public static function rest_get() {
		return array(
			'version' => SENTRIXA_PROFILE_VERSION,
			'values'  => self::all(),
			'fields'  => self::fields(),
			'plugins' => array_map( function ( $p ) {
				return array( 'version' => $p['version'], 'uses' => $p['uses'] );
			}, self::$plugins ),
		);
	}

	public static function rest_set( $req ) {
		$body = $req->get_json_params();
		self::set( is_array( $body ) ? $body : array() );
		return self::rest_get();
	}
}

/* ---------------------------------------------------------------------------------------------------------------
 * Public helpers (the API other plugins use).
 * ------------------------------------------------------------------------------------------------------------ */

function sentrixa_profile_get( $key, $default = '' ) {
	return Sentrixa_Profile::get( $key, $default );
}

function sentrixa_profile_lines( $key ) {
	return Sentrixa_Profile::lines( $key );
}

function sentrixa_profile_all() {
	return Sentrixa_Profile::all();
}

function sentrixa_profile_set( array $patch ) {
	Sentrixa_Profile::set( $patch );
}

/**
 * Apply shared values over a plugin's own settings array.
 *
 * @param array $settings Plugin settings.
 * @param array $map      local_key => shared_key.
 */
function sentrixa_profile_overlay( array $settings, array $map ) {
	foreach ( $map as $local => $shared ) {
		$v = Sentrixa_Profile::get( $shared );
		if ( '' !== $v ) {
			$settings[ $local ] = $v;
		}
	}
	return $settings;
}

/**
 * Write a plugin's submitted/current settings into the shared profile.
 *
 * @param array $settings Plugin settings (only keys present are pushed).
 * @param array $map      local_key => shared_key.
 */
function sentrixa_profile_push( array $settings, array $map ) {
	$patch = array();
	foreach ( $map as $local => $shared ) {
		if ( array_key_exists( $local, $settings ) ) {
			$patch[ $shared ] = $settings[ $local ];
		}
	}
	Sentrixa_Profile::set( $patch );
}

/**
 * Build an import callback from a plugin option + map (the common case).
 *
 * @param string $option Option name holding an array of settings.
 * @param array  $map    local_key => shared_key.
 */
function sentrixa_profile_import_from_option( $option, array $map ) {
	$saved = get_option( $option, array() );
	$out   = array();
	if ( is_array( $saved ) ) {
		foreach ( $map as $local => $shared ) {
			if ( isset( $saved[ $local ] ) && is_scalar( $saved[ $local ] ) && '' !== (string) $saved[ $local ] ) {
				$out[ $shared ] = $saved[ $local ];
			}
		}
	}
	return $out;
}

Sentrixa_Profile::init();

} // End of the one-copy-only block.
