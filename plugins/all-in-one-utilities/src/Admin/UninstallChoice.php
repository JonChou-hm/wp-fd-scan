<?php
/**
 * Ask, when the plugin is deleted, whether to keep its settings and data.
 *
 * @package WordTenance\AllInOneUtilities
 */

namespace WordTenance\AllInOneUtilities\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * On Plugins, deactivating All-in-One Utilities (its Deactivate link, or the
 * Deactivate bulk action with it ticked) first opens a dialog: if the
 * plugin is deleted later, keep its settings and data, or delete them. The
 * answer is saved in OPTION, which uninstall.php reads when WordPress
 * deletes the plugin.
 *
 * Why at deactivation: WordPress only shows "Delete" for inactive plugins,
 * and an inactive plugin's code doesn't run, so nothing can be asked at the
 * moment of deleting. Deactivating is always the step just before it, and
 * the dialog opens with the last answer selected each time.
 *
 * Deleting another way (WP-CLI, a host's panel) uses the last answer, or
 * keeps everything if there has never been one. Defining
 * AIOU_UNINSTALL_DELETE_DATA as true in wp-config.php always deletes.
 */
final class UninstallChoice {

	/**
	 * Option: 'delete' or 'keep'.
	 *
	 * @var string
	 */
	public const OPTION = 'aiou_uninstall_data';

	private const AJAX  = 'aiou_uninstall_choice';
	private const NONCE = 'aiou-uninstall-choice';

	/**
	 * Hook registration.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( self::class, 'save' ) );
	}

	/**
	 * The dialog's script and styles, on Plugins only.
	 *
	 * @param string $hook_suffix Current screen.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {

		if ( 'plugins.php' !== $hook_suffix || ! current_user_can( 'delete_plugins' ) ) {
			return;
		}

		wp_enqueue_style( 'aiou-uninstall-choice', AIOU_URL . 'assets/css/uninstall-choice.css', array(), Menu::asset_version( 'assets/css/uninstall-choice.css' ) );
		wp_enqueue_script( 'aiou-uninstall-choice', AIOU_URL . 'assets/js/uninstall-choice.js', array(), Menu::asset_version( 'assets/js/uninstall-choice.js' ), true );
		wp_localize_script(
			'aiou-uninstall-choice',
			'aiouUninstall',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::AJAX,
				'nonce'   => wp_create_nonce( self::NONCE ),
				'plugin'  => plugin_basename( AIOU_FILE ),
				'choice'  => 'delete' === get_option( self::OPTION ) ? 'delete' : 'keep',
				'forced'  => defined( 'AIOU_UNINSTALL_DELETE_DATA' ) && AIOU_UNINSTALL_DELETE_DATA,
				'i18n'    => array(
					'title'       => __( 'Deactivate All-in-One Utilities', 'all-in-one-utilities' ),
					'intro'       => __( 'Deactivating keeps everything. If you delete the plugin later, what should happen to its settings and data?', 'all-in-one-utilities' ),
					'keep'        => __( 'Keep my settings and data', 'all-in-one-utilities' ),
					'keepHelp'    => __( 'Your settings, Email Log and login history stay in the database even after you delete the plugin. Install it again and everything is as you left it.', 'all-in-one-utilities' ),
					'delete'      => __( 'Delete all settings and data', 'all-in-one-utilities' ),
					'deleteHelp'  => __( 'When you delete the plugin, every setting (including those add-ons save on its tabs), the Email Log, login history, lockouts and everything else it stored is removed. This can\'t be undone.', 'all-in-one-utilities' ),
					'untouched'   => __( 'Your posts, pages, media and users are never touched.', 'all-in-one-utilities' ),
					'forced'      => __( 'AIOU_UNINSTALL_DELETE_DATA is set in wp-config.php, so all settings and data will be deleted.', 'all-in-one-utilities' ),
					'cancel'      => __( 'Cancel', 'all-in-one-utilities' ),
					'confirmKeep' => __( 'Deactivate', 'all-in-one-utilities' ),
					'confirmAll'  => __( 'Deactivate', 'all-in-one-utilities' ),
					'saving'      => __( 'Saving your choice…', 'all-in-one-utilities' ),
					'failed'      => __( 'Your choice could not be saved, so the plugin is still active. Reload the page and try again.', 'all-in-one-utilities' ),
				),
			)
		);
	}

	/**
	 * AJAX: save the answer.
	 *
	 * @return void
	 */
	public static function save(): void {

		check_ajax_referer( self::NONCE );

		if ( ! current_user_can( 'delete_plugins' ) ) {
			wp_send_json_error( null, 403 );
		}

		$choice = isset( $_POST['choice'] ) && 'delete' === sanitize_key( wp_unslash( $_POST['choice'] ) ) ? 'delete' : 'keep';

		update_option( self::OPTION, $choice, false );

		wp_send_json_success( array( 'choice' => $choice ) );
	}
}
