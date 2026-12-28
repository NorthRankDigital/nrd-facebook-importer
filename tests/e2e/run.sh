#!/bin/bash
# The whole plugin on a throwaway WordPress with a fake Facebook. NEVER on a real site.
#
#   WP="sudo nrd-wp my-throwaway" DIR=/path/the/site/can/read tests/e2e/run.sh
#
# WP  : how to run WP-CLI on the site.
# DIR : where this folder's files and the three zips are, as the site sees it
#       (make the zips with tests/e2e/zips.sh). fake-facebook.php must already be
#       in wp-content/mu-plugins.
set -u
: "${WP:?}" "${DIR:?}"

wp() { $WP "$@" 2>&1 | grep -v '^Deprecated:'; }
step() { echo "== $*"; }
run() { wp eval-file "$DIR/checks.php" "$@"; }
install() { wp plugin install "$DIR/$1" --force >/dev/null; }
remove() { wp plugin deactivate nrd-facebook-importer >/dev/null; wp plugin uninstall nrd-facebook-importer >/dev/null; }
connect() {
  wp eval-file "$DIR/connect.php" >/dev/null
  # Syncs are started by hand here, so WP-Cron does not get in between.
  wp option patch update nrd_facebook_importer_schedule import_schedule never >/dev/null
}

remove 2>/dev/null
run reset

step "new install"
run scenario ok
install new.zip
wp plugin activate nrd-facebook-importer >/dev/null
connect
run fresh

step "bad answers"
run scenario empty;   run bad-answer "empty answer"
run scenario down;    run bad-answer "failed answer"
run scenario partial; run bad-answer "partial answer"
run scenario expired; run bad-answer "expired login"

step "edits, hiding, a cancellation"
run scenario ok
wp eval-file "$DIR/checks.php" keeps --user=1 | grep -v '^$'

step "uninstall"
wp plugin deactivate nrd-facebook-importer >/dev/null
wp plugin uninstall nrd-facebook-importer >/dev/null
run gone
run reset

for old in 2.0.1 1.1.9; do
  step "update from $old"
  # The old versions only read the first page.
  run scenario ok:50
  install "$old.zip"
  wp plugin activate nrd-facebook-importer >/dev/null
  connect
  wp eval '(new NrdFacebookImporter\Inc\Base\SchedulerController()); $api = new NrdFacebookImporter\Inc\Api\External\FacebookAPI(); $p = new NrdFacebookImporter\Inc\Api\CreatePostApi(); $p->syncPosts($api->fetchPageEvents(), "nrd-facebook-event");' >/dev/null
  run by-hand
  run remember
  install new.zip
  run after-update "$old"
  remove
  run reset
done

run verdict
