<?php
/**
 * Add any missing Persian translations to the fa_IR PO file.
 *
 * Usage: php tools/complete-po.php
 */

$po_file = dirname( __DIR__ ) . '/languages/arvan-reseller-plugin-fa_IR.po';

$add = array(
    // Admin — sections & fields
    'Access Token' => 'توکن دسترسی',
    'Access Token Validation' => 'اعتبارسنجی توکن دسترسی',
    'Arvancloud API Keys' => 'کلیدهای API آروان‌کلود',
    'API Keys' => 'کلیدهای API',
    'Billing Settings' => 'تنظیمات صورتحساب',
    'Branding & Business Info' => 'برندینگ و اطلاعات کسب‌وکار',
    'Label' => 'برچسب',
    'Manage multiple Arvancloud API keys. Assign a label to each key for easy identification. The first active key is used for API calls.' => 'چندین کلید API آروان‌کلود را مدیریت کنید. برای شناسایی آسان به هر کلید یک برچسب بدهید. اولین کلید فعال برای فراخوانی‌های API استفاده می‌شود.',
    'Add multiple Arvancloud API keys with labels. The first key is used by default for all API calls.' => 'چندین کلید API آروان‌کلود همراه با برچسب اضافه کنید. کلید اول به‌صورت پیش‌فرض برای همه فراخوانی‌های API استفاده می‌شود.',
    'Enter your authorized access token to activate reseller features. The token is verified against a secure hash file.' => 'برای فعال‌سازی امکانات ریسلر، توکن دسترسی مجاز خود را وارد کنید. توکن در برابر فایل هش امن اعتبارسنجی می‌شود.',
    'Enter your authorized access token. This is validated against the secure hash file before activating reseller features.' => 'توکن دسترسی مجاز خود را وارد کنید. این توکن پیش از فعال‌سازی امکانات ریسلر در برابر فایل هش امن اعتبارسنجی می‌شود.',
    'Your Business Name' => 'نام کسب‌وکار شما',
    'Tell your customers about your reseller business...' => 'درباره کسب‌وکار ریسلر خود به مشتریان بگویید...',
    "Phone: +98-xxx-xxxxxxx\nEmail: support@example.com\nTelegram: @example" => "تلفن: +98-xxx-xxxxxxx\nایمیل: support@example.com\nتلگرام: @example",

    // Admin — reporting pages
    'Create missing demo pages?' => 'برگه‌های نمونه مفقود ایجاد شوند؟',
    'Edit' => 'ویرایش',
    'Page' => 'صفحه',
    'Shortcode' => 'شورت‌کد',
    'User ID' => 'شناسه کاربر',

    // Agent / tools / services
    'Arvan Smart Assistant' => 'دستیار هوشمند آروان',
    "Hello! 👋 I'm the Arvan Smart Assistant. I can help you manage your services and wallet. How can I help you?" => 'سلام! 👋 من دستیار هوشمند آروان هستم. می‌توانم در مدیریت سرویس‌ها و کیف پول شما کمک کنم. چطور می‌توانم کمکتان کنم؟',
    'Agent API is not configured. Please set the endpoint and key under Settings > Arvan Reseller.' => 'API ایجنت پیکربندی نشده است. لطفاً endpoint و کلید را در تنظیمات > ریسلر آروان تعیین کنید.',
    'Amount must be a positive number.' => 'مبلغ باید عددی مثبت باشد.',
    'Authentication required. Please log in.' => 'احراز هویت لازم است. لطفاً وارد شوید.',
    'Arvancloud API key is not configured. Please set it under Settings > Arvan Reseller.' => 'کلید API آروان‌کلود پیکربندی نشده است. لطفاً آن را در تنظیمات > ریسلر آروان تعیین کنید.',
    'Arvancloud did not return a resource ID.' => 'آروان‌کلود شناسه منبعی برنگرداند.',
    'Connection error.' => 'خطای اتصال.',
    'Error processing server response.' => 'خطا در پردازش پاسخ سرور.',
    'Failed to insert usage log.' => 'ثبت گزارش مصرف ناموفق بود.',
    'Failed to save service record.' => 'ذخیره رکورد سرویس ناموفق بود.',
    "Hi %s,\n\n" => "سلام %s،\n\n",
    'I reached the maximum number of tool-call iterations. Please try a simpler request.' => 'به حداکثر تعداد تکرار فراخوانی ابزار رسیدم. لطفاً درخواست ساده‌تری بدهید.',
    'Insufficient balance.' => 'موجودی کافی نیست.',
    'Invalid domain provided.' => 'دامنه ارائه‌شده نامعتبر است.',
    'Invalid domain: %s' => 'دامنه نامعتبر: %s',
    'Invalid VPS configuration.' => 'پیکربندی VPS نامعتبر است.',
    'Invalid CDN plan.' => 'پلن CDN نامعتبر است.',
    'Invalid storage plan selected.' => 'پلن فضای ابری انتخاب‌شده نامعتبر است.',
    'LLM API error (HTTP %d).' => 'خطای API مدل زبانی (HTTP %d).',
    'LLM returned an empty response.' => 'مدل زبانی پاسخ خالی برگرداند.',
    'LLM returned invalid JSON.' => 'مدل زبانی JSON نامعتبر برگرداند.',
    'Low Balance' => 'موجودی کم',
    'Max iterations (%d) reached.' => 'حداکثر تکرار (%d) رسیده است.',
    'Message cannot be empty.' => 'پیام نمی‌تواند خالی باشد.',
    'Please %slog in%s to use the smart chat.' => 'لطفاً %sوارد شوید%s تا از چت هوشمند استفاده کنید.',
    'Refund: %s (API failure)' => 'بازپرداخت: %s (خطای API)',
    'Refund: %s (DB error)' => 'بازپرداخت: %s (خطای پایگاه داده)',
    'Refund: %s (no resource_id)' => 'بازپرداخت: %s (بدون شناسه منبع)',
    'Simulated top-up payment' => 'پرداخت شارژ شبیه‌سازی‌شده',
    'Unknown error.' => 'خطای نامشخص.',
    'Unknown product type: %s' => 'نوع محصول نامشخص: %s',
    'Unknown tool: %s' => 'ابزار نامشخص: %s',
    'Usage: %1$s (%2$s)' => 'مصرف: %1$s (%2$s)',
    'VPS provisioned! Resource ID: %s' => 'سرویس VPS فعال شد! شناسه منبع: %s',
    'CDN service provisioned! Resource ID: %s' => 'سرویس CDN فعال شد! شناسه منبع: %s',
    'Object storage provisioned! Resource ID: %s' => 'فضای ابری فعال شد! شناسه منبع: %s',
    'Your balance is below the threshold of %s.' => 'موجودی شما زیر آستانه %s است.',
    'Your wallet balance has dropped to %1$s, which is below your alert threshold of %2$s.' => 'موجودی کیف پول شما به %1$s کاهش یافته که زیر آستانه هشدار %2$s است.',
    '[Arvan Reseller] Low balance warning — %.2f remaining' => '[ریسلر آروان] هشدار موجودی کم — %.2f باقی‌مانده',
    '[Arvan Reseller] Service deactivated — %s' => '[ریسلر آروان] سرویس غیرفعال شد — %s',
    '[Arvan Reseller] Service terminated — %s' => '[ریسلر آروان] سرویس حذف شد — %s',
    'CDN plan not found.' => 'پلن CDN یافت نشد.',
    'Cloud Server plan not found.' => 'پلن سرور ابری یافت نشد.',
    'Object Storage plan not found.' => 'پلن فضای ابری یافت نشد.',
    'configure a VPS' => 'پیکربندی VPS',

    // Static plan names
    'vServer S' => 'سرور مجازی S',
    'vServer M' => 'سرور مجازی M',
    'vServer L' => 'سرور مجازی L',
    'CDN Pro' => 'CDN حرفه‌ای',
    'CDN Enterprise' => 'CDN سازمانی',
    'Object Storage S' => 'فضای ابری S',
    'Object Storage M' => 'فضای ابری M',
    'Object Storage L' => 'فضای ابری L',
    'Object Storage XL' => 'فضای ابری XL',

    // VPS configurator option labels
    '1 vCPU' => '۱ vCPU',
    '2 vCPU' => '۲ vCPU',
    '4 vCPU' => '۴ vCPU',
    '8 vCPU' => '۸ vCPU',
    '16 vCPU' => '۱۶ vCPU',
    '1 GB' => '۱ گیگابایت',
    '2 GB' => '۲ گیگابایت',
    '4 GB' => '۴ گیگابایت',
    '8 GB' => '۸ گیگابایت',
    '16 GB' => '۱۶ گیگابایت',
    '32 GB' => '۳۲ گیگابایت',
    '20 GB SSD' => '۲۰ گیگابایت SSD',
    '40 GB SSD' => '۴۰ گیگابایت SSD',
    '80 GB SSD' => '۸۰ گیگابایت SSD',
    '160 GB SSD' => '۱۶۰ گیگابایت SSD',
    '320 GB SSD' => '۳۲۰ گیگابایت SSD',

    // Static plan descriptions
    '2 vCPU, 2 GB RAM, 40 GB SSD — ideal for small apps.' => '۲ هسته پردازشی، ۲ گیگابایت رم، ۴۰ گیگابایت SSD — مناسب برنامه‌های کوچک.',
    '4 vCPU, 4 GB RAM, 80 GB SSD — mid-range workloads.' => '۴ هسته پردازشی، ۴ گیگابایت رم، ۸۰ گیگابایت SSD — بارهای کاری متوسط.',
    '8 vCPU, 8 GB RAM, 160 GB SSD — production workloads.' => '۸ هسته پردازشی، ۸ گیگابایت رم، ۱۶۰ گیگابایت SSD — بارهای کاری تولید.',
    '100 GB bandwidth, standard caching, SSL included.' => '۱۰۰ گیگابایت پهنای باند، کش استاندارد، شامل SSL.',
    '500 GB bandwidth, advanced caching, WAF, DDoS protection.' => '۵۰۰ گیگابایت پهنای باند، کش پیشرفته، WAF، محافظت در برابر DDoS.',
    '2 TB bandwidth, dedicated support, custom rules, SLA 99.99%.' => '۲ ترابایت پهنای باند، پشتیبانی اختصاصی، قوانین سفارشی، SLA 99.99%.',
    '50 GB storage, 1 GB egress/month, S3-compatible API.' => '۵۰ گیگابایت فضا، ۱ گیگابایت ترافیک خروجی/ماه، API سازگار با S3.',
    '200 GB storage, 5 GB egress/month, versioning enabled.' => '۲۰۰ گیگابایت فضا، ۵ گیگابایت ترافیک خروجی/ماه، نسخه‌بندی فعال.',
    '1 TB storage, 20 GB egress/month, cross-region replication.' => '۱ ترابایت فضا، ۲۰ گیگابایت ترافیک خروجی/ماه، تکثیر بین‌منطقه‌ای.',
    '5 TB storage, 100 GB egress/month, lifecycle policies.' => '۵ ترابایت فضا، ۱۰۰ گیگابایت ترافیک خروجی/ماه، سیاست‌های چرخه حیات.',

    // Agent tool params (double quotes are part of the string)
    '"domain" parameter is required.' => 'پارامتر «دامنه» الزامی است.',
    'Both "domain" and "product_type" are required.' => 'هر دو پارامتر «دامنه» و «نوع محصول» الزامی است.',

    // Storefront branding (header/footer)
    'Contact' => 'تماس',
    'About us' => 'درباره ما',
    'Store Navigation' => 'منوی فروشگاه',
    'Quick Links' => 'دسترسی سریع',

    // Storefront color theme
    'Store Color Theme' => 'تم رنگی فروشگاه',
    'Choose the color theme for your storefront. The theme changes the primary color of cards, buttons and prices across all store pages.' => 'تم رنگی فروشگاه خود را انتخاب کنید. این تم رنگ اصلی کارت‌ها، دکمه‌ها و قیمت‌ها را در تمام صفحات فروشگاه تغییر می‌دهد.',
    'Blue (Default)' => 'آبی (پیش‌فرض)',
    'Violet' => 'بنفش',

    // Order forms — real provisioning inputs
    'Your Domain' => 'دامنه شما',
    'The domain you want to accelerate with CDN.' => 'دامنه‌ای که می‌خواهید با CDN شتاب دهید.',
    'Bucket Name' => 'نام باکت',
    'Lowercase letters, numbers and dashes (S3 naming rules).' => 'حروف کوچک، اعداد و خط تیره (قوانین نام‌گذاری S3).',
    'Please enter a valid domain name (e.g. cdn.example.com).' => 'لطفاً یک نام دامنه معتبر وارد کنید (مثلاً cdn.example.com).',
    'Please enter a valid bucket name (lowercase letters, numbers and dashes).' => 'لطفاً یک نام باکت معتبر وارد کنید (حروف کوچک، اعداد و خط تیره).',
    'Bucket name is required.' => 'نام باکت الزامی است.',

    // Settlements admin page
    'Settlements' => 'تسویه‌حساب‌ها',
    'Total Settled' => 'مجموع تسویه‌شده',
    'Settlement Periods' => 'دوره‌های تسویه',
    'Last Settlement' => 'آخرین تسویه',
    'Settlement History' => 'تاریخچه تسویه‌حساب',
    'Aggregated usage settled to the Arvan account each period.' => 'مصرف تجمیعی که هر دوره به حساب آروان تسویه می‌شود.',
    'No settlements recorded yet. The daily settlement cron will create the first entry.' => 'هنوز تسویه‌ای ثبت نشده است. کرون تسویه روزانه اولین ورودی را ایجاد خواهد کرد.',
    'Period' => 'دوره',
    'Services' => 'سرویس‌ها',
    'Recorded At' => 'زمان ثبت',
    '[Arvan Reseller] Daily settlement — %s' => '[ریسلر آروان] تسویه روزانه — %s',
    'Settled %1$s for %2$d service(s) between %3$s and %4$s.' => 'مبلغ %1$s برای %2$d سرویس بین %3$s و %4$s تسویه شد.',

    // Demo page titles (used by the repair step to Persianize existing pages)
    'Buy Cloud Server' => 'خرید سرور ابری',
    'Order CDN' => 'سفارش CDN',
    'Object Storage' => 'فضای ذخیره‌سازی ابری',
    'My Services' => 'سرویس‌های من',
    'Smart Support' => 'پشتیبانی هوشمند',
);

/**
 * Escape a string for a gettext PO quoted value.
 */
function arp_po_escape( $s ) {
    return str_replace(
        array( '\\', '"', "\n", "\r", "\t" ),
        array( '\\\\', '\\"', '\\n', '\\r', '\\t' ),
        $s
    );
}

$po       = file_get_contents( $po_file );
$existing = array();
if ( preg_match_all( '/^msgid "(.*)"$/m', $po, $m ) ) {
    foreach ( $m[1] as $s ) {
        $existing[ str_replace( array( '\\"', '\\n', '\\t' ), array( '"', "\n", "\t" ), $s ) ] = true;
    }
}

$block = '';
$added = 0;
foreach ( $add as $msgid => $msgstr ) {
    if ( isset( $existing[ $msgid ] ) ) {
        continue;
    }
    $block .= "\nmsgid \"" . arp_po_escape( $msgid ) . "\"\n";
    $block .= 'msgstr "' . arp_po_escape( $msgstr ) . "\"\n";
    $added++;
}

if ( $added > 0 ) {
    $po = rtrim( $po, "\r\n" ) . "\n" . $block;
    file_put_contents( $po_file, $po );
    echo "Added {$added} translations to PO.\n";
} else {
    echo "No new translations needed.\n";
}
