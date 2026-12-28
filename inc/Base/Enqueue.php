<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Sync\Repository;

class Enqueue {

    public function register() {
    add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
    }

    public function enqueue() {
    $page   = isset( $_GET['page'] ) ? sanitize_key( $_GET['page'] ) : '';
    $ours   = $page === 'nrd_facebook_importer' || strpos( $page, 'nrdfi_' ) === 0;
    $screen = get_current_screen();

    if ( ! $ours && ! ( $screen && $screen->post_type === Repository::POST_TYPE ) ) {
        return;
    }
    wp_enqueue_style( 'nrdfi-admin', NRDFI_URL . 'assets/css/admin.css', array(), NRDFI_VERSION );

    if ( $page === 'nrdfi_settings' ) {
        wp_enqueue_media();
        wp_enqueue_script( 'nrdfi-admin', NRDFI_URL . 'assets/js/admin.js', array(), NRDFI_VERSION, true );
    }
    }
}
