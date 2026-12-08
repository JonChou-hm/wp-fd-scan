<?php
/**
 * One unit of background work on one attachment (or post): clean, mark, scan, check, timestamp or snapshot. A task is run in steps by the queue, so a big file never
 * ties up a web request: small files are sent in one call, files over the inline limits go through an upload job (up to 1 GiB, streamed from and to disk).
 * Every step returns an array: state 'done', 'wait' (check again in `seconds`), 'defer' (rate limited), 'halt' (the key is not accepted), 'skip' or 'fail'.
 *
 * @package Proofestry
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Proofestry_Tasks {

	/** Units a call uses on a plan (a result costs this; creating a job costs 1 more). */
	const WEIGHTS = array(
		'clean'      => 1,
		'privacy'    => 1,
		'provenance' => 1,
		'scan_file'  => 2,
		'redactions' => 3,
		'timestamp'  => 2,
		'snapshot'   => 3,
		'mark'       => 30,
	);

	const CLEAN_TYPES = array( 'image/jpeg', 'image/png', 'image/webp' );
	const MARK_TYPES  = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif' );
	const PRIV_TYPES  = array( 'image/heic', 'image/heif', 'video/mp4', 'video/quicktime', 'video/x-msvideo', 'video/x-matroska', 'video/webm', 'video/x-m4v' );
	const PROV_TYPES  = array( 'image/jpeg', 'image/png', 'image/webp', 'image/heic', 'image/heif', 'image/avif', 'image/tiff', 'video/mp4', 'video/quicktime' );
	const DOC_TYPES   = array(
		'application/pdf',
		'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
		'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
		'application/vnd.openxmlformats-officedocument.presentationml.presentation',
		'text/plain',
	);

	/** Kind => array( API path, post meta key ) for the tasks that only record a report. */
	const REPORTS = array(
		'scan_file'  => array( '/v1/scan/file', '_proofestry_scan' ),
		'redactions' => array( '/v1/redactions/check', '_proofestry_redact' ),
		'provenance' => array( '/v1/scan/provenance', '_proofestry_prov' ),
		'privacy'    => array( '/v1/scan/metadata', '_proofestry_privacy' ),
	);

	/**
	 * Can this kind of work run on this attachment (by its type)?
	 *
	 * @param int    $post_id Attachment id.
	 * @param string $kind    Kind.
	 * @return bool
	 */
	public static function eligible( $post_id, $kind ) {
		$mime = (string) get_post_mime_type( $post_id );
		switch ( $kind ) {
			case 'clean':
				return in_array( $mime, self::CLEAN_TYPES, true );
			case 'mark':
				return in_array( $mime, self::MARK_TYPES, true );
			case 'privacy':
				return in_array( $mime, self::PRIV_TYPES, true );
			case 'provenance':
				return in_array( $mime, self::PROV_TYPES, true );
			case 'scan_file':
				return in_array( $mime, self::DOC_TYPES, true );
			case 'redactions':
				return 'application/pdf' === $mime;
			case 'timestamp':
				return 'attachment' === get_post_type( $post_id );
		}
		return false;
	}

	/**
	 * @return Proofestry_Client|null
	 */
	private static function client() {
		$key = Proofestry_Settings::key();
		return '' === $key ? null : new Proofestry_Client( $key );
	}

	/**
	 * Run the next step of a task.
	 *
	 * @param string $type  'attachment' or 'post'.
	 * @param int    $id    Id.
	 * @param string $kind  Kind.
	 * @param array  $opts  Options stored with the queue entry (mark: profile).
	 * @return array
	 */
	public static function step( $type, $id, $kind, array $opts = array() ) {
		$client = self::client();
		if ( ! $client ) {
			return array( 'state' => 'halt', 'message' => __( 'No Proofestry API key is set.', 'proofestry' ) );
		}
		if ( 'post' === $type ) {
			return 'snapshot' === $kind ? self::step_snapshots( $client, $id ) : array( 'state' => 'skip' );
		}
		if ( 'attachment' !== get_post_type( $id ) || ! self::eligible( $id, $kind ) ) {
			return array( 'state' => 'skip' );
		}
		$file = get_attached_file( $id );
		if ( ! $file || ! is_readable( $file ) ) {
			return array( 'state' => 'fail', 'message' => __( 'The file could not be read.', 'proofestry' ) );
		}
		$size = filesize( $file );
		if ( false === $size || $size < 1 ) {
			return array( 'state' => 'skip' );
		}
		if ( $size > Proofestry_Client::MAX_FILE ) {
			return array( 'state' => 'skip', 'message' => __( 'The file is larger than 1 GiB, which is the most Proofestry takes.', 'proofestry' ) );
		}
		switch ( $kind ) {
			case 'clean':
				return self::step_replace( $client, $id, $file, $size, 'clean', array() );
			case 'mark':
				return self::step_replace( $client, $id, $file, $size, 'mark', $opts );
			case 'timestamp':
				return self::step_timestamp( $client, $id, $file );
			default:
				return self::step_report( $client, $id, $file, $size, $kind );
		}
	}

	/**
	 * An API error as a step result.
	 *
	 * @param WP_Error $error Error from the client.
	 * @return array
	 */
	private static function from_error( $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		if ( 429 === $status ) {
			return array( 'state' => 'defer', 'seconds' => max( 5, (int) ( $data['retry_after'] ?? 30 ) ) );
		}
		if ( 401 === $status || 402 === $status ) {
			return array( 'state' => 'halt', 'message' => $error->get_error_message() );
		}
		if ( 409 === $status ) {
			return array( 'state' => 'skip', 'reason' => 'credentials', 'message' => $error->get_error_message() );
		}
		if ( 415 === $status ) {
			return array( 'state' => 'skip', 'reason' => 'unsupported' );
		}
		return array( 'state' => 'fail', 'message' => $error->get_error_message(), 'retry' => 0 === $status || $status >= 500 );
	}

	/**
	 * Create, upload and follow an upload job. State lives in post meta so each step is short.
	 *
	 * @param Proofestry_Client $client    Client.
	 * @param int               $id        Attachment id.
	 * @param string            $file      File path.
	 * @param int               $size      Size.
	 * @param string            $kind      Task kind (names the state meta).
	 * @param string            $tool_path API path under /sub.
	 * @param array             $options   Job creation options.
	 * @param array             $headers   Extra headers (ledger token).
	 * @return array 'state' => 'result' with the result, or a wait/fail/defer/halt state.
	 */
	private static function run_job( $client, $id, $file, $size, $kind, $tool_path, array $options = array(), array $headers = array() ) {
		$meta  = '_proofestry_job_' . $kind;
		$state = get_post_meta( $id, $meta, true );
		if ( ! is_array( $state ) || empty( $state['job_id'] ) ) {
			$job = $client->job_create( $tool_path, basename( $file ), $size, $options, $headers );
			if ( is_wp_error( $job ) ) {
				return self::from_error( $job );
			}
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged
			}
			$up = $client->job_upload( $job['upload'], $file );
			if ( is_wp_error( $up ) ) {
				return self::from_error( $up );
			}
			update_post_meta( $id, $meta, array( 'job_id' => (string) $job['job_id'], 'token' => (string) $job['token'], 'path' => $tool_path, 'at' => time(), 'size' => $size, 'mtime' => filemtime( $file ) ) );
			return array( 'state' => 'wait', 'seconds' => 10 );
		}
		if ( (int) $state['size'] !== $size || (int) $state['mtime'] !== (int) filemtime( $file ) || $state['path'] !== $tool_path ) {
			delete_post_meta( $id, $meta );                                      // the file changed while its job ran: start over with the new file
			return array( 'state' => 'wait', 'seconds' => 1 );
		}
		$status = $client->job_status( $tool_path, $state['job_id'], $state['token'] );
		if ( is_wp_error( $status ) ) {
			$data = $status->get_error_data();
			if ( is_array( $data ) && 404 === (int) ( $data['status'] ?? 0 ) ) {
				delete_post_meta( $id, $meta );                                  // the job expired or is unknown: start over
				return array( 'state' => 'wait', 'seconds' => 1 );
			}
			return self::from_error( $status );
		}
		$st = isset( $status['status'] ) ? (string) $status['status'] : '';
		if ( 'failed' === $st ) {
			delete_post_meta( $id, $meta );
			$message = ! empty( $status['error_message'] ) ? sanitize_text_field( $status['error_message'] ) : __( 'Proofestry could not process the file.', 'proofestry' );
			return array( 'state' => 'fail', 'message' => $message, 'retry' => false );
		}
		if ( 'done' !== $st ) {
			if ( 'awaiting_upload' === $st && time() - (int) $state['at'] > 1200 ) {
				delete_post_meta( $id, $meta );                                  // the upload form expired: send again
				return array( 'state' => 'wait', 'seconds' => 1 );
			}
			$waited = time() - (int) $state['at'];
			return array( 'state' => 'wait', 'seconds' => $waited < 60 ? 10 : ( $waited < 600 ? 30 : 60 ) );
		}
		$result = $client->job_result( $tool_path, isset( $status['tier'] ) ? (string) $status['tier'] : 't1', $state['job_id'], $state['token'] );
		if ( is_wp_error( $result ) ) {
			return self::from_error( $result );
		}
		delete_post_meta( $id, $meta );
		return array( 'state' => 'result', 'result' => $result );
	}

	/**
	 * Clean or mark: the file is replaced by the produced copy. Files up to 1 MiB are sent in one call; larger files go through a job and the copy is downloaded to disk.
	 *
	 * @param Proofestry_Client $client Client.
	 * @param int               $id     Attachment id.
	 * @param string            $file   Path.
	 * @param int               $size   Size.
	 * @param string            $kind   'clean' or 'mark'.
	 * @param array             $opts   Mark: profile.
	 * @return array
	 */
	private static function step_replace( $client, $id, $file, $size, $kind, array $opts ) {
		$produced = null; // Either bytes (inline) or a downloaded temp file (job).
		$report   = array();
		$headers  = array();
		$options  = array();
		if ( 'mark' === $kind ) {
			$built = self::mark_options( $client, isset( $opts['profile'] ) ? (string) $opts['profile'] : '' );
			if ( is_wp_error( $built ) ) {
				return array( 'state' => 'fail', 'message' => $built->get_error_message(), 'retry' => false );
			}
			$options = $built['options'];
			$headers = $built['headers'];
		}
		if ( $size <= Proofestry_Client::CLEAN_LIMIT ) {
			$bytes = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $bytes ) {
				return array( 'state' => 'fail', 'message' => __( 'The file could not be read.', 'proofestry' ) );
			}
			$result = 'mark' === $kind ? $client->mark( $bytes, $options, isset( $built['ledger_token'] ) ? $built['ledger_token'] : '' ) : $client->clean( $bytes );
			unset( $bytes );
			if ( is_wp_error( $result ) ) {
				return self::from_error( $result );
			}
			$report   = $result['report'];
			$produced = array( 'bytes' => $result['bytes'] );
		} else {
			$path = 'mark' === $kind ? '/v1/provenance/mark' : '/v1/scan/metadata/clean';
			$run  = self::run_job( $client, $id, $file, $size, $kind, $path, $options, $headers );
			if ( 'result' !== $run['state'] ) {
				return $run;
			}
			$report = $run['result'];
			if ( 'clean' === $kind && empty( $report['changed'] ) ) {
				$produced = array( 'unchanged' => true );
			} else {
				$url = isset( $report['download_url'] ) ? (string) $report['download_url'] : '';
				$tmp = $file . '.proofestry-dl';
				if ( '' === $url ) {
					return array( 'state' => 'fail', 'message' => __( 'Proofestry returned no file.', 'proofestry' ), 'retry' => false );
				}
				$dl = $client->download( $url, $tmp );
				if ( is_wp_error( $dl ) ) {
					return self::from_error( $dl );
				}
				$produced = array( 'path' => $tmp );
			}
		}
		if ( empty( $produced['unchanged'] ) ) {
			if ( ! self::replace_file( $file, $produced ) ) {
				return array( 'state' => 'fail', 'message' => __( 'The processed file could not be saved.', 'proofestry' ), 'retry' => false );
			}
			require_once ABSPATH . 'wp-admin/includes/image.php';
			wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file ) );
		}
		if ( 'clean' === $kind ) {
			update_post_meta(
				$id,
				'_proofestry_clean',
				array(
					'status'  => ! empty( $report['changed'] ) ? 'cleaned' : 'nothing',
					'removed' => isset( $report['removed_fields'] ) && is_array( $report['removed_fields'] ) ? count( $report['removed_fields'] ) : 0,
					'risk'    => isset( $report['risk_before'] ) ? sanitize_key( $report['risk_before'] ) : '',
					'at'      => time(),
				)
			);
		} else {
			update_post_meta(
				$id,
				'_proofestry_mark',
				array(
					'asset_id' => isset( $report['asset_id'] ) ? sanitize_text_field( $report['asset_id'] ) : '',
					'profile'  => sanitize_text_field( isset( $report['profile'] ) ? $report['profile'] : ( $opts['profile'] ?? '' ) ),
					'status'   => isset( $report['status'] ) ? sanitize_key( $report['status'] ) : 'beta',
					'at'       => time(),
				)
			);
		}
		return array( 'state' => 'done' );
	}

	/**
	 * The mark request fields, including the site's compliance ledger.
	 *
	 * @param Proofestry_Client $client  Client.
	 * @param string            $profile Profile (empty: the site default).
	 * @return array|WP_Error array( 'options' => array, 'headers' => array, 'ledger_token' => string ).
	 */
	public static function mark_options( $client, $profile = '' ) {
		$profile = in_array( $profile, array( 'eu-ai-act-art50', 'ca-ai-transparency-act', 'provenance-only' ), true ) ? $profile : (string) Proofestry_Settings::get( 'default_profile', 'eu-ai-act-art50' );
		$ai      = 'provenance-only' !== $profile;
		$system  = trim( (string) Proofestry_Settings::get( 'system_name', '' ) );
		if ( $ai && '' === $system ) {
			return new WP_Error( 'proofestry_no_system', __( 'Enter the AI system name under Settings, Proofestry before marking an AI-generated image.', 'proofestry' ) );
		}
		$options = array( 'profile' => $profile, 'strip_metadata' => true );
		if ( $ai ) {
			$provider                  = trim( (string) Proofestry_Settings::get( 'provider_name', '' ) );
			$options['provider_name']  = '' !== $provider ? $provider : wp_strip_all_tags( get_bloginfo( 'name' ) );
			$options['system_name']    = $system;
			$options['system_version'] = trim( (string) Proofestry_Settings::get( 'system_version', '' ) ) ?: '1';
		}
		$headers = array();
		$token   = '';
		$ledger  = $client->ledger();
		if ( ! is_wp_error( $ledger ) ) {
			$options['ledger_id'] = $ledger['id'];
			$token                = $ledger['token'];
			$headers              = array( 'X-Resource-Token' => $token );
		}
		return array( 'options' => $options, 'headers' => $headers, 'ledger_token' => $token );
	}

	/**
	 * Put the produced file in place of the original, atomically.
	 *
	 * @param string $file     The attachment's file.
	 * @param array  $produced array( 'bytes' => string ) or array( 'path' => downloaded file ).
	 * @return bool
	 */
	private static function replace_file( $file, array $produced ) {
		if ( isset( $produced['path'] ) ) {
			if ( ! is_readable( $produced['path'] ) || filesize( $produced['path'] ) < 1 ) {
				wp_delete_file( $produced['path'] );
				return false;
			}
			if ( ! rename( $produced['path'], $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
				wp_delete_file( $produced['path'] );
				return false;
			}
			return true;
		}
		$tmp = $file . '.proofestry-tmp';
		if ( false === file_put_contents( $tmp, $produced['bytes'] ) || ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $tmp );
			return false;
		}
		return true;
	}

	/**
	 * A report task (scan_file, redactions, provenance, privacy): one call for files up to 4 MiB, an upload job above that.
	 *
	 * @param Proofestry_Client $client Client.
	 * @param int               $id     Attachment id.
	 * @param string            $file   Path.
	 * @param int               $size   Size.
	 * @param string            $kind   Kind.
	 * @return array
	 */
	private static function step_report( $client, $id, $file, $size, $kind ) {
		list( $path, $meta_key ) = self::REPORTS[ $kind ];
		if ( $size <= Proofestry_Client::SCAN_LIMIT ) {
			$result = $client->inline_file( $path, $file );
			if ( is_wp_error( $result ) ) {
				return self::from_error( $result );
			}
		} else {
			$run = self::run_job( $client, $id, $file, $size, $kind, $path );
			if ( 'result' !== $run['state'] ) {
				return $run;
			}
			$result = $run['result'];
		}
		update_post_meta( $id, $meta_key, self::summarize( $kind, $result ) );
		return array( 'state' => 'done' );
	}

	/**
	 * What is kept from a report: kinds of problem and a verdict, never file content.
	 *
	 * @param string $kind   Kind.
	 * @param array  $result The API result.
	 * @return array
	 */
	public static function summarize( $kind, array $result ) {
		$out = array( 'at' => time() );
		switch ( $kind ) {
			case 'scan_file':
				$out['risk']     = isset( $result['overall_risk'] ) ? sanitize_key( $result['overall_risk'] ) : 'unknown';
				$out['findings'] = array();
				foreach ( array_slice( isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array(), 0, 5 ) as $f ) {
					if ( is_array( $f ) && isset( $f['name'] ) ) {
						$out['findings'][] = sanitize_key( $f['name'] );
					}
				}
				break;
			case 'redactions':
				$out['verdict']    = isset( $result['verdict'] ) ? sanitize_key( $result['verdict'] ) : 'unreadable';
				$out['boxes']      = isset( $result['redaction_boxes'] ) ? (int) $result['redaction_boxes'] : 0;
				$out['characters'] = isset( $result['recoverable_characters'] ) ? (int) $result['recoverable_characters'] : 0;
				break;
			case 'provenance':
				$out['verdict'] = isset( $result['verdict'] ) ? sanitize_key( $result['verdict'] ) : 'no_signals_found';
				$out['c2pa']    = ! empty( $result['c2pa'] );
				break;
			case 'privacy':
				$out['risk']   = isset( $result['overall_risk'] ) ? sanitize_key( $result['overall_risk'] ) : 'unknown';
				$out['fields'] = array();
				foreach ( array_slice( isset( $result['findings'] ) && is_array( $result['findings'] ) ? $result['findings'] : array(), 0, 6 ) as $f ) {
					if ( is_array( $f ) && isset( $f['field'] ) ) {
						$out['fields'][] = sanitize_text_field( $f['field'] );
					}
				}
				break;
		}
		return $out;
	}

	/**
	 * A timestamp of the file's SHA-256 (the hash is sent, never the file; it is computed by streaming, so any size works).
	 *
	 * @param Proofestry_Client $client Client.
	 * @param int               $id     Attachment id.
	 * @param string            $file   Path.
	 * @return array
	 */
	private static function step_timestamp( $client, $id, $file ) {
		$hash = hash_file( 'sha256', $file );
		if ( false === $hash ) {
			return array( 'state' => 'fail', 'message' => __( 'The file could not be read.', 'proofestry' ) );
		}
		$result = $client->request( 'POST', '/v1/timestamps', array( 'sha256' => $hash, 'label' => substr( 'wordpress-attachment-' . $id, 0, 100 ) ), 30 );
		if ( is_wp_error( $result ) ) {
			return self::from_error( $result );
		}
		update_post_meta(
			$id,
			'_proofestry_ts',
			array(
				'id'     => isset( $result['id'] ) ? sanitize_text_field( $result['id'] ) : '',
				'sha256' => $hash,
				'time'   => isset( $result['timestamp']['gen_time'] ) ? sanitize_text_field( $result['timestamp']['gen_time'] ) : '',
				'at'     => time(),
			)
		);
		return array( 'state' => 'done' );
	}

	/**
	 * Snapshot the external links of a published post (up to 10, 3 units each). Each call is one URL; links already snapshotted are not repeated.
	 *
	 * @param Proofestry_Client $client Client.
	 * @param int               $id     Post id.
	 * @return array
	 */
	private static function step_snapshots( $client, $id ) {
		$post = get_post( $id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			return array( 'state' => 'skip' );
		}
		$done = get_post_meta( $id, '_proofestry_snapshots', true );
		$done = is_array( $done ) ? $done : array();
		foreach ( self::external_links( $post->post_content ) as $url ) {
			if ( isset( $done[ $url ] ) ) {
				continue;
			}
			$result = $client->request( 'POST', '/v1/snapshots', array( 'url' => $url ), 40 );
			if ( is_wp_error( $result ) ) {
				$data = $result->get_error_data();
				if ( is_array( $data ) && in_array( (int) ( $data['status'] ?? 0 ), array( 429, 401, 402 ), true ) ) {
					update_post_meta( $id, '_proofestry_snapshots', $done );
					return self::from_error( $result );
				}
				$done[ $url ] = array( 'error' => 1 );                              // a page that cannot be fetched is not retried every time
				continue;
			}
			$done[ $url ] = array( 'id' => isset( $result['id'] ) ? sanitize_text_field( $result['id'] ) : '', 'at' => time() );
			update_post_meta( $id, '_proofestry_snapshots', $done );
			return array( 'state' => 'wait', 'seconds' => 2 );                      // one link per step keeps a step short; the queue calls again
		}
		update_post_meta( $id, '_proofestry_snapshots', $done );
		return array( 'state' => 'done' );
	}

	/**
	 * Up to ten distinct links to other sites in post content.
	 *
	 * @param string $content Post content.
	 * @return string[]
	 */
	public static function external_links( $content ) {
		$home = wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array();
		if ( preg_match_all( '/href=["\'](https?:\/\/[^"\'\s<>]+)["\']/i', (string) $content, $m ) ) {
			foreach ( $m[1] as $url ) {
				$url  = esc_url_raw( html_entity_decode( $url ) );
				$host = $url ? wp_parse_url( $url, PHP_URL_HOST ) : '';
				if ( '' === $url || ! $host || $host === $home || strlen( $url ) > 2048 ) {
					continue;
				}
				$out[ $url ] = $url;
				if ( count( $out ) >= 10 ) {
					break;
				}
			}
		}
		return array_values( $out );
	}
}
