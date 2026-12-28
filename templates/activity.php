<?php
use NrdFacebookImporter\Inc\Admin\EventList;
use NrdFacebookImporter\Inc\Admin\Screens;
use NrdFacebookImporter\Inc\Api\CreatePostApi;
use NrdFacebookImporter\Inc\Api\External\FacebookAPI;
use NrdFacebookImporter\Inc\Base\ImportLogger;

defined( 'ABSPATH' ) || exit;

$logger   = new ImportLogger();
$current  = isset( $_GET['log_page'] ) ? max( 1, (int) $_GET['log_page'] ) : 1;
$per_page = 40;
$pages    = (int) max( 1, ceil( $logger->getTotalEntries() / $per_page ) );
$entries  = $logger->getEntries( $per_page, $current );
$types    = array(
    'sync_start'    => 'Sync started',
'sync_complete'     => 'Sync finished',
'post_created'      => 'Added',
'post_updated'      => 'Changed',
    'post_deleted'  => 'Removed',
'merged'            => 'Duplicate',
'warning'           => 'Warning',
'error'             => 'Problem',
'media_downloaded'  => 'Picture',
'cleanup'           => 'Cleanup',
'duplicate_skipped' => 'Duplicate',
);
$check    = current_user_can( 'manage_options' ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'nrdfi_check' );
?>
<h1>Activity</h1>
<?php Screens::notice(); ?>

<?php if ( current_user_can( 'manage_options' ) ) : ?>
    <div class="card nrdfi-check">
    <h2>Check what Facebook sends</h2>
    <p>Lists the events Facebook returns right now. Nothing on your website changes.</p>
    <p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=nrdfi_activity' ), 'nrdfi_check' ) ); ?>">Check now</a></p>
    <?php if ( $check ) : ?>
        <?php
        $read = ( new FacebookAPI() )->fetchPageEvents();
        if ( isset( $read['error'] ) ) :
        ?>
        <div class="notice notice-error inline" role="alert"><p><?php echo esc_html( $read['error'] ); ?></p></div>
        <?php else : ?>
        <?php $page_id = CreatePostApi::settings()['page_id']; ?>
        <div role="status">
            <p><?php echo esc_html( sprintf( '%d events.', count( $read['events'] ) ) ); ?>
            <?php echo ! empty( $read['fields_fallback'] ) ? 'Facebook refused to say who owns each event.' : ''; ?>
            <?php echo empty( $read['complete'] ) ? 'The list is incomplete.' : ''; ?></p>
        </div>
        <ol class="nrdfi-sent">
            <?php foreach ( $read['events'] as $event ) : ?>
            <?php
            $owner = isset( $event['owner_id'] ) ? $event['owner_id'] : '';
            $kind  = $owner === '' ? 'Unknown' : ( $owner === $page_id ? 'Hosted' : 'Co-hosted' );
            ?>
            <li>
                <strong><?php echo esc_html( $event['name'] ); ?></strong><br>
                <?php
                echo esc_html(
                    EventList::when(
                    array(
'start'  => $event['start_time'],
'end'    => $event['end_time'],
'offset' => '',
)
                    )
                    );
?>
(UTC<?php echo esc_html( $event['utc_offset'] ); ?>)<br>
                ID <code><?php echo esc_html( $event['id'] ); ?></code><br>
                Owner: <?php echo $owner === '' ? 'not given' : esc_html( $event['owner_name'] ) . ' <code>' . esc_html( $owner ) . '</code>'; ?><br>
                <span class="nrdfi-badge"><?php echo esc_html( $kind ); ?></span>
            </li>
            <?php endforeach; ?>
        </ol>
        <?php endif; ?>
    <?php endif; ?>
    </div>
<?php endif; ?>

<h2>History</h2>
<?php if ( ! $entries ) : ?>
    <p>Nothing yet.</p>
<?php else : ?>
    <table class="wp-list-table widefat striped nrdfi-log">
    <thead><tr><th scope="col">When</th><th scope="col">What</th><th scope="col">Details</th></tr></thead>
    <tbody>
        <?php foreach ( $entries as $entry ) : ?>
        <tr class="nrdfi-log-<?php echo esc_attr( $entry->event_type ); ?>">
            <td><?php echo esc_html( mysql2date( 'M j, g:i a', $entry->log_time ) ); ?></td>
            <td><?php echo esc_html( isset( $types[ $entry->event_type ] ) ? $types[ $entry->event_type ] : $entry->event_type ); ?></td>
            <td><?php echo esc_html( $entry->message ); ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    </table>
    <?php if ( $pages > 1 ) : ?>
    <p>
        <?php
        if ( $current > 1 ) :
?>
<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=nrdfi_activity&log_page=' . ( $current - 1 ) ) ); ?>">Newer</a><?php endif; ?>
        Page <?php echo (int) $current; ?> of <?php echo (int) $pages; ?>
        <?php
        if ( $current < $pages ) :
?>
<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=nrdfi_activity&log_page=' . ( $current + 1 ) ) ); ?>">Older</a><?php endif; ?>
    </p>
    <?php endif; ?>
    <?php if ( current_user_can( 'manage_options' ) ) : ?>
    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
        <?php Screens::fields( 'nrdfi_clear_log', 'nrdfi_clear_log' ); ?>
        <button class="button button-link-delete">Clear history</button>
    </form>
    <?php endif; ?>
<?php endif; ?>
