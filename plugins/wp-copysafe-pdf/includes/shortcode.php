<?php

class WPCSP_Shortcode {

	public function __construct()
	{
		add_shortcode('copysafepdf', [$this, 'shortcode']);
	}

	public function shortcode($atts)
	{
		if(is_admin() || (did_action( 'elementor/loaded' ) && \Elementor\Plugin::$instance->preview->is_preview_mode())) {
			return '<p>Shortcode is disabled on admin preview.</p>';
		}

		if(defined( 'REST_REQUEST' ) && REST_REQUEST) {
			return '<p>Not available via api.</p>';
		}
		
		wpcsp_instance()->common->check_artisbrowser_version();
	
		global $post;
		
		$postid = $post->ID;
		$filename = $atts["name"];

		if( ! file_exists(WPCSP_UPLOAD_PATH . $filename))
		{
			return "<div style='padding:5px 10px;background-color:#fffbcc'><strong>File(" . esc_html($filename) . ") don't exist</strong></div>";
		}

		$settings = wpcsp_instance()->common->get_first_class_settings();

		// get plugin options
		$wpcsp_options = get_option('wpcsp_settings');
		if ($wpcsp_options["settings"])
		{
			$settings = wp_parse_args($wpcsp_options["settings"], $settings);
		}

		if ($wpcsp_options["classsetting"][$postid][$filename])
		{
			$settings = wp_parse_args($wpcsp_options["classsetting"][$postid][$filename], $settings);
		}

		$bgwidth = '';
		$bgheight = '';
		$background = '';

		$allow_windows = '';
		$allow_mac = '';
		$allow_ios = '';
		$allow_linux = '';
		$allow_android = '';
		$allow_remote = '';

		$version_windows = WPCSP_WINDOWS_BROWSER_VERSION;
		$version_mac = WPCSP_MAC_MIN_BROWSER_VERSION;
		$version_ios = WPCSP_IOS_MIN_BROWSER_VERSION;
		$version_linux = WPCSP_LINUX_MIN_BROWSER_VERSION;
		$version_android = WPCSP_ANDROID_MIN_BROWSER_VERSION;
		$version_artisbrowser = wpcsp_instance()->common->get_artistbrowser_version();

		$settings = wp_parse_args($atts, $settings);

		extract($settings);

		$script_tag = 'script';

		wpcsp_instance()->cache->set('active_settings', [
			'allow_remote' => $allow_remote == 'no' ? false : true,
			'allow_windows' => $allow_windows == 'no' ? false : true,
			'allow_mac' => $allow_mac == 'no' ? false : true,
			'allow_android' => $allow_android == 'no' ? false : true,
			'allow_ios' => $allow_ios == 'no' ? false : true,
			'allow_linux' => $allow_linux == 'no' ? false : true,
		]);

		ob_start();
		if( ! defined('WPCSP_SCRIPT_LOADED')) {
		?>
		<script type="text/javascript">
			var wpcsp_debugging = <?php echo esc_js($mode == 'debug' ? 'true' : 'false'); ?>;
			var wpcsp_download_url = '<?php echo esc_js(WPCSP_DOWNLOAD_URL); ?>';
			
			var wpcsp_allow_windows = <?php echo $allow_windows == 'no' ? 'false' : 'true'; ?>;
			var wpcsp_allow_mac = <?php echo $allow_mac == 'no' ? 'false' : 'true'; ?>;
			var wpcsp_allow_ios = <?php echo $allow_ios == 'no' ? 'false' : 'true'; ?>;
			var wpcsp_allow_linux = <?php echo $allow_linux == 'no' ? 'false' : 'true'; ?>;
			var wpcsp_allow_android = <?php echo $allow_android == 'no' ? 'false' : 'true'; ?>;

			var wpcsp_version_windows = '<?php echo esc_js(trim($version_windows)); ?>';
			var wpcsp_version_mac = '<?php echo esc_js(trim($version_mac)); ?>';
			var wpcsp_version_ios = '<?php echo esc_js(trim($version_ios)); ?>';
			var wpcsp_version_linux = '<?php echo esc_js(trim($version_linux)); ?>';
			var wpcsp_version_android = '<?php echo esc_js(trim($version_android)); ?>';
			var wpcsp_version_artisbrowser = '<?php echo esc_js($version_artisbrowser); ?>';
		</script>
		<<?php echo esc_html($script_tag); ?> src="<?php echo esc_attr(WPCSP_PLUGIN_URL . 'js/wp-copysafe-pdf.js?v=' . urlencode(WPCSP_ASSET_VERSION)); ?>"></<?php echo esc_html($script_tag); ?>>
		<?php
			define('WPCSP_SCRIPT_LOADED', true);
		}

		$content_id = 'wpcsp-' . uniqid();
		$params = [
			'name' => $filename,
			'file_url' => WPCSP_UPLOAD_URL . $name,
			'width' => $bgwidth,
			'height' => $bgheight,
			'background' => $background,
		];
		?>
		<div class="wpcsp-wrapper" id="<?php echo esc_attr($content_id); ?>">
			<script type="text/javascript">
				<?php if(in_array($mode, ['licensed', 'debug'])) { ?>
				var params = <?php echo wp_json_encode($params); ?>;
				insertCopysafePDF(params);
				<?php } else { ?>
				document.writeln("<img src='<?php echo esc_js(WPCSP_PLUGIN_URL); ?>images/demo_placeholder.jpg' border='0' alt='Demo mode'>");
				<?php } ?>
			</script>
		</div>
		<?php
		$output = ob_get_clean();

		return $output;
	}

	public function delete()
	{
		// get all posts
		$posts_array = get_posts();
		foreach ($posts_array as $post)
		{
			// delete short code
			$post->post_content = $this->deactivate($post->post_content);
			// update post
			wp_update_post($post);
		}
	}

	private function deactivate($content)
	{
		// delete short code
		$content = preg_replace('/\[copysafepdf name="[^"]+"\]\[\/copysafepdf\]/s', '', $content);
		return $content;
	}
}