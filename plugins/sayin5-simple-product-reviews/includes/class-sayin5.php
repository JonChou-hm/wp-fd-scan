<?php
defined('ABSPATH') || exit;
final class SayIn5 {
    public static function defaults(): array {
        return ['enabled'=>false,'look'=>'notebook','format'=>'cards','theme'=>'light','accent'=>'#9d4e39','photos'=>true,'email_enabled'=>false,'delay_days'=>7];
    }
    public static function settings(): array { return array_merge(self::defaults(), (array)get_option('sayin5_settings', [])); }
    public static function looks(): array { return ['notebook'=>'Notebook','clean'=>'Clean','outline'=>'Outline','soft'=>'Soft','editorial'=>'Editorial','underline'=>'Underline','ink'=>'Ink','slide'=>'Slide','rounded'=>'Rounded','spotlight'=>'Spotlight']; }
    public static function activate(): void { add_option('sayin5_settings',self::defaults(),'','no'); self::key(); }
    public static function key(): string {
        $k=get_option('sayin5_media_key');
        if (!is_string($k) || strlen($k)!==64) { add_option('sayin5_media_key',bin2hex(random_bytes(32)),'','no'); $k=get_option('sayin5_media_key'); }
        return (string)$k;
    }
    public static function boot(): void {
        SayIn5_Media::boot(); SayIn5_Reviews::boot(); SayIn5_Email::boot();
        if (is_admin()) SayIn5_Admin::boot();
        add_action('wp_enqueue_scripts', [self::class,'assets']);
        add_filter('woocommerce_product_tabs', [self::class,'tabs'],99);
        add_filter('woocommerce_my_account_my_orders_actions',[SayIn5_Reviews::class,'order_actions'],10,2);
    }
    public static function assets(): void { if (function_exists('is_product') && is_product() && self::settings()['enabled']) self::enqueue(); }
    public static function enqueue(): void { wp_enqueue_style('sayin5',SAYIN5_URL.'assets/style.css',[],SAYIN5_VERSION); wp_enqueue_script('sayin5',SAYIN5_URL.'assets/app.js',[],SAYIN5_VERSION,true); }
    public static function tabs(array $tabs): array {
        if (self::settings()['enabled'] && isset($tabs['reviews'])) $tabs['reviews']['callback']=[self::class,'product_reviews'];
        return $tabs;
    }
    public static function product_reviews(): void {
        global $product;
        if (!$product) return;
        $page=max(1,absint($_GET['s5page']??1));
        $q=['post_id'=>$product->get_id(),'type'=>'review','status'=>'approve','number'=>12,'offset'=>($page-1)*12,'orderby'=>'comment_date_gmt','order'=>'DESC'];
        $reviews=get_comments($q);
        echo '<div class="s5-public"><h2>'.esc_html__('Customer reviews','sayin5-simple-product-reviews').'</h2>';
        self::cards($reviews);
        if (!$reviews) echo '<p>'.esc_html__('No reviews yet. Your experience could help the next customer.','sayin5-simple-product-reviews').'</p>';
        $count=(int)get_comments(['post_id'=>$product->get_id(),'type'=>'review','status'=>'approve','count'=>true]);
        if ($count>12) echo '<nav aria-label="Review pages">'.wp_kses_post(paginate_links(['base'=>add_query_arg('s5page','%#%'),'format'=>'','current'=>$page,'total'=>(int)ceil($count/12)])).'</nav>';
        echo '<p class="s5-help">'.esc_html__('To review a purchase, use your review invitation or the review link in My Account → Orders.','sayin5-simple-product-reviews').'</p></div>';
    }
    public static function cards(array $reviews, bool $sample=false): void {
        $s=self::settings();$classes='s5-cards s5-look-'.$s['look'].' s5-format-'.$s['format'].' s5-theme-'.$s['theme'];
        echo '<div class="'.esc_attr($classes).'" style="--s5-accent:'.esc_attr($s['accent']).'" data-s5-cards>';
        foreach ($reviews as $i=>$c) {
            $rating=$sample?5:(int)get_comment_meta($c->comment_ID,'rating',true);
            $name=$sample?'Alex M.':$c->comment_author;
            $text=$sample?'Simple, thoughtful, and exactly what I needed.':$c->comment_content;
            $hidden=$s['format']==='slider'&&$i>0?' hidden':'';
            echo '<article class="s5-card"'.($hidden?' hidden':'').'>';
            if ($rating>0) echo '<div class="s5-stars" aria-label="'.esc_attr($rating.' out of 5 stars').'">'.esc_html(str_repeat('★',$rating)).'</div>';
            if ($text!=='') echo '<p class="s5-quote">'.nl2br(esc_html($text)).'</p>';
            if (!$sample) {
                $photos=get_comment_meta($c->comment_ID,'_sayin5_photos',true);$photos=is_array($photos)?$photos:[];
                if ($photos) { echo '<div class="s5-photos">';foreach ($photos as $n=>$photo) echo '<a href="'.esc_url(SayIn5_Media::url($c->comment_ID,$n)).'" target="_blank" rel="noopener"><img src="'.esc_url(SayIn5_Media::url($c->comment_ID,$n)).'" loading="lazy" alt="Customer photo '.esc_attr($n+1).'" width="120" height="100"></a>';echo '</div>'; }
            }
            echo '<footer><strong>'.esc_html($name).'</strong>';
            if (!$sample && get_comment_meta($c->comment_ID,'verified',true)) echo ' <span class="s5-help">'.esc_html__('Verified purchase','sayin5-simple-product-reviews').'</span>';
            echo '</footer></article>';
        }
        if ($s['format']==='slider' && count($reviews)>1) echo '<div class="s5-slider"><button type="button" data-s5-prev aria-label="Previous review">←</button><span data-s5-position>1 / '.count($reviews).'</span><button type="button" data-s5-next aria-label="Next review">→</button></div>';
        echo '</div>';
    }
    public static function lock(int $order): bool {
        $key='sayin5_lock_'.$order;
        if (add_option($key,time(),'','no')) return true;
        $old=(int)get_option($key);
        if ($old && $old<time()-180) {
            global $wpdb;
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name=%s AND option_value=%s",$key,(string)$old));
            wp_cache_delete($key,'options');
            return add_option($key,time(),'','no');
        }
        return false;
    }
    public static function unlock(int $order): void { delete_option('sayin5_lock_'.$order); }
}
