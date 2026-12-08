<?php
/**
 * Record SDK admin UI + script bootstrap.
 *
 * @package Dadan_Video
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin Record page and shared recorder asset loader.
 */
class Dadan_Recorder {

	/**
	 * Register hooks.
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 9 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_block_editor' ) );
	}

	/**
	 * Top-level Dadan menu → Record screen + Test Lab.
	 */
	public function register_menu() {
		add_menu_page(
			__( 'Dadan', 'dadan' ),
			__( 'Dadan', 'dadan' ),
			'edit_posts',
			'dadan',
			array( $this, 'render_record_page' ),
			'dashicons-video-alt3',
			58
		);

		// W14: Test Lab is for developers — only when WP_DEBUG is on.
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			add_submenu_page(
				'dadan',
				__( 'Test Lab', 'dadan' ),
				__( 'Test Lab', 'dadan' ),
				'manage_options',
				'dadan-video-lab',
				array( $this, 'render_lab_page' )
			);
		}
	}

	/**
	 * CDN manifest (URL + SRI) for the proprietary Record studio (Option B / W1).
	 *
	 * @return array<string, string>
	 */
	public static function cdn_manifest() {
		static $manifest = null;
		if ( null !== $manifest ) {
			return $manifest;
		}
		$manifest = array();
		$path     = DADAN_VIDEO_PATH . 'assets/recorder-cdn.json';
		if ( ! file_exists( $path ) ) {
			return $manifest;
		}
		// PC-1: wp_json_file_decode (Requires at least 6.6).
		$raw = wp_json_file_decode( $path, array( 'associative' => true ) );
		if ( ! is_array( $raw ) ) {
			return $manifest;
		}
		$manifest = $raw;
		/**
		 * Filter CDN recorder manifest (jsUrl, cssUrl, integrity hashes).
		 *
		 * @param array<string, string> $manifest Manifest.
		 */
		$manifest = apply_filters( 'dadan_recorder_cdn_manifest', $manifest );
		return is_array( $manifest ) ? $manifest : array();
	}

	/**
	 * Path to the local proprietary SDK build (private/Hostinger zips).
	 *
	 * @return string Absolute path or empty.
	 */
	public static function local_sdk_js_path() {
		$sdk = DADAN_VIDEO_PATH . 'assets/recorder-sdk.js';
		if ( file_exists( $sdk ) ) {
			return $sdk;
		}
		// Legacy fat bundle from ≤2.1.0 private zips.
		$legacy = DADAN_VIDEO_PATH . 'assets/recorder.js';
		return file_exists( $legacy ) ? $legacy : '';
	}

	/**
	 * Whether to load the local proprietary SDK (private/Hostinger zips).
	 * WP.org builds omit recorder-sdk.js so this returns false → CDN lazy-load.
	 *
	 * @return bool
	 */
	public static function use_local_bundle() {
		$local = ( '' !== self::local_sdk_js_path() );
		if ( defined( 'DADAN_RECORDER_FORCE_LOCAL' ) && DADAN_RECORDER_FORCE_LOCAL ) {
			return $local;
		}
		if ( defined( 'DADAN_RECORDER_FORCE_CDN' ) && DADAN_RECORDER_FORCE_CDN ) {
			return false;
		}
		/**
		 * Prefer local proprietary SDK instead of the Dadan CDN.
		 * Default false — set true (or DADAN_RECORDER_FORCE_LOCAL) for offline/private use.
		 *
		 * @param bool $prefer_local Prefer local.
		 */
		return $local && (bool) apply_filters( 'dadan_recorder_prefer_local', false );
	}

	/**
	 * Whether the GPL glue script is present (built assets/recorder-wp.js only).
	 *
	 * @return bool
	 */
	public static function glue_ready() {
		return file_exists( DADAN_VIDEO_PATH . 'assets/recorder-wp.js' );
	}

	/**
	 * Whether recorder assets can be loaded (GPL glue + local SDK or CDN URL).
	 *
	 * @return bool
	 */
	public static function bundle_ready() {
		if ( ! self::glue_ready() ) {
			return false;
		}
		if ( self::use_local_bundle() ) {
			return true;
		}
		$m = self::cdn_manifest();
		return ! empty( $m['jsUrl'] );
	}

	/**
	 * Absolute URLs for WordPress React scripts (for public CDN lazy-load).
	 *
	 * @return array<int, array{src: string, handle: string}>
	 */
	public static function react_script_urls() {
		$out = array();
		if ( ! function_exists( 'wp_scripts' ) ) {
			return $out;
		}
		$wp_scripts = wp_scripts();
		foreach ( array( 'react', 'react-dom', 'react-jsx-runtime' ) as $handle ) {
			if ( empty( $wp_scripts->registered[ $handle ] ) ) {
				continue;
			}
			$obj = $wp_scripts->registered[ $handle ];
			$src = isset( $obj->src ) ? (string) $obj->src : '';
			if ( '' === $src ) {
				continue;
			}
			if ( 0 === strpos( $src, '/' ) && 0 !== strpos( $src, '//' ) ) {
				$src = site_url( $src );
			}
			if ( ! empty( $obj->ver ) ) {
				$src = add_query_arg( 'ver', $obj->ver, $src );
			}
			$out[] = array(
				'handle' => $handle,
				'src'    => $src,
			);
		}
		return $out;
	}

	/**
	 * Register + optionally enqueue recorder scripts.
	 *
	 * @param string               $context      admin|editor|public.
	 * @param array<int>           $instance_ids Instance IDs to localize (empty = default only).
	 * @param array<string, array> $placements   Optional per-placement configs keyed by record-root uid.
	 */
	public function enqueue_recorder_assets( $context = 'admin', $instance_ids = array(), $placements = array() ) {
		if ( ! self::bundle_ready() ) {
			return;
		}

		$use_local = self::use_local_bundle();
		$manifest  = self::cdn_manifest();
		$ver       = DADAN_VIDEO_VERSION;
		if ( ! empty( $manifest['version'] ) ) {
			$ver = (string) $manifest['version'];
		}

		// NEW-5: react-jsx-runtime exists in core since WP 6.6 (Requires at least: 6.6).
		$react_deps = array( 'wp-element', 'react', 'react-dom', 'react-jsx-runtime' );
		// Public CDN: defer React until first click (with the studio). Admin/editor/local: load now.
		$react_now = $use_local || 'public' !== $context;

		// Proprietary studio: local file, or lazy-loaded from CDN on first click (CDN-6).
		if ( $use_local ) {
			$sdk_js  = self::local_sdk_js_path();
			$sdk_css = DADAN_VIDEO_PATH . 'assets/recorder-sdk.css';
			if ( ! file_exists( $sdk_css ) ) {
				$sdk_css = DADAN_VIDEO_PATH . 'assets/recorder.css';
			}
			if ( file_exists( $sdk_css ) ) {
				wp_enqueue_style(
					'dadan-video-recorder-sdk',
					DADAN_VIDEO_URL . 'assets/' . basename( $sdk_css ),
					array(),
					(string) filemtime( $sdk_css )
				);
			}
			if ( $sdk_js ) {
				wp_enqueue_script(
					'dadan-video-recorder-sdk',
					DADAN_VIDEO_URL . 'assets/' . basename( $sdk_js ),
					$react_deps,
					(string) filemtime( $sdk_js ),
					true
				);
			}
		}

		$glue_rel  = 'assets/recorder-wp.js';
		$glue_deps = $react_now ? $react_deps : array();
		if ( $use_local ) {
			$glue_deps[] = 'dadan-video-recorder-sdk';
		}
		wp_enqueue_script(
			'dadan-video-recorder',
			DADAN_VIDEO_URL . $glue_rel,
			$glue_deps,
			(string) filemtime( DADAN_VIDEO_PATH . $glue_rel ),
			true
		);

		$is_public  = ( 'public' === $context );
		$default_id = Dadan_Instance::default_id();
		$ids        = array();
		foreach ( (array) $instance_ids as $raw_id ) {
			$id = Dadan_Instance::resolve_id( $raw_id );
			if ( $id ) {
				$ids[ $id ] = $id;
			}
		}
		// Editor / admin: ship every instance so the block picker and lab work.
		if ( in_array( $context, array( 'editor', 'admin' ), true ) ) {
			foreach ( array_keys( Dadan_Instance::choices() ) as $choice_id ) {
				$ids[ (int) $choice_id ] = (int) $choice_id;
			}
		}
		$safe_placements = array();
		if ( is_array( $placements ) ) {
			foreach ( $placements as $uid => $cfg ) {
				if ( ! is_array( $cfg ) ) {
					continue;
				}
				$safe_placements[ sanitize_html_class( (string) $uid ) ] = $cfg;
			}
		}

		// DADAN-08b: public pages must not invent Default credentials when unused.
		// Only fall back to Default when nothing was requested (no IDs, no placements).
		if ( empty( $ids ) && empty( $safe_placements ) && $default_id ) {
			if ( ! $is_public || Dadan_Settings::visitor_can_record( $default_id ) ) {
				$ids[ $default_id ] = $default_id;
			}
		}

		$instances = array();
		$can_any   = false;
		foreach ( $ids as $id ) {
			if ( $is_public && ! Dadan_Settings::visitor_can_record( $id ) ) {
				continue;
			}
			$instances[ (string) $id ] = Dadan_Settings::recorder_config( $id );
			if ( Dadan_Settings::can_record( $id ) ) {
				$can_any = true;
			}
		}

		$default_in_bag = $default_id && isset( $instances[ (string) $default_id ] );
		$default_ok     = $default_in_bag && ( ! $is_public || Dadan_Settings::visitor_can_record( $default_id ) );
		$default_config = array();
		if ( $default_ok ) {
			$default_config = $instances[ (string) $default_id ];
		} elseif ( ! $is_public ) {
			$default_config = $default_id
				? Dadan_Settings::recorder_config( $default_id )
				: Dadan_Settings::recorder_config();
		}

		// DADAN-08: never expose instance titles / admin URLs / canManageAppId on the public front end.
		$choices = array();
		if ( ! $is_public ) {
			foreach ( Dadan_Instance::choices() as $cid => $title ) {
				$choices[ (string) $cid ] = $title;
			}
		}

		$cdn = array();
		if ( ! $use_local ) {
			$cdn = array(
				'jsUrl'         => ! empty( $manifest['jsUrl'] ) ? (string) $manifest['jsUrl'] : '',
				'cssUrl'        => ! empty( $manifest['cssUrl'] ) ? (string) $manifest['cssUrl'] : '',
				'jsIntegrity'   => ! empty( $manifest['jsIntegrity'] ) ? (string) $manifest['jsIntegrity'] : '',
				'cssIntegrity'  => ! empty( $manifest['cssIntegrity'] ) ? (string) $manifest['cssIntegrity'] : '',
				'version'       => $ver,
			);
			if ( ! $react_now ) {
				$cdn['reactScripts'] = self::react_script_urls();
			}
		}

		$localized = array(
			'config'          => $default_config,
			'instances'       => $instances,
			'placements'      => $safe_placements,
			'instanceChoices' => $choices,
			'defaultId'       => ( $default_ok && $default_id ) ? (string) $default_id : '',
			'canRecord'       => $can_any || ( $default_ok && Dadan_Settings::can_record( $default_id ) ) || ! empty( $safe_placements ),
			'canManageAppId'  => $is_public ? false : current_user_can( 'manage_options' ),
			'context'         => $context,
			'cdn'             => $cdn,
			'dadanIconUrl'    => Dadan_Settings::dadan_icon_url(),
			'i18n'            => array(
				'missingAppId'  => __( 'Recording is not available right now.', 'dadan' ),
				'recording'     => __( 'Opening recorder…', 'dadan' ),
				'error'         => __( 'Recording failed. Check camera/mic permissions and try again.', 'dadan' ),
				'openStudio'    => __( 'Open recorder', 'dadan' ),
				'unavailable'   => __( 'Recorder unavailable. Check your connection and try again.', 'dadan' ),
				'busy'          => __( 'Finish or close the current recording first.', 'dadan' ),
				'authFailed'    => __( 'Couldn\'t connect to Dadan. Check the App ID and that this site is an allowed origin.', 'dadan' ),
			),
			'settingsUrl'     => '',
			'instancesUrl'    => '',
		);
		if ( ! $is_public ) {
			$localized['settingsUrl']  = admin_url( 'edit.php?post_type=' . Dadan_Instance::POST_TYPE );
			$localized['instancesUrl'] = admin_url( 'edit.php?post_type=' . Dadan_Instance::POST_TYPE );
		}

		// DADAN-39: keep booleans/numbers as JSON types (wp_localize_script stringifies scalars).
		// HEX_TAG/AMP: admin-entered strings can never close or comment out the <script>.
		wp_add_inline_script(
			'dadan-video-recorder',
			'window.dadanRecorder=' . wp_json_encode( $localized, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
			'before'
		);
	}

	/**
	 * Public helper used by shortcode/block enqueue.
	 *
	 * @param string $context Context label.
	 */
	public function enqueue_public( $context = 'public' ) {
		$this->enqueue_recorder_assets( $context );
	}

	/**
	 * Assets on Record / Test Lab admin pages.
	 *
	 * @param string $hook Current admin hook.
	 */
	public function enqueue_admin( $hook ) {
		// Menu slug is "dadan" (see register_menu), so the hook is toplevel_page_dadan.
		$is_record = ( 'toplevel_page_dadan' === $hook );
		$is_lab    = ( false !== strpos( (string) $hook, 'dadan-video-lab' ) );
		if ( ! $is_record && ! $is_lab ) {
			return;
		}
		wp_enqueue_style(
			'dadan-video-admin',
			DADAN_VIDEO_URL . 'assets/admin.css',
			array(),
			DADAN_VIDEO_VERSION
		);
		wp_enqueue_style(
			'dadan-video-public-record',
			DADAN_VIDEO_URL . 'assets/public-record.css',
			array(),
			DADAN_VIDEO_VERSION
		);
		$this->enqueue_recorder_assets( 'admin' );

		if ( $is_lab ) {
			self::enqueue_lab_assets();
		}
		if ( $is_record ) {
			wp_enqueue_script( 'dadan-video-admin-cta', DADAN_VIDEO_URL . 'assets/admin-cta.js', array(), DADAN_VIDEO_VERSION, true );
		}
	}

	/**
	 * Lab CSS + JS (admin Test Lab + front [dadan_lab] shortcode).
	 */
	public static function enqueue_lab_assets() {
		$lab_css = DADAN_VIDEO_PATH . 'assets/lab.css';
		$lab_js  = DADAN_VIDEO_PATH . 'assets/admin-lab.js';
		$css_ver = file_exists( $lab_css ) ? (string) filemtime( $lab_css ) : DADAN_VIDEO_VERSION;
		$js_ver  = file_exists( $lab_js ) ? (string) filemtime( $lab_js ) : DADAN_VIDEO_VERSION;

		wp_enqueue_style(
			'dadan-video-lab',
			DADAN_VIDEO_URL . 'assets/lab.css',
			array( 'dadan-video-public-record' ),
			$css_ver
		);
		wp_enqueue_script(
			'dadan-video-lab',
			DADAN_VIDEO_URL . 'assets/admin-lab.js',
			array( 'dadan-video-recorder' ),
			$js_ver,
			true
		);
	}

	/**
	 * Shared Test Lab markup (admin page + public shortcode).
	 *
	 * @param array<string, mixed> $args show_title, show_settings_link.
	 * @return string HTML
	 */
	public static function lab_markup( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'show_title'         => true,
				'show_settings_link' => current_user_can( 'manage_options' ),
			)
		);

		$settings_url = admin_url( 'edit.php?post_type=' . Dadan_Instance::POST_TYPE );
		$can          = Dadan_Settings::can_record();
		$ready        = self::bundle_ready();
		$cfg_json     = wp_json_encode(
			Dadan_Settings::recorder_config(),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);

		ob_start();
		?>
		<div class="dadan-lab-wrap dadan-record-wrap">
			<?php if ( $args['show_title'] ) : ?>
				<h2 class="dadan-lab-heading"><?php echo esc_html__( 'Dadan Test Lab', 'dadan' ); ?></h2>
			<?php endif; ?>
			<p class="dadan-lab-intro">
				<?php echo esc_html__( 'Exercise the Record CTA, studio methods, and contract events using your default Instance.', 'dadan' ); ?>
				<?php if ( ! empty( $args['show_settings_link'] ) ) : ?>
					<a href="<?php echo esc_url( $settings_url ); ?>"><?php echo esc_html__( 'Open Instances', 'dadan' ); ?></a>
				<?php endif; ?>
			</p>
			<?php
			$lab_cfg    = Dadan_Settings::recorder_config();
			$lab_locale = isset( $lab_cfg['locale'] ) ? (string) $lab_cfg['locale'] : 'en';
			?>
			<p class="dadan-lab-status">
				<?php
				printf(
					/* translators: %s: locale code, e.g. en */
					esc_html__( 'Active locale: %s — studio toolbar labels stay English (SDK has no studio i18n yet).', 'dadan' ),
					esc_html( $lab_locale )
				);
				?>
			</p>

			<?php if ( ! $ready ) : ?>
				<p class="dadan-lab-notice"><?php echo esc_html__( 'Recorder unavailable. Reinstall the Dadan plugin or contact the site admin.', 'dadan' ); ?></p>
			<?php elseif ( ! $can ) : ?>
				<p class="dadan-lab-notice">
					<?php
					if ( current_user_can( 'manage_options' ) ) {
						printf(
							wp_kses(
								/* translators: %s: URL to Dadan Instances admin screen */
								__( 'Add your public App ID in <a href="%s">Dadan → Instances</a>, and allowlist this site Origin in the Dadan dashboard.', 'dadan' ),
								array( 'a' => array( 'href' => array() ) )
							),
							esc_url( $settings_url )
						);
					} else {
						echo esc_html__( 'Recording is not configured on this site.', 'dadan' );
					}
					?>
				</p>
			<?php else : ?>
				<div class="dadan-lab-grid">
					<section class="dadan-lab-card">
						<h2><?php echo esc_html__( '1. Record button (CTA)', 'dadan' ); ?></h2>
						<p class="description"><?php echo esc_html__( 'Same trigger as the public shortcode / Record page.', 'dadan' ); ?></p>
						<p class="dadan-lab-cta">
							<?php
							echo wp_kses(
								Dadan_Settings::render_trigger_button(
									array(
										'id'    => 'dadan-open-recorder',
										'class' => 'dadan-record-trigger',
									)
								),
								Dadan_Settings::kses_trigger_button()
							);
							?>
						</p>
						<div id="dadan-record-status" class="dadan-record-status" aria-live="polite"></div>
					</section>

					<section class="dadan-lab-card">
						<h2><?php echo esc_html__( '2. Methods', 'dadan' ); ?></h2>
						<p class="description"><code>window.DadanWPRecorder</code></p>
						<p class="dadan-lab-actions">
							<button type="button" class="button button-primary" id="dadan-lab-open"><?php echo esc_html__( 'Open studio', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-close"><?php echo esc_html__( 'Close', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-status"><?php echo esc_html__( 'Status / isOpen', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-update"><?php echo esc_html__( 'updateConfig', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-last"><?php echo esc_html__( 'getLastVideo', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-teardown"><?php echo esc_html__( 'teardown', 'dadan' ); ?></button>
						</p>
						<p id="dadan-lab-status-text" class="dadan-lab-status" aria-live="polite"></p>
						<h3><?php echo esc_html__( 'Last video', 'dadan' ); ?></h3>
						<pre id="dadan-lab-last-video" class="dadan-lab-pre">(none yet)</pre>
					</section>

					<section class="dadan-lab-card dadan-lab-card--wide">
						<h2><?php echo esc_html__( '3. BYO UI (headless)', 'dadan' ); ?></h2>
						<p class="description">
							<?php echo esc_html__( 'Mirrors dadan-next-demo ContractPanel: createHeadless → live preview, timer, stop → local review, then Upload (autoUpload off by default).', 'dadan' ); ?>
						</p>
						<div class="dadan-lab-byo">
							<div class="dadan-lab-byo-previews">
								<figure class="dadan-lab-byo-fig">
									<figcaption><?php echo esc_html__( 'Live', 'dadan' ); ?> · <span id="dadan-lab-byo-live-label">idle</span></figcaption>
									<video id="dadan-lab-preview" class="dadan-lab-preview" playsinline muted autoplay></video>
								</figure>
								<figure class="dadan-lab-byo-fig">
									<figcaption><?php echo esc_html__( 'Review', 'dadan' ); ?> · <span id="dadan-lab-byo-review-label">—</span></figcaption>
									<video id="dadan-lab-review" class="dadan-lab-preview" playsinline controls></video>
								</figure>
							</div>

							<div id="dadan-lab-byo-timer" class="dadan-lab-timer" hidden>
								<span class="dadan-lab-timer-dot" aria-hidden="true"></span>
								<span id="dadan-lab-byo-timer-label"><?php echo esc_html__( 'Recording', 'dadan' ); ?></span>
								<time id="dadan-lab-byo-timer-value">00:00</time>
							</div>

							<div class="dadan-lab-byo-meter" aria-hidden="true">
								<span><?php echo esc_html__( 'Mic level', 'dadan' ); ?></span>
								<div class="dadan-lab-byo-meter-track"><div id="dadan-lab-byo-level" class="dadan-lab-byo-meter-fill"></div></div>
							</div>

							<p class="dadan-lab-actions dadan-lab-byo-opts">
								<label class="dadan-lab-inline">
									<?php echo esc_html__( 'Mode', 'dadan' ); ?>
									<select id="dadan-lab-byo-mode">
										<option value="camera" selected><?php echo esc_html__( 'camera', 'dadan' ); ?></option>
										<option value="both"><?php echo esc_html__( 'both', 'dadan' ); ?></option>
										<option value="screen"><?php echo esc_html__( 'screen', 'dadan' ); ?></option>
									</select>
								</label>
								<label class="dadan-lab-inline">
									<?php echo esc_html__( 'Max duration (s)', 'dadan' ); ?>
									<input type="number" id="dadan-lab-byo-max" min="0" value="0" style="width:4.5em" />
								</label>
								<label class="dadan-lab-inline">
									<input type="checkbox" id="dadan-lab-byo-autoupload" value="1" />
									<?php echo esc_html__( 'autoUpload', 'dadan' ); ?>
								</label>
								<label class="dadan-lab-inline">
									<input type="checkbox" id="dadan-lab-byo-hooks" value="1" />
									<?php echo esc_html__( 'hooks (before*)', 'dadan' ); ?>
								</label>
							</p>

							<p class="dadan-lab-actions">
								<label class="dadan-lab-inline">
									<?php echo esc_html__( 'Camera', 'dadan' ); ?>
									<select id="dadan-lab-byo-camera"><option value=""><?php echo esc_html__( '(create first)', 'dadan' ); ?></option></select>
								</label>
								<label class="dadan-lab-inline">
									<?php echo esc_html__( 'Mic', 'dadan' ); ?>
									<select id="dadan-lab-byo-mic"><option value=""><?php echo esc_html__( '(create first)', 'dadan' ); ?></option></select>
								</label>
							</p>

							<h3><?php echo esc_html__( 'Lifecycle', 'dadan' ); ?></h3>
							<p class="dadan-lab-actions">
								<button type="button" class="button button-primary" id="dadan-lab-byo-create"><?php echo esc_html__( 'Create', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-start"><?php echo esc_html__( 'Start', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-pause"><?php echo esc_html__( 'Pause', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-resume"><?php echo esc_html__( 'Resume', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-stop"><?php echo esc_html__( 'Stop', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-cancel"><?php echo esc_html__( 'Cancel', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-restart"><?php echo esc_html__( 'Restart', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-destroy"><?php echo esc_html__( 'Destroy', 'dadan' ); ?></button>
							</p>

							<h3><?php echo esc_html__( 'Devices / A/V', 'dadan' ); ?></h3>
							<p class="dadan-lab-actions">
								<button type="button" class="button" id="dadan-lab-byo-devices"><?php echo esc_html__( 'getDevices', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-set-cam"><?php echo esc_html__( 'setCamera', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-set-mic"><?php echo esc_html__( 'setMicrophone', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-mic-toggle"><?php echo esc_html__( 'Mic on/off', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-cam-toggle"><?php echo esc_html__( 'Cam on/off', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-perms"><?php echo esc_html__( 'getPermissions', 'dadan' ); ?></button>
							</p>

							<h3><?php echo esc_html__( 'Upload / result', 'dadan' ); ?></h3>
							<p class="dadan-lab-actions">
								<button type="button" class="button button-primary" id="dadan-lab-byo-upload"><?php echo esc_html__( 'retryUpload', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-blob"><?php echo esc_html__( 'getBlob / show review', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-snapshot"><?php echo esc_html__( 'Snapshot state', 'dadan' ); ?></button>
								<button type="button" class="button" id="dadan-lab-byo-discard"><?php echo esc_html__( 'Clear review', 'dadan' ); ?></button>
							</p>
							<div id="dadan-lab-byo-upload-bar" class="dadan-lab-upload" hidden>
								<div class="dadan-lab-upload-meta"><span><?php echo esc_html__( 'Upload', 'dadan' ); ?></span><strong id="dadan-lab-byo-upload-pct">0%</strong></div>
								<div class="dadan-lab-upload-track"><div id="dadan-lab-byo-upload-fill" class="dadan-lab-upload-fill"></div></div>
							</div>
							<pre id="dadan-lab-byo-snapshot" class="dadan-lab-pre dadan-lab-pre--snap">(no snapshot)</pre>
							<p id="dadan-lab-byo-status" class="dadan-lab-status" aria-live="polite"></p>
						</div>
					</section>

					<section class="dadan-lab-card dadan-lab-card--wide">
						<h2><?php echo esc_html__( '4. Event log', 'dadan' ); ?></h2>
						<p class="description">
							<?php echo esc_html__( 'Subscribes via DadanWPRecorder.on(…) (studio + headless bridge) plus dadan:* window CustomEvents.', 'dadan' ); ?>
						</p>
						<p class="dadan-lab-actions">
							<button type="button" class="button" id="dadan-lab-clear-log"><?php echo esc_html__( 'Clear log', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-resub"><?php echo esc_html__( 'Re-subscribe', 'dadan' ); ?></button>
							<button type="button" class="button" id="dadan-lab-reset-seen"><?php echo esc_html__( 'Reset checklist', 'dadan' ); ?></button>
						</p>
						<ul id="dadan-lab-event-checklist" class="dadan-lab-checklist" aria-label="<?php echo esc_attr__( 'Events seen this session', 'dadan' ); ?>"></ul>
						<div id="dadan-lab-log" class="dadan-lab-log" aria-live="polite"></div>
					</section>

					<section class="dadan-lab-card dadan-lab-card--wide">
						<h2><?php echo esc_html__( '5. Active config', 'dadan' ); ?></h2>
						<p class="description">
							<?php echo esc_html__( 'Snapshot from Dadan_Settings::recorder_config() (after dadan_recorder_config filter). Edit an Instance, reload this page.', 'dadan' ); ?>
						</p>
						<pre class="dadan-lab-pre dadan-lab-pre--config"><?php echo esc_html( $cfg_json ? $cfg_json : '{}' ); ?></pre>
					</section>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Assets in block editor (Dadan Record / Video blocks).
	 */
	public function enqueue_block_editor() {
		if ( ! self::bundle_ready() ) {
			return;
		}

		// Always localize config so the Record block can detect App ID / show settings link.
		$this->enqueue_recorder_assets( 'editor' );

		wp_enqueue_style(
			'dadan-video-public-record',
			DADAN_VIDEO_URL . 'assets/public-record.css',
			array(),
			DADAN_VIDEO_VERSION
		);

		wp_enqueue_script(
			'dadan-video-editor-record',
			DADAN_VIDEO_URL . 'assets/editor-record.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-hooks', 'wp-data', 'wp-i18n', 'dadan-video-recorder' ),
			DADAN_VIDEO_VERSION,
			true
		);
		wp_set_script_translations( 'dadan-video-editor-record', 'dadan', DADAN_VIDEO_PATH . 'languages' );
	}

	/**
	 * Record admin screen.
	 */
	public function render_record_page() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			return;
		}

		$can        = Dadan_Settings::can_record();
		$ready      = self::bundle_ready();
		$default_id = Dadan_Instance::default_id();
		$list_url   = admin_url( 'edit.php?post_type=' . Dadan_Instance::POST_TYPE );
		$setup_url  = $default_id ? add_query_arg( 'tab', 'general', get_edit_post_link( $default_id, 'raw' ) ) : $list_url;
		$code       = $default_id ? Dadan_Instance::shortcode_for( $default_id ) : '[dadan_record]';
		$is_admin   = current_user_can( 'manage_options' );
		?>
		<div class="wrap dadan-record-wrap">
			<h1 class="screen-reader-text"><?php echo esc_html__( 'Record with Dadan', 'dadan' ); ?></h1>
			<div class="dadan-ui dadan-page">
				<div class="dadan-hero dadan-hero--page">
					<div class="dadan-hero__brand">
						<img class="dadan-hero__logo" src="<?php echo esc_url( Dadan_Settings::dadan_icon_url() ); ?>" alt="" width="40" height="40" />
						<div>
							<h2 class="dadan-page__title"><?php echo esc_html__( 'Record with Dadan', 'dadan' ); ?></h2>
							<p class="dadan-page__lead"><?php echo esc_html__( 'Screen and camera recordings that upload straight to your Dadan workspace.', 'dadan' ); ?></p>
						</div>
					</div>
					<div class="dadan-hero__actions">
						<?php if ( $is_admin ) : ?>
							<a class="button dadan-button-secondary" href="<?php echo esc_url( $list_url ); ?>"><?php echo esc_html__( 'Manage instances', 'dadan' ); ?></a>
						<?php endif; ?>
					</div>
				</div>

				<?php if ( ! $ready ) : ?>
					<div class="dadan-callout is-warning">
						<span class="dashicons dashicons-warning" aria-hidden="true"></span>
						<p><?php echo esc_html__( 'Recorder unavailable. Reinstall the Dadan plugin or contact the site admin.', 'dadan' ); ?></p>
					</div>
				<?php elseif ( ! $can ) : ?>
					<section class="dadan-card dadan-onboard">
						<div class="dadan-onboard__intro">
							<h3 class="dadan-card__title"><?php echo esc_html__( 'Finish setup to start recording', 'dadan' ); ?></h3>
							<p class="dadan-card__desc"><?php echo esc_html__( 'It takes about two minutes. You only need to do this once.', 'dadan' ); ?></p>
						</div>
						<ol class="dadan-checklist">
							<li class="is-todo">
								<span class="dadan-checklist__mark" aria-hidden="true"></span>
								<div>
									<strong><?php echo esc_html__( 'Add your public App ID', 'dadan' ); ?></strong>
									<p><?php echo esc_html__( 'Copy it from Developers in your Dadan dashboard. It starts with app_.', 'dadan' ); ?></p>
								</div>
							</li>
							<li class="is-todo">
								<span class="dadan-checklist__mark" aria-hidden="true"></span>
								<div>
									<strong><?php echo esc_html__( 'Allow this site in Dadan', 'dadan' ); ?></strong>
									<p>
										<?php
										printf(
											/* translators: %s: this site's origin */
											esc_html__( 'Add %s to the app\'s allowed origins.', 'dadan' ),
											'<code>' . esc_html( untrailingslashit( home_url() ) ) . '</code>'
										);
										?>
									</p>
								</div>
							</li>
							<li class="is-todo">
								<span class="dadan-checklist__mark" aria-hidden="true"></span>
								<div>
									<strong><?php echo esc_html__( 'Add a record button to a page', 'dadan' ); ?></strong>
									<p><?php echo esc_html__( 'Use the Dadan Record block, the Elementor widget, or the shortcode.', 'dadan' ); ?></p>
								</div>
							</li>
						</ol>
						<div class="dadan-onboard__actions">
							<?php if ( $is_admin ) : ?>
								<a class="button button-primary dadan-save" href="<?php echo esc_url( $setup_url ); ?>"><?php echo esc_html__( 'Add App ID', 'dadan' ); ?></a>
							<?php else : ?>
								<p class="dadan-card__desc"><?php echo esc_html__( 'Ask a site administrator to finish the Dadan setup.', 'dadan' ); ?></p>
							<?php endif; ?>
						</div>
					</section>
				<?php else : ?>
					<div class="dadan-page__grid">
						<section class="dadan-card dadan-record-card">
							<div class="dadan-record-card__stage">
								<p class="dadan-record-card__label"><?php echo esc_html__( 'Record a video now', 'dadan' ); ?></p>
								<?php
								echo wp_kses(
									Dadan_Settings::render_trigger_button(
										array(
											'id'    => 'dadan-open-recorder',
											'class' => 'dadan-record-trigger',
										)
									),
									Dadan_Settings::kses_trigger_button()
								);
								?>
								<div id="dadan-record-status" class="dadan-record-status" aria-live="polite"></div>
							</div>
							<p class="dadan-record-card__note"><?php echo esc_html__( 'Opens the studio on this page. Your browser asks for camera, microphone or screen access first.', 'dadan' ); ?></p>
						</section>

						<section class="dadan-card">
							<header class="dadan-card__head">
								<span class="dadan-card__icon dashicons dashicons-welcome-add-page" aria-hidden="true"></span>
								<div class="dadan-card__titles">
									<h3 class="dadan-card__title"><?php echo esc_html__( 'Add a record button to your site', 'dadan' ); ?></h3>
									<p class="dadan-card__desc"><?php echo esc_html__( 'Visitors click it to record and send you a video.', 'dadan' ); ?></p>
								</div>
							</header>
							<div class="dadan-card__body">
								<ul class="dadan-ways">
									<li>
										<span class="dashicons dashicons-block-default" aria-hidden="true"></span>
										<div>
											<strong><?php echo esc_html__( 'Block editor', 'dadan' ); ?></strong>
											<p><?php echo esc_html__( 'Insert the "Dadan Record" block.', 'dadan' ); ?></p>
										</div>
									</li>
									<?php if ( did_action( 'elementor/loaded' ) ) : ?>
										<li>
											<span class="dashicons dashicons-admin-customizer" aria-hidden="true"></span>
											<div>
												<strong><?php echo esc_html__( 'Elementor', 'dadan' ); ?></strong>
												<p><?php echo esc_html__( 'Drag in the "Dadan Record" widget from the Dadan category.', 'dadan' ); ?></p>
											</div>
										</li>
									<?php endif; ?>
									<li>
										<span class="dashicons dashicons-shortcode" aria-hidden="true"></span>
										<div>
											<strong><?php echo esc_html__( 'Shortcode', 'dadan' ); ?></strong>
											<p><?php echo esc_html__( 'Works anywhere shortcodes do.', 'dadan' ); ?></p>
											<span class="dadan-shortcode-pill">
												<code><?php echo esc_html( $code ); ?></code>
												<button type="button" class="dadan-copy" data-dadan-copy="<?php echo esc_attr( $code ); ?>" data-dadan-copied="<?php echo esc_attr__( 'Copied', 'dadan' ); ?>">
													<span class="dashicons dashicons-admin-page" aria-hidden="true"></span><span class="dadan-copy__text"><?php echo esc_html__( 'Copy', 'dadan' ); ?></span>
												</button>
											</span>
										</div>
									</li>
								</ul>
							</div>
						</section>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Admin Test Lab page (site admins only).
	 */
	public function render_lab_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'Dadan Test Lab', 'dadan' ) . '</h1>';
		// Lab markup is built with esc_* / wp_kses in lab_markup().
		echo wp_kses(
			self::lab_markup(
				array(
					'show_title'         => false,
					'show_settings_link' => true,
				)
			),
			self::kses_lab()
		);
		echo '</div>';
	}

	/**
	 * KSES allowlist for lab_markup(): post HTML plus the lab's form controls,
	 * which wp_kses_post() strips (select / option / input / time).
	 *
	 * @return array<string, array<string, bool>>
	 */
	private static function kses_lab() {
		$tags           = wp_kses_allowed_html( 'post' );
		$tags['select'] = array(
			'id'    => true,
			'class' => true,
		);
		$tags['option'] = array(
			'value'    => true,
			'selected' => true,
		);
		$tags['input']  = array(
			'type'  => true,
			'id'    => true,
			'class' => true,
			'min'   => true,
			'value' => true,
			'style' => true,
		);
		$tags['time']   = array(
			'id' => true,
		);
		return $tags;
	}
}
