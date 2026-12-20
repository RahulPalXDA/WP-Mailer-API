<?php
// Admin settings: registration, settings page and admin assets.

if (!defined('ABSPATH')) {
  exit;
}

function wpm_register_settings() {
  register_setting('wpm_settings', 'wpm_api_url', ['sanitize_callback' => 'wpm_sanitize_api_url']);
  register_setting('wpm_settings', 'wpm_api_token', ['sanitize_callback' => 'sanitize_text_field']);
  register_setting('wpm_settings', 'wpm_from_email', ['sanitize_callback' => 'sanitize_email']);
  register_setting('wpm_settings', 'wpm_from_name', ['sanitize_callback' => 'sanitize_text_field']);
}
add_action('admin_init', 'wpm_register_settings');

function wpm_add_settings_page() {
  add_options_page('Mailer API', 'Mailer API', 'manage_options', 'wpm-mailer-api', 'wpm_settings_page');
}
add_action('admin_menu', 'wpm_add_settings_page');

function wpm_admin_enqueue($hook) {
  if ($hook !== 'settings_page_wpm-mailer-api') {
    return;
  }
  wp_enqueue_style('wpm-admin', plugins_url('assets/css/admin.css', WPM_PLUGIN_DIR . '/wp-mailer-api.php'), [], WPM_VERSION);
}
add_action('admin_enqueue_scripts', 'wpm_admin_enqueue');

function wpm_settings_page() {
  if (!current_user_can('manage_options')) {
    return;
  }

  $test_notice = null;
  if (isset($_POST['wpm_send_test'])) {
    if (!isset($_POST['wpm_test_nonce']) || !wp_verify_nonce($_POST['wpm_test_nonce'], 'wpm_send_test')) {
      $test_notice = ['error', 'Invalid request, please try again.'];
    } elseif (wpm_api_url() === '' || wpm_api_token() === '') {
      $test_notice = ['error', 'Mailer API is not configured. Save the API URL and token first.'];
    } else {
      // Goes through wp_mail(), i.e. the plugin override and the API.
      $admin_email = get_option('admin_email');
      $sent = wp_mail($admin_email, 'WP Mailer API test email', 'This is a test email sent from your WordPress site through the mailer API.');
      $test_notice = $sent
        ? ['success', "Test email sent to $admin_email."]
        : ['error', 'Test email failed. Check the PHP error log for details.'];
    }
  }
  ?>
  <div class="wrap">
    <h1>Mailer API</h1>
    <?php if ($test_notice) : ?>
      <div class="notice notice-<?php echo $test_notice[0] === 'success' ? 'success' : 'error'; ?>"><p><?php echo esc_html($test_notice[1]); ?></p></div>
    <?php endif; ?>
    <p>WordPress emails are sent through the remote mailer-php-api endpoint below. Alternatively define <code>MAILER_API_URL</code>, <code>MAILER_API_TOKEN</code>, <code>MAILER_FROM_EMAIL</code> and <code>MAILER_FROM_NAME</code> in <code>wp-config.php</code>.</p>
    <form method="post" action="options.php" class="wpm-settings-form">
      <?php settings_fields('wpm_settings'); ?>
      <table class="form-table">
        <tr>
          <th scope="row"><label for="wpm_api_url">API URL</label></th>
          <td>
            <input class="regular-text" type="url" id="wpm_api_url" name="wpm_api_url" value="<?php echo esc_attr(get_option('wpm_api_url', '')); ?>" placeholder="https://example.com/mailer/index.php" />
            <p class="description">Must use HTTPS (http:// is allowed only for localhost).</p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_api_token">API token</label></th>
          <td><input class="regular-text" type="password" id="wpm_api_token" name="wpm_api_token" value="<?php echo esc_attr(get_option('wpm_api_token', '')); ?>" autocomplete="off" /></td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_from_email">From email</label></th>
          <td>
            <input class="regular-text" type="email" id="wpm_from_email" name="wpm_from_email" value="<?php echo esc_attr(get_option('wpm_from_email', '')); ?>" placeholder="noreply@example.com" />
            <p class="description">Optional. Overrides the From address of outgoing emails when set.</p>
          </td>
        </tr>
        <tr>
          <th scope="row"><label for="wpm_from_name">From name</label></th>
          <td>
            <input class="regular-text" type="text" id="wpm_from_name" name="wpm_from_name" value="<?php echo esc_attr(get_option('wpm_from_name', '')); ?>" placeholder="My Site" />
            <p class="description">Optional. Overrides the From name of outgoing emails when set.</p>
          </td>
        </tr>
      </table>
      <?php submit_button(); ?>
    </form>
    <hr />
    <h2>Test email</h2>
    <?php if (wpm_api_url() !== '' && wpm_api_token() !== '') : ?>
      <p>Send a test email through the mailer API to the site admin email: <code><?php echo esc_html(get_option('admin_email')); ?></code></p>
      <form method="post" action="">
        <?php wp_nonce_field('wpm_send_test', 'wpm_test_nonce'); ?>
        <?php submit_button('Send test email', 'secondary', 'wpm_send_test'); ?>
      </form>
    <?php else : ?>
      <p>Configure the API URL and token above to enable the test email.</p>
    <?php endif; ?>
  </div>
  <?php
}
