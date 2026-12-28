<?php
use NrdFacebookImporter\Inc\Admin\Screens;

defined( 'ABSPATH' ) || exit;

$key  = 'nrdfi_add_' . get_current_user_id();
$kept = get_transient( $key );
delete_transient( $key );
$value = function ( $name ) use ( $kept ) {
    return isset( $kept['values'][ $name ] ) ? $kept['values'][ $name ] : '';
};
?>
<h1>Add event by hand</h1>
<?php if ( ! empty( $kept['error'] ) ) : ?>
    <div class="notice notice-error" role="alert"><p><?php echo esc_html( $kept['error'] ); ?></p></div>
<?php endif; ?>
<p>For events that aren't on Facebook. Syncing never changes or removes them.</p>

<form class="nrdfi-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
    <?php Screens::fields( 'nrdfi_add', 'nrdfi_add' ); ?>
    <p><label for="nrdfi-name">Name</label>
    <input type="text" id="nrdfi-name" name="name" required value="<?php echo esc_attr( $value( 'name' ) ); ?>"></p>
    <p><label for="nrdfi-date">Date</label>
    <input type="date" id="nrdfi-date" name="date" required value="<?php echo esc_attr( $value( 'date' ) ); ?>"></p>
    <p><label for="nrdfi-start">Start time</label>
    <input type="time" id="nrdfi-start" name="start" required value="<?php echo esc_attr( $value( 'start' ) ); ?>"></p>
    <p><label for="nrdfi-end">End time (optional)</label>
    <input type="time" id="nrdfi-end" name="end" value="<?php echo esc_attr( $value( 'end' ) ); ?>"></p>
    <p><label for="nrdfi-description">Description</label>
    <textarea id="nrdfi-description" name="description" rows="6"><?php echo esc_textarea( $value( 'description' ) ); ?></textarea></p>
    <?php if ( current_user_can( 'upload_files' ) ) : ?>
    <p><label for="nrdfi-picture">Picture (optional)</label>
        <input type="file" id="nrdfi-picture" name="picture" accept="image/jpeg,image/png,image/gif,image/webp"></p>
    <?php endif; ?>
    <p><label for="nrdfi-link">Link (optional)</label>
    <input type="url" id="nrdfi-link" name="link" placeholder="https://" value="<?php echo esc_attr( $value( 'link' ) ); ?>"></p>
    <p><button class="button button-primary button-large">Add event</button></p>
</form>
