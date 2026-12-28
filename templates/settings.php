<?php
use NrdFacebookImporter\Inc\Admin\Health;
use NrdFacebookImporter\Inc\Admin\Screens;
use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Api\External\FacebookAPI;
use NrdFacebookImporter\Inc\Base\TokenManager;

defined( 'ABSPATH' ) || exit;

$app        = (array) get_option( 'nrd_facebook_importer', array() );
$app_id     = isset( $app['nrdfi_facebook_app_id'] ) ? $app['nrdfi_facebook_app_id'] : '';
$has_secret = ! empty( $app['nrdfi_facebook_app_secret'] );
unset( $app );

$schedule = (array) get_option( 'nrd_facebook_importer_schedule', array() ) + array(
'selected_page'       => '',
'import_schedule'     => 'never',
'date_range_months'   => '0',
'default_event_image' => '',
);
$options  = (array) get_option( 'nrd_facebook_importer_options', array() ) + array(
'show_cohosted'          => '1',
'email_expiry_alert'     => '0',
'email_sync_alert'       => '0',
'public_events'          => '0',
'default_event_image_id' => 0,
);

// Names and IDs only: the page tokens stay on the server.
$pages = array();
foreach ( (array) get_option( 'nrd_facebook_pages', array() ) as $page ) {
    if ( isset( $page['id'], $page['name'] ) ) {
    $pages[ (string) $page['id'] ] = $page['name'];
    }
}
$tokens    = new TokenManager();
$connected = $tokens->isUserTokenSet();
$health    = Health::connection();
$post_url  = admin_url( 'admin-post.php' );
$save      = function ( $section ) use ( $post_url ) {
    echo '<form class="nrdfi-form" method="post" action="' . esc_url( $post_url ) . '">';
    Screens::fields( 'nrdfi_save', 'nrdfi_save' );
    echo '<input type="hidden" name="section" value="' . esc_attr( $section ) . '">';
};
$tick      = function ( $name, $label, $help ) use ( $options ) {
    echo '<p class="nrdfi-tick"><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1"' . checked( $options[ $name ], '1', false ) . '> ' . esc_html( $label ) . '</label>';
    echo '<span class="description">' . esc_html( $help ) . '</span></p>';
};
?>
<h1>Settings</h1>
<?php Screens::notice(); ?>
<p class="nrdfi-health nrdfi-<?php echo esc_attr( $health['level'] ); ?>">
    <span class="dashicons <?php echo $health['level'] === 'good' ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
    <?php echo esc_html( $health['text'] ); ?>
</p>

<div class="card">
    <h2>1. Your Facebook app</h2>
    <p>Facebook requires an app of your own at <a href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">developers.facebook.com<span class="screen-reader-text"> (opens in a new tab)</span></a>. In the app, add these two addresses:</p>
    <p><label for="nrdfi-site">Site URL</label>
    <input type="text" id="nrdfi-site" class="large-text code" readonly value="<?php echo esc_attr( home_url() ); ?>"></p>
    <p><label for="nrdfi-redirect">Valid OAuth redirect URI</label>
    <input type="text" id="nrdfi-redirect" class="large-text code" readonly value="<?php echo esc_attr( ( new FacebookAPI() )->getRedirectUri() ); ?>"></p>
    <?php $save( 'app' ); ?>
    <p><label for="nrdfi-app-id">App ID</label>
        <input type="text" id="nrdfi-app-id" name="app_id" inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( $app_id ); ?>"></p>
    <p><label for="nrdfi-app-secret">App Secret</label>
        <input type="password" id="nrdfi-app-secret" name="app_secret" autocomplete="new-password" value="" aria-describedby="nrdfi-secret-help">
        <span class="description" id="nrdfi-secret-help"><?php echo $has_secret ? 'A secret is saved. Leave this empty to keep it, or type a new one to replace it.' : 'No secret saved yet.'; ?></span></p>
    <p><button class="button button-primary">Save app details</button></p>
    </form>
</div>

<div class="card">
    <h2>2. Connect</h2>
    <p>
    <?php
    if ( ! $connected ) {
        echo 'Not connected yet. Sign in to Facebook as someone who manages your page.';
    } elseif ( $tokens->getTokenStatus() === 'expired' ) {
        echo 'The sign-in has passed its date.';
    } elseif ( $tokens->getUserTokenExpiry() ) {
        echo esc_html( sprintf( 'Signed in. The sign-in lasts another %d days.', $tokens->getDaysUntilExpiry() ) );
    } else {
        echo 'Signed in.';
    }
    ?>
    </p>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>">
    <?php Screens::fields( 'nrdfi_connect', 'nrdfi_connect' ); ?>
    <button class="button<?php echo $connected ? '' : ' button-primary'; ?>"><?php echo $connected ? 'Connect again' : 'Connect to Facebook'; ?></button>
    </form>
</div>

<div class="card">
    <h2>3. Your page</h2>
    <?php $save( 'page' ); ?>
    <?php if ( $pages ) : ?>
        <p><label for="nrdfi-page-choice">Page</label>
        <select id="nrdfi-page-choice" name="page_choice">
            <option value="">— Choose —</option>
            <?php foreach ( $pages as $id => $name ) : ?>
            <option value="<?php echo esc_attr( $id ); ?>" <?php selected( $schedule['selected_page'], (string) $id ); ?>><?php echo esc_html( $name ); ?></option>
            <?php endforeach; ?>
        </select></p>
    <?php endif; ?>
    <?php $typed = isset( $pages[ $schedule['selected_page'] ] ) ? '' : $schedule['selected_page']; ?>
    <p><label for="nrdfi-page-id"><?php echo $pages ? 'Or type a Page ID' : 'Page ID'; ?></label>
        <input type="text" id="nrdfi-page-id" name="page_id" value="<?php echo esc_attr( $typed ); ?>" aria-describedby="nrdfi-page-help">
        <span class="description" id="nrdfi-page-help">On your Facebook page: About, then Page transparency.</span></p>
    <p><button class="button button-primary">Save page</button></p>
    </form>
    <?php if ( $connected ) : ?>
    <form method="post" action="<?php echo esc_url( $post_url ); ?>">
        <?php Screens::fields( 'nrdfi_pages', 'nrdfi_pages' ); ?>
        <button class="button">Refresh the page list</button>
    </form>
    <?php endif; ?>
</div>

<div class="card">
    <h2>Syncing and your website</h2>
    <?php $save( 'sync' ); ?>
    <p><label for="nrdfi-schedule">How often to sync</label>
        <select id="nrdfi-schedule" name="import_schedule">
        <?php
        foreach ( array(
'never'      => 'Only when I press Sync now',
'hourly'     => 'Every hour',
'twicedaily' => 'Twice a day',
'daily'      => 'Once a day',
'weekly'     => 'Once a week',
) as $value => $label ) :
?>
            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $schedule['import_schedule'], $value ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
        </select></p>
    <p><label for="nrdfi-range">How far ahead to look</label>
        <select id="nrdfi-range" name="date_range_months">
        <?php
        foreach ( array(
'0'  => 'All events',
'1'  => '1 month',
'2'  => '2 months',
'3'  => '3 months',
'6'  => '6 months',
'12' => '12 months',
) as $value => $label ) :
?>
            <option value="<?php echo esc_attr( $value ); ?>" <?php selected( (string) $schedule['date_range_months'], (string) $value ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
        </select></p>
    <?php $tick( 'show_cohosted', 'Show co-hosted events', 'Events another host created that your page is part of.' ); ?>
    <p><label for="nrdfi-image">Picture for events without one</label>
        <input type="url" id="nrdfi-image" name="default_event_image" class="large-text" value="<?php echo esc_attr( $schedule['default_event_image'] ); ?>">
        <input type="hidden" id="nrdfi-image-id" name="default_event_image_id" value="<?php echo (int) $options['default_event_image_id']; ?>">
        <span class="nrdfi-picker">
        <button type="button" class="button" id="nrdfi-pick">Choose from media library</button>
        <button type="button" class="button-link" id="nrdfi-unpick">Remove</button>
        </span>
        <img id="nrdfi-image-preview" class="nrdfi-preview" alt="" src="<?php echo esc_url( $schedule['default_event_image'] ); ?>"<?php echo $schedule['default_event_image'] ? '' : ' hidden'; ?>></p>
    <?php
    $tick( 'email_expiry_alert', 'Email me when the connection is about to expire', 'Sent to the site\'s admin email address.' );
    $tick( 'email_sync_alert', 'Email me when syncs keep failing', 'After three failures in a row, once.' );
    $tick( 'public_events', 'Give each event its own public page', 'Adds /events/ and a page per event, with details search engines can read.' );
    ?>
    <p><button class="button button-primary">Save</button></p>
    </form>
</div>
