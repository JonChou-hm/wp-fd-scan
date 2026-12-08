<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
$nonce = wp_create_nonce('digages_add_order_to_cart_nonce');
include(plugin_dir_path(__FILE__) . 'country-condition.php');
include(plugin_dir_path(__FILE__) . 'errornotice.php');


    
$qrcodedown = plugins_url('../../assets/img/qrdown.svg', __FILE__); 
$paydshowimg = plugins_url('../../assets/img/showpay.svg', __FILE__); 
$qrpayshowimg = plugins_url('../../assets/img/showqr.svg', __FILE__); 

// Count enabled payment options
$enabled_options = 0; 
$enabled_optionsbank = in_array('bank_transfers', $options, true) ? 1 : 0;
$enabled_optionsmob  = in_array('mobile_money', $options, true) ? 1 : 0;
$enabled_optionscryp = in_array('crypto_money', $options, true) ? 1 : 0;
$enabled_optionsppp  = in_array('p2p_payments', $options, true) ? 1 : 0;
 

$enabled_options = $enabled_optionsbank + $enabled_optionsmob + $enabled_optionscryp + $enabled_optionsppp;

// Set visibility classes based on number of enabled options
$checkmobiletab = ($enabled_options > 1) ? '' : 'digagageshidden';
$checkmobiledetails = ($enabled_options == 1) ? '' : 'digagageshidden';

$digages_check_prof_id="nextToStep2";
// $enable_payment_proof = in_array('enable_payment_proof', $options, true);
// if ($enable_payment_proof) 
// {
// $digages_check_prof_id="nextToStep2";
// }

//$digages_check_prof_id="nextToStep2";
// if ($options['enable_payment_proof'] === 'yes') {
// $digages_check_prof_id="nextToStep2";
// }

?>

<div class="conta step" id="step1">
    <div class="rowt rowt-colts-auto">
        <!-- Sidebar with payment method tabs -->
        <div class="colt yusd digages_popmodal allbtn <?php echo wp_kses_post($checkmobiletab); ?>">
            <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1 btnx">
                <div class="colt d-sm-none">
                    <div class="modal-headerx modhe">
                        <div class="container text-center">
                            <div class="rowt">
                                <div class="colt-10 text-start urtmidkk"><?php echo esc_html__('Direct Payments', 'direct-payments-wp') ;?></div>
                                <div class="colt-2t xcsxt"><i class="bi bi-x ticonduzs digages_add-order-to-cart-button" data-nonce="<?php echo esc_attr($nonce); ?>"></i></div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="colt ppsjzzx trstxt d-sm-none"><?php echo esc_html__('Use one of the payment methods below to pay', 'direct-payments-wp') ;?> <b><span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span></b> <?php echo esc_html__('for Order #', 'direct-payments-wp') ;?><b><span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></b></div>
                <div class="colt rsdsd text-start lpllx d-none d-sm-block"><?php echo esc_html__('PAY WITH', 'direct-payments-wp') ;?></div> 

<div class="colt nav-pills c" id="myTab" role="tablist">
    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
        <?php
        $activeSet = false;
        
        // Bank Transfer Tab - using filtered array
        if ($enabled_optionsbank && $enabled_optionsbankq) {
            $activeSet = true;
        ?>
        <div class="colt digages-dp-sidecorrect">
            <a class="nav-linkt btnx active" id="tab-bank" data-bs-toggle="tab" href="#bank" role="tab" aria-controls="bank" aria-selected="true">
                <div class="rowt">
                    <div class="colt">
                        <div class="tumaz_mob_tab_menu"><?php echo esc_html__('Bank Transfer', 'direct-payments-wp') ;?><span class="tumaz_mob_tab_menu_end d-sm-none text-end"><i class="bi bi-chevron-right tddsumsr"></i></span></div>
                    </div>
                </div>
            </a>
        </div>
        <?php } ?>

        <!-- Mobile Money Tab - using filtered array -->
        <?php if ($enabled_optionsmob && $enabled_optionsmobq) { ?>
        <div class="colt digages-dp-sidecorrect">
            <a class="nav-linkt btnx <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-mobile" data-bs-toggle="tab" href="#mobile" role="tab" aria-controls="mobile" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                <div class="rowt">
                    <div class="colt">
                        <div class="tumaz_mob_tab_menu"><?php echo esc_html__('Mobile Money', 'direct-payments-wp') ;?><span class="tumaz_mob_tab_menu_end d-sm-none text-end"><i class="bi bi-chevron-right tddsumsr"></i></span></div>
                    </div>
                </div>
            </a>
        </div>
        <?php
            if (!$activeSet) $activeSet = true;
        } ?>

        <!-- Crypto Tab - using filtered array -->
        <?php if ($enabled_optionscryp && $enabled_optionscrypq) { ?>
        <div class="colt digages-dp-sidecorrect">
            <a class="nav-linkt btnx <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-crypto" data-bs-toggle="tab" href="#crypto" role="tab" aria-controls="crypto" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                <div class="rowt">
                    <div class="colt">
                        <div class="tumaz_mob_tab_menu"><?php echo esc_html__('Crypto', 'direct-payments-wp') ;?><span class="tumaz_mob_tab_menu_end d-sm-none text-end"><i class="bi bi-chevron-right tddsumsr"></i></span></div>
                    </div>
                </div>
            </a>
        </div>
        <?php
            if (!$activeSet) $activeSet = true;
        } ?>

        <!-- P2P Payment Tabs - already correctly filtering -->
        <?php
        if ($enabled_optionsppp && $enabled_optionsp2pq) {
            // Filter P2P payments for enabled records and country
            $filteredP2PPayments = array_filter($p2pPayments, function($p2p) use ($user_country) {
                return (!isset($p2p['enabled']) || $p2p['enabled'] == 1) && digages_dp_checkCountry($p2p['p2p_country'], $user_country);
            });
            
            foreach ($filteredP2PPayments as $index => $p2p) {
                $tabId = 'p2p-' . esc_attr(str_replace(' ', '-', $p2p['p2p_name']));
        ?>
        <div class="colt digages-dp-sidecorrect">
            <a class="nav-linkt btnx <?php echo !$activeSet ? 'active' : ''; ?>" id="tab-<?php echo wp_kses_post($tabId); ?>" data-bs-toggle="tab" href="#<?php echo wp_kses_post($tabId); ?>" role="tab" aria-controls="<?php echo wp_kses_post($tabId); ?>" aria-selected="<?php echo !$activeSet ? 'true' : 'false'; ?>">
                <div class="rowt">
                    <div class="colt">
                        <div class="tumaz_mob_tab_menu"><?php echo esc_html($p2p['p2p_name']); ?><span class="tumaz_mob_tab_menu_end d-sm-none text-end"><i class="bi bi-chevron-right tddsumsr"></i></span></div>
                    </div>
                </div>
            </a>
        </div>
        <?php
                if (!$activeSet) $activeSet = true;
            }
        }
        ?>
    </div>
</div>

            </div>
        </div>

        <!-- Content Section -->
        <div class="colt digages_popmodal2 allclassa <?php echo wp_kses_post($checkmobiledetails); ?> llks">
            <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1 hidden-content">
                <div class="colt d-sm-none">
                    <div class="modal-headerx modheq">
                        <div class="rowt">
                            <div class="colt-10 text-start urtmidkk">
                                <span class="mobhedtumaz">
                                    <?php
                                    $activePaymentMethod = null;
                                    if ($enabled_optionsbank && $enabled_optionsbankq) {
                                        $activePaymentMethod = 'Bank Transfer';
                                    } elseif ($enabled_optionsmob && $enabled_optionsmobq) {
                                        $activePaymentMethod = 'Mobile Money';
                                    } elseif ($enabled_optionscryp && $enabled_optionscrypq) {
                                        $activePaymentMethod = 'Cryptocurrency';
                                    } elseif ($enabled_optionsppp && $enabled_optionsp2pq) {
                                        $p2pAccounts = get_option('digages_dp_direct_p2p_accounts', []);
                                        $filteredP2P = array_filter($p2pAccounts, function($p2p) use ($user_country) {
                                            return (!isset($p2p['enabled']) || $p2p['enabled'] == 1) && digages_dp_checkCountry($p2p['p2p_country'], $user_country);
                                        });
                                        $activePaymentMethod = !empty($filteredP2P) ? reset($filteredP2P)['p2p_name'] : 'P2P Payment';
                                    }
                                    echo esc_html($activePaymentMethod);
                                    ?>
                                </span>
                            </div>
                            <div class="colt-2t xcsxt text-center ticonduzs"><i class="bi bi-x digages_add-order-to-cart-button" data-nonce="<?php echo esc_attr($nonce); ?>"></i></div>
                        </div>
                    </div>
                </div>
                <div class="colt dvvcsb">
                    <div class="rowt">
                        <div class="colt-12 text-center xzzs">
                            <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                                <div class="colt digage_stylenone">
                                    <span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span>
                                </div>

                                <?php                                
                                    if ($digages_currency_conversion =='1')
                                    { ?>
                                    
                                <div class="colt digages-woodp-payment-popup-currency-bg">
                                    <div class="digages-woodp-payment-popup-currency-item-left">
                                        <div class="tumaz_paaeer"><?php echo esc_html__('Order #', 'direct-payments-wp') ;?><span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></div>
                                        <div class="dvvcs text-truncate"><span class="tumaz_displayEmail"></span></div>
                                    </div>
                                    <div class="digages-woodp-payment-popup-currency-item-right2">
                                        <?php include(plugin_dir_path(__FILE__) . 'geocurrencies.php'); ?>
                                    </div>
                                </div>

                                  <?php  }
                                    else
                                    { ?>
                                    
                                <div class="colt digages-woodp-payment-popup-currency-bg2">
                                    <div class="digages-woodp-payment-popup-currency-item-left2" style="padding-bottom: 1px;">
                                        <div class="tumaz_paaeer"><?php echo esc_html__('Order #', 'direct-payments-wp') ;?><span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></div>
                                        <div class="dvvcs text-truncate"><span class="tumaz_displayEmail"></span></div>
                                    </div> 
                                </div>

                                    <?php }
                                ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="lpll"></div>
                <div class="colt tab-content" id="myTabContent">
                    <?php
                    $firstActiveTab = $enabled_optionsbank && $enabled_optionsbankq ? 'bank' : ($enabled_optionsmob && $enabled_optionsmobq ? 'mobile' : ($enabled_optionscryp && $enabled_optionscrypq ? 'crypto' : ($enabled_optionsppp && $enabled_optionsp2pq ? 'p2p' : null)));

                    // Bank Transfer Content
                    if ($enabled_optionsbank && $enabled_optionsbankq) {
                    ?>
                    <div class="tab-pane <?php echo $firstActiveTab === 'bank' ? 'show active' : ''; ?>" id="bank" role="tabpanel" aria-labelledby="tab-bank">
                            <?php
                            $filteredBankTransfers = array_filter($bankTransfers, function($bank) use ($user_country) {
                                return (!isset($bank['enabled']) || $bank['enabled'] == 1) && digages_dp_checkCountry($bank['bank_country'], $user_country);
                            });
                            if (!empty($filteredBankTransfers)) {
                                ?>
                                
                        <div class="ppsj digages-bank-country-cal trstxt">
                            <?php
                            $banktransaction_instruction = get_option('digages_dp_bank_transfer_instructions_transaction');
                            // If it's empty or null, use a default
                            $banktransaction_instruction = !empty($banktransaction_instruction) ? $banktransaction_instruction : 'Transfer [Amount] to the bank account details below';
                            $banktransaction_instruction = str_replace('[Amount]', '<b><span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span></b>', $banktransaction_instruction);
                            echo wp_kses_post($banktransaction_instruction);
                            ?>
                        </div>
                        <div style="display: none !important;"><select id="digagesdpbankTransferSelect" class="form-select" hidden></select></div>
                        <div id="hidden-payment-container">
                            <div class="text-start bankt digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'btemail.php');?></div>
                            <div class="text-start bankttel digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'btetel.php');?></div>
                            <div class="text-start custbankt digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'custbtemail.php');?></div>
                        </div>
                        <div class="ksllos digages-bank-country-cal">
                            <div class="text-start record-container" id="digagesdpbankTransferRecords"></div>
                        </div>  
                        
                        <div class="colt qqw digages-bank-country-cal">
                        <?php
                                $instructions = get_option('digages_dp_bank_transfer_instructions', 'After making the payment, make sure you take a screenshot or save your receipt.');
                                echo '<div class="digages-woodp-payment-popup-instructions">' . esc_html(wp_strip_all_tags($instructions)) . '</div>';
                            ?>
                            <div class="colt text-center kfls digages-check-skip-success">
<button type="button" class="ppopbtn" id="<?php echo esc_html($digages_check_prof_id); ?>"><?php echo esc_html__('I have sent the money', 'direct-payments-wp') ;?></button>
                            </div>
                            <?php } else { ?> 
                            <div class="colt text-center kfls ">
                                <div class="digages-woodp-no-currency-textt"><?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div></div>
                            <?php } ?>
                        </div>
                        <div class="colt text-center kfls digages-woodp-no-currency-textwew">
                            <div class="digages-woodp-no-currency-textt"><?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div>
                            </div>
                    </div>
                    <?php } ?>

                    <!-- Mobile Money Content -->
                    <?php if ($enabled_optionsmob && $enabled_optionsmobq) { ?>
                    <div class="tab-pane <?php echo $firstActiveTab === 'mobile' ? 'show active' : ''; ?>" id="mobile" role="tabpanel" aria-labelledby="tab-mobile">
                            <?php
                            $filteredMobileMoney = array_filter($mobileMoney, function($mobile) use ($user_country) {
                                return (!isset($mobile['enabled']) || $mobile['enabled'] == 1) && digages_dp_checkCountry($mobile['mobile_country'], $user_country);
                            });
                            if (!empty($filteredMobileMoney)) {
                                ?> 
                        <div class="text-center digages-mob-country-cal ppsj trstxt">
                            
                            <?php
                            $mobiletransaction_instruction = get_option('digages_dp_mobile_transfer_instructions_transaction');
                            // If it's empty or null, use a default
                            $mobiletransaction_instruction = !empty($mobiletransaction_instruction) ? $mobiletransaction_instruction : 'Transfer [Amount] to the mobile money account details below';
                            $mobiletransaction_instruction = str_replace('[Amount]', '<b><span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span></b>', $mobiletransaction_instruction);
                            echo wp_kses_post($mobiletransaction_instruction);
                            ?> 
                            </div>
                        <div style="display: none !important;"><select id="digagesdpmobileMoneySelect" class="form-select" hidden></select></div>
                        <div id="hidden-payment-container">
                            <div class="text-start mmt digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'mmemail.php');?></div>
                            <div class="text-start mmttel digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'mmtel.php');?></div>
                            <div class="text-start custmmt digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'custmmemail.php');?></div>
                        </div>
                        <div class="ksllos digages-mob-country-cal">
                            <div class="text-start record-container" id="digagesdpmobileMoneyRecords"></div>
                        </div>
                        <div class="colt digages-mob-country-cal qqw">
                        <?php
                                $instructions = get_option('digages_dp_mobile_transfer_instructions', 'After making the payment, make sure you take a screenshot or save your receipt.');
                                echo '<div class="digages-woodp-payment-popup-instructions">' . esc_html(wp_strip_all_tags($instructions)) . '</div>';
                            ?>
                            <div class="colt text-center kfls digages-check-skip-success">
<button type="button" class="ppopbtn" id="<?php echo esc_html($digages_check_prof_id); ?>"><?php echo esc_html__('I have sent the money', 'direct-payments-wp') ;?></button>
                            </div>
                            <?php } else { ?>
                        <div class="colt text-center kfls ">
                            <div class="digages-woodp-no-currency-textt">
                    <?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div></div>
                            <?php } ?>
                        </div>
                                    <div class="colt text-center kfls digages-woodp-no-currency-textwew-mob">
                                <div class="digages-woodp-no-currency-textt">
                            <?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div></div>
                    </div>
                    <?php } ?>

                    <!-- Crypto Content -->
                <?php if ($enabled_optionscryp && $enabled_optionscrypq) { ?>
                <div class="tab-pane <?php echo $firstActiveTab === 'crypto' ? 'show active' : ''; ?>" id="crypto" role="tabpanel" aria-labelledby="tab-crypto">
                    <?php 
                    // Filter Crypto with deduplication and single-pass processing
                    $filteredCryptoMoney = [];
                    $cryptoKeys = []; // To track unique records and avoid duplicates
                    foreach ($cryptoMoney as $crypto) {
                        $isEnabled = digages_dp_isEnabled($crypto);
                        $isCountryAllowed = digages_dp_checkCountry($crypto['crypto_country'], $user_country);
                        $cryptoKey = md5(serialize($crypto)); // Unique key for deduplication

                        if ($isEnabled && $isCountryAllowed && !in_array($cryptoKey, $cryptoKeys)) {
                            $filteredCryptoMoney[] = $crypto;
                            $cryptoKeys[] = $cryptoKey; // Mark this record as processed
                        }
                    }

                    // Output content only if there are valid records
                    if (!empty($filteredCryptoMoney)) { ?>
                        <div class="text-center ppsj trstxt">
                            <?php
                            $convertoptiondb = get_option('digages_dp_crypto_transfer_convert');
                            if ($convertoptiondb == 'yes') {
                                
                            $cryptotransaction_instruction = get_option('digages_dp_crypto_transfer_instructions_transaction');
                            // If it's empty or null, use a default
                            $cryptotransaction_instruction = !empty($cryptotransaction_instruction) ? $cryptotransaction_instruction : 'Transfer [Amount] to the wallet address below';
                            $cryptotransaction_instruction = str_replace('[Amount]', '<b><span class="digages-woodp-crypto-amount-gen"></span> <span class="digages-woodp-crypto-currency-gen"></span></b>', $cryptotransaction_instruction);
                            echo wp_kses_post($cryptotransaction_instruction); 
                            } else {
                                
                            $cryptotransaction_instruction = get_option('digages_dp_crypto_transfer_instructions_transaction');
                            // If it's empty or null, use a default
                            $cryptotransaction_instruction = !empty($cryptotransaction_instruction) ? $cryptotransaction_instruction : 'Transfer equivalent of [Amount] to the wallet address below';
                            $cryptotransaction_instruction = str_replace('[Amount]', '<b><span class="digages-woodp-order-currency"></span><span class="digages-woodp-order-amount"></span></b>', $cryptotransaction_instruction);
                            echo wp_kses_post($cryptotransaction_instruction);   

                            }
                            ?>
                        </div>
                        <div style="display: none !important;"><select id="digagesdpcryptoMoneySelect" class="form-select" hidden></select></div>
                        <div id="hidden-payment-container">
                            <div class="text-start cet digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'cremail.php');?></div>
                            <div class="text-start cettel digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'cretel.php');?></div>
                            <div class="text-start custcrt digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'custcremail.php');?></div>
                        </div>
                        <div class="ksllos">
                            <div class="text-start record-container" id="digagesdpcryptoMoneyRecords">
                                <?php 
                                // Output records directly to avoid JavaScript duplication
                                foreach ($filteredCryptoMoney as $crypto) { ?>
                                    <div class="crypto-record">
                                        <!-- Customize this based on your crypto record structure -->
                                        <p><?php echo esc_html__('Wallet Address: ', 'direct-payments-wp') ;?> <?php echo esc_html($crypto['wallet_address']); ?></p>
                                        <!-- Add other crypto details as needed -->
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="colt qqw"> 
                            <?php
                            $instructions = get_option('digages_dp_crypto_transfer_instructions', __('After making the payment, make sure you take a screenshot or save your receipt.', 'direct-payments-wp') );
                            echo '<div class="digages-woodp-payment-popup-instructions">' . esc_html(wp_strip_all_tags($instructions)) . '</div>';
                            ?>
                            <div class="colt text-center kfls digages-check-skip-success">
<button type="button" class="ppopbtn" id="<?php echo esc_html($digages_check_prof_id); ?>"><?php echo esc_html__('I have sent the money', 'direct-payments-wp') ;?></button>
                            </div>
                        </div>
                    <?php } else { ?>
                        <div class="colt text-center kfls">
                            <div class="digages-woodp-no-currency-textt">
                                <?php echo wp_kses_post($nocurrenyinstructionshtml); ?>
                            </div>
                        </div>
                    <?php } ?>
                </div>
                <?php } ?> 

                    <!-- P2P Payment Content -->
                    <?php
                    if ($enabled_optionsppp && $enabled_optionsp2pq) {
                        $p2pAccounts = get_option('digages_dp_direct_p2p_accounts', []);
                        $filteredP2PPayments = array_filter($p2pAccounts, function($p2p) use ($user_country) {
                            return (!isset($p2p['enabled']) || $p2p['enabled'] == 1) && digages_dp_checkCountry($p2p['p2p_country'], $user_country);
                        });
                        $image_urlz = plugins_url('../../assets/img/copy.svg', __FILE__);

                        foreach ($filteredP2PPayments as $index => $p2p) {
                            $tabId = 'p2p-' . esc_attr(str_replace(' ', '-', $p2p['p2p_name']));
                            $isFirst = ($index === 0 && $firstActiveTab === 'p2p');
                    ?>
                    <div class="tab-pane <?php echo $isFirst ? 'show active' : ''; ?>" id="<?php echo wp_kses_post($tabId); ?>" role="tabpanel" aria-labelledby="tab-<?php echo wp_kses_post($tabId); ?>">
                        <div class="text-center digages-pppm-country-cal ppsj trstxt">
                            <?php
                                $p2ptransaction_instruction = get_option('digages_dp_p2p_transfer_instructions_transaction');
                                // If it's empty or null, use a default
                                $p2ptransaction_instruction = !empty($p2ptransaction_instruction) ? $p2ptransaction_instruction : 'Transfer [Amount] to the [p2p_name] account details below';
                                // Replace placeholders
                                $p2ptransaction_instruction = str_replace(
                                    '[Amount]', '<b><span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span></b>', $p2ptransaction_instruction ); 
                                $p2ptransaction_instruction = str_replace('[p2p_name]', esc_html($p2p['p2p_name']), $p2ptransaction_instruction); 
                                echo wp_kses_post($p2ptransaction_instruction);
                            ?> 
                        </div>
                        <div id="hidden-payment-container">
                            <div class="text-start rec1n digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2p1.php');?></div>
                            <div class="text-start rec2t digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2p2.php');?></div>
                            <div class="text-start rec3i digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2p3.php');?></div>
                            <div class="text-start rec4a digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2p4.php');?></div>
                            <div class="text-start custp2p digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'custp2pemail.php');?></div>
                            <div class="text-start rec digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2pemail.php');?></div>
                            <div class="text-start rectel digage_stylenone"><?php include(plugin_dir_path(__FILE__) . 'p2ptel.php');?></div>
                        </div>
                            <?php 
                            $tdisplayrec = $p2p['p2p_display'];
                            $sisplaystyle="";
                            $sisplaystyle2 = '';
                            $styleblc1 = 'style="display:none;"';
                            $styleblc2 = '';
                            if($tdisplayrec =="qrcodefirst")
                            {
                            $sisplaystyle = $styleblc1;
                            $sisplaystyle2 = $styleblc2;
                            }
                            elseif($tdisplayrec =="onlyqrcode")
                            {
                                $sisplaystyle = $styleblc1;
                            $sisplaystyle2 = $styleblc2;
                            }
                            elseif($tdisplayrec =="hideqrcode")
                            {
                            $sisplaystyle = $styleblc2;  
                            $sisplaystyle2 = $styleblc1;      
                            }
                            else
                            {
                            $sisplaystyle = $styleblc2;
                            $sisplaystyle2 = $styleblc1;
                            } 
                            ?>
                        <div class="ksllos digages-pppm-country-cal csdstumaz">
                            <div class="btssr3 digages-detailspopshow" <?php echo wp_kses_post($sisplaystyle); ?> >
                                <div class="rowt">
                                    <div class="colt-12">
                                        <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                                            <div class="colt bdttcxt"><?php echo esc_html__('PLATFORM', 'direct-payments-wp') ;?></div>
                                            <div class="colt bdttcxtw ppname"><?php echo esc_html($p2p['p2p_name']); ?></div>
                                        </div>
                                    </div>
                                </div>
                                <div class="colt tlks">
                                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                                        <div class="colt bdttcxt ppityp"><?php echo esc_html($p2p['account_type']); ?></div>
                                        <div class="colt bdttcxtw">
                                            <div class="rowt digagescopy-container">
                                                <div class="colt-10 ppid digages_breakword digagestext-to-copy"><?php echo esc_html($p2p['account_id']); ?></div>
                                                <div class="colt-2t digagescopy-button tumaz_hand_pointer">
                                                    <span> 
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                    <img src="<?php echo esc_url($image_urlz); ?>" />
                    <?php
                    // phpcs:enable 
                    ?> </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="colt tlks digages-pppm-country-cal">
                                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                                        <div class="colt bdttcxt"><?php echo esc_html__('AMOUNT', 'direct-payments-wp') ;?></div>
                                        <div class="colt bdttcxtw">
                                            <div class="rowt digagescopy-container">
                                                <div class="colt-10"><b>
                                                    <span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span>
                                                    <span class="digagestext-to-copy" style="display: none;"><span class="digages-woodp-order-amount-simplified"></span></span></b>
                                                </div>
                                                <div class="colt-2t digagescopy-button tumaz_hand_pointer">
                                                    <span>
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo esc_url($image_urlz); ?>" />
                    <?php
                    // phpcs:enable 
                    ?> </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="colt tlks">
                                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                                        <div class="colt bdttcxt"><?php echo esc_html__('ACCOUNT NAME', 'direct-payments-wp') ;?></div>
                                        <div class="colt bdttcxtw ppcnme"><?php echo esc_html($p2p['account_name']); ?></div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="digages_woodp_qrcimgBox digages-qrcodepopshow" <?php echo wp_kses_post($sisplaystyle2); ?> >
                            <div class="digages_woodp_qrcimgBox3"> 

                            <div class="digages_woodp_qrcimgInner">
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                                <img src="<?php echo wp_kses_post($p2p['p2p_qr_code_url'] ?? ''); ?>" class="digages_woodp_qrcmyImg" />
                    <?php
                    // phpcs:enable
                    ?> 
                            </div>
                            <div class="digages_woodp_qrcscroll_down">
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo wp_kses_post($qrcodedown); ?>" />
                    <?php
                    // phpcs:enable
                    ?> </div>
                            
                            </div>
                            </div> 
                            <?php 
                                // Append conditional details for sort code, iban, swift 
                            $p2pdisplayrec = $p2p['p2p_display'];    

                            if ($p2pdisplayrec =='default') { 
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage 
                            echo '
                            <div class="digages-qrcodepop"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
                            <div class="digages-actdetailpop" style="display:none;"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
                            ';    
                    // phpcs:enable 
                            }
                            elseif ($p2pdisplayrec =='qrcodefirst') { 
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage 
                            echo '
                            <div class="digages-qrcodepop" style="display:none;"><img src="' . ($qrpayshowimg) . '" />  Show QR code</div>                            
                            <div class="digages-actdetailpop"><img src="' . ($paydshowimg) . '" /> Show payment details</div>
                            ';    
                    // phpcs:enable 
                            } 
                            else
                            {  

                            } 
                            ?>

                            <div class="colt qqw tumaz_ppsss"> 
                                <?php
                                $instructions = get_option('digages_dp_p2p_transfer_instructions', __('After making the payment, make sure you take a screenshot or save your receipt.', 'direct-payments-wp') );
                                echo '<div class="digages-woodp-payment-popup-instructions2">' . esc_html(wp_strip_all_tags($instructions)) . '</div>';
                                ?>
                            </div>
                        </div>
                        <div class="colt text-center kflsw digages-check-skip-success digages-pppm-country-cal" style="margin-bottom:16px;">
<button type="button" class="ppopbtn" id="<?php echo esc_html($digages_check_prof_id); ?>"><?php echo esc_html__('I have sent the money', 'direct-payments-wp') ;?></button>
                        </div>                        
                        <div class="colt text-center kfls digages-woodp-no-currency-textwew-ppp">
                            <div class="digages-woodp-no-currency-textt">
                            <?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div></div>
                    </div>
                    <?php } if (empty($filteredP2PPayments)) { ?>
                    <div class="tab-pane <?php echo $firstActiveTab === 'p2p' ? 'show active' : ''; ?>" id="p2p-no-options" role="tabpanel">                        
                        <div class="colt text-center kfls digages-woodp-no-currency-textwew-ppp">
                            <div class="digages-woodp-no-currency-textt">
                            <?php echo wp_kses_post($nocurrenyinstructionshtml); ?></div></div>
                    </div>
                    <?php } } ?>
                </div>
                <div class="colt text-center kllftyesp d-sm-none"><span class="chaaanqaz goback"><i class="bi bi-arrow-repeat"></i> <?php echo esc_html__('Change payment method', 'direct-payments-wp') ;?></span></div>
            </div>
        </div>
    </div>
</div>

<?php
function digages_dp_enqueue_scriptsnn() {
    wp_enqueue_script(
        'digages-pop-copy-script',
        plugin_dir_url(__FILE__) . 'popcopy.js',
        array('jquery'),
        time(),
        true
    );
}
add_action('wp_footer', 'digages_dp_enqueue_scriptsnn');
?>