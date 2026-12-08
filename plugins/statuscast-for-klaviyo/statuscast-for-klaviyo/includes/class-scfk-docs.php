<?php
/**
 * Guide and Examples tabs of the settings screen.
 */

defined( 'ABSPATH' ) || exit;

class SCFK_Docs {

	/**
	 * Tags allowed in documentation strings.
	 */
	private static function kses( $text ) {
		return wp_kses(
			$text,
			array(
				'a'      => array(
					'href'   => array(),
					'target' => array(),
					'rel'    => array(),
				),
				'code'   => array(),
				'strong' => array(),
				'em'     => array(),
			)
		);
	}

	private static function p( $text ) {
		echo '<p>' . self::kses( $text ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by self::kses().
	}

	private static function steps( array $items, $tag = 'ol' ) {
		$tag = 'ul' === $tag ? 'ul' : 'ol';
		echo '<' . esc_attr( $tag ) . '>';
		foreach ( $items as $item ) {
			echo '<li>' . self::kses( $item ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by self::kses().
		}
		echo '</' . esc_attr( $tag ) . '>';
	}

	private static function code( $code, $label = '' ) {
		echo '<div class="scfk-code">';
		if ( $label ) {
			echo '<div class="scfk-code-label">' . esc_html( $label ) . '</div>';
		}
		echo '<pre><code>' . esc_html( $code ) . '</code></pre></div>';
	}

	private static function toc( array $items ) {
		echo '<ul class="scfk-toc">';
		foreach ( $items as $anchor => $label ) {
			echo '<li><a href="#' . esc_attr( $anchor ) . '">' . esc_html( $label ) . '</a></li>';
		}
		echo '</ul>';
	}

	/**
	 * Every event property, with a description and an example value.
	 */
	public static function properties() {
		return array(
			'OrderId'             => array( __( 'WooCommerce order ID.', 'statuscast-for-klaviyo' ), '1234' ),
			'OrderNumber'         => array( __( 'Order number shown to the customer (can differ from the ID with a sequential numbers plugin).', 'statuscast-for-klaviyo' ), '1234' ),
			'NewStatus'           => array( __( 'Status slug the order moved to. Use it in flow filters.', 'statuscast-for-klaviyo' ), 'shipped' ),
			'NewStatusLabel'      => array( __( 'Readable name of the new status, for emails.', 'statuscast-for-klaviyo' ), 'Shipped' ),
			'PreviousStatus'      => array( __( 'Status slug before the change (empty for a new order or a manual resend).', 'statuscast-for-klaviyo' ), 'processing' ),
			'PreviousStatusLabel' => array( __( 'Readable name of the previous status.', 'statuscast-for-klaviyo' ), 'Processing' ),
			'ManualResend'        => array( __( 'True when sent with the "Send current status to Klaviyo" order action.', 'statuscast-for-klaviyo' ), 'false' ),
			'Total'               => array( __( 'Order total, taxes and shipping included.', 'statuscast-for-klaviyo' ), '129.98' ),
			'Subtotal'            => array( __( 'Products subtotal before discounts.', 'statuscast-for-klaviyo' ), '119.98' ),
			'ShippingTotal'       => array( __( 'Shipping cost.', 'statuscast-for-klaviyo' ), '10.00' ),
			'DiscountTotal'       => array( __( 'Total discount from coupons.', 'statuscast-for-klaviyo' ), '0' ),
			'Currency'            => array( __( 'Order currency code.', 'statuscast-for-klaviyo' ), 'CAD' ),
			'PaymentMethod'       => array( __( 'Payment method name.', 'statuscast-for-klaviyo' ), 'Direct bank transfer' ),
			'PaymentURL'          => array( __( 'Link where the customer can pay the order. Only filled while the order still needs payment (pending or failed), empty otherwise.', 'statuscast-for-klaviyo' ), 'https://example.com/checkout/order-pay/1234/?pay_for_order=true&key=...' ),
			'ShippingMethod'      => array( __( 'Shipping method name.', 'statuscast-for-klaviyo' ), 'Local pickup' ),
			'CouponCodes'         => array( __( 'List of coupon codes used.', 'statuscast-for-klaviyo' ), '["WELCOME10"]' ),
			'ItemCount'           => array( __( 'Number of items (quantities added up).', 'statuscast-for-klaviyo' ), '2' ),
			'ItemNames'           => array( __( 'List of product names.', 'statuscast-for-klaviyo' ), '["Desk lamp"]' ),
			'Categories'          => array( __( 'List of product categories in the order. Handy for flow filters.', 'statuscast-for-klaviyo' ), '["Lighting"]' ),
			'Items'               => array( __( 'List of products. Each has ProductID, VariantID, SKU, ProductName, Quantity, ItemPrice, RowTotal, ProductURL, ImageURL and Categories.', 'statuscast-for-klaviyo' ), '[{...}]' ),
			'OrderURL'            => array( __( 'Link to the order in the customer\'s account.', 'statuscast-for-klaviyo' ), 'https://example.com/my-account/view-order/1234/' ),
			'CustomerNote'        => array( __( 'Note the customer left at checkout.', 'statuscast-for-klaviyo' ), 'Leave at the back door' ),
			'DateCreated'         => array( __( 'Date the order was placed (ISO 8601).', 'statuscast-for-klaviyo' ), '2026-11-29T14:05:00+00:00' ),
		);
	}

	public static function guide() {
		$metric = SCFK_Settings::metric_name();
		?>
		<div class="scfk-doc">
			<?php
			self::toc(
				array(
					'how'           => __( 'How it works', 'statuscast-for-klaviyo' ),
					'setup'         => __( 'Set up in 5 steps', 'statuscast-for-klaviyo' ),
					'flow'          => __( 'Build a flow in Klaviyo', 'statuscast-for-klaviyo' ),
					'template'      => __( 'Use order data in messages', 'statuscast-for-klaviyo' ),
					'reference'     => __( 'Event data reference', 'statuscast-for-klaviyo' ),
					'covered'       => __( 'Statuses Klaviyo already sends', 'statuscast-for-klaviyo' ),
					'troubleshoot'  => __( 'Troubleshooting', 'statuscast-for-klaviyo' ),
					'developers'    => __( 'For developers', 'statuscast-for-klaviyo' ),
				)
			);
			?>

			<h2 id="how"><?php esc_html_e( 'How it works', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::p(
				sprintf(
					/* translators: %s: metric name. */
					__( 'Each time an order moves to one of the statuses you checked, StatusCast sends one event called <strong>%s</strong> to Klaviyo, on the profile of the customer (found by billing email). The event carries the new status and the order details.', 'statuscast-for-klaviyo' ),
					esc_html( $metric )
				)
			);
			self::p( __( 'In Klaviyo, a flow starts on that event and a <strong>trigger filter</strong> keeps only the status it is about, for example <code>NewStatus equals shipped</code>. One metric covers every status, so adding a new custom status later only takes a new flow, no code.', 'statuscast-for-klaviyo' ) );
			self::p( __( 'Events are sent in the background a few seconds after the change, so checkout and the order screen never wait for Klaviyo. If Klaviyo is busy or unreachable, the event is retried up to 3 more times.', 'statuscast-for-klaviyo' ) );
			?>

			<h2 id="setup"><?php esc_html_e( 'Set up in 5 steps', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::steps(
				array(
					sprintf(
						/* translators: %s: link to the Klaviyo plugin settings. */
						__( 'Make sure the official Klaviyo plugin is connected to your Klaviyo account (%s). The Connection line on the Settings tab turns green when it is.', 'statuscast-for-klaviyo' ),
						'<a href="' . esc_url( admin_url( 'admin.php?page=klaviyo_settings' ) ) . '">' . esc_html__( 'Klaviyo plugin settings', 'statuscast-for-klaviyo' ) . '</a>'
					),
					sprintf(
						/* translators: %s: link to the Settings tab. */
						__( 'On the %s tab, check the statuses you want to send and save.', 'statuscast-for-klaviyo' ),
						'<a href="' . esc_url( SCFK_Admin::tab_url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'statuscast-for-klaviyo' ) . '</a>'
					),
					__( 'Click <strong>Send test event</strong>. Klaviyo only lists a metric once it has received an event, so this makes it available for flows right away.', 'statuscast-for-klaviyo' ),
					sprintf(
						/* translators: %s: metric name. */
						__( 'In Klaviyo, open <strong>Analytics > Metrics</strong> and check that <strong>%s</strong> appears (it can take a minute).', 'statuscast-for-klaviyo' ),
						esc_html( $metric )
					),
					sprintf(
						/* translators: %s: link to the Examples tab. */
						__( 'Build your first flow, following the next section or one of the %s.', 'statuscast-for-klaviyo' ),
						'<a href="' . esc_url( SCFK_Admin::tab_url( 'examples' ) ) . '">' . esc_html__( 'examples', 'statuscast-for-klaviyo' ) . '</a>'
					),
				)
			);
			?>

			<h2 id="flow"><?php esc_html_e( 'Build a flow in Klaviyo', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::steps(
				array(
					__( 'In Klaviyo, go to <strong>Flows > Create flow > Build your own</strong> and give it a name, for example "Order shipped".', 'statuscast-for-klaviyo' ),
					sprintf(
						/* translators: %s: metric name. */
						__( 'Choose <strong>Metric</strong> as the trigger, then <strong>%s</strong>.', 'statuscast-for-klaviyo' ),
						esc_html( $metric )
					),
					__( 'Click <strong>Trigger filters</strong> and add: <code>NewStatus</code> <strong>equals</strong> <code>shipped</code>. Use the slug from the "Value in Klaviyo" column of the Settings tab, not the readable name.', 'statuscast-for-klaviyo' ),
					__( 'Add an <strong>Email</strong> or <strong>SMS</strong> action and write the message. Order data is available as <code>{{ event.PropertyName }}</code> (see below).', 'statuscast-for-klaviyo' ),
					__( 'For order updates, open the message settings and turn <strong>Smart Sending off</strong>. Otherwise Klaviyo skips customers who received another email in the last hours, and they miss the update.', 'statuscast-for-klaviyo' ),
					__( 'Use <strong>Preview</strong> with a recent event to check the message, then switch the flow to <strong>Live</strong>.', 'statuscast-for-klaviyo' ),
				)
			);
			self::p( __( '<strong>Use a flow, not a segment, for messages.</strong> A segment is a list: a customer joins it once and stays in it, so a second order would not send anything. A flow runs once for every event.', 'statuscast-for-klaviyo' ) );
			?>

			<h2 id="template"><?php esc_html_e( 'Use order data in messages', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::p( __( 'Klaviyo templates read event properties with <code>{{ event.PropertyName }}</code> and profile fields with <code>{{ first_name }}</code>. A few common patterns:', 'statuscast-for-klaviyo' ) );
			self::code(
				"Hi {{ first_name|default:'there' }},\n\nYour order #{{ event.OrderNumber }} is now: {{ event.NewStatusLabel }}.\nTotal: {{ event.Total|floatformat:2 }} {{ event.Currency }}\n\nView your order: {{ event.OrderURL }}",
				__( 'Basic text', 'statuscast-for-klaviyo' )
			);
			self::code(
				"{% for item in event.Items %}\n  <img src=\"{{ item.ImageURL }}\" width=\"80\" alt=\"\">\n  {{ item.ProductName }} x {{ item.Quantity }}: {{ item.RowTotal|floatformat:2 }} {{ event.Currency }}\n{% endfor %}",
				__( 'List the products (in a Text block, source view)', 'statuscast-for-klaviyo' )
			);
			self::code(
				"{% if event.PaymentURL %}\n  <a href=\"{{ event.PaymentURL }}\">Complete your payment</a>\n{% endif %}",
				__( 'Show something only when a value exists', 'statuscast-for-klaviyo' )
			);
			self::p( __( 'Prefer drag and drop? Use a <strong>Table</strong> block set to <strong>Dynamic</strong> with the row collection <code>event.Items</code>, then reference <code>item.ProductName</code>, <code>item.ImageURL</code> and so on in its cells.', 'statuscast-for-klaviyo' ) );
			?>

			<h2 id="reference"><?php esc_html_e( 'Event data reference', 'statuscast-for-klaviyo' ); ?></h2>
			<?php self::p( __( 'Every event includes these properties. The event value is the order total, so Klaviyo can report revenue per flow.', 'statuscast-for-klaviyo' ) ); ?>
			<table class="widefat striped scfk-ref">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Property', 'statuscast-for-klaviyo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'What it holds', 'statuscast-for-klaviyo' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Example', 'statuscast-for-klaviyo' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( self::properties() as $name => $row ) : ?>
						<tr>
							<td><code>event.<?php echo esc_html( $name ); ?></code></td>
							<td><?php echo esc_html( $row[0] ); ?></td>
							<td><code><?php echo esc_html( $row[1] ); ?></code></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<?php self::p( __( 'The profile receives the billing email, first name and last name.', 'statuscast-for-klaviyo' ) ); ?>

			<h2 id="covered"><?php esc_html_e( 'Statuses Klaviyo already sends', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::p( __( 'The Klaviyo plugin has its own order events: <strong>Placed Order</strong>, <strong>Fulfilled Order</strong>, <strong>Cancelled Order</strong> and <strong>Refunded Order</strong>. That is why Processing, Completed, Cancelled and Refunded are marked on the Settings tab. Keep using Klaviyo\'s events for those (they also power Klaviyo\'s revenue reports and predictive analytics).', 'statuscast-for-klaviyo' ) );
			self::p( __( 'You can still check them in StatusCast, for example to have every status in one metric or to use the extra data StatusCast sends. They arrive under a different metric name, so nothing is counted twice. Just do not build two flows that send the same message for the same status.', 'statuscast-for-klaviyo' ) );
			?>

			<h2 id="troubleshoot"><?php esc_html_e( 'Troubleshooting', 'statuscast-for-klaviyo' ); ?></h2>
			<dl class="scfk-faq">
				<dt><?php esc_html_e( 'Nothing arrives in Klaviyo.', 'statuscast-for-klaviyo' ); ?></dt>
				<dd>
					<?php
					self::steps(
						array(
							__( 'Check the Connection line on the Settings tab is green.', 'statuscast-for-klaviyo' ),
							__( 'Open the order and read its notes: StatusCast adds "status event sent" or the error Klaviyo returned (when Order notes is on).', 'statuscast-for-klaviyo' ),
							sprintf(
								/* translators: %s: link to the Scheduled Actions screen. */
								__( 'Look in %s for actions named <code>scfk_send_status_event</code>. "Pending" ones are waiting to run: WordPress runs them when the site gets visits, or with a real server cron.', 'statuscast-for-klaviyo' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=scfk_send_status_event' ) ) . '">' . esc_html__( 'WooCommerce > Status > Scheduled Actions', 'statuscast-for-klaviyo' ) . '</a>'
							),
							sprintf(
								/* translators: %s: link to the WooCommerce logs screen. */
								__( 'Final failures are written to %s, source <code>statuscast-for-klaviyo</code>.', 'statuscast-for-klaviyo' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ) . '">' . esc_html__( 'WooCommerce > Status > Logs', 'statuscast-for-klaviyo' ) . '</a>'
							),
						),
						'ul'
					);
					?>
				</dd>

				<dt><?php esc_html_e( 'The metric is not in the flow trigger list.', 'statuscast-for-klaviyo' ); ?></dt>
				<dd><?php self::p( __( 'Klaviyo shows a metric only after its first event. Click <strong>Send test event</strong> on the Settings tab, wait a minute and refresh Klaviyo.', 'statuscast-for-klaviyo' ) ); ?></dd>

				<dt><?php esc_html_e( 'The event arrives but the flow does not send.', 'statuscast-for-klaviyo' ); ?></dt>
				<dd>
					<?php
					self::steps(
						array(
							__( 'The flow must be <strong>Live</strong>, not Draft or Manual.', 'statuscast-for-klaviyo' ),
							__( 'The trigger filter value must be the slug exactly, in lower case: <code>shipped</code>, not <code>Shipped</code> or <code>wc-shipped</code>.', 'statuscast-for-klaviyo' ),
							__( 'Turn Smart Sending off on the message, and check the profile can receive email (not suppressed or unsubscribed). For SMS, the profile needs SMS consent.', 'statuscast-for-klaviyo' ),
						),
						'ul'
					);
					?>
				</dd>

				<dt><?php esc_html_e( 'My custom status is not listed.', 'statuscast-for-klaviyo' ); ?></dt>
				<dd><?php self::p( __( 'StatusCast lists every status registered with WooCommerce (the <code>wc_order_statuses</code> filter), which is how status plugins add them. A status set by code that writes straight to the database, without WooCommerce, cannot be detected.', 'statuscast-for-klaviyo' ) ); ?></dd>

				<dt><?php esc_html_e( 'An order was skipped.', 'statuscast-for-klaviyo' ); ?></dt>
				<dd><?php self::p( __( 'Orders without a billing email are skipped (Klaviyo needs it to find the profile), with an order note. To send an order again, open it and choose <strong>Send current status to Klaviyo</strong> in the Order actions box.', 'statuscast-for-klaviyo' ) ); ?></dd>

				<dt><?php esc_html_e( 'Can a customer get the same message twice?', 'statuscast-for-klaviyo' ); ?></dt>
				<dd><?php self::p( __( 'Retries cannot create duplicates: each event has a unique ID and Klaviyo keeps only the first. But if an order really goes to the same status twice (for example Shipped, back to Processing, then Shipped again), two events are sent. To avoid that, add a flow filter in Klaviyo such as "Has been in this flow zero times in the last 7 days".', 'statuscast-for-klaviyo' ) ); ?></dd>
			</dl>

			<h2 id="developers"><?php esc_html_e( 'For developers', 'statuscast-for-klaviyo' ); ?></h2>
			<?php
			self::p( __( '<strong>Add or change event properties</strong> with the <code>scfk_event_properties</code> filter. It receives the properties, the order, the previous status and the new status. The event is built when it is sent (a few seconds after the change), so data saved in the same request, like a tracking number, is already there.', 'statuscast-for-klaviyo' ) );
			self::code(
				"add_filter( 'scfk_event_properties', function ( \$properties, \$order, \$from, \$to ) {\n\t\$properties['GiftMessage'] = \$order->get_meta( '_gift_message' );\n\treturn \$properties;\n}, 10, 4 );",
				'functions.php'
			);
			self::p( __( '<strong>Change the whole event</strong> (metric name, profile fields, time, value) with <code>scfk_event_attributes</code>, which receives the attributes and the order.', 'statuscast-for-klaviyo' ) );
			self::p( __( '<strong>Private key in wp-config.php:</strong> <code>define( \'SCFK_KLAVIYO_PRIVATE_KEY\', \'pk_...\' );</code> takes priority over the settings field and sends through Klaviyo\'s server-side Events API.', 'statuscast-for-klaviyo' ) );
			self::p( __( '<strong>Background jobs</strong> use the Action Scheduler hook <code>scfk_send_status_event</code> in the group <code>statuscast-for-klaviyo</code>.', 'statuscast-for-klaviyo' ) );
			self::p( __( 'Put snippets in a child theme\'s functions.php or a code snippets plugin, not in StatusCast\'s files (updates would erase them).', 'statuscast-for-klaviyo' ) );
			?>
		</div>
		<?php
	}

	/**
	 * Ready-made flows. Each entry: title, use case, StatusCast steps, Klaviyo steps, optional template and code.
	 */
	private static function example_list() {
		return array(
			'shipped'    => array(
				'title'    => __( 'Shipping confirmation', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'Your store has a custom "Shipped" status set when the parcel leaves. Send a shipping email with the products, separate from the "order completed" email.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Check <strong>Shipped</strong> and save.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, trigger filter <code>NewStatus equals shipped</code>.', 'statuscast-for-klaviyo' ),
					__( 'Action: Email, sent immediately. Smart Sending off.', 'statuscast-for-klaviyo' ),
					__( 'Subject: <code>Your order #{{ event.OrderNumber }} is on its way</code>', 'statuscast-for-klaviyo' ),
				),
				'template' => "Hi {{ first_name|default:'there' }},\n\nGood news: order #{{ event.OrderNumber }} has shipped.\n\n{% for item in event.Items %}\n  {{ item.ProductName }} x {{ item.Quantity }}\n{% endfor %}\n\nTrack it from your account: {{ event.OrderURL }}",
				'note'     => __( 'Want the tracking number in the email? See the "Add tracking numbers" example below.', 'statuscast-for-klaviyo' ),
			),
			'pickup'     => array(
				'title'    => __( 'Ready for pickup', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'SMS and email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'Customers who chose local pickup get a text the moment their order is ready, and a reminder the next day if it is still waiting.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Add a custom status such as <strong>Ready for pickup</strong> (slug <code>ready-pickup</code>) with your order status plugin.', 'statuscast-for-klaviyo' ),
					__( 'Check it in StatusCast and save. Optionally also check <strong>Completed</strong>, used below to stop the reminder once picked up.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, trigger filter <code>NewStatus equals ready-pickup</code>.', 'statuscast-for-klaviyo' ),
					__( 'Action 1: SMS, sent immediately (the profile needs SMS consent).', 'statuscast-for-klaviyo' ),
					__( 'Time delay: 1 day.', 'statuscast-for-klaviyo' ),
					__( 'Conditional split: <strong>What someone has done</strong>, Order Status Changed where <code>NewStatus equals completed</code>, <strong>zero times since starting this flow</strong>. On the "yes" branch, send a reminder email.', 'statuscast-for-klaviyo' ),
				),
				'template' => "Hi {{ first_name|default:'' }}, your order #{{ event.OrderNumber }} is ready for pickup. Bring this message with you. See you soon!",
			),
			'production' => array(
				'title'    => __( 'Made-to-order progress', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'For products made or printed after the order, tell customers when work starts so they do not wonder where their order is.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Add a custom status such as <strong>In production</strong> (slug <code>in-production</code>) and check it in StatusCast.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, trigger filter <code>NewStatus equals in-production</code>.', 'statuscast-for-klaviyo' ),
					__( 'Optional trigger filter to limit it to some products: <code>Categories contains Custom prints</code>.', 'statuscast-for-klaviyo' ),
					__( 'Action: Email, sent immediately. Smart Sending off.', 'statuscast-for-klaviyo' ),
				),
				'template' => "Hi {{ first_name|default:'there' }},\n\nWe have started making your order #{{ event.OrderNumber }}:\n{% for item in event.Items %}- {{ item.ProductName }}\n{% endfor %}\nWe will email you again as soon as it ships.",
			),
			'onhold'     => array(
				'title'    => __( 'Bank transfer reminder', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'Orders paid by bank transfer or cheque wait "On hold" until you receive the money. Remind customers who have not paid after 2 days, and stop as soon as the order moves on.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Check <strong>On hold</strong> and <strong>Processing</strong> (Processing is needed to know the order was paid) and save.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, trigger filters <code>NewStatus equals on-hold</code> and <code>PaymentMethod equals Direct bank transfer</code> (use the payment method name your checkout shows).', 'statuscast-for-klaviyo' ),
					__( 'Time delay: 2 days.', 'statuscast-for-klaviyo' ),
					__( 'Conditional split: Order Status Changed where <code>NewStatus equals processing</code>, zero times since starting this flow. On the "yes" branch, send the reminder with your bank details.', 'statuscast-for-klaviyo' ),
				),
				'template' => "Hi {{ first_name|default:'there' }},\n\nWe are holding order #{{ event.OrderNumber }} ({{ event.Total|floatformat:2 }} {{ event.Currency }}) for you,\nbut we have not received your transfer yet.\n\nPlease use your order number as the payment reference.",
			),
			'failed'     => array(
				'title'    => __( 'Failed payment recovery', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'When a card is declined the order becomes "Failed". Send the customer a link to try again, a little later.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Check <strong>Failed</strong> and <strong>Processing</strong> and save.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, trigger filter <code>NewStatus equals failed</code>.', 'statuscast-for-klaviyo' ),
					__( 'Time delay: 1 hour (many customers retry on their own straight away).', 'statuscast-for-klaviyo' ),
					__( 'Conditional split: Order Status Changed where <code>NewStatus equals processing</code>, zero times since starting this flow. On the "yes" branch, send the email.', 'statuscast-for-klaviyo' ),
				),
				'template' => "Hi {{ first_name|default:'there' }},\n\nYour payment for order #{{ event.OrderNumber }} did not go through, but your order is saved.\n\n{% if event.PaymentURL %}<a href=\"{{ event.PaymentURL }}\">Try paying again</a>{% endif %}",
				'note'     => __( 'PaymentURL is only filled while the order still needs payment, so the link disappears once the order is paid.', 'statuscast-for-klaviyo' ),
			),
			'split'      => array(
				'title'    => __( 'One flow for several statuses', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Email', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'Prefer one "order updates" flow instead of one flow per status? Branch on the status inside the flow.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Check all the statuses the flow should handle.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Trigger: <strong>Order Status Changed</strong>, no trigger filter.', 'statuscast-for-klaviyo' ),
					__( 'Add a <strong>Trigger split</strong> on <code>NewStatus</code> equals <code>shipped</code>; on the "no" branch add another split for the next status, and so on.', 'statuscast-for-klaviyo' ),
					__( 'Or use a single email for all of them and write the status into it with <code>{{ event.NewStatusLabel }}</code>.', 'statuscast-for-klaviyo' ),
				),
				'template' => "Order #{{ event.OrderNumber }}: {{ event.PreviousStatusLabel }} > {{ event.NewStatusLabel }}",
			),
			'tracking'   => array(
				'title'    => __( 'Add tracking numbers (developer)', 'statuscast-for-klaviyo' ),
				'channel'  => __( 'Code snippet', 'statuscast-for-klaviyo' ),
				'intro'    => __( 'Shipment tracking plugins save the tracking number on the order. This snippet adds it to every event, for the shipping confirmation above.', 'statuscast-for-klaviyo' ),
				'store'    => array(
					__( 'Add the code below to your child theme\'s functions.php or a code snippets plugin. It reads the format used by WooCommerce Shipment Tracking and Advanced Shipment Tracking (meta key <code>_wc_shipment_tracking_items</code>). Other plugins store it under another key: check their documentation.', 'statuscast-for-klaviyo' ),
				),
				'klaviyo'  => array(
					__( 'Use <code>{{ event.TrackingNumber }}</code>, <code>{{ event.TrackingProvider }}</code> and <code>{{ event.TrackingURL }}</code> in the shipping email.', 'statuscast-for-klaviyo' ),
				),
				'code'     => "add_filter( 'scfk_event_properties', function ( \$properties, \$order ) {\n\t\$items = \$order->get_meta( '_wc_shipment_tracking_items' );\n\tif ( is_array( \$items ) && \$items ) {\n\t\t\$last = end( \$items );\n\t\t\$properties['TrackingNumber']   = \$last['tracking_number'] ?? '';\n\t\t\$properties['TrackingProvider'] = ! empty( \$last['custom_tracking_provider'] ) ? \$last['custom_tracking_provider'] : ( \$last['tracking_provider'] ?? '' );\n\t\t\$properties['TrackingURL']      = \$last['custom_tracking_link'] ?? '';\n\t}\n\treturn \$properties;\n}, 10, 2 );",
				'template' => "{% if event.TrackingNumber %}\n  Tracking number: {{ event.TrackingNumber }}\n  {% if event.TrackingURL %}<a href=\"{{ event.TrackingURL }}\">Track your parcel</a>{% endif %}\n{% endif %}",
			),
		);
	}

	public static function examples() {
		$examples = self::example_list();
		$toc      = array();
		foreach ( $examples as $id => $example ) {
			$toc[ 'example-' . $id ] = $example['title'];
		}
		?>
		<div class="scfk-doc">
			<?php
			self::p( __( 'Ready-made flows you can copy. Each one says what to check in StatusCast, how to set up the flow in Klaviyo, and gives a starting text for the message. Status slugs like <code>shipped</code> or <code>ready-pickup</code> are examples: use the ones shown on your Settings tab.', 'statuscast-for-klaviyo' ) );
			self::toc( $toc );

			foreach ( $examples as $id => $example ) :
				?>
				<section class="scfk-example" id="<?php echo esc_attr( 'example-' . $id ); ?>">
					<h2><?php echo esc_html( $example['title'] ); ?> <span class="scfk-badge"><?php echo esc_html( $example['channel'] ); ?></span></h2>
					<?php self::p( $example['intro'] ); ?>
					<div class="scfk-cols">
						<div>
							<h3><?php esc_html_e( 'In StatusCast', 'statuscast-for-klaviyo' ); ?></h3>
							<?php self::steps( $example['store'] ); ?>
						</div>
						<div>
							<h3><?php esc_html_e( 'In Klaviyo', 'statuscast-for-klaviyo' ); ?></h3>
							<?php self::steps( $example['klaviyo'] ); ?>
						</div>
					</div>
					<?php
					if ( ! empty( $example['code'] ) ) {
						self::code( $example['code'], 'functions.php' );
					}
					if ( ! empty( $example['template'] ) ) {
						self::code( $example['template'], __( 'Message', 'statuscast-for-klaviyo' ) );
					}
					if ( ! empty( $example['note'] ) ) {
						echo '<p class="scfk-note">' . self::kses( $example['note'] ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by self::kses().
					}
					?>
				</section>
				<?php
			endforeach;
			?>
		</div>
		<?php
	}
}
