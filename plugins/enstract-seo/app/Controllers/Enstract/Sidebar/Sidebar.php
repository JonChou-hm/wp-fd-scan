<?php

class Sidebar {

    protected $auth;

    public function __construct() {
        // Include the files for rendering the display.
        include_once('SideBarMetaBox.php');
        include_once('SideBarDisplay.php');
        
        add_action('add_meta_boxes', array($this, 'sidebar'));
    }

    function sidebar() {
        $sidebarDisplay = new SideBarDisplay();
        if(!empty($sidebarDisplay->auth->checkAuth()['data']->data->entity_setting->mine_entities)) {
            $meta_box = new SideBarMetaBox($sidebarDisplay, $sidebarDisplay->auth->checkAuth()['data']->data->entity_setting->mine_entities);
            call_user_func_array('add_meta_box', $meta_box->init());
        }
    }
}