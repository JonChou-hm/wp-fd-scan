<?php
/**
 * Subaba "Suporte Pro": vitrine do suporte direto (sem o Pro) ou o painel que o Pro entrega.
 *
 * As strings vêm do plugin hospedeiro, já traduzidas no text domain dele (argumento "strings");
 * o componente só tem os textos-fonte em inglês como reserva, sem chamadas de tradução próprias.
 *
 * @package Dotes_Support
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renderização da subaba.
 */
final class Dotes_Support {

	const VERSION = '1.1.0';

	/**
	 * Handles que já receberam o CSS/JS do componente.
	 *
	 * @var array<string,bool>
	 */
	private static $enqueued = array();

	/**
	 * Textos-fonte (inglês). O hospedeiro passa as versões traduzidas em $args['strings'].
	 * "intro" e "cta" recebem o nome do Pro em %s.
	 *
	 * @return array<string,string>
	 */
	public static function default_strings() {
		return array(
			'badge'          => 'Pro only',
			'title'          => 'Talk directly to the team that builds the plugin',
			'intro'          => 'Subscribers of %s send their question or issue from right here, with the site information attached, and get the answer from the Dotes team by email.',
			'type_label'     => 'Type',
			'type_value'     => 'Bug',
			'subject_label'  => 'Subject',
			'subject_value'  => 'The block does not show on mobile',
			'message_label'  => 'Message',
			'message_value'  => 'Since the last theme update, the block is blank on some pages…',
			'attach'         => 'Attach the system information',
			'send'           => 'Send to the team',
			'lock'           => 'Available in Pro',
			'perk_answer'    => 'Answer from the team within 2 business days',
			'perk_answer_d'  => 'The people who build the plugin answer, not a bot.',
			'perk_queue'     => 'Priority in the queue',
			'perk_queue_d'   => 'Subscriber tickets are answered first.',
			'perk_info'      => 'Site information in one click',
			'perk_info_d'    => 'Versions, theme and plugins go along, if you want: no back-and-forth emails.',
			'perk_setup'     => 'Help with setup',
			'perk_setup_d'   => 'From the first setup to the specific cases of your site.',
			'perk_updates'   => 'Automatic updates',
			'perk_updates_d' => 'Fixes and new features arrive through the WordPress dashboard.',
			'cta'            => 'Discover %s',
			'quick_title'    => 'Quick answer',
			'quick_text'     => 'The most common questions are already answered in the FAQ.',
			'quick_button'   => 'See the FAQ',
			'forum_title'    => 'Community forum',
			'forum_text'     => 'Free and public, on WordPress.org. Include the information from the System tab in your message.',
			'forum_button'   => 'Open the forum',
		);
	}

	/**
	 * Anexa o CSS e o JS do componente aos assets do hospedeiro (chamar em admin_enqueue_scripts,
	 * ou antes de os handles serem impressos).
	 *
	 * @param string $style_handle  Handle de CSS já enfileirado pelo hospedeiro.
	 * @param string $script_handle Handle de JS já enfileirado pelo hospedeiro.
	 * @return void
	 */
	public static function enqueue( $style_handle, $script_handle ) {
		$style_handle  = (string) $style_handle;
		$script_handle = (string) $script_handle;
		if ( '' !== $style_handle && empty( self::$enqueued[ 'css:' . $style_handle ] ) ) {
			self::$enqueued[ 'css:' . $style_handle ] = true;
			wp_add_inline_style( $style_handle, self::css() );
		}
		if ( '' !== $script_handle && empty( self::$enqueued[ 'js:' . $script_handle ] ) ) {
			self::$enqueued[ 'js:' . $script_handle ] = true;
			wp_add_inline_script( $script_handle, self::js() );
		}
	}

	/**
	 * Imprime a subaba.
	 *
	 * @param array $args slug, pro_slug, pro_name, pro_url, forum_url, text_domain, strings.
	 * @return void
	 */
	public static function render( array $args ) {
		$slug    = sanitize_key( (string) ( $args['slug'] ?? '' ) );
		$strings = isset( $args['strings'] ) && is_array( $args['strings'] ) ? $args['strings'] : array();
		$args    = array(
			'slug'        => $slug,
			'pro_slug'    => sanitize_key( (string) ( $args['pro_slug'] ?? $slug . '-pro' ) ),
			'pro_name'    => (string) ( $args['pro_name'] ?? '' ),
			'pro_url'     => (string) ( $args['pro_url'] ?? 'https://dotes.com.br/plugins/' . $slug . '/#planos' ),
			'forum_url'   => (string) ( $args['forum_url'] ?? 'https://wordpress.org/support/plugin/' . $slug . '/' ),
			'text_domain' => sanitize_key( (string) ( $args['text_domain'] ?? $slug ) ),
			'strings'     => array_merge( self::default_strings(), array_map( 'strval', $strings ) ),
		);

		/**
		 * Painel do suporte Pro. O SDK de licença do Pro devolve o formulário (licença ativa) ou o
		 * aviso para ativar a licença; vazio = o Pro não está instalado e aparece a vitrine.
		 *
		 * @param string $html Painel.
		 * @param array  $args slug, pro_slug, pro_name, pro_url, forum_url, text_domain, strings.
		 */
		$panel = (string) apply_filters( 'dotes_support_pro_panel', '', $args );
		echo '<div class="suporte-section dotes-support">';
		if ( '' !== $panel ) {
			echo $panel; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- montado e escapado pelo SDK.
		} else {
			self::showcase( $args );
		}
		self::footer( $args );
		echo '</div>';
	}

	/**
	 * Vitrine: o que o assinante tem, com o formulário de amostra desfocado.
	 *
	 * @param array $args Argumentos.
	 * @return void
	 */
	private static function showcase( array $args ) {
		$s    = $args['strings'];
		$name = '' !== $args['pro_name'] ? $args['pro_name'] : 'Pro';
		?>
		<div class="dotes-support__head">
			<span class="dotes-support__badge"><?php echo esc_html( $s['badge'] ); ?></span>
			<h3><?php echo esc_html( $s['title'] ); ?></h3>
			<p><?php echo esc_html( sprintf( $s['intro'], $name ) ); ?></p>
		</div>
		<div class="dotes-support__grid">
			<div class="dotes-support__sample" aria-hidden="true">
				<div class="dotes-support__fake">
					<span class="dotes-support__fake-label"><?php echo esc_html( $s['type_label'] ); ?></span>
					<span class="dotes-support__fake-field"><?php echo esc_html( $s['type_value'] ); ?></span>
					<span class="dotes-support__fake-label"><?php echo esc_html( $s['subject_label'] ); ?></span>
					<span class="dotes-support__fake-field"><?php echo esc_html( $s['subject_value'] ); ?></span>
					<span class="dotes-support__fake-label"><?php echo esc_html( $s['message_label'] ); ?></span>
					<span class="dotes-support__fake-field dotes-support__fake-field--tall"><?php echo esc_html( $s['message_value'] ); ?></span>
					<span class="dotes-support__fake-check">☑ <?php echo esc_html( $s['attach'] ); ?></span>
					<span class="dotes-support__fake-button"><?php echo esc_html( $s['send'] ); ?></span>
				</div>
				<div class="dotes-support__lock"><span>🔒 <?php echo esc_html( $s['lock'] ); ?></span></div>
			</div>
			<div class="dotes-support__perks">
				<ul>
					<?php foreach ( array( 'perk_answer', 'perk_queue', 'perk_info', 'perk_setup', 'perk_updates' ) as $perk ) : ?>
						<li><strong><?php echo esc_html( $s[ $perk ] ); ?></strong><span><?php echo esc_html( $s[ $perk . '_d' ] ); ?></span></li>
					<?php endforeach; ?>
				</ul>
				<a class="button button-primary button-hero dotes-support__cta" href="<?php echo esc_url( $args['pro_url'] ); ?>" target="_blank" rel="noopener"><?php echo esc_html( sprintf( $s['cta'], $name ) ); ?> →</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Rodapé comum: perguntas frequentes e fórum público.
	 *
	 * @param array $args Argumentos.
	 * @return void
	 */
	private static function footer( array $args ) {
		$s = $args['strings'];
		?>
		<div class="dotes-support__more">
			<div>
				<strong><?php echo esc_html( $s['quick_title'] ); ?></strong>
				<p><?php echo esc_html( $s['quick_text'] ); ?></p>
				<a href="#subtab-faq" class="button" data-dotes-support-subtab="faq"><?php echo esc_html( $s['quick_button'] ); ?></a>
			</div>
			<div>
				<strong><?php echo esc_html( $s['forum_title'] ); ?></strong>
				<p><?php echo esc_html( $s['forum_text'] ); ?></p>
				<a href="<?php echo esc_url( $args['forum_url'] ); ?>" class="button" target="_blank" rel="noopener"><?php echo esc_html( $s['forum_button'] ); ?></a>
			</div>
		</div>
		<?php
	}

	/**
	 * Estilo do componente.
	 *
	 * @return string
	 */
	private static function css() {
		return '.dotes-support{max-width:1100px}'
			. '.dotes-support__head h3{margin:8px 0 6px;font-size:1.4em}'
			. '.dotes-support__head p{margin:0 0 18px;max-width:760px;color:#50575e;font-size:14px}'
			. '.dotes-support__badge{display:inline-block;padding:2px 10px;border-radius:999px;background:#ede9fe;color:#5b21b6;font-size:12px;font-weight:700;letter-spacing:.02em}'
			. '.dotes-support__grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:24px;align-items:start}'
			. '.dotes-support__sample{position:relative;border:1px solid #dcdcde;border-radius:10px;background:#fff;overflow:hidden}'
			. '.dotes-support__fake{display:grid;gap:6px;padding:20px;filter:blur(2.5px);opacity:.75;user-select:none}'
			. '.dotes-support__fake-label{font-weight:600;font-size:12px;color:#1d2327;margin-top:6px}'
			. '.dotes-support__fake-field{padding:8px 10px;border:1px solid #c3c4c7;border-radius:6px;color:#50575e}'
			. '.dotes-support__fake-field--tall{min-height:64px}'
			. '.dotes-support__fake-check{margin-top:8px;color:#50575e}'
			. '.dotes-support__fake-button{justify-self:start;margin-top:10px;padding:8px 16px;border-radius:6px;background:#2271b1;color:#fff}'
			. '.dotes-support__lock{position:absolute;inset:0;display:flex;align-items:center;justify-content:center}'
			. '.dotes-support__lock span{padding:10px 18px;border-radius:999px;background:#1d2327;color:#fff;font-weight:600;box-shadow:0 10px 30px -12px rgba(0,0,0,.5)}'
			. '.dotes-support__perks ul{margin:0 0 18px}'
			. '.dotes-support__perks li{margin:0 0 12px;padding-left:26px;position:relative}'
			. '.dotes-support__perks li::before{content:"\2713";position:absolute;left:0;top:0;color:#00a32a;font-weight:700}'
			. '.dotes-support__perks strong{display:block}'
			. '.dotes-support__perks span{color:#50575e}'
			. '.dotes-support__more{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:16px;margin-top:28px;padding-top:20px;border-top:1px solid #dcdcde}'
			. '.dotes-support__more p{margin:4px 0 10px;color:#50575e}'
			. '@media (max-width:960px){.dotes-support__grid{grid-template-columns:1fr}}';
	}

	/**
	 * Atalho "Ver perguntas frequentes" para as outras subabas.
	 *
	 * @return string
	 */
	private static function js() {
		return "document.addEventListener('click',function(e){"
			. "var link=e.target.closest?e.target.closest('[data-dotes-support-subtab]'):null;"
			. 'if(!link){return;}'
			. "var group=link.closest('.dotes-subtabs');"
			. "var nav=group?group.querySelector('.dotes-subtabs-nav a[href=\"'+link.getAttribute('href')+'\"]'):null;"
			. 'if(nav){e.preventDefault();nav.click();}'
			. '});';
	}
}
