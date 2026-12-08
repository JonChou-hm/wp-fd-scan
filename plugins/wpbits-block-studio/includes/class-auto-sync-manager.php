<?php
/**
 * Auto Sync Manager Class
 *
 * Manages automatic synchronization between database and filesystem for blocks
 * with auto-sync enabled. Coordinates file change detection and automatic sync
 * operations without user intervention.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Auto Sync Manager class.
 */
class Auto_Sync_Manager {

	use Traits\Singleton;

	/**
	 * Block Manager instance.
	 *
	 * @var Block_Manager
	 */
	private $block_manager;

	/**
	 * Sync Manager instance.
	 *
	 * @var Sync_Manager
	 */
	private $sync_manager;

	/**
	 * Initialize the class.
	 */
	protected function init() {
		// Initialize dependencies.
		$this->block_manager = Block_Manager::instance();
		$this->sync_manager  = Sync_Manager::instance();

		// Register WordPress hooks before generated blocks are registered.
		add_action( 'init', array( $this, 'on_init' ), 19 );
	}

	/**
	 * Handle init hook with throttling.
	 *
	 * Checks and syncs blocks with auto-sync enabled, but only runs
	 * once per 10 seconds to prevent excessive filesystem checks.
	 */
	public function on_init() {
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] init triggered' );
		
		// Check throttle - only run once per 10 seconds.
		$throttle_key = 'wpbs_auto_sync_last_check';
		$last_check   = get_transient( $throttle_key );

		if ( false !== $last_check ) {
			// Throttle is active, skip this check.
			Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Throttle active, skipping check' );
			return;
		}

		// Set throttle for 10 seconds.
		set_transient( $throttle_key, time(), 2 );
		
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Starting auto-sync check' );

		// Perform auto-sync checks.
		$this->check_and_sync_blocks();
	}

	/**
	 * Check and perform auto-sync for all eligible blocks.
	 *
	 * Called via WordPress admin_init hook to automatically sync blocks
	 * with auto-sync enabled when file changes are detected.
	 *
	 * @return array Summary of sync operations performed.
	 */
	public function check_and_sync_blocks() {
		$auto_sync_blocks = $this->get_auto_sync_blocks();
		$results          = array(
			'checked' => 0,
			'synced'  => 0,
			'errors'  => 0,
			'details' => array(),
		);

		foreach ( $auto_sync_blocks as $block_id ) {
			++$results['checked'];

			$sync_result = $this->auto_sync_block( $block_id );

			if ( $sync_result['success'] ) {
				if ( ! empty( $sync_result['synced'] ) ) {
					++$results['synced'];
				}
			} else {
				++$results['errors'];
			}

			$results['details'][ $block_id ] = $sync_result;
		}

		return $results;
	}

	/**
	 * Perform auto-sync for a specific block.
	 *
	 * Checks if the block needs syncing and performs the appropriate
	 * sync operation (import or regenerate) based on file/database state.
	 *
	 * File change detection:
	 * - Monitors block.json and other block files for modifications
	 * - Uses file modification times (filemtime) compared to generation timestamps
	 * - Detects when block.json is manually edited after last generation
	 *
	 * @param string $block_id Block ID.
	 * @return array Result with success status and details.
	 */
	public function auto_sync_block( $block_id ) {
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Checking block: ' . $block_id );
		
		// Get block schema to verify auto-sync is enabled.
		$schema = $this->block_manager->get_block_schema( $block_id );

		if ( ! $schema ) {
			Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Block not found: ' . $block_id );
			return array(
				'success' => false,
				'message' => __( 'Block not found.', 'wpbits-block-studio' ),
				'synced'  => false,
			);
		}

		// Keep generated files synced unless a block setting controls synchronization.
		$schema['autoSync'] = apply_filters(
			'wpbs_auto_sync_enabled_for_block',
			true,
			$schema,
			$block_id
		);

		if ( empty( $schema['autoSync'] ) ) {
			Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Auto-sync not enabled for block: ' . $block_id );
			return array(
				'success' => false,
				'message' => __( 'Auto-sync is not enabled for this block.', 'wpbits-block-studio' ),
				'synced'  => false,
			);
		}
		
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Auto-sync is enabled for block: ' . $block_id );

		// Check sync status.
		$sync_status = $this->sync_manager->check_block_sync_status( $block_id, false );
		
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Sync status for ' . $block_id . ': ' . json_encode( array(
			'in_sync' => $sync_status['in_sync'] ?? false,
			'status' => $sync_status['status'] ?? 'unknown',
			'changed_files' => $sync_status['changed_files'] ?? array(),
			'missing_files' => $sync_status['missing_files'] ?? array(),
		) ) );

		// If block is already in sync, no action needed.
		if ( ! empty( $sync_status['in_sync'] ) ) {
			Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Block already in sync: ' . $block_id );
			return array(
				'success' => true,
				'message' => __( 'Block is already in sync.', 'wpbits-block-studio' ),
				'synced'  => false,
			);
		}

		// Check file/directory permissions before attempting sync.
		$permission_check = $this->check_sync_permissions( $schema );
		if ( ! $permission_check['success'] ) {
			// Log permission error.
			$this->log_auto_sync_error( $block_id, $permission_check['message'] );
			
			// Update sync metadata with error.
			$this->update_sync_error( $block_id, $permission_check['message'] );
			
			return $permission_check;
		}

		// Determine sync direction.
		$direction = $this->determine_sync_direction( $sync_status );
		
		Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Sync direction for ' . $block_id . ': ' . $direction );

		// Perform sync operation.
		try {
			if ( 'import' === $direction ) {
				$result = $this->sync_manager->import_block_from_files( $block_id );
			} else {
				$result = $this->sync_manager->regenerate_block_files( $block_id );
			}

			if ( ! $result['success'] ) {
				// Log error.
				$this->log_auto_sync_error( $block_id, $result['message'] ?? __( 'Unknown error', 'wpbits-block-studio' ) );

				// Update sync metadata with error.
				$this->update_sync_error( $block_id, $result['message'] ?? __( 'Unknown error', 'wpbits-block-studio' ) );

				return array(
					'success' => false,
					'message' => $result['message'] ?? __( 'Sync operation failed.', 'wpbits-block-studio' ),
					'synced'  => false,
				);
			}

			// Clear any previous errors on success.
			$this->clear_sync_error( $block_id );

			// Update last_auto_sync timestamp.
			$this->update_last_auto_sync( $block_id );

			return array(
				'success'   => true,
				'message'   => __( 'Block auto-synced successfully.', 'wpbits-block-studio' ),
				'synced'    => true,
				'direction' => $direction,
			);

		} catch ( \Exception $e ) {
			// Catch unexpected errors.
			$this->log_auto_sync_error( $block_id, $e->getMessage() );
			$this->update_sync_error( $block_id, $e->getMessage() );

			return array(
				'success' => false,
				'message' => $e->getMessage(),
				'synced'  => false,
			);
		}
	}

	/**
	 * Get blocks eligible for auto-sync.
	 *
	 * Returns array of block IDs that have auto-sync enabled.
	 * Uses transient caching with 5-minute expiration to reduce database queries.
	 *
	 * @return array Block IDs with autoSync enabled.
	 */
	private function get_auto_sync_blocks() {
		$cache_key = 'wpbs_auto_sync_blocks';
		
		// Try to get cached result.
		$cached = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}

		// Query database for blocks with autoSync enabled.
		$all_blocks       = $this->block_manager->get_all_block_schemas();
		$auto_sync_blocks = array();
		
		// Apply the sync policy before collecting eligible blocks.
		foreach ( $all_blocks as $block_id => $schema ) {
			$all_blocks[ $block_id ]['autoSync'] = apply_filters(
				'wpbs_auto_sync_enabled_for_block',
				true,
				$schema,
				$block_id
			);
		}

		foreach ( $all_blocks as $block_id => $schema ) {
			if ( ! empty( $schema['autoSync'] ) ) {
				$auto_sync_blocks[] = $block_id;
			}
		}

		// Cache result for 5 minutes (300 seconds).
		set_transient( $cache_key, $auto_sync_blocks, 300 );

		return $auto_sync_blocks;
	}

	/**
	 * Determine sync direction (file-to-db or db-to-file).
	 *
	 * Compares file modification times with database timestamps to determine
	 * which direction the sync should occur.
	 *
	 * Logic for AUTO-SYNC:
	 * - If files are missing: regenerate from database
	 * - If any tracked file has changed: import from filesystem to database
	 *
	 * @param array $sync_status Sync status from check_block_sync_status().
	 * @return string 'import' for file-to-db, 'regenerate' for db-to-file.
	 */
	private function determine_sync_direction( $sync_status ) {
		// If files are missing, regenerate from database.
		if ( ! empty( $sync_status['missing_files'] ) ) {
			return 'regenerate';
		}

		// Auto-sync treats changed tracked files, including block.json, as the source of truth.
		if ( ! empty( $sync_status['changed_files'] ) || ! empty( $sync_status['block_json_edited'] ) ) {
			Debug_Logger::log( '[WPBitsBlockStudio Auto-Sync] Changed files detected, choosing import' );
			return 'import';
		}

		// Default to regenerate if we can't determine.
		return 'regenerate';
	}

	/**
	 * Log auto-sync error.
	 *
	 * Logs errors with block ID, block name, and error message for debugging.
	 *
	 * @param string $block_id Block ID.
	 * @param string $error_message Error message.
	 */
	private function log_auto_sync_error( $block_id, $error_message ) {
		$schema = $this->block_manager->get_block_schema( $block_id );
		$block_name = '';

		if ( $schema ) {
			$block_name = ( $schema['block']['namespace'] ?? '' ) . '/' . ( $schema['block']['slug'] ?? '' );
		}

		Debug_Logger::log(
			sprintf(
				'[WPBitsBlockStudio Auto-Sync] Failed for block %s (%s): %s',
				$block_id,
				$block_name,
				$error_message
			)
		);
	}

	/**
	 * Update sync error in block metadata.
	 *
	 * Stores the error message in sync_metadata for display in UI.
	 *
	 * @param string $block_id Block ID.
	 * @param string $error_message Error message.
	 */
	private function update_sync_error( $block_id, $error_message ) {
		$this->update_sync_metadata(
			$block_id,
			array(
				'auto_sync_error' => $error_message,
			)
		);
	}

	/**
	 * Clear sync error from block metadata.
	 *
	 * Removes the error message from sync_metadata after successful sync.
	 *
	 * @param string $block_id Block ID.
	 */
	private function clear_sync_error( $block_id ) {
		$this->update_sync_metadata(
			$block_id,
			array(
				'auto_sync_error' => null,
			)
		);
	}

	/**
	 * Update last auto-sync timestamp.
	 *
	 * Records the timestamp of the last successful auto-sync operation.
	 *
	 * @param string $block_id Block ID.
	 */
	private function update_last_auto_sync( $block_id ) {
		$this->update_sync_metadata(
			$block_id,
			array(
				'last_auto_sync' => current_time( 'mysql' ),
			)
		);
	}

	/**
	 * Update auto-sync metadata without bumping the schema updated_at timestamp.
	 *
	 * updated_at represents user/schema changes. Auto-sync bookkeeping must not
	 * make the database look newer than manually edited files, otherwise block
	 * registration can regenerate files before an import sees them.
	 *
	 * @param string $block_id Block ID.
	 * @param array  $metadata Metadata values to merge.
	 */
	private function update_sync_metadata( $block_id, $metadata ) {
		$schemas = $this->block_manager->get_all_block_schemas();

		if ( ! isset( $schemas[ $block_id ] ) ) {
			return;
		}

		if ( ! isset( $schemas[ $block_id ]['sync_metadata'] ) || ! is_array( $schemas[ $block_id ]['sync_metadata'] ) ) {
			$schemas[ $block_id ]['sync_metadata'] = array();
		}

		$schemas[ $block_id ]['sync_metadata'] = array_merge(
			$schemas[ $block_id ]['sync_metadata'],
			$metadata
		);

		update_option( 'wpbs_block_schemas', $schemas );
	}

	/**
	 * Check file and directory permissions before sync operations.
	 *
	 * Validates that the block directory and its parent directory have
	 * appropriate write permissions before attempting sync operations.
	 *
	 * @param array $schema Block schema.
	 * @return array Result with success status and detailed error information.
	 */
	private function check_sync_permissions( $schema ) {
		$block_dir  = $this->get_block_directory( $schema );
		$parent_dir = dirname( $block_dir );
		$fs         = Filesystem_Helper::instance();

		// Check if block directory exists.
		if ( $fs->exists( $block_dir ) ) {
			// Block directory exists - check if it's writable.
			if ( ! $fs->is_writable( $block_dir ) ) {
				$permissions = $fs->exists( $block_dir ) ? substr( sprintf( '%o', fileperms( $block_dir ) ), -4 ) : 'N/A';
				
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %1$s: directory path */
						__( 'Unable to write to block directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
						$block_dir
					),
					'error_code' => 'permission_denied',
					'details'    => array(
						'path'            => $block_dir,
						'type'            => 'directory',
						'permissions'     => $permissions,
						'required'        => 'writable',
						'troubleshooting' => __( 'Ensure the web server has write permissions to the block directory. Try running: chmod 755 on the directory.', 'wpbits-block-studio' ),
					),
					'synced'     => false,
				);
			}

			// Check individual files in the directory for write permissions.
			$files = glob( trailingslashit( $block_dir ) . '*' );
			if ( is_array( $files ) ) {
				foreach ( $files as $file_path ) {
					if ( is_file( $file_path ) && ! $fs->is_writable( $file_path ) ) {
						$permissions = substr( sprintf( '%o', fileperms( $file_path ) ), -4 );
						$filename    = basename( $file_path );
						
						return array(
							'success'    => false,
							'message'    => sprintf(
								/* translators: 1: file name, 2: file path */
								__( 'Unable to write to file "%1$s": %2$s. Please check file permissions.', 'wpbits-block-studio' ),
								$filename,
								$file_path
							),
							'error_code' => 'permission_denied',
							'details'    => array(
								'path'            => $file_path,
								'type'            => 'file',
								'filename'        => $filename,
								'permissions'     => $permissions,
								'required'        => 'writable',
								'troubleshooting' => __( 'Ensure the web server has write permissions to the file. Try running: chmod 644 on the file.', 'wpbits-block-studio' ),
							),
							'synced'     => false,
						);
					}
				}
			}
		} else {
			// Block directory doesn't exist - check if parent directory is writable.
			if ( ! $fs->exists( $parent_dir ) ) {
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %1$s: directory path */
						__( 'Parent directory does not exist: %1$s. Cannot create block directory.', 'wpbits-block-studio' ),
						$parent_dir
					),
					'error_code' => 'parent_directory_not_found',
					'details'    => array(
						'path'            => $parent_dir,
						'type'            => 'directory',
						'troubleshooting' => __( 'Ensure the output directory exists and is configured correctly.', 'wpbits-block-studio' ),
					),
					'synced'     => false,
				);
			}

			if ( ! $fs->is_writable( $parent_dir ) ) {
				$permissions = substr( sprintf( '%o', fileperms( $parent_dir ) ), -4 );
				
				return array(
					'success'    => false,
					'message'    => sprintf(
						/* translators: %1$s: directory path */
						__( 'Unable to write to parent directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
						$parent_dir
					),
					'error_code' => 'permission_denied',
					'details'    => array(
						'path'            => $parent_dir,
						'type'            => 'directory',
						'permissions'     => $permissions,
						'required'        => 'writable',
						'troubleshooting' => __( 'Ensure the web server has write permissions to the parent directory. Try running: chmod 755 on the directory.', 'wpbits-block-studio' ),
					),
					'synced'     => false,
				);
			}
		}

		// All permission checks passed.
		return array(
			'success' => true,
			'message' => __( 'Permission checks passed.', 'wpbits-block-studio' ),
		);
	}

	/**
	 * Get block directory path.
	 *
	 * Returns the filesystem path for a block's directory.
	 *
	 * @param array $schema Block schema.
	 * @return string Block directory path.
	 */
	private function get_block_directory( $schema ) {
		// Use global output directory (ignore per-block output path).
		$output_path = wpbs_get_output_directory();

		$block_slug = $schema['block']['slug'];
		return trailingslashit( $output_path ) . $block_slug;
	}
}
