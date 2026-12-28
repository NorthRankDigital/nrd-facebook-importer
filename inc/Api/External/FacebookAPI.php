<?php

/**
 * @package NRDFacebookImporter
 */

namespace NrdFacebookImporter\Inc\Api\External;

use DateTime;
use NrdFacebookImporter\Inc\Base\Redactor;

class FacebookAPI {

    /** The one place the Graph API version is set. */
    const API_VERSION = 'v25.0';
    /** When Meta retires it (developers.facebook.com/docs/graph-api/changelog). */
    const API_EXPIRES = '2028-07-29';

    const TIMEOUT   = 20;
    const PAGE_SIZE = 50;
    const MAX_PAGES = 40;

    const FIELDS = 'name,description,id,cover,start_time,end_time,event_times';
    /** Asked for on top, and dropped if Facebook refuses them. */
    const EXTRA_FIELDS = 'owner{id,name},is_page_owned,ticket_uri,place{name}';

    private $app_id     = '';
    private $app_secret = '';
    private $redirect_uri;

    public function __construct() {
    $this->redirect_uri = admin_url( 'admin-post.php?action=nrdfi_facebook_authorize_callback' );

    $app_options = (array) get_option( 'nrd_facebook_importer', array() );
    if ( isset( $app_options['nrdfi_facebook_app_id'] ) && isset( $app_options['nrdfi_facebook_app_secret'] ) ) {
        $this->app_id     = $app_options['nrdfi_facebook_app_id'];
        $this->app_secret = $app_options['nrdfi_facebook_app_secret'];
    }
    }

    public function getRedirectUri() {
    return $this->redirect_uri;
    }

    public function getLoginUrl() {
    $permissions = array( 'pages_show_list', 'pages_manage_metadata', 'pages_read_engagement', 'pages_read_user_content', 'page_events', 'business_management' );
    return 'https://www.facebook.com/' . self::API_VERSION . '/dialog/oauth?' . http_build_query(
        array(
        'client_id'    => $this->app_id,
        'redirect_uri' => $this->redirect_uri,
        'scope'        => implode( ',', $permissions ),
        'state'        => wp_create_nonce( 'facebook_oauth_state' ),
    ),
        '',
        '&'
        );
    }

    public function getUserToken() {
    return get_option( 'nrd_facebook_access_token', '' );
    }

    public function handleCallback() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You are not allowed to connect Facebook.', 'NRDFacebookImporter' ), 403 );
    }
    if ( ! isset( $_GET['code'] ) || ! isset( $_GET['state'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['state'] ) ), 'facebook_oauth_state' ) ) {
        wp_die( esc_html__( 'That Facebook sign-in could not be checked. Go back and try again.', 'NRDFacebookImporter' ), 403 );
    }

    $data = $this->get(
        $this->url(
        'oauth/access_token',
        array(
        'client_id'     => $this->app_id,
        'redirect_uri'  => $this->redirect_uri,
        'client_secret' => $this->app_secret,
        'code'          => sanitize_text_field( wp_unslash( $_GET['code'] ) ),
    )
        )
        );
    if ( empty( $data['body']['access_token'] ) ) {
        wp_die( esc_html__( 'Facebook did not give an access token. Check the App ID and App Secret, then try again.', 'NRDFacebookImporter' ) );
    }

    $long_lived_token = $this->getLongLivedToken( $data['body']['access_token'] );
    if ( ! $long_lived_token ) {
        wp_die( esc_html__( 'Facebook did not extend the access token. Try again.', 'NRDFacebookImporter' ) );
    }

    update_option( 'nrd_facebook_access_token', $long_lived_token );
    update_option( 'nrd_facebook_token_created', time() );
    update_option( 'nrd_facebook_token_expires', time() + ( 60 * DAY_IN_SECONDS ) );
    delete_option( 'nrdfi_last_expiry_notice' );
    $this->fetchUserPages();

    wp_safe_redirect( admin_url( 'admin.php?page=nrdfi_settings&nrdfi_notice=connected' ) );
    exit;
    }

    public function getLongLivedToken( $short_lived_token ) {
    $data = $this->get(
        $this->url(
        'oauth/access_token',
        array(
        'grant_type'        => 'fb_exchange_token',
        'client_id'         => $this->app_id,
        'client_secret'     => $this->app_secret,
        'fb_exchange_token' => $short_lived_token,
    )
        )
        );

    return isset( $data['body']['access_token'] ) ? $data['body']['access_token'] : false;
    }

    /** Save the pages this login manages. Returns an error message, or ''. */
    public function fetchUserPages() {
    $token = $this->getUserToken();
    $next  = $this->url(
        'me/accounts',
        array(
'access_token' => $token,
'limit'        => 100,
),
        $token
        );
    $pages = array();

    for ( $i = 0; $i < 10 && $next; $i++ ) {
        $data = $this->get( $next );
        if ( isset( $data['error'] ) ) {
        $this->debug( 'Failed to fetch pages - ' . $data['error'] );
        return $data['error'];
        }
        foreach ( $data['body']['data'] as $page ) {
        $pages[] = array(
            'access_token' => isset( $page['access_token'] ) ? $page['access_token'] : '',
            'id'           => $page['id'],
            'name'         => $page['name'],
        );
        }
        $next = $this->nextPage( $data['body'], $token );
    }

    if ( ! $pages ) {
        return 'Facebook listed no pages for this login. The saved pages were kept.';
    }
    update_option( 'nrd_facebook_pages', $pages );
    return '';
    }

    /**
     * Read the selected page's events.
     *
     * @return array array('events', 'complete', 'until', 'fields_fallback') or array('error', 'code').
     */
    public function fetchPageEvents() {
    $options = (array) get_option( 'nrd_facebook_importer_schedule', array() );
    $page_id = isset( $options['selected_page'] ) ? (string) $options['selected_page'] : '';

    if ( $page_id === '' ) {
        return array(
'error' => 'No Facebook page is selected yet.',
'code'  => 0,
);
    }
    if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $page_id ) ) {
        return array(
'error' => 'The saved page ID is not valid.',
'code'  => 0,
);
    }

    $date_range = isset( $options['date_range_months'] ) ? (int) $options['date_range_months'] : 0;
    $page_token = $this->getPageToken( $page_id );
    $user_token = $this->getUserToken();
    $token      = $page_token ? $page_token : $user_token;
    if ( ! $token ) {
        return array(
'error' => 'Facebook is not connected yet.',
'code'  => 0,
);
    }

    $read = $this->readEvents( $page_id, $date_range, $token );

    // If the page token returned nothing, try the user token.
    if ( ! isset( $read['error'] ) && ! $read['events'] && $user_token && $user_token !== $token ) {
        $this->debug( 'Page token returned no events, retrying with the user token' );
        $retry = $this->readEvents( $page_id, $date_range, $user_token );
        if ( ! isset( $retry['error'] ) ) {
        $read = $retry;
        }
    }

    return $read;
    }

    private function readEvents( $page_id, $date_range, $token ) {
    $until = $date_range > 0 ? strtotime( "+{$date_range} months" ) : 0;
    $query = array(
'access_token' => $token,
'limit'        => self::PAGE_SIZE,
);
    if ( $until ) {
        $query['since'] = time();
        $query['until'] = $until;
    }

    $fallback = false;
    $data     = $this->get( $this->url( "{$page_id}/events", array( 'fields' => self::FIELDS . ',' . self::EXTRA_FIELDS ) + $query, $token ) );
    if ( isset( $data['error'] ) && ! empty( $data['api'] ) ) {
        $plain = $this->get( $this->url( "{$page_id}/events", array( 'fields' => self::FIELDS ) + $query, $token ) );
        if ( ! isset( $plain['error'] ) ) {
        $data     = $plain;
        $fallback = true;
        }
    }
    if ( isset( $data['error'] ) ) {
        $this->debug( 'Failed to fetch events - ' . $data['error'] );
        return array(
'error' => $data['error'],
'code'  => $data['code'],
);
    }

    $events   = array();
    $complete = true;
    for ( $page = 1; ; $page++ ) {
        foreach ( $data['body']['data'] as $item ) {
        $complete = $this->addEvents( $events, $item ) && $complete;
        }

        if ( empty( $data['body']['paging']['next'] ) ) {
        break;
        }
        $next = $this->nextPage( $data['body'], $token );
        if ( ! $next || $page >= self::MAX_PAGES ) {
        $complete = false;
        break;
        }
        $data = $this->get( $next );
        if ( isset( $data['error'] ) ) {
        $this->debug( 'Failed to fetch a later page of events - ' . $data['error'] );
        $complete = false;
        break;
        }
    }

    return array(
'events'          => $events,
'complete'        => $complete,
'until'           => $until,
'fields_fallback' => $fallback,
);
    }

    /** Turn one item into one event, or one per date for a repeating event. */
    private function addEvents( array &$events, $item ) {
    if ( ! is_array( $item ) ) {
        return false;
    }
    $dates = ! empty( $item['event_times'] ) ? $item['event_times'] : array( $item );
    $ok    = true;

    foreach ( $dates as $date ) {
        $start = isset( $date['start_time'] ) ? DateTime::createFromFormat( 'Y-m-d\TH:i:sO', $date['start_time'] ) : false;
        if ( empty( $date['id'] ) || ! $start || ! isset( $item['name'] ) ) {
        $ok = false;
        continue;
        }
        $end = isset( $date['end_time'] ) ? DateTime::createFromFormat( 'Y-m-d\TH:i:sO', $date['end_time'] ) : false;
        if ( $end ) {
        $end->setTimezone( $start->getTimezone() );
        }
        $id = (string) $date['id'];

        $events[] = array(
        'id'          => $id,
        'start_time'  => $start->format( 'Y-m-d\TH:i' ),
        'end_time'    => $end ? $end->format( 'Y-m-d\TH:i' ) : '',
        'utc_offset'  => $start->format( 'P' ),
        'name'        => (string) $item['name'],
        'description' => isset( $item['description'] ) ? (string) $item['description'] : '',
        'image_url'   => isset( $item['cover']['source'] ) ? $item['cover']['source'] : $this->defaultImage(),
        'event_url'   => 'https://facebook.com/events/' . rawurlencode( $id ),
        'owner_id'    => isset( $item['owner']['id'] ) ? (string) $item['owner']['id'] : '',
        'owner_name'  => isset( $item['owner']['name'] ) ? (string) $item['owner']['name'] : '',
        'ticket_uri'  => isset( $item['ticket_uri'] ) ? (string) $item['ticket_uri'] : '',
        'place_name'  => isset( $item['place']['name'] ) ? (string) $item['place']['name'] : '',
        );
    }
    return $ok;
    }

    private function defaultImage() {
    $options = (array) get_option( 'nrd_facebook_importer_schedule', array() );
    return isset( $options['default_event_image'] ) ? $options['default_event_image'] : '';
    }

    private function url( $path, array $query, $proof_token = '' ) {
    // Server-to-server calls made with a token also carry a proof of the secret.
    if ( $proof_token !== '' && ! empty( $this->app_secret ) ) {
        $query['appsecret_proof'] = hash_hmac( 'sha256', $proof_token, $this->app_secret );
    }
    return 'https://graph.facebook.com/' . self::API_VERSION . '/' . $path . '?' . http_build_query( $query, '', '&' );
    }

    /** The next page's address, only if it is Facebook's: it carries the token. */
    private function nextPage( array $body, $token ) {
    $next = isset( $body['paging']['next'] ) ? (string) $body['paging']['next'] : '';
    if ( strpos( $next, 'https://graph.facebook.com/' ) !== 0 ) {
        return '';
    }
    if ( ! empty( $this->app_secret ) && strpos( $next, 'appsecret_proof=' ) === false ) {
        $next .= '&appsecret_proof=' . hash_hmac( 'sha256', $token, $this->app_secret );
    }
    return $next;
    }

    /**
     * @return array array('body') on success, or array('error', 'code', 'api').
     */
    private function get( $url ) {
    $response = wp_remote_get( $url, array( 'timeout' => self::TIMEOUT ) );
    if ( is_wp_error( $response ) ) {
        return array(
'error' => Redactor::clean( $response->get_error_message() ),
'code'  => 0,
'api'   => false,
);
    }

    $data          = json_decode( wp_remote_retrieve_body( $response ), true );
    $status        = (int) wp_remote_retrieve_response_code( $response );
    $is_token_call = strpos( $url, '/oauth/' ) !== false;

    if ( $status < 400 && is_array( $data ) && ! isset( $data['error'] ) && ( $is_token_call || ( isset( $data['data'] ) && is_array( $data['data'] ) ) ) ) {
        return array( 'body' => $data );
    }

    return array(
        'error' => Redactor::clean( $this->extractApiError( $data, $status ) ),
        'code'  => isset( $data['error']['code'] ) ? (int) $data['error']['code'] : 0,
        'api'   => is_array( $data ) && isset( $data['error'] ),
    );
    }

    private function extractApiError( $data, $status_code ) {
    $parts = array();
    if ( $status_code ) {
        $parts[] = "HTTP {$status_code}";
    }

    if ( isset( $data['error']['message'] ) ) {
        $msg = $data['error']['message'];
        if ( isset( $data['error']['type'] ) ) {
        $msg = $data['error']['type'] . ': ' . $msg;
        }
        if ( isset( $data['error']['code'] ) ) {
        $msg .= ' (code ' . $data['error']['code'] . ')';
        }
        $parts[] = $msg;
    } elseif ( is_null( $data ) ) {
        $parts[] = 'Empty or invalid answer';
    } else {
        $parts[] = 'Unexpected answer';
    }

    return implode( ' - ', $parts );
    }

    private function debug( $message ) {
    if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
        error_log( 'NRDFI: ' . Redactor::clean( $message ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- only with WP_DEBUG.
    }
    }

    public function getPageToken( $page_id ) {
    foreach ( (array) get_option( 'nrd_facebook_pages', array() ) as $page ) {
        if ( isset( $page['id'] ) && (string) $page['id'] === (string) $page_id ) {
        return ! empty( $page['access_token'] ) ? $page['access_token'] : false;
        }
    }
    return false;
    }
}
