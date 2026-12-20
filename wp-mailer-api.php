<?php
/**
 * Plugin Name: WP Mailer API
 * Description: Sends all wp_mail() emails through a remote mailer-php-api endpoint over HTTPS, instead of the local mail server. Useful when the WordPress server's SMTP ports are blocked. If no API is configured, WordPress's default wp_mail() is used.
 * Version: 1.4.0
 * Author: Rahul Pal XDA
 * Requires PHP: 7.4
 * License: GPLv2 or later
 */

if (!defined('ABSPATH')) {
  exit;
}

define('WPM_VERSION', '1.4.0');
define('WPM_PLUGIN_DIR', __DIR__);

require_once WPM_PLUGIN_DIR . '/includes/functions.php';
require_once WPM_PLUGIN_DIR . '/includes/mailer.php';
require_once WPM_PLUGIN_DIR . '/includes/settings.php';
