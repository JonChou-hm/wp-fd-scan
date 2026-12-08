<?php

class WPCAC_Plugin_Upgrader_Skin extends Plugin_Installer_Skin {

    var $feedback;
    var $error;

    function error( $error ) {
        $this->error = $error;
    }

    function feedback( $string, ...$args ) {
        // Suppress all feedback output for clean JSON responses
        // Store feedback for debugging if needed
        $this->feedback = $string;
    }

    function before() { }

    function after() { }

    function header() { }

    function footer() { }
}
