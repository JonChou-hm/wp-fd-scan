<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/Data_Table_Csv.php';

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Icons_Manager;
use Elementor\Repeater;

/**
 * Data Table — a real, accessible <table> with sorting, live search, pagination, CSV import/export,
 * three data sources (manual cells, pasted CSV, Media Library CSV) and three responsive modes.
 *
 * Rendering is server-side (the editor preview uses the server render, there is no JS template because the
 * CSV parsing / number / date formatting live in PHP). Interactions are added by assets/src/widgets/xtra-data-table.
 */
class Data_Table extends \Elementor\Widget_Base {

	const MAX_ROWS = 2000;
	const MAX_COLS = 24;

	/**
	 * Image size used by image cells during the current render.
	 *
	 * @var string
	 */
	private $current_image_size = 'thumbnail';

	public function get_name(): string {
		return 'xtra-data-table';
	}

	public function get_title(): string {
		return esc_html__( 'Data Table', 'talindo-addons-for-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-table';
	}

	public function get_categories(): array {
		return array( 'xtra-general' );
	}

	public function get_keywords(): array {
		return array( 'table', 'data', 'csv', 'sort', 'search', 'pagination', 'pricing', 'comparison', 'spreadsheet', 'tabel', 'xtra' );
	}

	public function get_custom_help_url(): string {
		return 'https://xtra-addons.com/docs/data-table/';
	}

	public function get_script_depends(): array {
		return array( 'xtra-data-table' );
	}

	public function get_style_depends(): array {
		return array( 'xtra-data-table', 'xtra-base' );
	}

	public function has_widget_inner_wrapper(): bool {
		return false;
	}

	protected function is_dynamic_content(): bool {
		return false;
	}

	protected function register_controls(): void {
		$this->register_content_controls();
		$this->register_style_controls();
	}

	/* ------------------------------------------------------------------ *
	 * Content controls
	 * ------------------------------------------------------------------ */

	private function register_content_controls(): void {
		$this->register_content_table();
		$this->register_content_columns();
		$this->register_content_data();
		$this->register_content_values();
		$this->register_content_features();
		$this->register_content_responsive();
		$this->register_content_labels();
	}

	private function register_content_table(): void {
		$this->start_controls_section(
			'section_table',
			array(
				'label' => esc_html__( 'Table', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'caption_text',
			array(
				'label'       => esc_html__( 'Caption / Table Title', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Hosting & domain packages', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'description' => esc_html__( 'Rendered as the real <caption> of the table and used as its accessible name.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'caption_mode',
			array(
				'label'   => esc_html__( 'Caption Display', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'visible',
				'options' => array(
					'visible' => esc_html__( 'Visible', 'talindo-addons-for-elementor' ),
					'hidden'  => esc_html__( 'Visually hidden (screen readers only)', 'talindo-addons-for-elementor' ),
					'none'    => esc_html__( 'No caption (use as aria-label)', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'caption_side',
			array(
				'label'     => esc_html__( 'Caption Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'top',
				'options'   => array(
					'top'    => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'bottom' => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__caption' => 'caption-side: {{VALUE}};' ),
				'condition' => array( 'caption_mode' => 'visible' ),
			)
		);

		$this->add_control(
			'first_col_header',
			array(
				'label'        => esc_html__( 'First Column as Row Header', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
				'description'  => esc_html__( 'Uses <th scope="row"> for the first cell of every row (better for screen readers).', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'freeze_first_col',
			array(
				'label'        => esc_html__( 'Freeze First Column', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'Keeps the row header column pinned while the table scrolls sideways (Horizontal scroll mode).', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'first_col_header' => 'yes' ),
			)
		);

		$this->add_control(
			'zebra',
			array(
				'label'        => esc_html__( 'Zebra Rows', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'row_hover',
			array(
				'label'        => esc_html__( 'Highlight Row on Hover', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'column_highlight',
			array(
				'label'        => esc_html__( 'Highlight Column on Hover', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'sticky_header',
			array(
				'label'        => esc_html__( 'Sticky Header', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => esc_html__( 'The header stays visible while the table body scrolls inside its box. Set a body height below.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_responsive_control(
			'body_max_height',
			array(
				'label'      => esc_html__( 'Table Body Max Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 120,
						'max' => 1200,
					),
					'vh' => array(
						'min' => 10,
						'max' => 100,
					),
					'em' => array(
						'min' => 8,
						'max' => 80,
					),
				),
				'default'    => array(
					'size' => 420,
					'unit' => 'px',
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table--sticky .xtra-data-table__scroll' => 'max-height: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'sticky_header' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_content_columns(): void {
		$this->start_controls_section(
			'section_columns',
			array(
				'label' => esc_html__( 'Columns', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'columns_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Define the header and behaviour of each column. Manual cells and CSV columns are matched to these columns by position. With a CSV source, extra CSV columns are added automatically.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'col_header',
			array(
				'label'       => esc_html__( 'Header', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Column', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
			)
		);

		$repeater->add_control(
			'col_icon',
			array(
				'label'       => esc_html__( 'Header Icon', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
			)
		);

		$repeater->add_control(
			'col_type',
			array(
				'label'       => esc_html__( 'Data Type', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'text',
				'options'     => array(
					'text'     => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'number'   => esc_html__( 'Number', 'talindo-addons-for-elementor' ),
					'currency' => esc_html__( 'Currency', 'talindo-addons-for-elementor' ),
					'date'     => esc_html__( 'Date', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Controls sorting (numeric / date aware) and formatting.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'col_sortable',
			array(
				'label'        => esc_html__( 'Sortable', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$repeater->add_control(
			'col_align',
			array(
				'label'   => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => esc_html__( 'Auto (numbers to the end)', 'talindo-addons-for-elementor' ),
					'start'  => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
					'center' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'end'    => esc_html__( 'End', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$repeater->add_control(
			'col_width',
			array(
				'label'       => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'e.g. 120px or 25%', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Optional. Number with px, %, em, rem, vw or ch.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'col_nowrap',
			array(
				'label'        => esc_html__( 'No Text Wrapping', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'col_prefix',
			array(
				'label'       => esc_html__( 'Prefix', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'e.g. $', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'Currency columns fall back to the currency symbol set under "Numbers, Currency & Dates".', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'col_type' => array( 'number', 'currency' ) ),
			)
		);

		$repeater->add_control(
			'col_suffix',
			array(
				'label'       => esc_html__( 'Suffix', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_html__( 'e.g. %, km', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'col_type' => array( 'number', 'currency' ) ),
			)
		);

		$repeater->add_control(
			'col_display',
			array(
				'label'       => esc_html__( 'CSV Cell Display', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'plain',
				'separator'   => 'before',
				'options'     => array(
					'plain' => esc_html__( 'Plain text', 'talindo-addons-for-elementor' ),
					'badge' => esc_html__( 'Status badge', 'talindo-addons-for-elementor' ),
					'link'  => esc_html__( 'Link (URL or "Label|URL")', 'talindo-addons-for-elementor' ),
					'image' => esc_html__( 'Image (URL)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Only used with the CSV data sources. Manual cells choose their own content type.', 'talindo-addons-for-elementor' ),
			)
		);

		$repeater->add_control(
			'col_badge_map',
			array(
				'label'       => esc_html__( 'Badge Status Map', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 4,
				'placeholder' => "lunas|success\nmenunggu|warning\ngagal|danger",
				'description' => esc_html__( 'One "value|status" per line. Status: success, warning, danger, info or neutral. Unmapped values are detected from common words (active, pending, failed, lunas, menunggu, gagal…).', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'col_display' => 'badge' ),
			)
		);

		$repeater->add_control(
			'col_hide',
			array(
				'label'       => esc_html__( 'Hide Column On', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'none',
				'separator'   => 'before',
				'options'     => array(
					'none'   => esc_html__( 'Never', 'talindo-addons-for-elementor' ),
					'mobile' => esc_html__( 'Mobile (hide on mobile)', 'talindo-addons-for-elementor' ),
					'tablet' => esc_html__( 'Tablet and mobile', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Hides this column (header and cells) on small screens in every Responsive Mode. Mobile = up to 767px, tablet = up to 1024px.', 'talindo-addons-for-elementor' ),
			)
		);

		$columns = array(
			array(
				'col_header'   => esc_html__( 'Package', 'talindo-addons-for-elementor' ),
				'col_type'     => 'text',
				'col_sortable' => 'yes',
			),
			array(
				'col_header'   => esc_html__( 'Status', 'talindo-addons-for-elementor' ),
				'col_type'     => 'text',
				'col_sortable' => 'yes',
			),
			array(
				'col_header'   => esc_html__( 'Users', 'talindo-addons-for-elementor' ),
				'col_type'     => 'number',
				'col_sortable' => 'yes',
				'col_hide'     => 'mobile',
			),
			array(
				'col_header'   => esc_html__( 'Price / month', 'talindo-addons-for-elementor' ),
				'col_type'     => 'currency',
				'col_sortable' => 'yes',
				'col_nowrap'   => 'yes',
			),
			array(
				'col_header'   => esc_html__( 'Updated', 'talindo-addons-for-elementor' ),
				'col_type'     => 'date',
				'col_sortable' => 'yes',
				'col_hide'     => 'tablet',
			),
		);

		$this->add_control(
			'columns',
			array(
				'label'       => esc_html__( 'Columns', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => $columns,
				'title_field' => '{{ col_header }} <small>· {{ col_type }}</small>',
				'prevent_empty' => false,
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Default demo cells: 6 rows x 5 columns.
	 *
	 * @return array<int, array<string,string>>
	 */
	private function default_cells(): array {
		$rows = array(
			array( esc_html__( 'Hosting Starter', 'talindo-addons-for-elementor' ), esc_html__( 'Active', 'talindo-addons-for-elementor' ), 'success', '1250', '49000', '2026-09-14' ),
			array( esc_html__( 'Hosting Business', 'talindo-addons-for-elementor' ), esc_html__( 'Active', 'talindo-addons-for-elementor' ), 'success', '820', '129000', '2026-10-02' ),
			array( esc_html__( 'Cloud VPS S', 'talindo-addons-for-elementor' ), esc_html__( 'Pending', 'talindo-addons-for-elementor' ), 'warning', '310', '249000', '2026-10-21' ),
			array( esc_html__( 'Cloud VPS M', 'talindo-addons-for-elementor' ), esc_html__( 'Active', 'talindo-addons-for-elementor' ), 'success', '205', '449000', '2026-08-30' ),
			array( esc_html__( 'Domain .co.id', 'talindo-addons-for-elementor' ), esc_html__( 'Maintenance', 'talindo-addons-for-elementor' ), 'info', '2640', '285000', '2026-07-18' ),
			array( esc_html__( 'Email Pro', 'talindo-addons-for-elementor' ), esc_html__( 'Cancelled', 'talindo-addons-for-elementor' ), 'danger', '95', '35000', '2026-06-05' ),
		);

		$cells = array();
		foreach ( $rows as $row ) {
			$cells[] = array(
				'cell_new_row' => 'yes',
				'cell_kind'    => 'text',
				'cell_text'    => $row[0],
			);
			$cells[] = array(
				'cell_kind'   => 'badge',
				'cell_text'   => $row[1],
				'cell_status' => $row[2],
			);
			$cells[] = array(
				'cell_kind' => 'text',
				'cell_text' => $row[3],
			);
			$cells[] = array(
				'cell_kind' => 'text',
				'cell_text' => $row[4],
			);
			$cells[] = array(
				'cell_kind' => 'text',
				'cell_text' => $row[5],
			);
		}

		return $cells;
	}

	private function register_content_data(): void {
		$this->start_controls_section(
			'section_data',
			array(
				'label' => esc_html__( 'Data', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'source',
			array(
				'label'   => esc_html__( 'Data Source', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'manual',
				'options' => array(
					'manual'    => esc_html__( 'Manual cells', 'talindo-addons-for-elementor' ),
					'csv'       => esc_html__( 'Pasted CSV', 'talindo-addons-for-elementor' ),
					'csv_media' => esc_html__( 'CSV file from Media Library', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'row_mode',
			array(
				'label'       => esc_html__( 'Row Layout', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'marker',
				'options'     => array(
					'marker' => esc_html__( 'Mark the first cell of each row', 'talindo-addons-for-elementor' ),
					'auto'   => esc_html__( 'Automatic (one row per N cells)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Marker: switch "Start new row" on the first cell of every row. Automatic: a new row starts after as many cells as there are columns.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'source' => 'manual' ),
			)
		);

		$cell = new Repeater();

		$cell->add_control(
			'cell_new_row',
			array(
				'label'        => esc_html__( 'Start New Row', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$cell->add_control(
			'cell_kind',
			array(
				'label'   => esc_html__( 'Content Type', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'text',
				'options' => array(
					'text'  => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
					'rich'  => esc_html__( 'Rich text', 'talindo-addons-for-elementor' ),
					'icon'  => esc_html__( 'Icon (+ optional text)', 'talindo-addons-for-elementor' ),
					'image' => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
					'link'  => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
					'badge' => esc_html__( 'Badge / status pill', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$cell->add_control(
			'cell_text',
			array(
				'label'       => esc_html__( 'Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'dynamic'     => array( 'active' => true ),
				'condition'   => array( 'cell_kind' => array( 'text', 'icon', 'link', 'badge' ) ),
			)
		);

		$cell->add_control(
			'cell_rich',
			array(
				'label'     => esc_html__( 'Content', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::WYSIWYG,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'cell_kind' => 'rich' ),
			)
		);

		$cell->add_control(
			'cell_icon',
			array(
				'label'     => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::ICONS,
				'condition' => array( 'cell_kind' => array( 'text', 'icon', 'link', 'badge' ) ),
			)
		);

		$cell->add_control(
			'cell_image',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::MEDIA,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'cell_kind' => 'image' ),
			)
		);

		$cell->add_control(
			'cell_alt',
			array(
				'label'       => esc_html__( 'Alt Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'label_block' => true,
				'description' => esc_html__( 'Describes the image for screen readers and is searchable. Leave empty to use the Media Library alt text.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'cell_kind' => 'image' ),
			)
		);

		$cell->add_control(
			'cell_link',
			array(
				'label'     => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::URL,
				'dynamic'   => array( 'active' => true ),
				'condition' => array( 'cell_kind' => array( 'icon', 'image', 'link', 'badge' ) ),
			)
		);

		$cell->add_control(
			'cell_status',
			array(
				'label'     => esc_html__( 'Badge Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto',
				'options'   => array(
					'auto'    => esc_html__( 'Auto (detect from text)', 'talindo-addons-for-elementor' ),
					'success' => esc_html__( 'Success', 'talindo-addons-for-elementor' ),
					'warning' => esc_html__( 'Warning', 'talindo-addons-for-elementor' ),
					'danger'  => esc_html__( 'Danger', 'talindo-addons-for-elementor' ),
					'info'    => esc_html__( 'Info', 'talindo-addons-for-elementor' ),
					'neutral' => esc_html__( 'Neutral', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'cell_kind' => 'badge' ),
			)
		);

		$cell->add_control(
			'cell_sort',
			array(
				'label'       => esc_html__( 'Sort Value (optional)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'separator'   => 'before',
				'description' => esc_html__( 'Override what the column sorts by, e.g. 49 for a cell that shows "From $49 / mo".', 'talindo-addons-for-elementor' ),
			)
		);

		$cell->add_control(
			'cell_align',
			array(
				'label'   => esc_html__( 'Alignment Override', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''       => esc_html__( 'Column default', 'talindo-addons-for-elementor' ),
					'start'  => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
					'center' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
					'end'    => esc_html__( 'End', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'cells',
			array(
				'label'         => esc_html__( 'Cells', 'talindo-addons-for-elementor' ),
				'type'          => Controls_Manager::REPEATER,
				'fields'        => $cell->get_controls(),
				'default'       => $this->default_cells(),
				'title_field'   => '<# var t = cell_text || cell_kind; #>{{ cell_new_row === "yes" ? "▶ " : "" }}{{ t }} <small>({{ cell_kind }})</small>',
				'prevent_empty' => false,
				'condition'     => array( 'source' => 'manual' ),
			)
		);

		$this->add_control(
			'csv_text',
			array(
				'label'       => esc_html__( 'CSV Data', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 12,
				'default'     => "Package,Status,Users,Price,Updated\nHosting Starter,Active,1250,49000,2026-09-14\nHosting Business,Active,820,129000,2026-10-02\nCloud VPS S,Pending,310,249000,2026-10-21",
				'placeholder' => "Name,Status,Price\nAlpha,Active,49000",
				'description' => esc_html__( 'Paste CSV text. Quotes, multi-line cells and a UTF-8 BOM are supported. Cell HTML is sanitised like post content. Up to 2000 rows and 24 columns.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'source' => 'csv' ),
			)
		);

		$this->add_control(
			'csv_file',
			array(
				'label'       => esc_html__( 'CSV File', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::MEDIA,
				'media_types' => array( 'text/csv', 'application/csv', 'application/vnd.ms-excel' ),
				'description' => esc_html__( 'Choose a .csv file from the Media Library (max 2 MB). Only files in the uploads folder are read.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'source' => 'csv_media' ),
			)
		);

		$this->add_control(
			'csv_header',
			array(
				'label'        => esc_html__( 'First Line Is the Header', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'On: header texts come from the first CSV line. Off: header texts come from the Columns list.', 'talindo-addons-for-elementor' ),
				'condition'    => array( 'source' => array( 'csv', 'csv_media' ) ),
			)
		);

		$this->add_control(
			'csv_delimiter',
			array(
				'label'     => esc_html__( 'Delimiter', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto',
				'options'   => array(
					'auto'      => esc_html__( 'Auto-detect', 'talindo-addons-for-elementor' ),
					'comma'     => esc_html__( 'Comma ( , )', 'talindo-addons-for-elementor' ),
					'semicolon' => esc_html__( 'Semicolon ( ; )', 'talindo-addons-for-elementor' ),
					'tab'       => esc_html__( 'Tab', 'talindo-addons-for-elementor' ),
					'pipe'      => esc_html__( 'Pipe ( | )', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'source' => array( 'csv', 'csv_media' ) ),
			)
		);

		$this->add_control(
			'row_limit',
			array(
				'label'       => esc_html__( 'Maximum Rows', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => self::MAX_ROWS,
				'step'        => 1,
				'default'     => 500,
				'separator'   => 'before',
				'description' => esc_html__( 'Rows beyond this limit are ignored (hard cap 2000) to keep the page fast.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'image_size',
			array(
				'label'     => esc_html__( 'Image Size (image cells)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'thumbnail',
				'options'   => array(
					'thumbnail' => esc_html__( 'Thumbnail', 'talindo-addons-for-elementor' ),
					'medium'    => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'large'     => esc_html__( 'Large', 'talindo-addons-for-elementor' ),
					'full'      => esc_html__( 'Full', 'talindo-addons-for-elementor' ),
				),
				'condition' => array( 'source' => 'manual' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_content_values(): void {
		$this->start_controls_section(
			'section_values',
			array(
				'label' => esc_html__( 'Numbers, Currency & Dates', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'number_input',
			array(
				'label'       => esc_html__( 'Numbers in the Data Are Written As', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'auto',
				'options'     => array(
					'auto' => esc_html__( 'Auto-detect', 'talindo-addons-for-elementor' ),
					'us'   => esc_html__( '1,234.56 (comma thousands, dot decimal)', 'talindo-addons-for-elementor' ),
					'id'   => esc_html__( '1.234,56 (dot thousands, comma decimal)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Auto-detect reads a lone "1.500" as one thousand five hundred. Pick a format if your data has decimals with three digits.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'decimals_mode',
			array(
				'label'   => esc_html__( 'Decimals', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'  => esc_html__( 'As written in the data', 'talindo-addons-for-elementor' ),
					'fixed' => esc_html__( 'Fixed number', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'decimals',
			array(
				'label'     => esc_html__( 'Decimal Places', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'max'       => 6,
				'step'      => 1,
				'default'   => 0,
				'condition' => array( 'decimals_mode' => 'fixed' ),
			)
		);

		$this->add_control(
			'thousand_sep',
			array(
				'label'   => esc_html__( 'Thousands Separator', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'dot',
				'options' => array(
					'dot'   => esc_html__( 'Dot ( 1.234 )', 'talindo-addons-for-elementor' ),
					'comma' => esc_html__( 'Comma ( 1,234 )', 'talindo-addons-for-elementor' ),
					'space' => esc_html__( 'Space ( 1 234 )', 'talindo-addons-for-elementor' ),
					'none'  => esc_html__( 'None ( 1234 )', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'decimal_sep',
			array(
				'label'   => esc_html__( 'Decimal Separator', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'comma',
				'options' => array(
					'comma' => esc_html__( 'Comma ( 1,5 )', 'talindo-addons-for-elementor' ),
					'dot'   => esc_html__( 'Dot ( 1.5 )', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'currency_prefix',
			array(
				'label'       => esc_html__( 'Currency Prefix', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '$',
				'separator'   => 'before',
				'description' => esc_html__( 'Shown before values in Currency columns, e.g. "$", "€", "USD ".', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'currency_suffix',
			array(
				'label'       => esc_html__( 'Currency Suffix', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'description' => esc_html__( 'Optional, shown after the value, e.g. " IDR".', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'date_display',
			array(
				'label'     => esc_html__( 'Date Display', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'custom',
				'separator' => 'before',
				'options'   => array(
					'original' => esc_html__( 'As written in the data', 'talindo-addons-for-elementor' ),
					'site'     => esc_html__( 'Site date format (Settings > General)', 'talindo-addons-for-elementor' ),
					'custom'   => esc_html__( 'Custom format', 'talindo-addons-for-elementor' ),
				),
			)
		);

		$this->add_control(
			'date_format',
			array(
				'label'       => esc_html__( 'Custom Date Format', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => 'j M Y',
				'description' => esc_html__( 'PHP date format. Month and day names follow the site language (e.g. "j F Y" gives "14 September 2026"). Day-first dates like 14/09/2026 and month names like "14 March 2026" are understood.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'date_display' => 'custom' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_content_features(): void {
		$this->start_controls_section(
			'section_features',
			array(
				'label' => esc_html__( 'Search, Sort & Pagination', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'enable_sort',
			array(
				'label'        => esc_html__( 'Click-to-Sort', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Sortable columns get a keyboard-operable button with aria-sort. Numbers and dates sort by value, text sorts with locale-aware natural order.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'default_sort_col',
			array(
				'label'       => esc_html__( 'Initial Sort Column', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => self::MAX_COLS,
				'step'        => 1,
				'default'     => 0,
				'description' => esc_html__( 'Column number (1 = first). 0 keeps the original order.', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'enable_sort' => 'yes' ),
			)
		);

		$this->add_control(
			'default_sort_dir',
			array(
				'label'     => esc_html__( 'Initial Direction', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'asc',
				'options'   => array(
					'asc'  => esc_html__( 'Ascending', 'talindo-addons-for-elementor' ),
					'desc' => esc_html__( 'Descending', 'talindo-addons-for-elementor' ),
				),
				'condition' => array(
					'enable_sort'      => 'yes',
					'default_sort_col!' => 0,
				),
			)
		);

		$this->add_control(
			'show_search',
			array(
				'label'        => esc_html__( 'Search Box', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'search_placeholder',
			array(
				'label'       => esc_html__( 'Search Placeholder', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Search table…', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'condition'   => array( 'show_search' => 'yes' ),
			)
		);

		$this->add_control(
			'search_highlight',
			array(
				'label'        => esc_html__( 'Highlight Matches', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_search' => 'yes' ),
			)
		);

		$this->add_control(
			'search_debounce',
			array(
				'label'       => esc_html__( 'Search Delay (ms)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 1500,
				'step'        => 50,
				'default'     => 200,
				'description' => esc_html__( 'Waits this long after typing before filtering (keeps big tables smooth).', 'talindo-addons-for-elementor' ),
				'condition'   => array( 'show_search' => 'yes' ),
			)
		);

		$this->add_control(
			'enable_pagination',
			array(
				'label'        => esc_html__( 'Pagination', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'rows_per_page',
			array(
				'label'     => esc_html__( 'Rows Per Page', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 500,
				'step'      => 1,
				'default'   => 5,
				'condition' => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->add_control(
			'show_per_page',
			array(
				'label'        => esc_html__( 'Rows-per-Page Selector', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->add_control(
			'per_page_options',
			array(
				'label'       => esc_html__( 'Selector Options', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '5, 10, 25, 50, All',
				'description' => esc_html__( 'Comma-separated numbers; write "All" to add a show-everything option.', 'talindo-addons-for-elementor' ),
				'condition'   => array(
					'enable_pagination' => 'yes',
					'show_per_page'     => 'yes',
				),
			)
		);

		$this->add_control(
			'perpage_position',
			array(
				'label'     => esc_html__( 'Selector Position', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'toolbar',
				'options'   => array(
					'toolbar' => esc_html__( 'Top toolbar', 'talindo-addons-for-elementor' ),
					'footer'  => esc_html__( 'Footer', 'talindo-addons-for-elementor' ),
				),
				'condition' => array(
					'enable_pagination' => 'yes',
					'show_per_page'     => 'yes',
				),
			)
		);

		$this->add_control(
			'show_counter',
			array(
				'label'        => esc_html__( 'Result Counter', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'e.g. "Showing 1–5 of 57".', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'export_csv',
			array(
				'label'        => esc_html__( 'CSV Export Button', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'separator'    => 'before',
				'description'  => esc_html__( 'Downloads the rows currently matching the search, in the current sort order, entirely in the browser.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'export_label',
			array(
				'label'     => esc_html__( 'Button Label', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Export CSV', 'talindo-addons-for-elementor' ),
				'condition' => array( 'export_csv' => 'yes' ),
			)
		);

		$this->add_control(
			'export_filename',
			array(
				'label'     => esc_html__( 'File Name', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => 'table-export',
				'condition' => array( 'export_csv' => 'yes' ),
			)
		);

		$this->add_control(
			'export_delimiter',
			array(
				'label'       => esc_html__( 'Export Delimiter', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'comma',
				'options'     => array(
					'comma'     => esc_html__( 'Comma ( , )', 'talindo-addons-for-elementor' ),
					'semicolon' => esc_html__( 'Semicolon ( ; ) — Excel in many European locales', 'talindo-addons-for-elementor' ),
					'tab'       => esc_html__( 'Tab', 'talindo-addons-for-elementor' ),
				),
				'condition'   => array( 'export_csv' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function register_content_responsive(): void {
		$this->start_controls_section(
			'section_responsive',
			array(
				'label' => esc_html__( 'Responsive', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'responsive_mode',
			array(
				'label'       => esc_html__( 'Responsive Mode', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'scroll',
				'options'     => array(
					'scroll' => esc_html__( 'Horizontal scroll (with shadow hints)', 'talindo-addons-for-elementor' ),
					'cards'  => esc_html__( 'Stacked cards on mobile', 'talindo-addons-for-elementor' ),
					'hide'   => esc_html__( 'Fit screen (no minimum width)', 'talindo-addons-for-elementor' ),
				),
				'description' => esc_html__( 'Cards show each cell with its column label. The table always scrolls inside its own box instead of widening the page. Columns can be hidden on small screens with "Hide Column On" in the column list, in any mode.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'scroll_shadows',
			array(
				'label'        => esc_html__( 'Scroll Shadow Hints', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'responsive_mode' => 'scroll' ),
			)
		);

		$this->add_responsive_control(
			'min_table_width',
			array(
				'label'      => esc_html__( 'Minimum Table Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px'  => array(
						'min' => 200,
						'max' => 1600,
					),
					'em'  => array(
						'min' => 10,
						'max' => 100,
					),
					'rem' => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table--resp-scroll .xtra-data-table__table' => 'min-width: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'responsive_mode' => 'scroll' ),
			)
		);

		$this->add_control(
			'mobile_sort_select',
			array(
				'label'        => esc_html__( 'Sort Dropdown on Mobile Cards', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'The header row is hidden in card mode, so a "Sort by" dropdown takes its place.', 'talindo-addons-for-elementor' ),
				'condition'    => array(
					'responsive_mode' => 'cards',
					'enable_sort'     => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_content_labels(): void {
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => esc_html__( 'Labels & Messages', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'counter_text',
			array(
				'label'       => esc_html__( 'Counter Text', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Showing {start}–{end} of {total}', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Placeholders: {start} {end} {total}.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'counter_filtered_text',
			array(
				'label'       => esc_html__( 'Counter Text (filtered)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Showing {start}–{end} of {total} (filtered from {all})', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Used while a search is active. Extra placeholder: {all} = rows before filtering.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'no_results_text',
			array(
				'label'       => esc_html__( 'No Results Message', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'No matching records found.', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'search_label',
			array(
				'label'       => esc_html__( 'Search Label (screen readers)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Search this table', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'per_page_label',
			array(
				'label'   => esc_html__( 'Rows-per-Page Label', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Rows per page', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'sort_label',
			array(
				'label'   => esc_html__( 'Mobile "Sort by" Label', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Sort by', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'prev_label',
			array(
				'label'   => esc_html__( 'Previous Button', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Previous', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'next_label',
			array(
				'label'   => esc_html__( 'Next Button', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'Next', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'all_label',
			array(
				'label'   => esc_html__( '"All" Option Label', 'talindo-addons-for-elementor' ),
				'type'    => Controls_Manager::TEXT,
				'default' => esc_html__( 'All', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'sort_original_label',
			array(
				'label'       => esc_html__( 'Original Order Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Original order', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'First option of the mobile sort dropdown; also announced to screen readers when sorting is reset.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'sort_asc_option',
			array(
				'label'       => esc_html__( 'Mobile Sort: Ascending Option', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( '{column} (A–Z, low to high)', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Placeholder: {column}.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'sort_desc_option',
			array(
				'label'       => esc_html__( 'Mobile Sort: Descending Option', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( '{column} (Z–A, high to low)', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'description' => esc_html__( 'Placeholder: {column}.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->add_control(
			'sr_heading',
			array(
				'label'     => esc_html__( 'Screen Reader Announcements', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'sr_sorted_asc',
			array(
				'label'       => esc_html__( 'Sorted Ascending', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Sorted by {column}, ascending', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'sr_sorted_desc',
			array(
				'label'       => esc_html__( 'Sorted Descending', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Sorted by {column}, descending', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'sr_results',
			array(
				'label'       => esc_html__( 'Search Results Count', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( '{total} results', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'sr_exported',
			array(
				'label'       => esc_html__( 'CSV Downloaded', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'CSV file downloaded', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'sr_page',
			array(
				'label'       => esc_html__( 'Page Button Label', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => esc_html__( 'Page {page}', 'talindo-addons-for-elementor' ),
				'label_block' => true,
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------ *
	 * Style controls
	 * ------------------------------------------------------------------ */

	/**
	 * Open a Style-tab section.
	 *
	 * @param string $id        Section id.
	 * @param string $label     Section label.
	 * @param array  $condition Optional section condition.
	 */
	private function style_section( string $id, string $label, array $condition = array() ): void {
		$args = array(
			'label' => $label,
			'tab'   => Controls_Manager::TAB_STYLE,
		);
		if ( $condition ) {
			$args['condition'] = $condition;
		}
		$this->start_controls_section( $id, $args );
	}

	/**
	 * Colour control that sets a CSS custom property on the table root (instant live preview).
	 *
	 * @param string $id    Control id.
	 * @param string $label Label.
	 * @param string $var   CSS variable name.
	 * @param array  $extra Extra control args.
	 */
	private function var_color( string $id, string $label, string $var, array $extra = array() ): void {
		$this->add_control(
			$id,
			array_merge(
				array(
					'label'     => $label,
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .xtra-data-table' => $var . ': {{VALUE}};' ),
				),
				$extra
			)
		);
	}

	/**
	 * Responsive padding control.
	 *
	 * @param string $id       Control id.
	 * @param string $selector Selector.
	 * @param string $label    Label.
	 * @param string $prop     CSS property (padding|margin).
	 */
	private function dims( string $id, string $selector, string $label, string $prop = 'padding' ): void {
		$this->add_responsive_control(
			$id,
			array(
				'label'      => $label,
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem', '%' ),
				'selectors'  => array( $selector => $prop . ': {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
	}

	/**
	 * Border radius control.
	 *
	 * @param string $id       Control id.
	 * @param string $selector Selector.
	 * @param string $label    Label.
	 */
	private function radius( string $id, string $selector, string $label = '' ): void {
		$this->add_responsive_control(
			$id,
			array(
				'label'      => '' !== $label ? $label : esc_html__( 'Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em', 'rem' ),
				'selectors'  => array( $selector => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
	}

	/**
	 * Shared styling for the search input, the selects and the export button.
	 *
	 * @param string $prefix         Control id prefix.
	 * @param string $selector       Element selector (without {{WRAPPER}}).
	 * @param string $state          Pseudo-class for the second tab (:focus or :hover).
	 * @param string $state_label    Label of the second tab.
	 */
	private function field_styles( string $prefix, string $selector, string $state, string $state_label ): void {
		$sel = '{{WRAPPER}} .xtra-data-table ' . $selector;

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => $prefix . '_typography',
				'selector' => $sel,
			)
		);

		$this->start_controls_tabs( $prefix . '_tabs' );

		$this->start_controls_tab(
			$prefix . '_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->add_control(
			$prefix . '_color',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			$prefix . '_bg',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $prefix . '_shadow',
				'selector' => $sel,
			)
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			$prefix . '_tab_state',
			array( 'label' => $state_label )
		);

		$this->add_control(
			$prefix . '_color_state',
			array(
				'label'     => esc_html__( 'Text Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel . $state => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			$prefix . '_bg_state',
			array(
				'label'     => esc_html__( 'Background', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel . $state => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			$prefix . '_border_state',
			array(
				'label'     => esc_html__( 'Border Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel . $state => 'border-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => $prefix . '_shadow_state',
				'selector' => $sel . $state,
			)
		);

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $prefix . '_border',
				'selector'  => $sel,
				'separator' => 'before',
			)
		);

		$this->radius( $prefix . '_radius', $sel );
		$this->dims( $prefix . '_padding', $sel, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			$prefix . '_transition',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1000,
						'step' => 10,
					),
				),
				'selectors'  => array( $sel => 'transition-duration: {{SIZE}}ms;' ),
			)
		);
	}

	private function register_style_controls(): void {
		$this->style_container();
		$this->style_toolbar();
		$this->style_caption();
		$this->style_header();
		$this->style_body();
		$this->style_rows();
		$this->style_borders();
		$this->style_badges();
		$this->style_media();
		$this->style_footer();
		$this->style_empty();
		$this->style_cards();
		$this->style_scroll();
	}

	private function style_container(): void {
		$sel = '{{WRAPPER}} .xtra-data-table .xtra-data-table__box';

		$this->style_section( 'section_style_box', esc_html__( 'Table Container', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'     => 'box_background',
				'types'    => array( 'classic', 'gradient' ),
				'selector' => $sel,
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'box_border',
				'selector'  => $sel,
				'separator' => 'before',
			)
		);

		$this->radius( 'box_radius', $sel );

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'box_shadow',
				'selector' => $sel,
			)
		);

		$this->add_responsive_control(
			'box_gap',
			array(
				'label'      => esc_html__( 'Space Between Toolbar, Table & Footer', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_toolbar(): void {
		$tb = '{{WRAPPER}} .xtra-data-table .xtra-data-table__toolbar';

		$this->style_section( 'section_style_toolbar', esc_html__( 'Toolbar', 'talindo-addons-for-elementor' ) );

		$this->add_responsive_control(
			'toolbar_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start'    => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'        => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'      => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
					'space-between' => array(
						'title' => esc_html__( 'Space between', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-stretch',
					),
				),
				'selectors' => array( $tb => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'toolbar_gap',
			array(
				'label'      => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( $tb => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'toolbar_background',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => $tb,
				'separator' => 'before',
			)
		);

		$this->dims( 'toolbar_padding', $tb, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );
		$this->radius( 'toolbar_radius', $tb );

		$this->end_controls_section();

		// Search.
		$this->style_section( 'section_style_search', esc_html__( 'Search Box', 'talindo-addons-for-elementor' ), array( 'show_search' => 'yes' ) );

		$this->add_responsive_control(
			'search_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 120,
						'max' => 700,
					),
					'%'  => array(
						'min' => 10,
						'max' => 100,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__search' => 'width: {{SIZE}}{{UNIT}}; max-width: 100%;' ),
			)
		);

		$this->field_styles( 'search', '.xtra-data-table__search-input', ':focus', esc_html__( 'Focus', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'search_placeholder_color',
			array(
				'label'     => esc_html__( 'Placeholder Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__search-input::placeholder' => 'color: {{VALUE}}; opacity: 1;' ),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'search_icon_color',
			array(
				'label'     => esc_html__( 'Icon Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__search-icon' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'search_icon_size',
			array(
				'label'      => esc_html__( 'Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 40,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__search-icon' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'search_mark_heading',
			array(
				'label'     => esc_html__( 'Match Highlight', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'search_highlight' => 'yes' ),
			)
		);

		$this->var_color(
			'search_mark_bg',
			esc_html__( 'Highlight Background', 'talindo-addons-for-elementor' ),
			'--xtra-dt-mark-bg',
			array( 'condition' => array( 'search_highlight' => 'yes' ) )
		);

		$this->var_color(
			'search_mark_color',
			esc_html__( 'Highlight Text', 'talindo-addons-for-elementor' ),
			'--xtra-dt-mark-color',
			array( 'condition' => array( 'search_highlight' => 'yes' ) )
		);

		$this->end_controls_section();

		// Selects.
		$this->style_section( 'section_style_select', esc_html__( 'Selects (Rows per page / Sort)', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'select_label_typography',
				'label'    => esc_html__( 'Label Typography', 'talindo-addons-for-elementor' ),
				'selector' => '{{WRAPPER}} .xtra-data-table .xtra-data-table__field-label',
			)
		);

		$this->add_control(
			'select_label_color',
			array(
				'label'     => esc_html__( 'Label Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__field-label' => 'color: {{VALUE}};' ),
			)
		);

		$this->field_styles( 'select', '.xtra-data-table__select', ':focus', esc_html__( 'Focus', 'talindo-addons-for-elementor' ) );

		$this->end_controls_section();

		// Export button.
		$this->style_section( 'section_style_export', esc_html__( 'Export Button', 'talindo-addons-for-elementor' ), array( 'export_csv' => 'yes' ) );

		$this->field_styles( 'export', '.xtra-data-table__export', ':hover', esc_html__( 'Hover', 'talindo-addons-for-elementor' ) );

		$this->add_responsive_control(
			'export_icon_gap',
			array(
				'label'      => esc_html__( 'Icon Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__export' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_caption(): void {
		$sel = '{{WRAPPER}} .xtra-data-table .xtra-data-table__caption';

		$this->style_section( 'section_style_caption', esc_html__( 'Caption', 'talindo-addons-for-elementor' ), array( 'caption_mode' => 'visible' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'caption_typography',
				'selector' => $sel,
			)
		);

		$this->add_control(
			'caption_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'caption_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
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
				'selectors' => array( $sel => 'text-align: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'caption_background',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => $sel,
				'separator' => 'before',
			)
		);

		$this->dims( 'caption_padding', $sel, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->end_controls_section();
	}

	private function style_header(): void {
		$th = '{{WRAPPER}} .xtra-data-table .xtra-data-table__th';

		$this->style_section( 'section_style_header', esc_html__( 'Header Cells', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'header_typography',
				'selector' => $th,
			)
		);

		$this->start_controls_tabs( 'header_tabs' );

		$this->start_controls_tab(
			'header_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);

		$this->var_color( 'header_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-color' );
		$this->var_color( 'header_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-bg' );

		$this->end_controls_tab();

		$this->start_controls_tab(
			'header_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);

		$this->var_color( 'header_color_hover', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-hover-color' );
		$this->var_color( 'header_bg_hover', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-hover-bg' );

		$this->end_controls_tab();

		$this->start_controls_tab(
			'header_tab_active',
			array( 'label' => esc_html__( 'Sorted', 'talindo-addons-for-elementor' ) )
		);

		$this->var_color( 'header_color_active', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-active-color' );
		$this->var_color( 'header_bg_active', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-active-bg' );

		$this->end_controls_tab();
		$this->end_controls_tabs();

		$this->dims( 'header_padding', $th, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->add_responsive_control(
			'header_icon_size',
			array(
				'label'      => esc_html__( 'Header Icon Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 48,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__th-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'header_gap',
			array(
				'label'      => esc_html__( 'Icon / Text / Sort Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 24,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__head' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'header_transition',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1000,
						'step' => 10,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-transition: {{SIZE}}ms;' ),
			)
		);

		$this->add_control(
			'sticky_offset_heading',
			array(
				'label'     => esc_html__( 'Sticky Header', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'sticky_header' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'      => 'header_sticky_shadow',
				'label'     => esc_html__( 'Shadow While Stuck', 'talindo-addons-for-elementor' ),
				'selector'  => '{{WRAPPER}} .xtra-data-table--sticky .xtra-data-table__scroll.is-scrolled .xtra-data-table__th',
				'condition' => array( 'sticky_header' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// Sort icon.
		$this->style_section( 'section_style_sort', esc_html__( 'Sort Icon', 'talindo-addons-for-elementor' ), array( 'enable_sort' => 'yes' ) );

		$this->add_responsive_control(
			'sort_icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 40,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__sort-icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->start_controls_tabs( 'sort_tabs' );

		$this->start_controls_tab(
			'sort_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'sort_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-sort-color' );
		$this->end_controls_tab();

		$this->start_controls_tab(
			'sort_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'sort_color_hover', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-sort-hover' );
		$this->end_controls_tab();

		$this->start_controls_tab(
			'sort_tab_active',
			array( 'label' => esc_html__( 'Active', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'sort_color_active', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-sort-active' );
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_control(
			'sort_focus_color',
			array(
				'label'     => esc_html__( 'Focus Ring Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-focus: {{VALUE}};' ),
				'separator' => 'before',
			)
		);

		$this->end_controls_section();
	}

	private function style_body(): void {
		$td = '{{WRAPPER}} .xtra-data-table .xtra-data-table__cell';

		$this->style_section( 'section_style_body', esc_html__( 'Body Cells', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'cell_typography',
				'selector' => $td,
			)
		);

		$this->var_color( 'cell_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-cell-color' );

		$this->add_responsive_control(
			'cell_valign',
			array(
				'label'     => esc_html__( 'Vertical Alignment', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''         => esc_html__( 'Default (middle)', 'talindo-addons-for-elementor' ),
					'top'      => esc_html__( 'Top', 'talindo-addons-for-elementor' ),
					'middle'   => esc_html__( 'Middle', 'talindo-addons-for-elementor' ),
					'bottom'   => esc_html__( 'Bottom', 'talindo-addons-for-elementor' ),
					'baseline' => esc_html__( 'Baseline', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( $td => 'vertical-align: {{VALUE}};' ),
			)
		);

		$this->dims( 'cell_padding', $td, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'link_heading',
			array(
				'label'     => esc_html__( 'Links', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'link_typography',
				'selector' => '{{WRAPPER}} .xtra-data-table .xtra-data-table__link',
			)
		);

		$this->start_controls_tabs( 'link_tabs' );

		$this->start_controls_tab(
			'link_tab_normal',
			array( 'label' => esc_html__( 'Normal', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'link_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-link' );
		$this->end_controls_tab();

		$this->start_controls_tab(
			'link_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'link_color_hover', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-link-hover' );
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->end_controls_section();

		// First column.
		$this->style_section( 'section_style_firstcol', esc_html__( 'First Column (Row Header)', 'talindo-addons-for-elementor' ), array( 'first_col_header' => 'yes' ) );

		$fc = '{{WRAPPER}} .xtra-data-table .xtra-data-table__cell--head';

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'firstcol_typography',
				'selector' => $fc,
			)
		);

		$this->var_color( 'firstcol_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-first-color' );
		$this->var_color( 'firstcol_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-first-bg' );

		$this->end_controls_section();
	}

	private function style_rows(): void {
		$this->style_section( 'section_style_rows', esc_html__( 'Rows', 'talindo-addons-for-elementor' ) );

		$this->start_controls_tabs( 'rows_tabs' );

		$this->start_controls_tab(
			'rows_tab_odd',
			array( 'label' => esc_html__( 'Odd', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'row_odd_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-odd-bg' );
		$this->var_color( 'row_odd_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-odd-color' );
		$this->end_controls_tab();

		$this->start_controls_tab(
			'rows_tab_even',
			array(
				'label' => esc_html__( 'Even', 'talindo-addons-for-elementor' ),
			)
		);
		$this->var_color( 'row_even_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-even-bg' );
		$this->var_color( 'row_even_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-even-color' );
		$this->end_controls_tab();

		$this->start_controls_tab(
			'rows_tab_hover',
			array( 'label' => esc_html__( 'Hover', 'talindo-addons-for-elementor' ) )
		);
		$this->var_color( 'row_hover_bg', esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-hover-bg' );
		$this->var_color( 'row_hover_color', esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), '--xtra-dt-hover-color' );
		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->var_color(
			'col_highlight_bg',
			esc_html__( 'Column Highlight Background', 'talindo-addons-for-elementor' ),
			'--xtra-dt-col-hl',
			array(
				'separator' => 'before',
				'condition' => array( 'column_highlight' => 'yes' ),
			)
		);

		$this->add_control(
			'row_transition',
			array(
				'label'      => esc_html__( 'Hover Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1000,
						'step' => 10,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__row' => 'transition-duration: {{SIZE}}ms;' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_borders(): void {
		$this->style_section( 'section_style_borders', esc_html__( 'Borders & Dividers', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'hdr_border_heading',
			array(
				'label' => esc_html__( 'Header Bottom Line', 'talindo-addons-for-elementor' ),
				'type'  => Controls_Manager::HEADING,
			)
		);

		$this->add_responsive_control(
			'hdr_border_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-hdr-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->var_color( 'hdr_border_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-hdr-bc' );

		$this->add_control(
			'row_border_heading',
			array(
				'label'     => esc_html__( 'Row Dividers (inner horizontal)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'row_border_style',
			array(
				'label'     => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Default', 'talindo-addons-for-elementor' ),
					'solid'  => esc_html__( 'Solid', 'talindo-addons-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'talindo-addons-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'talindo-addons-for-elementor' ),
					'none'   => esc_html__( 'None', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-row-bs: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'row_border_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-row-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->var_color( 'row_border_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-row-bc' );

		$this->add_control(
			'cell_border_heading',
			array(
				'label'     => esc_html__( 'Cell Dividers (inner vertical)', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'cell_border_style',
			array(
				'label'     => esc_html__( 'Style', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''       => esc_html__( 'Default (none)', 'talindo-addons-for-elementor' ),
					'solid'  => esc_html__( 'Solid', 'talindo-addons-for-elementor' ),
					'dashed' => esc_html__( 'Dashed', 'talindo-addons-for-elementor' ),
					'dotted' => esc_html__( 'Dotted', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-cell-bs: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'cell_border_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-cell-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->var_color( 'cell_border_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-cell-bc' );

		$this->end_controls_section();
	}

	private function style_badges(): void {
		$b = '{{WRAPPER}} .xtra-data-table .xtra-data-table__badge';

		$this->style_section( 'section_style_badge', esc_html__( 'Badge / Pill', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'badge_typography',
				'selector' => $b,
			)
		);

		$this->dims( 'badge_padding', $b, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );
		$this->radius( 'badge_radius', $b );

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'badge_border',
				'selector'  => $b,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'badge_dot',
			array(
				'label'        => esc_html__( 'Status Dot', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => esc_html__( 'Shows a small coloured dot before the badge text.', 'talindo-addons-for-elementor' ),
			)
		);

		$this->end_controls_section();

		$this->style_section( 'section_style_status', esc_html__( 'Status Colors', 'talindo-addons-for-elementor' ) );

		$statuses = array(
			'success' => esc_html__( 'Success', 'talindo-addons-for-elementor' ),
			'warning' => esc_html__( 'Warning', 'talindo-addons-for-elementor' ),
			'danger'  => esc_html__( 'Danger', 'talindo-addons-for-elementor' ),
			'info'    => esc_html__( 'Info', 'talindo-addons-for-elementor' ),
			'neutral' => esc_html__( 'Neutral', 'talindo-addons-for-elementor' ),
		);

		$first = true;
		foreach ( $statuses as $key => $label ) {
			$this->add_control(
				'status_heading_' . $key,
				array(
					'label'     => $label,
					'type'      => Controls_Manager::HEADING,
					'separator' => $first ? 'default' : 'before',
				)
			);
			$first = false;
			$this->var_color( 'status_bg_' . $key, esc_html__( 'Background', 'talindo-addons-for-elementor' ), '--xtra-dt-' . $key . '-bg' );
			$this->var_color( 'status_color_' . $key, esc_html__( 'Text', 'talindo-addons-for-elementor' ), '--xtra-dt-' . $key . '-fg' );
		}

		$this->end_controls_section();
	}

	private function style_media(): void {
		$this->style_section( 'section_style_media', esc_html__( 'Cell Icons & Images', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'cell_icon_heading',
			array(
				'label' => esc_html__( 'Icon', 'talindo-addons-for-elementor' ),
				'type'  => Controls_Manager::HEADING,
			)
		);

		$this->add_responsive_control(
			'cell_icon_size',
			array(
				'label'      => esc_html__( 'Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 64,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__icon' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->var_color( 'cell_icon_color', esc_html__( 'Color', 'talindo-addons-for-elementor' ), '--xtra-dt-icon' );

		$this->add_responsive_control(
			'cell_icon_gap',
			array(
				'label'      => esc_html__( 'Gap to Text', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__content' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cell_image_heading',
			array(
				'label'     => esc_html__( 'Image', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'cell_image_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 300,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__img' => 'width: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'cell_image_height',
			array(
				'label'      => esc_html__( 'Height', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 300,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__img' => 'height: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'cell_image_fit',
			array(
				'label'     => esc_html__( 'Object Fit', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => esc_html__( 'Cover', 'talindo-addons-for-elementor' ),
					'contain' => esc_html__( 'Contain', 'talindo-addons-for-elementor' ),
					'fill'    => esc_html__( 'Fill', 'talindo-addons-for-elementor' ),
				),
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__img' => 'object-fit: {{VALUE}};' ),
			)
		);

		$this->radius( 'cell_image_radius', '{{WRAPPER}} .xtra-data-table .xtra-data-table__img' );

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'cell_image_border',
				'selector' => '{{WRAPPER}} .xtra-data-table .xtra-data-table__img',
			)
		);

		$this->end_controls_section();
	}

	private function style_footer(): void {
		$this->style_section( 'section_style_footer', esc_html__( 'Footer, Counter & Pagination', 'talindo-addons-for-elementor' ) );

		$ft = '{{WRAPPER}} .xtra-data-table .xtra-data-table__footer';

		$this->add_responsive_control(
			'footer_align',
			array(
				'label'     => esc_html__( 'Layout', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'flex-start'    => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'        => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'      => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
					'space-between' => array(
						'title' => esc_html__( 'Space between', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-stretch',
					),
				),
				'selectors' => array( $ft => 'justify-content: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'footer_gap',
			array(
				'label'      => esc_html__( 'Gap', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( $ft => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->dims( 'footer_padding', $ft, esc_html__( 'Footer Padding', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'counter_heading',
			array(
				'label'     => esc_html__( 'Counter', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'show_counter' => 'yes' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'counter_typography',
				'selector'  => '{{WRAPPER}} .xtra-data-table .xtra-data-table__counter',
				'condition' => array( 'show_counter' => 'yes' ),
			)
		);

		$this->add_control(
			'counter_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__counter' => 'color: {{VALUE}};' ),
				'condition' => array( 'show_counter' => 'yes' ),
			)
		);

		$this->add_control(
			'pagination_heading',
			array(
				'label'     => esc_html__( 'Pagination Buttons', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => array( 'enable_pagination' => 'yes' ),
			)
		);

		$pg = '{{WRAPPER}} .xtra-data-table .xtra-data-table__page';

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'      => 'page_typography',
				'selector'  => $pg,
				'condition' => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'page_align',
			array(
				'label'      => esc_html__( 'Buttons Alignment', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::CHOOSE,
				'options'    => array(
					'flex-start' => array(
						'title' => esc_html__( 'Start', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-left',
					),
					'center'     => array(
						'title' => esc_html__( 'Center', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-center',
					),
					'flex-end'   => array(
						'title' => esc_html__( 'End', 'talindo-addons-for-elementor' ),
						'icon'  => 'eicon-h-align-right',
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__pagination' => 'justify-content: {{VALUE}};' ),
				'condition'  => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'page_gap',
			array(
				'label'      => esc_html__( 'Space Between Buttons', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 30,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table .xtra-data-table__pagination' => 'gap: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'page_size',
			array(
				'label'      => esc_html__( 'Minimum Size', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 24,
						'max' => 80,
					),
				),
				'selectors'  => array( $pg => 'min-width: {{SIZE}}{{UNIT}}; min-height: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->start_controls_tabs( 'page_tabs', array( 'condition' => array( 'enable_pagination' => 'yes' ) ) );

		$tabs = array(
			'normal'   => array(
				esc_html__( 'Normal', 'talindo-addons-for-elementor' ),
				'--xtra-dt-pg-',
			),
			'hover'    => array(
				esc_html__( 'Hover', 'talindo-addons-for-elementor' ),
				'--xtra-dt-pg-hover-',
			),
			'active'   => array(
				esc_html__( 'Current', 'talindo-addons-for-elementor' ),
				'--xtra-dt-pg-active-',
			),
			'disabled' => array(
				esc_html__( 'Disabled', 'talindo-addons-for-elementor' ),
				'--xtra-dt-pg-off-',
			),
		);

		foreach ( $tabs as $key => $def ) {
			$this->start_controls_tab(
				'page_tab_' . $key,
				array( 'label' => $def[0] )
			);
			$this->var_color( 'page_color_' . $key, esc_html__( 'Text Color', 'talindo-addons-for-elementor' ), $def[1] . 'color' );
			$this->var_color( 'page_bg_' . $key, esc_html__( 'Background', 'talindo-addons-for-elementor' ), $def[1] . 'bg' );
			$this->var_color( 'page_border_' . $key, esc_html__( 'Border Color', 'talindo-addons-for-elementor' ), $def[1] . 'bc' );
			$this->end_controls_tab();
		}

		$this->end_controls_tabs();

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'page_border',
				'selector'  => $pg,
				'separator' => 'before',
				'condition' => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->radius( 'page_radius', $pg );
		$this->dims( 'page_padding', $pg, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->add_control(
			'page_transition',
			array(
				'label'      => esc_html__( 'Transition (ms)', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 0,
						'max'  => 1000,
						'step' => 10,
					),
				),
				'selectors'  => array( $pg => 'transition-duration: {{SIZE}}ms;' ),
				'condition'  => array( 'enable_pagination' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_empty(): void {
		$sel = '{{WRAPPER}} .xtra-data-table .xtra-data-table__empty';

		$this->style_section( 'section_style_empty', esc_html__( 'No Results Message', 'talindo-addons-for-elementor' ) );

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'empty_typography',
				'selector' => $sel,
			)
		);

		$this->add_control(
			'empty_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( $sel => 'color: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'empty_align',
			array(
				'label'     => esc_html__( 'Alignment', 'talindo-addons-for-elementor' ),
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
				'selectors' => array( $sel => 'text-align: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Background::get_type(),
			array(
				'name'      => 'empty_background',
				'types'     => array( 'classic', 'gradient' ),
				'selector'  => $sel,
				'separator' => 'before',
			)
		);

		$this->dims( 'empty_padding', $sel, esc_html__( 'Padding', 'talindo-addons-for-elementor' ) );

		$this->end_controls_section();
	}

	private function style_cards(): void {
		$this->style_section( 'section_style_cards', esc_html__( 'Card Mode (Mobile)', 'talindo-addons-for-elementor' ), array( 'responsive_mode' => 'cards' ) );

		$this->add_control(
			'cards_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'These settings apply when the table is shown as stacked cards (screens up to 767px).', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->var_color( 'card_bg', esc_html__( 'Card Background', 'talindo-addons-for-elementor' ), '--xtra-dt-card-bg' );
		$this->var_color( 'card_border_color', esc_html__( 'Card Border Color', 'talindo-addons-for-elementor' ), '--xtra-dt-card-bc' );

		$this->add_control(
			'card_border_width',
			array(
				'label'      => esc_html__( 'Card Border Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 8,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-card-bw: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'card_radius',
			array(
				'label'      => esc_html__( 'Card Border Radius', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-card-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'card_shadow',
			array(
				'label'     => esc_html__( 'Card Shadow', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sm',
				'options'   => array(
					'none' => esc_html__( 'None', 'talindo-addons-for-elementor' ),
					'sm'   => esc_html__( 'Small', 'talindo-addons-for-elementor' ),
					'md'   => esc_html__( 'Medium', 'talindo-addons-for-elementor' ),
					'lg'   => esc_html__( 'Large', 'talindo-addons-for-elementor' ),
				),
				'selectors_dictionary' => array(
					'none' => 'none',
					'sm'   => '0 1px 3px rgba(15, 23, 42, 0.1)',
					'md'   => '0 4px 14px rgba(15, 23, 42, 0.12)',
					'lg'   => '0 10px 30px rgba(15, 23, 42, 0.16)',
				),
				'selectors' => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-card-shadow: {{VALUE}};' ),
			)
		);

		$this->add_responsive_control(
			'card_gap',
			array(
				'label'      => esc_html__( 'Space Between Cards', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 60,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-card-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => esc_html__( 'Card Padding', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', 'rem' ),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-card-pad: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'card_label_heading',
			array(
				'label'     => esc_html__( 'Column Labels', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'card_label_typography',
				'selector' => '{{WRAPPER}} .xtra-data-table .xtra-data-table__cell::before',
			)
		);

		$this->var_color( 'card_label_color', esc_html__( 'Label Color', 'talindo-addons-for-elementor' ), '--xtra-dt-label-color' );

		$this->add_responsive_control(
			'card_label_width',
			array(
				'label'      => esc_html__( 'Label Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px', 'em' ),
				'range'      => array(
					'%'  => array(
						'min' => 15,
						'max' => 70,
					),
					'px' => array(
						'min' => 60,
						'max' => 300,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-label-w: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	private function style_scroll(): void {
		$this->style_section( 'section_style_scroll', esc_html__( 'Scroll Hints', 'talindo-addons-for-elementor' ), array( 'responsive_mode' => 'scroll' ) );

		$this->var_color( 'scroll_shadow_color', esc_html__( 'Shadow Color', 'talindo-addons-for-elementor' ), '--xtra-dt-shadow-color' );

		$this->add_responsive_control(
			'scroll_shadow_size',
			array(
				'label'      => esc_html__( 'Shadow Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 80,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .xtra-data-table' => '--xtra-dt-shadow-size: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();
	}

	/* ------------------------------------------------------------------ *
	 * Data layer
	 * ------------------------------------------------------------------ */

	/**
	 * Allow-list a value.
	 *
	 * @param mixed    $value   Raw value.
	 * @param string[] $allowed Allowed values.
	 * @param string   $default Fallback.
	 */
	private function allow( $value, array $allowed, string $default ): string {
		return in_array( $value, $allowed, true ) ? (string) $value : $default;
	}

	/**
	 * Sanitise a CSS width coming from a text control.
	 *
	 * @param string $width Raw width.
	 * @return string Safe width or ''.
	 */
	private function clean_width( string $width ): string {
		$width = trim( $width );
		if ( preg_match( '/^\d{1,4}(\.\d{1,2})?(px|%|em|rem|vw|ch)?$/', $width ) ) {
			return preg_match( '/[a-z%]$/', $width ) ? $width : $width . 'px';
		}
		return '';
	}

	/**
	 * Column definitions from the repeater.
	 *
	 * @param array $settings Widget settings.
	 * @return array<int, array<string,mixed>>
	 */
	private function get_columns( array $settings ): array {
		$cols = array();

		foreach ( (array) ( $settings['columns'] ?? array() ) as $item ) {
			if ( count( $cols ) >= self::MAX_COLS ) {
				break;
			}
			$cols[] = $this->normalize_column( (array) $item );
		}

		return $cols;
	}

	/**
	 * Normalise one column definition.
	 *
	 * @param array $item Repeater item.
	 * @return array<string,mixed>
	 */
	private function normalize_column( array $item ): array {
		$type = $this->allow( $item['col_type'] ?? 'text', array( 'text', 'number', 'currency', 'date' ), 'text' );

		$icon = $item['col_icon'] ?? array();
		$icon = ( is_array( $icon ) && ! empty( $icon['value'] ) ) ? $icon : array();

		return array(
			'header'   => trim( wp_strip_all_tags( (string) ( $item['col_header'] ?? '' ) ) ),
			'icon'     => $icon,
			'type'     => $type,
			'sortable' => 'yes' === ( $item['col_sortable'] ?? '' ),
			'align'    => $this->allow( $item['col_align'] ?? 'auto', array( 'auto', 'start', 'center', 'end' ), 'auto' ),
			'width'    => $this->clean_width( (string) ( $item['col_width'] ?? '' ) ),
			'nowrap'   => 'yes' === ( $item['col_nowrap'] ?? '' ),
			'prefix'   => (string) ( $item['col_prefix'] ?? '' ),
			'suffix'   => (string) ( $item['col_suffix'] ?? '' ),
			'display'  => $this->allow( $item['col_display'] ?? 'plain', array( 'plain', 'badge', 'link', 'image' ), 'plain' ),
			'map'      => $this->parse_badge_map( (string) ( $item['col_badge_map'] ?? '' ) ),
			'hide'     => $this->allow( $item['col_hide'] ?? 'none', array( 'none', 'mobile', 'tablet' ), 'none' ),
		);
	}

	/**
	 * Parse the "value|status" badge map.
	 *
	 * @param string $text Textarea content.
	 * @return array<string,string> lowercase value => status.
	 */
	private function parse_badge_map( string $text ): array {
		$map = array();

		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$parts = explode( '|', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			}
			$key    = strtolower( trim( $parts[0] ) );
			$status = strtolower( trim( $parts[1] ) );
			if ( '' !== $key && in_array( $status, array( 'success', 'warning', 'danger', 'info', 'neutral' ), true ) ) {
				$map[ $key ] = $status;
			}
		}

		return $map;
	}

	/**
	 * Resolve a badge status from the cell text.
	 *
	 * @param string               $text Plain cell text.
	 * @param array<string,string> $map  Column badge map.
	 */
	private function detect_status( string $text, array $map ): string {
		$key = strtolower( trim( $text ) );

		if ( isset( $map[ $key ] ) ) {
			return $map[ $key ];
		}

		$words = array(
			'success' => array( 'active', 'aktif', 'paid', 'lunas', 'done', 'selesai', 'success', 'berhasil', 'ok', 'yes', 'ya', 'available', 'tersedia', 'completed', 'approved', 'online', 'open', 'buka', 'live' ),
			'warning' => array( 'pending', 'menunggu', 'waiting', 'proses', 'processing', 'review', 'draft', 'warning', 'partial', 'sebagian', 'trial', 'scheduled', 'terjadwal' ),
			'danger'  => array( 'failed', 'gagal', 'cancelled', 'canceled', 'dibatalkan', 'batal', 'error', 'rejected', 'ditolak', 'overdue', 'jatuh tempo', 'expired', 'kadaluarsa', 'no', 'tidak', 'inactive', 'nonaktif', 'closed', 'tutup', 'offline', 'unpaid', 'belum bayar' ),
			'info'    => array( 'info', 'new', 'baru', 'maintenance', 'perawatan', 'update', 'beta', 'soon', 'segera', 'promo' ),
		);

		foreach ( $words as $status => $list ) {
			if ( in_array( $key, $list, true ) ) {
				return $status;
			}
		}

		return 'neutral';
	}

	/**
	 * Build the dataset (columns + rows of normalised cells).
	 *
	 * @param array $settings Widget settings.
	 * @return array{columns:array,rows:array}
	 */
	private function get_dataset( array $settings ): array {
		$columns = $this->get_columns( $settings );
		$source  = $this->allow( $settings['source'] ?? 'manual', array( 'manual', 'csv', 'csv_media' ), 'manual' );
		$limit   = max( 1, min( self::MAX_ROWS, (int) ( $settings['row_limit'] ?? 500 ) ) );
		$rows    = array();

		if ( 'manual' === $source ) {
			$rows = $this->rows_from_cells( $settings, count( $columns ), $limit );
			$max  = 0;
			foreach ( $rows as $row ) {
				$max = max( $max, count( $row ) );
			}
			$max = min( $max, self::MAX_COLS );
			for ( $i = count( $columns ); $i < $max; $i++ ) {
				$columns[] = $this->normalize_column( array( 'col_header' => '', 'col_sortable' => 'yes' ) );
			}
		} else {
			if ( 'csv' === $source ) {
				$text = (string) ( $settings['csv_text'] ?? '' );
			} else {
				$file = $settings['csv_file'] ?? array();
				$text = Data_Table_Csv::read_attachment( (int) ( is_array( $file ) ? ( $file['id'] ?? 0 ) : 0 ) );
			}

			$delimiter = $this->allow( $settings['csv_delimiter'] ?? 'auto', array( 'auto', 'comma', 'semicolon', 'tab', 'pipe' ), 'auto' );
			$has_head  = 'yes' === ( $settings['csv_header'] ?? 'yes' );
			$matrix    = Data_Table_Csv::parse( $text, $delimiter, $limit + 1, self::MAX_COLS );
			$head      = array();

			if ( $has_head && $matrix ) {
				$head = array_shift( $matrix );
			}

			$matrix = array_slice( $matrix, 0, $limit );
			$max    = count( $head );
			foreach ( $matrix as $line ) {
				$max = max( $max, count( $line ) );
			}
			$max = min( $max, self::MAX_COLS );

			for ( $i = count( $columns ); $i < $max; $i++ ) {
				$columns[] = $this->normalize_column(
					array(
						'col_header'   => '',
						'col_sortable' => 'yes',
					)
				);
			}

			if ( $has_head ) {
				foreach ( $columns as $i => $col ) {
					if ( isset( $head[ $i ] ) && '' !== trim( $head[ $i ] ) ) {
						$columns[ $i ]['header'] = trim( wp_strip_all_tags( $head[ $i ] ) );
					}
				}
			}

			foreach ( $matrix as $line ) {
				$row = array();
				foreach ( $line as $i => $value ) {
					if ( ! isset( $columns[ $i ] ) ) {
						continue;
					}
					$row[] = $this->csv_cell( $value, $columns[ $i ] );
				}
				$rows[] = $row;
			}
		}

		// Columns without a header text get a numbered fallback so the table stays accessible.
		foreach ( $columns as $i => $col ) {
			if ( '' === $col['header'] ) {
				/* translators: %d: column number. */
				$columns[ $i ]['header'] = sprintf( __( 'Column %d', 'talindo-addons-for-elementor' ), $i + 1 );
			}
		}

		return array(
			'columns' => $columns,
			'rows'    => $rows,
		);
	}

	/**
	 * Empty normalised cell.
	 *
	 * @return array<string,mixed>
	 */
	private function blank_cell(): array {
		return array(
			'kind'   => 'text',
			'text'   => '',
			'rich'   => '',
			'icon'   => array(),
			'image'  => array(),
			'alt'    => '',
			'link'   => array(),
			'status' => 'auto',
			'sort'   => '',
			'align'  => '',
			'_display' => null,
			'_sort'    => null,
		);
	}

	/**
	 * Cell from a CSV value according to the column's display mode.
	 *
	 * @param string $value Raw cell value.
	 * @param array  $col   Column definition.
	 * @return array<string,mixed>
	 */
	private function csv_cell( string $value, array $col ): array {
		$cell = $this->blank_cell();

		switch ( $col['display'] ) {
			case 'badge':
				$cell['kind'] = 'badge';
				$cell['text'] = wp_strip_all_tags( $value );
				break;
			case 'image':
				$cell['kind']  = 'image';
				$cell['image'] = array( 'url' => trim( $value ) );
				break;
			case 'link':
				$parts        = explode( '|', $value, 2 );
				$cell['kind'] = 'link';
				if ( 2 === count( $parts ) ) {
					$cell['text'] = wp_strip_all_tags( trim( $parts[0] ) );
					$cell['link'] = array( 'url' => trim( $parts[1] ) );
				} else {
					$cell['text'] = wp_strip_all_tags( trim( $value ) );
					$cell['link'] = array( 'url' => trim( $value ) );
				}
				break;
			default:
				$cell['text'] = $value;
		}

		return $cell;
	}

	/**
	 * Rows from the manual cells repeater.
	 *
	 * @param array $settings Widget settings.
	 * @param int   $ncols    Number of defined columns.
	 * @param int   $limit    Max rows.
	 * @return array<int, array<int, array<string,mixed>>>
	 */
	private function rows_from_cells( array $settings, int $ncols, int $limit ): array {
		$mode  = $this->allow( $settings['row_mode'] ?? 'marker', array( 'marker', 'auto' ), 'marker' );
		$rows  = array();
		$row   = null;
		$size  = max( 1, $ncols );
		$cells = (array) ( $settings['cells'] ?? array() );

		foreach ( $cells as $item ) {
			$item = (array) $item;

			if ( 'marker' === $mode ) {
				$new = null === $row || 'yes' === ( $item['cell_new_row'] ?? '' );
			} else {
				$new = null === $row || count( $row ) >= $size;
			}

			if ( $new ) {
				if ( null !== $row ) {
					$rows[] = $row;
					if ( count( $rows ) >= $limit ) {
						$row = null;
						break;
					}
				}
				$row = array();
			}

			if ( count( $row ) < self::MAX_COLS ) {
				$row[] = $this->normalize_manual_cell( $item );
			}
		}

		if ( null !== $row && count( $rows ) < $limit ) {
			$rows[] = $row;
		}

		return $rows;
	}

	/**
	 * Normalise one manual cell.
	 *
	 * @param array $item Repeater item.
	 * @return array<string,mixed>
	 */
	private function normalize_manual_cell( array $item ): array {
		$cell         = $this->blank_cell();
		$cell['kind'] = $this->allow( $item['cell_kind'] ?? 'text', array( 'text', 'rich', 'icon', 'image', 'link', 'badge' ), 'text' );
		$cell['text'] = (string) ( $item['cell_text'] ?? '' );
		$cell['rich'] = (string) ( $item['cell_rich'] ?? '' );
		$cell['alt']  = (string) ( $item['cell_alt'] ?? '' );
		$cell['sort'] = trim( (string) ( $item['cell_sort'] ?? '' ) );

		$icon         = $item['cell_icon'] ?? array();
		$cell['icon'] = ( is_array( $icon ) && ! empty( $icon['value'] ) ) ? $icon : array();

		$image         = $item['cell_image'] ?? array();
		$cell['image'] = is_array( $image ) ? $image : array();

		$link         = $item['cell_link'] ?? array();
		$cell['link'] = ( is_array( $link ) && ! empty( $link['url'] ) ) ? $link : array();

		$cell['status'] = $this->allow( $item['cell_status'] ?? 'auto', array( 'auto', 'success', 'warning', 'danger', 'info', 'neutral' ), 'auto' );
		$cell['align']  = $this->allow( $item['cell_align'] ?? '', array( '', 'start', 'center', 'end' ), '' );

		return $cell;
	}

	/**
	 * Plain text of a cell (used for number/date parsing, sorting and data-label).
	 *
	 * @param array $cell Normalised cell.
	 */
	private function cell_plain( array $cell ): string {
		if ( 'rich' === $cell['kind'] ) {
			return trim( wp_strip_all_tags( $cell['rich'] ) );
		}
		if ( 'image' === $cell['kind'] ) {
			return trim( $cell['alt'] );
		}
		return trim( wp_strip_all_tags( $cell['text'] ) );
	}

	/**
	 * Formatting settings shared by all cells.
	 *
	 * @param array $settings Widget settings.
	 * @return array<string,mixed>
	 */
	private function get_format( array $settings ): array {
		$thousand = array(
			'dot'   => '.',
			'comma' => ',',
			'space' => "\u{00A0}",
			'none'  => '',
		);
		$ts       = $this->allow( $settings['thousand_sep'] ?? 'dot', array_keys( $thousand ), 'dot' );
		$ds       = $this->allow( $settings['decimal_sep'] ?? 'comma', array( 'comma', 'dot' ), 'comma' );

		return array(
			'number_input'  => $this->allow( $settings['number_input'] ?? 'auto', array( 'auto', 'us', 'id' ), 'auto' ),
			'decimals_mode' => $this->allow( $settings['decimals_mode'] ?? 'auto', array( 'auto', 'fixed' ), 'auto' ),
			'decimals'      => max( 0, min( 6, (int) ( $settings['decimals'] ?? 0 ) ) ),
			'thousand'      => $thousand[ $ts ],
			'decimal'       => 'dot' === $ds ? '.' : ',',
			'cur_prefix'    => (string) ( $settings['currency_prefix'] ?? '' ),
			'cur_suffix'    => (string) ( $settings['currency_suffix'] ?? '' ),
			'date_display'  => $this->allow( $settings['date_display'] ?? 'custom', array( 'original', 'site', 'custom' ), 'custom' ),
			'date_format'   => '' !== trim( (string) ( $settings['date_format'] ?? '' ) ) ? (string) $settings['date_format'] : 'j M Y',
			'image_size'    => $this->allow( $settings['image_size'] ?? 'thumbnail', array( 'thumbnail', 'medium', 'large', 'full' ), 'thumbnail' ),
		);
	}

	/**
	 * Compute display text and sort key for every cell, add the original index to each row.
	 *
	 * @param array $rows    Rows.
	 * @param array $columns Columns.
	 * @param array $fmt     Formatting.
	 * @return array Prepared rows.
	 */
	private function prepare_rows( array $rows, array $columns, array $fmt ): array {
		foreach ( $rows as $r => $row ) {
			foreach ( $row as $c => $cell ) {
				$col     = $columns[ $c ] ?? null;
				$display = null;
				$sort    = null;

				if ( $col ) {
					$plain = $this->cell_plain( $cell );
					$from  = '' !== $cell['sort'] ? $cell['sort'] : $plain;

					if ( in_array( $col['type'], array( 'number', 'currency' ), true ) ) {
						$num = Data_Table_Csv::parse_number( $from, $fmt['number_input'] );
						if ( $num ) {
							$sort = $this->plain_float( $num['value'] );
							if ( '' === $cell['sort'] && 'text' === $cell['kind'] && ! $this->has_markup( $cell['text'] ) ) {
								$display = $this->format_number( $num, $col, $fmt );
							}
						}
					} elseif ( 'date' === $col['type'] ) {
						$ts = Data_Table_Csv::parse_date( $from );
						if ( null !== $ts ) {
							$sort = (string) $ts;
							if ( '' === $cell['sort'] && 'text' === $cell['kind'] && ! $this->has_markup( $cell['text'] ) && 'original' !== $fmt['date_display'] ) {
								$format  = 'site' === $fmt['date_display'] ? (string) get_option( 'date_format' ) : $fmt['date_format'];
								$display = wp_date( '' !== $format ? $format : 'j M Y', $ts, new \DateTimeZone( 'UTC' ) );
							}
						}
					} elseif ( '' !== $cell['sort'] ) {
						$sort = $cell['sort'];
					}
				}

				$rows[ $r ][ $c ]['_display'] = $display;
				$rows[ $r ][ $c ]['_sort']    = $sort;
			}
		}

		return $rows;
	}

	/**
	 * Whether a string contains markup or entities.
	 *
	 * @param string $text Text.
	 */
	private function has_markup( string $text ): bool {
		return false !== strpos( $text, '<' ) || false !== strpos( $text, '&' );
	}

	/**
	 * Float to a plain decimal string (no exponent).
	 *
	 * @param float $value Number.
	 */
	private function plain_float( float $value ): string {
		$s = rtrim( rtrim( sprintf( '%.6F', $value ), '0' ), '.' );
		return '' === $s || '-' === $s ? '0' : $s;
	}

	/**
	 * Format a parsed number for display.
	 *
	 * @param array $num {value, decimals}.
	 * @param array $col Column.
	 * @param array $fmt Formatting.
	 */
	private function format_number( array $num, array $col, array $fmt ): string {
		$decimals = 'fixed' === $fmt['decimals_mode'] ? $fmt['decimals'] : (int) $num['decimals'];
		$out      = number_format( (float) $num['value'], $decimals, $fmt['decimal'], $fmt['thousand'] );

		if ( 'currency' === $col['type'] ) {
			$prefix = '' !== $col['prefix'] ? $col['prefix'] : $fmt['cur_prefix'];
			$suffix = '' !== $col['suffix'] ? $col['suffix'] : $fmt['cur_suffix'];
		} else {
			$prefix = $col['prefix'];
			$suffix = $col['suffix'];
		}

		return $prefix . $out . $suffix;
	}

	/**
	 * Sort rows server-side (initial order, so the first paint is already sorted without JS).
	 *
	 * @param array  $rows    Prepared rows (each already carries '_i' via the caller).
	 * @param int    $col     Zero-based column.
	 * @param string $dir     asc|desc.
	 * @param string $type    Column type.
	 */
	private function sort_rows( array $rows, int $col, string $dir, string $type ): array {
		$numeric = 'text' !== $type;

		foreach ( $rows as $i => $row ) {
			$cell = $row[ $col ] ?? null;
			if ( $numeric ) {
				$key = ( $cell && null !== $cell['_sort'] && is_numeric( $cell['_sort'] ) ) ? (float) $cell['_sort'] : null;
			} elseif ( $cell ) {
				$key = null !== $cell['_sort'] ? (string) $cell['_sort'] : $this->cell_plain( $cell );
				$key = remove_accents( strtolower( $key ) );
			} else {
				$key = '';
			}
			$rows[ $i ]['_key'] = $key;
		}

		$sign = 'desc' === $dir ? -1 : 1;

		uasort(
			$rows,
			static function ( $a, $b ) use ( $numeric, $sign ) {
				$ka = $a['_key'];
				$kb = $b['_key'];

				if ( $numeric ) {
					if ( null === $ka && null === $kb ) {
						$cmp = 0;
					} elseif ( null === $ka ) {
						return 1; // Empty values always last.
					} elseif ( null === $kb ) {
						return -1;
					} else {
						$cmp = $ka <=> $kb;
					}
				} else {
					$cmp = strnatcasecmp( (string) $ka, (string) $kb );
				}

				if ( 0 === $cmp ) {
					return $a['_i'] <=> $b['_i'];
				}

				return $sign * $cmp;
			}
		);

		return array_values( $rows );
	}

	/* ------------------------------------------------------------------ *
	 * Render
	 * ------------------------------------------------------------------ */

	/**
	 * Echo cell text: plain strings are escaped, strings with markup are sanitised like post content.
	 *
	 * @param string $text Text.
	 */
	private function echo_text( string $text ): void {
		if ( $this->has_markup( $text ) ) {
			echo wp_kses_post( $text );
		} else {
			echo esc_html( $text );
		}
	}

	/**
	 * Parse the "5, 10, 25, All" list.
	 *
	 * @param string $text Option text.
	 * @return int[] 0 means "All".
	 */
	private function parse_per_page_options( string $text, int $current ): array {
		$out = array();

		foreach ( explode( ',', $text ) as $part ) {
			$part = strtolower( trim( $part ) );
			if ( 'all' === $part || '0' === $part ) {
				$out[] = 0;
			} elseif ( ctype_digit( $part ) && (int) $part > 0 ) {
				$out[] = min( 500, (int) $part );
			}
		}

		if ( ! in_array( $current, $out, true ) ) {
			$out[] = $current;
		}

		$out = array_values( array_unique( $out ) );
		usort(
			$out,
			static function ( $a, $b ) {
				if ( 0 === $a ) {
					return 1;
				}
				if ( 0 === $b ) {
					return -1;
				}
				return $a <=> $b;
			}
		);

		return array_slice( $out, 0, 12 );
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$data     = $this->get_dataset( $settings );
		$columns  = $data['columns'];

		if ( empty( $columns ) ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="xtra-data-table__notice">' . esc_html__( 'Add at least one column (Content > Columns) to display the table.', 'talindo-addons-for-elementor' ) . '</div>';
			}
			return;
		}

		$fmt  = $this->get_format( $settings );
		$rows = $this->prepare_rows( $data['rows'], $columns, $fmt );

		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['_i'] = $i;
		}

		$this->current_image_size = $fmt['image_size'];

		$sortable  = 'yes' === ( $settings['enable_sort'] ?? 'yes' );
		$mode      = $this->allow( $settings['responsive_mode'] ?? 'scroll', array( 'scroll', 'cards', 'hide' ), 'scroll' );
		$paginate  = 'yes' === ( $settings['enable_pagination'] ?? 'yes' );
		$per_page  = $paginate ? max( 1, min( 500, (int) ( $settings['rows_per_page'] ?? 5 ) ) ) : 0;
		$show_pp   = $paginate && 'yes' === ( $settings['show_per_page'] ?? 'yes' );
		$pp_pos    = $this->allow( $settings['perpage_position'] ?? 'toolbar', array( 'toolbar', 'footer' ), 'toolbar' );
		$pp_opts   = $show_pp ? $this->parse_per_page_options( (string) ( $settings['per_page_options'] ?? '' ), $per_page ) : array();
		$search    = 'yes' === ( $settings['show_search'] ?? 'yes' );
		$export    = 'yes' === ( $settings['export_csv'] ?? '' );
		$counter   = 'yes' === ( $settings['show_counter'] ?? 'yes' );
		$cap_mode  = $this->allow( $settings['caption_mode'] ?? 'visible', array( 'visible', 'hidden', 'none' ), 'visible' );
		$caption   = trim( wp_strip_all_tags( (string) ( $settings['caption_text'] ?? '' ) ) );
		$first_th  = 'yes' === ( $settings['first_col_header'] ?? 'yes' );
		$mobile_ss = 'cards' === $mode && $sortable && 'yes' === ( $settings['mobile_sort_select'] ?? 'yes' );

		// Initial sort (applied server-side too so the first paint is already ordered).
		$sort_col = 0;
		$sort_dir = $this->allow( $settings['default_sort_dir'] ?? 'asc', array( 'asc', 'desc' ), 'asc' );
		if ( $sortable ) {
			$want = (int) ( $settings['default_sort_col'] ?? 0 );
			if ( $want >= 1 && $want <= count( $columns ) && $columns[ $want - 1 ]['sortable'] ) {
				$sort_col = $want;
			}
		}
		if ( $sort_col > 0 && $rows ) {
			$rows = $this->sort_rows( $rows, $sort_col - 1, $sort_dir, $columns[ $sort_col - 1 ]['type'] );
		}

		$uid = wp_unique_id( 'xtra-dt-' );

		$classes = array(
			'xtra-data-table',
			'xtra-data-table--resp-' . $mode,
		);
		if ( 'yes' === ( $settings['zebra'] ?? '' ) ) {
			$classes[] = 'xtra-data-table--zebra';
		}
		if ( 'yes' === ( $settings['row_hover'] ?? '' ) ) {
			$classes[] = 'xtra-data-table--hover';
		}
		if ( 'yes' === ( $settings['sticky_header'] ?? '' ) ) {
			$classes[] = 'xtra-data-table--sticky';
		}
		if ( 'yes' === ( $settings['column_highlight'] ?? '' ) ) {
			$classes[] = 'xtra-data-table--colhl';
		}
		if ( 'scroll' === $mode && 'yes' === ( $settings['scroll_shadows'] ?? 'yes' ) ) {
			$classes[] = 'xtra-data-table--shadows';
		}
		if ( 'yes' === ( $settings['badge_dot'] ?? 'yes' ) ) {
			$classes[] = 'xtra-data-table--dot';
		}
		if ( 'scroll' === $mode && $first_th && 'yes' === ( $settings['freeze_first_col'] ?? '' ) ) {
			$classes[] = 'xtra-data-table--freeze';
		}

		$sortable_cols = array();
		foreach ( $columns as $i => $col ) {
			if ( $sortable && $col['sortable'] ) {
				$sortable_cols[] = $i;
			}
		}

		$config = array(
			'sort'           => $sortable && ! empty( $sortable_cols ),
			'defaultSort'    => array(
				'col' => $sort_col - 1,
				'dir' => $sort_dir,
			),
			'search'         => $search,
			'highlight'      => $search && 'yes' === ( $settings['search_highlight'] ?? 'yes' ),
			'debounce'       => max( 0, min( 1500, (int) ( $settings['search_debounce'] ?? 200 ) ) ),
			'pagination'     => $paginate,
			'perPage'        => $per_page,
			'perPageOptions' => $pp_opts,
			'counter'        => $counter,
			'counterText'    => (string) ( $settings['counter_text'] ?? '' ),
			'counterFilter'  => (string) ( $settings['counter_filtered_text'] ?? '' ),
			'export'         => array(
				'enabled'   => $export,
				'delimiter' => $this->allow( $settings['export_delimiter'] ?? 'comma', array( 'comma', 'semicolon', 'tab' ), 'comma' ),
				'filename'  => sanitize_file_name( (string) ( $settings['export_filename'] ?? 'table-export' ) ),
			),
			'i18n'           => array(
				'prev'       => (string) ( $settings['prev_label'] ?? '' ),
				'next'       => (string) ( $settings['next_label'] ?? '' ),
				'all'        => (string) ( $settings['all_label'] ?? '' ),
				'page'       => (string) ( $settings['sr_page'] ?? '' ),
				'pagination' => __( 'Table pagination', 'talindo-addons-for-elementor' ),
				'sortedAsc'  => (string) ( $settings['sr_sorted_asc'] ?? '' ),
				'sortedDesc' => (string) ( $settings['sr_sorted_desc'] ?? '' ),
				'unsorted'   => (string) ( $settings['sort_original_label'] ?? '' ),
				'results'    => (string) ( $settings['sr_results'] ?? '' ),
				'noResults'  => (string) ( $settings['no_results_text'] ?? '' ),
				'exported'   => (string) ( $settings['sr_exported'] ?? '' ),
			),
		);

		$this->add_render_attribute(
			'root',
			array(
				'class'         => $classes,
				'data-xtra-dt'  => wp_json_encode( $config ),
			)
		);

		$col_defs = '';
		foreach ( $columns as $col ) {
			if ( '' !== $col['width'] ) {
				$col_defs = 'yes';
				break;
			}
		}

		$total = count( $rows );

		?>
		<div <?php $this->print_render_attribute_string( 'root' ); ?>>
			<?php
			$has_toolbar = $search || $export || ( $show_pp && 'toolbar' === $pp_pos ) || $mobile_ss;
			if ( $has_toolbar ) :
				?>
				<div class="xtra-data-table__toolbar">
					<?php if ( $search ) : ?>
						<div class="xtra-data-table__search">
							<label class="xtra-sr-only" for="<?php echo esc_attr( $uid ); ?>-search"><?php echo esc_html( (string) ( $settings['search_label'] ?? '' ) ); ?></label>
							<svg class="xtra-data-table__search-icon" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M11 19a8 8 0 1 0 0-16 8 8 0 0 0 0 16zm10 2-4.35-4.35"/></svg>
							<input type="search" id="<?php echo esc_attr( $uid ); ?>-search" class="xtra-data-table__search-input" placeholder="<?php echo esc_attr( (string) ( $settings['search_placeholder'] ?? '' ) ); ?>" autocomplete="off" spellcheck="false" aria-controls="<?php echo esc_attr( $uid ); ?>-table" />
						</div>
					<?php endif; ?>

					<?php if ( $mobile_ss || $export || ( $show_pp && 'toolbar' === $pp_pos ) ) : ?>
						<div class="xtra-data-table__controls">
							<?php
							if ( $mobile_ss ) {
								$this->render_mobile_sort( $uid, $columns, $sortable_cols, $settings );
							}
							if ( $show_pp && 'toolbar' === $pp_pos ) {
								$this->render_per_page( $uid, $pp_opts, $per_page, $settings );
							}
							if ( $export ) :
								?>
								<button type="button" class="xtra-data-table__export">
									<svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true" focusable="false"><path fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0-4-4m4 4 4-4M4 17v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/></svg>
									<span><?php echo esc_html( (string) ( $settings['export_label'] ?? '' ) ); ?></span>
								</button>
							<?php endif; ?>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="xtra-data-table__box">
				<?php
				$scroll_attrs = '';
				if ( 'scroll' === $mode || 'yes' === ( $settings['sticky_header'] ?? '' ) ) {
					$scroll_attrs = 'yes';
				}
				?>
				<div class="xtra-data-table__scroll"
					<?php
					if ( $scroll_attrs ) {
						echo 'tabindex="0" role="region"';
						if ( '' !== $caption ) {
							echo ' aria-label="' . esc_attr( $caption ) . '"';
						} else {
							echo ' aria-label="' . esc_attr__( 'Data table', 'talindo-addons-for-elementor' ) . '"';
						}
					}
					?>
				>
					<?php $this->render_table( $uid, $columns, $rows, $settings, $mode, $cap_mode, $caption, $first_th, $sortable, $sort_col, $sort_dir, $per_page, $col_defs ); ?>
				</div>
				<p class="xtra-data-table__empty" role="status"<?php echo $total > 0 ? ' hidden' : ''; ?>><?php echo esc_html( (string) ( $settings['no_results_text'] ?? '' ) ); ?></p>
			</div>

			<?php
			$has_footer = $counter || $paginate || ( $show_pp && 'footer' === $pp_pos );
			if ( $has_footer ) :
				?>
				<div class="xtra-data-table__footer">
					<?php if ( $show_pp && 'footer' === $pp_pos ) : ?>
						<div class="xtra-data-table__controls">
							<?php $this->render_per_page( $uid, $pp_opts, $per_page, $settings ); ?>
						</div>
					<?php endif; ?>
					<?php if ( $counter ) : ?>
						<div class="xtra-data-table__counter"></div>
					<?php endif; ?>
					<?php if ( $paginate ) : ?>
						<nav class="xtra-data-table__pagination" aria-label="<?php echo esc_attr__( 'Table pagination', 'talindo-addons-for-elementor' ); ?>"></nav>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="xtra-sr-only xtra-data-table__live" aria-live="polite" aria-atomic="true"></div>
		</div>
		<?php
	}

	/**
	 * Rows-per-page select.
	 *
	 * @param string $uid      Unique id prefix.
	 * @param int[]  $options  Options (0 = All).
	 * @param int    $current  Current per-page.
	 * @param array  $settings Widget settings.
	 */
	private function render_per_page( string $uid, array $options, int $current, array $settings ): void {
		?>
		<div class="xtra-data-table__field xtra-data-table__perpage">
			<label class="xtra-data-table__field-label" for="<?php echo esc_attr( $uid ); ?>-pp"><?php echo esc_html( (string) ( $settings['per_page_label'] ?? '' ) ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-pp" class="xtra-data-table__select xtra-data-table__select--perpage">
				<?php foreach ( $options as $option ) : ?>
					<option value="<?php echo esc_attr( (string) $option ); ?>"<?php selected( $option, $current ); ?>>
						<?php echo 0 === $option ? esc_html( (string) ( $settings['all_label'] ?? '' ) ) : esc_html( (string) $option ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Mobile "sort by" select shown in card mode.
	 *
	 * @param string $uid           Unique id prefix.
	 * @param array  $columns       Columns.
	 * @param int[]  $sortable_cols Sortable column indexes.
	 * @param array  $settings      Widget settings.
	 */
	private function render_mobile_sort( string $uid, array $columns, array $sortable_cols, array $settings ): void {
		if ( empty( $sortable_cols ) ) {
			return;
		}
		?>
		<div class="xtra-data-table__field xtra-data-table__mobile-sort">
			<label class="xtra-data-table__field-label" for="<?php echo esc_attr( $uid ); ?>-ms"><?php echo esc_html( (string) ( $settings['sort_label'] ?? '' ) ); ?></label>
			<select id="<?php echo esc_attr( $uid ); ?>-ms" class="xtra-data-table__select xtra-data-table__select--sort">
				<option value=""><?php echo esc_html( (string) ( $settings['sort_original_label'] ?? '' ) ); ?></option>
				<?php foreach ( $sortable_cols as $i ) : ?>
					<option value="<?php echo esc_attr( $i . ':asc' ); ?>">
						<?php
						echo esc_html( str_replace( '{column}', (string) $columns[ $i ]['header'], (string) ( $settings['sort_asc_option'] ?? '' ) ) );
						?>
					</option>
					<option value="<?php echo esc_attr( $i . ':desc' ); ?>">
						<?php
						echo esc_html( str_replace( '{column}', (string) $columns[ $i ]['header'], (string) ( $settings['sort_desc_option'] ?? '' ) ) );
						?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
		<?php
	}

	/**
	 * Alignment class for a column / cell.
	 *
	 * @param array  $col      Column.
	 * @param string $override Cell override.
	 */
	private function align_of( array $col, string $override = '' ): string {
		if ( '' !== $override ) {
			return $override;
		}
		if ( 'auto' !== $col['align'] ) {
			return $col['align'];
		}
		return in_array( $col['type'], array( 'number', 'currency' ), true ) ? 'end' : 'start';
	}

	/**
	 * Render the <table>.
	 *
	 * @param string $uid       Unique id prefix.
	 * @param array  $columns   Columns.
	 * @param array  $rows      Prepared rows.
	 * @param array  $settings  Settings.
	 * @param string $mode      Responsive mode.
	 * @param string $cap_mode  Caption mode.
	 * @param string $caption   Caption text.
	 * @param bool   $first_th  First cell is a row header.
	 * @param bool   $sortable  Sorting enabled.
	 * @param int    $sort_col  1-based initial sort column (0 none).
	 * @param string $sort_dir  asc|desc.
	 * @param int    $per_page  Per page (0 no pagination).
	 * @param string $col_defs  Non-empty when a <colgroup> is needed.
	 */
	private function render_table( string $uid, array $columns, array $rows, array $settings, string $mode, string $cap_mode, string $caption, bool $first_th, bool $sortable, int $sort_col, string $sort_dir, int $per_page, string $col_defs ): void {
		$cards = 'cards' === $mode;
		// Per-column "Hide On" applies in every responsive mode (scroll, cards and hide).
		$hide = true;

		$this->add_render_attribute(
			'table',
			array(
				'id'    => $uid . '-table',
				'class' => 'xtra-data-table__table',
			)
		);
		if ( $cards ) {
			$this->add_render_attribute( 'table', 'role', 'table' );
		}
		if ( 'none' === $cap_mode && '' !== $caption ) {
			$this->add_render_attribute( 'table', 'aria-label', $caption );
		}
		?>
		<table <?php $this->print_render_attribute_string( 'table' ); ?>>
			<?php if ( '' !== $caption && 'none' !== $cap_mode ) : ?>
				<caption class="xtra-data-table__caption<?php echo 'hidden' === $cap_mode ? ' xtra-sr-only' : ''; ?>"><?php echo esc_html( $caption ); ?></caption>
			<?php endif; ?>
			<?php if ( $col_defs ) : ?>
				<colgroup>
					<?php foreach ( $columns as $col ) : ?>
						<?php if ( '' !== $col['width'] ) : ?>
							<col style="width:<?php echo esc_attr( $col['width'] ); ?>">
						<?php else : ?>
							<col>
						<?php endif; ?>
					<?php endforeach; ?>
				</colgroup>
			<?php endif; ?>
			<thead class="xtra-data-table__thead"<?php echo $cards ? ' role="rowgroup"' : ''; ?>>
				<tr class="xtra-data-table__hrow"<?php echo $cards ? ' role="row"' : ''; ?>>
					<?php
					foreach ( $columns as $i => $col ) :
						$can_sort = $sortable && $col['sortable'];
						$align    = $this->align_of( $col );
						$th_class = array( 'xtra-data-table__th', 'xtra-data-table__th--' . $align );
						if ( $can_sort ) {
							$th_class[] = 'is-sortable';
						}
						if ( $hide && 'none' !== $col['hide'] ) {
							$th_class[] = 'xtra-data-table__col--hide-' . $col['hide'];
						}
						$aria_sort = '';
						if ( $can_sort ) {
							$aria_sort = ( $sort_col - 1 === $i ) ? ( 'desc' === $sort_dir ? 'descending' : 'ascending' ) : 'none';
						}
						?>
						<th scope="col" class="<?php echo esc_attr( implode( ' ', $th_class ) ); ?>" data-col="<?php echo esc_attr( (string) $i ); ?>" data-type="<?php echo esc_attr( $col['type'] ); ?>"<?php echo $aria_sort ? ' aria-sort="' . esc_attr( $aria_sort ) . '"' : ''; ?><?php echo $cards ? ' role="columnheader"' : ''; ?>>
							<?php if ( $can_sort ) : ?>
								<button type="button" class="xtra-data-table__head xtra-data-table__head--button">
							<?php else : ?>
								<span class="xtra-data-table__head">
							<?php endif; ?>
								<?php if ( ! empty( $col['icon'] ) ) : ?>
									<span class="xtra-data-table__th-icon"><?php Icons_Manager::render_icon( $col['icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
								<?php endif; ?>
								<span class="xtra-data-table__th-text"><?php echo esc_html( $col['header'] ); ?></span>
								<?php if ( $can_sort ) : ?>
									<span class="xtra-data-table__sort-icon" aria-hidden="true"></span>
								<?php endif; ?>
							<?php if ( $can_sort ) : ?>
								</button>
							<?php else : ?>
								</span>
							<?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody class="xtra-data-table__tbody"<?php echo $cards ? ' role="rowgroup"' : ''; ?>>
				<?php
				$uid_n        = 0;
				$last_visible = ( $per_page > 0 ? min( $per_page, count( $rows ) ) : count( $rows ) ) - 1;
				foreach ( $rows as $pos => $row ) :
					$row_class = array( 'xtra-data-table__row', ( 0 === $pos % 2 ) ? 'is-odd' : 'is-even' );
					$is_hidden = $per_page > 0 && $pos >= $per_page;
					if ( $pos === $last_visible ) {
						$row_class[] = 'is-last';
					}
					?>
					<tr class="<?php echo esc_attr( implode( ' ', $row_class ) ); ?>" data-i="<?php echo esc_attr( (string) $row['_i'] ); ?>"<?php echo $is_hidden ? ' hidden' : ''; ?><?php echo $cards ? ' role="row"' : ''; ?>>
						<?php
						foreach ( $columns as $c => $col ) :
							$cell = $row[ $c ] ?? $this->blank_cell();
							++$uid_n;
							$this->render_cell( $uid . '-' . $uid_n, $c, $col, $cell, $first_th && 0 === $c, $hide, $cards );
						endforeach;
						?>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Render one body cell.
	 *
	 * @param string $key     Unique render-attribute key.
	 * @param int    $c       Column index.
	 * @param array  $col     Column.
	 * @param array  $cell    Prepared cell.
	 * @param bool   $is_head Row header cell.
	 * @param bool   $hide    Hide mode.
	 * @param bool   $cards   Cards mode (adds ARIA roles).
	 */
	private function render_cell( string $key, int $c, array $col, array $cell, bool $is_head, bool $hide, bool $cards ): void {
		$align   = $this->align_of( $col, (string) $cell['align'] );
		$classes = array( 'xtra-data-table__cell', 'xtra-data-table__cell--' . $align );
		if ( $is_head ) {
			$classes[] = 'xtra-data-table__cell--head';
		}
		if ( $col['nowrap'] ) {
			$classes[] = 'xtra-data-table__cell--nowrap';
		}
		if ( $hide && 'none' !== $col['hide'] ) {
			$classes[] = 'xtra-data-table__col--hide-' . $col['hide'];
		}

		$tag  = $is_head ? 'th' : 'td';
		$role = '';
		if ( $cards ) {
			$role = $is_head ? ' role="rowheader"' : ' role="cell"';
		}
		$scope = $is_head ? ' scope="row"' : '';
		$sort  = null !== $cell['_sort'] ? ' data-sort="' . esc_attr( (string) $cell['_sort'] ) . '"' : '';

		echo '<' . esc_attr( $tag ) . ' class="' . esc_attr( implode( ' ', $classes ) ) . '" data-label="' . esc_attr( $col['header'] ) . '"' . $scope . $role . $sort . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- all dynamic parts are escaped above; $scope/$role are static literals.

		$this->render_cell_content( $key, $col, $cell );

		echo '</' . esc_attr( $tag ) . '>';
	}

	/**
	 * Render the inner content of a cell.
	 *
	 * @param string $key  Unique render-attribute key.
	 * @param array  $col  Column.
	 * @param array  $cell Prepared cell.
	 */
	private function render_cell_content( string $key, array $col, array $cell ): void {
		$kind = $cell['kind'];

		if ( 'rich' === $kind ) {
			echo '<div class="xtra-data-table__rich">' . wp_kses_post( $this->parse_text_editor( $cell['rich'] ) ) . '</div>';
			return;
		}

		$url    = '';
		$linked = false;
		if ( in_array( $kind, array( 'icon', 'image', 'link', 'badge' ), true ) && ! empty( $cell['link']['url'] ) ) {
			$url = esc_url( (string) $cell['link']['url'] );
			if ( '' !== $url ) {
				$link = $cell['link'];
				$this->add_link_attributes( $key, $link );
				$this->add_render_attribute( $key, 'class', 'xtra-data-table__link' );
				$linked = true;
			}
		}

		if ( $linked ) {
			?>
			<a <?php $this->print_render_attribute_string( $key ); ?>>
			<?php
		}

		if ( 'image' === $kind ) {
			$this->render_cell_image( $cell );
		} else {
			$text = null !== $cell['_display'] ? $cell['_display'] : $cell['text'];
			if ( 'link' === $kind && '' === trim( wp_strip_all_tags( $text ) ) && ! empty( $cell['link']['url'] ) ) {
				$text = (string) $cell['link']['url'];
			}
			?>
			<span class="xtra-data-table__content">
				<?php if ( ! empty( $cell['icon'] ) ) : ?>
					<span class="xtra-data-table__icon"><?php Icons_Manager::render_icon( $cell['icon'], array( 'aria-hidden' => 'true' ) ); ?></span>
				<?php endif; ?>
				<?php
				if ( 'badge' === $kind ) {
					$status = 'auto' === $cell['status'] ? $this->detect_status( wp_strip_all_tags( $text ), $col['map'] ) : $cell['status'];
					?>
					<span class="xtra-data-table__badge xtra-data-table__badge--<?php echo esc_attr( $status ); ?>"><?php $this->echo_text( $text ); ?></span>
					<?php
				} elseif ( 'link' === $kind && ! $linked ) {
					$href = ! empty( $cell['link']['url'] ) ? esc_url( (string) $cell['link']['url'] ) : '';
					if ( '' !== $href ) {
						?>
						<a class="xtra-data-table__link" href="<?php echo esc_url( $href ); ?>"><?php $this->echo_text( '' !== trim( $text ) ? $text : $href ); ?></a>
						<?php
					} else {
						?>
						<span class="xtra-data-table__text"><?php $this->echo_text( $text ); ?></span>
						<?php
					}
				} elseif ( '' !== $text ) {
					?>
					<span class="xtra-data-table__text"><?php $this->echo_text( $text ); ?></span>
					<?php
				}
				?>
			</span>
			<?php
		}

		if ( $linked ) {
			echo '</a>';
		}
	}

	/**
	 * Render an image cell.
	 *
	 * @param array $cell Prepared cell.
	 */
	private function render_cell_image( array $cell ): void {
		$image = $cell['image'];
		$alt   = trim( (string) $cell['alt'] );
		$size  = $this->current_image_size;

		if ( ! empty( $image['id'] ) ) {
			$attrs = array(
				'class'    => 'xtra-data-table__img',
				'loading'  => 'lazy',
				'decoding' => 'async',
			);
			if ( '' !== $alt ) {
				$attrs['alt'] = $alt;
			}
			echo wp_get_attachment_image( (int) $image['id'], $size, false, $attrs );
			return;
		}

		$src = ! empty( $image['url'] ) ? esc_url( (string) $image['url'] ) : '';
		if ( '' === $src ) {
			return;
		}
		?>
		<img class="xtra-data-table__img" src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="lazy" decoding="async">
		<?php
	}

}
