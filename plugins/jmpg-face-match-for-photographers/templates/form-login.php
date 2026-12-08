<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Template para o Formulário de Registo/Login do Cliente.
 * Usado pelo JMPG_Public::render_registration_login_form().
 * * Este formulário envia os dados para JMPG_Public::process_registration_login() 
 * que lida com o login ou registo do utilizador.
 */

// Verifica se o WooCommerce está ativo para usar a funcionalidade de notices (mensagens de erro/sucesso)
if ( function_exists( 'wc_print_notices' ) ) {
    wc_print_notices();
}

// O formulário submete para a própria página, e o processamento é feito via wp_loaded hook
?>

<div id="jmpg-auth-wrapper" class="jmpg-form-card">
    <h2><?php esc_html_e( 'Registo / Login para Encontre as Suas Fotos', 'jmpg-face-match-for-photographers' ); ?></h2>
    <p><?php esc_html_e( 'Introduza os seus dados. Se o e-mail não estiver registado, será criado um novo utilizador.', 'jmpg-face-match-for-photographers' ); ?></p>
    
    <form id="jmpg-auth-form" method="post" action="">
        
        <?php wp_nonce_field( 'jmpg_auth_action', 'jmpg_auth_nonce' ); ?>

        <p class="form-row form-row-wide">
            <label for="jmpg_user_name"><?php esc_html_e( 'Nome', 'jmpg-face-match-for-photographers' ); ?></label>
            <input type="text" class="input-text" name="jmpg_user_name" id="jmpg_user_name" placeholder="<?php esc_attr_e( 'O seu nome (opcional para login)', 'jmpg-face-match-for-photographers' ); ?>" value="<?php echo esc_attr( isset( $_POST['jmpg_user_name'] ) ? sanitize_text_field( wp_unslash( $_POST['jmpg_user_name'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing ?>" />
        </p>

        <p class="form-row form-row-wide">
            <label for="jmpg_user_email"><?php esc_html_e( 'Email *', 'jmpg-face-match-for-photographers' ); ?></label>
            <input type="email" class="input-text" name="jmpg_user_email" id="jmpg_user_email" required value="<?php echo esc_attr( isset( $_POST['jmpg_user_email'] ) ? sanitize_email( wp_unslash( $_POST['jmpg_user_email'] ) ) : '' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing ?>" />
        </p>

        <p class="form-row form-row-wide">
            <label for="jmpg_user_password"><?php esc_html_e( 'Palavra-passe *', 'jmpg-face-match-for-photographers' ); ?></label>
            <input type="password" class="input-text" name="jmpg_user_password" id="jmpg_user_password" required />
        </p>
        
        <p class="form-row">
            <button type="submit" class="button button-primary" name="jmpg_registration_login_submit"><?php esc_html_e( 'Entrar / Registar', 'jmpg-face-match-for-photographers' ); ?></button>
        </p>

    </form>
</div>