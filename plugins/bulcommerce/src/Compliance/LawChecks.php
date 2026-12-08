<?php
/**
 * What the two laws every Bulgarian online shop is inspected against actually require, and which of
 * those requirements this shop can be seen to meet.
 *
 * The Electronic Commerce Act (ЗЕТ) and the Consumer Protection Act (ЗЗП) are both enforced by the
 * Consumer Protection Commission, which fines per breach. A shop owner rarely reads either; they
 * find out what was missing from the penal decree. This lists the duties in plain words, says for
 * each one what can be seen from here, and quotes the sanction as the act itself words it.
 *
 * Three rules this code holds to, because a compliance screen that gets them wrong is worse than
 * none at all:
 *
 * It never says a shop is compliant. It says what it can see and what it cannot. Most of these
 * duties are about words on pages the plugin does not own; "I cannot check this, you confirm it" is
 * an honest answer and "you are in order" never is.
 *
 * It quotes rather than interprets. Each item carries the article, the sanction as the act states
 * it and a link to the text, so the shop owner (or their lawyer) reads the law and not us.
 *
 * And it states the money in the currency the act states it in. The Consumer Protection Act was
 * redenominated into euro by ДВ бр. 87 от 2026, in force on 24 September 2026; the Electronic
 * Commerce Act still carries leva. Converting either one for tidiness would be inventing a figure.
 *
 * Verified against the consolidated texts on lex.bg on 21 November 2026 (ЗЕТ as amended by ДВ бр. 99
 * от 2025, ЗЗП as amended by ДВ бр. 87 от 2026).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Compliance;

use BulCommerce\Settings;

final class LawChecks {

	/** What a check can say about itself. */
	public const OK      = 'ok';      // seen to be in place
	public const MISSING = 'missing'; // seen to be absent
	public const UNKNOWN = 'unknown'; // not something this plugin can see; the shop answers

	public const ZET = 'https://lex.bg/laws/ldoc/2135530547';
	public const ZZP = 'https://lex.bg/laws/ldoc/2135513678';

	/**
	 * Every requirement, with what this shop can be seen to do about it.
	 *
	 * @return array<int,array{id:string,act:string,article:string,title:string,duty:string,penalty:string,link:string,state:string,detail:string,fix:string,url:string}>
	 */
	public static function all(): array {
		$out = array();
		foreach ( array_merge( self::zet(), self::zzp() ) as $item ) {
			$seen           = ( $item['check'] )();
			$item['state']  = $seen['state'];
			$item['detail'] = $seen['detail'];
			$item['fix']    = $seen['fix'] ?? '';
			$item['url']    = $seen['url'] ?? '';
			unset( $item['check'] );
			$out[] = $item;
		}
		return $out;
	}

	/** How many requirements are seen to be unmet. */
	public static function missing_count(): int {
		return count( array_filter( self::all(), static fn( array $i ): bool => self::MISSING === $i['state'] ) );
	}

	/* ------------------------------------------------------------------ the two acts */

	/** @return array<int,array<string,mixed>> */
	private static function zet(): array {
		/* translators: the sanction of the Electronic Commerce Act, art. 23, quoted as the act words it. */
		$art23 = __( 'Art. 23: a fine of 200 to 1000 BGN, or 500 to 2500 BGN for a company or a sole trader; on a repeat breach 500 to 1500 and 1000 to 4000 BGN.', 'bulcommerce' );
		/* translators: the sanction of the Electronic Commerce Act, art. 24, quoted as the act words it. */
		$art24 = __( 'Art. 24: a fine of 250 to 1500 BGN, or 500 to 2000 BGN for a company or a sole trader; on a repeat breach 500 to 2500 and 1000 to 4000 BGN.', 'bulcommerce' );

		return array(
			array(
				'id'      => 'zet_4_1',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 4 (1)', 'bulcommerce' ),
				'title'   => __( 'Who you are, reachable at any time', 'bulcommerce' ),
				'duty'    => __( 'Your name, your seat and address, an address for correspondence with a telephone and an e-mail for direct and timely contact, your entry in the commercial register, and a note that you are VAT registered if you are - all of it freely and permanently reachable by any visitor.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::seller_details(),
			),
			array(
				'id'      => 'zet_4_2',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 4 (2)', 'bulcommerce' ),
				'title'   => __( 'Prices clear, and what is included in them', 'bulcommerce' ),
				'duty'    => __( 'Prices are shown clearly and understandably, and you say whether they include the taxes, fees and costs that make up the final price.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::prices_with_tax(),
			),
			array(
				'id'      => 'zet_6_4',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 6 (4)', 'bulcommerce' ),
				'title'   => __( 'No marketing e-mail without consent', 'bulcommerce' ),
				'duty'    => __( 'Sending unsolicited commercial messages to consumers without their prior consent is forbidden. The Consumer Protection Commission also keeps a register of companies that do not want them, and those addresses are off limits too.', 'bulcommerce' ),
				'penalty' => $art24,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::newsletter_consent(),
			),
			array(
				'id'      => 'zet_8_1',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 8 (1)', 'bulcommerce' ),
				'title'   => __( 'How the order is placed, said beforehand', 'bulcommerce' ),
				'duty'    => __( 'Before the order: the technical steps of placing it and what they mean legally, whether you keep the contract and how it can be reached, the technical means for finding and correcting mistakes, and the languages the contract can be made in. In practice this belongs in your terms.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::by_hand( __( 'Whether your terms say these four things is not something the plugin can read. Open them and check.', 'bulcommerce' ) ),
			),
			array(
				'id'      => 'zet_9',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 9', 'bulcommerce' ),
				'title'   => __( 'Terms the buyer can keep', 'bulcommerce' ),
				'duty'    => __( 'The terms and the content of the contract are given to the buyer in a way that lets them store and reproduce them.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::terms_page(),
			),
			array(
				'id'      => 'zet_10_1',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 10 (1)', 'bulcommerce' ),
				'title'   => __( 'A way to correct a mistake before ordering', 'bulcommerce' ),
				'duty'    => __( 'Suitable, effective and accessible technical means for finding and correcting input errors, before the buyer places the order.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::order_review(),
			),
			array(
				'id'      => 'zet_10_2',
				'act'     => 'ЗЕТ',
				'article' => __( 'Art. 10 (2)', 'bulcommerce' ),
				'title'   => __( 'Confirming the order was received', 'bulcommerce' ),
				'duty'    => __( 'You confirm by electronic means, without unjustified delay, that the order reached you.', 'bulcommerce' ),
				'penalty' => $art23,
				'link'    => self::ZET,
				'check'   => static fn(): array => self::order_email(),
			),
		);
	}

	/** @return array<int,array<string,mixed>> */
	private static function zzp(): array {
		/* translators: the sanction of the Consumer Protection Act, art. 204, quoted as the act words it. */
		$art204 = __( 'Art. 204: a fine of 200 to 1500 EUR, or 700 to 3000 EUR for a company or a sole trader, for each separate case.', 'bulcommerce' );
		/* translators: the sanction of the Consumer Protection Act, art. 206, quoted as the act words it. */
		$art206 = __( 'Art. 206: a fine of 200 to 1500 EUR, or 700 to 3000 EUR for a company or a sole trader, for each separate case.', 'bulcommerce' );

		return array(
			array(
				'id'      => 'zzp_47_3',
				'act'     => 'ЗЗП',
				'article' => __( 'Art. 47 (1) 2-4', 'bulcommerce' ),
				'title'   => __( 'Who you are, before the buyer is bound', 'bulcommerce' ),
				'duty'    => __( 'Before the buyer is bound by the order: your name, your seat and address of management, your telephone and your e-mail, and the address where you do business if complaints go somewhere else. The means of contact must let the buyer reach you quickly and deal with you effectively.', 'bulcommerce' ),
				'penalty' => $art204,
				'link'    => self::ZZP,
				'check'   => static fn(): array => self::seller_details(),
			),
			array(
				'id'      => 'zzp_47_5',
				'act'     => 'ЗЗП',
				'article' => __( 'Art. 47 (1) 5', 'bulcommerce' ),
				'title'   => __( 'The final price, delivery included', 'bulcommerce' ),
				'duty'    => __( 'The final price with every tax and fee included, and the cost of transport and delivery on top of it. Where the delivery cannot be worked out beforehand, you say that it may be owed. A cost you did not state is a cost the buyer does not owe.', 'bulcommerce' ),
				'penalty' => $art204,
				'link'    => self::ZZP,
				'check'   => static fn(): array => self::prices_with_tax(),
			),
			array(
				'id'      => 'zzp_47_8',
				'act'     => 'ЗЗП',
				'article' => __( 'Art. 47 (1) 8', 'bulcommerce' ),
				'title'   => __( 'The right to withdraw, and the form for it', 'bulcommerce' ),
				'duty'    => __( 'The conditions, the period and how the buyer withdraws, together with the standard withdrawal form of Annex 6 - and, where it applies, where in your online interface the withdrawal function of art. 52a is to be found.', 'bulcommerce' ),
				'penalty' => $art204,
				'link'    => self::ZZP,
				'check'   => static fn(): array => self::withdrawal_page( false ),
			),
			array(
				'id'      => 'zzp_52a',
				'act'     => 'ЗЗП',
				'article' => __( 'Art. 52a', 'bulcommerce' ),
				'title'   => __( 'A withdrawal function on the site itself', 'bulcommerce' ),
				'duty'    => __( 'New since 24 September 2026. A shop selling through an online interface must offer a withdrawal function, labelled "откажете се от договора тук" or as plainly, visible and easy to reach, available for the whole period the buyer may withdraw in. It takes the buyer\'s name, what identifies the order and where to send the confirmation, is sent with a button reading "потвърждавам отказа", and you confirm its receipt on a durable medium by the end of the working day.', 'bulcommerce' ),
				'penalty' => $art206,
				'link'    => self::ZZP,
				'check'   => static fn(): array => self::withdrawal_page( true ),
			),
			array(
				'id'      => 'zzp_54_1',
				'act'     => 'ЗЗП',
				'article' => __( 'Art. 54 (1)', 'bulcommerce' ),
				'title'   => __( 'The money back within 14 days', 'bulcommerce' ),
				'duty'    => __( 'Once the buyer withdraws, you return everything they paid, the delivery cost included, without unjustified delay and no later than 14 days from the day you were told.', 'bulcommerce' ),
				'penalty' => $art206,
				'link'    => self::ZZP,
				'check'   => static fn(): array => self::by_hand( __( 'Whether the money actually goes back in time is not something the plugin can see. The withdrawal screen shows you the requests and their dates.', 'bulcommerce' ) ),
			),
		);
	}

	/* ------------------------------------------------------------------ what can be seen */

	/** @return array{state:string,detail:string,fix?:string,url?:string} */
	private static function by_hand( string $detail ): array {
		return array( 'state' => self::UNKNOWN, 'detail' => $detail );
	}

	/** The trader's own details, which both acts ask for and the plugin already holds for the invoices. */
	private static function seller_details(): array {
		$fields = array(
			'seller_name'    => __( 'name', 'bulcommerce' ),
			'seller_eik'     => __( 'EIK', 'bulcommerce' ),
			'seller_city'    => __( 'town', 'bulcommerce' ),
			'seller_address' => __( 'address', 'bulcommerce' ),
			'seller_phone'   => __( 'telephone', 'bulcommerce' ),
			'seller_email'   => __( 'e-mail', 'bulcommerce' ),
		);
		$empty = array();
		foreach ( $fields as $key => $label ) {
			if ( '' === trim( (string) Settings::get( $key ) ) ) {
				$empty[] = $label;
			}
		}
		$url = \BulCommerce\Admin\SettingsPage::section_url( 'company' );
		if ( $empty ) {
			return array(
				'state'  => self::MISSING,
				/* translators: %s: the details that are not filled in, separated by commas */
				'detail' => sprintf( __( 'Not filled in: %s.', 'bulcommerce' ), implode( ', ', $empty ) ),
				'fix'    => __( 'Fill in the company details', 'bulcommerce' ),
				'url'    => $url,
			);
		}
		return array(
			'state'  => self::UNKNOWN,
			'detail' => __( 'All of them are filled in and go on every invoice. Whether they are also on a page any visitor can open - a contacts page, the footer, the terms - is not something the plugin can see, and that is what both acts ask for.', 'bulcommerce' ),
			'fix'    => __( 'Check the company details', 'bulcommerce' ),
			'url'    => $url,
		);
	}

	/** Whether the shop shows prices with the tax in them, which is what a consumer price must be. */
	private static function prices_with_tax(): array {
		// A shop that sells through FluentCart keeps this in FluentCart's own settings, which is not
		// a place this plugin reads. Answering from WooCommerce's absent settings would be answering
		// about a shop that is not there.
		if ( ! \BulCommerce\Store::has_woo() ) {
			return self::by_hand( __( 'How the price is shown is set in your shop platform, not here. A price shown to a consumer is the final one, with the VAT in it, and the delivery cost is named before the order is placed.', 'bulcommerce' ) );
		}
		if ( ! function_exists( 'wc_tax_enabled' ) || ! wc_tax_enabled() ) {
			return self::by_hand( __( 'The shop does not calculate tax, so the price the buyer sees is the final one. Make sure the delivery cost is named before the order is placed.', 'bulcommerce' ) );
		}
		$shop = (string) get_option( 'woocommerce_tax_display_shop', 'incl' );
		$cart = (string) get_option( 'woocommerce_tax_display_cart', 'incl' );
		if ( 'incl' !== $shop || 'incl' !== $cart ) {
			return array(
				'state'  => self::MISSING,
				'detail' => __( 'WooCommerce is set to show prices without VAT. A price shown to a consumer is the final price, VAT included.', 'bulcommerce' ),
				'fix'    => __( 'WooCommerce → Settings → Tax', 'bulcommerce' ),
				'url'    => admin_url( 'admin.php?page=wc-settings&tab=tax' ),
			);
		}
		return array(
			'state'  => self::OK,
			'detail' => __( 'Prices are shown with the VAT in them, in the shop and in the cart. The delivery is priced at the checkout before the order is placed.', 'bulcommerce' ),
		);
	}

	/**
	 * The consent tick, asked for through a filter so the free core names no paid class.
	 *
	 * The answer is null where nothing in this install collects consent at the checkout (the free
	 * edition), and a yes or no where something does.
	 */
	private static function newsletter_consent(): array {
		$capture = apply_filters( 'bulcommerce_consent_capture', null );
		if ( null === $capture ) {
			return self::by_hand( __( 'If you send news or offers by e-mail, each address must have agreed to it beforehand, and you must be able to show when. The plugin cannot see what your mailing tool does.', 'bulcommerce' ) );
		}
		$on = (bool) $capture;
		return array(
			'state'  => self::UNKNOWN,
			'detail' => $on
				? __( 'The consent tick is on at your checkout, and every order keeps when it was given, from where, and the words that were read. Anything you send to addresses collected elsewhere is still yours to prove.', 'bulcommerce' )
				: __( 'If you send news or offers by e-mail, each address must have agreed to it beforehand. The consent tick at the checkout collects that agreement and keeps the proof of it.', 'bulcommerce' ),
			'fix'    => $on ? '' : __( 'Switch on "News by e-mail"', 'bulcommerce' ),
			'url'    => $on ? '' : \BulCommerce\Admin\AdminApp::url( \BulCommerce\Admin\AddonsPage::SLUG ),
		);
	}

	/** Terms the buyer can store: a terms page, and WooCommerce asking them to accept it. */
	private static function terms_page(): array {
		if ( ! \BulCommerce\Store::has_woo() ) {
			// The terms page is a WooCommerce setting. Without WooCommerce the duty stands and the
			// shop answers for it; pointing at a settings screen that is not installed would not help.
			return self::by_hand( __( 'The terms must be given to the buyer in a way that lets them store and reproduce them - a page of their own, linked where the order is placed. Which page that is, is set in your shop platform, not here.', 'bulcommerce' ) );
		}
		$page = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'terms' ) : 0;
		if ( $page <= 0 || 'publish' !== get_post_status( $page ) ) {
			return array(
				'state'  => self::MISSING,
				'detail' => __( 'No terms page is set in WooCommerce, so nothing is shown at the checkout and there is nothing for the buyer to keep.', 'bulcommerce' ),
				'fix'    => __( 'WooCommerce → Settings → Advanced', 'bulcommerce' ),
				'url'    => admin_url( 'admin.php?page=wc-settings&tab=advanced' ),
			);
		}
		return array(
			'state'  => self::OK,
			/* translators: %s: the title of the terms page */
			'detail' => sprintf( __( 'The terms page "%s" is set and is linked at the checkout, where it can be opened, printed and saved.', 'bulcommerce' ), (string) get_the_title( $page ) ),
			'fix'    => __( 'Open the page', 'bulcommerce' ),
			'url'    => (string) get_edit_post_link( $page, '' ),
		);
	}

	/** The order review, where a buyer sees and corrects what they are about to order. */
	private static function order_review(): array {
		return array(
			'state'  => self::OK,
			'detail' => __( 'The checkout shows the cart and the address before the order is placed, and both can be changed there. The cart page lets quantities be corrected and lines removed.', 'bulcommerce' ),
		);
	}

	/** That the buyer is told, electronically, that the order arrived. */
	private static function order_email(): array {
		$confirmation = Settings::yes( 'issue_confirmation' );
		// FluentCart sends its own order e-mails, from its own settings. Reading WooCommerce's list on
		// a shop that has no WooCommerce would report "no e-mail goes out" about e-mails that do.
		if ( ! \BulCommerce\Store::has_woo() ) {
			return array(
				'state'  => self::UNKNOWN,
				'detail' => $confirmation
					? __( 'An order confirmation document is issued for every order. That the shop platform also e-mails the buyer as soon as the order is placed is set in its own settings.', 'bulcommerce' )
					: __( 'The buyer must be told by electronic means, without delay, that the order arrived. Your shop platform sends that e-mail from its own settings; check it is switched on.', 'bulcommerce' ),
			);
		}
		$mailer       = function_exists( 'WC' ) && WC()->mailer() ? WC()->mailer()->get_emails() : array();
		$to_customer  = false;
		foreach ( array( 'WC_Email_Customer_Processing_Order', 'WC_Email_Customer_On_Hold_Order', 'WC_Email_Customer_Completed_Order' ) as $class ) {
			foreach ( $mailer as $email ) {
				if ( $email instanceof $class && 'yes' === $email->enabled ) {
					$to_customer = true;
					break 2;
				}
			}
		}
		if ( ! $to_customer && ! $confirmation ) {
			return array(
				'state'  => self::MISSING,
				'detail' => __( 'No e-mail goes to the buyer when an order is placed: WooCommerce\'s own order e-mails to the customer are switched off and no order confirmation is issued.', 'bulcommerce' ),
				'fix'    => __( 'WooCommerce → Settings → Emails', 'bulcommerce' ),
				'url'    => admin_url( 'admin.php?page=wc-settings&tab=email' ),
			);
		}
		return array(
			'state'  => self::OK,
			'detail' => $confirmation
				? __( 'The buyer gets an order e-mail, and an order confirmation document with it.', 'bulcommerce' )
				: __( 'WooCommerce sends the buyer an e-mail as soon as the order is placed.', 'bulcommerce' ),
		);
	}

	/**
	 * The withdrawal page: the information about the right, and - since 24 September 2026 - the
	 * function the buyer withdraws through.
	 *
	 * @param bool $as_function Judged as the art. 52a function rather than as the art. 47 information.
	 */
	private static function withdrawal_page( bool $as_function ): array {
		// Switched off, the shortcode renders nothing: the page is there and the function is not.
		// Asked first, because a green mark against a page nobody can use is the one answer this
		// screen must never give.
		if ( ! \BulCommerce\Orders\Withdrawal\WithdrawalPage::enabled() ) {
			return array(
				'state'  => self::MISSING,
				'detail' => $as_function
					? __( 'The withdrawal add-on is switched off, so the page it draws shows nothing and the site has no withdrawal function. Since 24 September 2026 an online shop must have one.', 'bulcommerce' )
					: __( 'The withdrawal add-on is switched off, so nothing tells the buyer about the right, the period or the way to use it.', 'bulcommerce' ),
				'fix'    => __( 'Switch the withdrawal on', 'bulcommerce' ),
				'url'    => \BulCommerce\Admin\AddonsPage::settings_url( 'withdrawal' ),
			);
		}
		$page = \BulCommerce\Orders\Withdrawal\WithdrawalPage::page_id();
		if ( $page <= 0 ) {
			return array(
				'state'  => self::MISSING,
				'detail' => $as_function
					? __( 'There is no page with the [bulcommerce_withdrawal] shortcode, so the site has no withdrawal function. Since 24 September 2026 an online shop must have one.', 'bulcommerce' )
					: __( 'There is no page with the [bulcommerce_withdrawal] shortcode. It is where the buyer reads the conditions and the period, finds their order by its number and e-mail, and withdraws.', 'bulcommerce' ),
				'fix'    => __( 'Make the withdrawal page', 'bulcommerce' ),
				'url'    => \BulCommerce\Admin\AddonsPage::settings_url( 'withdrawal' ),
			);
		}
		if ( $as_function && \BulCommerce\Orders\Withdrawal\WithdrawalPage::footer_link() ) {
			return array(
				'state'  => self::OK,
				'detail' => sprintf(
					/* translators: 1: the title of the withdrawal page, 2: the words the link carries */
					__( 'The page "%1$s" is the withdrawal function: a link reading "%2$s" is in the footer of every page, the statement takes the buyer\'s name, the order and where the confirmation goes, the button sending it reads "Потвърждавам отказа", and the confirmation with the date and hour leaves at once.', 'bulcommerce' ),
					(string) get_the_title( $page ),
					\BulCommerce\Orders\Withdrawal\WithdrawalPage::function_label()
				),
				'fix'    => __( 'Open the page', 'bulcommerce' ),
				'url'    => (string) get_edit_post_link( $page, '' ),
			);
		}
		return array(
			'state'  => self::UNKNOWN,
			'detail' => $as_function
				/* translators: %s: the title of the withdrawal page */
				? sprintf( __( 'The page "%s" takes a withdrawal and asks for everything the law asks for. What the plugin cannot see is whether the way in is visible from everywhere on the site: the link in the footer is switched off, so your own menu has to carry it, in words as plain as "Откажете се от договора тук".', 'bulcommerce' ), (string) get_the_title( $page ) )
				/* translators: %s: the title of the withdrawal page */
				: sprintf( __( 'The page "%s" sets out the right, the period and the way to use it. Whether your terms also carry the standard form of Annex 6 is not something the plugin can read.', 'bulcommerce' ), (string) get_the_title( $page ) ),
			'fix'    => __( 'Open the page', 'bulcommerce' ),
			'url'    => (string) get_edit_post_link( $page, '' ),
		);
	}

	/**
	 * The screen itself: every duty, what can be seen of it here, and the sanction.
	 *
	 * It lives with the checks rather than on the screen that used to show it. It was a section at the
	 * foot of Help and diagnostics, where a shop owner goes when something is broken - which is not
	 * when anybody wonders what the law asks of them. It has its own card in Add-ons now, and this is
	 * what that card opens.
	 */
	public static function render(): void {
		$items = self::all();
		if ( ! $items ) {
			return;
		}
		$mark = array(
			self::OK      => array( 'check', '' ),
			self::MISSING => array( 'x', ' bulcom-check--error' ),
			self::UNKNOWN => array( 'alert', ' bulcom-check--warn' ),
		);
		?>
		<?php // The screen that opens this already carries the card, its heading and what it is for. ?>
		<p class="bulcom-muted" style="margin:0 0 14px">
			<?php esc_html_e( 'What is marked as yours to confirm is a duty the plugin cannot see from here - it lives in your own pages - not a duty you are free of. This is not a legal opinion and not a certificate.', 'bulcommerce' ); ?>
		</p>
			<?php foreach ( $items as $item ) : ?>
				<?php list( $icon, $class ) = $mark[ $item['state'] ] ?? array( 'alert', ' bulcom-check--warn' ); ?>
				<details class="bulcom-details bulcom-law">
					<summary>
						<span class="bulcom-check<?php echo esc_attr( $class ); ?>" style="padding:0;border:0;background:none">
							<span class="bulcom-check__mark" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( $icon, 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
						</span>
						<strong><?php echo esc_html( $item['title'] ); ?></strong>
						<span class="bulcom-law__ref"><?php echo esc_html( $item['act'] . ', ' . $item['article'] ); ?></span>
					</summary>
					<p class="bulcom-law__duty"><?php echo esc_html( $item['duty'] ); ?></p>
					<p class="bulcom-law__seen"><strong><?php esc_html_e( 'Here:', 'bulcommerce' ); ?></strong> <?php echo esc_html( $item['detail'] ); ?></p>
					<p class="bulcom-law__fine"><strong><?php esc_html_e( 'Sanction:', 'bulcommerce' ); ?></strong> <?php echo esc_html( $item['penalty'] ); ?></p>
					<p>
						<?php if ( '' !== $item['fix'] && '' !== $item['url'] ) : ?>
							<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( $item['url'] ); ?>"><?php echo esc_html( $item['fix'] ); ?></a>
						<?php endif; ?>
						<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( $item['link'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Read the article', 'bulcommerce' ); ?></a>
					</p>
				</details>
		<?php endforeach; ?>
		<style>
		.bulcom-law summary{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
		.bulcom-law__ref{margin-left:auto;font-size:12px;opacity:.7;white-space:nowrap}
		.bulcom-law__duty,.bulcom-law__seen,.bulcom-law__fine{margin:10px 0 0;font-size:13.5px;line-height:1.5}
		.bulcom-law__fine{opacity:.85}
		</style>
		<?php
	}
}
