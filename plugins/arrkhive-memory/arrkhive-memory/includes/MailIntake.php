<?php
namespace ArrkhiveMemory;
defined('ABSPATH') || exit;

/** Opt-in, manual, read-only mailbox proof. Does not provision a mailbox. */
final class MailIntake
{
    public static function hooks(): void
    {
        add_action('admin_post_arrkhive_memory_mail_check',[self::class,'handle']);
        add_action('admin_post_arrkhive_memory_mail_test',[self::class,'handleTest']);
        GmailSetup::hooks();
    }

    public static function panel(): void
    {
        if (!Access::canReview()) return;
        $config=self::config();
        if (!$config) {
            echo '<p>'.esc_html__('Email intake is not connected. You can still add notes and photos under Enter.','arrkhive-memory').' ';
            if (!Core::paidActive() && !self::hasLegacyConfig() && current_user_can('manage_options')) {
                echo '<a href="'.esc_url(admin_url('admin.php?page=arrkhive-memory-settings#arrkhive-email-setup')).'">'.esc_html__('Open Email setup','arrkhive-memory').'</a>';
            } else {
                echo esc_html__('Ask your site administrator to connect the club address when ready.','arrkhive-memory');
            }
            echo '</p>';
            return;
        }
        if (!function_exists('imap_open') || is_wp_error(PrivateLocalFiles::root())) {
            echo '<p role="status">'.esc_html__('Mailbox checks are unavailable. Ask your site administrator to check email support and private storage. No mail has been changed.','arrkhive-memory').'</p>';
            return;
        }
        echo '<h2>'.esc_html__('Email sent to your archive','arrkhive-memory').'</h2><p>'.esc_html__('Check the club archive mailbox for new stories. Imported stories and photos wait here for review. Mail is not changed or deleted.','arrkhive-memory').'</p>';
        $report=get_transient('arrkhive_mail_report_'.get_current_user_id());
        if (is_array($report)) {
            delete_transient('arrkhive_mail_report_'.get_current_user_id());
            $summary=sprintf(
                /* translators: Imported, duplicate, and unsupported email counts. */
                __('Imported: %1$d. Already in Arrkhive: %2$d. Left in mailbox because format or size was unsupported: %3$d.','arrkhive-memory'),
                $report['imported'],$report['duplicate'],$report['unsupported']);
            echo '<p role="status">'.esc_html($summary).'</p>';
            if (!empty($report['initialised'])) echo '<p>'.esc_html__('Mailbox is ready. Only messages sent after this first check will be considered.','arrkhive-memory').'</p>';
            if (!empty($report['more'])) echo '<p>'.esc_html__('More messages remain. Check again to continue.','arrkhive-memory').'</p>';
            if (!empty($report['stopped'])) echo '<p role="alert">'.esc_html__('The check stopped without advancing past a failed message. Ask the site administrator to check the mailbox connection and private file storage.','arrkhive-memory').'</p>';
        }
        if (!empty($config['managed']) && (!is_array($report) || empty($report['imported']))) {
            echo '<p>'.esc_html__('Test email missing? In the dedicated Gmail account, check Spam. If your test email is there, mark it Not spam, make sure it is back in the Gmail Inbox, then check the mailbox here again.','arrkhive-memory').'</p>';
        }
        if (self::hasLegacyConfig() && !get_option('arrkhive_memory_mail_cursor')) echo '<p>'.esc_html__('Run Check mailbox once before inviting members to send emails. Existing mail will not be imported.','arrkhive-memory').'</p>';
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arrkhive_memory_mail_check">';
        wp_nonce_field('arrkhive_memory_mail_check');
        submit_button(__('Check mailbox','arrkhive-memory'),'secondary');
        echo '</form>';
    }

    public static function hasLegacyConfig(): bool
    {
        foreach (['HOST','USER','PASSWORD','TEST_SUBJECT','TEST_SENDER'] as $field) if (defined('ARRKHIVE_MAILBOX_'.$field)) return true;
        return false;
    }

    private static function config(): ?array
    {
        if (!self::hasLegacyConfig()) return GmailSetup::forIntake();
        $set=[];
        foreach (['HOST','USER','PASSWORD'] as $field) {
            $key='ARRKHIVE_MAILBOX_'.$field;
            if (!defined($key)||!is_string(constant($key))||constant($key)==='') return null;
            $set[$field]=constant($key);
        }
        // No brace, port, TLS switch, URL, IP literal or alternate mailbox supplied in config.
        if (strlen($set['HOST'])>253 || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/iD',$set['HOST'])) return null;
        if (defined('ARRKHIVE_MAILBOX_TEST_SUBJECT') || defined('ARRKHIVE_MAILBOX_TEST_SENDER')) {
            $subject=defined('ARRKHIVE_MAILBOX_TEST_SUBJECT')?constant('ARRKHIVE_MAILBOX_TEST_SUBJECT'):null;
            $sender=defined('ARRKHIVE_MAILBOX_TEST_SENDER')?constant('ARRKHIVE_MAILBOX_TEST_SENDER'):null;
            if (!is_string($subject)||!preg_match('/^Arrkhive QA [a-f0-9]{24,40}$/D',$subject)
                ||!is_string($sender)||!preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+$/D',$sender)||!is_email($sender)) return null;
            $set['scope']=['subject'=>$subject,'sender'=>strtolower($sender)];
        }
        return $set;
    }

    public static function settings(): void
    {
        if (!current_user_can('manage_options')) return;
        if (!self::hasLegacyConfig()) { GmailSetup::panel();return; }
        $config=self::config();
        echo '<h2>'.esc_html__('Connect a club email address','arrkhive-memory').'</h2><p>'.esc_html__('Members send stories and photos to an address your club already owns. They do not need a WordPress account. A steward checks the Inbox and approves what belongs in the archive.','arrkhive-memory').'</p>';
        if (!$config) {
            echo '<p>'.esc_html__('Not connected. Use a separate club mailbox and ask your host administrator to configure its credentials privately. Never use your personal inbox.','arrkhive-memory').'</p>';
            return;
        }
        if (!function_exists('imap_open') || is_wp_error(PrivateLocalFiles::root())) {
            echo '<p role="status">'.esc_html__('Configuration found, but PHP IMAP support and verified private file storage are required before you can connect.','arrkhive-memory').'</p>';
            return;
        }
        $address=defined('ARRKHIVE_MAILBOX_ADDRESS') && is_string(constant('ARRKHIVE_MAILBOX_ADDRESS'))?constant('ARRKHIVE_MAILBOX_ADDRESS'):'';
        if (is_email($address)) echo '<p><label for="arrkhive-share-address">'.esc_html__('Address to give members','arrkhive-memory').'</label><br><input type="text" class="regular-text" id="arrkhive-share-address" readonly value="'.esc_attr($address).'"></p>';
        if (!empty($config['scope'])) echo '<p>'.esc_html__('Synthetic test mode: only the configured test sender and subject can be imported.','arrkhive-memory').'</p>';
        $check=get_transient('arrkhive_mail_setup_'.get_current_user_id());
        if ($check==='pass') echo '<p role="status">'.esc_html__('Mailbox reached securely. No messages were fetched or changed. Have a steward check the Inbox once before sending the first story.','arrkhive-memory').'</p>';
        elseif ($check==='fail') echo '<p role="alert">'.esc_html__('Could not reach the mailbox securely. Ask your host to check the server and credentials. No mail was imported.','arrkhive-memory').'</p>';
        if ($check) delete_transient('arrkhive_mail_setup_'.get_current_user_id());
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php')).'"><input type="hidden" name="action" value="arrkhive_memory_mail_test">';
        wp_nonce_field('arrkhive_memory_mail_test');
        submit_button(__('Test secure connection (does not import)','arrkhive-memory'),'secondary');
        echo '</form>';
    }

    public static function handleTest(): void
    {
        if (Core::paidActive() || !self::hasLegacyConfig() || !current_user_can('manage_options')) wp_die(esc_html__('Mailbox setup requires a site administrator.','arrkhive-memory'),'',403);
        check_admin_referer('arrkhive_memory_mail_test');
        $config=self::config();
        $mailbox=null;$ok=false;
        if ($config && function_exists('imap_open') && ($lock=self::lock())!==false) {
            try { [$mailbox,$status]=self::connect($config);$ok=$status!==false; }
            catch (\Throwable $error) { $ok=false; }
            finally { self::close($mailbox);self::unlock($lock); }
        }
        set_transient('arrkhive_mail_setup_'.get_current_user_id(),$ok?'pass':'fail',120);
        wp_safe_redirect(add_query_arg(['page'=>'arrkhive-memory-settings'],admin_url('admin.php')));exit;
    }

    private static function connect(array $config): array
    {
        foreach ([IMAP_OPENTIMEOUT,IMAP_READTIMEOUT,IMAP_WRITETIMEOUT,IMAP_CLOSETIMEOUT] as $kind) imap_timeout($kind,8);
        $name='{'.$config['HOST'].':993/imap/ssl/validate-cert}INBOX';
        $mailbox=@imap_open($name,$config['USER'],$config['PASSWORD'],OP_READONLY,1,['DISABLE_AUTHENTICATOR'=>['GSSAPI']]);
        if (!$mailbox) throw new \RuntimeException('mail_open');
        try {
            $status=@imap_status($mailbox,$name,SA_UIDVALIDITY|SA_UIDNEXT);
            if (!$status||$status->uidvalidity<1||$status->uidnext<1) throw new \RuntimeException('mail_status');
            return [$mailbox,$status];
        } catch (\Throwable $error) { self::close($mailbox);throw $error; }
    }

    public static function statusOnly(array $config): \stdClass
    {
        $mailbox=null;
        try { [$mailbox,$status]=self::connect($config);return $status; }
        finally { self::close($mailbox); }
    }

    public static function identity(array $config,\stdClass $status): string
    {
        return hash('sha256',strtolower($config['HOST'])."\0".$config['USER']."\0".$status->uidvalidity.(isset($config['scope'])?"\0".serialize($config['scope']):''));
    }

    public static function lockingAvailable(): bool
    {
        $lock=self::lock();
        if ($lock===false) return false;
        self::unlock($lock);return true;
    }

    public static function exclusively(callable $function)
    {
        $lock=self::lock();
        if ($lock===false) throw new \RuntimeException('mail_lock');
        try { return $function(); }
        finally { self::unlock($lock); }
    }

    private static function close($mailbox): void
    {
        if ($mailbox) @imap_close($mailbox);
        @imap_errors();@imap_alerts();
    }

    public static function handle(): void
    {
        if (Core::paidActive() || !Access::canReview()) wp_die(esc_html__('Mailbox check not permitted.','arrkhive-memory'),'',403);
        check_admin_referer('arrkhive_memory_mail_check');
        $report=self::poll();
        set_transient('arrkhive_mail_report_'.get_current_user_id(),$report,120);
        wp_safe_redirect(add_query_arg(['page'=>'arrkhive-memory','inbox'=>1],admin_url('admin.php')));
        exit;
    }

    private static function poll(): array
    {
        $report=['imported'=>0,'duplicate'=>0,'unsupported'=>0,'stopped'=>false,'more'=>false];
        if (!function_exists('imap_open')||($lock=self::lock())===false) { $report['stopped']=true; return $report; }
        $mailbox=null;
        try {
            $config=self::config();
            if (!$config) throw new \RuntimeException('mail_not_connected');
            $cursorOption=!empty($config['managed'])?GmailSetup::CURSOR:'arrkhive_memory_mail_cursor';
            [$mailbox,$status]=self::connect($config);
            $identity=self::identity($config,$status);
            $prev=get_option($cursorOption,false);
            if ($prev===false) {
                if (!empty($config['managed'])) throw new \RuntimeException('mail_no_cutoff');
                self::writeCursor($identity,$status->uidnext-1,$cursorOption);
                $report['initialised']=true;
                return $report;
            }
            if (!is_array($prev)||($prev['identity']??null)!==$identity||!is_int($prev['uid']??null)||$prev['uid']<0||$prev['uid']>=$status->uidnext) {
                throw new \RuntimeException('mailbox_changed');
            }
            $cursor=$prev['uid'];
            $uids=[];
            if ($cursor<$status->uidnext-1) {
                // At most 100 candidate UIDs per check, even for a large or sparse mailbox.
                $limit=min($cursor+100,$status->uidnext-1);
                $sequence=($cursor+1).':'.$limit;
                if (!empty($config['scope'])) {
                    // Constants are strict ASCII and cannot escape quoted IMAP criteria.
                    @imap_errors();
                    // c-client's PHP search parser rejects the UID criterion. Restrict the
                    // server to synthetic identity fields, then intersect returned UIDs locally
                    // with the bounded new-only window before requesting any headers or bodies.
                    $matches=@imap_search($mailbox,'SUBJECT "'.$config['scope']['subject'].'" FROM "'.$config['scope']['sender'].'"',SE_UID);
                    if (@imap_errors() || (is_array($matches) && count($matches)>1000)) throw new \RuntimeException('mail_search');
                    $fresh=array_filter(array_map('intval',$matches?:[]),static fn(int $id): bool=>$id>$cursor && $id<=$limit);
                    $sequence=implode(',',$fresh);
                }
                $headers=$sequence===''?[]:@imap_fetch_overview($mailbox,$sequence,FT_UID);
                if ($headers===false || @imap_errors()) throw new \RuntimeException('mail_overview');
                foreach ($headers as $entry) {
                    $uid=(int)($entry->uid??0);
                    if ($uid<=$cursor || $uid>$limit || !isset($entry->size) || isset($uids[$uid])) throw new \RuntimeException('mail_overview');
                    // IMAP search may match substrings. Validate exact Subject and envelope From
                    // from the overview before fetching any matched message body.
                    if (!empty($config['scope'])) {
                        $subject=MailMessage::decodedHeader((string)($entry->subject??''));
                        $from=MailMessage::decodedHeader((string)($entry->from??''));
                        if (preg_match('/<([^<>]+)>$/D',$from,$m)) $from=$m[1];
                        if ($subject!==$config['scope']['subject'] || strtolower(trim($from))!==$config['scope']['sender']) continue;
                    }
                    $uids[$uid]=(int)$entry->size;
                }
                ksort($uids,SORT_NUMERIC);
                $handled=0;
                foreach ($uids as $uid=>$size) {
                    if ($handled>=3) break;
                    $handled++;
                    if ($size<1||$size>MailMessage::MAX_WIRE) $report['unsupported']++;
                    else {
                        $head=@imap_fetchheader($mailbox,$uid,FT_UID);
                        $body=@imap_body($mailbox,$uid,FT_UID|FT_PEEK);
                        if (!is_string($head)||!is_string($body)||$head===''||@imap_errors()) throw new \RuntimeException('mail_fetch');
                        try { $parsed=MailMessage::parse($head.$body); }
                        catch (\DomainException $error) { $parsed=null; }
                        $r=$parsed===null?'unsupported':self::save($parsed);
                        $report[$r]++;
                    }
                    $cursor=$uid;
                    self::writeCursor($identity,$cursor,$cursorOption);
                }
                if ($handled===count($uids)) {
                    $cursor=$limit;
                    self::writeCursor($identity,$cursor,$cursorOption);
                }
            }
            $report['more']=$cursor<$status->uidnext-1;
        } catch (\Throwable $error) {
            // Never surface server strings, message text or credentials in a URL or error log.
            $report['stopped']=true;
        } finally {
            self::close($mailbox);
            self::unlock($lock);
        }
        return $report;
    }

    public static function writeCursor(string $identity,int $uid,string $option): void
    {
        if (!in_array($option,['arrkhive_memory_mail_cursor',GmailSetup::CURSOR],true)) throw new \RuntimeException('mail_cursor');
        $value=['identity'=>$identity,'uid'=>$uid];
        update_option($option,$value,false);
        if (get_option($option)!==$value) throw new \RuntimeException('mail_cursor');
    }

    private static function lock()
    {
        $root=PrivateLocalFiles::root();
        if (is_wp_error($root)) return false;
        $path=$root.'/.arrkhive-email-import.lock';
        if (is_link($path)) return false;
        $old=umask(0077);
        try {
            // WP_Filesystem has no lock or stream-handle operations. Keep the kernel advisory lock
            // on this fixed file in the verified private root, never an address or message-derived path.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Native stream required for flock and automatic release on process exit.
            $handle=@fopen($path,'c+b');
        }
        finally { umask($old); }
        if (!$handle) return false;
        if (!flock($handle,LOCK_EX|LOCK_NB)) { self::unlock($handle); return false; }
        return $handle;
    }

    private static function unlock($handle): void
    {
        flock($handle,LOCK_UN);
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes the native flock handle, including unsuccessful lock attempts.
        fclose($handle);
    }

    // Internal QA/mailer adapter entry; browser route never accepts caller-supplied MIME.
    public static function importRaw(string $raw): string
    {
        if (Core::paidActive()||!Access::canReview()||($lock=self::lock())===false) throw new \RuntimeException('import_unavailable');
        try { return self::save(MailMessage::parse($raw)); }
        finally { self::unlock($lock); }
    }

    public static function photoVariant(int $attachment): string
    {
        return !empty(wp_get_attachment_metadata($attachment)['original_image'])?'original':'full';
    }

    public static function isStaging(int $id): bool
    {
        return get_post_status($id)==='auto-draft'&&str_starts_with((string)get_post_field('post_name',$id,'raw'),'arrkhive-email-');
    }

    private static function save(array $message): string
    {
        global $wpdb;
        $slug='arrkhive-email-'.$message['fingerprint'];
        // Both lookups run under the same exclusive lock. Explicit statuses include hidden
        // stages and trash: discarding an archive record is not consent to recreate it on replay.
        $query=['post_type'=>Core::TYPE,'post_status'=>array_values(get_post_stati()),'posts_per_page'=>2,
            'fields'=>'ids','cache_results'=>false,'update_post_meta_cache'=>false,
            'update_post_term_cache'=>false,'suppress_filters'=>false,'arrkhive_mail_replay_lookup'=>true];
        $bySlug=get_posts($query+['name'=>$slug]);
        if ($wpdb->last_error) throw new \RuntimeException('replay_lookup');
        // Exact fingerprint lookup covers trash (whose slug WordPress can rewrite).
        // It fetches at most two IDs, so ambiguous data fails closed before any write.
        $byFingerprint=get_posts($query+['meta_query'=>[['key'=>'_cap_mail_fingerprint','value'=>$message['fingerprint'],'compare'=>'=']]]);
        if ($wpdb->last_error) throw new \RuntimeException('replay_lookup');
        $ids=array_values(array_unique(array_merge($bySlug,$byFingerprint)));
        if (count($ids)>1) throw new \RuntimeException('replay_lookup');
        $id=(int)($ids[0]??0);
        if ($id) {
            $record=get_post($id);
            if (!$record) throw new \RuntimeException('replay_missing');
            if ($record->post_status!=='auto-draft') return 'duplicate';
            if ($record->post_name!==$slug) throw new \RuntimeException('replay_state');
            // Roll back only private files attached to this exact hidden, unfinished import.
            foreach (get_posts(['post_type'=>'attachment','post_status'=>'inherit','post_parent'=>$id,'posts_per_page'=>6,'fields'=>'ids']) as $photo) {
                if (!PrivateLocalFiles::isPrivate($photo)||!wp_delete_attachment($photo,true)) throw new \RuntimeException('recovery_attachment');
            }
        } else {
            $subject=sanitize_text_field($message['subject'])?:__('Email to Arrkhive','arrkhive-memory');
            $id=wp_insert_post(wp_slash(['post_type'=>Core::TYPE,'post_author'=>0,'post_status'=>'auto-draft','post_name'=>$slug,'post_title'=>$subject,'post_content'=>esc_html($message['story'])]),true);
            if (!is_int($id)||!$id) throw new \RuntimeException('mail_record');
        }
        $photos=[];
        try {
            if (get_post_field('post_name',$id,'raw')!==$slug) throw new \RuntimeException('mail_stage_identity');
            foreach ($message['photos'] as $photo) {
                $attachment=PrivateLocalFiles::fromBytes($photo['name'],$photo['bytes'],$id);
                if (!is_int($attachment)||!$attachment) throw new \RuntimeException('mail_photo_store');
                $photos[]=$attachment;
                $path=PrivateLocalFiles::path($attachment,self::photoVariant($attachment));
                if (!$path||hash_file('sha256',$path)!==hash('sha256',$photo['bytes'])) throw new \RuntimeException('mail_photo_integrity');
            }
            $meta=[
                '_cap_mail_fingerprint'=>$message['fingerprint'],
                '_cap_mail_sender'=>trim((string)preg_replace('/[\x00-\x1f\x7f]/',' ',$message['from'])),
                '_cap_mail_date'=>sanitize_text_field($message['date']),
                '_cap_mail_signature_images'=>(string)$message['signature_images'],
                '_cap_mail_attachment_ids'=>$photos,
                '_cap_mail_external_references'=>$message['references'],
                '_cap_capture_source'=>'mailbox_import',
                '_cap_intake_source'=>'mailbox_import',
                '_cap_capture_date'=>current_time('mysql'),
                '_cap_capture_user'=>(string)get_current_user_id(),
                '_cap_storage_provider_key'=>'local_media',
                '_cap_storage_provider'=>'Mailbox',
            ];
            if ($photos) $meta['_cap_attachment_id']=(string)$photos[0];
            foreach ($meta as $key=>$value) {
                update_post_meta($id,$key,wp_slash($value));
                if (get_post_meta($id,$key,true)!==$value) throw new \RuntimeException('mail_metadata');
            }
            if (wp_update_post(['ID'=>$id,'post_status'=>'draft'],true)!==$id || get_post_status($id)!=='draft') throw new \RuntimeException('mail_commit');
        } catch (\Throwable $error) {
            // A native callback may fail after storage committed: never remove committed files.
            if (get_post_status($id)==='auto-draft') foreach ($photos as $attachment) wp_delete_attachment($attachment,true);
            throw $error;
        }
        Core::log('mailbox_email_imported',$id);
        return 'imported';
    }
}
