<?php
/**
 * Settings page and catalog download.
 *
 * @package LynxCatalog
 */

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce → Lynx Catalog: supplier details, then one download button per format.
 */
final class Lynx_Catalog_Export {

	const OPTION  = 'lynx_catalog_settings';
	const PAGE    = 'lynx-catalog';
	const ACTION  = 'lynx_catalog_download';
	const COUNTER = 'lynx_catalog_exports';
	const FORMATS = array(
		'cif'        => array( 'CIF 3.0 (SAP Ariba)', 'cif' ),
		'bmecat12'   => array( 'BMEcat 1.2', 'xml' ),
		'bmecat2005' => array( 'BMEcat 2005', 'xml' ),
	);

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'download' ) );
	}

	/**
	 * Settings, with defaults.
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge(
			array(
				'supplier_name'         => wp_strip_all_tags( get_bloginfo( 'name' ) ),
				'supplier_id'           => '',
				'supplier_id_domain'    => 'NetworkID',
				'buyer_name'            => '',
				'unit'                  => 'EA',
				'classification_system' => 'ECLASS-14.0',
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Menu under WooCommerce.
	 */
	public static function menu(): void {
		add_submenu_page( 'woocommerce', 'Lynx Catalog', 'Lynx Catalog', 'manage_woocommerce', self::PAGE, array( self::class, 'render' ) );
	}

	/**
	 * Register the option.
	 */
	public static function register(): void {
		add_filter( 'option_page_capability_' . self::PAGE, static fn() => 'manage_woocommerce' );
		register_setting( self::PAGE, self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( self::class, 'sanitize' ) ) );
	}

	/**
	 * Validate the settings form.
	 *
	 * @param mixed $input Raw values.
	 */
	public static function sanitize( $input ): array {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();
		$text    = static fn( string $key, int $max ) => mb_substr( sanitize_text_field( (string) ( $input[ $key ] ?? '' ) ), 0, $max );
		$unit    = Lynx_Catalog_Codes::clean( Lynx_Catalog_Codes::UNIT, $input['unit'] ?? '' );
		$system  = strtoupper( $text( 'classification_system', 30 ) );
		return array(
			'supplier_name'         => '' !== $text( 'supplier_name', 100 ) ? $text( 'supplier_name', 100 ) : $current['supplier_name'],
			'supplier_id'           => $text( 'supplier_id', 100 ),
			'supplier_id_domain'    => '' !== $text( 'supplier_id_domain', 50 ) ? $text( 'supplier_id_domain', 50 ) : 'NetworkID',
			'buyer_name'            => $text( 'buyer_name', 100 ),
			'unit'                  => '' !== $unit ? $unit : $current['unit'],
			'classification_system' => preg_match( '/^(ECLASS|UNSPSC)-[0-9.]+$/', $system ) ? $system : $current['classification_system'],
		);
	}

	/**
	 * Build the file for a format.
	 *
	 * @param string      $format      Key of FORMATS.
	 * @param array       $s           Settings.
	 * @param string|null $fingerprint Set to a hash of the catalog contents (products and settings, not the date).
	 * @param string      $unless      Previous fingerprint: when unchanged, nothing is built and null is returned.
	 * @return string|WP_Error|null File contents, the reason it cannot be built, or null when unchanged.
	 */
	public static function build( string $format, array $s, ?string &$fingerprint = null, string $unless = '' ) {
		$cif      = 'cif' === $format;
		$code_key = $cif || str_starts_with( $s['classification_system'], 'UNSPSC' ) ? Lynx_Catalog_Codes::UNSPSC : Lynx_Catalog_Codes::ECLASS;
		if ( $cif && '' === $s['supplier_id'] ) {
			return new WP_Error( 'supplier_id', __( 'Enter your Ariba Network ID (ANID) before exporting a CIF catalog.', 'lynx-catalog' ) );
		}
		$lines = Lynx_Catalog_Items::lines( $code_key, $s['unit'] );
		if ( ! $lines ) {
			return new WP_Error( 'empty', __( 'No published, purchasable product to export.', 'lynx-catalog' ) );
		}
		$missing = array_column( array_filter( $lines, static fn( $l ) => '' === $l['classification'] ), 'sku' );
		if ( $missing ) {
			return new WP_Error(
				'codes',
				sprintf(
					/* translators: 1: UNSPSC code or eCl@ss class, 2: number of products, 3: product references. */
					__( 'Missing %1$s for %2$d products: %3$s. Add it to their category or to the product.', 'lynx-catalog' ),
					Lynx_Catalog_Codes::UNSPSC === $code_key ? __( 'UNSPSC code', 'lynx-catalog' ) : __( 'eCl@ss class', 'lynx-catalog' ),
					count( $missing ),
					implode( ', ', array_slice( $missing, 0, 20 ) ) . ( count( $missing ) > 20 ? '…' : '' )
				)
			);
		}
		$fingerprint = md5( (string) wp_json_encode( array( $format, $lines, $s, get_woocommerce_currency(), get_locale() ) ) );
		if ( $fingerprint === $unless ) {
			return null;
		}
		$exports = (int) get_option( self::COUNTER, 0 ) + 1;
		update_option( self::COUNTER, $exports, false );
		$locale = get_locale();
		$header = array(
			'supplier_id'           => $s['supplier_id'],
			'supplier_id_domain'    => $s['supplier_id_domain'],
			'supplier_name'         => $s['supplier_name'],
			'buyer_name'            => $s['buyer_name'],
			'currency'              => get_woocommerce_currency(),
			'language'              => $cif ? $locale : self::language3( $locale ),
			'timestamp'             => wp_date( 'Y-m-d H:i:s' ),
			'catalog_id'            => substr( sanitize_title( $s['supplier_name'] ) ?: 'catalog', 0, 20 ),
			'catalog_version'       => sprintf( '%d.%d', intdiv( $exports, 1000 ) + 1, $exports % 1000 ),
			'catalog_name'          => $s['supplier_name'],
			'classification_system' => $s['classification_system'],
		);
		try {
			return $cif ? Lynx_Catalog_Cif::write( $header, $lines ) : Lynx_Catalog_Bmecat::write( $header, $lines, 'bmecat12' === $format ? '1.2' : '2005' );
		} catch ( InvalidArgumentException $e ) {
			return new WP_Error( 'invalid', $e->getMessage() );
		}
	}

	/**
	 * ISO 639-2 code for BMEcat (fr_FR → fra).
	 *
	 * @param string $locale WordPress locale.
	 */
	private static function language3( string $locale ): string {
		$map = array( 'fr' => 'fra', 'de' => 'deu', 'en' => 'eng', 'es' => 'spa', 'it' => 'ita', 'nl' => 'nld', 'pt' => 'por', 'pl' => 'pol' );
		return $map[ substr( $locale, 0, 2 ) ] ?? 'eng';
	}

	/**
	 * Download button handler.
	 */
	public static function download(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Access denied.', 'lynx-catalog' ), 403 );
		}
		check_admin_referer( self::ACTION );
		$format = sanitize_key( wp_unslash( $_POST['format'] ?? '' ) );
		if ( ! isset( self::FORMATS[ $format ] ) ) {
			wp_die( esc_html__( 'Unknown format.', 'lynx-catalog' ), 400 );
		}
		$file = self::build( $format, self::get() );
		if ( is_wp_error( $file ) ) {
			set_transient( 'lynx_catalog_error_' . get_current_user_id(), $file->get_error_message(), 60 );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
			exit;
		}
		nocache_headers();
		header( 'Content-Type: ' . ( 'cif' === $format ? 'text/plain' : 'application/xml' ) . '; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="catalog-' . $format . '-' . wp_date( 'Ymd-His' ) . '.' . self::FORMATS[ $format ][1] . '"' );
		echo $file; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- file download (CIF / XML), escaped by its writer.
		exit;
	}

	/**
	 * Settings page.
	 */
	public static function render(): void {
		$s     = self::get();
		$error = get_transient( 'lynx_catalog_error_' . get_current_user_id() );
		delete_transient( 'lynx_catalog_error_' . get_current_user_id() );
		$field = static function ( string $key, string $label, string $help ) use ( $s ): void {
			printf(
				'<tr><th scope="row"><label for="lynx-%1$s">%2$s</label></th><td><input id="lynx-%1$s" class="regular-text" name="%3$s[%1$s]" value="%4$s"><p class="description">%5$s</p></td></tr>',
				esc_attr( $key ),
				esc_html( $label ),
				esc_attr( self::OPTION ),
				esc_attr( $s[ $key ] ),
				esc_html( $help )
			);
		};
		?>
		<div class="wrap">
			<h1>Lynx Catalog</h1>
			<?php if ( is_string( $error ) ) : ?>
				<div class="notice notice-error"><p><?php echo esc_html( $error ); ?></p></div>
			<?php endif; ?>
			<?php settings_errors(); ?>
			<p><?php esc_html_e( 'Exports your published products as a static catalog for your customers\' procurement systems. Set the classification codes on your product categories (Products → Categories) or on each product.', 'lynx-catalog' ); ?></p>
			<form method="post" action="options.php">
				<?php settings_fields( self::PAGE ); ?>
				<table class="form-table" role="presentation">
					<?php
					$field( 'supplier_name', __( 'Supplier name', 'lynx-catalog' ), __( 'As known by your customer.', 'lynx-catalog' ) );
					$field( 'supplier_id', __( 'Ariba Network ID (ANID)', 'lynx-catalog' ), __( 'Required for CIF catalogs, for example AN01234567890.', 'lynx-catalog' ) );
					$field( 'supplier_id_domain', __( 'Supplier ID domain', 'lynx-catalog' ), __( 'NetworkID for an ANID; DUNS if your customer asks for your DUNS number.', 'lynx-catalog' ) );
					$field( 'buyer_name', __( 'Buyer name', 'lynx-catalog' ), __( 'Optional, written in BMEcat catalogs.', 'lynx-catalog' ) );
					$field( 'unit', __( 'Default order unit', 'lynx-catalog' ), __( 'UN/ECE code used when a product has none: EA (each), C62 (piece), BX (box)…', 'lynx-catalog' ) );
					$field( 'classification_system', __( 'BMEcat classification', 'lynx-catalog' ), __( 'ECLASS-<version> uses the eCl@ss classes, UNSPSC-<version> the UNSPSC codes. CIF catalogs always use UNSPSC.', 'lynx-catalog' ) );
					?>
				</table>
				<?php submit_button(); ?>
			</form>
			<h2><?php esc_html_e( 'Download the catalog', 'lynx-catalog' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>">
				<?php wp_nonce_field( self::ACTION ); ?>
				<?php foreach ( self::FORMATS as $key => $format ) : ?>
					<button type="submit" class="button" name="format" value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $format[0] ); ?></button>
				<?php endforeach; ?>
			</form>
			<?php Lynx_Catalog_Service::render(); ?>
		</div>
		<?php
	}
}
