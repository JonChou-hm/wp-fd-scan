<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Backup de archivos.
 * Usa ZipArchive si está disponible → PclZip (siempre incluido en WordPress) como fallback.
 */
class Norvis_Files {

    const MAX_FILE_SIZE = 536870912; // 512 MB

    // ── API pública ───────────────────────────────────────────────────────────

    public static function export( $dest, $scope = 'content' ) {
        $check = Norvis_Helpers::check_writable();
        if ( is_wp_error( $check ) ) return $check;
        Norvis_Status::set( 5, 'Preparando archivos…' );
        return class_exists( 'ZipArchive' )
            ? self::export_ziparchive( $dest, $scope )
            : self::export_pclzip( $dest, $scope );
    }

    public static function export_full( $dest, $scope = 'content', $label = '' ) {
        $check = Norvis_Helpers::check_writable();
        if ( is_wp_error( $check ) ) return $check;

        // 1) Dump SQL temporal
        $sql_tmp = NORVIS_STORAGE_DIR . 'norvis-db-tmp-' . time() . '.sql';
        Norvis_Status::set( 3, 'Exportando base de datos…' );
        $db_result = Norvis_DB::export( $sql_tmp );
        if ( is_wp_error( $db_result ) ) { wp_delete_file( $sql_tmp ); return $db_result; }

        Norvis_Status::set( 50, 'Comprimiendo archivos…' );
        $result = class_exists( 'ZipArchive' )
            ? self::full_ziparchive( $dest, $scope, $label, $sql_tmp )
            : self::full_pclzip( $dest, $scope, $label, $sql_tmp );

        wp_delete_file( $sql_tmp );
        return $result;
    }

    public static function extract( $zip_path, $dest_dir ) {
        wp_mkdir_p( $dest_dir );
        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            $res = $zip->open( $zip_path );
            if ( $res !== true ) return new WP_Error( 'zip_open', "ZipArchive::open falló. Código: {$res}" );
            $zip->extractTo( $dest_dir );
            $zip->close();
            return true;
        }
        return self::extract_pclzip( $zip_path, $dest_dir );
    }

    public static function get_manifest( $zip_path ) {
        if ( class_exists( 'ZipArchive' ) ) {
            $zip = new ZipArchive();
            if ( $zip->open( $zip_path ) !== true ) return null;
            $json = $zip->getFromName( 'norvis-manifest.json' );
            $zip->close();
            return $json ? json_decode( $json, true ) : null;
        }
        try {
            self::load_pclzip();
            $archive = new PclZip( $zip_path );
            $list    = $archive->listContent();
            if ( ! $list ) return null;
            foreach ( $list as $entry ) {
                if ( $entry['filename'] === 'norvis-manifest.json' ) {
                    $data = $archive->extractByIndex( $entry['index'], PCLZIP_OPT_EXTRACT_AS_STRING );
                    return ( $data && isset( $data[0]['content'] ) ) ? json_decode( $data[0]['content'], true ) : null;
                }
            }
        } catch ( Exception $e ) {}
        return null;
    }

    public static function has_zip_support() {
        if ( class_exists( 'ZipArchive' ) ) return 'ZipArchive';
        if ( file_exists( get_home_path() . 'wp-admin/includes/class-pclzip.php' ) ) return 'PclZip (fallback)';
        return false;
    }

    // ── ZipArchive ────────────────────────────────────────────────────────────

    private static function export_ziparchive( $dest, $scope ) {
        $zip = new ZipArchive();
        $res = $zip->open( $dest, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        if ( $res !== true ) return new WP_Error( 'zip_create', "ZipArchive::open falló ({$res}). Permisos en: " . NORVIS_BACKUP_DIR );

        $added = self::add_dir_to_zip( $zip, self::scope_dir( $scope ), self::scope_prefix( $scope ) );
        $zip->close();

        if ( ! file_exists( $dest ) || filesize( $dest ) === 0 ) return new WP_Error( 'zip_empty', 'El ZIP resultante está vacío.' );
        return true;
    }

    private static function full_ziparchive( $dest, $scope, $label, $sql_tmp ) {
        $zip = new ZipArchive();
        $res = $zip->open( $dest, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        if ( $res !== true ) return new WP_Error( 'zip_create', "ZipArchive::open falló ({$res})" );

        $zip->addFile( $sql_tmp, 'database/norvis-database.sql' );
        $zip->addFromString( 'norvis-manifest.json', self::manifest( $scope, $label ) );
        self::add_dir_to_zip( $zip, self::scope_dir( $scope ), self::scope_prefix( $scope ) );
        $zip->close();

        if ( ! file_exists( $dest ) || filesize( $dest ) === 0 ) return new WP_Error( 'zip_empty', 'El ZIP resultante está vacío.' );
        return true;
    }

    private static function add_dir_to_zip( ZipArchive $zip, $source, $prefix ) {
        $source   = rtrim( str_replace( '\\', '/', $source ), '/' );
        $excludes = self::get_excludes();
        $added    = 0;

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator( $source, RecursiveDirectoryIterator::SKIP_DOTS ),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ( $iterator as $item ) {
            $real  = str_replace( '\\', '/', $item->getRealPath() );
            $local = $prefix . '/' . substr( $real, strlen( $source ) + 1 );

            if ( self::is_excluded( $real, $excludes ) ) continue;

            if ( $item->isDir() ) {
                $zip->addEmptyDir( $local );
            } elseif ( $item->isFile() && $item->getSize() <= self::MAX_FILE_SIZE && is_readable( $real ) ) {
                $zip->addFile( $real, $local );
                $added++;
                if ( $added % 300 === 0 ) Norvis_Status::set( min( 92, 10 + (int)( $added / 50 ) ), "Comprimiendo… {$added} archivos" );
            }
        }
        return $added;
    }

    // ── PclZip fallback ───────────────────────────────────────────────────────

    private static function export_pclzip( $dest, $scope ) {
        self::load_pclzip();
        $source = rtrim( str_replace( '\\', '/', self::scope_dir( $scope ) ), '/' );
        self::set_pclzip_excludes( self::get_excludes() );

        $archive = new PclZip( $dest );
        $result  = $archive->create( $source,
            PCLZIP_OPT_REMOVE_PATH, $source,
            PCLZIP_OPT_ADD_PATH,    self::scope_prefix( $scope ),
            PCLZIP_CB_PRE_ADD,      'norvis_pclzip_pre_add_cb'
        );
        if ( $result === 0 ) return new WP_Error( 'pclzip_error', 'PclZip: ' . $archive->errorInfo( true ) );
        Norvis_Status::set( 95, 'Finalizando…' );
        return true;
    }

    private static function full_pclzip( $dest, $scope, $label, $sql_tmp ) {
        self::load_pclzip();
        $source = rtrim( str_replace( '\\', '/', self::scope_dir( $scope ) ), '/' );
        self::set_pclzip_excludes( self::get_excludes() );

        $archive = new PclZip( $dest );

        // Archivos del sitio
        $r1 = $archive->create( $source,
            PCLZIP_OPT_REMOVE_PATH, $source,
            PCLZIP_OPT_ADD_PATH,    self::scope_prefix( $scope ),
            PCLZIP_CB_PRE_ADD,      'norvis_pclzip_pre_add_cb'
        );
        if ( $r1 === 0 ) return new WP_Error( 'pclzip_files', 'PclZip archivos: ' . $archive->errorInfo( true ) );

        // SQL
        $r2 = $archive->add( $sql_tmp, PCLZIP_OPT_REMOVE_PATH, dirname( $sql_tmp ), PCLZIP_OPT_ADD_PATH, 'database' );
        if ( $r2 === 0 ) return new WP_Error( 'pclzip_sql', 'PclZip SQL: ' . $archive->errorInfo( true ) );

        // Manifest
        $mtmp = NORVIS_STORAGE_DIR . 'norvis-mf-' . time() . '.json';
        file_put_contents( $mtmp, self::manifest( $scope, $label ) );
        $archive->add( $mtmp, PCLZIP_OPT_REMOVE_PATH, dirname( $mtmp ) );
        wp_delete_file( $mtmp );

        Norvis_Status::set( 95, 'Finalizando…' );
        return true;
    }

    private static function extract_pclzip( $zip_path, $dest_dir ) {
        self::load_pclzip();
        $archive = new PclZip( $zip_path );
        $result  = $archive->extract( PCLZIP_OPT_PATH, $dest_dir );
        if ( $result === 0 ) return new WP_Error( 'pclzip_extract', 'PclZip extracción: ' . $archive->errorInfo( true ) );
        return true;
    }

    // ── Utilidades ────────────────────────────────────────────────────────────

    private static function load_pclzip() {
        if ( ! class_exists( 'PclZip' ) ) {
            // PclZip is a WordPress core file — get_home_path() gives the WP root path
            $path = get_home_path() . 'wp-admin/includes/class-pclzip.php';
            if ( ! file_exists( $path ) ) throw new RuntimeException( 'PclZip no encontrado. Instala la extensión ZipArchive de PHP.' );
            require_once $path;
        }
    }

    private static function set_pclzip_excludes( $excludes ) {
        $GLOBALS['norvis_pclzip_exc'] = array_map( function( $p ) {
            return rtrim( str_replace( '\\', '/', $p ), '/' );
        }, $excludes );
    }

    private static function scope_dir( $scope ) {
        switch ( $scope ) {
            // get_home_path() is the WordPress-recommended way to get the WP root in admin context
            case 'full':    return rtrim( get_home_path(), '/\\' );
            case 'uploads': return wp_upload_dir()['basedir']; // phpcs:ignore WordPress.WP.AlternativeFunctions
            // Derive plugins directory using plugin_dir_path() as recommended by WP.org
            // NORVIS_FILE = __FILE__ of main plugin → plugin_dir_path() → our plugin dir → dirname() → plugins dir
            case 'plugins': return trailingslashit( dirname( plugin_dir_path( NORVIS_FILE ) ) );
            case 'themes':  return get_theme_root(); // phpcs:ignore WordPress.WP.AlternativeFunctions
            // Derive wp-content path: parent of plugins dir (itself derived from our plugin path via plugin_dir_path)
            default:        return trailingslashit( dirname( dirname( plugin_dir_path( NORVIS_FILE ) ) ) );
        }
    }

    private static function scope_prefix( $scope ) {
        switch ( $scope ) {
            case 'full':    return 'wordpress';
            case 'uploads': return 'wp-content/uploads';
            case 'plugins': return 'wp-content/plugins'; // phpcs:ignore -- ZIP internal path prefix, not filesystem path
            case 'themes':  return 'wp-content/themes';
            default:        return 'wp-content';
        }
    }

    private static function get_excludes() {
        return array_merge( Norvis_Helpers::default_excludes(), (array) get_option( 'norvis_exclude_paths', [] ) );
    }

    private static function is_excluded( $path, $excludes ) {
        $path = str_replace( '\\', '/', $path );
        foreach ( $excludes as $ex ) {
            $ex = rtrim( str_replace( '\\', '/', $ex ), '/' );
            if ( $ex && strpos( $path, $ex ) === 0 ) return true;
        }
        return false;
    }

    private static function manifest( $scope, $label ) {
        return json_encode( [
            'plugin'      => 'Norvis Backup',
            'version'     => NORVIS_VERSION,
            'created_at'  => gmdate('Y-m-d H:i:s' ),
            'site_url'    => get_site_url(),
            'wp_version'  => get_bloginfo( 'version' ),
            'php_version' => PHP_VERSION,
            'db_name'     => DB_NAME,
            'db_prefix'   => $GLOBALS['wpdb']->prefix,
            'scope'       => $scope,
            'label'       => $label,
        ], JSON_PRETTY_PRINT );
    }

    public static function get_content_size_mb() {
        $size = 0;
        try {
            // Derive wp-content path from our plugin's directory using WP function plugin_dir_path()
            $norvis_content_dir = trailingslashit( dirname( dirname( plugin_dir_path( NORVIS_FILE ) ) ) );
            $it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $norvis_content_dir, RecursiveDirectoryIterator::SKIP_DOTS ) );
            foreach ( $it as $f ) { if ( $f->isFile() ) $size += $f->getSize(); }
        } catch ( Exception $e ) {}
        return round( $size / 1048576, 2 );
    }
}

// Callback global requerido por PclZip (debe ser función global)
if ( ! function_exists( 'norvis_pclzip_pre_add_cb' ) ) {
    function norvis_pclzip_pre_add_cb( $p_event, &$p_header ) {
        $exc  = $GLOBALS['norvis_pclzip_exc'] ?? [];
        $path = str_replace( '\\', '/', $p_header['filename'] );
        foreach ( $exc as $ex ) {
            if ( $ex && strpos( $path, $ex ) === 0 ) { $p_header['status'] = 'skip'; return 1; }
        }
        if ( isset( $p_header['size'] ) && $p_header['size'] > 536870912 ) { $p_header['status'] = 'skip'; }
        return 1;
    }
}
