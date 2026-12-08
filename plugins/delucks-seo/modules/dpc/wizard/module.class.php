<?php

class DPC_Module_Dpc_Wizard {

    var $dpc				= null;
    var $isSubmodule		= true;
    var $moduleDirectory 	= 'wizard/';
    var $moduleTitle 		= '';
    var $optionsHook		= 'dpc-dpc-wizard';
    var $settingsFile		= false;
    var $settings			= false;
    var $translatorJs		= array();
    var $defaultsInstalled  = false;
    var $migrationInstalled = false;

    function __construct(&$dpc){
        #delete_option('dpc_wizard_done'); // reset wizard

        $this->settingsFile 		       = dirname(__FILE__) . '/settings.xml';
        $this->dpc 					       = $dpc;
        $this->moduleTitle			       = esc_html__('Backup and migration', 'delucks-seo');
        $this->settings                    = $this->dpc->getModuleSettings('dpc_wizard');
        $this->translatorJs = array(
            'unlock' 	=> esc_html__('Unlock', 'delucks-seo')
        );

        $this->dpc->registerAjaxAction('dpc_dashboard_import_metadata_csv', array($this, 'importMetadataCsv'));
        $this->dpc->registerAjaxAction('dpc_dashboard_wizard_restore', array($this, 'wizardRestore'));
        $this->dpc->registerAjaxAction('dpc_dashboard_wizard_install_master', array($this, 'wizardInstallMaster'));

        if(isset($_GET['skipWizard']) && current_user_can('manage_options')){
            update_option('dpc_wizard_done', true);
        }
        #$this->wizardCheck();
    }

    function adminSettings(){
        $this->dpc->parseSettingsByXml($this->settingsFile, 'general');
    }

    function adminSettingsHead(){
        wp_enqueue_script('dpc-wizard-settings', plugins_url( 'assets/js/settings.js', __FILE__ ), array('jquery'));
        wp_localize_script('dpc-wizard-settings', 'dpc_wizard_translator', $this->translatorJs);
        wp_enqueue_style('dpc-wizard-settings', plugins_url( 'assets/css/settings.css', __FILE__ ));
    }

    function onSaveActionAfter(){
        if(is_admin()){
            require_once(ABSPATH . 'wp-includes/pluggable.php');
            if(is_user_logged_in() && current_user_can('manage_options')){
                if(isset($_POST['dpc']) && isset($_POST['dpc']['save_wizard'])){
                    
                    $metadataSettings                      = $this->dpc->getModuleSettings('basic_metadata');
                    
                    if (isset($_POST['dpc']['dpc_dashboard']['verify']['google'])) {
                        $metadataSettings['verify']['google']  = sanitize_text_field($_POST['dpc']['dpc_dashboard']['verify']['google']);
                    }

                    if (isset($_POST['dpc']['dpc_dashboard']['verify']['bing'])) {
                        $metadataSettings['verify']['bing']    = sanitize_text_field($_POST['dpc']['dpc_dashboard']['verify']['bing']);
                    }

                    if (isset($_POST['dpc']['dpc_dashboard']['active_license'])) {
                        $licenseKey                            = sanitize_text_field($_POST['dpc']['dpc_dashboard']['active_license']);
                    }

                    /* set default titles: start */
                    $title		= get_option('blogname', '');
                    $subtitle	= get_option('blogdescription', '');

                    foreach($this->dpc->oFunctions->getLanguages() as $lang){
                        if(!isset($metadataSettings[$lang['lang_key']]) || !isset($metadataSettings[$lang['lang_key']]['title']) || !isset($metadataSettings[$lang['lang_key']]['title']['frontpage']) || empty($metadataSettings[$lang['lang_key']]['title']['frontpage'])){
                            $metadataSettings[$lang['lang_key']]['title']['frontpage'] = $subtitle;
                        }

                        if(!isset($metadataSettings[$lang['lang_key']]) || !isset($metadataSettings[$lang['lang_key']]['title']) || !isset($metadataSettings[$lang['lang_key']]['title']['website']) || empty($metadataSettings[$lang['lang_key']]['title']['website'])){
                            $metadataSettings[$lang['lang_key']]['title']['website'] = $title;
                        }

                        if(!isset($metadataSettings[$lang['lang_key']]) || !isset($metadataSettings[$lang['lang_key']]['title']) || !isset($metadataSettings[$lang['lang_key']]['title']['delimiter']) || empty($metadataSettings[$lang['lang_key']]['title']['delimiter'])){
                            $metadataSettings[$lang['lang_key']]['title']['delimiter'] = ' - ';
                        }
                    }
                    /* set default titles: end */

                    //TODO:

                    #echo "<pre>";
                    #var_dump($this->defaultsInstalled);
                    #var_dump($this->migrationInstalled);
                    #echo "</pre>";

                    #die();
                    update_option('dpc_basic_metadata', $metadataSettings);
                    $this->dpc->activateAllModules();

                    update_option('dpc_wizard_done', true);
                    array_push($this->dpc->messages, array('type' => 'success', 'text' => wp_kses(__('The wizard is now complete', 'delucks-seo'), $this->dpc->text_allowed_html)));
                }
            }
        }
    }

    function getVerifySettings(){
        $values = array('google' => '', 'bing' => '');
        $metadataSettings = $this->dpc->getModuleSettings('basic_metadata');
        if(isset($metadataSettings['verify']) && isset($metadataSettings['verify']['google'])) { $values['google'] = $metadataSettings['verify']['google']; }
        if(isset($metadataSettings['verify']) && isset($metadataSettings['verify']['bing'])) { $values['bing'] = $metadataSettings['verify']['bing']; }
        return $values;
    }

    function registerWidgets(){ }
    function adminHead(){ }
    function executeFrontendActions(){ }

    function wizardRestore(){
        // Ensure only admins with a valid nonce can restore settings
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
        }
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'dpc_dashboard_wizard_restore' ) ) {
            wp_die( esc_html__( 'Security check failed', 'delucks-seo' ), 403 );
        }

        $done = false;
        if (isset($_POST['file']['fileData']) && strlen($_POST['file']['fileData'] ?? '')) {
            // JS now uses FileReader.readAsText(), so fileData is plain JSON, no base64 or Data URI.
            $dataContent = wp_unslash($_POST['file']['fileData']);

            if (strlen($dataContent ?? '')) {
                // Backward compatibility: If the content is base64 encoded (older .dpc files), decode it first
                if ( base64_encode(base64_decode($dataContent, true)) === $dataContent ) {
                    $dataContent = base64_decode($dataContent, true);
                }

                $dpcFunctions = new DPC_Functions($this->dpc);
                $fileData = json_decode($dataContent);
                $fileData = $dpcFunctions->object2Array($fileData);
                
                if(is_array($fileData) && isset($fileData['settings'])){
                    foreach($fileData['settings'] as $moduleName => $settings){
                        $done = true;
                        update_option('dpc_'.$moduleName, $settings);
                        if(isset($fileData['status']) && isset($fileData['status'][$moduleName])){
                            update_option('dpc_status_' . $moduleName, $fileData['status'][$moduleName]);
                        }
                    }
                }
            }
        }

        if($done){
            $this->migrationInstalled = true;
            $response = array('succeed' => 1, 'messages' => array(array('type' => 'success', 'text' => esc_html__('Settings have been restored', 'delucks-seo') . '!')));
            $this->dpc->addAdminMessage('success', wp_kses(__('Settings have been restored.', 'delucks-seo'), $this->dpc->text_allowed_html));
        } else {
            $this->migrationInstalled = false;
            $response = array('succeed' => 0, 'messages' => array(array('type' => 'danger', 'text' => esc_html__('Cant restore settings. Settings file seems to be broken.', 'delucks-seo'))));
            $this->dpc->addAdminMessage('error', wp_kses(__('Cant restore settings. Settings file seems to be broken.', 'delucks-seo'), $this->dpc->text_allowed_html));
        }

        echo wp_json_encode($response);
        die();
    }


    function wizardInstallMaster(){
        // Check if the user is logged in and has the right capability
        if ( ! is_user_logged_in() || ! current_user_can('manage_options') ) {
            wp_send_json(array(
                'succeed' => 0,
                'messages' => array(
                    array(
                        'type' => 'danger',
                        'text' => esc_html__('Unauthorized access. You do not have permission to perform this action.', 'delucks-seo'),
                    )
                )
            ));
            die();
        }

        // Verify nonce for CSRF protection
        if ( ! isset($_POST['_ajax_nonce']) || ! wp_verify_nonce($_POST['_ajax_nonce'], 'dpc_dashboard_wizard_install_master') ) {
            wp_send_json(array(
                'succeed' => 0,
                'messages' => array(
                    array(
                        'type' => 'danger',
                        'text' => esc_html__('Security check failed. Please reload the page and try again.', 'delucks-seo')
                    )
                )
            ));
            die();
        }

        $done = false;
        if(is_object($importexport = $this->dpc->getModuleInstance('dpc_importexport'))){
            if($importexport->setupDefault()){
                $done = true;
            }
        }

        if($done){
            $this->defaultsInstalled = true;
            $response = array('succeed' => 1, 'messages' => array(array('type' => 'success', 'text' => esc_html__('Settings have been restored', 'delucks-seo') . '!')));
        } else {
            $this->defaultsInstalled = false;
            $response = array('succeed' => 0, 'messages' => array(array('type' => 'danger', 'text' => esc_html__('Cant restore settings. Settings file seems to be broken.', 'delucks-seo'))));
        }

        echo wp_json_encode($response);
        die();
    }
        
    function importMetadataCsv() {
        // Ensure only admins with a valid nonce can import metadata
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
        }
        if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_key( $_POST['nonce'] ), 'dpc_dashboard_import_metadata_csv' ) ) {
            wp_die( esc_html__( 'Security check failed', 'delucks-seo' ), 403 );
        }

        // Check if the file data exists
        if (!isset($_REQUEST['file']) || !isset($_REQUEST['file']['fileData'])) {
            $response = array(
                'succeed' => 0,
                'messages' => array(
                    array('type' => 'danger', 'text' => esc_html__('No file data received.', 'delucks-seo'))
                )
            );
            echo wp_json_encode($response);
            die();
        }

        // JS now uses FileReader.readAsText(), so fileData is plain CSV text, no base64 or Data URI.
        $decodedData = wp_unslash( $_REQUEST['file']['fileData'] );
        if (!$decodedData) {
            $response = array(
                'succeed' => 0,
                'messages' => array(
                    array('type' => 'danger', 'text' => esc_html__('Failed to decode file data.', 'delucks-seo'))
                )
            );
            echo wp_json_encode($response);
            die();
        }

        // Parse CSV lines
        $lines = explode("\n", $decodedData);
        if (count($lines) <= 1) {
            $response = array(
                'succeed' => 0,
                'messages' => array(
                    array('type' => 'danger', 'text' => esc_html__('The file is empty or invalid.', 'delucks-seo'))
                )
            );
            echo wp_json_encode($response);
            die();
        }

        // Define the metadata fields
        $fields = array(
            'url'                       => array('index' => 0, 'skip' => true),
            '_dpc-keyword-list'         => array('index' => 1, 'type' => 'custom', 'delimiter' => '|'),
            '_dpc-meta-title'           => array('index' => 2, 'type' => 'text'),
            '_dpc-meta-description'     => array('index' => 3, 'type' => 'text')
        );

        global $wpdb;

        // Process CSV rows
        $urlsProcessed = 0;
        $metadataImported = 0;

        foreach ($lines as $lineNumber => $line) {
            $row = str_getcsv($line, ';'); // Parse the CSV row with semicolon delimiter
            if (empty($row) || !isset($row[0])) {
                continue;
            }

            // Get the relative URL and resolve the full URL
            $relativeUrl = trim($row[$fields['url']['index']]);
            $relativeUrl = trailingslashit($relativeUrl); // Ensure trailing slash

            // Resolve post ID manually
            $postId = $this->get_post_id_from_url($relativeUrl);
            if (!$postId) {
                continue; // Skip if no matching post
            }

            $urlsProcessed++;

            // Update metadata fields
            foreach ($fields as $fieldname => $config) {
                if ((isset($config['skip']) && $config['skip']) || !isset($row[$config['index']])) {
                    continue;
                }

                $value = trim($row[$config['index']]);

                // Check if the value is empty and skip if it is
                if (empty($value) && !is_array($value)) {
                    continue; // Skip empty values (excluding arrays)
                }

                switch ($config['type']) {
                    case 'custom':
                        $values = explode($config['delimiter'], $value);
                        // Remove empty values from the array
                        $values = array_filter($values, fn($v) => !empty($v));
                        if (!empty($values)) { // Only update if there are valid values
                            update_post_meta($postId, $fieldname, $values);
                        }
                        break;

                    case 'text':
                        update_post_meta($postId, $fieldname, $value);
                        break;
                }
                $metadataImported++;
            }
        }

        // Response
        $response = array(
            'succeed' => $urlsProcessed > 0 ? 1 : 0,
            'messages' => array(
                array(
                    'type' => $urlsProcessed > 0 ? 'success' : 'danger',
                    'text' => $urlsProcessed > 0
                        ? esc_html__("Metadata imported successfully. {$urlsProcessed} URLs processed, {$metadataImported} metadata fields updated.", 'delucks-seo')
                        : esc_html__('No metadata was imported.', 'delucks-seo')
                )
            )
        );

        echo wp_json_encode($response);
        die();
    }

    /**
     * Resolve Post ID from URL using WordPress core functions.
     *
     * @param  string $relativeUrl The relative URL to resolve.
     * @return int The resolved Post ID or 0 if not found.
     */
    function get_post_id_from_url($relativeUrl)
    {
        $relativeUrl = untrailingslashit($relativeUrl); // Remove trailing slash
        $siteUrl = trailingslashit(get_site_url());
        $fullUrl = $siteUrl . ltrim($relativeUrl, '/'); // Construct full URL

        // Use WordPress function to get post ID
        $postId = url_to_postid($fullUrl);

        if (!$postId) {
            // Additional fallback: Query by post_name
            global $wpdb;
            $pathParts = explode('/', $relativeUrl);
            $slug = end($pathParts);

            if (!empty($slug)) {
                $postId = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_status = 'publish' LIMIT 1",
                        $slug
                    )
                );
            }
        }

        return $postId ? intval($postId) : 0;
    }    

    function wizardCheck(){
        if(!get_option('dpc_wizard_done') && !isset($_POST['dpc']['save_wizard'])){
            array_push($this->dpc->messages, array('type' => 'warning', 'text' => wp_kses(__('Please run our installation wizard once. As an expert or with an existing setup you can', 'delucks-seo'), $this->dpc->text_allowed_html) . ' <a href="?page=dpc-dpc&skipWizard">'. esc_html__('skip it here', 'delucks-seo') .'</a>.'));
        }
    }


}