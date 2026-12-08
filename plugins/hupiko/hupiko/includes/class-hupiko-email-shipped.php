<?php

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WC_Email_Hupiko_Shipped' ) ) {

	class WC_Email_Hupiko_Shipped extends WC_Email {

		public function __construct() {
			$this->id             = 'hupiko_shipped';
			$this->customer_email = true;
			$this->title          = __( 'Order Shipped (Hupiko)', 'hupiko' );
			$this->description    = __( 'Notification email sent to the customer when their order is shipped.', 'hupiko' );
			$this->placeholders   = array(
				'{order_number}' => '',
				'{order_date}'   => '',
				'{site_title}'   => $this->get_blogname(),
			);
			parent::__construct();
			$this->enabled = $this->get_option( 'enabled', 'yes' );
		}

		public function get_default_subject() {
			return __( 'Your order #{order_number} has been shipped 🚚', 'hupiko' );
		}

		public function get_default_heading() {
			return __( 'Your order has been shipped', 'hupiko' );
		}

		public function trigger( $order_id, $order = false ) {
			$sent = false;
			$this->setup_locale();
			if ( $order_id && ! is_a( $order, 'WC_Order' ) ) {
				$order = wc_get_order( $order_id );
			}
			if ( is_a( $order, 'WC_Order' ) ) {
				$this->object                         = $order;
				$this->recipient                      = $order->get_billing_email();
				$this->placeholders['{order_number}'] = $order->get_order_number();
				$this->placeholders['{order_date}']   = wc_format_datetime( $order->get_date_created() );
			}
			if ( $this->is_enabled() && $this->get_recipient() ) {
				$sent = (bool) $this->send( $this->get_recipient(), $this->get_subject(), $this->get_content(), $this->get_headers(), $this->get_attachments() );
			}
			$this->restore_locale();
			return $sent;
		}

		private function tracking_block_html() {
			$trackings = Hupiko_Shipping::get_trackings( $this->object );
			if ( ! $trackings ) {
				return '';
			}
			$multi = count( $trackings ) > 1;
			$html  = '<h2>' . esc_html__( 'Shipping Information', 'hupiko' ) . '</h2>';
			if ( $multi ) {
				/* translators: %d: number of shipping packages */
				$html .= '<p>' . sprintf( esc_html__( 'Your order is being shipped in %d separate packages:', 'hupiko' ), count( $trackings ) ) . '</p>';
			}
			foreach ( $trackings as $i => $tr ) {
				$html .= '<p>';
				if ( $multi ) {
					$n     = ! empty( $tr['package_ordinal'] ) ? (int) $tr['package_ordinal'] : $i + 1;
					/* translators: %d: package number */
					$html .= '<strong>' . sprintf( esc_html__( 'Package %d', 'hupiko' ), $n ) . '</strong><br>';
				}
				if ( ! empty( $tr['carrier'] ) ) {
					$html .= '<strong>' . esc_html__( 'Carrier:', 'hupiko' ) . '</strong> ' . esc_html( $tr['carrier'] ) . '<br>';
				}
				$html .= '<strong>' . esc_html__( 'Tracking No:', 'hupiko' ) . '</strong> ' . esc_html( $tr['tracking_number'] ) . '<br>';
				if ( ! empty( $tr['tracking_link'] ) ) {
					$html .= '<a href="' . esc_url( $tr['tracking_link'] ) . '" target="_blank" rel="noopener">' . esc_html__( 'Track your shipment here', 'hupiko' ) . '</a>';
				}
				$html .= '</p>';
			}
			return $html;
		}

		private function tracking_block_plain() {
			$trackings = Hupiko_Shipping::get_trackings( $this->object );
			if ( ! $trackings ) {
				return '';
			}
			$multi = count( $trackings ) > 1;
			$out   = "\n" . __( 'SHIPPING INFORMATION', 'hupiko' ) . "\n";
			if ( $multi ) {
				/* translators: %d: number of shipping packages */
				$out .= sprintf( __( 'Your order is being shipped in %d separate packages.', 'hupiko' ), count( $trackings ) ) . "\n";
			}
			foreach ( $trackings as $i => $tr ) {
				if ( $multi ) {
					$n    = ! empty( $tr['package_ordinal'] ) ? (int) $tr['package_ordinal'] : $i + 1;
					/* translators: %d: package number */
					$out .= sprintf( __( 'Package %d', 'hupiko' ), $n ) . "\n";
				}
				if ( ! empty( $tr['carrier'] ) ) {
					$out .= __( 'Carrier:', 'hupiko' ) . ' ' . $tr['carrier'] . "\n";
				}
				$out .= __( 'Tracking No:', 'hupiko' ) . ' ' . $tr['tracking_number'] . "\n";
				if ( ! empty( $tr['tracking_link'] ) ) {
					$out .= __( 'Tracking:', 'hupiko' ) . ' ' . $tr['tracking_link'] . "\n";
				}
			}
			return $out;
		}

		public function get_content_html() {
			ob_start();
			wc_get_template( 'emails/email-header.php', array( 'email_heading' => $this->get_heading(), 'email' => $this ) );
			echo '<p>' . esc_html__( 'Hello,', 'hupiko' ) . '</p>';
			/* translators: %s: order number */
			echo '<p>' . sprintf( esc_html__( 'Your order #%s has been shipped.', 'hupiko' ), esc_html( $this->object->get_order_number() ) ) . '</p>';
			echo wp_kses_post( $this->tracking_block_html() );
			if ( $this->get_additional_content() ) {
				echo wp_kses_post( wpautop( wptexturize( $this->get_additional_content() ) ) );
			}
			wc_get_template( 'emails/email-footer.php', array( 'email' => $this ) );
			return ob_get_clean();
		}

		public function get_content_plain() {
			$out  = $this->get_heading() . "\n\n";
			$out .= __( 'Hello,', 'hupiko' ) . "\n\n";
			/* translators: %s: order number */
			$out .= sprintf( __( 'Your order #%s has been shipped.', 'hupiko' ), $this->object->get_order_number() ) . "\n";
			$out .= $this->tracking_block_plain();
			if ( $this->get_additional_content() ) {
				$out .= "\n" . wp_strip_all_tags( $this->get_additional_content() ) . "\n";
			}
			return $out;
		}

		public function get_default_additional_content() {
			return '';
		}

		public function init_form_fields() {
			$this->form_fields = array(
				'enabled'            => array(
					'title'   => __( 'Enable', 'hupiko' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable this email notification', 'hupiko' ),
					'default' => 'yes',
				),
				'subject'            => array(
					'title'       => __( 'Subject', 'hupiko' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => __( 'Variables: {order_number}, {order_date}, {site_title}', 'hupiko' ),
					'placeholder' => $this->get_default_subject(),
					'default'     => '',
				),
				'heading'            => array(
					'title'       => __( 'Heading', 'hupiko' ),
					'type'        => 'text',
					'desc_tip'    => true,
					'description' => __( 'Variables: {order_number}, {order_date}, {site_title}', 'hupiko' ),
					'placeholder' => $this->get_default_heading(),
					'default'     => '',
				),
				'additional_content' => array(
					'title'       => __( 'Additional Content', 'hupiko' ),
					'type'        => 'textarea',
					'description' => __( 'Text to be added at the bottom of the email.', 'hupiko' ),
					'css'         => 'width:400px;height:75px;',
					'default'     => $this->get_default_additional_content(),
					'desc_tip'    => true,
				),
				'email_type'         => array(
					'title'   => __( 'Email Type', 'hupiko' ),
					'type'    => 'select',
					'default' => 'html',
					'class'   => 'email_type wc-enhanced-select',
					'options' => $this->get_email_type_options(),
				),
			);
		}
	}
}
