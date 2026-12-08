<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Preflight {
    public static function run( $source_blog, $mode='new', $destination_blog=0, array $components=array() ) {
        $source_blog=absint($source_blog); $destination_blog=absint($destination_blog);
        $report=array('ready'=>true,'fatal'=>array(),'warnings'=>array(),'counts'=>array(),'plugins'=>array(),'storage'=>array());

        if(!$source_blog || !get_site($source_blog)){
            $report['ready']=false; $report['fatal'][]='Source site does not exist.'; return $report;
        }
        if('existing'===$mode){
            if(!$destination_blog || !get_site($destination_blog)){ $report['ready']=false; $report['fatal'][]='Destination site does not exist.'; }
            if($destination_blog===$source_blog){ $report['ready']=false; $report['fatal'][]='Source and destination must be different sites.'; }
        }

        switch_to_blog($source_blog);
        $report['counts']['posts']=(int)(wp_count_posts('post')->publish??0);
        $report['counts']['pages']=(int)(wp_count_posts('page')->publish??0);
        $report['counts']['products']=post_type_exists('product')?(int)array_sum((array)wp_count_posts('product')):0;
        $a=wp_count_posts('attachment'); $report['counts']['media']=(int)($a->inherit??0);
        $term_total=0;
        foreach(get_taxonomies(array('public'=>true),'names') as $tax){
            if(in_array($tax,array('post_format','nav_menu','link_category'),true))continue;
            $c=wp_count_terms(array('taxonomy'=>$tax,'hide_empty'=>false)); if(!is_wp_error($c))$term_total+=(int)$c;
        }
        $report['counts']['terms']=$term_total;
        $source_plugins=self::site_plugins();
        restore_current_blog();

        $wanted=array(
            'WooCommerce'=>'woocommerce/woocommerce.php',
            'Elementor'=>'elementor/elementor.php',
            'Elementor Pro'=>'elementor-pro/elementor-pro.php',
            'ACF'=>'advanced-custom-fields-pro/acf.php',
            'JetEngine'=>'jet-engine/jet-engine.php',
            'Rank Math'=>'seo-by-rank-math/rank-math.php',
            'Yoast SEO'=>'wordpress-seo/wp-seo.php',
        );
        foreach($wanted as $label=>$file){
            if(in_array($file,$source_plugins,true)) $report['plugins'][$label]=array('source'=>true,'destination'=>null);
        }

        if('existing'===$mode && $destination_blog && get_site($destination_blog)){
            switch_to_blog($destination_blog); $dest_plugins=self::site_plugins(); restore_current_blog();
            foreach($report['plugins'] as $label=>$state){
                $file=$wanted[$label]; $has=in_array($file,$dest_plugins,true);
                $report['plugins'][$label]['destination']=$has;
                if(!$has) $report['warnings'][]=$label.' is active on the source but not on the destination.';
            }
        }

        if(!empty($components['products']) && empty($report['plugins']['WooCommerce']['source'])){
            $report['warnings'][]='Product copying is selected but WooCommerce was not detected as active on the source.';
        }

        $free=@disk_free_space(WP_CONTENT_DIR);
        if(false!==$free){
            $report['storage']['free_bytes']=(int)$free;
            $report['storage']['free_human']=size_format($free);
            if($free<512*MB_IN_BYTES) $report['warnings'][]='Less than 512 MB free disk space was detected in wp-content.';
        }

        if($report['fatal']) $report['ready']=false;
        return $report;
    }

    private static function site_plugins(){
        $plugins=(array)get_option('active_plugins',array());
        $network=(array)get_site_option('active_sitewide_plugins',array());
        return array_values(array_unique(array_merge($plugins,array_keys($network))));
    }
}
