<?php
// disable direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// add admin options page
function daquote_menu_page() {
	add_options_page( esc_html__( 'Display a Quote', 'display-a-quote' ), esc_html__( 'Display a Quote', 'display-a-quote' ), 'manage_options', 'daquote', 'daquote_options_page' );
}
add_action( 'admin_menu', 'daquote_menu_page' );

// add admin settings and such
function daquote_admin_init() {
	add_settings_section( 'daquote-section', esc_html__( 'Settings', 'display-a-quote' ), '', 'daquote' );

	add_settings_field( 'daquote-field-1', esc_html__( 'Uninstall', 'display-a-quote' ), 'daquote_field_callback_1', 'daquote', 'daquote-section' );
	register_setting( 'daquote-options', 'daquote-setting-1', array( 'sanitize_callback' => 'sanitize_key' ) );

	add_settings_field( 'daquote-field-2', esc_html__( 'Quote categories', 'display-a-quote' ), 'daquote_field_callback_2', 'daquote', 'daquote-section' );
	register_setting( 'daquote-options', 'daquote-setting-2', array( 'sanitize_callback' => 'sanitize_key' ) );

	add_settings_field( 'daquote-field-3', esc_html__( 'Date', 'display-a-quote' ), 'daquote_field_callback_3', 'daquote', 'daquote-section' );
	register_setting( 'daquote-options', 'daquote-setting-3', array( 'sanitize_callback' => 'sanitize_key' ) );

	add_settings_field( 'daquote-field-4', esc_html__( 'Quote author', 'display-a-quote' ), 'daquote_field_callback_4', 'daquote', 'daquote-section' );
	register_setting( 'daquote-options', 'daquote-setting-4', array( 'sanitize_callback' => 'sanitize_key' ) );
}
add_action( 'admin_init', 'daquote_admin_init' );

// field callbacks
function daquote_field_callback_1() {
	$value = get_option( 'daquote-setting-1' );
	?>
	<input type="hidden" name="daquote-setting-1" value="no">
	<label><input type="checkbox" name="daquote-setting-1" <?php checked( esc_attr( $value ), 'yes' ); ?> value="yes"> <?php esc_html_e( 'Do not delete quotes and plugin settings from the database.', 'display-a-quote' ); ?></label>
	<?php
}

function daquote_field_callback_2() {
	$value = get_option( 'daquote-setting-2' );
	?>
	<input type="hidden" name="daquote-setting-2" value="no">
	<label><input type="checkbox" name="daquote-setting-2" <?php checked( esc_attr( $value ), 'yes' ); ?> value="yes"> <?php esc_html_e( 'Disable column in dashboard.', 'display-a-quote' ); ?></label>
	<?php
}

function daquote_field_callback_3() {
	$value = get_option( 'daquote-setting-3' );
	?>
	<input type="hidden" name="daquote-setting-3" value="no">
	<label><input type="checkbox" name="daquote-setting-3" <?php checked( esc_attr( $value ), 'yes' ); ?> value="yes"> <?php esc_html_e( 'Disable column in dashboard.', 'display-a-quote' ); ?></label>
	<?php
}

function daquote_field_callback_4() {
	$value = get_option( 'daquote-setting-4' );
	?>
	<input type="hidden" name="daquote-setting-4" value="no">
	<label><input type="checkbox" name="daquote-setting-4" <?php checked( esc_attr( $value ), 'yes' ); ?> value="yes"> <?php esc_html_e( 'Hide quote author in frontend.', 'display-a-quote' ); ?></label>
	<?php
}

// display admin options page
function daquote_options_page() {
?>
<div class="wrap">
	<h1><?php esc_html_e( 'Display a Quote', 'display-a-quote' ); ?></h1>
	<form action="options.php" method="POST">
		<?php settings_fields( 'daquote-options' );
		do_settings_sections( 'daquote' );
		submit_button(); ?>
	</form>
	<p><?php esc_html_e( 'You can also use attributes to customize your quote display.', 'display-a-quote' ); ?></p>
	<p><?php esc_html_e( 'For info and available attributes', 'display-a-quote' ); ?> <?php echo '<a href="https://wordpress.org/plugins/display-a-quote" rel="noopener noreferrer" target="_blank">'.esc_html__( 'click here', 'display-a-quote' ).'</a>'; ?>.</p>
</div>
<?php
}
