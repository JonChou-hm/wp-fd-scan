<?php
/**
 * Three-step setup, F1 of the spec.
 *
 * @package GestorListo
 */

namespace GestorListo;

defined( 'ABSPATH' ) || exit;

/**
 * All three steps sit on one page, and each set of fields is shared with Ajustes.
 */
final class Setup {

	/**
	 * Nothing to hook yet.
	 */
	public static function hooks() {
	}

	/**
	 * Company fields.
	 *
	 * @param array $s Settings.
	 */
	public static function company_fields( array $s ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only: shows a notice after a rejected save.
		if ( isset( $_GET['nif'] ) ) {
			echo '<p class="aviso">' . esc_html__( 'This tax ID (NIF) doesn\'t look right. Please check it.', 'facilo-gestor-listo' ) . '</p>';
		}
		echo '<label>' . esc_html__( 'Legal name', 'facilo-gestor-listo' ) . ' <input type="text" name="nombre" value="' . esc_attr( $s['nombre'] ) . '" required></label>';
		echo '<label>' . esc_html__( 'Tax ID (NIF)', 'facilo-gestor-listo' ) . ' <input type="text" name="nif" value="' . esc_attr( $s['nif'] ) . '" required></label>';
		echo '<label>' . esc_html__( 'Type of business', 'facilo-gestor-listo' ) . ' <select name="tipo"><option value="sociedad"' . selected( $s['tipo'], 'sociedad', false ) . '>' . esc_html__( 'Company', 'facilo-gestor-listo' ) . '</option><option value="autonomo"' . selected( $s['tipo'], 'autonomo', false ) . '>' . esc_html__( 'Self-employed', 'facilo-gestor-listo' ) . '</option></select></label><p></p>';
	}

	/**
	 * Invoice source fields.
	 *
	 * @param array $s Settings.
	 */
	public static function invoice_fields( array $s ) {
		$found = Settings::source();
		/* translators: %s: name of the invoice plugin. */
		$text = $found->numbered() ? sprintf( __( 'We found %s. We\'ll read your invoices from there.', 'facilo-gestor-listo' ), $found->label() ) : Admin::no_invoice_plugin();
		echo '<p>' . esc_html( $text ) . '</p>';
		echo '<label>' . esc_html__( 'Invoice plugin', 'facilo-gestor-listo' ) . ' <select name="source">';
		foreach ( Settings::sources() as $source ) {
			if ( $source->detect() || 'meta' === $source->id() ) {
				echo '<option value="' . esc_attr( $source->id() ) . '"' . selected( $found->id(), $source->id(), false ) . '>' . esc_html( $source->label() ) . '</option>';
			}
		}
		echo '</select></label>';
		echo '<label>' . esc_html__( 'Tax ID (NIF) field on the order', 'facilo-gestor-listo' ) . ' <input type="text" name="nif_meta" value="' . esc_attr( '' !== (string) $s['nif_meta'] ? $s['nif_meta'] : Settings::detect_nif_field() ) . '"></label>';
		echo '<label>' . esc_html__( 'Other plugin: number field', 'facilo-gestor-listo' ) . ' <input type="text" name="number_meta" value="' . esc_attr( $s['number_meta'] ) . '"></label>';
		echo '<label>' . esc_html__( 'Other plugin: date field', 'facilo-gestor-listo' ) . ' <input type="text" name="date_meta" value="' . esc_attr( $s['date_meta'] ) . '"></label><p></p>';
	}

	/**
	 * Tax map fields.
	 *
	 * @param array $s Settings.
	 */
	public static function tax_fields( array $s ) {
		$rates = Settings::wc_rates();
		if ( ! $rates ) {
			echo '<p>' . esc_html__( 'Your shop has no taxes yet.', 'facilo-gestor-listo' ) . '</p>';
		}
		echo '<table class="izq"><tbody>';
		foreach ( $rates as $id => $rate ) {
			$kind = $s['tax_map'][ $id ] ?? Settings::suggest( $rate );
			echo '<tr><th scope="row">' . esc_html( $rate['name'] . ' · ' . Format::pct( $rate['pct'] ) . ' %' ) . '</th><td><select name="tax[' . (int) $id . ']"><option value="">' . esc_html__( 'Not assigned', 'facilo-gestor-listo' ) . '</option>';
			foreach ( array(
				'iva'     => __( 'VAT', 'facilo-gestor-listo' ),
				'recargo' => __( 'Surcharge', 'facilo-gestor-listo' ),
				'oss'     => 'OSS',
				'exento'  => __( 'Exempt', 'facilo-gestor-listo' ),
			) as $value => $label ) {
				echo '<option value="' . esc_attr( $value ) . '"' . selected( $kind, $value, false ) . '>' . esc_html( $label ) . '</option>';
			}
			echo '</select></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The setup page.
	 */
	public static function render() {
		$s = Settings::all();
		echo '<div class="gl"><div class="alto gl-pad-bottom"><div class="top gl-flush"><h1>' . esc_html__( 'Get your quarter ready in three steps', 'facilo-gestor-listo' ) . '</h1></div></div>';
		echo '<form class="f pasos" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'gestlisto_save' );
		echo '<input type="hidden" name="action" value="gestlisto_save"><input type="hidden" name="back" value="setup">';
		echo '<section class="bloque"><h3>' . esc_html__( '1. Your business', 'facilo-gestor-listo' ) . '</h3><p>' . esc_html__( 'These details appear in the files your gestor receives.', 'facilo-gestor-listo' ) . '</p>';
		self::company_fields( $s );
		echo '</section><section class="bloque"><h3>' . esc_html__( '2. Your invoices', 'facilo-gestor-listo' ) . '</h3>';
		self::invoice_fields( $s );
		echo '</section><section class="bloque"><h3>' . esc_html__( '3. Your taxes', 'facilo-gestor-listo' ) . '</h3><p>' . esc_html__( 'We\'ve sorted your taxes. If one doesn\'t fit, change it here.', 'facilo-gestor-listo' ) . '</p>';
		self::tax_fields( $s );
		echo '<p></p></section><p><button class="btn">' . esc_html__( 'See my quarter', 'facilo-gestor-listo' ) . '</button></p><p class="tranq">' . esc_html__( 'Gestor Listo only reads your data. It never creates or changes invoices or orders.', 'facilo-gestor-listo' ) . '</p></form></div>';
	}
}
