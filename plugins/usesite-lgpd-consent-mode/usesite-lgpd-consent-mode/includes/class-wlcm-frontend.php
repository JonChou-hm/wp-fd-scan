<?php
/**
 * Frontend: script do Consent Mode v2 no <head> e banner de consentimento.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Saída pública do plugin.
 */
final class WLCM_Frontend {

	/** Handle do script/estilo do banner. */
	public const HANDLE = 'wlcm-consent-banner';

	/**
	 * Registra os ganchos do frontend.
	 */
	public function register_hooks(): void {
		/*
		 * Prioridade 1 para rodar antes do GTM/GA4 (que normalmente usam a
		 * prioridade padrão 10, ou são impressos via wp_print_head_scripts na 9).
		 * Se outro plugin injetar o GTM com prioridade <= 1, ajuste pelo filtro:
		 * add_filter( 'wlcm_head_priority', fn() => -10 );
		 */
		$priority = (int) apply_filters( 'wlcm_head_priority', 1 );

		add_action( 'wp_head', array( $this, 'print_consent_default' ), $priority );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer', array( $this, 'render_banner' ) );
	}

	/**
	 * Injeta o estado padrão do Google Consent Mode v2 no <head>.
	 *
	 * Tudo começa como "denied". Se o visitante já escolheu antes (cookie
	 * existente), a escolha é reaplicada imediatamente com "update", ainda
	 * antes do carregamento das tags do Google.
	 */
	public function print_consent_default(): void {
		$cookie_name = wp_json_encode( WLCM_COOKIE );
		$rules       = wp_json_encode( self::consent_rules() );

		/*
		 * A escolha salva só é reaplicada se ainda for válida: mesma versão da
		 * política e dentro do prazo de revalidação. Caso contrário tudo fica
		 * "denied" e o banner (consent-banner.js) pede a escolha novamente.
		 */
		$script = implode(
			"\n",
			array(
				'window.dataLayer = window.dataLayer || [];',
				'function gtag(){dataLayer.push(arguments);}',
				"gtag('consent', 'default', {",
				"	'analytics_storage': 'denied',",
				"	'ad_storage': 'denied',",
				"	'ad_user_data': 'denied',",
				"	'ad_personalization': 'denied',",
				"	'wait_for_update': 500",
				'});',
				"gtag('set', 'ads_data_redaction', true);",
				'(function () {',
				'	try {',
				'		var r = ' . $rules . ';',
				"		var name = " . $cookie_name . " + '=';",
				"		var parts = document.cookie ? document.cookie.split('; ') : [];",
				'		for (var i = 0; i < parts.length; i++) {',
				'			if (parts[i].indexOf(name) !== 0) { continue; }',
				'			var c = JSON.parse(decodeURIComponent(parts[i].substring(name.length)));',
				"			var a = c.analytics === 'granted' ? 'granted' : 'denied';",
				"			var m = c.marketing === 'granted' ? 'granted' : 'denied';",
				"			var days = (a === 'granted' || m === 'granted') ? r.grantedDays : r.deniedDays;",
				'			var age = Date.now() / 1000 - c.ts;',
				'			if (c.v !== r.policyVersion || !(c.ts > 0) || age > days * 86400) { break; }',
				"			gtag('consent', 'update', {",
				"				'analytics_storage': a,",
				"				'ad_storage': m,",
				"				'ad_user_data': m,",
				"				'ad_personalization': m",
				'			});',
				'			break;',
				'		}',
				'	} catch (e) {}',
				'})();',
			)
		);

		// data-cfasync="false" impede o Rocket Loader (Cloudflare) de adiar este script.
		wp_print_inline_script_tag(
			$script,
			array(
				'id'           => 'wlcm-consent-mode-default',
				'data-cfasync' => 'false',
			)
		);
	}

	/**
	 * Enfileira CSS e JS do banner e passa as configurações ao JavaScript.
	 */
	public function enqueue_assets(): void {
		wp_enqueue_style(
			self::HANDLE,
			WLCM_PLUGIN_URL . 'assets/css/consent-banner.css',
			array(),
			WLCM_VERSION
		);

		// Cores e arredondamento configurados no painel (valores já sanitizados).
		wp_add_inline_style(
			self::HANDLE,
			'.wlcm-banner,.wlcm-floating{' . WLCM_Plugin::css_variables( WLCM_Plugin::get_options() ) . '}'
		);

		wp_enqueue_script(
			self::HANDLE,
			WLCM_PLUGIN_URL . 'assets/js/consent-banner.js',
			array(),
			WLCM_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$config = array_merge(
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'action'     => WLCM_Ajax::ACTION,
				'nonce'      => wp_create_nonce( WLCM_Ajax::ACTION ),
				'cookieName' => WLCM_COOKIE,
			),
			self::consent_rules()
		);

		wp_add_inline_script(
			self::HANDLE,
			'window.wlcmConfig = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}

	/**
	 * Regras de validade do consentimento, compartilhadas com o JavaScript.
	 *
	 * @return array{policyVersion: int, grantedDays: int, deniedDays: int}
	 */
	public static function consent_rules(): array {
		$options = WLCM_Plugin::get_options();

		return array(
			'policyVersion' => (int) $options['policy_version'],
			'grantedDays'   => WLCM_Plugin::months_to_days( (int) $options['renew_granted'] ),
			'deniedDays'    => WLCM_Plugin::months_to_days( (int) $options['renew_denied'] ),
		);
	}

	/**
	 * Imprime o banner e o botão flutuante no rodapé.
	 *
	 * Ambos saem ocultos (atributo "hidden") e o JavaScript decide o que exibir,
	 * conforme a existência do cookie. Assim o plugin funciona corretamente
	 * mesmo com cache de página (WP Rocket, LiteSpeed, Cloudflare etc.), onde
	 * o PHP não enxerga o cookie de cada visitante.
	 */
	public function render_banner(): void {
		$options = WLCM_Plugin::get_options();

		self::render_banner_markup( $options );
		self::render_floating_button( $options );
	}

	/**
	 * HTML do banner, compartilhado entre o site e a pré-visualização do admin.
	 *
	 * Os elementos de todos os modelos são impressos e o CSS mostra apenas os
	 * do modelo ativo (data-wlcm-template). Isso permite trocar o modelo na
	 * pré-visualização do painel sem recarregar a página.
	 *
	 * @param array<string, mixed> $options    Configurações do plugin (já validadas por get_options()).
	 * @param bool                 $is_preview Se true, gera a versão de pré-visualização (visível e não interativa).
	 */
	public static function render_banner_markup( array $options, bool $is_preview = false ): void {
		$layout     = (string) $options['layout'];
		$template   = (string) $options['template'];
		$is_modal   = 'modal' === $layout;
		$show_prefs  = ! empty( $options['show_preferences'] );
		$show_credit = ! empty( $options['show_credit'] );
		$credit_url  = (string) $options['credit_url'];
		$links       = self::policy_links( $options, $is_preview );

		// Na pré-visualização os elementos não recebem foco do teclado.
		$tabindex = $is_preview ? '-1' : '0';
		?>
		<div
			id="<?php echo esc_attr( $is_preview ? 'wlcm-preview-banner' : 'wlcm-banner' ); ?>"
			class="wlcm-banner"
			data-wlcm-layout="<?php echo esc_attr( $layout ); ?>"
			data-wlcm-template="<?php echo esc_attr( $template ); ?>"
			<?php if ( $is_preview ) : ?>
				style="<?php echo esc_attr( WLCM_Plugin::css_variables( $options ) ); ?>"
				aria-hidden="true"
			<?php else : ?>
				role="<?php echo esc_attr( $is_modal ? 'dialog' : 'region' ); ?>"
				<?php echo $is_modal ? 'aria-modal="true"' : ''; ?>
				aria-label="<?php esc_attr_e( 'Consentimento de cookies', 'usesite-lgpd-consent-mode' ); ?>"
				hidden
			<?php endif; ?>
		>
			<div class="wlcm-banner__inner">
				<div class="wlcm-banner__content">
					<?php
					/*
					 * Crédito opcional (desativado por padrão). Na pré-visualização
					 * sempre existe, para ser exibido/ocultado ao vivo.
					 */
					if ( $show_credit || $is_preview ) :
						?>
						<p class="wlcm-banner__credit"<?php echo $show_credit ? '' : ' hidden'; ?>>
							<?php if ( '' !== $credit_url ) : ?>
								<a class="wlcm-banner__credit-link" href="<?php echo esc_url( $credit_url ); ?>" target="_blank" rel="nofollow noopener noreferrer" tabindex="<?php echo esc_attr( $tabindex ); ?>"><?php echo esc_html( WLCM_Plugin::CREDIT_TEXT ); ?></a>
							<?php else : ?>
								<?php echo esc_html( WLCM_Plugin::CREDIT_TEXT ); ?>
							<?php endif; ?>
						</p>
					<?php endif; ?>

					<?php // Título e subtítulo: exibidos apenas no modelo Cartão, e somente se preenchidos. ?>
					<p class="wlcm-banner__title"><?php echo esc_html( (string) $options['banner_title'] ); ?></p>
					<p class="wlcm-banner__subtitle"><?php echo esc_html( (string) $options['banner_subtitle'] ); ?></p>

					<p class="wlcm-banner__text">
						<span class="wlcm-banner__message"><?php echo esc_html( (string) $options['banner_text'] ); ?></span>
						<?php if ( '' !== $links ) : ?>
							<?php // Links na mesma linha do texto: modelo Clássico. ?>
							<span class="wlcm-banner__links wlcm-banner__links--inline"><?php echo $links; // phpcs:ignore WordPress.Security.EscapeOutput -- escapado em policy_links(). ?></span>
						<?php endif; ?>
					</p>

					<?php if ( '' !== $links ) : ?>
						<?php // Links em bloco próprio: modelo Cartão. ?>
						<p class="wlcm-banner__links wlcm-banner__links--block"><?php echo $links; // phpcs:ignore WordPress.Security.EscapeOutput -- escapado em policy_links(). ?></p>
					<?php endif; ?>

					<?php if ( $show_prefs && ! $is_preview ) : ?>
						<div class="wlcm-banner__prefs" data-wlcm-prefs hidden>
							<label class="wlcm-pref">
								<input type="checkbox" checked disabled />
								<span>
									<strong><?php esc_html_e( 'Necessários', 'usesite-lgpd-consent-mode' ); ?></strong>
									<?php esc_html_e( 'Essenciais para o funcionamento do site. Sempre ativos.', 'usesite-lgpd-consent-mode' ); ?>
								</span>
							</label>
							<label class="wlcm-pref">
								<input type="checkbox" data-wlcm-category="analytics" />
								<span>
									<strong><?php esc_html_e( 'Análise', 'usesite-lgpd-consent-mode' ); ?></strong>
									<?php esc_html_e( 'Medem visitas e o desempenho do site (ex.: Google Analytics).', 'usesite-lgpd-consent-mode' ); ?>
								</span>
							</label>
							<label class="wlcm-pref">
								<input type="checkbox" data-wlcm-category="marketing" />
								<span>
									<strong><?php esc_html_e( 'Marketing', 'usesite-lgpd-consent-mode' ); ?></strong>
									<?php esc_html_e( 'Anúncios personalizados e medição de campanhas (ex.: Google Ads).', 'usesite-lgpd-consent-mode' ); ?>
								</span>
							</label>
						</div>
					<?php endif; ?>
				</div>

				<div class="wlcm-banner__actions">
					<?php if ( $show_prefs || $is_preview ) : ?>
						<?php // Na pré-visualização o botão sempre existe, para poder ser exibido/ocultado ao vivo. ?>
						<button type="button" class="wlcm-btn wlcm-btn--link" data-wlcm-action="preferences" tabindex="<?php echo esc_attr( $tabindex ); ?>"<?php echo $show_prefs ? '' : ' hidden'; ?>>
							<?php echo esc_html( (string) $options['label_preferences'] ); ?>
						</button>
					<?php endif; ?>
					<?php if ( $show_prefs && ! $is_preview ) : ?>
						<button type="button" class="wlcm-btn wlcm-btn--secondary" data-wlcm-action="save" hidden>
							<?php echo esc_html( (string) $options['label_save'] ); ?>
						</button>
					<?php endif; ?>
					<button type="button" class="wlcm-btn wlcm-btn--secondary" data-wlcm-action="reject" tabindex="<?php echo esc_attr( $tabindex ); ?>">
						<?php echo esc_html( (string) $options['label_reject'] ); ?>
					</button>
					<button type="button" class="wlcm-btn wlcm-btn--primary" data-wlcm-action="accept" tabindex="<?php echo esc_attr( $tabindex ); ?>">
						<?php echo esc_html( (string) $options['label_accept'] ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Botão flutuante que reabre o banner depois que o visitante já escolheu.
	 *
	 * Facilita a revogação do consentimento, exigida pela LGPD (art. 8º, §5º).
	 *
	 * @param array<string, mixed> $options    Configurações do plugin.
	 * @param bool                 $is_preview Se true, gera a versão de pré-visualização.
	 */
	public static function render_floating_button( array $options, bool $is_preview = false ): void {
		$position = (string) $options['floating'];

		if ( 'off' === $position && ! $is_preview ) {
			return;
		}

		$label     = __( 'Preferências de cookies', 'usesite-lgpd-consent-mode' );
		$image_url = WLCM_Plugin::floating_image_url( (int) $options['floating_image'] );
		?>
		<button
			type="button"
			id="<?php echo esc_attr( $is_preview ? 'wlcm-preview-floating' : 'wlcm-floating' ); ?>"
			class="wlcm-floating"
			data-wlcm-position="<?php echo esc_attr( $position ); ?>"
			data-wlcm-size="<?php echo esc_attr( (string) $options['floating_size'] ); ?>"
			title="<?php echo esc_attr( $label ); ?>"
			<?php if ( $is_preview ) : ?>
				style="<?php echo esc_attr( WLCM_Plugin::css_variables( $options ) ); ?>"
				tabindex="-1"
				aria-hidden="true"
				<?php echo 'off' === $position ? 'hidden' : ''; ?>
			<?php else : ?>
				aria-label="<?php echo esc_attr( $label ); ?>"
				hidden
			<?php endif; ?>
		>
			<span class="wlcm-floating__icon">
				<?php if ( '' !== $image_url ) : ?>
					<?php // Decorativa: o nome acessível vem do aria-label do botão. ?>
					<img class="wlcm-floating__img" src="<?php echo esc_url( $image_url ); ?>" alt="" decoding="async" />
				<?php else : ?>
					<?php echo wp_kses( WLCM_Plugin::floating_icon_svg( (string) $options['floating_icon'] ), WLCM_Plugin::svg_kses() ); ?>
				<?php endif; ?>
			</span>
		</button>
		<?php
	}

	/**
	 * Monta os links das políticas (apenas os que tiverem URL configurada).
	 *
	 * Cada parte é escapada aqui; o retorno pode ser impresso diretamente.
	 *
	 * @param array<string, mixed> $options    Configurações do plugin.
	 * @param bool                 $is_preview Se true, os links não recebem foco.
	 */
	private static function policy_links( array $options, bool $is_preview ): string {
		$candidates = array(
			'privacy_url' => __( 'Política de Privacidade', 'usesite-lgpd-consent-mode' ),
			'cookies_url' => __( 'Política de Cookies', 'usesite-lgpd-consent-mode' ),
			'terms_url'   => __( 'Termos de uso', 'usesite-lgpd-consent-mode' ),
			'optout_url'  => __( 'Opt-out', 'usesite-lgpd-consent-mode' ),
		);

		$links = array();

		foreach ( $candidates as $key => $label ) {
			$url = (string) ( $options[ $key ] ?? '' );

			if ( '' === $url ) {
				continue;
			}

			$links[] = sprintf(
				'<a class="wlcm-banner__link" href="%1$s" target="_blank" rel="noopener noreferrer"%2$s>%3$s</a>',
				esc_url( $url ),
				$is_preview ? ' tabindex="-1"' : '',
				esc_html( $label )
			);
		}

		return implode( '<span class="wlcm-banner__sep" aria-hidden="true"> - </span>', $links );
	}
}
