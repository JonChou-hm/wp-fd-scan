<?php
/**
 * Shared owner of the existing manual-task/completion options. No PRO dependency.
 *
 * Why this file talks to $wpdb directly, and why that is not something to
 * "clean up": two writers ticking off the same task must not lose one of the
 * two edits. The Options API offers no row lock and no transaction, so the
 * store takes a named GET_LOCK, runs its reads and writes inside a real
 * READ COMMITTED transaction, and reads the option rows FOR UPDATE. Going
 * through get_option()/update_option() would put a cache in front of exactly
 * the rows the lock is protecting, which is the bug this class exists to fix.
 *
 * PRO 0.9.9 depends on this surface through class-workflow-free-contract.php
 * (ready/state/change_locked/transaction), so the shape of these calls is a
 * contract, not an implementation detail.
 *
 * Without InnoDB (ready() false) the dashboard's own writes still go through,
 * best effort as in 1.3.10: the same lock and validation, no transaction, the
 * last write wins. A coordinator (PRO) is refused there, it needs a transaction.
 *
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- see above: the lock and the transaction are the point of the class.
 * phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching -- caching a row that is being locked for update would defeat the lock.
 * phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- added_option/updated_option are core hook names on purpose: the transaction re-fires them after commit so existing option observers still see the change they would have seen through update_option(), and never see a rolled-back value.
 */
if (!defined('ABSPATH')) exit;
class TamRank_Manual_Task_Source
{
    const VERSION = 1;
    const TASKS = 'tam_rank_manual_tasks';
    const DONE = 'tam_rank_completed_quick_wins';
    const BYTES = 1048576;
    private static $locked = false;
    private static $best_effort = false;
    private static $changes = array();

    public static function manual_id($id) { return is_string($id) && preg_match('/^manual_[A-Za-z0-9][A-Za-z0-9_.:-]{0,151}$/D',$id); }
    public static function ready()
    {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s',$wpdb->options))==='InnoDB';
    }
    public static function lock_name() { global $wpdb; return 'tr_manual_'.substr(hash('sha256',DB_NAME.':'.$wpdb->prefix),0,40); }

    /** Trusted optional coordinator includes additional transactional participants.
     * It must invoke the callback inside a real transaction and return after commit/rollback.
     * No request may supply a coordinator. Fixed lock order: manual source, then coordinator.
     */
    public static function transaction(callable $callback, $coordinator = null)
    {
        global $wpdb;
        if (self::$locked) return self::error('manual_task_nested_transaction');
        $transactional=self::ready();
        if (!$transactional && $coordinator!==null) return self::error('manual_task_store_unavailable');
        $got=$wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s,0)',self::lock_name()));
        if ((string)$got!=='1') return ($transactional || (string)$got==='0') ? self::error('manual_task_busy',409) : self::error('manual_task_lock_unavailable');
        self::$locked=true; self::$best_effort=!$transactional; self::$changes=array();
        try {
            if ($coordinator!==null) $result=$coordinator($callback);
            elseif (!$transactional) $result=$callback();
            else {
                if ($wpdb->query('SET TRANSACTION ISOLATION LEVEL READ COMMITTED')===false || $wpdb->query('START TRANSACTION')===false) return self::error('manual_task_storage_failed');
                $result=$callback();
                if (is_wp_error($result)) $wpdb->query('ROLLBACK');
                elseif ($wpdb->query('COMMIT')===false) { $wpdb->query('ROLLBACK'); $result=self::error('manual_task_commit_uncertain'); }
            }
            self::invalidate();
            // Preserve existing option observers, but never publish rolled-back values.
            // Best effort rolls nothing back, so what was written is published.
            if (!is_wp_error($result) || self::$best_effort) foreach(self::$changes as $name=>$change) {
                if ($change['old']===null) do_action('added_option',$name,$change['new']);
                else do_action('updated_option',$name,$change['old'],$change['new']);
            }
            return $result;
        } catch(Throwable $error) {
            $wpdb->query('ROLLBACK');
            // A post-commit observer may have failed: never claim proven nonexecution.
            return self::error('manual_task_commit_uncertain');
        } finally {
            self::invalidate(); self::$changes=array(); self::$locked=false; self::$best_effort=false;
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)',self::lock_name()));
        }
    }
    private static function invalidate()
    {
        if (!self::$changes) return;
        foreach(array(self::TASKS,self::DONE,'alloptions','notoptions') as $key) wp_cache_delete($key,'options');
    }
    /** Bounded cache-free reads; no migration/default row created by a read. */
    private static function read($include_tasks = true)
    {
        global $wpdb;
        $lock=self::$locked && !self::$best_effort?' FOR UPDATE':'';
        // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $lock is one of two literals on the line above (' FOR UPDATE' or ''), never a value from the request; the two option names go through placeholders.
        $rows=$wpdb->get_results($wpdb->prepare("SELECT option_name,option_id,OCTET_LENGTH(option_value) AS bytes,
            CASE WHEN OCTET_LENGTH(option_value)<=1048576 THEN option_value ELSE NULL END AS value
            FROM $wpdb->options WHERE option_name IN (%s,%s) ORDER BY option_name$lock",$include_tasks?self::TASKS:self::DONE,self::DONE),ARRAY_A);
        // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($wpdb->last_error || !is_array($rows)) return self::error('manual_task_storage_failed');
        $data=array(self::TASKS=>array('value'=>null,'data'=>array()),self::DONE=>array('value'=>null,'data'=>array()));
        foreach($rows as $row) {
            if ((int)$row['bytes']>self::BYTES || !is_string($row['value'])) return self::error('manual_task_limit');
            $value=@unserialize($row['value'],array('allowed_classes'=>false,'max_depth'=>8));
            if (!is_array($value) || ($value && array_keys($value)!==range(0,count($value)-1))) return self::error('manual_task_source_changed',409);
            $data[$row['option_name']]=array('value'=>$row['value'],'data'=>$value);
        }
        $tasks=$data[self::TASKS]['data']; $done=$data[self::DONE]['data']; $ids=array();
        if (count($tasks)>5000 || count($done)>50000) return self::error('manual_task_limit');
        foreach($tasks as $task) {
            if (!is_array($task) || !self::manual_id($task['id'] ?? null) || isset($ids[$task['id']])
                || !is_string($task['title'] ?? null) || ($task['source'] ?? 'manual')!=='manual') return self::error('manual_task_source_changed',409);
            foreach($task as $key=>$value) if (!is_string($key) || (!is_string($value) && !is_int($value))) return self::error('manual_task_source_changed',409);
            if (isset($task['_revision']) && (!is_int($task['_revision']) || $task['_revision']<0 || $task['_revision']>=PHP_INT_MAX)) return self::error('manual_task_source_changed',409);
            $ids[$task['id']]=true;
        }
        foreach($done as $id) if (!is_string($id) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,159}$/D',$id)) return self::error('manual_task_source_changed',409);
        return $data;
    }
    private static function save($name,array $before,array $values)
    {
        global $wpdb;
        if (!self::$locked || !in_array($name,array(self::TASKS,self::DONE),true)) return self::error('manual_task_transaction_required');
        $raw=serialize($values);
        if (strlen($raw)>self::BYTES) return self::error('manual_task_limit');
        if ($before['value']===$raw || ($before['value']===null && !$values)) return true;
        if (self::$best_effort) {
            // No transaction to protect: write what this request computed, like update_option() in 1.3.10.
            $ok=$wpdb->query($wpdb->prepare("INSERT INTO $wpdb->options (option_name,option_value,autoload) VALUES (%s,%s,'off') ON DUPLICATE KEY UPDATE option_value=VALUES(option_value)",$name,$raw));
            if ($ok===false) return self::error('manual_task_storage_failed');
            self::$changes[$name]=array('old'=>$before['value']===null?null:$before['data'],'new'=>$values);
            return true;
        }
        if ($before['value']===null) $ok=$wpdb->query($wpdb->prepare("INSERT INTO $wpdb->options (option_name,option_value,autoload) VALUES (%s,%s,'off')",$name,$raw));
        else $ok=$wpdb->query($wpdb->prepare("UPDATE $wpdb->options SET option_value=%s WHERE option_name=%s AND BINARY option_value=BINARY %s",$raw,$name,$before['value']));
        if ($ok!==1) return self::error('manual_task_storage_failed');
        self::$changes[$name]=array('old'=>$before['value']===null?null:$before['data'],'new'=>$values);
        return true;
    }
    public static function state($id)
    {
        if (!self::manual_id($id)) return self::error('manual_task_unavailable',404);
        $data=self::read(); if(is_wp_error($data)) return $data;
        foreach($data[self::TASKS]['data'] as $task) if ($task['id']===$id) {
            if (strlen(serialize($task))>16384 || strlen($task['title'])>4000 || preg_match('//u',$task['title'])!==1) return self::error('manual_task_limit');
            $note=$task['description'] ?? '';
            if (!is_string($note) || strlen($note)>4000 || preg_match('//u',$note)!==1) return self::error('manual_task_limit');
            $completed=in_array($id,$data[self::DONE]['data'],true);
            return array('work_id'=>$id,'task'=>$task,'note'=>$note,'status'=>$completed?'completed':'open',
                'revision'=>hash('sha256',serialize(array($task,$completed))));
        }
        return self::error('manual_task_unavailable',404);
    }
    /** Work operations never create a task or mark an automatic task fixed. */
    public static function change_locked($id,$operation,$expected,$note=null)
    {
        if (!self::$locked) return self::error('manual_task_transaction_required');
        if (!in_array($operation,array('work.note','work.complete','work.reopen'),true)) return self::error('manual_task_invalid_request',400);
        $state=self::state($id); if(is_wp_error($state)) return $state;
        if (!is_string($expected) || !hash_equals($state['revision'],$expected)) return self::error('workflow_work_changed',409);
        if ($operation==='work.note' && (!is_string($note) || strlen($note)>4000 || preg_match('//u',$note)!==1
            || preg_match('/[\x00-\x08\x0B-\x1F\x7F]/',$note) || sanitize_textarea_field($note)!==$note)) return self::error('manual_task_invalid_request',400);
        $data=self::read(); if(is_wp_error($data)) return $data;
        $tasks=$data[self::TASKS]['data']; $done=$data[self::DONE]['data'];
        $changed=$operation==='work.note'?$state['note']!==$note:($state['status']==='completed')!==($operation==='work.complete');
        if ($changed) {
            foreach($tasks as &$task) if($task['id']===$id) {
                $task['_revision']=($task['_revision'] ?? 0)+1;
                if ($operation==='work.note') $task['description']=$note;
            }
            unset($task);
            if ($operation!=='work.note') {
                $done=array_values(array_diff($done,array($id)));
                if ($operation==='work.complete') $done[]=$id;
            }
            $saved=self::save(self::TASKS,$data[self::TASKS],$tasks); if(is_wp_error($saved)) return $saved;
            $saved=self::save(self::DONE,$data[self::DONE],$done); if(is_wp_error($saved)) return $saved;
        }
        $after=self::state($id); if(is_wp_error($after)) return $after;
        return $after+array('changed'=>$changed);
    }
    /** Existing dashboard creation, still authorisation-checked by its AJAX handler. */
    public static function add(array $task)
    {
        return self::transaction(function() use($task) {
            $data=self::read(); if(is_wp_error($data)) return $data;
            if (!self::manual_id($task['id'] ?? null) || !is_string($task['title'] ?? null) || $task['title']==='') return self::error('manual_task_invalid_request',400);
            $tasks=$data[self::TASKS]['data'];
            if (count($tasks)>=5000 || in_array($task['id'],array_column($tasks,'id'),true)) return self::error('manual_task_source_changed',409);
            $task['_revision']=1; $tasks[]=$task;
            $saved=self::save(self::TASKS,$data[self::TASKS],$tasks);
            if (is_wp_error($saved)) return $saved;
            $check=self::state($task['id']); return is_wp_error($check)?$check:$task;
        });
    }
    /** All existing checkbox writers share the option lock; aliases stay source-owned. */
    public static function complete($id,$completed)
    {
        return self::transaction(function() use($id,$completed) {
            if (!is_bool($completed) || !is_string($id) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,159}$/D',$id)) return self::error('manual_task_invalid_request',400);
            $data=self::read(self::manual_id($id)); if(is_wp_error($data)) return $data;
            if (self::manual_id($id)) {
                $state=self::state($id); if(is_wp_error($state)) return $state;
                $result=self::change_locked($id,$completed?'work.complete':'work.reopen',$state['revision']); if(is_wp_error($result)) return $result;
                $data=self::read(); if(is_wp_error($data)) return $data;
                return $data[self::DONE]['data'];
            }
            if (!class_exists('TamRank_Dashboard')) require_once TAM_RANK_PLUGIN_PATH.'admin/dashboard.php';
            $done=TamRank_Dashboard::with_task_completion($data[self::DONE]['data'],$id,$completed);
            $saved=self::save(self::DONE,$data[self::DONE],$done); return is_wp_error($saved)?$saved:$done;
        });
    }
    /** Rebinding costs a lock and an InnoDB store; a homepage with nothing to
     * rebind must not pay that, because its caller changes a core option. The
     * cache-free read below is a plain SELECT: no lock, no transaction.
     */
    public static function preserve_homepage()
    {
        $legacy=array('meta_title_homepage','focus_keyword_homepage');
        $data=self::read(false); if(is_wp_error($data)) return $data;
        if (!array_intersect($legacy,$data[self::DONE]['data'])) return true;
        return self::transaction(function() use($legacy) {
            $data=self::read(false); if(is_wp_error($data)) return $data;
            $done=$data[self::DONE]['data'];
            if (!class_exists('TamRank_Dashboard')) require_once TAM_RANK_PLUGIN_PATH.'admin/dashboard.php';
            foreach($legacy as $id) if(in_array($id,$done,true)) $done=TamRank_Dashboard::with_task_completion($done,$id,true);
            return self::save(self::DONE,$data[self::DONE],$done);
        });
    }
    private static function error($code,$status=503)
    {
        // Refreshing does not help when the database itself is the reason.
        if ($code==='manual_task_store_unavailable') $message=tamrank__('manual_task_store_unavailable','This action needs a database table that supports transactions (InnoDB), and this site\'s options table does not use it. Refreshing will not help; ask your host to convert the table to InnoDB.');
        elseif ($code==='manual_task_lock_unavailable') $message=tamrank__('manual_task_lock_unavailable','Your database refused the lock that keeps two edits of the task list apart, so this change was not saved. Refreshing will not help; ask your host to check the database.');
        else $message=__('The task could not be updated. Refresh and try again.','tam-rank');
        return new WP_Error($code,$message,array('status'=>$status));
    }
}
