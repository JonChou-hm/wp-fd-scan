<?php
/**
 * DadsFam AI for email — the screen, the dashboard widget, the one notice,
 * and the requests behind them.
 *
 * @package DadsFam_SMTP
 * @since   2.2.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The DadsFam AI screen.
 */
final class DFSMTP_Brain_Admin {

	/** Nonce action for every request from the screen. */
	const NONCE = 'dfsmtp_brain';

	/** Per-user: the critical notice hidden until (user meta). */
	const META_HIDE = 'dfsmtp_brain_hide_notice';

	/** Repairs a person may start from the screen. */
	const REPAIRS = array( 'connection', 'from_match', 'username_apikey', 'dkim_selector', 'blocking_off', 'blocking_on', 'logging_on', 'repair_table', 'cron', 'suppress', 'unsuppress' );

	/**
	 * Hook in.
	 */
	public static function init(): void {
		if ( DFSMTP_Brain::disabled() ) {
			return;
		}
		add_action( 'wp_ajax_dfsmtp_brain', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
		add_action( 'admin_post_dfsmtp_brain_hide', array( __CLASS__, 'hide_notice' ) );
	}

	// ── Assets ───────────────────────────────────────────────────────────────

	/**
	 * Styles and script for the screen and the dashboard widget.
	 *
	 * @param string $hook Admin page hook.
	 */
	public static function enqueue( $hook ): void {
		$hook = (string) $hook;
		if ( false === strpos( $hook, 'dfsmtp-brain' ) && 'index.php' !== $hook ) {
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'dfsmtp-brain', DFSMTP_URL . 'assets/css/brain.css', array(), DFSMTP_VERSION );
		wp_enqueue_script( 'dfsmtp-brain', DFSMTP_URL . 'assets/js/brain.js', array(), DFSMTP_VERSION, true );
		wp_localize_script(
			'dfsmtp-brain',
			'dfsmtpBrain',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( self::NONCE ),
				'page'  => admin_url( 'admin.php?page=dfsmtp-brain' ),
				'icons' => self::icons_for_script(),
				'i18n'  => array(
					'failed'    => __( 'That did not work. Try again in a moment.', 'dadsfam-email-smtp' ),
					'expired'   => __( 'This page has been open too long. Reload it and try again.', 'dadsfam-email-smtp' ),
					'thinking'  => __( 'Thinking…', 'dadsfam-email-smtp' ),
					'working'   => __( 'Working on it…', 'dadsfam-email-smtp' ),
					'doctor'    => __( 'Checking everything: settings, a real sign-in to your mail server, its certificate, SPF, DKIM and DMARC…', 'dadsfam-email-smtp' ),
					'firstLook' => __( 'Taking my first look: a real sign-in to your mail server (nothing is sent), its certificate, SPF, DKIM and DMARC, and what the older emails in your log were…', 'dadsfam-email-smtp' ),
					'notLooked' => __( 'not checked yet', 'dadsfam-email-smtp' ),
					'signingIn' => __( 'Signing in to your mailbox…', 'dadsfam-email-smtp' ),
					'you'       => __( 'You', 'dadsfam-email-smtp' ),
					'ai'        => __( 'DadsFam AI', 'dadsfam-email-smtp' ),
					'readAs'    => __( 'I read', 'dadsfam-email-smtp' ),
					'as'        => __( 'as', 'dadsfam-email-smtp' ),
					'copy'      => __( 'Copy', 'dadsfam-email-smtp' ),
					'copied'    => __( 'Copied', 'dadsfam-email-smtp' ),
					'name'      => __( 'Name', 'dadsfam-email-smtp' ),
					'type'      => __( 'Type', 'dadsfam-email-smtp' ),
					'value'     => __( 'Value', 'dadsfam-email-smtp' ),
					'more'      => __( 'Show more', 'dadsfam-email-smtp' ),
					'less'      => __( 'Show less', 'dadsfam-email-smtp' ),
					'empty'     => __( 'Type a question first.', 'dadsfam-email-smtp' ),
					'startOver' => __( 'Start over', 'dadsfam-email-smtp' ),
					'learned'   => __( 'Got it — I will remember that.', 'dadsfam-email-smtp' ),
					'open'      => __( 'Open in DadsFam AI', 'dadsfam-email-smtp' ),
					'opens'     => __( 'opened', 'dadsfam-email-smtp' ),
				),
			)
		);
	}

	// ── The page ─────────────────────────────────────────────────────────────

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'dadsfam-email-smtp' ) );
		}
		require DFSMTP_DIR . 'includes/admin/pages/page-brain.php';
	}

	/**
	 * One refreshable part of the screen.
	 *
	 * @param string $name Panel.
	 */
	public static function panel( string $name ): void {
		$method = 'panel_' . $name;
		if ( ! method_exists( __CLASS__, $method ) ) {
			return;
		}
		echo '<div class="dfsb-panel" data-panel="' . esc_attr( $name ) . '">';
		self::$method();
		echo '</div>';
	}

	/**
	 * The refreshable panels, rendered (sent back after anything changes).
	 *
	 * @return array<string,string>
	 */
	private static function panels(): array {
		$out = array();
		foreach ( array( 'hero', 'needs', 'fixes', 'doctor', 'streams', 'diary', 'lessons', 'letter', 'inbox' ) as $name ) {
			ob_start();
			$method = 'panel_' . $name;
			self::$method();
			$out[ $name ] = (string) ob_get_clean();
		}
		return $out;
	}

	/**
	 * The hero: the one-sentence answer, the health ring, the mode switch.
	 */
	private static function panel_hero(): void {
		$snap  = DFSMTP_Brain::snapshot();
		$st    = $snap['status'];
		$mode  = $snap['settings']['mode'];
		$pulse = $snap['pulse'];
		$t     = (array) ( $pulse['totals'] ?? array() );
		$score = (int) $st['score'];
		$circ  = 2 * M_PI * 70;
		$bulk  = self::bulk_fixes();
		$fixes = count( $bulk );
		$state = (array) $snap['state'];
		$probe = $state['probe'] ?? null;
		$s     = DFSMTP_Brain_Doctor::settings();
		$look  = DFSMTP_Brain::needs_first_look();
		$find  = (array) $snap['findings'];
		// The answer comes from the first thing in "Needs you", which says it in
		// full just below: here, say it once and point there (2.3.0).
		if ( ! empty( $find ) && in_array( $find[0]['severity'], array( 'critical', 'high' ), true ) && $st['sub'] === $find[0]['text'] ) {
			$n         = count( $find );
			$st['sub'] = 1 === $n
				? __( 'What to do about it is just below.', 'dadsfam-email-smtp' )
				/* translators: %s: number of things. */
				: sprintf( _n( '%s thing needs you. Each one, and what to do about it, is just below.', '%s things need you. Each one, and what to do about it, is just below.', $n, 'dadsfam-email-smtp' ), number_format_i18n( $n ) );
		}
		?>
		<section class="dfsb-hero dfsb-is-<?php echo esc_attr( $st['state'] ); ?>" aria-labelledby="dfsb-title">
			<div class="dfsb-aurora" aria-hidden="true"><span></span><span></span><span></span></div>
			<svg class="dfsb-neural" viewBox="0 0 600 220" preserveAspectRatio="none" aria-hidden="true" focusable="false">
				<g class="dfsb-neural-links">
					<path d="M20 160 C 120 40, 220 200, 320 90 S 520 60, 590 140" />
					<path d="M10 60 C 140 120, 260 20, 360 150 S 520 190, 595 40" />
					<path d="M40 200 C 160 150, 300 210, 420 120 S 560 90, 600 180" />
				</g>
				<g class="dfsb-neural-nodes">
					<circle cx="120" cy="88" r="3" /><circle cx="320" cy="90" r="3.5" /><circle cx="460" cy="70" r="3" />
					<circle cx="210" cy="150" r="2.5" /><circle cx="360" cy="150" r="3" /><circle cx="540" cy="160" r="2.5" />
				</g>
			</svg>

			<div class="dfsb-hero-main">
				<div class="dfsb-ring<?php echo $look ? ' is-looking' : ''; ?>" style="--circ: <?php echo esc_attr( (string) round( $circ, 3 ) ); ?>; --pct: <?php echo esc_attr( (string) ( $look ? 24 : $score ) ); ?>;">
					<svg viewBox="0 0 168 168" aria-hidden="true" focusable="false">
						<defs>
							<linearGradient id="dfsb-ring-grad" x1="0" y1="0" x2="1" y2="1">
								<stop offset="0%" stop-color="#5ef1c6" />
								<stop offset="50%" stop-color="#6d63ff" />
								<stop offset="100%" stop-color="#ff6fd8" />
							</linearGradient>
						</defs>
						<circle class="dfsb-ring-track" cx="84" cy="84" r="70" />
						<circle class="dfsb-ring-fill" cx="84" cy="84" r="70" stroke="url(#dfsb-ring-grad)" />
					</svg>
					<div class="dfsb-orbit" aria-hidden="true"><i></i><i></i><i></i></div>
					<div class="dfsb-ring-center">
						<?php if ( $look ) : ?>
							<span class="dfsb-ring-num dfsb-ring-scan" aria-hidden="true"><i></i><i></i><i></i></span>
							<span class="dfsb-ring-cap"><?php esc_html_e( 'first look…', 'dadsfam-email-smtp' ); ?></span>
						<?php else : ?>
							<span class="dfsb-ring-num"><span class="dfsb-count" data-to="<?php echo esc_attr( (string) $score ); ?>"><?php echo esc_html( (string) $score ); ?></span></span>
							<span class="dfsb-ring-cap"><?php esc_html_e( 'email health', 'dadsfam-email-smtp' ); ?></span>
						<?php endif; ?>
					</div>
				</div>

				<div class="dfsb-hero-copy">
					<span class="dfsb-kicker"><?php self::the_icon( 'sparkle' ); ?><?php esc_html_e( 'DadsFam AI · is my email working?', 'dadsfam-email-smtp' ); ?></span>
					<h1 class="dfsb-title" id="dfsb-title"><?php echo esc_html( $st['headline'] ); ?></h1>
					<?php if ( '' !== $st['sub'] ) : ?>
						<p class="dfsb-sub"><?php echo esc_html( $st['sub'] ); ?></p>
					<?php endif; ?>

					<div class="dfsb-actions">
						<?php if ( empty( $s['host'] ) ) : ?>
							<a class="dfsb-btn dfsb-btn-glow" href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-settings' ) ); ?>"><?php self::the_icon( 'bolt' ); ?><?php esc_html_e( 'Set up email', 'dadsfam-email-smtp' ); ?></a>
						<?php elseif ( $fixes > 0 ) : ?>
							<button type="button" class="dfsb-btn dfsb-btn-glow" data-op="apply_all" data-confirm="<?php echo esc_attr( self::bulk_confirm( $bulk ) ); ?>">
								<?php self::the_icon( 'wand' ); ?>
								<?php
								echo esc_html(
									1 === $fixes
										? __( 'Fix it for me', 'dadsfam-email-smtp' )
										/* translators: %d: number of fixes. */
										: sprintf( __( 'Fix all %d for me', 'dadsfam-email-smtp' ), $fixes )
								);
								?>
							</button>
						<?php endif; ?>
						<?php if ( ! empty( $s['host'] ) ) : ?>
							<button type="button" class="dfsb-btn <?php echo $fixes > 0 ? 'dfsb-btn-ghost' : 'dfsb-btn-glow'; ?>" data-op="doctor"><?php self::the_icon( 'doctor' ); ?><?php esc_html_e( 'Check everything', 'dadsfam-email-smtp' ); ?></button>
							<button type="button" class="dfsb-btn dfsb-btn-ghost" data-op="send_test"><?php self::the_icon( 'send' ); ?><?php esc_html_e( 'Send a test', 'dadsfam-email-smtp' ); ?></button>
						<?php endif; ?>
					</div>

					<div class="dfsb-mode" role="radiogroup" aria-label="<?php esc_attr_e( 'How DadsFam AI works', 'dadsfam-email-smtp' ); ?>">
						<?php
						$modes = array(
							'ask'       => array( __( 'Ask me first', 'dadsfam-email-smtp' ), 'chat' ),
							'autopilot' => array( __( 'Autopilot', 'dadsfam-email-smtp' ), 'rocket' ),
							'off'       => array( __( 'Paused', 'dadsfam-email-smtp' ), 'pause' ),
						);
						foreach ( $modes as $key => $m ) :
							?>
							<button type="button" role="radio" class="dfsb-mode-opt<?php echo $key === $mode ? ' is-on' : ''; ?>" aria-checked="<?php echo $key === $mode ? 'true' : 'false'; ?>" data-op="mode" data-value="<?php echo esc_attr( $key ); ?>"<?php echo 'off' === $key ? ' data-confirm="' . esc_attr__( 'Pause DadsFam AI? It stops watching your email until you switch it back on.', 'dadsfam-email-smtp' ) . '"' : ''; ?>>
								<?php self::the_icon( $m[1] ); ?><?php echo esc_html( $m[0] ); ?>
							</button>
						<?php endforeach; ?>
					</div>
					<p class="dfsb-mode-note">
						<?php
						if ( 'autopilot' === $mode ) {
							esc_html_e( 'Autopilot: I fix what is safe by myself — only after proving the fix works — keep watching it, and put it back if it makes things worse. Every change is in the diary with an Undo.', 'dadsfam-email-smtp' );
						} elseif ( 'off' === $mode ) {
							esc_html_e( 'Paused: I am not checking or changing anything. Your email keeps working as it is.', 'dadsfam-email-smtp' );
						} else {
							esc_html_e( 'Ask me first: I watch, check and prepare every fix, and explain it. Nothing about how your email is sent changes until you tap it.', 'dadsfam-email-smtp' );
						}
						?>
					</p>
				</div>
			</div>

			<div class="dfsb-stats">
				<?php
				$rate  = DFSMTP_Brain_Pulse::rate( $t );
				$tiles = array(
					array( 'mail', (int) ( $t['sent_7d'] ?? 0 ), '', __( 'Delivered', 'dadsfam-email-smtp' ), __( 'in the last 7 days', 'dadsfam-email-smtp' ) ),
					array( 'alert', (int) ( $t['failed_7d'] ?? 0 ), '', __( 'Failed', 'dadsfam-email-smtp' ), (int) ( $t['failed_7d'] ?? 0 ) > 0 ? __( 'each one explained below', 'dadsfam-email-smtp' ) : __( 'not one', 'dadsfam-email-smtp' ) ),
					array( 'check-circle', $rate, '%', __( 'Got through', 'dadsfam-email-smtp' ), __( 'accepted by your mail server', 'dadsfam-email-smtp' ) ),
					array( 'wand', (int) $snap['made'], '', __( 'Fixes in place', 'dadsfam-email-smtp' ), __( 'every one undoable', 'dadsfam-email-smtp' ) ),
				);
				foreach ( $tiles as $tile ) :
					?>
					<div class="dfsb-stat">
						<span class="dfsb-stat-ico"><?php self::the_icon( $tile[0] ); ?></span>
						<span class="dfsb-stat-num"><span class="dfsb-count" data-to="<?php echo esc_attr( (string) $tile[1] ); ?>"><?php echo esc_html( number_format_i18n( $tile[1], floor( $tile[1] ) === (float) $tile[1] ? 0 : 1 ) ); ?></span><?php echo esc_html( $tile[2] ); ?></span>
						<span class="dfsb-stat-label"><?php echo esc_html( $tile[3] ); ?></span>
						<span class="dfsb-stat-hint"><?php echo esc_html( $tile[4] ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>

			<p class="dfsb-heartbeat">
				<span class="dfsb-beat" aria-hidden="true"></span>
				<?php
				$bits = array();
				if ( 'off' === $mode ) {
					$bits[] = __( 'Paused', 'dadsfam-email-smtp' );
				} elseif ( $look ) {
					$bits[] = __( 'Taking my first look', 'dadsfam-email-smtp' );
				} elseif ( ! empty( $state['last_tick'] ) ) {
					/* translators: %s: how long ago. */
					$bits[] = sprintf( __( 'Last looked %s ago', 'dadsfam-email-smtp' ), human_time_diff( (int) $state['last_tick'] ) );
				} else {
					$bits[] = __( 'Watching from now on', 'dadsfam-email-smtp' );
				}
				if ( is_array( $probe ) ) {
					$bits[] = ! empty( $probe['ok'] )
						/* translators: %s: milliseconds. */
						? sprintf( __( 'your mail server signed me in in %s ms', 'dadsfam-email-smtp' ), number_format_i18n( (int) ( $probe['ms'] ?? 0 ) ) )
						: __( 'your mail server did not let me in the last time I tried', 'dadsfam-email-smtp' );
				}
				if ( ! empty( $state['last_daily'] ) ) {
					/* translators: %s: how long ago. */
					$bits[] = sprintf( __( 'full check %s ago', 'dadsfam-email-smtp' ), human_time_diff( (int) $state['last_daily'] ) );
				}
				if ( empty( $pulse['learned'] ) ) {
					/* translators: %d: days. */
					$bits[] = sprintf( __( 'still learning your site (%d days so far)', 'dadsfam-email-smtp' ), (int) ( $pulse['days'] ?? 0 ) );
				}
				echo esc_html( implode( ' · ', $bits ) );
				?>
			</p>
		</section>
		<?php
	}

	/**
	 * What needs a person.
	 */
	private static function panel_needs(): void {
		$find = DFSMTP_Brain::findings();
		if ( empty( $find ) ) {
			return;
		}
		?>
		<section class="dfsb-card dfsb-needs" aria-labelledby="dfsb-needs-h">
			<h2 id="dfsb-needs-h"><?php self::the_icon( 'alert' ); ?><?php esc_html_e( 'Needs you', 'dadsfam-email-smtp' ); ?></h2>
			<?php foreach ( $find as $f ) : ?>
				<div class="dfsb-alert dfsb-alert-<?php echo esc_attr( $f['severity'] ); ?>">
					<div class="dfsb-alert-body">
						<strong><?php echo esc_html( $f['title'] ); ?></strong>
						<p><?php echo esc_html( $f['text'] ); ?></p>
						<?php if ( ! empty( $f['steps'] ) ) : ?>
							<details class="dfsb-details">
								<summary><?php esc_html_e( 'What to do', 'dadsfam-email-smtp' ); ?></summary>
								<ol class="dfsb-steps">
									<?php foreach ( (array) $f['steps'] as $step ) : ?>
										<li><?php echo esc_html( (string) $step ); ?></li>
									<?php endforeach; ?>
								</ol>
							</details>
						<?php endif; ?>
					</div>
					<div class="dfsb-alert-actions">
						<?php
						foreach ( (array) $f['actions'] as $i => $a ) {
							self::action_button( (array) $a, 0 === $i );
						}
						?>
					</div>
				</div>
			<?php endforeach; ?>
		</section>
		<?php
	}

	/**
	 * A finding's action as a button or link.
	 *
	 * @param array $a       op, label, args, confirm.
	 * @param bool  $primary Main button.
	 */
	private static function action_button( array $a, bool $primary ): void {
		$op    = (string) ( $a['op'] ?? '' );
		$label = (string) ( $a['label'] ?? '' );
		$cls   = 'dfsb-btn dfsb-btn-sm ' . ( $primary ? 'dfsb-btn-glow' : 'dfsb-btn-ghost' );
		$links = array(
			'open_failed'   => add_query_arg(
				array(
					'page'       => 'dfsmtp-logs',
					'log_status' => 'failed',
				),
				admin_url( 'admin.php' )
			),
			'open_log'      => admin_url( 'admin.php?page=dfsmtp-logs' ),
			'open_held'     => add_query_arg(
				array(
					'page'       => 'dfsmtp-logs',
					'log_status' => 'held',
				),
				admin_url( 'admin.php' )
			),
			'open_bounced'  => add_query_arg(
				array(
					'page'       => 'dfsmtp-logs',
					'log_status' => 'bounced',
				),
				admin_url( 'admin.php' )
			),
			'open_settings' => admin_url( 'admin.php?page=dfsmtp-settings' ),
			'open_plugins'  => admin_url( 'plugins.php' ),
		);
		if ( isset( $links[ $op ] ) ) {
			echo '<a class="' . esc_attr( $cls ) . '" href="' . esc_url( $links[ $op ] ) . '">' . esc_html( $label ) . '</a>';
			return;
		}
		$data = array( 'op' => $op );
		if ( 'pause_all' === $op ) {
			$data = array(
				'op'   => 'apply',
				'args' => wp_json_encode(
					array(
						'op'   => 'blocking_on',
						'args' => array(),
					)
				),
			);
		} elseif ( in_array( $op, self::REPAIRS, true ) ) {
			$data = array(
				'op'   => 'apply',
				'args' => wp_json_encode(
					array(
						'op'   => $op,
						'args' => (array) ( $a['args'] ?? array() ),
						'kind' => (string) ( $a['kind'] ?? $op ),
					)
				),
			);
		} elseif ( ! empty( $a['args'] ) ) {
			$data['args'] = wp_json_encode( (array) $a['args'] );
		}
		echo '<button type="button" class="' . esc_attr( $cls ) . '" data-op="' . esc_attr( $data['op'] ) . '"';
		if ( isset( $data['args'] ) ) {
			echo ' data-args="' . esc_attr( (string) $data['args'] ) . '"';
		}
		if ( ! empty( $a['confirm'] ) ) {
			echo ' data-confirm="' . esc_attr( (string) $a['confirm'] ) . '"';
		}
		echo '>' . esc_html( $label ) . '</button>';
	}

	/**
	 * Fixes ready to apply.
	 */
	private static function panel_fixes(): void {
		$fixes = DFSMTP_Brain::fixes();
		if ( empty( $fixes ) ) {
			return;
		}
		$mode = DFSMTP_Brain::settings()['mode'];
		?>
		<section class="dfsb-card dfsb-fixes" aria-labelledby="dfsb-fixes-h">
			<div class="dfsb-card-head">
				<h2 id="dfsb-fixes-h"><?php self::the_icon( 'wand' ); ?><?php esc_html_e( 'Fixes ready', 'dadsfam-email-smtp' ); ?> <span class="dfsb-pill"><?php echo esc_html( (string) count( $fixes ) ); ?></span></h2>
				<span class="dfsb-muted dfsb-small"><?php echo 'autopilot' === $mode ? esc_html__( 'Autopilot applies the safe ones by itself at the next check.', 'dadsfam-email-smtp' ) : esc_html__( 'Each fix is proven before anything changes, and can be undone.', 'dadsfam-email-smtp' ); ?></span>
			</div>
			<ul class="dfsb-list">
				<?php foreach ( $fixes as $fix ) : ?>
					<li class="dfsb-item dfsb-tone-<?php echo esc_attr( 'fail' === $fix['status'] ? 'bad' : 'warn' ); ?>">
						<span class="dfsb-item-ico"><?php self::the_icon( 'wand' ); ?></span>
						<div class="dfsb-item-body">
							<strong><?php echo esc_html( $fix['title'] ); ?></strong>
							<p><?php echo esc_html( $fix['detail'] ); ?></p>
							<?php if ( $fix['safe'] ) : ?>
								<span class="dfsb-tag dfsb-tag-good"><?php self::the_icon( 'shield' ); ?><?php esc_html_e( 'Safe: tested before it changes anything', 'dadsfam-email-smtp' ); ?></span>
							<?php endif; ?>
						</div>
						<div class="dfsb-item-actions">
							<button type="button" class="dfsb-btn dfsb-btn-glow dfsb-btn-sm" data-op="apply_fix" data-args="<?php echo esc_attr( (string) wp_json_encode( array( 'id' => $fix['id'] ) ) ); ?>"><?php echo esc_html( $fix['label'] ); ?></button>
							<button type="button" class="dfsb-btn dfsb-btn-text dfsb-btn-sm" data-op="dismiss" data-args="<?php echo esc_attr( (string) wp_json_encode( array( 'id' => $fix['id'] ) ) ); ?>"><?php esc_html_e( 'Not this one', 'dadsfam-email-smtp' ); ?></button>
						</div>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
		<?php
	}

	/**
	 * The Doctor's latest examination.
	 */
	private static function panel_doctor(): void {
		$exam   = DFSMTP_Brain::examination();
		$checks = (array) ( $exam['checks'] ?? array() );
		$s      = DFSMTP_Brain_Doctor::settings();
		$groups = array(
			'sending'        => array( __( 'Sending', 'dadsfam-email-smtp' ), 'send' ),
			'security'       => array( __( 'Security', 'dadsfam-email-smtp' ), 'lock' ),
			'deliverability' => array( __( 'Reaching the inbox', 'dadsfam-email-smtp' ), 'globe' ),
			'site'           => array( __( 'Your site', 'dadsfam-email-smtp' ), 'server' ),
		);
		$icon   = array(
			'pass' => 'check-circle',
			'info' => 'info',
			'warn' => 'alert',
			'fail' => 'x-circle',
		);
		$counts = (array) ( $exam['counts'] ?? array() );
		?>
		<section class="dfsb-card dfsb-doctor" aria-labelledby="dfsb-doctor-h">
			<div class="dfsb-card-head">
				<h2 id="dfsb-doctor-h"><?php self::the_icon( 'doctor' ); ?><?php esc_html_e( 'The Doctor', 'dadsfam-email-smtp' ); ?></h2>
				<div class="dfsb-head-right">
					<?php if ( ! empty( $exam['at'] ) ) : ?>
						<span class="dfsb-muted dfsb-small">
							<?php
							echo esc_html(
								! empty( $exam['deep'] )
									/* translators: %s: how long ago. */
									? sprintf( __( 'Full check %s ago', 'dadsfam-email-smtp' ), human_time_diff( (int) $exam['at'] ) )
									/* translators: %s: how long ago. */
									: sprintf( __( 'Quick check %s ago', 'dadsfam-email-smtp' ), human_time_diff( (int) $exam['at'] ) )
							);
							?>
						</span>
					<?php endif; ?>
					<?php if ( ! empty( $s['host'] ) ) : ?>
						<button type="button" class="dfsb-btn dfsb-btn-ghost dfsb-btn-sm" data-op="doctor"><?php self::the_icon( 'refresh' ); ?><?php esc_html_e( 'Check everything now', 'dadsfam-email-smtp' ); ?></button>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( empty( $checks ) ) : ?>
				<p class="dfsb-muted"><?php esc_html_e( 'I check everything that decides whether your email arrives: your settings, a real sign-in to your mail server (nothing is sent), its certificate, your SPF, DKIM and DMARC, and your site. The first full check runs within 15 minutes, or tap "Check everything now".', 'dadsfam-email-smtp' ); ?></p>
			<?php else : ?>
				<div class="dfsb-score-row">
					<span class="dfsb-chip-static dfsb-tone-good"><?php self::the_icon( 'check-circle' ); ?>
						<?php
						/* translators: %d: number of checks. */
						echo esc_html( sprintf( __( '%d fine', 'dadsfam-email-smtp' ), (int) ( $counts['pass'] ?? 0 ) + (int) ( $counts['info'] ?? 0 ) ) );
						?>
					</span>
					<span class="dfsb-chip-static dfsb-tone-warn"><?php self::the_icon( 'alert' ); ?>
						<?php
						/* translators: %d: number of checks. */
						echo esc_html( sprintf( __( '%d worth a look', 'dadsfam-email-smtp' ), (int) ( $counts['warn'] ?? 0 ) ) );
						?>
					</span>
					<span class="dfsb-chip-static dfsb-tone-bad"><?php self::the_icon( 'x-circle' ); ?>
						<?php
						/* translators: %d: number of checks. */
						echo esc_html( sprintf( __( '%d to fix', 'dadsfam-email-smtp' ), (int) ( $counts['fail'] ?? 0 ) ) );
						?>
					</span>
				</div>
				<div class="dfsb-groups">
					<?php
					foreach ( $groups as $gkey => $g ) :
						$in = array_values( array_filter( $checks, static fn( $c ) => ( $c['group'] ?? '' ) === $gkey ) );
						if ( empty( $in ) ) {
							continue;
						}
						?>
						<div class="dfsb-group">
							<h3><?php self::the_icon( $g[1] ); ?><?php echo esc_html( $g[0] ); ?></h3>
							<ul class="dfsb-checks">
								<?php foreach ( $in as $c ) : ?>
									<li class="dfsb-check dfsb-check-<?php echo esc_attr( $c['status'] ); ?>">
										<details<?php echo in_array( $c['status'], array( 'fail' ), true ) ? ' open' : ''; ?>>
											<summary>
												<span class="dfsb-check-ico"><?php self::the_icon( $icon[ $c['status'] ] ?? 'info' ); ?></span>
												<span class="dfsb-check-title"><?php echo esc_html( $c['title'] ); ?></span>
											</summary>
											<div class="dfsb-check-body">
												<p><?php echo esc_html( $c['detail'] ); ?></p>
												<?php if ( ! empty( $c['steps'] ) ) : ?>
													<ol class="dfsb-steps">
														<?php foreach ( (array) $c['steps'] as $step ) : ?>
															<li><?php echo esc_html( (string) $step ); ?></li>
														<?php endforeach; ?>
													</ol>
												<?php endif; ?>
												<?php if ( ! empty( $c['record'] ) ) : ?>
													<?php self::record( (array) $c['record'] ); ?>
												<?php endif; ?>
												<?php if ( ! empty( $c['fix'] ) && in_array( $c['status'], array( 'fail', 'warn', 'info' ), true ) ) : ?>
													<div class="dfsb-check-actions"><?php self::action_button( (array) $c['fix'], 'fail' === $c['status'] ); ?></div>
												<?php endif; ?>
											</div>
										</details>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * A DNS record to copy.
	 *
	 * @param array $r name, type, value.
	 */
	private static function record( array $r ): void {
		?>
		<div class="dfsb-record">
			<div class="dfsb-record-row"><span><?php esc_html_e( 'Type', 'dadsfam-email-smtp' ); ?></span><code><?php echo esc_html( (string) ( $r['type'] ?? 'TXT' ) ); ?></code></div>
			<div class="dfsb-record-row"><span><?php esc_html_e( 'Name', 'dadsfam-email-smtp' ); ?></span><code><?php echo esc_html( (string) ( $r['name'] ?? '' ) ); ?></code><button type="button" class="dfsb-copy" data-copy="<?php echo esc_attr( (string) ( $r['name'] ?? '' ) ); ?>"><?php esc_html_e( 'Copy', 'dadsfam-email-smtp' ); ?></button></div>
			<div class="dfsb-record-row"><span><?php esc_html_e( 'Value', 'dadsfam-email-smtp' ); ?></span><code><?php echo esc_html( (string) ( $r['value'] ?? '' ) ); ?></code><button type="button" class="dfsb-copy" data-copy="<?php echo esc_attr( (string) ( $r['value'] ?? '' ) ); ?>"><?php esc_html_e( 'Copy', 'dadsfam-email-smtp' ); ?></button></div>
		</div>
		<?php
	}

	/**
	 * What the site sends, and when.
	 */
	public static function panel_streams(): void {
		$pulse   = DFSMTP_Brain_Pulse::snapshot();
		$streams = array_slice( array_values( array_filter( (array) ( $pulse['streams'] ?? array() ), static fn( $x ) => (int) $x['total'] > 0 ) ), 0, 8 );
		$max     = 1;
		foreach ( $streams as $st ) {
			$max = max( $max, (int) $st['total'] );
		}
		$silent = array();
		foreach ( (array) ( $pulse['anomalies'] ?? array() ) as $a ) {
			if ( 'silence' === ( $a['type'] ?? '' ) ) {
				$silent[ $a['stream'] ] = true;
			}
		}
		?>
		<section class="dfsb-card dfsb-streams" aria-labelledby="dfsb-streams-h">
			<div class="dfsb-card-head">
				<h2 id="dfsb-streams-h"><?php self::the_icon( 'chart' ); ?><?php esc_html_e( 'What your site sends', 'dadsfam-email-smtp' ); ?></h2>
				<span class="dfsb-muted dfsb-small"><?php esc_html_e( 'Last 4 weeks, learned from your own log', 'dadsfam-email-smtp' ); ?></span>
			</div>
			<?php if ( empty( $streams ) ) : ?>
				<p class="dfsb-muted"><?php esc_html_e( 'Nothing yet. As your site sends email I learn what it sends, how often and when, so I can tell you the moment one kind goes quiet or floods.', 'dadsfam-email-smtp' ); ?></p>
			<?php else : ?>
				<ul class="dfsb-bars">
					<?php foreach ( $streams as $st ) : ?>
						<li class="<?php echo isset( $silent[ $st['key'] ] ) ? 'is-quiet' : ''; ?>">
							<span class="dfsb-bar-label"><?php echo esc_html( $st['label'] ); ?></span>
							<span class="dfsb-bar-track"><i style="width: <?php echo esc_attr( (string) max( 2, (int) round( 100 * (int) $st['total'] / $max ) ) ); ?>%"></i>
							<?php
							if ( (int) $st['failed7'] > 0 ) :
								?>
								<b style="width: <?php echo esc_attr( (string) max( 1, (int) round( 100 * (int) $st['failed7'] / $max ) ) ); ?>%"></b><?php endif; ?></span>
							<span class="dfsb-bar-num"><?php echo esc_html( number_format_i18n( (int) $st['total'] ) ); ?></span>
							<span class="dfsb-bar-note">
								<?php
								$note = array();
								if ( ! empty( $st['regular'] ) ) {
									/* translators: %s: per day. */
									$note[] = sprintf( __( 'about %s a day', 'dadsfam-email-smtp' ), number_format_i18n( (float) $st['per_day'], (float) $st['per_day'] < 10 ? 1 : 0 ) );
								}
								if ( (int) $st['failed7'] > 0 ) {
									/* translators: %d: failed. */
									$note[] = sprintf( __( '%d failed this week', 'dadsfam-email-smtp' ), (int) $st['failed7'] );
								}
								if ( isset( $silent[ $st['key'] ] ) ) {
									$note[] = __( 'quiet for longer than usual', 'dadsfam-email-smtp' );
								}
								echo esc_html( implode( ' · ', $note ) );
								?>
							</span>
						</li>
					<?php endforeach; ?>
				</ul>
				<?php
				$hours = (array) ( $pulse['hours'] ?? array() );
				$top   = max( 1, (int) max( array_merge( array( 0 ), $hours ) ) );
				if ( array_sum( $hours ) >= 20 ) :
					?>
					<div class="dfsb-rhythm" role="img" aria-label="<?php esc_attr_e( 'Emails by hour of the day', 'dadsfam-email-smtp' ); ?>">
						<?php foreach ( $hours as $h => $v ) : ?>
							<i style="height: <?php echo esc_attr( (string) max( 3, (int) round( 100 * (int) $v / $top ) ) ); ?>%" title="<?php echo esc_attr( sprintf( '%02d:00 · %d', (int) $h, (int) $v ) ); ?>"></i>
						<?php endforeach; ?>
					</div>
					<p class="dfsb-muted dfsb-small dfsb-rhythm-cap"><?php esc_html_e( 'Your site\'s rhythm by hour (server clock). I learn it per kind of email and per day of the week, so a quiet Sunday never looks like a broken site.', 'dadsfam-email-smtp' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The diary.
	 */
	private static function panel_diary(): void {
		$diary    = array_slice( array_reverse( DFSMTP_Brain::diary() ), 0, 30 );
		$in_place = 0;
		foreach ( $diary as $e ) {
			if ( ! empty( $e['changes'] ) && empty( $e['undone'] ) ) {
				++$in_place;
			}
		}
		$who = array(
			'you'       => __( 'you', 'dadsfam-email-smtp' ),
			'autopilot' => __( 'Autopilot', 'dadsfam-email-smtp' ),
			'assistant' => __( 'you, through Ask', 'dadsfam-email-smtp' ),
			'ability'   => __( 'an AI assistant', 'dadsfam-email-smtp' ),
			'ai'        => __( 'DadsFam AI', 'dadsfam-email-smtp' ),
		);
		?>
		<section class="dfsb-card dfsb-diary" aria-labelledby="dfsb-diary-h">
			<div class="dfsb-card-head">
				<h2 id="dfsb-diary-h"><?php self::the_icon( 'book' ); ?><?php esc_html_e( 'Diary', 'dadsfam-email-smtp' ); ?></h2>
				<?php if ( $in_place >= 2 ) : ?>
					<button type="button" class="dfsb-btn dfsb-btn-text dfsb-btn-sm" data-op="undo_all" data-confirm="<?php esc_attr_e( 'Put back every setting I changed that you have not changed since?', 'dadsfam-email-smtp' ); ?>"><?php self::the_icon( 'undo' ); ?><?php esc_html_e( 'Undo everything', 'dadsfam-email-smtp' ); ?></button>
				<?php endif; ?>
			</div>
			<?php if ( empty( $diary ) ) : ?>
				<p class="dfsb-muted"><?php esc_html_e( 'Every change I make goes here, with what it replaced and an Undo. Nothing yet.', 'dadsfam-email-smtp' ); ?></p>
			<?php else : ?>
				<ol class="dfsb-timeline">
					<?php foreach ( $diary as $e ) : ?>
						<li class="dfsb-entry<?php echo ! empty( $e['undone'] ) ? ' is-undone' : ''; ?><?php echo 'note' === $e['op'] ? ' is-note' : ''; ?>">
							<span class="dfsb-entry-dot" aria-hidden="true"></span>
							<div class="dfsb-entry-body">
								<strong><?php echo esc_html( (string) $e['title'] ); ?></strong>
								<p><?php echo esc_html( (string) $e['message'] ); ?></p>
								<?php if ( ! empty( $e['changes'] ) ) : ?>
									<p class="dfsb-changes"><?php echo esc_html( DFSMTP_Brain_Answers::changes_text( (array) $e['changes'] ) ); ?></p>
								<?php endif; ?>
								<span class="dfsb-muted dfsb-small">
									<?php
									/* translators: 1: how long ago, 2: who. */
									echo esc_html( sprintf( __( '%1$s ago · by %2$s', 'dadsfam-email-smtp' ), human_time_diff( (int) $e['at'] ), $who[ $e['by'] ] ?? (string) $e['by'] ) );
									if ( ! empty( $e['undone'] ) ) {
										echo ' · ' . esc_html__( 'undone', 'dadsfam-email-smtp' );
										if ( ! empty( $e['note'] ) ) {
											echo ': ' . esc_html( (string) $e['note'] );
										}
									}
									?>
								</span>
							</div>
							<?php if ( ( ! empty( $e['changes'] ) || 'learn_kinds' === $e['op'] ) && empty( $e['undone'] ) ) : ?>
								<button type="button" class="dfsb-btn dfsb-btn-ghost dfsb-btn-sm" data-op="undo" data-args="<?php echo esc_attr( (string) wp_json_encode( array( 'entry' => (int) $e['id'] ) ) ); ?>"<?php echo self::undo_warning( (array) $e ) ? ' data-confirm="' . esc_attr( self::undo_warning( (array) $e ) ) . '"' : ''; ?>><?php self::the_icon( 'undo' ); ?><?php esc_html_e( 'Undo', 'dadsfam-email-smtp' ); ?></button>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The fixes "Fix it for me" applies: all of them except switching
	 * staging mode off, because sending the emails it holds back is a
	 * decision for a person, on its own button.
	 *
	 * @return array[]
	 */
	private static function bulk_fixes(): array {
		return array_values( array_filter( DFSMTP_Brain::fixes(), static fn( $f ) => 'blocking_off' !== $f['op'] ) );
	}

	/**
	 * "Apply these fixes?" with each one named.
	 *
	 * @param array[] $fixes Fixes.
	 * @return string
	 */
	private static function bulk_confirm( array $fixes ): string {
		$lines = array( __( 'Apply these fixes? Each one is tested first and can be undone.', 'dadsfam-email-smtp' ) );
		foreach ( $fixes as $f ) {
			$lines[] = '• ' . $f['label'] . ' (' . $f['title'] . ')';
		}
		return implode( "\n", $lines );
	}

	/**
	 * A warning before undoing a repair: it puts back what was broken.
	 *
	 * @param array $entry Diary entry.
	 * @return string Empty when no warning is needed.
	 */
	public static function undo_warning( array $entry ): string {
		if ( in_array( (string) ( $entry['op'] ?? '' ), array( 'connection', 'from_match', 'username_apikey' ), true ) ) {
			return __( 'Put the old setting back? It was not working when I changed it, so email will most likely fail again.', 'dadsfam-email-smtp' );
		}
		if ( 'learn_kinds' === (string) ( $entry['op'] ?? '' ) ) {
			return __( 'Forget what I worked out about your older emails? They go back to being "Other emails", and I leave them alone until you switch this back on.', 'dadsfam-email-smtp' );
		}
		return '';
	}

	/**
	 * What you have taught it: kinds of fix it may do, and your phrasings.
	 */
	private static function panel_lessons(): void {
		$lessons = DFSMTP_Brain::lessons();
		$taught  = array_reverse( DFSMTP_Brain_Ask::taught( get_current_user_id() ) );
		$names   = array();
		foreach ( DFSMTP_Brain_Ask::intents() as $id => $def ) {
			$names[ $id ] = (string) $def['ask'];
		}
		?>
		<section class="dfsb-card dfsb-lessons" aria-labelledby="dfsb-lessons-h">
			<h2 id="dfsb-lessons-h"><?php self::the_icon( 'bulb' ); ?><?php esc_html_e( 'What you have taught me', 'dadsfam-email-smtp' ); ?></h2>
			<p class="dfsb-muted"><?php esc_html_e( 'Every Apply, "Not this one" and Undo teaches me. Undo or turn down one kind of fix twice in a month and Autopilot asks you first. Switch any kind off completely here.', 'dadsfam-email-smtp' ); ?></p>
			<ul class="dfsb-kinds">
				<?php foreach ( $lessons as $l ) : ?>
					<li>
						<label class="dfsb-switch">
							<input type="checkbox" data-op="kind" data-kind="<?php echo esc_attr( $l['kind'] ); ?>" <?php checked( $l['on'] ); ?> />
							<span class="dfsb-switch-ui" aria-hidden="true"></span>
							<span class="dfsb-kind-label"><?php echo esc_html( $l['label'] ); ?></span>
						</label>
						<span class="dfsb-muted dfsb-small">
							<?php
							$bits = array();
							if ( $l['applied'] > 0 ) {
								/* translators: %d: times. */
								$bits[] = sprintf( _n( 'done %d time', 'done %d times', $l['applied'], 'dadsfam-email-smtp' ), $l['applied'] );
							}
							if ( $l['undone'] > 0 ) {
								/* translators: %d: times. */
								$bits[] = sprintf( _n( 'undone %d time', 'undone %d times', $l['undone'], 'dadsfam-email-smtp' ), $l['undone'] );
							}
							if ( $l['dismissed'] > 0 ) {
								/* translators: %d: times. */
								$bits[] = sprintf( _n( 'turned down %d time', 'turned down %d times', $l['dismissed'], 'dadsfam-email-smtp' ), $l['dismissed'] );
							}
							if ( $l['on'] && $l['asks'] && empty( $l['opt_in'] ) ) {
								$bits[] = __( 'I ask first now', 'dadsfam-email-smtp' );
							}
							if ( ! empty( $l['opt_in'] ) ) {
								$bits[] = $l['on'] ? __( 'on Autopilot', 'dadsfam-email-smtp' ) : __( 'off until you switch it on', 'dadsfam-email-smtp' );
							}
							echo esc_html( implode( ' · ', $bits ) );
							?>
						</span>
					</li>
				<?php endforeach; ?>
			</ul>
			<?php if ( ! empty( $taught ) ) : ?>
				<h3><?php esc_html_e( 'Your ways of asking', 'dadsfam-email-smtp' ); ?></h3>
				<ul class="dfsb-taught">
					<?php foreach ( array_slice( $taught, 0, 12 ) as $t ) : ?>
						<li>
							<span>“<?php echo esc_html( (string) $t['question'] ); ?>”</span>
							<span class="dfsb-muted">→ <?php echo esc_html( $names[ $t['intent'] ] ?? (string) $t['intent'] ); ?></span>
							<button type="button" class="dfsb-btn dfsb-btn-text dfsb-btn-sm" data-op="unteach" data-args="<?php echo esc_attr( (string) wp_json_encode( array( 'key' => (string) $t['key'] ) ) ); ?>"><?php esc_html_e( 'Forget', 'dadsfam-email-smtp' ); ?></button>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * The weekly letter.
	 */
	private static function panel_letter(): void {
		$b  = DFSMTP_Brain::settings();
		$to = '' !== $b['letter_to'] ? $b['letter_to'] : (string) get_option( 'admin_email' );
		?>
		<section class="dfsb-card dfsb-letter" aria-labelledby="dfsb-letter-h">
			<h2 id="dfsb-letter-h"><?php self::the_icon( 'mail' ); ?><?php esc_html_e( 'Weekly letter', 'dadsfam-email-smtp' ); ?></h2>
			<p class="dfsb-muted"><?php esc_html_e( 'Every Monday at 07:00: whether email worked, what failed and why, what I fixed by myself and what needs you. Sent by your own site.', 'dadsfam-email-smtp' ); ?></p>
			<form class="dfsb-letter-form" data-op="letter">
				<label class="dfsb-switch">
					<input type="checkbox" name="on" <?php checked( ! empty( $b['letter'] ) ); ?> />
					<span class="dfsb-switch-ui" aria-hidden="true"></span>
					<span><?php esc_html_e( 'Send it', 'dadsfam-email-smtp' ); ?></span>
				</label>
				<label class="screen-reader-text" for="dfsb-letter-to"><?php esc_html_e( 'Send it to', 'dadsfam-email-smtp' ); ?></label>
				<input type="email" id="dfsb-letter-to" name="to" value="<?php echo esc_attr( $to ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" />
				<button type="submit" class="dfsb-btn dfsb-btn-ghost dfsb-btn-sm"><?php esc_html_e( 'Save', 'dadsfam-email-smtp' ); ?></button>
				<button type="button" class="dfsb-btn dfsb-btn-text dfsb-btn-sm" data-op="letter_send"><?php esc_html_e( 'Send me a sample', 'dadsfam-email-smtp' ); ?></button>
			</form>
		</section>
		<?php
	}

	/**
	 * Bounces after sending: the inbox sensor (2.3.0).
	 */
	private static function panel_inbox(): void {
		$in   = DFSMTP_Brain_Inbox::get();
		$sum  = DFSMTP_Brain_Inbox::summary();
		$s    = DFSMTP_Brain_Doctor::settings();
		$sug  = DFSMTP_Brain_Inbox::suggest( (string) ( $s['host'] ?? '' ) );
		$host = '' !== (string) $in['host'] ? (string) $in['host'] : $sug['host'];
		$user = '' !== (string) $in['username'] ? (string) $in['username'] : (string) ( $s['username'] ?? '' );
		?>
		<section class="dfsb-card dfsb-inbox" aria-labelledby="dfsb-inbox-h">
			<h2 id="dfsb-inbox-h"><?php self::the_icon( 'inbox' ); ?><?php esc_html_e( 'Bounces after sending', 'dadsfam-email-smtp' ); ?></h2>
			<p class="dfsb-muted"><?php esc_html_e( 'Your mail server accepting an email is not always the end: the other side can send it back later, because the mailbox does not exist or is full. Those bounce messages land in your mailbox, where your website never sees them. Let me read them and I will mark those emails Bounced, say why, and offer to stop emailing addresses that do not exist. I only read: nothing in your mailbox is changed, moved or deleted.', 'dadsfam-email-smtp' ); ?></p>
			<?php if ( $sum['on'] ) : ?>
				<p class="dfsb-inbox-status <?php echo ( $sum['last_run'] && ! $sum['last_ok'] ) ? 'is-bad' : 'is-good'; ?>">
					<?php
					if ( ! $sum['last_run'] ) {
						esc_html_e( 'On. The first read happens within the hour.', 'dadsfam-email-smtp' );
					} elseif ( ! $sum['last_ok'] ) {
						/* translators: 1: how long ago, 2: what went wrong. */
						echo esc_html( sprintf( __( 'The last read, %1$s ago, did not work: %2$s', 'dadsfam-email-smtp' ), human_time_diff( $sum['last_run'] ), $sum['last_error'] ) );
					} elseif ( 0 === (int) $sum['found'] ) {
						/* translators: %s: how long ago. */
						echo esc_html( sprintf( __( 'Reading every hour. Last read %s ago; no bounces so far.', 'dadsfam-email-smtp' ), human_time_diff( $sum['last_run'] ) ) );
					} else {
						/* translators: 1: how long ago, 2: number of bounces. */
						echo esc_html( sprintf( _n( 'Reading every hour. Last read %1$s ago; %2$s bounce found so far.', 'Reading every hour. Last read %1$s ago; %2$s bounces found so far.', $sum['found'], 'dadsfam-email-smtp' ), human_time_diff( $sum['last_run'] ), number_format_i18n( $sum['found'] ) ) );
					}
					?>
				</p>
			<?php endif; ?>
			<form class="dfsb-inbox-form" autocomplete="off">
				<label class="dfsb-switch">
					<input type="checkbox" name="on" <?php checked( ! empty( $in['on'] ) ); ?> />
					<span class="dfsb-switch-ui" aria-hidden="true"></span>
					<span><?php esc_html_e( 'Read bounces from my mailbox', 'dadsfam-email-smtp' ); ?></span>
				</label>
				<div class="dfsb-fields">
					<label class="dfsb-field dfsb-field-wide"><span><?php esc_html_e( 'Mailbox server (IMAP)', 'dadsfam-email-smtp' ); ?></span>
						<input type="text" name="host" value="<?php echo esc_attr( $host ); ?>" placeholder="mail.example.com" spellcheck="false" />
					</label>
					<label class="dfsb-field"><span><?php esc_html_e( 'Port', 'dadsfam-email-smtp' ); ?></span>
						<input type="number" name="port" min="1" max="65535" value="<?php echo esc_attr( (string) (int) $in['port'] ); ?>" />
					</label>
					<label class="dfsb-field"><span><?php esc_html_e( 'Security', 'dadsfam-email-smtp' ); ?></span>
						<select name="encryption">
							<option value="ssl" <?php selected( $in['encryption'], 'ssl' ); ?>><?php esc_html_e( 'SSL (port 993)', 'dadsfam-email-smtp' ); ?></option>
							<option value="tls" <?php selected( $in['encryption'], 'tls' ); ?>><?php esc_html_e( 'STARTTLS (port 143)', 'dadsfam-email-smtp' ); ?></option>
							<option value="none" <?php selected( $in['encryption'], 'none' ); ?>><?php esc_html_e( 'None', 'dadsfam-email-smtp' ); ?></option>
						</select>
					</label>
					<label class="dfsb-field dfsb-field-wide"><span><?php esc_html_e( 'Username', 'dadsfam-email-smtp' ); ?></span>
						<input type="text" name="username" value="<?php echo esc_attr( $user ); ?>" spellcheck="false" />
					</label>
					<label class="dfsb-switch dfsb-field-wide">
						<input type="checkbox" name="same" <?php checked( ! empty( $in['same'] ) ); ?> />
						<span class="dfsb-switch-ui" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Same password as for sending', 'dadsfam-email-smtp' ); ?></span>
					</label>
					<label class="dfsb-field dfsb-field-wide dfsb-inbox-pass"<?php echo ! empty( $in['same'] ) ? ' hidden' : ''; ?>><span><?php esc_html_e( 'Password', 'dadsfam-email-smtp' ); ?></span>
						<input type="password" name="password" value="" autocomplete="new-password" placeholder="<?php echo '' !== (string) $in['password'] ? esc_attr__( 'Saved — type to change', 'dadsfam-email-smtp' ) : ''; ?>" />
					</label>
				</div>
				<?php if ( '' === $sug['host'] && '' === (string) $in['host'] ) : ?>
					<p class="dfsb-muted dfsb-small"><?php esc_html_e( 'You send through a service that has no mailbox of its own, so bounces go to the mailbox of your From address. Enter that mailbox\'s server.', 'dadsfam-email-smtp' ); ?></p>
				<?php endif; ?>
				<div class="dfsb-inbox-actions">
					<button type="button" class="dfsb-btn dfsb-btn-ghost dfsb-btn-sm" data-inbox="test"><?php esc_html_e( 'Test the sign-in', 'dadsfam-email-smtp' ); ?></button>
					<button type="submit" class="dfsb-btn dfsb-btn-glow dfsb-btn-sm"><?php esc_html_e( 'Save', 'dadsfam-email-smtp' ); ?></button>
				</div>
			</form>
			<?php if ( ! empty( $sum['recent'] ) ) : ?>
				<ul class="dfsb-bounces">
					<?php foreach ( array_slice( $sum['recent'], 0, 3 ) as $b ) : ?>
						<li><b><?php echo esc_html( (string) $b['address'] ); ?></b> <span class="dfsb-muted"><?php echo esc_html( (string) $b['why'] ); ?> · <?php /* translators: %s: how long ago. */ echo esc_html( sprintf( __( '%s ago', 'dadsfam-email-smtp' ), human_time_diff( (int) $b['at'] ) ) ); ?></span></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</section>
		<?php
	}

	// ── Dashboard widget and notice ──────────────────────────────────────────

	/**
	 * The dashboard widget: the answer, the numbers, and Ask.
	 */
	public static function render_widget(): void {
		$st    = DFSMTP_Brain::status();
		$pulse = DFSMTP_Brain_Pulse::snapshot();
		$t     = (array) ( $pulse['totals'] ?? array() );
		$find  = DFSMTP_Brain::findings();
		?>
		<div class="dfsb-widget dfsb-is-<?php echo esc_attr( $st['state'] ); ?>" id="dfsb-widget">
			<div class="dfsb-widget-top">
				<span class="dfsb-widget-score" style="--pct: <?php echo esc_attr( (string) (int) $st['score'] ); ?>;"><b><?php echo esc_html( (string) (int) $st['score'] ); ?></b></span>
				<div>
					<strong class="dfsb-widget-head"><?php echo esc_html( $st['headline'] ); ?></strong>
					<?php if ( ! empty( $find ) && in_array( $find[0]['severity'], array( 'critical', 'high' ), true ) ) : ?>
						<p class="dfsb-widget-sub"><?php echo esc_html( wp_html_excerpt( (string) $find[0]['text'], 180, '…' ) ); ?></p>
					<?php endif; ?>
				</div>
			</div>
			<div class="dfsb-widget-stats">
				<span><b><?php echo esc_html( number_format_i18n( (int) ( $t['sent_7d'] ?? 0 ) ) ); ?></b> <?php esc_html_e( 'delivered', 'dadsfam-email-smtp' ); ?></span>
				<span class="<?php echo (int) ( $t['failed_7d'] ?? 0 ) > 0 ? 'is-bad' : ''; ?>"><b><?php echo esc_html( number_format_i18n( (int) ( $t['failed_7d'] ?? 0 ) ) ); ?></b> <?php esc_html_e( 'failed', 'dadsfam-email-smtp' ); ?></span>
				<span><b><?php echo esc_html( DFSMTP_Brain_Pulse::rate_text( $t ) ); ?></b> <?php esc_html_e( 'got through', 'dadsfam-email-smtp' ); ?></span>
				<span class="dfsb-muted"><?php esc_html_e( '7 days', 'dadsfam-email-smtp' ); ?></span>
			</div>
			<form class="dfsb-widget-ask" data-widget="1">
				<label class="screen-reader-text" for="dfsb-widget-q"><?php esc_html_e( 'Ask DadsFam AI about your email', 'dadsfam-email-smtp' ); ?></label>
				<input type="text" id="dfsb-widget-q" maxlength="500" autocomplete="off" placeholder="<?php esc_attr_e( 'Ask: did sarah@… get her receipt? Why did emails fail?', 'dadsfam-email-smtp' ); ?>" />
				<button type="submit" class="dfsb-btn dfsb-btn-glow dfsb-btn-sm"><?php esc_html_e( 'Ask', 'dadsfam-email-smtp' ); ?></button>
			</form>
			<div class="dfsb-widget-answer" aria-live="polite" hidden></div>
			<p class="dfsb-widget-links">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-brain' ) ); ?>"><?php esc_html_e( 'Open DadsFam AI', 'dadsfam-email-smtp' ); ?></a>
				&middot; <a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-logs' ) ); ?>"><?php esc_html_e( 'Email log', 'dadsfam-email-smtp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * One notice, only when email is actually failing, only on the
	 * Dashboard and Plugins screens, and hideable for a day.
	 */
	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins' ), true ) ) {
			return;
		}
		if ( 'off' === DFSMTP_Brain::settings()['mode'] ) {
			return;
		}
		$st = DFSMTP_Brain::status();
		if ( 'bad' !== $st['state'] ) {
			return;
		}
		$s = DFSMTP_Brain_Doctor::settings();
		if ( empty( $s['host'] ) ) {
			return; // Not set up yet: the plugin's own screens say so; no nagging.
		}
		$key  = md5( $st['headline'] );
		$hide = get_user_meta( get_current_user_id(), self::META_HIDE, true );
		if ( is_array( $hide ) && ( $hide['key'] ?? '' ) === $key && (int) ( $hide['until'] ?? 0 ) > time() ) {
			return;
		}
		$hide_url = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'dfsmtp_brain_hide',
					'key'    => $key,
				),
				admin_url( 'admin-post.php' )
			),
			'dfsmtp_brain_hide'
		);
		?>
		<div class="notice notice-error dfsb-notice">
			<p><strong><?php esc_html_e( 'DadsFam AI:', 'dadsfam-email-smtp' ); ?></strong> <?php echo esc_html( $st['headline'] ); ?></p>
			<?php if ( '' !== $st['sub'] ) : ?>
				<p><?php echo esc_html( wp_html_excerpt( $st['sub'], 240, '…' ) ); ?></p>
			<?php endif; ?>
			<p>
				<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-brain' ) ); ?>"><?php esc_html_e( 'See what is wrong and fix it', 'dadsfam-email-smtp' ); ?></a>
				<a class="button-link" href="<?php echo esc_url( $hide_url ); ?>"><?php esc_html_e( 'Hide for a day', 'dadsfam-email-smtp' ); ?></a>
			</p>
		</div>
		<?php
	}

	/**
	 * "Hide for a day".
	 */
	public static function hide_notice(): void {
		check_admin_referer( 'dfsmtp_brain_hide' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do that.', 'dadsfam-email-smtp' ) );
		}
		update_user_meta(
			get_current_user_id(),
			self::META_HIDE,
			array(
				'key'   => sanitize_key( wp_unslash( $_GET['key'] ?? '' ) ),
				'until' => time() + DAY_IN_SECONDS,
			)
		);
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() );
		exit;
	}

	// ── Requests ─────────────────────────────────────────────────────────────

	/**
	 * Everything the screen asks for.
	 */
	public static function ajax(): void {
		if ( ! check_ajax_referer( self::NONCE, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'This page has been open too long. Reload it and try again.', 'dadsfam-email-smtp' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do that.', 'dadsfam-email-smtp' ) ), 403 );
		}
		$op   = sanitize_key( wp_unslash( $_POST['op'] ?? '' ) );
		$args = array();
		if ( isset( $_POST['args'] ) ) {
			// Decoded here and every value sanitised below, per operation.
			$decoded = json_decode( (string) wp_unslash( $_POST['args'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, sanitised field by field below.
			$args    = is_array( $decoded ) ? $decoded : array();
		}

		switch ( $op ) {
			case 'ask':
				$question = self::clean_question( (string) wp_unslash( $_POST['question'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised in clean_question().
				$from     = self::clean_question( (string) ( $args['teach_from'] ?? '' ) );
				$intent   = sanitize_key( (string) ( $args['teach_intent'] ?? '' ) );
				$taught   = false;
				if ( '' !== $from && '' !== $intent ) {
					$taught = DFSMTP_Brain_Ask::teach( $from, $intent );
				}
				$answer           = DFSMTP_Brain_Ask::answer( $question );
				$answer['taught'] = $taught;
				wp_send_json_success( array( 'answer' => $answer ) );
				break;

			case 'starters':
				wp_send_json_success( array( 'starters' => DFSMTP_Brain_Ask::starters() ) );
				break;

			case 'start_over':
				DFSMTP_Brain_Ask::forget_context( get_current_user_id() );
				wp_send_json_success( array() );
				break;

			case 'unteach':
				DFSMTP_Brain_Ask::unteach( preg_replace( '/[^a-f0-9]/', '', (string) ( $args['key'] ?? '' ) ) );
				self::done( self::say( __( 'Forgotten.', 'dadsfam-email-smtp' ), 'info' ) );
				break;

			case 'doctor':
				$exam = DFSMTP_Brain::examine_now();
				self::done( DFSMTP_Brain_Answers::doctor_report( $exam ) );
				break;

			case 'first_look':
				if ( ! DFSMTP_Brain::needs_first_look() ) {
					self::done( DFSMTP_Brain_Answers::doctor_report( DFSMTP_Brain::examination() ) );
				}
				$look = DFSMTP_Brain::first_look();
				self::done( DFSMTP_Brain_Answers::first_look( $look['exam'], $look['learned'] ) );
				break;

			case 'probe':
				$s = DFSMTP_Brain_Doctor::settings();
				if ( empty( $s['host'] ) ) {
					self::done( self::say( __( 'Email is not set up yet, so there is no mail server to check.', 'dadsfam-email-smtp' ), 'bad' ), false );
				}
				$probe = DFSMTP_Brain_Doctor::public_probe( DFSMTP_Brain_Doctor::probe_current( $s ) );
				DFSMTP_Brain::save_state(
					array(
						'last_probe' => time(),
						'probe'      => $probe,
					)
				);
				self::done( DFSMTP_Brain_Answers::probe_answer( $probe, time() ) );
				break;

			case 'apply_fix':
				$res = DFSMTP_Brain::apply_fix( preg_replace( '/[^a-f0-9]/', '', (string) ( $args['id'] ?? '' ) ), 'you' );
				self::done( self::applied( $res ) );
				break;

			case 'apply_all':
				$done = 0;
				$fail = array();
				$last = 0;
				foreach ( self::bulk_fixes() as $fix ) {
					$res = DFSMTP_Brain::apply_fix( $fix['id'], 'you' );
					if ( $res['ok'] ) {
						++$done;
						$last = (int) $res['entry'];
					} else {
						$fail[] = $res['message'];
					}
				}
				/* translators: %d: number of fixes. */
				$text = sprintf( _n( '%d fix applied.', '%d fixes applied.', $done, 'dadsfam-email-smtp' ), $done );
				if ( ! empty( $fail ) ) {
					$text .= ' ' . implode( ' ', $fail );
				}
				$answer = self::say( $text, empty( $fail ) ? 'good' : 'warn' );
				if ( $last > 0 ) {
					$answer['actions'][] = self::button( 'diary_open', __( 'See what changed', 'dadsfam-email-smtp' ) );
				}
				self::done( $answer );
				break;

			case 'apply':
				$repair = sanitize_key( (string) ( $args['op'] ?? '' ) );
				if ( ! in_array( $repair, self::REPAIRS, true ) ) {
					self::done( self::say( __( 'That is not something I know how to do.', 'dadsfam-email-smtp' ), 'bad' ), false );
				}
				$res = DFSMTP_Brain::apply( $repair, self::repair_args( $repair, (array) ( $args['args'] ?? array() ) ), 'you', '', sanitize_key( (string) ( $args['kind'] ?? $repair ) ) );
				self::done( self::applied( $res ) );
				break;

			case 'dismiss':
				DFSMTP_Brain::dismiss( preg_replace( '/[^a-f0-9]/', '', (string) ( $args['id'] ?? '' ) ) );
				self::done( self::say( __( 'Fine, I will leave that one alone for 30 days, and remember you turned it down.', 'dadsfam-email-smtp' ), 'info' ) );
				break;

			case 'undo':
				$res = DFSMTP_Brain::undo( absint( $args['entry'] ?? 0 ), 'you' );
				self::done( self::say( $res['message'], $res['ok'] ? 'good' : 'warn' ) );
				break;

			case 'undo_all':
				$n = DFSMTP_Brain::undo_all( 'you' );
				/* translators: %d: number of changes. */
				self::done( self::say( sprintf( _n( '%d change put back.', '%d changes put back.', $n, 'dadsfam-email-smtp' ), $n ), 'good' ) );
				break;

			case 'mode':
				$mode = sanitize_key( (string) ( $args['value'] ?? '' ) );
				if ( ! in_array( $mode, array( 'ask', 'autopilot', 'off' ), true ) ) {
					self::done( self::say( __( 'Unknown mode.', 'dadsfam-email-smtp' ), 'bad' ), false );
				}
				DFSMTP_Brain::update_settings( array( 'mode' => $mode ) );
				$words = array(
					'ask'       => __( 'Ask me first: I prepare every fix, and nothing about how your email is sent changes until you tap it.', 'dadsfam-email-smtp' ),
					'autopilot' => __( 'Autopilot is on. I will look over everything within a minute and fix what is safe by myself.', 'dadsfam-email-smtp' ),
					'off'       => __( 'Paused. I am not checking or changing anything until you switch me back on.', 'dadsfam-email-smtp' ),
				);
				if ( 'off' !== $mode ) {
					DFSMTP_Brain::schedule();
					wp_schedule_single_event( time() + 30, DFSMTP_Brain::HOOK_TICK, array( 'mode' ) );
				}
				self::done( self::say( $words[ $mode ], 'off' === $mode ? 'warn' : 'good' ) );
				break;

			case 'kind':
				$kind = sanitize_key( (string) ( $args['kind'] ?? '' ) );
				$b    = DFSMTP_Brain::settings();
				$on   = ! empty( $args['on'] );
				$off  = $on ? array_values( array_diff( $b['kinds_off'], array( $kind ) ) ) : array_values( array_unique( array_merge( $b['kinds_off'], array( $kind ) ) ) );
				$opt  = $b['kinds_on'];
				if ( in_array( $kind, DFSMTP_Brain::OPT_IN, true ) ) {
					$opt = $on ? array_values( array_unique( array_merge( $opt, array( $kind ) ) ) ) : array_values( array_diff( $opt, array( $kind ) ) );
				}
				DFSMTP_Brain::update_settings(
					array(
						'kinds_off' => $off,
						'kinds_on'  => $opt,
					)
				);
				$said = $on ? __( 'Switched on.', 'dadsfam-email-smtp' ) : __( 'Switched off: I will never do that kind of fix by myself.', 'dadsfam-email-smtp' );
				if ( $on && in_array( $kind, DFSMTP_Brain::OPT_IN, true ) && 'autopilot' !== $b['mode'] ) {
					$said = __( 'Switched on. It works on Autopilot; in "Ask me first" I keep asking you.', 'dadsfam-email-smtp' );
				}
				self::done( self::say( $said, 'info' ) );
				break;

			case 'resend_recovered':
				$res = DFSMTP_Brain_Memory::resend_recovered( 'you' );
				if ( 0 === $res['sent'] + $res['failed'] ) {
					self::done( self::say( __( 'Nothing is waiting to be sent again.', 'dadsfam-email-smtp' ), 'good' ) );
				}
				$text = sprintf(
					/* translators: 1: emails sent, 2: emails tried. */
					_n( '%1$s of %2$s email went out.', '%1$s of %2$s emails went out.', $res['sent'] + $res['failed'], 'dadsfam-email-smtp' ),
					number_format_i18n( $res['sent'] ),
					number_format_i18n( $res['sent'] + $res['failed'] )
				);
				if ( $res['failed'] > 0 ) {
					$text .= ' ' . __( 'The rest failed again, so I stopped: ask me "why did emails fail?"', 'dadsfam-email-smtp' );
				} elseif ( $res['left'] > 0 ) {
					/* translators: %s: number of emails. */
					$text .= ' ' . sprintf( _n( '%s more is still waiting: tap again to send it.', '%s more are still waiting: tap again to send them.', $res['left'], 'dadsfam-email-smtp' ), number_format_i18n( $res['left'] ) );
				}
				self::done( self::say( $text, $res['failed'] > 0 ? 'warn' : 'good' ) );
				break;

			case 'hold_stream':
			case 'release_hold':
			case 'discard_hold':
				// A kind this site really has (they keep the case and spaces of a
				// plugin or theme's own name, "theme:Divi"): one being held, one with
				// held emails, or one in the picture of what the site sends.
				$kind  = (string) ( $args['kind'] ?? '' );
				$known = array_merge(
					array_keys( DFSMTP_Brain_Guard::holds() ),
					array_keys( DFSMTP_Brain_Guard::held_counts() ),
					wp_list_pluck( (array) ( DFSMTP_Brain_Pulse::snapshot()['streams'] ?? array() ), 'key' )
				);
				if ( '' === $kind || ! in_array( $kind, array_map( 'strval', $known ), true ) ) {
					self::done( self::say( __( 'That is not something I know how to do.', 'dadsfam-email-smtp' ), 'bad' ), false );
				}
				$label = DFSMTP_Brain_Pulse::phrase( $kind );
				if ( 'hold_stream' === $op ) {
					if ( DFSMTP_Brain_Guard::protected_kind( $kind ) ) {
						self::done( self::say( __( 'Order emails and password resets are never held: people are waiting for them.', 'dadsfam-email-smtp' ), 'warn' ), false );
					}
					DFSMTP_Brain_Guard::start( $kind, 'you' );
					/* translators: %s: kind of email. */
					self::done( self::say( sprintf( __( 'Holding %s from now on: they are kept in the log, not sent, until you send or delete them. Everything else keeps going out.', 'dadsfam-email-smtp' ), $label ), 'good' ) );
				}
				if ( 'release_hold' === $op ) {
					$res  = DFSMTP_Brain_Guard::release( $kind, 'you' );
					$text = sprintf(
						/* translators: 1: emails sent, 2: emails tried. */
						_n( '%1$s of %2$s email went out.', '%1$s of %2$s emails went out.', $res['sent'] + $res['failed'], 'dadsfam-email-smtp' ),
						number_format_i18n( $res['sent'] ),
						number_format_i18n( $res['sent'] + $res['failed'] )
					);
					if ( $res['left'] > 0 ) {
						/* translators: %s: number of emails. */
						$text .= ' ' . sprintf( _n( '%s is still held: tap again to send it.', '%s are still held: tap again to send them.', $res['left'], 'dadsfam-email-smtp' ), number_format_i18n( $res['left'] ) );
					}
					self::done( self::say( $text, $res['failed'] > 0 ? 'warn' : 'good' ) );
				}
				$n    = DFSMTP_Brain_Guard::discard( $kind, 'you' );
				$text = sprintf(
					/* translators: %s: number of emails. */
					_n( '%s held email deleted. It was never sent.', '%s held emails deleted. None of them was sent.', $n, 'dadsfam-email-smtp' ),
					number_format_i18n( $n )
				);
				if ( DFSMTP_Brain_Guard::active( $kind ) ) {
					$text .= ' ' . __( 'I am still holding new ones until the flood is over.', 'dadsfam-email-smtp' );
				}
				self::done( self::say( $text, 'good' ) );
				break;

			case 'inbox_save':
			case 'inbox_test':
				$fields = array(
					'on'         => ! empty( $args['on'] ),
					'host'       => sanitize_text_field( (string) ( $args['host'] ?? '' ) ),
					'port'       => absint( $args['port'] ?? 993 ),
					'encryption' => sanitize_key( (string) ( $args['encryption'] ?? 'ssl' ) ),
					'username'   => sanitize_text_field( (string) ( $args['username'] ?? '' ) ),
					'same'       => ! empty( $args['same'] ),
				);
				// A password is taken as typed (it may hold any character); it is only ever encrypted and sent to the mailbox server.
				$pass = (string) ( $args['password'] ?? '' );
				if ( 'inbox_test' === $op ) {
					$try = $fields;
					if ( ! $fields['same'] && '' !== $pass ) {
						$try['password'] = DFSMTP_Encryption::encrypt( $pass );
					}
					$res = DFSMTP_Brain_Inbox::test( $try );
					self::done( self::say( $res['message'], $res['ok'] ? 'good' : 'bad' ), false );
				}
				$fields['password'] = $pass;
				$res                = DFSMTP_Brain_Inbox::save( $fields );
				if ( $res['ok'] && $fields['on'] ) {
					wp_schedule_single_event( time() + 20, DFSMTP_Brain::HOOK_TICK, array( 'inbox' ) );
				}
				self::done( self::say( $res['message'], $res['ok'] ? 'good' : 'bad' ) );
				break;

			case 'dismiss_recovered':
				DFSMTP_Brain_Memory::dismiss_recovered();
				self::done( self::say( __( 'Fine, I will leave them. They stay in the email log, where you can send any of them yourself.', 'dadsfam-email-smtp' ), 'info' ) );
				break;

			case 'letter':
				$changes = array( 'letter' => ! empty( $args['on'] ) );
				if ( isset( $args['to'] ) ) {
					$changes['letter_to'] = sanitize_email( (string) $args['to'] );
				}
				$b = DFSMTP_Brain::update_settings( $changes );
				self::done(
					self::say(
						! empty( $b['letter'] )
							/* translators: %s: address. */
							? sprintf( __( 'The weekly letter is on: every Monday at 07:00 to %s.', 'dadsfam-email-smtp' ), '' !== $b['letter_to'] ? $b['letter_to'] : get_option( 'admin_email' ) )
							: __( 'The weekly letter is off.', 'dadsfam-email-smtp' ),
						'good'
					)
				);
				break;

			case 'letter_send':
				$to = sanitize_email( (string) ( $args['to'] ?? '' ) );
				$ok = DFSMTP_Brain_Letter::send( $to );
				self::done(
					$ok
						? self::say( __( 'Sent. It is in your inbox in a moment, and in the email log now.', 'dadsfam-email-smtp' ), 'good' )
						: self::say( __( 'The letter could not be sent: your email is not going out. Ask me "why did emails fail?"', 'dadsfam-email-smtp' ), 'bad' ),
					false
				);
				break;

			case 'send_test':
				self::done( self::test_answer( sanitize_email( (string) ( $args['to'] ?? '' ) ) ) );
				break;

			case 'resend':
				$ids  = array_slice( array_values( array_filter( array_map( 'absint', (array) ( $args['ids'] ?? array() ) ) ) ), 0, 25 );
				$sent = 0;
				$errs = array();
				foreach ( $ids as $id ) {
					$res = DFSMTP_Mailer::instance()->resend_logged( $id );
					if ( $res['ok'] ) {
						++$sent;
					} else {
						$errs[ $res['message'] ] = ( $errs[ $res['message'] ] ?? 0 ) + 1;
					}
				}
				if ( 1 === count( $ids ) ) {
					$answer = $sent
						? self::say( __( 'Sent again, and your mail server accepted it.', 'dadsfam-email-smtp' ), 'good' )
						: self::say( (string) key( $errs ), 'bad' );
				} else {
					/* translators: 1: sent, 2: tried. */
					$text = sprintf( __( '%1$d of %2$d sent again.', 'dadsfam-email-smtp' ), $sent, count( $ids ) );
					foreach ( $errs as $msg => $n ) {
						/* translators: 1: number, 2: what happened. */
						$text .= ' ' . sprintf( __( '%1$d: %2$s', 'dadsfam-email-smtp' ), $n, $msg );
					}
					$tone   = empty( $errs ) ? 'good' : ( $sent > 0 ? 'warn' : 'bad' );
					$answer = self::say( $text, $tone );
				}
				self::done( $answer );
				break;

			case 'panels':
				wp_send_json_success( array( 'panels' => self::panels() ) );
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Unknown request.', 'dadsfam-email-smtp' ) ), 400 );
		}
	}

	/**
	 * Send an answer back, with the screen's refreshed panels.
	 *
	 * @param array $answer  Answer.
	 * @param bool  $refresh Re-render the panels.
	 */
	private static function done( array $answer, bool $refresh = true ): void {
		$out = array( 'answer' => $answer );
		if ( $refresh ) {
			$out['panels'] = self::panels();
		}
		wp_send_json_success( $out );
	}

	/**
	 * A short answer.
	 *
	 * @param string $text Text.
	 * @param string $tone good|warn|bad|info.
	 * @return array
	 */
	private static function say( string $text, string $tone ): array {
		return array(
			'intent'  => 'result',
			'text'    => $text,
			'tone'    => $tone,
			'cards'   => array(),
			'actions' => array(),
			'suggest' => array(),
		);
	}

	/**
	 * A button for an answer.
	 *
	 * @param string $op    Operation.
	 * @param string $label Label.
	 * @param array  $args  Arguments.
	 * @return array
	 */
	private static function button( string $op, string $label, array $args = array() ): array {
		return array(
			'op'    => $op,
			'label' => $label,
			'args'  => $args,
		);
	}

	/**
	 * A repair's result as an answer, with its Undo.
	 *
	 * @param array $res ok, message, entry, detail.
	 * @return array
	 */
	private static function applied( array $res ): array {
		$answer = self::say( (string) $res['message'], $res['ok'] ? 'good' : 'bad' );
		if ( $res['ok'] && (int) $res['entry'] > 0 ) {
			foreach ( DFSMTP_Brain::diary() as $e ) {
				if ( (int) $e['id'] === (int) $res['entry'] && ! empty( $e['changes'] ) ) {
					$answer['cards'][]   = array(
						'type'  => 'list',
						'title' => __( 'Changed', 'dadsfam-email-smtp' ),
						'items' => array(
							array(
								'title' => DFSMTP_Brain_Answers::changes_text( (array) $e['changes'] ),
								'text'  => '',
								'tone'  => 'good',
							),
						),
					);
					$answer['actions'][] = self::button( 'undo', __( 'Undo', 'dadsfam-email-smtp' ), array( 'entry' => (int) $res['entry'] ) );
				}
			}
		}
		if ( ! $res['ok'] && ! empty( $res['detail']['tried'] ) ) {
			$rows = array();
			foreach ( array_slice( (array) $res['detail']['tried'], 0, 8 ) as $p ) {
				$rows[] = array(
					'label' => (string) ( $p['host'] ?? '' ) . ':' . (int) ( $p['port'] ?? 0 ) . ' ' . strtoupper( (string) ( $p['encryption'] ?? '' ) ),
					'value' => ! empty( $p['ok'] ) ? __( 'signed in', 'dadsfam-email-smtp' ) : (string) ( $p['stage_failed'] ?? '' ) . ': ' . wp_html_excerpt( (string) ( $p['error'] ?? '' ), 90, '…' ),
					'tone'  => ! empty( $p['ok'] ) ? 'good' : 'bad',
				);
			}
			$answer['cards'][] = array(
				'type'  => 'facts',
				'title' => __( 'What I tried', 'dadsfam-email-smtp' ),
				'items' => $rows,
			);
		}
		return $answer;
	}

	/**
	 * Send a test email and say what happened.
	 *
	 * @param string $to Recipient (defaults to you).
	 * @return array
	 */
	private static function test_answer( string $to ): array {
		if ( ! is_email( $to ) ) {
			$user = wp_get_current_user();
			$to   = $user && $user->exists() ? (string) $user->user_email : (string) get_option( 'admin_email' );
		}
		$t0  = microtime( true );
		$res = DFSMTP_Mailer::instance()->send_test_email( $to );
		$ms  = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( ! empty( $res['ok'] ) ) {
			/* translators: 1: address, 2: milliseconds. */
			$answer = self::say( sprintf( __( 'Sent to %1$s: your mail server accepted it in %2$s ms. Check the inbox (and the spam folder) in a minute.', 'dadsfam-email-smtp' ), $to, number_format_i18n( $ms ) ), 'good' );
		} else {
			$err     = (string) ( '' !== (string) ( $res['error'] ?? '' ) ? $res['error'] : ( $res['message'] ?? '' ) );
			$reading = DFSMTP_Brain_Errors::read( $err, array( 'to' => $to ) );
			/* translators: 1: address, 2: what went wrong. */
			$answer = self::say( sprintf( __( 'The test to %1$s failed: %2$s.', 'dadsfam-email-smtp' ), $to, rtrim( $reading['title'], '.' ) ) . ' ' . $reading['what'], 'bad' );
			if ( ! empty( $reading['steps'] ) ) {
				$answer['cards'][] = array(
					'type'  => 'steps',
					'title' => __( 'What to do', 'dadsfam-email-smtp' ),
					'items' => array_values( (array) $reading['steps'] ),
				);
			}
		}
		$debug = trim( html_entity_decode( (string) ( is_array( $res['debug'] ?? null ) ? implode( "\n", $res['debug'] ) : ( $res['debug'] ?? '' ) ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' !== $debug ) {
			$answer['cards'][] = array(
				'type'     => 'raw',
				'title'    => __( 'The conversation with your mail server', 'dadsfam-email-smtp' ),
				'text'     => mb_substr( $debug, 0, 6000 ),
				'collapse' => true,
			);
		}
		return $answer;
	}

	/**
	 * Clean a question, keeping what is inside angle brackets
	 * ("550 5.1.1 <bob@example.com>: user unknown").
	 *
	 * @param string $raw As sent.
	 * @return string
	 */
	private static function clean_question( string $raw ): string {
		$raw = str_replace( array( '<', '>' ), ' ', $raw );
		return mb_substr( sanitize_textarea_field( $raw ), 0, DFSMTP_Brain_Lang::MAX_LEN );
	}

	/**
	 * Sanitise a repair's arguments.
	 *
	 * @param string $op   Repair.
	 * @param array  $args As sent.
	 * @return array
	 */
	private static function repair_args( string $op, array $args ): array {
		switch ( $op ) {
			case 'suppress':
			case 'unsuppress':
				$list = array();
				foreach ( (array) ( $args['addresses'] ?? array() ) as $a ) {
					$a = sanitize_email( (string) $a );
					if ( is_email( $a ) ) {
						$list[] = strtolower( $a );
					}
				}
				return array( 'addresses' => array_slice( $list, 0, 200 ) );
			case 'dkim_selector':
				return array( 'selector' => sanitize_key( (string) ( $args['selector'] ?? '' ) ) );
			case 'connection':
				return array( 'want' => 'encrypted' === ( $args['want'] ?? '' ) ? 'encrypted' : '' );
		}
		return array();
	}

	// ── Icons ────────────────────────────────────────────────────────────────

	/**
	 * Icon paths (24×24, stroked).
	 *
	 * @return array<string,string>
	 */
	private static function icon_paths(): array {
		return array(
			'sparkle'      => '<path d="M12 3l1.8 4.9 4.9 1.8-4.9 1.8L12 16.4l-1.8-4.9-4.9-1.8 4.9-1.8z"/><path d="M19 15l.8 2.2 2.2.8-2.2.8L19 21l-.8-2.2-2.2-.8 2.2-.8z"/>',
			'shield'       => '<path d="M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
			'chat'         => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
			'rocket'       => '<path d="M5 15c-1.5 1.5-2 5-2 5s3.5-.5 5-2"/><path d="M14 4c3-1 6-1 6-1s0 3-1 6l-7 7-5-5z"/><path d="M9 11l-3-1-3 3 4 1"/><path d="M13 15l1 3-3 3-1-4"/>',
			'pause'        => '<rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/>',
			'check'        => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
			'check-circle' => '<circle cx="12" cy="12" r="9"/><path d="M8 12.5l3 3 5-6"/>',
			'alert'        => '<path d="M12 3l9.5 17h-19z"/><path d="M12 10v4"/><path d="M12 17.5v.01"/>',
			'x-circle'     => '<circle cx="12" cy="12" r="9"/><path d="M9 9l6 6M15 9l-6 6"/>',
			'info'         => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5"/><path d="M12 8v.01"/>',
			'undo'         => '<path d="M9 14L4 9l5-5"/><path d="M4 9h11a5 5 0 0 1 0 10h-3"/>',
			'refresh'      => '<path d="M20 11a8 8 0 0 0-14.3-4.9L4 8"/><path d="M4 4v4h4"/><path d="M4 13a8 8 0 0 0 14.3 4.9L20 16"/><path d="M20 20v-4h-4"/>',
			'mail'         => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/>',
			'send'         => '<path d="M21 3L10 14"/><path d="M21 3l-7 18-4-7-7-4z"/>',
			'wand'         => '<path d="M4 20L15 9"/><path d="M14 4l1 2 2 1-2 1-1 2-1-2-2-1 2-1z"/><path d="M19 11l.6 1.4L21 13l-1.4.6L19 15l-.6-1.4L17 13l1.4-.6z"/>',
			'doctor'       => '<path d="M6 3v6a5 5 0 0 0 10 0V3"/><path d="M11 14v2a4 4 0 0 0 8 0v-1"/><circle cx="19" cy="13" r="2"/>',
			'chart'        => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
			'clock'        => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'lock'         => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/>',
			'globe'        => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18 14 14 0 0 1 0-18"/>',
			'book'         => '<path d="M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3z"/><path d="M5 17a3 3 0 0 1 3-3h11"/>',
			'bulb'         => '<path d="M9 18h6M10 21h4"/><path d="M12 3a6 6 0 0 0-4 10.5c.7.7 1 1.5 1 2.5h6c0-1 .3-1.8 1-2.5A6 6 0 0 0 12 3z"/>',
			'pulse'        => '<path d="M3 12h4l2-5 4 10 2-5h6"/>',
			'copy'         => '<rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2"/>',
			'bolt'         => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>',
			'server'       => '<rect x="3" y="4" width="18" height="7" rx="2"/><rect x="3" y="13" width="18" height="7" rx="2"/><path d="M7 7.5h.01M7 16.5h.01"/>',
			'search'       => '<circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>',
			'arrow'        => '<path d="M7 17L17 7"/><path d="M8 7h9v9"/>',
			'eye'          => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
			'user'         => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
			'x'            => '<path d="M6 6l12 12M18 6L6 18"/>',
			'inbox'        => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.8 4H7.2a2 2 0 0 0-1.7 1.1z"/>',
		);
	}

	/**
	 * An icon's SVG.
	 *
	 * @param string $name Icon.
	 * @return string
	 */
	private static function icon( string $name ): string {
		$paths = self::icon_paths();
		return '<svg class="dfsb-ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? $paths['info'] ) . '</svg>';
	}

	/**
	 * Print an icon.
	 *
	 * @param string $name Icon.
	 */
	public static function the_icon( string $name ): void {
		echo wp_kses( self::icon( $name ), self::svg_kses() );
	}

	/**
	 * Icons for the script.
	 *
	 * @return array<string,string>
	 */
	private static function icons_for_script(): array {
		$out = array();
		foreach ( array_keys( self::icon_paths() ) as $name ) {
			$out[ $name ] = self::icon( $name );
		}
		return $out;
	}

	/**
	 * What an icon may contain.
	 *
	 * @return array
	 */
	private static function svg_kses(): array {
		return array(
			'svg'    => array(
				'class'           => true,
				'viewbox'         => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => array( 'd' => true ),
			'circle' => array(
				'cx' => true,
				'cy' => true,
				'r'  => true,
			),
			'rect'   => array(
				'x'      => true,
				'y'      => true,
				'width'  => true,
				'height' => true,
				'rx'     => true,
			),
		);
	}
}
