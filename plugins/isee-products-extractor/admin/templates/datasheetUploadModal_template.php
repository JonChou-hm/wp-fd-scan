<?php defined('ABSPATH') or die('No script kiddies please!');

require_once(WPEI_ROOTDIR . 'env.php');
$config = json_decode(file_get_contents(plugin_dir_path(__FILE__) . '../../config.json', 'a'), true);


$datasheetsData = [];
$canUploadDatasheet = true;
$ajaxSecurity = wp_create_nonce(getenv('ADMIN_AJAX_SECURITY'));
$ajaxUrl = admin_url('admin-ajax.php');


?>

<div class="modal" id="datasheet_upload_modal" style="display:none;">
    <div id="datasheet_upload_modal_content">
        <?php wp_nonce_field('wpei-ask-grouping-nonce', 'datasheet_upload_nonce'); ?>
        <?php
        $currentUser = wp_get_current_user();
        if (in_array('administrator', $currentUser->roles)): ?>
            <div class="upload-datasheet-frm-cont">
                <h3>آپلود دیتاشیت برای محصول ادغام شده در سامانه آیسی</h3>
                <form id="upload_datasheet_frm" enctype="multipart/form-data">
                    <?php wp_nonce_field('wpei-upload-datasheet-nonce', 'upload_datasheet_nonce'); ?>
                    <input type="hidden" name="product_name" id="product_name">

                    <div style="margin: auto;">
                        <label for="pdf_name">
                            <?= esc_html__('Datasheet Name', 'woo_products_extractor') ?>
                        </label>
                        <input type="text" name="pdf_name" id="pdf_name" accept="application/pdf" required>
                    </div>

                    <div style="margin: auto;">
                        <label for="pdf_url">
                            <?= esc_html__('Datasheet Url', 'woo_products_extractor') ?>
                            <small class="hint">
                                ( حداکثر سایز مجاز 20 MB است
                                )
                            </small>
                        </label>
                        <input type="text" name="pdf_url" id="pdf_url" required
                            onclick="openSelectDatasheetModal(event)" autocomplete="off" placeholder="<?= esc_html__('Click Here...', 'woo_products_extractor') ?>">
                    </div>

                    <div style="text-align: center;width: 100%;margin-top: 30px;">
                        <input type="button" value="<?= esc_attr__('Send', 'woo_products_extractor') ?>" id="upload_datasheet_form_submit">
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>


<script type="application/ld+json" id="modalData">
    {
        "ajaxUrl": "<?= $ajaxUrl ?>",
        "ajaxSec": "<?= $ajaxSecurity ?>"
    }
</script>
<script>
    jQuery(document).ready(function($) {
        // inits
        let ajaxUrl = '';
        let ajaxSec = null;
        const modalData = JSON.parse(document.getElementById('modalData').innerText);
        if (modalData) {
            ajaxUrl = modalData.ajaxUrl;
            ajaxSec = modalData.ajaxSec;
        }

        $('#upload_datasheet_form_submit').on('click', function() {
            if (ajaxUrl) {
                const form = document.getElementById("upload_datasheet_frm");
                const formData = new FormData(form);
                if (!formData.get("pdf_name") || !formData.get("pdf_url")) {
                    toastr.error("لطفا همه فیلدها را تکمیل کنید");
                    return;
                }

                formData.append(
                    "nonce",
                    document.getElementById("upload_datasheet_nonce").value || null
                );
                formData.append(
                    "security",
                    ajaxSec || null
                );

                jq.ajax({
                    type: "POST",
                    url: `${ajaxUrl}?action=uploadDatasheet`,
                    data: formData,
                    contentType: false, // prevent jQuery from overriding the Content-Type
                    processData: false, // prevent jQuery from processing the data
                    beforeSend: () => {
                        $(this).prop('disabled', true).val('...');
                    },
                    success: (result, response, xhr) => {
                        if (xhr.status !== 200) {
                            switch (xhr.status) {
                                case 400:
                                    toastr.error("خطا در بارگذاری. لطفا ورودی های خود را کنترل نمایید");
                                    break;
                                default:
                                    toastr.error(
                                        "مشکلی در آپلود فایل بوجود آمد. لطفا دقایقی دیگر مجددا تلاش نمایید!"
                                    );
                                    break;
                            }
                            return;
                        }

                        toastr.success("درخواست شما با موفقیت ثبت شد. پس از بررسی و اعتبارسنجی، در سامانه نمایش داده خواهد شد.");
                        form.reset();
                        document.location.reload();
                    },
                    complete: () => {
                        $(this).prop('disabled', false).val('ارسال');
                    },
                    error: function(xhr, status, error) {
                        toastr.error("مشکلی در آپلود فایل بوجود آمد. لطفا مجددا تلاش نمایید!");
                    },
                    timeout: 30000,
                });
            }
        })

    })

    function openSelectDatasheetModal(event) {
        event.preventDefault();

        const mediaFrame = wp.media({
            title: " انتخاب یا آپلود دیتاشیت",
            button: {
                text: "انتخاب",
            },
            multiple: false,
            library: {
                type: "application/pdf",
            },
        });

        mediaFrame.on("select", function() {
            const attachment = mediaFrame.state().get("selection").first().toJSON();
            document.getElementById("pdf_url").value = attachment.url;
        });
        mediaFrame.open();
    }
</script>