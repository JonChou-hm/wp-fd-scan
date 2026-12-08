<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

?>
<div class="tumaz-direct-container">
<div class="d-none d-sm-block"> 
			 <div class='wrap'>
                 
<table class="wp-list-table widefat striped "> 
<thead>
	<tr>
		<td style="padding: 16px 18px !important;" >
		<input type="checkbox" class="digages-select-all-payments" /></td> 
          <th style="padding: 16px 18px !important;" scope="colt">Status</th>
          <th style="padding: 16px 18px !important;" scope="colt">Payment Method</th>
          <th style="padding: 16px 18px !important;" scope="colt"></th>
          <th style="padding: 16px 18px !important;" scope="colt">Amount</th>
          <th style="padding: 16px 18px !important;" scope="colt">Paid by</th>
          <th style="padding: 16px 18px !important;" scope="colt">Date</th>  
			</tr>
	</thead>
    <tbody>
        <?php 
        
 

if (!empty($results)) {
  foreach ($results as $entry) {
      // Display data for each entry$digages_
      include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php'); 
      $currency = wp_kses_post($entry['currency']); 
      $currencysign = digages_get_currency_sign($currency); // Call a function to return the sign
      //echo $currencysign;

      $form_iddv = esc_html($entry['digages_form_id']);
$formsdv = get_option('digages_dp_saved_forms', []);
// Retrieve the form's name
$form_datadv = $formsdv[$form_iddv];
$form_namedv = isset($form_datadv['name']) ? $form_datadv['name'] : '';
// Return or display the redirect URL securely

      ?>
      <tr>

              <th style="padding: 16px 18px !important;"><input type="checkbox" class="digages-payment-checkbox" name="post[]" value="<?php echo esc_attr( $entry['id'] ); ?>"></th> 
              
              <td style="padding: 16px 18px !important;"> 
              <?php 
              if ($entry['status'] == 'Confirmed') { 
                ?>
                  <i class="bi bi-check-circle-fill Confirmed"></i> 
                <?php
                }
                elseif($entry['status'] == 'Cancelled')
                {
                ?>
                  <i class="bi bi-x-circle-fill Cancelled"></i> 
                <?php
                }
                else
                {
                ?>
                <i class="bi bi-clock-fill Pending"></i> 

                <?php
                } 
                ?> 
                
                </td> 
              <td style="padding: 16px 18px !important;"><?php echo esc_html($entry['account_provider']); ?></td>
              <td style="padding: 16px 18px !important;"  class="view-details-btn tumaz_hand_pointer" data-id="<?php echo esc_attr($entry['id']); ?>" data-bs-toggle="modal" data-bs-target="#digagesrecordDetailsModal" ><span>
              <span class="dashicons dashicons-visibility mtwovicn"></span></span></td>
              <td style="padding: 16px 18px !important;" >
                <?php 
                
                echo wp_kses_post($currencysign);
                echo ' ';
                echo wp_kses_post(number_format((float) $entry['amount'], 2));
                echo ' | <span class="eedtbt">'. esc_html($form_namedv) .'</span>';
                 ?>
            </td>
              <td style="padding: 16px 18px !important;" ><?php echo esc_html($entry['first_name']); ?> <?php echo esc_html($entry['last_name']); ?></td>
               
                <td style="padding: 16px 18px !important;" > 
              <?php echo esc_html( date( 'd/m/y, h:ia', strtotime( $entry['created_at'] ) ) ); ?> 
                    </td>
                </tr>
                <?php  
      
  }
} else {
  echo ' <tr><td colspan="8" style="padding: 16px 18px !important;">No payments found</td></tr>';
}
?>
    </tbody> 

 
	<tfoot>
	<tr>
		<td style="padding: 16px 18px !important;">
		<input type="checkbox" class="digages-select-all-payments" /></td>  
          <th style="padding: 16px 18px !important;" scope="colt">Status</th>
          <th style="padding: 16px 18px !important;" scope="colt">Payment Method</th>
          <th style="padding: 16px 18px !important;" scope="colt"></th>
          <th style="padding: 16px 18px !important;" scope="colt">Amount</th>
          <th style="padding: 16px 18px !important;" scope="colt">Paid by</th>
          <th style="padding: 16px 18px !important;" scope="colt">Date</th>  
			</tr>
			
	</tfoot>

</table>
</div>
</div>
        </div>

<?php

wp_enqueue_script('digages-pop-order-details', plugin_dir_url(__FILE__) . '../../assets/js/order-details.js', ['jquery'], time(), true);
    wp_localize_script('digages-pop-order-details', 'digagesAjax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('digages_modal_nonce'),
    ]);

?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('digages-bulk-payment-form');
    if (!form) {
        return;
    }

    const rowCheckboxes = Array.from(form.querySelectorAll('.digages-payment-checkbox'));
    const selectAllCheckboxes = Array.from(form.querySelectorAll('.digages-select-all-payments'));
    const checkboxGroups = new Map();

    rowCheckboxes.forEach(function (checkbox) {
        const paymentId = checkbox.value;
        if (!checkboxGroups.has(paymentId)) {
            checkboxGroups.set(paymentId, []);
        }
        checkboxGroups.get(paymentId).push(checkbox);
    });

    const getUniqueCheckedCount = function () {
        let checkedCount = 0;

        checkboxGroups.forEach(function (group) {
            if (group.some(function (checkbox) { return checkbox.checked; })) {
                checkedCount += 1;
            }
        });

        return checkedCount;
    };

    const syncSelectAllState = function () {
        if (!checkboxGroups.size) {
            return;
        }

        const checkedCount = getUniqueCheckedCount();

        selectAllCheckboxes.forEach(function (checkbox) {
            checkbox.checked = checkedCount > 0 && checkedCount === checkboxGroups.size;
            checkbox.indeterminate = checkedCount > 0 && checkedCount < checkboxGroups.size;
        });
    };

    selectAllCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            rowCheckboxes.forEach(function (rowCheckbox) {
                rowCheckbox.checked = checkbox.checked;
            });
            syncSelectAllState();
        });
    });

    rowCheckboxes.forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            const paymentId = checkbox.value;
            const group = checkboxGroups.get(paymentId) || [];

            group.forEach(function (groupCheckbox) {
                groupCheckbox.checked = checkbox.checked;
            });

            syncSelectAllState();
        });
    });

    form.addEventListener('submit', function () {
        // Collect unique checked IDs across both desktop and mobile views.
        // Disable ALL row checkboxes first so the browser does not submit
        // duplicates (same payment appears in both desktop and mobile markup).
        const selectedIds = new Set();

        rowCheckboxes.forEach(function (checkbox) {
            if (checkbox.checked && checkbox.value) {
                selectedIds.add(checkbox.value);
            }
            // Disable so the browser won't include any checkbox in the POST body;
            // we'll submit the de-duplicated selection via hidden inputs below.
            checkbox.disabled = true;
        });

        // Remove any previously generated hidden inputs (e.g. from a back-navigation).
        form.querySelectorAll('input[data-digages-generated-selection="1"]').forEach(function (input) {
            input.remove();
        });

        // Append one hidden input per unique selected ID.
        selectedIds.forEach(function (selectedId) {
            var hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'post[]';
            hiddenInput.value = selectedId;
            hiddenInput.setAttribute('data-digages-generated-selection', '1');
            form.appendChild(hiddenInput);
        });
    });

    syncSelectAllState();
});
</script>
