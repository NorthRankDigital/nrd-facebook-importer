"""Screenshots of a page with the block, and of the block in the editor.

python front.py http://site user password out_dir /whats-on/
"""
import sys
from playwright.sync_api import sync_playwright

base, user, password, out, path = sys.argv[1:6]
problems = []
with sync_playwright() as p:
    browser = p.chromium.launch()
    for label, size in (('desktop', (1280, 900)), ('phone', (375, 800))):
        page = browser.new_page(viewport={'width': size[0], 'height': size[1]})
        page.goto(base + path)
        page.wait_for_load_state('networkidle')
        if page.evaluate('document.documentElement.scrollWidth') > size[0]:
            problems.append('the page scrolls sideways on ' + label)
        if page.locator('.nrdfi-upcoming__item').count() == 0:
            problems.append('no events on ' + label)
        page.screenshot(path='%s/block-%s.png' % (out, label), full_page=True)
        page.close()

    page = browser.new_page(viewport={'width': 1280, 'height': 900})
    errors = []
    page.on('pageerror', lambda e: errors.append(str(e)))
    page.goto(base + '/wp-login.php')
    page.fill('#user_login', user)
    page.fill('#user_pass', password)
    page.click('#wp-submit')
    page.wait_for_load_state('networkidle')
    page.goto(base + '/wp-admin/post-new.php?post_type=page')
    page.wait_for_function('window.wp && wp.blocks && wp.blocks.getBlockType("nrdfi/upcoming-events")')
    page.keyboard.press('Escape')
    page.evaluate('wp.data.dispatch("core/block-editor").insertBlock(wp.blocks.createBlock("nrdfi/upcoming-events", {layout: "cards"}))')
    page.wait_for_timeout(3000)
    page.keyboard.press('Escape')
    page.wait_for_timeout(2000)
    frame = page.frame_locator('iframe[name="editor-canvas"]') if page.locator('iframe[name="editor-canvas"]').count() else page
    if frame.locator('.nrdfi-upcoming__item').count() == 0:
        problems.append('the editor shows no preview')
    page.screenshot(path='%s/block-editor.png' % out)
    problems += ['editor script error: ' + e for e in errors]
    browser.close()
print('\n'.join(problems) or 'no problems found')
sys.exit(1 if problems else 0)
