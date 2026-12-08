<?php
namespace Xtra\Addons\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Image_Size;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Repeater;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Content Switcher — 2 to 4 states (monthly/yearly, before/after, plans...) with five visual styles,
 * text / saved-template / image content per state, sliding indicator, sync groups, deep links and
 * a documented JavaScript event API.
 *
 * Public JavaScript API (all on `document`):
 *
 *   // Listen: fired every time a user changes any Content Switcher.
 *   document.addEventListener( 'xtra:content-switch', function ( e ) {
 *       // e.detail = { group: 'billing', index: 1, slug: 'yearly', source: <HTMLElement>, initial: false }
 *       // `initial: true` marks the one-off announcement of a grouped switcher's starting state at page load.
 *   } );
 *
 *   // Control: switchers sharing the group id follow this event.
 *   document.dispatchEvent( new CustomEvent( 'xtra:content-switch', { detail: { group: 'billing', index: 0 } } ) );
 *
 *   // Pricing Tables: give a Pricing Table the same "Billing Switch Group" as this switcher's Group ID and it swaps
 *   // monthly/yearly prices by itself (first state = monthly, any other state = yearly), for any number of tables.
 *
 *   // CSS hook: switchers with a Group ID mirror their state to <html data-xtra-switch-{group}="{index}">.
 */
class Content_Switcher extends \Elementor\Widget_Base {

	public function get_name(): string {
		return 'xtra-content-switcher';
	}

	public function get_title(): string {
		return esc_html__( 'Content Switcher', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-exchange';
	}

	public function get_categories(): array {
		return array( 'xtra-marketing' );
	}

	public function get_keywords(): array {
		return array( 'switcher', 'toggle', 'switch', 'monthly', 'yearly', 'pricing', 'tabs', 'content', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/content-switcher/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-content-switcher' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-content-switcher', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		// A state can embed a saved template, whose visibility may change: do not cache the rendered markup.
		return true;
	}

	/**
	 * Build a `{{TOP}}{{UNIT}} ...` dimensions declaration.
	 */
	private function box( string $prop ): string {
		return $prop . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};';
	}

	/**
	 * Saved Elementor templates for the per-state template select. Only queried inside the editor / admin,
	 * so the frontend never pays for it (render does not need the option list).
	 *
	 * @return array<string,string>
	 */
	private function get_template_options(): array {
		static $options = null;

		if ( null !== $options ) {
			return $options;
		}

		$options = array( '' => esc_html__( '— Select a template —', 'talindo-addons-for-elementor' ) );

		$in_editor = is_admin() || wp_doing_ajax() || ( isset( \Elementor\Plugin::$instance->editor ) && \Elementor\Plugin::$instance->editor->is_edit_mode() );
		if ( ! $in_editor ) {
			return $options;
		}

		$templates = get_posts(
			array(
				'post_type'        => 'elementor_library',
				'post_status'      => 'publish',
				'posts_per_page'   => 100,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'no_found_rows'    => true,
				'suppress_filters' => false,
			)
		);

		foreach ( $templates as $template ) {
			$type  = (string) get_post_meta( $template->ID, '_elementor_template_type', true );
			$title = '' !== $template->post_title ? $template->post_title : esc_html__( '(no title)', 'talindo-addons-for-elementor' );

			$options[ (string) $template->ID ] = esc_html( '' !== $type ? sprintf( '%1$s (%2$s)', $title, $type ) : $title );
		}

		return $options;
	}

	protected function register_controls(): void {
		$this->register_items_controls();
		$this->register_switcher_controls();
		$this->register_sync_controls();
		$this->register_style_controls();
	}

	/* ---------------------------------------------------------------------
	 * CONTENT TAB
	 * ------------------------------------------------------------------ */

	private function register_items_controls(): void {
		$this->start_controls_section(
			'section_items',
			array(
				'label' => esc_html__( 'States', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'label',
			array(
				'label'       => esc_html__( 'Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Option', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'        => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::ICONS,
				'skip_default' => true,
			)
		);

		$repeater->add_control(
			'badge',
			array(
				'label'       => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'e.g. Save 20%', 'talindo-addons-for-elementor' ),
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'slug',
			array(
				'label'       => esc_html__( 'URL Slug', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'auto (from label)', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Used by the deep-link option, e.g. #billing=yearly.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'content_type',
			array(
				'label'     => esc_html__( 'Content Type', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'editor',
				'options'   => array(
					'editor'   => esc_html__( 'Text Editor', 'talindo-addons-for-elementor' ),
					'template' => esc_html__( 'Saved Template', 'talindo-addons-for-elementor' ),
					'image'    => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				),
				'separator' => 'before',
			)
		);

		$repeater->add_control(
			'content',
			array(
				'label'     => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => esc_html__( 'Content for this state goes here.', 'talindo-addons-for-elementor' ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'content_type' => 'editor' ),
			)
		);

		$repeater->add_control(
			'template_id',
			array(
				'label'       => esc_html__( 'Template', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => $this->get_template_options(),
				'label_block' => true,
				'description' => sprintf(
					/* translators: %s: link to the Elementor templates library. */
					esc_html__( 'Pick any saved section, container or page. Manage them in %s.', 'talindo-addons-for-elementor' ),
					'<a href="' . esc_url( admin_url( 'edit.php?post_type=elementor_library&tabs_group=library' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Templates', 'talindo-addons-for-elementor' ) . '</a>'
				),
				'condition'   => array( 'content_type' => 'template' ),
			)
		);

		$repeater->add_control(
			'template_manual_id',
			array(
				'label'       => esc_html__( 'Or Template ID', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'description' => esc_html__( 'Optional. Overrides the list above, handy on sites with more than 100 templates.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'content_type' => 'template' ),
			)
		);

		$repeater->add_control(
			'image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'default'   => array( 'url' => \Elementor\Utils::get_placeholder_image_src() ),
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'content_type' => 'image' ),
			)
		);

		$repeater->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'image',
				'default'   => 'large',
				'condition' => array( 'content_type' => 'image' ),
			)
		);

		$this->add_control(
			'items',
			array(
				'label'       => esc_html__( 'States (2 to 4)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{ label }}',
				'description' => esc_html__( 'Only the first 4 states are used.', 'talindo-addons-for-elementor' ),
				'default'     => array(
					array(
						'label'        => esc_html__( 'Monthly', 'talindo-addons-for-elementor' ),
						'badge'        => '',
						'content_type' => 'editor',
						'content'      => '<h3>$29 <small>/ month</small></h3><p>Flexible billing. Cancel any time, no questions asked.</p><p><strong>Includes:</strong> every widget · priority support · 1 site license</p>',
					),
					array(
						'label'        => esc_html__( 'Yearly', 'talindo-addons-for-elementor' ),
						'badge'        => esc_html__( 'Save 20%', 'talindo-addons-for-elementor' ),
						'content_type' => 'editor',
						'content'      => '<h3>$23 <small>/ month</small></h3><p>Billed once a year at $276. Lock in your price and save 20%.</p><p><strong>Includes:</strong> every widget · priority support · 3 site licenses</p>',
					),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_switcher_controls(): void {
		$this->start_controls_section(
			'section_switcher',
			array(
				'label' => esc_html__( 'Switcher', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'switcher_style',
			array(
				'label'       => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'slider',
				'options'     => array(
					'toggle'    => esc_html__( 'Classic Toggle Switch (2 states)', 'talindo-addons-for-elementor' ),
					'pill'      => esc_html__( 'Pill Buttons', 'talindo-addons-for-elementor' ),
					'segmented' => esc_html__( 'Segmented Control', 'talindo-addons-for-elementor' ),
					'underline' => esc_html__( 'Underline Tabs', 'talindo-addons-for-elementor' ),
					'slider'    => esc_html__( 'Slider (sliding indicator)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'The toggle switch needs exactly 2 states; with 3 or 4 it falls back to pill buttons.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'default_active',
			array(
				'label'       => esc_html__( 'Default Active State', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => 4,
				'step'        => 1,
				'default'     => 1,
				'description' => esc_html__( 'Position of the state shown first (1 = first).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'show_panes',
			array(
				'label'        => esc_html__( 'Show Content Panes', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Turn off to use only the switch, e.g. a monthly / yearly toggle that drives other widgets through a Group ID.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'xtra_pane_transition',
			array(
				'label'     => esc_html__( 'Pane Transition', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'fade',
				'options'   => array(
					'fade'     => esc_html__( 'Fade', 'talindo-addons-for-elementor' ),
					'slide-up' => esc_html__( 'Slide Up', 'talindo-addons-for-elementor' ),
					'none'     => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_panes' => 'yes' ),
			)
		);

		$this->add_control(
			'xtra_pane_duration',
			array(
				'label'      => esc_html__( 'Transition Duration (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 100,
						'max'  => 1200,
						'step' => 50,
					),
				),
				'default'    => array(
					'size' => 350,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-cs' => '--xtra-cs-dur: {{SIZE}}ms;' ),
				'condition'  => array(
					'show_panes'           => 'yes',
					'xtra_pane_transition' => array( 'fade', 'slide-up' ),
				),
			)
		);

		$this->add_control(
			'equal_height',
			array(
				'label'        => esc_html__( 'Keep Equal Height', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'All panes share the height of the tallest one, so the page never jumps when switching.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'show_panes' => 'yes' ),
			)
		);

		$this->add_control(
			'nav_position',
			array(
				'label'     => esc_html__( 'Switcher Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'top',
				'options'   => array(
					'top'    => esc_html__( 'Above Content', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Below Content', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'show_panes' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'nav_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start' => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'default'   => 'center',
				'selectors' => array( '{{WRAPPER}} .xtra-cs__nav' => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'nav_direction',
			array(
				'label'       => esc_html__( 'Labels Direction', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::CHOOSE,
				'options'     => array(
					'row'    => array(
						'title' => esc_html__( 'Row', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-arrow-right',
					),
					'column' => array(
						'title' => esc_html__( 'Stacked', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-arrow-down',
					),
				),
				'default'     => 'row',
				'description' => esc_html__( 'Stack the labels vertically on narrow screens (set it on Tablet / Mobile).', 'talindo-addons-for-elementor' ),
				'selectors'   => array(
					'{{WRAPPER}} .xtra-cs__list' => 'flex-direction: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'fullwidth',
			array(
				'label'        => esc_html__( 'Full Width Switcher', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Stretch the switcher over the whole row with equal-width labels.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'aria_label',
			array(
				'label'       => esc_html__( 'Accessible Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Switch content', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Read by screen readers for the group of switch labels.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_sync_controls(): void {
		$this->start_controls_section(
			'section_sync',
			array(
				'label' => esc_html__( 'Sync, Links & Memory', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'group_id',
			array(
				'label'       => esc_html__( 'Group ID', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'billing',
				'description' => esc_html__( 'Switchers on the same page with the same Group ID change together. Every change fires the "xtra:content-switch" event on document with { group, index, slug }; dispatch the same event to control the switchers from your own code. A grouped state is also mirrored to the html attribute data-xtra-switch-{group} for CSS. Pricing Tables with the same Billing Switch Group follow this switcher automatically (first state = monthly price, other states = yearly price) - use "billing" as the Group ID.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'deeplink',
			array(
				'label'       => esc_html__( 'Deep Link', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'off',
				'options'     => array(
					'off'   => esc_html__( 'Off', 'talindo-addons-for-elementor' ),
					'hash'  => esc_html__( 'URL hash (#group=slug)', 'talindo-addons-for-elementor' ),
					'query' => esc_html__( 'URL query (?group=slug)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Share a link that opens a specific state. The Group ID (or "switch") is used as the parameter name.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'remember',
			array(
				'label'        => esc_html__( 'Remember Choice', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Keeps the visitor\'s choice for the rest of the browser session (sessionStorage).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * STYLE TAB
	 * ------------------------------------------------------------------ */

	private function register_style_controls(): void {
		$root = '{{WRAPPER}} .xtra-cs';

		/* ---- Switcher bar ---- */
		$list = $root . ' .xtra-cs__list';

		$this->start_controls_section(
			'section_style_bar',
			array(
				'label' => esc_html__( 'Switcher Bar', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'bar_gap',
			array(
				'label'      => esc_html__( 'Gap Between Labels', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( $list => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'bar_bg',
				'types'     => array( 'classic', 'gradient' ),
				'exclude'   => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector'  => $list,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'bar_border',
				'selector' => $list,
			)
		);

		$this->add_responsive_control(
			'bar_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( $list => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'bar_shadow',
				'selector' => $list,
			)
		);

		$this->add_responsive_control(
			'bar_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $list => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			'bar_spacing',
			array(
				'label'      => esc_html__( 'Space to Content', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 120,
					),
				),
				'selectors'  => array( $root . ' .xtra-cs__nav' => 'margin-block-end: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		/* ---- Labels ---- */
		$tab = $root . ' .xtra-cs__tab';

		$this->start_controls_section(
			'section_style_labels',
			array(
				'label' => esc_html__( 'Labels', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'label_typography',
				'selector' => $tab,
			)
		);

		$this->start_controls_tabs( 'label_tabs' );

		$states = array(
			'normal' => array(
				'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
				'sel'   => $tab,
			),
			'hover'  => array(
				'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
				'sel'   => $tab . ':hover',
			),
			'active' => array(
				'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ),
				'sel'   => $tab . '.is-active',
			),
		);

		foreach ( $states as $state => $cfg ) {
			$this->start_controls_tab(
				'label_tab_' . $state,
				array( 'label' => $cfg['label'] )
			);

			$this->add_control(
				'label_color_' . $state,
				array(
					'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $cfg['sel'] => 'color: {{VALUE}};' ),
				)
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'label_bg_' . $state,
					'types'    => array( 'classic', 'gradient' ),
					'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
					'selector' => $cfg['sel'],
				)
			);

			if ( 'normal' !== $state ) {
				$this->add_control(
					'label_border_color_' . $state,
					array(
						'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
						'type'      => Controls_Manager::COLOR,
						'selectors' => array( $cfg['sel'] => 'border-color: {{VALUE}};' ),
					)
				);

				$this->add_group_control(
					Group_Control_Box_Shadow::get_type(),
					array(
						'name'     => 'label_shadow_' . $state,
						'selector' => $cfg['sel'],
					)
				);
			}

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'label_border',
				'selector'  => $tab,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'label_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( $tab => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_responsive_control(
			'label_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $tab => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			'label_min_width',
			array(
				'label'      => esc_html__( 'Min Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 400,
					),
				),
				'selectors'  => array( $tab => 'min-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'label_focus_color',
			array(
				'label'     => esc_html__( 'Keyboard Focus Ring', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $root => '--xtra-cs-focus: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'label_transition',
			array(
				'label'      => esc_html__( 'Transition (s)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 's' ),
				'range'      => array(
					's' => array(
						'min'  => 0,
						'max'  => 1,
						'step' => 0.05,
					),
				),
				'default'    => array(
					'size' => 0.25,
					'unit' => 's',
				),
				'selectors'  => array( $tab => 'transition-duration: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		/* ---- Toggle switch ---- */
		$track = $root . ' .xtra-cs__track';
		$knob  = $root . ' .xtra-cs__knob';

		$this->start_controls_section(
			'section_style_toggle',
			array(
				'label'     => esc_html__( 'Toggle Switch', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'switcher_style' => 'toggle' ),
			)
		);

		$this->add_responsive_control(
			'track_width',
			array(
				'label'      => esc_html__( 'Track Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 160,
					),
				),
				'selectors'  => array( $root => '--xtra-cs-track-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'track_height',
			array(
				'label'      => esc_html__( 'Track Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 80,
					),
				),
				'selectors'  => array( $root => '--xtra-cs-track-h: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'knob_gap',
			array(
				'label'      => esc_html__( 'Knob Inset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 16,
					),
				),
				'selectors'  => array( $root => '--xtra-cs-knob-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'track_heading',
			array(
				'label'     => esc_html__( 'Track', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'track_tabs' );

		$track_states = array(
			'normal' => array(
				'label' => esc_html__( 'First State', 'talindo-addons-for-elementor' ),
				'sel'   => $track,
			),
			'hover'  => array(
				'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
				'sel'   => $track . ':hover',
			),
			'active' => array(
				'label' => esc_html__( 'Second State', 'talindo-addons-for-elementor' ),
				'sel'   => $root . '[data-active="1"] .xtra-cs__track',
			),
		);

		foreach ( $track_states as $state => $cfg ) {
			$this->start_controls_tab(
				'track_tab_' . $state,
				array( 'label' => $cfg['label'] )
			);

			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => 'track_bg_' . $state,
					'types'    => array( 'classic', 'gradient' ),
					'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
					'selector' => $cfg['sel'],
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'track_border',
				'selector'  => $track,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'track_shadow',
				'selector' => $track,
			)
		);

		$this->add_control(
			'knob_heading',
			array(
				'label'     => esc_html__( 'Knob', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->start_controls_tabs( 'knob_tabs' );

		$knob_states = array(
			'normal' => array(
				'label' => esc_html__( 'First State', 'talindo-addons-for-elementor' ),
				'sel'   => $knob,
			),
			'active' => array(
				'label' => esc_html__( 'Second State', 'talindo-addons-for-elementor' ),
				'sel'   => $root . '[data-active="1"] .xtra-cs__knob',
			),
		);

		foreach ( $knob_states as $state => $cfg ) {
			$this->start_controls_tab(
				'knob_tab_' . $state,
				array( 'label' => $cfg['label'] )
			);

			$this->add_control(
				'knob_color_' . $state,
				array(
					'label'     => esc_html__( 'Knob Color', 'talindo-addons-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $cfg['sel'] => 'background-color: {{VALUE}};' ),
				)
			);

			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'      => 'knob_shadow',
				'selector'  => $knob,
				'separator' => 'before',
			)
		);

		$this->end_controls_section();

		/* ---- Sliding indicator ---- */
		$indicator = $root . ' .xtra-cs__indicator';

		$this->start_controls_section(
			'section_style_indicator',
			array(
				'label'     => esc_html__( 'Sliding Indicator', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'switcher_style' => array( 'slider', 'underline' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'indicator_bg',
				'types'    => array( 'classic', 'gradient' ),
				'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Elementor group-control argument, not a query.
				'selector' => $indicator,
			)
		);

		$this->add_responsive_control(
			'indicator_thickness',
			array(
				'label'      => esc_html__( 'Thickness', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 1,
						'max' => 12,
					),
				),
				'selectors'  => array( $root => '--xtra-cs-underline: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'switcher_style' => 'underline' ),
			)
		);

		$this->add_responsive_control(
			'indicator_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $indicator => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'indicator_shadow',
				'selector' => $indicator,
			)
		);

		$this->add_control(
			'indicator_speed',
			array(
				'label'      => esc_html__( 'Slide Duration (s)', 'talindo-addons-for-elementor' ),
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
				'selectors'  => array( $indicator => 'transition-duration: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();

		/* ---- Icons ---- */
		$icon = $root . ' .xtra-cs__icon';

		$this->start_controls_section(
			'section_style_icon',
			array(
				'label' => esc_html__( 'Icons', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 60,
					),
				),
				'selectors'  => array(
					$icon          => 'font-size: {{SIZE}}{{UNIT}};',
					$icon . ' svg' => 'width: 1em; height: 1em;',
				),
			)
		);

		$this->add_responsive_control(
			'icon_gap',
			array(
				'label'      => esc_html__( 'Spacing', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array( $tab => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'icon_tabs' );

		$this->start_controls_tab(
			'icon_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_normal',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $icon => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'icon_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'icon_color_active',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $tab . '.is-active .xtra-cs__icon' => 'color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->end_controls_section();

		/* ---- Badge ---- */
		$badge = $root . ' .xtra-cs__badge';

		$this->start_controls_section(
			'section_style_badge',
			array(
				'label' => esc_html__( 'Badge', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => $badge,
			)
		);

		$this->start_controls_tabs( 'badge_tabs' );

		$this->start_controls_tab(
			'badge_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'badge_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $badge => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'badge_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $badge => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'badge_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			'badge_color_active',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $tab . '.is-active .xtra-cs__badge' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'badge_bg_active',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $tab . '.is-active .xtra-cs__badge' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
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
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $badge => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_responsive_control(
			'badge_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $badge => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			'badge_margin',
			array(
				'label'      => esc_html__( 'Margin', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( $badge => $this->box( 'margin' ) ),
			)
		);

		$this->end_controls_section();

		/* ---- Content panes ---- */
		$panes = $root . ' .xtra-cs__panels';

		$this->start_controls_section(
			'section_style_panes',
			array(
				'label'     => esc_html__( 'Content Panes', 'talindo-addons-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_panes' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'pane_align',
			array(
				'label'     => esc_html__( 'Text Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array( $panes => 'text-align: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'pane_typography',
				'selector' => $panes,
			)
		);

		$this->add_control(
			'pane_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $panes => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'pane_heading_color',
			array(
				'label'     => esc_html__( 'Heading Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $panes . ' :is(h1, h2, h3, h4, h5, h6)' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'pane_link_color',
			array(
				'label'     => esc_html__( 'Link Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $panes . ' a:not(.elementor-button)' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'pane_bg',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => $panes,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'pane_border',
				'selector' => $panes,
			)
		);

		$this->add_responsive_control(
			'pane_radius',
			array(
				'label'      => esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( $panes => $this->box( 'border-radius' ) ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'pane_shadow',
				'selector' => $panes,
			)
		);

		$this->add_responsive_control(
			'pane_padding',
			array(
				'label'      => esc_html__( 'Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( $panes => $this->box( 'padding' ) ),
			)
		);

		$this->add_responsive_control(
			'pane_min_height',
			array(
				'label'      => esc_html__( 'Min Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 900,
					),
				),
				'selectors'  => array( $panes => 'min-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'pane_image_radius',
			array(
				'label'      => esc_html__( 'Image Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $panes . ' .xtra-cs__image img' => $this->box( 'border-radius' ) ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	/* ---------------------------------------------------------------------
	 * RENDER
	 * ------------------------------------------------------------------ */

	protected function render(): void {
		$s = $this->get_settings_for_display();

		$items = isset( $s['items'] ) && is_array( $s['items'] ) ? array_slice( array_values( $s['items'] ), 0, 4 ) : array();
		if ( empty( $items ) ) {
			return;
		}

		$count = count( $items );
		$style = isset( $s['switcher_style'] ) && in_array( $s['switcher_style'], array( 'toggle', 'pill', 'segmented', 'underline', 'slider' ), true ) ? $s['switcher_style'] : 'slider';
		if ( 'toggle' === $style && 2 !== $count ) {
			$style = 'pill';
		}

		$has_panes  = isset( $s['show_panes'] ) && 'yes' === $s['show_panes'];
		$transition = isset( $s['xtra_pane_transition'] ) && in_array( $s['xtra_pane_transition'], array( 'fade', 'slide-up', 'none' ), true ) ? $s['xtra_pane_transition'] : 'fade';
		$equal      = $has_panes && ! empty( $s['equal_height'] ) && 'yes' === $s['equal_height'];
		$deeplink   = isset( $s['deeplink'] ) && in_array( $s['deeplink'], array( 'hash', 'query' ), true ) ? $s['deeplink'] : 'off';
		$remember   = ! empty( $s['remember'] ) && 'yes' === $s['remember'];
		$group      = isset( $s['group_id'] ) ? sanitize_key( (string) $s['group_id'] ) : '';
		$nav_bottom = $has_panes && isset( $s['nav_position'] ) && 'bottom' === $s['nav_position'];
		$fluid      = ! empty( $s['fullwidth'] ) && 'yes' === $s['fullwidth'];
		$active     = isset( $s['default_active'] ) ? max( 1, min( $count, absint( $s['default_active'] ) ) ) - 1 : 0;
		$duration   = isset( $s['xtra_pane_duration']['size'] ) ? max( 0, min( 3000, absint( $s['xtra_pane_duration']['size'] ) ) ) : 350;
		$aria_label = isset( $s['aria_label'] ) && '' !== trim( (string) $s['aria_label'] ) ? (string) $s['aria_label'] : esc_html__( 'Switch content', 'talindo-addons-for-elementor' );

		// Unique, stable-per-request ids for the tab <-> panel wiring.
		$uid = wp_unique_id( 'xtra-cs-' );

		// URL slugs (unique) for deep links.
		$slugs = array();
		foreach ( $items as $i => $item ) {
			$raw  = isset( $item['slug'] ) && '' !== trim( (string) $item['slug'] ) ? (string) $item['slug'] : ( isset( $item['label'] ) ? (string) $item['label'] : '' );
			$slug = sanitize_title( $raw );
			if ( '' === $slug || in_array( $slug, $slugs, true ) ) {
				$slug = 'state-' . ( $i + 1 );
			}
			$slugs[ $i ] = $slug;
		}

		$classes = array(
			'xtra-cs',
			'xtra-cs--style-' . $style,
			'xtra-cs--transition-' . $transition,
		);
		if ( $fluid ) {
			$classes[] = 'xtra-cs--fluid';
		}
		if ( $nav_bottom ) {
			$classes[] = 'xtra-cs--nav-bottom';
		}
		if ( $equal ) {
			$classes[] = 'xtra-cs--equal';
		}
		if ( ! $has_panes ) {
			$classes[] = 'xtra-cs--no-panes';
		}

		$this->add_render_attribute(
			'root',
			array(
				'class'         => $classes,
				'data-style'    => $style,
				'data-active'   => (string) $active,
				'data-default'  => (string) $active,
				'data-group'    => $group,
				'data-key'      => '' !== $group ? $group : 'switch',
				'data-deeplink' => $deeplink,
				'data-remember' => $remember ? 'yes' : 'no',
				'data-dur'      => (string) ( 'none' === $transition ? 0 : $duration ),
				'data-equal'    => $equal ? 'yes' : 'no',
				'data-panes'    => $has_panes ? 'yes' : 'no',
				'data-uid'      => $uid,
			)
		);

		$this->add_render_attribute(
			'list',
			array(
				'class'      => 'xtra-cs__list',
				'role'       => $has_panes ? 'tablist' : 'group',
				'aria-label' => $aria_label,
			)
		);
		?>
		<div <?php $this->print_render_attribute_string( 'root' ); ?>>
			<div class="xtra-cs__nav">
				<div <?php $this->print_render_attribute_string( 'list' ); ?>>
					<?php if ( in_array( $style, array( 'slider', 'underline' ), true ) ) : ?>
						<span class="xtra-cs__indicator" aria-hidden="true"></span>
					<?php endif; ?>
					<?php
					foreach ( $items as $i => $item ) :
						if ( 'toggle' === $style && 1 === $i ) :
							?>
							<span class="xtra-cs__track" aria-hidden="true"><span class="xtra-cs__knob"></span></span>
							<?php
						endif;
						$this->render_tab( $item, $i, $i === $active, $has_panes, $uid, $slugs[ $i ] );
					endforeach;
					?>
				</div>
			</div>
			<?php if ( $has_panes ) : ?>
				<div class="xtra-cs__panels">
					<?php
					foreach ( $items as $i => $item ) {
						$this->render_panel( $item, $i, $i === $active, $equal, $uid );
					}
					?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render one switch label.
	 *
	 * @param array<string,mixed> $item      Repeater item.
	 * @param int                 $i         Index.
	 * @param bool                $is_active Whether it starts active.
	 * @param bool                $has_panes Whether panes exist (tab semantics) or not (toggle buttons).
	 * @param string              $uid       Instance uid.
	 * @param string              $slug      Deep-link slug.
	 */
	private function render_tab( array $item, int $i, bool $is_active, bool $has_panes, string $uid, string $slug ): void {
		$key   = 'tab_' . $i;
		$attrs = array(
			'type'       => 'button',
			'class'      => array( 'xtra-cs__tab', 'xtra-focusable' ),
			'data-index' => (string) $i,
			'data-slug'  => $slug,
		);
		if ( $has_panes ) {
			$attrs['role']          = 'tab';
			$attrs['id']            = $uid . '-tab-' . $i;
			$attrs['aria-selected'] = $is_active ? 'true' : 'false';
			$attrs['aria-controls'] = $uid . '-panel-' . $i;
			$attrs['tabindex']      = $is_active ? '0' : '-1';
		} else {
			$attrs['aria-pressed'] = $is_active ? 'true' : 'false';
		}
		if ( $is_active ) {
			$attrs['class'][] = 'is-active';
		}
		$this->add_render_attribute( $key, $attrs );

		$label = isset( $item['label'] ) ? (string) $item['label'] : '';
		$badge = isset( $item['badge'] ) ? trim( (string) $item['badge'] ) : '';
		$icon  = isset( $item['icon'] ) && is_array( $item['icon'] ) && ! empty( $item['icon']['value'] ) ? $item['icon'] : null;
		?>
		<button <?php $this->print_render_attribute_string( $key ); ?>>
			<?php if ( $icon ) : ?>
				<span class="xtra-cs__icon"><?php Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) ); ?></span>
			<?php endif; ?>
			<span class="xtra-cs__label"><?php echo esc_html( $label ); ?></span>
			<?php if ( '' !== $badge ) : ?>
				<span class="xtra-cs__badge"><?php echo esc_html( $badge ); ?></span>
			<?php endif; ?>
		</button>
		<?php
	}

	/**
	 * Render one content pane.
	 *
	 * @param array<string,mixed> $item      Repeater item.
	 * @param int                 $i         Index.
	 * @param bool                $is_active Whether it starts active.
	 * @param bool                $equal     Equal-height mode (inactive panes stay in flow, hidden by CSS).
	 * @param string              $uid       Instance uid.
	 */
	private function render_panel( array $item, int $i, bool $is_active, bool $equal, string $uid ): void {
		$key   = 'panel_' . $i;
		$attrs = array(
			'class'           => array( 'xtra-cs__panel' ),
			'role'            => 'tabpanel',
			'id'              => $uid . '-panel-' . $i,
			'aria-labelledby' => $uid . '-tab-' . $i,
		);
		if ( $is_active ) {
			$attrs['class'][] = 'is-active';
		} elseif ( ! $equal ) {
			$attrs['hidden'] = 'hidden';
		}
		$this->add_render_attribute( $key, $attrs );

		$type = isset( $item['content_type'] ) && in_array( $item['content_type'], array( 'editor', 'template', 'image' ), true ) ? $item['content_type'] : 'editor';
		?>
		<div <?php $this->print_render_attribute_string( $key ); ?>>
			<div class="xtra-cs__content">
				<?php
				if ( 'template' === $type ) {
					$template_id = ! empty( $item['template_manual_id'] ) ? absint( $item['template_manual_id'] ) : ( isset( $item['template_id'] ) ? absint( $item['template_id'] ) : 0 );
					$this->render_template_content( $template_id );
				} elseif ( 'image' === $type ) {
					if ( ! empty( $item['image']['url'] ) ) {
						?>
						<div class="xtra-cs__image">
							<?php echo Group_Control_Image_Size::get_attachment_image_html( $item, 'image', 'image' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
						<?php
					}
				} elseif ( isset( $item['content'] ) && '' !== $item['content'] ) {
					echo wp_kses_post( $this->parse_text_editor( $item['content'] ) );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Output a saved Elementor template with recursion and missing-template guards.
	 *
	 * @param int $template_id Template (elementor_library) post id.
	 */
	private function render_template_content( int $template_id ): void {
		static $stack = array();

		$in_editor = isset( \Elementor\Plugin::$instance->editor ) && \Elementor\Plugin::$instance->editor->is_edit_mode();

		if ( $template_id <= 0 ) {
			if ( $in_editor ) {
				echo '<p class="xtra-cs__notice">' . esc_html__( 'Select a saved template for this state.', 'talindo-addons-for-elementor' ) . '</p>';
			}
			return;
		}

		// Never render the page/template we are already inside of (self-recursion), nor a template twice in one chain.
		if ( get_the_ID() === $template_id || in_array( $template_id, $stack, true ) ) {
			if ( $in_editor ) {
				echo '<p class="xtra-cs__notice">' . esc_html__( 'A template cannot contain itself.', 'talindo-addons-for-elementor' ) . '</p>';
			}
			return;
		}

		// Only published, unprotected Elementor library templates: whoever views the page may see them.
		$post = get_post( $template_id );
		if ( ! $post || 'elementor_library' !== $post->post_type || 'publish' !== $post->post_status || '' !== (string) $post->post_password ) {
			if ( $in_editor ) {
				echo '<p class="xtra-cs__notice">' . esc_html__( 'The selected template was not found or is not published.', 'talindo-addons-for-elementor' ) . '</p>';
			}
			return;
		}

		$stack[] = $template_id;
		// Elementor builds the markup and enqueues its CSS; with_css inlines it inside the editor preview.
		$html = \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $template_id, $in_editor );
		array_pop( $stack );

		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- trusted markup generated and escaped by Elementor.
	}
}
