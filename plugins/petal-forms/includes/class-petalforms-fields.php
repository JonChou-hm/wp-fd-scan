<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry of field types. Every field here is available on every
 * install — no "Pro" gating on Phone, Date, Time, or Number.
 */
class PetalForms_Fields {

	public static function get_types() {
		return array(
			'text' => array(
				'label' => __( 'Single Line Text', 'petal-forms' ),
				'icon'  => 'dashicons-editor-textcolor',
			),
			'textarea' => array(
				'label' => __( 'Paragraph Text', 'petal-forms' ),
				'icon'  => 'dashicons-text-page',
			),
			'email' => array(
				'label' => __( 'Email', 'petal-forms' ),
				'icon'  => 'dashicons-email',
			),
			'phone' => array(
				'label' => __( 'Phone', 'petal-forms' ),
				'icon'  => 'dashicons-phone',
			),
			'number' => array(
				'label' => __( 'Number', 'petal-forms' ),
				'icon'  => 'dashicons-calculator',
			),
			'date' => array(
				'label' => __( 'Date', 'petal-forms' ),
				'icon'  => 'dashicons-calendar-alt',
			),
			'time' => array(
				'label' => __( 'Time', 'petal-forms' ),
				'icon'  => 'dashicons-clock',
			),
			'dropdown' => array(
				'label' => __( 'Dropdown', 'petal-forms' ),
				'icon'  => 'dashicons-menu-alt',
			),
			'radio' => array(
				'label' => __( 'Multiple Choice', 'petal-forms' ),
				'icon'  => 'dashicons-marker',
			),
			'checkbox' => array(
				'label' => __( 'Checkboxes', 'petal-forms' ),
				'icon'  => 'dashicons-yes',
			),
			'file' => array(
				'label' => __( 'File Upload', 'petal-forms' ),
				'icon'  => 'dashicons-upload',
			),
			'hidden' => array(
				'label' => __( 'Hidden Field', 'petal-forms' ),
				'icon'  => 'dashicons-hidden',
			),
			'html' => array(
				'label' => __( 'Paragraph / HTML', 'petal-forms' ),
				'icon'  => 'dashicons-editor-paragraph',
			),
		);
	}

	public static function types_with_choices() {
		return array( 'dropdown', 'radio', 'checkbox' );
	}

	public static function allowed_file_extensions() {
		return array( 'jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx', 'txt', 'zip' );
	}
}
