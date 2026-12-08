<?php

/**
 * Class models/Resources
 */
class Resources
{
    public static function resource($id) {
        switch($id)
        {
            // Main
            case 'method_title': return __('eShipper', 'woocommerce-eshipper');
            case 'method_description' : return __('Shipping method for eShipper. Provides rates.', 'woocommerce-eshipper');
            case 'method_logo_url': return 'img/eShipper.png';
            case 'method_logo_icon': return 'img/eShipper.png';
            case 'shipment_icon': return 'img/ship_eShipper.png';
            case 'version_url' : return 'https://www.eshipper.com/';
            case 'version' : return ESHIPPER_VERSION;
            // Default
            case 'services_default_unselected' : return array();
            // Label Descriptions
            case 'parcel_services' : return __('(ie. if Ground and Express are same cost, keep Express Service.)', 'woocommerce-eshipper');
            case 'guaranteed_services' : return __('(ie. Ground Parcel will not display, only Express Parcel, etc)', 'woocommerce-eshipper');
            case 'lettermail_default' : return __('Lettermail', 'woocommerce-eshipper');
            case 'margin_currency': return __('eShipper rates are in CAD.  In order to convert to USD, put the exchange rate "to USD" in the exchange rate.', 'woocommerce-eshipper');
            case 'contract_description': return '';
            case 'volumetric_weight_recommend' : return __('(Recommended by eShipper)', 'woocommerce-eshipper');
            // Rate Lookups 
            case 'max_cp_box': return array('length'=>305 , 'width'=> 305, 'height'=>305, 'girth'=> 549, 'weight'=> 68);
            case 'volumetric_weight_default': return true;
            // Shipments
            case 'method_website_orders_url': return 'https://www.eshipper.com';
            case 'method_website_account_url': return 'https://www.eshipper.com';
            case 'shipment_country' : return 'CA';
            case 'shipment_country_label' : return 'Canada';
            case 'sender_shipment_countries' : return array('CA'=> 'Canada');
            case 'postalcode_warning': return __('Warning: Postal Code is invalid. Required to be a valid Canadian postal code.', 'woocommerce-eshipper');
            case 'hscode_search_url' : return 'https://www.eshipper.com';
            case 'dropoff_search_url': return 'https://www.eshipper.com/';
            case 'shipment_payment_onfile' : return __('Credit Card (on file at your eShipper Account)', 'woocommerce-eshipper');
            case 'shipment_payment_onaccount': return __('Account (Your account must be in good standing at eShipper)', 'woocommerce-eshipper');
            case 'shipment_emailupdates' : return  __('Email notifications (Sent by eShipper)', 'woocommerce-eshipper');
            // Display Options
            case 'default_units': return 'cm';
            case 'default_unitweight': return 'kg';
            case 'origin_postal_placeholder' : return 'A1A1A1';
            case 'display_shipmentstab' : return 'eshipper_hidden';
            case 'tracking_dateonly' : return false;
            case 'shipments_implemented' : return false;
        }
        return '';
    }
}