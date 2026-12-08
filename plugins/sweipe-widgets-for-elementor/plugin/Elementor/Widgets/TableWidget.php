<?php
/**
 * Table Widget
 *
 * A data table that reads on a phone: three or more columns stack into
 * label / value rows below 768px automatically (opt out with "Scroll" or
 * "Keep grid"), with a light variant for dark bands.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;
use Elementor\Repeater;
use Elementor\Group_Control_Border;
use Elementor\Icons_Manager;

/**
 * Class TableWidget
 */
class TableWidget extends AbstractWidget {

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-table';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Table', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-table';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'table', 'data', 'specs', 'compare', 'pricing' );
	}

	/**
	 * Register widget controls.
	 *
	 * @return void
	 */
	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_table_style_controls();
		$this->register_header_style_controls();
		$this->register_cell_style_controls();
	}

	/**
	 * Content: header line, rows, column options, mobile behaviour.
	 *
	 * @return void
	 */
	private function register_content_controls(): void {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => esc_html__( 'Table', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'header_cells',
			array(
				'label'       => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'description' => esc_html__( 'One column heading per line. Leave empty for no header row.', 'sweipe-widgets-for-elementor' ),
				'default'     => "Service\nTypical engagement\nFrom",
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'row_type',
			array(
				'label'   => esc_html__( 'Row type', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'data',
				'options' => array(
					'data'   => esc_html__( 'Data row', 'sweipe-widgets-for-elementor' ),
					'group'  => esc_html__( 'Group heading', 'sweipe-widgets-for-elementor' ),
					'spacer' => esc_html__( 'Spacer', 'sweipe-widgets-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'cells',
			array(
				'label'       => esc_html__( 'Cells', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 4,
				'description' => esc_html__( 'One cell per line, in column order. Basic HTML (links, bold, line breaks) is allowed.', 'sweipe-widgets-for-elementor' ),
				'default'     => "Strategy review\n6–8 weeks\n$24,000",
			)
		);

		$this->add_control(
			'rows',
			array(
				'label'       => esc_html__( 'Rows', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ cells.split("\n")[0] }}}',
				'default'     => array(
					array( 'cells' => "Strategy review\n6–8 weeks\n$24,000" ),
					array( 'cells' => "Operating model\n10–12 weeks\n$48,000" ),
					array( 'cells' => "Growth programme\n6 months\n$120,000" ),
				),
			)
		);

		$this->add_control(
			'column_styles',
			array(
				'label'       => esc_html__( 'Column emphasis', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				/* FM-7 #348 (CR-fintech-7): `label` joins the list. The widget had ONE `cell`
				 * typography for every `td` and per-column controls only for colour, so a fee
				 * grid asking for mono 20px FIGURES beside a body-face label column had to
				 * render its labels in 20px mono too. A label column is a different kind of
				 * cell, not a differently coloured one. */
				'description' => esc_html__( 'Comma-separated, one entry per column: strong, label, muted, url or blank. Example: "label, , strong".', 'sweipe-widgets-for-elementor' ),
				'default'     => 'strong',
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'column_widths',
			array(
				'label'       => esc_html__( 'Column widths', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'description' => esc_html__( 'Comma-separated CSS widths per column, e.g. "40%, 30%, 30%". Blank entries size automatically.', 'sweipe-widgets-for-elementor' ),
				'default'     => '',
			)
		);

		$this->add_control(
			'mobile_labels',
			array(
				'label'       => esc_html__( 'Phone labels', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 3,
				'description' => esc_html__( 'Optional. One label per line, shown next to each value when the table stacks on phones. Defaults to the header.', 'sweipe-widgets-for-elementor' ),
				'default'     => '',
			)
		);

		$this->add_control(
			'mobile_layout',
			array(
				'label'       => esc_html__( 'On phones', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'options'     => array(
					'auto'      => esc_html__( 'Automatic (stack when 3+ columns)', 'sweipe-widgets-for-elementor' ),
					'stack'     => esc_html__( 'Stack into label / value rows', 'sweipe-widgets-for-elementor' ),
					'scroll'    => esc_html__( 'Keep grid, scroll sideways', 'sweipe-widgets-for-elementor' ),
					'flat'      => esc_html__( 'Keep grid as is', 'sweipe-widgets-for-elementor' ),
					'accordion' => esc_html__( 'One panel per column', 'sweipe-widgets-for-elementor' ),
				),
				'default'     => 'auto',
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'accordion_summary_row',
			array(
				'label'       => esc_html__( 'Panel summary row', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 20,
				'default'     => 1,
				'description' => esc_html__( 'Row shown beside the column name. 0 for none.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'mobile_layout' => 'accordion' ),
			)
		);

		$this->add_control(
			'value_marks',
			array(
				'label'        => esc_html__( 'Yes / no marks', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'description'  => esc_html__( 'A cell starting with yes or no becomes an icon.', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'included_icon',
			array(
				'label'     => esc_html__( 'Included icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array( 'value_marks' => 'yes' ),
				'default'   => array(
					'value'   => 'fas fa-check',
					'library' => 'fa-solid',
				),
			)
		);

		$this->add_control(
			'excluded_icon',
			array(
				'label'     => esc_html__( 'Excluded icon', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array( 'value_marks' => 'yes' ),
				'default'   => array(
					'value'   => 'fas fa-minus',
					'library' => 'fa-solid',
				),
			)
		);

		$this->add_control(
			'featured_column',
			array(
				'label'       => esc_html__( 'Recommended column', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 12,
				'description' => esc_html__( 'Column number to highlight. 0 for none.', 'sweipe-widgets-for-elementor' ),
				'default'     => 0,
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'featured_label',
			array(
				'label'     => esc_html__( 'Recommended label', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'featured_column!' => 0 ),
			)
		);

		$this->add_control(
			'on_dark',
			array(
				'label'        => esc_html__( 'On a dark background', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'description'  => esc_html__( 'Light text and hairlines for a table placed on a dark band.', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: table.
	 *
	 * @return void
	 */
	private function register_table_style_controls(): void {
		$this->start_controls_section(
			'section_table_style',
			array(
				'label' => esc_html__( 'Table', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'rule_color',
			array(
				'label'     => esc_html__( 'Hairline color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-rule: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'row_height',
			array(
				'label'      => esc_html__( 'Row height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 120,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table"] tbody td' => 'height: {{SIZE}}{{UNIT}}; vertical-align: middle;',
				),
			)
		);

		$this->add_responsive_control(
			'min_table_width',
			array(
				'label'       => esc_html__( 'Minimum width', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 0,
						'max' => 1400,
					),
				),
				'description' => esc_html__( 'Below this the table scrolls sideways.', 'sweipe-widgets-for-elementor' ),
				// A token, not `min-width` itself. Elementor's tablet breakpoint is
				// `max-width: 1024px`, so a tablet-only floor also reaches the phone —
				// where the stacked layout turns every cell into a row wider than the
				// screen. The stylesheet applies the token, and the stacked layout
				// declines it; a value set here can no longer break the phone.
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-min-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'mono',
			array(
				/* #412 (CR-travel-2). B5 has had a `mono` switch since #239 and B6 never did, so a
				 * demo composing a fare ledger and a fare TABLE from the same brief wrote
				 * `mono => true` on both and got it on one — accepted by the wrapper, stored by
				 * Elementor, emitted by nothing. Same name, same meaning, same token shape as
				 * `--sweipe-ledger-mono-family`; the family itself stays in the sheet so a demo
				 * that wants a specific face still goes through the typography sections. */
				'label'        => esc_html__( 'Monospaced figures', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Swaps the family for the whole grid. Cells are tabular either way.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'column_dividers',
			array(
				'label'        => esc_html__( 'Column dividers', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'cell_vertical_align',
			array(
				'label'     => esc_html__( 'Cell vertical align', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Default', 'sweipe-widgets-for-elementor' ),
					'top'    => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
					'middle' => esc_html__( 'Middle', 'sweipe-widgets-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"] td' => 'vertical-align: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'cell_padding',
			array(
				'label'      => esc_html__( 'Cell padding', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table"] td' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: header row.
	 *
	 * @return void
	 */
	private function register_header_style_controls(): void {
		$this->start_controls_section(
			'section_header_style',
			array(
				'label' => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		/* #478. Every colour control on this widget pointed at the TABLE, and on
		 * `accordion` the table is `display:none` below 767px — the phone view is the
		 * <details> panels, which no control could reach. fm-fintech set five colours for a
		 * light section and got a panel of near-white text on a near-white ground: the whole
		 * comparison, invisible on a phone, with the desktop table beside it looking correct.
		 * A column's header cell and its panel name are the same datum, so they take the
		 * same control rather than a second one nobody would know to set. */
		$this->add_color_control( 'header_color', esc_html__( 'Text color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] th, {{WRAPPER}} [data-panel-name]' );
		/* #564: `add_typography_section()` prefixes the wrapper once, to the whole string, so the
		 * phone-label half of this list was written unscoped (`[data-sweipe-widget="table"]
		 * td::before`) and reached every table on the page. The second half names the wrapper
		 * itself, as `header_color` above already did. */
		$this->add_typography_section( 'header', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] th, {{WRAPPER}} [data-sweipe-widget="table"] td::before' );

		$this->add_padding_control(
			'header_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="table"] th'
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'header_border',
				'selector' => '{{WRAPPER}} [data-sweipe-widget="table"] th',
			)
		);

		$this->add_control(
			'header_vertical_align',
			array(
				'label'     => esc_html__( 'Vertical align', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Default', 'sweipe-widgets-for-elementor' ),
					'top'    => esc_html__( 'Top', 'sweipe-widgets-for-elementor' ),
					'middle' => esc_html__( 'Middle', 'sweipe-widgets-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'sweipe-widgets-for-elementor' ),
				),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"] th' => 'vertical-align: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sticky_header',
			array(
				'label'        => esc_html__( 'Sticky header', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'description'  => esc_html__( 'Not combinable with a sideways scroller.', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
			)
		);

		$this->add_responsive_control(
			'sticky_offset',
			array(
				'label'       => esc_html__( 'Sticky offset', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array(
					'px' => array(
						'min' => 0,
						'max' => 200,
					),
				),
				'description' => esc_html__( 'Clear a sticky navbar.', 'sweipe-widgets-for-elementor' ),
				'condition'   => array( 'sticky_header' => 'yes' ),
				'selectors'   => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-sticky-top: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'sticky_background',
			array(
				'label'     => esc_html__( 'Sticky background', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'condition' => array( 'sticky_header' => 'yes' ),
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-sticky-bg: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'header_image_size',
			array(
				'label'      => esc_html__( 'Header image size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 200,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-header-img: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_border_radius_control(
			'header_image_radius',
			esc_html__( 'Header image radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="table"] th img'
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'header_image_border',
				'selector' => '{{WRAPPER}} [data-sweipe-widget="table"] th img',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: body cells.
	 *
	 * @return void
	 */
	private function register_cell_style_controls(): void {
		$this->start_controls_section(
			'section_cell_style',
			array(
				'label' => esc_html__( 'Cells', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		// #478: a cell's value is a cell's value, whether it is in the grid or in a panel row.
		$this->add_color_control( 'cell_color', esc_html__( 'Text color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td, {{WRAPPER}} [data-table-accordion] li' );
		$this->add_typography_section( 'cell', esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td' );
		$this->add_color_control( 'strong_color', esc_html__( 'Emphasised column color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-strong' );
		// #478: the panel lede is the featured row's value, rendered muted — same control.
		$this->add_color_control( 'muted_color', esc_html__( 'Muted column color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-muted, {{WRAPPER}} [data-panel-lede]' );
		$this->add_color_control( 'label_color', esc_html__( 'Label column color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-label' );
		/* FM-7 #348: per-column TYPOGRAPHY beside the per-column colours that already existed.
		 * Empty by default, so a table that names none of them renders exactly as it did — and
		 * per playbook §4b the look stays in the sheet rather than in a control default. */
		$this->add_typography_section( 'strong_cell', esc_html__( 'Emphasised column typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-strong' );
		$this->add_typography_section( 'label_cell', esc_html__( 'Label column typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-label' );
		$this->add_typography_section( 'muted_cell', esc_html__( 'Muted column typography', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td.sd-td-muted' );
		/* #478. It is called "Phone label color" and it only ever reached the STACK layout's
		 * `td::before`. In `accordion` the phone label is the `<b>` in a panel row, and the
		 * one demo that set this control had it silently do nothing. */
		$this->add_color_control( 'stacked_label_color', esc_html__( 'Phone label color', 'sweipe-widgets-for-elementor' ), '[data-sweipe-widget="table"] td::before, {{WRAPPER}} [data-table-accordion] li b' );
		$this->add_color_control( 'mark_included_color', esc_html__( 'Included mark color', 'sweipe-widgets-for-elementor' ), '[data-cell-mark="yes"]' );
		$this->add_color_control( 'mark_excluded_color', esc_html__( 'Excluded mark color', 'sweipe-widgets-for-elementor' ), '[data-cell-mark="no"]' );

		// Both flags, so the phone panel does not lose the recommendation the
		// desktop column advertises — one control, two places it can appear.
		$this->add_color_control( 'featured_label_color', esc_html__( 'Recommended label color', 'sweipe-widgets-for-elementor' ), '[data-col-flag], {{WRAPPER}} [data-panel-flag]' );

		$this->add_control(
			'featured_background',
			array(
				'label'     => esc_html__( 'Recommended column tint', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-featured-bg: {{VALUE}};',
				),
			)
		);

		/*
		 * FM-7 #349 (CR-fintech-4). SUBPAGES §3.3 specifies Ledger Dark's fee grid as "our
		 * column tinted #E7FFF7 with a 3px mint TOP BORDER", and the widget gave the tint and
		 * the flag label and nothing that drew the edge — so the demo shipped the tint alone
		 * on both the home page and /pricing/. The Pricing Table widget already has this
		 * shape (`featured_treatment => accent-rule`); this is the matching pair on the table.
		 */
		$this->add_control(
			'featured_edge_color',
			array(
				'label'     => esc_html__( 'Recommended column edge', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-featured-edge: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'featured_edge_width',
			array(
				'label'      => esc_html__( 'Recommended column edge width', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 8 ) ),
				'condition'  => array( 'featured_edge_color!' => '' ),
				'selectors'  => array(
					'{{WRAPPER}} [data-sweipe-widget="table"]' => '--sweipe-table-featured-edge-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Split a "one per line" textarea into trimmed cells (empty lines kept, so a
	 * blank cell in the middle of a row stays in its column).
	 *
	 * @param string $text Textarea value.
	 * @return array<int, string>
	 */
	private static function lines( string $text ): array {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		if ( '' === trim( $text ) ) {
			return array();
		}
		return array_map( 'trim', explode( "\n", rtrim( $text, "\n" ) ) );
	}

	/**
	 * Split a comma-separated per-column list.
	 *
	 * @param string $text Control value.
	 * @return array<int, string>
	 */
	private static function csv( string $text ): array {
		if ( '' === trim( $text ) ) {
			return array();
		}
		return array_map( 'trim', explode( ',', $text ) );
	}

	/**
	 * Swap a yes/no cell for its icon, leaving everything else alone.
	 *
	 * A leading mark followed by text ("yes 40 dB hybrid") keeps the text — that is the
	 * shape a spec sheet actually uses, and three demos hand-rolled it with their own
	 * span classes.
	 *
	 * @param string               $cell     Raw cell text.
	 * @param array<string, mixed> $settings Widget settings.
	 * @return string
	 */
	private static function mark( string $cell, array $settings ): string {
		$allowed = wp_kses_allowed_html( 'post' );
		$trim    = trim( wp_strip_all_tags( $cell ) );
		if ( '' === $trim ) {
			return '';
		}

		$parts = preg_split( '/\s+/', $trim, 2 );
		$first = strtolower( $parts[0] );
		$state = '';
		if ( in_array( $first, array( 'yes', 'y', 'true' ), true ) ) {
			$state = 'yes';
		} elseif ( in_array( $first, array( 'no', 'n', 'false' ), true ) ) {
			$state = 'no';
		}

		if ( '' === $state ) {
			return wp_kses( $cell, $allowed );
		}

		$icon = 'yes' === $state ? ( $settings['included_icon'] ?? array() ) : ( $settings['excluded_icon'] ?? array() );
		ob_start();
		Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
		$svg = ob_get_clean();

		$rest = isset( $parts[1] ) ? ' ' . wp_kses( $parts[1], $allowed ) : '';

		return '<span data-cell-mark="' . esc_attr( $state ) . '">' . $svg . '</span>'
			. '<span class="screen-reader-text">' . esc_html( 'yes' === $state ? __( 'Included', 'sweipe-widgets-for-elementor' ) : __( 'Not included', 'sweipe-widgets-for-elementor' ) ) . '</span>'
			. $rest;
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$head   = self::lines( (string) ( $settings['header_cells'] ?? '' ) );
		$labels = self::lines( (string) ( $settings['mobile_labels'] ?? '' ) );
		$labels = $labels ? $labels : $head;
		$styles = self::csv( (string) ( $settings['column_styles'] ?? '' ) );
		$widths = self::csv( (string) ( $settings['column_widths'] ?? '' ) );
		$rows   = is_array( $settings['rows'] ?? null ) ? $settings['rows'] : array();
		$mode   = (string) ( $settings['mobile_layout'] ?? 'auto' );
		$feat   = (int) ( $settings['featured_column'] ?? 0 );
		$marks  = 'yes' === ( $settings['value_marks'] ?? '' );

		$classes = array( 'sd-table' );
		if ( 'yes' === ( $settings['on_dark'] ?? '' ) ) {
			$classes[] = 'sd-table--light';
		}
		if ( 'yes' === ( $settings['mono'] ?? '' ) ) {
			$classes[] = 'sd-table--mono';
		}
		if ( 'stack' === $mode ) {
			$classes[] = 'sd-table--stack';
		} elseif ( 'scroll' === $mode ) {
			$classes[] = 'sd-table--scroll';
		} elseif ( 'flat' === $mode ) {
			$classes[] = 'sd-table--flat';
		} elseif ( 'accordion' === $mode ) {
			// Flat below the breakpoint too — the panels take over there, and letting the
			// automatic 3-column stacking also fire would render both views at once.
			$classes[] = 'sd-table--flat';
			$classes[] = 'sd-table--has-panels';
		}

		$allowed = wp_kses_allowed_html( 'post' );

		$attrs = '';
		if ( 'yes' === ( $settings['sticky_header'] ?? '' ) ) {
			$attrs .= ' data-sticky-header';
		}
		if ( 'yes' === ( $settings['column_dividers'] ?? '' ) ) {
			$attrs .= ' data-column-dividers';
		}
		// The sideways scroller is opt-in and mutually exclusive with a sticky header —
		// see the note in table.css. A min width is what actually needs one.
		// A min width set only at one breakpoint still needs the scroller — the responsive
		// control writes three separate values and the desktop one is often the empty 0.
		$needs_scroll = 'scroll' === $mode;
		foreach ( array( 'min_table_width', 'min_table_width_tablet', 'min_table_width_mobile' ) as $k ) {
			if ( ! empty( $settings[ $k ]['size'] ) ) {
				$needs_scroll = true;
			}
		}
		if ( $needs_scroll && 'yes' !== ( $settings['sticky_header'] ?? '' ) ) {
			$attrs .= ' data-scroll-x';
		}

		echo wp_kses( '<table data-sweipe-widget="table"' . $attrs . ' class="' . esc_attr( implode( ' ', $classes ) ) . '">', $allowed );

		// #594: a headless table had no cell to carry the widths; a colgroup carries them for both.
		if ( array_filter( $widths, static fn( $w ) => '' !== $w ) ) {
			echo '<colgroup>';
			foreach ( $widths as $w ) {
				echo '' !== $w ? '<col style="width:' . esc_attr( $w ) . '">' : '<col>';
			}
			echo '</colgroup>';
		}

		if ( $head ) {
			echo '<thead><tr>';
			foreach ( $head as $i => $h ) {
				$w    = isset( $widths[ $i ] ) && '' !== $widths[ $i ] ? ' style="width:' . esc_attr( $widths[ $i ] ) . '"' : '';
				$fc   = ( $feat > 0 && $i === $feat - 1 ) ? ' data-featured-col' : '';
				$flag = '';
				if ( $fc && ! empty( $settings['featured_label'] ) ) {
					$flag = '<span data-col-flag>' . esc_html( $settings['featured_label'] ) . '</span>';
				}
				echo wp_kses( '<th' . $w . $fc . '>' . $flag . wp_kses( $h, $allowed ) . '</th>', $allowed );
			}
			echo '</tr></thead>';
		}

		// A row written as "a\nb\n" (trailing empty cell) loses that cell to the textarea's
		// trailing newline, so every row is padded out to the widest one — an empty final
		// cell still gets its <td> and the columns stay aligned.
		$ncols = count( $head );
		foreach ( $rows as $row ) {
			$ncols = max( $ncols, count( self::lines( (string) ( $row['cells'] ?? '' ) ) ) );
		}

		echo '<tbody>';
		foreach ( $rows as $row ) {
			$type  = (string) ( $row['row_type'] ?? 'data' );
			$cells = self::lines( (string) ( $row['cells'] ?? '' ) );
			if ( 'spacer' === $type ) {
				echo '<tr data-row-type="spacer"><td colspan="' . esc_attr( (string) max( 1, $ncols ) ) . '"></td></tr>';
				continue;
			}
			if ( ! $cells ) {
				continue;
			}
			if ( count( $cells ) < $ncols ) {
				$cells = array_pad( $cells, $ncols, '' );
			}
			echo '<tr' . ( 'group' === $type ? ' data-row-type="group"' : '' ) . '>';
			foreach ( $cells as $i => $cell ) {
				$style = $styles[ $i ] ?? '';
				$class = '';
				if ( 'strong' === $style ) {
					$class = 'sd-td-strong';
				} elseif ( 'label' === $style ) {
					$class = 'sd-td-label';
				} elseif ( 'muted' === $style ) {
					$class = 'sd-td-muted';
				} elseif ( 'url' === $style ) {
					$class = 'sd-td-url';
				}
				$label = wp_strip_all_tags( (string) ( $labels[ $i ] ?? '' ) );
				$value = $marks ? self::mark( $cell, $settings ) : wp_kses( $cell, $allowed );
				// A short value sits on one line beside its phone label; prose drops below it.
				$prose = mb_strlen( trim( wp_strip_all_tags( $cell ) ) ) > 40 ? ' is-prose' : ''; // #596: 40, not 60 — the row layout leaves ~28 characters beside the label at 390.
				$fc    = ( $feat > 0 && $i === $feat - 1 ) ? ' data-featured-col' : '';
				echo wp_kses( '<td class="' . esc_attr( $class ) . '"' . $fc . ' data-label="' . esc_attr( $label ) . '"><span class="sd-td-v' . esc_attr( $prose ) . '">' . $value . '</span></td>', $allowed );
			}
			echo '</tr>';
		}
		echo '</tbody></table>';

		if ( 'accordion' === $mode ) {
			$this->render_accordion( $head, $rows, $ncols, $settings );
		}
	}

	/**
	 * The phone view for `accordion`: one <details> per column, built from the same rows.
	 *
	 * This does put the values in the DOM twice — the table for the grid view, the panels
	 * for the phone view, one hidden by a media query. That is the cost of the layout, and
	 * it is strictly better than what it replaces: a demo that shipped the whole pricing
	 * section twice in its own spec, two sources of truth that could drift.
	 *
	 * @param array<int, string>               $head     Header cells.
	 * @param array<int, array<string, mixed>> $rows     Row repeater.
	 * @param int                              $ncols    Column count.
	 * @param array<string, mixed>             $settings Widget settings.
	 * @return void
	 */
	private function render_accordion( array $head, array $rows, int $ncols, array $settings ): void {
		if ( $ncols < 2 ) {
			return;
		}

		$allowed = wp_kses_allowed_html( 'post' );
		$feat    = (int) ( $settings['featured_column'] ?? 0 );
		$sumrow  = (int) ( $settings['accordion_summary_row'] ?? 1 );
		$marks   = 'yes' === ( $settings['value_marks'] ?? '' );

		// Column order: the recommended one leads. That requirement is why this layout
		// exists, and doing it here means no demo has to reorder anything by hand.
		$cols = range( 1, $ncols - 1 );
		if ( $feat > 1 ) {
			$cols = array_values( array_diff( $cols, array( $feat - 1 ) ) );
			array_unshift( $cols, $feat - 1 );
		}

		// Data rows only, in order, so a group heading keeps its place inside each panel.
		$body = array();
		foreach ( $rows as $row ) {
			$type = (string) ( $row['row_type'] ?? 'data' );
			if ( 'spacer' === $type ) {
				continue;
			}
			$cells = self::lines( (string) ( $row['cells'] ?? '' ) );
			if ( ! $cells ) {
				continue;
			}
			$body[] = array(
				'type'  => $type,
				'cells' => array_pad( $cells, $ncols, '' ),
			);
		}

		echo '<div data-table-accordion>';
		foreach ( $cols as $c ) {
			$open    = ( $cols[0] === $c ) ? ' open' : '';
			$name    = isset( $head[ $c ] ) ? wp_kses( $head[ $c ], $allowed ) : '';
			$summary = '';
			if ( $sumrow > 0 && isset( $body[ $sumrow - 1 ] ) && 'data' === $body[ $sumrow - 1 ]['type'] ) {
				/* #494: the promoted row is the only one whose LABEL was never printed. The
				 * panel read "Ledger · BEST PRICE · 0.4%" and the reader had no way to know
				 * 0.4% was the spending-abroad rate — the row is lifted into the summary and
				 * then skipped in the list below, so `cells[0]` appeared nowhere on a phone.
				 * Every other row prints its label; this one has to as well. */
				$sumlabel = trim( wp_strip_all_tags( (string) $body[ $sumrow - 1 ]['cells'][0] ) );
				$summary  = '<span data-panel-lede>';
				if ( '' !== $sumlabel ) {
					$summary .= '<span data-panel-lede-label>' . esc_html( $sumlabel ) . '</span>';
				}
				// #577: the lifted value takes the same yes/no mark as the rows below it, or the
				// closed panels read "yes" while the open one showed a tick.
				$sumvalue = $marks ? self::mark( $body[ $sumrow - 1 ]['cells'][ $c ], $settings ) : wp_kses( $body[ $sumrow - 1 ]['cells'][ $c ], $allowed );
				$summary .= '<span data-panel-lede-value>' . $sumvalue . '</span></span>';
			}
			if ( $feat > 1 && $feat - 1 === $c && ! empty( $settings['featured_label'] ) ) {
				$name .= '<span data-panel-flag>' . esc_html( $settings['featured_label'] ) . '</span>';
			}

			echo wp_kses( '<details' . $open . '><summary><span data-panel-name>' . $name . '</span>' . $summary . '</summary><ul>', $allowed );

			foreach ( $body as $i => $r ) {
				if ( $sumrow > 0 && $i === $sumrow - 1 ) {
					continue;
				}
				$label = wp_kses( $r['cells'][0], $allowed );
				if ( 'group' === $r['type'] ) {
					echo wp_kses( '<li data-row-type="group">' . $label . '</li>', $allowed );
					continue;
				}
				$value = $marks ? self::mark( $r['cells'][ $c ], $settings ) : wp_kses( $r['cells'][ $c ], $allowed );
				if ( '' === trim( wp_strip_all_tags( $value ) ) && '' === trim( $value ) ) {
					continue;
				}
				echo wp_kses( '<li><b>' . $label . '</b><span>' . $value . '</span></li>', $allowed );
			}

			echo '</ul></details>';
		}
		echo '</div>';
	}
}
