<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * An event typed in by hand. The sync never changes or removes it.
 */
class ManualEvent {

    /**
     * @param array $input    name, date, start, end, description, link (unslashed).
     * @param bool  $picture  Whether a file came in the "picture" field.
     * @return int|\WP_Error The new post ID.
     */
    public function create( array $input, $picture ) {
    $get   = function ( $key ) use ( $input ) {
        return isset( $input[ $key ] ) && is_string( $input[ $key ] ) ? trim( $input[ $key ] ) : '';
    };
    $name  = sanitize_text_field( $get( 'name' ) );
    $date  = $get( 'date' );
    $start = $get( 'start' );
    $end   = $get( 'end' );

    if ( $name === '' ) {
        return new \WP_Error( 'name', 'Give the event a name.' );
    }
    if ( ! $this->valid( 'Y-m-d', $date ) ) {
        return new \WP_Error( 'date', 'Choose a date.' );
    }
    if ( ! $this->valid( 'H:i', $start ) ) {
        return new \WP_Error( 'start', 'Choose a start time.' );
    }
    if ( $end !== '' && ! $this->valid( 'H:i', $end ) ) {
        return new \WP_Error( 'end', 'The end time is not a time.' );
    }

    $ends = '';
    if ( $end !== '' ) {
        $day = new \DateTime( $date );
        // Ending "before" it starts means after midnight.
        if ( $end <= $start ) {
        $day->modify( '+1 day' );
        }
        $ends = $day->format( 'Y-m-d' ) . 'T' . $end;
    }

    $schedule = (array) get_option( 'nrd_facebook_importer_schedule', array() );
    $default  = isset( $schedule['default_event_image'] ) ? $schedule['default_event_image'] : '';

    CreatePostApi::$writing = true;
    $id                     = wp_insert_post(
        wp_slash(
        array(
        'post_type'    => Repository::POST_TYPE,
        'post_title'   => $name,
        'post_content' => wp_kses_post( $get( 'description' ) ),
        'post_status'  => current_user_can( 'publish_posts' ) ? 'publish' : 'pending',
    )
        ),
        true
        );
    if ( is_wp_error( $id ) ) {
        CreatePostApi::$writing = false;
        return $id;
    }

    $meta = array(
        'nrdfi_source'           => 'manual',
        'nrdfi_event_start_time' => $date . 'T' . $start,
        'nrdfi_event_end_time'   => $ends,
        'nrdfi_event_url'        => esc_url_raw( $get( 'link' ) ),
        'nrdfi_event_img_url'    => $default,
    );
    foreach ( $meta as $key => $value ) {
        update_post_meta( $id, $key, wp_slash( $value ) );
    }

    if ( $picture ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $attachment = media_handle_upload(
            'picture',
            $id,
            array(),
            array(
'test_form' => false,
'mimes'     => array(
        'jpg|jpeg|jpe' => 'image/jpeg',
'png'                  => 'image/png',
'gif'                  => 'image/gif',
'webp'                 => 'image/webp',
        ),
)
            );
        if ( is_wp_error( $attachment ) ) {
        wp_delete_post( $id, true );
        CreatePostApi::$writing = false;
        return new \WP_Error( 'picture', 'The picture could not be saved: ' . $attachment->get_error_message() );
        }
        set_post_thumbnail( $id, $attachment );
        update_post_meta( $id, 'nrdfi_event_img_url', wp_slash( wp_get_attachment_url( $attachment ) ) );
    } elseif ( ! empty( $default ) ) {
        $options = (array) get_option( 'nrd_facebook_importer_options', array() );
        if ( ! empty( $options['default_event_image_id'] ) ) {
        set_post_thumbnail( $id, (int) $options['default_event_image_id'] );
        }
    }
    CreatePostApi::$writing = false;

    ( new CreatePostApi() )->reconcile();
    return $id;
    }

    private function valid( $format, $value ) {
    $date = \DateTime::createFromFormat( $format, $value );
    return $date && $date->format( $format ) === $value;
    }
}
