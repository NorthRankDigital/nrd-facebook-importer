# NRD Facebook Importer

**NRD Facebook Importer** is a WordPress plugin developed by North Rank Digital. It connects to Facebook's Graph API to import events from your Facebook page into WordPress as custom post types, with automatic scheduling and media handling.

## Features

See `readme.txt`. In short: it imports your page's events as posts of type `nrd-facebook-event`, shows each
real event once, keeps what people did by hand, and never deletes anything because Facebook had a bad day.

## Requirements

- WordPress 5.8+
- PHP 8.0+
- A Facebook app (App ID and App Secret)

## How it behaves

- **Published = shown.** Hidden, merged and switched-off co-hosted events are drafts.
- **Only imported events are removed by a sync.** They have `nrdfi_source` = `facebook`. Anything else is
  treated as made by hand. After an update, an event becomes "imported" when Facebook lists it again.
- **Removals:** nothing is removed after an empty, partial or failed answer. If 3 or more upcoming events
  making up more than 40% of them (or all of them) disappear at once, a person is asked first.
  Removed and past events go to the trash. Past events made by hand become drafts.
- **Duplicates:** events by the same owner are never matched. A pair is merged without asking only when they
  start within 30 minutes of each other and agree in two independent ways. Doubtful pairs show both and are
  listed under "Needs a look". Answers are stored by Facebook ID and can be undone.
- **Edits:** a changed name, description or picture is kept. Times and links follow Facebook.
- **Hosted / co-hosted:** from the event's `owner`. Facebook limits who may read this; if it refuses, events
  are imported as before and the status line says so.

## Meta keys

Unchanged: `nrdfi_event_id`, `nrdfi_event_start_time`, `nrdfi_event_end_time` (`Y-m-d\TH:i`, the event's own
clock time), `nrdfi_event_img_url`, `nrdfi_event_url`, `nrdfi_event_attachment_id`. New ones start `nrdfi_`
and include `nrdfi_source`, `nrdfi_event_utc_offset`, `nrdfi_owner_name`, `nrdfi_host_type`,
`nrdfi_featured` and `nrdfi_hidden_by`.

## Development

- Unit tests (no WordPress, no dependencies): `php tests/run.php`. Matching results: `php tests/table.php`.
- Whole plugin on a throwaway site with a fake Facebook: `tests/e2e/run.sh` (instructions at the top), then
  `tests/e2e/buttons.py`, `front.py` and `screenshots.py` in a browser. Never on a real site.
- Style: `phpcs` with `phpcs.xml.dist`.
- The plugin updates itself from the `main` branch of this repository, without releases or tags. **A version
  change on `main` reaches live sites.**

## License

This project is licensed under the GPL v2 License. See the [LICENSE](LICENSE) file for details.
