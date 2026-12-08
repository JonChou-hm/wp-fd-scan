<?php
/**
 * Server-side rendering of the timeline block.
 *
 * @package EvaficyRoadmapTimeline
 */

defined( 'ABSPATH' ) || exit;

/**
 * Renders the timeline block on the front end.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function evrt_render_block( $attributes ) {
	$layout     = ( isset( $attributes['layout'] ) && in_array( $attributes['layout'], array( 'horizontal', 'vertical', 'roadmap' ), true ) ) ? $attributes['layout'] : 'horizontal';
	$style      = ( isset( $attributes['designStyle'] ) && in_array( $attributes['designStyle'], array( 'default', 'minimal', 'dark' ), true ) ) ? $attributes['designStyle'] : 'default';
	$show_arrow = ! empty( $attributes['showArrows'] );
	$timeline   = isset( $attributes['timelineSlug'] ) ? sanitize_title( $attributes['timelineSlug'] ) : '';

	// Maximum items per block. Developers can raise it with the evrt_max_items filter.
	$max_items = (int) apply_filters( 'evrt_max_items', 200 );

	$query_args = array(
		'post_type'      => 'evrt_item',
		'post_status'    => 'publish',
		'posts_per_page' => $max_items, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- Intentional, capped and filterable.
		'meta_key'       => '_evrt_start_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'orderby'        => 'meta_value',
		'order'          => 'ASC',
		'no_found_rows'  => true,
	);
	if ( '' !== $timeline ) {
		$query_args['tax_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
			array(
				'taxonomy' => 'evrt_timeline',
				'field'    => 'slug',
				'terms'    => $timeline,
			),
		);
	}

	$items = get_posts( $query_args );
	if ( empty( $items ) ) {
		return '';
	}

	$statuses = evrt_get_statuses();

	if ( 'roadmap' === $layout ) {
		return evrt_render_roadmap( $items, $statuses );
	}
	$height  = isset( $attributes['viewportHeight'] ) ? (int) $attributes['viewportHeight'] : 480;
	$height  = max( 200, min( 1200, $height ) );
	$max_w   = isset( $attributes['verticalMaxWidth'] ) ? (int) $attributes['verticalMaxWidth'] : 720;
	$max_w   = max( 0, min( 1200, $max_w ) );
	$wrapper = get_block_wrapper_attributes(
		array(
			'class'            => sprintf( 'evrt evrt--%1$s evrt--style-%2$s', $layout, $style ),
			'data-evrt-layout' => $layout,
			'style'            => '--evrt-viewport-height:' . $height . 'px;' . ( $max_w > 0 ? '--evrt-vertical-max-width:' . $max_w . 'px;' : '' ),
		)
	);

	ob_start();
	?>
	<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes. ?>>
		<?php if ( 'horizontal' === $layout && $show_arrow ) : ?>
			<button type="button" class="evrt__nav evrt__nav--prev" data-evrt-prev aria-label="<?php esc_attr_e( 'Previous event', 'evaficy-roadmap-timeline' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M15 18l-6-6 6-6"/></svg></button>
			<button type="button" class="evrt__nav evrt__nav--next" data-evrt-next aria-label="<?php esc_attr_e( 'Next event', 'evaficy-roadmap-timeline' ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 18l6-6-6-6"/></svg></button>
		<?php endif; ?>
		<div class="evrt__viewport" <?php echo in_array( $layout, array( 'horizontal', 'vertical' ), true ) ? 'tabindex="0"' : ''; ?>>
			<?php if ( 'horizontal' === $layout ) : ?>
				<span class="evrt__marker" aria-hidden="true"></span>
			<?php endif; ?>
			<ol class="evrt__track">
				<?php foreach ( $items as $item ) : ?>
					<?php
					$start      = get_post_meta( $item->ID, '_evrt_start_date', true );
					$end        = get_post_meta( $item->ID, '_evrt_end_date', true );
					$status     = get_post_meta( $item->ID, '_evrt_status', true );
					$color      = get_post_meta( $item->ID, '_evrt_color', true );
					$icon       = get_post_meta( $item->ID, '_evrt_icon', true );
					$label      = isset( $statuses[ $status ] ) ? $statuses[ $status ] : '';
					$style_attr = $color ? '--evrt-color:' . $color . ';' : '';
					$media      = get_the_post_thumbnail(
						$item->ID,
						'medium_large',
						array(
							'class'   => 'evrt__image',
							'alt'     => '',
							'loading' => 'lazy',
						)
					);
					if ( ! $media ) {
						$media = '<img class="evrt__image evrt__image--placeholder" src="' . esc_url( EVRT_URL . 'assets/placeholder.svg' ) . '" alt="" width="640" height="360" loading="lazy">';
					}
					?>
					<li class="evrt__item evrt__item--<?php echo esc_attr( $status ); ?>" style="<?php echo esc_attr( $style_attr ); ?>">
						<article class="evrt__card">
							<div class="evrt__media"><?php echo wp_kses_post( $media ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() applied. ?></div>
							<p class="evrt__date">
								<time datetime="<?php echo esc_attr( $start ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $start ) ); ?></time>
								<?php if ( $end ) : ?>
									<span aria-hidden="true">&ndash;</span>
									<time datetime="<?php echo esc_attr( $end ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $end ) ); ?></time>
								<?php endif; ?>
							</p>
							<h3 class="evrt__title">
								<?php
								if ( $icon ) :
									?>
									<span class="evrt__icon" aria-hidden="true"><?php echo esc_html( $icon ); ?></span> <?php endif; ?>
								<?php echo esc_html( get_the_title( $item ) ); ?>
							</h3>
							<?php if ( $label ) : ?>
								<span class="evrt__status"><?php echo esc_html( $label ); ?></span>
							<?php endif; ?>
							<div class="evrt__description"><?php echo wp_kses_post( apply_filters( 'the_content', $item->post_content ) ); ?></div>
						</article>
					</li>
				<?php endforeach; ?>
			</ol>
		</div>
		<?php if ( 'horizontal' === $layout ) : ?>
			<ul class="evrt__bullets" role="list">
				<?php foreach ( $items as $index => $item ) : ?>
					<li><button type="button" data-evrt-index="<?php echo esc_attr( $index ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: item number */ __( 'Go to item %d', 'evaficy-roadmap-timeline' ), $index + 1 ) ); ?>"></button></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</div>
	<?php
	return ob_get_clean();
}

/**
 * Renders items as bars on one lane, positioned by their dates.
 *
 * @param WP_Post[] $items   Timeline items, already sorted by start date.
 * @param array     $statuses Status labels keyed by slug.
 * @return string
 */
function evrt_render_roadmap( $items, $statuses ) {
	$ranges = array();
	foreach ( $items as $item ) {
		$start = get_post_meta( $item->ID, '_evrt_start_date', true );
		$end   = get_post_meta( $item->ID, '_evrt_end_date', true );
		if ( ! $start ) {
			continue;
		}
		$start_ts = strtotime( $start );
		$end_ts   = $end ? strtotime( $end ) : $start_ts;
		$ranges[] = array( $item, $start, $end, $start_ts, max( $start_ts, $end_ts ) );
	}
	if ( empty( $ranges ) ) {
		return '';
	}

	$min_ts = min( array_column( $ranges, 3 ) );
	$max_ts = max( array_column( $ranges, 4 ) );
	$span   = max( 1, $max_ts - $min_ts );

	$months = array();
	// Month boundaries use the site timezone on purpose, so they match the dates shown to visitors.
	// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Site timezone is intended here.
	for ( $cursor = mktime( 0, 0, 0, (int) date( 'n', $min_ts ), 1, (int) date( 'Y', $min_ts ) ); $cursor <= $max_ts; $cursor = strtotime( '+1 month', $cursor ) ) {
		$months[] = $cursor;
	}

	$wrapper = get_block_wrapper_attributes(
		array(
			'class'            => 'evrt evrt--roadmap evrt--style-default',
			'data-evrt-layout' => 'roadmap',
		)
	);

	ob_start();
	?>
	<div <?php echo $wrapper; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes. ?>>
		<div class="evrt__months" aria-hidden="true">
		<?php
		foreach ( $months as $month_ts ) :
			?>
			<span class="evrt__month" style="left:<?php echo esc_attr( sprintf( '%.4f%%', max( 0, ( $month_ts - $min_ts ) / $span * 100 ) ) ); ?>"><?php echo esc_html( date_i18n( 'M Y', $month_ts ) ); ?></span><?php endforeach; ?></div>
		<ul class="evrt__lane" role="list">
			<?php foreach ( $ranges as $range ) : ?>
				<?php
				list( $item, $start, $end, $start_ts, $end_ts ) = $range;
				$status  = get_post_meta( $item->ID, '_evrt_status', true );
				$color   = get_post_meta( $item->ID, '_evrt_color', true );
				$icon    = get_post_meta( $item->ID, '_evrt_icon', true );
				$label   = isset( $statuses[ $status ] ) ? $statuses[ $status ] : '';
				$title   = get_the_title( $item );
				$letter  = mb_strtoupper( mb_substr( wp_strip_all_tags( $title ), 0, 1 ) );
				$excerpt = wp_trim_words( wp_strip_all_tags( $item->post_content ), 30 );
				$tip_id  = 'evrt-tip-' . $item->ID;
				$thumb   = get_the_post_thumbnail(
					$item->ID,
					'thumbnail',
					array(
						'class'   => 'evrt__tooltip-thumb',
						'alt'     => '',
						'loading' => 'lazy',
					)
				);
				if ( ! $thumb ) {
					$thumb = '<img class="evrt__tooltip-thumb evrt__image--placeholder" src="' . esc_url( EVRT_URL . 'assets/placeholder.svg' ) . '" alt="" width="64" height="64" loading="lazy">';
				}
				$left       = ( $start_ts - $min_ts ) / $span * 100;
				$width      = max( 2, ( $end_ts - $start_ts ) / $span * 100 );
				$wrap_style = sprintf( 'left:%1$.4f%%;width:%2$.4f%%;', $left, $width ) . ( $color ? '--evrt-color:' . $color . ';' : '' );
				$wrap_class = 'evrt__bar-wrap' . ( $left > 60 ? ' evrt__bar-wrap--end' : '' );
				$is_square  = $width < 6;
				$bar_class  = 'evrt__bar ' . ( $is_square ? 'evrt__bar--square' : 'evrt__bar--pill' );
				?>
				<li class="evrt__bar-row evrt__item--<?php echo esc_attr( $status ); ?>">
					<div class="evrt__bar-meta">
						<span class="evrt__bar-title"><?php echo esc_html( ( $icon ? $icon . ' ' : '' ) . $title ); ?></span>
						<span class="evrt__bar-dates">
							<time datetime="<?php echo esc_attr( $start ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $start ) ); ?></time>
							<?php if ( $end ) : ?>
								&ndash; <time datetime="<?php echo esc_attr( $end ); ?>"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $end ) ); ?></time>
							<?php endif; ?>
						</span>
						<?php if ( $label ) : ?>
							<span class="evrt__status"><?php echo esc_html( $label ); ?></span>
						<?php endif; ?>
					</div>
					<div class="evrt__bar-track">
						<span class="<?php echo esc_attr( $wrap_class ); ?>" style="<?php echo esc_attr( $wrap_style ); ?>">
							<span class="<?php echo esc_attr( $bar_class ); ?>" tabindex="0" aria-describedby="<?php echo esc_attr( $tip_id ); ?>" aria-label="<?php echo esc_attr( $title ); ?>">
								<span class="evrt__bar-letter" aria-hidden="true"><?php echo esc_html( $is_square ? $letter : $title ); ?></span>
							</span>
							<span class="evrt__tooltip" id="<?php echo esc_attr( $tip_id ); ?>" role="tooltip">
								<?php echo wp_kses_post( $thumb ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_kses_post() applied. ?>
								<strong class="evrt__tooltip-title"><?php echo esc_html( $title ); ?></strong>
								<span class="evrt__tooltip-dates"><?php echo esc_html( mysql2date( get_option( 'date_format' ), $start ) . ( $end ? ' – ' . mysql2date( get_option( 'date_format' ), $end ) : '' ) ); ?></span>
								<?php if ( $label ) : ?>
									<span class="evrt__status"><?php echo esc_html( $label ); ?></span>
								<?php endif; ?>
								<?php if ( $excerpt ) : ?>
									<span class="evrt__tooltip-text"><?php echo esc_html( $excerpt ); ?></span>
								<?php endif; ?>
							</span>
						</span>
					</div>
				</li>
			<?php endforeach; ?>
		</ul>
	</div>
	<?php
	return ob_get_clean();
}
