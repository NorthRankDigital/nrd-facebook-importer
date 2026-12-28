<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Sync;

/**
 * Reads event posts into flat "records" the planner can work with.
 */
class Repository {

    const POST_TYPE = 'nrd-facebook-event';

    /** Record key => meta key. */
    const META = array(
    'source'       => 'nrdfi_source',
    'fb_id'        => 'nrdfi_event_id',
    'start'        => 'nrdfi_event_start_time',
    'end'          => 'nrdfi_event_end_time',
    'offset'       => 'nrdfi_event_utc_offset',
    'img_url'      => 'nrdfi_event_img_url',
    'fb_img_url'   => 'nrdfi_fb_img_url',
    'img_path'     => 'nrdfi_event_img_path',
    'url'          => 'nrdfi_event_url',
    'owner_id'     => 'nrdfi_owner_id',
    'owner_name'   => 'nrdfi_owner_name',
    'host'         => 'nrdfi_host_type',
    'ticket'       => 'nrdfi_ticket_url',
    'place'        => 'nrdfi_place_name',
    'hidden_by'    => 'nrdfi_hidden_by',
    'show_anyway'  => 'nrdfi_show_anyway',
    'merged_into'  => 'nrdfi_merged_into',
    'merge_reason' => 'nrdfi_merge_reason',
    'removed'      => 'nrdfi_removed_by_sync',
    'keep_missing' => 'nrdfi_keep_missing',
    'keep_title'   => 'nrdfi_keep_title',
    'keep_content' => 'nrdfi_keep_content',
    'keep_image'   => 'nrdfi_keep_image',
    'fb_title'     => 'nrdfi_fb_title',
    'fb_content'   => 'nrdfi_fb_content',
    'featured'     => 'nrdfi_featured',
    'attachment'   => 'nrdfi_event_attachment_id',
    );

    public function all( $post_type = self::POST_TYPE ) {
    $query = new \WP_Query(
        array(
        'post_type'      => $post_type,
        'post_status'    => array( 'publish', 'draft', 'pending', 'future', 'private', 'trash' ),
        'posts_per_page' => -1,
        'fields'         => 'ids',
        'orderby'        => 'ID',
        'order'          => 'ASC',
    )
        );

    $records = array();
    foreach ( $query->posts as $id ) {
        $records[ $id ] = $this->one( $id );
    }
    return $records;
    }

    public function one( $id ) {
    $post   = get_post( $id );
    $record = array(
        'id'      => (int) $id,
        'status'  => $post->post_status,
        'title'   => $post->post_title,
        'content' => $post->post_content,
    );
    foreach ( self::META as $key => $meta_key ) {
        $record[ $key ] = (string) get_post_meta( $id, $meta_key, true );
    }
    $record['thumb']           = has_post_thumbnail( $id ) ? (string) get_post_thumbnail_id( $id ) : '';
    $file                      = $record['attachment'] !== '' ? get_attached_file( (int) $record['attachment'] ) : '';
    $record['attachment_file'] = $file ? basename( $file ) : '';
    return $record;
    }

    public static function blank() {
    $record = array(
'id'              => 0,
'status'          => 'new',
'title'           => '',
'content'         => '',
'thumb'           => '',
'attachment_file' => '',
);
    foreach ( self::META as $key => $meta_key ) {
        $record[ $key ] = '';
    }
    return $record;
    }
}
