<?php

/**
 * Return an array of installed plugins
 *
 * @return array
 */
function _wpcac_get_plugins() {

    require_once( ABSPATH . '/wp-admin/includes/plugin.php' );

    _wpcac_add_non_extend_plugin_support_filter();

    // Get all plugins
    $plugins = get_plugins();

    // Get the list of active plugins
    $active  = get_option( 'active_plugins', array() );

    // Delete the transient so wp_update_plugins can get fresh data
    if ( function_exists( 'get_site_transient' ) )
        delete_site_transient( 'update_plugins' );

    else
        delete_transient( 'update_plugins' );

    // Force a plugin update check
    wp_update_plugins();

    // Different versions of wp store the updates in different places
    // TODO can we depreciate
    if( function_exists( 'get_site_transient' ) && $transient = get_site_transient( 'update_plugins' ) )
        $current = $transient;

    elseif( $transient = get_transient( 'update_plugins' ) )
        $current = $transient;

    else
        $current = get_option( 'update_plugins' );

    foreach ( (array) $plugins as $plugin_file => $plugin ) {

        $new_version = isset( $current->response[$plugin_file] ) ? $current->response[$plugin_file]->new_version : null;

        if ( is_plugin_active( $plugin_file ) )
            $plugins[$plugin_file]['active'] = true;

        else
            $plugins[$plugin_file]['active'] = false;

        if ( $new_version ) {
            $plugins[$plugin_file]['latest_version'] = $new_version;
            $plugins[$plugin_file]['latest_package'] = $current->response[$plugin_file]->package;
            $plugins[$plugin_file]['slug'] = $current->response[$plugin_file]->slug;

        } else {
            $plugins[$plugin_file]['latest_version'] = $plugin['Version'];

        }

    }

    return $plugins;
}

/**
 * Update a plugin
 *
 * @access private
 * @param mixed $plugin
 * @return array
 */
function _wpcac_upgrade_plugin( $plugin ) {

    include_once ( ABSPATH . 'wp-admin/includes/admin.php' );

    if ( ! _wpcac_supports_plugin_upgrade() )
        return array( 'status' => 'error', 'error' => 'WordPress version too old for plugin upgrades' );

    _wpcac_add_non_extend_plugin_support_filter();

    // check for filesystem access
    if ( ! _wpcac_check_filesystem_access() )
        return array( 'status' => 'error', 'error' => 'The filesystem is not writable with the supplied credentials' );

    $skin = new WPCAC_Plugin_Upgrader_Skin();
    $upgrader = new Plugin_Upgrader( $skin );
    $is_active = is_plugin_active( $plugin );

    // Force a plugin update check
    wp_update_plugins();

    // Do the upgrade
    ob_start();
    $result = $upgrader->upgrade( $plugin );
    $data = ob_get_contents();
    ob_clean();

    if ( ( ! $result && ! is_null( $result ) ) || $data )
        return array( 'status' => 'error', 'error' => 'file_permissions_error' );

    elseif ( is_wp_error( $result ) )
        return array( 'status' => 'error', 'error' => $result->get_error_code() );

    if ( $skin->error )
        return array( 'status' => 'error', 'error' => $skin->error );

    // If the plugin was activited, we have to re-activate it
    if ( $is_active ) {

        // we can not use the "normal" way or lazy activating, as that requires wpcommand to be activated
        if ( strpos( $plugin, 'wpcommand' ) !== false ) {
            activate_plugin( $plugin, '', false, true );
            return array( 'status' => 'success' );
        }

        // we do a remote request to activate, as we don't want to kill any installs
        $req_body = array( 'wpcac_api_key' => $_POST['wpcac_api_key'], 'actions' => 'activate_plugin', 'plugin' => $plugin  );
        $verify_key = _WPCAC_generate_hashes($req_body);
        $req_body['wpcac_verify'] = $verify_key[0];
        $request = wp_remote_post( get_bloginfo( 'url' ), array(
            'method' => 'POST',
            'timeout' => 45,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking' => true,
            'headers' => array(),
            'body' => array( $req_body ),
            'cookies' => array()
        ));

        if ( is_wp_error( $request ) ) {
            return array( 'status' => 'error', 'error' => $request->get_error_code() );
        }

        $body = wp_remote_retrieve_body( $request );


        if ( ! $json = @json_decode( $body ) )
            return array( 'status' => 'error', 'error' => 'The plugin was updated, but failed to re-activate.' );

        $json = $json->activate_plugin;

        if ( empty( $json->status ) )
            return array( 'status' => 'error', 'error' => 'The plugin was updated, but failed to re-activate. The activation request returned no response' );

        if ( $json->status != 'success' )
            return array( 'status' => 'error', 'error' => 'The plugin was updated, but failed to re-activate. The activation request returned response: ' . $json->status );
    }

    return array( 'status' => 'success' );
}

function _wpcac_activate_plugin( $plugin ) {

    include_once ABSPATH . 'wp-admin/includes/plugin.php';

    $result = activate_plugin( $plugin );

    if ( is_wp_error( $result ) )
        return array( 'status' => 'error', 'error' => $result->get_error_code() );

    return array( 'status' => 'success' );
}

function _wpcac_install_plugin( $plugin, $args = array() ) {

    // Validate plugin slug
    if ( empty( $plugin ) ) {
        return array( 'status' => 'error', 'error' => 'Plugin slug is required' );
    }

    include_once ABSPATH . 'wp-admin/includes/admin.php';
    include_once ABSPATH . 'wp-admin/includes/upgrade.php';
    include_once ABSPATH . 'wp-includes/update.php';

    // Check for filesystem access
    if ( ! _wpcac_check_filesystem_access() )
        return array( 'status' => 'error', 'error' => 'The filesystem is not writable with the supplied credentials' );

    // Access the plugins_api() helper function
    include_once ABSPATH . 'wp-admin/includes/plugin-install.php';
    $api_args = array(
        'slug' => $plugin,
        'fields' => array( 'sections' => false )
    );
    $api = plugins_api( 'plugin_information', $api_args );

    if ( is_wp_error( $api ) ) {
        $error_message = $api->get_error_message();
        return array( 'status' => 'error', 'error' => 'Plugin not found: ' . $error_message );
    }

    $skin = new WPCAC_Plugin_Upgrader_Skin();
    $upgrader = new Plugin_Upgrader( $skin );

    // The best way to get a download link for a specific version :(
    // Fortunately, we can depend on a relatively consistent naming pattern
    if ( ! empty( $args['version'] ) && 'stable' != $args['version'] )
        $api->download_link = str_replace( $api->version . '.zip', $args['version'] . '.zip', $api->download_link );

    $result = $upgrader->install( $api->download_link );
    
    if ( is_wp_error( $result ) ) {
        $error_message = $result->get_error_message();
        return array( 'status' => 'error', 'error' => 'Installation failed: ' . $error_message );
    } else if ( ! $result ) {
        return array( 'status' => 'error', 'error' => 'Plugin installation failed for unknown reason.' );
    }

    // Check if there were any skin errors
    if ( $skin && property_exists( $skin, 'error' ) && $skin->error ) {
        return array( 'status' => 'error', 'error' => 'Installation error: ' . $skin->error );
    }

    return array( 'status' => 'success', 'message' => 'Plugin installed successfully' );
}

function _wpcac_deactivate_plugin( $plugin ) {

    include_once ABSPATH . 'wp-admin/includes/plugin.php';

    $result = deactivate_plugins( $plugin );

    if ( is_wp_error( $result ) )
        return array( 'status' => 'error', 'error' => $result->get_error_code() );

    return array( 'status' => 'success' );
}

/**
 * Uninstall a plugin on this site.
 */
function _wpcac_uninstall_plugin( $plugin ) {
    global $wp_filesystem;

    include_once ABSPATH . 'wp-admin/includes/admin.php';
    include_once ABSPATH . 'wp-admin/includes/upgrade.php';
    include_once ABSPATH . 'wp-includes/update.php';

    if ( ! _wpcac_check_filesystem_access() || ! WP_Filesystem() )
        return array( 'status' => 'error', 'error' => 'The filesystem is not writable with the supplied credentials' );

    $plugins_dir = $wp_filesystem->wp_plugins_dir();
    if ( empty( $plugins_dir ) )
        return array( 'status' => 'error', 'error' => 'Unable to locate WordPress Plugin directory.' );

    $plugins_dir = trailingslashit( $plugins_dir );

    if ( is_uninstallable_plugin( $plugin ) )
        uninstall_plugin( $plugin );

    $this_plugin_dir = trailingslashit( dirname( $plugins_dir . $plugin ) );
    // If plugin is in its own directory, recursively delete the directory.
    if ( strpos( $plugin, '/' ) && $this_plugin_dir != $plugins_dir ) //base check on if plugin includes directory separator AND that it's not the root plugin folder
        $deleted = $wp_filesystem->delete( $this_plugin_dir, true );
    else
        $deleted = $wp_filesystem->delete( $plugins_dir . $plugin );

    if ( $deleted ) {
        if ( $current = get_site_transient('update_plugins') ) {
            unset( $current->response[$plugin] );
            set_site_transient('update_plugins', $current);
        }
        return array( 'status' => 'success' );
    } else {
        return array( 'status' => 'error', 'error' => 'Plugin uninstalled, but not deleted.' );
    }

}

/**
 * Check if the site can support plugin upgrades
 *
 * @todo should probably check if we have direct filesystem access
 * @todo can we remove support for versions which don't support Plugin_Upgrader
 * @return bool
 */
function _wpcac_supports_plugin_upgrade() {

    include_once ( ABSPATH . 'wp-admin/includes/admin.php' );

    return class_exists( 'Plugin_Upgrader' );

}

function _wpcac_add_non_extend_plugin_support_filter() {
    add_filter( 'pre_set_site_transient_update_plugins', '_wpcac_add_non_extend_plugin_support' );
}

function _wpcac_add_non_extend_plugin_support( $value ) {

    foreach( $non_extend_list = _wpcac_get_non_extend_plugins_data() as $key => $anon_function ) {

        if ( ( $returned = call_user_func( $non_extend_list[$key] ) ) )
            $value->response[$returned->plugin_location] = $returned;
    }

    return $value;

}


function _wpcac_get_non_extend_plugins_data() {

    return array(
        'gravity_forms' => '_wpcac_get_gravity_form_plugin_data',
        'backupbuddy' => '_wpcac_get_backupbuddy_plugin_data',
        'tribe_events_pro' => '_wpcac_get_tribe_events_pro_plugin_data'
    );

}

function _wpcac_get_gravity_form_plugin_data() {

    if ( ! class_exists('GFCommon') || ! method_exists( 'GFCommon', 'get_version_info' ) || ! method_exists( 'RGForms', 'premium_update_push' ) )
        return false;

    $version_data  = GFCommon::get_version_info();
    $plugin_data   = reset( RGForms::premium_update_push( array() ) );

    if ( empty( $version_data['url'] ) || empty( $version_data['is_valid_key'] ) || empty( $plugin_data['new_version'] ) || empty( $plugin_data['PluginURI'] ) || empty( $plugin_data['slug'] ) )
        return false;

    return (object) array(
        'plugin_location' => $plugin_data['slug'], //Not in standard structure but don't forget to include it!
        'id'              => 999999999,
        'slug'            => 'gravityforms',
        'url'             => $plugin_data['PluginURI'],
        'package'         => $version_data['url'],
        'new_version'     => $version_data['version']
    );

}

function _wpcac_get_backupbuddy_plugin_data() {

    if ( !class_exists('pb_backupbuddy') )
        return false;

    require_once( pb_backupbuddy::plugin_path() . '/pluginbuddy/lib/updater/updater.php' );
    $preloader_class = 'pb_' . pb_backupbuddy::settings( 'slug' ) . '_updaterpreloader';
    $updater_preloader = new $preloader_class( pb_backupbuddy::settings( 'slug' ) );
    $updater_preloader->upgrader_register();
    $updater_preloader->upgrader_select();

    if ( !is_a( pb_backupbuddy::$_updater, 'pb_backupbuddy_updater' ) || !method_exists( pb_backupbuddy::$_updater, 'check_for_updates' ) )
        return false;

    $current_version = pb_backupbuddy::settings( 'version' );
    $update_data = pb_backupbuddy::$_updater->check_for_updates();

    if ( $update_data->key_status != 'ok' || version_compare( $update_data->new_version, $current_version, '<=' ) )
        return false;

    $update_data->plugin_location = plugin_basename( pb_backupbuddy::plugin_path() . '/backupbuddy.php' ); // needed in _wpcac_add_non_extend_plugin_support()

    return $update_data;

}

function _wpcac_get_tribe_events_pro_plugin_data() {

    if ( !class_exists( 'TribeEventsPro' ) || ! class_exists( 'PluginUpdateEngineChecker' ) )
        return false;

    $events = TribeEventsPro::instance();
    $updater = new PluginUpdateEngineChecker( $events->updateUrl, $events->pluginSlug, array(), plugin_basename( $events->pluginPath . 'events-calendar-pro.php' ) );
    $state = get_option( $updater->optionName );

    if ( !is_a( $state->update, 'PluginUpdateUtility' ) )
        return false;

    if ( version_compare( $state->update->version, $updater->getInstalledVersion(), '<=' ) )
        return false;

    $update_data = $state->update->toWpFormat();
    $update_data->plugin_location = $updater->pluginFile; // needed in _wpcac_add_non_extend_plugin_support()

}
