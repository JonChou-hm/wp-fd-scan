<?php
/**
 * Hosturia Builder > Theme Builder.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Admin;

use Hosturia\Builder\Core\Capabilities;
use Hosturia\Builder\Data\TemplateRepository;
use Hosturia\Builder\Integration\AdapterFactory;
use Hosturia\Builder\Rest\ConditionsController;
use Hosturia\Builder\ThemeBuilder\Conditions\ConditionRegistry;
use Hosturia\Builder\ThemeBuilder\TemplateTypeRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * The dashboard of templates: create, rename, duplicate, delete, edit,
 * activate, priority and display conditions (assets/src/admin/theme-builder).
 */
final class ThemeBuilderPage {

	public const SLUG = 'hosturia-builder-theme';

	/**
	 * Screen hook suffix.
	 *
	 * @var string
	 */
	private string $hook = '';

	/**
	 * Constructor.
	 *
	 * @param \Closure $services Returns [ TemplateRepository, TemplateTypeRegistry, ConditionRegistry, AdapterFactory ].
	 */
	public function __construct( private readonly \Closure $services ) {}

	/**
	 * Register hooks.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ), 15 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Add the submenu.
	 */
	public function add_menu(): void {
		$this->hook = (string) add_submenu_page(
			SettingsPage::SLUG,
			__( 'Theme Builder', 'hosturia-builder' ),
			__( 'Theme Builder', 'hosturia-builder' ),
			Capabilities::EDIT_TEMPLATES,
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Load the app on this screen only.
	 *
	 * @param string $hook Screen hook.
	 */
	public function enqueue( string $hook ): void {
		if ( $hook !== $this->hook ) {
			return;
		}

		/**
		 * Services.
		 *
		 * @var TemplateRepository $templates
		 * @var TemplateTypeRegistry $types
		 * @var ConditionRegistry $conditions
		 * @var AdapterFactory $adapters
		 */
		list( $templates, $types, $conditions, $adapters ) = ( $this->services )();
		$adapter = $adapters->for_current_theme();

		AdminAssets::enqueue(
			array(
				'mode'       => 'theme-builder',
				'templates'  => $templates->all(),
				'types'      => array_values( array_map( static fn( $t ): array => $t->to_array(), $types->all() ) ),
				'conditions' => $conditions->to_array(),
				'options'    => ( new ConditionsController() )->options(),
				'editorUrl'  => admin_url( 'admin.php?action=' . EditorPage::ACTION . '&post=' ),
				'adapter'    => null === $adapter ? '' : $adapter->id(),
				'themeName'  => wp_get_theme()->get( 'Name' ),
			)
		);
	}

	/**
	 * Render the mount point.
	 */
	public function render(): void {
		if ( ! current_user_can( Capabilities::EDIT_TEMPLATES ) ) {
			return;
		}

		echo '<div class="wrap"><div id="hb-theme-builder"></div><noscript>' . esc_html__( 'The Theme Builder needs JavaScript.', 'hosturia-builder' ) . '</noscript></div>';
	}
}
