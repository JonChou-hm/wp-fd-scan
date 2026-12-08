<?php

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://wordpress.org/plugins/genealogical-tree
 * @since      1.0.0
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/public
 */
namespace Zqe;

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Genealogical_Tree
 * @subpackage Genealogical_Tree/public
 * @author     ak devs <akdevs.fr@gmail.com>
 */
class Genealogical_Tree_Public {
    use \Zqe\Traits\Genealogical_Tree_Style_1;
    use \Zqe\Traits\Genealogical_Tree_Style_2;
    use \Zqe\Traits\Genealogical_Tree_Style_3;
    use \Zqe\Traits\Genealogical_Tree_Style_4;
    use \Zqe\Traits\Genealogical_Tree_Style_5;
    use \Zqe\Traits\Genealogical_Tree_Single_Member_Info;
    use \Zqe\Traits\Genealogical_Tree_Ind_Style;
    use \Zqe\Traits\Genealogical_Tree_Ind_Style_Unknown;
    use \Zqe\Traits\Genealogical_Tree_Style_Alter;
    /**
     * The ID of this plugin.
     *
     * @since    1.0.0
     * @access   private
     * @var      Genealogical_Tree  $plugin  plugin.
     */
    private $plugin;

    /**
     * Initialize the class and set its properties.
     *
     * @since    1.0.0
     * @param      string $plugin     The name of the plugin.
     */
    public function __construct( $plugin ) {
        $this->plugin = $plugin;
    }

    /**
     * Register the stylesheet for the public-facing side of the site.
     *
     * Assets are only registered here; they are enqueued on demand by the shortcodes, the content filter
     * and on singular gt-tree/gt-member pages (see enqueue_front_assets()).
     *
     * @since    1.0.0
     */
    public function enqueue_styles() {
        $this->register_front_assets();
    }

    /**
     * Register the JavaScript for the public-facing side of the site and enqueue everything on the pages
     * that are known to render a tree or a member before the content runs (so the CSS lands in the head).
     *
     * @since    1.0.0
     */
    public function enqueue_scripts() {
        $this->register_front_assets();
        if ( $this->is_front_asset_page() ) {
            $this->enqueue_front_assets();
        }
    }

    /**
     * Register (never enqueue) the public CSS/JS. Idempotent, so it can be called from the shortcodes too.
     *
     * @since    2.2.9
     */
    public function register_front_assets() {
        $name = $this->plugin->get_name();
        $version = $this->plugin->get_version();
        if ( !wp_style_is( $name, 'registered' ) ) {
            wp_register_style(
                $name,
                plugin_dir_url( __FILE__ ) . 'css/genealogical-tree-public.min.css',
                array(),
                $version,
                'all'
            );
            wp_style_add_data( $name, 'rtl', 'replace' );
        }
        if ( wp_script_is( $name, 'registered' ) ) {
            return;
        }
        wp_register_script(
            $name . '-panzoom',
            plugin_dir_url( __FILE__ ) . 'js/panzoom.min.js',
            array('jquery'),
            $version,
            true
        );
        // Loaded only together with the tree script (bundling it locally is tracked separately).
        wp_register_script(
            $name . '-html2canvas',
            'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js',
            array(),
            $version,
            true
        );
        wp_register_script(
            $name,
            plugin_dir_url( __FILE__ ) . 'js/genealogical-tree-public.min.js',
            array('jquery', $name . '-panzoom', $name . '-html2canvas'),
            $version,
            true
        );
        $gt_plan = 'free';
        $gt_obj = array(
            'gt_dir_url'  => GENEALOGICAL_TREE_DIR_URL,
            'gt_site_url' => site_url(),
            'gt_rest_url' => rest_url(),
            'gt_ajax_url' => admin_url( 'admin-ajax.php' ),
            'gt_plan'     => $gt_plan,
            'GEN'         => __( 'GEN:', 'genealogical-tree' ),
            'loadError'   => __( 'This part of the tree could not be loaded.', 'genealogical-tree' ),
            'unknown'     => __( 'Unknown', 'genealogical-tree' ),
        );
        if ( defined( 'GENEALOGICAL_DEV' ) ) {
            $gt_obj['dev'] = true;
        }
        wp_localize_script( $name, 'gt_obj', $gt_obj );
        wp_set_script_translations( $name, 'genealogical-tree', plugin_dir_path( __FILE__ ) . '../languages/' );
    }

    /**
     * Enqueue the public CSS/JS. Called from every code path that actually renders a tree or a member, so
     * pages without genealogy content stay free of the assets.
     *
     * @since    2.2.9
     */
    public function enqueue_front_assets() {
        $this->register_front_assets();
        wp_enqueue_style( $this->plugin->get_name() );
        wp_enqueue_script( $this->plugin->get_name() );
    }

    /**
     * Whether the current request is known, before the content renders, to need the public assets.
     *
     * @return bool
     *
     * @since    2.2.9
     */
    private function is_front_asset_page() {
        if ( is_singular( array('gt-tree', 'gt-member') ) ) {
            return true;
        }
        if ( !is_singular() ) {
            return false;
        }
        $post = get_post();
        if ( !$post instanceof \WP_Post ) {
            return false;
        }
        foreach ( array(
            'tree',
            'gt-tree',
            'gt-tree-list',
            'gt-member',
            'gt-members'
        ) as $tag ) {
            if ( has_shortcode( $post->post_content, $tag ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Displays a gallery of images for a member.
     *
     * Retrieves image IDs from the 'some_custom_gallery' post meta field,
     * fetches the corresponding attachments, and displays them in a gallery.
     *
     * @param int $post_id The ID of the post (member) for which to display the gallery.
     * @since 2.1.1
     */
    public function gt_member_gallery_images( $post_id ) {
        $post_id = absint( $post_id );
        if ( !$post_id || !gt_is_visible_member( $post_id ) ) {
            return;
        }
        // Retrieve the comma-separated list of image IDs.
        $image_ids_string = get_post_meta( $post_id, 'some_custom_gallery', true );
        // Check if the meta field is set and not empty.
        if ( !$image_ids_string || !is_scalar( $image_ids_string ) ) {
            return;
            // Nothing to display.
        }
        // Convert the string of IDs to an array of positive integers.
        $image_ids = array_filter( array_map( 'absint', explode( ',', (string) $image_ids_string ) ) );
        if ( empty( $image_ids ) ) {
            return;
        }
        // Query for the image attachments.
        $images = get_posts( array(
            'post_type'      => 'attachment',
            'post__in'       => $image_ids,
            'orderby'        => 'post__in',
            'order'          => 'ASC',
            'posts_per_page' => -1,
            'post_mime_type' => 'image',
        ) );
        // If images were found, display the gallery.
        if ( $images ) {
            ?>
			<div class="gt-member-gallery-images">  <?php 
            foreach ( $images as $image ) {
                ?>
					<?php 
                // Only real image attachments, whatever the stored ID list says.
                if ( !$image instanceof \WP_Post || 'attachment' !== get_post_type( $image ) || !wp_attachment_is_image( $image ) ) {
                    continue;
                }
                ?>
					<figure data-id="<?php 
                echo absint( $image->ID );
                ?>">
						<?php 
                $image_src = wp_get_attachment_image_src( $image->ID, array(80, 80) );
                if ( $image_src ) {
                    // Check if image source is available.
                    ?>
							<img src="<?php 
                    echo esc_url( $image_src[0] );
                    ?>" alt="<?php 
                    echo esc_attr( get_the_title( $image->ID ) );
                    ?>">  <?php 
                }
                ?>
						<figcaption>
							<?php 
                $caption = wp_get_attachment_caption( $image->ID );
                echo esc_html( ( $caption ? $caption : get_the_title( $image->ID ) ) );
                // Escape caption
                ?>
						</figcaption>
					</figure>
				<?php 
            }
            ?>
			</div>
			<?php 
        }
    }

    /**
     * Function for `get_tree_link`
     *
     * @param  mixed $post_id post_id.
     *
     * @return mixed
     *
     * @since    1.0.0
     */
    public function get_tree_link( $post_id ) {
        $post_id = absint( $post_id );
        $gt_family_group = ( $post_id ? get_the_terms( $post_id, 'gt-family-group' ) : false );
        if ( $gt_family_group && !is_wp_error( $gt_family_group ) ) {
            foreach ( $gt_family_group as $key => $term ) {
                $tree_page = absint( get_term_meta( $term->term_id, 'tree_page', true ) );
                if ( $tree_page && gt_is_visible_post( $tree_page, 'gt-tree' ) ) {
                    ?>
					<a class="tree_link" title="<?php 
                    echo esc_attr( sprintf( 
                        /* translators: %s: family group name */
                        __( 'Family Tree – %s', 'genealogical-tree' ),
                        $term->name
                     ) );
                    ?>" href="<?php 
                    echo esc_url( add_query_arg( 'root', $post_id, get_the_permalink( $tree_page ) ) );
                    ?>">
						<img style="display:inline-block; width: 20px;" src="<?php 
                    echo esc_url( GENEALOGICAL_TREE_DIR_URL . 'public/img/family-tree.svg' );
                    ?>" alt="">
					</a>
					<?php 
                }
            }
        }
    }

    /**
     * It returns an array of all the members in a family group, and whether they are alone, single, or
     * dual
     *
     * @param  mixed $family_group The ID of the family group you want to get the root members for.
     *
     * @return array An array of arrays.
     *
     * @since    1.0.0
     */
    public function get_root_by_family_group( $family_group ) {
        $family_group = absint( $family_group );
        if ( !$family_group || !get_term_by( 'id', $family_group, 'gt-family-group' ) ) {
            return array(
                'alone'  => array(),
                'single' => array(),
                'dual'   => array(),
            );
        }
        $query = new \WP_Query(array(
            'post_type'      => 'gt-member',
            'posts_per_page' => -1,
            'tax_query'      => array(array(
                'taxonomy' => 'gt-family-group',
                'field'    => 'term_id',
                'terms'    => $family_group,
            )),
        ));
        $alone_array = array();
        $final_array = array();
        $getdual_new = array();
        if ( $query->posts ) {
            foreach ( $query->posts as $keym => $member ) {
                if ( !gt_is_visible_member( $member ) ) {
                    continue;
                }
                $famc = ( get_post_meta( $member->ID, 'famc' ) ? get_post_meta( $member->ID, 'famc' ) : array() );
                $fams = ( get_post_meta( $member->ID, 'fams' ) ? get_post_meta( $member->ID, 'fams' ) : array() );
                /* Removing all the elements from the array that are not arrays (legacy rows). */
                foreach ( $fams as $key => $value ) {
                    if ( !is_array( $value ) || empty( $value['fams'] ) || is_array( $value['fams'] ) ) {
                        unset($fams[$key]);
                    }
                }
                /* Checking if the member has a spouse and if the spouse has a family. */
                if ( !empty( $fams ) && empty( $famc ) ) {
                    foreach ( $fams as $fam ) {
                        $husb = (int) get_post_meta( $fam['fams'], 'husb', true );
                        $wife = (int) get_post_meta( $fam['fams'], 'wife', true );
                        if ( $wife && $husb ) {
                            $spouse = ( $wife === (int) $member->ID ? $husb : $wife );
                            $famc = ( get_post_meta( $spouse, 'famc' ) ? get_post_meta( $spouse, 'famc' ) : array() );
                            if ( empty( $famc ) ) {
                                // Separator keeps 1+23 and 12+3 apart.
                                $getdual_new[$husb . '-' . $wife][0] = $husb;
                                $getdual_new[$husb . '-' . $wife][1] = $wife;
                            }
                        } else {
                            if ( $husb ) {
                                $final_array[$husb]['husb'] = $husb;
                            }
                            if ( $wife ) {
                                $final_array[$wife]['wife'] = $wife;
                            }
                        }
                    }
                }
                /*
                Checking if the family (parent) ID is empty and if the family (spouse) ID is empty. If both are empty, it
                adds the member ID to the .
                */
                if ( empty( $famc ) && empty( $fams ) ) {
                    $alone_array[] = $member->ID;
                }
            }
        }
        $data = array(
            'alone'  => array_unique( $alone_array ),
            'single' => $final_array,
            'dual'   => $getdual_new,
        );
        return $data;
    }

    /**
     * It returns the default root of a family tree
     *
     * @param int $family the family ID.
     *
     * @return mixed The root of the tree.
     *
     * @since    1.0.0
     */
    public function get_default_root( $family ) {
        $tree_root = $this->get_root_by_family_group( $family );
        if ( $tree_root['single'] ) {
            foreach ( $tree_root['single'] as $key => $value ) {
                if ( isset( $value['husb'] ) && $value['husb'] ) {
                    return $value['husb'];
                }
                if ( isset( $value['wife'] ) && $value['wife'] ) {
                    return $value['wife'];
                }
            }
        }
        if ( $tree_root['dual'] ) {
            foreach ( $tree_root['dual'] as $key => $value ) {
                return $value[0];
            }
        }
        if ( $tree_root['alone'] ) {
            foreach ( $tree_root['alone'] as $key => $value ) {
                return $value;
            }
        }
        return null;
    }

    /**
     * It gets all the families for a given root person
     *
     * @param  mixed $root The ID of the person you want to get the families for.
     * @param  mixed $setting This is an array of settings that you can pass to the function.
     *
     * @return array An array of families.
     *
     * @since    1.0.0
     */
    public function get_families_by_root( $root, $setting = array() ) {
        $root = absint( $root );
        if ( !$root || !gt_is_visible_member( $root ) ) {
            return array();
        }
        $rows = ( get_post_meta( $root, 'fams' ) ? get_post_meta( $root, 'fams' ) : array() );
        $fams = array();
        $order_map = array();
        // Rows are either a bare family ID (legacy), array( 'fams' => ID, 'order' => n ) or a nested array( 'fams' => array( 'fams' => ID ) ).
        foreach ( (array) $rows as $value ) {
            $order = 0;
            if ( is_array( $value ) ) {
                $order = ( isset( $value['order'] ) ? (int) $value['order'] : 0 );
                $value = ( isset( $value['fams'] ) ? $value['fams'] : 0 );
                if ( is_array( $value ) ) {
                    $value = ( isset( $value['fams'] ) ? $value['fams'] : 0 );
                }
            }
            $fam_id = ( is_scalar( $value ) ? absint( $value ) : 0 );
            if ( $fam_id ) {
                $fams[] = $fam_id;
                $order_map[$fam_id] = $order;
            }
        }
        $fams = array_unique( $fams );
        if ( empty( $fams ) ) {
            return array();
        }
        $query = new \WP_Query(array(
            'post_type'      => 'gt-family',
            'posts_per_page' => -1,
            'post__in'       => $fams,
        ));
        $families = $query->posts;
        // Sort the families by the order stored on the member.
        usort( $families, function ( $a, $b ) use($order_map) {
            $order_a = ( isset( $order_map[$a->ID] ) ? $order_map[$a->ID] : 0 );
            $order_b = ( isset( $order_map[$b->ID] ) ? $order_map[$b->ID] : 0 );
            return $order_a <=> $order_b;
        } );
        foreach ( $families as $keyx => $family ) {
            if ( !gt_is_visible_post( $family, 'gt-family' ) ) {
                unset($families[$keyx]);
                continue;
            }
            $family->husb = (int) get_post_meta( $family->ID, 'husb', true );
            $family->wife = (int) get_post_meta( $family->ID, 'wife', true );
            $family->root = $root;
            $family->spouse = ( $root === $family->husb ? $family->wife : (( $family->husb ? $family->husb : false )) );
            // A spouse the visitor may not see renders as "Unknown" (the branch keeps its children).
            if ( $family->spouse && !gt_is_visible_member( $family->spouse ) ) {
                $family->spouse = false;
            }
            $chill_ids = ( get_post_meta( $family->ID, 'chil' ) ? get_post_meta( $family->ID, 'chil' ) : array() );
            $chill_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $chill_ids ), 'gt_is_visible_member' ) ) );
            sort( $chill_ids );
            if ( isset( $setting->sibling_order ) && 'oldest' === (string) $setting->sibling_order ) {
                uasort( $chill_ids, array($this->plugin->helper, 'sort_siblings') );
            }
            if ( isset( $setting->sibling_order ) && 'youngest' === (string) $setting->sibling_order ) {
                uasort( $chill_ids, array($this->plugin->helper, 'sort_siblings') );
                $chill_ids = array_reverse( $chill_ids );
            }
            $family->chil = $chill_ids;
            if ( !$family->chil && !$family->spouse ) {
                unset($families[$keyx]);
            }
        }
        return array_values( $families );
    }

    /**
     * It returns an array of all the member IDs that are in a given family
     *
     * @param  mixed $family_id The ID of the family group.
     *
     * @return array An array of post IDs.
     *
     * @since    1.0.0
     */
    public function get_all_members_of_family( $family_id ) {
        $query = new \WP_Query(array(
            'post_type'      => 'gt-member',
            'posts_per_page' => -1,
            'fields'         => 'ids',
            'tax_query'      => array(array(
                'taxonomy' => 'gt-family-group',
                'field'    => 'term_id',
                'terms'    => $family_id,
            )),
        ));
        return $query->posts;
    }

    /**
     * It removes all whitespace from a string
     *
     * @param  string $inline_css The CSS you want to clean up.
     *
     * @return string the trimmed inline_css.
     *
     * @since    1.0.0
     */
    public function clean_css( $inline_css ) {
        $inline_css = str_ireplace( array(
            "\r\n",
            "\r",
            "\n",
            "\t"
        ), '', $inline_css );
        $inline_css = preg_replace( '/\\s+/', ' ', $inline_css );
        return trim( $inline_css );
    }

    /**
     * It generates a random string of a given length
     *
     * @param int    $length The length of the random string.
     * @param string $random_string The string that will be returned.
     *
     * @return string A random string of 10 characters.
     *
     * @since    1.0.0
     */
    public function generate_random_string( $length = 10, $random_string = '' ) {
        $characters = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $characters_length = strlen( $characters );
        for ($i = 0; $i < $length; $i++) {
            $random_string .= $characters[wp_rand( 0, $characters_length - 1 )];
        }
        return $random_string;
    }

    /**
     * If the post type is gt-member or gt-tree, and the post is not password protected, then return the
     * shortcode for that post type
     *
     * @param  string $content The content of the post.
     *
     * @return string The content of the post.
     *
     * @since    1.0.0
     */
    public function the_content_filter( $content ) {
        global $post;
        if ( !$post instanceof \WP_Post ) {
            return $content;
        }
        // Profiles and trees are page content only: never in feeds, the REST API or excerpt generation.
        if ( is_feed() || is_admin() || defined( 'REST_REQUEST' ) && REST_REQUEST || doing_filter( 'get_the_excerpt' ) ) {
            return $content;
        }
        if ( post_password_required( $post ) ) {
            return $content;
        }
        if ( 'gt-member' === $post->post_type ) {
            if ( !gt_is_visible_member( $post ) ) {
                return $content;
            }
            $this->enqueue_front_assets();
            return do_shortcode( '[gt-member id=' . absint( $post->ID ) . ']' ) . $content;
        }
        if ( 'gt-tree' === $post->post_type ) {
            $this->enqueue_front_assets();
            return do_shortcode( '[tree id=' . absint( $post->ID ) . ']' ) . $content;
        }
        return $content;
    }

    /**
     * If the post type is gt-member or gt-tree, and the post is not password protected, then return the
     * shortcode for that post type
     *
     * @param  string $excerpt The content of the post.
     *
     * @return string The content of the post.
     *
     * @since    1.0.0
     */
    public function get_the_excerpt_filter( $excerpt, $post = null ) {
        $post = get_post( $post );
        if ( !$post instanceof \WP_Post ) {
            return $excerpt;
        }
        // Archives, search results, feeds and the REST API get the name only, never the profile.
        if ( 'gt-member' === $post->post_type ) {
            return ( gt_is_visible_member( $post ) ? esc_html( get_the_title( $post ) ) : '' );
        }
        if ( 'gt-tree' === $post->post_type ) {
            return '<a href="' . esc_url( get_the_permalink( $post ) ) . '">' . esc_html__( 'View Tree', 'genealogical-tree' ) . '</a>';
        }
        return $excerpt;
    }

    /**
     * Sanitize a merged settings array for display, field by field.
     *
     * Wraps the shared gt_sanitize_tree_settings(). That helper keys on the array key alone, and the nested
     * `border.style` keys share their name with the tree style, so those are restored here from the list of
     * CSS border styles the admin offers.
     *
     * @param array $setting Merged settings (tree_merge output).
     *
     * @return array
     *
     * @since    2.2.9
     */
    private function sanitize_display_settings( array $setting ) {
        $clean = gt_sanitize_tree_settings( $setting );
        if ( !is_array( $clean ) ) {
            return array();
        }
        $border_styles = array_keys( $this->plugin->helper->border_style() );
        foreach ( array(
            'container',
            'box',
            'thumb',
            'line'
        ) as $section ) {
            if ( !isset( $clean[$section]['border'] ) || !is_array( $clean[$section]['border'] ) ) {
                continue;
            }
            $style = ( isset( $setting[$section]['border']['style'] ) && is_scalar( $setting[$section]['border']['style'] ) ? strtolower( trim( (string) $setting[$section]['border']['style'] ) ) : '' );
            $clean[$section]['border']['style'] = ( in_array( $style, $border_styles, true ) ? $style : 'solid' );
        }
        return $clean;
    }

    /**
     * The tree styles this build can render. Style 6 is only valid when an add-on hooks the special-tree filter.
     *
     * @param string $style Requested style.
     *
     * @return string A known style, '1' when the request is unknown.
     *
     * @since    2.2.9
     */
    private function validate_style( $style ) {
        $known = array(
            '1',
            '1-alt',
            '2',
            '2-alt',
            '3',
            '3-alt',
            '4',
            '5'
        );
        if ( has_filter( 'gt_tree_special_tree' ) ) {
            $known[] = '6';
        }
        $style = ( is_scalar( $style ) ? (string) $style : '' );
        return ( in_array( $style, $known, true ) ? $style : '1' );
    }

    /**
     * Pick the root person for a tree: `?root=` when it names a visible member of the family group, else the
     * stored root when that person is visible, else the first root found in the group.
     *
     * @param int $family_group_id gt-family-group term ID.
     * @param int $stored_root     Root from the tree settings / shortcode.
     *
     * @return int 0 when nobody can be shown.
     *
     * @since    2.2.9
     */
    private function resolve_root( $family_group_id, $stored_root ) {
        $family_group_id = absint( $family_group_id );
        if ( isset( $_GET['root'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter, validated against the family group below.
            $requested = absint( wp_unslash( $_GET['root'] ) );
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( $requested && gt_is_visible_member( $requested ) && has_term( $family_group_id, 'gt-family-group', $requested ) ) {
                return $requested;
            }
        }
        $stored_root = absint( $stored_root );
        if ( $stored_root && gt_is_visible_member( $stored_root ) ) {
            return $stored_root;
        }
        $default_root = absint( $this->get_default_root( $family_group_id ) );
        return ( $default_root && gt_is_visible_member( $default_root ) ? $default_root : 0 );
    }

    /**
     * Display tree style.
     *
     * @param  mixed $tree tree.
     * @param  mixed $setting setting.
     *
     * @return mixed
     *
     * @since    1.0.0
     */
    public function display_tree_style( $tree, $setting ) {
        $tree = absint( $tree );
        $setting = ( is_array( $setting ) ? $setting : array() );
        $tree_id = ( isset( $setting['tree_id'] ) ? absint( $setting['tree_id'] ) : 0 );
        $class = '';
        $html = '';
        $base = $this->plugin->helper->tree_default_meta();
        $setting = $this->plugin->helper->tree_merge( $base, $setting );
        // Defence in depth: stored settings were only run through sanitize_text_field until 2.2.9.
        $setting = $this->sanitize_display_settings( $setting );
        $setting['style'] = $this->validate_style( ( isset( $setting['style'] ) ? $setting['style'] : '1' ) );
        $setting['root'] = $tree;
        $setting['tree_id'] = $tree_id;
        $setting = \json_decode( \wp_json_encode( $setting ) );
        $rand_id = $this->generate_random_string();
        // The 592 KB Google Fonts list is only needed when a web font is actually configured (premium feature).
        $fonts = '';
        $needs_fonts = false;
        foreach ( array('other_text', 'name_text') as $text_key ) {
            $family = ( isset( $setting->{$text_key}->font_family ) ? strtolower( trim( (string) $setting->{$text_key}->font_family ) ) : '' );
            if ( '' !== $family && 'inherit' !== $family ) {
                $needs_fonts = true;
            }
        }
        if ( $needs_fonts ) {
        }
        include plugin_dir_path( __FILE__ ) . 'partials/genealogical-tree-settings.php';
        if ( isset( $inline_style ) ) {
            $html .= $inline_style;
        }
        $html .= '
		<div class="gt-zoom-contorl">
			<button id="printTreeButton" class="btn btn-primary">🖨️ ' . esc_html__( 'Print Tree', 'genealogical-tree' ) . '</button>
			<button class="gt-expand-compress">
				<img class="gt-expand-icon" src="' . esc_url( GENEALOGICAL_TREE_DIR_URL . 'public/img/expand-arrows-alt.svg' ) . '" alt="">
				<img class="gt-compress-icon" src="' . esc_url( GENEALOGICAL_TREE_DIR_URL . 'public/img/compress-arrows-alt.svg' ) . '" alt="">
			</button>
			<button class="gt-desk-zoom">' . esc_html__( 'SHIFT + MOUSEWHEEL to ZOOM', 'genealogical-tree' ) . '</button>
		</div>
		<input class="current-ratio" type="hidden">
		';
        if ( isset( $setting->layout ) && $setting->layout ) {
            $class .= ' gt-tree-' . sanitize_html_class( $setting->layout ) . ' ';
        }
        if ( isset( $setting->popup ) && 'on' === (string) $setting->popup ) {
            $class .= ' gt-tree-popup ';
        }
        $ajax = isset( $setting->ajax ) && 'on' === (string) $setting->ajax;
        $ajax_html = '';
        if ( $ajax ) {
            // Double-quoted attribute: jQuery .data() still parses the JSON after the browser decodes the entities.
            $ajax_html = ' data-setting="' . esc_attr( wp_json_encode( $setting ) ) . '" data-id="' . absint( $tree ) . '" data-tree="' . absint( $tree_id ) . '"';
        }
        $html .= '<div id="famTree" class="' . esc_attr( 'gt-tree-collapse ' . $rand_id . ' gt-tree ' . $class ) . '"' . $ajax_html . '>';
        $generation = (( (int) $setting->generation_start_from ? (int) $setting->generation_start_from : 1 )) - 1;
        if ( 'on' === (string) $setting->gt_frontend && current_user_can( 'edit_posts' ) && class_exists( 'ZQE\\Genealogical_Tree_Frontend\\Providers\\ServiceProvider' ) ) {
            $setting->style = '2';
        }
        if ( !$ajax ) {
            if ( '1' === (string) $setting->style ) {
                $html .= $this->display_tree_style1( $tree, $setting, $generation );
            }
        }
        $html .= '</div>';
        if ( gt_fs()->is_not_paying() && !gt_fs()->is_trial() ) {
            /**
             * Whether the "Powered By" credit is printed under a free-plan tree. Off unless the site opted in.
             *
             * @since 2.2.9
             *
             * @param bool $show Defaults to the `genealogical_tree_credit` option being 'on'.
             */
            if ( apply_filters( 'gt_show_credit', 'on' === get_option( 'genealogical_tree_credit' ) ) ) {
                $html .= '
				<div class="gt-credit" style="padding:10px;text-align:right;position: absolute;right: 0;bottom: 0;">
					' . esc_html__( 'Powered By', 'genealogical-tree' ) . ' <a href="https://www.devs.family/genealogical-tree">Genealogical Tree</a>
				</div>';
            }
        }
        $container = $setting->container;
        $style_parts = array(
            'background-color' => $container->background->color,
            'background-image' => $container->background->image,
            'background-size'  => $container->background->size,
            'border'           => trim( $container->border->width . ' ' . $container->border->style . ' ' . $container->border->color ),
            'border-radius'    => $container->border->radius,
        );
        $style = '';
        foreach ( $style_parts as $property => $value ) {
            $value = gt_sanitize_css_value( $value );
            if ( '' !== $value ) {
                $style .= $property . ':' . $value . ';';
            }
        }
        $gtx = '';
        if ( isset( $_GET['expand'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display toggle, the value itself is never used.
            $gtx = 'gt-expand-compress-toggle';
        }
        return '
		<div id="gt-container" class="gt-container">
			<div id="gt-content" class="' . esc_attr( 'gt-content ' . $gtx ) . '" style="' . esc_attr( $style ) . '">
				' . $html . '
			</div>
		</div>';
    }

    /**
     * Get display tree for shortcode.
     *
     * @param  mixed $atts atts.
     * @param  mixed $content content.
     *
     * @return mixed
     *
     * @since    1.0.0
     */
    public function tree_shortcode( $atts, $content = null ) {
        $opt = array(
            'id' => null,
        );
        $data = shortcode_atts( $opt, $atts, 'tree' );
        $tree_id = absint( $data['id'] );
        if ( !$tree_id || 'gt-tree' !== get_post_type( $tree_id ) ) {
            return esc_html__( 'No Data. Tree ID required.', 'genealogical-tree' );
        }
        $data = get_post_meta( $tree_id, 'tree', true );
        if ( !is_array( $data ) || empty( $data['family'] ) ) {
            return esc_html__( 'No data. Family ID required', 'genealogical-tree' );
        }
        $family_group_id = absint( $data['family'] );
        if ( !$family_group_id || !get_term_by( 'id', $family_group_id, 'gt-family-group' ) ) {
            return esc_html__( 'Family group does not exist. Family group required', 'genealogical-tree' );
        }
        unset($data['family']);
        $is_default = empty( $data );
        $base = $this->plugin->helper->tree_default_meta();
        $data = $this->plugin->helper->tree_merge( $base, $data, $is_default );
        $data['family'] = $family_group_id;
        $data['tree_id'] = $tree_id;
        $root = $this->resolve_root( $family_group_id, ( isset( $data['root'] ) ? $data['root'] : 0 ) );
        if ( !$root ) {
            return esc_html__( 'No data, Root ID required', 'genealogical-tree' );
        }
        $data['root'] = $root;
        $this->enqueue_front_assets();
        return $this->display_tree_style( $root, $data );
    }

    /**
     * Get display tree for shortcode
     *
     * @param  mixed $atts atts.
     * @param  mixed $content content.
     *
     * @return mixed
     *
     * @since    1.0.0
     */
    public function gt_tree_shortcode( $atts, $content = null ) {
        $data = array(
            'image'           => 'true',
            'layout'          => 'gt-vr',
            'class'           => '',
            'family'          => null,
            'root'            => null,
            'style'           => '1',
            'ajax'            => false,
            'name'            => 'full',
            'birt'            => 'full',
            'birt_hide_alive' => false,
            'deat'            => 'full',
            'gender'          => 'full',
            'sibling_order'   => 'default',
            'generation'      => false,
            'ancestor'        => false,
        );
        $atts = shortcode_atts( $data, $atts, 'gt-tree' );
        $base = $this->plugin->helper->tree_default_meta();
        $data = $this->plugin->helper->tree_merge( $base, $atts );
        if ( isset( $atts['image'] ) && 'true' === $atts['image'] ) {
            $data['thumb']['show'] = true;
        }
        if ( isset( $atts['layout'] ) && $atts['layout'] ) {
            $data['box']['layout'] = $atts['layout'];
        }
        if ( isset( $atts['class'] ) && $atts['class'] ) {
            $data['class'] = $atts['class'];
        }
        if ( gt_fs()->is_not_paying() && !gt_fs()->is_trial() ) {
            $data['ajax'] = false;
        }
        $family_group_id = absint( $data['family'] );
        if ( !$family_group_id || !get_term_by( 'id', $family_group_id, 'gt-family-group' ) ) {
            return esc_html__( 'No data', 'genealogical-tree' );
        }
        $root = $this->resolve_root( $family_group_id, ( isset( $data['root'] ) ? $data['root'] : 0 ) );
        if ( !$root ) {
            return esc_html__( 'No data', 'genealogical-tree' );
        }
        $data['family'] = $family_group_id;
        $data['root'] = $root;
        $data['tree_id'] = 0;
        $this->enqueue_front_assets();
        return $this->display_tree_style( $root, $data );
    }

    /**
     * Shortcode to display a list of family tree roots based on a family group.
     *
     * This shortcode generates links to different tree roots for a specified family group,
     * categorized into single, dual, and alone members. Each root links to the tree page
     * with a query parameter indicating the root ID.
     *
     * @param array       $atts    Shortcode attributes.
     * @param string|null $content Shortcode content (not used).
     * 
     * @return string The HTML output for the tree list or an error message.
     */
    public function gt_tree_list_shortcode( $atts, $content = null ) {
        // Parse and merge default attributes.
        $data = shortcode_atts( array(
            'family' => null,
        ), $atts );
        // Ensure the 'family' attribute is provided.
        if ( !$data['family'] ) {
            return esc_html__( 'No data', 'genealogical-tree' );
        }
        // Sanitize and validate the family group ID.
        $family_group_id = absint( $data['family'] );
        if ( !term_exists( $family_group_id, 'gt-family-group' ) ) {
            return esc_html__( 'Invalid family group', 'genealogical-tree' );
        }
        // Retrieve the associated tree page for the family group.
        $post_id = absint( get_term_meta( $family_group_id, 'tree_page', true ) );
        if ( !$post_id ) {
            return esc_html__( 'Tree page not found', 'genealogical-tree' );
        }
        // Get the tree root data based on the family group ID.
        $tree_root = $this->get_root_by_family_group( $family_group_id );
        // Check if there are any valid roots to display.
        if ( empty( $tree_root['single'] ) && empty( $tree_root['dual'] ) && empty( $tree_root['alone'] ) ) {
            return esc_html__( 'No root', 'genealogical-tree' );
        }
        // Start output buffering to capture HTML.
        ob_start();
        ?>
		<div class="gt-tree-list-pub">
			<?php 
        // Render single-member tree roots.
        if ( !empty( $tree_root['single'] ) ) {
            $this->render_tree_links( $post_id, $tree_root['single'] );
        }
        // Render dual-member tree roots.
        if ( !empty( $tree_root['dual'] ) ) {
            $this->render_tree_links( $post_id, $tree_root['dual'], ' and ' );
        }
        // Render single (alone) members with a heading.
        if ( !empty( $tree_root['alone'] ) ) {
            ?>
				<h4><?php 
            echo esc_html__( 'Alone', 'genealogical-tree' );
            ?></h4>
				<?php 
            $this->render_tree_links( $post_id, $tree_root['alone'] );
        }
        ?>
		</div>
		<?php 
        // Capture and return the output.
        $output = ob_get_clean();
        return apply_filters( 'genealogical_tree_list_shortcode_output', $output, $atts );
    }

    /**
     * Helper function to render tree links for given members.
     *
     * @param int    $post_id   The tree page ID to link to.
     * @param array  $members   Array of member IDs or pairs of IDs.
     * @param string $separator Separator used between titles for dual members.
     * 
     * @return void
     */
    private function render_tree_links( $post_id, $members, $separator = ' and ' ) {
        foreach ( $members as $member ) {
            // Ensure the member is treated as an array.
            $ids = (array) $member;
            // Retrieve titles for all IDs in the member array.
            $titles = array_map( 'get_the_title', $ids );
            // Output each member link.
            ?>
			<div>
				<?php 
            foreach ( $ids as $index => $id ) {
                ?>
					<a href="<?php 
                echo esc_url( add_query_arg( 'root', absint( $id ), get_the_permalink( $post_id ) ) );
                ?>">
						<span style="font-size: smaller; color: gray;"><?php 
                echo esc_html( $id );
                ?>:</span> <?php 
                echo esc_html( $titles[$index] );
                ?>
					</a>
					<?php 
                if ( $index < count( $ids ) - 1 ) {
                    echo esc_html( $separator . ' ' );
                }
            }
            ?>
			</div>

			<?php 
        }
    }

    /**
     * It takes the ID of a member and returns the HTML for that member's information
     *
     * @param  mixed $atts The attributes passed to the shortcode.
     * @param  mixed $content The content of the shortcode.
     *
     * @return mixed The single_member_info function is being returned.
     *
     * @since    1.0.0
     */
    public function gt_member_shortcode( $atts, $content = null ) {
        $data = shortcode_atts( array(
            'id' => null,
        ), $atts );
        $member_id = absint( $data['id'] );
        if ( !$member_id ) {
            return esc_html__( 'Member ID required', 'genealogical-tree' );
        }
        // A gt-member the visitor may read: published, or their own/editable draft.
        if ( !gt_is_visible_member( $member_id ) ) {
            return esc_html__( 'Member Not Found', 'genealogical-tree' );
        }
        $this->enqueue_front_assets();
        return $this->single_member_info( $member_id );
    }

    /**
     * It takes the shortcode attributes, and if there's a family attribute, it gets all the members of
     * that family and displays them. If there's an ids attribute, it gets the members with those ids and
     * displays them
     *
     * @param  mixed $atts The attributes passed to the shortcode.
     * @param  mixed $content The content of the shortcode.
     *
     * @return mixed The output of the function.
     *
     * @since    1.0.0
     */
    public function gt_members_shortcode( $atts, $content = null ) {
        $data = shortcode_atts( array(
            'family' => null,
            'ids'    => null,
        ), $atts );
        $members = array();
        if ( $data['family'] ) {
            $members = $this->get_all_members_of_family( absint( $data['family'] ) );
        }
        if ( $data['ids'] ) {
            $members = explode( ',', (string) $data['ids'] );
        }
        // Only gt-member posts the visitor may read.
        $members = array_values( array_unique( array_filter( array_map( 'absint', (array) $members ), 'gt_is_visible_member' ) ) );
        ob_start();
        if ( !empty( $members ) ) {
            $this->enqueue_front_assets();
            ?>
			<div class="gt-members-public">
				<ul>
				<?php 
            foreach ( $members as $key => $member ) {
                ?>
					<li>
					<h3> # <?php 
                echo esc_html( get_the_title( $member ) );
                ?></h3>
					<?php 
                $this->single_member_info( $member );
                ?>
					</li>
				<?php 
            }
            ?>
				</ul>
			</div>
			<?php 
        }
        return ob_get_clean();
    }

    /**
     * If the nonce is valid, then register the user and display a confirmation message.
     *
     * @return void
     *
     * @since    2.1.1
     */
    public function process_registration_post() {
        $gt_registration_nonce = ( isset( $_POST['_gt_registration_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_gt_registration_nonce'] ) ) : '' );
        if ( !$gt_registration_nonce || !wp_verify_nonce( $gt_registration_nonce, '_gt_registration_nonce_action' ) ) {
            return;
        }
        if ( !get_option( 'users_can_register' ) ) {
            // Same rule as wp-login.php?action=register.
            gt_flash_set( 'gt_registration_validation', array(
                'registerdisabled' => array(__( 'User registration is currently not allowed.', 'genealogical-tree' )),
            ) );
        } else {
            $user_login = ( isset( $_POST['user_login'] ) ? sanitize_user( wp_unslash( $_POST['user_login'] ) ) : '' );
            $user_email = ( isset( $_POST['user_email'] ) ? sanitize_email( wp_unslash( $_POST['user_email'] ) ) : '' );
            $user_id = register_new_user( $user_login, $user_email );
            if ( is_wp_error( $user_id ) ) {
                gt_flash_set( 'gt_registration_validation', $user_id->errors );
            } elseif ( $user_id ) {
                gt_flash_set( 'gt_registration_confirmation', true );
            }
        }
        // Redirect back to the page the form was posted to (POST → redirect → GET); the message is read from
        // the per-visitor flash on the next request. $wp->request is not parsed yet on `init`, so the request
        // path is used and validated as a same-site redirect.
        $redirect = ( isset( $_SERVER['REQUEST_URI'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), home_url( '/' ) ) : home_url( '/' ) );
        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * It checks if the user is logged in, and if not, it displays the registration form.
     *
     * @return mixed
     *
     * @since    2.1.1
     */
    public function gt_user_registration_shortcode() {
        ob_start();
        $errors = gt_flash_get( 'gt_registration_validation' );
        $confirmation = gt_flash_get( 'gt_registration_confirmation' );
        if ( !is_array( $errors ) ) {
            $errors = array();
        }
        ?>
		<?php 
        if ( !is_user_logged_in() ) {
            ?>
			<div id="register_error">
			<?php 
            foreach ( $errors as $error ) {
                $message = ( is_array( $error ) ? current( $error ) : $error );
                if ( !is_scalar( $message ) ) {
                    continue;
                }
                ?>
				<?php 
                echo wp_kses( (string) $message, array(
                    'strong' => array(),
                ) );
                ?>
				<br>
				<?php 
            }
            ?>
			</div>
			<?php 
            if ( $confirmation ) {
                ?>
				<p id="reg_passmail">
					<?php 
                esc_html_e( 'A confirmation email has been sent to your registered email address.', 'genealogical-tree' );
                ?>
				</p>
				<?php 
            }
            ?>
			<form name="register-form" id="register-form" action="" method="post">
				<?php 
            wp_nonce_field( '_gt_registration_nonce_action', '_gt_registration_nonce' );
            ?>
				<p>
					<label for="user_login">
						<?php 
            esc_html_e( 'Username', 'genealogical-tree' );
            ?>
					</label>
					<input type="text" name="user_login" id="user_login" class="input" value="" size="20" autocapitalize="off">
				</p>
				<p>
					<label for="user_email">
						<?php 
            esc_html_e( 'Email', 'genealogical-tree' );
            ?>
					</label>
					<input type="text" name="user_email" id="user_email" class="input" value="" size="25">
				</p>
				<p id="reg_passmail">
					<?php 
            esc_html_e( 'Registration confirmation will be emailed to you.', 'genealogical-tree' );
            ?>
				</p>
				<br class="clear">
				<p class="submit">
					<input type="submit" name="gt-user-submit" id="gt-user-submit" class="button button-primary button-large" value="Register">
				</p>
			</form>
		<?php 
        }
        ?>

		<?php 
        if ( is_user_logged_in() ) {
            ?>
			<p> <?php 
            esc_html_e( 'You allready registered and loged in. Logout to register new user account.', 'genealogical-tree' );
            ?> </p>
		<?php 
        }
        ?>
		<?php 
        return ob_get_clean();
    }

    /**
     * It creates a shortcode that can be used to display a login form on any page.
     *
     * @return string
     *
     * @since    2.1.1
     */
    public function gt_user_login_shortcode() {
        // Current page, relative to the home URL (also right for sub-directory installs).
        $request = ( !empty( $GLOBALS['wp']->request ) ? (string) $GLOBALS['wp']->request : '' );
        $redirect = ( $request ? home_url( add_query_arg( array(), $request ) ) : home_url( '/' ) );
        $args = array(
            'echo'           => true,
            'remember'       => true,
            'redirect'       => $redirect,
            'form_id'        => 'loginform',
            'id_username'    => 'user_login',
            'id_password'    => 'user_pass',
            'id_remember'    => 'rememberme',
            'id_submit'      => 'wp-submit',
            'label_username' => __( 'Username or Email Address' ),
            'label_password' => __( 'Password' ),
            'label_remember' => __( 'Remember Me' ),
            'label_log_in'   => __( 'Log In' ),
            'value_username' => '',
            'value_remember' => false,
        );
        ob_start();
        if ( !is_user_logged_in() ) {
            wp_login_form( $args );
        } else {
            ?>
			<center>
				<?php 
            echo esc_html__( 'Already logged in.', 'genealogical-tree' );
            ?>
				<a href="<?php 
            echo esc_url( admin_url() );
            ?>">
					<?php 
            echo esc_html__( 'Dashboard', 'genealogical-tree' );
            ?>
				</a>
				|
				<a href="<?php 
            echo esc_url( wp_logout_url( home_url() ) );
            ?>">
					<?php 
            echo esc_html__( 'Logout', 'genealogical-tree' );
            ?>
				</a>
			</center>
			<?php 
        }
        return ob_get_clean();
    }

    /**
     * It adds a link to the lost password page to the login form
     *
     * @param string $content Output other `login_form_middle` callbacks produced before this one.
     *
     * @return string a string of HTML.
     *
     * @since    2.1.1
     */
    public function add_lost_password_link( $content = '' ) {
        return (string) $content . '
		<a href="' . esc_url( wp_lostpassword_url() ) . '">
			' . esc_html__( 'Forgot Your Password?', 'genealogical-tree' ) . '
		</a>
		';
    }

    /**
     * If the query is for an author archive, then change the post type to include both the `gt-member` and
     * `gt-family` post types
     *
     * @param  mixed $query The WP_Query object.
     *
     * @return void
     *
     * @since    2.1.1
     */
    public function pre_get_posts( $query ) {
        if ( is_admin() || !$query->is_main_query() || !$query->is_author() ) {
            return;
        }
        // Only the archives of genealogy contributors, and only in addition to what the archive already lists.
        $author = null;
        if ( $query->get( 'author_name' ) ) {
            $author = get_user_by( 'slug', sanitize_title( $query->get( 'author_name' ) ) );
        } elseif ( absint( $query->get( 'author' ) ) ) {
            $author = get_user_by( 'id', absint( $query->get( 'author' ) ) );
        }
        if ( !$author instanceof \WP_User || !array_intersect( array('gt_member', 'gt_manager'), (array) $author->roles ) ) {
            return;
        }
        $post_types = $query->get( 'post_type' );
        $post_types = ( $post_types ? (array) $post_types : array('post') );
        if ( in_array( 'any', $post_types, true ) || in_array( 'gt-member', $post_types, true ) ) {
            return;
        }
        $post_types[] = 'gt-member';
        $query->set( 'post_type', $post_types );
    }

    /**
     * If the generation number is greater than 5, and the user is not paying or on a trial, then return.
     * If the generation number is greater than the generation number set in the settings, then return
     *
     * @param int|string $gen The current generation number.
     * @param object     $setting The current setting object.
     *
     * @return string Nothing is being returned.
     *
     * @since    2.2.0.2
     */
    public function check_generation_with_gt_fs( $gen, $setting ) {
        if ( (int) $gen > 5 ) {
            if ( gt_fs()->is_not_paying() && !gt_fs()->is_trial() ) {
                return;
            }
        }
        if ( '-1' !== (string) $setting->generation_number && 0 !== (int) $setting->generation_number ) {
            if ( (int) $gen > (int) $setting->generation_number ) {
                return;
            }
        }
        return true;
    }

}
