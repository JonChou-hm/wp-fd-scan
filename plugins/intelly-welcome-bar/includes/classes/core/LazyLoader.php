<?php
if (!defined('ABSPATH')) exit;

class IWB_LazyLoader {
    //Facebook
    public function Facebook_getAdAccounts($accountId=0) {
        global $iwb;
        $result=$this->Facebook_getName();
        if($result!==FALSE) {
            return $result;
        }

        if($accountId===0 || (is_array($accountId) && count($accountId)==0)) {
            $accountId=$iwb->Utils->qs('parentId', '');
        }

        $result=array();
        $profile=$iwb->Options->getFacebookProfiles($accountId);
        if($profile!==FALSE && isset($profile['adAccounts'])) {
            $accounts=$profile['adAccounts'];
            foreach($accounts as $k=>$v) {
                if(!is_array($v) || !isset($v['name'])) {
                    $v=$k;
                } else {
                    $v=$v['name'].' ('.$k.')';
                }
                $result[]=array('id'=>$k, 'text'=>$v);
            }
        }
        return $result;
    }

    // execute()/executeJson() were removed: they invoked array($this, $action) with
    // $action supplied by the caller, i.e. arbitrary method dispatch on this object.
    // Nothing in the free build ever called them (there is no AJAX/REST endpoint), so
    // they were unreachable attack surface rather than working code.

    private function getArgs($parents, $size) {
        global $iwb;
        if($parents===0 || $parents=='' || (is_array($parents) && count($parents)==0)) {
            $parents=$iwb->Utils->qs('parentId', 0);
        }

        $result=FALSE;
        $parents=$iwb->Utils->toArray($parents);
        if(count($parents)==$size) {
            $result=$parents;
        }
        return $result;
    }
}