<?php

namespace WPPilot;

defined( 'ABSPATH' ) || exit;

/**
 * Top-level wp-admin product page for WPPilot (V0.2 touch-up).
 *
 * A polished, premium conduit into the SaaS cockpit. Structure:
 * 1. Header (logo + tagline)
 * 2. Connection hero (status, CTAs, "Since connecting" stats)
 * 3. "WPPilot is watching" (emotional center — checklist + last activity)
 * 4. Briefing teaser (compact: one sentence + ⚠ items)
 * 5. Recent activity (headline + one-sentence detail + CTA)
 * 6. Upgrade invitation (bullet list, soft)
 * 7. Advanced accordion (connection details + emergency disconnect)
 *
 * Compliance: proper enqueueing, no inline JS/CSS, all output escaped,
 * all forms use nonces + capability checks (WP.org Rules 3, 5, 15).
 */
class Admin_Page {

	private Connection $connection;
	private Backend_Client $backend_client;
	private Logger $logger;

	/** The hook suffix returned by add_menu_page, used to scope asset enqueue. */
	private string $page_hook = '';

	public function __construct( Connection $connection, Backend_Client $backend_client, Logger $logger ) {
		$this->connection     = $connection;
		$this->backend_client = $backend_client;
		$this->logger         = $logger;
	}

	/**
	 * Register WPPilot as a top-level wp-admin menu item.
	 */
	public function register_menu(): void {
		$this->page_hook = add_menu_page(
			Wppilot_Strings::page_title(),
			Wppilot_Strings::menu_label(),
			'manage_options',
			'wppilot',
			array( $this, 'render_page' ),
			'dashicons-superhero',
			58
		);

		// WordPress points the top-level item at the first submenu entry. This
		// entry, registered before Leads (see the admin_menu priority in
		// wingpilot.php), keeps that the WPPilot page.
		add_submenu_page(
			'wppilot',
			Wppilot_Strings::page_title(),
			__( 'Dashboard', 'wingpilot' ),
			'manage_options',
			'wppilot',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Enqueue admin CSS/JS only on the plugin's own settings page.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( $hook !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style(
			'wppilot-admin',
			WPPILOT_URL . 'admin/css/wppilot-admin.css',
			array(),
			WPPILOT_VERSION
		);

		wp_enqueue_script(
			'wppilot-admin',
			WPPILOT_URL . 'admin/js/wppilot-admin.js',
			array(),
			WPPILOT_VERSION,
			true
		);

		wp_localize_script( 'wppilot-admin', 'wppilotStrings', Wppilot_Strings::all_js() );

		wp_localize_script(
			'wppilot-admin',
			'wppilotAdmin',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wppilot_handoff' ),
			)
		);
	}

	/**
	 * Render the product dashboard: one connection state, one panel.
	 *
	 * The state is derived once, by Connection_State, before anything is
	 * drawn. The page used to pick its layout from the local `connected`
	 * option and let each card ask the backend for itself, so a rejection
	 * discovered half-way down sat beside "Active" and "Setup incomplete"
	 * (wptech.group, 2026-10-08). The backend is asked only when local facts
	 * cannot decide, and only once.
	 */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$summary = null;
		$state   = $this->connection_state( $summary );
		$notice  = $this->take_notice();
		?>
		<div class="wrap wppilot-admin">
			<?php $this->render_brandbar(); ?>
			<?php
			// Where WordPress places other plugins' admin notices. Without it,
			// core inserts them after the first heading in .wrap — inside the
			// "Connect this site" card — and the first screen a new owner sees
			// looked broken (launch rehearsal, 2026-10-07: Elementor's licence
			// and data-collection notices rendered inside our card).
			//
			// On the first run it goes AFTER the card that asks the owner to
			// connect, so that card is the first thing on the screen and other
			// plugins' notices follow it (live, 2026-10-10: the connect box sat
			// below a stack of them). Everywhere else it stays at the top.
			$first_run = Connection_State::NOT_CONNECTED === $state || Connection_State::CONNECTED_UNLINKED === $state;
			if ( ! $first_run ) {
				$this->render_header_end();
			}

			if ( is_array( $notice ) ) {
				$this->render_result( $notice );
			}

			switch ( $state ) {
				case Connection_State::NOT_CONNECTED:
					$this->render_empty_state();
					$this->render_header_end();
					break;
				case Connection_State::NEEDS_RECONNECT:
					$this->render_needs_reconnect();
					$this->render_advanced_section( $this->connection->get_site_id(), $this->connection->get_secret(), false );
					break;
				default:
					$this->render_connected( $state, $summary );
			}
			?>
		</div>
		<?php
	}

	/** The marker core places admin notices after (see render_page()). */
	private function render_header_end(): void {
		?>
		<hr class="wp-header-end">
		<?php
	}

	/**
	 * Derive the page's single connection state.
	 *
	 * @param array{state: string, data: array<string, mixed>|null, stale: bool}|null $summary
	 *        Receives the summary when it was fetched, so the page renders the
	 *        same answer the state was derived from.
	 * @return string A Connection_State constant.
	 */
	private function connection_state( ?array &$summary ): string {
		$connected       = $this->connection->is_connected();
		$has_secret      = '' !== $this->connection->get_secret();
		$needs_reconnect = $this->connection->needs_reconnect();

		$local = Connection_State::local( $connected, $has_secret, $needs_reconnect );
		if ( null !== $local ) {
			return $local;
		}

		$summary        = ( new Site_Summary( $this->backend_client ) )->get();
		$account_linked = is_array( $summary['data'] ) && ! empty( $summary['data']['account_linked'] );
		return Connection_State::derive( $connected, $has_secret, $needs_reconnect, $summary['state'], $account_linked );
	}

	/**
	 * The result of the last connect / reconnect / disconnect / open action.
	 *
	 * Drawn as the page's own banner rather than a core `.notice`, which core
	 * relocates and notice-hiding plugins remove: an owner who clicks
	 * Reconnect must always be told what happened.
	 *
	 * A failure carries its technical cause in a collapsed line beneath the
	 * owner's sentence: there for support, out of the owner's way.
	 *
	 * @param array{type: string, message: string, technical?: string} $notice
	 */
	private function render_result( array $notice ): void {
		$technical = (string) ( $notice['technical'] ?? '' );
		?>
		<div class="wppilot-result wppilot-result--<?php echo esc_attr( $notice['type'] ); ?>" role="<?php echo esc_attr( 'error' === $notice['type'] ? 'alert' : 'status' ); ?>">
			<p><?php echo esc_html( $notice['message'] ); ?></p>
			<?php if ( '' !== $technical ) : ?>
				<details class="wppilot-result-technical">
					<summary><?php echo esc_html( Wppilot_Strings::technical_detail_label() ); ?></summary>
					<code><?php echo esc_html( $technical ); ?></code>
				</details>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The pairing is refused, or delivery stopped after repeated refusals.
	 * The one state that needs the owner, so the one that offers the action.
	 */
	private function render_needs_reconnect(): void {
		?>
		<div class="wppilot-card wppilot-hero wppilot-needs-reconnect">
			<span class="wppilot-pill wppilot-pill--alert">
				<?php echo esc_html( Wppilot_Strings::status_needs_reconnect() ); ?>
			</span>
			<h2 class="wppilot-hero-title"><?php echo esc_html( get_bloginfo( 'name' ) ); ?></h2>
			<p class="wppilot-hero-url"><?php echo esc_url( get_site_url() ); ?></p>
			<p class="wppilot-hero-pending">
				<?php echo esc_html( Wppilot_Strings::needs_reconnect_body() ); ?>
			</p>
			<div class="wppilot-hero-actions">
				<?php $this->render_reconnect_form( 'button button-primary button-hero wppilot-cta' ); ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Header: logo + tagline.
	 */
	private function render_brandbar(): void {
		?>
		<div class="wppilot-brandbar">
			<span class="wppilot-wordmark">
				<span class="dashicons dashicons-superhero" aria-hidden="true"></span>
				<?php echo esc_html( Wppilot_Strings::heading() ); ?>
			</span>
			<p class="wppilot-tagline">
				<?php esc_html_e( 'Your site, understood. WPPilot watches, explains, and helps improve your WordPress site from the cockpit.', 'wingpilot' ); ?>
			</p>
		</div>
		<?php
	}

	/**
	 * The dashboard of a paired site: connected, connected but not linked to
	 * an account, or paired but momentarily unreachable.
	 *
	 * @param string $state   A Connection_State constant.
	 * @param array{state: string, data: array<string, mixed>|null, stale: bool} $summary
	 */
	private function render_connected( string $state, array $summary ): void {
		$site_name = get_bloginfo( 'name' );
		$site_url  = get_site_url();
		$data      = is_array( $summary['data'] ) ? $summary['data'] : array();

		// Last activity timestamp, from the summary's authoritative maximum
		// rather than from whatever happened to be first in a display page.
		$last_activity = Site_Summary::ago( $data['last_activity_at'] ?? null ) ?? '';

		// Site host for display.
		$site_host = wp_parse_url( $site_url, PHP_URL_HOST );
		if ( empty( $site_host ) ) {
			$site_host = $site_url;
		}

		$this->render_connection_card( $site_name, $site_url, $last_activity, $state );
		if ( Connection_State::CONNECTED_UNLINKED === $state ) {
			// "Finish connecting" leads the first run; see render_page().
			$this->render_header_end();
		}
		$this->render_activity_status_card( $summary );

		// Unreachable: everything below would be more requests to a backend
		// that just did not answer, each ending in an empty card.
		if ( Connection_State::UNREACHABLE !== $state ) {
			// "Active" is claimed only when the backend says monitoring runs.
			if ( ! empty( $data['monitoring'] ) ) {
				$this->render_watching_card( $site_host, $last_activity );
			}
			$this->render_briefing_section( $this->backend_client->get_briefing_summary() );
			$this->render_activity_section( $this->backend_client->get_recent_activity( 5 ) );
			$this->render_upgrade_section();
		}

		$this->render_advanced_section( $this->connection->get_site_id(), $this->connection->get_secret(), true );
	}

	/**
	 * Connection hero card.
	 *
	 * Both destinations go through the same single-use handoff, as forms
	 * posting to admin-post.php: the server mints the handoff and redirects,
	 * so they work with JavaScript or pop-ups blocked. They used to be links
	 * to the bare app URL whose only route to the handoff was JavaScript, so
	 * "Finish connecting" without it landed on the app with nothing linked.
	 *
	 * @param string $state A Connection_State constant (connected,
	 *                      connected_unlinked or unreachable).
	 */
	private function render_connection_card( string $site_name, string $site_url, string $last_activity, string $state ): void {
		if ( Connection_State::CONNECTED === $state ) {
			$pill = array( 'wppilot-pill--connected', Wppilot_Strings::status_connected() );
		} elseif ( Connection_State::CONNECTED_UNLINKED === $state ) {
			$pill = array( 'wppilot-pill--pending', Wppilot_Strings::status_setup_incomplete() );
		} else {
			$pill = array( 'wppilot-pill--muted', Wppilot_Strings::status_unavailable() );
		}

		$primary = Connection_State::CONNECTED_UNLINKED === $state
			? __( 'Finish connecting to WPPilot', 'wingpilot' )
			: __( 'Open WPPilot Cockpit', 'wingpilot' );
		?>
		<div class="wppilot-card wppilot-hero">
			<div class="wppilot-hero-head">
				<div>
					<span class="wppilot-pill <?php echo esc_attr( $pill[0] ); ?>">
						<span class="wppilot-pulse-dot" aria-hidden="true"></span>
						<?php echo esc_html( $pill[1] ); ?>
					</span>
					<h2 class="wppilot-hero-title"><?php echo esc_html( $site_name ); ?></h2>
					<p class="wppilot-hero-url"><?php echo esc_url( $site_url ); ?></p>
					<?php if ( ! empty( $last_activity ) ) : ?>
						<p class="wppilot-hero-heartbeat">
							<?php
							printf(
								/* translators: %s: relative time, e.g. "3 minutes ago". */
								esc_html__( 'Last heartbeat: %s', 'wingpilot' ),
								esc_html( $last_activity )
							);
							?>
						</p>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( Connection_State::CONNECTED_UNLINKED === $state ) : ?>
				<p class="wppilot-hero-pending">
					<?php echo esc_html( Wppilot_Strings::account_link_required() ); ?>
				</p>
			<?php endif; ?>
			<div class="wppilot-hero-actions">
				<?php
				$this->render_open_form( '/app', $primary, 'button button-primary button-hero wppilot-cta' );
				if ( Connection_State::UNREACHABLE !== $state ) {
					$this->render_open_form( '/briefing', __( 'View Site Briefing', 'wingpilot' ), 'button button-hero' );
				}
				?>
			</div>
			<p class="wppilot-hero-subtext">
				<?php esc_html_e( 'Opening WPPilot signs you in securely from here. Most analysis, actions and previews happen inside your WPPilot cockpit.', 'wingpilot' ); ?>
			</p>

			<span class="wppilot-handoff-error wppilot-hidden" role="alert"><span></span></span>
		</div>
		<?php
	}

	/**
	 * A control that opens WPPilot through the single-use handoff.
	 *
	 * A real form: with JavaScript the click is intercepted and the handoff
	 * runs over AJAX (wppilot-admin.js); without it, the form posts to
	 * admin_post_wppilot_open, which mints the handoff and redirects there.
	 *
	 * @param string $dest  Where in WPPilot to land; allowlisted server-side.
	 * @param string $label Button text.
	 * @param string $class CSS classes for the button.
	 */
	private function render_open_form( string $dest, string $label, string $class ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" target="_blank" class="wppilot-open-form">
			<?php wp_nonce_field( 'wppilot_open', 'wppilot_nonce', true, true ); ?>
			<input type="hidden" name="action" value="wppilot_open" />
			<input type="hidden" name="dest" value="<?php echo esc_attr( $dest ); ?>" />
			<button type="submit" class="<?php echo esc_attr( $class ); ?> wppilot-open-btn" data-wppilot-dest="<?php echo esc_attr( $dest ); ?>">
				<?php echo esc_html( $label ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * A human sentence from a business-inference value, or ''.
	 *
	 * Handles three shapes: ordinary prose; a JSON object whose `text` field
	 * holds the prose (what a failed upstream parse used to store); and
	 * anything else, which is not shown. Presentation never invents content —
	 * it either finds the sentence or renders nothing.
	 *
	 * @param mixed $raw The stored value.
	 */
	private static function readable_inference( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$value = trim( $raw );
		if ( '' === $value ) {
			return '';
		}

		// Machine serialization, possibly inside a markdown fence.
		if ( str_starts_with( $value, '```' ) || str_starts_with( $value, '{' ) || str_starts_with( $value, '[' ) ) {
			$start = strpos( $value, '{' );
			if ( false !== $start ) {
				$decoded = json_decode( substr( $value, $start ), true );
				if ( is_array( $decoded ) && isset( $decoded['text'] ) && is_string( $decoded['text'] ) ) {
					$value = trim( $decoded['text'] );
				} else {
					return '';
				}
			} else {
				return '';
			}
		}

		if ( '' === $value || str_starts_with( $value, '{' ) || str_starts_with( $value, '[' ) ) {
			return '';
		}

		$first_dot = strpos( $value, '.' );
		return false !== $first_dot ? substr( $value, 0, $first_dot + 1 ) : $value;
	}

	/**
	 * The reconnect action.
	 *
	 * A plain form posting to the same `admin_post_wppilot_connect` handler the
	 * first connection uses, so it works without JavaScript and shares one
	 * pairing path. Shown prominently only when the connection is actually
	 * broken; a healthy screen carries it quietly under connection details,
	 * where somebody looking for it will look.
	 *
	 * @param string $class CSS classes for the submit control.
	 */
	private function render_reconnect_form( string $class ): void {
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wppilot-reconnect-form">
			<?php wp_nonce_field( 'wppilot_connect', 'wppilot_nonce' ); ?>
			<input type="hidden" name="action" value="wppilot_connect" />
			<input type="hidden" name="wppilot_reconnect" value="1" />
			<button type="submit" class="<?php echo esc_attr( $class ); ?>">
				<?php esc_html_e( 'Reconnect WPPilot', 'wingpilot' ); ?>
			</button>
		</form>
		<?php
	}

	/**
	 * WPPilot Activity — a small, entirely factual status area.
	 *
	 * Everything rendered here is a counted row with a timestamp. Where a figure
	 * is unknown it is omitted; it is never shown as zero, because "we could not
	 * reach WPPilot" and "nothing has happened" are different things and an
	 * owner deserves to be able to tell them apart.
	 *
	 * @param array{state: string, data: array<string, mixed>|null, stale: bool} $summary
	 */
	private function render_activity_status_card( array $summary ): void {
		$data  = is_array( $summary['data'] ) ? $summary['data'] : array();
		$state = $summary['state'];

		if ( 'unavailable' === $state ) {
			?>
			<div class="wppilot-card wppilot-activity-status">
				<div class="wppilot-activity-head">
					<h2><?php esc_html_e( 'WPPilot Activity', 'wingpilot' ); ?></h2>
					<span class="wppilot-pill wppilot-pill--muted">
						<?php echo esc_html( Wppilot_Strings::status_unavailable() ); ?>
					</span>
				</div>
				<p class="wppilot-activity-empty">
					<?php esc_html_e( 'We could not reach WPPilot just now, so there is nothing current to show. Your site and its connection are unaffected.', 'wingpilot' ); ?>
				</p>
			</div>
			<?php
			return;
		}

		$monitoring = ! empty( $data['monitoring'] );
		$last_scan  = Site_Summary::ago( $data['last_security_scan_at'] ?? null );
		$applied    = isset( $data['changes_applied'] ) ? (int) $data['changes_applied'] : null;
		$findings   = isset( $data['security_findings'] ) ? (int) $data['security_findings'] : null;
		$events     = Site_Summary::readable_events( is_array( $data['recent'] ?? null ) ? $data['recent'] : array() );
		?>
		<div class="wppilot-card wppilot-activity-status">
			<div class="wppilot-activity-head">
				<h2><?php esc_html_e( 'WPPilot Activity', 'wingpilot' ); ?></h2>
				<?php if ( $monitoring ) : ?>
					<span class="wppilot-pill wppilot-pill--connected">
						<span class="wppilot-pulse-dot" aria-hidden="true"></span>
						<?php esc_html_e( 'Monitoring active', 'wingpilot' ); ?>
					</span>
				<?php else : ?>
					<span class="wppilot-pill wppilot-pill--muted">
						<?php esc_html_e( 'Monitoring paused', 'wingpilot' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<?php if ( $summary['stale'] ) : ?>
				<p class="wppilot-activity-stale">
					<?php esc_html_e( 'WPPilot is temporarily unreachable — showing the last status we received.', 'wingpilot' ); ?>
				</p>
			<?php endif; ?>

			<p class="wppilot-activity-line">
				<?php
				if ( null !== $last_scan ) {
					printf(
						/* translators: %s: relative time, e.g. "12 minutes ago". */
						esc_html__( 'Last security check %s.', 'wingpilot' ),
						esc_html( $last_scan )
					);
				} else {
					esc_html_e( 'No security check has completed yet.', 'wingpilot' );
				}
				?>
			</p>

			<?php if ( ( null !== $applied && $applied > 0 ) || ( null !== $findings && $findings > 0 ) ) : ?>
				<div class="wppilot-activity-facts">
					<?php if ( null !== $applied && $applied > 0 ) : ?>
						<span class="wppilot-stat">
							<span class="wppilot-stat-num"><?php echo esc_html( (string) $applied ); ?></span>
							<?php
							echo esc_html(
								_n( 'change applied', 'changes applied', $applied, 'wingpilot' )
							);
							?>
						</span>
					<?php endif; ?>
					<?php if ( null !== $findings && $findings > 0 ) : ?>
						<span class="wppilot-stat">
							<span class="wppilot-stat-num"><?php echo esc_html( (string) $findings ); ?></span>
							<?php
							echo esc_html(
								_n( 'security finding', 'security findings', $findings, 'wingpilot' )
							);
							?>
						</span>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $events ) ) : ?>
				<ul class="wppilot-activity-list">
					<?php foreach ( $events as $event ) : ?>
						<li class="wppilot-activity-item wppilot-activity-item--<?php echo esc_attr( $event['icon'] ); ?>">
							<span class="wppilot-activity-text"><?php echo esc_html( $event['text'] ); ?></span>
							<span class="wppilot-activity-when"><?php echo esc_html( $event['when'] ); ?></span>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>

			<p class="wppilot-activity-more">
				<a href="<?php echo esc_url( WPPILOT_APP_URL . '/app' ); ?>"
				   class="wppilot-open-btn"
				   data-wppilot-dest="/app"
				   target="_blank"
				   rel="noopener noreferrer">
					<?php esc_html_e( 'View full activity in WPPilot →', 'wingpilot' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * "WPPilot is watching" — emotional center with host and last activity.
	 */
	private function render_watching_card( string $site_host, string $last_activity ): void {
		$items = array(
			__( 'Security events', 'wingpilot' ),
			__( 'Plugin and theme changes', 'wingpilot' ),
			__( 'Login activity', 'wingpilot' ),
			__( 'Site health signals', 'wingpilot' ),
			__( 'Briefing updates', 'wingpilot' ),
		);
		?>
		<div class="wppilot-card wppilot-watching">
			<div class="wppilot-watching-header">
				<div>
					<h2><?php esc_html_e( 'WPPilot is watching', 'wingpilot' ); ?></h2>
					<p class="wppilot-watching-host">
						<?php
						printf(
							/* translators: %s: site hostname. */
							esc_html__( 'Watching %s', 'wingpilot' ),
							esc_html( $site_host )
						);
						?>
					</p>
				</div>
				<span class="wppilot-pill wppilot-pill--active">
					<span class="wppilot-pulse-dot" aria-hidden="true"></span>
					<?php esc_html_e( 'Active', 'wingpilot' ); ?>
				</span>
			</div>
			<ul class="wppilot-watching-list">
				<?php foreach ( $items as $item ) : ?>
					<li class="wppilot-watching-item">
						<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
						<?php echo esc_html( $item ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $last_activity ) ) : ?>
				<p class="wppilot-watching-footer">
					<?php
					printf(
						/* translators: %s: relative time, e.g. "27 seconds ago". */
						esc_html__( 'Last activity: %s', 'wingpilot' ),
						esc_html( $last_activity )
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Briefing teaser: compact one-sentence observation + ⚠ attention items.
	 *
	 * @param array{status: string, briefing: array<string, mixed>|null}|null $briefing
	 */
	private function render_briefing_section( $briefing ): void {
		$data   = is_array( $briefing ) ? ( $briefing['briefing'] ?? null ) : null;
		$status = is_array( $briefing ) ? ( $briefing['status'] ?? 'none' ) : 'none';
		?>
		<div class="wppilot-card wppilot-briefing">
			<div class="wppilot-card-head">
				<h2><?php esc_html_e( 'Latest Site Briefing', 'wingpilot' ); ?></h2>
				<?php if ( is_array( $data ) ) : ?>
					<a href="<?php echo esc_url( WPPILOT_APP_URL . '/briefing' ); ?>"
					   class="wppilot-link wppilot-open-btn"
					   data-wppilot-dest="/briefing"
					   target="_blank"
					   rel="noopener noreferrer">
						<?php esc_html_e( 'Open full Briefing', 'wingpilot' ); ?> &rarr;
					</a>
				<?php endif; ?>
			</div>

			<?php if ( is_array( $data ) ) : ?>
				<?php
				$inference = '';
				if ( isset( $data['businessInference'] ) && is_array( $data['businessInference'] ) ) {
					$raw = $data['businessInference']['text'] ?? '';
					// Older Briefings can carry a raw model response here, from
					// a time when a failed parse promoted machine output to
					// prose. That upstream boundary is fixed, but rows written
					// before it exist — and showing `{"text":"WP Tech Group…` to
					// an owner is worse than showing nothing. Recover the real
					// sentence where we can, otherwise say nothing at all.
					$inference = self::readable_inference( $raw );
				}

				$attention = array();
				if ( isset( $data['whatsAttention'] ) && is_array( $data['whatsAttention'] ) ) {
					$attention_raw = array_slice( $data['whatsAttention'], 0, 2 );
					foreach ( $attention_raw as $item ) {
						if ( is_array( $item ) && ! empty( $item['title'] ) ) {
							$attention[] = sanitize_text_field( $item['title'] );
						}
					}
				}
				?>
				<?php if ( ! empty( $inference ) ) : ?>
					<p class="wppilot-briefing-observation"><?php echo esc_html( $inference ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $attention ) ) : ?>
					<div class="wppilot-briefing-attention">
						<span class="wppilot-briefing-label"><?php esc_html_e( 'Needs attention', 'wingpilot' ); ?></span>
						<ul class="wppilot-briefing-items">
							<?php foreach ( $attention as $att_item ) : ?>
								<li>
									<span class="wppilot-attention-icon" aria-hidden="true">&#9888;</span>
									<?php echo esc_html( $att_item ); ?>
								</li>
							<?php endforeach; ?>
						</ul>
					</div>
				<?php endif; ?>
			<?php else : ?>
				<p class="wppilot-empty">
					<?php esc_html_e( 'Your first Briefing is being prepared. Open WPPilot to view it when ready.', 'wingpilot' ); ?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Recent activity — headline + one-sentence detail + Discuss CTA.
	 *
	 * @param array<int, array<string, mixed>> $events Newest-first activity events.
	 */
	private function render_activity_section( array $events ): void {
		?>
		<div class="wppilot-card wppilot-activity">
			<div class="wppilot-card-head">
				<h2><?php echo esc_html( Wppilot_Strings::activity_heading() ); ?></h2>
			</div>

			<?php if ( ! empty( $events ) ) : ?>
				<ul class="wppilot-activity-list">
					<?php foreach ( $events as $event ) : ?>
						<?php
						if ( ! is_array( $event ) ) {
							continue;
						}
						$title      = $this->humanize_activity_title( $event['title'] ?? '', $event['source'] ?? '' );
						$detail     = $this->humanize_activity_detail( $event );
						$created_at = $event['created_at'] ?? '';
						?>
						<li class="wppilot-activity-item">
							<div class="wppilot-activity-main">
								<span class="wppilot-activity-title"><?php echo esc_html( $title ); ?></span>
								<?php if ( ! empty( $created_at ) ) : ?>
									<span class="wppilot-activity-time"><?php echo esc_html( $this->relative_time( $created_at ) ); ?></span>
								<?php endif; ?>
							</div>
							<?php if ( ! empty( $detail ) ) : ?>
								<p class="wppilot-activity-detail"><?php echo esc_html( $detail ); ?></p>
							<?php endif; ?>
							<a href="<?php echo esc_url( WPPILOT_APP_URL . '/app' ); ?>"
							   class="wppilot-activity-cta wppilot-open-btn"
							   data-wppilot-dest="/app"
							   target="_blank"
							   rel="noopener noreferrer">
								<?php esc_html_e( 'Discuss with WPPilot', 'wingpilot' ); ?> &rarr;
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p class="wppilot-empty"><?php echo esc_html( Wppilot_Strings::activity_empty() ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Upgrade invitation — bullet list, soft wording.
	 */
	private function render_upgrade_section(): void {
		?>
		<div class="wppilot-card wppilot-upgrade">
			<h2><?php esc_html_e( 'Unlock more of WPPilot', 'wingpilot' ); ?></h2>
			<ul class="wppilot-upgrade-list">
				<li><?php esc_html_e( 'Ask for changes whenever you need them', 'wingpilot' ); ?></li>
				<li><?php esc_html_e( 'Daily site monitoring', 'wingpilot' ); ?></li>
				<li><?php esc_html_e( 'Pro: improvements WPPilot finds and prepares for you', 'wingpilot' ); ?></li>
				<li><?php esc_html_e( 'Pro: WooCommerce store insights', 'wingpilot' ); ?></li>
			</ul>
			<a href="https://www.getwppilot.com/pricing"
			   class="wppilot-link"
			   target="_blank"
			   rel="noopener noreferrer">
				<?php esc_html_e( 'Explore plans', 'wingpilot' ); ?> &rarr;
			</a>
		</div>
		<?php
	}

	/**
	 * Advanced accordion: connection details + emergency disconnect.
	 *
	 * @param bool $with_reconnect Offer the quiet reconnect block; false when
	 *                             the page's main panel already offers it.
	 */
	private function render_advanced_section( string $site_id, string $site_secret, bool $with_reconnect ): void {
		?>
		<details class="wppilot-card wppilot-advanced">
			<summary class="wppilot-advanced-summary">
				<?php esc_html_e( 'Advanced', 'wingpilot' ); ?>
			</summary>
			<div class="wppilot-advanced-body">
				<div class="wppilot-advanced-block">
					<h3><?php echo esc_html( Wppilot_Strings::connection_details_heading() ); ?></h3>
					<p class="description">
						<?php echo esc_html( Wppilot_Strings::manual_connect_hint() ); ?>
					</p>
					<table class="form-table wppilot-details-table">
						<tr>
							<th scope="row"><?php echo esc_html( Wppilot_Strings::site_id_label() ); ?></th>
							<td><code><?php echo esc_html( $site_id ); ?></code></td>
						</tr>
						<?php if ( ! empty( $site_secret ) ) : ?>
						<tr>
							<th scope="row"><?php echo esc_html( Wppilot_Strings::site_secret_label() ); ?></th>
							<td>
								<code id="wppilot-site-secret"><?php echo esc_html( $site_secret ); ?></code>
								<button type="button" class="button button-small wppilot-copy-btn" data-target="wppilot-site-secret">
									<?php echo esc_html( Wppilot_Strings::copy_button() ); ?>
								</button>
								<p class="description">
									<?php echo esc_html( Wppilot_Strings::site_secret_hint() ); ?>
								</p>
							</td>
						</tr>
						<?php endif; ?>
					</table>
				</div>

				<?php if ( $with_reconnect ) : ?>
				<div class="wppilot-advanced-block">
					<h3><?php esc_html_e( 'Reconnect', 'wingpilot' ); ?></h3>
					<p class="description">
						<?php esc_html_e( 'Re-establish this site\'s pairing with WPPilot. Your history and settings are kept. Use this if WPPilot stops recognising the site.', 'wingpilot' ); ?>
					</p>
					<?php $this->render_reconnect_form( 'button' ); ?>
				</div>
				<?php endif; ?>

				<div class="wppilot-advanced-block wppilot-advanced-disconnect">
					<h3><?php esc_html_e( 'Emergency Disconnect', 'wingpilot' ); ?></h3>
					<p class="description">
						<?php esc_html_e( 'Disconnect this site from WPPilot and revoke active tokens.', 'wingpilot' ); ?>
					</p>
					<form method="post"
						  class="wppilot-disconnect-form"
						  action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wppilot_disconnect">
						<?php wp_nonce_field( 'wppilot_disconnect', 'wppilot_nonce' ); ?>
						<button type="submit" class="button-link wppilot-disconnect-btn">
							<?php esc_html_e( 'Disconnect site', 'wingpilot' ); ?>
						</button>
					</form>
				</div>
			</div>
		</details>
		<?php
	}

	/**
	 * Fresh-install empty state.
	 */
	private function render_empty_state(): void {
		?>
		<div class="wppilot-card wppilot-onboard">
			<h2 class="wppilot-onboard-title"><?php esc_html_e( 'Connect this site to WPPilot', 'wingpilot' ); ?></h2>
			<p class="wppilot-onboard-body">
				<?php esc_html_e( 'Connect this WordPress site to WPPilot for site understanding, security monitoring, and AI-powered briefings.', 'wingpilot' ); ?>
			</p>
			<form method="post"
				  class="wppilot-connect-form"
				  action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wppilot_connect">
				<?php wp_nonce_field( 'wppilot_connect', 'wppilot_nonce' ); ?>
				<button type="submit" class="button button-primary button-hero wppilot-cta">
					<?php echo esc_html( Wppilot_Strings::connect_button() ); ?>
				</button>
			</form>
			<span class="wppilot-handoff-error wppilot-hidden" role="alert"><span></span></span>
		</div>
		<?php
	}

	/**
	 * Humanize activity event titles — same logic as the SaaS cockpit.
	 */
	private function humanize_activity_title( string $title, string $source ): string {
		if ( 'watchtower' === $source ) {
			if ( preg_match( '/scan complete.*no issues/i', $title ) ) {
				if ( preg_match( '/(\d+)\s+files?\s+verified/i', $title, $vm ) ) {
					/* translators: %s: number of files verified */
					return sprintf( __( '%s files verified — your site is clean', 'wingpilot' ), $vm[1] );
				}
				return __( 'Security scan completed — all clear', 'wingpilot' );
			}
			if ( preg_match( '/scan complete/i', $title ) ) {
				if ( preg_match( '/(\d+)\s+files?\s+verified/i', $title, $vm ) ) {
					/* translators: %s: number of files verified */
					return sprintf( __( '%s files verified — scan completed', 'wingpilot' ), $vm[1] );
				}
				return __( 'Security scan completed', 'wingpilot' );
			}
			if ( preg_match( '/scan started/i', $title ) ) {
				return __( 'Security scan started', 'wingpilot' );
			}
			if ( preg_match( '/scan failed/i', $title ) ) {
				return __( 'Security scan encountered an issue', 'wingpilot' );
			}
			if ( preg_match( '/malicious iframe/i', $title ) ) {
				return __( 'Malicious iFrame injection found', 'wingpilot' );
			}
			if ( preg_match( '/web shell/i', $title ) ) {
				return __( 'Web shell detected', 'wingpilot' );
			}
			if ( preg_match( '/backdoor/i', $title ) ) {
				return __( 'Backdoor detected', 'wingpilot' );
			}
			if ( preg_match( '/obfuscated/i', $title ) ) {
				return __( 'Obfuscated code detected', 'wingpilot' );
			}
			if ( preg_match( '/remote code|command exec/i', $title ) ) {
				return __( 'Remote code execution attempt detected', 'wingpilot' );
			}
			if ( preg_match( '/known malware/i', $title ) ) {
				return __( 'Known malware detected', 'wingpilot' );
			}
			if ( preg_match( '/malicious.*htaccess/i', $title ) ) {
				return __( 'Malicious .htaccess rule detected', 'wingpilot' );
			}
			if ( preg_match( '/^Vulnerability in (.+?):/i', $title, $m ) ) {
				/* translators: %s: plugin name */
				return sprintf( __( 'Vulnerability found in %s', 'wingpilot' ), $m[1] );
			}
			if ( preg_match( '/file deleted/i', $title ) ) {
				return __( 'Unexpected file deletion detected', 'wingpilot' );
			}
		}

		// Labels that say WPPilot did something are only for WPPilot's own
		// events (source "sitepilot"). The same title shapes also describe the
		// site's own activity — any .zip an owner uploads, any file another
		// plugin changes — and naming those as WPPilot's work is false.
		if ( 'sitepilot' === $source ) {
			$own = array(
				'/meta\s*description/i'                 => __( 'Applied meta description update', 'wingpilot' ),
				'/seo\s*rewrite/i'                      => __( 'Previewed SEO rewrite', 'wingpilot' ),
				'/initial.*review|connected.*look/i'    => __( 'Initial site review completed', 'wingpilot' ),
			);
			foreach ( $own as $pattern => $replacement ) {
				if ( preg_match( $pattern, $title ) ) {
					return $replacement;
				}
			}
		}

		// Neutral descriptions, true of an event whoever caused it.
		$rules = array(
			'/^unknown\s+plugin$/i'                 => __( 'New plugin detected', 'wingpilot' ),
			'/^Plugin installed:/i'                  => __( 'New plugin detected', 'wingpilot' ),
			'/login[_\s]attempt/i'                  => __( 'Failed login attempt detected', 'wingpilot' ),
			'/wp-content\/.*$/i'                    => __( 'File system change detected', 'wingpilot' ),
			'/\/wp-json\//i'                        => __( 'API request processed', 'wingpilot' ),
		);

		foreach ( $rules as $pattern => $replacement ) {
			if ( preg_match( $pattern, $title ) ) {
				return $replacement;
			}
		}

		if ( preg_match( '/\/|\\\\|\.php|\.zip|\.js/', $title ) ) {
			return 'sitepilot' === $source
				? __( 'System update processed', 'wingpilot' )
				: __( 'File change detected', 'wingpilot' );
		}

		return $title;
	}

	/**
	 * Generate a one-sentence detail for an activity event.
	 *
	 * @param array<string, mixed> $event
	 */
	private function humanize_activity_detail( array $event ): string {
		$title  = $event['title'] ?? '';
		$source = $event['source'] ?? '';

		if ( 'watchtower' === $source ) {
			if ( preg_match( '/^Vulnerability in (.+?): .+ \[(.+?)\]/i', $title, $m ) ) {
				/* translators: %s: plugin name */
				return sprintf( __( '%s contains a known vulnerability.', 'wingpilot' ), $m[1] );
			}
			if ( preg_match( '/scan complete.*no issues/i', $title ) ) {
				return __( 'No threats or vulnerabilities were found.', 'wingpilot' );
			}
			if ( preg_match( '/scan complete/i', $title ) ) {
				return __( 'Scan finished with findings to review.', 'wingpilot' );
			}
			if ( preg_match( '/malicious|shell|backdoor|obfuscated|remote code|known malware/i', $title ) ) {
				return __( 'Watchtower flagged this for review.', 'wingpilot' );
			}
		}

		if ( preg_match( '/^Plugin installed:/i', $title ) ) {
			return __( 'A new plugin was installed on your site.', 'wingpilot' );
		}

		return '';
	}

	/**
	 * Format ISO timestamp as relative time.
	 */
	private function relative_time( string $iso ): string {
		$ts = strtotime( $iso );
		if ( false === $ts ) {
			return '';
		}
		/* translators: %s: human-readable time difference, e.g. "3 minutes". */
		return sprintf( __( '%s ago', 'wingpilot' ), human_time_diff( $ts, time() ) );
	}


	/**
	 * Handle the "Connect to WPPilot" and "Reconnect WPPilot" form submissions.
	 *
	 * Always ends on the WPPilot page with a result the owner can read. On
	 * wptech.group (2026-10-08) a Reconnect click cleared the pairing and came
	 * back with no word of what had happened, so it looked as if nothing had,
	 * and a second click was needed. The result now travels in the redirect
	 * itself (see report()), so it cannot be lost on the way.
	 */
	public function handle_connect(): void {
		check_admin_referer( 'wppilot_connect', 'wppilot_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( Wppilot_Strings::error_no_permission() ) );
		}

		// Recovery, in one click. When WPPilot no longer recognises this site,
		// the stored pairing is the problem, and `ensure_connected()` would
		// short-circuit on a `connected` flag that is no longer true. Clearing
		// it first sends the same first-connect path — secret, handshake,
		// callback token — through again, in this same request, rather than
		// inventing a second way to pair.
		//
		// The backend keys a site on its URL, so reconnecting rejoins the
		// existing site and keeps its history; it does not create a new one.
		$reconnect = isset( $_POST['wppilot_reconnect'] );
		if ( $reconnect ) {
			$this->connection->clear();
			Site_Summary::forget();
			$this->clear_dashboard_cache();
		}

		$this->backend_client->limit_total_time( self::ACTION_BUDGET );
		$result = $this->ensure_connected();
		if ( is_wp_error( $result ) ) {
			$this->logger->warning(
				$reconnect ? 'Reconnect did not complete' : 'Connect did not complete',
				array( 'error' => $result->get_error_message() )
			);
			$this->report( $reconnect ? 'reconnect_failed' : 'connect_failed', $result->get_error_message(), Connect_Failure::technical_of( $result ) );
			return;
		}

		if ( $reconnect ) {
			$this->logger->info( 'Site reconnected to WPPilot', array( 'site_id' => $this->connection->get_site_id() ) );
		}
		$this->report( $reconnect ? 'reconnected' : 'connected' );
	}

	/**
	 * Open WPPilot through the single-use handoff, without JavaScript.
	 *
	 * The server-side twin of handle_handoff_ajax(): the open forms post here
	 * when the script is blocked or did not run, and the owner is redirected
	 * to the authorize URL — so "Finish connecting" links the account instead
	 * of landing on the app with nothing linked. A failure comes back to the
	 * WPPilot page with the reason.
	 */
	public function handle_open(): void {
		check_admin_referer( 'wppilot_open', 'wppilot_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( Wppilot_Strings::error_no_permission() ) );
		}

		$url = $this->authorize_url( self::requested_dest() );
		if ( is_wp_error( $url ) ) {
			$this->logger->warning( 'Open WPPilot did not complete', array( 'error' => $url->get_error_message() ) );
			$this->report( 'open_failed', $url->get_error_message(), Connect_Failure::technical_of( $url ) );
			return;
		}

		$this->redirect_to_app( $url );
	}

	/**
	 * One-click authorize handoff (AJAX).
	 */
	public function handle_handoff_ajax(): void {
		check_ajax_referer( 'wppilot_handoff' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => Wppilot_Strings::error_no_permission() ), 403 );
		}

		$url = $this->authorize_url( self::requested_dest() );
		if ( is_wp_error( $url ) ) {
			wp_send_json_error(
				array(
					'message'   => $url->get_error_message(),
					'technical' => Connect_Failure::technical_of( $url ),
				)
			);
		}

		wp_send_json_success( array( 'authorize_url' => $url ) );
	}

	/**
	 * Where in WPPilot this click was meant to land. Allowlisted, so a crafted
	 * request cannot turn our own admin screen into an open redirector, and
	 * relative-only so it can never leave the app. Callers verify the nonce.
	 */
	private static function requested_dest(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- both callers verify a nonce first.
		$requested = isset( $_POST['dest'] ) ? sanitize_text_field( wp_unslash( $_POST['dest'] ) ) : '';
		return in_array( $requested, array( '/app', '/briefing' ), true ) ? $requested : '/app';
	}

	/**
	 * Mint a single-use handoff and build the WPPilot authorize URL for it,
	 * pairing the site first if it is not paired.
	 *
	 * @param string $dest Allowlisted destination inside WPPilot.
	 * @return string|\WP_Error
	 */
	private function authorize_url( string $dest ) {
		$this->backend_client->limit_total_time( self::ACTION_BUDGET );
		$connected = $this->ensure_connected();
		if ( is_wp_error( $connected ) ) {
			return $connected;
		}

		$secret = $this->connection->get_secret();
		if ( empty( $secret ) ) {
			return new \WP_Error( 'wppilot_no_secret', Wppilot_Strings::handoff_error() );
		}

		$handoff = $this->backend_client->create_handoff( $secret, get_current_user_id() );
		if ( is_wp_error( $handoff ) ) {
			return $handoff;
		}

		// No email in this URL. The admin email travels in the body of the
		// handoff mint above (see Backend_Client::create_handoff()), and the app
		// reads it back from the backend only while no account owns the site.
		// A URL is kept in browser history, server logs and Referer headers.
		return WPPILOT_APP_URL . '/authorize?site=' . rawurlencode( get_site_url() )
			. '&handoff=' . rawurlencode( $handoff['handoff_token'] )
			. '&dest=' . rawurlencode( $dest );
	}

	/**
	 * Ensure this site is connected to the backend.
	 *
	 * @return true|\WP_Error
	 */
	private function ensure_connected() {
		/*
		 * Our own memory of being connected is not evidence that we are.
		 *
		 * This used to be the whole test, and a backend that had forgotten this
		 * site could not be told to look again: the option said `1`, so the
		 * handshake below was skipped for ever while every authenticated call
		 * 401'd. The owner had no route back — recovering this state needed a
		 * database edit. `needs_reconnect()` carries the backend's own verdict
		 * (a refused pairing, or deliveries refused until sending stopped), and
		 * it overrules the local belief in exactly one direction: it can send
		 * us back to the handshake, never the reverse.
		 */
		if (
			$this->connection->is_connected()
			&& ! $this->connection->needs_reconnect()
			&& ! empty( $this->connection->get_secret() )
		) {
			return true;
		}

		$secret        = $this->connection->generate_secret();
		$connect_nonce = wp_generate_password( 32, false );
		set_transient( 'wppilot_connect_window', $connect_nonce, 60 );

		$result = $this->backend_client->connect( $secret, $connect_nonce );

		if ( is_wp_error( $result ) ) {
			delete_transient( 'wppilot_connect_window' );
			return $result;
		}

		$this->connection->set_site_id( $result['site_id'] );
		$this->connection->set_callback_token_hash( hash( 'sha256', $result['callback_token'] ) );
		$this->connection->set_connected_user_id( get_current_user_id() );
		delete_transient( 'wppilot_connect_window' );

		// A fresh pairing ends every earlier verdict, so activity delivery
		// resumes. Withdrawn before the token exchange below, which records a
		// new verdict of its own if the backend refuses even this pairing.
		$this->connection->set_pairing_rejected( false );
		$this->connection->reset_delivery();

		$token_result = $this->backend_client->get_token( $secret );
		if ( ! is_wp_error( $token_result ) ) {
			$this->connection->set_jwt( $token_result['token'], $token_result['expires_in'] );
		}

		$this->connection->set_connected( true );
		$this->logger->info( 'Site connected to WPPilot', array( 'site_id' => $result['site_id'] ) );
		return true;
	}

	/**
	 * Handle the "Emergency Disconnect" form submission.
	 */
	public function handle_disconnect(): void {
		check_admin_referer( 'wppilot_disconnect', 'wppilot_nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html( Wppilot_Strings::error_no_permission() ) );
		}

		$disconnect_result = $this->backend_client->disconnect();
		if ( is_wp_error( $disconnect_result ) ) {
			$this->logger->warning( 'Backend disconnect call failed — clearing local state anyway', array( 'error' => $disconnect_result->get_error_message() ) );
		}

		$this->connection->clear();
		$this->clear_dashboard_cache();
		$this->logger->info( 'Site disconnected from WPPilot' );
		$this->report( 'disconnected' );
	}

	/**
	 * Seconds an owner's click (Connect, Reconnect, Open) may keep the page
	 * waiting in total, across connect, token exchange and handoff.
	 */
	private const ACTION_BUDGET = 25;

	/** Query argument that carries an action's result code to the page. */
	public const RESULT_ARG = 'wppilot_result';

	/** Transient holding the detail (a failure reason) for that result. */
	private const RESULT_TRANSIENT = 'wppilot_admin_notice';

	/**
	 * Add the result argument to the ones WordPress strips from the address
	 * bar after load, so a refresh does not repeat the banner.
	 *
	 * @param string[] $args Removable query arguments.
	 * @return string[]
	 */
	public static function removable_query_args( array $args ): array {
		$args[] = self::RESULT_ARG;
		return $args;
	}

	/**
	 * The banner for a result code, or null for an unknown one.
	 *
	 * The code is what the redirect carries, so the outcome is shown even if
	 * the detail transient is gone (object-cache eviction, a second tab); only
	 * the reason is then missing, never the result.
	 *
	 * @param string $code      A result code from report().
	 * @param string $detail    The owner-facing failure reason, possibly ''.
	 * @param string $technical A short technical line for support, possibly ''.
	 * @return array{type: string, message: string, technical: string}|null
	 */
	public static function result_notice( string $code, string $detail, string $technical = '' ): ?array {
		$notice = self::result_message( $code, $detail );
		if ( null === $notice ) {
			return null;
		}
		$notice['technical'] = 'error' === $notice['type'] ? $technical : '';
		return $notice;
	}

	/**
	 * The banner type and owner-facing sentence for a result code.
	 *
	 * @param string $code   A result code from report().
	 * @param string $detail The owner-facing failure reason, possibly ''.
	 * @return array{type: string, message: string}|null
	 */
	private static function result_message( string $code, string $detail ): ?array {
		$reason = '' !== $detail ? $detail : Wppilot_Strings::no_reason_given();
		switch ( $code ) {
			case 'connected':
				return array( 'type' => 'success', 'message' => Wppilot_Strings::notice_connected() );
			case 'reconnected':
				return array( 'type' => 'success', 'message' => Wppilot_Strings::notice_reconnected() );
			case 'disconnected':
				return array( 'type' => 'success', 'message' => Wppilot_Strings::notice_disconnected() );
			case 'connect_failed':
				return array( 'type' => 'error', 'message' => Wppilot_Strings::notice_connect_failed( $reason ) );
			case 'reconnect_failed':
				return array( 'type' => 'error', 'message' => Wppilot_Strings::notice_reconnect_failed( $reason ) );
			case 'open_failed':
				return array( 'type' => 'error', 'message' => Wppilot_Strings::notice_open_failed( $reason ) );
		}
		return null;
	}

	/**
	 * Read, and consume, the result to show on this page load.
	 *
	 * @return array{type: string, message: string, technical: string}|null
	 */
	private function take_notice(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only: selects one of a fixed set of messages.
		$code   = isset( $_GET[ self::RESULT_ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::RESULT_ARG ] ) ) : '';
		$stored = get_transient( self::RESULT_TRANSIENT );
		if ( false !== $stored ) {
			delete_transient( self::RESULT_TRANSIENT );
		}
		if ( '' === $code ) {
			return null;
		}
		$mine      = is_array( $stored ) && ( $stored['code'] ?? '' ) === $code;
		$detail    = $mine ? (string) ( $stored['detail'] ?? '' ) : '';
		$technical = $mine ? (string) ( $stored['technical'] ?? '' ) : '';
		return self::result_notice( $code, $detail, $technical );
	}

	/**
	 * End an action on the WPPilot page with its result.
	 *
	 * @param string $code      A result code result_notice() knows.
	 * @param string $detail    The owner-facing failure reason, if any.
	 * @param string $technical A short technical line for support, if any.
	 */
	private function report( string $code, string $detail = '', string $technical = '' ): void {
		set_transient(
			self::RESULT_TRANSIENT,
			array(
				'code'      => $code,
				'detail'    => sanitize_text_field( $detail ),
				'technical' => sanitize_text_field( $technical ),
			),
			120
		);
		$this->redirect_to_settings( $code );
	}

	private function clear_dashboard_cache(): void {
		delete_transient( 'wppilot_briefing_summary' );
		delete_transient( 'wppilot_recent_activity_5' );
	}

	/**
	 * Redirect to the WPPilot page, carrying a result code.
	 *
	 * @param string $result A result code, or '' for none.
	 */
	protected function redirect_to_settings( string $result = '' ): void {
		$url = admin_url( 'admin.php?page=wppilot' );
		if ( '' !== $result ) {
			$url = add_query_arg( self::RESULT_ARG, $result, $url );
		}
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Redirect to the WPPilot app (the authorize URL), the one external host
	 * this page sends an owner to.
	 *
	 * @param string $url An authorize URL built from WPPILOT_APP_URL.
	 */
	protected function redirect_to_app( string $url ): void {
		$host = (string) wp_parse_url( WPPILOT_APP_URL, PHP_URL_HOST );
		add_filter(
			'allowed_redirect_hosts',
			static function ( array $hosts ) use ( $host ): array {
				$hosts[] = $host;
				return $hosts;
			}
		);
		wp_safe_redirect( $url, 303 );
		exit;
	}
}
