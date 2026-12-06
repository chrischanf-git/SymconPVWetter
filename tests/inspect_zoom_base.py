from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path('/mnt/data/dwd_v127_work/dashboard_preview_demo.html').read_text(encoding='utf-8')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    p=browser.new_page(viewport={'width':390,'height':845},device_scale_factor=1)
    p.set_content(raw,wait_until='load')
    print('tabs',p.locator('.dwm-tab').all_text_contents()[:6])
    p.evaluate('choose("hour")')
    print('hourly', p.locator('.dwx-hours-canvas').count(), 'svg',p.locator('.dwx-hours-canvas > svg').count(), 'grid',p.locator('.dwx-hours-grid').count())
    p.locator('.dwx-hours-canvas svg').first.click(position={'x':120,'y':70})
    print('modal',p.locator('.dwd-zoom').count(),'open',p.locator('.dwd-zoom').get_attribute('open'))
    print('in zoom grid',p.locator('.dwd-zoom-chart .dwx-hours-grid').count(),'svg',p.locator('.dwd-zoom-chart svg').count())
    p.evaluate('choose("models")')
    print('model scrolls',p.locator('.dwx-mc-scroll').count())
    sc=p.locator('.dwx-mc-scroll').first
    print('scroll metrics',sc.evaluate('(e)=>({width:e.clientWidth,scrollWidth:e.scrollWidth,pad:getComputedStyle(e).paddingLeft,rect:e.getBoundingClientRect().toJSON()})'))
    browser.close()
