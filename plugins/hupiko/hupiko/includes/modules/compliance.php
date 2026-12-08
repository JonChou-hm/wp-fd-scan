<?php
defined( 'ABSPATH' ) || exit;

class Hupiko_Compliance {

	public static function init() {

		if ( is_admin() ) {
			add_action( 'woocommerce_admin_field_hupiko_editor', array( __CLASS__, 'render_editor_field' ) );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_compliance_preinfo_template', array( __CLASS__, 'sanitize_template' ), 10, 3 );
			add_filter( 'woocommerce_admin_settings_sanitize_option_hupiko_compliance_agreement_template', array( __CLASS__, 'sanitize_template' ), 10, 3 );
		}

		add_action( 'template_redirect', array( __CLASS__, 'document_page' ) );
		add_action( 'woocommerce_view_order', array( __CLASS__, 'account_documents' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'account_styles' ), 99999 );

		if ( ! self::any_doc_enabled() ) {
			return;
		}

		add_filter( 'woocommerce_checkout_show_terms', '__return_false' );

		add_action( 'woocommerce_review_order_before_submit', array( __CLASS__, 'checkout_checkboxes' ) );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_checkboxes' ) );

		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'snapshot_documents' ) );
		add_action( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_documents' ), 20, 4 );
		add_action( 'wc_ajax_hupiko_compliance_doc', array( __CLASS__, 'ajax_preview' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'checkout_assets' ) );
	}

	private static function any_doc_enabled() {
		return hupiko_on( 'hupiko_compliance_preinfo_enabled' ) || hupiko_on( 'hupiko_compliance_agreement_enabled' );
	}

	private static function allowed_template_html() {
		$link = array( 'href' => true, 'target' => true, 'rel' => true );
		return array(
			'p'          => array(),
			'br'         => array(),
			'hr'         => array(),
			'strong'     => array(),
			'b'          => array(),
			'em'         => array(),
			'i'          => array(),
			'u'          => array(),
			's'          => array(),
			'del'        => array(),
			'ul'         => array(),
			'ol'         => array(),
			'li'         => array(),
			'h2'         => array(),
			'h3'         => array(),
			'h4'         => array(),
			'blockquote' => array(),
			'a'          => $link,
			'table'      => array(),
			'thead'      => array(),
			'tbody'      => array(),
			'tr'         => array(),
			'th'         => array(),
			'td'         => array(),
		);
	}

	public static function render_editor_field( $value ) {
		?>
		<tr class="hupiko-field-stacked">
			<th scope="row" class="titledesc">
				<label for="<?php echo esc_attr( $value['id'] ); ?>"><?php echo esc_html( $value['title'] ); ?></label>
			</th>
			<td class="forminp" style="max-width:760px;">
				<?php
				wp_editor( $value['value'], $value['id'], array(
					'textarea_name' => $value['id'],
					'textarea_rows' => 16,
					'media_buttons' => false,
					'teeny'         => true,
					'quicktags'     => true,
					'editor_height' => 340,
					'tinymce'       => array(
						'toolbar1' => 'formatselect,bold,italic,underline,bullist,numlist,link,unlink,undo,redo',
						'toolbar2' => '',
						/* translators: TinyMCE block formats list; keep the "=p", "=h2" etc. parts unchanged. */
						'block_formats' => __( 'Paragraph=p;Heading 2=h2;Heading 3=h3;Heading 4=h4', 'hupiko' ),
					),
				) );
				if ( ! empty( $value['desc'] ) ) {
					echo '<p class="description">' . wp_kses_post( $value['desc'] ) . '</p>';
				}
				?>
			</td>
		</tr>
		<?php
	}

	public static function sanitize_template( $value, $option, $raw_value ) {
		return wp_kses( (string) $raw_value, self::allowed_template_html() );
	}

	public static function doc_titles() {
		return array(
			'preinfo'  => __( 'Preliminary Information Form', 'hupiko' ),
			'agreement' => __( 'Distance Sales Agreement', 'hupiko' ),
		);
	}

	public static function documents() {
		$docs = self::doc_titles();
		if ( ! hupiko_on( 'hupiko_compliance_preinfo_enabled' ) ) {
			unset( $docs['preinfo'] );
		}
		if ( ! hupiko_on( 'hupiko_compliance_agreement_enabled' ) ) {
			unset( $docs['agreement'] );
		}
		return $docs;
	}

	private static function doc_token( $order, $create = true ) {
		$token = (string) $order->get_meta( '_hupiko_doc_token' );
		if ( '' === $token && $create ) {
			$token = wp_generate_password( 24, false );
			$order->update_meta_data( '_hupiko_doc_token', $token );
			$order->save();
		}
		return $token;
	}

	public static function document_url( $order, $doc ) {
		return add_query_arg( array(
			'hupiko_doc' => $doc,
			'order'      => $order->get_id(),
			'key'        => self::doc_token( $order ),
		), home_url( '/' ) );
	}

	private static function checkbox_labels() {
		return array(
			/* translators: %s: linked document title (Preliminary Information Form). */
			'preinfo'  => _x( 'I have read and approve the %s.', 'preinfo consent checkbox', 'hupiko' ),
			/* translators: %s: linked document title (Distance Sales Agreement). */
			'agreement' => _x( 'I have read and approve the %s.', 'agreement consent checkbox', 'hupiko' ),
		);
	}

	private static function seller_tags() {
		return array(
			'{satici_unvan}'   => get_option( 'hupiko_compliance_seller_name', get_bloginfo( 'name' ) ),
			'{satici_adres}'   => get_option( 'hupiko_compliance_seller_address', '' ),
			'{satici_telefon}' => get_option( 'hupiko_compliance_seller_phone', '' ),
			'{satici_eposta}'  => get_option( 'hupiko_compliance_seller_email', get_option( 'admin_email' ) ),
			'{satici_mersis}'  => get_option( 'hupiko_compliance_seller_mersis', '' ),
			'{iade_suresi}'    => absint( get_option( 'hupiko_compliance_withdrawal_days', 14 ) ),
			'{site_adi}'       => get_bloginfo( 'name' ),
		);
	}

	private static function items_table( $rows ) {
		$html = '<table border="1" cellpadding="6" cellspacing="0" style="border-collapse:collapse;width:100%;">';
		$html .= '<tr><th align="left">' . esc_html__( 'Product', 'hupiko' ) . '</th><th align="center">' . esc_html__( 'Quantity', 'hupiko' ) . '</th><th align="right">' . esc_html__( 'Amount (VAT included)', 'hupiko' ) . '</th></tr>';
		foreach ( $rows as $row ) {
			$html .= sprintf(
				'<tr><td>%s</td><td align="center">%s</td><td align="right">%s</td></tr>',
				esc_html( $row[0] ),
				esc_html( $row[1] ),
				wp_kses_post( $row[2] )
			);
		}
		$html .= '</table>';
		return $html;
	}

	public static function order_tags( $order ) {
		$rows = array();
		foreach ( $order->get_items() as $item ) {
			$rows[] = array(
				$item->get_name(),
				$item->get_quantity(),
				wc_price( (float) $item->get_total() + (float) $item->get_total_tax(), array( 'currency' => $order->get_currency() ) ),
			);
		}

		$date = $order->get_date_created() ? wc_format_datetime( $order->get_date_created(), 'd.m.Y H:i' ) : date_i18n( 'd.m.Y H:i' );

		$invoice_type = $order->get_meta( '_billing_invoice_type' );

		return array_merge( self::seller_tags(), array(
			'{siparis_no}'      => $order->get_order_number(),
			'{siparis_tarihi}'  => $date,
			'{tarih}'           => $date,
			'{musteri_adi}'     => $order->get_formatted_billing_full_name(),
			'{musteri_eposta}'  => $order->get_billing_email(),
			'{musteri_telefon}' => $order->get_billing_phone(),
			'{fatura_adresi}'   => $order->get_formatted_billing_address( '-' ),
			'{teslimat_adresi}' => $order->get_formatted_shipping_address( $order->get_formatted_billing_address( '-' ) ),
			'{fatura_tipi}'     => $invoice_type ? ( 'kurumsal' === $invoice_type ? __( 'Corporate', 'hupiko' ) : __( 'Individual', 'hupiko' ) ) : '-',
			'{firma_adi}'       => $order->get_billing_company() ? $order->get_billing_company() : '-',
			'{vergi_no}'        => $order->get_meta( '_billing_tax_number' ) ? $order->get_meta( '_billing_tax_number' ) : '-',
			'{vergi_dairesi}'   => $order->get_meta( '_billing_tax_office' ) ? $order->get_meta( '_billing_tax_office' ) : '-',
			'{urun_listesi}'    => self::items_table( $rows ),
			'{kargo_tutari}'    => wc_price( $order->get_shipping_total(), array( 'currency' => $order->get_currency() ) ),
			'{toplam}'          => $order->get_formatted_order_total(),
			'{odeme_yontemi}'   => $order->get_payment_method_title(),
		) );
	}

	public static function cart_tags( $posted = array() ) {
		$cart = WC()->cart;
		$rows = array();

		if ( $cart ) {
			foreach ( $cart->get_cart() as $cart_item ) {
				$product = $cart_item['data'];
				if ( ! $product ) {
					continue;
				}
				$rows[] = array(
					$product->get_name(),
					$cart_item['quantity'],
					wc_price( $cart_item['line_total'] + $cart_item['line_tax'] ),
				);
			}
		}

		$user = wp_get_current_user();

		$name          = self::posted_full_name( $posted, $user );
		$phone         = self::posted_value( $posted, 'billing_phone' );
		$billing_addr  = self::posted_address( $posted, 'billing' );
		$shipping_addr = self::posted_address( $posted, 'shipping' );
		$company       = self::posted_value( $posted, 'billing_company' );

		return array_merge( self::seller_tags(), array(
			'{siparis_no}'      => __( '(assigned when the order is created)', 'hupiko' ),
			'{siparis_tarihi}'  => date_i18n( 'd.m.Y H:i' ),
			'{tarih}'           => date_i18n( 'd.m.Y H:i' ),
			'{musteri_adi}'     => '' !== $name ? $name : '-',
			'{musteri_eposta}'  => self::posted_value( $posted, 'billing_email' ) ?: ( $user->exists() ? $user->user_email : '-' ),
			'{musteri_telefon}' => '' !== $phone ? $phone : '-',
			'{fatura_adresi}'   => '' !== $billing_addr ? $billing_addr : '-',
			'{teslimat_adresi}' => '' !== $shipping_addr ? $shipping_addr : ( '' !== $billing_addr ? $billing_addr : '-' ),
			'{fatura_tipi}'     => '-',
			'{firma_adi}'       => '' !== $company ? $company : '-',
			'{vergi_no}'        => '-',
			'{vergi_dairesi}'   => '-',
			'{urun_listesi}'    => self::items_table( $rows ),
			'{kargo_tutari}'    => $cart ? wc_price( $cart->get_shipping_total() ) : '-',
			'{toplam}'          => $cart ? $cart->get_total() : '-',
			'{odeme_yontemi}'   => '-',
		) );
	}

	private static function posted_value( $posted, $key ) {
		return isset( $posted[ $key ] ) && is_scalar( $posted[ $key ] ) ? sanitize_text_field( (string) $posted[ $key ] ) : '';
	}

	private static function posted_full_name( $posted, $user ) {
		$name = trim( self::posted_value( $posted, 'billing_first_name' ) . ' ' . self::posted_value( $posted, 'billing_last_name' ) );
		if ( '' === $name && $user->exists() ) {
			$name = trim( (string) $user->billing_first_name . ' ' . (string) $user->billing_last_name );
			if ( '' === $name ) {
				$name = trim( (string) $user->first_name . ' ' . (string) $user->last_name );
			}
		}
		return $name;
	}

	private static function posted_address( $posted, $type ) {
		$addr = array();
		foreach ( array( 'first_name', 'last_name', 'company', 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' ) as $f ) {
			$addr[ $f ] = self::posted_value( $posted, $type . '_' . $f );
		}
		if ( '' === $addr['address_1'] && '' === $addr['city'] && '' === $addr['state'] ) {
			return '';
		}

		if ( '' !== $addr['country'] && '' !== $addr['state'] ) {
			$states = WC()->countries->get_states( $addr['country'] );
			if ( isset( $states[ $addr['state'] ] ) ) {
				$addr['state'] = $states[ $addr['state'] ];
			}
		}
		return WC()->countries->get_formatted_address( $addr, ', ' );
	}

	public static function render( $doc, $tags ) {
		$template = get_option( 'hupiko_compliance_' . $doc . '_template' );
		if ( ! $template ) {
			$template = self::default_template( $doc );
		}
		return wp_kses_post( wpautop( str_replace( array_keys( $tags ), array_map( 'strval', array_values( $tags ) ), $template ) ) );
	}

	public static function checkout_assets() {
		if ( ! is_checkout() || ! self::any_doc_enabled() ) {
			return;
		}

		$css = '@keyframes hupiko-comp-fade{from{opacity:0}to{opacity:1}}'
			. '@keyframes hupiko-comp-pop{from{opacity:0;transform:translate(-50%,-46%) scale(.97)}to{opacity:1;transform:translate(-50%,-50%)}}'
			. '@keyframes hupiko-comp-fadeout{from{opacity:1}to{opacity:0}}'
			. '.hupiko-compliance-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:99998;animation:hupiko-comp-fade .2s ease;}'
			. '.hupiko-compliance-modal{display:none;position:fixed;top:50%;left:50%;transform:translate(-50%,-50%);background:#fff;color:#333333;max-width:720px;width:92%;max-height:80vh;overflow:auto;padding:24px;z-index:99999;border-radius:6px;animation:hupiko-comp-pop .24s cubic-bezier(.2,.8,.3,1);}'
			. '.hupiko-compliance-overlay.hupiko-comp-closing,.hupiko-compliance-modal.hupiko-comp-closing{animation:hupiko-comp-fadeout .17s ease forwards;}'
			. '@media (prefers-reduced-motion:reduce){.hupiko-compliance-overlay,.hupiko-compliance-modal{animation-duration:.01ms !important;}}'
			. '.hupiko-compliance-modal .hupiko-compliance-close{float:right;cursor:pointer;font-size:22px;line-height:1;border:none;background:none;}'
			. '.hupiko-compliance-checkbox{margin:8px 0;}';
		wp_register_style( 'hupiko-compliance', false, array(), HUPIKO_VERSION );
		wp_enqueue_style( 'hupiko-compliance' );
		wp_add_inline_style( 'hupiko-compliance', $css );

		$ajax_url  = class_exists( 'WC_AJAX' ) ? WC_AJAX::get_endpoint( 'hupiko_compliance_doc' ) : '';
		$close_btn = '<button type="button" class="hupiko-compliance-close" aria-label="' . esc_js( __( 'Close', 'hupiko' ) ) . '">×</button>';
		$js = "(function(){"
			. "var AJAX=" . wp_json_encode( $ajax_url ) . ";"
			. "var CLOSE=" . wp_json_encode( $close_btn ) . ";"
			. "var LOADING=" . wp_json_encode( '<p>' . esc_html__( 'Loading…', 'hupiko' ) . '</p>' ) . ";"
			. "var ERR=" . wp_json_encode( $close_btn . '<p>' . esc_html__( 'The document could not be loaded. Please check your connection and try again.', 'hupiko' ) . '</p>' ) . ";"
			. "var overlay=document.createElement('div');overlay.className='hupiko-compliance-overlay';"
			. "var modal=document.createElement('div');modal.className='hupiko-compliance-modal';"
			. "document.addEventListener('DOMContentLoaded',function(){document.body.appendChild(overlay);document.body.appendChild(modal);});"

			. "var closeT;"
			. "function close(){overlay.classList.add('hupiko-comp-closing');modal.classList.add('hupiko-comp-closing');clearTimeout(closeT);closeT=setTimeout(function(){overlay.style.display='none';modal.style.display='none';overlay.classList.remove('hupiko-comp-closing');modal.classList.remove('hupiko-comp-closing');},170);}"
			. "overlay.addEventListener('click',close);"

			. "function formBody(){"
			. "var f=document.querySelector('form.checkout')||document.querySelector('form[name=\"checkout\"]')||document.querySelector('form.woocommerce-checkout');"
			. "return f?new URLSearchParams(new FormData(f)):new URLSearchParams();}"
			. "document.addEventListener('click',function(e){"
			. "if(e.target.closest('.hupiko-compliance-close')){e.preventDefault();close();return;}"
			. "var link=e.target.closest('.hupiko-compliance-link');"
			. "if(!link){return;}"
			. "e.preventDefault();clearTimeout(closeT);overlay.classList.remove('hupiko-comp-closing');modal.classList.remove('hupiko-comp-closing');"
			. "modal.innerHTML=LOADING;overlay.style.display='block';modal.style.display='block';"

			. "var ctrl=new AbortController();var timer=setTimeout(function(){ctrl.abort();},20000);"
			. "fetch(AJAX+'&doc='+encodeURIComponent(link.dataset.doc),{method:'POST',body:formBody(),credentials:'same-origin',signal:ctrl.signal})"
			. ".then(function(r){if(!r.ok){throw new Error(r.status);}return r.text();})"
			. ".then(function(html){clearTimeout(timer);modal.innerHTML=CLOSE+html;})"
			. ".catch(function(){clearTimeout(timer);modal.innerHTML=ERR;});"
			. "});"

			. "var st={};"
			. "document.addEventListener('change',function(e){"
			. "if(e.target&&e.target.name&&0===e.target.name.indexOf('hupiko_compliance_')){st[e.target.name]=e.target.checked;}"
			. "});"
			. "if(window.jQuery){jQuery(document.body).on('updated_checkout',function(){"
			. "Object.keys(st).forEach(function(n){var el=document.querySelector('input[name=\"'+n+'\"]');if(el){el.checked=st[n];}});"
			. "});}"
			. "})();";
		wp_register_script( 'hupiko-compliance', false, array( 'jquery' ), HUPIKO_VERSION, true );
		wp_enqueue_script( 'hupiko-compliance' );
		wp_add_inline_script( 'hupiko-compliance', $js );
	}

	public static function checkout_checkboxes() {
		$labels     = self::checkbox_labels();
		$prechecked = hupiko_on( 'hupiko_compliance_consent_prechecked' );
		foreach ( self::documents() as $key => $title ) {
			?>
			<p class="form-row hupiko-compliance-checkbox validate-required">
				<label class="woocommerce-form__label woocommerce-form__label-for-checkbox checkbox">
					<input type="checkbox" class="woocommerce-form__input woocommerce-form__input-checkbox input-checkbox" name="hupiko_compliance_<?php echo esc_attr( $key ); ?>" value="1" <?php checked( $prechecked ); ?>>
					<span>
						<?php
						printf(
							esc_html( $labels[ $key ] ),
							'<a href="#" class="hupiko-compliance-link" data-doc="' . esc_attr( $key ) . '">' . esc_html( $title ) . '</a>'
						);
						?>
					</span>
					<abbr class="required" title="<?php echo esc_attr__( 'required', 'hupiko' ); ?>">*</abbr>
				</label>
			</p>
			<?php
		}
	}

	public static function validate_checkboxes() {
		foreach ( self::documents() as $key => $title ) {
			if ( empty( $_POST[ 'hupiko_compliance_' . $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- woocommerce_checkout_process runs after WC verifies the woocommerce-process-checkout nonce.
				/* translators: %s: document title. */
				wc_add_notice( sprintf( __( 'Please read and approve the <strong>%s</strong> document.', 'hupiko' ), esc_html( $title ) ), 'error' );
			}
		}
	}

	public static function ajax_preview() {
		$doc  = isset( $_GET['doc'] ) ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview, no state change.
		$docs = self::documents();

		if ( ! isset( $docs[ $doc ] ) ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}

		$posted = map_deep( wp_unslash( (array) $_POST ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only preview of the requester's own form data, nothing is stored.

		echo '<h3>' . esc_html( $docs[ $doc ] ) . '</h3>';
		echo wp_kses_post( self::render( $doc, self::cart_tags( $posted ) ) );
		exit;
	}

	public static function snapshot_documents( $order ) {
		foreach ( self::documents() as $key => $title ) {
			$order->update_meta_data( '_hupiko_compliance_' . $key, self::render( $key, self::order_tags( $order ) ) );
			$order->update_meta_data( '_hupiko_compliance_' . $key . '_consent', current_time( 'mysql' ) );
		}

		if ( '' === (string) $order->get_meta( '_hupiko_doc_token' ) ) {
			$order->update_meta_data( '_hupiko_doc_token', wp_generate_password( 24, false ) );
		}

		$order->save();
	}

	public static function email_documents( $order, $sent_to_admin, $plain_text, $email ) {
		if ( $sent_to_admin || ! $order ) {
			return;
		}

		$allowed_emails = array( 'customer_on_hold_order', 'customer_processing_order', 'customer_completed_order', 'customer_invoice' );
		if ( ! $email || ! in_array( $email->id, $allowed_emails, true ) ) {
			return;
		}

		$full_text = 'full' === get_option( 'hupiko_compliance_email_mode', 'link' );
		$printed_heading = false;

		foreach ( self::doc_titles() as $key => $title ) {
			$html = $order->get_meta( '_hupiko_compliance_' . $key );
			if ( ! $html ) {
				continue;
			}

			if ( $full_text ) {
				if ( $plain_text ) {
					echo "\n\n==== " . esc_html( $title ) . " ====\n\n";
					echo esc_html( wp_strip_all_tags( $html ) ) . "\n";
				} else {
					echo '<h2 style="margin-top:32px;">' . esc_html( $title ) . '</h2>';
					echo '<div style="font-size:12px;color:#444;">' . wp_kses_post( $html ) . '</div>';
				}
				continue;
			}

			$url = self::document_url( $order, $key );

			if ( $plain_text ) {
				if ( ! $printed_heading ) {
					echo "\n\n" . esc_html__( 'Your contract documents:', 'hupiko' ) . "\n";
					$printed_heading = true;
				}
				echo '- ' . esc_html( $title ) . ': ' . esc_url_raw( $url ) . "\n";
			} else {
				if ( ! $printed_heading ) {

					echo '<p style="margin:24px 0 2px;font-size:13px;font-weight:600;color:#333;">' . esc_html__( 'Your Contract Documents', 'hupiko' ) . '</p>'
						. '<p style="margin:0 0 8px;color:#777;font-size:12px;">' . esc_html__( 'You can view and print the documents you approved for your order.', 'hupiko' ) . '</p>'
						. '<p style="margin:0 0 16px;">';
					$printed_heading = true;
				}
				printf(
					'<a href="%s" style="display:inline-block;padding:6px 12px;margin:0 6px 6px 0;background:#f2f2f2;border:1px solid #ddd;border-radius:4px;color:#333;text-decoration:none;font-size:12px;">%s &rarr;</a>',
					esc_url( $url ),
					esc_html( $title )
				);
			}
		}

		if ( $printed_heading && ! $plain_text && ! $full_text ) {
			echo '</p>';
		}
	}

	public static function document_page() {

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only document view, access is checked with the order key / document token.
		if ( ! isset( $_GET['hupiko_doc'] ) ) {
			return;
		}

		$doc      = sanitize_key( wp_unslash( $_GET['hupiko_doc'] ) );
		$order_id = isset( $_GET['order'] ) ? absint( wp_unslash( $_GET['order'] ) ) : 0;
		$key      = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$titles   = self::doc_titles();

		$order = $order_id ? wc_get_order( $order_id ) : false;
		$token = $order ? self::doc_token( $order, false ) : '';

		if ( ! isset( $titles[ $doc ] ) || ! $order || ! $key || '' === $token || ! hash_equals( $token, $key ) ) {
			wp_die( esc_html__( 'Document not found or the link is invalid.', 'hupiko' ), esc_html__( 'Document', 'hupiko' ), array( 'response' => 404 ) );
		}

		$html = $order->get_meta( '_hupiko_compliance_' . $doc );
		if ( ! $html ) {
			wp_die( esc_html__( 'No document record was found for this order.', 'hupiko' ), esc_html__( 'Document', 'hupiko' ), array( 'response' => 404 ) );
		}

		$onay = $order->get_meta( '_hupiko_compliance_' . $doc . '_consent' );

		status_header( 200 );
		nocache_headers();
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {

			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- standard constant read by page cache plugins.
		}
		header( 'Content-Type: text/html; charset=utf-8' );
		?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php /* translators: 1: document title, 2: order number. */ echo esc_html( sprintf( __( '%1$s - Order #%2$s', 'hupiko' ), $titles[ $doc ], $order->get_order_number() ) ); ?></title>
<?php
wp_register_style( 'hupiko-compliance-doc', HUPIKO_URL . 'assets/compliance-doc.css', array(), HUPIKO_VERSION );
wp_print_styles( 'hupiko-compliance-doc' );
?>
</head>
<body>
	<div class="hupiko-doc-toolbar">
		<button type="button" onclick="window.print()"><?php echo esc_html__( 'Print / Save as PDF', 'hupiko' ); ?></button>
	</div>
	<div class="hupiko-doc">
		<div class="hupiko-doc-meta">
			<?php
			/* translators: 1: site name, 2: order number. */
			printf( esc_html__( '%1$s - Order #%2$s', 'hupiko' ), esc_html( get_bloginfo( 'name' ) ), esc_html( $order->get_order_number() ) );
			?>
			<?php if ( $onay ) : ?>
				<?php
				/* translators: %s: electronic consent timestamp. */
				printf( esc_html__( '- Electronic approval date: %s', 'hupiko' ), esc_html( $onay ) );
				?>
			<?php endif; ?>
		</div>
		<?php echo wp_kses_post( $html ); ?>
	</div>
</body>
</html>
		<?php
		exit;
	}

	private static function enqueue_account_style() {
		wp_enqueue_style( 'hupiko-compliance', HUPIKO_URL . 'assets/compliance.css', array(), HUPIKO_VERSION );
	}

	public static function account_styles() {
		if ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'view-order' ) ) {
			self::enqueue_account_style();
		}
	}

	public static function account_documents( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		foreach ( self::doc_titles() as $key => $title ) {
			$html = $order->get_meta( '_hupiko_compliance_' . $key );
			if ( ! $html ) {
				continue;
			}

			self::enqueue_account_style();
			echo '<details class="hupiko-compliance-doc"><summary>' . esc_html( $title ) . '</summary>';
			echo '<div>' . wp_kses_post( $html ) . '</div>';
			echo '<p><a href="' . esc_url( self::document_url( $order, $key ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Printable view / PDF', 'hupiko' ) . ' &rarr;</a></p>';
			echo '</details>';
		}
	}

	public static function default_template( $doc ) {
		if ( 'preinfo' === $doc ) {
			return '<h3>ÖN BİLGİLENDİRME FORMU</h3>
<p>İşbu Ön Bilgilendirme Formu, 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği uyarınca, siparişinizi onaylamadan önce sizi bilgilendirmek amacıyla düzenlenmiştir.</p>
<p><strong>1. SATICI BİLGİLERİ</strong><br>
Unvan: {satici_unvan}<br>
Adres: {satici_adres}<br>
Telefon: {satici_telefon}<br>
E-posta: {satici_eposta}<br>
MERSİS No: {satici_mersis}</p>
<p><strong>2. ALICI BİLGİLERİ</strong><br>
Ad Soyad: {musteri_adi}<br>
E-posta: {musteri_eposta}<br>
Telefon: {musteri_telefon}<br>
Teslimat Adresi: {teslimat_adresi}<br>
Fatura Adresi: {fatura_adresi}</p>
<p><strong>3. SÖZLEŞME KONUSU ÜRÜN/HİZMET, TEMEL NİTELİKLERİ VE FİYATI</strong><br>
Sözleşme konusu ürün/hizmetin türü, miktarı ve tüm vergiler dahil satış fiyatı aşağıda belirtilmiştir.</p>
{urun_listesi}
<p>Kargo Ücreti: {kargo_tutari}<br>
<strong>Genel Toplam (KDV dahil): {toplam}</strong><br>
Ödeme Yöntemi: {odeme_yontemi}</p>
<p><strong>4. TESLİMAT VE İFA</strong><br>
Ürünler, yasal 30 (otuz) günlük süreyi aşmamak kaydıyla anlaşmalı kargo firması aracılığıyla ALICI\'nın yukarıda belirttiği teslimat adresine teslim edilir. Teslimat masrafları, kampanya koşullarında aksi belirtilmedikçe ALICI\'ya aittir. ALICI, ürünü teslim aldığında dış ambalajını kontrol etmek; hasarlı olması halinde kargo firması yetkilisine tutanak tutturarak ürünü teslim almamakla yükümlüdür.</p>
<p><strong>5. CAYMA HAKKI</strong><br>
ALICI, ürünün kendisine veya gösterdiği adresteki kişiye tesliminden itibaren {iade_suresi} gün içinde hiçbir gerekçe göstermeksizin ve cezai şart ödemeksizin sözleşmeden cayma hakkına sahiptir. Cayma hakkının kullanılması için bu süre içinde SATICI\'ya yukarıdaki iletişim kanallarından bildirimde bulunulması yeterlidir. Cayma bildiriminin SATICI\'ya ulaşmasından itibaren 14 (on dört) gün içinde ürün bedeli, ALICI\'nın ödeme yaptığı yöntemle ve masrafsız olarak iade edilir. İade edilecek ürünün faturası, kutusu, ambalajı ve varsa standart aksesuarları ile birlikte eksiksiz ve hasarsız gönderilmesi gerekir.</p>
<p><strong>6. CAYMA HAKKININ KULLANILAMAYACAĞI HALLER</strong><br>
Mesafeli Sözleşmeler Yönetmeliği\'nin 15. maddesi gereğince; ALICI\'nın istekleri doğrultusunda hazırlanan kişiye özel ürünlerde, çabuk bozulabilen veya son kullanma tarihi geçebilecek ürünlerde, tesliminden sonra ambalajı açılmış olup sağlık ve hijyen açısından iadesi uygun olmayan ürünlerde, ambalajı açılmış kitap, dijital içerik ve bilgisayar sarf malzemelerinde ve Yönetmelikte sayılan diğer hallerde cayma hakkı kullanılamaz.</p>
<p><strong>7. UYUŞMAZLIK DURUMUNDA BAŞVURU</strong><br>
ALICI, şikayet ve itirazlarını, Ticaret Bakanlığı\'nca her yıl ilan edilen parasal sınırlar dahilinde yerleşim yerindeki veya işlemin yapıldığı yerdeki Tüketici Hakem Heyetine ya da Tüketici Mahkemesine yapabilir.</p>
<p>Tarih: {tarih} - Sipariş No: {siparis_no}</p>';
		}

		return '<h3>MESAFELİ SATIŞ SÖZLEŞMESİ</h3>
<p>İşbu Mesafeli Satış Sözleşmesi ("Sözleşme"), 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği hükümleri uyarınca, aşağıda bilgileri yer alan taraflar arasında elektronik ortamda kurulmuştur.</p>
<p><strong>MADDE 1 - TARAFLAR</strong></p>
<p><strong>SATICI</strong><br>
Unvan: {satici_unvan}<br>
Adres: {satici_adres}<br>
Telefon: {satici_telefon}<br>
E-posta: {satici_eposta}<br>
MERSİS No: {satici_mersis}</p>
<p><strong>ALICI</strong><br>
Ad Soyad: {musteri_adi}<br>
E-posta: {musteri_eposta}<br>
Telefon: {musteri_telefon}<br>
Teslimat Adresi: {teslimat_adresi}<br>
Fatura Adresi: {fatura_adresi}</p>
<p><strong>MADDE 2 - KONU</strong><br>
İşbu Sözleşmenin konusu, ALICI\'nın {site_adi} internet sitesinden elektronik ortamda siparişini verdiği, aşağıda nitelikleri ve satış fiyatı belirtilen ürün/ürünlerin satışı ve teslimi ile ilgili olarak tarafların hak ve yükümlülüklerinin, 6502 sayılı Tüketicinin Korunması Hakkında Kanun ve Mesafeli Sözleşmeler Yönetmeliği hükümleri gereğince belirlenmesidir.</p>
<p><strong>MADDE 3 - SÖZLEŞME KONUSU ÜRÜN, FİYAT VE ÖDEME</strong><br>
Sözleşme konusu ürün/ürünlerin türü, miktarı ve tüm vergiler dahil satış bedeli aşağıda belirtilmiştir. Ürün bedeli, kargo ücreti ve ödeme şekli aşağıdaki gibidir.</p>
{urun_listesi}
<p>Kargo Ücreti: {kargo_tutari}<br>
<strong>Genel Toplam (KDV dahil): {toplam}</strong><br>
Ödeme Yöntemi: {odeme_yontemi}</p>
<p><strong>MADDE 4 - GENEL HÜKÜMLER</strong></p>
<p>4.1. ALICI, {site_adi} internet sitesinde sözleşme konusu ürünün temel nitelikleri, satış fiyatı, ödeme şekli ve teslimata ilişkin ön bilgileri okuyup bilgi sahibi olduğunu ve elektronik ortamda gerekli teyidi verdiğini kabul ve beyan eder.</p>
<p>4.2. SATICI, sözleşme konusu ürünü sağlam, eksiksiz ve siparişte belirtilen niteliklere uygun olarak teslim etmekle yükümlüdür.</p>
<p>4.3. Sözleşme konusu ürün, yasal 30 (otuz) günlük süreyi aşmamak koşuluyla, ALICI\'nın yukarıda belirttiği teslimat adresine anlaşmalı kargo firması aracılığıyla teslim edilir. Peşin satışlarda teslimattan önce ürün bedelinin ödenmesi gerekir.</p>
<p>4.4. Teslimat masrafları, kampanya koşullarında aksi belirtilmedikçe ALICI\'ya aittir.</p>
<p>4.5. Ürünün, ALICI\'dan başka bir kişi/kuruluşa teslim edileceği hallerde, teslim edilecek kişinin teslimatı kabul etmemesinden SATICI sorumlu tutulamaz.</p>
<p>4.6. ALICI, ürünü teslim aldığı anda kontrol etmek; hasarlı veya ayıplı olması halinde kargo firması yetkilisine tutanak tutturarak ürünü teslim almamakla yükümlüdür. Aksi halde ürün sağlam ve hasarsız kabul edilir.</p>
<p>4.7. Herhangi bir nedenle ürün bedeli ödenmez veya banka kayıtlarında iptal edilirse, SATICI ürünü teslim yükümlülüğünden kurtulmuş sayılır.</p>
<p><strong>MADDE 5 - CAYMA HAKKI</strong></p>
<p>5.1. ALICI, sözleşme konusu ürünün kendisine veya gösterdiği adresteki kişiye tesliminden itibaren {iade_suresi} gün içinde hiçbir gerekçe göstermeksizin ve cezai şart ödemeksizin sözleşmeden cayma hakkına sahiptir.</p>
<p>5.2. Cayma hakkının kullanılması için bu süre içinde SATICI\'ya yukarıdaki iletişim kanallarından yazılı olarak bildirimde bulunulması yeterlidir.</p>
<p>5.3. Cayma bildiriminin SATICI\'ya ulaşmasından itibaren 14 (on dört) gün içinde ürün bedeli, ALICI\'nın ödeme yaptığı yöntemle ve masrafsız olarak iade edilir.</p>
<p>5.4. Cayma hakkı kapsamındaki iadelerde ürün; faturası, kutusu, ambalajı ve varsa standart aksesuarları ile birlikte eksiksiz ve hasarsız olarak, cayma bildiriminden itibaren 10 (on) gün içinde SATICI\'nın anlaşmalı kargo firması aracılığıyla gönderilmelidir. Bu durumda iade kargo masrafı ALICI\'ya yüklenmez.</p>
<p>5.5. Cayma hakkının kullanılması halinde, varsa ürüne bağlı yan sözleşmeler de kendiliğinden ve masrafsız olarak sona erer.</p>
<p><strong>MADDE 6 - CAYMA HAKKININ KULLANILAMAYACAĞI ÜRÜNLER</strong><br>
Mesafeli Sözleşmeler Yönetmeliği\'nin 15. maddesi uyarınca aşağıdaki ürün ve hizmetlerde cayma hakkı kullanılamaz:</p>
<ul>
<li>Fiyatı finansal piyasalardaki dalgalanmalara bağlı olan ve SATICI\'nın kontrolünde olmayan ürünler,</li>
<li>ALICI\'nın istekleri veya kişisel ihtiyaçları doğrultusunda hazırlanan kişiye özel ürünler,</li>
<li>Çabuk bozulabilen veya son kullanma tarihi geçebilecek ürünler,</li>
<li>Tesliminden sonra ambalaj, bant, mühür veya paket gibi koruyucu unsurları açılmış olan; sağlık ve hijyen açısından iadesi uygun olmayan ürünler,</li>
<li>Teslimden sonra başka ürünlerle karışan ve doğası gereği ayrıştırılması mümkün olmayan ürünler,</li>
<li>Ambalajı açılmış kitap, dijital içerik ve bilgisayar sarf malzemeleri,</li>
<li>Abonelik sözleşmesi kapsamında sağlananlar dışındaki süreli yayınlar,</li>
<li>Elektronik ortamda anında ifa edilen hizmetler ve ALICI\'ya anında teslim edilen gayrimaddi mallar,</li>
<li>ALICI\'nın onayı ile ifasına başlanan hizmetler.</li>
</ul>
<p><strong>MADDE 7 - MÜCBİR SEBEP</strong><br>
Sözleşmenin kurulduğu tarihte var olmayan, öngörülemeyen ve tarafların kontrolü dışında gelişen (doğal afet, savaş, grev, salgın, altyapı ve internet arızaları vb.) durumlar nedeniyle taraflar yükümlülüklerini yerine getiremezse sorumlu tutulamaz. Bu hallerde ALICI\'nın; siparişi iptal etme, teslimat süresinin engelleyici durumun sonuna kadar ertelenmesini talep etme veya sözleşmeden cayma hakları saklıdır. Mücbir sebep 10 (on) günden fazla sürerse taraflardan her biri sözleşmeyi tek taraflı feshedebilir; bu durumda tahsil edilmiş bedel ALICI\'ya iade edilir.</p>
<p><strong>MADDE 8 - UYUŞMAZLIKLARIN ÇÖZÜMÜ</strong><br>
İşbu Sözleşmeden doğabilecek uyuşmazlıklarda, Ticaret Bakanlığı\'nca her yıl ilan edilen parasal sınırlar dahilinde ALICI\'nın veya SATICI\'nın yerleşim yerindeki Tüketici Hakem Heyetleri; bu sınırların üzerindeki uyuşmazlıklarda ise Tüketici Mahkemeleri yetkilidir.</p>
<p><strong>MADDE 9 - YÜRÜRLÜK</strong><br>
9 (dokuz) maddeden oluşan işbu Sözleşme, ALICI tarafından elektronik ortamda okunup kabul edildikten sonra siparişin tamamlanması ile yürürlüğe girmiştir.<br>
Tarih: {tarih} - Sipariş No: {siparis_no}</p>';
	}

	private static function template_fields() {
		return array(
			array(
				'title'   => __( 'Preliminary Information Form template', 'hupiko' ),
				'desc'    => __( 'Curly-brace tags are filled with the order\'s real details.', 'hupiko' ),
				'hupiko_more' => __( 'Curly-brace tags ({musteri_adi}, {urun_listesi}…) are automatically filled with order data. The tag list is at the bottom of the page.', 'hupiko' ),
				'id'       => 'hupiko_compliance_preinfo_template',
				'type'     => 'hupiko_editor',
				'default'  => self::default_template( 'preinfo' ),
				'autoload' => false,
			),
			array(
				'title'   => __( 'Distance Sales Agreement template', 'hupiko' ),
				'desc'    => __( 'Curly-brace tags are filled with the order\'s real details.', 'hupiko' ),
				'hupiko_more' => __( 'Curly-brace tags ({musteri_adi}, {urun_listesi}…) are automatically filled with order data. The tag list is at the bottom of the page.', 'hupiko' ),
				'id'       => 'hupiko_compliance_agreement_template',
				'type'     => 'hupiko_editor',
				'default'  => self::default_template( 'agreement' ),
				'autoload' => false,
			),
		);
	}

	public static function settings_fields() {

		if ( 'templates' === Hupiko_Settings::current_section() ) {
			return array_merge( array(
				array(
					'title' => __( 'Document Templates', 'hupiko' ),
					'type'  => 'title',
					'desc'  => __( 'Curly-brace tags are automatically filled with order data; the tag list is at the bottom of the page. <strong>Warning:</strong> The default templates are examples - review them with your legal counsel before going live.', 'hupiko' ),
					'id'    => 'hupiko_compliance_templates_section',
				),
			), self::template_fields(), array(
				array( 'type' => 'sectionend', 'id' => 'hupiko_compliance_templates_section' ),
			) );
		}

		$requires_doc = 'hupiko_compliance_preinfo_enabled hupiko_compliance_agreement_enabled';

		return array_merge( array(
			array(
				'title' => __( 'Turkey E-Commerce Compliance Documents', 'hupiko' ),
				'type'  => 'title',
				'desc'  => Hupiko_Settings::flow_notice() . __( 'The Preliminary Information Form and Distance Sales Agreement are presented for approval on the checkout page; filled copies are saved to the order at the time of purchase and added to customer emails and My Account &gt; Order details.<br><strong>Warning:</strong> The default templates are examples - review them with your legal counsel before going live.', 'hupiko' ),
				'id'    => 'hupiko_compliance_section',
				'hupiko_preview' => 'compliance.webp',
			),
			array(
				'title'   => __( 'Preliminary Information Form', 'hupiko' ),
				'desc'     => __( 'Show consent checkbox', 'hupiko' ),
				'desc_tip' => __( 'Approval of the Preliminary Information Form is requested on the checkout page; the customer can preview the document by clicking the link.', 'hupiko' ),
				'id'      => 'hupiko_compliance_preinfo_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'   => __( 'Distance Sales Agreement', 'hupiko' ),
				'desc'     => __( 'Show consent checkbox', 'hupiko' ),
				'desc_tip' => __( 'Approval of the Distance Sales Agreement is requested on the checkout page; the customer can preview the document by clicking the link.', 'hupiko' ),
				'id'      => 'hupiko_compliance_agreement_enabled',
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'    => __( 'Consent checkboxes checked by default', 'hupiko' ),
				'desc'     => __( 'Show the checkboxes pre-checked on the checkout page', 'hupiko' ),
				'desc_tip' => __( 'When on, the approval boxes come already ticked and the customer only unticks them to object.', 'hupiko' ),
				'hupiko_more' => __( '<strong>Warning:</strong> pre-ticked consent is legally disputed; leaving them unticked (active consent) is the safer choice.', 'hupiko' ),
				'id'       => 'hupiko_compliance_consent_prechecked',
				'type'     => 'checkbox',
				'default'  => 'no',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'    => __( 'Seller name', 'hupiko' ),
				'desc'     => __( 'The official business name shown as the seller in the agreements.', 'hupiko' ),
				'hupiko_more' => __( 'The official business/company name shown as the seller in the agreement and the preliminary information form. It is the value of the {satici_unvan} tag. E.g. Mini Holding Inc. If left empty, the site name is used.', 'hupiko' ),
				'desc_tip' => false,
				'id'      => 'hupiko_compliance_seller_name',
				'type'    => 'text',
				'css'     => 'min-width:400px;',
				'default' => '',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'   => __( 'Seller address', 'hupiko' ),
				'id'      => 'hupiko_compliance_seller_address',
				'type'    => 'textarea',
				'css'     => 'min-width:400px;height:60px;',
				'default' => '',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'   => __( 'Seller phone', 'hupiko' ),
				'id'      => 'hupiko_compliance_seller_phone',
				'type'    => 'text',
				'default' => '',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'   => __( 'Seller email', 'hupiko' ),
				'id'      => 'hupiko_compliance_seller_email',
				'type'    => 'email',
				'default' => '',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'    => __( 'MERSIS number', 'hupiko' ),
				'desc'     => __( 'The 16-digit number assigned to businesses registered in the trade registry.', 'hupiko' ),
				'hupiko_more' => __( 'It appears as {satici_mersis} in the agreement and the preliminary information form. E.g. 0123456789000015. If you are a sole proprietor without a MERSIS number, you can leave it empty.', 'hupiko' ),
				'desc_tip' => false,
				'id'      => 'hupiko_compliance_seller_mersis',
				'type'    => 'text',
				'default' => '',
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'             => __( 'Withdrawal period (days)', 'hupiko' ),
				'desc'              => __( 'The number of days within which the customer can return the product without giving a reason after receiving it.', 'hupiko' ),
				'hupiko_more'       => __( 'It appears as {iade_suresi} in the documents. By law it must be at least 14 days; e.g. enter 30 to extend it in the customer\'s favor.', 'hupiko' ),
				'desc_tip'          => false,
				'id'                => 'hupiko_compliance_withdrawal_days',
				'type'              => 'number',
				'default'           => '14',
				'custom_attributes' => array( 'min' => '14', 'step' => '1', 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'title'   => __( 'Document display in emails', 'hupiko' ),
				'desc'    => __( 'How the agreements are added to the customer email: as a link or an attachment.', 'hupiko' ),
				'hupiko_more' => __( 'Link: a link to the printable document page is added to the email (recommended). Full text: the complete documents are appended to the email body.', 'hupiko' ),
				'id'      => 'hupiko_compliance_email_mode',
				'type'    => 'select',
				'default' => 'link',
				'options' => array(
					'link' => __( 'Link (short email)', 'hupiko' ),
					'full' => __( 'Full text (long email)', 'hupiko' ),
				),
				'custom_attributes' => array( 'data-hupiko-requires' => $requires_doc ),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'hupiko_compliance_section',
			),
		) );
	}

	public static function settings_extra() {
		if ( 'templates' !== Hupiko_Settings::current_section() ) {
			return;
		}
		?>
		<h2><?php echo esc_html__( 'Available Tags', 'hupiko' ); ?></h2>
		<p><?php echo esc_html__( 'The following tags in templates are automatically filled with order data:', 'hupiko' ); ?></p>
		<p><code>{satici_unvan}</code> <code>{satici_adres}</code> <code>{satici_telefon}</code> <code>{satici_eposta}</code> <code>{satici_mersis}</code>
		<code>{musteri_adi}</code> <code>{musteri_eposta}</code> <code>{musteri_telefon}</code> <code>{fatura_adresi}</code> <code>{teslimat_adresi}</code>
		<code>{urun_listesi}</code> <code>{kargo_tutari}</code> <code>{toplam}</code> <code>{odeme_yontemi}</code>
		<code>{siparis_no}</code> <code>{siparis_tarihi}</code> <code>{tarih}</code> <code>{iade_suresi}</code> <code>{site_adi}</code></p>
		<p><?php echo esc_html__( 'If invoice type fields are enabled (Checkout tab), corporate invoice details are also available - "-" is printed for individual orders:', 'hupiko' ); ?>
		<code>{fatura_tipi}</code> <code>{firma_adi}</code> <code>{vergi_no}</code> <code>{vergi_dairesi}</code></p>
		<?php
	}
}
