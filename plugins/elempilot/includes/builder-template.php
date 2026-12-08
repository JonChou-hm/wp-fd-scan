<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$status = $values['status'];
$weekdays = $this->weekday_options();
$smart_field_config = [];
$smart_icon_options = [];
?>

<div class="mp-builder-wrapper">
    <input type="hidden" name="elempilot_force_publish" value="1">
    <input type="hidden" name="post_status" value="publish">

    <div class="mp-builder-sidebar">
        <div class="mp-header">
            <div class="mp-header-main">
                <a href="<?php 
echo esc_url( admin_url( 'admin.php?page=elempilot-dashboard' ) );
?>" class="mp-back-link">&larr; <?php 
echo esc_html( $this->label( 'Volver', 'Back' ) );
?></a>
                <h3>ElemPilot</h3>
            </div>
            <button type="submit" name="publish" id="publish" class="button button-primary"><?php 
echo esc_html( $this->label( 'Guardar', 'Save' ) );
?></button>
        </div>

        <div class="mp-status-card mp-status-<?php 
echo esc_attr( $status['key'] );
?>">
            <strong><?php 
echo esc_html( $status['label'] );
?></strong>
            <span><?php 
echo esc_html( $status['detail'] );
?></span>
        </div>

        <?php 
if ( !empty( $values['loaded_demo_label'] ) ) {
    ?>
            <div class="mp-loaded-demo">
                <strong><?php 
    echo esc_html( $this->label( 'Demo cargado', 'Loaded demo' ) );
    ?></strong>
                <span><?php 
    echo esc_html( $values['loaded_demo_label'] );
    ?></span>
            </div>
        <?php 
}
?>

        <div class="mp-sidebar-content">
            <div class="mp-control-group">
                <label><?php 
echo esc_html( $this->label( 'Nombre', 'Name' ) );
?></label>
                <input type="text" name="post_title_custom" id="post_title_custom" value="<?php 
echo esc_attr( $values['title'] );
?>" placeholder="<?php 
echo esc_attr( $this->label( 'Ej. Oferta de viernes', 'Ex. Friday offer' ) );
?>">
            </div>

            <div class="mp-control-group mp-checkbox-row">
                <label>
                    <input type="checkbox" name="elempilot_enabled" value="1" <?php 
checked( $values['enabled'], '1' );
?>>
                    <?php 
echo esc_html( $this->label( 'Visibilidad activa', 'Visibility active' ) );
?>
                </label>
            </div>

            <div class="mp-tabs-nav">
                <button type="button" class="active" data-tab="placement"><?php 
echo esc_html( $this->label( 'Formato', 'Format' ) );
?></button>
                <button type="button" data-tab="content"><?php 
echo esc_html( $this->label( 'Contenido', 'Content' ) );
?></button>
                <button type="button" data-tab="schedule"><?php 
echo esc_html( $this->label( 'Horario', 'Schedule' ) );
?></button>
                <button type="button" data-tab="style"><?php 
echo esc_html( $this->label( 'Estilo', 'Style' ) );
?></button>
                <button type="button" data-tab="rules"><?php 
echo esc_html( $this->label( 'Reglas', 'Rules' ) );
?></button>
            </div>

            <!-- ═══════════════════════════════════════════════
                 TAB: FORMATO (placement + placement-specific options)
                 ═══════════════════════════════════════════════ -->
            <div class="mp-tab-pane active" id="tab-placement">
                <div class="mp-builder-step">
                    <strong><?php 
echo esc_html( $this->label( 'Tipo de pieza', 'Content placement' ) );
?></strong>
                    <span><?php 
echo esc_html( $this->label( 'Elige donde se muestra. El horario y las reglas se configuran despues.', 'Choose where it appears. Schedule and rules come after.' ) );
?></span>
                </div>

                <div class="mp-placement-cards" data-placement-cards>
                    <button type="button" data-placement="popup">
                        <strong>💬 Popup</strong>
                        <span><?php 
echo esc_html( $this->label( 'Modal promocional sobre la pagina.', 'Promotional modal over the page.' ) );
?></span>
                    </button>
                    <button type="button" data-placement="banner">
                        <strong>📢 <?php 
echo esc_html( $this->label( 'Banner manual', 'Manual banner' ) );
?></strong>
                    <span><?php 
echo esc_html( $this->label( 'Banner para insertar donde pegues el shortcode.', 'Banner inserted where you paste the shortcode.' ) );
?></span>
                    </button>
                    <button type="button" data-placement="notice">
                        <strong>🔔 Notice</strong>
                        <span><?php 
echo esc_html( $this->label( 'Aviso flotante pequeno, no bloquea la pagina.', 'Small floating notice, does not block the page.' ) );
?></span>
                    </button>
                    <?php 
?>
                </div>

                <input type="hidden" name="elempilot_placement" id="elempilot_placement_selector" value="<?php 
echo esc_attr( $values['placement'] );
?>">

                <!-- Popup options -->
                <div class="mp-control-group mp-placement-field mp-placement-popup">
                    <label><?php 
echo esc_html( $this->label( 'Retraso del popup (segundos)', 'Popup delay (seconds)' ) );
?></label>
                    <input type="number" name="elempilot_delay" value="<?php 
echo esc_attr( $values['delay'] );
?>" min="0" step="1">
                </div>

                <!-- Popup countdown group -->
                <?php 
?>

                <!-- Position (notice, floating) -->
                <div class="mp-control-group mp-placement-field mp-placement-notice mp-placement-floating_button">
                    <label><?php 
echo esc_html( $this->label( 'Posicion', 'Position' ) );
?></label>
                    <select name="elempilot_position">
                        <option value="top" <?php 
selected( $values['position'], 'top' );
?>><?php 
echo esc_html( $this->label( 'Arriba', 'Top' ) );
?></option>
                        <option value="bottom" <?php 
selected( $values['position'], 'bottom' );
?>><?php 
echo esc_html( $this->label( 'Abajo', 'Bottom' ) );
?></option>
                        <option value="right" <?php 
selected( $values['position'], 'right' );
?>><?php 
echo esc_html( $this->label( 'Derecha', 'Right' ) );
?></option>
                        <option value="left" <?php 
selected( $values['position'], 'left' );
?>><?php 
echo esc_html( $this->label( 'Izquierda', 'Left' ) );
?></option>
                    </select>
                </div>

                <?php 
?>

                <?php 
?>

                <!-- Contextual help boxes -->
                <div class="mp-placement-help mp-placement-field mp-placement-banner">
                    <strong><?php 
echo esc_html( $this->label( 'Banner manual', 'Manual banner' ) );
?></strong>
                    <span><?php 
echo esc_html( $this->label( 'Este formato solo aparece donde pegues su shortcode. No se inserta automaticamente en el sitio.', 'This format appears only where you paste its shortcode. It is not inserted automatically on the site.' ) );
?></span>
                </div>

                <div class="mp-placement-help mp-placement-field mp-placement-notice">
                    <strong><?php 
echo esc_html( $this->label( 'Notice no es popup', 'Notice is not a popup' ) );
?></strong>
                    <span><?php 
echo esc_html( $this->label( 'Es un aviso pequeno tipo toast. No oscurece la pagina y no obliga al usuario a interactuar.', 'It is a small toast-style notice. It does not dim the page or force interaction.' ) );
?></span>
                </div>

                <?php 
?>
            </div>

            <!-- ═══════════════════════════════════════════════
                 TAB: CONTENIDO
                 ═══════════════════════════════════════════════ -->
            <div class="mp-tab-pane" id="tab-content">
                <div class="mp-placement-help mp-content-placement-note"></div>

                <div class="mp-control-group mp-content-type-group">
                    <label><?php 
echo esc_html( $this->label( 'Tipo de contenido', 'Content type' ) );
?></label>
                    <select name="elempilot_type" id="elempilot_type_selector">
                        <option value="standard" <?php 
selected( $values['type'], 'standard' );
?>><?php 
echo esc_html( $this->label( 'Texto simple', 'Simple text' ) );
?></option>
                        <option value="image" <?php 
selected( $values['type'], 'image' );
?>><?php 
echo esc_html( $this->label( 'Solo imagen', 'Image only' ) );
?></option>
                        <?php 
?>
                        <option value="html" <?php 
selected( $values['type'], 'html' );
?>>HTML / CSS / JS</option>
                    </select>
                </div>

                <?php 
?>

                <div class="mp-sub-section mp-show-standard">
                    <div class="mp-control-group">
                        <label><?php 
echo esc_html( $this->label( 'Contenido', 'Content' ) );
?></label>
                        <textarea name="elempilot_std_content" id="elempilot_std_content" rows="8"><?php 
echo esc_textarea( $values['std_content'] );
?></textarea>
                    </div>
                </div>

                <div class="mp-sub-section mp-show-image" style="display:none;">
                    <button type="button" class="button" id="elempilot_upload_image_btn"><?php 
echo esc_html( $this->label( 'Seleccionar imagen', 'Select image' ) );
?></button>
                    <input type="hidden" name="elempilot_image_url" id="elempilot_image_url" value="<?php 
echo esc_attr( $values['image_url'] );
?>">
                    <p class="description mp-image-guidance mp-image-guidance-notice" style="display:none;"><?php 
echo esc_html( $this->label( 'Notice recorta la imagen. Recomendado: 900 x 360 px. Normal: 140px alto; Grande: 180px alto.', 'Notice crops the image. Recommended: 900 x 360 px. Normal: 140px high; Large: 180px high.' ) );
?></p>
                    <p class="description mp-image-guidance mp-image-guidance-banner" style="display:none;"><?php 
echo esc_html( $this->label( 'Banner manual mantiene la imagen completa. Recomendado: 1200-1600 px de ancho y altura proporcional segun tu diseno.', 'Manual banner keeps the full image. Recommended: 1200-1600 px wide and proportional height for your design.' ) );
?></p>
                    <p class="description mp-image-guidance mp-image-guidance-compact" style="display:none;"><?php 
echo esc_html( $this->label( 'Banner compacto recorta a 90px escritorio y 50px movil. Recomendado sin countdown: 1600 x 180 px. Con countdown: 1120 x 180 px para la zona visual.', 'Compact banner crops to 90px desktop and 50px mobile. Recommended without countdown: 1600 x 180 px. With countdown: 1120 x 180 px for the visual area.' ) );
?></p>
                    <?php 
?>
                    <div class="mp-image-preview-mini">
                        <?php 
if ( $values['image_url'] ) {
    ?>
                            <img src="<?php 
    echo esc_url( $values['image_url'] );
    ?>" alt="">
                        <?php 
}
?>
                    </div>
                </div>

                <?php 
?>

                <div class="mp-sub-section mp-show-html" style="display:none;">
                    <div class="mp-control-group">
                        <label>HTML / CSS / JS</label>
                        <textarea name="elempilot_html_content" id="elempilot_html_content" rows="10" placeholder="<?php 
echo esc_attr( $this->label( 'Escribe tu HTML aqui...', 'Write your HTML here...' ) );
?>"><?php 
echo esc_textarea( $values['html_content'] );
?></textarea>
                        <p class="description"><?php 
echo esc_html( $this->label( 'Los administradores pueden guardar style y script.', 'Administrators can save style and script tags.' ) );
?></p>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════
                 TAB: HORARIO
                 ═══════════════════════════════════════════════ -->
            <div class="mp-tab-pane" id="tab-schedule">
                <?php 
?>
                <div class="mp-control-group">
                    <label><?php 
echo esc_html( $this->label( 'Dias recurrentes', 'Recurring days' ) );
?></label>
                    <div class="mp-day-presets">
                        <button type="button" class="button" data-mp-days="1,2,3,4,5,6,7"><?php 
echo esc_html( $this->label( 'Todos', 'Every day' ) );
?></button>
                        <button type="button" class="button" data-mp-days="1,2,3,4,5"><?php 
echo esc_html( $this->label( 'Lun-Vie', 'Mon-Fri' ) );
?></button>
                        <button type="button" class="button" data-mp-days="6,7"><?php 
echo esc_html( $this->label( 'Fin de semana', 'Weekend' ) );
?></button>
                        <button type="button" class="button" data-mp-days=""><?php 
echo esc_html( $this->label( 'Limpiar', 'Clear' ) );
?></button>
                    </div>
                    <div class="mp-weekday-grid">
                        <?php 
foreach ( $weekdays as $value => $label ) {
    ?>
                            <label>
                                <input type="checkbox" name="elempilot_weekdays[]" value="<?php 
    echo esc_attr( $value );
    ?>" <?php 
    checked( in_array( (string) $value, $values['weekdays'], true ) );
    ?>>
                                <?php 
    echo esc_html( substr( $label, 0, 3 ) );
    ?>
                            </label>
                        <?php 
}
?>
                    </div>
                    <p class="description"><?php 
echo esc_html( $this->label( 'Opcional. Si no eliges dias, se muestra todos los dias.', 'Optional. If no days are selected, it shows every day.' ) );
?></p>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════
                 TAB: ESTILO
                 ═══════════════════════════════════════════════ -->
            <div class="mp-tab-pane" id="tab-style">
                <div class="mp-control-group mp-width-standard-only">
                    <label><?php 
echo esc_html( $this->label( 'Tamano', 'Size' ) );
?></label>
                    <select name="elempilot_width" id="elempilot_width">
                        <option value="small" <?php 
selected( $values['width'], 'small' );
?>><?php 
echo esc_html( $this->label( 'Pequeno (300px)', 'Small (300px)' ) );
?></option>
                        <option value="medium" <?php 
selected( $values['width'], 'medium' );
?>><?php 
echo esc_html( $this->label( 'Mediano (500px)', 'Medium (500px)' ) );
?></option>
                        <option value="large" <?php 
selected( $values['width'], 'large' );
?>><?php 
echo esc_html( $this->label( 'Grande (800px)', 'Large (800px)' ) );
?></option>
                        <option value="full" <?php 
selected( $values['width'], 'full' );
?>>Full</option>
                        <option value="custom" <?php 
selected( $values['width'], 'custom' );
?>><?php 
echo esc_html( $this->label( 'Personalizado', 'Custom' ) );
?></option>
                    </select>
                </div>

                <div class="mp-control-group" id="group_custom_width" style="display:none;">
                    <label><?php 
echo esc_html( $this->label( 'Ancho exacto', 'Exact width' ) );
?></label>
                    <input type="text" name="elempilot_custom_width" id="elempilot_custom_width" value="<?php 
echo esc_attr( $values['custom_width'] );
?>" placeholder="600px">
                </div>

                <div class="mp-control-group mp-width-image-only" style="display:none;">
                    <label><?php 
echo esc_html( $this->label( 'Ancho de imagen/slider', 'Image/slider width' ) );
?></label>
                    <input type="text" id="elempilot_custom_width_mirror" placeholder="600px o 100%" value="<?php 
echo esc_attr( $values['custom_width'] );
?>">
                </div>

                <div class="mp-style-standard-only">
                    <div class="mp-control-group">
                        <label><?php 
echo esc_html( $this->label( 'Fondo', 'Background' ) );
?></label>
                        <input type="color" name="elempilot_bgcolor" id="elempilot_bgcolor" value="<?php 
echo esc_attr( $values['bgcolor'] );
?>">
                    </div>
                    <div class="mp-control-group mp-text-color-control">
                        <label><?php 
echo esc_html( $this->label( 'Texto', 'Text' ) );
?></label>
                        <input type="color" name="elempilot_textcolor" id="elempilot_textcolor" value="<?php 
echo esc_attr( $values['textcolor'] );
?>">
                    </div>
                    <div class="mp-control-group mp-padding-control">
                        <label>Padding</label>
                        <input type="range" name="elempilot_padding" id="elempilot_padding" min="0" max="100" value="<?php 
echo esc_attr( $values['padding'] );
?>">
                        <span id="disp_padding"><?php 
echo esc_html( $values['padding'] );
?>px</span>
                    </div>
                </div>

                <div class="mp-control-group mp-radius-control">
                    <label><?php 
echo esc_html( $this->label( 'Radio borde', 'Border radius' ) );
?></label>
                    <input type="range" name="elempilot_radius" id="elempilot_radius" min="0" max="50" value="<?php 
echo esc_attr( $values['radius'] );
?>">
                    <span id="disp_radius"><?php 
echo esc_html( $values['radius'] );
?>px</span>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════
                 TAB: REGLAS
                 ═══════════════════════════════════════════════ -->
            <div class="mp-tab-pane" id="tab-rules">
                <div class="mp-banner-shortcode-note" hidden>
                    <strong><?php 
echo esc_html( $this->label( 'Banner por shortcode', 'Shortcode banner' ) );
?></strong>
                    <span><?php 
echo esc_html( $this->label( 'Este formato solo genera shortcode. Guardalo y copia el shortcode desde el dashboard para usarlo en contenido, widgets o sidebars.', 'This format only generates a shortcode. Save it and copy the shortcode from the dashboard to use it in content, widgets or sidebars.' ) );
?></span>
                </div>
                <div class="mp-control-group mp-display-rule-group">
                    <label><?php 
echo esc_html( $this->label( 'Donde mostrar', 'Where to show' ) );
?></label>
                    <select name="elempilot_display_rule">
                        <option value="entire_site" <?php 
selected( $values['rule'], 'entire_site' );
?>><?php 
echo esc_html( $this->label( 'Todo el sitio', 'Entire site' ) );
?></option>
                        <option value="front_page" <?php 
selected( $values['rule'], 'front_page' );
?>><?php 
echo esc_html( $this->label( 'Solo portada', 'Front page only' ) );
?></option>
                        <option value="all_posts" <?php 
selected( $values['rule'], 'all_posts' );
?>><?php 
echo esc_html( $this->label( 'Todas las entradas', 'All posts' ) );
?></option>
                        <option value="all_pages" <?php 
selected( $values['rule'], 'all_pages' );
?>><?php 
echo esc_html( $this->label( 'Todas las paginas', 'All pages' ) );
?></option>
                    </select>
                </div>

                <?php 
?>
            </div>
        </div>

        <div class="mp-footer-info">ElemPilot v<?php 
echo esc_html( Elempilot_Plugin::VERSION );
?></div>
    </div>

    <div class="mp-builder-preview">
        <div class="mp-preview-header">
            <span><?php 
echo esc_html( $this->label( 'Vista previa', 'Preview' ) );
?></span>
        </div>
        <div class="mp-preview-stage">
            <div id="mp-preview-overlay" class="mp-overlay mp-visible" style="position:absolute;">
                <div id="mp-preview-container" class="mp-popup-container">
                    <button class="mp-close-btn" type="button">
                        <svg width="14" height="14" viewBox="0 0 14 14" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M13 1L1 13M1 1L13 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    </button>
                    <div id="mp-preview-content" class="mp-content"><?php 
echo esc_html( $this->label( 'Contenido...', 'Content...' ) );
?></div>
                </div>
            </div>
        </div>
    </div>

</div>
