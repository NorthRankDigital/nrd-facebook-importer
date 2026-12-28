<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Base;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Api\External\FacebookAPI;

/**
 * The scheduled import.
 */
class SchedulerController {

    const HOOK = 'nrd_facebook_import_event';

    public function register() {
    add_action( self::HOOK, array( $this, 'updateDataFromExternalApi' ) );
    add_action( 'init', array( $this, 'updateSchedule' ) );
    add_action( 'admin_post_nrdfi_facebook_authorize_callback', array( $this, 'oauthCallback' ) );
    }

    public function updateSchedule() {
    $options  = (array) get_option( 'nrd_facebook_importer_schedule', array() );
    $interval = isset( $options['import_schedule'] ) ? $options['import_schedule'] : 'never';
    if ( $interval === '' || $interval === 'never' ) {
        wp_clear_scheduled_hook( self::HOOK );
    } elseif ( ! wp_next_scheduled( self::HOOK ) ) {
        wp_schedule_event( time(), $interval, self::HOOK );
    }
    }

    /** @return bool False when a sync was already running. */
    public function updateDataFromExternalApi() {
    ( new TokenManager() )->maybeNotifyExpiry();

    $sync = new CreatePostApi();
    $sync->setLogger( new ImportLogger() );
    return $sync->syncPosts( ( new FacebookAPI() )->fetchPageEvents(), 'nrd-facebook-event' );
    }

    public function oauthCallback() {
    ( new FacebookAPI() )->handleCallback();
    }
}
