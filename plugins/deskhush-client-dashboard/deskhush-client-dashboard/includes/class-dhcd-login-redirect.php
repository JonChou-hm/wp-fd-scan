<?php
defined( 'ABSPATH' ) || exit;

/**
 * Free: send matching client roles to a configured wp-admin URL after login.
 * Must boot outside the admin-only early return so the login_redirect filter runs.
 */
class DHCD_Login_Redirect {

	private DHCD_Experience $store;

	public function __construct( DHCD_Experience $store ) {
		$this->store = $store;
	}

	public function register_hooks(): void {
		add_filter( 'login_redirect', [ $this, 'filter_redirect' ], 20, 3 );
	}

	/**
	 * @param string           $redirect_to           Default redirect.
	 * @param string           $requested_redirect_to Requested redirect.
	 * @param WP_User|WP_Error $user                  User or error.
	 */
	public function filter_redirect( $redirect_to, $requested_redirect_to, $user ) {
		unset( $requested_redirect_to );
		if ( ! ( $user instanceof WP_User ) || ! $user->exists() ) {
			return $redirect_to;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return $redirect_to;
		}

		foreach ( $this->store->get_all() as $exp ) {
			$roles = $exp['roles'] ?? [];
			if ( ! array_intersect( $user->roles, $roles ) ) {
				continue;
			}
			$url = trim( (string) ( $exp['login_redirect'] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			$safe = esc_url_raw( $url );
			if ( '' === $safe ) {
				continue;
			}
			// Prefer relative admin paths so redirects stay on-site.
			if ( str_starts_with( $safe, 'http://' ) || str_starts_with( $safe, 'https://' ) ) {
				return $safe;
			}
			return admin_url( ltrim( $safe, '/' ) );
		}

		return $redirect_to;
	}
}
