<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Sync\Decisions;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * What the buttons on the Events screen do. Permissions and nonces are checked
 * by the caller.
 */
class EventActions {

    public function hide( $id ) {
    update_post_meta( $id, 'nrdfi_hidden_by', 'user' );
    delete_post_meta( $id, 'nrdfi_show_anyway' );
    $this->write(
        array(
'ID'          => $id,
'post_status' => 'draft',
)
        );
    ( new CreatePostApi() )->reconcile();
    }

    public function show( $id ) {
    $this->allowShowing( $id );
    ( new CreatePostApi() )->reconcile();
    if ( get_post_status( $id ) === 'draft' && get_post_meta( $id, 'nrdfi_hidden_by', true ) === '' ) {
        $this->write(
            array(
'ID'          => $id,
'post_status' => 'publish',
)
            );
    }
    }

    /** A person wants this one visible: lift every reason the plugin had to hide it. */
    public function allowShowing( $id ) {
    $repository = new Repository();
    $record     = $repository->one( $id );

    if ( $record['merged_into'] !== '' ) {
        $this->separate( $record, $repository->all() );
    }
    if ( $record['host'] === 'cohosted' ) {
        update_post_meta( $id, 'nrdfi_show_anyway', '1' );
    }
    if ( in_array( $record['hidden_by'], array( 'user', 'past' ), true ) ) {
        // Still marked as hidden by the plugin, so the sync may publish it.
        update_post_meta( $id, 'nrdfi_hidden_by', 'shown' );
    }
    }

    /** Remember that $record is not the same event as the ones it was grouped with. */
    private function separate( array $record, array $all ) {
    $group = array();
    foreach ( $all as $other ) {
        if ( $other['id'] !== $record['id'] && ( $other['fb_id'] === $record['merged_into'] || $other['merged_into'] === $record['merged_into'] ) ) {
        $group[] = $other['fb_id'];
        }
    }
    $saved = Decisions::all();
    foreach ( $group as $other ) {
        $saved[ \NrdFacebookImporter\Inc\Sync\Matcher::key( $record['fb_id'], $other ) ] = array(
'answer' => 'different',
'show'   => '',
'time'   => time(),
);
    }
    update_option( Decisions::OPTION, $saved, false );
    }

    public function feature( $id, $on ) {
    if ( $on ) {
        update_post_meta( $id, 'nrdfi_featured', '1' );
    } else {
        delete_post_meta( $id, 'nrdfi_featured' );
    }
    }

    /** Drop a person's edits to the name, text and picture. */
    public function useFacebookVersion( $id ) {
    $record = ( new Repository() )->one( $id );
    $post   = array( 'ID' => $id );
    if ( $record['keep_title'] !== '' && $record['fb_title'] !== '' ) {
        $post['post_title'] = $record['fb_title'];
    }
    if ( $record['keep_content'] !== '' ) {
        $post['post_content'] = $record['fb_content'];
    }
    if ( count( $post ) > 1 ) {
        $this->write( $post );
    }
    if ( $record['keep_image'] !== '' ) {
        CreatePostApi::$writing = true;
        if ( $record['fb_img_url'] !== '' ) {
        update_post_meta( $id, 'nrdfi_event_img_url', wp_slash( $record['fb_img_url'] ) );
        }
        if ( $record['attachment'] !== '' && get_post( (int) $record['attachment'] ) ) {
        set_post_thumbnail( $id, (int) $record['attachment'] );
        } else {
        delete_post_thumbnail( $id );
        }
        CreatePostApi::$writing = false;
    }
    delete_post_meta( $id, 'nrdfi_keep_title' );
    delete_post_meta( $id, 'nrdfi_keep_content' );
    delete_post_meta( $id, 'nrdfi_keep_image' );
    ( new CreatePostApi() )->reconcile();
    }

    private function write( array $post ) {
    CreatePostApi::$writing = true;
    wp_update_post( wp_slash( $post ) );
    CreatePostApi::$writing = false;
    }
}
