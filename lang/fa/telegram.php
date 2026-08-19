<?php

return [
    // پاسخ‌های بات
    'start_no_token' => 'لطفاً این بات را از طریق لینک صفحه تنظیمات حساب خود باز کنید.',
    'invalid_or_expired' => 'این لینک منقضی شده یا نامعتبر است. لطفاً از صفحه تنظیمات حساب خود یک لینک جدید بسازید.',
    'already_linked' => 'این حساب تلگرام قبلاً به کاربر دیگری متصل شده است.',
    'link_success' => 'حساب تلگرام شما با موفقیت متصل شد.',

    // /browse
    'browse_empty' => 'در حال حاضر هیچ آگهی‌ای موجود نیست.',
    'browse_item' => "#:id (:type) :title\n:origin ← :destination",

    // انتشار خودکار آگهی (Slice 11E-1)
    'publish_item' => "آگهی جدید منتشر شد!\n#:id (:type) :title\n:origin ← :destination",

    // اعلان شخصی نتیجه بازبینی (Phase 16B) — فقط برای مالک آگهی، هرگز به
    // گروه/کانال عمومی؛ هرگز شامل هویت مدیر بازبینی، یادداشت داخلی، یا هیچ
    // شناسه داخلی نمی‌شود.
    'notify_ad_approved' => 'خبر خوب! آگهی شما «:title» تأیید و منتشر شد.',
    'notify_ad_rejected' => "آگهی شما «:title» تأیید نشد.\nدلیل: :reason",
    'notify_ad_rejected_no_reason' => 'دلیلی ارائه نشده است.',

    // اعلان شخصی نتیجه بازبینی (Phase 16C) — فقط برای متقاضی، هرگز Staff؛
    // هرگز شامل هویت بازبین، یادداشت داخلی، اطلاعات پاسپورت/مدرک، یا شناسه
    // داخلی.
    'notify_verification_approved' => 'خبر خوب! درخواست Registered Traveler شما (:origin ← :destination) تأیید شد.',
    'notify_verification_rejected' => "درخواست Registered Traveler شما (:origin ← :destination) تأیید نشد.\nدلیل: :reason",
    'notify_verification_rejected_no_reason' => 'دلیلی ارائه نشده است.',

    // /pendingads، /pendingverifications (Slice 11F-1) — فقط Staff، فقط خواندنی
    'staff_not_authorized' => 'شما اجازه استفاده از این دستور را ندارید.',
    'staff_pendingads_empty' => 'در حال حاضر هیچ آگهی‌ای در انتظار بازبینی نیست.',
    'staff_pendingads_item' => "#:id (:type) :title\n:origin ← :destination\nمالک: :owner",
    'staff_pendingverifications_empty' => 'در حال حاضر هیچ درخواست احرازهویت مسافری در انتظار بازبینی نیست.',
    'staff_pendingverifications_item' => "#:id\n:origin ← :destination (:date)\nمالک: :owner",

    // /staffapprovead، /staffrejectad (Slice 11F-2) — فقط Staff
    'staff_invalid_advertisement_id' => 'لطفاً شناسه معتبر آگهی را وارد کنید، مثلاً /staffapprovead 42.',
    'staff_ad_not_found' => 'چنین آگهی‌ای پیدا نشد.',
    'staff_ad_not_pending' => 'این آگهی در حال حاضر در انتظار بازبینی نیست.',
    'staff_moderation_in_progress' => 'این آگهی هم‌اکنون در حال بازبینی است. لطفاً کمی بعد دوباره تلاش کنید.',
    'staff_invalid_reject_reason' => 'این دلیل معتبر نیست: :error',
    'staff_approve_success' => 'آگهی #:id تأیید و منتشر شد.',
    'staff_reject_success' => 'آگهی #:id رد شد.',

    // /staffapproveverification، /staffrejectverification (Slice 11F-3) — فقط Staff
    'staff_invalid_verification_id' => 'لطفاً شناسه معتبر درخواست را وارد کنید، مثلاً /staffapproveverification 42.',
    'staff_verification_not_found' => 'چنین درخواست احرازهویت مسافری پیدا نشد.',
    'staff_verification_not_pending' => 'این درخواست احرازهویت مسافر در حال حاضر در انتظار بازبینی نیست.',
    'staff_approve_verification_success' => 'درخواست احرازهویت مسافر #:id تأیید شد.',
    'staff_reject_verification_success' => 'درخواست احرازهویت مسافر #:id رد شد.',

    // /mystatus
    'not_linked' => 'حساب تلگرام شما هنوز متصل نشده است. صفحه تنظیمات حساب خود در وب‌سایت را باز کنید و از لینک ساخته‌شده برای اتصال استفاده کنید.',
    'mystatus_empty' => 'شما هیچ درخواست احرازهویت مسافر ندارید.',
    'mystatus_item' => "#:id [:status]\n:origin ← :destination (:date)",

    // /post (Slice 11C-B-1) — پرسش‌های مکالمه
    'post_draft_already_active' => 'شما یک Draft آگهی ناتمام دارید. برای لغو آن /cancel بزنید، یا به پاسخ‌دادن ادامه دهید تا تکمیل شود.',
    'post_no_active_draft' => 'هیچ Draft آگهی در حال انجامی ندارید.',
    'post_cancelled' => 'Draft آگهی شما لغو شد.',
    'post_invalid_value' => 'این مقدار معتبر نیست: :error لطفاً دوباره تلاش کنید.',
    'post_required_field' => 'این فیلد الزامی است و نمی‌توان آن را رد کرد. لطفاً یک مقدار وارد کنید.',
    'post_prompt_type' => 'نوع آگهی چیست؟ یکی از این‌ها را بفرستید: cargo، traveler، یا companion.',
    'post_prompt_title' => 'عنوان آگهی چیست؟',
    'post_prompt_origin_country' => 'کد کشور مبدأ (۲ حرف)، یا برای رد شدن - بفرستید.',
    'post_prompt_origin_city' => 'شهر مبدأ، یا برای رد شدن - بفرستید.',
    'post_prompt_destination_country' => 'کد کشور مقصد (۲ حرف)، یا برای رد شدن - بفرستید.',
    'post_prompt_destination_city' => 'شهر مقصد، یا برای رد شدن - بفرستید.',
    'post_prompt_travel_date' => 'تاریخ سفر (YYYY-MM-DD)، یا برای رد شدن - بفرستید.',
    'post_prompt_description' => 'توضیحات، یا برای رد شدن - بفرستید.',
    'post_prompt_price' => 'قیمت، یا برای رد شدن - بفرستید.',
    'post_prompt_currency' => 'واحد پول (مثلاً CAD)، یا برای رد شدن - بفرستید.',

    // /post — خلاصه در مرحله پایانی
    'post_summary_title' => 'لطفاً آگهی خود را بررسی کنید:',
    'post_summary_line' => ':field: :value',
    'post_summary_footer' => 'برای ثبت این آگهی /confirm بزنید، یا برای لغو /cancel بزنید.',
    'post_field_type' => 'نوع',
    'post_field_title' => 'عنوان',
    'post_field_origin_country' => 'کشور مبدأ',
    'post_field_origin_city' => 'شهر مبدأ',
    'post_field_destination_country' => 'کشور مقصد',
    'post_field_destination_city' => 'شهر مقصد',
    'post_field_travel_date' => 'تاریخ سفر',
    'post_field_description' => 'توضیحات',
    'post_field_price' => 'قیمت',
    'post_field_currency' => 'واحد پول',

    // /confirm (Slice 11C-B-2)
    'post_confirm_in_progress' => 'درخواست قبلی شما هنوز در حال پردازش است. لطفاً کمی صبر کنید و دوباره /confirm بزنید.',
    'post_confirm_unlinked' => 'حساب تلگرام شما دیگر به هیچ حساب سایتی متصل نیست. لطفاً دوباره از تنظیمات حساب خود آن را لینک کنید، سپس با /post دوباره شروع کنید.',
    'post_not_authorized' => 'حساب شما در حال حاضر اجازه ثبت آگهی ندارد. لطفاً وضعیت حساب خود را بررسی کنید و دوباره تلاش کنید.',
    'post_invalid_draft' => 'مشکلی در این Draft وجود دارد. لطفاً آن را با /cancel لغو کنید و با /post دوباره شروع کنید.',

    // /myads، /canceladvertisement، /confirmcancel، /abortcancel (Phase 16D)
    // — گردش‌کار لغو آگهی، فقط برای مالک
    'myads_title' => 'آگهی‌های قابل‌لغو شما:',
    'myads_empty' => 'در حال حاضر هیچ آگهی‌ای ندارید که قابل لغو باشد.',
    'myads_item' => "#:id (:type) :title [:status]",
    'myads_footer' => 'برای شروع لغو یکی از آگهی‌های بالا، /canceladvertisement <id> بفرستید.',
    'cancel_invalid_id' => 'لطفاً شناسه معتبر آگهی را وارد کنید، مثلاً /canceladvertisement 42.',
    'cancel_not_found' => 'هیچ آگهی قابل‌لغوی با این شناسه پیدا نشد.',
    'cancel_confirm_prompt' => 'آیا مطمئنید می‌خواهید «:title» را لغو کنید؟ برای ادامه /confirmcancel، یا برای انصراف /abortcancel بفرستید.',
    'cancel_confirm_in_progress' => 'درخواست قبلی شما هنوز در حال پردازش است. لطفاً کمی صبر کنید و دوباره /confirmcancel بزنید.',
    'cancel_nothing_pending' => 'هیچ لغو در انتظار تأییدی ندارید. برای دیدن آگهی‌های قابل‌لغو خود /myads بزنید.',
    'cancel_not_authorized' => 'شما اجازه لغو این آگهی را ندارید.',
    'cancel_not_cancelable' => 'این آگهی دیگر قابل لغو نیست.',
    'cancel_aborted' => 'لغو منصرف شد. آگهی شما تغییری نکرد.',
    'cancel_success' => 'آگهی «:title» شما لغو شد.',

    // /editads، /editad، /confirmedit، /abortedit (Phase 16E)
    // — گردش‌کار ویرایش آگهی، فقط برای مالک
    'edit_title' => 'آگهی‌های قابل‌ویرایش شما:',
    'edit_empty' => 'در حال حاضر هیچ آگهی‌ای ندارید که قابل ویرایش باشد.',
    'edit_item' => "#:id (:type) :title [:status]",
    'edit_footer' => 'برای شروع ویرایش یکی از آگهی‌های بالا، /editad <id> بفرستید.',
    'edit_invalid_id' => 'لطفاً شناسه معتبر آگهی را وارد کنید، مثلاً /editad 42.',
    'edit_not_found' => 'هیچ آگهی قابل‌ویرایشی با این شناسه پیدا نشد.',
    'edit_session_already_active' => 'شما یک ویرایش ناتمام دارید. برای ذخیره آن /confirmedit، یا برای لغو /abortedit بفرستید.',
    'edit_started' => 'در حال ویرایش «:title». در هر مرحله برای نگه‌داشتن مقدار فعلی - بفرستید.',
    'edit_prompt_type' => "نوع فعلی: :current\nنوع جدید (cargo، traveler، یا companion)، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_title' => "عنوان فعلی: :current\nعنوان جدید، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_origin_country' => "کشور مبدأ فعلی: :current\nکد کشور مبدأ جدید (۲ حرف)، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_origin_city' => "شهر مبدأ فعلی: :current\nشهر مبدأ جدید، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_destination_country' => "کشور مقصد فعلی: :current\nکد کشور مقصد جدید (۲ حرف)، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_destination_city' => "شهر مقصد فعلی: :current\nشهر مقصد جدید، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_travel_date' => "تاریخ سفر فعلی: :current\nتاریخ سفر جدید (YYYY-MM-DD)، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_description' => "توضیحات فعلی: :current\nتوضیحات جدید، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_price' => "قیمت فعلی: :current\nقیمت جدید، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_prompt_currency' => "واحد پول فعلی: :current\nواحد پول جدید (مثلاً CAD)، یا برای نگه‌داشتن مقدار فعلی - بفرستید.",
    'edit_invalid_value' => 'این مقدار معتبر نیست: :error لطفاً دوباره تلاش کنید.',
    'edit_no_active_session' => 'هیچ ویرایش آگهی در حال انجامی ندارید.',
    'edit_aborted' => 'ویرایش آگهی شما لغو شد. هیچ تغییری ذخیره نشد.',
    'edit_summary_title' => 'لطفاً تغییرات خود را بررسی کنید:',
    'edit_summary_line' => ':field: :old ← :new',
    'edit_summary_no_changes' => 'هیچ فیلدی تغییر نکرد.',
    'edit_summary_footer' => 'برای ذخیره این تغییرات /confirmedit بزنید، یا برای لغو /abortedit بزنید.',
    'edit_confirm_in_progress' => 'درخواست قبلی شما هنوز در حال پردازش است. لطفاً کمی صبر کنید و دوباره /confirmedit بزنید.',
    'edit_nothing_pending' => 'هیچ ویرایش در انتظار تأییدی ندارید. برای دیدن آگهی‌های قابل‌ویرایش خود /editads بزنید.',
    'edit_not_authorized' => 'شما اجازه ویرایش این آگهی را ندارید.',
    'edit_not_editable' => 'این آگهی دیگر قابل ویرایش نیست.',
    'edit_no_changes' => 'هیچ تغییری اعمال نشد، پس چیزی ذخیره نشد.',
    'edit_success' => 'آگهی «:title» شما به‌روزرسانی شد.',
    'edit_blocked_by_ad_draft' => 'شما یک Draft آگهی ناتمام دارید. قبل از شروع /editad، آن را با /confirm تکمیل یا با /cancel لغو کنید.',
    'edit_blocked_by_verify_draft' => 'شما یک درخواست Registered Traveler ناتمام دارید. قبل از شروع /editad، آن را با /confirmverification تکمیل یا با /cancelverification لغو کنید.',

    // /verify (Slice 11D-2) — پرسش‌های مکالمه
    'verify_blocked_by_ad_draft' => 'شما یک Draft آگهی ناتمام دارید. قبل از شروع /verify، آن را با /confirm تکمیل یا با /cancel لغو کنید.',
    'post_blocked_by_verify_draft' => 'شما یک درخواست Registered Traveler ناتمام دارید. قبل از شروع /post، آن را با /confirmverification تکمیل یا با /cancelverification لغو کنید.',
    'post_blocked_by_edit_draft' => 'شما یک ویرایش آگهی ناتمام دارید. قبل از شروع /post، آن را با /confirmedit تکمیل یا با /abortedit لغو کنید.',
    'verify_blocked_by_edit_draft' => 'شما یک ویرایش آگهی ناتمام دارید. قبل از شروع /verify، آن را با /confirmedit تکمیل یا با /abortedit لغو کنید.',
    'verify_draft_already_active' => 'شما یک درخواست Registered Traveler ناتمام دارید. برای لغو آن /cancelverification بزنید، یا به پاسخ‌دادن ادامه دهید تا تکمیل شود.',
    'verify_no_active_draft' => 'هیچ درخواست Registered Traveler در حال انجامی ندارید.',
    'verify_cancelled' => 'درخواست Registered Traveler شما لغو شد.',
    'verify_invalid_value' => 'این مقدار معتبر نیست: :error لطفاً دوباره تلاش کنید.',
    'verify_required_field' => 'این فیلد الزامی است و نمی‌توان آن را رد کرد. لطفاً یک مقدار وارد کنید.',
    'verify_prompt_origin_country' => 'کد کشور مبدأ (۲ حرف)، یا برای رد شدن - بفرستید.',
    'verify_prompt_origin_city' => 'شهر مبدأ، یا برای رد شدن - بفرستید.',
    'verify_prompt_destination_country' => 'کد کشور مقصد (۲ حرف)، یا برای رد شدن - بفرستید.',
    'verify_prompt_destination_city' => 'شهر مقصد، یا برای رد شدن - بفرستید.',
    'verify_prompt_flight_date' => 'تاریخ پرواز (YYYY-MM-DD).',
    'verify_prompt_contact_phone' => 'شماره تماس، یا برای رد شدن - بفرستید.',
    'verify_prompt_notes' => 'توضیحات اضافی، یا برای رد شدن - بفرستید.',

    // /verify — خلاصه در مرحله پایانی
    'verify_summary_title' => 'لطفاً درخواست Registered Traveler خود را بررسی کنید:',
    'verify_summary_line' => ':field: :value',
    'verify_summary_footer' => 'برای ثبت این درخواست /confirmverification بزنید، یا برای لغو /cancelverification بزنید.',
    'verify_field_origin_country' => 'کشور مبدأ',
    'verify_field_origin_city' => 'شهر مبدأ',
    'verify_field_destination_country' => 'کشور مقصد',
    'verify_field_destination_city' => 'شهر مقصد',
    'verify_field_flight_date' => 'تاریخ پرواز',
    'verify_field_contact_phone' => 'شماره تماس',
    'verify_field_notes' => 'توضیحات',

    // /confirmverification (Slice 11D-3)
    'verify_confirm_in_progress' => 'درخواست قبلی شما هنوز در حال پردازش است. لطفاً کمی صبر کنید و دوباره /confirmverification بزنید.',
    'verify_confirm_unlinked' => 'حساب تلگرام شما دیگر به هیچ حساب سایتی متصل نیست. لطفاً دوباره از تنظیمات حساب خود آن را لینک کنید، سپس با /verify دوباره شروع کنید.',
    'verify_not_authorized' => 'حساب شما در حال حاضر اجازه ثبت درخواست Registered Traveler ندارد. لطفاً وضعیت حساب خود را بررسی کنید و دوباره تلاش کنید.',
    'verify_invalid_draft' => 'مشکلی در این Draft وجود دارد. لطفاً آن را با /cancelverification لغو کنید و با /verify دوباره شروع کنید.',
    'verify_confirm_success' => 'درخواست Registered Traveler شما #:id ثبت شد. وضعیت فعلی: :status',

    // /cancelverification — لغو درخواست از قبل ثبت‌شده (Slice 11D-4)
    'verify_cancel_in_progress' => 'درخواست قبلی شما هنوز در حال پردازش است. لطفاً کمی صبر کنید و دوباره /cancelverification بزنید.',
    'verify_nothing_to_cancel' => 'در حال حاضر هیچ درخواست Registered Traveler قابل‌لغوی ندارید.',
    'verify_cancel_multiple' => 'شما بیش از یک درخواست قابل‌لغو دارید. با شماره‌ی همان درخواست پاسخ دهید، مثلاً /cancelverification 42:',
    'verify_cancel_multiple_footer' => 'برای لغو یکی از درخواست‌های بالا /cancelverification <id> بزنید.',
    'verify_cancel_candidate_line' => "#:id [:status]\n:origin ← :destination (:date)",
    'verify_cancel_not_found' => 'هیچ درخواست Registered Traveler قابل‌لغویی با این شماره پیدا نشد.',
    'verify_cancel_not_cancelable' => 'این درخواست دیگر قابل‌لغو نیست.',
    'verify_cancel_success' => 'درخواست Registered Traveler شما #:id لغو شد.',

    // صفحه اتصال (وب)
    'link_page_title' => 'اتصال حساب تلگرام',
    'link_instructions' => 'یک لینک یک‌بارمصرف بسازید و آن را باز کنید تا حساب تلگرام شما متصل شود.',
    'link_button' => 'ساخت لینک',
    'link_expires_note' => 'این لینک ظرف ۱۰ دقیقه منقضی می‌شود و فقط یک‌بار قابل استفاده است.',
    'link_unavailable' => 'اتصال تلگرام در حال حاضر در دسترس نیست.',
    'status_not_connected' => 'تلگرام متصل نیست',
    'status_connected' => 'تلگرام متصل است',
    'connect_cta' => 'اتصال به تلگرام',
    'reconnect_cta' => 'ایجاد لینک اتصال جدید',
    'reconnect_helper' => 'می‌توانید برای اتصال یک حساب تلگرام دیگر، لینک جدید ایجاد کنید. اتصال فعلی تا زمان تأیید لینک جدید فعال می‌ماند.',
    'activate_cta' => 'فعال‌سازی حساب با تلگرام',

    // صفحه فعال‌سازی تلگرام (Slice 4 — بازطراحی ثبت‌نام کولباری)
    'activation_page_title' => 'فعال‌سازی تلگرام',
    'activation_intro' => 'برای فعال‌سازی حساب خود، یک کد یک‌بارمصرف از بات تلگرام کولباری دریافت کنید.',
    'activation_send_button' => 'ارسال کد فعال‌سازی',
    'activation_resend_button' => 'ارسال مجدد کد',
    'activation_code_sent' => 'یک کد به تلگرام شما ارسال شد. این کد ظرف ۱۰ دقیقه منقضی می‌شود.',
    'activation_code_label' => 'کد فعال‌سازی',
    'activation_verify_button' => 'فعال‌سازی',
    'activation_resend_cooldown' => 'می‌توانید تا :seconds ثانیه دیگر کد جدید درخواست کنید.',
    'activation_code_message' => "کد فعال‌سازی کولباری شما: :code\nاین کد ظرف :minutes دقیقه منقضی می‌شود. این کد را با کسی به اشتراک نگذارید.",

    // پیام‌های خطای فعال‌سازی — رجوع به App\Exceptions\Telegram\TelegramActivationException
    'activation_already_activated' => 'حساب شما قبلاً در تلگرام فعال شده است.',
    'activation_not_eligible' => 'لطفاً ابتدا ایمیل خود را تأیید و پروفایل خود را تکمیل کنید.',
    'activation_not_linked' => 'لطفاً ابتدا حساب تلگرام خود را متصل کنید.',
    'activation_cooldown_active' => 'لطفاً پیش از درخواست کد جدید کمی صبر کنید.',
    'activation_invalid_or_expired' => 'این کد نامعتبر یا منقضی شده است. لطفاً یک کد جدید درخواست کنید.',
    'activation_invalid_code' => 'کد نادرست است. لطفاً دوباره تلاش کنید.',
    'activation_max_attempts_exceeded' => 'تعداد تلاش‌های نادرست بیش از حد مجاز است. لطفاً یک کد جدید درخواست کنید.',
];
