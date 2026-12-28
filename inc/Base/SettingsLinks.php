<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

class SettingsLinks extends BaseController {

    public function register() {
    add_filter( 'plugin_action_links_' . NRDFI_NAME, array( $this, 'settings_links' ) );
    }

    public function settings_links( $links ) {
    $links[] = '<a href="' . esc_url( admin_url( 'admin.php?page=nrdfi_settings' ) ) . '">Settings</a>';
    return $links;
    }
}
