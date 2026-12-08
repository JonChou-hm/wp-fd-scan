<?php
/** Accessible no-JavaScript renderer. @package Logo_Rescue */
defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Renderer {
	/** @var Logo_Rescue_Assets */
	private $assets;

	/** @param Logo_Rescue_Assets $assets Assets. */
	public function __construct( Logo_Rescue_Assets $assets ) { $this->assets = $assets; }

	/** @param array<int,array<string,mixed>> $records Records. @param array<string,mixed> $options Options. @return string */
	public function render( array $records, array $options ) {
		if ( ! $records ) {
			return '';
		}
		$options = array_merge(
			array(
				'show_title' => false, 'lazyload' => false, 'link_target' => '_self', 'image_size' => 'full',
				'extra_class' => '', 'heading' => '', 'columns' => 4, 'scroll' => 1, 'dots' => true,
				'arrows' => true, 'autoplay' => true, 'interval' => 3000, 'speed' => 800, 'loop' => true,
				'rtl' => false, 'max_height' => 250, 'hide_border' => true, 'static_preview' => false,
			),
			$options
		);
		$static_preview = ! empty( $options['static_preview'] );
		$needs_carousel = ! $static_preview && count( $records ) > 1;
		$this->assets->enqueue( $needs_carousel );
		$classes = array( 'logo-rescue', $static_preview ? 'logo-rescue--grid' : 'logo-rescue--carousel' );
		if ( ! empty( $options['extra_class'] ) ) {
			$classes = array_merge( $classes, $this->safe_classes( $options['extra_class'] ) );
		}

		$output = '';
		if ( ! empty( $options['heading'] ) ) {
			$output .= '<h2 class="logo-rescue__heading">' . esc_html( $options['heading'] ) . '</h2>';
		}

		$instance_id = wp_unique_id( 'logo-rescue-' );
		$viewport_id = $instance_id . '-viewport';
		$columns     = isset( $options['columns'] ) ? (int) $options['columns'] : 4;
		$style       = '--logo-rescue-columns:' . $columns . ';--logo-rescue-tablet-columns:' . min( $columns, 3 ) . ';--logo-rescue-mobile-columns:' . min( $columns, 2 ) . ';--logo-rescue-max-height:' . ( isset( $options['max_height'] ) ? (int) $options['max_height'] : 250 ) . 'px;';

		if ( $static_preview ) {
			$output .= '<div class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '" role="list">';
		} else {
			$config = array(
				'columns'  => $columns,
				'scroll'   => (int) $options['scroll'],
				'dots'     => (bool) $options['dots'],
				'arrows'   => (bool) $options['arrows'],
				'autoplay' => (bool) $options['autoplay'],
				'interval' => (int) $options['interval'],
				'speed'    => (int) $options['speed'],
				'loop'     => (bool) $options['loop'],
				'rtl'      => (bool) $options['rtl'],
				/* translators: %d: logo group number. */
				'dotLabel' => __( 'Go to logo group %d', 'lifeboat-logo-rescue' ),
			);
			$output .= '<div id="' . esc_attr( $instance_id ) . '" class="' . esc_attr( implode( ' ', array_unique( $classes ) ) ) . '" data-logo-rescue-carousel data-config="' . esc_attr( wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) ) . '" dir="' . ( $config['rtl'] ? 'rtl' : 'ltr' ) . '" role="region" aria-roledescription="' . esc_attr__( 'carousel', 'lifeboat-logo-rescue' ) . '" aria-label="' . esc_attr__( 'Logo showcase', 'lifeboat-logo-rescue' ) . '" style="' . esc_attr( $style ) . '">';
			$output .= '<div id="' . esc_attr( $viewport_id ) . '" class="logo-rescue__viewport" tabindex="0"><div class="logo-rescue__track" role="list">';
		}
		foreach ( $records as $record ) {
			$image = '';
			if ( ! empty( $record['attachment_id'] ) ) {
				$alt   = '' !== $record['alt'] ? $record['alt'] : $record['title'];
				$image = wp_get_attachment_image(
					$record['attachment_id'],
					$options['image_size'],
					false,
					array( 'class' => 'logo-rescue__image', 'alt' => $alt, 'loading' => $options['lazyload'] ? 'lazy' : 'eager' )
				);
			}

			$has_image = ! empty( $image );
			$content   = $has_image
				? $image
				: '<span class="logo-rescue__placeholder">' . esc_html( $record['title'] ) . '</span>';

			if ( $record['url'] ) {
				$content = '<a class="logo-rescue__link" href="' . esc_url( $record['url'] ) . '" target="' . esc_attr( $options['link_target'] ) . '"' . ( '_blank' === $options['link_target'] ? ' rel="noopener noreferrer"' : '' ) . '>' . $content . '</a>';
			}
			$item_class = 'logo-rescue__item';
			if ( empty( $options['hide_border'] ) && ! $static_preview ) {
				$item_class .= ' logo-rescue__item--bordered';
			}
			$output .= '<figure class="' . esc_attr( $item_class ) . '" role="listitem">' . $content;
			if ( $options['show_title'] && $has_image ) {
				$output .= '<figcaption class="logo-rescue__title">' . esc_html( $record['title'] ) . '</figcaption>';
			}
			$output .= '</figure>';
		}
		if ( $static_preview ) {
			return $output . '</div>';
		}

		$output .= '</div></div><div class="logo-rescue__controls" hidden>';
		if ( ! empty( $options['arrows'] ) ) {
			$output .= '<button class="logo-rescue__button logo-rescue__previous" type="button" aria-controls="' . esc_attr( $viewport_id ) . '" aria-label="' . esc_attr__( 'Previous logos', 'lifeboat-logo-rescue' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m15 18-6-6 6-6"/></svg></button>';
		}
		if ( ! empty( $options['dots'] ) ) {
			$output .= '<div class="logo-rescue__dots" role="group" aria-label="' . esc_attr__( 'Choose a logo group', 'lifeboat-logo-rescue' ) . '"></div>';
		}
		if ( ! empty( $options['autoplay'] ) ) {
			$output .= '<button class="logo-rescue__button logo-rescue__toggle" type="button" aria-controls="' . esc_attr( $viewport_id ) . '" aria-label="' . esc_attr__( 'Pause automatic movement', 'lifeboat-logo-rescue' ) . '" data-pause-label="' . esc_attr__( 'Pause automatic movement', 'lifeboat-logo-rescue' ) . '" data-play-label="' . esc_attr__( 'Play automatic movement', 'lifeboat-logo-rescue' ) . '"><span aria-hidden="true">Ⅱ</span></button>';
		}
		if ( ! empty( $options['arrows'] ) ) {
			$output .= '<button class="logo-rescue__button logo-rescue__next" type="button" aria-controls="' . esc_attr( $viewport_id ) . '" aria-label="' . esc_attr__( 'Next logos', 'lifeboat-logo-rescue' ) . '"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m9 18 6-6-6-6"/></svg></button>';
		}
		return $output . '</div></div>';
	}

	/** @param string $value Classes. @return string[] */
	private function safe_classes( $value ) {
		$classes = preg_split( '/\s+/', $value, -1, PREG_SPLIT_NO_EMPTY );
		return array_values( array_filter( array_map( 'sanitize_html_class', $classes ) ) );
	}
}
