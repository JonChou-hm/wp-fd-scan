<?php
/**
 * CsvExporter — synchronous CSV streaming for the free plugin.
 * Streams directly to php://output (no temp file needed for free tier).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Sanitize a CSV cell value to reduce spreadsheet formula injection.
 *
 * @param mixed $value Raw cell value.
 * @return string
 */
function umef_csv_cell_value( $value ) {
    if ( ! is_scalar( $value ) ) {
        return '';
    }
    $value = (string) $value;
    if ( $value !== '' && preg_match( '/^[=+\-@\t\r]/', $value ) ) {
        return "'" . $value;
    }
    return $value;
}

/**
 * Stream or write a CSV export.
 *
 * @param array       $config   Parsed export config (role, status, date_range…).
 * @param array       $columns  Ordered list of meta-key column slugs.
 * @param array       $headers  [ meta_key => display label ] map.
 * @param string|null $destination_path Optional absolute path; null streams to the browser.
 * @return int|void Row count when writing to a file.
 */
function umef_stream_csv( array $config, array $columns, array $headers, $destination_path = null ) {

    if ( empty( $columns ) ) {
        wp_safe_redirect( add_query_arg(
            [
                'page'        => 'userelements-member-export-for-ultimate-member',
                'umef_notice' => 'error_no_columns',
            ],
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    $to_file = is_string( $destination_path ) && $destination_path !== '';

    if ( $to_file ) {
        $out = fopen( $destination_path, 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
        if ( ! $out ) {
            return 0;
        }
    } else {
        $filename = 'um-export-' . gmdate( 'Y-m-d-His' ) . '.csv';
        while ( ob_get_level() ) {
            ob_end_clean();
        }
        header( 'Content-Type: text/csv; charset=UTF-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        $out = fopen( 'php://output', 'w' );
    }

    // UTF-8 BOM so Excel opens correctly.
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputs
    fputs( $out, "\xEF\xBB\xBF" );

    $header_row = [];
    foreach ( $columns as $col ) {
        $header_row[] = $headers[ $col ] ?? $col;
    }
    fputcsv( $out, $header_row );

    $mapper = new UMEF_FieldMapper();
    $args   = umef_build_user_query_args( $config );
    $chunk  = 500;
    $offset = 0;
    $rows   = 0;
    $max_rows = (int) UMEF_MAX_EXPORT_ROWS;

    do {
        $remaining = $max_rows - $rows;
        if ( $remaining <= 0 ) {
            break;
        }
        $args['number'] = min( $chunk, $remaining );
        $args['offset'] = $offset;
        $users = get_users( $args );

        foreach ( $users as $user ) {
            if ( $rows >= $max_rows ) {
                break 2;
            }
            $row_data = $mapper->map( $user->ID, $columns );
            $row = [];
            foreach ( $columns as $col ) {
                $row[] = umef_csv_cell_value( $row_data[ $col ] ?? '' );
            }
            fputcsv( $out, $row );
            $rows++;
        }

        $fetched = count( $users );
        $offset += $fetched;

        if ( ! $to_file ) {
            if ( ob_get_level() ) {
                ob_flush();
            }
            flush();
        }

    } while ( $fetched === (int) $args['number'] && $rows < $max_rows );

    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    fclose( $out );

    if ( $to_file ) {
        return $rows;
    }
}

