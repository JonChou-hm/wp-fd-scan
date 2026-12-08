<?php

if ( ! defined( 'TGGH_URL' ) ) {
    exit;
}

// Date Properties
// ---------------

function tggh_date_readonly_field_content_1( $field_content, $field ) {
    if ( $field->type !== 'date' || empty( $field->tggh_date_readonly ) ) {
        return $field_content;
    }

    $input_id = 'input_' . (int) $field->formId . '_' . (int) $field->id;

    return preg_replace(
        '/<input(?=[^>]*\bid=([\'"])' . $input_id . '\1)/',
        '<input readonly="readonly"',
        $field_content,
        1
    );
}

add_filter( 'gform_field_content', 'tggh_date_readonly_field_content_1', 10, 2 );
