<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
class CBASP_Shortcode {
    private static $instance = null;

    private static $counter = 0;

    public static function instance() {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        add_shortcode( 'conobe_before_after', array($this, 'shortcode_handler') );
        add_shortcode( 'conobe_before_and_after_slider', array($this, 'shortcode_handler') );
    }

    public function shortcode_handler( $atts ) {
        return self::render_slider( (array) $atts );
    }

    private static function media_tag(
        $type,
        $attachment_id,
        $fallback_url,
        $class,
        $alt
    ) {
        return self::image_tag(
            $attachment_id,
            $fallback_url,
            $class,
            $alt
        );
    }

    private static function image_tag(
        $attachment_id,
        $fallback_url,
        $class,
        $alt
    ) {
        if ( $attachment_id && wp_attachment_is_image( $attachment_id ) ) {
            $src = wp_get_attachment_image_url( $attachment_id, 'full' );
            if ( $src ) {
                $srcset = wp_get_attachment_image_srcset( $attachment_id, 'full' );
                $sizes = ( $srcset ? wp_get_attachment_image_sizes( $attachment_id, 'full' ) : '' );
                return sprintf(
                    '<img class="%1$s" src="%2$s"%3$s%4$s alt="%5$s" loading="lazy">',
                    esc_attr( $class ),
                    esc_url( $src ),
                    ( $srcset ? ' srcset="' . esc_attr( $srcset ) . '"' : '' ),
                    ( $sizes ? ' sizes="' . esc_attr( $sizes ) . '"' : '' ),
                    esc_attr( $alt )
                );
            }
        }
        return sprintf(
            '<img class="%1$s" src="%2$s" alt="%3$s" loading="lazy">',
            esc_attr( $class ),
            esc_url( $fallback_url ),
            esc_attr( $alt )
        );
    }

    /**
     * Validates a colour value against a strict allowlist of CSS colour formats
     * to prevent CSS injection via the inline style attribute.
     */
    private static function sanitize_color( $value, $default ) {
        $value = trim( (string) $value );
        if ( '' === $value ) {
            return $default;
        }
        $hex = sanitize_hex_color( $value );
        if ( $hex ) {
            return $hex;
        }
        if ( preg_match( '/^rgba?\\(\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*,\\s*\\d{1,3}\\s*(,\\s*(0|1|0?\\.\\d+)\\s*)?\\)$/i', $value ) ) {
            return $value;
        }
        if ( preg_match( '/^hsla?\\(\\s*\\d{1,3}\\s*,\\s*\\d{1,3}%\\s*,\\s*\\d{1,3}%\\s*(,\\s*(0|1|0?\\.\\d+)\\s*)?\\)$/i', $value ) ) {
            return $value;
        }
        if ( in_array( strtolower( $value ), array('transparent', 'currentcolor'), true ) ) {
            return $value;
        }
        return $default;
    }

    public static function render_slider( $atts ) {
        $atts = CBASP_Defaults::sanitize_atts( $atts );
        if ( empty( $atts['image1'] ) || empty( $atts['image2'] ) ) {
            if ( is_admin() || defined( 'REST_REQUEST' ) && REST_REQUEST ) {
                return '<p style="color:#b32d2e;">' . esc_html__( 'Conobe Before & After Slider: please select both a Before and an After image.', 'conobe-before-and-after-image-slider' ) . '</p>';
            }
            return '';
        }
        wp_enqueue_style( 'cbasp-frontend' );
        wp_enqueue_script( 'cbasp-frontend' );
        self::$counter++;
        $id = 'cbasp-slider-' . self::$counter . '-' . wp_rand( 1000, 9999 );
        $icons = CBASP_Defaults::icons();
        $icon_svg = ( isset( $icons[$atts['icon']] ) ? $icons[$atts['icon']]['svg'] : '' );
        $max_width = ( preg_match( '/^\\d+$/', $atts['width'] ) ? $atts['width'] . 'px' : $atts['width'] );
        $label_position = 'bottom';
        $filter_value = 'none';
        $bar_color = self::sanitize_color( $atts['bar_color'], '#ffffff' );
        $handle_bg = self::sanitize_color( $atts['handle_bg'], '#ffffff' );
        $handle_border = self::sanitize_color( $atts['handle_border'], '#3b82f6' );
        $icon_color = self::sanitize_color( $atts['icon_color'], '#3b82f6' );
        $label_bg = self::sanitize_color( $atts['label_bg'], 'rgba(0,0,0,0.6)' );
        $label_color = self::sanitize_color( $atts['label_color'], '#ffffff' );
        $bar_width = absint( $atts['bar_width'] );
        $handle_size = absint( $atts['handle_size'] );
        $border_radius = absint( $atts['border_radius'] );
        $max_width = preg_replace( '/[^0-9a-zA-Z%.-]/', '', $max_width );
        $aspect_ratio = preg_replace( '/[^0-9\\/.]/', '', $atts['aspect_ratio'] );
        if ( $max_width == 'auto' ) {
            $max_width = 'auto';
        } elseif ( false !== strpos( $max_width, 'px' ) ) {
            $max_width = absint( $max_width ) . 'px';
        } elseif ( false !== strpos( $max_width, '%' ) ) {
            $max_width = absint( $max_width ) . '%';
        }
        $allowable_ratios = array(
            '16/9',
            '4/3',
            '1/1',
            '21/9',
            '3/4'
        );
        if ( !in_array( $aspect_ratio, $allowable_ratios, true ) ) {
            $aspect_ratio = '16/9';
        }
        $style_vars = sprintf(
            '--cbasp-bar-color:%1$s;--cbasp-bar-width:%2$dpx;--cbasp-handle-bg:%3$s;--cbasp-handle-border:%4$s;--cbasp-handle-size:%5$dpx;--cbasp-icon-color:%6$s;--cbasp-label-bg:%7$s;--cbasp-label-color:%8$s;--cbasp-radius:%9$dpx;--cbasp-max-width:%10$s;--cbasp-aspect:%11$s;--cbasp-filter:%12$s;',
            $bar_color,
            $bar_width,
            $handle_bg,
            $handle_border,
            $handle_size,
            $icon_color,
            $label_bg,
            $label_color,
            $border_radius,
            $max_width,
            $aspect_ratio,
            $filter_value
        );
        $classes = array('cbasp-slider');
        if ( 'yes' === $atts['shadow'] ) {
            $classes[] = 'cbasp-shadow';
        }
        ob_start();
        ?>
		<div
			class="<?php 
        echo esc_attr( implode( ' ', $classes ) );
        ?>"
			id="<?php 
        echo esc_attr( $id );
        ?>"
			data-orientation="<?php 
        echo esc_attr( $atts['orientation'] );
        ?>"
			data-start="<?php 
        echo esc_attr( $atts['start_position'] );
        ?>"
			data-move-on-hover="<?php 
        echo esc_attr( $atts['move_on_hover'] );
        ?>"
			<?php 
        ?>
			style="<?php 
        echo esc_attr( $style_vars );
        ?>">
			<?php 
        echo self::media_tag(
            $atts['image2_type'],
            $atts['image2_id'],
            $atts['image2'],
            'cbasp-media-after',
            ( '' !== $atts['after_alt'] ? $atts['after_alt'] : $atts['label2'] )
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- media_tag() escapes its own output.
        ?>
			<?php 
        if ( 'yes' === $atts['show_labels'] ) {
            ?>
				<span class="cbasp-label cbasp-label-after"><?php 
            echo esc_html( $atts['label2'] );
            ?></span>
			<?php 
        }
        ?>

			<div class="cbasp-overlay">
				<?php 
        echo self::media_tag(
            $atts['image1_type'],
            $atts['image1_id'],
            $atts['image1'],
            'cbasp-media-before',
            ( '' !== $atts['before_alt'] ? $atts['before_alt'] : $atts['label1'] )
        );
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- media_tag() escapes its own output.
        ?>
				<?php 
        if ( 'yes' === $atts['show_labels'] ) {
            ?>
					<span class="cbasp-label cbasp-label-before"><?php 
            echo esc_html( $atts['label1'] );
            ?></span>
				<?php 
        }
        ?>
			</div>

			<div class="cbasp-handle">
				<span class="cbasp-handle-icon"><?php 
        echo $icon_svg;
        // phpcs:ignore -- fixed, trusted internal SVG set.
        ?></span>
			</div>
		</div>
<?php 
        return ob_get_clean();
    }

}
