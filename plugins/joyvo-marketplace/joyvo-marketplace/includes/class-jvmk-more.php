<?php
// phpcs:disable WordPress.Security.NonceVerification.Missing -- every form handler in this file starts with JVMK_Dashboard::guard() or self::visitor(), which calls check_admin_referer() before any posted value is read.
/**
 * Everything else a marketplace needs: review replies, product questions, follow / save, contact the seller, abuse reports,
 * product options (variations) and the approval e-mails. Store staff, custom commission, seller coupons, the verified badge
 * and announcements come with Pro (pro/, not in the WordPress.org build).
 *
 * @package JoyvoMarketplace
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marketplace extras.
 */
class JVMK_More {

	const OWNER_ONLY = array( 'withdraw', 'store', 'team', 'verify', 'staff_add', 'staff_remove' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_types' ) );
		foreach ( array( 'follow', 'favorite', 'contact', 'report', 'ask', 'answer', 'reply' ) as $a ) {
			add_action( 'admin_post_jvmk_' . $a, array( __CLASS__, 'handle_' . $a ) );
		}
		add_action( 'jvmk_store_header', array( __CLASS__, 'store_header' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_actions' ), 7 );
		add_filter( 'woocommerce_product_tabs', array( __CLASS__, 'qa_tab' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'product_status' ), 10, 3 );
		add_action( 'wp_head', array( __CLASS__, 'store_meta' ), 1 );
		add_action( 'init', array( __CLASS__, 'account_endpoint' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'account_menu' ), 20 );
		add_action( 'woocommerce_account_jvmk-saved_endpoint', array( __CLASS__, 'account_saved' ) );
	}

	/**
	 * Abuse reports (announcements to sellers come with Pro).
	 */
	public static function register_types() {
		register_post_type( 'jvmk_report', array( 'public' => false, 'show_ui' => false, 'supports' => array( 'title' ) ) );
	}

	/* ── who acts for which store ───────────────────────────────────────── */

	/**
	 * The store this user works on: their own, or the one they are staff of.
	 *
	 * @param int $uid User.
	 * @return int Seller id (0 = none).
	 */
	public static function acting_vendor( $uid ) {
		$uid = (int) $uid;
		// Pro adds store staff (jvmk_acting_vendor); the free plugin acts for a seller's own store only.
		return (int) apply_filters( 'jvmk_acting_vendor', JVMK_Vendor::is_vendor( $uid ) ? $uid : 0, $uid );
	}

	/**
	 * Staff role, or 'owner'.
	 *
	 * @param int $uid User.
	 * @return string owner | manager | orders | ''
	 */
	public static function role( $uid ) {
		if ( JVMK_Vendor::is_vendor( (int) $uid ) ) {
			return 'owner';
		}
		return (string) apply_filters( 'jvmk_staff_role', '', (int) $uid );
	}

	/**
	 * May this user do this action for their store?
	 *
	 * @param int    $uid    User.
	 * @param string $action Dashboard action / tab.
	 * @return bool
	 */
	public static function can( $uid, $action ) {
		$role = self::role( $uid );
		if ( 'owner' === $role ) {
			return true;
		}
		if ( in_array( $action, self::OWNER_ONLY, true ) || 'earnings' === $action ) {
			return false;
		}
		if ( 'orders' === $role ) {
			return in_array( $action, array( 'overview', 'orders', 'ship', 'questions', 'answer', 'returns', 'return_decide', 'reviews', 'reply' ), true );
		}
		return 'manager' === $role;
	}

	/* ── commission ─────────────────────────────────────────────────────── */

	/**
	 * Commission for a seller's product: the marketplace rate (Pro: the seller's own, else the category's).
	 *
	 * @param int $vendor     Seller.
	 * @param int $product_id Product.
	 * @return float Percent.
	 */
	public static function rate_for( $vendor, $product_id ) {
		// One marketplace rate; Pro adds a rate per seller and per category (jvmk_commission_rate).
		return (float) apply_filters( 'jvmk_commission_rate', (float) JVMK_Settings::get( 'commission' ), (int) $vendor, (int) $product_id );
	}

	/* ── follow, save, contact, report ──────────────────────────────────── */

	/**
	 * A form button posting to admin-post.
	 *
	 * @param string $action Action.
	 * @param array  $fields Hidden fields.
	 * @param string $label  Label.
	 * @param string $class  Button class.
	 * @return string
	 */
	public static function button( $action, $fields, $label, $class = 'jvmk-btn jvmk-btn-ghost' ) {
		$h = '<form class="jvmk-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">' . wp_nonce_field( 'jvmk_' . $action, '_wpnonce', true, false );
		$h .= '<input type="hidden" name="action" value="jvmk_' . esc_attr( $action ) . '" />';
		foreach ( $fields as $k => $v ) {
			$h .= '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '" />';
		}
		return $h . '<button class="' . esc_attr( $class ) . '" type="submit">' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Back to where the visitor was, with a note.
	 *
	 * @param string $msg Message.
	 */
	private static function back_ref( $msg ) {
		$to = wp_get_referer() ? wp_get_referer() : home_url( '/' );
		wp_safe_redirect( add_query_arg( 'jvmk_note', rawurlencode( $msg ), remove_query_arg( 'jvmk_note', $to ) ) );
		exit;
	}

	/**
	 * Signed-in visitors only, with a valid nonce.
	 *
	 * @param string $action Nonce action.
	 * @return int User.
	 */
	private static function visitor( $action ) {
		$uid = get_current_user_id();
		if ( ! $uid ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		check_admin_referer( 'jvmk_' . $action );
		return $uid;
	}

	/**
	 * Store page: badge, rating, followers, follow / contact / report.
	 *
	 * @param int $vendor Seller.
	 */
	public static function store_header( $vendor ) {
		$uid       = get_current_user_id();
		$followers = (array) get_user_meta( $vendor, 'jvmk_followers', true );
		$on        = $uid && in_array( $uid, $followers, true );
		$rating    = self::store_rating( $vendor );
		self::note();
		echo '<div class="jvmk-store-meta">';
		if ( get_user_meta( $vendor, 'jvmk_verified', true ) ) {
			echo '<span class="jvmk-verified">&#10003; ' . esc_html__( 'Verified seller', 'joyvo-marketplace' ) . '</span>';
		}
		if ( $rating['count'] ) {
			/* translators: 1: average stars, 2: number of reviews */
			echo '<span class="jvmk-rating">&#9733; ' . esc_html( sprintf( __( '%1$s (%2$d reviews)', 'joyvo-marketplace' ), number_format_i18n( $rating['avg'], 1 ), $rating['count'] ) ) . '</span>';
		}
		/* translators: %d: followers */
		echo '<span class="jvmk-muted">' . esc_html( sprintf( _n( '%d follower', '%d followers', count( $followers ), 'joyvo-marketplace' ), count( $followers ) ) ) . '</span>';
		$store = JVMK_Vendor::store( $vendor );
		if ( ! empty( $store['processing_days'] ) ) {
			/* translators: %d: days */
			echo '<span class="jvmk-muted">' . esc_html( sprintf( __( 'Ships within %d days', 'joyvo-marketplace' ), (int) $store['processing_days'] ) ) . '</span>';
		}
		echo '</div><div class="jvmk-store-actions">';
		if ( $uid !== $vendor ) {
			echo wp_kses( self::button( 'follow', array( 'vendor' => $vendor ), $on ? __( 'Following', 'joyvo-marketplace' ) : __( 'Follow', 'joyvo-marketplace' ), $on ? 'jvmk-btn jvmk-btn-ghost' : 'jvmk-btn' ), JVMK_Dashboard::kses_ui() );
			self::contact_form( $vendor );
			self::report_form( 'store', $vendor );
		}
		echo '</div>';
	}

	/**
	 * Average of the seller's product ratings.
	 *
	 * @param int $vendor Seller.
	 * @return array{avg:float,count:int}
	 */
	public static function store_rating( $vendor ) {
		global $wpdb;
		$row = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT AVG(m.meta_value) AS avg, COUNT(*) AS n FROM {$wpdb->comments} c JOIN {$wpdb->commentmeta} m ON m.comment_id = c.comment_ID AND m.meta_key = 'rating'
				 JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID WHERE p.post_author = %d AND p.post_type = 'product' AND c.comment_approved = '1' AND c.comment_type = 'review'",
				$vendor
			),
			ARRAY_A
		);
		return array(
			'avg'   => (float) ( $row['avg'] ?? 0 ),
			'count' => (int) ( $row['n'] ?? 0 ),
		);
	}

	/**
	 * Product page: save, follow the seller, ask, report.
	 */
	public static function product_actions() {
		global $product;
		if ( ! $product ) {
			return;
		}
		$vendor = JVMK_Orders::vendor_of( $product->get_id() );
		$uid    = get_current_user_id();
		$saved  = $uid && in_array( $product->get_id(), (array) get_user_meta( $uid, 'jvmk_saved', true ), true );
		self::note();
		echo '<div class="jvmk-product-actions">';
		echo wp_kses( self::button( 'favorite', array( 'product' => $product->get_id() ), $saved ? __( 'Saved', 'joyvo-marketplace' ) : __( 'Save', 'joyvo-marketplace' ), 'jvmk-btn jvmk-btn-ghost' ), JVMK_Dashboard::kses_ui() );
		if ( $vendor && $vendor !== $uid ) {
			if ( get_user_meta( $vendor, 'jvmk_verified', true ) ) {
				echo '<span class="jvmk-verified">&#10003; ' . esc_html__( 'Verified seller', 'joyvo-marketplace' ) . '</span>';
			}
			self::contact_form( $vendor );
			self::report_form( 'product', $product->get_id() );
		}
		echo '</div>';
	}

	/**
	 * A one-off note after an action.
	 */
	private static function note() {
		if ( ! empty( $_GET['jvmk_note'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="jvmk-ok">' . esc_html( sanitize_text_field( rawurldecode( wp_unslash( $_GET['jvmk_note'] ) ) ) ) . '</div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- our own redirect's message: unslashed, url-decoded, then sanitize_text_field() and escaped
		}
	}

	/**
	 * "Message the seller" form.
	 *
	 * @param int $vendor Seller.
	 */
	private static function contact_form( $vendor ) {
		$profile = (string) apply_filters( 'jvmk_seller_profile_url', '', (int) $vendor );   // Pro: the seller's Joyvo Community profile
		if ( $profile ) {
			echo '<a class="jvmk-btn jvmk-btn-ghost" href="' . esc_url( $profile ) . '">' . esc_html__( 'Message the seller', 'joyvo-marketplace' ) . '</a> ';
			echo '<a class="jvmk-btn jvmk-btn-ghost" href="' . esc_url( $profile ) . '">' . esc_html__( 'Profile', 'joyvo-marketplace' ) . '</a>';
			return;
		}
		echo '<details class="jvmk-pop"><summary class="jvmk-btn jvmk-btn-ghost">' . esc_html__( 'Message the seller', 'joyvo-marketplace' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'jvmk_contact' );
		echo '<input type="hidden" name="action" value="jvmk_contact" /><input type="hidden" name="vendor" value="' . esc_attr( (string) $vendor ) . '" />';
		echo '<textarea name="message" rows="3" required maxlength="2000" placeholder="' . esc_attr__( 'Your question or request', 'joyvo-marketplace' ) . '"></textarea><button class="jvmk-btn" type="submit">' . esc_html__( 'Send', 'joyvo-marketplace' ) . '</button></form></details>';
	}

	/**
	 * "Report" form.
	 *
	 * @param string $type   product | store.
	 * @param int    $target Id.
	 */
	private static function report_form( $type, $target ) {
		$reasons = array(
			'counterfeit' => __( 'Fake or counterfeit', 'joyvo-marketplace' ),
			'copyright'   => __( 'Uses someone else\'s work', 'joyvo-marketplace' ),
			'prohibited'  => __( 'Not allowed here', 'joyvo-marketplace' ),
			'scam'        => __( 'Looks like a scam', 'joyvo-marketplace' ),
			'other'       => __( 'Something else', 'joyvo-marketplace' ),
		);
		echo '<details class="jvmk-pop jvmk-report"><summary>' . esc_html__( 'Report', 'joyvo-marketplace' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'jvmk_report' );
		echo '<input type="hidden" name="action" value="jvmk_report" /><input type="hidden" name="type" value="' . esc_attr( $type ) . '" /><input type="hidden" name="target" value="' . esc_attr( (string) $target ) . '" /><select name="reason">';
		foreach ( $reasons as $k => $l ) {
			echo '<option value="' . esc_attr( $k ) . '">' . esc_html( $l ) . '</option>';
		}
		echo '</select><textarea name="details" rows="2" maxlength="1000" placeholder="' . esc_attr__( 'Anything we should know (optional)', 'joyvo-marketplace' ) . '"></textarea><button class="jvmk-btn" type="submit">' . esc_html__( 'Send report', 'joyvo-marketplace' ) . '</button></form></details>';
	}

	/**
	 * Follow / unfollow a store.
	 */
	public static function handle_follow() {
		$uid    = self::visitor( 'follow' );
		$vendor = absint( $_POST['vendor'] ?? 0 );
		if ( ! JVMK_Vendor::is_vendor( $vendor ) || $vendor === $uid ) {
			self::back_ref( __( 'You cannot follow that store.', 'joyvo-marketplace' ) );
		}
		$f = array_map( 'intval', (array) get_user_meta( $vendor, 'jvmk_followers', true ) );
		$f = in_array( $uid, $f, true ) ? array_values( array_diff( $f, array( $uid ) ) ) : array_merge( $f, array( $uid ) );
		update_user_meta( $vendor, 'jvmk_followers', array_values( array_unique( $f ) ) );
		// One follow, shared with Community (1.3.0).
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the Joyvo Community plugin's own hook
		do_action( 'joyvo_community_follow', $uid, $vendor, in_array( $uid, $f, true ) );
		self::back_ref( in_array( $uid, $f, true ) ? __( 'Following - you will hear about new products.', 'joyvo-marketplace' ) : __( 'Unfollowed.', 'joyvo-marketplace' ) );
	}

	/**
	 * Save / unsave a product.
	 */
	public static function handle_favorite() {
		$uid = self::visitor( 'favorite' );
		$pid = absint( $_POST['product'] ?? 0 );
		$s   = array_map( 'intval', (array) get_user_meta( $uid, 'jvmk_saved', true ) );
		$s   = in_array( $pid, $s, true ) ? array_values( array_diff( $s, array( $pid ) ) ) : array_merge( $s, array( $pid ) );
		update_user_meta( $uid, 'jvmk_saved', array_values( array_unique( array_filter( $s ) ) ) );
		self::back_ref( in_array( $pid, $s, true ) ? __( 'Saved to your account.', 'joyvo-marketplace' ) : __( 'Removed from saved.', 'joyvo-marketplace' ) );
	}

	/**
	 * Message a seller (e-mail, reply-to the buyer; a lead in the CRM when connected).
	 */
	public static function handle_contact() {
		$uid    = self::visitor( 'contact' );
		$vendor = absint( $_POST['vendor'] ?? 0 );
		$msg    = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
		$user   = wp_get_current_user();
		if ( ! JVMK_Vendor::is_vendor( $vendor ) || strlen( $msg ) < 3 ) {
			self::back_ref( __( 'Write your message first.', 'joyvo-marketplace' ) );
		}
		$to = get_userdata( $vendor );
		/* translators: %s: buyer name */
		wp_mail( $to->user_email, sprintf( __( 'A message from %s', 'joyvo-marketplace' ), $user->display_name ), $msg . "\n\n" . __( 'Reply to this e-mail to answer them.', 'joyvo-marketplace' ), array( 'Reply-To: ' . $user->display_name . ' <' . $user->user_email . '>' ) );
		do_action( 'jvmk_seller_contacted', $vendor, $uid, $msg );
		self::back_ref( __( 'Sent - the seller will reply by e-mail.', 'joyvo-marketplace' ) );
	}

	/**
	 * Report a product or store to the admin.
	 */
	public static function handle_report() {
		$uid    = self::visitor( 'report' );
		$type   = 'store' === sanitize_key( wp_unslash( $_POST['type'] ?? '' ) ) ? 'store' : 'product';
		$target = absint( $_POST['target'] ?? 0 );
		$key    = $type . ':' . $target . ':' . $uid;
		if ( ! get_posts( array( 'post_type' => 'jvmk_report', 'title' => $key, 'post_status' => 'any', 'fields' => 'ids' ) ) ) {
			$id = wp_insert_post( array( 'post_type' => 'jvmk_report', 'post_title' => $key, 'post_status' => 'publish', 'post_author' => $uid ) );
			update_post_meta( $id, 'jvmk_report', array( 'type' => $type, 'target' => $target, 'reason' => sanitize_key( wp_unslash( $_POST['reason'] ?? 'other' ) ), 'details' => sanitize_textarea_field( wp_unslash( $_POST['details'] ?? '' ) ), 'status' => 'open' ) );
		}
		self::back_ref( __( 'Thanks - our team will look at it.', 'joyvo-marketplace' ) );
	}

	/* ── questions & answers ────────────────────────────────────────────── */

	/**
	 * The Q&A tab on product pages.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public static function qa_tab( $tabs ) {
		$tabs['jvmk_qa'] = array(
			'title'    => __( 'Questions', 'joyvo-marketplace' ),
			'priority' => 40,
			'callback' => array( __CLASS__, 'qa_render' ),
		);
		return $tabs;
	}

	/**
	 * Answered questions + the ask form.
	 */
	public static function qa_render() {
		global $product;
		$qs = get_comments( array( 'post_id' => $product->get_id(), 'type' => 'jvmk_question', 'status' => 'approve', 'parent' => 0, 'meta_key' => 'jvmk_public', 'meta_value' => '1' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
		echo '<div class="jvmk-qa">';
		if ( ! $qs ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'No questions yet.', 'joyvo-marketplace' ) . '</p>';
		}
		foreach ( $qs as $q ) {
			echo '<dl><dt>' . esc_html__( 'Q:', 'joyvo-marketplace' ) . ' ' . esc_html( $q->comment_content ) . '</dt><dd>' . esc_html__( 'A:', 'joyvo-marketplace' ) . ' ' . esc_html( (string) get_comment_meta( $q->comment_ID, 'jvmk_answer', true ) ) . '</dd></dl>';
		}
		if ( is_user_logged_in() ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jvmk_ask' );
			echo '<input type="hidden" name="action" value="jvmk_ask" /><input type="hidden" name="product" value="' . esc_attr( (string) $product->get_id() ) . '" /><textarea name="question" rows="2" required maxlength="1000" placeholder="' . esc_attr__( 'Ask the seller about this product', 'joyvo-marketplace' ) . '"></textarea><button class="jvmk-btn" type="submit">' . esc_html__( 'Ask', 'joyvo-marketplace' ) . '</button></form>';
		}
		echo '</div>';
	}

	/**
	 * A buyer asks.
	 */
	public static function handle_ask() {
		$uid = self::visitor( 'ask' );
		$pid = absint( $_POST['product'] ?? 0 );
		$q   = sanitize_textarea_field( wp_unslash( $_POST['question'] ?? '' ) );
		$v   = JVMK_Orders::vendor_of( $pid );
		if ( ! $v || strlen( $q ) < 5 ) {
			self::back_ref( __( 'Write your question first.', 'joyvo-marketplace' ) );
		}
		$u = wp_get_current_user();
		wp_insert_comment( array( 'comment_post_ID' => $pid, 'comment_content' => $q, 'comment_type' => 'jvmk_question', 'user_id' => $uid, 'comment_author' => $u->display_name, 'comment_author_email' => $u->user_email, 'comment_approved' => 1 ) );
		/* translators: %s: product */
		wp_mail( get_userdata( $v )->user_email, sprintf( __( 'New question about %s', 'joyvo-marketplace' ), get_the_title( $pid ) ), $q . "\n\n" . JVMK_Dashboard::url( 'questions' ) );
		self::back_ref( __( 'Sent - you will get the answer by e-mail.', 'joyvo-marketplace' ) );
	}

	/**
	 * Seller answers (and may publish the answer on the product).
	 */
	public static function handle_answer() {
		check_admin_referer( 'jvmk_answer' );
		$vid = JVMK_Dashboard::guard( 'answer' );
		$c   = get_comment( absint( $_POST['question'] ?? 0 ) );
		if ( ! $c || 'jvmk_question' !== $c->comment_type || JVMK_Orders::vendor_of( (int) $c->comment_post_ID ) !== $vid ) {
			wp_die( esc_html__( 'Not found.', 'joyvo-marketplace' ) );
		}
		$a = sanitize_textarea_field( wp_unslash( $_POST['answer'] ?? '' ) );
		if ( '' === $a ) {
			JVMK_Dashboard::back( 'questions', '', __( 'Write an answer first.', 'joyvo-marketplace' ) );
		}
		update_comment_meta( $c->comment_ID, 'jvmk_answer', $a );
		update_comment_meta( $c->comment_ID, 'jvmk_public', empty( $_POST['public'] ) ? '0' : '1' );
		/* translators: %s: product */
		wp_mail( $c->comment_author_email, sprintf( __( 'The seller answered your question about %s', 'joyvo-marketplace' ), get_the_title( $c->comment_post_ID ) ), $c->comment_content . "\n\n" . $a . "\n\n" . get_permalink( $c->comment_post_ID ) );
		JVMK_Dashboard::back( 'questions', 'saved' );
	}

	/**
	 * Questions tab.
	 *
	 * @param int $uid Seller.
	 */
	public static function tab_questions( $uid ) {
		$ids = self::product_ids( $uid );
		$qs  = $ids ? get_comments( array( 'post__in' => $ids, 'type' => 'jvmk_question', 'number' => 100 ) ) : array();
		if ( ! $qs ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'Questions buyers ask on your products show up here.', 'joyvo-marketplace' ) . '</p>';
			return;
		}
		foreach ( $qs as $q ) {
			$a = (string) get_comment_meta( $q->comment_ID, 'jvmk_answer', true );
			echo '<div class="jvmk-order"><p class="jvmk-muted">' . esc_html( get_the_title( $q->comment_post_ID ) . ' - ' . $q->comment_author ) . '</p><p><strong>' . esc_html( $q->comment_content ) . '</strong></p>';
			echo '<form class="jvmk-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'jvmk_answer' );
			echo '<input type="hidden" name="action" value="jvmk_answer" /><input type="hidden" name="question" value="' . esc_attr( (string) $q->comment_ID ) . '" /><textarea name="answer" rows="2" required>' . esc_textarea( $a ) . '</textarea>';
			echo '<label class="jvmk-check"><input type="checkbox" name="public" value="1" ' . checked( '0' !== get_comment_meta( $q->comment_ID, 'jvmk_public', true ), true, false ) . ' /> ' . esc_html__( 'Show the answer on the product', 'joyvo-marketplace' ) . '</label><button class="jvmk-btn" type="submit">' . esc_html( $a ? __( 'Update answer', 'joyvo-marketplace' ) : __( 'Send answer', 'joyvo-marketplace' ) ) . '</button></form></div>';
		}
	}

	/* ── reviews ────────────────────────────────────────────────────────── */

	/**
	 * Reviews tab: every review of the seller's products, with a reply.
	 *
	 * @param int $uid Seller.
	 */
	public static function tab_reviews( $uid ) {
		$ids = self::product_ids( $uid );
		$rs  = $ids ? get_comments( array( 'post__in' => $ids, 'type' => 'review', 'parent' => 0, 'status' => 'approve', 'number' => 100 ) ) : array();
		$r   = self::store_rating( $uid );
		/* translators: 1: average, 2: count */
		echo '<p><strong>' . esc_html( sprintf( __( 'Store rating: %1$s from %2$d reviews', 'joyvo-marketplace' ), number_format_i18n( $r['avg'], 1 ), $r['count'] ) ) . '</strong></p>';
		foreach ( $rs as $c ) {
			$reply = get_comments( array( 'parent' => $c->comment_ID, 'user_id' => $uid, 'number' => 1 ) );
			echo '<div class="jvmk-order"><p class="jvmk-muted">' . esc_html( get_the_title( $c->comment_post_ID ) . ' - ' . $c->comment_author ) . ' &middot; ' . esc_html( str_repeat( '★', (int) get_comment_meta( $c->comment_ID, 'rating', true ) ) ) . '</p><p>' . esc_html( $c->comment_content ) . '</p>';
			if ( $reply ) {
				echo '<p class="jvmk-reply">' . esc_html( $reply[0]->comment_content ) . '</p>';
			} else {
				echo '<form class="jvmk-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
				wp_nonce_field( 'jvmk_reply' );
				echo '<input type="hidden" name="action" value="jvmk_reply" /><input type="hidden" name="review" value="' . esc_attr( (string) $c->comment_ID ) . '" /><input type="text" name="reply" required maxlength="1000" placeholder="' . esc_attr__( 'Reply publicly', 'joyvo-marketplace' ) . '" /> <button class="jvmk-btn" type="submit">' . esc_html__( 'Reply', 'joyvo-marketplace' ) . '</button></form>';
			}
			echo '</div>';
		}
		if ( ! $rs ) {
			echo '<p class="jvmk-muted">' . esc_html__( 'Reviews of your products show up here.', 'joyvo-marketplace' ) . '</p>';
		}
	}

	/**
	 * Public reply to a review, as the store.
	 */
	public static function handle_reply() {
		check_admin_referer( 'jvmk_reply' );
		$vid = JVMK_Dashboard::guard( 'reply' );
		$c   = get_comment( absint( $_POST['review'] ?? 0 ) );
		if ( ! $c || 'review' !== $c->comment_type || 0 !== (int) $c->comment_parent || '1' !== (string) $c->comment_approved || JVMK_Orders::vendor_of( (int) $c->comment_post_ID ) !== $vid ) {
			wp_die( esc_html__( 'Not found.', 'joyvo-marketplace' ) );
		}
		if ( get_comments( array( 'parent' => $c->comment_ID, 'user_id' => $vid, 'number' => 1, 'count' => true ) ) ) {
			JVMK_Dashboard::back( 'reviews', '', __( 'You already replied to that review.', 'joyvo-marketplace' ) );
		}
		$text = sanitize_textarea_field( wp_unslash( $_POST['reply'] ?? '' ) );
		if ( '' === $text ) {
			JVMK_Dashboard::back( 'reviews', '', __( 'Write a reply first.', 'joyvo-marketplace' ) );
		}
		wp_insert_comment( array( 'comment_post_ID' => $c->comment_post_ID, 'comment_parent' => $c->comment_ID, 'comment_content' => $text, 'user_id' => $vid, 'comment_author' => JVMK_Vendor::store_name( $vid ), 'comment_approved' => 1, 'comment_type' => 'comment' ) );
		JVMK_Dashboard::back( 'reviews', 'saved' );
	}

	/**
	 * The seller's product ids.
	 *
	 * @param int $uid Seller.
	 * @return int[]
	 */
	public static function product_ids( $uid ) {
		return get_posts( array( 'post_type' => 'product', 'author' => $uid, 'post_status' => array( 'publish', 'pending', 'draft' ), 'numberposts' => -1, 'fields' => 'ids' ) );
	}

	/* ── announcements, approvals, followers ────────────────────────────── */

	/**
	 * A seller product goes live: tell the seller (after review) and their followers.
	 *
	 * @param string  $new  New status.
	 * @param string  $old  Old status.
	 * @param WP_Post $post Post.
	 */
	public static function product_status( $new, $old, $post ) {
		if ( 'product' !== $post->post_type || 'publish' !== $new || 'publish' === $old || ! JVMK_Vendor::is_vendor( (int) $post->post_author ) ) {
			return;
		}
		$vendor = (int) $post->post_author;
		// One feed, with Community (1.3.0): the new product on the seller's profile for the people who follow them.
		/* translators: %s: product */
		do_action( 'joyvo_community_post', $vendor, sprintf( __( 'New in my store: %s', 'joyvo-marketplace' ), $post->post_title ) . "\n" . get_permalink( $post ), (string) get_the_post_thumbnail_url( $post, 'large' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- the Joyvo Community plugin's own hook (one follow and one feed across both plugins)
		if ( 'pending' === $old ) {
			/* translators: %s: product */
			wp_mail( get_userdata( $vendor )->user_email, sprintf( __( 'Approved and live: %s', 'joyvo-marketplace' ), $post->post_title ), get_permalink( $post ) );
		}
		foreach ( array_slice( (array) get_user_meta( $vendor, 'jvmk_followers', true ), 0, 2000 ) as $f ) {
			$u = get_userdata( (int) $f );
			if ( $u ) {
				/* translators: 1: store, 2: product */
				wp_mail( $u->user_email, sprintf( __( 'New from %1$s: %2$s', 'joyvo-marketplace' ), JVMK_Vendor::store_name( $vendor ), $post->post_title ), get_permalink( $post ) );
			}
		}
	}

	/**
	 * Store pages describe themselves to search engines.
	 */
	public static function store_meta() {
		$v = JVMK_Store::current_vendor();
		if ( ! $v ) {
			return;
		}
		$s    = JVMK_Vendor::store( $v );
		$src  = ! empty( $s['seo_description'] ) ? $s['seo_description'] : $s['about'];
		$desc = wp_trim_words( wp_strip_all_tags( (string) $src ), 28, '' );
		if ( $desc ) {
			echo '<meta name="description" content="' . esc_attr( $desc ) . '" />' . "\n";
		}
		echo '<meta property="og:title" content="' . esc_attr( JVMK_Vendor::store_name( $v ) ) . '" />' . "\n";
		echo '<link rel="canonical" href="' . esc_url( JVMK_Vendor::store_url( $v ) ) . '" />' . "\n";
	}

	/* ── saved products + followed stores in My Account ─────────────────── */

	/**
	 * The endpoint.
	 */
	public static function account_endpoint() {
		add_rewrite_endpoint( 'jvmk-saved', EP_ROOT | EP_PAGES );
		if ( get_option( 'jvmk_saved_ep' ) !== '1' ) {
			flush_rewrite_rules( false );
			update_option( 'jvmk_saved_ep', '1' );
		}
	}

	/**
	 * Menu entry.
	 *
	 * @param array $items Items.
	 * @return array
	 */
	public static function account_menu( $items ) {
		$out = array();
		foreach ( $items as $k => $v ) {
			if ( 'customer-logout' === $k ) {
				$out['jvmk-saved'] = __( 'Saved & following', 'joyvo-marketplace' );
			}
			$out[ $k ] = $v;
		}
		return $out;
	}

	/**
	 * Saved products and followed stores.
	 */
	public static function account_saved() {
		$uid = get_current_user_id();
		echo '<h3>' . esc_html__( 'Saved', 'joyvo-marketplace' ) . '</h3><ul>';
		foreach ( (array) get_user_meta( $uid, 'jvmk_saved', true ) as $pid ) {
			if ( get_post_status( (int) $pid ) === 'publish' ) {
				echo '<li><a href="' . esc_url( get_permalink( (int) $pid ) ) . '">' . esc_html( get_the_title( (int) $pid ) ) . '</a></li>';
			}
		}
		echo '</ul><h3>' . esc_html__( 'Stores you follow', 'joyvo-marketplace' ) . '</h3><ul>';
		foreach ( get_users( array( 'role' => JVMK_ROLE, 'number' => 500 ) ) as $v ) {
			if ( in_array( $uid, (array) get_user_meta( $v->ID, 'jvmk_followers', true ), true ) ) {
				echo '<li><a href="' . esc_url( JVMK_Vendor::store_url( $v->ID ) ) . '">' . esc_html( JVMK_Vendor::store_name( $v->ID ) ) . '</a></li>';
			}
		}
		echo '</ul>';
	}

	/* ── product options (variations) ───────────────────────────────────── */

	/**
	 * Turn "Label | price | stock" lines into a variable product with one "Option" attribute.
	 *
	 * @param int    $id    Product id (already saved by the dashboard).
	 * @param string $lines The seller's lines; empty = keep it simple.
	 */
	public static function apply_options( $id, $lines ) {
		$rows = array();
		foreach ( preg_split( '/\r?\n/', (string) $lines ) as $line ) {
			$p = array_map( 'trim', explode( '|', $line ) );
			if ( '' !== $p[0] && isset( $p[1] ) && '' !== $p[1] ) {
				$rows[] = array( sanitize_text_field( $p[0] ), wc_format_decimal( $p[1] ), isset( $p[2] ) && '' !== $p[2] ? absint( $p[2] ) : null );
			}
		}
		if ( ! $rows ) {
			return;
		}
		wp_set_object_terms( $id, 'variable', 'product_type' );
		$product = new WC_Product_Variable( $id );
		$attr    = new WC_Product_Attribute();
		$attr->set_name( __( 'Option', 'joyvo-marketplace' ) );
		$attr->set_options( wp_list_pluck( $rows, 0 ) );
		$attr->set_visible( true );
		$attr->set_variation( true );
		$product->set_attributes( array( $attr ) );
		$product->save();
		foreach ( $product->get_children() as $child ) {
			wp_delete_post( $child, true );
		}
		foreach ( $rows as $r ) {
			$v = new WC_Product_Variation();
			$v->set_parent_id( $id );
			$v->set_attributes( array( sanitize_title( __( 'Option', 'joyvo-marketplace' ) ) => $r[0] ) );
			$v->set_regular_price( $r[1] );
			$v->set_manage_stock( null !== $r[2] );
			if ( null !== $r[2] ) {
				$v->set_stock_quantity( $r[2] );
			}
			$v->save();
		}
		WC_Product_Variable::sync( $id );
		update_post_meta( $id, '_jvmk_options', implode( "\n", array_map( static function ( $r ) { return $r[0] . ' | ' . $r[1] . ( null !== $r[2] ? ' | ' . $r[2] : '' ); }, $rows ) ) );
	}
}
