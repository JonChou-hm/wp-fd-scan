<?php

class SideBarDisplay {

    public $auth;

    public function __construct() {
        $this->auth = new AuthRest;
    }

    public function render() {
        if($this->auth->checkAuth()['status'] !== 403 && $this->auth->checkAuth()['data']->data->hasOnBoarded !== 0) {
            if(get_current_screen()->action == "add") {
                require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Sidebar/NewPost.php');
            }
            if($this->auth->checkAuth()['data']->data->free_use_policy == 0) {
                require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Sidebar/FreeUsePolicy.php');
            }
            require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Sidebar/MetaBox.php');
        } elseif($this->auth->checkAuth()['data']->data->hasOnBoarded == 0) { 
            require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Sidebar/OnBoardingMetaBox.php');
        } else {
            require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Sidebar/LoggedoutMetaBox.php');
        }
    }
}