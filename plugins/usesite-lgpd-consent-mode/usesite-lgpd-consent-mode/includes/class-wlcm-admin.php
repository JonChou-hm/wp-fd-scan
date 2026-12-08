<?php
/**
 * Painel administrativo: menu, Settings API e auditoria de consentimentos.
 *
 * @package UseSite_LGPD_Consent_Mode
 */

declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

/**
 * Página "Consentimento LGPD" no wp-admin.
 */
final class WLCM_Admin {

	/** Slug da página de administração. */
	private const PAGE_SLUG = 'wlcm-consentimento-lgpd';

	/** Grupo usado pela Settings API (settings_fields / register_setting). */
	private const SETTINGS_GROUP = 'wlcm_settings_group';

	/** Seção de conteúdo do banner. */
	private const SECTION_ID = 'wlcm_section_banner';

	/** Seção de aparência (modelo, formato, posição e cores). */
	private const APPEARANCE_SECTION_ID = 'wlcm_section_appearance';

	/** Seção de validade do consentimento e retenção dos registros. */
	private const VALIDITY_SECTION_ID = 'wlcm_section_validity';

	/** Capacidade exigida para acessar a página. */
	private const CAPABILITY = 'manage_options';

	/** Quantidade de registros exibidos na aba de auditoria. */
	private const LOGS_LIMIT = 50;

	/** Action do admin-post.php (e do nonce) para exportar os registros em CSV. */
	private const EXPORT_ACTION = 'wlcm_export_csv';

	/** Registros lidos por consulta durante a exportação. */
	private const EXPORT_BATCH = 2000;

	/** Hook suffix retornado por add_menu_page(), usado para carregar os assets só aqui. */
	private string $page_hook = '';

	/**
	 * Registra os ganchos do admin.
	 */
	public function register_hooks(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WLCM_PLUGIN_FILE ), array( $this, 'action_links' ) );
		add_action( 'admin_post_' . self::EXPORT_ACTION, array( $this, 'export_csv' ) );
	}

	/**
	 * Baixa todos os registros de consentimento em CSV.
	 *
	 * Formato pensado para o Excel em português: separador ";" e UTF-8 com BOM.
	 * Os registros são lidos em lotes para não estourar a memória em tabelas grandes.
	 */
	public function export_csv(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'usesite-lgpd-consent-mode' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::EXPORT_ACTION );

		global $wpdb;

		$table    = WLCM_Activator::table_name();
		$filename = 'consentimentos-lgpd-' . wp_date( 'Y-m-d-His' ) . '.csv';

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'X-Content-Type-Options: nosniff' );

		// BOM: faz o Excel reconhecer os acentos. Sai pelo mesmo buffer do php://output abaixo.
		echo "\xEF\xBB\xBF";

		// Stream de saída da resposta HTTP (não é um arquivo em disco, por isso não usa WP_Filesystem).
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		if ( false === $out ) {
			exit;
		}

		fputcsv(
			$out,
			array(
				__( 'ID', 'usesite-lgpd-consent-mode' ),
				__( 'Data/Hora (fuso do site)', 'usesite-lgpd-consent-mode' ),
				__( 'Data/Hora (UTC)', 'usesite-lgpd-consent-mode' ),
				__( 'Token anônimo', 'usesite-lgpd-consent-mode' ),
				__( 'Analytics', 'usesite-lgpd-consent-mode' ),
				__( 'Marketing', 'usesite-lgpd-consent-mode' ),
				__( 'Página', 'usesite-lgpd-consent-mode' ),
			),
			';'
		);

		$last_id = 0;

		do {
			// Paginação por ID (mais rápida que OFFSET em tabelas grandes).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					'SELECT id, user_token, consent_date, analytics_status, marketing_status, page_url
					 FROM %i
					 WHERE id > %d
					 ORDER BY id ASC
					 LIMIT %d',
					$table,
					$last_id,
					self::EXPORT_BATCH
				)
			);

			foreach ( (array) $rows as $row ) {
				$last_id = (int) $row->id;

				fputcsv(
					$out,
					array_map(
						array( $this, 'csv_cell' ),
						array(
							(string) $row->id,
							get_date_from_gmt( (string) $row->consent_date, 'd/m/Y H:i:s' ),
							(string) $row->consent_date,
							(string) $row->user_token,
							(string) $row->analytics_status,
							(string) $row->marketing_status,
							(string) $row->page_url,
						)
					),
					';'
				);
			}
		} while ( is_array( $rows ) && count( $rows ) === self::EXPORT_BATCH );

		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}

	/**
	 * Impede que o Excel interprete uma célula como fórmula (CSV injection).
	 *
	 * @param string $value Valor da célula.
	 */
	private function csv_cell( string $value ): string {
		return '' !== $value && in_array( $value[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ? "'" . $value : $value;
	}

	/**
	 * Cria o menu de nível superior "Consentimento LGPD".
	 */
	public function add_menu(): void {
		$this->page_hook = (string) add_menu_page(
			__( 'Consentimento LGPD', 'usesite-lgpd-consent-mode' ),
			__( 'Consentimento LGPD', 'usesite-lgpd-consent-mode' ),
			self::CAPABILITY,
			self::PAGE_SLUG,
			array( $this, 'render_page' ),
			'dashicons-shield',
			81
		);
	}

	/**
	 * Carrega CSS/JS do admin apenas na página do plugin.
	 *
	 * O CSS do banner também é carregado aqui para a pré-visualização ao vivo.
	 *
	 * @param string $hook_suffix Página atual do admin.
	 */
	public function enqueue_assets( $hook_suffix ): void {
		if ( '' === $this->page_hook || $hook_suffix !== $this->page_hook ) {
			return;
		}

		wp_enqueue_style( 'wp-color-picker' );

		// Biblioteca de Mídia, para escolher a imagem do botão flutuante.
		wp_enqueue_media();

		wp_enqueue_style(
			WLCM_Frontend::HANDLE,
			WLCM_PLUGIN_URL . 'assets/css/consent-banner.css',
			array(),
			WLCM_VERSION
		);

		wp_enqueue_style(
			'wlcm-admin',
			WLCM_PLUGIN_URL . 'assets/css/admin.css',
			array( WLCM_Frontend::HANDLE ),
			WLCM_VERSION
		);

		wp_enqueue_script(
			'wlcm-admin',
			WLCM_PLUGIN_URL . 'assets/js/admin.js',
			array( 'jquery', 'wp-color-picker' ),
			WLCM_VERSION,
			array( 'in_footer' => true )
		);

		// Cores sugeridas de cada modelo, usadas pelo botão "Usar cores sugeridas".
		wp_add_inline_script(
			'wlcm-admin',
			'window.wlcmAdmin = ' . wp_json_encode(
				array(
					'presets' => WLCM_Plugin::color_presets(),
					// SVGs dos desenhos (gerados pelo próprio plugin) para a prévia ao vivo.
					'icons'   => array_map(
						static fn( string $key ): string => WLCM_Plugin::floating_icon_svg( $key ),
						array_combine( array_keys( WLCM_Plugin::floating_icons() ), array_keys( WLCM_Plugin::floating_icons() ) )
					),
					'mimes'   => WLCM_Plugin::FLOATING_IMAGE_MIMES,
					'i18n'    => array(
						'mediaTitle'  => __( 'Imagem do botão flutuante', 'usesite-lgpd-consent-mode' ),
						'mediaButton' => __( 'Usar esta imagem', 'usesite-lgpd-consent-mode' ),
						'badType'     => __( 'Escolha uma imagem PNG, WebP, JPG ou GIF.', 'usesite-lgpd-consent-mode' ),
					),
					// Campo de texto de cada botão => botão na pré-visualização.
					'labels'  => array_map(
						static fn( array $label ): array => array(
							'selector' => $label['selector'],
							'default'  => $label['default'],
						),
						WLCM_Plugin::button_labels()
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * Adiciona o link "Configurações" na lista de plugins.
	 *
	 * @param array<int|string, string> $links Links existentes.
	 * @return array<int|string, string>
	 */
	public function action_links( $links ): array {
		$url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );

		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Configurações', 'usesite-lgpd-consent-mode' ) )
		);

		return $links;
	}

	/*
	 * ---------------------------------------------------------------------
	 * Settings API
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Registra a opção, as seções e os campos.
	 *
	 * Os títulos dos campos são impressos sem escape pelo WordPress, por isso
	 * passam por esc_html().
	 */
	public function register_settings(): void {
		register_setting(
			self::SETTINGS_GROUP,
			WLCM_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize_options' ),
				'default'           => WLCM_Plugin::default_options(),
				'show_in_rest'      => false,
			)
		);

		/*
		 * Seção: conteúdo.
		 */
		add_settings_section(
			self::SECTION_ID,
			__( 'Conteúdo do Banner', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_section_intro' ),
			self::PAGE_SLUG
		);

		$this->add_text_field(
			'banner_title',
			__( 'Título', 'usesite-lgpd-consent-mode' ),
			__( 'Exibido apenas no modelo Cartão. Deixe em branco para ocultar.', 'usesite-lgpd-consent-mode' )
		);

		$this->add_text_field(
			'banner_subtitle',
			__( 'Subtítulo', 'usesite-lgpd-consent-mode' ),
			__( 'Frase curta abaixo do título. Exibida apenas no modelo Cartão. Deixe em branco para ocultar.', 'usesite-lgpd-consent-mode' )
		);

		add_settings_field(
			'wlcm_banner_text',
			esc_html__( 'Texto descritivo do Banner', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_banner_text' ),
			self::PAGE_SLUG,
			self::SECTION_ID,
			array( 'label_for' => 'wlcm_banner_text' )
		);

		$this->add_text_field(
			'privacy_url',
			__( 'URL da Política de Privacidade', 'usesite-lgpd-consent-mode' ),
			__( 'Endereço completo da página da sua Política de Privacidade.', 'usesite-lgpd-consent-mode' ),
			'url'
		);

		$this->add_text_field(
			'cookies_url',
			__( 'URL da Política de Cookies', 'usesite-lgpd-consent-mode' ),
			__( 'Opcional. O link só aparece se preenchido.', 'usesite-lgpd-consent-mode' ),
			'url'
		);

		$this->add_text_field(
			'terms_url',
			__( 'URL dos Termos de Uso', 'usesite-lgpd-consent-mode' ),
			__( 'Opcional. O link só aparece se preenchido.', 'usesite-lgpd-consent-mode' ),
			'url'
		);

		$this->add_text_field(
			'optout_url',
			__( 'URL de Opt-out', 'usesite-lgpd-consent-mode' ),
			__( 'Opcional. Página onde o visitante pode se opor ao tratamento dos dados (ex.: formulário de solicitação do titular). O link "Opt-out" só aparece se preenchido.', 'usesite-lgpd-consent-mode' ),
			'url'
		);

		foreach ( WLCM_Plugin::button_labels() as $key => $label ) {
			$this->add_text_field(
				$key,
				$label['label'],
				sprintf(
					/* translators: %s: texto padrão do botão. */
					__( 'Padrão: "%s". Deixe em branco para usar o padrão.', 'usesite-lgpd-consent-mode' ),
					$label['default']
				)
			);
		}

		add_settings_field(
			'wlcm_show_preferences',
			esc_html__( 'Botão "Minhas opções"', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_show_preferences' ),
			self::PAGE_SLUG,
			self::SECTION_ID,
			array( 'label_for' => 'wlcm_show_preferences' )
		);

		/*
		 * Seção: aparência.
		 */
		add_settings_section(
			self::APPEARANCE_SECTION_ID,
			__( 'Aparência', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_section_appearance' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'wlcm_template',
			esc_html__( 'Modelo', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_template' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array( 'label_for' => 'wlcm_template' )
		);

		add_settings_field(
			'wlcm_layout',
			esc_html__( 'Formato e posição', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array(
				'label_for' => 'wlcm_layout',
				'key'       => 'layout',
				'choices'   => WLCM_Plugin::layouts(),
			)
		);

		add_settings_field(
			'wlcm_floating',
			esc_html__( 'Botão flutuante de preferências', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array(
				'label_for'   => 'wlcm_floating',
				'key'         => 'floating',
				'choices'     => WLCM_Plugin::floating_positions(),
				'description' => __( 'Ícone exibido depois que o visitante faz a escolha. Ao clicar, o banner reabre para alterar ou revogar o consentimento.', 'usesite-lgpd-consent-mode' ),
			)
		);

		add_settings_field(
			'wlcm_floating_icon',
			esc_html__( 'Ícone do botão flutuante', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_floating_icon' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID
		);

		add_settings_field(
			'wlcm_floating_size',
			esc_html__( 'Tamanho do botão flutuante', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array(
				'label_for' => 'wlcm_floating_size',
				'key'       => 'floating_size',
				'choices'   => WLCM_Plugin::floating_sizes(),
			)
		);

		foreach ( WLCM_Plugin::color_fields() as $key => $field ) {
			add_settings_field(
				'wlcm_' . $key,
				esc_html( $field['label'] ),
				array( $this, 'render_field_color' ),
				self::PAGE_SLUG,
				self::APPEARANCE_SECTION_ID,
				array(
					'label_for' => 'wlcm_' . $key,
					'key'       => $key,
				)
			);
		}

		add_settings_field(
			'wlcm_radius',
			esc_html__( 'Arredondamento dos cantos', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_radius' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array( 'label_for' => 'wlcm_radius' )
		);

		add_settings_field(
			'wlcm_mobile_bottom',
			esc_html__( 'Espaço inferior no celular', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_mobile_bottom' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array( 'label_for' => 'wlcm_mobile_bottom' )
		);

		add_settings_field(
			'wlcm_show_credit',
			esc_html__( 'Crédito "UseSite Consent"', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_credit' ),
			self::PAGE_SLUG,
			self::APPEARANCE_SECTION_ID,
			array( 'label_for' => 'wlcm_show_credit' )
		);

		/*
		 * Seção: validade e retenção.
		 */
		add_settings_section(
			self::VALIDITY_SECTION_ID,
			__( 'Validade do Consentimento e Retenção', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_section_validity' ),
			self::PAGE_SLUG
		);

		add_settings_field(
			'wlcm_renew_granted',
			esc_html__( 'Pedir novamente após aceite', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::VALIDITY_SECTION_ID,
			array(
				'label_for'   => 'wlcm_renew_granted',
				'key'         => 'renew_granted',
				'choices'     => WLCM_Plugin::renew_periods(),
				'description' => __( 'Quando o visitante aceitou ao menos uma categoria (Análise ou Marketing), o banner reabre após este prazo.', 'usesite-lgpd-consent-mode' ),
			)
		);

		add_settings_field(
			'wlcm_renew_denied',
			esc_html__( 'Pedir novamente após recusa', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::VALIDITY_SECTION_ID,
			array(
				'label_for'   => 'wlcm_renew_denied',
				'key'         => 'renew_denied',
				'choices'     => WLCM_Plugin::renew_periods(),
				'description' => __( 'Quando o visitante recusou tudo, o banner reabre após este prazo.', 'usesite-lgpd-consent-mode' ),
			)
		);

		add_settings_field(
			'wlcm_renew_consent',
			esc_html__( 'Novo consentimento para todos', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_policy_version' ),
			self::PAGE_SLUG,
			self::VALIDITY_SECTION_ID,
			array( 'label_for' => 'wlcm_renew_consent' )
		);

		add_settings_field(
			'wlcm_log_retention',
			esc_html__( 'Manter registros de consentimento por', 'usesite-lgpd-consent-mode' ),
			array( $this, 'render_field_select' ),
			self::PAGE_SLUG,
			self::VALIDITY_SECTION_ID,
			array(
				'label_for'   => 'wlcm_log_retention',
				'key'         => 'log_retention',
				'choices'     => WLCM_Plugin::retention_periods(),
				'description' => __( 'Registros mais antigos que este prazo são apagados automaticamente uma vez por dia. A LGPD não fixa um prazo: mantenha pelo tempo em que a prova de consentimento pode ser exigida.', 'usesite-lgpd-consent-mode' ),
			)
		);
	}

	/**
	 * Registra um campo de texto/URL na seção de conteúdo.
	 *
	 * @param string $key         Chave da opção.
	 * @param string $label       Rótulo do campo.
	 * @param string $description Texto de ajuda.
	 * @param string $type        "text" ou "url".
	 */
	private function add_text_field( string $key, string $label, string $description, string $type = 'text' ): void {
		add_settings_field(
			'wlcm_' . $key,
			esc_html( $label ),
			array( $this, 'render_field_input' ),
			self::PAGE_SLUG,
			self::SECTION_ID,
			array(
				'label_for'   => 'wlcm_' . $key,
				'key'         => $key,
				'type'        => $type,
				'description' => $description,
			)
		);
	}

	/**
	 * Sanitiza e valida os dados enviados pelo formulário.
	 *
	 * O nonce e a capacidade já são verificados pelo options.php
	 * (via settings_fields()), que é quem chama este callback.
	 *
	 * @param mixed $input Valores enviados.
	 * @return array<string, string|int>
	 */
	public function sanitize_options( $input ): array {
		$input    = is_array( $input ) ? $input : array();
		$defaults = WLCM_Plugin::default_options();
		$output   = WLCM_Plugin::get_options();

		// URLs: apenas http/https. Se inválida, mantém o valor anterior e avisa.
		$url_labels = array(
			'privacy_url' => __( 'Política de Privacidade', 'usesite-lgpd-consent-mode' ),
			'cookies_url' => __( 'Política de Cookies', 'usesite-lgpd-consent-mode' ),
			'terms_url'   => __( 'Termos de Uso', 'usesite-lgpd-consent-mode' ),
			'optout_url'  => __( 'Opt-out', 'usesite-lgpd-consent-mode' ),
			'credit_url'  => __( 'Crédito', 'usesite-lgpd-consent-mode' ),
		);

		foreach ( $url_labels as $key => $label ) {
			$raw = $this->input_string( $input, $key );
			$url = esc_url_raw( $raw, array( 'http', 'https' ) );

			if ( '' !== $raw && '' === $url ) {
				add_settings_error(
					WLCM_OPTION,
					'wlcm_invalid_' . $key,
					sprintf(
						/* translators: %s: nome da página (ex.: Política de Cookies). */
						__( 'A URL de "%s" é inválida. Use um endereço começando com http:// ou https://.', 'usesite-lgpd-consent-mode' ),
						$label
					)
				);
				continue;
			}

			$output[ $key ] = $url;
		}

		// Título e subtítulo: texto puro em uma linha; podem ficar vazios.
		$output['banner_title']    = sanitize_text_field( $this->input_string( $input, 'banner_title' ) );
		$output['banner_subtitle'] = sanitize_text_field( $this->input_string( $input, 'banner_subtitle' ) );

		// Texto do banner: texto puro, preservando quebras de linha; obrigatório.
		$text                  = sanitize_textarea_field( $this->input_string( $input, 'banner_text' ) );
		$output['banner_text'] = '' !== $text ? $text : $defaults['banner_text'];

		// Checkbox: ausente no POST quando desmarcado.
		$output['show_preferences'] = empty( $input['show_preferences'] ) ? 0 : 1;
		$output['show_credit']      = empty( $input['show_credit'] ) ? 0 : 1;

		// Imagem do botão flutuante: só anexos de imagem PNG/WebP/JPG/GIF; senão nenhuma.
		$image_id = isset( $input['floating_image'] ) && is_scalar( $input['floating_image'] ) ? absint( $input['floating_image'] ) : 0;

		if ( $image_id > 0 && ! WLCM_Plugin::is_allowed_floating_image( $image_id ) ) {
			add_settings_error(
				WLCM_OPTION,
				'wlcm_invalid_floating_image',
				__( 'A imagem do botão flutuante precisa ser PNG, WebP, JPG ou GIF. O desenho escolhido continua sendo usado.', 'usesite-lgpd-consent-mode' )
			);
			$image_id = 0;
		}

		$output['floating_image'] = $image_id;

		// Textos dos botões: texto puro, uma linha, até 40 caracteres; vazio = padrão.
		foreach ( WLCM_Plugin::button_labels() as $key => $label ) {
			$text           = mb_substr( sanitize_text_field( $this->input_string( $input, $key ) ), 0, WLCM_Plugin::BUTTON_LABEL_MAX );
			$output[ $key ] = '' !== $text ? $text : $label['default'];
		}

		// Campos de lista: apenas valores permitidos.
		$lists = array(
			'template'      => WLCM_Plugin::templates(),
			'layout'        => WLCM_Plugin::layouts(),
			'floating'      => WLCM_Plugin::floating_positions(),
			'floating_icon' => WLCM_Plugin::floating_icons(),
			'floating_size' => WLCM_Plugin::floating_sizes(),
		);

		foreach ( $lists as $key => $choices ) {
			$value          = sanitize_key( $this->input_string( $input, $key ) );
			$output[ $key ] = array_key_exists( $value, $choices ) ? $value : $defaults[ $key ];
		}

		// Cores: apenas hexadecimais válidos (#abc ou #aabbcc); senão volta ao padrão.
		foreach ( WLCM_Plugin::color_fields() as $key => $field ) {
			$color          = sanitize_hex_color( $this->input_string( $input, $key ) );
			$output[ $key ] = $color ? $color : $field['default'];
		}

		// Arredondamento: inteiro entre 0 e 32.
		$output['radius'] = WLCM_Plugin::sanitize_radius( $input['radius'] ?? $defaults['radius'] );

		// Espaço inferior no celular: inteiro entre 0 e 200.
		$output['mobile_bottom'] = WLCM_Plugin::sanitize_mobile_bottom( $input['mobile_bottom'] ?? $defaults['mobile_bottom'] );

		// Prazos: apenas valores da lista; senão volta ao padrão.
		$periods = array(
			'renew_granted' => WLCM_Plugin::renew_periods(),
			'renew_denied'  => WLCM_Plugin::renew_periods(),
			'log_retention' => WLCM_Plugin::retention_periods(),
		);

		foreach ( $periods as $key => $choices ) {
			// Aceita string do formulário ou int (segunda chamada do callback recebe o array já sanitizado).
			$raw            = isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';
			$output[ $key ] = ( '' !== $raw && ctype_digit( $raw ) && array_key_exists( (int) $raw, $choices ) ) ? (int) $raw : $defaults[ $key ];
		}

		/*
		 * A versão nunca vem do formulário: só é incrementada pela caixa
		 * "Pedir novo consentimento". Partindo do valor salvo, uma segunda
		 * chamada deste callback (comportamento do add_option) não incrementa
		 * de novo, pois recebe $output, que não contém "renew_consent".
		 */
		if ( ! empty( $input['renew_consent'] ) ) {
			$output['policy_version'] = (int) $output['policy_version'] + 1;

			add_settings_error(
				WLCM_OPTION,
				'wlcm_policy_version',
				__( 'Todos os visitantes verão o banner novamente para renovar o consentimento. Se o site usa cache de páginas, limpe o cache para aplicar imediatamente.', 'usesite-lgpd-consent-mode' ),
				'info'
			);
		}

		return $output;
	}

	/**
	 * Lê um valor de texto do array enviado, ignorando tipos inesperados.
	 *
	 * @param array<mixed> $input Dados enviados.
	 * @param string       $key   Chave desejada.
	 */
	private function input_string( array $input, string $key ): string {
		return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : '';
	}

	/*
	 * ---------------------------------------------------------------------
	 * Renderização dos campos
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Texto introdutório da seção de conteúdo.
	 */
	public function render_section_intro(): void {
		echo '<p>' . esc_html__( 'Defina os textos e links exibidos no banner de consentimento de cookies.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo genérico de texto ou URL.
	 *
	 * @param array{key: string, type?: string, description?: string} $args Argumentos do add_settings_field().
	 */
	public function render_field_input( $args ): void {
		$key     = (string) ( $args['key'] ?? '' );
		$is_url  = 'url' === ( $args['type'] ?? 'text' );
		$options = WLCM_Plugin::get_options();

		printf(
			'<input type="%1$s" id="wlcm_%2$s" name="%3$s[%2$s]" value="%4$s" class="%5$s" %6$s/>',
			esc_attr( $is_url ? 'url' : 'text' ),
			esc_attr( $key ),
			esc_attr( WLCM_OPTION ),
			esc_attr( (string) ( $options[ $key ] ?? '' ) ),
			esc_attr( $is_url ? 'regular-text code' : 'regular-text' ),
			$is_url ? 'placeholder="https://" ' : ''
		);

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Campo: texto descritivo do banner.
	 */
	public function render_field_banner_text(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<textarea id="wlcm_banner_text" name="%1$s[banner_text]" rows="5" class="large-text">%2$s</textarea>',
			esc_attr( WLCM_OPTION ),
			esc_textarea( (string) $options['banner_text'] )
		);

		echo '<p class="description">' . esc_html__( 'Texto simples (HTML não é permitido). Os links das políticas são adicionados automaticamente.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo: exibir o botão "Minhas opções".
	 */
	public function render_field_show_preferences(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<label><input type="checkbox" id="wlcm_show_preferences" name="%1$s[show_preferences]" value="1" %2$s /> %3$s</label>',
			esc_attr( WLCM_OPTION ),
			checked( 1, (int) $options['show_preferences'], false ),
			esc_html__( 'Permitir que o visitante escolha separadamente entre cookies de Análise e de Marketing', 'usesite-lgpd-consent-mode' )
		);
	}

	/**
	 * Introdução da seção de aparência, com a pré-visualização ao vivo.
	 */
	public function render_section_appearance(): void {
		$options = WLCM_Plugin::get_options();

		echo '<p>' . esc_html__( 'Escolha o modelo, onde o banner aparece e suas cores. A pré-visualização abaixo é atualizada enquanto você edita; clique em "Salvar alterações" para aplicar no site.', 'usesite-lgpd-consent-mode' ) . '</p>';

		echo '<div class="wlcm-preview" role="img" aria-label="' . esc_attr__( 'Pré-visualização do banner', 'usesite-lgpd-consent-mode' ) . '">';
		echo '<div class="wlcm-preview__page" aria-hidden="true"><span></span><span></span><span></span><span></span><span></span></div>';
		WLCM_Frontend::render_banner_markup( $options, true );
		WLCM_Frontend::render_floating_button( $options, true );
		echo '</div>';
	}

	/**
	 * Campo: desenho do botão flutuante e imagem personalizada.
	 */
	public function render_field_floating_icon(): void {
		$options   = WLCM_Plugin::get_options();
		$current   = (string) $options['floating_icon'];
		$image_id  = (int) $options['floating_image'];
		$image_url = WLCM_Plugin::floating_image_url( $image_id );

		echo '<fieldset class="wlcm-icon-choices"><legend class="screen-reader-text">' . esc_html__( 'Desenho do ícone', 'usesite-lgpd-consent-mode' ) . '</legend>';

		foreach ( WLCM_Plugin::floating_icons() as $key => $icon ) {
			printf(
				'<label class="wlcm-icon-choice"><input type="radio" name="%1$s[floating_icon]" value="%2$s" %3$s /><span class="wlcm-icon-choice__preview">%4$s</span><span class="wlcm-icon-choice__label">%5$s</span></label>',
				esc_attr( WLCM_OPTION ),
				esc_attr( $key ),
				checked( $current, $key, false ),
				wp_kses( WLCM_Plugin::floating_icon_svg( $key, 24 ), WLCM_Plugin::svg_kses() ),
				esc_html( $icon['label'] )
			);
		}

		echo '</fieldset>';
		?>
		<div class="wlcm-image-picker">
			<p><strong><?php esc_html_e( 'Ou use uma imagem própria', 'usesite-lgpd-consent-mode' ); ?></strong></p>
			<input type="hidden" id="wlcm_floating_image" name="<?php echo esc_attr( WLCM_OPTION ); ?>[floating_image]" value="<?php echo esc_attr( (string) ( '' !== $image_url ? $image_id : 0 ) ); ?>" />
			<span class="wlcm-image-picker__thumb"<?php echo '' === $image_url ? ' hidden' : ''; ?>>
				<img id="wlcm-floating-image-thumb" src="<?php echo esc_url( $image_url ); ?>" alt="" />
			</span>
			<button type="button" class="button" id="wlcm-floating-image-select"><?php esc_html_e( 'Escolher imagem', 'usesite-lgpd-consent-mode' ); ?></button>
			<button type="button" class="button-link button-link-delete" id="wlcm-floating-image-remove"<?php echo '' === $image_url ? ' hidden' : ''; ?>><?php esc_html_e( 'Remover imagem', 'usesite-lgpd-consent-mode' ); ?></button>
			<p class="description"><?php esc_html_e( 'PNG quadrado com fundo transparente, de preferência 128×128 px (também aceita WebP, JPG e GIF). A imagem é encaixada dentro do círculo sem cortes. Com uma imagem escolhida, ela substitui o desenho acima.', 'usesite-lgpd-consent-mode' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Campo: crédito "UseSite Consent" (opcional, desativado por padrão).
	 */
	public function render_field_credit(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<label><input type="checkbox" id="wlcm_show_credit" name="%1$s[show_credit]" value="1" %2$s /> %3$s</label>',
			esc_attr( WLCM_OPTION ),
			checked( 1, (int) $options['show_credit'], false ),
			esc_html__( 'Exibir "UseSite Consent" no banner', 'usesite-lgpd-consent-mode' )
		);

		printf(
			'<p><label for="wlcm_credit_url">%1$s</label><br /><input type="url" id="wlcm_credit_url" name="%2$s[credit_url]" value="%3$s" class="regular-text code" placeholder="https://" /></p>',
			esc_html__( 'Link do crédito (opcional)', 'usesite-lgpd-consent-mode' ),
			esc_attr( WLCM_OPTION ),
			esc_attr( (string) $options['credit_url'] )
		);

		echo '<p class="description">' . esc_html__( 'Texto discreto no canto superior direito do banner. Com link preenchido, abre em nova aba (rel="nofollow"). Desativado por padrão.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo: modelo visual, com o botão de cores sugeridas.
	 */
	public function render_field_template(): void {
		$this->render_field_select(
			array(
				'key'     => 'template',
				'choices' => WLCM_Plugin::templates(),
			)
		);

		printf(
			' <button type="button" class="button" id="wlcm-apply-preset">%s</button>',
			esc_html__( 'Usar cores sugeridas', 'usesite-lgpd-consent-mode' )
		);

		echo '<p class="description">' . esc_html__( 'O modelo Cartão funciona melhor com "Caixa flutuante" ou "Janela central". "Usar cores sugeridas" preenche as cores com a paleta do modelo escolhido (ainda é preciso salvar).', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo genérico de seleção.
	 *
	 * @param array{key: string, choices: array<string, string>, description?: string} $args Argumentos.
	 */
	public function render_field_select( $args ): void {
		$key     = (string) ( $args['key'] ?? '' );
		$choices = is_array( $args['choices'] ?? null ) ? $args['choices'] : array();
		$current = (string) ( WLCM_Plugin::get_options()[ $key ] ?? '' );

		printf( '<select id="wlcm_%1$s" name="%2$s[%1$s]">', esc_attr( $key ), esc_attr( WLCM_OPTION ) );

		foreach ( $choices as $value => $label ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( (string) $value ),
				selected( $current, (string) $value, false ),
				esc_html( $label )
			);
		}

		echo '</select>';

		if ( ! empty( $args['description'] ) ) {
			echo '<p class="description">' . esc_html( (string) $args['description'] ) . '</p>';
		}
	}

	/**
	 * Campo: seletor de cor (wp-color-picker).
	 *
	 * @param array{key: string} $args Argumentos do add_settings_field().
	 */
	public function render_field_color( $args ): void {
		$fields = WLCM_Plugin::color_fields();
		$key    = (string) ( $args['key'] ?? '' );

		if ( ! isset( $fields[ $key ] ) ) {
			return;
		}

		$options = WLCM_Plugin::get_options();

		printf(
			'<input type="text" id="wlcm_%1$s" name="%2$s[%1$s]" value="%3$s" class="wlcm-color-field" data-default-color="%4$s" data-css-var="%5$s" data-color-key="%1$s" maxlength="7" />',
			esc_attr( $key ),
			esc_attr( WLCM_OPTION ),
			esc_attr( (string) $options[ $key ] ),
			esc_attr( $fields[ $key ]['default'] ),
			esc_attr( $fields[ $key ]['var'] )
		);
	}

	/**
	 * Campo: espaço inferior no celular (acima de botões fixos, como o do WhatsApp).
	 */
	public function render_field_mobile_bottom(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<input type="number" id="wlcm_mobile_bottom" name="%1$s[mobile_bottom]" value="%2$s" min="0" max="%3$d" step="1" class="small-text" /> px',
			esc_attr( WLCM_OPTION ),
			esc_attr( (string) WLCM_Plugin::sanitize_mobile_bottom( $options['mobile_bottom'] ) ),
			(int) WLCM_Plugin::MAX_MOBILE_BOTTOM
		);

		echo '<p class="description">' . esc_html__( 'Em telas de até 600 px, sobe o banner de consentimento (barra no rodapé, caixas nos cantos inferiores e janela central) para não ficar atrás de botões fixos como o do WhatsApp. O botão flutuante não muda de posição. 80 px costuma ser suficiente; use 0 para desativar.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo: arredondamento dos cantos.
	 */
	public function render_field_radius(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<input type="number" id="wlcm_radius" name="%1$s[radius]" value="%2$s" min="0" max="32" step="1" class="small-text" /> px',
			esc_attr( WLCM_OPTION ),
			esc_attr( (string) WLCM_Plugin::sanitize_radius( $options['radius'] ) )
		);

		echo '<p class="description">' . esc_html__( 'De 0 (cantos retos) a 32 px. No modelo Cartão os botões ficam proporcionalmente mais arredondados.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Introdução da seção de validade e retenção.
	 */
	public function render_section_validity(): void {
		echo '<p>' . esc_html__( 'Defina de quanto em quanto tempo o banner volta a aparecer para confirmar a escolha do visitante, e por quanto tempo os registros de auditoria são mantidos.', 'usesite-lgpd-consent-mode' ) . '</p>';
	}

	/**
	 * Campo: versão da política / pedir novo consentimento a todos.
	 */
	public function render_field_policy_version(): void {
		$options = WLCM_Plugin::get_options();

		printf(
			'<label><input type="checkbox" id="wlcm_renew_consent" name="%1$s[renew_consent]" value="1" /> %2$s</label>',
			esc_attr( WLCM_OPTION ),
			esc_html__( 'Pedir novo consentimento a todos os visitantes ao salvar', 'usesite-lgpd-consent-mode' )
		);

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: %d: versão atual da política de consentimento. */
				__( 'Use quando mudar a Política de Privacidade ou adicionar novas ferramentas de rastreamento. Todas as escolhas anteriores deixam de valer. Versão atual: %d.', 'usesite-lgpd-consent-mode' ),
				(int) $options['policy_version']
			)
		) . '</p>';
	}

	/*
	 * ---------------------------------------------------------------------
	 * Renderização da página
	 * ---------------------------------------------------------------------
	 */

	/**
	 * Página principal com abas: Configurações e Auditoria.
	 */
	public function render_page(): void {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'Você não tem permissão para acessar esta página.', 'usesite-lgpd-consent-mode' ) );
		}

		$tabs = array(
			'settings' => __( 'Configurações', 'usesite-lgpd-consent-mode' ),
			'logs'     => __( 'Registros de Consentimento', 'usesite-lgpd-consent-mode' ),
		);

		// Apenas leitura de navegação (sem alteração de estado): não exige nonce.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$current = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'settings';
		$current = array_key_exists( $current, $tabs ) ? $current : 'settings';
		?>
		<div class="wrap wlcm-wrap">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Abas secundárias', 'usesite-lgpd-consent-mode' ); ?>">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a
						href="<?php echo esc_url( add_query_arg( array( 'page' => self::PAGE_SLUG, 'tab' => $slug ), admin_url( 'admin.php' ) ) ); ?>"
						class="nav-tab <?php echo $slug === $current ? 'nav-tab-active' : ''; ?>"
						<?php echo $slug === $current ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'logs' === $current ) {
				$this->render_logs_tab();
			} else {
				$this->render_settings_tab();
			}
			?>
		</div>
		<?php
	}

	/**
	 * Aba de configurações (formulário da Settings API).
	 */
	private function render_settings_tab(): void {
		// Páginas de menu de nível superior não exibem os avisos automaticamente.
		settings_errors();
		?>
		<form action="options.php" method="post">
			<?php
			settings_fields( self::SETTINGS_GROUP ); // Gera nonce, action e option_page.
			do_settings_sections( self::PAGE_SLUG );
			submit_button( __( 'Salvar alterações', 'usesite-lgpd-consent-mode' ) );
			?>
		</form>
		<?php
	}

	/**
	 * Aba de auditoria: últimos 50 consentimentos gravados.
	 */
	private function render_logs_tab(): void {
		global $wpdb;

		$table = WLCM_Activator::table_name();

		// %i (identificador) disponível desde o WP 6.2.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, user_token, consent_date, analytics_status, marketing_status, page_url
				 FROM %i
				 ORDER BY id DESC
				 LIMIT %d',
				$table,
				self::LOGS_LIMIT
			)
		);
		?>
		<p>
			<?php
			printf(
				/* translators: 1: quantidade exibida, 2: total de registros. */
				esc_html__( 'Exibindo os últimos %1$s de %2$s registros de consentimento. Os horários estão no fuso horário do site.', 'usesite-lgpd-consent-mode' ),
				esc_html( number_format_i18n( min( self::LOGS_LIMIT, $total ) ) ),
				esc_html( number_format_i18n( $total ) )
			);

			$retention = (int) WLCM_Plugin::get_options()['log_retention'];

			if ( $retention > 0 ) {
				echo ' ' . esc_html(
					sprintf(
						/* translators: %s: prazo de retenção (ex.: 5 anos). */
						__( 'Registros com mais de %s são apagados automaticamente.', 'usesite-lgpd-consent-mode' ),
						WLCM_Plugin::retention_periods()[ $retention ]
					)
				);
			}
			?>
		</p>

		<?php if ( $total > 0 ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wlcm-export">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::EXPORT_ACTION ); ?>" />
				<?php wp_nonce_field( self::EXPORT_ACTION ); ?>
				<?php
				submit_button(
					sprintf(
						/* translators: %s: total de registros. */
						__( 'Exportar CSV (%s registros)', 'usesite-lgpd-consent-mode' ),
						number_format_i18n( $total )
					),
					'secondary',
					'wlcm-export-submit',
					false
				);
				?>
			</form>
		<?php endif; ?>

		<table class="widefat striped wlcm-logs">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'ID', 'usesite-lgpd-consent-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Data/Hora', 'usesite-lgpd-consent-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Token anônimo', 'usesite-lgpd-consent-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Analytics', 'usesite-lgpd-consent-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Marketing', 'usesite-lgpd-consent-mode' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Página', 'usesite-lgpd-consent-mode' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $rows ) ) : ?>
					<tr>
						<td colspan="6"><?php esc_html_e( 'Nenhum consentimento registrado até o momento.', 'usesite-lgpd-consent-mode' ); ?></td>
					</tr>
				<?php else : ?>
					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $row->id ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( (string) $row->consent_date, 'd/m/Y H:i:s' ) ); ?></td>
							<td><code><?php echo esc_html( (string) $row->user_token ); ?></code></td>
							<td><?php $this->render_status_badge( (string) $row->analytics_status ); ?></td>
							<td><?php $this->render_status_badge( (string) $row->marketing_status ); ?></td>
							<td class="wlcm-logs__url">
								<?php if ( '' !== (string) $row->page_url ) : ?>
									<a href="<?php echo esc_url( (string) $row->page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $row->page_url ); ?></a>
								<?php else : ?>
									&mdash;
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Exibe um selo visual para o status de consentimento.
	 *
	 * @param string $status "granted" ou "denied".
	 */
	private function render_status_badge( string $status ): void {
		$granted = 'granted' === $status;

		printf(
			'<span class="wlcm-badge %1$s">%2$s</span>',
			esc_attr( $granted ? 'wlcm-badge--granted' : 'wlcm-badge--denied' ),
			esc_html( $granted ? __( 'Concedido', 'usesite-lgpd-consent-mode' ) : __( 'Negado', 'usesite-lgpd-consent-mode' ) )
		);
	}
}
