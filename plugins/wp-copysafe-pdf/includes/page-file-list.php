<?php

defined('ABSPATH') or exit;

class WPCSP_Page_File_List {

	public function __construct()
	{
		add_action('admin_menu', [$this, 'add_menus']);
	}

	public function add_menus()
	{
		add_submenu_page(
			'wpcsp_list',
			__('CopySafe PDF List Files', 'wp-copysafe-pdf'),
			__('List Files', 'wp-copysafe-pdf'),
			'publish_posts',
			'wpcsp_list',
			[$this, 'page_list']
		);
	}

	public function page_list()
	{
		$msg = '';
		$table = '';
		$files = wpcsp_instance()->common->get_uploaded_files();

		if( ! empty($_POST))
		{
			if (isset($_POST['wpcopysafepdf_wpnonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['wpcopysafepdf_wpnonce'])), 'wpcopysafepdf_settings'))
			{
				$wpcsp_options = get_option('wpcsp_settings');

				$wp_upload_dir = wp_upload_dir();
				$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);

				if (!empty($wpcsp_options['settings']['upload_path'])) {
					$target_dir = $wp_upload_dir_path . '/' . $wpcsp_options['settings']['upload_path'];
				} else {
					$target_dir = $wp_upload_dir_path;
				}

				$pdf_name = isset($_FILES["copysafe-pdf-class"]["name"]) ? sanitize_text_field(wp_unslash($_FILES["copysafe-pdf-class"]["name"])) : '';

				$target_file = $target_dir . basename($pdf_name);
				$uploadOk    = 1;
				$file_type   = strtolower(pathinfo($target_file, PATHINFO_EXTENSION));

				// Check if image file is a actual image or fake image
				if (isset($_POST["copysafe-pdf-class-submit"]))
				{
					// Allow only .class file formats
					if ($pdf_name == "")
					{
						$msg .= '<div class="error"><p><strong>' . esc_html(__('Please upload file to continue.', 'wp-copysafe-pdf')) . '</strong></p></div>';
						$uploadOk = 0;
					}
					else if ($file_type != "class")
					{
						$msg .= '<div class="error"><p><strong>' . esc_html(__('Sorry, only .class files are allowed.', 'wp-copysafe-pdf')) . '</strong></p></div>';
						$uploadOk = 0;
					}
					
					// Check if $uploadOk is set to 0 by an error
					if ($uploadOk == 0)
					{
						$msg .= '<div class="error"><p><strong>' . esc_html(__('Sorry, your file was not uploaded.', 'wp-copysafe-pdf')) . '</strong></p></div>';
						// if everything is ok, try to upload file
					}
					else
					{
						$file_data_keys = [
							'name',
							'tmp_name',
							'size',
							'error',
							'type',
						];
						$file_data = [];
						foreach($file_data_keys as $file_data_key)
						{
							$file_data[$file_data_key] =
								isset($_FILES['copysafe-pdf-class'][$file_data_key]) ?
									sanitize_text_field($_FILES['copysafe-pdf-class'][$file_data_key]) : '';
						}

						//Register path override
						add_filter('upload_dir', [wpcsp_instance()->common, 'upload_dir']);

						//Move file
						$movefile = wp_handle_upload($file_data, [
							'test_form' => false,
							'test_type' => false,
							'mimes' => [
								'class' => 'application/octet-stream'
							],
						]);

						//Remove path override
						remove_filter('upload_dir', [wpcsp_instance()->common, 'upload_dir']);

						if($movefile && ! isset($movefile['error']))
						{
							$text_the_file = sprintf(
								/* translators: %1s: file name, %2s: base url */
								__('The file %1$s has been uploaded. Click <a href="%2$s/wp-admin/admin.php?page=wpcsp_list">here</a> to update below list.', 'wp-copysafe-pdf'),
								basename($pdf_name),
								get_site_url()
							);
							
							$msg .= '<div class="updated"><p><strong>' . wp_kses($text_the_file, wpcsp_instance()->settings->kses_allowed_options()) . '</strong></p></div>';
						}
						else
						{
							$msg .= '<div class="error"><p><strong>' . esc_html(__('Sorry, there was an error uploading your file. Check write permissions on the upload folder.', 'wp-copysafe-pdf')) . '</strong></p></div>';
						}
					}
				}
			}
		}

		if ( ! empty($files))
		{
			foreach ($files as $file)
			{
				$bare_url = 'admin.php?page=wpcsp_list&cspfilename=' . $file["filename"] . '&action=cspdel';

				$complete_url = wp_nonce_url($bare_url, 'cspdel', 'cspdel_nonce');

				$link = "<div class='row-actions'>
						<span><a href='" . esc_attr($complete_url) . "' title=''>Delete</a></span>
					</div>";
				
				// prepare table row
				$table .= "<tr><td></td><td>" . esc_html($file["filename"]) . " {$link}</td><td>" . esc_html($file["filesize"]) . "</td><td>" . esc_html($file["filedate"]) . "</td></tr>";
			}
		}


		if (!$table) {
			$table .= '<tr><td colspan="3">' . esc_html(__('No file uploaded yet.', 'wp-copysafe-pdf')) . '</td></tr>';
		}

		$wpcsp_options = get_option('wpcsp_settings');
		if ($wpcsp_options["settings"])
		{
			extract($wpcsp_options["settings"], EXTR_OVERWRITE);
		}

		$wp_upload_dir      = wp_upload_dir();
		$wp_upload_dir_path = str_replace("\\", "/", $wp_upload_dir['basedir']);
		$upload_dir         = $wp_upload_dir_path . '/' . $upload_path;

		$display_upload_form = !is_dir($upload_dir) ? FALSE : TRUE;

		if (!$display_upload_form) {
			$msg = '<div class="updated"><p><strong>' . __('Upload directory doesn\'t exist. Please configure upload directory to upload class files.', 'wp-copysafe-pdf') . '</strong></p></div>';
		}
?>
    <div class="wrap">
        <div class="icon32" id="icon-file"><br/></div>
        <?php echo wp_kses($msg, wpcsp_instance()->settings->kses_allowed_options()); ?>
        <h2>List PDF Class Files</h2>
        <?php if ($display_upload_form): ?>
            <form action="" method="post" enctype="multipart/form-data">
                <?php echo wp_kses(wp_nonce_field('wpcopysafepdf_settings', 'wpcopysafepdf_wpnonce'), wpcsp_instance()->settings->kses_allowed_options()); ?>
                <input type="file" name="copysafe-pdf-class" value=""/>
                <input type="submit" name="copysafe-pdf-class-submit" value="Upload"/>
            </form>
        <?php endif; ?>
        <div id="col-container" style="width:700px;">
            <div class="col-wrap">
                <h3>Uploaded PDF Class Files</h3>
                <table class="wp-list-table widefat">
                    <thead>
                    <tr>
                        <th width="5px">&nbsp;</th>
                        <th>File</th>
                        <th>Size</th>
                        <th>Date</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php echo wp_kses($table, wpcsp_instance()->settings->kses_allowed_options()); ?>
                    </tbody>
                    <tfoot>
                    <tr>
                        <th>&nbsp;</th>
                        <th>File</th>
                        <th>Size</th>
                        <th>Date</th>
                    </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        <div class="clear"></div>
    </div>
<?php
	}
}
