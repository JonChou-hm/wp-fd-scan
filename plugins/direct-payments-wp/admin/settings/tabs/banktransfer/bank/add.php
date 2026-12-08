<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }  
$qrplaceholderimg = plugins_url('../../../../../assets/img/qrplaceholder.svg', __FILE__);  
$uplimg = plugins_url('../../../../../assets/img/upl.svg', __FILE__);  
$canlimg = plugins_url('../../../../../assets/img/cancelx.svg', __FILE__);  
$delimg = plugins_url('../../../../../assets/img/deletex.svg', __FILE__);  
?>  

<div class="digages-onboard-addacnt-popup-container-adjustw">

<div class="digages-onboard-addacnt-popup-overlay" data-target="banktransfer"></div>
    
    <div class="digages-onboard-addacnt-popup-container" id="banktransfer">
        <div class="digages-onboard-addacnt-popup-header">
                <div class="digages-onboard-addacnt-popup-headtxt">Add Account</div>
                <div>
                    <span class="digages-onboard-addacnt-popup-required">
                        <span class="digages-onboard-addacnt-popup-required-red">*</span> are required
                    </span>
                    <span class="digages-onboard-addacnt-popup-close">&times;</span>
                </div>
        </div>

        <div class="digages-onboard-addacnt-popup-tab">
            <div class="digages-onboard-addacnt-popup-tab-click digages-onboard-addacnt-popup-tab-active pop-tab-accntdetails">Account Details <span class="digages-onboard-addacnt-popup-required-red">*</span></div>
            <div class="digages-onboard-addacnt-popup-tab-click pop-tab-qrcode"><i class="bi bi-qr-code"></i> QR Code</div>
        </div>

        <div class="digages-onboard-addacnt-popup-content pop-tab-accntdetails-show">

            <div class="digages-onboard-addacnt-popup-input-containtxt1"> 
                Fill in your bank account details below and click the <span class="digages-onboard-addacntbold">Add</span> button.
            </div> 
        
            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Currency <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                <?php
                  if ( is_array( $currencies ) && ! empty( $currencies ) ) :
                    ?>
                    <select id="bank_currency" name="bank_currency" class="digages_general_form_select" >
                        <?php foreach ( $currencies as $currency ) : ?>
                            <option value="<?php echo esc_attr( $currency ); ?>">
                                <?php  
                                echo wp_kses_post($all_currencies[$currency] . ' (' . $currency . ')');  
                                ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php
                   endif;
                ?> 
            </div>


            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Bank Name <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="bank_name" name="bank_name" />
            </div>

            <!-- platform name -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Account Name <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="account_name" name="account_name" />
            </div>
            
            <!-- platform name -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Account Number <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="account_number" name="account_number" />
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Sort Code</span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="sort_code" name="sort_code" />
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">IBAN</span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="iban" name="iban" />
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">BIC / Swift</span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="bic_swift" name="bic_swift" />
            </div>

            <!-- address -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Routing Number</span>
                <input type="text" class="digages-onboard-addacnt-popup-input" id="routing_number" name="routing_number" />
            </div>

            <!-- currency -->
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Countries <span class="digages-onboard-addacnt-popup-required-red">*</span></span>
                        <select id="bank_country" name="bank_country[]" multiple="multiple" class="digages_general_form_select">
                             <option value="all" selected>All countries</option>
                            <?php foreach ( $countries as $code => $name ) : ?>
                                <option value="<?php echo esc_attr( $code ); ?>">
                                    <?php echo esc_html( $name ); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>  
                <span class="digages-onboard-addacnt-popup-input-containtxt">Select countries where this account is available</span>
            </div>
             


            <div class="digages-onboard-addacnt-popup-input-containpdm"></div>
            
        </div>


        

                <!--  QR code section  -->
        <div class="digages-onboard-addacnt-popup-content pop-tab-qrcode-show" style="display: none;">
            <div class="digages-onboard-addacnt-popup-input-containtxt1"> 
                Upload a clear QR code (640 × 640px recommended)
            </div> 

            <div class="digages-onboard-addacnt-popup-input-contain">

                    <div class="digages-onboard-addacnt-popup-qr-contain"> 
                        <div id="file-upload-container">                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo wp_kses_post($qrplaceholderimg); ?>" />                    <?php
                    // phpcs:enable
                    ?> </div>  
                
                        <div class="digages-onboard-qr-form-container" onclick="triggerFileInputdigagesqrcode_image()">
                            <div class="digages-onboard-qr-form-container-item1">
                                <div>                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> <img src="<?php echo wp_kses_post($uplimg); ?>" />                    <?php
                    // phpcs:enable
                    ?> </div>
                                <div class="digages-onboard-qr-form-container-item1-txt">Choose file</div>
                            </div>
                            
                            <div class="digages-onboard-qr-form-container-item2">
                                <div>Min:</div>
                                <div>240 × 240px</div>
                            </div> 
                            
                            <input type="file" id="qrcode" name="qrcode" class="digages-onboard-qr-form-container-file" onchange="handleFileChangedigagesqrcode_image(event)" accept="image/*" />
                        </div>
                    </div> 
            </div>
            
            <div class="digages-onboard-addacnt-popup-input-contain">
                <span class="digages-onboard-addacnt-popup-input-containtxt2">Display Option</span>
                <select id="display" name="display" class="digages_general_form_selectqr">
                    <option value="default">Default (Click to view)</option>
                    <option value="qrcodefirst">Display QR Code First</option>
                    <option value="onlyqrcode">Display QR Code Only</option>
                    <option value="hideqrcode">Hide QR Code</option> 
                </select>  
            </div>
        </div>


        <div class="digages-onboard-addacnt-popup-footer">
                <div>
                    <button type="button" class="digages-onboard-addacnt-popup-save" id="save_bank_account_button" >Save</button>
                </div>
                <div class="">
                    <button type="button" class="digages-onboard-addacnt-popup-cancel digages-onboard-addacnt-popup-close">Cancel</button>
                </div>
        </div>
    </div>
    
</div>