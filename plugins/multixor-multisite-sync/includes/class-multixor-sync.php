<?php
// Source-to-destination mapping lookups intentionally use WordPress post meta.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Sync {
    const OPTION = 'multixor_sync_settings';
    const AUTO_HOOK = 'multixor_process_auto_sync_item';
    const AUTO_GROUP = 'multixor-multisite-sync-auto-sync';
    const AUTO_DELAY = 5;
    const IMPORT_DELAY = 20;
    private static $busy = false;

    public static function defaults() {
        return array(
            'enabled'=>0,'source_blog'=>0,'destinations'=>array(),'post_types'=>array('post','page'),'media_mode'=>'duplicate',
            'sync_title'=>1,'sync_content'=>1,'sync_excerpt'=>1,'sync_status'=>1,'sync_slug'=>1,'sync_date'=>0,'featured'=>1,'taxonomies'=>1,'meta'=>1,
            'elementor'=>1,'products'=>1,'variations'=>1,'deletions'=>0,'deletion_mode'=>'trash','delete_taxonomies'=>1,'logs'=>1,'schedule'=>'hourly','scheduled_reconcile'=>0,'conflict'=>'source_wins',
            'meta_mode'=>'all',
            'sync_acf'=>1,
            'sync_rank_math'=>1,
            'sync_yoast'=>1,
            'sync_jet'=>1,
            'sync_woo_extra'=>1,
            'custom_meta_patterns'=>'',
            'selected_meta_keys'=>array(),
            'delete_data_on_uninstall'=>0
        );
    }
    public static function get() { return wp_parse_args( get_site_option(self::OPTION,array()), self::defaults() ); }
    public static function save( array $s ) { update_site_option(self::OPTION, wp_parse_args($s,self::defaults())); self::reschedule(); }
    public static function activate() { self::reschedule(); }
    public static function deactivate() {
        wp_clear_scheduled_hook('multixor_sync_reconcile');
        wp_clear_scheduled_hook(self::AUTO_HOOK);
        if(function_exists('as_unschedule_all_actions'))as_unschedule_all_actions(self::AUTO_HOOK,array(),self::AUTO_GROUP);
    }
    public static function init() {
        add_action('save_post', array(__CLASS__,'on_save_post'), 999, 3);
        add_action('added_post_meta', array(__CLASS__,'on_post_meta_change'), 999, 4);
        add_action('updated_post_meta', array(__CLASS__,'on_post_meta_change'), 999, 4);
        add_action('deleted_post_meta', array(__CLASS__,'on_post_meta_change'), 999, 4);

        // WooCommerce native CSV importer: fires after the product object is saved.
        add_action('woocommerce_product_import_inserted_product_object', array(__CLASS__,'on_wc_import_product'), 999, 2);

        // WP All Import / WooCommerce Add-On.
        add_action('pmxi_saved_post', array(__CLASS__,'on_wp_all_import_saved_post'), 999, 3);
        add_action('pmxi_product_variation_saved', array(__CLASS__,'on_wp_all_import_variation'), 999, 1);

        add_action(self::AUTO_HOOK, array(__CLASS__,'process_auto_sync_item'), 10, 2);
        add_action('before_delete_post', array(__CLASS__,'on_delete_post'), 10, 1);
        add_action('pre_delete_term', array(__CLASS__,'on_delete_term'), 10, 2);
        add_action('multixor_sync_reconcile', array(__CLASS__,'reconcile'));
    }
    private static function reschedule() {
        wp_clear_scheduled_hook('multixor_sync_reconcile'); $s=self::get();
        if ( !empty($s['enabled']) && !empty($s['scheduled_reconcile']) && in_array($s['schedule'],array('hourly','twicedaily','daily'),true) ) wp_schedule_event(time()+300,$s['schedule'],'multixor_sync_reconcile');
    }
    public static function on_save_post( $post_id, $post, $update ) {
        unset($update);
        if ( self::$busy || wp_is_post_revision($post_id) || wp_is_post_autosave($post_id) || ! $post instanceof WP_Post ) return;
        self::queue_auto_sync((int)get_current_blog_id(),(int)$post_id,self::is_import_context()?self::IMPORT_DELAY:self::AUTO_DELAY);
    }

    public static function on_post_meta_change( $meta_id, $post_id, $meta_key, $meta_value ) {
        unset($meta_id,$meta_key,$meta_value);
        if(self::$busy || wp_is_post_revision($post_id))return;
        self::queue_auto_sync((int)get_current_blog_id(),(int)$post_id,self::is_import_context()?self::IMPORT_DELAY:self::AUTO_DELAY);
    }

    public static function on_wc_import_product( $product, $data ) {
        unset($data);
        if(!is_object($product) || !method_exists($product,'get_id'))return;
        $post_id=(int)$product->get_id();
        if(method_exists($product,'is_type') && $product->is_type('variation') && method_exists($product,'get_parent_id')){
            $post_id=(int)$product->get_parent_id();
        }
        if($post_id)self::queue_auto_sync((int)get_current_blog_id(),$post_id,self::IMPORT_DELAY);
    }

    public static function on_wp_all_import_saved_post( $post_id, $xml_node, $is_update ) {
        unset($xml_node,$is_update);
        $post_id=self::normalize_product_parent((int)$post_id);
        if($post_id)self::queue_auto_sync((int)get_current_blog_id(),$post_id,self::IMPORT_DELAY);
    }

    public static function on_wp_all_import_variation( $variation_id ) {
        $post_id=self::normalize_product_parent((int)$variation_id);
        if($post_id)self::queue_auto_sync((int)get_current_blog_id(),$post_id,self::IMPORT_DELAY);
    }

    private static function normalize_product_parent( $post_id ) {
        if('product_variation'===get_post_type($post_id)){
            $parent=(int)wp_get_post_parent_id($post_id);
            return $parent?:$post_id;
        }
        return $post_id;
    }

    private static function is_import_context() {
        if(defined('WP_IMPORTING') && WP_IMPORTING)return true;
        if(defined('PMXI_VERSION') || defined('PMXI_ROOT_DIR'))return true;
        $action=current_action();
        if($action && (0===strpos($action,'pmxi_') || 0===strpos($action,'woocommerce_product_import_') || 0===strpos($action,'wt_iew_')))return true;
        return false;
    }

    private static function queue_auto_sync( $source_blog, $post_id, $delay ) {
        $source_blog=absint($source_blog);
        $post_id=absint($post_id);
        if(!$source_blog || !$post_id)return;

        $settings=self::get();
        if(empty($settings['enabled']) || $source_blog!==(int)$settings['source_blog'])return;

        $post=get_post($post_id);
        if(!$post)return;
        $post_type=(string)$post->post_type;
        if('product_variation'===$post_type){
            $post_id=self::normalize_product_parent($post_id);
            $post=get_post($post_id);
            if(!$post)return;
            $post_type=(string)$post->post_type;
        }
        if(!in_array($post_type,(array)$settings['post_types'],true))return;

        $args=array($source_blog,$post_id);
        $timestamp=time()+max(2,absint($delay));

        // Debounce: each later save/meta write pushes this specific item back.
        if(function_exists('as_unschedule_all_actions') && function_exists('as_schedule_single_action')){
            as_unschedule_all_actions(self::AUTO_HOOK,$args,self::AUTO_GROUP);
            as_schedule_single_action($timestamp,self::AUTO_HOOK,$args,self::AUTO_GROUP,true);
            return;
        }

        $next=wp_next_scheduled(self::AUTO_HOOK,$args);
        if($next)wp_unschedule_event($next,self::AUTO_HOOK,$args);
        wp_schedule_single_event($timestamp,self::AUTO_HOOK,$args);
    }

    public static function process_auto_sync_item( $source_blog, $post_id ) {
        $source_blog=absint($source_blog);
        $post_id=absint($post_id);
        if(!$source_blog || !$post_id)return;

        $settings=self::get();
        if(empty($settings['enabled']) || $source_blog!==(int)$settings['source_blog'])return;

        $lock_key='multixor_auto_sync_'.md5($source_blog.':'.$post_id);
        if(get_site_transient($lock_key)){
            self::queue_auto_sync($source_blog,$post_id,15);
            return;
        }
        set_site_transient($lock_key,1,90);

        $switched=false;
        if((int)get_current_blog_id()!==$source_blog){
            switch_to_blog($source_blog);
            $switched=true;
        }

        try{
            $post=get_post($post_id);
            if(!$post || !in_array($post->post_type,(array)$settings['post_types'],true))return;

            $opts=self::copy_options($settings);

            /*
             * Use the existing Background Jobs engine for Auto Sync too. This
             * keeps imports away from the importer request and makes each final
             * product state visible in Jobs Manager with normal retry/recovery.
             */
            Multixor_Background::enqueue(
                $source_blog,
                (string)$post->post_type,
                array($post_id),
                array_map('intval',(array)$settings['destinations']),
                $opts,
                1
            );

            if(!empty($settings['logs'])){
                Multixor_Logger::add(array(
                    'time'=>current_time('mysql',true),
                    'type'=>'auto_sync_queued',
                    'source_blog'=>$source_blog,
                    'source_post'=>$post_id,
                    'results'=>array('post_type'=>$post->post_type,'deferred'=>true),
                ));
            }
        }finally{
            if($switched)restore_current_blog();
            delete_site_transient($lock_key);
        }
    }
    public static function on_delete_post( $post_id ) {
        $s = self::get();
        if ( self::$busy || empty($s['enabled']) || empty($s['deletions']) || (int)get_current_blog_id() !== (int)$s['source_blog'] ) return;

        $source_post = get_post( $post_id );
        if ( ! $source_post || ! in_array( $source_post->post_type, (array)$s['post_types'], true ) ) return;

        $src  = (int) $s['source_blog'];
        $mode = ( 'delete' === ( $s['deletion_mode'] ?? 'trash' ) ) ? 'delete' : 'trash';
        self::$busy = true;

        foreach ( (array)$s['destinations'] as $dest ) {
            $dest = (int) $dest;
            if ( ! $dest || $dest === $src ) continue;

            switch_to_blog( $dest );
            $ids = get_posts( array(
                'post_type'      => 'any',
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'fields'         => 'ids',
                'meta_query'     => array(
                    array( 'key' => Multixor_Copier::META_SOURCE_BLOG, 'value' => (string)$src ),
                    array( 'key' => Multixor_Copier::META_SOURCE_POST, 'value' => (string)$post_id ),
                ),
            ) );

            foreach ( $ids as $id ) {
                // WooCommerce variations are children and must not be left orphaned.
                if ( 'product' === get_post_type( $id ) ) {
                    $variation_ids = get_posts( array(
                        'post_type' => 'product_variation', 'post_status' => 'any',
                        'post_parent' => (int)$id, 'posts_per_page' => -1, 'fields' => 'ids',
                    ) );
                    foreach ( $variation_ids as $variation_id ) {
                        if ( 'delete' === $mode ) wp_delete_post( $variation_id, true );
                        else wp_trash_post( $variation_id );
                    }
                }

                if ( 'delete' === $mode ) wp_delete_post( $id, true );
                else wp_trash_post( $id );

                Multixor_Logger::add( array(
                    'time' => current_time('mysql',true), 'type' => 'auto_delete',
                    'source_blog' => $src, 'source_post' => (int)$post_id,
                    'results' => array( 'destination_blog'=>$dest, 'destination_post'=>(int)$id, 'mode'=>$mode ),
                ) );
            }
            restore_current_blog();
        }

        self::$busy = false;
    }

    public static function on_delete_term( $term_id, $taxonomy ) {
        $s = self::get();
        if ( self::$busy || empty($s['enabled']) || empty($s['deletions']) || empty($s['delete_taxonomies']) || (int)get_current_blog_id() !== (int)$s['source_blog'] ) return;

        $src = (int)$s['source_blog'];
        $term = get_term( (int)$term_id, $taxonomy );
        if ( ! $term || is_wp_error($term) ) return;

        // Term copies are matched by taxonomy + slug. This keeps category/tag deletion independent of numeric IDs.
        $slug = (string)$term->slug;
        self::$busy = true;
        foreach ( (array)$s['destinations'] as $dest ) {
            $dest=(int)$dest;
            if(!$dest || $dest===$src) continue;
            switch_to_blog($dest);
            $copy = get_term_by('slug',$slug,$taxonomy);
            if($copy && !is_wp_error($copy)){
                $result = wp_delete_term((int)$copy->term_id,$taxonomy);
                Multixor_Logger::add(array(
                    'time'=>current_time('mysql',true),'type'=>'auto_delete_term',
                    'source_blog'=>$src,'source_post'=>0,
                    'results'=>array('destination_blog'=>$dest,'taxonomy'=>$taxonomy,'slug'=>$slug,'result'=>!is_wp_error($result)),
                ));
            }
            restore_current_blog();
        }
        self::$busy=false;
    }

    public static function reconcile() {
        $s=self::get(); if(empty($s['enabled']) || empty($s['scheduled_reconcile'])) return;
        $src=(int)$s['source_blog']; if(!$src) return; switch_to_blog($src); $ids=get_posts(array('post_type'=>(array)$s['post_types'],'post_status'=>'any','posts_per_page'=>-1,'fields'=>'ids')); restore_current_blog();
        foreach($ids as $id) self::sync_one($src,(int)$id,$s);
    }
    private static function copy_options( array $s ) {
        return array(
            'existing'=>'update',
            'status'=>'same',
            'slug_mode'=>'source',
            'media_mode'=>$s['media_mode'],
            'elementor'=>'auto',
            'featured'=>!empty($s['featured']),
            'taxonomies'=>!empty($s['taxonomies']),
            'meta'=>!empty($s['meta']),
            'keep_date'=>!empty($s['sync_date']),
            'elementor_regenerate'=>!empty($s['elementor']),
            'elementor_dynamic'=>true,
            'sync_title'=>!empty($s['sync_title']),
            'sync_content'=>!empty($s['sync_content']),
            'sync_excerpt'=>!empty($s['sync_excerpt']),
            'sync_status'=>!empty($s['sync_status']),
            'sync_slug'=>!empty($s['sync_slug']),
            'meta_mode'=>$s['meta_mode']??'all',
            'sync_acf'=>!empty($s['sync_acf']),
            'sync_rank_math'=>!empty($s['sync_rank_math']),
            'sync_yoast'=>!empty($s['sync_yoast']),
            'sync_jet'=>!empty($s['sync_jet']),
            'sync_woo_extra'=>!empty($s['sync_woo_extra']),
            'custom_meta_patterns'=>$s['custom_meta_patterns']??'',
            'selected_meta_keys'=>(array)($s['selected_meta_keys']??array())
        );
    }

    private static function sync_one($source_blog,$post_id,$s){
        $opts=self::copy_options($s);
        $copier=new Multixor_Copier(); $r=$copier->copy((int)$source_blog,(int)$post_id,array_map('intval',(array)$s['destinations']),$opts);
        if(empty($s['logs'])) return;
        return $r;
    }
}
