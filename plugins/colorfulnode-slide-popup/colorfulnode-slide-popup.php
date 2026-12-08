<?php
/*
Plugin Name: ColorfulNode Slide Popup
Plugin URI: https://colorful-node.jp/
Description: Lightweight bottom-right slide popup for WordPress.
Version: 1.0.0
Author: Kenta Watanabe
License: GPL2+
Text Domain: colorfulnode-slide-popup
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Requires at least: 6.8
Tested up to: 7.0
Requires PHP: 8.0
*/
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/**
 * 管理画面メニュー追加
 */
function ssp_add_admin_menu() {

	add_menu_page(
		'ColorfulNode Slide Popup',
		'ColorfulNode Popup',
		'manage_options',
		'colorfulnode-slide-popup',
		'ssp_admin_page',
		'dashicons-format-image',
		80
	);

}
add_action( 'admin_menu', 'ssp_add_admin_menu' );


/**
 * CSS / JS 読み込み
 */
function ssp_enqueue_assets() {
	wp_enqueue_style(
		'ssp-popup-style',
		plugin_dir_url( __FILE__ ) . 'assets/popup.css',
		array(),
		'1.0.0'
	);
	wp_enqueue_script(
		'ssp-popup-script',
		plugin_dir_url( __FILE__ ) . 'assets/popup.js',
		array(),
		'1.0.0',
		true
	);
}
add_action( 'wp_enqueue_scripts', 'ssp_enqueue_assets' );



/**
 * Media Uploader 読み込み
 */
function ssp_admin_assets() {
    
    wp_enqueue_media();
    
    wp_enqueue_script(
        'ssp-admin-script',
        plugin_dir_url( __FILE__ ) . 'assets/admin.js',
        array( 'jquery' ),
        '1.0.0',
        true
        );
    
}
add_action( 'admin_enqueue_scripts', 'ssp_admin_assets' );


/**
 * 管理画面
 */
function ssp_admin_page() {
    
    // 保存処理
    if ( isset( $_POST['ssp_save_settings'] ) ) {
        
        check_admin_referer(
            'ssp_save_settings_action',
            'ssp_nonce_field'
            );
        
        $banner_image = isset( $_POST['ssp_banner_image'] )
        ? sanitize_text_field(
            wp_unslash( $_POST['ssp_banner_image'] )
            )
            : '';
            
            update_option(
                'ssp_banner_image',
                $banner_image
                );
            
            $banner_url = isset( $_POST['ssp_banner_url'] )
            ? esc_url_raw(
                wp_unslash( $_POST['ssp_banner_url'] )
                )
                : '';
                
                update_option(
                    'ssp_banner_url',
                    $banner_url
                    );
                
                echo '<div class="updated"><p>Settings saved.</p></div>';
    }
    
    // 現在値取得
    $banner_image = get_option( 'ssp_banner_image', '' );
    $banner_url   = get_option( 'ssp_banner_url', '' );
    
    ?>

	<div class="wrap">

		<h1>ColorfulNode Slide Popup</h1>

		<form method="post">
		<?php wp_nonce_field( 'ssp_save_settings_action', 'ssp_nonce_field' ); ?>
			<table class="form-table">
				<tr>
					<th scope="row">
						Banner Image URL
					</th>
					<td>
<input
	type="text"
	id="ssp_banner_image"
	name="ssp_banner_image"
	value="<?php echo esc_attr( $banner_image ); ?>"
	class="regular-text"
>

<button
	type="button"
	class="button"
	id="ssp-upload-button"
>
	Select Image
</button>

<button
	type="button"
	class="button"
	id="ssp-remove-button"
>
	Remove Image
</button>


<div style="margin-top:15px;">

	<img
		id="ssp-image-preview"
		src="<?php echo esc_url( $banner_image ); ?>"
		style="
			max-width:320px;
			height:auto;
			display:<?php echo empty( $banner_image ) ? 'none' : 'block'; ?>;
			border:1px solid #ddd;
			padding:5px;
			background:#fff;
		"
	>

</div>

					</td>
				</tr>
				<tr>
					<th scope="row">
						Banner Link URL
					</th>
					<td>
						<input
							type="text"
							name="ssp_banner_url"
							value="<?php echo esc_attr( $banner_url ); ?>"
							class="regular-text"
						>
					</td>
				</tr>
			</table>
			<p>
				<input
					type="submit"
					name="ssp_save_settings"
					class="button button-primary"
					value="Save Settings"
				>
			</p>
		</form>
	</div>

	<?php
}


/**
 * popup template 読み込み
 */
function ssp_render_popup() {
	include plugin_dir_path( __FILE__ ) . 'templates/popup.php';
}
add_action( 'wp_footer', 'ssp_render_popup' );