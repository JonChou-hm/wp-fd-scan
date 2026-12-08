<?php
/**
 * Pure task planning and bounded regenerated-asset media checks.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

defined( 'ABSPATH' ) || exit;

/** Cache generation is a separate receipt, never a duplicate-retirement verdict. */
final class Builder_Cache {
	/**
	 * Derive tasks exclusively from the approved source plan.
	 *
	 * @param array $plan Approved merge plan.
	 * @return array At most one task per post/builder.
	 */
	public static function tasks( array $plan ): array {
		$tasks = array();
		foreach ( $plan['writes'] as $write ) {
			$writer  = $write['writer'] ?? '';
			$builder = 'elementor' === $writer ? 'elementor' : ( in_array( $writer, array( 'beaver:2', 'beaver:3', 'beaver:1' ), true ) ? 'beaver' : ( 0 === strpos( $writer, 'bricks:' ) ? 'bricks' : ( 0 === strpos( $writer, 'shortcode-builders:' ) ? 'shortcode' : '' ) ) );
			if ( $builder ) {
				$tasks[ $builder . ':' . $write['id'] ] = array(
					'builder' => $builder,
					'id'      => (int) $write['id'],
					'status'  => 'pending',
				); }
		}
		return array_values( $tasks );
	}

	/**
	 * Mutable progress cannot introduce targets outside the approved source plan.
	 *
	 * @param array $plan Immutable source plan.
	 * @param array $state Mutable cache progress.
	 * @throws \RuntimeException Corrupt cursor, task identity or phase receipt.
	 */
	public static function validate( array $plan, array $state ): void {
		$expected = self::tasks( $plan );
		if ( 1 !== ( $state['version'] ?? null ) || ! is_int( $state['cursor'] ?? null ) || $state['cursor'] < 0 || $state['cursor'] > count( $expected ) || ! is_array( $state['tasks'] ?? null ) || count( $state['tasks'] ) !== count( $expected ) || ! in_array( $state['status'] ?? '', array( 'running', 'regenerated', 'review_required', 'not_required' ), true ) ) {
			throw new \RuntimeException( 'cache_state_invalid' ); }
		foreach ( $expected as $i => $task ) {
			$stored           = $state['tasks'][ $i ] ?? null;
			$expected_id      = $task['id'];
			$expected_builder = $task['builder'];
			$stored_id        = is_array( $stored ) ? ( $stored['id'] ?? null ) : null;
			$stored_builder   = is_array( $stored ) ? ( $stored['builder'] ?? null ) : null;
			if ( ! is_array( $stored ) || $expected_id !== $stored_id || $expected_builder !== $stored_builder || ! in_array( $stored['status'] ?? '', array( 'pending', 'running', 'regenerated', 'review_required' ), true ) ) {
				throw new \RuntimeException( 'cache_state_invalid' ); }
			if ( ( $i < $state['cursor'] && ! in_array( $stored['status'], array( 'regenerated', 'review_required' ), true ) ) || ( $i > $state['cursor'] && 'pending' !== $stored['status'] ) ) {
				throw new \RuntimeException( 'cache_state_invalid' ); }
		}
		$cursor = $state['cursor'];
		$total  = count( $expected );
		if ( 'running' === $state['status'] ? $cursor >= $total : $cursor !== $total ) {
			throw new \RuntimeException( 'cache_state_invalid' ); }
		if ( 'not_required' === $state['status'] && $expected ) {
			throw new \RuntimeException( 'cache_state_invalid' ); }
		if ( 'regenerated' === $state['status'] && array_diff( array_column( $state['tasks'], 'status' ), array( 'regenerated' ) ) ) {
			throw new \RuntimeException( 'cache_state_invalid' ); }
	}

	/**
	 * Reject assets that still resolve to a removed media use for this source post.
	 *
	 * @param array $job Private merge journal.
	 * @param array $task Current post/builder.
	 * @param array $contents Bounded CSS/JS returned by the API.
	 * @throws \RuntimeException Partial inspection or obsolete media reference.
	 */
	public static function inspect( array $job, array $task, array $contents ): void {
		$side     = 'applied' === $job['status'] ? 'after' : 'before';
		$allowed  = array();
		$resolver = new Scan\Url_Resolver( Index::generation() );
		foreach ( $job['plan']['writes'] as $write ) {
			if ( (int) $write['id'] !== $task['id'] ) {
				continue; }
			$value = $write[ $side ];
			if ( in_array( $write['writer'] ?? '', array( 'beaver:2', 'beaver:3' ), true ) ) {
				$value = Beaver_Codec::arrays( Beaver_Codec::decode( Beaver_Codec::snapshot_bytes( $value ) ) ); }
			$read = Scan\Extractor::extract_result( $value );
			if ( ! $read['complete'] ) {
				throw new \RuntimeException( 'cache_inspection_incomplete' ); }
			$semantic = array_values(
				array_filter(
					$read['refs'],
					static function ( $ref ) {
						return 'strong' === $ref['strength'];
					}
				)
			);
			if ( 'elementor' === ( $write['writer'] ?? '' ) ) {
				$typed    = Scan\Elementor_Adapter::extract( $value );
				$semantic = array_merge( $semantic, $typed['refs'] );
			} elseif ( in_array( $write['writer'] ?? '', array( 'beaver:1', 'beaver:2', 'beaver:3' ), true ) ) {
				$typed    = Scan\Builder_Adapter::extract( $value, 'Beaver Builder' );
				$semantic = array_merge( $semantic, $typed['refs'] );
			}
			foreach ( $resolver->resolve_many( $semantic ) as $matches ) {
				$allowed = array_merge( $allowed, $matches ); }
		}
		$forbidden = array_diff( 'applied' === $job['status'] ? $job['plan']['retired'] : array( $job['plan']['canonical'] ), $allowed );
		foreach ( $contents as $content ) {
			if ( ! is_string( $content ) || strlen( $content ) > 1048576 ) {
				throw new \RuntimeException( 'cache_asset_budget' ); }
			$read = Scan\Extractor::extract_result( $content );
			if ( ! $read['complete'] ) {
				throw new \RuntimeException( 'cache_inspection_incomplete' ); }
			foreach ( $resolver->resolve_many( $read['refs'] ) as $matches ) {
				if ( array_intersect( $forbidden, $matches ) ) {
					throw new \RuntimeException( 'cache_obsolete_media_detected' ); }
			}
		}
	}
}
