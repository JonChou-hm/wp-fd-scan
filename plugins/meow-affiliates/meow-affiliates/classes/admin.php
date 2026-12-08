<?php

defined( 'ABSPATH' ) || exit;

/**
 * The dashboard (wp-admin → Affiliates): Overview with the payments due and the Pay screen, Affiliates and
 * each affiliate's page, Referrals, Payouts, Visits. Emails and Settings are in their own classes.
 *
 * Every screen is read-only GET; every change is a POST to admin-post.php, checked by guard().
 */
class Meow_MWAFF_Admin {

	const PAGE = 'meow-affiliates';

	/** What our HTML helpers (links, badges, switches, drop-downs) may contain, for wp_kses() when they are printed. */
	const HTML = array(
		'a'      => array( 'href' => true, 'class' => true ),
		'span'   => array( 'class' => true ),
		'label'  => array( 'class' => true ),
		'input'  => array( 'type' => true, 'name' => true, 'value' => true, 'checked' => true ),
		'select' => array( 'name' => true, 'id' => true ),
		'option' => array( 'value' => true, 'selected' => true ),
	);

	public $core;
	private $settings;
	private $emails;
	private $charts;

	public function __construct( $core ) {
		$this->core     = $core;
		$this->charts   = new Meow_MWAFF_Charts( $core );
		$this->settings = new Meow_MWAFF_Admin_Settings( $this );
		$this->emails   = new Meow_MWAFF_Admin_Emails( $this );

		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		foreach ( array( 'pay', 'undo_payout', 'referral', 'add', 'status', 'save_affiliate' ) as $action ) {
			add_action( 'admin_post_mwaff_' . $action, array( $this, 'do_' . $action ) );
		}
	}

	public function menu() {
		add_menu_page( __( 'Affiliates', 'meow-affiliates' ), __( 'Affiliates', 'meow-affiliates' ), $this->core->capability(), self::PAGE, array( $this, 'render' ), 'dashicons-groups', 56 );
	}

	public function is_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only tells which admin page is open.
		return isset( $_GET['page'] ) && self::PAGE === $_GET['page'];
	}

	public function body_class( $classes ) {
		return $this->is_page() ? $classes . ' meow-hq-page mhq-accent-mint' : $classes;
	}

	public function assets() {
		if ( ! $this->is_page() ) {
			return;
		}
		wp_enqueue_style( 'mwaff-admin', MWAFF_URL . 'app/admin.css', array(), filemtime( MWAFF_PATH . '/app/admin.css' ) );
		wp_enqueue_script( 'mwaff-admin', MWAFF_URL . 'app/admin.js', array(), filemtime( MWAFF_PATH . '/app/admin.js' ), true );
	}

	// ── Helpers ──────────────────────────────────────────────────────────────

	public function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'admin.php' ) );
	}

	public function profile_url( $affiliate_id, $args = array() ) {
		return $this->url( array_merge( array( 'tab' => 'affiliates', 'affiliate' => (int) $affiliate_id ), $args ) );
	}

	/** A read-only value from the address bar: which tab, which affiliate, which filter. */
	public function param( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- screens only read, nothing changes on GET.
		return isset( $_GET[ $key ] ) ? sanitize_text_field( wp_unslash( $_GET[ $key ] ) ) : $default;
	}

	/** A value posted by one of our forms. Call guard() first. */
	public function posted( $key, $default = '' ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : $default;
	}

	/** Stops anything that is not our own form, sent by someone allowed to manage affiliates. */
	public function guard( $action ) {
		check_admin_referer( 'mwaff_' . $action );
		if ( ! current_user_can( $this->core->capability() ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'meow-affiliates' ) );
		}
	}

	public function redirect( $args ) {
		wp_safe_redirect( $this->url( $args ) );
		exit;
	}

	/** Opens a form that posts to admin-post.php. $attributes: extra attributes as name => value, escaped here. */
	public function form_start( $action, $class = '', $attributes = array() ) {
		if ( $class ) {
			$attributes = array( 'class' => $class ) + $attributes;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		foreach ( $attributes as $name => $value ) {
			echo ' ' . esc_attr( $name ) . '="' . esc_attr( $value ) . '"';
		}
		echo '>';
		wp_nonce_field( 'mwaff_' . $action );
		echo '<input type="hidden" name="action" value="' . esc_attr( 'mwaff_' . $action ) . '">';
	}

	public function switch_html( $name, $on ) {
		return '<label class="maff-switch"><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( (bool) $on, true, false ) . '><span></span></label>';
	}

	public function status_badge( $status ) {
		$labels  = array(
			'paid'     => __( 'Paid', 'meow-affiliates' ),
			'unpaid'   => __( 'Unpaid', 'meow-affiliates' ),
			'pending'  => __( 'Pending', 'meow-affiliates' ),
			'rejected' => __( 'Rejected', 'meow-affiliates' ),
			'active'   => __( 'Active', 'meow-affiliates' ),
			'paused'   => __( 'Paused', 'meow-affiliates' ),
		);
		$colours = array( 'paid' => 'green', 'active' => 'green', 'unpaid' => 'blue', 'pending' => 'orange' );
		return '<span class="meow-hq-badge meow-hq-badge-' . ( isset( $colours[ $status ] ) ? $colours[ $status ] : 'grey' ) . '">' . esc_html( isset( $labels[ $status ] ) ? $labels[ $status ] : $status ) . '</span>';
	}

	public function order_link( $referral ) {
		$shop = isset( $this->core->shops[ $referral->shop ] ) ? $this->core->shops[ $referral->shop ] : null;
		$url  = $shop && $shop->is_available() && $referral->order_id ? $shop->order_url( $referral->order_id ) : '';
		return $url ? '<a href="' . esc_url( $url ) . '">#' . (int) $referral->order_id . '</a>' : '#' . (int) $referral->order_id;
	}

	/** The affiliate's name, linked to their page. */
	public function profile_link( $affiliate, $affiliate_id ) {
		$name = esc_html( $this->core->db->name_of( $affiliate ) );
		return $affiliate ? '<a class="maff-who" href="' . esc_url( $this->profile_url( $affiliate_id ) ) . '">' . $name . '</a>' : $name;
	}

	public function ago( $datetime ) {
		/* translators: %s: a duration, like "3 days". */
		return sprintf( __( '%s ago', 'meow-affiliates' ), human_time_diff( strtotime( $datetime . ' UTC' ) ) );
	}

	public function day( $datetime ) {
		return gmdate( 'Y-m-d', strtotime( $datetime ) );
	}

	/** Commissions wait this long before we pay them, in case the order is refunded. */
	public function pay_cutoff() {
		return gmdate( 'Y-m-d', time() - max( 0, (int) $this->core->get_option( 'pay_after_days' ) ) * DAY_IN_SECONDS );
	}

	private function kpi( $label, $value, $sub = '', $href = '' ) {
		if ( $href ) {
			echo '<a class="mhq-kpi-link" href="' . esc_url( $href ) . '">';
		}
		echo '<div class="meow-hq-kpi"><div class="meow-hq-kpi-label">' . esc_html( $label ) . '</div><div class="meow-hq-kpi-row"><div class="meow-hq-kpi-value">' . esc_html( $value );
		if ( $sub ) {
			echo '<small class="mhq-kpi-sub">' . esc_html( $sub ) . '</small>';
		}
		echo '</div></div></div>';
		if ( $href ) {
			echo '</a>';
		}
	}

	// ── Actions ──────────────────────────────────────────────────────────────

	public function do_pay() {
		$this->guard( 'pay' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
		$ids    = isset( $_POST['referral_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['referral_ids'] ) ) : array();
		$method = $this->posted( 'method' );
		$done   = $this->core->db->create_payout( absint( $this->posted( 'affiliate_id' ) ), $ids, $method ? $method : __( 'Manual', 'meow-affiliates' ) );
		$this->redirect( array( 'notice' => $done ? 'paid' : 'paid-none', 'n' => $done ) );
	}

	public function do_undo_payout() {
		$this->guard( 'undo_payout' );
		$done = $this->core->db->delete_payout( absint( $this->posted( 'payout_id' ) ) );
		$this->redirect( array( 'tab' => 'payouts', 'notice' => $done ? 'undone' : 'undo-failed' ) );
	}

	public function do_referral() {
		$this->guard( 'referral' );
		$status = $this->posted( 'status' );
		if ( in_array( $status, array( 'unpaid', 'rejected' ), true ) ) {
			$referral = $this->core->db->get_referral( absint( $this->posted( 'referral_id' ) ) );
			if ( $referral && $this->core->db->set_referral_status( $referral->id, $status ) && 'unpaid' === $status && 'pending' === $referral->status ) {
				do_action( 'mwaff_referral_confirmed', (int) $referral->id );
			}
		}
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : $this->url( array( 'tab' => 'referrals' ) ) );
		exit;
	}

	public function do_add() {
		$this->guard( 'add' );
		$who  = $this->posted( 'who' );
		$user = is_email( $who ) ? get_user_by( 'email', $who ) : get_user_by( 'login', $who );
		// On a network, users are shared by every site: only this site's members can be added here.
		if ( $user && is_multisite() && ! is_user_member_of_blog( $user->ID ) ) {
			$user = false;
		}
		$rate = $this->posted( 'rate' );
		$note = 'add-nouser';
		if ( $user ) {
			if ( $this->core->db->get_affiliate_by_user( $user->ID ) ) {
				$note = 'add-exists';
			} else {
				$id   = $this->core->db->insert_affiliate( array(
					'user_id'       => $user->ID,
					'rate'          => '' === $rate ? null : (float) $rate,
					'payment_email' => $user->user_email,
					'website'       => (string) $user->user_url,
				) );
				$note = $id ? 'added' : 'add-failed';
			}
		}
		$this->redirect( array( 'tab' => 'affiliates', 'notice' => $note ) );
	}

	public function do_status() {
		$this->guard( 'status' );
		$this->set_affiliate_status( absint( $this->posted( 'affiliate_id' ) ), $this->posted( 'status' ) );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : $this->url( array( 'tab' => 'affiliates' ) ) );
		exit;
	}

	private function set_affiliate_status( $affiliate_id, $status ) {
		$affiliate = $this->core->db->get_affiliate( $affiliate_id );
		if ( ! $affiliate || $affiliate->status === $status || ! in_array( $status, array( 'active', 'paused', 'rejected' ), true ) ) {
			return;
		}
		$this->core->db->update_affiliate( $affiliate_id, array( 'status' => $status ) );
		do_action( 'mwaff_affiliate_status', (int) $affiliate_id, $status, $affiliate->status );
	}

	public function do_save_affiliate() {
		$this->guard( 'save_affiliate' );
		$id   = absint( $this->posted( 'affiliate_id' ) );
		$rate = $this->posted( 'rate' );
		$this->core->db->update_affiliate( $id, array(
			'rate'          => '' === $rate ? null : (float) $rate,
			'rate_type'     => 'flat' === $this->posted( 'rate_type' ) ? 'flat' : 'percentage',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
			'payment_email' => isset( $_POST['payment_email'] ) ? sanitize_email( wp_unslash( $_POST['payment_email'] ) ) : '',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
			'notes'         => isset( $_POST['notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['notes'] ) ) : '',
		) );
		$this->set_affiliate_status( $id, $this->posted( 'status' ) );
		if ( $this->posted( 'from_profile' ) ) {
			wp_safe_redirect( $this->profile_url( $id, array( 'notice' => 'saved' ) ) );
			exit;
		}
		$this->redirect( array( 'tab' => 'affiliates', 'notice' => 'saved' ) );
	}

	// ── Page ─────────────────────────────────────────────────────────────────

	public function render() {
		global $wpdb;
		$tabs = array(
			'overview'   => __( 'Overview', 'meow-affiliates' ),
			'affiliates' => __( 'Affiliates', 'meow-affiliates' ),
			'referrals'  => __( 'Referrals', 'meow-affiliates' ),
			'payouts'    => __( 'Payouts', 'meow-affiliates' ),
			'visits'     => __( 'Visits', 'meow-affiliates' ),
			'emails'     => __( 'Emails', 'meow-affiliates' ),
			'settings'   => __( 'Settings', 'meow-affiliates' ),
		);
		$tab  = sanitize_key( $this->param( 'tab', 'overview' ) );
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		$affiliates = $this->core->db->get_affiliates();
		$due        = $wpdb->get_results( $wpdb->prepare( "SELECT affiliate_id, COUNT(*) n, SUM(amount) total, MIN(created) oldest, SUM(IF(created <= %s, amount, 0)) ready FROM %i WHERE status = 'unpaid' GROUP BY affiliate_id ORDER BY ready DESC, total DESC", $this->pay_cutoff() . ' 23:59:59', $wpdb->mwaff_referrals ) );
		$counts     = array(
			'overview'   => count( $due ),
			'affiliates' => count( $affiliates ),
			'referrals'  => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status = 'pending'", $wpdb->mwaff_referrals ) ),
		);
		?>
		<div class="wrap">
			<?php // WordPress moves other plugins' notices right after this marker: above our header, not inside it. ?>
			<hr class="wp-header-end">
			<div class="meow-hq-header">
				<div class="meow-hq-header-main">
					<span class="mhq-tile"><span class="dashicons dashicons-groups"></span></span>
					<div class="meow-hq-header-text"><h1><?php esc_html_e( 'Affiliates', 'meow-affiliates' ); ?></h1>
						<p class="meow-hq-subtitle"><?php esc_html_e( 'Who sends you customers, what you owe them, and paying them by hand.', 'meow-affiliates' ); ?></p></div>
				</div>
			</div>
			<?php $this->notice(); ?>
			<div class="mhq-seg mhq-tabs">
				<?php foreach ( $tabs as $key => $label ) : ?>
					<a class="mhq-seg-item<?php echo $key === $tab ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->url( array( 'tab' => $key ) ) ); ?>"><?php echo esc_html( $label ); ?><?php
					if ( ! empty( $counts[ $key ] ) ) {
						echo '<span class="mhq-seg-count">' . esc_html( number_format_i18n( $counts[ $key ] ) ) . '</span>';
					}
					?></a>
				<?php endforeach; ?>
			</div>
			<?php
			if ( 'emails' === $tab ) {
				$this->emails->render();
			} elseif ( 'settings' === $tab ) {
				$this->settings->render();
			} else {
				$this->{ 'tab_' . $tab }( $affiliates, $due );
			}
			?>
		</div>
		<?php
	}

	private function notice() {
		$n        = absint( $this->param( 'n', 0 ) );
		$messages = array(
			/* translators: %s: number of sales. */
			'paid'        => array( 'success', sprintf( _n( 'Marked %s sale as paid, and recorded the payout.', 'Marked %s sales as paid, and recorded the payout.', $n, 'meow-affiliates' ), number_format_i18n( $n ) ) ),
			'paid-none'   => array( 'warning', __( 'Nothing was marked: no unpaid sale was selected.', 'meow-affiliates' ) ),
			'undone'      => array( 'success', __( 'Payout removed: its sales are unpaid again.', 'meow-affiliates' ) ),
			'undo-failed' => array( 'error', __( 'The payout could not be removed.', 'meow-affiliates' ) ),
			'added'       => array( 'success', __( 'Affiliate added. Open their page to see their link.', 'meow-affiliates' ) ),
			'add-exists'  => array( 'warning', __( 'This user is already an affiliate.', 'meow-affiliates' ) ),
			'add-nouser'  => array( 'error', __( 'No user with that email or username. They need an account on this site first.', 'meow-affiliates' ) ),
			'add-failed'  => array( 'error', __( 'The affiliate could not be added.', 'meow-affiliates' ) ),
			'saved'       => array( 'success', __( 'Saved.', 'meow-affiliates' ) ),
			/* translators: %s: an email address. */
			'test-sent'   => array( 'success', sprintf( __( 'Saved, and a test was sent to %s.', 'meow-affiliates' ), wp_get_current_user()->user_email ) ),
			'test-failed' => array( 'error', __( 'Saved, but the test email could not be sent.', 'meow-affiliates' ) ),
			/* translators: %s: number of rows. */
			'cleaned'     => array( 'success', sprintf( _n( 'Deleted %s row.', 'Deleted %s rows.', $n, 'meow-affiliates' ), number_format_i18n( $n ) ) ),
			/* translators: %s: number of affiliates. */
			'imported'    => array( 'success', sprintf( _n( 'Imported %s affiliate, with their referrals, visits and payouts.', 'Imported %s affiliates, with their referrals, visits and payouts.', $n, 'meow-affiliates' ), number_format_i18n( $n ) ) ),
			'import-fail' => array( 'error', __( 'Nothing was imported: there is no source, or Meow Affiliates already has data.', 'meow-affiliates' ) ),
		);
		$key      = sanitize_key( $this->param( 'notice' ) );
		if ( isset( $messages[ $key ] ) ) {
			printf( '<div class="notice notice-%s inline is-dismissible"><p>%s</p></div>', esc_attr( $messages[ $key ][0] ), esc_html( $messages[ $key ][1] ) );
		}
	}

	// ── Overview ─────────────────────────────────────────────────────────────

	private function tab_overview( $affiliates, $due ) {
		global $wpdb;
		$pay = absint( $this->param( 'pay', 0 ) );
		if ( $pay && isset( $affiliates[ $pay ] ) ) {
			$this->pay_screen( $affiliates[ $pay ] );
			return;
		}
		$since30 = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$since60 = gmdate( 'Y-m-d H:i:s', time() - 60 * DAY_IN_SECONDS );
		$owed    = array_sum( wp_list_pluck( $due, 'total' ) );
		$sales   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(IF(created >= %s, amount, 0)) earned, SUM(created >= %s) recent, SUM(created < %s) earlier FROM %i WHERE status IN ('unpaid', 'paid') AND created >= %s", $since30, $since30, $since30, $wpdb->mwaff_referrals, $since60 ) );
		$visits  = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) n, SUM(referral_id > 0) converted FROM %i WHERE created >= %s", $wpdb->mwaff_visits, $since30 ) );
		$paid    = (float) $wpdb->get_var( $wpdb->prepare( "SELECT SUM(amount) FROM %i WHERE created >= %s", $wpdb->mwaff_payouts, gmdate( 'Y-01-01 00:00:00' ) ) );
		/* translators: %s: an amount of money. */
		$sub     = sprintf( __( '%s in commissions', 'meow-affiliates' ), $this->core->money( $sales->earned ) );
		if ( (int) $sales->earlier >= 10 ) {
			/* translators: %s: a number of sales. */
			$sub .= ', ' . sprintf( __( '%s the 30 days before', 'meow-affiliates' ), number_format_i18n( (int) $sales->earlier ) );
		}
		?>
		<div class="meow-hq-kpi-strip">
			<?php
			/* translators: %s: number of affiliates. */
			$this->kpi( __( 'Payments due', 'meow-affiliates' ), $this->core->money( $owed ), sprintf( _n( '%s affiliate waiting', '%s affiliates waiting', count( $due ), 'meow-affiliates' ), number_format_i18n( count( $due ) ) ) );
			$this->kpi( __( 'Sales via affiliates, 30 days', 'meow-affiliates' ), number_format_i18n( (int) $sales->recent ), $sub, $this->url( array( 'tab' => 'referrals' ) ) );
			/* translators: %s: a percentage, like 1.2%. */
			$this->kpi( __( 'Visits, 30 days', 'meow-affiliates' ), number_format_i18n( (int) $visits->n ), (int) $visits->n ? sprintf( __( '%s became a sale', 'meow-affiliates' ), round( 100 * (int) $visits->converted / (int) $visits->n, 1 ) . '%' ) : '', $this->url( array( 'tab' => 'visits' ) ) );
			$this->kpi( __( 'Paid this year', 'meow-affiliates' ), $this->core->money( $paid ), '', $this->url( array( 'tab' => 'payouts' ) ) );
			?>
		</div>
		<?php $this->charts->render(); ?>
		<h2 class="mhq-section-title"><?php esc_html_e( 'Payments due', 'meow-affiliates' ); ?></h2>
		<?php if ( ! $due ) : ?>
			<p class="mhq-empty"><?php esc_html_e( 'Nothing to pay. Every sale is paid 🙂', 'meow-affiliates' ); ?></p>
		<?php else : ?>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Affiliate', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Pay to', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th>
				<th><?php esc_html_e( 'Waiting since', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Amount', 'meow-affiliates' ); ?></th>
				<th class="num"><?php /* translators: %s: number of days. */ echo esc_html( sprintf( __( 'Over %s days old', 'meow-affiliates' ), (int) $this->core->get_option( 'pay_after_days' ) ) ); ?></th><th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $due as $row ) : ?>
				<?php $affiliate = isset( $affiliates[ (int) $row->affiliate_id ] ) ? $affiliates[ (int) $row->affiliate_id ] : null; ?>
				<tr>
					<td><strong><?php echo wp_kses( $this->profile_link( $affiliate, (int) $row->affiliate_id ), self::HTML ); ?></strong><br><span class="mhq-note">#<?php echo (int) $row->affiliate_id; ?></span></td>
					<td><?php echo esc_html( $affiliate ? $this->core->db->email_of( $affiliate ) : '' ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->n ) ); ?></td>
					<td><?php echo esc_html( $this->ago( $row->oldest ) ); ?></td>
					<td class="num"><?php echo esc_html( $this->core->money( $row->total ) ); ?></td>
					<td class="num"><?php echo (float) $row->ready > 0 ? '<strong>' . esc_html( $this->core->money( $row->ready ) ) . '</strong>' : '<span class="mhq-note">0</span>'; ?></td>
					<td><div class="mhq-row-form"><a class="button<?php echo (float) $row->ready > 0 ? ' button-primary' : ''; ?>" href="<?php echo esc_url( $this->url( array( 'pay' => (int) $row->affiliate_id ) ) ); ?>"><?php esc_html_e( 'Pay', 'meow-affiliates' ); ?></a></div></td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif;
	}

	/** Pick which sales of one affiliate to pay (by default the ones old enough), then mark them paid. */
	private function pay_screen( $affiliate ) {
		global $wpdb;
		$rows   = $this->core->db->get_unpaid( (int) $affiliate->id );
		$cutoff = $this->pay_cutoff();
		$last   = (string) $wpdb->get_var( $wpdb->prepare( "SELECT method FROM %i WHERE method NOT IN ('', 'manual') ORDER BY created DESC LIMIT 1", $wpdb->mwaff_payouts ) );
		$name   = $this->core->db->name_of( $affiliate );
		echo '<p class="maff-back"><a href="' . esc_url( $this->url() ) . '">← ' . esc_html__( 'Payments due', 'meow-affiliates' ) . '</a></p>';
		if ( ! $rows ) {
			/* translators: %s: an affiliate's name. */
			echo '<p class="mhq-empty">' . esc_html( sprintf( __( 'Nothing to pay to %s.', 'meow-affiliates' ), $name ) ) . '</p>';
			return;
		}
		/* translators: 1: number of sales. 2: an amount of money. 3: an affiliate's name. */
		$confirm = __( 'Mark %1$s sale(s), %2$s, to %3$s as paid? Send the money first.', 'meow-affiliates' );
		/* translators: 1: an amount of money. 2: number of selected sales. 3: number of sales in total. */
		$summary = __( '%1$s for %2$s of %3$s sales', 'meow-affiliates' );
		$this->form_start( 'pay', '', array(
			'id'            => 'mwaff-pay',
			'data-name'     => $name,
			'data-currency' => $this->core->currency(),
			'data-confirm'  => $confirm,
			'data-summary'  => $summary,
		) );
		?>
			<input type="hidden" name="affiliate_id" value="<?php echo (int) $affiliate->id; ?>">
			<div class="maff-toolbar">
				<h2 class="mhq-section-title"><?php /* translators: %s: an affiliate's name. */ echo esc_html( sprintf( __( 'Pay %s', 'meow-affiliates' ), $name ) ); ?> <span class="mhq-note">#<?php echo (int) $affiliate->id; ?> · <?php echo esc_html( $this->core->db->email_of( $affiliate ) ); ?></span></h2>
				<div class="maff-pay-pick">
					<label for="mwaff-pay-until"><?php esc_html_e( 'Select the sales up to', 'meow-affiliates' ); ?></label>
					<input type="date" id="mwaff-pay-until" value="<?php echo esc_attr( $cutoff ); ?>">
					<button type="button" class="button" data-pick="all"><?php esc_html_e( 'All', 'meow-affiliates' ); ?></button>
					<button type="button" class="button" data-pick="none"><?php esc_html_e( 'None', 'meow-affiliates' ); ?></button>
				</div>
			</div>
			<table class="widefat striped maff-pay-table">
				<thead><tr><th class="check"><input type="checkbox" id="mwaff-pay-all" aria-label="<?php esc_attr_e( 'Select all', 'meow-affiliates' ); ?>"></th><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Order', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'What', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Commission', 'meow-affiliates' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<?php $day = $this->day( $row->created ); ?>
					<tr>
						<td class="check"><input type="checkbox" name="referral_ids[]" value="<?php echo (int) $row->id; ?>" data-date="<?php echo esc_attr( $day ); ?>" data-amount="<?php echo esc_attr( (float) $row->amount ); ?>"<?php checked( $day <= $cutoff ); ?>></td>
						<td><?php echo esc_html( $day ); ?></td>
						<td><?php echo wp_kses( $this->order_link( $row ), self::HTML ); ?></td>
						<td><?php echo esc_html( wp_trim_words( $row->description, 12 ) ); ?></td>
						<td class="num"><?php echo esc_html( $this->core->money( $row->amount ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<div class="maff-savebar maff-paybar">
				<span class="maff-pay-sum"></span>
				<label for="mwaff-pay-method"><?php esc_html_e( 'Paid with', 'meow-affiliates' ); ?></label>
				<input type="text" id="mwaff-pay-method" name="method" value="<?php echo esc_attr( $last ? $last : 'PayPal' ); ?>" placeholder="PayPal, Wise…">
				<button class="button button-primary"><?php esc_html_e( 'Mark as paid', 'meow-affiliates' ); ?></button>
			</div>
		</form>
		<?php
	}

	// ── Affiliates ───────────────────────────────────────────────────────────

	private function tab_affiliates( $affiliates ) {
		global $wpdb;
		$one = absint( $this->param( 'affiliate', 0 ) );
		if ( $one && isset( $affiliates[ $one ] ) ) {
			$this->profile( $affiliates[ $one ] );
			return;
		}
		$stats = array();
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT affiliate_id, SUM(IF(status = 'unpaid', amount, 0)) unpaid, SUM(IF(status = 'paid', amount, 0)) paid, SUM(status IN ('unpaid', 'paid')) sales, MAX(IF(status IN ('unpaid', 'paid'), created, NULL)) last_sale FROM %i GROUP BY affiliate_id", $wpdb->mwaff_referrals ) ) as $row ) {
			$stats[ (int) $row->affiliate_id ] = $row;
		}
		$earned = function ( $id ) use ( $stats ) {
			return isset( $stats[ $id ] ) ? (float) $stats[ $id ]->paid + (float) $stats[ $id ]->unpaid : 0;
		};
		// Applications first, then the affiliates who earned the most.
		uasort( $affiliates, function ( $a, $b ) use ( $earned ) {
			if ( ( 'pending' === $a->status ) !== ( 'pending' === $b->status ) ) {
				return 'pending' === $a->status ? -1 : 1;
			}
			return $earned( (int) $b->id ) <=> $earned( (int) $a->id );
		} );
		$this->edit_panel( $affiliates );
		$this->form_start( 'add', 'mhq-panel mhq-row-form maff-form maff-add' );
		?>
			<strong><?php esc_html_e( 'Add an affiliate', 'meow-affiliates' ); ?></strong>
			<input type="text" name="who" placeholder="<?php esc_attr_e( 'Email or username', 'meow-affiliates' ); ?>" required>
			<input type="number" name="rate" placeholder="<?php esc_attr_e( 'Rate %', 'meow-affiliates' ); ?>" min="0" max="100" step="any">
			<button class="button"><?php esc_html_e( 'Add', 'meow-affiliates' ); ?></button>
			<span class="mhq-note"><?php /* translators: %s: a rate, like 20%. */ echo esc_html( sprintf( __( 'Empty rate = the default (%s).', 'meow-affiliates' ), $this->core->rate_label( null ) ) ); ?></span>
		</form>
		<?php if ( ! $affiliates ) : ?>
			<p class="mhq-empty"><?php esc_html_e( 'No affiliate yet. Add your first one above: they need a user account on this site.', 'meow-affiliates' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<table class="widefat striped">
			<thead><tr>
				<th><?php esc_html_e( 'Affiliate', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Link', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Rate', 'meow-affiliates' ); ?></th>
				<th class="num"><?php esc_html_e( 'Visits', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Unpaid', 'meow-affiliates' ); ?></th>
				<th class="num"><?php esc_html_e( 'Paid', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Last sale', 'meow-affiliates' ); ?></th><th></th>
			</tr></thead>
			<tbody>
			<?php foreach ( $affiliates as $id => $affiliate ) : ?>
				<?php
				$stat = isset( $stats[ $id ] ) ? $stats[ $id ] : null;
				$name = $this->core->db->name_of( $affiliate );
				?>
				<tr class="<?php echo in_array( $affiliate->status, array( 'paused', 'rejected' ), true ) ? 'is-off' : ''; ?>">
					<td><strong><?php echo wp_kses( $this->profile_link( $affiliate, $id ), self::HTML ); ?></strong><?php echo wp_kses( 'active' === $affiliate->status ? '' : ' ' . $this->status_badge( $affiliate->status ), self::HTML ); ?><br><span class="mhq-note"><?php echo esc_html( $affiliate->user_email ); ?></span></td>
					<td><code>?<?php echo esc_html( $this->core->tracking->variable() . '=' . $id ); ?></code></td>
					<td><?php echo esc_html( $this->core->rate_label( $affiliate ) ); ?><?php echo null === $affiliate->rate ? ' <span class="mhq-note">' . esc_html__( 'default', 'meow-affiliates' ) . '</span>' : ''; ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $affiliate->visits ) ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( $stat ? (int) $stat->sales : 0 ) ); ?></td>
					<td class="num"><?php echo $stat && (float) $stat->unpaid > 0 ? '<strong>' . esc_html( $this->core->money( $stat->unpaid ) ) . '</strong>' : '<span class="mhq-note">0</span>'; ?></td>
					<td class="num"><?php echo esc_html( $this->core->money( $stat ? $stat->paid : 0 ) ); ?></td>
					<td><?php echo $stat && $stat->last_sale ? esc_html( $this->ago( $stat->last_sale ) ) : '<span class="mhq-note">' . esc_html__( 'never', 'meow-affiliates' ) . '</span>'; ?></td>
					<td>
						<?php $this->form_start( 'status', 'mhq-row-form' ); ?>
							<input type="hidden" name="affiliate_id" value="<?php echo (int) $id; ?>">
							<?php if ( 'pending' === $affiliate->status ) : ?>
								<button class="button button-primary" name="status" value="active"><?php esc_html_e( 'Approve', 'meow-affiliates' ); ?></button>
								<button class="button" name="status" value="rejected" data-confirm="<?php /* translators: %s: an affiliate's name. */ echo esc_attr( sprintf( __( 'Reject the application of %s? They will be told by email.', 'meow-affiliates' ), $name ) ); ?>"><?php esc_html_e( 'Reject', 'meow-affiliates' ); ?></button>
							<?php else : ?>
								<a class="button" href="<?php echo esc_url( $this->url( array( 'tab' => 'affiliates', 'edit' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'meow-affiliates' ); ?></a>
								<?php if ( 'active' === $affiliate->status ) : ?>
									<button class="button" name="status" value="paused" data-confirm="<?php /* translators: %s: an affiliate's name. */ echo esc_attr( sprintf( __( 'Pause %s? Their link stops earning.', 'meow-affiliates' ), $name ) ); ?>"><?php esc_html_e( 'Pause', 'meow-affiliates' ); ?></button>
								<?php else : ?>
									<button class="button" name="status" value="active"><?php esc_html_e( 'Activate', 'meow-affiliates' ); ?></button>
								<?php endif; ?>
							<?php endif; ?>
						</form>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	private function edit_panel( $affiliates ) {
		$id = absint( $this->param( 'edit', 0 ) );
		if ( ! $id || empty( $affiliates[ $id ] ) ) {
			return;
		}
		$affiliate    = $affiliates[ $id ];
		$from_profile = (bool) $this->param( 'affiliate' );
		$this->form_start( 'save_affiliate', 'mhq-panel maff-form maff-edit' );
		?>
			<input type="hidden" name="affiliate_id" value="<?php echo (int) $id; ?>">
			<input type="hidden" name="from_profile" value="<?php echo $from_profile ? 1 : ''; ?>">
			<h3><?php echo esc_html( $this->core->db->name_of( $affiliate ) ); ?> <span class="mhq-note">#<?php echo (int) $id; ?> · <?php echo esc_html( $affiliate->user_email ); ?></span></h3>
			<div class="maff-edit-grid">
				<div class="maff-field"><label for="mwaff-edit-rate"><?php esc_html_e( 'Rate', 'meow-affiliates' ); ?></label>
					<span class="maff-num"><input type="number" id="mwaff-edit-rate" name="rate" step="any" min="0" value="<?php echo esc_attr( null === $affiliate->rate ? '' : (float) $affiliate->rate ); ?>" placeholder="<?php esc_attr_e( 'default', 'meow-affiliates' ); ?>"><select name="rate_type" aria-label="<?php esc_attr_e( 'Rate type', 'meow-affiliates' ); ?>"><option value="percentage"<?php selected( $affiliate->rate_type, 'percentage' ); ?>>%</option><option value="flat"<?php selected( $affiliate->rate_type, 'flat' ); ?>><?php esc_html_e( 'per order', 'meow-affiliates' ); ?></option></select></span></div>
				<div class="maff-field"><label for="mwaff-edit-email"><?php esc_html_e( 'Pay to', 'meow-affiliates' ); ?></label><input type="email" id="mwaff-edit-email" name="payment_email" value="<?php echo esc_attr( $affiliate->payment_email ); ?>"></div>
				<div class="maff-field"><label for="mwaff-edit-status"><?php esc_html_e( 'Status', 'meow-affiliates' ); ?></label><select id="mwaff-edit-status" name="status"><option value="active"<?php selected( $affiliate->status, 'active' ); ?>><?php esc_html_e( 'Active', 'meow-affiliates' ); ?></option><option value="paused"<?php selected( $affiliate->status, 'paused' ); ?>><?php esc_html_e( 'Paused', 'meow-affiliates' ); ?></option></select></div>
				<div class="maff-field maff-notes"><label for="mwaff-edit-notes"><?php esc_html_e( 'Notes', 'meow-affiliates' ); ?></label><textarea id="mwaff-edit-notes" name="notes" rows="2"><?php echo esc_textarea( $affiliate->notes ); ?></textarea></div>
			</div>
			<div class="maff-edit-actions"><a class="button" href="<?php echo esc_url( $from_profile ? $this->profile_url( $id ) : $this->url( array( 'tab' => 'affiliates' ) ) ); ?>"><?php esc_html_e( 'Cancel', 'meow-affiliates' ); ?></a><button class="button button-primary"><?php esc_html_e( 'Save', 'meow-affiliates' ); ?></button></div>
		</form>
		<?php
	}

	/** One affiliate's page: who they are, their numbers and charts, sales, payouts, and where their visitors land and come from. */
	private function profile( $affiliate ) {
		global $wpdb;
		$core    = $this->core;
		$id      = (int) $affiliate->id;
		$since30 = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
		$since90 = gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS );
		$money   = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(IF(status = 'unpaid', amount, 0)) unpaid, SUM(status = 'unpaid') unpaid_n, SUM(IF(status = 'paid', amount, 0)) paid, COUNT(*) sales, SUM(created >= %s) sales30 FROM %i WHERE affiliate_id = %d AND status IN ('paid', 'unpaid')", $since30, $wpdb->mwaff_referrals, $id ) );
		$visits  = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(referral_id > 0) converted, SUM(created >= %s) n30 FROM %i WHERE affiliate_id = %d", $since30, $wpdb->mwaff_visits, $id ) );
		$sales   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE affiliate_id = %d ORDER BY created DESC LIMIT 10", $wpdb->mwaff_referrals, $id ) );
		$payouts = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE affiliate_id = %d ORDER BY created DESC LIMIT 20", $wpdb->mwaff_payouts, $id ) );
		$pages   = array_slice( $this->merge_paths( $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING_INDEX(url, '?', 1) page, COUNT(*) visits, SUM(referral_id > 0) sales FROM %i WHERE affiliate_id = %d AND created >= %s GROUP BY page ORDER BY visits DESC LIMIT 100", $wpdb->mwaff_visits, $id, $since90 ) ) ), 0, 8 );
		$sources = $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING_INDEX(SUBSTRING_INDEX(referrer, '/', 3), '/', -1) page, COUNT(*) visits, SUM(referral_id > 0) sales FROM %i WHERE affiliate_id = %d AND created >= %s GROUP BY page ORDER BY visits DESC LIMIT 8", $wpdb->mwaff_visits, $id, $since90 ) );
		$all     = (int) $affiliate->visits;
		$earned  = (float) $money->paid + (float) $money->unpaid;
		$pay_url = $this->url( array( 'pay' => $id ) );

		echo '<p class="maff-back"><a href="' . esc_url( $this->url( array( 'tab' => 'affiliates' ) ) ) . '">← ' . esc_html__( 'Affiliates', 'meow-affiliates' ) . '</a></p>';
		$this->edit_panel( array( $id => $affiliate ) );
		?>
		<div class="mhq-panel maff-profile">
			<div class="maff-profile-who">
				<h2><?php echo esc_html( $core->db->name_of( $affiliate ) ); ?> <?php echo wp_kses( $this->status_badge( $affiliate->status ), self::HTML ); ?></h2>
				<p class="mhq-note">#<?php echo (int) $id; ?> · <?php echo esc_html( $affiliate->user_email ); ?> · <?php /* translators: %s: a month and year. */ echo esc_html( sprintf( __( 'since %s', 'meow-affiliates' ), date_i18n( 'M Y', strtotime( $affiliate->created ) ) ) ); ?><?php echo $affiliate->website ? ' · ' . esc_html( $affiliate->website ) : ''; ?></p>
				<?php if ( $affiliate->promotion ) : ?><p class="mhq-note"><?php echo esc_html( $affiliate->promotion ); ?></p><?php endif; ?>
			</div>
			<dl>
				<div><dt><?php esc_html_e( 'Link', 'meow-affiliates' ); ?></dt><dd><code><?php echo esc_html( $core->referral_url( $id ) ); ?></code></dd></div>
				<div><dt><?php esc_html_e( 'Rate', 'meow-affiliates' ); ?></dt><dd><?php echo esc_html( $core->rate_label( $affiliate ) ); ?></dd></div>
			</dl>
			<div class="maff-profile-actions">
				<a class="button" href="<?php echo esc_url( $this->profile_url( $id, array( 'edit' => $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'meow-affiliates' ); ?></a>
				<?php if ( (float) $money->unpaid > 0 ) : ?><a class="button button-primary" href="<?php echo esc_url( $pay_url ); ?>"><?php esc_html_e( 'Pay', 'meow-affiliates' ); ?></a><?php endif; ?>
			</div>
		</div>
		<div class="meow-hq-kpi-strip">
			<?php
			/* translators: %s: number of sales. */
			$this->kpi( __( 'Not paid yet', 'meow-affiliates' ), $core->money( $money->unpaid ), sprintf( _n( '%s sale', '%s sales', (int) $money->unpaid_n, 'meow-affiliates' ), number_format_i18n( (int) $money->unpaid_n ) ), (float) $money->unpaid > 0 ? $pay_url : '' );
			/* translators: %s: an amount of money. */
			$this->kpi( __( 'Paid so far', 'meow-affiliates' ), $core->money( $money->paid ), $earned > 0 ? sprintf( __( '%s earned in total', 'meow-affiliates' ), $core->money( $earned ) ) : '' );
			/* translators: %s: a number. */
			$this->kpi( __( 'Sales', 'meow-affiliates' ), number_format_i18n( (int) $money->sales ), sprintf( __( '%s in the last 30 days', 'meow-affiliates' ), number_format_i18n( (int) $money->sales30 ) ), $this->url( array( 'tab' => 'referrals', 'affiliate' => $id ) ) );
			/* translators: 1: a number. 2: a percentage, like 1.2%. */
			$this->kpi( __( 'Visits', 'meow-affiliates' ), number_format_i18n( $all ), $all ? sprintf( __( '%1$s in the last 30 days, %2$s became a sale', 'meow-affiliates' ), number_format_i18n( (int) $visits->n30 ), round( 100 * (int) $visits->converted / $all, 1 ) . '%' ) : '' );
			?>
		</div>
		<?php $this->charts->render( $id ); ?>
		<div class="maff-profile-grid">
			<div>
				<h2 class="mhq-section-title"><?php esc_html_e( 'Latest sales', 'meow-affiliates' ); ?></h2>
				<?php if ( ! $sales ) : ?>
					<p class="mhq-empty"><?php esc_html_e( 'No sale yet.', 'meow-affiliates' ); ?></p>
				<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Order', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'What', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Commission', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Status', 'meow-affiliates' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $sales as $sale ) : ?>
						<tr><td><?php echo esc_html( $this->day( $sale->created ) ); ?></td><td><?php echo wp_kses( $this->order_link( $sale ), self::HTML ); ?></td><td><?php echo esc_html( wp_trim_words( $sale->description, 8 ) ); ?></td><td class="num"><?php echo esc_html( $core->money( $sale->amount ) ); ?></td><td><?php echo wp_kses( $this->status_badge( $sale->status ), self::HTML ); ?></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<p class="mhq-note"><a href="<?php echo esc_url( $this->url( array( 'tab' => 'referrals', 'affiliate' => $id ) ) ); ?>"><?php esc_html_e( 'All their sales', 'meow-affiliates' ); ?></a></p>
				<?php endif; ?>
			</div>
			<div>
				<h2 class="mhq-section-title"><?php esc_html_e( 'Paid to them', 'meow-affiliates' ); ?></h2>
				<?php if ( ! $payouts ) : ?>
					<p class="mhq-empty"><?php esc_html_e( 'No payout yet.', 'meow-affiliates' ); ?></p>
				<?php else : ?>
				<table class="widefat striped">
					<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Method', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Amount', 'meow-affiliates' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $payouts as $payout ) : ?>
						<tr><td><?php echo esc_html( $this->day( $payout->created ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( (int) $payout->sales ) ); ?></td><td><?php echo esc_html( $payout->method ); ?></td><td class="num"><strong><?php echo esc_html( $core->money( $payout->amount ) ); ?></strong></td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
				<?php endif; ?>
			</div>
			<?php
			$this->visit_table( __( 'Landing pages', 'meow-affiliates' ), __( 'Page', 'meow-affiliates' ), $pages, '/' );
			$this->visit_table( __( 'Coming from', 'meow-affiliates' ), __( 'Site', 'meow-affiliates' ), $sources, __( 'Direct or unknown', 'meow-affiliates' ) );
			?>
		</div>
		<?php
	}

	private function visit_table( $title, $column, $rows, $empty_label ) {
		echo '<div><h2 class="mhq-section-title">' . esc_html( $title ) . ' <span class="mhq-note">' . esc_html__( '90 days', 'meow-affiliates' ) . '</span></h2>';
		if ( ! $rows ) {
			echo '<p class="mhq-empty">' . esc_html__( 'No visit in the last 90 days.', 'meow-affiliates' ) . '</p></div>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $column ) . '</th><th class="num">' . esc_html__( 'Visits', 'meow-affiliates' ) . '</th><th class="num">' . esc_html__( 'Sales', 'meow-affiliates' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . ( '' === (string) $row->page ? '<span class="mhq-note">' . esc_html( $empty_label ) . '</span>' : esc_html( $row->page ) ) . '</td><td class="num">' . esc_html( number_format_i18n( (int) $row->visits ) ) . '</td><td class="num">' . esc_html( number_format_i18n( (int) $row->sales ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/** The same page reached as http, https or www is one page: rows are merged by path, busiest first. */
	private function merge_paths( $rows ) {
		$out = array();
		foreach ( $rows as $row ) {
			$path = wp_parse_url( $row->page, PHP_URL_PATH );
			$path = $path ? $path : '/';
			if ( ! isset( $out[ $path ] ) ) {
				$out[ $path ] = (object) array( 'page' => $path, 'visits' => 0, 'sales' => 0 );
			}
			$out[ $path ]->visits += (int) $row->visits;
			$out[ $path ]->sales  += (int) $row->sales;
		}
		usort( $out, function ( $a, $b ) {
			return $b->visits <=> $a->visits;
		} );
		return $out;
	}

	// ── Referrals ────────────────────────────────────────────────────────────

	private function tab_referrals( $affiliates ) {
		global $wpdb;
		$statuses = array(
			'all'      => __( 'All', 'meow-affiliates' ),
			'unpaid'   => __( 'Unpaid', 'meow-affiliates' ),
			'pending'  => __( 'Pending', 'meow-affiliates' ),
			'paid'     => __( 'Paid', 'meow-affiliates' ),
			'rejected' => __( 'Rejected', 'meow-affiliates' ),
		);
		$status   = sanitize_key( $this->param( 'status', 'all' ) );
		if ( ! isset( $statuses[ $status ] ) ) {
			$status = 'all';
		}
		$affiliate = absint( $this->param( 'affiliate', 0 ) );
		// "Any status" and "any affiliate" are written as conditions that are always true, so one prepared query serves every filter.
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE (%s = 'all' OR status = %s) AND (%d = 0 OR affiliate_id = %d) ORDER BY created DESC LIMIT 100", $wpdb->mwaff_referrals, $status, $status, $affiliate, $affiliate ) );
		$by    = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) n FROM %i WHERE (%d = 0 OR affiliate_id = %d) GROUP BY status", $wpdb->mwaff_referrals, $affiliate, $affiliate ), OBJECT_K );
		$total = array_sum( wp_list_pluck( $by, 'n' ) );
		?>
		<div class="maff-toolbar">
			<div class="mhq-seg">
				<?php foreach ( $statuses as $key => $label ) : ?>
					<a class="mhq-seg-item<?php echo $key === $status ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->url( array( 'tab' => 'referrals', 'status' => $key, 'affiliate' => $affiliate ? $affiliate : false ) ) ); ?>"><?php echo esc_html( $label ); ?><span class="mhq-seg-count"><?php echo esc_html( number_format_i18n( 'all' === $key ? $total : ( isset( $by[ $key ] ) ? (int) $by[ $key ]->n : 0 ) ) ); ?></span></a>
				<?php endforeach; ?>
			</div>
			<?php if ( $affiliate ) : ?>
				<span><?php echo esc_html( $this->core->db->name_of( isset( $affiliates[ $affiliate ] ) ? $affiliates[ $affiliate ] : null ) ); ?> · <a href="<?php echo esc_url( $this->url( array( 'tab' => 'referrals', 'status' => $status ) ) ); ?>"><?php esc_html_e( 'show everyone', 'meow-affiliates' ); ?></a></span>
			<?php endif; ?>
		</div>
		<?php if ( ! $rows ) : ?>
			<p class="mhq-empty"><?php esc_html_e( 'No referral here.', 'meow-affiliates' ); ?></p>
			<?php return; ?>
		<?php endif; ?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Affiliate', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Order', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'What', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Commission', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Status', 'meow-affiliates' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<tr>
					<td><?php echo esc_html( $this->day( $row->created ) ); ?></td>
					<td><?php echo wp_kses( $this->profile_link( isset( $affiliates[ (int) $row->affiliate_id ] ) ? $affiliates[ (int) $row->affiliate_id ] : null, (int) $row->affiliate_id ), self::HTML ); ?></td>
					<td><?php echo wp_kses( $this->order_link( $row ), self::HTML ); ?></td>
					<td><?php echo esc_html( wp_trim_words( $row->description, 8 ) ); ?></td>
					<td class="num"><?php echo esc_html( $this->core->money( $row->amount ) ); ?></td>
					<td><?php echo wp_kses( $this->status_badge( $row->status ), self::HTML ); ?></td>
					<td>
						<?php if ( in_array( $row->status, array( 'pending', 'unpaid' ), true ) ) : ?>
							<?php $this->form_start( 'referral', 'mhq-row-form' ); ?>
							<input type="hidden" name="referral_id" value="<?php echo (int) $row->id; ?>">
							<?php if ( 'pending' === $row->status ) : ?><button class="button" name="status" value="unpaid"><?php esc_html_e( 'Accept', 'meow-affiliates' ); ?></button><?php endif; ?>
							<button class="button" name="status" value="rejected" data-confirm="<?php esc_attr_e( 'Reject this referral? The affiliate will not be paid for it.', 'meow-affiliates' ); ?>"><?php esc_html_e( 'Reject', 'meow-affiliates' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<p class="mhq-note"><?php esc_html_e( 'The latest 100.', 'meow-affiliates' ); ?></p>
		<?php
	}

	// ── Payouts ──────────────────────────────────────────────────────────────

	private function tab_payouts( $affiliates ) {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY created DESC LIMIT 200", $wpdb->mwaff_payouts ) );
		if ( ! $rows ) {
			echo '<p class="mhq-empty">' . esc_html__( 'No payout yet.', 'meow-affiliates' ) . '</p>';
			return;
		}
		?>
		<table class="widefat striped">
			<thead><tr><th><?php esc_html_e( 'Date', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Affiliate', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Method', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'By', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Amount', 'meow-affiliates' ); ?></th><th></th></tr></thead>
			<tbody>
			<?php foreach ( $rows as $row ) : ?>
				<?php
				$affiliate = isset( $affiliates[ (int) $row->affiliate_id ] ) ? $affiliates[ (int) $row->affiliate_id ] : null;
				$by        = $row->created_by ? get_userdata( $row->created_by ) : null;
				?>
				<tr>
					<td><?php echo esc_html( $this->day( $row->created ) ); ?></td>
					<td><?php echo wp_kses( $this->profile_link( $affiliate, (int) $row->affiliate_id ), self::HTML ); ?></td>
					<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->sales ) ); ?></td>
					<td><?php echo esc_html( $row->method ); ?></td>
					<td><?php echo esc_html( $by ? $by->display_name : '' ); ?></td>
					<td class="num"><strong><?php echo esc_html( $this->core->money( $row->amount ) ); ?></strong></td>
					<td>
						<?php if ( strtotime( $row->created . ' UTC' ) > time() - 30 * DAY_IN_SECONDS ) : // Undo is for a recent mis-click, not for history. ?>
							<?php $this->form_start( 'undo_payout', 'mhq-row-form' ); ?>
							<input type="hidden" name="payout_id" value="<?php echo (int) $row->id; ?>">
							<button class="button" data-confirm="<?php /* translators: 1: an amount of money. 2: an affiliate's name. */ echo esc_attr( sprintf( __( 'Remove this %1$s payout to %2$s? Its sales become unpaid again.', 'meow-affiliates' ), $this->core->money( $row->amount ), $this->core->db->name_of( $affiliate ) ) ); ?>"><?php esc_html_e( 'Undo', 'meow-affiliates' ); ?></button>
							</form>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
	}

	// ── Visits ───────────────────────────────────────────────────────────────

	private function tab_visits( $affiliates ) {
		global $wpdb;
		$days = absint( $this->param( 'days', 30 ) );
		if ( ! in_array( $days, array( 7, 30, 90, 365 ), true ) ) {
			$days = 30;
		}
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT affiliate_id, COUNT(*) visits, SUM(referral_id > 0) sales, MAX(created) last_visit FROM %i WHERE created >= %s GROUP BY affiliate_id ORDER BY visits DESC", $wpdb->mwaff_visits, $since ) );
		$pages = array_slice( $this->merge_paths( $wpdb->get_results( $wpdb->prepare( "SELECT SUBSTRING_INDEX(url, '?', 1) page, COUNT(*) visits, SUM(referral_id > 0) sales FROM %i WHERE created >= %s GROUP BY page ORDER BY visits DESC LIMIT 200", $wpdb->mwaff_visits, $since ) ) ), 0, 10 );
		?>
		<div class="mhq-seg maff-days">
			<?php foreach ( array( 7, 30, 90, 365 ) as $d ) : ?>
				<a class="mhq-seg-item<?php echo $d === $days ? ' is-active' : ''; ?>" href="<?php echo esc_url( $this->url( array( 'tab' => 'visits', 'days' => $d ) ) ); ?>"><?php /* translators: %s: number of days, shown as a short label like "30d". */ echo esc_html( sprintf( __( '%sd', 'meow-affiliates' ), $d ) ); ?></a>
			<?php endforeach; ?>
		</div>
		<?php
		if ( ! $rows ) {
			echo '<p class="mhq-empty">' . esc_html__( 'No visit in this period.', 'meow-affiliates' ) . '</p>';
			return;
		}
		?>
		<div class="maff-visits">
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Affiliate', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Visits', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Conversion', 'meow-affiliates' ); ?></th><th><?php esc_html_e( 'Last visit', 'meow-affiliates' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $rows as $row ) : ?>
					<tr>
						<td><?php echo wp_kses( $this->profile_link( isset( $affiliates[ (int) $row->affiliate_id ] ) ? $affiliates[ (int) $row->affiliate_id ] : null, (int) $row->affiliate_id ), self::HTML ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->visits ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( (int) $row->sales ) ); ?></td>
						<td class="num"><?php echo esc_html( round( 100 * (int) $row->sales / max( 1, (int) $row->visits ), 1 ) . '%' ); ?></td>
						<td><?php echo esc_html( $this->ago( $row->last_visit ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<table class="widefat striped">
				<thead><tr><th><?php esc_html_e( 'Landing page', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Visits', 'meow-affiliates' ); ?></th><th class="num"><?php esc_html_e( 'Sales', 'meow-affiliates' ); ?></th></tr></thead>
				<tbody>
				<?php foreach ( $pages as $page ) : ?>
					<tr><td><?php echo esc_html( $page->page ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( (int) $page->visits ) ); ?></td><td class="num"><?php echo esc_html( number_format_i18n( (int) $page->sales ) ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
