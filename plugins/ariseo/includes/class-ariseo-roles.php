<?php
/**
 * Who may use which part of AriSEO (Settings → General → Who can use AriSEO).
 *
 * Two capabilities, granted by role:
 * - ariseo_edit_seo: the AriSEO box and sidebar in the editor, Quick Edit and the SEO fields
 *   over REST. Each save also needs the right to edit that post.
 * - ariseo_bulk: the bulk editor.
 * Administrators always have both, so nobody can lock the site owner out.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Role manager.
 */
class AriSEO_Roles {

	/**
	 * Capability => setting key.
	 */
	const CAPS = array(
		'ariseo_edit_seo' => 'roles_seo',
		'ariseo_bulk'     => 'roles_bulk',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), 10, 4 );
	}

	/**
	 * Give the AriSEO capabilities to the roles chosen in the settings.
	 *
	 * @param bool[]  $allcaps Capabilities the user has.
	 * @param string[] $caps    Capabilities being checked.
	 * @param array   $args    Check arguments.
	 * @param WP_User $user    User.
	 * @return bool[]
	 */
	public static function grant( $allcaps, $caps, $args, $user ) {
		foreach ( self::CAPS as $cap => $key ) {
			if ( ! in_array( $cap, (array) $caps, true ) ) {
				continue;
			}
			$allcaps[ $cap ] = self::role_allowed( $key, $user instanceof WP_User ? (array) $user->roles : array(), $allcaps );
		}
		return $allcaps;
	}

	/**
	 * Whether any of these roles is allowed by a setting.
	 *
	 * @param string   $key     Setting key.
	 * @param string[] $roles   User's roles.
	 * @param bool[]   $allcaps User's capabilities.
	 * @return bool
	 */
	public static function role_allowed( $key, array $roles, array $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) || in_array( 'administrator', $roles, true ) ) {
			return true;
		}
		$allowed = self::allowed_roles( $key );
		if ( null === $allowed ) {
			// "Everyone who can write": the WordPress rights decide.
			return ! empty( $allcaps['edit_posts'] );
		}
		return (bool) array_intersect( $roles, $allowed );
	}

	/**
	 * Roles allowed by a setting, or null for everyone who can edit posts.
	 *
	 * @param string $key Setting key.
	 * @return string[]|null
	 */
	public static function allowed_roles( $key ) {
		$value = (string) AriSEO_Options::get( $key );
		if ( 'all' === $value ) {
			return null;
		}
		return array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) );
	}

	/**
	 * Roles that can write posts, for the settings screen (administrator first).
	 *
	 * @return array<string,string> slug => name.
	 */
	public static function writer_roles() {
		$out = array();
		foreach ( wp_roles()->roles as $slug => $role ) {
			if ( ! empty( $role['capabilities']['edit_posts'] ) ) {
				$out[ $slug ] = translate_user_role( $role['name'] );
			}
		}
		if ( isset( $out['administrator'] ) ) {
			$out = array( 'administrator' => $out['administrator'] ) + $out;
		}
		return $out;
	}

	/**
	 * Clean a submitted role list: known roles only, administrator implied.
	 *
	 * @param mixed $value Array of role slugs, or a comma list.
	 * @return string Comma list, or "all".
	 */
	public static function sanitize( $value ) {
		if ( 'all' === $value ) {
			return 'all';
		}
		$value = is_array( $value ) ? $value : explode( ',', (string) $value );
		$known = array_keys( self::writer_roles() );
		$roles = array_values( array_intersect( array_map( 'sanitize_key', $value ), $known ) );
		$roles = array_values( array_diff( $roles, array( 'administrator' ) ) );
		$others = array_diff( $known, array( 'administrator' ) );
		// Every writing role ticked is the same as "everyone who can write", which also covers roles added later.
		if ( $others && ! array_diff( $others, $roles ) ) {
			return 'all';
		}
		return implode( ',', $roles );
	}

	/**
	 * Whether the current user may edit a post's SEO fields.
	 *
	 * @param int $post_id Post ID (0: in general).
	 * @return bool
	 */
	public static function can_edit_seo( $post_id = 0 ) {
		if ( ! current_user_can( 'ariseo_edit_seo' ) ) {
			return false;
		}
		return $post_id ? current_user_can( 'edit_post', $post_id ) : true;
	}
}
