<?php
/**
 * Dark mode toggle widget.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Components\Site;

use Hosturia\Builder\Core\Plugin;
use Hosturia\Builder\Styling\StyleTokens;
use Hosturia\Builder\Widgets\AbstractWidget;
use Hosturia\Builder\Widgets\CommonControls;
use Hosturia\Builder\Widgets\ControlsBuilder;

defined( 'ABSPATH' ) || exit;

/**
 * A button that switches the page between light and dark and remembers the
 * visitor's choice (assets/src/frontend/dark-mode.js, loaded in <head>).
 * Shown only when dark mode is set to follow the visitor's device.
 */
final class DarkToggle extends AbstractWidget {

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return 'dark-toggle';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_title(): string {
		return __( 'Dark mode toggle', 'hosturia-builder' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_icon(): string {
		return 'moon';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_category(): string {
		return 'site';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_keywords(): array {
		return array( 'dark', 'night', 'theme', 'switch', 'light' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_script(): string {
		return 'dark-mode';
	}

	/**
	 * {@inheritDoc}
	 *
	 * The data source says whether the site's dark mode lets visitors switch.
	 */
	public function get_data_source(): string {
		return 'darkmode';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_base_classes(): array {
		return array( 'tw:inline-flex', 'tw:items-center', 'tw:gap-2', 'tw:border-0', 'tw:bg-transparent', 'tw:p-2', 'tw:cursor-pointer', 'tw:rounded-full', 'tw:focus-visible:outline-2', 'tw:focus-visible:outline-offset-2' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param ControlsBuilder $c Controls builder.
	 */
	protected function register_controls( ControlsBuilder $c ): void {
		$c->tab( 'content' )
			->section( 'content', __( 'Content', 'hosturia-builder' ) )
			->control( 'icon_dark', 'icon', __( 'Icon to switch to dark', 'hosturia-builder' ), array( 'default' => 'moon' ) )
			->control( 'icon_light', 'icon', __( 'Icon to switch to light', 'hosturia-builder' ), array( 'default' => 'sun' ) )
			->control( 'label', 'text', __( 'Text (read by screen readers; shown when "Show the text" is on)', 'hosturia-builder' ), array( 'default' => __( 'Dark mode', 'hosturia-builder' ) ) )
			->control( 'show_label', 'toggle', __( 'Show the text', 'hosturia-builder' ) );

		$c->tab( 'style' )->section( 'icon_style', __( 'Icon', 'hosturia-builder' ) );
		CommonControls::icon( $c, 'sm', 'text', 'button' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * Both icons are in the page; the dark: variant shows the right one.
	 */
	public function get_template(): string {
		return '{{#if active}}<button type="button" {{@attrs}} data-hb-dark-toggle aria-pressed="false" aria-label="{{ label | attr }}"><span class="tw:inline-flex {{@class:button}}">'
			. '<span class="tw:inline-flex tw:dark:hidden" aria-hidden="true">{{ icon_dark | icon }}</span>'
			. '<span class="tw:hidden tw:dark:inline-flex" aria-hidden="true">{{ icon_light | icon }}</span></span>'
			. '{{#if show_label}}<span>{{ label }}</span>{{/if}}</button>{{/if}}';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $data Settings.
	 * @return array<string, mixed>
	 */
	protected function prepare_data( array $data ): array {
		$tokens         = Plugin::container()?->get( StyleTokens::class );
		$data['active'] = null !== $tokens && 'auto' === $tokens->mode();

		return $data;
	}
}
