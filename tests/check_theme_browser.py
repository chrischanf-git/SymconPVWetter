from pathlib import Path
from playwright.sync_api import sync_playwright
root=Path('/mnt/data')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium', args=['--no-sandbox','--disable-dev-shm-usage'])
    for key in ['Dark_Gold','Light_Green','Light_Gold']:
        raw=(root/f'DWDWeather_V1.1.28_{key}_Vorschau.html').read_text(encoding='utf-8')
        for width,label in [(1160,'Desktop'),(390,'Smartphone')]:
            page=browser.new_page(viewport={'width':width,'height':900},device_scale_factor=1)
            errors=[]
            page.on('pageerror',lambda e: errors.append(str(e)))
            page.set_content(raw,wait_until='load')
            page.wait_for_timeout(120)
            assert page.locator('#dwm-overview').count()==1
            assert page.locator('.dwm-card').count()==5
            assert page.locator('.dwx-weekgrid').count()>0
            # Compare expected computed background and accent in both modes.
            colors=page.evaluate('''() => ({body:getComputedStyle(document.body).backgroundColor,main:getComputedStyle(document.querySelector('.dwm')).backgroundColor,
                card:getComputedStyle(document.querySelector('.dwm-card')).backgroundImage,
                text:getComputedStyle(document.querySelector('.dwm')).color,
                accent:getComputedStyle(document.documentElement).getPropertyValue('--dwd-accent').trim(),
                scrollW:document.documentElement.scrollWidth,clientW:document.documentElement.clientWidth})''')
            assert not errors, (key,width,errors)
            assert colors['accent'].lower()==('green' if False else {'Dark_Gold':'#e3bb75','Light_Green':'#43a047','Light_Gold':'#d99f3b'}[key])
            if key.startswith('Light'):
                assert colors['body']=='rgb(244, 247, 250)',(key,colors)
            else:
                assert colors['body']=='rgb(12, 14, 17)',(key,colors)
            assert colors['scrollW']<=width+2,(key,width,colors)
            print('PASS',key,width,colors)
            if width==1160 or key=='Light_Green':
                page.screenshot(path=str(root/f'DWDWeather_V1.1.28_{key}_{label}.png'),full_page=False)
            # Switch between all real tiles and inspect colors.
            for choice in ['hour','warnings','pv','models','reality']:
                page.evaluate('(k)=>choose(k)',choice)
                color=page.locator('.dwx').first.evaluate('(n)=>({background:getComputedStyle(n).backgroundImage,color:getComputedStyle(n).color})')
                assert page.locator('.dwx').count()>0
                if key.startswith('Light'):
                    assert '36, 50, 69' in color['color'],(key,width,choice,color)
            if key=='Light_Green' and width==390:
                page.screenshot(path=str(root/'DWDWeather_V1.1.28_Light_Green_PV_Smartphone.png'),full_page=False)
                # zoom remains theme-aware (depends on chart availability)
                page.evaluate("choose('models')")
                modal_opened=page.evaluate('''() => {let g=document.querySelector('.dwx-mc-scroll svg'); if(!g)return false; g.dispatchEvent(new MouseEvent('click',{bubbles:true,clientX:200,clientY:180}));return !!document.querySelector('.dwd-zoom[open]')}''')
                if modal_opened:
                    zcolor=page.locator('.dwd-zoom').evaluate('(n)=>getComputedStyle(n).backgroundColor')
                    assert zcolor=='rgb(255, 255, 255)',zcolor
                    page.screenshot(path=str(root/'DWDWeather_V1.1.28_Light_Green_Zoom.png'),full_page=False)
            page.close()
    browser.close()
