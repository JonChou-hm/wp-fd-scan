<?php
/**
 * Settings > Ad-Efficiency screen.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Admin screen, privacy policy text and the plugin action link.
 */
class AEFF_Admin {

	/**
	 * Settings page slug.
	 */
	const PAGE = 'ad-efficiency';

	/**
	 * Ad-Efficiency dashboard address the Connect button opens.
	 */
	const CONNECT_URL = 'https://app.ad-efficiency.com/dashboard';

	/**
	 * Hook in.
	 */
	public function hook() {
		add_action( 'admin_init', array( 'AEFF_Settings', 'register' ) );
		add_action( 'admin_init', array( $this, 'register_fields' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_text' ) );
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( AEFF_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * Whether WooCommerce is active.
	 *
	 * @return bool
	 */
	private static function woocommerce_active() {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * The Connect link: Ad-Efficiency's dashboard with this store's address
	 * prefilled. A plain link the admin opens; the plugin sends nothing.
	 *
	 * @return string
	 */
	public static function connect_url() {
		return add_query_arg( 'woo_url', rawurlencode( home_url() ), self::CONNECT_URL ) . '#accounts';
	}

	/**
	 * Add Settings > Ad-Efficiency.
	 */
	public function add_page() {
		add_options_page(
			__( 'Ad-Efficiency', 'ad-efficiency' ),
			__( 'Ad-Efficiency', 'ad-efficiency' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Settings link on the Plugins screen.
	 *
	 * @param string[] $links Existing links.
	 * @return string[]
	 */
	public function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'ad-efficiency' ) . '</a>' );
		return $links;
	}

	/**
	 * Suggested privacy policy text (Settings > Privacy > Policy guide).
	 */
	public function add_privacy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$paragraphs = array(
			__( 'This site uses Google Tag Manager. When you visit, your browser loads Tag Manager and the tags the site owner configured in it from Google (www.googletagmanager.com). Google receives the usual technical data of such a request, such as your IP address, browser details and the address of the page. What each configured tag collects depends on that tag and on the consent choices you make in our cookie banner.', 'ad-efficiency' ),
			__( 'Until you choose, Google consent mode defaults tell Google tags whether they may use cookies for advertising and analytics. Visitors from the European Economic Area, the United Kingdom and Switzerland start with these denied, unless this site chose other defaults.', 'ad-efficiency' ),
			__( 'If this site is a shop, the pages also share shopping events (products viewed, added to or removed from the cart, checkout started, orders placed) with Tag Manager. These events contain product details, prices and quantities and, for checkout and orders, the order number, tax, shipping and coupon codes (coupons restricted to particular email addresses, some special coupon types such as store credit, and codes that are not a published coupon are left out unless the shop changes that, codes containing @ are always left out, and the shop can switch coupon codes off). They do not contain your name, email address, phone number or postal address.', 'ad-efficiency' ),
			__( 'When you place an order, the order confirmation page makes one small request to this site before it passes the order on to Tag Manager, so that each order is passed on once, and only within 30 days of the order, or of its payment if it was paid later. For that, this site keeps a record of the order and the time for 30 days (or until 30 days after the payment, if the order was paid later), and longer only in the rare case that the order cannot yet be marked as passed on.', 'ad-efficiency' ),
			__( 'Passing cart changes to Tag Manager stores nothing in your browser: no cookies, no local or session storage. While you have items in your cart, each page you open makes one small request to this site to fetch the cart changes waiting to be passed on. They wait in your shopping session on this site; any older than five minutes are never passed on, and are removed the next time this site reads or adds to them, or when your shopping session ends.', 'ad-efficiency' ),
		);
		if ( AEFF_Settings::get( 'lead_capture' ) ) {
			$days         = (int) AEFF_Settings::get( 'lead_retention_days' );
			$paragraphs[] = sprintf(
				/* translators: %d: number of days lead records are kept. */
				__( 'When you send one of our contact forms, this site keeps a lead record so we can see which forms and adverts bring enquiries and customers: which form, when, the page it was on, and, only if you allowed advertising cookies, the Google Ads click identifier that Google stored in your browser when you came from one of our adverts. It also records whether you allowed Google to use your data for advertising (ad_user_data and ad_personalization) at that moment. The record contains nothing you typed into the form, and not your name, email address, phone number, IP address or browser details. The click identifier is pseudonymous personal data: it does not name you, but it belongs to your click on our advert. We may mark a lead as a customer and, with its click identifier, report that conversion to Google Ads, so Google can measure our adverts. Lead records, with their click identifier, are deleted after %d days. If you ask us to erase your data, we remove the click identifier from the lead records we can match to your form entries.', 'ad-efficiency' ),
				$days
			);
			$paragraphs[] = __( 'The form also pushes a generate_lead event (the form and a random lead number, never what you typed) to Tag Manager, which passes it to the tags the site owner configured, subject to your consent choices. To do this, the page sends this site a random one-time number with the form; if the form sends you to another page, that number travels in the part of the address after the # sign, which your browser does not send to any server.', 'ad-efficiency' );
		}
		$content = '';
		foreach ( $paragraphs as $paragraph ) {
			$content .= '<p class="privacy-policy-tutorial">' . esc_html( $paragraph ) . '</p>';
		}
		wp_add_privacy_policy_content( __( 'Ad-Efficiency', 'ad-efficiency' ), wp_kses_post( $content ) );
	}

	/**
	 * Register sections and fields.
	 */
	public function register_fields() {
		$page = self::PAGE;

		add_settings_section( 'aeff_gtm', __( 'Google Tag Manager', 'ad-efficiency' ), array( $this, 'section_gtm' ), $page );
		add_settings_field(
			'aeff_container_id',
			__( 'Container ID', 'ad-efficiency' ),
			array( $this, 'field_container_id' ),
			$page,
			'aeff_gtm',
			array( 'label_for' => 'aeff_container_id' )
		);
		add_settings_field( 'aeff_skip_roles', __( 'Do not track', 'ad-efficiency' ), array( $this, 'field_skip_roles' ), $page, 'aeff_gtm' );

		add_settings_section( 'aeff_consent', __( 'Consent mode', 'ad-efficiency' ), array( $this, 'section_consent' ), $page );
		add_settings_field( 'aeff_consent_mode', __( 'Consent defaults', 'ad-efficiency' ), array( $this, 'field_consent_mode' ), $page, 'aeff_consent' );
		add_settings_field(
			'aeff_wait_for_update',
			__( 'Wait for the banner', 'ad-efficiency' ),
			array( $this, 'field_wait_for_update' ),
			$page,
			'aeff_consent',
			array( 'label_for' => 'aeff_wait_for_update' )
		);
		add_settings_field( 'aeff_consent_options', __( 'Options', 'ad-efficiency' ), array( $this, 'field_consent_options' ), $page, 'aeff_consent' );

		add_settings_section( 'aeff_wc', __( 'WooCommerce events', 'ad-efficiency' ), array( $this, 'section_wc' ), $page );
		add_settings_field( 'aeff_wc_events', __( 'Ecommerce events', 'ad-efficiency' ), array( $this, 'field_wc_events' ), $page, 'aeff_wc' );
		add_settings_field( 'aeff_item_id', __( 'Item ID', 'ad-efficiency' ), array( $this, 'field_item_id' ), $page, 'aeff_wc' );
		add_settings_field( 'aeff_coupon_codes', __( 'Coupon codes', 'ad-efficiency' ), array( $this, 'field_coupon_codes' ), $page, 'aeff_wc' );

		add_settings_section( 'aeff_leads', __( 'Leads', 'ad-efficiency' ), array( $this, 'section_leads' ), $page );
		add_settings_field( 'aeff_lead_capture', __( 'Lead capture', 'ad-efficiency' ), array( $this, 'field_lead_capture' ), $page, 'aeff_leads' );
		add_settings_field(
			'aeff_lead_retention_days',
			__( 'Keep leads for', 'ad-efficiency' ),
			array( $this, 'field_lead_retention_days' ),
			$page,
			'aeff_leads',
			array( 'label_for' => 'aeff_lead_retention_days' )
		);
		add_settings_field( 'aeff_lead_conversion_statuses', __( 'Conversions', 'ad-efficiency' ), array( $this, 'field_lead_conversion_statuses' ), $page, 'aeff_leads' );

		add_settings_section( 'aeff_content', __( 'Product content', 'ad-efficiency' ), array( $this, 'section_content' ), $page );
		add_settings_field( 'aeff_product_content', __( 'Product content', 'ad-efficiency' ), array( $this, 'field_product_content' ), $page, 'aeff_content' );
		add_settings_section( 'aeff_pages', __( 'Pages', 'ad-efficiency' ), array( $this, 'section_pages' ), $page );
		add_settings_field( 'aeff_pages', __( 'Pages', 'ad-efficiency' ), array( $this, 'field_pages' ), $page, 'aeff_pages' );
		add_settings_section( 'aeff_page_tests', __( 'Page tests', 'ad-efficiency' ), array( $this, 'section_page_tests' ), $page );
		add_settings_field( 'aeff_page_tests', __( 'Page tests', 'ad-efficiency' ), array( $this, 'field_page_tests' ), $page, 'aeff_page_tests' );
		add_settings_field(
			'aeff_lead_currency',
			__( 'Lead currency', 'ad-efficiency' ),
			array( $this, 'field_lead_currency' ),
			$page,
			'aeff_leads',
			array( 'label_for' => 'aeff_lead_currency' )
		);
	}

	/**
	 * Leads section intro.
	 */
	public function section_leads() {
		echo '<p>' . esc_html__( 'Records each successful submission of a Contact Form 7, WPForms, Gravity Forms or Elementor Pro form as a lead, and pushes generate_lead to the dataLayer. A lead holds which form, when, the page, the Google Ads click identifier when Google stored one (only with the visitor\'s advertising consent) and the visitor\'s consent at that moment. It never holds what visitors typed, their name, email address, phone number, IP address or browser details. You set each lead\'s status and value on the Ad-Efficiency leads screen.', 'ad-efficiency' ) . '</p>';
		$detected = AEFF_Lead_Capture::forms_detected();
		$labels   = AEFF_Leads_Table::source_labels();
		$names    = array();
		foreach ( $detected as $source ) {
			$names[] = $labels[ $source ];
		}
		echo '<p class="description">' . esc_html(
			$names
				/* translators: %s: list of form plugins. */
				? sprintf( __( 'Form plugins found: %s.', 'ad-efficiency' ), implode( ', ', $names ) )
				: __( 'No supported form plugin is active.', 'ad-efficiency' )
		) . '</p>';
	}

	/**
	 * Product content section intro.
	 */
	public function section_content() {
		echo '<p>' . esc_html__( 'Lets Ad-Efficiency change the content of your WooCommerce products: the title, the description, the short description, the pictures\' alternative text, the order of the pictures, the main picture (among the product\'s own) and the search title and description of Yoast SEO or Rank Math. Only after you approve each change in Ad-Efficiency, and every change can be undone there. Never the price, the stock, the status, the SKU, categories, variations, orders, customers or settings.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Product content on/off.
	 */
	public function field_product_content() {
		printf(
			'<label><input type="checkbox" id="aeff_product_content" name="%1$s[product_content]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'product_content' ), true, false ),
			esc_html__( 'Allow Ad-Efficiency to edit product content you approve', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Off until you turn it on. Turning it off stops every change at once; what was changed stays as it is.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Pages section intro.
	 */
	public function section_pages() {
		echo '<p>' . esc_html__( 'Lets Ad-Efficiency make pages for your offers and adverts from its own blocks (offer, benefits, questions, shipping and returns, reviews and product), change those pages, publish them or put them back to draft. A new page is always a draft; publishing is a separate change you approve. Only after you approve each change in Ad-Efficiency, and every change can be undone there (undoing a new page moves it to the trash). Pages you or another tool made are never changed. Reviews are only your shop\'s own approved reviews, and prices are always read live from WooCommerce.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Pages on/off.
	 */
	public function field_pages() {
		printf(
			'<label><input type="checkbox" id="aeff_pages" name="%1$s[pages]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'pages' ), true, false ),
			esc_html__( 'Allow Ad-Efficiency to make and change pages you approve', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Off until you turn it on. Turning it off stops every change at once; pages already made stay as they are.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Page tests section intro.
	 */
	public function section_page_tests() {
		echo '<p>' . esc_html__( 'Lets Ad-Efficiency run A/B tests of a product page\'s title, short description or a small badge: half the visitors of that product\'s page see the page as it is, half see the version you approved in Ad-Efficiency, and the plugin counts visitors, adds to cart and orders of each. A test starts only after you approve it in Ad-Efficiency, and stopping it there, or turning this off, shows every visitor the page as it is at once. Only how the page shows the product changes: the product itself, its name in the cart and orders, and your feeds stay as they are.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Page tests on/off.
	 */
	public function field_page_tests() {
		printf(
			'<label><input type="checkbox" id="aeff_page_tests" name="%1$s[page_tests]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'page_tests' ), true, false ),
			esc_html__( 'Allow Ad-Efficiency to run the page tests you approve', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Off until you turn it on. On the page of a product under test, visitors get a first-party cookie (aeff_pt, a random number, kept 90 days) so they always see the same version, and aeff_pt_seen, the tests they were counted in. With the WP Consent API, only visitors who allow statistics are tested. List these cookies in your cookie banner.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Lead capture on/off.
	 */
	public function field_lead_capture() {
		printf(
			'<label><input type="checkbox" id="aeff_lead_capture" name="%1$s[lead_capture]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'lead_capture' ), true, false ),
			esc_html__( 'Record form submissions as leads and push generate_lead', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Off until you turn it on. Add the suggested text from Settings, Privacy, Policy guide to your privacy policy first.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Retention in days.
	 */
	public function field_lead_retention_days() {
		printf(
			'<input type="number" id="aeff_lead_retention_days" name="%1$s[lead_retention_days]" value="%2$s" min="%3$s" max="%4$s" step="1" class="small-text" /> %5$s',
			esc_attr( AEFF_Settings::OPTION ),
			esc_attr( (string) (int) AEFF_Settings::get( 'lead_retention_days' ) ),
			esc_attr( (string) AEFF_Settings::MIN_RETENTION ),
			esc_attr( (string) AEFF_Settings::MAX_RETENTION ),
			esc_html__( 'days', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Leads older than this are deleted every day. From 90 to 1,095 days; 540 by default.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Which statuses count as a conversion.
	 */
	public function field_lead_conversion_statuses() {
		$current = in_array( 'qualified', (array) AEFF_Settings::get( 'lead_conversion_statuses' ), true ) ? 'qualified_customer' : 'customer';
		$choices = array(
			'customer'           => __( 'Customer', 'ad-efficiency' ),
			'qualified_customer' => __( 'Qualified and Customer', 'ad-efficiency' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Conversions', 'ad-efficiency' ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[lead_conversion_statuses]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( AEFF_Settings::OPTION ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'The lead statuses Ad-Efficiency may propose to send to Google Ads as conversions.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Lead currency.
	 */
	public function field_lead_currency() {
		printf(
			'<input type="text" id="aeff_lead_currency" name="%1$s[lead_currency]" value="%2$s" class="small-text" maxlength="3" placeholder="%3$s" />',
			esc_attr( AEFF_Settings::OPTION ),
			esc_attr( (string) AEFF_Settings::get( 'lead_currency' ) ),
			esc_attr( AEFF_Leads::currency() )
		);
		echo '<p class="description">' . esc_html__( 'Three letter code, such as GBP or EUR. Empty: the WooCommerce currency, or USD without WooCommerce.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Render the settings page.
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( AEFF_Settings::GROUP );
				do_settings_sections( self::PAGE );
				submit_button();
				?>
			</form>
			<?php $this->render_connect(); ?>
		</div>
		<?php
	}

	/**
	 * The Connect section.
	 */
	private function render_connect() {
		?>
		<hr />
		<h2><?php esc_html_e( 'Connect this store to Ad-Efficiency', 'ad-efficiency' ); ?></h2>
		<?php if ( self::woocommerce_active() ) : ?>
			<p><?php esc_html_e( 'Ad-Efficiency can read this store\'s sales, stock and products to report gross profit next to your ad spend and to build product feeds. The button opens Ad-Efficiency in a new tab with this store\'s address filled in. WooCommerce then asks you, on this site, to approve read-only access. This plugin sends nothing to Ad-Efficiency itself.', 'ad-efficiency' ); ?></p>
			<p>
				<a class="button button-secondary" href="<?php echo esc_url( self::connect_url() ); ?>" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Connect this store to Ad-Efficiency', 'ad-efficiency' ); ?>
					<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'ad-efficiency' ); ?></span>
				</a>
			</p>
		<?php else : ?>
			<p><?php esc_html_e( 'Connecting a store needs WooCommerce. Activate WooCommerce to see the Connect button.', 'ad-efficiency' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * GTM section intro.
	 */
	public function section_gtm() {
		echo '<p>' . esc_html__( 'The container loads on every front-end page, as high in the head as WordPress allows, with its noscript iframe right after the opening body tag. Leave the ID empty to turn off everything this plugin prints.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Container ID field.
	 */
	public function field_container_id() {
		printf(
			'<input type="text" id="aeff_container_id" name="%1$s[container_id]" value="%2$s" class="regular-text code" placeholder="GTM-XXXXXXX" autocomplete="off" spellcheck="false" />',
			esc_attr( AEFF_Settings::OPTION ),
			esc_attr( (string) AEFF_Settings::get( 'container_id' ) )
		);
		echo '<p class="description">' . esc_html__( 'Find it at the top of your Tag Manager workspace. It starts with GTM-.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Consent section intro.
	 */
	public function section_consent() {
		echo '<p>' . esc_html__( 'Google consent mode tells Google tags what they may do before the visitor chooses in your cookie banner. These are only the defaults: your banner must update consent when the visitor chooses. This plugin does not show a cookie banner.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Consent mode radios.
	 */
	public function field_consent_mode() {
		$current = (string) AEFF_Settings::get( 'consent_mode' );
		$choices = array(
			AEFF_Settings::CONSENT_REGIONAL => __( 'Denied in the EEA, the UK and Switzerland, granted elsewhere', 'ad-efficiency' ),
			AEFF_Settings::CONSENT_DENIED   => __( 'Denied everywhere', 'ad-efficiency' ),
			AEFF_Settings::CONSENT_OFF      => __( 'Off: my cookie banner sets the defaults', 'ad-efficiency' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Consent defaults', 'ad-efficiency' ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[consent_mode]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( AEFF_Settings::OPTION ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'Covers ad_storage, ad_user_data, ad_personalization and analytics_storage. Choose Off when your banner (or its Tag Manager template) already sets consent defaults, so they are not set twice.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Wait for update field.
	 */
	public function field_wait_for_update() {
		printf(
			'<input type="number" id="aeff_wait_for_update" name="%1$s[wait_for_update]" value="%2$s" min="0" max="%3$s" step="50" class="small-text" /> %4$s',
			esc_attr( AEFF_Settings::OPTION ),
			esc_attr( (string) (int) AEFF_Settings::get( 'wait_for_update' ) ),
			esc_attr( (string) AEFF_Settings::MAX_WAIT ),
			esc_html__( 'milliseconds', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'How long Google tags wait for your banner to update consent before they use the defaults (wait_for_update). 0 leaves it out.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Redaction and passthrough checkboxes.
	 */
	public function field_consent_options() {
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Options', 'ad-efficiency' ) . '</legend>';
		printf(
			'<label><input type="checkbox" name="%1$s[ads_data_redaction]" value="1" %2$s /> %3$s</label><br />',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'ads_data_redaction' ), true, false ),
			esc_html__( 'Redact ad click identifiers while ad_storage is denied (ads_data_redaction)', 'ad-efficiency' )
		);
		printf(
			'<label><input type="checkbox" name="%1$s[url_passthrough]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'url_passthrough' ), true, false ),
			esc_html__( 'Pass ad click information through page links while consent is denied (url_passthrough)', 'ad-efficiency' )
		);
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'Printed only when this plugin sets the consent defaults (not with Off).', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * WooCommerce section intro.
	 */
	public function section_wc() {
		if ( self::woocommerce_active() ) {
			echo '<p>' . esc_html__( 'GA4 ecommerce events pushed to the dataLayer: view_item_list, select_item, view_item, add_to_cart, remove_from_cart, view_cart, begin_checkout and purchase. They carry product details, prices and quantities; begin_checkout and purchase also carry coupon codes (see below), and purchase carries the order number, tax and shipping. They do not carry the customer\'s name, email address, phone number or postal address. For visitors with items in their cart, the page script makes one small request per page view to this site to fetch waiting cart events, and the order received page makes one before it pushes purchase, so that each order is sent once. The plugin stores nothing in the visitor\'s browser: no cookies, no local or session storage.', 'ad-efficiency' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'WooCommerce is not active. These settings take effect once it is.', 'ad-efficiency' ) . '</p>';
		}
	}

	/**
	 * Events on/off.
	 */
	public function field_wc_events() {
		printf(
			'<label><input type="checkbox" name="%1$s[wc_events]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'wc_events' ), true, false ),
			esc_html__( 'Push WooCommerce ecommerce events to the dataLayer', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'purchase is sent once per order on the order received page, for every order status except failed, cancelled, trashed and draft orders. That includes orders still pending payment: many payment gateways that take the payment on their own site show that page before the payment is confirmed.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Coupon codes on/off.
	 */
	public function field_coupon_codes() {
		printf(
			'<label><input type="checkbox" name="%1$s[coupon_codes]" value="1" %2$s /> %3$s</label>',
			esc_attr( AEFF_Settings::OPTION ),
			checked( (bool) AEFF_Settings::get( 'coupon_codes' ), true, false ),
			esc_html__( 'Send coupon codes with begin_checkout and purchase', 'ad-efficiency' )
		);
		echo '<p class="description">' . esc_html__( 'Left out by default: coupons restricted to particular customer email addresses, coupons that are not one of WooCommerce\'s own discount types (for example store credit or gift cards from other plugins) and codes that are not a published coupon. Your developer can change that with the aeff_coupon_codes filter. Codes containing @ are always removed, after the filter. Switch this off if your coupon codes could still identify a customer, for example referral codes named after a person.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Item ID choice.
	 */
	public function field_item_id() {
		$current = (string) AEFF_Settings::get( 'item_id' );
		$choices = array(
			'sku' => __( 'SKU (the WooCommerce ID when a product or variation has no SKU of its own)', 'ad-efficiency' ),
			'id'  => __( 'Product ID', 'ad-efficiency' ),
			'gla' => __( 'Google for WooCommerce IDs (gla_ and the product or variation ID)', 'ad-efficiency' ),
		);
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Item ID', 'ad-efficiency' ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			printf(
				'<label><input type="radio" name="%1$s[item_id]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( AEFF_Settings::OPTION ),
				esc_attr( $value ),
				checked( $current, $value, false ),
				esc_html( $label )
			);
		}
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'SKU: the product\'s own SKU. A variation uses its own SKU, never its parent\'s. A product or variation without a SKU of its own uses its WooCommerce ID. Spaces around a SKU are removed and each run of spaces inside it becomes one space. For SKUs up to 100 characters (GA4\'s limit for an ID) this matches the product feed Ad-Efficiency makes from your store. Product ID: always the WooCommerce ID of the product or variation. Google for WooCommerce IDs: gla_ followed by that ID (gla_23 for product 23), as the Google for WooCommerce extension names the products it sends to Merchant Center; choose it when that extension makes your Merchant Center feed. Use the same IDs as your Merchant Center feed, so remarketing and conversion data match it.', 'ad-efficiency' ) . '</p>';
	}

	/**
	 * Roles to skip.
	 */
	public function field_skip_roles() {
		$selected = (array) AEFF_Settings::get( 'skip_roles' );
		echo '<fieldset><legend class="screen-reader-text">' . esc_html__( 'Do not track', 'ad-efficiency' ) . '</legend>';
		foreach ( wp_roles()->get_names() as $role => $name ) {
			printf(
				'<label><input type="checkbox" name="%1$s[skip_roles][]" value="%2$s" %3$s /> %4$s</label><br />',
				esc_attr( AEFF_Settings::OPTION ),
				esc_attr( $role ),
				checked( in_array( $role, $selected, true ), true, false ),
				esc_html( translate_user_role( $name ) )
			);
		}
		echo '</fieldset>';
		echo '<p class="description">' . esc_html__( 'Logged-in users with a selected role get neither the container nor the events, for example shop staff testing orders.', 'ad-efficiency' ) . '</p>';
	}
}
