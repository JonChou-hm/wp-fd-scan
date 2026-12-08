<?php

defined('ABSPATH') or exit;

class WPCSP_Common {

	public function check_artisbrowser_version()
	{
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
	
		if (strpos($user_agent, 'ArtisBrowser') === false && strpos($user_agent, 'ArtisReader') === false)
		{
			$ref_url = get_permalink(get_the_ID());
			?>
			<script>
			document.location = '<?php echo esc_js(WPCSP_DOWNLOAD_URL . "?ref=". urlencode($ref_url)); ?>';
			</script>
			<?php
			exit;
		}
	}

	public function get_parameters($param, $type = 'string')
	{
		$default_settings = [];
		$postid   = isset($param["post_id"]) ? (int)$param["post_id"] : 0;
		$filename = isset($param["filename"]) ? trim(sanitize_text_field($param["filename"])) : '';
		$settings = wpcsp_instance()->common->get_first_class_settings();

		$bgwidth = '';
		$bgheight = '';
		$background = '';

		$options = get_option("wpcsp_settings");
		if(isset($options["classsetting"][$postid][$filename]))
		{
			$settings = wp_parse_args($options["classsetting"][$postid][$filename], $default_settings);
		}

		extract($settings);

		if($type == 'json')
		{
			$params = [
				'bgwidth' => $bgwidth,
				'bgheight' => $bgheight,
				'background' => $background,
			];
		}
		else
		{
			$params = " bgwidth='" . esc_attr($bgwidth) . "'" .
				" bgheight='" . esc_attr($bgheight) . "'" .
				" background='" . esc_attr($background) . "'";
		}
		
		return $params;
	}

	public function get_first_class_settings()
	{
		$settings = [
			'bgwidth' => '600',
			'bgheight' => '600',
			'allow_remote' => 0,
			'background' => 'CCCCCC',
		];
		return $settings;
	}

	public function file_search($param)
	{
		// get selected file details
		if( ! empty($param['search']) && ! empty($param['post_id']))
		{
			$postid = (int)$param['post_id'];
			$search = trim(sanitize_text_field($param["search"]));

			$files = $this->get_uploaded_files();

			$result = FALSE;
			foreach ($files as $file)
			{
				if ($search == trim($file["filename"]))
				{
					$result = TRUE;
				}
			}

			if ( ! $result)
			{
				return "<hr /><h2>No found file</h2>";
			}

			$bgwidth = '';
			$bgheight = '';
			$background = '';

			$file_options = $this->get_first_class_settings();

			$wpcsp_options = get_option('wpcsp_settings');
			if ($wpcsp_options["classsetting"][$postid][$search])
			{
				$file_options = $wpcsp_options["classsetting"][$postid][$search];
			}

			extract($file_options, EXTR_OVERWRITE);

			$settings_save_nonce = wp_create_nonce('wpcsp_settings_save_nonce');

			$str = "<hr />
				<div class='icon32' id='icon-file'><br /></div>
				<h2>PDF Class Settings</h2>
				<div>
					<table cellpadding='0' cellspacing='0' border='0' >
						<tbody id='wpcsp_setting_body'> 
							<tr>
								<td width='50'>&nbsp;</td>
								<td width='40'><img src='" . esc_attr(WPCSP_PLUGIN_URL) . "images/help-24-30.png' alt='Number of prints allowed per session. For no printing set 0.'></td>
								<td width='120'>Viewer Width:&nbsp;&nbsp;</td>
								<td>
									<input name='bgwidth' type='text' value='" . esc_attr($bgwidth) . "' size='3'>
								</td>
							</tr>
							<tr>
								<td>&nbsp;</td>
								<td><img src='" . esc_attr(WPCSP_PLUGIN_URL) . "images/help-24-30.png' alt='Number of prints allowed per session. For no printing set 0.'></td>
								<td>Viewer Height:&nbsp;&nbsp;</td>
								<td>
									<input name='bgheight' type='text' value='" . esc_attr($bgheight) . "' size='3'>
								</td>
							</tr>
							<tr>
								<td>&nbsp;</td>
								<td><img src='" . esc_attr(WPCSP_PLUGIN_URL) . "images/help-24-30.png' alt='Check this box to prevent viewing by remote or virtual computers when the class image loads.'></td>
								<td>Background:</td>
								<td>
									<input name='background' type='text' value='" . esc_attr($background) . "' size='10'>
								</td>
							</tr>
						</tbody>
					</table>
					<p class='submit'>
						<input type='button' value='Save' class='button-primary cstm_setting_save' id='wpcsp_setting_save' name='submit' />
						<input type='button' value='Cancel' class='button-primary' id='wpcsp-cancel' />
						<input type='hidden' id='wpcsp_setting_save_nonce' value='" . esc_attr($settings_save_nonce) . "' />
					</p>
				</div>";
			return $str;
		}
	}

	public function file_upload($param)
	{
		$file_error = $param["error"];

		$file_errors = [
			0 => __("There is no error, the file uploaded with success", 'wp-copysafe-pdf'),
			1 => __("The uploaded file exceeds the upload_max_filesize directive in php.ini", 'wp-copysafe-pdf'),
			2 => __("The uploaded file exceeds the MAX_FILE_SIZE directive that was specified in the HTML form", 'wp-copysafe-pdf'),
			3 => __("The uploaded file was only partially uploaded", 'wp-copysafe-pdf'),
			4 => __("No file was uploaded", 'wp-copysafe-pdf'),
			6 => __("Missing a temporary folder", 'wp-copysafe-pdf'),
			7 => __("Upload directory is not writable", 'wp-copysafe-pdf'),
			8 => __("User not logged in", 'wp-copysafe-pdf'),
		];

		if ($file_error == 0)
		{
			$msg = '<div class="updated"><p><strong>' . esc_html(__('File Uploaded. You must save "File Details" to insert post', 'wp-copysafe-pdf')) . '</strong></p></div>';
		}
		else
		{
			$msg = '<div class="error"><p><strong>' . esc_html(__('Error', 'wp-copysafe-pdf')) . '!</strong></p><p>' . esc_html($file_errors[$file_error]) . '</p></div>';
		}

		return $msg;
	}

	public function setting_save($param)
	{
		$post_id = (int)$param["post_id"];
		$name = trim(sanitize_text_field($param["nname"]));
		$data = (array) json_decode(stripcslashes($param["set_data"]));

		// escape user inputs
		extract($data);

		$wpcsp_settings = get_option('wpcsp_settings');
		if (!is_array($wpcsp_settings))
		{
			$wpcsp_settings = [];
		}

		$bgwidth = sanitize_text_field($bgwidth);
		$bgheight = sanitize_text_field($bgheight);
		$background = sanitize_text_field($background);

		$individual_settings = [
			'bgwidth' => $bgwidth,
			'bgheight' => $bgheight,
			'background' => $background,
		];

		$wpcsp_settings["classsetting"][$post_id][$name] = $individual_settings;
		update_option('wpcsp_settings', $wpcsp_settings);

		$msg = '<div class="updated fade">
			<strong>' . esc_html(__('File Options Are Saved', 'wp-copysafe-pdf')) . '</strong><br />
			<div style="margin-top:5px;"><a href="#" alt="' . esc_attr($name) . '" class="button-secondary wpcsp-sendtoeditor"><strong>Insert file to editor</strong></a></div>
		</div>';

		return $msg;
	}

	public function get_uploaded_files()
	{
		$listdata = [];

		if (!is_dir(WPCSP_UPLOAD_PATH)) {
			return $listdata;
		}

		$file_list = scandir(WPCSP_UPLOAD_PATH);

		foreach ($file_list as $file)
		{
			if ($file == "." || $file == "..")
			{
				continue;
			}

			$file_path = WPCSP_UPLOAD_PATH . $file;
			if (filetype($file_path) != "file")
			{
				continue;
			}

			$file_arr = explode('.', $file);
			$ext = end($file_arr);
			if ($ext != "class")
			{
				continue;
			}

			$file_path = WPCSP_UPLOAD_PATH . $file;
			$file_name = $file;
			$file_size = filesize($file_path);
			$file_date = filemtime($file_path);

			if (round($file_size / 1024, 0) > 1)
			{
				$file_size = round($file_size / 1024, 0);
				$file_size = "$file_size KB";
			}
			else
			{
				$file_size = "$file_size B";
			}

			$file_date = gmdate("n/j/Y g:h A", $file_date);

			$listdata[] = [
				"filename" => $file_name,
				"filesize" => $file_size,
				"filedate" => $file_date,
			];
		}

		return $listdata;
	}

	public function get_uploadfile_list()
	{
		$table = '';
		$files = $this->get_uploaded_files();

		foreach ($files as $file)
		{
			$table .=
				"<tr><td></td><td><a href='#' data-name='" . esc_attr($file["filename"]) . "' class='wpcsp-sendtoeditor row-actionslink'>" . esc_html($file["filename"]) .
				"</a></td><td width='90px'>" . esc_html($file["filesize"]) . "</td><td width='180px'>" . esc_html($file["filedate"]) . "</td></tr>";
		}

		if( ! $table)
		{
			$table .= '<tr><td colspan="3">' . esc_html(__('No file uploaded yet.', 'wp-copysafe-pdf')) . '</td></tr>';
		}

		return $table;
	}

	public function upload_dir($upload)
	{
		$upload['subdir'] = '/copysafe-pdf';
		$upload['path'] = $upload['basedir'] . $upload['subdir'];
		$upload['url'] = $upload['baseurl'] . $upload['subdir'];
		return $upload;
	}

	public function get_artistbrowser_version()
	{
		$version = '';
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';

		if (preg_match('/ArtisBrowser\/([0-9.]+)/', $user_agent, $matches)) {
			$version = $matches[1];
		} else if(preg_match('/ArtisReader\/([0-9.]+)/', $user_agent, $matches)) {
			$version = $matches[1];
		}
		
		return $version;
	}
}