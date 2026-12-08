<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;

class Quickout_Widget_Next_Step_Button extends Widget_Base {

	public function get_name() {
		return 'quickout-next-step-button';
	}

	public function get_title() {
		return __( 'Quickout Next Step Button', 'quickout' );
	}

	public function get_icon() {
		return 'eicon-arrow-right';
	}

	public function get_categories() {
		return array( 'quickout' );
	}

	public function get_keywords() {
		return array( 'funnel', 'button', 'checkout' );
	}

	protected function register_controls() {
		$this->start_controls_section(
			'section_settings',
			array( 'label' => __( 'Settings', 'quickout' ) )
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Button text', 'quickout' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Continue', 'quickout' ),
			)
		);

		$this->add_control(
			'product_id',
			array(
				'label'       => __( 'Product ID to add to cart (optional)', 'quickout' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'description' => __( 'Leave 0 to just link forward without adding anything to the cart.', 'quickout' ),
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		$settings   = $this->get_settings_for_display();
		$post_id    = get_the_ID();
		$next_url   = Quickout_Step_Router::get_next_step_url( $post_id );
		$product_id = isset( $settings['product_id'] ) ? absint( $settings['product_id'] ) : 0;

		if ( ! $next_url ) {
			if ( current_user_can( 'edit_posts' ) ) {
				echo '<p style="color:#b32d2e;">' . esc_html__( 'Quickout: this page isn\'t assigned to a funnel step with a "next" page yet.', 'quickout' ) . '</p>';
			}
			return;
		}

		if ( $product_id ) {
			$next_url = add_query_arg( 'add-to-cart', $product_id, $next_url );
		}

		$text = ! empty( $settings['button_text'] ) ? $settings['button_text'] : __( 'Continue', 'quickout' );
		?>
		<a class="quickout-next-step-btn elementor-button" href="<?php echo esc_url( $next_url ); ?>">
			<?php echo esc_html( $text ); ?>
		</a>
		<?php
	}
}
