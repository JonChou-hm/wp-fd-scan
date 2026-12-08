<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Norvis_Restore {

    // ── API pública ───────────────────────────────────────────────────────────

    /**
     * Restauración chunked — soporta archivos grandes sin timeout.
     * Cada llamada procesa ~18s y devuelve estado para continuar.
     */
    public static function restore_chunked( $file_path, $opts = [], $resume_key = null ) {
        $opts = array_merge( [ 'restore_db' => true, 'restore_files' => true ], $opts );
        $ext  = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );

        Norvis_Log::info( "restore_chunked ext:{$ext} | resume:" . ( $resume_key ?: 'inicio' ) );

        if ( ! file_exists( $file_path ) ) {
            Norvis_Log::error( "Archivo no existe: {$file_path}" );
            return new WP_Error( 'not_found', 'Archivo de backup no encontrado.' );
        }

        if ( $ext === 'sql' ) {
            Norvis_Status::set( 5, 'Restaurando base de datos…' );
            $result = Norvis_DB::import_chunked( $file_path, $resume_key );
            if ( is_wp_error( $result ) ) return $result;
            if ( $result['done'] === false ) {
                return array_merge( $result, [ 'filename' => basename( $file_path ) ] );
            }
            return [ 'done' => true ];
        }

        if ( $ext === 'zip' ) {
            return self::restore_zip_chunked( $file_path, $opts, $resume_key );
        }

        return new WP_Error( 'unsupported', 'Formato no soportado. Usa .zip o .sql' );
    }

    /**
     * Compatibilidad con llamadas directas (scheduler, tests).
     * Llama restore_chunked en bucle hasta completar.
     */
    public static function restore( $file_path, $opts = [] ) {
        $result = self::restore_chunked( $file_path, $opts, null );
        if ( is_wp_error( $result ) ) return $result;
        if ( isset( $result['done'] ) && $result['done'] ) return true;

        $key      = $result['key'] ?? null;
        $attempts = 0;
        while ( $key && $attempts < 200 ) {
            $result = self::restore_chunked( $file_path, $opts, $key );
            if ( is_wp_error( $result ) ) return $result;
            if ( isset( $result['done'] ) && $result['done'] ) return true;
            $key = $result['key'] ?? null;
            $attempts++;
        }
        return true;
    }

    /**
     * Importar archivo subido por el usuario.
     */
    public static function import_upload( $file ) {
        $ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
        if ( ! in_array( $ext, array( 'zip', 'sql' ), true ) ) {
            return new WP_Error( 'invalid_type', 'Only .zip and .sql files are allowed.' );
        }
        if ( UPLOAD_ERR_OK !== $file['error'] ) {
            $errors = array(
                UPLOAD_ERR_INI_SIZE   => 'File too large (php.ini)',
                UPLOAD_ERR_FORM_SIZE  => 'File too large (form)',
                UPLOAD_ERR_PARTIAL    => 'Partial upload',
                UPLOAD_ERR_NO_FILE    => 'No file',
                UPLOAD_ERR_NO_TMP_DIR => 'No tmp directory',
                UPLOAD_ERR_CANT_WRITE => 'Cannot write',
                UPLOAD_ERR_EXTENSION  => 'Blocked by extension',
            );
            $msg = isset( $errors[ $file['error'] ] ) ? $errors[ $file['error'] ] : 'Unknown error (' . $file['error'] . ')';
            Norvis_Log::error( "Upload error: {$msg}" );
            return new WP_Error( 'upload_error', "Upload error: {$msg}" );
        }

        // Use WordPress sideload API for secure file handling
        if ( ! function_exists( 'wp_handle_sideload' ) ) {
            require_once get_home_path() . 'wp-admin/includes/file.php';
        }

        // Temporarily allow our file types
        add_filter( 'upload_mimes',              array( __CLASS__, 'allow_backup_mimes' ) );
        add_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'fix_backup_filetype' ), 10, 4 );

        $result = wp_handle_sideload( $file, array( 'test_form' => false ) );

        remove_filter( 'upload_mimes',              array( __CLASS__, 'allow_backup_mimes' ) );
        remove_filter( 'wp_check_filetype_and_ext', array( __CLASS__, 'fix_backup_filetype' ), 10 );

        if ( isset( $result['error'] ) ) {
            Norvis_Log::error( "wp_handle_sideload error: " . $result['error'] );
            return new WP_Error( 'sideload_fail', $result['error'] );
        }

        // Move from WP uploads to our secure backup directory using WP_Filesystem
        $src  = $result['file'];
        $dest = NORVIS_BACKUP_DIR . 'norvis-import-' . gmdate( 'Y-m-d_H-i-s' ) . '.' . $ext;

        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once get_home_path() . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        if ( ! $wp_filesystem->move( $src, $dest, true ) ) {
            // Fallback: copy + delete
            if ( $wp_filesystem->copy( $src, $dest, true ) ) {
                wp_delete_file( $src );
            } else {
                wp_delete_file( $src );
                return new WP_Error( 'move_fail', 'Could not move file to backup directory.' );
            }
        }

        Norvis_Log::info( "File imported: " . basename( $dest ) . ' (' . Norvis_Helpers::size_format( filesize( $dest ) ) . ')' );
        return $dest;
    }

    /**
     * Allow backup MIME types during upload.
     *
     * @param array $mimes Allowed MIME types.
     * @return array
     */
    public static function allow_backup_mimes( $mimes ) {
        $mimes['sql'] = 'application/sql';
        $mimes['zip'] = 'application/zip';
        return $mimes;
    }

    /**
     * Fix filetype detection for backup files.
     *
     * @param array  $data     Filetype data.
     * @param string $file     Full path to the file.
     * @param string $filename The name of the file.
     * @param array  $mimes    Key is the file extension with value as the mime type.
     * @return array
     */
    public static function fix_backup_filetype( $data, $file, $filename, $mimes ) {
        $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
        if ( 'sql' === $ext ) {
            $data['ext']  = 'sql';
            $data['type'] = 'application/sql';
        } elseif ( 'zip' === $ext ) {
            $data['ext']  = 'zip';
            $data['type'] = 'application/zip';
        }
        return $data;
    }

    // ── Implementación privada ────────────────────────────────────────────────

    private static function restore_zip_chunked( $zip_path, $opts, $resume_key ) {
        $state_key = 'norvis_rzip_' . substr( md5( $zip_path ), 0, 12 );

        // Recuperar o crear estado
        if ( $resume_key ) {
            $state = get_transient( $state_key );
            if ( ! $state ) {
                Norvis_Log::error( "Transient expirado: {$state_key}" );
                return new WP_Error( 'state_lost', 'La sesión de restauración expiró. Inicia de nuevo.' );
            }
        } else {
            // Primera llamada: extraer ZIP
            $tmp = NORVIS_STORAGE_DIR . 'restore-' . time() . '/';
            wp_mkdir_p( $tmp );

            Norvis_Log::info( "Extrayendo ZIP → {$tmp}" );
            Norvis_Status::set( 5, 'Extrayendo backup…' );

            $extract = Norvis_Files::extract( $zip_path, $tmp );
            if ( is_wp_error( $extract ) ) {
                self::cleanup_tmp( $tmp );
                return $extract;
            }

            $contents = glob( $tmp . '*' ) ?: [];
            Norvis_Log::info( 'ZIP extraído. Contenido: ' . implode( ', ', array_map( 'basename', $contents ) ) );

            $state = [
                'tmp'    => $tmp,
                'phase'  => 'db',
                'db_key' => null,
                'opts'   => $opts,
            ];
            set_transient( $state_key, $state, HOUR_IN_SECONDS );
        }

        $tmp  = $state['tmp'];
        $opts = $state['opts'];

        // ── Fase BD ───────────────────────────────────────────────────────────
        if ( $state['phase'] === 'db' && $opts['restore_db'] ) {
            $sql_files = glob( $tmp . 'database/*.sql' ) ?: [];
            Norvis_Log::info( 'SQL encontrados: ' . ( empty( $sql_files ) ? 'ninguno' : implode( ', ', array_map( 'basename', $sql_files ) ) ) );

            if ( ! empty( $sql_files ) ) {
                Norvis_Status::set( 15, 'Restaurando base de datos…' );
                $result = Norvis_DB::import_chunked( $sql_files[0], $state['db_key'] );

                if ( is_wp_error( $result ) ) {
                    self::cleanup_tmp( $tmp );
                    delete_transient( $state_key );
                    return $result;
                }

                if ( $result['done'] === false ) {
                    $state['db_key'] = $result['key'];
                    set_transient( $state_key, $state, HOUR_IN_SECONDS );
                    return [
                        'done'       => false,
                        'key'        => 'zip_db',
                        'resume_key' => 'zip_continue',
                        'percent'    => $result['percent'],
                        'state_key'  => $state_key,
                    ];
                }

                Norvis_Log::info( 'BD completada. Queries=' . $result['queries'] . ' Errores=' . $result['errors'] );
            } else {
                Norvis_Log::warn( 'No hay SQL en database/ — BD omitida.' );
            }

            $state['phase'] = 'files';
            set_transient( $state_key, $state, HOUR_IN_SECONDS );
        }

        // ── Fase Archivos ─────────────────────────────────────────────────────
        if ( $state['phase'] === 'files' && $opts['restore_files'] ) {
            Norvis_Status::set( 80, 'Restaurando archivos…' );
            foreach ( [ 'wp-content', 'wordpress' ] as $dir_name ) {
                $src = $tmp . $dir_name;
                if ( is_dir( $src ) ) {
                    // get_home_path() = WP root, dirname×2 of plugin_dir_path = wp-content
                    $norvis_content_path = dirname( dirname( plugin_dir_path( NORVIS_FILE ) ) );
                    $dst = ( $dir_name === 'wordpress' ) ? rtrim( get_home_path(), '/' ) : $norvis_content_path;
                    Norvis_Log::info( "Copiando {$dir_name} → {$dst}" );
                    $r = self::copy_dir( $src, $dst );
                    if ( is_wp_error( $r ) ) {
                        Norvis_Log::error( 'Copia falló: ' . $r->get_error_message() );
                    } else {
                        Norvis_Log::info( 'Archivos restaurados OK.' );
                    }
                    break;
                }
            }
        }

        // ── Completado ────────────────────────────────────────────────────────
        self::cleanup_tmp( $tmp );
        delete_transient( $state_key );
        Norvis_Status::set( 99, 'Finalizando…' );
        Norvis_Log::info( 'Restauración ZIP completada.' );

        return [ 'done' => true ];
    }

    private static function copy_dir( $src, $dst ) {
        $src = rtrim( str_replace( '\\', '/', $src ), '/' );
        $dst = rtrim( str_replace( '\\', '/', $dst ), '/' );
        if ( ! is_dir( $src ) ) return new WP_Error( 'no_src', "Directorio no existe: {$src}" );
        wp_mkdir_p( $dst );

        $count = 0;
        try {
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $src, RecursiveDirectoryIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ( $iter as $item ) {
                $target = $dst . '/' . substr( str_replace( '\\', '/', $item->getRealPath() ), strlen( $src ) + 1 );
                if ( $item->isDir() ) {
                    wp_mkdir_p( $target );
                } else {
                    @copy( $item->getRealPath(), $target );
                    $count++;
                    if ( $count % 500 === 0 ) {
                        Norvis_Status::set( min( 95, 80 + (int)( $count / 300 ) ), "Copiando archivos… {$count}" );
                        Norvis_Log::debug( "  {$count} archivos copiados" );
                    }
                }
            }
        } catch ( Exception $e ) {
            Norvis_Log::error( 'copy_dir excepción: ' . $e->getMessage() );
        }
        Norvis_Log::info( "  Total copiados: {$count}" );
        return true;
    }

    private static function cleanup_tmp( $dir ) {
        if ( ! is_dir( $dir ) ) return;

        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once get_home_path() . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        try {
            $iter = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS ),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ( $iter as $item ) {
                if ( $item->isDir() ) {
                    $wp_filesystem->rmdir( $item->getRealPath() );
                } else {
                    wp_delete_file( $item->getRealPath() );
                }
            }
        } catch ( Exception $e ) {
            Norvis_Log::warn( "cleanup_tmp: " . $e->getMessage() );
        }
        $wp_filesystem->rmdir( $dir );
    }
}
