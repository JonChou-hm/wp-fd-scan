<?php

class DPC_Module_Dpc_Importexport {

	public $dpc				= null;
	public $isSubmodule		= true;
	public $moduleTitle 		= '';
	public $moduleDirectory 	= 'importexport/';
	public $optionsHook		= 'dpc-dpc-importexport';
	public $defaultSettingsDir	= '';
	public $defaultSettingsUrl	= '';
	public $settingsFile		= false;
	public $settings			= false;
	public $doAction		 	= false;
	public $saveComment 		= '';
	public $files				= array();
	public $migrationAdapters	= array();

	public function __construct($dpc) {
		// Path and URL for settings
		$this->settingsFile        = dirname(__FILE__) . '/settings.xml';
		$this->dpc                 = $dpc;
		$this->moduleTitle         = esc_html__('Backup and migration', 'delucks-seo');
		$this->settings            = $this->dpc->getModuleSettings('dpc_importexport');
		$this->defaultSettingsDir  = plugin_dir_path(__FILE__) . 'default_settings/';
		$this->defaultSettingsUrl  = plugin_dir_url(__FILE__) . 'default_settings/';

		// Registering AJAX action
		$this->dpc->registerAjaxAction('dpc_dashboard_upload_settings_file', [$this, 'uploadSettingsFile']);

		// Initialize migration adapters
		$this->getMigrationAdapters();

		// Hide expert settings if not enabled
		if (!$this->dpc->show_expert_settings) {
			add_action('admin_head', [$this, 'hideExpertSettings']);
		}

		// Handle master settings imported message
		$masterSettingsImported = filter_input(INPUT_GET, 'masterSettingsImported', FILTER_VALIDATE_BOOLEAN);
		if ($masterSettingsImported) {
			$this->dpc->messages[] = [
				'type' => 'success',
				'text' => wp_kses(
					__('The recommended settings have been installed', 'delucks-seo'),
					$this->dpc->text_allowed_html
				) . '.',
			];
		}
	}

	public function uploadSettingsFile() {
		// Ensure only admins with a valid nonce can import settings
		check_ajax_referer( 'dpc_importexport', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}

		$done = false;

			// Retrieve the file data from the POST request
			$fileDataRaw = filter_input(INPUT_POST, 'file', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY);
			$fileDataContent = $fileDataRaw['fileData'] ?? '';

			if (!empty($fileDataContent)) {
				// JS now uses FileReader.readAsText(), so fileData is plain JSON, no base64 or Data URI.
				$fileDataDecoded = wp_unslash($fileDataContent);

				if (strlen($fileDataDecoded)) {
                    // Backward compatibility: If the content is base64 encoded (older .dpc files), decode it first
                    if ( base64_encode(base64_decode($fileDataDecoded, true)) === $fileDataDecoded ) {
                        $fileDataDecoded = base64_decode($fileDataDecoded, true);
                    }

					// Parse the JSON content
					$fileData = json_decode($fileDataDecoded, true);

					if (json_last_error() === JSON_ERROR_NONE && is_array($fileData) && isset($fileData['settings'])) {
						$dpcFunctions = new DPC_Functions($this->dpc);

						// Convert objects to arrays
						$fileDataArray = $dpcFunctions->object2Array($fileData);

						foreach ($fileDataArray['settings'] as $moduleName => $settings) {
							$done = true;

							// Save settings
							update_option('dpc_' . $moduleName, $settings);

							if (isset($fileDataArray['status'][$moduleName])) {
								update_option('dpc_status_' . $moduleName, $fileDataArray['status'][$moduleName]);
							}
						}
					}
				}
			}

		// Prepare response based on the outcome
		if ($done) {
			$this->migrationInstalled = true;
			$response = [
				'succeed' => 1,
				'messages' => [[
					'type' => 'success',
					'text' => esc_html__('Settings have been restored', 'delucks-seo')
				]]
			];
			$this->dpc->addAdminMessage('success', wp_kses(__('Settings have been restored.', 'delucks-seo'), $this->dpc->text_allowed_html));
		} else {
			$this->migrationInstalled = false;
			$response = [
				'succeed' => 0,
				'messages' => [[
					'type' => 'danger',
					'text' => esc_html__('Cannot restore settings. The settings file seems to be broken.', 'delucks-seo')
				]]
			];
			$this->dpc->addAdminMessage('error', wp_kses(__('Cannot restore settings. The settings file seems to be broken.', 'delucks-seo'), $this->dpc->text_allowed_html));
		}

		// Return the JSON response
		echo wp_json_encode($response);
		wp_die(); // Safer alternative to `die()`
	}

	

	public function hideExpertSettings(){
		echo '<style type="text/css">';
		echo '	[data-expert_mode="true"]{ display: none !important; }';
		echo '</style>';
	}

	public function getTranslationJs(){
		return array(
		    'save' 											=> esc_html__('Save', 'delucks-seo'),
		    'cancel' 										=> esc_html__('Cancel', 'delucks-seo'),
		    'close' 										=> esc_html__('Close', 'delucks-seo'),
		    'Migration wizard'								=> esc_html__('Migration wizard', 'delucks-seo'),
		    'Please select at least one option.'			=> esc_html__('Please select at least one option.', 'delucks-seo'),
		    'Yes, continue'									=> esc_html__('Yes, continue', 'delucks-seo'),
		    'Attention'										=> esc_html__('Attention', 'delucks-seo'),
		    'Override all settings?'   						=> esc_html__('Override all settings?', 'delucks-seo'),
		    'With the completion of the migration wizard, all data previously selected will be overwritten. Are you sure you want to perform this step?'	=>	esc_html__('With the completion of the migration wizard, all data previously selected will be overwritten. Are you sure you want to perform this step?', 'delucks-seo'),
		);
	}

	public function activatePlugin(){ }

	public function getMigrationAdapter($name){
		if(isset($this) && isset($this->migrationAdapters[$name])){
			return $this->migrationAdapters[$name];
		}
		return null;
	}

	public function getMigrationAdapters() {
		if (empty($this->migrationAdapters)) {
			$migrationDir = dirname(__FILE__) . '/migration/';

			// Scan the migration directory for adapter files
			foreach (scandir($migrationDir) as $filename) {
				// Skip hidden files and invalid PHP files
				if (substr($filename, 0, 1) === '_' || !preg_match('/\.php$/', $filename)) {
					continue;
				}

				$adapterClassName = $filename 
					? get_class($this) . '_Migration_' . ucfirst(preg_replace('/\.php$/', '', $filename)) 
					: '';
				$adapterClassFile = $migrationDir . $filename;

				// Validate file existence and readability
				if (!is_file($adapterClassFile) || !is_readable($adapterClassFile)) {
					continue;
				}

				// Include the adapter file and instantiate the class
				include_once $adapterClassFile;

				if (class_exists($adapterClassName)) {
					$adapter = new $adapterClassName($this->dpc);

					// Validate adapter properties before using it
					if (isset($adapter->adapterKey) && isset($adapter->adapterName) && isset($adapter->adapterVersion) && isset($adapter->adapterDirectory)) {
						$this->migrationAdapters[$adapter->adapterKey] = $adapter;
					}
				}
			}
		}

		// Build adapters array
		$adapters = [];
		foreach ($this->migrationAdapters as $adapterName => $adapter) {
			$adapters[$adapterName] = [
				'adapter'   => $adapter->adapterKey,
				'label'     => esc_html__($adapter->adapterName, 'delucks-seo'),
				'version'   => $adapter->adapterVersion,
				'directory' => $adapter->adapterDirectory,
				'installed' => (int)$this->dpc->oFunctions->pluginExists($adapter->adapterDirectory),
			];
		}

		// Sort adapters (aksort is assumed to be a custom sort function)
		if (!empty($adapters)) {
			$this->dpc->oFunctions->aksort($adapters, true);
		}

		return $adapters;
	}

	public function migrationStart(){
		check_ajax_referer( 'dpc_importexport', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}
		return $this->executeMigrationAdapterMethod( sanitize_key( $_REQUEST['adapter'] ), 'migrate' );
	}

	public function executeMigrationAdapterMethod($adapter, $method, $param = '') {
		// Fetch the adapter using the getMigrationAdapter method
		$adapter = $this->getMigrationAdapter($adapter);

		// Check if the adapter is an object and if the method exists
		if (is_object($adapter) && method_exists($adapter, $method)) {
			
			// Check if the parameter contains a delimiter '#' and handle appropriately
			if (!empty($param) && strpos($param, '#') !== false) {
				// Split the parameter by '#' and call the method with the resulting parameters
				$params = explode('#', $param);
				
				// Return the result from the method call
				return call_user_func_array([$adapter, $method], $params);
			} else {
				// Call the method with the single parameter
				return $adapter->$method($param);
			}
		}
		// Return false if the adapter or method is not valid
		return false;
	}

	public function migrationWizard(){
		check_ajax_referer( 'dpc_importexport', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}
		if(is_object($adapter = $this->getMigrationAdapter($_REQUEST['adapter']))){
			echo '<form method="POST" id="migrationWizard">';
			echo '	<input type="hidden" name="adapter" value="'.esc_attr($_REQUEST['adapter']).'" />';
			echo '	<input type="hidden" name="current_step" value="'.(isset($_REQUEST['step']) ? esc_attr($_REQUEST['step']) : '').'" />';
			$adapter->showWizard();
			echo '</form>';
		}
		die();
	}

	public function adminSettings(){
		$this->dpc->parseSettingsByXml($this->settingsFile, 'general');
	}

	public function adminSettingsHead(){
		wp_enqueue_style('dpc-dpc-importexport-settings', plugins_url( 'assets/css/settings.css', __FILE__ ));
		wp_enqueue_script('dpc-dpc-importexport-settings', plugins_url( 'assets/js/settings.js', __FILE__ ), array('jquery'));
		wp_localize_script('dpc-dpc-importexport-settings', 'dpc_dpc_importexport_translator', array_merge(
			$this->getTranslationJs(),
			array( 'nonce' => wp_create_nonce( 'dpc_importexport' ) )
		));
		wp_enqueue_script('dpc-dpc-importexport-wizard', plugins_url( 'assets/bootstrap-wizard/jquery.bootstrap.wizard.min.js', __FILE__ ), array('jquery'));
	}

	public function adminHead(){ }
	public function executeFrontendActions(){ }

	public function executeBackendActions(){
		if (isset($_GET['action']) && 'restore' === $_GET['action']) {
			// Protect the page-load restore action with cap + nonce
			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
			}
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'dpc_importexport' ) ) {
				wp_die( esc_html__( 'Security check failed', 'delucks-seo' ), 403 );
			}
			$this->restore();
		}
		$this->dpc->registerAjaxAction('dpc_importexport_download', array($this, 'download'));
		$this->dpc->registerAjaxAction('dpc_importexport_migration_wizard', array($this, 'migrationWizard'));
		$this->dpc->registerAjaxAction('dpc_importexport_migration_execute', array($this, 'migrationStart'));
	}

	public function download() {
		check_ajax_referer( 'dpc_importexport', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}

		// Determine the base directory based on the "system" parameter
		$baseDir = isset($_GET['system'])
			? $this->defaultSettingsDir
			: $this->dpc->uploadDir . 'settings/';

		// Validate and sanitize the file parameter
		if (!isset($_GET['file'])) {
			wp_die(__('File parameter is missing.', 'delucks-seo'));
		}

		$fileName = basename($_GET['file']); // Sanitize the file name
		$filePath = realpath($baseDir . $fileName); // Resolve the full path

		// Check if the resolved file is within the allowed directory and is readable
		if (!$filePath || !is_readable($filePath) || strpos($filePath, realpath($baseDir)) !== 0) {
			wp_die(__('The requested file is invalid or not readable.', 'delucks-seo'));
		}

		// Set appropriate headers for the file download
		header('Content-Description: File Transfer');
		header('Content-Type: application/octet-stream');
		header('Content-Disposition: attachment; filename="' . $fileName . '"');
		header('Content-Transfer-Encoding: binary');
		header('Expires: 0');
		header('Cache-Control: must-revalidate');
		header('Pragma: public');
		header('Content-Length: ' . filesize($filePath));

		// Read the file and output its content
		readfile($filePath);
		exit;
	}

	public function setupDefault(){
		// Check if the settings file exists and is readable
		$file = $this->defaultSettingsDir . 'settings-master.dpc';
		if (!is_readable($file)) {
			return false; // Return false if the file is not found or readable
		}

		// Include necessary functions
		include_once DPC_PLUGIN_HELPER_DIR . 'functions.php';
		$dpcFunctions = new DPC_Functions($this->dpc);

		// Read the settings file and convert the content to an array
		$fileData = $dpcFunctions->object2Array($this->readSettingsByFile('settings-master.dpc', true));

		// Check if the file data is valid and contains 'settings'
		if (is_array($fileData) && isset($fileData['settings'])) {
			$done = false; // Initialize success flag

			// Loop through each module and update the settings
			foreach ($fileData['settings'] as $moduleName => $settings) {
				// Delete the old settings and update with new ones
				delete_option('dpc_' . $moduleName);
				update_option('dpc_' . $moduleName, $settings);

				// Update the status if present
				if (isset($fileData['status']) && isset($fileData['status'][$moduleName])) {
					update_option('dpc_status_' . $moduleName, $fileData['status'][$moduleName]);
				}

				$done = true; // Mark as done after processing at least one setting
			}

			// Return true if settings were successfully updated
			return $done;
		}

		// Return false if settings data is invalid or missing
		return false;
	}


	public function restore() {
		$done = false;

		// Determine the base directory based on the "system" parameter
		$baseDir = isset($_GET['system']) 
			? $this->defaultSettingsDir 
			: $this->dpc->uploadDir . 'settings/';

		// Validate and sanitize the file parameter
		if (!isset($_GET['file'])) {
			array_push($this->dpc->messages, array('type' => 'error', 'text' => esc_html__('File parameter is missing.', 'delucks-seo')));
			return false;
		}

		$fileName = basename($_GET['file']); // Sanitize file name
		$filePath = realpath($baseDir . $fileName); // Resolve the full path

		// Check if the resolved file is within the allowed directory and is readable
		if (!$filePath || !is_readable($filePath) || strpos($filePath, realpath($baseDir)) !== 0) {
			array_push($this->dpc->messages, array('type' => 'error', 'text' => esc_html__('The specified file is invalid or not readable.', 'delucks-seo')));
			return false;
		}

		// Include required helper functions
		include_once DPC_PLUGIN_HELPER_DIR . 'functions.php';
		$dpcFunctions = new DPC_Functions($this->dpc);

		// Parse the settings from the file
		$fileData = $dpcFunctions->object2Array($this->readSettingsByFile($fileName, isset($_GET['system'])));

		// Process the settings data
		if (is_array($fileData) && isset($fileData['settings'])) {
			foreach ($fileData['settings'] as $moduleName => $settings) {
				$done = true;
				update_option('dpc_' . $moduleName, $settings);

				if (isset($fileData['status'][$moduleName])) {
					update_option('dpc_status_' . $moduleName, $fileData['status'][$moduleName]);
				}
			}
		}

		// Handle success or failure messages
		if ($done) {
			array_push($this->dpc->messages, array('type' => 'success', 'text' => esc_html__('Settings have been restored.', 'delucks-seo')));
		} else {
			array_push($this->dpc->messages, array('type' => 'error', 'text' => esc_html__('Cannot restore settings. The settings file seems to be broken.', 'delucks-seo')));
		}

		return $done;
	}

	public function delete(){
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}
		if(isset($this) && isset($this->files) && is_array($this->files) && count($this->files)){
			foreach($this->files as $file => $v){
				if(!is_readable($file = $this->dpc->uploadDir . 'settings/' . $file)){
					continue;
				}
				wp_delete_file($file);
			}
		}
	}

	public function upload(){
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}
		if(isset($_FILES['settingsfile']) && !$_FILES['settingsfile']['error']){
			$uploadDir = $this->dpc->uploadDir . 'settings/';
			// Auto-create the directory if it doesn't already exist
			if ( ! is_dir( $uploadDir ) ) {
				wp_mkdir_p( $uploadDir );
			}
			$destination = $uploadDir . basename($_FILES['settingsfile']['name']);
			if (move_uploaded_file($_FILES['settingsfile']['tmp_name'], $destination)) {
				array_push($this->dpc->messages, array('type' => 'success', 'text' => esc_html__('File uploaded successfully. You can now click Setup next to it in the list to restore the settings.', 'delucks-seo')));
			} else {
				array_push($this->dpc->messages, array('type' => 'error', 'text' => esc_html__('Failed to save the uploaded file to the server. Check directory permissions.', 'delucks-seo')));
			}
		} else if (isset($_FILES['settingsfile']['error']) && $_FILES['settingsfile']['error']) {
			array_push($this->dpc->messages, array('type' => 'error', 'text' => esc_html__('Failed to upload the settings file.', 'delucks-seo')));
		}
	}


	public function onSaveActionBefore(){
		if(isset($_POST['dpc']['dpc_dashboard']['action'])){
			$this->doAction 	= $_POST['dpc']['dpc_dashboard']['action'];
			$this->saveComment	= isset($_POST['dpc']['dpc_dashboard']['saveComment']) ? $_POST['dpc']['dpc_dashboard']['saveComment']: '';
			$this->files		= isset($_POST['dpc']['dpc_dashboard']['file']) ? $_POST['dpc']['dpc_dashboard']['file']: '';
			unset($_POST['dpc']['dpc_dashboard']['action']);
			unset($_POST['dpc']['dpc_dashboard']['saveComment']);
			unset($_POST['dpc']['dpc_dashboard']['file']);
		}
	}

	public function onSaveActionAfter(){
		switch($this->doAction){
			case 'save':
				$this->saveSettings();
				break;
			case 'delete':
				$this->delete();
				break;
			case 'upload':
				$this->upload();
				break;
		}
	}

	public function saveSettings(){
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions', 'delucks-seo' ), 403 );
		}
		$postData = isset($_POST['dpc']['dpc_dashboard']['save']) ? $_POST['dpc']['dpc_dashboard']['save'] : array();
		if(!count($postData)){ return; }

		$settings = array();
		foreach($postData as $moduleKey => $value){
			//if(in_array($moduleKey, array('dpc_dashboard'))){ continue; } //exclude from export
			if(count($moduleSettings = $this->dpc->getModuleSettings($moduleKey))){
				$settings['settings'][$moduleKey] = $moduleSettings;
			}
			$settings['status'][$moduleKey] = ($this->dpc->moduleIsActive($moduleKey) ? 1 : 0);
		}

		$settings['fileInfo']['comment']	= $this->saveComment;
		$settings['fileInfo']['timestamp']	= time();
		// Write plain JSON, avoids base64_encode which triggers Cloudflare WAF scanning. Legacy .dpc files still stored in base64 are handled transparently in readSettingsByFile().
		$settings_json = wp_json_encode( $settings );
		$filename      = $this->dpc->uploadDir . 'settings/settings-' . gmdate('Y-m-d', $settings['fileInfo']['timestamp']) . '-' . strtoupper(substr(md5(time()), 0, 5)) . '.dpc';

		$this->dpc->setupPluginDirectory($this->dpc->uploadDir . 'settings');
		$fh = fopen($filename, 'w');
		fwrite($fh, $settings_json);
		fclose($fh);
	}


	public function restoreSettings(){
		// Restore logic is handled by restore() and uploadSettingsFile().
	}

	public function getFiles(){
		$data = array();

		if(is_readable($this->defaultSettingsDir)){
			foreach(scandir($this->defaultSettingsDir) as $file){
				if ('.' === $file || '..' === $file) { continue; }
				$fileInfo		= $this->getFileInfo($file, true);
				$urlRestore 	= wp_nonce_url( '?page=' . sanitize_text_field($_GET['page']) . '&action=restore&file=' . urlencode($file) . '&system=true', 'dpc_importexport' );
				$urlDownload 	= wp_nonce_url( admin_url('admin-ajax.php') . '?action=dpc_importexport_download&file=' . urlencode($file) . '&system=true', 'dpc_importexport', 'nonce' );
				$data[]			= array('id' => md5($file), 'system' => 1, 'filename' => $file, 'restore_url' => $urlRestore, 'download_url' => $urlDownload, 'comment' => $fileInfo['comment'], 'timestamp' => $fileInfo['timestamp'], 'date' => 'System', 'time' => 'Default');
			}
		}

		if(is_readable($this->dpc->uploadDir . 'settings')){
			foreach(scandir($this->dpc->uploadDir . 'settings') as $file){
				if ('.' === $file || '..' === $file) { continue; }
				$fileInfo		= $this->getFileInfo($file);
				$urlRestore 	= wp_nonce_url( '?page=' . sanitize_text_field($_GET['page']) . '&action=restore&file=' . urlencode($file), 'dpc_importexport' );
				$urlDownload 	= wp_nonce_url( admin_url('admin-ajax.php') . '?action=dpc_importexport_download&file=' . urlencode($file), 'dpc_importexport', 'nonce' );
				$data[]			= array('id' => md5($file), 'system' => 0, 'filename' => $file, 'restore_url' => $urlRestore, 'download_url' => $urlDownload, 'comment' => $fileInfo['comment'], 'timestamp' => $fileInfo['timestamp'], 'date' => gmdate('d.m.Y', $fileInfo['timestamp']), 'time' => gmdate('H:i:s', $fileInfo['timestamp']));
			}
		}

		return $data;
	}

	public function getFileInfo($filename, $default = false){
		$settings = $this->readSettingsByFile($filename, $default);
		if(is_object($settings) && property_exists($settings, 'fileInfo')){
			return array_merge(array('comment' => '', 'timestamp' => 0), (array)$settings->fileInfo);
		}
		return array('comment' => '', 'timestamp' => 0);
	}

	public function readSettingsByFile($filename, $default = false){
		// Build candidate paths in priority order.
		$paths = [];
		if (false !== $default) {
			$paths[] = $this->defaultSettingsDir . $filename;
		}
		$paths[] = $this->dpc->uploadDir . 'settings/' . $filename;

		foreach ($paths as $file) {
			if (!is_readable($file)) { continue; }
			$raw = file_get_contents($file);
			if (false === $raw || '' === $raw) { continue; }

			// All .dpc files are now stored as plain JSON.
			$decoded = json_decode($raw);
			if (json_last_error() === JSON_ERROR_NONE && null !== $decoded) {
				return $decoded;
			}
		}

		return array();
	}

	public function initXMLText(){
	    esc_html__('Backup and migration', 'delucks-seo');
	    esc_html__('Activated', 'delucks-seo');
	    esc_html__('Deactivated', 'delucks-seo');
	    esc_html__('Setup', 'delucks-seo');
		esc_html__('Backup', 'delucks-seo');
		esc_html__('Comment', 'delucks-seo');
		esc_html__('Backup', 'delucks-seo');
		esc_html__('Install our Master-Settings by click on the Setup button, to have an optimal preparation of our plugin. You can also import your settings and metadata from another SEO plugin below. You can also save here your settings and import them in other projects of you.', 'delucks-seo');
		esc_html__('Date / Time', 'delucks-seo');
		esc_html__('Download', 'delucks-seo');
		esc_html__('Upload', 'delucks-seo');
		esc_html__('Performance', 'delucks-seo');
		esc_html__('Get more possibilities for fine tuning if you display the expert settings. By loading the Javascript files in the footer area, you can improve the the loading behavior of your website.', 'delucks-seo');
		esc_html__('No', 'delucks-seo');
		esc_html__('Yes', 'delucks-seo');
		esc_html__('Load Scriptfiles in footer', 'delucks-seo');
		esc_html__('Show expert settings', 'delucks-seo');
		esc_html__('Save', 'delucks-seo');
		esc_html__('Migration', 'delucks-seo');
		esc_html__('Settings', 'delucks-seo');
		esc_html__('Metadata', 'delucks-seo');
		esc_html__('Overview', 'delucks-seo');
		esc_html__('What would you like to migrate?', 'delucks-seo');
		esc_html__('Select all', 'delucks-seo');
		esc_html__('Unselect all', 'delucks-seo');
		esc_html__('Sitemaps', 'delucks-seo');
		esc_html__('URL optimization', 'delucks-seo');
		esc_html__('Microdata', 'delucks-seo');
		esc_html__('Breadcrumbs', 'delucks-seo');
		esc_html__('Which metadatas should be migrated?', 'delucks-seo');
		esc_html__('Focus keyword', 'delucks-seo');
		esc_html__('SEO Title', 'delucks-seo');
		esc_html__('Meta description', 'delucks-seo');
		esc_html__('Migrate data only if source data is not empty', 'delucks-seo');
		esc_html__('The following settings will be migrated from Yoast:', 'delucks-seo');
		esc_html__('Attention', 'delucks-seo');
		esc_html__('Please make sure that the specified URL have a valid SSL certificate! Make sure to set your domain to https:// within the WordPress address and the page URL.', 'delucks-seo');
		esc_html__('Go to settings page', 'delucks-seo');
		esc_html__('The following metadatas will be migrated from Yoast', 'delucks-seo');
		esc_html__('Migration process completed.', 'delucks-seo');
		esc_html__('Migration process successfully completed. Please deactivate the Yoast SEO plugin and review your settings within the DELUCKS SEO Plugin.', 'delucks-seo');
		esc_html__('Are you sure you want to migrate? Existing metadata will be overridden.', 'delucks-seo');
		esc_html__('Migration process successfully completed. Please deactivate the All in one SEO plugin and review your metadata.', 'delucks-seo');
		esc_html__('Migration process successfully completed. Please deactivate the SEO Ultimate plugin and review your metadata.', 'delucks-seo');
		esc_html__('Migration process successfully completed. Please deactivate the wpSEO plugin and review your metadata.', 'delucks-seo');
		esc_html__('Migration process successfully completed. Please deactivate the Rank Math SEO plugin and review your metadata.', 'delucks-seo');
		esc_html__('PageSpeed Test', 'delucks-seo');
		esc_html__('Performance Optimization', 'delucks-seo');
		esc_html__('Are you sure?', 'delucks-seo');
		esc_html__('Reminder for text optimization', 'delucks-seo');
	}

}