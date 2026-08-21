
## 2026-08-21 — Frontend Warning Fix + Floating Chat SVG/Personalization/Notifications + Admin Test-Pages Removal + Global Unread

- **Wallet bug**: `adjust_balance()` تعریف `$abs_amount` را به ابتدای تابع منتقل کرد — قبل از آن فقط در شاخه debit تعریف می‌شد و هر credit باعث `Warning: Undefined variable $abs_amount` در فرانت می‌شد. رگرسیون: `tests/test-wallet.php` (NEW، 13 تست، بدون warning با `E_ALL`).
- **آیکون SVG**: آواتار پیش‌فرض لانچر شناور به SVG ربات اینلاین (`chat_icon_svg()`) تغییر کرد؛ ادمین می‌تواند ایموجی/URL بگذارد (`🤖` = SVG پیش‌فرض).
- **حذف از ادمین**: زیرمنوهای تست فرانت (کیف پول، محصولات، CDN، فضای ابری، پیکربندی VPS، چت پشتیبانی) + `get_test_pages()`/`render_test_page()` حذف شدند.
- **unread_count سراسری**: badge حالا مجموع خوانده‌نشده همه نشست‌های کاربر را می‌شمارد (session_id دیگر فیلتر نیست؛ برای سازگاری نگه داشته شده).
- **شخصی‌سازی کاربر**: درگ آیکون (موقعیت در `arp_launcher_pos`)، رنگ (`arp_launcher_color`) و سوییچ صدا (`arp_chat_sound`) در localStorage — پنل با کلیک راست/لمس طولانی. پاپاپ کنار آیکون باز می‌شود.
- **اعلان پس‌زمینه**: صدای Web Audio دو-تنه + فلش حلقه قرمز لانچر هنگام پاسخ جدید با پاپاپ بسته؛ در صفحه چت، فلش `document.title` وقتی تب مخفی است. صدا روی بارگذاری اول پخش نمی‌شود.
- تست‌ها: 7/7 suites pass (admin-menu 243، shortcodes 134، agent-shortcode 110، agent-runner 43، cron-billing 20، i18n 45، wallet 13) — مجموع 608.

## 2026-08-21 — Services Tracking: Pending card

- `render_services_tracking()`: کارت آماری «در انتظار» (`status='pending'`) اضافه شد و کارت «معلق» حالا `deactive` + `suspended` را میشمارد — قبلاً سرویس pending در جدول دیده میشد ولی هیچ کارتی آن را نشان نمیداد. تست: TEST 16b در test-admin-menu.

## 2026-08-21 — Floating launcher icon robustness

- لانچر چت شناور همیشه آیکن دارد: پیشفرض SVG حباب چت، `color:#fff` اینلاین، fallback به SVG برای تصویر خراب، و رنگ آیکن تطبیقی با روشنایی پسزمینه (جلوگیری از ناپدید شدن روی رنگ روشن). تستهای 3f در test-agent-shortcode بهروزرسانی شدند.

## 2026-08-21 — API config hints admin-only

- `Arvan_Reseller_Arvan_Api::user_error_message()`: کاربر عادی پیام عمومی «سرویس در حال حاضر در دسترس نیست» میبیند؛ ادمین جزئیات (مثل راهنمای تنظیم کلید API) را هم میبیند. به سفارشها، لغو سرویس و ابزارهای ایجنت اعمال شد؛ خطای Agent API در چت هم برای غیرادمین عمومی شد. تست: `test-api-errors.php`.

## 2026-08-21 — Pre-demo audit fixes

- **کرون**: `service_kind()` برای Suspend/Terminate — قبل از این CDN/OSS با endpoint سرور حذف/تعلیق میشدند؛ حالا delete_domain/delete_bucket و suspend_server/deactivate_domain بهدرستی انتخاب میشوند؛ OSS suspend محلی است.
- **امنیت**: کلیدهای API آروان (`arp_api_keys`) با `encrypt_secret()`/`decrypt_secret()` (AES-256-CBC در صورت تعریف ARP_ENCRYPTION_KEY) رمز میشوند؛ fallback خودکار به plaintext قبلی.
