<?php
if(!defined('ABSPATH'))exit;

/* ══════════════════════════════════════════════════════════
   FORM SUBMISSION HANDLER (Elementor-style form widget)

   Handles AJAX POSTs from the frontend `.lnbld-form` (see
   assets/js/frontend.js). Validates required fields, stores
   the submission, sends notification email (with CC/BCC) and
   an optional auto-reply to the submitter.
   ══════════════════════════════════════════════════════════ */

add_action('wp_ajax_lnbld_submit_form','lnbld_handle_form_submission');
add_action('wp_ajax_nopriv_lnbld_submit_form','lnbld_handle_form_submission');

function lnbld_handle_form_submission(){
    $formId=sanitize_text_field(wp_unslash($_POST['form_id']??''));
    $postId=intval($_POST['post_id']??0);
    if(!$formId)wp_send_json_error(['message'=>'Invalid form.']);

    // Verify nonce (created in lnbld_render_form as lnbld_form_{formId})
    $nonce=sanitize_text_field(wp_unslash($_POST['nonce']??''));
    if(!wp_verify_nonce($nonce,'lnbld_form_'.$formId)){
        wp_send_json_error(['message'=>'Security check failed. Please reload the page and try again.']);
    }

    // Load this form's saved configuration (fields, email settings, etc.)
    $cfg=get_transient('lnbld_form_cfg_'.$formId);
    if(!is_array($cfg)){
        wp_send_json_error(['message'=>'Form configuration not found. Please reload the page.']);
    }

    $fieldDefs=is_array($cfg['fieldDefs']??null)?$cfg['fieldDefs']:[];
    // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- raw JSON array, each field sanitized individually below
    $raw=$_POST['data']??[];
    if(!is_array($raw))$raw=[];

    // ── Validate + collect submitted values ──
    $values=[]; // name => sanitized value (for storage/placeholders)
    $byLabel=[]; // label => sanitized value (for {field:Label} placeholders)
    $missing=[];

    foreach($fieldDefs as $i=>$f){
        $type=$f['type']??'text';
        $name=lnbld_field_name($f,$i);
        $label=$f['label']??$name;
        $required=!empty($f['required']);
        $val=$raw[$name]??'';

        if($type==='checkbox'){
            $val=!empty($val)?'Yes':'No';
            if($required&&$val!=='Yes')$missing[]=$label;
        }elseif($type==='hidden'){
            $val=sanitize_text_field(wp_unslash($val));
        }elseif($type==='textarea'){
            $val=sanitize_textarea_field(wp_unslash($val));
            if($required&&trim($val)==='')$missing[]=$label;
        }elseif($type==='email'){
            $val=sanitize_email(wp_unslash($val));
            if($required&&trim($val)==='')$missing[]=$label;
            elseif(trim($val)!==''&&!is_email($val))$missing[]=$label.' (invalid email)';
        }else{
            $val=sanitize_text_field(wp_unslash($val));
            if($required&&trim($val)==='')$missing[]=$label;
        }

        $values[$name]=$val;
        $byLabel[$label]=$val;
        // Also index by field id so {field:f3} works regardless of label changes
        if(!empty($f['id']))$byLabel['__id_'.$f['id']]=$val;
    }

    if(!empty($missing)){
        wp_send_json_error([
            'message'=>($cfg['errorMessage']??'Please fill in all required fields correctly.'),
            'fields'=>$missing,
        ]);
    }

    // ── Store submission ──
    if($cfg['storeSubmissions']??true){
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->insert($wpdb->prefix.'lnbld_form_submissions',[ // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            'form_id'=>$formId,
            'post_id'=>$postId,
            'form_name'=>sanitize_text_field($cfg['name']??'Form'),
            'submission'=>wp_json_encode($values),
            'ip'=>lnbld_get_client_ip(),
            'created_at'=>current_time('mysql'),
        ]);
    }

    // ── Send notification email ──
    if($cfg['emailEnabled']??true){
        lnbld_send_form_email($cfg,$values,$byLabel,$postId);
    }

    // ── Auto-reply to submitter ──
    if(!empty($cfg['autoReplyEnabled'])){
        lnbld_send_form_autoreply($cfg,$values,$byLabel);
    }

    do_action('lnbld_form_submitted',$formId,$values,$cfg);

    wp_send_json_success([
        'message'=>($cfg['successMessage']??'Your message has been sent successfully.'),
        'redirect'=>lnbld_safe_redirect_url($cfg['redirect']??''),
    ]);
}

/* Replace {field:X}, {form_name}, {page_url}, {admin_email} placeholders */
function lnbld_form_placeholders($text,$values,$byLabel,$cfg,$postId=0){
    $text=str_replace('{form_name}',$cfg['name']??'Form',$text);
    $text=str_replace('{admin_email}',get_option('admin_email'),$text);
    $text=str_replace('{page_url}',$postId?get_permalink($postId):home_url('/'),$text);

    // {field:fieldId} or {field:Label}
    $text=preg_replace_callback('/\{field:([^}]+)\}/',function($m) use ($values,$byLabel){
        $key=trim($m[1]);
        if(isset($byLabel['__id_'.$key]))return $byLabel['__id_'.$key];
        if(isset($byLabel[$key]))return $byLabel[$key];
        // try matching a field name like field_xxx
        foreach($values as $name=>$val){
            if($name===$key||$name==='field_'.$key)return $val;
        }
        return '';
    },$text);

    return $text;
}

/* Send the admin notification email (To/CC/BCC/Reply-To/From) */
function lnbld_send_form_email($cfg,$values,$byLabel,$postId){
    // Support multiple comma-separated email addresses
    $toRaw=lnbld_form_placeholders($cfg['emailTo']??'{admin_email}',$values,$byLabel,$cfg,$postId);
    if(trim($toRaw)==='')$toRaw=get_option('admin_email');

    // Validate each address; fall back to admin email if none valid
    $toAddrs=array_filter(array_map('trim',explode(',',$toRaw)),function($e){return is_email($e)||$e==='';});
    if(empty($toAddrs))$toAddrs=[get_option('admin_email')];
    $to=implode(',',$toAddrs);

    $subject=lnbld_form_placeholders($cfg['emailSubject']??'New form submission from {form_name}',$values,$byLabel,$cfg,$postId);

    $headers=['Content-Type: text/html; charset=UTF-8'];

    $cc=trim(lnbld_form_placeholders($cfg['emailCc']??'',$values,$byLabel,$cfg,$postId));
    if($cc!=='')$headers[]='Cc: '.$cc;

    $bcc=trim(lnbld_form_placeholders($cfg['emailBcc']??'',$values,$byLabel,$cfg,$postId));
    if($bcc!=='')$headers[]='Bcc: '.$bcc;

    $replyTo=trim(lnbld_form_placeholders($cfg['emailReplyTo']??'',$values,$byLabel,$cfg,$postId));
    if($replyTo!==''&&is_email($replyTo))$headers[]='Reply-To: '.$replyTo;

    $fromEmail=trim($cfg['emailFrom']??'');
    if($fromEmail!==''&&is_email($fromEmail)){
        $fromName=get_bloginfo('name');
        $headers[]='From: '.$fromName.' <'.$fromEmail.'>';
    }

    // Build HTML table of submitted values
    $formName=esc_html($cfg['title']??'Form Submission');
    $body='<div style="font-family:Arial,sans-serif;font-size:14px;color:#333;max-width:620px">';
    $body.='<h2 style="margin:0 0 16px;color:#111">'.$formName.'</h2>';
    $body.='<table cellpadding="8" cellspacing="0" style="border-collapse:collapse;width:100%">';
    foreach($byLabel as $label=>$val){
        if(strpos($label,'__id_')===0)continue;
        $body.='<tr><td style="border:1px solid #e0e0e0;font-weight:700;background:#f7f7fb;width:160px;vertical-align:top;white-space:nowrap">'.esc_html($label).'</td>'.
               '<td style="border:1px solid #e0e0e0;white-space:pre-wrap">'.nl2br(esc_html($val)).'</td></tr>';
    }
    $body.='</table>';
    $body.='<p style="margin-top:16px;color:#888;font-size:12px">Submitted from: <a href="'.esc_url($postId?get_permalink($postId):home_url('/')).'" style="color:#6C63FF">'.esc_html($postId?get_the_title($postId):home_url('/')).'</a></p>';
    $body.='</div>';

    wp_mail($to,$subject,$body,$headers);
}

/* Send an auto-reply / confirmation email to the person who submitted the form */
function lnbld_send_form_autoreply($cfg,$values,$byLabel){
    $to=trim(lnbld_form_placeholders($cfg['autoReplyTo']??'{field:email}',$values,$byLabel,$cfg));
    if($to===''||!is_email($to))return; // no valid recipient — skip silently

    $subject=lnbld_form_placeholders($cfg['autoReplySubject']??'Thanks for contacting us',$values,$byLabel,$cfg);
    $message=lnbld_form_placeholders($cfg['autoReplyMessage']??'Thank you for reaching out. We will be in touch shortly.',$values,$byLabel,$cfg);

    $headers=['Content-Type: text/html; charset=UTF-8'];
    wp_mail($to,$subject,wpautop(esc_html($message)),$headers);
}

/* Best-effort client IP for submission logging */
function lnbld_get_client_ip(){
    foreach(['HTTP_CLIENT_IP','HTTP_X_FORWARDED_FOR','REMOTE_ADDR'] as $key){
        if(!empty(sanitize_text_field(wp_unslash($_SERVER[$key]??'')))){
            $ip=sanitize_text_field(wp_unslash($_SERVER[$key]??''));
            if(strpos($ip,',')!==false)$ip=trim(explode(',',$ip)[0]);
            if(filter_var($ip,FILTER_VALIDATE_IP))return sanitize_text_field($ip);
        }
    }
    return '';
}
