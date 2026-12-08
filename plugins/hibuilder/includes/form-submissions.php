<?php
if(!defined('ABSPATH')) exit;

function hibuilder_submissions_table(){
 global $wpdb;
 return $wpdb->prefix.'hibuilder_form_submissions';
}

function hibuilder_install_submissions_table(){
 global $wpdb;
 require_once ABSPATH.'wp-admin/includes/upgrade.php';
 $table = hibuilder_submissions_table();
 $charset = $wpdb->get_charset_collate();
 dbDelta("CREATE TABLE {$table} (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  form_id varchar(191) NOT NULL,
  form_name varchar(191) NOT NULL,
  post_id bigint(20) unsigned NOT NULL DEFAULT 0,
  sender_email varchar(191) NOT NULL DEFAULT '',
  fields longtext NOT NULL,
  status varchar(20) NOT NULL DEFAULT 'unread',
  email_sent tinyint(1) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY form_id (form_id),
  KEY post_id (post_id),
  KEY status (status),
  KEY created_at (created_at)
 ) {$charset};");
 update_option('hibuilder_submissions_db_version', '1', false);
}

add_action('plugins_loaded', function(){
 if((string) get_option('hibuilder_submissions_db_version', '') !== '1') hibuilder_install_submissions_table();
}, 30);

function hibuilder_store_form_submission($post_id, $form_id, $form_name, $field_rows, $sender_email, $email_sent){
 global $wpdb;
 $clean_fields = [];
 foreach($field_rows as $row){
   $clean_fields[] = ['label' => sanitize_text_field($row['label'] ?? ''), 'value' => sanitize_textarea_field($row['value'] ?? '')];
 }
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Submissions are intentionally stored in the plugin's dedicated table.
 return $wpdb->insert(hibuilder_submissions_table(), [
   'form_id' => sanitize_key($form_id),
   'form_name' => sanitize_text_field($form_name),
   'post_id' => absint($post_id),
   'sender_email' => sanitize_email($sender_email),
   'fields' => wp_json_encode($clean_fields),
   'status' => 'unread',
   'email_sent' => $email_sent ? 1 : 0,
   'created_at' => current_time('mysql'),
 ], ['%s','%s','%d','%s','%s','%s','%d','%s']);
}

add_filter('wp_privacy_personal_data_exporters', function($exporters){
 $exporters['hibuilder-form-submissions'] = [
   'exporter_friendly_name' => __('HiBuilder form submissions', 'hibuilder'),
   'callback' => 'hibuilder_export_personal_form_data',
 ];
 return $exporters;
});

function hibuilder_export_personal_form_data($email_address, $page = 1){
 global $wpdb;
 $email_address = sanitize_email($email_address);
 $page = max(1, absint($page));
 $limit = 50;
 if($email_address === '') return ['data' => [], 'done' => true];
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy exports must read matching records from the dedicated submissions table.
 $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE sender_email = %s ORDER BY id ASC LIMIT %d OFFSET %d', hibuilder_submissions_table(), $email_address, $limit, ($page - 1) * $limit));
 $data = [];
 foreach($rows as $row){
   $item_data = [
     ['name' => __('Form', 'hibuilder'), 'value' => $row->form_name],
     ['name' => __('Source page ID', 'hibuilder'), 'value' => (string) $row->post_id],
     ['name' => __('Email address', 'hibuilder'), 'value' => $row->sender_email],
     ['name' => __('Received', 'hibuilder'), 'value' => $row->created_at],
   ];
   foreach((array) json_decode($row->fields, true) as $field){
     $item_data[] = ['name' => sanitize_text_field($field['label'] ?? __('Form field', 'hibuilder')), 'value' => sanitize_textarea_field($field['value'] ?? '')];
   }
   $data[] = ['group_id' => 'hibuilder-form-submissions', 'group_label' => __('HiBuilder form submissions', 'hibuilder'), 'item_id' => 'hibuilder-submission-'.$row->id, 'data' => $item_data];
 }
 return ['data' => $data, 'done' => count($rows) < $limit];
}

add_filter('wp_privacy_personal_data_erasers', function($erasers){
 $erasers['hibuilder-form-submissions'] = [
   'eraser_friendly_name' => __('HiBuilder form submissions', 'hibuilder'),
   'callback' => 'hibuilder_erase_personal_form_data',
 ];
 return $erasers;
});

function hibuilder_erase_personal_form_data($email_address, $page = 1){
 global $wpdb;
 $email_address = sanitize_email($email_address);
 if($email_address === '') return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
 // Always select the first remaining batch because matching rows are deleted during each pass.
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Privacy erasure must locate matching custom-table records.
 $ids = $wpdb->get_col($wpdb->prepare('SELECT id FROM %i WHERE sender_email = %s ORDER BY id ASC LIMIT %d', hibuilder_submissions_table(), $email_address, 50));
 $removed = false;
 foreach($ids as $id){
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This is the requested personal-data erasure operation.
   $removed = (bool) $wpdb->delete(hibuilder_submissions_table(), ['id' => absint($id)], ['%d']) || $removed;
 }
 return ['items_removed' => $removed, 'items_retained' => false, 'messages' => [], 'done' => count($ids) < 50];
}

add_action('admin_init', function(){
 if(!function_exists('wp_add_privacy_policy_content')) return;
 $content = '<p>'.esc_html__('When visitors submit a HiBuilder form, the submitted fields and sender email address are delivered by email. If form submission storage is enabled, this information is also stored in the WordPress database until a site administrator deletes it. If SMTP is enabled, message contents, recipient details, and delivery metadata are sent to the SMTP service configured by the site administrator.', 'hibuilder').'</p>';
 wp_add_privacy_policy_content(__('HiBuilder', 'hibuilder'), wp_kses_post($content));
});

function hibuilder_csv_safe_value($value){
 $value = (string) $value;
 return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) ? "'".$value : $value;
}

add_action('admin_menu', function(){
 if(!hibuilder_form_submission_storage_enabled()) return;
 add_submenu_page('hibuilder', __('Form Submissions', 'hibuilder'), __('Form Submissions', 'hibuilder'), 'manage_options', 'hibuilder-submissions', 'hibuilder_render_submissions_page', 2.5);
}, 20);

function hibuilder_submission_action_url($action, $id = 0){
 return wp_nonce_url(add_query_arg(['action' => 'hibuilder_submission_'.$action, 'submission_id' => absint($id)], admin_url('admin-post.php')), 'hibuilder_submission_'.$action.($id ? '_'.absint($id) : ''));
}

function hibuilder_render_submissions_page(){
 if(!current_user_can('manage_options')) return;
 global $wpdb;
 $table = hibuilder_submissions_table();
 $submission_id = absint($_GET['submission_id'] ?? 0); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only detail routing.
 if($submission_id){
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This private admin view requires the current custom-table record.
   $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE id = %d', $table, $submission_id));
   if(!$row) wp_die(esc_html__('Submission not found.', 'hibuilder'), 404);
   // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This write marks the current custom-table record as read; query caching is not applicable.
   if($row->status === 'unread') $wpdb->update($table, ['status' => 'read'], ['id' => $submission_id], ['%s'], ['%d']);
   $fields = json_decode($row->fields, true);
   ?>
   <div class="wrap"><h1><?php esc_html_e('Form Submission', 'hibuilder'); ?></h1><p><a href="<?php echo esc_url(admin_url('admin.php?page=hibuilder-submissions')); ?>">&larr; <?php esc_html_e('Back to submissions', 'hibuilder'); ?></a></p>
   <table class="widefat striped" style="max-width:900px"><tbody><tr><th><?php esc_html_e('Form', 'hibuilder'); ?></th><td><?php echo esc_html($row->form_name); ?></td></tr><tr><th><?php esc_html_e('Source page', 'hibuilder'); ?></th><td><?php echo $row->post_id ? '<a href="'.esc_url(get_edit_post_link($row->post_id)).'">'.esc_html(get_the_title($row->post_id) ?: '#'.$row->post_id).'</a>' : '&mdash;'; ?></td></tr><tr><th><?php esc_html_e('Received', 'hibuilder'); ?></th><td><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'), $row->created_at)); ?></td></tr><tr><th><?php esc_html_e('Email delivery', 'hibuilder'); ?></th><td><?php echo $row->email_sent ? esc_html__('Sent', 'hibuilder') : esc_html__('Failed', 'hibuilder'); ?></td></tr><?php foreach((array) $fields as $field): ?><tr><th><?php echo esc_html($field['label'] ?? ''); ?></th><td><?php echo nl2br(esc_html($field['value'] ?? '')); ?></td></tr><?php endforeach; ?></tbody></table>
   <p><a class="button button-link-delete" href="<?php echo esc_url(hibuilder_submission_action_url('delete', $submission_id)); ?>" onclick="return confirm('<?php echo esc_js(__('Delete this submission permanently?', 'hibuilder')); ?>');"><?php esc_html_e('Delete submission', 'hibuilder'); ?></a></p></div>
   <?php return;
 }
 $search = sanitize_text_field(wp_unslash($_GET['s'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search filter.
 $form_filter = sanitize_key(wp_unslash($_GET['form_id'] ?? '')); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
 $like = '%'.$wpdb->esc_like($search).'%';
 // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This private admin list requires current custom-table records.
 if($search !== '' && $form_filter !== ''){
   $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE (form_name LIKE %s OR sender_email LIKE %s OR fields LIKE %s) AND form_id = %s ORDER BY created_at DESC LIMIT 200', $table, $like, $like, $like, $form_filter));
 }elseif($search !== ''){
   $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE form_name LIKE %s OR sender_email LIKE %s OR fields LIKE %s ORDER BY created_at DESC LIMIT 200', $table, $like, $like, $like));
 }elseif($form_filter !== ''){
   $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE form_id = %s ORDER BY created_at DESC LIMIT 200', $table, $form_filter));
 }else{
   $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY created_at DESC LIMIT 200', $table));
 }
 // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The form filter options must reflect the current dedicated table.
 $forms = $wpdb->get_results($wpdb->prepare('SELECT form_id, MAX(form_name) AS form_name FROM %i GROUP BY form_id ORDER BY form_name', $table));
 ?>
 <div class="wrap"><h1 class="wp-heading-inline"><?php esc_html_e('Form Submissions', 'hibuilder'); ?></h1> <a class="page-title-action" href="<?php echo esc_url(hibuilder_submission_action_url('export')); ?>"><?php esc_html_e('Export CSV', 'hibuilder'); ?></a><hr class="wp-header-end">
 <?php if(!hibuilder_form_submission_storage_enabled()): ?><div class="notice notice-info inline"><p><?php esc_html_e('Database storage is currently disabled. Form emails continue to work, and existing submissions remain available here. Enable storage under HiBuilder → Settings to save new submissions.', 'hibuilder'); ?></p></div><?php endif; ?>
 <form method="get"><input type="hidden" name="page" value="hibuilder-submissions"><select name="form_id"><option value=""><?php esc_html_e('All forms', 'hibuilder'); ?></option><?php foreach($forms as $form): ?><option value="<?php echo esc_attr($form->form_id); ?>" <?php selected($form_filter, $form->form_id); ?>><?php echo esc_html($form->form_name); ?></option><?php endforeach; ?></select><input type="search" name="s" value="<?php echo esc_attr($search); ?>" placeholder="<?php esc_attr_e('Search submissions', 'hibuilder'); ?>"><?php submit_button(__('Filter', 'hibuilder'), 'secondary', '', false); ?></form>
 <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>"><?php wp_nonce_field('hibuilder_submission_bulk_delete'); ?><input type="hidden" name="action" value="hibuilder_submission_bulk_delete"><table class="wp-list-table widefat fixed striped"><thead><tr><td class="check-column"><input type="checkbox" onclick="document.querySelectorAll('.hb-submission-check').forEach(function(el){el.checked=this.checked}.bind(this))"></td><th><?php esc_html_e('Form', 'hibuilder'); ?></th><th><?php esc_html_e('Sender', 'hibuilder'); ?></th><th><?php esc_html_e('Source page', 'hibuilder'); ?></th><th><?php esc_html_e('Email', 'hibuilder'); ?></th><th><?php esc_html_e('Date', 'hibuilder'); ?></th></tr></thead><tbody><?php if(!$rows): ?><tr><td colspan="6"><?php esc_html_e('No submissions found.', 'hibuilder'); ?></td></tr><?php endif; foreach($rows as $row): ?><tr<?php echo $row->status === 'unread' ? ' style="font-weight:600"' : ''; ?>><th class="check-column"><input class="hb-submission-check" type="checkbox" name="submission_ids[]" value="<?php echo esc_attr($row->id); ?>"></th><td><a href="<?php echo esc_url(add_query_arg(['page'=>'hibuilder-submissions','submission_id'=>$row->id], admin_url('admin.php'))); ?>"><?php echo esc_html($row->form_name); ?></a></td><td><?php echo esc_html($row->sender_email ?: '—'); ?></td><td><?php echo esc_html($row->post_id ? (get_the_title($row->post_id) ?: '#'.$row->post_id) : '—'); ?></td><td><?php echo $row->email_sent ? esc_html__('Sent', 'hibuilder') : esc_html__('Failed', 'hibuilder'); ?></td><td><?php echo esc_html(mysql2date(get_option('date_format').' '.get_option('time_format'), $row->created_at)); ?></td></tr><?php endforeach; ?></tbody></table><?php submit_button(__('Delete selected', 'hibuilder'), 'delete'); ?></form></div>
 <?php
}

add_action('admin_post_hibuilder_submission_delete', function(){
 $id = absint($_GET['submission_id'] ?? 0); check_admin_referer('hibuilder_submission_delete_'.$id);
 if(!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to delete submissions.', 'hibuilder'), 403);
 global $wpdb;
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This authorized custom-table deletion cannot use the object cache.
 $wpdb->delete(hibuilder_submissions_table(), ['id'=>$id], ['%d']);
 wp_safe_redirect(admin_url('admin.php?page=hibuilder-submissions')); exit;
});

add_action('admin_post_hibuilder_submission_bulk_delete', function(){
 check_admin_referer('hibuilder_submission_bulk_delete'); if(!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to delete submissions.', 'hibuilder'), 403);
 $ids = array_values(array_filter(array_map('absint', (array) ($_POST['submission_ids'] ?? []))));
 if($ids){
   global $wpdb;
   foreach($ids as $id){
     // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Each validated ID is deleted from the custom table; query caching is not applicable.
     $wpdb->delete(hibuilder_submissions_table(), ['id'=>$id], ['%d']);
   }
 }
 wp_safe_redirect(admin_url('admin.php?page=hibuilder-submissions')); exit;
});

add_action('admin_post_hibuilder_submission_export', function(){
 check_admin_referer('hibuilder_submission_export'); if(!current_user_can('manage_options')) wp_die(esc_html__('You are not allowed to export submissions.', 'hibuilder'), 403);
 global $wpdb;
 // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Export intentionally reads every current submission from the dedicated table.
 $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i ORDER BY created_at DESC', hibuilder_submissions_table()));
 nocache_headers(); header('Content-Type: text/csv; charset=utf-8'); header('Content-Disposition: attachment; filename=hibuilder-form-submissions-'.gmdate('Y-m-d').'.csv');
 $output = fopen('php://output', 'w'); fputcsv($output, ['ID','Date','Form','Form ID','Source Page ID','Sender Email','Email Sent','Fields']);
 foreach($rows as $row){ $fields = json_decode($row->fields, true); $flat=[]; foreach((array)$fields as $field) $flat[] = ($field['label'] ?? '').': '.preg_replace('/\s+/', ' ', $field['value'] ?? ''); fputcsv($output, array_map('hibuilder_csv_safe_value', [$row->id,$row->created_at,$row->form_name,$row->form_id,$row->post_id,$row->sender_email,$row->email_sent ? 'Yes':'No',implode(' | ',$flat)])); }
 exit;
});
