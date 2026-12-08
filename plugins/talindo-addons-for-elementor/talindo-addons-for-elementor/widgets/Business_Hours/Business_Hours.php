<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Business Hours — weekly schedule with live OPEN / CLOSED badge, special dates and three layouts.
 *
 * The schedule is rendered server-side (using the site timezone and locale) and embedded as JSON in a
 * data attribute so the frontend script can recompute the open/closed state in the site timezone without
 * depending on a cached page. The PHP and JS state algorithms are intentionally identical.
 */
class Business_Hours extends \Elementor\Widget_Base {

	/**
	 * Day key => JS/PHP weekday number (0 = Sunday).
	 *
	 * @var array<string,int>
	 */
	private static $day_map = array(
		'mon' => 1,
		'tue' => 2,
		'wed' => 3,
		'thu' => 4,
		'fri' => 5,
		'sat' => 6,
		'sun' => 0,
	);

	public function get_name(): string {
		return 'xtra-business-hours';
	}

	public function get_title(): string {
		return esc_html__( 'Business Hours', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-clock-o';
	}

	public function get_categories(): array {
		return array( 'xtra-marketing' );
	}

	public function get_keywords(): array {
		return array( 'business', 'hours', 'opening', 'schedule', 'open', 'closed', 'jam', 'buka', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/business-hours/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-business-hours' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-business-hours', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/* ------------------------------------------------------------------ */
	/* Controls                                                           */
	/* ------------------------------------------------------------------ */

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/**
	 * Day select options.
	 *
	 * @return array<string,string>
	 */
	private function day_options(): array {
		return array(
			'mon' => esc_html__( 'Monday', 'talindo-addons-for-elementor' ),
			'tue' => esc_html__( 'Tuesday', 'talindo-addons-for-elementor' ),
			'wed' => esc_html__( 'Wednesday', 'talindo-addons-for-elementor' ),
			'thu' => esc_html__( 'Thursday', 'talindo-addons-for-elementor' ),
			'fri' => esc_html__( 'Friday', 'talindo-addons-for-elementor' ),
			'sat' => esc_html__( 'Saturday', 'talindo-addons-for-elementor' ),
			'sun' => esc_html__( 'Sunday', 'talindo-addons-for-elementor' ),
		);
	}

	/**
	 * Adds a time-of-day picker control (flatpickr, HH:MM) to a repeater or the widget.
	 *
	 * @param \Elementor\Repeater $repeater Repeater instance.
	 * @param string              $id       Control id.
	 * @param string              $label    Label.
	 * @param string              $default  Default HH:MM value.
	 * @param array               $condition Conditions.
	 */
	private function add_time_field( $repeater, string $id, string $label, string $default, array $condition = array() ): void {
		$args = array(
			'label'          => $label,
			'type'           => \Elementor\Controls_Manager::DATE_TIME,
			'default'        => $default,
			'picker_options' => array(
				'enableTime'    => true,
				'noCalendar'    => true,
				'dateFormat'    => 'H:i',
				'time_24hr'     => true,
				'minuteIncrement' => 5,
			),
			'description'    => esc_html__( 'HH:MM, 24-hour. Use 24:00 for midnight. A close time earlier than the open time means the range ends after midnight.', 'talindo-addons-for-elementor' ),
			'label_block'    => false,
		);
		if ( $condition ) {
			$args['condition'] = $condition;
		}
		$repeater->add_control( $id, $args );
	}

	private function register_content_controls(): void {
		$c = \Elementor\Controls_Manager::class;

		/* ---- General ---- */
		$this->start_controls_section(
			'section_general',
			array(
				'label' => esc_html__( 'General', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'    => $c::SELECT,
				'default' => 'list',
				'options' => array(
					'list'  => esc_html__( 'List rows', 'talindo-addons-for-elementor' ),
					'table' => esc_html__( 'Two-column table', 'talindo-addons-for-elementor' ),
					'card'  => esc_html__( 'Compact card (badge on top)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'show_title',
			array(
				'label'        => esc_html__( 'Show Title', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'default'     => __( 'Opening Hours', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'     => esc_html__( 'Title HTML Tag', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => 'h3',
				'options'   => array(
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'h5'  => 'H5',
					'h6'  => 'H6',
					'div' => 'div',
					'p'   => 'p',
				),
				'condition' => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'title_icon',
			array(
				'label'       => esc_html__( 'Title Icon', 'talindo-addons-for-elementor' ),
				'type'        => $c::ICONS,
				'default'     => array(
					'value'   => 'far fa-clock',
					'library' => 'fa-regular',
				),
				'skin'        => 'inline',
				'label_block' => false,
				'condition'   => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_control(
			'show_description',
			array(
				'label'        => esc_html__( 'Show Description', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'description',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXTAREA,
				'rows'      => 2,
				'default'   => __( 'Walk-ins are welcome during opening hours.', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'show_description' => 'yes' ),
			)
		);

		$this->end_controls_section();

		/* ---- Schedule ---- */
		$this->start_controls_section(
			'section_schedule',
			array(
				'label' => esc_html__( 'Weekly Schedule', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_CONTENT,
			)
		);

		$repeater = new \Elementor\Repeater();

		$repeater->add_control(
			'day',
			array(
				'label'   => esc_html__( 'Day', 'talindo-addons-for-elementor' ),
				'type'    => $c::SELECT,
				'default' => 'mon',
				'options' => $this->day_options(),
			)
		);

		$repeater->add_control(
			'closed',
			array(
				'label'        => esc_html__( 'Closed all day', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_time_field( $repeater, 'open_1', esc_html__( 'Opens', 'talindo-addons-for-elementor' ), '09:00', array( 'closed!' => 'yes' ) );
		$this->add_time_field( $repeater, 'close_1', esc_html__( 'Closes', 'talindo-addons-for-elementor' ), '17:00', array( 'closed!' => 'yes' ) );

		$repeater->add_control(
			'second_range',
			array(
				'label'        => esc_html__( 'Second time range (e.g. after lunch break)', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'closed!' => 'yes' ),
			)
		);

		$this->add_time_field(
			$repeater,
			'open_2',
			esc_html__( 'Reopens', 'talindo-addons-for-elementor' ),
			'13:00',
			array(
				'closed!'      => 'yes',
				'second_range' => 'yes',
			)
		);
		$this->add_time_field(
			$repeater,
			'close_2',
			esc_html__( 'Closes again', 'talindo-addons-for-elementor' ),
			'17:00',
			array(
				'closed!'      => 'yes',
				'second_range' => 'yes',
			)
		);

		$repeater->add_control(
			'custom_label',
			array(
				'label'       => esc_html__( 'Custom Day Label', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'placeholder' => esc_html__( 'e.g. Holiday hours', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the localized day name.', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'separator'   => 'before',
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'       => esc_html__( 'Row Icon', 'talindo-addons-for-elementor' ),
				'type'        => $c::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
			)
		);

		$repeater->add_control(
			'note',
			array(
				'label'       => esc_html__( 'Note', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'placeholder' => esc_html__( 'e.g. By appointment', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$short_days = '{ mon: "' . esc_attr__( 'Mon', 'talindo-addons-for-elementor' ) . '", tue: "' . esc_attr__( 'Tue', 'talindo-addons-for-elementor' ) . '", wed: "' . esc_attr__( 'Wed', 'talindo-addons-for-elementor' ) . '", thu: "' . esc_attr__( 'Thu', 'talindo-addons-for-elementor' ) . '", fri: "' . esc_attr__( 'Fri', 'talindo-addons-for-elementor' ) . '", sat: "' . esc_attr__( 'Sat', 'talindo-addons-for-elementor' ) . '", sun: "' . esc_attr__( 'Sun', 'talindo-addons-for-elementor' ) . '" }';

		$default_rows = array();
		foreach ( array( 'mon', 'tue', 'wed', 'thu', 'fri' ) as $day ) {
			$default_rows[] = array(
				'day'     => $day,
				'closed'  => '',
				'open_1'  => '09:00',
				'close_1' => '17:00',
			);
		}
		$default_rows[] = array(
			'day'     => 'sat',
			'closed'  => '',
			'open_1'  => '09:00',
			'close_1' => '13:00',
		);
		$default_rows[] = array(
			'day'    => 'sun',
			'closed' => 'yes',
		);

		$this->add_control(
			'schedule',
			array(
				'label'       => esc_html__( 'Days', 'talindo-addons-for-elementor' ),
				'type'        => $c::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => $default_rows,
				'title_field' => '<# var xtraDays = ' . $short_days . '; #>{{ xtraDays[ day ] }} &middot; {{ closed === "yes" ? "' . esc_attr__( 'Closed', 'talindo-addons-for-elementor' ) . '" : open_1 + "-" + close_1 + ( second_range === "yes" ? ", " + open_2 + "-" + close_2 : "" ) }}',
				'description' => esc_html__( 'Rows are shown in this order. A day left out of the list counts as closed.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'time_format',
			array(
				'label'     => esc_html__( 'Time Format', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => '12h',
				'options'   => array(
					'12h' => esc_html__( '12-hour (9:00 AM)', 'talindo-addons-for-elementor' ),
					'24h' => esc_html__( '24-hour (09:00)', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'trim_minutes',
			array(
				'label'        => esc_html__( 'Hide ":00" Minutes', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Shows 9 AM instead of 9:00 AM.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'time_format' => '12h' ),
			)
		);

		$this->add_control(
			'time_separator',
			array(
				'label'   => esc_html__( 'Open–Close Separator', 'talindo-addons-for-elementor' ),
				'type'    => $c::TEXT,
				'default' => ' – ',
			)
		);

		$this->add_control(
			'ranges_display',
			array(
				'label'   => esc_html__( 'Two Ranges Per Day', 'talindo-addons-for-elementor' ),
				'type'    => $c::SELECT,
				'default' => 'inline',
				'options' => array(
					'inline'  => esc_html__( 'Side by side', 'talindo-addons-for-elementor' ),
					'stacked' => esc_html__( 'Stacked', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'range_joiner',
			array(
				'label'     => esc_html__( 'Range Joiner', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => ', ',
				'condition' => array( 'ranges_display' => 'inline' ),
			)
		);

		$this->add_control(
			'day_format',
			array(
				'label'     => esc_html__( 'Day Names', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => 'full',
				'options'   => array(
					'full'  => esc_html__( 'Full (Monday)', 'talindo-addons-for-elementor' ),
					'short' => esc_html__( 'Short (Mon)', 'talindo-addons-for-elementor' ),
					'init'  => esc_html__( 'Initial (M)', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'group_days',
			array(
				'label'        => esc_html__( 'Group Identical Days', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Merges neighbouring rows with the same hours, e.g. "Mon – Fri 09:00 – 17:00". Rows with a custom label are never merged.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'group_separator',
			array(
				'label'     => esc_html__( 'Group Separator', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => '–',
				'condition' => array( 'group_days' => 'yes' ),
			)
		);

		$this->add_control(
			'closed_text',
			array(
				'label'     => esc_html__( 'Closed Day Text', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => __( 'Closed', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'all_day_text',
			array(
				'label'       => esc_html__( 'All-Day Text', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'default'     => __( 'Open 24 hours', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Shown when a range runs 00:00 to 24:00.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'show_today_tag',
			array(
				'label'        => esc_html__( 'Show "Today" Tag', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'today_tag_text',
			array(
				'label'     => esc_html__( 'Today Tag Text', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => __( 'Today', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_today_tag' => 'yes' ),
			)
		);

		$this->add_control(
			'show_leader',
			array(
				'label'        => esc_html__( 'Leader Line (day ··· time)', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'layout' => 'list' ),
			)
		);

		$this->add_control(
			'card_show_today',
			array(
				'label'        => esc_html__( 'Show Today\'s Hours Headline', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'card' ),
			)
		);

		$this->add_control(
			'card_show_week',
			array(
				'label'        => esc_html__( 'Show Full Week', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'card' ),
			)
		);

		$this->end_controls_section();

		/* ---- Status ---- */
		$this->start_controls_section(
			'section_status',
			array(
				'label' => esc_html__( 'Open / Closed Status', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_badge',
			array(
				'label'        => esc_html__( 'Show Live Badge', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Calculated in the site timezone (Settings → General) and refreshed every minute in the visitor\'s browser.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'badge_position',
			array(
				'label'     => esc_html__( 'Badge Position', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => 'top',
				'options'   => array(
					'top'    => esc_html__( 'Above title', 'talindo-addons-for-elementor' ),
					'title'  => esc_html__( 'Beside title', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Below schedule', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'open_label',
			array(
				'label'     => esc_html__( 'Open Label', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => __( 'Open now', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'closed_label',
			array(
				'label'     => esc_html__( 'Closed Label', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => __( 'Closed now', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'closing_soon_label',
			array(
				'label'       => esc_html__( 'Closing Soon Label', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'default'     => __( 'Closing soon', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Replaces the open label shortly before closing. Leave empty to keep the open label.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'soon_minutes',
			array(
				'label'     => esc_html__( 'Closing Soon Threshold (minutes)', 'talindo-addons-for-elementor' ),
				'type'      => $c::NUMBER,
				'min'       => 0,
				'max'       => 720,
				'step'      => 5,
				'default'   => 60,
				'condition' => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'badge_pulse',
			array(
				'label'        => esc_html__( 'Pulsing Dot', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Disabled automatically for visitors who prefer reduced motion.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'show_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'show_helper',
			array(
				'label'        => esc_html__( 'Show Helper Text', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'e.g. "Closes in 2h" or "Opens tomorrow at 9:00 AM".', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'helper_mode',
			array(
				'label'     => esc_html__( 'While Open, Show', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => 'countdown',
				'options'   => array(
					'countdown' => esc_html__( 'Countdown (Closes in 2h)', 'talindo-addons-for-elementor' ),
					'time'      => esc_html__( 'Clock time (Closes at 5:00 PM)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_helper' => 'yes' ),
			)
		);

		$helper_strings = array(
			'helper_closes_in'       => array( esc_html__( 'Countdown Text', 'talindo-addons-for-elementor' ), __( 'Closes in {duration}', 'talindo-addons-for-elementor' ), 'countdown' ),
			'helper_closes_at'       => array( esc_html__( 'Closing Time Text', 'talindo-addons-for-elementor' ), __( 'Closes at {time}', 'talindo-addons-for-elementor' ), 'time' ),
			'helper_opens_today'     => array( esc_html__( 'Opens Later Today Text', 'talindo-addons-for-elementor' ), __( 'Opens today at {time}', 'talindo-addons-for-elementor' ), '' ),
			'helper_opens_tomorrow'  => array( esc_html__( 'Opens Tomorrow Text', 'talindo-addons-for-elementor' ), __( 'Opens tomorrow at {time}', 'talindo-addons-for-elementor' ), '' ),
			'helper_opens_day'       => array( esc_html__( 'Opens Another Day Text', 'talindo-addons-for-elementor' ), __( 'Opens {day} at {time}', 'talindo-addons-for-elementor' ), '' ),
		);
		foreach ( $helper_strings as $id => $def ) {
			$condition = array( 'show_helper' => 'yes' );
			if ( '' !== $def[2] ) {
				$condition['helper_mode'] = $def[2];
			}
			$this->add_control(
				$id,
				array(
					'label'       => $def[0],
					'type'        => $c::TEXT,
					'default'     => $def[1],
					'label_block' => true,
					'description' => esc_html__( 'Placeholders: {duration}, {time}, {day}.', 'talindo-addons-for-elementor' ),
					'condition'   => $condition,
				)
			);
		}

		$this->end_controls_section();

		/* ---- Special dates ---- */
		$this->start_controls_section(
			'section_special',
			array(
				'label' => esc_html__( 'Holidays & Special Dates', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_CONTENT,
			)
		);

		$sp = new \Elementor\Repeater();

		$sp->add_control(
			'date',
			array(
				'label'          => esc_html__( 'Date', 'talindo-addons-for-elementor' ),
				'type'           => $c::DATE_TIME,
				'default'        => '2027-01-01',
				'picker_options' => array(
					'enableTime' => false,
					'dateFormat' => 'Y-m-d',
				),
			)
		);

		$sp->add_control(
			'date_end',
			array(
				'label'          => esc_html__( 'End Date (optional, for a range)', 'talindo-addons-for-elementor' ),
				'type'           => $c::DATE_TIME,
				'picker_options' => array(
					'enableTime' => false,
					'dateFormat' => 'Y-m-d',
				),
			)
		);

		$sp->add_control(
			'recurring',
			array(
				'label'        => esc_html__( 'Repeat Every Year', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$sp->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'default'     => __( 'New Year\'s Day', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$sp->add_control(
			'status',
			array(
				'label'   => esc_html__( 'Hours', 'talindo-addons-for-elementor' ),
				'type'    => $c::SELECT,
				'default' => 'closed',
				'options' => array(
					'closed' => esc_html__( 'Closed', 'talindo-addons-for-elementor' ),
					'custom' => esc_html__( 'Custom hours', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_time_field( $sp, 'open_1', esc_html__( 'Opens', 'talindo-addons-for-elementor' ), '10:00', array( 'status' => 'custom' ) );
		$this->add_time_field( $sp, 'close_1', esc_html__( 'Closes', 'talindo-addons-for-elementor' ), '14:00', array( 'status' => 'custom' ) );

		$sp->add_control(
			'second_range',
			array(
				'label'        => esc_html__( 'Second time range', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'status' => 'custom' ),
			)
		);

		$this->add_time_field(
			$sp,
			'open_2',
			esc_html__( 'Reopens', 'talindo-addons-for-elementor' ),
			'16:00',
			array(
				'status'       => 'custom',
				'second_range' => 'yes',
			)
		);
		$this->add_time_field(
			$sp,
			'close_2',
			esc_html__( 'Closes again', 'talindo-addons-for-elementor' ),
			'20:00',
			array(
				'status'       => 'custom',
				'second_range' => 'yes',
			)
		);

		$this->add_control(
			'special_dates',
			array(
				'label'       => esc_html__( 'Special Dates', 'talindo-addons-for-elementor' ),
				'type'        => $c::REPEATER,
				'fields'      => $sp->get_controls(),
				'default'     => array(
					array(
						'date'      => '2027-01-01',
						'recurring' => 'yes',
						'label'     => __( 'New Year\'s Day', 'talindo-addons-for-elementor' ),
						'status'    => 'closed',
					),
				),
				'title_field' => '{{ date }} &middot; {{ label }}',
				'description' => esc_html__( 'A special date overrides the weekly schedule for that day (and for the live badge). Dates use the site timezone.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'show_special_list',
			array(
				'label'        => esc_html__( 'List Upcoming Special Dates', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'special_heading',
			array(
				'label'     => esc_html__( 'List Heading', 'talindo-addons-for-elementor' ),
				'type'      => $c::TEXT,
				'default'   => __( 'Holidays & special hours', 'talindo-addons-for-elementor' ),
				'condition' => array( 'show_special_list' => 'yes' ),
			)
		);

		$this->add_control(
			'special_days_ahead',
			array(
				'label'       => esc_html__( 'Show Dates Within (days)', 'talindo-addons-for-elementor' ),
				'type'        => $c::NUMBER,
				'min'         => 1,
				'max'         => 366,
				'default'     => 60,
				'description' => esc_html__( 'The list is hidden when nothing falls inside this window.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_special_list' => 'yes' ),
			)
		);

		$this->add_control(
			'show_today_note',
			array(
				'label'        => esc_html__( 'Show Note When Today Is Special', 'talindo-addons-for-elementor' ),
				'type'         => $c::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'special_today_text',
			array(
				'label'       => esc_html__( 'Note Text', 'talindo-addons-for-elementor' ),
				'type'        => $c::TEXT,
				'default'     => __( 'Today: {label} — {hours}', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Placeholders: {label}, {hours}.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_today_note' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/* ---- Style helpers ---- */

	/**
	 * Adds typography + color controls into the currently open section.
	 *
	 * @param string $id       Control id prefix.
	 * @param string $selector Selector.
	 * @param string $label    Color label.
	 */
	private function add_text_style( string $id, string $selector, string $label = '' ): void {
		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => $id . '_typography',
				'selector' => $selector,
			)
		);
		$this->add_control(
			$id . '_color',
			array(
				'label'     => '' !== $label ? $label : esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => \Elementor\Controls_Manager::COLOR,
				'selectors' => array( $selector => 'color: {{VALUE}}' ),
			)
		);
	}

	/**
	 * Adds a responsive padding-style dimensions control.
	 *
	 * @param string $id        Control id.
	 * @param string $label     Label.
	 * @param array  $selectors Selector => property map (property name before the colon), e.g. 'padding'.
	 * @param string $prop      CSS property.
	 */
	private function add_box_dimensions( string $id, string $label, array $selectors, string $prop = 'padding' ): void {
		$map = array();
		foreach ( $selectors as $sel ) {
			$map[ $sel ] = $prop . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};';
		}
		$this->add_responsive_control(
			$id,
			array(
				'label'      => $label,
				'type'       => \Elementor\Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => $map,
			)
		);
	}

	/**
	 * Adds a responsive slider.
	 *
	 * @param string $id       Control id.
	 * @param string $label    Label.
	 * @param string $selector Selector.
	 * @param string $css      CSS declaration with {{SIZE}}{{UNIT}}.
	 * @param array  $range    Range for px.
	 * @param array  $extra    Extra args.
	 */
	private function add_size_slider( string $id, string $label, string $selector, string $css, array $range = array( 'min' => 0, 'max' => 100 ), array $extra = array() ): void {
		$args = array(
			'label'      => $label,
			'type'       => \Elementor\Controls_Manager::SLIDER,
			'size_units' => array( 'px', 'em', 'rem', '%' ),
			'range'      => array(
				'px'  => $range,
				'em'  => array( 'min' => 0, 'max' => 20, 'step' => 0.1 ),
				'rem' => array( 'min' => 0, 'max' => 20, 'step' => 0.1 ),
				'%'   => array( 'min' => 0, 'max' => 100 ),
			),
			'selectors'  => array( $selector => $css ),
		);
		$this->add_responsive_control( $id, array_merge( $args, $extra ) );
	}

	private function register_style_controls(): void {
		$c = \Elementor\Controls_Manager::class;
		$r = '{{WRAPPER}} .xtra-business-hours';

		/* ---- Container ---- */
		$this->start_controls_section(
			'section_style_container',
			array(
				'label' => esc_html__( 'Container', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_STYLE,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'container_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $r,
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'      => 'container_border',
				'selector'  => $r,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'container_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( $r => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'container_shadow',
				'selector' => $r,
			)
		);

		$this->add_box_dimensions( 'container_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $r ) );

		$this->add_size_slider(
			'container_width',
			esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
			$r,
			'max-width: {{SIZE}}{{UNIT}};',
			array( 'min' => 200, 'max' => 1200 )
		);

		$this->add_responsive_control(
			'container_alignment',
			array(
				'label'                => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'                 => $c::CHOOSE,
				'options'              => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'selectors_dictionary' => array(
					'left'   => '0 auto',
					'center' => 'auto',
					'right'  => 'auto 0',
				),
				'selectors'            => array( $r => 'margin-inline: {{VALUE}};' ),
				'description'          => esc_html__( 'Only visible when Max Width is smaller than the column.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		/* ---- Title ---- */
		$this->start_controls_section(
			'section_style_title',
			array(
				'label'     => esc_html__( 'Title', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_title' => 'yes' ),
			)
		);

		$this->add_text_style( 'title', $r . '__title' );

		$this->add_responsive_control(
			'title_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => $c::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					$r . '__head' => 'text-align: {{VALUE}};',
					$r . '__title-row, ' . $r . '__status' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_size_slider(
			'title_spacing',
			esc_html__( 'Spacing Below', 'talindo-addons-for-elementor' ),
			$r . '__head',
			'margin-block-end: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 80 )
		);

		$this->add_control(
			'title_icon_heading',
			array(
				'label'     => esc_html__( 'Title Icon', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_size_slider(
			'title_icon_size',
			esc_html__( 'Size', 'talindo-addons-for-elementor' ),
			$r . '__title-icon',
			'font-size: {{SIZE}}{{UNIT}};',
			array( 'min' => 8, 'max' => 80 )
		);

		$this->add_control(
			'title_icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array(
					$r . '__title-icon'     => 'color: {{VALUE}};',
					$r . '__title-icon svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_size_slider(
			'title_icon_gap',
			esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
			$r . '__title-row',
			'gap: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 40 )
		);

		$this->end_controls_section();

		/* ---- Description ---- */
		$this->start_controls_section(
			'section_style_description',
			array(
				'label'     => esc_html__( 'Description', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_description' => 'yes' ),
			)
		);

		$this->add_text_style( 'desc', $r . '__description' );

		$this->add_size_slider(
			'desc_spacing',
			esc_html__( 'Spacing Above', 'talindo-addons-for-elementor' ),
			$r . '__description',
			'margin-block-start: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 60 )
		);

		$this->end_controls_section();

		/* ---- Rows ---- */
		$this->start_controls_section(
			'section_style_rows',
			array(
				'label' => esc_html__( 'Rows', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_STYLE,
			)
		);

		$row_sel = $r . '__row';
		$this->add_box_dimensions( 'row_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $r . '__list > ' . $row_sel, $r . '__day-cell', $r . '__time-cell' ) );

		$this->add_control(
			'row_divider_style',
			array(
				'label'     => esc_html__( 'Divider Style', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Default', 'talindo-addons-for-elementor' ),
					'none'   => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'solid'  => esc_html__( 'Solid', 'talindo-addons-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'talindo-addons-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'talindo-addons-for-elementor' ),
					'double' => esc_html__( 'Double', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( $r => '--xtra-bh-divider-style: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'row_divider_width',
			array(
				'label'      => esc_html__( 'Divider Width', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 10 ) ),
				'selectors'  => array( $r => '--xtra-bh-divider-width: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'row_divider_style!' => 'none' ),
			)
		);

		$this->add_control(
			'row_divider_color',
			array(
				'label'     => esc_html__( 'Divider Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r => '--xtra-bh-divider-color: {{VALUE}};' ),
				'condition' => array( 'row_divider_style!' => 'none' ),
			)
		);

		$this->add_control(
			'row_stripe_color',
			array(
				'label'     => esc_html__( 'Striped Rows Background', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r => '--xtra-bh-stripe: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'row_hover_bg',
			array(
				'label'     => esc_html__( 'Row Hover Background', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r => '--xtra-bh-row-hover: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'row_radius',
			array(
				'label'      => esc_html__( 'Row Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $r => '--xtra-bh-row-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'row_transition',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'ms' ),
				'range'      => array( 'ms' => array( 'min' => 0, 'max' => 1000, 'step' => 10 ) ),
				'default'    => array( 'size' => 200, 'unit' => 'ms' ),
				'selectors'  => array( $r => '--xtra-bh-transition: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		/* ---- Day ---- */
		$this->start_controls_section(
			'section_style_day',
			array(
				'label' => esc_html__( 'Day', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_STYLE,
			)
		);

		$this->add_text_style( 'day', $r . '__day' );

		$this->add_size_slider(
			'day_width',
			esc_html__( 'Min Width', 'talindo-addons-for-elementor' ),
			$r . '__day-wrap, ' . $r . '__day-cell',
			'min-width: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 400 )
		);

		$this->add_control(
			'row_icon_heading',
			array(
				'label'     => esc_html__( 'Row Icons', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_size_slider(
			'row_icon_size',
			esc_html__( 'Size', 'talindo-addons-for-elementor' ),
			$r . '__icon',
			'font-size: {{SIZE}}{{UNIT}};',
			array( 'min' => 8, 'max' => 60 )
		);

		$this->add_control(
			'row_icon_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array(
					$r . '__icon'     => 'color: {{VALUE}};',
					$r . '__icon svg' => 'fill: {{VALUE}};',
				),
			)
		);

		$this->add_size_slider(
			'row_icon_gap',
			esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
			$r . '__day-wrap',
			'gap: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 40 )
		);

		$this->end_controls_section();

		/* ---- Time ---- */
		$this->start_controls_section(
			'section_style_time',
			array(
				'label' => esc_html__( 'Time', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_STYLE,
			)
		);

		$this->add_text_style( 'time', $r . '__time' );

		$this->add_responsive_control(
			'time_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => $c::CHOOSE,
				'options'   => array(
					'start' => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'   => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					$r . '__time'                      => 'text-align: {{VALUE}};',
					$r . '__time-cell'                 => 'text-align: {{VALUE}};',
					$r . '--ranges-stacked ' . $r . '__time' => 'align-items: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'time_closed_color',
			array(
				'label'     => esc_html__( 'Closed Text Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__closed' => 'color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'time_joiner_color',
			array(
				'label'     => esc_html__( 'Range Joiner Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__joiner' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'note_heading',
			array(
				'label'     => esc_html__( 'Row Note', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_text_style( 'note', $r . '__note' );

		$this->end_controls_section();

		/* ---- Today highlight ---- */
		$this->start_controls_section(
			'section_style_today',
			array(
				'label' => esc_html__( 'Today Highlight', 'talindo-addons-for-elementor' ),
				'tab'   => $c::TAB_STYLE,
			)
		);

		// `$r` already starts with {{WRAPPER}}: build every compound selector from the plain class names so the
		// wrapper prefix appears exactly once per selector.
		$b     = '.xtra-business-hours';
		$w     = '{{WRAPPER}} ' . $b;
		$today = $w . '__row.is-today';

		$this->add_control(
			'today_accent_color',
			array(
				'label'       => esc_html__( 'Accent Color', 'talindo-addons-for-elementor' ),
				'type'        => $c::COLOR,
				'description' => esc_html__( 'Drives the today tint, accent bar, tag and icons. Empty = the site primary color.', 'talindo-addons-for-elementor' ),
				'selectors'   => array( $r => '--xtra-bh-accent: {{VALUE}};' ),
			)
		);

		// List layout paints the row itself, table layout paints its two cells.
		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'today_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $w . '__list > ' . $b . '__row.is-today, ' . $today . ' > ' . $b . '__day-cell, ' . $today . ' > ' . $b . '__time-cell',
			)
		);

		$this->add_control(
			'today_day_color',
			array(
				'label'     => esc_html__( 'Day Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $today . ' ' . $b . '__day' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'today_time_color',
			array(
				'label'     => esc_html__( 'Time Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $today . ' ' . $b . '__time' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'today_weight',
			array(
				'label'     => esc_html__( 'Font Weight', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => '',
				'options'   => array(
					''    => esc_html__( 'Default', 'talindo-addons-for-elementor' ),
					'400' => '400',
					'500' => '500',
					'600' => '600',
					'700' => '700',
					'800' => '800',
				),
				'selectors' => array( $today . ' ' . $b . '__day, ' . $today . ' ' . $b . '__time' => 'font-weight: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'today_bar_color',
			array(
				'label'     => esc_html__( 'Accent Bar Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r => '--xtra-bh-bar-color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'today_bar_width',
			array(
				'label'      => esc_html__( 'Accent Bar Width', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 12 ) ),
				'selectors'  => array( $r => '--xtra-bh-bar-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'today_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $r => '--xtra-bh-today-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		/* ---- Today tag ---- */
		$this->start_controls_section(
			'section_style_today_tag',
			array(
				'label'     => esc_html__( 'Today Tag', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_today_tag' => 'yes' ),
			)
		);

		$tag = $r . '__today-tag';
		$this->add_text_style( 'tag', $tag );

		$this->add_control(
			'tag_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $tag => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_box_dimensions( 'tag_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $tag ) );

		$this->add_responsive_control(
			'tag_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $tag => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		/* ---- Leader ---- */
		$this->start_controls_section(
			'section_style_leader',
			array(
				'label'     => esc_html__( 'Leader Line', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array(
					'layout'      => 'list',
					'show_leader' => 'yes',
				),
			)
		);

		$this->add_control(
			'leader_style',
			array(
				'label'     => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'      => $c::SELECT,
				'default'   => 'dotted',
				'options'   => array(
					'solid'  => esc_html__( 'Solid', 'talindo-addons-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'talindo-addons-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( $r . '__leader' => 'border-bottom-style: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'leader_width',
			array(
				'label'      => esc_html__( 'Thickness', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 8 ) ),
				'selectors'  => array( $r . '__leader' => 'border-bottom-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'leader_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__leader' => 'border-bottom-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		/* ---- Badge ---- */
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label'     => esc_html__( 'Status Badge', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_badge' => 'yes' ),
			)
		);

		$badge = $r . '__badge';

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => $badge,
			)
		);

		$this->start_controls_tabs( 'badge_tabs' );

		$states = array(
			'open'   => array( esc_html__( 'Open', 'talindo-addons-for-elementor' ), '.is-open' ),
			'soon'   => array( esc_html__( 'Closing Soon', 'talindo-addons-for-elementor' ), '.is-open.is-soon' ),
			'closed' => array( esc_html__( 'Closed', 'talindo-addons-for-elementor' ), '.is-closed' ),
		);
		foreach ( $states as $key => $def ) {
			$this->start_controls_tab(
				'badge_tab_' . $key,
				array( 'label' => $def[0] )
			);
			$this->add_control(
				'badge_' . $key . '_bg',
				array(
					'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
					'type'      => $c::COLOR,
					'selectors' => array( $badge . $def[1] => 'background-color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'badge_' . $key . '_color',
				array(
					'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
					'type'      => $c::COLOR,
					'selectors' => array( $badge . $def[1] => 'color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				'badge_' . $key . '_dot',
				array(
					'label'     => esc_html__( 'Dot Color', 'talindo-addons-for-elementor' ),
					'type'      => $c::COLOR,
					'selectors' => array( $badge . $def[1] . ' ' . $r . '__badge-dot' => 'background-color: {{VALUE}}; --xtra-bh-dot: {{VALUE}};' ),
				)
			);
			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_group_control(
			\Elementor\Group_Control_Border::get_type(),
			array(
				'name'      => 'badge_border',
				'selector'  => $badge,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'badge_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $badge => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'badge_shadow',
				'selector' => $badge,
			)
		);

		$this->add_box_dimensions( 'badge_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $badge ) );

		$this->add_size_slider(
			'badge_dot_size',
			esc_html__( 'Dot Size', 'talindo-addons-for-elementor' ),
			$r . '__badge-dot',
			'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
			array( 'min' => 4, 'max' => 24 )
		);

		$this->end_controls_section();

		/* ---- Helper ---- */
		$this->start_controls_section(
			'section_style_helper',
			array(
				'label'     => esc_html__( 'Helper Text', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_helper' => 'yes' ),
			)
		);

		$this->add_text_style( 'helper', $r . '__helper' );

		$this->add_size_slider(
			'status_gap',
			esc_html__( 'Gap Between Badge & Text', 'talindo-addons-for-elementor' ),
			$r . '__status',
			'gap: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 40 )
		);

		$this->add_size_slider(
			'status_spacing',
			esc_html__( 'Status Spacing', 'talindo-addons-for-elementor' ),
			$r . '__status',
			'margin-block: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 60 )
		);

		$this->end_controls_section();

		/* ---- Card ---- */
		$this->start_controls_section(
			'section_style_card',
			array(
				'label'     => esc_html__( 'Card Header', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'layout' => 'card' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'card_head_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $r . '--card ' . $r . '__head',
			)
		);

		$this->add_box_dimensions( 'card_head_padding', esc_html__( 'Header Padding', 'talindo-addons-for-elementor' ), array( $r . '--card ' . $r . '__head' ) );
		$this->add_box_dimensions( 'card_body_padding', esc_html__( 'Body Padding', 'talindo-addons-for-elementor' ), array( $r . '--card ' . $r . '__body' ) );

		$this->add_control(
			'card_head_divider',
			array(
				'label'     => esc_html__( 'Header Divider Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '--card ' . $r . '__head' => 'border-bottom: 1px solid {{VALUE}};' ),
			)
		);

		$this->add_control(
			'card_today_heading',
			array(
				'label'     => esc_html__( 'Today\'s Hours Headline', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
				'condition' => array( 'card_show_today' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Typography::get_type(),
			array(
				'name'      => 'card_today_typography',
				'selector'  => $r . '__today-hours',
				'condition' => array( 'card_show_today' => 'yes' ),
			)
		);

		$this->add_control(
			'card_today_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__today-hours' => 'color: {{VALUE}};' ),
				'condition' => array( 'card_show_today' => 'yes' ),
			)
		);

		$this->add_control(
			'card_today_label_color',
			array(
				'label'     => esc_html__( '"Today" Label Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__today-label' => 'color: {{VALUE}};' ),
				'condition' => array( 'card_show_today' => 'yes' ),
			)
		);

		$this->end_controls_section();

		/* ---- Special dates ---- */
		$this->start_controls_section(
			'section_style_special',
			array(
				'label'     => esc_html__( 'Special Dates List', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_special_list' => 'yes' ),
			)
		);

		$this->add_group_control(
			\Elementor\Group_Control_Background::get_type(),
			array(
				'name'     => 'special_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $r . '__special',
			)
		);

		$this->add_box_dimensions( 'special_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $r . '__special' ) );

		$this->add_responsive_control(
			'special_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $r . '__special' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_size_slider(
			'special_spacing',
			esc_html__( 'Spacing Above', 'talindo-addons-for-elementor' ),
			$r . '__special',
			'margin-block-start: {{SIZE}}{{UNIT}};',
			array( 'min' => 0, 'max' => 80 )
		);

		$this->add_control(
			'special_heading_heading',
			array(
				'label'     => esc_html__( 'Heading', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_text_style( 'special_heading', $r . '__special-heading' );

		$this->add_control(
			'special_item_heading',
			array(
				'label'     => esc_html__( 'Items', 'talindo-addons-for-elementor' ),
				'type'      => $c::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_text_style( 'special_item', $r . '__special-item' );

		$this->add_control(
			'special_label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__special-label' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'special_date_color',
			array(
				'label'     => esc_html__( 'Date Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__special-date' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'special_hours_color',
			array(
				'label'     => esc_html__( 'Hours Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__special-hours' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'special_closed_color',
			array(
				'label'     => esc_html__( 'Closed Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__special-item.is-closed ' . $r . '__special-hours' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'special_divider_color',
			array(
				'label'     => esc_html__( 'Divider Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array(
					$r . '__special'      => 'border-top-color: {{VALUE}};',
					$r . '__special-item' => 'border-bottom-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		/* ---- Today note ---- */
		$this->start_controls_section(
			'section_style_note',
			array(
				'label'     => esc_html__( 'Today Note', 'talindo-addons-for-elementor' ),
				'tab'       => $c::TAB_STYLE,
				'condition' => array( 'show_today_note' => 'yes' ),
			)
		);

		$this->add_text_style( 'todaynote', $r . '__today-note' );

		$this->add_control(
			'todaynote_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__today-note' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'todaynote_bar',
			array(
				'label'     => esc_html__( 'Accent Color', 'talindo-addons-for-elementor' ),
				'type'      => $c::COLOR,
				'selectors' => array( $r . '__today-note' => 'border-inline-start-color: {{VALUE}};' ),
			)
		);

		$this->add_box_dimensions( 'todaynote_padding', esc_html__( 'Padding', 'talindo-addons-for-elementor' ), array( $r . '__today-note' ) );

		$this->add_responsive_control(
			'todaynote_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => $c::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors'  => array( $r . '__today-note' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------ */
	/* Data helpers                                                       */
	/* ------------------------------------------------------------------ */

	/**
	 * Parses "HH:MM" (also "9:00 pm") to minutes since midnight; 24:00 allowed.
	 *
	 * @param mixed $value Raw control value.
	 * @return int|null
	 */
	public static function parse_time( $value ): ?int {
		$value = strtolower( trim( (string) $value ) );
		if ( ! preg_match( '/^(\d{1,2})(?::(\d{2}))?(?::\d{2})?\s*(am|pm)?$/', $value, $m ) ) {
			return null;
		}
		$h  = (int) $m[1];
		$mi = ( isset( $m[2] ) && '' !== $m[2] ) ? (int) $m[2] : 0;
		$ap = isset( $m[3] ) ? $m[3] : '';
		if ( '' !== $ap ) {
			if ( $h < 1 || $h > 12 ) {
				return null;
			}
			if ( 'pm' === $ap && $h < 12 ) {
				$h += 12;
			} elseif ( 'am' === $ap && 12 === $h ) {
				$h = 0;
			}
		}
		if ( $mi > 59 || $h > 24 || ( 24 === $h && $mi > 0 ) ) {
			return null;
		}
		return $h * 60 + $mi;
	}

	/**
	 * Builds the list of [open, close] minute pairs from an item.
	 *
	 * @param array  $item   Repeater item.
	 * @param string $closed_key Key that marks the item as closed ('closed' or 'status').
	 * @return array<int,array{0:int,1:int}>
	 */
	private static function item_ranges( array $item, string $closed_key ): array {
		if ( 'closed' === $closed_key ) {
			if ( ! empty( $item['closed'] ) && 'yes' === $item['closed'] ) {
				return array();
			}
		} elseif ( 'custom' !== ( $item['status'] ?? 'closed' ) ) {
			return array();
		}

		$ranges = array();
		$pairs  = array( array( 'open_1', 'close_1' ) );
		if ( ! empty( $item['second_range'] ) && 'yes' === $item['second_range'] ) {
			$pairs[] = array( 'open_2', 'close_2' );
		}
		foreach ( $pairs as $pair ) {
			$o = self::parse_time( $item[ $pair[0] ] ?? '' );
			$c = self::parse_time( $item[ $pair[1] ] ?? '' );
			if ( null === $o || null === $c || $o === $c ) {
				continue;
			}
			$ranges[] = array( $o, $c );
		}
		usort(
			$ranges,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		return $ranges;
	}

	/**
	 * Validates a YYYY-MM-DD string.
	 *
	 * @param mixed $value Raw value (may carry a time part).
	 * @return string Empty when invalid.
	 */
	private static function clean_date( $value ): string {
		$value = trim( (string) $value );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})/', $value, $m ) ) {
			return '';
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $m[1] . '-' . $m[2] . '-' . $m[3];
	}

	/**
	 * Normalizes the weekly repeater into display rows plus a weekday => ranges map.
	 *
	 * @param array $items Repeater items.
	 * @return array{rows:array,week:array}
	 */
	private function build_rows( array $items ): array {
		$rows = array();
		$week = array( array(), array(), array(), array(), array(), array(), array() );

		foreach ( $items as $item ) {
			$key = isset( $item['day'] ) ? (string) $item['day'] : '';
			if ( ! isset( self::$day_map[ $key ] ) ) {
				continue;
			}
			$dow    = self::$day_map[ $key ];
			$ranges = self::item_ranges( $item, 'closed' );

			foreach ( $ranges as $range ) {
				$week[ $dow ][] = $range;
			}

			$icon = ( ! empty( $item['icon'] ) && is_array( $item['icon'] ) && ! empty( $item['icon']['value'] ) ) ? $item['icon'] : array();

			$rows[] = array(
				'days'   => array( $dow ),
				'custom' => isset( $item['custom_label'] ) ? trim( (string) $item['custom_label'] ) : '',
				'ranges' => $ranges,
				'icon'   => $icon,
				'note'   => isset( $item['note'] ) ? trim( (string) $item['note'] ) : '',
			);
		}

		return array(
			'rows' => $rows,
			'week' => $week,
		);
	}

	/**
	 * Merges neighbouring rows with identical hours.
	 *
	 * @param array $rows Rows from build_rows().
	 * @return array
	 */
	private function group_rows( array $rows ): array {
		$groups = array();
		foreach ( $rows as $row ) {
			$last = count( $groups ) - 1;
			if (
				$last >= 0
				&& '' === $row['custom'] && '' === $groups[ $last ]['custom']
				&& $groups[ $last ]['ranges'] === $row['ranges']
				&& $groups[ $last ]['note'] === $row['note']
				&& $groups[ $last ]['icon'] === $row['icon']
				&& ( ( end( $groups[ $last ]['days'] ) + 1 ) % 7 ) === $row['days'][0]
			) {
				$groups[ $last ]['days'][] = $row['days'][0];
				continue;
			}
			$groups[] = $row;
		}
		return $groups;
	}

	/**
	 * Row label (custom, single day or grouped).
	 *
	 * @param array  $row    Row.
	 * @param string $format Day name format (full|short|init).
	 * @param string $sep    Group separator.
	 */
	private function row_label( array $row, string $format, string $sep ): string {
		global $wp_locale;
		if ( '' !== $row['custom'] ) {
			return $row['custom'];
		}
		$name = static function ( int $dow ) use ( $wp_locale, $format ): string {
			$full = $wp_locale->get_weekday( $dow );
			if ( 'short' === $format ) {
				return $wp_locale->get_weekday_abbrev( $full );
			}
			if ( 'init' === $format ) {
				return $wp_locale->get_weekday_initial( $full );
			}
			return $full;
		};
		$days  = $row['days'];
		$count = count( $days );
		if ( 1 === $count ) {
			return $name( $days[0] );
		}
		if ( 2 === $count ) {
			return $name( $days[0] ) . ' & ' . $name( $days[1] );
		}
		return $name( $days[0] ) . ' ' . trim( $sep ) . ' ' . $name( $days[ $count - 1 ] );
	}

	/**
	 * Normalizes special dates.
	 *
	 * @param array $items Repeater items.
	 * @return array<int,array<string,mixed>> Keys: s,e,r,l,c,g (matches the JS config).
	 */
	private function build_specials( array $items ): array {
		$out = array();
		foreach ( $items as $item ) {
			$start = self::clean_date( $item['date'] ?? '' );
			if ( '' === $start ) {
				continue;
			}
			$end = self::clean_date( $item['date_end'] ?? '' );
			if ( '' === $end || $end < $start ) {
				$end = $start;
			}
			$ranges = self::item_ranges( $item, 'status' );
			$out[]  = array(
				's' => $start,
				'e' => $end,
				'r' => ( ! empty( $item['recurring'] ) && 'yes' === $item['recurring'] ) ? 1 : 0,
				'l' => isset( $item['label'] ) ? wp_strip_all_tags( (string) $item['label'] ) : '',
				'c' => empty( $ranges ) ? 1 : 0,
				'g' => $ranges,
			);
		}
		return $out;
	}

	/**
	 * Does a special date apply to a given Y-m-d?  (Mirror of the JS matchSpecial().)
	 *
	 * @param array  $sp  Special.
	 * @param string $ymd Date.
	 */
	private static function special_matches( array $sp, string $ymd ): bool {
		if ( empty( $sp['r'] ) ) {
			return $ymd >= $sp['s'] && $ymd <= $sp['e'];
		}
		$y    = (int) substr( $ymd, 0, 4 );
		$span = (int) substr( $sp['e'], 0, 4 ) - (int) substr( $sp['s'], 0, 4 );
		foreach ( array( $y, $y - 1 ) as $yy ) {
			$s2 = sprintf( '%04d', $yy ) . substr( $sp['s'], 4 );
			$e2 = sprintf( '%04d', $yy + $span ) . substr( $sp['e'], 4 );
			if ( $ymd >= $s2 && $ymd <= $e2 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Computes the open/closed state. Mirror of the JS computeState().
	 *
	 * @param array         $cfg Config with `week`, `spec`, `soonMin`.
	 * @param int           $ts  Unix timestamp.
	 * @param \DateTimeZone $tz  Site timezone.
	 * @return array
	 */
	public static function compute_state( array $cfg, int $ts, \DateTimeZone $tz ): array {
		$dt  = ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( $tz );
		$y   = (int) $dt->format( 'Y' );
		$mo  = (int) $dt->format( 'n' );
		$d   = (int) $dt->format( 'j' );
		$dow = (int) $dt->format( 'w' );
		$min = (int) $dt->format( 'G' ) * 60 + (int) $dt->format( 'i' ) + (int) $dt->format( 's' ) / 60;

		$ivs           = array();
		$today_special = null;
		$today_ranges  = array();
		$today_ymd     = '';

		for ( $k = -1; $k <= 7; $k++ ) {
			$t      = gmmktime( 12, 0, 0, $mo, $d + $k, $y );
			$ymd    = gmdate( 'Y-m-d', $t );
			$day_dw = (int) gmdate( 'w', $t );
			$sp     = null;
			foreach ( $cfg['spec'] as $candidate ) {
				if ( self::special_matches( $candidate, $ymd ) ) {
					$sp = $candidate;
					break;
				}
			}
			$rs = $sp ? ( $sp['c'] ? array() : $sp['g'] ) : ( $cfg['week'][ $day_dw ] ?? array() );
			if ( 0 === $k ) {
				$today_special = $sp;
				$today_ranges  = $rs;
				$today_ymd     = $ymd;
			}
			foreach ( $rs as $r ) {
				if ( $r[1] === $r[0] ) {
					continue;
				}
				$end   = $r[1] > $r[0] ? $r[1] : $r[1] + 1440;
				$ivs[] = array( $k * 1440 + $r[0], $k * 1440 + $end );
			}
		}

		usort(
			$ivs,
			static function ( $a, $b ) {
				return $a[0] <=> $b[0];
			}
		);
		$merged = array();
		foreach ( $ivs as $iv ) {
			$n = count( $merged );
			if ( $n && $iv[0] <= $merged[ $n - 1 ][1] ) {
				if ( $iv[1] > $merged[ $n - 1 ][1] ) {
					$merged[ $n - 1 ][1] = $iv[1];
				}
			} else {
				$merged[] = $iv;
			}
		}

		$cur  = null;
		$next = null;
		foreach ( $merged as $iv ) {
			if ( $iv[0] <= $min && $min < $iv[1] ) {
				$cur = $iv;
				break;
			}
			if ( $iv[0] > $min ) {
				$next = $iv;
				break;
			}
		}

		$state = array(
			'open'          => (bool) $cur,
			'dow'           => $dow,
			'ymd'           => $today_ymd,
			'closeIn'       => null,
			'closeTod'      => null,
			'endless'       => false,
			'soon'          => false,
			'next'          => null,
			'todayRanges'   => $today_ranges,
			'todaySpecial'  => $today_special,
		);

		if ( $cur ) {
			$state['endless'] = $cur[1] >= 7 * 1440;
			$state['closeIn'] = $cur[1] - $min;
			$state['closeTod'] = $cur[1] % 1440;
			$state['soon']    = ! $state['endless'] && $state['closeIn'] <= (float) $cfg['soonMin'] && $cfg['soonMin'] > 0;
		} elseif ( $next ) {
			$diff             = (int) floor( $next[0] / 1440 );
			$state['next']    = array(
				'dayDiff' => $diff,
				'tod'     => $next[0] - $diff * 1440,
				'dow'     => ( $dow + $diff ) % 7,
			);
		}

		return $state;
	}

	/**
	 * Formats minutes-since-midnight using the site locale (wp_date).
	 *
	 * @param int    $mins Minutes (1440 allowed).
	 * @param string $fmt  12h|24h.
	 * @param bool   $trim Drop ":00" in 12h mode.
	 */
	private static function fmt_time( int $mins, string $fmt, bool $trim ): string {
		if ( 1440 === $mins && '24h' === $fmt ) {
			return '24:00';
		}
		$mins = $mins % 1440;
		$ts   = 946684800 + $mins * 60; // 2000-01-01 00:00 UTC.
		$utc  = new \DateTimeZone( 'UTC' );
		if ( '24h' === $fmt ) {
			return (string) wp_date( 'H:i', $ts, $utc );
		}
		return (string) wp_date( ( $trim && 0 === $mins % 60 ) ? 'g A' : 'g:i A', $ts, $utc );
	}

	/**
	 * Text for one range. Mirror of the JS rangeText().
	 *
	 * @param array $range [open, close].
	 * @param array $o     Options bag.
	 */
	private static function range_text( array $range, array $o ): string {
		if ( 0 === $range[0] && 1440 === $range[1] && '' !== $o['all_day'] ) {
			return $o['all_day'];
		}
		return self::fmt_time( $range[0], $o['fmt'], $o['trim'] ) . $o['sep'] . self::fmt_time( $range[1], $o['fmt'], $o['trim'] );
	}

	/**
	 * Plain-text hours. Mirror of the JS hoursText().
	 *
	 * @param array $ranges Ranges.
	 * @param array $o      Options bag.
	 */
	private static function hours_text( array $ranges, array $o ): string {
		if ( empty( $ranges ) ) {
			return $o['closed'];
		}
		$parts = array();
		foreach ( $ranges as $r ) {
			$parts[] = self::range_text( $r, $o );
		}
		return implode( $o['join'], $parts );
	}

	/**
	 * Duration text. Mirror of the JS fmtDuration().
	 *
	 * @param float $mins Minutes.
	 * @param array $o    Options bag.
	 */
	private static function fmt_duration( float $mins, array $o ): string {
		$total = (int) ceil( $mins );
		$h     = intdiv( $total, 60 );
		$m     = $total % 60;
		if ( $h > 0 && $m > 0 ) {
			return $h . $o['h'] . ' ' . $m . $o['m'];
		}
		if ( $h > 0 ) {
			return $h . $o['h'];
		}
		return $m . $o['m'];
	}

	/**
	 * Placeholder substitution ({name}).
	 *
	 * @param string               $text Template.
	 * @param array<string,string> $map  Values.
	 */
	private static function sub( string $text, array $map ): string {
		return (string) preg_replace_callback(
			'/\{(\w+)\}/',
			static function ( $m ) use ( $map ) {
				return $map[ $m[1] ] ?? $m[0];
			},
			$text
		);
	}

	/**
	 * Helper text for the current state. Mirror of the JS helperText().
	 *
	 * @param array $st  State.
	 * @param array $cfg Config (mode + i18n).
	 * @param array $o   Options bag.
	 */
	private static function helper_text( array $st, array $cfg, array $o ): string {
		$t = $cfg['i18n'];
		if ( $st['open'] ) {
			if ( $st['endless'] ) {
				return '';
			}
			if ( 'time' === $cfg['mode'] ) {
				return self::sub( $t['closesAt'], array( 'time' => self::fmt_time( (int) $st['closeTod'], $o['fmt'], $o['trim'] ) ) );
			}
			return self::sub( $t['closesIn'], array( 'duration' => self::fmt_duration( (float) $st['closeIn'], $o ) ) );
		}
		if ( $st['next'] ) {
			$time = self::fmt_time( (int) $st['next']['tod'], $o['fmt'], $o['trim'] );
			if ( 0 === $st['next']['dayDiff'] ) {
				return self::sub( $t['opensToday'], array( 'time' => $time ) );
			}
			if ( 1 === $st['next']['dayDiff'] ) {
				return self::sub( $t['opensTomorrow'], array( 'time' => $time ) );
			}
			return self::sub(
				$t['opensDay'],
				array(
					'time' => $time,
					'day'  => $t['days'][ $st['next']['dow'] ],
				)
			);
		}
		return '';
	}

	/**
	 * Upcoming (or ongoing) special dates inside the window.
	 *
	 * @param array  $specials Normalized specials.
	 * @param string $today    Today's Y-m-d.
	 * @param int    $ahead    Days.
	 * @return array<int,array<string,mixed>>
	 */
	private function upcoming_specials( array $specials, string $today, int $ahead ): array {
		$limit = gmdate( 'Y-m-d', (int) strtotime( $today . ' 12:00:00 UTC' ) + $ahead * DAY_IN_SECONDS );
		$y     = (int) substr( $today, 0, 4 );
		$items = array();
		foreach ( $specials as $sp ) {
			$span  = (int) substr( $sp['e'], 0, 4 ) - (int) substr( $sp['s'], 0, 4 );
			$years = $sp['r'] ? array( $y - 1, $y, $y + 1 ) : array( (int) substr( $sp['s'], 0, 4 ) );
			foreach ( $years as $yy ) {
				$s = $sp['r'] ? sprintf( '%04d', $yy ) . substr( $sp['s'], 4 ) : $sp['s'];
				$e = $sp['r'] ? sprintf( '%04d', $yy + $span ) . substr( $sp['e'], 4 ) : $sp['e'];
				if ( $e >= $today && $s <= $limit ) {
					$items[] = array_merge(
						$sp,
						array(
							'start' => $s,
							'end'   => $e,
						)
					);
					break; // One occurrence per special.
				}
			}
		}
		usort(
			$items,
			static function ( $a, $b ) {
				return strcmp( $a['start'], $b['start'] );
			}
		);
		return $items;
	}

	/**
	 * Localized date label from Y-m-d.
	 *
	 * @param string $ymd Date.
	 */
	private static function date_label( string $ymd ): string {
		$ts = (int) strtotime( $ymd . ' 12:00:00 UTC' );
		return (string) wp_date( (string) get_option( 'date_format', 'F j, Y' ), $ts, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Allowlist helper.
	 *
	 * @param mixed  $value   Value.
	 * @param array  $allowed Allowed values.
	 * @param string $default Default.
	 */
	private static function pick( $value, array $allowed, string $default ): string {
		return in_array( $value, $allowed, true ) ? (string) $value : $default;
	}

	/**
	 * Builds the options bag + JS config from settings. Shared by render().
	 *
	 * @param array $s        Settings.
	 * @param array $week     Weekly ranges map.
	 * @param array $specials Normalized specials.
	 * @return array{cfg:array,o:array}
	 */
	private function build_config( array $s, array $week, array $specials ): array {
		global $wp_locale;

		$fmt   = self::pick( $s['time_format'] ?? '12h', array( '12h', '24h' ), '12h' );
		$trim  = ( 'yes' === ( $s['trim_minutes'] ?? '' ) ) && '12h' === $fmt;
		$sep   = isset( $s['time_separator'] ) ? (string) $s['time_separator'] : ' – ';
		$join  = isset( $s['range_joiner'] ) ? (string) $s['range_joiner'] : ', ';
		$mode  = self::pick( $s['helper_mode'] ?? 'countdown', array( 'countdown', 'time' ), 'countdown' );
		$soon  = isset( $s['soon_minutes'] ) ? max( 0, min( 720, (int) $s['soon_minutes'] ) ) : 60;
		$tz    = wp_timezone();
		$tzs   = wp_timezone_string();
		$now   = (int) apply_filters( 'xtra_business_hours_current_time', time() );
		$names = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$names[] = $wp_locale->get_weekday( $i );
		}

		$closed_text = isset( $s['closed_text'] ) ? (string) $s['closed_text'] : '';
		$all_day     = isset( $s['all_day_text'] ) ? (string) $s['all_day_text'] : '';

		$o = array(
			'fmt'    => $fmt,
			'trim'   => $trim,
			'sep'    => $sep,
			'join'   => $join,
			'closed' => $closed_text,
			'all_day' => $all_day,
			'h'      => _x( 'h', 'hour abbreviation', 'talindo-addons-for-elementor' ),
			'm'      => _x( 'min', 'minute abbreviation', 'talindo-addons-for-elementor' ),
		);

		$tz_name = ( '' !== $tzs && ! preg_match( '/^[+-]\d/', $tzs ) ) ? $tzs : '';

		$cfg = array(
			'tz'      => $tz_name,
			'off'     => $tz->getOffset( new \DateTime( '@' . $now ) ),
			'fmt'     => $fmt,
			'trim'    => $trim ? 1 : 0,
			'sep'     => $sep,
			'join'    => $join,
			'mode'    => $mode,
			'soonMin' => $soon,
			'badge'   => ( 'yes' === ( $s['show_badge'] ?? '' ) ) ? 1 : 0,
			'helper'  => ( 'yes' === ( $s['show_helper'] ?? '' ) ) ? 1 : 0,
			'note'    => ( 'yes' === ( $s['show_today_note'] ?? '' ) ) ? 1 : 0,
			'week'    => $week,
			'spec'    => $specials,
			'i18n'    => array(
				'open'          => (string) ( $s['open_label'] ?? '' ),
				'closed'        => (string) ( $s['closed_label'] ?? '' ),
				'soon'          => (string) ( $s['closing_soon_label'] ?? '' ),
				'closesIn'      => (string) ( $s['helper_closes_in'] ?? '' ),
				'closesAt'      => (string) ( $s['helper_closes_at'] ?? '' ),
				'opensToday'    => (string) ( $s['helper_opens_today'] ?? '' ),
				'opensTomorrow' => (string) ( $s['helper_opens_tomorrow'] ?? '' ),
				'opensDay'      => (string) ( $s['helper_opens_day'] ?? '' ),
				'allDay'        => $all_day,
				'closedRow'     => $closed_text,
				'noteText'      => (string) ( $s['special_today_text'] ?? '' ),
				'h'             => $o['h'],
				'm'             => $o['m'],
				'am'            => $wp_locale->get_meridiem( 'AM' ),
				'pm'            => $wp_locale->get_meridiem( 'PM' ),
				'days'          => $names,
			),
		);

		return array(
			'cfg' => $cfg,
			'o'   => $o,
			'now' => $now,
			'tz'  => $tz,
		);
	}

	/* ------------------------------------------------------------------ */
	/* Render                                                             */
	/* ------------------------------------------------------------------ */

	/**
	 * Prints the time spans of a row.
	 *
	 * @param array $ranges Ranges.
	 * @param array $o      Options bag.
	 */
	private function print_times( array $ranges, array $o ): void {
		if ( empty( $ranges ) ) {
			echo '<span class="xtra-business-hours__closed">' . esc_html( $o['closed'] ) . '</span>';
			return;
		}
		foreach ( $ranges as $i => $range ) {
			if ( $i ) {
				echo '<span class="xtra-business-hours__joiner">' . esc_html( $o['join'] ) . '</span>';
			}
			echo '<span class="xtra-business-hours__range">' . esc_html( self::range_text( $range, $o ) ) . '</span>';
		}
	}

	/**
	 * Prints the status block (badge and/or helper text).
	 *
	 * @param array  $s     Settings.
	 * @param array  $cfg   Config.
	 * @param array  $state State.
	 * @param array  $o     Options bag.
	 * @param string $slot  top|title|bottom.
	 */
	private function print_status( array $s, array $cfg, array $state, array $o, string $slot ): void {
		$show_badge  = 'yes' === ( $s['show_badge'] ?? '' );
		$show_helper = 'yes' === ( $s['show_helper'] ?? '' );
		if ( ! $show_badge && ! $show_helper ) {
			return;
		}
		if ( $show_badge && ( $s['badge_position'] ?? 'top' ) !== $slot ) {
			return;
		}
		if ( ! $show_badge && 'top' !== $slot ) {
			return;
		}

		$i = $cfg['i18n'];
		if ( $state['open'] ) {
			$label = ( $state['soon'] && '' !== $i['soon'] ) ? $i['soon'] : $i['open'];
		} else {
			$label = $i['closed'];
		}
		$badge_class = 'xtra-business-hours__badge ' . ( $state['open'] ? 'is-open' : 'is-closed' ) . ( $state['soon'] ? ' is-soon' : '' );
		?>
		<div class="xtra-business-hours__status xtra-business-hours__status--<?php echo esc_attr( $slot ); ?>">
			<?php if ( $show_badge ) : ?>
				<span class="<?php echo esc_attr( $badge_class ); ?>" role="status" data-bh-badge>
					<span class="xtra-business-hours__badge-dot" aria-hidden="true"></span>
					<span class="xtra-business-hours__badge-text"><?php echo esc_html( $label ); ?></span>
				</span>
			<?php endif; ?>
			<?php if ( $show_helper ) : ?>
				<span class="xtra-business-hours__helper" data-bh-helper><?php echo esc_html( self::helper_text( $state, $cfg, $o ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Prints the title row (icon + title [+ inline status]).
	 *
	 * @param array $s     Settings.
	 * @param array $cfg   Config.
	 * @param array $state State.
	 * @param array $o     Options bag.
	 */
	private function print_title_row( array $s, array $cfg, array $state, array $o ): void {
		$show_title  = 'yes' === ( $s['show_title'] ?? '' ) && '' !== (string) ( $s['title'] ?? '' );
		$inline_stat = ( 'yes' === ( $s['show_badge'] ?? '' ) ) && 'title' === ( $s['badge_position'] ?? 'top' );
		if ( ! $show_title && ! $inline_stat ) {
			return;
		}
		$tag = self::pick( $s['title_tag'] ?? 'h3', array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'p' ), 'h3' );
		?>
		<div class="xtra-business-hours__title-row">
			<?php if ( $show_title ) : ?>
				<?php if ( ! empty( $s['title_icon']['value'] ) ) : ?>
					<span class="xtra-business-hours__title-icon" aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $s['title_icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
				<?php endif; ?>
				<<?php echo esc_html( $tag ); ?> class="xtra-business-hours__title"><?php echo esc_html( (string) $s['title'] ); ?></<?php echo esc_html( $tag ); ?>>
			<?php endif; ?>
			<?php $this->print_status( $s, $cfg, $state, $o, 'title' ); ?>
		</div>
		<?php
	}

	/**
	 * Prints one schedule row (li or tr).
	 *
	 * @param array  $row    Row.
	 * @param string $layout list|table|card.
	 * @param array  $s      Settings.
	 * @param array  $o      Options bag.
	 * @param int    $today  Today's weekday.
	 */
	private function print_row( array $row, string $layout, array $s, array $o, int $today ): void {
		$label   = $this->row_label( $row, self::pick( $s['day_format'] ?? 'full', array( 'full', 'short', 'init' ), 'full' ), isset( $s['group_separator'] ) ? (string) $s['group_separator'] : '–' );
		$classes = 'xtra-business-hours__row' . ( empty( $row['ranges'] ) ? ' is-closed' : '' ) . ( in_array( $today, $row['days'], true ) ? ' is-today' : '' );
		$data    = implode( ',', array_map( 'intval', $row['days'] ) );
		$tag_on  = 'yes' === ( $s['show_today_tag'] ?? '' ) && '' !== (string) ( $s['today_tag_text'] ?? '' );

		$is_table = 'table' === $layout;
		?>
		<<?php echo $is_table ? 'tr' : 'li'; ?> class="<?php echo esc_attr( $classes ); ?>" data-days="<?php echo esc_attr( $data ); ?>">
			<?php if ( $is_table ) : ?><th scope="row" class="xtra-business-hours__day-cell"><?php endif; ?>
			<span class="xtra-business-hours__day-wrap">
				<?php if ( ! empty( $row['icon'] ) ) : ?>
					<span class="xtra-business-hours__icon" aria-hidden="true"><?php \Elementor\Icons_Manager::render_icon( $row['icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
				<?php endif; ?>
				<span class="xtra-business-hours__day"><?php echo esc_html( $label ); ?></span>
				<?php if ( $tag_on ) : ?>
					<span class="xtra-business-hours__today-tag"><?php echo esc_html( (string) $s['today_tag_text'] ); ?></span>
				<?php endif; ?>
			</span>
			<?php if ( $is_table ) : ?></th><td class="xtra-business-hours__time-cell"><?php else : ?>
			<span class="xtra-business-hours__leader" aria-hidden="true"></span>
			<?php endif; ?>
			<span class="xtra-business-hours__time">
				<?php $this->print_times( $row['ranges'], $o ); ?>
				<?php if ( '' !== $row['note'] ) : ?>
					<span class="xtra-business-hours__note"><?php echo esc_html( $row['note'] ); ?></span>
				<?php endif; ?>
			</span>
			<?php if ( $is_table ) : ?></td><?php endif; ?>
		</<?php echo $is_table ? 'tr' : 'li'; ?>>
		<?php
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();

		$layout = self::pick( $s['layout'] ?? 'list', array( 'list', 'table', 'card' ), 'list' );

		$built = $this->build_rows( isset( $s['schedule'] ) && is_array( $s['schedule'] ) ? $s['schedule'] : array() );
		$specs = $this->build_specials( isset( $s['special_dates'] ) && is_array( $s['special_dates'] ) ? $s['special_dates'] : array() );
		$conf  = $this->build_config( $s, $built['week'], $specs );
		$cfg   = $conf['cfg'];
		$o     = $conf['o'];
		$state = self::compute_state( $cfg, $conf['now'], $conf['tz'] );

		$rows = ( 'yes' === ( $s['group_days'] ?? '' ) ) ? $this->group_rows( $built['rows'] ) : $built['rows'];

		$classes = array(
			'xtra-business-hours',
			'xtra-business-hours--' . $layout,
			'xtra-business-hours--ranges-' . self::pick( $s['ranges_display'] ?? 'inline', array( 'inline', 'stacked' ), 'inline' ),
		);
		if ( 'list' === $layout && 'yes' === ( $s['show_leader'] ?? '' ) ) {
			$classes[] = 'xtra-business-hours--leader';
		}
		if ( 'yes' === ( $s['badge_pulse'] ?? '' ) ) {
			$classes[] = 'xtra-business-hours--pulse';
		}
		$classes[] = $state['open'] ? 'is-open' : 'is-closed';

		$this->add_render_attribute(
			'wrapper',
			array(
				'class'        => $classes,
				'data-xtra-bh' => wp_json_encode( $cfg ),
			)
		);

		$show_title   = 'yes' === ( $s['show_title'] ?? '' ) && '' !== (string) ( $s['title'] ?? '' );
		$show_desc    = 'yes' === ( $s['show_description'] ?? '' ) && '' !== trim( (string) ( $s['description'] ?? '' ) );
		$show_week    = 'card' !== $layout || 'yes' === ( $s['card_show_week'] ?? 'yes' );
		$show_today_h = 'card' === $layout && 'yes' === ( $s['card_show_today'] ?? '' );
		$caption      = $show_title ? (string) $s['title'] : esc_html__( 'Opening hours', 'talindo-addons-for-elementor' );

		$ahead    = isset( $s['special_days_ahead'] ) ? max( 1, min( 366, (int) $s['special_days_ahead'] ) ) : 60;
		$upcoming = ( 'yes' === ( $s['show_special_list'] ?? '' ) ) ? $this->upcoming_specials( $specs, $state['ymd'], $ahead ) : array();

		$note_text = '';
		if ( $state['todaySpecial'] && 'yes' === ( $s['show_today_note'] ?? '' ) ) {
			$note_text = self::sub(
				$cfg['i18n']['noteText'],
				array(
					'label' => $state['todaySpecial']['l'],
					'hours' => self::hours_text( $state['todayRanges'], $o ),
				)
			);
		}
		?>
		<div <?php $this->print_render_attribute_string( 'wrapper' ); ?>>
			<div class="xtra-business-hours__head">
				<?php $this->print_status( $s, $cfg, $state, $o, 'top' ); ?>
				<?php $this->print_title_row( $s, $cfg, $state, $o ); ?>
				<?php if ( $show_desc ) : ?>
					<p class="xtra-business-hours__description"><?php echo esc_html( (string) $s['description'] ); ?></p>
				<?php endif; ?>
				<?php if ( $show_today_h ) : ?>
					<p class="xtra-business-hours__today-hours-wrap">
						<span class="xtra-business-hours__today-label"><?php echo esc_html( '' !== (string) ( $s['today_tag_text'] ?? '' ) ? (string) $s['today_tag_text'] : __( 'Today', 'talindo-addons-for-elementor' ) ); ?></span>
						<span class="xtra-business-hours__today-hours" data-bh-today-hours><?php $this->print_times( $state['todayRanges'], $o ); ?></span>
					</p>
				<?php endif; ?>
			</div>

			<div class="xtra-business-hours__body">
				<?php if ( 'yes' === ( $s['show_today_note'] ?? '' ) ) : ?>
					<p class="xtra-business-hours__today-note" data-bh-note<?php echo '' === $note_text ? ' hidden' : ''; ?>><?php echo esc_html( $note_text ); ?></p>
				<?php endif; ?>

				<?php if ( $show_week ) : ?>
					<?php if ( 'table' === $layout ) : ?>
						<table class="xtra-business-hours__table">
							<caption class="xtra-sr-only"><?php echo esc_html( $caption ); ?></caption>
							<tbody>
								<?php
								foreach ( $rows as $row ) {
									$this->print_row( $row, $layout, $s, $o, $state['dow'] );
								}
								?>
							</tbody>
						</table>
					<?php else : ?>
						<ul class="xtra-business-hours__list" aria-label="<?php echo esc_attr( $caption ); ?>">
							<?php
							foreach ( $rows as $row ) {
								$this->print_row( $row, $layout, $s, $o, $state['dow'] );
							}
							?>
						</ul>
					<?php endif; ?>
				<?php endif; ?>

				<?php if ( $upcoming ) : ?>
					<div class="xtra-business-hours__special" data-bh-special>
						<?php if ( '' !== (string) ( $s['special_heading'] ?? '' ) ) : ?>
							<p class="xtra-business-hours__special-heading"><?php echo esc_html( (string) $s['special_heading'] ); ?></p>
						<?php endif; ?>
						<ul class="xtra-business-hours__special-list">
							<?php
							foreach ( $upcoming as $item ) {
								$date_txt = self::date_label( $item['start'] );
								if ( $item['end'] !== $item['start'] ) {
									$date_txt .= ' – ' . self::date_label( $item['end'] );
								}
								?>
								<li class="xtra-business-hours__special-item<?php echo $item['c'] ? ' is-closed' : ''; ?>" data-end="<?php echo esc_attr( $item['end'] ); ?>">
									<span class="xtra-business-hours__special-what">
										<?php if ( '' !== $item['l'] ) : ?>
											<span class="xtra-business-hours__special-label"><?php echo esc_html( $item['l'] ); ?></span>
										<?php endif; ?>
										<span class="xtra-business-hours__special-date"><?php echo esc_html( $date_txt ); ?></span>
									</span>
									<span class="xtra-business-hours__special-hours"><?php echo esc_html( self::hours_text( $item['g'], $o ) ); ?></span>
								</li>
								<?php
							}
							?>
						</ul>
					</div>
				<?php endif; ?>

				<?php $this->print_status( $s, $cfg, $state, $o, 'bottom' ); ?>
			</div>
		</div>
		<?php
	}
}
