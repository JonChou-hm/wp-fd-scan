<?php
if (!defined('ABSPATH')) {
    exit;
}

class PROJMAFO_Template_Loader {

    public function __construct()
    {
        add_filter('template_include', [$this,'projmafo_load_cpt_templates']);
    }
    
    public function projmafo_load_cpt_templates($template) {
        
        if (is_singular('projmafo_projects')) {
            
            $plugin_template = PROJMAFO_PLUGIN_DIR . 'templates/single-projmafo_projects.php';
            
            if (file_exists($plugin_template)) {
                return $plugin_template;
            }
        }
        
        if (is_post_type_archive('projmafo_projects')) {
            
            $plugin_template = PROJMAFO_PLUGIN_DIR . 'templates/archive-projmafo_projects.php';
            
            if (file_exists($plugin_template)) {
                return $plugin_template;
            }
        }
        
        return $template;
    }
    
}
new PROJMAFO_Template_Loader();