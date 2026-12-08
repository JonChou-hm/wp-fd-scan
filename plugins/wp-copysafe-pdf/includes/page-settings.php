<?php

defined('ABSPATH') or exit;

class WPCSP_Page_Settings {

	public function __construct()
	{
		add_action('admin_menu', [$this, 'add_menus']);
	}

	public function add_menus()
	{
		add_submenu_page(
			'wpcsp_list',
			__('CopySafe PDF Settings', 'wp-copysafe-pdf'),
			__('Settings', 'wp-copysafe-pdf'),
			'publish_posts',
			'wpcsp_settings',
			[$this, 'page_settings']
		);
	}

	public function page_settings()
	{
		$msg = '';
		$wp_upload_dir = wp_upload_dir();
		$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);
		$upload_path = '';

		$allow_windows = 'yes';
		$allow_mac = 'yes';
		$allow_ios = 'yes';
		$allow_linux = 'yes';
		$allow_android = 'yes';
		$allow_remote = 'yes';

		$version_mac = '';
		$version_ios = '';
		$version_linux = '';
		$version_android = '';
		$version_windows = '';

		if( ! empty($_POST))
		{
			if(isset($_POST['wpcsp_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wpcsp_wpnonce'])), 'wpcsp_settings'))
			{
				$wpcsp_options = get_option('wpcsp_settings');
				extract($_POST, EXTR_OVERWRITE);

				if( ! isset($_POST['allow_windows'])) {
					$allow_windows = 'no';
				}

				if( ! isset($_POST['allow_mac'])) {
					$allow_mac = 'no';
				}
				
				if( ! isset($_POST['allow_ios'])) {
					$allow_ios = 'no';
				}
				
				if( ! isset($_POST['allow_linux'])) {
					$allow_linux = 'no';
				}
				
				if( ! isset($_POST['allow_android'])) {
					$allow_android = 'no';
				}

				if (!$upload_path) {
					$upload_path = 'copysafe-pdf/';
				}
				else {
					$upload_path = sanitize_text_field($upload_path);
				}

				$upload_path = str_replace("\\", "/", stripcslashes($upload_path));
				if (substr($upload_path, -1) != "/") {
					$upload_path .= "/";
				}

				$wpcsp_options['settings'] = [
					'upload_path' => $upload_path,
					'mode' => $mode,
					'language' => sanitize_text_field($language),
					'background' => $background,
					'allow_windows' => $allow_windows == 'yes' ? 'yes' : 'no',
					'allow_mac' => $allow_mac == 'yes' ? 'yes' : 'no',
					'allow_ios' => $allow_ios == 'yes' ? 'yes' : 'no',
					'allow_linux' => $allow_linux == 'yes' ? 'yes' : 'no',
					'allow_android' => $allow_android == 'yes' ? 'yes' : 'no',
					'allow_remote' => $allow_remote == 'yes' ? 'yes' : 'no',
					'version_windows' => sanitize_text_field($version_windows),
					'version_mac' => sanitize_text_field($version_mac),
					'version_ios' => sanitize_text_field($version_ios),
					'version_linux' => sanitize_text_field($version_linux),
					'version_android' => sanitize_text_field($version_android),
				];

				$max_upload_size = wp_max_upload_size();
				if ( ! $max_upload_size )
				{
					$max_upload_size = 0;
				}

				$wpcsp_options['settings']['max_size'] = esc_html(size_format($max_upload_size));

				$upload_path = $wp_upload_dir_path . '/' . $upload_path;
				if( ! is_dir($upload_path))
				{
					wp_mkdir_p($upload_path);
				}

				update_option('wpcsp_settings', $wpcsp_options);
				$msg = '<div class="updated"><p><strong>' . esc_html(__('Settings Saved', 'wp-copysafe-pdf')) . '</strong></p></div>';
			}
		}

		$wpcsp_options = get_option('wpcsp_settings');
		if ($wpcsp_options["settings"]) {
			extract($wpcsp_options["settings"], EXTR_OVERWRITE);
		}

		$upload_dir = $wp_upload_dir_path . '/' . $upload_path;

		if (!is_dir($upload_dir)) {
			$msg = '<div class="updated"><p><strong>' . esc_html(__('Upload directory doesn\'t exist.', 'wp-copysafe-pdf')) . '</strong></p></div>';
		}

		$mode_select =
			'<option value="licensed">Active</option>
			<option value="debug">Debug Mode</option>
			<option value="demo">Placeholder</option>';
		$mode_select = str_replace('value="' . $mode . '"', 'value="' . $mode . '" selected', $mode_select);

		$language_options = wpcsp_instance()->data->getLanguageOptions();
?>
    <style type="text/css">#wpcsp_page_setting img {cursor: pointer;}</style>
    <div class="wrap">
        <div class="icon32" id="icon-settings"><br/></div>
        <?php echo wp_kses($msg, wpcsp_instance()->settings->kses_allowed_options()); ?>
        <h2>Default Settings</h2>

        <div class="card">
            <h3><?php echo esc_html__('CopySafe PDF - Setup Guide', 'wp-copysafe-pdf'); ?></h3>
            <a href="https://youtu.be/7cLup37p6wg" target="_blank" class="button"><?php echo esc_html__('Usage Video', 'wp-copysafe-pdf'); ?></a>
            <a href="https://artistscope.com/docs/CopySafePDF_WordPress_Installation.pdf" target="_blank" class="button"><?php echo esc_html__('Instruction PDF', 'wp-copysafe-pdf'); ?></a>
        </div>

        <form action="" method="post">
          <?php echo wp_kses(wp_nonce_field('wpcsp_settings', 'wpcsp_wpnonce'), wpcsp_instance()->settings->kses_allowed_options()); ?>
            <table cellpadding='1' cellspacing='0' border='0' id='wpcsp_page_setting'>
                <tbody>
                <tr><td colspan="5">&nbsp;</td></tr>
                <tr class="wpcsp-section-title">
                    <td colspan="5"><h2 class="title"><?php esc_html_e('Default settings applied to all protected PDF pages:', 'wp-copysafe-pdf'); ?></h2></td>
                </tr>
                <tr><td colspan="5">&nbsp;</td></tr>
                <tr>
                    <td width="50">&nbsp;</td>
                    <td width="30"><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Path to the upload folder for PDF.', 'wp-copysafe-pdf'); ?>">
                    <td><?php esc_attr_e('Upload Folder:', 'wp-copysafe-pdf'); ?></td>
                    <td><input value="<?php echo esc_attr($upload_path); ?>"
                                            name="upload_path"
                                            class="regular-text code"
                                            type="text"><br />
                        <?php esc_html_e("Only specify the folder name. It will be located in site's upload directory,", 'wp-copysafe-pdf');?> <?php echo esc_attr($wp_upload_dir_path); ?>.
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Set the mode to use. Use Licensed if you have licensed images. Otherwise set for Demo or Debug mode.', 'wp-copysafe-pdf'); ?>"></td>
                    <td><?php esc_html_e('Mode', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <select name="mode">
                        <?php echo wp_kses($mode_select, wpcsp_instance()->settings->kses_allowed_options()); ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src='<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png' alt="<?php esc_attr_e('Set the language that is used in the viewer toolbar and messages. Default is English.', 'wp-copysafe-pdf'); ?>">
                    <td><?php esc_html_e('Language:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <select name="language">
                            <?php foreach($language_options as $key => $value) : ?>
                            <option value="<?php echo esc_attr($key); ?>"<?php echo $key == $language ? ' selected' : ''; ?>><?php echo esc_html($value); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src='<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png' alt="<?php esc_attr_e('Set the color for the unused space in the PDF viewer.', 'wp-copysafe-pdf'); ?>"></td>
                    <td><?php esc_html_e('Page color:', 'wp-copysafe-pdf'); ?></td>
                    <td><input value="<?php echo esc_attr($background); ?>" name="background" type="text" size="8"></td>
                </tr>
                <tr><td colspan="5">&nbsp;</td></tr>
                <tr class="wpcsp-section-title">
                    <td colspan="5"><h2 class="title"><?php esc_html_e('Operating system allowed', 'wp-copysafe-pdf'); ?></h2></td>
                </tr>
                <tr><td colspan="5">&nbsp;</td></tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Allow visitors using Windows OS to access this page.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow Windows:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <div>
                            <input name="allow_windows" type="checkbox" value="yes"<?php echo $allow_windows == 'yes' ? ' checked' : ''; ?> />
                            <input type="text" size="8"
                                name="version_windows"
                                placeholder="<?php echo esc_attr(WPCSP_WINDOWS_BROWSER_VERSION); ?>"
                                value="<?php echo esc_attr($version_windows ? $version_windows : WPCSP_WINDOWS_BROWSER_VERSION); ?>" />
                            <span><?php esc_html_e('Min. Version', 'wp-copysafe-pdf'); ?></span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Allow visitors using Mac OS to access this page.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow Mac OSX:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <div>
                            <input name="allow_mac" type="checkbox" value="yes"<?php echo $allow_mac == 'yes' ? ' checked' : ''; ?> />
                            <input type="text" size="8"
                                name="version_mac"
                                placeholder="<?php echo esc_attr(WPCSP_MAC_MIN_BROWSER_VERSION); ?>"
                                value="<?php echo esc_attr($version_mac ? $version_mac : WPCSP_MAC_MIN_BROWSER_VERSION); ?>" />
                            <span><?php esc_html_e('Min. Version', 'wp-copysafe-pdf'); ?></span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Allow visitors using Android to access this page.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow Android:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <div>
                            <input name="allow_android" type="checkbox" value="yes"<?php echo $allow_android == 'yes' ? ' checked' : ''; ?> />
                            <input type="text" size="8"
                                name="version_android"
                                placeholder="<?php echo esc_attr(WPCSP_ANDROID_MIN_BROWSER_VERSION); ?>"
                                value="<?php echo esc_attr($version_android ? $version_android : WPCSP_ANDROID_MIN_BROWSER_VERSION); ?>" />
                            <span><?php esc_html_e('Min. Version', 'wp-copysafe-pdf'); ?></span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Allow visitors using iOS to access this page.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow iOS:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <div>
                            <input name="allow_ios" type="checkbox" value="yes"<?php echo $allow_ios == 'yes' ? ' checked' : ''; ?> />
                            <input type="text" size="8"
                                name="version_ios"
                                placeholder="<?php echo esc_attr(WPCSP_IOS_MIN_BROWSER_VERSION); ?>"
                                value="<?php echo esc_attr($version_ios ? $version_ios : WPCSP_IOS_MIN_BROWSER_VERSION); ?>" />
                            <span><?php esc_html_e('Min. Version', 'wp-copysafe-pdf'); ?></span>
                        </div>
                    </td>
                </tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Allow visitors using Linux OS to access this page.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow Linux:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <div>
                            <input name="allow_linux" type="checkbox" value="yes"<?php echo $allow_linux == 'yes' ? ' checked' : ''; ?> />
                            <input type="text" size="8"
                                name="version_linux"
                                placeholder="<?php echo esc_attr(WPCSP_LINUX_MIN_BROWSER_VERSION); ?>"
                                value="<?php echo esc_attr($version_linux ? $version_linux : WPCSP_LINUX_MIN_BROWSER_VERSION); ?>" />
                            <span><?php esc_html_e('Min. Version', 'wp-copysafe-pdf'); ?></span>
                        </div>
                    </td>
                </tr>
                <tr><td colspan="5"><hr /></td></tr>
                <tr>
                    <td>&nbsp;</td>
                    <td><img src="<?php echo esc_attr(WPCSP_PLUGIN_URL); ?>images/help-24-30.png" alt="<?php esc_attr_e('Prevent viewing by remote or virtual computers when the class image loads.', 'wp-copysafe-pdf'); ?>" /></td>
                    <td><?php esc_html_e('Allow Remote:', 'wp-copysafe-pdf'); ?></td>
                    <td>
                        <select name="allow_remote">
                            <option value="yes"><?php esc_html_e('Yes', 'wp-copysafe-pdf'); ?></option>
                            <option value="no"<?php echo $allow_remote == 'no' ? ' selected' : ''; ?>><?php esc_html_e('No', 'wp-copysafe-pdf'); ?></option>
                        </select>
                    </td>
                </tr>
                </tbody>
            </table>
            <p class="submit">
                <input type="submit" value="Save Settings"
                       class="button-primary" id="submit" name="submit">
            </p>
        </form>
        <div class="clear"></div>
    </div>
    <div class="clear"></div>
    <script type='text/javascript'>
      jQuery(document).ready(function () {
        jQuery("#wpcsp_page_setting img").click(function () {
          alert(jQuery(this).attr("alt"));
        });
      });
    </script>
<?php
	}
}