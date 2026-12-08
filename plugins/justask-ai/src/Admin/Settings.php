<?php
namespace ChatmanDesign\JustAskWP\Admin;

use ChatmanDesign\JustAskWP\{Core, Admin, Exporter, LicenseManager};

/**
 * Class Settings
 * Singleton
 *
 * @package ChatmanDesign\JustAskWP\Admin
 *
 * @since 0.2.0
 */
class Settings {
	/**
	 * @var \ChatmanDesign\JustAskWP\Admin\SettingsRegistry
	 */
	public SettingsRegistry $settings_api;

	/**
	 * The single instance of the class.
	 *
	 * @var \ChatmanDesign\JustAskWP\Admin\Settings
	 */
	protected static ?self $_instance = null;

	/**
	 * Ensures only one instance is or can be loaded.
	 *
	 * @return \ChatmanDesign\JustAskWP\Admin\Settings
	 */
	public static function instance(): self {
		if ( is_null( self::$_instance ) ) {
			self::$_instance = new self();
		}
		return self::$_instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->init();
	}

	/**
	 * Initialize the settings
	 *
	 * @return void
	 */
	private function init(): void {
		$this->settings_api = new SettingsRegistry();

		add_action( 'admin_menu', [ $this, 'add_options_page' ] );
		add_action( 'init', [ $this, 'register_settings' ] );
		add_action( 'admin_init', [ $this, 'initialize_settings_page' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'initialize_settings_page_scripts' ] );
	}

	/**
	 * Return the settings registry instance
	 *
	 * @return ChatmanDesign\JustAskWP\Admin\SettingsRegistry
	 */
	public function get_api(): SettingsRegistry {
		return $this->settings_api;
	}

	public static function get_menu_icon(): string {
		$icon_data = file_get_contents( \ChatmanDesign\JustAskWP\BASE_PATH . '/assets/JustAskWP_icon-only.svg' );
		if ( ! $icon_data ) {
			Core::log( 'Icon not found' );
		}
		return 'data:image/svg+xml;base64,' . base64_encode( $icon_data );
	}

	/**
	 * Add the options page to the WP Admin
	 *
	 * @return void
	 */
	public function add_options_page(): void {
		if ( ! LicenseManager::is_activated() ) {
			return;
		}

		$icon_base64 = self::get_menu_icon();

		add_menu_page(
			Core::$name . ' Settings',         // Page title
			Core::$name,                       // Menu title
			'manage_options',                  // Capability
			Core::prefix( 'admin' ),           // Menu slug
			[ $this, 'render_settings_page' ], // Callback
			$icon_base64
		);
		add_submenu_page(
			Core::prefix( 'admin' ),
			Core::$name . ' Settings',         // Page title
			'Settings',                        // Menu title
			'manage_options',                  // Capability
			Core::prefix( 'admin' ),           // Menu slug
			[ $this, 'render_settings_page' ]  // Callback
		);
	}

	/**
	 * Register initial settings
	 *
	 * @return void
	 */
	public function register_settings(): void {
		\add_option( Core::prefix( 'vector_store_id' ) );

		$ai_name  = Core::$ai_name;
		$sitename = get_bloginfo( 'name' );

		$label_options = [
			'Start Chat',
			'Chat with Us',
			'Ask a Question',
			'Get Help',
			'Contact Us',
			'Talk to Us',
		];

		// Define sections

		$sections = [
			Core::prefix( 'core_settings' ) => [
				'title' => 'Knowledge',
				'desc'  => 'What the AI will know and how it will interact with users.',
			],
			Core::prefix( 'app_settings' )  => [
				'title' => 'Appearance',
				'desc'  => 'Customize the appearance of the chat interface.',
			],
		];

		// if ( \JUSTASK_CAPTCHA_REQUIRED === true ) {
		//  $sections[ Core::prefix( 'captcha_settings' ) ] = 'Cloudflare Turnstile';
		// }

		add_filter(
			Core::prefix( 'settings_sections' ),
			function ( $sections ) {
				$sections[ Core::prefix( 'license' ) ] = [
					'title'          => 'License',
					'include_submit' => false,
				];

				return $sections;
			},
			999
		);

		// Register sections

		$settings_api = $this->settings_api;

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefix function.
		do_action( Core::prefix( 'before_register_settings' ), $this );

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefix function.
		$sections = apply_filters( Core::prefix( 'settings_sections' ), $sections );
		foreach ( $sections as $name => $section ) {
			if ( \is_string( $section ) ) {
				$section = [ 'title' => $section ];
			}

			$settings_api->register_section(
				$name,
				$section,
			);
		}

		// Register fields

		$this->settings_api->register_fields(
			Core::prefix( 'license' ),
			[
				[
					'label'             => 'Active License',
					'name'              => 'active_license_deactivate',
					'callback'          => function ( $args ) {
						$license_name = Admin::get_option( 'license_name' );
						$display_key  = Admin::get_option( 'license_display_key' );

						// This ensures the sanitize callback is used
						echo sprintf( '<input type="hidden" id="%1$s[%2$s]" name="%1$s[%2$s]" value="yes">', esc_attr( $args['section'] ), esc_attr( $args['id'] ) );
						?>
<div style="margin-top: 0.5rem; margin-bottom: 1rem;"><?php echo esc_html( $license_name ?: '—' ); ?></div>
<div style="margin-bottom: 1rem; display: flex; gap: 0.5rem; align-items: center">
	<code style="font-size: 1em; letter-spacing: 0.05em; padding: 0.35rem;"><?php echo esc_html( $display_key ); ?></code>
	<input type="submit" name="submit_deactivate_license" class="button button-small delete" value="Deactivate"
		style="display: block; border-color: #cf142b; color: #cf142b;"
		onclick="return confirm('Are you sure you want to deactivate this license? AI Chat will stop working until a new license key is activated.')">
</div>
<a href="<?php echo \esc_attr( \JUSTASK_POLAR_ACCOUNT_URL ); ?>" target="_blank">Manage Account</a>
						<?php
					},
					'sanitize_callback' => static function ( $value ) {
						if ( ! isset( $_POST['submit_deactivate_license'] ) ) {
							return;
						}

						check_admin_referer( Core::prefix( 'license' ) . '-options' );

						LicenseManager::deactivate_license();

						wp_safe_redirect(
							add_query_arg(
								[ 'page' => Core::prefix( 'activate' ) ],
								admin_url( 'admin.php' )
							)
						);

						exit;
					},
				],
			],
		);

		$settings_api->register_fields(
			Core::prefix( 'core_settings' ),
			[
				[
					'name'              => 'site_name',
					'label'             => 'Site Name',
					'desc'              => 'What to call this website.',
					'default'           => $sitename,
					'sanitize_callback' => static function ( $value ) use ( $sitename ) {
						$value = sanitize_text_field( wp_unslash( $value ) );

						if ( empty( $value ) ) {
							add_settings_error( 'site_name', 'required', 'The "Site Name" field is required and cannot be blank. The default endpoint is "' . $sitename . '"' );

							return $sitename;
						}

						return $value;
					},
				],
				[
					'name'              => 'site_topics',
					'label'             => 'Site Topics',
					'desc'              => 'Topics to answer questions about. (What is this site about?)',
					'default'           => '',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'post_types',
					'label'             => 'Post Types',
					'desc'              => 'Post types to search when answering questions. <br>Selected post types will be uploaded to the data store.',
					'type'              => 'multicheck',
					'default'           => [],
					'options'           => Exporter::get_exportable_post_types(),
					'sanitize_callback' => static function ( $value ) {
						if ( ! is_array( $value ) ) {
							return [];
						}

						$valid_post_types = array_keys( Exporter::get_exportable_post_types() );
						$sanitized        = [];

						foreach ( array_keys( $value ) as $post_type ) {
							$post_type = sanitize_key( $post_type );
							if ( in_array( $post_type, $valid_post_types, true ) ) {
								$sanitized[ $post_type ] = $post_type;
							}
						}

						return $sanitized;
					},
				],
				[
					'name'              => 'assistant_personality',
					'desc'              => "Descriptors to guide the tone of the {$ai_name}'s responses.<br>Example: friendly, helpful, professional",
					'label'             => "$ai_name Personality",
					'default'           => 'Helpful, friendly, professional',
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
			]
		);

		$this->settings_api->register_fields(
			Core::prefix( 'app_settings' ),
			[
				[
					'name'     => '_general_heading',
					'label'    => '<h3>General</h3>',
					'callback' => '__return_false',
				],
				[
					'name'              => 'primary_color',
					'label'             => 'Primary Color',
					'desc'              => 'Accent color used for buttons and other UI elements, including the floating button.',
					'default'           => '',
					'type'              => 'color',
					'sanitize_callback' => static function ( $value ) {
						$value = sanitize_text_field( wp_unslash( $value ) );
						$hex   = sanitize_hex_color( $value );

						if ( ! empty( $value ) && null === $hex ) {
							add_settings_error( 'primary_color', 'invalid', 'The "Primary Color" value must be a valid hex color (e.g. #6fd046). It has not been saved.' );
						}

						return $hex ?? '';
					},
				],
				[
					'name'              => 'corner_radius',
					'label'             => 'Corner Radius',
					'desc'              => '',
					'type'              => 'range',
					'class'             => 'justask-launch-button-detail',
					'default'           => 0,
					'min'               => 0,
					'max'               => 50,
					'step'              => 1,
					'sanitize_callback' => static function ( $value ) {
						return (string) max( 0, min( 50, (int) $value ) );
					},
				],

				[
					'name'     => '_chat_panel_heading',
					'label'    => '<h3>Chat Panel</h3>',
					'callback' => '__return_false',
				],
				[
					'name'              => 'overlay_location',
					'label'             => 'Location',
					'desc'              => 'Which side the chat panel appears on.',
					'default'           => 'right',
					'type'              => 'select',
					'options'           => [
						'left'  => 'Left',
						'right' => 'Right',
					],
					'sanitize_callback' => static function ( $value ) {
						$value = sanitize_text_field( wp_unslash( $value ) );

						return in_array( $value, [ 'left', 'right' ], true ) ? $value : 'right';
					},
				],
				[
					'name'              => 'title',
					'label'             => 'Title',
					'desc'              => 'Title shown at the top of the chat.',
					'default'           => Core::$name,
					'sanitize_callback' => static function ( $value ) {
						return sanitize_text_field( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'title_image_url',
					'desc'              => 'Image shown at the top of the chat. Overrides the text title above. (Optional.)',
					'label'             => 'Title Image URL',
					'default'           => '',
					'type'              => 'file',
					'sanitize_callback' => static function ( $value ) {
						return esc_url_raw( wp_unslash( $value ) );
					},
				],
				[
					'name'              => 'welcome_html',
					'desc'              => 'Content shown when opening ' . Core::$name . ' to provide guidance to the user before their first message.',
					'label'             => 'Welcome HTML',
					'default'           => '<h3>Have a question? Just ask.</h3><small>Conversations may be reviewed for quality assurance purposes.</small>',
					'type'              => 'textarea',
					'size'              => 'large',
					'sanitize_callback' => static function ( $value ) use ( $settings_api ) {
						return wp_kses( $value, $settings_api->get_allowed_wp_kses_html() );
					},
				],
				[
					'name'              => 'prompt_suggestions',
					'desc'              => 'On each line, enter a suggested prompt. Add an even number of suggestions for best results.',
					'label'             => 'Prompt Suggestions',
					'default'           => "What can I ask?\nWhat is this site about?\n",
					'type'              => 'textarea',
					'size'              => 'large',
					'sanitize_callback' => static function ( $value ) use ( $settings_api ) {
						return wp_kses( $value, $settings_api->get_allowed_wp_kses_html() );
					},
				],
				[
					'name'              => 'autolink_text',
					'desc'              => 'On each line, enter text that should be autolinked and a URL, separated by a comma. (Parsed as CSV.)',
					'label'             => 'Autolink Text',
					'default'           => "$sitename, " . \get_site_url() . "\n",
					'type'              => 'textarea',
					'size'              => 'large',
					'sanitize_callback' => static function ( $value ) use ( $settings_api ) {
						return wp_kses( $value, $settings_api->get_allowed_wp_kses_html() );
					},
				],
				[
					'name'              => 'slug',
					'label'             => 'Slug',
					'desc'              => 'URL slug for direct access to the app. Shouldn\'t need to be changed unless it conflicts with another page.',
					'default'           => Core::$slug,
					'sanitize_callback' => static function ( $value ) {
						$value = sanitize_text_field( wp_unslash( $value ) );

						if ( empty( $value ) ) {
							add_settings_error( 'slug', 'required', 'The "Slug" field is required and cannot be blank. The default slug is "' . Core::$slug . '"' );

							return Core::$slug;
						}

						return $value;
					},
				],

				[
					'name'              => 'float_button_enabled',
					'label'             => '<h3>Floating Button</h3>',
					'desc'              => 'Show a floating chat button on every page of the site.',
					'type'              => 'checkbox',
					'default'           => 'on',
					'sanitize_callback' => static function ( $value ) {
						return 'on' === $value ? 'on' : 'off';
					},
				],
				[
					'name'              => 'float_button_side',
					'label'             => 'Location',
					'desc'              => 'Which corner the button appears in.',
					'type'              => 'select',
					'default'           => 'right',
					'class'             => 'justask-launch-button-detail',
					'options'           => [
						'right' => 'Right',
						'left'  => 'Left',
					],
					'sanitize_callback' => static function ( $value ) {
						$value = sanitize_text_field( wp_unslash( $value ) );

						return in_array( $value, [ 'left', 'right' ], true ) ? $value : 'right';
					},
				],
				[
					'name'              => 'float_button_offset',
					'label'             => 'Offset',
					'desc'              => 'Offset the button from the corner.',
					'class'             => 'justask-launch-button-detail',
					'default'           => [
						'value' => 24,
						'unit'  => 'px',
					],
					'callback'          => function ( $args ) use ( $settings_api ) {
						$stored  = $settings_api->get_option( $args['id'], $args['section'], $args['std'] );
						$value   = \wp_parse_args(
							is_array( $stored ) ? $stored : [],
							[
								'value' => 24,
								'unit'  => 'px',
							]
						);
						$section = $args['section'];
						$id      = $args['id'];

						$html  = sprintf(
							'<input type="number" name="%1$s[%2$s][value]" value="%3$s" min="0" max="500" step="1" class="small-text">',
							$section,
							$id,
							absint( $value['value'] )
						);
						$html .= sprintf( '<select name="%1$s[%2$s][unit]" style="margin-left:0.35em;">', $section, $id );
						foreach ( [ 'px', 'rem' ] as $unit ) {
							$html .= sprintf( '<option value="%1$s" %2$s>%1$s</option>', $unit, \selected( $value['unit'], $unit, false ) );
						}
						$html .= '</select>';
						$html .= $settings_api->get_field_description( $args );

						echo \wp_kses( $html, $settings_api->get_allowed_wp_kses_html() );
					},
					'sanitize_callback' => static function ( $value ) {
						if ( ! is_array( $value ) ) {
							return [
								'value' => 24,
								'unit'  => 'px',
							];
						}
						return [
							'value' => absint( $value['value'] ?? 24 ),
							'unit'  => in_array( $value['unit'] ?? 'px', [ 'px', 'rem' ], true ) ? $value['unit'] : 'px',
						];
					},
				],
				[
					'name'              => 'float_button_design',
					'label'             => 'Design',
					'class'             => 'justask-launch-button-detail',
					'default'           => [
						'mode'      => 'logo',
						'label'     => 'Ask Question',
						'text'      => 'Ask Question',
						'image_url' => '',
					],
					'callback'          => function ( $args ) use ( $settings_api, $label_options ) {
						$stored  = $settings_api->get_option( $args['id'], $args['section'], $args['std'] );
						$value   = \wp_parse_args(
							is_array( $stored ) ? $stored : [],
							[
								'mode'      => 'logo',
								'label'     => 'Ask Question',
								'text'      => 'Ask Question',
								'image_url' => '',
							]
						);
						$section = $args['section'];
						$id      = $args['id'];

						$modes = [
							'logo'  => Core::$name . ' logo',
							// 'icon_label' => 'Icon &amp; label',
							'text'  => 'Custom text',
							'image' => 'Custom image',
						];

						$html = '<table style="border-collapse:collapse;">';

						foreach ( $modes as $mode_val => $mode_label ) {
							$is_checked = $value['mode'] === $mode_val;
							$dim_style  = $is_checked ? '' : ' style="opacity:0.4"';
							$disabled   = $is_checked ? '' : ' disabled';

							$html .= '<tr><td style="padding:0.35em 0.75em 0.35em 0;vertical-align:middle;white-space:nowrap;">';
							$html .= sprintf(
								'<label><input type="radio" name="%s[%s][mode]" value="%s" %s> %s</label>',
								$section,
								$id,
								$mode_val,
								\checked( $value['mode'], $mode_val, false ),
								$mode_label
							);
							$html .= '</td><td style="padding:0.35em 0;vertical-align:middle;">';

							if ( $mode_val === 'icon_label' ) {
								$html .= '<span class="justask-bcm justask-bcm--' . $mode_val . '"' . $dim_style . '>';
								$html .= '<select name="' . $section . '[' . $id . '][label]"' . $disabled . '>';
								foreach ( $label_options as $opt ) {
									$html .= sprintf(
										'<option value="%s" %s>%s</option>',
										esc_attr( $opt ),
										\selected( $value['label'], $opt, false ),
										esc_html( $opt )
									);
								}
								$html .= '</select></span>';
							} elseif ( $mode_val === 'text' ) {
								$html .= sprintf(
									'<span class="justask-bcm justask-bcm--%s"%s><input type="text" name="%s[%s][text]" value="%s" class="regular-text" maxlength="40"%s></span>',
									$mode_val,
									$dim_style,
									$section,
									$id,
									esc_attr( $value['text'] ),
									$disabled
								);
							} elseif ( $mode_val === 'image' ) {
								$html .= '<span class="justask-bcm justask-bcm--' . $mode_val . '"' . $dim_style . '>';
								$html .= sprintf(
									'<input type="text" class="regular-text wpsa-url" name="%s[%s][image_url]" value="%s"%s> ',
									$section,
									$id,
									esc_attr( $value['image_url'] ),
									$disabled
								);
								$html .= '<input type="button" class="button wpsa-browse" value="Choose Image"' . $disabled . '>';
								$html .= '</span>';
							}

							$html .= '</td></tr>';
						}

						$html .= '</table>';
						echo \wp_kses( $html, $settings_api->get_allowed_wp_kses_html() );
					},
					'sanitize_callback' => static function ( $value ) use ( $label_options ) {
						if ( ! is_array( $value ) ) {
							return [
								'mode'      => 'logo',
								'label'     => '',
								'text'      => 'Ask Question',
								'image_url' => '',
							];
						}
						$allowed_modes = [ 'logo', 'icon_label', 'text', 'image' ];
						$mode          = in_array( $value['mode'] ?? '', $allowed_modes, true ) ? $value['mode'] : 'logo';
						$label         = in_array( $value['label'] ?? '', $label_options, true ) ? $value['label'] : 'Start Chat';
						$text          = sanitize_text_field( wp_unslash( $value['text'] ?? '' ) );
						$image_url     = esc_url_raw( $value['image_url'] ?? '' );

						return compact( 'mode', 'label', 'text', 'image_url' );
					},
				],
				// [
				//  'name'    => 'float_button_mobile_icon_only',
				//  'label'   => 'Mobile Design',
				//  'desc'    => 'On small screens, collapse button to icon only.',
				//  'type'    => 'checkbox',
				//  'class'   => 'justask-launch-button-detail',
				//  'default' => 'on',
				// ],
			]
		);

		if ( \JUSTASK_CAPTCHA_REQUIRED === true ) {
			$this->settings_api->register_fields(
				Core::prefix( 'captcha_settings' ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefix function.
				[
					[
						'name'              => 'site_key',
						'label'             => 'CAPTCHA Site Key',
						'default'           => '',
						'sanitize_callback' => static function ( $value ) {
							return sanitize_text_field( wp_unslash( $value ) );
						},
					],
					[
						'name'              => 'secret_key',
						'label'             => 'CAPTCHA Secret',
						'default'           => '',
						'sanitize_callback' => static function ( $value ) {
							return sanitize_text_field( wp_unslash( $value ) );
						},
					],
				]
			);
		} // if captcha

		do_action( Core::prefix( 'register_settings' ), $this ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Prefix function.
	} // register_settings()

	/**
	 * Initialize the settings admin page
	 *
	 * @return void
	 */
	public function initialize_settings_page(): void {
		$this->settings_api->admin_init();
	}

	/**
	 * Initialize the styles and scripts used on the settings admin page
	 *
	 * @param ?string $hook_suffix The current admin page.
	 */
	public function initialize_settings_page_scripts( ?string $hook_suffix ): void {

		if ( ! $hook_suffix ) {
			return;
		}

		$this->settings_api->admin_enqueue_scripts( $hook_suffix );
	}

	/**
	 * Render the settings page in the admin
	 *
	 * @return void
	 */
	public function render_settings_page(): void {
		?>
		<div class="wrap">
			<?php
			settings_errors();
			$this->settings_api->show_navigation();

			$was_activated = isset( $_GET[ Core::prefix( 'activated' ) ] )
				? sanitize_text_field( wp_unslash( $_GET[ Core::prefix( 'activated' ) ] ) )
				: false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Shows welcome message; no state change, no nonce.
			if ( $was_activated ) {
				$next_url = \add_query_arg( [ 'page' => Core::prefix( 'admin' ) ], \admin_url() ) . '#' . Core::prefix( 'core_settings' );
				?>
				<div class="notice notice-success">
					<p style="font-size: larger">
						<?php
						printf(
							wp_kses(
								/* translators: %1$s: opening bold tag, %2$s: closing bold tag, %3$s: link to the Knowledge settings tab */
								__( '%1$sLicense activated!%2$s Please finish setup by %1$sproceeding to the %3$s tab%2$s to choose which post types to use.', 'justask-ai' ),
								[
									'b' => [],
									'a' => [ 'href' => [] ],
								]
							),
							'<b>',
							'</b>',
							'<a href="' . esc_url( $next_url ) . '">' . esc_html__( 'Knowledge', 'justask-ai' ) . '</a>'
						);
						?>
					</p>
					<p><a href="<?php echo \esc_attr( $next_url ); ?>" class="button button-primary">Continue ➔</a></p>
				</div>
				<?php
			}

			$this->settings_api->show_forms();
			?>
		</div>
		<?php
	}

	/**
	 * Return the selected post types from the settings
	 *
	 * @return Array<string>
	 */
	public function get_export_post_types(): array {
		$export_post_types = Admin::get_option( 'post_types', 'core_settings' );

		$export_post_types = \is_array( $export_post_types ) ? \array_keys( $export_post_types ) : $export_post_types;

		return \is_array( $export_post_types ) ? $export_post_types : [];
	}

	/**
	 * Get the CSS ruleset of --justask-* custom properties derived from the
	 * settings, for use with wp_add_inline_style() on an enqueued stylesheet
	 * handle, e.g.:
	 *
	 *     wp_add_inline_style( 'justask-frontend', Settings::get_css_variables() );
	 *
	 * @return string Empty string if no custom values are set.
	 */
	public static function get_css_variables(): string {
		$field_names = [ 'primary_color', 'corner_radius', 'float_button_side', 'float_button_offset' ];
		$fields      = [];
		foreach ( $field_names as $f ) {
			$value = Admin::get_option( $f, 'app_settings' );
			if ( ! empty( $value ) ) {
				$fields[ $f ] = $value;
			}
		}

		if ( \array_key_exists( 'primary_color', $fields ) ) {
			$fields['fg_color'] = self::calculate_fg_color( $fields['primary_color'] );
		}

		$css = '';
		foreach ( $fields as $key => $value ) {
			if ( 'float_button_offset' === $key ) {
				$value = "{$value['value']}{$value['unit']}";
			}

			$var_name = \str_replace( '_', '-', $key );
			$css     .= "--justask-{$var_name}: {$value};";
		}

		return $css ? ':root{' . $css . '}' : '';
	}

	/**
	 * Choose black or white foreground based on WCAG relative luminance of a hex
	 * background colour. Returns '#000000' for light backgrounds, '#ffffff' for dark.
	 *
	 * @param  string $hex  Background colour as a 3- or 6-digit hex string (with or without #).
	 * @return string '#000000' or '#ffffff'
	 */
	private static function calculate_fg_color( string $hex ): string {
		$hex = ltrim( $hex, '#' );

		if ( strlen( $hex ) === 3 ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( strlen( $hex ) !== 6 ) {
			return '#ffffff';
		}

		$r = hexdec( substr( $hex, 0, 2 ) ) / 255;
		$g = hexdec( substr( $hex, 2, 2 ) ) / 255;
		$b = hexdec( substr( $hex, 4, 2 ) ) / 255;

		$lin = static function ( float $c ): float {
			return $c <= 0.04045 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
		};

		$luminance = 0.2126 * $lin( $r ) + 0.7152 * $lin( $g ) + 0.0722 * $lin( $b );

		return $luminance > 0.179 ? '#000000' : '#ffffff';
	}
}
