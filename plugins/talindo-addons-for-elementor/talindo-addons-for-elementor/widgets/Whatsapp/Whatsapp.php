<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Repeater;

/**
 * WhatsApp widget — inline button, floating button or floating chat box with several agents.
 *
 * Positioning caveat: the floating launcher uses CSS `position: fixed`. A fixed element is positioned
 * against the viewport ONLY when no ancestor has `transform`, `filter`, `perspective`, `will-change`,
 * `contain: paint` or `backdrop-filter`. If an ancestor container is animated or transformed (for
 * example by an entrance animation that keeps `transform` on the element), the launcher is positioned
 * against that ancestor instead. The widget is intentionally NOT moved to <body> by JavaScript because
 * that would break the Elementor style controls (they are scoped with {{WRAPPER}}). For site-wide
 * launchers place the widget in a top-level container (or a Theme Builder footer) without transforms.
 *
 * In the Elementor editor the launcher is rendered inline inside the preview (so the widget stays
 * selectable and never covers the panel); the chat box and greeting bubble are shown expanded.
 *
 * Markup contract (SCSS and JS rely on it):
 *   .xtra-whatsapp[data-xtra-whatsapp]
 *     .xtra-whatsapp__float (floating modes) > .xtra-whatsapp__bubble, .xtra-whatsapp__panel, .xtra-whatsapp__btn
 *     .xtra-whatsapp__btn (inline mode)
 *   Agent links carry [data-xtra-wa-link] + data-wa-base / data-wa-text / data-wa-agent / data-hours.
 */
class Whatsapp extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-whatsapp';
	}

	public function get_title(): string {
		return esc_html__( 'WhatsApp', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-comments';
	}

	public function get_categories(): array {
		return array( 'xtra-marketing' );
	}

	public function get_keywords(): array {
		return array( 'whatsapp', 'wa', 'chat', 'floating', 'contact', 'agent', 'support', 'customer service', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/whatsapp/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-whatsapp' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-whatsapp', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/* ---------------------------------------------------------------------
	 * Helpers (pure functions, unit-testable).
	 * ------------------------------------------------------------------ */

	/**
	 * Normalises a phone number to the digits-only international format wa.me expects.
	 *
	 * "+44 7700 900123" / "0044 7700 900123" / "07700 900123" with country "44" => 447700900123.
	 *
	 * @param string $raw     User input.
	 * @param string $country Optional default country calling code (digits), used when the number starts with a single 0.
	 * @return string Digits, or an empty string when the number is not plausible (8-15 digits).
	 */
	public static function normalize_number( string $raw, string $country = '' ): string {
		// Pasted wa.me links: ignore the query string.
		$raw    = preg_replace( '/\?.*$/', '', trim( $raw ) );
		$plus   = 0 === strpos( ltrim( (string) $raw ), '+' );
		$digits = preg_replace( '/\D+/', '', (string) $raw );
		$cc     = preg_replace( '/\D+/', '', $country );

		if ( '' === $digits ) {
			return '';
		}

		if ( $plus ) {
			$number = $digits;
		} elseif ( 0 === strpos( $digits, '00' ) ) {
			$number = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			// A national number with a trunk zero can only be completed when a default country code is set.
			if ( '' === $cc ) {
				return '';
			}
			$number = $cc . substr( $digits, 1 );
		} else {
			$number = $digits;
		}

		// "+44 (0)7700..." leaves a stray trunk zero after the country code.
		if ( '' !== $cc && 0 === strpos( $number, $cc . '0' ) ) {
			$number = $cc . substr( $number, strlen( $cc ) + 1 );
		}

		$length = strlen( $number );
		return ( $length >= 8 && $length <= 15 ) ? $number : '';
	}

	/**
	 * Parses "H:i" to minutes since midnight; falls back to $fallback on invalid input.
	 *
	 * @param string $time     Time such as 09:30.
	 * @param int    $fallback Minutes returned for invalid input.
	 */
	private static function parse_time( string $time, int $fallback ): int {
		if ( ! preg_match( '/^\s*(\d{1,2})\s*[:.]\s*(\d{2})/', $time, $m ) ) {
			return $fallback;
		}
		$hours   = min( 23, (int) $m[1] );
		$minutes = min( 59, (int) $m[2] );
		return $hours * 60 + $minutes;
	}

	/**
	 * Offline label without the {time} part: "Offline – replies {time}" becomes "Offline".
	 *
	 * @param string $text Offline text template.
	 */
	private static function plain_offline( string $text ): string {
		$parts = preg_split( '/\s+[–—-]\s+/u', $text, 2 );
		$plain = trim( str_replace( '{time}', '', (string) ( $parts[0] ?? '' ) ) );
		return '' !== $plain ? $plain : __( 'Offline', 'talindo-addons-for-elementor' );
	}

	private static function format_minutes( int $minutes ): string {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ) % 24, $minutes % 60 );
	}

	/**
	 * Evaluates a weekly working window in the site timezone.
	 *
	 * @param int[]              $days Days (0 = Sunday ... 6 = Saturday).
	 * @param int                $open Opening minute.
	 * @param int                $close Closing minute (<= $open means the window crosses midnight; equal means all day).
	 * @param \DateTimeImmutable $now  Current time in the site timezone.
	 * @return array{online: bool, next: string}
	 */
	private static function evaluate_hours( array $days, int $open, int $close, \DateTimeImmutable $now ): array {
		$dow       = (int) $now->format( 'w' );
		$minute    = ( (int) $now->format( 'G' ) ) * 60 + (int) $now->format( 'i' );
		$today_in  = in_array( $dow, $days, true );
		$yester_in = in_array( ( $dow + 6 ) % 7, $days, true );

		if ( $open === $close ) {
			$online = $today_in;
		} elseif ( $open < $close ) {
			$online = $today_in && $minute >= $open && $minute < $close;
		} else {
			$online = ( $today_in && $minute >= $open ) || ( $yester_in && $minute < $close );
		}

		$next = '';
		if ( ! $online ) {
			for ( $d = 0; $d <= 7; $d++ ) {
				$day = ( $dow + $d ) % 7;
				if ( ! in_array( $day, $days, true ) ) {
					continue;
				}
				if ( 0 === $d && $minute >= $open ) {
					continue;
				}
				$next = self::format_minutes( $open );
				if ( $d > 0 ) {
					$next = wp_date( 'D', $now->modify( '+' . $d . ' days' )->getTimestamp(), $now->getTimezone() ) . ' ' . $next;
				}
				break;
			}
		}

		return array(
			'online' => $online,
			'next'   => $next,
		);
	}

	/**
	 * Allowed values for the "show on" devices control.
	 *
	 * @return string[]
	 */
	private function get_devices(): array {
		return array( 'desktop', 'tablet', 'mobile' );
	}

	private function get_positions(): array {
		return array( 'bottom-right', 'bottom-left', 'middle-right', 'middle-left' );
	}

	private function get_weekdays(): array {
		global $wp_locale;
		$days = array();
		foreach ( array( 1, 2, 3, 4, 5, 6, 0 ) as $index ) {
			$days[ (string) $index ] = $wp_locale ? $wp_locale->get_weekday( $index ) : (string) $index;
		}
		return $days;
	}

	/* ---------------------------------------------------------------------
	 * Controls.
	 * ------------------------------------------------------------------ */

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {
		// Mode.
		$this->start_controls_section(
			'section_mode',
			array(
				'label' => esc_html__( 'Mode', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'mode',
			array(
				'label'        => esc_html__( 'Display Mode', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'floating_chat',
				'options'      => array(
					'inline'          => esc_html__( 'Inline button', 'talindo-addons-for-elementor' ),
					'floating_button' => __( 'Floating button', 'talindo-addons-for-elementor' ),
					'floating_chat'   => esc_html__( 'Floating chat box (multiple agents)', 'talindo-addons-for-elementor' ),
				),
				'prefix_class' => 'xtra-whatsapp-mode-',
				'description'  => esc_html__( 'Floating modes are pinned to the screen on the live site. In the editor they are shown inline so you can select and style them.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'button_agent',
			array(
				'label'       => esc_html__( 'Button Opens Agent #', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 50,
				'step'        => 1,
				'default'     => 1,
				'description' => esc_html__( 'The inline and floating buttons chat with this row of the agents list.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'mode!' => 'floating_chat' ),
			)
		);

		$this->end_controls_section();

		// Agents.
		$this->start_controls_section(
			'section_agents',
			array(
				'label' => esc_html__( 'Agents', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'name',
			array(
				'label'       => esc_html__( 'Name', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Agent', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'role',
			array(
				'label'       => esc_html__( 'Role / Department', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Customer Service', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'avatar',
			array(
				'label'       => esc_html__( 'Avatar', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Optional. Without an image a coloured circle with the first letter is shown.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'number',
			array(
				'label'       => esc_html__( 'WhatsApp Number', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '+1 202 555 0143',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Use the international format with the country code, e.g. +1 202 555 0143 (spaces, dashes and brackets are fine). A number that starts with 0 needs the Default Country Code below.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'message',
			array(
				'label'       => esc_html__( 'Default Message (this agent)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Overrides the global message. Tokens: {page_title} {page_url} {site_name} {agent_name}.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'availability',
			array(
				'label'     => esc_html__( 'Availability', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'always',
				'options'   => array(
					'always'  => esc_html__( 'Always online', 'talindo-addons-for-elementor' ),
					'hours'   => esc_html__( 'Working hours (site timezone)', 'talindo-addons-for-elementor' ),
					'offline' => esc_html__( 'Always offline', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$repeater->add_control(
			'days',
			array(
				'label'       => esc_html__( 'Working Days', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $this->get_weekdays(),
				'default'     => array( '1', '2', '3', '4', '5' ),
				'label_block' => true,
				'condition'   => array( 'availability' => 'hours' ),
			)
		);

		$repeater->add_control(
			'open_time',
			array(
				'label'          => esc_html__( 'Opens at', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::DATE_TIME,
				'default'        => '09:00',
				'picker_options' => array(
					'enableTime'    => true,
					'noCalendar'    => true,
					'dateFormat'    => 'H:i',
					'time_24hr'     => true,
					'minuteIncrement' => 5,
				),
				'condition'      => array( 'availability' => 'hours' ),
			)
		);

		$repeater->add_control(
			'close_time',
			array(
				'label'          => esc_html__( 'Closes at', 'talindo-addons-for-elementor' ),
				'type'           => Controls_Manager::DATE_TIME,
				'default'        => '17:00',
				'picker_options' => array(
					'enableTime'    => true,
					'noCalendar'    => true,
					'dateFormat'    => 'H:i',
					'time_24hr'     => true,
					'minuteIncrement' => 5,
				),
				'description'    => esc_html__( 'A closing time earlier than the opening time means the shift ends after midnight.', 'talindo-addons-for-elementor' ),
				'condition'      => array( 'availability' => 'hours' ),
			)
		);

		$this->add_control(
			'agents',
			array(
				'label'       => esc_html__( 'Agents', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'name'         => 'Rina',
						'role'         => 'Customer Service',
						'number'       => '+1 202 555 0143',
						'message'      => '',
						'availability' => 'hours',
						'days'         => array( '1', '2', '3', '4', '5', '6' ),
						'open_time'    => '08:00',
						'close_time'   => '21:00',
					),
					array(
						'name'         => 'Alex',
						'role'         => 'Sales & Orders',
						'number'       => '+1 202 555 0143',
						'message'      => 'Hi Alex, I\'m interested in {page_title}. Could you share pricing?',
						'availability' => 'always',
					),
					array(
						'name'         => 'Sam',
						'role'         => 'Technical Support',
						'number'       => '+44 20 7946 0958',
						'message'      => 'Hi Sam, I need technical help with {page_title}.',
						'availability' => 'hours',
						'days'         => array( '1', '2', '3', '4', '5' ),
						'open_time'    => '09:00',
						'close_time'   => '17:00',
					),
				),
				'title_field' => '{{ name }} — {{ role }}',
			)
		);

		$this->add_control(
			'country_code',
			array(
				'label'       => esc_html__( 'Default Country Code', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '44',
				'description' => esc_html__( 'Optional. Used for numbers that start with 0, e.g. 44 turns 07700 900123 into 447700900123. Leave empty to require the international format (+country code).', 'talindo-addons-for-elementor' ),
				'separator'   => 'before',
			)
		);

		$this->end_controls_section();

		// Message & link.
		$this->start_controls_section(
			'section_message',
			array(
				'label' => esc_html__( 'Message & Link', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'message',
			array(
				'label'       => esc_html__( 'Prefilled Message', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 4,
				'default'     => 'Hello {site_name}, I have a question about {page_title}.',
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Tokens: {page_title} {page_url} {site_name} {agent_name}. Leave empty to open a blank chat.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'url_query',
			array(
				'label'        => esc_html__( 'Keep Query String in {page_url}', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => esc_html__( 'Off by default: ?utm_… and other parameters are removed from the shared address.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'utm_enable',
			array(
				'label'        => esc_html__( 'Append UTM to {page_url}', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => esc_html__( 'Adds utm_source / utm_medium / utm_campaign to the page address inside the message (existing UTM values are kept).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'utm_source',
			array(
				'label'     => esc_html__( 'utm_source', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'whatsapp',
				'condition' => array( 'utm_enable' => 'yes' ),
			)
		);

		$this->add_control(
			'utm_medium',
			array(
				'label'     => esc_html__( 'utm_medium', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'chat-widget',
				'condition' => array( 'utm_enable' => 'yes' ),
			)
		);

		$this->add_control(
			'utm_campaign',
			array(
				'label'     => esc_html__( 'utm_campaign', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'condition' => array( 'utm_enable' => 'yes' ),
			)
		);

		$this->add_control(
			'link_host',
			array(
				'label'     => esc_html__( 'Link Format', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'wa_me',
				'options'   => array(
					'wa_me' => esc_html__( 'wa.me (short link)', 'talindo-addons-for-elementor' ),
					'api'   => esc_html__( 'api.whatsapp.com/send', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'open_new_tab',
			array(
				'label'        => esc_html__( 'Open in New Tab', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'datalayer_events',
			array(
				'label'        => esc_html__( 'Send Click Events to dataLayer', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Off by default. When on, each chat click is added to your own window.dataLayer (Google Tag Manager) with the page address and agent name. The plugin itself sends nothing anywhere.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->end_controls_section();

		// Button.
		$this->start_controls_section(
			'section_button',
			array(
				'label' => esc_html__( 'Button', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'Chat via WhatsApp',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'show_label',
			array(
				'label'        => esc_html__( 'Show Label on Floating Launcher', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'description'  => esc_html__( 'Off shows a round icon-only launcher. The inline button always shows its label.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'mode!' => 'inline' ),
			)
		);

		$this->add_control(
			'button_icon',
			array(
				'label'       => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'default'     => array(
					'value'   => 'fab fa-whatsapp',
					'library' => 'fa-brands',
				),
				'description' => esc_html__( 'Clear the icon to use the built-in WhatsApp logo.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'icon_position',
			array(
				'label'   => esc_html__( 'Icon Position', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'left',
				'options' => array(
					'left'  => esc_html__( 'Before label', 'talindo-addons-for-elementor' ),
					'right' => esc_html__( 'After label', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'button_aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'Chat WhatsApp',
				'label_block' => true,
				'description' => esc_html__( 'Read by screen readers when the label is hidden.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'button_show_status',
			array(
				'label'        => esc_html__( 'Show Online Dot on Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'condition'    => array( 'mode!' => 'floating_chat' ),
			)
		);

		$this->add_responsive_control(
			'inline_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'flex-start',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp--mode-inline' => 'justify-content: {{VALUE}};' ),
				'condition' => array( 'mode' => 'inline' ),
			)
		);

		$this->add_responsive_control(
			'inline_full_width',
			array(
				'label'        => esc_html__( 'Full Width', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => '100%',
				'selectors'    => array( '{{WRAPPER}} .xtra-whatsapp__btn--inline' => 'width: {{VALUE}};' ),
				'condition'    => array( 'mode' => 'inline' ),
			)
		);

		$this->end_controls_section();

		// Chat box.
		$this->start_controls_section(
			'section_chat',
			array(
				'label'     => esc_html__( 'Chat Box', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_control(
			'chat_title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'Chat with us',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'chat_subtitle',
			array(
				'label'       => esc_html__( 'Subtitle', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Typically replies within minutes', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'chat_intro',
			array(
				'label'   => esc_html__( 'Intro Message', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXTAREA,
				'rows'    => 3,
				'default' => 'Hi! Choose a team member below to start a WhatsApp chat.',
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_control(
			'chat_footer',
			array(
				'label'       => esc_html__( 'Footer Note', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'placeholder' => esc_html__( 'Optional small note', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'close_label',
			array(
				'label'   => esc_html__( 'Close Button Label', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => 'Close',
			)
		);

		$this->add_control(
			'chat_animation',
			array(
				'label'     => esc_html__( 'Open Animation', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fade-up',
				'options'   => array(
					'fade-up' => esc_html__( 'Fade and rise', 'talindo-addons-for-elementor' ),
					'scale'   => esc_html__( 'Grow from launcher', 'talindo-addons-for-elementor' ),
					'fade'    => esc_html__( 'Fade only', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'chat_anim_speed',
			array(
				'label'      => esc_html__( 'Animation Speed (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 800, 'step' => 10 ) ),
				'default'    => array( 'size' => 250, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp' => '--xtra-wa-speed: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'close_outside',
			array(
				'label'        => esc_html__( 'Close on Outside Click', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_status',
			array(
				'label'        => esc_html__( 'Show Online / Offline Status', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'online_text',
			array(
				'label'     => esc_html__( 'Online Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'Online',
				'condition' => array( 'show_status' => 'yes' ),
			)
		);

		$this->add_control(
			'offline_text',
			array(
				'label'       => esc_html__( 'Offline Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Offline – replies {time}', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( '{time} becomes the next opening time in the site timezone, e.g. 09:00 or Mon 09:00. Offline agents stay clickable.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_status' => 'yes' ),
			)
		);

		$this->add_control(
			'editor_open',
			array(
				'label'        => esc_html__( 'Show Chat Box Open in Editor', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'Only affects the editor preview.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		// Greeting bubble.
		$this->start_controls_section(
			'section_bubble',
			array(
				'label'     => esc_html__( 'Greeting Bubble', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'mode!' => 'inline' ),
			)
		);

		$this->add_control(
			'show_bubble',
			array(
				'label'        => esc_html__( 'Show Greeting Bubble', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'bubble_text',
			array(
				'label'       => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'Hi! How can we help?',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'show_bubble' => 'yes' ),
			)
		);

		$this->add_control(
			'bubble_delay',
			array(
				'label'       => esc_html__( 'Show After (seconds)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 120,
				'step'        => 0.5,
				'default'     => 4,
				'description' => esc_html__( 'Counted from the moment the launcher appears.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_bubble' => 'yes' ),
			)
		);

		$this->add_control(
			'bubble_autohide',
			array(
				'label'       => esc_html__( 'Auto-hide After (seconds)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 300,
				'step'        => 1,
				'default'     => 0,
				'description' => esc_html__( '0 keeps it visible until the visitor dismisses it.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_bubble' => 'yes' ),
			)
		);

		$this->add_control(
			'bubble_remember',
			array(
				'label'        => esc_html__( 'Remember Dismissal (this visit)', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Stored in sessionStorage only; nothing is sent anywhere.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'show_bubble' => 'yes' ),
			)
		);

		$this->add_control(
			'bubble_dismiss_label',
			array(
				'label'     => esc_html__( 'Dismiss Button Label', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'Close message',
				'condition' => array( 'show_bubble' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// Floating placement.
		$this->start_controls_section(
			'section_floating',
			array(
				'label'     => esc_html__( 'Floating Position & Behavior', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'mode!' => 'inline' ),
			)
		);

		$this->add_control(
			'position',
			array(
				'label'   => esc_html__( 'Position', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'bottom-right',
				'options' => array(
					'bottom-right' => esc_html__( 'Bottom right', 'talindo-addons-for-elementor' ),
					'bottom-left'  => esc_html__( 'Bottom left', 'talindo-addons-for-elementor' ),
					'middle-right' => esc_html__( 'Middle right', 'talindo-addons-for-elementor' ),
					'middle-left'  => esc_html__( 'Middle left', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_responsive_control(
			'offset_x',
			array(
				'label'      => esc_html__( 'Horizontal Offset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 200 ),
					'%'  => array( 'min' => 0, 'max' => 30 ),
					'vw' => array( 'min' => 0, 'max' => 30 ),
				),
				'default'    => array( 'size' => 24, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__float' => '--xtra-wa-x: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'offset_y',
			array(
				'label'      => esc_html__( 'Bottom Offset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 300 ),
					'%'  => array( 'min' => 0, 'max' => 30 ),
					'vh' => array( 'min' => 0, 'max' => 30 ),
				),
				'default'    => array( 'size' => 24, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__float' => '--xtra-wa-y: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'position' => array( 'bottom-right', 'bottom-left' ) ),
			)
		);

		$this->add_control(
			'z_index',
			array(
				'label'       => esc_html__( 'Z-Index', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 2147483000,
				'step'        => 1,
				'default'     => 999,
				'description' => esc_html__( 'Raise it if a sticky header or cookie bar overlaps the launcher.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( '{{WRAPPER}} .xtra-whatsapp__float' => 'z-index: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'show_on',
			array(
				'label'       => esc_html__( 'Show On', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => array(
					'desktop' => esc_html__( 'Desktop', 'talindo-addons-for-elementor' ),
					'tablet'  => esc_html__( 'Tablet', 'talindo-addons-for-elementor' ),
					'mobile'  => esc_html__( 'Mobile', 'talindo-addons-for-elementor' ),
				),
				'default'     => array( 'desktop', 'tablet', 'mobile' ),
				'label_block' => true,
				'description' => esc_html__( 'Uses your Elementor breakpoints. The editor always shows the widget.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'show_delay',
			array(
				'label'       => esc_html__( 'Show After (seconds)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 120,
				'step'        => 0.5,
				'default'     => 0,
				'separator'   => 'before',
				'description' => esc_html__( 'Delay before the launcher appears.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'scroll_trigger',
			array(
				'label'        => esc_html__( 'Show After Scrolling', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'scroll_percent',
			array(
				'label'      => esc_html__( 'Scroll Depth (%)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array( '%' => array( 'min' => 1, 'max' => 100 ) ),
				'default'    => array( 'size' => 25, 'unit' => '%' ),
				'condition'  => array( 'scroll_trigger' => 'yes' ),
			)
		);

		$this->add_control(
			'pulse',
			array(
				'label'        => esc_html__( 'Pulse Ring Animation', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'Disabled automatically for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Normal / Hover colour + background + border + shadow tabs for a component.
	 *
	 * @param string $id       Control id prefix.
	 * @param string $selector Normal selector (without {{WRAPPER}}).
	 * @param array  $defaults Default colours (color, bg, color_hover, bg_hover).
	 */
	private function add_state_tabs( string $id, string $selector, array $defaults = array() ): void {
		$base  = '{{WRAPPER}} ' . $selector;
		$hover = $base . ':hover, ' . $base . ':focus-visible';

		$this->start_controls_tabs( $id . '_tabs' );

		$this->start_controls_tab(
			$id . '_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$color = array(
			'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( $base => 'color: {{VALUE}};' ),
		);
		if ( isset( $defaults['color'] ) ) {
			$color['default'] = $defaults['color'];
		}
		$this->add_control( $id . '_color', $color );

		$bg_options = array( 'background' => array( 'default' => 'classic' ) );
		if ( isset( $defaults['bg'] ) ) {
			$bg_options['color'] = array( 'default' => $defaults['bg'] );
		}
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => $id . '_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => $base,
				'fields_options' => $bg_options,
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => $id . '_border',
				'selector' => $base,
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $id . '_shadow',
				'selector' => $base,
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			$id . '_tab_hover',
			array( 'label' => esc_html__( 'Hover / Focus', 'talindo-addons-for-elementor' ) )
		);

		$color_hover = array(
			'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => array( $hover => 'color: {{VALUE}};' ),
		);
		if ( isset( $defaults['color_hover'] ) ) {
			$color_hover['default'] = $defaults['color_hover'];
		}
		$this->add_control( $id . '_color_hover', $color_hover );

		$bg_hover_options = array( 'background' => array( 'default' => 'classic' ) );
		if ( isset( $defaults['bg_hover'] ) ) {
			$bg_hover_options['color'] = array( 'default' => $defaults['bg_hover'] );
		}
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => $id . '_bg_hover',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => $hover,
				'fields_options' => $bg_hover_options,
			)
		);

		$this->add_control(
			$id . '_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $hover => 'border-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $id . '_shadow_hover',
				'selector' => $hover,
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_control(
			$id . '_transition',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 1000, 'step' => 10 ) ),
				'default'    => array( 'size' => 200, 'unit' => 'px' ),
				'selectors'  => array( $base => 'transition-duration: {{SIZE}}ms;' ),
				'separator'  => 'before',
			)
		);
	}

	private function add_box_controls( string $id, string $selector, array $args = array() ): void {
		$base = '{{WRAPPER}} ' . $selector;

		$this->add_responsive_control(
			$id . '_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( $base => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$radius = array(
			'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
			'type'       => Controls_Manager::DIMENSIONS,
			'size_units' => array( 'px', '%', 'em', 'rem' ),
			'selectors'  => array( $base => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
		);
		if ( ! empty( $args['radius_selector'] ) ) {
			$radius['selectors'] = array( '{{WRAPPER}} ' . $args['radius_selector'] => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' );
		}
		$this->add_responsive_control( $id . '_radius', $radius );
	}

	private function register_style_controls(): void {
		$btn = '.xtra-whatsapp__btn';

		// Button.
		$this->start_controls_section(
			'section_style_button',
			array(
				'label' => esc_html__( 'Button / Launcher', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'launcher_size',
			array(
				'label'      => esc_html__( 'Min Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 32, 'max' => 120 ) ),
				'default'    => array( 'size' => 60, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__btn--launcher' => 'min-width: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'mode!' => 'inline' ),
			)
		);

		$this->add_state_tabs(
			'btn',
			$btn,
			array(
				'color'       => '#FFFFFF',
				'bg'          => '#0A8060',
				'color_hover' => '#FFFFFF',
				'bg_hover'    => '#075E54',
			)
		);

		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'default'    => array(
					'top'      => '14',
					'right'    => '22',
					'bottom'   => '14',
					'left'     => '22',
					'unit'     => 'px',
					'isLinked' => false,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__btn--inline, {{WRAPPER}} .xtra-whatsapp__btn--label' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'default'    => array(
					'top'      => '999',
					'right'    => '999',
					'bottom'   => '999',
					'left'     => '999',
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__btn' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'btn_hover_lift',
			array(
				'label'        => esc_html__( 'Lift on Hover', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'prefix_class' => 'xtra-whatsapp-lift-',
			)
		);

		$this->end_controls_section();

		// Icon.
		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 80 ) ),
				'default'    => array( 'size' => 30, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__btn-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'icon_gap',
			array(
				'label'      => esc_html__( 'Spacing to Label', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__btn' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'icon_tabs' );

		$this->start_controls_tab(
			'icon_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__btn-icon' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_tab_hover',
			array( 'label' => esc_html__( 'Hover / Focus', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_hover',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-whatsapp__btn:hover .xtra-whatsapp__btn-icon, {{WRAPPER}} .xtra-whatsapp__btn:focus-visible .xtra-whatsapp__btn-icon' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		// Label.
		$this->start_controls_section(
			'section_style_label',
			array(
				'label' => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'label_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__btn-label',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_weight' => array( 'default' => '600' ),
				),
			)
		);

		$this->end_controls_section();

		// Pulse.
		$this->start_controls_section(
			'section_style_pulse',
			array(
				'label'     => esc_html__( 'Pulse Ring', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'mode!' => 'inline',
					'pulse' => 'yes',
				),
			)
		);

		$this->add_control(
			'pulse_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#25D366',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp' => '--xtra-wa-pulse: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'pulse_spread',
			array(
				'label'      => esc_html__( 'Spread', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 40 ) ),
				'default'    => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp' => '--xtra-wa-pulse-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		// Bubble.
		$this->start_controls_section(
			'section_style_bubble',
			array(
				'label'     => esc_html__( 'Greeting Bubble', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'mode!'       => 'inline',
					'show_bubble' => 'yes',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'bubble_typography',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__bubble-main',
			)
		);

		$this->add_control(
			'bubble_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#111B21',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__bubble-main' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'bubble_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__bubble',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#FFFFFF' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'bubble_border',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__bubble',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'           => 'bubble_shadow',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__bubble',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array(
						'default' => array(
							'horizontal' => 0,
							'vertical'   => 8,
							'blur'       => 28,
							'spread'     => 0,
							'color'      => 'rgba(17,27,33,0.18)',
						),
					),
				),
			)
		);

		$this->add_responsive_control(
			'bubble_width',
			array(
				'label'      => esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vw' ),
				'range'      => array( 'px' => array( 'min' => 120, 'max' => 480 ) ),
				'default'    => array( 'size' => 250, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__bubble' => 'max-width: min({{SIZE}}{{UNIT}}, calc(100vw - 120px));' ),
			)
		);

		$this->add_box_controls( 'bubble', '.xtra-whatsapp__bubble-main' );

		$this->add_control(
			'bubble_close_color',
			array(
				'label'     => esc_html__( 'Dismiss Button Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__bubble-close' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// Chat box container.
		$this->start_controls_section(
			'section_style_panel',
			array(
				'label'     => esc_html__( 'Chat Box', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_responsive_control(
			'panel_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vw' ),
				'range'      => array(
					'px' => array( 'min' => 240, 'max' => 560 ),
					'vw' => array( 'min' => 40, 'max' => 100 ),
				),
				'default'    => array( 'size' => 360, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__panel' => '--xtra-wa-panel-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_max_height',
			array(
				'label'      => esc_html__( 'Max Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh' ),
				'range'      => array(
					'px' => array( 'min' => 200, 'max' => 800 ),
					'vh' => array( 'min' => 30, 'max' => 90 ),
				),
				'default'    => array( 'size' => 70, 'unit' => 'vh' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__panel' => '--xtra-wa-panel-max: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_gap',
			array(
				'label'      => esc_html__( 'Gap to Launcher', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'    => array( 'size' => 14, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__float' => '--xtra-wa-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'panel_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__panel',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#FFFFFF' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'panel_border',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__panel',
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'default'    => array(
					'top'      => '18',
					'right'    => '18',
					'bottom'   => '18',
					'left'     => '18',
					'unit'     => 'px',
					'isLinked' => true,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__panel' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'           => 'panel_shadow',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__panel',
				'fields_options' => array(
					'box_shadow_type' => array( 'default' => 'yes' ),
					'box_shadow'      => array(
						'default' => array(
							'horizontal' => 0,
							'vertical'   => 18,
							'blur'       => 50,
							'spread'     => -8,
							'color'      => 'rgba(17,27,33,0.35)',
						),
					),
				),
			)
		);

		$this->end_controls_section();

		// Header.
		$this->start_controls_section(
			'section_style_header',
			array(
				'label'     => esc_html__( 'Chat Header', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'header_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__header',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#075E54' ),
				),
			)
		);

		$this->add_responsive_control(
			'header_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__header' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'header_title_heading',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'title_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__title',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array( 'default' => array( 'size' => 17, 'unit' => 'px' ) ),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__title' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'header_subtitle_heading',
			array(
				'label'     => esc_html__( 'Subtitle', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'subtitle_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__subtitle',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array( 'default' => array( 'size' => 13, 'unit' => 'px' ) ),
				),
			)
		);

		$this->add_control(
			'subtitle_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#D9F3EE',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__subtitle' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'header_close_heading',
			array(
				'label'     => esc_html__( 'Close Button', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'close_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 56 ) ),
				'default'    => array( 'size' => 34, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__close' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_state_tabs(
			'close',
			'.xtra-whatsapp__close',
			array(
				'color'       => '#FFFFFF',
				'color_hover' => '#FFFFFF',
				'bg_hover'    => 'rgba(255,255,255,0.18)',
			)
		);

		$this->end_controls_section();

		// Body.
		$this->start_controls_section(
			'section_style_body',
			array(
				'label'     => esc_html__( 'Chat Body', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'body_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__body',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#ECE5DD' ),
				),
			)
		);

		$this->add_responsive_control(
			'body_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'agents_gap',
			array(
				'label'      => esc_html__( 'Gap Between Agents', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 32 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__agents, {{WRAPPER}} .xtra-whatsapp__body' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'intro_heading',
			array(
				'label'     => esc_html__( 'Intro Message', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'intro_typography',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__intro',
			)
		);

		$this->add_control(
			'intro_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#111B21',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__intro' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'intro_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__intro',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#FFFFFF' ),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'intro_border',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__intro',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'intro_shadow',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__intro',
			)
		);

		$this->add_box_controls( 'intro', '.xtra-whatsapp__intro' );

		$this->end_controls_section();

		// Agent rows.
		$this->start_controls_section(
			'section_style_agent',
			array(
				'label'     => esc_html__( 'Agent Rows', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_state_tabs(
			'agent',
			'.xtra-whatsapp__agent',
			array(
				'color'    => '#111B21',
				'bg'       => '#FFFFFF',
				'bg_hover' => '#F0FAF7',
			)
		);

		$this->add_box_controls( 'agent', '.xtra-whatsapp__agent' );

		$this->add_control(
			'agent_name_heading',
			array(
				'label'     => esc_html__( 'Name', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'agent_name_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__agent-name',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_size'   => array( 'default' => array( 'size' => 15, 'unit' => 'px' ) ),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->add_control(
			'agent_name_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__agent-name' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'agent_name_color_hover',
			array(
				'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .xtra-whatsapp__agent:hover .xtra-whatsapp__agent-name, {{WRAPPER}} .xtra-whatsapp__agent:focus-visible .xtra-whatsapp__agent-name' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'agent_role_heading',
			array(
				'label'     => esc_html__( 'Role / Department', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'agent_role_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__agent-role',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array( 'default' => array( 'size' => 12, 'unit' => 'px' ) ),
				),
			)
		);

		$this->add_control(
			'agent_role_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#54656F',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__agent-role' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'agent_arrow_color',
			array(
				'label'     => esc_html__( 'Arrow Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0A8060',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__agent-go' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();

		// Avatar.
		$this->start_controls_section(
			'section_style_avatar',
			array(
				'label'     => esc_html__( 'Avatar', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_responsive_control(
			'avatar_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array( 'px' => array( 'min' => 24, 'max' => 96 ) ),
				'default'    => array( 'size' => 46, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__avatar' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'avatar_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'default'    => array(
					'top'      => '50',
					'right'    => '50',
					'bottom'   => '50',
					'left'     => '50',
					'unit'     => '%',
					'isLinked' => true,
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__avatar, {{WRAPPER}} .xtra-whatsapp__avatar-img' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'avatar_border',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__avatar',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'avatar_shadow',
				'selector' => '{{WRAPPER}} .xtra-whatsapp__avatar',
			)
		);

		$this->add_control(
			'initial_heading',
			array(
				'label'     => esc_html__( 'Initial Letter (no image)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'initial_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__initial',
				'fields_options' => array(
					'typography'  => array( 'default' => 'custom' ),
					'font_weight' => array( 'default' => '700' ),
				),
			)
		);

		$this->add_control(
			'initial_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__initial' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'initial_bg',
			array(
				'label'       => esc_html__( 'Background (overrides the colour rotation)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'selectors'   => array( '{{WRAPPER}} .xtra-whatsapp__avatar' => '--xtra-wa-av: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// Status.
		$this->start_controls_section(
			'section_style_status',
			array(
				'label'     => esc_html__( 'Online / Offline Status', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'mode' => 'floating_chat' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'status_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__agent-status',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array( 'default' => array( 'size' => 12, 'unit' => 'px' ) ),
				),
			)
		);

		$this->add_responsive_control(
			'dot_size',
			array(
				'label'      => esc_html__( 'Dot Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 6, 'max' => 24 ) ),
				'default'    => array( 'size' => 12, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__dot' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'dot_online',
			array(
				'label'     => esc_html__( 'Online Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#22C55E',
				'selectors' => array( '{{WRAPPER}} .is-online .xtra-whatsapp__dot' => 'background-color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'dot_offline',
			array(
				'label'     => esc_html__( 'Offline Dot Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#9CA3AF',
				'selectors' => array( '{{WRAPPER}} .is-offline .xtra-whatsapp__dot' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'dot_border_color',
			array(
				'label'     => esc_html__( 'Dot Ring Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#FFFFFF',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__dot' => 'border-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'status_online_color',
			array(
				'label'     => esc_html__( 'Online Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0A7D3B',
				'selectors' => array( '{{WRAPPER}} .is-online .xtra-whatsapp__agent-status' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'status_offline_color',
			array(
				'label'     => esc_html__( 'Offline Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#5B6670',
				'selectors' => array( '{{WRAPPER}} .is-offline .xtra-whatsapp__agent-status' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'offline_opacity',
			array(
				'label'      => esc_html__( 'Offline Agent Opacity', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'range'      => array( 'px' => array( 'min' => 0.3, 'max' => 1, 'step' => 0.05 ) ),
				'default'    => array( 'size' => 0.72 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__agent.is-offline' => '--xtra-wa-offline: {{SIZE}};' ),
				'separator'  => 'before',
				'description' => esc_html__( 'Dims offline agents. They remain clickable.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		// Footer.
		$this->start_controls_section(
			'section_style_footer',
			array(
				'label'     => esc_html__( 'Chat Footer', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'mode'        => 'floating_chat',
					'chat_footer!' => '',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'           => 'footer_typography',
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__footer',
				'fields_options' => array(
					'typography' => array( 'default' => 'custom' ),
					'font_size'  => array( 'default' => array( 'size' => 12, 'unit' => 'px' ) ),
				),
			)
		);

		$this->add_control(
			'footer_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#54656F',
				'selectors' => array( '{{WRAPPER}} .xtra-whatsapp__footer' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'footer_bg',
				'types'          => array( 'classic', 'gradient' ),
				'selector'       => '{{WRAPPER}} .xtra-whatsapp__footer',
				'fields_options' => array(
					'background' => array( 'default' => 'classic' ),
					'color'      => array( 'default' => '#F7F5F2' ),
				),
			)
		);

		$this->add_responsive_control(
			'footer_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-whatsapp__footer' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * Render.
	 * ------------------------------------------------------------------ */

	/**
	 * Inline SVG WhatsApp logo (Simple Icons path, CC0). Used when no icon is chosen.
	 */
	private function get_logo_svg( string $class = 'xtra-whatsapp__logo' ): string {
		return '<svg class="' . esc_attr( $class ) . '" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/></svg>';
	}

	private function get_close_svg(): string {
		return '<svg class="xtra-whatsapp__close-icon" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" d="M6 6l12 12M18 6L6 18"/></svg>';
	}

	private function get_arrow_svg(): string {
		return '<svg class="xtra-whatsapp__arrow" viewBox="0 0 24 24" width="1em" height="1em" aria-hidden="true" focusable="false" xmlns="http://www.w3.org/2000/svg"><path fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>';
	}

	/**
	 * Resolves {page_title}, {site_name}, {agent_name} server-side. {page_url} is left for JS.
	 *
	 * @param string $template   Message with tokens.
	 * @param string $agent_name Agent name.
	 */
	private function resolve_message( string $template, string $agent_name ): string {
		$template = sanitize_textarea_field( $template );
		if ( '' === $template ) {
			return '';
		}

		if ( is_singular() ) {
			$page_title = get_the_title( (int) get_queried_object_id() );
		} else {
			$page_title = wp_get_document_title();
		}

		$clean = static function ( $value ): string {
			$value = html_entity_decode( wp_strip_all_tags( (string) $value ), ENT_QUOTES, 'UTF-8' );
			// Remove braces so a title can never inject another token.
			return trim( str_replace( array( '{', '}' ), '', $value ) );
		};

		$text = strtr(
			$template,
			array(
				'{page_title}' => $clean( $page_title ),
				'{site_name}'  => $clean( get_bloginfo( 'name' ) ),
				'{agent_name}' => $clean( $agent_name ),
			)
		);

		return mb_substr( $text, 0, 1500 );
	}

	/**
	 * Builds the link prefix (up to and including "text=") and the plain link.
	 *
	 * @return array{base: string, plain: string}
	 */
	private function build_link_parts( string $number, string $host ): array {
		if ( 'api' === $host ) {
			$plain = 'https://api.whatsapp.com/send?phone=' . $number;
			return array(
				'base'  => $plain . '&text=',
				'plain' => $plain,
			);
		}

		$plain = 'https://wa.me/' . $number;
		return array(
			'base'  => $plain . '?text=',
			'plain' => $plain,
		);
	}

	private function get_fallback_page_url(): string {
		if ( is_singular() ) {
			$permalink = get_permalink( (int) get_queried_object_id() );
			if ( $permalink ) {
				return $permalink;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Validates agents and computes link + status for each.
	 *
	 * @param array $settings Widget settings.
	 * @return array{agents: array, invalid: array}
	 */
	private function prepare_agents( array $settings ): array {
		$agents  = array();
		$invalid = array();
		$country = isset( $settings['country_code'] ) ? (string) $settings['country_code'] : '';
		$host    = ( isset( $settings['link_host'] ) && 'api' === $settings['link_host'] ) ? 'api' : 'wa_me';
		$global  = isset( $settings['message'] ) ? (string) $settings['message'] : '';
		$now     = new \DateTimeImmutable( 'now', wp_timezone() );
		$fallback_url = $this->get_fallback_page_url();
		$online_text  = isset( $settings['online_text'] ) && '' !== $settings['online_text'] ? (string) $settings['online_text'] : __( 'Online', 'talindo-addons-for-elementor' );
		$offline_text = isset( $settings['offline_text'] ) && '' !== $settings['offline_text'] ? (string) $settings['offline_text'] : __( 'Offline', 'talindo-addons-for-elementor' );

		$items = isset( $settings['agents'] ) && is_array( $settings['agents'] ) ? $settings['agents'] : array();

		foreach ( $items as $index => $item ) {
			$name   = isset( $item['name'] ) ? sanitize_text_field( (string) $item['name'] ) : '';
			$raw    = isset( $item['number'] ) ? trim( (string) $item['number'] ) : '';
			$number = self::normalize_number( $raw, $country );

			if ( '' === $number ) {
				$invalid[] = array(
					'index' => $index + 1,
					'name'  => $name,
					'raw'   => $raw,
				);
				continue;
			}

			$template = isset( $item['message'] ) && '' !== trim( (string) $item['message'] ) ? (string) $item['message'] : $global;
			$text     = $this->resolve_message( $template, $name );
			$parts    = $this->build_link_parts( $number, $host );
			$href     = '' === $text ? $parts['plain'] : $parts['base'] . rawurlencode( str_replace( '{page_url}', $fallback_url, $text ) );

			$availability = isset( $item['availability'] ) ? (string) $item['availability'] : 'always';
			$online       = true;
			$hours        = null;
			$status_text  = $online_text;

			if ( 'offline' === $availability ) {
				$online      = false;
				$status_text = self::plain_offline( $offline_text );
			} elseif ( 'hours' === $availability ) {
				$days = array();
				foreach ( (array) ( $item['days'] ?? array() ) as $day ) {
					if ( is_numeric( $day ) && (int) $day >= 0 && (int) $day <= 6 ) {
						$days[] = (int) $day;
					}
				}
				$days  = array_values( array_unique( $days ) );
				$open  = self::parse_time( (string) ( $item['open_time'] ?? '' ), 540 );
				$close = self::parse_time( (string) ( $item['close_time'] ?? '' ), 1020 );
				$eval  = self::evaluate_hours( $days, $open, $close, $now );
				$hours = array(
					'd' => $days,
					'o' => $open,
					'c' => $close,
				);

				$online = $eval['online'];
				if ( $online ) {
					$status_text = $online_text;
				} elseif ( '' !== $eval['next'] ) {
					$status_text = str_replace( '{time}', $eval['next'], $offline_text );
				} else {
					$status_text = self::plain_offline( $offline_text );
				}
			}

			$avatar_url = '';
			if ( ! empty( $item['avatar']['id'] ) ) {
				$avatar_url = (string) wp_get_attachment_image_url( (int) $item['avatar']['id'], 'thumbnail' );
			}
			if ( '' === $avatar_url && ! empty( $item['avatar']['url'] ) ) {
				$avatar_url = (string) $item['avatar']['url'];
			}

			$initial = '' !== $name ? mb_substr( $name, 0, 1 ) : '#';
			if ( function_exists( 'mb_strtoupper' ) ) {
				$initial = mb_strtoupper( $initial );
			}

			$agents[] = array(
				'name'        => $name,
				'role'        => isset( $item['role'] ) ? sanitize_text_field( (string) $item['role'] ) : '',
				'avatar'      => $avatar_url,
				'initial'     => $initial,
				'href'        => $href,
				'base'        => $parts['base'],
				'text'        => $text,
				'online'      => $online,
				'hours'       => $hours,
				'status_text' => $status_text,
				'color'       => count( $agents ) % 5,
			);
		}

		return array(
			'agents'  => $agents,
			'invalid' => $invalid,
		);
	}

	/**
	 * Adds the link attributes shared by every WhatsApp link.
	 *
	 * @param string $key      Render attribute key.
	 * @param array  $agent    Prepared agent.
	 * @param bool   $new_tab  Open in a new tab.
	 * @param string $class    CSS classes.
	 */
	private function add_agent_attributes( string $key, array $agent, bool $new_tab, string $class ): void {
		$attributes = array(
			'class'              => $class,
			'href'               => $agent['href'],
			'data-xtra-wa-link'  => '1',
			'data-wa-base'       => $agent['base'],
			'data-wa-agent'      => $agent['name'],
		);
		if ( '' !== $agent['text'] ) {
			$attributes['data-wa-text'] = $agent['text'];
		}
		if ( $new_tab ) {
			$attributes['target'] = '_blank';
			$attributes['rel']    = 'noopener noreferrer';
		}
		if ( ! empty( $agent['hours'] ) ) {
			$attributes['data-hours'] = wp_json_encode( $agent['hours'] );
		}
		$this->add_render_attribute( $key, $attributes );
	}

	private function render_launcher_icon( array $settings ): void {
		$icon = isset( $settings['button_icon'] ) && is_array( $settings['button_icon'] ) ? $settings['button_icon'] : array();
		echo '<span class="xtra-whatsapp__btn-icon" aria-hidden="true">';
		if ( ! empty( $icon['value'] ) ) {
			Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
		} else {
			echo $this->get_logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static, escaped markup.
		}
		echo '</span>';
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$is_edit  = \Elementor\Plugin::$instance->editor->is_edit_mode();

		$mode = isset( $settings['mode'] ) && in_array( $settings['mode'], array( 'inline', 'floating_button', 'floating_chat' ), true ) ? $settings['mode'] : 'floating_chat';
		$prep = $this->prepare_agents( $settings );

		$agents  = $prep['agents'];
		$invalid = $prep['invalid'];

		if ( ! $agents ) {
			if ( $is_edit ) {
				$this->render_editor_notice( $invalid, true );
			}
			return;
		}

		$new_tab = 'yes' === ( $settings['open_new_tab'] ?? 'yes' );

		if ( 'inline' === $mode ) {
			$this->render_inline( $settings, $agents, $new_tab, $is_edit, $invalid );
			return;
		}

		$this->render_floating( $settings, $mode, $agents, $new_tab, $is_edit, $invalid );
	}

	/**
	 * Editor-only notice for numbers that could not be normalised.
	 *
	 * @param array $invalid Invalid agent rows.
	 * @param bool  $empty   True when no valid agent is left.
	 */
	private function render_editor_notice( array $invalid, bool $empty = false ): void {
		if ( ! $invalid && ! $empty ) {
			return;
		}
		?>
		<div class="xtra-whatsapp__notice" role="note">
			<strong><?php esc_html_e( 'WhatsApp widget', 'talindo-addons-for-elementor' ); ?></strong>
			<?php if ( $empty && ! $invalid ) : ?>
				<span><?php esc_html_e( 'Add at least one agent with a WhatsApp number.', 'talindo-addons-for-elementor' ); ?></span>
			<?php endif; ?>
			<?php foreach ( $invalid as $row ) : ?>
				<span>
					<?php
					printf(
						/* translators: 1: agent row number, 2: agent name, 3: entered number. */
						esc_html__( 'Agent #%1$d %2$s: the number "%3$s" is not valid. Use 8–15 digits with the country code, e.g. +1 202 555 0143. This agent is hidden on the live site.', 'talindo-addons-for-elementor' ),
						(int) $row['index'],
						esc_html( $row['name'] ),
						esc_html( $row['raw'] )
					);
					?>
				</span>
			<?php endforeach; ?>
		</div>
		<?php
	}

	private function render_status_dot(): void {
		echo '<span class="xtra-whatsapp__dot" aria-hidden="true"></span>';
	}

	private function render_inline( array $settings, array $agents, bool $new_tab, bool $is_edit, array $invalid ): void {
		$position = isset( $settings['button_agent'] ) ? max( 1, (int) $settings['button_agent'] ) : 1;
		$agent    = $agents[ min( $position, count( $agents ) ) - 1 ];

		$label = isset( $settings['button_text'] ) ? (string) $settings['button_text'] : '';
		$aria  = isset( $settings['button_aria_label'] ) ? (string) $settings['button_aria_label'] : '';

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'              => array( 'xtra-whatsapp', 'xtra-whatsapp--mode-inline' ),
				'data-xtra-whatsapp' => $this->get_js_config( $settings, 'inline', $is_edit ),
			)
		);
		if ( $is_edit ) {
			$this->add_render_attribute( 'wrapper', 'data-editor', '1' );
		}

		$classes = 'xtra-whatsapp__btn xtra-whatsapp__btn--inline xtra-whatsapp__btn--icon-' . ( 'right' === ( $settings['icon_position'] ?? 'left' ) ? 'right' : 'left' ) . ' xtra-focusable ' . ( $agent['online'] ? 'is-online' : 'is-offline' );
		$this->add_agent_attributes( 'link', $agent, $new_tab, $classes );
		if ( '' === trim( $label ) && '' !== $aria ) {
			$this->add_render_attribute( 'link', 'aria-label', $aria );
		}
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<a <?php $this->print_render_attribute_string( 'link' ); ?>>
				<?php $this->render_launcher_icon( $settings ); ?>
				<?php if ( '' !== trim( $label ) ) : ?>
					<span class="xtra-whatsapp__btn-label"><?php echo esc_html( $label ); ?></span>
				<?php endif; ?>
				<?php if ( 'yes' === ( $settings['button_show_status'] ?? '' ) ) : ?>
					<?php $this->render_status_dot(); ?>
				<?php endif; ?>
			</a>
			<?php $this->render_editor_notice( $invalid ); ?>
		</div>
		<?php
	}

	/**
	 * JSON config read by the JS handler.
	 */
	private function get_js_config( array $settings, string $mode, bool $is_edit ): string {
		$delay  = isset( $settings['show_delay'] ) ? (float) $settings['show_delay'] : 0;
		$scroll = ( 'yes' === ( $settings['scroll_trigger'] ?? '' ) && isset( $settings['scroll_percent']['size'] ) ) ? (int) $settings['scroll_percent']['size'] : 0;

		$utm = null;
		if ( 'yes' === ( $settings['utm_enable'] ?? '' ) ) {
			$utm = array(
				'source'   => sanitize_text_field( (string) ( $settings['utm_source'] ?? '' ) ),
				'medium'   => sanitize_text_field( (string) ( $settings['utm_medium'] ?? '' ) ),
				'campaign' => sanitize_text_field( (string) ( $settings['utm_campaign'] ?? '' ) ),
			);
		}

		$offline_text = isset( $settings['offline_text'] ) && '' !== $settings['offline_text'] ? (string) $settings['offline_text'] : __( 'Offline', 'talindo-addons-for-elementor' );

		$config = array(
			'id'           => $this->get_id(),
			'mode'         => $mode,
			'editor'       => $is_edit,
			'delay'        => (int) round( max( 0, min( 120, $delay ) ) * 1000 ),
			'scroll'       => max( 0, min( 100, $scroll ) ),
			'closeOutside' => 'yes' === ( $settings['close_outside'] ?? 'yes' ),
			'query'        => 'yes' === ( $settings['url_query'] ?? '' ),
			'dataLayer'    => 'yes' === ( $settings['datalayer_events'] ?? '' ),
			'utm'          => $utm,
			'tz'           => wp_timezone_string(),
			'lang'         => get_bloginfo( 'language' ),
			'onlineText'   => isset( $settings['online_text'] ) && '' !== $settings['online_text'] ? (string) $settings['online_text'] : __( 'Online', 'talindo-addons-for-elementor' ),
			'offlineText'  => $offline_text,
			'offlinePlain' => self::plain_offline( $offline_text ),
			'bubble'       => array(
				'show'     => 'yes' === ( $settings['show_bubble'] ?? 'yes' ) && '' !== trim( (string) ( $settings['bubble_text'] ?? '' ) ),
				'delay'    => (int) round( max( 0, min( 120, (float) ( $settings['bubble_delay'] ?? 4 ) ) ) * 1000 ),
				'autohide' => (int) round( max( 0, min( 300, (float) ( $settings['bubble_autohide'] ?? 0 ) ) ) * 1000 ),
				'remember' => 'yes' === ( $settings['bubble_remember'] ?? 'yes' ),
			),
		);

		return (string) wp_json_encode( $config );
	}

	private function render_floating( array $settings, string $mode, array $agents, bool $new_tab, bool $is_edit, array $invalid ): void {
		$id        = sanitize_html_class( (string) $this->get_id() );
		$is_chat   = 'floating_chat' === $mode;
		$position  = isset( $settings['position'] ) && in_array( $settings['position'], $this->get_positions(), true ) ? $settings['position'] : 'bottom-right';
		$animation = isset( $settings['chat_animation'] ) && in_array( $settings['chat_animation'], array( 'fade-up', 'scale', 'fade' ), true ) ? $settings['chat_animation'] : 'fade-up';
		$show_on   = isset( $settings['show_on'] ) ? array_intersect( (array) $settings['show_on'], $this->get_devices() ) : $this->get_devices();
		$delayed   = ! $is_edit && ( (float) ( $settings['show_delay'] ?? 0 ) > 0 || ( 'yes' === ( $settings['scroll_trigger'] ?? '' ) ) );
		$open      = $is_edit && $is_chat && 'yes' === ( $settings['editor_open'] ?? 'yes' );

		$wrapper_classes = array(
			'xtra-whatsapp',
			'xtra-whatsapp--mode-' . ( $is_chat ? 'chat' : 'button' ),
			'xtra-whatsapp--pos-' . $position,
			'xtra-whatsapp--anim-' . $animation,
		);
		if ( 'yes' === ( $settings['pulse'] ?? 'yes' ) ) {
			$wrapper_classes[] = 'xtra-whatsapp--pulse';
		}
		if ( $is_edit ) {
			$wrapper_classes[] = 'xtra-whatsapp--editor';
		} else {
			// Elementor's own responsive visibility classes honour the site's breakpoints.
			$hide = array(
				'desktop' => array( 'desktop', 'laptop', 'widescreen' ),
				'tablet'  => array( 'tablet', 'tablet_extra' ),
				'mobile'  => array( 'mobile', 'mobile_extra' ),
			);
			foreach ( $hide as $device => $classes ) {
				if ( in_array( $device, $show_on, true ) ) {
					continue;
				}
				foreach ( $classes as $class ) {
					$wrapper_classes[] = 'elementor-hidden-' . $class;
				}
			}
		}

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'              => $wrapper_classes,
				'data-xtra-whatsapp' => $this->get_js_config( $settings, $is_chat ? 'chat' : 'button', $is_edit ),
			)
		);
		if ( $is_edit ) {
			$this->add_render_attribute( 'wrapper', 'data-editor', '1' );
		}

		$float_classes = 'xtra-whatsapp__float' . ( $delayed ? ' xtra-whatsapp__float--wait' : '' ) . ( $open ? ' is-open' : '' );

		$panel_id = 'xtra-wa-panel-' . $id;
		$label    = isset( $settings['button_text'] ) ? trim( (string) $settings['button_text'] ) : '';
		$aria     = isset( $settings['button_aria_label'] ) && '' !== trim( (string) $settings['button_aria_label'] ) ? (string) $settings['button_aria_label'] : __( 'Chat WhatsApp', 'talindo-addons-for-elementor' );
		$show_lbl = 'yes' === ( $settings['show_label'] ?? '' ) && '' !== $label;
		$btn_cls  = 'xtra-whatsapp__btn xtra-whatsapp__btn--launcher xtra-focusable xtra-whatsapp__btn--icon-' . ( 'right' === ( $settings['icon_position'] ?? 'left' ) ? 'right' : 'left' ) . ( $show_lbl ? ' xtra-whatsapp__btn--label' : '' );

		$bubble_text = isset( $settings['bubble_text'] ) ? trim( (string) $settings['bubble_text'] ) : '';
		$has_bubble  = 'yes' === ( $settings['show_bubble'] ?? 'yes' ) && '' !== $bubble_text;

		// Floating button mode links straight to one agent.
		$single = null;
		if ( ! $is_chat ) {
			$position_no = isset( $settings['button_agent'] ) ? max( 1, (int) $settings['button_agent'] ) : 1;
			$single      = $agents[ min( $position_no, count( $agents ) ) - 1 ];
			$this->add_agent_attributes( 'launcher_link', $single, $new_tab, $btn_cls . ' ' . ( $single['online'] ? 'is-online' : 'is-offline' ) );
			if ( ! $show_lbl ) {
				$this->add_render_attribute( 'launcher_link', 'aria-label', $aria );
			}
			$this->add_agent_attributes( 'bubble_link', $single, $new_tab, 'xtra-whatsapp__bubble-main' );
		}

		$editor_tag = sprintf(
			/* translators: 1: mode label, 2: position label. */
			__( 'WhatsApp — %1$s · %2$s (shown inline in the editor)', 'talindo-addons-for-elementor' ),
			$is_chat ? __( 'Floating chat box', 'talindo-addons-for-elementor' ) : __( 'Floating button', 'talindo-addons-for-elementor' ),
			str_replace( '-', ' ', $position )
		);
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<?php if ( $is_edit ) : ?>
				<span class="xtra-whatsapp__editor-tag"><?php echo esc_html( $editor_tag ); ?></span>
			<?php endif; ?>
			<div class="<?php echo esc_attr( $float_classes ); ?>">
				<div class="xtra-whatsapp__anchor">
				<?php if ( $has_bubble ) : ?>
					<div class="xtra-whatsapp__bubble"<?php echo $is_edit ? '' : ' hidden'; ?>>
						<?php if ( $is_chat ) : ?>
							<button type="button" class="xtra-whatsapp__bubble-main xtra-focusable"><?php echo esc_html( $bubble_text ); ?></button>
						<?php else : ?>
							<a <?php $this->print_render_attribute_string( 'bubble_link' ); ?>><?php echo esc_html( $bubble_text ); ?></a>
						<?php endif; ?>
						<button type="button" class="xtra-whatsapp__bubble-close xtra-focusable" aria-label="<?php echo esc_attr( (string) ( $settings['bubble_dismiss_label'] ?? __( 'Dismiss', 'talindo-addons-for-elementor' ) ) ); ?>">
							<?php echo $this->get_close_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
						</button>
					</div>
				<?php endif; ?>

				<?php if ( $is_chat ) : ?>
					<?php $this->render_panel( $settings, $agents, $new_tab, $panel_id, $open ); ?>

					<button type="button" class="<?php echo esc_attr( $btn_cls ); ?>" aria-haspopup="dialog" aria-expanded="<?php echo $open ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $panel_id ); ?>"<?php echo $show_lbl ? '' : ' aria-label="' . esc_attr( $aria ) . '"'; ?>>
						<?php $this->render_launcher_icon( $settings ); ?>
						<span class="xtra-whatsapp__btn-close" aria-hidden="true"><?php echo $this->get_close_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></span>
						<?php if ( $show_lbl ) : ?>
							<span class="xtra-whatsapp__btn-label"><?php echo esc_html( $label ); ?></span>
						<?php endif; ?>
					</button>
				<?php else : ?>
					<a <?php $this->print_render_attribute_string( 'launcher_link' ); ?>>
						<?php $this->render_launcher_icon( $settings ); ?>
						<?php if ( $show_lbl ) : ?>
							<span class="xtra-whatsapp__btn-label"><?php echo esc_html( $label ); ?></span>
						<?php endif; ?>
						<?php if ( 'yes' === ( $settings['button_show_status'] ?? '' ) ) : ?>
							<?php $this->render_status_dot(); ?>
						<?php endif; ?>
					</a>
				<?php endif; ?>
				</div>
			</div>
			<?php $this->render_editor_notice( $invalid ); ?>
		</div>
		<?php
	}

	private function render_panel( array $settings, array $agents, bool $new_tab, string $panel_id, bool $open ): void {
		$title    = isset( $settings['chat_title'] ) ? (string) $settings['chat_title'] : '';
		$subtitle = isset( $settings['chat_subtitle'] ) ? (string) $settings['chat_subtitle'] : '';
		$intro    = isset( $settings['chat_intro'] ) ? (string) $settings['chat_intro'] : '';
		$footer   = isset( $settings['chat_footer'] ) ? (string) $settings['chat_footer'] : '';
		$close    = isset( $settings['close_label'] ) && '' !== $settings['close_label'] ? (string) $settings['close_label'] : __( 'Close', 'talindo-addons-for-elementor' );
		$status   = 'yes' === ( $settings['show_status'] ?? 'yes' );
		$aria     = '' !== trim( $title ) ? $title : __( 'WhatsApp chat', 'talindo-addons-for-elementor' );
		?>
		<div class="xtra-whatsapp__panel<?php echo $open ? ' is-open' : ''; ?>" id="<?php echo esc_attr( $panel_id ); ?>" role="dialog" aria-label="<?php echo esc_attr( $aria ); ?>" tabindex="-1"<?php echo $open ? '' : ' hidden'; ?>>
			<div class="xtra-whatsapp__header">
				<span class="xtra-whatsapp__header-icon" aria-hidden="true"><?php echo $this->get_logo_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></span>
				<div class="xtra-whatsapp__header-text">
					<?php if ( '' !== trim( $title ) ) : ?>
						<p class="xtra-whatsapp__title"><?php echo esc_html( $title ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== trim( $subtitle ) ) : ?>
						<p class="xtra-whatsapp__subtitle"><?php echo esc_html( $subtitle ); ?></p>
					<?php endif; ?>
				</div>
				<button type="button" class="xtra-whatsapp__close xtra-focusable" aria-label="<?php echo esc_attr( $close ); ?>">
					<?php echo $this->get_close_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?>
				</button>
			</div>

			<div class="xtra-whatsapp__body">
				<?php if ( '' !== trim( $intro ) ) : ?>
					<p class="xtra-whatsapp__intro"><?php echo esc_html( $intro ); ?></p>
				<?php endif; ?>

				<ul class="xtra-whatsapp__agents">
					<?php
					foreach ( $agents as $i => $agent ) :
						$key = 'agent_' . $i;
						$this->add_agent_attributes( $key, $agent, $new_tab, 'xtra-whatsapp__agent xtra-focusable ' . ( $agent['online'] ? 'is-online' : 'is-offline' ) );
						?>
						<li class="xtra-whatsapp__agents-item">
							<a <?php $this->print_render_attribute_string( $key ); ?>>
								<span class="xtra-whatsapp__avatar xtra-whatsapp__avatar--c<?php echo (int) $agent['color']; ?>">
									<?php if ( '' !== $agent['avatar'] ) : ?>
										<img class="xtra-whatsapp__avatar-img" src="<?php echo esc_url( $agent['avatar'] ); ?>" alt="" width="96" height="96" loading="lazy" decoding="async" />
									<?php else : ?>
										<span class="xtra-whatsapp__initial" aria-hidden="true"><?php echo esc_html( $agent['initial'] ); ?></span>
									<?php endif; ?>
									<span class="xtra-whatsapp__dot" aria-hidden="true"></span>
								</span>
								<span class="xtra-whatsapp__agent-info">
									<?php if ( '' !== $agent['role'] ) : ?>
										<span class="xtra-whatsapp__agent-role"><?php echo esc_html( $agent['role'] ); ?></span>
									<?php endif; ?>
									<span class="xtra-whatsapp__agent-name"><?php echo esc_html( $agent['name'] ); ?></span>
									<?php if ( $status ) : ?>
										<span class="xtra-whatsapp__agent-status" data-xtra-wa-status><?php echo esc_html( $agent['status_text'] ); ?></span>
									<?php endif; ?>
								</span>
								<span class="xtra-whatsapp__agent-go" aria-hidden="true"><?php echo $this->get_arrow_svg(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup. ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			</div>

			<?php if ( '' !== trim( $footer ) ) : ?>
				<div class="xtra-whatsapp__footer"><?php echo esc_html( $footer ); ?></div>
			<?php endif; ?>
		</div>
		<?php
	}
}
