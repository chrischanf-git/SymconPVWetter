#!/usr/bin/env python3
"""Browser QA of 10-day weather and small tile inset, including mobile scroll."""
from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path('/mnt/data/DWDWeather_v1.1.35_Interaktive_Vorschau.html').read_text(encoding='utf-8')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    for w,h in [(320,568),(390,667),(390,844),(1160,900)]:
        page=browser.new_page(viewport={'width':w,'height':h},device_scale_factor=1)
        failures=[]
        page.on('pageerror',lambda e:failures.append(str(e)))
        page.set_content(raw, wait_until='load')
        title=page.locator('.dwm-week-feature .dwx-week-header h2')
        details=page.locator('.dwm-week-feature .dwm-week-open')
        assert title.inner_text()=='10-Tage-Vorhersage', (w,title.inner_text())
        assert abs(details.bounding_box()['y']-title.bounding_box()['y'])<=3, (w,title.bounding_box(),details.bounding_box())
        dates=page.locator('.dwm-week-feature .dwx-weekday')
        assert dates.count()==10,(w,dates.count())
        gap=page.locator('.dwm').evaluate("el=>parseFloat(getComputedStyle(el,'::before').height)")
        assert gap==6,(w,gap)
        week_gap=page.locator('.dwm-week-feature .dwx').evaluate("el=>parseFloat(getComputedStyle(el,'::before').height)")
        assert week_gap==6,(w,week_gap)
        # Ten columns are available by horizontal swiping inside the day carousel.
        track=page.locator('.dwm-week-feature .dwx-week-scroll')
        assert (track.evaluate('(el)=>el.scrollWidth>el.clientWidth') if w<=390 else track.evaluate('(el)=>el.scrollWidth>=el.clientWidth')),w
        scrollWidth=track.evaluate('(el)=>el.scrollWidth')
        page.screenshot(path=f'/mnt/data/DWDWeather_v1.1.35_Uebersicht_{w}px.png')
        if w==390:
            track.evaluate('(el)=>el.scrollLeft=el.scrollWidth')
            page.screenshot(path='/mnt/data/DWDWeather_v1.1.35_Tage_8_bis_10_390px.png')
            assert dates.last.is_visible(),w
            track.evaluate('(el)=>el.scrollLeft=0')
        page.evaluate("choose('hour')")
        assert page.locator('.dwm-content>.dwx').evaluate("el=>getComputedStyle(el,'::before').display")=='none'
        page.evaluate("choose('pv')")
        page.evaluate("choose('reality')")
        page.evaluate("choose('models')")
        page.evaluate("choose('warnings')")
        assert not failures,(w,failures)
        print('PASS',w,h,'ten days, top inset and tabs; day strip width', scrollWidth)
        page.close()
    browser.close()
