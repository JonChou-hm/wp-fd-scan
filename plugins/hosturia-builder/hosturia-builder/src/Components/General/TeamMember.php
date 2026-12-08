<?php
/**
 * Team member widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\General;

use Hosturia\Builder\Icons\IconLibrary;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A person: photo, name, role, a short text and links to their profiles.
 * Only the links that are filled in are shown.
 */
final class TeamMember extends AbstractWidget {

	// Profile links: setting id => [ icon, label ].
	private const LINKS = array(
		'website'   => array( 'globe', 'Website' ),
		'x'         => array( 'brand-x', 'X' ),
		'instagram' => array( 'brand-instagram', 'Instagram' ),
		'facebook'  => array( 'brand-facebook', 'Facebook' ),
		'whatsapp'  => array( 'brand-whatsapp', 'WhatsApp' ),
	);

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'team-member';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Team member', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'users-round';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'general';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'team', 'person', 'staff', 'member', 'profile', 'about' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:hb-team' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'person', __( 'Person', 'hosturia-builder' ) )
			->control( 'image', 'image', __( 'Photo', 'hosturia-builder' ) )
			->control( 'name', 'text', __( 'Name', 'hosturia-builder' ), array( 'default' => __( 'Sara Ahmed', 'hosturia-builder' ) ) )
			->control( 'role', 'text', __( 'Role', 'hosturia-builder' ), array( 'default' => __( 'Founder', 'hosturia-builder' ) ) )
			->control( 'bio', 'textarea', __( 'Short text', 'hosturia-builder' ), array( 'default' => __( 'Loves clean design and fast websites.', 'hosturia-builder' ) ) )
			->section( 'links', __( 'Links', 'hosturia-builder' ) )
			->control( 'website', 'link', __( 'Website', 'hosturia-builder' ) )
			->control( 'x', 'link', 'X' )
			->control( 'instagram', 'link', 'Instagram' )
			->control( 'facebook', 'link', 'Facebook' )
			->control( 'whatsapp', 'link', 'WhatsApp' )
			->control( 'email', 'text', __( 'Email', 'hosturia-builder' ) );

		$c->tab( 'style' )
			->section( 'photo', __( 'Photo', 'hosturia-builder' ) )
			->control(
				'shape',
				'select',
				__( 'Photo shape', 'hosturia-builder' ),
				array(
					'default' => 'round',
					'options' => array(
						'round'  => __( 'Round', 'hosturia-builder' ),
						'square' => __( 'Rounded square', 'hosturia-builder' ),
					),
				)
			)
			->control(
				'photo_size',
				'select',
				__( 'Photo size', 'hosturia-builder' ),
				array(
					'default' => '9rem',
					'options' => array(
						'6rem'  => 'S',
						'9rem'  => 'M',
						'12rem' => 'L',
					),
					'css_var' => '--hb-photo',
				)
			)
			->section( 'texts', __( 'Texts', 'hosturia-builder' ) );
		CommonControls::text( $c, 'name', __( 'Name', 'hosturia-builder' ), 'text' );
		CommonControls::text( $c, 'role', __( 'Role', 'hosturia-builder' ), 'primary' );
		CommonControls::text( $c, 'bio', __( 'Short text', 'hosturia-builder' ), 'muted' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_template(): string {
		$links = '';
		foreach ( self::LINKS as $id => list( $icon, $label ) ) {
			$name   = 'website' === $id ? __( 'Website', 'hosturia-builder' ) : $label;
			$links .= '{{#if ' . $id . '.url}}<a href="{{ ' . $id . '.url | url }}" target="_blank" rel="noopener" aria-label="' . esc_attr( $name ) . '">' . IconLibrary::svg( $icon ) . '</a>{{/if}}';
		}
		$links .= '{{#if email}}<a href="mailto:{{ email | attr }}" aria-label="' . esc_attr__( 'Email', 'hosturia-builder' ) . '">' . IconLibrary::svg( 'mail' ) . '</a>{{/if}}';

		return '<div {{@attrs}} data-shape="{{ shape | attr }}">'
			. '<div data-photo class="tw:bg-surface">{{#if image.url}}{{ image | image:medium }}{{/if}}</div>'
			. '<h3 class="tw:m-0 tw:text-xl tw:font-bold {{@class:name}}">{{ name }}</h3>'
			. '{{#if role}}<p class="tw:m-0 tw:font-semibold {{@class:role}}">{{ role }}</p>{{/if}}'
			. '{{#if bio}}<p class="tw:m-0 tw:mt-1 tw:max-w-xs {{@class:bio}}">{{ bio }}</p>{{/if}}'
			. '<div data-socials>' . $links . '</div></div>';
	}
}
