<?php

/**
 * Filesystem Helper Class
 *
 * Provides a secure wrapper around WordPress Filesystem API.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */
namespace WPBitsBlockStudio;

/**
 * Filesystem_Helper class
 *
 * Handles all file operations using WordPress Filesystem API.
 *
 * @since 1.0.0
 */
class Filesystem_Helper {
    use Traits\Singleton;
    /**
     * WordPress Filesystem instance
     *
     * @var \WP_Filesystem_Base|null
     */
    private $wp_filesystem = null;

    /**
     * Initialize the filesystem helper
     *
     * @since 1.0.0
     * @return void
     */
    protected function init() {
        $this->init_filesystem();
    }

    /**
     * Initialize WordPress Filesystem API
     *
     * @since 1.0.0
     * @return bool True on success, false on failure.
     */
    private function init_filesystem() {
        if ( $this->wp_filesystem ) {
            return true;
        }
        require_once ABSPATH . 'wp-admin/includes/file.php';
        // Initialize filesystem.
        $result = WP_Filesystem();
        if ( false === $result ) {
            return false;
        }
        global $wp_filesystem;
        $this->wp_filesystem = $wp_filesystem;
        return true;
    }

    /**
     * Read file contents
     *
     * @since 1.0.0
     * @param string $file_path Path to the file.
     * @return string|false File contents on success, false on failure.
     */
    public function read_file( $file_path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $file_path ) ) {
            return false;
        }
        return $this->wp_filesystem->get_contents( $file_path );
    }

    /**
     * Read file as array of lines
     *
     * @since 1.0.0
     * @param string $file_path Path to the file.
     * @return array|false Array of lines on success, false on failure.
     */
    public function read_file_lines( $file_path ) {
        $contents = $this->read_file( $file_path );
        if ( false === $contents ) {
            return false;
        }
        return explode( "\n", $contents );
    }

    /**
     * Write content to file
     *
     * @since 1.0.0
     * @param string $file_path Path to the file.
     * @param string $content   Content to write.
     * @return bool True on success, false on failure.
     */
    public function write_file( $file_path, $content ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        // Ensure directory exists.
        $dir = dirname( $file_path );
        if ( !$this->wp_filesystem->exists( $dir ) ) {
            if ( !$this->wp_filesystem->mkdir( $dir, FS_CHMOD_DIR ) ) {
                return false;
            }
        }
        return $this->wp_filesystem->put_contents( $file_path, $content, FS_CHMOD_FILE );
    }

    /**
     * Delete a file or directory recursively
     *
     * @since 1.0.0
     * @param string $path      Path to delete.
     * @param bool   $recursive Whether to delete recursively.
     * @return bool True on success, false on failure.
     */
    public function delete( $path, $recursive = false ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $path ) ) {
            return true;
        }
        return $this->wp_filesystem->delete( $path, $recursive );
    }

    /**
     * Delete directory recursively
     *
     * @since 1.0.0
     * @param string $dir Directory path.
     * @return bool True on success, false on failure.
     */
    public function delete_directory( $dir ) {
        return $this->delete( $dir, true );
    }

    /**
     * Check if file or directory exists
     *
     * @since 1.0.0
     * @param string $path Path to check.
     * @return bool True if exists, false otherwise.
     */
    public function exists( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        return $this->wp_filesystem->exists( $path );
    }

    /**
     * Check if path is a directory
     *
     * @since 1.0.0
     * @param string $path Path to check.
     * @return bool True if directory, false otherwise.
     */
    public function is_dir( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        return $this->wp_filesystem->is_dir( $path );
    }

    /**
     * Check if path is a file
     *
     * @since 1.0.0
     * @param string $path Path to check.
     * @return bool True if file, false otherwise.
     */
    public function is_file( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        return $this->wp_filesystem->is_file( $path );
    }

    /**
     * Create directory
     *
     * @since 1.0.0
     * @param string $path Path to create.
     * @return bool True on success, false on failure.
     */
    public function mkdir( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( $this->wp_filesystem->exists( $path ) ) {
            return true;
        }
        return $this->wp_filesystem->mkdir( $path, FS_CHMOD_DIR );
    }

    /**
     * Get file modification time
     *
     * @since 1.0.0
     * @param string $file_path Path to the file.
     * @return int|false Modification time on success, false on failure.
     */
    public function filemtime( $file_path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $file_path ) ) {
            return false;
        }
        return $this->wp_filesystem->mtime( $file_path );
    }

    /**
     * List files in directory
     *
     * @since 1.0.0
     * @param string $path      Directory path.
     * @param bool   $recursive Whether to list recursively.
     * @return array|false Array of files on success, false on failure.
     */
    public function dirlist( $path, $recursive = false ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $path ) ) {
            return false;
        }
        return $this->wp_filesystem->dirlist( $path, false, $recursive );
    }

    /**
     * Check if path is writable
     *
     * @since 1.0.0
     * @param string $path Path to check.
     * @return bool True if writable, false otherwise.
     */
    public function is_writable( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $path ) ) {
            return false;
        }
        return $this->wp_filesystem->is_writable( $path );
    }

    /**
     * Copy a file
     *
     * @since 1.0.0
     * @param string $source Source file path.
     * @param string $destination Destination file path.
     * @param bool   $overwrite Whether to overwrite if destination exists.
     * @return bool True on success, false on failure.
     */
    public function copy( $source, $destination, $overwrite = false ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $source ) ) {
            return false;
        }
        return $this->wp_filesystem->copy( $source, $destination, $overwrite );
    }

    /**
     * Check if path is readable
     *
     * @since 1.0.0
     * @param string $path Path to check.
     * @return bool True if readable, false otherwise.
     */
    public function is_readable( $path ) {
        if ( !$this->init_filesystem() ) {
            return false;
        }
        if ( !$this->wp_filesystem->exists( $path ) ) {
            return false;
        }
        return $this->wp_filesystem->is_readable( $path );
    }

}
