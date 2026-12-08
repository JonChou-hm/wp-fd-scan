<?php
/**
 * Code Highlight Widget
 *
 * Elementor widget for displaying syntax-highlighted code blocks.
 *
 * @package Sweipe
 */

namespace MobiusStudio\SweipeWidgets\Elementor\Widgets;

use MobiusStudio\SweipeWidgets\Elementor\AbstractWidget;
use Elementor\Controls_Manager;

/**
 * Class CodeHighlightWidget
 *
 * Code highlight widget for Elementor.
 */
class CodeHighlightWidget extends AbstractWidget {

	/**
	 * Language display names.
	 *
	 * @var array<string, string>
	 */
	private const LANGUAGES = array(
		'php'        => 'PHP',
		'javascript' => 'JavaScript',
		'typescript' => 'TypeScript',
		'css'        => 'CSS',
		'html'       => 'HTML',
		'python'     => 'Python',
		'bash'       => 'Bash',
		'sql'        => 'SQL',
		'json'       => 'JSON',
		'yaml'       => 'YAML',
		'markdown'   => 'Markdown',
		'jsx'        => 'JSX',
		'tsx'        => 'TSX',
		'ruby'       => 'Ruby',
		'go'         => 'Go',
		'rust'       => 'Rust',
		'java'       => 'Java',
		'csharp'     => 'C#',
		'cpp'        => 'C++',
	);

	/**
	 * Monospace font options.
	 *
	 * @var array<string, string>
	 */
	private const MONOSPACE_FONTS = array(
		'monospace'                    => 'System Monospace',
		"'Fira Code', monospace"       => 'Fira Code',
		"'JetBrains Mono', monospace"  => 'JetBrains Mono',
		"'Source Code Pro', monospace" => 'Source Code Pro',
		"'Roboto Mono', monospace"     => 'Roboto Mono',
		"'IBM Plex Mono', monospace"   => 'IBM Plex Mono',
		"'Cascadia Code', monospace"   => 'Cascadia Code',
		"'Monaco', monospace"          => 'Monaco',
		"'Consolas', monospace"        => 'Consolas',
		"'Courier New', monospace"     => 'Courier New',
	);

	/**
	 * Get widget name.
	 *
	 * @return string
	 */
	public function get_name(): string {
		return 'sweipe-code-highlight';
	}

	/**
	 * Get widget title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return esc_html__( 'Code Highlight', 'sweipe-widgets-for-elementor' );
	}

	/**
	 * Get widget icon.
	 *
	 * @return string
	 */
	public function get_icon(): string {
		return 'eicon-code';
	}

	/**
	 * Get widget keywords.
	 *
	 * @return array<string>
	 */
	public function get_keywords(): array {
		return array( 'sweipe', 'code', 'highlight', 'syntax', 'programming' );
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
		$this->register_content_code_controls();
		$this->register_content_settings_controls();
		$this->register_style_container_controls();
		$this->register_style_header_controls();
		$this->register_style_code_controls();
		$this->register_style_line_numbers_controls();
		$this->register_style_highlight_controls();
		$this->register_style_copy_button_controls();
	}

	/**
	 * Register code content controls.
	 *
	 * @return void
	 */
	private function register_content_code_controls(): void {
		$this->start_controls_section(
			'section_code',
			array(
				'label' => esc_html__( 'Code', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'code_content',
			array(
				'label'       => esc_html__( 'Code', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::CODE,
				'language'    => 'text',
				'rows'        => 15,
				'default'     => "<?php\necho \"Hello World\";\n?>",
				'description' => esc_html__( 'Enter your code here.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'language',
			array(
				'label'   => esc_html__( 'Language', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => self::LANGUAGES,
				'default' => 'php',
			)
		);

		$this->add_control(
			'title',
			array(
				'label'       => esc_html__( 'Title / Filename', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_attr__( 'example.php', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Optional header title or filename.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register settings controls.
	 *
	 * @return void
	 */
	private function register_content_settings_controls(): void {
		$this->start_controls_section(
			'section_settings',
			array(
				'label' => esc_html__( 'Settings', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_line_numbers',
			array(
				'label'        => esc_html__( 'Show Line Numbers', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'highlight_lines',
			array(
				'label'       => esc_html__( 'Highlight Lines', 'sweipe-widgets-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => esc_attr__( '1,3-5,7', 'sweipe-widgets-for-elementor' ),
				'description' => esc_html__( 'Comma-separated line numbers or ranges to highlight.', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_control(
			'show_copy_button',
			array(
				'label'        => esc_html__( 'Show Copy Button', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'copy_button_text',
			array(
				'label'     => esc_html__( 'Copy Button Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Copy', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_copy_button' => 'yes',
				),
			)
		);

		$this->add_control(
			'copied_text',
			array(
				'label'     => esc_html__( 'Copied Text', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => esc_html__( 'Copied!', 'sweipe-widgets-for-elementor' ),
				'condition' => array(
					'show_copy_button' => 'yes',
				),
			)
		);

		$this->add_control(
			'word_wrap',
			array(
				'label'        => esc_html__( 'Word Wrap', 'sweipe-widgets-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => esc_html__( 'Yes', 'sweipe-widgets-for-elementor' ),
				'label_off'    => esc_html__( 'No', 'sweipe-widgets-for-elementor' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register container style controls.
	 *
	 * @return void
	 */
	private function register_style_container_controls(): void {
		$this->start_controls_section(
			'section_style_container',
			array(
				'label' => esc_html__( 'Container', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'container_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="code-highlight"]',
			'#1e1e1e'
		);

		$this->add_padding_control(
			'container_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="code-highlight"]'
		);

		$this->add_border_radius_control(
			'container_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-sweipe-widget="code-highlight"]'
		);

		$this->add_box_shadow_control( 'container_shadow', '[data-sweipe-widget="code-highlight"]' );

		$this->end_controls_section();
	}

	/**
	 * Register header style controls.
	 *
	 * @return void
	 */
	private function register_style_header_controls(): void {
		$this->start_controls_section(
			'section_style_header',
			array(
				'label'     => esc_html__( 'Header', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'title!' => '',
				),
			)
		);

		$this->add_background_control(
			'header_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-code-header]',
			'#2d2d2d'
		);

		$this->add_padding_control(
			'header_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-code-header]'
		);

		$this->add_typography_section(
			'header',
			esc_html__( 'Typography', 'sweipe-widgets-for-elementor' ),
			'[data-code-header]'
		);

		$this->add_color_control(
			'header_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-code-header]',
			'color',
			'#9ca3af'
		);

		$this->end_controls_section();
	}

	/**
	 * Register code style controls.
	 *
	 * @return void
	 */
	private function register_style_code_controls(): void {
		$this->start_controls_section(
			'section_style_code',
			array(
				'label' => esc_html__( 'Code', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'code_font_size',
			array(
				'label'      => esc_html__( 'Font Size', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em', 'rem' ),
				'range'      => array(
					'px' => array(
						'min' => 10,
						'max' => 30,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 14,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-code-content]' => 'font-size: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'code_line_height',
			array(
				'label'      => esc_html__( 'Line Height', 'sweipe-widgets-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 14,
						'max' => 50,
					),
					'em' => array(
						'min'  => 1,
						'max'  => 3,
						'step' => 0.1,
					),
				),
				'default'    => array(
					'unit' => 'em',
					'size' => 1.6,
				),
				'selectors'  => array(
					'{{WRAPPER}} [data-code-content]' => 'line-height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'code_font_family',
			array(
				'label'     => esc_html__( 'Font Family', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::SELECT,
				'options'   => self::MONOSPACE_FONTS,
				'default'   => "'Fira Code', monospace",
				'selectors' => array(
					'{{WRAPPER}} [data-code-content]' => 'font-family: {{VALUE}};',
				),
			)
		);

		$this->add_color_control(
			'code_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-code-content]',
			'color',
			'#d4d4d4'
		);

		$this->end_controls_section();
	}

	/**
	 * Register line numbers style controls.
	 *
	 * @return void
	 */
	private function register_style_line_numbers_controls(): void {
		$this->start_controls_section(
			'section_style_line_numbers',
			array(
				'label'     => esc_html__( 'Line Numbers', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_line_numbers' => 'yes',
				),
			)
		);

		$this->add_color_control(
			'line_numbers_color',
			esc_html__( 'Color', 'sweipe-widgets-for-elementor' ),
			'[data-code-line-number]',
			'color',
			'#6b7280'
		);

		$this->add_background_control(
			'line_numbers_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-code-line-number]',
			''
		);

		$this->add_control(
			'line_numbers_border_color',
			array(
				'label'     => esc_html__( 'Border Color', 'sweipe-widgets-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#374151',
				'selectors' => array(
					'{{WRAPPER}} [data-code-line-number]' => 'border-right-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register highlight style controls.
	 *
	 * @return void
	 */
	private function register_style_highlight_controls(): void {
		$this->start_controls_section(
			'section_style_highlight',
			array(
				'label' => esc_html__( 'Highlighted Lines', 'sweipe-widgets-for-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_background_control(
			'highlight_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-code-line][data-highlighted="true"]',
			'rgba(255, 255, 0, 0.1)'
		);

		$this->end_controls_section();
	}

	/**
	 * Register copy button style controls.
	 *
	 * @return void
	 */
	private function register_style_copy_button_controls(): void {
		$this->start_controls_section(
			'section_style_copy_button',
			array(
				'label'     => esc_html__( 'Copy Button', 'sweipe-widgets-for-elementor' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_copy_button' => 'yes',
				),
			)
		);

		$this->add_control(
			'copy_button_position',
			array(
				'label'   => esc_html__( 'Position', 'sweipe-widgets-for-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'top-right'    => esc_html__( 'Top Right', 'sweipe-widgets-for-elementor' ),
					'bottom-right' => esc_html__( 'Bottom Right', 'sweipe-widgets-for-elementor' ),
				),
				'default' => 'top-right',
			)
		);

		$this->start_controls_tabs( 'copy_button_tabs' );

		$this->start_controls_tab(
			'copy_button_normal',
			array(
				'label' => esc_html__( 'Normal', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_background_control(
			'copy_button_background',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]',
			'#374151'
		);

		$this->add_color_control(
			'copy_button_text_color',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]',
			'color',
			'#d1d5db'
		);

		$this->end_controls_tab();

		$this->start_controls_tab(
			'copy_button_hover',
			array(
				'label' => esc_html__( 'Hover', 'sweipe-widgets-for-elementor' ),
			)
		);

		$this->add_background_control(
			'copy_button_background_hover',
			esc_html__( 'Background', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]:hover',
			'#4b5563'
		);

		$this->add_color_control(
			'copy_button_text_color_hover',
			esc_html__( 'Text Color', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]:hover',
			'color',
			'#ffffff'
		);

		$this->end_controls_tab();

		$this->end_controls_tabs();

		$this->add_border_radius_control(
			'copy_button_border_radius',
			esc_html__( 'Border Radius', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]'
		);

		$this->add_padding_control(
			'copy_button_padding',
			esc_html__( 'Padding', 'sweipe-widgets-for-elementor' ),
			'[data-code-copy]'
		);

		$this->end_controls_section();
	}

	/**
	 * Parse highlight lines string into array of line numbers.
	 *
	 * @param string $highlight_string Comma-separated line numbers and ranges.
	 * @return array<int>
	 */
	private function parse_highlight_lines( string $highlight_string ): array {
		$lines = array();
		$parts = array_map( 'trim', explode( ',', $highlight_string ) );

		foreach ( $parts as $part ) {
			if ( empty( $part ) ) {
				continue;
			}

			if ( strpos( $part, '-' ) !== false ) {
				// Range like "3-5".
				$range = explode( '-', $part );
				if ( count( $range ) === 2 ) {
					$start = absint( $range[0] );
					$end   = absint( $range[1] );
					if ( $start > 0 && $end >= $start ) {
						for ( $i = $start; $i <= $end; $i++ ) {
							$lines[] = $i;
						}
					}
				}
			} else {
				// Single number.
				$num = absint( $part );
				if ( $num > 0 ) {
					$lines[] = $num;
				}
			}
		}

		return array_unique( $lines );
	}

	/**
	 * Get language display name.
	 *
	 * @param string $language Language key.
	 * @return string
	 */
	private function get_language_display_name( string $language ): string {
		return self::LANGUAGES[ $language ] ?? strtoupper( $language );
	}

	/**
	 * Render widget output.
	 *
	 * @return void
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();

		$code              = $settings['code_content'] ?? '';
		$language          = $settings['language'] ?? 'php';
		$title             = $settings['title'] ?? '';
		$show_line_numbers = 'yes' === ( $settings['show_line_numbers'] ?? 'yes' );
		$show_copy_button  = 'yes' === ( $settings['show_copy_button'] ?? 'yes' );
		$copy_button_text  = $settings['copy_button_text'] ?? 'Copy';
		$copied_text       = $settings['copied_text'] ?? 'Copied!';
		$word_wrap         = 'yes' === ( $settings['word_wrap'] ?? '' );
		$highlight_string  = $settings['highlight_lines'] ?? '';
		$copy_position     = $settings['copy_button_position'] ?? 'top-right';

		$highlighted_lines = $this->parse_highlight_lines( $highlight_string );
		$code_lines        = explode( "\n", $code );
		$language_display  = $this->get_language_display_name( $language );

		$has_header = ! empty( $title ) || $show_copy_button;

		?>
		<div data-sweipe-widget="code-highlight"
			data-language="<?php echo esc_attr( $language ); ?>"
			data-word-wrap="<?php echo $word_wrap ? 'true' : 'false'; ?>"
			data-copy-position="<?php echo esc_attr( $copy_position ); ?>">

			<?php if ( $has_header ) : ?>
				<div data-code-header>
					<div data-code-header-left>
						<?php if ( ! empty( $title ) ) : ?>
							<span data-code-filename><?php echo esc_html( $title ); ?></span>
						<?php endif; ?>
						<span data-code-language><?php echo esc_html( $language_display ); ?></span>
					</div>

					<?php if ( $show_copy_button && 'top-right' === $copy_position ) : ?>
						<button data-code-copy
							data-copy-text="<?php echo esc_attr( $copy_button_text ); ?>"
							data-copied-text="<?php echo esc_attr( $copied_text ); ?>">
							<svg data-copy-icon width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
								<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
								<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
							</svg>
							<svg data-check-icon width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
								<polyline points="20 6 9 17 4 12"></polyline>
							</svg>
							<span data-copy-label><?php echo esc_html( $copy_button_text ); ?></span>
						</button>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div data-code-container>
				<pre data-code-pre><code data-code-content class="language-<?php echo esc_attr( $language ); ?>">
				<?php
				foreach ( $code_lines as $line_index => $line ) :
					$line_number    = $line_index + 1;
					$is_highlighted = in_array( $line_number, $highlighted_lines, true );
					?>
<span data-code-line data-highlighted="<?php echo $is_highlighted ? 'true' : 'false'; ?>">
					<?php
					if ( $show_line_numbers ) :
						?>
						<span data-code-line-number><?php echo esc_html( $line_number ); ?></span>
						<?php
					endif;
					?>
					<span data-code-line-content><?php echo esc_html( $line ); ?></span>
</span>
					<?php
				endforeach;
				?>
				</code></pre>

				<?php if ( $show_copy_button && 'bottom-right' === $copy_position ) : ?>
					<button data-code-copy
						data-code-copy-floating
						data-copy-text="<?php echo esc_attr( $copy_button_text ); ?>"
						data-copied-text="<?php echo esc_attr( $copied_text ); ?>">
						<svg data-copy-icon width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
							<rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
							<path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
						</svg>
						<svg data-check-icon width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
							<polyline points="20 6 9 17 4 12"></polyline>
						</svg>
						<span data-copy-label><?php echo esc_html( $copy_button_text ); ?></span>
					</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
