<?php
/**
 * WooCommerce → NRA audit file: settings, monthly check and XML download.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Nra\AuditCollector;
use BulCommerce\Nra\AuditHistory;
use BulCommerce\Nra\AuditSettings;
use BulCommerce\Vat\Money;

final class NraAuditPage {

	public const SLUG = 'bulcom-nra-audit';

	/** Day of the following month by which the file is submitted. */
	public const DEADLINE_DAY = 15;

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 62 );
		add_action( 'admin_init', array( $this, 'remind' ) );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_bulcom_nra_download', array( $this, 'download' ) );
		add_filter( 'option_page_capability_bulcom_nra_group', static fn() => 'manage_woocommerce' );
	}

	public function menu(): void {
		if ( ! \BulCommerce\Settings::yes( 'nra_audit' ) ) {
			return; // switched off in Add-ons: no menu item, no page
		}
		add_submenu_page( AdminApp::PARENT, __( 'NRA audit file', 'bulcommerce' ), __( 'NRA audit file', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_nra_group',
			AuditSettings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( AuditSettings::class, 'sanitize' ),
			)
		);
	}

	/** @return array{0:int,1:int} year, month from the request; the previous month by default */
	private function period(): array {
		$value = sanitize_text_field( wp_unslash( $_GET['month'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( preg_match( '/^(\d{4})-(\d{2})$/', $value, $m ) && (int) $m[2] >= 1 && (int) $m[2] <= 12 ) {
			return array( (int) $m[1], (int) $m[2] );
		}
		$previous = current_datetime()->modify( 'first day of last month' );
		return array( (int) $previous->format( 'Y' ), (int) $previous->format( 'n' ) );
	}

	/** Months to offer as quick choices: the last six, newest first. @return array<int,array{0:int,1:int}> */
	private function recent_months(): array {
		$out   = array();
		$first = current_datetime()->modify( 'first day of this month' );
		for ( $i = 1; $i <= 6; $i++ ) {
			$month = $first->modify( '-' . $i . ' month' );
			$out[] = array( (int) $month->format( 'Y' ), (int) $month->format( 'n' ) );
		}
		return $out;
	}

	/**
	 * Where a month stands against the submission deadline.
	 *
	 * @return array{deadline:string,state:string,days:int} state: open (the month is not over),
	 *         due, overdue or downloaded
	 */
	public static function deadline( int $year, int $month, bool $downloaded ): array {
		$first    = current_datetime()->setDate( $year, $month, 1 )->setTime( 0, 0 );
		$next     = $first->modify( '+1 month' );
		$deadline = $next->setDate( (int) $next->format( 'Y' ), (int) $next->format( 'n' ), self::DEADLINE_DAY )->setTime( 23, 59, 59 );
		$now      = current_datetime();
		$days     = (int) $now->diff( $deadline )->format( '%r%a' );
		if ( $downloaded ) {
			$state = 'downloaded';
		} elseif ( $now < $next ) {
			$state = 'open';
		} else {
			$state = $now > $deadline ? 'overdue' : 'due';
		}
		return array(
			'deadline' => $deadline->format( 'Y-m-d' ),
			'state'    => $state,
			'days'     => $days,
		);
	}

	/** A date as it is written in Bulgaria: 15.09.2026. */
	private static function human_date( string $ymd ): string {
		return implode( '.', array_reverse( explode( '-', $ymd ) ) );
	}

	/** Reminds the merchant about a month that is over and not downloaded yet: once while it is due, once when it is late. */
	public function remind(): void {
		if ( ! \BulCommerce\Settings::yes( 'nra_audit' ) || ! current_user_can( 'manage_woocommerce' ) || '' === trim( (string) AuditSettings::all()['e_shop_n'] ) ) {
			return;
		}
		// The last three months, so one that slipped by is not forgotten.
		for ( $back = 1; $back <= 3; $back++ ) {
			$month = current_datetime()->modify( 'first day of this month' )->modify( '-' . $back . ' month' );
			$this->remind_about( (int) $month->format( 'Y' ), (int) $month->format( 'n' ) );
		}
	}

	private function remind_about( int $year, int $month ): void {
		$state = self::deadline( $year, $month, (bool) AuditHistory::get( $year, $month ) );
		if ( 'due' !== $state['state'] && 'overdue' !== $state['state'] ) {
			return;
		}
		\BulCommerce\Support\Alerts::raise_once(
			'nra_due_' . sprintf( '%04d-%02d', $year, $month ) . ( 'overdue' === $state['state'] ? ':late' : '' ),
			'overdue' === $state['state']
				? sprintf(
					/* translators: 1: month, 2: deadline date */
					__( 'The NRA audit file for %1$s has not been downloaded; its deadline was %2$s. Open BulCommerce → NRA audit file.', 'bulcommerce' ),
					sprintf( '%02d.%04d', $month, $year ),
					self::human_date( $state['deadline'] )
				)
				: sprintf(
					/* translators: 1: month, 2: deadline date */
					__( 'The NRA audit file for %1$s is due by %2$s. Open BulCommerce → NRA audit file to check and download it.', 'bulcommerce' ),
					sprintf( '%02d.%04d', $month, $year ),
					self::human_date( $state['deadline'] )
				),
			// One alert per month and state: a daily reminder would push the merchant's other alerts out of the list.
			90 * DAY_IN_SECONDS
		);
	}

	/**
	 * Settings a month is built with: the payment mapping it was downloaded with, unless the
	 * merchant asked for the current one, and the shop's own particulars always as they are now.
	 *
	 * The line between the two is the whole of this, and it was learned from a merchant whose
	 * file the NRA kept refusing. How a payment is reported belongs to the month: a month filed
	 * with one mapping must report its payments the same way when it is built again, or the
	 * figures of a file already submitted change under the merchant's feet.
	 *
	 * Who the shop is does not belong to the month. The number, the web address and the kind of
	 * shop are what stands in the declaration of Appendix 33, and the NRA checks the file against
	 * it: wrong there, they were wrong in every month, and the file comes back refused. Freezing
	 * them meant that the one repair that could help - correcting the field and filing again -
	 * was the one repair that did nothing, which is how a merchant ends up typing the same
	 * correction three times and watching the same address come out of the file.
	 *
	 * @return array{settings:array,history:?array,current:bool}
	 */
	private function settings_for( int $year, int $month ): array {
		$history = AuditHistory::get( $year, $month );
		$now     = AuditSettings::all();
		$current = ! $history || 'current' === sanitize_key( wp_unslash( $_GET['settings'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $current ) {
			return array( 'settings' => $now, 'history' => $history, 'current' => true );
		}
		$settings                 = $now;
		$settings['gateways']     = (array) ( $history['settings']['gateways'] ?? array() );
		$settings['cod_couriers'] = (array) ( $history['settings']['cod_couriers'] ?? array() );
		return array( 'settings' => $settings, 'history' => $history, 'current' => false );
	}

	private function month_url( int $year, int $month, bool $current, string $action = '' ): string {
		$args = array( 'month' => sprintf( '%04d-%02d', $year, $month ) );
		if ( $current ) {
			$args['settings'] = 'current';
		}
		if ( '' === $action ) {
			return add_query_arg( $args + array( 'page' => self::SLUG ), admin_url( 'admin.php' ) );
		}
		return wp_nonce_url( add_query_arg( $args + array( 'action' => $action ), admin_url( 'admin-post.php' ) ), $action );
	}

	public function download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! \BulCommerce\Settings::yes( 'nra_audit' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		check_admin_referer( 'bulcom_nra_download' );
		[ $year, $month ] = $this->period();
		$used             = $this->settings_for( $year, $month );
		$settings         = $used['settings'];
		$result           = ( new AuditCollector() )->build( $year, $month, $settings );
		if ( ! $result->ok() ) {
			wp_safe_redirect( $this->month_url( $year, $month, $used['current'] ) );
			exit;
		}
		AuditHistory::record( $year, $month, $settings, $result, get_current_user_id() );
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->info(
				sprintf( 'NRA audit file %04d-%02d downloaded by user %d: %d orders, %d refunds.%s', $year, $month, get_current_user_id(), $result->summary['orders'], $result->summary['refunds'], $result->warnings ? ' Warnings: ' . implode( ' | ', $result->warnings ) : '' ),
				array( 'source' => 'bulcommerce-nra' )
			);
		}
		nocache_headers();
		header( 'Content-Type: application/xml; charset=windows-1251' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( sprintf( 'audit_%s_%04d_%02d.xml', $settings['e_shop_n'] ?: 'eshop', $year, $month ) ) . '"' );
		header( 'Content-Length: ' . strlen( $result->xml ) );
		echo $result->xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML file download
		exit;
	}

	/** @return array<string,string> gateway id => title, enabled gateways and the ones already configured */
	private function gateways( array $settings ): array {
		$out = array();
		if ( function_exists( 'WC' ) && WC()->payment_gateways() ) {
			foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
				if ( 'yes' === $gateway->enabled || isset( $settings['gateways'][ $id ] ) ) {
					$out[ (string) $id ] = wp_strip_all_tags( (string) ( $gateway->get_method_title() ?: $gateway->get_title() ) );
				}
			}
		}
		if ( \BulCommerce\Store::has_fluent() ) {
			foreach ( \BulCommerce\FluentCart\Payments::gateways() as $id => $title ) {
				$out[ (string) $id ] = $title;
			}
		}
		// Configured earlier for a gateway that is no longer active: keep it editable.
		foreach ( array_keys( (array) $settings['gateways'] ) as $id ) {
			$out[ (string) $id ] ??= (string) $id;
		}
		return $out;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings         = AuditSettings::all();
		[ $year, $month ] = $this->period();
		$used             = $this->settings_for( $year, $month );
		$result           = ( new AuditCollector() )->build( $year, $month, $used['settings'] );
		$history          = $used['history'];
		$state            = self::deadline( $year, $month, (bool) $history );
		$name             = static fn( string $key ): string => AuditSettings::OPTION . '[' . $key . ']';
		$label            = static fn( int $y, int $m ): string => sprintf( '%02d.%04d', $m, $y );
		$stat             = static function ( string $value, string $text ): void {
			printf( '<div class="bulcom-mi-stat"><span class="bulcom-mi-stat__value">%1$s</span><span class="bulcom-mi-stat__label">%2$s</span></div>', esc_html( $value ), esc_html( $text ) );
		};
		$ready            = $this->readiness( $settings, $result );
		?>
		<?php AdminApp::open( self::SLUG ); ?>
		<section class="bulcom-card bulcom-archive-head">
			<div class="bulcom-archive-head__main">
				<h2><?php esc_html_e( 'NRA audit file', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'Standardised audit file under Ordinance N-18, Appendix 38, for e-shops using the alternative regime for card payments. Submit it through the NRA e-services portal by the 15th of the following month.', 'bulcommerce' ); ?></p>
			</div>
			<div class="bulcom-courier__chips">
				<span class="bulcom-chip <?php echo '' !== trim( $settings['e_shop_n'] ) ? 'bulcom-chip--ok' : 'bulcom-chip--warn'; ?>">
					<?php echo esc_html( '' !== trim( $settings['e_shop_n'] ) ? sprintf( /* translators: %s: number */ __( 'E-shop no. %s', 'bulcommerce' ), $settings['e_shop_n'] ) : __( 'No e-shop number', 'bulcommerce' ) ); ?>
				</span>
				<span class="bulcom-chip <?php echo 'overdue' === $state['state'] ? 'bulcom-chip--warn' : ( 'downloaded' === $state['state'] ? 'bulcom-chip--ok' : '' ); ?>">
					<?php
					echo esc_html(
						match ( $state['state'] ) {
							'downloaded' => sprintf( /* translators: %s: month */ __( '%s: downloaded', 'bulcommerce' ), $label( $year, $month ) ),
							'open'       => sprintf( /* translators: %s: month */ __( '%s: the month is not over yet', 'bulcommerce' ), $label( $year, $month ) ),
							'overdue'    => sprintf( /* translators: 1: month, 2: date */ __( '%1$s: the deadline (%2$s) has passed', 'bulcommerce' ), $label( $year, $month ), self::human_date( $state['deadline'] ) ),
							default      => sprintf( /* translators: 1: month, 2: days */ _n( '%1$s: %2$d day until the deadline', '%1$s: %2$d days until the deadline', max( 0, $state['days'] ), 'bulcommerce' ), $label( $year, $month ), max( 0, $state['days'] ) ),
						}
					);
					?>
				</span>
			</div>
		</section>

		<?php settings_errors(); ?>

		<section class="bulcom-card">
			<form method="get" class="bulcom-settings-section">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<h2><?php esc_html_e( 'The month and what goes in it', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'One file per calendar month, with the orders delivered in it and the refunds made in it.', 'bulcommerce' ); ?></p>
				<div class="bulcom-fields bulcom-archive-period">
					<div class="bulcom-field">
						<label for="bulcom-nra-month"><?php esc_html_e( 'Month', 'bulcommerce' ); ?></label>
						<input type="month" id="bulcom-nra-month" name="month" value="<?php echo esc_attr( sprintf( '%04d-%02d', $year, $month ) ); ?>">
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Recent months', 'bulcommerce' ); ?></span>
						<div class="bulcom-archive-presets">
							<?php foreach ( $this->recent_months() as [ $ry, $rm ] ) : ?>
								<?php $done = (bool) AuditHistory::get( $ry, $rm ); ?>
								<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="<?php echo esc_url( $this->month_url( $ry, $rm, false ) ); ?>" aria-pressed="<?php echo $ry === $year && $rm === $month ? 'true' : 'false'; ?>">
									<?php echo esc_html( $label( $ry, $rm ) ); ?>
									<span class="bulcom-badge <?php echo $done ? 'bulcom-badge--green' : 'bulcom-badge--amber'; ?>"><?php echo esc_html( $done ? __( 'downloaded', 'bulcommerce' ) : __( 'not yet', 'bulcommerce' ) ); ?></span>
								</a>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<?php // An unentitled copy answers with no summary at all, and reading its keys is five PHP warnings on the screen. ?>
				<?php if ( $result->summary ) : ?>
				<div class="bulcom-mi-result">
					<?php
					$stat( (string) $result->summary['orders'], __( 'Orders', 'bulcommerce' ) );
					$stat( Money::format( $result->summary['gross_minor'] ), __( 'Total with VAT', 'bulcommerce' ) );
					$stat( Money::format( $result->summary['vat_minor'] ), __( 'VAT', 'bulcommerce' ) );
					$stat( (string) $result->summary['refunds'], __( 'Refunds', 'bulcommerce' ) );
					$stat( Money::format( $result->summary['refund_minor'] ), __( 'Refunded', 'bulcommerce' ) );
					?>
				</div>
				<?php endif; ?>

				<?php if ( $history ) : ?>
					<?php
					$bulcom_user    = get_userdata( (int) $history['user'] );
					$bulcom_changed = $result->ok() && AuditHistory::fingerprint( $result->xml ) !== $history['fingerprint'];
					?>
					<div class="bulcom-info"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'check', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><div>
						<p style="margin:0">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: date and time, 2: user name */
									__( 'This month was downloaded on %1$s by %2$s.', 'bulcommerce' ),
									$history['at'],
									$bulcom_user ? $bulcom_user->display_name : '#' . (int) $history['user']
								)
							);
							echo ' ';
							if ( $used['current'] ) {
								esc_html_e( 'The figures above are from the current settings.', 'bulcommerce' );
							} elseif ( ! AuditHistory::same_settings( $history['settings'], $settings ) ) {
								esc_html_e( 'The payment methods have been set up differently since then; the file is still built with the setup used for that download, so it reports payments the same way. The e-shop number and the web address are always taken as they are set now.', 'bulcommerce' );
								echo ' <a href="' . esc_url( $this->month_url( $year, $month, true ) ) . '">' . esc_html__( 'Build with the current settings', 'bulcommerce' ) . '</a>';
							} elseif ( ! $result->ok() ) {
								esc_html_e( 'The file is built with the payment setup used for that download. If the errors are about settings (for example a payment method added since then), set it up below and build the file with the current settings.', 'bulcommerce' );
								echo ' <a href="' . esc_url( $this->month_url( $year, $month, true ) ) . '">' . esc_html__( 'Build with the current settings', 'bulcommerce' ) . '</a>';
							}
							?>
						</p>
					</div></div>
					<?php if ( $bulcom_changed ) : ?>
						<div class="bulcom-info bulcom-info--warn"><span class="bulcom-info__icon" aria-hidden="true"><?php echo Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><div><p style="margin:0"><?php esc_html_e( 'The file differs from the one downloaded then (for example documents issued later for this month, or other settings). If the earlier file was submitted, a corrective file may be needed.', 'bulcommerce' ); ?></p></div></div>
					<?php endif; ?>
				<?php endif; ?>

				<?php foreach ( $result->errors as $error ) : ?>
					<div class="bulcom-info bulcom-info--warn"><span class="bulcom-info__icon" aria-hidden="true"><?php echo Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><div><p style="margin:0"><?php echo esc_html( $error ); ?></p></div></div>
				<?php endforeach; ?>
				<?php foreach ( $result->warnings as $warning ) : ?>
					<div class="bulcom-info"><span class="bulcom-chip-icon bulcom-chip-icon--amber" aria-hidden="true"><?php echo Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><div><p style="margin:0"><?php echo esc_html( $warning ); ?></p></div></div>
				<?php endforeach; ?>

				<div class="bulcom-savebar">
					<button class="bulcom-btn bulcom-btn--ghost"><?php esc_html_e( 'Check', 'bulcommerce' ); ?></button>
					<?php if ( $result->ok() ) : ?>
						<a class="bulcom-btn" href="<?php echo esc_url( $this->month_url( $year, $month, $used['current'] && (bool) $history, 'bulcom_nra_download' ) ); ?>"><?php echo Icon::svg( 'download', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'Download XML', 'bulcommerce' ); ?></a>
					<?php endif; ?>
				</div>
			</form>

			<section class="bulcom-settings-section">
				<h2><?php esc_html_e( 'Readiness', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'What the NRA file needs before it can be submitted without questions.', 'bulcommerce' ); ?></p>
				<ul class="bulcom-checklist">
					<?php foreach ( $ready as $check ) : ?>
						<li class="bulcom-checklist__item bulcom-checklist__item--<?php echo esc_attr( $check['state'] ); ?>">
							<span class="bulcom-chip-icon <?php echo 'ok' === $check['state'] ? 'bulcom-chip-icon--green' : ( 'warn' === $check['state'] ? 'bulcom-chip-icon--amber' : 'bulcom-chip-icon--grey' ); ?>" aria-hidden="true"><?php echo Icon::svg( 'ok' === $check['state'] ? 'check' : 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span>
							<span><strong><?php echo esc_html( $check['title'] ); ?></strong><br><span class="bulcom-muted"><?php echo esc_html( $check['text'] ); ?></span></span>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>

			<?php if ( AuditHistory::all() ) : ?>
				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Downloaded months', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Every month downloaded from here, with the settings it was built with. Open a month to check or download it again.', 'bulcommerce' ); ?></p>
					<div class="bulcom-nra-history">
						<?php foreach ( AuditHistory::all() as $key => $entry ) : ?>
							<?php
							[ $hy, $hm ]  = array_map( 'intval', explode( '-', (string) $key ) );
							$entry_user   = get_userdata( (int) $entry['user'] );
							$same         = AuditHistory::same_settings( $entry['settings'], $settings );
							?>
							<div class="bulcom-nra-history__row">
								<span class="bulcom-nra-history__month"><?php echo esc_html( $label( $hy, $hm ) ); ?></span>
								<span class="bulcom-muted"><?php echo esc_html( sprintf( /* translators: 1: orders, 2: refunds */ __( '%1$d orders, %2$d refunds', 'bulcommerce' ), (int) $entry['orders'], (int) $entry['refunds'] ) ); ?></span>
								<span class="bulcom-muted"><?php echo esc_html( $entry['at'] . ' · ' . ( $entry_user ? $entry_user->display_name : '#' . (int) $entry['user'] ) ); ?></span>
								<span class="bulcom-badge <?php echo $same ? 'bulcom-badge--green' : 'bulcom-badge--amber'; ?>"><?php echo esc_html( $same ? __( 'same payment setup', 'bulcommerce' ) : __( 'payment setup changed since', 'bulcommerce' ) ); ?></span>
								<a class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" href="<?php echo esc_url( $this->month_url( $hy, $hm, false ) ); ?>"><?php esc_html_e( 'Open', 'bulcommerce' ); ?></a>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'bulcom_nra_group' ); ?>
				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'The e-shop at the NRA', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'As it is registered with the declaration of Appendix 33.', 'bulcommerce' ); ?></p>
					<div class="bulcom-fields">
						<div class="bulcom-field">
							<label for="bulcom-nra-shop"><?php esc_html_e( 'Unique e-shop number (NRA)', 'bulcommerce' ); ?></label>
							<input id="bulcom-nra-shop" type="text" name="<?php echo esc_attr( $name( 'e_shop_n' ) ); ?>" value="<?php echo esc_attr( $settings['e_shop_n'] ); ?>" placeholder="RF0000000">
							<span class="bulcom-muted"><?php esc_html_e( 'Issued by the NRA when the e-shop was registered. It also goes into the QR code of documents under Ordinance N-18.', 'bulcommerce' ); ?></span>
						</div>
						<div class="bulcom-field">
							<label for="bulcom-nra-domain"><?php esc_html_e( 'Web address of the e-shop', 'bulcommerce' ); ?></label>
							<input id="bulcom-nra-domain" type="text" name="<?php echo esc_attr( $name( 'domain_name' ) ); ?>" value="<?php echo esc_attr( $settings['domain_name'] ); ?>">
						</div>
						<div class="bulcom-field">
							<label for="bulcom-nra-type"><?php esc_html_e( 'The shop runs on', 'bulcommerce' ); ?></label>
							<select id="bulcom-nra-type" name="<?php echo esc_attr( $name( 'e_shop_type' ) ); ?>">
								<option value="1" <?php selected( '1', $settings['e_shop_type'] ); ?>><?php esc_html_e( 'its own or rented domain', 'bulcommerce' ); ?></option>
								<option value="2" <?php selected( '2', $settings['e_shop_type'] ); ?>><?php esc_html_e( 'an online platform', 'bulcommerce' ); ?></option>
							</select>
						</div>
					</div>
				</section>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Payment methods', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Card payments: choose "virtual POS" when the POS is linked directly to your account (enter its number), or "payment service provider" (enter the provider\'s EIK or VAT number and name).', 'bulcommerce' ); ?></p>
					<div class="bulcom-nra-gateways">
						<?php foreach ( $this->gateways( $settings ) as $id => $title ) : ?>
							<?php
							$row   = is_array( $settings['gateways'][ $id ] ?? null ) ? $settings['gateways'][ $id ] : array();
							$codes = AuditSettings::gateway( $id, $settings );
							$field = static fn( string $key ): string => AuditSettings::OPTION . '[gateways][' . $id . '][' . $key . ']';
							$card  = $codes && in_array( $codes['paym'], \BulCommerce\Documents\N18Document::CARD_PAYMENTS, true );
							?>
							<div class="bulcom-nra-gateway">
								<div class="bulcom-nra-gateway__head">
									<span class="bulcom-nra-gateway__name"><?php echo esc_html( $title ); ?> <code><?php echo esc_html( $id ); ?></code></span>
									<span class="bulcom-badge <?php echo $codes ? ( $card ? 'bulcom-badge--blue' : 'bulcom-badge--green' ) : 'bulcom-badge--amber'; ?>">
										<?php echo esc_html( $codes ? ( $card ? __( 'card payment', 'bulcommerce' ) : __( 'set up', 'bulcommerce' ) ) : __( 'needs a payment type', 'bulcommerce' ) ); ?>
									</span>
								</div>
								<div class="bulcom-fields">
									<div class="bulcom-field">
										<label for="bulcom-nra-paym-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Payment type', 'bulcommerce' ); ?></label>
										<select id="bulcom-nra-paym-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field( 'paym' ) ); ?>">
											<option value="0"><?php echo esc_html( $codes ? __( '- default -', 'bulcommerce' ) : __( '- choose -', 'bulcommerce' ) ); ?></option>
											<?php foreach ( AuditSettings::payment_types() as $code => $code_label ) : ?>
												<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) ( $row['paym'] ?? 0 ), $code ); ?>><?php echo esc_html( $code_label ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="bulcom-field">
										<label for="bulcom-nra-rpaym-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Refunds are paid', 'bulcommerce' ); ?></label>
										<select id="bulcom-nra-rpaym-<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $field( 'r_paym' ) ); ?>">
											<option value="0"><?php esc_html_e( '- default -', 'bulcommerce' ); ?></option>
											<?php foreach ( AuditSettings::refund_types() as $code => $code_label ) : ?>
												<option value="<?php echo esc_attr( (string) $code ); ?>" <?php selected( (int) ( $row['r_paym'] ?? 0 ), $code ); ?>><?php echo esc_html( $code_label ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="bulcom-field">
										<label for="bulcom-nra-pos-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Virtual POS number', 'bulcommerce' ); ?></label>
										<input id="bulcom-nra-pos-<?php echo esc_attr( $id ); ?>" type="text" name="<?php echo esc_attr( $field( 'pos_n' ) ); ?>" value="<?php echo esc_attr( (string) ( $row['pos_n'] ?? '' ) ); ?>">
									</div>
									<div class="bulcom-field">
										<label for="bulcom-nra-proc-<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Payment service provider', 'bulcommerce' ); ?></label>
										<input id="bulcom-nra-proc-<?php echo esc_attr( $id ); ?>" type="text" name="<?php echo esc_attr( $field( 'proc_id' ) ); ?>" value="<?php echo esc_attr( (string) ( $row['proc_id'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'EIK and name', 'bulcommerce' ); ?>">
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
					<?php $couriers = \BulCommerce\Shipping\CourierProfiles::enabled(); ?>
					<?php if ( $couriers ) : ?>
						<h3 style="margin:18px 0 6px;font-size:14px"><?php esc_html_e( 'Cash on delivery by courier', 'bulcommerce' ); ?></h3>
						<p class="bulcom-muted"><?php esc_html_e( 'The payment code follows the service in your courier contract, not the courier. Cash on delivery paid out as a postal money transfer (ППП) by a licensed postal operator is code 3. A sale recorded with a fiscal receipt is code 6. Speedy follows its "cash on delivery payout" setting unless chosen here.', 'bulcommerce' ); ?></p>
						<div class="bulcom-fields">
							<?php foreach ( $couriers as $courier_id => $profile ) : ?>
								<?php $chosen = (int) ( $settings['cod_couriers'][ $courier_id ] ?? 0 ); ?>
								<div class="bulcom-field">
									<label for="bulcom-nra-cod-<?php echo esc_attr( $courier_id ); ?>"><?php echo esc_html( $profile->name() ); ?></label>
									<select id="bulcom-nra-cod-<?php echo esc_attr( $courier_id ); ?>" name="<?php echo esc_attr( AuditSettings::OPTION . '[cod_couriers][' . $courier_id . ']' ); ?>">
										<option value="0"><?php echo esc_html( sprintf( /* translators: %s: code chosen by default */ __( '- default (%s) -', 'bulcommerce' ), 3 === AuditSettings::cod_code( $courier_id, array( 'cod_couriers' => array() ) ) ? __( 'postal money transfer', 'bulcommerce' ) : __( 'fiscal receipt', 'bulcommerce' ) ) ); ?></option>
										<option value="3" <?php selected( $chosen, 3 ); ?>><?php esc_html_e( '3 - postal money transfer (ППП)', 'bulcommerce' ); ?></option>
										<option value="6" <?php selected( $chosen, 6 ); ?>><?php esc_html_e( '6 - recorded with a fiscal receipt', 'bulcommerce' ); ?></option>
									</select>
								</div>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>
				</section>

				<div class="bulcom-savebar">
					<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
				</div>
			</form>
		</section>
		<?php AdminApp::close(); ?>
		<?php
	}

	/**
	 * Checks shown under "Readiness".
	 *
	 * @return array<int,array{state:string,title:string,text:string}>
	 */
	private function readiness( array $settings, \BulCommerce\Nra\AuditResult $result ): array {
		$checks   = array();
		$e_shop   = trim( (string) $settings['e_shop_n'] );
		$checks[] = array(
			'state' => '' !== $e_shop ? 'ok' : 'warn',
			'title' => __( 'E-shop number from the NRA', 'bulcommerce' ),
			'text'  => '' !== $e_shop ? $e_shop : __( 'Without it the file cannot be built and documents under Ordinance N-18 carry no QR code.', 'bulcommerce' ),
		);

		$gateways = $this->gateways( $settings );
		$missing  = array();
		$cards    = 0;
		foreach ( array_keys( $gateways ) as $id ) {
			$codes = AuditSettings::gateway( (string) $id, $settings );
			if ( ! $codes ) {
				$missing[] = $gateways[ $id ];
			} elseif ( in_array( $codes['paym'], \BulCommerce\Documents\N18Document::CARD_PAYMENTS, true ) ) {
				++$cards;
			}
		}
		$checks[] = array(
			'state' => $missing ? 'warn' : 'ok',
			'title' => __( 'Payment methods with a payment type', 'bulcommerce' ),
			'text'  => $missing
				? sprintf( /* translators: %s: list of payment methods */ __( 'Choose a payment type for: %s.', 'bulcommerce' ), implode( ', ', $missing ) )
				: sprintf( /* translators: 1: methods, 2: card methods */ __( '%1$d methods set up, %2$d of them card payments.', 'bulcommerce' ), count( $gateways ), $cards ),
		);

		$n18      = \BulCommerce\Settings::yes( 'n18_documents' );
		$checks[] = array(
			'state' => $n18 || 0 === $cards ? 'ok' : 'warn',
			'title' => __( 'Documents under Ordinance N-18 for card payments', 'bulcommerce' ),
			'text'  => match ( true ) {
				$n18        => __( 'On: sales documents and invoices of card payments carry the transaction reference, the tax groups and the QR code.', 'bulcommerce' ),
				0 === $cards => __( 'No payment method is set up as a card payment, so these documents are not needed.', 'bulcommerce' ),
				default     => __( 'Off, although card payments are set up. Turn it on in Settings → Invoices and documents.', 'bulcommerce' ),
			},
		);

		$checks[] = array(
			'state' => $result->ok() ? ( $result->warnings ? 'warn' : 'ok' ) : 'warn',
			'title' => __( 'The file of the chosen month', 'bulcommerce' ),
			'text'  => $result->ok()
				? ( $result->warnings
					? sprintf( /* translators: %d: number of warnings */ _n( 'Can be downloaded, with %d warning to read.', 'Can be downloaded, with %d warnings to read.', count( $result->warnings ), 'bulcommerce' ), count( $result->warnings ) )
					: __( 'Ready to download and submit.', 'bulcommerce' ) )
				: implode( ' ', $result->errors ),
		);
		return $checks;
	}
}
