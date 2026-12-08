<?php
/** Portable Site Kit export and import. */
if(!defined('ABSPATH')) exit;

define('HIBUILDER_SITE_KIT_FORMAT', 'hibuilder-site-kit');
define('HIBUILDER_SITE_KIT_SCHEMA', 1);
define('HIBUILDER_SITE_KIT_UUID_META_KEY', '_hibuilder_site_kit_uuid');

function hibuilder_site_kit_filesystem(){
 global $wp_filesystem;
 if(!function_exists('WP_Filesystem')) require_once ABSPATH.'wp-admin/includes/file.php';
 if(!$wp_filesystem) WP_Filesystem();
 return $wp_filesystem;
}

/** Small ZIP adapter with a WordPress PclZip fallback for hosts without ZipArchive. */
class HiBuilder_Site_Kit_Archive {
 private $zip;
 private $path = '';
 private $write = false;
 private $entries = [];
 public function open($path, $write = false){
  $this->path = $path; $this->write = $write;
  if(class_exists('ZipArchive')){
   $this->zip = new ZipArchive();
   return $this->zip->open($path, $write ? ZipArchive::CREATE | ZipArchive::OVERWRITE : 0) === true;
  }
  require_once ABSPATH.'wp-admin/includes/class-pclzip.php';
  $this->zip = new PclZip($path);
  return $write || is_readable($path);
 }
 public function addFromString($name, $contents){
  if($this->zip instanceof ZipArchive) return $this->zip->addFromString($name, $contents);
  $this->entries[] = [PCLZIP_ATT_FILE_NAME=>$name, PCLZIP_ATT_FILE_CONTENT=>$contents]; return true;
 }
 public function addFile($path, $name){
  if($this->zip instanceof ZipArchive) return $this->zip->addFile($path, $name);
  $filesystem = hibuilder_site_kit_filesystem();
  $contents = $filesystem ? $filesystem->get_contents($path) : false; if($contents === false) return false;
  return $this->addFromString($name, $contents);
 }
 public function getFromName($name){
  if($this->zip instanceof ZipArchive) return $this->zip->getFromName($name);
  $result = $this->zip->extract(PCLZIP_OPT_BY_NAME, $name, PCLZIP_OPT_EXTRACT_AS_STRING);
  return is_array($result) && isset($result[0]['content']) ? $result[0]['content'] : false;
 }
 public function stats(){
  if($this->zip instanceof ZipArchive){
   $stats = []; for($i=0; $i<$this->zip->numFiles; $i++) $stats[] = $this->zip->statIndex($i); return $stats;
  }
  $list = $this->zip->listContent(); if(!is_array($list)) return [];
  return array_map(function($item){ return ['name'=>$item['filename'] ?? '', 'size'=>(int) ($item['size'] ?? 0)]; }, $list);
 }
 public function close(){
  if($this->zip instanceof ZipArchive){ $this->zip->close(); return true; }
  if($this->write){
   // wp_tempnam() creates an empty placeholder; PclZip expects to create the file itself.
   if(is_file($this->path) && filesize($this->path) === 0) wp_delete_file($this->path);
   $result = $this->zip->create($this->entries); $this->entries = []; return is_array($result);
  }
  return true;
 }
}

function hibuilder_site_kit_capability(){
 return apply_filters('hibuilder_site_kit_capability', 'manage_options');
}

/** Whether HiClassic itself, or a child theme using HiClassic, is active. */
function hibuilder_site_kit_theme_is_active(){
 $theme = wp_get_theme();
 return 'hi-classic' === $theme->get_stylesheet()
  || 'hi-classic' === $theme->get_template()
  || 'hi-classic' === $theme->get('TextDomain');
}

function hibuilder_site_kit_require_theme(){
 if(!hibuilder_site_kit_theme_is_active()) wp_die(esc_html__('Site Kit is available only while the HiClassic theme or a HiClassic child theme is active.', 'hibuilder'), esc_html__('HiClassic Required', 'hibuilder'), ['response'=>403]);
}

function hibuilder_site_kit_parts(){
 return [
  'pages' => __('Pages', 'hibuilder'),
  'templates' => __('Headers, footers, and popups', 'hibuilder'),
  'globals' => __('Global templates', 'hibuilder'),
  'typography' => __('Global typography', 'hibuilder'),
  'media' => __('Media files', 'hibuilder'),
 ];
}

add_action('admin_menu', function(){
 if(!hibuilder_site_kit_theme_is_active()) return;
 add_submenu_page('hibuilder', __('Site Kit', 'hibuilder'), __('Site Kit', 'hibuilder'), hibuilder_site_kit_capability(), 'hibuilder-site-kit', 'hibuilder_render_site_kit_page', 4);
}, 20);

function hibuilder_site_kit_notice(){
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin notice selector.
 $key = sanitize_key(wp_unslash($_GET['hibuilder_site_kit_notice'] ?? ''));
 $messages = [
  'expired' => __('That import preview expired. Upload the Site Kit again.', 'hibuilder'),
  'invalid' => __('The uploaded file is not a valid HiBuilder Site Kit.', 'hibuilder'),
 ];
 return $messages[$key] ?? '';
}

function hibuilder_render_site_kit_page(){
 hibuilder_site_kit_require_theme();
 if(!current_user_can(hibuilder_site_kit_capability())) wp_die(esc_html__('You are not allowed to manage Site Kits.', 'hibuilder'), 403);
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only token used to retrieve the current user's preview transient.
 $preview_token = sanitize_key(wp_unslash($_GET['preview'] ?? ''));
 $preview = $preview_token ? get_transient('hibuilder_site_kit_'.$preview_token) : false;
 // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only token used to retrieve an import report transient.
 $report_token = sanitize_key(wp_unslash($_GET['report'] ?? ''));
 $report = $report_token ? get_transient('hibuilder_site_kit_report_'.$report_token) : false;
 $notice = hibuilder_site_kit_notice();
 ?>
 <div class="wrap hibuilder-settings hibuilder-site-kit">
  <section class="hibuilder-settings__hero">
   <div class="hibuilder-settings__hero-content"><span class="hibuilder-settings__eyebrow"><?php esc_html_e('HIBUILDER SITE KIT', 'hibuilder'); ?></span><h1><?php esc_html_e('Move an entire design', 'hibuilder'); ?></h1><p><?php esc_html_e('Export and import pages, templates, typography, media, and site setup in one portable package.', 'hibuilder'); ?></p></div>
  </section>
  <?php if($notice): ?><div class="notice notice-error inline hibuilder-site-kit-notice"><p><?php echo esc_html($notice); ?></p></div><?php endif; ?>
  <?php if(is_array($report)): hibuilder_render_site_kit_report($report); endif; ?>
  <?php if(!is_array($preview)): ?>
  <div class="hibuilder-settings__form">
   <div class="hibuilder-settings__heading"><div><h2><?php esc_html_e('Transfer your HiBuilder site', 'hibuilder'); ?></h2><p><?php esc_html_e('Create a new package or restore one after reviewing every included part.', 'hibuilder'); ?></p></div><span class="hibuilder-settings__required"><?php esc_html_e('Administrator access required', 'hibuilder'); ?></span></div>
   <div class="hibuilder-settings__grid hibuilder-site-kit-grid">
   <section class="hibuilder-settings__card hibuilder-site-kit-card">
    <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-download" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php esc_html_e('CREATE PACKAGE', 'hibuilder'); ?></span>
    <h2><?php esc_html_e('Export Site Kit', 'hibuilder'); ?></h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
     <input type="hidden" name="action" value="hibuilder_site_kit_export">
     <?php wp_nonce_field('hibuilder_site_kit_export'); ?>
     <fieldset class="hibuilder-site-kit-parts"><legend><?php esc_html_e('Parts to export', 'hibuilder'); ?></legend>
      <?php foreach(hibuilder_site_kit_parts() as $part => $label): ?>
       <label><input type="checkbox" name="parts[]" value="<?php echo esc_attr($part); ?>" checked><span><?php echo esc_html($label); ?></span></label>
      <?php endforeach; ?>
     </fieldset>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('Media files referenced by selected HiBuilder content are bundled when Media files is selected.', 'hibuilder'); ?></p>
     <?php submit_button(__('Download Site Kit', 'hibuilder'), 'primary', 'submit', false); ?>
    </form>
   </section>
   <section class="hibuilder-settings__card hibuilder-site-kit-card">
    <div class="hibuilder-settings__card-icon"><span class="dashicons dashicons-upload" aria-hidden="true"></span></div><span class="hibuilder-settings__badge"><?php esc_html_e('UPLOAD PACKAGE', 'hibuilder'); ?></span>
    <h2><?php esc_html_e('Import Site Kit', 'hibuilder'); ?></h2>
    <form method="post" enctype="multipart/form-data" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
     <input type="hidden" name="action" value="hibuilder_site_kit_preview">
     <?php wp_nonce_field('hibuilder_site_kit_preview'); ?>
     <div class="hibuilder-site-kit-import-warning" role="alert">
      <span class="dashicons dashicons-warning" aria-hidden="true"></span>
      <p><strong><?php esc_html_e('Compatibility warning:', 'hibuilder'); ?></strong> <?php esc_html_e('Only Site Kit packages exported from HiClassic are supported. Importing a Site Kit from another theme or source may break your site.', 'hibuilder'); ?></p>
     </div>
     <label class="hibuilder-site-kit-file"><span><?php esc_html_e('Choose a Site Kit ZIP', 'hibuilder'); ?></span><input type="file" name="site_kit" accept=".zip,application/zip" required></label>
     <p class="hibuilder-settings__fine-print"><?php esc_html_e('Nothing is changed until you review the package and confirm the import.', 'hibuilder'); ?></p>
     <?php submit_button(__('Upload and Preview', 'hibuilder'), 'secondary', 'submit', false); ?>
    </form>
   </section>
   </div>
  </div>
  <?php else: hibuilder_render_site_kit_preview($preview_token, $preview); endif; ?>
 </div>
 <?php
}

function hibuilder_render_site_kit_preview($token, $preview){
 $manifest = $preview['manifest'];
 $counts = $manifest['counts'] ?? [];
 $conflicts = $preview['conflicts'] ?? [];
 /* translators: 1: source site URL, 2: HiBuilder version. */
 $source_summary = sprintf(__('Created from %1$s with HiBuilder %2$s.', 'hibuilder'), $manifest['source']['home_url'] ?? __('an unknown site', 'hibuilder'), $manifest['plugin_version'] ?? __('unknown', 'hibuilder'));
 ?>
 <section class="hibuilder-settings__form hibuilder-site-kit-preview">
  <span class="hibuilder-settings__badge"><?php esc_html_e('READY TO IMPORT', 'hibuilder'); ?></span>
  <h2><?php esc_html_e('Import Preview', 'hibuilder'); ?></h2>
  <p><?php echo esc_html($source_summary); ?></p>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
   <input type="hidden" name="action" value="hibuilder_site_kit_import"><input type="hidden" name="token" value="<?php echo esc_attr($token); ?>">
   <?php wp_nonce_field('hibuilder_site_kit_import_'.$token); ?>
   <table class="widefat striped"><thead><tr><th><?php esc_html_e('Import', 'hibuilder'); ?></th><th><?php esc_html_e('Part', 'hibuilder'); ?></th><th><?php esc_html_e('Items', 'hibuilder'); ?></th></tr></thead><tbody>
   <?php foreach(hibuilder_site_kit_parts() as $part => $label): if(!in_array($part, $manifest['parts'] ?? [], true)) continue; ?>
    <tr><td><input type="checkbox" name="parts[]" value="<?php echo esc_attr($part); ?>" checked></td><td><?php echo esc_html($label); ?></td><td><?php echo esc_html((string) ($counts[$part] ?? ($part === 'typography' ? 1 : 0))); ?></td></tr>
   <?php endforeach; ?>
   </tbody></table>
   <?php if(array_sum($conflicts) > 0): ?>
    <div class="notice notice-warning inline"><p><strong><?php esc_html_e('Existing content detected:', 'hibuilder'); ?></strong>
    <?php echo esc_html(implode(', ', array_map(function($part, $count){ return sprintf('%s: %d', hibuilder_site_kit_parts()[$part] ?? $part, $count); }, array_keys(array_filter($conflicts)), array_values(array_filter($conflicts))))); ?></p></div>
   <?php else: ?><p><?php esc_html_e('No matching pages or templates were detected on this site.', 'hibuilder'); ?></p><?php endif; ?>
   <h3><?php esc_html_e('When matching content already exists', 'hibuilder'); ?></h3>
   <select name="conflict_policy">
    <option value="skip"><?php esc_html_e('Skip matches — best for a fresh WordPress installation', 'hibuilder'); ?></option>
    <option value="copy"><?php esc_html_e('Keep both — import matching content as a new copy', 'hibuilder'); ?></option>
    <option value="replace"><?php esc_html_e('Replace matches — best when migrating over an existing design', 'hibuilder'); ?></option>
   </select>
   <p class="description"><?php esc_html_e('Fresh installation: choose Skip matches. Existing site migration: choose Replace matches. Replace creates a HiBuilder layout/settings backup and does not remove unrelated WordPress content.', 'hibuilder'); ?></p>
   <?php if(!empty($manifest['site_setup']) && in_array('pages', $manifest['parts'] ?? [], true)): ?>
    <label><input type="checkbox" name="apply_site_setup" value="1" checked> <?php esc_html_e('Set the imported homepage and posts page to match the source site', 'hibuilder'); ?></label>
    <p class="description"><?php esc_html_e('Uses the newly imported page IDs and keeps this site\'s existing permalink format.', 'hibuilder'); ?></p>
   <?php endif; ?>
   <label><input type="checkbox" name="confirm_import" value="1" required> <?php esc_html_e('I reviewed these selections and want to import them.', 'hibuilder'); ?></label>
   <p class="warning"><?php esc_html_e('Replacing content changes existing pages or templates. A layout/settings backup is saved where possible.', 'hibuilder'); ?></p>
   <?php submit_button(__('Import Selected Parts', 'hibuilder'), 'primary', 'submit', false); ?>
  </form>
 </section>
 <?php
}

function hibuilder_render_site_kit_report($report){
 /* translators: 1: created item count, 2: updated item count, 3: skipped item count, 4: imported media count. */
 $summary = sprintf(__('Created: %1$d, updated: %2$d, skipped: %3$d, media imported: %4$d.', 'hibuilder'), $report['created'], $report['updated'], $report['skipped'], $report['media']);
 ?>
 <div class="notice notice-<?php echo empty($report['errors']) ? 'success' : 'warning'; ?> inline hibuilder-site-kit-notice hibuilder-site-kit-report"><p><strong><?php esc_html_e('Site Kit import finished.', 'hibuilder'); ?></strong></p>
 <p><?php echo esc_html($summary); ?></p>
 <?php if(!empty($report['setup'])): ?><p><?php esc_html_e('The WordPress homepage and posts-page settings were applied from the Site Kit.', 'hibuilder'); ?></p><?php endif; ?>
 <?php if(!empty($report['errors'])): ?><ul><?php foreach($report['errors'] as $error): ?><li><?php echo esc_html($error); ?></li><?php endforeach; ?></ul><?php endif; ?></div>
 <?php
}

function hibuilder_site_kit_selected_parts(){
 // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Callers verify their action-specific nonce before processing selections.
 $parts = array_map('sanitize_key', (array) wp_unslash($_POST['parts'] ?? []));
 return array_values(array_intersect(array_keys(hibuilder_site_kit_parts()), $parts));
}

function hibuilder_site_kit_uuid($post_id){
 $uuid = (string) get_post_meta($post_id, HIBUILDER_SITE_KIT_UUID_META_KEY, true);
 if(!$uuid){
  $uuid = wp_generate_uuid4();
  update_post_meta($post_id, HIBUILDER_SITE_KIT_UUID_META_KEY, $uuid);
 }
 return $uuid;
}

function hibuilder_site_kit_export_post($post_id){
 $post = get_post($post_id);
 $meta_keys = [HIBUILDER_LAYOUT_META_KEY, HIBUILDER_PAGE_SETTINGS_META_KEY, HIBUILDER_TEMPLATE_TYPE_META_KEY, HIBUILDER_TEMPLATE_CONDITION_META_KEY, HIBUILDER_TEMPLATE_TARGETS_META_KEY, HIBUILDER_TEMPLATE_ACTIVE_META_KEY, '_wp_page_template', '_thumbnail_id'];
 $meta = [];
 foreach($meta_keys as $key){
  $value = get_post_meta($post_id, $key, true);
  if($value !== '' && $value !== []) $meta[$key] = $value;
 }
 return [
  'uuid' => hibuilder_site_kit_uuid($post_id), 'source_id' => (int) $post_id, 'post_type' => $post->post_type,
  'title' => $post->post_title, 'slug' => $post->post_name, 'status' => $post->post_status,
  'permalink' => get_permalink($post_id),
  'excerpt' => $post->post_excerpt, 'content' => $post->post_content,
  'parent_uuid' => $post->post_parent ? hibuilder_site_kit_uuid($post->post_parent) : '', 'menu_order' => (int) $post->menu_order,
  'meta' => $meta,
 ];
}

function hibuilder_site_kit_collect_posts($post_type){
 $ids = get_posts(['post_type' => $post_type, 'post_status' => ['publish','draft','private','pending'], 'posts_per_page' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids']);
 if($post_type === 'page') $ids = array_values(array_filter($ids, function($id){ return trim((string) get_post_meta($id, HIBUILDER_LAYOUT_META_KEY, true)) !== ''; }));
 return array_map('hibuilder_site_kit_export_post', $ids);
}

function hibuilder_site_kit_json($value){
 return wp_json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function hibuilder_site_kit_media_urls($datasets){
 $urls = [];
 $uploads = wp_get_upload_dir();
 $base = trailingslashit((string) $uploads['baseurl']);
 $walk = function($value) use (&$walk, &$urls, $base){
  if(is_array($value)){ foreach($value as $item) $walk($item); return; }
  if(!is_string($value)) return;
  preg_match_all('~https?://[^\s"\'<>\\)]+~i', html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8'), $matches);
  foreach($matches[0] as $url) if(strpos($url, $base) === 0) $urls[] = strtok($url, '?#');
 };
 $walk($datasets);
 foreach(['pages','templates','globals'] as $part){
  foreach((array) ($datasets[$part] ?? []) as $item){
   $attachment_id = absint($item['meta']['_thumbnail_id'] ?? 0);
   $url = $attachment_id ? wp_get_attachment_url($attachment_id) : '';
   if($url) $urls[] = strtok($url, '?#');
  }
 }
 return array_values(array_unique($urls));
}

add_action('admin_post_hibuilder_site_kit_export', function(){
 hibuilder_site_kit_require_theme();
 if(!current_user_can(hibuilder_site_kit_capability())) wp_die(esc_html__('You are not allowed to export Site Kits.', 'hibuilder'), 403);
 check_admin_referer('hibuilder_site_kit_export');
 require_once ABSPATH.'wp-admin/includes/file.php';
 $parts = hibuilder_site_kit_selected_parts();
 if(!$parts) wp_die(esc_html__('Select at least one part to export.', 'hibuilder'));
 $datasets = [];
 if(in_array('pages', $parts, true)) $datasets['pages'] = hibuilder_site_kit_collect_posts('page');
 if(in_array('templates', $parts, true)) $datasets['templates'] = hibuilder_site_kit_collect_posts('hibuilder_template');
 if(in_array('globals', $parts, true)) $datasets['globals'] = hibuilder_site_kit_collect_posts('hibuilder_global');
 if(in_array('typography', $parts, true)) $datasets['typography'] = hibuilder_get_global_typography();
 $tmp = wp_tempnam('hibuilder-site-kit.zip');
 $zip = new HiBuilder_Site_Kit_Archive();
 if(!$zip->open($tmp, true)) wp_die(esc_html__('Could not create the Site Kit archive.', 'hibuilder'));
 $counts = [];
 foreach($datasets as $part => $data){ $zip->addFromString('content/'.$part.'.json', hibuilder_site_kit_json($data)); $counts[$part] = $part === 'typography' ? 1 : count($data); }
 $media_index = [];
 if(in_array('media', $parts, true)){
  $uploads = wp_get_upload_dir();
  foreach(hibuilder_site_kit_media_urls($datasets) as $index => $url){
   $relative = ltrim(substr($url, strlen(trailingslashit($uploads['baseurl']))), '/');
   $file = wp_normalize_path(trailingslashit($uploads['basedir']).$relative);
   $base_dir = trailingslashit(wp_normalize_path($uploads['basedir']));
   if(strpos($file, $base_dir) !== 0 || !is_readable($file) || !is_file($file)) continue;
   $key = 'media-'.($index + 1);
   $archive_name = 'media/files/'.$key.'-'.sanitize_file_name(wp_basename($file));
   if($zip->addFile($file, $archive_name)) $media_index[] = ['key'=>$key, 'source_url'=>$url, 'source_id'=>(int) attachment_url_to_postid($url), 'file'=>$archive_name, 'filename'=>wp_basename($file), 'mime'=>(string) wp_check_filetype($file)['type'], 'sha256'=>hash_file('sha256', $file)];
  }
  $zip->addFromString('media/index.json', hibuilder_site_kit_json($media_index));
  $counts['media'] = count($media_index);
 }
 $manifest = [
  'format'=>HIBUILDER_SITE_KIT_FORMAT,
  'schema_version'=>HIBUILDER_SITE_KIT_SCHEMA,
  'plugin_version'=>HIBUILDER_VERSION,
  'created_at'=>gmdate('c'),
  'source'=>['home_url'=>home_url('/'), 'site_url'=>site_url('/')],
  'site_setup'=>[
   'show_on_front'=>(string) get_option('show_on_front', 'posts'),
   'page_on_front'=>(int) get_option('page_on_front', 0),
   'page_for_posts'=>(int) get_option('page_for_posts', 0),
  ],
  'parts'=>$parts,
  'counts'=>$counts,
 ];
 $zip->addFromString('manifest.json', hibuilder_site_kit_json($manifest));
 if(!$zip->close()){ wp_delete_file($tmp); wp_die(esc_html__('Could not finish the Site Kit archive.', 'hibuilder')); }
 $site_name = sanitize_file_name((string) get_bloginfo('name'));
 if($site_name === '') $site_name = 'hibuilder-site-kit';
 nocache_headers(); header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="'.$site_name.'.zip"'); header('Content-Length: '.filesize($tmp));
 // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- Streams the generated archive directly to the authenticated requester.
 readfile($tmp); wp_delete_file($tmp); exit;
});

function hibuilder_site_kit_validate_archive($path){
 $zip = new HiBuilder_Site_Kit_Archive();
 if(!$zip->open($path)) return new WP_Error('invalid_zip', __('The uploaded ZIP could not be opened.', 'hibuilder'));
 $stats = $zip->stats();
 if(count($stats) > 5000){ $zip->close(); return new WP_Error('too_many_files', __('The archive contains too many files.', 'hibuilder')); }
 $total = 0;
 foreach($stats as $stat){
  $name = str_replace('\\', '/', $stat['name']); $total += (int) $stat['size'];
  if($name === '' || strpos($name, '../') !== false || preg_match('~^(?:/|[A-Za-z]:)~', $name) || $total > 536870912){ $zip->close(); return new WP_Error('unsafe_zip', __('The archive contains an unsafe path or is too large.', 'hibuilder')); }
 }
 $raw = $zip->getFromName('manifest.json'); $manifest = is_string($raw) ? json_decode($raw, true) : null;
 if(!is_array($manifest) || ($manifest['format'] ?? '') !== HIBUILDER_SITE_KIT_FORMAT || (int) ($manifest['schema_version'] ?? 0) !== HIBUILDER_SITE_KIT_SCHEMA){ $zip->close(); return new WP_Error('invalid_manifest', __('This is not a compatible HiBuilder Site Kit.', 'hibuilder')); }
 $zip->close(); return $manifest;
}

add_action('admin_post_hibuilder_site_kit_preview', function(){
 hibuilder_site_kit_require_theme();
 if(!current_user_can(hibuilder_site_kit_capability())) wp_die(esc_html__('You are not allowed to import Site Kits.', 'hibuilder'), 403);
 check_admin_referer('hibuilder_site_kit_preview');
 if(empty($_FILES['site_kit']) || !is_array($_FILES['site_kit'])) wp_die(esc_html__('Choose a Site Kit ZIP file.', 'hibuilder'));
 // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Uploaded binary data cannot be text-sanitized; wp_handle_upload validates and moves it.
 $uploaded_file = $_FILES['site_kit'];
 if(!isset($uploaded_file['tmp_name'], $uploaded_file['size'], $uploaded_file['error']) || UPLOAD_ERR_OK !== (int) $uploaded_file['error']) wp_die(esc_html__('The Site Kit ZIP upload failed.', 'hibuilder'));
 if((int) $uploaded_file['size'] > 268435456) wp_die(esc_html__('The Site Kit ZIP is larger than the 256 MB limit.', 'hibuilder'));
 require_once ABSPATH.'wp-admin/includes/file.php';
 $upload = wp_handle_upload($uploaded_file, ['test_form'=>false, 'mimes'=>['zip'=>'application/zip']]);
 if(!empty($upload['error']) || empty($upload['file'])) wp_die(esc_html($upload['error'] ?? __('The uploaded Site Kit could not be stored for preview.', 'hibuilder')));
 $path = wp_normalize_path($upload['file']);
 $validation = hibuilder_site_kit_validate_archive($path);
 if(is_wp_error($validation)){ wp_delete_file($path); wp_die(esc_html($validation->get_error_message())); }
 $token = strtolower(wp_generate_password(20, false, false));
 $conflicts = [];
 $zip = new HiBuilder_Site_Kit_Archive();
 if($zip->open($path)){
  foreach(['pages','templates','globals'] as $part){
   $conflicts[$part] = 0;
   foreach(hibuilder_site_kit_decode($zip, 'content/'.$part.'.json') as $item) if(is_array($item) && hibuilder_site_kit_existing_post($item)) $conflicts[$part]++;
  }
  $zip->close();
 }
 set_transient('hibuilder_site_kit_'.$token, ['path'=>$path, 'manifest'=>$validation, 'conflicts'=>$conflicts, 'user_id'=>get_current_user_id()], HOUR_IN_SECONDS);
 wp_safe_redirect(admin_url('admin.php?page=hibuilder-site-kit&preview='.$token)); exit;
});

function hibuilder_site_kit_decode($zip, $name, $default = []){
 $raw = $zip->getFromName($name); if(!is_string($raw)) return $default;
 $decoded = json_decode($raw, true); return is_array($decoded) ? $decoded : $default;
}

function hibuilder_site_kit_replace_urls($value, $replacements){
 if(is_array($value)){ foreach($value as $key => $item) $value[$key] = hibuilder_site_kit_replace_urls($item, $replacements); return $value; }
 if(!is_string($value)) return $value;
 foreach($replacements as $old => $new){ $value = str_replace([$old, str_replace('/', '\\/', $old)], [$new, str_replace('/', '\\/', $new)], $value); }
 return $value;
}

/** Replace complete page permalinks without treating a site root as a prefix. */
function hibuilder_site_kit_replace_permalink_urls($value, $replacements){
 if(is_array($value)){ foreach($value as $key => $item) $value[$key] = hibuilder_site_kit_replace_permalink_urls($item, $replacements); return $value; }
 if(!is_string($value)) return $value;
 foreach($replacements as $old => $new){
  $old = (string) $old;
  if($old === '') continue;
  // A permalink may be followed by markup/JSON delimiters, but not by more
  // URL path, query, fragment, or filename characters.
  $pattern = '~'.preg_quote($old, '~').'(?![A-Za-z0-9._\~:/?#\[\]@!$&\'()*+,;=%-])~';
  $value = preg_replace($pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], (string) $new), $value);
  $escaped_old = str_replace('/', '\\/', $old);
  if($escaped_old !== $old){
   $escaped_new = str_replace('/', '\\/', (string) $new);
   $escaped_pattern = '~'.preg_quote($escaped_old, '~').'(?![A-Za-z0-9._\~:\\/?#\[\]@!$&\'()*+,;=%-])~';
   $value = preg_replace($escaped_pattern, str_replace(['\\', '$'], ['\\\\', '\\$'], $escaped_new), $value);
  }
 }
 return $value;
}

function hibuilder_site_kit_existing_post($item){
 // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- A stable cross-site UUID is stored in post meta.
 $found = get_posts(['post_type'=>$item['post_type'], 'post_status'=>'any', 'posts_per_page'=>1, 'meta_key'=>HIBUILDER_SITE_KIT_UUID_META_KEY, 'meta_value'=>sanitize_text_field($item['uuid']), 'fields'=>'ids']);
 if($found) return (int) $found[0];
 $post = get_page_by_path(sanitize_title($item['slug']), OBJECT, $item['post_type']); return $post ? (int) $post->ID : 0;
}

function hibuilder_site_kit_import_media($zip, $index, &$report){
 $map = ['urls'=>[], 'ids'=>[]];
 require_once ABSPATH.'wp-admin/includes/file.php'; require_once ABSPATH.'wp-admin/includes/media.php'; require_once ABSPATH.'wp-admin/includes/image.php';
 foreach($index as $media){
  $name = (string) ($media['file'] ?? ''); if(strpos($name, 'media/files/') !== 0) continue;
  $checksum = sanitize_text_field($media['sha256'] ?? '');
  if($checksum !== ''){
   // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Checksum metadata prevents duplicate media imports.
   $existing = get_posts(['post_type'=>'attachment', 'post_status'=>'inherit', 'posts_per_page'=>1, 'fields'=>'ids', 'meta_key'=>'_hibuilder_site_kit_sha256', 'meta_value'=>$checksum]);
   if($existing){
    $url = wp_get_attachment_url($existing[0]);
    if($url){
     $source_url = esc_url_raw($media['source_url'] ?? '');
     if($source_url && !in_array($source_url, get_post_meta($existing[0], '_hibuilder_site_kit_source_url', false), true)) add_post_meta($existing[0], '_hibuilder_site_kit_source_url', $source_url, false);
     $map['urls'][(string) $media['source_url']] = $url;
     if(!empty($media['source_id'])) $map['ids'][(int) $media['source_id']] = (int) $existing[0];
     continue;
    }
   }
  }
  $contents = $zip->getFromName($name); if(!is_string($contents)) continue;
  if($checksum !== '' && !hash_equals($checksum, hash('sha256', $contents))){
   /* translators: %s: media filename. */
   $report['errors'][] = sprintf(__('Checksum failed for %s.', 'hibuilder'), $media['filename'] ?? $name);
   continue;
  }
  $tmp = wp_tempnam(sanitize_file_name($media['filename'] ?? 'media-file')); if(!$tmp) continue;
  $filesystem = hibuilder_site_kit_filesystem();
  if(!$filesystem || !$filesystem->put_contents($tmp, $contents, FS_CHMOD_FILE)){ wp_delete_file($tmp); continue; }
  $file = ['name'=>sanitize_file_name($media['filename'] ?? wp_basename($name)), 'tmp_name'=>$tmp];
  $id = media_handle_sideload($file, 0);
  if(is_wp_error($id)){ wp_delete_file($tmp); $report['errors'][] = $id->get_error_message(); continue; }
  if($checksum !== '') update_post_meta($id, '_hibuilder_site_kit_sha256', $checksum);
  $source_url = esc_url_raw($media['source_url'] ?? '');
  if($source_url && !in_array($source_url, get_post_meta($id, '_hibuilder_site_kit_source_url', false), true)) add_post_meta($id, '_hibuilder_site_kit_source_url', $source_url, false);
  $url = wp_get_attachment_url($id);
  if($url){
   $map['urls'][(string) $media['source_url']] = $url;
   if(!empty($media['source_id'])) $map['ids'][(int) $media['source_id']] = (int) $id;
   $report['media']++;
  }
 }
 return $map;
}

function hibuilder_site_kit_import_items($items, $policy, $replacements, $media_ids, &$object_ids, &$imported_ids, &$report){
 $id_map = []; $pending_parents = [];
 foreach($items as $item){
  if(!is_array($item) || !in_array($item['post_type'] ?? '', ['page','hibuilder_template','hibuilder_global'], true)) continue;
  $existing = hibuilder_site_kit_existing_post($item); $post_id = 0;
  if($existing && $policy === 'skip'){
   $report['skipped']++; $id_map[$item['uuid']] = $existing;
   // Preserve the existing design, but include it in the portable-reference
   // repair pass so repeated imports can fix media URLs and mapped IDs.
   $imported_ids[] = $existing;
   if(!empty($item['source_id'])) $object_ids[(int) $item['source_id']] = $existing;
   continue;
  }
  $postarr = ['post_type'=>$item['post_type'], 'post_title'=>sanitize_text_field($item['title'] ?? ''), 'post_name'=>sanitize_title($item['slug'] ?? ''), 'post_status'=>in_array($item['status'] ?? '', ['publish','draft','private','pending'], true) ? $item['status'] : 'draft', 'post_excerpt'=>sanitize_textarea_field($item['excerpt'] ?? ''), 'post_content'=>wp_kses_post(hibuilder_site_kit_replace_urls((string) ($item['content'] ?? ''), $replacements)), 'menu_order'=>(int) ($item['menu_order'] ?? 0)];
  if($existing && $policy === 'replace'){
   $old_layout = get_post_meta($existing, HIBUILDER_LAYOUT_META_KEY, true); if($old_layout !== '') update_post_meta($existing, HIBUILDER_LAYOUT_BACKUP_META_KEY, $old_layout);
   $old_settings = get_post_meta($existing, HIBUILDER_PAGE_SETTINGS_META_KEY, true); if(is_array($old_settings)) update_post_meta($existing, HIBUILDER_SETTINGS_BACKUP_META_KEY, $old_settings);
   $postarr['ID'] = $existing; $result = wp_update_post($postarr, true);
  }else{
   if($existing && $policy === 'copy'){ $postarr['post_name'] = wp_unique_post_slug($postarr['post_name'].'-imported', 0, $postarr['post_status'], $postarr['post_type'], 0); $postarr['post_title'] .= ' '.__('(Imported)', 'hibuilder'); }
   $result = wp_insert_post($postarr, true);
  }
  if(is_wp_error($result)){ $report['errors'][] = $result->get_error_message(); continue; }
  $post_id = (int) $result;
  if($existing && $policy === 'replace') $report['updated']++; else $report['created']++;
  $id_map[$item['uuid']] = $post_id; $imported_ids[] = $post_id;
  if(!empty($item['source_id'])) $object_ids[(int) $item['source_id']] = $post_id;
  $stored_uuid = ($existing && $policy === 'copy') ? wp_generate_uuid4() : sanitize_text_field($item['uuid']);
  update_post_meta($post_id, HIBUILDER_SITE_KIT_UUID_META_KEY, $stored_uuid);
  foreach((array) ($item['meta'] ?? []) as $key => $value){
   if(!in_array($key, [HIBUILDER_LAYOUT_META_KEY,HIBUILDER_PAGE_SETTINGS_META_KEY,HIBUILDER_TEMPLATE_TYPE_META_KEY,HIBUILDER_TEMPLATE_CONDITION_META_KEY,HIBUILDER_TEMPLATE_TARGETS_META_KEY,HIBUILDER_TEMPLATE_ACTIVE_META_KEY,'_wp_page_template','_thumbnail_id'], true)) continue;
   $value = hibuilder_site_kit_replace_urls($value, $replacements);
   if($key === '_thumbnail_id' && isset($media_ids[(int) $value])) $value = $media_ids[(int) $value];
   if($key === HIBUILDER_PAGE_SETTINGS_META_KEY) $value = hibuilder_sanitize_page_settings($value);
   if($key === HIBUILDER_LAYOUT_META_KEY) $value = wp_kses((string) $value, hibuilder_allowed_html());
   update_post_meta($post_id, $key, $value);
  }
  $layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true); if($layout !== '') hibuilder_generate_and_cache_layout_css($post_id, $layout);
  if(!empty($item['parent_uuid'])) $pending_parents[$post_id] = $item['parent_uuid'];
 }
 foreach($pending_parents as $post_id => $parent_uuid) if(!empty($id_map[$parent_uuid])) wp_update_post(['ID'=>$post_id, 'post_parent'=>$id_map[$parent_uuid]]);
 return $id_map;
}

function hibuilder_site_kit_remap_numeric_links($value, $object_ids){
 if(is_array($value)){ foreach($value as $key => $item) $value[$key] = hibuilder_site_kit_remap_numeric_links($item, $object_ids); return $value; }
 if(!is_string($value)) return $value;
 foreach($object_ids as $old_id => $new_id){
  $replacement_id = absint($new_id);
  $value = preg_replace_callback('/([?&](?:p|page_id|attachment_id)=)'.preg_quote((string) absint($old_id), '/').'(?=\D|$)/i', function($match) use ($replacement_id){ return $match[1].$replacement_id; }, $value);
 }
 return $value;
}

/** Remap references that can only be resolved after all selected objects exist. */
function hibuilder_site_kit_remap_object_references($post_ids, $object_ids, $source_urls, $base_replacements){
 $permalink_replacements = [];
 foreach($source_urls as $source_id => $source_url){
  if(empty($object_ids[$source_id]) || !$source_url) continue;
  $destination_url = get_permalink($object_ids[$source_id]);
  if($destination_url){
   $permalink_replacements[$source_url] = $destination_url;
   $localized_source_url = hibuilder_site_kit_replace_urls($source_url, $base_replacements);
   if($localized_source_url !== $source_url) $permalink_replacements[$localized_source_url] = $destination_url;
  }
 }
 foreach(array_unique(array_map('absint', $post_ids)) as $post_id){
  $targets = array_filter(array_map('absint', explode(',', (string) get_post_meta($post_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, true))));
  if($targets){
   $targets = array_map(function($id) use ($object_ids){ return $object_ids[$id] ?? $id; }, $targets);
   update_post_meta($post_id, HIBUILDER_TEMPLATE_TARGETS_META_KEY, implode(',', array_unique($targets)));
  }
  $layout = (string) get_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, true);
  if($layout !== ''){
   $layout = preg_replace_callback('/(\[hibuilder_template\s+[^\]]*\bid\s*=\s*["\']?)(\d+)/i', function($match) use ($object_ids){
    $old_id = (int) $match[2]; return $match[1].($object_ids[$old_id] ?? $old_id);
   }, $layout);
   $layout = hibuilder_site_kit_replace_urls($layout, $base_replacements);
    $layout = hibuilder_site_kit_replace_permalink_urls($layout, $permalink_replacements);
   $layout = hibuilder_site_kit_remap_numeric_links($layout, $object_ids);
   update_post_meta($post_id, HIBUILDER_LAYOUT_META_KEY, $layout);
   hibuilder_generate_and_cache_layout_css($post_id, $layout);
  }
  $settings = get_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, true);
  if(is_array($settings)){
   $settings = hibuilder_site_kit_replace_urls($settings, $base_replacements);
    $settings = hibuilder_site_kit_replace_permalink_urls($settings, $permalink_replacements);
   update_post_meta($post_id, HIBUILDER_PAGE_SETTINGS_META_KEY, hibuilder_sanitize_page_settings(hibuilder_site_kit_remap_numeric_links($settings, $object_ids)));
  }
  $content = (string) get_post_field('post_content', $post_id, 'raw');
  $content = hibuilder_site_kit_replace_urls($content, $base_replacements);
  $content = hibuilder_site_kit_replace_permalink_urls($content, $permalink_replacements);
  $content = hibuilder_site_kit_remap_numeric_links($content, $object_ids);
  wp_update_post(['ID'=>$post_id, 'post_content'=>wp_kses_post($content)]);
 }
}

function hibuilder_site_kit_apply_site_setup($setup, $object_ids, &$report){
 $show_on_front = ($setup['show_on_front'] ?? 'posts') === 'page' ? 'page' : 'posts';
 if($show_on_front === 'posts'){
  update_option('show_on_front', 'posts'); update_option('page_on_front', 0); update_option('page_for_posts', 0);
  $report['setup'] = true; flush_rewrite_rules(false); return;
 }
 $source_front_id = absint($setup['page_on_front'] ?? 0);
 if(!$source_front_id || empty($object_ids[$source_front_id])){
  $report['errors'][] = __('The source homepage was not selected for import, so Reading settings were left unchanged.', 'hibuilder');
  return;
 }
 update_option('show_on_front', 'page');
 update_option('page_on_front', $object_ids[$source_front_id]);
 $source_posts_id = absint($setup['page_for_posts'] ?? 0);
 if(!$source_posts_id) update_option('page_for_posts', 0);
 elseif(!empty($object_ids[$source_posts_id])) update_option('page_for_posts', $object_ids[$source_posts_id]);
 else $report['errors'][] = __('The source posts page was not selected for import, so the existing posts-page selection was preserved.', 'hibuilder');
 $report['setup'] = true; flush_rewrite_rules(false);
}

add_action('admin_post_hibuilder_site_kit_import', function(){
 hibuilder_site_kit_require_theme();
 if(!current_user_can(hibuilder_site_kit_capability())) wp_die(esc_html__('You are not allowed to import Site Kits.', 'hibuilder'), 403);
 $token = sanitize_key(wp_unslash($_POST['token'] ?? '')); check_admin_referer('hibuilder_site_kit_import_'.$token);
 $preview = get_transient('hibuilder_site_kit_'.$token);
 if(!is_array($preview) || (int) ($preview['user_id'] ?? 0) !== get_current_user_id() || !is_readable($preview['path'] ?? '')){ wp_safe_redirect(admin_url('admin.php?page=hibuilder-site-kit&hibuilder_site_kit_notice=expired')); exit; }
 if(empty($_POST['confirm_import'])) wp_die(esc_html__('Confirm the import before continuing.', 'hibuilder'));
 $parts = hibuilder_site_kit_selected_parts(); $available = (array) ($preview['manifest']['parts'] ?? []); $parts = array_values(array_intersect($parts, $available));
 $policy = sanitize_key(wp_unslash($_POST['conflict_policy'] ?? 'skip')); if(!in_array($policy, ['skip','copy','replace'], true)) $policy = 'skip';
 $zip = new HiBuilder_Site_Kit_Archive(); if(!$zip->open($preview['path'])) wp_die(esc_html__('The Site Kit archive could not be reopened.', 'hibuilder'));
 $report = ['created'=>0,'updated'=>0,'skipped'=>0,'media'=>0,'setup'=>false,'errors'=>[]]; $replacements = []; $media_ids = [];
 if(in_array('media', $parts, true)){
  $media_map = hibuilder_site_kit_import_media($zip, hibuilder_site_kit_decode($zip, 'media/index.json'), $report);
  $replacements = $media_map['urls']; $media_ids = $media_map['ids'];
 }
 $source = $preview['manifest']['source'] ?? [];
 foreach(['home_url'=>home_url('/'), 'site_url'=>site_url('/')] as $key => $destination) if(!empty($source[$key])){ $replacements[untrailingslashit($source[$key])] = untrailingslashit($destination); $replacements[trailingslashit($source[$key])] = trailingslashit($destination); }
 $object_ids = []; $imported_ids = []; $source_urls = []; $datasets = [];
 foreach(['pages','templates','globals'] as $part){
  if(!in_array($part, $parts, true)) continue;
  $datasets[$part] = hibuilder_site_kit_decode($zip, 'content/'.$part.'.json');
  foreach($datasets[$part] as $item) if(!empty($item['source_id']) && !empty($item['permalink'])) $source_urls[(int) $item['source_id']] = (string) $item['permalink'];
  hibuilder_site_kit_import_items($datasets[$part], $policy, $replacements, $media_ids, $object_ids, $imported_ids, $report);
 }
 hibuilder_site_kit_remap_object_references($imported_ids, $object_ids, $source_urls, $replacements);
 // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The action nonce is verified above.
 if(in_array('pages', $parts, true) && !empty($_POST['apply_site_setup']) && !empty($preview['manifest']['site_setup'])) hibuilder_site_kit_apply_site_setup($preview['manifest']['site_setup'], $object_ids, $report);
 if(in_array('typography', $parts, true)){
  $typography = hibuilder_site_kit_decode($zip, 'content/typography.json');
  if($policy === 'replace' || get_option('hibuilder_global_typography', null) === null) update_option('hibuilder_global_typography', hibuilder_sanitize_global_typography($typography), false); else $report['skipped']++;
 }
 $zip->close(); wp_delete_file($preview['path']); delete_transient('hibuilder_site_kit_'.$token);
 $report_token = strtolower(wp_generate_password(20, false, false)); set_transient('hibuilder_site_kit_report_'.$report_token, $report, HOUR_IN_SECONDS);
 wp_safe_redirect(admin_url('admin.php?page=hibuilder-site-kit&report='.$report_token)); exit;
});
