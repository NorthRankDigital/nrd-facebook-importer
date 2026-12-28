<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Admin;

use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Api\External\FacebookAPI;
use NrdFacebookImporter\Inc\Base\HeldRemovals;
use NrdFacebookImporter\Inc\Base\ImportLogger;
use NrdFacebookImporter\Inc\Base\SchedulerController;
use NrdFacebookImporter\Inc\Sync\Decisions;
use NrdFacebookImporter\Inc\Sync\Repository;

/**
 * Every write from the screens: each one checks who is asking and a nonce.
 */
class Forms {

    public function register() {
    $actions = array( 'sync', 'event', 'pair', 'held', 'add', 'save', 'connect', 'pages', 'clear_log' );
    foreach ( $actions as $action ) {
        add_action( 'admin_post_nrdfi_' . $action, array( $this, $action ) );
    }
    }

    private function check( $capability, $nonce ) {
    if ( ! current_user_can( $capability ) ) {
        wp_die( 'You are not allowed to do that.', 403 );
    }
    check_admin_referer( $nonce );
    }

    private function back( $notice, $page = Screens::MENU, array $keep = array() ) {
    $url = $page === '' ? wp_get_referer() : '';
    if ( ! $url ) {
        $url = admin_url( 'admin.php?page=' . ( $page ?: Screens::MENU ) );
    }
    wp_safe_redirect( add_query_arg( $keep + array( 'nrdfi_notice' => $notice ), remove_query_arg( 'nrdfi_notice', $url ) ) );
    exit;
    }

    private function text( $name ) {
    return isset( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : '';
    }

    public function sync() {
    $this->check( Screens::EDITOR, 'nrdfi_sync' );
    if ( ! ( new SchedulerController() )->updateDataFromExternalApi() ) {
        $this->back( 'busy' );
    }
    $state = (array) get_option( 'nrdfi_sync_state', array() );
    $this->back( empty( $state['ok'] ) ? 'sync_failed' : 'synced' );
    }

    public function event() {
    $id = isset( $_REQUEST['id'] ) ? (int) $_REQUEST['id'] : 0;
    $this->check( Screens::EDITOR, 'nrdfi_event_' . $id );
    if ( get_post_type( $id ) !== Repository::POST_TYPE || ! current_user_can( 'edit_post', $id ) ) {
        wp_die( 'That event does not exist.', 404 );
    }

    $do     = isset( $_REQUEST['do'] ) ? sanitize_key( $_REQUEST['do'] ) : '';
    $events = new EventActions();
    if ( $do === 'hide' ) {
        $events->hide( $id );
        $this->back( 'hidden', '' );
    } elseif ( $do === 'show' ) {
        $events->show( $id );
        $this->back( 'shown', '' );
    } elseif ( $do === 'feature' || $do === 'unfeature' ) {
        $events->feature( $id, $do === 'feature' );
        $this->back( $do . 'd', '' );
    } elseif ( $do === 'facebook_version' ) {
        $events->useFacebookVersion( $id );
        $this->back( 'facebook_version', '' );
    }
    $this->back( '', '' );
    }

    public function pair() {
    $this->check( Screens::EDITOR, 'nrdfi_pair' );
    $a      = $this->text( 'a' );
    $b      = $this->text( 'b' );
    $answer = $this->text( 'answer' );
    if ( $answer === 'undo' ) {
        Decisions::undo( $a, $b );
        $this->back( 'undone' );
    }
    Decisions::answer( $a, $b, $answer, $this->text( 'show' ) );
    $this->back( 'decided' );
    }

    public function held() {
    $this->check( Screens::EDITOR, 'nrdfi_held' );
    $answer = $this->text( 'answer' ) === 'remove' ? 'remove' : 'keep';
    ( new HeldRemovals() )->answer( $answer );
    $this->back( 'held_' . $answer );
    }

    public function add() {
    $this->check( Screens::EDITOR, 'nrdfi_add' );
    $result = ( new ManualEvent() )->create( wp_unslash( $_POST ), ! empty( $_FILES['picture']['name'] ) && current_user_can( 'upload_files' ) );
    if ( is_wp_error( $result ) ) {
        set_transient(
            'nrdfi_add_' . get_current_user_id(),
            array(
'error'  => $result->get_error_message(),
'values' => array_map( 'sanitize_textarea_field', array_filter( wp_unslash( $_POST ), 'is_string' ) ),
),
            300
            );
        $this->back( '', 'nrdfi_add' );
    }
    $this->back( 'added' );
    }

    public function save() {
    $this->check( Screens::ADMIN, 'nrdfi_save' );
    $section  = $this->text( 'section' );
    $schedule = (array) get_option( 'nrd_facebook_importer_schedule', array() );

    if ( $section === 'app' ) {
        $app                          = (array) get_option( 'nrd_facebook_importer', array() );
        $app['nrdfi_facebook_app_id'] = $this->text( 'app_id' );
        $secret                       = $this->text( 'app_secret' );
        // The secret is never put back in the page, so an empty box keeps it.
        if ( $secret !== '' ) {
        $app['nrdfi_facebook_app_secret'] = $secret;
        } elseif ( ! isset( $app['nrdfi_facebook_app_secret'] ) ) {
        $app['nrdfi_facebook_app_secret'] = '';
        }
        update_option( 'nrd_facebook_importer', $app );
    } elseif ( $section === 'page' ) {
        $typed                     = $this->text( 'page_id' );
        $chosen                    = $this->text( 'page_choice' );
        $schedule['selected_page'] = preg_replace( '/[^A-Za-z0-9._-]/', '', $typed !== '' ? $typed : $chosen );
        update_option( 'nrd_facebook_importer_schedule', $schedule );
    } elseif ( $section === 'sync' ) {
        $interval                        = $this->text( 'import_schedule' );
        $schedule['import_schedule']     = in_array( $interval, array( 'never', 'hourly', 'twicedaily', 'daily', 'weekly' ), true ) ? $interval : 'never';
        $months                          = (int) $this->text( 'date_range_months' );
        $schedule['date_range_months']   = (string) ( in_array( $months, array( 0, 1, 2, 3, 6, 12 ), true ) ? $months : 0 );
        $schedule['default_event_image'] = esc_url_raw( $this->text( 'default_event_image' ) );
        update_option( 'nrd_facebook_importer_schedule', $schedule );
        wp_clear_scheduled_hook( SchedulerController::HOOK );
        ( new SchedulerController() )->updateSchedule();

        $options    = (array) get_option( 'nrd_facebook_importer_options', array() );
        $was_public = isset( $options['public_events'] ) ? $options['public_events'] : '0';
        foreach ( array( 'show_cohosted', 'email_expiry_alert', 'email_sync_alert', 'public_events' ) as $name ) {
        $options[ $name ] = empty( $_POST[ $name ] ) ? '0' : '1';
        }
        // Only the picture actually chosen in the library counts.
        $image_id                          = (int) $this->text( 'default_event_image_id' );
        $options['default_event_image_id'] = ( $image_id && wp_get_attachment_url( $image_id ) === $schedule['default_event_image'] ) ? $image_id : 0;
        update_option( 'nrd_facebook_importer_options', $options );
        if ( $options['public_events'] !== $was_public ) {
        update_option( 'nrdfi_flush_rewrites', 1 );
        }
        ( new CreatePostApi() )->reconcile();
    }
    $this->back( 'saved', 'nrdfi_settings' );
    }

    public function connect() {
    $this->check( Screens::ADMIN, 'nrdfi_connect' );
    $app = (array) get_option( 'nrd_facebook_importer', array() );
    if ( empty( $app['nrdfi_facebook_app_id'] ) || empty( $app['nrdfi_facebook_app_secret'] ) ) {
        $this->back( 'no_app', 'nrdfi_settings' );
    }
    wp_redirect( ( new FacebookAPI() )->getLoginUrl() ); // phpcs:ignore WordPress.Security.SafeRedirect -- to Facebook's sign-in.
    exit;
    }

    public function pages() {
    $this->check( Screens::ADMIN, 'nrdfi_pages' );
    $error = ( new FacebookAPI() )->fetchUserPages();
    $this->back( $error === '' ? 'pages' : 'pages_failed', 'nrdfi_settings' );
    }

    public function clear_log() {
    $this->check( Screens::ADMIN, 'nrdfi_clear_log' );
    ( new ImportLogger() )->clearLog();
    $this->back( 'cleared', 'nrdfi_activity' );
    }
}
