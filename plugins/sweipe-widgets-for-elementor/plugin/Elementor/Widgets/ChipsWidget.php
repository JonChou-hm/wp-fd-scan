<?php
/**
 * Chip Group Widget
 *
 * A row of chips — an aisle bar, a cuisine selector, a day picker, a wall of
 * filters. The visual language is the THEME's `.sweipe-chip` component (round
 * FM-A #216); this widget only decides which chips exist, what they link to and
 * how the row lays out. It writes `--sweipe-chip-*` tokens on its own wrapper
 * for the style controls and states no chip property directly, so a chip here
 * and a chip in a hand-written demo section can never drift apart.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;

/**
 * Class ChipsWidget
 */
class ChipsWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-chips';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Chip Group', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-tags';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	/**
	 * Scripts. The select-one role needs one; every other role is markup.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		return array( $this->get_js_handle() );
	}

	public function get_keywords(): array {
		return array( 'sweipe', 'chip', 'chips', 'tag', 'filter', 'pill', 'category', 'aisle' );
	}

	/**
	 * The chip sizes, mapped to the theme's size modifiers.
	 *
	 * @return array<string, string>
	 */
	private function sizes(): array {
		return array(
			'xs' => esc_html__( '24 — Extra small', 'sweipe-widgets-for-elementor' ),
			'sm' => esc_html__( '28 — Small', 'sweipe-widgets-for-elementor' ),
			''   => esc_html__( '32 — Default', 'sweipe-widgets-for-elementor' ),
			'md' => esc_html__( '36 — Medium', 'sweipe-widgets-for-elementor' ),
			'lg' => esc_html__( '40 — Large', 'sweipe-widgets-for-elementor' ),
			'xl' => esc_html__( '44 — Extra large', 'sweipe-widgets-for-elementor' ),
		);
	}

	/**
	 * Public taxonomies for the filter role.
	 *
	 * @return array<string, string>
	 */
	private function get_taxonomies(): array {
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		$options    = array();

		foreach ( $taxonomies as $taxonomy ) {
			$options[ $taxonomy->name ] = $taxonomy->label;
		}

		return $options;
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_layout_controls();
		$this->register_style_controls();
	}

	/**
	 * Content section.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_chips',
			array(
				'label' => esc_html__( 'Chips', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'role',
			array(
				'label'       => esc_html__( 'Role', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'static',
				'options'     => array(
					'static' => esc_html__( 'Static — a label, not a control', 'sweipe-widgets-for-elementor' ),
					'link'   => esc_html__( 'Link — each chip goes somewhere', 'sweipe-widgets-for-elementor' ),
					'filter' => esc_html__( 'Filter — toggles a taxonomy term', 'sweipe-widgets-for-elementor' ),
					'select' => esc_html__( 'Select one — marks a choice, and can switch a panel', 'sweipe-widgets-for-elementor' ),
					'open-now' => esc_html__( 'Open now — the restaurant\'s live hours state', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Filter chips put the term in the URL and reload, which filters a WordPress or WooCommerce archive. Switch on live filtering below and a Loop Grid on the same page is re-rendered in place instead — with the reload kept as the fallback.', 'sweipe-widgets-for-elementor' ),
			)
		);

		/*
		 * #524. A FILTER row paints its own selected chip from the URL and a LINK row never
		 * did, so an aisle rail built out of links said "All" on every page of the shop —
		 * including a category archive whose own chip was sitting two chips along. A row of
		 * navigation that cannot say where you are is decoration.
		 */
		$this->add_control(
			'mark_current',
			array(
				'label'        => esc_html__( 'Mark The Current Page', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'role' => 'link' ),
				'description'  => esc_html__( 'The chip pointing at the page being viewed is drawn selected. Where several chips could match, the most specific one wins — "/shop/?on_sale=1" beats "/shop/".', 'sweipe-widgets-for-elementor' ),
			)
		);

		// A-R1 (#353): one chip fed by Restaurant\OpeningHours — "Open now · until 23:30",
		// "Opens at 12:00", "Opens Monday at 12:00" — with the dot as the live signal.
		$this->add_control(
			'hours_location',
			array(
				'label'       => esc_html__( 'Location', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '0',
				'options'     => array_map( 'strval', \MobiusStudio\SweipeWidgets\Restaurant\OpeningHours::location_choices() ),
				'condition'   => array( 'role' => 'open-now' ),
				'description' => esc_html__( 'Reads the opening hours of this location. Renders nothing while it has none.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'hours_show_today',
			array(
				'label'        => esc_html__( 'Show today\'s hours', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'role' => 'open-now' ),
				'description'  => esc_html__( 'Adds "12:00 – 23:30" after the state as the trailing value.', 'sweipe-widgets-for-elementor' ),
			)
		);

		// #539. A chip group that picks one of several — a day, a box size, a view. It is a
		// `<button>` with `aria-pressed`, which is the ONLY way this state can exist: a demo or
		// a content author writing the same markup through `wp_kses_post()` loses the attribute
		// (verified: class, role, data-* and aria-label survive, aria-pressed does not).
		$this->add_control(
			'select_panels',
			array(
				'label'        => esc_html__( 'Each chip shows a panel', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Off: the chips only mark a choice (a size, a view) and announce it. On: the group becomes tabs and shows one panel at a time.', 'sweipe-widgets-for-elementor' ),
				'condition'    => array( 'role' => 'select' ),
			)
		);

		$this->add_control(
			'select_target',
			array(
				'label'       => esc_html__( 'Panels container', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '.my-panels',
				'description' => esc_html__( 'A CSS selector. Leave empty and the group takes the nearest following element carrying data-chips-panels; its direct children are the panels, in chip order.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'role' => 'select', 'select_panels' => 'yes' ),
			)
		);

		$this->add_control(
			'select_name',
			array(
				'label'       => esc_html__( 'Announce as', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => esc_html__( 'Box size', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'What the group is choosing, for screen readers.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'role' => 'select' ),
			)
		);

		$this->add_control(
			'taxonomy',
			array(
				'label'     => esc_html__( 'Taxonomy', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'category',
				'options'   => $this->get_taxonomies(),
				'condition' => array( 'role' => 'filter' ),
			)
		);

		$this->add_control(
			'filter_target',
			array(
				'label'       => esc_html__( 'Filter by', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'query',
				'options'     => array(
					'query'   => esc_html__( 'Query argument on this page', 'sweipe-widgets-for-elementor' ),
					'archive' => esc_html__( 'The term archive page', 'sweipe-widgets-for-elementor' ),
					// #561: cards an author built by hand, filtered where they stand.
					'page'    => esc_html__( 'Items on this page', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'Query argument keeps the visitor on this page and lets several chips be active at once. Term archive sends them to the term\'s own page — one at a time. Items on this page shows and hides whatever on the page links to each term\'s posts, hand-built cards included, and falls back to the term archive without JavaScript.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'role' => 'filter' ),
			)
		);

		$this->add_control(
			'filter_page_scope',
			array(
				'label'       => esc_html__( 'Items inside', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.my-grid',
				'description' => esc_html__( 'Left empty, the nearest section around the chips that links to one of their posts.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'role'          => 'filter',
					'filter_target' => 'page',
				),
			)
		);

		$this->add_control(
			'filter_live',
			array(
				'label'        => esc_html__( 'Filter a Loop Grid live', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Re-renders the grid in place through the widget itself. If anything goes wrong — no grid on the page, an old cached grid, a failed request — the chip follows its own link and the page reloads filtered, so the row always works.', 'sweipe-widgets-for-elementor' ),
				'condition'    => array(
					'role'          => 'filter',
					'filter_target' => 'query',
				),
			)
		);

		$this->add_control(
			'filter_live_target',
			array(
				'label'       => esc_html__( 'Grid selector', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '.my-grid',
				'description' => esc_html__( 'Left empty, the first Loop Grid on the page is filtered.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array(
					'role'        => 'filter',
					'filter_live' => 'yes',
				),
			)
		);

		// #540: the count beside a filter chip. business-construction typed "Residential 03"
		// by hand next to a link that did not filter; a number an author maintains is a number
		// that goes stale the first time content is added.
		$this->add_control(
			'show_count',
			array(
				'label'        => esc_html__( 'Show how many', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The number of published items in each term, counted rather than typed.', 'sweipe-widgets-for-elementor' ),
				'condition'    => array( 'role' => 'filter' ),
			)
		);

		$this->add_control(
			'show_all_chip',
			array(
				'label'        => esc_html__( '"All" chip', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'role' => 'filter' ),
			)
		);

		$this->add_control(
			'all_chip_label',
			array(
				'label'     => esc_html__( '"All" chip label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'All', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'role'          => 'filter',
					'show_all_chip' => 'yes',
				),
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'label',
			array(
				'label'   => esc_html__( 'Label', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Chip', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'term',
			array(
				'label'       => esc_html__( 'Term slug', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'The slug of the term this chip selects, e.g. "fruit-veg".', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'link',
			array(
				'label'   => esc_html__( 'Link', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::URL,
				'default' => array( 'url' => '' ),
			)
		);

		$repeater->add_control(
			'glyph',
			array(
				'label' => esc_html__( 'Leading icon', 'sweipe-widgets-for-elementor' ),
				'type'  => Controls_Manager::ICONS,
			)
		);

		$repeater->add_control(
			'value',
			array(
				'label'       => esc_html__( 'Trailing value', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'A count or price shown after the label, e.g. "12".', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'dot',
			array(
				'label'   => esc_html__( 'Leading dot colour', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::COLOR,
				'default' => '',
			)
		);

		// CR-beauty-1: every colour control on this widget writes a `--sweipe-chip-*` token
		// on the WRAPPER, so one group is one colour. A shade rail is fourteen chips in
		// fourteen different colours, and it could not be expressed at all — fm-beauty's
		// persistent chrome had to fall back to the per-chip `dot` with the shade NAME as
		// the visible label, which is legible and accessible but a pill where the brief
		// draws a circle. This is `dot`'s twin, emitted per chip in exactly the same way.
		$repeater->add_control(
			'swatch',
			array(
				'label'       => esc_html__( 'Swatch colour', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => esc_html__( 'Fills the whole chip with this colour. With the Swatch variant the chip becomes a square and the label moves to the accessible name — a colour is not a label, so the words stay in the accessibility tree.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$repeater->add_control(
			'state',
			array(
				'label'   => esc_html__( 'State', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''         => esc_html__( 'Default', 'sweipe-widgets-for-elementor' ),
					'selected' => esc_html__( 'Selected', 'sweipe-widgets-for-elementor' ),
					'disabled' => esc_html__( 'Disabled', 'sweipe-widgets-for-elementor' ),
					'struck'   => esc_html__( 'Struck through — sold out', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'chips',
			array(
				'label'       => esc_html__( 'Chips', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ label }}}',
				'default'     => array(
					array( 'label' => esc_html__( 'Fruit & veg', 'sweipe-widgets-for-elementor' ) ),
					array( 'label' => esc_html__( 'Bakery', 'sweipe-widgets-for-elementor' ) ),
					array( 'label' => esc_html__( 'Dairy', 'sweipe-widgets-for-elementor' ) ),
					array( 'label' => esc_html__( 'Pantry', 'sweipe-widgets-for-elementor' ) ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Layout section.
	 *
	 * @return void
	 */
	private function register_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'size',
			array(
				'label'   => esc_html__( 'Size', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => $this->sizes(),
			)
		);

		$this->add_control(
			'variant',
			array(
				'label'       => esc_html__( 'Variant', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => array(
					''       => esc_html__( 'Outline', 'sweipe-widgets-for-elementor' ),
					'tonal'  => esc_html__( 'Tonal fill', 'sweipe-widgets-for-elementor' ),
					'filter' => esc_html__( 'Filter — check slides in when selected', 'sweipe-widgets-for-elementor' ),
					'input'  => esc_html__( 'Input — carries a dismiss', 'sweipe-widgets-for-elementor' ),
					'swatch' => esc_html__( 'Swatch — squares the chip and hides the label', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'The visual treatment. Independent of the Role, which decides what a chip does.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'wrap',
			array(
				'label'       => esc_html__( 'Overflow', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'wrap',
				'options'     => array(
					'wrap'   => esc_html__( 'Wrap onto more lines', 'sweipe-widgets-for-elementor' ),
					'scroll' => esc_html__( 'Scroll sideways on one line', 'sweipe-widgets-for-elementor' ),
				),
				'description' => esc_html__( 'A sideways rail is the phone pattern for an aisle bar; a wall of filters should wrap.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'align',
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
				'selectors' => array(
					'{{WRAPPER}} .sweipe-chip-group' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'      => esc_html__( 'Gap', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="chips"]' => '--sweipe-chip-group-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'sticky',
			array(
				'label'        => esc_html__( 'Sticky bar', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Pins the row to the top of the scrolling area with a surface behind it. For a bar that sits under the site navbar on every page, use the Sub-bar slot in the Navbar customizer instead.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style section — everything here writes a chip TOKEN, never a property.
	 *
	 * @return void
	 */
	private function register_style_controls(): void {
		$this->start_controls_section(
			'section_style',
			array(
				'label' => esc_html__( 'Chip', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$selector = '{{WRAPPER}} [data-sweipe-widget="chips"]';

		/*
		 * FM-8 #380 (CR-food-10). This wrote `--sweipe-chip-height` on the WIDGET
		 * WRAPPER, and every size modifier (`.sweipe-chip--lg` and friends) declares
		 * the same property ON THE CHIP. A custom property declared on an element beats
		 * one inherited from an ancestor no matter how specific the ancestor's rule is —
		 * playbook §4b, verbatim — so `size => 'lg'` + `chip_height => 44` measured 40,
		 * `tap.mjs` failed the row at all three widths, and nothing errored.
		 *
		 * The control writes where the size steps write. It still cascades to any chip in
		 * the group, and a group with no size modifier is unchanged.
		 */
		$this->add_responsive_control(
			'chip_height',
			array(
				'label'      => esc_html__( 'Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 64,
					),
				),
				'selectors'  => array( $selector . ' .sweipe-chip' => '--sweipe-chip-height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'chip_radius',
			array(
				'label'      => esc_html__( 'Corner radius', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 999,
					),
				),
				'selectors'  => array( $selector => '--sweipe-chip-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'chip_padding_x',
			array(
				'label'      => esc_html__( 'Side padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 48,
					),
				),
				'selectors'  => array( $selector => '--sweipe-chip-padding-x: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'chip_color',
			array(
				'label'     => esc_html__( 'Label colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'chip_bg',
			array(
				'label'     => esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'chip_border_color',
			array(
				'label'     => esc_html__( 'Border colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-border-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'chip_border_width',
			array(
				'label'      => esc_html__( 'Border width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 4,
					),
				),
				'selectors'  => array( $selector => '--sweipe-chip-border-width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_heading( 'chip_selected_heading', esc_html__( 'Selected', 'sweipe-widgets-for-elementor' ) );

		$this->add_control(
			'chip_selected_bg',
			array(
				'label'     => esc_html__( 'Selected background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-selected-bg: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'chip_selected_color',
			array(
				'label'     => esc_html__( 'Selected label colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-selected-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'chip_selected_border_color',
			array(
				'label'     => esc_html__( 'Selected border colour', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $selector => '--sweipe-chip-selected-border-color: {{VALUE}};' ),
			)
		);

		$this->add_typography_section( 'chip_text', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="chips"] .sweipe-chip' );

		$this->end_controls_section();
	}

	/**
	 * The term slugs currently selected, read from the URL.
	 *
	 * Both shapes are honoured: the widget's own comma-joined query argument and a
	 * real archive (`is_tax`/`is_category`/`is_tag`), so a chip row is highlighted
	 * correctly whether it filters in place or links to term archives.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @return array<string>
	 */
	private function active_terms( string $taxonomy ): array {
		$active = array();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only URL state, no action taken.
		if ( isset( $_GET[ $taxonomy ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = sanitize_text_field( wp_unslash( (string) $_GET[ $taxonomy ] ) );

			foreach ( explode( ',', $raw ) as $slug ) {
				$slug = sanitize_title( $slug );
				if ( '' !== $slug ) {
					$active[] = $slug;
				}
			}
		}

		$queried = get_queried_object();

		if ( $queried instanceof \WP_Term && $queried->taxonomy === $taxonomy && ! in_array( $queried->slug, $active, true ) ) {
			$active[] = $queried->slug;
		}

		return $active;
	}

	/**
	 * The URL a filter chip points at — the current URL with this term toggled.
	 *
	 * @param string        $taxonomy Taxonomy name.
	 * @param string        $slug     Term slug; empty for the "All" chip.
	 * @param array<string> $active   Currently active slugs.
	 * @return string
	 */
	private function filter_url( string $taxonomy, string $slug, array $active ): string {
		$base = remove_query_arg( array( $taxonomy, 'paged' ) );

		if ( '' === $slug ) {
			return $base;
		}

		$next = in_array( $slug, $active, true )
			? array_values( array_diff( $active, array( $slug ) ) )
			: array_merge( $active, array( $slug ) );

		if ( empty( $next ) ) {
			return $base;
		}

		return add_query_arg( $taxonomy, implode( ',', $next ), $base );
	}

	/**
	 * The index of the link chip that points at the page being viewed, or -1 (#524).
	 *
	 * WHAT COUNTS AS A MATCH. The path, compared without its trailing slash, plus every
	 * query argument the chip's own href carries — present, and equal. The current URL is
	 * allowed to carry MORE arguments than the chip does, because `?paged=2` or a tracking
	 * parameter does not make you a different page; the chip is not allowed to carry more
	 * than the URL, because "/shop/?on_sale=1" is a narrower place than "/shop/".
	 *
	 * WHY THE MOST SPECIFIC WINS. In an aisle rail "All" points at /shop/ and "Last chance"
	 * at /shop/?on_sale=1, so on the sale page BOTH match by path. Scoring a match by the
	 * number of query arguments it agreed on and keeping only the highest resolves that
	 * without either chip having to know the other exists. Ties keep the first, which is
	 * document order.
	 *
	 * Two chips pointing at the SAME url is a content mistake this cannot fix — it lights
	 * the first and leaves the second alone rather than lighting both.
	 *
	 * @param array<int, array<string, mixed>> $chips Repeater rows.
	 * @return int
	 */
	private function current_link_index( array $chips ): int {
		$uri = isset( $_SERVER['REQUEST_URI'] )
			? esc_url_raw( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) )
			: '';

		if ( '' === $uri ) {
			return -1;
		}

		$here_path = self::normalise_path( (string) wp_parse_url( $uri, PHP_URL_PATH ) );
		$here_args = array();
		wp_parse_str( (string) wp_parse_url( $uri, PHP_URL_QUERY ), $here_args );

		$best       = -1;
		$best_score = -1;

		foreach ( $chips as $i => $chip ) {
			$href = trim( (string) ( $chip['link']['url'] ?? '' ) );

			if ( '' === $href || '#' === $href[0] ) {
				continue;
			}

			// #589: a link with a fragment names a place ON a page, and only the browser knows
			// which place it is standing at. The script marks these from the hash.
			if ( '' !== (string) wp_parse_url( $href, PHP_URL_FRAGMENT ) ) {
				continue;
			}

			$host = (string) wp_parse_url( $href, PHP_URL_HOST );

			// An off-site chip is never "here", whatever its path says.
			if ( '' !== $host && (string) wp_parse_url( home_url(), PHP_URL_HOST ) !== $host ) {
				continue;
			}

			if ( self::normalise_path( (string) wp_parse_url( $href, PHP_URL_PATH ) ) !== $here_path ) {
				continue;
			}

			$args = array();
			wp_parse_str( (string) wp_parse_url( $href, PHP_URL_QUERY ), $args );

			$score = 0;
			$ok    = true;

			foreach ( $args as $key => $value ) {
				if ( ! isset( $here_args[ $key ] ) || (string) $here_args[ $key ] !== (string) $value ) {
					$ok = false;
					break;
				}

				++$score;
			}

			if ( $ok && $score > $best_score ) {
				$best       = (int) $i;
				$best_score = $score;
			}
		}

		return $best;
	}

	/**
	 * A path both sides can be compared on: no host, no trailing slash, no index file.
	 *
	 * @param string $path Path component of a URL.
	 * @return string
	 */
	private static function normalise_path( string $path ): string {
		$path = untrailingslashit( (string) wp_parse_url( $path, PHP_URL_PATH ) );

		return '' === $path ? '/' : $path;
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$chips    = is_array( $settings['chips'] ?? null ) ? $settings['chips'] : array();
		$role     = (string) ( $settings['role'] ?? 'static' );

		if ( 'open-now' === $role ) {
			// The repeater is ignored: the one chip is the hours engine's answer.
			$live_chip = \MobiusStudio\SweipeWidgets\Restaurant\OpeningHours::chip(
				(int) ( $settings['hours_location'] ?? 0 ),
				'yes' === ( $settings['hours_show_today'] ?? '' )
			);

			if ( ! $live_chip ) {
				return;
			}

			printf(
				'<div data-sweipe-widget="chips" data-chips-role="open-now" data-open="%s" class="sweipe-chips"><div class="sweipe-chip-group">',
				esc_attr( $live_chip['open'] )
			);
			$this->render_chip( $live_chip, (string) ( $settings['variant'] ?? '' ), (string) ( $settings['size'] ?? '' ) );
			echo '</div></div>';

			return;
		}

		if ( empty( $chips ) ) {
			return;
		}

		$variant  = (string) ( $settings['variant'] ?? '' );
		$size     = (string) ( $settings['size'] ?? '' );
		$taxonomy = (string) ( $settings['taxonomy'] ?? 'category' );
		$active   = 'filter' === $role ? $this->active_terms( $taxonomy ) : array();

		$wrapper_classes = array( 'sweipe-chips' );

		if ( 'yes' === ( $settings['sticky'] ?? '' ) ) {
			$wrapper_classes[] = 'sweipe-chips--sticky';
		}

		$group_classes = array( 'sweipe-chip-group' );

		if ( 'scroll' === ( $settings['wrap'] ?? 'wrap' ) ) {
			$group_classes[] = 'sweipe-chip-group--scroll';
		}

		// The script needs three things and gets them from the markup, never from a
		// localised blob: whether this row filters live, which taxonomy it filters,
		// and which grid. Everything else it reads off the chips themselves.
		$live = 'filter' === $role && 'yes' === ( $settings['filter_live'] ?? '' ) && 'query' === ( $settings['filter_target'] ?? 'query' );

		// #561: the page filter. Which items each chip keeps is written on the chip; the row
		// only says what it filters and, optionally, where the items are.
		$page = 'filter' === $role && 'page' === ( $settings['filter_target'] ?? 'query' );

		// #524: which link chip, if any, is the page we are standing on.
		$here = ( 'link' === $role && 'yes' === ( $settings['mark_current'] ?? 'yes' ) )
			? $this->current_link_index( $chips )
			: -1;

		// #539: a stable id so a panel can be named by the chip that controls it.
		$uid    = 'sweipe-chips-' . $this->get_id();
		$panels = 'select' === $role && 'yes' === ( $settings['select_panels'] ?? '' );
		$select_attrs = '';

		if ( 'select' === $role ) {
			$select_attrs = ' data-chips-select="' . ( $panels ? 'panels' : 'value' ) . '"';

			if ( $panels && '' !== trim( (string) ( $settings['select_target'] ?? '' ) ) ) {
				$select_attrs .= ' data-chips-panels-target="' . esc_attr( trim( (string) $settings['select_target'] ) ) . '"';
			}
		}

		echo wp_kses_post(
			'<div data-sweipe-widget="chips" data-chips-role="' . esc_attr( $role ) . '"'
			. $select_attrs
			. ( $live ? ' data-chips-live="yes" data-chips-taxonomy="' . esc_attr( $taxonomy ) . '"' : '' )
			. ( $live && '' !== trim( (string) ( $settings['filter_live_target'] ?? '' ) )
				? ' data-chips-target="' . esc_attr( trim( (string) $settings['filter_live_target'] ) ) . '"'
				: '' )
			. ( $page ? $this->page_filter_attrs( $taxonomy, $settings ) : '' )
			. ' class="' . esc_attr( implode( ' ', $wrapper_classes ) ) . '">'
		);
		$group_role = '';

		if ( 'filter' === $role ) {
			$group_role = ' role="group"';
		} elseif ( 'select' === $role ) {
			// Tabs when they switch a panel, a group when they only mark a value: calling a
			// size selector a tablist tells a screen-reader user to expect panels that do
			// not exist.
			$group_role = $panels ? ' role="tablist"' : ' role="group"';
			$name       = trim( (string) ( $settings['select_name'] ?? '' ) );

			if ( '' !== $name ) {
				$group_role .= ' aria-label="' . esc_attr( $name ) . '"';
			}
		}

		echo wp_kses_post( '<div class="' . esc_attr( implode( ' ', $group_classes ) ) . '"' . $group_role . '>' );

		if ( 'filter' === $role && 'yes' === ( $settings['show_all_chip'] ?? '' ) ) {
			// #540: "All" used to exist only on the query target, so an archive-linked filter
			// row had no way back to the unfiltered list — the one chip a filter row most
			// needs. On an archive it is the post type's own archive.
			$all_href = 'archive' === ( $settings['filter_target'] ?? 'query' )
				? $this->post_type_archive_url( $taxonomy )
				: $this->filter_url( $taxonomy, '', $active );

			if ( '' !== $all_href ) {
				$this->render_chip(
				array(
					'label'    => (string) ( $settings['all_chip_label'] ?? __( 'All', 'sweipe-widgets-for-elementor' ) ),
					'href'     => $all_href,
					'state'    => empty( $active ) && ! is_tax( $taxonomy ) ? 'selected' : '',
					'taxonomy' => $taxonomy,
					'slug'     => '',
				),
				$variant,
				$size
				);
			}
		}

		// Which index the author marked, as a string so "0" is not falsy.
		$chosen = '';

		if ( 'select' === $role ) {
			foreach ( $chips as $i => $chip ) {
				if ( 'selected' === (string) ( $chip['state'] ?? '' ) ) {
					$chosen = (string) $i;
					break;
				}
			}
		}

		foreach ( $chips as $i => $chip ) {
			$label = trim( (string) ( $chip['label'] ?? '' ) );

			if ( '' === $label ) {
				continue;
			}

			$href  = '';
			$state = (string) ( $chip['state'] ?? '' );
			$slug  = sanitize_title( (string) ( $chip['term'] ?? '' ) );

			if ( 'link' === $role ) {
				$href = (string) ( $chip['link']['url'] ?? '' );

				if ( $i === $here ) {
					$state = 'selected';
				}
			} elseif ( 'select' === $role ) {
				// Exactly one is selected. An author who marked none gets the first, because
				// a select-one group showing nothing selected is a control mid-gesture.
				if ( '' === $chosen ) {
					$state = 0 === $i ? 'selected' : '';
				} else {
					$state = ( (string) $i === $chosen ) ? 'selected' : '';
				}
			} elseif ( 'filter' === $role && '' !== $slug ) {
				// #561: without JavaScript a page-filter chip is its archive link — the one place
				// its items can be seen on their own.
				if ( in_array( $settings['filter_target'] ?? 'query', array( 'archive', 'page' ), true ) ) {
					$term = get_term_by( 'slug', $slug, $taxonomy );
					$link = ( $term instanceof \WP_Term ) ? get_term_link( $term ) : '';
					$href = is_string( $link ) ? $link : '';

					// #540: on the term's own archive this chip IS the current page.
					if ( $term instanceof \WP_Term && is_tax( $taxonomy, $term->term_id ) ) {
						$state = 'selected';
					}
				} else {
					$href = $this->filter_url( $taxonomy, $slug, $active );
				}

				if ( in_array( $slug, $active, true ) ) {
					$state = 'selected';
				}
			}

			$this->render_chip(
				array(
					'label'    => $label,
					'href'     => $href,
					'state'    => $state,
					'value'    => 'filter' === $role && 'yes' === ( $settings['show_count'] ?? '' ) && '' !== $slug
						? $this->term_count( $taxonomy, $slug )
						: (string) ( $chip['value'] ?? '' ),
					'dot'      => (string) ( $chip['dot'] ?? '' ),
					'swatch'   => (string) ( $chip['swatch'] ?? '' ),
					'glyph'    => $chip['glyph'] ?? array(),
					'external' => (string) ( $chip['link']['is_external'] ?? '' ),
					'nofollow' => (string) ( $chip['link']['nofollow'] ?? '' ),
					'taxonomy' => 'filter' === $role ? $taxonomy : '',
					'slug'     => 'filter' === $role ? $slug : '',
					'items'    => $page && '' !== $slug ? $this->term_item_paths( $taxonomy, $slug ) : null,
					'select'   => 'select' === $role,
					'panels'   => 'select' === $role && 'yes' === ( $settings['select_panels'] ?? '' ),
					'index'    => $i,
					'uid'      => $uid,
				),
				$variant,
				$size
			);
		}

		echo '</div>';

		if ( $page ) {
			// #561: what a screen reader hears after a chip has hidden half the page.
			echo '<span class="screen-reader-text" data-chips-announce aria-live="polite"></span>';
		}

		echo '</div>';
	}


	/**
	 * The archive URL of the post type a taxonomy is attached to (#540).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private function post_type_archive_url( string $taxonomy ): string {
		$tax = get_taxonomy( $taxonomy );

		if ( ! $tax || empty( $tax->object_type ) ) {
			return '';
		}

		$link = get_post_type_archive_link( (string) $tax->object_type[0] );

		return is_string( $link ) ? $link : '';
	}

	/**
	 * How many published items a term holds, zero-padded to two the way a rail reads (#540).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Term slug.
	 * @return string
	 */
	private function term_count( string $taxonomy, string $slug ): string {
		$term = get_term_by( 'slug', $slug, $taxonomy );

		if ( ! $term instanceof \WP_Term ) {
			return '';
		}

		return (string) sprintf( '%02d', (int) $term->count );
	}

	/**
	 * The row attributes the page filter reads (#561).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param array  $settings Widget settings.
	 * @return string Escaped attribute string with a leading space.
	 */
	private function page_filter_attrs( string $taxonomy, array $settings ): string {
		$attrs = ' data-chips-page="yes" data-chips-taxonomy="' . esc_attr( $taxonomy ) . '"';
		$scope = trim( (string) ( $settings['filter_page_scope'] ?? '' ) );

		if ( '' !== $scope ) {
			$attrs .= ' data-chips-scope="' . esc_attr( $scope ) . '"';
		}

		/* translators: 1: number of items shown, 2: number of items the row filters. */
		$status = __( '%1$s of %2$s shown', 'sweipe-widgets-for-elementor' );

		return $attrs . ' data-chips-status="' . esc_attr( $status ) . '"';
	}

	/**
	 * The site paths of the published posts in a term, space separated (#561).
	 *
	 * Paths rather than URLs, so a copy served under another host name still matches its
	 * own links; without the trailing slash, so `/course/kana` and `/course/kana/` are one
	 * item.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Term slug.
	 * @return string
	 */
	private function term_item_paths( string $taxonomy, string $slug ): string {
		$tax = get_taxonomy( $taxonomy );

		if ( ! $tax || empty( $tax->object_type ) ) {
			return '';
		}

		$ids = get_posts(
			array(
				'post_type'      => array_values( (array) $tax->object_type ),
				'post_status'    => 'publish',
				'posts_per_page' => 500,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- which posts a term holds is the question.
					array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $slug,
					),
				),
			)
		);

		$paths = array();

		foreach ( $ids as $id ) {
			$path = wp_parse_url( (string) get_permalink( $id ), PHP_URL_PATH );

			if ( is_string( $path ) && '' !== $path ) {
				$paths[] = untrailingslashit( $path );
			}
		}

		return implode( ' ', array_unique( $paths ) );
	}

	/**
	 * Render one chip.
	 *
	 * A chip that goes somewhere is an `<a>`; a chip that toggles is a `<button>`;
	 * a chip that only labels is a `<span>` — the element carries the semantics, and
	 * `.sweipe-chip` carries the look, exactly as the theme component expects.
	 *
	 * @param array  $chip    Chip data.
	 * @param string $variant Variant modifier.
	 * @param string $size    Size modifier.
	 * @return void
	 */
	private function render_chip( array $chip, string $variant, string $size ): void {
		$classes = array( 'sweipe-chip' );

		if ( '' !== $variant ) {
			$classes[] = 'sweipe-chip--' . $variant;
		}

		if ( '' !== $size ) {
			$classes[] = 'sweipe-chip--' . $size;
		}

		$state = (string) ( $chip['state'] ?? '' );

		if ( 'struck' === $state ) {
			$classes[] = 'is-struck';
		}

		$href     = (string) ( $chip['href'] ?? '' );
		$is_select = ! empty( $chip['select'] );
		// #539: the select-one chip is the `<button>` this method's docblock has always
		// promised and the widget never emitted.
		$tag      = $is_select ? 'button' : ( '' !== $href ? 'a' : 'span' );
		$selected = 'selected' === $state;

		if ( $selected ) {
			// Neither a span nor a navigating link may claim `aria-pressed` — that is a
			// toggle button's attribute, and every chip here either labels or navigates.
			// `.is-selected` is the state hook #216 defined alongside `[aria-pressed]`
			// precisely so the two cannot drift; links add `aria-current` on top.
			$classes[] = 'is-selected';
		}

		$attrs = array( 'class="' . esc_attr( implode( ' ', $classes ) ) . '"' );

		// The per-chip swatch colour, emitted exactly as the per-chip `dot` is: a token on
		// the element, so fourteen chips can be fourteen colours. Under the `swatch` variant
		// the chip carries no visible text, so the label becomes the accessible name.
		if ( '' !== (string) ( $chip['swatch'] ?? '' ) ) {
			$attrs[] = 'style="--sweipe-chip-swatch-color:' . esc_attr( (string) $chip['swatch'] ) . '"';

			if ( 'swatch' === $variant ) {
				$attrs[] = 'aria-label="' . esc_attr( (string) $chip['label'] ) . '"';
				$attrs[] = 'title="' . esc_attr( (string) $chip['label'] ) . '"';
			}
		}

		if ( 'button' === $tag ) {
			$panels = ! empty( $chip['panels'] );
			$index  = (int) ( $chip['index'] ?? 0 );
			$uid    = (string) ( $chip['uid'] ?? 'sweipe-chips' );

			$attrs[] = 'type="button"';
			$attrs[] = 'data-chip-index="' . esc_attr( (string) $index ) . '"';

			if ( '' !== (string) ( $chip['value'] ?? '' ) ) {
				$attrs[] = 'data-chip-value="' . esc_attr( (string) $chip['value'] ) . '"';
			}

			if ( $panels ) {
				// A tab says `aria-selected` and names its panel; `aria-pressed` on a tab is
				// two different state contracts on one element.
				$attrs[] = 'role="tab"';
				$attrs[] = 'id="' . esc_attr( $uid . '-tab-' . $index ) . '"';
				$attrs[] = 'aria-controls="' . esc_attr( $uid . '-panel-' . $index ) . '"';
				$attrs[] = 'aria-selected="' . ( $selected ? 'true' : 'false' ) . '"';
				$attrs[] = 'tabindex="' . ( $selected ? '0' : '-1' ) . '"';
			} else {
				$attrs[] = 'aria-pressed="' . ( $selected ? 'true' : 'false' ) . '"';
			}
		}

		if ( 'a' === $tag ) {
			$attrs[] = 'href="' . esc_url( $href ) . '"';

			$rel = array();
			if ( 'on' === ( $chip['nofollow'] ?? '' ) ) {
				$rel[] = 'nofollow';
			}
			if ( 'on' === ( $chip['external'] ?? '' ) ) {
				$attrs[] = 'target="_blank"';
				$rel[]   = 'noopener';
			}
			if ( ! empty( $rel ) ) {
				$attrs[] = 'rel="' . esc_attr( implode( ' ', $rel ) ) . '"';
			}

			if ( $selected ) {
				$attrs[] = 'aria-current="true"';
			}
		}

		if ( 'disabled' === $state ) {
			$attrs[] = 'aria-disabled="true"';
		}

		// What this chip filters, stated on the element. The live-filter script used
		// to have to parse it back out of the href, which is a query string this
		// widget builds and would have had to keep two readers of in step.
		if ( isset( $chip['taxonomy'] ) && '' !== (string) $chip['taxonomy'] ) {
			$attrs[] = 'data-chip-taxonomy="' . esc_attr( (string) $chip['taxonomy'] ) . '"';
			$attrs[] = 'data-chip-slug="' . esc_attr( (string) ( $chip['slug'] ?? '' ) ) . '"';
		}

		// #561: the posts a page-filter chip keeps, as site paths, so the script can find the
		// cards that link to them without the cards carrying anything of their own. Present
		// and empty for a term with nothing in it: that chip keeps nothing, not everything.
		if ( isset( $chip['items'] ) ) {
			$attrs[] = 'data-chip-items="' . esc_attr( (string) $chip['items'] ) . '"';
		}

		echo wp_kses_post( '<' . esc_html( $tag ) . ' ' . implode( ' ', $attrs ) . '>' );

		if ( 'filter' === $variant ) {
			echo '<span class="sweipe-chip__check" aria-hidden="true">';
			$this->print_check_svg();
			echo '</span>';
		}

		if ( ! empty( $chip['dot'] ) ) {
			echo '<span class="sweipe-chip__dot" aria-hidden="true" style="--sweipe-chip-dot-color:' . esc_attr( (string) $chip['dot'] ) . '"></span>';
		}

		if ( ! empty( $chip['glyph']['value'] ) ) {
			echo '<span class="sweipe-chip__glyph" aria-hidden="true">';
			\Elementor\Icons_Manager::render_icon( $chip['glyph'], array( 'aria-hidden' => 'true' ) );
			echo '</span>';
		}

		// Under the `swatch` variant the label is carried by `aria-label` on the chip itself
		// (written with the attributes above), so printing it again would say it twice.
		if ( 'swatch' === $variant && '' !== (string) ( $chip['swatch'] ?? '' ) ) {
			echo '<span class="sweipe-chip__label sweipe-chip__label--hidden">' . esc_html( (string) $chip['label'] ) . '</span>';
		} else {
			echo '<span class="sweipe-chip__label">' . esc_html( (string) $chip['label'] ) . '</span>';
		}

		if ( '' !== (string) ( $chip['value'] ?? '' ) ) {
			echo '<span class="sweipe-chip__value">' . esc_html( (string) $chip['value'] ) . '</span>';
		}

		if ( 'input' === $variant ) {
			echo '<span class="sweipe-chip__dismiss" aria-hidden="true">';
			$this->print_dismiss_svg();
			echo '</span>';
		}

		echo '</' . esc_html( $tag ) . '>';
	}

	/**
	 * The filter check glyph.
	 *
	 * @return string
	 */
	private function print_check_svg(): void {
		echo '<svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M4.5 10.5 8 14l7.5-8" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * The dismiss glyph.
	 *
	 * @return string
	 */
	private function print_dismiss_svg(): void {
		echo '<svg viewBox="0 0 20 20" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M5.5 5.5l9 9m0-9-9 9" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>';
	}
}
