<?php
/**
 * Order notes → Salesforce Notes.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Sync;

use Webkul\SalesforceConnector\Api\Client;

defined( 'ABSPATH' ) || exit;

/**
 * Creates / deletes notes on Salesforce records synced from an order.
 */
class Order_Notes {

	/**
	 * Create a note (classic Note or ContentNote) on a record.
	 *
	 * @param Client $client    Client.
	 * @param string $parent_id Parent record id.
	 * @param string $title     Title.
	 * @param string $body      Body.
	 * @param string $object    Note|ContentNote.
	 * @return string|\WP_Error Note id.
	 */
	public static function create( Client $client, $parent_id, $title, $body, $object = 'Note' ) {
		$title = wp_html_excerpt( $title ?: __( 'WooCommerce note', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), 80 );
		if ( 'ContentNote' === $object ) {
			$note_id = $client->create(
				'ContentNote',
				array(
					'Title'   => $title,
					'Content' => base64_encode( nl2br( esc_html( $body ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				)
			);
			if ( is_wp_error( $note_id ) ) {
				return $note_id;
			}
			$link = $client->create(
				'ContentDocumentLink',
				array(
					'ContentDocumentId' => $note_id,
					'LinkedEntityId'    => $parent_id,
					'ShareType'         => 'V',
				)
			);
			return is_wp_error( $link ) ? $link : $note_id;
		}
		return $client->create(
			'Note',
			array(
				'ParentId' => $parent_id,
				'Title'    => $title,
				'Body'     => wp_html_excerpt( $body, 32000 ),
			)
		);
	}

	/**
	 * Process a queued note event.
	 *
	 * @param int    $order_id Order.
	 * @param int    $note_id  Note.
	 * @param string $action   add|delete.
	 */
	public function process( $order_id, $note_id, $action ) {
		$map = wksfc()->object_map();

		if ( 'delete' === $action ) {
			foreach ( $map->for_wc( 'note', array( $note_id ) ) as $row ) {
				$client = wksfc()->client( $row->account_id );
				if ( is_wp_error( $client ) || '' === $row->sf_id ) {
					continue;
				}
				$result = $client->delete( $row->sf_object, $row->sf_id );
				wksfc()->logger()->log(
					array(
						'account_id' => (int) $row->account_id,
						'feed_id'    => (int) $row->feed_id,
						'wc_type'    => 'order',
						'wc_id'      => $order_id,
						'sf_object'  => $row->sf_object,
						'sf_id'      => $row->sf_id,
						'action'     => 'delete',
						'event'      => 'note_deleted',
						'status'     => is_wp_error( $result ) ? 'error' : 'success',
						'message'    => is_wp_error( $result ) ? $result->get_error_message() : __( 'Order note deleted in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
					)
				);
				$map->delete( $row->account_id, $row->feed_id, 'note', $note_id );
			}
			return;
		}

		$note = wc_get_order_note( $note_id );
		if ( ! $note ) {
			return;
		}
		foreach ( wksfc()->feeds()->all(
			array(
				'status' => 'active',
				'entity' => 'order',
			)
		) as $feed ) {
			if ( ! $feed->option( 'sync_notes' ) ) {
				continue;
			}
			$parent = $map->sf_id( $feed->account_id, $feed->id, 'order', $order_id );
			if ( '' === $parent || $map->sf_id( $feed->account_id, $feed->id, 'note', $note_id ) ) {
				continue;
			}
			$client = wksfc()->client( $feed->account_id );
			if ( is_wp_error( $client ) ) {
				continue;
			}
			$object = $feed->option( 'note.object', 'Note' );
			/* translators: %s: note author. */
			$title  = sprintf( __( 'Order note by %s', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), $note->added_by );
			$result = self::create( $client, $parent, $title, wp_strip_all_tags( $note->content ), $object );
			$ok     = ! is_wp_error( $result );
			if ( $ok ) {
				$map->set(
					array(
						'account_id' => $feed->account_id,
						'feed_id'    => $feed->id,
						'wc_type'    => 'note',
						'wc_id'      => $note_id,
						'sf_object'  => $object,
						'sf_id'      => $result,
					)
				);
			}
			wksfc()->logger()->log(
				array(
					'account_id' => $feed->account_id,
					'feed_id'    => $feed->id,
					'wc_type'    => 'order',
					'wc_id'      => $order_id,
					'sf_object'  => $object,
					'sf_id'      => $ok ? $result : '',
					'action'     => 'create',
					'event'      => 'note_added',
					'status'     => $ok ? 'success' : 'error',
					'message'    => $ok ? __( 'Order note added in Salesforce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) : $result->get_error_message(),
				)
			);
		}
	}
}
