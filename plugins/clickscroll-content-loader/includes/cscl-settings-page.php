<?php
/* Callback function for add new menu in backend */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

function cscl_menu()
{
    add_menu_page(
        esc_html__("ClickScroll Content Loader", "clickscroll-content-loader"),
        esc_html__("ClickScroll Content Loader", "clickscroll-content-loader"),
        "manage_options",
        "clickscroll-content-loader-posts",
        "cscl_settings_page"
    );
}
add_action("admin_menu", "cscl_menu");
/* End callback function for add new menu in backend */

/* Callback function for for sanitize text */
function cscl_sanitize_text_field( $value ) {
    return sanitize_text_field( $value );
}
/* End Callback function for sanitize text */

/* Callback function for sanitize URL */
function cscl_sanitize_url( $value ) {
    return esc_url_raw( $value );
}
/* End Callback function for sanitize URL */

/* Callback function for sanitize trigger */
function cscl_sanitize_array( $value ) {
    if ( empty( $value ) ) {
        return array();
    }

    return array_map( 'absint', (array) $value );
}
/* End Callback function for sanitize array */

/* Callback function for sanitize trigger */
function cscl_sanitize_trigger( $value ) {
    $allowed = array( 'click', 'scroll' );
    $value = sanitize_key( $value );

    return in_array( $value, $allowed, true ) ? $value : 'click';
}
/* End Callback function for sanitize trigger */

/* Callback function for sanitize columns */
function cscl_sanitize_columns( $value ) {
    $value = absint( $value );

    if ( $value < 1 || $value > 4 ) {
        return 3;
    }

    return $value;
}
/* End Callback function for sanitize columns */

/* Callback function for sanitize order */
function cscl_sanitize_order( $value ) {
    $allowed = array( 'ASC', 'DESC' );
    $value = strtoupper( sanitize_key( $value ) );

    return in_array( $value, $allowed, true ) ? $value : 'DESC';
}
/* End Callback function for sanitize order */

/* Callback function for sanitize orderby */
function cscl_sanitize_orderby( $value ) {
    $allowed = array('id', 'title', 'date' );
    $value = sanitize_key( $value );

    return in_array( $value, $allowed, true ) ? $value : 'date';
}
/* End Callback function for sanitize orderby */

/* Callback function for sanitize view type */
function cscl_sanitize_viewtype( $value ) {
    $allowed = array( 'list_view', 'grid_view', 'both_view' );
    $value = sanitize_key( $value );

    return in_array( $value, $allowed, true ) ? $value : 'list_view';
}
/* End Callback function for sanitize view type */

/* Callback function for sanitize taxonomy */
function cscl_sanitize_taxonomy( $value ) {

    $value = sanitize_key( $value );

    if ( taxonomy_exists( $value ) ) {
        return $value;
    }

    return '';
}
/* End Callback function for sanitize taxonomy */

/* Callback function for sanitize content */
function cscl_sanitize_contenttype( $value ) {
    $allowed = array( 'content', 'excerpt');
    $value = sanitize_key( $value );

    return in_array( $value, $allowed, true ) ? $value : 'content';
}
/* End Callback function for sanitize content */

function cscl_sanitize_checkbox( $value ) {
    return ( isset( $value ) && $value ) ? 1 : 0;
}

/* Callback Featured image width height (used in inline style) */
function cscl_sanitize_css_dimension($value) {
    $value = trim($value);
    if ($value === 'auto') {
        return 'auto';
    }
    if (preg_match('/^\d+(\.\d+)?(px|%|em|rem|vh|vw)$/', $value)) {
        return $value;
    }
    return '';
}
/* End Callback Featured image height (used in inline style) */

/* Callback Comma-separated post IDs */
function cscl_sanitize_post_ids($value) {
    if (empty($value)) return '';
    $ids = explode(',', $value);
    $ids = array_map('absint', $ids);
    $ids = array_filter($ids);
    return implode(',', $ids);
}
/* End Callback Comma-separated post IDs */

/* Callback function for Create the Click Scroll Content Loader plugin settings page */
function cscl_settings_page()
{
    ?>
    <div class="wrap">
        <form method="post" action="options.php">
            <?php settings_fields("cscl_settings"); ?>
            <?php do_settings_sections("clickscroll-content-loader-posts"); ?>
            <?php submit_button(); ?>
        </form>
    </div>
    <?php
}
/* End callback function for Create the ClickScroll Content Loader plugin settings page */

/* Callback function for register settings and fields */
function cscl_register_settings()
{
    register_setting("cscl_settings", "cscl_post_type", array('sanitize_callback' => 'cscl_sanitize_text_field')); // Option: Post type
    register_setting("cscl_settings", "cscl_taxonomy", array('sanitize_callback' => 'cscl_sanitize_taxonomy')); // Option: taxonomy
    register_setting("cscl_settings", "cscl_terms", array('sanitize_callback' => 'cscl_sanitize_array')); // Option: terms
    register_setting("cscl_settings", "cscl_trigger", array('sanitize_callback' => 'cscl_sanitize_trigger')); // Option: trigger posts by click or scroll
    register_setting("cscl_settings", "cscl_view_type", array('sanitize_callback' => 'cscl_sanitize_viewtype')); // Option: view type
    register_setting("cscl_settings", "cscl_show_content", array('sanitize_callback' => 'cscl_sanitize_contenttype')); // Option: show Content or excerpt length
    register_setting("cscl_settings", "cscl_columns", array('sanitize_callback' => 'cscl_sanitize_columns')); // Option: columns
    register_setting("cscl_settings", "cscl_author_post", array('sanitize_callback' => 'absint')); // Option: author post
    register_setting("cscl_settings", "cscl_order", array('sanitize_callback' => 'cscl_sanitize_order')); // Option: order
    register_setting("cscl_settings", "cscl_orderby", array('sanitize_callback' => 'cscl_sanitize_orderby')); // Option: orderby
    register_setting("cscl_settings", "cscl_exclude_post", array('sanitize_callback' => 'cscl_sanitize_post_ids')); // Option: Exclude post
    register_setting("cscl_settings", "cscl_include_post", array('sanitize_callback' => 'cscl_sanitize_post_ids')); // Option: Include post
    register_setting("cscl_settings", "cscl_show_after", array('sanitize_callback' => 'absint')); // Option: show load more after
    register_setting("cscl_settings","cscl_featured_image_width", array('sanitize_callback' => 'cscl_sanitize_css_dimension')); // Option: image width
    register_setting("cscl_settings","cscl_featured_image_height", array('sanitize_callback' => 'cscl_sanitize_css_dimension')); // Option: image height
    register_setting("cscl_settings", "cscl_hide_title", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: hide title
    register_setting("cscl_settings", "cscl_title_length", array('sanitize_callback' => 'absint')); // Option: title length
    register_setting("cscl_settings", "cscl_hide_content", array('sanitize_callback' => 'cscl_sanitize_checkbox'));
    register_setting("cscl_settings", "cscl_content_length", array('sanitize_callback' => 'absint')); // Option: Count Content or excerpt length
    register_setting("cscl_settings", "cscl_hide_image", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: Hide Image
    register_setting("cscl_settings", "cscl_hide_category", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: Hide Category
    register_setting("cscl_settings", "cscl_hide_author", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: Hide Author
    register_setting("cscl_settings", "cscl_hide_date", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: Hide Date
    register_setting("cscl_settings", "cscl_applied_link_on_whole_box", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: Apply link on all elements
    register_setting("cscl_settings", "cscl_read_more_text", array('sanitize_callback' => 'cscl_sanitize_text_field')); // Option: Read More text
    register_setting("cscl_settings", "cscl_btn_text", array('sanitize_callback' => 'cscl_sanitize_text_field')); // Option: Load More text
    register_setting("cscl_settings", "cscl_not_found_text", array('sanitize_callback' => 'cscl_sanitize_text_field')); // Option: Not Found text
    register_setting("cscl_settings", "cscl_author_image", array('sanitize_callback' => 'cscl_sanitize_url')); // Option: author image
    register_setting("cscl_settings", "cscl_date_image", array('sanitize_callback' => 'cscl_sanitize_url')); // Option: date image
    register_setting("cscl_settings", "cscl_loader_image", array('sanitize_callback' => 'cscl_sanitize_url')); // Option: loader image
    register_setting("cscl_settings", "cscl_show_search", array('sanitize_callback' => 'cscl_sanitize_checkbox')); // Option: show search

    add_settings_section(
        "cscl_section",
        esc_html__(
            "ClickScroll Content Loader Options",
            "clickscroll-content-loader"
        ),
        "cscl_section_callback",
        "clickscroll-content-loader-posts"
    ); // Setting section
    add_settings_field(
        "cscl_post_type",
        esc_html__("Select Post Type", "clickscroll-content-loader"),
        "cscl_post_type_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Post Type field
    add_settings_field(
        "cscl_taxonomy",
        esc_html__("Select Taxonomy", "clickscroll-content-loader"),
        "cscl_taxonomy_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Taxonomy field
    add_settings_field(
        "cscl_terms",
        esc_html__("Select Terms", "clickscroll-content-loader"),
        "cscl_terms_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Taxonomy field
    add_settings_field(
        "cscl_author_post",
        esc_html__("Show Post By Author", "clickscroll-content-loader"),
        "cscl_author_post_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Column field
    add_settings_field(
        "cscl_show_content",
        esc_html__("Show Content Type", "clickscroll-content-loader"),
        "cscl_show_content_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Content type field
    add_settings_field(
        "cscl_trigger",
        esc_html__("Load More Posts By", "clickscroll-content-loader"),
        "cscl_trigger_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Load more posts By field
    add_settings_field(
        "cscl_view_type",
        esc_html__("View Type", "clickscroll-content-loader"),
        "cscl_view_type_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // View type field
    add_settings_field(
        "cscl_columns",
        esc_html__("Column", "clickscroll-content-loader"),
        "cscl_columns_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Column field
    add_settings_field(
        "cscl_order",
        esc_html__("Order", "clickscroll-content-loader"),
        "cscl_order_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Order field
    add_settings_field(
        "cscl_orderby",
        esc_html__("Order By", "clickscroll-content-loader"),
        "cscl_orderby_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Order By field
    add_settings_field(
        "cscl_exclude_post",
        esc_html__("Exclude Posts", "clickscroll-content-loader"),
        "cscl_exclude_post_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Order By field
    add_settings_field(
        "cscl_include_post",
        esc_html__("Filter by Post IDs", "clickscroll-content-loader"),
        "cscl_include_post_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Order By field
    add_settings_field(
        "cscl_show_after",
        esc_html__(
            "Posts Per Page",
            "clickscroll-content-loader"
        ),
        "cscl_show_after_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Show load more after field
    add_settings_field(
        "cscl_featured_image_width",
        esc_html__(
            "Featured Image Width",
            "clickscroll-content-loader"
        ),
        "cscl_featured_image_width_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Featured image width field
    add_settings_field(
        "cscl_featured_image_height",
        esc_html__(
            "Featured Image Height",
            "clickscroll-content-loader"
        ),
        "cscl_featured_image_height_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Featured image height field
    add_settings_field(
        "cscl_hide_title",
        esc_html__("Hide Post/Page Title", "clickscroll-content-loader"),
        "cscl_hide_title_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide title field
    add_settings_field(
        "cscl_title_length",
        esc_html__("Post/Page Title Length", "clickscroll-content-loader"),
        "cscl_title_length_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Title length field
    add_settings_field(
        "cscl_hide_content",
        esc_html__(
            "Hide Content or Excerpt",
            "clickscroll-content-loader"
        ),
        "cscl_hide_content_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide content or excerpt field
    add_settings_field(
        "cscl_content_length",
        esc_html__("Content Length", "clickscroll-content-loader"),
        "cscl_content_length_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Content length field
    add_settings_field(
        "cscl_show_search",
        esc_html__("Show Search", "clickscroll-content-loader"),
        "cscl_show_search_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Show Search field
    add_settings_field(
        "cscl_hide_image",
        esc_html__("Hide Featured Image", "clickscroll-content-loader"),
        "cscl_hide_image_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide image field
    add_settings_field(
        "cscl_hide_category",
        esc_html__("Hide Category", "clickscroll-content-loader"),
        "cscl_hide_category_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide category field
    add_settings_field(
        "cscl_hide_author",
        esc_html__("Hide Author", "clickscroll-content-loader"),
        "cscl_hide_author_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide author field
    add_settings_field(
        "cscl_hide_date",
        esc_html__("Hide Date", "clickscroll-content-loader"),
        "cscl_hide_date_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Hide date field
    add_settings_field(
        "cscl_applied_link_on_whole_box",
        esc_html__(
            "Apply Link on Whole Box",
            "clickscroll-content-loader"
        ),
        "cscl_applied_link_on_whole_box_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Apply link on all elements field
    add_settings_field(
        "cscl_read_more_text",
        esc_html__("Read More Button Text", "clickscroll-content-loader"),
        "cscl_read_more_text_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Read more text field
    add_settings_field(
        "cscl_btn_text",
        esc_html__("Load More Button Text", "clickscroll-content-loader"),
        "cscl_btn_text_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Load more text field
    add_settings_field(
        "cscl_not_found_text",
        esc_html__("Post Not Found Text", "clickscroll-content-loader"),
        "cscl_not_found_text_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Load more text field
    add_settings_field(
        "cscl_author_image",
        esc_html__(
            "Change Author Icon Image",
            "clickscroll-content-loader"
        ),
        "cscl_author_image_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Author image field
    add_settings_field(
        "cscl_date_image",
        esc_html__(
            "Change Date Icon Image",
            "clickscroll-content-loader"
        ),
        "cscl_date_image_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Date image field
    add_settings_field(
        "cscl_loader_image",
        esc_html__("Change Loader Image", "clickscroll-content-loader"),
        "cscl_loader_image_callback",
        "clickscroll-content-loader-posts",
        "cscl_section"
    ); // Loader image field
}
add_action("admin_init", "cscl_register_settings");
/* End callback function for register settings and fields */

/* Callback function for setting section */
function cscl_section_callback()
{
    ?>
    <p><?php
    printf(
        /* translators: %s: The shortcode [clickscroll-content-loader]. */
        esc_html__('Use the %s shortcode to display posts dynamically.', 'clickscroll-content-loader'),
        '[clickscroll-content-loader]'
    );
    ?></p>
    <p><?php echo esc_html(
        'Configure the settings for the "ClickScroll Content Loader" functionality below:',
        "clickscroll-content-loader"
    ); ?></p>
<?php
}
/* End callback function for setting section */

/* Callback function for select post type */
function cscl_post_type_callback()
{
    $selected_post_type = get_option("cscl_post_type");
    $args1 = [
        "public" => true,
        //'_builtin' => true
    ];
    $output = "names";
    $operator = "and";
    $post_types = get_post_types($args1, $output, $operator);
    ?>
    <select name="cscl_post_type" class="lmp-select" id="post_type_dropdown">
        <?php foreach ($post_types as $post_type) {
            if ($post_type !== "attachment") {
                echo '<option value="' .
                    esc_attr($post_type, "clickscroll-content-loader") .
                    '" ' .
                    selected($selected_post_type, $post_type, false) .
                    ">" .
                    esc_html($post_type, "clickscroll-content-loader") .
                    "</option>";
            }
        } ?>
    </select>

    <?php
}
/* Callback function for select post type */

/* Callback function for select taxonomy */
function cscl_taxonomy_callback()
{
    $selected_post_type = get_option("cscl_post_type");
    $selected_taxonomy = get_option("cscl_taxonomy");
    $taxonomies = get_object_taxonomies($selected_post_type, "objects");
    ?>
    <select name="cscl_taxonomy" class="lmp-select" id="taxonomy_dropdown">
        <option value=""><?php echo esc_html__(
            "Select Taxonomy",
            "clickscroll-content-loader"
        ); ?></option>
        <?php foreach ($taxonomies as $taxonomy) {
            echo '<option value="' .
                esc_attr($taxonomy->name, "clickscroll-content-loader") .
                '" ' .
                selected($selected_taxonomy, $taxonomy->name, false) .
                ">" .
                esc_html($taxonomy->label, "clickscroll-content-loader") .
                "</option>";
        } ?>
    </select>
    <?php
}
/* End callback function for select taxonomy */

/* Callback function for select terms */
function cscl_terms_callback()
{
    $selected_terms = get_option("cscl_terms");
    $selected_taxonomy = get_option("cscl_taxonomy");
    $terms = !empty($selected_taxonomy)
        ? get_terms(["taxonomy" => $selected_taxonomy, "hide_empty" => false])
        : [];
    ?>
    <select name="cscl_terms[]" id="terms_dropdown" data-live-search="true" class="selectpicker lmp-select" multiple aria-label="size 3 select example">
    <?php foreach ($terms as $term) {
        echo '<option value="' .
            esc_attr($term->term_id, "clickscroll-content-loader") .
            '" ' .
            (is_array($selected_terms) &&
            in_array($term->term_id, $selected_terms)
                ? "selected"
                : "") .
            ">" .
            esc_html($term->name, "clickscroll-content-loader") .
            "</option>";
    } ?>
  </select>
    <?php
}
/* End callback function for select terms */

/* Callback function for select author post */
function cscl_author_post_callback()
{
    $author_post = get_option("cscl_author_post");
    $users = get_users();
    ?>
    <select name="cscl_author_post" class="lmp-select" id="author_dropdown">
        <option value=""><?php echo esc_html(
            "Select a user",
            "load_more"
        ); ?></option>
        <?php foreach ($users as $user): ?>
            <option value="<?php echo esc_attr($user->ID, "clickscroll-content-loader"); ?>" <?php selected(
    $author_post,
    $user->ID
); ?>>
                <?php echo esc_html($user->display_name, "clickscroll-content-loader"); ?>
            </option>
        <?php endforeach; ?>
    </select>
    <?php
}
/* End callback function for select author of post */

/* Callback function for select content or excerpt */
function cscl_show_content_callback()
{
    $show_content = get_option("cscl_show_content");
    if (!$show_content) {
        // If the option doesn't exist, set a default value
        $show_content = "content"; // Change this to your default value
        update_option("cscl_show_content", $show_content);
    }
    ?>
  <select name="cscl_show_content" class="lmp-select">
      <option value="content" <?php selected(
          $show_content,
          "content"
      ); ?>><?php echo esc_html(
    "Content",
    "clickscroll-content-loader"
); ?></option>
      <option value="excerpt" <?php selected(
          $show_content,
          "excerpt"
      ); ?>><?php echo esc_html(
    "Excerpt",
    "clickscroll-content-loader"
); ?></option>
  </select>
  <?php
}
/* End callback function for select content or excerpt */

/* Callback function for select ClickScroll Content by click or scroll */
function cscl_trigger_callback()
{
    $selected_trigger = get_option("cscl_trigger");
    if (!$selected_trigger) {
        // If the option doesn't exist, set a default value
        $selected_trigger = "click"; // Change this to your default value
        update_option("cscl_trigger", $selected_trigger);
    }
    ?>
    <select name="cscl_trigger" class="lmp-select">
        <option value="click" <?php selected(
            $selected_trigger,
            "click"
        ); ?>><?php echo esc_html(
    "By Click",
    "clickscroll-content-loader"
); ?></option>
        <option value="scroll" <?php selected(
            $selected_trigger,
            "scroll"
        ); ?>><?php echo esc_html(
    "By Scroll",
    "clickscroll-content-loader"
); ?></option>
    </select>
    <?php
}
/* End callback function for select ClickScroll Content by click or scroll */

/* Callback function for select view type */
function cscl_view_type_callback()
{
    $view_type = get_option("cscl_view_type");
    if (!$view_type) {
        // If the option doesn't exist, set a default value
        $view_type = "list_view"; // Change this to your default value
        update_option("cscl_view_type", $view_type);
    }
    ?>
    <select name="cscl_view_type" id="view_type_field" class="lmp-select">
        <option value="list_view" <?php selected(
            $view_type,
            "list_view"
        ); ?>><?php echo esc_html(
    "List View",
    "clickscroll-content-loader"
); ?></option>
        <option value="grid_view" <?php selected(
            $view_type,
            "grid_view"
        ); ?>><?php echo esc_html(
    "Grid View",
    "clickscroll-content-loader"
); ?></option>
        <option value="both_view" <?php selected(
            $view_type,
            "both_view"
        ); ?>><?php echo esc_html(
    "Both View",
    "clickscroll-content-loader"
); ?></option>
    </select>
    <?php
}
/* End callback function for select view type */

/* Callback function for select columns */
function cscl_columns_callback()
{
    $selected_columns = get_option("cscl_columns"); ?>
    <select name="cscl_columns" id="cscl_columns_field" class="lmp-select">
        <option value="1" <?php selected(
            $selected_columns,
            "1"
        ); ?>><?php echo esc_html(
    "1 Column",
    "clickscroll-content-loader"
); ?></option>
        <option value="2" <?php selected(
            $selected_columns,
            "2"
        ); ?>><?php echo esc_html(
    "2 Columns",
    "clickscroll-content-loader"
); ?></option>
        <option value="3" <?php selected(
            $selected_columns,
            "3"
        ); ?>><?php echo esc_html(
    "3 Columns",
    "clickscroll-content-loader"
); ?></option>
        <option value="4" <?php selected(
            $selected_columns,
            "4"
        ); ?>><?php echo esc_html(
    "4 Columns",
    "clickscroll-content-loader"
); ?></option>
    </select>

    <?php
}
/* End callback function for select columns */

/* Callback function for select order */
function cscl_order_callback()
{
    $selected_order = get_option("cscl_order"); ?>
    <select name="cscl_order" class="lmp-select">
        <option value="DESC" <?php selected(
            $selected_order,
            "DESC"
        ); ?>><?php echo esc_html(
    "DESC",
    "clickscroll-content-loader"
); ?></option>
        <option value="ASC" <?php selected(
            $selected_order,
            "ASC"
        ); ?>><?php echo esc_html(
    "ASC",
    "clickscroll-content-loader"
); ?></option>
    </select>
    <?php
}
/* End callback function for select order */

/* Callback function for orderby */
function cscl_orderby_callback()
{
    $selected_orderby = get_option("cscl_orderby"); ?>
    <select name="cscl_orderby" class="lmp-select">
        <option value="id" <?php selected(
            $selected_orderby,
            "id"
        ); ?>><?php echo esc_html(
    "ID",
    "clickscroll-content-loader"
); ?></option>
        <option value="title" <?php selected(
            $selected_orderby,
            "title"
        ); ?>><?php echo esc_html(
    "Title",
    "clickscroll-content-loader"
); ?></option>
        <option value="date" <?php selected(
            $selected_orderby,
            "date"
        ); ?>><?php echo esc_html(
    "Date",
    "clickscroll-content-loader"
); ?></option>
    </select>
    <?php
}
/* End callback function for select orderby */

/* Callback function for exclude post */
function cscl_exclude_post_callback()
{
    $excludepost = get_option("cscl_exclude_post");
    // Check if the option exists
    if (!$excludepost) {
        // If the option doesn't exist, set a default value
        $excludepost = ""; // Change this to your default value
        update_option("cscl_exclude_post", $excludepost);
    }
    ?>
    <input type="text" name="cscl_exclude_post" class="lmp-input" value="<?php echo esc_attr(
        $excludepost
    ); ?>" />
    <p><?php echo esc_html(
        "Enter comma-separated post IDs to exclude them from the results.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for exclude post */

/* Callback function for include post */
function cscl_include_post_callback()
{
    $includepost = get_option("cscl_include_post");
    // Check if the option exists
    if (!$includepost) {
        // If the option doesn't exist, set a default value
        $includepost = ""; // Change this to your default value
        update_option("cscl_include_post", $includepost);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_include_post" value="<?php echo esc_attr(
        $includepost
    ); ?>" />
    <p><?php echo esc_html(
        "Enter comma-separated post IDs to display only those specific posts. When this field is used, only the listed posts will be shown, regardless of other filters.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for exclude post */

/* Callback function for show load more after */
function cscl_show_after_callback()
{
    $show_after = get_option("cscl_show_after");
    // Check if the option exists
    if (!$show_after) {
        // If the option doesn't exist, set a default value
        $show_after = 5; // Change this to your default value
        update_option("cscl_show_after", $show_after);
    }
    ?>
    <input type="number" class="lmp-input" id="show_load_more_input" name="cscl_show_after" value="<?php echo esc_attr(
$show_after, "clickscroll-content-loader" ); ?>" />
    <p><?php echo esc_html(
        'Set the number of posts to display initially and load with each "Load More" action.',
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for show load more after */

/* Callback function for change image width */
function cscl_featured_image_width_callback()
{
    $featureimagewidth = get_option("cscl_featured_image_width");
    // Check if the option exists
    if (!$featureimagewidth) {
        // If the option doesn't exist, set a default value
        $featureimagewidth = "100%"; // Change this to your default value
        update_option("cscl_featured_image_width", $featureimagewidth);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_featured_image_width" value="<?php echo esc_attr(
        $featureimagewidth, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Set featured image width in px, % or auto.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for change image width */

/* Callback function for change image height */
function cscl_featured_image_height_callback()
{
    $featureimageheight = get_option("cscl_featured_image_height");
    // Check if the option exists
    if (!$featureimageheight) {
        // If the option doesn't exist, set a default value
        $featureimageheight = "auto"; // Change this to your default value
        update_option("cscl_featured_image_height", $featureimageheight);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_featured_image_height" value="<?php echo esc_attr(
        $featureimageheight, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Set featured image height in px, % or auto.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for change image height */

/* Callback function for Show Search */
function cscl_show_search_callback()
{
    $show_search = get_option("cscl_show_search");

    if (!$show_search) {
        $show_search = "";
        update_option("cscl_show_search", $show_search);
    }
    ?>
    <input type="checkbox" name="cscl_show_search" value="1" <?php checked(
        1,
        $show_search,
        true
    ); ?> />
    <p><?php echo esc_html(
        "Enable this option to display a search field above the posts listing.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for Show Search */

/* Callback function for hide title */
function cscl_hide_title_callback()
{
    $hide_title = get_option("cscl_hide_title"); ?>
    <input type="checkbox" name="cscl_hide_title" value="1" <?php checked(
        $hide_title,
        "1"
    ); ?> />
    <?php
}
/* Callback function for hide title */

/* Callback function for hide title length */
function cscl_title_length_callback()
{
    $title_length = get_option("cscl_title_length");

    if (!$title_length) {
        // If the option doesn't exist, set a default value
        $title_length = 10; // Change this to your default value
        update_option("cscl_title_length", $title_length);
    }
    ?>
    <input type="number" class="lmp-input" id="title_length_input" name="cscl_title_length" value="<?php echo esc_attr(
        $title_length, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Set the maximum number of words to display in the post/page title.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for hide title length */

/* Callback function for hide content */
function cscl_hide_content_callback()
{
    $hide_content = get_option("cscl_hide_content"); ?>
    <input type="checkbox" name="cscl_hide_content" value="1" <?php checked(
        $hide_content,
        "1"
    ); ?> />
    <?php
}
/* End callback function for hide content */

/* Callback function for content or excerpt */
function cscl_content_length_callback()
{
    $content_length = get_option("cscl_content_length");
    if (!$content_length) {
        // If the option doesn't exist, set a default value
        $content_length = 25; // Change this to your default value
        update_option("cscl_content_length", $content_length);
    }
    ?>
    <input type="number" class="lmp-input" id="content_length_input" name="cscl_content_length" value="<?php echo esc_attr(
        $content_length, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Set the maximum number of words to display in the post/page content.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for content or excerpt */

/* Callback function for hide image */
function cscl_hide_image_callback()
{
    $hide_image = get_option("cscl_hide_image"); ?>
    <input type="checkbox" name="cscl_hide_image" value="1" <?php checked(
        $hide_image,
        "1"
    ); ?> />
    <?php
}
/* End callback function for hide image */

/* Callback function for hide category */
function cscl_hide_category_callback()
{
    $hide_category = get_option("cscl_hide_category"); ?>
    <input type="checkbox" name="cscl_hide_category" value="1" <?php checked(
        $hide_category,
        "1"
    ); ?> />
    <?php
}
/* End callback function for hide category */

/* Callback function for hide author */
function cscl_hide_author_callback()
{
    $hide_author = get_option("cscl_hide_author"); ?>
    <input type="checkbox" name="cscl_hide_author" value="1" <?php checked(
        $hide_author,
        "1"
    ); ?> />
    <?php
}
/* End callback function for hide author */

/* Callback function for hide date */
function cscl_hide_date_callback()
{
    $hide_date = get_option("cscl_hide_date"); ?>
    <input type="checkbox" name="cscl_hide_date" value="1" <?php checked(
        $hide_date,
        "1"
    ); ?> />
    <?php
}
/* End callback function for hide date */

/* Callback function for apply link on all elements */
function cscl_applied_link_on_whole_box_callback()
{
    $hide_image = get_option("cscl_applied_link_on_whole_box"); ?>
    <input type="checkbox" name="cscl_applied_link_on_whole_box" value="1" <?php checked(
        $hide_image,
        "1"
    ); ?> />
    <p><?php echo esc_html(
        "This will make the entire box clickable, including the title, image, content, and button — but excluding the category and author links.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End function for apply link on all elements */

/* Callback function for change read more button text */
function cscl_read_more_text_callback() {
    // Get the current option value
    $read_more_text = get_option("cscl_read_more_text");

    // Set default text if the option is empty
    if (empty($read_more_text)) {
        $read_more_text = "Read More";
    }
    ?>
    <input type="text" class="lmp-input" id="read_more_input" name="cscl_read_more_text" 
           value="<?php echo esc_attr($read_more_text, "clickscroll-content-loader"); ?>" />
    <?php
}
/* End callback function for change read more button text */

/* Callback function for change load more button text */
function cscl_btn_text_callback()
{
    $load_more_text = get_option("cscl_btn_text");

    if (!$load_more_text) {
        $load_more_text = "Load More";
        update_option("cscl_btn_text", $load_more_text);
    }
    ?>
    <input type="text" class="lmp-input" id="load_more_input" name="cscl_btn_text" value="<?php echo esc_attr(
        $load_more_text, "clickscroll-content-loader"
    ); ?>" />
    <?php
}
/* End callback function for change load more button text */

/* Callback function for change not found text */
function cscl_not_found_text_callback()
{
    $not_found_text = get_option("cscl_not_found_text");

    if (!$not_found_text) {
        $not_found_text = "No Posts Found.";
        update_option("cscl_not_found_text", $not_found_text);
    }
    ?>
    <input type="text" class="lmp-input" id="load_more_input" name="cscl_not_found_text" value="<?php echo esc_attr(
        $not_found_text, "clickscroll-content-loader"
    ); ?>" />
    <?php
}
/* End callback function for change not found text */

/* Callback function for change author image */
function cscl_author_image_callback()
{
    $author_image = get_option("cscl_author_image");

    if (!$author_image) {
        $author_image = "";
        update_option("cscl_author_image", $author_image);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_author_image" value="<?php echo esc_attr(
        $author_image, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Enter the image or file URL to change the author icon. If left empty, the default image will be shown.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for change author image */

/* Callback function for change date image */
function cscl_date_image_callback()
{
    $date_image = get_option("cscl_date_image");

    if (!$date_image) {
        $date_image = "";
        update_option("cscl_date_image", $date_image);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_date_image" value="<?php echo esc_attr(
        $date_image, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Enter the image or file URL to change the date icon. If left empty, the default image will be shown.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for change date image */

/* Callback function for change loader image */
function cscl_loader_image_callback()
{
    $loader_image = get_option("cscl_loader_image");

    if (!$loader_image) {
        $loader_image = "";
        update_option("cscl_loader_image", $loader_image);
    }
    ?>
    <input type="text" class="lmp-input" name="cscl_loader_image" value="<?php echo esc_attr(
        $loader_image, "clickscroll-content-loader"
    ); ?>" />
    <p><?php echo esc_html(
        "Enter the image or file URL to change the loader image. If left empty, the default image will be shown.",
        "clickscroll-content-loader"
    ); ?></p>
    <?php
}
/* End callback function for change loader image */
