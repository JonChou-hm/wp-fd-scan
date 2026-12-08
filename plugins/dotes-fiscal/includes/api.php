<?php
/**
 * Public API of Dotes Fiscal, for NF-e issuers and other plugins.
 *
 * Check that the plugin is active with defined( 'DOTES_FISCAL_VERSION' )
 * (or function_exists() on the function you need) before calling.
 *
 * Certificate
 *
 *   dotes_fiscal_certificado_caminho(): string
 *       Absolute path of the A1 certificate file (.pfx) in the private folder,
 *       or '' when there is no certificate (or the file is gone).
 *
 *   dotes_fiscal_certificado_senha(): ?string
 *       Password of the certificate: the DOTES_NFE_CERT_SENHA constant when
 *       defined, else the password stored encrypted (sodium secretbox, key
 *       derived from AUTH_KEY + SECURE_AUTH_KEY). Null when unknown or when it
 *       no longer decrypts (salts changed: the user types it again in
 *       Dotes Fiscal > Certificate). Never log, e-mail or print it.
 *
 *   dotes_fiscal_certificado_info(): ?array
 *       array{ holder: string, cnpj: string (14 digits or ''),
 *              valid_until: string (ISO 8601, UTC), days_left: int (calendar
 *              days in the site time zone, 0 on the last day and after) }
 *       or null when there is no certificate.
 *
 * Products
 *
 *   dotes_fiscal_produto_fiscal( WC_Product|int $product ): ?array
 *       Fiscal fields in effect, keyed ncm, origem, cest, unidade, gtin,
 *       cfop_interno, cfop_interestadual, csosn, fcp ('yes'|'no'|''),
 *       cclasstrib (IBS/CBS tax classification of the tax reform, 6 digits,
 *       since 1.1.0). Digits only, '' when empty. A variation uses its own
 *       value or, when empty, the value of its parent product (except gtin,
 *       which never inherits).
 *       Meta keys: _dotes_nfe_ncm, _dotes_nfe_origem, _dotes_nfe_cest,
 *       _dotes_nfe_unidade, _dotes_nfe_gtin, _dotes_nfe_cfop_interno,
 *       _dotes_nfe_cfop_interestadual, _dotes_nfe_csosn, _dotes_nfe_fcp,
 *       _dotes_nfe_cclasstrib.
 *       Dotes_Fiscal_Cclasstrib::find( $code ) and ::problem( $code, $ncm )
 *       give the official description and CST, and check the code against
 *       the NCM.
 *
 * Company
 *
 *   dotes_fiscal_emitente(): array
 *       array{ cnpj: string, ie: string, legal_name: string } as typed in
 *       Dotes Fiscal > Settings (stored only, never sent anywhere).
 *
 * Constant: DOTES_FISCAL_VERSION (plugin version).
 *
 * Filters: dotes_fiscal_capability, dotes_fiscal_diagnostic_items,
 * dotes_fiscal_expiry_recipients, dotes_fiscal_product_fields_enabled,
 * dotes_fiscal_admin_tabs, dotes_fiscal_nfe_url.
 * Actions: dotes_fiscal_admin_tab_content_{tab}.
 *
 * @package DotesFiscal
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Absolute path of the A1 certificate file, or '' when there is none.
 *
 * @return string
 */
function dotes_fiscal_certificado_caminho() {
	return Dotes_Fiscal_Certificate::path();
}

/**
 * Password of the A1 certificate, or null when unknown.
 *
 * @return string|null
 */
function dotes_fiscal_certificado_senha() {
	return Dotes_Fiscal_Certificate::password();
}

/**
 * Holder, CNPJ, expiry (ISO 8601) and days left of the certificate, or null.
 *
 * @return array{holder:string,cnpj:string,valid_until:string,days_left:int}|null
 */
function dotes_fiscal_certificado_info() {
	return Dotes_Fiscal_Certificate::info();
}

/**
 * Fiscal fields in effect for a product or variation.
 *
 * @param WC_Product|int $product Product, variation or ID.
 * @return array<string,string>|null
 */
function dotes_fiscal_produto_fiscal( $product ) {
	return Dotes_Fiscal_Fields::effective_values( $product );
}

/**
 * Company basics typed in the Settings tab.
 *
 * @return array{cnpj:string,ie:string,legal_name:string}
 */
function dotes_fiscal_emitente() {
	$settings = Dotes_Fiscal_Settings::get_all();
	return array(
		'cnpj'       => (string) $settings['cnpj'],
		'ie'         => (string) $settings['ie'],
		'legal_name' => (string) $settings['legal_name'],
	);
}
