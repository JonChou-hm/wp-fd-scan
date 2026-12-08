<div class="wrap">
    <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
    <!--<form method="post" action="options.php">-->
    <?php
        $active_tab = sanitize_text_field($_GET['tab']) !== null ? sanitize_text_field($_GET['tab']) : 'module_configuration';
    ?>
    <h2 class="nav-tab-wrapper">
        <a
            href="?page=cvirtuose_admin&tab=module_configuration"
            class="nav-tab <?php echo $active_tab == 'module_configuration' ? 'nav-tab-active' : ''; ?>"
        >
            Configuration du module
        </a>
        <a
            href="?page=cvirtuose_admin&tab=manual_sycnhronization"
            class="nav-tab  <?php echo $active_tab == 'manual_sycnhronization' ? 'nav-tab-active' : ''; ?>"
        >
            Sycnhronisation manuelle
        </a>
    </h2>
    <?php
        if($active_tab == 'module_configuration') {
    ?>
        <form method="post" action="options.php">
            <?php
                settings_fields('cvirtuose_group');
                do_settings_sections('cvirtuose_page1');
                echo "<hr>";
                do_settings_sections('cvirtuose_page2');
                submit_button("Enregistrer");
            ?>
        </form>
    <?php }
        if($active_tab == 'manual_sycnhronization') {
    ?>
        <form method="post" action="<?php echo admin_url( 'admin-post.php' ); ?>">
            <input type="hidden" name="action" value="fetch_job_offers">
            <p>
                Il peut arriver que la tâche automatique ne fonctionne pas. Personne n'est infaillible ! Nous vous
                mettons à disposition ce super, que dis-je, ce magnifique bouton de synchronisation manuelle qui va
                vous permettre de lancer la synchronisation des offres d'emploi.
            </p>
            <?php
                echo "<hr>";
                submit_button("Lancer la synchronisation manuelle");
            ?>
        </form>

    <?php } ?>
</div>