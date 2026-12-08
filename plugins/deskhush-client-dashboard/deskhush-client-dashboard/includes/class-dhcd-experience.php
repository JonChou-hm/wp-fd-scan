<?php
defined( 'ABSPATH' ) || exit;

class DHCD_Experience {

	const OPTION_KEY = 'dhcd_experiences';

	/**
	 * Inert default (Guideline 11): no roles selected, nothing hidden until the admin configures
	 * or applies a starter pack. Administrators always keep full access.
	 */
	public static function default_experience(): array {
		return [
			'id'                    => 'default',
			'name'                  => 'Client Experience',
			'roles'                 => [],
			'hidden_menus'          => [],
			'hidden_submenus'       => [],
			'hidden_widgets'        => [],
			'welcome_enabled'       => false,
			'welcome_title'         => '',
			'welcome_body'          => '',
			'welcome_support_url'   => '',
			'hide_notices'          => false,
			'activity_recent_posts' => false,
			'activity_form_counts'  => false,
			'login_redirect'        => '',
			'help_enabled'          => false,
			'help_title'            => '',
			'help_body'             => '',
		];
	}

	/**
	 * Built-in menu-hide templates (Free — read-only).
	 *
	 * @return array<string,array{label:string,description:string,roles:array<int,string>,hidden_menus:array<int,string>,hidden_submenus:array<int,string>}>
	 */
	public static function starter_packs(): array {
		return [
			'client' => [
				'label'           => __( 'Client handoff', 'deskhush-client-dashboard' ),
				'description'     => __( 'Hides plugins, appearance, users, settings, and tools — typical agency client roles.', 'deskhush-client-dashboard' ),
				'roles'           => [ 'client_editor', 'editor' ],
				'hidden_menus'    => [ 'plugins.php', 'themes.php', 'tools.php', 'options-general.php', 'users.php' ],
				'hidden_submenus' => [ 'update-core.php' ],
			],
			'editor' => [
				'label'           => __( 'Editor-focused', 'deskhush-client-dashboard' ),
				'description'     => __( 'Hides plugins, appearance, and tools; keeps settings for editors who need more access.', 'deskhush-client-dashboard' ),
				'roles'           => [ 'editor' ],
				'hidden_menus'    => [ 'plugins.php', 'themes.php', 'tools.php' ],
				'hidden_submenus' => [ 'update-core.php' ],
			],
		];
	}

	/**
	 * Pro: industry widget / activity presets.
	 *
	 * @return array<string,array{label:string,description:string,hidden_widgets:array<int,string>,activity_recent_posts:bool,activity_form_counts:bool,welcome_enabled:bool}>
	 */
	public static function industry_packs(): array {
		return [
			'agency' => [
				'label'                 => __( 'Agency content', 'deskhush-client-dashboard' ),
				'description'           => __( 'Quiet dashboard for content editors — hide news and drafts; show recent posts.', 'deskhush-client-dashboard' ),
				'hidden_widgets'        => [ 'dashboard_primary', 'dashboard_quick_press', 'dashboard_recent_drafts' ],
				'activity_recent_posts' => true,
				'activity_form_counts'  => false,
				'welcome_enabled'       => true,
			],
			'ecommerce' => [
				'label'                 => __( 'Ecommerce ops', 'deskhush-client-dashboard' ),
				'description'           => __( 'Hide news and site health noise; surface form submission counts for order/support forms.', 'deskhush-client-dashboard' ),
				'hidden_widgets'        => [ 'dashboard_primary', 'dashboard_site_health', 'dashboard_quick_press' ],
				'activity_recent_posts' => false,
				'activity_form_counts'  => true,
				'welcome_enabled'       => true,
			],
			'membership' => [
				'label'                 => __( 'Membership / community', 'deskhush-client-dashboard' ),
				'description'           => __( 'Focus on recent content; hide drafts, news, and At a Glance clutter.', 'deskhush-client-dashboard' ),
				'hidden_widgets'        => [ 'dashboard_primary', 'dashboard_recent_drafts', 'dashboard_right_now' ],
				'activity_recent_posts' => true,
				'activity_form_counts'  => false,
				'welcome_enabled'       => true,
			],
		];
	}

	/**
	 * Apply a built-in starter pack to an experience row.
	 *
	 * @param array<string,mixed> $exp     Current experience.
	 * @param string              $pack_key Pack slug.
	 * @return array<string,mixed>|null
	 */
	public static function apply_starter_pack( array $exp, string $pack_key ): ?array {
		$packs = self::starter_packs();
		if ( empty( $packs[ $pack_key ] ) ) {
			return null;
		}
		$pack = $packs[ $pack_key ];
		$exp['hidden_menus']    = array_values( $pack['hidden_menus'] );
		$exp['hidden_submenus'] = array_values( $pack['hidden_submenus'] );
		$exp['roles']           = array_values( array_unique( array_merge( $exp['roles'] ?? [], $pack['roles'] ) ) );
		return self::sanitize_experience( $exp );
	}

	/**
	 * Apply an industry widget pack (Pro).
	 *
	 * @param array<string,mixed> $exp      Current experience.
	 * @param string              $pack_key Pack slug.
	 * @return array<string,mixed>|null
	 */
	public static function apply_industry_pack( array $exp, string $pack_key ): ?array {
		$packs = self::industry_packs();
		if ( empty( $packs[ $pack_key ] ) ) {
			return null;
		}
		$pack = $packs[ $pack_key ];
		$exp['hidden_widgets']        = array_values( $pack['hidden_widgets'] );
		$exp['activity_recent_posts'] = ! empty( $pack['activity_recent_posts'] );
		$exp['activity_form_counts']  = ! empty( $pack['activity_form_counts'] );
		$exp['welcome_enabled']       = ! empty( $pack['welcome_enabled'] );
		return self::sanitize_experience( $exp );
	}

	public function get_all(): array {
		$stored = get_option( self::OPTION_KEY, [] );
		return is_array( $stored ) && $stored ? $stored : [ self::default_experience() ];
	}

	public function save_all( array $experiences ): bool {
		return update_option( self::OPTION_KEY, array_values( $experiences ) );
	}

	/**
	 * Experience that includes a given role, or null.
	 */
	public function get_for_role( string $role ): ?array {
		$role = sanitize_key( $role );
		if ( '' === $role ) {
			return null;
		}
		foreach ( $this->get_all() as $exp ) {
			$roles = $exp['roles'] ?? [];
			if ( in_array( $role, $roles, true ) ) {
				return $exp;
			}
		}
		// View-as still applies the first experience when role is not listed yet.
		$all = $this->get_all();
		return $all[0] ?? null;
	}

	public function get_for_current_user(): ?array {
		$view_role = class_exists( 'DHCD_View_As', false ) ? DHCD_View_As::current_role() : '';
		if ( '' !== $view_role ) {
			return $this->get_for_role( $view_role );
		}

		if ( $this->is_full_access() ) {
			return null;
		}

		$user = wp_get_current_user();
		if ( ! $user->exists() ) {
			return null;
		}

		foreach ( $this->get_all() as $exp ) {
			$roles = $exp['roles'] ?? [];
			if ( array_intersect( $user->roles, $roles ) ) {
				return $exp;
			}
		}

		return null;
	}

	public function is_full_access(): bool {
		if ( class_exists( 'DHCD_View_As', false ) && DHCD_View_As::is_active() ) {
			return false;
		}
		return current_user_can( 'manage_options' );
	}

	public static function sanitize_experience( array $input ): array {
		$defaults = self::default_experience();
		$redirect = isset( $input['login_redirect'] ) ? esc_url_raw( (string) $input['login_redirect'] ) : '';
		// Allow relative admin paths (e.g. index.php) without a scheme.
		if ( '' === $redirect && ! empty( $input['login_redirect'] ) ) {
			$raw = sanitize_text_field( (string) $input['login_redirect'] );
			$raw = ltrim( $raw, '/' );
			if ( preg_match( '/^[a-z0-9_\-\/\.\?\=\&]+$/i', $raw ) ) {
				$redirect = $raw;
			}
		}

		return [
			'id'                    => sanitize_key( $input['id'] ?? $defaults['id'] ) ?: 'default',
			'name'                  => sanitize_text_field( $input['name'] ?? $defaults['name'] ),
			'roles'                 => array_values( array_unique( array_map( 'sanitize_key', (array) ( $input['roles'] ?? [] ) ) ) ),
			'hidden_menus'          => array_values( array_unique( array_map( 'sanitize_text_field', (array) ( $input['hidden_menus'] ?? [] ) ) ) ),
			'hidden_submenus'       => array_values( array_unique( array_map( 'sanitize_text_field', (array) ( $input['hidden_submenus'] ?? [] ) ) ) ),
			'hidden_widgets'        => array_values( array_unique( array_map( 'sanitize_key', (array) ( $input['hidden_widgets'] ?? [] ) ) ) ),
			'welcome_enabled'       => ! empty( $input['welcome_enabled'] ),
			'welcome_title'         => sanitize_text_field( $input['welcome_title'] ?? '' ),
			'welcome_body'          => wp_kses_post( $input['welcome_body'] ?? '' ),
			'welcome_support_url'   => esc_url_raw( $input['welcome_support_url'] ?? '' ),
			'hide_notices'          => ! empty( $input['hide_notices'] ),
			'activity_recent_posts' => ! empty( $input['activity_recent_posts'] ),
			'activity_form_counts'  => ! empty( $input['activity_form_counts'] ),
			'login_redirect'       => $redirect,
			'help_enabled'         => ! empty( $input['help_enabled'] ),
			'help_title'           => sanitize_text_field( $input['help_title'] ?? '' ),
			'help_body'            => wp_kses_post( $input['help_body'] ?? '' ),
		];
	}

	/**
	 * Human-readable field diff between two experience rows (Pro import review).
	 *
	 * @param array<string,mixed> $current Current.
	 * @param array<string,mixed> $incoming Incoming.
	 * @return array<string,array{from:mixed,to:mixed}|array{add:array<int,string>,remove:array<int,string>}>
	 */
	public static function diff_experiences( array $current, array $incoming ): array {
		$diff = [];
		foreach ( [ 'name', 'login_redirect', 'welcome_title', 'help_title' ] as $key ) {
			$from = (string) ( $current[ $key ] ?? '' );
			$to   = (string) ( $incoming[ $key ] ?? '' );
			if ( $from !== $to ) {
				$diff[ $key ] = [ 'from' => $from, 'to' => $to ];
			}
		}
		foreach ( [ 'welcome_enabled', 'hide_notices', 'activity_recent_posts', 'activity_form_counts', 'help_enabled' ] as $key ) {
			$from = ! empty( $current[ $key ] );
			$to   = ! empty( $incoming[ $key ] );
			if ( $from !== $to ) {
				$diff[ $key ] = [ 'from' => $from, 'to' => $to ];
			}
		}
		foreach ( [ 'roles', 'hidden_menus', 'hidden_submenus', 'hidden_widgets' ] as $key ) {
			$cur = array_map( 'strval', (array) ( $current[ $key ] ?? [] ) );
			$new = array_map( 'strval', (array) ( $incoming[ $key ] ?? [] ) );
			$add = array_values( array_diff( $new, $cur ) );
			$rem = array_values( array_diff( $cur, $new ) );
			if ( $add || $rem ) {
				$diff[ $key ] = [ 'add' => $add, 'remove' => $rem ];
			}
		}
		$body_from = (string) ( $current['welcome_body'] ?? '' );
		$body_to   = (string) ( $incoming['welcome_body'] ?? '' );
		if ( $body_from !== $body_to ) {
			$diff['welcome_body'] = [ 'from' => $body_from, 'to' => $body_to ];
		}
		$help_from = (string) ( $current['help_body'] ?? '' );
		$help_to   = (string) ( $incoming['help_body'] ?? '' );
		if ( $help_from !== $help_to ) {
			$diff['help_body'] = [ 'from' => $help_from, 'to' => $help_to ];
		}
		return $diff;
	}
}
