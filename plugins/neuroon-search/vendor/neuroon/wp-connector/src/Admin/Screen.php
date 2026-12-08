<?php

namespace Neuroon\Connector\Admin;

use Neuroon\Connector\Capabilities\Capabilities;
use Neuroon\Connector\Connect\Module;
use Neuroon\Connector\Connection\Connection;
use Neuroon\Connector\Consent\MerchantSwitch;
use Neuroon\Connector\Consent\Notice;
use Neuroon\Connector\Registry\Registry;
use Neuroon\Connector\Transport\ChannelState;

defined( 'ABSPATH' ) || exit;

final class Screen {
	private $connection;
	private $merchant;
	private $capabilities;
	private $registry;
	private $channel;

	public function __construct( Connection $connection, MerchantSwitch $merchant, Capabilities $capabilities, Registry $registry, ?ChannelState $channel = null ) {
		$this->connection   = $connection;
		$this->merchant     = $merchant;
		$this->capabilities = $capabilities;
		$this->registry     = $registry;
		$this->channel      = $channel;
	}

	public function render_site_url_notice(): void {
		if ( ! $this->connection->site_url_changed() && ! $this->origin_refused() ) {
			return;
		}
		echo '<div class="notice notice-warning"><p><strong>' . esc_html__( 'Neuroon has this store at a different address than this site. Nothing is sent to Neuroon until you choose.', 'neuroon-connector' ) . '</strong></p>';
		/* translators: 1: address of this site, 2: address saved when the store was connected */
		echo '<p>' . esc_html( sprintf( __( 'This site is at %1$s. When the store was connected, its address was %2$s.', 'neuroon-connector' ), get_site_url(), $this->connection->site_url() ) ) . '</p>';
		$this->render_moved_form();
		$this->render_post_button( 'nrn_connector_site_copy', __( 'It is a copy (testing or staging)', 'neuroon-connector' ) );
		echo '</div>';
	}

	private function origin_refused(): bool {
		return null !== $this->channel && 'origin.mismatch' === $this->channel->reason();
	}

	private function render_moved_form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( Module::START_ACTION ) . '" />';
		wp_nonce_field( Module::START_ACTION, 'nrn_connector_nonce' );
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'I moved to this address', 'neuroon-connector' ) . '</button></p>';
		echo '</form>';
	}

	public function is_connected(): bool {
		return $this->connection->is_connected();
	}

	public function render_header( bool $search_page = false ): void {
		if ( $this->connection->is_connected() || $search_page ) {
			return;
		}
		echo '<div class="card"><h2>' . esc_html__( 'Connect your store with Neuroon', 'neuroon-connector' ) . '</h2>';
		$this->render_connect_block();
		echo '</div>';
	}

	public function render_connection_page(): void {
		if ( ! $this->connection->is_connected() ) {
			echo '<div class="card"><h2>' . esc_html__( 'Connect to Neuroon', 'neuroon-connector' ) . '</h2>';
			echo '<p>' . esc_html__( 'This store is not connected to Neuroon.', 'neuroon-connector' ) . '</p>';
			$this->render_connect_block();
			echo '</div>';
		} else {
			echo '<div class="card"><h2>' . esc_html__( 'Neuroon connection', 'neuroon-connector' ) . '</h2>';
			echo '<p>' . esc_html__( 'This store is connected to your Neuroon account.', 'neuroon-connector' ) . '</p>';
			echo '<details><summary>' . esc_html__( 'Technical details', 'neuroon-connector' ) . '</summary>';
			/* translators: %s: Neuroon shop identifier */
			echo '<p>' . esc_html( sprintf( __( 'Shop ID: %s', 'neuroon-connector' ), $this->connection->shop_id() ) ) . '</p>';
			/* translators: %s: connector version */
			echo '<p>' . esc_html( sprintf( __( 'Connector version %s.', 'neuroon-connector' ), \Neuroon\Connector\Version::CURRENT ) ) . '</p>';
			echo '<ul>';
			foreach ( $this->registry->all() as $manifest ) {
				echo '<li>' . esc_html( $manifest->slug() . ' ' . $manifest->version() ) . '</li>';
			}
			echo '</ul>';
			echo '</details>';
			if ( ! $this->registry->search_manages_connection() ) {
				$this->render_post_button( 'nrn_connector_disconnect', __( 'Disconnect this store', 'neuroon-connector' ) );
			}
			echo '</div>';
		}
		echo '<div class="card" id="nrn-customer-data"><h2>' . esc_html__( 'Customer data', 'neuroon-connector' ) . '</h2>';
		$this->render_merchant_switch();
		echo '</div>';
	}

	public function render_connect_block(): void {
		echo '<p>' . esc_html__( 'One click and you come back here with everything ready.', 'neuroon-connector' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nrn_connector_oauth_start" />';
		wp_nonce_field( 'nrn_connector_oauth_start', 'nrn_connector_nonce' );
		echo '<p><button type="submit" class="button button-primary" aria-describedby="nrn-connect-disclosure">' . esc_html__( 'Connect with Neuroon', 'neuroon-connector' ) . '</button></p>';
		echo '<p class="description" id="nrn-connect-disclosure">' . esc_html__( 'Neuroon receives this site’s address, name, language and platform, the Neuroon plugins installed here and the plugin version, to confirm the store is yours. Your orders and your customers’ details stay here unless you choose to share them.', 'neuroon-connector' ) . '</p>';
		echo '</form>';
		echo '<details id="nrn-connector-key"><summary>' . esc_html__( 'Do you have an API key? Connect with the key ›', 'neuroon-connector' ) . '</summary>';
		$this->render_connect_form();
		echo '</details>';
	}

	private function render_connect_form(): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nrn_connector_connect" />';
		wp_nonce_field( 'nrn_connector_connect', 'nrn_connector_nonce' );
		echo '<p><label for="nrn_connector_api_key">' . esc_html__( 'Your API key (it starts with "sk_")', 'neuroon-connector' ) . '</label><br />';
		echo '<input type="password" id="nrn_connector_api_key" name="nrn_connector_api_key" class="regular-text" autocomplete="off" required /></p>';
		echo '<p>' . esc_html__( 'Connecting sends the address of this site and your API key to Neuroon to verify them.', 'neuroon-connector' ) . '</p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Connect to Neuroon', 'neuroon-connector' ) . '</button></p>';
		echo '</form>';
	}

	public function render_merchant_switch(): void {
		$this->render_revocation_notices();
		if ( ! $this->connection->is_connected() ) {
			echo '<p>' . esc_html__( 'This store is not connected to Neuroon.', 'neuroon-connector' ) . '</p>';
			return;
		}
		if ( $this->merchant->is_on() ) {
			$this->render_accepted();
			return;
		}
		if ( $this->merchant->has_pending_acceptance() ) {
			echo '<p role="status">' . esc_html__( 'Waiting for Neuroon to confirm. It stays off until it does.', 'neuroon-connector' ) . '</p>';
			echo '<p>' . esc_html__( 'Changed your mind? Withdraw it and it will never be sent.', 'neuroon-connector' ) . '</p>';
			$this->render_post_button( 'nrn_connector_revoke', __( 'Turn off and revoke', 'neuroon-connector' ) );
			return;
		}
		$this->render_accept_form();
	}

	public function render_capabilities(): void {
		if ( ! $this->connection->is_connected() ) {
			echo '<p>' . esc_html__( 'This store is not connected to Neuroon.', 'neuroon-connector' ) . '</p>';
			return;
		}
		$verdicts = $this->capabilities->get();
		$error    = $this->capabilities->last_error();
		if ( '' !== $error ) {
			/* translators: %s: reason the last capabilities check failed */
			echo '<p role="alert">' . esc_html( sprintf( __( 'The last check failed (%s).', 'neuroon-connector' ), $error ) ) . '</p>';
		}
		if ( null === $verdicts ) {
			echo '<p>' . esc_html__( 'Not checked yet.', 'neuroon-connector' ) . '</p>';
		} else {
			$this->render_verdicts( $verdicts->to_array() );
		}
		$this->render_post_button( 'nrn_connector_refresh', __( 'Check now', 'neuroon-connector' ) );
	}

	private function render_revocation_notices(): void {
		if ( $this->merchant->has_pending_revocation() ) {
			echo '<p role="status">' . esc_html__( 'The revocation could not be delivered to Neuroon yet. It is off in this store and will be retried until delivered.', 'neuroon-connector' ) . '</p>';
		}
		$refusal = $this->merchant->revocation_refusal();
		if ( null === $refusal ) {
			return;
		}
		if ( 0 === $refusal['status'] ) {
			echo '<p role="alert">' . esc_html__( 'Neuroon could not be notified of the last revocation because the key of this store cannot be read. It is off in this store. Connect the store again.', 'neuroon-connector' ) . '</p>';
			return;
		}
		/* translators: %d: HTTP status Neuroon answered to the revocation */
		echo '<p role="alert">' . esc_html( sprintf( __( 'Neuroon refused the notice of the last revocation (HTTP %d). It is off in this store, but Neuroon may still hold the acceptance.', 'neuroon-connector' ), $refusal['status'] ) ) . '</p>';
	}

	private function render_accepted(): void {
		$user_id = (string) $this->merchant->accepted_by();
		$line    = $this->accepted_summary( (string) $this->merchant->accepted_at(), $this->accepted_by_name( $user_id ) );
		echo '<p role="status">' . wp_kses( $line, array( 'time' => array( 'datetime' => array() ) ) ) . '</p>';
		echo '<details><summary>' . esc_html__( 'Technical details', 'neuroon-connector' ) . '</summary>';
		/* translators: %s: text version of the notice that was accepted */
		echo '<p>' . esc_html( sprintf( __( 'Text version: %s', 'neuroon-connector' ), (string) $this->merchant->notice_version() ) ) . '</p>';
		/* translators: %s: WordPress user id of the user who accepted */
		echo '<p>' . esc_html( sprintf( __( 'WordPress user ID: %s', 'neuroon-connector' ), $user_id ) ) . '</p>';
		echo '</details>';
		$this->render_post_button( 'nrn_connector_revoke', __( 'Turn off and revoke', 'neuroon-connector' ) );
	}

	private function accepted_by_name( string $user_id ): string {
		if ( '' === $user_id || '0' === $user_id ) {
			return '';
		}
		$user = get_userdata( (int) $user_id );
		/* translators: %s: WordPress user id of the user who accepted, used when the account no longer has a name */
		return $user ? $user->display_name : sprintf( __( 'user %s', 'neuroon-connector' ), $user_id );
	}

	private function accepted_summary( string $when, string $who ): string {
		$has_when = '' !== $when;
		$has_who  = '' !== $who;
		if ( $has_when && $has_who ) {
			/* translators: 1: acceptance date and time, 2: name of the user who accepted */
			$line = sprintf( esc_html__( 'On since %1$s, accepted by %2$s.', 'neuroon-connector' ), $this->time_tag( $when ), esc_html( $who ) );
		} elseif ( $has_when ) {
			/* translators: %s: acceptance date and time */
			$line = sprintf( esc_html__( 'On since %s.', 'neuroon-connector' ), $this->time_tag( $when ) );
		} elseif ( $has_who ) {
			/* translators: %s: name of the user who accepted */
			$line = sprintf( esc_html__( 'On, accepted by %s.', 'neuroon-connector' ), esc_html( $who ) );
		} else {
			$line = esc_html__( 'On.', 'neuroon-connector' );
		}
		return $line;
	}

	private function time_tag( string $iso ): string {
		$timestamp = strtotime( $iso );
		if ( false === $timestamp ) {
			return esc_html( $iso );
		}
		$format = get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' );
		return '<time datetime="' . esc_attr( $iso ) . '">' . esc_html( wp_date( $format, $timestamp ) ) . '</time>';
	}

	private function render_accept_form(): void {
		$notice = Notice::current( get_locale() );
		echo '<p>' . esc_html__( 'Off. Nothing about orders, sign-ins or carts leaves this store.', 'neuroon-connector' ) . '</p>';
		echo '<p>' . esc_html__( 'Only some Neuroon features need it, such as Neuroon Mail.', 'neuroon-connector' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="nrn_connector_accept" />';
		wp_nonce_field( 'nrn_connector_accept', 'nrn_connector_nonce' );
		echo '<input type="hidden" name="nrn_connector_notice_version" value="' . esc_attr( $notice->version() ) . '" />';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: it only picks the page the store returns to after accepting
		$return = isset( $_GET['nrn_return'] ) ? sanitize_key( wp_unslash( $_GET['nrn_return'] ) ) : '';
		if ( in_array( $return, Menu::GEMS, true ) ) {
			echo '<input type="hidden" name="nrn_connector_return" value="' . esc_attr( $return ) . '" />';
		}
		echo '<h3 id="nrn_connector_notice_title">' . esc_html__( 'Text you are accepting', 'neuroon-connector' ) . '</h3>';
		echo '<div role="region" aria-labelledby="nrn_connector_notice_title" tabindex="0" id="nrn_connector_notice_text">';
		$this->render_notice_text( $notice->text() );
		echo '</div>';
		echo '<p><label for="nrn_connector_accept_notice"><input type="checkbox" name="nrn_connector_accept_notice" id="nrn_connector_accept_notice" value="1" aria-describedby="nrn_connector_notice_text" /> ' . esc_html__( 'I have read the text above and accept it', 'neuroon-connector' ) . '</label></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html__( 'Accept and turn on', 'neuroon-connector' ) . '</button></p>';
		echo '</form>';
	}

	private function render_notice_text( string $text ): void {
		$in_list = false;
		foreach ( explode( "\n", trim( $text ) ) as $line ) {
			$is_item = 0 === strpos( $line, '- ' );
			if ( $in_list && ! $is_item ) {
				echo '</ul>';
				$in_list = false;
			}
			if ( $is_item && ! $in_list ) {
				echo '<ul class="ul-disc">';
				$in_list = true;
			}
			if ( $is_item ) {
				echo '<li>' . esc_html( substr( $line, 2 ) ) . '</li>';
			} elseif ( '' !== $line ) {
				echo '<p>' . esc_html( $line ) . '</p>';
			}
		}
		if ( $in_list ) {
			echo '</ul>';
		}
	}

	private function render_verdicts( array $verdicts ): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Name', 'neuroon-connector' ) . '</th><th>' . esc_html__( 'Allowed', 'neuroon-connector' ) . '</th></tr></thead><tbody>';
		foreach ( array_merge( $verdicts['capabilities'], $verdicts['facts'] ) as $id => $row ) {
			echo '<tr><td>' . esc_html( $this->label( (string) $id ) ) . '</td><td>' . esc_html( $row['allowed'] ? __( 'Yes', 'neuroon-connector' ) : __( 'No', 'neuroon-connector' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	private function label( string $id ): string {
		$labels = array(
			'MAIL_SEND'                   => __( 'Send email with Neuroon Mail', 'neuroon-connector' ),
			'SEARCH_ATTRIBUTION'          => __( 'Search attribution', 'neuroon-connector' ),
			'order.placed'                => __( 'Orders', 'neuroon-connector' ),
			'commerce.order.paid'         => __( 'Order payments', 'neuroon-connector' ),
			'commerce.shopper.identified' => __( 'Customer sign-ins', 'neuroon-connector' ),
			'commerce.cart.updated'       => __( 'Cart changes', 'neuroon-connector' ),
			'commerce.order.refunded'     => __( 'Refunds', 'neuroon-connector' ),
		);
		return $labels[ $id ] ?? $id;
	}

	private function render_post_button( string $action, string $label ): void {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="' . esc_attr( $action ) . '" />';
		wp_nonce_field( $action, 'nrn_connector_nonce' );
		echo '<p><button type="submit" class="button">' . esc_html( $label ) . '</button></p>';
		echo '</form>';
	}
}
