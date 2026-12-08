<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
$tabs = [
    'items'    => $this->label( 'Items', 'Items' ),
    'demos'    => $this->label( 'Demos', 'Demos' ),
    'settings' => $this->label( 'Config', 'Settings' ),
];
$dashboard_intro = $this->label( 'Crea popups, banners por shortcode y notices temporales. Controla donde aparecen y que dias se muestran sin usar automatizaciones complejas.', 'Create timed popups, shortcode banners and notices. Control where they appear and which days they run without complex automation.' );
?>

<div class="mp-builder-wrapper mp-dashboard-wrapper">
    <div class="mp-dashboard-container">
        <header class="mp-dashboard-hero">
            <div>
                <span class="mp-eyebrow">ElemPilot</span>
                <h1><?php 
echo esc_html( $this->label( 'Visibilidad temporal para tus piezas web', 'Timed visibility for your site elements' ) );
?></h1>
                <p><?php 
echo esc_html( $dashboard_intro );
?></p>
            </div>
            <div class="mp-dashboard-hero-tools">
                <div class="mp-dashboard-resource-links">
                    <a href="<?php 
echo esc_url( Elempilot_Plugin::WEBSITE_URL );
?>" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>
                        <?php 
echo esc_html( $this->label( 'Sitio web', 'Website' ) );
?>
                    </a>
                    <a href="<?php 
echo esc_url( Elempilot_Plugin::DOCS_URL );
?>" target="_blank" rel="noopener noreferrer">
                        <span class="dashicons dashicons-media-document" aria-hidden="true"></span>
                        <?php 
echo esc_html( $this->label( 'Documentacion', 'Documentation' ) );
?>
                    </a>
                </div>
                <div class="mp-version-badge">v<?php 
echo esc_html( Elempilot_Plugin::VERSION );
?></div>
            </div>
        </header>

        <?php 
if ( !empty( $settings_saved ) ) {
    ?>
            <div class="mp-dashboard-notice"><?php 
    echo esc_html( $this->label( 'Configuracion guardada.', 'Settings saved.' ) );
    ?></div>
        <?php 
}
?>

        <nav class="mp-dashboard-tabs" aria-label="ElemPilot">
            <?php 
foreach ( $tabs as $tab_key => $tab_label ) {
    ?>
                <a class="<?php 
    echo esc_attr( ( $active_tab === $tab_key ? 'active' : '' ) );
    ?>" href="<?php 
    echo esc_url( admin_url( 'admin.php?page=elempilot-dashboard&tab=' . $tab_key ) );
    ?>">
                    <?php 
    echo esc_html( $tab_label );
    ?>
                </a>
            <?php 
}
?>
        </nav>

        <?php 
if ( $active_tab === 'items' ) {
    ?>
            <section class="mp-panel-header">
                <div>
                    <h2><?php 
    echo esc_html( $this->label( 'Items creados', 'Created items' ) );
    ?></h2>
                    <p><?php 
    echo esc_html( $this->label( 'Revisa estado, horario, reglas activas y shortcodes de cada pieza creada.', 'Review status, schedule, active rules and shortcodes for each created item.' ) );
    ?></p>
                </div>
                <div class="mp-panel-actions">
                    <div class="mp-dashboard-time">
                        <span><?php 
    echo esc_html( $this->label( 'Hora WP', 'WP time' ) );
    ?></span>
                        <strong><?php 
    echo esc_html( $this->current_wp_time_label() );
    ?></strong>
                    </div>
                    <a href="<?php 
    echo esc_url( admin_url( 'post-new.php?post_type=elempilot_item' ) );
    ?>" class="button button-primary mp-btn-primary"><?php 
    echo esc_html( $this->label( 'Crear nuevo', 'Create new' ) );
    ?></a>
                </div>
            </section>

            <div class="mp-grid">
                <?php 
    $query = new WP_Query([
        'post_type'      => 'elempilot_item',
        'posts_per_page' => -1,
        'post_status'    => ['publish', 'draft'],
    ]);
    if ( $query->have_posts() ) {
        while ( $query->have_posts() ) {
            $query->the_post();
            $id = get_the_ID();
            $summary = $this->dashboard_item_summary( $id );
            $status = $summary['status'];
            ?>
                        <div class="mp-card mp-card-status-<?php 
            echo esc_attr( $summary['status_tone'] );
            ?>">
                            <div class="mp-card-body">
                                <div class="mp-card-topline">
                                    <div class="mp-card-meta">
                                        <span><?php 
            echo esc_html( $summary['placement_label'] );
            ?></span>
                                        <span><?php 
            echo esc_html( $summary['type'] );
            ?></span>
                                        <?php 
            if ( $summary['countdown_enabled'] ) {
                ?>
                                            <span class="mp-card-meta-countdown"><?php 
                echo esc_html( $summary['countdown_label'] );
                ?></span>
                                        <?php 
            }
            ?>
                                    </div>
                                    <p class="mp-status-pill mp-status-<?php 
            echo esc_attr( $status['key'] );
            ?>">
                                        <span class="mp-status-dot" aria-hidden="true"></span>
                                        <?php 
            echo esc_html( $status['label'] );
            ?>
                                    </p>
                                </div>
                                <h3><?php 
            echo esc_html( get_the_title() );
            ?></h3>

                                <div class="mp-card-schedule-list">
                                    <div class="mp-card-schedule-row">
                                        <span><?php 
            echo esc_html( $this->label( 'Fechas', 'Dates' ) );
            ?></span>
                                        <strong><?php 
            echo esc_html( $summary['date_range_label'] );
            ?></strong>
                                    </div>
                                    <div class="mp-card-schedule-row">
                                        <span><?php 
            echo esc_html( $this->label( 'Horario', 'Time' ) );
            ?></span>
                                        <strong><?php 
            echo esc_html( $summary['time_window'] );
            ?></strong>
                                    </div>
                                    <div class="mp-card-schedule-row">
                                        <span><?php 
            echo esc_html( $this->label( 'Info', 'Info' ) );
            ?></span>
                                        <strong><?php 
            echo esc_html( $summary['schedule_note'] );
            ?></strong>
                                    </div>
                                </div>

                                <?php 
            if ( $summary['countdown_enabled'] ) {
                ?>
                                    <div class="mp-card-countdown">
                                        <span><?php 
                echo esc_html( $this->label( 'Countdown termina', 'Countdown ends' ) );
                ?></span>
                                        <strong><?php 
                echo esc_html( $summary['countdown_distance'] );
                ?></strong>
                                        <small><?php 
                echo esc_html( $summary['countdown_end_label'] );
                ?></small>
                                    </div>
                                <?php 
            }
            ?>

                                <?php 
            if ( !empty( $summary['use_shortcode'] ) ) {
                ?>
                                    <div class="mp-card-schedule-row" style="margin-top: 12px;">
                                        <span><?php 
                echo esc_html( $this->label( 'Shortcode', 'Shortcode' ) );
                ?></span>
                                        <strong><code>[elempilot id="<?php 
                echo absint( $id );
                ?>"]</code></strong>
                                    </div>
                                <?php 
            }
            ?>
                            </div>
                            <div class="mp-card-footer">
                                <a href="<?php 
            echo esc_url( get_edit_post_link( $id ) );
            ?>"><?php 
            echo esc_html( $this->label( 'Editar', 'Edit' ) );
            ?></a>
                                <a href="<?php 
            echo esc_url( get_delete_post_link( $id ) );
            ?>" onclick="return confirm('<?php 
            echo esc_attr( $this->label( 'Borrar?', 'Delete?' ) );
            ?>')" class="mp-delete-link"><?php 
            echo esc_html( $this->label( 'Papelera', 'Trash' ) );
            ?></a>
                            </div>
                        </div>
                        <?php 
        }
        wp_reset_postdata();
    } else {
        ?>
                    <div class="mp-empty-dashboard">
                        <div class="mp-empty-icon">
                            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <rect x="3" y="3" width="18" height="18" rx="4" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" stroke-dasharray="8 4"/>
                                <path d="M12 8V16M8 12H16" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            </svg>
                        </div>
                        <h3><?php 
        echo esc_html( $this->label( 'Aun no hay items creados', 'No items created yet' ) );
        ?></h3>
                        <p><?php 
        echo esc_html( $this->label( 'Crea una pieza desde cero o usa un demo para probar popups, notices y banners por shortcode.', 'Create an item from scratch or use a demo to test popups, notices and shortcode banners.' ) );
        ?></p>
                        <a href="<?php 
        echo esc_url( admin_url( 'post-new.php?post_type=elempilot_item' ) );
        ?>" class="button button-primary mp-btn-primary"><?php 
        echo esc_html( $this->label( 'Crear nuevo', 'Create new' ) );
        ?></a>
                    </div>
                    <?php 
    }
    ?>
            </div>
        <?php 
}
?>

        <?php 
if ( $active_tab === 'demos' ) {
    ?>
            <section class="mp-panel-header">
                <div>
                    <h2><?php 
    echo esc_html( $this->label( 'Catalogo de demos', 'Demo catalog' ) );
    ?></h2>
                    <p><?php 
    echo esc_html( $this->label( 'Empieza con popups listos o banners compactos 70/30 para adaptar rapidamente.', 'Start with ready-made popups or compact 70/30 banners you can adapt quickly.' ) );
    ?></p>
                </div>
            </section>

            <div class="mp-demo-grid">
                <?php 
    foreach ( $demo_catalog as $demo_key => $demo ) {
        ?>
                    <a class="mp-demo-card" href="<?php 
        echo esc_url( admin_url( 'post-new.php?post_type=elempilot_item&elempilot_demo=' . rawurlencode( $demo_key ) ) );
        ?>">
                        <iframe title="<?php 
        echo esc_attr( $demo['label'] );
        ?>" srcdoc="<?php 
        echo esc_attr( $this->demo_preview_srcdoc( $demo_key ) );
        ?>" loading="lazy"></iframe>
                        <span>
                            <strong><?php 
        echo esc_html( $demo['label'] );
        ?></strong>
                            <small><?php 
        echo esc_html( $demo['description'] );
        ?></small>
                        </span>
                        <b><?php 
        echo esc_html( $this->label( 'Usar demo', 'Use demo' ) );
        ?></b>
                    </a>
                <?php 
    }
    ?>
            </div>
        <?php 
}
?>

        <?php 
if ( $active_tab === 'settings' ) {
    ?>
            <section class="mp-panel-header">
                <div>
                    <h2><?php 
    echo esc_html( $this->label( 'Configuracion del plugin', 'Plugin settings' ) );
    ?></h2>
                    <p><?php 
    echo esc_html( $this->label( 'Define idioma del builder y ajustes globales que afectan el comportamiento publico.', 'Set the builder language and global settings that affect public behavior.' ) );
    ?></p>
                </div>
            </section>

            <form method="post" class="mp-settings-panel">
                <?php 
    wp_nonce_field( 'elempilot_save_settings', 'elempilot_settings_nonce' );
    ?>
                <label>
                    <span><?php 
    echo esc_html( $this->label( 'Idioma del plugin', 'Plugin language' ) );
    ?></span>
                    <select name="elempilot_plugin_language">
                        <option value="auto" <?php 
    selected( $this->get_plugin_language(), 'auto' );
    ?>><?php 
    echo esc_html( $this->label( 'Automatico segun WordPress', 'Automatic from WordPress' ) );
    ?></option>
                        <option value="es" <?php 
    selected( $this->get_plugin_language(), 'es' );
    ?>>Español</option>
                        <option value="en" <?php 
    selected( $this->get_plugin_language(), 'en' );
    ?>>English</option>
                    </select>
                </label>
                <?php 
    ?>
                <p class="mp-settings-desc"><?php 
    echo esc_html( $this->label( 'La visibilidad publica se evalua via AJAX para reducir problemas con cache de pagina.', 'Public visibility is evaluated via AJAX to reduce page-cache problems.' ) );
    ?></p>
                <button type="submit" class="button button-primary mp-btn-primary"><?php 
    echo esc_html( $this->label( 'Guardar configuracion', 'Save settings' ) );
    ?></button>
            </form>
        <?php 
}
?>

    </div>
</div>
