<?php

class RegisterMenu {

    // include functions to the construct method
    function __construct () {

    }

    function Enstract_Menu () {
        add_menu_page('Enstract', 'Enstract', 'manage_options', 'enstract', array($this,'enstract'), ENSTRACT_PLUGIN_URL . '/assets/img/Plugin-icon.svg', 75);
    }

    public function enstract() {
        require_once(ENSTRACT_PLUGIN_PATH . '/resources/views/Vue/index.php');
    }
}