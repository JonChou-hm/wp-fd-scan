<?php
namespace PISOL\AAOT\ADMIN;

/**
 * Action Interface
 *
 * @package    PISOL
 * @subpackage PISOL/AAOT/ADMIN
 */

defined('ABSPATH') || exit; // Prevent direct access

/**
 * Interface Action
 * 
 * This interface defines the structure for all action classes in the plugin.
 * Any class implementing an action should implement these methods.
 * 
 * @since      1.0.0
 * @package    PISOL
 * @subpackage PISOL/AAOT/ADMIN
 */
abstract class Action {
    
    function __construct(){
        add_action('pisol_aaot_action_field', [$this, 'field'], 10);
        add_action('pisol_aaot_action_field_save', [$this, 'save'], 10, 3);

        // Add action hook for sending email when a tag is applied
        add_action('pisol_aaot_tag_applied', array($this, 'action'), 10, 4);
    }

    abstract public function  field($post);
    
    abstract public function  save($post_id, $post, $update);

    abstract public function  action($tag_id, $order_id, $source, $force = false);
}