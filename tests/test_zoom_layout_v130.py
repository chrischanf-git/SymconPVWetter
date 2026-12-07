"""Browser checks for compact click values, tall zoom SVG and correctly masked Y axis."""
from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path(__file__).resolve().parents[1].joinpath('dashboard_preview_demo.html').read_text(encoding='utf-8')
output=Path('/mnt/data')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage','--disable-gpu'])
    for w,h in [(390,844),(1160,900)]:
        page=browser.new_page(viewport={'width':w,'height':h},device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e:errors.append(str(e)))
        page.set_content(raw,wait_until='load')
        page.evaluate("choose('models')")
        scroll=page.locator('.dwx-mc-scroll').first
        scroll.click(position={'x':95,'y':60},force=True)
        modal=page.locator('.dwd-zoom')
        assert modal.count()==1 and modal.evaluate('(el)=>el.open')
        point=page.locator('.dwd-zoom-chart circle[data-dwd-point-key]').first
        point.click(force=True)
        page.wait_for_timeout(360)
        res=page.evaluate('''() => {
          const box=(s)=>{const e=document.querySelector(s);if(!e)return null;const r=e.getBoundingClientRect();const cs=getComputedStyle(e);return {x:r.x,y:r.y,w:r.width,h:r.height,bg:cs.backgroundColor,scrollLeft:e.scrollLeft,scrollW:e.scrollWidth,clientW:e.clientWidth,scrollH:e.scrollHeight,clientH:e.clientHeight}};
          const svg=document.querySelector('.dwd-zoom-chart>svg');
          const start=svg?.querySelector('line[x1][x2]');
          return {modal:box('.dwd-zoom'),head:box('.dwd-zoom-head'),reading:box('.dwd-zoom-reading'),scroller:box('.dwd-zoom-scroller'),chart:box('.dwd-zoom-chart'),svg:box('.dwd-zoom-chart>svg'),axis:box('.dwd-zoom .dwd-axis-fixed'),firstLine:start?.getAttribute('x1'),font:getComputedStyle(document.querySelector('.dwd-zoom-reading-number')).fontSize,labels:document.querySelectorAll('.dwd-zoom-reading-number').length, errors:[]};}''')
        print(w,res)
        assert res['labels']>=1
        assert float(res['font'][:-2])<=21, 'Point number must be smaller than 27px'
        assert res['reading']['h']<=165
        assert res['svg']['h']>=420, 'Tall plot must use available zoom height'
        assert res['svg']['h']>=res['scroller']['h']*.70
        if res['scroller']['scrollW']>res['scroller']['clientW']+6:
            assert res['axis'] is not None, 'Fixed Y axis should exist when chart scrolls'
            assert abs(res['axis']['x']-res['scroller']['x'])<1.1, 'No pixels showing before fixed Y axis'
            assert res['axis']['bg']==res['scroller']['bg'], 'Pinned Y axis color must match chart background'
            assert res['axis']['w']<=95, 'Mask must cover only the Y axis gutter, not data'
            page.locator('.dwd-zoom-scroller').evaluate('(el)=>el.scrollLeft=450')
            page.wait_for_timeout(350)
            res2=page.evaluate('''() => {let s=document.querySelector('.dwd-zoom-scroller'),a=document.querySelector('.dwd-zoom .dwd-axis-fixed');return {s:s.getBoundingClientRect().x,a:a.getBoundingClientRect().x,offset:s.scrollLeft,background:getComputedStyle(s).backgroundColor,axisBg:getComputedStyle(a).backgroundColor}}''')
            print('scrolled',w,res2)
            assert res2['offset']>=200
            assert abs(res2['a']-res2['s'])<1.1
            assert res2['background']==res2['axisBg']
        else:
            assert res['axis'] is None, 'No sticky overlay if chart fits without scrolling'
        page.screenshot(path=str(output/f'DWDWeather_v1.1.30_Zoom_Modelle_{w}px.png'),full_page=False)
        page.locator('.dwd-zoom-close').click()
        assert not modal.evaluate('(e)=>e.open')
        page.evaluate("choose('hour')")
        page.locator('.dwx-hours-canvas > svg circle[data-dwd-point-key]').first.click(force=True)
        page.wait_for_timeout(220)
        assert page.locator('.dwd-zoom-chart > svg.dwx-hours-chart').count()==1
        assert page.locator('.dwd-zoom-chart .dwx-hours-grid').count()==0
        assert page.locator('.dwd-zoom-chart>svg').evaluate('(e)=>e.getBoundingClientRect().height')>=420
        page.screenshot(path=str(output/f'DWDWeather_v1.1.30_Zoom_24h_{w}px.png'),full_page=False)
        page.locator('.dwd-zoom-close').click()
        page.evaluate("choose('pv')")
        pv=page.locator('.dwx-chart-scroll').first
        pv.click(position={'x':98,'y':58},force=True)
        page.wait_for_timeout(280)
        assert modal.evaluate('(e)=>e.open')
        assert page.locator('.dwd-zoom-chart>svg').evaluate('(e)=>e.getBoundingClientRect().height')>=420
        page.locator('.dwd-zoom-close').click()
        assert not errors,errors
        page.close()
    browser.close()
print('v1.1.30 zoom layout tests: PASS')
