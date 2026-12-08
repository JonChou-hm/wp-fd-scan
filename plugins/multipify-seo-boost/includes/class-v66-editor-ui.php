<?php
if (!defined('ABSPATH')) exit;
class MPSEO_V66_Editor_UI {
 static function init(){add_filter('admin_body_class',[__CLASS__,'body_class']);}
 static function body_class($classes){if(!function_exists('get_current_screen'))return $classes;$s=get_current_screen();if(!$s)return $classes;if(in_array($s->base,['post','post-new'],true))$classes.=' mpseo-editor-ui-v66';if(in_array($s->base,['edit-tags','term'],true)&&!empty($s->taxonomy))$classes.=' mpseo-tax-ui-v66';return $classes;}
}
