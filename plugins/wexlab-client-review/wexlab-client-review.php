<?php
/**
 * Plugin Name: Wexlab Client Review
 * Plugin URI: https://wpexpertlab.com/wordpress-plugins/
 * Description: Let invited clients review WordPress page changes, leave comments, approve individual changes, and request revisions without WordPress access.
 * Version: 1.0.1
 * Requires at least: 6.2
 * Author: WP Expert Lab
 * Author URI: https://wpexpertlab.com/
 * License: GPL-2.0-or-later
 * Text Domain: wexlab-client-review
 */

if ( ! defined( 'ABSPATH' ) ) exit;

define( 'WEXLAB_CR_VERSION', '1.0.1' );
define( 'WEXLAB_CR_FILE', __FILE__ );

register_activation_hook( __FILE__, 'wexlab_cr_activate' );
function wexlab_cr_activate() {
    global $wpdb;
    $charset = $wpdb->get_charset_collate();
    $table = $wpdb->prefix . 'wexlab_cr_reviews';
    $sql = "CREATE TABLE $table (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        client_name varchar(190) NOT NULL,
        client_email varchar(190) NOT NULL,
        page_url text NOT NULL,
        token varchar(64) NOT NULL,
        status varchar(30) NOT NULL DEFAULT 'awaiting_client',
        cycle int(11) unsigned NOT NULL DEFAULT 1,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY token (token),
        KEY client_email (client_email),
        KEY status (status)
    ) $charset;
    CREATE TABLE {$wpdb->prefix}wexlab_cr_comments (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        review_id bigint(20) unsigned NOT NULL,
        cycle int(11) unsigned NOT NULL DEFAULT 1,
        author varchar(190) NOT NULL,
        author_type varchar(20) NOT NULL DEFAULT 'client',
        comment_text text NOT NULL,
        x decimal(8,3) DEFAULT NULL,
        y decimal(8,3) DEFAULT NULL,
        status varchar(30) NOT NULL DEFAULT 'open',
        parent_id bigint(20) unsigned NOT NULL DEFAULT 0,
        target_selector text DEFAULT NULL,
        target_label varchar(255) DEFAULT NULL,
        created_at datetime NOT NULL,
        updated_at datetime NOT NULL,
        PRIMARY KEY (id),
        KEY review_id (review_id),
        KEY cycle (cycle),
        KEY status (status)
    ) $charset;";
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);
    update_option('wexlab_cr_db_version', WEXLAB_CR_VERSION);
}

add_action('plugins_loaded', function(){
    if ( get_option('wexlab_cr_db_version') !== WEXLAB_CR_VERSION ) {
        wexlab_cr_activate();
    }
});

add_action('admin_menu', function(){
    add_menu_page('Wexlab Client Review','Client Review','manage_options','wexlab-client-review','wexlab_cr_admin','dashicons-visibility',58);
    add_submenu_page('wexlab-client-review','Add Review','Add Review','manage_options','wexlab-client-review-add','wexlab_cr_add');
});

function wexlab_cr_table($which='reviews') {
    global $wpdb;
    return $wpdb->prefix . 'wexlab_cr_' . $which;
}

function wexlab_cr_admin_notice($msg,$type='success'){
    echo '<div class="notice notice-'.esc_attr($type).' is-dismissible"><p>'.esc_html($msg).'</p></div>';
}

function wexlab_cr_admin(){
    if ( ! current_user_can('manage_options') ) return;
    global $wpdb;
    $reviews = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY updated_at DESC LIMIT 100", wexlab_cr_table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin list always needs fresh data.
    ?>
    <div class="wrap wexlab-cr-admin">
      <h1>Wexlab Client Review <a class="page-title-action" href="<?php echo esc_url(admin_url('admin.php?page=wexlab-client-review-add')); ?>">Add Review</a></h1>
      <p>Manage client feedback, progress and individual approvals.</p>
      <table class="widefat striped">
        <thead><tr><th>Client</th><th>Page</th><th>Cycle</th><th>Status</th><th>Progress</th><th>Action</th></tr></thead>
        <tbody>
        <?php if(!$reviews): ?><tr><td colspan="6">No review requests yet.</td></tr><?php endif; ?>
        <?php foreach($reviews as $r):
            $rows=$wpdb->get_results($wpdb->prepare("SELECT status,parent_id FROM %i WHERE review_id=%d AND cycle=%d ORDER BY id ASC", wexlab_cr_table('comments'), $r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin list always needs fresh data.
            $root=array_filter($rows,function($c){return (int)$c->parent_id===0;});
            $total=count($root); $approved=0; $ready=0; $changes=0; $pending=0;
            foreach($root as $c){
                $st=$c->status==='completed'?'ready_for_review':$c->status;
                if($st==='approved')$approved++; elseif($st==='ready_for_review')$ready++; elseif($st==='changes_requested')$changes++; else $pending++;
            }
            $url=add_query_arg(array('wexlab_review'=>$r->token,'wexlab_admin_preview'=>1), home_url('/'));
        ?>
          <tr>
            <td><strong><?php echo esc_html($r->client_name); ?></strong><br><small><?php echo esc_html($r->client_email); ?></small></td>
            <td><a href="<?php echo esc_url($r->page_url); ?>" target="_blank" rel="noopener"><?php echo esc_html($r->page_url); ?></a></td>
            <td><?php echo (int)$r->cycle; ?></td>
            <td><?php echo esc_html(ucwords(str_replace('_',' ',$r->status))); ?></td>
            <td><?php echo (int)$approved; ?>/<?php echo (int)$total; ?> approved<br><small><?php echo (int)$ready; ?> ready · <?php echo (int)$changes; ?> changes · <?php echo (int)$pending; ?> pending</small></td>
            <td><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=wexlab-client-review&review_id='.$r->id)); ?>">Manage</a>
                <a class="button" href="<?php echo esc_url($url); ?>" target="_blank" rel="noopener">Open Review</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php
      // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, selects which review to display; no state change.
      if ( isset( $_GET['review_id'] ) ) wexlab_cr_manage( (int) $_GET['review_id'] );
      ?>
    </div>
    <?php
}

function wexlab_cr_status_label($status){
    $status=$status==='completed'?'ready_for_review':$status;
    return ucwords(str_replace('_',' ',$status));
}

function wexlab_cr_status_class($status){
    $status=$status==='completed'?'ready_for_review':$status;
    return sanitize_html_class($status);
}

function wexlab_cr_add(){
    if ( ! current_user_can('manage_options') ) return;
    if(isset($_POST['wexlab_cr_add'])){
        check_admin_referer('wexlab_cr_add');
        $name=sanitize_text_field(wp_unslash($_POST['client_name']??''));
        $email=sanitize_email(wp_unslash($_POST['client_email']??''));
        $url=esc_url_raw(wp_unslash($_POST['page_url']??''));
        if(!$name || !is_email($email) || !$url){ wexlab_cr_admin_notice('Please enter a client name, valid email and page URL.','error'); }
        else {
            global $wpdb;
            $token=wp_generate_password(48,false,false);
            $now=current_time('mysql');
            $wpdb->insert(wexlab_cr_table(),array('client_name'=>$name,'client_email'=>$email,'page_url'=>$url,'token'=>$token,'status'=>'awaiting_client','cycle'=>1,'created_at'=>$now,'updated_at'=>$now),array('%s','%s','%s','%s','%s','%d','%s','%s'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
            $link=add_query_arg(array('wexlab_review'=>$token), $url);
            $subject='Your website is ready for review';
            $body="Hi {$name},\n\nYour website is ready for review.\n\nReview your changes here:\n{$link}\n\nYou can leave comments, approve completed changes, or request changes.\n\nThanks";
            $sent=wp_mail($email,$subject,$body,array('Content-Type: text/plain; charset=UTF-8'));
            wexlab_cr_admin_notice($sent ? 'Review created and email sent to the client.' : 'Review created, but the email could not be sent. Check the site mail/SMTP configuration.','success');
        }
    }
    ?>
    <div class="wrap"><h1>Add Client Review</h1>
    <form method="post">
      <?php wp_nonce_field('wexlab_cr_add'); ?>
      <table class="form-table">
        <tr><th><label for="client_name">Client name</label></th><td><input class="regular-text" name="client_name" id="client_name" required></td></tr>
        <tr><th><label for="client_email">Client email</label></th><td><input type="email" class="regular-text" name="client_email" id="client_email" required></td></tr>
        <tr><th><label for="page_url">Page URL</label></th><td><input type="url" class="large-text" name="page_url" id="page_url" placeholder="https://example.com/about/" required></td></tr>
      </table>
      <p><button class="button button-primary" name="wexlab_cr_add" value="1">Send Review Request</button></p>
    </form></div>
    <?php
}

function wexlab_cr_manage($id){
    global $wpdb;
    $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", wexlab_cr_table(), $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin action needs fresh data.
    if(!$r) return;

    if(isset($_POST['wexlab_cr_delete'])){
        check_admin_referer('wexlab_cr_delete_'.$id);
        $wpdb->delete(wexlab_cr_table('comments'),array('review_id'=>$id),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        $deleted=$wpdb->delete(wexlab_cr_table(),array('id'=>$id),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        if($deleted){ wexlab_cr_admin_notice('Review deleted successfully.'); echo '</div>'; return; }
        wexlab_cr_admin_notice('Could not delete this review.','error');
        $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", wexlab_cr_table(), $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin action needs fresh data.
        if(!$r) return;
    }

    if(isset($_POST['wexlab_cr_mark_comment'])){
        check_admin_referer('wexlab_cr_manage_'.$id);
        $cid=absint($_POST['comment_id']??0);
        $status=sanitize_key($_POST['comment_status']??'');
        $allowed=array('open','in_progress','ready_for_review');
        if(in_array($status,$allowed,true)){
            $wpdb->update(wexlab_cr_table('comments'),array('status'=>$status,'updated_at'=>current_time('mysql')),array('id'=>$cid,'review_id'=>$id,'cycle'=>$r->cycle),array('%s','%s'),array('%d','%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
            $wpdb->update(wexlab_cr_table(),array('status'=>'changes_requested','updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%s'),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
            wexlab_cr_admin_notice('Comment status updated.');
        }
    }

    if(isset($_POST['wexlab_cr_resend'])){
        check_admin_referer('wexlab_cr_manage_'.$id);
        $link=add_query_arg(array('wexlab_review'=>$r->token),$r->page_url);
        $sent=wp_mail($r->client_email,'Your website review is ready',"Hi {$r->client_name},\n\nYour website review is ready:\n{$link}\n\nPlease review each ready item and approve or request changes.\n\nThanks",array('Content-Type: text/plain; charset=UTF-8'));
        wexlab_cr_admin_notice($sent?'Review email sent.':'Email could not be sent. Check the site mail/SMTP configuration.',$sent?'success':'error');
    }

    if(isset($_POST['wexlab_cr_request'])){
        check_admin_referer('wexlab_cr_manage_'.$id);
        $ready=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE review_id=%d AND cycle=%d AND parent_id=0 AND status='ready_for_review'", wexlab_cr_table('comments'),$id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin action needs fresh data.
        if($ready<1){
            wexlab_cr_admin_notice('Mark at least one comment as Ready for Review before sending the client a review request.','error');
        } else {
            $wpdb->update(wexlab_cr_table(),array('status'=>'awaiting_client','updated_at'=>current_time('mysql')),array('id'=>$id),array('%s','%s'),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
            $link=add_query_arg(array('wexlab_review'=>$r->token),$r->page_url);
            $subject='Your website changes are ready for review';
            $body="Hi {$r->client_name},\n\nYour website changes are ready for review.\n\n{$ready} item(s) are ready for you to review:\n{$link}\n\nPlease approve the items you are happy with or request changes on individual items.\n\nThanks";
            $sent=wp_mail($r->client_email,$subject,$body,array('Content-Type: text/plain; charset=UTF-8'));
            wexlab_cr_admin_notice($sent?'Client review request sent.':'Review updated, but email could not be sent. Check the site mail/SMTP configuration.',$sent?'success':'error');
            $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d", wexlab_cr_table(), $id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin action needs fresh data.
        }
    }

    $comments=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE review_id=%d AND cycle=%d AND parent_id=0 ORDER BY id ASC", wexlab_cr_table('comments'),$id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin list always needs fresh data.
    $total=count($comments); $approved=$ready=$changes=$inprogress=$pending=0;
    foreach($comments as $c){
        $st=$c->status==='completed'?'ready_for_review':$c->status;
        if($st==='approved')$approved++; elseif($st==='ready_for_review')$ready++; elseif($st==='changes_requested')$changes++; elseif($st==='in_progress')$inprogress++; else $pending++;
    }
    ?>
    <div class="wexlab-cr-manage" style="margin-top:24px">
      <h2><?php echo esc_html($r->client_name); ?> — Review Cycle <?php echo (int)$r->cycle; ?></h2>
      <p><strong>Page:</strong> <a target="_blank" rel="noopener" href="<?php echo esc_url($r->page_url); ?>"><?php echo esc_html($r->page_url); ?></a></p>
      <div class="wexlab-cr-stats" style="display:flex;gap:10px;flex-wrap:wrap;margin:15px 0">
        <span class="button">Total: <?php echo (int)$total; ?></span><span class="button">Approved: <?php echo (int)$approved; ?></span><span class="button">Ready: <?php echo (int)$ready; ?></span><span class="button">In Progress: <?php echo (int)$inprogress; ?></span><span class="button">Changes: <?php echo (int)$changes; ?></span><span class="button">Pending: <?php echo (int)$pending; ?></span>
      </div>
      <form method="post" style="display:inline"><?php wp_nonce_field('wexlab_cr_manage_'.$id); ?><button class="button" name="wexlab_cr_resend" value="1">Resend Client Email</button></form>
      <form method="post" style="display:inline;margin-left:8px"><?php wp_nonce_field('wexlab_cr_manage_'.$id); ?><button class="button button-primary" name="wexlab_cr_request" value="1">Request Client Review</button></form>
      <form method="post" style="display:inline;margin-left:8px" onsubmit="return confirm('Delete this review and all of its comments? This cannot be undone.');"><?php wp_nonce_field('wexlab_cr_delete_'.$id); ?><button class="button" name="wexlab_cr_delete" value="1" style="color:#b32d2e;border-color:#b32d2e">Delete Review</button></form>

      <div style="margin-top:20px">
      <?php if(!$comments): ?><div class="notice notice-info inline"><p>No client comments yet.</p></div><?php endif; ?>
      <?php foreach($comments as $c):
          $status=$c->status==='completed'?'ready_for_review':$c->status;
          $view_args=array('wexlab_review'=>$r->token,'wexlab_focus'=>(int)$c->id);
          if(current_user_can('manage_options')) $view_args['wexlab_admin_preview']=1;
          $view=add_query_arg($view_args,$r->page_url);
          $replies=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE review_id=%d AND parent_id=%d ORDER BY id ASC", wexlab_cr_table('comments'),$id,$c->id)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, admin list always needs fresh data.
      ?>
        <div style="border:1px solid #dcdcde;border-radius:10px;padding:16px;margin:12px 0;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.04)">
          <div style="display:flex;justify-content:space-between;gap:10px;align-items:flex-start;flex-wrap:wrap">
            <div><strong>#<?php echo (int)$c->id; ?></strong> <span style="display:inline-block;margin-left:6px;padding:3px 8px;border-radius:999px;background:#f0f0f1;font-size:11px;font-weight:700;text-transform:uppercase"><?php echo esc_html(wexlab_cr_status_label($status)); ?></span></div>
            <a class="button button-small" target="_blank" rel="noopener" href="<?php echo esc_url($view); ?>">View on Page</a>
          </div>
          <p style="margin:10px 0 5px"><strong>Client:</strong> <?php echo esc_html($c->comment_text); ?></p>
          <?php if(!empty($c->target_label)): ?><p style="margin:5px 0;color:#646970"><strong>Location:</strong> <?php echo esc_html($c->target_label); ?></p><?php endif; ?>
          <?php if($c->x!==null || $c->y!==null): ?><small style="color:#646970">Approx. page position: <?php echo esc_html($c->x); ?>%, <?php echo esc_html($c->y); ?>%</small><?php endif; ?>
          <?php foreach($replies as $reply): ?><div style="margin:12px 0 0 20px;padding:10px 12px;border-left:3px solid #8cc63e;background:#f6f7f7"><strong><?php echo esc_html($reply->author); ?>:</strong> <?php echo nl2br(esc_html($reply->comment_text)); ?></div><?php endforeach; ?>
          <?php if($status!=='approved'): ?>
          <div style="margin-top:12px;display:flex;gap:7px;flex-wrap:wrap">
            <?php if($status==='open' || $status==='changes_requested'): ?><form method="post" style="display:inline"><?php wp_nonce_field('wexlab_cr_manage_'.$id); ?><input type="hidden" name="comment_id" value="<?php echo (int)$c->id; ?>"><input type="hidden" name="comment_status" value="in_progress"><button class="button" name="wexlab_cr_mark_comment" value="1">In Progress</button></form><?php endif; ?>
            <?php if($status==='in_progress' || $status==='open' || $status==='changes_requested'): ?><form method="post" style="display:inline"><?php wp_nonce_field('wexlab_cr_manage_'.$id); ?><input type="hidden" name="comment_id" value="<?php echo (int)$c->id; ?>"><input type="hidden" name="comment_status" value="ready_for_review"><button class="button button-primary" name="wexlab_cr_mark_comment" value="1">Ready for Review</button></form><?php endif; ?>
          </div>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
      </div>
    </div>
    <?php
}

add_action('init', function(){
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only link opened by a logged-out client from an emailed URL; a nonce cannot be required here. The token itself is the secret and is matched against the database below.
    if ( empty($_GET['wexlab_review']) ) return;

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- see note above; read-only.
    $token = sanitize_text_field(wp_unslash($_GET['wexlab_review']));
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only, gated by current_user_can( 'manage_options' ).
    $is_developer_preview = ! empty($_GET['wexlab_admin_preview']) && current_user_can('manage_options');

    global $wpdb;
    $r = $wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE token=%s", wexlab_cr_table(), $token)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, token lookup needs fresh data.
    if ( ! $r ) return;

    // Developer preview is only available to administrators/managers. Client review
    // links remain available to logged-out clients and never expose admin controls.
    add_action('wp_enqueue_scripts','wexlab_cr_enqueue');
    add_action('wp_footer',function() use ($r, $is_developer_preview){
        wexlab_cr_frontend($r, $is_developer_preview ? 'developer' : 'client');
    });
});

function wexlab_cr_enqueue(){
    wp_enqueue_style('wexlab-cr',plugins_url('assets/review.css',__FILE__),array(),WEXLAB_CR_VERSION);
    wp_enqueue_script('wexlab-cr',plugins_url('assets/review.js',__FILE__),array(),WEXLAB_CR_VERSION,true);
    wp_localize_script('wexlab-cr','WexlabCR',array(
        'ajax'=>admin_url('admin-ajax.php'),
        'nonce'=>wp_create_nonce('wexlab_cr_front')
    ));
}

function wexlab_cr_frontend($r, $mode='client'){
    global $wpdb;
    $comments=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE review_id=%d AND cycle=%d ORDER BY id ASC", wexlab_cr_table('comments'),$r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, front-end list always needs fresh data.
    $root=array_values(array_filter($comments,function($c){return (int)$c->parent_id===0;}));
    $approved=$ready=$pending=$changes=$inprogress=0;
    foreach($root as $c){
        $st=$c->status==='completed'?'ready_for_review':$c->status;
        if($st==='approved')$approved++;
        elseif($st==='ready_for_review')$ready++;
        elseif($st==='changes_requested')$changes++;
        elseif($st==='in_progress')$inprogress++;
        else $pending++;
    }

    if($mode==='developer'){
        $manage_url=admin_url('admin.php?page=wexlab-client-review&review_id='.(int)$r->id);
        ?>
        <div id="wexlab-cr-devbar" role="status">
            <div class="wexlab-cr-dev-title"><strong>Wexlab Client Review</strong><span>Developer Preview</span></div>
            <div class="wexlab-cr-dev-stats">
                <span><?php echo (int)$approved; ?> approved</span>
                <span><?php echo (int)$ready; ?> ready</span>
                <span><?php echo (int)$inprogress; ?> in progress</span>
                <span><?php echo (int)$changes; ?> changes requested</span>
                <span><?php echo (int)$pending; ?> pending</span>
            </div>
            <div><a class="wexlab-cr-dev-button" href="<?php echo esc_url($manage_url); ?>">Back to Review</a></div>
        </div>
        <div id="wexlab-cr-dev-toast" aria-live="polite">Developer preview — manage client feedback from this review panel or WordPress Dashboard.</div>
        <div id="wexlab-cr-dev-panel" aria-label="Developer review comments">
          <div class="wexlab-cr-dev-panel-head"><strong>Client Feedback</strong><button type="button" id="wexlab-cr-dev-close" aria-label="Close">×</button></div>
          <div id="wexlab-cr-dev-comments"></div>
        </div>
        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only UI param (which comment to scroll to); gated by manage_options for this developer-preview branch.
        $wexlab_cr_focus = absint( $_GET['wexlab_focus'] ?? 0 );

        $wexlab_cr_dev_data = 'window.WexlabReview=' . wp_json_encode( array(
            'mode'=>'developer',
            'reviewId'=>(int)$r->id,
            'cycle'=>(int)$r->cycle,
            'token'=>$r->token,
            'client'=>$r->client_name,
            'pageUrl'=>$r->page_url,
            'focus'=>$wexlab_cr_focus,
            'autoOpen'=>$wexlab_cr_focus>0,
            'comments'=>array_map(function($c){return array(
                'id'=>(int)$c->id,'text'=>$c->comment_text,'x'=>$c->x,'y'=>$c->y,
                'status'=>$c->status,'author'=>$c->author,'parent'=>(int)$c->parent_id,
                'selector'=>$c->target_selector,'label'=>$c->target_label
            );},$comments)
        ) ) . ';';

        if ( ! wp_script_is( 'wexlab-cr', 'enqueued' ) ) {
            wexlab_cr_enqueue();
        }
        wp_add_inline_script( 'wexlab-cr', $wexlab_cr_dev_data, 'before' );
        ?>
        <?php
        return;
    }
    ?>
    <div id="wexlab-cr-bar">
      <div><strong>Wexlab Client Review</strong><span id="wexlab-cr-summary"><?php echo count($root); ?> comments</span></div>
      <div class="wexlab-cr-progress"><span id="wexlab-cr-progress-text"><?php echo (int)$approved; ?> approved · <?php echo (int)$ready; ?> ready · <?php echo (int)$inprogress; ?> in progress · <?php echo (int)$changes; ?> changes requested · <?php echo (int)$pending; ?> pending</span></div>
      <div class="wexlab-cr-actions">
        <button type="button" id="wexlab-cr-review" style="display:<?php echo $ready>0 ? 'inline-block' : 'none'; ?>">Review Changes<?php echo $ready>0 ? ' ('.(int)$ready.')' : ''; ?></button>
        <button type="button" id="wexlab-cr-add">💬 Add Comment</button>
        <button type="button" id="wexlab-cr-submit">Submit Changes</button>
        <button type="button" id="wexlab-cr-exit">Exit Review</button>
      </div>
    </div>
    <div id="wexlab-cr-panel" aria-label="Client review comments">
      <div class="wexlab-cr-panel-head"><strong>Review Items</strong><button id="wexlab-cr-close" type="button" aria-label="Close">×</button></div>
      <div id="wexlab-cr-comments"></div>
    </div>
    <div id="wexlab-cr-toast" aria-live="polite"></div>
    <?php
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only UI param (which comment to scroll to); no state change and no access decision depends on it.
    $wexlab_cr_focus = absint( $_GET['wexlab_focus'] ?? 0 );

    $wexlab_cr_client_data = 'window.WexlabReview=' . wp_json_encode( array(
        'mode'=>'client',
        'reviewId'=>(int)$r->id,'cycle'=>(int)$r->cycle,'token'=>$r->token,'client'=>$r->client_name,'pageUrl'=>$r->page_url,
        'focus'=>$wexlab_cr_focus,
        'autoOpen'=>($ready>0),
        'initialReady'=>(int)$ready,
        'comments'=>array_map(function($c){return array(
            'id'=>(int)$c->id,'text'=>$c->comment_text,'x'=>$c->x,'y'=>$c->y,
            'status'=>$c->status,'author'=>$c->author,'parent'=>(int)$c->parent_id,
            'selector'=>$c->target_selector,'label'=>$c->target_label
        );},$comments)
    ) ) . ';';

    if ( ! wp_script_is( 'wexlab-cr', 'enqueued' ) ) {
        wexlab_cr_enqueue();
    }
    wp_add_inline_script( 'wexlab-cr', $wexlab_cr_client_data, 'before' );
    ?>
    <?php
}

function wexlab_cr_ajax(){
    check_ajax_referer('wexlab_cr_front','nonce');
    global $wpdb;
    $token=sanitize_text_field(wp_unslash($_POST['token']??''));
    $r=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE token=%s", wexlab_cr_table(),$token)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, token lookup needs fresh data.
    if(!$r) wp_send_json_error(array('message'=>'Invalid review link.'),403);
    $action=sanitize_key($_POST['review_action']??'');
    $now=current_time('mysql');

    if($action==='add_comment'){
        $text=sanitize_textarea_field(wp_unslash($_POST['text']??''));
        $x=isset($_POST['x']) ? max(0,min(100,(float)$_POST['x'])) : null;
        $y=isset($_POST['y']) ? max(0,min(100,(float)$_POST['y'])) : null;
        $selector=sanitize_text_field(wp_unslash($_POST['selector']??''));
        $label=sanitize_text_field(wp_unslash($_POST['label']??''));
        if(!$text) wp_send_json_error(array('message'=>'Please enter a comment.'),400);
        $data=array('review_id'=>$r->id,'cycle'=>$r->cycle,'author'=>$r->client_name,'author_type'=>'client','comment_text'=>$text,'x'=>$x,'y'=>$y,'status'=>'open','parent_id'=>0,'target_selector'=>$selector,'target_label'=>$label,'created_at'=>$now,'updated_at'=>$now);
        $formats=array('%d','%d','%s','%s','%s','%f','%f','%s','%d','%s','%s','%s','%s');
        $inserted=$wpdb->insert(wexlab_cr_table('comments'),$data,$formats);  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        if(false === $inserted){ if(defined('WP_DEBUG_LOG') && WP_DEBUG_LOG){ error_log('Wexlab Client Review: comment insert failed: '.$wpdb->last_error); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG_LOG, matches WP core's own debug-logging convention.
            wp_send_json_error(array('message'=>'The comment could not be saved. Please refresh the review page and try again.'),500); }
        $wpdb->update(wexlab_cr_table(),array('status'=>'changes_requested','updated_at'=>$now),array('id'=>$r->id),array('%s','%s'),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        wp_send_json_success(array('message'=>'Comment added.','id'=>$wpdb->insert_id,'x'=>$x,'y'=>$y,'selector'=>$selector,'label'=>$label));
    }

    if($action==='client_decision'){
        $id=absint($_POST['comment_id']??0);
        $decision=sanitize_key($_POST['decision']??'');
        if(!in_array($decision,array('approved','changes_requested'),true)) wp_send_json_error(array('message'=>'Invalid decision.'),400);
        $comment=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND review_id=%d AND cycle=%d AND parent_id=0", wexlab_cr_table('comments'),$id,$r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, needs fresh data.
        if(!$comment) wp_send_json_error(array('message'=>'Comment not found.'),404);
        $current=$comment->status==='completed'?'ready_for_review':$comment->status;
        if($current!=='ready_for_review') wp_send_json_error(array('message'=>'This item is not currently ready for client review.'),400);
        $updated=$wpdb->update(wexlab_cr_table('comments'),array('status'=>$decision,'updated_at'=>$now),array('id'=>$id,'review_id'=>$r->id,'cycle'=>$r->cycle),array('%s','%s'),array('%d','%d','%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        if(false === $updated) wp_send_json_error(array('message'=>'Could not update this review item.'),500);
        $all=$wpdb->get_results($wpdb->prepare("SELECT status FROM %i WHERE review_id=%d AND cycle=%d AND parent_id=0", wexlab_cr_table('comments'),$r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, needs fresh data.
        $all_approved=!empty($all); $has_changes=false;
        foreach($all as $row){
            $st=$row->status==='completed'?'ready_for_review':$row->status;
            if($st!=='approved') $all_approved=false;
            if($st==='changes_requested') $has_changes=true;
        }
        $review_status=$all_approved?'approved':($has_changes?'changes_requested':'awaiting_client');
        $wpdb->update(wexlab_cr_table(),array('status'=>$review_status,'updated_at'=>$now),array('id'=>$r->id),array('%s','%s'),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        wp_send_json_success(array('status'=>$decision,'review_status'=>$review_status));
    }

    if($action==='client_reply'){
        $parent=absint($_POST['comment_id']??0);
        $text=sanitize_textarea_field(wp_unslash($_POST['text']??''));
        if(!$parent || !$text) wp_send_json_error(array('message'=>'Missing comment or text.'),400);
        $parent_comment=$wpdb->get_row($wpdb->prepare("SELECT * FROM %i WHERE id=%d AND review_id=%d AND cycle=%d AND parent_id=0", wexlab_cr_table('comments'),$parent,$r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, needs fresh data.
        if(!$parent_comment) wp_send_json_error(array('message'=>'Original comment not found.'),404);
        $wpdb->update(wexlab_cr_table('comments'),array('status'=>'changes_requested','updated_at'=>$now),array('id'=>$parent,'review_id'=>$r->id,'cycle'=>$r->cycle),array('%s','%s'),array('%d','%d','%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        $inserted=$wpdb->insert(wexlab_cr_table('comments'),array('review_id'=>$r->id,'cycle'=>$r->cycle,'author'=>$r->client_name,'author_type'=>'client','comment_text'=>$text,'status'=>'changes_requested','parent_id'=>$parent,'created_at'=>$now,'updated_at'=>$now),array('%d','%d','%s','%s','%s','%s','%d','%s','%s'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        if(false === $inserted){ if(defined('WP_DEBUG_LOG') && WP_DEBUG_LOG){ error_log('Wexlab Client Review: reply insert failed: '.$wpdb->last_error); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- gated behind WP_DEBUG_LOG, matches WP core's own debug-logging convention.
            wp_send_json_error(array('message'=>'The reply could not be saved. Please refresh the review page and try again.'),500); }
        wp_send_json_success();
    }

    if($action==='get_state'){
        $state_comments=$wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE review_id=%d AND cycle=%d ORDER BY id ASC", wexlab_cr_table('comments'),$r->id,$r->cycle)); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, needs fresh data.
        $roots=array_values(array_filter($state_comments,function($c){return (int)$c->parent_id===0;}));
        $approved=$ready=$inprogress=$changes=$pending=0;
        foreach($roots as $c){
            $st=$c->status==='completed'?'ready_for_review':$c->status;
            if($st==='approved')$approved++; elseif($st==='ready_for_review')$ready++; elseif($st==='changes_requested')$changes++; elseif($st==='in_progress')$inprogress++; else $pending++;
        }
        wp_send_json_success(array(
            'approved'=>$approved,'ready'=>$ready,'inprogress'=>$inprogress,'changes'=>$changes,'pending'=>$pending,
            'comments'=>array_map(function($c){return array(
                'id'=>(int)$c->id,'text'=>$c->comment_text,'x'=>$c->x,'y'=>$c->y,'status'=>$c->status,
                'author'=>$c->author,'parent'=>(int)$c->parent_id,'selector'=>$c->target_selector,'label'=>$c->target_label
            );},$state_comments)
        ));
    }

    if($action==='submit'){
        $wpdb->update(wexlab_cr_table(),array('status'=>'changes_requested','updated_at'=>$now),array('id'=>$r->id),array('%s','%s'),array('%d'));  // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom plugin table; \$wpdb->insert()/update()/delete() already escape via the supplied format arrays.
        wp_send_json_success();
    }

    wp_send_json_error(array('message'=>'Unknown action.'),400);
}
add_action('wp_ajax_nopriv_wexlab_cr','wexlab_cr_ajax');
add_action('wp_ajax_wexlab_cr','wexlab_cr_ajax');

// Individual comment status changes are handled securely in wexlab_cr_manage().
