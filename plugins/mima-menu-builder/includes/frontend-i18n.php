<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

if ( ! function_exists( 'mimamenu_get_current_frontend_lang' ) ) {
    function mimamenu_get_current_frontend_lang(): string {
        $active_languages = get_option( 'mimamenu_active_languages', array( 'en' ) );
        if ( is_string( $active_languages ) ) {
            $active_languages = preg_split( '/[,\s]+/', $active_languages, -1, PREG_SPLIT_NO_EMPTY );
        }
        $active_languages = array_values( array_filter( array_map( 'strtolower', (array) $active_languages ) ) );
        if ( empty( $active_languages ) ) {
            $active_languages = array( 'en' );
        }

        $requested = '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language switch parameter.
        if ( isset( $_GET['lang'] ) ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only language switch parameter.
            $requested = strtolower( sanitize_text_field( wp_unslash( $_GET['lang'] ) ) );
        }

        if ( '' === $requested && isset( $_COOKIE['mimamenu_lang'] ) ) {
            $requested = strtolower( sanitize_text_field( wp_unslash( $_COOKIE['mimamenu_lang'] ) ) );
        }

        return in_array( $requested, $active_languages, true ) ? $requested : (string) $active_languages[0];
    }
}

if ( ! function_exists( 'mimamenu_frontend_is_rtl_lang' ) ) {
    function mimamenu_frontend_is_rtl_lang( string $lang ): bool {
        $base = strtolower( substr( trim( $lang ), 0, 2 ) );
        return in_array( $base, array( 'ar', 'fa', 'ur', 'he', 'ku', 'ps' ), true );
    }
}

if ( ! function_exists( 'mimamenu_frontend_i18n_labels' ) ) {
    function mimamenu_frontend_i18n_labels( string $lang = '' ): array {
        $lang = strtolower( $lang ?: mimamenu_get_current_frontend_lang() );
        $base = strtolower( substr( $lang, 0, 2 ) );

        $en = array(
            'all' => 'All',
            'item' => 'item',
            'items' => 'items',
            'add' => 'Add',
            'addToCart' => 'Add to Cart',
            'updateCart' => 'Update Cart',
            'addedToCart' => 'Added to cart',
            'cartUpdated' => 'Cart updated',
            'cart' => 'Cart',
            'clear' => 'Clear',
            'goToCheckout' => 'Go to checkout',
            'select' => 'Select',
            'selectYourLocation' => 'Select your location',
            'selectDeliveryAddress' => 'Select your delivery address',
            'locateMe' => 'Locate me',
            'checkout' => 'Checkout',
            'backToMenu' => 'Back to menu',
            'continue' => 'Continue',
            'close' => 'Close',
            'delivery' => 'Delivery',
            'pickup' => 'Pickup',
            'deliveryFee' => 'Delivery fee:',
            'deliveryLocation' => 'Delivery Location',
            'deliveryAddress' => 'Delivery Address',
            'pickupDetails' => 'Pickup Details',
            'pickupOrderMessage' => 'Pickup order. Please come to the restaurant at your selected time.',
            'orderType' => 'Order type',
            'customerDetails' => 'Customer Details',
            'name' => 'Name',
            'phone' => 'Phone',
            'phoneNumber' => 'Phone Number',
            'address' => 'Address',
            'paymentMethod' => 'Payment Method',
            'orderSummary' => 'Order Summary',
            'subtotal' => 'Subtotal',
            'total' => 'Total',
            'placeOrder' => 'Place Order',
            'cashOnDelivery' => 'Cash on Delivery',
            'cashOnDeliveryDesc' => 'Pay with cash when your order arrives.',
            'cardOnDelivery' => 'Card on Delivery',
            'cardOnDeliveryDesc' => 'Pay by card when your order arrives.',
            'specialRequest' => 'Special Request',
            'specialRequestOptional' => 'optional',
            'addSpecialRequest' => '+ Add special request',
            'editSpecialRequest' => 'Edit special request',
            'addRequest' => 'Add Request',
            'saveRequest' => 'Save Request',
            'requestPlaceholder' => 'Leave any instructions to the restaurant',
            'choose' => 'Choose',
            'chooseOne' => 'Choose 1',
            'chooseAtLeast' => 'Choose at least %s',
            'chooseAtLeastUpTo' => 'Choose at least %1$s (up to %2$s)',
            'chooseUpTo' => 'Choose up to %s',
            'addOns' => 'Add-ons',
            'option' => 'Option',
            'bestSeller' => 'BEST SELLER',
            'noItemsInCategory' => 'No items in this category.',
            'chooseDateTime' => 'Choose a date and time within the next 7 days during working hours.',
            'checkoutUnavailable' => 'Checkout is not available.',
            'cartEmpty' => 'Your cart is empty.',
            'outOfDeliveryArea' => 'Out of delivery area',
            'missingLocation' => 'Select your delivery location first',
            'minimumOrderFor' => 'Minimum order for %1$s is %2$s %3$s',
            'minimumOrder' => 'Minimum order is %1$s %2$s',
            'submitting' => 'Submitting...',
            'movePinToSelect' => 'Move the pin to select a location.',
            'selectDeliveryLocation' => 'Select your delivery location.',
            'chooseValidLocation' => 'Choose a valid location on the map to continue.',
            'outsideDeliveryZone' => 'Outside delivery zone',
            'deliverInsideZones' => 'We currently deliver only inside your saved zones.',
            'aboutDistanceFromRestaurant' => 'About %s km from the restaurant.',
            'etaMinutes' => 'ETA %s min',
            'deliveryZone' => 'Delivery zone',
            'noSavedAddresses' => 'No saved addresses yet.',
            'requiredFields' => 'Please check the required fields.',
            'orderFailed' => 'Something went wrong. Please try again.',
            'confirmLocation' => 'Confirm Location',
            'searchLocation' => 'Search location',
            'useMyLocation' => 'Use my location',
            'selectAddress' => 'Select address',
            'changeAddress' => 'Change address',
            'preOrder' => 'Pre-order',
            'orderNow' => 'Order now',
            'orderForLater' => 'Order for later',
            'orderTime' => 'Order Time',
            'scheduleUnavailable' => 'Schedule info unavailable. You can still choose Pre-Order.',
            'noAvailableDates' => 'No available dates',
            'noAvailableTimes' => 'No available times',
            'preOrderUnavailable' => 'Pre-order is currently not available.',
            'orderSentImmediately' => 'Order will be sent immediately.',
            'orderingUnavailable' => 'Ordering is not available',
            'orderingDisabled' => 'Ordering is disabled',
            'namePhoneRequired' => 'Please enter your name and phone',
            'locationPermissionDisabled' => 'Location permission is disabled. Please allow it in your browser settings.',
            'loginToUseSavedAddresses' => 'Please login to use saved addresses',
            'use' => 'Use',
            'addressSaved' => 'Address saved',
            'pickOnMap' => 'Pick on map',
            'fixDeliveryZone' => 'Please fix delivery zone details',
            'addressName' => 'Address Name',
            'placeType' => 'Place Type',
            'buildingNumber' => 'Building Number',
            'doorNumber' => 'Name / Number on door',
            'driverInstructions' => 'Other instructions for the driver',
            'preferredContactMethod' => 'Preferred contact method',
            'order' => 'Order',
            'waiting' => 'Waiting',
            'onTheWay' => 'On the way',
            'completed' => 'Completed',
            'waitingForConfirmation' => 'Waiting for confirmation',
            'preparing' => 'Preparing',
            'ready' => 'Ready',
            'outForDelivery' => 'Out for delivery',
            'delivered' => 'Delivered',
            'cancelled' => 'Cancelled',
            'rejected' => 'Rejected',
            'statusWaitingMessage' => 'We’re confirming your order.',
            'statusPreparingMessage' => 'The kitchen is cooking your order.',
            'statusReadyMessage' => 'Your order is ready.',
            'statusReadyPickupMessage' => 'Ready for pickup.',
            'statusOutMessage' => 'Driver is on the way.',
            'statusDeliveredMessage' => 'Enjoy your meal!',
            'orderCancelledMessage' => 'This order was cancelled.',
            'orderRejectedMessage' => 'This order was rejected.',
            'specialRequestSaved' => 'Special request saved',
            'specialRequestRemoved' => 'Special request removed',
        );

        $translations = array(
            'ar' => array(
                'all' => 'الكل', 'item' => 'عنصر', 'items' => 'عناصر', 'add' => 'إضافة',
                'addToCart' => 'أضف إلى السلة', 'updateCart' => 'تحديث السلة', 'addedToCart' => 'تمت الإضافة إلى السلة', 'cartUpdated' => 'تم تحديث السلة',
                'cart' => 'السلة', 'clear' => 'مسح', 'goToCheckout' => 'إتمام الطلب', 'select' => 'اختر', 'selectYourLocation' => 'اختر موقعك', 'selectDeliveryAddress' => 'اختر عنوان التوصيل', 'locateMe' => 'حدد موقعي', 'checkout' => 'إتمام الطلب', 'backToMenu' => 'العودة إلى القائمة', 'continue' => 'متابعة', 'close' => 'إغلاق',
                'delivery' => 'توصيل', 'pickup' => 'استلام', 'deliveryFee' => 'رسوم التوصيل:', 'deliveryLocation' => 'موقع التوصيل', 'deliveryAddress' => 'عنوان التوصيل',
                'pickupDetails' => 'تفاصيل الاستلام', 'pickupOrderMessage' => 'طلب استلام. يرجى الحضور إلى المطعم في الوقت المحدد.', 'orderType' => 'نوع الطلب',
                'customerDetails' => 'بيانات العميل', 'name' => 'الاسم', 'phone' => 'رقم الهاتف', 'phoneNumber' => 'رقم الهاتف', 'address' => 'العنوان', 'paymentMethod' => 'طريقة الدفع',
                'orderSummary' => 'ملخص الطلب', 'subtotal' => 'المجموع الفرعي', 'total' => 'الإجمالي', 'placeOrder' => 'إرسال الطلب',
                'cashOnDelivery' => 'الدفع نقداً عند الاستلام', 'cashOnDeliveryDesc' => 'ادفع نقداً عند وصول الطلب.', 'cardOnDelivery' => 'الدفع بالبطاقة عند الاستلام', 'cardOnDeliveryDesc' => 'ادفع بالبطاقة عند وصول الطلب.',
                'specialRequest' => 'طلب خاص', 'specialRequestOptional' => 'اختياري', 'addSpecialRequest' => '+ أضف طلباً خاصاً', 'editSpecialRequest' => 'تعديل الطلب الخاص',
                'addRequest' => 'إضافة الطلب', 'saveRequest' => 'حفظ الطلب', 'requestPlaceholder' => 'اكتب أي ملاحظات للمطعم',
                'choose' => 'اختر', 'chooseOne' => 'اختر 1', 'chooseAtLeast' => 'اختر على الأقل %s', 'chooseAtLeastUpTo' => 'اختر على الأقل %1$s (حتى %2$s)', 'chooseUpTo' => 'اختر حتى %s',
                'addOns' => 'الإضافات', 'option' => 'خيار', 'bestSeller' => 'الأكثر مبيعاً', 'noItemsInCategory' => 'لا توجد عناصر في هذه الفئة.',
                'chooseDateTime' => 'اختر تاريخاً ووقتاً خلال الأيام السبعة القادمة ضمن ساعات العمل.', 'checkoutUnavailable' => 'إتمام الطلب غير متاح حالياً.', 'cartEmpty' => 'السلة فارغة.',
                'outOfDeliveryArea' => 'خارج منطقة التوصيل',
                'missingLocation' => 'اختر موقع التوصيل أولاً',
                'minimumOrderFor' => 'الحد الأدنى للطلب في %1$s هو %2$s %3$s',
                'minimumOrder' => 'الحد الأدنى للطلب هو %1$s %2$s',
                'submitting' => 'جاري الإرسال...',
                'movePinToSelect' => 'حرّك المؤشر لاختيار الموقع.',
                'selectDeliveryLocation' => 'اختر موقع التوصيل.',
                'chooseValidLocation' => 'اختر موقعاً صحيحاً على الخريطة للمتابعة.',
                'outsideDeliveryZone' => 'خارج منطقة التوصيل',
                'deliverInsideZones' => 'نقوم بالتوصيل حالياً داخل المناطق المحفوظة فقط.',
                'aboutDistanceFromRestaurant' => 'يبعد حوالي %s كم عن المطعم.',
                'etaMinutes' => 'الوقت المتوقع %s دقيقة',
                'deliveryZone' => 'منطقة التوصيل',
                'noSavedAddresses' => 'لا توجد عناوين محفوظة بعد.',
                'requiredFields' => 'يرجى التحقق من الحقول المطلوبة.', 'orderFailed' => 'حدث خطأ. يرجى المحاولة مرة أخرى.',
                'confirmLocation' => 'تأكيد الموقع', 'searchLocation' => 'البحث عن موقع', 'useMyLocation' => 'استخدم موقعي', 'selectAddress' => 'اختر العنوان', 'changeAddress' => 'تغيير العنوان',
                'preOrder' => 'طلب مسبق', 'orderNow' => 'اطلب الآن', 'orderForLater' => 'اطلب لاحقاً',
                'orderTime' => 'وقت الطلب', 'scheduleUnavailable' => 'معلومات الجدولة غير متاحة. يمكنك اختيار الطلب المسبق.', 'noAvailableDates' => 'لا توجد تواريخ متاحة', 'noAvailableTimes' => 'لا توجد أوقات متاحة',
                'preOrderUnavailable' => 'الطلب المسبق غير متاح حالياً.', 'orderSentImmediately' => 'سيتم إرسال الطلب فوراً.', 'orderingUnavailable' => 'الطلب غير متاح حالياً', 'orderingDisabled' => 'تم تعطيل الطلب',
                'namePhoneRequired' => 'يرجى إدخال الاسم ورقم الهاتف', 'locationPermissionDisabled' => 'إذن الموقع معطل. يرجى السماح به من إعدادات المتصفح.', 'loginToUseSavedAddresses' => 'يرجى تسجيل الدخول لاستخدام العناوين المحفوظة',
                'use' => 'استخدام', 'addressSaved' => 'تم حفظ العنوان', 'pickOnMap' => 'اختر من الخريطة', 'fixDeliveryZone' => 'يرجى التحقق من تفاصيل منطقة التوصيل',
                'addressName' => 'اسم العنوان', 'placeType' => 'نوع المكان', 'buildingNumber' => 'رقم المبنى', 'doorNumber' => 'الاسم / الرقم على الباب', 'driverInstructions' => 'ملاحظات أخرى للسائق', 'preferredContactMethod' => 'طريقة التواصل المفضلة', 'order' => 'الطلب', 'waiting' => 'انتظار', 'onTheWay' => 'في الطريق', 'completed' => 'مكتمل', 'waitingForConfirmation' => 'بانتظار التأكيد', 'preparing' => 'قيد التحضير', 'ready' => 'جاهز', 'outForDelivery' => 'في الطريق', 'delivered' => 'تم التوصيل', 'cancelled' => 'ملغي', 'rejected' => 'مرفوض', 'statusWaitingMessage' => 'جاري تأكيد طلبك.', 'statusPreparingMessage' => 'المطبخ يقوم بتحضير طلبك.', 'statusReadyMessage' => 'طلبك جاهز.', 'statusReadyPickupMessage' => 'جاهز للاستلام.', 'statusOutMessage' => 'السائق في الطريق.', 'statusDeliveredMessage' => 'بالعافية!', 'orderCancelledMessage' => 'تم إلغاء هذا الطلب.', 'orderRejectedMessage' => 'تم رفض هذا الطلب.',
            ),
            'fa' => array(
                'all' => 'همه', 'item' => 'مورد', 'items' => 'موارد', 'add' => 'افزودن',
                'addToCart' => 'افزودن به سبد', 'updateCart' => 'به‌روزرسانی سبد', 'addedToCart' => 'به سبد اضافه شد', 'cartUpdated' => 'سبد به‌روزرسانی شد',
                'cart' => 'سبد خرید', 'clear' => 'پاک کردن', 'goToCheckout' => 'رفتن به پرداخت', 'select' => 'انتخاب کنید', 'selectYourLocation' => 'موقعیت خود را انتخاب کنید', 'selectDeliveryAddress' => 'آدرس ارسال را انتخاب کنید', 'locateMe' => 'موقعیت من', 'checkout' => 'تکمیل سفارش', 'backToMenu' => 'بازگشت به منو', 'continue' => 'ادامه', 'close' => 'بستن',
                'delivery' => 'ارسال', 'pickup' => 'تحویل حضوری', 'deliveryFee' => 'هزینه ارسال:', 'deliveryLocation' => 'موقعیت ارسال', 'deliveryAddress' => 'آدرس ارسال',
                'pickupDetails' => 'جزئیات تحویل حضوری', 'pickupOrderMessage' => 'سفارش تحویل حضوری است. لطفاً در زمان انتخاب‌شده به رستوران مراجعه کنید.', 'orderType' => 'نوع سفارش',
                'customerDetails' => 'اطلاعات مشتری', 'name' => 'نام', 'phone' => 'شماره تماس', 'phoneNumber' => 'شماره تماس', 'address' => 'آدرس', 'paymentMethod' => 'روش پرداخت',
                'orderSummary' => 'خلاصه سفارش', 'subtotal' => 'جمع جزء', 'total' => 'جمع کل', 'placeOrder' => 'ثبت سفارش',
                'cashOnDelivery' => 'پرداخت نقدی هنگام تحویل', 'cashOnDeliveryDesc' => 'هنگام تحویل سفارش نقدی پرداخت کنید.', 'cardOnDelivery' => 'پرداخت با کارت هنگام تحویل', 'cardOnDeliveryDesc' => 'هنگام تحویل سفارش با کارت پرداخت کنید.',
                'specialRequest' => 'درخواست ویژه', 'specialRequestOptional' => 'اختیاری', 'addSpecialRequest' => '+ افزودن درخواست ویژه', 'editSpecialRequest' => 'ویرایش درخواست ویژه',
                'addRequest' => 'افزودن درخواست', 'saveRequest' => 'ذخیره درخواست', 'requestPlaceholder' => 'توضیحات مورد نظر خود را برای رستوران بنویسید',
                'choose' => 'انتخاب کنید', 'chooseOne' => '۱ مورد انتخاب کنید', 'chooseAtLeast' => 'حداقل %s مورد انتخاب کنید', 'chooseAtLeastUpTo' => 'حداقل %1$s مورد انتخاب کنید (تا %2$s)', 'chooseUpTo' => 'تا %s مورد انتخاب کنید',
                'addOns' => 'افزودنی‌ها', 'option' => 'گزینه', 'bestSeller' => 'پرفروش', 'noItemsInCategory' => 'موردی در این دسته وجود ندارد.',
                'chooseDateTime' => 'یک تاریخ و زمان در ۷ روز آینده و داخل ساعات کاری انتخاب کنید.', 'checkoutUnavailable' => 'تکمیل سفارش در دسترس نیست.', 'cartEmpty' => 'سبد خرید خالی است.',
                'outOfDeliveryArea' => 'خارج از محدوده ارسال',
                'missingLocation' => 'اول موقعیت ارسال را انتخاب کنید',
                'minimumOrderFor' => 'حداقل سفارش برای %1$s برابر %2$s %3$s است',
                'minimumOrder' => 'حداقل سفارش %1$s %2$s است',
                'submitting' => 'در حال ارسال...',
                'movePinToSelect' => 'نشانگر را برای انتخاب موقعیت جابه‌جا کنید.',
                'selectDeliveryLocation' => 'موقعیت ارسال را انتخاب کنید.',
                'chooseValidLocation' => 'برای ادامه، یک موقعیت معتبر روی نقشه انتخاب کنید.',
                'outsideDeliveryZone' => 'خارج از محدوده ارسال',
                'deliverInsideZones' => 'در حال حاضر فقط داخل محدوده‌های ذخیره‌شده ارسال داریم.',
                'aboutDistanceFromRestaurant' => 'حدود %s کیلومتر از رستوران فاصله دارد.',
                'etaMinutes' => 'زمان تقریبی %s دقیقه',
                'deliveryZone' => 'محدوده ارسال',
                'noSavedAddresses' => 'هنوز آدرس ذخیره‌شده‌ای وجود ندارد.',
                'requiredFields' => 'لطفاً فیلدهای ضروری را بررسی کنید.', 'orderFailed' => 'مشکلی پیش آمد. دوباره تلاش کنید.',
                'confirmLocation' => 'تأیید موقعیت', 'searchLocation' => 'جستجوی موقعیت', 'useMyLocation' => 'استفاده از موقعیت من', 'selectAddress' => 'انتخاب آدرس', 'changeAddress' => 'تغییر آدرس',
                'preOrder' => 'پیش‌سفارش', 'orderNow' => 'سفارش الان', 'orderForLater' => 'سفارش برای بعد',
                'orderTime' => 'زمان سفارش', 'scheduleUnavailable' => 'اطلاعات زمان‌بندی در دسترس نیست. می‌توانید پیش‌سفارش را انتخاب کنید.', 'noAvailableDates' => 'تاریخ در دسترس نیست', 'noAvailableTimes' => 'زمان در دسترس نیست',
                'preOrderUnavailable' => 'پیش‌سفارش در حال حاضر در دسترس نیست.', 'orderSentImmediately' => 'سفارش بلافاصله ارسال می‌شود.', 'orderingUnavailable' => 'سفارش‌گیری در دسترس نیست', 'orderingDisabled' => 'سفارش‌گیری غیرفعال است',
                'namePhoneRequired' => 'لطفاً نام و شماره تماس را وارد کنید', 'locationPermissionDisabled' => 'دسترسی موقعیت غیرفعال است. لطفاً در تنظیمات مرورگر اجازه دهید.', 'loginToUseSavedAddresses' => 'برای استفاده از آدرس‌های ذخیره‌شده وارد شوید',
                'use' => 'استفاده', 'addressSaved' => 'آدرس ذخیره شد', 'pickOnMap' => 'انتخاب روی نقشه', 'fixDeliveryZone' => 'لطفاً جزئیات محدوده ارسال را بررسی کنید',
                'addressName' => 'نام آدرس', 'placeType' => 'نوع مکان', 'buildingNumber' => 'شماره ساختمان', 'doorNumber' => 'نام / شماره روی در', 'driverInstructions' => 'توضیحات دیگر برای راننده', 'preferredContactMethod' => 'روش تماس ترجیحی', 'order' => 'سفارش', 'waiting' => 'در انتظار', 'onTheWay' => 'در مسیر', 'completed' => 'تکمیل شد', 'waitingForConfirmation' => 'در انتظار تأیید', 'preparing' => 'در حال آماده‌سازی', 'ready' => 'آماده', 'outForDelivery' => 'در مسیر ارسال', 'delivered' => 'تحویل شد', 'cancelled' => 'لغو شد', 'rejected' => 'رد شد', 'statusWaitingMessage' => 'در حال تأیید سفارش شما هستیم.', 'statusPreparingMessage' => 'آشپزخانه در حال آماده‌سازی سفارش شماست.', 'statusReadyMessage' => 'سفارش شما آماده است.', 'statusReadyPickupMessage' => 'سفارش برای تحویل حضوری آماده است.', 'statusOutMessage' => 'راننده در مسیر است.', 'statusDeliveredMessage' => 'نوش جان!', 'orderCancelledMessage' => 'این سفارش لغو شد.', 'orderRejectedMessage' => 'این سفارش رد شد.', 'specialRequestSaved' => 'درخواست ویژه ذخیره شد', 'specialRequestRemoved' => 'درخواست ویژه حذف شد',
            ),
            'ur' => array('all' => 'سب', 'add' => 'شامل کریں', 'addToCart' => 'کارٹ میں شامل کریں', 'cart' => 'کارٹ', 'checkout' => 'چیک آؤٹ', 'delivery' => 'ڈیلیوری', 'pickup' => 'پک اپ', 'specialRequest' => 'خاص درخواست', 'chooseOne' => '1 منتخب کریں', 'bestSeller' => 'بہترین فروخت'),
            'he' => array('all' => 'הכול', 'add' => 'הוסף', 'addToCart' => 'הוסף לעגלה', 'cart' => 'עגלה', 'checkout' => 'תשלום', 'delivery' => 'משלוח', 'pickup' => 'איסוף', 'specialRequest' => 'בקשה מיוחדת', 'chooseOne' => 'בחר 1', 'bestSeller' => 'רב־מכר'),
            'tr' => array('all' => 'Tümü', 'add' => 'Ekle', 'addToCart' => 'Sepete ekle', 'cart' => 'Sepet', 'checkout' => 'Ödeme', 'delivery' => 'Teslimat', 'pickup' => 'Gel al', 'specialRequest' => 'Özel istek', 'chooseOne' => '1 seçin', 'bestSeller' => 'Çok Satan'),
            'fr' => array('all' => 'Tous', 'add' => 'Ajouter', 'addToCart' => 'Ajouter au panier', 'cart' => 'Panier', 'checkout' => 'Commande', 'delivery' => 'Livraison', 'pickup' => 'À emporter', 'specialRequest' => 'Demande spéciale', 'chooseOne' => 'Choisir 1', 'bestSeller' => 'Meilleure vente'),
            'de' => array('all' => 'Alle', 'add' => 'Hinzufügen', 'addToCart' => 'In den Warenkorb', 'cart' => 'Warenkorb', 'checkout' => 'Kasse', 'delivery' => 'Lieferung', 'pickup' => 'Abholung', 'specialRequest' => 'Sonderwunsch', 'chooseOne' => '1 auswählen', 'bestSeller' => 'Bestseller'),
            'it' => array('all' => 'Tutti', 'add' => 'Aggiungi', 'addToCart' => 'Aggiungi al carrello', 'cart' => 'Carrello', 'checkout' => 'Checkout', 'delivery' => 'Consegna', 'pickup' => 'Ritiro', 'specialRequest' => 'Richiesta speciale', 'chooseOne' => 'Scegli 1', 'bestSeller' => 'Più venduto'),
            'es' => array('all' => 'Todos', 'add' => 'Añadir', 'addToCart' => 'Añadir al carrito', 'cart' => 'Carrito', 'checkout' => 'Checkout', 'delivery' => 'Entrega', 'pickup' => 'Recoger', 'specialRequest' => 'Solicitud especial', 'chooseOne' => 'Elige 1', 'bestSeller' => 'Más vendido'),
            'ru' => array('all' => 'Все', 'add' => 'Добавить', 'addToCart' => 'В корзину', 'cart' => 'Корзина', 'checkout' => 'Оформление', 'delivery' => 'Доставка', 'pickup' => 'Самовывоз', 'specialRequest' => 'Особая просьба', 'chooseOne' => 'Выберите 1', 'bestSeller' => 'Хит продаж'),
            'pt' => array('all' => 'Todos', 'add' => 'Adicionar', 'addToCart' => 'Adicionar ao carrinho', 'cart' => 'Carrinho', 'checkout' => 'Finalizar', 'delivery' => 'Entrega', 'pickup' => 'Retirada', 'specialRequest' => 'Pedido especial', 'chooseOne' => 'Escolha 1', 'bestSeller' => 'Mais vendido'),
        );

        $labels = array_merge( $en, $translations[ $base ] ?? array(), $translations[ $lang ] ?? array() );
        $labels['lang'] = $lang;
        $labels['langBase'] = $base;
        $labels['isRtl'] = mimamenu_frontend_is_rtl_lang( $lang );

        return apply_filters( 'mimamenu_frontend_i18n_labels', $labels, $lang );
    }
}


if ( ! function_exists( 'mimamenu_frontend_i18n_all_labels' ) ) {
    function mimamenu_frontend_i18n_all_labels( array $languages = array() ): array {
        if ( empty( $languages ) ) {
            $languages = get_option( 'mimamenu_active_languages', array( 'en' ) );
        }

        $map = array();
        foreach ( (array) $languages as $language ) {
            $code = strtolower( sanitize_key( (string) $language ) );
            if ( '' === $code ) {
                continue;
            }
            $base = strtolower( substr( $code, 0, 2 ) );
            $labels = mimamenu_frontend_i18n_labels( $code );
            $map[ $code ] = $labels;
            $map[ $base ] = $labels;
        }

        if ( empty( $map['en'] ) ) {
            $map['en'] = mimamenu_frontend_i18n_labels( 'en' );
        }

        return $map;
    }
}

if ( ! function_exists( 'mimamenu_frontend_label' ) ) {
    function mimamenu_frontend_label( string $key, string $lang = '' ): string {
        $labels = mimamenu_frontend_i18n_labels( $lang );
        return isset( $labels[ $key ] ) ? (string) $labels[ $key ] : $key;
    }
}
