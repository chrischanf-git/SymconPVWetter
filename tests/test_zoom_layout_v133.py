"""Visual regression: zoom roughly 3x its original height but never scrolls vertically on a phone."""
from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path(__file__).resolve().parents[1].joinpath('dashboard_preview_demo.html').read_text(encoding='utf-8')
out=Path('/mnt/data')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    for w,h in [(390,844),(390,667),(320,568),(1160,900)]:
        page=browser.new_page(viewport={'width':w,'height':h},device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(raw,wait_until='load')
        for tab,sel in [('models','.dwx-mc-scroll'),('hour','.dwx-hours-canvas'),('pv','.dwx-chart-scroll')]:
            page.evaluate(f"choose('{tab}')")
            source=page.locator(sel).first
            assert source.count(),f'{tab} is missing'
            initial=source.evaluate('el=>{const svg=el.querySelector("svg[viewBox]");return svg?.getBoundingClientRect().height||el.getBoundingClientRect().height}')
            chart_bbox=source.bounding_box()
            source.click(position={'x':min(102,int(chart_bbox['width']-12)),'y':min(50,int(chart_bbox['height']-12))},force=True)
            zoom=page.locator('.dwd-zoom')
            assert zoom.evaluate('(el)=>el.open')
            if tab!='pv':
                point=page.locator('.dwd-zoom-chart circle[data-dwd-point-key]').first
                assert point.count(),f'{tab} missing selectable point'
                point.click(force=True)
            page.wait_for_timeout(250)
            m=page.evaluate('''() => {
              const g=q=>{const e=document.querySelector(q);if(!e)return null;const r=e.getBoundingClientRect();return {x:r.x,y:r.y,w:r.width,h:r.height,scrollHeight:e.scrollHeight,clientHeight:e.clientHeight,scrollWidth:e.scrollWidth,clientWidth:e.clientWidth,bg:getComputedStyle(e).backgroundColor}};
              return {modal:g('.dwd-zoom'),head:g('.dwd-zoom-head'),reading:g('.dwd-zoom-reading'),scroller:g('.dwd-zoom-scroller'),chart:g('.dwd-zoom-chart'),svg:g('.dwd-zoom-chart>svg'),axis:g('.dwd-zoom .dwd-axis-fixed'),help:g('.dwd-zoom-help'),vh:innerHeight,font:document.querySelector('.dwd-zoom-reading-number')?getComputedStyle(document.querySelector('.dwd-zoom-reading-number')).fontSize:null};}''')
            target=min(round(initial*3),m['vh']-(12 if w<=600 else 32)-m['head']['h']-m['reading']['h']-m['help']['h']-4-13-10)
            print('SIZE',w,h,tab,'normal',round(initial,1),'zoom',round(m['chart']['h'],1),'target',round(target,1),'modal',round(m['modal']['h'],1),'scrollVertical',m['scroller']['scrollHeight']-m['scroller']['clientHeight'],flush=True)
            assert abs(m['chart']['h']-target)<8, f'{tab}@{w} zoom not around 3x original'
            assert m['scroller']['scrollHeight']<=m['scroller']['clientHeight']+1, f'{tab}@{w} scroller must be horizontal only'
            assert m['modal']['h']<=h-(10 if w<=600 else 30)+2, f'{tab}@{w} dialog too high for viewport'
            assert m['modal']['y']>=-1 and m['modal']['y']+m['modal']['h']<=h+1, f'{tab}@{w} dialog clipped'
            if tab=='models':
                assert m['font']=='19px'
                if m['scroller']['scrollWidth']>m['scroller']['clientWidth']+6:
                    assert m['axis'] is not None, f'model comparison fixed axis missing @{w}'
                    assert abs(m['axis']['x']-m['scroller']['x'])<1.6, f'model axis disconnected at left'
                    assert m['axis']['bg']==m['scroller']['bg'], 'Pinned background differs'
                    page.locator('.dwd-zoom-scroller').evaluate('(el)=>el.scrollLeft=260')
                    page.wait_for_timeout(180)
                    axis=page.locator('.dwd-zoom .dwd-axis-fixed').bounding_box()
                    scroll=page.locator('.dwd-zoom-scroller').bounding_box()
                    assert abs(axis['x']-scroll['x'])<1.6, 'Left Y axis moved when scrolling'
                else:
                    assert m['axis'] is None, 'No sticky Y overlay needed when plot fits'
            if tab=='hour':
                assert page.locator('.dwd-zoom-chart > svg.dwx-hours-chart').count()==1
                assert page.locator('.dwd-zoom-chart .dwx-hours-grid').count()==0
            if tab=='models':
                page.screenshot(path=str(out/f'DWDWeather_v1.1.33_Modelle_Zoom_{w}x{h}.png'),full_page=False)
            if tab=='hour':
                page.screenshot(path=str(out/f'DWDWeather_v1.1.33_24h_Zoom_{w}x{h}.png'),full_page=False)
            page.locator('.dwd-zoom-close').click()
            assert not zoom.evaluate('(el)=>el.open')
        assert not errors,errors
        page.close()
    browser.close()
print('v1.1.33 resize/zoom/axis/scroll tests: PASS')
