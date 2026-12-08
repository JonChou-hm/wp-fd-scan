<?php
/**
 * WooCommerce → BG archive: ZIP download of the documents of a period and the
 * monthly e-mail to the accountant.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Accounting;

use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Vat\Money;
use BulCommerce\Documents\DocumentType;

final class ArchivePage {

	public const SLUG = 'bulcom-archive';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 64 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_bulcom_archive_download', array( $this, 'download' ) );
		add_action( 'admin_post_bulcom_accountant_send', array( $this, 'send_now' ) );
		add_filter( 'option_page_capability_bulcom_accountant_group', static fn() => 'manage_woocommerce' );
	}

	public function menu(): void {
		add_submenu_page( \BulCommerce\Admin\AdminApp::PARENT, __( 'Document archive', 'bulcommerce' ), __( 'Document archive', 'bulcommerce' ), 'manage_woocommerce', self::SLUG, array( $this, 'render' ) );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_accountant_group',
			AccountantDigest::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( AccountantDigest::class, 'sanitize' ),
			)
		);
	}

	/** @return array{0:string,1:string,2:string[]} from, to, types */
	private function request(): array {
		$previous = current_datetime()->modify( 'first day of last month' );
		// A real calendar date (not just the right shape): "2026-13-45" matches a loose regex but yields an
		// invalid SQL literal and a silently empty archive, so validate it the way the Microinvest page does.
		$date     = static function ( string $key, string $default ): string {
			$raw = (string) ( $_REQUEST[ $key ] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
			$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $raw );
			return $parsed && $parsed->format( 'Y-m-d' ) === $raw ? $raw : $default;
		};
		$types    = isset( $_REQUEST['types'] ) ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_REQUEST['types'] ) ), DocumentType::all() ) ) : array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE, DocumentType::RECEIPT ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$from     = $date( 'from', $previous->format( 'Y-m-01' ) );
		$to       = $date( 'to', $previous->format( 'Y-m-t' ) );
		if ( $from > $to ) {
			[ $from, $to ] = array( $to, $from ); // a reversed range would otherwise return an empty archive with no feedback
		}
		return array( $from, $to, $types );
	}

	public function download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		check_admin_referer( 'bulcom_archive_download' );
		[ $from, $to, $types ] = $this->request();
		$file = wp_tempnam( 'bulcom-archive' );
		// The file holds customer data: removed even if the download is interrupted.
		ignore_user_abort( true );
		register_shutdown_function(
			static function () use ( $file ) {
				if ( is_file( $file ) ) {
					wp_delete_file( $file );
				}
			}
		);
		try {
			if ( function_exists( 'set_time_limit' ) ) {
				@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged
			}
			$result = ( new DocumentArchive() )->build( $from, $to, $types, $file );
		} catch ( \Throwable $e ) {
			wp_delete_file( $file );
			wp_die( esc_html( $e->getMessage() ), '', array( 'response' => 400, 'back_link' => true ) );
		}
		nocache_headers();
		header( 'Content-Type: application/zip' );
		header( 'Content-Disposition: attachment; filename="documents-' . $from . '-' . $to . '.zip"' );
		header( 'Content-Length: ' . filesize( $result['file'] ) );
		readfile( $result['file'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		wp_delete_file( $result['file'] );
		exit;
	}

	public function send_now(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		check_admin_referer( 'bulcom_accountant_send' );
		$previous = current_datetime()->modify( 'first day of last month' );
		$sent     = ( new AccountantDigest() )->send( (int) $previous->format( 'Y' ), (int) $previous->format( 'n' ) );
		wp_safe_redirect( add_query_arg( 'bulcom_sent', $sent ? '1' : '0', admin_url( 'admin.php?page=' . self::SLUG ) ) );
		exit;
	}

	/**
	 * What the chosen period holds, and what is missing from it, right under the fields that chose it.
	 *
	 * The two belong together and belong here: before downloading the period or sending it to the
	 * accountant, the question is "is everything in it?". Figures come from one grouped query, so the
	 * screen does not load the documents to count them.
	 *
	 * @param string[] $types
	 */
	private function glance( string $from, string $to, array $types ): void {
		$totals = ( new DocumentRepository() )->totals_between( $from, $to, $types );
		$count  = array_sum( array_column( $totals, 'count' ) );
		// Orders paid in the period with no document in force. The audit file reports this too, but only
		// while it is being built and only on a shop that files it, so a shop with that add-on off never
		// learned. Asked here every time, for the period on screen.
		$missing       = ( new \BulCommerce\Nra\AuditCollector() )->completed_without_document( $from, $to );
		$never         = $missing['none'];
		$only_annulled = $missing['annulled'];
		?>
		<div class="bulcom-glance">
			<div class="bulcom-glance__row">
				<span class="bulcom-glance__label"><?php esc_html_e( 'In this period', 'bulcommerce' ); ?></span>
				<div class="bulcom-courier__chips">
					<?php if ( 0 === $count ) : ?>
						<span class="bulcom-chip"><?php esc_html_e( 'no documents', 'bulcommerce' ); ?></span>
					<?php else : ?>
						<?php foreach ( $totals as $entry ) : ?>
							<span class="bulcom-chip">
								<?php
								echo esc_html(
									sprintf(
										/* translators: 1: how many, 2: document type, 3: amount with currency */
										__( '%1$d x %2$s, %3$s', 'bulcommerce' ),
										$entry['count'],
										DocumentType::label( $entry['type'] ),
										Money::format( $entry['gross'] ) . ' ' . $entry['currency']
									)
								);
								?>
							</span>
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( $never || $only_annulled ) : ?>
				<div class="bulcom-glance__gap">
					<?php if ( $never ) : ?>
						<p class="bulcom-glance__gap-line">
							<?php
								echo esc_html(
									sprintf(
										/* translators: %d: how many orders */
										_n(
											'%d paid order of this period has no document. Issue it before the period goes to the accountant.',
											'%d paid orders of this period have no document. Issue them before the period goes to the accountant.',
											count( $never ),
											'bulcommerce'
										),
										count( $never )
									)
								);
							?>
							<?php self::order_links( $never ); ?>
						</p>
					<?php endif; ?>
					<?php if ( $only_annulled ) : ?>
						<p class="bulcom-glance__gap-line">
							<strong><?php esc_html_e( 'Only annulled documents left, so the sale is still undocumented', 'bulcommerce' ); ?></strong>
							<?php self::order_links( $only_annulled ); ?>
						</p>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The first few order numbers as links straight to the order, then how many more there are. A
	 * number on its own asks the merchant to go and find the order; a link is one click from issuing
	 * the document, which is the whole point of showing it.
	 *
	 * @param string[] $numbers order numbers, as the orders themselves report them
	 */
	private static function order_links( array $numbers ): void {
		$shown = array_slice( $numbers, 0, 8 );
		echo '<span class="bulcom-glance__orders">';
		foreach ( $shown as $number ) {
			$order = wc_get_order( ltrim( (string) $number, '#' ) );
			$url   = $order instanceof \WC_Order ? $order->get_edit_order_url() : '';
			if ( '' === $url ) {
				echo '<span class="bulcom-glance__order">' . esc_html( (string) $number ) . '</span>';
				continue;
			}
			echo '<a class="bulcom-glance__order" href="' . esc_url( $url ) . '">' . esc_html( (string) $number ) . '</a>';
		}
		$rest = count( $numbers ) - count( $shown );
		if ( $rest > 0 ) {
			/* translators: %d: how many more orders are not listed */
			echo '<span class="bulcom-glance__order bulcom-glance__order--rest">' . esc_html( sprintf( _n( 'and %d more', 'and %d more', $rest, 'bulcommerce' ), $rest ) ) . '</span>';
		}
		echo '</span>';
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		[ $from, $to, $types ] = $this->request();
		$s        = AccountantDigest::settings();
		$name     = static fn( string $key ): string => AccountantDigest::OPTION . '[' . $key . ']';
		$now      = current_datetime();
		$previous = $now->modify( 'first day of last month' );
		$periods  = array(
			__( 'Previous month', 'bulcommerce' ) => array( $previous->format( 'Y-m-01' ), $previous->format( 'Y-m-t' ) ),
			__( 'This month', 'bulcommerce' )     => array( $now->format( 'Y-m-01' ), $now->format( 'Y-m-d' ) ),
			__( 'This year', 'bulcommerce' )      => array( $now->format( 'Y-01-01' ), $now->format( 'Y-m-d' ) ),
		);
		// Document types as cards: the download and the monthly e-mail each post their own list.
		$type_cards = static function ( string $field, array $chosen ): void {
			echo '<div class="bulcom-check-cards" role="group" aria-label="' . esc_attr__( 'Document types', 'bulcommerce' ) . '">';
			foreach ( DocumentType::all() as $type ) {
				printf(
					'<label class="bulcom-check-card"><input type="checkbox" name="%1$s[]" value="%2$s" %3$s><span>%4$s</span></label>',
					esc_attr( $field ),
					esc_attr( $type ),
					checked( in_array( $type, $chosen, true ), true, false ),
					esc_html( DocumentType::label( $type ) )
				);
			}
			echo '</div>';
		};
		$toggle = static fn( string $key, string $title, string $help ): string => sprintf( '<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">%1$s</span><span class="bulcom-toggle__help">%2$s</span></span><input type="checkbox" class="bulcom-switch" name="%3$s" value="yes" %4$s></label>', esc_html( $title ), esc_html( $help ), esc_attr( $name( $key ) ), checked( 'yes', $s[ $key ], false ) );
		$on     = 'yes' === $s['enabled'];
		\BulCommerce\Admin\AdminApp::open( self::SLUG );
		?>
			<?php settings_errors(); ?>
			<?php if ( isset( $_GET['bulcom_sent'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- result of the plugin's own redirect. ?>
				<?php $sent = '1' === $_GET['bulcom_sent']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput -- compared only. ?>
				<div class="bulcom-flash bulcom-flash--<?php echo $sent ? 'success' : 'error'; ?>"><?php echo esc_html( $sent ? __( 'The e-mail to the accountant was sent.', 'bulcommerce' ) : __( 'The e-mail was not sent:', 'bulcommerce' ) . ' ' . $s['last_error'] ); ?></div>
			<?php endif; ?>

			<section class="bulcom-card bulcom-archive-head">
				<div class="bulcom-archive-head__main">
					<h2><?php esc_html_e( 'Document archive', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Download the documents of a period for your records, or let the accountant receive them every month.', 'bulcommerce' ); ?></p>
				</div>
				<div class="bulcom-courier__chips">
					<span class="bulcom-chip <?php echo $on ? 'bulcom-chip--ok' : ''; ?>">
						<?php
						echo esc_html(
							$on
								? sprintf( /* translators: %d: day of the month */ __( 'Monthly e-mail: on day %d', 'bulcommerce' ), (int) $s['day'] )
								: __( 'Monthly e-mail: off', 'bulcommerce' )
						);
						?>
					</span>
					<?php
					$copies = array_filter( array( 'yes' === $s['copy_invoice'] ? __( 'invoices', 'bulcommerce' ) : '', 'yes' === $s['copy_credit_note'] ? __( 'credit notes', 'bulcommerce' ) : '' ) );
					?>
					<span class="bulcom-chip <?php echo $copies ? 'bulcom-chip--ok' : ''; ?>"><?php echo esc_html( $copies ? sprintf( /* translators: %s: document kinds */ __( 'Copies: %s', 'bulcommerce' ), implode( ', ', $copies ) ) : __( 'Copies of documents: off', 'bulcommerce' ) ); ?></span>
					<?php if ( '' !== $s['last_sent'] ) : ?>
						<span class="bulcom-chip"><?php echo esc_html( sprintf( /* translators: 1: month, 2: date and time */ __( 'Last sent: %1$s on %2$s.', 'bulcommerce' ), $s['last_sent'], $s['last_at'] ) ); ?></span>
					<?php endif; ?>
					<?php if ( '' !== $s['last_error'] ) : ?>
						<span class="bulcom-chip bulcom-chip--warn"><?php echo esc_html( __( 'Last error:', 'bulcommerce' ) . ' ' . $s['last_error'] ); ?></span>
					<?php endif; ?>
				</div>
			</section>

			<?php
			/**
			 * Fires on the document archive screen, directly under its heading.
			 *
			 * Where the paid edition puts the months and their accounting state. It is the first thing on
			 * the screen on purpose: which month is closed decides what can still be done to it, so it
			 * belongs above the period to download and well above the e-mail settings. The free edition
			 * closes no period, so nothing renders here.
			 */
			do_action( 'bulcommerce_archive_page_top' );
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bulcom-settings-section bulcom-archive-download">
				<h2><?php esc_html_e( 'Download documents', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'A ZIP file with every document of the period as PDF, a register of the documents (CSV) and the Microinvest import file.', 'bulcommerce' ); ?></p>
				<input type="hidden" name="action" value="bulcom_archive_download">
				<?php wp_nonce_field( 'bulcom_archive_download' ); ?>
				<div class="bulcom-fields bulcom-archive-period">
					<div class="bulcom-field">
						<label for="bulcom-archive-from"><?php esc_html_e( 'From', 'bulcommerce' ); ?></label>
						<input id="bulcom-archive-from" type="date" name="from" value="<?php echo esc_attr( $from ); ?>" required>
					</div>
					<div class="bulcom-field">
						<label for="bulcom-archive-to"><?php esc_html_e( 'To', 'bulcommerce' ); ?></label>
						<input id="bulcom-archive-to" type="date" name="to" value="<?php echo esc_attr( $to ); ?>" required>
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Quick period', 'bulcommerce' ); ?></span>
						<div class="bulcom-archive-presets">
							<?php foreach ( $periods as $label => [ $start, $end ] ) : ?>
								<button type="button" class="bulcom-btn bulcom-btn--ghost bulcom-btn--small" data-bulcom-period="<?php echo esc_attr( $start . '|' . $end ); ?>" aria-pressed="<?php echo $from === $start && $to === $end ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
							<?php endforeach; ?>
						</div>
					</div>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Documents', 'bulcommerce' ); ?></span>
						<?php $type_cards( 'types', $types ); ?>
					</div>
				</div>
				<?php $this->glance( $from, $to, $types ); ?>
				<div class="bulcom-savebar">
					<button class="bulcom-btn"><?php echo \BulCommerce\Admin\Icon::svg( 'download', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?> <?php esc_html_e( 'Download ZIP', 'bulcommerce' ); ?></button>
				</div>
			</form>

			<?php
			/**
			 * Fires on the document archive screen, under the period that was chosen, with that period.
			 *
			 * Where the paid edition puts what answers a question about this period rather than about the
			 * shop: reconciling the orders, the documents and the refunds of it. The free edition has
			 * nothing to put here.
			 *
			 * @param string $from Y-m-d
			 * @param string $to   Y-m-d
			 */
			do_action( 'bulcommerce_archive_page_period', $from, $to );
			?>

			<form method="post" action="options.php" class="bulcom-archive-digest">
				<?php settings_fields( 'bulcom_accountant_group' ); ?>
				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'E-mails to the accountant', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Shared by the copies of documents and the monthly e-mail.', 'bulcommerce' ); ?></p>
					<div class="bulcom-fields bulcom-archive-pair">
						<div class="bulcom-field">
							<label for="bulcom-accountant-emails"><?php esc_html_e( 'E-mail addresses', 'bulcommerce' ); ?></label>
							<input id="bulcom-accountant-emails" type="text" name="<?php echo esc_attr( $name( 'emails' ) ); ?>" value="<?php echo esc_attr( $s['emails'] ); ?>" placeholder="accountant@example.com" autocomplete="off">
							<span class="bulcom-muted"><?php esc_html_e( 'Separate several addresses with commas.', 'bulcommerce' ); ?></span>
						</div>
						<div class="bulcom-field">
							<label for="bulcom-accountant-subject"><?php esc_html_e( 'Subject of a document copy', 'bulcommerce' ); ?></label>
							<input id="bulcom-accountant-subject" type="text" maxlength="200" name="<?php echo esc_attr( $name( 'copy_subject' ) ); ?>" value="<?php echo esc_attr( $s['copy_subject'] ); ?>" placeholder="{document_type} № {document_number} - {site_title}" autocomplete="off">
							<span class="bulcom-muted"><?php esc_html_e( 'Optional. Can use {document_type}, {document_number}, {order_number} and {site_title}.', 'bulcommerce' ); ?></span>
						</div>
						<div class="bulcom-field bulcom-field--wide">
							<label for="bulcom-accountant-intro"><?php esc_html_e( 'Introduction', 'bulcommerce' ); ?></label>
							<textarea id="bulcom-accountant-intro" rows="3" maxlength="2000" name="<?php echo esc_attr( $name( 'intro' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Hello, the documents of the shop are attached.', 'bulcommerce' ); ?>"><?php echo esc_textarea( $s['intro'] ); ?></textarea>
							<span class="bulcom-muted"><?php esc_html_e( 'Optional. Shown at the top of every e-mail to the accountant, before the details and attachments.', 'bulcommerce' ); ?></span>
						</div>
					</div>
					<div class="bulcom-toggles">
						<?php
						$admin = (string) get_option( 'admin_email', '' );
						/* translators: %s: administrator e-mail address */
						echo $toggle( 'cc_admin', __( 'Copy to the shop administrator', 'bulcommerce' ), sprintf( __( 'Every e-mail to the accountant also goes to %s (Settings → General) as a copy.', 'bulcommerce' ), '' !== $admin ? $admin : '-' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped.
						?>
					</div>
				</section>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Copy of every document', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Sent as soon as the document is issued, with its PDF attached.', 'bulcommerce' ); ?></p>
					<div class="bulcom-toggles">
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- toggles are built escaped.
						echo $toggle( 'copy_invoice', __( 'Invoices', 'bulcommerce' ), __( 'A copy of every invoice as PDF.', 'bulcommerce' ) );
						echo $toggle( 'copy_credit_note', __( 'Credit notes', 'bulcommerce' ), __( 'A copy of every credit note (after a refund or cancellation) as PDF.', 'bulcommerce' ) );
						echo $toggle( 'copy_order_pdf', __( 'Order confirmation with the invoice', 'bulcommerce' ), __( 'The order confirmation PDF of the same order is attached to the invoice copy, when one was issued (Settings → Order confirmation).', 'bulcommerce' ) );
						// phpcs:enable
						?>
					</div>
				</section>

				<section class="bulcom-settings-section">
					<h2><?php esc_html_e( 'Monthly e-mail', 'bulcommerce' ); ?></h2>
					<p class="bulcom-muted"><?php esc_html_e( 'Every month the accountant receives a summary of the previous month with the documents archive and the NRA audit file attached.', 'bulcommerce' ); ?></p>
					<div class="bulcom-toggles">
						<?php
						// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- toggles are built escaped.
						echo $toggle( 'enabled', __( 'Send the monthly e-mail', 'bulcommerce' ), __( 'Sent on the chosen day, or on the first daily check after it.', 'bulcommerce' ) );
						echo $toggle( 'nra', __( 'Attach the audit file of the month', 'bulcommerce' ), __( 'The NRA standardized audit file (XML) for the same month.', 'bulcommerce' ) );
						// phpcs:enable
						?>
					</div>
					<div class="bulcom-fields">
						<div class="bulcom-field bulcom-archive-day">
							<label for="bulcom-accountant-day"><?php esc_html_e( 'Day of the month', 'bulcommerce' ); ?></label>
							<input id="bulcom-accountant-day" type="number" min="1" max="28" name="<?php echo esc_attr( $name( 'day' ) ); ?>" value="<?php echo esc_attr( $s['day'] ); ?>">
							<span class="bulcom-muted"><?php esc_html_e( 'From 1 to 28.', 'bulcommerce' ); ?></span>
						</div>
						<div class="bulcom-field bulcom-field--wide">
							<span class="bulcom-field__label"><?php esc_html_e( 'Documents', 'bulcommerce' ); ?></span>
							<?php $type_cards( $name( 'types' ), $s['types'] ); ?>
						</div>
					</div>
				</section>

				<div class="bulcom-savebar">
					<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
					<button type="submit" form="bulcom-accountant-send" class="bulcom-btn bulcom-btn--ghost"><?php esc_html_e( 'Send last month now', 'bulcommerce' ); ?></button>
				</div>
			</form>
			<?php
			/**
			 * Fires at the end of the document archive screen.
			 *
			 * Where the paid edition puts what is a setting rather than an action: how the monthly archive
			 * is delivered when it will not fit in an e-mail. Settings belong under the things they
			 * configure, which is why this hook is here and the months are at the top.
			 */
			do_action( 'bulcommerce_archive_page_after' );
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="bulcom-accountant-send" hidden>
				<input type="hidden" name="action" value="bulcom_accountant_send">
				<?php wp_nonce_field( 'bulcom_accountant_send' ); ?>
			</form>
		<?php
				// The quick-period buttons fill the two date fields and show which period is chosen. Anything that
		// links to this screen for a period (the paid edition's reconciliation) carries
		// data-bulcom-period-link and is kept pointing at whatever the fields say, or it would still ask
		// about the period the page was loaded with.
		wp_print_inline_script_tag( "(function(){var f=document.getElementById('bulcom-archive-from'),t=document.getElementById('bulcom-archive-to');if(!f||!t){return;}var b=document.querySelectorAll('[data-bulcom-period]'),l=document.querySelectorAll('[data-bulcom-period-link]');function sync(){b.forEach(function(x){var p=x.getAttribute('data-bulcom-period').split('|');x.setAttribute('aria-pressed',p[0]===f.value&&p[1]===t.value?'true':'false');});l.forEach(function(a){try{var u=new URL(a.href,location.origin);u.searchParams.set('from',f.value);u.searchParams.set('to',t.value);a.href=u.toString();}catch(e){}});}b.forEach(function(x){x.addEventListener('click',function(){var p=x.getAttribute('data-bulcom-period').split('|');f.value=p[0];t.value=p[1];sync();});});f.addEventListener('change',sync);t.addEventListener('change',sync);})();" );
		\BulCommerce\Admin\AdminApp::close();
	}
}
