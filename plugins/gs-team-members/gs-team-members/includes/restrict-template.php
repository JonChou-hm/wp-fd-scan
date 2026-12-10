<?php
/**
 * Notice for admins and editors when a team uses a Pro design without Pro, for example after a
 * trial or licence ends. Visitors never see it, and the builder preview shows its own prompt.
 *
 * Expects $initial_theme, $free_themes and $is_preview from Shortcode::shortcode().
 */

namespace GSTEAM;

if ( ! defined( 'ABSPATH' ) ) exit;

if ( empty( $initial_theme ) || in_array( $initial_theme, (array) $free_themes ) ) return;

if ( ! empty( $is_preview ) || ! current_user_can( 'publish_pages' ) ) return;

$gsteam_fallback = wp_list_filter( Builder::_themes(), [ 'value' => 'gs-grid-style-five' ] );
$gsteam_fallback = $gsteam_fallback ? reset( $gsteam_fallback )['label'] : 'Grid 5';

?>

<div class="gs-team-restrict-bar" role="note">
	<p>
		<strong><?php esc_html_e( 'This team uses a Pro design.', 'gsteam' ); ?></strong>
		<?php
		/* translators: %s: name of the free design visitors see instead, e.g. Grid 5. */
		printf( esc_html__( 'Visitors see %s until GS Team Members Pro is active. Only admins and editors see this note.', 'gsteam' ), '<strong>' . esc_html( $gsteam_fallback ) . '</strong>' );
		?>
	</p>
	<a class="gs-team-restrict-bar__btn" href="<?php echo esc_url( pricing_url( 'restricted-template' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'See Pro plans', 'gsteam' ); ?></a>
	<button type="button" class="gs-team-restrict-bar__close" aria-label="<?php esc_attr_e( 'Dismiss', 'gsteam' ); ?>" onclick="this.parentNode.style.display='none'">&times;</button>
</div>

<?php if ( ! did_action( 'gs_team_restrict_bar_styles' ) ) : do_action( 'gs_team_restrict_bar_styles' ); ?>
<style>
	.gs-team-restrict-bar{display:flex;flex-wrap:wrap;align-items:center;gap:10px 16px;margin:0 0 20px;padding:12px 44px 12px 16px;position:relative;background:#f0f2fe;border-left:4px solid #5e6be5;border-radius:4px;font-size:14px;line-height:1.5;color:#1d2327;text-align:left}
	.gs-team-restrict-bar p{flex:1 1 280px;margin:0;font-size:inherit;line-height:inherit;color:inherit}
	.gs-team-restrict-bar__btn{flex:0 0 auto;padding:8px 14px;background:#5e6be5;border-radius:4px;color:#fff!important;font-size:13px;font-weight:600;text-decoration:none!important;box-shadow:none}
	.gs-team-restrict-bar__btn:hover,.gs-team-restrict-bar__btn:focus{background:#4a57d3}
	.gs-team-restrict-bar__close{position:absolute;top:8px;right:8px;width:28px;height:28px;padding:0;margin:0;border:0;border-radius:50%;background:transparent;color:#5b6678;font-size:20px;line-height:28px;cursor:pointer}
	.gs-team-restrict-bar__close:hover,.gs-team-restrict-bar__close:focus{background:#e3e6fb;color:#1d2327}
</style>
<?php endif;
