<?php
/** Legacy shortcode compatibility. @package Logo_Rescue */
defined( 'ABSPATH' ) || exit;

final class Logo_Rescue_Shortcode {
	/** @var Logo_Rescue_Shortcode|null Exact instance that successfully registered the compatibility callback. */
	private static $registered_instance;

	/** @var Logo_Rescue_Legacy_Repository */ private $repository;
	/** @var Logo_Rescue_Renderer */ private $renderer;

	public function __construct( Logo_Rescue_Legacy_Repository $repository, Logo_Rescue_Renderer $renderer ) {
		$this->repository = $repository;
		$this->renderer   = $renderer;
	}

	/** Register without replacing an existing callback. */
	public function register() {
		if ( ! shortcode_exists( 'logoshowcase' ) ) {
			add_shortcode( 'logoshowcase', array( $this, 'handle' ) );
			self::$registered_instance = $this;
		}
	}

	/**
	 * Determine whether a callback is the exact callback registered by Logo Rescue.
	 *
	 * @param mixed $callback Registered shortcode callback.
	 * @return bool
	 */
	public static function owns_callback( $callback ) {
		return null !== self::$registered_instance
			&& is_array( $callback )
			&& isset( $callback[0], $callback[1] )
			&& self::$registered_instance === $callback[0]
			&& 'handle' === $callback[1];
	}

	/** @param array|string $attributes Attributes. @return string */
	public function handle( $attributes ) {
		$attributes = shortcode_atts(
			array(
				'limit' => 15, 'cat_id' => '', 'cat_name' => '', 'orderby' => 'date', 'order' => 'ASC',
				'link_target' => 'self', 'show_title' => 'false', 'image_size' => 'full', 'lazyload' => '',
				'extra_class' => '', 'className' => '', 'align' => '',
				'design' => 'design-1', 'slides_column' => 4, 'slides_scroll' => 1, 'dots' => 'true', 'arrows' => 'true',
				'autoplay' => 'true', 'autoplay_interval' => 3000, 'speed' => 800, 'center_mode' => 'false', 'rtl' => '',
				'loop' => 'true', 'hide_border' => 'true', 'max_height' => 250, 'start_slide' => '',
			),
			is_array( $attributes ) ? $attributes : array(),
			'logoshowcase'
		);

		$options = self::normalize_render_options( $attributes );
		return $this->renderer->render( $this->repository->find( $attributes ), $options );
	}

	/** @param array<string,mixed> $attributes Shortcode attributes. @return array<string,mixed> */
	public static function normalize_render_options( array $attributes ) {
		$attributes = array_merge(
			array(
				'show_title' => 'false', 'lazyload' => '', 'link_target' => 'self', 'image_size' => 'full',
				'extra_class' => '', 'className' => '', 'align' => '', 'cat_name' => '', 'slides_column' => 4,
				'slides_scroll' => 1, 'dots' => 'true', 'arrows' => 'true', 'autoplay' => 'true',
				'autoplay_interval' => 3000, 'speed' => 800, 'loop' => 'true', 'center_mode' => 'false',
				'rtl' => '', 'max_height' => 250, 'hide_border' => 'true',
			),
			$attributes
		);
		$link_targets = array( 'blank' => '_blank', '_blank' => '_blank', 'self' => '_self', '_self' => '_self' );
		$link_target  = strtolower( trim( (string) $attributes['link_target'] ) );
		$lazyload     = strtolower( trim( (string) $attributes['lazyload'] ) );
		$columns      = self::bounded_int( $attributes['slides_column'], 4, 1, 12 );
		$align        = '' !== trim( (string) $attributes['align'] ) ? 'align' . sanitize_html_class( $attributes['align'] ) : '';

		return array(
			'show_title' => self::to_bool( $attributes['show_title'], false ),
			'lazyload'   => in_array( $lazyload, array( 'ondemand', 'progressive' ), true ),
			'link_target'=> isset( $link_targets[ $link_target ] ) ? $link_targets[ $link_target ] : '_self',
			'image_size' => self::image_size( $attributes['image_size'] ),
			'extra_class'=> trim( $attributes['extra_class'] . ' ' . $attributes['className'] . ' ' . $align ),
			'heading'    => trim( (string) $attributes['cat_name'] ),
			'columns'    => $columns,
			'scroll'     => self::bounded_int( $attributes['slides_scroll'], 1, 1, $columns ),
			'dots'       => self::to_bool( $attributes['dots'], true ),
			'arrows'     => self::to_bool( $attributes['arrows'], true ),
			'autoplay'   => self::to_bool( $attributes['autoplay'], true ),
			'interval'   => self::bounded_int( $attributes['autoplay_interval'], 3000, 1000, 60000 ),
			'speed'      => self::bounded_int( $attributes['speed'], 800, 0, 3000 ),
			'loop'       => self::to_bool( $attributes['loop'], true ),
			'center_mode'=> self::to_bool( $attributes['center_mode'], false ),
			'rtl'        => '' === trim( (string) $attributes['rtl'] ) ? is_rtl() : self::to_bool( $attributes['rtl'], false ),
			'max_height' => self::bounded_int( $attributes['max_height'], 250, 32, 1000 ),
			'hide_border'=> self::to_bool( $attributes['hide_border'], true ),
		);
	}

	/** @param mixed $value Value. @param int $default Default. @param int $minimum Minimum. @param int $maximum Maximum. @return int */
	private static function bounded_int( $value, $default, $minimum, $maximum ) {
		$value = trim( (string) $value );
		if ( '' === $value || ! preg_match( '/^-?\d+$/', $value ) ) {
			return $default;
		}
		$value = (int) $value;
		return $value < $minimum || $value > $maximum ? $default : $value;
	}

	/** @param mixed $value Value. @param bool $default Default. @return bool */
	private static function to_bool( $value, $default ) {
		if ( null === $value || '' === trim( (string) $value ) ) {
			return $default;
		}
		$result = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
		return null === $result ? $default : $result;
	}

	/** @param mixed $value Value. @return string|int[] */
	private static function image_size( $value ) {
		$value = sanitize_key( (string) $value );
		if ( 'original' === $value ) {
			return 'full';
		}
		return in_array( $value, get_intermediate_image_sizes(), true ) || 'full' === $value ? $value : 'full';
	}
}
