<?php
/**
 * Username Updater module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UsernameUpdater;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets administrators change a user's username directly from the Users
 * screen, with an optional email notification. Its Settings → Users tab is
 * always visible; the "Enable" field only gates whether the feature's
 * hooks (row action, subpage, form handling) are wired up.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'username_updater';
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
			'username_updater',
			__( 'Username Updater', 'all-in-one-utilities' ),
			__( 'Let administrators change a user\'s username directly from the Users screen.', 'all-in-one-utilities' ),
			10
		);

		$settings->add_field(
			'users',
			'username_updater',
			new Field(
				'enabled',
				__( 'Enable Username Updater', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Allow administrators to update usernames', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Username Updater', 'all-in-one-utilities' ),
					__( 'Adds an "Update username" action to every user in the Users list.', 'all-in-one-utilities' ),
					__( 'WordPress does not normally allow changing a username after account creation. This updates it directly and safely, and can notify the user by email.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'Changing a username does not change the user\'s login email or password.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		$settings->add_field(
			'users',
			'username_updater',
			new Field(
				'notify_by_default',
				__( 'Notify user by email', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array(
					'toggle_label' => __( 'Check the email notification box by default', 'all-in-one-utilities' ),
					'depends_on'   => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'Email notification default', 'all-in-one-utilities' ),
					__( 'Controls the default state of the "notify user" checkbox on the update form.', 'all-in-one-utilities' ),
					__( 'The administrator can still override this on a per-update basis before submitting the form.', 'all-in-one-utilities' )
				),
				20
			)
		);

		// The "Username Updated" email lives on the Emails tab; show it here
		// too, so everything about this feature is configurable in one place.
		$settings->add_mirror( 'users', 'username_updater', 'emails', 'user_emails', 'username_updated', 10 );

		if ( $settings->get_value( 'users', 'username_updater', 'enabled', 0 ) ) {
			( new Feature() )->register();
		}
	}
}
