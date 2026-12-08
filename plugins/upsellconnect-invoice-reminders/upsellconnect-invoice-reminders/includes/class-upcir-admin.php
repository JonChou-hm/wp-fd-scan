<?php
/**
 * Settings tab (WooCommerce > Settings > Invoices & Reminders) and the order meta box.
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'ABSPATH' ) || exit;

class UPCIR_Admin {

	const TAB = 'upcir_invoices';

	const PRO_URL = 'https://jarvy.upsellconnect.com/w/shannon/wp-pro/invoice-reminders?bron=wp-lite';

	public static function init() {
		add_filter( 'woocommerce_settings_tabs_array', array( __CLASS__, 'add_tab' ), 50 );
		add_action( 'woocommerce_settings_' . self::TAB, array( __CLASS__, 'output' ) );
		add_action( 'woocommerce_update_options_' . self::TAB, array( __CLASS__, 'save' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_box' ), 30 );
		add_filter( 'plugin_action_links_' . plugin_basename( UPCIR_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function add_tab( $tabs ) {
		$tabs[ self::TAB ] = __( 'Invoices & Reminders', 'upsellconnect-invoice-reminders' );
		return $tabs;
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=' . self::TAB ) ) . '">' . esc_html__( 'Settings', 'upsellconnect-invoice-reminders' ) . '</a>' );
		$links[] = '<a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener noreferrer" style="font-weight:600">' . esc_html__( 'Go Pro', 'upsellconnect-invoice-reminders' ) . '</a>';
		return $links;
	}

	public static function fields() {
		$emails = array();
		if ( function_exists( 'WC' ) && WC()->mailer() ) {
			foreach ( WC()->mailer()->get_emails() as $email ) {
				if ( $email->is_customer_email() ) {
					$emails[ $email->id ] = $email->get_title();
				}
			}
		}
		$sent = (int) get_option( 'upcir_stats_sent', 0 );
		return array(
			array(
				'title' => __( 'Invoice PDF', 'upsellconnect-invoice-reminders' ),
				'type'  => 'title',
				'desc'  => __( 'Every order gets a sequential invoice number and a clean, text-based PDF invoice.', 'upsellconnect-invoice-reminders' ) . ' <a href="' . esc_url( self::PRO_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Pro adds your logo, credit notes and packing slips, bulk invoice export and reminder reports.', 'upsellconnect-invoice-reminders' ) . '</a>',
				'id'    => 'upcir_invoice_section',
			),
			array( 'title' => __( 'Shop name on invoice', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_shop_name', 'type' => 'text', 'default' => '', 'placeholder' => get_bloginfo( 'name' ) ),
			array( 'title' => __( 'Shop details', 'upsellconnect-invoice-reminders' ), 'desc' => __( 'Address, VAT/Chamber of Commerce number, bank account. One item per line.', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_shop_details', 'type' => 'textarea', 'css' => 'min-height:90px;width:400px' ),
			array( 'title' => __( 'Invoice number prefix', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_prefix', 'type' => 'text', 'default' => 'INV-' ),
			array( 'title' => __( 'Next invoice number', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_next_number', 'type' => 'number', 'default' => 1, 'custom_attributes' => array( 'min' => 1 ) ),
			array( 'title' => __( 'Accent colour', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_accent', 'type' => 'color', 'default' => '#7f54b3', 'css' => 'width:6em' ),
			array( 'title' => __( 'Footer text', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_footer', 'type' => 'text', 'default' => '', 'css' => 'width:400px' ),
			array( 'title' => __( 'Show shipping address', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_show_shipping', 'type' => 'checkbox', 'default' => 'yes' ),
			array(
				'title'   => __( 'Attach invoice to emails', 'upsellconnect-invoice-reminders' ),
				'id'      => 'upcir_attach_emails',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'options' => $emails,
				'default' => array( 'customer_processing_order', 'customer_completed_order', 'customer_invoice' ),
			),
			array( 'type' => 'sectionend', 'id' => 'upcir_invoice_section' ),

			array(
				'title' => __( 'Payment reminders', 'upsellconnect-invoice-reminders' ),
				'type'  => 'title',
				/* translators: %d: number of reminders sent */
				'desc'  => sprintf( __( 'Automatically remind customers who did not finish paying (failed card payment, bank transfer still on hold). Each reminder contains a one-click payment link and the invoice. Reminders sent so far: %d.', 'upsellconnect-invoice-reminders' ), $sent ),
				'id'    => 'upcir_reminder_section',
			),
			array( 'title' => __( 'Enable reminders', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_reminders_enabled', 'type' => 'checkbox', 'default' => 'no' ),
			array(
				'title'   => __( 'Remind orders with status', 'upsellconnect-invoice-reminders' ),
				'id'      => 'upcir_statuses',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'options' => array(
					'pending' => __( 'Pending payment', 'upsellconnect-invoice-reminders' ),
					'on-hold' => __( 'On hold', 'upsellconnect-invoice-reminders' ),
					'failed'  => __( 'Failed', 'upsellconnect-invoice-reminders' ),
				),
				'default' => array( 'pending', 'on-hold' ),
			),
			array( 'title' => __( 'First reminder after (days)', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_first_after_days', 'type' => 'number', 'default' => 3, 'custom_attributes' => array( 'min' => 0, 'step' => '0.5' ) ),
			array( 'title' => __( 'Repeat every (days)', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_repeat_days', 'type' => 'number', 'default' => 4, 'custom_attributes' => array( 'min' => 1, 'step' => '0.5' ) ),
			array( 'title' => __( 'Maximum reminders per order', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_max_reminders', 'type' => 'number', 'default' => 2, 'custom_attributes' => array( 'min' => 1, 'max' => 10 ) ),
			array( 'title' => __( 'Attach invoice PDF to reminder', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_attach_to_reminder', 'type' => 'checkbox', 'default' => 'yes' ),
			array( 'title' => __( 'Subject', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_subject', 'type' => 'text', 'default' => 'Reminder: order #{order_number} is still unpaid', 'css' => 'width:400px' ),
			array(
				'title'   => __( 'Template (used without AI)', 'upsellconnect-invoice-reminders' ),
				'desc'    => __( 'Placeholders: {first_name} {order_number} {total} {days} {shop_name} {pay_link}', 'upsellconnect-invoice-reminders' ),
				'id'      => 'upcir_template',
				'type'    => 'textarea',
				'default' => UPCIR_Reminders::default_template(),
				'css'     => 'min-height:180px;width:400px',
			),
			array( 'type' => 'sectionend', 'id' => 'upcir_reminder_section' ),

			array(
				'title' => __( 'AI writing (optional)', 'upsellconnect-invoice-reminders' ),
				'type'  => 'title',
				'desc'  => __( 'Let AI write a personal reminder for every order (mentions the products, gets a bit more direct on the 2nd reminder). Uses the WordPress AI Client (WordPress 7.0+) with the provider the site owner configured; if no provider is available or the AI fails, the template above is used. The order data in the prompt (first name, order number, products, total) is sent to that provider.', 'upsellconnect-invoice-reminders' ),
				'id'    => 'upcir_ai_section',
			),
			array(
				'title'   => __( 'Write reminders with AI', 'upsellconnect-invoice-reminders' ),
				'desc'    => __( 'Use the AI provider configured in WordPress (Settings > AI).', 'upsellconnect-invoice-reminders' ),
				'id'      => 'upcir_ai_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array( 'title' => __( 'Language', 'upsellconnect-invoice-reminders' ), 'desc' => __( 'Empty = site language.', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_ai_language', 'type' => 'text', 'default' => '' ),
			array(
				'title'   => __( 'Tone', 'upsellconnect-invoice-reminders' ),
				'id'      => 'upcir_ai_tone',
				'type'    => 'select',
				'options' => array(
					'friendly'     => __( 'Friendly', 'upsellconnect-invoice-reminders' ),
					'professional' => __( 'Professional', 'upsellconnect-invoice-reminders' ),
					'short'        => __( 'Short and direct', 'upsellconnect-invoice-reminders' ),
				),
				'default' => 'friendly',
			),
			array( 'title' => __( 'Extra instructions', 'upsellconnect-invoice-reminders' ), 'id' => 'upcir_ai_instructions', 'type' => 'textarea', 'default' => '', 'placeholder' => __( 'e.g. mention our free returns, use "je" instead of "u"', 'upsellconnect-invoice-reminders' ), 'css' => 'width:400px' ),
			array( 'type' => 'sectionend', 'id' => 'upcir_ai_section' ),
		);
	}

	public static function output() {
		WC_Admin_Settings::output_fields( self::fields() );
	}

	public static function save() {
		check_admin_referer( 'woocommerce-settings' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'upsellconnect-invoice-reminders' ), 403 );
		}
		WC_Admin_Settings::save_fields( self::fields() );
	}

	public static function meta_box() {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'upcir-invoice', __( 'Invoice & reminders', 'upsellconnect-invoice-reminders' ), array( __CLASS__, 'render_box' ), $screen, 'side', 'high' );
		}
	}

	public static function render_box( $post_or_order ) {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order->ID );
		if ( ! $order ) {
			return;
		}
		$num  = $order->get_meta( '_upcir_invoice_number' );
		$sent = (int) $order->get_meta( '_upcir_reminders_sent' );
		$last = (int) $order->get_meta( '_upcir_last_reminder' );
		echo '<p>' . esc_html__( 'Invoice number:', 'upsellconnect-invoice-reminders' ) . ' <strong>' . esc_html( $num ? $num : __( '(assigned on first download)', 'upsellconnect-invoice-reminders' ) ) . '</strong></p>';
		echo '<p><a class="button button-primary" target="_blank" href="' . esc_url( UPCIR_Invoice::download_url( $order ) ) . '">' . esc_html__( 'Download invoice PDF', 'upsellconnect-invoice-reminders' ) . '</a></p>';
		echo '<p>' . esc_html__( 'Payment reminders sent:', 'upsellconnect-invoice-reminders' ) . ' <strong>' . (int) $sent . '</strong>';
		if ( $last ) {
			echo '<br><small>' . esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last ) ) . '</small>';
		}
		echo '</p>';
		if ( ! $order->is_paid() ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=upcir_send_reminder&order_id=' . $order->get_id() ), 'upcir_send_reminder_' . $order->get_id() );
			echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Send payment reminder now', 'upsellconnect-invoice-reminders' ) . '</a></p>';
		}
	}
}
