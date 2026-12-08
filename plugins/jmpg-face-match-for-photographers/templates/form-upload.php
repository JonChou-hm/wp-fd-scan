<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Template para o Formulário de Procura Facial do Cliente.
 * Usado pelo JMPG_Public::render_face_finder_form().
 */

// Verifica se o WooCommerce está ativo para usar os notices (mensagens de erro/sucesso)
if ( function_exists( 'wc_print_notices' ) ) {
    wc_print_notices();
}
?>

<div id="jmpg-face-finder-wrapper">
    
    <h2><?php esc_html_e( 'Face Match: Encontre as Suas Fotos', 'jmpg-face-match-for-photographers' ); ?></h2>
    
    <div id="jmpg-search-form-wrapper" class="jmpg-form-card">
        
        <p><?php esc_html_e( 'Tire uma foto do seu rosto ou faça upload para que o sistema procure nas nossas galerias.', 'jmpg-face-match-for-photographers' ); ?></p>
        
        <div id="jmpg-loading-message" style="margin-bottom: 15px; font-weight: bold; color: #0073aa;">
            <?php esc_html_e('A carregar componentes de IA...', 'jmpg-face-match-for-photographers'); ?>
        </div>

        <div class="jmpg-upload-section" style="margin-bottom: 20px; border-bottom: 1px solid #eee; padding-bottom: 20px;">
            <h4>1. Fazer Upload de Imagem</h4>
            <input type="file" id="jmpg_face_image_upload" accept="image/*" />
            <button type="button" id="jmpg-search-button" class="button button-primary" disabled>
                <?php esc_html_e('4. Procurar por Imagem', 'jmpg-face-match-for-photographers'); ?>
            </button>
        </div>

        <div class="jmpg-webcam-section">
            <h4>2. Capturar com a Webcam</h4>
            <button type="button" id="jmpg-capture-button" class="button button-secondary" disabled>
                <?php esc_html_e('2. Ativar Webcam', 'jmpg-face-match-for-photographers'); ?>
            </button>
            
            <div id="jmpg-webcam-container" style="margin-top: 15px; display: none; text-align: center;">
                <video id="jmpg-webcam-video" width="300" height="auto" autoplay style="border: 2px solid #0073aa; max-width: 100%;"></video>
                <canvas id="jmpg-webcam-canvas" style="display: none;"></canvas>
            </div>
        </div>

        <p class="description" style="margin-top: 20px;"><?php esc_html_e('A sua imagem não será guardada em base de dados, é apenas usada para a procura.', 'jmpg-face-match-for-photographers'); ?></p>
        
    </div>
    
    <div id="jmpg-results-container" style="margin-top: 30px;">
        </div>

</div>