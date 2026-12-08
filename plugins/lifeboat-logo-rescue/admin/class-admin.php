<?php
/**
 * Read-only rescue dashboard.
 *
 * @package Logo_Rescue
 */

defined( 'ABSPATH' ) || exit;

class Logo_Rescue_Admin {
	/** @var Logo_Rescue_Legacy_Detector */ private $detector;
	/** @var Logo_Rescue_Diagnostics */ private $diagnostics;
	/** @var Logo_Rescue_Legacy_Repository */ private $repository;
	/** @var Logo_Rescue_Renderer */ private $renderer;

	public function __construct( Logo_Rescue_Legacy_Detector $detector, Logo_Rescue_Diagnostics $diagnostics, Logo_Rescue_Legacy_Repository $repository, Logo_Rescue_Renderer $renderer ) {
		$this->detector    = $detector;
		$this->diagnostics = $diagnostics;
		$this->repository  = $repository;
		$this->renderer    = $renderer;
	}

	/** Register admin hooks. */
	public function register() {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/** Register the Tools page. */
	public function menu() {
		add_management_page( __( 'Lifeboat – Logo Rescue', 'lifeboat-logo-rescue' ), __( 'Lifeboat – Logo Rescue', 'lifeboat-logo-rescue' ), 'manage_options', 'logo-rescue', array( $this, 'render' ) );
	}

	/** @param string $hook_suffix Current admin page hook. */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'tools_page_logo-rescue' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style( 'logo-rescue', LOGO_RESCUE_URL . 'assets/css/logo-rescue.css', array(), LOGO_RESCUE_VERSION );
		wp_enqueue_style( 'logo-rescue-admin', LOGO_RESCUE_URL . 'assets/css/logo-rescue-admin.css', array( 'dashicons' ), LOGO_RESCUE_VERSION );
	}

	/** Render the dashboard. */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$report      = $this->detector->report();
		$diagnostics = $this->diagnostics->analyze();
		$locations   = $this->detector->shortcode_locations();
		$state       = Logo_Rescue_Diagnostics::state( $report, $diagnostics );
		$copy        = $this->state_copy( $state, $report );
		?>
		<div class="wrap logo-rescue-admin">
			<h1><?php esc_html_e( 'Lifeboat – Logo Rescue', 'lifeboat-logo-rescue' ); ?></h1>
			<p class="logo-rescue-admin__tagline"><?php esc_html_e( 'Safe compatibility for abandoned WP Logo Showcase content.', 'lifeboat-logo-rescue' ); ?></p>

			<section class="logo-rescue-hero logo-rescue-hero--<?php echo esc_attr( $state ); ?>" aria-labelledby="logo-rescue-status-title">
				<span class="dashicons <?php echo esc_attr( $copy['icon'] ); ?>" aria-hidden="true"></span>
				<div>
					<p class="logo-rescue-hero__state"><?php echo esc_html( $copy['label'] ); ?></p>
					<h2 id="logo-rescue-status-title"><?php echo esc_html( $copy['title'] ); ?></h2>
					<p><?php echo esc_html( $copy['description'] ); ?></p>
				</div>
			</section>

			<section aria-labelledby="logo-rescue-summary-title">
				<h2 id="logo-rescue-summary-title"><?php esc_html_e( 'Rescue summary', 'lifeboat-logo-rescue' ); ?></h2>
				<div class="logo-rescue-metrics">
					<?php $this->metric( $report['logo_count'], __( 'Logos found', 'lifeboat-logo-rescue' ) ); ?>
					<?php $this->metric( $report['category_count'], __( 'Categories found', 'lifeboat-logo-rescue' ) ); ?>
					<?php $this->metric( count( $locations ), __( 'Shortcode locations', 'lifeboat-logo-rescue' ) ); ?>
					<?php $this->metric( $diagnostics['ready'], __( 'Logos ready to display', 'lifeboat-logo-rescue' ) ); ?>
				</div>
			</section>

			<div class="logo-rescue-columns">
				<section class="logo-rescue-card" aria-labelledby="logo-rescue-found-title">
					<h2 id="logo-rescue-found-title"><?php esc_html_e( 'What we found', 'lifeboat-logo-rescue' ); ?></h2>
					<?php $this->render_findings( $diagnostics ); ?>
				</section>

				<section class="logo-rescue-card" aria-labelledby="logo-rescue-readiness-title">
					<h2 id="logo-rescue-readiness-title"><?php esc_html_e( 'Rescue readiness', 'lifeboat-logo-rescue' ); ?></h2>
					<?php $this->render_readiness( $report, $diagnostics ); ?>
				</section>
			</div>

			<section class="logo-rescue-card" aria-labelledby="logo-rescue-does-title">
				<h2 id="logo-rescue-does-title"><?php esc_html_e( 'What Logo Rescue does', 'lifeboat-logo-rescue' ); ?></h2>
				<ul class="logo-rescue-checklist">
					<li><?php esc_html_e( 'Reads your existing legacy records in place.', 'lifeboat-logo-rescue' ); ?></li>
					<li><?php esc_html_e( 'Keeps your existing media and categories.', 'lifeboat-logo-rescue' ); ?></li>
					<li><?php esc_html_e( 'Provides safe compatibility for [logoshowcase].', 'lifeboat-logo-rescue' ); ?></li>
					<li><?php esc_html_e( 'Does not copy, rewrite, or delete the original content.', 'lifeboat-logo-rescue' ); ?></li>
				</ul>
				<p class="logo-rescue-boundary"><strong><?php esc_html_e( 'Important:', 'lifeboat-logo-rescue' ); ?></strong> <?php esc_html_e( 'Logo Rescue does not clean malware or repair a compromised WordPress installation.', 'lifeboat-logo-rescue' ); ?></p>
			</section>

			<?php if ( $diagnostics['issues'] ) : ?>
				<section class="logo-rescue-card" aria-labelledby="logo-rescue-issues-title">
					<h2 id="logo-rescue-issues-title"><?php esc_html_e( 'Items to review', 'lifeboat-logo-rescue' ); ?></h2>
					<p><?php esc_html_e( 'These items can still display. Review them when convenient.', 'lifeboat-logo-rescue' ); ?></p>
					<?php $this->render_issues( $diagnostics['issues'] ); ?>
				</section>
			<?php endif; ?>

			<?php if ( $report['logo_count'] > 0 ) : ?>
				<nav class="logo-rescue-actions" aria-label="<?php esc_attr_e( 'Rescue actions', 'lifeboat-logo-rescue' ); ?>">
					<a class="button button-primary" href="#logo-rescue-preview"><?php esc_html_e( 'Preview rescued content', 'lifeboat-logo-rescue' ); ?></a>
					<a class="button" href="#logo-rescue-locations"><?php esc_html_e( 'View shortcode locations', 'lifeboat-logo-rescue' ); ?></a>
				</nav>
				<?php $this->render_preview(); ?>
			<?php endif; ?>

			<?php $this->render_locations( $locations ); ?>
		</div>
		<?php
	}

	/** @param string $state State. @param array<string,mixed> $report Report. @return array<string,string> */
	private function state_copy( $state, array $report ) {
		if ( 'conflict' === $state ) {
			return array(
				'label' => __( 'Shortcode conflict', 'lifeboat-logo-rescue' ), 'icon' => 'dashicons-shield-alt',
				'title' => __( 'Another plugin is currently displaying this shortcode', 'lifeboat-logo-rescue' ),
				'description' => __( 'Logo Rescue will not take over [logoshowcase] while another provider owns it. Your legacy records have not been changed.', 'lifeboat-logo-rescue' ),
			);
		}
		if ( 'no-data' === $state ) {
			return array(
				'label' => __( 'No legacy data found', 'lifeboat-logo-rescue' ), 'icon' => 'dashicons-search',
				'title' => __( 'No supported logo content was detected', 'lifeboat-logo-rescue' ),
				'description' => __( 'Logo Rescue could not find content from the supported Free version of WP Logo Showcase. This is not an error.', 'lifeboat-logo-rescue' ),
			);
		}
		if ( 'attention' === $state ) {
			return array(
				'label' => __( 'Rescue available — review recommended', 'lifeboat-logo-rescue' ), 'icon' => 'dashicons-yes-alt',
				'title' => __( 'Your logo content can be rescued', 'lifeboat-logo-rescue' ),
				'description' => sprintf(
					/* translators: %d: number of detected legacy logos. */
					_n( 'We found %d existing logo. Logo Rescue can display it without copying or rewriting the original record, with a few items to review.', 'We found %d existing logos. Logo Rescue can display them without copying or rewriting the original records, with a few items to review.', $report['logo_count'], 'lifeboat-logo-rescue' ),
					$report['logo_count']
				),
			);
		}
		return array(
			'label' => __( 'Rescue available', 'lifeboat-logo-rescue' ), 'icon' => 'dashicons-yes-alt',
			'title' => __( 'Good news — your logo content is still here', 'lifeboat-logo-rescue' ),
			'description' => __( 'Logo Rescue can display your existing WP Logo Showcase content without copying or rewriting the original records.', 'lifeboat-logo-rescue' ),
		);
	}

	/** @param int $number Number. @param string $label Label. */
	private function metric( $number, $label ) {
		?><div class="logo-rescue-metric"><strong><?php echo esc_html( number_format_i18n( $number ) ); ?></strong><span><?php echo esc_html( $label ); ?></span></div><?php
	}

	/** @param array<string,mixed> $data Diagnostics. */
	private function render_findings( array $data ) {
		/* translators: %d: number of logos with images. */
		$with_images = sprintf( _n( '%d logo has an image.', '%d logos have images.', $data['with_images'], 'lifeboat-logo-rescue' ), $data['with_images'] );
		/* translators: %d: number of logos without images. */
		$missing_images = sprintf( _n( '%d logo is missing an image.', '%d logos are missing images.', $data['missing_images'], 'lifeboat-logo-rescue' ), $data['missing_images'] );
		/* translators: %d: number of logos with usable destination links. */
		$usable_links = sprintf( _n( '%d logo has a usable destination link.', '%d logos have usable destination links.', $data['usable_links'], 'lifeboat-logo-rescue' ), $data['usable_links'] );
		/* translators: %d: number of logos without destination links. */
		$missing_links = sprintf( _n( '%d logo has no destination link.', '%d logos have no destination links.', $data['missing_links'], 'lifeboat-logo-rescue' ), $data['missing_links'] );
		/* translators: %d: number of rejected stored destination URLs. */
		$rejected_links = sprintf( _n( '%d stored destination was ignored because its URL type is not allowed.', '%d stored destinations were ignored because their URL types are not allowed.', $data['rejected_links'], 'lifeboat-logo-rescue' ), $data['rejected_links'] );
		?>
		<ul class="logo-rescue-findings">
			<li><?php echo esc_html( $with_images ); ?></li>
			<li><?php echo esc_html( $missing_images ); ?></li>
			<li><?php echo esc_html( $usable_links ); ?></li>
			<li><?php echo esc_html( $missing_links ); ?></li>
			<li><?php echo esc_html( $rejected_links ); ?></li>
		</ul>
		<?php
	}

	/** @param array<string,mixed> $report Report. @param array<string,mixed> $data Diagnostics. */
	private function render_readiness( array $report, array $data ) {
		$checks = array(
			array( $report['logo_count'] > 0, __( 'Legacy logo records found', 'lifeboat-logo-rescue' ) ),
			array( $report['category_count'] > 0, __( 'Legacy categories found', 'lifeboat-logo-rescue' ) ),
			array( $report['shortcode_usages'] > 0, __( 'Existing [logoshowcase] usage found', 'lifeboat-logo-rescue' ) ),
			array( true, __( 'Logo Rescue can read the legacy Free-plugin format', 'lifeboat-logo-rescue' ) ),
			array( ! $report['conflict'], __( 'No other provider currently owns [logoshowcase]', 'lifeboat-logo-rescue' ) ),
		);
		?><ul class="logo-rescue-readiness"><?php
		foreach ( $checks as $check ) {
			?><li class="<?php echo esc_attr( $check[0] ? 'is-ready' : 'needs-attention' ); ?>"><span class="dashicons <?php echo esc_attr( $check[0] ? 'dashicons-yes' : 'dashicons-warning' ); ?>" aria-hidden="true"></span><?php echo esc_html( $check[1] ); ?></li><?php
		}
		if ( $data['missing_images'] ) {
			/* translators: %d: number of logos without featured images. */
			$label = sprintf( _n( '%d logo has no featured image', '%d logos have no featured images', $data['missing_images'], 'lifeboat-logo-rescue' ), $data['missing_images'] );
			?><li class="needs-attention"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html( $label ); ?></li><?php
		}
		if ( $data['missing_links'] ) {
			/* translators: %d: number of logos without stored destinations. */
			$label = sprintf( _n( '%d logo has no stored destination', '%d logos have no stored destinations', $data['missing_links'], 'lifeboat-logo-rescue' ), $data['missing_links'] );
			?><li class="needs-attention"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html( $label ); ?></li><?php
		}
		if ( $data['rejected_links'] ) {
			/* translators: %d: number of rejected stored destination URLs. */
			$label = sprintf( _n( '%d stored destination URL was rejected for safety', '%d stored destination URLs were rejected for safety', $data['rejected_links'], 'lifeboat-logo-rescue' ), $data['rejected_links'] );
			?><li class="needs-attention"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php echo esc_html( $label ); ?></li><?php
		}
		?></ul><?php
	}

	/** @param array<int,array<string,mixed>> $issues Issues. */
	private function render_issues( array $issues ) {
		?><table class="widefat striped logo-rescue-table"><thead><tr><th><?php esc_html_e( 'Logo', 'lifeboat-logo-rescue' ); ?></th><th><?php esc_html_e( 'What to review', 'lifeboat-logo-rescue' ); ?></th><th><?php esc_html_e( 'Action', 'lifeboat-logo-rescue' ); ?></th></tr></thead><tbody><?php
		foreach ( $issues as $issue ) {
			$labels = array(
				'missing-image' => __( 'No featured image. Its title will appear as a fallback.', 'lifeboat-logo-rescue' ),
				'missing-link'  => __( 'No destination link. The logo will still display.', 'lifeboat-logo-rescue' ),
				'rejected-link' => __( 'Stored destination URL was rejected for safety. It will not be linked.', 'lifeboat-logo-rescue' ),
			);
			$post_type = get_post_type_object( get_post_type( $issue['id'] ) );
			$edit_url  = $post_type && $post_type->show_ui && current_user_can( 'edit_post', $issue['id'] ) ? get_edit_post_link( $issue['id'], 'raw' ) : '';
			?><tr><td><?php echo esc_html( $issue['title'] ); ?></td><td><?php echo esc_html( $labels[ $issue['type'] ] ); ?></td><td><?php if ( $edit_url ) : ?><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Review logo', 'lifeboat-logo-rescue' ); ?></a><?php else : ?><?php esc_html_e( 'Editing unavailable', 'lifeboat-logo-rescue' ); ?><?php endif; ?></td></tr><?php
		}
		?></tbody></table><?php
	}

	/** Render a read-only preview through the production repository and renderer. */
	private function render_preview() {
		$records = $this->repository->find( array( 'limit' => Logo_Rescue_Legacy_Repository::MAX_LIMIT, 'orderby' => 'title', 'order' => 'ASC' ) );
		$output  = $this->renderer->render(
			$records,
			array( 'show_title' => true, 'lazyload' => true, 'link_target' => '_blank', 'image_size' => 'medium', 'extra_class' => 'logo-rescue-admin__preview-grid', 'static_preview' => true )
		);
		?>
		<section id="logo-rescue-preview" class="logo-rescue-card logo-rescue-anchor" aria-labelledby="logo-rescue-preview-title">
			<h2 id="logo-rescue-preview-title"><?php esc_html_e( 'Preview rescued content', 'lifeboat-logo-rescue' ); ?></h2>
			<p><?php esc_html_e( 'This read-only preview uses the same compatibility renderer as [logoshowcase]. Nothing is copied or changed.', 'lifeboat-logo-rescue' ); ?></p>
			<div class="logo-rescue-preview"><?php echo $output; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer returns fully escaped plugin-owned markup. ?></div>
		</section>
		<?php
	}

	/** @param array<int,array<string,mixed>> $locations Locations. */
	public function render_locations( array $locations ) {
		?>
		<section id="logo-rescue-locations" class="logo-rescue-card logo-rescue-anchor" aria-labelledby="logo-rescue-locations-title">
			<h2 id="logo-rescue-locations-title"><?php esc_html_e( 'Locations Logo Rescue could detect', 'lifeboat-logo-rescue' ); ?></h2>
			<p><?php esc_html_e( 'Some page builders store content differently, so this bounded list may not include every use.', 'lifeboat-logo-rescue' ); ?></p>
			<?php if ( ! $locations ) : ?>
				<p><?php esc_html_e( 'No conventional published post or page locations were detected.', 'lifeboat-logo-rescue' ); ?></p>
			<?php else : ?>
				<table class="widefat striped logo-rescue-table"><thead><tr><th><?php esc_html_e( 'Title', 'lifeboat-logo-rescue' ); ?></th><th><?php esc_html_e( 'Content type', 'lifeboat-logo-rescue' ); ?></th><th><?php esc_html_e( 'Status', 'lifeboat-logo-rescue' ); ?></th><th><?php esc_html_e( 'Actions', 'lifeboat-logo-rescue' ); ?></th></tr></thead><tbody>
				<?php foreach ( $locations as $location ) :
				$type_object = get_post_type_object( $location['post_type'] );
				$type_label  = $type_object ? $type_object->labels->singular_name : $location['post_type'];
				$status      = get_post_status_object( $location['status'] );
				$status_label= $status ? $status->label : $location['status'];
				$edit_url    = current_user_can( 'edit_post', $location['id'] ) ? get_edit_post_link( $location['id'], 'raw' ) : '';
				$view_url    = 'publish' === $location['status'] ? get_permalink( $location['id'] ) : '';
				?>
				<tr><td><?php echo esc_html( $location['title'] ); ?></td><td><?php echo esc_html( $type_label ); ?></td><td><?php echo esc_html( $status_label ); ?></td><td>
					<?php if ( $edit_url ) : ?><a href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit', 'lifeboat-logo-rescue' ); ?></a><?php endif; ?>
					<?php if ( $edit_url && $view_url ) : ?> <span aria-hidden="true">|</span> <?php endif; ?>
					<?php if ( $view_url ) : ?><a href="<?php echo esc_url( $view_url ); ?>"><?php esc_html_e( 'View', 'lifeboat-logo-rescue' ); ?></a><?php endif; ?>
				</td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</section>
		<?php
	}
}
