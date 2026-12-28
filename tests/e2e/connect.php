<?php
/** Test sites only: an invented app, login and page, as if already connected. Run with `wp eval-file`. */
update_option('nrd_facebook_importer', array('nrdfi_facebook_app_id' => '100000000000001', 'nrdfi_facebook_app_secret' => 'fake-app-secret-0123456789abcdef'));
update_option('nrd_facebook_access_token', 'FAKE-USER-TOKEN-abcdefgh');
update_option('nrd_facebook_token_created', time());
update_option('nrd_facebook_token_expires', time() + 55 * DAY_IN_SECONDS);
update_option('nrd_facebook_pages', array(array('id' => '420000000000042', 'name' => 'The Copper Lantern', 'access_token' => 'FAKE-PAGE-TOKEN-abcdefgh')));
update_option('nrd_facebook_importer_schedule', array('import_schedule' => 'daily', 'selected_page' => '420000000000042', 'date_range_months' => '0', 'default_event_image' => ''));
echo "connected\n";
