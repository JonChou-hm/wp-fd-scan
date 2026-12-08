<?php
/** WordPress admin surfaces and the authenticated draft API. */

defined( 'ABSPATH' ) || exit;

final class CaseKit_Order_Replies {
	private const OPTION        = 'casekit_replies_settings';
	private const SLUG          = 'casekit-order-replies';
	private const SETTINGS_SLUG = 'casekit-order-replies-settings';
	private const ROUTE         = 'casekit-replies/v1';
	private const CONSENT_META  = 'casekit_replies_service_consent';

	public static function init(): void {
		// Remove credentials saved by the pre-release BYO-key prototype.
		delete_option( 'casekit_replies_ai_settings' );
		$old = get_option( self::OPTION, array() );
		if ( is_array( $old ) && ( isset( $old['key'] ) || isset( $old['enabled'] ) ) ) {
			unset( $old['key'], $old['enabled'] );
			update_option( self::OPTION, $old, false );
		}
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'meta_boxes' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest_routes' ) );
		add_action( 'admin_post_casekit_replies_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_casekit_replies_disconnect', array( __CLASS__, 'disconnect' ) );
		add_action( 'admin_post_casekit_replies_billing', array( __CLASS__, 'billing' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_content' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( CASEKIT_REPLIES_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu(): void {
		add_submenu_page(
			'woocommerce',
			__( 'CaseKit Reply Assistant', 'casekit-order-replies' ),
			__( 'Reply Assistant', 'casekit-order-replies' ),
			'edit_shop_orders',
			self::SLUG,
			array( __CLASS__, 'page' )
		);
		add_submenu_page(
			'woocommerce',
			__( 'CaseKit Settings', 'casekit-order-replies' ),
			__( 'CaseKit Settings', 'casekit-order-replies' ),
			'manage_woocommerce',
			self::SETTINGS_SLUG,
			array( __CLASS__, 'settings_page' )
		);
	}

	public static function meta_boxes(): void {
		foreach ( array( 'shop_order', 'woocommerce_page_wc-orders' ) as $screen ) {
			add_meta_box(
				'casekit-order-replies',
				__( 'CaseKit Reply Assistant', 'casekit-order-replies' ),
				array( __CLASS__, 'meta_box' ),
				$screen,
				'side',
				'high'
			);
		}
	}

	/** @param WC_Order|WP_Post $object WooCommerce passes either form. */
	public static function meta_box( $object ): void {
		$id = 0;
		if ( is_object( $object ) && method_exists( $object, 'get_id' ) ) {
			$id = absint( $object->get_id() );
		} elseif ( is_object( $object ) && isset( $object->ID ) ) {
			$id = absint( $object->ID );
		}
		if ( ! $id || ! self::can_edit_order( $id ) ) {
			return;
		}
		self::app( $id, true );
	}

	public static function enqueue( $hook ): void {
		$screen = get_current_screen();
		$id     = $screen ? $screen->id : '';
		if ( ! in_array( $hook, array( 'woocommerce_page_' . self::SLUG, 'woocommerce_page_' . self::SETTINGS_SLUG ), true ) &&
			! in_array( $id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		$capability = 'woocommerce_page_' . self::SETTINGS_SLUG === $hook ? 'manage_woocommerce' : 'edit_shop_orders';
		if ( ! current_user_can( $capability ) ) {
			return;
		}
		wp_enqueue_style(
			'casekit-replies-admin',
			CASEKIT_REPLIES_URL . 'assets/admin.css',
			array(),
			CASEKIT_REPLIES_VERSION
		);
		wp_enqueue_script(
			'casekit-replies-language',
			CASEKIT_REPLIES_URL . 'assets/language.js',
			array(),
			CASEKIT_REPLIES_VERSION,
			true
		);
		wp_enqueue_script(
			'casekit-replies-admin',
			CASEKIT_REPLIES_URL . 'assets/admin.js',
			array( 'casekit-replies-language' ),
			CASEKIT_REPLIES_VERSION,
			true
		);
		wp_enqueue_script(
			'casekit-replies-order-search',
			CASEKIT_REPLIES_URL . 'assets/order-search.js',
			array( 'casekit-replies-admin' ),
			CASEKIT_REPLIES_VERSION,
			true
		);
		wp_localize_script(
			'casekit-replies-admin',
			'CaseKitReplies',
			array(
				'restUrl' => esc_url_raw( rest_url( self::ROUTE . '/draft' ) ),
				'enhanceUrl' => esc_url_raw( rest_url( self::ROUTE . '/enhance' ) ),
				'commitUrl' => esc_url_raw( rest_url( self::ROUTE . '/commit' ) ),
				'orderSearchUrl' => esc_url_raw( rest_url( 'wc/v3/orders' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'serviceConsent' => self::has_service_consent(),
				'strings' => array(
					'chooseOrder'        => __( 'Choose an order first.', 'casekit-order-replies' ),
					/* translators: 1: order number mentioned in the message, 2: selected order number. */
					'orderMismatch'      => __( 'Message mentions %1$s. Selected order: %2$s.', 'casekit-order-replies' ),
					/* translators: %s is the manually selected order number. */
					'draftSelectedOrder' => __( 'Draft for selected order %s', 'casekit-order-replies' ),
					'configurationError' => __( 'CaseKit is not ready. Reload this page.', 'casekit-order-replies' ),
					'generating'        => __( 'Writing a reply from this order…', 'casekit-order-replies' ),
					'enhancing'         => __( 'Writing your reply…', 'casekit-order-replies' ),
					'consentRequired'   => __( 'Connect CaseKit to draft your reply.', 'casekit-order-replies' ),
					'localAvailable'    => __( 'Local reply stays unlimited: order-based templates, no AI.', 'casekit-order-replies' ),
					'replyPreserved'    => __( 'Your existing reply is still available.', 'casekit-order-replies' ),
					'generated'         => __( 'Reply ready.', 'casekit-order-replies' ),
					'sessionExpired'    => __( 'Your session expired. Reload this page and try again.', 'casekit-order-replies' ),
					'requestFailed'     => __( 'Could not make a draft. Please try again.', 'casekit-order-replies' ),
					'emptyDraft'        => __( 'No draft was returned. Please try again.', 'casekit-order-replies' ),
					'timeout'           => __( 'The request took too long. Please try again.', 'casekit-order-replies' ),
					'copied'            => __( 'Copied. Paste into your customer reply when ready.', 'casekit-order-replies' ),
					'copyDone'          => __( 'Copied ✓', 'casekit-order-replies' ),
					'copyFailed'        => __( 'Select and copy the draft with your keyboard.', 'casekit-order-replies' ),
					'copyCounted'       => __( 'Automatic copy was blocked. The draft is selected; press Ctrl or Cmd plus C. This use was recorded.', 'casekit-order-replies' ),
					'aiUsed'            => __( 'Personalized reply', 'casekit-order-replies' ),
					'standardDraft'     => __( 'Order-based draft', 'casekit-order-replies' ),
					'inputChanged'      => __( 'Question changed. Your reply is kept; update it before copying.', 'casekit-order-replies' ),
					'updateReply'       => __( 'Update reply', 'casekit-order-replies' ),
					'replaceEdited'     => __( 'Replace your edited reply?', 'casekit-order-replies' ),
					'exampleNeedsOrder' => __( 'Choose an order to try an example.', 'casekit-order-replies' ),
					'exampleBadge'      => __( 'Example · Sample order', 'casekit-order-replies' ),
					'exampleReady'      => __( 'Example ready. Choose a real order to create your reply.', 'casekit-order-replies' ),
					'exampleContext'    => __( 'Example order — no customer data', 'casekit-order-replies' ),
					'orderSearchPrompt' => __( 'Enter an order number, customer name or email.', 'casekit-order-replies' ),
					'orderSearching'    => __( 'Finding orders…', 'casekit-order-replies' ),
					'orderSearchEmpty'  => __( 'No matching orders. Try another name, email or number.', 'casekit-order-replies' ),
					'orderSearchFailed' => __( 'Order search is unavailable. Try again or open the order in WooCommerce.', 'casekit-order-replies' ),
					'orderSearchDenied' => __( 'This account cannot search orders through WooCommerce. Open the order in WooCommerce instead.', 'casekit-order-replies' ),
					'orderSearchExpired' => __( 'Your session expired. Reload this page to search orders.', 'casekit-order-replies' ),
					'orderSearchTimeout' => __( 'The search took too long. Please try again.', 'casekit-order-replies' ),
					'orderSearchBusy'   => __( 'Wait for your current reply before choosing another order.', 'casekit-order-replies' ),
					'orderSearchChoose' => __( 'Choose the right order below.', 'casekit-order-replies' ),
					'orderSearchMore'   => __( 'Showing up to 10 matches. Refine your search if needed.', 'casekit-order-replies' ),
					/* translators: %s is the selected order number. */
					'orderSearchSelected' => __( 'Order #%s selected.', 'casekit-order-replies' ),
					/* translators: %s is the detected reply language. */
					'languageDetected' => __( '%s detected', 'casekit-order-replies' ),
					/* translators: %s is the fallback reply language. */
					'languageFallback' => __( 'Reply in %s unless the message indicates another language.', 'casekit-order-replies' ),
					'aiFallback'        => __( 'CaseKit could not add AI guidance. The factual draft is ready to review.', 'casekit-order-replies' ),
					'copying'           => __( 'Preparing your copy…', 'casekit-order-replies' ),
					'freePlan'          => __( 'Free plan', 'casekit-order-replies' ),
					'proPlan'           => __( 'Pro plan', 'casekit-order-replies' ),
					'proTrial'          => __( 'Pro trial', 'casekit-order-replies' ),
					'keepPro'           => __( 'Keep Pro', 'casekit-order-replies' ),
					'unlimitedReplies'  => __( 'Unlimited replies', 'casekit-order-replies' ),
					'upgradeToPro'      => __( 'Upgrade to Pro', 'casekit-order-replies' ),
					'managePro'         => __( 'Manage Pro', 'casekit-order-replies' ),
					/* translators: %d is the number of service replies remaining this month. */
					'freeRemaining'     => __( '%d replies left this month', 'casekit-order-replies' ),
					/* translators: %d is one service reply remaining this month. */
					'freeRemainingOne'  => __( '%d reply left this month', 'casekit-order-replies' ),
					/* translators: %d is the number of replies used this month. */
					'proUsageDetail'    => __( '%d replies generated this month', 'casekit-order-replies' ),
					/* translators: %d is one reply generated this month. */
					'proUsageDetailOne' => __( '%d reply generated this month', 'casekit-order-replies' ),
				),
			)
		);
	}

	public static function page(): void {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You cannot access order replies.', 'casekit-order-replies' ) );
		}
		$selected = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only picker.
		?>
		<div class="wrap ckr-wrap">
			<div class="ckr-page-head">
				<img src="<?php echo esc_url( CASEKIT_REPLIES_URL . 'assets/casekit-icon.png?ver=' . CASEKIT_REPLIES_VERSION ); ?>" alt="" width="46" height="46" />
				<div>
					<h1><?php esc_html_e( 'CaseKit Reply Assistant', 'casekit-order-replies' ); ?></h1>
					<p><?php esc_html_e( 'From order details to a personal reply, in seconds.', 'casekit-order-replies' ); ?></p>
				</div>
			</div>
			<div class="ckr-page-grid">
				<div>
					<?php self::app( $selected, false ); ?>
				</div>
				<aside class="ckr-aside">
					<div class="ckr-side-card">
						<details class="ckr-id-fallback"><summary><?php esc_html_e( 'Open by internal order ID', 'casekit-order-replies' ); ?></summary>
						<p><?php esc_html_e( 'Use this if a custom order number is not found.', 'casekit-order-replies' ); ?></p>
						<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>">
							<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>" />
							<label for="ckr-order-lookup"><?php esc_html_e( 'Order ID', 'casekit-order-replies' ); ?></label>
							<div class="ckr-lookup-row"><input id="ckr-order-lookup" type="number" name="order_id" min="1" step="1" required /><button class="button" type="submit"><?php esc_html_e( 'Open', 'casekit-order-replies' ); ?></button></div>
						</form>
						</details>
					</div>
					<?php self::plan_panel(); ?>
					<?php if ( current_user_can( 'manage_woocommerce' ) ) : ?>
						<div class="ckr-side-card ckr-settings-link"><h2><?php esc_html_e( 'Make replies sound like your store', 'casekit-order-replies' ); ?></h2><p><?php esc_html_e( 'Set your reply language, order matching, tone and support rules.', 'casekit-order-replies' ); ?></p><a class="button" href="<?php echo esc_url( self::settings_url() ); ?>"><?php esc_html_e( 'Open settings', 'casekit-order-replies' ); ?></a></div>
					<?php endif; ?>
				</aside>
			</div>
		</div>
		<?php
	}

	/** Shared UI for the WooCommerce menu page and both order screen types. */
	private static function app( $order_id, $in_order ): void {
		$settings = self::settings();
		$locale   = $settings['default_locale'];
		$context_order = $in_order ? wc_get_order( $order_id ) : null;
		$context_number = $context_order ? $context_order->get_order_number() : '';
		$service_consent = self::has_service_consent();
		if ( ! in_array( $locale, array( 'en', 'fr', 'es', 'de', 'it' ), true ) ) {
			$locale = 'en';
		}
		?>
		<section class="ckr-app" data-order-id="<?php echo esc_attr( $order_id ); ?>" data-order-number="<?php echo esc_attr( $context_number ); ?>" data-order-prefix="<?php echo esc_attr( $settings['order_prefix'] ); ?>" data-default-locale="<?php echo esc_attr( $locale ); ?>" aria-label="<?php esc_attr_e( 'CaseKit order reply assistant', 'casekit-order-replies' ); ?>">
			<div id="ckr-welcome" class="ckr-welcome" <?php echo $service_consent ? 'hidden' : ''; ?>>
				<strong><?php esc_html_e( 'Your first reply starts here', 'casekit-order-replies' ); ?></strong>
				<p><?php echo esc_html( $in_order ? __( 'Add a question. Make the reply yours. Copy when ready.', 'casekit-order-replies' ) : __( 'Choose an order. Add a question. Make the reply yours.', 'casekit-order-replies' ) ); ?></p>
			</div>
			<?php if ( ! $in_order ) : ?>
				<?php if ( $service_consent ) : ?><h2><?php esc_html_e( 'Draft a reply', 'casekit-order-replies' ); ?></h2><?php endif; ?>
				<label for="ckr-order"><?php esc_html_e( 'Order', 'casekit-order-replies' ); ?></label>
				<select id="ckr-order">
					<option value=""><?php esc_html_e( 'Choose a recent order', 'casekit-order-replies' ); ?></option>
						<?php $recent_orders = self::recent_orders( $order_id ); ?>
						<?php foreach ( $recent_orders as $order ) : ?>
							<?php $customer_name = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ); ?>
			<option value="<?php echo esc_attr( $order->get_id() ); ?>" data-order-number="<?php echo esc_attr( $order->get_order_number() ); ?>" <?php selected( $order_id, $order->get_id() ); ?>><?php echo esc_html( '#' . $order->get_order_number() . ' · ' . wc_get_order_status_name( $order->get_status() ) . ( $customer_name ? ' · ' . $customer_name : '' ) ); ?></option>
						<?php endforeach; ?>
					</select>
					<details class="ckr-search-toggle">
						<summary><?php esc_html_e( 'Find by name, email or number', 'casekit-order-replies' ); ?></summary>
					<div class="ckr-order-search" role="search" aria-label="<?php esc_attr_e( 'Find a WooCommerce order', 'casekit-order-replies' ); ?>">
						<label for="ckr-order-search"><?php esc_html_e( 'Find another order', 'casekit-order-replies' ); ?></label>
						<div class="ckr-order-search-row"><input id="ckr-order-search" type="search" maxlength="100" autocomplete="off" placeholder="<?php esc_attr_e( 'Number, customer name or email', 'casekit-order-replies' ); ?>" /><button id="ckr-order-search-button" type="button"><?php esc_html_e( 'Search', 'casekit-order-replies' ); ?></button></div>
						<p id="ckr-order-search-status" role="status" aria-live="polite"></p>
						<ul id="ckr-order-search-results" class="ckr-order-search-results" hidden></ul>
					</div>
					</details>
					<?php if ( ! $recent_orders ) : ?>
						<div class="ckr-empty-state"><p><?php esc_html_e( 'No orders yet? See how your first reply will look.', 'casekit-order-replies' ); ?></p><button class="ckr-demo-example" type="button"><?php esc_html_e( 'Try a sample order', 'casekit-order-replies' ); ?></button><p><?php esc_html_e( 'This preview uses sample data. Create a WooCommerce order when you are ready.', 'casekit-order-replies' ); ?></p></div>
					<?php endif; ?>
			<?php else : ?>
				<div class="ckr-order-head">
					<p class="ckr-order-context"><?php /* translators: %s is the current WooCommerce order number. */ echo esc_html( sprintf( __( 'Order #%s', 'casekit-order-replies' ), $context_number ) ); ?></p>
					<button id="ckr-expand" class="ckr-expand" type="button" aria-haspopup="dialog" aria-controls="ckr-dialog"><?php esc_html_e( 'Expand', 'casekit-order-replies' ); ?></button>
				</div>
			<?php endif; ?>
			<div class="ckr-message-head">
				<label for="ckr-message"><?php esc_html_e( 'Customer message', 'casekit-order-replies' ); ?></label>
				<button id="ckr-example" class="ckr-example" type="button"><?php esc_html_e( 'Try a question', 'casekit-order-replies' ); ?></button>
			</div>
			<textarea id="ckr-message" rows="3" maxlength="2000" placeholder="<?php esc_attr_e( 'Paste the customer’s question…', 'casekit-order-replies' ); ?>"></textarea>
			<p id="ckr-auto-language" class="ckr-auto-language" aria-live="polite"><?php esc_html_e( 'Reply in the customer’s language', 'casekit-order-replies' ); ?></p>
			<details class="ckr-adjust">
				<summary><?php esc_html_e( 'Adjust language or topic', 'casekit-order-replies' ); ?></summary>
				<div class="ckr-controls">
				<div><label for="ckr-intent"><?php esc_html_e( 'Question', 'casekit-order-replies' ); ?></label>
					<select id="ckr-intent">
						<option value="auto"><?php esc_html_e( 'Detect from message', 'casekit-order-replies' ); ?></option>
						<option value="status"><?php esc_html_e( 'Order or tracking status', 'casekit-order-replies' ); ?></option>
						<option value="refund"><?php esc_html_e( 'Refund question', 'casekit-order-replies' ); ?></option>
						<option value="change"><?php esc_html_e( 'Cancel or change', 'casekit-order-replies' ); ?></option>
						<option value="issue"><?php esc_html_e( 'Problem with items', 'casekit-order-replies' ); ?></option>
					</select>
				</div>
				<div><label for="ckr-locale"><?php esc_html_e( 'Reply language', 'casekit-order-replies' ); ?></label>
					<select id="ckr-locale">
						<option value="auto" selected><?php esc_html_e( 'Customer language (automatic)', 'casekit-order-replies' ); ?></option>
						<option value="en">English</option>
						<option value="fr">Français</option>
						<option value="es">Español</option>
						<option value="de">Deutsch</option>
						<option value="it">Italiano</option>
					</select>
				</div>
				</div>
			</details>
			<div class="ckr-connect" <?php echo $service_consent ? 'hidden' : ''; ?> role="group" aria-labelledby="ckr-connect-title">
				<strong id="ckr-connect-title"><?php esc_html_e( 'Connect CaseKit', 'casekit-order-replies' ); ?></strong>
				<p><?php esc_html_e( 'CaseKit processes your message and order reply details. OpenAI processes the message when needed, plus Pro writing preferences.', 'casekit-order-replies' ); ?> <a href="https://api.casekit.app/woo/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy', 'casekit-order-replies' ); ?></a> · <a href="https://api.casekit.app/woo/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'casekit-order-replies' ); ?></a></p>
				<button id="ckr-connect" type="button"><?php esc_html_e( 'Connect and draft', 'casekit-order-replies' ); ?></button>
			</div>
			<div class="ckr-actions"><button id="ckr-generate" type="button" aria-describedby="ckr-service-summary" <?php echo $service_consent ? '' : 'hidden'; ?>><?php esc_html_e( 'Draft reply', 'casekit-order-replies' ); ?></button><span id="ckr-status" role="status" aria-live="polite"></span></div>
			<p id="ckr-service-summary" class="ckr-service-note"><?php esc_html_e( 'AI when helpful. You review and send.', 'casekit-order-replies' ); ?></p>
			<div id="ckr-replace-confirm" class="ckr-replace-confirm" hidden role="group" aria-labelledby="ckr-replace-title">
				<strong id="ckr-replace-title"><?php esc_html_e( 'Replace your edited reply?', 'casekit-order-replies' ); ?></strong>
				<p><?php esc_html_e( 'Your current text stays here until the new reply is ready.', 'casekit-order-replies' ); ?></p>
				<div class="ckr-confirm-actions"><button id="ckr-replace" type="button"><?php esc_html_e( 'Replace my edited reply', 'casekit-order-replies' ); ?></button><button id="ckr-keep-reply" type="button"><?php esc_html_e( 'Cancel update', 'casekit-order-replies' ); ?></button></div>
			</div>
			<details class="ckr-reply-options">
				<summary><?php esc_html_e( 'Reply options', 'casekit-order-replies' ); ?></summary>
				<p id="ckr-local-summary"><?php esc_html_e( 'Order-based templates. No AI. Unlimited.', 'casekit-order-replies' ); ?></p>
				<button id="ckr-local" type="button" aria-describedby="ckr-local-summary"><?php esc_html_e( 'Local reply', 'casekit-order-replies' ); ?></button>
			</details>
			<div class="ckr-result">
				<div class="ckr-result-head"><label for="ckr-draft"><?php esc_html_e( 'Your reply', 'casekit-order-replies' ); ?></label><span id="ckr-language-badge" class="ckr-reply-tag" hidden></span></div>
				<p id="ckr-demo-note" class="ckr-demo-note" hidden><?php esc_html_e( 'Example order — no customer data. Select a real order to draft a customer reply.', 'casekit-order-replies' ); ?></p>
				<p id="ckr-stale-note" class="ckr-stale-note" hidden><?php esc_html_e( 'Your previous reply is kept. Update it to include your changes.', 'casekit-order-replies' ); ?></p>
				<div class="ckr-result-tags"><span id="ckr-ai-badge" hidden></span><span id="ckr-topic-badge" class="ckr-reply-tag" hidden></span></div>
				<textarea id="ckr-draft" rows="8" readonly></textarea>
				<button id="ckr-copy" type="button" disabled><?php esc_html_e( 'Copy reply', 'casekit-order-replies' ); ?></button>
				<p class="ckr-review-note"><?php esc_html_e( 'Review and edit, then copy.', 'casekit-order-replies' ); ?></p>
				<details class="ckr-fact-panel"><summary><?php esc_html_e( 'Based on this order', 'casekit-order-replies' ); ?></summary><ul id="ckr-facts" hidden></ul></details>
			</div>
		</section>
		<?php if ( $in_order ) : ?>
			<button id="ckr-order-launch" class="ckr-order-launch button" type="button" aria-haspopup="dialog" aria-controls="ckr-dialog"><img src="<?php echo esc_url( CASEKIT_REPLIES_URL . 'assets/casekit-icon.png?ver=' . CASEKIT_REPLIES_VERSION ); ?>" alt="" width="20" height="20" /><?php esc_html_e( 'Reply with CaseKit', 'casekit-order-replies' ); ?></button>
			<dialog id="ckr-dialog" class="ckr-dialog" aria-labelledby="ckr-dialog-title">
				<div class="ckr-dialog-head"><div><h2 id="ckr-dialog-title"><?php esc_html_e( 'Reply with CaseKit', 'casekit-order-replies' ); ?></h2><p><?php esc_html_e( 'Your order, question and reply stay together.', 'casekit-order-replies' ); ?></p></div><button id="ckr-close-dialog" type="button"><?php esc_html_e( 'Close', 'casekit-order-replies' ); ?></button></div>
				<div class="ckr-dialog-body"></div>
			</dialog>
		<?php endif; ?>
		<?php
	}

	/** @return WC_Order[] */
	private static function recent_orders( $selected ): array {
		$orders = wc_get_orders( array( 'type' => 'shop_order', 'limit' => 20, 'orderby' => 'date', 'order' => 'DESC' ) );
		if ( ! is_array( $orders ) ) {
			$orders = array();
		}
		$orders = array_values( array_filter( $orders, static function ( $order ) {
			return $order && self::can_edit_order( $order->get_id() );
		} ) );
		$orders = array_slice( $orders, 0, 12 );
		if ( $selected ) {
			$found = false;
			foreach ( $orders as $order ) {
				if ( (int) $order->get_id() === (int) $selected ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				$order = wc_get_order( $selected );
				if ( $order && 'shop_order' === $order->get_type() && self::can_edit_order( $selected ) ) {
					array_unshift( $orders, $order );
				}
			}
		}
		return $orders;
	}

	/** Match WooCommerce's order screen's object-level edit check. */
	private static function can_edit_order( $order_id ): bool {
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			return false;
		}
		$type = get_post_type_object( 'shop_order' );
		if ( $type && isset( $type->cap->edit_post ) && current_user_can( $type->cap->edit_post, $order_id ) ) {
			return true;
		}
		return current_user_can( 'manage_woocommerce' );
	}

	private static function settings_url(): string {
		return admin_url( 'admin.php?page=' . self::SETTINGS_SLUG );
	}

	/** Keep character limits intact even when PHP mbstring is unavailable. */
	private static function limit_text( string $value, int $limit ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit, 'UTF-8' );
		}
		return preg_match( '/^.{0,' . absint( $limit ) . '}/us', $value, $matches ) ? $matches[0] : '';
	}

	/** Defaults mirror the compact settings in the CaseKit Shopify app. */
	private static function settings(): array {
		$value = get_option( self::OPTION, array() );
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		$locale = isset( $value['default_locale'] ) && is_string( $value['default_locale'] ) ? sanitize_key( $value['default_locale'] ) : 'en';
		$rules  = isset( $value['rules'] ) && is_array( $value['rules'] ) ? $value['rules'] : array();
		return array(
			'default_locale' => in_array( $locale, array( 'en', 'fr', 'es', 'de', 'it' ), true ) ? $locale : 'en',
			'order_prefix'   => isset( $value['order_prefix'] ) && is_string( $value['order_prefix'] ) ? substr( $value['order_prefix'], 0, 8 ) : '#',
			'tone'           => isset( $value['tone'] ) && is_string( $value['tone'] ) ? $value['tone'] : '',
			'reply_instructions' => isset( $value['reply_instructions'] ) && is_string( $value['reply_instructions'] ) ? $value['reply_instructions'] : '',
			'rules'          => $rules,
		);
	}

	private static function plan_panel(): void {
		$connected = CaseKit_Managed::is_connected();
		$plan = $connected ? CaseKit_Managed::entitlements() : array();
		$unavailable = is_wp_error( $plan );
		$plan = is_array( $plan ) ? $plan : array();
		$is_pro = isset( $plan['plan'] ) && 'pro' === $plan['plan'];
		$used = isset( $plan['used'] ) ? max( 0, absint( $plan['used'] ) ) : 0;
		$plan_source = isset( $plan['planSource'] ) && is_string( $plan['planSource'] ) ? $plan['planSource'] : 'free';
		$is_trial = $is_pro && 'demo' === $plan_source;
		$has_paid_billing = CaseKit_Managed::has_paid_billing() || 'paypal' === $plan_source;
		$can_manage_billing = current_user_can( 'manage_woocommerce' );
		$billing_available_on_pro = $has_paid_billing || in_array( $plan_source, array( 'paypal', 'demo' ), true );
		$usage_detail = '';
		if ( $unavailable ) {
			$usage = __( 'Usage unavailable', 'casekit-order-replies' );
		} elseif ( $is_pro ) {
			$usage = __( 'Unlimited replies', 'casekit-order-replies' );
			/* translators: %d is the number of replies generated this month. */
			$usage_detail = sprintf( _n( '%d reply generated this month', '%d replies generated this month', $used, 'casekit-order-replies' ), $used );
		} else {
			$remaining = max( 0, 25 - $used );
			/* translators: %d is the number of service replies remaining this month. */
			$usage = sprintf( _n( '%d reply left this month', '%d replies left this month', $remaining, 'casekit-order-replies' ), $remaining );
		}
		$demo_expiry = '';
		if ( $is_pro && isset( $plan['planSource'], $plan['planExpiresAt'] ) && 'demo' === $plan['planSource'] && is_string( $plan['planExpiresAt'] ) && strtotime( $plan['planExpiresAt'] ) ) {
			/* translators: %s is the local date when the Pro demo ends. */
			$demo_expiry = sprintf( __( 'Trial ends %s', 'casekit-order-replies' ), wp_date( get_option( 'date_format' ), strtotime( $plan['planExpiresAt'] ) ) );
		}
		?>
		<div class="ckr-side-card ckr-plan" data-plan="<?php echo esc_attr( $unavailable ? 'unavailable' : ( $is_pro ? 'pro' : 'free' ) ); ?>" data-plan-source="<?php echo esc_attr( $plan_source ); ?>" data-has-paid-billing="<?php echo $has_paid_billing ? '1' : '0'; ?>">
			<div class="ckr-plan-heading">
				<img src="<?php echo esc_url( CASEKIT_REPLIES_URL . 'assets/casekit-icon.png?ver=' . CASEKIT_REPLIES_VERSION ); ?>" alt="" width="36" height="36" />
				<div><h2>CaseKit</h2><p class="ckr-plan-current"><?php echo esc_html( $unavailable ? __( 'Plan unavailable', 'casekit-order-replies' ) : ( $is_trial ? __( 'Pro trial', 'casekit-order-replies' ) : ( $is_pro ? __( 'Pro plan', 'casekit-order-replies' ) : __( 'Free plan', 'casekit-order-replies' ) ) ) ); ?></p></div>
			</div>
			<p class="ckr-usage"><?php echo esc_html( $usage ); ?></p>
			<p class="ckr-usage-detail ckr-local-usage" <?php echo $is_pro && ! $unavailable ? '' : 'hidden'; ?>><?php echo esc_html( $usage_detail ); ?></p>
			<div class="ckr-pro-option" <?php echo ( $is_pro || $unavailable ) ? 'hidden' : ''; ?>><strong><?php esc_html_e( 'Pro', 'casekit-order-replies' ); ?></strong><span><?php esc_html_e( 'Unlimited replies + your store voice', 'casekit-order-replies' ); ?></span></div>
			<?php if ( $can_manage_billing ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" rel="noopener noreferrer">
					<input type="hidden" name="action" value="casekit_replies_billing" />
					<?php wp_nonce_field( 'casekit_replies_billing' ); ?>
					<button type="submit" class="ckr-upgrade-link" data-available-on-pro="<?php echo $billing_available_on_pro ? '1' : '0'; ?>" <?php echo ( $is_pro && ! $billing_available_on_pro && ! $unavailable ) ? 'hidden' : ''; ?>><span class="ckr-billing-label"><?php echo esc_html( ( $has_paid_billing || $unavailable ) ? __( 'Manage Pro', 'casekit-order-replies' ) : ( $is_trial ? __( 'Keep Pro', 'casekit-order-replies' ) : __( 'Upgrade to Pro', 'casekit-order-replies' ) ) ); ?></span> <span aria-hidden="true">↗</span></button>
				</form>
			<?php endif; ?>
			<?php if ( $demo_expiry ) : ?><p class="ckr-demo-expiry"><?php echo esc_html( $demo_expiry ); ?></p><?php endif; ?>
			<p class="ckr-billing-notice" <?php echo $has_paid_billing ? '' : 'hidden'; ?>><?php esc_html_e( 'Disconnecting or uninstalling CaseKit does not cancel your PayPal subscription. A store manager can cancel through Manage Pro, or cancel in PayPal automatic payments.', 'casekit-order-replies' ); ?></p>
		</div>
		<?php
	}

	public static function settings_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot change CaseKit settings.', 'casekit-order-replies' ) );
		}
		$s = self::settings();
		$r = $s['rules'];
		$plan = CaseKit_Managed::is_connected() ? CaseKit_Managed::entitlements() : array();
		$is_pro = is_array( $plan ) && isset( $plan['plan'] ) && 'pro' === $plan['plan'];
		?>
		<div class="wrap ckr-wrap ckr-settings-page">
			<div class="ckr-page-head"><img src="<?php echo esc_url( CASEKIT_REPLIES_URL . 'assets/casekit-icon.png?ver=' . CASEKIT_REPLIES_VERSION ); ?>" alt="" width="46" height="46" /><div><h1><?php esc_html_e( 'CaseKit Settings', 'casekit-order-replies' ); ?></h1><p><?php esc_html_e( 'Order matching, language, tone and store rules.', 'casekit-order-replies' ); ?></p></div></div>
			<?php if ( isset( $_GET['settings'] ) && is_string( $_GET['settings'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['settings'] ) ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'casekit-order-replies' ); ?></p></div><?php endif; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status message only. ?>
			<?php if ( isset( $_GET['settings'] ) && is_string( $_GET['settings'] ) && 'disconnected' === sanitize_key( wp_unslash( $_GET['settings'] ) ) ) : ?><div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'CaseKit disconnected and account data deleted.', 'casekit-order-replies' ); ?></p></div><?php endif; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status message only. ?>
			<?php if ( isset( $_GET['settings'] ) && is_string( $_GET['settings'] ) && 'disconnect_failed' === sanitize_key( wp_unslash( $_GET['settings'] ) ) ) : ?><div class="notice notice-error"><p><?php esc_html_e( 'Could not disconnect from CaseKit. Please try again or contact CaseKit support.', 'casekit-order-replies' ); ?></p></div><?php endif; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Status message only. ?>
			<div class="ckr-page-grid"><div class="ckr-settings-card">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="casekit_replies_save_settings" />
					<?php wp_nonce_field( 'casekit_replies_save_settings' ); ?>
					<h2><?php esc_html_e( 'Order detection and language', 'casekit-order-replies' ); ?></h2>
					<label for="ckr-order-prefix"><?php esc_html_e( 'Order number prefix', 'casekit-order-replies' ); ?></label>
					<input id="ckr-order-prefix" name="order_prefix" type="text" maxlength="8" value="<?php echo esc_attr( $s['order_prefix'] ); ?>" />
					<p class="description"><?php esc_html_e( 'Use # for #1002, or leave blank for 1002. A pasted message can select a matching recent order; older orders can be opened by ID.', 'casekit-order-replies' ); ?></p>
						<label for="ckr-default-locale"><?php esc_html_e( 'Fallback reply language', 'casekit-order-replies' ); ?></label>
					<select id="ckr-default-locale" name="default_locale">
						<?php foreach ( array( 'en' => 'English', 'fr' => 'Français', 'es' => 'Español', 'de' => 'Deutsch', 'it' => 'Italiano' ) as $code => $label ) : ?>
							<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $s['default_locale'], $code ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<h2><?php esc_html_e( 'Your store voice', 'casekit-order-replies' ); ?> <span class="ckr-pro-label">Pro</span></h2>
					<fieldset class="ckr-store-voice" <?php disabled( ! $is_pro ); ?>>
						<label for="ckr-tone"><?php esc_html_e( 'Tone', 'casekit-order-replies' ); ?></label>
						<input id="ckr-tone" name="tone" type="text" maxlength="200" value="<?php echo esc_attr( $s['tone'] ); ?>" placeholder="<?php esc_attr_e( 'Warm, clear and brief.', 'casekit-order-replies' ); ?>" />
						<label for="ckr-reply-instructions"><?php esc_html_e( 'Reply instructions', 'casekit-order-replies' ); ?></label>
						<textarea id="ckr-reply-instructions" name="reply_instructions" maxlength="800" rows="3" placeholder="<?php esc_attr_e( 'Keep replies concise. Use a friendly, professional style.', 'casekit-order-replies' ); ?>"><?php echo esc_textarea( $s['reply_instructions'] ); ?></textarea>
					</fieldset>
					<p class="description"><?php echo esc_html( $is_pro ? __( 'Writing preferences for CaseKit replies. Order facts and policies always take priority.', 'casekit-order-replies' ) : __( 'Available with Pro. Your saved preferences are kept.', 'casekit-order-replies' ) ); ?></p>
					<details class="ckr-order-policies"><summary><?php esc_html_e( 'Order policies', 'casekit-order-replies' ); ?></summary>
					<p class="description"><?php esc_html_e( 'Available on every plan, including local replies. Leave unknown values blank.', 'casekit-order-replies' ); ?></p>
					<div class="ckr-rule-grid">
						<?php foreach ( array( 'returnWindowDays' => array( __( 'Return window (days)', 'casekit-order-replies' ), 730 ), 'processingDays' => array( __( 'Processing time (business days)', 'casekit-order-replies' ), 90 ), 'refundDays' => array( __( 'Card refund time (working days)', 'casekit-order-replies' ), 90 ), 'dnrWaitHours' => array( __( 'Lost parcel wait (hours)', 'casekit-order-replies' ), 720 ) ) as $key => $field ) : ?>
							<div><label for="ckr-<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label><input id="ckr-<?php echo esc_attr( $key ); ?>" name="rules[<?php echo esc_attr( $key ); ?>]" type="number" min="1" max="<?php echo esc_attr( $field[1] ); ?>" value="<?php echo esc_attr( isset( $r[ $key ] ) ? $r[ $key ] : '' ); ?>" /></div>
						<?php endforeach; ?>
					</div>
					<label for="ckr-return-shipping"><?php esc_html_e( 'Return postage', 'casekit-order-replies' ); ?></label>
					<select id="ckr-return-shipping" name="rules[returnShippingPaidBy]">
						<option value=""><?php esc_html_e( 'Do not mention', 'casekit-order-replies' ); ?></option>
						<option value="store" <?php selected( isset( $r['returnShippingPaidBy'] ) ? $r['returnShippingPaidBy'] : '', 'store' ); ?>><?php esc_html_e( 'Store pays', 'casekit-order-replies' ); ?></option>
						<option value="customer" <?php selected( isset( $r['returnShippingPaidBy'] ) ? $r['returnShippingPaidBy'] : '', 'customer' ); ?>><?php esc_html_e( 'Customer pays', 'casekit-order-replies' ); ?></option>
					</select>
					<?php foreach ( array( 'returnsUnusedOnly' => __( 'Returns require unused items', 'casekit-order-replies' ), 'digitalNoReturnAfterAccess' => __( 'Digital content cannot be returned after access', 'casekit-order-replies' ), 'faultyReturnPostageByStore' => __( 'Store pays postage for confirmed faulty items', 'casekit-order-replies' ) ) as $key => $label ) : ?>
						<label class="ckr-check"><input type="checkbox" name="rules[<?php echo esc_attr( $key ); ?>]" value="1" <?php checked( ! empty( $r[ $key ] ) ); ?> /> <?php echo esc_html( $label ); ?></label>
					<?php endforeach; ?>
					<label for="ckr-policy-notes"><?php esc_html_e( 'Other policy notes for staff review', 'casekit-order-replies' ); ?></label>
					<textarea id="ckr-policy-notes" name="rules[policyNotes]" maxlength="800" rows="4"><?php echo esc_textarea( isset( $r['policyNotes'] ) ? $r['policyNotes'] : '' ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Free-text notes appear in the staff fact panel. They are never sent as a promise to the customer.', 'casekit-order-replies' ); ?></p>
					</details>
					<button class="button button-primary" type="submit"><?php esc_html_e( 'Save settings', 'casekit-order-replies' ); ?></button>
				</form>
			</div><aside class="ckr-aside"><?php self::plan_panel(); ?><div class="ckr-side-card"><h2><?php esc_html_e( 'Privacy', 'casekit-order-replies' ); ?></h2><p><?php esc_html_e( 'CaseKit processes reply data with OpenAI.', 'casekit-order-replies' ); ?></p><p><a href="https://api.casekit.app/woo/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'casekit-order-replies' ); ?></a> · <a href="https://api.casekit.app/woo/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms', 'casekit-order-replies' ); ?></a></p><form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>"><input type="hidden" name="action" value="casekit_replies_disconnect" /><?php wp_nonce_field( 'casekit_replies_disconnect' ); ?><button class="button" type="submit"><?php esc_html_e( 'Disconnect and delete account data', 'casekit-order-replies' ); ?></button></form></div></aside></div>
		</div>
		<?php
	}

	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot change CaseKit settings.', 'casekit-order-replies' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'casekit_replies_save_settings' );
		$locale = isset( $_POST['default_locale'] ) && is_string( $_POST['default_locale'] ) ? sanitize_key( wp_unslash( $_POST['default_locale'] ) ) : 'en';
		$prefix = isset( $_POST['order_prefix'] ) && is_string( $_POST['order_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['order_prefix'] ) ) : '#';
		$prefix = preg_match( '/^[#A-Za-z0-9-]{0,8}$/', $prefix ) ? $prefix : '#';
		$previous = self::settings();
		$tone = isset( $_POST['tone'] ) && is_string( $_POST['tone'] ) ? sanitize_text_field( wp_unslash( $_POST['tone'] ) ) : $previous['tone'];
		$instructions = isset( $_POST['reply_instructions'] ) && is_string( $_POST['reply_instructions'] ) ? sanitize_textarea_field( wp_unslash( $_POST['reply_instructions'] ) ) : $previous['reply_instructions'];
		$raw_rules = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? map_deep( wp_unslash( $_POST['rules'] ), 'sanitize_textarea_field' ) : array();
		$rules = array();
		foreach ( array( 'returnWindowDays' => 730, 'processingDays' => 90, 'refundDays' => 90, 'dnrWaitHours' => 720 ) as $key => $max ) {
			$n = isset( $raw_rules[ $key ] ) && is_scalar( $raw_rules[ $key ] ) ? absint( $raw_rules[ $key ] ) : 0;
			$rules[ $key ] = $n >= 1 && $n <= $max ? $n : null;
		}
		$shipping = isset( $raw_rules['returnShippingPaidBy'] ) && is_string( $raw_rules['returnShippingPaidBy'] ) ? sanitize_key( $raw_rules['returnShippingPaidBy'] ) : '';
		$rules['returnShippingPaidBy'] = in_array( $shipping, array( 'store', 'customer' ), true ) ? $shipping : '';
		foreach ( array( 'returnsUnusedOnly', 'digitalNoReturnAfterAccess', 'faultyReturnPostageByStore' ) as $key ) {
			$rules[ $key ] = isset( $raw_rules[ $key ] ) && '1' === $raw_rules[ $key ];
		}
		$rules['policyNotes'] = isset( $raw_rules['policyNotes'] ) && is_string( $raw_rules['policyNotes'] ) ? self::limit_text( sanitize_textarea_field( $raw_rules['policyNotes'] ), 800 ) : '';
		update_option( self::OPTION, array(
			'default_locale' => in_array( $locale, array( 'en', 'fr', 'es', 'de', 'it' ), true ) ? $locale : 'en',
			'order_prefix' => $prefix,
			'tone' => self::limit_text( $tone, 200 ),
			'reply_instructions' => self::limit_text( $instructions, 800 ),
			'rules' => $rules,
		), false );
		wp_safe_redirect( add_query_arg( array( 'page' => self::SETTINGS_SLUG, 'settings' => 'saved' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	public static function disconnect(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You cannot disconnect CaseKit.', 'casekit-order-replies' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'casekit_replies_disconnect' );
		$result = CaseKit_Managed::disconnect();
		if ( ! is_wp_error( $result ) ) {
			delete_user_option( get_current_user_id(), self::CONSENT_META, false );
		}
		wp_safe_redirect( add_query_arg( array(
			'page' => self::SETTINGS_SLUG,
			'settings' => is_wp_error( $result ) ? 'disconnect_failed' : 'disconnected',
		), admin_url( 'admin.php' ) ) );
		exit;
	}

	/** POST + WP nonce authorizes a signed, installation-bound billing session. */
	public static function billing(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Only a store manager can manage CaseKit Pro.', 'casekit-order-replies' ), '', array( 'response' => 403 ) );
		}
		if ( ! isset( $_SERVER['REQUEST_METHOD'] ) || 'POST' !== $_SERVER['REQUEST_METHOD'] ) {
			wp_die( esc_html__( 'Open CaseKit billing from its Upgrade or Manage Pro button.', 'casekit-order-replies' ), '', array( 'response' => 405 ) );
		}
		check_admin_referer( 'casekit_replies_billing' );
		$result = CaseKit_Managed::billing_session();
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), esc_html__( 'CaseKit billing unavailable', 'casekit-order-replies' ), array( 'response' => 503, 'back_link' => true ) );
		}
		// The client has checked this exact CaseKit URL. Scope the trusted host
		// allowance to this redirect rather than altering other plugins' redirects.
		$allow_checkout_host = static function ( array $hosts ): array {
			$hosts[] = 'casekit.app';
			return $hosts;
		};
		add_filter( 'allowed_redirect_hosts', $allow_checkout_host );
		try {
			$redirected = wp_safe_redirect( $result['checkoutUrl'], 303, 'CaseKit' );
		} finally {
			remove_filter( 'allowed_redirect_hosts', $allow_checkout_host );
		}
		if ( ! $redirected ) {
			wp_die( esc_html__( 'CaseKit could not open billing. Please try again.', 'casekit-order-replies' ), '', array( 'response' => 503 ) );
		}
		exit;
	}

	public static function privacy_policy_content(): void {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = '<p>' . esc_html__( 'After a store worker chooses Connect and draft, Draft reply sends the customer message and candidate order replies to api.casekit.app. Those replies can include an order number, customer first name, status, tracking details, refund amount and item names. CaseKit sends the customer message to OpenAI when useful to interpret it. Pro tone and reply instructions may also be sent to OpenAI. Candidate order replies stay with CaseKit and are not sent to OpenAI. CaseKit records the worker’s consent for this site in their WordPress user profile. The Local reply action under Reply options processes messages and order facts only on this WordPress site, without a service account or monthly limit.', 'casekit-order-replies' ) . '</p>';
		$content .= '<p>' . esc_html__( 'CaseKit stores the connected site URL, an encrypted connection secret, monthly usage, temporary draft IDs, and AI token and cost totals. It does not intentionally store customer messages or draft text. A store manager can delete the CaseKit service account data from WooCommerce > CaseKit Settings. A keyed site fingerprint, the current monthly allowance used and any abuse restriction remain to prevent quota resets; the guard contains no plaintext site URL, connection secret or customer data.', 'casekit-order-replies' ) . '</p>';
		$content .= '<p>' . esc_html__( 'Optional WooCommerce Pro subscriptions are paid through PayPal. CaseKit retains a keyed site fingerprint and minimal payment and subscription identifiers for financial records and to restore paid access after reconnection; these records contain no customer messages or order data. Disconnecting or uninstalling CaseKit does not cancel a PayPal subscription. Cancel through Manage Pro or PayPal automatic payments before disconnecting.', 'casekit-order-replies' ) . '</p>';
		$content .= '<p><a href="https://api.casekit.app/woo/privacy">' . esc_html__( 'CaseKit privacy policy', 'casekit-order-replies' ) . '</a></p>';
		wp_add_privacy_policy_content( __( 'CaseKit Order Replies for WooCommerce', 'casekit-order-replies' ), wp_kses_post( $content ) );
	}

	public static function rest_routes(): void {
		register_rest_route(
			self::ROUTE,
			'/draft',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'draft' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_shop_orders' );
				},
			)
		);
		register_rest_route(
			self::ROUTE,
			'/enhance',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'enhance' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_shop_orders' );
				},
			)
		);
		register_rest_route(
			self::ROUTE,
			'/commit',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'commit' ),
				'permission_callback' => static function () {
					return current_user_can( 'edit_shop_orders' );
				},
			)
		);
	}

	/** All built-in drafting is available locally, without a service or quota. */
	public static function draft( $request ) {
		return self::make_draft( $request, false );
	}

	private static function has_service_consent(): bool {
		return '2' === get_user_option( self::CONSENT_META, get_current_user_id() );
	}

	/** Each worker explicitly connects before any customer data leaves the site. */
	public static function enhance( $request ) {
		$params = $request->get_json_params();
		if ( ! self::has_service_consent() && ( ! is_array( $params ) || ! isset( $params['ai_consent'] ) || true !== $params['ai_consent'] ) ) {
			return new WP_Error( 'casekit_ai_consent_required', __( 'Choose Connect and draft to let CaseKit process this reply.', 'casekit-order-replies' ), array( 'status' => 400 ) );
		}
		return self::make_draft( $request, true );
	}

	/** Staff facts follow the chosen reply language, independently of admin UI. */
	private static function staff_policy_note( string $locale, string $note ): string {
		$labels = array(
			'en' => 'Store policy notes for staff: ',
			'fr' => 'Notes sur les règles de la boutique pour l’équipe : ',
			'es' => 'Notas sobre las políticas de la tienda para el equipo: ',
			'de' => 'Hinweise zu den Shop-Richtlinien für das Team: ',
			'it' => 'Note sulle regole del negozio per il personale: ',
		);
		return $labels[ $locale ] . $note;
	}

	/** No draft or customer message is persisted in WordPress. */
	private static function make_draft( $request, bool $hosted ) {
		$params   = $request->get_json_params();
		$params   = is_array( $params ) ? $params : array();
		$order_id = isset( $params['order_id'] ) ? absint( $params['order_id'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		if ( ! $order || 'shop_order' !== $order->get_type() ) {
			return new WP_Error( 'casekit_order_not_found', __( 'Choose a valid WooCommerce order.', 'casekit-order-replies' ), array( 'status' => 404 ) );
		}
		if ( ! self::can_edit_order( $order_id ) ) {
			return new WP_Error( 'casekit_order_forbidden', __( 'You cannot draft a reply for this order.', 'casekit-order-replies' ), array( 'status' => 403 ) );
		}
		$raw_message = isset( $params['message'] ) && is_string( $params['message'] ) ? $params['message'] : '';
		$message     = sanitize_textarea_field( $raw_message );
		$message     = self::limit_text( $message, 2000 );
		$intent      = isset( $params['intent'] ) && is_string( $params['intent'] ) ? sanitize_key( $params['intent'] ) : 'auto';
		$intent      = in_array( $intent, array( 'auto', 'status', 'refund', 'change', 'issue' ), true ) ? $intent : 'auto';
		$locale      = isset( $params['locale'] ) && is_string( $params['locale'] ) ? sanitize_key( $params['locale'] ) : 'en';
		$locale      = in_array( $locale, array( 'en', 'fr', 'es', 'de', 'it' ), true ) ? $locale : 'en';
		$settings = self::settings();
		if ( ! $hosted ) {
			$preview = CaseKit_Draft_Engine::build( $order, $message, $intent, $locale, $settings['rules'] );
			if ( ! empty( $settings['rules']['policyNotes'] ) && is_string( $settings['rules']['policyNotes'] ) ) {
				$preview['facts'][] = self::staff_policy_note( $locale, $settings['rules']['policyNotes'] );
			}
			return rest_ensure_response( array(
				'draft' => $preview['draft'],
				'draft_id' => '',
				'case_label' => $preview['case_label'],
				'facts' => $preview['facts'],
				'locale' => $locale,
				'ai_used' => false,
			) );
		}
		if ( isset( $params['ai_consent'] ) && true === $params['ai_consent'] ) {
			update_user_option( get_current_user_id(), self::CONSENT_META, '2', false );
		}
		$bases = array();
		$built = array();
		foreach ( array( 'status', 'refund', 'change', 'issue' ) as $candidate ) {
			$built[ $candidate ] = CaseKit_Draft_Engine::build( $order, $message, $candidate, $locale, $settings['rules'] );
			$bases[ $candidate ] = $built[ $candidate ]['draft'];
		}
		$service = CaseKit_Managed::draft( array(
			'serviceVersion' => 2,
			'bases' => $bases,
			'message' => $message,
			'locale' => $locale,
			'fallbackIntent' => CaseKit_Draft_Engine::detect_intent( 'auto', $message ),
			'selectedIntent' => $intent,
			'tone' => $settings['tone'],
			'instructions' => $settings['reply_instructions'],
		) );
		if ( is_wp_error( $service ) ) {
			return $service;
		}
		$chosen = isset( $service['intent'] ) && in_array( $service['intent'], array( 'status', 'refund', 'change', 'issue' ), true ) ? $service['intent'] : '';
		$draft_id = isset( $service['draftId'] ) && is_string( $service['draftId'] ) ? $service['draftId'] : '';
		$text = isset( $service['text'] ) && is_string( $service['text'] ) ? $service['text'] : '';
		if ( ! $chosen || ! preg_match( '/^wdft_[a-f0-9]{24}$/', $draft_id ) || '' === trim( $text ) ) {
			return new WP_Error( 'casekit_invalid_response', __( 'CaseKit returned an invalid draft. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$is_v2 = isset( $service['serviceVersion'] ) && 2 === $service['serviceVersion'];
		$source_intents = $is_v2 && isset( $service['sourceIntents'] ) && is_array( $service['sourceIntents'] ) ? $service['sourceIntents'] : array( $chosen );
		if ( $is_v2 && (
			! isset( $service['sourceIntents'] ) || ! is_array( $service['sourceIntents'] ) ||
			! isset( $service['locale'] ) || $locale !== $service['locale'] ||
			count( $source_intents ) < 1 || count( $source_intents ) > 3 ||
			count( array_filter( $source_intents, 'is_string' ) ) !== count( $source_intents ) ||
			! in_array( $chosen, $source_intents, true ) ||
			$source_intents !== array_values( array_unique( array_intersect( $source_intents, array( 'status', 'refund', 'change', 'issue' ) ) ) ) ||
			self::limit_text( $text, 8000 ) !== $text || wp_strip_all_tags( $text ) !== $text ||
			preg_match( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text )
		) ) {
			return new WP_Error( 'casekit_invalid_response', __( 'CaseKit returned an invalid draft. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		$base = $bases[ $chosen ];
		$acknowledgments = array(
			'en' => array( 'I understand your concern.', "I'm sorry this has been frustrating." ),
			'fr' => array( 'Je comprends votre inquiétude.', 'Je suis désolé que cette situation soit frustrante.' ),
			'es' => array( 'Comprendo su preocupación.', 'Lamento la frustración que le causa esta situación.' ),
			'de' => array( 'Ich verstehe Ihre Sorge.', 'Es tut mir leid, dass diese Situation frustrierend ist.' ),
			'it' => array( 'Capisco la Sua preoccupazione.', 'Mi dispiace per la frustrazione causata da questa situazione.' ),
		);
		$allowed = array( $base );
		$paragraphs = explode( "\n\n", $base );
		if ( count( $paragraphs ) >= 2 ) {
			foreach ( $acknowledgments[ $locale ] as $ack ) {
				$variant = $paragraphs;
				array_splice( $variant, 1, 0, array( $ack ) );
				$allowed[] = implode( "\n\n", $variant );
			}
		}
		if ( ! $is_v2 && ! in_array( $text, $allowed, true ) ) {
			return new WP_Error( 'casekit_invalid_response', __( 'CaseKit could not verify the reply facts. Please try again.', 'casekit-order-replies' ), array( 'status' => 503 ) );
		}
		CaseKit_Managed::remember_plan( $service );
		$facts = array();
		$case_labels = array();
		foreach ( $source_intents as $source_intent ) {
			$facts = array_merge( $facts, $built[ $source_intent ]['facts'] );
			$case_labels[] = $built[ $source_intent ]['case_label'];
		}
		$facts = array_values( array_unique( $facts ) );
		if ( ! empty( $settings['rules']['policyNotes'] ) && is_string( $settings['rules']['policyNotes'] ) ) {
			$facts[] = self::staff_policy_note( $locale, $settings['rules']['policyNotes'] );
		}
		return rest_ensure_response(
			array(
				'draft'      => $text,
				'draft_id'   => $draft_id,
				'case_label' => implode( ' · ', array_unique( $case_labels ) ),
				'facts'      => $facts,
				'locale'     => $locale,
				'ai_used'    => isset( $service['mode'] ) && 'ai_guided' === $service['mode'],
				'service_consent' => self::has_service_consent(),
				'plan'       => isset( $service['plan'] ) ? $service['plan'] : 'free',
				'planSource' => isset( $service['planSource'] ) && in_array( $service['planSource'], array( 'free', 'manual', 'demo', 'paypal' ), true ) ? $service['planSource'] : 'free',
				'used'       => isset( $service['used'] ) ? absint( $service['used'] ) : 0,
			)
		);
	}

	public static function commit( $request ) {
		$params = $request->get_json_params();
		$draft_id = is_array( $params ) && isset( $params['draft_id'] ) && is_string( $params['draft_id'] ) ? $params['draft_id'] : '';
		if ( ! preg_match( '/^wdft_[a-f0-9]{24}$/', $draft_id ) ) {
			return new WP_Error( 'casekit_invalid_draft', __( 'Draft the reply again before copying it.', 'casekit-order-replies' ), array( 'status' => 400 ) );
		}
		$result = CaseKit_Managed::commit( $draft_id );
		if ( ! is_wp_error( $result ) ) {
			CaseKit_Managed::remember_plan( $result );
		}
		return is_wp_error( $result ) ? $result : rest_ensure_response( $result );
	}

	public static function action_links( $links ): array {
		if ( current_user_can( 'edit_shop_orders' ) ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ) . '">' . esc_html__( 'Open Reply Assistant', 'casekit-order-replies' ) . '</a>' );
		}
		return $links;
	}
}
