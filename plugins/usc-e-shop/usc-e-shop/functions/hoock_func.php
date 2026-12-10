<?php
/**
 * Hoock functions.
 *
 * @package Welcart
 */

add_action( 'usces_construct', 'usces_action_acting_construct', 10 );
add_action( 'usces_after_cart_instant', 'usces_action_acting_transaction', 10 );
// Restore the shopper's cart/entry for settlement notifications
// from the transaction-keyed DB store, uscesid-independently. Must run after usces_session_start()
// (constructor end) and before usces_main()'s `new usces_cart()`, hence the usces_main hook.
add_action( 'usces_main', 'usces_restore_acting_session_from_store', 1 );

/**
 * Settlement Result Notification Processing.
 * usces_construct
 */
function usces_action_acting_construct() {
	/* remise */
	if ( isset( $_POST['X-TRANID'] ) && ! isset( $_POST['OPT'] ) ) {

		$rand  = wp_unslash( $_POST['X-S_TORIHIKI_NO'] );
		$datas = array();
		/* 決済成功の時のみセッション復帰 */
		if ( 0 == $_POST['X-ERRLEVEL'] ) {
			$datas = usces_get_order_acting_data( $rand );
			// uscesid ブリッジは廃止。セッション復元は usces_restore_acting_session_from_store()（usces_main）で DBストアから実施.
			if ( empty( $datas['sesid'] ) ) {
				/* sesidが無い場合はファイルログのみ */
				usces_log( 'remise construct : error1', 'acting_transaction.log' );
			} else {
				/* 復帰できた場合のログ */
				usces_log( 'remise construct OK : ' . wp_unslash( $_POST['X-TRANID'] ), 'acting_transaction.log' );
			}
		}

		/* digitalcheck_conv */
	} elseif ( isset( $_POST['SID'] ) && isset( $_POST['FUKA'] ) && isset( $_POST['CVS'] ) ) {

		$sid   = wp_unslash( $_POST['SID'] );
		$datas = usces_get_order_acting_data( $sid );
		// uscesid ブリッジは廃止。セッション復元は usces_restore_acting_session_from_store()（usces_main）で DBストアから実施.
		if ( empty( $datas['sesid'] ) ) {
			$log = array(
				'acting' => 'digitalcheck',
				'key'    => $sid,
				'result' => 'SESSION ERROR',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'digitalcheck construct : error1', 'acting_transaction.log' );
		} else {
			usces_log( 'digitalcheck construct : ' . $sid, 'acting_transaction.log' );
		}

		/* AnotherLane */
	} elseif ( isset( $_REQUEST['SiteId'] ) && isset( $_REQUEST['rand'] ) ) {

		$rand  = wp_unslash( $_REQUEST['rand'] );
		$datas = usces_get_order_acting_data( $rand );
		// uscesid ブリッジは廃止。セッション復元は usces_restore_acting_session_from_store()（usces_main）で DBストアから実施.
		if ( empty( $datas['sesid'] ) ) {
			$log = array(
				'acting' => 'anotherlane',
				'key'    => $rand,
				'result' => 'SESSION ERROR',
				'data'   => wp_unslash( $_REQUEST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'anotherlane construct : error1', 'acting_transaction.log' );
		} else {
			usces_log( 'anotherlane construct : ' . $rand, 'acting_transaction.log' );
		}

		/* Veritrans */
	} elseif ( isset( $_POST['orderId'] ) && isset( $_POST['merchantEncryptionKey'] ) ) {

		$orderid = wp_unslash( $_POST['orderId'] );
		$datas   = usces_get_order_acting_data( $orderid );
		// uscesid ブリッジは廃止（$_GET['uscesid'] を読む処理は撤廃済みのため代入は無意味だった）。
		// ベリトランス Air-Web は選択可能な決済から除外済み（settlement.class.php）のため、DBストアからの
		// セッション復元（usces_restore_acting_session_from_store）の対象外とする.
		if ( empty( $datas['sesid'] ) ) {
			$log = array(
				'acting' => 'veritrans',
				'key'    => $orderid,
				'result' => 'SESSION ERROR',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'Veritrans construct : error1', 'acting_transaction.log' );
		} else {
			usces_log( 'Veritrans construct : ' . $orderid, 'acting_transaction.log' );
		}
	}
}

/**
 * 決済通知（サーバー間・ブラウザ Cookie 無し）で、確定時に保存したカート/エントリを DBストア
 * （usces_access）から $_SESSION へ復元する。uscesid セッション橋渡しの置き換え。
 *
 * usces_session_start()（コンストラクタ末尾）より後・usces_main() の `new usces_cart()` より前に
 * 実行する必要があるため usces_main フックに登録する（construct では直後の @session_start() に
 * 上書きされてしまうため）。復元後、usces_cart 生成 → usces_after_cart_instant
 * （usces_action_acting_transaction）が $usces->cart->get_cart() を参照して処理する。
 *
 * 対象はサーバー間通知でセッション復元が要る remise / digitalcheck_conv / AnotherLane。
 *
 * usces_main
 */
function usces_restore_acting_session_from_store() {
	global $usces;

	$rand = '';
	// The member is restored only for a notification that registers the order.
	$restore_member = false;
	// The saved order data is restored here only for a request from the settlement company.
	// The browser return uses its own session, or the restore token of the return URL ( usces_recovery_session_data() ).
	$source = '';
	if ( isset( $_POST['X-TRANID'] ) && ! isset( $_POST['OPT'] ) && isset( $_POST['X-S_TORIHIKI_NO'] ) ) {
		$source = 'remise_card';
		/* remise: 決済成功時（X-ERRLEVEL == 0）のみ復元 */
		if ( isset( $_POST['X-ERRLEVEL'] ) && 0 == $_POST['X-ERRLEVEL'] ) {
			$rand = wp_unslash( $_POST['X-S_TORIHIKI_NO'] );
			// The card notice of a purchase may register the order ( not the card update, whose number starts with "0000000" ).
			$restore_member = ( is_string( $rand ) && '0000000' !== substr( $rand, 0, 7 ) );
		}
	} elseif ( isset( $_POST['SID'] ) && isset( $_POST['FUKA'] ) && isset( $_POST['CVS'] ) ) {
		/* digitalcheck_card / digitalcheck_conv */
		$source         = 'digitalcheck';
		$rand           = wp_unslash( $_POST['SID'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$fuka           = substr( wp_unslash( $_POST['FUKA'] ), 0, 24 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$restore_member = ( ( 'acting_digitalcheck_card' === $fuka && isset( $_POST['SEQ'] ) ) || ( 'acting_digitalcheck_conv' === $fuka && isset( $_POST['SHNO'] ) && ! isset( $_POST['SEQ'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
	} elseif ( isset( $_REQUEST['SiteId'] ) && isset( $_REQUEST['rand'] ) ) {
		/* AnotherLane: 通知は $_REQUEST（GET/POST 両様）。旧 usces_action_acting_construct の
		 * $_GET['uscesid']=$datas['sesid'] ブリッジの置き換え。KickType サーバー通知で order_processing()
		 * がカートを読む前にここで DBストアから復元する。 */
		$source         = 'anotherlane';
		$rand           = wp_unslash( $_REQUEST['rand'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$restore_member = ( isset( $_REQUEST['KickType'] ) && isset( $_REQUEST['TransactionId'] ) && isset( $_REQUEST['Result'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	if ( ! is_string( $rand ) || '' === $rand ) {
		return;
	}

	if ( ! usces_is_acting_restore_source_allowed( $source ) ) {
		usces_log( 'acting session not restored ( not a notice of the settlement company ) : ' . $source, 'acting_transaction.log' );
		return;
	}

	$datas = usces_get_order_acting_data( $rand );
	if ( empty( $datas ) || empty( $datas['order_data'] ) ) {
		return;
	}

	$order_data = wel_safe_maybe_unserialize( $datas['order_data'] );
	if ( ! is_array( $order_data ) ) {
		return;
	}

	if ( isset( $order_data['cart'] ) && is_array( $order_data['cart'] ) ) {
		/*
		 * DBストア（usces_access）の cart は save_order_acting_data() が保存した
		 * $usces->cart->get_cart() の「出力形式」＝ [ i => array( serial, post_id, sku, options,
		 * price, unit_price, quantity, advance ) ]（インデックス配列）。
		 * 一方 $_SESSION['usces_cart'] の「内部形式」は
		 * [ '<serial>' => array( 'price', 'unit_price', 'quant', 'advance' ) ]（serial をキーにしたマップ）で、
		 * usces_cart::get_cart()/key_unserialize() はこの内部形式を前提に読む
		 * （キー=serial／数量キーは 'quant'）。そのまま代入すると整数キー 0 が serial として
		 * unserialize され false → array_keys(false) で致命的エラーになるため、内部形式へ変換して復元する。
		 */
		$session_cart = array();
		foreach ( $order_data['cart'] as $item ) {
			if ( ! is_array( $item ) || ! isset( $item['serial'] ) ) {
				continue;
			}
			$session_cart[ $item['serial'] ] = array(
				'price'      => isset( $item['price'] ) ? $item['price'] : 0,
				'unit_price' => isset( $item['unit_price'] ) ? $item['unit_price'] : 0,
				'quant'      => isset( $item['quantity'] ) ? $item['quantity'] : 0,
				'advance'    => isset( $item['advance'] ) ? $item['advance'] : '',
			);
		}
		$_SESSION['usces_cart'] = $session_cart;
	}
	if ( isset( $order_data['entry'] ) ) {
		$_SESSION['usces_entry'] = $order_data['entry'];
	}
	// Restore the member so that the order is registered with the member who placed it.
	// The member is removed from the session at the end of the request so that the session is not left logged in.
	if ( $restore_member && ! empty( $order_data['member_id'] ) ) {
		$usces->set_member_session_data( (int) $order_data['member_id'] );
		add_action( 'shutdown', 'usces_clear_restored_member_session' );
	}
	usces_log( 'acting session restored from DB store (uscesid-independent) : ' . $rand, 'acting_transaction.log' );
}

/**
 * Whether the request may restore the saved order data for a settlement notification.
 * Remise and PaymentFor: the source address is one of the notice servers of the settlement company.
 * AnotherLane: the KickType notice of the site, from its notice servers when their addresses are set
 * ( not known yet: ANOTHERLANE_SETTLEMENT::is_acting_notice_ip_allowed() ).
 *
 * @since 2.12.10
 * @param string $source 'remise_card', 'digitalcheck' or 'anotherlane'.
 * @return bool
 */
function usces_is_acting_restore_source_allowed( $source ) {
	$allowed = false;
	if ( 'remise_card' === $source && class_exists( 'REMISE_SETTLEMENT' ) ) {
		$allowed = REMISE_SETTLEMENT::get_instance()->is_acting_notice_ip_allowed( 'remise_card' );
	} elseif ( 'digitalcheck' === $source && class_exists( 'DIGITALCHECK_SETTLEMENT' ) ) {
		$allowed = DIGITALCHECK_SETTLEMENT::get_instance()->is_acting_notice_ip_allowed();
	} elseif ( 'anotherlane' === $source && class_exists( 'ANOTHERLANE_SETTLEMENT' ) ) {
		$allowed = ANOTHERLANE_SETTLEMENT::get_instance()->is_restorable_notice();
	}
	/**
	 * Filters whether the request may restore the saved order data for a settlement notification.
	 *
	 * @since 2.12.10
	 * @param bool   $allowed Whether it may restore.
	 * @param string $source  'remise_card', 'digitalcheck' or 'anotherlane'.
	 */
	return (bool) apply_filters( 'usces_filter_acting_restore_source_allowed', $allowed, $source );
}

/**
 * Remove the member restored for a settlement notification from the session.
 */
function usces_clear_restored_member_session() {
	unset( $_SESSION['usces_member'] );
}

/**
 * Order ID of the Remise card order with the transaction number ( S_TORIHIKI_NO ).
 *
 * @param  string $torihiki_no Transaction number.
 * @return int
 */
function usces_get_remise_card_order_id( $torihiki_no ) {
	global $wpdb;

	if ( '' === (string) $torihiki_no ) {
		return 0;
	}
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT `order_id` FROM {$wpdb->prefix}usces_order_meta WHERE `meta_key` = %s AND `meta_value` = %s", 'settlement_id', $torihiki_no ) );
}

/**
 * Keep a mark that the verified Remise card notice arrived before the order was registered,
 * then look for the order again ( the browser return may have registered it in the meantime ).
 *
 * @param  string $torihiki_no Transaction number.
 * @param  array  $data        Notice data.
 * @return void
 */
function usces_remise_card_keep_paid_notice( $torihiki_no, $data ) {
	USCES_ACTING_RETURN_GUARD::save_paid_notice( 'remise_card', $torihiki_no, $data );
	$order_id = usces_get_remise_card_order_id( $torihiki_no );
	if ( $order_id && USCES_ACTING_RETURN_GUARD::consume_paid_notice( 'remise_card', $torihiki_no ) ) {
		USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $torihiki_no );
	}
}

/**
 * Member ID of the order that a Remise card notice belongs to, from the order data saved at the confirmation page.
 * The notice comes from the settlement company's server, so no member is logged in while it is processed.
 * The order data is kept after the order is registered, so it is found whether the notice or the browser return comes first.
 *
 * @param  string $rand Transaction number ( X-S_TORIHIKI_NO ).
 * @return int Member ID, or 0 for a guest order or when the order data is not found.
 */
function usces_get_remise_notice_member_id( $rand ) {
	if ( ! is_string( $rand ) || '' === $rand ) {
		return 0;
	}
	$datas = usces_get_order_acting_data( $rand );
	if ( empty( $datas ) || empty( $datas['order_data'] ) ) {
		return 0;
	}
	$order_data = wel_safe_maybe_unserialize( $datas['order_data'] );
	if ( ! is_array( $order_data ) || empty( $order_data['member_id'] ) ) {
		return 0;
	}
	return (int) $order_data['member_id'];
}

/**
 * 決済結果通知の送信元IPが許可リストに含まれるか判定する。
 *
 * @param  string       $remote_addr Source IP address of the notification.
 * @param  array|string $allowed     Allowed IP addresses / CIDR ranges.
 * @return bool True when the source IP is allowed.
 */
function usces_acting_notice_ip_allowed( $remote_addr, $allowed ) {
	if ( empty( $remote_addr ) || empty( $allowed ) ) {
		return false;
	}
	$remote_long = ip2long( $remote_addr );
	if ( false === $remote_long ) {
		return false;
	}
	foreach ( (array) $allowed as $entry ) {
		$entry = trim( (string) $entry );
		if ( '' === $entry ) {
			continue;
		}
		if ( false !== strpos( $entry, '/' ) ) {
			list( $subnet, $bits ) = explode( '/', $entry, 2 );
			$subnet_long           = ip2long( $subnet );
			$bits                  = (int) $bits;
			if ( false === $subnet_long || $bits < 1 || 32 < $bits ) {
				continue;
			}
			$mask = ( 0xFFFFFFFF << ( 32 - $bits ) ) & 0xFFFFFFFF;
			if ( ( $remote_long & $mask ) === ( $subnet_long & $mask ) ) {
				return true;
			}
		} elseif ( ip2long( $entry ) === $remote_long ) {
			return true;
		}
	}
	return false;
}

/**
 * Whether the total ( ta ) in a payment notice of ROBOT PAYMENT can be accepted for the order.
 * A different total is logged and not accepted.
 *
 * @param  int    $order_id Order ID.
 * @param  string $acting   Acting name.
 * @param  string $cod      Transaction number.
 * @param  array  $data     Notice data.
 * @return bool
 */
function usces_jpayment_notice_amount_accepted( $order_id, $acting, $cod, $data ) {
	if ( ! isset( $data['ta'] ) || ! is_scalar( $data['ta'] ) || '' === trim( (string) $data['ta'] ) ) {
		return true;
	}
	$expected       = USCES_ACTING_RETURN_GUARD::get_order_total_price( $order_id );
	$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( trim( (string) $data['ta'] ), $expected );
	if ( true === $amount_matched ) {
		return true;
	}
	$log = array(
		'acting' => $acting,
		'key'    => $cod,
		'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . $data['ta'] . ', order ' . $expected . ')' : 'AMOUNT NOT CHECKED',
		'data'   => $data,
	);
	usces_save_order_acting_error( $log );
	return ( false !== $amount_matched );
}

/**
 * Settlement Result Notification Processing.
 * usces_after_cart_instant
 */
function usces_action_acting_transaction() {
	global $usces, $wpdb;

	/* remise_card */
	if ( isset( $_POST['X-TRANID'] ) && ! isset( $_POST['OPT'] ) ) {
		// The browser return is not a notice: leave it to the return processing ( and never reject the shopper's browser below ).
		if ( isset( $_GET['acting_return'] ) && isset( $_GET['acting'] ) && 'remise_card' === $_GET['acting'] ) {
			return;
		}
		$data = array();
		foreach ( $_POST as $key => $value ) {
			$data[ $key ] = mb_convert_encoding( $value, 'UTF-8', 'SJIS' );
		}
		// The card notice changes the payment status and the member's card data: accept it only from the settlement company.
		REMISE_SETTLEMENT::get_instance()->acting_notice_ip_guard( $data, 'remise_card' );
		/* 決済エラーの場合は、エラーログを残してdie */
		if ( 0 != $data['X-ERRLEVEL'] ) {
			$log = array(
				'acting' => 'remise_card',
				'key'    => $data['S_TORIHIKI_NO'],
				'result' => $data['X-ERRCODE'],
				'data'   => $data,
			);
			usces_save_order_acting_error( $log );
			$status = ( isset( $_POST['CARIER_TYPE'] ) ) ? '900' : '800';
			die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
		}
		usces_log( 'remise acting_transaction : ' . print_r( $data, true ), 'acting_transaction.log' );

		$rand = wp_unslash( $_POST['X-S_TORIHIKI_NO'] );

		/* カード情報更新 */
		if ( '0000000' === substr( $rand, 0, 7 ) ) { /* card up */
			usces_log( 'remise card_update : ' . print_r( $data, true ), 'acting_transaction.log' );
			$update_ac_no    = ( isset( $_POST['X-AC_S_KAIIN_NO'] ) ) ? sanitize_text_field( wp_unslash( $_POST['X-AC_S_KAIIN_NO'] ) ) : null;
			$update_rejected = '';
			if ( null !== $update_ac_no ) {
				// Card update of WCEX DLSeller: S_TORIHIKI_NO is "0000000" + the random number saved by save_order_acting_data(),
				// and AC_S_KAIIN_NO is the member ID. Accept it only when the saved record belongs to the same member, and only once.
				if ( '' === $update_ac_no || ! ctype_digit( $update_ac_no ) || 0 === (int) $update_ac_no ) {
					$update_rejected = 'CARD UPDATE INVALID MEMBER';
				} elseif ( ! REMISE_SETTLEMENT::consume_dlseller_card_update_request( $rand, (int) $update_ac_no ) ) {
					$update_rejected = 'CARD UPDATE NOT REQUESTED';
				}
			} else {
				// Card update on the member page: S_TORIHIKI_NO is "0000000" + member ID.
				// Accept it only for the member who started the card update, and only once.
				$update_member_id = substr( $rand, 7 );
				if ( '' === $update_member_id || ! ctype_digit( $update_member_id ) || 0 === (int) $update_member_id ) {
					$update_rejected = 'CARD UPDATE INVALID MEMBER';
				} elseif ( ! REMISE_SETTLEMENT::consume_card_update_request( (int) $update_member_id ) ) {
					$update_rejected = 'CARD UPDATE NOT REQUESTED';
				}
			}
			if ( '' !== $update_rejected ) {
				$log = array(
					'acting' => 'remise_card',
					'key'    => $rand,
					'result' => $update_rejected,
					'data'   => $data,
				);
				usces_save_order_acting_error( $log );
				// Answer as received, so that Remise does not send the notice again.
				$status = ( isset( $_POST['CARIER_TYPE'] ) ) ? '900' : '800';
				die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
			}
			if ( null !== $update_ac_no ) {
				if ( isset( $_POST['X-EXPIRE'] ) ) {
					$expire      = wp_unslash( $_POST['X-EXPIRE'] );
					$limitofcard = substr( $expire, 0, 2 ) . '/' . substr( $expire, 2, 2 );
					$usces->set_member_meta_value( 'limitofcard', $limitofcard, (int) $update_ac_no );
				}
				if ( isset( $_POST['X-PARTOFCARD'] ) ) {
					$usces->set_member_meta_value( 'partofcard', wp_unslash( $_POST['X-PARTOFCARD'] ), (int) $update_ac_no );
				}
			} elseif ( isset( $_POST['X-PAYQUICKID'] ) ) {
				$member_id = substr( $rand, 7 );
				if ( $member_id ) {
					$usces->set_member_meta_value( 'remise_pcid', wp_unslash( $_POST['X-PAYQUICKID'] ), (int) $member_id );
					if ( isset( $_POST['X-EXPIRE'] ) ) {
						$expire      = wp_unslash( $_POST['X-EXPIRE'] );
						$limitofcard = substr( $expire, 0, 2 ) . '/' . substr( $expire, 2, 2 );
						$usces->set_member_meta_value( 'limitofcard', $limitofcard, (int) $member_id );
					}
					if ( isset( $_POST['X-PARTOFCARD'] ) ) {
						$usces->set_member_meta_value( 'partofcard', wp_unslash( $_POST['X-PARTOFCARD'] ), (int) $member_id );
					}
				}
			}

			$status = ( isset( $_POST['CARIER_TYPE'] ) ) ? '900' : '800';
			die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
		}

		$status      = ( isset( $_POST['CARIER_TYPE'] ) ) ? '900' : '800';
		$torihiki_no = sanitize_text_field( $rand );

		// When the notice has the amount, it must be the total saved on the confirmation page.
		$notice_amount = REMISE_SETTLEMENT::get_notice_amount( $data, array( 'X-TOTAL' ) );
		if ( null !== $notice_amount ) {
			$expected       = USCES_ACTING_RETURN_GUARD::get_acting_data_total( $torihiki_no );
			$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( $notice_amount, $expected );
			if ( true !== $amount_matched ) {
				$log = array(
					'acting' => 'remise_card',
					'key'    => $torihiki_no,
					'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . $notice_amount . ', order ' . $expected . ')' : 'AMOUNT NOT CHECKED',
					'data'   => $data,
				);
				usces_save_order_acting_error( $log );
			}
			if ( false === $amount_matched ) {
				die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
			}
		}

		// The payment is confirmed by this notice ( verified source and amount ).
		USCES_ACTING_RETURN_GUARD::set_verified_notice();
		usces_log( 'remise card transaction : ' . wp_unslash( $_POST['X-TRANID'] ), 'acting_transaction.log' );

		// No member is logged in while this notice ( from the settlement company's server ) is processed,
		// so save the card data to the member of the order saved at the confirmation page.
		// Without that member ( a guest order ), the logged-in member is used as before.
		$notice_member_id = usces_get_remise_notice_member_id( $rand );
		$notice_member_id = ( 0 < $notice_member_id ) ? $notice_member_id : '';
		if ( isset( $_POST['X-PAYQUICKID'] ) ) {
			$usces->set_member_meta_value( 'remise_pcid', wp_unslash( $_POST['X-PAYQUICKID'] ), $notice_member_id );
		}
		if ( isset( $_POST['X-AC_MEMBERID'] ) ) {
			$usces->set_member_meta_value( 'remise_memid', wp_unslash( $_POST['X-AC_MEMBERID'] ), $notice_member_id );
		}
		if ( isset( $_POST['X-EXPIRE'] ) ) {
			$expire      = wp_unslash( $_POST['X-EXPIRE'] );
			$limitofcard = substr( $expire, 0, 2 ) . '/' . substr( $expire, 2, 2 );
			$usces->set_member_meta_value( 'limitofcard', $limitofcard, $notice_member_id );
		}
		if ( isset( $_POST['X-PARTOFCARD'] ) ) {
			$usces->set_member_meta_value( 'partofcard', wp_unslash( $_POST['X-PARTOFCARD'] ), $notice_member_id );
		}

		// The browser return has already registered the order: remove "pending".
		$order_id = usces_get_remise_card_order_id( $torihiki_no );
		if ( $order_id ) {
			USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $torihiki_no );
			die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
		}

		$cart = $usces->cart->get_cart();
		/* カートが無い（セッションが無い）場合、エラーログを残し、ルミーズにはerrorを返却 */
		if ( empty( $cart ) ) {
			usces_log( 'remise card error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
			$log = array(
				'acting' => 'remise',
				'key'    => wp_unslash( $_POST['X-S_TORIHIKI_NO'] ),
				'result' => 'SESSION TIME OUT',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			// Keep a mark so that the order registered by the browser return is confirmed.
			usces_remise_card_keep_paid_notice( $torihiki_no, $data );
			die( 'SESSION TIME OUT' );

			/* セッションが存在する場合は、STATUSを返却 */
		} else {
			// The browser has not returned yet: register the order here ( with no payment status ).
			$usces->order_processing();
			$order_id = usces_get_remise_card_order_id( $torihiki_no );
			if ( $order_id ) {
				// The browser return finds the order by X-TRANID ( the notice URL may not carry the acting value ).
				if ( ! $usces->get_order_meta_value( 'trans_id', $order_id ) && isset( $_POST['X-TRANID'] ) ) {
					$usces->set_order_meta_value( 'trans_id', sanitize_text_field( wp_unslash( $_POST['X-TRANID'] ) ), $order_id );
				}
				USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $torihiki_no );
			} else {
				$log = array(
					'acting' => 'remise_card',
					'key'    => $torihiki_no,
					'result' => 'ORDER DATA REGISTERED ERROR',
					'data'   => $data,
				);
				usces_save_order_acting_error( $log );
				usces_remise_card_keep_paid_notice( $torihiki_no, $data );
			}
			die( '<SDBKDATA>STATUS=' . $status . '</SDBKDATA>' );
		}

		/* remise_conv */
	} elseif ( isset( $_POST['S_TORIHIKI_NO'] ) && isset( $_POST['REC_FLG'] ) ) {
		$data = array();
		foreach ( $_POST as $key => $value ) {
			$data[ $key ] = mb_convert_encoding( $value, 'UTF-8', 'SJIS' );
		}
		REMISE_SETTLEMENT::get_instance()->acting_notice_ip_guard( $data );

		$table_name      = $wpdb->prefix . 'usces_order';
		$table_meta_name = $wpdb->prefix . 'usces_order_meta';

		$mquery   = $wpdb->prepare( "SELECT order_id FROM $table_meta_name WHERE meta_key = %s AND meta_value = %s", 'settlement_id', wp_unslash( $_POST['S_TORIHIKI_NO'] ) );
		$order_id = $wpdb->get_var( $mquery );
		if ( null == $order_id ) {
			$log = array(
				'acting' => 'remise_conv',
				'key'    => wp_unslash( $_POST['S_TORIHIKI_NO'] ),
				'result' => 'ORDER DATA KEY ERROR',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'remise conv error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
			die( 'error1' );
		}

		// When the notice has the amount, it must be the order total.
		$notice_amount = REMISE_SETTLEMENT::get_notice_amount( $data, array( 'TOTAL' ) );
		if ( null !== $notice_amount ) {
			$expected       = USCES_ACTING_RETURN_GUARD::get_order_total_price( $order_id );
			$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( $notice_amount, $expected );
			if ( true !== $amount_matched ) {
				$log = array(
					'acting' => 'remise_conv',
					'key'    => sanitize_text_field( wp_unslash( $_POST['S_TORIHIKI_NO'] ) ),
					'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . $notice_amount . ', order ' . $expected . ')' : 'AMOUNT NOT CHECKED',
					'data'   => wp_unslash( $_POST ),
				);
				usces_save_order_acting_error( $log );
			}
			if ( false === $amount_matched ) {
				die( '<SDBKDATA>STATUS=800</SDBKDATA>' );
			}
		}

		$res = usces_change_order_receipt( $order_id, 'receipted' );
		if ( false === $res ) {
			$log = array(
				'acting' => 'remise_conv',
				'key'    => wp_unslash( $_POST['S_TORIHIKI_NO'] ),
				'result' => 'ORDER DATA UPDATE ERROR',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'remise conv error2 : ' . print_r( $data, true ), 'acting_transaction.log' );
			die( 'error2' );
		}

		$datastr = serialize( $data );
		$mquery  = $wpdb->prepare( "UPDATE $table_meta_name SET meta_value = %s WHERE meta_key = %s AND order_id = %d", $datastr, 'settlement_id', $order_id );
		$res = $wpdb->query( $mquery );
		if ( false === $res ) {
			$log = array(
				'acting' => 'remise_conv',
				'key'    => wp_unslash( $_POST['S_TORIHIKI_NO'] ),
				'result' => 'ORDER META DATA UPDATE ERROR',
				'data'   => wp_unslash( $_POST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'remise conv error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
			die( 'error3' );
		}

		usces_action_acting_getpoint( $order_id );

		usces_log( 'remise conv transaction : ' . wp_unslash( $_POST['S_TORIHIKI_NO'] ), 'acting_transaction.log' );
		die( '<SDBKDATA>STATUS=800</SDBKDATA>' );

		/* jpayment_card */
	} elseif ( isset( $_REQUEST['acting'] ) && 'jpayment_card' == $_REQUEST['acting'] ) {
		// The card notice ( kickback ) comes in the same form as the browser return; only the settlement company's servers are handled here.
		// The request is not stopped: the return processing that follows answers with the page, as the settlement company requires.
		$cod = ( isset( $_GET['cod'] ) && is_string( $_GET['cod'] ) ) ? sanitize_text_field( wp_unslash( $_GET['cod'] ) ) : '';
		if ( '' !== $cod && isset( $_GET['rst'] ) && 1 === (int) $_GET['rst'] && JPAYMENT_SETTLEMENT::get_instance()->is_notice_from_settlement() ) {
			$amount_matched = JPAYMENT_SETTLEMENT::get_instance()->is_kickback_amount_matched( $cod );
			if ( true !== $amount_matched ) {
				$log = array(
					'acting' => 'jpayment_card',
					'key'    => $cod,
					'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . ( isset( $_GET['ta'] ) ? sanitize_text_field( wp_unslash( $_GET['ta'] ) ) : '' ) . ')' : 'AMOUNT NOT CHECKED',
					'data'   => wp_unslash( $_GET ),
				);
				usces_save_order_acting_error( $log );
			}
			if ( false !== $amount_matched ) {
				// The payment is confirmed by this kickback ( verified source and amount ).
				// The order registered in this request ( the return processing that follows ) has no payment status.
				USCES_ACTING_RETURN_GUARD::set_verified_notice();
				$order_id = $wpdb->get_var( $wpdb->prepare( "SELECT `order_id` FROM {$wpdb->prefix}usces_order_meta WHERE `meta_key` = %s AND `meta_value` = %s", 'settlement_id', $cod ) );
				if ( $order_id ) {
					// The browser has already returned: remove "pending".
					USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $cod );
				} else {
					// No order yet: the mark is used when the order is registered ( in this request, or by the browser return ).
					USCES_ACTING_RETURN_GUARD::save_paid_notice( 'jpayment_card', $cod, wp_unslash( $_GET ) );
					// The browser return may have registered the order in the meantime.
					$order_id = $wpdb->get_var( $wpdb->prepare( "SELECT `order_id` FROM {$wpdb->prefix}usces_order_meta WHERE `meta_key` = %s AND `meta_value` = %s", 'settlement_id', $cod ) );
					if ( $order_id && USCES_ACTING_RETURN_GUARD::consume_paid_notice( 'jpayment_card', $cod ) ) {
						USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $cod );
					}
				}
			}
		}

		/* jpayment_conv */
	} elseif ( isset( $_REQUEST['acting'] ) && 'jpayment_conv' == $_REQUEST['acting'] && isset( $_GET['ap'] ) ) {
		switch ( $_GET['ap'] ) {
			case 'CPL_PRE': /* コンビニペーパーレス決済識別コード */
				break;

			case 'CPL': /* 入金確定 */
				JPAYMENT_SETTLEMENT::get_instance()->acting_notice_ip_guard();
				$acting = wp_unslash( $_REQUEST['acting'] );
				$data   = array();
				foreach ( $_GET as $key => $value ) {
					$data[ $key ] = esc_sql( $value );
				}
				$cod = ( isset( $data['cod'] ) ) ? $data['cod'] : '';

				$table_name      = $wpdb->prefix . 'usces_order';
				$table_meta_name = $wpdb->prefix . 'usces_order_meta';

				$query    = $wpdb->prepare( "SELECT order_id FROM $table_meta_name WHERE meta_key = %s AND meta_value = %s", 'settlement_id', $cod );
				$order_id = $wpdb->get_var( $query );
				if ( null == $order_id ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER DATA KEY ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error1' );
				}

				// When the notice has the total ( ta ), it must be the order total.
				if ( ! usces_jpayment_notice_amount_accepted( $order_id, $acting, $cod, $data ) ) {
					die( 'ROBOT PAYMENT' );
				}

				$res = usces_change_order_receipt( $order_id, 'receipted' );
				if ( false === $res ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER DATA UPDATE ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error2 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error2' );
				}

				$res = $usces->set_order_meta_value( 'acting_' . $acting, serialize( $data ), $order_id );
				if ( false === $res ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER META DATA UPDATE ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error3' );
				}

				usces_action_acting_getpoint( $order_id );

				usces_log( 'ROBOT PAYMENT conv transaction : ' . $data['gid'], 'acting_transaction.log' );
				die( 'ROBOT PAYMENT' );
				break;

			case 'CVS_CAN': /* 入金取消 */
				JPAYMENT_SETTLEMENT::get_instance()->acting_notice_ip_guard();
				$acting = wp_unslash( $_REQUEST['acting'] );
				$data   = array();
				foreach ( $_GET as $key => $value ) {
					$data[ $key ] = esc_sql( $value );
				}
				$cod = ( isset( $data['cod'] ) ) ? $data['cod'] : '';

				$table_name      = $wpdb->prefix . 'usces_order';
				$table_meta_name = $wpdb->prefix . 'usces_order_meta';

				$query    = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'settlement_id', $cod );
				$order_id = $wpdb->get_var( $query );
				if ( null == $order_id ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER DATA KEY ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error1' );
				}

				$res = usces_change_order_receipt( $order_id, 'noreceipt' );
				if ( false === $res ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER DATA UPDATE ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error2 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error2' );
				}

				$res = $usces->set_order_meta_value( 'acting_' . $acting, serialize( $data ), $order_id );
				if ( false === $res ) {
					$log = array(
						'acting' => $acting,
						'key'    => $cod,
						'result' => 'ORDER META DATA UPDATE ERROR',
						'data'   => $data,
					);
					usces_save_order_acting_error( $log );
					usces_log( 'ROBOT PAYMENT conv error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error3' );
				}

				usces_action_acting_getpoint( $order_id, false );

				usces_log( 'ROBOT PAYMENT conv transaction : ' . $data['gid'], 'acting_transaction.log' );
				die( 'ROBOT PAYMENT' );
				break;
		}

		/* jpayment_bank */
	} elseif ( isset( $_REQUEST['acting'] ) && 'jpayment_bank' == $_REQUEST['acting'] && isset( $_GET['ap'] ) ) {
		switch ( $_GET['ap'] ) {
			case 'BANK': /* 受付完了 */
				break;

			case 'BAN_SAL': /* 入金完了 */
				JPAYMENT_SETTLEMENT::get_instance()->acting_notice_ip_guard();
				if ( isset( $_GET['mf'] ) && '1' == wp_unslash( $_GET['mf'] ) ) { /* 入金マッチングの場合 */
					$acting = wp_unslash( $_REQUEST['acting'] );
					$data   = array();
					foreach ( $_GET as $key => $value ) {
						$data[ $key ] = esc_sql( $value );
					}
					$cod = ( isset( $data['cod'] ) ) ? $data['cod'] : '';

					$table_name      = $wpdb->prefix . 'usces_order';
					$table_meta_name = $wpdb->prefix . 'usces_order_meta';

					$query    = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'settlement_id', $cod );
					$order_id = $wpdb->get_var( $query );
					if ( null == $order_id ) {
						$log = array(
							'acting' => $acting,
							'key'    => $cod,
							'result' => 'ORDER DATA KEY ERROR',
							'data'   => $data,
						);
						usces_save_order_acting_error( $log );
						usces_log( 'ROBOT PAYMENT bank error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
						die( 'error1' );
					}

					// When the notice has the total ( ta ), it must be the order total.
					if ( ! usces_jpayment_notice_amount_accepted( $order_id, $acting, $cod, $data ) ) {
						die( 'ROBOT PAYMENT' );
					}

					$res = usces_change_order_receipt( $order_id, 'receipted' );
					if ( false === $res ) {
						$log = array(
							'acting' => $acting,
							'key'    => $cod,
							'result' => 'ORDER DATA UPDATE ERROR',
							'data'   => $data,
						);
						usces_save_order_acting_error( $log );
						usces_log( 'ROBOT PAYMENT bank error2 : ' . print_r( $data, true ), 'acting_transaction.log' );
						die( 'error2' );
					}

					$res = $usces->set_order_meta_value( 'acting_' . $acting, serialize( $data ), $order_id );
					if ( false === $res ) {
						$log = array(
							'acting' => $acting,
							'key'    => $cod,
							'result' => 'ORDER META DATA UPDATE ERROR',
							'data'   => $data,
						);
						usces_save_order_acting_error( $log );
						usces_log( 'ROBOT PAYMENT bank error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
						die( 'error3' );
					}

					usces_action_acting_getpoint( $order_id );
				}

				usces_log( 'ROBOT PAYMENT bank transaction : ' . $data['gid'], 'acting_transaction.log' );
				die( 'ROBOT PAYMENT' );
				break;
		}

		/* PayPal ipn */
	} elseif ( ! isset( $_GET['acting_return'] ) && ( isset( $_GET['acting'] ) && 'paypal_ipn' == wp_unslash( $_GET['acting'] ) ) ) {
		if ( file_exists( $usces->options['settlement_path'] . 'paypal.php' ) ) {
			$data = array();
			foreach ( $_REQUEST as $key => $value ) {
				$data[ $key ] = $value;
			}
			usces_log( 'paypal_ipn in ' . print_r( $data, true ), 'acting_transaction.log' );
			require_once( $usces->options['settlement_path'] . 'paypal.php' );
			$ipn_res = paypal_ipn_check( $usces_paypal_url );
			if ( true === $ipn_res[0] ) {
				// The notice has been verified with PayPal, so it may restore the saved order data to register the order.
				USCES_ACTING_RETURN_GUARD::set_verified_notice();
				$res = $usces->order_processing( $ipn_res );
				if ( 'ordercompletion' == $res ) {
					$usces->cart->crear_cart();
				} else {
					usces_log( 'paypal_ipn error : ' . print_r( $data, true ), 'acting_transaction.log' );
					die( 'error1' );
				}
				do_action( 'usces_action_paypal_ipn', $res, $ipn_res );
			}
			usces_log( 'PayPal IPN transaction : ' . wp_unslash( $_REQUEST['txn_id'] ), 'acting_transaction.log' );
		}
		die( 'PayPal' );

		/* telecom edy 提供対象外のため無効化. CVE-2026-19887(PHP Object Injection)対応.
	} elseif ( isset( $_REQUEST['clientip'] ) && isset( $_REQUEST['sendid'] ) && ( isset( $_REQUEST['acting'] ) && 'telecom_edy' == $_REQUEST['acting'] ) ) {
		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}
		usces_log( 'telecom edy : ' . print_r( $data, true ), 'acting_transaction.log' );

	} elseif ( isset( $_REQUEST['clientip'] ) && isset( $_REQUEST['sendid'] ) && isset( $_REQUEST['edy'] ) ) {
		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}
		if ( 'yes' === wp_unslash( $_REQUEST['rel'] ) && isset( $_REQUEST['option'] ) ) {
			$table_meta_name          = $wpdb->prefix . 'usces_order_meta';
			$mquery                   = $wpdb->prepare( "SELECT order_id, meta_value FROM $table_meta_name WHERE meta_key = %s", wp_unslash( $_REQUEST['option'] ) );
			$mvalue                   = $wpdb->get_row( $mquery, ARRAY_A );
			$value                    = wel_safe_maybe_unserialize( $mvalue['meta_value'] );
			$_SESSION['usces_cart']   = $value['usces_cart'];
			$_SESSION['usces_entry']  = $value['usces_entry'];
			$_SESSION['usces_member'] = $value['usces_member'];
			$res                      = $usces->order_processing();
			if ( 'ordercompletion' == $res ) {
				$query = $wpdb->prepare( "DELETE FROM $table_meta_name WHERE meta_key = %s", wp_unslash( $_REQUEST['option'] ) );
				$res   = $wpdb->query( $query );
				usces_log( 'telecom edy - Payment confirmation : ' . print_r( $data, true ), 'acting_transaction.log' );
			} else {
				$log = array(
					'acting' => 'telecom_edy',
					'key'    => wp_unslash( $_REQUEST['option'] ),
					'result' => 'ORDER DATA REGISTERED ERROR',
					'data'   => wp_unslash( $_REQUEST ),
				);
				usces_save_order_acting_error( $log );
				usces_log( 'telecom edy - Error 1 : ' . print_r( $data, true ), 'acting_transaction.log' );
			}
		} else {
			$log = array(
				'acting' => 'telecom_edy',
				'key'    => wp_unslash( $_REQUEST['option'] ),
				'result' => wp_unslash( $_REQUEST['rel'] ),
				'data'   => wp_unslash( $_REQUEST ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'telecom edy - Error 2 : ' . print_r( $data, true ), 'acting_transaction.log' );
		}
		die( 'SuccessOK' );
		*/

		/* telecom credit */
	} elseif ( isset( $_REQUEST['clientip'] ) && isset( $_REQUEST['sendid'] ) && isset( $_REQUEST['rel'] ) ) {
		$acting_clientip = ( isset( $usces->options['acting_settings']['telecom']['clientip'] ) ) ? (string) $usces->options['acting_settings']['telecom']['clientip'] : '';
		if ( '' === $acting_clientip || (string) wp_unslash( $_REQUEST['clientip'] ) !== $acting_clientip ) {
			/* 設定済みクライアントIPと一致しない通知は正規のものではないため記録せず終了 */
			die( 'SuccessOK' );
		}
		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}
		// Only a notice from Telecom Credit's servers confirms the payment ( the client IP is shown on the confirmation page ).
		$telecom_source_allowed = TELECOM_SETTLEMENT::get_instance()->is_acting_notice_ip_allowed();
		if ( 'yes' === wp_unslash( $_REQUEST['rel'] ) && isset( $_REQUEST['option'] ) ) {
			// A notice whose amount differs from the total saved on the confirmation page is logged in the settlement error log.
			$notice_option  = ( is_string( $_REQUEST['option'] ) ) ? sanitize_text_field( wp_unslash( $_REQUEST['option'] ) ) : '';
			$notice_money   = ( isset( $_REQUEST['money'] ) && is_string( $_REQUEST['money'] ) ) ? ltrim( sanitize_text_field( wp_unslash( $_REQUEST['money'] ) ), '$' ) : null;
			$expected       = USCES_ACTING_RETURN_GUARD::get_acting_data_total( $notice_option );
			$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( $notice_money, $expected );
			if ( false === $amount_matched ) {
				$log = array(
					'acting' => 'telecom_card',
					'key'    => $notice_option,
					'result' => 'AMOUNT MISMATCH (notice ' . $notice_money . ', order ' . $expected . ')',
					'data'   => wp_unslash( $_REQUEST ),
				);
				usces_save_order_acting_error( $log );
			} elseif ( true === $amount_matched && $telecom_source_allowed ) {
				// The verified notice: remove "pending" from the order, or keep a mark for the browser return.
				TELECOM_SETTLEMENT::get_instance()->accept_verified_notice(
					$notice_option,
					array(
						'option' => $notice_option,
						'money'  => $notice_money,
						'sendid' => ( is_string( $_REQUEST['sendid'] ) ) ? sanitize_text_field( wp_unslash( $_REQUEST['sendid'] ) ) : '',
					)
				);
			}
		} else {
			$log = array(
				'acting' => 'telecom_card',
				'key'    => wp_unslash( $_REQUEST['option'] ),
				'result' => wp_unslash( $_REQUEST['rel'] ),
				'data'   => wp_unslash( $_REQUEST ),
			);
			usces_save_order_acting_error( $log );
		}
		usces_log( 'telecom card ( source ' . ( $telecom_source_allowed ? 'allowed' : 'not allowed' ) . ' ) : ' . print_r( $data, true ), 'acting_transaction.log' );
		die( 'SuccessOK' );

		/* digitalcheck card */
	} elseif ( isset( $_REQUEST['SID'] ) && isset( $_REQUEST['FUKA'] ) && 'acting_digitalcheck_card' == substr( wp_unslash( $_REQUEST['FUKA'] ), 0, 24 ) ) {
		if ( isset( $_GET['acting_return'] ) && isset( $_GET['acting'] ) && 'digitalcheck_card' === $_GET['acting'] ) {
			return;
		}

		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}
		$sid = ( isset( $data['SID'] ) ) ? $data['SID'] : '';

		if ( isset( $data['SEQ'] ) ) {
			DIGITALCHECK_SETTLEMENT::get_instance()->acting_notice_ip_guard( $data, 'digitalcheck_card' );
			// The source address is verified ( the request stops above otherwise ), so the notice may restore the saved order data to register the order.
			USCES_ACTING_RETURN_GUARD::set_verified_notice();

			// When the notice has the amount, it must be the total saved on the confirmation page.
			$notice_amount = DIGITALCHECK_SETTLEMENT::get_notice_amount( $data );
			if ( null !== $notice_amount ) {
				$expected       = USCES_ACTING_RETURN_GUARD::get_acting_data_total( $sid );
				$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( $notice_amount, $expected );
				if ( true !== $amount_matched ) {
					$log = array(
						'acting' => 'digitalcheck_card',
						'key'    => $sid,
						'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . $notice_amount . ', order ' . $expected . ')' : 'AMOUNT NOT CHECKED',
						'data'   => wp_unslash( $_REQUEST ),
					);
					usces_save_order_acting_error( $log );
				}
				if ( false === $amount_matched ) {
					header( 'Content-Type: text/plain; charset=Shift_JIS' );
					die( "0\r\n" );
				}
			}

			$table_meta_name = $wpdb->prefix . 'usces_order_meta';
			$query           = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'SID', $sid );
			$order_id        = $wpdb->get_var( $query );
			if ( ! $order_id ) {
				$acting_opts = $usces->options['acting_settings']['digitalcheck'];
				$ip_user_id  = substr( $data['FUKA'], 24 );
				if ( 'on' == $acting_opts['card_user_id'] && ! empty( $ip_user_id ) ) {
					// Register the user ID only for the member who placed the order:
					// the member saved with the order data under the SID on the confirmation page ( the order is registered with the same data ).
					$saved_order     = usces_get_acting_data( $sid );
					$order_member    = ( ! empty( $saved_order['usces_member'] ) && is_array( $saved_order['usces_member'] ) ) ? $saved_order['usces_member'] : $usces->get_member();
					$order_member_id = ( is_array( $order_member ) && ! empty( $order_member['ID'] ) ) ? (int) $order_member['ID'] : 0;
					if ( ctype_digit( (string) $ip_user_id ) && 0 < $order_member_id && (int) $ip_user_id === $order_member_id ) {
						$usces->set_member_meta_value( 'digitalcheck_ip_user_id', $order_member_id, $order_member_id );
					} else {
						$log = array(
							'acting' => 'digitalcheck_card',
							'key'    => $sid,
							'result' => 'USER ID MISMATCH (fuka ' . $ip_user_id . ', order member ' . $order_member_id . ')',
							'data'   => wp_unslash( $_REQUEST ),
						);
						usces_save_order_acting_error( $log );
					}
				}

				$res = $usces->order_processing();
				if ( 'ordercompletion' == $res ) {
					$order_id = $usces->cart->get_order_entry( 'ID' );
					$usces->set_order_meta_value( 'acting_digitalcheck_card', serialize( $data ), $order_id );
					$usces->set_order_meta_value( 'wc_trans_id', $sid, $order_id );
				} else {
					$log = array(
						'acting' => 'digitalcheck_card',
						'key'    => $sid,
						'result' => 'ORDER DATA REGISTERED ERROR',
						'data'   => wp_unslash( $_REQUEST ),
					);
					usces_save_order_acting_error( $log );
					// usces_log( 'digitalcheck card : order processing error', 'acting_transaction.log' );
					$order_id = 0;
				}
			} else {
				$usces->set_order_meta_value( 'acting_digitalcheck_card', serialize( $data ), $order_id );
			}

			if ( $order_id ) {
				// The payment is confirmed by this notice: remove "pending" ( the order registered in this notice has none ).
				USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $sid );
			} else {
				// No order yet: keep a mark so that the order registered later by the browser return is confirmed.
				USCES_ACTING_RETURN_GUARD::save_paid_notice( 'digitalcheck_card', $sid, $data );
				// The browser return may have registered the order in the meantime.
				$order_id = $wpdb->get_var( $wpdb->prepare( "SELECT `order_id` FROM {$wpdb->prefix}usces_order_meta WHERE `meta_key` = %s AND `meta_value` = %s", 'SID', $sid ) );
				if ( $order_id && USCES_ACTING_RETURN_GUARD::consume_paid_notice( 'digitalcheck_card', $sid ) ) {
					USCES_ACTING_RETURN_GUARD::mark_order_settled( $order_id, $sid );
				}
			}

			header( 'Content-Type: text/plain; charset=Shift_JIS' );
			die( "0\r\n" );

		} elseif ( isset( $data['purchase'] ) ) {
			return;

		} else {
			$table_meta_name = $wpdb->prefix . 'usces_order_meta';
			$query           = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'SID', $sid );
			$order_id        = $wpdb->get_var( $query );
			if ( $order_id ) {
				header( 'Content-Type: text/plain; charset=Shift_JIS' );
				die( "0\r\n" );
			}
		}

		header( 'Content-Type: text/plain; charset=Shift_JIS' );
		die( "0\r\n" );

		/* digitalcheck conv */
	} elseif ( isset( $_REQUEST['SID'] ) && isset( $_REQUEST['FUKA'] ) && 'acting_digitalcheck_conv' == substr( wp_unslash( $_REQUEST['FUKA'] ), 0, 24 ) ) {
		if ( isset( $_GET['acting_return'] ) && isset( $_GET['acting'] ) && 'digitalcheck_conv' === $_GET['acting'] ) {
			return;
		}

		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}
		$sid = ( isset( $data['SID'] ) ) ? $data['SID'] : '';

		if ( isset( $data['SEQ'] ) ) {
			DIGITALCHECK_SETTLEMENT::get_instance()->acting_notice_ip_guard( $data );
			$table_name      = $wpdb->prefix . 'usces_order';
			$table_meta_name = $wpdb->prefix . 'usces_order_meta';
			$query           = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'SID', $sid );
			$order_id        = $wpdb->get_var( $query );
			if ( null == $order_id ) {
				$log = array(
					'acting' => 'digitalcheck_conv',
					'key'    => $sid,
					'result' => 'ORDER DATA KEY ERROR',
					'data'   => wp_unslash( $_REQUEST ),
				);
				usces_save_order_acting_error( $log );
				usces_log( 'digitalcheck conv error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
				header( 'Content-Type: text/plain; charset=Shift_JIS' );
				die( "9\r\n" );
			}

			if ( isset( $data['CVS'] ) ) { /* 入金 */
				// When the notice has the amount, it must be the order total.
				$notice_amount = DIGITALCHECK_SETTLEMENT::get_notice_amount( $data );
				if ( null !== $notice_amount ) {
					$expected       = USCES_ACTING_RETURN_GUARD::get_order_total_price( $order_id );
					$amount_matched = USCES_ACTING_RETURN_GUARD::is_amount_matched( $notice_amount, $expected );
					if ( true !== $amount_matched ) {
						$log = array(
							'acting' => 'digitalcheck_conv',
							'key'    => $sid,
							'result' => ( false === $amount_matched ) ? 'AMOUNT MISMATCH (notice ' . $notice_amount . ', order ' . $expected . ')' : 'AMOUNT NOT CHECKED',
							'data'   => wp_unslash( $_REQUEST ),
						);
						usces_save_order_acting_error( $log );
					}
					if ( false === $amount_matched ) {
						header( 'Content-Type: text/plain; charset=Shift_JIS' );
						die( "0\r\n" );
					}
				}

				$res = usces_change_order_receipt( $order_id, 'receipted' );
				if ( false === $res ) {
					$log = array(
						'acting' => 'digitalcheck_conv',
						'key'    => $sid,
						'result' => 'ORDER DATA UPDATE ERROR',
						'data'   => wp_unslash( $_REQUEST ),
					);
					usces_save_order_acting_error( $log );
					usces_log( 'digitalcheck conv error2 : ' . print_r( $data, true ), 'acting_transaction.log' );
					header( 'Content-Type: text/plain; charset=Shift_JIS' );
					die( "9\r\n" );
				}

				usces_action_acting_getpoint( $order_id );

			} else { /* 取消 */
				$res = usces_change_order_receipt( $order_id, 'noreceipt' );
				if ( false === $res ) {
					$log = array(
						'acting' => 'digitalcheck_conv',
						'key'    => $sid,
						'result' => 'ORDER DATA UPDATE ERROR',
						'data'   => wp_unslash( $_REQUEST ),
					);
					usces_save_order_acting_error( $log );
					usces_log( 'digitalcheck conv error3 : ' . print_r( $data, true ), 'acting_transaction.log' );
					header( 'Content-Type: text/plain; charset=Shift_JIS' );
					die( "9\r\n" );
				}

				usces_action_acting_getpoint( $order_id, false );
			}

			$usces->set_order_meta_value( 'acting_digitalcheck_conv', serialize( $data ), $order_id );

			$dquery = $wpdb->prepare( "DELETE FROM $table_meta_name WHERE meta_key = %s", $sid );
			$res    = $wpdb->query( $dquery );

			header( 'Content-Type: text/plain; charset=Shift_JIS' );
			die( "0\r\n" );

		} else {
			if ( isset( $data['CVS'] ) && isset( $data['SHNO'] ) ) { /* 決済 */
				DIGITALCHECK_SETTLEMENT::get_instance()->acting_notice_ip_guard( $data );
				// The source address is verified ( the request stops above otherwise ), so the notice may restore the saved order data to register the order.
				USCES_ACTING_RETURN_GUARD::set_verified_notice();
				$table_meta_name = $wpdb->prefix . 'usces_order_meta';
				$query           = $wpdb->prepare( "SELECT `order_id` FROM $table_meta_name WHERE `meta_key` = %s AND `meta_value` = %s", 'SID', $sid );
				$order_id        = $wpdb->get_var( $query );
				if ( $order_id ) {
					$usces->set_order_meta_value( 'acting_digitalcheck_conv', serialize( $data ), $order_id );

				} else {
					$res = $usces->order_processing();
					if ( 'ordercompletion' == $res ) {
						$usces->set_order_meta_value( 'acting_digitalcheck_conv', serialize( $data ), $order_id );
						$usces->set_order_meta_value( 'wc_trans_id', $sid, $order_id );
					} else {
						$log = array(
							'acting' => 'digitalcheck_conv',
							'key'    => $sid,
							'result' => 'ORDER DATA REGISTERED ERROR',
							'data'   => wp_unslash( $_REQUEST ),
						);
						usces_save_order_acting_error( $log );
						usces_log( 'digitalcheck conv : order processing error', 'acting_transaction.log' );
					}
				}

				header( 'Content-Type: text/plain; charset=Shift_JIS' );
				die( "0\r\n" );

			} elseif ( isset( $data['purchase'] ) ) {

			} else {
				$permalink_structure = get_option( 'permalink_structure' );
				$delim               = ( ! $usces->use_ssl && $permalink_structure ) ? '?' : '&';
				header( 'location: ' . USCES_CART_URL . $delim . 'acting=digitalcheck_conv&acting_return=1&SID=' . $sid );
				exit;
			}
		}

		/* mizuho card */
	} elseif ( ( isset( $_GET['p_ver'] ) && '0200' == wp_unslash( $_GET['p_ver'] ) ) && ( isset( $_GET['bkcode'] ) && 'bg01' == wp_unslash( $_GET['bkcode'] ) ) ) {
		usces_log( 'mizuho card : ' . print_r( wp_unslash( $_GET ), true ), 'acting_transaction.log' );
		$stran               = ( array_key_exists( 'stran', $_REQUEST ) ) ? wp_unslash( $_REQUEST['stran'] ) : '';
		$mbtran              = ( array_key_exists( 'mbtran', $_REQUEST ) ) ? wp_unslash( $_REQUEST['mbtran'] ) : '';
		$rsltcd              = ( array_key_exists( 'rsltcd', $_REQUEST ) ) ? wp_unslash( $_REQUEST['rsltcd'] ) : '';
		$rsltdcd             = ( array_key_exists( 'rsltdcd', $_REQUEST ) ) ? wp_unslash( $_REQUEST['rsltdcd'] ) : '';
		$permalink_structure = get_option( 'permalink_structure' );
		$delim               = ( ! $usces->use_ssl && $permalink_structure ) ? '?' : '&';
		if ( '108' == substr( $rsltcd, 0, 3 ) || '208' == substr( $rsltcd, 0, 3 ) || '308' == substr( $rsltcd, 0, 3 ) ) { /* キャンセル */
			header( 'location: ' . USCES_CART_URL . $delim . 'confirm=1' );
		} elseif ( '109' == substr( $rsltcd, 0, 3 ) || '209' == substr( $rsltcd, 0, 3 ) || '309' == substr( $rsltcd, 0, 3 ) ) { /* エラー */
			$log = array(
				'acting' => 'mizuho_card',
				'key'    => $stran,
				'result' => $rsltcd,
				'data'   => wp_unslash( $_GET ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'mizuho card : ' . print_r( wp_unslash( $_GET ), true ), 'acting_transaction.log' );
			header( 'location: ' . USCES_CART_URL . $delim . 'acting=mizuho_card&acting_return=0&rsltdcd=' . $rsltdcd );
		} else {
			// The check value of the return ( rchksum ): only here, before the return is sent on to the cart page without it.
			if ( '000' === substr( (string) $rsltcd, 0, 3 ) && class_exists( 'MIZUHO_SETTLEMENT' ) ) {
				MIZUHO_SETTLEMENT::get_instance()->check_card_return( (string) $stran, wp_unslash( $_GET ) );
			}
			header( 'location: ' . USCES_CART_URL . $delim . 'acting=mizuho_card&acting_return=1&stran=' . $stran . '&mbtran=' . $mbtran . '&rsltcd=' . $rsltcd );
		}
		die();

		/* mizuho conv 提供対象外のため無効化。
	} elseif ( ( isset( $_GET['p_ver'] ) && '0200' == wp_unslash( $_GET['p_ver'] ) ) && ( isset( $_GET['bkcode'] ) && ( 'cv01' == wp_unslash( $_GET['bkcode'] ) || 'cv02' == wp_unslash( $_GET['bkcode'] ) ) ) ) {
		usces_log( 'mizuho conv : ' . print_r( $_GET, true ), 'acting_transaction.log' );
		$stran               = ( array_key_exists( 'stran', $_REQUEST ) ) ? wp_unslash( $_REQUEST['stran'] ) : '';
		$mbtran              = ( array_key_exists( 'mbtran', $_REQUEST ) ) ? wp_unslash( $_REQUEST['mbtran'] ) : '';
		$bktrans             = ( array_key_exists( 'bktrans', $_REQUEST ) ) ? wp_unslash( $_REQUEST['bktrans'] ) : '';
		$tranid              = ( array_key_exists( 'tranid', $_REQUEST ) ) ? wp_unslash( $_REQUEST['tranid'] ) : '';
		$tdate               = ( array_key_exists( 'tdate', $_REQUEST ) ) ? wp_unslash( $_REQUEST['tdate'] ) : '';
		$rsltcd              = ( array_key_exists( 'rsltcd', $_REQUEST ) ) ? wp_unslash( $_REQUEST['rsltcd'] ) : '';
		$permalink_structure = get_option( 'permalink_structure' );
		$delim               = ( ! $usces->use_ssl && $permalink_structure ) ? '?' : '&';
		if ( '' != $tdate ) { // 入金通知
			$data = array();
			foreach ( $_REQUEST as $key => $value ) {
				$data[ $key ] = $value;
			}
			if ( '0000000000000' == $rsltcd ) {
				$table_name      = $wpdb->prefix . 'usces_order';
				$table_meta_name = $wpdb->prefix . 'usces_order_meta';

				$query    = $wpdb->prepare( "SELECT order_id FROM $table_meta_name WHERE meta_key = %s AND meta_value = %s", 'stran', $stran );
				$order_id = $wpdb->get_var( $query );
				if ( null == $order_id ) {
					$log = array(
						'acting' => 'mizuho_conv',
						'key'    => $stran,
						'result' => 'ORDER DATA KEY ERROR',
						'data'   => wp_unslash( $_GET ),
					);
					usces_save_order_acting_error( $log );
					usces_log( 'mizuho conv error1 : ' . print_r( $data, true ), 'acting_transaction.log' );
				} else {
					$res = usces_change_order_receipt( $order_id, 'receipted' );
					if ( false === $res ) {
						$log = array(
							'acting' => 'mizuho_conv',
							'key'    => $stran,
							'result' => 'ORDER DATA UPDATE ERROR',
							'data'   => wp_unslash( $_GET ),
						);
						usces_save_order_acting_error( $log );
						usces_log( 'mizuho conv error2 : ' . print_r( $data, true ), 'acting_transaction.log' );

					} else {
						usces_action_acting_getpoint( $order_id );

						$usces->set_order_meta_value( 'acting_mizuho_conv', serialize( $data ), $order_id );

						$dquery = $wpdb->prepare( "DELETE FROM $table_meta_name WHERE meta_key = %s", $stran );
						$res    = $wpdb->query( $dquery );
					}
				}
			} else {
				usces_log( 'mizuho conv : ' . print_r( wp_unslash( $_GET ), true ), 'acting_transaction.log' );
			}
		} elseif ( '108' == substr( $rsltcd, 0, 3 ) || '208' == substr( $rsltcd, 0, 3 ) || '308' == substr( $rsltcd, 0, 3 ) ) { // キャンセル
			header( 'location: ' . USCES_CART_URL . $delim . 'confirm=1' );
		} elseif ( '109' == substr( $rsltcd, 0, 3 ) || '209' == substr( $rsltcd, 0, 3 ) || '309' == substr( $rsltcd, 0, 3 ) ) { // エラー
			$log = array(
				'acting' => 'mizuho_conv',
				'key'    => $stran,
				'result' => $rsltcd,
				'data'   => wp_unslash( $_GET ),
			);
			usces_save_order_acting_error( $log );
			usces_log( 'mizuho conv : ' . print_r( wp_unslash( $_GET ), true ), 'acting_transaction.log' );
			header( 'location: ' . USCES_CART_URL . $delim . 'acting=mizuho_card&acting_return=0' );
		} else {
			header( 'location: ' . USCES_CART_URL . $delim . 'acting=mizuho_conv&acting_return=1&stran=' . $stran . '&mbtran=' . $mbtran . '&bktrans=' . wp_unslash( $_GET['bktrans'] ) . '&tranid=' . $tranid . '&rsltcd=' . $rsltcd );
		}
		die();
		*/

		/* AnotherLane credit */
	} elseif ( isset( $_REQUEST['SiteId'] ) && isset( $_REQUEST['TransactionId'] ) && isset( $_REQUEST['Result'] ) ) {
		// AnotherLane のカード決済を利用していないサイトでは受け付けない.
		if ( ! ANOTHERLANE_SETTLEMENT::get_instance()->is_activate_card() || empty( $usces->options['acting_settings']['anotherlane']['siteid'] ) ) {
			exit;
		}

		$data = array();
		foreach ( $_REQUEST as $key => $value ) {
			$data[ $key ] = $value;
		}

		$acting_opts = $usces->options['acting_settings']['anotherlane'];
		if ( ! isset( $_REQUEST['KickType'] ) && isset( $_REQUEST['TransactionId'] ) ) {
			$permalink_structure = get_option( 'permalink_structure' );
			$delim               = ( ! $usces->use_ssl && $permalink_structure ) ? '?' : '&';
			if ( $acting_opts['siteid'] == wp_unslash( $_REQUEST['SiteId'] ) && 'NG' == wp_unslash( $_REQUEST['Result'] ) ) {
				$log = array(
					'acting' => 'anotherlane_card',
					'key'    => wp_unslash( $_REQUEST['TransactionId'] ),
					'result' => wp_unslash( $_REQUEST['Result'] ),
					'data'   => wp_unslash( $_REQUEST ),
				);
				usces_save_order_acting_error( $log );
				header( 'location: ' . USCES_CART_URL . $delim . 'confirm=1' );
				exit;
			} elseif ( $acting_opts['siteid'] == wp_unslash( $_REQUEST['SiteId'] ) && 'OK' == wp_unslash( $_REQUEST['Result'] ) ) {
				header( 'location: ' . USCES_CART_URL . $delim . 'acting=anotherlane_card&acting_return=1' );
				exit;
			}
		} elseif ( isset( $_REQUEST['KickType'] ) && $acting_opts['siteid'] == wp_unslash( $_GET['SiteId'] ) && 'OK' == wp_unslash( $_GET['Result'] ) ) {
			// A notice not from AnotherLane's servers registers nothing ( checked only when their addresses are set ).
			if ( ! ANOTHERLANE_SETTLEMENT::get_instance()->is_acting_notice_ip_allowed() ) {
				$log = array(
					'acting' => 'anotherlane_card',
					'key'    => $data['TransactionId'],
					'result' => 'NOT REGISTERED ( NOT FROM THE NOTICE SERVERS )',
					'data'   => array(
						'rand'          => ( isset( $data['rand'] ) && is_string( $data['rand'] ) ) ? sanitize_text_field( wp_unslash( $data['rand'] ) ) : '',
						'TransactionId' => $data['TransactionId'],
						'remote_addr'   => ( isset( $_SERVER['REMOTE_ADDR'] ) ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '',
					),
				);
				usces_save_order_acting_error( $log );
				exit;
			}
			$table_meta_name = $wpdb->prefix . 'usces_order_meta';
			$query           = $wpdb->prepare( "SELECT order_id FROM $table_meta_name WHERE meta_key = %s AND meta_value = %s", 'TransactionId', $data['TransactionId'] );
			$order_id        = $wpdb->get_var( $query );
			if ( ! $order_id ) {
				// Only one order for one confirmation: a notice with another TransactionId for the same rand registers nothing.
				$kick_rand = ( isset( $data['rand'] ) && is_string( $data['rand'] ) ) ? sanitize_text_field( wp_unslash( $data['rand'] ) ) : '';
				$kick_mark = ANOTHERLANE_SETTLEMENT::claim_kick_notice( $kick_rand );
				if ( ! $kick_mark ) {
					$log = array(
						'acting' => 'anotherlane_card',
						'key'    => $data['TransactionId'],
						'result' => 'NOT REGISTERED ( THE CONFIRMATION IS UNKNOWN OR ALREADY ORDERED )',
						'data'   => array(
							'rand'          => $kick_rand,
							'TransactionId' => $data['TransactionId'],
						),
					);
					usces_save_order_acting_error( $log );
					exit;
				}
				$res = $usces->order_processing();
				if ( 'ordercompletion' == $res ) {
					$usces->set_order_meta_value( 'wc_trans_id', $data['TransactionId'], $order_id );
					usces_log( 'AnotherLane [OK] transaction : ' . $data['TransactionId'], 'acting_transaction.log' );
				} else {
					ANOTHERLANE_SETTLEMENT::release_kick_notice( $kick_mark );
					$log = array(
						'acting' => 'anotherlane_card',
						'key'    => $data['TransactionId'],
						'result' => 'ORDER DATA REGISTERED ERROR',
						'data'   => wp_unslash( $_GET ),
					);
					usces_save_order_acting_error( $log );
					usces_log( 'AnotherLane order processing error : ' . print_r( $data, true ), 'acting_transaction.log' );
				}
			}
		} else {
			$log = array(
				'acting' => 'anotherlane_card',
				'key'    => $data['TransactionId'],
				'result' => $data['Result'],
				'data'   => wp_unslash( $_GET ),
			);
			usces_save_order_acting_error( $log );
		}
		exit;
	}
}
