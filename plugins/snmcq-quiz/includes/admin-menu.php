<?php
if (!defined('ABSPATH')) exit;

// Admin menu for adding questions
function snmcqs_quiz_admin_menu() {
    add_menu_page('SNMCQS Quiz', 'SNMCQS Quiz', 'manage_options', 'snmcqs-quiz', 'snmcqs_quiz_admin_page', 'dashicons-welcome-widgets-menus');

    add_submenu_page('snmcqs-quiz', 'Existing Questions', 'Existing Questions', 'manage_options', 'snmcqs-quiz-existingques', 'snmcqs_admin_existingques_page');

    // Separate page for user responses
    add_submenu_page('snmcqs-quiz', 'User Responses', 'User Responses', 'manage_options', 'snmcqs-quiz-user-responses', 'snmcqs_display_responses');
}

add_action('admin_menu', 'snmcqs_quiz_admin_menu');
