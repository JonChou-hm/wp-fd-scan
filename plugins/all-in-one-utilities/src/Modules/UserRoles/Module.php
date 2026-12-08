<?php
/**
 * Multiple User Roles module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserRoles;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets a single user hold more than one role at once. Its Settings →
 * Users tab is always visible; the "Enable" field only gates whether the
 * checklist UI and save handling are wired up.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'user_roles';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_tab(
			'users',
			__( 'Users', 'all-in-one-utilities' ),
			__( 'Settings that affect how user accounts are managed.', 'all-in-one-utilities' ),
			20
		);

		$settings->add_section(
			'users',
			'user_roles',
			__( 'Multiple User Roles', 'all-in-one-utilities' ),
			__( 'Let a single user hold more than one role at once.', 'all-in-one-utilities' ),
			20
		);

		$settings->add_field(
			'users',
			'user_roles',
			new Field(
				'enabled',
				__( 'Enable Multiple User Roles', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Replace the single role dropdown with a roles checklist', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Multiple User Roles', 'all-in-one-utilities' ),
					__( 'Lets any user hold several roles at once (e.g. Editor and Shop Manager).', 'all-in-one-utilities' ),
					__( 'Replaces WordPress\'s single-role dropdown on the Add New User, Edit User, and your-own-profile pages with a checklist, and replaces the Users list table\'s "Role" column with "Roles" showing all of them.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'For safety, a user cannot change their own roles from their own profile page unless they are a network super admin -- this prevents accidentally locking yourself out.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		if ( $settings->get_value( 'users', 'user_roles', 'enabled', 0 ) ) {
			( new Feature() )->register();
		}
	}
}
