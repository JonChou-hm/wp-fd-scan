<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

global $wpdb, $wppmfunction;

$user_id = get_current_user_id();
$table   = $wpdb->prefix . 'wppm_notifications';

$results = $wpdb->get_results(
    $wpdb->prepare(
        "SELECT * FROM $table
         WHERE user_id = %d
         AND is_read = 0
         ORDER BY created_at DESC",
        $user_id
    ),
    ARRAY_A
);

/*
 * Task links are stored when the notification is created, so resolve them again for
 * where the user is now: the frontend task page (Settings > Page Settings) when the bell
 * is clicked on the frontend, the backend task otherwise.
 */
$wppm_view = WPPM_Functions::wppm_is_frontend_request() ? 1 : '0';
foreach ( $results as $i => $notification ) {
    $query = array();
    wp_parse_str( (string) wp_parse_url( html_entity_decode( (string) $notification['link'] ), PHP_URL_QUERY ), $query );
    if ( ! empty( $query['task-id'] ) ) {
        $task_id = absint( $query['task-id'] );
    } elseif ( ! empty( $query['task_id'] ) ) {
        $task_id = absint( $query['task_id'] );
    } elseif ( ! empty( $query['id'] ) && isset( $query['page'] ) && $query['page'] === 'wppm-tasks' ) {
        $task_id = absint( $query['id'] );
    } else {
        continue;
    }
    if ( ! $task_id ) {
        continue;
    }
    $task_url = esc_url( $wppmfunction->get_task_url( $task_id, $wppm_view ) );
    $results[ $i ]['link']    = $task_url;
    $results[ $i ]['message'] = preg_replace( '/href="[^"]*"/', 'href="' . $task_url . '"', (string) $notification['message'] );
}

wp_send_json($results);
