<?php
/**
 * Găsește imaginile în Media Library după titlu / nume fișier / URL / ID și, opțional, le descarcă
 * (port din v1.1: SMIE_Importer::find_image / images_for_row).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Engine;

defined( 'ABSPATH' ) || exit;

/**
 * Rezolvarea imaginilor unui rând.
 */
class ImageResolver {

	/**
	 * Sursa de căutare: auto | title | filename | url | id.
	 *
	 * @var string
	 */
	private $source;

	/**
	 * Descarcă din URL imaginile negăsite.
	 *
	 * @var bool
	 */
	private $download;

	/**
	 * Cache: "sursă|token" => ['id' => int, 'note' => string].
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Constructor.
	 *
	 * @param string $source   Sursa de căutare.
	 * @param bool   $download Descarcă imaginile negăsite.
	 */
	public function __construct( $source = 'auto', $download = false ) {
		$this->source   = in_array( $source, array( 'auto', 'title', 'filename', 'url', 'id' ), true ) ? $source : 'auto';
		$this->download = (bool) $download;
	}

	/**
	 * Caută o imagine.
	 *
	 * @param string $token  Valoarea din fișier.
	 * @param string $source title | filename | url | id.
	 * @return array{id: int, note: string}
	 */
	public function find( $token, $source ) {
		$key = $source . '|' . $token;
		if ( isset( $this->cache[ $key ] ) ) {
			return $this->cache[ $key ];
		}
		global $wpdb;
		$res = array(
			'id'   => 0,
			'note' => '',
		);
		switch ( $source ) {
			case 'id':
				$id = absint( $token );
				if ( $id && 'attachment' === get_post_type( $id ) ) {
					$res['id'] = $id;
				}
				break;
			case 'title':
				// Collation utf8mb4_unicode_ci: comparația e case-insensitive (lecția 28).
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_title = %s ORDER BY ID DESC", $token ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $ids ) {
					$res['id'] = (int) $ids[0];
					if ( count( $ids ) > 1 ) {
						/* translators: 1: number of images, 2: image title, 3: attachment ID */
						$res['note'] = sprintf( __( 'There are %1$d images titled “%2$s” — using the most recent one (ID %3$d).', 'savu-marius-import-export' ), count( $ids ), $token, $ids[0] );
					}
				}
				break;
			case 'filename':
				$file  = wp_basename( (string) strtok( $token, '?#' ) ); // Și din coada unui link, fără ?query.
				$cands = array( $file );
				if ( preg_match( '/^(.+)\.([a-z0-9]+)$/i', $file, $m ) ) {
					$cands[] = $m[1] . '-scaled.' . $m[2]; // Lecția 29.
				}
				foreach ( $cands as $c ) {
					$id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND ( meta_value = %s OR meta_value LIKE %s ) ORDER BY post_id DESC LIMIT 1", $c, '%/' . $wpdb->esc_like( $c ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( $id ) {
						$res['id'] = (int) $id;
						break;
					}
				}
				break;
			case 'url':
				$id = attachment_url_to_postid( $token );
				if ( $id ) {
					$res['id'] = (int) $id;
				}
				break;
		}
		$this->cache[ $key ] = $res;
		return $res;
	}

	/**
	 * Descarcă o imagine în Media Library.
	 *
	 * @param string $url URL-ul.
	 * @return int|\WP_Error
	 */
	private function sideload( $url ) {
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$id = media_sideload_image( esc_url_raw( $url ), 0, null, 'id' );
		return is_wp_error( $id ) ? $id : (int) $id;
	}

	/**
	 * Imaginile unui rând: prima e principala, restul galerie.
	 *
	 * @param array $row Rândul.
	 * @param bool  $dry true = fără descărcări.
	 * @return array{ids: int[], missing: string[], links: string[], notes: string[], info: string[], pending: int, tokens: int}
	 *         missing = imaginile negăsite; links = imaginile negăsite care au link, dar descărcarea e oprită
	 *         (s-ar putea descărca); info = mesaje informative (ex. „va fi descărcată”);
	 *         pending = imaginile care vor fi descărcate (doar la preview).
	 */
	public function for_row( array $row, $dry ) {
		$lists = array(
			'title'    => Row::split( Row::get( $row, 'images title' ) ),
			'filename' => Row::split( Row::get( $row, 'images filename' ) ),
			'url'      => Row::split( Row::get( $row, 'image url' ) ),
			'id'       => Row::split( Row::get( $row, 'images id' ) ),
		);
		$order = 'auto' === $this->source ? array( 'title', 'filename', 'url' ) : array( $this->source );
		$n     = 0;
		foreach ( $order as $s ) {
			$n = max( $n, count( $lists[ $s ] ) );
		}
		if ( $this->download ) {
			$n = max( $n, count( $lists['url'] ) );
		}
		$out = array(
			'ids'     => array(),
			'missing' => array(),
			'links'   => array(),
			'notes'   => array(),
			'info'    => array(),
			'pending' => 0,
			'tokens'  => $n,
		);
		for ( $i = 0; $i < $n; $i++ ) {
			$hit   = 0;
			$tried = array();
			foreach ( $order as $s ) {
				if ( ! isset( $lists[ $s ][ $i ] ) ) {
					continue;
				}
				$tried[] = $lists[ $s ][ $i ];
				$r       = $this->find( $lists[ $s ][ $i ], $s );
				if ( $r['note'] ) {
					$out['notes'][] = $r['note'];
				}
				if ( $r['id'] ) {
					$hit = $r['id'];
					break;
				}
			}
			if ( ! $hit && $this->download && isset( $lists['url'][ $i ] ) && wp_http_validate_url( $lists['url'][ $i ] ) ) {
				if ( $dry ) {
					/* translators: %s: image URL */
					$out['info'][] = sprintf( __( 'The image will be downloaded from its link: %s', 'savu-marius-import-export' ), $lists['url'][ $i ] );
					++$out['pending'];
					continue;
				}
				$sid = $this->sideload( $lists['url'][ $i ] );
				if ( is_wp_error( $sid ) ) {
					/* translators: 1: image URL, 2: error message */
					$out['notes'][] = sprintf( __( 'Download failed (%1$s): %2$s', 'savu-marius-import-export' ), $lists['url'][ $i ], $sid->get_error_message() );
				} else {
					$hit = $sid;

					$this->cache[ 'url|' . $lists['url'][ $i ] ] = array(
						'id'   => $sid,
						'note' => '',
					);
				}
			}
			if ( $hit ) {
				if ( ! in_array( $hit, $out['ids'], true ) ) {
					$out['ids'][] = $hit;
				}
			} elseif ( $tried ) {
				$label = implode( ' / ', array_unique( $tried ) );
				if ( ! $this->download && isset( $lists['url'][ $i ] ) && preg_match( '#^https?://#i', $lists['url'][ $i ] ) ) {
					$out['links'][] = $label;
				} else {
					$out['missing'][] = $label;
				}
			}
		}
		return $out;
	}
}
