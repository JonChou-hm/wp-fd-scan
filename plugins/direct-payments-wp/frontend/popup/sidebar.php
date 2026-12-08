<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="colt nav-pills tab-contentm" id="myTab" role="tablist">
    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
        <?php 
        $activeSet = false; // Track if an active option has been set

        // Bank Transfer
        if ($enabled_optionsbank && $enabled_optionsbankq) { 
            $activeSet = true; // Bank Transfer is first, so make it active
        ?>
            <div class="colt digages-dp-sidecorrect">
                <a class="nav-linkt active" id="tab-bank" data-bs-toggle="tab" href="#bank" role="tab" aria-controls="bank" aria-selected="true">
                    <div class="rowt">
                        <div class="colt">
                            <div class="tumaz_mob_tab_menu">
                               <?php echo esc_html__('Bank Transfer', 'direct-payments-wp') ;?> 
                                <span class="tumaz_mob_tab_menu_end d-sm-none text-end">
                                    <i class="bi bi-chevron-right tddsumsr"></i>
                                </span>
                            </div>
                        </div> 
                    </div>
                </a>
            </div>
        <?php } ?>

        <!-- Mobile Money -->
        <?php if ($enabled_optionsmob && $enabled_optionsmobq) { ?>
            <div class="colt digages-dp-sidecorrect">
                <a class="nav-linkt <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-mobile" data-bs-toggle="tab" href="#mobile" role="tab" aria-controls="mobile" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                    <div class="rowt"> 
                        <div class="colt">
                            <div class="tumaz_mob_tab_menu">
                                <?php echo esc_html__('Mobile Money', 'direct-payments-wp') ;?>
                                <span class="tumaz_mob_tab_menu_end d-sm-none text-end">
                                    <i class="bi bi-chevron-right tddsumsr"></i>
                                </span>
                            </div>
                        </div> 
                    </div>
                </a>
            </div>
        <?php 
            if (!$activeSet) $activeSet = true;
        } ?>

        <!-- Crypto -->
        <?php if ($enabled_optionscryp && $enabled_optionscrypq) { ?>
            <div class="colt digages-dp-sidecorrect">
                <a class="nav-linkt <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-crypto" data-bs-toggle="tab" href="#crypto" role="tab" aria-controls="crypto" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                    <div class="rowt"> 
                        <div class="colt">
                            <div class="tumaz_mob_tab_menu">
                                <?php echo esc_html__('Crypto', 'direct-payments-wp') ;?>
                                <span class="tumaz_mob_tab_menu_end d-sm-none text-end">
                                    <i class="bi bi-chevron-right tddsumsr"></i>
                                </span>
                            </div>
                        </div> 
                    </div>
                </a>
            </div>
        <?php 
            if (!$activeSet) $activeSet = true;
        } ?>

        <!-- P2P Payments -->
        <?php 
        if ($enabled_optionsppp && $enabled_optionsp2pq) {
            // Filter P2P payments by enabled status and country
            $filteredP2PPayments = array_filter($p2pPayments, function($p2p) use ($user_country) {
                return (!isset($p2p['enabled']) || $p2p['enabled'] == 1) && digages_dp_checkCountry($p2p['p2p_country'], $user_country);
            });

            foreach ($filteredP2PPayments as $p2p) {
                $tabId = 'p2p-' . esc_attr(str_replace(' ', '-', $p2p['p2p_name']));
        ?>
            <div class="colt digages-dp-sidecorrect">
                <a class="nav-linkt <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-<?php echo wp_kses_post($tabId); ?>" data-bs-toggle="tab" href="#<?php echo wp_kses_post($tabId); ?>" role="tab" aria-controls="<?php echo wp_kses_post($tabId); ?>" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                    <div class="rowt">
                        <div class="colt">
                            <div class="tumaz_mob_tab_menu">
                                <?php echo esc_html($p2p['p2p_name']); ?>
                                <span class="tumaz_mob_tab_menu_end d-sm-none text-end">
                                    <i class="bi bi-chevron-right tddsumsr"></i>
                                </span>
                            </div>
                        </div>  
                    </div>
                </a>
            </div>
        <?php 
                if (!$activeSet) $activeSet = true;
            }
        } ?>
    </div>
</div>
