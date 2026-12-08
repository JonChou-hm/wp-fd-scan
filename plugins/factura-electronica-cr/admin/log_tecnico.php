<?php
namespace FVCR;
if (!defined('ABSPATH')) exit;
if (! current_user_can ('manage_options')) wp_die(esc_html__('No tienes suficientes permisos para acceder a esta página.', 'factura-electronica-cr'));
require_once(FVCR_PLUGIN_ROUTE.'helpers.php');
global $wpdb;
$table_prefix = $wpdb->prefix;

// La descarga del log se maneja en admin_init (fvcr_handle_download_log, functions.php),
// antes de que el admin imprima HTML — aquí solo se pinta la tabla.

# Cuántos productos mostrar por página
$fvcr_registrosPorPagina = 10;
// Por defecto es la página 1; pero si está presente en la URL, tomamos esa
$fvcr_pagina = 1;
// Paginación de solo lectura (navegación), sin efectos secundarios; no requiere nonce.
// phpcs:ignore WordPress.Security.NonceVerification.Recommended
if (isset($_GET["pagina"])) {
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $fvcr_pagina = absint($_GET["pagina"]);
}
if ($fvcr_pagina < 1) {
    $fvcr_pagina = 1;
}
# El límite es el número de productos por página
$fvcr_limit = $fvcr_registrosPorPagina;
# El offset es saltar X productos que viene dado por multiplicar la página - 1 * los productos por página
$fvcr_offset = ($fvcr_pagina - 1) * $fvcr_registrosPorPagina;
# Necesitamos el conteo para saber cuántas páginas vamos a mostrar
// Tabla propia del plugin; el prefijo viene de $wpdb->prefix (seguro) y no puede parametrizarse. Log sin caché.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$fvcr_res = $wpdb->get_var( "SELECT COUNT(*) FROM {$table_prefix}fvcr_logs" );
$fvcr_conteo = $fvcr_res;
# Para obtener las páginas dividimos el conteo entre los productos por página, y redondeamos hacia arriba
$fvcr_paginas = ceil($fvcr_conteo / $fvcr_registrosPorPagina);

// Tabla propia del plugin; valores parametrizados con %d, prefijo de $wpdb->prefix (seguro). Log sin caché.
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$fvcr_logs = $wpdb->get_results(
    $wpdb->prepare(
        "select * from {$table_prefix}fvcr_logs order by id desc limit %d offset %d",
        $fvcr_limit,
        $fvcr_offset
    )
);
// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
?>

<div style="height: 300px">
      <div style="width: 100%;text-align: left;padding: 16px 0px;font-size: 1.3em;">
            <form method="post">
                <?php wp_nonce_field('fvcr_download_log', 'fvcr_download_log_nonce'); ?>
                <input type="hidden" name="fvcr_download_log" value="download">
                <button type="submit" class="fvcr_btn_success">
                    <span class="dashicons dashicons-media-text mb-2" style="margin-right: 5px"></span>
                    <?php esc_html_e('Descargar log', 'factura-electronica-cr'); ?>
                </button>
            </form>
        </div>


    <table class="fvcr-table" style="width: 100%">
        <tr class="fvcr-table-head">
            <th>
                <?php esc_html_e('Orden', 'factura-electronica-cr'); ?>
            </th>
            <th>
                <?php esc_html_e('Datos enviados', 'factura-electronica-cr'); ?>
            </th>
            <th>
                <?php esc_html_e('Respuesta api', 'factura-electronica-cr'); ?>
            </th>
            <th>
                <?php esc_html_e('Fecha', 'factura-electronica-cr'); ?>
            </th>
        </tr>
        <?php foreach($fvcr_logs as $fvcr_l) { ?>
        <tr class="fvcr-table-row">
            <td style="width: 5%">
                <?php echo esc_html($fvcr_l->order_number) ?>
            </td>
            <td style="width: 50%">
            <?php echo esc_html($fvcr_l->send_data) ?>
            </td>
            <td style="width: 40%">
            <?php echo esc_html($fvcr_l->response_data) ?>
            </td>
            <td style="width: 5%">
            <?php echo esc_html($fvcr_l->created_at) ?>
            </td>
        </tr>
        <?php } ?>
    </table>

    <?php if($fvcr_conteo > $fvcr_registrosPorPagina) {?>
    <nav style="display: flex;justify-content: space-between;align-items:center;padding: 0 16px">
            <div class="fvcr-pagination-info">
                <div class="fvcr-pagination-col">
                    <p><?php printf(
                        /* translators: 1: registros por página, 2: total de registros */
                        esc_html__('Mostrando %1$s de %2$s registros', 'factura-electronica-cr'),
                        esc_html($fvcr_registrosPorPagina),
                        esc_html($fvcr_conteo)
                    ); ?></p>
                </div>
                <div class="fvcr-pagination-col">
                    <p><?php printf(
                        /* translators: 1: página actual, 2: total de páginas */
                        esc_html__('Página %1$s de %2$s', 'factura-electronica-cr'),
                        esc_html($fvcr_pagina),
                        esc_html($fvcr_paginas)
                    ); ?></p>
                </div>
            </div>
            <ul class="fvcr-pagination">
                <!-- Si la página actual es mayor a uno, mostramos el botón para ir una página atrás -->
                <?php if ($fvcr_pagina > 1) { ?>
                    <li>
                        <a href="./?page=facturador_virtual&tab=log&pagina=<?php echo esc_attr($fvcr_pagina - 1) ?>">
                            <span aria-hidden="true">&laquo;</span>
                        </a>
                    </li>
                <?php } ?>

                <!-- Mostramos enlaces para ir a todas las páginas. Es un simple ciclo for-->
                <?php for ($fvcr_x = 1; $fvcr_x <= $fvcr_paginas; $fvcr_x++) { ?>
                    <li class="<?php if ($fvcr_x == $fvcr_pagina) echo "active" ?>">
                        <a href="./?page=facturador_virtual&tab=log&pagina=<?php echo esc_attr($fvcr_x) ?>">
                            <?php echo esc_html($fvcr_x) ?></a>
                    </li>
                <?php } ?>
                <!-- Si la página actual es menor al total de páginas, mostramos un botón para ir una página adelante -->
                <?php if ($fvcr_pagina < $fvcr_paginas) { ?>
                    <li>
                        <a href="./?page=facturador_virtual&tab=log&pagina=<?php echo esc_attr($fvcr_pagina + 1) ?>">
                            <span aria-hidden="true">&raquo;</span>
                        </a>
                    </li>
                <?php } ?>
            </ul>
        </nav>
        <?php } ?>
</div>