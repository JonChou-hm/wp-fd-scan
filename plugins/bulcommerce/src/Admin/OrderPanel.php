<?php
/**
 * "Bulgarian documents" box on the order edit screen (HPOS and legacy).
 *
 * Document actions are nonce-protected GET links: the box sits inside the
 * order form, where nested forms are not possible. Company details of
 * classic-checkout orders are edited as part of that form and saved with it.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Company\EikValidator;
use BulCommerce\Company\VatNumber;
use BulCommerce\Company\ViesResult;
use BulCommerce\Documents\Automation;
use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentService;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Documents\Viewer;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;

final class OrderPanel {

	public function __construct(
		private ?DocumentRepository $repository = null,
		private ?DocumentService $service = null
	) {}

	/** Built on first use, so constructing the panel (on every admin screen) never builds the document graph. */
	private function repository(): DocumentRepository {
		return $this->repository ??= new DocumentRepository();
	}

	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	public function register(): void {
		add_action( 'add_meta_boxes', array( $this, 'add_box' ) );
		add_action( 'admin_post_bulcom_order_action', array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'flash' ) );
		// Before WooCommerce saves the order (40), whose status change may issue the invoice.
		add_action( 'woocommerce_process_shop_order_meta', array( $this, 'save_company' ), 35 );
	}

	public function add_box(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}
		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( 'bulcom-documents', __( 'Bulgarian documents', 'bulcommerce' ), array( $this, 'render' ), $screen, 'side', 'high' );
		}
	}

	/** @param \WP_Post|\WC_Order $object */
	public function render( $object ): void {
		$order = $object instanceof \WC_Order ? $object : wc_get_order( $object->ID );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}

		try {
			$this->render_company( $order );
			$this->render_documents( $order );
			/**
			 * Fires at the end of the "Bulgarian documents" box (e.g. the fiscal receipt section).
			 *
			 * @param \WC_Order $order
			 */
			do_action( 'bulcommerce_order_panel_documents', $order );
		} catch ( \Throwable $e ) {
			// Never break the order screen; show what went wrong instead.
			echo '<p style="color:#b32d2e">' . esc_html( $e->getMessage() ) . '</p>';
		}
	}

	private function render_documents( \WC_Order $order ): void {
		$documents = $this->repository()->for_order( $order->get_id() );
		if ( $documents ) {
			echo '<ul style="margin:8px 0">';
			foreach ( $documents as $document ) {
				$annulled = $this->service()->annulment_of( $document );
				printf(
					'<li><a href="%1$s" target="_blank" rel="noopener">%2$s</a> · <a href="%6$s">PDF</a>%7$s<br><small>%3$s · %4$s %5$s</small></li>',
					esc_url( Viewer::admin_url( $document ) ),
					esc_html( $document->title() ),
					esc_html( substr( $document->issued_at, 0, 10 ) ),
					esc_html( ( DocumentType::CREDIT_NOTE === $document->type ? '-' : '' ) . Money::format( $document->gross_minor ) ),
					esc_html( $document->currency ),
					esc_url( Viewer::admin_url( $document, 'pdf' ) ),
					$annulled
						/* translators: %s: protocol number */
						? ' <strong style="color:#b32d2e">' . esc_html( sprintf( __( 'annulled with protocol № %s', 'bulcommerce' ), $annulled->formatted_number() ) ) . '</strong>'
						: ''
				);
			}
			echo '</ul>';
		} else {
			echo '<p>' . esc_html__( 'No documents issued yet.', 'bulcommerce' ) . '</p>';
		}

		if ( ! \BulCommerce\Settings::documents_enabled() ) {
			// Off, there are no buttons — but what was issued before stays listed above and still opens.
			printf(
				'<p class="description">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'Documents are switched off for this shop.', 'bulcommerce' ),
				esc_url( SettingsPage::section_url( 'documents' ) ),
				esc_html__( 'Switch them on', 'bulcommerce' )
			);
			return;
		}

		// Trying the shop out: no button here issues anything, so none of them is shown. What this order
		// would get is drawn instead, by the block DemoMode adds at the foot of this box.
		if ( \BulCommerce\Documents\DemoMode::on() ) {
			return;
		}

		$sale    = $this->service()->sale_record( $order->get_id() );
		$invoice = $sale && DocumentType::INVOICE === $sale->type ? $sale : null;
		$renewed = $invoice && $this->service()->is_fully_credited( $invoice );

		$this->render_folded_delivery( $order );

		$offered = false;
		echo '<p style="display:flex;flex-wrap:wrap;gap:6px">';
		if ( ! $sale || $renewed ) {
			// Offer by hand only what this shop would issue automatically: with the paid "external
			// invoicing" add-on the invoice is the accountant's, so its button must not be here.
			$wanted = $this->service()->sale_type_for( $order );
			if ( DocumentType::INVOICE === $wanted ) {
				$this->button( $order, 'invoice', $renewed ? __( 'Issue a new invoice', 'bulcommerce' ) : __( 'Issue invoice', 'bulcommerce' ) );
				$offered = true;
			}
			if ( ! $renewed && ( DocumentType::RECEIPT === $wanted || ! BuyerDetails::from_order( $order )->wants_invoice ) ) {
				$this->button( $order, 'receipt', __( 'Issue sales document', 'bulcommerce' ) );
				$offered = true;
			}
			if ( ! $sale && ! $this->repository()->find_by_source_key( 'proforma:' . $order->get_id() )
				&& apply_filters( 'bulcommerce_proforma_offered', true, $order ) ) {
				$this->button( $order, 'proforma', __( 'Issue proforma', 'bulcommerce' ) );
				$offered = true;
			}
		} elseif ( $invoice ) {
			$this->button( $order, 'credit_remaining', __( 'Credit note for the full remaining amount', 'bulcommerce' ), array(), __( 'Issue a credit note for everything not yet credited on this invoice? This cannot be undone.', 'bulcommerce' ) );
			$offered = true;
		}
		echo '</p>';

		// No document and nothing to press: something decided this sale is documented elsewhere - the
		// "external invoicing" add-on, or another plugin answering the same filter. The reason is not
		// ours to know, but the empty row is, so it says what it knows and where to look.
		if ( ! $offered && ! $sale && 0 === \BulCommerce\Documents\Settlements::charged_minor( $order ) ) {
			// Nothing to pay: an order covered by a voucher or given away. No document is due for it, and
			// it is not counted as a sale without one either, so the empty row says so instead of sending
			// the merchant looking for a setting.
			echo '<p class="description" style="margin:0 0 6px">' . esc_html__( 'There is nothing to pay on this order, so no document is issued for it. It is not reported as a sale without a document either.', 'bulcommerce' ) . '</p>';
		} elseif ( ! $offered && ! $sale ) {
			printf(
				'<p class="description" style="margin:0 0 6px">%1$s <a href="%2$s">%3$s</a></p>',
				esc_html__( 'No document is offered for this order: a setting or an add-on has decided the sale is documented elsewhere - invoicing in an external accounting system, for instance. Nothing is missing if that is on purpose.', 'bulcommerce' ),
				esc_url( SettingsPage::section_url( 'documents' ) ),
				esc_html__( 'Document settings', 'bulcommerce' )
			);
		}

		if ( $sale && ! $this->repository()->credit_notes_for( $sale->id ) ) {
			$this->render_annulment( $order, $sale );
		} elseif ( $sale ) {
			// The annulment block is gone, and a merchant looking for it deserves the reason rather
			// than an empty space where it used to be.
			printf(
				'<hr><p class="description" style="margin:0">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: document title, e.g. "Invoice No 0000000123" */
						__( '%s can no longer be annulled: a credit note has been issued against it. Annulment is for a document nothing has corrected yet - here the correction is the credit note.', 'bulcommerce' ),
						$sale->title()
					)
				)
			);
		}

		if ( $invoice && ! $renewed ) {
			$this->render_refunds( $order, $invoice );
		} elseif ( $sale && ! $invoice && $this->service()->pending_refunds( $order ) ) {
			// Money went back and nothing appeared here. A credit note corrects an invoice; this sale
			// is not documented with one, so there is nothing for it to correct - said, not left blank.
			printf(
				'<hr><p class="description" style="margin:0">%s</p>',
				esc_html(
					sprintf(
						/* translators: %s: document title, e.g. "Sales document No 0000000123" */
						__( 'Money refunded on this order gets no credit note: a credit note corrects an invoice, and this sale is documented with %s. To correct the sale itself, annul that document and issue a new one.', 'bulcommerce' ),
						$sale->title()
					)
				)
			);
		}
	}

	/**
	 * Art. 116 of the VAT Act: a wrongly issued document is annulled with a protocol that
	 * says why, and a new document may be issued in its place. Both are kept.
	 */
	private function render_annulment( \WC_Order $order, Document $sale ): void {
		// Shown open, like the refunds block below it. It used to be a folded <details> whose summary looked
		// like a line of text, and merchants wrote in asking where the annulment was - with a document issued
		// for a sale that never happened, and no way they could find to take it out of the NRA file.
		?>
		<hr>
		<p style="margin:0 0 4px"><strong><?php esc_html_e( 'Annulment (Art. 116)', 'bulcommerce' ); ?></strong></p>
		<p class="description" style="margin:0 0 8px">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %s: document title, e.g. "Invoice No 0000000123" */
					__( 'A document issued wrongly is annulled with a protocol saying why. %s stays in the archive, as the law requires, but leaves the reports and the NRA audit file. It cannot be annulled twice.', 'bulcommerce' ),
					$sale->title()
				)
			);
			?>
		</p>
		<?php $bulcommerce_form = 'bulcom-annul-' . $sale->id; ?>
		<div class="bulcom-annul" style="margin:0 0 6px">
			<?php
			$bulcommerce_hidden = DetachedForm::open(
				$bulcommerce_form,
				array(
					'action'      => 'bulcom_order_action',
					'do'          => 'annul',
					'order_id'    => $order->get_id(),
					'document_id' => $sale->id,
					'_wpnonce'    => wp_create_nonce( 'bulcom_order_action_' . $order->get_id() ),
				)
			);
			echo $bulcommerce_hidden; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in DetachedForm::open().
			?>
			<p style="margin:0 0 6px">
				<label for="bulcom-annul-reason"><?php esc_html_e( 'Reason for the annulment', 'bulcommerce' ); ?></label>
				<input type="text" id="bulcom-annul-reason" name="reason" required maxlength="200" style="width:100%" placeholder="<?php esc_attr_e( 'e.g. wrong buyer details', 'bulcommerce' ); ?>"<?php echo DetachedForm::attr( $bulcommerce_form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in attr(). ?>>
			</p>
			<p style="margin:0 0 2px"><label><input type="checkbox" name="reissue" value="1" checked<?php echo DetachedForm::attr( $bulcommerce_form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in attr(). ?>> <?php echo esc_html( sprintf( /* translators: %s: document type */ __( 'Issue a new %s for the order', 'bulcommerce' ), mb_strtolower( DocumentType::short_label( $sale->type ) ) ) ); ?></label></p>
			<p class="description" style="margin:0 0 8px"><?php esc_html_e( 'Ticked, a new document is issued at once in place of the annulled one, with the details the order has now. Untick it when the sale did not happen at all - a test order, say - or when you first have to correct the buyer details: with no document in force they can be edited below, and then issued again.', 'bulcommerce' ); ?></p>
			<p style="margin:0"><button type="submit" class="button"<?php echo DetachedForm::attr( $bulcommerce_form ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in attr(). ?> onclick="return confirm(this.dataset.confirm)" data-confirm="<?php esc_attr_e( 'Annul this document? It stays in the archive, leaves the reports and cannot be annulled twice.', 'bulcommerce' ); ?>"><?php esc_html_e( 'Annul and write the protocol', 'bulcommerce' ); ?></button></p>
		</div>
		<?php
	}

	private function render_company( \WC_Order $order ): void {
		$company = BuyerDetails::from_order( $order );
		$editable = ! $this->service()->sale_record( $order->get_id() ) && ! $order->meta_exists( '_wc_other/bulcom/wants-invoice' );

		if ( $company->wants_invoice ) {
			echo '<p><strong>' . esc_html( $company->company_name ) . '</strong><br>';
			echo esc_html__( 'EIK', 'bulcommerce' ) . ': ' . esc_html( $company->eik );
			if ( '' !== $company->eik && ! EikValidator::is_valid( $company->eik ) ) {
				echo ' <span style="color:#b32d2e;font-weight:600">' . esc_html__( 'invalid', 'bulcommerce' ) . '</span>';
			}
			echo '<br>';
			if ( $company->vat_number ) {
				echo esc_html__( 'VAT', 'bulcommerce' ) . ': ' . esc_html( $company->vat_number ) . ' ';
				$confirmed = $order->get_meta( Automation::VIES_CONFIRMED_META );
				$badge     = match ( true ) {
					ViesResult::VALID === $company->vies?->status => array( '#1e7e34', __( 'VIES valid', 'bulcommerce' ) ),
					(bool) $confirmed                            => array( '#1e7e34', __( 'verified manually', 'bulcommerce' ) ),
					ViesResult::UNAVAILABLE === $company->vies?->status => array( '#b32d2e', __( 'NOT verified - VIES was unavailable', 'bulcommerce' ) ),
					default                                      => array( '#646970', __( 'not checked', 'bulcommerce' ) ),
				};
				printf( '<span style="color:%1$s;font-weight:600">%2$s</span><br>', esc_attr( $badge[0] ), esc_html( $badge[1] ) );
				if ( Automation::vat_unverified( $order ) ) {
					$this->button( $order, 'confirm_vat', __( 'I verified this VAT number', 'bulcommerce' ), array(), __( 'Confirm that you checked this VAT number yourself (e.g. in VIES later or with the buyer)?', 'bulcommerce' ) );
					echo '<br>';
				}
			}
			if ( $company->mol ) {
				echo esc_html__( 'MOL', 'bulcommerce' ) . ': ' . esc_html( $company->mol ) . '<br>';
			}
			echo esc_html( $company->address ) . '</p>';
		}
		// Shown even when the invoice box was unticked later: the order may still be without VAT.
		$this->render_vat_regime( $order, $company );

		if ( $editable ) {
			$this->render_company_editor( $company );
		} else {
			// Merchants wrote in asking where the editor had gone. It is not missing: a document in
			// force decides what these details say, and the block checkout keeps them in WooCommerce's
			// own fields. Which of the two it is, and what to do about it, is said here.
			$locked = $this->service()->sale_record( $order->get_id() );
			echo '<p class="description" style="margin:0 0 6px">' . esc_html(
				$locked
					? sprintf(
						/* translators: %s: document title, e.g. "Invoice No 0000000123" */
						__( 'These details are the ones %s was issued with and cannot be changed while it is in force. To correct them: annul it below WITHOUT "Issue a new document", edit the details here, then issue the document again.', 'bulcommerce' ),
						$locked->title()
					)
					: __( 'This order came from the block checkout, where these details are WooCommerce\'s own fields: edit them in the customer block above, not here.', 'bulcommerce' )
			) . '</p>';
		}
		echo '<hr>';
	}

	/**
	 * The EU VAT regime of an order of a company from another EU country: what was decided, and
	 * the merchant's override while no invoice is in force.
	 */
	private function render_vat_regime( \WC_Order $order, BuyerDetails $company ): void {
		$vat = \BulCommerce\Company\VatNumber::parse( $company->vat_number );
		if ( ! $order->meta_exists( EuVatRegime::META ) && ( ! $vat || 'BG' === $vat->country || ! EuVatRegime::enabled() ) ) {
			return;
		}
		$regime = EuVatRegime::for_order( $order );
		$label  = EuVatRegime::applies( $regime ) ? EuVatRegime::label( $regime ) : __( 'with Bulgarian VAT', 'bulcommerce' );
		echo '<p style="margin:0 0 6px"><strong>' . esc_html__( 'VAT regime', 'bulcommerce' ) . ':</strong> ' . esc_html( $label );
		if ( EuVatRegime::AUTO !== $regime['source'] ) {
			echo ' <span class="description">(' . esc_html__( 'set by hand', 'bulcommerce' ) . ')</span>';
		}
		echo '</p>';
		if ( EuVatRegime::ICS === $regime['goods'] ) {
			echo '<p class="description" style="margin:0 0 6px">' . esc_html__( 'Intra-Community supply: keep the documents proving the transport to the other member state.', 'bulcommerce' ) . '</p>';
		}
		if ( $this->service()->sale_record( $order->get_id() ) ) {
			return; // the invoice says what it says; annul it to change the regime
		}
		$confirm = __( 'Change the VAT regime of this order? WooCommerce taxes and the order total are recalculated; if it was paid, settle the difference with the buyer.', 'bulcommerce' );
		echo '<p style="margin:0 0 6px;display:flex;gap:4px;flex-wrap:wrap">';
		foreach ( array(
			EuVatRegime::AUTO           => __( 'By the rules', 'bulcommerce' ),
			EuVatRegime::FORCE_DOMESTIC => __( 'With Bulgarian VAT', 'bulcommerce' ),
			EuVatRegime::FORCE_EU       => __( 'EU regime (without VAT)', 'bulcommerce' ),
		) as $value => $text ) {
			if ( $value !== $regime['source'] ) {
				$this->button( $order, 'vat_regime', $text, array( 'regime' => $value ), $confirm );
			}
		}
		echo '</p>';
	}

	/** Inputs posted with the order form (classic-checkout and admin-created orders only). */
	private function render_company_editor( BuyerDetails $company ): void {
		wp_nonce_field( 'bulcom_save_company', 'bulcom_company_nonce' );
		echo '<details' . ( $company->wants_invoice ? '' : '' ) . '><summary>' . esc_html__( 'Edit invoice details', 'bulcommerce' ) . '</summary>';
		printf(
			'<p><label><input type="checkbox" name="bulcom_company[wants_invoice]" value="1" %1$s> %2$s</label></p>',
			checked( $company->wants_invoice, true, false ),
			esc_html__( 'Invoice to a company', 'bulcommerce' )
		);
		foreach ( array(
			'company_name' => __( 'Company name', 'bulcommerce' ),
			'eik'          => __( 'EIK / UIC', 'bulcommerce' ),
			'vat_number'   => __( 'VAT number', 'bulcommerce' ),
			'mol'          => __( 'Managing person (MOL)', 'bulcommerce' ),
			'address'      => __( 'Registered address', 'bulcommerce' ),
		) as $field => $label ) {
			printf(
				'<p><label style="display:block">%1$s<input type="text" class="widefat" name="bulcom_company[%2$s]" value="%3$s"></label></p>',
				esc_html( $label ),
				esc_attr( $field ),
				esc_attr( (string) $company->{$field} )
			);
		}
		echo '</details>';
	}

	public function save_company( int $order_id ): void {
		if ( ! isset( $_POST['bulcom_company_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['bulcom_company_nonce'] ) ), 'bulcom_save_company' ) || ! current_user_can( 'edit_shop_orders' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || $this->service()->sale_record( $order_id ) ) {
			return;
		}
		$input = isset( $_POST['bulcom_company'] ) && is_array( $_POST['bulcom_company'] ) ? wp_unslash( $_POST['bulcom_company'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized per field below
		$text  = static fn( string $key ): string => sanitize_text_field( (string) ( $input[ $key ] ?? '' ) );
		$vat   = VatNumber::parse( $text( 'vat_number' ) );

		$order->update_meta_data( BuyerDetails::WANTS_INVOICE, empty( $input['wants_invoice'] ) ? 'no' : 'yes' );
		$order->update_meta_data( BuyerDetails::COMPANY_NAME, $text( 'company_name' ) );
		$order->update_meta_data( BuyerDetails::EIK, EikValidator::normalize( $text( 'eik' ) ) );
		$order->update_meta_data( BuyerDetails::VAT_NUMBER, $vat ? (string) $vat : $text( 'vat_number' ) );
		$order->update_meta_data( BuyerDetails::MOL, $text( 'mol' ) );
		$order->update_meta_data( BuyerDetails::ADDRESS, $text( 'address' ) );
		$order->save();

		// The EU VAT regime was decided for the buyer as it was: another buyer (or none) is decided again.
		$regime = EuVatRegime::for_order( $order );
		$now    = BuyerDetails::from_order( $order );
		$number = $now->wants_invoice ? (string) ( VatNumber::parse( $now->vat_number ) ?? '' ) : '';
		if ( $order->meta_exists( EuVatRegime::META ) && $number !== $regime['vat_number'] ) {
			$source = EuVatRegime::FORCE_DOMESTIC === $regime['source'] ? EuVatRegime::FORCE_DOMESTIC : EuVatRegime::AUTO;
			$fresh  = EuVatRegime::decide_for_order( $order, $source );
			$order->save();
			EuVatRegime::apply_taxes( $order, $fresh, true );
			$order->add_order_note( sprintf( /* translators: %s: regime */ __( '[BulCommerce] The company details changed, so the VAT regime was decided again: %s.', 'bulcommerce' ), EuVatRegime::applies( $fresh ) ? EuVatRegime::label( $fresh ) : __( 'with Bulgarian VAT', 'bulcommerce' ) ) );
			$order->save();
		}
	}

	private function render_refunds( \WC_Order $order, Document $invoice ): void {
		$pending = $this->service()->pending_refunds( $order );
		if ( ! $pending ) {
			return;
		}
		$blocked   = DocumentService::blocked_refunds( $order );
		$remaining = $this->service()->planner_for( $invoice )->remaining_by_rate();

		echo '<hr><p><strong>' . esc_html__( 'Refunds without a credit note', 'bulcommerce' ) . '</strong></p>';
		foreach ( $pending as $refund ) {
			echo '<div style="margin-bottom:10px">';
			printf( '<div>%1$s %2$s</div>', esc_html( Money::format( Money::to_minor( (float) $refund->get_amount() ) ) ), esc_html( $order->get_currency() ) );
			if ( isset( $blocked[ $refund->get_id() ] ) ) {
				echo '<p style="color:#b32d2e;margin:4px 0">' . esc_html( $blocked[ $refund->get_id() ] ) . '</p>';
			}
			echo '<p style="display:flex;flex-wrap:wrap;gap:6px;margin:4px 0">';
			$this->button( $order, 'refund_credit', __( 'Issue credit note', 'bulcommerce' ), array( 'refund_id' => $refund->get_id() ) );
			if ( count( $remaining ) > 1 ) {
				foreach ( array_keys( $remaining ) as $bp ) {
					$this->button(
						$order,
						'refund_credit',
						/* translators: %s: VAT rate */
						sprintf( __( 'Credit at %s%% VAT', 'bulcommerce' ), Rate::label( $bp ) ),
						array(
							'refund_id' => $refund->get_id(),
							'rate_bp'   => $bp,
						),
						/* translators: %s: VAT rate */
						sprintf( __( 'Attribute the un-itemized part of this refund to %s%% VAT? Only do this if you know that is what was refunded.', 'bulcommerce' ), Rate::label( $bp ) )
					);
				}
			}
			echo '</p></div>';
		}
	}

	/**
	 * A delivery the courier collects with the cash on delivery that is not on the order, because a
	 * document was already in force when the waybill was made.
	 *
	 * The buyer pays goods plus delivery as one amount at the door, so the delivery is the shop's own
	 * sale; left off the order it understates the turnover and the VAT, and the buyer gets a document
	 * for less than they paid, which a company cannot book. Annulling the document alone does not help
	 * - the figures come from the order - so the price the courier gave waits here, and this is the
	 * button that puts it on the order once nothing is in force.
	 */
	private function render_folded_delivery( \WC_Order $order ): void {
		$due = class_exists( \BulCommerce\Shipping\WaybillService::class )
			? \BulCommerce\Shipping\WaybillService::folded_due( $order )
			: null;
		if ( ! $due ) {
			return;
		}
		$amount = Money::format( $due['gross_minor'] ) . ' ' . $due['currency'];
		echo '<p class="description" style="margin:0 0 6px">' . esc_html(
			sprintf(
				/* translators: %s: amount with currency */
				__( 'The courier collects %s for the delivery together with the cash on delivery, and it is not charged on the order: a document was already in force when the waybill was made.', 'bulcommerce' ),
				$amount
			)
		) . '</p>';
		if ( ! $due['chargeable'] ) {
			echo '<p class="description" style="margin:0 0 6px">' . esc_html__( 'To put it on the order: annul the document below WITHOUT "Issue a new document for the order", then press "Charge the delivery to the order" here and issue the document again.', 'bulcommerce' ) . '</p>';
			return;
		}
		echo '<p style="margin:0 0 6px">';
		$this->button(
			$order,
			'charge_delivery',
			__( 'Charge the delivery to the order', 'bulcommerce' ),
			array(),
			sprintf(
				/* translators: %s: amount with currency */
				__( 'Add %s for the delivery to this order? The order total grows by that amount, with the VAT taken out of it, and the document issued next carries it.', 'bulcommerce' ),
				$amount
			)
		);
		echo '</p>';
	}

	private function button( \WC_Order $order, string $do, string $label, array $args = array(), string $confirm = '' ): void {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => 'bulcom_order_action',
					'do'       => $do,
					'order_id' => $order->get_id(),
				) + $args,
				admin_url( 'admin-post.php' )
			),
			'bulcom_order_action_' . $order->get_id()
		);
		printf(
			'<a class="button" href="%1$s"%2$s>%3$s</a>',
			esc_url( $url ),
			$confirm ? ' onclick="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '',
			esc_html( $label )
		);
	}

	/** Every action of this screen that would issue or annul a document. */
	public const DOCUMENT_ACTIONS = array( 'invoice', 'receipt', 'proforma', 'credit_remaining', 'refund_credit', 'annul' );

	/** Whether demo mode must stop this action, whatever link carried it here. */
	public static function blocked_by_demo( string $do ): bool {
		return \BulCommerce\Documents\DemoMode::on() && in_array( $do, self::DOCUMENT_ACTIONS, true );
	}

	public function handle(): void {
		$order_id = absint( $_GET['order_id'] ?? 0 );
		check_admin_referer( 'bulcom_order_action_' . $order_id );
		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'bulcommerce' ), 404 );
		}

		$do = sanitize_key( wp_unslash( $_GET['do'] ?? '' ) );
		// The buttons are not drawn in demo mode, but a link kept open in another tab still carries a
		// valid nonce. Without this the issuing would run, hand back a document that was never stored
		// and report "Issued ФАКТУРА" - the one thing demo mode must never say.
		if ( self::blocked_by_demo( $do ) ) {
			$this->set_flash( 'error', \BulCommerce\Documents\DemoMode::message() );
			wp_safe_redirect( $order->get_edit_order_url() );
			exit;
		}
		try {
			if ( 'confirm_vat' === $do ) {
				$order->update_meta_data(
					Automation::VIES_CONFIRMED_META,
					array(
						'user' => get_current_user_id(),
						'time' => time(),
					)
				);
				$order->add_order_note( sprintf( /* translators: %s: user name */ __( '[BulCommerce] VAT number confirmed manually by %s.', 'bulcommerce' ), wp_get_current_user()->display_name ) );
				$order->save();
				$this->set_flash( 'success', __( 'VAT number marked as verified.', 'bulcommerce' ) );
			} elseif ( 'vat_regime' === $do ) {
				$this->change_vat_regime( $order );
			} elseif ( 'charge_delivery' === $do ) {
				$charged = \BulCommerce\Shipping\WaybillService::charge_folded_due( $order );
				$this->set_flash(
					'success',
					sprintf(
						/* translators: %s: amount with currency */
						__( 'The delivery was charged to the order: %s.', 'bulcommerce' ),
						Money::format( $charged ) . ' ' . $order->get_currency()
					)
				);
			} else {
				$document = match ( $do ) {
					'annul'            => $this->annul( $order ),
					'invoice'          => $this->service()->issue_sale_record( $order, DocumentType::INVOICE ),
					'receipt'          => $this->service()->issue_sale_record( $order, DocumentType::RECEIPT ),
					'proforma'         => $this->service()->issue_proforma( $order ),
					'credit_remaining' => $this->service()->issue_cancellation_credit_note( $order ),
					'refund_credit'    => $this->refund_credit( $order ),
					default            => throw new \InvalidArgumentException( __( 'Unknown action.', 'bulcommerce' ) ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
				};
				$this->set_flash( 'success', $document ? sprintf( /* translators: %s: document title */ __( 'Issued %s.', 'bulcommerce' ), $document->title() ) : __( 'Nothing to issue.', 'bulcommerce' ) );
			}
		} catch ( \Throwable $e ) {
			Alerts::raise(
				'charge_delivery' === $do
					/* translators: %s: error */
					? sprintf( __( 'The delivery could not be charged to the order: %s', 'bulcommerce' ), $e->getMessage() )
					/* translators: %s: error */
					: sprintf( __( 'A document could not be issued: %s', 'bulcommerce' ), $e->getMessage() ),
				$order
			);
			$this->set_flash( 'error', $e->getMessage() );
		}

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/** The merchant's choice of the order's VAT regime, before an invoice is issued. */
	private function change_vat_regime( \WC_Order $order ): void {
		$choice = sanitize_key( wp_unslash( $_GET['regime'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce of this action is checked in handle().
		if ( ! in_array( $choice, array( EuVatRegime::AUTO, EuVatRegime::FORCE_DOMESTIC, EuVatRegime::FORCE_EU ), true ) ) {
			throw new \InvalidArgumentException( __( 'Unknown action.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		if ( $this->service()->sale_record( $order->get_id() ) ) {
			throw new \InvalidArgumentException( __( 'The order already has its invoice; annul it before changing the VAT regime.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$buyer = BuyerDetails::from_order( $order );
		$vat   = $buyer->wants_invoice ? VatNumber::parse( $buyer->vat_number ) : null;
		if ( EuVatRegime::FORCE_EU === $choice && ( ! $vat || 'BG' === $vat->country ) ) {
			// Reverse charge and intra-Community supply are for a buyer registered for VAT in another member state.
			throw new \InvalidArgumentException( __( 'The EU regime needs the buyer\'s VAT number from another EU country on the order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$before = (string) $order->get_total();
		$regime = EuVatRegime::decide_for_order( $order, $choice );
		$order->save();
		EuVatRegime::apply_taxes( $order, $regime, true );
		$order->add_order_note(
			sprintf(
				/* translators: 1: regime, 2: user, 3: total before, 4: total after */
				__( '[BulCommerce] VAT regime set to "%1$s" by %2$s. Order total %3$s → %4$s.', 'bulcommerce' ),
				EuVatRegime::applies( $regime ) ? EuVatRegime::label( $regime ) : __( 'with Bulgarian VAT', 'bulcommerce' ),
				wp_get_current_user()->display_name,
				$before,
				(string) $order->get_total()
			)
		);
		$order->save();
		$this->set_flash( 'success', __( 'VAT regime changed.', 'bulcommerce' ) );
	}

	/** Annuls the document named in the request and returns the protocol. */
	private function annul( \WC_Order $order ): Document {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce of this action is checked in handle().
		$document = $this->repository()->find( absint( $_GET['document_id'] ?? 0 ) );
		$reason   = sanitize_text_field( wp_unslash( $_GET['reason'] ?? '' ) );
		$reissue  = ! empty( $_GET['reissue'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $document || $document->order_id !== $order->get_id() ) {
			throw new \InvalidArgumentException( __( 'The document to annul was not found on this order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		$result = $this->service()->annul( $document, $reason, $reissue );
		return $result['protocol'];
	}

	private function refund_credit( \WC_Order $order ): ?Document {
		$refund = wc_get_order( absint( $_GET['refund_id'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
		if ( ! $refund instanceof \WC_Order_Refund || $refund->get_parent_id() !== $order->get_id() ) {
			throw new \InvalidArgumentException( __( 'Refund not found for this order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- messages are escaped where they are displayed.
		}
		$rate = isset( $_GET['rate_bp'] ) ? absint( $_GET['rate_bp'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view parameters; access is checked separately.
		return $this->service()->issue_refund_credit_note( $order, $refund, $rate );
	}

	private function set_flash( string $type, string $message ): void {
		set_transient( 'bulcom_order_flash_' . get_current_user_id(), compact( 'type', 'message' ), 60 );
	}

	public function flash(): void {
		$flash = get_transient( 'bulcom_order_flash_' . get_current_user_id() );
		if ( ! is_array( $flash ) ) {
			return;
		}
		delete_transient( 'bulcom_order_flash_' . get_current_user_id() );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( 'error' === $flash['type'] ? 'error' : 'success' ), esc_html( $flash['message'] ) );
	}
}
