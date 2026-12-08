<?php
/*
Plugin Name: Leadzai 
Plugin URI: 
Description: Automatically inserts a domain-specific script into the head of your website.
Version: 1.1
Author: Leadzai
Author URI: https://leadzai.com
License: GPL2
*/

// Proteger o arquivo contra acesso direto
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Sair se o arquivo for acessado diretamente
}

add_action('wp_enqueue_scripts', function () {
    // Obter e sanitizar o domínio
    $domain = isset($_SERVER['HTTP_HOST']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_HOST'])) : '';
    $script_url = "https://adviocdn.net/cnv/gtm/$domain.js";

    // Registrar o script
    wp_enqueue_script(
        'leadzai-script', // Nome do identificador
        $script_url,      // URL do script
        [],               // Sem dependências
        null,             // Sem versão
        false             // Carregar no header
    );
});
?>