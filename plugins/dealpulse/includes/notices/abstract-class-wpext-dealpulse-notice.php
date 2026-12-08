<?php
/**
 * Abstract notice (WC_Notice pattern — extend for each admin notice).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base notice definition.
 */
abstract class WPEXT_Dealpulse_Notice {

	/** @var string alert|warning|upsell|info */
	/**
	 * @var mixed Summary.
	 */
	protected $type = 'info';

	/** @var int */
	/**
	 * @var mixed Summary.
	 */
	protected $priority = 50;

	/** @var bool */
	/**
	 * @var mixed Summary.
	 */
	protected $dismissible = false;

	/** @var string */
	/**
	 * @var mixed Summary.
	 */
	protected $dismiss_key = '';

	/** @var string alert|hero */
	/**
	 * @var mixed Summary.
	 */
	protected $layout = 'alert';

	/** @var string */
	/**
	 * @var mixed Summary.
	 */
	protected $group = 'system';

	/**
	 * Unique slug.
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * HTML-safe message body.
	 *
	 * @return string
	 */
	abstract public function get_message();

	/**
	 * Whether this notice should render.
	 *
	 * @return bool
	 */
	abstract public function condition();

	/**
	 * Summary.
	 * @return string
	 */
	public function get_type() {
		return sanitize_key( $this->type );
	}

	/**
	 * Summary.
	 * @return int
	 */
	public function get_priority() {
		return (int) $this->priority;
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_title() {
		return '';
	}

	/**
	 * Summary.
	 * @return string
	 */
	public function get_lead_text() {
		return '';
	}

	/**
	 * Action buttons.
	 *
	 * Each action:
	 * - text (string)
	 * - type: link|ajax|dismiss
	 * - url (link)
	 * - ajax_action (ajax)
	 * - variant: primary|secondary
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_actions() {
		return array();
	}

	/**
	 * Optional time window — override in scheduled notices.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_schedule() {
		return null;
	}

	/**
	 * Summary.
	 * @return bool
	 */
	protected function passes_schedule() {
		$schedule = apply_filters(
			'wpext_dealpulse_notice_schedule',
			$this->get_schedule(),
			$this->get_id()
		);

		return WPEXT_Dealpulse_Notice_Schedule::is_active( $schedule );
	}

	/**
	 * Alert notices can block deal editing until resolved.
	 *
	 * @return bool
	 */
	public function blocks_editing() {
		return 'alert' === $this->get_type();
	}

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public function to_array() {
		$buttons = array();
		foreach ( $this->get_actions() as $action ) {
			if ( empty( $action['text'] ) ) {
				continue;
			}
			$sanitized = WPEXT_Dealpulse_Security::sanitize_notice_button( $action );
			if ( ! empty( $sanitized ) ) {
				$buttons[] = $sanitized;
			}
		}

		$id = sanitize_key( $this->get_id() );

		return array(
			'id'             => $id,
			'type'           => $this->get_type(),
			'layout'         => sanitize_key( $this->layout ),
			'group'          => sanitize_key( $this->group ),
			'priority'       => $this->get_priority(),
			'title'          => $this->get_title(),
			'lead_text'      => $this->get_lead_text(),
			'message'        => $this->get_message(),
			'dismissible'    => (bool) $this->dismissible,
			'dismiss_key'    => $this->dismiss_key ? sanitize_key( $this->dismiss_key ) : 'notice_' . $id,
			'buttons'        => $buttons,
			'blocks_editing' => $this->blocks_editing(),
			'visible'        => $this->condition(),
		);
	}
}
