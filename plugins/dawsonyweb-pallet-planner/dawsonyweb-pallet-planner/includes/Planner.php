<?php
namespace DWPP;

defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Plain-text JSON errors are encoded by REST and escaped by the workspace; HTML entities would corrupt the message.

/** Bounded, deterministic geometry. Dimensions are mm and mass is kg. */
final class Planner {
	public const LIMIT       = 2000;
	public const MAX_PALLETS = 40;
	public static function numeric( mixed $v, string $label, float $min, float $max ): float {
		if ( ! is_scalar( $v ) || is_bool( $v ) || ! is_numeric( $v ) || ! is_finite( (float) $v ) || (float) $v < $min || (float) $v > $max ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Returned as a JSON message; the browser inserts it as escaped text.
			throw new \InvalidArgumentException( sprintf( /* translators: 1: field name, 2: minimum value, 3: maximum value. */ __( '%1$s must be between %2$s and %3$s.', 'dawsonyweb-pallet-planner' ), $label, $min, $max ) );
		}
		return (float) $v;
	}
	public static function text( mixed $v, int $max = 160 ): string {
		if ( ! is_string( $v ) || strlen( $v ) > $max * 4 ) {
			throw new \InvalidArgumentException( __( 'Text is missing or too long.', 'dawsonyweb-pallet-planner' ) ); }
		return trim( preg_replace( '/[\x00-\x1f\x7f]/u', ' ', wp_strip_all_tags( $v ) ) ?? '' );
	}
	public static function flag( mixed $v ): bool {
		if ( ! is_bool( $v ) ) {
			throw new \InvalidArgumentException( __( 'Packing switches must be true or false.', 'dawsonyweb-pallet-planner' ) ); }
		return $v;
	}
	public static function validate( mixed $raw ): array {
		if ( ! is_array( $raw ) || ( $raw['schemaVersion'] ?? null ) !== 1 ) {
			throw new \InvalidArgumentException( __( 'This is not a supported pallet plan. Use a version 1 plan.', 'dawsonyweb-pallet-planner' ) ); }
		$mode = $raw['mode'] ?? 'single';
		if ( ! in_array( $mode, array( 'single', 'mixed' ), true ) ) {
			throw new \InvalidArgumentException( __( 'Choose single-carton or mixed-carton planning.', 'dawsonyweb-pallet-planner' ) ); }
		$p = $raw['pallet'] ?? null;
		if ( ! is_array( $p ) ) {
			throw new \InvalidArgumentException( __( 'Pallet measurements are required.', 'dawsonyweb-pallet-planner' ) ); }
		$bounds        = array(
			'width'      => array( 100, 3000 ),
			'length'     => array( 100, 3000 ),
			'height'     => array( 10, 500 ),
			'weight'     => array( 0, 250 ),
			'max_height' => array( 100, 4000 ),
			'max_weight' => array( 1, 5000 ),
			'gap'        => array( 0, 50 ),
			'overhang'   => array( 0, 50 ),
		);
		$pallet_labels = array(
			'width'      => __( 'Pallet width', 'dawsonyweb-pallet-planner' ),
			'length'     => __( 'Pallet length', 'dawsonyweb-pallet-planner' ),
			'height'     => __( 'Empty pallet height', 'dawsonyweb-pallet-planner' ),
			'weight'     => __( 'Empty pallet weight', 'dawsonyweb-pallet-planner' ),
			'max_height' => __( 'Loaded height limit', 'dawsonyweb-pallet-planner' ),
			'max_weight' => __( 'Gross weight limit', 'dawsonyweb-pallet-planner' ),
			'gap'        => __( 'Carton spacing', 'dawsonyweb-pallet-planner' ),
			'overhang'   => __( 'Overhang', 'dawsonyweb-pallet-planner' ),
		);
		$pallet        = array();
		foreach ( $bounds as $key => $b ) {
			$pallet[ $key ] = round( self::numeric( $p[ $key ] ?? null, $pallet_labels[ $key ], $b[0], $b[1] ), 'weight' === $key || 'max_weight' === $key ? 3 : 1 ); }
		if ( $pallet['max_height'] <= $pallet['height'] || $pallet['max_weight'] <= $pallet['weight'] ) {
			throw new \InvalidArgumentException( __( 'The loaded limits must leave room and weight for cartons above the empty pallet.', 'dawsonyweb-pallet-planner' ) ); }
		$pallet['pattern'] = $p['pattern'] ?? '';
		if ( ! is_string( $pallet['pattern'] ) || ! in_array( $pallet['pattern'], array( '', 'lengthwise', 'crosswise', 'mixed-0-0', 'mixed-0-1', 'mixed-1-0', 'mixed-1-1' ), true ) ) {
			throw new \InvalidArgumentException( __( 'Choose an available layout pattern.', 'dawsonyweb-pallet-planner' ) ); }
		$pallet['alignment'] = $p['alignment'] ?? 'column';
		if ( ! in_array( $pallet['alignment'], array( 'column', 'rotate-180' ), true ) ) {
			throw new \InvalidArgumentException( __( 'Choose column or alternating layers.', 'dawsonyweb-pallet-planner' ) ); }
		$rows = $raw['cartons'] ?? null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) < 1 || count( $rows ) > 20 || ( 'single' === $mode && count( $rows ) !== 1 ) ) {
			throw new \InvalidArgumentException( __( 'Use one carton type in single mode, or up to 20 types in mixed mode.', 'dawsonyweb-pallet-planner' ) ); }
		$cartons = array();
		$total   = 0;
		foreach ( $rows as $i => $c ) {
			if ( ! is_array( $c ) ) {
				throw new \InvalidArgumentException( __( 'Invalid carton row.', 'dawsonyweb-pallet-planner' ) ); }
			$item             = array(
				'key'   => 'c' . $i,
				'label' => self::text( $c['label'] ?? sprintf( /* translators: %d: carton row number. */ __( 'Carton %d', 'dawsonyweb-pallet-planner' ), $i + 1 ) ),
				'sku'   => self::text( $c['sku'] ?? '', 100 ),
			);
			$dimension_labels = array(
				/* translators: %d: carton row number. */
				'width'  => sprintf( __( 'Carton %d width', 'dawsonyweb-pallet-planner' ), $i + 1 ),
				/* translators: %d: carton row number. */
				'length' => sprintf( __( 'Carton %d length', 'dawsonyweb-pallet-planner' ), $i + 1 ),
				/* translators: %d: carton row number. */
				'height' => sprintf( __( 'Carton %d height', 'dawsonyweb-pallet-planner' ), $i + 1 ),
			);
			foreach ( array( 'width', 'length', 'height' ) as $dim ) {
				$item[ $dim ] = round( self::numeric( $c[ $dim ] ?? null, $dimension_labels[ $dim ], 10, 3000 ), 1 ); }
			$item['weight'] = round( self::numeric( $c['weight'] ?? null, __( 'Packed carton weight', 'dawsonyweb-pallet-planner' ), 0.001, 2000 ), 3 );
			$q              = self::numeric( $c['quantity'] ?? null, __( 'Carton quantity', 'dawsonyweb-pallet-planner' ), 1, self::LIMIT );
			if ( floor( $q ) !== $q ) {
				throw new \InvalidArgumentException( __( 'Carton quantities must be whole numbers.', 'dawsonyweb-pallet-planner' ) ); }
			$item['quantity']  = (int) $q;
			$total            += (int) $q;
			$item['rotatable'] = self::flag( $c['rotatable'] ?? true );
			$item['stackable'] = self::flag( $c['stackable'] ?? true );
			$pid               = self::numeric( $c['product_id'] ?? 0, __( 'Product ID', 'dawsonyweb-pallet-planner' ), 0, 9007199254740991 );
			if ( floor( $pid ) !== $pid ) {
				throw new \InvalidArgumentException( __( 'Product IDs must be whole numbers.', 'dawsonyweb-pallet-planner' ) ); }
			$item['product_id'] = (int) $pid;
			$units              = self::numeric( $c['units_per_carton'] ?? 1, __( 'Units per carton', 'dawsonyweb-pallet-planner' ), 1, 10000 );
			if ( floor( $units ) !== $units ) {
				throw new \InvalidArgumentException( __( 'Units per carton must be a whole number.', 'dawsonyweb-pallet-planner' ) ); }
			$item['units_per_carton'] = (int) $units;
			$cartons[]                = $item;
		}
		if ( $total > ( 'mixed' === $mode ? 500 : self::LIMIT ) ) {
			throw new \InvalidArgumentException( __( 'Use up to 2,000 cartons in a single-type plan, or 500 cartons in a mixed plan. Split larger jobs into separate plans.', 'dawsonyweb-pallet-planner' ) ); }
		return array(
			'schemaVersion' => 1,
			'mode'          => $mode,
			'pallet'        => $pallet,
			'cartons'       => $cartons,
			'notes'         => self::text( $raw['notes'] ?? '', 2000 ),
			'reference'     => self::text( $raw['reference'] ?? '', 100 ),
		);
	}
	private static function grid( int $aw, int $al, int $w, int $l, int $gap, int $offset = 0 ): array {
		$cols  = max( 0, intdiv( $aw + $gap, $w + $gap ) );
		$rows  = max( 0, intdiv( $al + $gap, $l + $gap ) );
		$boxes = array();
		if ( $cols * $rows > 500 ) {
			throw new \InvalidArgumentException( __( 'This footprint exceeds 500 cartons per layer. Use a smaller pallet or larger cartons.', 'dawsonyweb-pallet-planner' ) ); }
		for ( $z = 0; $z < $rows; $z++ ) {
			for ( $x = 0; $x < $cols; $x++ ) {
				$boxes[] = array(
					'x' => $offset + $x * ( $w + $gap ),
					'z' => $z * ( $l + $gap ),
					'w' => $w,
					'l' => $l,
				); }
		}
		return $boxes;
	}
	public static function patterns( array $p, array $c ): array {
		$pw  = (int) round( ( $p['width'] + 2 * $p['overhang'] ) * 10 );
		$pl  = (int) round( ( $p['length'] + 2 * $p['overhang'] ) * 10 );
		$w   = (int) round( $c['width'] * 10 );
		$l   = (int) round( $c['length'] * 10 );
		$gap = (int) round( $p['gap'] * 10 );
		if ( ( $pw * $pl ) / ( $w * $l ) > 500 ) {
			throw new \InvalidArgumentException( __( 'This footprint exceeds the 500-carton layer budget. Split the plan or use larger cartons.', 'dawsonyweb-pallet-planner' ) ); }
		$patterns = array();
		$add      = static function ( string $key, string $label, array $boxes ) use ( &$patterns, $pw, $pl, $w, $p ) {
			if ( ! $boxes ) {
				return; }
			$used_w = max( array_map( static fn( $b ) => $b['x'] + $b['w'], $boxes ) );
			$used_l = max( array_map( static fn( $b ) => $b['z'] + $b['l'], $boxes ) );
			foreach ( $boxes as &$b ) {
				$b['rotation'] = $b['w'] === $w ? 0 : 90;
				$b['x']        = round( ( $b['x'] + ( $pw - $used_w ) / 2 ) / 10 - $p['overhang'], 1 );
				$b['z']        = round( ( $b['z'] + ( $pl - $used_l ) / 2 ) / 10 - $p['overhang'], 1 );
				$b['w']       /= 10;
				$b['l']       /= 10;
			} unset( $b );
			$patterns[] = array(
				'key'      => $key,
				'name'     => $label,
				'capacity' => count( $boxes ),
				'boxes'    => $boxes,
			);
		};
		$add( 'lengthwise', __( 'Lengthwise columns', 'dawsonyweb-pallet-planner' ), self::grid( $pw, $pl, $w, $l, $gap ) );
		if ( $c['rotatable'] ) {
			$add( 'crosswise', __( 'Crosswise columns', 'dawsonyweb-pallet-planner' ), self::grid( $pw, $pl, $l, $w, $gap ) );
			foreach ( array( false, true ) as $swap ) {
				foreach ( array( false, true ) as $rotate ) {
					[ $a, $b ]   = $swap ? array( $pl, $pw ) : array( $pw, $pl );
					[ $bw, $bl ] = $rotate ? array( $l, $w ) : array( $w, $l );
					$best        = array();
					for ( $n = 1; $n <= intdiv( $a + $gap, $bw + $gap ); $n++ ) {
						$split = $n * ( $bw + $gap ) - $gap;
						$try   = array_merge( self::grid( $split, $b, $bw, $bl, $gap ), self::grid( max( 0, $a - $split - $gap ), $b, $bl, $bw, $gap, $split + $gap ) );
						if ( count( $try ) > count( $best ) ) {
							$best = $try; }
					}
					if ( $swap ) {
						$best = array_map(
							static fn( $b ) => array(
								'x' => $b['z'],
								'z' => $b['x'],
								'w' => $b['l'],
								'l' => $b['w'],
							),
							$best
						); }
					$names = array(
						'mixed-0-0' => __( 'Split columns A', 'dawsonyweb-pallet-planner' ),
						'mixed-0-1' => __( 'Split columns B', 'dawsonyweb-pallet-planner' ),
						'mixed-1-0' => __( 'Split rows A', 'dawsonyweb-pallet-planner' ),
						'mixed-1-1' => __( 'Split rows B', 'dawsonyweb-pallet-planner' ),
					);
					$key   = 'mixed-' . (int) $swap . '-' . (int) $rotate;
					$add( $key, $names[ $key ], $best );
				}
			}
		}
		usort( $patterns, static fn( $a, $b ) => $b['capacity'] <=> $a['capacity'] );
		return $patterns;
	}
	public static function single( array $input ): array {
		$p        = $input['pallet'];
		$c        = $input['cartons'][0];
		$patterns = self::patterns( $p, $c );
		$patterns = array_values( array_filter( $patterns, static fn( $pattern ) => '' === $p['pattern'] || $p['pattern'] === $pattern['key'] ) );
		if ( ! $patterns ) {
			throw new \InvalidArgumentException( __( 'No upright carton fits this footprint and orientation. Check the measurements or choose Automatic layout.', 'dawsonyweb-pallet-planner' ) ); }
		$layer         = $patterns[0];
		$height_layers = min( 100, (int) floor( ( round( $p['max_height'] * 10 ) - round( $p['height'] * 10 ) ) / round( $c['height'] * 10 ) ) );
		if ( ! $c['stackable'] ) {
			$height_layers = min( 1, $height_layers ); }
		$mass_capacity = (int) floor( ( round( $p['max_weight'] * 1000 ) - round( $p['weight'] * 1000 ) ) / round( $c['weight'] * 1000 ) );
		$capacity      = min( $height_layers * $layer['capacity'], $mass_capacity );
		if ( $capacity < 1 ) {
			throw new \InvalidArgumentException( __( 'One packed carton exceeds the loaded height or gross weight limit.', 'dawsonyweb-pallet-planner' ) ); }
		if ( (int) ceil( $c['quantity'] / $capacity ) > self::MAX_PALLETS ) {
			throw new \InvalidArgumentException( __( 'This plan needs more than 40 pallets. Split it into smaller jobs.', 'dawsonyweb-pallet-planner' ) ); }
		$remaining = $c['quantity'];
		$pallets   = array();
		while ( $remaining > 0 ) {
			$count = min( $capacity, $remaining );
			$boxes = array();
			for ( $i = 0; $i < $count; $i++ ) {
				$b     = $layer['boxes'][ $i % $layer['capacity'] ];
				$level = intdiv( $i, $layer['capacity'] );
				if ( $level % 2 && 'rotate-180' === $p['alignment'] ) {
					// Offset layouts can leave unsupported corners. Only alternate when the full layer tiles its footprint.
					$area   = $layer['capacity'] * $c['width'] * $c['length'];
					$bounds = ( max( array_map( static fn( $x ) => $x['x'] + $x['w'], $layer['boxes'] ) ) - min( array_column( $layer['boxes'], 'x' ) ) ) * ( max( array_map( static fn( $x ) => $x['z'] + $x['l'], $layer['boxes'] ) ) - min( array_column( $layer['boxes'], 'z' ) ) );
					if ( abs( $area - $bounds ) < 0.1 && 0.0 === $p['gap'] ) {
						$b['x']        = round( $p['width'] - $b['x'] - $b['w'], 1 );
						$b['z']        = round( $p['length'] - $b['z'] - $b['l'], 1 );
						$b['rotation'] = ( $b['rotation'] + 180 ) % 360; }
				}
				$boxes[] = $b + array(
					'y'     => $level * $c['height'],
					'h'     => $c['height'],
					'key'   => $c['key'],
					'level' => $level + 1,
				);
			}
			$pallets[]  = self::summarise( $p, $boxes, $input['cartons'], count( $pallets ) + 1 );
			$remaining -= $count;
		}
		return self::result(
			$input,
			$pallets,
			array(
				'layer_capacity'      => $layer['capacity'],
				'capacity_per_pallet' => $capacity,
				'pattern_name'        => $layer['name'],
				'patterns'            => array_map( static fn( $x ) => array_diff_key( $x, array( 'boxes' => true ) ), self::patterns( $p, $c ) ),
			)
		);
	}
	public static function summarise( array $p, array $boxes, array $cartons, int $number ): array {
		$map       = array_column( $cartons, null, 'key' );
		$mass      = $p['weight'];
		$volume    = 0;
		$max_h     = 0;
		$base_area = 0;
		foreach ( $boxes as $b ) {
			$mass   += $map[ $b['key'] ]['weight'];
			$volume += (float) $b['w'] * $b['l'] * $b['h'];
			$max_h   = max( $max_h, $b['y'] + $b['h'] );
			if ( abs( $b['y'] ) < 0.01 ) {
				$base_area += $b['w'] * $b['l']; }
		}
		return array(
			'number'          => $number,
			'boxes'           => $boxes,
			'cartons'         => count( $boxes ),
			'total_weight'    => round( $mass, 3 ),
			'total_height'    => round( $p['height'] + $max_h, 1 ),
			'layers'          => max( array_column( $boxes, 'level' ) ),
			'footprint_usage' => round( 100 * $base_area / ( $p['width'] * $p['length'] ), 1 ),
			'volume_usage'    => round( 100 * $volume / ( (float) $p['width'] * $p['length'] * ( $p['max_height'] - $p['height'] ) ), 1 ),
		);
	}
	public static function result( array $input, array $pallets, array $extra = array() ): array {
		$warnings = array( __( 'Suggested geometric arrangement. Check pallet rating, carton strength, stability, load restraint and carrier limits before use.', 'dawsonyweb-pallet-planner' ) );
		if ( $input['pallet']['overhang'] > 0 ) {
			$warnings[] = __( 'Overhang has been allowed. Confirm the pallet and carrier permit it.', 'dawsonyweb-pallet-planner' ); }
		if ( 'rotate-180' === $input['pallet']['alignment'] ) {
			$warnings[] = __( 'Alternating layers are applied only to fully tiled, gap-free single-carton footprints; other layers stay aligned for support.', 'dawsonyweb-pallet-planner' ); }
		return array_merge(
			array(
				'schemaVersion' => 1,
				'input'         => $input,
				'pallets'       => $pallets,
				'pallet_count'  => count( $pallets ),
				'total_cartons' => array_sum( array_column( $pallets, 'cartons' ) ),
				'total_weight'  => round( array_sum( array_column( $pallets, 'total_weight' ) ), 3 ),
				'warnings'      => $warnings,
			),
			$extra
		);
	}
	public static function calculate( mixed $raw ): array {
		$input = self::validate( $raw );
		if ( 'single' === $input['mode'] ) {
			return self::single( $input ); }
		$result = apply_filters( 'dwpp_mixed_plan', null, $input );
		if ( ! is_array( $result ) ) {
			throw new \InvalidArgumentException( __( 'Mixed-carton planning needs the Pallet Planner Pro add-on.', 'dawsonyweb-pallet-planner' ) ); }
		return $result;
	}
}

// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
