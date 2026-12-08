<?php
/**
 * Plugin settings page.
 *
 * @package SuiteWaveLabs\BoostBump
 */

namespace SuiteWaveLabs\BoostBump\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SettingsPage
 */
class SettingsPage {

	/**
	 * Admin page slug.
	 */
	const PAGE_SLUG = 'boostbump-settings';

	/**
	 * Settings API option group.
	 */
	const OPTION_GROUP = 'boostbump_settings';

	/**
	 * Option read by uninstall.php: 'yes' deletes all plugin data on uninstall.
	 */
	const DELETE_DATA_OPTION = 'boostbump_delete_data_on_uninstall';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Priority 20 places the page after "Analytics & ROI" in the menu.
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register submenu under BoostBump CPT.
	 */
	public function register_menu() {
		add_submenu_page(
			'edit.php?post_type=' . OfferPostType::POST_TYPE,
			__( 'BoostBump Settings', 'boostbump-for-woocommerce' ),
			__( 'Settings', 'boostbump-for-woocommerce' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Register the setting, section and field.
	 */
	public function register_settings() {
		register_setting(
			self::OPTION_GROUP,
			self::DELETE_DATA_OPTION,
			array(
				'type'              => 'string',
				'default'           => 'no',
				'sanitize_callback' => array( $this, 'sanitize_yes_no' ),
				'show_in_rest'      => false,
			)
		);

		add_settings_section(
			'boostbump_data',
			__( 'Data', 'boostbump-for-woocommerce' ),
			'__return_false',
			self::PAGE_SLUG
		);

		add_settings_field(
			self::DELETE_DATA_OPTION,
			__( 'Delete data on uninstall', 'boostbump-for-woocommerce' ),
			array( $this, 'render_delete_data_field' ),
			self::PAGE_SLUG,
			'boostbump_data',
			array( 'label_for' => self::DELETE_DATA_OPTION )
		);
	}

	/**
	 * Sanitize a checkbox value to 'yes' or 'no'.
	 *
	 * @param mixed $value Submitted value (null when the box is unticked).
	 * @return string
	 */
	public function sanitize_yes_no( $value ) {
		return 'yes' === $value ? 'yes' : 'no';
	}

	/**
	 * Render the "Delete data on uninstall" checkbox.
	 */
	public function render_delete_data_field() {
		$value = get_option( self::DELETE_DATA_OPTION, 'no' );
		?>
		<label>
			<input type="checkbox" id="<?php echo esc_attr( self::DELETE_DATA_OPTION ); ?>" name="<?php echo esc_attr( self::DELETE_DATA_OPTION ); ?>" value="yes" <?php checked( 'yes', $value ); ?> />
			<?php esc_html_e( 'Delete all offers and analytics when BoostBump is deleted', 'boostbump-for-woocommerce' ); ?>
		</label>
		<p class="description">
			<?php esc_html_e( 'Applies only when you delete the plugin from the Plugins screen. Deactivating never removes data. Deleted data cannot be recovered.', 'boostbump-for-woocommerce' ); ?>
		</p>
		<?php
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<?php settings_errors(); ?>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::PAGE_SLUG );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}
}
