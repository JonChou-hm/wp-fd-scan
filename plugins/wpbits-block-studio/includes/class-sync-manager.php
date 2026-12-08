<?php

/**
 * Sync Manager Class
 *
 * Manages synchronization between database and filesystem for block files.
 * The database is the authoritative source of truth.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

// Exit if accessed directly.
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/**
 * Sync Manager class.
 */
class Sync_Manager {
    use Traits\Singleton;
    /**
     * Transient key prefix for sync status cache.
     *
     * @var string
     */
    private $cache_prefix = 'wpbs_sync_status_';

    /**
     * Cache expiration time in seconds (10 seconds).
     *
     * @var int
     */
    private $cache_expiration = 10;

    /**
     * Initialize the class.
     */
    protected function init() {
        // Hook into WordPress init if needed.
    }

    /**
     * Check sync status for all blocks.
     *
     * @param bool $force_refresh Force refresh cache.
     * @return array Sync status for all blocks.
     */
    public function check_sync_status( $force_refresh = false ) {
        // If force refresh, clear all caches first.
        if ( $force_refresh ) {
            $this->clear_cache();
        }
        // Try to get from cache first.
        if ( !$force_refresh ) {
            $cached = get_transient( $this->cache_prefix . 'all' );
            if ( false !== $cached ) {
                return $cached;
            }
        }
        $block_manager = Block_Manager::instance();
        $all_blocks = $block_manager->get_all_block_schemas();
        $sync_status = array();
        foreach ( $all_blocks as $block_id => $schema ) {
            $sync_status[] = $this->check_block_sync_status( $block_id, true );
        }
        // Cache the results.
        set_transient( $this->cache_prefix . 'all', $sync_status, $this->cache_expiration );
        return $sync_status;
    }

    /**
     * Check sync status for a specific block.
     *
     * @param string $block_id Block ID.
     * @param bool   $use_cache Whether to use cached results.
     * @return array Sync status with details.
     */
    public function check_block_sync_status( $block_id, $use_cache = true ) {
        // Try to get from cache first.
        if ( $use_cache ) {
            $cached = get_transient( $this->cache_prefix . $block_id );
            if ( false !== $cached ) {
                return $cached;
            }
        }
        $block_manager = Block_Manager::instance();
        $schema = $block_manager->get_block_schema( $block_id );
        if ( !$schema ) {
            return array(
                'success' => false,
                'message' => __( 'Block not found.', 'wpbits-block-studio' ),
            );
        }
        $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        $auto_sync = apply_filters(
            'wpbs_auto_sync_enabled_for_block',
            true,
            $schema,
            $block_id
        );
        // Check if block directory exists.
        if ( !$fs->exists( $block_dir ) ) {
            $status = array(
                'block_id'        => $block_id,
                'name'            => $block_name,
                'title'           => $schema['block']['title'],
                'in_sync'         => false,
                'status'          => 'missing_files',
                'changed_files'   => array(),
                'missing_files'   => array('all'),
                'autoSync'        => !empty( $auto_sync ),
                'auto_sync_error' => $schema['sync_metadata']['auto_sync_error'] ?? null,
                'last_auto_sync'  => $schema['sync_metadata']['last_auto_sync'] ?? null,
                'last_checked'    => current_time( 'mysql' ),
            );
            // Cache the result.
            set_transient( $this->cache_prefix . $block_id, $status, $this->cache_expiration );
            return $status;
        }
        // Get generated_at timestamp from .wpbs-lock file.
        $lock_file_path = trailingslashit( $block_dir ) . '.wpbs-lock';
        $generated_timestamp = null;
        if ( $fs->exists( $lock_file_path ) ) {
            $lock_content = $fs->read_file( $lock_file_path );
            $lock_data = json_decode( $lock_content, true );
            if ( isset( $lock_data['generated_at'] ) ) {
                $generated_timestamp = strtotime( $lock_data['generated_at'] );
            }
        }
        // Get file paths and stored generated checksums.
        $file_paths = $block_manager->get_block_file_paths( $block_id );
        $stored_checksums = ( isset( $schema['checksums'] ) && is_array( $schema['checksums'] ) ? $schema['checksums'] : array() );
        $changed_files = array();
        $missing_files = array();
        // Prefer checksum comparison. Timestamps are environment-dependent and
        // can miss edits on filesystems with coarse mtime resolution.
        foreach ( $file_paths as $file_name => $file_path ) {
            if ( !$fs->exists( $file_path ) ) {
                $missing_files[] = $file_name;
                continue;
            }
            if ( isset( $stored_checksums[$file_name] ) ) {
                $current_checksum = $this->calculate_checksum( $file_path );
                if ( $stored_checksums[$file_name] !== $current_checksum ) {
                    $changed_files[] = $file_name;
                    Debug_Logger::log( '[WPBitsBlockStudio Sync] File ' . $file_name . ' is CHANGED (checksum mismatch)' );
                }
                continue;
            }
            // Legacy fallback for blocks generated before checksums were stored.
            if ( null !== $generated_timestamp ) {
                $file_mtime = $fs->filemtime( $file_path );
                Debug_Logger::log( '[WPBitsBlockStudio Sync] Checking file ' . $file_name . ': mtime=' . $file_mtime . ', generated=' . $generated_timestamp . ', diff=' . ($file_mtime - $generated_timestamp) );
                // If file was modified after generation, it's changed.
                if ( $file_mtime > $generated_timestamp ) {
                    $changed_files[] = $file_name;
                    Debug_Logger::log( '[WPBitsBlockStudio Sync] File ' . $file_name . ' is CHANGED (newer than generation)' );
                }
            }
        }
        $block_json_edited = in_array( 'block.json', $changed_files, true );
        if ( !$block_json_edited && !isset( $stored_checksums['block.json'] ) ) {
            // Legacy fallback for blocks generated before block.json had a checksum.
            $block_json_edited = $this->check_block_json_edited( $block_dir );
        }
        $in_sync = empty( $changed_files ) && empty( $missing_files ) && !$block_json_edited;
        $status = array(
            'block_id'          => $block_id,
            'name'              => $block_name,
            'title'             => $schema['block']['title'],
            'in_sync'           => $in_sync,
            'status'            => ( $in_sync ? 'in_sync' : 'out_of_sync' ),
            'changed_files'     => $changed_files,
            'missing_files'     => $missing_files,
            'block_json_edited' => $block_json_edited,
            'is_dynamic'        => !empty( $schema['block']['isDynamic'] ),
            'autoSync'          => !empty( $auto_sync ),
            'auto_sync_error'   => $schema['sync_metadata']['auto_sync_error'] ?? null,
            'last_auto_sync'    => $schema['sync_metadata']['last_auto_sync'] ?? null,
            'last_checked'      => current_time( 'mysql' ),
        );
        // Cache the result.
        set_transient( $this->cache_prefix . $block_id, $status, $this->cache_expiration );
        return $status;
    }

    /**
     * Calculate checksum for a file.
     *
     * @param string $file_path File path.
     * @return string SHA-256 checksum.
     */
    public function calculate_checksum( $file_path ) {
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $file_path ) ) {
            return '';
        }
        $content = $fs->read_file( $file_path );
        if ( false === $content ) {
            return '';
        }
        // Normalize content before calculating checksum.
        $normalized = $this->normalize_content( $content );
        return hash( 'sha256', $normalized );
    }

    /**
     * Calculate checksum from content string.
     *
     * @param string $content File content.
     * @return string SHA-256 checksum.
     */
    public function calculate_checksum_from_content( $content ) {
        $normalized = $this->normalize_content( $content );
        return hash( 'sha256', $normalized );
    }

    /**
     * Normalize file content for checksum calculation.
     *
     * Removes insignificant whitespace differences to avoid false positives.
     *
     * @param string $content File content.
     * @return string Normalized content.
     */
    public function normalize_content( $content ) {
        // Convert line endings to Unix style.
        $content = str_replace( array("\r\n", "\r"), "\n", $content );
        // Trim whitespace from each line (both leading and trailing).
        $lines = explode( "\n", $content );
        $lines = array_map( 'trim', $lines );
        // Remove trailing empty lines.
        while ( !empty( $lines ) && '' === end( $lines ) ) {
            array_pop( $lines );
        }
        // Rejoin lines.
        $content = implode( "\n", $lines );
        // Ensure single trailing newline.
        if ( !empty( $content ) ) {
            $content .= "\n";
        }
        return $content;
    }

    /**
     * Clear sync status cache.
     *
     * @param string|null $block_id Optional block ID to clear specific cache.
     */
    public function clear_cache( $block_id = null ) {
        if ( null === $block_id ) {
            // Clear all block caches.
            $block_manager = Block_Manager::instance();
            $all_blocks = $block_manager->get_all_block_schemas();
            foreach ( array_keys( $all_blocks ) as $id ) {
                delete_transient( $this->cache_prefix . $id );
            }
            // Clear the "all" cache.
            delete_transient( $this->cache_prefix . 'all' );
        } else {
            // Clear specific block cache.
            delete_transient( $this->cache_prefix . $block_id );
            // Also clear the "all" cache since it includes this block.
            delete_transient( $this->cache_prefix . 'all' );
        }
    }

    /**
     * Import block from filesystem to database.
     *
     * This method reads the block files from the filesystem, validates them,
     * updates the database, regenerates files to normalize formatting,
     * and updates checksums.
     *
     * @param string $block_id Block ID.
     * @return array Result with success status and details.
     */
    public function import_block_from_files( $block_id ) {
        $block_manager = Block_Manager::instance();
        $schema = $block_manager->get_block_schema( $block_id );
        // Validate that block exists in database.
        if ( !$schema ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block not found in database. Cannot import.', 'wpbits-block-studio' ),
                'error_code' => 'block_not_found',
            );
        }
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        // Validate that block directory exists.
        if ( !$fs->exists( $block_dir ) || !$fs->is_dir( $block_dir ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block directory not found. Cannot import.', 'wpbits-block-studio' ),
                'error_code' => 'directory_not_found',
                'details'    => array(
                    'block_dir' => $block_dir,
                ),
            );
        }
        // Check file/directory permissions before attempting import.
        $permission_check = $this->check_import_permissions( $block_dir, $schema );
        if ( !$permission_check['success'] ) {
            return $permission_check;
        }
        // Create backup before making changes (atomic operation requirement).
        $backup_result = $this->create_file_backup( $block_dir );
        $backup_dir = ( isset( $backup_result['backup_dir'] ) ? $backup_result['backup_dir'] : null );
        // Note: Backup failure is not fatal - we log it but continue.
        // This allows sync to work even if backup fails (e.g., disk space issues).
        if ( !$backup_result['success'] ) {
            Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Warning: Failed to create backup for block %s: %s', $block_id, $backup_result['message'] ) );
        }
        // Validate file structure - check for required files.
        $validation_result = $this->validate_import_file_structure( $block_dir, $schema );
        if ( !$validation_result['valid'] ) {
            // Rollback not needed - no changes made yet.
            return array(
                'success'    => false,
                'message'    => __( 'Invalid file structure. Cannot import.', 'wpbits-block-studio' ),
                'error_code' => 'invalid_file_structure',
                'errors'     => $validation_result['errors'],
            );
        }
        // Use File_Parser to parse block directory.
        $file_parser = File_Parser::instance();
        $parse_result = $file_parser->parse_block_directory( $block_dir, $block_id );
        if ( !$parse_result['success'] ) {
            // Rollback not needed - no changes made yet.
            Debug_Logger::log( '[WPBitsBlockStudio Sync] Parse failed: ' . json_encode( array(
                'errors'  => $parse_result['errors'] ?? array(),
                'message' => $parse_result['message'] ?? '',
            ) ) );
            return array(
                'success'    => false,
                'message'    => __( 'Failed to parse block files.', 'wpbits-block-studio' ),
                'error_code' => 'parse_failed',
                'errors'     => ( isset( $parse_result['errors'] ) ? $parse_result['errors'] : array() ),
                'details'    => ( isset( $parse_result['message'] ) ? $parse_result['message'] : '' ),
            );
        }
        $parsed_schema = $parse_result['data'];
        if ( empty( $parsed_schema['template'] ) ) {
            $block_generator = Block_Generator::instance();
            $template_info = $block_generator->get_template_content_with_fallback( $parsed_schema, $block_dir );
            if ( !empty( $template_info['content'] ) ) {
                $parsed_schema['template'] = $template_info['content'];
            }
        }
        // Validate parsed schema.
        $schema_validation = $this->validate_parsed_schema( $parsed_schema, $schema );
        if ( !$schema_validation['valid'] ) {
            // Rollback not needed - no changes made yet.
            return array(
                'success'    => false,
                'message'    => __( 'Parsed schema validation failed.', 'wpbits-block-studio' ),
                'error_code' => 'schema_validation_failed',
                'errors'     => $schema_validation['errors'],
            );
        }
        // Store original schema for rollback.
        $original_schema = $schema;
        // Merge parsed schema with existing schema (preserve ID and metadata).
        $updated_schema = array_merge( $schema, $parsed_schema, array(
            'id'         => $block_id,
            'updated_at' => current_time( 'mysql' ),
        ) );
        // Preserve created_at if it exists.
        if ( isset( $schema['created_at'] ) ) {
            $updated_schema['created_at'] = $schema['created_at'];
        }
        // For dynamic blocks, preserve template from database (render.php is generated, not imported).
        $is_dynamic = !empty( $updated_schema['block']['isDynamic'] );
        if ( $is_dynamic && empty( $updated_schema['template'] ) && !empty( $schema['template'] ) ) {
            $updated_schema['template'] = $schema['template'];
        }
        // Update sync_metadata.
        if ( !isset( $updated_schema['sync_metadata'] ) ) {
            $updated_schema['sync_metadata'] = array();
        }
        $updated_schema['sync_metadata']['last_imported'] = current_time( 'mysql' );
        // Update database with new content (atomic operation - database transaction).
        $save_result = $block_manager->save_block_schema( $updated_schema );
        if ( !$save_result['success'] ) {
            // Database update failed - no rollback needed (database unchanged).
            return array(
                'success'    => false,
                'message'    => __( 'Failed to update database.', 'wpbits-block-studio' ),
                'error_code' => 'database_update_failed',
                'details'    => ( isset( $save_result['message'] ) ? $save_result['message'] : '' ),
            );
        }
        if ( !empty( $save_result['data'] ) && is_array( $save_result['data'] ) ) {
            $updated_schema = $save_result['data'];
        }
        delete_transient( 'wpbs_auto_sync_blocks' );
        // Regenerate files to normalize formatting.
        $block_generator = Block_Generator::instance();
        // Use global output directory (ignore per-block output path).
        $output_path = wpbs_get_output_directory();
        // Ensure overwrite is true for regeneration.
        $updated_schema['output']['overwrite'] = true;
        $generate_result = $block_generator->generate_block( $updated_schema, $output_path );
        if ( !$generate_result['success'] ) {
            // File generation failed - rollback database and files.
            Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] File generation failed for block %s. Rolling back.', $block_id ) );
            // Rollback database to original schema.
            $block_manager->save_block_schema( $original_schema );
            // Restore files from backup if available.
            if ( $backup_dir ) {
                $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                if ( !$restore_result['success'] ) {
                    Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                }
            }
            return array(
                'success'    => false,
                'message'    => __( 'File regeneration failed. Changes rolled back.', 'wpbits-block-studio' ),
                'error_code' => 'regeneration_failed',
                'details'    => ( isset( $generate_result['message'] ) ? $generate_result['message'] : '' ),
            );
        }
        // Verify checksums after sync (atomic operation requirement).
        if ( isset( $generate_result['checksums'] ) ) {
            $checksum_verification = $this->verify_checksums_after_sync( $block_id, $generate_result['checksums'] );
            if ( !$checksum_verification['success'] ) {
                // Checksum verification failed - rollback database and files.
                Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Checksum verification failed for block %s. Rolling back.', $block_id ) );
                // Rollback database to original schema.
                $block_manager->save_block_schema( $original_schema );
                // Restore files from backup if available.
                if ( $backup_dir ) {
                    $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                    if ( !$restore_result['success'] ) {
                        Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                    }
                }
                return array(
                    'success'    => false,
                    'message'    => __( 'Checksum verification failed. Changes rolled back.', 'wpbits-block-studio' ),
                    'error_code' => 'checksum_verification_failed',
                    'details'    => $checksum_verification,
                );
            }
            // Update checksums in database.
            $block_manager->update_block_checksums( $block_id, $generate_result['checksums'] );
        }
        // Clear cache.
        $this->clear_cache( $block_id );
        // Delete backup after successful sync.
        if ( $backup_dir ) {
            $this->delete_backup( $backup_dir );
        }
        // Get list of imported and regenerated files.
        $imported_files = ( isset( $parse_result['files_read'] ) ? $parse_result['files_read'] : array() );
        $regenerated_files = ( isset( $generate_result['files'] ) ? array_keys( $generate_result['files'] ) : array() );
        return array(
            'success' => true,
            'message' => __( 'Block imported successfully. Database is now the source of truth.', 'wpbits-block-studio' ),
            'data'    => array(
                'block_id'          => $block_id,
                'files_imported'    => $imported_files,
                'files_regenerated' => $regenerated_files,
            ),
        );
    }

    /**
     * Check file and directory permissions before import operations.
     *
     * Validates that the block directory and files have appropriate read/write
     * permissions before attempting import operations.
     *
     * @param string $block_dir Block directory path.
     * @param array  $schema Block schema.
     * @return array Result with success status and detailed error information.
     */
    private function check_import_permissions( $block_dir, $schema ) {
        $fs = Filesystem_Helper::instance();
        // Check if block directory is readable.
        if ( !$fs->is_readable( $block_dir ) ) {
            $permissions = substr( sprintf( '%o', fileperms( $block_dir ) ), -4 );
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to read block directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $block_dir
                 ),
                'error_code' => 'permission_denied',
                'details'    => array(
                    'path'            => $block_dir,
                    'type'            => 'directory',
                    'permissions'     => $permissions,
                    'required'        => 'readable',
                    'troubleshooting' => __( 'Ensure the web server has read permissions to the block directory. Try running: chmod 755 on the directory.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Check if block directory is writable (needed for regeneration after import).
        if ( !$fs->is_writable( $block_dir ) ) {
            $permissions = substr( sprintf( '%o', fileperms( $block_dir ) ), -4 );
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
            );
        }
        // Check individual files for read/write permissions.
        $files = glob( trailingslashit( $block_dir ) . '*' );
        if ( is_array( $files ) ) {
            foreach ( $files as $file_path ) {
                if ( is_file( $file_path ) ) {
                    $filename = basename( $file_path );
                    // Check if file is readable.
                    if ( !$fs->is_readable( $file_path ) ) {
                        $permissions = substr( sprintf( '%o', fileperms( $file_path ) ), -4 );
                        return array(
                            'success'    => false,
                            'message'    => sprintf( 
                                /* translators: 1: file name, 2: file path */
                                __( 'Unable to read file "%1$s": %2$s. Please check file permissions.', 'wpbits-block-studio' ),
                                $filename,
                                $file_path
                             ),
                            'error_code' => 'permission_denied',
                            'details'    => array(
                                'path'            => $file_path,
                                'type'            => 'file',
                                'filename'        => $filename,
                                'permissions'     => $permissions,
                                'required'        => 'readable',
                                'troubleshooting' => __( 'Ensure the web server has read permissions to the file. Try running: chmod 644 on the file.', 'wpbits-block-studio' ),
                            ),
                        );
                    }
                    // Check if file is writable (needed for regeneration after import).
                    if ( !$fs->is_writable( $file_path ) ) {
                        $permissions = substr( sprintf( '%o', fileperms( $file_path ) ), -4 );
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
                        );
                    }
                }
            }
        }
        // All permission checks passed.
        return array(
            'success' => true,
            'message' => __( 'Permission checks passed.', 'wpbits-block-studio' ),
        );
    }

    /**
     * Validate import file structure.
     *
     * Checks that required files exist before attempting import.
     *
     * @param string $block_dir Block directory path.
     * @param array  $schema Block schema.
     * @return array Validation result with 'valid' boolean and 'errors' array.
     */
    private function validate_import_file_structure( $block_dir, $schema ) {
        $errors = array();
        // Required files.
        $required_files = array('index.js');
        // Add render.php for dynamic blocks.
        $is_dynamic = isset( $schema['block']['isDynamic'] ) && $schema['block']['isDynamic'];
        Debug_Logger::log( '[WPBitsBlockStudio Sync] Validating file structure for block in ' . $block_dir . ', isDynamic=' . (( $is_dynamic ? 'true' : 'false' )) );
        if ( $is_dynamic ) {
            $required_files[] = 'render.php';
        }
        // Check required files exist.
        $fs = Filesystem_Helper::instance();
        foreach ( $required_files as $file ) {
            $file_path = trailingslashit( $block_dir ) . $file;
            if ( !$fs->exists( $file_path ) ) {
                $errors[] = sprintf( 
                    /* translators: %1$s: file name */
                    __( 'Required file missing: %1$s', 'wpbits-block-studio' ),
                    $file
                 );
                Debug_Logger::log( '[WPBitsBlockStudio Sync] Required file missing: ' . $file );
            }
        }
        // Validate file types (security check).
        $allowed_extensions = array(
            'js',
            'css',
            'php',
            'json',
            'md',
            'svg',
            'scss',
            'txt',
            'twig',
            'lock',
            'gif',
            'png',
            'jpg',
            'jpeg',
            'webp'
        );
        $files = glob( trailingslashit( $block_dir ) . '*' );
        if ( is_array( $files ) ) {
            foreach ( $files as $file_path ) {
                if ( is_file( $file_path ) ) {
                    $extension = pathinfo( $file_path, PATHINFO_EXTENSION );
                    if ( !in_array( $extension, $allowed_extensions, true ) ) {
                        $errors[] = sprintf( 
                            /* translators: %1$s: file name */
                            __( 'Invalid file type detected: %1$s', 'wpbits-block-studio' ),
                            basename( $file_path )
                         );
                        Debug_Logger::log( '[WPBitsBlockStudio Sync] Invalid file type: ' . basename( $file_path ) );
                    }
                }
            }
        }
        if ( !empty( $errors ) ) {
            Debug_Logger::log( '[WPBitsBlockStudio Sync] File structure validation failed: ' . json_encode( $errors ) );
        }
        return array(
            'valid'  => empty( $errors ),
            'errors' => $errors,
        );
    }

    /**
     * Validate parsed schema.
     *
     * Ensures the parsed schema is compatible with the existing block.
     *
     * @param array $parsed_schema Parsed schema from files.
     * @param array $existing_schema Existing schema from database.
     * @return array Validation result with 'valid' boolean and 'errors' array.
     */
    private function validate_parsed_schema( $parsed_schema, $existing_schema ) {
        $errors = array();
        // Validate that namespace and slug match.
        if ( isset( $parsed_schema['block']['namespace'] ) && isset( $existing_schema['block']['namespace'] ) ) {
            if ( $parsed_schema['block']['namespace'] !== $existing_schema['block']['namespace'] ) {
                $errors[] = sprintf( 
                    /* translators: 1: parsed namespace, 2: existing namespace */
                    __( 'Block namespace mismatch. Files have "%1$s" but database has "%2$s".', 'wpbits-block-studio' ),
                    $parsed_schema['block']['namespace'],
                    $existing_schema['block']['namespace']
                 );
            }
        }
        if ( isset( $parsed_schema['block']['slug'] ) && isset( $existing_schema['block']['slug'] ) ) {
            if ( $parsed_schema['block']['slug'] !== $existing_schema['block']['slug'] ) {
                $errors[] = sprintf( 
                    /* translators: 1: parsed slug, 2: existing slug */
                    __( 'Block slug mismatch. Files have "%1$s" but database has "%2$s".', 'wpbits-block-studio' ),
                    $parsed_schema['block']['slug'],
                    $existing_schema['block']['slug']
                 );
            }
        }
        // Validate required fields exist.
        if ( !isset( $parsed_schema['block'] ) || !is_array( $parsed_schema['block'] ) ) {
            $errors[] = __( 'Block metadata is missing or invalid.', 'wpbits-block-studio' );
        }
        if ( !isset( $parsed_schema['attributes'] ) || !is_array( $parsed_schema['attributes'] ) ) {
            $errors[] = __( 'Block attributes are missing or invalid.', 'wpbits-block-studio' );
        }
        // Validate template exists (only for static blocks).
        // For dynamic blocks, template is stored in database and render.php is generated.
        $is_dynamic = !empty( $parsed_schema['block']['isDynamic'] );
        if ( !$is_dynamic ) {
            if ( !isset( $parsed_schema['template'] ) || empty( $parsed_schema['template'] ) ) {
                $errors[] = __( 'Block template code is missing.', 'wpbits-block-studio' );
            }
        }
        return array(
            'valid'  => empty( $errors ),
            'errors' => $errors,
        );
    }

    /**
     * Discard file changes and regenerate from database.
     *
     * This method discards any manual changes made to block files and
     * regenerates them from the database configuration (source of truth).
     *
     * @param string $block_id Block ID.
     * @return array Result with success status and details.
     */
    public function discard_file_changes( $block_id ) {
        $block_manager = Block_Manager::instance();
        $schema = $block_manager->get_block_schema( $block_id );
        // Validate that block exists in database.
        if ( !$schema ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block not found in database. Cannot discard changes.', 'wpbits-block-studio' ),
                'error_code' => 'block_not_found',
            );
        }
        $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        // Check if we have write permissions to the block directory.
        if ( $fs->exists( $block_dir ) && !$fs->is_writable( $block_dir ) ) {
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to write to block directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $block_dir
                 ),
                'error_code' => 'permission_denied',
                'details'    => array(
                    'block_dir'       => $block_dir,
                    'troubleshooting' => __( 'Ensure the web server has write permissions to the blocks output directory.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Check if parent directory is writable (in case block directory doesn't exist yet).
        $parent_dir = dirname( $block_dir );
        if ( !$fs->is_writable( $parent_dir ) ) {
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to write to parent directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $parent_dir
                 ),
                'error_code' => 'permission_denied',
                'details'    => array(
                    'parent_dir'      => $parent_dir,
                    'troubleshooting' => __( 'Ensure the web server has write permissions to the blocks output directory.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Create backup before making changes (atomic operation requirement).
        $backup_result = null;
        $backup_dir = null;
        if ( $fs->exists( $block_dir ) ) {
            $backup_result = $this->create_file_backup( $block_dir );
            $backup_dir = ( isset( $backup_result['backup_dir'] ) ? $backup_result['backup_dir'] : null );
            // Note: Backup failure is not fatal - we log it but continue.
            if ( !$backup_result['success'] ) {
                Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Warning: Failed to create backup for block %s: %s', $block_id, $backup_result['message'] ) );
            }
        }
        // Get Block_Generator instance.
        $block_generator = Block_Generator::instance();
        // Use global output directory (ignore per-block output path).
        $output_path = wpbs_get_output_directory();
        // Ensure overwrite is true for regeneration.
        $schema['output']['overwrite'] = true;
        // Regenerate all files from database.
        $generate_result = $block_generator->generate_block( $schema, $output_path );
        if ( !$generate_result['success'] ) {
            // File generation failed - restore from backup if available.
            if ( $backup_dir ) {
                Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] File generation failed for block %s. Rolling back.', $block_id ) );
                $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                if ( !$restore_result['success'] ) {
                    Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                }
            }
            return array(
                'success'    => false,
                'message'    => __( 'Failed to regenerate files from database.', 'wpbits-block-studio' ),
                'error_code' => 'regeneration_failed',
                'details'    => array(
                    'error_message'   => ( isset( $generate_result['message'] ) ? $generate_result['message'] : '' ),
                    'block_name'      => $block_name,
                    'troubleshooting' => __( 'Check file permissions and ensure the block directory is writable.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Verify checksums after sync (atomic operation requirement).
        if ( isset( $generate_result['checksums'] ) ) {
            $checksum_verification = $this->verify_checksums_after_sync( $block_id, $generate_result['checksums'] );
            if ( !$checksum_verification['success'] ) {
                // Checksum verification failed - restore from backup if available.
                if ( $backup_dir ) {
                    Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Checksum verification failed for block %s. Rolling back.', $block_id ) );
                    $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                    if ( !$restore_result['success'] ) {
                        Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                    }
                }
                return array(
                    'success'    => false,
                    'message'    => __( 'Checksum verification failed. Changes rolled back.', 'wpbits-block-studio' ),
                    'error_code' => 'checksum_verification_failed',
                    'details'    => $checksum_verification,
                );
            }
            // Update checksums in database.
            $block_manager->update_block_checksums( $block_id, $generate_result['checksums'] );
        }
        // Update sync_metadata.
        $updated_schema = $block_manager->get_block_schema( $block_id );
        if ( $updated_schema ) {
            if ( !isset( $updated_schema['sync_metadata'] ) ) {
                $updated_schema['sync_metadata'] = array();
            }
            $updated_schema['sync_metadata']['last_generated'] = current_time( 'mysql' );
            // Increment generation count.
            if ( !isset( $updated_schema['sync_metadata']['generation_count'] ) ) {
                $updated_schema['sync_metadata']['generation_count'] = 1;
            } else {
                ++$updated_schema['sync_metadata']['generation_count'];
            }
            $block_manager->save_block_schema( $updated_schema );
        }
        // Clear cache.
        $this->clear_cache( $block_id );
        // Delete backup after successful sync.
        if ( $backup_dir ) {
            $this->delete_backup( $backup_dir );
        }
        // Get list of regenerated files.
        $regenerated_files = ( isset( $generate_result['files'] ) ? array_keys( $generate_result['files'] ) : array() );
        return array(
            'success' => true,
            'message' => __( 'File changes discarded successfully. Files regenerated from database.', 'wpbits-block-studio' ),
            'data'    => array(
                'block_id'          => $block_id,
                'block_name'        => $block_name,
                'files_regenerated' => $regenerated_files,
                'timestamp'         => current_time( 'mysql' ),
            ),
        );
    }

    /**
     * Force regenerate block files from database.
     *
     * This method regenerates all block files from the database configuration,
     * regardless of sync status. Useful when files are missing or corrupted.
     *
     * @param string $block_id Block ID.
     * @return array Result with success status and details.
     */
    public function regenerate_block_files( $block_id ) {
        $block_manager = Block_Manager::instance();
        $schema = $block_manager->get_block_schema( $block_id );
        // Validate that block exists in database.
        if ( !$schema ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block not found in database. Cannot regenerate files.', 'wpbits-block-studio' ),
                'error_code' => 'block_not_found',
            );
        }
        $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        // Check if we have write permissions to the block directory (if it exists).
        if ( $fs->exists( $block_dir ) && !$fs->is_writable( $block_dir ) ) {
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to write to block directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $block_dir
                 ),
                'error_code' => 'permission_denied',
                'details'    => array(
                    'block_dir'       => $block_dir,
                    'troubleshooting' => __( 'Ensure the web server has write permissions to the blocks output directory.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Check if parent directory is writable (in case block directory doesn't exist yet).
        $parent_dir = dirname( $block_dir );
        if ( !$fs->is_writable( $parent_dir ) ) {
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to write to parent directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $parent_dir
                 ),
                'error_code' => 'permission_denied',
                'details'    => array(
                    'parent_dir'      => $parent_dir,
                    'troubleshooting' => __( 'Ensure the web server has write permissions to the blocks output directory.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Create backup before making changes (atomic operation requirement).
        $backup_result = null;
        $backup_dir = null;
        if ( $fs->exists( $block_dir ) ) {
            $backup_result = $this->create_file_backup( $block_dir );
            $backup_dir = ( isset( $backup_result['backup_dir'] ) ? $backup_result['backup_dir'] : null );
            // Note: Backup failure is not fatal - we log it but continue.
            if ( !$backup_result['success'] ) {
                Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Warning: Failed to create backup for block %s: %s', $block_id, $backup_result['message'] ) );
            }
        }
        // Get Block_Generator instance.
        $block_generator = Block_Generator::instance();
        // Use global output directory (ignore per-block output path).
        $output_path = wpbs_get_output_directory();
        // Ensure overwrite is true for regeneration.
        $schema['output']['overwrite'] = true;
        // Regenerate all files from database.
        $generate_result = $block_generator->generate_block( $schema, $output_path );
        if ( !$generate_result['success'] ) {
            // File generation failed - restore from backup if available.
            if ( $backup_dir ) {
                Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] File generation failed for block %s. Rolling back.', $block_id ) );
                $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                if ( !$restore_result['success'] ) {
                    Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                }
            }
            return array(
                'success'    => false,
                'message'    => __( 'Failed to regenerate files from database.', 'wpbits-block-studio' ),
                'error_code' => 'regeneration_failed',
                'details'    => array(
                    'error_message'   => ( isset( $generate_result['message'] ) ? $generate_result['message'] : '' ),
                    'block_name'      => $block_name,
                    'troubleshooting' => __( 'Check file permissions and ensure the block directory is writable.', 'wpbits-block-studio' ),
                ),
            );
        }
        // Verify checksums after sync (atomic operation requirement).
        if ( isset( $generate_result['checksums'] ) ) {
            $checksum_verification = $this->verify_checksums_after_sync( $block_id, $generate_result['checksums'] );
            if ( !$checksum_verification['success'] ) {
                // Checksum verification failed - restore from backup if available.
                if ( $backup_dir ) {
                    Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Checksum verification failed for block %s. Rolling back.', $block_id ) );
                    $restore_result = $this->restore_from_backup( $backup_dir, $block_dir );
                    if ( !$restore_result['success'] ) {
                        Debug_Logger::log( sprintf( '[WPBitsBlockStudio Sync] Failed to restore backup for block %s: %s', $block_id, $restore_result['message'] ) );
                    }
                }
                return array(
                    'success'    => false,
                    'message'    => __( 'Checksum verification failed. Changes rolled back.', 'wpbits-block-studio' ),
                    'error_code' => 'checksum_verification_failed',
                    'details'    => $checksum_verification,
                );
            }
            // Update checksums in database.
            $block_manager->update_block_checksums( $block_id, $generate_result['checksums'] );
        }
        // Update sync_metadata.
        $updated_schema = $block_manager->get_block_schema( $block_id );
        if ( $updated_schema ) {
            if ( !isset( $updated_schema['sync_metadata'] ) ) {
                $updated_schema['sync_metadata'] = array();
            }
            $updated_schema['sync_metadata']['last_generated'] = current_time( 'mysql' );
            // Increment generation count.
            if ( !isset( $updated_schema['sync_metadata']['generation_count'] ) ) {
                $updated_schema['sync_metadata']['generation_count'] = 1;
            } else {
                ++$updated_schema['sync_metadata']['generation_count'];
            }
            $block_manager->save_block_schema( $updated_schema );
        }
        // Clear cache.
        $this->clear_cache( $block_id );
        // Delete backup after successful sync.
        if ( $backup_dir ) {
            $this->delete_backup( $backup_dir );
        }
        // Get list of regenerated files.
        $regenerated_files = ( isset( $generate_result['files'] ) ? array_keys( $generate_result['files'] ) : array() );
        return array(
            'success' => true,
            'message' => __( 'Files regenerated successfully from database.', 'wpbits-block-studio' ),
            'data'    => array(
                'block_id'        => $block_id,
                'block_name'      => $block_name,
                'files_generated' => $regenerated_files,
                'timestamp'       => current_time( 'mysql' ),
            ),
        );
    }

    /**
     * Get file differences for a block.
     *
     * Returns detailed information about which files differ between
     * the database and filesystem, including checksums.
     *
     * @param string $block_id Block ID.
     * @return array Diff information with success status.
     */
    public function get_block_diff( $block_id ) {
        $block_manager = Block_Manager::instance();
        // Get block schema.
        $schema = $block_manager->get_block_schema( $block_id );
        if ( !$schema ) {
            return array(
                'success' => false,
                'message' => __( 'Block not found.', 'wpbits-block-studio' ),
            );
        }
        $block_name = $schema['block']['namespace'] . '/' . $schema['block']['slug'];
        // Get stored checksums.
        $stored_checksums = ( isset( $schema['checksums'] ) ? $schema['checksums'] : array() );
        // Get block directory.
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        if ( !$fs->is_dir( $block_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block directory not found.', 'wpbits-block-studio' ),
            );
        }
        // Get file paths.
        $file_paths = $block_manager->get_block_file_paths( $block_id );
        // Calculate current checksums and build diff.
        $diffs = array();
        foreach ( $file_paths as $file_name => $file_path ) {
            $stored_checksum = ( isset( $stored_checksums[$file_name] ) ? $stored_checksums[$file_name] : '' );
            $current_checksum = '';
            $file_exists = false;
            if ( $fs->exists( $file_path ) ) {
                $file_exists = true;
                $current_checksum = $this->calculate_checksum( $file_path );
            }
            $diffs[$file_name] = array(
                'database_checksum' => $stored_checksum,
                'file_checksum'     => $current_checksum,
                'file_exists'       => $file_exists,
                'changed'           => $file_exists && $stored_checksum !== $current_checksum,
                'missing'           => !$file_exists && !empty( $stored_checksum ),
            );
        }
        return array(
            'success' => true,
            'data'    => array(
                'block_id'   => $block_id,
                'block_name' => $block_name,
                'diffs'      => $diffs,
            ),
        );
    }

    /**
     * Check if block.json was manually edited after last generation.
     *
     * Compares block.json modification time with generated_at timestamp from .wpbs-lock.
     *
     * @param string $block_dir Block directory path.
     * @return bool True if block.json was edited after generation.
     */
    private function check_block_json_edited( $block_dir ) {
        $fs = Filesystem_Helper::instance();
        $block_json_path = trailingslashit( $block_dir ) . 'block.json';
        $lock_file_path = trailingslashit( $block_dir ) . '.wpbs-lock';
        // If block.json doesn't exist, it's not edited.
        if ( !$fs->exists( $block_json_path ) ) {
            return false;
        }
        // If lock file doesn't exist, we can't determine (assume not edited).
        if ( !$fs->exists( $lock_file_path ) ) {
            return false;
        }
        // Read lock file to get generated_at timestamp.
        $lock_content = $fs->read_file( $lock_file_path );
        $lock_data = json_decode( $lock_content, true );
        if ( !isset( $lock_data['generated_at'] ) ) {
            return false;
        }
        // Convert generated_at to Unix timestamp.
        $generated_timestamp = strtotime( $lock_data['generated_at'] );
        // Get block.json modification time.
        $block_json_mtime = $fs->filemtime( $block_json_path );
        // If block.json is newer than generation time, it was manually edited.
        return $block_json_mtime > $generated_timestamp;
    }

    /**
     * Get block directory path.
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

    /**
     * Detect new block folders in filesystem.
     *
     * Scans the output directory for folders that don't have
     * corresponding entries in the database.
     *
     * @return array Array of new block directories with details.
     */
    public function detect_new_blocks() {
        $generated_blocks_dir = wpbs_get_output_directory();
        // Check if directory exists.
        if ( !is_dir( $generated_blocks_dir ) ) {
            return array(
                'success' => true,
                'data'    => array(),
            );
        }
        $block_manager = Block_Manager::instance();
        $all_blocks = $block_manager->get_all_block_schemas();
        // Get all block slugs from database (lowercased for robust comparison).
        $db_block_slugs = array();
        foreach ( $all_blocks as $schema ) {
            if ( !empty( $schema['block']['slug'] ) ) {
                $db_block_slugs[] = strtolower( $schema['block']['slug'] );
            }
        }
        // Scan filesystem for block directories.
        $new_blocks = array();
        $dirs = glob( trailingslashit( $generated_blocks_dir ) . '*', GLOB_ONLYDIR );
        $fs = Filesystem_Helper::instance();
        if ( is_array( $dirs ) ) {
            foreach ( $dirs as $dir ) {
                $folder_name = basename( $dir );
                $slug_lower = strtolower( $folder_name );
                // Skip if already in database.
                if ( in_array( $slug_lower, $db_block_slugs, true ) ) {
                    continue;
                }
                // Skip if has .wpbs-lock file (those are orphaned, not new).
                $lock_file = trailingslashit( $dir ) . '.wpbs-lock';
                if ( $fs->exists( $lock_file ) ) {
                    continue;
                }
                // Check if it looks like a valid block directory.
                $validation = $this->validate_new_block_directory( $dir );
                if ( $validation['valid'] ) {
                    $new_blocks[] = array(
                        'slug'           => $folder_name,
                        'path'           => $dir,
                        'has_block_json' => $validation['has_block_json'],
                        'has_index_js'   => $validation['has_index_js'],
                        'block_name'     => $validation['block_name'],
                        'title'          => $validation['title'],
                    );
                }
            }
        }
        return array(
            'success' => true,
            'data'    => $new_blocks,
        );
    }

    /**
     * Validate new block directory.
     *
     * Checks if a directory contains the minimum required files to be
     * considered a valid block.
     *
     * @param string $dir Directory path.
     * @return array Validation result with details.
     */
    private function validate_new_block_directory( $dir ) {
        $has_block_json = file_exists( trailingslashit( $dir ) . 'block.json' );
        $has_index_js = file_exists( trailingslashit( $dir ) . 'index.js' );
        // Must have at least block.json to be considered a valid block.
        // The plugin will generate index.js and other files from block.json.
        if ( !$has_block_json ) {
            return array(
                'valid'          => false,
                'has_block_json' => $has_block_json,
                'has_index_js'   => $has_index_js,
            );
        }
        $block_name = '';
        $title = '';
        // Extract block name and title from block.json.
        $block_json_path = trailingslashit( $dir ) . 'block.json';
        $fs = Filesystem_Helper::instance();
        $content = $fs->read_file( $block_json_path );
        if ( false !== $content ) {
            // Find the start of the actual JSON object/array.
            $obj_pos = strpos( $content, '{' );
            $arr_pos = strpos( $content, '[' );
            if ( false !== $obj_pos || false !== $arr_pos ) {
                $start_pos = ( false !== $obj_pos && (false === $arr_pos || $obj_pos < $arr_pos) ? $obj_pos : $arr_pos );
                $content = substr( $content, $start_pos );
            }
            $data = json_decode( $content, true );
            if ( json_last_error() === JSON_ERROR_NONE ) {
                $block_name = $data['name'] ?? '';
                $title = $data['title'] ?? '';
            }
        }
        return array(
            'valid'          => true,
            'has_block_json' => $has_block_json,
            'has_index_js'   => $has_index_js,
            'block_name'     => $block_name,
            'title'          => $title,
        );
    }

    /**
     * Detect orphaned block directories.
     *
     * Finds block directories that exist in the filesystem but were deleted
     * from the database (different from new blocks - these have .wpbs-lock files).
     *
     * @return array Array of orphaned block directories with details.
     */
    public function detect_orphaned_blocks() {
        $generated_blocks_dir = wpbs_get_output_directory();
        // Check if directory exists.
        if ( !is_dir( $generated_blocks_dir ) ) {
            return array(
                'success' => true,
                'data'    => array(),
            );
        }
        $block_manager = Block_Manager::instance();
        $all_blocks = $block_manager->get_all_block_schemas();
        // Get all block slugs from database (lowercased).
        $db_block_slugs = array();
        foreach ( $all_blocks as $schema ) {
            if ( !empty( $schema['block']['slug'] ) ) {
                $db_block_slugs[] = strtolower( $schema['block']['slug'] );
            }
        }
        // Scan filesystem for block directories.
        $orphaned_blocks = array();
        $dirs = glob( trailingslashit( $generated_blocks_dir ) . '*', GLOB_ONLYDIR );
        $fs = Filesystem_Helper::instance();
        if ( is_array( $dirs ) ) {
            foreach ( $dirs as $dir ) {
                $folder_name = basename( $dir );
                $slug_lower = strtolower( $folder_name );
                // Skip if in database.
                if ( in_array( $slug_lower, $db_block_slugs, true ) ) {
                    continue;
                }
                // Check if it has a .wpbs-lock file (indicates it was managed by plugin).
                $lock_file = trailingslashit( $dir ) . '.wpbs-lock';
                if ( $fs->exists( $lock_file ) ) {
                    // This is an orphaned block (was in DB, now deleted).
                    $lock_content = $fs->read_file( $lock_file );
                    $lock_data = json_decode( $lock_content, true );
                    $orphaned_blocks[] = array(
                        'slug'         => $folder_name,
                        'path'         => $dir,
                        'block_id'     => ( isset( $lock_data['block_id'] ) ? $lock_data['block_id'] : '' ),
                        'generated_at' => ( isset( $lock_data['generated_at'] ) ? $lock_data['generated_at'] : '' ),
                    );
                }
            }
        }
        return array(
            'success' => true,
            'data'    => $orphaned_blocks,
        );
    }

    /**
     * Remove orphaned block directory.
     *
     * Deletes a block directory from the filesystem when the block
     * has been deleted from the database.
     *
     * @param string $block_dir Block directory path.
     * @return array Result with success status and details.
     */
    public function remove_orphaned_block( $block_dir ) {
        // Validate directory exists.
        if ( !is_dir( $block_dir ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block directory does not exist.', 'wpbits-block-studio' ),
                'error_code' => 'directory_not_found',
            );
        }
        // Validate path is within output directory (security check).
        $generated_blocks_dir = realpath( wpbs_get_output_directory() );
        $block_dir_real = realpath( $block_dir );
        if ( false === $block_dir_real || strpos( $block_dir_real, $generated_blocks_dir ) !== 0 ) {
            return array(
                'success'    => false,
                'message'    => __( 'Invalid block directory path.', 'wpbits-block-studio' ),
                'error_code' => 'invalid_path',
            );
        }
        // Check if directory is writable.
        $fs = Filesystem_Helper::instance();
        if ( !$fs->is_writable( $block_dir_real ) ) {
            return array(
                'success'    => false,
                'message'    => sprintf( 
                    /* translators: %1$s: directory path */
                    __( 'Unable to delete directory: %1$s. Please check file permissions.', 'wpbits-block-studio' ),
                    $block_dir_real
                 ),
                'error_code' => 'permission_denied',
            );
        }
        // Recursively delete directory.
        $result = $this->delete_directory_recursive( $block_dir_real );
        if ( !$result ) {
            return array(
                'success'    => false,
                'message'    => __( 'Failed to delete block directory.', 'wpbits-block-studio' ),
                'error_code' => 'delete_failed',
            );
        }
        return array(
            'success' => true,
            'message' => __( 'Orphaned block directory removed successfully.', 'wpbits-block-studio' ),
            'data'    => array(
                'path' => $block_dir_real,
            ),
        );
    }

    /**
     * Recursively delete a directory and its contents.
     *
     * @param string $dir Directory path.
     * @return bool True on success, false on failure.
     */
    private function delete_directory_recursive( $dir ) {
        if ( !is_dir( $dir ) ) {
            return false;
        }
        $fs = Filesystem_Helper::instance();
        $files = array_diff( scandir( $dir ), array('.', '..') );
        foreach ( $files as $file ) {
            $path = trailingslashit( $dir ) . $file;
            if ( is_dir( $path ) ) {
                $this->delete_directory_recursive( $path );
            } else {
                wp_delete_file( $path );
            }
        }
        return $fs->delete( $dir );
    }

    /**
     * Import new block from filesystem.
     *
     * Creates a new database entry for a block that exists in the filesystem
     * but not in the database.
     *
     * @param string $block_dir Block directory path.
     * @return array Result with success status and details.
     */
    public function import_new_block( $block_dir ) {
        // Validate directory exists.
        if ( !is_dir( $block_dir ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'Block directory does not exist.', 'wpbits-block-studio' ),
                'error_code' => 'directory_not_found',
            );
        }
        // Validate it's a valid block directory.
        $validation = $this->validate_new_block_directory( $block_dir );
        if ( !$validation['valid'] ) {
            return array(
                'success'    => false,
                'message'    => __( 'Directory does not contain valid block files.', 'wpbits-block-studio' ),
                'error_code' => 'invalid_block_directory',
            );
        }
        // Check if block.json exists.
        $block_json_path = trailingslashit( $block_dir ) . 'block.json';
        if ( !file_exists( $block_json_path ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'block.json file is required to import a new block.', 'wpbits-block-studio' ),
                'error_code' => 'block_json_required',
            );
        }
        // Use File_Parser to parse the block.
        $file_parser = File_Parser::instance();
        $parse_result = $file_parser->parse_block_directory( $block_dir );
        if ( !$parse_result['success'] ) {
            return array(
                'success'    => false,
                'message'    => __( 'Failed to parse block files.', 'wpbits-block-studio' ),
                'error_code' => 'parse_failed',
                'errors'     => ( isset( $parse_result['errors'] ) ? $parse_result['errors'] : array() ),
                'details'    => ( isset( $parse_result['message'] ) ? $parse_result['message'] : '' ),
            );
        }
        $parsed_schema = $parse_result['data'];
        $block_name = $parsed_schema['block']['namespace'] . '/' . $parsed_schema['block']['slug'];
        if ( empty( $parsed_schema['template'] ) ) {
            $block_generator = Block_Generator::instance();
            $template_info = $block_generator->get_template_content_with_fallback( $parsed_schema, $block_dir );
            if ( !empty( $template_info['content'] ) ) {
                $parsed_schema['template'] = $template_info['content'];
            }
        }
        // Check for name conflicts.
        $block_manager = Block_Manager::instance();
        $all_blocks = $block_manager->get_all_block_schemas();
        foreach ( $all_blocks as $existing_schema ) {
            $existing_name = $existing_schema['block']['namespace'] . '/' . $existing_schema['block']['slug'];
            if ( $existing_name === $block_name ) {
                return array(
                    'success'    => false,
                    'message'    => sprintf( 
                        /* translators: %1$s: block name */
                        __( 'A block with the name "%1$s" already exists in the database. Please rename the block or delete the existing one.', 'wpbits-block-studio' ),
                        $block_name
                     ),
                    'error_code' => 'name_conflict',
                    'details'    => array(
                        'existing_block_id' => $existing_schema['id'],
                        'block_name'        => $block_name,
                    ),
                );
            }
        }
        // Save to database.
        $save_result = $block_manager->save_block_schema( $parsed_schema );
        if ( !$save_result['success'] ) {
            return array(
                'success'    => false,
                'message'    => __( 'Failed to save block to database.', 'wpbits-block-studio' ),
                'error_code' => 'database_save_failed',
                'details'    => ( isset( $save_result['message'] ) ? $save_result['message'] : '' ),
            );
        }
        $block_id = $save_result['id'];
        // Regenerate files to normalize formatting and calculate checksums.
        $block_generator = Block_Generator::instance();
        $output_path = dirname( $block_dir );
        $parsed_schema['id'] = $block_id;
        $parsed_schema['output']['overwrite'] = true;
        $generate_result = $block_generator->generate_block( $parsed_schema, $output_path );
        // Update checksums if generation was successful.
        if ( $generate_result['success'] && isset( $generate_result['checksums'] ) ) {
            $block_manager->update_block_checksums( $block_id, $generate_result['checksums'] );
        }
        // Clear cache.
        $this->clear_cache();
        return array(
            'success' => true,
            'message' => __( 'New block imported successfully.', 'wpbits-block-studio' ),
            'data'    => array(
                'block_id'   => $block_id,
                'block_name' => $block_name,
                'title'      => $parsed_schema['block']['title'],
            ),
        );
    }

    /**
     * Create backup of block files before sync operation.
     *
     * Creates a timestamped backup directory with all block files
     * to enable rollback if sync fails.
     *
     * @param string $block_dir Block directory path.
     * @return array Result with success status and backup path.
     */
    private function create_file_backup( $block_dir ) {
        $fs = Filesystem_Helper::instance();
        // Validate block directory exists.
        if ( !$fs->exists( $block_dir ) || !$fs->is_dir( $block_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block directory not found. Cannot create backup.', 'wpbits-block-studio' ),
            );
        }
        // Create backup directory with timestamp.
        $backup_base = trailingslashit( dirname( $block_dir ) ) . '.backups';
        $timestamp = gmdate( 'Y-m-d_H-i-s' );
        $block_name = basename( $block_dir );
        $backup_dir = trailingslashit( $backup_base ) . $block_name . '_' . $timestamp;
        // Ensure backup base directory exists.
        if ( !$fs->exists( $backup_base ) ) {
            if ( !$fs->mkdir( $backup_base ) ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to create backup directory.', 'wpbits-block-studio' ),
                );
            }
        }
        // Create specific backup directory.
        if ( !$fs->mkdir( $backup_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to create backup directory.', 'wpbits-block-studio' ),
            );
        }
        // Copy all files to backup directory.
        $files = glob( trailingslashit( $block_dir ) . '*' );
        if ( !is_array( $files ) ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to read block directory.', 'wpbits-block-studio' ),
            );
        }
        foreach ( $files as $file_path ) {
            if ( is_file( $file_path ) ) {
                $filename = basename( $file_path );
                $backup_file = trailingslashit( $backup_dir ) . $filename;
                $copy_success = $fs->copy( $file_path, $backup_file );
                if ( !$copy_success ) {
                    // Cleanup partial backup on failure.
                    $this->delete_directory_recursive( $backup_dir );
                    return array(
                        'success' => false,
                        'message' => sprintf( 
                            /* translators: %1$s: file name */
                            __( 'Failed to backup file: %1$s', 'wpbits-block-studio' ),
                            $filename
                         ),
                    );
                }
            }
        }
        return array(
            'success'    => true,
            'backup_dir' => $backup_dir,
        );
    }

    /**
     * Restore files from backup directory.
     *
     * Restores all files from a backup directory to the block directory.
     * Used for rollback when sync operations fail.
     *
     * @param string $backup_dir Backup directory path.
     * @param string $block_dir Block directory path.
     * @return array Result with success status.
     */
    private function restore_from_backup( $backup_dir, $block_dir ) {
        $fs = Filesystem_Helper::instance();
        // Validate backup directory exists.
        if ( !$fs->exists( $backup_dir ) || !$fs->is_dir( $backup_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Backup directory not found. Cannot restore.', 'wpbits-block-studio' ),
            );
        }
        // Ensure block directory exists.
        if ( !$fs->exists( $block_dir ) ) {
            if ( !$fs->mkdir( $block_dir ) ) {
                return array(
                    'success' => false,
                    'message' => __( 'Failed to create block directory for restore.', 'wpbits-block-studio' ),
                );
            }
        }
        // Copy all files from backup to block directory.
        $files = glob( trailingslashit( $backup_dir ) . '*' );
        if ( !is_array( $files ) ) {
            return array(
                'success' => false,
                'message' => __( 'Failed to read backup directory.', 'wpbits-block-studio' ),
            );
        }
        foreach ( $files as $file_path ) {
            if ( is_file( $file_path ) ) {
                $filename = basename( $file_path );
                $restore_file = trailingslashit( $block_dir ) . $filename;
                $copy_success = $fs->copy( $file_path, $restore_file, true );
                if ( !$copy_success ) {
                    return array(
                        'success' => false,
                        'message' => sprintf( 
                            /* translators: %1$s: file name */
                            __( 'Failed to restore file: %1$s', 'wpbits-block-studio' ),
                            $filename
                         ),
                    );
                }
            }
        }
        return array(
            'success' => true,
            'message' => __( 'Files restored from backup successfully.', 'wpbits-block-studio' ),
        );
    }

    /**
     * Delete backup directory.
     *
     * Removes a backup directory after successful sync operation.
     *
     * @param string $backup_dir Backup directory path.
     * @return bool True on success, false on failure.
     */
    private function delete_backup( $backup_dir ) {
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $backup_dir ) ) {
            return true;
        }
        return $this->delete_directory_recursive( $backup_dir );
    }

    /**
     * Verify checksums after sync operation.
     *
     * Compares generated file checksums with expected checksums
     * to ensure data integrity after sync.
     *
     * @param string $block_id Block ID.
     * @param array  $expected_checksums Expected checksums from generation.
     * @return array Result with success status and mismatches.
     */
    private function verify_checksums_after_sync( $block_id, $expected_checksums ) {
        $block_manager = Block_Manager::instance();
        $schema = $block_manager->get_block_schema( $block_id );
        if ( !$schema ) {
            return array(
                'success' => false,
                'message' => __( 'Block not found. Cannot verify checksums.', 'wpbits-block-studio' ),
            );
        }
        $block_dir = $this->get_block_directory( $schema );
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $block_dir ) ) {
            return array(
                'success' => false,
                'message' => __( 'Block directory not found. Cannot verify checksums.', 'wpbits-block-studio' ),
            );
        }
        $mismatches = array();
        // Verify each expected checksum.
        foreach ( $expected_checksums as $filename => $expected_checksum ) {
            $file_path = trailingslashit( $block_dir ) . $filename;
            if ( !$fs->exists( $file_path ) ) {
                $mismatches[] = array(
                    'file'   => $filename,
                    'reason' => 'missing',
                );
                continue;
            }
            $actual_checksum = $this->calculate_checksum( $file_path );
            if ( $actual_checksum !== $expected_checksum ) {
                $mismatches[] = array(
                    'file'     => $filename,
                    'reason'   => 'checksum_mismatch',
                    'expected' => $expected_checksum,
                    'actual'   => $actual_checksum,
                );
            }
        }
        if ( !empty( $mismatches ) ) {
            return array(
                'success'    => false,
                'message'    => __( 'Checksum verification failed.', 'wpbits-block-studio' ),
                'mismatches' => $mismatches,
            );
        }
        return array(
            'success' => true,
            'message' => __( 'Checksums verified successfully.', 'wpbits-block-studio' ),
        );
    }

    /**
     * Cleanup old backups.
     *
     * Removes backup directories older than specified days.
     * Keeps backups organized and prevents disk space issues.
     *
     * @param int $days_to_keep Number of days to keep backups (default: 7).
     * @return array Result with count of deleted backups.
     */
    public function cleanup_old_backups( $days_to_keep = 7 ) {
        $output_dir = wpbs_get_output_directory();
        $backup_base = trailingslashit( $output_dir ) . '.backups';
        $fs = Filesystem_Helper::instance();
        if ( !$fs->exists( $backup_base ) ) {
            return array(
                'success' => true,
                'deleted' => 0,
                'message' => __( 'No backup directory found.', 'wpbits-block-studio' ),
            );
        }
        $cutoff_time = time() - $days_to_keep * DAY_IN_SECONDS;
        $deleted_count = 0;
        $backup_dirs = glob( trailingslashit( $backup_base ) . '*', GLOB_ONLYDIR );
        if ( !is_array( $backup_dirs ) ) {
            return array(
                'success' => true,
                'deleted' => 0,
                'message' => __( 'No backups found.', 'wpbits-block-studio' ),
            );
        }
        foreach ( $backup_dirs as $backup_dir ) {
            $dir_mtime = filemtime( $backup_dir );
            if ( $dir_mtime < $cutoff_time ) {
                if ( $this->delete_directory_recursive( $backup_dir ) ) {
                    ++$deleted_count;
                }
            }
        }
        return array(
            'success' => true,
            'deleted' => $deleted_count,
            'message' => sprintf( 
                /* translators: %1$d: number of backups deleted */
                _n(
                    'Deleted %1$d old backup.',
                    'Deleted %1$d old backups.',
                    $deleted_count,
                    'wpbits-block-studio'
                ),
                $deleted_count
             ),
        );
    }

}
