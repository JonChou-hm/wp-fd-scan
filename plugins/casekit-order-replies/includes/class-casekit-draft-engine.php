<?php
/**
 * Builds a short, factual customer reply from a WooCommerce order.
 *
 * Customer messages select a topic; they are never copied into a reply or
 * treated as instructions. This class reads orders through WooCommerce CRUD
 * methods so the same result works with both legacy storage and HPOS.
 *
 * @package CaseKit_Order_Replies
 */

defined( 'ABSPATH' ) || exit;

final class CaseKit_Draft_Engine {
	/**
	 * Build a draft and the evidence that supports it.
	 *
	 * @param WC_Order $order   The order already selected by the merchant.
	 * @param string   $message Customer message, used only to select a topic.
	 * @param string   $intent  auto, status, refund, change, or issue.
	 * @param string   $locale  Reply language. Falls back to English.
	 * @param array  $rules   Merchant settings, never inferred from an order.
	 * @return array{draft:string,case_label:string,facts:array,cautions:array,locale:string}
	 */
	public static function build( $order, $message, $intent, $locale, $rules = array() ): array {
		$locale = self::locale( $locale );
		$copy   = self::copy( $locale );
		$intent = self::detect_intent( $intent, $message );
		$status = self::safe_text( $order->get_status(), 40 );
		$number = self::order_number( $order );
		$name   = self::customer_name( $order->get_billing_first_name() );
		$refund = max( 0.0, (float) $order->get_total_refunded() );
		$track  = self::tracking( $order );
		$refund_sentence = $refund > 0 ? self::refund_sentence( $order, $refund, $locale, $copy ) : '';

		$sentences = array(
			$name ? sprintf( $copy['hello_name'], $name ) : $copy['hello'],
			sprintf( $copy['about_order'], $number ),
			'refunded' === $status && 0.0 === $refund ? $copy['status_refunded_no_amount'] : self::status_sentence( $status, $copy ),
		);

		if ( 'status' === $intent ) {
			$show_tracking = in_array( $status, array( 'processing', 'completed' ), true );
			if ( $show_tracking && $track['number'] ) {
				$sentences[] = sprintf( $copy['tracking_number'], $track['number'] );
			}
			if ( $show_tracking && $track['url'] ) {
				$sentences[] = sprintf( $copy['tracking_link'], $track['url'] );
			}
			if ( $show_tracking && ! $track['number'] && ! $track['url'] ) {
				$sentences[] = $copy['tracking_absent'];
			}
			if ( 'processing' === $status && ! empty( $rules['processingDays'] ) ) {
				$sentences[] = sprintf( $copy['policy_processing'], absint( $rules['processingDays'] ) );
			}
		} elseif ( 'refund' === $intent ) {
			if ( $refund > 0 ) {
				$sentences[] = $refund_sentence;
				if ( ! empty( $rules['refundDays'] ) && self::is_card_payment( $order ) ) {
					$sentences[] = sprintf( $copy['policy_refund_days'], absint( $rules['refundDays'] ) );
				}
			} elseif ( 'refunded' !== $status ) {
				$sentences[] = $copy['refund_unconfirmed'];
			}
			if ( 0.0 === $refund && 'refunded' !== $status && ! empty( $rules['returnWindowDays'] ) ) {
				$sentences[] = sprintf( $copy['policy_return_window'], absint( $rules['returnWindowDays'] ) );
			}
		} elseif ( 'change' === $intent ) {
			$sentences[] = 'cancelled' === $status ? $copy['change_cancelled'] : ( $refund > 0 ? $copy['change_refund_recorded'] : $copy['change'] );
		} elseif ( 'issue' === $intent ) {
			$sentences[] = $refund > 0 ? $copy['issue_refund_recorded'] : $copy['issue'];
			if ( ! empty( $rules['returnWindowDays'] ) ) {
				$sentences[] = sprintf( $copy['policy_return_window'], absint( $rules['returnWindowDays'] ) );
			}
		}
		if ( 'refund' !== $intent && $refund > 0 ) {
			$sentences[] = $refund_sentence;
		}
		$sentences[] = $copy['closing'];

		$facts = array(
			sprintf( $copy['fact_order'], $number ),
			sprintf( $copy['fact_status'], self::status_label( $status, $copy ) ),
		);
		$items = self::items( $order );
		if ( $items ) {
			$facts[] = sprintf( $copy['fact_items'], implode( ', ', $items ) );
		}
		if ( $track['number'] ) {
			$facts[] = sprintf( $copy['fact_tracking'], $track['number'] );
		}
		if ( $track['url'] ) {
			$facts[] = sprintf( $copy['fact_tracking_link'], $track['url'] );
		}
		if ( $refund > 0 ) {
			$facts[] = sprintf( $copy['fact_refund'], self::money( $order, $refund, $locale ) );
		}
		if ( ! empty( $rules['dnrWaitHours'] ) ) {
			$facts[] = sprintf( $copy['rule_lost_wait'], absint( $rules['dnrWaitHours'] ) );
		}
		if ( ! empty( $rules['returnShippingPaidBy'] ) ) {
			$facts[] = 'store' === $rules['returnShippingPaidBy'] ? $copy['rule_shipping_store'] : $copy['rule_shipping_customer'];
		}
		foreach ( array( 'returnsUnusedOnly' => 'rule_unused', 'digitalNoReturnAfterAccess' => 'rule_digital', 'faultyReturnPostageByStore' => 'rule_faulty_postage' ) as $key => $label ) {
			if ( ! empty( $rules[ $key ] ) ) {
				$facts[] = $copy[ $label ];
			}
		}

		$cautions = array();
		if ( in_array( $status, array( 'processing', 'completed' ), true ) ) {
			$cautions[] = $copy['caution_delivery'];
		}
		if ( $track['number'] || $track['url'] ) {
			$cautions[] = $copy['caution_tracking'];
		}
		if ( $refund > 0 ) {
			$cautions[] = $copy['caution_refund'];
		}
		if ( in_array( $intent, array( 'change', 'issue' ), true ) ) {
			$cautions[] = $copy['caution_decision'];
		}

		return array(
			'draft'      => implode( "\n\n", array_filter( $sentences ) ),
			'case_label' => $copy[ 'case_' . $intent ],
			'facts'      => $facts,
			'cautions'   => $cautions,
			'locale'     => $locale,
		);
	}

	/** Keep a compact, supported language code. */
	private static function locale( $locale ): string {
		$code = strtolower( substr( (string) $locale, 0, 2 ) );
		return in_array( $code, array( 'en', 'fr', 'es', 'de', 'it' ), true ) ? $code : 'en';
	}

	/** Customer text can classify the question, but never supply reply facts. */
	public static function detect_intent( $intent, $message ): string {
		$intent = strtolower( self::safe_text( $intent, 40 ) );
		$aliases = array(
			'tracking' => 'status', 'shipping' => 'status', 'order_status' => 'status',
			'return' => 'refund', 'cancel' => 'change', 'address' => 'change',
			'damaged' => 'issue', 'missing' => 'issue', 'wrong_item' => 'issue',
		);
		$intent = isset( $aliases[ $intent ] ) ? $aliases[ $intent ] : $intent;
		if ( in_array( $intent, array( 'status', 'refund', 'change', 'issue' ), true ) ) {
			return $intent;
		}

		$message = (string) $message;
		// An arrived-damaged item needs an issue reply even if refund is mentioned.
		if ( preg_match( '/\b(damag|broken|defect|wrong item|missing item|incorrect item|endommag|ab[iî]m|cass|d[eé]fect|article manquant|produit manquant|da[nñ]ad|roto|defectuos|art[ií]culo equivocado|art[ií]culo da[nñ]ado|kaputt|besch[aä]digt|defekt|falsch(?:er|es|e)? artikel|fehlend|danneggiat|rotto|difettos|articolo sbagliat|mancant)\w*/iu', $message ) || preg_match( '/\b(not received|never arrived|has(?:n[’\x27]t| not) arrived|did(?:n[’\x27]t| not) arrive|(?:pas|rien) re[cç]u|jamais arriv[eé]|no (?:lo )?he recibido|no recib[ií]|no ha llegado|nicht (?:erhalten|angekommen|bekommen)|nie angekommen|non (?:[eè] )?arrivat|non (?:ho )?ricevut|lost (?:parcel|package)|(?:parcel|package) (?:is )?lost|colis (?:est )?perdu|paquete (?:est[aá] )?perdido|verlorenes? paket|paket (?:ist )?verloren|pacco (?:[eè] )?smarrito)\w*/iu', $message ) ) {
			return 'issue';
		}
		if ( preg_match( '/\b(refund|money(?:\s+\w+){0,2}\s+back|reimburse|return (?:the |my |this |an? )?(?:item|product|order|it|them)|rembours|(?:recevoir|r[eé]cup[eé]rer|rendre)[^.!?\n]{0,35}\bargent|retourner (?:le |la |les |mon |ma |mes |cet |cette )?(?:article|produit|commande)|(?:faire|effectuer|demander) un retour|retour (?:de |d[’\x27])?(?:commande|article|produit)|reembolso|devoluci[oó]n|devolver(?:me)?\s+(?:el\s+|la\s+|los\s+|mi\s+)?(?:dinero|pedido|producto|art[ií]culo)|erstatt|r[uü]ckerstatt|r[uü]ckzahl|zur[uü]ck(?:ge)?zahl|geld(?:\s+\w+){0,2}\s+zur[uü]ck|zur[uü]ck(?:geben|schicken|senden)|r[uü]ckgabe|rimborso|rimbors|soldi\s+indietro|restituire|reso)\w*/iu', $message ) ) {
			return 'refund';
		}
		if ( preg_match( '/\b(cancel|change|edit|address|modify|annul|modifier|adresse|cancelar|cambiar|direcci[oó]n|stornier|[aä]nder|adresse|annull|modific|indirizzo)\w*/iu', $message ) ) {
			return 'change';
		}
		return 'status';
	}

	private static function status_sentence( $status, $copy ): string {
		$key = 'status_' . $status;
		return isset( $copy[ $key ] ) ? $copy[ $key ] : $copy['status_other'];
	}

	private static function status_label( $status, $copy ): string {
		$key = 'label_' . $status;
		return isset( $copy[ $key ] ) ? $copy[ $key ] : $status;
	}

	private static function order_number( $order ): string {
		$number = self::safe_text( $order->get_order_number(), 60 );
		return $number ? $number : (string) absint( $order->get_id() );
	}

	/** A URL is shown, never requested. Only HTTPS URLs with a host qualify. */
	private static function tracking( $order ): array {
		$items = $order->get_meta( '_wc_shipment_tracking_items', true );
		if ( ! is_array( $items ) ) {
			return array( 'number' => '', 'url' => '' );
		}
		foreach ( array_reverse( $items ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$number = self::safe_text( isset( $item['tracking_number'] ) ? $item['tracking_number'] : '', 100 );
			$url    = isset( $item['tracking_link'] ) ? self::safe_url( $item['tracking_link'] ) : '';
			if ( ! $url && isset( $item['custom_tracking_link'] ) ) {
				$url = self::custom_tracking_url( $item['custom_tracking_link'], $number );
			}
			if ( $number || $url ) {
				return array( 'number' => $number, 'url' => $url );
			}
		}
		return array( 'number' => '', 'url' => '' );
	}

	/** Support Shipment Tracking's number placeholder without executing format strings. */
	private static function custom_tracking_url( $value, $number ): string {
		if ( ! is_string( $value ) || strlen( $value ) > 2048 ) {
			return '';
		}
		if ( false !== strpos( $value, '%1$s' ) ) {
			if ( ! $number ) {
				return '';
			}
			$value = str_replace( '%1$s', rawurlencode( $number ), $value );
		}
		// Postcode/country and unknown placeholders cannot be resolved from this metadata.
		if ( preg_match( '/%(?![0-9a-f]{2})/i', $value ) ) {
			return '';
		}
		return self::safe_url( $value );
	}

	private static function safe_url( $value ): string {
		if ( ! is_string( $value ) || strlen( $value ) > 2048 ) {
			return '';
		}
		$url   = esc_url_raw( trim( $value ), array( 'https' ) );
		$parts = $url ? wp_parse_url( $url ) : false;
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $url;
	}

	private static function items( $order ): array {
		$items = array();
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			if ( count( $items ) >= 2 ) {
				$items[] = '…';
				break;
			}
			$name = self::safe_text( $item->get_name(), 80 );
			if ( $name ) {
				$items[] = max( 1, (int) $item->get_quantity() ) . '× ' . $name;
			}
		}
		return $items;
	}

	private static function money( $order, $amount, $locale ): string {
		$currency = self::safe_text( $order->get_currency(), 8 );
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$decimal  = 'en' === $locale ? '.' : ',';
		$grouping = 'en' === $locale ? ',' : ( 'fr' === $locale ? ' ' : '.' );
		return trim( $currency . ' ' . number_format( (float) $amount, $decimals, $decimal, $grouping ) );
	}

	/** Describe a partial refund only when both recorded amounts establish it. */
	private static function refund_sentence( $order, $refund, $locale, $copy ): string {
		$amount = self::money( $order, $refund, $locale );
		$total  = method_exists( $order, 'get_total' ) ? $order->get_total() : null;
		$decimals = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		if ( is_numeric( $total ) && is_finite( (float) $total ) && (float) $total > 0 && round( $refund, $decimals ) < round( (float) $total, $decimals ) ) {
			return sprintf( $copy['refund_partial_recorded'], $amount, self::money( $order, (float) $total, $locale ) );
		}
		return sprintf( $copy['refund_recorded'], $amount );
	}

	/** Use only the recorded first name; never infer a name from a message or email. */
	private static function customer_name( $value ): string {
		if ( ! is_scalar( $value ) || preg_match( '/[<>\r\n]/u', (string) $value ) ) {
			return '';
		}
		$name = self::safe_text( $value, 40 );
		return preg_match( '/^[\p{L}\p{M}][\p{L}\p{M}\s\x27’.-]*$/u', $name ) ? $name : '';
	}

	/** Apply the saved card-refund rule only when WooCommerce labels this payment as a card. */
	private static function is_card_payment( $order ): bool {
		if ( ! method_exists( $order, 'get_payment_method_title' ) ) {
			return false;
		}
		$title = self::safe_text( $order->get_payment_method_title(), 100 );
		if ( preg_match( '/\b(gift|cadeau|regalo|geschenk|buono)\b/iu', $title ) ) {
			return false;
		}
		return (bool) preg_match( '/\b(card|carte|tarjeta|karte|carta|visa|mastercard|amex)\b/iu', $title );
	}

	private static function safe_text( $value, $limit ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = sanitize_text_field( (string) $value );
		$value = trim( preg_replace( '/[\x00-\x1f\x7f]+/u', ' ', $value ) );
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $value, 0, $limit );
		}
		return preg_match( '/^.{0,' . absint( $limit ) . '}/us', $value, $matches ) ? $matches[0] : '';
	}

	/** Fixed customer-facing copy. Store text never becomes a template. */
	private static function copy( $locale ): array {
		$all = array(
			'en' => array(
				'hello' => 'Hi,', 'hello_name' => 'Hi %s,', 'closing' => 'Kind regards,', 'about_order' => 'Thank you for asking about order %s.',
				'case_status' => 'Order status', 'case_refund' => 'Refund question', 'case_change' => 'Order change', 'case_issue' => 'Order issue',
				'label_pending' => 'Pending payment', 'label_failed' => 'Failed payment', 'label_on-hold' => 'On hold', 'label_processing' => 'Processing', 'label_completed' => 'Completed', 'label_cancelled' => 'Cancelled', 'label_refunded' => 'Refunded',
				'status_pending' => 'Our order record shows payment pending. Dispatch is not confirmed.',
				'status_failed' => 'Our order record shows that payment failed. Dispatch is not confirmed.',
				'status_on-hold' => 'Your order is on hold. The reason and next step need checking.',
				'status_processing' => 'Your order is marked as processing. This does not confirm it has been handed to a carrier.',
				'status_completed' => 'Your order is marked as completed. That status alone does not confirm carrier delivery.',
				'status_cancelled' => 'Your order is marked as cancelled. Cancellation alone does not confirm a refund.',
				'status_refunded' => 'Your order is marked as refunded.',
				'status_refunded_no_amount' => 'Your order is marked as refunded, but no refund amount is recorded here. We need to check the payment record before confirming the refund details.',
				'status_other' => 'I can see the order in our store records. Its next step needs checking.',
				'tracking_number' => 'The order record includes tracking number %s.', 'tracking_link' => 'Tracking link: %s',
				'tracking_absent' => 'No tracking number or link is available in this order record, so I cannot confirm a carrier update from it.',
				'refund_recorded' => 'Our order record shows a refund of %s. This does not confirm when the payment provider will credit it.',
				'refund_partial_recorded' => 'Our order record shows a partial refund of %1$s out of the order total of %2$s. This does not confirm when the payment provider will credit it.',
				'refund_unconfirmed' => 'A refund amount is not recorded on this order. Eligibility and payment details need checking before a refund can be confirmed.',
				'change' => 'Changes to this order need a manual check. No change, cancellation or refund is confirmed here.',
				'change_cancelled' => 'The cancellation is recorded. Any further change or refund needs a manual check.',
				'change_refund_recorded' => 'Changes to this order need a manual check. No further change or cancellation is confirmed here.',
				'issue' => 'I am sorry there is a problem. The cause and available remedy need checking. No replacement or refund has been approved here.',
				'issue_refund_recorded' => 'I am sorry there is a problem. The cause and any additional remedy need checking. No replacement or further refund has been approved here.',
				'fact_order' => 'Order: %s', 'fact_status' => 'WooCommerce status: %s', 'fact_items' => 'Items: %s',
				'fact_tracking' => 'Tracking number: %s', 'fact_tracking_link' => 'Tracking link: %s', 'fact_refund' => 'Refund recorded: %s',
				'caution_delivery' => 'Order status is not carrier delivery confirmation.',
				'caution_tracking' => 'Tracking data comes from order metadata; no live carrier check was made.',
				'caution_refund' => 'A refund record does not prove that funds reached the customer.',
				'caution_decision' => 'Review the request and store policy before promising a remedy or change.',
				'policy_processing' => 'Our usual processing time is %d business days. This does not confirm a dispatch date.',
				'policy_refund_days' => 'For card refunds, our stated timeframe is %d working days after processing. The payment provider may take longer.',
				'policy_return_window' => 'Our stated return window is %d days. We still need to check whether this order qualifies.',
				'rule_lost_wait' => 'Store rule: wait %d hours before treating a parcel as lost.',
				'rule_shipping_store' => 'Store rule: store pays standard return postage.',
				'rule_shipping_customer' => 'Store rule: customer pays standard return postage.',
				'rule_unused' => 'Store rule: returned items must be unused.',
				'rule_digital' => 'Store rule: digital content cannot be returned after access.',
				'rule_faulty_postage' => 'Store rule: store pays postage for confirmed faulty items.',
			),
			'fr' => array(
				'hello' => 'Bonjour,', 'hello_name' => 'Bonjour %s,', 'closing' => 'Cordialement,', 'about_order' => 'Merci pour votre message concernant la commande %s.',
				'case_status' => 'Statut de la commande', 'case_refund' => 'Question de remboursement', 'case_change' => 'Modification de commande', 'case_issue' => 'Problème de commande',
				'label_pending' => 'Paiement en attente', 'label_failed' => 'Paiement échoué', 'label_on-hold' => 'En attente', 'label_processing' => 'En cours de traitement', 'label_completed' => 'Terminée', 'label_cancelled' => 'Annulée', 'label_refunded' => 'Remboursée',
				'status_pending' => 'Le dossier de votre commande indique un paiement en attente. Son expédition n’est pas confirmée.',
				'status_failed' => 'Le dossier de votre commande indique que le paiement a échoué. L’expédition n’est pas confirmée.',
				'status_on-hold' => 'Votre commande est en attente. La raison et la prochaine étape doivent être vérifiées.',
				'status_processing' => 'Votre commande est en cours de traitement. Cela ne confirme pas sa remise au transporteur.',
				'status_completed' => 'Votre commande est marquée comme terminée. Ce statut seul ne confirme pas la livraison par le transporteur.',
				'status_cancelled' => 'Votre commande est marquée comme annulée. L’annulation seule ne confirme pas un remboursement.',
				'status_refunded' => 'Votre commande est marquée comme remboursée.',
				'status_refunded_no_amount' => 'Votre commande est marquée comme remboursée, mais aucun montant remboursé n’est enregistré ici. Le paiement doit être vérifié avant de confirmer les détails du remboursement.',
				'status_other' => 'Je vois la commande dans notre boutique. La prochaine étape doit être vérifiée.',
				'tracking_number' => 'Le dossier de commande contient le numéro de suivi %s.', 'tracking_link' => 'Lien de suivi : %s',
				'tracking_absent' => 'Aucun numéro ni lien de suivi n’est disponible dans ce dossier ; je ne peux donc pas confirmer une mise à jour du transporteur.',
				'refund_recorded' => 'Le dossier de votre commande indique un remboursement de %s. Cela ne confirme pas la date à laquelle le prestataire de paiement le créditera.',
				'refund_partial_recorded' => 'Le dossier de votre commande indique un remboursement partiel de %1$s sur un total de commande de %2$s. Cela ne confirme pas la date à laquelle le prestataire de paiement le créditera.',
				'refund_unconfirmed' => 'Aucun montant remboursé n’est enregistré pour cette commande. L’éligibilité et les détails du paiement doivent être vérifiés avant de confirmer un remboursement.',
				'change' => 'Les modifications de cette commande nécessitent une vérification. Aucune modification, annulation ni remboursement n’est confirmé ici.',
				'change_cancelled' => 'L’annulation est enregistrée. Toute autre modification ou tout remboursement nécessite une vérification.',
				'change_refund_recorded' => 'Les modifications de cette commande nécessitent une vérification. Aucune autre modification ni annulation n’est confirmée ici.',
				'issue' => 'Je suis désolé pour ce problème. La cause et la solution possible doivent être vérifiées. Aucun remplacement ni remboursement n’est approuvé ici.',
				'issue_refund_recorded' => 'Je suis désolé pour ce problème. La cause et toute solution supplémentaire doivent être vérifiées. Aucun remplacement ni remboursement supplémentaire n’est approuvé ici.',
				'fact_order' => 'Commande : %s', 'fact_status' => 'Statut WooCommerce : %s', 'fact_items' => 'Articles : %s',
				'fact_tracking' => 'Numéro de suivi : %s', 'fact_tracking_link' => 'Lien de suivi : %s', 'fact_refund' => 'Remboursement enregistré : %s',
				'caution_delivery' => 'Le statut de la commande ne confirme pas la livraison par le transporteur.',
				'caution_tracking' => 'Le suivi vient des métadonnées de la commande ; aucun contrôle en direct n’a été effectué.',
				'caution_refund' => 'Un remboursement enregistré ne prouve pas que les fonds ont été reçus.',
				'caution_decision' => 'Vérifiez la demande et la politique de la boutique avant de promettre une solution ou une modification.',
				'policy_processing' => 'Notre délai habituel de préparation est de %d jours ouvrés. Cela ne confirme pas une date d’expédition.',
				'policy_refund_days' => 'Pour un remboursement sur carte, notre délai annoncé est de %d jours ouvrés après traitement. Le prestataire de paiement peut prendre plus de temps.',
				'policy_return_window' => 'Notre délai de retour annoncé est de %d jours. Nous devons encore vérifier si cette commande est admissible.',
				'rule_lost_wait' => 'Règle de la boutique : attendre %d heures avant de considérer un colis comme perdu.',
				'rule_shipping_store' => 'Règle de la boutique : la boutique paie les frais de retour habituels.',
				'rule_shipping_customer' => 'Règle de la boutique : le client paie les frais de retour habituels.',
				'rule_unused' => 'Règle de la boutique : les articles retournés doivent être inutilisés.',
				'rule_digital' => 'Règle de la boutique : le contenu numérique n’est plus retournable après accès.',
				'rule_faulty_postage' => 'Règle de la boutique : la boutique paie le retour des articles dont le défaut est confirmé.',
			),
			'es' => array(
				'hello' => 'Hola,', 'hello_name' => 'Hola %s,', 'closing' => 'Un saludo,', 'about_order' => 'Gracias por escribirnos sobre el pedido %s.',
				'case_status' => 'Estado del pedido', 'case_refund' => 'Consulta sobre reembolso', 'case_change' => 'Cambio del pedido', 'case_issue' => 'Problema con el pedido',
				'label_pending' => 'Pago pendiente', 'label_failed' => 'Pago fallido', 'label_on-hold' => 'En espera', 'label_processing' => 'En preparación', 'label_completed' => 'Completado', 'label_cancelled' => 'Cancelado', 'label_refunded' => 'Reembolsado',
				'status_pending' => 'El registro de su pedido indica que el pago está pendiente. No se confirma el envío.',
				'status_failed' => 'El registro de su pedido indica que el pago falló. No se confirma el envío.',
				'status_on-hold' => 'Su pedido está en espera. Deben comprobarse el motivo y el siguiente paso.',
				'status_processing' => 'Su pedido está en preparación. Esto no confirma que se haya entregado al transportista.',
				'status_completed' => 'Su pedido está marcado como completado. Ese estado por sí solo no confirma la entrega del transportista.',
				'status_cancelled' => 'Su pedido está marcado como cancelado. La cancelación por sí sola no confirma un reembolso.',
				'status_refunded' => 'Su pedido está marcado como reembolsado.',
				'status_refunded_no_amount' => 'Su pedido está marcado como reembolsado, pero aquí no consta ningún importe reembolsado. Hay que comprobar el pago antes de confirmar los detalles del reembolso.',
				'status_other' => 'Veo el pedido en los registros de la tienda. Hay que comprobar el siguiente paso.',
				'tracking_number' => 'El registro del pedido incluye el número de seguimiento %s.', 'tracking_link' => 'Enlace de seguimiento: %s',
				'tracking_absent' => 'No hay número ni enlace de seguimiento en este pedido, por lo que no puedo confirmar una actualización del transportista.',
				'refund_recorded' => 'El registro de su pedido muestra un reembolso de %s. Esto no confirma cuándo lo abonará el proveedor de pagos.',
				'refund_partial_recorded' => 'El registro de su pedido muestra un reembolso parcial de %1$s sobre un total del pedido de %2$s. Esto no confirma cuándo lo abonará el proveedor de pagos.',
				'refund_unconfirmed' => 'No consta un importe reembolsado en este pedido. Hay que comprobar la elegibilidad y los datos del pago antes de confirmar un reembolso.',
				'change' => 'Los cambios de este pedido requieren una comprobación. Aquí no se confirma ningún cambio, cancelación ni reembolso.',
				'change_cancelled' => 'La cancelación está registrada. Cualquier otro cambio o reembolso requiere una comprobación.',
				'change_refund_recorded' => 'Los cambios de este pedido requieren una comprobación. Aquí no se confirma ningún cambio adicional ni cancelación.',
				'issue' => 'Lamento que haya un problema. Deben comprobarse la causa y la solución disponible. Aquí no se ha aprobado una sustitución ni un reembolso.',
				'issue_refund_recorded' => 'Lamento que haya un problema. Deben comprobarse la causa y cualquier solución adicional. Aquí no se ha aprobado una sustitución ni un reembolso adicional.',
				'fact_order' => 'Pedido: %s', 'fact_status' => 'Estado en WooCommerce: %s', 'fact_items' => 'Artículos: %s',
				'fact_tracking' => 'Número de seguimiento: %s', 'fact_tracking_link' => 'Enlace de seguimiento: %s', 'fact_refund' => 'Reembolso registrado: %s',
				'caution_delivery' => 'El estado del pedido no confirma la entrega del transportista.',
				'caution_tracking' => 'El seguimiento procede de los metadatos del pedido; no se ha consultado al transportista en directo.',
				'caution_refund' => 'Un reembolso registrado no demuestra que el cliente haya recibido el dinero.',
				'caution_decision' => 'Revise la solicitud y la política de la tienda antes de prometer una solución o un cambio.',
				'policy_processing' => 'Nuestro plazo habitual de preparación es de %d días hábiles. Esto no confirma una fecha de envío.',
				'policy_refund_days' => 'Para reembolsos a tarjeta, el plazo indicado es de %d días hábiles después del procesamiento. El proveedor de pagos puede tardar más.',
				'policy_return_window' => 'Nuestro plazo de devolución indicado es de %d días. Aún debemos comprobar si este pedido cumple los requisitos.',
				'rule_lost_wait' => 'Regla de la tienda: esperar %d horas antes de considerar perdido un paquete.',
				'rule_shipping_store' => 'Regla de la tienda: la tienda paga el envío estándar de devolución.',
				'rule_shipping_customer' => 'Regla de la tienda: el cliente paga el envío estándar de devolución.',
				'rule_unused' => 'Regla de la tienda: los artículos devueltos deben estar sin usar.',
				'rule_digital' => 'Regla de la tienda: el contenido digital no se puede devolver después del acceso.',
				'rule_faulty_postage' => 'Regla de la tienda: la tienda paga el envío de devolución de artículos defectuosos confirmados.',
			),
			'de' => array(
				'hello' => 'Guten Tag,', 'hello_name' => 'Guten Tag %s,', 'closing' => 'Mit freundlichen Grüßen', 'about_order' => 'Vielen Dank für Ihre Nachricht zu Bestellung %s.',
				'case_status' => 'Bestellstatus', 'case_refund' => 'Frage zur Erstattung', 'case_change' => 'Bestelländerung', 'case_issue' => 'Problem mit der Bestellung',
				'label_pending' => 'Zahlung ausstehend', 'label_failed' => 'Zahlung fehlgeschlagen', 'label_on-hold' => 'Angehalten', 'label_processing' => 'In Bearbeitung', 'label_completed' => 'Abgeschlossen', 'label_cancelled' => 'Storniert', 'label_refunded' => 'Erstattet',
				'status_pending' => 'Unser Bestelldatensatz zeigt die Zahlung als ausstehend an. Ein Versand ist nicht bestätigt.',
				'status_failed' => 'Unser Bestelldatensatz zeigt die Zahlung als fehlgeschlagen an. Ein Versand ist nicht bestätigt.',
				'status_on-hold' => 'Ihre Bestellung ist angehalten. Grund und nächster Schritt müssen geprüft werden.',
				'status_processing' => 'Ihre Bestellung ist als in Bearbeitung markiert. Das bestätigt keine Übergabe an einen Versanddienstleister.',
				'status_completed' => 'Ihre Bestellung ist als abgeschlossen markiert. Dieser Status allein bestätigt keine Zustellung durch den Versanddienstleister.',
				'status_cancelled' => 'Ihre Bestellung ist als storniert markiert. Eine Stornierung allein bestätigt keine Erstattung.',
				'status_refunded' => 'Ihre Bestellung ist als erstattet markiert.',
				'status_refunded_no_amount' => 'Ihre Bestellung ist als erstattet markiert, aber hier ist kein Erstattungsbetrag verzeichnet. Die Zahlung muss geprüft werden, bevor wir Einzelheiten zur Erstattung bestätigen.',
				'status_other' => 'Ich sehe die Bestellung in unseren Shopdaten. Der nächste Schritt muss geprüft werden.',
				'tracking_number' => 'Im Bestelldatensatz steht die Sendungsnummer %s.', 'tracking_link' => 'Sendungsverfolgung: %s',
				'tracking_absent' => 'In diesem Bestelldatensatz ist keine Sendungsnummer und kein Tracking-Link vorhanden. Einen aktuellen Versandstatus kann ich daraus nicht bestätigen.',
				'refund_recorded' => 'Unser Bestelldatensatz verzeichnet eine Erstattung von %s. Das bestätigt nicht, wann der Zahlungsanbieter sie gutschreibt.',
				'refund_partial_recorded' => 'Unser Bestelldatensatz verzeichnet eine Teilerstattung von %1$s bei einem Gesamtbetrag der Bestellung von %2$s. Das bestätigt nicht, wann der Zahlungsanbieter sie gutschreibt.',
				'refund_unconfirmed' => 'Für diese Bestellung ist kein Erstattungsbetrag verzeichnet. Anspruch und Zahlungsdetails müssen vor einer Bestätigung geprüft werden.',
				'change' => 'Änderungen an dieser Bestellung müssen geprüft werden. Hier wird weder eine Änderung noch eine Stornierung oder Erstattung bestätigt.',
				'change_cancelled' => 'Die Stornierung ist verzeichnet. Jede weitere Änderung oder Erstattung muss geprüft werden.',
				'change_refund_recorded' => 'Änderungen an dieser Bestellung müssen geprüft werden. Hier wird weder eine weitere Änderung noch eine Stornierung bestätigt.',
				'issue' => 'Es tut mir leid, dass es ein Problem gibt. Ursache und mögliche Lösung müssen geprüft werden. Hier wurde weder ein Ersatz noch eine Erstattung genehmigt.',
				'issue_refund_recorded' => 'Es tut mir leid, dass es ein Problem gibt. Ursache und weitere mögliche Lösungen müssen geprüft werden. Hier wurde weder ein Ersatz noch eine weitere Erstattung genehmigt.',
				'fact_order' => 'Bestellung: %s', 'fact_status' => 'WooCommerce-Status: %s', 'fact_items' => 'Artikel: %s',
				'fact_tracking' => 'Sendungsnummer: %s', 'fact_tracking_link' => 'Tracking-Link: %s', 'fact_refund' => 'Erstattung verzeichnet: %s',
				'caution_delivery' => 'Der Bestellstatus bestätigt keine Zustellung durch einen Versanddienstleister.',
				'caution_tracking' => 'Die Tracking-Daten stammen aus Bestellmetadaten; es gab keine Live-Abfrage beim Versanddienstleister.',
				'caution_refund' => 'Eine verzeichnete Erstattung belegt keinen Zahlungseingang beim Kunden.',
				'caution_decision' => 'Prüfen Sie die Anfrage und Shoprichtlinie, bevor Sie eine Lösung oder Änderung zusagen.',
				'policy_processing' => 'Unsere übliche Bearbeitungszeit beträgt %d Werktage. Das bestätigt kein Versanddatum.',
				'policy_refund_days' => 'Bei Kartenerstattungen beträgt unsere angegebene Frist %d Werktage nach der Bearbeitung. Der Zahlungsanbieter kann länger benötigen.',
				'policy_return_window' => 'Unser angegebenes Rückgabefenster beträgt %d Tage. Ob diese Bestellung berechtigt ist, muss noch geprüft werden.',
				'rule_lost_wait' => 'Shopregel: %d Stunden warten, bevor ein Paket als verloren gilt.',
				'rule_shipping_store' => 'Shopregel: Der Shop zahlt die üblichen Rücksendekosten.',
				'rule_shipping_customer' => 'Shopregel: Kundinnen und Kunden zahlen die üblichen Rücksendekosten.',
				'rule_unused' => 'Shopregel: Zurückgegebene Artikel müssen unbenutzt sein.',
				'rule_digital' => 'Shopregel: Digitale Inhalte sind nach dem Zugriff nicht rückgabefähig.',
				'rule_faulty_postage' => 'Shopregel: Der Shop zahlt die Rücksendung bei bestätigten Mängeln.',
			),
			'it' => array(
				'hello' => 'Buongiorno,', 'hello_name' => 'Buongiorno %s,', 'closing' => 'Cordiali saluti,', 'about_order' => 'Grazie per il messaggio relativo all’ordine %s.',
				'case_status' => 'Stato dell’ordine', 'case_refund' => 'Richiesta di rimborso', 'case_change' => 'Modifica dell’ordine', 'case_issue' => 'Problema con l’ordine',
				'label_pending' => 'Pagamento in attesa', 'label_failed' => 'Pagamento non riuscito', 'label_on-hold' => 'In attesa', 'label_processing' => 'In elaborazione', 'label_completed' => 'Completato', 'label_cancelled' => 'Annullato', 'label_refunded' => 'Rimborsato',
				'status_pending' => 'Il nostro registro dell’ordine indica che il pagamento è in attesa. La spedizione non è confermata.',
				'status_failed' => 'Il nostro registro dell’ordine indica che il pagamento non è riuscito. La spedizione non è confermata.',
				'status_on-hold' => 'Il Suo ordine è in attesa. Motivo e prossima fase devono essere verificati.',
				'status_processing' => 'Il Suo ordine è segnato come in elaborazione. Questo non conferma l’affidamento al corriere.',
				'status_completed' => 'Il Suo ordine è segnato come completato. Questo stato da solo non conferma la consegna da parte del corriere.',
				'status_cancelled' => 'Il Suo ordine è segnato come annullato. L’annullamento da solo non conferma un rimborso.',
				'status_refunded' => 'Il Suo ordine è segnato come rimborsato.',
				'status_refunded_no_amount' => 'Il Suo ordine è segnato come rimborsato, ma qui non risulta alcun importo rimborsato. Occorre verificare il pagamento prima di confermare i dettagli del rimborso.',
				'status_other' => 'Vedo l’ordine nei dati del negozio. La prossima fase deve essere verificata.',
				'tracking_number' => 'Il record dell’ordine include il numero di tracciamento %s.', 'tracking_link' => 'Link di tracciamento: %s',
				'tracking_absent' => 'Nessun numero o link di tracciamento è disponibile nel record dell’ordine, quindi non posso confermare un aggiornamento del corriere.',
				'refund_recorded' => 'Il nostro registro dell’ordine mostra un rimborso di %s. Ciò non conferma quando il gestore dei pagamenti lo accrediterà.',
				'refund_partial_recorded' => 'Il nostro registro dell’ordine mostra un rimborso parziale di %1$s su un totale dell’ordine di %2$s. Ciò non conferma quando il gestore dei pagamenti lo accrediterà.',
				'refund_unconfirmed' => 'Non risulta un importo rimborsato per questo ordine. Idoneità e dati del pagamento devono essere verificati prima di confermare un rimborso.',
				'change' => 'Le modifiche a questo ordine richiedono una verifica. Qui non vengono confermati modifiche, annullamenti o rimborsi.',
				'change_cancelled' => 'L’annullamento è registrato. Qualsiasi ulteriore modifica o rimborso richiede una verifica.',
				'change_refund_recorded' => 'Le modifiche a questo ordine richiedono una verifica. Qui non viene confermata alcuna ulteriore modifica o alcun annullamento.',
				'issue' => 'Mi dispiace che ci sia un problema. Causa e soluzione possibile devono essere verificate. Qui non sono stati approvati una sostituzione o un rimborso.',
				'issue_refund_recorded' => 'Mi dispiace che ci sia un problema. Causa e ulteriori soluzioni possibili devono essere verificate. Qui non sono stati approvati una sostituzione o un ulteriore rimborso.',
				'fact_order' => 'Ordine: %s', 'fact_status' => 'Stato WooCommerce: %s', 'fact_items' => 'Articoli: %s',
				'fact_tracking' => 'Numero di tracciamento: %s', 'fact_tracking_link' => 'Link di tracciamento: %s', 'fact_refund' => 'Rimborso registrato: %s',
				'caution_delivery' => 'Lo stato dell’ordine non conferma la consegna da parte del corriere.',
				'caution_tracking' => 'I dati di tracciamento vengono dai metadati dell’ordine; non è stata effettuata una verifica in tempo reale.',
				'caution_refund' => 'Un rimborso registrato non dimostra che il cliente abbia ricevuto il denaro.',
				'caution_decision' => 'Verifichi la richiesta e le regole del negozio prima di promettere una soluzione o una modifica.',
				'policy_processing' => 'Il nostro tempo abituale di elaborazione è di %d giorni lavorativi. Questo non conferma una data di spedizione.',
				'policy_refund_days' => 'Per i rimborsi su carta, il termine indicato è di %d giorni lavorativi dopo l’elaborazione. Il fornitore di pagamento potrebbe richiedere più tempo.',
				'policy_return_window' => 'Il nostro periodo di reso indicato è di %d giorni. Dobbiamo ancora verificare se questo ordine è idoneo.',
				'rule_lost_wait' => 'Regola del negozio: attendere %d ore prima di considerare perso un pacco.',
				'rule_shipping_store' => 'Regola del negozio: il negozio paga la spedizione standard di reso.',
				'rule_shipping_customer' => 'Regola del negozio: il cliente paga la spedizione standard di reso.',
				'rule_unused' => 'Regola del negozio: gli articoli resi devono essere inutilizzati.',
				'rule_digital' => 'Regola del negozio: i contenuti digitali non possono essere restituiti dopo l’accesso.',
				'rule_faulty_postage' => 'Regola del negozio: il negozio paga il reso degli articoli con difetti confermati.',
			),
		);

		return $all[ $locale ];
	}
}
