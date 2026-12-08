<?php
/**
 * Classe central: registra os módulos e expõe utilitários de configuração.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Orquestra o plugin.
 */
final class WLCM_Plugin {

	/** Formato/posição padrão do banner. */
	public const DEFAULT_LAYOUT = 'bar-bottom';

	/** Modelo visual padrão do banner. */
	public const DEFAULT_TEMPLATE = 'classic';

	/** Posição padrão do botão flutuante de preferências. */
	public const DEFAULT_FLOATING = 'bottom-right';

	/** Arredondamento padrão dos cantos, em pixels. */
	public const DEFAULT_RADIUS = 6;

	/** Arredondamento máximo permitido, em pixels. */
	private const MAX_RADIUS = 32;

	/**
	 * Espaço inferior padrão no celular, em pixels: deixa o banner e o botão
	 * flutuante acima de botões fixos como o do WhatsApp.
	 */
	public const DEFAULT_MOBILE_BOTTOM = 80;

	/** Espaço inferior máximo no celular, em pixels. */
	public const MAX_MOBILE_BOTTOM = 200;

	/** Meses até pedir novo consentimento quando o visitante aceitou algo. */
	public const DEFAULT_RENEW_GRANTED = 12;

	/** Meses até pedir novo consentimento quando o visitante recusou tudo. */
	public const DEFAULT_RENEW_DENIED = 6;

	/** Meses de retenção dos registros de consentimento (0 = nunca apagar). */
	public const DEFAULT_LOG_RETENTION = 60;

	/**
	 * Callback do "plugins_loaded".
	 */
	public static function boot(): void {
		WLCM_Activator::maybe_upgrade();

		// Os endpoints AJAX rodam via admin-ajax.php, onde is_admin() é true;
		// por isso são registrados sempre.
		( new WLCM_Ajax() )->register_hooks();

		// O WP-Cron roda fora do admin (wp-cron.php), por isso também é registrado sempre.
		( new WLCM_Retention() )->register_hooks();

		if ( is_admin() ) {
			( new WLCM_Admin() )->register_hooks();
		} else {
			( new WLCM_Frontend() )->register_hooks();
		}
	}

	/**
	 * Formatos e posições disponíveis para o banner.
	 *
	 * A chave é gravada no banco e usada no atributo data-wlcm-layout,
	 * que o CSS utiliza para posicionar o banner.
	 *
	 * @return array<string, string>
	 */
	public static function layouts(): array {
		return array(
			'bar-bottom'       => __( 'Barra — rodapé da página', 'usesite-lgpd-consent-mode' ),
			'bar-top'          => __( 'Barra — topo da página', 'usesite-lgpd-consent-mode' ),
			'box-bottom-left'  => __( 'Caixa flutuante — canto inferior esquerdo', 'usesite-lgpd-consent-mode' ),
			'box-bottom-right' => __( 'Caixa flutuante — canto inferior direito', 'usesite-lgpd-consent-mode' ),
			'box-top-left'     => __( 'Caixa flutuante — canto superior esquerdo', 'usesite-lgpd-consent-mode' ),
			'box-top-right'    => __( 'Caixa flutuante — canto superior direito', 'usesite-lgpd-consent-mode' ),
			'modal'            => __( 'Janela central (modal com fundo escurecido)', 'usesite-lgpd-consent-mode' ),
		);
	}

	/**
	 * Modelos visuais do banner (atributo data-wlcm-template).
	 *
	 * @return array<string, string>
	 */
	public static function templates(): array {
		return array(
			'classic' => __( 'Clássico — texto e botões', 'usesite-lgpd-consent-mode' ),
			'card'    => __( 'Cartão — título, descrição em destaque e links', 'usesite-lgpd-consent-mode' ),
		);
	}

	/**
	 * Posições do botão flutuante que reabre o banner após a escolha.
	 *
	 * @return array<string, string>
	 */
	public static function floating_positions(): array {
		return array(
			'bottom-right' => __( 'Canto inferior direito', 'usesite-lgpd-consent-mode' ),
			'bottom-left'  => __( 'Canto inferior esquerdo', 'usesite-lgpd-consent-mode' ),
			'off'          => __( 'Não exibir', 'usesite-lgpd-consent-mode' ),
		);
	}

	/** Texto do crédito exibido no banner quando ativado (nome do produto, não traduzido). */
	public const CREDIT_TEXT = 'UseSite Consent';

	/** Tamanho máximo do texto de cada botão. */
	public const BUTTON_LABEL_MAX = 40;

	/**
	 * Textos editáveis dos botões: chave da opção => rótulo do campo e padrão.
	 *
	 * @return array<string, array{label: string, default: string, selector: string}>
	 */
	public static function button_labels(): array {
		return array(
			'label_accept'      => array(
				'label'    => __( 'Botão de aceitar', 'usesite-lgpd-consent-mode' ),
				'default'  => __( 'Aceitar Todos', 'usesite-lgpd-consent-mode' ),
				'selector' => '[data-wlcm-action="accept"]',
			),
			'label_reject'      => array(
				'label'    => __( 'Botão de rejeitar', 'usesite-lgpd-consent-mode' ),
				'default'  => __( 'Rejeitar', 'usesite-lgpd-consent-mode' ),
				'selector' => '[data-wlcm-action="reject"]',
			),
			'label_preferences' => array(
				'label'    => __( 'Botão de opções', 'usesite-lgpd-consent-mode' ),
				'default'  => __( 'Minhas opções', 'usesite-lgpd-consent-mode' ),
				'selector' => '[data-wlcm-action="preferences"]',
			),
			'label_save'        => array(
				'label'    => __( 'Botão de salvar opções', 'usesite-lgpd-consent-mode' ),
				'default'  => __( 'Salvar', 'usesite-lgpd-consent-mode' ),
				'selector' => '[data-wlcm-action="save"]',
			),
		);
	}

	/**
	 * Prazos para pedir novo consentimento (meses => rótulo).
	 *
	 * @return array<int, string>
	 */
	public static function renew_periods(): array {
		return array(
			1  => __( '1 mês', 'usesite-lgpd-consent-mode' ),
			3  => __( '3 meses', 'usesite-lgpd-consent-mode' ),
			6  => __( '6 meses', 'usesite-lgpd-consent-mode' ),
			12 => __( '12 meses', 'usesite-lgpd-consent-mode' ),
		);
	}

	/**
	 * Prazos de retenção dos registros de consentimento (meses => rótulo).
	 *
	 * @return array<int, string>
	 */
	public static function retention_periods(): array {
		return array(
			12  => __( '1 ano', 'usesite-lgpd-consent-mode' ),
			24  => __( '2 anos', 'usesite-lgpd-consent-mode' ),
			36  => __( '3 anos', 'usesite-lgpd-consent-mode' ),
			60  => __( '5 anos', 'usesite-lgpd-consent-mode' ),
			120 => __( '10 anos', 'usesite-lgpd-consent-mode' ),
			0   => __( 'Nunca apagar', 'usesite-lgpd-consent-mode' ),
		);
	}

	/**
	 * Converte meses em dias (12 meses = 365 dias).
	 *
	 * @param int $months Quantidade de meses.
	 */
	public static function months_to_days( int $months ): int {
		return (int) round( $months * 365 / 12 );
	}

	/**
	 * Validade, em dias, de uma escolha de consentimento.
	 *
	 * Quem aceitou ao menos uma categoria usa o prazo "renew_granted"; quem
	 * recusou tudo usa "renew_denied" (normalmente menor, para perguntar de novo antes).
	 *
	 * @param string $analytics granted|denied.
	 * @param string $marketing granted|denied.
	 */
	public static function consent_days( string $analytics, string $marketing ): int {
		$options = self::get_options();
		$granted = 'granted' === $analytics || 'granted' === $marketing;

		return self::months_to_days( (int) $options[ $granted ? 'renew_granted' : 'renew_denied' ] );
	}

	/** Ícone padrão do botão flutuante. */
	public const DEFAULT_FLOATING_ICON = 'cookie';

	/** Tamanho padrão do botão flutuante. */
	public const DEFAULT_FLOATING_SIZE = 'medium';

	/** Tipos de imagem aceitos no ícone personalizado (SVG enviado não é aceito por segurança). */
	public const FLOATING_IMAGE_MIMES = array( 'image/png', 'image/webp', 'image/jpeg', 'image/gif' );

	/**
	 * Desenhos do botão flutuante: chave => rótulo e conteúdo do SVG (viewBox 24×24,
	 * traço em currentColor). Desenhos próprios do plugin.
	 *
	 * @return array<string, array{label: string, svg: string}>
	 */
	public static function floating_icons(): array {
		return array(
			'cookie'      => array(
				'label' => __( 'Cookie', 'usesite-lgpd-consent-mode' ),
				'svg'   => '<path d="M21 12a9 9 0 1 1-9-9 3 3 0 0 0 3 3 3 3 0 0 0 3 3 3 3 0 0 0 3 3z"/><circle cx="8.5" cy="10.5" r="1" fill="currentColor"/><circle cx="14.5" cy="15" r="1" fill="currentColor"/><circle cx="9.5" cy="16" r="1" fill="currentColor"/>',
			),
			'shield'      => array(
				'label' => __( 'Escudo', 'usesite-lgpd-consent-mode' ),
				'svg'   => '<path d="M12 21.5s7.5-3.5 7.5-9.5V5.5L12 2.5 4.5 5.5V12c0 6 7.5 9.5 7.5 9.5z"/><path d="m8.75 12 2.25 2.25 4.25-4.5"/>',
			),
			'lock'        => array(
				'label' => __( 'Cadeado', 'usesite-lgpd-consent-mode' ),
				'svg'   => '<rect x="4.5" y="10.5" width="15" height="11" rx="2.5"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><path d="M12 14.5v3"/>',
			),
			'gear'        => array(
				'label' => __( 'Engrenagem', 'usesite-lgpd-consent-mode' ),
				'svg'   => '<circle cx="12" cy="12" r="3"/><circle cx="12" cy="12" r="6.5"/><path d="M12 2.5v3M12 18.5v3M2.5 12h3M18.5 12h3M5.3 5.3l2.1 2.1M16.6 16.6l2.1 2.1M5.3 18.7l2.1-2.1M16.6 7.4l2.1-2.1"/>',
			),
			'fingerprint' => array(
				'label' => __( 'Impressão digital', 'usesite-lgpd-consent-mode' ),
				'svg'   => '<path d="M5 9.5a7.5 7.5 0 0 1 14 0"/><path d="M6.5 13.5V12a5.5 5.5 0 0 1 11 0v1.5c0 2.5-.5 4.5-1.5 6.5"/><path d="M9.5 20c.6-1.6 1-3.6 1-6V12a1.5 1.5 0 0 1 3 0v2c0 1.5-.2 3-.6 4.3"/><path d="M8.5 16.5c.3-1 .5-2.2.5-3.5"/>',
			),
		);
	}

	/**
	 * SVG completo de um desenho do botão flutuante.
	 *
	 * @param string $icon Chave de floating_icons().
	 * @param int    $size Largura/altura em pixels.
	 */
	public static function floating_icon_svg( string $icon, int $size = 28 ): string {
		$icons = self::floating_icons();
		$inner = $icons[ $icon ]['svg'] ?? $icons[ self::DEFAULT_FLOATING_ICON ]['svg'];

		return sprintf(
			'<svg viewBox="0 0 24 24" width="%1$d" height="%1$d" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">%2$s</svg>',
			$size,
			$inner
		);
	}

	/**
	 * Tags e atributos permitidos ao imprimir os SVGs com wp_kses().
	 *
	 * @return array<string, array<string, bool>>
	 */
	public static function svg_kses(): array {
		$shape = array(
			'd'      => true,
			'cx'     => true,
			'cy'     => true,
			'r'      => true,
			'x'      => true,
			'y'      => true,
			'width'  => true,
			'height' => true,
			'rx'     => true,
			'fill'   => true,
		);

		return array(
			'svg'    => array(
				'viewbox'         => true,
				'width'           => true,
				'height'          => true,
				'fill'            => true,
				'stroke'          => true,
				'stroke-width'    => true,
				'stroke-linecap'  => true,
				'stroke-linejoin' => true,
				'aria-hidden'     => true,
				'focusable'       => true,
			),
			'path'   => $shape,
			'circle' => $shape,
			'rect'   => $shape,
		);
	}

	/**
	 * Tamanhos do botão flutuante (chave => rótulo).
	 *
	 * @return array<string, string>
	 */
	public static function floating_sizes(): array {
		return array(
			'small'  => __( 'Pequeno (44 px)', 'usesite-lgpd-consent-mode' ),
			'medium' => __( 'Médio (56 px)', 'usesite-lgpd-consent-mode' ),
			'large'  => __( 'Grande (68 px)', 'usesite-lgpd-consent-mode' ),
		);
	}

	/**
	 * URL da imagem personalizada do botão flutuante, ou '' se não houver
	 * imagem válida (anexo inexistente, removido ou de tipo não aceito).
	 *
	 * @param int $attachment_id ID do anexo na Biblioteca de Mídia.
	 */
	public static function floating_image_url( int $attachment_id ): string {
		if ( $attachment_id <= 0 || ! self::is_allowed_floating_image( $attachment_id ) ) {
			return '';
		}

		$url = wp_get_attachment_image_url( $attachment_id, 'medium' );

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Verifica se o anexo é uma imagem de tipo aceito.
	 *
	 * @param int $attachment_id ID do anexo.
	 */
	public static function is_allowed_floating_image( int $attachment_id ): bool {
		return wp_attachment_is_image( $attachment_id )
			&& in_array( get_post_mime_type( $attachment_id ), self::FLOATING_IMAGE_MIMES, true );
	}

	/**
	 * Cores sugeridas para cada modelo (botão "Usar cores sugeridas" no painel).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function color_presets(): array {
		$classic = array();

		foreach ( self::color_fields() as $key => $field ) {
			$classic[ $key ] = $field['default'];
		}

		return array(
			'classic' => $classic,
			'card'    => array(
				'color_bg'          => '#ffffff',
				'color_text'        => '#1d3b36',
				'color_title'       => '#174a45',
				'color_link'        => '#134e48',
				'color_accept_bg'   => '#174a45',
				'color_accept_text' => '#ffffff',
				'color_reject'      => '#1d3b36',
				'color_icon'        => '#ffffff',
			),
		);
	}

	/**
	 * Cores personalizáveis: chave da opção => rótulo, variável CSS e padrão.
	 *
	 * @return array<string, array{label: string, var: string, default: string}>
	 */
	public static function color_fields(): array {
		return array(
			'color_bg'          => array(
				'label'   => __( 'Fundo do banner', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-bg',
				'default' => '#1f2328',
			),
			'color_text'        => array(
				'label'   => __( 'Texto', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-text',
				'default' => '#f2f4f6',
			),
			'color_title'       => array(
				'label'   => __( 'Título (modelo Cartão) e crédito', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-title',
				'default' => '#f2f4f6',
			),
			'color_link'        => array(
				'label'   => __( 'Link da Política de Privacidade', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-link',
				'default' => '#9cd0ff',
			),
			'color_accept_bg'   => array(
				'label'   => __( 'Botão "Aceitar Todos" — fundo', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-accept-bg',
				'default' => '#2271b1',
			),
			'color_accept_text' => array(
				'label'   => __( 'Botão "Aceitar Todos" — texto', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-accept-text',
				'default' => '#ffffff',
			),
			'color_reject'      => array(
				'label'   => __( 'Botão "Rejeitar" — texto e borda', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-reject',
				'default' => '#f2f4f6',
			),
			'color_icon'        => array(
				'label'   => __( 'Botão flutuante — cor do ícone', 'usesite-lgpd-consent-mode' ),
				'var'     => '--wlcm-icon',
				'default' => '#ffffff',
			),
		);
	}

	/**
	 * Valores padrão das configurações.
	 *
	 * @return array<string, string|int>
	 */
	public static function default_options(): array {
		$defaults = array(
			// Usa a página de privacidade definida em Configurações > Privacidade, se houver.
			'privacy_url'      => (string) get_privacy_policy_url(),
			'cookies_url'      => '',
			'terms_url'        => '',
			'banner_title'     => __( 'Controle sua privacidade', 'usesite-lgpd-consent-mode' ),
			'banner_subtitle'  => __( 'Nosso site usa cookies para melhorar a navegação.', 'usesite-lgpd-consent-mode' ),
			'banner_text'      => __(
				'Utilizamos cookies para analisar o tráfego do site e personalizar anúncios, compartilhando dados com o Google. Você pode aceitar, rejeitar ou escolher suas preferências.',
				'usesite-lgpd-consent-mode'
			),
			'show_preferences' => 1,
			'template'         => self::DEFAULT_TEMPLATE,
			'layout'           => self::DEFAULT_LAYOUT,
			'floating'         => self::DEFAULT_FLOATING,
			'floating_icon'    => self::DEFAULT_FLOATING_ICON,
			'floating_size'    => self::DEFAULT_FLOATING_SIZE,
			// ID do anexo (Biblioteca de Mídia) usado no lugar do desenho; 0 = nenhum.
			'floating_image'   => 0,
			'radius'           => self::DEFAULT_RADIUS,
			'mobile_bottom'    => self::DEFAULT_MOBILE_BOTTOM,
			'optout_url'       => '',
			// Crédito "UseSite Consent": desativado por padrão (diretriz nº 10 do WordPress.org).
			'show_credit'      => 0,
			'credit_url'       => '',
			'renew_granted'    => self::DEFAULT_RENEW_GRANTED,
			'renew_denied'     => self::DEFAULT_RENEW_DENIED,
			// Aumentada no painel para invalidar todos os consentimentos já dados.
			'policy_version'   => 1,
			'log_retention'    => self::DEFAULT_LOG_RETENTION,
		);

		foreach ( self::color_fields() as $key => $field ) {
			$defaults[ $key ] = $field['default'];
		}

		foreach ( self::button_labels() as $key => $label ) {
			$defaults[ $key ] = $label['default'];
		}

		return $defaults;
	}

	/**
	 * Configurações salvas, mescladas com os valores padrão.
	 *
	 * Opções criadas em versões anteriores recebem automaticamente os
	 * novos campos com seus valores padrão.
	 *
	 * @return array<string, string|int>
	 */
	public static function get_options(): array {
		$saved = get_option( WLCM_OPTION, array() );

		if ( ! is_array( $saved ) ) {
			$saved = array();
		}

		$options = wp_parse_args( $saved, self::default_options() );

		// Sites configurados antes da cor do título existir: o título segue a cor do texto.
		if ( ! isset( $saved['color_title'] ) ) {
			$options['color_title'] = $options['color_text'];
		}

		// Antes da cor própria do ícone, ele usava a cor do texto do botão "Aceitar".
		if ( ! isset( $saved['color_icon'] ) ) {
			$options['color_icon'] = $options['color_accept_text'];
		}

		if ( ! array_key_exists( (string) $options['floating_icon'], self::floating_icons() ) ) {
			$options['floating_icon'] = self::DEFAULT_FLOATING_ICON;
		}

		if ( ! array_key_exists( (string) $options['floating_size'], self::floating_sizes() ) ) {
			$options['floating_size'] = self::DEFAULT_FLOATING_SIZE;
		}

		$options['floating_image'] = absint( $options['floating_image'] );

		// Garante que os valores de lista sempre sejam válidos.
		if ( ! array_key_exists( (string) $options['layout'], self::layouts() ) ) {
			$options['layout'] = self::DEFAULT_LAYOUT;
		}

		if ( ! array_key_exists( (string) $options['template'], self::templates() ) ) {
			$options['template'] = self::DEFAULT_TEMPLATE;
		}

		if ( ! array_key_exists( (string) $options['floating'], self::floating_positions() ) ) {
			$options['floating'] = self::DEFAULT_FLOATING;
		}

		$options['show_preferences'] = empty( $options['show_preferences'] ) ? 0 : 1;
		$options['show_credit']      = empty( $options['show_credit'] ) ? 0 : 1;

		// Texto de botão vazio volta ao padrão (um botão sem texto não pode ser usado).
		foreach ( self::button_labels() as $key => $label ) {
			if ( '' === trim( (string) $options[ $key ] ) ) {
				$options[ $key ] = $label['default'];
			}
		}

		$periods = array(
			'renew_granted' => array( self::renew_periods(), self::DEFAULT_RENEW_GRANTED ),
			'renew_denied'  => array( self::renew_periods(), self::DEFAULT_RENEW_DENIED ),
			'log_retention' => array( self::retention_periods(), self::DEFAULT_LOG_RETENTION ),
		);

		foreach ( $periods as $key => [ $choices, $default ] ) {
			$value           = (int) $options[ $key ];
			$options[ $key ] = array_key_exists( $value, $choices ) ? $value : $default;
		}

		$options['policy_version'] = max( 1, (int) $options['policy_version'] );

		return $options;
	}

	/**
	 * Limita o espaço inferior no celular ao intervalo 0–200 px.
	 *
	 * @param mixed $value Valor bruto.
	 */
	public static function sanitize_mobile_bottom( $value ): int {
		return max( 0, min( self::MAX_MOBILE_BOTTOM, absint( $value ) ) );
	}

	/**
	 * Limita o arredondamento ao intervalo 0–32 px.
	 *
	 * @param mixed $value Valor bruto.
	 */
	public static function sanitize_radius( $value ): int {
		return max( 0, min( self::MAX_RADIUS, absint( $value ) ) );
	}

	/**
	 * Declarações das variáveis CSS do banner (cores e arredondamento).
	 *
	 * Cada cor passa por sanitize_hex_color(); valores inválidos voltam ao
	 * padrão, então o resultado é seguro para uso em CSS inline.
	 *
	 * @param array<string, mixed> $options Configurações.
	 */
	public static function css_variables( array $options ): string {
		$declarations = array();

		foreach ( self::color_fields() as $key => $field ) {
			$color          = sanitize_hex_color( (string) ( $options[ $key ] ?? '' ) );
			$declarations[] = $field['var'] . ':' . ( $color ? $color : $field['default'] );
		}

		$declarations[] = '--wlcm-radius:' . self::sanitize_radius( $options['radius'] ?? self::DEFAULT_RADIUS ) . 'px';
		$declarations[] = '--wlcm-mobile-bottom:' . self::sanitize_mobile_bottom( $options['mobile_bottom'] ?? self::DEFAULT_MOBILE_BOTTOM ) . 'px';

		return implode( ';', $declarations ) . ';';
	}
}
