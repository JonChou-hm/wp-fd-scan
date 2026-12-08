<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
?> 

<div class="container">
<div class="rowt">

<div class="colt-12 colt-sm-5 colts-md-5 colts-lg-6 "> 
<div class="container"> 

<div class="mb-3">
<label for="form-name" class="form-label">Form Name</label>
<input type="text" class="form-control" id="form-name" name="form-name" required>
</div>

</div>
</div>

<div class="colt-12 colt-sm-6 colts-md-6 colts-lg-6"> 
<div class="container"> 

<div class="mb-3">
<label for="form-name" class="form-label">Form Name</label>
<input type="text" class="form-control" id="form-name" name="form-name" required>
</div>

</div>

</div>


</div>
</div>


<form id="form-creation-form">
                        <input type="hidden" id="form-id" name="form-id">
                        <div class="mb-3">
                            <label for="form-name" class="form-label">Form Name</label>
                            <input type="text" class="form-control" id="form-name" name="form-name" required>
                        </div>
                        <div class="mb-3">
                            <label for="form-amount" class="form-label">Amount</label>
                            <input type="number" class="form-control" id="form-amount" name="form-amount" step="0.01">
                        </div>
                        <div class="mb-3">
                            <label for="submit-button-text" class="form-label">Submit Button Text</label>
                            <input type="text" class="form-control" id="submit-button-text" name="submit-button-text" required>
                        </div>
                        <div class="mb-3">
                            <label for="redirect-url" class="form-label">Redirect URL</label>
                            <input type="url" class="form-control" id="redirect-url" name="redirect-url">
                        </div>
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="phone" name="phone">
                            <label class="form-check-label" for="phone">Include Phone Number Field</label>
                        </div>
                        <div class="mb-3 form-check">
                            <input type="checkbox" class="form-check-input" id="description" name="description">
                            <label class="form-check-label" for="description">Include Payment Description Field</label>
                        </div>
                    </form>



<div class="container text-start">
<div class="rowt rowt-colts-2 rowt-colts-sm-2 rowt-colts-md-2">

<div class="colt rrwtp">
<label for="bank_name">Bank Name <span class="astre">*</span></label>
<input type="text" id="bank_name" name="bank_name" class="form-control regular-text">
</div>

<div class="colt rrwtp">
<label for="account_name">Account Name <span class="astre">*</span></label>
<input type="text" id="account_name" name="account_name" class="form-control regular-text">
</div>

<div class="colt rrwtp">
<label for="account_number">Account Number <span class="astre">*</span></label>
<input type="text" id="account_number" name="account_number" class="form-control regular-text">
</div>

<div class="colt">
<label for="sort_code">Sort Code</label>
<input type="text" id="sort_code" name="sort_code" class="form-control regular-text">
</div>

<div class="colt">    
<label for="iban">IBAN</label>
<input type="text" id="iban" name="iban" class="form-control regular-text">
</div>

<div class="colt">
<label for="bic_swift">BIC/Swift</label>
<input type="text" id="bic_swift" name="bic_swift" class="form-control regular-text">
</div>

</div>
</div>

<br/>

<div class="tumafontbtm"></div>
<div class="modal-footer">
<button type="button" class="trddbtn22" id="save_account_button">Save changes</button>
<div class="tumazz_closse d-sm-none" data-bs-dismiss="modal" aria-label="Close">Close</div>
</div>
 

 

