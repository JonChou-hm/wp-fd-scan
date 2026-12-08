<?php

class WPCSP_Backend {

	public function __construct()
	{
		add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
		add_action('elementor/editor/before_enqueue_scripts', [$this, 'enqueue_scripts']);
		
		add_action('admin_menu', [$this, 'add_menus']);
		add_action('media_buttons', [$this, 'add_media_buttons']);

		add_filter('upload_mimes', [$this, 'extend_upload_mimes']);
	}

	public function enqueue_scripts()
	{
		wp_register_style('jquery-ui-1.9', WPCSP_PLUGIN_URL . 'css/jquery-ui.css', [], WPCSP_ASSET_VERSION);
		wp_register_style('wpcsp-style', WPCSP_PLUGIN_URL . 'css/wp-copysafe-pdf.css', [], WPCSP_ASSET_VERSION);

		wp_register_script('wp-copysafepdf-editor', WPCSP_PLUGIN_URL . 'js/copysafepdf-editor.js', [
				'jquery',
			], WPCSP_ASSET_VERSION,
			['in_footer' => true]
		);


		wp_enqueue_style('wpcsp-style');

		if($this->is_post_page())
		{
			global $post;

			add_thickbox();

			$uploader_options = [
				'runtimes' => 'html5,silverlight,flash,html4',
				'browse_button' => 'wpcsp-mfu-plugin-uploader-button',
				'container' => 'wpcsp-mfu-plugin-uploader',
				'drop_element' => 'wpcsp-mfu-plugin-uploader',
				'file_data_name' => 'async-upload',
				'multiple_queues' => TRUE,
				'max_file_size' => wp_max_upload_size() . 'b',
				'url' => admin_url('admin-ajax.php'),
				'flash_swf_url' => includes_url('js/plupload/plupload.flash.swf'),
				'silverlight_xap_url' => includes_url('js/plupload/plupload.silverlight.xap'),
				'filters' => [
					[
					'title' => __('Allowed Files', 'wp-copysafe-pdf'),
					'extensions' => '*',
					],
				],
				'multipart' => TRUE,
				'urlstream_upload' => TRUE,
				'multi_selection' => TRUE,
				'multipart_params' => [
					'_nonce' => '',
					'action' => 'wpcsp-plugin-upload-action',
				],
			];

			$popup_url = $this->getPopupUrl();

			wp_localize_script('wp-copysafepdf-editor', 'WPCSP_EDITOR_DATA', [
				'popup_title' => __('Copysafe PDF', 'wp-copysafe-pdf'),
				'popup_url' => $popup_url,
				'popup_width' => wpcsp_instance()->settings->TB_WIDTH,
				'uploader_options' => $uploader_options,
				'ID' => empty($post->ID) ? 0 : $post->ID,
			]);

			wp_enqueue_style('jquery-ui-1.9');
			
			wp_enqueue_script('jquery-ui-core');
			wp_enqueue_script('jquery-ui-progressbar');

			wp_enqueue_script('wp-copysafepdf-editor');
		}
	}

	public function add_menus()
	{
		add_menu_page('CopySafe PDF', 'CopySafe PDF', 'publish_posts', 'wpcsp_list');
	}

	public function add_media_buttons()
	{
		$url = wpcsp_instance()->backend->getPopupUrl();
		echo
			"<a href='" . esc_attr($url) . "' class='thickbox' id='wpcsp_link' data-body='no-overflow' title='CopySafe PDF'>" .
			"<img src='" . esc_attr(WPCSP_PLUGIN_URL) . "images/copysafepdfbutton.png'></a>";
	}

	public function is_post_page()
	{
		$screen = get_current_screen();

		return  ! empty($screen->base) && $screen->base == 'post';
	}

	public function getPopupUrl()
	{
		global $post_ID;

		$token = wp_create_nonce('wpcsp_token');
		$params = [
			'wpcsp-popup' => 'file_upload',
			'wpcsp_token' => $token,
			'post_id' => $post_ID,
		];
		return admin_url('?' . http_build_query($params));
	}

	public function extend_upload_mimes($mime_types = [])
	{
		$mime_types['class'] = 'application/octet-stream';
		
		return $mime_types;
	}
}