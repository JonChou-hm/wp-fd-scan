<?php
/**
 * Fired during plugin activation
 *
 * @link       https://wordpress.org/plugins/genealogical-tree/
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/includes
 */

namespace Zqe;

/**
 * Fired during plugin activation.
 *
 * Registers the post types so the rewrite flush sees them, records the version and
 * makes sure the two plugin roles exist with the current capability set.
 *
 * @since      1.0.0
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/includes
 * @author     ak devs <akdevs.fr@gmail.com>
 */
class Genealogical_Tree_Activator {

	/**
	 * Activation entry point. On a network activation every site gets the same treatment,
	 * because roles and options are per site.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 *
	 * @since    1.0.0
	 */
	public static function activate( $network_wide = false ) {
		if ( $network_wide && is_multisite() ) {
			$site_ids = get_sites( array( 'fields' => 'ids', 'number' => 0 ) );
			foreach ( $site_ids as $site_id ) {
				switch_to_blog( $site_id );
				self::activate_single_site();
				restore_current_blog();
			}
			return;
		}
		self::activate_single_site();
	}

	/**
	 * What activation does on one site.
	 *
	 * @since    2.2.9
	 */
	public static function activate_single_site() {
		\Zqe\Genealogical_Tree_Helper::post_type_and_taxonomy();

		flush_rewrite_rules();

		update_option( 'genealogical_tree_active_ver', GENEALOGICAL_TREE_VERSION );

		self::sync_roles();

		update_option( 'genealogical_tree_db_version', GENEALOGICAL_TREE_VERSION );
	}

	/**
	 * Capabilities of the GT Member role. The role can create and publish persons, families and trees it owns,
	 * upload media and manage its own family groups. It deliberately has no manage_categories, so it cannot
	 * touch other taxonomies or other users' groups.
	 *
	 * @return array<string,bool>
	 */
	public static function member_caps() {
		return array(
			'upload_files'         => true,
			'edit_posts'           => true,
			'edit_published_posts' => true,
			'publish_posts'        => true,
			'read'                 => true,
			'level_2'              => true,
			'level_1'              => true,
			'level_0'              => true,
			'delete_posts'         => true,
			'gt_member'            => true,
			GT_CAP_FAMILY_GROUP    => true,
		);
	}

	/**
	 * Capabilities of the GT Manager role: a member who may also edit everyone else's genealogy posts.
	 *
	 * @return array<string,bool>
	 */
	public static function manager_caps() {
		return array_merge(
			self::member_caps(),
			array(
				'edit_others_posts'      => true,
				'delete_published_posts' => true,
				'gt_manager'             => true,
			)
		);
	}

	/**
	 * Create the plugin roles if they are missing and bring their capabilities up to date without
	 * destroying customisations: capabilities the plugin owns are set, the old blanket grants are removed,
	 * anything else an administrator added stays. Also gives administrators and editors the family-group
	 * capability so the menu and the taxonomy screens keep working for them.
	 *
	 * Safe to run on every upgrade.
	 *
	 * @since    2.2.9
	 */
	public static function sync_roles() {
		$definitions = array(
			/* translators: WordPress user role name for genealogical tree members */
			'gt_member'  => array( _x( 'GT Member', 'user role', 'genealogical-tree' ), self::member_caps() ),
			/* translators: WordPress user role name for genealogical tree managers */
			'gt_manager' => array( _x( 'GT Manager', 'user role', 'genealogical-tree' ), self::manager_caps() ),
		);
		$revoked = array( 'manage_categories' );

		foreach ( $definitions as $slug => $def ) {
			list( $label, $caps ) = $def;
			$role                 = get_role( $slug );
			if ( ! $role ) {
				add_role( $slug, $label, $caps );
				continue;
			}
			foreach ( $caps as $cap => $grant ) {
				$role->add_cap( $cap, $grant );
			}
			foreach ( $revoked as $cap ) {
				$role->remove_cap( $cap );
			}
		}

		foreach ( array( 'administrator', 'editor' ) as $slug ) {
			$role = get_role( $slug );
			if ( $role ) {
				$role->add_cap( GT_CAP_FAMILY_GROUP );
			}
		}

		// Historical behaviour: administrators and editors also carry both plugin roles, so role-name
		// checks in older code paths keep passing. Only add, never remove.
		$users = get_users(
			array(
				'role__in' => array( 'administrator', 'editor' ),
				'fields'   => 'ID',
				'number'   => 500,
			)
		);
		foreach ( $users as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( ! $user ) {
				continue;
			}
			if ( ! in_array( 'gt_member', (array) $user->roles, true ) ) {
				$user->add_role( 'gt_member' );
			}
			if ( ! in_array( 'gt_manager', (array) $user->roles, true ) ) {
				$user->add_role( 'gt_manager' );
			}
		}
	}
}
