<?php
namespace ArrkhiveMemory;
defined('ABSPATH') || exit;

/** Dedicated Gmail setup proof. No password is persisted outside the authenticated envelope. */
final class GmailSetup
{
    public const OPTION='arrkhive_memory_gmail_connection_v1';
    public const CURSOR='arrkhive_memory_gmail_cursor_v1';
    private const HOST='imap.gmail.com';
    private const ACTION='arrkhive_memory_gmail_setup';

    public static function hooks(): void
    {
        add_action('admin_post_'.self::ACTION,[self::class,'handle']);
    }

    private static function allowed(): bool
    {
        return !Core::paidActive() && !MailIntake::hasLegacyConfig() && current_user_can('manage_options') && is_ssl();
    }

    private static function key(): ?array
    {
        if (!function_exists('sodium_crypto_secretbox') || !function_exists('sodium_crypto_secretbox_open')) return null;
        if (!defined('ARRKHIVE_GMAIL_STORAGE_KEY')) return null;
        $source=constant('ARRKHIVE_GMAIL_STORAGE_KEY');
        if (!is_string($source)||!preg_match('/^[a-f0-9]{64}$/iD',$source)||count(array_unique(str_split(strtolower($source))))<12) return null;
        $key=hash_hkdf('sha256',hex2bin($source),SODIUM_CRYPTO_SECRETBOX_KEYBYTES,'arrkhive-memory/gmail-credential/v1/host');
        return ['key'=>$key,'mode'=>'host-v1'];
    }

    private static function envelopeId(array $material): string
    {
        return bin2hex(sodium_crypto_generichash('arrkhive-memory/gmail-credential/key-id/v1',$material['key'],16));
    }

    private static function unseal($saved): ?array
    {
        $key=self::key();
        if (!$key||!is_array($saved)||($saved['version']??null)!==1||($saved['mode']??null)!==$key['mode']||
            !is_string($saved['id']??null)||!hash_equals(self::envelopeId($key),$saved['id'])||!is_string($saved['blob']??null)||strlen($saved['blob'])>2048) return null;
        $bytes=base64_decode($saved['blob'],true);
        if ($bytes===false || strlen($bytes)<=SODIUM_CRYPTO_SECRETBOX_NONCEBYTES+SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
        $raw=sodium_crypto_secretbox_open(substr($bytes,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),substr($bytes,0,SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),$key['key']);
        sodium_memzero($key['key']);
        if ($raw===false) return null;
        $data=json_decode($raw,true,4);
        sodium_memzero($raw);
        if (!is_array($data)||!is_string($data['address']??null)||!self::address($data['address'])||
            !is_string($data['password']??null)||!preg_match('/^[a-z0-9]{16}$/iD',$data['password'])||!is_bool($data['active']??null)) return null;
        return $data;
    }

    private static function seal(array $state): bool
    {
        $key=self::key();
        if (!$key) return false;
        $raw=wp_json_encode($state);
        if (!is_string($raw)) return false;
        $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $saved=['version'=>1,'mode'=>$key['mode'],'id'=>self::envelopeId($key),
            'blob'=>base64_encode($nonce.sodium_crypto_secretbox($raw,$nonce,$key['key']))];
        sodium_memzero($raw);
        sodium_memzero($key['key']);
        update_option(self::OPTION,$saved,false);
        return get_option(self::OPTION,false)===$saved;
    }

    private static function address(string $address): bool
    {
        return strlen($address)<=80 && (bool)is_email($address) && (bool)preg_match('/^[a-z0-9][a-z0-9.]{0,63}@gmail\.com$/D',$address);
    }

    private static function config(array $data): array
    {
        return ['HOST'=>self::HOST,'USER'=>$data['address'],'PASSWORD'=>$data['password'],'managed'=>true];
    }

    private static function prerequisites(): bool
    {
        return is_ssl() && function_exists('imap_open') && self::key()!==null && MailIntake::lockingAvailable();
    }

    public static function forIntake(): ?array
    {
        // Existing manual configurations never use this entry point.
        if (!is_ssl() || !function_exists('imap_open')) return null;
        $saved=self::unseal(get_option(self::OPTION,false));
        if (!$saved||!$saved['active']||!is_array(get_option(self::CURSOR,false))) return null;
        return self::config($saved);
    }

    public static function perform(string $action,string $address='',string $password='',bool $consent=false): string
    {
        if (!self::allowed() || !in_array($action,['save','start','disconnect'],true)) return 'unavailable';
        if ($action!=='disconnect' && !self::prerequisites()) return 'unavailable';
        // One lock for tests, cursor writes, connection changes and actual importer, not a separate lock.
        try {
            return MailIntake::exclusively(static function()use($action,$address,$password,$consent): string {
                $stored=get_option(self::OPTION,false);
                if ($action==='disconnect') {
                    delete_option(self::OPTION);
                    if (get_option(self::OPTION,false)!==false) return 'failed';
                    delete_option(self::CURSOR);
                    return get_option(self::CURSOR,false)===false?'disconnected':'failed';
                }
                $old=self::unseal($stored);
                if ($stored!==false && !$old) return 'key_changed';
                if ($action==='save') {
                    $address=strtolower(trim($address));
                    $password=str_replace(' ','',$password);
                    if (!$consent||!self::address($address)||!preg_match('/^[a-z0-9]{16}$/iD',$password)) return 'bad_input';
                    // Change of mailbox needs deliberate disconnect; never lose working configuration during testing.
                    if ($old && $old['address']!==$address) return 'different_address';
                    $next=['address'=>$address,'password'=>$password,'active'=>false];
                    $status=MailIntake::statusOnly(self::config($next)); // No message search, fetch or flag writes.
                    $cursor=get_option(self::CURSOR,false);
                    if ($old && $old['active']) {
                        $identity=MailIntake::identity(self::config($next),$status);
                        if (!is_array($cursor)||($cursor['identity']??null)!==$identity||!is_int($cursor['uid']??null)||$cursor['uid']<0||$cursor['uid']>=$status->uidnext) return 'mailbox_changed';
                        $next['active']=true; // Successful same-address rotation keeps exact existing cutoff.
                    }
                    return self::seal($next)?($next['active']?'rotated':'tested'):'failed';
                }
                if (!$old||$old['active']) return 'unavailable'; // Never reset an active cutoff from this button.
                $config=self::config($old);
                $status=MailIntake::statusOnly($config);
                MailIntake::writeCursor(MailIntake::identity($config,$status),$status->uidnext-1,self::CURSOR);
                // If committing fails, an inactive saved envelope still disables intake.
                $old['active']=true;
                return self::seal($old)?'started':'failed';
            });
        } catch (\Throwable $error) {
            return 'failed'; // Do not surface credentials, server strings or mailbox content.
        }
    }

    public static function handle(): void
    {
        $method=isset($_SERVER['REQUEST_METHOD'])&&is_string($_SERVER['REQUEST_METHOD'])?sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])):'';
        if (!self::allowed() || $method!=='POST') wp_die(esc_html__('Gmail setup requires a site administrator on HTTPS.','arrkhive-memory'),'',403);
        check_admin_referer(self::ACTION);
        $op=isset($_POST['operation'])&&is_string($_POST['operation'])?sanitize_key(wp_unslash($_POST['operation'])):'';
        $user=isset($_POST['gmail_address'])&&is_string($_POST['gmail_address'])?sanitize_email(wp_unslash($_POST['gmail_address'])):'';
        // Domain-specific validation happens inside perform. Never place this value in an option, transient, URL or message.
        $secret=isset($_POST['gmail_app_password'])&&is_string($_POST['gmail_app_password'])?sanitize_text_field(wp_unslash($_POST['gmail_app_password'])):'';
        $consent=isset($_POST['dedicated'])&&$_POST['dedicated']==='1';
        unset($_POST['gmail_app_password'],$_REQUEST['gmail_app_password']);
        $result=self::perform($op,$user,$secret,$consent);
        if ($secret!=='' && function_exists('sodium_memzero')) sodium_memzero($secret);
        unset($secret);
        set_transient('arrkhive_gmail_setup_'.get_current_user_id(),$result,120);
        wp_safe_redirect(add_query_arg(['page'=>'arrkhive-memory-settings'],admin_url('admin.php')));
        exit;
    }

    public static function panel(): void
    {
        if (!current_user_can('manage_options')) return;
        echo '<h2 id="arrkhive-email-setup">'.esc_html__('Email setup: Connect a club Gmail address','arrkhive-memory').'</h2><p>'.esc_html__('Use a Gmail inbox dedicated to the archive, not a personal or main club inbox. Members can send stories and photos without a WordPress account. A steward checks the Inbox and approves them.','arrkhive-memory').'</p>';
        if (!is_ssl()) {
            echo '<p role="alert">'.esc_html__('Open the secure HTTPS admin page. If it still shows this warning, ask your host to check that WordPress recognises HTTPS. Do not enter a password here.','arrkhive-memory').'</p>';
            self::hostChecklist();
            return;
        }
        $stored=get_option(self::OPTION,false);$state=self::unseal($stored);
        $key='arrkhive_gmail_setup_'.get_current_user_id();$feedback=get_transient($key);
        $messages=[
            'tested'=>__('Gmail reached securely. No messages were read or imported. Start with new mail below before sharing the address.','arrkhive-memory'),
            'started'=>__('Ready for new mail. This existing inbox history was left alone. Share the address, then check the Arrkhive Inbox.','arrkhive-memory'),
            'rotated'=>__('The new app password works. The existing cutoff and saved records are unchanged.','arrkhive-memory'),
            'disconnected'=>__('Gmail disconnected here. Existing archive records remain. Revoke the app password in Google when no longer needed.','arrkhive-memory'),
            'bad_input'=>__('Confirm the dedicated address and enter its Gmail app password, not your Google account password.','arrkhive-memory'),
            'different_address'=>__('To change the address, disconnect the old mailbox first. Existing archive records are kept.','arrkhive-memory'),
            'key_changed'=>__('The website cannot decrypt its saved connection. Restore the previous key or disconnect and set up again. Nothing was imported.','arrkhive-memory'),
            'mailbox_changed'=>__('The mailbox identity changed. Existing settings and records were kept. Review with your site administrator before reconnecting.','arrkhive-memory'),
            'unavailable'=>__('Secure Gmail setup is not available on this page.','arrkhive-memory'),
            'failed'=>__('Could not complete the secure step. No messages were imported. Check the app password and ask your host to verify Gmail TLS and private storage.','arrkhive-memory'),
        ];
        if (is_string($feedback)&&isset($messages[$feedback])) echo '<p role="status">'.esc_html($messages[$feedback]).'</p>';
        if ($feedback) delete_transient($key);
        $imapReady=function_exists('imap_open');
        $encryptionReady=self::key()!==null;
        $storageReady=$imapReady && $encryptionReady ? MailIntake::lockingAvailable() : !is_wp_error(PrivateLocalFiles::root());
        if (!$imapReady || !$encryptionReady || !$storageReady) {
            echo '<p role="status">'.esc_html__('Email setup is not ready. Ask your website host to check the items below. No password is needed yet.','arrkhive-memory').'</p><ul class="ul-disc">';
            if (!$imapReady) echo '<li>'.esc_html__('Email support: enable PHP IMAP for the website.','arrkhive-memory').'</li>';
            if (!$encryptionReady) echo '<li>'.esc_html__('Password protection: enable PHP Sodium and configure the site encryption key.','arrkhive-memory').'</li>';
            if (!$storageReady) echo '<li>'.esc_html__('Private storage and file locking: try again after any mailbox check finishes. If this persists, ask your host to verify private storage and locking.','arrkhive-memory').'</li>';
            echo '</ul>';
            self::hostChecklist();
        } elseif ($stored!==false && !$state) {
            echo '<p role="alert">'.esc_html($messages['key_changed']).'</p>';
        } else {
            $address=$state['address']??'';
            if ($state && $state['active']) echo '<p><label for="arrkhive-share-gmail">'.esc_html__('Club email address to share','arrkhive-memory').'</label><br><input id="arrkhive-share-gmail" readonly value="'.esc_attr($address).'"></p>';
            if ($state && !$state['active']) {
                self::form('start');
                echo '<p>'.esc_html__('Start with new mail only. Messages already in this Gmail Inbox will not be imported.','arrkhive-memory').'</p>';
                submit_button(__('Start with new mail','arrkhive-memory'));echo '</form>';
            } else {
                echo '<p>'.esc_html__('In the dedicated Gmail account, turn on 2-Step Verification and create an app password for Arrkhive. Some accounts, including ones with Advanced Protection, do not offer app passwords. If Google does not offer one, stop here. Do not use your usual password or weaken the account’s security to continue.','arrkhive-memory').'</p>';
                echo '<p><a href="'.esc_url('https://support.google.com/accounts/answer/185833').'">'.esc_html__('Google’s guide to app passwords and eligible accounts','arrkhive-memory').'</a></p>';
                self::form('save');
                echo '<p><label for="arrkhive-gmail-address">'.esc_html__('Dedicated club Gmail address','arrkhive-memory').'</label><br><input id="arrkhive-gmail-address" name="gmail_address" type="email" maxlength="80" autocomplete="off" value="'.esc_attr($address).'" required'.($state?' readonly':'').'></p>';
                echo '<p><label for="arrkhive-gmail-key">'.esc_html__('Gmail app password (not your usual password)','arrkhive-memory').'</label><br><input id="arrkhive-gmail-key" name="gmail_app_password" type="password" maxlength="24" autocomplete="new-password" required></p>';
                echo '<p><label><input name="dedicated" type="checkbox" value="1" required> '.esc_html__('This is a dedicated archive inbox. Allow this website to connect to it securely over Google IMAP.','arrkhive-memory').'</label></p>';
                submit_button($state?__('Test and update app password','arrkhive-memory'):__('Test and save connection','arrkhive-memory'));echo '</form>';
            }
        }
        if ($stored!==false) {
            self::form('disconnect');
            echo '<p>'.esc_html__('Disconnecting here stops intake and removes the saved connection. It does not delete archive records or revoke anything at Google.','arrkhive-memory').'</p>';
            submit_button(__('Disconnect Gmail from this site','arrkhive-memory'),'secondary');echo '</form>';
        }
    }

    private static function hostChecklist(): void
    {
        echo '<details><summary>'.esc_html__('One-time checklist for your website host','arrkhive-memory').'</summary><ul class="ul-disc">';
        echo '<li>'.esc_html__('Confirm WordPress recognises HTTPS and the website’s PHP runtime has IMAP and Sodium.','arrkhive-memory').'</li>';
        echo '<li>'.esc_html__('Verify a trusted TLS connection from the website to imap.gmail.com on port 993. Do not disable certificate checks.','arrkhive-memory').'</li>';
        echo '<li>'.esc_html__('Protect the dedicated Arrkhive Memory directory under WordPress uploads from direct web access. Ensure file locking and private backups, and verify that no web alias or CDN exposes it.','arrkhive-memory').'</li>';
        echo '<li>'.esc_html__('Generate a unique random 32-byte key as 64 hexadecimal characters. Store it outside the WordPress database as ARRKHIVE_GMAIL_STORAGE_KEY and back it up securely. Do not send any keys, passwords or private paths to support.','arrkhive-memory').'</li></ul></details>';
    }

    private static function form(string $op): void
    {
        echo '<form method="post" action="'.esc_url(admin_url('admin-post.php','https')).'"><input type="hidden" name="action" value="'.esc_attr(self::ACTION).'"><input type="hidden" name="operation" value="'.esc_attr($op).'">';
        wp_nonce_field(self::ACTION);
    }
}
