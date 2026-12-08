<?php
/**
 * BulCommerce → Settings: tiles for the company details (with VAT) and for
 * issuing documents, each on its own screen; checkout settings,
 * cash on delivery and the fiscal printer on the overview below the tiles
 * (the risk check is with the add-ons).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Admin;

use BulCommerce\Company\EikValidator;
use BulCommerce\Company\VatNumber;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Install\Schema;
use BulCommerce\Settings;

final class SettingsPage {

	public const SLUG = 'bulcom-settings';

	public function __construct( private ?DocumentRepository $repository = null ) {}

	/** Built on first use, so constructing the page (on every admin screen) never builds the repository. */
	private function repository(): DocumentRepository {
		return $this->repository ??= new DocumentRepository();
	}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 60 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
		add_action( 'admin_post_bulcom_series_start', array( $this, 'save_series_start' ) );
		add_action( 'update_option_' . Settings::OPTION, static fn() => update_option( 'bulcom_settings_saved_at', time(), false ) );
		// options.php requires manage_options by default; shop managers must be able to save too.
		add_filter( 'option_page_capability_bulcom_settings_group', static fn() => 'manage_woocommerce' );
	}

	public function menu(): void {
		add_submenu_page( AdminApp::PARENT, __( 'Settings', 'bulcommerce' ), __( 'Settings', 'bulcommerce' ), AdminApp::CAPABILITY, self::SLUG, array( $this, 'render' ) );
	}

	public function register_setting(): void {
		register_setting(
			'bulcom_settings_group',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);
	}

	public function sanitize( $input ): array {
		$input    = is_array( $input ) ? $input : array(); // options.php has already unslashed it
		$current  = Settings::all();
		$defaults = Settings::defaults();
		$out      = array();

		// A screen that shows only some of the settings lists them: the others keep their stored values.
		if ( isset( $input['__fields'] ) ) {
			$shown = array_filter( array_map( 'trim', explode( ',', (string) $input['__fields'] ) ) );
			$form  = array();
			foreach ( $current as $key => $value ) {
				if ( in_array( $key, $shown, true ) ) {
					$form[ $key ] = $input[ $key ] ?? '';
				} else {
					$form[ $key ] = in_array( $key, Settings::CHECKBOXES, true ) ? ( 'yes' === $value ? 'yes' : '' ) : $value;
				}
			}
			$input = $form;
		}

		$checkboxes = Settings::CHECKBOXES;
		// The shop's own rates are read out of this very save, not out of what was saved last time: a
		// merchant who adds a rate and picks it in one go would otherwise have the pick thrown away as
		// a value not on the list, and the screen would come back with the old rate and no word why.
		$rates      = array_keys( Settings::rate_choices( isset( $input['extra_vat_rates'] ) ? (string) $input['extra_vat_rates'] : null ) );
		// A rate the shop has just taken off its list, but which one of the three settings below still
		// chooses, stays on the list for this save. Dropping it would silently put that setting back to
		// 20% - a changed VAT rate, from a save that never mentioned it.
		foreach ( array( 'default_vat_rate', 'shipping_vat_rate', 'fee_vat_rate' ) as $in_use ) {
			$chosen = (string) ( $input[ $in_use ] ?? $current[ $in_use ] ?? '' );
			if ( '' !== $chosen && Settings::RATE_OF_GOODS !== $chosen && ! in_array( $chosen, array_map( 'strval', $rates ), true ) ) {
				$rates[] = $chosen;
			}
		}
		$enums      = array(
			'default_vat_rate'     => $rates,
			'shipping_vat_rate'    => array_merge( $rates, array( Settings::RATE_OF_GOODS ) ),
			'fee_vat_rate'         => $rates,
			'issue_on_status'      => array_merge( array( 'manual', 'placed' ), array_keys( $this->statuses() ) ),
			'receipt_on_status'    => array_merge( array( 'invoice', 'manual', 'placed' ), array_keys( $this->statuses() ) ),
			'digital_place'        => array( 'seller', 'customer' ),
			'individuals_document' => array( Settings::INDIVIDUALS_NONE, Settings::INDIVIDUALS_RECEIPT, Settings::INDIVIDUALS_INVOICE ),
			'sales_document_title' => array( Settings::SALES_TITLE_RECEIPT, Settings::SALES_TITLE_GOODS_NOTE ),
			'customer_documents'   => array( 'key', 'owner', 'off' ),
			'vies_on_outage'       => array( Settings::VIES_OUTAGE_ACCEPT, Settings::VIES_OUTAGE_BLOCK ),
			'checkout_layout'      => array( 'standard', 'compact' ),
			'delivery_style'       => \BulCommerce\Shipping\Checkout\DeliveryDisplay::STYLES,
			'delivery_radius'      => array( 'none', 'medium', 'large' ),
			'delivery_density'     => array( 'compact', 'medium', 'spacious' ),
			'plugin_language'      => array( '', 'bg_BG', 'en_US' ),
		);

		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, $checkboxes, true ) ) {
				$out[ $key ] = Settings::ticked( $input[ $key ] ?? '' ) ? 'yes' : 'no';
			} elseif ( isset( $enums[ $key ] ) ) {
				$value       = (string) ( $input[ $key ] ?? $default );
				$out[ $key ] = in_array( $value, array_map( 'strval', $enums[ $key ] ), true ) ? $value : $default;
			} elseif ( in_array( $key, array( 'delivery_accent', 'delivery_surface', 'delivery_border', 'office_surface', 'office_border', 'office_accent', 'delivery_pending_color', 'delivery_time_color' ), true ) ) {
				$out[ $key ] = sanitize_hex_color( (string) ( $input[ $key ] ?? '' ) ) ?: $default;
			} elseif ( 'checkout_css' === $key ) {
				$out[ $key ] = mb_substr( trim( wp_strip_all_tags( (string) ( $input[ $key ] ?? '' ) ) ), 0, 20000 );
			} elseif ( 'seller_email' === $key ) {
				$out[ $key ] = sanitize_email( (string) ( $input[ $key ] ?? '' ) );
			} elseif ( 'document_footer' === $key ) {
				$out[ $key ] = mb_substr( trim( sanitize_textarea_field( (string) ( $input[ $key ] ?? '' ) ) ), 0, 500 );
			} elseif ( 'document_logo' === $key ) {
				$id          = absint( $input[ $key ] ?? 0 );
				$out[ $key ] = $id && wp_attachment_is_image( $id ) ? (string) $id : '';
			} elseif ( 'payment_due_days' === $key ) {
				$days        = trim( (string) ( $input[ $key ] ?? '' ) );
				$out[ $key ] = ctype_digit( $days ) && (int) $days > 0 ? (string) min( 365, (int) $days ) : '';
			} elseif ( 'extra_vat_rates' === $key ) {
				// Stored as it will be read: anything that is not a rate between 0 and 100, and anything
				// the three built-in rates already cover, is dropped rather than kept as dead text.
				$out[ $key ] = implode( ', ', Settings::clean_rates( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ) ) );
			} elseif ( 'digital_tax_classes' === $key ) {
				$chosen      = is_array( $input[ $key ] ?? null ) ? $input[ $key ] : explode( ',', (string) ( $input[ $key ] ?? '' ) );
				$known       = array_keys( self::tax_classes() );
				$out[ $key ] = implode( ',', array_values( array_intersect( $known, array_map( 'sanitize_title', array_map( 'strval', $chosen ) ) ) ) );
			} else {
				$out[ $key ] = sanitize_text_field( (string) ( $input[ $key ] ?? $default ) );
			}
		}

		$out['seller_eik'] = EikValidator::normalize( $out['seller_eik'] );
		if ( '' !== $out['seller_eik'] && ! EikValidator::is_valid( $out['seller_eik'] ) ) {
			add_settings_error( Settings::OPTION, 'bulcom_eik', __( 'The seller EIK does not pass the check-digit test. It was saved, but please verify it.', 'bulcommerce' ) );
		}
		if ( '' !== $out['seller_vat_number'] ) {
			$vat = VatNumber::parse( $out['seller_vat_number'] );
			if ( $vat ) {
				$out['seller_vat_number'] = (string) $vat;
			} else {
				add_settings_error( Settings::OPTION, 'bulcom_vat', __( 'The seller VAT number format is not recognised. It was saved, but please verify it.', 'bulcommerce' ) );
			}
		}

		// An unregistered seller must state the legal basis for not charging VAT on every document. If it is
		// left empty, invoices refuse to issue and receipts would print a dangling "basis:" line — so warn at
		// save time, the twin of the EIK / VAT-number warnings above.
		if ( 'no' === ( $out['seller_vat_registered'] ?? 'yes' ) && '' === trim( (string) ( $out['non_vat_basis'] ?? '' ) ) ) {
			add_settings_error( Settings::OPTION, 'bulcom_non_vat_basis', __( 'You are not registered for VAT, but the legal basis for not charging VAT is empty. Documents need this basis - please choose or enter one.', 'bulcommerce' ) );
		}

		// Art. 78 of the Regulations for the VAT Act: one series for invoices and their notes. It is not
		// a choice; only a shop whose credit notes already have numbers of their own stays on two series.
		$out['shared_invoice_series'] = 'yes' === $current['shared_invoice_series'] || 0 === $this->repository()->count_in_series( DocumentType::CREDIT_NOTE ) ? 'yes' : 'no';

		return $out;
	}

	public function save_series_start(): void {
		check_admin_referer( 'bulcom_series_start' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'bulcommerce' ), 403 );
		}
		$series = sanitize_key( wp_unslash( $_POST['series'] ?? '' ) );
		$next   = absint( $_POST['next_number'] ?? 0 );
		$notice = array( 'type' => 'success', 'message' => __( 'Numbering updated.', 'bulcommerce' ) );
		try {
			if ( ! in_array( $series, DocumentType::all_series(), true ) ) {
				throw new \InvalidArgumentException( __( 'Unknown series.', 'bulcommerce' ) );
			}
			$this->repository()->set_start( $series, $next );
		} catch ( \Throwable $e ) {
			$notice = array( 'type' => 'error', 'message' => $e->getMessage() );
		}
		set_transient( 'bulcom_settings_notice_' . get_current_user_id(), $notice, 60 );
		wp_safe_redirect( self::section_url( 'documents' ) . '#numbering' );
		exit;
	}

	/**
	 * The settings screens opened from the tiles, and the settings each one saves.
	 *
	 * @return array<string,array{title:string,glyph:string,fields:string[]}>
	 */
	public static function sections(): array {
		return array(
			'company'   => array(
				'title'  => __( 'Company details', 'bulcommerce' ),
				'glyph'  => 'store',
				'fields' => array( 'seller_name', 'seller_eik', 'seller_vat_registered', 'seller_vat_number', 'seller_city', 'seller_address', 'seller_mol', 'seller_iban', 'seller_bank', 'seller_phone', 'seller_email', 'document_author', 'default_vat_rate', 'shipping_vat_rate', 'fee_vat_rate', 'non_vat_basis', 'zero_rate_basis', 'extra_vat_rates', 'digital_tax_classes', 'digital_place' ),
			),
			'documents' => array(
				'title'  => __( 'Invoices and documents', 'bulcommerce' ),
				'glyph'  => 'doc',
				'fields' => array( 'documents', 'issue_on_status', 'individuals_document', 'sales_document_title', 'receipt_on_status', 'credit_note_on_cancel', 'issue_confirmation', 'customer_proforma', 'customer_documents', 'email_document_links', 'email_attach_pdf', 'foreign_currency_invoices', 'eu_vat_regime', 'n18_documents', 'hide_free_shipping_lines', 'document_logo', 'payment_due_days', 'document_id_code', 'document_footer', 'amount_in_words', 'document_subtotals', 'mol_required', 'vat_number_required', 'hide_wc_company', 'vies_check', 'vies_on_outage' ),
			),
		);
	}

	/** Settings shown on the overview itself, below the tiles. The company-invoice and VIES rules moved to "Invoices and documents". */
	private const GENERAL_FIELDS = array( 'checkout_layout', 'no_address_undelivered', 'delete_data_on_uninstall' );

	/** A settings screen, or a part of the overview (checkout, risk, fiscal). */
	public static function section_url( string $section ): string {
		return isset( self::sections()[ $section ] ) ? AdminApp::url( self::SLUG, array( 'section' => $section ) ) : AdminApp::url( self::SLUG ) . '#' . ( in_array( $section, array( 'risk', 'fiscal', 'payment' ), true ) ? 'bulcom-' . $section : $section );
	}

	public static function languages(): array {
		return array(
			'bg_BG' => 'Български',
			'en_US' => 'English',
			''      => __( 'Automatic', 'bulcommerce' ),
		);
	}

	public function render(): void {
		if ( ! current_user_can( AdminApp::CAPABILITY ) ) {
			return;
		}
		$notice = get_transient( 'bulcom_settings_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'bulcom_settings_notice_' . get_current_user_id() );
			AdminApp::notice( 'error' === $notice['type'] ? 'error' : 'success', (string) $notice['message'] );
		}
		$section = sanitize_key( wp_unslash( $_GET['section'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which settings screen is shown.
		AdminApp::open( self::SLUG );
		if ( isset( self::sections()[ $section ] ) ) {
			$this->render_section( $section );
		} else {
			$this->render_overview();
		}
		AdminApp::close();
	}

	/**
	 * One tile of the overview.
	 *
	 * @param array{0:string,1:string} $badge  text, modifier class
	 */
	private static function tile( string $glyph, array $badge, string $title, string $meta, string $cta, string $url, string $class = '' ): void {
		?>
		<div class="bulcom-tile <?php echo esc_attr( $class ); ?>">
			<div class="bulcom-tile__top"><span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( $glyph, 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span class="bulcom-badge <?php echo esc_attr( $badge[1] ); ?>"><?php echo esc_html( $badge[0] ); ?></span></div>
			<div>
				<div class="bulcom-tile__title"><?php echo esc_html( $title ); ?></div>
				<div class="bulcom-tile__meta"><?php echo esc_html( $meta ); ?></div>
			</div>
			<div class="bulcom-tile__foot"><a class="bulcom-tile__cta" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $cta ); ?></a></div>
		</div>
		<?php
	}

	private function render_overview(): void {
		global $wpdb;
		$s          = Settings::all();
		$seller_ok  = '' !== trim( $s['seller_name'] ) && EikValidator::is_valid( $s['seller_eik'] ) && '' !== trim( $s['seller_address'] ) && ( ! Settings::vat_registered() || '' !== $s['seller_vat_number'] );
		$documents  = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Schema::documents_table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the plugin's own table.
		$couriers   = \BulCommerce\Shipping\CourierProfiles::enabled();
		$not_ready  = array_filter( $couriers, static fn( $p ) => ! $p->ready() );
		$on         = static fn( bool $yes ): array => $yes ? array( __( 'On', 'bulcommerce' ), 'bulcom-badge--green' ) : array( __( 'Off', 'bulcommerce' ), '' );
		$fiscal     = \BulCommerce\Fiscal\FiscalSettings::all();
		$cod_on     = \BulCommerce\Checkout\CodGateway::enabled();
		// Opened by itself when nothing can be paid: a checkout without a payment method takes no orders.
		$gateways   = function_exists( 'WC' ) && WC()->payment_gateways() ? array_filter( WC()->payment_gateways()->payment_gateways(), static fn( $g ) => 'yes' === $g->enabled ) : array();
		$cod_open   = ! $gateways || 'payment' === ( sanitize_key( wp_unslash( $_GET['open'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which section is unfolded.
		$this->render_health();
		settings_errors();
		?>
		<div class="bulcom-tiles">
			<?php
			self::tile( 'store', array( $seller_ok ? __( 'Complete', 'bulcommerce' ) : __( 'Incomplete', 'bulcommerce' ), 'bulcom-badge--white' ), __( 'Company details', 'bulcommerce' ), $s['seller_name'] ? implode( ' · ', array_filter( array( $s['seller_name'], $s['seller_vat_number'] ?: $s['seller_eik'], $s['seller_city'] ) ) ) : __( 'Printed on every invoice and credit note.', 'bulcommerce' ), __( 'Edit the profile', 'bulcommerce' ), self::section_url( 'company' ), 'bulcom-tile--primary' );
			?>
			<div class="bulcom-tile">
				<div class="bulcom-tile__top"><span class="bulcom-tile__icon" aria-hidden="true"><?php echo Icon::svg( 'globe', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span class="bulcom-badge"><?php echo esc_html( self::languages()[ AdminApp::language() ?: ( str_starts_with( determine_locale(), 'bg' ) ? 'bg_BG' : 'en_US' ) ] ); ?></span></div>
				<div>
					<div class="bulcom-tile__title"><?php esc_html_e( 'Plugin language', 'bulcommerce' ); ?></div>
					<div class="bulcom-tile__meta"><?php esc_html_e( 'Set the language of the plugin in the admin and at the checkout, independent of WordPress.', 'bulcommerce' ); ?></div>
				</div>
				<form class="bulcom-tile__foot" method="post" action="options.php">
					<?php settings_fields( 'bulcom_settings_group' ); ?>
					<input type="hidden" name="<?php echo esc_attr( $this->name( '__fields' ) ); ?>" value="plugin_language">
					<label class="screen-reader-text" for="bulcom-plugin-language"><?php esc_html_e( 'Plugin language', 'bulcommerce' ); ?></label>
					<select id="bulcom-plugin-language" name="<?php echo esc_attr( $this->name( 'plugin_language' ) ); ?>" data-bulcom-autosubmit>
						<?php foreach ( self::languages() as $value => $label ) : ?>
							<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $value, AdminApp::language() ); ?>><?php echo esc_html( $label ); ?></option>
						<?php endforeach; ?>
					</select>
					<noscript><button class="bulcom-btn bulcom-btn--small"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button></noscript>
				</form>
			</div>
			<?php
			self::tile( 'doc', array( sprintf( /* translators: %s: number of documents */ __( '%s pcs.', 'bulcommerce' ), number_format_i18n( $documents ) ), '' ), __( 'Invoices and documents', 'bulcommerce' ), __( 'Numbering, document archive, NRA audit file and Microinvest export', 'bulcommerce' ), __( 'Open', 'bulcommerce' ), self::section_url( 'documents' ) );
			self::tile( 'map-pin', array( sprintf( /* translators: %d: couriers */ _n( '%d active', '%d active', count( $couriers ), 'bulcommerce' ), count( $couriers ) ), 'bulcom-badge--green' ), __( 'Couriers and zones', 'bulcommerce' ), $couriers ? implode( ', ', array_map( static fn( $p ) => $p->name(), $couriers ) ) : __( 'No courier enabled yet.', 'bulcommerce' ), __( 'Open', 'bulcommerce' ), AdminApp::url( \BulCommerce\Shipping\Admin\CourierSettingsPage::SLUG ) );
			$cod = \BulCommerce\Checkout\CodGateway::all();
			self::tile(
				'coins',
				$cod_on ? array( __( 'On', 'bulcommerce' ), 'bulcom-badge--green' ) : array( __( 'Off', 'bulcommerce' ), 'bulcom-badge--amber' ),
				__( 'Cash on delivery at the checkout', 'bulcommerce' ),
				$cod_on
					? ( $cod['title'] ?: __( 'The buyer pays the courier on delivery.', 'bulcommerce' ) ) . ( $cod['enable_for_methods'] ? ' · ' . sprintf( /* translators: %d: delivery methods */ _n( 'only %d delivery method', 'only %d delivery methods', count( $cod['enable_for_methods'] ), 'bulcommerce' ), count( $cod['enable_for_methods'] ) ) : '' )
					: __( 'The most used payment in Bulgaria is switched off - buyers cannot pay the courier.', 'bulcommerce' ),
				__( 'Set up', 'bulcommerce' ),
				AdminApp::url( self::SLUG, array( 'open' => 'payment' ) ) . '#bulcom-payment',
				$cod_on ? '' : 'bulcom-tile--warn'
			);
			self::tile(
				'server',
				$not_ready ? array( sprintf( /* translators: %d: couriers */ _n( '%d needs attention', '%d need attention', count( $not_ready ), 'bulcommerce' ), count( $not_ready ) ), 'bulcom-badge--amber' ) : array( __( 'OK', 'bulcommerce' ), 'bulcom-badge--green' ),
				__( 'Courier API access', 'bulcommerce' ),
				$not_ready
					/* translators: %s: courier names */
					? sprintf( __( 'Credentials or localities missing: %s', 'bulcommerce' ), implode( ', ', array_map( static fn( $p ) => $p->name(), $not_ready ) ) )
					: ( $couriers ? __( 'The enabled couriers have their credentials and localities.', 'bulcommerce' ) : __( 'Enable a courier to enter its API access.', 'bulcommerce' ) ),
				__( 'Check', 'bulcommerce' ),
				AdminApp::url( HelpPage::SLUG, array( 'diagnose' => wp_create_nonce( 'bulcom_diagnose' ) ) ) . '#diagnostics',
				$not_ready ? 'bulcom-tile--warn' : ''
			);
			?>
		</div>

		<div class="bulcom-divider-title"><h3><?php esc_html_e( 'General settings', 'bulcommerce' ); ?></h3></div>
		<form method="post" action="options.php" id="bulcom-settings-form">
			<?php settings_fields( 'bulcom_settings_group' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $this->name( '__fields' ) ); ?>" value="<?php echo esc_attr( implode( ',', self::GENERAL_FIELDS ) ); ?>">
			<?php
			$this->section_checkout( $s );
			?>
			<section class="bulcom-settings-section" id="uninstall">
				<h2><?php esc_html_e( 'When the plugin is deleted', 'bulcommerce' ); ?></h2>
				<p class="bulcom-muted"><?php esc_html_e( 'Deleting the plugin keeps your setup by default, so an accidental delete does not cost you the company details, the courier credentials and the delivery prices in the zones. Issued invoices, credit notes and their numbering are always kept - they are accounting records.', 'bulcommerce' ); ?></p>
				<div class="bulcom-toggles">
					<?php
					$this->toggle(
						'delete_data_on_uninstall',
						__( 'Also delete all settings when the plugin is deleted', 'bulcommerce' ),
						__( 'Only switch this on for a clean removal. It throws away the company details, the courier settings and API credentials, the add-on settings and the plugin\'s delivery methods with their prices. Issued documents and their numbering still stay.', 'bulcommerce' ),
						$s
					);
					?>
				</div>
			</section>
			<div class="bulcom-savebar">
				<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
				<?php $saved = (int) get_option( 'bulcom_settings_saved_at' ); ?>
				<?php if ( $saved ) : ?>
					<span class="bulcom-muted"><?php echo esc_html( sprintf( /* translators: %s: time since */ __( 'Last saved %s ago', 'bulcommerce' ), human_time_diff( $saved ) ) ); ?></span>
				<?php endif; ?>
			</div>
		</form>

		<details class="bulcom-settings-section bulcom-legacy bulcom-fold" id="bulcom-payment"<?php echo $cod_open ? ' open' : ''; ?>>
			<summary><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'coins', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'Cash on delivery at the checkout', 'bulcommerce' ); ?></span><span class="bulcom-badge <?php echo esc_attr( $on( $cod_on )[1] ); ?>"><?php echo esc_html( $on( $cod_on )[0] ); ?></span></summary>
			<div class="bulcom-fold__body"><?php \BulCommerce\Checkout\CodGateway::render_settings(); ?></div>
		</details>
		<details class="bulcom-settings-section bulcom-legacy bulcom-fold" id="bulcom-fiscal">
			<summary><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( 'printer', 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><span><?php esc_html_e( 'Fiscal printer (ErpNet.FP)', 'bulcommerce' ); ?></span><span class="bulcom-badge <?php echo esc_attr( $on( 'yes' === $fiscal['enabled'] )[1] ); ?>"><?php echo esc_html( $on( 'yes' === $fiscal['enabled'] )[0] ); ?></span></summary>
			<div class="bulcom-fold__body"><?php \BulCommerce\Fiscal\FiscalModule::render_settings(); ?></div>
		</details>
		<?php
	}

	private function render_section( string $section ): void {
		$s    = Settings::all();
		$info = self::sections()[ $section ];
		?>
		<div class="bulcom-toolbar">
			<a class="bulcom-seg" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>">← <?php esc_html_e( 'Settings', 'bulcommerce' ); ?></a>
			<h2 class="bulcom-section-title"><span class="bulcom-chip-icon" aria-hidden="true"><?php echo Icon::svg( $info['glyph'], 15 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static inline SVG. ?></span><?php echo esc_html( $info['title'] ); ?></h2>
		</div>
		<?php
		$this->render_health();
		settings_errors();

		?>
		<form method="post" action="options.php" id="bulcom-settings-form">
			<?php settings_fields( 'bulcom_settings_group' ); ?>
			<input type="hidden" name="<?php echo esc_attr( $this->name( '__fields' ) ); ?>" value="<?php echo esc_attr( implode( ',', $info['fields'] ) ); ?>">
			<?php
			if ( 'company' === $section ) {
				$this->section_company( $s );
				$this->section_vat( $s );
			} else {
				// The settings on the left, the document they describe on the right, drawn by the
				// same template every printed document and every PDF goes through.
				echo '<div class="bulcom-doc-grid"><div>';
				$this->section_documents( $s );
				$this->section_customer_invoice( $s );
				echo '</div>';
				$this->document_pane();
				echo '</div>';
			}
			?>
			<div class="bulcom-savebar">
				<button class="bulcom-btn"><?php esc_html_e( 'Save', 'bulcommerce' ); ?></button>
				<a class="bulcom-btn bulcom-btn--ghost" href="<?php echo esc_url( AdminApp::url( self::SLUG ) ); ?>"><?php esc_html_e( 'Back', 'bulcommerce' ); ?></a>
				<?php $saved = (int) get_option( 'bulcom_settings_saved_at' ); ?>
				<?php if ( $saved ) : ?>
					<span class="bulcom-muted"><?php echo esc_html( sprintf( /* translators: %s: time since */ __( 'Last saved %s ago', 'bulcommerce' ), human_time_diff( $saved ) ) ); ?></span>
				<?php endif; ?>
			</div>
		</form>
		<?php
		if ( 'documents' === $section ) {
			$this->section_numbering();
		}
	}

	/**
	 * The sample document beside the settings: which kind of document is being looked at, and the
	 * paper itself. What is typed redraws it, so nothing has to be saved to be seen.
	 */
	private function document_pane(): void {
		$types = array(
			\BulCommerce\Documents\DocumentType::INVOICE => \BulCommerce\Documents\DocumentType::label( \BulCommerce\Documents\DocumentType::INVOICE ),
			\BulCommerce\Documents\DocumentType::RECEIPT => \BulCommerce\Documents\DocumentType::label( \BulCommerce\Documents\DocumentType::RECEIPT ),
		);
		?>
		<aside class="bulcom-doc-pane" data-bulcom-doc-preview data-nonce="<?php echo esc_attr( wp_create_nonce( 'bulcom_document_preview' ) ); ?>">
			<div class="bulcom-doc-pane__head">
				<span><?php esc_html_e( 'As it will be printed', 'bulcommerce' ); ?></span>
				<button type="button" class="bulcom-doc-pane__full" data-bulcom-doc-full><?php esc_html_e( 'Full size', 'bulcommerce' ); ?></button>
				<select data-bulcom-doc-type>
					<?php foreach ( $types as $value => $label ) : ?>
						<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</div>
			<?php
			// Drawn at the width of the page itself and then shrunk to fit, rather than squeezed into
			// the column: a document reflowed into 430 pixels is a layout nobody will ever be sent.
			?>
			<div class="bulcom-doc-pane__stage" data-bulcom-doc-stage>
				<iframe class="bulcom-doc-pane__frame" title="<?php esc_attr_e( 'A sample document', 'bulcommerce' ); ?>" data-bulcom-doc-frame srcdoc="<?php echo esc_attr( \BulCommerce\Documents\DocumentPreview::html( array() ) ); ?>"></iframe>
			</div>
			<p class="bulcom-doc-pane__foot bulcom-muted"><?php esc_html_e( 'A document that was never issued, with made-up buyer and goods. Your seller details, logo and footer are the real ones.', 'bulcommerce' ); ?></p>
		</aside>
		<?php
	}

	private function section_company( array $s ): void {
		?>
		<section class="bulcom-settings-section" id="seller">
			<h2><?php esc_html_e( 'Seller details', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted"><?php esc_html_e( 'Printed on every document exactly as entered. Changes apply to documents issued from now on; issued documents keep the details they were issued with.', 'bulcommerce' ); ?></p>
			<div class="bulcom-fields">
				<?php
				$this->field( 'seller_name', __( 'Company name', 'bulcommerce' ), $s );
				$this->field( 'seller_eik', __( 'EIK / UIC', 'bulcommerce' ), $s );
				$this->field( 'seller_vat_number', __( 'VAT number', 'bulcommerce' ), $s, 'BG123456789' );
				$this->field( 'seller_mol', __( 'Managing person (MOL)', 'bulcommerce' ), $s );
				$this->field( 'seller_city', __( 'City', 'bulcommerce' ), $s );
				$this->field( 'seller_address', __( 'Address', 'bulcommerce' ), $s );
				$this->field( 'seller_iban', __( 'IBAN', 'bulcommerce' ), $s );
				$this->field( 'seller_bank', __( 'Bank', 'bulcommerce' ), $s );
				$this->field( 'seller_phone', __( 'Phone', 'bulcommerce' ), $s );
				$this->field( 'seller_email', __( 'Email', 'bulcommerce' ), $s );
				$this->field( 'document_author', __( 'Document issued by (name)', 'bulcommerce' ), $s );
				?>
			</div>
			<div class="bulcom-toggles">
				<?php $this->toggle( 'seller_vat_registered', __( 'VAT-registered', 'bulcommerce' ), __( 'Turn on only if the company has a VAT registration (a ДДС number). On: invoices carry the VAT number and split each amount into a tax base and VAT (e.g. 20%). Off: invoices show the prices as they are, with no separate VAT line, and print the legal basis for not charging VAT (Art. 113, para. 9 VAT Act).', 'bulcommerce' ), $s ); ?>
			</div>
		</section>
		<?php
	}

	private function section_vat( array $s ): void {
		$registered = 'yes' === ( $s['seller_vat_registered'] ?? '' );
		?>
		<section class="bulcom-settings-section" id="vat">
			<h2><?php esc_html_e( 'VAT', 'bulcommerce' ); ?></h2>

			<?php // Not registered: only the legal basis matters; the rates are not used, so they are hidden. ?>
			<div data-bulcom-vat-when="unregistered"<?php echo $registered ? ' hidden' : ''; ?>>
				<p class="bulcom-muted"><?php esc_html_e( 'The company is not VAT-registered: documents show prices without a separate VAT line and the rates below are not used. Only the legal basis is printed.', 'bulcommerce' ); ?></p>
				<div class="bulcom-fields">
					<?php
					// The one legal basis for a non-registered person is Art. 113(9) VAT Act; these are its
					// common wordings. A proper dropdown, plus "Other" for an accountant's own text.
					$bulcommerce_bases   = array(
						'чл. 113, ал. 9 от ЗДДС',
						'Не начислявам ДДС на основание чл. 113, ал. 9 от ЗДДС',
						'чл. 113, ал. 9 от ЗДДС - лицето не е регистрирано по ЗДДС',
					);
					$bulcommerce_current = (string) $s['non_vat_basis'];
					$bulcommerce_known   = in_array( $bulcommerce_current, $bulcommerce_bases, true );
					?>
					<div class="bulcom-field bulcom-field--wide">
						<label for="bulcom-non_vat_basis-select"><?php esc_html_e( 'Legal basis when not VAT-registered', 'bulcommerce' ); ?></label>
						<input type="hidden" id="bulcom-non_vat_basis" name="<?php echo esc_attr( $this->name( 'non_vat_basis' ) ); ?>" value="<?php echo esc_attr( $bulcommerce_current ); ?>">
						<select id="bulcom-non_vat_basis-select">
							<?php foreach ( $bulcommerce_bases as $bulcommerce_basis ) : ?>
								<option value="<?php echo esc_attr( $bulcommerce_basis ); ?>" <?php selected( $bulcommerce_known && $bulcommerce_current === $bulcommerce_basis ); ?>><?php echo esc_html( $bulcommerce_basis ); ?></option>
							<?php endforeach; ?>
							<option value="__custom" <?php selected( ! $bulcommerce_known ); ?>><?php esc_html_e( '- other (type manually) -', 'bulcommerce' ); ?></option>
						</select>
						<input type="text" id="bulcom-non_vat_basis-custom" value="<?php echo esc_attr( $bulcommerce_known ? '' : $bulcommerce_current ); ?>" placeholder="<?php esc_attr_e( 'Type the legal basis', 'bulcommerce' ); ?>" style="margin-top:8px" <?php echo $bulcommerce_known ? 'hidden' : ''; ?>>
						<span class="bulcom-muted"><?php esc_html_e( 'Printed on every document while the company is not VAT-registered.', 'bulcommerce' ); ?></span>
					</div>
				</div>
			</div>

			<?php // Registered: the full VAT settings. ?>
			<div data-bulcom-vat-when="registered"<?php echo $registered ? '' : ' hidden'; ?>>
				<p class="bulcom-muted">
					<?php
					echo wc_tax_enabled()
						? esc_html__( 'WooCommerce taxes are ON: documents use the tax WooCommerce calculated for each order. The rates below are not used.', 'bulcommerce' )
						: esc_html__( 'WooCommerce taxes are OFF: prices are treated as VAT-inclusive and VAT is extracted using the rates below (a product can override the default rate on its edit screen).', 'bulcommerce' );
					?>
				</p>
				<div class="bulcom-fields">
					<?php
					$this->choice( 'default_vat_rate', __( 'Default product rate', 'bulcommerce' ), $s, Settings::rate_choices() );
					$this->choice( 'shipping_vat_rate', __( 'Shipping rate', 'bulcommerce' ), $s, Settings::rate_choices() + array( Settings::RATE_OF_GOODS => __( 'As the goods (delivery follows what it delivers)', 'bulcommerce' ) ) );
					$this->choice( 'fee_vat_rate', __( 'Fees rate (e.g. cash-on-delivery fee)', 'bulcommerce' ), $s, Settings::rate_choices() );
					$this->field( 'extra_vat_rates', __( 'Other rates your shop uses', 'bulcommerce' ), $s, __( 'e.g. 5, 22', 'bulcommerce' ), __( 'Rates beyond 20, 9 and 0, as percents separated by commas. They are then offered everywhere a rate is chosen, here and on a product, so a rate the state introduces can be used the day it does rather than when an update arrives.', 'bulcommerce' ) );
					$this->field( 'zero_rate_basis', __( 'Legal basis for 0% / exempt lines', 'bulcommerce' ), $s );
					$this->choice(
						'digital_place',
						__( 'Digital services to consumers in other EU countries', 'bulcommerce' ),
						$s,
						array(
							'seller'   => __( 'Bulgarian VAT (up to EUR 10,000 a year, Art. 20б VAT Act)', 'bulcommerce' ),
							'customer' => __( 'VAT of the customer\'s country (above the threshold or chosen; OSS)', 'bulcommerce' ),
						),
						true
					);
					?>
					<div class="bulcom-field bulcom-field--wide">
						<span class="bulcom-field__label"><?php esc_html_e( 'Tax classes that are digital services', 'bulcommerce' ); ?></span>
						<div class="bulcom-check-cards">
							<?php foreach ( self::tax_classes() as $slug => $label ) : ?>
								<label class="bulcom-check-card"><input type="checkbox" name="<?php echo esc_attr( $this->name( 'digital_tax_classes' ) ); ?>[]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( in_array( $slug, explode( ',', $s['digital_tax_classes'] ), true ) ); ?>><span><?php echo esc_html( $label ); ?></span></label>
							<?php endforeach; ?>
						</div>
						<span class="bulcom-muted"><?php esc_html_e( 'Electronically supplied, telecommunication and broadcasting services. With "VAT of the customer\'s country", WooCommerce taxes these classes by the buyer\'s billing address (Art. 21, par. 6 VAT Act) and documents name the place of supply; the rates of the EU countries must be set in WooCommerce → Settings → Tax.', 'bulcommerce' ); ?></span>
					</div>
				</div>
			</div>
		</section>
		<script>
		( function () {
			var reg = document.querySelector( 'input[name*="seller_vat_registered"]' );
			if ( ! reg ) { return; }
			function sync() {
				document.querySelectorAll( '[data-bulcom-vat-when]' ).forEach( function ( box ) {
					var wantReg = 'registered' === box.getAttribute( 'data-bulcom-vat-when' );
					box.hidden = wantReg !== reg.checked;
				} );
			}
			reg.addEventListener( 'change', sync );
			sync();

			// The legal-basis dropdown: a real <select> feeds the saved (hidden) value; "Other" reveals a
			// free-text box so an accountant can still enter a different wording.
			var hidden = document.getElementById( 'bulcom-non_vat_basis' );
			var sel    = document.getElementById( 'bulcom-non_vat_basis-select' );
			var custom = document.getElementById( 'bulcom-non_vat_basis-custom' );
			if ( hidden && sel && custom ) {
				var syncBasis = function () {
					var other = '__custom' === sel.value;
					custom.hidden = ! other;
					hidden.value = other ? custom.value : sel.value;
				};
				sel.addEventListener( 'change', syncBasis );
				custom.addEventListener( 'input', syncBasis );
				syncBasis();
			}
		} )();
		</script>
		<?php
	}

	private function section_documents( array $s ): void {
		?>
		<section class="bulcom-settings-section" id="documents">
			<h2><?php esc_html_e( 'Documents', 'bulcommerce' ); ?></h2>
			<div class="bulcom-toggles">
				<?php
				$this->toggle(
					'documents',
					__( 'Issue documents', 'bulcommerce' ),
					__( 'The whole documents side in one switch. Off, the plugin issues nothing - automatically or by hand - shows the buyer nothing, and the checkout stops asking who the invoice is for. Documents issued earlier are kept and still open.', 'bulcommerce' ),
					$s
				);
				?>
			</div>
			<?php if ( \BulCommerce\Documents\DemoMode::on() && Settings::yes( 'documents' ) ) : ?>
				<p class="bulcom-alert" style="margin:8px 0 0">
					<?php esc_html_e( 'Demo mode is on: nothing is being issued and nothing is numbered, on either checkout. A real sale made now gets no document, so switch it off as soon as the shop goes live.', 'bulcommerce' ); ?>
					<a href="<?php echo esc_url( \BulCommerce\Documents\DemoMode::page_url() ); ?>"><?php esc_html_e( 'Open demo mode', 'bulcommerce' ); ?></a>
				</p>
			<?php else : ?>
				<p class="bulcom-muted" style="margin:8px 0 0">
					<?php esc_html_e( 'Setting the shop up? Demo mode takes the orders as usual and issues nothing, so no number is spent on a test.', 'bulcommerce' ); ?>
					<a href="<?php echo esc_url( \BulCommerce\Documents\DemoMode::page_url() ); ?>"><?php esc_html_e( 'Open demo mode', 'bulcommerce' ); ?></a>
				</p>
			<?php endif; ?>
			<?php if ( ! Settings::yes( 'documents' ) ) : ?>
				<p class="bulcom-alert" style="margin:8px 0 0">
					<?php esc_html_e( 'Documents are off, so nothing below applies until you switch them back on. An e-shop under Ordinance N-18 documents every sale paid by card, bank or postal money transfer - leave this off only if those sales are documented elsewhere.', 'bulcommerce' ); ?>
				</p>
			<?php endif; ?>
			<div class="bulcom-fields">
				<?php
				$this->choice( 'issue_on_status', __( 'Issue invoice automatically when the order becomes', 'bulcommerce' ), $s, array( 'manual' => __( 'Never - issue manually', 'bulcommerce' ), 'placed' => __( 'Placed (as soon as the order is made)', 'bulcommerce' ) ) + $this->statuses() );
				$this->choice(
					'individuals_document',
					__( 'Document for buyers who did not ask for an invoice', 'bulcommerce' ),
					$s,
					array(
						Settings::INDIVIDUALS_NONE    => __( 'None', 'bulcommerce' ),
						Settings::INDIVIDUALS_RECEIPT => __( 'Sales document (non-fiscal)', 'bulcommerce' ),
						Settings::INDIVIDUALS_INVOICE => __( 'Invoice to the individual', 'bulcommerce' ),
					)
				);
				$this->choice( 'receipt_on_status', __( 'Issue the sales document automatically when the order becomes', 'bulcommerce' ), $s, array( 'invoice' => __( 'As the invoice', 'bulcommerce' ), 'manual' => __( 'Never - issue manually', 'bulcommerce' ), 'placed' => __( 'Placed (as soon as the order is made)', 'bulcommerce' ) ) + $this->statuses() );
				$this->choice(
					'sales_document_title',
					__( 'What that document is called', 'bulcommerce' ),
					$s,
					array(
						Settings::SALES_TITLE_RECEIPT    => __( 'Sales document', 'bulcommerce' ),
						Settings::SALES_TITLE_GOODS_NOTE => __( 'Goods note', 'bulcommerce' ),
					)
				);
				$this->choice(
					'customer_documents',
					__( 'Who can open a customer document link', 'bulcommerce' ),
					$s,
					array(
						'key'   => __( 'Anyone with the order link (order key)', 'bulcommerce' ),
						'owner' => __( 'Registered buyers must be logged in as the order owner (guests still use the link)', 'bulcommerce' ),
						'off'   => __( 'Nobody - links off, documents open only from the order screen', 'bulcommerce' ),
					)
				);
				?>
			</div>
			<?php if ( Settings::INDIVIDUALS_NONE === $s['individuals_document'] ) : ?>
				<p class="bulcom-alert" style="margin:8px 0 0"><?php esc_html_e( 'With "None", orders of buyers who did not ask for an invoice get no document and are not in the NRA audit file. An e-shop under Ordinance N-18 documents every sale paid by card, bank or postal money transfer; choose the sales document unless every such sale gets a fiscal receipt.', 'bulcommerce' ); ?></p>
			<?php endif; ?>
			<div class="bulcom-toggles">
				<?php
				$this->toggle( 'credit_note_on_cancel', __( 'Credit note on cancellation', 'bulcommerce' ), __( 'Issue a credit note for the uncredited amount when an invoiced order is cancelled. Refunds always get a credit note.', 'bulcommerce' ), $s );
				$this->toggle( 'issue_confirmation', __( 'Order confirmation', 'bulcommerce' ), __( 'Issue an order confirmation document when an order is placed.', 'bulcommerce' ), $s );
				$this->toggle( 'customer_proforma', __( 'Customer proforma', 'bulcommerce' ), __( 'Let customers generate a proforma invoice for unpaid orders from their account.', 'bulcommerce' ), $s );
				$this->toggle( 'email_document_links', __( 'Links in emails', 'bulcommerce' ), __( 'Add links to issued documents in customer order emails.', 'bulcommerce' ), $s );
				$this->toggle( 'email_attach_pdf', __( 'PDF attachments', 'bulcommerce' ), __( 'The invoice or sales document is attached as a PDF to the customer\'s order e-mails, and credit notes to the refund e-mails.', 'bulcommerce' ), $s );
				$this->toggle( 'foreign_currency_invoices', __( 'Invoices for orders in other currencies', 'bulcommerce' ), __( 'Documents for orders in another currency are issued in euro, at the ECB rate of the tax event; credit notes use the rate of their invoice.', 'bulcommerce' ), $s );
				$this->toggle( 'n18_documents', __( 'Documents under Ordinance Н-18 with a QR code', 'bulcommerce' ), __( 'Orders paid by card get the transaction reference, the tax group of every line and the QR code of Appendix 18а on their document. Needs the e-shop number from the NRA.', 'bulcommerce' ), $s );
				$this->toggle( 'hide_free_shipping_lines', __( 'Leave free delivery lines out', 'bulcommerce' ), __( 'Delivery lines without an amount are left out. Charged delivery always stays: the document must add up to what was paid.', 'bulcommerce' ), $s );
				?>
			</div>
			<div class="bulcom-toggles" id="eu-vat" style="margin-top:14px">
				<?php
				$this->toggle(
					'eu_vat_regime',
					__( 'Companies from other EU countries', 'bulcommerce' ),
					__( 'A buyer who asks for an invoice with a VAT number from another EU country, confirmed in VIES, pays no Bulgarian VAT on services (art. 21, par. 2, reverse charge) and on goods sent to another member state (intra-Community supply, 0% under art. 53). Goods delivered in Bulgaria keep the VAT. The regime is stored on the order and can be changed there before the invoice is issued. Without WooCommerce taxes the price stays as it is and is invoiced at 0%.', 'bulcommerce' ),
					$s
				);
				?>
			</div>
			<?php if ( Settings::yes( 'eu_vat_regime' ) ) : ?>
				<p class="bulcom-alert" style="margin:10px 0 0"><?php esc_html_e( 'VIES confirms only that the VAT number is registered, not that the sale is without VAT. For intra-Community supplies keep the documents proving the transport to the other member state, and report both kinds in the VIES declaration.', 'bulcommerce' ); ?></p>
			<?php endif; ?>
		</section>

		<section class="bulcom-settings-section" id="document-look">
			<h2><?php esc_html_e( 'Document layout', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted"><?php esc_html_e( 'Printed on documents issued from now on; issued documents keep what they were issued with.', 'bulcommerce' ); ?></p>
			<?php
			$logo_id  = (int) $s['document_logo'];
			$logo_url = $logo_id ? (string) wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
			?>
			<div class="bulcom-doc-look">
				<div class="bulcom-doc-look__col" data-bulcom-doc-logo>
					<span class="bulcom-field__label"><?php esc_html_e( 'Logo on documents', 'bulcommerce' ); ?></span>
					<div class="bulcom-inline-controls">
						<span class="bulcom-doc-logo" data-empty="<?php esc_attr_e( 'No logo yet', 'bulcommerce' ); ?>" data-bulcom-doc-logo-preview><?php echo '' !== $logo_url ? '<img src="' . esc_url( $logo_url ) . '" alt="">' : ''; ?></span>
						<input type="hidden" name="<?php echo esc_attr( $this->name( 'document_logo' ) ); ?>" value="<?php echo esc_attr( $logo_id ? (string) $logo_id : '' ); ?>" data-bulcom-doc-logo-input>
						<div class="bulcom-doc-logo__actions">
							<button type="button" class="bulcom-btn bulcom-btn--soft bulcom-btn--small" data-bulcom-doc-logo-pick><?php esc_html_e( 'Choose image', 'bulcommerce' ); ?></button>
							<button type="button" class="bulcom-link-btn" data-bulcom-doc-logo-remove <?php echo $logo_id ? '' : 'hidden'; ?>><?php esc_html_e( 'Remove', 'bulcommerce' ); ?></button>
						</div>
					</div>
					<span class="bulcom-muted"><?php esc_html_e( 'Top left on every invoice, credit note and other PDF document. A PNG with a transparent background, up to about 600 px wide, looks best.', 'bulcommerce' ); ?></span>
				</div>

				<div class="bulcom-doc-look__col">
					<div class="bulcom-field">
						<label for="bulcom-payment_due_days"><?php esc_html_e( 'Payment due (days)', 'bulcommerce' ); ?></label>
						<input type="number" min="1" max="365" id="bulcom-payment_due_days" name="<?php echo esc_attr( $this->name( 'payment_due_days' ) ); ?>" value="<?php echo esc_attr( $s['payment_due_days'] ); ?>">
						<span class="bulcom-muted"><?php esc_html_e( 'Days from the issue date printed as the due date on invoices and proformas of unpaid orders. Empty = no due date.', 'bulcommerce' ); ?></span>
					</div>
					<div class="bulcom-field">
						<label for="bulcom-document_id_code"><?php esc_html_e( 'Identification code', 'bulcommerce' ); ?></label>
						<input type="text" maxlength="50" id="bulcom-document_id_code" name="<?php echo esc_attr( $this->name( 'document_id_code' ) ); ?>" value="<?php echo esc_attr( $s['document_id_code'] ); ?>">
						<span class="bulcom-muted"><?php esc_html_e( 'Printed on invoices and credit notes under the name of the person who issued them, instead of a signature (a signature and stamp are not required on invoices).', 'bulcommerce' ); ?></span>
					</div>
				</div>

				<div class="bulcom-doc-look__col">
					<div class="bulcom-field">
						<label for="bulcom-document_footer"><?php esc_html_e( 'Text at the end of documents', 'bulcommerce' ); ?></label>
						<textarea id="bulcom-document_footer" rows="5" maxlength="500" name="<?php echo esc_attr( $this->name( 'document_footer' ) ); ?>"><?php echo esc_textarea( $s['document_footer'] ); ?></textarea>
						<span class="bulcom-muted"><?php esc_html_e( 'Small text at the bottom of every document, e.g. a note or terms. The seller\'s IBAN is already printed from the company details.', 'bulcommerce' ); ?></span>
					</div>
				</div>
			</div>
			<div class="bulcom-toggles">
				<?php $this->toggle( 'amount_in_words', __( 'Total in words', 'bulcommerce' ), __( 'The amount to pay written in words under the totals ("сто двадесет и пет евро и 50 цента").', 'bulcommerce' ), $s ); ?>
				<?php $this->toggle( 'document_subtotals', __( 'Goods and delivery shown apart', 'bulcommerce' ), __( 'Above the amount to pay the document first adds up the goods, then the delivery and any fees. Shown only on documents that have delivery or a fee.', 'bulcommerce' ), $s ); ?>
			</div>
			<div class="bulcom-subnav" style="margin-top:14px">
				<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( AdminApp::url( \BulCommerce\Accounting\ArchivePage::SLUG ) ); ?>"><?php esc_html_e( 'Document archive and accountant', 'bulcommerce' ); ?> →</a>
				<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( AdminApp::url( NraAuditPage::SLUG ) ); ?>"><?php esc_html_e( 'NRA audit file', 'bulcommerce' ); ?> →</a>
				<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="<?php echo esc_url( AdminApp::url( \BulCommerce\Accounting\MicroinvestPage::SLUG ) ); ?>"><?php esc_html_e( 'Microinvest export', 'bulcommerce' ); ?> →</a>
				<a class="bulcom-btn bulcom-btn--soft bulcom-btn--small" href="#numbering"><?php esc_html_e( 'Numbering', 'bulcommerce' ); ?> ↓</a>
			</div>
		</section>
		<?php
	}

	private function section_checkout( array $s ): void {
		$row = function ( string $key, string $title, string $help, string $input ): void {
			printf(
				'<label class="bulcom-setting-row" for="bulcom-%1$s"><span class="bulcom-setting-row__text"><span class="bulcom-setting-row__title">%2$s</span><span class="bulcom-setting-row__help">%3$s</span></span>%4$s</label>',
				esc_attr( $key ),
				esc_html( $title ),
				esc_html( $help ),
				$input // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
			);
		};
		$switch = fn( string $key ): string => sprintf( '<input type="checkbox" class="bulcom-switch" id="bulcom-%1$s" name="%2$s" value="yes" %3$s>', esc_attr( $key ), esc_attr( $this->name( $key ) ), checked( 'yes', $s[ $key ], false ) );
		?>
		<section class="bulcom-settings-section" id="checkout">
			<h2><?php esc_html_e( 'Checkout', 'bulcommerce' ); ?></h2>

			<div class="bulcom-setting-group">
				<p class="bulcom-setting-group__title"><?php esc_html_e( 'Address', 'bulcommerce' ); ?></p>
				<?php
				// The compact checkout: off stores "standard" (the hidden input), on stores "compact".
				$row(
					'checkout_layout',
					__( 'Hide the address fields with a courier delivery or pickup', 'bulcommerce' ),
					__( 'Country, region, town, postcode and address are hidden when the buyer chooses a courier office, locker or address from the courier list below, or pickup from the shop - the order address is filled from that choice.', 'bulcommerce' ),
					sprintf( '<input type="hidden" name="%1$s" value="standard"><input type="checkbox" class="bulcom-switch" id="bulcom-checkout_layout" name="%1$s" value="compact" %2$s>', esc_attr( $this->name( 'checkout_layout' ) ), checked( 'compact', $s['checkout_layout'], false ) )
				);
				$row(
					'no_address_undelivered',
					__( 'Do not ask for an address when there is nothing to deliver', 'bulcommerce' ),
					__( 'For an order of downloads or services only, the town, the address and the postcode are neither shown nor asked for. The country and the e-mail stay, because WooCommerce prices the VAT by the country and sends the order to the e-mail. Such an order carries no address, so an invoice issued for it has none either.', 'bulcommerce' ),
					$switch( 'no_address_undelivered' )
				);
				// Pointed out only to the shops it is for, and only while it is off: a merchant whose
				// download will not go through the checkout is looking for why, not reading the
				// address settings, and would never think to come here on their own.
				if ( \BulCommerce\Checkout\NoDeliveryAddress::hint_due() ) {
					printf(
						'<p class="bulcom-setting-hint">%s</p>',
						esc_html__( 'This shop sells downloads or services, which go nowhere and have no address: the setting above is the one for them.', 'bulcommerce' )
					);
				}
				?>
			</div>

			<p class="bulcom-muted" style="margin-top:12px">
				<?php
				printf(
					/* translators: %s: link to the Invoices and documents settings */
					esc_html__( 'Company invoice fields and VAT number checks (VIES) are in %s.', 'bulcommerce' ),
					'<a href="' . esc_url( self::section_url( 'documents' ) . '#customer-invoice' ) . '">' . esc_html__( 'Invoices and documents', 'bulcommerce' ) . '</a>'
				);
				?>
			</p>
			<p class="bulcom-muted" style="margin-top:6px"><?php esc_html_e( 'The look of the delivery options and the checkout layout are in Checkout design and Checkout template.', 'bulcommerce' ); ?></p>
		</section>
		<?php
	}

	/** The checkout rules for a customer's company invoice, shown with the invoice settings. */
	private function section_customer_invoice( array $s ): void {
		$row = function ( string $key, string $title, string $help, string $input ): void {
			printf(
				'<label class="bulcom-setting-row" for="bulcom-%1$s"><span class="bulcom-setting-row__text"><span class="bulcom-setting-row__title">%2$s</span><span class="bulcom-setting-row__help">%3$s</span></span>%4$s</label>',
				esc_attr( $key ),
				esc_html( $title ),
				esc_html( $help ),
				$input // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
			);
		};
		$switch = fn( string $key ): string => sprintf( '<input type="checkbox" class="bulcom-switch" id="bulcom-%1$s" name="%2$s" value="yes" %3$s>', esc_attr( $key ), esc_attr( $this->name( $key ) ), checked( 'yes', $s[ $key ], false ) );
		$outage = '';
		foreach ( array( Settings::VIES_OUTAGE_ACCEPT => __( 'Accept the VAT number and alert me to verify it', 'bulcommerce' ), Settings::VIES_OUTAGE_BLOCK => __( 'Ask the buyer to try again later', 'bulcommerce' ) ) as $value => $text ) {
			$outage .= sprintf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( $value ), selected( $value, $s['vies_on_outage'], false ), esc_html( $text ) );
		}
		?>
		<section class="bulcom-settings-section" id="customer-invoice">
			<h2><?php esc_html_e( 'Customer\'s company invoice', 'bulcommerce' ); ?></h2>
			<p class="bulcom-muted" style="margin:-6px 0 12px"><?php esc_html_e( 'What a buyer fills in at the checkout when they ask for a company invoice - not your own company details above.', 'bulcommerce' ); ?></p>

			<div class="bulcom-setting-group">
				<p class="bulcom-setting-group__title"><?php esc_html_e( 'Company invoice fields', 'bulcommerce' ); ?></p>
				<?php
				$row( 'mol_required', __( 'Require MOL', 'bulcommerce' ), __( 'Make the managing person field mandatory for company invoices.', 'bulcommerce' ), $switch( 'mol_required' ) );
				$row( 'vat_number_required', __( 'Require a VAT number', 'bulcommerce' ), __( 'A buyer who asks for a company invoice must enter a VAT number. Leave off for companies that are not registered for VAT.', 'bulcommerce' ), $switch( 'vat_number_required' ) );
				$row( 'hide_wc_company', __( 'Hide WooCommerce\'s "Company name" field', 'bulcommerce' ), __( 'The company for an invoice is entered in the invoice fields ("I need an invoice for a company"); WooCommerce\'s own optional company field in the address only repeats it. Off: WooCommerce\'s setting for that field applies.', 'bulcommerce' ), $switch( 'hide_wc_company' ) );
				?>
			</div>

			<div class="bulcom-setting-group">
				<p class="bulcom-setting-group__title"><?php esc_html_e( 'VAT numbers in VIES', 'bulcommerce' ); ?></p>
				<?php
				$row( 'vies_check', __( 'Check VAT numbers in VIES', 'bulcommerce' ), __( 'Off: only the format of the VAT number is checked, and company details are not filled in from the EU register.', 'bulcommerce' ), $switch( 'vies_check' ) );
				$row( 'vies_on_outage', __( 'When EU VIES is unavailable', 'bulcommerce' ), __( 'VIES is sometimes down for maintenance; choose whether the order goes through meanwhile.', 'bulcommerce' ), sprintf( '<select id="bulcom-vies_on_outage" name="%1$s">%2$s</select>', esc_attr( $this->name( 'vies_on_outage' ) ), $outage ) );
				?>
			</div>
		</section>
		<?php
	}

	private function section_numbering(): void {
		?>
		<section class="bulcom-settings-section" id="numbering">
			<h2><?php esc_html_e( 'Numbering', 'bulcommerce' ); ?></h2>
			<?php \BulCommerce\Install\NumberingCheck::form(); ?>
			<p class="bulcom-muted"><?php esc_html_e( 'If you are moving from other software, set the next number before the first document is issued here. After that the sequence is locked to prevent gaps or reuse.', 'bulcommerce' ); ?></p>
			<p class="bulcom-muted"><?php esc_html_e( 'Invoices and credit notes share one 10-digit series, as art. 78 of the Regulations for the VAT Act requires.', 'bulcommerce' ); ?></p>
			<div class="bulcom-table-wrap" style="margin-top:12px">
				<table class="bulcom-table">
					<thead><tr><th><?php esc_html_e( 'Series', 'bulcommerce' ); ?></th><th><?php esc_html_e( 'Next number', 'bulcommerce' ); ?></th><th></th></tr></thead>
					<tbody>
					<?php foreach ( $this->repository()->next_numbers() as $series => $next ) : ?>
						<tr>
							<td><?php echo esc_html( DocumentType::series_label( $series ) ); ?></td>
							<td><code><?php echo esc_html( DocumentType::format_number( $next ) ); ?></code></td>
							<td>
								<?php if ( 0 === $this->repository()->count_in_series( $series ) ) : ?>
									<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:6px;margin:0">
										<?php wp_nonce_field( 'bulcom_series_start' ); ?>
										<input type="hidden" name="action" value="bulcom_series_start">
										<input type="hidden" name="series" value="<?php echo esc_attr( $series ); ?>">
										<input type="number" name="next_number" min="1" max="9999999999" value="<?php echo esc_attr( (string) $next ); ?>" style="width:150px">
										<button class="bulcom-btn bulcom-btn--ghost bulcom-btn--small"><?php esc_html_e( 'Set', 'bulcommerce' ); ?></button>
									</form>
								<?php else : ?>
									<span class="bulcom-badge"><?php esc_html_e( 'Locked', 'bulcommerce' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</div>
			<?php
			$next     = $this->repository()->next_numbers();
			$invoices = (int) ( $next[ DocumentType::INVOICE ] ?? 1 );
			$sales    = (int) ( $next[ DocumentType::RECEIPT ] ?? 1 );
			// Both series count from where they started; if the lower one can reach the start of the other, numbers repeat.
			// Warn as soon as the shop is set to issue sales documents (not only once the series exists), so the start can
			// still be set - once the first sales document is issued its series can no longer be renumbered.
			$will_issue_sales = Settings::INDIVIDUALS_RECEIPT === Settings::get( 'individuals_document' );
			if ( ( isset( $next[ DocumentType::RECEIPT ] ) || $will_issue_sales ) && abs( $invoices - $sales ) < 1000000 ) :
				?>
				<p class="bulcom-alert" style="margin:10px 0 0"><?php esc_html_e( 'Invoices and sales documents number close to each other, so the same number can belong to an invoice and a sales document. The NRA audit file lists both kinds; keep them apart, e.g. sales documents from 5000000001, set before the first sales document is issued.', 'bulcommerce' ); ?></p>
			<?php endif; ?>
			<?php if ( ! Settings::yes( 'shared_invoice_series' ) ) : ?>
				<p class="bulcom-alert" style="margin:10px 0 0"><?php esc_html_e( 'Credit notes here have a series of their own, left from an earlier version. Art. 78 of the Regulations for the VAT Act requires one continuous series for invoices and their notes, and issued numbers cannot be changed; talk to your accountant about how to go on.', 'bulcommerce' ); ?></p>
			<?php endif; ?>
		</section>
		<?php
	}

	private function render_health(): void {
		$problems = array();
		$engine = Schema::engine_problem();
		if ( $engine ) {
			$problems[] = $engine;
		}
		foreach ( $problems as $problem ) {
			echo '<div class="bulcom-flash bulcom-flash--error" style="margin:0 0 12px">' . esc_html( $problem ) . '</div>';
		}
		// Older WooCommerce cannot show the block checkout's company fields only when the box is ticked.
		if ( ! class_exists( \Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFieldsSchema\Validation::class ) && class_exists( \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::class ) && \Automattic\WooCommerce\Blocks\Utils\CartCheckoutUtils::is_checkout_block_default() ) {
			echo '<div class="bulcom-info" style="margin:0 0 12px"><span class="bulcom-info__icon">i</span><p>' . esc_html__( 'Your store uses the block-based checkout. Company invoice fields are shown there as always-visible optional fields (they are validated only when "I need an invoice" is ticked). On the classic checkout they appear only when the box is ticked.', 'bulcommerce' ) . '</p></div>';
		}
	}

	/** @return array<string,string> */
	/** @return array<string,string> WooCommerce tax class slug ("" = standard is kept as "standard") => name */
	public static function tax_classes(): array {
		$out = array( 'standard' => __( 'Standard rate', 'bulcommerce' ) );
		if ( class_exists( '\WC_Tax' ) ) {
			foreach ( \WC_Tax::get_tax_classes() as $name ) {
				$out[ sanitize_title( $name ) ] = $name;
			}
		}
		return $out;
	}

	/**
	 * The statuses a document or a fiscal receipt can be made on.
	 *
	 * Asked of the shop rather than of WooCommerce: this is read while the settings are saved, and on a
	 * FluentCart-only shop calling WooCommerce's own list by name was a fatal error that took the setup
	 * wizard down on its last step.
	 *
	 * @return array<string,string>
	 */
	private function statuses(): array {
		// Whatever this shop has already been told to issue on stays on offer, so that a word a shop
		// without WooCommerce cannot list is not quietly swapped for the default on the next save.
		$out = \BulCommerce\Orders\SaleOrders::statuses_with(
			array_diff(
				array( Settings::get( 'issue_on_status' ), Settings::get( 'receipt_on_status' ) ),
				array( 'manual', 'placed', 'invoice' ) // answers of their own, not states of an order
			)
		);
		// The states an order ends in badly: nothing is issued on those, so they are not offered.
		unset( $out['cancelled'], $out['refunded'], $out['failed'], $out['pending'], $out['checkout-draft'] );
		return $out;
	}

	private function name( string $key ): string {
		return Settings::OPTION . '[' . $key . ']';
	}

	private function field( string $key, string $label, array $s, string $placeholder = '', string $help = '' ): void {
		printf(
			'<div class="bulcom-field"><label for="bulcom-%1$s">%2$s</label><input type="text" id="bulcom-%1$s" name="%3$s" value="%4$s" placeholder="%5$s">%6$s</div>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $this->name( $key ) ),
			esc_attr( $s[ $key ] ),
			esc_attr( $placeholder ),
			'' !== $help ? '<span class="bulcom-muted">' . esc_html( $help ) . '</span>' : ''
		);
	}

	private function toggle( string $key, string $label, string $help, array $s ): void {
		printf(
			'<label class="bulcom-toggle"><span class="bulcom-toggle__text"><span class="bulcom-toggle__title">%1$s</span><span class="bulcom-toggle__help">%2$s</span></span><input type="checkbox" class="bulcom-switch" name="%3$s" value="yes" %4$s></label>',
			esc_html( $label ),
			esc_html( $help ),
			esc_attr( $this->name( $key ) ),
			checked( 'yes', $s[ $key ], false )
		);
	}

	/** @param array<string,string> $choices */
	private function choice( string $key, string $label, array $s, array $choices, bool $wide = false ): void {
		$options = '';
		foreach ( $choices as $value => $text ) {
			$options .= sprintf( '<option value="%1$s" %2$s>%3$s</option>', esc_attr( (string) $value ), selected( (string) $value, $s[ $key ], false ), esc_html( $text ) );
		}
		printf(
			'<div class="bulcom-field%5$s"><label for="bulcom-%1$s">%2$s</label><select id="bulcom-%1$s" name="%3$s">%4$s</select></div>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( $this->name( $key ) ),
			$options, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
			$wide ? ' bulcom-field--wide' : ''
		);
	}
}
