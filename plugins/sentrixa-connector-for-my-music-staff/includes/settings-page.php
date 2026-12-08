<?php
/**
 * Settings -> My Music Staff admin page.
 *
 * @package Sentrixa_MMS_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the settings, section and fields.
 */
function sentrixa_mms_register_settings() {

	register_setting(
		'sentrixa_mms_settings_group',
		'sentrixa_mms_contact_email',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sentrixa_mms_sanitize_email_setting',
			'default'           => '',
		)
	);

	// wp_kses_post() would strip the <script> tag this field exists to hold, so
	// the callback below keeps only external script tags from mymusicstaff.com.
	register_setting(
		'sentrixa_mms_settings_group',
		'sentrixa_mms_widget_code',
		array(
			'type'              => 'string',
			'sanitize_callback' => 'sentrixa_mms_sanitize_widget_code',
			'default'           => '',
		)
	);

	add_settings_section(
		'sentrixa_mms_main_section',
		__( 'My Music Staff &amp; contact settings', 'sentrixa-connector-for-my-music-staff' ),
		'sentrixa_mms_main_section_intro',
		'sentrixa-mms'
	);

	add_settings_field(
		'sentrixa_mms_widget_code',
		__( 'My Music Staff widget code', 'sentrixa-connector-for-my-music-staff' ),
		'sentrixa_mms_field_widget_code',
		'sentrixa-mms',
		'sentrixa_mms_main_section'
	);

	add_settings_field(
		'sentrixa_mms_contact_email',
		__( 'Contact form recipient email', 'sentrixa-connector-for-my-music-staff' ),
		'sentrixa_mms_field_contact_email',
		'sentrixa-mms',
		'sentrixa_mms_main_section'
	);
}
add_action( 'admin_init', 'sentrixa_mms_register_settings' );

function sentrixa_mms_sanitize_email_setting( $value ) {
	$value = sanitize_text_field( $value );
	if ( $value && ! is_email( $value ) ) {
		add_settings_error(
			'sentrixa_mms_contact_email',
			'sentrixa_mms_invalid_email',
			__( 'Please enter a valid email address — the previous value has been kept.', 'sentrixa-connector-for-my-music-staff' )
		);
		return get_option( 'sentrixa_mms_contact_email', '' );
	}
	return $value;
}

function sentrixa_mms_sanitize_widget_code( $value ) {
	$value = is_string( $value ) ? trim( $value ) : '';
	if ( '' === $value ) {
		return '';
	}
	$urls = sentrixa_mms_extract_widget_urls( $value );
	if ( ! $urls ) {
		add_settings_error(
			'sentrixa_mms_widget_code',
			'sentrixa_mms_invalid_widget_code',
			__( 'The widget code was not saved: paste the script tag(s) from your My Music Staff account (they load from mymusicstaff.com). The previous value has been kept.', 'sentrixa-connector-for-my-music-staff' )
		);
		return get_option( 'sentrixa_mms_widget_code', '' );
	}
	$tags = array();
	foreach ( $urls as $url ) {
		$tags[] = '<script src="' . esc_url_raw( $url ) . '"></script>';
	}
	return implode( "\n", $tags );
}

function sentrixa_mms_main_section_intro() {
	echo '<p>' . esc_html__( 'These settings can be changed at any time without editing any theme files.', 'sentrixa-connector-for-my-music-staff' ) . '</p>';
}

function sentrixa_mms_field_widget_code() {
	$value = get_option( 'sentrixa_mms_widget_code', '' );
	printf(
		'<textarea name="sentrixa_mms_widget_code" rows="6" class="large-text code" placeholder="%s">%s</textarea>',
		esc_attr__( 'Paste the Student Portal widget code from My Music Staff here', 'sentrixa-connector-for-my-music-staff' ),
		esc_textarea( $value )
	);
	echo '<p class="description">' . wp_kses(
		__( 'Log in to My Music Staff, open <strong>Website</strong> in the left-hand menu, and copy the Student Portal / Login widget code shown there. Paste it in exactly as given — it&rsquo;s usually a single &lt;script&gt; tag. Only script tags loading from mymusicstaff.com are kept. Display it on any page with the <code>[sentrixa_mms_widget]</code> shortcode.', 'sentrixa-connector-for-my-music-staff' ),
		array(
			'strong' => array(),
			'code'   => array(),
		)
	) . '</p>';
}

function sentrixa_mms_field_contact_email() {
	$value = get_option( 'sentrixa_mms_contact_email', '' );
	printf(
		'<input type="email" class="regular-text" name="sentrixa_mms_contact_email" value="%s" placeholder="%s">',
		esc_attr( $value ),
		esc_attr( get_option( 'admin_email' ) )
	);
	echo '<p class="description">' . esc_html__( 'If your theme is built to use it, enquiries sent from the site&rsquo;s Contact page will go to this address. Leave blank to use the site&rsquo;s admin email instead.', 'sentrixa-connector-for-my-music-staff' ) . '</p>';
}

/**
 * Add the "My Music Staff" item under the Settings menu.
 */
function sentrixa_mms_add_settings_page() {
	add_options_page(
		__( 'Sentrixa Connector for My Music Staff', 'sentrixa-connector-for-my-music-staff' ),
		__( 'My Music Staff', 'sentrixa-connector-for-my-music-staff' ),
		'manage_options',
		'sentrixa-mms',
		'sentrixa_mms_render_settings_page'
	);
}
add_action( 'admin_menu', 'sentrixa_mms_add_settings_page' );

function sentrixa_mms_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Sentrixa Connector for My Music Staff', 'sentrixa-connector-for-my-music-staff' ); ?></h1>
		<form action="options.php" method="post">
			<?php
			settings_fields( 'sentrixa_mms_settings_group' );
			do_settings_sections( 'sentrixa-mms' );
			submit_button( __( 'Save settings', 'sentrixa-connector-for-my-music-staff' ) );
			?>
		</form>
	</div>
	<?php
}
