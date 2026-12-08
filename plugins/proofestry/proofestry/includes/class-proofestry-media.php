<?php
/**
 * Media library hooks: clean metadata from images on upload, scan documents, and mark an image as AI-generated on request. Small files are handled while the
 * upload is saved; larger files (up to 1 GiB) and the optional checks are queued (Proofestry_Queue) so an upload never waits for them.
 * Fail-open everywhere: when Proofestry is not set up or a call fails, the upload proceeds unchanged and the problem is shown once as an admin notice.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Media {

	const IMAGE_TYPES = Proofestry_Tasks::CLEAN_TYPES;
	const SCAN_TYPES  = Proofestry_Tasks::DOC_TYPES;

	/** @var array|null The scan of the file being uploaded: name, size and the result. */
	private $pending_scan = null;

	/**
	 * @return void
	 */
	public function hooks() {
		add_filter( 'wp_handle_upload_prefilter', array( $this, 'prefilter' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( $this, 'prefilter' ) );
		add_action( 'add_attachment', array( $this, 'on_add_attachment' ) );
		add_filter( 'manage_media_columns', array( $this, 'columns' ) );
		add_action( 'manage_media_custom_column', array( $this, 'column' ), 10, 2 );
		add_filter( 'attachment_fields_to_edit', array( $this, 'fields' ), 10, 2 );
		add_action( 'wp_ajax_proofestry_mark', array( $this, 'ajax_mark' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_action( 'transition_post_status', array( $this, 'on_publish' ), 10, 3 );
		add_filter( 'render_block', array( $this, 'badge' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'front_style' ) );
	}

	/**
	 * @return Proofestry_Client|null A client when a key is set.
	 */
	private function client() {
		$key = Proofestry_Settings::key();
		return '' === $key ? null : new Proofestry_Client( $key );
	}

	/**
	 * Remember a problem for the current user to see once (under the admin screen).
	 *
	 * @param string $text Message.
	 * @return void
	 */
	private function note( $text ) {
		$key   = 'proofestry_notice_' . get_current_user_id();
		$notes = get_transient( $key );
		$notes = is_array( $notes ) ? $notes : array();
		$notes[] = $text;
		set_transient( $key, array_slice( $notes, -5 ), 300 );
	}

	/**
	 * Scan a document before it is stored (so a high-risk one can be refused when the site owner chose that).
	 *
	 * @param array $file The $_FILES entry: name, type, tmp_name, error, size.
	 * @return array
	 */
	public function prefilter( $file ) {
		$this->pending_scan = null;
		$client             = $this->client();
		if ( ! $client || ! (int) Proofestry_Settings::get( 'scan_uploads', 1 ) || ! empty( $file['error'] ) || empty( $file['tmp_name'] ) ) {
			return $file;
		}
		$type = wp_check_filetype( isset( $file['name'] ) ? $file['name'] : '' );
		if ( empty( $type['type'] ) || ! in_array( $type['type'], self::SCAN_TYPES, true ) || ! is_readable( $file['tmp_name'] ) ) {
			return $file;
		}
		$size = filesize( $file['tmp_name'] );
		if ( false === $size || $size > Proofestry_Client::SCAN_LIMIT ) {
			return $file; // Too big for one call: it is scanned in the background after it is saved (on_add_attachment), without being read into memory here.
		}
		$bytes = file_get_contents( $file['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $bytes ) {
			return $file;
		}
		$result = $client->scan( $bytes );
		if ( is_wp_error( $result ) ) {
			$this->note( $result->get_error_message() );
			return $file;
		}
		$this->pending_scan = array( 'size' => strlen( $bytes ), 'result' => $result );
		if ( (int) Proofestry_Settings::get( 'block_high_risk', 0 ) && isset( $result['overall_risk'] ) && 'high' === $result['overall_risk'] ) {
			$file['error'] = __( 'Proofestry rated this file high risk (hidden or active content), so the upload was refused.', 'proofestry' );
		}
		return $file;
	}

	/**
	 * A new attachment exists but its sizes have not been generated yet: clean the original now so every size comes from the cleaned file,
	 * and record the scan of a document.
	 *
	 * @param int $post_id Attachment id.
	 * @return void
	 */
	public function on_add_attachment( $post_id ) {
		$file = get_attached_file( $post_id );
		$mime = get_post_mime_type( $post_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return;
		}
		if ( $this->pending_scan && in_array( $mime, self::SCAN_TYPES, true ) && filesize( $file ) === $this->pending_scan['size'] ) {
			$r = $this->pending_scan['result'];
			update_post_meta(
				$post_id,
				'_proofestry_scan',
				array(
					'risk'     => isset( $r['overall_risk'] ) ? sanitize_key( $r['overall_risk'] ) : 'unknown',
					'findings' => $this->finding_names( $r ),
					'at'       => time(),
				)
			);
		}
		$had_scan           = (bool) get_post_meta( $post_id, '_proofestry_scan', true );
		$this->pending_scan = null;
		$client             = $this->client();
		if ( ! $client ) {
			return;
		}
		$size = filesize( $file );
		if ( (int) Proofestry_Settings::get( 'clean_uploads', 1 ) && in_array( $mime, self::IMAGE_TYPES, true ) ) {
			if ( false !== $size && $size <= Proofestry_Client::CLEAN_LIMIT ) {
				$this->clean_file( $post_id, $file, $client );
			} else {
				Proofestry_Queue::add( 'attachment', $post_id, 'clean' );
			}
		}
		if ( ! $had_scan && (int) Proofestry_Settings::get( 'scan_uploads', 1 ) && in_array( $mime, self::SCAN_TYPES, true ) && ( false === $size || $size > Proofestry_Client::SCAN_LIMIT ) ) {
			Proofestry_Queue::add( 'attachment', $post_id, 'scan_file' );
		}
		$optional = array(
			'privacy_media'   => array( 'privacy', 1 ),
			'check_provenance' => array( 'provenance', 0 ),
			'check_redactions' => array( 'redactions', 0 ),
			'timestamp_uploads' => array( 'timestamp', 0 ),
		);
		foreach ( $optional as $option => $task ) {
			if ( (int) Proofestry_Settings::get( $option, $task[1] ) && Proofestry_Tasks::eligible( $post_id, $task[0] ) ) {
				Proofestry_Queue::add( 'attachment', $post_id, $task[0] );
			}
		}
	}

	/**
	 * A post was published: queue snapshots of its external links when the site owner turned that on.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post The post.
	 * @return void
	 */
	public function on_publish( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! (int) Proofestry_Settings::get( 'snapshot_links', 0 ) || '' === Proofestry_Settings::key() ) {
			return;
		}
		if ( ! is_post_type_viewable( $post->post_type ) || 'attachment' === $post->post_type || ! Proofestry_Tasks::external_links( $post->post_content ) ) {
			return;
		}
		Proofestry_Queue::add( 'post', $post->ID, 'snapshot', array(), 30 );
	}

	/**
	 * @param array $result A scan result.
	 * @return string[] Up to five finding names (kinds of problem, never file content).
	 */
	private function finding_names( $result ) {
		$names = array();
		if ( isset( $result['findings'] ) && is_array( $result['findings'] ) ) {
			foreach ( array_slice( $result['findings'], 0, 5 ) as $f ) {
				if ( is_array( $f ) && isset( $f['name'] ) ) {
					$names[] = sanitize_key( $f['name'] );
				}
			}
		}
		return $names;
	}

	/**
	 * @param int               $post_id Attachment id.
	 * @param string            $file    Path.
	 * @param Proofestry_Client $client  Client.
	 * @return void
	 */
	private function clean_file( $post_id, $file, $client ) {
		$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( false === $bytes || strlen( $bytes ) > Proofestry_Client::CLEAN_LIMIT ) {
			return;
		}
		$result = $client->clean( $bytes );
		if ( is_wp_error( $result ) ) {
			$status = (int) ( $result->get_error_data()['status'] ?? 0 );
			if ( 409 === $status ) {
				update_post_meta( $post_id, '_proofestry_clean', array( 'status' => 'skipped', 'reason' => 'credentials', 'at' => time() ) );
			} elseif ( 415 !== $status ) {
				$this->note( $result->get_error_message() );
			}
			return;
		}
		$report = $result['report'];
		if ( ! empty( $report['changed'] ) ) {
			$tmp = $file . '.proofestry-tmp';
			if ( false === file_put_contents( $tmp, $result['bytes'] ) || ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
				return;
			}
		}
		update_post_meta(
			$post_id,
			'_proofestry_clean',
			array(
				'status'  => ! empty( $report['changed'] ) ? 'cleaned' : 'nothing',
				'removed' => isset( $report['removed_fields'] ) && is_array( $report['removed_fields'] ) ? count( $report['removed_fields'] ) : 0,
				'risk'    => isset( $report['risk_before'] ) ? sanitize_key( $report['risk_before'] ) : '',
				'at'      => time(),
			)
		);
	}

	/**
	 * The text shown for an attachment's Proofestry state (plain text; the caller escapes it).
	 *
	 * @param int $post_id Attachment id.
	 * @return string[]
	 */
	public function status_lines( $post_id ) {
		$lines = array();
		$clean = get_post_meta( $post_id, '_proofestry_clean', true );
		if ( is_array( $clean ) ) {
			if ( 'cleaned' === $clean['status'] ) {
				/* translators: %d: number of metadata fields removed */
				$lines[] = sprintf( _n( 'Metadata removed (%d field)', 'Metadata removed (%d fields)', (int) $clean['removed'], 'proofestry' ), (int) $clean['removed'] );
			} elseif ( 'nothing' === $clean['status'] ) {
				$lines[] = __( 'No private metadata found', 'proofestry' );
			} elseif ( 'skipped' === $clean['status'] ) {
				$lines[] = __( 'Left unchanged (has Content Credentials)', 'proofestry' );
			}
		}
		$scan = get_post_meta( $post_id, '_proofestry_scan', true );
		if ( is_array( $scan ) ) {
			/* translators: %s: risk level */
			$lines[] = sprintf( __( 'Scanned: %s risk', 'proofestry' ), ( isset( $scan['risk'] ) && 'unknown' !== $scan['risk'] ) ? $scan['risk'] : __( 'not rated', 'proofestry' ) )
				. ( ! empty( $scan['findings'] ) ? ' (' . implode( ', ', $scan['findings'] ) . ')' : '' );
		}
		$mark = get_post_meta( $post_id, '_proofestry_mark', true );
		if ( is_array( $mark ) ) {
			/* translators: 1: profile, 2: status */
			$lines[] = sprintf( __( 'Marked: %1$s (%2$s)', 'proofestry' ), $mark['profile'], $mark['status'] );
		}
		$priv = get_post_meta( $post_id, '_proofestry_privacy', true );
		if ( is_array( $priv ) && isset( $priv['risk'] ) ) {
			/* translators: %s: risk level */
			$lines[] = sprintf( __( 'Private data check: %s risk', 'proofestry' ), 'unknown' === $priv['risk'] ? __( 'not rated', 'proofestry' ) : $priv['risk'] )
				. ( ! empty( $priv['fields'] ) ? ' (' . implode( ', ', $priv['fields'] ) . ')' : '' )
				. ( 'high' === $priv['risk'] && ! in_array( get_post_mime_type( $post_id ), self::IMAGE_TYPES, true ) ? ' ' . __( 'Not removed: this file type cannot be cleaned.', 'proofestry' ) : '' );
		}
		$prov = get_post_meta( $post_id, '_proofestry_prov', true );
		if ( is_array( $prov ) && isset( $prov['verdict'] ) ) {
			$names   = array(
				'ai_generation_signalled' => __( 'signals AI generation', 'proofestry' ),
				'provenance_present'      => __( 'has Content Credentials', 'proofestry' ),
				'conflicting_signals'     => __( 'conflicting signals', 'proofestry' ),
				'credentials_invalid'     => __( 'invalid Content Credentials', 'proofestry' ),
				'no_signals_found'        => __( 'no provenance signals', 'proofestry' ),
			);
			/* translators: %s: what the provenance check found */
			$lines[] = sprintf( __( 'Provenance: %s', 'proofestry' ), isset( $names[ $prov['verdict'] ] ) ? $names[ $prov['verdict'] ] : $prov['verdict'] );
		}
		$red = get_post_meta( $post_id, '_proofestry_redact', true );
		if ( is_array( $red ) && isset( $red['verdict'] ) ) {
			if ( 'recoverable_text_found' === $red['verdict'] ) {
				/* translators: %d: number of characters that can still be read */
				$lines[] = sprintf( __( 'Redaction problem: %d characters under the black boxes can still be copied', 'proofestry' ), (int) $red['characters'] );
			} elseif ( 'no_recoverable_text_found' === $red['verdict'] ) {
				$lines[] = __( 'Redactions checked: nothing recoverable found', 'proofestry' );
			}
		}
		$ts = get_post_meta( $post_id, '_proofestry_ts', true );
		if ( is_array( $ts ) && ! empty( $ts['id'] ) ) {
			/* translators: %s: timestamp id */
			$lines[] = sprintf( __( 'Timestamped (%s)', 'proofestry' ), $ts['id'] );
		}
		foreach ( array( 'clean', 'mark', 'scan_file', 'redactions', 'provenance', 'privacy', 'timestamp' ) as $kind ) {
			$failed = get_post_meta( $post_id, '_proofestry_failed_' . $kind, true );
			if ( is_array( $failed ) && ! empty( $failed['message'] ) && empty( $lines[0] ) ) {
				/* translators: %s: the reason */
				$lines[] = sprintf( __( 'Could not process: %s', 'proofestry' ), $failed['message'] );
			}
		}
		$queued = Proofestry_Queue::all();
		foreach ( Proofestry_Tasks::WEIGHTS as $kind => $weight ) {
			if ( isset( $queued[ 'attachment:' . (int) $post_id . ':' . $kind ] ) ) {
				$lines[] = __( 'Waiting to be processed in the background', 'proofestry' );
				break;
			}
		}
		return $lines;
	}

	/**
	 * @param array $columns Media list columns.
	 * @return array
	 */
	public function columns( $columns ) {
		$columns['proofestry'] = __( 'Proofestry', 'proofestry' );
		return $columns;
	}

	/**
	 * @param string $column  Column name.
	 * @param int    $post_id Attachment id.
	 * @return void
	 */
	public function column( $column, $post_id ) {
		if ( 'proofestry' !== $column ) {
			return;
		}
		$lines = $this->status_lines( $post_id );
		echo $lines ? esc_html( implode( '; ', $lines ) ) : '&mdash;';
	}

	/**
	 * The "Mark as AI-generated" field on the attachment screen and in the media modal.
	 *
	 * @param array   $fields Existing fields.
	 * @param WP_Post $post   Attachment.
	 * @return array
	 */
	public function fields( $fields, $post ) {
		if ( ! in_array( get_post_mime_type( $post ), Proofestry_Tasks::MARK_TYPES, true ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $fields;
		}
		$lines = $this->status_lines( $post->ID );
		$html  = '<div class="proofestry-box" data-id="' . esc_attr( (string) $post->ID ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'proofestry_mark' ) ) . '">';
		if ( $lines ) {
			$html .= '<p>' . esc_html( implode( '; ', $lines ) ) . '</p>';
		}
		if ( ! is_array( get_post_meta( $post->ID, '_proofestry_mark', true ) ) ) {
			$html .= '<button type="button" class="button proofestry-mark">' . esc_html__( 'Mark as AI-generated', 'proofestry' ) . '</button> ';
			$html .= '<span class="description">' . esc_html__( 'Uses 30 units. The original file is replaced by the marked copy. Images over 1 MB are marked in the background.', 'proofestry' ) . '</span>';
		}
		$html .= '<p class="proofestry-result" role="status" aria-live="polite"></p></div>';
		$fields['proofestry'] = array(
			'label' => __( 'Proofestry', 'proofestry' ),
			'input' => 'html',
			'html'  => $html,
		);
		return $fields;
	}

	/**
	 * @return void
	 */
	public function assets() {
		wp_enqueue_script( 'proofestry-admin', plugins_url( 'assets/admin.js', PROOFESTRY_FILE ), array(), PROOFESTRY_VERSION, true );
		wp_localize_script( 'proofestry-admin', 'proofestryAdmin', array( 'ajaxUrl' => admin_url( 'admin-ajax.php' ), 'working' => __( 'Marking…', 'proofestry' ) ) );
	}

	/**
	 * Mark an attachment. An image of up to 1 MB is marked now (the original file is replaced by the marked copy and the sizes are made again);
	 * a larger one (up to 1 GiB) is queued and marked in the background.
	 *
	 * @param int    $post_id Attachment id.
	 * @param string $profile Profile.
	 * @return array|WP_Error The report on success; array( 'queued' => true ) when it was queued.
	 */
	public function mark_attachment( $post_id, $profile ) {
		$client = $this->client();
		if ( ! $client ) {
			return new WP_Error( 'proofestry_no_key', __( 'Set your Proofestry API key under Settings, Proofestry first.', 'proofestry' ) );
		}
		$file = get_attached_file( $post_id );
		if ( ! $file || ! is_readable( $file ) || ! Proofestry_Tasks::eligible( $post_id, 'mark' ) ) {
			return new WP_Error( 'proofestry_not_image', __( 'Only JPEG, PNG, WebP and HEIC images can be marked.', 'proofestry' ) );
		}
		$built = Proofestry_Tasks::mark_options( $client, $profile );
		if ( is_wp_error( $built ) ) {
			return $built;
		}
		$size = filesize( $file );
		if ( false === $size || $size > Proofestry_Client::MAX_FILE ) {
			return new WP_Error( 'proofestry_too_large', __( 'The image is larger than 1 GiB, which is the most Proofestry takes.', 'proofestry' ) );
		}
		if ( $size > Proofestry_Client::CLEAN_LIMIT ) {
			Proofestry_Queue::add( 'attachment', $post_id, 'mark', array( 'profile' => $profile ) );
			return array( 'queued' => true );
		}
		$r = Proofestry_Tasks::step( 'attachment', $post_id, 'mark', array( 'profile' => $profile ) );
		if ( 'done' !== $r['state'] ) {
			return new WP_Error( 'proofestry_mark', isset( $r['message'] ) && '' !== $r['message'] ? $r['message'] : __( 'Proofestry could not mark this image.', 'proofestry' ) );
		}
		$mark = get_post_meta( $post_id, '_proofestry_mark', true );
		return is_array( $mark ) ? $mark : array( 'profile' => $profile, 'status' => 'beta' );
	}

	/**
	 * @return void
	 */
	public function ajax_mark() {
		check_ajax_referer( 'proofestry_mark' );
		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! $id || 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) ) {
			wp_send_json_error( array( 'message' => __( 'You cannot edit this file.', 'proofestry' ) ), 403 );
		}
		$profile = isset( $_POST['profile'] ) ? sanitize_text_field( wp_unslash( $_POST['profile'] ) ) : (string) Proofestry_Settings::get( 'default_profile', 'eu-ai-act-art50' ); // phpcs:ignore WordPress.Security.NonceVerification
		if ( ! in_array( $profile, array( 'eu-ai-act-art50', 'ca-ai-transparency-act', 'provenance-only' ), true ) ) {
			$profile = 'eu-ai-act-art50';
		}
		$result = $this->mark_attachment( $id, $profile );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 200 );
		}
		if ( ! empty( $result['queued'] ) ) {
			wp_send_json_success( array( 'message' => __( 'This image is large, so it is being marked in the background. Reload the page in a few minutes.', 'proofestry' ) ) );
		}
		wp_send_json_success( array( 'message' => __( 'Marked. Reload the page to see the new state.', 'proofestry' ) ) );
	}

	/**
	 * Add a small "Content Credentials" badge under images that Proofestry marked, when the site owner turned that on.
	 *
	 * @param string $html  The block's HTML.
	 * @param array  $block The block.
	 * @return string
	 */
	public function badge( $html, $block ) {
		if ( ! isset( $block['blockName'] ) || 'core/image' !== $block['blockName'] || ! (int) Proofestry_Settings::get( 'show_badge', 0 ) ) {
			return $html;
		}
		if ( 1 !== preg_match( '/wp-image-(\d+)/', $html, $m ) || ! is_array( get_post_meta( (int) $m[1], '_proofestry_mark', true ) ) || false === strpos( $html, '</figure>' ) ) {
			return $html;
		}
		$badge = '<a class="proofestry-badge" href="https://www.proofestry.com/check/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Content Credentials', 'proofestry' ) . '</a>';
		return preg_replace( '/<\/figure>(?!.*<\/figure>)/s', $badge . '</figure>', $html, 1 );
	}

	/**
	 * @return void
	 */
	public function front_style() {
		if ( (int) Proofestry_Settings::get( 'show_badge', 0 ) ) {
			wp_register_style( 'proofestry-front', false, array(), PROOFESTRY_VERSION );
			wp_enqueue_style( 'proofestry-front' );
			wp_add_inline_style( 'proofestry-front', '.proofestry-badge{display:inline-block;margin-top:.25em;padding:0 .5em;border:1px solid currentColor;border-radius:1em;font-size:.75em;text-decoration:none;opacity:.8}' );
		}
	}
}
