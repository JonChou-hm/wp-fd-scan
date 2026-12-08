<?php
/**
 * Settings storage and defaults.
 *
 * All settings live in one option, `ariseo_settings`. Per post type and
 * per taxonomy settings use dynamic keys (pt_post_title, tax_category_noindex…)
 * whose defaults are worked out here, so a new post type works with no setup.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Options helper.
 */
class AriSEO_Options {

	const OPTION = 'ariseo_settings';

	/**
	 * Cached settings.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Static defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// General.
			'separator'           => '-',
			'home_title'          => '%sitename% %sep% %tagline%',
			'home_desc'           => '%tagline%',
			'kg_type'             => 'organization',
			'org_name'            => '',
			'org_logo_id'         => 0,
			'person_user_id'      => 0,
			'local_enabled'       => 0,
			'local_type'          => 'LocalBusiness',
			'local_street'        => '',
			'local_city'          => '',
			'local_region'        => '',
			'local_postcode'      => '',
			'local_country'       => '',
			'local_phone'         => '',
			'local_email'         => '',
			'local_price'         => '',
			'local_hours'         => '',
			'local_lat'           => '',
			'local_lng'           => '',
			'shop_return_category' => '',
			'shop_return_days'     => 30,
			'shop_return_fees'     => 'free',
			'shop_return_fee'      => '',
			'shop_return_method'   => 'mail',
			'shop_return_refund'   => 'full',
			'shop_return_country'  => '',
			'shop_return_page'     => 0,
			'social_profiles'     => '',
			'twitter_site'        => '',
			'default_og_image_id' => 0,
			'og_enabled'          => 1,
			'twitter_enabled'     => 1,
			'schema_enabled'      => 1,
			'verify_google'       => '',
			'verify_bing'         => '',
			'verify_yandex'       => '',
			'verify_pinterest'    => '',
			'verify_baidu'        => '',
			// Archives and special pages.
			'author_title'        => '%author% %page% %sep% %sitename%',
			'author_desc'         => '%author_bio%',
			'author_noindex'      => 0,
			'author_disable'      => 0,
			'author_sitemap'      => 1,
			'date_title'          => '%date% %page% %sep% %sitename%',
			'date_noindex'        => 1,
			'date_disable'        => 0,
			'search_title'        => '%search_title% %page% %sep% %sitename%',
			'notfound_title'      => '%notfound_title% %sep% %sitename%',
			'attachment_redirect' => 1,
			// Sitemaps.
			'sitemap_enabled'     => 1,
			'sitemap_images'      => 1,
			'sitemap_per_page'    => 1000,
			'sitemap_exclude_ids' => '',
			// Breadcrumbs.
			'bc_enabled'          => 1,
			'bc_sep'              => '›',
			'bc_home'             => '',
			'bc_show_home'        => 1,
			'bc_show_current'     => 1,
			'bc_show_blog'        => 1,
			'bc_prefix'           => '',
			// Tools.
			'robots_extra'        => '',
			'strip_category_base' => 0,
			'abilities_enabled'   => 0,
			'headless_enabled'    => 0,
			'ai_training'         => 1,
			'ai_answers'          => 1,
			'ai_signals'          => 0,
			'query_protection'    => 1,
			'search_spam'         => 1,
			'llms_enabled'        => 0,
			'llms_intro'          => '',
			'indexnow_enabled'    => 0,
			'indexnow_key'        => '',
			'roles_seo'           => 'all',
			'roles_bulk'          => 'editor',
			'redirects_enabled'   => 1,
			'auto_redirect'       => 1,
			'log_404'             => 0,
			'log_404_days'        => 30,
			'img_alt_library'     => 1,
			'img_alt_template'    => '',
			'analysis_enabled'    => 1,
			'primary_term'        => 1,
			'delete_on_uninstall' => 0,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
		}
		return self::$cache;
	}

	/**
	 * True while saved() reads the option, so filters that translate settings for
	 * visitors (AriSEO_Multilingual::translate_settings) leave the stored text alone.
	 *
	 * @var bool
	 */
	public static $raw = false;

	/**
	 * Raw saved settings (no defaults, never translated): the base for every save.
	 *
	 * @return array
	 */
	public static function saved() {
		self::$raw = true;
		$saved     = get_option( self::OPTION, array() );
		self::$raw = false;
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Get one setting. Falls back to the dynamic default for pt_/tax_/ptarchive_ keys.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Fallback when nothing is known.
	 * @return mixed
	 */
	public static function get( $key, $fallback = null ) {
		$all = self::all();
		if ( array_key_exists( $key, $all ) ) {
			return $all[ $key ];
		}
		$dynamic = self::dynamic_default( $key );
		return null !== $dynamic ? $dynamic : $fallback;
	}

	/**
	 * Forget cached settings (after a save).
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Update a set of keys.
	 *
	 * @param array $values Key => value.
	 */
	public static function update( array $values ) {
		$saved = array_merge( self::saved(), $values );
		update_option( self::OPTION, $saved );
		self::flush();
	}

	/**
	 * Default for a dynamic key.
	 *
	 * @param string $key Key.
	 * @return mixed|null
	 */
	public static function dynamic_default( $key ) {
		if ( preg_match( '/^pt_(.+)_(title|desc|noindex|sitemap|schema|box)$/', $key, $m ) ) {
			$type = $m[1];
			switch ( $m[2] ) {
				case 'title':
					return '%title% %page% %sep% %sitename%';
				case 'desc':
					return '%excerpt%';
				case 'noindex':
					return 'attachment' === $type ? 1 : 0;
				case 'sitemap':
					return 'attachment' === $type ? 0 : 1;
				case 'schema':
					if ( 'post' === $type ) {
						return 'BlogPosting';
					}
					// A product page is not an article; WooCommerce describes the product itself.
					if ( 'page' === $type || 'attachment' === $type || 'product' === $type ) {
						return 'WebPage';
					}
					return 'Article';
				case 'box':
					return 1;
			}
		}
		if ( preg_match( '/^tax_(.+)_(title|desc|noindex|sitemap)$/', $key, $m ) ) {
			switch ( $m[2] ) {
				case 'title':
					return '%term% %page% %sep% %sitename%';
				case 'desc':
					return '%term_description%';
				case 'noindex':
					return 'post_format' === $m[1] ? 1 : 0;
				case 'sitemap':
					return 'post_format' === $m[1] ? 0 : 1;
			}
		}
		if ( preg_match( '/^ptarchive_(.+)_(title|desc|noindex)$/', $key, $m ) ) {
			switch ( $m[2] ) {
				case 'title':
					return '%pt_plural% %page% %sep% %sitename%';
				case 'desc':
					return '';
				case 'noindex':
					return 0;
			}
		}
		return null;
	}

	/**
	 * Public post types AriSEO manages.
	 *
	 * @return WP_Post_Type[]
	 */
	public static function post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['wp_block'], $types['wp_template'], $types['wp_template_part'], $types['wp_navigation'] );
		/**
		 * Filter the post types AriSEO manages.
		 *
		 * @param WP_Post_Type[] $types Post type objects keyed by name.
		 */
		return apply_filters( 'ariseo_post_types', $types );
	}

	/**
	 * Public taxonomies AriSEO manages.
	 *
	 * @return WP_Taxonomy[]
	 */
	public static function taxonomies() {
		$taxes = get_taxonomies( array( 'public' => true ), 'objects' );
		/**
		 * Filter the taxonomies AriSEO manages.
		 *
		 * @param WP_Taxonomy[] $taxes Taxonomy objects keyed by name.
		 */
		return apply_filters( 'ariseo_taxonomies', $taxes );
	}

	/**
	 * Separator character.
	 *
	 * @return string
	 */
	public static function separator() {
		return (string) self::get( 'separator', '-' );
	}

	/**
	 * Allowed separators.
	 *
	 * @return string[]
	 */
	public static function separators() {
		return array( '-', '–', '—', '|', '·', '•', '»', '›', '/', '~', ':' );
	}

	/**
	 * Schema types offered for posts.
	 *
	 * @return array
	 */
	public static function schema_types() {
		return array(
			'Article'     => __( 'Article', 'ariseo' ),
			'BlogPosting' => __( 'Blog post', 'ariseo' ),
			'NewsArticle' => __( 'News article', 'ariseo' ),
			'WebPage'     => __( 'Web page', 'ariseo' ),
			'AboutPage'   => __( 'About page', 'ariseo' ),
			'ContactPage' => __( 'Contact page', 'ariseo' ),
			'Event'       => __( 'Event', 'ariseo' ),
			'JobPosting'  => __( 'Job posting', 'ariseo' ),
			'Product'     => __( 'Product', 'ariseo' ),
			'Recipe'      => __( 'Recipe', 'ariseo' ),
			'none'        => __( 'None', 'ariseo' ),
		);
	}

	/**
	 * Local business types.
	 *
	 * @return array
	 */
	public static function local_types() {
		return array(
			'LocalBusiness'          => __( 'Local business (general)', 'ariseo' ),
			'Dentist'                => __( 'Dentist', 'ariseo' ),
			'MedicalClinic'          => __( 'Medical clinic', 'ariseo' ),
			'Physician'              => __( 'Doctor', 'ariseo' ),
			'Optician'               => __( 'Optician', 'ariseo' ),
			'BeautySalon'            => __( 'Beauty salon', 'ariseo' ),
			'HairSalon'              => __( 'Hair salon', 'ariseo' ),
			'DaySpa'                 => __( 'Spa', 'ariseo' ),
			'HealthClub'             => __( 'Gym or health club', 'ariseo' ),
			'Restaurant'             => __( 'Restaurant', 'ariseo' ),
			'CafeOrCoffeeShop'       => __( 'Café', 'ariseo' ),
			'Bakery'                 => __( 'Bakery', 'ariseo' ),
			'BarOrPub'               => __( 'Bar or pub', 'ariseo' ),
			'Store'                  => __( 'Shop', 'ariseo' ),
			'Hotel'                  => __( 'Hotel', 'ariseo' ),
			'LegalService'           => __( 'Legal service', 'ariseo' ),
			'Attorney'               => __( 'Lawyer', 'ariseo' ),
			'AccountingService'      => __( 'Accountant', 'ariseo' ),
			'FinancialService'       => __( 'Financial service', 'ariseo' ),
			'RealEstateAgent'        => __( 'Real estate agent', 'ariseo' ),
			'AutoRepair'             => __( 'Car repair', 'ariseo' ),
			'Electrician'            => __( 'Electrician', 'ariseo' ),
			'Plumber'                => __( 'Plumber', 'ariseo' ),
			'HomeAndConstructionBusiness' => __( 'Builder or tradesperson', 'ariseo' ),
			'ProfessionalService'    => __( 'Professional service', 'ariseo' ),
			'ChildCare'              => __( 'Childcare', 'ariseo' ),
		);
	}
}
