<?php
/**
 * In-plugin documentation / help page.
 *
 * Ships a complete, self-contained setup and usage guide inside the admin so
 * site owners never have to leave WordPress or hunt for an external docs site.
 *
 * @package    AuctionVibe
 * @subpackage AuctionVibe/admin
 */

namespace Auctvibe\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AUCTVIBE_Admin_Docs {


	/**
	 * Register the Documentation submenu.
	 */
	public function add_plugin_admin_menu() {
		add_submenu_page(
			'auctionvibe-for-woocommerce',
			__( 'AuctionVibe Documentation', 'auctionvibe-for-woocommerce' ),
			__( 'Documentation', 'auctionvibe-for-woocommerce' ),
			'manage_woocommerce',
			'auctvibe-docs',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render a single documentation section wrapped in a styled card.
	 *
	 * @param string $title     Section heading (already translated).
	 * @param string $body_html Section body HTML (callers pass pre-escaped, translated content).
	 */
	private function card( $title, $body_html ) {
		echo '<div class="auctvibe-doc-card" style="background:#fff;border:1px solid #dcdcde;border-radius:8px;padding:20px 24px;margin:0 0 20px;max-width:920px;">';
		echo '<h2 style="margin-top:0;">' . esc_html( $title ) . '</h2>';
		// Body is built from translated literals with basic markup; wp_kses_post
		// both satisfies output-escaping requirements and keeps it safe.
		echo '<div class="auctvibe-doc-body">' . wp_kses_post( $body_html ) . '</div>';
		echo '</div>';
	}

	/**
	 * Render the documentation page.
	 */
	public function render_page() {
		echo '<div class="wrap">';
		echo '<h1>' . esc_html__( 'AuctionVibe — Documentation & Setup Guide', 'auctionvibe-for-woocommerce' ) . '</h1>';
		echo '<p style="max-width:920px;font-size:14px;">' . esc_html__( 'Everything you need to run auctions on your store. This guide lives inside your dashboard, so you can always find it under the AuctionVibe menu without visiting an external site.', 'auctionvibe-for-woocommerce' ) . '</p>';

		// Quick start.
		$this->card(
			__( '1. Quick Start (5 minutes)', 'auctionvibe-for-woocommerce' ),
			'<ol style="line-height:1.9;">'
			. '<li>' . esc_html__( 'Make sure WooCommerce is installed and active.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '<li>' . wp_kses_post( __( 'Go to <strong>Products &rarr; Add New</strong>.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'In the <strong>Product data</strong> dropdown, choose <strong>Auction</strong>.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'Open the <strong>Auction Settings</strong> tab and set a Start Price, Bid Increment, and End Date &amp; Time.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'Add a product image and description, then click <strong>Publish</strong>.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( 'Visit the product page — the live bidding box with a countdown is now shown to shoppers.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ol>'
			. '<p>' . wp_kses_post( __( 'Want sample data first? Open the <strong>AuctionVibe</strong> dashboard and click <strong>Import 5 Sample Auctions</strong>.', 'auctionvibe-for-woocommerce' ) ) . '</p>'
		);

		// Auction fields.
		$this->card(
			__( '2. Auction Fields Explained', 'auctionvibe-for-woocommerce' ),
			'<ul style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<strong>Start Price</strong> — the opening bid. The first bid must be at least this amount.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Bid Increment</strong> — the minimum amount each new bid must add on top of the current highest bid.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>End Date &amp; Time</strong> — when the auction closes. Uses your site timezone (Settings &rarr; General).', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ul>'
			. '<p>' . esc_html__( 'You can set store-wide defaults for these under Settings so every new auction starts pre-filled.', 'auctionvibe-for-woocommerce' ) . '</p>'
		);

		// Settings.
		$this->card(
			__( '3. Settings Overview', 'auctionvibe-for-woocommerce' ),
			'<ul style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<strong>Auction Defaults</strong> — default start price, bid increment, and duration for new auctions.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Bidding Rules</strong> — enable the bid-confirmation popup and choose whether administrators may bid.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Display &amp; Performance</strong> — turn live (no-refresh) bidding on/off, choose the countdown format, show or hide the “Auction” badge, the product-page countdown, the listing-page countdown, and the bid history tab.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>String Customization</strong> — change the “Bid Now” and “Auction Ended” labels to match your brand or language.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Colors</strong> — set primary, accent, success, and danger colors; the auction UI inherits them.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ul>'
		);

		// Closing / cron — reliability.
		$this->card(
			__( '4. Reliable Auction Closing (Important)', 'auctionvibe-for-woocommerce' ),
			'<p>' . esc_html__( 'Auctions close automatically. AuctionVibe checks for ended auctions in three ways so they close on time even on budget hosting:', 'auctionvibe-for-woocommerce' ) . '</p>'
			. '<ol style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<strong>WordPress cron</strong> runs an hourly sweep automatically — no setup needed.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>On-request check</strong> — when anyone views an ended auction, it is finalized immediately.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Optional server cron</strong> — for minute-accurate closing on busy stores, add a real cron job to call your site regularly.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ol>'
			. '<p>' . esc_html__( 'For most stores the default is enough. If auctions must close to the exact minute, ask your host to add a cron job that requests your site every few minutes.', 'auctionvibe-for-woocommerce' ) . '</p>'
		);

		// Winner flow.
		$this->card(
			__( '5. What Happens When an Auction Ends', 'auctionvibe-for-woocommerce' ),
			'<ul style="line-height:1.9;">'
			. '<li>' . esc_html__( 'The highest bidder wins. If there are no bids, the auction simply closes.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '<li>' . wp_kses_post( __( 'The winner sees a <strong>“You Won! Pay Now”</strong> button on the product page and checks out at their winning price through normal WooCommerce checkout.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . esc_html__( 'Outbid and winner notification emails are sent automatically through WooCommerce email — so any SMTP plugin you use handles delivery.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '</ul>'
		);

		// Managing auctions.
		$this->card(
			__( '6. Managing Live Auctions', 'auctionvibe-for-woocommerce' ),
			'<p>' . esc_html__( 'On any auction product you can:', 'auctionvibe-for-woocommerce' ) . '</p>'
			. '<ul style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<strong>End Auction Now</strong> — close a running auction immediately and award the current high bidder.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Relist Auction</strong> — reopen a finished auction for a new number of hours, optionally clearing old bids.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Bid History &amp; Cancel Bid</strong> — review every bid in the product editor and remove an invalid one; the highest bid recalculates automatically.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ul>'
		);

		// Shortcode.
		$this->card(
			__( '7. Show Auctions on Any Page (Shortcode)', 'auctionvibe-for-woocommerce' ),
			'<p>' . wp_kses_post( __( 'Add a grid of auctions to any page or post with the <code>[auctvibe_auctions]</code> shortcode. It uses your theme&#8217;s product-card style and is fully responsive.', 'auctionvibe-for-woocommerce' ) ) . '</p>'
			. '<p><strong>' . esc_html__( 'Examples:', 'auctionvibe-for-woocommerce' ) . '</strong></p>'
			. '<ul style="line-height:1.9;">'
			. '<li><code>[auctvibe_auctions]</code> — ' . esc_html__( 'up to 12 active auctions in a 3-column grid.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '<li><code>[auctvibe_auctions columns="4" limit="8" orderby="ending" order="ASC"]</code> — ' . esc_html__( '8 auctions ending soonest first, in 4 columns.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '<li><code>[auctvibe_auctions status="ended"]</code> — ' . esc_html__( 'recently finished auctions.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '<li><code>[auctvibe_auctions category="collectibles"]</code> — ' . esc_html__( 'only auctions in a product category.', 'auctionvibe-for-woocommerce' ) . '</li>'
			. '</ul>'
			. '<p><strong>' . esc_html__( 'Attributes:', 'auctionvibe-for-woocommerce' ) . '</strong></p>'
			. '<ul style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<code>limit</code> — how many to show (1&#8211;60, default 12).', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>columns</code> — grid columns (1&#8211;6, default 3).', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>status</code> — <code>active</code> (default), <code>ended</code>, or <code>all</code>.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>orderby</code> — <code>date</code> (default), <code>title</code>, <code>ending</code> (end time), or <code>rand</code>.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>order</code> — <code>ASC</code> or <code>DESC</code> (default).', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>category</code> — product category slug(s), comma-separated.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<code>ids</code> — specific product IDs, comma-separated.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ul>'
		);

		// Compatibility & troubleshooting.
		$this->card(
			__( '8. Compatibility & Troubleshooting', 'auctionvibe-for-woocommerce' ),
			'<ul style="line-height:1.9;">'
			. '<li>' . wp_kses_post( __( '<strong>Caching plugins</strong> — live auction pages are automatically excluded from page cache so bids and the countdown stay current. No manual cache rules needed for WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache, or LiteSpeed.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Emails not arriving?</strong> Install a free SMTP plugin such as WP Mail SMTP or FluentSMTP. AuctionVibe uses WooCommerce email, so configuring SMTP fixes delivery for outbid and winner emails.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Themes</strong> — the bidding box uses standard WooCommerce hooks and inherits your theme colors, so it works with classic and block themes.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>Bid button missing?</strong> Confirm the product type is set to “Auction” and the End Date is in the future.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '<li>' . wp_kses_post( __( '<strong>“Security check failed” when bidding?</strong> Clear your cache once after installing; live auction pages are excluded going forward.', 'auctionvibe-for-woocommerce' ) ) . '</li>'
			. '</ul>'
		);

		// FAQ.
		$this->card(
			__( '9. Frequently Asked Questions', 'auctionvibe-for-woocommerce' ),
			'<p><strong>' . esc_html__( 'Does it work without WooCommerce?', 'auctionvibe-for-woocommerce' ) . '</strong><br>' . esc_html__( 'No. WooCommerce is required for products, cart, and checkout.', 'auctionvibe-for-woocommerce' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Can guests bid?', 'auctionvibe-for-woocommerce' ) . '</strong><br>' . esc_html__( 'No. Bidders must be logged in, which keeps bids accountable and enables winner checkout.', 'auctionvibe-for-woocommerce' ) . '</p>'
			. '<p><strong>' . esc_html__( 'Is my data removed on uninstall?', 'auctionvibe-for-woocommerce' ) . '</strong><br>' . esc_html__( 'Yes. Deleting the plugin removes its bids table, settings, and auction metadata.', 'auctionvibe-for-woocommerce' ) . '</p>'
		);

		echo '</div>';
	}
}
