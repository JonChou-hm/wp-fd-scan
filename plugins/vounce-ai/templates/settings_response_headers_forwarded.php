<?php
if (!defined('ABSPATH')) {
    exit;
}
?>

<textarea
    name="<?php echo esc_attr(VounceAI_Config::VOUNCE_RESPONSE_HEADERS_FORWARDED_KEY); ?>"
    rows="<?php echo esc_attr(count($value)); ?>"
    data-default="<?php echo esc_attr(implode(PHP_EOL, (array) $default)); ?>"
    class="vai-settings-input"
><?php echo esc_textarea(implode(PHP_EOL, (array) $value)); ?></textarea>

<p class="description">
    <?php
    esc_html_e(
        'Each line represents an HTTP header sent by Vounce AI that is allowed to be forwarded to visitors.',
        'vounce-ai'
    );
    ?>

    <?php
    esc_html_e(
        'To forward all headers, set this field to',
        'vounce-ai'
    );
    ?>

    <code>*</code>.

    <strong>
        <?php esc_html_e('Note:', 'vounce-ai'); ?>
    </strong>

    <?php
    esc_html_e(
        'The following headers are always forwarded whether they are listed or not:',
        'vounce-ai'
    );
    ?>

    <?php
    $dynamic_config = get_option(
        VounceAI_Config::VOUNCE_DYNAMIC_CONFIG_CACHE_KEY,
        array()
    );

    $allowed_headers = isset(
        $dynamic_config['response_header_allow']
    )
        ? (array) $dynamic_config['response_header_allow']
        : array();

    $headers = array_map(
        function ($header) {
            return sprintf(
                '<code>%s</code>',
                esc_html($header)
            );
        },
        $allowed_headers
    );

    $header_output = '';

    if (!empty($headers)) {

        $last_header = end($headers);

        $remaining_headers = array_slice(
            $headers,
            0,
            -1
        );

        $header_output = implode(
            ', ',
            $remaining_headers
        );

        if (!empty($header_output)) {
            $header_output .=
                ' ' .
                esc_html__(
                    'and',
                    'vounce-ai'
                ) .
                ' ';
        }

        $header_output .=
            $last_header;
    }

    echo wp_kses_post(
        $header_output
    );
    ?>
</p>