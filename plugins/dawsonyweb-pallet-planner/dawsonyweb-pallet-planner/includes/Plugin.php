<?php
namespace DWPP;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	public const PAGE      = 'dawsonyweb-pallet-planner';
	public const POST_TYPE = 'dwpp_plan';
	public static function boot(): void {
		add_action( 'init', array( self::class, 'types' ) );
		add_action( 'admin_menu', array( self::class, 'menus' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'script_loader_tag', array( self::class, 'module_tag' ), 10, 3 );
		add_action( 'rest_api_init', array( Routes::class, 'register' ) );
		add_action( 'admin_init', array( self::class, 'privacy' ) );
		if ( class_exists( 'WooCommerce' ) ) {
			Products::boot(); }
	}
	public static function allowed(): bool {
		return current_user_can( 'manage_options' ) || current_user_can( 'manage_woocommerce' ); }
	public static function permission(): bool|\WP_Error {
		return self::allowed() ? true : new \WP_Error( 'dwpp_forbidden', __( 'You cannot access pallet plans.', 'dawsonyweb-pallet-planner' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) ); }
	public static function features(): array {
		return (array) apply_filters( 'dwpp_features', array() ); }
	public static function types(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'label'            => __( 'Pallet plans', 'dawsonyweb-pallet-planner' ),
				'public'           => false,
				'show_ui'          => false,
				'show_in_rest'     => false,
				'rewrite'          => false,
				'query_var'        => false,
				'supports'         => array( 'title', 'author' ),
				'capability_type'  => 'page',
				'map_meta_cap'     => false,
				'can_export'       => false,
				'delete_with_user' => false,
				'capabilities'     => array_fill_keys( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ), 'manage_options' ),
			)
		); }
	public static function menus(): void {
		add_submenu_page( 'tools.php', __( 'Pallet Planner', 'dawsonyweb-pallet-planner' ), __( 'Pallet Planner', 'dawsonyweb-pallet-planner' ), 'manage_options', self::PAGE, array( self::class, 'render' ) );
		if ( class_exists( 'WooCommerce' ) ) {
			add_submenu_page( 'woocommerce', __( 'Pallet Planner', 'dawsonyweb-pallet-planner' ), __( 'Pallet Planner', 'dawsonyweb-pallet-planner' ), 'manage_woocommerce', self::PAGE, array( self::class, 'render' ) ); }
	}
	public static function assets( string $hook ): void {
		if ( ! str_contains( $hook, self::PAGE ) || ! self::allowed() ) {
			return; }
		wp_enqueue_style( 'dwpp-workspace', DWPP_URL . 'assets/planner.css', array(), DWPP_VERSION );
		wp_enqueue_script( 'dwpp-workspace', DWPP_URL . 'assets/app.js', array( 'wp-i18n' ), DWPP_VERSION, true );
		wp_set_script_translations( 'dwpp-workspace', 'dawsonyweb-pallet-planner', DWPP_DIR . 'languages' );
	}
	/** Keep the readable ES module compatible with WordPress's script translation loader. */
	public static function module_tag( string $tag, string $handle, string $src ): string {
		if ( 'dwpp-workspace' !== $handle ) {
			return $tag; }
		// Preserve WordPress's inline translation and before/after scripts.
		$html = new \WP_HTML_Tag_Processor( $tag );
		while ( $html->next_tag( 'script' ) ) {
			if ( $html->get_attribute( 'src' ) === $src ) {
				$html->set_attribute( 'type', 'module' );
			}
		}
		return $html->get_updated_html();
	}
	public static function render(): void {
		if ( ! self::allowed() ) {
			wp_die( esc_html__( 'You cannot access pallet plans.', 'dawsonyweb-pallet-planner' ), '', array( 'response' => 403 ) ); }
		$config = array(
			'root'     => esc_url_raw( rest_url( Routes::NS . '/' ) ),
			'nonce'    => wp_create_nonce( 'wp_rest' ),
			'features' => self::features(),
			'woo'      => class_exists( 'WooCommerce' ),
			'version'  => DWPP_VERSION,
			'locale'   => str_replace( '_', '-', get_user_locale() ),
			'logo'     => DWPP_URL . 'assets/d-logo.svg',
		);
		$config = apply_filters( 'dwpp_workspace_config', $config );
		echo '<div id="dwpp-app" class="dwpp" data-config="' . esc_attr( wp_json_encode( $config ) ) . '"><div class="dwpp-loading" role="status">' . esc_html__( 'Opening Pallet Planner…', 'dawsonyweb-pallet-planner' ) . '</div></div><noscript>' . esc_html__( 'Enable JavaScript to use the planner. Saved plans remain on this site.', 'dawsonyweb-pallet-planner' ) . '</noscript>';
	}
	public static function privacy(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'DawsonyWeb Pallet Planner', '<p>' . esc_html__( 'Authorised administrators and shop managers can share saved pallet plans stored as private WordPress records, including the creator ID, carton measurements, optional product IDs, internal references and notes. Product carton settings use product meta. Display units are saved in this browser. Pro can read order item quantities and current product packing profiles; it does not copy customer addresses into plans. Calculations and reports run locally on this site without an external packing service or telemetry. Removing either plugin retains saved plans and product carton data. Moving a plan to deleted keeps it restorable. Permanent record removal requires site administration tools and the relevant backup retention policy.', 'dawsonyweb-pallet-planner' ) . '</p>' ); }
	}
}
