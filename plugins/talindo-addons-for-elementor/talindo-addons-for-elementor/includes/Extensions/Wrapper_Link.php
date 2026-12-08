<?php
namespace Xtra\Addons\Extensions;

use Elementor\Controls_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Xtra Wrapper Link — make ANY widget or container clickable.
 *
 * Adds an "Xtra Wrapper Link" section to the Advanced tab: enable switch, URL (dynamic tags), open in a new
 * tab, nofollow, optional accessible name and an optional device scope. The server only validates the URL and
 * prints data attributes on the element wrapper; a tiny delegated frontend script does the navigating and the
 * keyboard / assistive-technology wiring (see assets/src/extensions/wrapper-link).
 *
 * Limitation (by design): Elementor renders widgets as <div>s, so a real <a> cannot wrap arbitrary markup.
 * The wrapper therefore behaves like a link (role="link", Enter key, middle click, modifier keys) but search
 * engines do not see an <a href> — keep SEO-critical links as real Button / Heading links.
 */
final class Wrapper_Link extends Extension_Base {

	/** URL schemes a wrapper link may use. Anything else (javascript:, data:, vbscript: …) is dropped. */
	private const PROTOCOLS = array( 'http', 'https', 'mailto', 'tel', 'sms', 'whatsapp' );

	public static function get_info(): array {
		return array(
			'label'       => esc_html__( 'Xtra Wrapper Link', 'talindo-addons-for-elementor' ),
			'description' => esc_html__( 'Make any widget or container a clickable link (Advanced tab → Xtra Wrapper Link): dynamic URLs, new tab, nofollow, accessible name and a mobile / tablet / desktop scope. About 5 KB, only on pages that use it.', 'talindo-addons-for-elementor' ),
		);
	}

	public function init(): void {
		// Controls: widgets (shared "common" stack) and containers.
		add_action( 'elementor/element/common/_section_style/after_section_end', array( $this, 'register_controls' ) );
		add_action( 'elementor/element/container/section_layout/after_section_end', array( $this, 'register_controls' ) );

		// Frontend.
		add_action( 'elementor/frontend/widget/before_render', array( $this, 'before_render' ) );
		add_action( 'elementor/frontend/container/before_render', array( $this, 'before_render' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_for_page' ), 20 );

		// Editor preview (dotted outline hint only, the link never fires there).
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	// -------------------------------------------------------------------------
	// Controls
	// -------------------------------------------------------------------------

	/**
	 * @param \Elementor\Controls_Stack $element Widget "common" stack or container.
	 */
	public function register_controls( $element ): void {
		$on = array( 'xtra_wlink_enable' => 'yes' );

		$element->start_controls_section(
			'xtra_wlink_section',
			array(
				'label' => esc_html__( 'Xtra Wrapper Link', 'talindo-addons-for-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			'xtra_wlink_intro',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'Turn the whole widget or container into a link. Buttons, links and form fields inside it keep working on their own.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
			)
		);

		$element->add_control(
			'xtra_wlink_enable',
			array(
				'label'        => esc_html__( 'Link the whole element', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'prefix_class' => 'xtra-wlink-',
				'render_type'  => 'template',
			)
		);

		$element->add_control(
			'xtra_wlink_url',
			array(
				'label'         => esc_html__( 'Link', 'talindo-addons-for-elementor' ),
				'type'          => Controls_Manager::URL,
				'placeholder'   => esc_html__( 'https://your-link.com', 'talindo-addons-for-elementor' ),
				'description'   => esc_html__( 'Supports http(s), mailto:, tel:, sms:, whatsapp: and #anchors. Click the database icon to use a dynamic link (post URL, ACF field…).', 'talindo-addons-for-elementor' ),
				'dynamic'       => array( 'active' => true ),
				'show_external' => true,
				'default'       => array(
					'url'         => '',
					'is_external' => false,
					'nofollow'    => false,
				),
				'label_block'   => true,
				'render_type'   => 'template',
				'condition'     => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_label',
			array(
				'label'       => esc_html__( 'Accessible name (optional)', 'talindo-addons-for-elementor' ),
				'type'        => Controls_Manager::TEXT,
				'dynamic'     => array( 'active' => true ),
				'placeholder' => esc_html__( 'e.g. Read the full story', 'talindo-addons-for-elementor' ),
				'description' => esc_html__( 'What screen readers announce. Left empty, the first heading inside the element is used.', 'talindo-addons-for-elementor' ),
				'label_block' => true,
				'render_type' => 'template',
				'condition'   => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_scope',
			array(
				'label'        => esc_html__( 'Active on', 'talindo-addons-for-elementor' ),
				'type'         => Controls_Manager::SELECT,
				'default'      => 'all',
				'options'      => array(
					'all'            => esc_html__( 'All devices', 'talindo-addons-for-elementor' ),
					'desktop'        => esc_html__( 'Desktop only', 'talindo-addons-for-elementor' ),
					'tablet'         => esc_html__( 'Tablet only', 'talindo-addons-for-elementor' ),
					'mobile'         => esc_html__( 'Mobile only', 'talindo-addons-for-elementor' ),
					'tablet-mobile'  => esc_html__( 'Tablet and mobile', 'talindo-addons-for-elementor' ),
					'desktop-tablet' => esc_html__( 'Desktop and tablet', 'talindo-addons-for-elementor' ),
				),
				'description'  => esc_html__( 'Uses your Elementor breakpoints. Outside the chosen devices the element is not clickable.', 'talindo-addons-for-elementor' ),
				'prefix_class' => 'xtra-wlink-scope-',
				'render_type'  => 'template',
				'condition'    => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_ring_heading',
			array(
				'label'     => esc_html__( 'Keyboard focus ring', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_ring_color',
			array(
				'label'     => esc_html__( 'Color', 'talindo-addons-for-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}}' => '--xtra-wlink-ring: {{VALUE}};' ),
				'condition' => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_ring_width',
			array(
				'label'      => esc_html__( 'Width', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => 1,
						'max'  => 8,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-wlink-ring-w: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_ring_offset',
			array(
				'label'      => esc_html__( 'Offset', 'talindo-addons-for-elementor' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min'  => -8,
						'max'  => 16,
						'step' => 1,
					),
				),
				'selectors'  => array( '{{WRAPPER}}' => '--xtra-wlink-ring-o: {{SIZE}}{{UNIT}};' ),
				'condition'  => $on,
			)
		);

		$element->add_control(
			'xtra_wlink_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => esc_html__( 'How it works: a small script makes the element behave like a link (click, middle click, Ctrl/Cmd/Shift-click, Enter key, role="link"). It cannot print a real <a> around arbitrary markup, so search engines do not follow this link — use a real Button or Heading link for SEO-critical links. The link is switched off inside the editor; a dotted outline marks linked elements instead.', 'talindo-addons-for-elementor' ),
				'content_classes' => 'elementor-descriptor',
				'separator'       => 'before',
				'condition'       => $on,
			)
		);

		$element->end_controls_section();
	}

	// -------------------------------------------------------------------------
	// Frontend
	// -------------------------------------------------------------------------

	/**
	 * Validate the link and print the data attributes the frontend script reads.
	 *
	 * @param \Elementor\Element_Base $element Widget or container being rendered.
	 */
	public function before_render( $element ): void {
		if ( 'yes' !== $element->get_settings( 'xtra_wlink_enable' ) ) {
			return;
		}

		$link = $element->get_settings_for_display( 'xtra_wlink_url' );
		if ( ! is_array( $link ) || empty( $link['url'] ) ) {
			return;
		}

		$url = esc_url( (string) $link['url'], self::PROTOCOLS );
		if ( '' === $url ) {
			return;
		}

		// A new tab only makes sense for real web pages, never for #anchors, mailto:, tel: …
		$new_tab = ! empty( $link['is_external'] ) && 1 === preg_match( '#^https?://#i', $url );

		$scope = (string) $element->get_settings( 'xtra_wlink_scope' );
		if ( ! in_array( $scope, array( 'all', 'desktop', 'tablet', 'mobile', 'tablet-mobile', 'desktop-tablet' ), true ) ) {
			$scope = 'all';
		}

		$attributes = array(
			'data-xtra-wlink'       => $url,
			'data-xtra-wlink-scope' => $scope,
		);

		if ( $new_tab ) {
			$attributes['data-xtra-wlink-new']  = '1';
			$attributes['data-xtra-wlink-hint'] = __( 'opens in a new tab', 'talindo-addons-for-elementor' );
		}
		if ( ! empty( $link['nofollow'] ) ) {
			$attributes['data-xtra-wlink-rel'] = 'nofollow';
		}

		$label = sanitize_text_field( (string) $element->get_settings_for_display( 'xtra_wlink_label' ) );
		if ( '' !== $label ) {
			$attributes['data-xtra-wlink-label'] = $label;
		}

		$element->add_render_attribute( '_wrapper', $attributes );

		$this->enqueue_assets();
	}

	public function enqueue_assets(): void {
		wp_enqueue_style( 'xtra-wrapper-link' );
		wp_enqueue_script( 'xtra-wrapper-link' );
	}

	/**
	 * On singular pages whose Elementor data uses a wrapper link, enqueue early so the stylesheet is in <head>.
	 * Elsewhere (templates, archives) the assets are enqueued on demand in before_render().
	 */
	public function maybe_enqueue_for_page(): void {
		if ( ! is_singular() ) {
			return;
		}
		$post_id = get_queried_object_id();
		if ( ! $post_id ) {
			return;
		}
		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) && false !== strpos( $data, '"xtra_wlink_enable":"yes"' ) ) {
			$this->enqueue_assets();
		}
	}
}
