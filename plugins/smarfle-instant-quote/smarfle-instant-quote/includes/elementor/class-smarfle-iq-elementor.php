<?php
/**
 * Elementor widget: Smarfle instant quote (drawn by the same renderer as the block and the shortcode).
 *
 * @package Smarfle_Instant_Quote
 */

defined( 'ABSPATH' ) || exit;

/**
 * The instant quote widget.
 */
class Smarfle_IQ_Elementor extends \Elementor\Widget_Base {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'smarfle-instant-quote';
	}

	/**
	 * Widget title.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Smarfle instant quote', 'smarfle-instant-quote' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-table';
	}

	/**
	 * Widget categories.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'general' );
	}

	/**
	 * Search keywords.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'quote', 'price', 'calculator', 'estimate', 'smarfle' );
	}

	/**
	 * Settings: services, heading, price wording, Book it.
	 */
	protected function register_controls() {
		$options = array();
		foreach ( Smarfle_IQ_Render::editor_data()['services'] as $s ) {
			$options[ $s['id'] ] = $s['name'];
		}
		$this->start_controls_section( 'smarfle_content', array( 'label' => __( 'Instant quote', 'smarfle-instant-quote' ) ) );
		$this->add_control(
			'heading',
			array(
				'label' => __( 'Heading', 'smarfle-instant-quote' ),
				'type'  => \Elementor\Controls_Manager::TEXT,
			)
		);
		$this->add_control(
			'services',
			array(
				'label'       => __( 'Services', 'smarfle-instant-quote' ),
				'type'        => \Elementor\Controls_Manager::SELECT2,
				'multiple'    => true,
				'options'     => $options,
				'description' => __( 'Empty = every service with a price.', 'smarfle-instant-quote' ),
			)
		);
		$this->add_control(
			'price_label',
			array(
				'label'   => __( 'Price wording', 'smarfle-instant-quote' ),
				'type'    => \Elementor\Controls_Manager::SELECT,
				'default' => 'exact',
				'options' => array(
					'exact' => __( 'Your price', 'smarfle-instant-quote' ),
					'from'  => __( 'Prices start at', 'smarfle-instant-quote' ),
				),
			)
		);
		$this->add_control(
			'book',
			array(
				'label'   => __( '"Book it" button', 'smarfle-instant-quote' ),
				'type'    => \Elementor\Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Prints the calculator.
	 */
	protected function render() {
		$s    = $this->get_settings_for_display();
		$html = Smarfle_IQ_Render::render(
			array(
				'heading'    => isset( $s['heading'] ) ? $s['heading'] : '',
				'services'   => isset( $s['services'] ) && is_array( $s['services'] ) ? $s['services'] : array(),
				'priceLabel' => isset( $s['price_label'] ) ? $s['price_label'] : 'exact',
				'showBook'   => ! isset( $s['book'] ) || 'yes' === $s['book'],
			)
		);
		echo wp_kses( $html, Smarfle_Core::allowed_html() );
	}
}
