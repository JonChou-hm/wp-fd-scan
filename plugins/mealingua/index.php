<?php
/*
  Plugin Name: Mealingua 2
  Plugin URI: http://pluginus.net/mealingua/
  Description: Simple post and page translations
  Author: Rostislav Sofronov <realmag777>
  Version: 2.0.6.1
  Author URI: http://pluginus.net
 */

if (!defined('ABSPATH'))
{
    die('No direct access allowed!');
}

//05-09-2016
define("PLUGINUSNET_PLUGIN_MEALINGUA2_PATH", plugin_dir_path(__FILE__));
define("PLUGINUSNET_PLUGIN_MEALINGUA2_URI", plugin_dir_url(__FILE__));


add_action('init', array('PluginusNet_Mealingua', 'init'), 1, 1);
add_action('admin_head', array('PluginusNet_Mealingua', 'admin_head'), 999, 1);
add_action('wp_head', array('PluginusNet_Mealingua', 'wp_head'));
add_action('admin_init', array('PluginusNet_Mealingua', 'admin_init'));
add_action('save_post', array('PluginusNet_Mealingua', 'save_post'));
add_action('admin_menu', array('PluginusNet_Mealingua', 'admin_menu'));
add_action('admin_notices', array('PluginusNet_Mealingua', 'admin_notices'));
//***
add_filter('the_content', array('PluginusNet_Mealingua', 'the_content'), 999, 1);
add_filter('the_title', array('PluginusNet_Mealingua', 'the_title'), 999, 1);


//AJAX callbacks
add_action('wp_ajax_mealingua_set_default_language', array('PluginusNet_Mealingua', 'set_default_language'));
add_action('wp_ajax_mealingua_save_settings', array('PluginusNet_Mealingua', 'save_settings'));
add_action('wp_ajax_nopriv_mealingua_get_post_content', array('PluginusNet_Mealingua', 'mealingua_get_post_content'));
add_action('wp_ajax_mealingua_get_post_content', array('PluginusNet_Mealingua', 'mealingua_get_post_content'));

//****************************

class PluginusNet_Mealingua {

    public static $post_type_name = 'mealingua';
    public static $default_language = 0;
    public static $settings = array();
    public static $accepted_post_types = array('post', 'page');

    public static function init()
    {
        load_plugin_textdomain('mealingua', false, dirname(plugin_basename(__FILE__)) . '/languages');

        self::$default_language = get_option('mealingua_default_language');
        if (!self::$default_language)
        {
            self::$default_language = 0;
        }

        self::$settings = self::get_settings();
        if (!empty(self::$settings['post_type_name']))
        {
            if (self::$settings['post_type_name'] != self::$post_type_name)
            {
                self::$post_type_name = self::$settings['post_type_name'];
            }
        }

        $args = array(
            'labels' => array(
                'name' => __('Mealingua', 'mealingua'),
                'singular_name' => __('Translation', 'mealingua'),
                'add_new' => __('Add New', 'mealingua'),
                'add_new_item' => __('Add New Translation', 'mealingua'),
                'edit_item' => __('Edit Translation', 'mealingua'),
                'new_item' => __('New Translation', 'mealingua'),
                'view_item' => __('View Translation', 'mealingua'),
                'search_items' => __('Search In Translation', 'mealingua'),
                'not_found' => __('Nothing found', 'mealingua'),
                'not_found_in_trash' => __('Nothing found in Trash', 'mealingua'),
                'parent_item_colon' => ''
            ),
            'menu_icon' => 'dashicons-flag',
            'public' => true,
            'archive' => true,
            'exclude_from_search' => false,
            'publicly_queryable' => true,
            'show_ui' => true,
            'query_var' => true,
            'capability_type' => 'post',
            'has_archive' => false,
            'hierarchical' => true,
            'menu_position' => null,
            'supports' => array('title', 'editor', 'excerpt', 'thumbnail', 'tags', 'comments', 'revisions', 'author'),
            'rewrite' => array('slug' => self::$post_type_name),
            'show_in_admin_bar' => true,
            'taxonomies' => array()
        );

        //*** taxonomies ****
        register_taxonomy("languages", array(self::$post_type_name), array(
            "labels" => array(
                'name' => __('Languages', 'mealingua'),
                'singular_name' => __('Language', 'mealingua'),
                'add_new' => __('Add New', 'mealingua'),
                'add_new_item' => __('Add New Language', 'mealingua'),
                'edit_item' => __('Edit Language', 'mealingua'),
                'new_item' => __('New Language', 'mealingua'),
                'view_item' => __('View Language', 'mealingua'),
                'search_items' => __('Search Languages', 'mealingua'),
                'not_found' => __('No Languages found', 'mealingua'),
                'not_found_in_trash' => __('No Languages found in Trash', 'mealingua'),
                'parent_item_colon' => ''
            ),
            "hierarchical" => true,
            "rewrite" => true,
            "show_ui" => 'radio',
            'query_var' => true,
            'rewrite' => array('slug' => 'languages'),
        ));
        PluginusNet_Mealingua_TaxonomyTermTypes::init();
        //*****
        register_post_type(self::$post_type_name, $args);
        flush_rewrite_rules(false);

        //*****
        add_filter("manage_" . self::$post_type_name . "_posts_columns", array(__CLASS__, "manage_posts_columns"));
        add_action("manage_" . self::$post_type_name . "_posts_custom_column", array(__CLASS__, "manage_posts_custom_column"), 15, 2);

        add_filter("manage_posts_columns", array(__CLASS__, "manage_post_posts_columns"), 999, 1);
        add_action("manage_posts_custom_column", array(__CLASS__, "manage_post_posts_custom_column"), 999, 2);

        add_filter("manage_pages_columns", array(__CLASS__, "manage_post_posts_columns"), 999, 1);
        add_action("manage_pages_custom_column", array(__CLASS__, "manage_post_posts_custom_column"), 999, 2);
        //***
        add_filter('wp_insert_post_data', array(__CLASS__, "default_comments_on"));
        add_action('post_row_actions', array(__CLASS__, 'post_row_actions'), 10, 2);
        add_action('page_row_actions', array(__CLASS__, 'post_row_actions'), 10, 2);
    }

    public static function post_row_actions($actions, $post)
    {
        if (in_array($post->post_type, self::$accepted_post_types))
        {
            $actions['translate'] = "<a href='" . admin_url('post-new.php?post_type=' . self::$post_type_name . '&mealingua_original_post_id=' . $post->ID) . "'>" . __('Translate', 'mealingua') . "</a>";
        }
        return $actions;
    }

    public static function default_comments_on($data)
    {
        if ($data['post_type'] == self::$post_type_name)
        {
            $data['comment_status'] = 'open';
        }
        return $data;
    }

    public static function admin_head()
    {
        wp_enqueue_script('media-upload');
        wp_enqueue_style('thickbox');
        wp_enqueue_script('thickbox');
        wp_enqueue_style('pluginusnet_' . self::$post_type_name . '_admin', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'css/admin.css');
        wp_enqueue_script('pluginusnet_' . self::$post_type_name . '_admin', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/admin.js', array('jquery', 'jquery-ui-core', 'jquery-ui-dialog'));
        $post_types = get_post_types();
        unset($post_types[self::$post_type_name]);
        foreach ($post_types as $key => $value)
        {
            $post_types[$key] = '"' . $value . '"';
        }
        ?>
        <script type="text/javascript">
            var mealingua_lang_settings_saved = "<?php _e("Settings have been saved", 'mealingua') ?>";
            var mealingua_lang_deflang_changed = "<?php _e("Default language is changed", 'mealingua') ?>";
            var mealingua_lang_really_want_change_post_type = "<?php _e("Do really want to change custom post type name?", 'mealingua') ?>";
            var mealingua_lang_not_good_post_type_name = "<?php _e("It is not right post type name!", 'mealingua') ?>";
            var mealingua_lang_restriced_post_type_name = "<?php _e("This is restricted post type name!", 'mealingua') ?>";
            var mealingua_lang_deflang_id = <?php echo self::$default_language ?>;
            var mealingua_post_types_array = [<?php echo implode(',', $post_types) ?>];
        </script>


        <?php
    }

    public static function wp_head()
    {
        wp_enqueue_style('pluginusnet_' . self::$post_type_name . '_front', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'css/front.css');
        if (!self::$settings['plugin_turnoff_ajax'])
        {
            wp_enqueue_script('pluginusnet_' . self::$post_type_name . '_front', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/front.js', array('jquery'));
        }
        ?>
        <?php if (self::$settings['plugin_flag_panel_right']) : ?>
            <style type="text/css">
                .mealingua_flags_panel{
                    float: right !important;
                }
            </style>
        <?php endif; ?>

        <script type="text/javascript">
            var mealingua_ajaxurl = "<?php echo admin_url('admin-ajax.php'); ?>";
        </script>
        <?php
    }

    public static function admin_init()
    {
        add_meta_box("mealingua_posts_box", __("Select post or page", 'mealingua'), array(__CLASS__, 'draw_posts_selector_meta_box'), PluginusNet_Mealingua::$post_type_name, "side", "low");
        add_meta_box("mealingua_post_languages_box", __("Mealingua Translations", 'mealingua'), array(__CLASS__, 'draw_post_languages_box'), "post", "side", "default");
        add_meta_box("mealingua_post_languages_box", __("Mealingua Translations", 'mealingua'), array(__CLASS__, 'draw_post_languages_box'), "page", "side", "default");
        add_meta_box("mealingua_post_adv_box", __("www.pluginus.net", 'mealingua'), array(__CLASS__, 'draw_adv_meta'), PluginusNet_Mealingua::$post_type_name, "side", "default");
    }

    public static function draw_adv_meta()
    {
        ?>
        <a rel="rel nofollow" target="_blank" href="http://codecanyon.net/item/wordpress-meta-data-taxonomies-filter/7002700&ref=realmag777">
            <img style="width: 100%;" alt="MDTF" src="<?php echo PLUGINUSNET_PLUGIN_MEALINGUA2_URI ?>images/codecanyon_banner.png">
        </a><br />
        <hr />
        <a target="_blank" href="https://www.pluginus.net/" class="button-primary" style="font-size: 16px;"><?php _e('View our portfolio', "slidermania") ?></a><br />
        <?php
    }

    public static function admin_menu()
    {
        add_submenu_page('edit.php?post_type=' . self::$post_type_name, __("Settings", 'mealingua'), __("Settings", 'mealingua'), 'edit_pages', "settings", array(__CLASS__, 'draw_settings_page'));
    }

    public static function admin_notices()
    {
        $notices = "";
        global $post;
        if (is_object($post))
        {
            if ($post->post_type == self::$post_type_name)
            {
                if (!PluginusNet_Mealingua::$default_language)
                {
                    $notices.='<div class="error"><p>' . __("Please set default language:", 'mealingua') . '&nbsp;<a href="' . admin_url() . 'edit-tags.php?taxonomy=languages&post_type=' . PluginusNet_Mealingua::$post_type_name . '">' . __("Languages", 'mealingua') . '</a></p></div>';
                }
            }
        }

        echo $notices;
    }

    public static function draw_settings_page()
    {
        //wp_enqueue_style('jquery-ui-style', 'http://ajax.googleapis.com/ajax/libs/jqueryui/1.8.3/themes/smoothness/jquery-ui.css');
        wp_enqueue_style('pluginusnet_' . self::$post_type_name . '_syntaxhighlighter_css', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/syntaxhighlighter/shCore.css');
        wp_enqueue_style('pluginusnet_' . self::$post_type_name . '_syntaxhighlighter_default', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/syntaxhighlighter/shCoreDefault.css');
        wp_enqueue_script('pluginusnet_' . self::$post_type_name . '_syntaxhighlighter_js', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/syntaxhighlighter/shCore.js', array('jquery'));
        wp_enqueue_script('pluginusnet_' . self::$post_type_name . '_syntaxhighlighter_brush', PLUGINUSNET_PLUGIN_MEALINGUA2_URI . 'js/syntaxhighlighter/shBrushPhp.js');
        echo self::draw_page('settings', self::$settings);
    }

    public static function draw_posts_selector_meta_box()
    {
        global $post;
        $data = array();
        $data['posts'] = get_posts('numberposts=-1&post_type=post');
        $data['pages'] = get_posts('numberposts=-1&post_type=page');
        $data['mealingua_translations_post_id'] = get_post_meta($post->ID, "mealingua_translations_post_id", true);
        echo self::draw_page('posts_selector_meta_box', $data);
    }

    public static function draw_post_languages_box()
    {
        global $post;
        $data = array();
        $data['post_id'] = $post->ID;
        $data['post_translations_links_string'] = self::get_post_translations_links_string($post->ID);
        echo self::draw_page('post_languages_box', $data);
    }

    //draw columns in mealingua post types
    public static function manage_posts_columns($columns)
    {
        $columns = array(
            "cb" => "<input type=\"checkbox\" />",
            "title" => __("Title", 'mealingua'),
            "original" => __("Original", 'mealingua'),
            "language" => __("Language", 'mealingua'),
            "date" => __("Date", 'mealingua'),
        );
        return $columns;
    }

    public static function manage_posts_custom_column($column, $post_id)
    {
        switch ($column)
        {
            case 'language':
                echo get_the_term_list($post_id, 'languages', '', ',', '');
                break;
            case 'original':
                $mealingua_translations_post_id = get_post_meta($post_id, "mealingua_translations_post_id", true);
                echo "<i><a target='_blank' href='" . get_permalink($mealingua_translations_post_id) . "'>" . get_the_title($mealingua_translations_post_id) . "</a></i>";
                break;
        }

        return $column;
    }

    //*****
    //draw in posts column translation info
    public static function manage_post_posts_columns($columns)
    {
        global $post;
        if (is_object($post))
        {
            if ($post->post_type != 'post' AND $post->post_type != 'page')
            {
                return $columns;
            }
        }

        return array_merge($columns, array('mealingua_translations' => __('Mealingua', 'mealingua')));
    }

    public static function manage_post_posts_custom_column($column, $post_id)
    {
        switch ($column)
        {
            case 'mealingua_translations':
                echo self::get_post_translations_links_string($post_id);
                break;
        }
    }

    public static function get_post_translations_links_string($post_id)
    {
        $translations = self::get_post_translations($post_id);
        $html = "";

        if (!empty($translations))
        {
            foreach ($translations as $key => $translation)
            {
                if ($key > 0)
                {
                    $html.='&nbsp;';
                }
                $lang = "";
                if (isset($translation->taxonomies[0]))
                {
                    $lang = $translation->taxonomies[0]->name;
                }
                $html.='<a target="_blank" href="' . home_url() . '/wp-admin/post.php?post=' . $translation->ID . '&action=edit"><img src="' . $translation->flag . '" alt="' . $lang . '" /></a>';
            }
        }

        return $html;
    }

    //*****

    public static function get_post_translations($post_id, $language_id = 0, $post_type = "")
    {//$language_id>0 select for one lang
        $translations = array();

        //***
        //for drawing flags on translated posts/pages (php)
        if ($post_type == self::$post_type_name)
        {
            $post_id = get_post_meta($post_id, "mealingua_translations_post_id", true);
        }
        //***

        if ($language_id == 0)
        {
            $args = array(
                'post_type' => self::$post_type_name,
                'meta_query' => array(array(
                        'key' => 'mealingua_translations_post_id',
                        'value' => $post_id,
                        'type' => 'numeric',
                        'compare' => '='
                    )),
                'post_status' => array('publish'),
                'posts_per_page' => -1
            );

            $translations = query_posts($args);
        } else
        {
            $args = array(
                'post_type' => self::$post_type_name,
                'tax_query' => array(array(
                        'taxonomy' => 'languages',
                        'field' => 'term_id',
                        'terms' => array($language_id),
                    )),
                'meta_query' => array(array(
                        'key' => 'mealingua_translations_post_id',
                        'value' => $post_id,
                        'type' => 'numeric',
                        'compare' => '='
                    )),
                'post_status' => array('publish'),
                'posts_per_page' => -1
            );

            $translations = query_posts($args);
        }

        $buffer = array();
        wp_reset_query();
        if (!empty($translations))
        {
            foreach ($translations as $key => $translation)
            {
                $buffer[$key] = $translation;
                $buffer[$key]->taxonomies = wp_get_post_terms($translation->ID, 'languages', array("fields" => "all"));
                if (isset($buffer[$key]->taxonomies[0]))
                {
                    $buffer[$key]->flag = PluginusNet_Mealingua_TaxonomyTermTypes::get_taxonomy_term_type('languages', $buffer[$key]->taxonomies[0]->term_id);
                }
            }
            $translations = $buffer;
        }
        return $translations;
    }

    public static function the_title($title)
    {
        if (!self::$settings['mannual_plugin_installation_on_front'])
        {
            global $post;
            if (is_object($post))
            {
                if (in_the_loop() AND ! is_archive() AND ! is_category() AND ( $post->post_type == 'post' OR $post->post_type == 'page' OR $post->post_type == self::$post_type_name))
                {
                    if ($post->post_type == self::$post_type_name)
                    {
                        //we look translation page
                        return '<span id="mealingua_title_' . self::get_post_of_translation(get_the_ID()) . '">' . $title . '</span>';
                    } else
                    {
                        $translations = self::get_post_translations(get_the_ID());
                        if (!empty($translations))
                        {
                            return '<span id="mealingua_title_' . get_the_ID() . '">' . $title . '</span>';
                        } else
                        {
                            return $title;
                        }
                    }
                }
            }
        }
        return $title;
    }

    public static function the_content($content)
    {
        //if ajax request return $content without changing
        if (isset($_REQUEST['lang_id']))
        {
            return $content;
        }
        //***
        if (!self::$settings['mannual_plugin_installation_on_front'])
        {
            global $post;
            if (is_object($post))
            {
                if (in_the_loop() AND ! is_archive() AND ! is_category() AND ( $post->post_type == 'post' OR $post->post_type == 'page' OR $post->post_type == self::$post_type_name))
                {
                    $data = array();
                    $data['content'] = $content;
                    $data['post_id'] = get_the_ID();
                    $data['translations'] = self::get_post_translations($data['post_id'], 0, $post->post_type);

                    if (!empty($data['translations']))
                    {
                        return self::draw_page('post_flags_panel', $data);
                    } else
                    {
                        return $content;
                    }
                }
            }
        }
        return $content;
    }

    public static function save_post()
    {//or page
        if (!empty($_POST))
        {
            global $post;
            if (is_object($post))
            {
                if ($post->post_type == self::$post_type_name)
                {
                    //if mealingua_translations_page_id selected save page id
                    if (@$_POST["mealingua_translations_page_id"] > 0)
                    {
                        update_post_meta($post->ID, "mealingua_translations_post_id", @$_POST["mealingua_translations_page_id"]);
                    } else
                    {
                        update_post_meta($post->ID, "mealingua_translations_post_id", @$_POST["mealingua_translations_post_id"]);
                    }
                }
            }
        }
    }

    //ajax
    public static function save_settings()
    {
        $data = array();
        parse_str($_REQUEST['values'], $data);
        //***
        $data['post_type_name'] = sanitize_key($data['post_type_name']);
        if (empty($data['post_type_name']))
        {
            $data['post_type_name'] = self::$post_type_name;
        }

        $restriced_posts_types = get_post_types();
        unset($restriced_posts_types[self::$post_type_name]);

        if (in_array($data['post_type_name'], $restriced_posts_types))
        {
            $data['post_type_name'] = self::$post_type_name;
        }
        //***
        if ($data['post_type_name'] != self::$post_type_name)
        {
            wp_reset_query();
            $args = array('post_type' => self::$post_type_name, 'posts_per_page' => -1);
            $loop = new WP_Query($args);
            global $post, $wpdb;
            while ($loop->have_posts()) : $loop->the_post();
                $wpdb->query($wpdb->prepare("UPDATE $wpdb->posts SET post_type = %s WHERE ID = %d", $data['post_type_name'], $post->ID));
            endwhile;
            wp_reset_query();
        }
        update_option('mealingua_settings', $data);

        echo admin_url() . 'edit.php?post_type=' . $data['post_type_name'] . '&page=settings'; //if permalink changed we need this link
        exit;
    }

    //ajax
    public static function set_default_language()
    {
        update_option('mealingua_default_language', $_REQUEST['term_id']);
        exit;
    }

    public static function get_settings()
    {
        $settings = array();
        $settings = get_option('mealingua_settings', true);

        if (empty($settings) OR ! is_array($settings))
        {
            //after installation init
            $settings = array();
            $settings['post_type_name'] = '';
            $settings['mannual_plugin_installation_on_front'] = 0;
        }

        if (empty($settings['post_type_name']))
        {
            @$settings['post_type_name'] = self::$post_type_name;
        } else
        {
            $settings['post_type_name'] = sanitize_key($settings['post_type_name']);
        }

        if (!isset($settings['plugin_turnoff_ajax']))
        {
            @$settings['plugin_turnoff_ajax'] = 0;
        }

        if (!isset($settings['plugin_flag_panel_right']))
        {
            @$settings['plugin_flag_panel_right'] = 0;
        }

        if (empty($settings['mannual_plugin_installation_on_front']))
        {
            @$settings['mannual_plugin_installation_on_front'] = 0;
        }

        self::$settings = $settings;

        return self::$settings;
    }

    public static function draw_page($view, $data = array())
    {
        @extract($data);
        ob_start();
        include(PLUGINUSNET_PLUGIN_MEALINGUA2_PATH . 'views/' . $view . '.php');
        return ob_get_clean();
    }

    public static function mealingua_get_post_content()
    {
        $data = array();
        $result = array();
        //***
        $data['post_id'] = (int) $_REQUEST['post_id'];
        $data['lang_id'] = (int) $_REQUEST['lang_id'];

        if ($data['lang_id'] != PluginusNet_Mealingua::$default_language)
        {
            $data['translation'] = PluginusNet_Mealingua::get_post_translations($data['post_id'], $data['lang_id']);
            $result['title'] = $data['translation'][0]->post_title;
        } else
        {
            $result['title'] = get_the_title($data['post_id']);
        }
        //***
        $result['content'] = self::draw_page('draw_post_content', $data);
        echo json_encode($result);
        exit;
    }

    public static function get_default_language_flag()
    {
        return PluginusNet_Mealingua_TaxonomyTermTypes::get_taxonomy_term_type('languages', self::$default_language);
    }

    //for language panel on frontto check is the post is translation, if so we need correction content
    public static function get_post_of_translation($translation_post_id)
    {
        $post_id = get_post_meta($translation_post_id, "mealingua_translations_post_id", true);
        return $post_id;
    }

    //***** FOR MANUAL PLUGIN INSTALLATION IN THEME
    public static function draw_flags_panel()
    {
        global $post;

        if (self::$settings['mannual_plugin_installation_on_front'])
        {
            $data = array();
            $data['post_id'] = $post->ID;
            $data['translations'] = self::get_post_translations($post->ID, 0, $post->post_type);
            echo self::draw_page('manual/post_flags_panel', $data);
        }

        return "";
    }

    public static function draw_post_content()
    {
        global $post;
        if (self::$settings['mannual_plugin_installation_on_front'])
        {
            echo '<span id="mealingua_content_' . $post->ID . '">';
            the_content();
            echo '</span>';
        } else
        {
            the_content();
        }
    }

    public static function draw_post_title()
    {
        global $post;
        if (self::$settings['mannual_plugin_installation_on_front'])
        {
            echo '<span id="mealingua_title_' . $post->ID . '">';
            the_title();
            echo '</span>';
        } else
        {
            the_title();
        }
    }

    //*******************************************************************
}

//*********************************************************************

class PluginusNet_Mealingua_TaxonomyTermTypes {

    //This initializes the hooks to allow saving of the
    public static function init()
    {
        add_action('created_term', array(__CLASS__, 'term_type_update'), 10, 3);
        add_action('edit_term', array(__CLASS__, 'term_type_update'), 10, 3);
        //*****

        add_filter('manage_edit-languages_columns', array(__CLASS__, 'draw_languages_columns'));
        add_filter('manage_languages_custom_column', array(__CLASS__, 'draw_languages_columns_data'), 5, 3);

        add_action("languages_edit_form_fields", array(__CLASS__, "edit_form_fields"), 10, 2);
    }

    public static function draw_languages_columns($columns)
    {
        return array_merge($columns, array(
            'mealingua_default_language' => __('Default', 'mealingua'),
            'flag_image' => __('Flag', 'mealingua'),
        ));
    }

    public static function draw_languages_columns_data($value = '', $column_name = '', $term_id = 0)
    {
        switch ($column_name)
        {
            case "mealingua_default_language":
                $checked = "";
                if (PluginusNet_Mealingua::$default_language == $term_id)
                {
                    $checked = "checked";
                }

                echo '<input style="margin: 3px 0 0 21px;" ' . $checked . ' type="radio" name="mealingua_default_language" value="' . $term_id . '" />';

                break;
            case 'flag_image':
                $flag_img_link = self::get_taxonomy_term_type('languages', $term_id);
                if (!empty($flag_img_link))
                {
                    echo '<img src="' . $flag_img_link . '" alt="" />';
                }
                break;
        }
    }

    static function edit_form_fields($term, $taxonomy)
    {
        $img = self::get_taxonomy_term_type($taxonomy, $term->term_id);
        $html = '
<tr class="form-field form-required">
  <th scope="row" valign="top"><label for="flag_image">' . __('Flag image', 'mealingua') . '</label></th>
  <td><input type="text" name="flag_image" value="' . $img . '" style="width:90%;"><a href="#" class="button mealingua_button_upload mealingua_self_update">' . __('Upload', 'mealingua') . '</a></td>
</tr>';

        echo $html;
    }

    // These hooks are called after adding and editing to save $_POST['tag-term']
    public static function term_type_update($term_id, $tt_id, $taxonomy)
    {
        if (isset($_POST['flag_image']))
        {
            self::update_taxonomy_term_type($taxonomy, $term_id, $_POST['flag_image']);
        }
    }

    //Magic with taxonomies
    public static function get_taxonomy_term_type($taxonomy, $term_id)
    {
        return get_option("_mealingua_flag_image_{$taxonomy}_{$term_id}");
    }

    public static function update_taxonomy_term_type($taxonomy, $term_id, $value)
    {
        update_option("_mealingua_flag_image_{$taxonomy}_{$term_id}", $value);
    }

}
