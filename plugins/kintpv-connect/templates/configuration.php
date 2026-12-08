<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/*
Domain: kintpv-connect
Domain Path: ./languages
*/

/**
 * Vérifie si une case a cocher est cochée ou non
 *
 * @param Kintpv_Prefs $pref : Instance de la classe Kintpv_Prefs.
 * @param string       $name : Nom de la valeur   retrouver.
 *
 * @return string : 'checked' si la valeur est cochée, '' sinon.
 */
function conf_checked( &$pref, $name ) {
	if ( $pref->get_value( $name, 'checked' ) > 0 ) {
		return 'checked';
	} else {
		return '';
	}
}
?>
<link rel="stylesheet" href="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'css/style.min.css' ); ?>">

<style>
	#table-config_import td, #table-config_import th {border-top: 1px solid rgb(204, 204, 204); text-align: center;}
	#table-config_import td:first-child, #table-config_import th:first-child {text-align: left;}
	#table-config_import tbody tr:first-child td{border-top: 3px solid rgb(204, 204, 204);}
	.color_gradient1 td{background-color: #E3DBDB;}
	.color_gradient2 td{background-color: #FFE6D5;}
	.color_gradient3 td{background-color: #FFEEAA;}
	.color_gradient4 td{background-color: #E5FF80;}
	.color_gradient5 td{background-color: #CCFFAA;}
	.color_gradient6 td{background-color: #AFE9C6;}
	.color_gradient7 td{background-color: #AAEEFF;}
	.color_gradient8 td{background-color: #D7E3F4;}
	.color_gradient9 td{background-color: #D7D7F4;}
	.color_gradient10 td{background-color: #F6D5FF;}
	.color_gradient11 td{background-color: #E3DBE2;}
	.color_gradient0 td{background-color: #FFD5D5;}

	#col-left { box-sizing: border-box; -moz-box-sizing: border-box; -webkit-box-sizing: border-box; padding-right: 15px;}

	.hidden {display: none !important;}

	/* --- DEBUT Gestion btn-tab --- */

	/* Style par défaut du bouton d'onglet */
	.btn-tab {
		background-color: none !important;
		padding: 10px 20px;
		width: max-content;
		border: none !important;
		border-bottom: 2px solid #749fc7 !important;
	}

	/* Définition du curseur au survol du bouton */
	.btn-tab:hover {
		cursor: pointer;
	}

	/* Style du bouton lorsque la classe 'active' y est également associée*/
	.btn-tab.active {
		border-bottom: 3px solid #0d72cf !important;
		background-color: #0d72cf33;
	}

	/* --- DEBUT Gestion class W-50 --- */

	/* Par défaut : affiche l'élément avec une taille à 50% */
	.w-50 {
		width: 49.5%;
		margin: 0px 0px;
	}

	/* Entre 780 et 1400px de large : Affichage sur toute la largeur */
	@media only screen and (max-width: 1400px) {
		.w-50 {
			width: 100%;
			margin: 2px 0px;
		}
	}

	/* Entre 450 et 780px de large : Affichage normal de 50% */
	@media only screen and (max-width: 780px) {
		.w-50 {
			width: 49.5%;
			margin: 0px 0px;
		}
	}

	/* Entre 0 et 450px de large : Affichage sur toute la largeur */
	@media only screen and (max-width: 450px) {
		.w-50 {
			width: 100%;
			margin: 2px 0px;
		}
	}

	/* --- FIN Gestion class W-50 --- */
</style>
<div id="poststuff">
	<h1>KinTPV WooConnect V8 - <?php echo esc_html( KINTPV_CONNECT_V8_VERSION ); ?> </h1>

    <?php
        if (true === $maintenance_mode_active) {
            include "maintenance_alert.php";
        }
    ?>

    <?php include 'navbar.html'; ?>

    <section class="tab" group="main" id="general">
        <?php $nonce = wp_create_nonce( 'kintpvconnect_2389' ); ?>
        <form name="form_kintpv" action="?page=kintpvconnect&_wpnonce=<?php echo esc_attr( $nonce ); ?>" method="post">

        <div class="wp-clearfix">
            <div id="col-left">
                <div class="postbox-container">
                    <?php
                    if ( '' !== $message_erreur ) {
                        ?>
                    <div id="setting-error-apiuser" class="notice-warning settings-error notice"> 
                        <p>
                            <strong><span style="display: block; margin: 0.5em 0.5em 0 0; clear: both;"><?php echo esc_html( $message_erreur ); ?></span>
                            </strong>
                        </p>
                    </div>
                        <?php
                    }
                    ?>

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'WooCommerce API Key', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <p>
                                    <label for="ident_key"><?php esc_attr_e( 'Key', 'kintpv-connect' ); ?> : </label>
                                    <input type="password" id="ident_key" name="ident_key" value="">
                                </p><p>
                                    <label for="ident_secure"><?php esc_attr_e( 'Secure', 'kintpv-connect' ); ?> : </label>
                                    <input type="password" id="ident_secure" name="ident_secure" value="">
                                </p>
                            </div>
                        </div>
                    </div>

                    <?php
                    if ( true === $cle_api ) {
                        ?>
                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Automatic publication', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <label for="etat_creation"><?php esc_attr_e( 'State at creation', 'kintpv-connect' ); ?> : </label>
                                <select name="etat_creation" id="etat_creation">
                                    <option value="publish" 
                                    <?php if ( $this->prefs_etat_creation->get_value( 1, 'etat' ) === 'publish' ) { ?>
                                        selected
                                    <?php } ?> >
                                        <?php esc_attr_e( 'Published', 'kintpv-connect' ); ?>
                                    </option>

                                    <option value="pending"
                                    <?php if ( $this->prefs_etat_creation->get_value( 1, 'etat' ) === 'pending' ) { ?>
                                        selected
                                    <?php } ?> >
                                        <?php esc_attr_e( 'Waiting for validation', 'kintpv-connect' ); ?>

                                    </option>

                                    <option value="draft"
                                    <?php if ( $this->prefs_etat_creation->get_value( 1, 'etat' ) === 'draft' ) { ?>
                                        selected
                                    <?php } ?> >
                                        <?php esc_attr_e( 'Draft', 'kintpv-connect' ); ?>
                                    </option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Gestion produit hors stock -->
                    <div class="postbox">
                        <h2>
                            <?php esc_attr_e( 'No stock Products', 'kintpv-connect' ); ?>
                        </h2>

                        <div class="misc-pub-section misc-pub">
                            <input type="checkbox" id="nostock_virtual" name="nostock_virtual" 
                            <?php
                            if ( true === $nostock_is_virtual ) {
                                echo 'checked';}
                            ?>
                            >
                            <label for="nostock_virtual"><?php esc_attr_e( 'No stock products are virtual', 'kintpv-connect' ); ?></label>
                        </div>
                    </div>
                    <!-- \\Gestion produit hors stock -->

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2><span><?php esc_attr_e( 'Taxes link', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <!-- DEBUT Section boutons onglets -->
                                <section style="margin-bottom: 1em">
                                    <button type="button" class="btn-tab active w-50" tab_section="tax_link" tab="import" onclick="toggleTaxLinkTab('import');">
                                        <!--Import produits-->
                                        <?php echo esc_attr_e( 'Products import', 'kintpv-connect' ); ?>
                                    </button>

                                    <button type="button" class="btn-tab w-50" tab_section="tax_link" tab="orders" onclick="toggleTaxLinkTab('orders');">
                                        <!-- Taxes commandes -->
                                        <?php echo esc_attr_e( 'Orders return', 'kintpv-connect' ); ?>
                                    </button>
                                </section>
                                <!-- FIN Section boutons onglets -->

                                <section class="section_tax_link" tab="import">
                                    <p>
                                        <?php
                                            echo esc_attr_e(
                                                'Associate each Kintpv tax to WooCommerce class and VAT rate for products import',
                                                'kintpv-connect'
                                            );
                                        ?>
                                    </p>

                                    <table class="wp-list-table widefat fixed striped posts">
                                        <thead>
                                            <tr>
                                                <th width="5%">ID</th>
                                                <th width="15%">KinTPV</th>
                                                <th width="40%"><?php esc_attr_e( 'VAT Class', 'kintpv-connect' ); ?></th>
                                                <th width="40%"><?php esc_attr_e( 'VAT Rate', 'kintpv-connect' ); ?></th>
                                            </tr>
                                        </thead>
                                    </table>

                                    <section style="max-height: 40em !important; overflow-y: auto !important; display: block;">
                                        <table class="wp-list-table widefat striped posts" style="border-top: none; width: 100%;">
                                            <tbody>
                                                <?php
                                                $taxes      = $this->prefs_taxe->get_liste();
                                                $wc_taxes   = $this->get_wc_taxes();
                                                $wc_classes = $this->get_wc_classes();
                                                if ( ! empty( $taxes ) ) {
                                                    foreach ( $taxes as $t ) {
                                                        ?>
                                                <tr>
                                                    <td width="7%"><?php echo esc_attr( $t->id ); ?></td>
                                                    <td width="13%" style="padding-left: 1em;"><?php echo esc_attr( $t->taux ); ?></td>
                                                    <td width="40%">
                                                        <select name="classe_<?php echo esc_attr( $t->id ); ?>">
                                                            <option value="0"><?php esc_attr_e( 'Choose class', 'kintpv-connect' ); ?></option>
                                                            <?php
                                                            foreach ( $wc_classes as $wcc ) {
                                                                ?>
                                                            <option value="<?php echo esc_attr( $wcc->slug ); ?>" 
                                                                                    <?php
                                                                                    if ( esc_attr( (string) $wcc->slug ) === esc_attr( (string) $t->wc_idc ) ) {
                                                                                            echo 'selected';
                                                                                    }
                                                                                    ?>
                                                                ><?php echo esc_attr( $wcc->name ); ?></option>
                                                                <?php
                                                            }
                                                            ?>
                                                        </select>
                                                    </td>

                                                    <td width="40%">
                                                        <select name="taxe_<?php echo esc_attr( $t->id ); ?>">
                                                            <option value="0"><?php esc_attr_e( 'Choose rate', 'kintpv-connect' ); ?></option>
                                                                            <?php
                                                                            foreach ( $wc_taxes as $wct ) {
                                                                                ?>
                                                            <option value="<?php echo esc_attr( $wct->id ); ?>" 
                                                                                    <?php
                                                                                    if ( esc_attr( (int) $wct->id ) === esc_attr( (int) $t->wc_id ) ) {
                                                                                            echo 'selected';
                                                                                    }
                                                                                    ?>
                                                                >
                                                                                <?php
                                                                                echo esc_attr( $wct->name ) . ' ('
                                                                                . esc_attr( $wct->rate ) . ')';
                                                                                ?>
                                                                </option>
                                                                                <?php
                                                                            }
                                                                            ?>
                                                        </select>
                                                    </td>
                                                </tr>
                                                                <?php
                                                    }
                                                }
                                                ?>
                                            </tbody>
                                        </table>
                                    </section>
                                </section>

                                <section class="section_tax_link" tab="orders" hidden>
                                    <p>
                                        <?php
                                        echo esc_attr_e(
                                            'Associate WooCommerce taxes from orders to KinTPV taxes',
                                            'kintpv-connect'
                                        );
                                        ?>
                                    </p>

                                    <table class="wp-list-table widefat fixed striped posts">
                                        <thead>
                                            <tr>
                                                <th width="5%">ID</th>
                                                <th width="45%"><?php esc_attr_e( 'VAT Rate', 'kintpv-connect' ); ?></th>
                                                <th width="50%" style="text-align: center;">
                                                    <?php esc_attr_e( ' KinTPV Rate ', 'kintpv-connect' ); ?>

                                                </th>
                                            </tr>
                                        </thead>
                                    </table>

                                    <section style="max-height: 40em !important; overflow-y: auto !important; display: block;">
                                        <table class="wp-list-table widefat striped posts" style="border-top: none">
                                            <tbody>
                                                <?php
                                                    $taxes_kin = $this->prefs_taxe->get_liste();
                                                    $wc_taxes  = $this->get_wc_taxes();
                                                    $w_classes = $this->get_wc_classes();

                                                foreach ( $wc_taxes as $w_taxe ) {
                                                    ?>
                                                    <?php $kin_taxe_cmd_pref = $this->prefs_taxe_cmd->get_value( $w_taxe->id, 'kin_id' ); ?>
                                                    <tr>
                                                        <td width="5%"> <?php echo esc_attr( $w_taxe->id ); ?></td>
                                                        <td width="45%"> <?php echo esc_attr( $w_taxe->name ); ?> (<?php echo esc_attr( $w_taxe->rate ); ?>) </td>
                                                        <td width="50%" style="text-align: center;">
                                                            <select name="taxe_cmd_<?php echo esc_attr( $w_taxe->id ); ?>">
                                                                <option value="0"><?php echo esc_attr_e( 'Choose rate', 'kintpv-connect' ); ?></option>

                                                                <?php foreach ( $taxes_kin as $taxe_kin ) { ?>
                                                                    <option value="<?php echo esc_attr( $taxe_kin->id ); ?>"
                                                                    <?php
                                                                    if ( (int) $taxe_kin->id === (int) $kin_taxe_cmd_pref ) {
                                                                        echo 'selected';}
                                                                    ?>
                                                                    >
                                                                        <?php echo esc_attr( $taxe_kin->taux ); ?> (<?php echo esc_attr_e( 'KinTPV ID', 'kintpv-connect' ); ?> : <?php echo esc_attr( $taxe_kin->id ); ?>)
                                                                    </option>
                                                                <?php } ?>
                                                            </select>
                                                        </td>
                                                    </tr>
                                                <?php } ?>
                                            </tbody>
                                        </table>
                                    </section>
                                </section>
                            </div>
                        </div>
                    </div>

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Carriers link', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <table class="wp-list-table widefat fixed striped posts">
                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>WooCommerce</th>
                                            <th>KinTPV</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                            $wc_transporteurs = $this->shipping_list();
                                        $kintpv_transporteurs = $this->prefs_transporteur->get_liste();
                                        foreach ( $wc_transporteurs as $z ) {
                                            if ( count( $z['methods'] ) > 0 ) {
                                                echo '<tr style="background-color : #ddf"><td colspan="3">Zone #' . esc_attr( $z['id_zone'] ) . ' - <strong>' . esc_attr( $z['nom'] ) . '</strong></td></tr>';
                                                foreach ( $z['methods'] as $t ) {
                                                    $id_link = $this->link_transporteurs->get_value( $t->id, 'id_kintpv' );
                                                    ?>
                                        <tr>
                                            <td><?php echo esc_attr( $t->id ); ?></td>
                                            <td><?php echo esc_attr( $t->title ); ?></td>
                                            <td>
                                                <select name="transporteur_<?php echo esc_attr( $t->id ); ?>">
                                                    <option value="0"><?php esc_attr_e( 'Choose carrier', 'kintpv-connect' ); ?></option>
                                                                    <?php
                                                                    if ( ! empty( $kintpv_transporteurs ) ) {
                                                                        foreach ( $kintpv_transporteurs as $ktpv_transport ) {
                                                                            echo '<option value="' . esc_attr( $ktpv_transport->id ) . '" ' . ( (int) $id_link === (int) $ktpv_transport->id ? 'selected' : '' ) . '>' . esc_attr( $ktpv_transport->nom ) . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                </select>
                                            </td>
                                        </tr>
                                                        <?php
                                                }
                                            }
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Checkout methods', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <table class="wp-list-table widefat fixed striped posts">
                                    <thead>
                                        <tr>
                                            <th>WooCommerce</th>
                                            <th>KinTPV</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                            $wc_payments = $this->payment_list();
                                        $kintpv_payments = $this->prefs_reglement->get_liste();

                                        /**
                                         * Compares two objects based on their 'nom' property.
                                         *
                                         * @param object $a First object to compare.
                                         * @param object $b Second object to compare.
                                         *
                                         * @return int -1 if $a is less than $b, 1 if $a is greater than $b, 0 if they are equal.
                                         */
                                        function cmp( $a, $b ) {
                                            $key = 'nom';
                                            if ( $a->$key < $b->$key ) {
                                                return -1;
                                            } elseif ( $a->$key > $b->$key ) {
                                                return 1;
                                            }
                                            return 0;
                                        }

                                        if ( $kintpv_payments ) {
                                            usort( $kintpv_payments, 'cmp' );
                                        }
                                        foreach ( $wc_payments as $p ) {
                                            $id_link = $this->link_reglements->get_value( $p->id, 'id_kintpv' );
                                            ?>
                                        <tr>
                                            <td><?php echo esc_attr( $p->title ); ?></td>
                                            <td>
                                                <select name="payments_<?php echo esc_attr( $p->id ); ?>">
                                                    <option value="0"><?php esc_attr_e( 'Choose checkout method', 'kintpv-connect' ); ?></option>
                                                                    <?php
                                                                    if ( ! empty( $kintpv_payments ) ) {
                                                                        foreach ( $kintpv_payments as $r ) {
                                                                            echo '<option value="' . esc_attr( $r->id ) . '" ' . ( (int) $id_link === (int) $r->id ? 'selected' : '' ) . '>' . esc_attr( $r->nom ) . '</option>';
                                                                        }
                                                                    }
                                                                    ?>
                                                </select>
                                            </td>
                                        </tr>
                                                        <?php
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Box gestion états web validés -->
                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2>
                                <?php esc_attr_e( 'Order states', 'kintpv-connect' ); ?>
                            </h2>

                            <div class="misc-pub-section misc-pub-post-status">
                                <table class="wp-list-table widefat fixed striped posts">
                                    <thead>
                                        <tr>
                                            <th><?php esc_attr_e( 'WooCommerce state', 'kintpv-connect' ); ?></th>
                                            <th><?php esc_attr_e( 'Order is "validated" in KinTPV', 'kintpv-connect' ); ?></th>
                                        </tr>
                                    </thead>

                                    <tbody>
                                        <?php if ( isset( $array_order_states ) ) { ?>
                                            <?php foreach ( $array_order_states as $key => $order_state ) { ?>
                                                <tr>
                                                    <td>
                                                        <?php echo esc_attr( $order_state ); ?>
                                                    </td>

                                                    <td>	
                                                        <center>
                                                            <input type="checkbox" name="order_state_<?php echo esc_attr( $key ); ?>"

                                                            <?php
                                                            if ( ! $this->prefs_etat_commande->get( $key ) ) {
                                                                if ( true === $array_default_order_states[ $key ] ) {
                                                                    echo 'checked';
                                                                }
                                                            } else {
                                                                if ( $this->prefs_etat_commande->get( $key )->checked ) {
                                                                    echo 'checked';
                                                                }
                                                            }
                                                            ?>
                                                            >
                                                        </center>
                                                    </td>
                                                </tr>
                                            <?php } ?>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                    <!-- //Box gestion états web validés -->

                    <!-- Box gestion commandes ignorées -->
                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle">
                                <span>
                                    <?php esc_attr_e( 'Completed orders', 'kintpv-connect' ); ?>
                                </span>
                            </h2>

                            <div class="misc-pub-section misc-pub-post-status">
                                <input type="checkbox" name="ignore_completed_orders" id="checkbox_ignore_completed"
                                <?php
                                if ( $this->prefs_ignore_completed->get( 'ignore_completed' )->value === 'on' ) {
                                    echo 'checked';}
                                ?>
                                >

                                <label for="checkbox_ignore_completed">
                                    <?php esc_attr_e( 'Ignore completed orders', 'kintpv-connect' ); ?>

                                </label>


                                <br><br>
                                <small>
                                    <span class="dashicons dashicons-info-outline" style="font-size: 1.5em;"></span>
                                    <?php esc_attr_e( 'If checked, the orders with the status "Completed" on WooCommerce will not by synced with KinTPV.', 'kintpv-connect' ); ?>
                                </small>
                            </div>
                        </div>
                    </div>
                    <!-- \Box gestion commandes ignorées -->

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Orders returning to KinPTV', 'kintpv-connect' ); ?></span></h2>

                            <div class="misc-pub-section misc-pub-post-status">
                                <label><?php esc_attr_e( 'Quantity send', 'kintpv-connect' ); ?></label>
                                                            <input type="number" min="1" value="<?php echo esc_attr( $nb_orders_by_sync ); ?>" name="orders_by_sync">
                                <br>
                                <small>
                                    <span class="dashicons dashicons-info-outline" style="font-size: 1.5em;"></span>
                                    <?php esc_attr_e( 'Quantity of orders to return to KinTPV for each synchronisation', 'kintpv-connect' ); ?>.
                                </small>
                            </div>
                        </div>
                    </div>

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2><span>XML</span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <?php
                                if ( $xml_en_cours ) {
                                    ?>
                                    <p>
                                        <label for="cb_deboguage"><?php esc_attr_e( 'In progress', 'kintpv-connect' ); ?> : </label>

                                        <a href="<?php echo esc_html( $xml_en_cours['path'] ) . '/' . esc_html( $xml_en_cours['file'] ); ?>" target="_blank">
                                            <?php echo esc_html( $xml_en_cours['file'] ); ?>
                                        </a>
                                    </p>
                                    <?php
                                }

                                if ( $xml_termines ) {
                                    rsort( $xml_termines );
                                    ?>
                                <p>
                                <label for="xml_termines"><?php esc_attr_e( 'Done', 'kintpv-connect' ); ?> : </label>
                                <select id="xml_termines" name="xml_termines">
                                    <?php
                                    foreach ( $xml_termines as $f ) {
                                        echo '<option value="' . esc_attr( $f['path'] ) . '/' . esc_attr( $f['file'] ) . '">' . esc_attr( $f['file'] ) . '</option>';
                                    }
                                    ?>
                                </select>
                                <input name="open_termines" class="button" type="button" value="Ouvrir" onclick="OuvrirXML('xml_termines');">
                                </p>
                                        <?php
                                }

                                if ( $xml_abandonnes ) {
                                    rsort( $xml_abandonnes )
                                    ?>
                                <p>
                                <label for="xml_abandonnes"><?php esc_attr_e( 'Abandonned', 'kintpv-connect' ); ?> : </label>
                                <select id="xml_abandonnes" name="xml_abandonnes">
                                    <?php
                                    foreach ( $xml_abandonnes as $f ) {
                                        echo '<option value="' . esc_attr( $f['path'] ) . '/' . esc_attr( $f['file'] ) . '">' . esc_attr( $f['file'] ) . '</option>';
                                    }
                                    ?>
                                </select>
                                <input name="open_termines" class="button" type="button" value="Ouvrir" onclick="OuvrirXML('xml_abandonnes');">

                                </p>
                                        <?php
                                }
                                ?>

                                <script type="text/javascript">
                                    function OuvrirXML(idselect)
                                    {
                                        window.open(jQuery("#"+idselect).val());
                                    }
                                </script>
                            </div>
                        </div>
                    </div>

                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Debugging', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <label for="cb_deboguage"><?php esc_attr_e( 'Barcode', 'kintpv-connect' ); ?> : </label>
                                <input type="text" name="cb" id="cb_deboguage" value="" >
                                <button type="button" id="bt-deug-cb" class="button tagadd">Ok</button>
                                <?php
                                if ( isset( $_GET['debugcb'] ) ) {
                                    ?>
                                <label><?php esc_attr_e( 'Return', 'kintpv-connect' ); ?></label>
                                <div style="width: 100%; overflow-x: scroll">
                                <pre>
                                    <?php echo esc_attr( $this->get_product( wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['debugcb'] ) ) ) ) ); ?>
                                </pre>
                                </div>
                                    <?php
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                        <?php
                    }
                    ?>
                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Logs', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <a class="button" href="<?php echo esc_attr( $fichier_log ); ?>" target="_blank"><?php esc_attr_e( 'Open logs file', 'kintpv-connect' ); ?></a>
                            </div>

                            <div class="misc-pub-section misc-pub-post-status">
                                <?php esc_attr_e( 'Logfile Size : ', 'kintpv-connect' ); ?> <?php echo esc_attr( $taille_log ); ?>
                                <a type="button" href="javascript:;" onclick="deleteLogs()">
                                    <?php esc_attr_e( 'Clear logs file', 'kintpv-connect' ); ?>
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php
            if ( true === $cle_api ) {
                ?>
            <div id="col-right">
                <div class="postbox-container">
                    <div class="meta-box-sortables ui-sortable">
                        <div class="postbox">
                            <h2 class="hndle ui-sortable-handle"><span><?php esc_attr_e( 'Import configuration', 'kintpv-connect' ); ?></span></h2>
                            <div class="misc-pub-section misc-pub-post-status">
                                <table class="wp-list-table widefat fixed striped posts" id="table-config_import">
                                    <thead>
                                        <tr>
                                            <th><?php esc_attr_e( 'Fields', 'kintpv-connect' ); ?></th>
                                            <th><?php esc_attr_e( 'Imported at creation', 'kintpv-connect' ); ?></th>
                                            <th><?php esc_attr_e( 'Imported at update', 'kintpv-connect' ); ?></th>
                                        </tr>
                                    </thead>
                                    <thead class="color_gradient0">
                                        <tr>
                                            <?php
                                                $check_crea  = ( $this->prefs_generales->get_value( 'autoriser_crea', 'checked' ) > 0 ) ? 'checked' : '';
                                                $check_modif = ( $this->prefs_generales->get_value( 'autoriser_modif', 'checked' ) > 0 ) ? 'checked' : '';
                                            ?>
                                            <td><?php esc_attr_e( 'Allow Creation / Edition', 'kintpv-connect' ); ?></td>
                                            <td>
                                                <input type="checkbox" onchange="javascript:checkAutorisation(this, 'crea')" name="autoriser_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'autoriser_crea' ) ); ?>>
                                                <br />
                                                <a href="javascript:checkAll('crea');" id="checkAll_crea" 
                                                <?php
                                                if ( ! $check_crea ) {
                                                    echo 'class="hidden"';
                                                }
                                                ?>
                ><?php esc_attr_e( 'Check / Uncheck all', 'kintpv-connect' ); ?></a>
                                            </td>
                                            <td>
                                                <input type="checkbox" onchange="javascript:checkAutorisation(this, 'modif')" name="autoriser_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'autoriser_modif' ) ); ?>>
                                                <br />
                                                <a href="javascript:checkAll('modif');" id="checkAll_modif" 
                                                <?php
                                                if ( ! $check_modif ) {
                                                    echo 'class="hidden"';
                                                }
                                                ?>
                ><?php esc_attr_e( 'Check / Uncheck all', 'kintpv-connect' ); ?></a>
                                            </td>
                                        </tr>
                                    </thead>
                                    <tbody class="color_gradient1">
                                        <tr>
                                            <td><?php esc_attr_e( 'Product name', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="nom_produit_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'nom_produit_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="nom_produit_modif" value="1"  <?php echo esc_attr( conf_checked( $this->prefs_generales, 'nom_produit_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient2">
                                        <tr>
                                            <td><?php esc_attr_e( 'Permalink (Simplified URL)', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="url_simpl_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'url_simpl_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="url_simpl_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'url_simpl_modif' ) ); ?>></td>
                                        </tr>

                                        <tr>
                                            <td><?php esc_attr_e( 'KinTPV MetaKeyword for product tags', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="metakeyword_tags_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'metakeyword_tags_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="metakeyword_tags_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'metakeyword_tags_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient3">
                                        <tr>
                                            <td><?php esc_attr_e( 'Price', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="prix_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'prix_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="prix_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'prix_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Taxes', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="taxes_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'taxes_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="taxes_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'taxes_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient4">
                                        <tr>
                                            <td><?php esc_attr_e( 'Weight', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="poids_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'poids_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="poids_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'poids_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Short descritpion', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="desc_courte_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'desc_courte_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="desc_courte_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'desc_courte_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Description', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="description_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'description_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="description_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'description_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient5">
                                        <tr>
                                            <td><?php esc_attr_e( 'Stock (product and variations)', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="stock_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'stock_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="stock_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'stock_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient6">
                                        <tr>
                                            <td><?php esc_attr_e( 'Variations (to import product variations, check this option)', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="decli_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'decli_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="decli_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'decli_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Variation price', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="prix_decli_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'prix_decli_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="prix_decli_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'prix_decli_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Variation weight', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="poids_decli_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'poids_decli_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="poids_decli_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'poids_decli_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient7">
                                        <tr>
                                            <td><?php esc_attr_e( 'Promotional prices', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="promos_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'promos_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="promos_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'promos_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient8">
                                        <tr>
                                            <td><?php esc_attr_e( 'Possible to order if out of stock', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="cde_rupture_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'cde_rupture_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="cde_rupture_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'cde_rupture_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                    <tbody class="color_gradient9">
                                        <tr>
                                            <td><?php esc_attr_e( 'Categories', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="categorie_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'categorie_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="categorie_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'categorie_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Category name', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="nom_categorie_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'nom_categorie_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="nom_categorie_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'nom_categorie_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Category descritpion', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="desc_categorie_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'desc_categorie_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="desc_categorie_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'desc_categorie_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Category order position', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="pos_categorie_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'pos_categorie_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="pos_categorie_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'pos_categorie_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Product position in the category', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="pos_prod_categorie_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'pos_prod_categorie_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="pos_prod_categorie_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'pos_prod_categorie_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>

                                    <tbody class="color_gradient10">
                                        <?php for ( $i = 1; $i < 13; $i++ ) { ?>
                                            <tr>
                                                <td>
                                                    <?php
                                                    if ( $this->prefs_criteres_kintpv->get( "CRITERE_{$i}" ) ) {
                                                        echo esc_attr_e( 'Criteria', 'kintpv-connect' ) . ' ' . esc_html( $i ) . ' "' . esc_html( $this->prefs_criteres_kintpv->get( "CRITERE_{$i}" )->name ) . '"';
                                                    } else {
                                                        echo esc_attr_e( 'Criteria', 'kintpv-connect' ) . esc_html( $i );
                                                    }
                                                    ?>
                                                </td>
                                                    <td><input type="checkbox" class="crea 
                                                    <?php
                                                    if ( ! $check_crea ) {
                                                        echo 'hidden';
                                                    }

                                                    ?>
                                                    " name="crit<?php echo esc_attr( $i ); ?>_crea" value="<?php echo esc_attr( $i ); ?>" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'crit' . esc_attr( $i ) . '_crea' ) ); ?>></td>
                                                        <td><input type="checkbox" class="modif 
                                                        <?php
                                                        if ( ! $check_modif ) {
                                                            echo 'hidden';
                                                        }
                                                        ?>
                                                    " name="crit<?php echo esc_attr( $i ); ?>_modif" value="<?php echo esc_attr( $i ); ?>" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'crit' . esc_attr( $i ) . '_modif' ) ); ?>></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>

                                    <tbody class="color_gradient11">
                                        <tr>
                                            <td><?php esc_attr_e( 'Product images (Attention : If you have uploaded product images directly in WooCommerce, it will be deleted at the next update from KinPTV', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="img_prod_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'img_prod_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="img_prod_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'img_prod_modif' ) ); ?>></td>
                                        </tr>
                                        <tr>
                                            <td><?php esc_attr_e( 'Category images (Attention : If you have uploaded product images directly in WooCommerce, it will be deleted at the next update from KinPTV', 'kintpv-connect' ); ?></td>
                                            <td><input type="checkbox" class="crea 
                                            <?php
                                            if ( ! $check_crea ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="img_cat_crea" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'img_cat_crea' ) ); ?>></td>
                                            <td><input type="checkbox" class="modif 
                                            <?php
                                            if ( ! $check_modif ) {
                                                echo 'hidden';
                                            }
                                            ?>
                " name="img_cat_modif" value="1" <?php echo esc_attr( conf_checked( $this->prefs_generales, 'img_cat_modif' ) ); ?>></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
                <?php
            }
            ?>
        </div>
        <input name="save" class="button-primary woocommerce-save-button" type="submit" value="<?php esc_html_e( 'Save changes', 'kintpv-connect' ); ?>">
        </form>
    </section>

    <section class="tab" group="main" id="admin" hidden>
        <h1>Page admin</h1>

        <?php include "admin_tab.php" ?>
    </section>
</div>

<script type="text/javascript">
	function checkAll(type)
	{
		var cptchecked = 0;
		var cptunchecked = 0;
		var nb = jQuery("input."+type).length;
		jQuery("input."+type).each(function() {
			if(jQuery(this).is(':checked'))cptchecked++;
			else cptunchecked++;
		});

		if(cptchecked > cptunchecked) jQuery("input."+type).prop('checked', false);
		else jQuery("input."+type).prop('checked', true);
	}

	jQuery("#bt-deug-cb").click(function() {
		document.location.href="admin.php?page=kintpv-connect&debugcb="+jQuery("#cb_deboguage").val();
	});

	function checkAutorisation(chk, type)
	{
		jQuery("input."+type).each(function() {
			if (chk.checked == false) {
				jQuery(this).addClass('hidden');
				jQuery('#checkAll_'+type).addClass('hidden');
			} else {
				jQuery(this).removeClass('hidden');
				jQuery('#checkAll_'+type).removeClass('hidden');
			}
		});
	}

	function deleteLogs()
	{
		jQuery.ajax({
			url: "<?php echo esc_attr( $json_path ); ?>/wp-json/kintpvconnect/delete_logs",
			method: "GET",
			success: function(response) {
				if (response == true) {
					document.location.reload();	
				} else {
					alert("Erreur lors du vidage du fichier de logs");
				}
			}
		});
	}

	function toggleTaxLinkTab(tab)
	{
		document.querySelector('.section_tax_link[tab="' + tab +'"]').hidden = false;
		document.querySelector('.section_tax_link:not([tab="' + tab +'"])').hidden = true;
		document.querySelector('.btn-tab[tab_section="tax_link"][tab="' + tab + '"]').classList.add('active');
		document.querySelector('.btn-tab[tab_section="tax_link"]:not([tab="' + tab + '"])').classList.remove('active');
	}
</script>

<script type="text/javascript" src="<?php echo esc_url( plugin_dir_url( __FILE__ ) . 'js/navbar.js' ); ?>">
