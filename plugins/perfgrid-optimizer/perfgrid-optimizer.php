<?php
/**
 * Plugin Name: PerfGrid Optimizer
 * Description: Helper plugin for various PerfGrid Optimizer features
 * Version: 1.0.3
 * Author: PerfGrid
 * Author URI: https://perfgrid.com/
 * License: GPL2 or later
 */

defined('ABSPATH') or die('No direct access allowed');

function flush_perfgrid_htaccess($remove_rules = false) {
    if ( ! function_exists( 'get_home_path' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $result = perfgrid_insert_with_markers(
        get_home_path() . '.htaccess',
        'Perfgrid Optimizer',
        [
            '<IfModule mod_rewrite.c>',
            '  RewriteEngine On',
            '  RewriteCond %{REQUEST_FILENAME} !-f',
            '  RewriteCond %{REQUEST_FILENAME} !-d',
            '  RewriteRule ^(.+)\.([0-9\.]+)\.(js|css)$ $1.$3 [L]',
            '</IfModule>',
        ],
        $remove_rules
    );

    if ( $remove_rules ) {
        delete_option( 'perfgrid_htaccess_rules_installed' );
    } else {
        update_option( 'perfgrid_htaccess_rules_installed', (bool) $result, false );
    }

    return $result;
}

function perfgrid_insert_with_markers( $filename, $marker, $insertion, $remove_rules = false ) {
    global $wp_filesystem;

    if ( ! function_exists( 'WP_Filesystem' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    if ( ! WP_Filesystem() ) {
        return false;
    }

    if ( ! $wp_filesystem->exists( $filename ) ) {
        if ( $remove_rules ) {
            return true;
        }

        if ( ! $wp_filesystem->is_writable( dirname( $filename ) ) ) {
            return false;
        }

        $contents = '';
    } else {
        if ( ! $wp_filesystem->is_writable( $filename ) ) {
            return false;
        }

        $contents = $wp_filesystem->get_contents( $filename );

        if ( false === $contents ) {
            return false;
        }
    }

    $lines = '' === $contents ? [] : preg_split( '/\R/', rtrim( $contents, "\r\n" ) );

    if ( false === $lines ) {
        return false;
    }

    $start_marker = '# BEGIN ' . $marker;
    $end_marker   = '# END ' . $marker;

    $pre_lines        = [];
    $post_lines       = [];
    $existing_lines   = [];
    $found_marker     = false;
    $found_end_marker = false;

    foreach ( $lines as $line ) {
        if ( ! $found_marker && str_contains( $line, $start_marker ) ) {
            $found_marker = true;
            continue;
        } elseif ( ! $found_end_marker && str_contains( $line, $end_marker ) ) {
            $found_end_marker = true;
            continue;
        }

        if ( ! $found_marker ) {
            $pre_lines[] = $line;
        } elseif ( $found_marker && $found_end_marker ) {
            $post_lines[] = $line;
        } else {
            $existing_lines[] = $line;
        }
    }

    if ( $remove_rules && ! $found_marker ) {
        return true;
    }

    if ( ! $remove_rules && $existing_lines === $insertion ) {
        return true;
    }

    if ( ! $found_marker ) {
        $new_file_data = implode(
            "\n",
            array_merge(
                [ $start_marker ],
                $insertion,
                [ $end_marker ],
                $pre_lines,
                $post_lines
            )
        );
    } elseif ( $remove_rules ) {
        $new_file_data = implode(
            "\n",
            array_merge(
                $pre_lines,
                $post_lines
            )
        );
    } else {
        $new_file_data = implode(
            "\n",
            array_merge(
                $pre_lines,
                [ $start_marker ],
                $insertion,
                [ $end_marker ],
                $post_lines
            )
        );
    }

    return $wp_filesystem->put_contents(
        $filename,
        $new_file_data,
        defined( 'FS_CHMOD_FILE' ) ? FS_CHMOD_FILE : 0644
    );
}

function perfgrid_htaccess_rules_installed() {
    $installed = get_option( 'perfgrid_htaccess_rules_installed', null );

    if ( null === $installed ) {
        return true;
    }

    return (bool) $installed;
}

function flush_perfgrid_htaccess_on_activation() {
    if ( ! flush_perfgrid_htaccess(false) ) {
        return false;
    }

    update_option( 'perfgrid_optimizer_version', '1.0.3', false );

    return true;
}

register_activation_hook(__FILE__, 'flush_perfgrid_htaccess_on_activation');

function flush_perfgrid_htaccess_on_deactivation() {
    flush_perfgrid_htaccess(true);
}

register_deactivation_hook(__FILE__, 'flush_perfgrid_htaccess_on_deactivation');

function perfgrid_litespeed_css_combine_enabled() {
    static $enabled = null;

    if ( null !== $enabled ) {
        return $enabled;
    }

    if ( defined( 'LITESPEED_CONF__OPTM__CSS_COMB' ) ) {
        $enabled = filter_var( constant( 'LITESPEED_CONF__OPTM__CSS_COMB' ), FILTER_VALIDATE_BOOLEAN );

        return $enabled;
    }

    $css_combine = get_option( 'litespeed.conf.optm-css_comb', false );
    $css_combine = apply_filters( 'litespeed_conf_load_option_optm-css_comb', $css_combine );

    $enabled = defined( 'LITESPEED_GUEST_OPTM' ) || filter_var( $css_combine, FILTER_VALIDATE_BOOLEAN );

    return $enabled;
}

function perfgrid_fix_urls($src) {
    if ( ! perfgrid_htaccess_rules_installed() ) {
        return $src;
    }

    // skip autoptimize
    if(defined('AUTOPTIMIZE_PLUGIN_DIR')) {
        return $src;
    }

    // skip admin
    if(is_admin()) {
        return $src;
    }

    // skip broken urls
    if(false === wp_parse_url($src)) {
        return $src;
    }

    // check if it's a local URL
    $wp = wp_parse_url(home_url());
    $_src = wp_parse_url($src);
    if(isset($_src['host']) && $_src['host'] !== $wp['host']) {
        return $src;
    }

    $wp_path = isset($wp['path']) ? $wp['path'] : '';

    if(str_starts_with($_src['path'], $wp_path)) {
        $_src['path'] = preg_replace('|^' . $wp_path . '|', '', $_src['path']);
    }

    // get the file path from the src
    $file_path = ABSPATH . $_src['path'];
    if(file_exists($file_path)) {
        // get the file modification time
        $file_mtime = filemtime($file_path);
        // replace the version with the file modification time
        $src = preg_replace(
            '/\.(js|css)($|\?.*$)/',
            '.' . $file_mtime . '.$1',
            $src
        );
    }

    return $src;
}

function perfgrid_fix_style_urls($src) {
    if ( perfgrid_litespeed_css_combine_enabled() ) {
        return $src;
    }

    return perfgrid_fix_urls($src);
}

add_filter('script_loader_src', 'perfgrid_fix_urls');
add_filter('style_loader_src', 'perfgrid_fix_style_urls');
