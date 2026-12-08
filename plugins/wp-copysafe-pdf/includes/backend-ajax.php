<?php

class WPCSP_Backend_Ajax {

	public function __construct()
	{
		add_action('wp_ajax_wpcsp-plugin-upload-action', [$this, 'upload_action']);
		add_action('wp_ajax_wpcsp_ajaxprocess', [$this, 'grouped_action']);
	}

	public function upload_action()
	{
		$response = [];

		$nonce = isset($_POST['_nonce']) ? sanitize_text_field(wp_unslash($_POST['_nonce'])) : '';
		if ( ! wp_verify_nonce($nonce, 'wpcsp_upload_nonce')) {
			wp_send_json_error();
		}

		if (current_user_can('upload_files'))
		{
			add_filter('upload_dir', [wpcsp_instance()->common, 'upload_dir']);

			// handle file upload
			$id = media_handle_upload(
				'async-upload',
				0,
				[
					'test_form' => TRUE,
					'action' => 'wpcsp-plugin-upload-action',
				]
			);

			// send the file' url as response
			if (is_wp_error($id)) {
				$response['status'] = 'error22';
				$response['error'] = $id->get_error_messages();
			}
			else
			{
				$response['status'] = 'success';

				$src = wp_get_attachment_image_src($id, 'thumbnail');
				$response['attachment'] = [];
				$response['attachment']['id'] = $id;
				$response['attachment']['src'] = $src[0];
			}

			remove_filter('upload_dir', [wpcsp_instance()->common, 'upload_dir']);
		}
		
		wp_send_json($response);
	}

	public function grouped_action()
	{
		if( ! current_user_can('manage_options')) {
			wp_send_json_error();
		}

		$nonce = isset($_POST['_nonce']) ? sanitize_text_field(wp_unslash($_POST['_nonce'])) : '';
		$process = isset($_POST['process']) ? sanitize_text_field(wp_unslash($_POST['process'])) : '';

		if ($process == "file_upload")
		{
			if ( ! wp_verify_nonce($nonce, 'wpcsp_upload_nonce')) {
				wp_send_json_error();
			}

			$msg = wpcsp_instance()->common->file_upload($_POST);
			$upload_list = wpcsp_instance()->common->get_uploadfile_list();
			$data = [
				"message" => $msg,
				"list" => $upload_list,
			];
			echo wp_json_encode($data);
		}
		else if ($process == "file_search")
		{
			$data = wpcsp_instance()->common->file_search($_POST);
			echo wp_kses($data, wpcsp_instance()->settings->kses_allowed_options());
		}
		else if ($process == "setting_save")
		{
			if ( ! wp_verify_nonce($nonce, 'wpcsp_settings_save_nonce')) {
				wp_send_json_error();
			}

			$data = wpcsp_instance()->common->setting_save($_POST);
			echo wp_kses($data, wpcsp_instance()->settings->kses_allowed_options());
		}
		else if ($process == "get_parameters")
		{
			$data_type = isset($_POST['type']) ? sanitize_text_field(wp_unslash($_POST['type'])) : '';
			$data = wpcsp_instance()->common->get_parameters($_POST, $data_type);

			if($data_type == 'json')
			{
				wp_send_json($data);
			}
			else
			{
				echo wp_kses($data, wpcsp_instance()->settings->kses_allowed_options());
			}
		}

		exit();
	}
}