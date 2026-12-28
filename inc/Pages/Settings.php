<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Pages;

use NrdFacebookImporter\Inc\Api\CustomFieldApi;
use NrdFacebookImporter\Inc\Api\CustomPostTypeApi;
use NrdFacebookImporter\Inc\Sync\EventTime;

/**
 * The event post type, its edit box and WordPress's own list of events.
 */
class Settings {

    public function register() {
    $post_types = new CustomPostTypeApi();
    $post_types->addCustomPostType(
        array(
        array(
        'post_type'     => 'nrd-facebook-event',
        'name'          => 'Facebook Events',
        'singular_name' => 'Facebook Event',
        'title'         => 'Event',
        'plural_title'  => 'Events',
        ),
    )
        )->register();

    $fields = new CustomFieldApi();
    $fields->setFields(
        array(
        array(
'id'    => 'nrdfi_event_start_time',
'title' => 'Starts',
'type'  => 'datetime',
),
        array(
'id'    => 'nrdfi_event_end_time',
'title' => 'Ends',
'type'  => 'datetime',
),
        array(
'id'    => 'nrdfi_event_img_url',
'title' => 'Picture address',
'type'  => 'text',
),
        array(
'id'    => 'nrdfi_event_url',
'title' => 'Event link',
'type'  => 'text',
),
        array(
'id'    => 'nrdfi_event_id',
'title' => 'Facebook event ID',
'type'  => 'text',
),
    )
        )->register();

    add_filter( 'manage_nrd-facebook-event_posts_columns', array( $this, 'setColumns' ) );
    add_action( 'manage_nrd-facebook-event_posts_custom_column', array( $this, 'renderColumnContent' ), 10, 2 );
    add_filter( 'manage_edit-nrd-facebook-event_sortable_columns', array( $this, 'setSortableColumns' ) );
    add_action( 'pre_get_posts', array( $this, 'sort' ) );
    }

    public function setColumns( $columns ) {
    return array(
        'cb'               => $columns['cb'],
        'title'            => 'Event',
        'event_start_time' => 'Start',
        'event_end_time'   => 'End',
        'event_fb_link'    => 'Link',
        'date'             => 'Published',
    );
    }

    public function renderColumnContent( $column, $post_id ) {
    if ( $column === 'event_start_time' || $column === 'event_end_time' ) {
        $value  = get_post_meta( $post_id, $column === 'event_start_time' ? 'nrdfi_event_start_time' : 'nrdfi_event_end_time', true );
        $moment = EventTime::moment( $value, '', new \DateTimeZone( 'UTC' ) );
        echo $moment ? esc_html( wp_date( 'M j, Y g:i a', $moment->getTimestamp(), new \DateTimeZone( 'UTC' ) ) ) : '—';
    } elseif ( $column === 'event_fb_link' ) {
        $url = get_post_meta( $post_id, 'nrdfi_event_url', true );
        echo $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">View</a>' : '—';
    }
    }

    public function setSortableColumns( $columns ) {
    $columns['event_start_time'] = 'event_start_time';
    $columns['event_end_time']   = 'event_end_time';
    return $columns;
    }

    public function sort( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() || $query->get( 'post_type' ) !== 'nrd-facebook-event' ) {
        return;
    }
    $orderby = $query->get( 'orderby' );
    if ( ! $orderby || $orderby === 'event_start_time' || $orderby === 'event_end_time' ) {
        $query->set( 'meta_key', $orderby === 'event_end_time' ? 'nrdfi_event_end_time' : 'nrdfi_event_start_time' );
        $query->set( 'orderby', 'meta_value' );
        if ( ! $orderby ) {
        $query->set( 'order', 'ASC' );
        }
    }
    }
}
