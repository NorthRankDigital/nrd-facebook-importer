"""Screenshots of each screen, desktop and phone, and a check for sideways scrolling.

python screenshots.py http://site user password out_dir
"""
import sys
from playwright.sync_api import sync_playwright

base, user, password, out = sys.argv[1:5]
screens = {
    'events': '/wp-admin/admin.php?page=nrd_facebook_importer',
    'add': '/wp-admin/admin.php?page=nrdfi_add',
    'preview': '/wp-admin/admin.php?page=nrdfi_preview',
    'settings': '/wp-admin/admin.php?page=nrdfi_settings',
    'activity': '/wp-admin/admin.php?page=nrdfi_activity',
}
problems = []
with sync_playwright() as p:
    browser = p.chromium.launch()
    for label, size in (('desktop', (1280, 900)), ('phone', (375, 800))):
        page = browser.new_page(viewport={'width': size[0], 'height': size[1]})
        page.on('pageerror', lambda e: problems.append('script error: %s' % e))
        page.goto(base + '/wp-login.php')
        page.fill('#user_login', user)
        page.fill('#user_pass', password)
        page.click('#wp-submit')
        page.wait_for_load_state('networkidle')
        for name, path in screens.items():
            page.goto(base + path)
            page.wait_for_load_state('networkidle')
            if name in ('preview', 'activity'):
                page.screenshot(path='%s/debug.png' % out)
            page.wait_for_load_state('networkidle')
            if name in ('preview', 'activity'):
                page.get_by_role('link', name='Check Facebook now' if name == 'preview' else 'Check now').click()
                page.wait_for_load_state('networkidle')
            width = page.evaluate('document.documentElement.scrollWidth')
            if width > size[0]:
                problems.append('%s %s is %dpx wide' % (label, name, width))
            text = page.content()
            for secret in ('FAKE-USER-TOKEN', 'FAKE-PAGE-TOKEN', 'fake-app-secret', 'appsecret_proof'):
                if secret in text:
                    problems.append('%s %s shows a secret (%s)' % (label, name, secret))
            for bad in ('Warning</b>', 'Notice</b>', 'Fatal error', 'Deprecated</b>'):
                if bad in text:
                    problems.append('%s %s shows a PHP message' % (label, name))
            page.screenshot(path='%s/%s-%s.png' % (out, name, label), full_page=True)
        page.close()
    browser.close()
print('\n'.join(problems) or 'no problems found')
sys.exit(1 if problems else 0)
