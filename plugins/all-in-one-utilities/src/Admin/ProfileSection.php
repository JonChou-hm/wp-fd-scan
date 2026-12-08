<?php
/**
 * The plugin's blocks on the Profile / Edit User / Add User screens.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

use WordTenance\AllInOneUtilities\Admin\Settings\SettingsPage;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes everything this plugin family adds to a user's profile screen
 * stand out the way sections do on the Settings screen: each block is
 * drawn as a rounded section, tinted in its plugin's color, with that
 * plugin's badge on its heading.
 *
 * A feature adds its renderer through `add()` instead of `add_action()`:
 *
 *     ProfileSection::add( 'edit_user_profile', array( $this, 'render' ), 'pro', 40 );
 *
 * Every block added this way is drawn together, in its `$order`.
 * The renderer's own markup is untouched -- `wrap()` buffers it, and if it
 * printed nothing (e.g. the viewer may not use the feature), nothing is
 * shown. Also loads the plugin's stylesheet on those screens.
 */
final class ProfileSection {

	/**
	 * Screens the blocks appear on.
	 */
	private const SCREENS = array( 'profile.php', 'user-edit.php', 'user-new.php' );

	/**
	 * Blocks added with add(), per hook: list of [order, sequence, callback].
	 *
	 * @var array<string,array<int,array{0:int,1:int,2:\Closure}>>
	 */
	private static $blocks = array();

	/**
	 * Add a block to a profile-screen hook. All blocks added this way are
	 * drawn together, one after another, in `$order` -- so the plugin's
	 * blocks always sit in one place on the screen, whichever plugin or
	 * module registered first.
	 *
	 * @param string   $hook   'show_user_profile', 'edit_user_profile' or 'user_new_form'.
	 * @param callable $render The block's renderer (receives the hook's argument).
	 * @param string   $owner  'free', 'pro', 'woo' or 'tools'.
	 * @param int      $order  Position in the group (lower first).
	 * @return void
	 */
	public static function add( string $hook, callable $render, string $owner = 'free', int $order = 50 ): void {

		if ( ! isset( self::$blocks[ $hook ] ) ) {
			self::$blocks[ $hook ] = array();
			add_action(
				$hook,
				static function ( $arg = null ) use ( $hook ): void {
					$blocks = self::$blocks[ $hook ];
					usort(
						$blocks,
						static function ( array $a, array $b ): int {
							return array( $a[0], $a[1] ) <=> array( $b[0], $b[1] );
						}
					);
					foreach ( $blocks as $block ) {
						( $block[2] )( $arg );
					}
				}
			);
		}

		self::$blocks[ $hook ][] = array( $order, count( self::$blocks[ $hook ] ), self::wrap( $render, $owner ) );
	}

	/**
	 * Whether the stylesheet hook is in place.
	 *
	 * @var bool
	 */
	private static $hooked = false;

	/**
	 * A profile-screen callback that draws $render's output as a section.
	 *
	 * @param callable $render Original callback (receives the hook's arguments).
	 * @param string   $owner  'free', 'pro', 'woo' or 'tools'.
	 * @return \Closure
	 */
	public static function wrap( callable $render, string $owner = 'free' ): \Closure {

		self::enqueue_styles();

		return static function ( ...$args ) use ( $render, $owner ): void {

			ob_start();
			$render( ...$args );
			$html = (string) ob_get_clean();

			if ( '' === trim( $html ) ) {
				return;
			}

			// The owner's badge goes on the block's first heading.
			if ( 'free' !== $owner ) {
				ob_start();
				SettingsPage::render_owner_badge( $owner );
				$badge = (string) ob_get_clean();
				$html  = (string) preg_replace( '#</(h2|h3)>#', $badge . '</$1>', $html, 1 );
			}

			printf(
				'<div class="aiou-profile-section aiou-owner--%1$s">%2$s</div>',
				esc_attr( $owner ),
				$html // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the feature's own, already-escaped markup.
			);
		};
	}

	/**
	 * A short line under a block's heading naming the setting that added
	 * it, with a link to that setting's section, for admins who can change it.
	 *
	 * @param string $setting The setting's name, e.g. "Multiple User Roles".
	 * @param string $tab     Settings tab id.
	 * @param string $section Section id on that tab.
	 * @return void
	 */
	public static function source_note( string $setting, string $tab, string $section ): void {

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$url = admin_url( 'admin.php?page=' . Menu::SLUG . '-settings&tab=' . rawurlencode( $tab ) ) . '#aiou-section-' . rawurlencode( $section );
		?>
		<p class="aiou-profile-section__note">
			<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			<span>
				<?php
				printf(
					/* translators: 1: setting name, 2: link to that setting */
					esc_html__( 'Shown because "%1$s" is on. You can turn it off in %2$s.', 'all-in-one-utilities' ),
					esc_html( $setting ),
					'<a href="' . esc_url( $url ) . '">' . esc_html__( 'All-In-One Utilities settings', 'all-in-one-utilities' ) . '</a>'
				);
				?>
			</span>
		</p>
		<?php
	}

	/**
	 * Load the plugin's stylesheet on the profile screens (once). Also for
	 * features that add a row to core's own tables instead of a block.
	 *
	 * @return void
	 */
	public static function enqueue_styles(): void {

		if ( self::$hooked ) {
			return;
		}

		self::$hooked = true;

		add_action(
			'admin_enqueue_scripts',
			static function ( string $hook_suffix ): void {
				if ( in_array( $hook_suffix, self::SCREENS, true ) ) {
					wp_enqueue_style( 'aiou-admin', AIOU_URL . 'assets/css/admin.css', array(), Menu::asset_version( 'assets/css/admin.css' ) );
				}
			}
		);
	}
}
