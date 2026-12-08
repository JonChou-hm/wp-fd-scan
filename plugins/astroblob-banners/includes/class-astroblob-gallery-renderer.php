<?php
/**
 * Gallery renderer shared by the [astroblob_gallery] shortcode and the
 * astroblob/gallery block.
 *
 * Renders from the cached list and the local copies of the images only:
 * visitors' browsers never load anything from AstroBlob.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Builds the gallery markup.
 */
final class Astroblob_Gallery_Renderer {

	/**
	 * Stylesheet and script handle.
	 */
	const HANDLE = 'astroblob-gallery';

	/**
	 * Maximum length of the heading.
	 */
	const MAX_TITLE = 120;

	/**
	 * Whether the script data has been added already.
	 *
	 * @var bool
	 */
	private static $script_data_added = false;

	/**
	 * Register the stylesheet and the lightbox script so they can be enqueued on demand.
	 *
	 * @return void
	 */
	public static function register_assets() {
		wp_register_style(
			self::HANDLE,
			ASTROBLOB_BANNERS_URL . 'assets/css/gallery.css',
			array(),
			ASTROBLOB_BANNERS_VERSION
		);
		wp_register_script(
			self::HANDLE,
			ASTROBLOB_BANNERS_URL . 'assets/js/gallery.js',
			array(),
			ASTROBLOB_BANNERS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Validate raw attributes against allowlists.
	 *
	 * @param array $atts Raw attributes (shortcode names).
	 * @return array<string,mixed> Clean attributes.
	 */
	public static function normalize_atts( $atts ) {
		$atts     = is_array( $atts ) ? $atts : array();
		$settings = Astroblob_Options::get();

		$format = Astroblob_Options::pick( isset( $atts['format'] ) ? $atts['format'] : '', Astroblob_Options::gallery_formats(), 'grid' );
		$counts = Astroblob_Options::gallery_default_counts();

		$count = isset( $atts['count'] ) && is_scalar( $atts['count'] ) ? absint( $atts['count'] ) : 0;
		$count = $count > 0 ? min( Astroblob_Gallery::MAX_LIMIT, $count ) : $counts[ $format ];
		if ( 'spotlight' === $format ) {
			$count = 1;
		}

		$columns = isset( $atts['columns'] ) && is_scalar( $atts['columns'] ) ? absint( $atts['columns'] ) : 0;
		$columns = $columns >= 2 && $columns <= 6 ? $columns : 3;

		$show_title = true;
		if ( isset( $atts['show_title'] ) && is_scalar( $atts['show_title'] ) ) {
			$show_title = ! in_array( strtolower( trim( (string) $atts['show_title'] ) ), array( 'no', 'false', '0', 'off' ), true );
		}

		$show_details = true;
		if ( isset( $atts['show_details'] ) && is_scalar( $atts['show_details'] ) ) {
			$show_details = ! in_array( strtolower( trim( (string) $atts['show_details'] ) ), array( 'no', 'false', '0', 'off' ), true );
		}

		$theme = Astroblob_Options::pick( $settings['theme'], Astroblob_Options::themes(), 'dark' );

		$campaign = isset( $atts['campaign'] ) ? Astroblob_Options::sanitize_campaign( $atts['campaign'] ) : '';
		if ( '' === $campaign ) {
			$campaign = Astroblob_Options::sanitize_campaign( $settings['campaign'] );
		}
		if ( '' === $campaign ) {
			$campaign = 'banner';
		}

		$title = isset( $atts['title'] ) && is_scalar( $atts['title'] ) ? sanitize_text_field( (string) $atts['title'] ) : '';
		$title = function_exists( 'mb_substr' ) ? mb_substr( $title, 0, self::MAX_TITLE ) : substr( $title, 0, self::MAX_TITLE );

		return array(
			'format'       => $format,
			'sort'         => Astroblob_Options::pick( isset( $atts['sort'] ) ? $atts['sort'] : '', Astroblob_Options::gallery_sorts(), 'latest' ),
			'period'       => Astroblob_Options::pick( isset( $atts['period'] ) ? $atts['period'] : '', Astroblob_Options::gallery_periods(), 'all' ),
			'count'        => $count,
			'columns'      => $columns,
			'show_title'   => $show_title,
			'show_details' => $show_details,
			'theme'        => Astroblob_Options::pick( isset( $atts['theme'] ) ? $atts['theme'] : '', Astroblob_Options::themes(), $theme ),
			'title'        => $title,
			'campaign'     => $campaign,
			'font'         => Astroblob_Options::pick( isset( $atts['font'] ) ? $atts['font'] : '', Astroblob_Options::fonts(), Astroblob_Options::pick( $settings['gallery_font'], Astroblob_Options::fonts(), 'site' ) ),
			'text_size'    => Astroblob_Options::pick( isset( $atts['text_size'] ) ? $atts['text_size'] : '', Astroblob_Options::text_sizes(), Astroblob_Options::pick( $settings['gallery_text_size'], Astroblob_Options::text_sizes(), 'normal' ) ),
		);
	}

	/**
	 * Destination of the "See more" and "Join" buttons: the banner URL builder
	 * with utm_content=gallery-<format>.
	 *
	 * @param string $format   Gallery format.
	 * @param string $campaign Campaign.
	 * @return string Raw URL (escape on output).
	 */
	public static function build_url( $format, $campaign ) {
		$url = Astroblob_Renderer::build_url( 'gallery-' . $format, $campaign );

		/**
		 * Filters the gallery destination URL ("See more" and "Join" buttons).
		 *
		 * @since 1.1.0
		 *
		 * @param string $url      URL including UTM parameters.
		 * @param string $format   Gallery format.
		 * @param string $campaign Campaign.
		 */
		return (string) apply_filters( 'astroblob_gallery_url', $url, $format, $campaign );
	}

	/**
	 * Render a gallery.
	 *
	 * @param array $atts Raw attributes using shortcode names.
	 * @return string HTML.
	 */
	public static function render( $atts = array() ) {
		$a      = self::normalize_atts( $atts );
		$url    = self::build_url( $a['format'], $a['campaign'] );
		$images = Astroblob_Gallery::get_images( $a['sort'], $a['period'], $a['count'] );

		/**
		 * Filters the images of a gallery before rendering. URLs must stay local.
		 *
		 * @since 1.1.0
		 *
		 * @param array[] $images Images: id, title, target, author, thumb and full (url, width, height).
		 * @param array   $a      Normalised attributes.
		 */
		$images = (array) apply_filters( 'astroblob_gallery_images', $images, $a );
		$images = array_slice( array_values( $images ), 0, $a['count'] );

		if ( empty( $images ) ) {
			// Visitors see nothing; editors get a hint (also in the block editor preview).
			return current_user_can( 'edit_posts' ) ? self::render_notice( $a, $url ) : '';
		}

		self::enqueue();

		$id      = wp_unique_id( 'astroblob-gallery-' );
		$classes = array(
			'astroblob-gallery',
			'astroblob-gallery--' . $a['format'],
			'astroblob-gallery--theme-' . $a['theme'],
			'astroblob-gallery--font-' . $a['font'],
			'astroblob-gallery--size-' . $a['text_size'],
		);
		if ( in_array( $a['format'], array( 'grid', 'mosaic' ), true ) ) {
			$classes[] = 'astroblob-gallery--cols-' . $a['columns'];
		}
		if ( ! $a['show_title'] ) {
			$classes[] = 'astroblob-gallery--no-captions';
		}

		$settings  = Astroblob_Options::get();
		$club_name = Astroblob_Options::DEFAULT_CLUB !== $settings['club'] && '' !== $settings['club_name'] ? (string) $settings['club_name'] : '';
		if ( '' !== $a['title'] ) {
			$label = $a['title'];
		} elseif ( '' !== $club_name ) {
			/* translators: %s: association name. */
			$label = sprintf( __( 'Astrophotos by members of %s', 'astroblob-banners' ), $club_name );
		} else {
			$label = __( 'Astrophotos from AstroBlob', 'astroblob-banners' );
		}

		ob_start();
		?>
<section id="<?php echo esc_attr( $id ); ?>" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>" data-astroblob-gallery="<?php echo esc_attr( $a['format'] ); ?>" data-join="<?php echo esc_url( $url ); ?>"
		<?php if ( '' !== $a['title'] ) : ?>
			aria-labelledby="<?php echo esc_attr( $id . '-heading' ); ?>"
		<?php else : ?>
			aria-label="<?php echo esc_attr( $label ); ?>"
		<?php endif; ?>
>
		<?php if ( '' !== $a['title'] ) : ?>
		<h2 id="<?php echo esc_attr( $id . '-heading' ); ?>" class="astroblob-gallery__heading"><?php echo self::logo_html( $a['theme'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logo_html() escapes every value. ?><span class="astroblob-gallery__heading-text"><?php echo esc_html( $a['title'] ); ?></span></h2>
		<?php else : ?>
		<div class="astroblob-gallery__header" aria-hidden="true"><?php echo self::logo_html( $a['theme'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- logo_html() escapes every value. ?><span class="astroblob-gallery__label">AstroBlob</span></div>
		<?php endif; ?>
		<?php if ( 'carousel' === $a['format'] ) : ?>
		<div class="astroblob-gallery__viewport" tabindex="0" role="region" aria-roledescription="<?php esc_attr_e( 'carousel', 'astroblob-banners' ); ?>" aria-label="<?php echo esc_attr( $label ); ?>">
		<?php endif; ?>
		<ul class="astroblob-gallery__items" role="list">
			<?php
			foreach ( $images as $index => $image ) {
				echo self::item_html( $image, $a, $index, count( $images ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- item_html() escapes every value.
			}
			?>
		</ul>
		<?php if ( 'carousel' === $a['format'] ) : ?>
		</div>
		<div class="astroblob-gallery__nav" hidden>
			<button type="button" class="astroblob-gallery__arrow astroblob-gallery__arrow--prev" data-astroblob-prev aria-label="<?php esc_attr_e( 'Previous image', 'astroblob-banners' ); ?>"><?php echo self::arrow_svg( 'prev' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></button>
			<div class="astroblob-gallery__dots" data-astroblob-dots></div>
			<button type="button" class="astroblob-gallery__arrow astroblob-gallery__arrow--next" data-astroblob-next aria-label="<?php esc_attr_e( 'Next image', 'astroblob-banners' ); ?>"><?php echo self::arrow_svg( 'next' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static SVG. ?></button>
		</div>
		<?php endif; ?>
		<p class="astroblob-gallery__footer">
			<?php echo self::cta_html( $url, __( 'See more on AstroBlob', 'astroblob-banners' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cta_html() escapes every value. ?>
		</p>
</section>
		<?php
		$html = self::compact( (string) ob_get_clean() );

		/**
		 * Filters the final gallery HTML.
		 *
		 * @since 1.1.0
		 *
		 * @param string  $html   Gallery markup.
		 * @param array   $a      Normalised attributes.
		 * @param array[] $images Images.
		 * @param string  $url    Destination URL of the buttons.
		 */
		return (string) apply_filters( 'astroblob_gallery_html', $html, $a, $images, $url );
	}

	/**
	 * Markup of one image.
	 *
	 * @param array $image Image (local URLs).
	 * @param array $a     Normalised attributes.
	 * @param int   $index Position.
	 * @param int   $total Number of images.
	 * @return string
	 */
	private static function item_html( array $image, array $a, $index, $total ) {
		$large   = in_array( $a['format'], array( 'carousel', 'spotlight' ), true );
		$src     = $large ? $image['full'] : $image['thumb'];
		$caption = self::caption_parts( $image );
		$alt     = self::alt_text( $image );
		$details = self::detail_lines( $image );
		$overlay = ( ! $large && $a['show_details'] ) ? self::overlay_text( $image ) : '';
		/* translators: 1: position of the current image, 2: number of images. */
		$position = sprintf( __( '%1$d of %2$d', 'astroblob-banners' ), $index + 1, $total );

		// Lightbox lines: title, then the capture details when enabled. The author is always credited.
		$box = array( $details['title'], '', $details['author'] );
		if ( $a['show_details'] ) {
			$box = array( $details['title'], $details['capture'], self::join_parts( array( $details['place'], $details['author'] ) ) );
		}

		// Visible caption of large formats: up to three short lines.
		$lines = array();
		if ( $large ) {
			$lines = array(
				$a['show_title'] ? $details['title'] : '',
				$a['show_details'] ? $details['capture'] : '',
				self::join_parts( array( $a['show_details'] ? $details['place'] : '', ( $a['show_title'] || $a['show_details'] ) ? $details['author'] : '' ) ),
			);
		}

		ob_start();
		?>
<li class="astroblob-gallery__item"
		<?php if ( 'carousel' === $a['format'] ) : ?>
			role="group" aria-roledescription="<?php esc_attr_e( 'slide', 'astroblob-banners' ); ?>"
			aria-label="<?php echo esc_attr( $position ); ?>"
		<?php endif; ?>
>
	<figure class="astroblob-gallery__figure">
		<a class="astroblob-gallery__link no-lightbox nolightbox nofancybox" href="<?php echo esc_url( $image['full']['url'] ); ?>" rel="noopener" data-elementor-open-lightbox="no" data-slb-active="0" data-index="<?php echo esc_attr( (string) $index ); ?>" data-line1="<?php echo esc_attr( $box[0] ); ?>" data-line2="<?php echo esc_attr( $box[1] ); ?>" data-line3="<?php echo esc_attr( $box[2] ); ?>" data-width="<?php echo esc_attr( (string) $image['full']['width'] ); ?>" data-height="<?php echo esc_attr( (string) $image['full']['height'] ); ?>">
			<img class="astroblob-gallery__img" src="<?php echo esc_url( $src['url'] ); ?>" width="<?php echo esc_attr( (string) $src['width'] ); ?>" height="<?php echo esc_attr( (string) $src['height'] ); ?>" alt="<?php echo esc_attr( $alt ); ?>" loading="<?php echo ( $large && 0 === $index ) ? 'eager' : 'lazy'; ?>" decoding="async" />
			<?php if ( '' !== $overlay ) : ?>
			<span class="astroblob-gallery__overlay" title="<?php echo esc_attr( $overlay ); ?>"><?php echo esc_html( $overlay ); ?></span>
			<?php endif; ?>
		</a>
		<?php if ( $large && '' !== implode( '', $lines ) ) : ?>
		<figcaption class="astroblob-gallery__caption astroblob-gallery__caption--full">
			<?php foreach ( $lines as $n => $line ) : ?>
				<?php if ( '' !== $line ) : ?>
			<span class="astroblob-gallery__line astroblob-gallery__line--<?php echo esc_attr( (string) ( $n + 1 ) ); ?>" title="<?php echo esc_attr( $line ); ?>"><?php echo esc_html( $line ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
		</figcaption>
		<?php elseif ( ! $large && $a['show_title'] && ( '' !== $caption['target'] || '' !== $caption['title'] || '' !== $caption['author'] ) ) : ?>
		<figcaption class="astroblob-gallery__caption">
			<?php if ( '' !== $caption['target'] ) : ?>
			<span class="astroblob-gallery__target" title="<?php echo esc_attr( $caption['target'] ); ?>"><?php echo esc_html( $caption['target'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $caption['title'] ) : ?>
			<span class="astroblob-gallery__title" title="<?php echo esc_attr( $caption['title'] ); ?>"><?php echo esc_html( $caption['title'] ); ?></span>
			<?php endif; ?>
			<?php if ( '' !== $caption['author'] ) : ?>
			<span class="astroblob-gallery__author" title="<?php echo esc_attr( $caption['author'] ); ?>"><?php echo esc_html( $caption['author'] ); ?></span>
			<?php endif; ?>
		</figcaption>
		<?php endif; ?>
	</figure>
</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Full caption details (plain text, escape on output).
	 *
	 * - title:   title, or the target when there is no title.
	 * - capture: localized capture date · telescope name (aperture f/ratio).
	 * - place:   observatory · country.
	 * - author:  "by <author>" when the author allowed credit.
	 *
	 * @param array $image Image.
	 * @return array{title:string,capture:string,place:string,author:string}
	 */
	private static function detail_lines( array $image ) {
		$telescope   = isset( $image['telescope'] ) && is_array( $image['telescope'] ) ? $image['telescope'] : array();
		$observatory = isset( $image['observatory'] ) && is_array( $image['observatory'] ) ? $image['observatory'] : array();

		$date = ! empty( $image['captured_at'] ) ? (string) wp_date( (string) get_option( 'date_format' ), (int) $image['captured_at'] ) : '';

		$specs    = array();
		$aperture = isset( $telescope['aperture_mm'] ) ? (float) $telescope['aperture_mm'] : 0.0;
		$ratio    = isset( $telescope['focal_ratio'] ) ? (float) $telescope['focal_ratio'] : 0.0;
		$focal    = isset( $telescope['focal_length_mm'] ) ? (float) $telescope['focal_length_mm'] : 0.0;
		if ( $ratio <= 0 && $aperture > 0 && $focal > 0 ) {
			$ratio = $focal / $aperture;
		}
		if ( $aperture > 0 ) {
			/* translators: %s: telescope aperture in millimetres. */
			$specs[] = sprintf( __( '%s mm', 'astroblob-banners' ), self::format_number( $aperture ) );
		}
		if ( $ratio > 0 ) {
			/* translators: %s: telescope focal ratio, e.g. 7.4. */
			$specs[] = sprintf( __( 'f/%s', 'astroblob-banners' ), self::format_number( $ratio ) );
		}
		$scope = isset( $telescope['name'] ) ? (string) $telescope['name'] : '';
		if ( $specs ) {
			$scope = trim( $scope . ' (' . implode( ' ', $specs ) . ')' );
		}

		$place = self::join_parts(
			array(
				isset( $observatory['name'] ) ? (string) $observatory['name'] : '',
				! empty( $observatory['country_code'] ) ? self::country_name( (string) $observatory['country_code'] ) : '',
			)
		);

		$author = '';
		if ( '' !== (string) $image['author'] ) {
			/* translators: %s: AstroBlob username of the author. */
			$author = sprintf( __( 'by %s', 'astroblob-banners' ), $image['author'] );
		}

		return array(
			'title'   => '' !== (string) $image['title'] ? (string) $image['title'] : (string) $image['target'],
			'capture' => self::join_parts( array( $date, $scope ) ),
			'place'   => $place,
			'author'  => $author,
		);
	}

	/**
	 * One-line overlay for tiles: telescope name · observatory name.
	 *
	 * @param array $image Image.
	 * @return string
	 */
	private static function overlay_text( array $image ) {
		return self::join_parts(
			array(
				isset( $image['telescope']['name'] ) ? (string) $image['telescope']['name'] : '',
				isset( $image['observatory']['name'] ) ? (string) $image['observatory']['name'] : '',
			)
		);
	}

	/**
	 * Join the non-empty parts with " · ".
	 *
	 * @param string[] $parts Parts.
	 * @return string
	 */
	private static function join_parts( array $parts ) {
		return implode( ' · ', array_filter( array_map( 'strval', $parts ), 'strlen' ) );
	}

	/**
	 * Localized number with at most one decimal (150, 7.4).
	 *
	 * @param float $value Number.
	 * @return string
	 */
	private static function format_number( $value ) {
		$value = round( (float) $value, 1 );

		return number_format_i18n( $value, floor( $value ) === $value ? 0 : 1 );
	}

	/**
	 * Country name in the site language, or the ISO code without the intl extension.
	 *
	 * @param string $code ISO 3166-1 alpha-2 code.
	 * @return string
	 */
	private static function country_name( $code ) {
		$code = strtoupper( $code );
		if ( class_exists( 'Locale' ) ) {
			$name = Locale::getDisplayRegion( '-' . $code, get_locale() );
			if ( is_string( $name ) && '' !== $name && $name !== $code ) {
				return $name;
			}
		}

		return $code;
	}

	/**
	 * Caption parts: target, title (when it differs from the target) and author.
	 *
	 * @param array $image Image.
	 * @return array{target:string,title:string,author:string}
	 */
	private static function caption_parts( array $image ) {
		$target = (string) $image['target'];
		$title  = (string) $image['title'];
		if ( '' !== $target && 0 === strcasecmp( $target, $title ) ) {
			$title = '';
		}
		$author = '';
		if ( '' !== (string) $image['author'] ) {
			/* translators: %s: AstroBlob username of the author. */
			$author = sprintf( __( 'by %s', 'astroblob-banners' ), $image['author'] );
		}

		return array(
			'target' => $target,
			'title'  => $title,
			'author' => $author,
		);
	}

	/**
	 * Alternative text of an image.
	 *
	 * @param array $image Image.
	 * @return string
	 */
	private static function alt_text( array $image ) {
		$parts = self::caption_parts( $image );
		if ( '' !== $parts['title'] && '' !== $parts['target'] ) {
			/* translators: 1: image title, 2: astronomical target, e.g. M31. */
			return sprintf( __( '%1$s (%2$s)', 'astroblob-banners' ), $parts['title'], $parts['target'] );
		}
		if ( '' !== $parts['title'] || '' !== $parts['target'] ) {
			return '' !== $parts['title'] ? $parts['title'] : $parts['target'];
		}

		return __( 'Astrophoto', 'astroblob-banners' );
	}

	/**
	 * Notice shown instead of an empty gallery, to editors only.
	 *
	 * @param array  $a   Normalised attributes.
	 * @param string $url Destination URL.
	 * @return string
	 */
	private static function render_notice( array $a, $url ) {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );

		ob_start();
		?>
<div class="astroblob-gallery astroblob-gallery--empty astroblob-gallery--theme-<?php echo esc_attr( $a['theme'] ); ?> astroblob-gallery--font-<?php echo esc_attr( $a['font'] ); ?> astroblob-gallery--size-<?php echo esc_attr( $a['text_size'] ); ?>" role="note">
	<p class="astroblob-gallery__notice-title"><?php esc_html_e( 'AstroBlob gallery: no images to show yet', 'astroblob-banners' ); ?></p>
	<p><?php esc_html_e( 'No member of this association has allowed website display yet. Members enable "Allow my association to show this image on its website" on their images in AstroBlob.', 'astroblob-banners' ); ?></p>
	<p class="astroblob-gallery__notice-hint"><?php esc_html_e( 'If you just added the gallery, the images may still be downloading: reload the page in a minute. Only logged-in editors see this notice; visitors see nothing.', 'astroblob-banners' ); ?></p>
	<p class="astroblob-gallery__footer"><?php echo self::cta_html( $url, __( 'See more on AstroBlob', 'astroblob-banners' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- cta_html() escapes every value. ?></p>
</div>
		<?php
		return self::compact( (string) ob_get_clean() );
	}

	/**
	 * Decorative AstroBlob mascot (local SVG, hidden from assistive technology).
	 *
	 * @param string $variant   dark|light: the background it sits on.
	 * @param string $css_class CSS class.
	 * @return string
	 */
	private static function mascot_img( $variant, $css_class ) {
		$file = 'light' === $variant ? 'astroblob-mascot-on-light.svg' : 'astroblob-mascot-on-dark.svg';

		return sprintf(
			'<img class="%1$s" src="%2$s" alt="" aria-hidden="true" width="16" height="20" decoding="async" />',
			esc_attr( $css_class ),
			esc_url( ASTROBLOB_BANNERS_URL . 'assets/images/' . $file )
		);
	}

	/**
	 * AstroBlob mascot for the section header, matching the gallery theme.
	 *
	 * @param string $theme dark|light|auto.
	 * @return string
	 */
	private static function logo_html( $theme ) {
		if ( 'auto' === $theme ) {
			return sprintf(
				'<picture class="astroblob-gallery__logo-picture"><source srcset="%1$s" media="(prefers-color-scheme: dark)" />%2$s</picture>',
				esc_url( ASTROBLOB_BANNERS_URL . 'assets/images/astroblob-mascot-on-dark.svg' ),
				self::mascot_img( 'light', 'astroblob-gallery__logo' )
			);
		}

		return self::mascot_img( 'light' === $theme ? 'light' : 'dark', 'astroblob-gallery__logo' );
	}

	/**
	 * Call-to-action link.
	 *
	 * @param string $url  Destination URL.
	 * @param string $text Button text.
	 * @return string
	 */
	private static function cta_html( $url, $text ) {
		return sprintf(
			'<a class="astroblob-gallery__cta" href="%1$s" target="_blank" rel="noopener">%2$s %3$s<span class="astroblob-gallery__sr">%4$s</span></a>',
			esc_url( $url ),
			esc_html( $text ),
			self::arrow_svg( 'next' ),
			esc_html__( '(opens in a new tab)', 'astroblob-banners' )
		);
	}

	/**
	 * Arrow icon.
	 *
	 * @param string $direction prev|next.
	 * @return string
	 */
	private static function arrow_svg( $direction ) {
		$path = 'prev' === $direction ? 'M19 12H6m5-6-6 6 6 6' : 'M5 12h13m-5-6 6 6-6 6';

		return '<svg aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24"><path d="' . esc_attr( $path ) . '" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}

	/**
	 * Enqueue the stylesheet and the lightbox script, and pass the labels once.
	 *
	 * @return void
	 */
	private static function enqueue() {
		if ( ! wp_style_is( self::HANDLE, 'registered' ) || ! wp_script_is( self::HANDLE, 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );

		if ( self::$script_data_added ) {
			return;
		}
		self::$script_data_added = true;

		wp_add_inline_script(
			self::HANDLE,
			'window.astroblobGallery = ' . wp_json_encode(
				array(
					'close'    => __( 'Close', 'astroblob-banners' ),
					'prev'     => __( 'Previous image', 'astroblob-banners' ),
					'next'     => __( 'Next image', 'astroblob-banners' ),
					'join'     => __( 'Join AstroBlob', 'astroblob-banners' ),
					'newTab'   => __( '(opens in a new tab)', 'astroblob-banners' ),
					/* translators: 1: position of the current image, 2: number of images. */
					'position' => __( '%1$d of %2$d', 'astroblob-banners' ),
					/* translators: %d: image number. */
					'goTo'     => __( 'Go to image %d', 'astroblob-banners' ),
					'dialog'   => __( 'Image viewer', 'astroblob-banners' ),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Collapse whitespace between tags so wpautop() or widget filters cannot inject <br>/<p>.
	 *
	 * @param string $html Markup.
	 * @return string
	 */
	private static function compact( $html ) {
		$html = (string) preg_replace( '/\s+/', ' ', $html );
		$html = trim( (string) preg_replace( '/>\s+</', '><', $html ) );

		return str_replace( '" >', '">', $html );
	}
}
