<?php defined('ABSPATH') or die('No script kiddies please!'); ?>


<div class="modal" id="ask_grouping_modal" style="display:none;">
    <div id="ask_grouping_modal_content">
        <?php wp_nonce_field('wpei-ask-grouping-nonce', 'ask_grouping_nonce'); ?>
        <input type="text" class="regular-text" id="ask_grouping_input" placeholder="لطفا عنوان محصول جهت ادغام را وارد کنید... " autofocus>

        <div class="modal-loading" id="ask_grouping_modal_loading" style="display: none;">
            <?php
            include(WPEI_ROOTDIR . 'admin/templates/commons/spinner-loader.php');
            ?>
        </div>
        <table class="modal-simple-table striped widefat wp-list-table" id="ask_grouping_table" style="display: none;">
            <thead>
                <th style="width: 10%;"><?= esc_attr__('Row', 'woo_products_extractor') ?></th>
                <th style="width: 17%;"><?= esc_attr__('Product Title', 'woo_products_extractor') ?></th>
                <th style="width: 17%;"><?= esc_attr__('Min Price', 'woo_products_extractor') ?></th>
                <th style="width: 17%;"><?= esc_attr__('Max Price', 'woo_products_extractor') ?></th>
                <th style="width: 17%;"><?= esc_attr__('Sites', 'woo_products_extractor') ?></th>
                <th style="width: 17%;"><?= esc_attr__('Group with this product', 'woo_products_extractor') ?></th>
                <th style="width: 5%;"></th>
            </thead>
            <tbody class="modal-body"></tbody>
        </table>
    </div>
</div>