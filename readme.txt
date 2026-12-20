=== WP Mailer API ===
Tags: smtp, mail, wp_mail, api, email
Requires at least: 5.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.4.0
Author: Rahul Pal XDA
License: GPLv2 or later

Send WordPress emails through a remote mailer-php-api server over HTTPS instead of the local mail server.

== Description ==

This plugin overrides WordPress's pluggable `wp_mail()` function and forwards every email to a remote
[mailer-php-api](https://github.com) endpoint. The API server (PHP + PHPMailer) does the actual sending,
so this only works when the WordPress server's SMTP ports are blocked — the WordPress server just needs
outbound HTTPS (port 443).

If no API endpoint is configured, the plugin does not override `wp_mail()` and WordPress uses its default behavior.

== Installation ==

1. Copy this folder to `wp-content/plugins/` on the WordPress server.
2. Activate the plugin.
3. Go to **Settings → Mailer API** and enter:
   - **API URL**: full URL of the API endpoint, e.g. `https://mail.example.com/index.php`.
     Must use HTTPS (`http://` is allowed only for localhost); insecure URLs disable the override.
   - **API token**: the `api_token` value from the API server's `config.ini`.
   - **From email / From name** (optional): override the sender of all outgoing emails when set.

Alternatively, define these constants in `wp-config.php` (they take precedence over the settings page):

```php
define('MAILER_API_URL', 'https://mail.example.com/index.php');
define('MAILER_API_TOKEN', 'SECRET_API_TOKEN');
define('MAILER_FROM_EMAIL', 'noreply@example.com'); // optional override
define('MAILER_FROM_NAME', 'My Site');              // optional override
```

On the API server, copy `www/` and set up `config.ini` as described in the mailer-php-api README.

== Frequently Asked Questions ==

= Which wp_mail() features are supported? =

To (single or multiple recipients, including a `To:` header), Subject, plain-text and HTML bodies,
From, Reply-To, Cc, Bcc, custom headers, and file attachments.

= Can I use this together with WP Mail SMTP or similar plugins? =

No. Those plugins override `wp_mail()` too, and only one override wins. Use either this plugin
or an SMTP plugin, not both.

= Which emails are not affected by this plugin? =

Emails sent without `wp_mail()`: direct PHP `mail()` calls, plugins bundling their own SMTP/
PHPMailer libraries, or mail provider SDKs (SendGrid, Mailgun, etc.).

= Can attachments be any local file? =

No. For security, attachments are restricted to files inside the WordPress uploads directory;
anything else makes `wp_mail()` return `false`.

== Changelog ==

= 1.4.0 =
* Added a "Send test email" button on the settings page that sends a test email through the API to the site admin email.

= 1.3.0 =
* Restructured into includes/ and assets/ directories, added uninstall.php, and set the plugin author to Rahul Pal XDA.

= 1.2.0 =
* Security hardening: API URL must use HTTPS (insecure URLs disable the override), attachments restricted to the uploads directory, settings sanitization callbacks, API token field is now password-type.

= 1.1.0 =
* Added From email and From name settings (and MAILER_FROM_EMAIL / MAILER_FROM_NAME constants) that override the sender when set.
* Added support for Cc, Bcc, Reply-To, To: and custom headers.

= 1.0.0 =
* Initial release.
