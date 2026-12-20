<?php
// Removes the plugin's options when the plugin is uninstalled.

// Exit if uninstall not called from WordPress.
if (!defined('WP_UNINSTALL_PLUGIN')) {
  exit;
}

delete_option('wpm_api_url');
delete_option('wpm_api_token');
delete_option('wpm_from_email');
delete_option('wpm_from_name');
