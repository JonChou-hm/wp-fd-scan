<?php
//  Vue js 
?>
<div class="wrap">
    <div id="app">
    	<Dashboard :auth="'<?php echo esc_attr(get_option('enstractUserToken')); ?>'"></Dashboard>
    </div>
</div>