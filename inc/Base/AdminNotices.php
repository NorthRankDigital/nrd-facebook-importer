<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Api\External\FacebookAPI;

class AdminNotices
{
  private $token_manager;

  public function register()
  {
    $this->token_manager = new TokenManager();
    add_action('admin_notices', array($this, 'tokenExpiryNotice'));
    add_action('admin_notices', array($this, 'apiVersionNotice'));
    add_action('admin_notices', array($this, 'heldRemovalsNotice'));
    add_action('admin_post_nrdfi_held', array($this, 'answerHeld'));
  }

  /** Start warning six months before Meta retires the API version. */
  public function apiVersionNotice()
  {
    $expires = strtotime(FacebookAPI::API_EXPIRES);
    if (!current_user_can('manage_options') || time() < $expires - 180 * DAY_IN_SECONDS) {
      return;
    }
    printf(
      '<div class="notice notice-%s"><p>%s</p></div>',
      time() >= $expires ? 'error' : 'warning',
      esc_html(sprintf(
        'Facebook Importer: the Facebook API version it uses (%s) stops working on %s. Update the plugin before then.',
        FacebookAPI::API_VERSION,
        date_i18n(get_option('date_format'), $expires)
      ))
    );
  }

  public function heldRemovalsNotice()
  {
    $held = (array) get_option('nrdfi_held_removals', array());
    if (!$held || !current_user_can('manage_options')) {
      return;
    }
    echo '<div class="notice notice-warning"><p><strong>';
    echo esc_html(sprintf('Facebook no longer lists %d upcoming events.', count($held)));
    echo '</strong> They are still on your website until you decide:</p><ul style="list-style:disc;margin-left:2em">';
    foreach ($held as $id) {
      echo '<li>' . esc_html(get_the_title($id)) . '</li>';
    }
    echo '</ul><form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><p>';
    echo '<input type="hidden" name="action" value="nrdfi_held">';
    wp_nonce_field('nrdfi_held');
    echo '<button class="button" name="answer" value="remove">Move them to the trash</button> ';
    echo '<button class="button" name="answer" value="keep">Keep them</button>';
    echo '</p></form></div>';
  }

  public function answerHeld()
  {
    check_admin_referer('nrdfi_held');
    if (!current_user_can('manage_options')) {
      wp_die('You are not allowed to do that.', 403);
    }
    $answer = isset($_POST['answer']) ? sanitize_key($_POST['answer']) : '';
    (new HeldRemovals())->answer($answer);
    wp_safe_redirect(wp_get_referer() ? wp_get_referer() : admin_url('admin.php?page=nrd_facebook_importer'));
    exit;
  }

  public function tokenExpiryNotice()
  {
    if (!current_user_can('manage_options')) {
      return;
    }

    if (!$this->token_manager->isUserTokenSet()) {
      return;
    }

    $status = $this->token_manager->getTokenStatus();
    $settings_url = admin_url('admin.php?page=nrd_facebook_importer');

    if ($status === 'expired') {
      $has_page_token = $this->token_manager->hasValidPageToken();
      if ($has_page_token) {
        $message = sprintf(
          'Facebook Importer: Your user token has expired, but scheduled imports will continue using the permanent page token. <a href="%s">Re-authenticate</a> if you need to update your page list.',
          esc_url($settings_url)
        );
        $class = 'notice-warning';
      } else {
        $message = sprintf(
          'Facebook Importer: Your Facebook token has expired. Scheduled imports will fail. <a href="%s">Re-authenticate now</a>.',
          esc_url($settings_url)
        );
        $class = 'notice-error';
      }
    } elseif ($status === 'expiring') {
      $days = $this->token_manager->getDaysUntilExpiry();
      $message = sprintf(
        'Facebook Importer: Your Facebook user token expires in %d %s. <a href="%s">Re-authenticate</a> to renew it.',
        $days,
        $days === 1 ? 'day' : 'days',
        esc_url($settings_url)
      );
      $class = 'notice-warning';
    } else {
      return;
    }

    printf(
      '<div class="notice %s is-dismissible"><p>%s</p></div>',
      esc_attr($class),
      wp_kses($message, array('a' => array('href' => array())))
    );
  }
}
