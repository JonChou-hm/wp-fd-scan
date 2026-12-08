<?php
/**
 * Created by PhpStorm.
 * User: alessio
 * Date: 24/03/2015
 * Time: 08:45
 */
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

class IWB_Logger {
    var $name;
    var $context=array();

    var $allTime;
    var $time;
    var $profile;

    public function __construct($name='CAE') {
        if($name=='') $name='CAE';
        $this->name=$name;
        $this->time=-1;
        $this->allTime=-1;
        $this->profile='';
    }

    public function startTime($profile) {
        $this->info('TIME [startTime]=%s', $profile);
        $this->profile=$profile;
        $this->time=microtime(TRUE);
    }
    public function pauseTime() {
        if($this->time>0 && $this->profile!='') {
            $diff=round(microtime(TRUE)-$this->time, 3)*1000;
            if($diff!='' && $diff>0) {
                if($this->allTime<0) {
                    $this->allTime=0;
                }
                $this->allTime+=$diff;
                $this->info('TIME pauseTime [%s]=%s', $this->profile, $diff);
            }
        }
        $this->time=-1;
        $this->profile='';
    }
    public function stopTime() {
        global $iwb;
        $this->info('TIME [stopTime]=%s', $this->allTime);
        if($this->allTime>0) {
            $iwb->Options->updateMaxExecutionTime($this->allTime);
        }
    }

    public function pushContext($context) {
        array_push($this->context, $context);
    }
    public function popContext() {
        array_pop($this->context);
    }

    public function exception(Exception $ex) {
        $this->write('[EXCEPTION]', 'FILE=%s, LINE=%s, CODE=%s, MESSAGE=%s'
            , $ex->getFile(), $ex->getLine(), $ex->getCode(), $ex->getMessage());
    }
    public function fatal($message, $v1=NULL, $v2=NULL, $v3=NULL, $v4=NULL, $v5=NULL, $v6=NULL) {
        $what=$this->write('[FATAL]', $message, $v1, $v2, $v3, $v4, $v5, $v6);
        die($what);
    }
    public function debug($message, $v1=NULL, $v2=NULL, $v3=NULL, $v4=NULL, $v5=NULL, $v6=NULL) {
        $this->write('[DEBUG]', $message, $v1, $v2, $v3, $v4, $v5, $v6);
    }
    public function info($message, $v1=NULL, $v2=NULL, $v3=NULL, $v4=NULL, $v5=NULL, $v6=NULL) {
        $this->write('[INFO] ', $message, $v1, $v2, $v3, $v4, $v5, $v6);
    }
    public function error($message, $v1=NULL, $v2=NULL, $v3=NULL, $v4=NULL, $v5=NULL, $v6=NULL) {
        $this->write('[ERROR]', $message, $v1, $v2, $v3, $v4, $v5, $v6);
    }
    private function dump($v) {
        if(is_array($v) && count($v)==0) {
            $v='[]';
        }
        if($v!=NULL) {
            if(is_array($v) || is_object($v)) {
                $v=print_r($v, TRUE);
            }
        }
        if(is_bool($v)) {
            $v=($v ? 'TRUE' : 'FALSE');
        }
        return $v;
    }
    //Resolve the log file path, creating a protected directory on first use.
    //
    //The log used to be written to <plugin>/logs/<name>_<YYYYMM>.txt, which is inside
    //the web root and therefore fetchable at a fully predictable URL — the debug log
    //records remote request/response bodies, so that is an information disclosure.
    //It now lives under wp-content/uploads in a directory carrying deny rules for
    //Apache and IIS plus an index.php, mirroring what WordPress core does for its own
    //private upload directories. Returns '' when no writable protected location can be
    //established, in which case nothing is logged (logging is a debugging aid and must
    //never be the reason a request fails).
    private function getLogFilename() {
        if(!function_exists('wp_get_upload_dir') || !function_exists('wp_mkdir_p')) {
            return '';
        }
        $uploads=wp_get_upload_dir();
        if(!is_array($uploads) || empty($uploads['basedir'])) {
            return '';
        }

        $dir=rtrim($uploads['basedir'], '/\\').'/'.IWB_PLUGIN_SLUG.'-logs';
        if(!is_dir($dir) && !wp_mkdir_p($dir)) {
            return '';
        }

        //(re)create the guards if they are missing — cheap, and self-heals a directory
        //that was created by an older version or had its guards removed
        if(!file_exists($dir.'/index.php')) {
            @file_put_contents($dir.'/index.php', "<?php\n// Silence is golden.\n");
        }
        if(!file_exists($dir.'/.htaccess')) {
            $rules="# Apache 2.4+\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n"
                ."# Apache 2.2\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n";
            @file_put_contents($dir.'/.htaccess', $rules);
        }
        if(!file_exists($dir.'/web.config')) {
            $rules="<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration>\n\t<system.webServer>\n"
                ."\t\t<authorization>\n\t\t\t<deny users=\"*\" />\n\t\t</authorization>\n"
                ."\t</system.webServer>\n</configuration>\n";
            @file_put_contents($dir.'/web.config', $rules);
        }

        //keep the basename unguessable so the log stays private even where the deny
        //rules are not honoured (e.g. nginx, which reads neither of the files above)
        $name=preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$this->name);
        if($name==='') {
            $name='log';
        }
        $salt=get_option(IWB_PLUGIN_PREFIX.'LoggerSalt', '');
        if($salt==='' && function_exists('wp_generate_password')) {
            $salt=wp_generate_password(16, FALSE, FALSE);
            update_option(IWB_PLUGIN_PREFIX.'LoggerSalt', $salt, 'no');
        }
        $suffix=($salt==='' ? '' : '-'.$salt);

        return $dir.'/'.$name.'_'.date('Ym').$suffix.'.txt';
    }
    private function write($verbosity, $message, $v1=NULL, $v2=NULL, $v3=NULL, $v4=NULL, $v5=NULL, $v6=NULL) {
        global $iwb;

        $text=@sprintf($message
            , $this->dump($v1), $this->dump($v2), $this->dump($v3)
            , $this->dump($v4), $this->dump($v5), $this->dump($v6));
        $m=(int)microtime(true)%1000;
        $m=":".str_pad(''.$m, 3, "0", STR_PAD_LEFT);
        $message=date("d/m/Y H:i:s").$m." ".$verbosity." ";
        if(count($this->context)>0) {
            $message.='{'.$this->context[count($this->context)-1].'} ';
        }
        $message="\n".$message.$text;
        if(!$iwb->Options->isLoggerEnable()) {
            return $message;
        }

        $hasErrors=false;
        $filename=$this->getLogFilename();
        if ($filename==='' || !$handle = fopen($filename, 'a')) {
            $hasErrors=true;
        }

        if(!$hasErrors && fwrite($handle, $message)===FALSE) {
            $hasErrors=true;
        }

        if(!$hasErrors) {
            fflush($handle);
            fclose($handle);
        }
        return $message;
    }
}