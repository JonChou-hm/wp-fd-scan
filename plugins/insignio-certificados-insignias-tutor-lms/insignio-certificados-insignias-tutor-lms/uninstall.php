<?php
/**
 * Limpieza al borrar el plugin desde Plugins → Borrar.
 *
 * Borra los ajustes del plugin. No toca los datos de Tutor LMS. Las plantillas
 * de certificado (tipo de contenido cinsig_template) se conservan para no perder
 * diseños si el plugin se reinstala; se pueden borrar a mano desde Certificados.
 *
 * @package CINSIG_Certificados
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'cinsig_settings' );
delete_option( 'cinsig_version' );
delete_option( 'cinsig_flush_rewrite' );
delete_option( 'cinsig_install_presets' );
delete_metadata( 'user', 0, '_cinsig_badges_seen', '', true );
