<?php
/**
 * Request-scoped client response uploads. Internal, not a public API.
 *
 * @package VzisisClientApprovalWorkflow
 */

namespace Vzisis\ClientApprovalWorkflow;

defined('ABSPATH') || exit;

/** Protected submissions committed with their response under the shared mutex. @internal */
class Response_Uploads
{
	const ENABLED = 'cliapwo_response_uploads_enabled';
	const OWNER = 'cliapwo_response_upload_owner';
	const SNAPSHOT = 'cliapwo_response_uploads';
	const JOURNAL = 'cliapwo_response_upload_journal';
	const BATCH = 'cliapwo_response_upload_batch';
	const FIELD = 'cliapwo_response_files';
	const MAX_FILE = 10485760;
	const MAX_TOTAL = 20971520;

	/** Hook recovery and permanent request cleanup; no frontend processing at load. */
	public function register()
	{
		add_action('admin_init', array($this, 'recover'));
	}

	/** Whether a real request accepts optional files. */
	public static function enabled($id)
	{
		$client = Requests::get_client_id_for_request($id);
		return '1' === get_post_meta($id, self::ENABLED, true)
			&& '1' !== (string) get_post_meta($id, Onboarding::SAMPLE_CONTENT_META_KEY, true)
			&& '1' !== (string) get_post_meta($client, Onboarding::SAMPLE_CONTENT_META_KEY, true);
	}

	/** Distinguish upload-owned records even while staged or orphaned. */
	public static function owned($id)
	{
		return metadata_exists('post', $id, self::OWNER);
	}

	/** An acknowledged commit is safe even if deleting its journal must retry. */
	public static function pending($id)
	{
		$journal = get_post_meta($id, self::JOURNAL, true);
		return metadata_exists('post', $id, self::JOURNAL) && (! is_array($journal) || empty($journal['committed']));
	}

	/** Effective per-file limit; PHP enforces post_max_size before WordPress runs. */
	public static function limit()
	{
		return min(self::MAX_FILE, wp_max_upload_size());
	}

	/** Store only a short, current-user/request-bound retry note. */
	public static function remember_failure($id, $note)
	{
		set_transient('cliapwo_upload_retry_' . get_current_user_id() . '_' . absint($id), sanitize_textarea_field($note), 10 * MINUTE_IN_SECONDS);
	}

	/** Read retry state only after portal authorization. */
	public static function retry_note($id)
	{
		return get_transient('cliapwo_upload_retry_' . get_current_user_id() . '_' . absint($id));
	}

	/** Native optional input; no client-side execution required. */
	public static function render_input($id)
	{
		if (! self::enabled($id)) {
			return;
		}
		echo '<div class="cliapwo-response-uploads"><label for="cliapwo-response-files-' . esc_attr($id) . '"><strong>' . esc_html__('Optional response files', 'signoffflow-client-approval-workflow') . '</strong></label>';
		echo '<input id="cliapwo-response-files-' . esc_attr($id) . '" type="file" name="' . esc_attr(self::FIELD) . '[]" multiple accept=".pdf,.jpg,.jpeg,.png,.webp" aria-describedby="cliapwo-response-files-help-' . esc_attr($id) . '" />';
		/* translators: %s: effective upload size limit. */
		echo '<p id="cliapwo-response-files-help-' . esc_attr($id) . '">' . esc_html(sprintf(__('Up to three PDF, JPEG, PNG, or WebP files; %s each and 20 MB combined, subject to hosting limits. Files are private to this request. Submitted files cannot be replaced or deleted by clients; your team may remove them.', 'signoffflow-client-approval-workflow'), size_format(self::limit()))) . '</p></div>';
	}

	/** Validate a whole browser upload batch before any persistent writes. */
	public static function validate($input)
	{
		if (null === $input) {
			return array();
		}
		if (! is_array($input) || ! isset($input['name']) || ! is_array($input['name']) || count($input['name']) > 3) {
			return self::error();
		}
		foreach (array('name', 'tmp_name', 'error', 'size', 'type') as $key) {
			if (! isset($input[$key]) || ! is_array($input[$key]) || array_keys($input[$key]) !== array_keys($input['name'])) {
				return self::error();
			}
		}
		$result = array();
		$total = 0;
		$mimes = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp');
		foreach ($input['name'] as $index => $name) {
			foreach (array('name', 'tmp_name', 'error', 'size', 'type') as $key) {
				if (! is_scalar($input[$key][$index])) {
					return self::error();
				}
			}
			$error = (int) $input['error'][$index];
			if (UPLOAD_ERR_NO_FILE === $error && '' === $name) {
				continue;
			}
			if (! class_exists('finfo')) {
				return self::error();
			}
			$tmp = (string) $input['tmp_name'][$index];
			$name = sanitize_file_name((string) $name);
			$ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
			if (UPLOAD_ERR_OK !== $error || ! isset($mimes[$ext]) || ! is_uploaded_file($tmp)) {
				return self::error();
			}
			$size = filesize($tmp);
			$total += $size;
			$allowed = get_allowed_mime_types();
			if (! $size || $size > self::limit() || $total > self::MAX_TOTAL || ! in_array($mimes[$ext], $allowed, true)) {
				return self::error();
			}
			$check = wp_check_filetype_and_ext($tmp, $name, $mimes);
			$detector = new \finfo(FILEINFO_MIME_TYPE);
			if (empty($check['type']) || $mimes[$ext] !== $check['type'] || $mimes[$ext] !== $detector->file($tmp)) {
				return self::error();
			}
			if ('pdf' === $ext) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- inspect only the validated temporary upload header.
				if ('%PDF-' !== file_get_contents($tmp, false, null, 0, 5)) {
					return self::error();
				}
			} elseif (! wp_getimagesize($tmp)) {
				return self::error();
			}
			$result[] = array('name' => $name, 'tmp_name' => $tmp, 'size' => $size, 'type' => $mimes[$ext], 'error' => UPLOAD_ERR_OK);
		}
		return $result;
	}

	/** Generic actionable error never contains temporary or physical paths. */
	private static function error()
	{
		return new \WP_Error('cliapwo_response_upload_failed', __('Files could not be accepted. Use up to three PDF, JPEG, PNG, or WebP files, within the displayed limits. Refresh and select your files again.', 'signoffflow-client-approval-workflow'));
	}

	/** Start a recoverable operation before moving the first byte. Caller owns mutex. */
	public static function begin($request_id, array $before)
	{
		if (! self::pending($request_id)) {
			delete_post_meta($request_id, self::JOURNAL);
		}
		if (metadata_exists('post', $request_id, self::JOURNAL)) {
			return false;
		}
		$journal = array('time' => time(), 'batch' => wp_generate_uuid4(), 'before' => $before, 'event' => 0, 'committed' => false);
		add_post_meta($request_id, self::JOURNAL, wp_slash($journal), true);
		return get_post_meta($request_id, self::JOURNAL, true) === $journal;
	}

	/** Stage private records and managed assets without firing upload integrations. */
	public static function stage($request_id, array $files)
	{
		$journal = get_post_meta($request_id, self::JOURNAL, true);
		$client_id = Requests::get_client_id_for_request($request_id);
		$user = wp_get_current_user();
		$snapshot = array('client_id' => $client_id, 'request_id' => $request_id, 'response' => $journal['batch'], 'uploader' => sanitize_text_field($user->display_name), 'time' => time(), 'files' => array());
		foreach ($files as $index => $file) {
			$owner = array('request' => $request_id, 'client' => $client_id, 'response' => $journal['batch']);
			$id = wp_insert_post(array('post_type' => Files::POST_TYPE, 'post_status' => 'draft', 'post_parent' => $request_id, 'post_name' => 'cliapwo-submission-' . $journal['batch'] . '-' . $index, 'post_title' => $file['name'], 'meta_input' => array(self::OWNER => $owner, Files::CLIENT_META_KEY => $client_id, Files::UPLOADER_ID_META_KEY => get_current_user_id(), Files::UPLOADED_AT_META_KEY => $snapshot['time'])), true);
			if (is_wp_error($id) || ! $id || get_post_meta($id, self::OWNER, true) !== $owner) {
				if (! is_wp_error($id) && $id) {
					wp_delete_post($id, true);
				}
				return self::error();
			}
			foreach (array(Files::CLIENT_META_KEY => $client_id, Files::UPLOADER_ID_META_KEY => get_current_user_id(), Files::UPLOADED_AT_META_KEY => $snapshot['time']) as $key => $expected) {
				if ((string) get_post_meta($id, $key, true) !== (string) $expected) {
					return self::error();
				}
			}
			$stored = (new Files())->store_uploaded_file($file, $id);
			if (is_wp_error($stored)) {
				return self::error();
			}
			$meta = array(Files::ORIGINAL_FILENAME_META_KEY => $stored['original_name'], Files::MIME_TYPE_META_KEY => $stored['mime_type'], Files::FILE_SIZE_META_KEY => $stored['file_size']);
			foreach ($meta as $key => $value) {
				update_post_meta($id, $key, wp_slash($value));
				if ((string) get_post_meta($id, $key, true) !== (string) $value) {
					return self::error();
				}
			}
			$snapshot['files'][] = array('id' => $id, 'name' => $stored['original_name'], 'mime' => $stored['mime_type'], 'size' => $stored['file_size'], 'version' => self::version($id));
		}
		return $snapshot;
	}

	/** Durable asset identity, never a path or capability grant. */
	private static function version($id)
	{
		return hash('sha256', Files::get_stored_relative_path_for_file($id) . ':' . get_post_meta($id, Files::UPLOADED_AT_META_KEY, true));
	}

	/** Commit only after the event and all final file states are verified. */
	public static function commit($request_id, $event_id, array $snapshot)
	{
		$journal = get_post_meta($request_id, self::JOURNAL, true);
		$journal['event'] = $event_id;
		update_post_meta($request_id, self::JOURNAL, wp_slash($journal));
		if (get_post_meta($request_id, self::JOURNAL, true) !== $journal) {
			return false;
		}
		foreach ($snapshot['files'] as $file) {
			wp_update_post(array('ID' => $file['id'], 'post_status' => 'publish'));
			if ('publish' !== get_post_status($file['id'])) {
				return false;
			}
		}
		$journal['committed'] = true;
		update_post_meta($request_id, self::JOURNAL, wp_slash($journal));
		if (get_post_meta($request_id, self::JOURNAL, true) !== $journal) {
			return false;
		}
		delete_post_meta($request_id, self::JOURNAL);
		return true;
	}

	/** Remove only positively identified upload records for this request/batch. */
	private static function owned_ids($request_id, $batch = '')
	{
		$ids = get_posts(array('post_type' => Files::POST_TYPE, 'post_status' => array_keys(get_post_stati()), 'post_parent' => absint($request_id), 'posts_per_page' => -1, 'fields' => 'ids'));
		return array_values(array_filter($ids, static function ($id) use ($request_id, $batch) {
			$owner = get_post_meta($id, self::OWNER, true);
			if (! is_array($owner) && '' !== $batch && 'draft' === get_post_status($id) && 0 === strpos(get_post_field('post_name', $id), 'cliapwo-submission-' . $batch . '-')) {
				return true;
			}
			return is_array($owner) && absint($owner['request']) === absint($request_id) && ('' === $batch || $batch === $owner['response']);
		}));
	}

	/** Roll back interrupted writes before allowing a new response. */
	public static function rollback($id, $event_id = 0)
	{
		$journal = get_post_meta($id, self::JOURNAL, true);
		if (! is_array($journal)) {
			return;
		}
		if (empty($journal['committed'])) {
			$restored = true;
			$slug = 'cliapwo-response-' . absint($id) . '-' . sanitize_title($journal['batch']);
			$initial_events = get_posts(array('post_type' => Events::POST_TYPE, 'post_status' => 'any', 'name' => $slug, 'fields' => 'ids', 'posts_per_page' => -1));
			foreach ($initial_events as $initial_event) {
				wp_delete_post($initial_event, true);
				$restored = $restored && ! get_post($initial_event);
			}
			$batch_events = get_posts(array('post_type' => Events::POST_TYPE, 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids', 'meta_key' => self::BATCH, 'meta_value' => $journal['batch'])); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- interrupted private batch lookup.
			foreach ($batch_events as $batch_event) {
				if (absint(get_post_meta($batch_event, Events::OBJECT_ID_META_KEY, true)) === absint($id)) {
					wp_delete_post($batch_event, true);
					$restored = $restored && ! get_post($batch_event);
				}
			}
			$event_id = $event_id ? $event_id : absint($journal['event']);
			if ($event_id && Events::POST_TYPE === get_post_type($event_id) && absint(get_post_meta($event_id, Events::OBJECT_ID_META_KEY, true)) === absint($id)) {
				wp_delete_post($event_id, true);
				$restored = $restored && ! get_post($event_id);
			}
			foreach ($journal['before'] as $key => $snapshot) {
				delete_post_meta($id, $key);
				if (! empty($snapshot['exists'])) {
					add_post_meta($id, $key, wp_slash($snapshot['value']));
					$actual = get_post_meta($id, $key, true);
					$restored = $restored && (is_array($snapshot['value']) ? $actual === $snapshot['value'] : (string) $actual === (string) $snapshot['value']) && 1 === count(get_post_meta($id, $key, false));
				} else {
					$restored = $restored && ! metadata_exists('post', $id, $key);
				}
			}
			foreach (self::owned_ids($id, $journal['batch']) as $file_id) {
				wp_delete_post($file_id, true);
				$restored = $restored && ! get_post($file_id);
			}
			if (! $restored) {
				return;
			}
		}
		delete_post_meta($id, self::JOURNAL);
	}

	/** Bounded recovery, never replaying integrations or notifications. */
	public function recover()
	{
		if (! current_user_can('cliapwo_manage_portal') || ! Request_Materials::lock_operation()) {
			return;
		}
		try {
			$ids = get_posts(array('post_type' => Requests::POST_TYPE, 'post_status' => array_keys(get_post_stati()), 'posts_per_page' => 25, 'fields' => 'ids', 'meta_key' => self::JOURNAL)); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- bounded recovery only.
			foreach ($ids as $id) {
				$journal = get_post_meta($id, self::JOURNAL, true);
				if (is_array($journal) && isset($journal['time']) && $journal['time'] < time() - 600) {
					self::rollback($id);
				}
			}
		} finally {
			Request_Materials::unlock_operation();
		}
	}

	/** Permanent deletion owns only client submissions, never shared staff files. */
	public static function delete_request($id)
	{
		if (! Request_Materials::lock_operation()) {
			return false;
		}
		try {
			if (metadata_exists('post', $id, self::JOURNAL)) {
				self::rollback($id);
				if (metadata_exists('post', $id, self::JOURNAL)) {
					return false;
				}
			}
			foreach (self::owned_ids($id) as $file_id) {
				wp_delete_post($file_id, true);
				if (get_post($file_id)) {
					return false;
				}
			}
			return true;
		} finally {
			Request_Materials::unlock_operation();
		}
	}

	/** Keep the owning record retryable if a managed binary cannot be removed. */
	public static function prepare_delete($id)
	{
		$path = Files::get_stored_file_path($id);
		if ('' === $path || ! file_exists($path)) {
			return true;
		}
		if (! is_file($path)) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- delete only a validated managed asset; failure is returned without disclosing paths.
		$deleted = @unlink($path);
		return $deleted;
	}

	/** Strict client-bound descriptive projection; never expose arbitrary metadata. */
	public static function safe_snapshot($value, $client_id)
	{
		if (! is_array($value) || ! is_scalar($value['client_id'] ?? null) || absint($value['client_id']) !== absint($client_id) || ! is_scalar($value['request_id'] ?? null) || ! absint($value['request_id']) || ! is_string($value['response'] ?? null)) {
			return null;
		}
		$safe = array('client_id' => absint($client_id), 'request_id' => absint($value['request_id']), 'response' => sanitize_text_field($value['response']), 'uploader' => sanitize_text_field($value['uploader'] ?? ''), 'time' => absint($value['time'] ?? 0), 'files' => array());
		foreach (is_array($value['files'] ?? null) ? $value['files'] : array() as $file) {
			if (is_array($file) && ! empty($file['id']) && is_scalar($file['id']) && is_string($file['name'] ?? null) && is_string($file['mime'] ?? null) && is_string($file['version'] ?? null) && is_scalar($file['size'] ?? null)) {
				$safe['files'][] = array('id' => absint($file['id']), 'name' => sanitize_file_name($file['name'] ?? ''), 'mime' => sanitize_mime_type($file['mime'] ?? ''), 'size' => absint($file['size'] ?? 0), 'version' => sanitize_text_field($file['version'] ?? ''));
			}
		}
		return $safe;
	}

	/** Bind upload links to the response as well as the asset version. */
	public static function download_action($request, $response, $file, $version)
	{
		return 'cliapwo_response_download_' . $request . '_' . $response . '_' . $file . '_' . $version;
	}

	/** Every access is revalidated; historical ownership is not access permission. */
	public static function can_download($request_id, $response, $file_id, $version)
	{
		$owner = get_post_meta($file_id, self::OWNER, true);
		$client_id = Requests::get_client_id_for_request($request_id);
		return is_array($owner) && array('request' => absint($request_id), 'client' => $client_id, 'response' => $response) === $owner
			&& Requests::POST_TYPE === get_post_type($request_id) && 'publish' === get_post_status($request_id)
			&& Clients::POST_TYPE === get_post_type($client_id) && 'publish' === get_post_status($client_id)
			&& Files::POST_TYPE === get_post_type($file_id) && 'publish' === get_post_status($file_id)
			&& Files::get_client_id_for_file($file_id) === $client_id
			&& (current_user_can('cliapwo_manage_portal') || (current_user_can('cliapwo_view_portal') && Clients::user_can_view_client($client_id)))
			&& ! self::pending($request_id)
			&& hash_equals(self::version($file_id), $version)
			&& '' !== Files::get_stored_file_path($file_id) && is_readable(Files::get_stored_file_path($file_id));
	}

	/** Render safe history plus freshly authorized links, never generic file links. */
	public static function render($snapshot)
	{
		if (! is_array($snapshot) || empty($snapshot['files'])) {
			return;
		}
		echo '<div class="cliapwo-response-uploads"><strong>' . esc_html__('Client-submitted files', 'signoffflow-client-approval-workflow') . '</strong><ul>';
		foreach ($snapshot['files'] as $file) {
			echo '<li>';
			if (self::can_download($snapshot['request_id'], $snapshot['response'], $file['id'], $file['version'])) {
				$url = add_query_arg(array('action' => Files::DOWNLOAD_ACTION, 'cliapwo_request_id' => $snapshot['request_id'], 'cliapwo_response_id' => $snapshot['response'], 'cliapwo_file_id' => $file['id'], 'cliapwo_file_revision' => $file['version']), admin_url('admin-post.php'));
				$url = wp_nonce_url($url, self::download_action($snapshot['request_id'], $snapshot['response'], $file['id'], $file['version']), Files::DOWNLOAD_NONCE_NAME);
				echo '<a href="' . esc_url($url) . '">' . esc_html($file['name']) . '</a>';
			} else {
				echo esc_html($file['name']) . ' — ' . esc_html__('Unavailable', 'signoffflow-client-approval-workflow');
			}
			echo ' (' . esc_html(size_format($file['size'])) . ')</li>';
		}
		echo '</ul></div>';
	}
}
