<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Front;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Sync\EventTime;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * The schema.org Event data on an event's own public page.
 */
class Schema {

    public function register() {
    add_action( 'wp_head', array( $this, 'output' ) );
    }

    public function output() {
    $options = (array) get_option( 'nrd_facebook_importer_options', array() );
    if ( empty( $options['public_events'] ) || $options['public_events'] !== '1' || ! is_singular( Repository::POST_TYPE ) || post_password_required() ) {
        return;
    }
    $post = get_queried_object();
    if ( ! $post || $post->post_status !== 'publish' ) {
        return;
    }

    $record   = ( new Repository() )->one( $post->ID );
    $settings = CreatePostApi::settings();
    $data     = self::data( $record, $settings['venue_name'], (string) get_the_post_thumbnail_url( $post->ID, 'full' ), get_permalink( $post->ID ) );
    if ( $data ) {
        echo '<script type="application/ld+json">' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . '</script>' . "\n";
    }
    }

    /** @return array Empty when there is no date to give. */
    public static function data( array $record, $venue, $image, $url ) {
    $start = EventTime::moment( $record['start'], $record['offset'] );
    if ( ! $start ) {
        return array();
    }
    $data = array(
        '@context'  => 'https://schema.org',
        '@type'     => 'Event',
        'name'      => wp_strip_all_tags( $record['title'] ),
        'startDate' => $start->format( DATE_ATOM ),
        'url'       => $url,
    );
    $end  = EventTime::moment( $record['end'], $record['offset'] );
    if ( $end ) {
        $data['endDate'] = $end->format( DATE_ATOM );
    }
    $text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $record['content'] ) ) );
    if ( $text !== '' ) {
        $data['description'] = $text;
    }
    if ( $image === '' ) {
        $image = $record['img_url'];
    }
    if ( $image !== '' ) {
        $data['image'] = $image;
    }
    // A co-hosted event without a named place may well be somewhere else.
    $place = $record['place'] !== '' ? $record['place'] : ( $record['host'] === 'cohosted' ? '' : $venue );
    if ( $place !== '' ) {
        $data['location'] = array(
'@type' => 'Place',
'name'  => $place,
);
    }
    if ( $record['host'] === 'cohosted' && $record['owner_name'] !== '' ) {
        $data['organizer'] = array(
'@type' => 'Organization',
'name'  => $record['owner_name'],
);
    }
    if ( $record['ticket'] !== '' ) {
        $data['offers'] = array(
'@type' => 'Offer',
'url'   => $record['ticket'],
);
    }
    return $data;
    }
}
