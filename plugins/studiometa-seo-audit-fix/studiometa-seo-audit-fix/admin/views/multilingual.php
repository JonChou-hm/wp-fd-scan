<?php
/**
 * Languages.
 *
 * The moat. Surfer, Clearscope and Semrush optimise for English and treat
 * French as English with different words. In Québec that is not merely
 * suboptimal — the Charter of the French Language, as amended by Bill 96,
 * obliges businesses to serve customers in French, and commercial websites
 * are in scope.
 *
 * @var SMSEO_Plugin $plugin
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- included from inside a method, so these are local variables, not globals.

$connected   = SMSEO_License::is_connected();
$locales     = SMSEO_I18n::site_locales();
$i18n_plugin = SMSEO_I18n::detect_plugin();
// Page parity is measured by the service, from its crawl of every language.
$parity      = $plugin->api->get( '/plugin/i18n/parity' );
$summary     = $parity['ok'] ? (array) ( $parity['data']['summary'] ?? array() ) : array();
$pairs       = $parity['ok'] ? (array) ( $parity['data']['pairs'] ?? array() ) : array();
$has_french  = false;

foreach ( $locales as $locale ) {
	if ( 0 === strpos( $locale['locale'], 'fr' ) ) {
		$has_french = true;
		break;
	}
}
?>

<section class="smseo-card">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Languages on this site', 'studiometa-seo-audit-fix' ); ?></h2>
		<?php if ( $i18n_plugin ) : ?>
			<span class="smseo-tag"><?php echo esc_html( $i18n_plugin ); ?></span>
		<?php endif; ?>
	</div>

	<?php if ( count( $locales ) < 2 ) : ?>
		<p class="smseo-muted">
			<?php
			esc_html_e(
				'Only one language was detected. Language checks are skipped and the Languages pillar is left out of your score, rather than counted against you for a problem you do not have.',
				'studiometa-seo-audit-fix'
			);
			?>
		</p>
	<?php else : ?>
		<ul class="smseo-locale-list">
			<?php foreach ( $locales as $locale ) : ?>
				<li>
					<span class="smseo-locale-code"><?php echo esc_html( $locale['locale'] ); ?></span>
					<?php if ( ! empty( $locale['is_primary'] ) ) : ?>
						<span class="smseo-tag"><?php esc_html_e( 'primary', 'studiometa-seo-audit-fix' ); ?></span>
					<?php endif; ?>
					<?php if ( ! SMSEO_I18n::is_supported( $locale['locale'] ) ) : ?>
						<span class="smseo-tag smseo-tag-muted">
							<?php esc_html_e( 'audited with English rules', 'studiometa-seo-audit-fix' ); ?>
						</span>
					<?php endif; ?>
					<span class="smseo-muted smseo-small">
						<?php
						echo esc_html(
							'path' === $locale['strategy'] && $locale['path_prefix']
								? '/' . $locale['path_prefix'] . '/'
								: ( $locale['host'] ? $locale['host'] : '' )
						);
						?>
					</span>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
</section>

<?php
if ( 'translatepress' === $i18n_plugin && count( $locales ) > 1 ) {
	include __DIR__ . '/partials/language-fields.php';
}

if ( ! $connected ) {
	smseo_connect_notice( __( 'The service crawls every language of the site and compares them: which translated pages are missing, too short or still in the original language, and the Québec French report.', 'studiometa-seo-audit-fix' ) );
	return;
}
?>

<?php if ( count( $locales ) > 1 ) : ?>
<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Page parity', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>

	<p class="smseo-muted">
		<?php
		esc_html_e(
			'A translated page that is much shorter than the original counts as partial coverage here, not as done. That gap is the common real-world failure: the page exists, so a checklist passes, but a customer reading in that language cannot use it.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>

	<ul class="smseo-severity-list">
		<?php
		$states = array(
			'present'         => __( 'Complete', 'studiometa-seo-audit-fix' ),
			'thin'            => __( 'Too short', 'studiometa-seo-audit-fix' ),
			'missing'         => __( 'Missing', 'studiometa-seo-audit-fix' ),
			'untranslated'    => __( 'Untranslated', 'studiometa-seo-audit-fix' ),
			'hreflang_broken' => __( 'hreflang problem', 'studiometa-seo-audit-fix' ),
		);
		foreach ( $states as $key => $label ) :
			$n = isset( $summary[ $key ] ) ? (int) $summary[ $key ] : 0;
			?>
			<li class="smseo-severity<?php echo 0 === $n ? ' is-zero' : ''; ?>">
				<span class="smseo-severity-count"><?php echo (int) $n; ?></span>
				<span class="smseo-severity-label"><?php echo esc_html( $label ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>

	<?php
	$meta_untranslated = array_filter(
		$pairs,
		static function ( $p ) {
			return 'untranslated' === $p['state'] && ! empty( $p['detail']['untranslated_meta'] );
		}
	);
	?>
	<?php if ( $meta_untranslated ) : ?>
		<div class="smseo-inline-note smseo-inline-warn">
			<?php
			echo esc_html(
				sprintf(
					/* translators: %d: number of translated pages */
					_n(
						'%d translated page shows the original meta description, so search results in that language show text its readers cannot read.',
						'%d translated pages show the original meta description, so search results in that language show text their readers cannot read.',
						count( $meta_untranslated ),
						'studiometa-seo-audit-fix'
					),
					count( $meta_untranslated )
				)
			);
			?>
			<?php if ( 'translatepress' === SMSEO_I18n::detect_plugin() ) : ?>
				<?php esc_html_e( 'TranslatePress translates the descriptions your SEO plugin writes only with its SEO Pack add-on; with it active, translate them in the translation editor (they are listed under Meta Information).', 'studiometa-seo-audit-fix' ); ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php
	$slug_untranslated = array_filter(
		$pairs,
		static function ( $p ) {
			foreach ( (array) ( $p['detail']['untranslated'] ?? array() ) as $t ) {
				if ( 0 === strpos( (string) $t, 'URL: ' ) ) {
					return true;
				}
			}
			return false;
		}
	);
	?>
	<?php if ( $slug_untranslated && 'translatepress' === SMSEO_I18n::detect_plugin() ) : ?>
		<div class="smseo-inline-note">
			<?php esc_html_e( 'Some translated pages keep the original language in their address. TranslatePress translates page addresses only in its paid version; the canonical and hreflang links already point search engines at the right page, so this is worth fixing but not urgent.', 'studiometa-seo-audit-fix' ); ?>
		</div>
	<?php endif; ?>

	<?php if ( $pairs ) : ?>
		<table class="smseo-table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Page', 'studiometa-seo-audit-fix' ); ?></th>
					<th><?php esc_html_e( 'Language', 'studiometa-seo-audit-fix' ); ?></th>
					<th><?php esc_html_e( 'State', 'studiometa-seo-audit-fix' ); ?></th>
					<th><?php esc_html_e( 'Length', 'studiometa-seo-audit-fix' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( array_slice( $pairs, 0, 100 ) as $pair ) : ?>
					<?php if ( 'present' === $pair['state'] ) { continue; } ?>
					<tr>
						<td>
							<a href="<?php echo esc_url( $pair['source_url'] ); ?>" target="_blank" rel="noopener">
								<?php echo esc_html( $pair['source_title'] ? $pair['source_title'] : $pair['source_url'] ); ?>
							</a>
						</td>
						<td><code><?php echo esc_html( $pair['target_locale'] ); ?></code></td>
						<td>
							<span class="smseo-badge smseo-badge-<?php echo esc_attr( 'missing' === $pair['state'] ? 'error' : 'warn' ); ?>">
								<?php echo esc_html( isset( $states[ $pair['state'] ] ) ? $states[ $pair['state'] ] : $pair['state'] ); ?>
							</span>
							<?php
							$trp_lang = 'translatepress' === SMSEO_I18n::detect_plugin() ? SMSEO_I18n::trp_code( $pair['target_locale'] ) : '';
							$src_post = $trp_lang ? SMSEO_Rest::post_id_for_url( $pair['source_url'] ) : 0;
							?>
							<?php if ( 'untranslated' === $pair['state'] && ! empty( $pair['detail']['untranslated'] ) ) : ?>
								<?php if ( ! empty( $pair['target_url'] ) ) : ?>
									<a class="smseo-page-path" href="<?php echo esc_url( $pair['target_url'] ); ?>" target="_blank" rel="noopener" dir="ltr"><?php echo esc_html( urldecode( (string) wp_parse_url( $pair['target_url'], PHP_URL_PATH ) ) ); ?></a>
								<?php endif; ?>
								<span class="smseo-small smseo-muted">
									<?php
									printf(
										/* translators: %s: headings still in the original language */
										esc_html__( 'Still in the original language: %s', 'studiometa-seo-audit-fix' ),
										esc_html( implode( ' · ', array_map( 'strval', (array) $pair['detail']['untranslated'] ) ) )
									);
									?>
								</span>
								<?php if ( $src_post ) : ?>
									<?php smseo_override_form( $src_post, $trp_lang ); ?>
								<?php endif; ?>
							<?php endif; ?>
						</td>
						<td>
							<?php
							echo esc_html(
								null !== $pair['length_ratio']
									? round( (float) $pair['length_ratio'] * 100 ) . '%'
									: '—'
							);
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>
<?php endif; ?>

<?php if ( $has_french ) : ?>
<section class="smseo-card smseo-mt">
	<div class="smseo-card-head">
		<h2><?php esc_html_e( 'Québec French compliance report', 'studiometa-seo-audit-fix' ); ?></h2>
	</div>

	<p class="smseo-muted">
		<?php
		esc_html_e(
			'A PDF assessment of your French coverage, page parity and language quality — the document to put in front of a client or keep on file.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>

	<p class="smseo-muted smseo-small">
		<?php
		/*
		 * Stated on the screen, not only in the PDF. Whether a business is
		 * subject to a given obligation is a legal question with facts we do
		 * not have, and a tool that implies otherwise is selling something it
		 * cannot deliver.
		 */
		esc_html_e(
			'This is a technical assessment of a website. It is not legal advice and does not determine whether a business is subject to any particular obligation under the Charter of the French Language.',
			'studiometa-seo-audit-fix'
		);
		?>
	</p>

	<p>
		<button type="button"
			class="smseo-btn smseo-btn-primary"
			id="smseo-build-bill96">
			<?php esc_html_e( 'Build the report', 'studiometa-seo-audit-fix' ); ?>
		</button>
	</p>

	<div id="smseo-bill96-reports"></div>
</section>
<?php endif; ?>
