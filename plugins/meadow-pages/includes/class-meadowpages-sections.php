<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Central registry of section types. Each type declares its own settings
 * schema (used to generate the builder's right-hand settings panel) and
 * default values (used when a section is first added).
 */
class MeadowPages_Sections {

	public static function get_types() {
		return array(
			'hero' => array(
				'label' => __( 'Hero', 'meadow-pages' ),
				'description' => __( 'Eyebrow, headline, subheadline, and an email opt-in or button.', 'meadow-pages' ),
				'icon' => 'layout',
				'defaults' => array(
					'eyebrow'     => __( 'Free 5-Day Email Course', 'meadow-pages' ),
					'headline'    => __( 'Grow a newsletter people actually open', 'meadow-pages' ),
					'subheadline' => __( 'Five short lessons on subject lines, list building, and automation.', 'meadow-pages' ),
					'show_form'   => true,
					'button_label' => __( 'Join Free', 'meadow-pages' ),
					'trust_line'  => __( 'Join [number] readers already growing. No spam, unsubscribe anytime.', 'meadow-pages' ),
				),
				'fields' => array(
					'eyebrow'      => array( 'type' => 'text', 'label' => __( 'Eyebrow text', 'meadow-pages' ) ),
					'headline'     => array( 'type' => 'text', 'label' => __( 'Headline', 'meadow-pages' ) ),
					'subheadline'  => array( 'type' => 'textarea', 'label' => __( 'Subheadline', 'meadow-pages' ) ),
					'show_form'    => array( 'type' => 'toggle', 'label' => __( 'Show email opt-in form', 'meadow-pages' ) ),
					'button_label' => array( 'type' => 'text', 'label' => __( 'Button label', 'meadow-pages' ) ),
					'trust_line'   => array( 'type' => 'text', 'label' => __( 'Trust line (below the form)', 'meadow-pages' ) ),
				),
			),
			'stats' => array(
				'label' => __( 'Stats Strip', 'meadow-pages' ),
				'description' => __( 'Up to three short numbers with labels.', 'meadow-pages' ),
				'icon' => 'bars',
				'defaults' => array(
					'items' => array(
						array( 'value' => '[Number]', 'label' => __( 'Readers growing', 'meadow-pages' ) ),
						array( 'value' => '[Percent]', 'label' => __( 'Average open rate', 'meadow-pages' ) ),
						array( 'value' => '[Time]', 'label' => __( 'To your first result', 'meadow-pages' ) ),
					),
				),
				'fields' => array(
					'items' => array( 'type' => 'stat_list', 'label' => __( 'Stats', 'meadow-pages' ) ),
				),
			),
			'features' => array(
				'label' => __( 'Feature Grid', 'meadow-pages' ),
				'description' => __( 'A row of cards, each with an icon, title, and description.', 'meadow-pages' ),
				'icon' => 'grid',
				'defaults' => array(
					'title'    => __( 'What you\'ll learn', 'meadow-pages' ),
					'subtitle' => __( 'Three days of the course, distilled.', 'meadow-pages' ),
					'items'    => array(
						array( 'title' => __( 'Subject lines that get opened', 'meadow-pages' ), 'description' => __( 'The specific patterns that pull people out of a crowded inbox.', 'meadow-pages' ) ),
						array( 'title' => __( 'List building without ads', 'meadow-pages' ), 'description' => __( 'Three free channels that reliably bring in real subscribers.', 'meadow-pages' ) ),
						array( 'title' => __( 'Automation that runs itself', 'meadow-pages' ), 'description' => __( 'Set up a welcome sequence once and let it work for you.', 'meadow-pages' ) ),
					),
				),
				'fields' => array(
					'title'    => array( 'type' => 'text', 'label' => __( 'Section title', 'meadow-pages' ) ),
					'subtitle' => array( 'type' => 'text', 'label' => __( 'Section subtitle', 'meadow-pages' ) ),
					'items'    => array( 'type' => 'feature_list', 'label' => __( 'Features', 'meadow-pages' ) ),
				),
			),
			'testimonial' => array(
				'label' => __( 'Testimonial', 'meadow-pages' ),
				'description' => __( 'A single quote with name and role.', 'meadow-pages' ),
				'icon' => 'quote',
				'defaults' => array(
					'quote' => __( '[Add a real quote from a real customer here.]', 'meadow-pages' ),
					'name'  => __( '[Customer name]', 'meadow-pages' ),
					'role'  => __( '[Their role or business]', 'meadow-pages' ),
				),
				'fields' => array(
					'quote' => array( 'type' => 'textarea', 'label' => __( 'Quote', 'meadow-pages' ) ),
					'name'  => array( 'type' => 'text', 'label' => __( 'Name', 'meadow-pages' ) ),
					'role'  => array( 'type' => 'text', 'label' => __( 'Role / description', 'meadow-pages' ) ),
				),
			),
			'countdown' => array(
				'label' => __( 'Countdown', 'meadow-pages' ),
				'description' => __( 'A live countdown to a date and time you set, with a headline and button.', 'meadow-pages' ),
				'icon' => 'clock',
				'defaults' => array(
					'eyebrow'  => __( 'Next cohort starts soon', 'meadow-pages' ),
					'headline' => __( "Reserve your seat — it's free", 'meadow-pages' ),
					'target'   => gmdate( 'Y-m-d\TH:i', strtotime( '+7 days' ) ),
					'button_label' => __( 'Save My Seat', 'meadow-pages' ),
					'button_url'   => '#',
					'note' => __( "No credit card. Cancel anytime — there's nothing to cancel.", 'meadow-pages' ),
				),
				'fields' => array(
					'eyebrow'      => array( 'type' => 'text', 'label' => __( 'Eyebrow text', 'meadow-pages' ) ),
					'headline'     => array( 'type' => 'text', 'label' => __( 'Headline', 'meadow-pages' ) ),
					'target'       => array( 'type' => 'datetime', 'label' => __( 'Counts down to', 'meadow-pages' ) ),
					'button_label' => array( 'type' => 'text', 'label' => __( 'Button label', 'meadow-pages' ) ),
					'button_url'   => array( 'type' => 'text', 'label' => __( 'Button link', 'meadow-pages' ) ),
					'note'         => array( 'type' => 'text', 'label' => __( 'Small print below the button', 'meadow-pages' ) ),
				),
			),
			'faq' => array(
				'label' => __( 'FAQ Accordion', 'meadow-pages' ),
				'description' => __( 'Expandable question and answer pairs.', 'meadow-pages' ),
				'icon' => 'list',
				'defaults' => array(
					'title' => __( 'Questions', 'meadow-pages' ),
					'items' => array(
						array( 'question' => __( 'Is it actually free?', 'meadow-pages' ), 'answer' => __( "Yes — all five lessons, no credit card required.", 'meadow-pages' ) ),
						array( 'question' => __( 'How long does each lesson take?', 'meadow-pages' ), 'answer' => __( 'About 10 minutes, plus one small action.', 'meadow-pages' ) ),
					),
				),
				'fields' => array(
					'title' => array( 'type' => 'text', 'label' => __( 'Section title', 'meadow-pages' ) ),
					'items' => array( 'type' => 'faq_list', 'label' => __( 'Questions', 'meadow-pages' ) ),
				),
			),
			'html' => array(
				'label' => __( 'Custom HTML', 'meadow-pages' ),
				'description' => __( 'Drop in your own markup or embed code.', 'meadow-pages' ),
				'icon' => 'code',
				'defaults' => array(
					'content' => '',
				),
				'fields' => array(
					'content' => array( 'type' => 'code', 'label' => __( 'HTML', 'meadow-pages' ) ),
				),
			),
			'footer' => array(
				'label' => __( 'Footer', 'meadow-pages' ),
				'description' => __( 'Copyright line and an optional credit link.', 'meadow-pages' ),
				'icon' => 'footer',
				'defaults' => array(
					'copyright' => sprintf( /* translators: %s: current year */ __( '© %s Your Company. All rights reserved.', 'meadow-pages' ), gmdate( 'Y' ) ),
					'show_credit' => false,
				),
				'fields' => array(
					'copyright'   => array( 'type' => 'text', 'label' => __( 'Copyright line', 'meadow-pages' ) ),
					'show_credit' => array( 'type' => 'toggle', 'label' => __( 'Show a small "Made with Meadow Pages" link (off by default)', 'meadow-pages' ) ),
				),
			),
		);
	}

	public static function get_type( $type ) {
		$types = self::get_types();
		return isset( $types[ $type ] ) ? $types[ $type ] : null;
	}

	public static function get_defaults( $type ) {
		$def = self::get_type( $type );
		return $def ? $def['defaults'] : array();
	}
}
