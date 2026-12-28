<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Front;

use NrdFacebookImporter\Inc\Admin\EventList;
use NrdFacebookImporter\Inc\Sync\EventTime;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * The "Upcoming events" block, drawn on each visit.
 */
class Block {

    public function register() {
    add_action( 'init', array( $this, 'registerBlock' ) );
    }

    public function registerBlock() {
    // Registering from block.json needs WordPress 5.8.
    if ( ! function_exists( 'register_block_type' ) || version_compare( get_bloginfo( 'version' ), '5.8', '<' ) ) {
        return;
    }
    register_block_type( NRDFI_PATH . 'blocks/upcoming-events', array( 'render_callback' => array( $this, 'render' ) ) );
    }

    /** The published events a block with these settings lists, in order. */
    public static function select( array $records, array $attributes, \DateTimeInterface $now ) {
    $type           = isset( $attributes['eventType'] ) ? $attributes['eventType'] : 'all';
    $featured_first = ! isset( $attributes['featuredFirst'] ) || $attributes['featuredFirst'];
    $count          = isset( $attributes['count'] ) ? max( 1, min( 30, (int) $attributes['count'] ) ) : 6;

    $rows = array();
    foreach ( $records as $record ) {
        if ( $record['status'] !== 'publish' || ! EventTime::moment( $record['start'], $record['offset'] )
        || EventTime::isPast( $record['start'], $record['end'], $record['offset'], $now ) ) {
        continue;
        }
        $manual = $record['source'] !== 'facebook';
        if ( ( $type === 'manual' && ! $manual ) || ( ( $type === 'hosted' || $type === 'cohosted' ) && ( $manual || $record['host'] !== $type ) ) ) {
        continue;
        }
        $record['sort'] = ( $featured_first && $record['featured'] !== '' ? '0' : '1' ) . sprintf( '%012d', EventTime::moment( $record['start'], $record['offset'] )->getTimestamp() );
        $rows[]         = $record;
    }
    usort(
        $rows,
        function ( $a, $b ) {
        return strcmp( $a['sort'], $b['sort'] );
    }
        );
    return array_slice( $rows, 0, $count );
    }

    public function render( $attributes ) {
    $now     = new \DateTimeImmutable( 'now', wp_timezone() );
    $rows    = self::select( ( new Repository() )->all(), (array) $attributes, $now );
    $wrapper = get_block_wrapper_attributes();

    if ( ! $rows ) {
        $empty = ! empty( $attributes['emptyMessage'] ) ? $attributes['emptyMessage'] : 'No upcoming events right now. Check back soon.';
        return '<div ' . $wrapper . '><p class="nrdfi-upcoming__empty">' . esc_html( $empty ) . '</p></div>';
    }

    $cards  = isset( $attributes['layout'] ) && $attributes['layout'] === 'cards';
    $public = is_post_type_viewable( Repository::POST_TYPE );

    $html = '<div ' . $wrapper . '><ul class="nrdfi-upcoming__list' . ( $cards ? ' is-layout-cards-nrdfi' : '' ) . '">';
    foreach ( $rows as $record ) {
        $url   = $public ? get_permalink( $record['id'] ) : $record['url'];
        $image = '';
        if ( $record['thumb'] !== '' ) {
        $image = wp_get_attachment_image(
                (int) $record['thumb'],
            $cards ? 'medium_large' : 'medium',
            false,
            array(
'class' => 'nrdfi-upcoming__image',
'alt'   => '',
)
            );
        } elseif ( $record['img_url'] !== '' ) {
        $image = '<img class="nrdfi-upcoming__image" src="' . esc_url( $record['img_url'] ) . '" alt="" loading="lazy">';
        }
        $name = esc_html( $record['title'] );
        if ( $url !== '' ) {
        $name = '<a href="' . esc_url( $url ) . '">' . $name . '</a>';
        }

        $html .= '<li class="nrdfi-upcoming__item">' . $image . '<div class="nrdfi-upcoming__body">';
        $html .= '<h3 class="nrdfi-upcoming__name">' . $name . '</h3>';
        $html .= '<p class="nrdfi-upcoming__when"><time datetime="' . esc_attr( EventTime::moment( $record['start'], $record['offset'] )->format( DATE_ATOM ) ) . '">' . esc_html( EventList::when( $record ) ) . '</time></p>';
        if ( ! empty( $attributes['showHost'] ) && $record['source'] === 'facebook' && $record['host'] === 'cohosted' && $record['owner_name'] !== '' ) {
        $html .= '<p class="nrdfi-upcoming__host">Hosted by ' . esc_html( $record['owner_name'] ) . '</p>';
        }
        $html .= '</div></li>';
    }
    return $html . '</ul></div>';
    }
}
