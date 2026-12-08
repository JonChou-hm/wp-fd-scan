<?php
/** Strict, bounded JSON schema. Text remains plain text and is escaped when rendered. */
defined( 'ABSPATH' ) || exit;

final class TickTagGO_TM_Schema {
	public const MAX_BYTES = 2097152;
	private static function bad() {
		throw new InvalidArgumentException( 'Invalid TickTagGO workspace.' ); }

	private static function obj( $v ) {
		if ( ! is_array( $v ) ) {
			self::bad();
		}
		return $v; }

	private static function items( $v, $max = 5000 ) {
		if ( ! is_array( $v ) || ! array_is_list( $v ) || ( null !== $max && count( $v ) > $max ) ) {
			self::bad();
		}
		return $v; }

	private static function text( $v, $max = 2000000 ) {
		if ( ! is_string( $v ) || strlen( $v ) > min( $max * 4, self::MAX_BYTES ) || ! preg_match( '//u', $v ) ) {
			self::bad(); }

		// Match JavaScript UTF-16 limits for both short and large text. Counting
		// continuation bytes avoids constructing an array of every character.
		$length = strlen( $v ) - preg_match_all( '/[\x80-\xbf]/', $v ) + preg_match_all( '/[\xf0-\xf4]/', $v );
		if ( $length > $max ) {
			self::bad();
		}

		return $v;
	}

	private static function id( $v ) {
		if ( ! is_string( $v ) || ! preg_match( '/\A[a-zA-Z0-9_-]{1,100}\z/', $v ) ) {
			self::bad();
		}
		return $v; }

	private static function boolean( $v ) {
		if ( ! is_bool( $v ) ) {
			self::bad();
		}
		return $v; }

	private static function date( $v ) {
		if ( ! is_string( $v ) || ! preg_match( '/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{3}Z\z/', $v ) ) {
			self::bad(); }

		$date = DateTimeImmutable::createFromFormat( 'Y-m-d\TH:i:s.v\Z', $v, new DateTimeZone( 'UTC' ) );
		if ( ! $date || $date->format( 'Y-m-d\TH:i:s.v\Z' ) !== $v ) {
			self::bad();
		}
		return $v;
	}

	private static function color( $v ) {
		if ( ! is_string( $v ) || ! preg_match( '/\A#[0-9a-fA-F]{6}\z/', $v ) ) {
			self::bad();
		}
		return $v; }

	private static function unique( $items ) {
		$seen = array();
		foreach ( $items as $v ) {
			if ( isset( $seen[ $v['id'] ] ) ) {
				self::bad();
			}
			$seen[ $v['id'] ] = true;
		}
		return $items; }

	public static function workspace( $raw ) {
		$v = self::obj( $raw );
		if ( ( $v['version'] ?? null ) !== 1 || ! is_int( $v['revision'] ?? null ) || $v['revision'] < 0 || $v['revision'] > 9007199254740991 ) {
			self::bad(); }

		$labels = array();
		foreach ( self::items( $v['labels'] ?? null, 500 ) as $l ) {
			self::obj( $l );
			$labels[] = array(
				'id'    => self::id( $l['id'] ?? null ),
				'name'  => self::text( $l['name'] ?? null, 120 ),
				'color' => self::color( $l['color'] ?? null ),
			); }

		self::unique( $labels );
		$label_ids = array_column( $labels, 'id' );
		$boards    = array();
		$total     = 0;
		foreach ( self::items( $v['boards'] ?? null, null ) as $b ) {
			self::obj( $b );
			$columns = array();
			foreach ( self::items( $b['columns'] ?? null, 6 ) as $c ) {
				self::obj( $c );
				$columns[] = array(
					'id'   => self::id( $c['id'] ?? null ),
					'name' => self::text( $c['name'] ?? null, 120 ),
					'done' => self::boolean( $c['done'] ?? null ),
				); }

			self::unique( $columns );
			if ( count( $columns ) < 2 ) {
					self::bad();
			}
			$column_ids = array_column( $columns, 'id' );
			$cards      = array();
			foreach ( self::items( $b['cards'] ?? null ) as $c ) {
				self::obj( $c );
				if ( ++$total > 5000 || ! in_array( $c['columnId'] ?? null, $column_ids, true ) ) {
					self::bad(); }

				$note = array();
				foreach ( self::items( $c['note'] ?? null, 20000 ) as $r ) {
					self::obj( $r );
					$run = array(
						'text'   => self::text( $r['text'] ?? null ),
						'bold'   => self::boolean( $r['bold'] ?? null ),
						'italic' => self::boolean( $r['italic'] ?? null ),
					);
					if ( isset( $r['color'] ) ) {
						$run['color'] = self::color( $r['color'] );
					}
					$note[] = $run; }

				$refs = array();
				foreach ( self::items( $c['labels'] ?? null, 500 ) as $id ) {
					if ( ! in_array( $id, $label_ids, true ) ) {
						self::bad();
					}
					$refs[] = $id; }

				$checks = array();
				foreach ( self::items( $c['checklist'] ?? array(), 5000 ) as $x ) {
					self::obj( $x );
					$checks[] = array(
						'id'   => self::id( $x['id'] ?? null ),
						'text' => self::text( $x['text'] ?? null, 10000 ),
						'done' => self::boolean( $x['done'] ?? null ),
					);
				}
				self::unique( $checks );
				$comments = array();
				foreach ( self::items( $c['comments'] ?? null, 5000 ) as $x ) {
					self::obj( $x );
					$comments[] = array(
						'id'     => self::id( $x['id'] ?? null ),
						'text'   => self::text( $x['text'] ?? null ),
						'at'     => self::date( $x['at'] ?? null ),
						'author' => self::text( $x['author'] ?? null, 200 ),
					);
				}
				self::unique( $comments );
				$priority = $c['priority'] ?? 'normal';
				if ( ! in_array( $priority, array( 'low', 'normal', 'high', 'urgent' ), true ) ) {
					self::bad(); }

				$cards[] = array(
					'id'          => self::id( $c['id'] ?? null ),
					'title'       => self::text( $c['title'] ?? null, 500 ),
					'description' => self::text( $c['description'] ?? null ),
					'note'        => $note,
					'due'         => isset( $c['due'] ) ? self::date( $c['due'] ) : null,
					'columnId'    => self::id( $c['columnId'] ),
					'labels'      => array_values( array_unique( $refs ) ),
					'priority'    => $priority,
					'checklist'   => $checks,
					'archived'    => self::boolean( $c['archived'] ?? null ),
					'comments'    => $comments,
					'createdAt'   => self::date( $c['createdAt'] ?? null ),
					'updatedAt'   => self::date( $c['updatedAt'] ?? null ),
				);
			}

			self::unique( $cards );
			$boards[] = array(
				'id'      => self::id( $b['id'] ?? null ),
				'name'    => self::text( $b['name'] ?? null, 120 ),
				'columns' => $columns,
				'cards'   => $cards,
			);
		}

		self::unique( $boards );
		if ( ! $boards ) {
			self::bad();
		}
		$settings            = self::obj( $v['settings'] ?? null );
		$normalized_settings = array(
			'overdueColor' => self::color( $settings['overdueColor'] ?? null ),
			'pathNote'     => self::text( $settings['pathNote'] ?? null, 2048 ),
		);
		if ( isset( $settings['position'] ) ) {
			$normalized_settings['position'] = self::position( $settings['position'] ); }

		return array(
			'version'   => 1,
			'id'        => self::id( $v['id'] ?? null ),
			'revision'  => $v['revision'],
			'updatedAt' => self::date( $v['updatedAt'] ?? null ),
			'boards'    => $boards,
			'labels'    => $labels,
			'settings'  => $normalized_settings,
		);
	}

	private static function position( $value ) {
		$p      = self::obj( $value );
		$result = array();
		foreach ( array(
			'active' => 100,
			'query'  => 500,
			'label'  => 100,
		) as $key => $max ) {
			$result[ $key ] = self::text( $p[ $key ] ?? '', $max ); }

		foreach ( array(
			'view'     => array( 'board', 'list', 'calendar', 'settings' ),
			'scope'    => array( 'current', 'all' ),
			'due'      => array( '', 'today', 'week', 'overdue', 'none' ),
			'listMode' => array( 'active', 'archived', 'all' ),
		) as $key => $choices ) {
			if ( ! in_array( $p[ $key ] ?? null, $choices, true ) ) {
				self::bad();
			}
			$result[ $key ] = $p[ $key ];
		}

		$month = $p['month'] ?? '';
		if ( ! is_string( $month ) || ( $month !== '' && ! preg_match( '/\A\d{4}-(0[1-9]|1[0-2])-01\z/', $month ) ) ) {
			self::bad();
		}
		$result['month'] = $month;
		$scroll          = self::obj( $p['scroll'] ?? array() );
		if ( count( $scroll ) > 80 ) {
			self::bad();
		}
		$result['scroll'] = array();
		foreach ( $scroll as $key => $item ) {
			if ( ! preg_match( '/\A[a-zA-Z0-9_-]{1,100}:(board|list|calendar|settings|search)\z/', $key ) || ! is_array( $item ) ) {
				self::bad(); }

			foreach ( array( 'top', 'left' ) as $axis ) {
				if ( ! is_numeric( $item[ $axis ] ?? null ) || $item[ $axis ] < 0 || $item[ $axis ] > 100000000 ) {
						self::bad(); }
			}

			$result['scroll'][ $key ] = array(
				'top'  => (float) $item['top'],
				'left' => (float) $item['left'],
			);
		}

		return $result;
	}

	public static function preferences( $v, $state ) {
		self::obj( $v );
		$boards = array_column( $state['boards'], 'id' );
		$board  = $v['board'] ?? $boards[0];
		if ( ! in_array( $board, $boards, true ) || ! in_array( $v['mode'] ?? 'active', array( 'active', 'archived', 'all' ), true ) || ! in_array( $v['size'] ?? 1, array( 1, 1.15, 1.3 ), true ) ) {
			self::bad(); }

		$scroll = $v['scroll'] ?? 0;
		if ( ! is_numeric( $scroll ) || $scroll < 0 || $scroll > 10000000 ) {
			self::bad(); }

		return array(
			'board'  => $board,
			'mode'   => $v['mode'] ?? 'active',
			'size'   => $v['size'] ?? 1,
			'query'  => self::text( $v['query'] ?? '', 500 ),
			'scroll' => (float) $scroll,
		);
	}
}
