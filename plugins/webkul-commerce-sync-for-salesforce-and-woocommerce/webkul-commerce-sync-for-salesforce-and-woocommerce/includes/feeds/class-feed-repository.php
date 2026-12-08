<?php
/**
 * Feed persistence and validation.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Feeds;

use Webkul\SalesforceConnector\Api\Soql;
use Webkul\SalesforceConnector\Installer;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD for wksfc_feeds.
 */
class Feed_Repository {

	/**
	 * Per-request cache.
	 *
	 * @var array<int,Feed>
	 */
	private $cache = array();

	/**
	 * Table.
	 *
	 * @return string
	 */
	private function table() {
		return Installer::tables()['feeds'];
	}

	/**
	 * Hydrate.
	 *
	 * @param object $row Row.
	 * @return Feed
	 */
	private function hydrate( $row ) {
		$f             = new Feed();
		$f->id         = (int) $row->id;
		$f->account_id = (int) $row->account_id;
		$f->name       = (string) $row->name;
		$f->sf_object  = (string) $row->sf_object;
		$f->status     = (string) $row->status;
		$f->entity     = (string) $row->entity;
		$f->events     = json_decode( (string) $row->events, true ) ?: array();
		$f->mapping    = json_decode( (string) $row->mapping, true ) ?: array();
		$f->filters    = self::normalize_filters( json_decode( (string) $row->filters, true ) );
		$f->options    = array_replace_recursive( Feed::default_options(), json_decode( (string) $row->options, true ) ?: array() );
		$f->priority   = (int) $row->priority;
		$f->created_at = (string) $row->created_at;
		$f->updated_at = (string) $row->updated_at;
		return $f;
	}

	/**
	 * Give stored filters the { enabled, groups } shape the editor and the runner expect,
	 * whatever the row holds (rows written outside the plugin may store `[]` or `{}`).
	 *
	 * @param mixed $filters Decoded filters.
	 * @return array
	 */
	private static function normalize_filters( $filters ) {
		$filters = is_array( $filters ) ? $filters : array();
		$groups  = array();
		foreach ( (array) ( $filters['groups'] ?? array() ) as $group ) {
			$conds = array_values( array_filter( (array) $group, 'is_array' ) );
			if ( $conds ) {
				$groups[] = $conds;
			}
		}
		return array(
			'enabled' => ! empty( $filters['enabled'] ),
			'groups'  => $groups,
		);
	}

	/**
	 * Get.
	 *
	 * @param int $id Id.
	 * @return Feed|null
	 */
	public function get( $id ) {
		global $wpdb;
		$id = (int) $id;
		if ( $id <= 0 ) {
			return null;
		}
		if ( ! isset( $this->cache[ $id ] ) ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
			if ( ! $row ) {
				return null;
			}
			$this->cache[ $id ] = $this->hydrate( $row );
		}
		return $this->cache[ $id ];
	}

	/**
	 * Query feeds.
	 *
	 * @param array $args account_id, status, entity.
	 * @return Feed[]
	 */
	public function all( array $args = array() ) {
		global $wpdb;
		$where  = array( '1 = %d' );
		$params = array( 1 );
		if ( ! empty( $args['account_id'] ) ) {
			$where[]  = 'account_id = %d';
			$params[] = (int) $args['account_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		if ( ! empty( $args['entity'] ) ) {
			$where[]  = 'entity = %s';
			$params[] = (string) $args['entity'];
		}
		$where = implode( ' AND ', $where );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$this->table()} WHERE {$where} ORDER BY priority ASC, id ASC", $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$feed                     = $this->hydrate( $row );
			$this->cache[ $feed->id ] = $feed;
			$out[]                    = $feed;
		}
		return $out;
	}

	/**
	 * Sanitize incoming feed data.
	 *
	 * @param array $data Raw.
	 * @return array
	 */
	public function sanitize( array $data ) {
		$out = array();
		if ( isset( $data['name'] ) ) {
			$out['name'] = sanitize_text_field( (string) $data['name'] );
		}
		if ( isset( $data['account_id'] ) ) {
			$out['account_id'] = absint( $data['account_id'] );
		}
		if ( isset( $data['sf_object'] ) ) {
			$out['sf_object'] = (string) Soql::identifier( $data['sf_object'] );
		}
		if ( isset( $data['status'] ) ) {
			$out['status'] = 'active' === $data['status'] ? 'active' : 'inactive';
		}
		if ( isset( $data['entity'] ) ) {
			$out['entity'] = sanitize_key( (string) $data['entity'] );
		}
		if ( isset( $data['priority'] ) ) {
			$out['priority'] = (int) $data['priority'];
		}
		if ( isset( $data['events'] ) ) {
			$out['events'] = array_values( array_filter( array_map( static fn( $e ) => preg_replace( '/[^a-z0-9_:\-]/', '', strtolower( (string) $e ) ), (array) $data['events'] ) ) );
		}
		if ( isset( $data['mapping'] ) ) {
			$mapping = array();
			foreach ( (array) $data['mapping'] as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$field = Soql::identifier( $row['sf_field'] ?? '' );
				$type  = in_array( $row['type'] ?? '', array( 'field', 'meta', 'template', 'value' ), true ) ? $row['type'] : 'field';
				if ( ! $field ) {
					continue;
				}
				$source    = (string) ( $row['source'] ?? '' );
				$mapping[] = array(
					'sf_field' => $field,
					'type'     => $type,
					'source'   => 'template' === $type || 'value' === $type ? sanitize_textarea_field( $source ) : sanitize_text_field( $source ),
				);
			}
			$out['mapping'] = $mapping;
		}
		if ( isset( $data['filters'] ) ) {
			$filters = (array) $data['filters'];
			$groups  = array();
			foreach ( (array) ( $filters['groups'] ?? array() ) as $group ) {
				$conds = array();
				foreach ( (array) $group as $cond ) {
					if ( ! is_array( $cond ) || empty( $cond['source'] ) ) {
						continue;
					}
					$conds[] = array(
						'source'   => sanitize_text_field( (string) $cond['source'] ),
						'operator' => sanitize_key( (string) ( $cond['operator'] ?? 'is' ) ),
						'value'    => sanitize_text_field( (string) ( $cond['value'] ?? '' ) ),
					);
				}
				if ( $conds ) {
					$groups[] = $conds;
				}
			}
			$out['filters'] = array(
				'enabled' => ! empty( $filters['enabled'] ),
				'groups'  => $groups,
			);
		}
		if ( isset( $data['options'] ) ) {
			$o        = (array) $data['options'];
			$keys     = static fn( $list ) => array_values( array_filter( array_map( array( Soql::class, 'identifier' ), (array) $list ) ) );
			$defaults = Feed::default_options();
			$note     = (array) ( $o['note'] ?? array() );
			$options  = array(
				'primary_key'        => $keys( $o['primary_key'] ?? array() ),
				'primary_key_2'      => $keys( $o['primary_key_2'] ?? array() ),
				'no_update'          => ! empty( $o['no_update'] ),
				'no_create'          => ! empty( $o['no_create'] ),
				'per_line_item'      => ! empty( $o['per_line_item'] ),
				'sync_notes'         => ! empty( $o['sync_notes'] ),
				'note'               => array(
					'enabled'        => ! empty( $note['enabled'] ),
					'template'       => sanitize_textarea_field( (string) ( $note['template'] ?? '' ) ),
					'object'         => 'ContentNote' === ( $note['object'] ?? '' ) ? 'ContentNote' : 'Note',
					'skip_if_exists' => ! isset( $note['skip_if_exists'] ) || ! empty( $note['skip_if_exists'] ),
				),
				'link_account_feed'  => absint( $o['link_account_feed'] ?? 0 ),
				'link_contract_feed' => absint( $o['link_contract_feed'] ?? 0 ),
				'line_items'         => array( 'enabled' => ! empty( $o['line_items']['enabled'] ) ),
			);
			// Keep unknown keys added by extensions (sanitised as text).
			foreach ( $o as $key => $value ) {
				$key = sanitize_key( $key );
				if ( ! array_key_exists( $key, $defaults ) ) {
					$options[ $key ] = is_array( $value ) ? map_deep( $value, 'sanitize_text_field' ) : sanitize_text_field( (string) $value );
				}
			}

			/**
			 * Filter sanitised feed options (extensions validate their own keys here).
			 *
			 * @since 1.0.0
			 * @param array $options Sanitised options.
			 * @param array $raw     Raw options.
			 */
			$out['options'] = (array) apply_filters( 'wksfc_sanitize_feed_options', $options, $o );
		}
		return $out;
	}

	/**
	 * Create.
	 *
	 * @param array $data Data (sanitised by this method).
	 * @return Feed|\WP_Error
	 */
	public function create( array $data ) {
		global $wpdb;
		$data = $this->sanitize( $data );
		$now  = current_time( 'mysql', true );
		$row  = array(
			'account_id' => $data['account_id'] ?? 0,
			'name'       => $data['name'] ?? __( 'New feed', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ),
			'sf_object'  => $data['sf_object'] ?? '',
			'status'     => $data['status'] ?? 'inactive',
			'entity'     => $data['entity'] ?? 'order',
			'events'     => wp_json_encode( $data['events'] ?? array() ),
			'mapping'    => wp_json_encode( $data['mapping'] ?? array() ),
			'filters'    => wp_json_encode(
				$data['filters'] ?? array(
					'enabled' => false,
					'groups'  => array(),
				)
			),
			'options'    => wp_json_encode( $data['options'] ?? Feed::default_options() ),
			'priority'   => $data['priority'] ?? 10,
			'created_at' => $now,
			'updated_at' => $now,
		);
		if ( false === $wpdb->insert( $this->table(), $row ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return new \WP_Error( 'wksfc_db_error', __( 'Could not save the feed.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ) );
		}
		$feed = $this->get( (int) $wpdb->insert_id );

		/** This action is documented in includes/feeds/class-feed-repository.php */
		do_action( 'wksfc_feed_saved', $feed, true );
		return $feed;
	}

	/**
	 * Update.
	 *
	 * @param int   $id   Id.
	 * @param array $data Data.
	 * @return Feed|\WP_Error
	 */
	public function update( $id, array $data ) {
		global $wpdb;
		if ( ! $this->get( $id ) ) {
			return new \WP_Error( 'wksfc_feed_not_found', __( 'Feed not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$data = $this->sanitize( $data );
		$row  = array( 'updated_at' => current_time( 'mysql', true ) );
		foreach ( $data as $key => $value ) {
			$row[ $key ] = in_array( $key, array( 'events', 'mapping', 'filters', 'options' ), true ) ? wp_json_encode( $value ) : $value;
		}
		$wpdb->update( $this->table(), $row, array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		unset( $this->cache[ (int) $id ] );
		$feed = $this->get( $id );

		/**
		 * Fires after a feed was created or updated.
		 *
		 * @since 1.0.0
		 * @param Feed $feed    Feed.
		 * @param bool $created Whether it was created.
		 */
		do_action( 'wksfc_feed_saved', $feed, false );
		return $feed;
	}

	/**
	 * Delete (links in the object map are removed too).
	 *
	 * @param int $id Id.
	 * @return bool
	 */
	public function delete( $id ) {
		global $wpdb;
		$wpdb->delete( Installer::tables()['object_map'], array( 'feed_id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		unset( $this->cache[ (int) $id ] );
		return (bool) $wpdb->delete( $this->table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}
}
