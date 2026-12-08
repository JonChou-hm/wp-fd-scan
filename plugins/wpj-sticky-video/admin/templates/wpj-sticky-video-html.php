<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>

<div class='wrap'>
    <h2><?php echo esc_html( get_admin_page_title() ); ?></h2>
    <div>
        <p class='description'>
        <?php
        echo wp_kses_post( __( '
    			Set sticky video sizing and positions below (using px, %, em, or vw).<br/>
    			Use either LEFT or RIGHT position, and then TOP or BOTTOM position. (Defaults are bottom-right.)<br/>
    			Uncheck "Generate CSS" option if you want to manually copy the CSS to your theme.<br/>
          Helpful tips.', 'wpj-sticky-video') );
        ?>
        </p>
        <br/>
    </div>
<?php
	do_action( 'save_wpjsv_settings' );
?>
    <div style="display: flex;width: 100%;">
    	<div style="width: 50%;">
    		<!-- Device Tabs -->
    		<div class="device-tabs" style="margin-bottom: 20px;">
    			<button type="button" class="button device-tab active" data-device="desktop">
    				<span class="dashicons dashicons-desktop"></span> Desktop
    			</button>
    			<button type="button" class="button device-tab" data-device="tablet">
    				<span class="dashicons dashicons-tablet"></span> Tablet
    			</button>
    			<button type="button" class="button device-tab" data-device="mobile">
    				<span class="dashicons dashicons-smartphone"></span> Mobile
    			</button>
    		</div>
    		
    		<form method="post" >
    			<!-- Desktop Settings -->
    			<div class="device-settings" id="desktop-settings">
    				<h3><?php echo esc_html__( 'Desktop Settings', 'wpj-sticky-video'); ?></h3>
    				<table class="form-table">
    				    <tbody>
    				        <tr>
                        <th scope="row">
                        	<label for="desktop_left"><?php echo esc_html__( 'Left', 'wpj-sticky-video'); ?></label>
                        </th>
                        <td>
                            <?php
                            $value = wpjsv_get_setting( 'desktop_left', '' );
                            ?>
                            <input type="text" id="desktop_left" class="regular-text" name="desktop_left" value="<?php echo esc_attr( $value ); ?>" />
                            <p class="description"><?php echo esc_html__('To display video to the left on desktop.', 'wpj-sticky-video'); ?></p>
                        </td>
                    </tr>
            <tr>
                <th scope="row">
                	<label for="right_2"><?php echo esc_html__( 'Right', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                    $value = wpjsv_get_setting( 'right_2', '' );
                    ?>
                    <input type="text" id="right_2" class="regular-text" name="right_2" value="<?php echo esc_attr( $value ); ?>" />
                    <p class="description" id="right_2-description"><?php echo esc_html__('To display video to the right.', 'wpj-sticky-video'); ?></p>

                </td>
            </tr>
            <tr>
                <th scope="row">
                	<label for="top_3"><?php echo esc_html__( 'Top', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                    $value = wpjsv_get_setting( 'top_3', '' );
                    ?>
                    <input type="text" id="top_3" class="regular-text" name="top_3" value="<?php echo esc_attr( $value ); ?>" />
                    <p class="description" id="top_3-description"><?php echo esc_html__('To display video to the top.', 'wpj-sticky-video'); ?></p>

                </td>
            </tr>
            <tr>
                <th scope="row">
                	<label for="bottom_4"><?php echo esc_html__( 'Bottom', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                    $value = wpjsv_get_setting( 'bottom_4', '20px' );
                    ?>
                    <input type="text" id="bottom_4" class="regular-text" name="bottom_4" value="<?php echo esc_attr( $value ); ?>" />
                    <p class="description" id="bottom_4-description"><?php echo esc_html__('To display video to the bottom.', 'wpj-sticky-video'); ?></p>

                </td>
            </tr>
            <tr>
                <th scope="row">
                	<label for="width_5"><?php echo esc_html__( 'Width', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                    $value = wpjsv_get_setting( 'width_5', '384px' );
                    ?>
                    <input type="text" id="width_5" class="regular-text" name="width_5" value="<?php echo esc_attr( $value ); ?>" />
                    <p class="description" id="width_5-description"><?php echo esc_html__('width of the video', 'wpj-sticky-video'); ?></p>

                </td>
            </tr>
            <tr>
                <th scope="row">
                	<label for="height_6"><?php echo esc_html__( 'Height', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                    $value = wpjsv_get_setting( 'height_6', '216px' );
                    ?>
                    <input type="text" id="height_6" class="regular-text" name="height_6" value="<?php echo esc_attr( $value ); ?>" />
                    <p class="description" id="height_6-description"><?php echo esc_html__('Height of the video', 'wpj-sticky-video'); ?></p>

                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="wpjsv_load_plugin_css"><?php echo esc_html__( 'Generate CSS', 'wpj-sticky-video'); ?></label>
                </th>
                <td>
                    <?php
                        $value = wpjsv_get_css_enabled();
                    ?>
                    <input type="checkbox" id="wpjsv_load_plugin_css" name="wpjsv_load_plugin_css" value="1" <?php echo checked( 1, $value, false ); ?>/>
                    <p class="description" id="wpjsv_load_plugin_css-description"><?php echo esc_html__('Uncheck this if you want to manually add the CSS to your theme and avoid loading the plugin CSS file.', 'wpj-sticky-video'); ?></p>
                </td>
            </tr>

    			    </tbody>
    			</table>
    		<?php
    			wp_nonce_field( 'wpjsv_save_settings', 'wpjsv_settings_nonce' );
    		?>
    		<p class="submit">
    			<input type="submit" name="submit" id="submit" class="button button-primary" value="<?php esc_attr_e( 'Save Changes', 'wpj-sticky-video'); ?>">
    		</p>
    		</form>
    	</div>
        <div style="width: 50%;">
            <p>Generated CSS Style</p>
            <div>
                <p>.video.stuck{</p>
                <?php if ( wpjsv_get_setting( 'left_1', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">left :<?php echo esc_html( wpjsv_get_setting( 'left_1', '' ) ); ?></p>
                    <?php }; ?>
                <?php if ( wpjsv_get_setting( 'right_2', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">right :<?php echo esc_html( wpjsv_get_setting( 'right_2', '' ) ); ?></p>
                    <?php }; ?>
                <?php if ( wpjsv_get_setting( 'top_3', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">top :<?php echo esc_html( wpjsv_get_setting( 'top_3', '' ) ); ?></p>
                    <?php }; ?>
                <?php if ( wpjsv_get_setting( 'bottom_4', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">bottom :<?php echo esc_html( wpjsv_get_setting( 'bottom_4', '' ) ); ?></p><?php }; ?>
                <?php if ( wpjsv_get_setting( 'width_5', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">width :<?php echo esc_html( wpjsv_get_setting( 'width_5', '' ) ); ?></p><?php }; ?>
                <?php if ( wpjsv_get_setting( 'height_6', '' ) ) { ?>
                    <p style="margin: 0;padding-left: 30px;">height :<?php echo esc_html( wpjsv_get_setting( 'height_6', '' ) ); ?></p><?php }; ?>
                <p>}</p>
            </div>
        </div>
    </div>
</div>
