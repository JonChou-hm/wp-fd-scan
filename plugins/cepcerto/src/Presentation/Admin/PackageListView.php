<?php
/** Package preset list view. */

namespace CepCerto\Presentation\Admin;

final class PackageListView {
	public function render( array $packages ) {
		ob_start();
		foreach ( $packages as $package ) {
			?>
			<article class="cepcerto-package-item" data-package-id="<?php echo esc_attr( $package['id'] ); ?>" data-package-name="<?php echo esc_attr( $package['name'] ); ?>" data-package-width="<?php echo esc_attr( $package['width'] ); ?>" data-package-height="<?php echo esc_attr( $package['height'] ); ?>" data-package-length="<?php echo esc_attr( $package['length'] ); ?>" data-package-weight="<?php echo esc_attr( $package['weight'] ); ?>">
				<div class="cepcerto-package-summary"><strong><?php echo esc_html( $package['name'] ); ?></strong><?php if ( ! empty( $package['is_default'] ) ) : ?><span class="cepcerto-package-default">Padrão</span><?php endif; ?><span><?php echo esc_html( number_format_i18n( $package['width'], 1 ) . ' × ' . number_format_i18n( $package['height'], 1 ) . ' × ' . number_format_i18n( $package['length'], 1 ) . ' cm · ' . number_format_i18n( $package['weight'], 3 ) . ' kg' ); ?></span></div>
				<div class="cepcerto-package-actions"><?php if ( empty( $package['is_default'] ) ) : ?><button type="button" class="button cepcerto-package-default-action">Padrão</button><?php else : ?><span class="cepcerto-package-action-placeholder" aria-hidden="true"></span><?php endif; ?><button type="button" class="button cepcerto-package-icon-button cepcerto-package-edit" title="Editar embalagem" aria-label="Editar embalagem"><span class="dashicons dashicons-edit" aria-hidden="true"></span><span class="screen-reader-text">Editar</span></button><button type="button" class="button cepcerto-package-icon-button cepcerto-package-delete" title="Excluir embalagem" aria-label="Excluir embalagem"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span class="screen-reader-text">Excluir</span></button></div>
			</article>
			<?php
		}

		return (string) ob_get_clean();
	}
}
