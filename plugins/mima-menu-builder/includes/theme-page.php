<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals
// phpcs:disable WordPress.Security.ValidatedSanitizedInput
// phpcs:disable WordPress.Security.NonceVerification.Recommended

/* ============================================================
   Helpers
============================================================ */
function ezm_admin_theme_meta() {
    return [
        'theme1' => [
            'name'        => 'Classic Cards',
            'description' => 'Image-focused card layout with large food photos.',
        ],
        'theme2' => [
            'name'        => 'Compact List',
            'description' => 'Fast mobile-friendly list layout with smaller images.',
        ],
        'theme3' => [
            'name'        => 'Elegant Menu',
            'description' => 'Clean fine-dining style focused on names and prices.',
        ],
    ];
}

function ezm_admin_get_themes() {
    $themes_root = plugin_dir_path( dirname( __FILE__ ) ) . 'public/themes';
    $meta        = ezm_admin_theme_meta();
    $found       = [];

    if ( is_dir( $themes_root ) ) {
        $dirs = glob( $themes_root . '/*', GLOB_ONLYDIR );
        foreach ( $dirs as $dir ) {
            $slug = sanitize_key( basename( $dir ) );

            if ( function_exists( 'ezm_theme_paths' ) ) {
                list( $base, $url ) = ezm_theme_paths( $slug );
            } else {
                $base = plugin_dir_path( dirname( __FILE__ ) ) . 'public/themes/' . $slug . '/';
                $url  = plugin_dir_url( dirname( __FILE__ ) . '/..' ) . 'public/themes/' . $slug . '/';
            }

            $shot = file_exists( $base . 'screenshot.png' ) ? $url . 'screenshot.png'
                : ( file_exists( $base . 'screenshot.jpg' ) ? $url . 'screenshot.jpg' : '' );

            $found[] = [
                'slug'        => $slug,
                'name'        => $meta[ $slug ]['name'] ?? ucfirst( $slug ),
                'description' => $meta[ $slug ]['description'] ?? 'Ready-to-use menu layout.',
                'shot'        => $shot,
            ];
        }
    }

    usort( $found, function ( $a, $b ) {
        return strnatcasecmp( $a['slug'], $b['slug'] );
    } );

    return $found;
}

function ezm_admin_theme_exists( $slug ) {
    $dir = plugin_dir_path( dirname( __FILE__ ) ) . 'public/themes/' . sanitize_key( $slug );
    return ( $slug && is_dir( $dir ) );
}

function ezm_admin_theme_preview_url( $slug ) {
    return add_query_arg(
        [
            'action' => 'mimamenu_embed',
            'theme'  => sanitize_key( $slug ),
            'admin'  => 1,
            'v'      => function_exists( 'ezm_assets_version' ) ? ezm_assets_version( sanitize_key( $slug ) ) : time(),
        ],
        admin_url( 'admin-ajax.php' )
    );
}

/* ============================================================
   Save active theme is handled by admin-post.php before output starts.
============================================================ */
$themes        = ezm_admin_get_themes();
$current       = function_exists( 'ezm_get_active_theme' ) ? ezm_get_active_theme() : get_option( 'mimamenu_active_theme', 'theme1' );
$preview_theme = isset( $_GET['preview_theme'] ) ? sanitize_key( wp_unslash( $_GET['preview_theme'] ) ) : '';

if ( $preview_theme && ! ezm_admin_theme_exists( $preview_theme ) ) {
    $preview_theme = '';
}

$theme_by_slug = [];
foreach ( $themes as $theme_item ) {
    $theme_by_slug[ $theme_item['slug'] ] = $theme_item;
}

/* ============================================================
   Live Preview page
============================================================ */
if ( $preview_theme ) :
    $preview_data = $theme_by_slug[ $preview_theme ] ?? [
        'slug'        => $preview_theme,
        'name'        => ucfirst( $preview_theme ),
        'description' => '',
    ];
    $is_active   = ( $current === $preview_theme );
    $back_url    = add_query_arg( [ 'page' => 'mimamenu_themes' ], admin_url( 'admin.php' ) );
    $current_url = add_query_arg(
        [
            'page'          => 'mimamenu_themes',
            'preview_theme' => $preview_theme,
        ],
        admin_url( 'admin.php' )
    );
    ?>

<style>
  .ezm-preview-page{margin:0 20px 0 2px;}
  .ezm-preview-toolbar{position:sticky;top:32px;z-index:20;display:flex;align-items:center;justify-content:space-between;gap:16px;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:14px 16px;margin:18px 0 16px;box-shadow:0 12px 30px rgba(15,23,42,.08);}
  .ezm-preview-left{display:flex;align-items:center;gap:12px;min-width:0;}
  .ezm-preview-title{min-width:0;}
  .ezm-preview-title h1{font-size:20px;line-height:1.2;margin:0;color:#0f172a;}
  .ezm-preview-title p{margin:3px 0 0;color:#64748b;font-size:13px;}
  .ezm-preview-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;justify-content:flex-end;}
  .ezm-device-switch{display:inline-flex;align-items:center;gap:4px;background:#f1f5f9;border:1px solid #e2e8f0;border-radius:999px;padding:4px;}
  .ezm-device-btn{border:0;background:transparent;color:#475569;border-radius:999px;padding:7px 12px;font-weight:700;font-size:12px;cursor:pointer;}
  .ezm-device-btn.is-active{background:#fff;color:#0f172a;box-shadow:0 1px 4px rgba(15,23,42,.12);}
  .ezm-active-pill{display:inline-flex;align-items:center;justify-content:center;min-height:30px;padding:0 12px;border-radius:999px;background:#ecfdf5;color:#15803d;font-size:12px;font-weight:800;}
  .ezm-preview-stage{background:#eaf0f6;border:1px solid #dbe4ee;border-radius:18px;padding:24px;min-height:calc(100vh - 190px);overflow:auto;text-align:center;}
  .ezm-preview-frame-shell{display:inline-block;width:100%;max-width:1180px;background:#fff;border:1px solid #d8e0ea;border-radius:22px;box-shadow:0 20px 50px rgba(15,23,42,.14);overflow:hidden;transition:max-width .22s ease;vertical-align:top;}
  .ezm-preview-frame-shell.is-tablet{max-width:768px;}
  .ezm-preview-frame-shell.is-mobile{max-width:390px;}
  .ezm-preview-browserbar{height:36px;background:#f8fafc;border-bottom:1px solid #e2e8f0;display:flex;align-items:center;gap:6px;padding:0 12px;box-sizing:border-box;}
  .ezm-preview-dot{width:9px;height:9px;border-radius:50%;background:#cbd5e1;display:inline-block;}
  .ezm-preview-size{margin-left:auto;color:#64748b;font-size:12px;font-weight:700;}
  .ezm-preview-frame{display:block;width:100%;height:760px;border:0;background:#fff;}
  @media (max-width:782px){.ezm-preview-toolbar{top:46px;align-items:flex-start;flex-direction:column}.ezm-preview-actions{width:100%;justify-content:flex-start}.ezm-preview-stage{padding:14px}.ezm-preview-frame{height:680px}}
</style>

<div class="wrap ezm-preview-page">
  <div class="ezm-preview-toolbar">
    <div class="ezm-preview-left">
      <a href="<?php echo esc_url( $back_url ); ?>" class="button">← <?php echo esc_html__( 'Back to Themes', 'mima-menu-builder' ); ?></a>
      <div class="ezm-preview-title">
        <h1><?php
          printf(
            esc_html(
              /* translators: %s: theme name. */
              __( 'Previewing: %s', 'mima-menu-builder' )
            ),
            esc_html( $preview_data['name'] )
          );
        ?></h1>
        <p><?php echo esc_html( $preview_data['description'] ); ?></p>
      </div>
    </div>

    <div class="ezm-preview-actions">
      <div class="ezm-device-switch" role="group" aria-label="<?php echo esc_attr__( 'Preview device size', 'mima-menu-builder' ); ?>">
        <button type="button" class="ezm-device-btn is-active" data-device="desktop">Desktop</button>
        <button type="button" class="ezm-device-btn" data-device="tablet">Tablet</button>
        <button type="button" class="ezm-device-btn" data-device="mobile">Mobile</button>
      </div>

      <?php if ( $is_active ) : ?>
        <span class="ezm-active-pill"><?php echo esc_html__( 'Active Theme', 'mima-menu-builder' ); ?></span>
      <?php else : ?>
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin:0;">
          <?php wp_nonce_field( 'ezm_save_theme', 'ezm_theme_nonce' ); ?>
          <input type="hidden" name="action" value="ezm_save_theme_fallback">
          <input type="hidden" name="theme" value="<?php echo esc_attr( $preview_theme ); ?>">
          <input type="hidden" name="ezm_redirect_to" value="<?php echo esc_url( $current_url ); ?>">
          <button type="submit" class="button button-primary"><?php echo esc_html__( 'Set as Active Theme', 'mima-menu-builder' ); ?></button>
        </form>
      <?php endif; ?>
    </div>
  </div>

  <div class="ezm-preview-stage">
    <div id="ezm-preview-shell" class="ezm-preview-frame-shell">
      <div class="ezm-preview-browserbar">
        <span class="ezm-preview-dot"></span><span class="ezm-preview-dot"></span><span class="ezm-preview-dot"></span>
        <span id="ezm-preview-size" class="ezm-preview-size">Desktop · 1180px</span>
      </div>
      <iframe id="ezm-preview-frame" class="ezm-preview-frame" src="<?php echo esc_url( ezm_admin_theme_preview_url( $preview_theme ) ); ?>" loading="eager"></iframe>
    </div>
  </div>
</div>

<script>
(function(){
  'use strict';
  var shell = document.getElementById('ezm-preview-shell');
  var label = document.getElementById('ezm-preview-size');
  var frame = document.getElementById('ezm-preview-frame');
  var sizes = {
    desktop: 'Desktop · 1180px',
    tablet:  'Tablet · 768px',
    mobile:  'Mobile · 390px'
  };

  document.addEventListener('click', function(e){
    var btn = e.target.closest('.ezm-device-btn');
    if (!btn) return;

    document.querySelectorAll('.ezm-device-btn').forEach(function(b){ b.classList.remove('is-active'); });
    btn.classList.add('is-active');

    shell.classList.remove('is-tablet', 'is-mobile');
    var device = btn.getAttribute('data-device') || 'desktop';
    if (device === 'tablet') shell.classList.add('is-tablet');
    if (device === 'mobile') shell.classList.add('is-mobile');
    label.textContent = sizes[device] || sizes.desktop;

    try { frame.contentWindow.postMessage({ type:'ezmReqHeight' }, '*'); } catch(_) {}
  });
})();
</script>

<?php return; endif; ?>

<style>
  .ezm-themes-page{max-width:1280px;}
  .ezm-themes-hero{display:flex;align-items:center;justify-content:space-between;gap:22px;margin:0 0 22px;padding:26px 28px;border:1px solid #e6edf5;border-radius:24px;background:linear-gradient(135deg,#ffffff 0%,#f8fbff 48%,#eef7ff 100%);box-shadow:0 18px 45px rgba(15,23,42,.07);overflow:hidden;position:relative;}
  .ezm-themes-hero:before{content:"";position:absolute;inset:auto -80px -120px auto;width:260px;height:260px;border-radius:50%;background:rgba(14,165,233,.10);pointer-events:none;}
  .ezm-themes-eyebrow{display:inline-flex;align-items:center;gap:8px;margin-bottom:10px;padding:6px 10px;border-radius:999px;background:#eff6ff;color:#1d4ed8;font-size:12px;font-weight:800;letter-spacing:.02em;}
  .ezm-themes-eyebrow:before{content:"";width:7px;height:7px;border-radius:999px;background:#2563eb;box-shadow:0 0 0 4px rgba(37,99,235,.12);}
  .ezm-themes-top h1{margin:0 0 7px;font-size:30px;line-height:1.15;color:#0f172a;font-weight:900;letter-spacing:-.03em;}
  .ezm-themes-top p{margin:0;max-width:720px;color:#64748b;font-size:14px;line-height:1.7;}
  .ezm-theme-count{position:relative;display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid #dbeafe;border-radius:16px;background:rgba(255,255,255,.72);box-shadow:0 10px 25px rgba(15,23,42,.05);white-space:nowrap;color:#334155;font-weight:800;}
  .ezm-theme-count strong{font-size:22px;color:#0f172a;line-height:1;}
  .ezm-themes-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(315px,1fr));gap:22px;margin-top:18px;align-items:stretch;}
  .ezm-theme-card{position:relative;display:flex;flex-direction:column;background:#fff;border:1px solid #e5edf5;border-radius:24px;overflow:hidden;box-shadow:0 16px 42px rgba(15,23,42,.075);transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease;min-height:455px;}
  .ezm-theme-card:hover{transform:translateY(-4px);border-color:#cbd5e1;box-shadow:0 24px 60px rgba(15,23,42,.13);}
  .ezm-theme-card.is-active{border-color:#bae6fd;box-shadow:0 24px 65px rgba(14,165,233,.18);}
  .ezm-theme-card.is-active:before{content:"";position:absolute;left:0;right:0;top:0;height:5px;background:linear-gradient(90deg,#0284c7,#38bdf8,#7dd3fc);z-index:4;}
  .ezm-theme-preview{position:relative;height:245px;margin:16px 16px 0;padding:38px 12px 12px;box-sizing:border-box;overflow:hidden;border:1px solid #e2e8f0;border-radius:20px;background:linear-gradient(135deg,#f8fafc,#eef2f7);}
  .ezm-theme-preview:before{content:"";position:absolute;left:0;right:0;top:0;height:32px;background:rgba(255,255,255,.82);border-bottom:1px solid #e2e8f0;z-index:2;}
  .ezm-theme-preview:after{content:"";position:absolute;top:12px;left:14px;width:8px;height:8px;border-radius:50%;background:#f87171;box-shadow:14px 0 0 #fbbf24,28px 0 0 #34d399;z-index:3;}
  .ezm-mini-wrap{position:relative;width:100%;height:100%;overflow:hidden;border-radius:14px;background:#fff;box-shadow:0 12px 30px rgba(15,23,42,.10);}
  .ezm-mini{border:0;display:block;pointer-events:none;width:1180px;height:720px;transform:scale(.25);transform-origin:0 0;background:#fff;}
  .ezm-theme-preview img{width:100%;height:100%;object-fit:cover;object-position:left top;display:block;border-radius:14px;background:#fff;box-shadow:0 12px 30px rgba(15,23,42,.10);}
  .ezm-theme-body{display:flex;flex:1;flex-direction:column;padding:18px 18px 20px;}
  .ezm-theme-title-row{display:flex;align-items:flex-start;justify-content:space-between;gap:12px;margin-bottom:8px;}
  .ezm-theme-title{font-size:18px;font-weight:900;color:#0f172a;letter-spacing:-.02em;}
  .ezm-theme-badge{display:inline-flex;align-items:center;justify-content:center;min-height:26px;padding:0 11px;border-radius:999px;font-size:11px;font-weight:900;background:#f1f5f9;color:#64748b;white-space:nowrap;}
  .ezm-theme-badge.is-active{background:#dcfce7;color:#15803d;}
  .ezm-theme-description{margin:0;color:#64748b;font-size:13px;line-height:1.6;min-height:42px;}
  .ezm-theme-number{display:inline-flex;align-self:flex-start;margin-top:13px;padding:6px 10px;border-radius:999px;background:#f8fafc;color:#475569;font-size:12px;font-weight:900;border:1px solid #e2e8f0;}
  .ezm-theme-actions{display:flex;align-items:center;gap:10px;margin-top:auto;padding-top:18px;flex-wrap:wrap;}
  .ezm-theme-actions form{margin:0;}
  .ezm-btn{display:inline-flex!important;align-items:center;justify-content:center;gap:7px;min-height:38px;padding:0 15px!important;border-radius:12px!important;font-weight:850!important;text-decoration:none!important;line-height:1!important;box-shadow:none!important;transition:transform .15s ease,box-shadow .15s ease,background .15s ease,border-color .15s ease!important;}
  .ezm-btn:hover{transform:translateY(-1px);}
  .ezm-btn-preview{border:1px solid #cbd5e1!important;background:#fff!important;color:#0f172a!important;}
  .ezm-btn-preview:hover{border-color:#94a3b8!important;background:#f8fafc!important;color:#0f172a!important;}
  .ezm-btn-primary{border:1px solid #0f172a!important;background:#0f172a!important;color:#fff!important;box-shadow:0 10px 22px rgba(15,23,42,.18)!important;}
  .ezm-btn-primary:hover{background:#1e293b!important;color:#fff!important;}
  .ezm-btn-active{border:1px solid #bbf7d0!important;background:#f0fdf4!important;color:#15803d!important;cursor:default!important;}
  .ezm-btn-active:hover{transform:none;}
  .ezm-shortcode-card{margin-top:26px;max-width:850px;padding:22px;border:1px solid #e2e8f0;border-radius:20px;background:#fff;box-shadow:0 12px 34px rgba(15,23,42,.06);}
  .ezm-code-box{background:#f8fafc;border:1px solid #e2e8f0;padding:12px 15px;border-radius:12px;font-size:13px;line-height:1.5;margin:0 0 16px;white-space:pre-wrap;color:#0f172a;}
  @media (max-width:782px){.ezm-themes-hero{display:block;padding:22px}.ezm-theme-count{margin-top:16px;display:inline-flex}.ezm-themes-grid{grid-template-columns:1fr}.ezm-theme-preview{height:220px}.ezm-themes-top h1{font-size:25px}}
</style>

<div class="wrap mimamenu-box ezm-themes-page">
  <div class="ezm-themes-hero">
    <div class="ezm-themes-top">
      <span class="ezm-themes-eyebrow"><?php echo esc_html__( 'Theme Gallery', 'mima-menu-builder' ); ?></span>
      <h1 class="mimamenu-page-title"><?php echo esc_html__( 'Themes', 'mima-menu-builder' ); ?></h1>
      <p class="mimamenu-page-description"><?php echo esc_html__( 'Choose a layout that matches your brand and preview how your menu will look before activating it.', 'mima-menu-builder' ); ?></p>
    </div>
    <div class="ezm-theme-count">
      <strong><?php echo esc_html( count( $themes ) ); ?></strong>
      <span><?php echo esc_html__( 'layouts available', 'mima-menu-builder' ); ?></span>
    </div>
  </div>

  <?php if ( isset( $_GET['msg'] ) && 'saved' === sanitize_key( wp_unslash( $_GET['msg'] ) ) ) : ?>
    <div class="notice notice-success is-dismissible"><p><?php echo esc_html__( 'Theme activated successfully.', 'mima-menu-builder' ); ?></p></div>
  <?php elseif ( isset( $_GET['msg'] ) && 'error' === sanitize_key( wp_unslash( $_GET['msg'] ) ) ) : ?>
    <div class="notice notice-error is-dismissible"><p><?php echo esc_html__( 'Theme could not be activated.', 'mima-menu-builder' ); ?></p></div>
  <?php endif; ?>

  <div class="ezm-themes-grid">
    <?php if ( ! $themes ) : ?>
      <div class="notice notice-warning"><p style="margin:0;"><?php echo esc_html__( 'No themes found in public/themes.', 'mima-menu-builder' ); ?></p></div>
    <?php else : foreach ( $themes as $theme_item ) :
        $is_active   = ( $current === $theme_item['slug'] );
        $preview_url = add_query_arg(
            [
                'page'          => 'mimamenu_themes',
                'preview_theme' => $theme_item['slug'],
            ],
            admin_url( 'admin.php' )
        );
        ?>
        <div class="ezm-theme-card <?php echo $is_active ? 'is-active' : ''; ?>">
          <div class="ezm-theme-preview">
            <?php if ( ! empty( $theme_item['shot'] ) ) : ?>
              <img src="<?php echo esc_url( $theme_item['shot'] ); ?>" alt="">
            <?php else : ?>
              <div class="ezm-mini-wrap">
                <iframe class="ezm-mini" src="<?php echo esc_url( ezm_admin_theme_preview_url( $theme_item['slug'] ) ); ?>" loading="lazy" tabindex="-1" aria-hidden="true"></iframe>
              </div>
            <?php endif; ?>
          </div>

          <div class="ezm-theme-body">
            <div class="ezm-theme-title-row">
              <div class="ezm-theme-title"><?php echo esc_html( $theme_item['name'] ); ?></div>
              <span class="ezm-theme-badge <?php echo $is_active ? 'is-active' : ''; ?>">
                <?php echo $is_active ? esc_html__( 'Active', 'mima-menu-builder' ) : esc_html__( 'Available', 'mima-menu-builder' ); ?>
              </span>
            </div>

            <p class="ezm-theme-description"><?php echo esc_html( $theme_item['description'] ); ?></p>
            <?php
            $theme_number = preg_replace( '/[^0-9]/', '', $theme_item['slug'] );
            $theme_label  = $theme_number ? sprintf(
              /* translators: %s: theme number. */
              __( 'Theme %s', 'mima-menu-builder' ),
              $theme_number
            ) : __( 'Theme', 'mima-menu-builder' );
            ?>
            <div class="ezm-theme-number"><?php echo esc_html( $theme_label ); ?></div>

            <div class="ezm-theme-actions">
              <a class="ezm-btn ezm-btn-preview" href="<?php echo esc_url( $preview_url ); ?>"><?php echo esc_html__( 'Live Preview', 'mima-menu-builder' ); ?></a>

              <?php if ( $is_active ) : ?>
                <span class="ezm-btn ezm-btn-active">✓ <?php echo esc_html__( 'Active Theme', 'mima-menu-builder' ); ?></span>
              <?php else : ?>
                <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
                  <?php wp_nonce_field( 'ezm_save_theme', 'ezm_theme_nonce' ); ?>
                  <input type="hidden" name="action" value="ezm_save_theme_fallback">
                  <input type="hidden" name="theme" value="<?php echo esc_attr( $theme_item['slug'] ); ?>">
                  <input type="hidden" name="ezm_redirect_to" value="<?php echo esc_url( add_query_arg( [ 'page' => 'mimamenu_themes' ], admin_url( 'admin.php' ) ) ); ?>">
                  <button type="submit" class="ezm-btn ezm-btn-primary"><?php echo esc_html__( 'Set Theme', 'mima-menu-builder' ); ?></button>
                </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="ezm-shortcode-card">
    <h2 style="margin-top:0;margin-bottom:10px;"><?php echo esc_html__( 'How to display this menu on your site', 'mima-menu-builder' ); ?></h2>

    <p style="margin:0 0 8px;"><?php echo esc_html__( 'Add this shortcode to any page or post:', 'mima-menu-builder' ); ?></p>
    <pre class="ezm-code-box">[mimamenu]</pre>

    <p style="margin:0 0 8px;"><?php echo esc_html__( 'Theme shortcode examples:', 'mima-menu-builder' ); ?></p>
    <pre class="ezm-code-box"><?php foreach ( $themes as $theme_shortcode ) : ?><?php echo esc_html( $theme_shortcode['name'] ); ?> → [mimamenu theme=&quot;<?php echo esc_html( $theme_shortcode['slug'] ); ?>&quot;]
<?php endforeach; ?></pre>

    <p style="margin-top:16px;"><?php echo esc_html__( 'Just paste it into the content of a normal WordPress page, for example create a page called Menu.', 'mima-menu-builder' ); ?></p>
  </div>
</div>

<script>
(function(){
  'use strict';
  var BASE_W = 1180, BASE_H = 720;
  function fitOne(ifr){
    var wrap = ifr && ifr.closest('.ezm-mini-wrap');
    if (!wrap) return;
    var s = Math.max(wrap.clientWidth / BASE_W, wrap.clientHeight / BASE_H);
    if (!s || !isFinite(s)) s = 0.1;
    ifr.style.transform = 'scale(' + s + ')';
  }
  function fitAll(){ document.querySelectorAll('.ezm-mini').forEach(fitOne); }
  if ('ResizeObserver' in window) {
    document.querySelectorAll('.ezm-mini-wrap').forEach(function(wrap){
      var ro = new ResizeObserver(fitAll);
      ro.observe(wrap);
    });
  }
  window.addEventListener('resize', fitAll);
  document.addEventListener('DOMContentLoaded', fitAll);
  fitAll();
})();
</script>
