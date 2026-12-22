=== Text.lk SMS Gateway ===
Contributors: textlk
Tags: sms, otp, woocommerce sms, 2fa, sri lanka
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 11.3
Stable tag: 2.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WooCommerce order SMS, SMS OTP for login, registration and checkout, and bulk SMS — for Text.lk customers.

== Description ==

Connect your WordPress / WooCommerce site to your Text.lk account.

* **Order SMS** — customers get an SMS when their order changes status; your team gets one for every new order. Custom statuses from other plugins are detected automatically. Sent in the background (Action Scheduler), so checkout never waits.
* **2-step login** — after the password, users enter a code sent by SMS. Works on wp-login.php and WooCommerce My Account. Limit it to chosen roles.
* **Verified registration** — WordPress and WooCommerce registration forms ask for a mobile number and verify it.
* **Verified guest checkout** — confirm the billing mobile number before an order is placed. Works with both the Checkout block and the classic checkout.
* **Send SMS** — message a list of numbers or all customers, and greet each person by name.
* **Logs** — every message and verification attempt, kept on your own server for 7 days by default (OTP text is never stored). Includes a daily chart and CSV export.

You need a [Text.lk](https://text.lk/) account with an approved sender ID and SMS credits.

= Built to stay out of the way =

* Loads only the code for features you switch on. Front-end assets (about 6 KB gzipped, no jQuery) load only on pages that show a verification form.
* No PHP sessions or cookies for visitors — page caches keep working.
* Works with WooCommerce HPOS (custom order tables) and the Checkout block.
* Everything is prefixed (`textlk_`, `TextLK\`) to avoid clashes with other plugins.

= Security =

* API token encrypted at rest (or set `TEXTLK_API_KEY` in wp-config.php). TLS verification always on.
* OTPs from a CSPRNG, stored only as HMACs, bound to purpose and number, 5 attempts max.
* SMS-pumping protection: allowed country codes, resend cooldown, per-number, per-IP and site-wide hourly caps.
* Optional CAPTCHA (Cloudflare Turnstile, Google reCAPTCHA v2/v3, hCaptcha) before any code is sent, verified on the server.
* Nonces and capability checks on every admin action; all output escaped.
* Every login goes through WordPress's own `wp_signon()`, so login-limit, lockout and blocked-user plugins keep working. Accounts are never created or logged in by an SMS code alone.

== Installation ==

1. Install the plugin from **Plugins → Add New** and activate it.
2. Open **Text.lk** in the admin menu and click **Open the setup guide**.
3. Paste your API token from app.text.lk → Developers and enter your sender ID.
4. Send yourself a test SMS, then choose the features you need.

Updating from 1.x: settings, templates and the API token are migrated automatically on first load.

== Frequently Asked Questions ==

= Do I need a Text.lk account? =

Yes. Messages are sent through your own Text.lk account, using its SMS credits and an approved sender ID. You can sign up at [text.lk](https://text.lk/).

= Do I need WooCommerce? =

Only for order SMS and checkout verification. 2-step login, verified WordPress registration and Send SMS work without it.

= Does it work with the WooCommerce Checkout block? =

Yes. Order SMS and mobile number verification work with both the Checkout block and the classic checkout.

= Can I change the wording of the messages? =

Yes. Every order message, the new-order alert and the verification code message can be edited. Placeholders such as `[billing_first_name]` and `[order_number]` are filled in for you, and the editor shows how many SMS each message uses.

= Which phone number formats are accepted? =

Sri Lankan numbers in any common format, such as 0771234567, 771234567 or +94771234567. Verification codes go to Sri Lankan numbers by default; you can allow more country codes in the settings.

= How do I stop bots from using up my SMS credits? =

Codes are limited per number, per IP address and per hour for the whole site. You can also turn on a CAPTCHA (Cloudflare Turnstile, Google reCAPTCHA or hCaptcha) that must be passed before a code is sent.

= Where are the logs kept? =

In your own WordPress database, for 7 days by default. The text of verification codes is never stored.

= What happens to my settings if I delete the plugin? =

Deleting the plugin removes its settings, API token and logs. Deactivating it keeps them.

== Screenshots ==

1. Order SMS: turn on the statuses you want and edit each message.
2. Checkout: the customer confirms their mobile number before the order is placed.
3. Registration: the code is entered in a small popup.
4. Send SMS: message a list or all customers, with names filled in.
5. Logs: a daily summary, then every message and verification attempt.
6. Setup guide: connect, send a test and choose features.

== External services ==

This plugin connects to the following services. Nothing is sent until you configure the plugin and a message is sent.

**Text.lk API** — required. Used to send SMS (order updates, verification codes, messages you send from the admin screen) and to show your account balance.
* Sent: your API token, the sender ID, recipient phone numbers and the message text. Your site URL is included in the User-Agent header.
* When: each time a message is sent, when you save or test your connection, and when the Text.lk admin screen shows your balance.
* Service: https://text.lk/ — API endpoint https://app.text.lk/api/v3/
* Terms: https://text.lk/terms-conditions/ — Privacy: https://text.lk/privacy-policy/

**CAPTCHA providers** — optional, off by default. Only the provider you choose is used, and only on pages that show a verification form (registration, checkout). Its script loads in the visitor's browser, and when a code is requested the plugin sends the CAPTCHA token, your secret key and the visitor's IP address to the provider to check it.
* Cloudflare Turnstile — https://www.cloudflare.com/products/turnstile/ — Terms: https://www.cloudflare.com/website-terms/ — Privacy: https://www.cloudflare.com/turnstile-privacy-policy/
* Google reCAPTCHA — https://www.google.com/recaptcha/ — Terms: https://policies.google.com/terms — Privacy: https://policies.google.com/privacy
* hCaptcha — https://www.hcaptcha.com/ — Terms: https://www.hcaptcha.com/terms — Privacy: https://www.hcaptcha.com/privacy

Delivery and verification logs are stored only in your own WordPress database. They are not sent to Text.lk.

== Developer notes ==

Constants (wp-config.php):

* `TEXTLK_API_KEY` — API token (overrides the saved one).
* `TEXTLK_API_BASE` — API base URL (HTTPS only), for staging.

Filters / actions:

* `textlk_channels` — register extra delivery channels (e.g. WhatsApp).
* `textlk_channel_strategy` — choose channels per message.
* `textlk_before_send`, `textlk_after_send` — inspect or change messages.
* `textlk_order_placeholders`, `textlk_order_status_message` — customise order SMS.
* `textlk_admin_sender_id` — sender ID for shop-team alerts (default: the setting, or the main sender ID when empty).
* `textlk_login_requires_otp`, `textlk_checkout_otp_required` — who must verify.
* `textlk_otp_limits`, `textlk_client_ip` — rate-limit tuning (e.g. behind a proxy/CDN).
* `textlk_normalize_phone` — custom number rules.
* `textlk_use_queue`, `textlk_enable_log`, `textlk_capability`.

== Changelog ==

= 2.0.0 =
* Complete rewrite for speed, security and compatibility.
* Order SMS are sent in the background and support HPOS, the Checkout block and custom order statuses.
* New setup guide, redesigned settings, live balance, and SMS previews with length and cost.
* Verification codes in a popup or inline for login, registration and checkout, including the Checkout block.
* 2-step login is stricter: nobody is logged in before the code is verified.
* Send SMS: name and store placeholders.
* Logs with a summary, daily chart, filters and CSV export; kept for 7 days by default.
* Protection against SMS abuse: rate limits, allowed countries and optional CAPTCHA.
* API token is now stored encrypted; TLS verification is always on; PHP sessions removed, so page caching works.
* Each mobile number can belong to only one account.
* Settings, templates and the API token from 1.x are moved over automatically.
