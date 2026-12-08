<?php
/**
 * Dynamic CSS for Zeventra
 */

if (!defined('ABSPATH')) exit;

use Zeventra\Helper;

$zozo_eb_helper = new Helper();


$zozo_event_page_title_color = $zozo_eb_helper->get_options( 'page_title_color', '' )['normal'] ?? '';
if ( ! empty( $zozo_event_page_title_color ) ) {
    echo "
    .zozo-page-title .title-heading {
    color: " . esc_attr( $zozo_event_page_title_color ) . ";
    }";
}

$zozo_event_breadcrumb_color = $zozo_eb_helper->get_options( 'breadcrumb_color' )['normal'] ?? '#ffffff';
if ( ! empty( $zozo_event_breadcrumb_color ) ) {
    echo "
    .zozo-page-title .zozo-event-breadcrumb,
    .zozo-page-title .zozo-event-breadcrumb .current,
    .zozo-page-title .zozo-event-breadcrumb .separator {
        color: " . esc_attr( $zozo_event_breadcrumb_color ) . ";
    }";
}

$zozo_event_breadcrumb_link_color = $zozo_eb_helper->get_options( 'breadcrumb_link_color', array() );
if ( isset( $zozo_event_breadcrumb_link_color['normal'] ) ) {
    echo "
    .zozo-event-breadcrumb a {
        color: " . esc_attr( $zozo_event_breadcrumb_link_color['normal'] ) . ";
    }";
}
if ( isset( $zozo_event_breadcrumb_link_color['hover'] ) && ! empty( $zozo_event_breadcrumb_link_color['hover'] ) ) {
    echo "
    .zozo-event-breadcrumb a:hover {
        color: " . esc_attr( $zozo_event_breadcrumb_link_color['hover'] ) . ";
    }";
}

$zozo_event_page_title_background_data = $zozo_eb_helper->get_options( 'page_title_bg', array() );
$zozo_event_page_title_bg_color = $zozo_event_page_title_background_data['bg_color'] ?? '';
if ( ! empty( $zozo_event_page_title_bg_color ) ) {
    echo "
    section.zozo-page-title {
        background-color: " . esc_attr( $zozo_event_page_title_bg_color ) . ";
    }";
}
$zozo_event_page_title_bg_image = $zozo_event_page_title_background_data['image']['url'] ?? $zozo_event_page_title_background_data['image'] ?? $zozo_event_page_title_background_data['url'] ?? '';
if ( ! empty( $zozo_event_page_title_bg_image ) ) {
    echo "
    section.zozo-page-title {
        background-image: url('" . esc_url( $zozo_event_page_title_bg_image ) . "');
        background-repeat: " . esc_attr( $zozo_event_page_title_background_data['bg_repeat'] ?? 'no-repeat' ) . ";
        background-size: " . esc_attr( $zozo_event_page_title_background_data['bg_size'] ?? 'cover' ) . ";
        background-position: " . esc_attr( $zozo_event_page_title_background_data['bg_position'] ?? 'center center' ) . ";
        background-attachment: " . esc_attr( $zozo_event_page_title_background_data['bg_attachment'] ?? 'scroll' ) . ";
    }";
}

$zozo_event_page_title_color   = $zozo_eb_helper->get_options( 'page_title_overlay', '' )['normal'] ?? '';
if ( ! empty( $zozo_event_page_title_color ) ) {
    echo "
    .zozo-page-title-overlay {
        background-color: " . esc_attr( $zozo_event_page_title_color ) . ";
    }";
}

$zozo_opts = get_option( 'zozo_eventcalendar', array() );
if ( ! is_array( $zozo_opts ) ) {
    $zozo_opts = array();
}

// Public global appearance CSS only. Per-event Appearance was removed; do not
// read post IDs from the request (avoids arbitrary post data access).

// Global Appearance only (Primary + Secondary). Per-event Appearance tab removed.
$zozo_eb_brand_colors      = Helper::get_brand_colors();
$zozo_eb_brand_primary     = $zozo_eb_brand_colors['primary'];
$zozo_eb_brand_secondary   = $zozo_eb_brand_colors['secondary'];

$zozo_eb_primary_color = $zozo_eb_brand_primary;

$zozo_eb_enable_custom_colors = ! empty( $zozo_opts['enable_custom_colors'] );
$zozo_eb_text_color           = $zozo_eb_enable_custom_colors
    ? Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333333' )
    : '#333333';
$zozo_eb_heading_color        = $zozo_eb_enable_custom_colors
    ? Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222222' )
    : '#222222';
$zozo_eb_excerpt_color        = $zozo_eb_enable_custom_colors
    ? Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555555' )
    : '#555555';

// Border radius setting removed from UI; preserve previous default styling.
$zozo_eb_border_radius = 5;

header( 'Content-type: text/css' );

echo '
:root {
    --zozo-primary-color: ' . esc_attr( $zozo_eb_brand_primary ) . ';
    --zozo-secondary-color: ' . esc_attr( $zozo_eb_brand_secondary ) . ';
    --zozo-primary: var(--zozo-primary-color);
    --zozo-secondary: var(--zozo-secondary-color);
}

.zozo-calendar-wrapper,
.zozo-event-info,
.zozo-latest-events li,
.zozo-past-events li {
    color: ' . esc_attr( $zozo_eb_text_color ) . ';
}

.zozo-calendar-wrapper h2,
.zozo-calendar-wrapper h3,
.zozo-calendar-wrapper h4,
.zozo-event-box h2 {
    color: ' . esc_attr( $zozo_eb_heading_color ) . ';
}

.zozo-calendar-wrapper small,
.zozo-event-info small,
.zozo-event-excerpt {
    color: ' . esc_attr( $zozo_eb_excerpt_color ) . ';
}

.zozo-event-single-meta {
    border-radius: ' . intval( $zozo_eb_border_radius ) . 'px !important;
    overflow: hidden;
}
';

$zozo_opts = get_option('zozo_eventcalendar', []);
$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']);

if ($zozo_eb_enable_custom_colors) {
    $zozo_eb_primary_color = $zozo_eb_brand_primary;
    $zozo_eb_text_color    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333333' );
    $zozo_eb_heading_color = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222222' );
    $zozo_eb_excerpt_color = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555555' );

    echo "
    .zozo-cover-split .cover-date { color: " . esc_attr($zozo_eb_primary_color) . "; }
    .zozo-cover-split .cover-title { color: " . esc_attr($zozo_eb_heading_color) . "; }
    .zozo-cover-split .zozo-cover-excerpt { color: " . esc_attr($zozo_eb_excerpt_color) . "; }
    .zozo-cover-split .cover-btn { 
        background: " . esc_attr($zozo_eb_primary_color) . "; 
        border: 1px solid " . esc_attr($zozo_eb_primary_color) . "; 
        color: #fff; 
    }
    .zozo-cover-split .cover-btn:hover { 
        background: #fff; 
        color: " . esc_attr($zozo_eb_primary_color) . "; 
    }
    ";

}



$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']);
if ($zozo_eb_enable_custom_colors) {
    $zozo_eb_primary_color = $zozo_eb_brand_primary;
    $zozo_eb_text_color    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333333' );
    $zozo_eb_heading_color = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222222' );
    $zozo_eb_excerpt_color = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555555' );

    echo "
    .zozo-event-date-badge { background: " . esc_attr($zozo_eb_primary_color) . "; }
    .zozo-event-content { color: " . esc_attr($zozo_eb_text_color) . "; }
    .grid-title a { color: " . esc_attr($zozo_eb_heading_color) . "; }
    .grid-title a:hover { color: " . esc_attr($zozo_eb_primary_color) . "; }
    .zozo-event-desc { color: " . esc_attr($zozo_eb_excerpt_color) . "; }
    .zozo-event-content .event-btn { background: " . esc_attr($zozo_eb_primary_color) . "; display: inline-block; }
    .zozo-event-content .event-btn:hover { background: #fff; color: " . esc_attr($zozo_eb_primary_color) . "; }
    .zozo-events-pagination a, .zozo-events-pagination span { color: " . esc_attr($zozo_eb_text_color) . "; }
    .zozo-events-pagination a:hover, .zozo-events-pagination .current { background: " . esc_attr($zozo_eb_primary_color) . "; color: #fff; border-color: " . esc_attr($zozo_eb_primary_color) . "; }
    .btn-primary { background-color: " . esc_attr($zozo_eb_primary_color) . "; border-color: " . esc_attr($zozo_eb_primary_color) . "; color: #fff; }
    ";

}

// PAGE TITLE SETTINGS

$zozo_global_opts = get_option( 'zozo_eventcalendar', array() );
$zozo_global_opts = is_array( $zozo_global_opts ) ? $zozo_global_opts : array();

// Page title styles always use global plugin Page Title settings.
$zozo_page_title_opts = $zozo_global_opts;

/* PAGE TITLE BACKGROUND */
$zozo_eb_page_title_bg = $zozo_page_title_opts['page_title_bg'] ?? [];

$zozo_eb_page_title_bg_color = '';
$zozo_eb_page_title_bg_image = '';

if ( is_array( $zozo_eb_page_title_bg ) ) {

    $zozo_eb_page_title_bg_color = $zozo_eb_page_title_bg['bg_color'] ?? '';

    if ( is_array( $zozo_eb_page_title_bg_color ) ) {
        $zozo_eb_page_title_bg_color = $zozo_eb_page_title_bg_color['normal'] ?? '';
    }

    $zozo_eb_page_title_bg_image = $zozo_eb_page_title_bg['image']['url']
        ?? $zozo_eb_page_title_bg['image']
        ?? '';
}


/* BREADCRUMB */
$zozo_eb_breadcrumb_color = '';

if ( ! empty( $zozo_page_title_opts['breadcrumb_color'] ) ) {

    if ( is_array( $zozo_page_title_opts['breadcrumb_color'] ) ) {

        $zozo_eb_breadcrumb_color = $zozo_page_title_opts['breadcrumb_color']['normal']
            ?? reset( $zozo_page_title_opts['breadcrumb_color'] );

    } else {

        $zozo_eb_breadcrumb_color = $zozo_page_title_opts['breadcrumb_color'];
    }
}


/* BREADCRUMB LINK */
$zozo_eb_breadcrumb_link_color = '';
$zozo_eb_breadcrumb_link_hover = '';

if ( ! empty( $zozo_page_title_opts['breadcrumb_link_color'] ) ) {

    if ( is_array( $zozo_page_title_opts['breadcrumb_link_color'] ) ) {

        $zozo_eb_breadcrumb_link_color = $zozo_page_title_opts['breadcrumb_link_color']['normal'] ?? '';

        $zozo_eb_breadcrumb_link_hover = $zozo_page_title_opts['breadcrumb_link_color']['hover']
            ?? $zozo_eb_breadcrumb_link_color;

    } else {

        $zozo_eb_breadcrumb_link_color = $zozo_page_title_opts['breadcrumb_link_color'];
        $zozo_eb_breadcrumb_link_hover = $zozo_eb_breadcrumb_link_color;
    }
}


$zozo_opts = get_option('zozo_eventcalendar', []);
if (!is_array($zozo_opts)) {
    $zozo_opts = [];
}

$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']);
if ($zozo_eb_enable_custom_colors) {
    $zozo_eb_primary_color = $zozo_eb_brand_primary;
    $zozo_eb_text_color    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333333' );
    $zozo_eb_heading_color = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222222' );
    $zozo_eb_excerpt_color = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555555' );

    echo "
    /* List View */
    .zozo-list-content { color: " . esc_attr($zozo_eb_text_color) . "; }
    .zozo-event-title a { color: " . esc_attr($zozo_eb_heading_color) . "; }
    .zozo-event-title a:hover { color: " . esc_attr($zozo_eb_primary_color) . "; }
    .zozo-event-desc { color: " . esc_attr($zozo_eb_excerpt_color) . "; }
    .zozo-list-content .event-btn {
        background: " . esc_attr($zozo_eb_primary_color) . ";
        border: 1px solid " . esc_attr($zozo_eb_primary_color) . ";
        color: #fff;
    }
    .zozo-list-content .event-btn:hover {
        background: #fff;
        color: " . esc_attr($zozo_eb_primary_color) . ";
    }
    .zozo-events-pagination a,
    .zozo-events-pagination span { color: " . esc_attr($zozo_eb_text_color) . "; }
    .zozo-events-pagination a:hover,
    .zozo-events-pagination .current {
        background: " . esc_attr($zozo_eb_primary_color) . ";
        border-color: " . esc_attr($zozo_eb_primary_color) . ";
        color: #fff;
    }
    ";

}

// LIST VIEW (NEW STRUCTURE SAFE)

$zozo_eb_masonry_columns = !empty($zozo_opts['masonry_columns']) ? intval($zozo_opts['masonry_columns']) : 3;
$zozo_eb_gap_size        = !empty($zozo_opts['gap_size']) ? intval($zozo_opts['gap_size']) : 20;
$zozo_eb_load_more       = isset($zozo_opts['load_more']) ? (bool) $zozo_opts['load_more'] : true;
$zozo_eb_lazy_load       = isset($zozo_opts['lazy_load']) ? (bool) $zozo_opts['lazy_load'] : true;

echo "
.zozo-pinterest-grid {
    column-count: " . esc_attr( (int) $zozo_eb_masonry_columns ) . ";
    column-gap: " . esc_attr( (int) $zozo_eb_gap_size ) . "px;
    padding: 2rem;
    background: #f9fafc;
}

.zozo-pinterest-card {
    break-inside: avoid;
    margin-bottom: " . esc_attr( (int) $zozo_eb_gap_size ) . "px;
}

.grid-sizer {
    width: calc(100% / " . esc_attr( (int) $zozo_eb_masonry_columns ) . ");
    display: inline-block;
}
";



    
if ($zozo_eb_enable_custom_colors) {
    $zozo_eb_primary_color = $zozo_eb_brand_primary;
    $zozo_eb_text_color    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333333' );
    $zozo_eb_heading_color = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222222' );
    $zozo_eb_excerpt_color = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555555' );

    echo "
    .zozo-pinterest-title {
        color: " . esc_attr($zozo_eb_heading_color) . ";
    }
    .zozo-pinterest-title:hover {
        color: " . esc_attr($zozo_eb_primary_color) . ";
    }
    .zozo-masonry-desc {
        color: " . esc_attr($zozo_eb_excerpt_color) . ";
    }
    .zozo-pinterest-badge {
        background: " . esc_attr($zozo_eb_primary_color) . ";
        color: #fff;
    }
    .zozo-pinterest-btn {
        background: " . esc_attr($zozo_eb_primary_color) . ";
        color: #fff;
        border: 1px solid " . esc_attr($zozo_eb_primary_color) . ";

    }
    .zozo-pinterest-btn:hover {
        background: #fff;
        color: " . esc_attr($zozo_eb_primary_color) . ";
    }
    ";

}



$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']);

// Grid settings
$zozo_eb_grid_columns = intval($zozo_opts['zozo_taxonomy_grid_columns'] ?? 3);
$zozo_eb_thumb_height = $zozo_opts['zozo_taxonomy_thumb_height'] ?? '250px';
$zozo_eb_height      = $zozo_opts['zozo_taxonomy_grid_item_size']['height'] ?? 'auto';

    echo "
    /* Archive Page Dynamic Styles */
    .zozo-archive-grid {
        display: grid;
        grid-template-columns: repeat(" . esc_attr($zozo_eb_grid_columns) . ", 1fr);
        gap: 24px;
    }

    .zozo-archive-grid .event-thumb {
        height: " . esc_attr($zozo_eb_thumb_height) . ";
        overflow: hidden;
    }
    .zozo-archive-grid .event-thumb img {
        width: 100%;
        height: 100%;
        object-fit: cover;
    }

    .zozo-archive-grid .event-card {
        border: 1px solid #ddd;
        padding: 16px;
        border-radius: 6px;
        transition: 0.3s;
        width: 100%;
        height: " . esc_attr($zozo_eb_height) . ";
        box-sizing: border-box;
        color: " . esc_attr($zozo_eb_text_color) . ";
    }
    .zozo-archive-grid .event-card:hover {
        box-shadow: 0 4px 10px rgba(0,0,0,0.1);
    }
    
    .zozo-archive-grid .event-card h3 a {
        color: " . esc_attr($zozo_eb_heading_color) . ";
        text-decoration: none;
    }
    .zozo-archive-grid .event-card h3 a:hover {
        color: " . esc_attr($zozo_eb_primary_color) . ";
    }

    .zozo-archive-grid .event-card p {
        color: " . esc_attr($zozo_eb_excerpt_color) . ";
    }

    .zozo-archive-grid .event-card .event-btn {
        background: " . esc_attr($zozo_eb_primary_color) . ";
        color: #fff;
        border: 1px solid " . esc_attr($zozo_eb_primary_color) . ";
        display: inline-block;
        padding: 8px 16px;
        text-decoration: none;
    }
    .zozo-archive-grid .event-card .event-btn:hover {
        background: #fff;
        color: " . esc_attr($zozo_eb_primary_color) . ";
    }
    ";

// Layout options
$zozo_eb_columns = intval($zozo_opts['zozo_organizer_grid_columns'] ?? 2);
$zozo_eb_gap     = $zozo_opts['zozo_organizer_grid_gap'] ?? [];

$zozo_eb_gap_top    = isset($zozo_eb_gap['top']) ? zozo_eb_css_unit($zozo_eb_gap['top'], '15px') : '15px';
$zozo_eb_gap_right  = isset($zozo_eb_gap['right']) ? zozo_eb_css_unit($zozo_eb_gap['right'], '15px') : '15px';
$zozo_eb_gap_bottom = isset($zozo_eb_gap['bottom']) ? zozo_eb_css_unit($zozo_eb_gap['bottom'], '15px') : '15px';
$zozo_eb_gap_left   = isset($zozo_eb_gap['left']) ? zozo_eb_css_unit($zozo_eb_gap['left'], '15px') : '15px';

$zozo_eb_item_size = $zozo_opts['zozo_organizer_grid_item_size'] ?? [];

$zozo_eb_thumb_h = !empty($zozo_opts['zozo_organizer_thumb_height']) 
    ? zozo_eb_css_unit($zozo_opts['zozo_organizer_thumb_height']) 
    : '250px';

$zozo_eb_thumb_w = !empty($zozo_opts['zozo_organizer_thumb_width']) 
    ? zozo_eb_css_unit($zozo_opts['zozo_organizer_thumb_width']) 
    : '100%';

// Helper function
function zozo_eb_css_unit($value, $default = '15px') {
    if ($value === '' || $value === null) return $default;
    return is_numeric($value) ? $value.'px' : $value;
}

// LAYOUT CSS
echo "

/* GRID GAP */
.zozo-grid-row {
    --bs-gutter-x: " . esc_attr($zozo_eb_gap_left) . " !important;
    --bs-gutter-y: " . esc_attr($zozo_eb_gap_top) . " !important;
}

.org-event-thumb img {
    height: " . esc_attr($zozo_eb_thumb_h) . ";
}

";


// COLOR CSS 
$zozo_eb_enable_custom_colors = !empty($zozo_opts['enable_custom_colors']);
if ($zozo_eb_enable_custom_colors) {

    $zozo_eb_primary = $zozo_eb_brand_primary;
    $zozo_eb_text    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333' );
    $zozo_eb_heading = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222' );
    $zozo_eb_excerpt = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555' );

echo "

.zozo-organizer-grid h3 a {
    color: " . esc_attr( $zozo_eb_heading ) . ";
    text-decoration: none;
}

.zozo-organizer-grid h3 a:hover {
    color: " . esc_attr( $zozo_eb_primary ) . ";
}

.zozo-organizer-grid p {
    color: " . esc_attr( $zozo_eb_excerpt ) . ";
}

.zozo-organizer-grid .event-card {
    color: " . esc_attr( $zozo_eb_text ) . ";
}

";

}


// Get Framework options
$term = get_queried_object();
$taxonomy = ( is_object( $term ) && isset( $term->taxonomy ) ) ? $term->taxonomy : '';

// Load global options only
$zozo_opts = get_option( 'zozo_eventcalendar', [] );
$zozo_eb_columns = 2; // default
switch ($taxonomy) {
    case 'zozo_event_category':
        $zozo_eb_grid_gap      = $zozo_opts['categories_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_categories_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events in this Category', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_categories_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_categories_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_categories_thumb_height'] ?? '250px'; 
        break;

    case 'zozo_event_tag':
        $zozo_eb_grid_gap      = $zozo_opts['tags_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_tags_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events with this Tag', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_tags_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_tags_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_tags_thumb_height'] ?? '250px'; 
        break;

    case 'zozo_event_label':
        $zozo_eb_grid_gap      = $zozo_opts['label_grid_gap'] ?? ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = $zozo_opts['zozo_label_grid_item_size'] ?? ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events with this Label', 'zeventra');
        $zozo_eb_alignment     = $zozo_opts['zozo_label_alignment'] ?? 'center';
        $zozo_eb_columns    = $zozo_opts['zozo_label_grid_columns'] ?? 2; 
        $zozo_eb_thumb_h    = $zozo_opts['zozo_label_thumb_height'] ?? '250px'; 
        break;

    default:
        $zozo_eb_grid_gap      = ['top'=>'15px','right'=>'15px','bottom'=>'15px','left'=>'15px'];
        $zozo_eb_grid_size     = ['width'=>'300px','height'=>'auto'];
        $zozo_eb_section_title = __('Events', 'zeventra');
        $zozo_eb_alignment     = 'left';
        break;
}
$zozo_eb_gap_top    = $zozo_eb_grid_gap['top'] ?? '15px';
$zozo_eb_gap_right  = $zozo_eb_grid_gap['right'] ?? '15px';
$zozo_eb_width      = isset($zozo_eb_grid_size['width']) ? (is_numeric($zozo_eb_grid_size['width']) ? $zozo_eb_grid_size['width'].'px' : $zozo_eb_grid_size['width']) : '300px';
$zozo_eb_width     = isset($zozo_eb_grid_size['height']) ? (is_numeric($zozo_eb_grid_size['height']) ? $zozo_eb_grid_size['height'].'px' : $zozo_eb_grid_size['height']) : 'auto';

echo "

.zozo-grid-row {
    --bs-gutter-x: " . esc_attr( $zozo_eb_gap_right ) . " !important;
    --bs-gutter-y: " . esc_attr( $zozo_eb_gap_top ) . " !important;
}

.zozo-taxonomy-grid .event-card {
    width: " . esc_attr( $zozo_eb_width ) . ";
    height: " . esc_attr( $zozo_eb_width ) . ";
}

.tax-event-thumb img {
    height: " . esc_attr( $zozo_eb_thumb_h  ) . ";
}

";

if (!empty($zozo_opts['enable_custom_colors'])) {

    $zozo_eb_primary = $zozo_eb_brand_primary;
    $zozo_eb_text    = Helper::get_hex_color( $zozo_opts['text_color'] ?? '', '#333' );
    $zozo_eb_heading = Helper::get_hex_color( $zozo_opts['heading_color'] ?? '', '#222' );
    $zozo_eb_excerpt = Helper::get_hex_color( $zozo_opts['excerpt_color'] ?? '', '#555' );

    echo "
    .zozo-taxonomy-grid h3 a {
        color: ". esc_attr( $zozo_eb_heading ) . ";
        text-decoration: none;
    }
    .zozo-taxonomy-grid h3 a:hover {
        color: ". esc_attr( $zozo_eb_primary ) . ";
    }
    .zozo-taxonomy-grid p {
        color: ". esc_attr( $zozo_eb_excerpt) . ";
    }
    .zozo-taxonomy-grid .event-card {
        color: ". esc_attr( $zozo_eb_text ) . ";
    }
    ";
}

exit;
