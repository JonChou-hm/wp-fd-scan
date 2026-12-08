<?php
/**
 * Author Pro Footer Block Template.
 *
 * @param   array $attributes - Block attributes.
 * @param   string $content - Block content.
 * @param   WP_Block $block - Block object.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Attributes
$block_id       = isset( $attributes['blockId'] ) ? $attributes['blockId'] : 'footer-' . uniqid();
$anchor         = isset( $attributes['anchor'] ) ? $attributes['anchor'] : '';
$element_id     = ! empty( $anchor ) ? $anchor : $block_id;

$logo_type      = isset( $attributes['logoType'] ) ? $attributes['logoType'] : 'custom';
$logo_text      = isset( $attributes['logoText'] ) ? $attributes['logoText'] : 'AuthorPro.';
$logo_image_url = isset( $attributes['logoImageUrl'] ) ? $attributes['logoImageUrl'] : '';
$description    = isset( $attributes['description'] ) ? $attributes['description'] : '';
$social_links   = ( isset( $attributes['socialLinks'] ) && is_array( $attributes['socialLinks'] ) ) ? $attributes['socialLinks'] : array();

$col2_title     = isset( $attributes['col2Title'] ) ? $attributes['col2Title'] : 'Quick Links';
$menu2_slug     = isset( $attributes['menu2Slug'] ) ? $attributes['menu2Slug'] : '';

$col3_title     = isset( $attributes['col3Title'] ) ? $attributes['col3Title'] : 'Resources';
$menu3_slug     = isset( $attributes['menu3Slug'] ) ? $attributes['menu3Slug'] : '';

$col4_title     = isset( $attributes['col4Title'] ) ? $attributes['col4Title'] : 'Contact Info';
$contact_details = ( isset( $attributes['contactDetails'] ) && is_array( $attributes['contactDetails'] ) ) ? $attributes['contactDetails'] : array();

$copyright_text  = isset( $attributes['copyrightText'] ) ? $attributes['copyrightText'] : '';
$bottom_menu_slug = isset( $attributes['bottomMenuSlug'] ) ? $attributes['bottomMenuSlug'] : '';

// Colors
$bg_color      = isset( $attributes['footerBgColor'] ) ? $attributes['footerBgColor'] : '';
$text_color    = isset( $attributes['textColor'] ) ? $attributes['textColor'] : '';
$heading_color = isset( $attributes['headingColor'] ) ? $attributes['headingColor'] : '';
$accent_color  = isset( $attributes['accentColor'] ) ? $attributes['accentColor'] : '';
$border_color  = isset( $attributes['borderColor'] ) ? $attributes['borderColor'] : '';

// Helper to get menu links safely
$get_menu_links = function( $slug ) {
    if ( ! $slug ) {
        return array();
    }
    $items = wp_get_nav_menu_items( $slug );
    return ( $items && is_array( $items ) ) ? $items : array();
};

$menu2_items  = $get_menu_links( $menu2_slug );
$menu3_items  = $get_menu_links( $menu3_slug );
$bottom_items = $get_menu_links( $bottom_menu_slug );

// CSS Variables
$style_vars = '';
if ( ! empty( $bg_color ) ) {
    $style_vars .= "--awt-footer-bg: {$bg_color}; ";
}
if ( ! empty( $text_color ) ) {
    $style_vars .= "--awt-footer-text: {$text_color}; ";
}
if ( ! empty( $heading_color ) ) {
    $style_vars .= "--awt-footer-heading: {$heading_color}; ";
}
if ( ! empty( $accent_color ) ) {
    $style_vars .= "--awt-footer-accent: {$accent_color}; ";
}
if ( ! empty( $border_color ) ) {
    $style_vars .= "--awt-footer-border: {$border_color}; ";
}

$wrapper_attr = get_block_wrapper_attributes( array(
    'class' => 'awt-footer',
    'id'    => $element_id,
    'style' => trim( $style_vars ),
) );
?>

<footer <?php echo $wrapper_attr; ?>>
    <div class="awt-footer__container">
        <div class="awt-footer__grid">
            <!-- Col 1: Logo & Bio -->
            <div class="awt-footer__brand">
                <a href="<?php echo esc_url( home_url( '/' ) ); ?>" class="awt-footer__logo-wrap">
                    <?php if ( 'image' === $logo_type && $logo_image_url ) : ?>
                        <img src="<?php echo esc_url( $logo_image_url ); ?>" alt="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" class="awt-footer__logo-img" />
                    <?php elseif ( 'site_title' === $logo_type ) : ?>
                        <span class="awt-footer__logo-text">
                            <?php echo esc_html( get_bloginfo( 'name' ) ); ?>
                        </span>
                    <?php else : ?>
                        <span class="awt-footer__logo-badge">
                            <?php echo esc_html( substr( $logo_text, 0, 1 ) ); ?>
                        </span>
                        <span class="awt-footer__logo-text">
                            <?php echo esc_html( $logo_text ); ?>
                        </span>
                    <?php endif; ?>
                </a>
                <?php if ( ! empty( $description ) ) : ?>
                    <p class="awt-footer__tagline">
                        <?php echo wp_kses_post( $description ); ?>
                    </p>
                <?php endif; ?>
                <?php if ( ! empty( $social_links ) && is_array( $social_links ) ) : ?>
                    <div class="awt-footer__socials">
                        <?php foreach ( $social_links as $link ) : 
                            $icon_url    = isset( $link['iconUrl'] ) ? $link['iconUrl'] : '';
                            $svg_content = isset( $link['svgContent'] ) ? $link['svgContent'] : '';
                            $url         = isset( $link['url'] ) ? $link['url'] : '#';
                        ?>
                            <a href="<?php echo esc_url( $url ); ?>" class="awt-footer__social-link" aria-label="Social Link">
                                <?php if ( $icon_url ) : ?>
                                    <img src="<?php echo esc_url( $icon_url ); ?>" alt="Social" />
                                <?php elseif ( ! empty( $svg_content ) ) : ?>
                                    <span><?php
                                        echo wp_kses( $svg_content, [
                                            'svg'   => [
                                                'class'           => true,
                                                'aria-hidden'     => true,
                                                'aria-labelledby' => true,
                                                'role'            => true,
                                                'xmlns'           => true,
                                                'width'           => true,
                                                'height'          => true,
                                                'viewbox'         => true,
                                                'fill'            => true,
                                                'stroke'          => true,
                                                'stroke-width'    => true,
                                                'stroke-linecap'  => true,
                                                'stroke-linejoin' => true,
                                            ],
                                            'g'     => ['fill' => true, 'stroke' => true],
                                            'path'  => ['d' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true],
                                            'circle'=> ['cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true],
                                            'rect'  => ['x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true],
                                            'line'  => ['x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true],
                                            'polygon'=> ['points' => true, 'fill' => true, 'stroke' => true],
                                            'polyline'=> ['points' => true, 'fill' => true, 'stroke' => true],
                                        ]);
                                    ?></span>
                                <?php endif; ?>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Col 2: Quick Links -->
            <div class="awt-footer__column">
                <h4 class="awt-footer__col-title"><?php echo esc_html( $col2_title ); ?></h4>
                <nav class="awt-footer__nav">
                    <ul class="awt-footer__links">
                        <?php if ( ! empty( $menu2_items ) && is_array( $menu2_items ) ) : ?>
                            <?php foreach ( $menu2_items as $item ) : ?>
                                <li>
                                    <a href="<?php echo esc_url( $item->url ); ?>" class="awt-footer__link"><?php echo esc_html( $item->title ); ?></a>
                                </li>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <li class="awt-footer__link" style="font-style: italic; opacity: 0.5;">Select a menu in block settings.</li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>

            <!-- Col 3: Resources -->
            <div class="awt-footer__column">
                <h4 class="awt-footer__col-title"><?php echo esc_html( $col3_title ); ?></h4>
                <nav class="awt-footer__nav">
                    <ul class="awt-footer__links">
                        <?php if ( ! empty( $menu3_items ) && is_array( $menu3_items ) ) : ?>
                            <?php foreach ( $menu3_items as $item ) : ?>
                                <li>
                                    <a href="<?php echo esc_url( $item->url ); ?>" class="awt-footer__link"><?php echo esc_html( $item->title ); ?></a>
                                </li>
                            <?php endforeach; ?>
                        <?php else : ?>
                            <li class="awt-footer__link" style="font-style: italic; opacity: 0.5;">Select a menu in block settings.</li>
                        <?php endif; ?>
                    </ul>
                </nav>
            </div>

            <!-- Col 4: Contact Info -->
            <div class="awt-footer__column">
                <h4 class="awt-footer__col-title"><?php echo esc_html( $col4_title ); ?></h4>
                <?php if ( ! empty( $contact_details ) && is_array( $contact_details ) ) : ?>
                    <ul class="awt-footer__contact-list">
                        <?php foreach ( $contact_details as $detail ) : 
                            $icon_url    = isset( $detail['iconUrl'] ) ? $detail['iconUrl'] : '';
                            $svg_content = isset( $detail['svgContent'] ) ? $detail['svgContent'] : '';
                            $text        = isset( $detail['text'] ) ? $detail['text'] : '';
                        ?>
                            <li class="awt-footer__contact-item">
                                <?php if ( $icon_url ) : ?>
                                    <div class="awt-footer__contact-icon">
                                        <img src="<?php echo esc_url( $icon_url ); ?>" alt="Contact Icon" />
                                    </div>
                                <?php elseif ( ! empty( $svg_content ) ) : ?>
                                    <div class="awt-footer__contact-icon">
                                        <?php
                                        echo wp_kses( $svg_content, [
                                            'svg'      => [
                                                'class'           => true,
                                                'aria-hidden'     => true,
                                                'aria-labelledby' => true,
                                                'role'            => true,
                                                'xmlns'           => true,
                                                'width'           => true,
                                                'height'          => true,
                                                'viewbox'         => true,
                                                'fill'            => true,
                                                'stroke'          => true,
                                                'stroke-width'    => true,
                                                'stroke-linecap'  => true,
                                                'stroke-linejoin' => true,
                                            ],
                                            'g'        => [ 'fill' => true, 'stroke' => true ],
                                            'path'     => [ 'd' => true, 'fill' => true, 'stroke' => true, 'stroke-width' => true, 'stroke-linecap' => true, 'stroke-linejoin' => true ],
                                            'circle'   => [ 'cx' => true, 'cy' => true, 'r' => true, 'fill' => true, 'stroke' => true ],
                                            'rect'     => [ 'x' => true, 'y' => true, 'width' => true, 'height' => true, 'rx' => true, 'fill' => true, 'stroke' => true ],
                                            'line'     => [ 'x1' => true, 'y1' => true, 'x2' => true, 'y2' => true, 'stroke' => true, 'stroke-width' => true ],
                                            'polygon'  => [ 'points' => true, 'fill' => true, 'stroke' => true ],
                                            'polyline' => [ 'points' => true, 'fill' => true, 'stroke' => true ],
                                        ] );
                                        ?>
                                    </div>
                                <?php endif; ?>
                                <span class="awt-footer__contact-text"><?php echo wp_kses_post( $text ); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Bottom Area -->
        <div class="awt-footer__bottom">
            <p class="awt-footer__copyright"><?php echo wp_kses_post( $copyright_text ); ?></p>
            <?php if ( ! empty( $bottom_items ) && is_array( $bottom_items ) ) : ?>
                <div class="awt-footer__legal-links">
                    <?php foreach ( $bottom_items as $item ) : ?>
                        <a href="<?php echo esc_url( $item->url ); ?>" class="awt-footer__legal-link"><?php echo esc_html( $item->title ); ?></a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</footer>
