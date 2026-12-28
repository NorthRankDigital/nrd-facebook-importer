<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Api\External\FacebookAPI;

class AdminNotices {

    private $token_manager;

    public function register() {
    $this->token_manager = new TokenManager();
    add_action( 'admin_notices', array( $this, 'tokenExpiryNotice' ) );
    add_action( 'admin_notices', array( $this, 'apiVersionNotice' ) );
    add_action( 'admin_notices', array( $this, 'heldRemovalsNotice' ) );
    }

    public function tokenExpiryNotice() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    if ( ! $this->token_manager->isUserTokenSet() ) {
        return;
    }

    $status       = $this->token_manager->getTokenStatus();
    $settings_url = admin_url( 'admin.php?page=nrdfi_settings' );

    if ( $status === 'expired' ) {
        $has_page_token = $this->token_manager->hasValidPageToken();
        if ( $has_page_token ) {
        $message = sprintf(
            'Facebook Importer: your Facebook sign-in has passed its date. Syncing uses the page\'s own key, so it may keep working. <a href="%s">Connect again</a> when you can.',
            esc_url( $settings_url )
        );
        $class   = 'notice-warning';
        } else {
        $message = sprintf(
            'Facebook Importer: the Facebook sign-in has expired, so syncs will fail. <a href="%s">Connect again</a>.',
            esc_url( $settings_url )
        );
        $class   = 'notice-error';
        }
    } elseif ( $status === 'expiring' ) {
        $days    = $this->token_manager->getDaysUntilExpiry();
        $message = sprintf(
        'Facebook Importer: the Facebook sign-in expires in %d %s. <a href="%s">Connect again</a> to renew it.',
        $days,
        $days === 1 ? 'day' : 'days',
        esc_url( $settings_url )
        );
        $class   = 'notice-warning';
    } else {
        return;
    }

    printf(
        '<div class="notice %s is-dismissible"><p>%s</p></div>',
        esc_attr( $class ),
        wp_kses( $message, array( 'a' => array( 'href' => array() ) ) )
    );
    }

    /** Start warning six months before Meta retires the API version. */
    public function apiVersionNotice() {
    $expires = strtotime( FacebookAPI::API_EXPIRES );
    if ( ! current_user_can( 'manage_options' ) || time() < $expires - 180 * DAY_IN_SECONDS ) {
        return;
    }
    printf(
        '<div class="notice notice-%s"><p>%s</p></div>',
        time() >= $expires ? 'error' : 'warning',
        esc_html(
            sprintf(
        'Facebook Importer: the Facebook API version it uses (%s) stops working on %s. Update the plugin before then.',
        FacebookAPI::API_VERSION,
        date_i18n( get_option( 'date_format' ), $expires )
        )
            )
    );
    }

    /** On other screens, point to the question on the Events screen. */
    public function heldRemovalsNotice() {
    $held = (array) get_option( 'nrdfi_held_removals', array() );
    $page = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
    if ( ! $held || ! current_user_can( 'edit_others_posts' ) || $page === 'nrd_facebook_importer' ) {
        return;
    }
    printf(
        '<div class="notice notice-warning"><p>Facebook no longer lists %d upcoming events. <a href="%s">Decide what happens to them</a>.</p></div>',
        count( $held ),
        esc_url( admin_url( 'admin.php?page=nrd_facebook_importer' ) )
    );
    }
}
