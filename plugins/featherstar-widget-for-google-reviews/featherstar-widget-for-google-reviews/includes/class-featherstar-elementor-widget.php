<?php
/**
 * Elementor widget "Google Reviews (Featherstar)": which widget it shows and the settings of Look and reviews are
 * set in Elementor's own panel, in the same groups as the block's settings, and the widget prints the same
 * server-side HTML as the block and the shortcode. When the page is saved, the settings are saved to the widget at
 * Featherstar too (Featherstar_Sync). Loaded only when Elementor registers its widgets.
 */

defined( 'ABSPATH' ) || exit;

class Featherstar_Elementor_Widget extends \Elementor\Widget_Base {

	public function get_name() {
		return 'featherstar-reviews';
	}

	public function get_title() {
		return __( 'Google Reviews (Featherstar)', 'featherstar-widget-for-google-reviews' );
	}

	public function get_icon() {
		return 'eicon-rating';
	}

	public function get_categories() {
		return array( 'general' );
	}

	public function get_keywords() {
		return array( 'google', 'reviews', 'rating', 'stars', 'testimonials', 'featherstar' );
	}

	public function get_custom_help_url() {
		return 'https://featherstar.app/guides/google-reviews-elementor/';
	}

	public function get_script_depends() {
		return array( 'featherstar' );
	}

	public function get_style_depends() {
		return array( 'featherstar-fallback' );
	}

	/** The reviews change every day: Elementor must not cache this widget's output. */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * The list under Widget: the site's widget first, then the connected account's widgets. Featherstar is asked for
	 * them only in the admin (Elementor's editor); a visitor's page view never waits for it.
	 */
	private static function widget_choices() {
		$site  = Featherstar_Plugin::default_widget_id();
		$label = '';
		if ( '' !== $site && is_admin() ) {
			$snap  = Featherstar_Snapshot::get( $site );
			$label = is_array( $snap ) ? (string) ( $snap['source']['name'] ?? '' ) : '';
		}
		$choices = array(
			'' => '' !== $site
				/* translators: %s: the name of the widget chosen for the whole site */
				? sprintf( __( 'This site’s widget (%s)', 'featherstar-widget-for-google-reviews' ), '' !== $label ? $label : $site )
				: __( '— Choose a widget —', 'featherstar-widget-for-google-reviews' ),
		);
		foreach ( Featherstar_Plugin::account_widget_list( is_admin() ) as $w ) {
			$choices[ $w['id'] ] = $w['label'];
		}
		return $choices;
	}

	protected function register_controls() {
		$choices = self::widget_choices();
		$listed  = count( $choices ) > 1;

		$this->start_controls_section(
			'featherstar',
			array(
				'label' => __( 'Widget', 'featherstar-widget-for-google-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'widget',
			array(
				'label'       => __( 'Widget', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '',
				'options'     => $choices,
				'label_block' => true,
				'description' => $listed
					? __( 'The widgets of your Featherstar account. The site’s widget is the one chosen under Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' )
					: __( 'To choose from your widgets here, connect your Featherstar account under Featherstar → Reviews widget.', 'featherstar-widget-for-google-reviews' ),
			)
		);
		$this->add_control(
			'widget_id',
			array(
				'label'       => __( 'Use a widget ID instead', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::TEXT,
				'placeholder' => 'w_…',
				'label_block' => true,
				'description' => __( 'A widget from another Featherstar account, or demo_en for fictional demo reviews. When filled in, it is shown instead of the widget chosen above.', 'featherstar-widget-for-google-reviews' ),
				'ai'          => array( 'active' => false ),
			)
		);
		// Shown to who can save to Featherstar; kept as a hidden setting for everyone else, so their save does not lose it.
		$this->add_control(
			'sync',
			$listed && current_user_can( 'manage_options' )
				? array(
					'label'        => __( 'Save these settings to the widget at Featherstar too', 'featherstar-widget-for-google-reviews' ),
					'type'         => \Elementor\Controls_Manager::SWITCHER,
					'return_value' => 'yes',
					'default'      => 'yes',
					'label_block'  => true,
					'separator'    => 'before',
					'description'  => __( 'When you save the page, what you set below becomes the widget’s own setting: in Featherstar’s dashboard, and wherever the widget shows “as set in Featherstar”. Switch this off to change only this place.', 'featherstar-widget-for-google-reviews' ),
				)
				: array(
					'type'    => \Elementor\Controls_Manager::HIDDEN,
					'default' => 'yes',
				)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'featherstar_look',
			array(
				'label' => __( 'Look', 'featherstar-widget-for-google-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'featherstar-widget-for-google-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => Featherstar_Render::layout_options(),
			)
		);
		$this->add_control(
			'theme',
			array(
				'label'   => __( 'Theme', 'featherstar-widget-for-google-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => Featherstar_Render::theme_options(),
			)
		);
		$this->add_control(
			'accent',
			array(
				'label'       => __( 'Accent colour', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::COLOR,
				'alpha'       => false,
				'global'      => array( 'active' => false ),
				'description' => __( 'As set in Featherstar. Choose a colour to change it for this widget.', 'featherstar-widget-for-google-reviews' ),
			)
		);
		$this->add_control(
			'auto_lang',
			array(
				'label'   => __( 'Language', 'featherstar-widget-for-google-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => Featherstar_Render::lang_mode_options(),
			)
		);
		$this->add_control(
			'lang',
			array(
				'label'       => __( 'Fixed or fallback language', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '',
				'options'     => Featherstar_Render::lang_options(),
				'label_block' => true,
				'description' => __( 'The widget’s language when it is fixed, and otherwise when the widget has no translation for the page’s or the visitor’s language.', 'featherstar-widget-for-google-reviews' ),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'featherstar_reviews',
			array(
				'label' => __( 'Reviews', 'featherstar-widget-for-google-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'max',
			array(
				'label'       => __( 'How many reviews at most', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::NUMBER,
				'min'         => 0,
				'max'         => 50,
				'step'        => 1,
				'default'     => 0,
				'description' => __( '0 = as set in Featherstar.', 'featherstar-widget-for-google-reviews' ),
			)
		);
		$this->add_control(
			'min_stars',
			array(
				'label'       => __( 'Lowest rating shown', 'featherstar-widget-for-google-reviews' ),
				'type'        => \Elementor\Controls_Manager::SELECT,
				'default'     => '',
				'options'     => Featherstar_Render::stars_options(),
				'description' => __( 'Without saving to Featherstar, this shows fewer reviews than the widget’s own setting, never more.', 'featherstar-widget-for-google-reviews' ),
			)
		);
		$this->add_control(
			'sort',
			array(
				'label'   => __( 'Order', 'featherstar-widget-for-google-reviews' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => Featherstar_Render::sort_options(),
			)
		);
		$labels = Featherstar_Render::yes_no_labels();
		$this->add_control(
			'only_with_text',
			array(
				'label'   => $labels['only_with_text'],
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => '',
				'options' => Featherstar_Render::yes_no_options(),
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'featherstar_also',
			array(
				'label' => __( 'Also show', 'featherstar-widget-for-google-reviews' ),
				'tab'   => \Elementor\Controls_Manager::TAB_CONTENT,
			)
		);
		foreach ( array( 'show_reply', 'write_review', 'credit' ) as $key ) {
			$this->add_control(
				$key,
				array(
					'label'       => $labels[ $key ],
					'type'        => \Elementor\Controls_Manager::SELECT,
					'default'     => '',
					'options'     => Featherstar_Render::yes_no_options( 'credit' === $key ),
					'label_block' => true,
				)
			);
		}
		$this->end_controls_section();
	}

	protected function render() {
		$s      = $this->get_settings_for_display();
		// The typed ID wins over the list, as on Featherstar → Reviews widget; widgets saved before 0.7.4 have only the ID.
		$id     = isset( $s['widget_id'] ) ? trim( (string) $s['widget_id'] ) : '';
		$pick   = isset( $s['widget'] ) ? trim( (string) $s['widget'] ) : '';
		if ( '' === $id && '' !== $pick && Featherstar_Snapshot::valid_id( $pick ) ) {
			$id = $pick;
		}
		// The panel's settings have the names Featherstar_Render::placement() takes; it checks each of them.
		$html = Featherstar_Render::widget( '' !== $id ? $id : Featherstar_Plugin::default_widget_id(), array_intersect_key( is_array( $s ) ? $s : array(), array_flip( Featherstar_Render::PLACEMENT ) ) );
		echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built and escaped by Featherstar_Render.
	}
}
