<?php
// Source-to-destination mapping lookups intentionally use WordPress post meta.
// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
if ( ! defined( 'ABSPATH' ) ) exit;

class Multixor_Verifier {
    public static function verify_post( $source_blog, $source_id, $dest_blog, array $options = array() ) {
        $source_blog = absint($source_blog); $source_id=absint($source_id); $dest_blog=absint($dest_blog);
        $issues=array();

        switch_to_blog($source_blog);
        $sp=get_post($source_id);
        if(!$sp){ restore_current_blog(); return array('ok'=>false,'source_id'=>$source_id,'destination_blog'=>$dest_blog,'issues'=>array('Source no longer exists.')); }
        $source=array(
            'type'=>$sp->post_type,'title'=>$sp->post_title,'excerpt'=>$sp->post_excerpt,'status'=>$sp->post_status,'slug'=>$sp->post_name,
            'featured'=>(int)get_post_thumbnail_id($source_id),
            'elementor'=>(string)get_post_meta($source_id,'_elementor_data',true),
            'taxonomies'=>self::term_slugs($source_id,$sp->post_type),
            'meta'=>self::selected_meta_snapshot($source_id,$options),
        );
        if('product'===$sp->post_type){
            $source['product']=self::product_snapshot($source_id);
            $source['variations']=self::variation_snapshots($source_id);
            $source['gallery']=self::gallery_count($source_id);
        }
        restore_current_blog();

        switch_to_blog($dest_blog);
        $ids=get_posts(array('post_type'=>$source['type'],'post_status'=>'any','posts_per_page'=>1,'fields'=>'ids','meta_query'=>array(
            array('key'=>Multixor_Copier::META_SOURCE_BLOG,'value'=>(string)$source_blog),
            array('key'=>Multixor_Copier::META_SOURCE_POST,'value'=>(string)$source_id),
        )));
        if(!$ids){ restore_current_blog(); return array('ok'=>false,'source_id'=>$source_id,'destination_blog'=>$dest_blog,'issues'=>array('Mapped destination copy not found.')); }
        $dest_id=(int)$ids[0]; $dp=get_post($dest_id);

        if(!isset($options['sync_title']) || !empty($options['sync_title'])) if($dp->post_title!==$source['title']) $issues[]='Title mismatch';
        if(!isset($options['sync_excerpt']) || !empty($options['sync_excerpt'])) if($dp->post_excerpt!==$source['excerpt']) $issues[]='Excerpt mismatch';
        if(!isset($options['sync_status']) || !empty($options['sync_status'])) if(($options['status']??'same')==='same' && $dp->post_status!==$source['status']) $issues[]='Status mismatch';
        if(!isset($options['sync_slug']) || !empty($options['sync_slug'])) if(($options['slug_mode']??'source')==='source' && $dp->post_name!==$source['slug']) $issues[]='Slug mismatch';

        $media_mode=(string)($options['media_mode']??'duplicate');
        if(!empty($options['featured']) && $source['featured'] && 'original'!==$media_mode){
            $dest_featured=(int)get_post_thumbnail_id($dest_id);
            if(!$dest_featured) $issues[]='Featured image missing';
            elseif((int)get_post_meta($dest_featured,Multixor_Media::META_SOURCE_ATTACH,true)!==(int)$source['featured']) $issues[]='Featured image source mapping mismatch';
        }

        if(!empty($options['taxonomies'])){
            $dest_terms=self::term_slugs($dest_id,$source['type']);
            foreach($source['taxonomies'] as $tax=>$slugs){
                $missing=array_diff($slugs,$dest_terms[$tax]??array());
                if($missing) $issues[]='Taxonomy '.$tax.' missing: '.implode(', ',array_slice($missing,0,5));
            }
        }

        if($source['elementor']!=='' && !empty($options['elementor_regenerate']) && (string)get_post_meta($dest_id,'_elementor_data',true)==='') $issues[]='Elementor data missing';

        foreach($source['meta'] as $key=>$value){
            $dv=get_post_meta($dest_id,$key,true);
            if(self::comparable_meta($value) && self::normalize($dv)!==self::normalize($value)) $issues[]='Meta mismatch: '.$key;
        }

        if('product'===$source['type']){
            $dest_product=self::product_snapshot($dest_id);
            foreach($source['product'] as $key=>$value) if(self::normalize($dest_product[$key]??null)!==self::normalize($value)) $issues[]='Product '.$key.' mismatch';
            $dest_vars=self::variation_snapshots($dest_id);
            if(count($dest_vars)!==count($source['variations'])) $issues[]='Variation count mismatch';
            foreach($source['variations'] as $source_var){
                $match=null;
                foreach($dest_vars as $dv){
                    if($source_var['sku']!=='' && $dv['sku']===$source_var['sku']){$match=$dv;break;}
                    if(!empty($dv['source_post']) && (int)$dv['source_post']===(int)$source_var['id']){$match=$dv;break;}
                }
                if(!$match){$issues[]='Variation missing: #'.$source_var['id'];continue;}
                foreach(array('sku','regular_price','sale_price','price','stock_status','stock','manage_stock','attributes') as $key){
                    if(self::normalize($match[$key]??null)!==self::normalize($source_var[$key]??null)){$issues[]='Variation #'.$source_var['id'].' '.$key.' mismatch';break;}
                }
                if('original'!==$media_mode && !empty($source_var['featured']) && empty($match['featured'])) $issues[]='Variation #'.$source_var['id'].' image missing';
            }
            if('original'!==$media_mode && $source['gallery']>0 && self::gallery_count($dest_id)!==$source['gallery']) $issues[]='Product gallery image count mismatch';
        }
        restore_current_blog();

        return array('ok'=>empty($issues),'source_id'=>$source_id,'destination_blog'=>$dest_blog,'destination_id'=>$dest_id,'issues'=>array_values(array_unique($issues)));
    }

    public static function verify_many( $source_blog, array $source_ids, array $destinations, array $options=array(), $max_issue_items=100 ) {
        $report=array('status'=>'verified','checked'=>0,'verified'=>0,'issues'=>array(),'issue_count'=>0);
        foreach($source_ids as $sid){
            foreach($destinations as $dest){
                $r=self::verify_post($source_blog,(int)$sid,(int)$dest,$options);
                $report['checked']++;
                if(!empty($r['ok'])) $report['verified']++;
                else{
                    $report['issue_count']++;
                    if(count($report['issues'])<$max_issue_items) $report['issues'][]=$r;
                }
            }
        }
        if($report['issue_count']) $report['status']='issues';
        return $report;
    }

    private static function product_snapshot($id){
        $keys=array('_sku','_regular_price','_sale_price','_price','_stock_status','_stock','_manage_stock','_backorders','_virtual','_downloadable','_weight','_length','_width','_height');
        $out=array(); foreach($keys as $k)$out[ltrim($k,'_')]=get_post_meta($id,$k,true); return $out;
    }
    private static function variation_snapshots($product_id){
        $ids=get_posts(array('post_type'=>'product_variation','post_status'=>'any','post_parent'=>$product_id,'posts_per_page'=>-1,'fields'=>'ids','orderby'=>'ID','order'=>'ASC'));
        $out=array();
        foreach($ids as $id){
            $attrs=array();
            foreach(get_post_meta($id) as $k=>$vals) if(0===strpos($k,'attribute_')) $attrs[$k]=maybe_unserialize($vals[0]??'');
            ksort($attrs);
            $out[]=array(
                'id'=>(int)$id,'source_post'=>(int)get_post_meta($id,Multixor_Copier::META_SOURCE_POST,true),'sku'=>(string)get_post_meta($id,'_sku',true),
                'regular_price'=>get_post_meta($id,'_regular_price',true),'sale_price'=>get_post_meta($id,'_sale_price',true),'price'=>get_post_meta($id,'_price',true),
                'stock_status'=>get_post_meta($id,'_stock_status',true),'stock'=>get_post_meta($id,'_stock',true),'manage_stock'=>get_post_meta($id,'_manage_stock',true),
                'attributes'=>$attrs,'featured'=>(int)get_post_thumbnail_id($id),
            );
        }
        return $out;
    }
    private static function gallery_count($id){
        $raw=(string)get_post_meta($id,'_product_image_gallery',true);
        return ''===$raw?0:count(array_filter(array_map('absint',explode(',',$raw))));
    }
    private static function term_slugs($id,$type){
        $out=array();
        foreach(get_object_taxonomies($type) as $tax){
            if(in_array($tax,array('product_type','product_visibility','post_format'),true)) continue;
            $terms=wp_get_object_terms($id,$tax,array('fields'=>'slugs'));
            if(!is_wp_error($terms)){sort($terms);$out[$tax]=$terms;}
        }
        return $out;
    }
    private static function selected_meta_snapshot($id,array $options){
        if(empty($options['meta'])) return array();
        $keys=array_values(array_unique(array_filter(array_map('sanitize_text_field',(array)($options['selected_meta_keys']??array())))));
        $out=array();
        foreach($keys as $key) $out[$key]=get_post_meta($id,$key,true);
        return $out;
    }
    private static function comparable_meta($value){
        if(is_scalar($value)||null===$value) return true;
        if(is_array($value)){
            $flat=wp_json_encode($value);
            return false===preg_match('/(?:^|[^a-z])(?:id|post|term|image|attachment)[^a-z]/i',(string)$flat);
        }
        return false;
    }
    private static function normalize($v){
        if(is_array($v)){ksort($v);foreach($v as $k=>$x)$v[$k]=self::normalize($x);return $v;}
        if(is_bool($v))return $v?'1':'0';
        if(null===$v)return '';
        return (string)$v;
    }
}
