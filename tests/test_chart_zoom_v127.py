"""Browser regression for v1.1.30 chart-only hourly zoom, compact point values, axis seam."""
from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path(__file__).resolve().parents[1]
raw=(root/'dashboard_preview_demo.html').read_text(encoding='utf-8')
output=Path('/mnt/data')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    for width in (390,1160):
        page=browser.new_page(viewport={'width':width,'height':920}, device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda err:errors.append(str(err)))
        page.set_content(raw,wait_until='load')
        page.evaluate('choose("hour")')
        assert page.locator('.dwx-hours-canvas > svg.dwx-hours-chart').count()==1
        assert page.locator('.dwx-hours-grid').count()==1
        point=page.locator('.dwx-hours-canvas > svg circle[data-dwd-point-key]').first
        point.click(force=True)
        modal=page.locator('dialog.dwd-zoom')
        assert modal.count()==1 and modal.evaluate('(el)=>el.open')
        assert page.locator('.dwd-zoom-chart > svg.dwx-hours-chart').count()==1,'Only SVG should be zoomed'
        assert page.locator('.dwd-zoom-chart .dwx-hours-grid').count()==0,'No 2-hour values grid in popup'
        assert page.locator('.dwd-zoom-chart .dwx-hours-grid').count()==0,'Only hourly chart SVG, without hour cards in the modal'
        assert page.locator('.dwx-hours-grid').count()==1,'Values grid remains in normal 24h tile'
        assert page.locator('.dwd-zoom-chart svg circle[data-dwd-point-key]').count()>0
        numbers=page.locator('.dwd-zoom-reading-number').all_text_contents()
        units=page.locator('.dwd-zoom-reading-unit').all_text_contents()
        print('hourly',width,'numbers',numbers,'units',units)
        assert any('°C' in x for x in units),'Temperature unit must be extracted'
        assert any('mm' in x for x in units),'Rain unit must be extracted'
        font=page.locator('.dwd-zoom-reading-number').first.evaluate('(el)=>parseFloat(getComputedStyle(el).fontSize)')
        assert 18<=font<=21,f'Zoom point number should be compact (19px): {font}'
        page.screenshot(path=str(output/f'DWDWeather_v1.1.30_24h_Zoom_{width}px.png'),full_page=False)
        page.locator('.dwd-zoom-close').click()
        assert not modal.evaluate('(el)=>el.open'), 'Close button failed'
        page.evaluate('choose("models")')
        scroll=page.locator('.dwx-mc-scroll').first
        scroll.scroll_into_view_if_needed()
        scroll.evaluate('(el)=>el.scrollLeft=130')
        page.wait_for_timeout(350)
        metric=scroll.evaluate('''el=>{
            const ov=el.parentElement.querySelector(':scope > .dwd-axis-fixed');
            const s=el.getBoundingClientRect();const r=ov?.getBoundingClientRect();
            const c=ov?.querySelector('svg').getBoundingClientRect();
            return {left:r?.left,expected:s.left,width:r?.width,scrollWidth:el.scrollWidth,clientWidth:el.clientWidth,
                    chartOffset:parseFloat(getComputedStyle(el).paddingLeft),cloneLeft:c?.left}
        }''')
        print('small',width,metric)
        if metric['scrollWidth']>metric['clientWidth']+6:
            assert 30<=metric['width']<=80 and abs(metric['left']-metric['expected'])<.2, 'Pinned scale matches SVG plot boundary without hiding data'
        else: assert metric['left'] is None, 'No fake pinned axis when chart fits desktop'
        scroll.click(position={'x':145 if width==390 else 270,'y':55})
        assert modal.evaluate('(el)=>el.open')
        z=page.locator('.dwd-zoom-scroller')
        z.evaluate('(el)=>el.scrollLeft=230')
        page.wait_for_timeout(320)
        position=z.evaluate('''el=>{
            const ov=el.parentElement.querySelector(':scope > .dwd-axis-fixed');
            const s=el.getBoundingClientRect();const r=ov?.getBoundingClientRect();
            return {left:r?.left,expected:s.left,width:r?.width,padding:getComputedStyle(el).paddingLeft,clientWidth:el.clientWidth,scrollWidth:el.scrollWidth,
                    axisRight:r?.right,scrollLeft:el.scrollLeft}
        }''')
        print('zoom',width,position)
        if position['scrollWidth']>position['clientWidth']+6:
            assert abs(position['left']-position['expected'])<.2, f'Scrolling pixels leak left of axis: {position}'
            assert position['width']>58,'Scale must mask padded zone too'
        else: assert position['left'] is None,'No overlay needed when zoom graph fits'
        # choose a model datum after entering large chart
        circle=page.locator('.dwd-zoom-chart svg circle[data-dwd-point-key]').first
        circle.click(force=True)
        assert page.locator('.dwd-zoom-reading-number').count()>=1
        page.screenshot(path=str(output/f'DWDWeather_v1.1.30_Modelle_Zoom_{width}px.png'),full_page=False)
        assert not errors,errors
        page.close()
    browser.close()
print('v1.1.30 chart interaction regression: PASS')
