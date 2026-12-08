<?php
defined('ABSPATH') || exit;
final class SayIn5_Reviews {
    public static function boot(): void {
        add_action('template_redirect',[self::class,'page'],1);
        add_action('rest_api_init',static function () {
            register_rest_route('sayin5/v1','/review',['methods'=>'POST','callback'=>[self::class,'submit'],'permission_callback'=>[self::class,'permission']]);
        });
        add_action('add_meta_boxes',[self::class,'metabox']);
        add_action('admin_post_sayin5_link',[self::class,'create_link']);
    }
    public static function link($order,bool $refresh=false): string {
        $nonce=$order->get_meta('_sayin5_nonce');$expires=(int)$order->get_meta('_sayin5_expires');
        if (!$nonce || $expires<time() || $refresh) { $nonce=bin2hex(random_bytes(16));$expires=time()+30*DAY_IN_SECONDS;$order->update_meta_data('_sayin5_nonce',$nonce);$order->update_meta_data('_sayin5_expires',$expires);$order->save(); }
        $token=hash_hmac('sha256','review:'.$order->get_id().':'.$nonce,SayIn5::key());
        return add_query_arg(['sayin5_review'=>$order->get_id(),'token'=>$token],home_url('/'));
    }
    public static function authorized(int $id,string $token) {
        $o=wc_get_order($id);if (!$o||!$o->has_status('completed')||strlen($token)!==64) return false;
        $nonce=$o->get_meta('_sayin5_nonce');if (!$nonce||(int)$o->get_meta('_sayin5_expires')<time()) return false;
        return hash_equals(hash_hmac('sha256','review:'.$id.':'.$nonce,SayIn5::key()),$token)?$o:false;
    }
    public static function permission(WP_REST_Request $r) {
        return self::authorized(absint($r['order']),sanitize_text_field((string)$r['token']))?true:new WP_Error('sayin5_link','This review link is invalid or expired.',['status'=>403]);
    }
    public static function items($order): array {
        $out=[];foreach ($order->get_items() as $id=>$item) {
            $p=$item->get_product();if (!$p||!$p->get_reviews_allowed()||$item->get_quantity()+$order->get_qty_refunded_for_item($id)<=0) continue;
            $out[$id]=['product'=>$p->get_parent_id()?:$p->get_id(),'name'=>$item->get_name()];
        }return $out;
    }
    public static function default_name($order): string {
        $name=trim($order->get_billing_first_name());if (!$name) return 'Customer';
        return mb_substr($name,0,1).str_repeat('*',min(5,max(2,mb_strlen($name)-1)));
    }
    public static function page(): void {
        if (!isset($_GET['sayin5_review'])) return;
        nocache_headers();header('Referrer-Policy: no-referrer');header('X-Robots-Tag: noindex, nofollow');header('X-Content-Type-Options: nosniff');
        $id=absint($_GET['sayin5_review']);$token=sanitize_text_field(wp_unslash($_GET['token']??''));$order=self::authorized($id,$token);
        if (!$order) { status_header(403);wp_die('This review link is invalid or expired. Please contact the store for a new link.','Review link',['response'=>403]); }
        SayIn5::enqueue();
        ?><!doctype html><html lang="en"><head><meta charset="<?php bloginfo('charset'); ?>"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Review your purchase — <?php echo esc_html(get_bloginfo('name')); ?></title><?php wp_head(); ?></head><body class="s5-collection"><main class="s5-notebook"><p class="s5-brand"><?php echo esc_html(get_bloginfo('name')); ?></p><h1>How was your purchase?</h1><p>Review any item you like. A rating or a few words is enough.</p>
        <form data-s5-form action="<?php echo esc_url(rest_url('sayin5/v1/review')); ?>" method="post" enctype="multipart/form-data"><input type="hidden" name="order" value="<?php echo esc_attr($id); ?>"><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>"><label>Public name or nickname<input name="name" maxlength="60" value="<?php echo esc_attr(self::default_name($order)); ?>" required><small>Your email and delivery details are never displayed.</small></label>
        <?php $submitted=(array)$order->get_meta('_sayin5_submitted');foreach (self::items($order) as $item_id=>$item): ?>
        <fieldset data-s5-item="<?php echo esc_attr($item_id); ?>"><legend><?php echo esc_html($item['name']); ?></legend>
        <?php if (isset($submitted[$item_id])): ?><p>Thank you — your review has been received.</p><?php else: ?>
        <label>Rating <small>optional</small><select data-s5-rating aria-label="Rating for <?php echo esc_attr($item['name']); ?>"><option value="">Skip rating</option><?php for($n=5;$n>=1;$n--) echo '<option value="'.esc_attr($n).'">'.esc_html($n).' '.esc_html(str_repeat('★',$n)).'</option>'; ?></select></label>
        <label>Your experience <small>optional</small><textarea data-s5-text maxlength="5000" rows="3" placeholder="What would you like the next customer to know?"></textarea></label>
        <?php if (SayIn5::settings()['photos']&&SayIn5_Media::ready()): ?><label>Photos <small>optional · up to 3</small><input data-s5-photos type="file" accept="image/jpeg,image/png,image/webp" multiple><span data-s5-photo-status class="s5-help"></span></label><?php endif; ?>
        <small>Leave this item empty to skip it.</small><?php endif; ?></fieldset><?php endforeach; ?>
        <label class="s5-checkbox"><input name="permission" type="checkbox" value="yes" required> I agree to publish my review and any photos with the public name above.</label><button class="s5-button" type="submit">Send my reviews</button><p data-s5-status role="status" aria-live="polite"></p><noscript>Please enable JavaScript to submit your reviews.</noscript></form><p class="s5-help">Reviews appear after the store checks them. Ratings are not changed.</p></main><?php wp_footer(); ?></body></html><?php exit;
    }
    public static function submit(WP_REST_Request $r) {
        $order=self::authorized(absint($r['order']),sanitize_text_field((string)$r['token']));
        if (!$order) return new WP_Error('sayin5_link','Invalid link.',['status'=>403]);
        if ($r['permission']!=='yes') return new WP_Error('sayin5_permission','Please confirm permission to publish.',['status'=>400]);
        $name=sanitize_text_field((string)$r['name']);if (!$name||mb_strlen($name)>60) return new WP_Error('sayin5_name','Enter a public name up to 60 characters.',['status'=>400]);
        $rows=json_decode((string)$r['reviews'],true);
        if (!is_array($rows)||!$rows||count($rows)>50) return new WP_Error('sayin5_rows','Choose at least one item to review (up to 50 per submission).',['status'=>400]);
        if (!SayIn5::lock($order->get_id())) return new WP_Error('sayin5_busy','Your previous submission is still processing. Please wait.',['status'=>409]);
        $created=[];$prepared=[];
        try {
            $order=wc_get_order($order->get_id());$items=self::items($order);$submitted=(array)$order->get_meta('_sayin5_submitted');$valid=[];$seen=[];$files=$r->get_file_params();
            foreach ($rows as $row) {
                if (!is_array($row)) throw new RuntimeException('Invalid review.');
                $id=absint($row['item']??0);$rating=$row['rating']??'';$text=sanitize_textarea_field((string)($row['text']??''));
                if (!isset($items[$id])||isset($seen[$id])) throw new RuntimeException('An item is not eligible for review.');
                $seen[$id]=true;
                if (isset($submitted[$id])) throw new RuntimeException('A review for this item was already received. Refresh this page to continue.');
                if ($rating!==''&&$rating!==null && (!is_numeric($rating)||(int)$rating!=$rating||(int)$rating<1||(int)$rating>5)) throw new RuntimeException('Choose a rating from 1 to 5.');
                if ($text===''&&($rating===''||$rating===null)) throw new RuntimeException('Add a rating or some words for each selected item.');
                if (mb_strlen($text)>5000) throw new RuntimeException('Please keep each review under 5,000 characters.');
                $field=$files['photos_'.$id]??null;$photos=[];
                if ($field&&is_array($field['name'])) {
                    $count=count($field['name']);if ($count>3||!SayIn5::settings()['photos']) throw new RuntimeException('Up to 3 photos per review are supported.');
                    for($i=0;$i<$count;$i++) {
                        if (($field['error'][$i]??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE) continue;
                        $f=[];foreach(['name','type','tmp_name','error','size'] as $key) $f[$key]=$field[$key][$i]??null;
                        $photo=SayIn5_Media::prepare($f);$prepared[]=$photo;$photos[]=$photo;
                    }
                }
                $valid[]=['item'=>$id,'product'=>$items[$id]['product'],'rating'=>$rating,'text'=>$text,'photos'=>$photos];
            }
            foreach($valid as $v) {
                $id=wp_insert_comment(['comment_post_ID'=>$v['product'],'comment_author'=>$name,'comment_author_email'=>$order->get_billing_email(),'comment_content'=>$v['text'],'comment_type'=>'review','comment_approved'=>0,'user_id'=>0,'comment_author_IP'=>'','comment_agent'=>'SayIn5']);
                if (!$id) throw new RuntimeException('The store could not save your review. Please try again.');
                $created[]=$id;
                if ($v['rating']!==''&&$v['rating']!==null) update_comment_meta($id,'rating',(int)$v['rating']);
                update_comment_meta($id,'verified',1);update_comment_meta($id,'_sayin5_order',$order->get_id());update_comment_meta($id,'_sayin5_item',$v['item']);update_comment_meta($id,'_sayin5_photos',$v['photos']);update_comment_meta($id,'_sayin5_permission',gmdate('c'));
                $submitted[$v['item']]=$id;
            }
            $order->update_meta_data('_sayin5_submitted',$submitted);$order->save();
            return new WP_REST_Response(['message'=>'Thank you! Your reviews are waiting for the store to approve them.','received'=>count($created)],201);
        } catch(Throwable $e) {
            foreach($created as $id) wp_delete_comment($id,true);SayIn5_Media::remove($prepared);
            return new WP_Error('sayin5_submit',$e instanceof RuntimeException?$e->getMessage():'The store could not save your review. Please try again.',['status'=>400]);
        } finally { SayIn5::unlock($order->get_id()); }
    }
    public static function order_actions(array $actions,$order): array {
        if ($order->has_status('completed')&&(int)$order->get_customer_id()===get_current_user_id()&&get_current_user_id()) $actions['sayin5']=['url'=>self::link($order),'name'=>'Review purchase'];return $actions;
    }
    public static function metabox(): void {
        $screens=['shop_order'];if (function_exists('wc_get_page_screen_id')) $screens[]=wc_get_page_screen_id('shop-order');
        foreach(array_unique($screens) as $screen) add_meta_box('sayin5-link','SayIn5 review link',[self::class,'box'],$screen,'side');
    }
    public static function box($object): void {
        $order=$object instanceof WP_Post?wc_get_order($object->ID):$object;if (!$order||!$order->has_status('completed')) {echo '<p>Review links are available for completed orders.</p>';return;}
        if ($order->get_meta('_sayin5_nonce')&&(int)$order->get_meta('_sayin5_expires')>time()) echo '<p><input type="text" readonly style="width:100%" aria-label="Review link" value="'.esc_attr(self::link($order)).'"></p>';
        echo '<p><a class="button" href="'.esc_url(wp_nonce_url(admin_url('admin-post.php?action=sayin5_link&order='.$order->get_id()),'sayin5_link_'.$order->get_id())).'">Create / renew review link</a></p>';
    }
    public static function create_link(): void {
        $id=absint($_GET['order']??0);if (!current_user_can('manage_woocommerce')) wp_die('Not allowed.','',['response'=>403]);check_admin_referer('sayin5_link_'.$id);$o=wc_get_order($id);if (!$o||!$o->has_status('completed')) wp_die('This order is not eligible.');self::link($o,true);wp_safe_redirect($o->get_edit_order_url());exit;
    }
}
