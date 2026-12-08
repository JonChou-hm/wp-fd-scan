<?php
/**
 * Read-only Documentation tab content for plugin settings.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Admin_Documentation
 */
class Kinedio_Admin_Documentation {

	/**
	 * Allowed HTML for documentation paragraphs and list items.
	 *
	 * @return array<string,array<string,bool>>
	 */
	private static function kses_doc() {
		return array(
			'a'      => array(
				'href' => array(),
			),
			'strong' => array(),
		);
	}

	/**
	 * Settings screen tab link.
	 *
	 * @param string $tab Tab slug.
	 * @return string
	 */
	private static function tab_link( $tab ) {
		$labels = array(
			'general'       => __( 'AI Configuration', 'kinedio-personal-shopper' ),
			'search'        => __( 'Search & Catalog', 'kinedio-personal-shopper' ),
			'appearance'    => __( 'Appearance', 'kinedio-personal-shopper' ),
			'usage'         => __( 'Usage', 'kinedio-personal-shopper' ),
			'diagnostics'   => __( 'Diagnostics', 'kinedio-personal-shopper' ),
			'documentation' => __( 'Documentation', 'kinedio-personal-shopper' ),
		);
		$slug   = sanitize_key( $tab );
		$label  = isset( $labels[ $slug ] ) ? $labels[ $slug ] : $slug;
		$url    = add_query_arg(
			array(
				'page' => 'kinedio-personal-shopper',
				'tab'  => $slug,
			),
			admin_url( 'admin.php' )
		);
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Print a paragraph with allowed inline markup.
	 *
	 * @param string $html Translated HTML (strong tags allowed).
	 * @return void
	 */
	private static function echo_paragraph( $html ) {
		echo '<p>' . wp_kses( $html, self::kses_doc() ) . '</p>';
	}

	/**
	 * Print a list item with allowed inline markup.
	 *
	 * @param string $html Translated HTML (strong tags allowed).
	 * @return void
	 */
	private static function echo_list_item( $html ) {
		echo '<li>' . wp_kses( $html, self::kses_doc() ) . '</li>';
	}

	/**
	 * Print a paragraph with one settings-tab link placeholder.
	 *
	 * @param string $text sprintf pattern with one %s for the link.
	 * @param string $tab  Tab slug.
	 * @return void
	 */
	private static function paragraph_with_tab_link( $text, $tab ) {
		echo '<p>';
		printf(
			wp_kses( $text, self::kses_doc() ),
			wp_kses( self::tab_link( $tab ), self::kses_doc() )
		);
		echo '</p>';
	}

	/**
	 * Render the Documentation tab.
	 *
	 * @return void
	 */
	public static function render() {
		$wrap_class = 'kinedio-admin-documentation';
		echo '<div class="' . esc_attr( $wrap_class ) . '" style="max-width:100%;line-height:1.55;">';

		self::render_about_section();
		self::render_chat_modes_section();
		self::render_appearance_section();
		self::render_capabilities_section();
		self::render_catalog_section();
		self::render_cross_sell_section();
		self::render_support_section();
		self::render_operational_tips_section();

		echo '</div>';
	}

	/**
	 * Render the "About this plugin" section (what the assistant is and how it is powered).
	 *
	 * @return void
	 */
	private static function render_about_section() {
		echo '<h2 style="margin-top:0;">' . esc_html__( 'About this plugin', 'kinedio-personal-shopper' ) . '</h2>';
		self::echo_paragraph(
			__( '<strong>Kinedio Personal Shopper for WooCommerce</strong> adds a conversational assistant to your WooCommerce store. Visitors can ask for advice, search products, view product cards in the chat and — when your store sells online — add items to the cart.', 'kinedio-personal-shopper' )
		);
		self::echo_paragraph(
			__( 'The assistant is powered by <strong>Anthropic Claude</strong>. Each customer message is processed on your WordPress site: the model decides which actions to take (search the catalog, read a product, manage the cart, and so on) and the plugin runs them in a controlled way. <strong>It does not invent prices or stock levels</strong> — it relies on real catalog data.', 'kinedio-personal-shopper' )
		);
		self::paragraph_with_tab_link(
			/* translators: %s: link to the AI Configuration settings tab */
			__( 'In the %s tab you can configure the assistant by choosing a performance tier (which Claude model is used) and the assistant voice — register, reply length, advice style, and emoji use — so replies match your store tone.', 'kinedio-personal-shopper' ),
			'general'
		);
	}

	/**
	 * Render the "Two chat modes" section (inline block/shortcode vs floating widget).
	 *
	 * @return void
	 */
	private static function render_chat_modes_section() {
		echo '<h2>' . esc_html__( 'Two chat modes', 'kinedio-personal-shopper' ) . '</h2>';

		echo '<h3 style="margin-bottom:0.35em;">' . esc_html__( 'Inline chat', 'kinedio-personal-shopper' ) . '</h3>';
		self::echo_paragraph(
			__( 'The <strong>inline</strong> chat is embedded in page content like any other block. You can insert it in two ways:', 'kinedio-personal-shopper' )
		);
		echo '<ol style="margin-top:0;">';
		self::echo_list_item(
			__( '<strong>Gutenberg block</strong> — in the editor, search for “Kinedio Chat” and add it to the page.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Shortcode</strong> — add [kinedio_chat] to a page or post.', 'kinedio-personal-shopper' )
		);
		echo '</ol>';
		self::echo_paragraph(
			__( 'Inline chat can be expanded to full screen with the dedicated button (especially handy on mobile, but available on desktop too).', 'kinedio-personal-shopper' )
		);
		echo '<p><strong>' . esc_html__( 'Text customization', 'kinedio-personal-shopper' ) . '</strong></p>';
		self::echo_paragraph(
			__( 'Set the title, welcome message, input placeholder, and submit button label either via <strong>shortcode attributes</strong> or in the <strong>block sidebar</strong>.', 'kinedio-personal-shopper' )
		);
		self::paragraph_with_tab_link(
			/* translators: %s: link to the Usage settings tab */
			__( 'Examples and details are in the %s tab.', 'kinedio-personal-shopper' ),
			'usage'
		);

		echo '<h3 style="margin-bottom:0.35em;">' . esc_html__( 'Floating chat', 'kinedio-personal-shopper' ) . '</h3>';
		self::echo_paragraph(
			__( 'The <strong>floating</strong> chat is a fixed button in the bottom-right corner that opens a panel over the page. <strong>No shortcode is required</strong> — enable it in the plugin settings.', 'kinedio-personal-shopper' )
		);
		self::paragraph_with_tab_link(
			/* translators: %s: link to the Usage settings tab */
			__( 'Full setup is in the %s tab under Floating chat. On smartphones the floating panel opens full screen.', 'kinedio-personal-shopper' ),
			'usage'
		);
	}

	/**
	 * Render the "Appearance" section (where chat styling is configured).
	 *
	 * @return void
	 */
	private static function render_appearance_section() {
		echo '<h2>' . esc_html__( 'Appearance', 'kinedio-personal-shopper' ) . '</h2>';
		self::paragraph_with_tab_link(
			/* translators: %s: link to the Appearance settings tab */
			__( 'Colors, type size, corner radius, and overall chat styling are configured in the %s tab.', 'kinedio-personal-shopper' ),
			'appearance'
		);
		self::echo_paragraph(
			__( 'These settings apply to <strong>both</strong> inline and floating chat: titles, links, message bubbles, buttons, success colors, and more.', 'kinedio-personal-shopper' )
		);
		self::echo_paragraph(
			__( 'Tip: keep strong contrast between text and backgrounds, especially on buttons and user messages.', 'kinedio-personal-shopper' )
		);
	}

	/**
	 * Render the "What the assistant can do" section (supported chat actions).
	 *
	 * @return void
	 */
	private static function render_capabilities_section() {
		echo '<h2>' . esc_html__( 'What the assistant can do', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<ul>';
		self::echo_list_item(
			__( 'Search the catalog (by name, category, tag, attributes, brand, and more).', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Suggest related, complementary, or higher-tier products.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Show product cards with image, price, and link.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Answer about features, variations (color, size, etc.), and prices.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Add to cart, change quantities, or clear the cart (unless catalog-only mode is enabled).', 'kinedio-personal-shopper' )
		);
		echo '</ul>';
		self::echo_paragraph(
			__( 'When the assistant recommends products, <strong>clickable cards</strong> appear below the message. For products <strong>without variations</strong> (simple products), the model may show an <strong>Add to cart</strong> button on the card when the reply includes that product and the context allows it — it is not guaranteed on every message.', 'kinedio-personal-shopper' )
		);
	}

	/**
	 * Render the "Your catalog is the foundation" section (catalog quality best practices).
	 *
	 * @return void
	 */
	private static function render_catalog_section() {
		echo '<h2>' . esc_html__( 'Your catalog is the foundation', 'kinedio-personal-shopper' ) . '</h2>';
		self::echo_paragraph(
			__( 'Reply quality depends mostly on <strong>how your WooCommerce catalog is organized</strong>. The assistant does not “know” your store by heart — each request consults titles, descriptions, categories, tags, attributes, variations, and prices.', 'kinedio-personal-shopper' )
		);
		echo '<p><strong>' . esc_html__( 'Good practices', 'kinedio-personal-shopper' ) . '</strong></p>';
		echo '<ul>';
		self::echo_list_item(
			__( '<strong>Clear, distinct product titles</strong> — avoid generic names repeated across different items.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Complete descriptions</strong> — short and long: materials, use cases, audience, compatibility. The model also searches free text.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Consistent categories and tags</strong> — they power queries like “trekking accessories” or “gift for him”.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Filled-in attributes</strong> (color, size, capacity, activity, etc.) — essential for variable products and precise filters.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Brand taxonomy</strong> — if you use one, assign it consistently.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Up-to-date images and prices</strong> — what shoppers see in chat matches the product page.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Catalog visibility</strong> — hidden or non-purchasable products are not shown in chat.', 'kinedio-personal-shopper' )
		);
		echo '</ul>';
		self::paragraph_with_tab_link(
			/* translators: %s: link to the Search & Catalog settings tab */
			__( 'In the %s tab you can choose <strong>which taxonomies</strong> the assistant may use to filter (categories, tags, attributes, brand, custom classifications). Hide internal ones (warehouse codes, supplier IDs, etc.) that should not appear in searches.', 'kinedio-personal-shopper' ),
			'search'
		);
	}

	/**
	 * Render the "Pairings and cross-sells" section (how to configure WooCommerce cross-sells).
	 *
	 * @return void
	 */
	private static function render_cross_sell_section() {
		echo '<h2>' . esc_html__( 'Pairings and cross-sells', 'kinedio-personal-shopper' ) . '</h2>';
		self::echo_paragraph(
			__( 'When a customer asks “what goes well with this product?”, the assistant mainly uses WooCommerce <strong>cross-sells</strong>.', 'kinedio-personal-shopper' )
		);
		echo '<p><strong>' . esc_html__( 'What cross-sells are', 'kinedio-personal-shopper' ) . '</strong></p>';
		self::echo_paragraph(
			__( '<strong>Cross-sells</strong> are <strong>complementary</strong> products to pair with the item the customer is viewing. For example, if they are looking at a sweatshirt, the model might suggest a pair of jeans as a matching item — provided those products were configured as cross-sells in WooCommerce.', 'kinedio-personal-shopper' )
		);
		echo '<p><strong>' . esc_html__( 'How to set them up', 'kinedio-personal-shopper' ) . '</strong></p>';
		echo '<ol>';
		self::echo_list_item(
			__( 'Go to <strong>Products → All products</strong> and open the source product (e.g. the sweatshirt).', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'In the product screen, open the <strong>Linked products</strong> section.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'In the <strong>Cross-sells</strong> field, search for and add matching products (jeans, t-shirts, etc.).', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Save the product.', 'kinedio-personal-shopper' )
		);
		echo '</ol>';
		self::echo_paragraph(
			__( 'If cross-sells are not configured, the assistant can still search the catalog (by tag, category, activity, etc.), but answers will be <strong>less precise and less curated</strong>. For reliable pairing advice, <strong>configure cross-sells on your main products</strong>.', 'kinedio-personal-shopper' )
		);
	}

	/**
	 * Render the "Questions the assistant cannot handle alone" section (support page setup).
	 *
	 * @return void
	 */
	private static function render_support_section() {
		echo '<h2>' . esc_html__( 'Questions the assistant cannot handle alone', 'kinedio-personal-shopper' ) . '</h2>';
		self::echo_paragraph(
			__( 'The AI is a <strong>catalog and cart assistant</strong>, not a full customer-service desk. It has no access to:', 'kinedio-personal-shopper' )
		);
		echo '<ul>';
		self::echo_list_item(
			__( 'Past orders or shipping status', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Invoices, returns, or warranties', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Customer accounts', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( 'Store policies that are not published on the site', 'kinedio-personal-shopper' )
		);
		echo '</ul>';
		self::echo_paragraph(
			__( 'For these requests it should <strong>direct shoppers to your support pages</strong>.', 'kinedio-personal-shopper' )
		);
		echo '<p><strong>' . esc_html__( 'What to configure', 'kinedio-personal-shopper' ) . '</strong></p>';
		self::paragraph_with_tab_link(
			/* translators: %s: link to the Search & Catalog settings tab */
			__( 'In the %s tab:', 'kinedio-personal-shopper' ),
			'search'
		);
		echo '<ul>';
		self::echo_list_item(
			__( '<strong>Contact page for assistance</strong> — pick a WordPress page with a contact form, email, or instructions. The assistant can link to it for post-sale help, returns, order issues, and similar requests.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>FAQ page</strong> — if you have a FAQ page, select it so the assistant can send shoppers there for general questions.', 'kinedio-personal-shopper' )
		);
		echo '</ul>';
		self::echo_paragraph(
			__( 'Without at least a contact page, the assistant can only invite shoppers to “contact the store” in generic terms.', 'kinedio-personal-shopper' )
		);
	}

	/**
	 * Render the "Operational tips" section (testing, welcome message, costs, privacy).
	 *
	 * @return void
	 */
	private static function render_operational_tips_section() {
		echo '<h2>' . esc_html__( 'Operational tips', 'kinedio-personal-shopper' ) . '</h2>';
		echo '<ol>';
		self::echo_list_item(
			__( '<strong>Test the chat as a customer</strong> — try real products, variations, pairings, and cart actions.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Start with a few well-curated products</strong>, then expand the catalog.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Write a helpful welcome message</strong> — explain what the assistant can do (search products, suggest pairings, help with the cart).', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Avoid inline and floating chat on the same page</strong> unless you need both — on pages with inline chat, floating is disabled automatically to prevent duplicates.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Keep the catalog up to date</strong> — stale prices, stock, or descriptions lead to wrong answers even with a strong AI.', 'kinedio-personal-shopper' )
		);
		self::echo_list_item(
			__( '<strong>Privacy</strong> — tell visitors in your privacy policy that chat messages are processed by Anthropic, and that optional microphone dictation uses the browser’s speech service (for example Google or Apple); avoid collecting sensitive data in chat.', 'kinedio-personal-shopper' )
		);
		echo '<li>';
		printf(
			wp_kses(
				/* translators: %s: link to the Diagnostics settings tab */
				__( '<strong>API costs</strong> — each message uses Anthropic credits; use the %s tab to monitor usage.', 'kinedio-personal-shopper' ),
				self::kses_doc()
			),
			wp_kses( self::tab_link( 'diagnostics' ), self::kses_doc() )
		);
		echo '</li>';
		echo '</ol>';
	}
}
