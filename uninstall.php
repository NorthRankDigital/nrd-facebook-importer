<?php

/**
 * Trigger this file on Plugin uninstall
 *
 * @package NRDFacebookImporter
 */

if ( defined( 'WP_UNINSTALL_PLUGIN' ) ) {

    // Deleting an extra copy must not wipe the events the real one is using.
    if ( dirname( WP_UNINSTALL_PLUGIN ) !== 'nrd-facebook-importer' && file_exists( WP_PLUGIN_DIR . '/nrd-facebook-importer/nrd-facebook-importer.php' ) ) {
    return;
    }

    wp_clear_scheduled_hook( 'nrd_facebook_import_event' );

    // Delete all posts, including hidden and trashed ones.
    $posts = get_posts(
        array(
    'post_type'   => 'nrd-facebook-event',
    'numberposts' => -1,
    'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash', 'auto-draft' ),
    )
        );

    foreach ( $posts as $post ) {
    // Delete the pictures the importer downloaded.
    $attachment_id = get_post_meta( $post->ID, 'nrdfi_event_attachment_id', true );
    if ( ! empty( $attachment_id ) ) {
        wp_delete_attachment( $attachment_id, true );
    }
    wp_delete_post( $post->ID, true );
    }

    $options = array(
    'nrd_facebook_access_token',
    'nrd_facebook_importer',
    'nrd_facebook_importer_schedule',
    'nrd_facebook_importer_options',
    'nrd_facebook_pages',
    'nrd_facebook_token_created',
    'nrd_facebook_token_expires',
    'nrdfi_last_expiry_notice',
    'nrdfi_sync_state',
    'nrdfi_sync_lock',
    'nrdfi_held_removals',
    'nrdfi_review_pairs',
    'nrdfi_match_decisions',
    'nrdfi_db_version',
    'nrdfi_flush_rewrites',
    );

    foreach ( $options as $option ) {
    delete_option( $option );
    }

    // Drop import log table.
    global $wpdb;
    $table_name = $wpdb->prefix . 'nrdfi_import_log';
    $wpdb->query( "DROP TABLE IF EXISTS {$table_name}" );
}
