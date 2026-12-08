<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly

	/* QR code pairing and REST API used by the Endless Posts Navigation mobile app */

	if ( ! class_exists( 'QRcode' ) ) {
		require_once EPN_DIR . 'io/phpqrcode/phpqrcode.php';
	}

	/**
	 * How the app pairing works:
	 *
	 * 1. An administrator opens the QR code on the plugin settings screen (AJAX, capability + nonce protected).
	 *    A random one-time secret is generated, only its keyed hash is stored, and it expires after QR_TTL seconds.
	 * 2. The app scans the code and sends the secret to the "authentication" route. If it is valid (and still unused)
	 *    the app receives a random login key. Only a keyed hash of that key is stored.
	 * 3. The app sends the login key with every call to "read_epn_settings" and "update_epn_settings".
	 *    Administrators may call these routes with a regular REST nonce instead.
	 *
	 * All the app sessions can be revoked from the settings screen.
	 */
	class EPN_QR_Code_Settings
	{
		const QR_TTL       = 120; // seconds the QR code stays valid
		const MAX_KEYS     = 10;  // maximum number of paired app sessions kept
		const MAX_FAILURES = 10;  // failed pairing attempts allowed in a row

		private $rest_api_url;

		function __construct($rest_api_url)
		{
			$this->rest_api_url = $rest_api_url;
			$this->execute_settings_api();
		}

		/* ---------- helpers ---------- */

		private function hash_value($value){

			return hash_hmac('sha256', (string) $value, wp_salt('auth'));

		}

		private function random_token(){

			try {
				return bin2hex(random_bytes(16));
			} catch (Exception $e) {
				return wp_generate_password(32, false, false);
			}

		}

		/**
		 * Checks the one-time QR secret and consumes it.
		 */
		private function consume_qr_secret($secret){

			if(!is_string($secret) || '' === $secret){
				return false;
			}

			$stored = get_option('epn_qrcode_hash');

			if(!is_array($stored) || empty($stored['epn_qrcode_hash']) || empty($stored['epn_qrcode_hash_time'])){
				return false;
			}

			if(time() > (int) $stored['epn_qrcode_hash_time']){
				delete_option('epn_qrcode_hash');
				return false;
			}

			if(!hash_equals((string) $stored['epn_qrcode_hash'], $this->hash_value($secret))){
				return false;
			}

			// single use: only the request that really deletes the option wins
			return delete_option('epn_qrcode_hash');

		}

		private function issue_login_key(){

			$key  = $this->random_token();
			$keys = get_option('epn_app_keys');
			$keys = (is_array($keys) ? $keys : array());

			$keys[$this->hash_value($key)] = time();

			arsort($keys);
			$keys = array_slice($keys, 0, self::MAX_KEYS, true);

			update_option('epn_app_keys', $keys, false);

			return $key;

		}

		private function is_valid_login_key($key){

			if(!is_string($key) || '' === $key){
				return false;
			}

			$keys = get_option('epn_app_keys');

			if(!is_array($keys) || empty($keys)){
				return false;
			}

			$hash  = $this->hash_value($key);
			$valid = false;

			foreach(array_keys($keys) as $stored){
				if(hash_equals((string) $stored, $hash)){
					$valid = true;
				}
			}

			return $valid;

		}

		/**
		 * REST permission: administrators (REST nonce) or an app holding a valid login key.
		 */
		public function permission_app($request){

			if(current_user_can('manage_options')){
				return true;
			}

			return $this->is_valid_login_key($request->get_param('login_key'));

		}

		/* ---------- REST API ---------- */

		function api_read_settings($request){

			$epn_settings = wp_parse_args(get_option('epn_settings'), epn_default_settings());

			return new WP_REST_Response($epn_settings);

		}

		function register_api_read_settings(){

			register_rest_route( $this->rest_api_url, '/read_epn_settings', array(

				'methods'             => 'POST',

				'callback'            => array($this, 'api_read_settings'),

				'permission_callback' => array($this, 'permission_app'),

			));

		}

		function api_update_settings($request){

			$update_epn_settings = array(

				'writeSettingsStatus' => 'Not OK',

			);

			$epn_settings = $request->get_param('jsonSettings');

			if(is_string($epn_settings) && '' !== $epn_settings){
				$epn_settings = json_decode($epn_settings, true);
			}

			if(is_array($epn_settings) && !empty($epn_settings)){

				$current = get_option('epn_settings');
				$current = (is_array($current) ? $current : array());
				$new     = epn_sanitize_settings($epn_settings, $current);

				if($new == $current || update_option('epn_settings', $new)){

					$update_epn_settings['writeSettingsStatus'] = 'done';

				}

			}

			return new WP_REST_Response($update_epn_settings);

		}

		function register_api_update_settings() {

			register_rest_route( $this->rest_api_url, '/update_epn_settings', array(

				'methods'             => 'POST',

				'callback'            => array($this, 'api_update_settings'),

				'permission_callback' => array($this, 'permission_app'),

			));

		}

		function qrhash_authentication_settings($request){

			$result_array = array(

				"request_status" => "rejected",

				"login_key"      => "null",

				"settings_name"  => "null"

			);

			$failures = (int) get_transient('epn_auth_fails');

			if($failures < self::MAX_FAILURES){

				if($this->consume_qr_secret($request->get_param('qr_hash'))){

					delete_transient('epn_auth_fails');

					$result_array["request_status"] = "active";
					$result_array["login_key"]      = $this->issue_login_key();
					$result_array["settings_name"]  = get_bloginfo();

				}else{

					set_transient('epn_auth_fails', $failures + 1, 10 * MINUTE_IN_SECONDS);

				}

			}

			return new WP_REST_Response($result_array);

		}

		function register_qrhash_authentication_settings() {

			// Public by design: the app has no WordPress account yet. It is protected by the one-time QR secret.
			register_rest_route( $this->rest_api_url, '/authentication', array(

				'methods'             => 'POST',

				'callback'            => array($this, 'qrhash_authentication_settings'),

				'permission_callback' => '__return_true',

			));

		}

		private function execute_settings_api(){

			add_action( 'rest_api_init', array($this, 'register_api_read_settings'));
			add_action( 'rest_api_init', array($this, 'register_api_update_settings'));
			add_action( 'rest_api_init', array($this, 'register_qrhash_authentication_settings'));
			add_action( 'wp_ajax_generate_qrcode', array($this,'generate_qrcode') );
		}

		/* ---------- QR code ---------- */

		/**
		 * Renders the QR code as an inline SVG data URI: nothing is written to the disk.
		 */
		private function qr_svg_data_uri($content){

			$frame = QRcode::text($content, false, QR_ECLEVEL_L, 1, 0);

			if(empty($frame) || !is_array($frame)){
				return '';
			}

			$margin = 4;
			$rows   = count($frame);
			$cols   = strlen($frame[0]);
			$path   = '';

			for($y = 0; $y < $rows; $y++){

				$x = 0;

				while($x < $cols){

					if('1' === $frame[$y][$x]){

						$start = $x;

						while($x < $cols && '1' === $frame[$y][$x]){
							$x++;
						}

						$path .= 'M' . ($start + $margin) . ' ' . ($y + $margin) . 'h' . ($x - $start) . 'v1h-' . ($x - $start) . 'z';

					}else{

						$x++;

					}

				}

			}

			$width  = $cols + 2 * $margin;
			$height = $rows + 2 * $margin;

			$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $width . ' ' . $height . '" shape-rendering="crispEdges">';
			$svg .= '<rect width="' . $width . '" height="' . $height . '" fill="#fff"/>';
			$svg .= '<path fill="#000" d="' . $path . '"/></svg>';

			return 'data:image/svg+xml;base64,' . base64_encode($svg);

		}

		function generate_qrcode() {

			check_ajax_referer('epn_qrcode', 'nonce');

			if(!current_user_can('manage_options')){
				wp_send_json_error(array('message' => __('You do not have sufficient permissions to access this page.', 'endless-posts-navigation')), 403);
			}

			$secret = $this->random_token();

			update_option('epn_qrcode_hash', array(
				'epn_qrcode_hash'      => $this->hash_value($secret),
				'epn_qrcode_hash_time' => time() + self::QR_TTL,
			), false);

			delete_transient('epn_auth_fails');

			$codeContents = array(
				'url'     => rest_url($this->rest_api_url . '/'),
				'qr_hash' => $secret,
			);

			$img = '';

			try {
				$img = $this->qr_svg_data_uri(wp_json_encode($codeContents));
			} catch (Exception $e) {
				$img = '';
			}

			if('' === $img){
				wp_send_json_error(array('message' => __('The QR code could not be generated. Please reload the page and try again.', 'endless-posts-navigation')), 500);
			}

			wp_send_json_success(array('img' => $img));

		}

		/**
		 * Removes the pending QR code and every paired app session.
		 */
		public static function revoke_sessions(){

			delete_option('epn_qrcode_hash');
			delete_option('epn_app_keys');
			delete_transient('epn_auth_fails');

		}

		public static function sessions_count(){

			$keys = get_option('epn_app_keys');

			return (is_array($keys) ? count($keys) : 0);

		}

		public static function ab_io_display(){

			?>

		<div class="epn-qrcode-body">

			<div class="epn-qrcode-view">

				<img class="qr-sample" role="button" tabindex="0" title="<?php esc_attr_e('Click here to Scan QR Code!', 'endless-posts-navigation'); ?>" alt="<?php esc_attr_e('QR code sample', 'endless-posts-navigation'); ?>" src="<?php echo esc_url(EPN_URL . 'io/sample.png'); ?>">

				<div class="google-badge">

					<a target="_blank" rel="noopener" href='https://play.google.com/store/apps/details?id=ibulb.work.endlesspostsnavigation&pcampaignid=MKT-Other-global-all-co-prtnr-py-PartBadge-Mar2515-1'>

						<img class="google-badge-img" alt='<?php esc_attr_e('Get it on Google Play', 'endless-posts-navigation'); ?>' src='https://play.google.com/intl/en_us/badges/images/generic/en_badge_web_generic.png' />

					</a>

				</div>

			</div>

			<div class="qr-modal">

				<span class="qr-modal-close">&times;</span>

				<!-- Modal content -->

				<div class="modal-content">

					<div class="epn-qrcode-img">

						<span class="qr-loading"><?php esc_html_e('Loading....', 'endless-posts-navigation'); ?></span>

					</div>

				</div>

			</div>

		</div>

			<?php

		}

	}

	$rest_api_url = 'epn-settings/v1';
	$epn_qr_settings = new EPN_QR_Code_Settings($rest_api_url);
