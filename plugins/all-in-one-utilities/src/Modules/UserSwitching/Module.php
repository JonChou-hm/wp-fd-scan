<?php
/**
 * User Switching module registration.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Modules\UserSwitching;

use WordTenance\AllInOneUtilities\Admin\Settings\Doc;
use WordTenance\AllInOneUtilities\Admin\Settings\Field;
use WordTenance\AllInOneUtilities\Modules\ModuleInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings → Users → "Switch to User": lets an administrator log in as
 * any user they're allowed to edit, see the site exactly as that user
 * does, and switch straight back -- no passwords involved.
 */
final class Module implements ModuleInterface {

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return 'user_switching';
	}

	/**
	 * {@inheritDoc}
	 */
	public function register(): void {

		$settings = aiou()->settings();

		$settings->add_section(
			'users',
			'user_switching',
			__( 'Switch to User', 'all-in-one-utilities' ),
			__( 'Let administrators switch to any user\'s account to see the site as they do, then switch back with one click.', 'all-in-one-utilities' ),
			35
		);

		$settings->add_field(
			'users',
			'user_switching',
			new Field(
				'enabled',
				__( 'Enable user switching', 'all-in-one-utilities' ),
				'checkbox',
				0,
				array( 'toggle_label' => __( 'Add "Switch to" links for administrators', 'all-in-one-utilities' ) ),
				null, // sanitize.
				new Doc(
					__( 'Switch to User', 'all-in-one-utilities' ),
					__( 'Adds a "Switch to" link to each user in Users → All Users and on their profile. Clicking it logs you in as that user; a bar at the bottom of every page lets you switch back.', 'all-in-one-utilities' ),
					__( 'Only administrators can switch, and only to users they are allowed to edit. No password is needed or revealed. Your own login is kept safe while you are switched: switching back restores it, and logging out while switched ends both sessions. Switching does not count as the user logging in, so their "Last Login" stays unchanged.', 'all-in-one-utilities' ),
					array(), // examples.
					array( __( 'While switched, everything you do is done as that user -- orders, comments and profile changes are saved under their account.', 'all-in-one-utilities' ) )
				),
				10
			)
		);

		$settings->add_field(
			'users',
			'user_switching',
			new Field(
				'redirect',
				__( 'After switching, go to', 'all-in-one-utilities' ),
				'select',
				'home',
				array(
					'choices'    => array(
						'home'  => __( 'The site\'s home page', 'all-in-one-utilities' ),
						'admin' => __( 'The user\'s dashboard (wp-admin)', 'all-in-one-utilities' ),
					),
					'depends_on' => 'enabled',
				),
				null, // sanitize.
				new Doc(
					__( 'After switching', 'all-in-one-utilities' ),
					__( 'Where you land once you are logged in as the user. Users who can\'t use wp-admin (e.g. WooCommerce customers) are sent on to their account page by WooCommerce itself.', 'all-in-one-utilities' )
				),
				20
			)
		);

		if ( $settings->get_value( 'users', 'user_switching', 'enabled', 0 ) ) {
			( new Feature() )->register();
		}
	}
}
