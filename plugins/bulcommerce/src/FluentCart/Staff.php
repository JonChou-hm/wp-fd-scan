<?php
/**
 * The shop's own staff, as FluentCart appoints them.
 *
 * Every screen of this plugin asks for "manage_woocommerce". On a shop that sells through
 * FluentCart alone, whoever may manage the site is given that capability (see Plugin::boot), so the
 * owner is never locked out - but the people who actually do the work are not the owner. FluentCart
 * appoints its own staff with its own roles: a manager who runs the store, a worker who moves orders
 * along, an accountant who only reads. They hold none of WordPress's shop capabilities, so until now
 * a worker hired to send the parcels could not see this plugin's menu at all, and the door to a
 * waybill answered "You are not allowed to do this".
 *
 * So the staff FluentCart trusts are trusted here as well, at the same height:
 *
 * - whoever may change FluentCart's store settings gets the plugin whole, as the owner has it;
 * - whoever may manage orders or move them along gets the work on an order - the waybill, the label,
 *   the localities - and nothing else: no credentials, no numbering, no settings.
 *
 * Only on a shop without WooCommerce. With WooCommerce installed the capability is its own and
 * granting it would hand out WooCommerce's screens too, which is not this plugin's to give: there
 * the shop's own roles decide, exactly as before.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

final class Staff {

	/** FluentCart's capability, held by everyone it has appointed. */
	private const CAP = 'fluent_cart_admin';

	/** Its permission to change the store's settings: the manager and above. */
	private const SETTINGS = 'store/settings';

	/** Its permissions for working on an order: the worker as well. */
	private const ORDERS = array( 'orders/manage', 'orders/manage_statuses' );

	/** Asking FluentCart about a user asks WordPress about them too, which asks us again. */
	private static bool $asking = false;

	/** @var array<int,string[]> */
	private static array $memo = array();

	public static function register(): void {
		add_filter( 'user_has_cap', array( self::class, 'grant' ), 10, 4 );
	}

	/**
	 * Add what FluentCart's own staff may do here to what WordPress says they may do.
	 *
	 * @param mixed $caps     the user's capabilities
	 * @param mixed $required unused: this is about the user, not about one question
	 * @param mixed $args     unused
	 * @param mixed $user     the user being asked about
	 * @return mixed
	 */
	public static function grant( $caps, $required = null, $args = null, $user = null ) {
		if ( ! is_array( $caps ) || self::$asking ) {
			return $caps;
		}
		// Whoever may manage the site already has the plugin whole (Plugin::boot), and FluentCart
		// answers "all permissions" for them anyway: nothing to add, and one question fewer.
		if ( ! empty( $caps['manage_options'] ) || empty( $caps[ self::CAP ] ) ) {
			return $caps;
		}
		$id = $user instanceof \WP_User ? (int) $user->ID : 0;
		if ( $id < 1 ) {
			return $caps;
		}
		$permissions = self::permissions( $id );
		if ( in_array( self::SETTINGS, $permissions, true ) ) {
			$caps['manage_woocommerce'] = true;
			$caps['edit_shop_orders']   = true;
			return $caps;
		}
		if ( array_intersect( self::ORDERS, $permissions ) ) {
			// The work on an order, not the shop's settings: every screen of this plugin asks for
			// "manage_woocommerce", and this is deliberately not it.
			$caps['edit_shop_orders'] = true;
		}
		return $caps;
	}

	/**
	 * What FluentCart says this user may do.
	 *
	 * @return string[]
	 */
	private static function permissions( int $user_id ): array {
		if ( isset( self::$memo[ $user_id ] ) ) {
			return self::$memo[ $user_id ];
		}
		$permissions = array();
		if ( class_exists( '\FluentCart\App\Services\Permission\PermissionManager' ) ) {
			self::$asking = true;
			try {
				$permissions = (array) \FluentCart\App\Services\Permission\PermissionManager::getUserPermissions( $user_id );
			} catch ( \Throwable $e ) {
				$permissions = array();
			} finally {
				self::$asking = false;
			}
		}
		/**
		 * What FluentCart's staff member may do, before this plugin reads it.
		 *
		 * FluentCart answers for its own roles, and only its paid version keeps them. A shop that
		 * appoints its people some other way says so here.
		 *
		 * @param string[] $permissions FluentCart permission names
		 * @param int      $user_id
		 */
		$permissions            = (array) apply_filters( 'bulcommerce_fluent_staff_permissions', $permissions, $user_id );
		self::$memo[ $user_id ] = array_values( array_map( 'strval', $permissions ) );
		return self::$memo[ $user_id ];
	}
}
