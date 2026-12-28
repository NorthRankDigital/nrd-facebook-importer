<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Api;

use NrdFacebookImporter\Inc\Api\CreatePostApi;

class CustomFieldApi {

	private $fields       = array();
	private $metaBoxId    = 'nrd_facebook_event_details_meta_box';
	private $metaBoxTitle = 'Event details';
	private $postType     = 'nrd-facebook-event';

	public function register() {
		if ( ! empty( $this->fields ) ) {
			add_action( 'add_meta_boxes', array( $this, 'addCustomMetaBox' ) );
			add_action( 'save_post', array( $this, 'saveCustomMetaBoxData' ) );
		}
	}

	public function setFields( array $fields ) {
		$this->fields = $fields;
		return $this;
	}

	public function addCustomMetaBox() {
		add_meta_box(
			$this->metaBoxId,
			$this->metaBoxTitle,
			array( $this, 'customMetaBoxCallback' ),
			$this->postType,
			'advanced',
			'default'
		);
	}

	public function customMetaBoxCallback( $post ) {
		wp_nonce_field( 'save_custom_meta_box_data_' . $post->ID, 'custom_meta_box_nonce' );

		$this->origin( $post );

		echo '<div class="nrdfi-meta-fields">';
		foreach ( $this->fields as $field ) {
			$value = get_post_meta( $post->ID, $field['id'], true );
			echo '<div class="nrdfi-meta-field">';
			// What the box held when it opened, so only a person's changes are saved.
			echo '<input type="hidden" name="nrdfi_was[' . esc_attr( $field['id'] ) . ']" value="' . esc_attr( $value ) . '" />';
			echo '<label for="' . esc_attr( $field['id'] ) . '">' . esc_html( $field['title'] ) . '</label>';

			switch ( $field['type'] ) {
				case 'datetime':
					echo '<input type="datetime-local" id="' . esc_attr( $field['id'] ) . '" name="' . esc_attr( $field['id'] ) . '" value="' . esc_attr( $value ) . '" />';
					break;
				default:
					echo '<input type="text" id="' . esc_attr( $field['id'] ) . '" name="' . esc_attr( $field['id'] ) . '" value="' . esc_attr( $value ) . '" />';
					break;
			}
			echo '</div>';
		}
		echo '</div>';
	}

	private function origin( $post ) {
		if ( get_post_meta( $post->ID, 'nrdfi_source', true ) !== 'facebook' ) {
			return;
		}
		echo '<p>This event comes from Facebook. A name, description or picture you change here is kept. Times and links follow Facebook.</p>';
		$kept = get_post_meta( $post->ID, 'nrdfi_keep_title', true ) || get_post_meta( $post->ID, 'nrdfi_keep_content', true ) || get_post_meta( $post->ID, 'nrdfi_keep_image', true );
		if ( $kept ) {
			$url = wp_nonce_url( admin_url( 'admin-post.php?action=nrdfi_event&do=facebook_version&id=' . (int) $post->ID ), 'nrdfi_event_' . $post->ID );
			echo '<p>You have changed it. <a class="button" href="' . esc_url( $url ) . '">Use Facebook\'s version again</a> (save other edits first)</p>';
		}
	}

	public function saveCustomMetaBoxData( $post_id ) {
		if ( ! isset( $_POST['custom_meta_box_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['custom_meta_box_nonce'] ) ), 'save_custom_meta_box_data_' . $post_id ) ) {
			return;
		}

		// Only the event whose form this is: a sync may save others in the same request.
		if ( CreatePostApi::$writing || ! isset( $_POST['post_ID'] ) || (int) $_POST['post_ID'] !== (int) $post_id ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		foreach ( $this->fields as $field ) {
			if ( array_key_exists( $field['id'], $_POST ) ) {
				$sanitized_value = sanitize_text_field( wp_unslash( $_POST[ $field['id'] ] ) );

				$was = isset( $_POST['nrdfi_was'][ $field['id'] ] ) ? sanitize_text_field( wp_unslash( $_POST['nrdfi_was'][ $field['id'] ] ) ) : null;
				if ( $was === $sanitized_value ) {
					continue;
				}

				if ( $field['type'] === 'checkbox' && empty( $sanitized_value ) ) {
					$sanitized_value = 'off';
				}

				update_post_meta(
					$post_id,
					$field['id'],
					$sanitized_value
				);
			}
		}
	}
}
