<?php
namespace ArrkhiveMemory;

defined('ABSPATH') || exit;

/** Free local catalogue. Shares persisted record keys, not the paid implementation. */
final class Core
{
    public const TYPE = 'arrkhive_record';
    public const ACTIVITY_TYPE = 'arrkhive_activity';
    private static array $approval = [];
    private const META = ['_cap_summary', '_cap_continuity_importance', '_cap_steward_role', '_cap_handover_required', '_cap_handover_responsible_role', '_cap_handover_recurring_task', '_cap_handover_committee_area'];

    private static array $adminScreens = [];

    public static function paidActive(): bool
    {
        $active = array_merge((array) get_option('active_plugins', []), array_keys((array) get_site_option('active_sitewide_plugins', [])));
        return class_exists('CommunityArchivePlatform\\Plugin', false) || (bool) array_intersect($active, ['arrkhive/arrkhive.php', 'arrkhive-premium/arrkhive.php', 'community-archive-platform/community-archive-platform.php']);
    }

    public static function recordType(): string
    {
        return self::paidActive() ? RecordSchema::LEGACY_RECORD : self::TYPE;
    }

    public static function activate(bool $networkWide = false): void
    {
        if (is_multisite() && $networkWide) {
            wp_die(esc_html__('Activate Arrkhive Memory on each site that needs it. Network-wide activation is not supported.','arrkhive-memory'));
        }
        $definitions = [
            'arrkhive_owner' => ['Arrkhive Owner', ['arrkhive_view','arrkhive_contribute','arrkhive_review','arrkhive_manage','arrkhive_administer']],
            'arrkhive_manager' => ['Arrkhive Manager', ['arrkhive_view','arrkhive_contribute','arrkhive_review','arrkhive_manage']],
            'arrkhive_reviewer' => ['Arrkhive Reviewer', ['arrkhive_view','arrkhive_review']],
            'arrkhive_viewer' => ['Arrkhive Viewer', ['arrkhive_view']],
        ];
        foreach ($definitions as $key => [$name, $caps]) {
            $role = get_role($key);
            if (! $role) $role = add_role($key, $name, ['read' => true]);
            if ($role) foreach ($caps as $cap) $role->add_cap($cap);
        }
        $admin = get_role('administrator');
        if ($admin) foreach ($definitions['arrkhive_owner'][1] as $cap) $admin->add_cap($cap);
        // No changes to paid licences, provider credentials, legacy records or files.
    }

    public static function boot(): void
    {
        PrivateLocalFiles::registerHooks();
        $paid = self::paidActive();
        if (! RecordSchema::reconcile($paid)) {
            add_action('admin_notices', static function (): void {
                if (current_user_can('manage_options')) {
                    echo '<div class="notice notice-error"><p>' . esc_html__('Arrkhive stopped before opening records because its record update could not finish. Existing data was not removed. Check the database error log and reload this page.','arrkhive-memory') . '</p></div>';
                }
            });
            return;
        }
        add_action('admin_enqueue_scripts',[self::class,'styles']);
        add_action('admin_post_arrkhive_memory_export', [Export::class, 'handle']);
        if ($paid) {
            add_action('admin_notices', [self::class, 'coexistNotice']);
            add_action('admin_menu', static function () {
                self::$adminScreens[] = add_management_page(__('Saved Memory export', 'arrkhive-memory'), __('Saved Memory export', 'arrkhive-memory'), 'arrkhive_manage', 'arrkhive-memory-export', [self::class, 'settings']);
            });
            return; // Paid product owns its UI/post-type registration. Keep free private delivery/export available.
        }
        MailIntake::hooks();
        add_action('init', [self::class, 'register']);
        add_action('admin_menu', [self::class, 'menu']);
        add_action('add_meta_boxes', [self::class, 'boxes']);
        add_action('save_post_' . self::TYPE, [self::class, 'saveMeta']);
        add_action('transition_post_status', [self::class, 'published'], 10, 3);
        add_action('admin_post_arrkhive_memory_capture', [self::class, 'capture']);
        add_action('admin_post_arrkhive_memory_approve', [self::class, 'approveRequest']);
    }

    public static function register(): void
    {
        register_post_type(self::TYPE, [
            'labels' => ['name' => __('Records in Arrkhive', 'arrkhive-memory'), 'singular_name' => __('Record', 'arrkhive-memory'), 'add_new_item' => __('Add to Arrkhive', 'arrkhive-memory'), 'edit_item' => __('Edit record', 'arrkhive-memory')],
            'public' => false, 'publicly_queryable' => false, 'exclude_from_search' => true, 'show_in_rest' => false,
            'show_ui' => true, 'show_in_menu' => 'arrkhive-memory', 'rewrite' => false, 'has_archive' => false,
            'supports' => ['title','editor','excerpt'], 'map_meta_cap' => true,
            'capabilities' => [
                'edit_post'=>'edit_cap_archive_item','read_post'=>'read_cap_archive_item','delete_post'=>'delete_cap_archive_item',
                'edit_posts'=>'arrkhive_contribute','edit_others_posts'=>'arrkhive_review','publish_posts'=>'arrkhive_review',
                'read_private_posts'=>'arrkhive_view','delete_posts'=>'arrkhive_review','delete_private_posts'=>'arrkhive_review',
                'delete_published_posts'=>'arrkhive_review','delete_others_posts'=>'arrkhive_review',
                'edit_private_posts'=>'arrkhive_review','edit_published_posts'=>'arrkhive_contribute','create_posts'=>'arrkhive_contribute',
            ],
        ]);
        register_post_type(self::ACTIVITY_TYPE, ['public'=>false,'show_ui'=>false,'show_in_rest'=>false,'supports'=>['title']]);
    }

    public static function menu(): void
    {
        self::$adminScreens[] = add_menu_page(__('Arrkhive Memory', 'arrkhive-memory'), __('Arrkhive', 'arrkhive-memory'), 'arrkhive_view', 'arrkhive-memory', [self::class,'browse'], 'dashicons-archive');
        self::$adminScreens[] = add_submenu_page('arrkhive-memory', __('Browse Arrkhive', 'arrkhive-memory'), __('Browse', 'arrkhive-memory'), 'arrkhive_view', 'arrkhive-memory', [self::class,'browse']);
        self::$adminScreens[] = add_submenu_page('arrkhive-memory', __('Add to Arrkhive', 'arrkhive-memory'), __('Enter', 'arrkhive-memory'), 'arrkhive_contribute', 'arrkhive-memory-enter', [self::class,'enter']);
        self::$adminScreens[] = add_submenu_page('arrkhive-memory', __('Local storage and export', 'arrkhive-memory'), __('Storage and export', 'arrkhive-memory'), 'arrkhive_manage', 'arrkhive-memory-settings', [self::class,'settings']);
        $toolsHook=add_submenu_page(null,__('Optional paid tools','arrkhive-memory'),__('Optional paid tools','arrkhive-memory'),'arrkhive_view','arrkhive-memory-paid-tools',[OptionalTools::class,'page']);
        self::$adminScreens[] = $toolsHook;
        add_action('load-'.$toolsHook,static function(){global $title;$title=__('Optional paid tools','arrkhive-memory');});
        $recordHook=add_submenu_page(null, __('Record', 'arrkhive-memory'), __('Record', 'arrkhive-memory'), 'arrkhive_view', 'arrkhive-memory-record', [self::class,'record']);
        self::$adminScreens[] = $recordHook;
        add_action('load-'.$recordHook,static function(){self::recordIdForView();global $title;$title=__('Record','arrkhive-memory');});
    }

    public static function styles(string $hook = ''): void
    {
        $screen = get_current_screen();
        if (!in_array($hook,self::$adminScreens,true) && (!$screen || $screen->post_type!==self::TYPE)) return;
        wp_register_style('arrkhive-memory',false,[],ARRKHIVE_MEMORY_VERSION);
        wp_enqueue_style('arrkhive-memory');
        wp_add_inline_style('arrkhive-memory','.arrkhive-memory th,.arrkhive-memory td,.arrkhive-memory dd{overflow-wrap:anywhere}.arrkhive-memory input[type=file],.arrkhive-memory select{max-width:100%}.arrkhive-memory img{max-width:100%;height:auto}');
        if ($hook === 'toplevel_page_arrkhive-memory') {
            wp_enqueue_style('arrkhive-memory-browse',plugins_url('assets/browse.css',dirname(__DIR__).'/arrkhive-memory.php'),['arrkhive-memory'],ARRKHIVE_MEMORY_VERSION);
        }
    }

    public static function options(): array
    {
        return [
            '_cap_continuity_importance' => ['Reference'=>'Reference','Historical'=>'Historical','Important'=>'Important','Critical'=>'Critical'],
            '_cap_steward_role' => RoleRegistry::get_roles(),
            '_cap_handover_responsible_role' => RoleRegistry::get_roles(),
            '_cap_handover_recurring_task' => ['annual_membership_renewal'=>__('Annual membership renewal','arrkhive-memory'),'spring_show_setup'=>__('Spring show setup','arrkhive-memory'),'sponsor_reporting'=>__('Sponsor reporting','arrkhive-memory')],
            '_cap_handover_committee_area' => ['governance'=>__('Governance','arrkhive-memory'),'membership'=>__('Membership','arrkhive-memory'),'events'=>__('Events','arrkhive-memory'),'communications'=>__('Communications','arrkhive-memory')],
        ];
    }

    public static function labels(): array
    {
        return ['_cap_summary'=>__('Summary','arrkhive-memory'),'_cap_continuity_importance'=>__('Importance','arrkhive-memory'),'_cap_steward_role'=>__('Steward role','arrkhive-memory'),'_cap_handover_required'=>__('Handover required','arrkhive-memory'),'_cap_handover_responsible_role'=>__('Responsible role','arrkhive-memory'),'_cap_handover_recurring_task'=>__('Recurring task','arrkhive-memory'),'_cap_handover_committee_area'=>__('Committee area','arrkhive-memory')];
    }

    public static function boxes(): void
    {
        add_meta_box('arrkhive-memory-continuity', __('Continuity metadata','arrkhive-memory'), [self::class,'metadataBox'], self::TYPE);
    }

    public static function metadataBox(\WP_Post $post): void
    {
        wp_nonce_field('arrkhive_memory_meta_'.$post->ID,'arrkhive_memory_meta_nonce');
        echo '<input type="hidden" name="arrkhive_memory_metadata_present" value="1">';
        self::fields($post->ID);
        OptionalTools::render('metadata');
        echo '<p>'.esc_html__('Committee roles organise information; they do not grant or restrict access.','arrkhive-memory').'</p>';
    }

    private static function fields(int $id = 0): void
    {
        foreach (self::labels() as $key=>$label) {
            $raw = $id ? get_post_meta($id,$key,true) : '';
            if (!is_scalar($raw)) { echo '<p><strong>'.esc_html($label).'</strong><br>'.esc_html__('Saved structured value is retained. Use its original editor to change it.','arrkhive-memory').'</p>'; continue; }
            $value=(string)$raw;
            echo '<p><label for="'.esc_attr($key).'">'.esc_html($label).'</label><br>';
            if ($key === '_cap_summary') {
                echo '<textarea class="large-text" id="'.esc_attr($key).'" name="'.esc_attr($key).'" rows="3">'.esc_textarea($value).'</textarea>';
            } elseif ($key === '_cap_handover_required') {
                echo '<input type="checkbox" id="'.esc_attr($key).'" name="'.esc_attr($key).'" value="1" '.checked($value,'1',false).'>';
            } else {
                echo '<select id="'.esc_attr($key).'" name="'.esc_attr($key).'"><option value="">'.esc_html__('Not set','arrkhive-memory').'</option>';
                if ($value!==''&&!array_key_exists($value,self::options()[$key])) echo '<option value="'.esc_attr($value).'" selected>'.esc_html($value).' '.esc_html__('(saved value)','arrkhive-memory').'</option>';
                foreach (self::options()[$key] as $slug=>$text) echo '<option value="'.esc_attr($slug).'" '.selected($value,$slug,false).'>'.esc_html($text).'</option>';
                echo '</select>';
            }
            echo '</p>';
        }
    }

    /** Missing fields are preserved. The explicit checkbox marker alone permits unchecking. */
    public static function persistMeta(int $id, array $input): void
    {
        foreach (self::META as $key) {
            if (!is_scalar(get_post_meta($id,$key,true))) continue;
            if ($key === '_cap_handover_required') {
                if (isset($input['arrkhive_memory_metadata_present'])) update_post_meta($id,$key,isset($input[$key])?'1':'0');
            } elseif (isset($input[$key]) && is_scalar($input[$key])) {
                $value = sanitize_textarea_field((string)$input[$key]);
                if ($key === '_cap_summary' || $value === '' || array_key_exists($value,self::options()[$key]) || $value===(string)get_post_meta($id,$key,true)) update_post_meta($id,$key,$value);
            }
        }
    }

    public static function saveMeta(int $id): void
    {
        if (wp_is_post_revision($id) || wp_is_post_autosave($id) || ! current_user_can('edit_post',$id)
            || ! isset($_POST['arrkhive_memory_meta_nonce']) || ! is_string($_POST['arrkhive_memory_meta_nonce'])
            || ! wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['arrkhive_memory_meta_nonce'])),'arrkhive_memory_meta_'.$id)) return;
        self::persistMeta($id, wp_unslash($_POST));
    }

    public static function log(string $action, int $id, string $notes = ''): void
    {
        $log = wp_insert_post(['post_type'=>self::ACTIVITY_TYPE,'post_status'=>'publish','post_title'=>get_the_title($id),'post_author'=>get_current_user_id()],true);
        if (is_wp_error($log)) return;
        foreach (['_cap_activity_action'=>$action,'_cap_activity_object_type'=>self::TYPE,'_cap_activity_object_id'=>(string)$id,'_cap_activity_object_title'=>get_the_title($id),'_cap_activity_notes'=>$notes] as $key=>$value) update_post_meta($log,$key,sanitize_textarea_field($value));
    }

    private static function reviewed(int $id, string $notes): void
    {
        update_post_meta($id,'_cap_reviewed_by',(string)get_current_user_id());
        update_post_meta($id,'_cap_reviewed_date',current_time('mysql'));
        if ($notes !== '') update_post_meta($id,'_cap_review_notes',sanitize_textarea_field($notes));
        self::log('item_approved',$id,$notes);
    }

    public static function published(string $new, string $old, \WP_Post $post): void
    {
        if ($post->post_type === self::TYPE && $new === 'publish' && $old !== 'publish' && ! isset(self::$approval[$post->ID])
            && get_post_meta($post->ID,'_cap_reviewed_date',true) === '') self::reviewed($post->ID,(string)get_post_meta($post->ID,'_cap_review_notes',true));
    }

    public static function approve(int $id, string $notes = '')
    {
        if (! Access::canReview() || ! current_user_can('edit_post',$id) || get_post_type($id)!==self::TYPE || get_post_status($id)!=='draft') return new \WP_Error('arrkhive_memory_forbidden');
        self::$approval[$id] = true;
        try { $result=wp_update_post(['ID'=>$id,'post_status'=>'publish'],true); } finally { unset(self::$approval[$id]); }
        if (! is_wp_error($result)) self::reviewed($id,$notes);
        return $result;
    }

    public static function approveRequest(): void
    {
        $id=isset($_POST['record_id'])?absint($_POST['record_id']):0;
        check_admin_referer('arrkhive_memory_approve_'.$id);
        $notes=isset($_POST['notes'])&&is_string($_POST['notes'])?sanitize_textarea_field(wp_unslash($_POST['notes'])):'';
        $result=self::approve($id,$notes);
        if (is_wp_error($result)) wp_die(esc_html__('You cannot approve this record.','arrkhive-memory'),'',403);
        wp_safe_redirect(self::recordUrl($id)); exit;
    }

    public static function capture(): void
    {
        if (! Access::canContribute()) wp_die(esc_html__('You cannot add records.','arrkhive-memory'),'',403);
        check_admin_referer('arrkhive_memory_capture');
        $file = isset($_FILES['arrkhive_memory_file']) && is_array($_FILES['arrkhive_memory_file'])
            ? map_deep(wp_unslash($_FILES['arrkhive_memory_file']), 'sanitize_text_field') : [];
        $result=self::captureData(wp_unslash($_POST), $file);
        if (is_wp_error($result)) wp_die(esc_html($result->get_error_message()),'', ['response'=>400,'back_link'=>true]);
        wp_safe_redirect(self::recordUrl($result)); exit;
    }

    public static function captureData(array $input, array $file = [])
    {
        if (! Access::canContribute()) return new \WP_Error('arrkhive_memory_forbidden',__('You cannot add records.','arrkhive-memory'));
        $mode=isset($input['mode'])&&is_string($input['mode'])?sanitize_key($input['mode']):'note';
        if (! in_array($mode,['note','file','link'],true)) return new \WP_Error('arrkhive_memory_mode',__('Choose note, file or link.','arrkhive-memory'));
        // Never discard an attachment silently when the form defaults to a note.
        if ($mode!=='file' && (!empty($file['name']) || !empty($file['tmp_name']) || (isset($file['error']) && !in_array($file['error'],[UPLOAD_ERR_NO_FILE,(string)UPLOAD_ERR_NO_FILE],true)))) {
            return new \WP_Error('arrkhive_memory_attachment_mode',__('A file was selected, but the record type is not Private local file. Nothing was saved. Go back, choose Private local file and select your file again, or clear the file selection to save a note or link.','arrkhive-memory'));
        }
        $title=isset($input['title'])&&is_string($input['title'])?sanitize_text_field($input['title']):'';
        if ($title==='') return new \WP_Error('arrkhive_memory_title',__('Enter a record title.','arrkhive-memory'));
        $attachment=0;
        if ($mode==='file') {
            $attachment=PrivateLocalFiles::upload($file);
            if (is_wp_error($attachment)) return $attachment;
        }
        $location='';
        if ($mode==='link') {
            $location=isset($input['url'])&&is_string($input['url'])?esc_url_raw($input['url'],['https','http']):'';
            if (! $location || ! self::validReference($location)) return new \WP_Error('arrkhive_memory_link',__('Enter a valid HTTP or HTTPS reference URL.','arrkhive-memory'));
        }
        $content=isset($input['content'])&&is_string($input['content'])?self::safeContent($input['content']):'';
        $id=wp_insert_post(['post_type'=>self::TYPE,'post_status'=>'draft','post_title'=>$title,'post_content'=>$content,'post_excerpt'=>isset($input['_cap_summary'])&&is_string($input['_cap_summary'])?sanitize_textarea_field($input['_cap_summary']):''],true);
        if (is_wp_error($id)) { if ($attachment) wp_delete_attachment($attachment,true); return $id; }
        if ($attachment) {
            $parent=wp_update_post(['ID'=>$attachment,'post_parent'=>$id],true);
            if (is_wp_error($parent)) { wp_delete_attachment($attachment,true); wp_delete_post($id,true); return $parent; }
            update_post_meta($id,'_cap_attachment_id',(string)$attachment);
            $location=PrivateLocalFiles::location($attachment);
        }
        if ($location!=='') update_post_meta($id,'_cap_storage_location',$location);
        update_post_meta($id,'_cap_storage_provider_key',$mode==='link'?'external_link':'local_media');
        update_post_meta($id,'_cap_storage_provider',$mode==='file'?'Local storage':($mode==='link'?'External link':'Note'));
        self::persistMeta($id,$input);
        $source=$mode==='file'?'arrkhive_upload':($mode==='link'?'external_link':'quick_note');
        update_post_meta($id,'_cap_capture_source',$source);
        update_post_meta($id,'_cap_intake_source','arrkhive_upload');
        update_post_meta($id,'_cap_capture_date',current_time('mysql'));
        update_post_meta($id,'_cap_capture_user',(string)get_current_user_id());
        self::log('file_captured',$id);
        return $id;
    }

    /** Notes do not silently load remote images, email tracking pixels or CSS resources. */
    private static function safeContent(string $content): string
    {
        $allowed=[];
        foreach (['p','br','strong','em','b','i','ul','ol','li','blockquote','pre','code','h2','h3','h4','table','thead','tbody','tr','th','td'] as $tag) $allowed[$tag]=[];
        $allowed['a']=['href'=>true,'title'=>true];
        return wp_kses($content,$allowed);
    }

    private static function validReference(string $url): bool
    {
        $parts=wp_parse_url($url);
        return is_array($parts)&&in_array($parts['scheme']??'',['https','http'],true)&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass']);
    }

    private static function metaText(int $id,string $key): string
    {
        $value=get_post_meta($id,$key,true);
        return is_scalar($value)?(string)$value:(string)wp_json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    }

    private static function statusLabel(string $status): string
    {
        if ($status==='draft') return __('Inbox','arrkhive-memory');
        if ($status==='publish') return __('Saved to the private archive','arrkhive-memory');
        $object=get_post_status_object($status);
        return $object?$object->label:$status;
    }

    public static function recordUrl(int $id): string { return add_query_arg(['page'=>'arrkhive-memory-record','record_id'=>$id],admin_url('admin.php')); }

    public static function enter(): void
    {
        if (! Access::canContribute()) wp_die(esc_html__('You cannot add records.','arrkhive-memory'),'',403);
        echo '<div class="wrap arrkhive-memory"><h1>'.esc_html__('Add to Arrkhive','arrkhive-memory').'</h1><p>'.esc_html__('Add a note, paste an email into the notes, reference a link, or upload a private local file. New records enter Inbox review.','arrkhive-memory').'</p>';
        echo '<form method="post" enctype="multipart/form-data" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arrkhive_memory_capture">';
        wp_nonce_field('arrkhive_memory_capture');
        echo '<p><label for="title">'.esc_html__('Record title','arrkhive-memory').'</label><br><input class="regular-text" id="title" name="title" required maxlength="200"></p>';
        echo '<p><label for="mode">'.esc_html__('Record type','arrkhive-memory').'</label><br><select id="mode" name="mode"><option value="note">'.esc_html__('Note or pasted email','arrkhive-memory').'</option><option value="file">'.esc_html__('Private local file','arrkhive-memory').'</option><option value="link">'.esc_html__('External reference link','arrkhive-memory').'</option></select></p>';
        echo '<p><label for="file">'.esc_html__('File (up to 32 MiB, also limited by your host)','arrkhive-memory').'</label><br><input type="file" id="file" name="arrkhive_memory_file" aria-describedby="arrkhive-file-help" aria-label="'.esc_attr__('File (up to 32 MiB, also limited by your host)','arrkhive-memory').'"></p>';
        if (is_wp_error(PrivateLocalFiles::root())) echo '<p role="status">'.esc_html__('Private uploads are not configured on this host. Notes and links still work. Ask the administrator to review Storage and export. No public upload fallback is used.','arrkhive-memory').'</p>';
        echo '<p><label for="url">'.esc_html__('External reference URL','arrkhive-memory').'</label><br><input type="url" class="regular-text" id="url" name="url"></p>';
        echo '<p id="arrkhive-file-help">'.esc_html__('To attach a file, choose Private local file above. Notes can be included with the file.','arrkhive-memory').'</p>';
        echo '<p><label for="content">'.esc_html__('Notes or pasted email','arrkhive-memory').'</label><br><textarea id="content" name="content" class="large-text" rows="6"></textarea></p>';
        echo '<input type="hidden" name="arrkhive_memory_metadata_present" value="1">'; self::fields(); submit_button(__('Save to Inbox','arrkhive-memory')); echo '</form>'; OptionalTools::render('handover'); echo '</div>';
    }

    /** Only describe attachments this viewer may open through the private route. */
    private static function browseFiles(int $record): array
    {
        $mail = get_post_meta($record, '_cap_mail_attachment_ids', true);
        $ids = array_merge([get_post_meta($record, '_cap_attachment_id', true), get_post_thumbnail_id($record)],
            is_array($mail) ? array_slice($mail, 0, 5) : []);
        $files = [];
        foreach (array_unique(array_map('absint', $ids)) as $id) {
            if (! $id || get_post_type($id) !== 'attachment' || ! PrivateLocalFiles::canRead($record, $id)
                || ! PrivateLocalFiles::isPrivate($id) || ! current_user_can('read_post', $id)) continue;
            $files[$id] = wp_attachment_is_image($id) ? 'photo' : 'document';
        }
        return $files;
    }

    private static function browseKinds(int $record, array $files): array
    {
        $kinds = array_values(array_unique($files));
        if (get_post_meta($record, '_cap_intake_source', true) === 'mailbox_import') $kinds[] = 'email';
        if (get_post_meta($record, '_cap_storage_provider_key', true) === 'external_link') $kinds[] = 'link';
        if (!$kinds && get_post_meta($record, '_cap_capture_source', true) === 'quick_note') $kinds[] = 'note';
        return $kinds ?: ['other'];
    }

    /** Use a small, authorised preview of an image attached to this record. No cloud or embed fetches. */
    private static function browsePreview(array $files): array
    {
        foreach ($files as $id => $kind) {
            if ($kind !== 'photo') continue;
            $meta = wp_get_attachment_metadata($id);
            foreach (['medium', 'thumbnail', 'full'] as $variant) {
                $data = $variant === 'full' ? $meta : ($meta['sizes'][$variant] ?? []);
                $width = (int) ($data['width'] ?? 0);
                $height = (int) ($data['height'] ?? 0);
                if ($width < 1 || $height < 1 || max($width, $height) > 480
                    || ! PrivateLocalFiles::isInlineImage($id, $variant)) continue;
                $url = PrivateLocalFiles::url($id, $variant);
                if ($url === '') continue;
                $open = $url;
                foreach (['original','full'] as $preferred) {
                    if (PrivateLocalFiles::isInlineImage($id,$preferred)) {
                        $open = PrivateLocalFiles::url($id,$preferred);
                        break;
                    }
                }
                return [$url, $open, $width, $height, (string) get_post_meta($id, '_wp_attachment_image_alt', true)];
            }
        }
        return [];
    }

    public static function browse(): void
    {
        if (! Access::canView()) wp_die(esc_html__('You cannot view records.','arrkhive-memory'),'',403);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only catalogue filters; permissions are enforced before rendering or totals.
        $keyword=isset($_GET['keyword'])&&is_string($_GET['keyword'])?sanitize_text_field(wp_unslash($_GET['keyword'])):'';
        $inbox=isset($_GET['inbox'])&&$_GET['inbox']==='1';
        $kinds=[
            'photo'=>[__('Photo','arrkhive-memory'),__('Photos','arrkhive-memory'),'format-image'],
            'document'=>[__('Document','arrkhive-memory'),__('Documents','arrkhive-memory'),'media-document'],
            'email'=>[__('Email','arrkhive-memory'),__('Email','arrkhive-memory'),'email'],
            'link'=>[__('Link','arrkhive-memory'),__('Links','arrkhive-memory'),'admin-links'],
            'note'=>[__('Note','arrkhive-memory'),__('Notes','arrkhive-memory'),'edit'],
            'other'=>[__('Record','arrkhive-memory'),__('Other records','arrkhive-memory'),'media-default'],
        ];
        $sorts=[
            'newest'=>[__('Newest first','arrkhive-memory'),['date'=>'DESC','ID'=>'DESC']],
            'oldest'=>[__('Oldest first','arrkhive-memory'),['date'=>'ASC','ID'=>'ASC']],
            'title-asc'=>[__('Title A–Z','arrkhive-memory'),['title'=>'ASC','ID'=>'ASC']],
            'title-desc'=>[__('Title Z–A','arrkhive-memory'),['title'=>'DESC','ID'=>'DESC']],
        ];
        $kind=isset($_GET['kind'])&&is_string($_GET['kind'])?sanitize_key(wp_unslash($_GET['kind'])):'';
        if (!isset($kinds[$kind])) $kind='';
        $sort=isset($_GET['sort'])&&is_string($_GET['sort'])?sanitize_key(wp_unslash($_GET['sort'])):'';
        if (!isset($sorts[$sort])) $sort='newest';

        $args=['post_type'=>self::TYPE,'post_status'=>$inbox?['draft']:['publish','private','draft'],'posts_per_page'=>20,'paged'=>max(1,isset($_GET['paged'])?absint($_GET['paged']):1),'orderby'=>$sorts[$sort][1]];
        if ($keyword!=='') {
            $base=['post_type'=>self::TYPE,'post_status'=>$args['post_status'],'posts_per_page'=>10000,'fields'=>'ids'];
            $text=get_posts($base+['s'=>$keyword]);
            $meta=['relation'=>'OR']; foreach (self::META as $key) $meta[]=['key'=>$key,'value'=>$keyword,'compare'=>'LIKE'];
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Bounded10000-record metadata search is intentional for this local catalogue.
            $ids=array_unique(array_merge($text,get_posts($base+['meta_query'=>$meta])));
            $args['post__in']=$ids?:[0];
        }
        // Permission-filter IDs before pagination and totals; never leak unreadable draft counts.
        $permissionQuery=$args;unset($permissionQuery['paged']);
        $permissionQuery['posts_per_page']=10000;$permissionQuery['fields']='ids';
        $candidateIds=get_posts($permissionQuery);
        if ($candidateIds) _prime_post_caches($candidateIds,false,true);
        $readable=[];
        foreach ($candidateIds as $id) {
            if (!current_user_can('read_post',$id) || MailIntake::isStaging($id)) continue;
            if ($kind!=='') {
                $files=in_array($kind,['email','link'],true)?[]:self::browseFiles($id);
                if (!in_array($kind,self::browseKinds($id,$files),true)) continue;
            }
            $readable[]=$id;
        }
        $args['post__in']=$readable?:[0];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $query=new \WP_Query($args);
        $allUrl=admin_url('admin.php?page=arrkhive-memory');
        $viewArgs=[];
        if ($kind!=='') $viewArgs['kind']=$kind;
        if ($sort!=='newest') $viewArgs['sort']=$sort;
        $allUrl=add_query_arg($viewArgs,$allUrl);
        $inboxUrl=add_query_arg('inbox','1',$allUrl);
        $logo=plugins_url('assets/arrkhive-memory.png',dirname(__DIR__).'/arrkhive-memory.php');
        echo '<div class="wrap arrkhive-memory arrkhive-browse">';
        echo '<header class="arrkhive-browse-hero"><div class="arrkhive-browse-logo"><img alt="'.esc_attr__('Arrkhive Memory','arrkhive-memory').'" width="144" height="144" src="'.esc_url($logo).'"></div>';
        echo '<div class="arrkhive-browse-heading"><h1>'.esc_html($inbox?__('Inbox review','arrkhive-memory'):__('Browse Arrkhive','arrkhive-memory')).'</h1>';
        echo '<p>'.esc_html($inbox?__('Review new records before adding them to your organisation’s archive.','arrkhive-memory'):__('Find the records, notes and knowledge your organisation has preserved.','arrkhive-memory')).'</p>';
        if (Access::canContribute()) echo '<a class="arrkhive-browse-add" href="'.esc_url(admin_url('admin.php?page=arrkhive-memory-enter')).'">'.esc_html__('Add a record','arrkhive-memory').'</a>';
        echo '</div></header>';
        echo '<form class="arrkhive-browse-search" method="get" role="search" aria-label="'.esc_attr__('Search Arrkhive','arrkhive-memory').'"><input type="hidden" name="page" value="arrkhive-memory">'.($inbox?'<input type="hidden" name="inbox" value="1">':'');
        echo '<label for="keyword">'.esc_html__('Search Arrkhive','arrkhive-memory').'</label><p id="arrkhive-search-help">'.esc_html__('Search titles, notes and continuity metadata. Use the same button to apply filters and sorting.','arrkhive-memory').'</p>';
        echo '<div class="arrkhive-browse-search-row"><input id="keyword" type="search" name="keyword" aria-describedby="arrkhive-search-help" value="'.esc_attr($keyword).'">';
        submit_button(__('Search','arrkhive-memory'),'primary','submit',false);
        echo '</div>';
        echo '<div class="arrkhive-browse-controls"><label for="arrkhive-kind">'.esc_html__('Record type','arrkhive-memory').'</label><select id="arrkhive-kind" name="kind"><option value="">'.esc_html__('All types','arrkhive-memory').'</option>';
        foreach ($kinds as $value=>$labels) echo '<option value="'.esc_attr($value).'"'.selected($kind,$value,false).'>'.esc_html($labels[1]).'</option>';
        echo '</select><label for="arrkhive-sort">'.esc_html__('Sort by','arrkhive-memory').'</label><select id="arrkhive-sort" name="sort">';
        foreach ($sorts as $value=>$order) echo '<option value="'.esc_attr($value).'"'.selected($sort,$value,false).'>'.esc_html($order[0]).'</option>';
        echo '</select></div>';
        if ($keyword!=='') echo '<a class="arrkhive-browse-clear" href="'.esc_url($inbox?$inboxUrl:$allUrl).'">'.esc_html__('Clear search','arrkhive-memory').'</a>';
        echo '</form>';
        if ($keyword!=='') {
            $allUrl=add_query_arg('keyword',rawurlencode($keyword),$allUrl);
            $inboxUrl=add_query_arg('keyword',rawurlencode($keyword),$inboxUrl);
        }
        echo '<nav class="arrkhive-browse-nav" aria-label="'.esc_attr__('Archive view','arrkhive-memory').'"><a'.(!$inbox?' aria-current="page"':'').' href="'.esc_url($allUrl).'">'.esc_html__('All records','arrkhive-memory').'</a>';
        echo '<a'.($inbox?' aria-current="page"':'').' href="'.esc_url($inboxUrl).'">'.esc_html__('Inbox review','arrkhive-memory').'</a></nav>';
        if ($inbox) MailIntake::panel();
        $rows=[];
        foreach ($query->posts as $post) {
            if (! current_user_can('read_post',$post->ID)) continue;
            $references=get_post_meta($post->ID,'_cap_mail_external_references',true);
            $files=self::browseFiles($post->ID);
            $recordKinds=self::browseKinds($post->ID,$files);
            $filenames=[];
            foreach ($files as $id=>$type) {
                $path=PrivateLocalFiles::path($id,'original') ?: PrivateLocalFiles::path($id);
                if ($path!=='') $filenames[]=wp_basename($path);
            }
            $rows[]=[self::recordUrl($post->ID), get_the_title($post), self::statusLabel($post->post_status), self::metaText($post->ID,'_cap_continuity_importance'), RoleRegistry::get_role_label(self::metaText($post->ID,'_cap_steward_role')), get_the_date('', $post), is_array($references)&&$references!==[], self::browsePreview($files),$recordKinds,$filenames];
        }
        echo '<h2 class="arrkhive-browse-results">'.esc_html($keyword!==''?__('Search results','arrkhive-memory'):__('Records','arrkhive-memory')).'</h2>';
        if (! $rows) echo '<p class="arrkhive-browse-empty">'.esc_html__('No matching records you can read on this page.','arrkhive-memory').'</p>';
        else {
            echo '<ul class="arrkhive-memory-cards" aria-label="'.esc_attr__('Catalogue records','arrkhive-memory').'">';
            foreach ($rows as [$url,$title,$status,$importance,$role,$date,$hasEmailLinks,$preview,$recordKinds,$filenames]) {
                echo '<li><div class="arrkhive-browse-card-cap"><span class="dashicons dashicons-'.esc_attr($kinds[$recordKinds[0]][2]).'" aria-hidden="true"></span><span class="arrkhive-browse-status">'.esc_html($status).'</span></div>';
                if ($preview) {
                    [$src, $open, $width, $height, $alt] = $preview;
                    $photoLabel=sprintf(
                        /* translators: %s: photo description or record title. */
                        __('Open photo: %s','arrkhive-memory'),$alt!==''?$alt:($title!==''?$title:__('Untitled record','arrkhive-memory')));
                    echo '<a class="arrkhive-browse-card-photo" href="'.esc_url($open).'" aria-label="'.esc_attr($photoLabel).'"><img src="'.esc_url($src).'" width="'.esc_attr((string)$width).'" height="'.esc_attr((string)$height).'" alt="'.esc_attr($alt).'" loading="lazy" decoding="async"></a>';
                }
                echo '<div class="arrkhive-browse-card-body"><h3><a href="'.esc_url($url).'">'.esc_html($title!==''?$title:__('Untitled record','arrkhive-memory')).'</a></h3>';
                if ($filenames) echo '<p class="arrkhive-browse-filenames"><span class="screen-reader-text">'.esc_html__('Files:','arrkhive-memory').' </span>'.esc_html(implode(', ',$filenames)).'</p>';
                echo '<dl>';
                $kindLabel=implode(', ',array_map(static fn($value)=>$kinds[$value][0],$recordKinds));
                $details=[__('Type','arrkhive-memory')=>$kindLabel,__('Date added','arrkhive-memory')=>$date,__('Importance','arrkhive-memory')=>$importance,__('Steward role','arrkhive-memory')=>$role];
                if ($hasEmailLinks && !in_array('photo',$recordKinds,true)) $details[__('Email contents','arrkhive-memory')]=__('External links; no local photo available','arrkhive-memory');
                foreach ($details as $label=>$value) if ($value!=='') echo '<dt>'.esc_html($label).'</dt><dd>'.esc_html($value).'</dd>';
                echo '</dl></div></li>';
            }
            echo '</ul><details class="arrkhive-browse-list"><summary>'.esc_html__('Show list view','arrkhive-memory').'</summary><div class="arrkhive-browse-table-scroll" tabindex="0" role="region" aria-label="'.esc_attr__('Catalogue table','arrkhive-memory').'">';
            echo '<table class="widefat striped arrkhive-memory-record-table"><caption class="screen-reader-text">'.esc_html__('Catalogue records','arrkhive-memory').'</caption><thead><tr>';
            foreach ([__('Record','arrkhive-memory'),__('Type','arrkhive-memory'),__('Status','arrkhive-memory'),__('Importance','arrkhive-memory'),__('Steward role','arrkhive-memory')] as $col) echo '<th scope="col">'.esc_html($col).'</th>';
            echo '</tr></thead><tbody>';
            foreach ($rows as [$url,$title,$status,$importance,$role,$date,$hasEmailLinks,$preview,$recordKinds]) echo '<tr><td><a href="'.esc_url($url).'">'.esc_html($title!==''?$title:__('Untitled record','arrkhive-memory')).'</a></td><td>'.esc_html(implode(', ',array_map(static fn($value)=>$kinds[$value][0],$recordKinds))).'</td><td>'.esc_html($status).'</td><td>'.esc_html($importance).'</td><td>'.esc_html($role).'</td></tr>';
            echo '</tbody></table></div></details>';
        }
        $pagination=paginate_links(['base'=>($inbox?$inboxUrl:$allUrl).'%_%','format'=>'&paged=%#%','total'=>$query->max_num_pages,'current'=>$args['paged']]);
        if (is_string($pagination)) echo '<nav class="arrkhive-browse-pagination" aria-label="'.esc_attr__('Catalogue pages','arrkhive-memory').'">'.wp_kses_post($pagination).'</nav>';
        echo '</div>';
    }

    /** Also called by load-page before admin-header.php sends any response body. */
    private static function recordIdForView(): int
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only view; record type, view capability and read_post are checked immediately below.
        $id=isset($_GET['record_id'])?absint($_GET['record_id']):0;
        if (! Access::canView() || get_post_type($id)!==self::TYPE || get_post_status($id)==='trash' || MailIntake::isStaging($id) || ! current_user_can('read_post',$id)) wp_die(esc_html__('Record unavailable.','arrkhive-memory'),'',403);
        return $id;
    }

    public static function record(): void
    {
        $id=self::recordIdForView();
        $post=get_post($id); echo '<div class="wrap arrkhive-memory"><h1>'.esc_html(get_the_title($post)).'</h1>';
        $status=self::statusLabel($post->post_status);
        if ($post->post_status==='draft') $status=__('In Inbox: awaiting review.','arrkhive-memory');
        elseif ($post->post_status!=='publish') $status=__('Saved record: ','arrkhive-memory').$status;
        echo '<p role="status">'.esc_html($status).'</p>';
        echo '<p>'.esc_html(self::metaText($id,'_cap_summary')).'</p><div>'.wp_kses_post(wpautop(self::safeContent($post->post_content))).'</div>';
        $attachment=(int)get_post_meta($id,'_cap_attachment_id',true);
        $mailPhotos=get_post_meta($id,'_cap_mail_attachment_ids',true);
        $isEmail=get_post_meta($id,'_cap_intake_source',true)==='mailbox_import' && is_array($mailPhotos);
        $emailReview=$isEmail && $post->post_status==='draft';
        if ($isEmail) {
            echo '<p>'.esc_html__('Sent by (unverified): ','arrkhive-memory').esc_html(self::metaText($id,'_cap_mail_sender')).'</p>';
            echo '<p>'.esc_html__('Email date (as sent): ','arrkhive-memory').esc_html(self::metaText($id,'_cap_mail_date')).'</p>';
            $ignored=(int)get_post_meta($id,'_cap_mail_signature_images',true);
            if ($ignored) echo '<p>'.esc_html(sprintf(
                /* translators: Number of inline signature images not filed. */
                __('Inline signature images not saved: %d. The source email remains in the mailbox.','arrkhive-memory'),$ignored)).'</p>';
            if (!$mailPhotos) {
                echo '<p>'.esc_html__('No photo was saved from this email. To save a copy, ask the sender to attach the photo or upload it under Enter.','arrkhive-memory').'</p>';
                $refs=get_post_meta($id,'_cap_mail_external_references',true);
                if (is_array($refs)&&$refs) {
                    echo '<p>'.esc_html__('Unverified links from the source email (shown as text, not downloaded):','arrkhive-memory').'</p><ul>';
                    foreach (array_slice($refs,0,5) as $ref) if (is_string($ref)) echo '<li style="overflow-wrap:anywhere">'.esc_html($ref).'</li>';
                    echo '</ul>';
                }
            }
            foreach (array_slice($mailPhotos,0,5) as $photo) {
                $photo=absint($photo);
                if (!($photo && PrivateLocalFiles::isPrivate($photo) && (int)get_post_field('post_parent',$photo)===$id && PrivateLocalFiles::canRead($id,$photo))) continue;
                $url=PrivateLocalFiles::url($photo,MailIntake::photoVariant($photo));
                if (!$url) continue;
                echo '<figure><a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html(sprintf(
                    /* translators: Private photo name. */
                    __('Open original photo: %s','arrkhive-memory'),get_the_title($photo))).'</a>';
                if (PrivateLocalFiles::isInlineImage($photo)) echo wp_get_attachment_image($photo,'medium',false,['alt'=>get_the_title($photo)]);
                echo '</figure>';
            }
        } elseif ($attachment) {
            $private=PrivateLocalFiles::isPrivate($attachment);
            $url=$private?PrivateLocalFiles::url($attachment):wp_get_attachment_url($attachment);
            echo '<p>'.esc_html($private?__('Private local file. Arrkhive access required.','arrkhive-memory'):__('Legacy Media file: its URL may be public; it has not been migrated.','arrkhive-memory')).'</p>';
            $label=$private&&!PrivateLocalFiles::isInlineImage($attachment)?__('Download file','arrkhive-memory'):__('View file','arrkhive-memory');
            if ($url) echo '<p><a href="'.esc_url($url).'" target="_blank" rel="noopener noreferrer">'.esc_html($label).'</a></p>';
            if ($private&&PrivateLocalFiles::isInlineImage($attachment)) echo wp_get_attachment_image($attachment,'medium',false,['alt'=>get_the_title($id)]);
        } else {
            $location=(string)get_post_meta($id,'_cap_storage_location',true);
            $provider=sanitize_key((string)get_post_meta($id,'_cap_storage_provider_key',true));
            if ($provider==='') $provider=sanitize_key((string)get_post_meta($id,'_cap_storage_provider',true));
            if (in_array($provider,['google_drive','googledrive','dropbox'],true)) {
                echo '<p>'.esc_html__('Cloud file reference retained. Use the existing paid Arrkhive integration to open this file; no connection or reference has been removed.','arrkhive-memory').'</p>';
            } elseif ($location && self::validReference($location)) echo '<p><a href="'.esc_url($location).'" target="_blank" rel="noopener noreferrer">'.esc_html__('Open external reference','arrkhive-memory').'</a></p>';
        }
        // Protected extension point: permission was checked before output and again in this renderer.
        do_action('arrkhive_memory_record_actions',$id);
        if (get_post_meta($id,'_cap_handover_required',true)==='1') OptionalTools::render('handover');
        $canApprove=Access::canReview()&&current_user_can('edit_post',$id)&&$post->post_status==='draft';
        if ($canApprove && $emailReview) self::approvalForm($id,true);
        $hasMetadata=false;
        foreach (self::labels() as $key=>$label) {
            $value=self::metaText($id,$key);
            if ($emailReview && $value==='') continue;
            if ($key==='_cap_handover_required'&&in_array($value,['0','1'],true)) $value=$value==='1'?__('Yes','arrkhive-memory'):__('No','arrkhive-memory');
            elseif (isset(self::options()[$key][$value])) $value=self::options()[$key][$value];
            if (!$hasMetadata) { echo '<dl>'; $hasMetadata=true; }
            echo '<dt><strong>'.esc_html($label).'</strong></dt><dd>'.esc_html($value!==''?$value:__('Not set','arrkhive-memory')).'</dd>';
        }
        if ($hasMetadata) echo '</dl>';
        if (current_user_can('edit_post',$id)) echo '<p><a href="'.esc_url(get_edit_post_link($id)).'">'.esc_html__('Edit record','arrkhive-memory').'</a></p>';
        if ($canApprove && !$emailReview) self::approvalForm($id,false);
        echo '</div>';
    }

    private static function approvalForm(int $id,bool $email): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arrkhive_memory_approve"><input type="hidden" name="record_id" value="'.esc_attr($id).'">'; wp_nonce_field('arrkhive_memory_approve_'.$id);
        echo '<p><label for="notes">'.esc_html__('Review notes','arrkhive-memory').'</label><br><textarea id="notes" name="notes" rows="3" class="large-text"></textarea></p>'; submit_button($email?__('Add to Arrkhive','arrkhive-memory'):__('Approve into Arrkhive','arrkhive-memory')); echo '</form>';
    }

    public static function settings(): void
    {
        if (! Access::canManage()) wp_die(esc_html__('You cannot manage exports.','arrkhive-memory'),'',403);
        echo '<div class="wrap arrkhive-memory"><h1>'.esc_html__('Local storage and export','arrkhive-memory').'</h1>';
        echo '<p>'.esc_html__('Notes, links, catalogue search and continuity metadata do not need a licence or external account.','arrkhive-memory').'</p>';
        if (!self::paidActive() && !MailIntake::hasLegacyConfig() && current_user_can('manage_options')) echo '<p><a href="#arrkhive-email-setup">'.esc_html__('Jump to Email setup','arrkhive-memory').'</a></p>';
        $storageReady = ! is_wp_error(PrivateLocalFiles::root());
        echo '<h2>'.esc_html__('Private uploads','arrkhive-memory').'</h2><p role="status">'.esc_html($storageReady ? __('Known storage checks passed. Your host must also confirm that no web address, alias or CDN exposes this folder.','arrkhive-memory') : __('Notes and links are ready. Private file uploads need a one-time hosting setup.','arrkhive-memory')).'</p>';
        if (Access::canContribute()) echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=arrkhive-memory-enter')).'">'.esc_html__('Add a note or link','arrkhive-memory').'</a></p>';
        if (! $storageReady) {
            echo '<p>'.esc_html__('Send the request below to your website administrator or hosting support. No licence or paid upgrade is needed.','arrkhive-memory').'</p>';
            echo '<p><label for="arrkhive-host-request">'.esc_html__('Hosting setup request (select and copy)','arrkhive-memory').'</label><br><textarea id="arrkhive-host-request" class="large-text" rows="7" readonly>'.esc_textarea(__('Please block direct web access to the entire Arrkhive Memory folder under this site’s WordPress uploads directory. Check the origin, aliases, CDN and every active virtual host. Add the exact protected Arrkhive Memory folder URL to the ARRKHIVE_PROTECTED_UPLOAD_URLS array in wp-config.php. The upload root must exist and its protected subfolders must be readable and writable by PHP with mode 0700. Arrkhive checks denial with temporary dummy files before accepting new files. See the plugin readme for setup details. Do not move existing Media Library files or send credentials to support.','arrkhive-memory')).'</textarea></p>';
            echo '<p><a class="button" href="'.esc_url(admin_url('admin.php?page=arrkhive-memory-settings')).'">'.esc_html__('Check setup again','arrkhive-memory').'</a></p>';
        }
        echo '<p>'.esc_html__('Existing Media Library files are unchanged and may still be public. Arrkhive never falls back to public uploads. This version requires Unix-style hosting for private files.','arrkhive-memory').'</p>';
        if (!self::paidActive()) MailIntake::settings();
        OptionalTools::render('cloud');
        echo '<h2>'.esc_html__('Export saved information','arrkhive-memory').'</h2><p>'.esc_html__('Download authorised records and readable local originals with a status manifest. External files are listed, not fetched. The ZIP is not a WordPress backup or an automatic restore. Keep exports private: record text and notes are not scanned for secrets. Limits:32MiB per file,128MiB total files,8MiB record data.','arrkhive-memory').'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arrkhive_memory_export">'; wp_nonce_field('arrkhive_memory_export'); submit_button(__('Download local exit ZIP','arrkhive-memory')); echo '</form></div>';
    }

    public static function coexistNotice(): void
    {
        // Coexistence is an ongoing state, not a sitewide administrative alert.
        $screen = get_current_screen();
        if (! $screen || $screen->id !== 'tools_page_arrkhive-memory-export') return;
        if (current_user_can('activate_plugins')) echo '<div class="notice notice-info"><p>'.esc_html__('Arrkhive Memory is keeping private files and Saved Memory export available while the existing paid Arrkhive plugin owns the catalogue. Keep this core active for files created here; no paid product files or settings were changed.','arrkhive-memory').'</p></div>';
    }
}
