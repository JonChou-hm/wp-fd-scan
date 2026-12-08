<?php
/**
 * Login Widget
 *
 * Elementor widget for user login/registration forms.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class LoginWidget
 *
 * Login/registration widget for Elementor.
 */
class LoginWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-login';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Login', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-lock-user';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'login', 'register', 'signup', 'user', 'form', 'authentication' );
	}

	/**
	 * Get script dependencies.
	 *
	 * @return array<string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_form_controls();
		$this->register_labels_controls();
		$this->register_options_controls();
		$this->register_form_style_controls();
		$this->register_fields_style_controls();
		$this->register_button_style_controls();
		$this->register_links_style_controls();
	}

	/**
	 * Register form controls.
	 *
	 * @return void
	 */
	private function register_form_controls(): void {
		$this->start_controls_section(
			'section_form',
			array(
				'label' => esc_html__( 'Form', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'form_type',
			array(
				'label'   => esc_html__( 'Form Type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'login'    => esc_html__( 'Login Only', 'sweipe-widgets-for-elementor' ),
					'register' => esc_html__( 'Register Only', 'sweipe-widgets-for-elementor' ),
					'both'     => esc_html__( 'Login & Register (Tabs)', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'login',
			)
		);

		$this->add_control(
			'redirect_url',
			array(
				'label'       => esc_html__( 'Redirect After Login', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'placeholder' => esc_html__( 'Leave empty to refresh', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'URL to redirect to after successful login', 'sweipe-widgets-for-elementor' ),
				'options'     => false,
			)
		);

		$this->add_control(
			'logged_in_message',
			array(
				'label'   => esc_html__( 'Logged In Message', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'default' => esc_html__( 'You are already logged in.', 'sweipe-widgets-for-elementor' ),
				'rows'    => 2,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register labels controls.
	 *
	 * @return void
	 */
	private function register_labels_controls(): void {
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => esc_html__( 'Labels & Text', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_labels',
			array(
				'label'        => esc_html__( 'Show Labels', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_heading( 'login_labels_heading', esc_html__( 'Login Labels', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'login_tab_label',
			array(
				'label'     => esc_html__( 'Tab Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Login', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => 'both',
				),
			)
		);

		$this->add_control(
			'username_label',
			array(
				'label'   => esc_html__( 'Username Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Username or Email', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'password_label',
			array(
				'label'   => esc_html__( 'Password Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Password', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'login_button_text',
			array(
				'label'   => esc_html__( 'Login Button', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Log In', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_heading( 'register_labels_heading', esc_html__( 'Register Labels', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'register_tab_label',
			array(
				'label'     => esc_html__( 'Tab Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Register', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => 'both',
				),
			)
		);

		$this->add_control(
			'register_username_label',
			array(
				'label'     => esc_html__( 'Username Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Username', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => array( 'register', 'both' ),
				),
			)
		);

		$this->add_control(
			'register_email_label',
			array(
				'label'     => esc_html__( 'Email Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Email', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => array( 'register', 'both' ),
				),
			)
		);

		$this->add_control(
			'register_password_label',
			array(
				'label'     => esc_html__( 'Password Label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Password', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => array( 'register', 'both' ),
				),
			)
		);

		$this->add_control(
			'register_button_text',
			array(
				'label'     => esc_html__( 'Register Button', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Register', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'form_type' => array( 'register', 'both' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register options controls.
	 *
	 * @return void
	 */
	private function register_options_controls(): void {
		$this->start_controls_section(
			'section_options',
			array(
				'label' => esc_html__( 'Options', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_remember_me',
			array(
				'label'        => esc_html__( 'Remember Me', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'remember_me_text',
			array(
				'label'     => esc_html__( 'Remember Me Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Remember Me', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_remember_me' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_lost_password',
			array(
				'label'        => esc_html__( 'Lost Password Link', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'lost_password_text',
			array(
				'label'     => esc_html__( 'Lost Password Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Forgot Password?', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_lost_password' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_password_toggle',
			array(
				'label'        => esc_html__( 'Password Visibility Toggle', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Show', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'Hide', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register form style controls.
	 *
	 * @return void
	 */
	private function register_form_style_controls(): void {
		$this->start_controls_section(
			'section_form_style',
			array(
				'label' => esc_html__( 'Form', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'form_width',
			array(
				'label'      => esc_html__( 'Width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 200,
						'max' => 800,
					),
					'%'  => array(
						'min' => 50,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 400,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="login"]' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'form_alignment',
			array(
				'label'     => esc_html__( 'Alignment', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'sweipe-widgets-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array(
					'{{WRAPPER}}' => 'display: flex; justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_background_control(
			'form_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="login"]',
			'#ffffff'
		);

		$this->add_padding_control(
			'form_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="login"]'
		);

		$this->add_border_control( 'form_border', '[data-sweipe-widget="login"]' );

		$this->add_border_radius_control(
			'form_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="login"]'
		);

		$this->add_box_shadow_control( 'form_shadow', '[data-sweipe-widget="login"]' );

		$this->end_controls_section();
	}

	/**
	 * Register fields style controls.
	 *
	 * @return void
	 */
	private function register_fields_style_controls(): void {
		$this->start_controls_section(
			'section_fields_style',
			array(
				'label' => esc_html__( 'Fields', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'field_spacing',
			array(
				'label'      => esc_html__( 'Spacing', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-login-field]' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_heading( 'label_heading', esc_html__( 'Labels', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'label_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-label]',
			'color',
			'#374151'
		);

		$this->add_typography_section(
			'label',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-login-label]'
		);

		$this->add_heading( 'input_heading', esc_html__( 'Inputs', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'input_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-input]',
			'color',
			'#1f2937'
		);

		$this->add_background_control(
			'input_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-login-input]',
			'#f9fafb'
		);

		$this->add_typography_section(
			'input',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-login-input]'
		);

		$this->add_border_control( 'input_border', '[data-login-input]' );

		$this->add_border_radius_control(
			'input_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-login-input]'
		);

		$this->add_padding_control(
			'input_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-login-input]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register button style controls.
	 *
	 * @return void
	 */
	private function register_button_style_controls(): void {
		$this->start_controls_section(
			'section_button_style',
			array(
				'label' => esc_html__( 'Button', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_typography_section(
			'button',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]'
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab(
			'button_normal_tab',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]',
			'color',
			'#ffffff'
		);

		$this->add_background_control(
			'button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]',
			''
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'button_hover_tab',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_color_control(
			'button_hover_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]:hover'
		);

		$this->add_background_control(
			'button_hover_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]:hover',
			''
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_padding_control(
			'button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]'
		);

		$this->add_border_control( 'button_border', '[data-login-button]' );

		$this->add_border_radius_control(
			'button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-login-button]'
		);

		$this->end_controls_section();
	}

	/**
	 * Register links style controls.
	 *
	 * @return void
	 */
	private function register_links_style_controls(): void {
		$this->start_controls_section(
			'section_links_style',
			array(
				'label' => esc_html__( 'Links & Options', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_color_control(
			'link_color',
			esc_html__( 'Link Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-link]',
			'color',
			''
		);

		$this->add_color_control(
			'link_hover_color',
			esc_html__( 'Link Hover Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-link]:hover',
			'color',
			''
		);

		$this->add_typography_section(
			'link',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-login-link]'
		);

		$this->add_heading( 'checkbox_heading', esc_html__( 'Checkbox', 'sweipe-widgets-for-elementor' ) );

		$this->add_color_control(
			'checkbox_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-login-remember]',
			'color',
			'#6b7280'
		);

		$this->end_controls_section();
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		// Check if user is logged in.
		if ( is_user_logged_in() && ! \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
			$message = $settings['logged_in_message'] ?? esc_html__( 'You are already logged in.', 'sweipe-widgets-for-elementor' );
			printf(
				'<div data-sweipe-widget="login" data-logged-in><p>%s</p></div>',
				esc_html( $message )
			);
			return;
		}

		$form_type       = $settings['form_type'] ?? 'login';
		$show_labels     = 'yes' === $settings['show_labels'];
		$show_remember   = 'yes' === $settings['show_remember_me'];
		$show_lost_pass  = 'yes' === $settings['show_lost_password'];
		$show_pwd_toggle = 'yes' === $settings['show_password_toggle'];
		$redirect_url    = $settings['redirect_url']['url'] ?? '';

		$widget_id = $this->get_id();

		?>
		<div data-sweipe-widget="login"
			data-form-type="<?php echo esc_attr( $form_type ); ?>"
			data-redirect="<?php echo esc_url( $redirect_url ); ?>">

			<?php if ( 'both' === $form_type ) : ?>
				<div data-login-tabs>
					<button data-login-tab="login" data-active aria-selected="true">
						<?php echo esc_html( $settings['login_tab_label'] ?? __( 'Login', 'sweipe-widgets-for-elementor' ) ); ?>
					</button>
					<button data-login-tab="register" aria-selected="false">
						<?php echo esc_html( $settings['register_tab_label'] ?? __( 'Register', 'sweipe-widgets-for-elementor' ) ); ?>
					</button>
				</div>
			<?php endif; ?>

			<?php if ( 'login' === $form_type || 'both' === $form_type ) : ?>
				<form data-login-form="login" <?php echo 'both' === $form_type ? '' : 'data-active'; ?> method="post">
					<?php wp_nonce_field( 'sweipe_login_nonce', 'sweipe_login_nonce' ); ?>

					<div data-login-field>
						<?php if ( $show_labels ) : ?>
							<label data-login-label for="sweipe-username-<?php echo esc_attr( $widget_id ); ?>">
								<?php echo esc_html( $settings['username_label'] ?? __( 'Username or Email', 'sweipe-widgets-for-elementor' ) ); ?>
							</label>
						<?php endif; ?>
						<input data-login-input
							type="text"
							id="sweipe-username-<?php echo esc_attr( $widget_id ); ?>"
							name="log"
							autocomplete="username"
							placeholder="<?php echo ! $show_labels ? esc_attr( $settings['username_label'] ?? '' ) : ''; ?>"
							required />
					</div>

					<div data-login-field>
						<?php if ( $show_labels ) : ?>
							<label data-login-label for="sweipe-password-<?php echo esc_attr( $widget_id ); ?>">
								<?php echo esc_html( $settings['password_label'] ?? __( 'Password', 'sweipe-widgets-for-elementor' ) ); ?>
							</label>
						<?php endif; ?>
						<div data-password-wrapper>
							<input data-login-input data-password
								type="password"
								id="sweipe-password-<?php echo esc_attr( $widget_id ); ?>"
								name="pwd"
								autocomplete="current-password"
								placeholder="<?php echo ! $show_labels ? esc_attr( $settings['password_label'] ?? '' ) : ''; ?>"
								required />
							<?php if ( $show_pwd_toggle ) : ?>
								<button type="button" data-password-toggle aria-label="<?php esc_attr_e( 'Toggle password visibility', 'sweipe-widgets-for-elementor' ); ?>">
									<svg data-icon-show viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
										<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
										<circle cx="12" cy="12" r="3"/>
									</svg>
									<svg data-icon-hide viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;">
										<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
										<line x1="1" y1="1" x2="23" y2="23"/>
									</svg>
								</button>
							<?php endif; ?>
						</div>
					</div>

					<?php if ( $show_remember || $show_lost_pass ) : ?>
						<div data-login-options>
							<?php if ( $show_remember ) : ?>
								<label data-login-remember>
									<input type="checkbox" name="rememberme" value="forever" />
									<?php echo esc_html( $settings['remember_me_text'] ?? __( 'Remember Me', 'sweipe-widgets-for-elementor' ) ); ?>
								</label>
							<?php endif; ?>

							<?php if ( $show_lost_pass ) : ?>
								<a data-login-link href="<?php echo esc_url( wp_lostpassword_url() ); ?>">
									<?php echo esc_html( $settings['lost_password_text'] ?? __( 'Forgot Password?', 'sweipe-widgets-for-elementor' ) ); ?>
								</a>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div data-login-message style="display:none;"></div>

					<button data-login-button type="submit">
						<?php echo esc_html( $settings['login_button_text'] ?? __( 'Log In', 'sweipe-widgets-for-elementor' ) ); ?>
					</button>
				</form>
			<?php endif; ?>

			<?php if ( ( 'register' === $form_type || 'both' === $form_type ) && get_option( 'users_can_register' ) ) : ?>
				<form data-login-form="register" <?php echo 'register' === $form_type ? 'data-active' : ''; ?> method="post">
					<?php wp_nonce_field( 'sweipe_register_nonce', 'sweipe_register_nonce' ); ?>

					<div data-login-field>
						<?php if ( $show_labels ) : ?>
							<label data-login-label for="sweipe-reg-username-<?php echo esc_attr( $widget_id ); ?>">
								<?php echo esc_html( $settings['register_username_label'] ?? __( 'Username', 'sweipe-widgets-for-elementor' ) ); ?>
							</label>
						<?php endif; ?>
						<input data-login-input
							type="text"
							id="sweipe-reg-username-<?php echo esc_attr( $widget_id ); ?>"
							name="user_login"
							autocomplete="username"
							required />
					</div>

					<div data-login-field>
						<?php if ( $show_labels ) : ?>
							<label data-login-label for="sweipe-reg-email-<?php echo esc_attr( $widget_id ); ?>">
								<?php echo esc_html( $settings['register_email_label'] ?? __( 'Email', 'sweipe-widgets-for-elementor' ) ); ?>
							</label>
						<?php endif; ?>
						<input data-login-input
							type="email"
							id="sweipe-reg-email-<?php echo esc_attr( $widget_id ); ?>"
							name="user_email"
							autocomplete="email"
							required />
					</div>

					<div data-login-field>
						<?php if ( $show_labels ) : ?>
							<label data-login-label for="sweipe-reg-password-<?php echo esc_attr( $widget_id ); ?>">
								<?php echo esc_html( $settings['register_password_label'] ?? __( 'Password', 'sweipe-widgets-for-elementor' ) ); ?>
							</label>
						<?php endif; ?>
						<div data-password-wrapper>
							<input data-login-input data-password
								type="password"
								id="sweipe-reg-password-<?php echo esc_attr( $widget_id ); ?>"
								name="user_pass"
								autocomplete="new-password"
								required />
							<?php if ( $show_pwd_toggle ) : ?>
								<button type="button" data-password-toggle aria-label="<?php esc_attr_e( 'Toggle password visibility', 'sweipe-widgets-for-elementor' ); ?>">
									<svg data-icon-show viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
										<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
										<circle cx="12" cy="12" r="3"/>
									</svg>
									<svg data-icon-hide viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display:none;">
										<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
										<line x1="1" y1="1" x2="23" y2="23"/>
									</svg>
								</button>
							<?php endif; ?>
						</div>
					</div>

					<div data-login-message style="display:none;"></div>

					<button data-login-button type="submit">
						<?php echo esc_html( $settings['register_button_text'] ?? __( 'Register', 'sweipe-widgets-for-elementor' ) ); ?>
					</button>
				</form>
			<?php elseif ( ( 'register' === $form_type || 'both' === $form_type ) && ! get_option( 'users_can_register' ) ) : ?>
				<p data-registration-disabled>
					<?php esc_html_e( 'User registration is currently disabled.', 'sweipe-widgets-for-elementor' ); ?>
				</p>
			<?php endif; ?>

		</div>
		<?php
	}
}
