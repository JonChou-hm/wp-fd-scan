<?php if ( ! defined( 'ABSPATH' ) ) exit;
if ( ! current_user_can( 'manage_options' ) ) wp_die( esc_html__( 'Access denied.', 'norvis-backup' ) ); ?>
<div class="nb-wrap">
  <header class="nb-header">
    <div class="nb-header__brand"><svg width="22" height="22" viewBox="0 0 28 28" fill="none"><rect width="28" height="28" rx="7" fill="#6366f1"/><path d="M7 14l4 4 10-10" stroke="#fff" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg> <span>Nuevo <strong>Backup</strong></span></div>
  </header>

  <div class="nb-card">
    <h2 class="nb-card__title">📦 Configurar backup</h2>

    <div class="nb-form-group">
      <label class="nb-label">¿Qué quieres guardar?</label>
      <div class="nb-type-grid">
        <label class="nb-type-card nb-type-card--active">
          <input type="radio" name="nb_type" value="full" checked>
          <div class="nb-type-card__icon">📦</div>
          <div class="nb-type-card__name">Completo</div>
          <div class="nb-type-card__desc">BD + Archivos</div>
        </label>
        <label class="nb-type-card">
          <input type="radio" name="nb_type" value="database">
          <div class="nb-type-card__icon">🗄️</div>
          <div class="nb-type-card__name">Base de datos</div>
          <div class="nb-type-card__desc">Solo SQL</div>
        </label>
        <label class="nb-type-card">
          <input type="radio" name="nb_type" value="files">
          <div class="nb-type-card__icon">📁</div>
          <div class="nb-type-card__name">Archivos</div>
          <div class="nb-type-card__desc">Sin BD</div>
        </label>
      </div>
    </div>

    <div class="nb-form-group" id="nb-scope-group">
      <label class="nb-label">Alcance de archivos</label>
      <select id="nb-scope" class="nb-select">
        <option value="content">wp-content completo</option>
        <option value="uploads">Solo Uploads</option>
        <option value="plugins">Solo Plugins</option>
        <option value="themes">Solo Themes</option>
        <option value="full">WordPress completo (raíz)</option>
      </select>
    </div>

    <div class="nb-form-group">
      <label class="nb-label">Etiqueta <span class="nb-muted">(opcional)</span></label>
      <input type="text" id="nb-label" class="nb-input" placeholder="ej: antes-de-actualizacion" maxlength="40">
      <p class="nb-hint">Se añade al nombre del archivo para identificarlo fácilmente.</p>
    </div>

    <button class="nb-btn nb-btn--primary nb-btn--lg" id="nb-do-create">
      <span>🚀</span> Crear Backup Ahora
    </button>

    <div class="nb-progress-wrap" id="nb-create-progress" style="display:none">
      <div class="nb-progress"><div class="nb-progress__bar" id="nb-create-bar"></div></div>
      <p class="nb-progress__msg" id="nb-create-msg">Iniciando…</p>
    </div>
    <div class="nb-alert" id="nb-create-result" style="display:none"></div>
  </div>
</div>


