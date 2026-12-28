"""Presses every button, as an administrator and as an editor.

python buttons.py http://site admin password editor password

Expects the "fresh" state from run.sh: events.json synced once.
"""
import re
import struct
import sys
import zlib
from urllib.parse import parse_qs, urlparse
from playwright.sync_api import sync_playwright

base, admin, admin_pw, editor, editor_pw = sys.argv[1:6]
EVENTS = '/wp-admin/admin.php?page=nrd_facebook_importer'
failed = []


def check(ok, what):
    print(('  ok   ' if ok else '  FAIL ') + what)
    if not ok:
        failed.append(what)


def png():
    def chunk(kind, data):
        return struct.pack('>I', len(data)) + kind + data + struct.pack('>I', zlib.crc32(kind + data))
    return (b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', struct.pack('>IIBBBBB', 40, 30, 8, 2, 0, 0, 0))
            + chunk(b'IDAT', zlib.compress(b''.join(b'\x00' + b'\x22\x71\xb1' * 40 for _ in range(30)))) + chunk(b'IEND', b''))


def login(browser, user, password):
    page = browser.new_context(viewport={'width': 1280, 'height': 900}).new_page()
    page.goto(base + '/wp-login.php')
    page.fill('#user_login', user)
    page.fill('#user_pass', password)
    page.click('#wp-submit')
    page.wait_for_load_state('networkidle')
    return page


def row(page, name):
    return page.locator('.nrdfi-event').filter(has=page.locator('h3', has_text=re.compile('^%s$' % re.escape(name))))


def press(page, name, button):
    row(page, name).get_by_role('button', name=re.compile('^' + re.escape(button))).click()
    page.wait_for_load_state('networkidle')


def said(page, text):
    return page.locator('.notice', has_text=text).count() > 0


with sync_playwright() as p:
    browser = p.chromium.launch()

    page = login(browser, editor, editor_pw)
    page.goto(base + EVENTS)
    check(page.locator('h1', has_text='Events').count() == 1, 'editor sees the Events screen')

    press(page, 'Trivia Night', 'Hide from website')
    check(said(page, 'Hidden from the website') and 'Hidden by you' in row(page, 'Trivia Night').inner_text(), 'hide')
    press(page, 'Trivia Night', 'Show')
    check('Shown on website' in row(page, 'Trivia Night').inner_text(), 'show')
    press(page, 'Trivia Night', 'Feature')
    check('Featured' in row(page, 'Trivia Night').inner_text(), 'feature')
    press(page, 'Trivia Night', 'Stop featuring')
    check(said(page, 'No longer featured'), 'stop featuring')

    page.get_by_role('button', name='Same event').click()
    page.wait_for_load_state('networkidle')
    check('Hidden: same event as' in row(page, 'Rosa Vale Residency').inner_text(), 'needs a look: same event')
    page.locator('.nrdfi-answers summary').click()
    page.locator('.nrdfi-answers button').first.click()
    page.wait_for_load_state('networkidle')
    check(page.locator('.nrdfi-pair').count() == 1, 'undo brings the question back')
    page.get_by_role('button', name='Different events').click()
    page.wait_for_load_state('networkidle')
    check(page.locator('.nrdfi-pair').count() == 0, 'needs a look: different events')

    page.get_by_role('button', name='Sync now').click()
    page.wait_for_load_state('networkidle')
    check(said(page, 'Sync finished') and page.locator('.nrdfi-pair').count() == 0, 'sync now, and not asked again')

    page.goto(base + '/wp-admin/admin.php?page=nrdfi_add')
    page.fill('#nrdfi-name', 'Quilting Circle')
    page.fill('#nrdfi-date', '2027-03-05')
    page.fill('#nrdfi-start', '22:00')
    page.fill('#nrdfi-end', '01:00')
    page.fill('#nrdfi-description', 'Bring your own needles.')
    page.set_input_files('#nrdfi-picture', {'name': 'quilt.png', 'mimeType': 'image/png', 'buffer': png()})
    page.get_by_role('button', name='Add event').click()
    page.wait_for_load_state('networkidle')
    text = row(page, 'Quilting Circle').inner_text()
    check(said(page, 'Event added') and 'Added by hand' in text and 'Sat, Mar 6' in text, 'add by hand with a picture, past midnight')
    check(row(page, 'Quilting Circle').locator('img').count() == 1, 'its picture shows')

    page.goto(base + EVENTS + '&source=manual')
    check(page.locator('.nrdfi-event').count() == 1, 'filter: added by hand')
    page.goto(base + EVENTS + '&source=cohosted&month=2027-01')
    check(page.locator('.nrdfi-event').count() >= 2, 'filter: co-hosted in a month')

    for slug in ('nrdfi_settings',):
        response = page.goto(base + '/wp-admin/admin.php?page=' + slug)
        check(response.status == 403 or 'not allowed' in page.content(), 'editor cannot open settings')
    page.goto(base + '/wp-admin/admin.php?page=nrdfi_activity')
    check(page.get_by_role('link', name='Check now').count() == 0, 'editor gets no Facebook check panel')
    check('Settings' not in page.locator('#adminmenu').inner_text(), 'editor has no Settings in the menu')
    response = page.request.post(base + '/wp-admin/admin-post.php', form={'action': 'nrdfi_save', 'section': 'app', 'app_id': '1'})
    check(response.status == 403, 'editor cannot save settings by hand-made request')
    response = page.request.post(base + '/wp-admin/admin-post.php', form={'action': 'nrdfi_sync'})
    check(response.status == 403, 'a request without the nonce is refused')

    page = login(browser, admin, admin_pw)
    page.goto(base + '/wp-admin/admin.php?page=nrdfi_settings')
    page.get_by_role('button', name='Save app details').click()
    page.wait_for_load_state('networkidle')
    check(said(page, 'Settings saved') and 'A secret is saved' in page.content(), 'save app details, empty secret kept')

    page.locator('#nrdfi-pick').click()
    page.get_by_role('tab', name='Media Library').click()
    page.locator('.media-modal .attachment').first.click()
    page.locator('.media-modal .media-button-select').click()
    chosen = page.input_value('#nrdfi-image')
    check(chosen.startswith('http') and page.input_value('#nrdfi-image-id') != '0', 'default picture from the media library')
    page.uncheck('input[name="show_cohosted"]')
    page.check('input[name="email_sync_alert"]')
    page.locator('form:has(input[value="sync"]) button.button-primary').click()
    page.wait_for_load_state('networkidle')
    check(page.input_value('#nrdfi-image') == chosen and not page.is_checked('input[name="show_cohosted"]'), 'sync settings saved')
    page.goto(base + EVENTS)
    check('co-hosted events are off' in row(page, 'Harbor Food Bank Soup Supper').inner_text(), 'co-hosted off hides them')
    press(page, 'Harbor Food Bank Soup Supper', 'Show')
    check('Shown on website' in row(page, 'Harbor Food Bank Soup Supper').inner_text(), 'one co-hosted event can still be shown')
    page.goto(base + '/wp-admin/admin.php?page=nrdfi_settings')
    page.check('input[name="show_cohosted"]')
    page.locator('#nrdfi-unpick').click()
    page.locator('form:has(input[value="sync"]) button.button-primary').click()
    page.wait_for_load_state('networkidle')

    page.locator('form:has(input[value="nrdfi_pages"]) button').click()
    page.wait_for_load_state('networkidle')
    check(said(page, 'Page list refreshed'), 'refresh the page list')

    # The sign-in round trip. Facebook itself is never opened: read where the button
    # sends the browser, then come back the way Facebook would.
    page.goto(base + '/wp-admin/admin.php?page=nrdfi_settings')
    nonce = page.locator('form:has(input[value="nrdfi_connect"]) input[name="_wpnonce"]').input_value()
    response = page.request.post(base + '/wp-admin/admin-post.php', form={'action': 'nrdfi_connect', '_wpnonce': nonce}, max_redirects=0)
    target = urlparse(response.headers.get('location', ''))
    asked = parse_qs(target.query)
    check(target.netloc == 'www.facebook.com' and target.path == '/v25.0/dialog/oauth' and 'page_events' in asked['scope'][0], 'connect sends the browser to Facebook')
    page.goto(asked['redirect_uri'][0] + '&code=fake-code&state=' + asked['state'][0])
    page.wait_for_load_state('networkidle')
    check(said(page, 'Connected to Facebook'), 'coming back from Facebook connects')
    response = page.goto(asked['redirect_uri'][0] + '&code=fake-code&state=wrong')
    check(response.status == 403, 'a sign-in with the wrong state is refused')

    page.goto(base + EVENTS)
    edit = row(page, 'Trivia Night').get_by_role('link', name=re.compile('^Edit'))
    edit.click()
    page.wait_for_load_state('networkidle')
    check('This event comes from Facebook' in page.content(), 'edit screen says where it came from')

    # The classic editor's Update button, through real WordPress.
    edit_url = page.url
    page.click('#publish')
    page.wait_for_load_state('networkidle')
    page.goto(base + EVENTS)
    check('Your changes are kept' not in row(page, 'Trivia Night').inner_text(), 'saving without changes is not an edit')
    start = row(page, 'Open Mic').inner_text()
    page.goto(edit_url)
    page.fill('#title', 'Trivia, our words')
    page.click('#publish')
    page.wait_for_load_state('networkidle')
    page.goto(base + EVENTS)
    check('Your changes are kept' in row(page, 'Trivia, our words').inner_text(), 'an edited name is kept')
    check(row(page, 'Open Mic').inner_text() == start, 'saving one event leaves the others alone')
    press(page, 'Trivia, our words', 'Use Facebook')
    check(row(page, 'Trivia Night').count() == 1, "use Facebook's version again")

    for old in ('nrd_facebook_importer_schedule_import', 'nrd_facebook_importer_log'):
        page.goto(base + '/wp-admin/admin.php?page=' + old)
        check('page=nrdfi_' in page.url, 'old address %s still works' % old)
    browser.close()

print('%d failed' % len(failed))
sys.exit(1 if failed else 0)
