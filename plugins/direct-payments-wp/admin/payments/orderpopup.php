<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="tumaz-direct-container">

<div class='wrap'>
    <div class="tablenav bottom">

        <div class="alignleft actions bulkactions"></div>
        <div class="alignleft actions"></div>

        <div class='tablenav-pages'>

            <span class="displaying-num">items <?php echo wp_kses_post(digages_get_status_link('any', $current_status, $all_entries_count, ''));?></span>

            <span class='pagination-links'>
                <?php if ($current_page > 1) : ?>

                    <a href="<?php echo esc_url(add_query_arg('paged', $current_page - 1)); ?>">
                        <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&lsaquo;</span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('paged', 1)); ?>">
                        <span class="tablenav-pages-navspan button digagespagea" aria-hidden="true">&laquo;</span>
                    </a>
                <?php else : ?> 
                        <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span> 
                        
                        <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span>
                        
                <?php endif; ?>

                <?php echo esc_html($current_page); ?> of <?php echo esc_html($total_pages); ?>

                <?php if ($current_page < $total_pages) : ?>

                    <a href="<?php echo esc_url(add_query_arg('paged', $current_page + 1)); ?>">
                        <span class="next-page button digagespagea" aria-hidden="true">&rsaquo;</span>
                    </a>
                    <a href="<?php echo esc_url(add_query_arg('paged', $total_pages)); ?>">
                        <span class="last-page button digagespagea" aria-hidden="true">&raquo;</span>
                    </a>
                <?php else : ?> 
                        <span class="next-page button disabled" aria-hidden="true">&rsaquo;</span> 
 
                        <span class="last-page button disabled" aria-hidden="true">&raquo;</span> 
                <?php endif; ?>
            </span>

        </div>

        <br class="clear" />
    </div>
</div>

<div class="tumaz-direct-container">
    <div class="modal fade" id="digagesrecordDetailsModal" tabindex="-1" aria-labelledby="digagesrecordDetailsModalLabel" aria-hidden="true" style="background-color: rgba(0, 0, 0, 0.4);;border-color: transparent;border-radius: 0px !important;height: 100vh;">

        <div class="modal-dialog modal-dialog-centered tumaz_details_pop">
            <div class="modal-content">

                <div class="modal-headerx modhe">
                    <div class="container text-center">
                        <div class="rowt">
                            <div class="colt-6 text-start mtttp">
                                <span class="xcsse" id="staticBackdropLabel"><?php echo esc_html__('Payment Details', 'direct-payments-wp'); ?></span>
                            </div>
                            <div class="colt-5 text-end mtttp text-capitalize">
                                <div id="recordDetailsStatus"></div> 
                            </div>
                            <div class="colt-1t xcs">
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="modal-body">
                    <!-- <div id="orderDetails"></div> -->
                    <div id="recordDetailsContent"></div> 
                </div>

                <div class="tumafontbtm"></div>

                <div class="modal-footer">
                    <div class="tumaz_des_foot">
                        <span class="tumaz_makas"><?php echo esc_html__('Make payment as', 'direct-payments-wp'); ?><span class="d-sm-none"><br/><br/></span></span>
                        <span>
                            <button type="button" class="modcnn2" id="confirmButton">
                                <i class="bi bi-check"></i> <?php echo esc_html__('Confirmed', 'direct-payments-wp'); ?>
                            </button>
                        </span>
                        <span>
                            <button type="button" class="modcnl2" id="cancelButton">
                                <i class="bi bi-x"></i> <?php echo esc_html__('Cancelled', 'direct-payments-wp'); ?>
                            </button>
                        </span>
                        <span class="tumazz_closse2 d-sm-none" data-bs-dismiss="modal" aria-label="Close"><?php echo esc_html__('Close', 'direct-payments-wp'); ?></span>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>
                </div>