from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path('/mnt/data/dwd_v127_work/dashboard_preview_demo.html').read_text()
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    p=browser.new_page(viewport={'width':390,'height':845},device_scale_factor=1)
    p.set_content(raw,wait_until='load')
    p.evaluate('choose("models")')
    s=p.locator('.dwx-mc-scroll').first
    s.scroll_into_view_if_needed()
    p.wait_for_timeout(350)
    s.evaluate('(e)=>e.scrollLeft=130')
    p.wait_for_timeout(350)
    print('model',s.evaluate('''e=>{let ov=e.parentElement.querySelector('.dwd-axis-fixed');const a=e.getBoundingClientRect();const b=ov?.getBoundingClientRect();return {scroll:a.toJSON(),padding:getComputedStyle(e).paddingLeft, overlay:b?.toJSON(),shift:b?.left-a.left,svgoffset:e.querySelector('svg').getBoundingClientRect().left-a.left}}'''))
    p.screenshot(path='/mnt/data/DWD_v126_axis_baseline.png')
    s.click(position={'x':145,'y':55})
    p.wait_for_timeout(300)
    z=p.locator('.dwd-zoom-scroller')
    z.evaluate('(e)=>e.scrollLeft=225')
    p.wait_for_timeout(300)
    print('zoom',z.evaluate('''e=>{let ov=e.parentElement.querySelector('.dwd-axis-fixed');const a=e.getBoundingClientRect();const b=ov?.getBoundingClientRect();return {scroll:a.toJSON(),padding:getComputedStyle(e).paddingLeft,overlay:b?.toJSON(),shift:b?.left-a.left,cloneleft:ov?.querySelector('svg').getBoundingClientRect().left}}'''))
    p.screenshot(path='/mnt/data/DWD_v126_zoom_axis_baseline.png')
    browser.close()
