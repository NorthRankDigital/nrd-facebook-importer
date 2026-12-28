<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * What has to happen on an update (no activation runs then), and when an event
 * is deleted for good.
 */
class Lifecycle {

    public function register() {
    add_action( 'init', array( $this, 'upgrade' ), 20 );
    add_action( 'before_delete_post', array( $this, 'deletePicture' ) );
    }

    public function upgrade() {
    if ( get_option( 'nrdfi_db_version' ) === NRDFI_VERSION ) {
        return;
    }
    // 1.1.9 had no log table.
    ImportLogger::createTable();
    update_option( 'nrdfi_db_version', NRDFI_VERSION );
    }

    /** The downloaded picture goes only when its event is emptied from the trash. */
    public function deletePicture( $post_id ) {
    if ( get_post_type( $post_id ) !== Repository::POST_TYPE ) {
        return;
    }
    $attachment_id = (int) get_post_meta( $post_id, 'nrdfi_event_attachment_id', true );
    if ( ! $attachment_id ) {
        return;
    }
    $attachment = get_post( $attachment_id );
    if ( $attachment && (int) $attachment->post_parent === (int) $post_id ) {
        wp_delete_attachment( $attachment_id, true );
    }
    }
}
