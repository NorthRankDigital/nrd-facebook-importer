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
		add_action( 'before_delete_post', array( $this, 'remember' ) );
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

	/**
	 * An event a person threw away must not be imported again once the trash is
	 * emptied. (What the sync removed itself may come back.)
	 */
	public function remember( $post_id ) {
		if ( get_post_type( $post_id ) !== Repository::POST_TYPE || get_post_meta( $post_id, 'nrdfi_removed_by_sync', true ) !== '' ) {
			return;
		}
		$fb_id = (string) get_post_meta( $post_id, 'nrdfi_event_id', true );
		if ( $fb_id === '' || get_post_meta( $post_id, 'nrdfi_source', true ) === 'manual' ) {
			return;
		}
		$dismissed           = (array) get_option( 'nrdfi_dismissed', array() );
		$dismissed[ $fb_id ] = time();
		// Far more than a venue gets through; keeps the option small.
		update_option( 'nrdfi_dismissed', array_slice( $dismissed, -500, null, true ), false );
	}
}
