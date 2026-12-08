<?php
/** TamRank settings takeover, P8c: breadcrumb settings (1.3.14). */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'tamrank_settings_register', array( 'TamRank_Settings_P8c', 'register_settings' ) );
add_action( 'tamrank_settings_search_appearance_cards', array( 'TamRank_Settings_P8c', 'render_card' ) );

final class TamRank_Settings_P8c {

    /** Same option TamRank_Breadcrumbs reads. */
    const OPTION = 'tam_rank_breadcrumb_settings';

    /**
     * tamrank_settings_register: the option in the settings form's group.
     * @return void
     */
    public static function register_settings() {
        register_setting( 'tam_rank_settings', self::OPTION, array(
            'type'              => 'array',
            'sanitize_callback' => array( __CLASS__, 'sanitize_form' ),
            'default'           => array(),
        ) );
    }

    /**
     * register_setting() sanitizer.
     * @param mixed $input
     * @return array
     */
    public static function sanitize_form( $input ) {
        if ( ! is_array( $input ) ) {
            $stored = get_option( self::OPTION, array() );
            return is_array( $stored ) ? $stored : array();
        }
        if ( ! class_exists( 'TamRank_Breadcrumbs' ) ) {
            return array();
        }

        return TamRank_Breadcrumbs::sanitize_settings( $input );
    }

    /**
     * tamrank_settings_search_appearance_cards: the breadcrumb card.
     * @return void
     */
    public static function render_card() {
        if ( ! class_exists( 'TamRank_Breadcrumbs' ) ) {
            return;
        }

        $s    = TamRank_Breadcrumbs::get_settings();
        $name = self::OPTION;
        $text = array(
            'separator'      => array( tamrank__( 'p8c_separator_label', 'Separator' ), '/' ),
            'home_label'     => array( tamrank__( 'p8c_home_label', 'Homepage label' ), tamrank__( 'frontend_home', 'Home' ) ),
            'prefix'         => array( tamrank__( 'p8c_prefix_label', 'Text before the trail' ), '' ),
            'archive_prefix' => array( tamrank__( 'p8c_archive_label', 'Before an author or date archive' ), '' ),
            'search_prefix'  => array( tamrank__( 'p8c_search_label', 'Search results crumb' ), sprintf( tamrank__( 'breadcrumb_search_results', 'Search results for “%s”' ), '%s' ) ),
            'label_404'      => array( tamrank__( 'p8c_404_label', '404 crumb' ), tamrank__( 'breadcrumb_not_found', 'Page not found' ) ),
        );
        ?>
        <div class="tr-card" id="tr-breadcrumb-card">
            <div class="tr-card-header">
                <div>
                    <h2 class="tr-card-title"><?php echo esc_html( tamrank__( 'p8c_card_title', 'Breadcrumbs' ) ); ?></h2>
                    <p class="tr-card-subtitle"><?php echo esc_html( tamrank__( 'p8c_card_intro', 'The path above a page, such as Home / Blog / Article. It only shows when your theme or a block displays it.' ) ); ?></p>
                </div>
            </div>
            <div class="tr-card-body">
                <?php foreach ( array( 'separator', 'home_label' ) as $key ) : ?>
                    <?php self::render_field( $key, $name, $s, $text ); ?>
                <?php endforeach; ?>

                <div class="tr-toggle-row">
                    <div class="tr-toggle-row__info">
                        <p class="tr-toggle-row__label"><?php echo esc_html( tamrank__( 'p8c_show_current_label', 'Show the current page' ) ); ?></p>
                        <p class="tr-toggle-row__desc"><?php echo esc_html( tamrank__( 'p8c_show_current_desc', 'The title of the post, page or product being viewed, as the last crumb. Off hides it from the visible trail only: the structured data keeps it, as Google asks.' ) ); ?></p>
                    </div>
                    <label class="tr-toggle-switch">
                        <input type="hidden" name="<?php echo esc_attr( $name . '[show_current]' ); ?>" value="0">
                        <input type="checkbox" id="tr_breadcrumb_show_current"
                            name="<?php echo esc_attr( $name . '[show_current]' ); ?>" value="1" <?php checked( ! empty( $s['show_current'] ) ); ?>>
                        <span class="tr-toggle-track"></span>
                    </label>
                </div>

                <?php
                ?>
                <p class="tr-breadcrumb-preview" id="tr-breadcrumb-preview"
                    data-blog="<?php echo esc_attr( tamrank__( 'p8c_preview_blog', 'Blog' ) ); ?>"
                    data-post="<?php echo esc_attr( tamrank__( 'p8c_preview_post', 'Article' ) ); ?>">
                    <span class="tr-breadcrumb-preview__label"><?php echo esc_html( tamrank__( 'p8c_preview_label', 'Example:' ) ); ?></span>
                    <span class="tr-breadcrumb-preview__trail"></span>
                </p>

                <details class="tr-advanced-details">
                    <summary class="tr-advanced-toggle">
                        <?php echo esc_html( tamrank__( 'p8c_more_options', 'More options' ) ); ?>
                        <i class="tr-advanced-toggle__icon">&#9662;</i>
                    </summary>
                    <?php foreach ( array( 'prefix', 'archive_prefix', 'search_prefix', 'label_404' ) as $key ) : ?>
                        <?php self::render_field( $key, $name, $s, $text ); ?>
                    <?php endforeach; ?>
                    <p class="tr-field-hint">
                        <?php echo esc_html( tamrank__( 'p8c_hint_format', 'In these three fields %s marks where the name or the search term goes; without it, it follows your text. An empty field keeps TamRank\'s own wording.' ) ); ?>
                    </p>
                    <p class="tr-field-hint">
                        <?php echo esc_html( tamrank__( 'p8c_hint_override', 'A separator set on a shortcode or block wins over this one. The homepage label also goes into the breadcrumb structured data.' ) ); ?>
                    </p>
                    <p class="tr-field-hint">
                        <?php echo esc_html( tamrank__( 'p8c_card_desc', 'How the breadcrumb trail looks: the [tamrank_breadcrumb] shortcode, the block and the widget, and the breadcrumb shortcodes of Yoast, Rank Math and AIOSEO that TamRank answers.' ) ); ?>
                    </p>
                </details>
            </div>
        </div>
        <?php
        ob_start();
        ?>
        (function () {
            var box = document.getElementById('tr-breadcrumb-preview');
            if (!box) { return; }
            var trail = box.querySelector('.tr-breadcrumb-preview__trail');
            var sep = document.getElementById('tr_breadcrumb_separator');
            var home = document.getElementById('tr_breadcrumb_home_label');
            var cur = document.getElementById('tr_breadcrumb_show_current');
            function val(el) {
                if (!el) { return ''; }
                var v = el.value.trim();
                return v !== '' ? v : (el.getAttribute('placeholder') || '');
            }
            function draw() {
                var parts = [val(home), box.getAttribute('data-blog')];
                if (!cur || cur.checked) { parts.push(box.getAttribute('data-post')); }
                trail.textContent = parts.join(' ' + (val(sep) || '/') + ' ');
            }
            [sep, home].forEach(function (el) { if (el) { el.addEventListener('input', draw); } });
            if (cur) { cur.addEventListener('change', draw); }
            draw();
        })();
        <?php
        wp_add_inline_script( 'tam-rank-admin', ob_get_clean() );
    }

    /**
     * One text field of the breadcrumb card (presentation helper, 1.3.14).
     * @param string $key  Sub-setting key.
     * @param string $name Option name.
     * @param array  $s    Stored settings.
     * @param array  $text Label + placeholder per key.
     * @return void
     */
    private static function render_field( $key, $name, $s, $text ) {
        ?>
        <div class="tr-field-row">
            <label class="tr-label" for="tr_breadcrumb_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $text[ $key ][0] ); ?></label>
            <input type="text" class="tr-input" id="tr_breadcrumb_<?php echo esc_attr( $key ); ?>"
                name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>"
                value="<?php echo esc_attr( $s[ $key ] ); ?>"
                placeholder="<?php echo esc_attr( $text[ $key ][1] ); ?>" autocomplete="off">
        </div>
        <?php
    }

    /**
     * Add what the source showed as $seo['breadcrumbs'] and a skip key per sub-setting TamRank has no equivalent for.
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function read_seo( array $seo, $plugin ) {
        $found = self::read_source( (string) $plugin );
        if ( null === $found ) {
            return $seo;
        }

        $seo['breadcrumbs'] = $found['settings'];
        foreach ( $found['unmapped'] as $key ) {
            $seo['skipped'][] = $key;
        }

        return $seo;
    }

    /**
     * What the source's breadcrumb showed, as TamRank settings.
     * @param string $plugin yoast|rankmath|aioseo.
     * @return array|null { settings: array, unmapped: string[] }, null when
     */
    private static function read_source( $plugin ) {
        switch ( $plugin ) {
            case 'yoast':
                return self::read_yoast();
            case 'rankmath':
                return self::read_rankmath();
            case 'aioseo':
                return self::read_aioseo();
        }

        return null;
    }

    /**
     * Yoast SEO (wpseo_titles).
     * @return array
     */
    private static function read_yoast() {
        $t = get_option( 'wpseo_titles', array() );
        $t = is_array( $t ) ? $t : array();

        $settings = array(
            'separator'      => self::text( $t, 'breadcrumbs-sep', '»' ),
            'home_label'     => self::own_label( self::text( $t, 'breadcrumbs-home', 'Home' ), tamrank__( 'frontend_home', 'Home' ), 'Home' ),
            'prefix'         => self::text( $t, 'breadcrumbs-prefix', '' ),
            'show_current'   => true,
            'archive_prefix' => self::own_label( self::text( $t, 'breadcrumbs-archiveprefix', 'Archives for' ), '', 'Archives for' ),
            'search_prefix'  => self::own_label( self::text( $t, 'breadcrumbs-searchprefix', 'You searched for' ), '', 'You searched for' ),
            'label_404'      => self::own_label( self::text( $t, 'breadcrumbs-404crumb', 'Error 404: Page not found' ), tamrank__( 'breadcrumb_not_found', 'Page not found' ), 'Error 404: Page not found' ),
        );

        $unmapped = array();

        $term_crumb = array( 'post' => 'category' );
        if ( post_type_exists( 'product' ) ) {
            $term_crumb['product'] = 'product_cat';
        }
        foreach ( $term_crumb as $pt => $tax ) {
            $k = 'post_types-' . $pt . '-maintax';
            if ( ( isset( $t[ $k ] ) && is_scalar( $t[ $k ] ) ? (string) $t[ $k ] : '0' ) !== $tax ) {
                $unmapped[] = 'breadcrumbs_maintax';
            }
        }

        if ( ! array_key_exists( 'breadcrumbs-display-blog-page', $t ) || ! empty( $t['breadcrumbs-display-blog-page'] ) ) {
            $unmapped = array_merge( $unmapped, self::blog_page_unmapped() );
        }

        foreach ( $t as $key => $value ) {
            $key = (string) $key;
            $set = is_scalar( $value ) && '' !== trim( (string) $value ) && '0' !== (string) $value;
            if ( ! $set ) {
                continue;
            }
            if ( preg_match( '/^post_types-(.+)-maintax$/', $key, $m ) ) {
                if ( ! isset( $term_crumb[ $m[1] ] ) ) {
                    $unmapped[] = 'breadcrumbs_maintax';
                }
            } elseif ( preg_match( '/^taxonomy-.+-ptparent$/', $key ) ) {
                $unmapped[] = 'breadcrumbs_ptparent';
            } elseif ( 0 === strpos( $key, 'bctitle-ptarchive-' ) ) {
                $unmapped[] = 'breadcrumbs_bctitle';
            }
        }

        return array( 'settings' => $settings, 'unmapped' => array_values( array_unique( $unmapped ) ) );
    }

    /**
     * Rank Math (rank-math-options-general).
     * @return array|null
     */
    private static function read_rankmath() {
        $g = get_option( 'rank-math-options-general', array() );
        $g = is_array( $g ) ? $g : array();

        $on = isset( $g['breadcrumbs'] ) && TamRank_Settings_P8::rm_on( $g['breadcrumbs'] );
        if ( ! $on && ! current_theme_supports( 'rank-math-breadcrumbs' ) ) {
            return null;
        }

        $settings = array(
            'separator'      => self::text( $g, 'breadcrumbs_separator', '-' ),
            'home_label'     => self::own_label( self::text( $g, 'breadcrumbs_home_label', 'Home' ), tamrank__( 'frontend_home', 'Home' ), 'Home' ),
            'prefix'         => self::text( $g, 'breadcrumbs_prefix', '' ),
            'show_current'   => ! ( isset( $g['breadcrumbs_remove_post_title'] ) && TamRank_Settings_P8::rm_on( $g['breadcrumbs_remove_post_title'] ) ),
            'archive_prefix' => self::own_label( self::format_prefix( self::text( $g, 'breadcrumbs_archive_format', 'Archives for %s' ), '%s' ), '', 'Archives for' ),
            'search_prefix'  => self::own_label( self::format_prefix( self::text( $g, 'breadcrumbs_search_format', 'Results for %s' ), '%s' ), '', 'Results for' ),
            'label_404'      => self::own_label( self::text( $g, 'breadcrumbs_404_label', '404 Error: page not found' ), tamrank__( 'breadcrumb_not_found', 'Page not found' ), '404 Error: page not found' ),
        );

        $unmapped = array();
        if ( isset( $g['breadcrumbs_home'] ) && ! TamRank_Settings_P8::rm_on( $g['breadcrumbs_home'] ) ) {
            $unmapped[] = 'breadcrumbs_home_link';
        }
        if ( isset( $g['breadcrumbs_blog_page'] ) && TamRank_Settings_P8::rm_on( $g['breadcrumbs_blog_page'] ) ) {
            $unmapped = array_merge( $unmapped, self::blog_page_unmapped() );
        }
        if ( isset( $g['breadcrumbs_ancestor_categories'] ) && TamRank_Settings_P8::rm_on( $g['breadcrumbs_ancestor_categories'] ) ) {
            $unmapped[] = 'breadcrumbs_parent_terms';
        }
        if ( isset( $g['breadcrumbs_hide_taxonomy_name'] ) && TamRank_Settings_P8::rm_on( $g['breadcrumbs_hide_taxonomy_name'] ) ) {
            $unmapped[] = 'breadcrumbs_taxonomy_name';
        }

        return array( 'settings' => $settings, 'unmapped' => $unmapped );
    }

    /**
     * All in One SEO (aioseo_options, breadcrumbs.*).
     * @return array
     */
    private static function read_aioseo() {
        $o = TamRank_Settings_P8::aioseo_blob( get_option( 'aioseo_options' ) );
        $c = ( isset( $o['breadcrumbs'] ) && is_array( $o['breadcrumbs'] ) ) ? $o['breadcrumbs'] : array();

        $settings = array(
            'separator'      => self::text( $c, 'separator', '»' ),
            'home_label'     => self::own_label( self::text( $c, 'homepageLabel', 'Home' ), tamrank__( 'frontend_home', 'Home' ), 'Home' ),
            'prefix'         => self::text( $c, 'breadcrumbPrefix', '' ),
            'show_current'   => ! array_key_exists( 'showCurrentItem', $c ) || ! empty( $c['showCurrentItem'] ),
            'archive_prefix' => '',
            'search_prefix'  => self::own_label( self::format_prefix( self::text( $c, 'searchResultFormat', "Search Results for '#breadcrumb_search_string'" ), '#breadcrumb_search_string' ), '', "Search Results for '%s'" ),
            'label_404'      => self::own_label( self::text( $c, 'errorFormat404', '404 - Page Not Found' ), tamrank__( 'breadcrumb_not_found', 'Page not found' ), '404 - Page Not Found' ),
        );

        $unmapped = array();
        if ( array_key_exists( 'homepageLink', $c ) && empty( $c['homepageLink'] ) ) {
            $unmapped[] = 'breadcrumbs_home_link';
        }
        if ( ! empty( $c['showBlogHome'] ) ) {
            $unmapped = array_merge( $unmapped, self::blog_page_unmapped() );
        }
        if ( ! empty( $c['categoryFullHierarchy'] ) ) {
            $unmapped[] = 'breadcrumbs_parent_terms';
        }
        if ( ! empty( $c['linkCurrentItem'] ) ) {
            $unmapped[] = 'breadcrumbs_link_current';
        }

        return array( 'settings' => $settings, 'unmapped' => $unmapped );
    }

    /**
     * A source text field as plain text, the source default when it is missing.
     * @param array  $arr
     * @param string $key
     * @param string $default
     * @return string
     */
    private static function text( array $arr, $key, $default ) {
        $value = ( array_key_exists( $key, $arr ) && is_scalar( $arr[ $key ] ) ) ? (string) $arr[ $key ] : (string) $default;

        return sanitize_text_field( html_entity_decode( $value, ENT_QUOTES, 'UTF-8' ) );
    }

    /**
     * '' when the source label is what TamRank shows anyway, or the source's untranslated English default, so TamRank's own wording keeps follo...
     * @param string $label
     * @param string $tamrank_default '' when there is none to compare with.
     * @param string $source_default  The source's English default.
     * @return string
     */
    private static function own_label( $label, $tamrank_default, $source_default = '' ) {
        if ( ( '' !== $tamrank_default && $label === $tamrank_default ) || ( '' !== $source_default && $label === $source_default ) ) {
            return '';
        }

        return $label;
    }

    /**
     * The skip key for "the blog page in the trail of a post", when the site has one: a static front page with a separate posts page.
     * @return string[]
     */
    private static function blog_page_unmapped() {
        return ( 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_for_posts' ) > 0 ) ? array( 'breadcrumbs_blog_page' ) : array();
    }

    /**
     * A source format ("Archives for %s", "Search Results for '#tag'") as a TamRank prefix: the placeholder becomes %s, other template tags go,...
     * @param string $format
     * @param string $token  The source's placeholder.
     * @return string
     */
    private static function format_prefix( $format, $token ) {
        $format = str_replace( $token, '%s', $format );
        $format = trim( (string) preg_replace( '/\s+/', ' ', (string) preg_replace( '/#[a-z_]+/i', '', $format ) ) );
        if ( 1 === substr_count( $format, '%s' ) && ' %s' === substr( $format, -3 ) ) {
            $format = rtrim( substr( $format, 0, -3 ) );
        }

        return $format;
    }

    /**
     * Write the source's breadcrumb, unless TamRank already has settings of its own: then they stay (a second run never undoes a change the use...
     * @param array  $plan
     * @param array  $seo
     * @param string $plugin
     * @return array
     */
    public static function plan_seo( array $plan, array $seo, $plugin ) {
        if ( empty( $seo['breadcrumbs'] ) || ! is_array( $seo['breadcrumbs'] ) || ! class_exists( 'TamRank_Breadcrumbs' ) ) {
            return $plan;
        }

        $defaults = TamRank_Breadcrumbs::settings_defaults();
        $want     = TamRank_Breadcrumbs::sanitize_settings( $seo['breadcrumbs'] );
        if ( $want === $defaults ) {
            return $plan;
        }

        $stored = get_option( self::OPTION, null );
        $have   = is_array( $stored ) ? TamRank_Breadcrumbs::sanitize_settings( $stored ) : $defaults;
        if ( $have === $want ) {
            return $plan;
        }
        if ( $have !== $defaults ) {
            $plan['kept'][] = 'breadcrumbs';
            return $plan;
        }

        $plan['writes'][ self::OPTION ] = $want;
        $plan['taken'][]                = 'breadcrumbs';

        $shown = array();
        foreach ( array( 'separator', 'home_label', 'prefix' ) as $key ) {
            if ( $want[ $key ] !== $defaults[ $key ] ) {
                $shown[ $key ] = $want[ $key ];
            }
        }
        $plan['details']['breadcrumbs'] = $shown;

        return $plan;
    }

    /**
     * "the breadcrumb settings (separator », homepage label “Start”)" in the taken-over line; without the values in the kept line.
     * @param string $label
     * @param string $key
     * @param array  $details
     * @return string
     */
    public static function seo_item_label( $label, $key, array $details ) {
        if ( 'breadcrumbs' !== $key ) {
            return $label;
        }

        $shown = ( isset( $details['breadcrumbs'] ) && is_array( $details['breadcrumbs'] ) ) ? $details['breadcrumbs'] : array();
        $parts = array();
        if ( isset( $shown['separator'] ) ) {
            $parts[] = sprintf( tamrank__( 'p8c_item_separator', 'separator %s' ), (string) $shown['separator'] );
        }
        if ( isset( $shown['home_label'] ) ) {
            $parts[] = sprintf( tamrank__( 'p8c_item_home', 'homepage label “%s”' ), (string) $shown['home_label'] );
        }
        if ( isset( $shown['prefix'] ) ) {
            $parts[] = sprintf( tamrank__( 'p8c_item_prefix', 'text before the trail “%s”' ), (string) $shown['prefix'] );
        }

        return $parts
            ? sprintf( tamrank__( 'p8c_item_breadcrumbs', 'the breadcrumb settings (%s)' ), implode( ', ', $parts ) )
            : tamrank__( 'p8c_item_breadcrumbs_plain', 'the breadcrumb settings' );
    }

    /**
     * The sub-settings TamRank has no breadcrumb equivalent for.
     * @param array $labels
     * @return array
     */
    public static function skip_labels( array $labels ) {
        $labels['breadcrumbs_maintax']       = tamrank__( 'p8c_skip_maintax', 'the taxonomy per content type in the breadcrumb (TamRank uses the primary category)' );
        $labels['breadcrumbs_ptparent']      = tamrank__( 'p8c_skip_ptparent', 'a content type above a taxonomy in the breadcrumb (TamRank leaves it out)' );
        $labels['breadcrumbs_bctitle']       = tamrank__( 'p8c_skip_bctitle', 'breadcrumb titles for content type archives (TamRank uses the name of the content type)' );
        $labels['breadcrumbs_parent_terms']  = tamrank__( 'p8c_skip_parent_terms', 'parent categories in the breadcrumb (TamRank always shows them)' );
        $labels['breadcrumbs_taxonomy_name'] = tamrank__( 'p8c_skip_taxonomy_name', 'hiding the taxonomy name in the breadcrumb (TamRank never shows it)' );
        $labels['breadcrumbs_link_current']  = tamrank__( 'p8c_skip_link_current', 'a linked current page in the breadcrumb (TamRank never links it, as Google asks)' );
        $labels['breadcrumbs_home_link']     = tamrank__( 'p8c_skip_home_link', 'a breadcrumb without the homepage (TamRank always starts with it)' );
        $labels['breadcrumbs_blog_page']     = tamrank__( 'p8c_skip_blog_page', 'the blog page in the breadcrumb of posts (TamRank leaves it out)' );

        return $labels;
    }
}
