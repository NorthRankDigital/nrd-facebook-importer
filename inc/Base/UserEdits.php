<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Admin\EventActions;
use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * Notices what a person changes, so a sync does not undo it.
 */
class UserEdits {

	private $deleting_attachment = false;
	private $reconcile_due       = false;

	public function register() {
		add_action( 'wp_insert_post', array( $this, 'created' ), 10, 3 );
		add_action( 'post_updated', array( $this, 'updated' ), 10, 3 );
		add_action( 'transition_post_status', array( $this, 'status' ), 10, 3 );
		add_action( 'untrashed_post', array( $this, 'untrashed' ) );
		add_action( 'added_post_meta', array( $this, 'pictureChosen' ), 10, 3 );
		add_action( 'updated_post_meta', array( $this, 'pictureChosen' ), 10, 3 );
		add_action( 'deleted_post_meta', array( $this, 'pictureRemoved' ), 10, 3 );
		add_action( 'delete_attachment', array( $this, 'attachmentGoing' ) );
	}

	private function isEvent( $post_id ) {
		return ! CreatePostApi::$writing && get_post_type( $post_id ) === Repository::POST_TYPE;
	}

	private function meta( $post_id, $key ) {
		return (string) get_post_meta( $post_id, $key, true );
	}

	/** Imported (or possibly imported, before the first sync after an update). */
	private function fromFacebook( $post_id ) {
		return $this->meta( $post_id, 'nrdfi_source' ) !== 'manual' && $this->meta( $post_id, 'nrdfi_event_id' ) !== '';
	}

	/** A new event a person starts is theirs: the sync never removes it. */
	public function created( $post_id, $post, $update ) {
		if ( ! $update && $this->isEvent( $post_id ) && $this->meta( $post_id, 'nrdfi_source' ) === '' ) {
			update_post_meta( $post_id, 'nrdfi_source', 'manual' );
		}
	}

	public function updated( $post_id, $after, $before ) {
		if ( ! $this->isEvent( $post_id ) ) {
			return;
		}
		$this->later();
		if ( ! $this->fromFacebook( $post_id ) || $before->post_status === 'trash' || $after->post_status === 'trash' ) {
			return;
		}
		// The editor re-encodes and re-wraps what it saves, which is not a change.
		if ( $this->plain( $after->post_title ) !== $this->plain( $before->post_title ) ) {
			update_post_meta( $post_id, 'nrdfi_keep_title', '1' );
		}
		if ( $this->plain( $after->post_content ) !== $this->plain( $before->post_content ) ) {
			update_post_meta( $post_id, 'nrdfi_keep_content', '1' );
		}
	}

	private function plain( $text ) {
		do {
			$last = $text;
			$text = html_entity_decode( $text, ENT_QUOTES, 'UTF-8' );
		} while ( $text !== $last );
		$text = preg_replace( '#</?p>|<br\s*/?>#i', ' ', $text );
		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	public function status( $new_status, $old_status, $post ) {
		if ( ! $this->isEvent( $post->ID ) || $new_status === $old_status ) {
			return;
		}
		// Throwing away the copy that shows means the event, not "show me the other one".
		if ( $new_status === 'trash' ) {
			$this->hideTwins( $this->meta( $post->ID, 'nrdfi_event_id' ) );
			return;
		}
		if ( $old_status === 'publish' && in_array( $new_status, array( 'draft', 'pending', 'private' ), true ) ) {
			update_post_meta( $post->ID, 'nrdfi_hidden_by', 'user' );
		} elseif ( $new_status === 'publish' && in_array( $old_status, array( 'draft', 'pending', 'private' ), true ) ) {
			( new EventActions() )->allowShowing( $post->ID );
			delete_post_meta( $post->ID, 'nrdfi_hidden_by' );
			$this->later();
		}
	}

	private function hideTwins( $fb_id ) {
		if ( $fb_id === '' ) {
			return;
		}
		foreach ( ( new Repository() )->all() as $record ) {
			if ( $record['merged_into'] === $fb_id ) {
				update_post_meta( $record['id'], 'nrdfi_hidden_by', 'user' );
			}
		}
	}

	/** Taken back out of the trash by a person: don't trash it again. */
	public function untrashed( $post_id ) {
		if ( ! $this->isEvent( $post_id ) ) {
			return;
		}
		if ( $this->meta( $post_id, 'nrdfi_removed_by_sync' ) !== '' ) {
			update_post_meta( $post_id, 'nrdfi_keep_missing', '1' );
			delete_post_meta( $post_id, 'nrdfi_removed_by_sync' );
		}
	}

	public function attachmentGoing() {
		$this->deleting_attachment = true;
	}

	public function pictureChosen( $meta_id, $post_id, $meta_key ) {
		if ( $meta_key !== '_thumbnail_id' || ! $this->isEvent( $post_id ) ) {
			return;
		}
		if ( $this->fromFacebook( $post_id ) ) {
			update_post_meta( $post_id, 'nrdfi_keep_image', '1' );
		}
		// Page builders read this address too.
		$url = wp_get_attachment_url( (int) get_post_thumbnail_id( $post_id ) );
		if ( $url ) {
			update_post_meta( $post_id, 'nrdfi_event_img_url', wp_slash( $url ) );
		}
	}

	public function pictureRemoved( $meta_ids, $post_id, $meta_key ) {
		// Deleting the file from the media library is not the same as removing the picture.
		if ( $meta_key !== '_thumbnail_id' || $this->deleting_attachment || ! $post_id || ! $this->isEvent( $post_id ) ) {
			return;
		}
		if ( $this->fromFacebook( $post_id ) ) {
			update_post_meta( $post_id, 'nrdfi_keep_image', '1' );
		}
		update_post_meta( $post_id, 'nrdfi_event_img_url', '' );
	}

	/** Re-apply visibility once, after a person's save has finished. */
	private function later() {
		if ( ! $this->reconcile_due ) {
			$this->reconcile_due = true;
			add_action(
				'shutdown',
				function () {
					( new CreatePostApi() )->reconcile();
				}
			);
		}
	}
}
