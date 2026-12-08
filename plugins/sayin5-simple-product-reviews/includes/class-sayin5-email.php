<?php
defined('ABSPATH') || exit;
final class SayIn5_Email {
    public static function boot(): void {
        add_action('woocommerce_order_status_completed',[self::class,'schedule']);
        add_action('sayin5_send_request',[self::class,'send']);
        add_action('woocommerce_init',[self::class,'checkout_field']);
        add_action('woocommerce_after_order_notes',[self::class,'classic_field']);
        add_action('woocommerce_checkout_create_order',[self::class,'classic_save'],10,2);
        add_action('template_redirect',[self::class,'unsubscribe'],0);
    }
    public static function checkout_field(): void {
        if (SayIn5::settings()['email_enabled']&&function_exists('woocommerce_register_additional_checkout_field')) {
            woocommerce_register_additional_checkout_field(['id'=>'sayin5/review-consent','label'=>'Email me once to review this order','location'=>'order','type'=>'checkbox','required'=>false]);
        }
    }
    public static function classic_field($checkout): void {
        if (SayIn5::settings()['email_enabled']) woocommerce_form_field('sayin5_review_consent',['type'=>'checkbox','label'=>'Email me once to review this order','required'=>false],false);
    }
    public static function classic_save($order,$data): void { if (SayIn5::settings()['email_enabled']&&!empty($_POST['sayin5_review_consent'])) $order->update_meta_data('_sayin5_consent','yes'); }
    public static function consent($o): bool { return $o->get_meta('_sayin5_consent')==='yes'||in_array($o->get_meta('_wc_other/sayin5/review-consent'),['1',1,true,'yes'],true); }
    public static function email_key($o): string { return 'sayin5_optout_'.hash_hmac('sha256',strtolower($o->get_billing_email()),SayIn5::key()); }
    public static function schedule($id): void {
        $s=SayIn5::settings();$o=wc_get_order($id);
        if (!$s['email_enabled']||!$o||!self::consent($o)||$o->get_meta('_sayin5_sent')||get_option(self::email_key($o))||!function_exists('as_schedule_single_action')) return;
        $completed=$o->get_date_completed();$when=($completed?$completed->getTimestamp():time())+(int)$s['delay_days']*DAY_IN_SECONDS;
        as_schedule_single_action(max(time()+60,$when),'sayin5_send_request',[(int)$id],'sayin5',true);
    }
    public static function body($order): string {
        $link=SayIn5_Reviews::link($order);
        $unsub=add_query_arg(['sayin5_unsubscribe'=>$order->get_id(),'token'=>hash_hmac('sha256','unsubscribe:'.$order->get_id(),SayIn5::key())],home_url('/'));
        return '<h2>How was your purchase?</h2><p>You can review any item you like. A rating or a few words is enough.</p><p><a href="'.esc_url($link).'">Review your purchase</a></p><p>Thank you,<br>'.esc_html(get_bloginfo('name')).'</p><p><small><a href="'.esc_url($unsub).'">Stop review invitations</a></small></p>';
    }
    public static function send($id): void {
        $o=wc_get_order($id);$s=SayIn5::settings();
        if (!$o||!$o->has_status('completed')||!$s['email_enabled']||!self::consent($o)||$o->get_meta('_sayin5_sent')||get_option(self::email_key($o))) return;
        if (!SayIn5::lock((int)$id)) return;
        try {
            $o=wc_get_order($id);if ($o->get_meta('_sayin5_sent')) return;
            $body=self::body($o);$ok=wp_mail($o->get_billing_email(),'How was your purchase at '.wp_specialchars_decode(get_bloginfo('name'),ENT_QUOTES).'?',$body,['Content-Type: text/html; charset=UTF-8']);
            $o->update_meta_data('_sayin5_mail_status',$ok?'accepted_by_site_mailer':'failed');
            if ($ok) $o->update_meta_data('_sayin5_sent',gmdate('c'));$o->save();
        } finally { SayIn5::unlock((int)$id); }
    }
    public static function unsubscribe(): void {
        if (!isset($_GET['sayin5_unsubscribe'])) return;
        $id=absint($_GET['sayin5_unsubscribe']);$token=sanitize_text_field(wp_unslash($_GET['token']??''));
        if (!hash_equals(hash_hmac('sha256','unsubscribe:'.$id,SayIn5::key()),$token)||!($o=wc_get_order($id))) wp_die('Invalid unsubscribe link.','',['response'=>403]);
        update_option(self::email_key($o),1,false);nocache_headers();wp_die('You will no longer receive SayIn5 review invitations from this store.','Unsubscribed',['response'=>200]);
    }
    public static function deactivate(): void { if (function_exists('as_unschedule_all_actions')) as_unschedule_all_actions('',[],'sayin5'); }
}
