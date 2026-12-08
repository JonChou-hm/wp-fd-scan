<?php
/**
 * „Vezi produsele importate”: lista de produse WooCommerce filtrată pe un import (`?smie_job=<uuid>`).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Admin;

use SavuMarius\ImportExport\Engine\Importer;
use SavuMarius\ImportExport\Jobs\JobRepository;
use SavuMarius\ImportExport\Rest\Controller;
use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Filtrul și mesajul de deasupra listei.
 */
class ProductsFilter {

	/**
	 * Parametrul din URL.
	 */
	const PARAM = 'smie_job';

	/**
	 * Înregistrează hook-urile.
	 */
	public function register() {
		add_action( 'pre_get_posts', array( $this, 'filter' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );
	}

	/**
	 * UUID-ul din URL (doar pe lista de produse din admin).
	 *
	 * @return string
	 */
	private static function current() {
		global $pagenow;
		if ( ! is_admin() || 'edit.php' !== $pagenow || ! isset( $_GET[ self::PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- doar filtrare.
			return '';
		}
		$uuid = sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return preg_match( '/^[0-9a-f-]{36}$/i', $uuid ) ? $uuid : '';
	}

	/**
	 * Filtrează interogarea principală a listei de produse.
	 *
	 * @param WP_Query $query Interogarea.
	 */
	public function filter( $query ) {
		$uuid = self::current();
		if ( '' === $uuid || ! $query->is_main_query() || 'product' !== $query->get( 'post_type' ) ) {
			return;
		}
		$meta   = (array) $query->get( 'meta_query' );
		$meta[] = array(
			'key'   => Importer::META_JOB,
			'value' => $uuid,
		);
		$query->set( 'meta_query', $meta );
	}

	/**
	 * Mesajul de deasupra listei, cu link înapoi la toate produsele. Apare doar pe lista de produse deschisă din plugin
	 * („Vezi produsele importate”, cu parametrul din URL) și descrie filtrul activ, deci nu se salvează închiderea lui.
	 */
	public function notice() {
		$uuid   = self::current();
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( '' === $uuid || ! $screen || 'edit-product' !== $screen->id || ! current_user_can( Controller::CAP ) ) {
			return;
		}
		$job  = ( new JobRepository() )->get_by_uuid( $uuid );
		$name = $job ? $job['file_name'] : $uuid;
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html(
				sprintf(
					/* translators: %s: file name */
					__( 'Only the products created by the import of “%s” are shown (products that were only updated are not marked).', 'savu-marius-import-export' ),
					$name
				)
			),
			esc_url( admin_url( 'edit.php?post_type=product' ) ),
			esc_html__( 'Show all products', 'savu-marius-import-export' )
		);
	}
}
