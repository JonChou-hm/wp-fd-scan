<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Css_Filter;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Utils;

/**
 * Team Member widget — six layouts, hover-reveal socials, contact links (WhatsApp 08xx to 628xx),
 * accessible full-bio modal dialog and a complete style tab.
 */
class Team_Member extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-team-member';
	}

	public function get_title(): string {
		return esc_html__( 'Team Member', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-person';
	}

	public function get_categories(): array {
		return array( 'xtra-general' );
	}

	public function get_keywords(): array {
		return array( 'team', 'member', 'staff', 'profile', 'person', 'employee', 'author', 'social', 'whatsapp', 'bio', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/team-member/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-team-member' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-team-member', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	/**
	 * Social networks: slug => array( label, default icon class ).
	 *
	 * @return array<string, array{0:string,1:string}>
	 */
	private static function networks(): array {
		return array(
			'facebook'  => array( __( 'Facebook', 'talindo-addons-for-elementor' ), 'fab fa-facebook-f' ),
			'x'         => array( __( 'X (Twitter)', 'talindo-addons-for-elementor' ), 'fab fa-x-twitter' ),
			'instagram' => array( __( 'Instagram', 'talindo-addons-for-elementor' ), 'fab fa-instagram' ),
			'linkedin'  => array( __( 'LinkedIn', 'talindo-addons-for-elementor' ), 'fab fa-linkedin-in' ),
			'youtube'   => array( __( 'YouTube', 'talindo-addons-for-elementor' ), 'fab fa-youtube' ),
			'tiktok'    => array( __( 'TikTok', 'talindo-addons-for-elementor' ), 'fab fa-tiktok' ),
			'threads'   => array( __( 'Threads', 'talindo-addons-for-elementor' ), 'fab fa-threads' ),
			'github'    => array( __( 'GitHub', 'talindo-addons-for-elementor' ), 'fab fa-github' ),
			'dribbble'  => array( __( 'Dribbble', 'talindo-addons-for-elementor' ), 'fab fa-dribbble' ),
			'behance'   => array( __( 'Behance', 'talindo-addons-for-elementor' ), 'fab fa-behance' ),
			'pinterest' => array( __( 'Pinterest', 'talindo-addons-for-elementor' ), 'fab fa-pinterest-p' ),
			'telegram'  => array( __( 'Telegram', 'talindo-addons-for-elementor' ), 'fab fa-telegram-plane' ),
			'whatsapp'  => array( __( 'WhatsApp', 'talindo-addons-for-elementor' ), 'fab fa-whatsapp' ),
			'medium'    => array( __( 'Medium', 'talindo-addons-for-elementor' ), 'fab fa-medium-m' ),
			'website'   => array( __( 'Website', 'talindo-addons-for-elementor' ), 'fas fa-globe' ),
			'email'     => array( __( 'Email', 'talindo-addons-for-elementor' ), 'fas fa-envelope' ),
			'custom'    => array( __( 'Custom link', 'talindo-addons-for-elementor' ), 'fas fa-link' ),
		);
	}

	/**
	 * Normalise an international phone number for wa.me ("+44 7700 900123" / "0044 7700 900123" => 447700900123).
	 * Numbers must include the country code; a national number starting with a single 0 cannot be completed here.
	 *
	 * @param string $raw Raw user input.
	 * @return string Digits only, or empty string.
	 */
	public static function normalize_whatsapp( string $raw ): string {
		$digits = preg_replace( '/\D+/', '', $raw );
		if ( ! is_string( $digits ) || '' === $digits ) {
			return '';
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		} elseif ( 0 === strpos( $digits, '0' ) ) {
			return '';
		}
		return ( strlen( $digits ) >= 8 && strlen( $digits ) <= 16 ) ? $digits : '';
	}

	/* ------------------------------------------------------------------
	 * Controls
	 * ---------------------------------------------------------------- */

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	private function register_content_controls(): void {
		// Layout.
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'classic',
				'options' => array(
					'classic'    => esc_html__( 'Classic card', 'talindo-addons-for-elementor' ),
					'overlay'    => esc_html__( 'Overlay (info over image)', 'talindo-addons-for-elementor' ),
					'hover'      => esc_html__( 'Hover reveal social', 'talindo-addons-for-elementor' ),
					'circle'     => esc_html__( 'Circle avatar (centered)', 'talindo-addons-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal (image beside text)', 'talindo-addons-for-elementor' ),
					'list'       => esc_html__( 'Minimal list row', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'overlay_reveal',
			array(
				'label'        => esc_html__( 'Reveal Details on Hover', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Name and role stay visible; bio, contact and social links slide in on hover or keyboard focus. Touch devices always show everything.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'overlay' ),
			)
		);

		$this->add_responsive_control(
			'h_direction',
			array(
				'label'                => esc_html__( 'Image Position', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'row',
				'tablet_default'       => 'row',
				'mobile_default'       => 'row',
				'options'              => array(
					'row'            => esc_html__( 'Beside text (start)', 'talindo-addons-for-elementor' ),
					'row-reverse'    => esc_html__( 'Beside text (end)', 'talindo-addons-for-elementor' ),
					'column'         => esc_html__( 'Stacked (image on top)', 'talindo-addons-for-elementor' ),
					'column-reverse' => esc_html__( 'Stacked (image below)', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'row'            => 'flex-direction: row; --xtra-tm-media-w: var(--xtra-tm-row-w);',
					'row-reverse'    => 'flex-direction: row-reverse; --xtra-tm-media-w: var(--xtra-tm-row-w);',
					'column'         => 'flex-direction: column; --xtra-tm-media-w: 100%;',
					'column-reverse' => 'flex-direction: column-reverse; --xtra-tm-media-w: 100%;',
				),
				'selectors'            => array(
					'{{WRAPPER}} .xtra-team-member' => '{{VALUE}}',
				),
				'condition'            => array( 'layout' => 'horizontal' ),
			)
		);

		$this->add_responsive_control(
			'list_direction',
			array(
				'label'                => esc_html__( 'Row Direction', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'row',
				'tablet_default'       => 'row',
				'mobile_default'       => 'column',
				'options'              => array(
					'row'         => esc_html__( 'Avatar at start', 'talindo-addons-for-elementor' ),
					'row-reverse' => esc_html__( 'Avatar at end', 'talindo-addons-for-elementor' ),
					'column'      => esc_html__( 'Stacked', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'row'         => 'flex-direction: row;',
					'row-reverse' => 'flex-direction: row-reverse;',
					'column'      => 'flex-direction: column; align-items: flex-start;',
				),
				'selectors'            => array(
					'{{WRAPPER}} .xtra-team-member' => '{{VALUE}}',
				),
				'condition'            => array( 'layout' => 'list' ),
			)
		);

		$this->add_responsive_control(
			'alignment',
			array(
				'label'                => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'left'   => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors_dictionary' => array(
					'left'   => 'text-align: start; --xtra-tm-justify: flex-start;',
					'center' => 'text-align: center; --xtra-tm-justify: center;',
					'right'  => 'text-align: end; --xtra-tm-justify: flex-end;',
				),
				'selectors'            => array(
					'{{WRAPPER}} .xtra-team-member' => '{{VALUE}}',
				),
			)
		);

		$this->add_control(
			'name_tag',
			array(
				'label'   => esc_html__( 'Name HTML Tag', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h3',
				'options' => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'h5'   => 'H5',
					'h6'   => 'H6',
					'div'  => 'div',
					'span' => 'span',
					'p'    => 'p',
				),
			)
		);

		$this->add_control(
			'image_effect',
			array(
				'label'       => esc_html__( 'Image Hover Effect', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Also plays when a keyboard user focuses a link inside the card.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'zoom',
				'options'     => array(
					'none'           => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'zoom'           => esc_html__( 'Zoom in', 'talindo-addons-for-elementor' ),
					'zoom-out'       => esc_html__( 'Zoom out', 'talindo-addons-for-elementor' ),
					'rotate'         => esc_html__( 'Slight rotate + zoom', 'talindo-addons-for-elementor' ),
					'grayscale'      => esc_html__( 'Grayscale to color', 'talindo-addons-for-elementor' ),
					'zoom-grayscale' => esc_html__( 'Zoom + grayscale to color', 'talindo-addons-for-elementor' ),
					'shine'          => esc_html__( 'Shine sweep', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->end_controls_section();

		// Member.
		$this->start_controls_section(
			'section_member',
			array(
				'label' => esc_html__( 'Member', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image',
			array(
				'label'   => esc_html__( 'Photo', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => Utils::get_placeholder_image_src() ),
				'dynamic' => array( 'active' => true ),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'image',
				'default'   => 'large',
				'separator' => 'none',
			)
		);

		$this->add_control(
			'image_alt',
			array(
				'label'       => esc_html__( 'Photo Alt Text', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the member name.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'name',
			array(
				'label'       => esc_html__( 'Name', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Rina Maharani', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'name_link',
			array(
				'label'       => esc_html__( 'Name Link', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional: link the name to a profile page.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);

		$this->add_control(
			'role',
			array(
				'label'       => esc_html__( 'Role / Job Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Creative Director', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'show_bio',
			array(
				'label'        => esc_html__( 'Show Short Bio', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'bio',
			array(
				'label'     => esc_html__( 'Short Bio', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXTAREA,
				'rows'      => 4,
				'default'   => esc_html__( 'Leads brand and product design with 10+ years of experience, turning ideas into interfaces people love to use.', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'show_bio' => 'yes' ),
			)
		);

		$this->add_control(
			'badge_text',
			array(
				'label'       => esc_html__( 'Badge / Tag', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional small label such as "Founder" or "Top rated". Leave empty to hide.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Founder', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'badge_position',
			array(
				'label'     => esc_html__( 'Badge Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'tl',
				'options'   => array(
					'tl' => esc_html__( 'Top start', 'talindo-addons-for-elementor' ),
					'tr' => esc_html__( 'Top end', 'talindo-addons-for-elementor' ),
					'bl' => esc_html__( 'Bottom start', 'talindo-addons-for-elementor' ),
					'br' => esc_html__( 'Bottom end', 'talindo-addons-for-elementor' ),
				),
				'condition' => array(
					'badge_text!' => '',
					'layout!'     => 'list',
				),
			)
		);

		$this->end_controls_section();

		// Contact.
		$this->start_controls_section(
			'section_contact',
			array(
				'label' => esc_html__( 'Contact Links', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'email',
			array(
				'label'       => esc_html__( 'Email', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'rina@example.com',
				'placeholder' => 'name@example.com',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'phone',
			array(
				'label'       => esc_html__( 'Phone', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '+1 202 555 0143',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'whatsapp',
			array(
				'label'       => esc_html__( 'WhatsApp Number', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Use the international format with the country code, e.g. +1 202 555 0143. It becomes https://wa.me/12025550143 automatically.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '+1 202 555 0143',
				'placeholder' => '+1 202 555 0143',
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$this->add_control(
			'whatsapp_message',
			array(
				'label'       => esc_html__( 'WhatsApp Pre-filled Message', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Use {name} to insert the member name.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => esc_html__( 'Hi {name}, I have a question.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'whatsapp!' => '' ),
			)
		);

		$this->add_control(
			'contact_text',
			array(
				'label'     => esc_html__( 'Link Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'value',
				'options'   => array(
					'value' => esc_html__( 'Show the email / number', 'talindo-addons-for-elementor' ),
					'label' => esc_html__( 'Show a label (Email, Call, WhatsApp)', 'talindo-addons-for-elementor' ),
					'none'  => esc_html__( 'Icon only', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'contact_direction',
			array(
				'label'                => esc_html__( 'Contact Layout', 'talindo-addons-for-elementor' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => 'column',
				'options'              => array(
					'column' => esc_html__( 'Stacked', 'talindo-addons-for-elementor' ),
					'row'    => esc_html__( 'Inline', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'column' => 'flex-direction: column; align-items: var(--xtra-tm-justify, flex-start);',
					'row'    => 'flex-direction: row; flex-wrap: wrap; align-items: center; justify-content: var(--xtra-tm-justify, flex-start);',
				),
				'selectors'            => array(
					'{{WRAPPER}} .xtra-team-member__contact' => '{{VALUE}}',
				),
			)
		);

		$this->end_controls_section();

		// Social.
		$this->start_controls_section(
			'section_social',
			array(
				'label' => esc_html__( 'Social Links', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_social',
			array(
				'label'        => esc_html__( 'Show Social Links', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$repeater = new \Elementor\Repeater();

		$network_options = array();
		foreach ( self::networks() as $slug => $net ) {
			$network_options[ $slug ] = $net[0];
		}

		$repeater->add_control(
			'network',
			array(
				'label'   => esc_html__( 'Network', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'linkedin',
				'options' => $network_options,
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'dynamic'     => array( 'active' => true ),
				'default'     => array( 'url' => '#' ),
				'placeholder' => 'https://',
				'options'     => array( 'url', 'is_external', 'nofollow' ),
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'       => esc_html__( 'Custom Icon', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Leave empty to use the default icon of the chosen network.', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
			)
		);

		$repeater->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional. Default: "Member name on Network".', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
			)
		);

		$repeater->add_control(
			'custom_colors',
			array(
				'label'        => esc_html__( 'Custom Colors', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$item = '{{WRAPPER}} {{CURRENT_ITEM}} .xtra-team-member__social-link';

		$repeater->add_control(
			'item_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $item => 'color: {{VALUE}};' ),
				'condition' => array( 'custom_colors' => 'yes' ),
			)
		);

		$repeater->add_control(
			'item_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $item => 'background-color: {{VALUE}};' ),
				'condition' => array( 'custom_colors' => 'yes' ),
			)
		);

		$repeater->add_control(
			'item_color_hover',
			array(
				'label'     => esc_html__( 'Hover Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $item . ':hover, ' . $item . ':focus-visible' => 'color: {{VALUE}};' ),
				'condition' => array( 'custom_colors' => 'yes' ),
			)
		);

		$repeater->add_control(
			'item_bg_hover',
			array(
				'label'     => esc_html__( 'Hover Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $item . ':hover, ' . $item . ':focus-visible' => 'background-color: {{VALUE}};' ),
				'condition' => array( 'custom_colors' => 'yes' ),
			)
		);

		$this->add_control(
			'social_items',
			array(
				'label'       => esc_html__( 'Networks', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'network' => 'linkedin',
						'link'    => array( 'url' => '#' ),
					),
					array(
						'network' => 'x',
						'link'    => array( 'url' => '#' ),
					),
					array(
						'network' => 'instagram',
						'link'    => array( 'url' => '#' ),
					),
				),
				'title_field' => '{{ network.charAt( 0 ).toUpperCase() + network.slice( 1 ) }}',
				'condition'   => array( 'show_social' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// Modal.
		$this->start_controls_section(
			'section_modal',
			array(
				'label' => esc_html__( 'Full Bio Dialog', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'enable_modal',
			array(
				'label'        => esc_html__( 'Open Full Bio in a Dialog', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Adds a button that opens an accessible dialog (focus trap, Esc to close, focus returns to the button).', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'modal_button_text',
			array(
				'label'     => esc_html__( 'Button Text', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'View profile', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->add_control(
			'full_bio',
			array(
				'label'     => esc_html__( 'Full Bio', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => '<p>' . esc_html__( 'Rina has led design teams across fintech, e-commerce and education. She believes good design is invisible: it removes friction so people can focus on what matters.', 'talindo-addons-for-elementor' ) . '</p><p>' . esc_html__( 'Outside work she mentors young designers and writes about product craft.', 'talindo-addons-for-elementor' ) . '</p>',
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->add_control(
			'modal_show_image',
			array(
				'label'        => esc_html__( 'Show Photo in Dialog', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->add_control(
			'modal_show_contact',
			array(
				'label'        => esc_html__( 'Show Contact Links in Dialog', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->add_control(
			'modal_show_social',
			array(
				'label'        => esc_html__( 'Show Social Links in Dialog', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->add_control(
			'modal_close_label',
			array(
				'label'     => esc_html__( 'Close Button Label (screen readers)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Close', 'talindo-addons-for-elementor' ),
				'condition' => array( 'enable_modal' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * Style helpers
	 * ---------------------------------------------------------------- */

	/**
	 * Standard text element section: typography + color (+ hover colour) + margin.
	 *
	 * @param string               $id       Control prefix.
	 * @param string               $label    Section label.
	 * @param string               $selector CSS selector (without {{WRAPPER}}).
	 * @param array<string, mixed> $args     condition, hover (selector), margin (bool).
	 */
	private function text_section( string $id, string $label, string $selector, array $args = array() ): void {
		$section = array(
			'label' => $label,
			'tab'   => Controls_Manager::TAB_STYLE,
		);
		if ( ! empty( $args['condition'] ) ) {
			$section['condition'] = $args['condition'];
		}
		$this->start_controls_section( 'section_style_' . $id, $section );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $id . '_typography',
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);

		$this->add_control(
			$id . '_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} ' . $selector => 'color: {{VALUE}};' ),
			)
		);

		if ( ! empty( $args['hover'] ) ) {
			$this->add_control(
				$id . '_color_hover',
				array(
					'label'     => esc_html__( 'Hover Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} ' . $args['hover'] => 'color: {{VALUE}};' ),
				)
			);
		}

		$this->add_group_control(
			\Elementor\Group_Control_Text_Shadow::get_type(),
			array(
				'name'     => $id . '_text_shadow',
				'selector' => '{{WRAPPER}} ' . $selector,
			)
		);

		if ( ! isset( $args['margin'] ) || $args['margin'] ) {
			$this->add_responsive_control(
				$id . '_margin',
				array(
					'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', 'em', 'rem' ),
					'selectors'  => array( '{{WRAPPER}} ' . $selector => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				)
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Responsive border radius + padding dimensions helper.
	 *
	 * @param string $id       Control prefix.
	 * @param string $selector Selector without {{WRAPPER}}.
	 * @param bool   $padding  Include padding.
	 */
	private function radius_padding( string $id, string $selector, bool $padding = true ): void {
		$this->add_responsive_control(
			$id . '_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} ' . $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		if ( $padding ) {
			$this->add_responsive_control(
				$id . '_padding',
				array(
					'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
					'type'       => Controls_Manager::DIMENSIONS,
					'size_units' => array( 'px', 'em', 'rem', '%' ),
					'selectors'  => array( '{{WRAPPER}} ' . $selector => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				)
			);
		}
	}

	/**
	 * Responsive slider helper.
	 *
	 * @param string               $id       Control id.
	 * @param string               $label    Label.
	 * @param array<string, mixed> $selectors Selector => declaration map.
	 * @param array<string, mixed> $extra    Extra control args (range, units, condition, default).
	 */
	private function slider( string $id, string $label, array $selectors, array $extra = array() ): void {
		$this->add_responsive_control(
			$id,
			array_merge(
				array(
					'label'      => $label,
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', 'em', 'rem' ),
					'range'      => array(
						'px'  => array(
							'min' => 0,
							'max' => 200,
						),
						'em'  => array(
							'min' => 0,
							'max' => 12,
							'step' => 0.1,
						),
						'rem' => array(
							'min' => 0,
							'max' => 12,
							'step' => 0.1,
						),
					),
					'selectors'  => $selectors,
				),
				$extra
			)
		);
	}

	private function register_style_controls(): void {
		$this->style_card();
		$this->style_image();
		$this->style_panels();

		$this->text_section(
			'name',
			esc_html__( 'Name', 'talindo-addons-for-elementor' ),
			'.xtra-team-member__name',
			array(
				'hover' => '.xtra-team-member__name-link:hover, {{WRAPPER}} .xtra-team-member__name-link:focus-visible',
			)
		);
		$this->text_section( 'role', esc_html__( 'Role', 'talindo-addons-for-elementor' ), '.xtra-team-member__role' );
		$this->text_section(
			'bio',
			esc_html__( 'Short Bio', 'talindo-addons-for-elementor' ),
			'.xtra-team-member__bio',
			array( 'condition' => array( 'show_bio' => 'yes' ) )
		);

		$this->style_badge();
		$this->style_contact();
		$this->style_social();
		$this->style_button();
		$this->style_modal();
	}

	private function style_card(): void {
		$this->start_controls_section(
			'section_style_card',
			array(
				'label' => esc_html__( 'Card', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->start_controls_tabs( 'card_tabs' );

		$this->start_controls_tab( 'card_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member',
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .xtra-team-member',
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .xtra-team-member',
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'card_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'card_bg_hover',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member:hover, {{WRAPPER}} .xtra-team-member:focus-within',
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border_hover',
				'selector' => '{{WRAPPER}} .xtra-team-member:hover, {{WRAPPER}} .xtra-team-member:focus-within',
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow_hover',
				'selector' => '{{WRAPPER}} .xtra-team-member:hover, {{WRAPPER}} .xtra-team-member:focus-within',
			)
		);
		$this->add_responsive_control(
			'card_lift',
			array(
				'label'      => esc_html__( 'Lift on Hover', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-lift: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->radius_padding( 'card', '.xtra-team-member', false );

		$this->add_responsive_control(
			'card_body_padding',
			array(
				'label'      => esc_html__( 'Content Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->slider(
			'card_gap',
			esc_html__( 'Content Gap', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-team-member__body, {{WRAPPER}} .xtra-team-member__extras, {{WRAPPER}} .xtra-team-member__reveal-inner' => 'gap: {{SIZE}}{{UNIT}};' ),
			array(
				'description' => esc_html__( 'Space between name, role, bio, contact and social links.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'card_transition',
			array(
				'label'      => esc_html__( 'Transition Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1.5,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.35,
					'unit' => 's',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member, {{WRAPPER}} .xtra-team-member__modal' => '--xtra-tm-t: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_image(): void {
		$this->start_controls_section(
			'section_style_image',
			array(
				'label' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'image_width',
			array(
				'label'      => esc_html__( 'Image Width', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Width of the photo block. Leave empty for the layout default (full width, avatar size or 42% depending on the layout).', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'rem', 'em' ),
				'range'      => array(
					'px'  => array(
						'min' => 40,
						'max' => 600,
					),
					'%'   => array(
						'min' => 10,
						'max' => 100,
					),
					'rem' => array(
						'min' => 2,
						'max' => 30,
					),
					'em'  => array(
						'min' => 2,
						'max' => 30,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-row-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'image_ratio',
			array(
				'label'     => esc_html__( 'Aspect Ratio', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Layout default', 'talindo-addons-for-elementor' ),
					'1 / 1'  => '1:1',
					'4 / 5'  => '4:5',
					'3 / 4'  => '3:4',
					'2 / 3'  => '2:3',
					'4 / 3'  => '4:3',
					'3 / 2'  => '3:2',
					'16 / 9' => '16:9',
					'auto'   => esc_html__( 'Original', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-ratio: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'image_position',
			array(
				'label'     => esc_html__( 'Focal Point', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''              => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'top'           => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom'        => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'left center'   => esc_html__( 'Left', 'talindo-addons-for-elementor' ),
					'right center'  => esc_html__( 'Right', 'talindo-addons-for-elementor' ),
					'center 20%'    => esc_html__( 'Upper third (faces)', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-team-member .xtra-team-member__img' => 'object-position: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'image_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__media' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'image_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__media, {{WRAPPER}} .xtra-team-member__img-wrap' => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'image_border',
				'selector' => '{{WRAPPER}} .xtra-team-member__media',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'image_shadow',
				'selector' => '{{WRAPPER}} .xtra-team-member__media',
			)
		);

		$this->add_control(
			'image_effect_heading',
			array(
				'label'     => esc_html__( 'Hover Effect', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'image_effect!' => 'none' ),
			)
		);

		$this->add_control(
			'image_zoom',
			array(
				'label'      => esc_html__( 'Zoom Amount', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 1,
						'max'  => 1.5,
						'step' => 0.01,
					),
				),
				'default'    => array( 'size' => 1.08 ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-zoom: {{SIZE}};' ),
				'condition'  => array( 'image_effect' => array( 'zoom', 'zoom-out', 'rotate', 'zoom-grayscale' ) ),
			)
		);

		$this->add_control(
			'image_effect_duration',
			array(
				'label'      => esc_html__( 'Effect Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0.1,
						'max'  => 2,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.6,
					'unit' => 's',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-fx-t: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'image_effect!' => 'none' ),
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'     => 'image_css_filter',
				'selector' => '{{WRAPPER}} .xtra-team-member .xtra-team-member__img',
			)
		);

		$this->add_group_control(
			Group_Control_Css_Filter::get_type(),
			array(
				'name'      => 'image_css_filter_hover',
				'label'     => esc_html__( 'CSS Filter (Hover)', 'talindo-addons-for-elementor' ),
				'selector'  => '{{WRAPPER}} .xtra-team-member:hover .xtra-team-member__img, {{WRAPPER}} .xtra-team-member:focus-within .xtra-team-member__img',
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'           => 'image_hover_overlay',
				'label'          => esc_html__( 'Hover Overlay', 'talindo-addons-for-elementor' ),
				'types'          => array( 'classic', 'gradient' ),
				'exclude'        => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'       => '{{WRAPPER}} .xtra-team-member__img-wrap::before',
				'fields_options' => array(
					'background' => array( 'label' => esc_html__( 'Hover Overlay', 'talindo-addons-for-elementor' ) ),
				),
				'separator'      => 'before',
			)
		);

		$this->add_control(
			'image_initials_heading',
			array(
				'label'     => esc_html__( 'Initials Placeholder (no photo)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'initials_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__initials' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'initials_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member__initials',
			)
		);

		$this->end_controls_section();
	}

	private function style_panels(): void {
		// Overlay info panel.
		$this->start_controls_section(
			'section_style_overlay',
			array(
				'label'     => esc_html__( 'Overlay Info Panel', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'overlay' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'overlay_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member--layout-overlay .xtra-team-member__body',
			)
		);

		$this->add_responsive_control(
			'overlay_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member--layout-overlay .xtra-team-member__body' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'overlay_text_color',
			array(
				'label'       => esc_html__( 'Default Text Color', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Applies to name, role, bio and contact text over the image (unless set individually).', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'selectors'   => array( '{{WRAPPER}} .xtra-team-member--layout-overlay' => '--xtra-tm-ink: {{VALUE}}; --xtra-tm-muted: {{VALUE}};' ),
			)
		);

		$this->end_controls_section();

		// Hover social bar.
		$this->start_controls_section(
			'section_style_social_bar',
			array(
				'label'     => esc_html__( 'Hover Social Bar', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'layout' => 'hover' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'social_bar_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member__social-wrap',
			)
		);

		$this->add_responsive_control(
			'social_bar_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__social-wrap' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_badge(): void {
		$this->start_controls_section(
			'section_style_badge',
			array(
				'label'     => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'badge_text!' => '' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => '{{WRAPPER}} .xtra-team-member__badge',
			)
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__badge' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'badge_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => '{{WRAPPER}} .xtra-team-member__badge',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'badge_border',
				'selector' => '{{WRAPPER}} .xtra-team-member__badge',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'badge_shadow',
				'selector' => '{{WRAPPER}} .xtra-team-member__badge',
			)
		);

		$this->radius_padding( 'badge', '.xtra-team-member__badge' );

		$this->slider(
			'badge_offset',
			esc_html__( 'Offset from Edge', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-team-member' => '--xtra-tm-badge-offset: {{SIZE}}{{UNIT}};' ),
			array( 'condition' => array( 'layout!' => 'list' ) )
		);

		$this->end_controls_section();
	}

	private function style_contact(): void {
		$this->start_controls_section(
			'section_style_contact',
			array(
				'label' => esc_html__( 'Contact Links', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$link = '{{WRAPPER}} .xtra-team-member__contact-link';

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'contact_typography',
				'selector' => $link,
			)
		);

		$this->start_controls_tabs( 'contact_tabs' );

		$this->start_controls_tab( 'contact_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'contact_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $link => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'contact_icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__contact-icon' => 'color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'contact_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'contact_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $link . ':hover, ' . $link . ':focus-visible' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'contact_icon_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $link . ':hover .xtra-team-member__contact-icon, ' . $link . ':focus-visible .xtra-team-member__contact-icon' => 'color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->slider(
			'contact_icon_size',
			esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-team-member__contact-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			array( 'separator' => 'before' )
		);

		$this->slider(
			'contact_icon_gap',
			esc_html__( 'Icon Spacing', 'talindo-addons-for-elementor' ),
			array( $link => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->slider(
			'contact_gap',
			esc_html__( 'Space Between Links', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-team-member__contact' => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->add_responsive_control(
			'contact_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__contact' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_social(): void {
		$this->start_controls_section(
			'section_style_social',
			array(
				'label'     => esc_html__( 'Social Icons', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_social' => 'yes' ),
			)
		);

		$link = '{{WRAPPER}} .xtra-team-member__social-link';
		$hov  = $link . ':hover, ' . $link . ':focus-visible';

		$this->add_control(
			'social_shape',
			array(
				'label'   => esc_html__( 'Shape', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'circle',
				'options' => array(
					'circle'  => esc_html__( 'Circle', 'talindo-addons-for-elementor' ),
					'rounded' => esc_html__( 'Rounded square', 'talindo-addons-for-elementor' ),
					'square'  => esc_html__( 'Square', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'None (icon only)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'social_brand',
			array(
				'label'        => esc_html__( 'Use Brand Colors', 'talindo-addons-for-elementor' ),
				'description'  => esc_html__( 'Each network gets its own official color. Turns off the manual color controls below.', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'social_brand_mode',
			array(
				'label'     => esc_html__( 'Brand Color Applies To', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'icon',
				'options'   => array(
					'icon' => esc_html__( 'Icon (fills on hover)', 'talindo-addons-for-elementor' ),
					'fill' => esc_html__( 'Background (white icon)', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'social_brand' => 'yes' ),
			)
		);

		$this->slider(
			'social_icon_size',
			esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
			array( $link => 'font-size: {{SIZE}}{{UNIT}};' ),
			array(
				'range' => array(
					'px'  => array(
						'min' => 8,
						'max' => 60,
					),
					'em'  => array(
						'min'  => 0.5,
						'max'  => 4,
						'step' => 0.05,
					),
					'rem' => array(
						'min'  => 0.5,
						'max'  => 4,
						'step' => 0.05,
					),
				),
			)
		);

		$this->slider(
			'social_box_size',
			esc_html__( 'Box Size', 'talindo-addons-for-elementor' ),
			array( $link => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			array(
				'range'     => array(
					'px'  => array(
						'min' => 20,
						'max' => 100,
					),
					'em'  => array(
						'min'  => 1,
						'max'  => 6,
						'step' => 0.05,
					),
					'rem' => array(
						'min'  => 1,
						'max'  => 6,
						'step' => 0.05,
					),
				),
				'condition' => array( 'social_shape!' => 'none' ),
			)
		);

		$this->slider(
			'social_gap',
			esc_html__( 'Spacing Between Icons', 'talindo-addons-for-elementor' ),
			array( '{{WRAPPER}} .xtra-team-member__social' => 'gap: {{SIZE}}{{UNIT}};' )
		);

		$this->start_controls_tabs( 'social_tabs' );

		$this->start_controls_tab( 'social_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'social_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $link => 'color: {{VALUE}};' ),
				'condition' => array( 'social_brand!' => 'yes' ),
			)
		);
		$this->add_control(
			'social_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $link => 'background-color: {{VALUE}};' ),
				'condition' => array(
					'social_brand!' => 'yes',
					'social_shape!' => 'none',
				),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'social_border',
				'selector' => $link,
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'social_shadow',
				'selector' => $link,
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'social_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'social_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $hov => 'color: {{VALUE}};' ),
				'condition' => array( 'social_brand!' => 'yes' ),
			)
		);
		$this->add_control(
			'social_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $hov => 'background-color: {{VALUE}};' ),
				'condition' => array(
					'social_brand!' => 'yes',
					'social_shape!' => 'none',
				),
			)
		);
		$this->add_control(
			'social_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $hov => 'border-color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'social_shadow_hover',
				'selector' => $hov,
			)
		);
		$this->add_control(
			'social_lift',
			array(
				'label'      => esc_html__( 'Lift on Hover', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 12,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__social' => '--xtra-tm-social-lift: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_responsive_control(
			'social_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( $link => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
				'condition'  => array( 'social_shape!' => 'none' ),
				'separator'  => 'before',
			)
		);

		$this->add_responsive_control(
			'social_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-team-member__social' => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_button(): void {
		$this->start_controls_section(
			'section_style_button',
			array(
				'label'     => esc_html__( 'Dialog Button', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'enable_modal' => 'yes' ),
			)
		);

		$btn = '{{WRAPPER}} .xtra-team-member__more';

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'button_typography',
				'selector' => $btn,
			)
		);

		$this->start_controls_tabs( 'button_tabs' );

		$this->start_controls_tab( 'button_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'button_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'button_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $btn,
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'button_border',
				'selector' => $btn,
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'button_shadow',
				'selector' => $btn,
			)
		);
		$this->end_controls_tab();

		$this->start_controls_tab( 'button_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'button_color_hover',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'button_bg_hover',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $btn . ':hover, ' . $btn . ':focus-visible',
			)
		);
		$this->add_control(
			'button_border_color_hover',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $btn . ':hover, ' . $btn . ':focus-visible' => 'border-color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'button_shadow_hover',
				'selector' => $btn . ':hover, ' . $btn . ':focus-visible',
			)
		);
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->radius_padding( 'button', '.xtra-team-member__more' );

		$this->add_control(
			'button_transition',
			array(
				'label'      => esc_html__( 'Transition Duration (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'selectors'  => array( $btn => 'transition-duration: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_modal(): void {
		$this->start_controls_section(
			'section_style_modal',
			array(
				'label'     => esc_html__( 'Dialog Window', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'enable_modal' => 'yes' ),
			)
		);

		$dlg = '{{WRAPPER}} .xtra-team-member__dialog';

		$this->add_control(
			'modal_backdrop',
			array(
				'label'     => esc_html__( 'Backdrop Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__modal' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'modal_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $dlg,
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'modal_border',
				'selector' => $dlg,
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'modal_shadow',
				'selector' => $dlg,
			)
		);

		$this->radius_padding( 'modal', '.xtra-team-member__dialog' );

		$this->slider(
			'modal_width',
			esc_html__( 'Max Width', 'talindo-addons-for-elementor' ),
			array( $dlg => 'max-width: {{SIZE}}{{UNIT}};' ),
			array(
				'size_units' => array( 'px', '%', 'vw' ),
				'range'      => array(
					'px' => array(
						'min' => 280,
						'max' => 1200,
					),
					'%'  => array(
						'min' => 30,
						'max' => 100,
					),
					'vw' => array(
						'min' => 30,
						'max' => 100,
					),
				),
			)
		);

		$this->add_control(
			'modal_content_heading',
			array(
				'label'     => esc_html__( 'Dialog Content', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'modal_name_typography',
				'label'    => esc_html__( 'Name Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-team-member__dialog-name',
			)
		);
		$this->add_control(
			'modal_name_color',
			array(
				'label'     => esc_html__( 'Name Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__dialog-name' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'modal_role_typography',
				'label'    => esc_html__( 'Role Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-team-member__dialog-role',
			)
		);
		$this->add_control(
			'modal_role_color',
			array(
				'label'     => esc_html__( 'Role Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__dialog-role' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'modal_bio_typography',
				'label'    => esc_html__( 'Bio Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-team-member__dialog-bio',
			)
		);
		$this->add_control(
			'modal_bio_color',
			array(
				'label'     => esc_html__( 'Bio Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-team-member__dialog-bio' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'modal_close_heading',
			array(
				'label'     => esc_html__( 'Close Button', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$close = '{{WRAPPER}} .xtra-team-member__dialog-close';

		$this->start_controls_tabs( 'close_tabs' );
		$this->start_controls_tab( 'close_tab_normal', array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'close_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $close => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'close_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $close => 'background-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->start_controls_tab( 'close_tab_hover', array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) ) );
		$this->add_control(
			'close_color_hover',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $close . ':hover, ' . $close . ':focus-visible' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'close_bg_hover',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $close . ':hover, ' . $close . ':focus-visible' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->slider(
			'close_size',
			esc_html__( 'Button Size', 'talindo-addons-for-elementor' ),
			array( $close => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			array(
				'range'     => array(
					'px' => array(
						'min' => 24,
						'max' => 72,
					),
				),
				'size_units' => array( 'px' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------
	 * Render
	 * ---------------------------------------------------------------- */

	/**
	 * Allow-list helper.
	 *
	 * @param mixed    $value    Raw value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Fallback.
	 */
	private static function pick( $value, array $allowed, string $fallback ): string {
		return in_array( $value, $allowed, true ) ? (string) $value : $fallback;
	}

	private static function initials( string $name ): string {
		$parts = preg_split( '/\s+/u', trim( $name ), -1, PREG_SPLIT_NO_EMPTY );
		if ( empty( $parts ) ) {
			return '?';
		}
		$out = mb_substr( $parts[0], 0, 1 );
		if ( count( $parts ) > 1 ) {
			$out .= mb_substr( $parts[ count( $parts ) - 1 ], 0, 1 );
		}
		return strtoupper( $out );
	}

	/**
	 * Build the photo markup (already escaped).
	 *
	 * @param array<string, mixed> $s    Settings.
	 * @param string               $alt  Alt text.
	 * @param string               $name Member name (for initials).
	 */
	private function get_photo_html( array $s, string $alt, string $name ): string {
		$image = ( isset( $s['image'] ) && is_array( $s['image'] ) ) ? $s['image'] : array();
		$id    = ! empty( $image['id'] ) ? (int) $image['id'] : 0;
		$url   = ! empty( $image['url'] ) ? (string) $image['url'] : '';

		if ( ! $id && '' === $url ) {
			return '<span class="xtra-team-member__initials" aria-hidden="true">' . esc_html( self::initials( $name ) ) . '</span>';
		}

		$size = ! empty( $s['image_size'] ) ? (string) $s['image_size'] : 'large';

		if ( $id && 'custom' !== $size && wp_attachment_is_image( $id ) ) {
			$html = wp_get_attachment_image(
				$id,
				$size,
				false,
				array(
					'class'    => 'xtra-team-member__img',
					'alt'      => $alt,
					'loading'  => 'lazy',
					'decoding' => 'async',
				)
			);
			if ( '' !== $html ) {
				return $html;
			}
		}

		if ( $id ) {
			$src = Group_Control_Image_Size::get_attachment_image_src( $id, 'image', $s );
			if ( $src ) {
				$url = (string) $src;
			}
		}

		return '<img class="xtra-team-member__img" src="' . esc_url( $url ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" decoding="async" />';
	}

	/**
	 * Contact items.
	 *
	 * @param array<string, mixed> $s    Settings.
	 * @param string               $name Member name.
	 * @return array<int, array<string, string>>
	 */
	private function get_contacts( array $s, string $name ): array {
		$items = array();

		$email = isset( $s['email'] ) ? sanitize_email( (string) $s['email'] ) : '';
		if ( '' !== $email ) {
			$items[] = array(
				'type'  => 'email',
				'href'  => 'mailto:' . $email,
				'text'  => $email,
				'label' => __( 'Email', 'talindo-addons-for-elementor' ),
				'icon'  => 'fas fa-envelope',
			);
		}

		$phone = isset( $s['phone'] ) ? trim( (string) $s['phone'] ) : '';
		$tel   = preg_replace( '/[^0-9+]/', '', $phone );
		if ( is_string( $tel ) && '' !== $tel ) {
			$items[] = array(
				'type'  => 'phone',
				'href'  => 'tel:' . $tel,
				'text'  => $phone,
				'label' => __( 'Call', 'talindo-addons-for-elementor' ),
				'icon'  => 'fas fa-phone',
			);
		}

		$wa_raw = isset( $s['whatsapp'] ) ? trim( (string) $s['whatsapp'] ) : '';
		$wa     = self::normalize_whatsapp( $wa_raw );
		if ( '' !== $wa ) {
			$href = 'https://wa.me/' . $wa;
			$msg  = isset( $s['whatsapp_message'] ) ? trim( (string) $s['whatsapp_message'] ) : '';
			if ( '' !== $msg ) {
				$msg  = str_replace( '{name}', $name, $msg );
				$href = add_query_arg( 'text', rawurlencode( $msg ), $href );
			}
			$items[] = array(
				'type'  => 'whatsapp',
				'href'  => $href,
				'text'  => $wa_raw,
				'label' => __( 'WhatsApp', 'talindo-addons-for-elementor' ),
				'icon'  => 'fab fa-whatsapp',
			);
		}

		return $items;
	}

	private static function icon_array( string $class_name ): array {
		return array(
			'value'   => $class_name,
			'library' => ( 0 === strpos( $class_name, 'fab ' ) ) ? 'fa-brands' : 'fa-solid',
		);
	}

	/**
	 * Print contact list.
	 *
	 * @param array<int, array<string, string>> $contacts Contacts.
	 * @param string                            $mode     value|label|none.
	 * @param string                            $name     Member name.
	 */
	private function print_contacts( array $contacts, string $mode, string $name ): void {
		if ( empty( $contacts ) ) {
			return;
		}
		?>
		<ul class="xtra-team-member__contact" role="list">
			<?php
			foreach ( $contacts as $c ) :
				$text = ( 'value' === $mode ) ? $c['text'] : $c['label'];
				?>
				<li class="xtra-team-member__contact-item">
					<a class="xtra-team-member__contact-link xtra-team-member__contact-link--<?php echo esc_attr( $c['type'] ); ?> xtra-focusable"
						href="<?php echo esc_url( $c['href'] ); ?>"
						<?php if ( 'whatsapp' === $c['type'] ) : ?>
							target="_blank" rel="noopener"
						<?php endif; ?>
						<?php if ( 'label' === $mode && '' !== $name ) : ?>
							aria-label="<?php echo esc_attr( trim( $c['label'] . ' ' . $name ) ); ?>"
						<?php endif; ?>>
						<span class="xtra-team-member__contact-icon" aria-hidden="true"><?php Icons_Manager::render_icon( self::icon_array( $c['icon'] ), array( 'aria-hidden' => 'true' ) ); ?></span>
						<?php if ( 'none' === $mode ) : ?>
							<span class="xtra-sr-only"><?php echo esc_html( trim( $c['label'] . ' ' . $name ) ); ?></span>
						<?php else : ?>
							<span class="xtra-team-member__contact-text"><?php echo esc_html( $text ); ?></span>
						<?php endif; ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
	}

	/**
	 * Print social list.
	 *
	 * @param array<string, mixed> $s       Settings.
	 * @param string               $name    Member name.
	 * @param string               $context Unique key for render attributes (page|modal).
	 */
	private function print_social( array $s, string $name, string $context ): void {
		$items = ( isset( $s['social_items'] ) && is_array( $s['social_items'] ) ) ? $s['social_items'] : array();
		if ( 'yes' !== ( $s['show_social'] ?? '' ) || empty( $items ) ) {
			return;
		}

		$networks = self::networks();
		$shape    = self::pick( $s['social_shape'] ?? 'circle', array( 'circle', 'rounded', 'square', 'none' ), 'circle' );
		$brand    = ( 'yes' === ( $s['social_brand'] ?? '' ) ) ? self::pick( $s['social_brand_mode'] ?? 'icon', array( 'icon', 'fill' ), 'icon' ) : '';

		$classes = 'xtra-team-member__social xtra-team-member__social--' . $shape;
		if ( '' !== $brand ) {
			$classes .= ' xtra-team-member__social--brand-' . $brand;
		}

		$printed = false;
		foreach ( $items as $index => $item ) {
			if ( empty( $item['link']['url'] ) ) {
				continue;
			}
			if ( ! $printed ) {
				echo '<ul class="' . esc_attr( $classes ) . '" role="list">';
				$printed = true;
			}

			$network = self::pick( $item['network'] ?? 'custom', array_keys( $networks ), 'custom' );
			$label   = $networks[ $network ][0];
			$item_id = ! empty( $item['_id'] ) ? sanitize_html_class( (string) $item['_id'] ) : (string) $index;
			$key     = 'social-' . $context . '-' . $item_id;

			$this->add_link_attributes( $key, $item['link'] );
			if ( ! empty( $item['link']['is_external'] ) ) {
				$this->add_render_attribute( $key, 'rel', 'noopener' );
			}

			if ( ! empty( $item['aria_label'] ) ) {
				$aria = (string) $item['aria_label'];
			} elseif ( '' !== $name ) {
				/* translators: 1: team member name, 2: social network name (e.g. "Jane on LinkedIn"). */
				$aria = sprintf( __( '%1$s on %2$s', 'talindo-addons-for-elementor' ), $name, $label );
			} else {
				$aria = $label;
			}

			$this->add_render_attribute(
				$key,
				array(
					'class'      => array( 'xtra-team-member__social-link', 'xtra-team-member__social-link--' . $network, 'xtra-focusable' ),
					'aria-label' => $aria,
				)
			);

			$icon = ( ! empty( $item['icon']['value'] ) ) ? $item['icon'] : self::icon_array( $networks[ $network ][1] );
			?>
			<li class="xtra-team-member__social-item elementor-repeater-item-<?php echo esc_attr( $item_id ); ?>">
				<a <?php $this->print_render_attribute_string( $key ); ?>><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></a>
			</li>
			<?php
		}
		if ( $printed ) {
			echo '</ul>';
		}
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();

		$layout = self::pick( $s['layout'] ?? 'classic', array( 'classic', 'overlay', 'hover', 'circle', 'horizontal', 'list' ), 'classic' );
		$effect = self::pick( $s['image_effect'] ?? 'zoom', array( 'none', 'zoom', 'zoom-out', 'rotate', 'grayscale', 'zoom-grayscale', 'shine' ), 'zoom' );
		$tag    = self::pick( $s['name_tag'] ?? 'h3', array( 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ), 'h3' );
		$badgep = self::pick( $s['badge_position'] ?? 'tl', array( 'tl', 'tr', 'bl', 'br' ), 'tl' );
		$mode   = self::pick( $s['contact_text'] ?? 'value', array( 'value', 'label', 'none' ), 'value' );

		$name  = isset( $s['name'] ) ? trim( (string) $s['name'] ) : '';
		$role  = isset( $s['role'] ) ? trim( (string) $s['role'] ) : '';
		$bio   = ( 'yes' === ( $s['show_bio'] ?? '' ) && isset( $s['bio'] ) ) ? trim( (string) $s['bio'] ) : '';
		$badge = isset( $s['badge_text'] ) ? trim( (string) $s['badge_text'] ) : '';
		$alt   = ! empty( $s['image_alt'] ) ? (string) $s['image_alt'] : $name;

		$contacts   = $this->get_contacts( $s, $name );
		$has_social = false;
		if ( 'yes' === ( $s['show_social'] ?? '' ) && ! empty( $s['social_items'] ) && is_array( $s['social_items'] ) ) {
			foreach ( $s['social_items'] as $it ) {
				if ( ! empty( $it['link']['url'] ) ) {
					$has_social = true;
					break;
				}
			}
		}
		$has_modal       = ( 'yes' === ( $s['enable_modal'] ?? '' ) );
		$social_in_media = ( 'hover' === $layout );
		$reveal          = ( 'overlay' === $layout && 'yes' === ( $s['overlay_reveal'] ?? '' ) );

		$classes = array(
			'xtra-team-member',
			'xtra-team-member--layout-' . $layout,
			'xtra-team-member--fx-' . $effect,
			'xtra-team-member--badge-' . $badgep,
		);
		if ( $reveal ) {
			$classes[] = 'xtra-team-member--reveal';
		}
		$this->add_render_attribute( 'card', 'class', $classes );

		$has_name_link = ! empty( $s['name_link']['url'] );
		if ( $has_name_link ) {
			$this->add_link_attributes( 'name_link', $s['name_link'] );
			$this->add_render_attribute( 'name_link', 'class', 'xtra-team-member__name-link xtra-focusable' );
			if ( ! empty( $s['name_link']['is_external'] ) ) {
				$this->add_render_attribute( 'name_link', 'rel', 'noopener' );
			}
		}

		$photo = $this->get_photo_html( $s, $alt, $name );
		$badge_html = '' !== $badge ? '<span class="xtra-team-member__badge">' . esc_html( $badge ) . '</span>' : '';
		?>
		<article <?php $this->print_render_attribute_string( 'card' ); ?>>
			<div class="xtra-team-member__media">
				<span class="xtra-team-member__img-wrap"><?php echo $photo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_photo_html(). ?></span>
				<?php
				if ( 'list' !== $layout ) {
					echo $badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
				}
				if ( $social_in_media && $has_social ) :
					?>
					<div class="xtra-team-member__social-wrap">
						<?php $this->print_social( $s, $name, 'page' ); ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="xtra-team-member__body">
				<?php if ( '' !== $name || '' !== $role || ( 'list' === $layout && '' !== $badge ) ) : ?>
					<div class="xtra-team-member__head">
						<?php if ( '' !== $name ) : ?>
							<<?php echo esc_attr( $tag ); ?> class="xtra-team-member__name">
								<?php if ( $has_name_link ) : ?>
									<a <?php $this->print_render_attribute_string( 'name_link' ); ?>><?php echo esc_html( $name ); ?></a>
								<?php else : ?>
									<?php echo esc_html( $name ); ?>
								<?php endif; ?>
							</<?php echo esc_attr( $tag ); ?>>
						<?php endif; ?>
						<?php if ( '' !== $role ) : ?>
							<p class="xtra-team-member__role"><?php echo esc_html( $role ); ?></p>
						<?php endif; ?>
						<?php
						if ( 'list' === $layout ) {
							echo $badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
						}
						?>
					</div>
				<?php endif; ?>

				<?php if ( $reveal ) : ?>
					<div class="xtra-team-member__reveal"><div class="xtra-team-member__reveal-inner">
				<?php endif; ?>

				<?php if ( '' !== $bio ) : ?>
					<p class="xtra-team-member__bio"><?php echo esc_html( $bio ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $contacts ) || ( $has_social && ! $social_in_media ) || $has_modal ) : ?>
					<div class="xtra-team-member__extras">
						<?php $this->print_contacts( $contacts, $mode, $name ); ?>
						<?php
						if ( ! $social_in_media ) {
							$this->print_social( $s, $name, 'page' );
						}
						?>
						<?php if ( $has_modal ) : ?>
							<button type="button" class="xtra-team-member__more xtra-focusable" aria-haspopup="dialog" aria-expanded="false">
								<?php echo esc_html( ! empty( $s['modal_button_text'] ) ? $s['modal_button_text'] : __( 'View profile', 'talindo-addons-for-elementor' ) ); ?>
								<?php if ( '' !== $name ) : ?>
									<span class="xtra-sr-only"><?php echo esc_html( ' - ' . $name ); ?></span>
								<?php endif; ?>
							</button>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $reveal ) : ?>
					</div></div>
				<?php endif; ?>
			</div>

			<?php
			if ( $has_modal ) {
				$this->print_modal( $s, $name, $role, $alt, $contacts, $mode );
			}
			?>
		</article>
		<?php
	}

	/**
	 * Print the (initially hidden) dialog markup. JS moves it to a body-level portal on init.
	 *
	 * @param array<string, mixed>              $s        Settings.
	 * @param string                            $name     Name.
	 * @param string                            $role     Role.
	 * @param string                            $alt      Photo alt.
	 * @param array<int, array<string, string>> $contacts Contacts.
	 * @param string                            $mode     Contact text mode.
	 */
	private function print_modal( array $s, string $name, string $role, string $alt, array $contacts, string $mode ): void {
		$full_bio   = isset( $s['full_bio'] ) ? (string) $s['full_bio'] : '';
		$close      = ! empty( $s['modal_close_label'] ) ? (string) $s['modal_close_label'] : __( 'Close', 'talindo-addons-for-elementor' );
		$show_img   = ( 'yes' === ( $s['modal_show_image'] ?? '' ) );
		$show_con   = ( 'yes' === ( $s['modal_show_contact'] ?? '' ) );
		$show_soc   = ( 'yes' === ( $s['modal_show_social'] ?? '' ) );
		$dialog_lbl = '' !== $name ? $name : __( 'Team member profile', 'talindo-addons-for-elementor' );
		?>
		<div class="xtra-team-member__modal" hidden>
			<div class="xtra-team-member__dialog" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $dialog_lbl ); ?>" tabindex="-1">
				<button type="button" class="xtra-team-member__dialog-close xtra-focusable" aria-label="<?php echo esc_attr( $close ); ?>">
					<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M6 6l12 12M18 6L6 18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
				</button>
				<?php if ( $show_img ) : ?>
					<div class="xtra-team-member__dialog-media">
						<span class="xtra-team-member__img-wrap"><?php echo $this->get_photo_html( $s, $alt, $name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in get_photo_html(). ?></span>
					</div>
				<?php endif; ?>
				<div class="xtra-team-member__dialog-body">
					<?php if ( '' !== $name ) : ?>
						<h2 class="xtra-team-member__dialog-name"><?php echo esc_html( $name ); ?></h2>
					<?php endif; ?>
					<?php if ( '' !== $role ) : ?>
						<p class="xtra-team-member__dialog-role"><?php echo esc_html( $role ); ?></p>
					<?php endif; ?>
					<?php if ( '' !== $full_bio ) : ?>
						<div class="xtra-team-member__dialog-bio"><?php echo wp_kses_post( $full_bio ); ?></div>
					<?php endif; ?>
					<?php
					if ( $show_con ) {
						$this->print_contacts( $contacts, $mode, $name );
					}
					if ( $show_soc ) {
						$this->print_social( $s, $name, 'modal' );
					}
					?>
				</div>
			</div>
		</div>
		<?php
	}
}
