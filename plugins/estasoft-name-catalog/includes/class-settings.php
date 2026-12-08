<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The settings screen for everything that used to be either hardcoded
 * or bundled together without a way to turn pieces off individually.
 * Everything is stored as one option array and read through
 * WPNED_Settings::get(), which always falls back to the
 * original hardcoded default if a setting is missing - so upgrading
 * from an older version never breaks anything, and a value only ever
 * differs from the original behavior if a site owner deliberately
 * changed it.
 */
class WPNED_Settings {

	private static $instance = null;

	const OPTION_KEY        = 'wpned_settings';
	const CLEAR_CACHE_ACTION = 'wpned_clear_caches';
	const RESET_ACTION       = 'wpned_reset_settings';
	const MAINTENANCE_NONCE  = 'wpned_maintenance_nonce';
	// Keep in sync with WPNED_Shortcodes::MAX_COLUMNS (a test asserts they match).
	const MAX_COLUMNS        = 6;

	/** Every share button this plugin knows how to render, and its label. */
	const SHARE_BUTTON_OPTIONS = array(
		'x'         => 'X (Twitter)',
		'facebook'  => 'Facebook',
		'whatsapp'  => 'WhatsApp',
		'pinterest' => 'Pinterest',
		'telegram'  => 'Telegram',
		'copy_link' => 'Copy Link',
	);

	/** Hardcoded fallbacks - the same values/behavior this plugin
	 *  always used before each of these became configurable. */
	const DEFAULTS = array(
		'results_per_page'    => 20,
		'default_orderby'     => 'title',
		'default_columns'     => 3,
		'alias_gender'       => '',
		'alias_origin'       => '',
		'alias_root'         => '',
		'import_batch_size'  => 200,
		'alphabet'           => 'latin',
		'list_layout'        => 'grid',
		'card_style'          => 'simple',
		'container_width'     => 0, // 0 = match the theme's own wide width
		'use_block_layout'    => true,
		'seo_meta_enabled'    => true,
		'seo_schema_names_enabled'       => true,
		'seo_schema_breadcrumbs_enabled' => true,
		'seo_title_template'  => '{name} - Meaning, Origin & Popularity',
		'seo_social_enabled'  => true,
		'seo_redirect_on_merge_enabled'  => true,
		'seo_redirect_on_delete_enabled' => true,
		'seo_google_verify'   => '',
		'seo_bing_verify'      => '',
		'seo_category_title_template'       => '',
		'seo_category_description_template' => '',
		'seo_browse_title_template'         => '',
		'seo_browse_description_template'   => '',
		'seo_noindex_thin_enabled'   => false,
		'seo_noindex_thin_threshold' => 2,
		'og_default_image'    => '',
		'share_buttons'       => array( 'x', 'facebook', 'whatsapp', 'copy_link' ),
		'accent_color'        => '#00bcd4',
		'heading_color'       => '#292929',
		'namelist_label_add'    => 'Add to my Namelist',
		'namelist_label_added'  => 'Added to my Namelist',
		'view_tracking_enabled' => true,
		'favorites_cap'         => 300,
	);

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		self::maybe_migrate_schema_setting();
		add_action( 'admin_menu', array( $this, 'add_settings_page' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_' . self::CLEAR_CACHE_ACTION, array( $this, 'handle_clear_caches' ) );
		add_action( 'admin_post_' . self::RESET_ACTION, array( $this, 'handle_reset' ) );
	}

	/**
	 * Reads one setting, falling back to this plugin's original
	 * hardcoded default if it isn't set yet (e.g. right after
	 * upgrading from a version that had no settings screen).
	 *
	 * @param string $key
	 * @param mixed  $fallback Optional explicit fallback, overriding DEFAULTS.
	 * @return mixed
	 */
	/**
	 * One-time upgrade: versions before this one stored a single
	 * "seo_schema_enabled" switch covering both name-page schema and
	 * breadcrumb schema together. Splitting it into two settings must
	 * not silently re-enable either one for a site that had turned the
	 * old switch off - so the old value is copied into both new keys,
	 * once, the first time this runs after upgrading.
	 */
	public static function maybe_migrate_schema_setting() {
		$options = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $options ) || ! array_key_exists( 'seo_schema_enabled', $options ) ) {
			return;
		}

		if ( ! array_key_exists( 'seo_schema_names_enabled', $options ) ) {
			$options['seo_schema_names_enabled'] = (bool) $options['seo_schema_enabled'];
		}
		if ( ! array_key_exists( 'seo_schema_breadcrumbs_enabled', $options ) ) {
			$options['seo_schema_breadcrumbs_enabled'] = (bool) $options['seo_schema_enabled'];
		}
		unset( $options['seo_schema_enabled'] );

		update_option( self::OPTION_KEY, $options, false );
	}

	public static function get( $key, $fallback = null ) {
		$options = get_option( self::OPTION_KEY, array() );
		if ( isset( $options[ $key ] ) && '' !== $options[ $key ] ) {
			return $options[ $key ];
		}
		if ( null !== $fallback ) {
			return $fallback;
		}
		return self::DEFAULTS[ $key ] ?? null;
	}

	/**
	 * Renders a name's SEO title from the configurable template,
	 * substituting whichever placeholders are present. Missing data
	 * (e.g. no meaning set) simply renders as an empty string in that
	 * spot rather than erroring, since a template is free-form text a
	 * site owner wrote themselves.
	 *
	 * @param array $replacements e.g. array('name'=>'Welat','meaning'=>'Country', ...).
	 * @return string
	 */
	public static function render_title_template( array $replacements ) {
		return self::render_template( self::get( 'seo_title_template' ), $replacements );
	}

	/**
	 * Substitutes {placeholder} tokens in any template string. Missing data
	 * simply renders as an empty string in that spot rather than erroring,
	 * since a template is free-form text a site owner wrote themselves.
	 *
	 * @param string $template
	 * @param array  $replacements e.g. array('term'=>'Boy','count'=>42).
	 * @return string
	 */
	public static function render_template( $template, array $replacements ) {
		$search  = array();
		$replace = array();
		foreach ( $replacements as $key => $value ) {
			$search[]  = '{' . $key . '}';
			$replace[] = (string) $value;
		}

		return str_replace( $search, $replace, (string) $template );
	}

	public function add_settings_page() {
		add_submenu_page(
			'edit.php?post_type=wpned_name',
			__( 'Estasoft Name Catalog Settings', 'estasoft-name-catalog' ),
			__( 'Settings', 'estasoft-name-catalog' ),
			'manage_options',
			'wpned-settings',
			array( $this, 'render_settings_page' )
		);
	}

	public function register_settings() {
		register_setting(
			'wpned_settings_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::DEFAULTS,
			)
		);

		add_settings_section( 'wpned_section_display', __( 'Display defaults', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'results_per_page', __( 'Results per page', 'estasoft-name-catalog' ), array( $this, 'render_results_per_page_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'default_orderby', __( 'Default sort order', 'estasoft-name-catalog' ), array( $this, 'render_default_orderby_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'default_columns', __( 'Default grid columns', 'estasoft-name-catalog' ), array( $this, 'render_default_columns_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'alphabet', __( 'A-Z bar alphabet', 'estasoft-name-catalog' ), array( $this, 'render_alphabet_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'list_layout', __( 'Name list layout', 'estasoft-name-catalog' ), array( $this, 'render_list_layout_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'card_style', __( 'Name cards', 'estasoft-name-catalog' ), array( $this, 'render_card_style_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'container_width', __( 'Maximum content width', 'estasoft-name-catalog' ), array( $this, 'render_container_width_field' ), 'wpned-settings', 'wpned_section_display' );
		add_settings_field( 'use_block_layout', __( 'Theme header & footer', 'estasoft-name-catalog' ), array( $this, 'render_block_layout_field' ), 'wpned-settings', 'wpned_section_display' );

		add_settings_section( 'wpned_section_import', __( 'Import', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'alias_gender', __( 'Gender aliases', 'estasoft-name-catalog' ), array( $this, 'render_alias_gender_field' ), 'wpned-settings', 'wpned_section_import' );
		add_settings_field( 'alias_origin', __( 'Origin aliases', 'estasoft-name-catalog' ), array( $this, 'render_alias_origin_field' ), 'wpned-settings', 'wpned_section_import' );
		add_settings_field( 'alias_root', __( 'Root aliases', 'estasoft-name-catalog' ), array( $this, 'render_alias_root_field' ), 'wpned-settings', 'wpned_section_import' );
		add_settings_field( 'import_batch_size', __( 'Batch size', 'estasoft-name-catalog' ), array( $this, 'render_import_batch_size_field' ), 'wpned-settings', 'wpned_section_import' );

		add_settings_section( 'wpned_section_seo', __( 'SEO', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'seo_meta_enabled', __( 'Auto meta title & description', 'estasoft-name-catalog' ), array( $this, 'render_seo_meta_enabled_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_title_template', __( 'Title template', 'estasoft-name-catalog' ), array( $this, 'render_seo_title_template_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_social_enabled', __( 'Social sharing previews', 'estasoft-name-catalog' ), array( $this, 'render_seo_social_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'og_default_image', __( 'Default share image', 'estasoft-name-catalog' ), array( $this, 'render_og_default_image_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_schema_names_enabled', __( 'Structured data - name pages', 'estasoft-name-catalog' ), array( $this, 'render_seo_schema_names_enabled_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_schema_breadcrumbs_enabled', __( 'Structured data - breadcrumbs', 'estasoft-name-catalog' ), array( $this, 'render_seo_schema_breadcrumbs_enabled_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_redirects', __( 'Redirects', 'estasoft-name-catalog' ), array( $this, 'render_seo_redirects_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_google_verify', __( 'Google Search Console', 'estasoft-name-catalog' ), array( $this, 'render_seo_google_verify_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_bing_verify', __( 'Bing Webmaster Tools', 'estasoft-name-catalog' ), array( $this, 'render_seo_bing_verify_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_category_templates', __( 'Category page title & description', 'estasoft-name-catalog' ), array( $this, 'render_seo_category_templates_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_browse_templates', __( 'Browse page title & description', 'estasoft-name-catalog' ), array( $this, 'render_seo_browse_templates_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_noindex_thin', __( 'Hide thin pages from search engines', 'estasoft-name-catalog' ), array( $this, 'render_seo_noindex_thin_field' ), 'wpned-settings', 'wpned_section_seo' );
		add_settings_field( 'seo_preview', __( 'Live preview', 'estasoft-name-catalog' ), array( $this, 'render_seo_preview_field' ), 'wpned-settings', 'wpned_section_seo' );

		add_settings_section( 'wpned_section_share', __( 'Social sharing', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'share_buttons', __( 'Share buttons to show', 'estasoft-name-catalog' ), array( $this, 'render_share_buttons_field' ), 'wpned-settings', 'wpned_section_share' );

		add_settings_section( 'wpned_section_branding', __( 'Branding', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'accent_color', __( 'Primary accent color', 'estasoft-name-catalog' ), array( $this, 'render_accent_color_field' ), 'wpned-settings', 'wpned_section_branding' );
		add_settings_field( 'heading_color', __( 'Heading / text color', 'estasoft-name-catalog' ), array( $this, 'render_heading_color_field' ), 'wpned-settings', 'wpned_section_branding' );
		add_settings_field( 'namelist_labels', __( '"Add to Namelist" button text', 'estasoft-name-catalog' ), array( $this, 'render_namelist_labels_field' ), 'wpned-settings', 'wpned_section_branding' );

		add_settings_section( 'wpned_section_privacy', __( 'Privacy & data', 'estasoft-name-catalog' ), '__return_false', 'wpned-settings' );
		add_settings_field( 'view_tracking_enabled', __( 'Track name page views', 'estasoft-name-catalog' ), array( $this, 'render_view_tracking_field' ), 'wpned-settings', 'wpned_section_privacy' );
		add_settings_field( 'favorites_cap', __( 'Max saved names per visitor', 'estasoft-name-catalog' ), array( $this, 'render_favorites_cap_field' ), 'wpned-settings', 'wpned_section_privacy' );
	}

	/**
	 * @param array $input Raw POSTed settings.
	 * @return array Sanitized, always containing every known key.
	 */
	public function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();

		$results_per_page = isset( $input['results_per_page'] ) ? absint( $input['results_per_page'] ) : self::DEFAULTS['results_per_page'];
		$results_per_page = max( 5, min( 100, $results_per_page ) );

		$default_orderby = isset( $input['default_orderby'] ) ? sanitize_key( $input['default_orderby'] ) : self::DEFAULTS['default_orderby'];
		if ( ! in_array( $default_orderby, array( 'title', 'popularity' ), true ) ) {
			$default_orderby = self::DEFAULTS['default_orderby'];
		}

		$default_columns = isset( $input['default_columns'] ) ? absint( $input['default_columns'] ) : self::DEFAULTS['default_columns'];
		$default_columns = max( 1, min( self::MAX_COLUMNS, $default_columns ) );

		$aliases = array();
		foreach ( array( 'alias_gender', 'alias_origin', 'alias_root' ) as $alias_key ) {
			$text = isset( $input[ $alias_key ] ) ? sanitize_textarea_field( $input[ $alias_key ] ) : '';
			$aliases[ $alias_key ] = wpned_safe_substr( $text, 0, 20000 );
		}

		// Matches the hard floor/ceiling ajax_batch() itself enforces server-side regardless of this
		// setting - so a stray value here can never make a real import run outside those bounds.
		$import_batch_size = isset( $input['import_batch_size'] ) ? absint( $input['import_batch_size'] ) : self::DEFAULTS['import_batch_size'];
		$import_batch_size = max( 10, min( 1000, $import_batch_size ) );

		$alphabet    = ( isset( $input['alphabet'] ) && in_array( $input['alphabet'], array( 'latin', 'kurdish_latin', 'sorani' ), true ) ) ? $input['alphabet'] : 'latin';
		$list_layout = ( isset( $input['list_layout'] ) && 'list' === $input['list_layout'] ) ? 'list' : 'grid';
		$card_style  = ( isset( $input['card_style'] ) && 'detailed' === $input['card_style'] ) ? 'detailed' : 'simple';

		// 0 means "match the theme"; anything else is a pixel width kept
		// within a sane range so a typo can't make pages unusably narrow/wide.
		$container_width = isset( $input['container_width'] ) ? absint( $input['container_width'] ) : 0;
		if ( $container_width > 0 ) {
			$container_width = max( 720, min( 1920, $container_width ) );
		}
		$use_block_layout = ! empty( $input['use_block_layout'] );

		// Checkboxes: an unchecked box is simply absent from $input, so
		// "not present" genuinely means false/off here - it does NOT
		// fall back to the default, since this method only ever runs
		// when the settings form itself was actually submitted.
		$seo_meta_enabled   = ! empty( $input['seo_meta_enabled'] );
		$seo_schema_names_enabled       = ! empty( $input['seo_schema_names_enabled'] );
		$seo_schema_breadcrumbs_enabled = ! empty( $input['seo_schema_breadcrumbs_enabled'] );
		$seo_social_enabled = ! empty( $input['seo_social_enabled'] );
		$seo_redirect_on_merge_enabled  = ! empty( $input['seo_redirect_on_merge_enabled'] );
		$seo_redirect_on_delete_enabled = ! empty( $input['seo_redirect_on_delete_enabled'] );

		$seo_noindex_thin_enabled   = ! empty( $input['seo_noindex_thin_enabled'] );
		$seo_noindex_thin_threshold = isset( $input['seo_noindex_thin_threshold'] ) ? absint( $input['seo_noindex_thin_threshold'] ) : self::DEFAULTS['seo_noindex_thin_threshold'];
		$seo_noindex_thin_threshold = max( 1, min( 20, $seo_noindex_thin_threshold ) );

		$seo_google_verify = isset( $input['seo_google_verify'] ) ? self::sanitize_verification_code( $input['seo_google_verify'] ) : '';
		$seo_bing_verify   = isset( $input['seo_bing_verify'] ) ? self::sanitize_verification_code( $input['seo_bing_verify'] ) : '';

		// Unlike seo_title_template above, these are allowed to be empty - empty means "use the built-in
		// wording", so a site owner can clear the box to go back to it rather than needing to retype it.
		$archive_templates = array();
		foreach ( array(
			'seo_category_title_template'       => 150,
			'seo_category_description_template' => 300,
			'seo_browse_title_template'         => 150,
			'seo_browse_description_template'   => 300,
		) as $key => $max ) {
			$value = isset( $input[ $key ] ) ? sanitize_text_field( $input[ $key ] ) : '';
			$archive_templates[ $key ] = wpned_safe_substr( $value, 0, $max );
		}

		// A plain http(s) address only; anything else is dropped rather than stored.
		$og_default_image = isset( $input['og_default_image'] ) ? esc_url_raw( trim( $input['og_default_image'] ) ) : '';
		if ( ! preg_match( '#^https?://#i', $og_default_image ) ) {
			$og_default_image = '';
		}
		$view_tracking_enabled = ! empty( $input['view_tracking_enabled'] );

		$seo_title_template = isset( $input['seo_title_template'] ) ? sanitize_text_field( $input['seo_title_template'] ) : self::DEFAULTS['seo_title_template'];
		$seo_title_template = wpned_safe_substr( $seo_title_template, 0, 150 );
		if ( '' === trim( $seo_title_template ) ) {
			$seo_title_template = self::DEFAULTS['seo_title_template'];
		}

		$share_buttons = array();
		if ( isset( $input['share_buttons'] ) && is_array( $input['share_buttons'] ) ) {
			$share_buttons = array_values( array_intersect( $input['share_buttons'], array_keys( self::SHARE_BUTTON_OPTIONS ) ) );
		}

		$accent_color = isset( $input['accent_color'] ) ? sanitize_hex_color( $input['accent_color'] ) : self::DEFAULTS['accent_color'];
		if ( ! $accent_color ) {
			$accent_color = self::DEFAULTS['accent_color'];
		}

		$heading_color = isset( $input['heading_color'] ) ? sanitize_hex_color( $input['heading_color'] ) : self::DEFAULTS['heading_color'];
		if ( ! $heading_color ) {
			$heading_color = self::DEFAULTS['heading_color'];
		}

		$namelist_label_add = isset( $input['namelist_label_add'] ) ? sanitize_text_field( $input['namelist_label_add'] ) : self::DEFAULTS['namelist_label_add'];
		$namelist_label_add = wpned_safe_substr( $namelist_label_add, 0, 60 );
		if ( '' === trim( $namelist_label_add ) ) {
			$namelist_label_add = self::DEFAULTS['namelist_label_add'];
		}

		$namelist_label_added = isset( $input['namelist_label_added'] ) ? sanitize_text_field( $input['namelist_label_added'] ) : self::DEFAULTS['namelist_label_added'];
		$namelist_label_added = wpned_safe_substr( $namelist_label_added, 0, 60 );
		if ( '' === trim( $namelist_label_added ) ) {
			$namelist_label_added = self::DEFAULTS['namelist_label_added'];
		}

		$favorites_cap = isset( $input['favorites_cap'] ) ? absint( $input['favorites_cap'] ) : self::DEFAULTS['favorites_cap'];
		$favorites_cap = max( 5, min( 2000, $favorites_cap ) );

		return array(
			'results_per_page'      => $results_per_page,
			'default_orderby'       => $default_orderby,
			'default_columns'       => $default_columns,
			'alias_gender'         => $aliases['alias_gender'],
			'alias_origin'         => $aliases['alias_origin'],
			'alias_root'           => $aliases['alias_root'],
			'import_batch_size'    => $import_batch_size,
			'alphabet'             => $alphabet,
			'list_layout'          => $list_layout,
			'card_style'            => $card_style,
			'container_width'       => $container_width,
			'use_block_layout'      => $use_block_layout,
			'seo_meta_enabled'      => $seo_meta_enabled,
			'seo_schema_names_enabled'       => $seo_schema_names_enabled,
			'seo_schema_breadcrumbs_enabled' => $seo_schema_breadcrumbs_enabled,
			'seo_social_enabled'    => $seo_social_enabled,
			'seo_redirect_on_merge_enabled'  => $seo_redirect_on_merge_enabled,
			'seo_redirect_on_delete_enabled' => $seo_redirect_on_delete_enabled,
			'seo_google_verify'     => $seo_google_verify,
			'seo_bing_verify'       => $seo_bing_verify,
			'seo_category_title_template'       => $archive_templates['seo_category_title_template'],
			'seo_category_description_template' => $archive_templates['seo_category_description_template'],
			'seo_browse_title_template'         => $archive_templates['seo_browse_title_template'],
			'seo_browse_description_template'   => $archive_templates['seo_browse_description_template'],
			'seo_noindex_thin_enabled'   => $seo_noindex_thin_enabled,
			'seo_noindex_thin_threshold' => $seo_noindex_thin_threshold,
			'og_default_image'      => $og_default_image,
			'seo_title_template'    => $seo_title_template,
			'share_buttons'         => $share_buttons,
			'accent_color'          => $accent_color,
			'heading_color'         => $heading_color,
			'namelist_label_add'    => $namelist_label_add,
			'namelist_label_added'  => $namelist_label_added,
			'view_tracking_enabled' => $view_tracking_enabled,
			'favorites_cap'         => $favorites_cap,
		);
	}

	/* ================================================================
	 * Field renderers
	 * ============================================================== */

	public function render_results_per_page_field() {
		$value = self::get( 'results_per_page' );
		?>
		<input type="number" min="5" max="100" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[results_per_page]" value="<?php echo esc_attr( $value ); ?>" class="small-text" />
		<p class="description"><?php esc_html_e( 'How many names load at once, and how many more each "Load more" click adds. Between 5 and 100.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_default_orderby_field() {
		$value = self::get( 'default_orderby' );
		?>
		<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_orderby]">
			<option value="title" <?php selected( $value, 'title' ); ?>><?php esc_html_e( 'Alphabetical (A-Z)', 'estasoft-name-catalog' ); ?></option>
			<option value="popularity" <?php selected( $value, 'popularity' ); ?>><?php esc_html_e( 'Popularity rank', 'estasoft-name-catalog' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'The sort order used before a visitor picks a different one themselves.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_default_columns_field() {
		$value = self::get( 'default_columns' );
		?>
		<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[default_columns]">
			<?php for ( $i = 1; $i <= self::MAX_COLUMNS; $i++ ) : ?>
				<option value="<?php echo esc_attr( $i ); ?>" <?php selected( $value, $i ); ?>><?php echo esc_html( $i ); ?></option>
			<?php endfor; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Grid layout only. Default column count for the archive, gender/origin pages, and shortcodes that don\'t specify their own columns attribute.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	/**
	 * @param string $key   Settings key.
	 * @param string $help  Example line shown under the box.
	 */
	private function render_alias_textarea( $key, $help ) {
		?>
		<textarea name="<?php echo esc_attr( self::OPTION_KEY ); ?>[<?php echo esc_attr( $key ); ?>]" rows="5" cols="50" class="large-text code" placeholder="<?php echo esc_attr( $help ); ?>"><?php echo esc_textarea( self::get( $key ) ); ?></textarea>
		<p class="description"><?php esc_html_e( 'One per line, written "value in your file = value on your site". Used while importing, so a file that says something different doesn\'t create a duplicate category. Existing names are not changed - to fix those, use Merge Terms.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_alias_gender_field() {
		$this->render_alias_textarea( 'alias_gender', "Male = Boy\nFemale = Girl" );
	}

	public function render_alias_origin_field() {
		$this->render_alias_textarea( 'alias_origin', "Kurd = Kurdish\nKurdi = Kurdish" );
	}

	public function render_alias_root_field() {
		$this->render_alias_textarea( 'alias_root', 'Rozh = Roj' );
	}

	public function render_import_batch_size_field() {
		$value = self::get( 'import_batch_size' );
		?>
		<input type="number" min="10" max="1000" step="10" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[import_batch_size]" value="<?php echo esc_attr( $value ); ?>" />
		<p class="description"><?php esc_html_e( 'Names imported per background step (10-1000). Lower this on a low-resource host if imports time out or the server struggles; raise it for faster imports on a capable host.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_alphabet_field() {
		$value   = self::get( 'alphabet' );
		$options = class_exists( 'WPNED_Alphabet' )
			? wp_list_pluck( WPNED_Alphabet::presets(), 'label' )
			: array( 'latin' => 'Latin A-Z', 'kurdish_latin' => 'Kurdish Latin (Hawar)', 'sorani' => 'Sorani Kurdish (Arabic script)' );
		?>
		<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[alphabet]">
			<?php foreach ( $options as $key => $label ) : ?>
				<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $value, $key ); ?>><?php echo esc_html( $label ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'The letters shown in the A-Z bar. The Kurdish options match each letter exactly (so C and Ç are separate buckets) and only affect the bar; the default keeps the standard A-Z behaviour, where C also matches Ç. Sorani also groups names typed with Arabic-keyboard letters (ك ي ه) under the matching Kurdish letter. Importing normalizes new names to one Unicode form; names already stored as a letter plus a separate accent mark may need re-importing to sort correctly.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_list_layout_field() {
		$value = self::get( 'list_layout' );
		?>
		<fieldset>
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[list_layout]" value="grid" <?php checked( $value, 'grid' ); ?> />
				<strong><?php esc_html_e( 'Grid', 'estasoft-name-catalog' ); ?></strong> &ndash; <?php esc_html_e( 'name cards arranged in columns', 'estasoft-name-catalog' ); ?>
			</label><br />
			<label>
				<input type="radio" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[list_layout]" value="list" <?php checked( $value, 'list' ); ?> />
				<strong><?php esc_html_e( 'List', 'estasoft-name-catalog' ); ?></strong> &ndash; <?php esc_html_e( 'a table with each name\'s gender, origin and meaning', 'estasoft-name-catalog' ); ?>
			</label>
		</fieldset>
		<p class="description"><?php esc_html_e( 'Applies everywhere names are listed: browse pages, search results, favorites, and the list shortcodes. On phones the list stacks into easy-to-read rows automatically.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_card_style_field() {
		$value = self::get( 'card_style' );
		?>
		<select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[card_style]">
			<option value="simple" <?php selected( $value, 'simple' ); ?>><?php esc_html_e( 'Simple - name and save button', 'estasoft-name-catalog' ); ?></option>
			<option value="detailed" <?php selected( $value, 'detailed' ); ?>><?php esc_html_e( 'Detailed - adds gender, origin and a short meaning', 'estasoft-name-catalog' ); ?></option>
		</select>
		<p class="description"><?php esc_html_e( 'Grid layout only. How each card looks: Detailed adds gender, origin and a short meaning, so it suits 2-4 columns better than 5-6. The List layout always shows those columns.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_container_width_field() {
		$value = (int) self::get( 'container_width' );
		?>
		<input type="number" min="0" max="1920" step="10" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[container_width]" value="<?php echo esc_attr( $value ); ?>" class="small-text" /> px
		<p class="description"><?php esc_html_e( 'How wide the browse and name pages are. Leave at 0 to match your theme\'s own wide width, so the content lines up with your header and footer (falls back to 1280px if your theme does not define one). Otherwise 720-1920.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_block_layout_field() {
		$value = self::get( 'use_block_layout' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[use_block_layout]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'On block themes, show my theme\'s real header and footer on these pages', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Recommended. Turn this off only if your header or footer looks wrong on Estasoft Name Catalog pages. Has no effect on classic themes.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_meta_enabled_field() {
		$value = self::get( 'seo_meta_enabled' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_meta_enabled]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'Automatically generate a meta title and description for name, gender, and origin pages', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Turn this off if you write titles/descriptions by hand, or another SEO plugin already handles them (that plugin is also detected automatically).', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_title_template_field() {
		$value = self::get( 'seo_title_template' );
		?>
		<input type="text" id="wpned_seo_title_template" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_title_template]" value="<?php echo esc_attr( $value ); ?>" class="regular-text" />
		<p class="description">
			<?php esc_html_e( 'Used for the meta title on each name\'s page. Placeholders:', 'estasoft-name-catalog' ); ?>
			<code>{name}</code>, <code>{meaning}</code>, <code>{gender}</code>, <code>{origin}</code>, <code>{site_name}</code>.
			<?php esc_html_e( 'Only applies while "Auto meta title & description" above is on.', 'estasoft-name-catalog' ); ?>
		</p>
		<?php
	}

	public function render_seo_social_field() {
		$value = self::get( 'seo_social_enabled' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_social_enabled]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'Add Open Graph and Twitter tags so shared links show a proper title, description and image', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Skipped automatically when Yoast, Rank Math, All in One SEO or SEOPress is active, since they already output these.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_og_default_image_field() {
		$value = self::get( 'og_default_image' );
		?>
		<input type="url" id="wpned_og_default_image" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[og_default_image]" value="<?php echo esc_attr( $value ); ?>" placeholder="https://example.com/share-image.jpg" />
		<p class="description"><?php esc_html_e( 'The picture shown when a name or list is shared. A wide image around 1200x630 works best. Leave empty to use your site icon (shown as a small square card).', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_schema_names_enabled_field() {
		$value = self::get( 'seo_schema_names_enabled' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_schema_names_enabled]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'Add FAQPage + DefinedTerm structured data (JSON-LD) to each name page', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Independent of the title/description setting above, and of any other SEO plugin - safe to leave on even if you use Yoast, Rank Math, etc.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_schema_breadcrumbs_enabled_field() {
		$value = self::get( 'seo_schema_breadcrumbs_enabled' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_schema_breadcrumbs_enabled]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'Add BreadcrumbList structured data to browse and category pages', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Turn this off if another SEO plugin already provides breadcrumb structured data, to avoid two conflicting trails.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	/**
	 * Accepts either just the verification code, or the whole <meta> tag Google/Bing hand out (people
	 * often paste the entire snippet by mistake) - either way, only the plain code is ever stored.
	 *
	 * @param mixed $raw
	 * @return string
	 */
	public static function sanitize_verification_code( $raw ) {
		if ( ! is_scalar( $raw ) ) {
			return '';
		}
		$raw = trim( (string) $raw );
		if ( '' === $raw ) {
			return '';
		}

		if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $raw, $m ) ) {
			$raw = $m[1];
		}

		// The codes these services issue are plain tokens: letters, digits, - . = _.
		$raw = preg_replace( '/[^A-Za-z0-9\-_.=]/', '', $raw );
		return wpned_safe_substr( $raw, 0, 150 );
	}

	public function render_seo_redirects_field() {
		$merge  = self::get( 'seo_redirect_on_merge_enabled' );
		$delete = self::get( 'seo_redirect_on_delete_enabled' );
		$count  = class_exists( 'WPNED_Redirects' ) ? count( WPNED_Redirects::all() ) : 0;
		?>
		<label style="display:block">
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_redirect_on_merge_enabled]" value="1" <?php checked( $merge ); ?> />
			<?php esc_html_e( 'When merging categories in Merge Terms, redirect the old category\'s page to the surviving one', 'estasoft-name-catalog' ); ?>
		</label>
		<label style="display:block">
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_redirect_on_delete_enabled]" value="1" <?php checked( $delete ); ?> />
			<?php esc_html_e( 'When trashing a name that has a "Redirect this name to" address set, activate that redirect', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of redirects currently stored */
					_n( '%d redirect is currently active.', '%d redirects are currently active.', $count, 'estasoft-name-catalog' ),
					$count
				)
			);
			?>
		</p>
		<?php
	}

	public function render_seo_category_templates_field() {
		$title = self::get( 'seo_category_title_template' );
		$desc  = self::get( 'seo_category_description_template' );
		?>
		<p>
			<label for="wpned_seo_category_title_template"><?php esc_html_e( 'Title', 'estasoft-name-catalog' ); ?></label><br />
			<input type="text" id="wpned_seo_category_title_template" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_category_title_template]" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( '{term} Names - Meanings & Popularity', 'estasoft-name-catalog' ); ?>" />
		</p>
		<p>
			<label for="wpned_seo_category_description_template"><?php esc_html_e( 'Description', 'estasoft-name-catalog' ); ?></label><br />
			<textarea id="wpned_seo_category_description_template" class="large-text" rows="2" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_category_description_template]" placeholder="<?php esc_attr_e( 'Browse {count} {term} names with meanings and popularity.', 'estasoft-name-catalog' ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
		</p>
		<p class="description">
			<?php esc_html_e( 'Used for gender, origin and root archive pages (e.g. "Boy Names", "Kurdish Names"). Placeholders:', 'estasoft-name-catalog' ); ?>
			<code>{term}</code>, <code>{count}</code>.
			<?php esc_html_e( 'Leave either box empty to use this plugin\'s own wording for that page type.', 'estasoft-name-catalog' ); ?>
		</p>
		<?php
	}

	public function render_seo_browse_templates_field() {
		$title = self::get( 'seo_browse_title_template' );
		$desc  = self::get( 'seo_browse_description_template' );
		?>
		<p>
			<label for="wpned_seo_browse_title_template"><?php esc_html_e( 'Title', 'estasoft-name-catalog' ); ?></label><br />
			<input type="text" id="wpned_seo_browse_title_template" class="regular-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_browse_title_template]" value="<?php echo esc_attr( $title ); ?>" placeholder="<?php esc_attr_e( 'Browse Names', 'estasoft-name-catalog' ); ?>" />
		</p>
		<p>
			<label for="wpned_seo_browse_description_template"><?php esc_html_e( 'Description', 'estasoft-name-catalog' ); ?></label><br />
			<textarea id="wpned_seo_browse_description_template" class="large-text" rows="2" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_browse_description_template]" placeholder="<?php esc_attr_e( 'Search and browse names with meanings, origins, and pronunciations.', 'estasoft-name-catalog' ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
		</p>
		<p class="description">
			<?php esc_html_e( 'Used for the main names archive page. Placeholder:', 'estasoft-name-catalog' ); ?>
			<code>{count}</code>.
			<?php esc_html_e( 'Leave either box empty to use this plugin\'s own wording.', 'estasoft-name-catalog' ); ?>
		</p>
		<?php
	}

	public function render_seo_preview_field() {
		?>
		<div id="wpned-seo-preview" class="wpned-seo-preview">
			<p>
				<label for="wpned-seo-preview-page">
					<?php esc_html_e( 'Preview:', 'estasoft-name-catalog' ); ?>
				</label>
				<select id="wpned-seo-preview-page">
					<option value="single"><?php esc_html_e( 'A name page', 'estasoft-name-catalog' ); ?></option>
					<option value="category"><?php esc_html_e( 'A category page', 'estasoft-name-catalog' ); ?></option>
					<option value="browse"><?php esc_html_e( 'The browse page', 'estasoft-name-catalog' ); ?></option>
				</select>
			</p>
			<div class="wpned-seo-preview-google">
				<div class="wpned-seo-preview-google-url"></div>
				<div class="wpned-seo-preview-google-title"></div>
				<div class="wpned-seo-preview-google-desc"></div>
			</div>
			<div class="wpned-seo-preview-social">
				<div class="wpned-seo-preview-social-image" aria-hidden="true"></div>
				<div class="wpned-seo-preview-social-body">
					<div class="wpned-seo-preview-social-domain"></div>
					<div class="wpned-seo-preview-social-title"></div>
					<div class="wpned-seo-preview-social-desc"></div>
				</div>
			</div>
			<p class="description"><?php esc_html_e( 'Updates as you type, using an example name/category so you can see roughly how it will look. The real page uses its own data.', 'estasoft-name-catalog' ); ?></p>
		</div>
		<?php
	}

	public function render_seo_noindex_thin_field() {
		$enabled   = self::get( 'seo_noindex_thin_enabled' );
		$threshold = self::get( 'seo_noindex_thin_threshold' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_noindex_thin_enabled]" value="1" <?php checked( $enabled ); ?> />
			<?php esc_html_e( 'Ask search engines not to index a browse or category page (or a letter filter) with too few names to be useful', 'estasoft-name-catalog' ); ?>
		</label>
		<p>
			<label for="wpned_seo_noindex_thin_threshold"><?php esc_html_e( 'Fewer than this many names counts as thin:', 'estasoft-name-catalog' ); ?></label>
			<input type="number" id="wpned_seo_noindex_thin_threshold" min="1" max="20" class="small-text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_noindex_thin_threshold]" value="<?php echo esc_attr( $threshold ); ?>" />
		</p>
		<p class="description"><?php esc_html_e( 'Off by default, since it changes which of your existing pages search engines are allowed to index. Skipped automatically when Yoast, Rank Math, All in One SEO or SEOPress is active.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_google_verify_field() {
		$value = self::get( 'seo_google_verify' );
		?>
		<input type="text" class="regular-text" dir="ltr" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_google_verify]" value="<?php echo esc_attr( $value ); ?>" placeholder="abcDEF123..." />
		<p class="description"><?php esc_html_e( 'Paste the verification code from Google Search Console (Settings > Ownership verification > HTML tag) - or the whole tag, either works. Leave empty for none.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_seo_bing_verify_field() {
		$value = self::get( 'seo_bing_verify' );
		?>
		<input type="text" class="regular-text" dir="ltr" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[seo_bing_verify]" value="<?php echo esc_attr( $value ); ?>" placeholder="ABCDEF1234..." />
		<p class="description"><?php esc_html_e( 'Paste the verification code from Bing Webmaster Tools (Settings > Verify ownership > META tag) - or the whole tag, either works. Leave empty for none.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_share_buttons_field() {
		$selected = self::get( 'share_buttons' );
		foreach ( self::SHARE_BUTTON_OPTIONS as $key => $label ) {
			?>
			<label style="display:inline-block;margin:0 1.2em 0.4em 0;">
				<input
					type="checkbox"
					name="<?php echo esc_attr( self::OPTION_KEY ); ?>[share_buttons][]"
					value="<?php echo esc_attr( $key ); ?>"
					<?php checked( in_array( $key, (array) $selected, true ) ); ?>
				/>
				<?php echo esc_html( $label ); ?>
			</label>
			<?php
		}
		echo '<p class="description">' . esc_html__( 'Shown on every name page, in this order.', 'estasoft-name-catalog' ) . '</p>';
	}

	public function render_accent_color_field() {
		$value = self::get( 'accent_color' );
		?>
		<input type="color" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[accent_color]" value="<?php echo esc_attr( $value ); ?>" />
		<p class="description"><?php esc_html_e( 'Used for buttons, links, and other interactive highlights throughout the front end.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_heading_color_field() {
		$value = self::get( 'heading_color' );
		?>
		<input type="color" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[heading_color]" value="<?php echo esc_attr( $value ); ?>" />
		<p class="description"><?php esc_html_e( 'Used for name and category page titles - separate from the accent color above, so a page can have a neutral heading with a colorful button, for example.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_namelist_labels_field() {
		$add    = self::get( 'namelist_label_add' );
		$added  = self::get( 'namelist_label_added' );
		?>
		<p>
			<label>
				<?php esc_html_e( 'Before saving:', 'estasoft-name-catalog' ); ?>
				<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[namelist_label_add]" value="<?php echo esc_attr( $add ); ?>" class="regular-text" />
			</label>
		</p>
		<p>
			<label>
				<?php esc_html_e( 'After saving:', 'estasoft-name-catalog' ); ?>
				<input type="text" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[namelist_label_added]" value="<?php echo esc_attr( $added ); ?>" class="regular-text" />
			</label>
		</p>
		<?php
	}

	public function render_view_tracking_field() {
		$value = self::get( 'view_tracking_enabled' );
		?>
		<label>
			<input type="checkbox" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[view_tracking_enabled]" value="1" <?php checked( $value ); ?> />
			<?php esc_html_e( 'Count page views per name (powers the sortable Views admin column and "?wpned_orderby=views")', 'estasoft-name-catalog' ); ?>
		</label>
		<p class="description"><?php esc_html_e( 'Turn this off if you\'d rather not store any visit information at all, even in a debounced/anonymous form.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	public function render_favorites_cap_field() {
		$value = self::get( 'favorites_cap' );
		?>
		<input type="number" min="5" max="2000" name="<?php echo esc_attr( self::OPTION_KEY ); ?>[favorites_cap]" value="<?php echo esc_attr( $value ); ?>" class="small-text" />
		<p class="description"><?php esc_html_e( 'How many names a visitor can save to "My Namelist" at once. Between 5 and 2000.', 'estasoft-name-catalog' ); ?></p>
		<?php
	}

	/* ================================================================
	 * Advanced: maintenance actions
	 * ============================================================== */

	public function handle_clear_caches() {
		check_admin_referer( self::MAINTENANCE_NONCE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		global $wpdb;
		$cleared = 0;

		$cleared += (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_wpned_name_of_day_' ) . '%' )
		);
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_wpned_name_of_day_' ) . '%' )
		);
		$cleared += (int) $wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_wpned_similar_' ) . '%' )
		);
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( '_transient_timeout_wpned_similar_' ) . '%' )
		);

		wp_safe_redirect(
			add_query_arg(
				array( 'wpned_cache_cleared' => $cleared ),
				wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=wpned_name&page=wpned-settings' )
			)
		);
		exit;
	}

	public function handle_reset() {
		check_admin_referer( self::MAINTENANCE_NONCE );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'estasoft-name-catalog' ) );
		}

		update_option( self::OPTION_KEY, self::DEFAULTS );

		wp_safe_redirect(
			add_query_arg(
				array( 'wpned_settings_reset' => '1' ),
				wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=wpned_name&page=wpned-settings' )
			)
		);
		exit;
	}

	private function render_maintenance_notices() {
		if ( isset( $_GET['wpned_cache_cleared'] ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of cached rows cleared */
						__( 'Cleared %d cached row(s). The featured name and similar-names suggestions will regenerate as visitors browse.', 'estasoft-name-catalog' ),
						absint( $_GET['wpned_cache_cleared'] )
					)
				)
			);
		}
		if ( ! empty( $_GET['wpned_settings_reset'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings reset to defaults.', 'estasoft-name-catalog' ) . '</p></div>';
		}
	}

	/**
	 * The settings tabs, in order. Each maps to a registered settings
	 * section; 'advanced' has none because it holds action buttons (their own
	 * forms) rather than saved options.
	 *
	 * @return array<string, array{label:string, section:string|null}>
	 */
	public static function tabs() {
		return array(
			'display'  => array( 'label' => __( 'Display', 'estasoft-name-catalog' ), 'section' => 'wpned_section_display' ),
			'seo'      => array( 'label' => __( 'SEO', 'estasoft-name-catalog' ), 'section' => 'wpned_section_seo' ),
			'sharing'  => array( 'label' => __( 'Sharing', 'estasoft-name-catalog' ), 'section' => 'wpned_section_share' ),
			'branding' => array( 'label' => __( 'Branding', 'estasoft-name-catalog' ), 'section' => 'wpned_section_branding' ),
			'privacy'  => array( 'label' => __( 'Privacy & data', 'estasoft-name-catalog' ), 'section' => 'wpned_section_privacy' ),
			'import'   => array( 'label' => __( 'Import', 'estasoft-name-catalog' ), 'section' => 'wpned_section_import' ),
			'advanced' => array( 'label' => __( 'Advanced', 'estasoft-name-catalog' ), 'section' => null ),
		);
	}

	public function enqueue_admin_assets( $hook ) {
		if ( 'wpned_name_page_wpned-settings' !== $hook ) {
			return;
		}
		wp_enqueue_style( 'wpned-admin-settings', WPNED_PLUGIN_URL . 'assets/css/admin-settings.css', array(), WPNED_VERSION );
		wp_enqueue_script( 'wpned-admin-settings', WPNED_PLUGIN_URL . 'assets/js/admin-settings.js', array(), WPNED_VERSION, true );
		wp_enqueue_script( 'wpned-admin-seo-preview', WPNED_PLUGIN_URL . 'assets/js/admin-seo-preview.js', array(), WPNED_VERSION, true );
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'estasoft-name-catalog' ) );
		}

		$this->render_maintenance_notices();
		$tabs = self::tabs();
		?>
		<div class="wrap wpned-settings-wrap">
			<h1><?php esc_html_e( 'Estasoft Name Catalog Settings', 'estasoft-name-catalog' ); ?></h1>

			<?php // Plain anchor links, so without JavaScript they still jump to each section - the script upgrades them to tabs. ?>
			<nav class="nav-tab-wrapper wpned-tabs" aria-label="<?php esc_attr_e( 'Settings sections', 'estasoft-name-catalog' ); ?>">
				<?php foreach ( $tabs as $key => $tab ) : ?>
					<a href="#wpned-tab-<?php echo esc_attr( $key ); ?>" class="nav-tab" data-tab="<?php echo esc_attr( $key ); ?>" id="wpned-tabbtn-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $tab['label'] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php // ONE form for every saved option, so saving from any tab saves them all. ?>
			<form method="post" action="options.php" id="wpned-settings-form">
				<?php settings_fields( 'wpned_settings_group' ); ?>

				<?php foreach ( $tabs as $key => $tab ) : ?>
					<?php if ( null === $tab['section'] ) { continue; } ?>
					<section class="wpned-tab-panel" id="wpned-tab-<?php echo esc_attr( $key ); ?>" data-tab="<?php echo esc_attr( $key ); ?>" aria-labelledby="wpned-tabbtn-<?php echo esc_attr( $key ); ?>">
						<h2 class="wpned-tab-heading"><?php echo esc_html( $tab['label'] ); ?></h2>
						<table class="form-table" role="presentation">
							<?php do_settings_fields( 'wpned-settings', $tab['section'] ); ?>
						</table>
					</section>
				<?php endforeach; ?>

				<div class="wpned-settings-submit"><?php submit_button(); ?></div>
			</form>

			<?php // Outside the form on purpose: these are separate forms, and HTML doesn't allow forms inside forms. ?>
			<section class="wpned-tab-panel" id="wpned-tab-advanced" data-tab="advanced" aria-labelledby="wpned-tabbtn-advanced">
				<h2 class="wpned-tab-heading"><?php echo esc_html( $tabs['advanced']['label'] ); ?></h2>

				<h3><?php esc_html_e( 'Clear caches', 'estasoft-name-catalog' ); ?></h3>
				<p><?php esc_html_e( 'Clears the cached "Name of the Day" and cached "Similar Names" suggestions. Nothing is deleted except these caches - they simply regenerate as visitors browse.', 'estasoft-name-catalog' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<?php wp_nonce_field( self::MAINTENANCE_NONCE ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::CLEAR_CACHE_ACTION ); ?>" />
					<?php submit_button( __( 'Clear caches', 'estasoft-name-catalog' ), 'secondary', 'submit', false ); ?>
				</form>

				<h3><?php esc_html_e( 'Reset settings to defaults', 'estasoft-name-catalog' ); ?></h3>
				<p><?php esc_html_e( 'Resets every setting on this page back to its original default. Does not affect your names, taxonomies, or anything else.', 'estasoft-name-catalog' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Reset all Estasoft Name Catalog settings to their defaults?', 'estasoft-name-catalog' ) ); ?>');">
					<?php wp_nonce_field( self::MAINTENANCE_NONCE ); ?>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::RESET_ACTION ); ?>" />
					<?php submit_button( __( 'Reset to defaults', 'estasoft-name-catalog' ), 'delete', 'submit', false ); ?>
				</form>

				<?php do_action( 'wpned_settings_after_fields' ); ?>
			</section>
		</div>
		<?php
	}
}
