<?php
/**
 * "Courier shipment" box on the order screen: delivery details, waybill and
 * its lifecycle actions.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Admin;

use BulCommerce\Shipping\CancelOutcome;
use BulCommerce\Shipping\CourierError;
use BulCommerce\Shipping\Checkout\DeliveryDateDisplay;
use BulCommerce\Shipping\Checkout\DeliveryDates;
use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\TrackingStatus;
use BulCommerce\Shipping\Waybill;
use BulCommerce\Shipping\WaybillService;
use BulCommerce\Vat\Money;

final class ShipmentPanel {

	private WaybillService $service;

	public function __construct( ?WaybillService $service = null ) {
		$this->service = $service ?? new WaybillService();
	}

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_post_bulcom_waybill_action', array( $this, 'handle' ) );
		add_action( 'admin_post_bulcom_waybill_label', array( $this, 'label' ) );
		add_action( 'admin_post_bulcom_waybill_print', array( $this, 'print_page' ) );
		add_action( 'admin_notices', array( $this, 'flash' ) );
		add_action( 'admin_footer', array( $this, 'title_actions' ) );
	}

	/** The order being edited on the order screen (HPOS or posts), if any. */
	private static function edited_order(): ?\WC_Order {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$ids    = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$ids[] = wc_get_page_screen_id( 'shop-order' );
		}
		if ( ! $screen || ! in_array( $screen->id, $ids, true ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return null;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which order is shown, nothing is changed.
		$id    = absint( wp_unslash( $_GET['id'] ?? ( $_GET['post'] ?? 0 ) ) );
		$order = $id ? wc_get_order( $id ) : null;
		return $order instanceof \WC_Order ? $order : null;
	}

	/**
	 * Waybill buttons next to the screen title ("Add order"): create, or view and print the label.
	 * WordPress has no hook for title actions, so they are moved there from the footer.
	 */
	public function title_actions(): void {
		$order = self::edited_order();
		if ( ! $order ) {
			return;
		}
		$waybill = WaybillService::active( $order );
		$links   = array();
		if ( $waybill ) {
			$label   = wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_waybill_label&order_id=' . $order->get_id() ), 'bulcom_waybill_' . $order->get_id() );
			$print   = wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_waybill_print&order_id=' . $order->get_id() ), 'bulcom_waybill_' . $order->get_id() );
			$links[] = sprintf( '<span class="bulcom-title-waybill">%s</span>', esc_html( sprintf( /* translators: %s: waybill number */ __( 'Waybill %s', 'bulcommerce' ), $waybill->number ) ) );
			// Opened in a pop-up over the order (the links still work on their own).
			$links[] = sprintf( '<a class="page-title-action" href="%1$s" target="_blank" rel="noopener" data-bulcom-label="%2$s">%3$s</a>', esc_url( $label ), esc_url( $label ), esc_html__( 'View label', 'bulcommerce' ) );
			$links[] = sprintf( '<a class="page-title-action bulcom-title-primary" href="%1$s" target="_blank" rel="noopener" data-bulcom-label="%2$s" data-bulcom-print="1">%3$s</a>', esc_url( $print ), esc_url( $label ), esc_html__( 'Print label', 'bulcommerce' ) );
			if ( self::cancellable( $waybill ) ) {
				$cancel  = wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'bulcom_waybill_action',
							'do'       => 'cancel',
							'order_id' => $order->get_id(),
						),
						admin_url( 'admin-post.php' )
					),
					'bulcom_waybill_' . $order->get_id()
				);
				$links[] = sprintf(
					'<a class="page-title-action bulcom-title-danger" href="%1$s" onclick="return confirm(%2$s)">%3$s</a>',
					esc_url( $cancel ),
					esc_attr( wp_json_encode( __( 'Cancel this waybill at the courier?', 'bulcommerce' ) ) ),
					esc_html__( 'Cancel waybill', 'bulcommerce' )
				);
			}
		} elseif ( Delivery::from_order( $order ) && ! WaybillService::uncertain( $order ) ) {
			$create  = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'bulcom_waybill_action',
						'do'       => 'create',
						'order_id' => $order->get_id(),
					),
					admin_url( 'admin-post.php' )
				),
				'bulcom_waybill_' . $order->get_id()
			);
			$links[] = sprintf( '<a class="page-title-action bulcom-title-primary" href="%1$s">%2$s</a>', esc_url( $create ), esc_html__( 'Create waybill', 'bulcommerce' ) );
		}
		if ( ! $links ) {
			return;
		}
		echo '<template id="bulcom-title-actions">' . implode( '', $links ) . '</template>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		wp_register_style( 'bulcom-waybill-actions', false, array(), BULCOMMERCE_VERSION );
		wp_enqueue_style( 'bulcom-waybill-actions' );
		wp_add_inline_style(
			'bulcom-waybill-actions',
			'.bulcom-title-primary{background:#2271b1!important;border-color:#2271b1!important;color:#fff!important}.bulcom-title-primary:hover{background:#135e96!important;border-color:#135e96!important}'
			. '.bulcom-title-danger,.bulcom-sp-cancel{color:#b32d2e!important;border-color:#b32d2e!important}.bulcom-title-danger:hover,.bulcom-sp-cancel:hover{background:#b32d2e!important;border-color:#b32d2e!important;color:#fff!important}'
			. '.bulcom-title-waybill{display:inline-block;margin-left:10px;padding:2px 8px;border-radius:3px;background:#e5f0fa;color:#135e96;font-size:13px;vertical-align:middle;position:relative;top:-3px}'
			. '.bulcom-label-modal{position:fixed;inset:0;z-index:100000;display:flex;align-items:center;justify-content:center;padding:24px;background:rgba(0,0,0,.6)}'
			. '.bulcom-label-modal[hidden]{display:none}'
			. '.bulcom-label-modal__box{display:flex;flex-direction:column;width:min(760px,100%);height:min(88vh,900px);background:#fff;border-radius:8px;box-shadow:0 10px 40px rgba(0,0,0,.3);overflow:hidden}'
			. '.bulcom-label-modal__bar{display:flex;align-items:center;gap:8px;padding:10px 12px 10px 16px;border-bottom:1px solid #dcdcde}'
			. '.bulcom-label-modal__title{flex:1;margin:0;font-size:14px;font-weight:600}'
			. '.bulcom-label-modal__close{border:0;background:none;font-size:22px;line-height:1;cursor:pointer;color:#50575e;padding:4px 8px}'
			. '.bulcom-label-modal iframe{flex:1;width:100%;border:0;background:#525659}'
		);
		if ( $waybill ) {
			printf(
				'<div class="bulcom-label-modal" id="bulcom-label-modal" hidden role="dialog" aria-modal="true" aria-labelledby="bulcom-label-modal-title"><div class="bulcom-label-modal__box"><div class="bulcom-label-modal__bar"><h2 class="bulcom-label-modal__title" id="bulcom-label-modal-title">%1$s</h2><button type="button" class="button button-primary" data-bulcom-modal-print>%2$s</button><button type="button" class="bulcom-label-modal__close" data-bulcom-modal-close aria-label="%3$s">&times;</button></div><iframe title="%1$s"></iframe></div></div>',
				esc_html( sprintf( /* translators: %s: waybill number */ __( 'Waybill %s', 'bulcommerce' ), $waybill ? $waybill->number : '' ) ),
				esc_html__( 'Print', 'bulcommerce' ),
				esc_attr__( 'Close', 'bulcommerce' )
			);
		}
		wp_print_inline_script_tag(
			"(function(){var t=document.getElementById('bulcom-title-actions');var wrap=document.querySelector('.wrap');if(!t||!wrap){return;}var anchor=wrap.querySelector('.page-title-action')||wrap.querySelector('.wp-heading-inline');if(!anchor){return;}var nodes=Array.prototype.slice.call(t.content.childNodes);nodes.reverse().forEach(function(n){anchor.parentNode.insertBefore(n,anchor.nextSibling);});"
			. "var modal=document.getElementById('bulcom-label-modal');if(!modal){return;}var frame=modal.querySelector('iframe');var wantPrint=false;var last=null;"
			. "function print(){try{frame.contentWindow.focus();frame.contentWindow.print();}catch(e){window.open(frame.src,'_blank');}}"
			. "function close(){modal.hidden=true;frame.removeAttribute('src');if(last){last.focus();}}"
			. "frame.addEventListener('load',function(){if(wantPrint&&frame.getAttribute('src')){wantPrint=false;setTimeout(print,500);}});"
			. "document.addEventListener('click',function(e){var a=e.target.closest('[data-bulcom-label]');if(a){e.preventDefault();last=a;wantPrint=!!a.getAttribute('data-bulcom-print');if(frame.getAttribute('src')===a.getAttribute('data-bulcom-label')&&!modal.hidden){if(wantPrint){wantPrint=false;print();}return;}frame.setAttribute('src',a.getAttribute('data-bulcom-label'));modal.hidden=false;modal.querySelector('[data-bulcom-modal-close]').focus();return;}"
			. "if(e.target.closest('[data-bulcom-modal-print]')){print();return;}if(e.target.closest('[data-bulcom-modal-close]')||e.target===modal){close();}});"
			. "document.addEventListener('keydown',function(e){if('Escape'===e.key&&!modal.hidden){close();}});})();"
		);
	}

	/** Whether a waybill can still be cancelled at the courier (a delivered or returned one cannot). */
	private static function cancellable( Waybill $waybill ): bool {
		$status = $waybill->status;
		return ! $status || ! in_array( $status->state, array( TrackingStatus::DELIVERED, TrackingStatus::RETURNED ), true );
	}

	/** A page that opens the label and the browser's print dialog for it. */
	public function print_page(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );
		check_admin_referer( 'bulcom_waybill_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$label = wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_waybill_label&order_id=' . $order_id ), 'bulcom_waybill_' . $order_id );
		nocache_headers();
		?>
		<!doctype html>
		<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
		<head>
			<meta charset="utf-8">
			<title><?php echo esc_html( sprintf( /* translators: %d: order number */ __( 'Label - order #%d', 'bulcommerce' ), $order_id ) ); ?></title>
			<?php // A page of its own (no wp_head), printed straight to the browser: its styles cannot be enqueued. ?>
			<style>html,body{margin:0;height:100%;font:14px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;background:#525659}iframe{display:block;border:0;width:100%;height:calc(100% - 40px)}p{margin:0;height:40px;display:flex;align-items:center;justify-content:center;gap:12px;color:#fff}a,button{color:#fff;background:#2271b1;border:0;border-radius:3px;padding:6px 12px;font:inherit;text-decoration:none;cursor:pointer}</style>
		</head>
		<body>
			<p><button type="button" id="bulcom-print"><?php esc_html_e( 'Print', 'bulcommerce' ); ?></button> <a href="<?php echo esc_url( $label ); ?>"><?php esc_html_e( 'Open the label', 'bulcommerce' ); ?></a></p>
			<iframe id="bulcom-label" src="<?php echo esc_url( $label ); ?>" title="<?php esc_attr_e( 'Label', 'bulcommerce' ); ?>"></iframe>
			<?php
			wp_print_inline_script_tag( "(function(){var f=document.getElementById('bulcom-label');function go(){try{f.contentWindow.focus();f.contentWindow.print();}catch(e){window.print();}}document.getElementById('bulcom-print').addEventListener('click',go);f.addEventListener('load',function(){setTimeout(go,600);});})();" );
			?>
		</body>
		</html>
		<?php
		exit;
	}

	public function add_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bulcom-shipment', __( 'Courier shipment', 'bulcommerce' ), array( $this, 'render' ), $screen, 'side', 'high' );
		}
	}

	/** @param \WP_Post|\WC_Order $object */
	/** A date and time written in the site's own timezone (the courier request's window), as a timestamp. */
	private static function site_time( string $value ): int {
		try {
			return ( new \DateTimeImmutable( $value, wp_timezone() ) )->getTimestamp();
		} catch ( \Exception ) {
			return (int) strtotime( $value );
		}
	}

	public function render( $object ): void {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$delivery = Delivery::from_order( $order );
		$waybill  = WaybillService::active( $order );

		if ( ! $delivery && ! $waybill ) {
			echo '<p>' . esc_html__( 'This order was not placed with a courier delivery method.', 'bulcommerce' ) . '</p>';
			$this->found_at_courier( $order );
			$this->set_up_form( $order );
			$this->attach_form( $order );
			return;
		}
		if ( $delivery ) {
			$office = \BulCommerce\Shipping\OfficeAddress::lines( $delivery );
			printf(
				'<p><strong>%1$s</strong> - %2$s<br>%3$s%4$s</p>',
				esc_html( ( CourierProfiles::all()[ $delivery->courier ] ?? null )?->name() ?? $delivery->courier ),
				esc_html( 'office' === $delivery->type ? __( 'to office', 'bulcommerce' ) : __( 'to address', 'bulcommerce' ) ),
				esc_html( $delivery->summary() ),
				$office && '' !== $office[1] ? '<br><span style="color:#646970">' . esc_html( $office[1] ) . '</span>' : ''
			);
		}

		// Store pickup is collected in person: show the chosen shop, but no waybill / tracking / editor.
		if ( $delivery && ! $waybill && ( CourierProfiles::all()[ $delivery->courier ] ?? null )?->pickup_provider() ) {
			echo '<p class="bulcom-muted" style="margin:0">' . esc_html__( 'The buyer collects this order from your shop - there is no courier waybill.', 'bulcommerce' ) . '</p>';
			return;
		}

		// Expected delivery date (the "Expected delivery date" add-on, admin place), when the courier gives one.
		$dd_courier = $waybill ? $waybill->courier : ( $delivery ? $delivery->courier : '' );
		if ( DeliveryDateDisplay::shows( 'admin', $dd_courier ) ) {
			$dd_profile = CourierProfiles::all()[ $dd_courier ] ?? null;
			if ( $dd_profile && $dd_profile->supports( 'delivery_date' ) ) {
				$dd_date = $waybill ? $waybill->expected_delivery : '';
				if ( '' === $dd_date ) {
					foreach ( $order->get_items( 'shipping' ) as $dd_item ) {
						$dd_date = '' !== $dd_date ? $dd_date : (string) $dd_item->get_meta( '_bulcom_delivery_date' );
					}
				}
				if ( '' !== $dd_date && $dd_date >= current_datetime()->format( 'Y-m-d' ) ) {
					printf( '<p style="margin:0 0 8px"><span class="dashicons dashicons-calendar-alt" style="color:#646970"></span> <strong>%s</strong></p>', esc_html( DeliveryDates::text( $dd_date ) ) );
				}
			}
		}

		echo '<p style="display:flex;flex-wrap:wrap;gap:8px">';
		// Read before the chain rather than assigned inside its condition: it is a meta read either way,
		// and an assignment in a condition is easy to misread and against the project's standard.
		$uncertain = WaybillService::uncertain( $order );
		if ( $waybill ) {
			$status = $waybill->status;
			// A full-width block span, not a <p>: a nested <p> would close the flex row above, so the buttons
			// would lose the flex gap and sit glued together.
			printf(
				'<span style="display:block;width:100%%;margin:0 0 2px">%1$s <strong>%2$s</strong><br>%3$s%4$s</span>',
				esc_html__( 'Waybill', 'bulcommerce' ),
				esc_html( $waybill->number ),
				esc_html( $status ? $status->courier_text : '' ),
				$waybill->price_minor ? esc_html( ' · ' . Money::format( $waybill->price_minor ) . ' ' . $waybill->currency ) : ''
			);
			printf(
				'<a class="button button-primary" href="%1$s" target="_blank" rel="noopener">%2$s</a>',
				esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_waybill_label&order_id=' . $order->get_id() ), 'bulcom_waybill_' . $order->get_id() ) ),
				esc_html__( 'Print label', 'bulcommerce' )
			);
			$this->button( $order, 'refresh', __( 'Refresh status', 'bulcommerce' ) );
			if ( self::cancellable( $waybill ) ) {
				$this->button( $order, 'cancel', __( 'Cancel waybill', 'bulcommerce' ), __( 'Cancel this waybill at the courier?', 'bulcommerce' ), 'bulcom-sp-cancel' );
			}
			$pickup = WaybillService::courier_request( $order );
			if ( $pickup ) {
				/* translators: 1: date and time from, 2: time to, 3: request number */
				echo '</p><p style="margin:6px 0">' . esc_html( sprintf( __( 'Courier requested for %1$s-%2$s (№ %3$s).', 'bulcommerce' ), wp_date( 'd.m H:i', self::site_time( $pickup['from'] ) ), substr( $pickup['to'], 11 ), $pickup['id'] ) ) . ( '' !== $pickup['warning'] ? '<br><small>' . esc_html( $pickup['warning'] ) . '</small>' : '' ) . '</p><p style="display:flex;flex-wrap:wrap;gap:8px">';
			} elseif ( ( CourierProfiles::all()[ $waybill->courier ] ?? null )?->courier() instanceof \BulCommerce\Shipping\RequestsCourier && 'address' === ( ShipmentEditor::options( $order )['origin_type'] ?: CourierProfiles::all()[ $waybill->courier ]->get( 'origin_type' ) ) ) {
				$this->button( $order, 'courier', __( 'Request a courier', 'bulcommerce' ), __( 'Ask the courier to collect this parcel from your sender address?', 'bulcommerce' ) );
			}
			echo '</p><details class="bulcom-sp-more"><summary>' . esc_html__( 'More actions', 'bulcommerce' ) . '</summary><p style="display:flex;flex-direction:column;align-items:flex-start;gap:6px;margin:6px 0 0">';
			$this->button( $order, 'forget', __( 'Remove without cancelling', 'bulcommerce' ), __( 'Remove the waybill from this order WITHOUT cancelling it at the courier? Do this when it is settled with the courier: you cancelled it in their own system, or the parcel is already sent and they will not cancel it any more. The order can then be edited and a new waybill made.', 'bulcommerce' ), 'button-link' );
			echo '</p></details><p style="margin:0">';
		} elseif ( $uncertain ) {
			echo '</p><p style="color:#b32d2e">' . esc_html( sprintf( /* translators: 1: date, 2: error */ __( 'A waybill creation attempt on %1$s ended without a clear answer (%2$s). The courier may have created it - check before creating another.', 'bulcommerce' ), wp_date( 'd.m.Y H:i', (int) $uncertain['time'] ), $uncertain['message'] ) ) . '</p><p style="display:flex;flex-wrap:wrap;gap:8px">';
			$this->button( $order, 'create_force', __( 'I checked - create anyway', 'bulcommerce' ), __( 'Create a new waybill? Make sure the courier did not already create one for this order.', 'bulcommerce' ), 'button-primary' );
		} else {
			if ( '' === trim( $order->get_billing_phone() ?: $order->get_shipping_phone() ) ) {
				echo '</p><p style="color:#b32d2e">' . esc_html__( 'The order has no phone number, and couriers require one for the receiver. Add it to the billing or shipping details of the order, save, then create the waybill.', 'bulcommerce' ) . '</p><p style="display:flex;flex-wrap:wrap;gap:8px">';
			}
			if ( ( CourierProfiles::all()[ $delivery->courier ] ?? null )?->supports( 'live_quote' ) ) {
				$this->button( $order, 'quote', __( 'Check price', 'bulcommerce' ) );
			}
			// "Save and create waybill" is at the end of the shipment details below.
		}
		echo '</p>';
		ShipmentEditor::panel( $order );
		if ( ! $waybill ) {
			// Orders placed with a courier delivery get their waybill here: only a delivery set
			// up by hand may have one made elsewhere to look for.
			// (also one set up by hand before that was recorded: its shipping line was not priced by our checkout).
			$line = ShipmentEditor::courier_item( $order );
			if ( 'yes' === $order->get_meta( WaybillService::MANUAL_META ) || ( $line && '' === (string) $line->get_meta( '_bulcom_price_source' ) ) ) {
				$this->found_at_courier( $order );
			}
			$this->attach_form( $order, $delivery?->courier ?? '' );
		}

		$history = WaybillService::history( $order );
		if ( $history ) {
			echo '<details><summary>' . esc_html__( 'Previous waybills', 'bulcommerce' ) . '</summary><ul>';
			foreach ( $history as $entry ) {
				printf(
					'<li>%1$s - %2$s %3$s</li>',
					esc_html( (string) $entry['number'] ),
					esc_html(
						match ( $entry['ended'] ) {
							'cancelled'            => __( 'cancelled at the courier', 'bulcommerce' ),
							'cancelled_at_courier' => __( 'cancelled in the courier\'s system', 'bulcommerce' ),
							default                => __( 'removed without cancelling', 'bulcommerce' ),
						}
					),
					esc_html( (string) $entry['ended_at'] )
				);
			}
			echo '</ul></details>';
		}
	}

	/**
	 * For an order placed without our delivery methods: choose the courier and the kind of
	 * delivery, then the office and the parcel in the shipment details, and create the waybill.
	 */
	private function set_up_form( \WC_Order $order ): void {
		$profiles = CourierProfiles::couriers_enabled() ?: CourierProfiles::couriers();
		$form     = 'bulcom-ship-setup-' . $order->get_id();
		$choices  = '';
		foreach ( $profiles as $profile ) {
			$kinds = $profile->lockers_only()
				? array( 'locker' => __( 'parcel locker', 'bulcommerce' ), 'address' => __( 'address', 'bulcommerce' ) )
				: array( 'office' => __( 'office', 'bulcommerce' ) ) + ( $profile->has_lockers() ? array( 'locker' => __( 'parcel locker', 'bulcommerce' ) ) : array() ) + array( 'address' => __( 'address', 'bulcommerce' ) );
			foreach ( $kinds as $kind => $label ) {
				if ( isset( \BulCommerce\Shipping\ShippingModule::methods( array() )[ 'bulcom_' . $profile->id() . '_' . $kind ] ) ) {
					$choices .= '<option value="' . esc_attr( $profile->id() . ':' . $kind ) . '">' . esc_html( $profile->name() . ' - ' . $label ) . '</option>';
				}
			}
		}
		if ( '' === $choices ) {
			return;
		}
		echo '<div class="bulcom-sp-setup" style="margin:8px 0;padding:8px;border:1px solid #dcdcde;border-radius:4px">';
		echo '<p style="margin:0 0 6px"><strong>' . esc_html__( 'Send it with a courier', 'bulcommerce' ) . '</strong></p>';
		echo \BulCommerce\Admin\DetachedForm::open( $form, $this->action_fields( $order, 'setup' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in DetachedForm::open().
		echo '<label class="screen-reader-text" for="' . esc_attr( $form ) . '-to">' . esc_html__( 'Courier and delivery', 'bulcommerce' ) . '</label>';
		echo '<select id="' . esc_attr( $form ) . '-to" name="to" style="width:100%;margin-bottom:6px"' . \BulCommerce\Admin\DetachedForm::attr( $form ) . '>' . $choices . '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- options escaped above; attr() escapes.
		echo '<button type="submit" class="button button-primary"' . \BulCommerce\Admin\DetachedForm::attr( $form ) . '>' . esc_html__( 'Set up the shipment', 'bulcommerce' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attr() escapes.
		echo '<p style="margin:6px 0 0;font-size:12px;color:#646970">' . esc_html__( 'The town and street are taken from the order. Then choose the office and check the parcel in the shipment details.', 'bulcommerce' ) . '</p>';
		echo '</div>';
	}

	/**
	 * Waybills of the courier's account that match this order (same receiver phone, and for cash
	 * on delivery the same amount): made in the courier's system or by the plugin used before.
	 * The account's list is asked for once and kept for a while; a courier that cannot be reached
	 * just shows nothing here.
	 */
	private function found_at_courier( \WC_Order $order ): void {
		$rows = '';
		foreach ( WaybillFinder::searchable() as $courier ) {
			try {
				$found = $this->service->find_at_courier( $order, $courier );
			} catch ( \Throwable $e ) {
				continue;
			}
			$name = CourierProfiles::all()[ $courier ]->name();
			foreach ( $found as $shipment ) {
				$url   = wp_nonce_url(
					add_query_arg(
						array(
							'action'   => 'bulcom_waybill_action',
							'do'       => 'attach',
							'order_id' => $order->get_id(),
							'courier'  => $courier,
							'number'   => $shipment['number'],
							'listed'   => 1,
						),
						admin_url( 'admin-post.php' )
					),
					'bulcom_waybill_' . $order->get_id()
				);
				$amount = null !== $shipment['cod_minor']
					/* translators: %s: amount */
					? sprintf( __( 'cash on delivery %s', 'bulcommerce' ), Money::format( (int) $shipment['cod_minor'] ) )
					: __( 'no cash on delivery', 'bulcommerce' );
				$rows  .= sprintf(
					'<li style="display:flex;justify-content:space-between;gap:6px;align-items:center;margin:4px 0"><span><strong>%1$s</strong> %2$s<br><small style="color:#646970">%3$s</small>%4$s</span><a class="button button-small" href="%5$s">%6$s</a></li>',
					esc_html( $name ),
					esc_html( $shipment['number'] ),
					esc_html( implode( ' · ', array_filter( array( $shipment['created'] ? wp_date( 'd.m.Y', $shipment['created'] ) : '', $amount, $shipment['tracking'] instanceof \BulCommerce\Shipping\TrackingStatus ? $shipment['tracking']->courier_text : $shipment['status'] ) ) ) ),
					$shipment['amount_ok'] ? '' : '<br><small style="color:#b32d2e">' . esc_html__( 'The amount differs from this order: check that it is this order\'s parcel.', 'bulcommerce' ) . '</small>',
					esc_url( $url ),
					esc_html__( 'Add', 'bulcommerce' )
				);
			}
		}
		if ( '' === $rows ) {
			return;
		}
		echo '<div style="margin:8px 0;padding:8px;border:1px solid #b8e6bf;border-radius:4px;background:#f0faf2"><p style="margin:0 0 4px"><strong>' . esc_html__( 'Found at the courier for this order', 'bulcommerce' ) . '</strong></p><ul style="margin:0">' . $rows . '</ul></div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows escaped above.
	}

	/** A waybill made elsewhere (the courier's own system, an earlier plugin), added by its number. */
	private function attach_form( \WC_Order $order, string $courier = '' ): void {
		$profiles = CourierProfiles::couriers_enabled() ?: CourierProfiles::couriers();
		$form     = 'bulcom-ship-attach-' . $order->get_id();
		echo '<details class="bulcom-sp-attach" style="margin:8px 0"><summary style="cursor:pointer">' . esc_html__( 'Add an existing waybill', 'bulcommerce' ) . '</summary><div style="margin-top:6px">';
		echo \BulCommerce\Admin\DetachedForm::open( $form, $this->action_fields( $order, 'attach' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in DetachedForm::open().
		echo '<label class="screen-reader-text" for="' . esc_attr( $form ) . '-courier">' . esc_html__( 'Courier', 'bulcommerce' ) . '</label>';
		echo '<select id="' . esc_attr( $form ) . '-courier" name="courier" style="width:100%;margin-bottom:6px"' . \BulCommerce\Admin\DetachedForm::attr( $form ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attr() escapes.
		foreach ( $profiles as $profile ) {
			echo '<option value="' . esc_attr( $profile->id() ) . '"' . selected( $courier, $profile->id(), false ) . '>' . esc_html( $profile->name() ) . '</option>';
		}
		echo '</select>';
		echo '<label class="screen-reader-text" for="' . esc_attr( $form ) . '-number">' . esc_html__( 'Waybill number', 'bulcommerce' ) . '</label>';
		echo '<input type="text" id="' . esc_attr( $form ) . '-number" name="number" required pattern="[A-Za-z0-9\-]{4,40}" placeholder="' . esc_attr__( 'Waybill number', 'bulcommerce' ) . '" style="width:100%;margin-bottom:6px"' . \BulCommerce\Admin\DetachedForm::attr( $form ) . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attr() escapes.
		echo '<button type="submit" class="button"' . \BulCommerce\Admin\DetachedForm::attr( $form ) . '>' . esc_html__( 'Add the waybill', 'bulcommerce' ) . '</button>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- attr() escapes.
		echo '<p style="margin:6px 0 0;font-size:12px;color:#646970">' . esc_html__( 'The courier is asked about the number first. From then on its status is followed here and it can be cancelled from the order; its label is printed from the courier\'s system.', 'bulcommerce' ) . '</p>';
		echo '</div></details>';
	}

	/** @return array<string,string|int> */
	private function action_fields( \WC_Order $order, string $do ): array {
		return array(
			'action'   => 'bulcom_waybill_action',
			'do'       => $do,
			'order_id' => $order->get_id(),
			'_wpnonce' => wp_create_nonce( 'bulcom_waybill_' . $order->get_id() ),
		);
	}

	private function button( \WC_Order $order, string $do, string $label, string $confirm = '', string $class = '' ): void {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'bulcom_waybill_action',
					'do'       => $do,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			'bulcom_waybill_' . $order->get_id()
		);
		printf(
			'<a class="%1$s" href="%2$s"%3$s>%4$s</a>',
			esc_attr( str_contains( $class, 'button-link' ) ? $class : trim( 'button ' . $class ) ),
			esc_url( $url ),
			$confirm ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '',
			esc_html( $label )
		);
	}

	public function handle(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );
		check_admin_referer( 'bulcom_waybill_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'bulcommerce' ), 404 );
		}
		$do = sanitize_key( wp_unslash( $_GET['do'] ?? '' ) );

		try {
			switch ( $do ) {
				case 'create':
				case 'create_force':
					$waybill = $this->service->create( $order, 'create_force' === $do );
					$this->set_flash( 'success', sprintf( /* translators: %s: waybill number */ __( 'Waybill %s created.', 'bulcommerce' ), $waybill->number ) );
					break;
				case 'quote':
					$delivery = Delivery::from_order( $order );
					if ( ! $delivery ) {
						throw CourierError::config( __( 'The order has no courier delivery details.', 'bulcommerce' ) );
					}
					$quote = CourierProfiles::courier( $delivery->courier )->quote( $this->service->request_for( $order, $delivery ) );
					$this->set_flash( 'success', sprintf( /* translators: %s: price */ __( 'Courier price: %s', 'bulcommerce' ), Money::format( $quote->price_minor ) . ' ' . $quote->currency ) );
					break;
				case 'cancel':
					$outcome = $this->service->cancel( $order );
					if ( $outcome->is_confirmed() ) {
						$this->set_flash( 'success', __( 'Waybill cancelled.', 'bulcommerce' ) );
					} elseif ( \BulCommerce\Shipping\CancelOutcome::ACCEPTED === $outcome->result ) {
						// The courier took the request: say so plainly, or the merchant presses cancel again.
						$this->set_flash( 'success', __( 'The courier has the cancellation request and will carry it out. The waybill stays on the order until the courier confirms it.', 'bulcommerce' ) );
					} else {
						// A courier that refuses for good - the parcel is already sent - leaves the order locked
						// with a waybill it will never cancel, so say here where the way out is.
						$stuck = \BulCommerce\Shipping\CancelOutcome::REFUSED === $outcome->result
							? ' ' . __( 'If the parcel is already on its way or delivered and the courier will not cancel it any more, take the waybill off the order with "Remove without cancelling" under "More actions": it stays with the courier and the order can be edited again.', 'bulcommerce' )
							: '';
						$this->set_flash( 'error', $outcome->message . $stuck );
					}
					break;
				case 'forget':
					$this->service->forget( $order );
					$this->set_flash( 'success', __( 'Waybill removed from the order (not cancelled at the courier).', 'bulcommerce' ) );
					break;
				case 'courier':
					$pickup = $this->service->request_courier( $order );
					/* translators: 1: date, 2: from, 3: to */
					$this->set_flash( 'success', sprintf( __( 'Courier requested for %1$s, %2$s-%3$s.', 'bulcommerce' ), substr( $pickup['from'], 8, 2 ) . '.' . substr( $pickup['from'], 5, 2 ), substr( $pickup['from'], 11 ), substr( $pickup['to'], 11 ) ) . ( '' !== $pickup['warning'] ? ' ' . $pickup['warning'] : '' ) );
					break;
				case 'setup':
					[ $courier, $kind ] = array_pad( explode( ':', sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ), 2 ), 2, '' );
					$this->service->set_up_delivery( $order, sanitize_key( $courier ), sanitize_key( $kind ) );
					$this->set_flash( 'success', 'address' === sanitize_key( $kind ) ? __( 'Courier delivery set up. Check the address and the parcel in the shipment details, then create the waybill.', 'bulcommerce' ) : __( 'Courier delivery set up. Choose the office in the shipment details, then create the waybill.', 'bulcommerce' ) );
					wp_safe_redirect( add_query_arg( 'bulcom_ship_open', '1', $order->get_edit_order_url() ) );
					exit;
				case 'attach':
					$courier = sanitize_key( wp_unslash( $_GET['courier'] ?? '' ) );
					$number  = strtoupper( trim( sanitize_text_field( wp_unslash( $_GET['number'] ?? '' ) ) ) );
					// Found at the courier: its list says what it collects and its state.
					$listed = null;
					if ( isset( $_GET['listed'] ) ) {
						try {
							foreach ( $this->service->find_at_courier( $order, $courier ) as $shipment ) {
								$listed = strtoupper( $shipment['number'] ) === $number ? $shipment : $listed;
							}
						} catch ( CourierError ) {
							$listed = null;
						}
					}
					$waybill = $this->service->attach( $order, $courier, $number, $listed['tracking'] ?? null, $listed ? (int) ( $listed['cod_minor'] ?? 0 ) : false );
					/* translators: 1: waybill number, 2: status */
					$this->set_flash( 'success', sprintf( __( 'Waybill %1$s added: %2$s.', 'bulcommerce' ), $waybill->number, $waybill->status ? $waybill->status->courier_text : '' ) );
					break;
				case 'refresh':
					$result = $this->service->refresh( array( $order ) );
					$this->set_flash( $result['failed'] ? 'error' : 'success', $result['failed'] ? __( 'The status could not be refreshed; see the WooCommerce log.', 'bulcommerce' ) : __( 'Status refreshed.', 'bulcommerce' ) );
					break;
				default:
					throw new \InvalidArgumentException( 'Unknown action.' );
			}
		} catch ( \Throwable $e ) {
			$this->set_flash( 'error', $e->getMessage() );
		}
		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/** Stream the label PDF: couriers require credentials to download it. */
	public function label(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );
		check_admin_referer( 'bulcom_waybill_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'bulcommerce' ), 404 );
		}
		try {
			$pdf = $this->service->label_pdf( $order );
		} catch ( CourierError $e ) {
			wp_die( esc_html( __( 'The label could not be downloaded:', 'bulcommerce' ) . ' ' . $e->getMessage() ), '', array( 'response' => 502 ) );
		}
		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="waybill-' . sanitize_file_name( (string) WaybillService::active( $order )?->number ) . '.pdf"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary PDF
		exit;
	}

	private function set_flash( string $type, string $message ): void {
		set_transient( 'bulcom_waybill_flash_' . get_current_user_id(), compact( 'type', 'message' ), 60 );
	}

	public function flash(): void {
		$flash = get_transient( 'bulcom_waybill_flash_' . get_current_user_id() );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( 'bulcom_waybill_flash_' . get_current_user_id() );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( 'error' === $flash['type'] ? 'error' : 'success' ), esc_html( $flash['message'] ) );
	}
}
