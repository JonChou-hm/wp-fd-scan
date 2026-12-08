<?php
/**
 * Portal actor abstraction for dual authentication (WP user | portal viewer).
 *
 * @package SobiForms
 */

defined( 'ABSPATH' ) || exit;

/**
 * Represents an actor accessing the inbox (WP user or portal viewer).
 */
final class Sobiforms_Portal_Actor {

	/** @var string 'wp_user' | 'portal_viewer' */
	private $type;

	/** @var int|string WP user ID or viewer email */
	private $id;

	/** @var string Display name */
	private $display_name;

	/** @var string Email */
	private $email;

	/** @var array<int>|null Allowed form IDs (null = all forms) */
	private $allowed_form_ids;

	/** @var bool Portal viewers may start exports */
	private $export_allowed;

	/**
	 * @param string              $type             Actor type.
	 * @param int|string          $id               WP user ID or viewer email.
	 * @param string              $email            Email.
	 * @param string              $display_name     Display name.
	 * @param array<int>|null     $allowed_form_ids Allowed form IDs (null = all).
	 * @param bool                $export_allowed   Whether portal exports are allowed.
	 */
	public function __construct( $type, $id, $email, $display_name, $allowed_form_ids = null, $export_allowed = true ) {
		$this->type             = $type;
		$this->id               = $id;
		$this->email            = $email;
		$this->display_name     = $display_name;
		$this->allowed_form_ids = $allowed_form_ids;
		$this->export_allowed   = (bool) $export_allowed;
	}

	/**
	 * @return string
	 */
	public function get_type() {
		return $this->type;
	}

	/**
	 * @return int|string
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * @return string
	 */
	public function get_email() {
		return $this->email;
	}

	/**
	 * @return string
	 */
	public function get_display_name() {
		return $this->display_name;
	}

	/**
	 * @return array<int>|null
	 */
	public function get_allowed_form_ids() {
		return $this->allowed_form_ids;
	}

	/**
	 * Check if actor can access a specific form.
	 *
	 * @param int $form_id Form ID.
	 * @return bool
	 */
	public function can_access_form( $form_id ) {
		$form_id = absint( $form_id );
		if ( ! $form_id ) {
			return false;
		}

		// null = all forms allowed.
		if ( null === $this->allowed_form_ids ) {
			return true;
		}

		return in_array( $form_id, $this->allowed_form_ids, true );
	}

	/**
	 * Check if actor is a WP admin with full access.
	 *
	 * @return bool
	 */
	public function is_wp_admin() {
		return 'wp_user' === $this->type;
	}

	/**
	 * Check if actor is a portal viewer.
	 *
	 * @return bool
	 */
	public function is_portal_viewer() {
		return 'portal_viewer' === $this->type;
	}

	/**
	 * Whether this actor may start portal exports.
	 *
	 * @return bool
	 */
	public function can_export() {
		if ( $this->is_wp_admin() ) {
			return true;
		}
		return $this->export_allowed;
	}

	/**
	 * Serialize for JSON.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array() {
		return array(
			'type'           => $this->type,
			'id'             => $this->id,
			'email'          => $this->email,
			'displayName'    => $this->display_name,
			'allowedFormIds' => $this->allowed_form_ids,
			'canExport'      => $this->can_export(),
		);
	}
}
