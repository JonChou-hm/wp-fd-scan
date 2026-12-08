<?php
/**
 * WooCommerce → Microinvest export: invoices and credit notes of a period as
 * Import.txt for Microinvest Делта Pro (Операции → Импорт на операции →
 * Импорт от текстов файл).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Settings;

final class MicroinvestPage {

	public const SLUG   = 'bulcom-microinvest';
	public const OPTION = 'bulcom_microinvest';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 62 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_bulcom_microinvest_download', array( $this, 'download' ) );
		add_filter( 'option_page_capability_bulcom_microinvest_group', static fn() => 'manage_woocommerce' );
	}

	public function menu(): void {
		if ( ! \BulCommerce\Settings::yes( 'microinvest_export' ) ) {
			return; // switched off in Add-ons: no menu item, no page
		}
		add_submenu_page( \BulCommerce\Admin\AdminApp::PARENT, __( 'Microinvest export', 'bulcommerce' ), __( 'Microinvest export', 'bulcommerce' ), 'manage_woocommerce', self::SLUG, array( $this, 'render' ) );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_microinvest_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
	}

	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'operation' => '2',
				'code_2000' => MicroinvestExport::DEFAULT_CODES[2000],
				'code_900'  => MicroinvestExport::DEFAULT_CODES[900],
				'code_0'    => MicroinvestExport::DEFAULT_CODES[0],
				'negative'  => 'yes',
				'split'     => 'yes',
			),
			is_array( $stored ) ? $stored : array()
		);
	}

	public static function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$code  = static fn( $value, string $default ): string => preg_match( '/^\d{1,3}$/', trim( (string) $value ) ) ? trim( (string) $value ) : $default;
		return array(
			'operation' => mb_substr( (string) preg_replace( '/[^0-9\/%\-]/', '', (string) ( $input['operation'] ?? '2' ) ), 0, 30 ) ?: '2',
			'code_2000' => $code( $input['code_2000'] ?? '', MicroinvestExport::DEFAULT_CODES[2000] ),
			'code_900'  => $code( $input['code_900'] ?? '', MicroinvestExport::DEFAULT_CODES[900] ),
			'code_0'    => $code( $input['code_0'] ?? '', MicroinvestExport::DEFAULT_CODES[0] ),
			'negative'  => \BulCommerce\Settings::ticked( $input['negative'] ?? '' ) ? 'yes' : 'no',
			'split'     => 'no' === ( $input['split'] ?? 'yes' ) ? 'no' : 'yes',
		);
	}

	/** @return array{0:string,1:string} from, to (YYYY-MM-DD); the previous month by default */
	public static function period(): array {
		$from = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$to   = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// createFromFormat rolls an impossible date forward (2026-02-31 becomes 2026-03-03) instead of
		// refusing it, and the raw text then reached the query, which matched nothing and exported an
		// empty file without a word. The parsed date has to read back as what was asked for, as the
		// archive screen already requires.
		$ok   = static function ( string $d ): bool {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
				return false;
			}
			$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $d );
			return false !== $parsed && $parsed->format( 'Y-m-d' ) === $d;
		};
		if ( ! $ok( $from ) || ! $ok( $to ) || $from > $to ) {
			$previous = current_datetime()->modify( 'first day of last month' );
			return array( $previous->format( 'Y-m-01' ), $previous->format( 'Y-m-t' ) );
		}
		return array( $from, $to );
	}

	/** @return array{content:string,lines:int,documents:int,warnings:string[]} */
	/** @param string[]|null $types invoices and/or credit notes (all when not given) */
	public static function export( string $from, string $to, ?array $types = null ): array {
		$settings  = self::settings();
		$documents = array();
		$warnings  = array();
		foreach ( ( new DocumentRepository() )->invoices_and_credit_notes_between( $from, $to ) as $document ) {
			if ( null !== $types && ! in_array( $document->type, $types, true ) ) {
				continue;
			}
			if ( ! in_array( $document->currency, array( 'EUR', 'BGN' ), true ) ) {
				$warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s is not in euro or leva and was skipped.', 'bulcommerce' ), $document->formatted_number() );
				continue;
			}
			$order       = \BulCommerce\Orders\SaleOrders::for_document( $document );
			$documents[] = array(
				'type'           => $document->type,
				'number'         => $document->number,
				'date'           => (string) ( $document->payload['issue_date'] ?? substr( $document->issued_at, 0, 10 ) ),
				'order_number'   => (string) ( $document->payload['order_number'] ?? $document->order_id ),
				'groups'         => (array) ( $document->payload['groups'] ?? array() ),
				'buyer'          => (array) ( $document->payload['buyer'] ?? array() ),
				'city'           => $order ? $order->buyer_address()['city'] : '',
				'related_number' => (string) ( $document->payload['related']['number'] ?? '' ),
				'vat_registered' => isset( $document->payload['vat_registered'] ) ? (bool) $document->payload['vat_registered'] : null,
				'vat_regime'     => (array) ( $document->payload['vat_regime'] ?? array() ),
				'lines'          => (array) ( $document->payload['lines'] ?? array() ),
			);
		}
		$years = array_unique( array_map( static fn( $d ) => substr( $d['date'], 0, 4 ), $documents ) );
		if ( count( $years ) > 1 && min( $years ) < '2026' && max( $years ) >= '2026' ) {
			$warnings[] = __( 'The period spans the change from leva to euro; import the two parts separately.', 'bulcommerce' );
		}
		$result = ( new MicroinvestExport() )->build(
			$documents,
			array(
				'operation'             => $settings['operation'],
				'codes'                 => array(
					2000 => $settings['code_2000'],
					900  => $settings['code_900'],
					0    => $settings['code_0'],
				),
				'vat_registered'        => Settings::vat_registered(),
				'negative_credit_notes' => 'yes' === $settings['negative'],
				'split_rates'           => 'no' !== $settings['split'],
			)
		);
		return array(
			'content'   => $result['content'],
			'lines'     => $result['lines'],
			'documents' => count( $documents ),
			'warnings'  => array_merge( $warnings, $result['warnings'] ),
		);
	}

	public function download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! \BulCommerce\Settings::yes( 'microinvest_export' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		check_admin_referer( 'bulcom_microinvest_download' );
		[ $from, $to ] = self::period();
		$result        = self::export( $from, $to );
		if ( 0 === $result['lines'] ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::SLUG . '&from=' . $from . '&to=' . $to ) );
			exit;
		}
		if ( function_exists( 'wc_get_logger' ) && $result['warnings'] ) {
			wc_get_logger()->info( sprintf( 'Microinvest export %s…%s: %d lines. Warnings: %s', $from, $to, $result['lines'], implode( ' | ', $result['warnings'] ) ), array( 'source' => 'bulcommerce-accounting' ) );
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=windows-1251' );
		header( 'Content-Disposition: attachment; filename="Import.txt"' );
		header( 'Content-Length: ' . strlen( $result['content'] ) );
		echo $result['content']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text file download
		exit;
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		[ $from, $to ] = self::period();
		$result        = self::export( $from, $to );
		$s             = self::settings();
		$name          = static fn( string $key ): string => self::OPTION . '[' . $key . ']';
		$now           = current_datetime();
		$previous      = $now->modify( 'first day of last month' );
		$periods       = array(
			__( 'Previous month', 'bulcommerce' ) => array( $previous->format( 'Y-m-01' ), $previous->format( 'Y-m-t' ) ),
			__( 'This month', 'bulcommerce' )     => array( $now->format( 'Y-m-01' ), $now->format( 'Y-m-d' ) ),
			__( 'This year', 'bulcommerce' )      => array( $now->format( 'Y-01-01' ), $now->format( 'Y-m-d' ) ),
		);
		\BulCommerce\Admin\AdminApp::open( self::SLUG );
		?>
			<?php settings_errors(); ?>

			<section class="bulcom-card bulcom-archive-head">
				<div class="bulcom-archive-head__main">
					<h2><?php esc_html_e( 'Microinvest export', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Invoices and credit notes of a period as Import.txt for Microinvest Delta Pro (Operations → Import operations → Import from text file). One line per VAT rate of each document.', 'bulcommerce' ); ?></p>
				</div>
				<div class="bulcom-courier__chips">
					<span class="bulcom-chip"><?php echo esc_html( Settings::vat_registered() ? __( 'VAT registered seller', 'bulcommerce' ) : __( 'Seller not registered for VAT', 'bulcommerce' ) ); ?></span>
				</div>
			</section>

			<form method="get" class="bulcom-settings-section">
				<h2><?php esc_html_e( 'Export', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'Choose the period and check what goes into the file before downloading it.', 'bulcommerce' ); ?></p>
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<div class="bulcom-fields bulcom-archive-period">
					<div class="bulcom-field">
						<label for="bulcom-mi-from"><?php esc_html_e( 'From', 'bulcommerce' ); ?></label>
						<input id="bulcom-mi-from" type="date" name="from" value="<?php echo esc_attr( $from ); ?>" required>
					</div>
					<div class="bulcom-field">
						<label for="bulcom-mi-to"><?php esc_html_e( 'To', 'bulcommerce' ); ?></label>
						<input id="bulcom-mi-to" type="date" name="to" value="<?php echo esc_attr( $to ); ?>" required>
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Quick period', 'bulcommerce' ); ?></span>
						<div class="bulcom-archive-presets">
							<?php foreach ( $periods as $label => [ $start, $end ] ) : ?>
								<button type="button" class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" data-bulcom-period="<?php echo esc_attr( $start . '|' . $end ); ?>" aria-pressed="<?php echo $from === $start && $to === $end ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
							<?php endforeach; ?>
						</div>
					</div>
				</div>

				<div class="bulcom-mi-result">
					<div class="bulcom-mi-stat"><span class="bulcom-mi-stat__value"><?php echo esc_html( (string) $result['documents'] ); ?></span><span class="bulcom-mi-stat__label"><?php esc_html_e( 'Documents', 'bulcommerce' ); ?></span></div>
					<div class="bulcom-mi-stat"><span class="bulcom-mi-stat__value"><?php echo esc_html( (string) $result['lines'] ); ?></span><span class="bulcom-mi-stat__label"><?php esc_html_e( 'Lines in the file', 'bulcommerce' ); ?></span></div>
					<p class="bulcom-muted bulcom-mi-result__note">
						<?php
						echo esc_html(
							$result['lines'] > 0
								/* translators: 1: from date, 2: to date */
								? sprintf( __( 'For %1$s - %2$s.', 'bulcommerce' ), wp_date( 'd.m.Y', (int) strtotime( $from . ' 12:00' ) ), wp_date( 'd.m.Y', (int) strtotime( $to . ' 12:00' ) ) )
								: __( 'No invoices or credit notes in this period.', 'bulcommerce' )
						);
						?>
					</p>
				</div>
				<?php foreach ( $result['warnings'] as $warning ) : ?>
					<div class="bulcom-info bulcom-info--warn"><span class="bulcom-info__icon" aria-hidden="true"><?php echo \BulCommerce\Admin\Icon::svg( 'alert', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><div><p style="margin:0"><?php echo esc_html( $warning ); ?></p></div></div>
				<?php endforeach; ?>

				<div class="bulcom-savebar">
					<button class="bulcom-btn bulcom-btn--ghost"><?php esc_html_e( 'Check', 'bulcommerce' ); ?></button>
					<?php if ( $result['lines'] > 0 ) : ?>
						<a class="bulcom-btn" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=bulcom_microinvest_download&from=' . $from . '&to=' . $to ), 'bulcom_microinvest_download' ) ); ?>"><?php echo \BulCommerce\Admin\Icon::svg( 'download', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'Download Import.txt', 'bulcommerce' ); ?></a>
					<?php endif; ?>
				</div>
			</form>

			<form method="post" action="options.php" class="bulcom-settings-section bulcom-mi-settings">
				<h2><?php esc_html_e( 'Settings', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'How the documents are written in the file. Agree the values with your accountant.', 'bulcommerce' ); ?></p>
				<?php settings_fields( 'bulcom_microinvest_group' ); ?>
				<div class="bulcom-fields">
					<div class="bulcom-field bulcom-field--wide">
						<label for="bulcom-mi-op"><?php esc_html_e( 'Operation type or accounts', 'bulcommerce' ); ?></label>
						<input id="bulcom-mi-op" type="text" name="<?php echo esc_attr( $name( 'operation' ) ); ?>" value="<?php echo esc_attr( $s['operation'] ); ?>" placeholder="2" autocomplete="off">
						<span class="bulcom-muted"><?php esc_html_e( '2 = sale of goods, 5 = invoicing of services (accounts chosen in Microinvest when importing), or an account pair such as 411-702% (the % separates VAT to 453/2). Ask your accountant.', 'bulcommerce' ); ?></span>
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'VAT operation codes', 'bulcommerce' ); ?></span>
						<div class="bulcom-mi-codes">
							<?php foreach ( array( 'code_2000' => '20%', 'code_900' => '9%', 'code_0' => '0%' ) as $key => $rate ) : ?>
								<label class="bulcom-mi-code"><span><?php echo esc_html( $rate ); ?></span><input type="text" inputmode="numeric" maxlength="3" name="<?php echo esc_attr( $name( $key ) ); ?>" value="<?php echo esc_attr( $s[ $key ] ); ?>"></label>
							<?php endforeach; ?>
						</div>
						<span class="bulcom-muted"><?php esc_html_e( 'Field 6 of the Microinvest file. Defaults: 16 (taxable supplies at 20%), 20 (taxable supplies at the reduced rate), 21 (0%). Sellers not registered for VAT get 26 (exempt). Check the codes your Microinvest version expects.', 'bulcommerce' ); ?></span>
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Documents with several VAT rates', 'bulcommerce' ); ?></span>
						<div class="bulcom-radio-cards">
							<?php foreach ( array( 'yes' => __( 'one line per VAT rate (same document number)', 'bulcommerce' ), 'no' => __( 'one line per document with the code of its main rate', 'bulcommerce' ) ) as $value => $label ) : ?>
								<label class="bulcom-radio-card"><input type="radio" name="<?php echo esc_attr( $name( 'split' ) ); ?>" value="<?php echo esc_attr( $value ); ?>" <?php checked( $value, $s['split'] ); ?>><span><?php echo esc_html( $label ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<span class="bulcom-muted"><?php esc_html_e( 'The Microinvest specification has one VAT code per line. Try a test import and keep the option your Microinvest accepts.', 'bulcommerce' ); ?></span>
					</div>
				</div>
				<div class="bulcom-toggles">
					<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title"><?php esc_html_e( 'Export credit note amounts as negative numbers', 'bulcommerce' ); ?></span><span class="bulcom-toggle__help"><?php esc_html_e( 'Off: credit notes are written with positive amounts, like the invoices they correct.', 'bulcommerce' ); ?></span></span><input type="checkbox" class="bulcom-switch" name="<?php echo esc_attr( $name( 'negative' ) ); ?>" value="yes" <?php checked( 'yes', $s['negative'] ); ?>></label>
				</div>
				<div class="bulcom-savebar">
					<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
				</div>
			</form>
		<?php
		wp_print_inline_script_tag( "(function(){var f=document.getElementById('bulcom-mi-from'),t=document.getElementById('bulcom-mi-to');if(!f||!t){return;}var b=document.querySelectorAll('[data-bulcom-period]');function mark(){b.forEach(function(x){var p=x.getAttribute('data-bulcom-period').split('|');x.setAttribute('aria-pressed',p[0]===f.value&&p[1]===t.value?'true':'false');});}b.forEach(function(x){x.addEventListener('click',function(){var p=x.getAttribute('data-bulcom-period').split('|');f.value=p[0];t.value=p[1];mark();f.form.submit();});});f.addEventListener('change',mark);t.addEventListener('change',mark);})();" );
		\BulCommerce\Admin\AdminApp::close();
	}
}
