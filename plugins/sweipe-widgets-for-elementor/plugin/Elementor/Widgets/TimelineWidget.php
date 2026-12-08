<?php
/**
 * Timeline / Stepper Widget (gap plan B3).
 *
 * The order-tracking strip, the care pathway, the routine, the checkpoint
 * ladder. Four briefs, one object: a sequence of steps, each in one of three
 * states, laid out along a rail.
 *
 * WHY THIS IS NOT A NEW LAYOUT ON `sweipe-progress-tracker` (the gap plan left
 * the question open, and the answer is in that widget's shape):
 *
 *   - its step vocabulary is `completed|current|upcoming` and every one of those
 *     three values is hand-written into its stylesheet's selectors, so `locked`
 *     — a state with its own affordance, a padlock, not a paler `upcoming` —
 *     could not be added without either renaming stored data on live sites or
 *     carrying two vocabularies;
 *   - its repeater carries label/description/icon/status and nothing else: no
 *     media, and no child rows. Both are markup, not style;
 *   - its connectors are SIBLING elements between steps, so there is no rail
 *     element to make sticky, which the Medical pathway needs;
 *   - node shape is an accident of a border-radius slider rather than a choice,
 *     and the check glyph is welded to the `completed` status instead of being
 *     a node style.
 *
 * So `sweipe-progress-tracker` stays exactly what it is — a three-state status
 * strip — and this is the richer object beside it. Recorded in the ledger.
 *
 * Like every widget in this program it states no colour of its own where the
 * theme owns one: the meta chip is the theme's `.sweipe-chip`, and every style
 * control writes a `--sweipe-timeline-*` token that `timeline.css` READS with a
 * `var()` fallback (#216b — a token declared at `:root` freezes at `:root`).
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Image_Size;
use Elementor\Icons_Manager;
use Elementor\Repeater;

/**
 * Class TimelineWidget
 */
class TimelineWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-timeline';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Timeline / Stepper', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-time-line';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'timeline', 'stepper', 'steps', 'pathway', 'routine', 'checkpoint', 'tracking', 'ladder' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_steps_controls();
		$this->register_layout_controls();
		$this->register_node_style_controls();
		$this->register_panel_style_controls();
	}

	/**
	 * The steps themselves.
	 *
	 * @return void
	 */
	private function register_steps_controls(): void {
		$this->start_controls_section(
			'section_steps',
			array(
				'label' => esc_html__( 'Steps', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'title',
			array(
				'label'   => esc_html__( 'Title', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Step', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'state',
			array(
				'label'       => esc_html__( 'State', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'upcoming',
				'options'     => array(
					'step'     => esc_html__( 'Step (no progress claim)', 'sweipe-widgets-for-elementor' ),
					'done'     => esc_html__( 'Done', 'sweipe-widgets-for-elementor' ),
					'current'  => esc_html__( 'Current', 'sweipe-widgets-for-elementor' ),
					'upcoming' => esc_html__( 'Upcoming', 'sweipe-widgets-for-elementor' ),
					'locked'   => esc_html__( 'Locked', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'The other four states describe ONE reader\'s progress through the list. "Step" describes the process itself — every node filled, nothing claimed as reached — which is what a "how it works" explainer needs. Locked draws a padlock and is announced as unavailable; it is not just a paler "upcoming".', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'meta',
			array(
				'label'       => esc_html__( 'Meta chip', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'A short label beside the title — AM / PM, a duration, a time. Rendered as the theme chip.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'text',
			array(
				'label' => esc_html__( 'Text', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::TEXTAREA,
				'rows'  => 3,
			)
		);

		$repeater->add_control(
			'rows',
			array(
				'label'       => esc_html__( 'Sub-rows', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 4,
				'description' => esc_html__( 'One per line, optionally "Label | Meta". The lesson rows under a module. They follow the step\'s own state, so a locked step\'s rows carry the padlock.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'image',
			array(
				'label' => esc_html__( 'Media', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::MEDIA,
			)
		);

		$repeater->add_control(
			'icon',
			array(
				'label'       => esc_html__( 'Node icon', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'description' => esc_html__( 'Overrides the numeral for this one step.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'       => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::URL,
				'description' => esc_html__( 'A locked step never links, whatever is entered here.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'accent',
			array(
				'label'       => esc_html__( 'Accent colour', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'description' => esc_html__( 'Paints this one node. Left empty it follows its state.', 'sweipe-widgets-for-elementor' ),
			)
		);

		// A-R3: the steps can be an order's kitchen progress (Restaurant\OrderStatuses) — the
		// order the page is about (thank-you, view-order, ?order=…), the widget's own frame.
		$this->add_control(
			'source',
			array(
				'label'   => esc_html__( 'Source', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'manual',
				'options' => array(
					'manual'       => esc_html__( 'Manual', 'sweipe-widgets-for-elementor' ),
					'order-status' => esc_html__( 'Order status (restaurant)', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'steps',
			array(
				'label'       => esc_html__( 'Steps', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'source' => 'manual' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array(
						'title' => esc_html__( 'Order placed', 'sweipe-widgets-for-elementor' ),
						'state' => 'done',
					),
					array(
						'title' => esc_html__( 'In the kitchen', 'sweipe-widgets-for-elementor' ),
						'state' => 'done',
					),
					array(
						'title' => esc_html__( 'On its way', 'sweipe-widgets-for-elementor' ),
						'state' => 'current',
					),
					array(
						'title' => esc_html__( 'Delivered', 'sweipe-widgets-for-elementor' ),
						'state' => 'upcoming',
					),
				),
			)
		);

		$this->add_group_control(
			Group_Control_Image_Size::get_type(),
			array(
				'name'      => 'media',
				'default'   => 'medium_large',
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Layout section.
	 *
	 * @return void
	 */
	/**
	 * Scripts. Only the following index needs one, and it costs nothing when off.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'       => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'vertical',
				'options'     => array(
					'vertical'   => esc_html__( 'Vertical — rail beside each step', 'sweipe-widgets-for-elementor' ),
					'horizontal' => esc_html__( 'Horizontal — nodes on one line', 'sweipe-widgets-for-elementor' ),
					'rail'       => esc_html__( 'Index rail — nodes in their own column', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'The index rail lists the steps in a column of its own, which can be pinned while the panels scroll past it.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'sticky',
			array(
				'label'        => esc_html__( 'Pin the index while scrolling', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'layout' => 'rail' ),
			)
		);

		/*
		 * #544. A pinned index that never says where you are is a picture of an index.
		 * The marking is the widget's job and not the demo's: the attribute it writes
		 * (`aria-current="step"`) is one `wp_kses_post()` strips, so no spec can put it
		 * there and none can move it as the reader scrolls.
		 */
		$this->add_control(
			'follow',
			array(
				'label'        => esc_html__( 'Follow the reader', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'The index marks the step whose panel is on screen, and each index entry scrolls to its step.', 'sweipe-widgets-for-elementor' ),
				'condition'    => array( 'layout' => 'rail' ),
			)
		);

		$this->add_responsive_control(
			'sticky_top',
			array(
				'label'      => esc_html__( 'Pin offset', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 240,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="timeline"]' => '--sweipe-timeline-sticky-top: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array(
					'layout' => 'rail',
					'sticky' => 'yes',
				),
			)
		);

		$this->add_control(
			'node_shape',
			array(
				'label'   => esc_html__( 'Node shape', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'circle',
				'options' => array(
					'circle' => esc_html__( 'Circle', 'sweipe-widgets-for-elementor' ),
					'square' => esc_html__( 'Square', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'node_content',
			array(
				'label'       => esc_html__( 'Inside the node', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'number-check',
				'options'     => array(
					'number-check' => esc_html__( 'Numeral, check when done', 'sweipe-widgets-for-elementor' ),
					'number'       => esc_html__( 'Numeral always', 'sweipe-widgets-for-elementor' ),
					'icon'         => esc_html__( 'The step\'s icon', 'sweipe-widgets-for-elementor' ),
					'none'         => esc_html__( 'Nothing — a plain node', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Shape and content are separate choices: a numbered square and a checked circle are both spelled here. A locked step always shows the padlock instead.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'connector',
			array(
				'label'        => esc_html__( 'Rail between the nodes', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'media_ratio',
			array(
				'label'     => esc_html__( 'Media ratio', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Its own', 'sweipe-widgets-for-elementor' ),
					'1 / 1'  => '1:1',
					'4 / 5'  => '4:5',
					'3 / 2'  => '3:2',
					'16 / 9' => '16:9',
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="timeline"]' => '--sweipe-timeline-media-ratio: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'media_side',
			array(
				'label'        => esc_html__( 'Media beside the text', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The routine treatment: media left, copy right. Below 768 it stacks either way.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'pulse',
			array(
				'label'        => esc_html__( 'Pulse the current node', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Ignored for visitors who ask for reduced motion.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Node + rail style.
	 *
	 * @return void
	 */
	private function register_node_style_controls(): void {
		$this->start_controls_section(
			'section_node_style',
			array(
				'label' => esc_html__( 'Nodes & rail', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$selector = '{{WRAPPER}} [data-sweipe-widget="timeline"]';

		$this->add_responsive_control(
			'node_size',
			array(
				'label'      => esc_html__( 'Node size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 96,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-node-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'node_font_size',
			array(
				'label'      => esc_html__( 'Numeral size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-node-font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'node_radius',
			array(
				'label'      => esc_html__( 'Node radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-node-radius: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'node_shape' => 'square' ),
			)
		);

		/*
		 * FM-8 #381 (CR-food-14). The step's meta renders as the theme's chip object —
		 * `sweipe-chip sweipe-chip--tonal sweipe-chip--xs` — which is right, and this file
		 * then registered `node_radius` and `panel_radius` for its own parts and NOTHING
		 * over the chip. So the eight chips inside a demo whose radius fingerprint is
		 * "999 pills" sat at `chip.css`'s 8px default, in the one component the brief
		 * names as a signature, and the only reachable fix was a token declaration in the
		 * demo's own CSS.
		 *
		 * The three controls write the SAME `--sweipe-chip-*` tokens the Chips widget's
		 * controls write, ON the chip (which is where a size modifier declares them —
		 * #380's lesson, applied at the point of writing rather than after the fact).
		 * Every one is emitted only when set, so an unstated timeline is unchanged.
		 */
		$this->add_responsive_control(
			'meta_chip_radius',
			array(
				'label'      => esc_html__( 'Meta chip radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 999,
					),
				),
				'selectors'  => array( $selector . ' .sweipe-timeline__meta' => '--sweipe-chip-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'meta_chip_bg',
			array(
				'label'     => esc_html__( 'Meta chip fill', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector . ' .sweipe-timeline__meta' => '--sweipe-chip-tonal-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'meta_chip_color',
			array(
				'label'     => esc_html__( 'Meta chip text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector . ' .sweipe-timeline__meta' => '--sweipe-chip-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'rail_width',
			array(
				'label'      => esc_html__( 'Rail width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 12,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-rail-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'rail_style',
			array(
				'label'     => esc_html__( 'Rail style', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Solid', 'sweipe-widgets-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'sweipe-widgets-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'sweipe-widgets-for-elementor' ),
				),
				'selectors' => array( $selector => '--sweipe-timeline-rail-style: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'rail_color',
			array(
				'label'     => esc_html__( 'Rail colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-timeline-rail-color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap between steps', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 120,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		foreach (
			array(
				'step'     => esc_html__( 'Step', 'sweipe-widgets-for-elementor' ),
				'done'     => esc_html__( 'Done', 'sweipe-widgets-for-elementor' ),
				'current'  => esc_html__( 'Current', 'sweipe-widgets-for-elementor' ),
				'upcoming' => esc_html__( 'Upcoming', 'sweipe-widgets-for-elementor' ),
				'locked'   => esc_html__( 'Locked', 'sweipe-widgets-for-elementor' ),
			) as $state => $label ) {
			$this->add_heading( 'heading_' . $state, $label );

			$this->add_control(
				$state . '_node_bg',
				array(
					'label'     => esc_html__( 'Node fill', 'sweipe-widgets-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => '--sweipe-timeline-' . $state . '-bg: {{VALUE}};' ),
				)
			);

			$this->add_control(
				$state . '_node_color',
				array(
					'label'     => esc_html__( 'Node ink', 'sweipe-widgets-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => '--sweipe-timeline-' . $state . '-color: {{VALUE}};' ),
				)
			);

			$this->add_control(
				$state . '_node_border',
				array(
					'label'     => esc_html__( 'Node outline', 'sweipe-widgets-for-elementor' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => '--sweipe-timeline-' . $state . '-border: {{VALUE}};' ),
				)
			);
		}

		$this->add_responsive_control(
			'node_border_width',
			array(
				'label'      => esc_html__( 'Node outline width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-node-border-width: {{SIZE}}{{UNIT}};' ),
				'separator'  => 'before',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Panel + typography style.
	 *
	 * @return void
	 */
	private function register_panel_style_controls(): void {
		$this->start_controls_section(
			'section_panel_style',
			array(
				'label' => esc_html__( 'Step panel', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$selector = '{{WRAPPER}} [data-sweipe-widget="timeline"]';

		$this->add_control(
			'panel_bg',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-timeline-panel-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'panel_border_color',
			array(
				'label'     => esc_html__( 'Border colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-timeline-panel-border: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_border_width',
			array(
				'label'      => esc_html__( 'Border width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 6,
					),
				),
				'selectors'  => array( $selector => '--sweipe-timeline-panel-border-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_radius',
			array(
				'label'      => esc_html__( 'Radius', 'sweipe-widgets-for-elementor' ),
				/* #412 (CR-travel-4). This was a SLIDER: one number, four corners. The token it
				 * writes is a whole `border-radius`, so an asymmetric radius is perfectly
				 * expressible in CSS and was not expressible through the control — and the one
				 * demo whose entire fingerprint IS asymmetric (Bottom Sheet, 28 top / 0 bottom)
				 * could not state its own radius and wrote a spec CSS block instead.
				 * `PostsWidget::card_border_radius` has been a DIMENSIONS control for rounds. */
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( $selector => '--sweipe-timeline-panel-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'panel_padding',
			array(
				'label'      => esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					$selector => '--sweipe-timeline-panel-padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => esc_html__( 'Title colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-timeline-title-color: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label'     => esc_html__( 'Text colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-timeline-text-color: {{VALUE}};' ),
			)
		);

		$this->add_typography_section( 'title_text', esc_html__( 'Title typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="timeline"] .sweipe-timeline__title' );
		$this->add_typography_section( 'body_text', esc_html__( 'Text typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="timeline"] .sweipe-timeline__text' );

		$this->end_controls_section();
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$steps    = is_array( $settings['steps'] ?? null ) ? $settings['steps'] : array();

		if ( 'order-status' === ( $settings['source'] ?? 'manual' ) ) {
			$steps = $this->order_steps();
		}

		if ( empty( $steps ) ) {
			return;
		}

		$layout  = (string) ( $settings['layout'] ?? 'vertical' );
		$is_rail = 'rail' === $layout;

		$classes = array(
			'sweipe-timeline',
			'sweipe-timeline--node-' . ( 'square' === ( $settings['node_shape'] ?? 'circle' ) ? 'square' : 'circle' ),
		);

		if ( 'yes' === ( $settings['connector'] ?? 'yes' ) ) {
			$classes[] = 'sweipe-timeline--railed';
		}

		if ( $is_rail && 'yes' === ( $settings['sticky'] ?? 'yes' ) ) {
			$classes[] = 'sweipe-timeline--sticky';
		}

		if ( 'yes' === ( $settings['media_side'] ?? '' ) ) {
			$classes[] = 'sweipe-timeline--media-side';
		}

		if ( 'yes' === ( $settings['pulse'] ?? '' ) ) {
			$classes[] = 'sweipe-timeline--pulse';
		}

		// #544: the id every index entry points at, and every step answers to.
		$uid    = 'sweipe-timeline-' . $this->get_id();
		$follow = $is_rail && 'yes' === ( $settings['follow'] ?? 'yes' );

		printf(
			'<div data-sweipe-widget="timeline" data-layout="%s" id="%s"%s class="%s">',
			esc_attr( $layout ),
			esc_attr( $uid ),
			$follow ? ' data-timeline-follow' : '',
			esc_attr( implode( ' ', $classes ) )
		);

		if ( $is_rail ) {
			$this->render_index( $steps, $settings, $uid );
		}

		echo '<ol class="sweipe-timeline__steps">';

		$index = 0;

		foreach ( $steps as $step ) {
			++$index;
			$this->render_step( $step, $index, $settings, $is_rail, $uid );
		}

		echo '</ol></div>';
	}

	/**
	 * The index column of the rail layout — nodes and titles only.
	 *
	 * It is a real list of links where the steps link, so pinning the index does
	 * not turn the sequence into decoration.
	 *
	 * @param array<array<string,mixed>> $steps    Steps.
	 * @param array<string,mixed>        $settings Widget settings.
	 * @param string                     $uid      Widget id, the anchor prefix.
	 * @return void
	 */
	private function render_index( array $steps, array $settings, string $uid = '' ): void {
		echo '<ol class="sweipe-timeline__index">';

		$index = 0;

		foreach ( $steps as $step ) {
			++$index;

			$state = $this->state_of( $step );

			printf(
				'<li class="sweipe-timeline__index-item" data-state="%s" data-timeline-to="%s"%s>',
				esc_attr( $state ),
				esc_attr( $uid . '-' . $index ),
				'current' === $state ? ' aria-current="step"' : ''
			);

			$this->render_node( $step, $index, $settings, $state );

			// The label is a LINK to its step. An index that is pinned and cannot be
			// used to travel is a legend, not an index.
			printf(
				'<a class="sweipe-timeline__index-label" href="#%s">%s</a>',
				esc_attr( $uid . '-' . $index ),
				esc_html( (string) ( $step['title'] ?? '' ) )
			);
			echo '</li>';
		}

		echo '</ol>';
	}

	/**
	 * One step.
	 *
	 * @param array<string,mixed> $step     Step data.
	 * @param int                 $index    1-based position.
	 * @param array<string,mixed> $settings Widget settings.
	 * @param bool                $is_rail  Whether the nodes live in the index column.
	 * @param string              $uid      Widget id, the anchor prefix.
	 * @return void
	 */
	private function render_step( array $step, int $index, array $settings, bool $is_rail, string $uid = '' ): void {
		$state = $this->state_of( $step );

		printf(
			'<li class="sweipe-timeline__step" id="%s" data-state="%s"%s>',
			esc_attr( $uid . '-' . $index ),
			esc_attr( $state ),
			'current' === $state ? ' aria-current="step"' : ''
		);

		if ( ! $is_rail ) {
			$this->render_node( $step, $index, $settings, $state );
		}

		echo '<div class="sweipe-timeline__panel">';

		$this->render_media( $step, $settings );

		echo '<div class="sweipe-timeline__body">';

		$title = trim( (string) ( $step['title'] ?? '' ) );
		$meta  = trim( (string) ( $step['meta'] ?? '' ) );

		if ( '' !== $title || '' !== $meta ) {
			echo '<div class="sweipe-timeline__head">';

			if ( '' !== $title ) {
				echo wp_kses_post( '<h3 class="sweipe-timeline__title">' . $this->wrap_link( esc_html( $title ), $step, $state ) . '</h3>' );
			}

			if ( '' !== $meta ) {
				// The theme's chip, not a chip of this widget's own — the same object a
				// hand-written demo row uses (#216/#223).
				echo '<span class="sweipe-chip sweipe-chip--tonal sweipe-chip--xs sweipe-timeline__meta">';
				echo '<span class="sweipe-chip__label">' . esc_html( $meta ) . '</span></span>';
			}

			echo '</div>';
		}

		$text = trim( (string) ( $step['text'] ?? '' ) );

		if ( '' !== $text ) {
			echo '<p class="sweipe-timeline__text">' . esc_html( $text ) . '</p>';
		}

		$this->render_rows( $step, $state );

		echo '</div></div></li>';
	}

	/**
	 * The node itself.
	 *
	 * @param array<string,mixed> $step     Step data.
	 * @param int                 $index    1-based position.
	 * @param array<string,mixed> $settings Widget settings.
	 * @param string              $state    Resolved state.
	 * @return void
	 */
	/**
	 * The readable foreground for a node fill (FM-5).
	 *
	 * Mirrors the navbar's own resolver so the two agree: keep going when the fill is
	 * unparseable (a CSS variable, a gradient), otherwise pick whichever of white or
	 * near-black clears more contrast against it.
	 *
	 * @param string $fill Node accent colour.
	 * @return string Hex colour, or '' when it cannot be derived.
	 */
	private static function readable_on( string $fill ): string {
		if ( ! class_exists( '\\Mobius\\Actions\\ColorScheme' ) ) {
			return '';
		}
		$rgb = \Mobius\Actions\ColorScheme::parse_color( $fill );
		if ( null === $rgb ) {
			return '';
		}
		$white = \Mobius\Actions\ColorScheme::contrast_ratio( array( 255, 255, 255 ), $rgb );
		$black = \Mobius\Actions\ColorScheme::contrast_ratio( array( 17, 17, 17 ), $rgb );

		return $white >= $black ? '#FFFFFF' : '#111111';
	}

	private function render_node( array $step, int $index, array $settings, string $state ): void {
		$accent = (string) ( $step['accent'] ?? '' );

		// aria-hidden: the numeral and the check are decoration over a list that is
		// already ordered, and the state is announced in the panel instead.
		echo '<span class="sweipe-timeline__node" aria-hidden="true"';
		if ( '' !== $accent ) {
			// FM-5: the accent paints the FILL of the two filled states, but the numeral
			// kept its fixed on-accent colour — a light accent (a sun yellow, say) left the
			// numeral at 1.54:1. The widget owns the fill, so the widget owes the foreground:
			// derive it here rather than making every demo restate it in CSS.
			echo ' style="--sweipe-timeline-node-accent:' . esc_attr( $accent );
			$fg = self::readable_on( $accent );
			if ( '' !== $fg ) {
				echo ';--sweipe-timeline-node-fg:' . esc_attr( $fg );
			}
			echo '"';
		}
		echo '>';

		$mode     = (string) ( $settings['node_content'] ?? 'number-check' );
		$has_icon = ! empty( $step['icon']['value'] );

		if ( 'locked' === $state && ! $has_icon ) {
			$this->print_lock_svg();
		} elseif ( $has_icon && 'none' !== $mode ) {
			// A per-step icon wins over the numeral in every mode but "nothing" — it is
			// entered per step precisely to override the sequence for that one step.
			Icons_Manager::render_icon( $step['icon'], array( 'aria-hidden' => 'true' ) );
		} elseif ( 'number-check' === $mode && 'done' === $state ) {
			$this->print_check_svg();
		} elseif ( 'number' === $mode || 'number-check' === $mode ) {
			echo '<span class="sweipe-timeline__numeral">' . esc_html( (string) $index ) . '</span>';
		}

		echo '</span>';

		if ( 'locked' === $state ) {
			// The one part of the state that is NOT decoration: without this a locked
			// step and an upcoming one are the same text to a screen reader.
			echo '<span class="sweipe-timeline__state-label">' . esc_html__( 'Locked', 'sweipe-widgets-for-elementor' ) . '</span>';
		}
	}

	/**
	 * The step's media.
	 *
	 * @param array<string,mixed> $step     Step data.
	 * @param array<string,mixed> $settings Widget settings.
	 * @return void
	 */
	private function render_media( array $step, array $settings ): void {
		if ( empty( $step['image']['url'] ) ) {
			return;
		}

		echo '<div class="sweipe-timeline__media">';

		if ( ! empty( $step['image']['id'] ) ) {
			$size = (string) ( $settings['media_size'] ?? 'medium_large' );
			echo wp_get_attachment_image( (int) $step['image']['id'], $size, false, array( 'alt' => '' ) );
		} else {
			printf( '<img src="%s" alt="" loading="lazy" />', esc_url( (string) $step['image']['url'] ) );
		}

		echo '</div>';
	}

	/**
	 * The nested rows under a step.
	 *
	 * One per line, `Label | Meta`. There is no nested repeater in Elementor, and
	 * a second flat repeater keyed by a parent index is worse to author than four
	 * lines of text — the lesson rows under a module are a list, not a component.
	 *
	 * @param array<string,mixed> $step  Step data.
	 * @param string              $state Resolved state — the rows inherit it.
	 * @return void
	 */
	private function render_rows( array $step, string $state ): void {
		$raw = trim( (string) ( $step['rows'] ?? '' ) );

		if ( '' === $raw ) {
			return;
		}

		$split = preg_split( '/\r\n|\r|\n/', $raw );
		$lines = array_filter( array_map( 'trim', is_array( $split ) ? $split : array() ), 'strlen' );

		if ( empty( $lines ) ) {
			return;
		}

		echo '<ul class="sweipe-timeline__rows">';

		foreach ( $lines as $line ) {
			$parts = array_map( 'trim', explode( '|', $line, 2 ) );
			$label = $parts[0];
			$meta  = $parts[1] ?? '';

			echo '<li class="sweipe-timeline__row">';
			echo '<span class="sweipe-timeline__row-glyph" aria-hidden="true">';
			if ( 'locked' === $state ) {
				$this->print_lock_svg();
			} else {
				$this->print_play_svg();
			}
			echo '</span>';
			echo '<span class="sweipe-timeline__row-label">' . esc_html( $label ) . '</span>';

			if ( '' !== $meta ) {
				echo '<span class="sweipe-timeline__row-meta">' . esc_html( $meta ) . '</span>';
			}

			echo '</li>';
		}

		echo '</ul>';
	}

	/**
	 * Wrap a title in its link, unless the step is locked.
	 *
	 * @param string              $html  Already-escaped inner HTML.
	 * @param array<string,mixed> $step  Step data.
	 * @param string              $state Resolved state.
	 * @return string
	 */
	private function wrap_link( string $html, array $step, string $state ): string {
		$url = (string) ( $step['link']['url'] ?? '' );

		if ( '' === $url || 'locked' === $state ) {
			return $html;
		}

		$attrs = 'href="' . esc_url( $url ) . '"';

		if ( ! empty( $step['link']['is_external'] ) ) {
			$attrs .= ' target="_blank" rel="noopener"';
		}

		if ( ! empty( $step['link']['nofollow'] ) ) {
			$attrs .= ' rel="nofollow"';
		}

		return '<a ' . $attrs . '>' . $html . '</a>';
	}

	/**
	 * Resolve a step's state, defaulting anything unknown to upcoming.
	 *
	 * @param array<string,mixed> $step Step data.
	 * @return string
	 */
	/**
	 * The current order's progress as repeater rows (A-R3); in the editor, or without an
	 * order, the five steps with the first current.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function order_steps(): array {
		if ( ! class_exists( '\\MobiusStudio\\SweipeWidgets\\Restaurant\\OrderStatuses' ) ) {
			return array();
		}

		$order = \MobiusStudio\SweipeWidgets\Restaurant\Tracker::current_order();
		$rows  = array();

		if ( $order ) {
			$progress = \MobiusStudio\SweipeWidgets\Restaurant\OrderStatuses::progress( $order );

			foreach ( (array) $progress['steps'] as $step ) {
				$rows[] = array( 'title' => $step['label'], 'text' => $step['text'], 'state' => $step['state'] );
			}

			return $rows;
		}

		foreach ( \MobiusStudio\SweipeWidgets\Restaurant\OrderStatuses::steps() as $i => $step ) {
			$rows[] = array( 'title' => $step['label'], 'text' => $step['text'], 'state' => 0 === $i ? 'current' : 'upcoming' );
		}

		return $rows;
	}

	/**
	 * Sanitised state.
	 *
	 * @param array<string, mixed> $step Step.
	 * @return string
	 */
	private function state_of( array $step ): string {
		$state = (string) ( $step['state'] ?? 'upcoming' );

		return in_array( $state, array( 'step', 'done', 'current', 'upcoming', 'locked' ), true ) ? $state : 'upcoming';
	}

	/**
	 * Check glyph.
	 *
	 * @return void
	 */
	private function print_check_svg(): void {
		echo '<svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4.5 10.5 8 14l7.5-8" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * Padlock glyph.
	 *
	 * @return void
	 */
	private function print_lock_svg(): void {
		echo '<svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><rect x="4.5" y="8.5" width="11" height="7.5" rx="1.5" stroke="currentColor" stroke-width="1.6"/><path d="M7 8.5V6.5a3 3 0 0 1 6 0v2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/></svg>';
	}

	/**
	 * Play glyph for an unlocked sub-row.
	 *
	 * @return void
	 */
	private function print_play_svg(): void {
		echo '<svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M7.5 5.5 14 10l-6.5 4.5V5.5Z" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/></svg>';
	}
}
