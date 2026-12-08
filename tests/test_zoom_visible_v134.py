#!/usr/bin/env python3
"""Optional Playwright QA: smartphone zoom remains in the VISIBLE iframe area.

Install on a developer machine with `pip install playwright` plus Chromium, then
run `python tests/test_zoom_visible_v134.py`. No network or Symcon connection.
"""
from pathlib import Path
from playwright.sync_api import sync_playwright

root = Path(__file__).resolve().parents[1]
html = (root / 'dashboard_preview_demo.html').read_text(encoding='utf-8')
out = Path('/mnt/data')

with sync_playwright() as pw:
    browser = pw.chromium.launch(headless=True, executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    for w,h in [(320,568),(390,667),(390,844),(1160,900)]:
        page = browser.new_page(viewport={'width':w,'height':h},device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(html,wait_until='load')
        # Heading aligns with the button; compact 6px clearance is maintained.
        title=page.locator('.dwx-week-header h2').bounding_box()
        details=page.locator('.dwm-week-open').bounding_box()
        assert abs(details['y']-title['y']) <= 2,(w,details,title)
        if w==390:
            page.screenshot(path=str(out/'DWDWeather_v1.1.35_Uebersicht_390px.png'),full_page=False)
        if w==1160:
            page.screenshot(path=str(out/'DWDWeather_v1.1.35_Uebersicht_1160px.png'),full_page=False)
        page.evaluate("choose('models')")
        assert not page.locator('#dwm-detailtitle').is_visible(), 'duplicate title still showing'
        assert page.locator('.dwm-tab').all_text_contents() == ['10 Tage','24 Stunden','Warnungen','PV-Prognose','PV-Ist','Modelle']
        # Swap applies to overview as well, not only the tabs.
        page.evaluate('choose(null)')
        assert page.locator('.dwm-card').evaluate_all('(nodes)=>nodes.map(n=>n.dataset.key)')==['hour','warnings','pv','reality','models']
        for tab, selector in [('models','.dwx-mc-scroll'),('hour','.dwx-hours-canvas'),('pv','.dwx-chart-scroll')]:
            page.evaluate(f"choose('{tab}')")
            source=page.locator(selector).first
            assert source.count(),tab
            source.scroll_into_view_if_needed()
            before=page.evaluate('scrollY')
            rect=source.bounding_box()
            source.click(position={'x':min(92,max(15,rect['width']-20)),'y':min(36,max(10,rect['height']-12))},force=True)
            zoom=page.locator('.dwd-zoom')
            assert zoom.evaluate('el=>el.open')
            page.wait_for_timeout(175)
            z=zoom.bounding_box()
            assert z['y']>=-1 and z['y']+z['height'] <= h+1,(w,h,tab,z)
            assert page.evaluate('scrollY')==before,(w,tab,'zoom triggered unwanted page scroll')
            chart=page.locator('.dwd-zoom-chart').bounding_box()
            assert chart['height'] >= 90
            if tab=='models':
                point=page.locator('.dwd-zoom-chart circle[data-dwd-point-key]').first
                if point.count():point.click(force=True)
                page.wait_for_timeout(125)
                z=zoom.bounding_box()
                assert z['y']>=-1 and z['y']+z['height'] <= h+1,(w,h,tab,'selected point moved zoom offscreen')
            zoom.locator('.dwd-zoom-close').click()
            assert not zoom.evaluate('el=>el.open')
        if errors: raise AssertionError((w,errors))
        print('Viewport pass',w,h)
        page.close()

    # Reproduce the actual Symcon embedding problem: a 3400px iframe is
    # scrolled by the HOST page, yet the smartphone only displays 667px.
    for sandboxed in (False,True):
        page=browser.new_page(viewport={'width':390,'height':667},device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        sandbox=' sandbox="allow-scripts"' if sandboxed else ''
        page.set_content('<html><body style="margin:0;padding:0"><iframe id="sym"'+sandbox+' style="width:390px;height:3400px;border:0"></iframe></body></html>')
        page.evaluate('(source)=>{document.querySelector("iframe").srcdoc=source}',html)
        frame=page.frames[1]
        frame.locator('#dwm-root').wait_for()
        frame.evaluate("choose('models')")
        model=frame.locator('.dwx-mc-scroll').first
        model.scroll_into_view_if_needed()
        before=page.evaluate('scrollY')
        assert before>600,('not testing deeply scrolled parent',before)
        model.click(position={'x':100,'y':45},force=True)
        zoom=frame.locator('.dwd-zoom')
        zoom.wait_for(state='visible')
        page.wait_for_timeout(200)
        box=zoom.bounding_box() # global parent viewport coordinates
        assert box['y'] >= -1 and box['y']+box['height'] <= 667+1,('Zoom clipped in host',sandboxed,box)
        assert page.evaluate('scrollY')==before,'Zoom unexpectedly scrolled the host'
        assert frame.locator('.dwd-zoom-close').is_visible()
        if not sandboxed:
            page.screenshot(path=str(out/'DWDWeather_v1.1.35_Zoom_Smartphone_390x667.png'),full_page=False)
            # Scroll the host with an open zoom; still should remain in view.
            page.evaluate('window.scrollTo(0,1150)')
            page.wait_for_timeout(350)
            box=zoom.bounding_box()
            assert box['y']>=-1 and box['y']+box['height'] <= 667+1,('host scroll broke the dialog position',box)
        frame.locator('.dwd-zoom-close').click()
        assert not zoom.evaluate('el=>el.open')
        assert not errors,errors
        print('Embedded iframe pass; sandboxed:',sandboxed)
        page.close()
    browser.close()
print('v1.1.34 overview, tabs, responsive zoom and embedding tests: PASS')
