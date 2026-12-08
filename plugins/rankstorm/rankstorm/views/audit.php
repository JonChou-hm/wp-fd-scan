<?php if (!defined('ABSPATH')) exit; $opts = rankstorm_options(); $r = isset($this->scan_result)? $this->scan_result : null; ?>
<div class="wrap">
  <h1>RankStorm — <?php esc_html_e('Auditoría SEO', 'rankstorm'); ?></h1>

  <form method="get" style="margin:10px 0 18px;">
    <?php wp_nonce_field('rankstorm_audit_scan', '_wpnonce', false); ?>
    <input type="hidden" name="page" value="rankstorm-audit"/>
    <label><?php esc_html_e('URL a escanear:', 'rankstorm'); ?>
      <input type="url" name="url" value="<?php echo esc_attr($r ? $r['url'] : home_url('/')); ?>" class="regular-text" style="min-width:420px">
    </label>
    <button type="submit" class="button button-primary"><?php esc_html_e('Escanear', 'rankstorm'); ?></button>
  </form>

  <?php if ($r): ?>
    <h2><?php esc_html_e('Resultados', 'rankstorm'); ?></h2>
    <table class="widefat striped" style="max-width:900px">
      <tbody>
        <tr><td>HTTP</td><td><?php echo intval($r['http']); ?> <?php echo $r['ok'] ? '✅' : '⚠️'; ?></td></tr>
        <tr><td>&lt;title&gt;</td><td><?php echo intval($r['counts']['title']); ?> <?php echo ($r['counts']['title']>1 ? esc_html__('❌ Múltiples títulos', 'rankstorm') : ''); ?></td></tr>
        <tr><td>meta description</td><td><?php echo intval($r['counts']['meta_desc']); ?> <?php echo ($r['counts']['meta_desc']>1 ? esc_html__('❌ Duplicada', 'rankstorm') : ''); ?></td></tr>
        <tr><td>Open Graph</td><td><?php echo intval($r['counts']['og']); ?></td></tr>
        <tr><td>Twitter Cards</td><td><?php echo intval($r['counts']['twitter']); ?></td></tr>
        <tr><td><?php esc_html_e('Canonical', 'rankstorm'); ?></td><td><?php echo intval($r['counts']['canonical']); ?> <?php echo ($r['counts']['canonical']>1 ? esc_html__('❌ Duplicado', 'rankstorm') : ''); ?></td></tr>
        <tr><td>meta robots</td><td><?php echo intval($r['counts']['robots']); ?> <?php echo ($r['counts']['robots']>1 ? esc_html__('❌ Duplicado', 'rankstorm') : ''); ?></td></tr>
        <tr><td>JSON-LD</td><td><?php echo intval($r['counts']['ldjson']); ?></td></tr>
        <tr><td><?php esc_html_e('Posibles fuentes', 'rankstorm'); ?></td><td><?php echo $r['sources'] ? esc_html(implode(', ', $r['sources'])) : '—'; ?></td></tr>
        <?php if (!empty($r['notes'])): ?>
        <tr><td><?php esc_html_e('Notas', 'rankstorm'); ?></td><td><ul><?php foreach($r['notes'] as $n) echo '<li style="color:#b91c1c">'. esc_html($n) .'</li>'; ?></ul></td></tr>
        <?php endif; ?>
      </tbody>
    </table>

    <form method="post" action="" style="margin-top:16px">
      <?php wp_nonce_field('rankstorm_toggle_audit_fix'); ?>
      <?php $can_manage = current_user_can(rankstorm_cap_manage()); ?>
      <?php if (isset($_POST['rankstorm_toggle_audit_fix']) && !$can_manage){ echo '<div class="notice notice-error" style="padding:10px;margin-top:10px">' . esc_html__('No tienes permiso para realizar esta acción.', 'rankstorm') . '</div>'; } ?>
      <?php
        if (isset($_POST['rankstorm_toggle_audit_fix']) && $can_manage && check_admin_referer('rankstorm_toggle_audit_fix')){
          $o = rankstorm_options(); $o['audit_disable_third_social'] = empty($o['audit_disable_third_social'])? 1 : 0; rankstorm_update_options($o);
          echo '<div class="notice notice-success" style="padding:10px;margin-top:10px">';
          echo $o['audit_disable_third_social'] ? esc_html__('Arreglo de conflictos ACTIVADO.', 'rankstorm') : esc_html__('Arreglo de conflictos DESACTIVADO.', 'rankstorm');
          echo '</div>';
        }
      ?>
      <button type="submit" name="rankstorm_toggle_audit_fix" class="button <?php echo empty($opts['audit_disable_third_social'])?'button-secondary':'button-primary'; ?>" <?php echo $can_manage? '' : 'disabled'; ?>>
        <?php echo empty($opts['audit_disable_third_social']) ? esc_html__('Arreglar conflictos comunes', 'rankstorm') : esc_html__('Deshacer arreglo de conflictos', 'rankstorm'); ?>
      </button>
      <p class="description"><?php esc_html_e('Desactiva OG/Twitter de terceros (Yoast, Rank Math, AIOSEO, SEOPress, Jetpack, TSF) usando filtros/acciones seguros. Puedes revertirlo.', 'rankstorm'); ?></p>
    </form>

    <hr/>
    <h2><?php esc_html_e('Core Web Vitals (PageSpeed/Lighthouse)', 'rankstorm'); ?></h2>
    <form method="post" action="">
      <?php wp_nonce_field('rankstorm_save_psi_key'); ?>
      <?php $can_manage = current_user_can(rankstorm_cap_manage()); ?>
      <?php if (isset($_POST['rankstorm_save_psi_key']) && !$can_manage){ echo '<div class="notice notice-error" style="padding:10px;margin-top:10px">' . esc_html__('No tienes permiso para guardar la API key.', 'rankstorm') . '</div>'; } ?>
      <?php
        if (isset($_POST['rankstorm_save_psi_key']) && $can_manage && check_admin_referer('rankstorm_save_psi_key')){
          $o = rankstorm_options(); $o['psi_api_key'] = isset($_POST['psi_api_key'])? sanitize_text_field(wp_unslash($_POST['psi_api_key'])) : ''; rankstorm_update_options($o);
          echo '<div class="notice notice-success" style="padding:10px;margin-top:10px">' . esc_html__('Clave PageSpeed guardada.', 'rankstorm') . '</div>';
        }
        $opts2 = rankstorm_options();
      ?>
      <label><?php esc_html_e('API key (Google PageSpeed):', 'rankstorm'); ?>
        <input type="text" name="psi_api_key" value="<?php echo $can_manage ? esc_attr(isset($opts2['psi_api_key'])?$opts2['psi_api_key']:'') : ''; ?>" placeholder="<?php echo $can_manage ? '' : esc_attr__('Solo visible para administradores', 'rankstorm'); ?>" class="regular-text" style="min-width:380px" <?php echo $can_manage? '' : 'disabled'; ?>>
      </label>
      <button type="submit" name="rankstorm_save_psi_key" class="button" <?php echo $can_manage? '' : 'disabled'; ?>><?php esc_html_e('Guardar API key', 'rankstorm'); ?></button>
      <p style="font-size:14px;line-height:1.6;margin:12px 0 4px;max-width:900px">
        <strong><?php esc_html_e('Consigue tu clave gratuita de Google PageSpeed para ver las métricas de esta auditoría: puntaje de rendimiento, LCP, CLS y TBT en móvil y escritorio.', 'rankstorm'); ?></strong><br>
        <?php /* translators: %s: enlace (HTML) a la consola de credenciales de Google. */ ?>
        <?php printf( esc_html__('La clave se crea en la consola de Google, sin costo: %s', 'rankstorm'), '<a href="https://console.cloud.google.com/apis/credentials" target="_blank" rel="noopener">console.cloud.google.com/apis/credentials</a>' ); ?>
      </p>
    </form>

    <table class="widefat striped" style="max-width:900px;margin-top:10px">
      <thead><tr><th><?php esc_html_e('Dispositivo', 'rankstorm'); ?></th><th><?php esc_html_e('Score', 'rankstorm'); ?></th><th>LCP (ms)</th><th>CLS</th><th>TBT (ms)</th><th><?php esc_html_e('Notas', 'rankstorm'); ?></th></tr></thead>
      <tbody>
        <?php foreach (['mobile'=>__('Móvil', 'rankstorm'),'desktop'=>__('Escritorio', 'rankstorm')] as $k=>$label):
            $res = ($k==='mobile')? $this->psi_mobile : $this->psi_desktop;
            $score = isset($res['score'])? floatval($res['score']) : null;
            $lcp = isset($res['lcp'])? floatval($res['lcp']) : null;
            $cls = isset($res['cls'])? floatval($res['cls']) : null;
            $tbt = isset($res['tbt'])? floatval($res['tbt']) : null;
            $notes = !empty($res['notes']) ? implode('; ', array_map('esc_html', $res['notes'])) : '';
        ?>
        <tr>
          <td><?php echo esc_html($label); ?></td>
          <td><?php echo esc_html($score!==null? $score : '—'); ?></td>
          <td><?php echo esc_html($lcp!==null? $lcp : '—'); ?></td>
          <td><?php echo esc_html($cls!==null? $cls : '—'); ?></td>
          <td><?php echo esc_html($tbt!==null? $tbt : '—'); ?></td>
          <td><?php echo $notes ? esc_html($notes) : '—'; ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <hr/>
    <h2><?php esc_html_e('Visor JSON‑LD', 'rankstorm'); ?></h2>
    <?php
      $raw = isset($this->scan_result['raw']) ? $this->scan_result['raw'] : '';
      preg_match_all('/<script\s+type=["\']application\/ld\+json["\'][^>]*>(.*?)<\/script>/is', $raw, $m);
      $blocks = isset($m[1]) ? $m[1] : [];
    ?>
    <?php if (!$blocks): ?>
      <p>— <?php esc_html_e('No se encontraron bloques', 'rankstorm'); ?> <code>application/ld+json</code> —</p>
    <?php else: $i=1; foreach ($blocks as $blob): $blob = trim($blob); $decoded = json_decode($blob, true); ?>
      <div style="margin:10px 0 16px;padding:10px;border:1px solid #e5e7eb;border-radius:10px;background:#fff">
        <?php /* translators: %d: número del bloque de contenido. */ ?>
        <strong><?php printf(esc_html__('Bloque %d', 'rankstorm'), intval($i++)); ?></strong>
        <?php
          $errors = [];
          if (!$decoded){ $errors[] = __('JSON inválido', 'rankstorm'); }
          else {
            if (empty($decoded['@context']) && empty($decoded[0]['@context'])) $errors[] = __('Falta @context', 'rankstorm');
            $types=[];
            if (isset($decoded['@type'])) $types[]=$decoded['@type'];
            if (isset($decoded['@graph']) && is_array($decoded['@graph'])) foreach($decoded['@graph'] as $n){ if (isset($n['@type'])) $types[]=$n['@type']; }
            if (!$types) $errors[] = __('Falta @type (o en @graph)', 'rankstorm');
          }
        ?>
        <?php if ($errors): ?><ul><?php foreach($errors as $e) echo '<li style="color:#b91c1c">'. esc_html($e) .'</li>'; ?></ul><?php endif; ?>
        <pre style="white-space:pre-wrap;max-height:420px;overflow:auto;background:#0b1220;color:#cbd5e1;padding:10px;border-radius:8px"><?php echo esc_html( $decoded ? json_encode($decoded, JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) : $blob ); ?></pre>
      </div>
    <?php endforeach; endif; ?>

  <?php endif; ?>
</div>
