<?php
// no direct access
defined('ABSPATH') || die();

// Filters
$status = isset($_GET['lsd_report_status']) ? sanitize_key(wp_unslash($_GET['lsd_report_status'])) : '';
$source = isset($_GET['lsd_report_source']) ? sanitize_key(wp_unslash($_GET['lsd_report_source'])) : '';

?>
<?php echo LSD_Form::label([
    'for' => 'lsd-report-status',
    'class' => 'screen-reader-text',
    'title' => esc_html__('Report status', 'listdom'),
]); ?>
<?php echo LSD_Form::select([
    'name' => 'lsd_report_status',
    'id' => 'lsd-report-status',
    'value' => $status,
    'options' => [
        '' => esc_html__('All statuses', 'listdom'),
        'open' => esc_html__('Open', 'listdom'),
        'resolved' => esc_html__('Resolved', 'listdom'),
    ],
]); ?>

<?php echo LSD_Form::label([
    'for' => 'lsd-report-source',
    'class' => 'screen-reader-text',
    'title' => esc_html__('Report source', 'listdom'),
]); ?>
<?php echo LSD_Form::select([
    'name' => 'lsd_report_source',
    'id' => 'lsd-report-source',
    'value' => $source,
    'options' => [
        '' => esc_html__('All sources', 'listdom'),
        'website' => esc_html__('Website', 'listdom'),
        'api' => esc_html__('API', 'listdom'),
        'mobile' => esc_html__('Mobile App', 'listdom'),
    ],
]); ?>
