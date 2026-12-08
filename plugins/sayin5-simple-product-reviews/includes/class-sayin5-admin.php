<?php
defined('ABSPATH') || exit;
final class SayIn5_Admin {
    public static function boot(): void {
        add_action('admin_menu',static function(){add_submenu_page('woocommerce','SayIn5','SayIn5','manage_woocommerce','sayin5',[self::class,'page']);});
        add_action('admin_enqueue_scripts',static function($hook){if (isset($_GET['page'])&&$_GET['page']==='sayin5') SayIn5::enqueue();});
        add_action('admin_post_sayin5_settings',[self::class,'save']);add_action('admin_post_sayin5_test_email',[self::class,'test_email']);add_action('admin_post_sayin5_approve',[self::class,'approve']);
    }
    private static function permit(): void { if (!current_user_can('manage_woocommerce')) wp_die('Not allowed.','',['response'=>403]); }
    private static function back(string $message,string $tab='design'): void { wp_safe_redirect(add_query_arg(['page'=>'sayin5','tab'=>$tab,'message'=>$message],admin_url('admin.php')));exit; }
    public static function save(): void {
        self::permit();check_admin_referer('sayin5_settings');$s=SayIn5::settings();$tab=sanitize_key($_POST['section']??'design');
        if ($tab==='design') {
            $s['enabled']=!empty($_POST['enabled']);$look=sanitize_key($_POST['look']??'');if (isset(SayIn5::looks()[$look])) $s['look']=$look;
            $format=sanitize_key($_POST['format']??'cards');if (in_array($format,['cards','quote','slider'],true)) $s['format']=$format;
            $theme=sanitize_key($_POST['theme']??'light');if (in_array($theme,['light','dark','custom'],true)) $s['theme']=$theme;
            $s['accent']=sanitize_hex_color(wp_unslash($_POST['accent']??''))?:'#9d4e39';$s['photos']=!empty($_POST['photos']);
        } else {
            $want=!empty($_POST['email_enabled']);$tested=(int)get_user_meta(get_current_user_id(),'_sayin5_test_mail',true)>time()-DAY_IN_SECONDS;
            if ($want&&(!$tested||empty($_POST['test_received']))) self::back('Please send a test email, confirm receipt, then enable invitations.','email');
            $s['email_enabled']=$want;$s['delay_days']=min(30,max(1,absint($_POST['delay_days']??7)));
            if (!$want) SayIn5_Email::deactivate();
        }
        update_option('sayin5_settings',$s,false);self::back('Settings saved.',$tab);
    }
    public static function test_email(): void {
        self::permit();check_admin_referer('sayin5_test_email');$user=wp_get_current_user();
        $body='<h2>How was your purchase?</h2><p>This is a SayIn5 test email for '.esc_html(get_bloginfo('name')).'.</p><p>A customer invitation will contain one private link for reviewing the order. No customer has been contacted.</p>';
        $ok=wp_mail($user->user_email,'SayIn5 test — '.wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES),$body,['Content-Type: text/html; charset=UTF-8']);
        if ($ok) update_user_meta($user->ID,'_sayin5_test_mail',time());self::back($ok?'Test accepted by your site mailer. Check your inbox before enabling invitations.':'The site mailer rejected the test. Invitations remain unchanged.','email');
    }
    public static function approve(): void {
        self::permit();check_admin_referer('sayin5_approve');if (!current_user_can('moderate_comments')) wp_die('Not allowed.','',['response'=>403]);$ids=wp_parse_id_list(wp_unslash($_POST['review_ids']??[]));
        foreach(array_slice($ids,0,50) as $id) { $c=get_comment(absint($id));if ($c&&$c->comment_type==='review'&&get_post_type($c->comment_post_ID)==='product') wp_set_comment_status($c->comment_ID,'approve'); }
        self::back('Selected reviews approved.','reviews');
    }
    public static function page(): void {
        if (!current_user_can('manage_woocommerce')) return;
        $s=SayIn5::settings();$tab=sanitize_key($_GET['tab']??'design');if (!in_array($tab,['design','reviews','email'],true)) $tab='design';
        $count=(int)get_comments(['type'=>'review','status'=>'approve','count'=>true,'post_type'=>'product']);
        echo '<div class="wrap s5-admin"><h1>SayIn5</h1><p>Product reviews, made simple. No extra account.</p><nav class="s5-tabs">';
        foreach(['design'=>'1. Design','reviews'=>'2. Reviews','email'=>'3. Email invitations'] as $key=>$label) echo '<a class="'.($tab===$key?'active':'').'" href="'.esc_url(add_query_arg(['page'=>'sayin5','tab'=>$key],admin_url('admin.php'))).'">'.esc_html($label).'</a>';
        echo '</nav>';if (isset($_GET['message'])) echo '<p class="s5-notice" role="status">'.esc_html(sanitize_text_field(wp_unslash($_GET['message']))).'</p>';
        if ($tab==='design') {
            echo '<section class="s5-notebook"><h2>Make it yours</h2><p>'.esc_html($count.' existing approved product reviews found. Your reviews stay in WooCommerce.').'</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';
            wp_nonce_field('sayin5_settings');echo '<input type="hidden" name="action" value="sayin5_settings"><input type="hidden" name="section" value="design"><label>Look<select name="look">';foreach(SayIn5::looks() as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($s['look'],$key,false).'>'.esc_html($label).'</option>';echo '</select></label><label>Format<select name="format">';foreach(['cards'=>'Cards','quote'=>'Quote','slider'=>'Slider'] as $v=>$l) echo '<option value="'.esc_attr($v).'" '.selected($s['format'],$v,false).'>'.esc_html($l).'</option>';echo '</select></label><label>Theme<select name="theme">';foreach(['light'=>'Light','dark'=>'Dark','custom'=>'Custom'] as $v=>$l) echo '<option value="'.esc_attr($v).'" '.selected($s['theme'],$v,false).'>'.esc_html($l).'</option>';echo '</select></label><label>Accent colour<input type="color" name="accent" value="'.esc_attr($s['accent']).'"></label><label class="s5-checkbox"><input type="checkbox" name="photos" value="1" '.checked($s['photos'],true,false).'> Allow optional photos (up to 3 per review)</label>';
            if (!SayIn5_Media::ready()) echo '<p class="s5-notice">Photo processing needs GD or Imagick and OpenSSL on this host. Text and rating reviews still work.</p>';
            echo '<label class="s5-checkbox"><input type="checkbox" name="enabled" value="1" '.checked($s['enabled'],true,false).'> Apply this look to product review tabs</label><button class="s5-button">Save & apply</button></form><h3>Preview</h3>';
            $reviews=get_comments(['type'=>'review','status'=>'approve','post_type'=>'product','number'=>3]);SayIn5::cards($reviews?:[(object)[]],!$reviews);echo '<p class="s5-help">'.(!$reviews?'Sample review — not published.':'Preview uses your existing approved reviews.').' Save to update the preview.</p></section>';
        } elseif ($tab==='reviews') {
            $page=max(1,absint($_GET['s5page']??1));$all=get_comments(['type'=>'review','post_type'=>'product','status'=>'hold','number'=>20,'offset'=>($page-1)*20]);
            echo '<section class="s5-notebook"><h2>Waiting for approval</h2><p>Check reviews fairly, regardless of rating. Use WooCommerce Reviews to reply, mark spam or move a review to trash.</p><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('sayin5_approve');echo '<input type="hidden" name="action" value="sayin5_approve">';
            foreach($all as $c) { echo '<article class="s5-card"><label class="s5-checkbox"><input type="checkbox" name="review_ids[]" value="'.esc_attr($c->comment_ID).'"> '.esc_html($c->comment_author).' · '.esc_html(get_the_title($c->comment_post_ID)).'</label><p>'.esc_html(get_comment_meta($c->comment_ID,'rating',true)?:'No rating').' / 5</p><p>'.nl2br(esc_html($c->comment_content)).'</p><div class="s5-photos">';foreach((is_array($photos=get_comment_meta($c->comment_ID,'_sayin5_photos',true))?$photos:[]) as $i=>$p) echo '<img src="'.esc_url(SayIn5_Media::url($c->comment_ID,$i)).'" alt="Review photo" width="120" height="100">';echo '</div></article>'; }
            if (!$all) echo '<p>No reviews waiting. You’re all caught up.</p>';else echo '<button class="s5-button">Approve selected</button>';echo '</form>';
            $total=(int)get_comments(['type'=>'review','post_type'=>'product','status'=>'hold','count'=>true]);if ($total>20) echo wp_kses_post(paginate_links(['base'=>add_query_arg('s5page','%#%'),'format'=>'','current'=>$page,'total'=>ceil($total/20)]));
            echo '<p><a href="'.esc_url(admin_url('edit.php?post_type=product&page=product-reviews')).'">Open WooCommerce Reviews</a></p></section>';
        } else {
            echo '<section class="s5-notebook"><h2>A gentle invitation</h2><p>One email per completed order. Only future orders with review-email consent are eligible. Existing orders are not emailed automatically.</p><div class="s5-card"><h3>How was your purchase?</h3><p>You can review any item you like. A rating or a few words is enough.</p><span class="s5-button">Review your purchase</span></div><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('sayin5_test_email');echo '<input type="hidden" name="action" value="sayin5_test_email"><button class="button">Send a test to my account email</button></form><hr><form method="post" action="'.esc_url(admin_url('admin-post.php')).'">';wp_nonce_field('sayin5_settings');echo '<input type="hidden" name="action" value="sayin5_settings"><input type="hidden" name="section" value="email"><label>Days after order completion<input type="number" min="1" max="30" name="delay_days" value="'.esc_attr($s['delay_days']).'"></label><label class="s5-checkbox"><input type="checkbox" name="test_received" value="1"> I received the test email and checked the preview.</label><label class="s5-checkbox"><input type="checkbox" name="email_enabled" value="1" '.checked($s['email_enabled'],true,false).'> Enable automatic review invitations for consenting customers</label><button class="s5-button">Save email settings</button></form><p class="s5-help">Delivery uses your existing WordPress mailer. Queue timing depends on your host’s scheduled tasks. No delivery guarantee or external sending service is included.</p></section>';
        }
        echo '</div>';
    }
}
