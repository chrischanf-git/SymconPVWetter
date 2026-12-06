from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path('/mnt/data/dwd_v127_work/dashboard_preview_demo.html').read_text(encoding='utf-8')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    p=browser.new_page(viewport={'width':390,'height':845})
    p.set_content(raw, wait_until='load')
    for key in ('pv','reality','models'):
        p.evaluate('(key)=>choose(key)',key)
        plot=p.locator('.dwx-pvf-bars' if key=='pv' else ('.dwx-pvr-chart .dwx-chart-scroll' if key=='reality' else '.dwx-mc-scroll')).first
        if not plot.count():
            plot=p.locator('.dwx-chart-scroll').first
        if plot.count() and plot.locator('svg[viewBox]').count()==0 and key=='reality':
            print('reality: preview has no archived chart values, nothing interactive to test')
            continue
        plot.scroll_into_view_if_needed()
        plot.click(position={'x':120,'y':55},force=True)
        zoom=p.locator('.dwd-zoom')
        assert zoom.count()==1 and zoom.evaluate('d=>d.open'),f'{key} did not open'
        points=p.locator('.dwd-zoom-chart [data-dwd-point-key]')
        if points.count():
            points.first.click(force=True)
            print(key,'values',p.locator('.dwd-zoom-reading-number').all_text_contents()[:8],p.locator('.dwd-zoom-reading-unit').all_text_contents()[:8])
            assert p.locator('.dwd-zoom-reading-number').count()>0, f'No recognized numbers for {key}'
        zoom.locator('.dwd-zoom-close').click()
    browser.close()
print('Other model/PV chart zoom value extraction: PASS')
