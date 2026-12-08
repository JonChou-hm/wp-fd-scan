<?php

/**
 * Short-lived storage for invoice PDFs sent as email attachments.
 *
 * @package Nestero\Fakturownia\Infrastructure\Storage
 */

declare(strict_types=1);

namespace Nestero\Fakturownia\Infrastructure\Storage;

use RuntimeException;

/**
 * Writes an invoice PDF to a private, single-use directory.
 *
 * Nazwa pliku trafia do e-maila jako nazwa załącznika, więc musi zostać
 * czytelna („FV-12-2026.pdf"). Sam katalog systemowy bywa jednak wspólny dla
 * wszystkich kont na serwerze — przewidywalna ścieżka znaczyła tam, że cudza
 * strona mogła odczytać fakturę albo podłożyć własny plik pod tę nazwę.
 * Losowy katalog na jeden plik rozwiązuje oba przypadki, nie psując nazwy.
 */
final class TempPdf
{
    /**
     * Prefix of the per-file directory.
     */
    private const DIR_PREFIX = 'nestero-fakt-';

    /**
     * How long a file may stay before the hourly sweep removes it.
     *
     * Plik nie znika zaraz po wysyłce: wtyczki kolejkujące pocztę czytają
     * załącznik dopiero po zakończeniu żądania. Godzina wystarcza każdej z
     * nich, a losowy katalog 0700 chroni plik przez ten czas.
     */
    private const TTL_SECONDS = HOUR_IN_SECONDS;

    /**
     * Store the PDF and return its full path.
     *
     * @throws RuntimeException When the file cannot be written.
     */
    public static function create( string $filename, string $contents ): string
    {
        $directory = self::baseDirectory() . self::DIR_PREFIX . wp_generate_password( 20, false ) . '/';

        if ( ! wp_mkdir_p( $directory ) ) {
            throw new RuntimeException(
                esc_html__( 'Could not prepare a directory for the temporary PDF file.', 'nestero-integration-for-fakturownia' )
            );
        }

        // `wp_mkdir_p()` kopiuje uprawnienia katalogu nadrzędnego — w /tmp to
        // 1777, czyli katalog czytelny dla każdego konta na serwerze.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
        chmod( $directory, 0700 );

        $path = $directory . sanitize_file_name( $filename );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        if ( file_put_contents( $path, $contents ) === false ) {
            throw new RuntimeException(
                esc_html__( 'Could not save the temporary PDF file.', 'nestero-integration-for-fakturownia' )
            );
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod
        chmod( $path, 0600 );

        return $path;
    }

    /**
     * Directory the per-file directories are created in.
     *
     * `get_temp_dir()` na hostingu bez zapisywalnego katalogu systemowego spada
     * do `WP_CONTENT_DIR` — faktura leżałaby wtedy pod publicznym adresem. W
     * takim wypadku używamy katalogu w uploads zabezpieczonego plikami
     * `index.php` i `.htaccess`; losowa nazwa podkatalogu chroni także tam,
     * gdzie serwer nie czyta `.htaccess`.
     */
    private static function baseDirectory(): string
    {
        $temp = trailingslashit( get_temp_dir() );

        if ( ! self::isPublic( $temp ) ) {
            return $temp;
        }

        $uploads = wp_upload_dir( null, false );
        $base    = trailingslashit( (string) $uploads['basedir'] ) . 'nestero-fakt-tmp/';

        if ( wp_mkdir_p( $base ) ) {
            if ( ! file_exists( $base . 'index.php' ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                file_put_contents( $base . 'index.php', "<?php\n// Silence is golden.\n" );
            }

            if ( ! file_exists( $base . '.htaccess' ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                file_put_contents( $base . '.htaccess', "Require all denied\nDeny from all\n" );
            }
        }

        return $base;
    }

    /**
     * Whether a directory lies inside the site root or wp-content.
     *
     * Porównujemy i ścieżki podane, i rozwiązane — `wp-content` bywa
     * dowiązaniem symbolicznym poza katalog WordPressa.
     */
    private static function isPublic( string $directory ): bool
    {
        $candidates = array_filter( array( $directory, realpath( $directory ) ) );
        $roots      = array_filter(
            array(
                ABSPATH,
                realpath( ABSPATH ),
                defined( 'WP_CONTENT_DIR' ) ? WP_CONTENT_DIR : '',
                defined( 'WP_CONTENT_DIR' ) ? realpath( WP_CONTENT_DIR ) : '',
            )
        );

        foreach ( $candidates as $candidate ) {
            foreach ( $roots as $root ) {
                if ( strpos( trailingslashit( (string) $candidate ), trailingslashit( (string) $root ) ) === 0 ) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Remove every per-file directory older than the TTL.
     *
     * Woła je godzinne zadanie `nestero_fakt_sweep_temp_files`.
     */
    public static function sweep(): void
    {
        $uploads = wp_upload_dir( null, false );
        $bases   = array_unique(
            array(
                trailingslashit( get_temp_dir() ),
                trailingslashit( (string) $uploads['basedir'] ) . 'nestero-fakt-tmp/',
            )
        );
        $cutoff  = time() - self::TTL_SECONDS;

        foreach ( $bases as $base ) {
            foreach ( (array) glob( $base . self::DIR_PREFIX . '*', GLOB_ONLYDIR ) as $directory ) {
                if ( ! is_string( $directory ) || (int) filemtime( $directory ) > $cutoff ) {
                    continue;
                }

                foreach ( (array) glob( $directory . '/*' ) as $file ) {
                    if ( is_string( $file ) ) {
                        wp_delete_file( $file );
                    }
                }

                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
                rmdir( $directory );
            }
        }
    }

    /**
     * Remove the file together with its directory.
     */
    public static function cleanup( string $path ): void
    {
        if ( $path === '' ) {
            return;
        }

        if ( file_exists( $path ) ) {
            wp_delete_file( $path );
        }

        $directory = dirname( $path );

        // Kasujemy wyłącznie katalog, który sami założyliśmy.
        if ( strpos( basename( $directory ), self::DIR_PREFIX ) !== 0 || ! is_dir( $directory ) ) {
            return;
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
        rmdir( $directory );
    }
}
