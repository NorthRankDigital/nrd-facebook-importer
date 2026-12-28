<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Api\CreatePostApi;

/**
 * A person's answer about removals the sync held back.
 */
class HeldRemovals {

    /** @param string $answer 'remove' or 'keep' */
    public function answer( $answer ) {
    if ( ! in_array( $answer, array( 'remove', 'keep' ), true ) ) {
        return;
    }
    $logger                 = new ImportLogger();
    CreatePostApi::$writing = true;
    foreach ( (array) get_option( 'nrdfi_held_removals', array() ) as $id ) {
        if ( get_post_type( $id ) !== 'nrd-facebook-event' ) {
        continue;
        }
        if ( $answer === 'keep' ) {
        update_post_meta( $id, 'nrdfi_keep_missing', '1' );
        continue;
        }
        update_post_meta( $id, 'nrdfi_removed_by_sync', 'missing' );
        if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
        wp_update_post(
            array(
'ID'          => $id,
'post_status' => 'draft',
)
            );
        } else {
        wp_trash_post( $id );
        }
        $logger->log( 'post_deleted', sprintf( 'Moved to the trash (confirmed): %s', get_the_title( $id ) ), array( 'post_id' => $id ) );
    }
    CreatePostApi::$writing = false;
    update_option( 'nrdfi_held_removals', array(), false );
    }
}
