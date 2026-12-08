<?php
/**
 * Journaled exact-duplicate reference rewrites. Attachments and files are retained.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Every operation has a read-only preview, durable intent and conflict-aware rollback. */
final class Merge {
	const PREFIX = 'safe_media_cleaner_merge_';
	const GUARD  = '_safe_media_cleaner_merge_guard';
	const ACTIVE = 'safe_media_cleaner_reference_active';
	// Source metadata bounds: raw bytes transported, decoded nesting and visited values.
	const SOURCE_BYTES = 262144;
	const SOURCE_DEPTH = 24;
	const SOURCE_NODES = 50000;

	/** Protect rollback payloads from ordinary Media Library deletion. */
	public static function init(): void {
		add_filter(
			'pre_delete_attachment',
			static function ( $delete, $post ) {
				return null !== $delete ? $delete : ( self::is_protected( (int) $post->ID ) ? false : null );
			},
			PHP_INT_MAX - 1,
			2
		);
	}

	/**
	 * Payloads remain protected while their saved reference changes can be rolled back.
	 *
	 * @param int $id Attachment ID.
	 */
	public static function is_protected( int $id ): bool {
		foreach ( (array) get_post_meta( $id, self::GUARD, true ) as $token ) {
			$job = get_option( self::PREFIX . $token );
			if ( is_array( $job ) && 'rolled_back' !== ( $job['status'] ?? '' ) ) {
				return true; }
		}
		return false;
	}

	/**
	 * Persist per-payload guards before any reference can change.
	 *
	 * @param array $job Journal state.
	 * @throws \RuntimeException Guard persistence failure.
	 */
	private static function guard( array $job ): void {
		foreach ( array_merge( array( $job['plan']['canonical'] ), $job['plan']['retired'] ) as $id ) {
			$tokens = array_values( array_unique( array_merge( (array) get_post_meta( $id, self::GUARD, true ), array( $job['token'] ) ) ) );
			$tokens = array_values(
				array_filter(
					$tokens,
					static function ( $token ) {
						return is_string( $token ) && preg_match( '/^[a-f0-9]{48}$/D', $token );
					}
				)
			);
			if ( count( $tokens ) > 100 ) {
				throw new \RuntimeException( __( 'Resolve existing reference journals before creating another merge.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the presentation boundary.
			update_post_meta( $id, self::GUARD, $tokens );
			if ( get_post_meta( $id, self::GUARD, true ) !== $tokens ) {
				throw new \RuntimeException( __( 'Could not protect the merge payloads. Nothing was rewritten.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the presentation boundary.
		}
	}

	/**
	 * Preview exact-original duplicates and supported reference writes without saving state.
	 *
	 * @param int   $canonical Canonical attachment.
	 * @param array $retired Retired attachments, whose payloads always remain intact.
	 * @throws \RuntimeException Unsupported source, access or file identity.
	 */
	public static function preview( int $canonical, array $retired ): array {
		self::authorize();
		$error = Storage::mutation_error();
		if ( $error ) {
			throw new \RuntimeException( $error->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		}
		$retired = array_values( array_unique( array_diff( array_filter( array_map( 'absint', $retired ) ), array( $canonical ) ) ) );
		if ( ! $retired || count( $retired ) > 10 || Index::generation() < 1 || 'running' === Scan_Runner::state()['status'] ) {
			throw new \RuntimeException( __( 'Select one canonical image and up to ten duplicates after a complete scan.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		}
		$all        = array_merge( array( $canonical ), $retired );
		$identities = array();
		$urls       = array();
		$ids        = array_fill_keys( $retired, $canonical );
		$names      = array();
		$writes     = array();
		$blocked    = array();
		$derived    = array();
		$uploads    = wp_get_upload_dir();
		if ( Acf_Context::incomplete( Index::generation() ) ) {
			$blocked[] = array(
				'source_type' => 'acf',
				'source_id'   => 0,
				'source_key'  => '',
				'reason'      => 'acf_scan_incomplete',
			);
		}
		foreach ( $all as $id ) {
			if ( 'attachment' !== get_post_type( $id ) || ! current_user_can( 'edit_post', $id ) || Quarantine::records_for( array( $id ) ) ) {
				throw new \RuntimeException( __( 'Every merge item must be editable, local and outside quarantine.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
			}
			if ( Quarantine::shared_with( $id ) ) {
				throw new \RuntimeException( __( 'Translation/shared-file reference merges need a language mapping and are not supported yet. No references were changed.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the presentation boundary.
			}
			$fingerprint = Duplicate_Scanner::fingerprint( $uploads['basedir'], (string) get_post_meta( $id, '_wp_attached_file', true ) );
			if ( empty( $fingerprint['sha256'] ) ) {
				throw new \RuntimeException( __( 'A selected original cannot be fingerprinted safely.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
			$identities[ $id ] = $fingerprint;
			if ( $id !== $canonical ) {
				if ( $fingerprint['sha256'] !== $identities[ $canonical ]['sha256'] || $fingerprint['path'] === $identities[ $canonical ]['path'] ) {
					throw new \RuntimeException( __( 'Only distinct paths with byte-identical originals can be rewritten.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				}
				$urls[ wp_get_attachment_url( $id ) ]         = wp_get_attachment_url( $canonical );
				$names[ wp_basename( $fingerprint['path'] ) ] = wp_basename( $identities[ $canonical ]['path'] );
				$old_meta                                     = wp_get_attachment_metadata( $id );
				$new_meta                                     = wp_get_attachment_metadata( $canonical );
				foreach ( (array) ( $old_meta['sizes'] ?? array() ) as $size => $old_size ) {
					$new_size = $new_meta['sizes'][ $size ] ?? null;
					if ( ! is_array( $new_size ) || (int) ( $old_size['width'] ?? 0 ) !== (int) ( $new_size['width'] ?? 0 ) || (int) ( $old_size['height'] ?? 0 ) !== (int) ( $new_size['height'] ?? 0 ) ) {
						continue; }
					$old_path = ( '.' === dirname( $fingerprint['path'] ) ? '' : dirname( $fingerprint['path'] ) . '/' ) . ( $old_size['file'] ?? '' );
					$new_path = ( '.' === dirname( $identities[ $canonical ]['path'] ) ? '' : dirname( $identities[ $canonical ]['path'] ) . '/' ) . ( $new_size['file'] ?? '' );
					$old_hash = Duplicate_Scanner::fingerprint( $uploads['basedir'], $old_path );
					$new_hash = Duplicate_Scanner::fingerprint( $uploads['basedir'], $new_path );
					if ( ! empty( $old_hash['sha256'] ) && ( $new_hash['sha256'] ?? '' ) === $old_hash['sha256'] ) {
						$urls[ rtrim( $uploads['baseurl'], '/' ) . '/' . $old_path ] = rtrim( $uploads['baseurl'], '/' ) . '/' . $new_path;
					}
				}
			}
		}
		global $wpdb;
		$table = Installer::table( 'refs' );
		$list  = implode( ',', array_map( 'intval', $retired ) );
		$refs  = $wpdb->get_results( $wpdb->prepare( "SELECT DISTINCT source_type,source_id,source_key FROM {$table} WHERE generation=%d AND attachment_id IN ({$list}) LIMIT 101", Index::generation() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Internal identifier and integer-normalized IDs; bounded source plan.
		if ( $wpdb->last_error || count( $refs ) > 100 ) {
			throw new \RuntimeException( __( 'Merge references exceed the preview budget or could not be read.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		$shortcode_proof = null;
		foreach ( $refs as $ref ) {
			$type = $ref['source_type'];
			$id   = (int) $ref['source_id'];
			$key  = $ref['source_key'];
			// Keep generated HTML evidence indexed; only its owning document writer
			// can turn it into an explicit, still-unresolved cache dependency.
			if ( 'builder' === $type && '_elementor_element_cache' === $key ) {
				$derived[] = $ref;
				continue; }
			if ( ! in_array( $type, array( 'post_content', 'post_excerpt', 'featured_image', 'woocommerce', 'builder', 'acf', 'post_meta' ), true ) || ! $id || ! current_user_can( 'edit_post', $id ) || 191 <= strlen( $key ) ) {
				$blocked[] = $ref;
				continue;
			}
			$shortcode = 'builder' === $type && '' === $key;
			$kind      = $shortcode ? 'post_content' : ( in_array( $type, array( 'post_content', 'post_excerpt' ), true ) ? $type : 'meta' );
			$bricks    = 'builder' === $type && in_array( $key, Reference_Writer::BRICKS_KEYS, true );
			$beaver    = 'builder' === $type && in_array( $key, Reference_Writer::BEAVER_KEYS, true );
			// Saved rows/modules feed global nodes whose copies live in other layouts.
			if ( $beaver && 'fl-builder-template' === get_post_type( $id ) ) {
				$ref['reason'] = 'beaver_template_source';
				$blocked[]     = $ref;
				continue; }
			if ( 'meta' === $kind ) {
				// Live, bounded, non-instantiating read: indexed state can be stale or altered.
				$source = self::source( $id, $key );
				if ( '' !== $source['issue'] ) {
					$reasons       = array(
						'object_storage'            => $beaver ? 'beaver_object_storage' : ( $bricks ? 'bricks_unsupported_format' : 'merge_source_object_storage' ),
						'merge_source_noncanonical' => $beaver ? 'beaver_unsupported_format' : ( $bricks ? 'bricks_unsupported_format' : 'merge_source_noncanonical' ),
					);
					$ref['reason'] = $reasons[ $source['issue'] ] ?? $source['issue'];
					$blocked[]     = $ref;
					continue; }
				$before = $source['value'];
			} else {
				$before = get_post_field( $kind, $id, 'raw' );
			}
			$encoded = wp_json_encode( $before );
			if ( false === $encoded || strlen( $encoded ) > 65536 ) {
				$ref['reason'] = 'merge_source_oversized';
				$blocked[]     = $ref;
				continue; }
			$variant_proof = null;
			$photo_context = array();
			$context       = null;
			$writer        = 'meta' === $kind ? 'meta' : 'content';
			if ( 'meta' === $kind ) {
				$companion = Acf_Context::companion( $id, $key );
				if ( 'acf' === $type || $companion ) {
					try {
						$context = Acf_Context::capture( $id, $key );
					} catch ( \RuntimeException $error ) {
						$ref['reason'] = $error->getMessage();
						$blocked[]     = $ref;
						continue;
					}
				}
			}
			if ( $shortcode ) {
				try {
					if ( in_array( get_post_type( $id ), array( 'et_pb_layout', 'vc_grid_item' ), true ) ) {
						throw new \RuntimeException( 'shortcode_template_source' );
					}
					if ( null === $shortcode_proof ) {
						$shortcode_proof = Media_Variants::capture( $ids, $identities );
					}
					$variant_proof = $shortcode_proof;
					$after         = Scan\Shortcode_Media::rewrite( (string) $before, $ids, $urls );
				} catch ( \RuntimeException $error ) {
					$ref['reason'] = $error->getMessage();
					$blocked[]     = $ref;
					continue;
				}
				$writer = 'shortcode-builders:' . Scan\Shortcode_Media::VERSION;
			} elseif ( 'meta' !== $kind ) {
				try {
					if ( null === $shortcode_proof ) {
						$shortcode_proof = Media_Variants::capture( $ids, $identities );
					}
					$variant_proof = $shortcode_proof;
					$after         = Reference_Writer::content( (string) $before, $ids, $urls );
					$writer        = 'content:2';
				} catch ( \RuntimeException $error ) {
					$ref['reason'] = $error->getMessage();
					$blocked[]     = $ref;
					continue;
				}
			} elseif ( null !== $context ) {
				try {
					$after = Acf_Writer::rewrite( $before, $context['type'], $ids );
				} catch ( \RuntimeException $error ) {
					$ref['reason'] = $error->getMessage();
					$blocked[]     = $ref;
					continue;
				}
				$writer = 'acf:' . Acf_Writer::VERSION;
			} elseif ( '_thumbnail_id' === $key ) {
				$after = isset( $ids[ (int) $before ] ) ? (string) $canonical : $before;
			} elseif ( '_product_image_gallery' === $key ) {
				$after = implode(
					',',
					array_map(
						static function ( $id ) use ( $ids ) {
							return (string) ( $ids[ (int) $id ] ?? $id );
						},
						explode( ',', (string) $before )
					)
				);
			} elseif ( '_elementor_data' === $key && is_string( $before ) ) {
				$data = json_decode( $before, true, 24 );
				if ( ! is_array( $data ) ) {
					$blocked[] = $ref;
					continue; }
				$after  = wp_json_encode( Reference_Writer::media_value( $data, $ids, $urls ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				$writer = 'elementor';
			} elseif ( $bricks ) {
				// Rollback must restore the stored bytes; source() already required canonical bytes.
				if ( ! is_array( $before ) ) {
					$ref['reason'] = 'bricks_unsupported_format';
					$blocked[]     = $ref;
					continue; }
				try {
					$after = Reference_Writer::bricks( $before, $ids, $urls, $names );
				} catch ( \RuntimeException $error ) {
					$ref['reason'] = $error->getMessage();
					$blocked[]     = $ref;
					continue;
				}
				$writer = 'bricks:' . Reference_Writer::BRICKS_VERSION;
			} elseif ( $beaver ) {
				if ( ! is_array( $before ) ) {
					$ref['reason'] = 'beaver_unsupported_format';
					$blocked[]     = $ref;
					continue; }
				try {
					$caches = array();
					foreach ( Beaver_Codec::arrays( $before ) as $node ) {
						$settings = $node['settings'] ?? array();
						if ( ! empty( $settings['data'] ) && isset( $ids[ (int) ( $settings['photo'] ?? 0 ) ] ) ) {
							$target = $ids[ (int) $settings['photo'] ];
							if ( ! isset( $caches[ $target ] ) ) {
								$captured          = Beaver_Photo_Context::capture( $target );
								$caches[ $target ] = $captured['data'];
								$photo_context[]   = $captured['context'];
							}
						}
					}
					$after = Reference_Writer::beaver( $before, $ids, $urls, $caches );
				} catch ( \RuntimeException $error ) {
					$ref['reason'] = $error->getMessage();
					$blocked[]     = $ref;
					continue;
				}
				$writer = $photo_context ? 'beaver:3' : 'beaver:' . Reference_Writer::BEAVER_VERSION;
			} else {
				// Generic readers and ACF field labels are not a typed write contract.
				$ref['reason'] = 'merge_unsupported_source';
				$blocked[]     = $ref;
				continue;
			}

			// Verification must read the whole rewritten value; a partial read cannot
			// prove that no retired reference remains.
			$verify = Scan\Extractor::extract_result( $beaver ? Beaver_Codec::arrays( $after ) : $after, $key );
			if ( ! $verify['complete'] ) {
				$ref['reason'] = 'merge_verification_incomplete';
				$blocked[]     = $ref;
				continue; }
			$remaining   = array_values(
				array_filter(
					$verify['refs'],
					static function ( $entry ) {
						return 'strong' === $entry['strength'];
					}
				)
			);
			$resolved    = ( new Scan\Url_Resolver( Index::generation() ) )->resolve_many( $remaining );
			$unrewritten = false;
			foreach ( $resolved as $matches ) {
				if ( array_intersect( $retired, $matches ) ) {
					$unrewritten = true;
					break; }
			}
			if ( $unrewritten ) {
				$blocked[] = $ref;
				continue; }
			if ( $beaver ? serialize( $after ) === serialize( $before ) : $after === $before ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Beaver trees were validated by the bounded codec.
				$blocked[] = $ref;
				continue; }
			$writes[ $kind . ':' . $id . ':' . $key ] = array(
				'kind'   => $kind,
				'id'     => $id,
				'key'    => $key,
				'writer' => $writer,
				'before' => $beaver ? Beaver_Codec::snapshot( $before ) : $before,
				'after'  => $beaver ? Beaver_Codec::snapshot( $after ) : $after,
			);
			if ( null !== $variant_proof ) {
				$writes[ $kind . ':' . $id . ':' . $key ]['variant_proof'] = $variant_proof;
			}
			if ( $photo_context ) {
				$writes[ $kind . ':' . $id . ':' . $key ]['beaver_photo_context'] = $photo_context;
			}
			if ( null !== $context ) {
				$writes[ $kind . ':' . $id . ':' . $key ]['acf_context'] = $context;
			}
		}
		$dependencies = array();
		foreach ( $derived as $ref ) {
			$owner = $writes[ 'meta:' . $ref['source_id'] . ':_elementor_data' ] ?? null;
			if ( ! $owner || 'elementor' !== $owner['writer'] ) {
				$ref['reason'] = 'cache_primary_source_not_rewritten';
				$blocked[]     = $ref;
			} else {
				$ref['status']  = 'regeneration_required';
				$dependencies[] = $ref;
			}
		}
		$plan                 = array(
			'canonical'          => $canonical,
			'retired'            => $retired,
			'generation'         => Index::generation(),
			'identities'         => $identities,
			'writes'             => array_values( $writes ),
			'cache_dependencies' => $dependencies,
			'blocked'            => $blocked,
			'files_retained'     => true,
			'retirement_allowed' => false,
			// Builder CSS/JS caches can embed old background URLs until regenerated.
			'cache_review'       => array_values(
				array_intersect_key(
					array(
						'bricks:' . Reference_Writer::BRICKS_VERSION => 'bricks_css',
						'elementor' => 'elementor_css',
						'shortcode-builders:' . Scan\Shortcode_Media::VERSION => 'shortcode_builder_css',
						'beaver:' . Reference_Writer::BEAVER_VERSION => 'beaver_cache',
						'beaver:3'  => 'beaver_cache',
					),
					array_flip( array_column( $writes, 'writer' ) )
				)
			),
		);
		$plan['cache_review'] = array_values( array_unique( $plan['cache_review'] ) );
		if ( strlen( wp_json_encode( $plan ) ) > MB_IN_BYTES ) {
			throw new \RuntimeException( __( 'Merge journal exceeds its bounded storage limit.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		$plan['digest'] = hash( 'sha256', wp_json_encode( $plan ) );
		return $plan;
	}

	/**
	 * Recreate and approve a preview; persist original values before any write.
	 *
	 * @param int    $canonical Canonical attachment.
	 * @param array  $retired Retired attachments.
	 * @param string $digest Exact preview digest acknowledged by the administrator.
	 * @throws \RuntimeException Preview changed or unsupported references exist.
	 */
	public static function start( int $canonical, array $retired, string $digest ): array {
		if ( Merge_Retirement::busy() ) {
			throw new \RuntimeException( 'retirement_busy' ); }
		$plan = self::preview( $canonical, $retired );
		if ( ! hash_equals( $plan['digest'], $digest ) || $plan['blocked'] || ! $plan['writes'] ) {
			throw new \RuntimeException( __( 'Preview changed, has unsupported references or contains no supported writes. Nothing was changed.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		}
		$token = bin2hex( random_bytes( 24 ) );
		self::claim( $token );
		$job = array(
			'token'     => $token,
			'owner'     => get_current_user_id(),
			'created'   => time(),
			'plan'      => $plan,
			'cursor'    => 0,
			'status'    => 'applying',
			'conflicts' => array(),
		);
		if ( ! add_option( self::PREFIX . $token, $job, '', false ) ) {
			delete_option( self::ACTIVE );
			throw new \RuntimeException( __( 'Could not save the merge recovery journal.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		self::guard( $job );
		return self::present( $job );
	}

	/**
	 * Apply or roll back one source under the media-operation lock.
	 *
	 * @param string $token Journal token.
	 * @param bool   $rollback Explicit rollback intent.
	 * @throws \RuntimeException Busy, changed source or persistence failure.
	 */
	public static function step( string $token, bool $rollback = false ): array {
		if ( Merge_Retirement::busy() ) {
			throw new \RuntimeException( 'retirement_busy' ); }
		self::authorize();
		global $wpdb;
		$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live advisory lock, never cached.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			throw new \RuntimeException( __( 'Another media operation is running.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped, WordPress.DB.DirectDatabaseQuery -- Live operation lock.
		try {
			$job      = self::job( $token );
			$approved = $job['plan'];
			$digest   = $approved['digest'] ?? null;
			unset( $approved['digest'] );
			$encoded = wp_json_encode( $approved );
			if ( ! is_string( $digest ) || false === $encoded || ! hash_equals( $digest, hash( 'sha256', $encoded ) ) ) {
				throw new \RuntimeException( 'merge_journal_digest_changed' );
			}
			if ( ! empty( $job['retirement'] ) && in_array( $job['status'], array( 'applied', 'rolling_back' ), true ) ) {
				if ( $rollback || 'rolling_back' === $job['status'] ) {
					$rows = Merge_Retirement::recovery_ids( $job );
					if ( $rows ) {
						$job['retirement']['status'] = 'restoring';
						self::save( $job );
						$restored = Quarantine::restore( $rows );
						if ( $restored['failed'] ) {
							throw new \RuntimeException( 'retirement_restore_before_rollback_required' ); }
						$job['retirement']['status'] = 'restored';
						self::save( $job );
					}
				} elseif ( 'applied' === $job['status'] ) {
					return self::present( $job );
				}
			}
			// Validate representation before changing a lease, rollback state or no-op receipt.
			$live_photo_context = ! $rollback && ! in_array( $job['status'], array( 'rolling_back', 'rolled_back', 'applied' ), true );
			$photo_checks       = array();
			$variant_checks     = array();
			foreach ( $job['plan']['writes'] as $planned_write ) {
				$photo_key = hash( 'sha256', wp_json_encode( $planned_write['beaver_photo_context'] ?? null ) );
				if ( 'beaver:3' === ( $planned_write['writer'] ?? '' ) && ! isset( $photo_checks[ $photo_key ] ) ) {
					Beaver_Photo_Context::verify( $planned_write, $live_photo_context );
					$photo_checks[ $photo_key ] = true;
				}
				$variant_key = hash( 'sha256', wp_json_encode( $planned_write['variant_proof'] ?? null ) );
				if ( in_array( $planned_write['writer'] ?? '', array( 'shortcode-builders:1', 'content:2' ), true ) && ! isset( $variant_checks[ $variant_key ] ) ) {
					Media_Variants::verify( $planned_write );
					$variant_checks[ $variant_key ] = true;
				}
				if ( 'meta' === $planned_write['kind'] && in_array( $planned_write['key'], Reference_Writer::BEAVER_KEYS, true ) ) {
					self::write_bytes( $planned_write, $planned_write['before'] );
					self::write_bytes( $planned_write, $planned_write['after'] );
				}
			}
			if ( ( $rollback && 'rolled_back' !== $job['status'] ) || ! in_array( $job['status'], array( 'applied', 'rolled_back' ), true ) ) {
				self::claim( $token ); }
			if ( $rollback && ! in_array( $job['status'], array( 'rolling_back', 'rolled_back' ), true ) ) {
				$job['status'] = 'rolling_back';
				$job['cursor'] = count( $job['plan']['writes'] ) - 1;
				self::save( $job );
			}
			if ( in_array( $job['status'], array( 'applied', 'rolled_back' ), true ) ) {
				return self::present( $job ); }
			$is_rollback = 'rolling_back' === $job['status'];
			if ( ! $is_rollback ) {
				if ( Acf_Context::incomplete( Index::generation() ) ) {
					throw new \RuntimeException( __( 'ACF scan coverage is incomplete. Resolve unsupported sources and complete a new scan before applying this merge. The journal was retained.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Escaped at the presentation boundary.
				}
				$error = Storage::mutation_error();
				if ( $error ) {
					throw new \RuntimeException( $error->get_error_message() ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				foreach ( $job['plan']['identities'] as $id => $identity ) {
					$fresh = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $identity['path'] );
					if ( empty( $fresh['sha256'] ) || $identity['sha256'] !== $fresh['sha256'] ) {
						throw new \RuntimeException( __( 'A merge payload changed. Roll back before retrying.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				}
			}
			foreach ( $job['plan']['writes'] as $planned_write ) {
				Acf_Context::verify_write( $planned_write );
				if ( in_array( $planned_write['writer'] ?? '', array( 'beaver:2', 'beaver:3' ), true ) ) {
					self::write_bytes( $planned_write, $planned_write['before'] );
					self::write_bytes( $planned_write, $planned_write['after'] );
				}
			}
			self::guard( $job );
			if ( $is_rollback ) {
				foreach ( $job['plan']['identities'] as $identity ) {
					$fresh = Duplicate_Scanner::fingerprint( wp_get_upload_dir()['basedir'], $identity['path'] );
					if ( empty( $fresh['sha256'] ) || $fresh['sha256'] !== $identity['sha256'] ) {
						throw new \RuntimeException( __( 'Restore missing or changed merge payloads before rolling references back.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the presentation boundary.
				}
			}
			$index = (int) $job['cursor'];
			$write = $job['plan']['writes'][ $index ] ?? null;
			if ( $write ) {
				if ( ! current_user_can( 'edit_post', $write['id'] ) ) {
					throw new \RuntimeException( __( 'You can no longer edit a merge source.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				Acf_Context::verify_write( $write );
				$expected = $is_rollback ? $write['after'] : $write['before'];
				$desired  = $is_rollback ? $write['before'] : $write['after'];
				$current  = self::matches( $write, $desired );
				if ( ! $current && ! self::matches( $write, $expected ) ) {
					throw new \RuntimeException( __( 'A source changed after preview. Its edits were preserved; review the conflict before retrying.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				}
				if ( ! $current ) {
					self::compare_and_swap( $write, $expected, $desired, $is_rollback );
					if ( ! self::matches( $write, $desired ) ) {
						throw new \RuntimeException( __( 'A reference write did not persist. The journal was retained.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
				}
				$job['cursor'] += $is_rollback ? -1 : 1;
			}
			if ( ( $is_rollback && $job['cursor'] < 0 ) || ( ! $is_rollback && $job['cursor'] >= count( $job['plan']['writes'] ) ) ) {
				$job['status'] = $is_rollback ? 'rolled_back' : 'applied'; }
			self::save( $job );
			if ( in_array( $job['status'], array( 'applied', 'rolled_back' ), true ) && get_option( self::ACTIVE ) === $token ) {
				delete_option( self::ACTIVE ); }
			return self::present( $job );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Live lock.
	}

	/**
	 * Start an explicit cache-generation pass for the current completed reference phase.
	 *
	 * @param string $token Owned reference journal.
	 * @return array Public progress, never source snapshots.
	 */
	public static function cache_start( string $token ): array {
		return self::cache_operation( $token, true ); }

	/**
	 * Regenerate at most one affected post using the owning builder's API.
	 *
	 * @param string $token Owned reference journal.
	 * @return array Public progress.
	 */
	public static function cache_step( string $token ): array {
		return self::cache_operation( $token, false ); }

	/**
	 * Persist intent before a scoped API call and acknowledge only observed publication.
	 *
	 * @param string $token Owned reference journal.
	 * @param bool   $start Start/restart requested by the administrator.
	 * @throws \RuntimeException Busy, invalid source, permission or persistence failure.
	 */
	private static function cache_operation( string $token, bool $start ): array {
		if ( Merge_Retirement::busy() ) {
			throw new \RuntimeException( 'retirement_busy' ); }
		self::authorize();
		global $wpdb;
		$lock = 'smc:' . md5( DB_NAME . ':' . $wpdb->prefix );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Share the media-operation lock; never cached.
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,0)', $lock ) ) ) {
			throw new \RuntimeException( 'cache_operation_busy' ); }
		try {
			$job    = self::job( $token );
			$plan   = $job['plan'];
			$digest = $plan['digest'] ?? '';
			unset( $plan['digest'] );
			if ( ! is_string( $digest ) || ! hash_equals( $digest, hash( 'sha256', wp_json_encode( $plan ) ) ) ) {
				throw new \RuntimeException( 'merge_journal_digest_changed' ); }
			if ( ! in_array( $job['status'], array( 'applied', 'rolled_back' ), true ) ) {
				throw new \RuntimeException( 'cache_reference_phase_incomplete' ); }
			$active = get_option( self::ACTIVE );
			if ( $active && $active !== $token ) {
				throw new \RuntimeException( 'cache_operation_busy' ); }
			$error = Storage::mutation_error();
			if ( $error ) {
				throw new \RuntimeException( $error->get_error_message() ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Encoded by REST/CLI boundaries.
			self::cache_sources( $job );
			if ( isset( $job['cache'] ) && ! is_array( $job['cache'] ) ) {
				throw new \RuntimeException( 'cache_state_invalid' ); }
			if ( isset( $job['cache'] ) && is_array( $job['cache'] ) && ( $job['cache']['phase'] ?? null ) === $job['status'] ) {
				Builder_Cache::validate( $job['plan'], $job['cache'] ); }
			if ( $start ) {
				if ( empty( $job['cache'] ) || $job['cache']['phase'] !== $job['status'] || 'running' !== $job['cache']['status'] ) {
					$job['cache'] = array(
						'version' => 1,
						'phase'   => $job['status'],
						'status'  => 'running',
						'cursor'  => 0,
						'tasks'   => Builder_Cache::tasks( $job['plan'] ),
					);
					if ( ! $job['cache']['tasks'] ) {
						$job['cache']['status'] = 'not_required'; }
					self::save( $job );
				}
				return self::present( $job );
			}
			if ( empty( $job['cache'] ) || $job['cache']['phase'] !== $job['status'] ) {
				throw new \RuntimeException( 'cache_pass_not_started' ); }
			if ( 'running' !== $job['cache']['status'] ) {
				return self::present( $job ); }
			$index = $job['cache']['cursor'];
			$task  = $job['cache']['tasks'][ $index ] ?? null;
			if ( ! $task ) {
				throw new \RuntimeException( 'cache_cursor_invalid' ); }
			$job['cache']['tasks'][ $index ]['status'] = 'running';
			self::save( $job );
			try {
				$result = Builder_Cache_Adapter::run( $task );
				self::cache_sources( $job );
				Builder_Cache::inspect( $job, $task, $result['contents'] );
				$job['cache']['tasks'][ $index ] = array_merge(
					$task,
					array(
						'status'    => 'regenerated',
						'profile'   => $result['profile'],
						'artifacts' => $result['artifacts'],
					)
				);
			} catch ( \Throwable $error ) {
				$reason                          = $error instanceof \RuntimeException && preg_match( '/^cache_[a-z_]{1,80}$/D', $error->getMessage() ) ? $error->getMessage() : 'cache_builder_api_failed';
				$job['cache']['tasks'][ $index ] = array_merge(
					$task,
					array(
						'status' => 'review_required',
						'reason' => $reason,
					)
				);
			}
			++$job['cache']['cursor'];
			if ( $job['cache']['cursor'] >= count( $job['cache']['tasks'] ) ) {
				$job['cache']['finished_at'] = time();
				$job['cache']['status']      = array_diff( array_column( $job['cache']['tasks'], 'status' ), array( 'regenerated' ) ) ? 'review_required' : 'regenerated';
			}
			self::save( $job );
			return self::present( $job );
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Release only this request's operation lock.
	}

	/**
	 * Fence current approved source bytes before and after native cache generation.
	 *
	 * @param array $job Completed source journal.
	 * @param bool  $payloads Check live derivative files before quarantine.
	 * @param bool  $live_photo Recompute native cached-photo API data for cache generation.
	 * @throws \RuntimeException A source changed or is no longer editable.
	 */
	private static function cache_sources( array $job, bool $payloads = true, bool $live_photo = true ): void {
		$side = 'applied' === $job['status'] ? 'after' : 'before';
		foreach ( $job['plan']['writes'] as $write ) {
			if ( ! current_user_can( 'edit_post', $write['id'] ) || ! self::matches( $write, $write[ $side ] ) ) {
				throw new \RuntimeException( 'cache_source_changed' ); }
			Acf_Context::verify_write( $write );
			Beaver_Photo_Context::verify( $write, $live_photo && 'applied' === $job['status'] );
			if ( $payloads ) {
				Media_Variants::verify( $write );
			}
		}
	}

	/**
	 * Internal owner/digest/source fence for the retirement service.
	 *
	 * @param string $token Saved source job.
	 * @param bool   $payloads Require live derivative proof before a move.
	 * @return array Private approved job, never returned by a REST route.
	 * @throws \RuntimeException Invalid approval or source state.
	 */
	public static function retirement_job( string $token, bool $payloads = true ): array {
		self::authorize();
		$job    = self::job( $token );
		$plan   = $job['plan'];
		$digest = $plan['digest'] ?? '';
		unset( $plan['digest'] );
		if ( 'applied' !== $job['status'] || ! is_string( $digest ) || ! hash_equals( $digest, hash( 'sha256', wp_json_encode( $plan ) ) ) ) {
			throw new \RuntimeException( 'retirement_reference_job_incomplete' ); }
		self::cache_sources( $job, $payloads, false );
		return $job;
	}

	/** Return recent owned reference jobs without source snapshots. */
	public static function recent(): array {
		if ( ! current_user_can( 'manage_options' ) ) {
			return array(); }
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT 100", $wpdb->esc_like( self::PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Bounded administrator job history, never source values.
		$out   = array();
		foreach ( $names as $name ) {
			$job = get_option( $name );
			if ( is_array( $job ) && get_current_user_id() === $job['owner'] ) {
				$out[] = self::present( $job ); }
		}
		return array_slice( $out, 0, 20 );
	}

	/** Unresolved reference journals must not disappear during uninstall. */
	public static function uninstall_ready(): bool {
		global $wpdb;
		$after = '';
		do {
			$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name>%s ORDER BY option_name LIMIT 50", $wpdb->esc_like( self::PREFIX ) . '%', $after ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Stream private recovery journals at uninstall.
			if ( $wpdb->last_error ) {
				return false; }
			foreach ( $names as $name ) {
				$after = $name;
				$job   = get_option( $name );
				if ( ! is_array( $job ) || ! in_array( $job['status'] ?? '', array( 'applied', 'rolled_back' ), true ) ) {
					return false; }
			}
			$count = count( $names );
		} while ( 50 === $count );
		return true;
	}

	/**
	 * Permit one pending reference operation per site, including across PHP requests.
	 *
	 * @param string $token Journal token.
	 * @throws \RuntimeException Another operation owns the durable source-edit lease.
	 */
	private static function claim( string $token ): void {
		$active = get_option( self::ACTIVE );
		if ( false === $active ) {
			add_option( self::ACTIVE, $token, '', false ); }
		if ( get_option( self::ACTIVE ) !== $token ) {
			throw new \RuntimeException( __( 'Complete or roll back the pending reference operation before starting another.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the presentation boundary.
	}

	/**
	 * Read one live source metadata row without hydrating objects or trusting caches.
	 *
	 * Only scalars and arrays whose stored bytes are exactly WordPress's own
	 * serialization are returned; every other shape is a refusal reason.
	 *
	 * @param int    $id Post ID.
	 * @param string $key Meta key.
	 * @return array{issue: string, value: mixed}
	 */
	public static function source( int $id, string $key ): array {
		$raw = self::raw_source( $id, $key );
		if ( '' !== $raw['issue'] ) {
			return array(
				'issue' => $raw['issue'],
				'value' => null,
			); }
		if ( in_array( $key, Reference_Writer::BEAVER_KEYS, true ) ) {
			try {
				return array(
					'issue' => '',
					'value' => Beaver_Codec::decode( $raw['bytes'] ),
				);
			} catch ( \RuntimeException $error ) {
				return array(
					'issue' => $error->getMessage(),
					'value' => null,
				);
			}
		}
		$value = self::decode_source( $raw['bytes'] );
		if ( '' === $value['issue'] && self::bytes( $value['value'] ) !== $raw['bytes'] ) {
			$value['issue'] = 'merge_source_noncanonical'; }
		return '' === $value['issue'] ? $value : array(
			'issue' => $value['issue'],
			'value' => null,
		);
	}

	/**
	 * Fetch one metadata row's bytes, capped in SQL so oversized values are never transported.
	 *
	 * @param int    $id Post ID.
	 * @param string $key Meta key.
	 * @return array{issue: string, bytes: string}
	 */
	private static function raw_source( int $id, string $key ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT LENGTH(meta_value) AS size,IF(LENGTH(meta_value)<=%d,meta_value,NULL) AS bytes FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s ORDER BY meta_id LIMIT 2", self::SOURCE_BYTES, $id, $key ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Exact live bytes for preview and compare-and-swap; never cached or hydrated.

		$issue = '';
		if ( $wpdb->last_error || ! is_array( $rows ) ) {
			$issue = 'merge_source_unreadable';
		} elseif ( ! $rows ) {
			$issue = 'merge_source_missing';
		} elseif ( 1 !== count( $rows ) ) {
			$issue = 'merge_source_repeated';
		} elseif ( null === $rows[0]['size'] ) {
			$issue = 'merge_source_malformed';
		} elseif ( null === $rows[0]['bytes'] || (int) $rows[0]['size'] > self::SOURCE_BYTES ) {
			$issue = 'merge_source_oversized';
		}
		return array(
			'issue' => $issue,
			'bytes' => '' === $issue ? (string) $rows[0]['bytes'] : '',
		);
	}

	/**
	 * Decode stored metadata like maybe_unserialize(), but never instantiate a class.
	 *
	 * Objects only ever become inert __PHP_Incomplete_Class values: no autoload,
	 * constructor, wakeup, __unserialize or destructor runs. Any object refuses the value.
	 *
	 * @param string $bytes Raw stored bytes, already bounded by SOURCE_BYTES.
	 * @return array{issue: string, value: mixed}
	 */
	public static function decode_source( string $bytes ): array {
		$result = array(
			'issue' => '',
			'value' => $bytes,
		);
		if ( ! is_serialized( $bytes ) ) {
			return $result; }
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- No class is instantiable; input and depth are bounded.
		$value = @unserialize(
			$bytes,
			array(
				'allowed_classes' => false,
				'max_depth'       => 4 * self::SOURCE_DEPTH,
			)
		);
		if ( false === $value && 'b:0;' !== $bytes ) {
			$result['issue'] = 'merge_source_malformed';
			return $result;
		}
		$state = array(
			'nodes'    => 0,
			'stdclass' => false,
			'issue'    => '',
		);
		self::inspect( $value, 0, $state );
		if ( '' === $state['issue'] && $state['stdclass'] ) {
			$state['issue'] = 'object_storage'; }
		$result['issue'] = $state['issue'];
		$result['value'] = '' === $state['issue'] ? $value : null;
		return $result;
	}

	/**
	 * Bound depth and visited values; classify inert objects without touching their methods.
	 *
	 * @param mixed $item Decoded value.
	 * @param int   $depth Nesting level.
	 * @param array $state Budgets, first issue and whether stdClass storage was seen.
	 */
	private static function inspect( $item, int $depth, array &$state ): void {
		if ( '' !== $state['issue'] ) {
			return; }
		if ( ++$state['nodes'] > self::SOURCE_NODES ) {
			$state['issue'] = 'merge_source_budget';
			return; }
		if ( $depth > self::SOURCE_DEPTH ) {
			$state['issue'] = 'merge_source_too_deep';
			return; }
		if ( is_object( $item ) ) {
			// An array cast reads an incomplete object's stored name and properties without calling it.
			$props = (array) $item;
			if ( ! $item instanceof \__PHP_Incomplete_Class || 'stdClass' !== ( $props['__PHP_Incomplete_Class_Name'] ?? '' ) ) {
				$state['issue'] = 'merge_source_object_rejected';
				return; }
			$state['stdclass'] = true;
			unset( $props['__PHP_Incomplete_Class_Name'] );
			$item = $props;
		}
		if ( is_array( $item ) ) {
			foreach ( $item as $child ) {
				self::inspect( $child, $depth + 1, $state ); }
		} elseif ( null !== $item && ! is_scalar( $item ) ) {
			$state['issue'] = 'merge_source_malformed';
		}
	}

	/**
	 * Exact stored bytes WordPress writes for a scalar or array value.
	 *
	 * @param mixed $value Journal value.
	 */
	private static function bytes( $value ): ?string {
		return is_array( $value ) || is_scalar( $value ) || null === $value ? (string) maybe_serialize( $value ) : null; }

	/**
	 * Keep legacy scalar/array journals compatible; Beaver v2 requires raw snapshots.
	 *
	 * @param array $write Immutable writer contract.
	 * @param mixed $value Journaled side of the write.
	 * @throws \RuntimeException Invalid raw snapshot.
	 */
	private static function write_bytes( array $write, $value ): ?string {
		if ( in_array( $write['writer'] ?? '', array( 'beaver:2', 'beaver:3' ), true ) ) {
			if ( 'meta' !== $write['kind'] || ! in_array( $write['key'], Reference_Writer::BEAVER_KEYS, true ) ) {
				throw new \RuntimeException( 'beaver_journal_representation' );
			}
			return Beaver_Codec::snapshot_bytes( $value );
		}
		if ( 'meta' === $write['kind'] && in_array( $write['key'], Reference_Writer::BEAVER_KEYS, true ) ) {
			if ( 'beaver:1' !== ( $write['writer'] ?? '' ) || ! is_array( $value ) || isset( $value['encoding'] ) ) {
				throw new \RuntimeException( 'beaver_journal_representation' );
			}
			// Legacy journals contain array layouts only, never raw snapshots or objects.
			$bytes = self::bytes( $value );
			if ( serialize( Beaver_Codec::arrays( Beaver_Codec::decode( $bytes ) ) ) !== $bytes ) { // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Verify the legacy array-only representation.
				throw new \RuntimeException( 'beaver_journal_representation' );
			}
		}
		return self::bytes( $value );
	}

	/**
	 * Whether a source currently holds exactly one representation; metadata compares raw bytes.
	 *
	 * @param array $write Journal source.
	 * @param mixed $value Approved before or after value.
	 */
	private static function matches( array $write, $value ): bool {
		if ( 'meta' === $write['kind'] ) {
			$raw = self::raw_source( (int) $write['id'], (string) $write['key'] );
			return '' === $raw['issue'] && self::write_bytes( $write, $value ) === $raw['bytes'];
		}
		clean_post_cache( $write['id'] );
		return get_post_field( $write['kind'], $write['id'], 'raw' ) === $value;
	}

	/**
	 * Binary compare-and-swap prevents overwriting edits from unrelated writers.
	 *
	 * @param array $write Typed source.
	 * @param mixed $expected Exact previous representation.
	 * @param mixed $desired Approved replacement.
	 * @param bool  $rollback Whether saved original bytes are being restored.
	 * @throws \RuntimeException Source changed or write failed.
	 */
	private static function compare_and_swap( array $write, $expected, $desired, bool $rollback = false ): void {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic source CAS cannot be expressed by the non-CAS core post API; values prepared, columns allowlisted.
		if ( 'meta' === $write['kind'] ) {
			$meta_ids = $wpdb->get_col( $wpdb->prepare( "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key=%s LIMIT 2", $write['id'], $write['key'] ) );
			if ( 1 !== count( $meta_ids ) || $wpdb->last_error ) {
				throw new \RuntimeException( __( 'Repeated or missing metadata cannot be merged safely.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
			Acf_Context::verify_write( $write );
			$guard   = Acf_Context::sql_guard( $write ) . ( $rollback ? '' : Beaver_Photo_Context::sql_guard( $write ) );
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->postmeta} SET meta_value=%s WHERE meta_id=%d AND post_id=%d AND BINARY meta_key=%s AND BINARY meta_value=%s AND 1=(SELECT COUNT(*) FROM (SELECT post_id,meta_key FROM {$wpdb->postmeta}) AS smc_merge_rows WHERE post_id=%d AND meta_key=%s)", self::write_bytes( $write, $desired ), (int) $meta_ids[0], $write['id'], $write['key'], self::write_bytes( $write, $expected ), $write['id'], $write['key'] ) . $guard ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Guard consists only of separately prepared predicates from Acf_Context::sql_guard; no raw values or caller SQL.
			if ( 1 === $changed ) {
				wp_cache_delete( $write['id'], 'post_meta' );
				if ( ! empty( $write['acf_context'] ) && function_exists( 'acf_flush_value_cache' ) ) {
					foreach ( $write['acf_context']['meta'] as $field_name => $field_key ) {
						acf_flush_value_cache( $write['id'], '_' === $field_name[0] ? substr( $field_name, 1 ) : $field_name );
					}
				}
				do_action( 'updated_post_meta', (int) $meta_ids[0], $write['id'], $write['key'], ( in_array( $write['writer'] ?? '', array( 'beaver:2', 'beaver:3' ), true ) ) ? Beaver_Codec::decode( self::write_bytes( $write, $desired ) ) : $desired ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Notify existing core save listeners after a successful atomic source CAS.
		} elseif ( in_array( $write['kind'], array( 'post_content', 'post_excerpt' ), true ) ) {
			$column  = $write['kind'];
			$changed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET {$column}=%s,post_modified=%s,post_modified_gmt=%s WHERE ID=%d AND BINARY {$column}=%s", $desired, current_time( 'mysql' ), current_time( 'mysql', true ), $write['id'], $expected ) . Media_Variants::sql_guard( $write ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Column is allowlisted to post_content/post_excerpt immediately above; identifiers come from core.
			if ( 1 === $changed ) {
				clean_post_cache( $write['id'] );
				do_action( 'save_post', $write['id'], get_post( $write['id'] ), true ); } // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Notify existing core save listeners after a successful atomic source CAS.
		} else {
			$changed = false; }
		// phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( 1 !== $changed ) {
			throw new \RuntimeException( __( 'A source changed during the write. Its edits were preserved and the merge journal was retained.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
	}

	/**
	 * Save and verify progress after each idempotent source change.
	 *
	 * @param array $job Complete journal state.
	 * @throws \RuntimeException Failed progress persistence.
	 */
	private static function save( array $job ): void {
		update_option( self::PREFIX . $job['token'], $job, false );
		if ( get_option( self::PREFIX . $job['token'] ) !== $job ) {
			throw new \RuntimeException( __( 'Could not save merge progress. Retry; the recovery journal is retained.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
	}

	/**
	 * Require ownership as well as administrator authorization.
	 *
	 * @param string $token Journal token.
	 * @throws \RuntimeException Invalid journal.
	 */
	private static function job( string $token ): array {
		if ( ! preg_match( '/^[a-f0-9]{48}$/D', $token ) ) {
			throw new \RuntimeException( __( 'Invalid merge journal.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		$job = get_option( self::PREFIX . $token );
		if ( ! is_array( $job ) || get_current_user_id() !== $job['owner'] ) {
			throw new \RuntimeException( __( 'Merge journal is unavailable or belongs to another user.', 'rapid-media-reclaim' ) ); } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
		return $job;
	}

	/**
	 * Present progress without original private source values.
	 *
	 * @param array $job Internal journal.
	 */
	private static function present( array $job ): array {
		return array(
			'token'              => $job['token'],
			'status'             => $job['status'],
			'cursor'             => $job['cursor'],
			'sources'            => count( $job['plan']['writes'] ),
			'canonical'          => $job['plan']['canonical'],
			'retired'            => $job['plan']['retired'],
			'created'            => $job['created'] ?? 0,
			'files_retained'     => true,
			'retirement_allowed' => false,
			'cache'              => is_array( $job['cache'] ?? null ) && ( $job['cache']['phase'] ?? null ) === $job['status'] ? $job['cache'] : array( 'status' => 'not_started' ),
		); }

	/**
	 * Reference rewriting is an administrator operation, independent of cleanup capability filters.
	 *
	 * @throws \RuntimeException Unauthorized operation.
	 */
	private static function authorize(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			throw new \RuntimeException( __( 'Only administrators can merge references.', 'rapid-media-reclaim' ) ); } } // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped by the REST/HTML boundary, not rendered here.
}
