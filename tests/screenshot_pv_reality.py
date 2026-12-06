from pathlib import Path
from playwright.sync_api import sync_playwright
src=Path('/mnt/data/DWD_PV_Ist_V1_1_23_Vorschau.html')
master=Path('/mnt/data/DWD_Hauptkachel_V1_1_23_Vorschau.html')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
    for width,title in [(1160,'Desktop'),(390,'Mobil'),(320,'Schmal')]:
        page=browser.new_page(viewport={'width':width,'height':980},device_scale_factor=1)
        errors=[]
        page.on('pageerror',lambda e: errors.append(str(e)))
        page.set_content(src.read_text(encoding='utf-8'),wait_until='load')
        page.screenshot(path=f'/mnt/data/DWD_PV_Ist_V1_1_23_{title}.png',full_page=True)
        stats=page.evaluate('''() => ({docW:document.documentElement.scrollWidth,innerW:innerWidth,cardRows:document.querySelector('.dwx-pvr-keymetrics')?.getBoundingClientRect().height,contents:document.querySelectorAll('.demo-panel:not([hidden]) .dwx-pvr-primary').length,detailOpen:document.querySelector('.dwx-pvr-details')?.open})''')
        print('Standalone',title,stats,'errors',errors)
        assert stats['docW']<=width, 'Page horizontally overflows viewport'
        assert stats['contents']==4
        assert not errors
        if width==390:
            page.locator('.demo-panel:not([hidden]) .dwx-pvr-details summary').first.click()
            assert page.locator('.demo-panel:not([hidden]) .dwx-pvr-details').first.evaluate('(n)=>n.open')
            page.screenshot(path='/mnt/data/DWD_PV_Ist_V1_1_23_Mobil_Details.png',full_page=True)
            page.get_by_role('button',name='Messwertfehler').click()
            assert 'Messwerte prüfen' in page.locator('.dwx-pvr-status').filter(visible=True).first.inner_text()
            page.screenshot(path='/mnt/data/DWD_PV_Ist_V1_1_23_Mobil_Warnung.png',full_page=True)
            page.get_by_role('button',name='Nicht eingerichtet').click()
            assert page.locator('.dwx-pvr-setup').filter(visible=True).count()==1
        page.close()
    page=browser.new_page(viewport={'width':1160,'height':900},device_scale_factor=1)
    errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.set_content(master.read_text(encoding='utf-8'),wait_until='load')
    print('Main tiles',page.locator('.dwm-card').count())
    page.locator('.dwm-card[data-key="reality"]').click()
    page.locator('.dwx-pvrv2').wait_for()
    page.screenshot(path='/mnt/data/DWD_PV_Ist_V1_1_23_Hauptkachel.png',full_page=True)
    assert page.locator('.dwx-pvr-primary').count()==4
    assert not errors,errors
    page.close()
    browser.close()
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
    page=browser.new_page(viewport={'width':390,'height':920},device_scale_factor=1)
    errors=[]
    page.on('pageerror',lambda e: errors.append(str(e)))
    page.set_content(master.read_text(encoding='utf-8'),wait_until='load')
    page.locator('.dwm-card[data-key="reality"]').click()
    page.locator('.dwx-pvr-details summary').first.click()
    page.evaluate('''() => handleMessage(JSON.stringify({type:"pv_live",values:{day_kwh:5.25,power_kw:3.46,total_kwh:19234.72}}))''')
    assert page.locator('.dwx-pvr-details').first.evaluate('(n)=>n.open')
    assert '5,25' in page.locator('.dwx-pvr-primary [data-dwd-live="day_kwh"]').inner_text()
    assert '3,46' in page.locator('.dwx-pvr-quick [data-dwd-live="power_kw"]').inner_text()
    assert page.locator('.dwx-pvrv2').count()==1
    assert page.evaluate('document.documentElement.scrollWidth')<=390
    assert errors==[],errors
    page.screenshot(path='/mnt/data/DWD_PV_Ist_V1_1_23_Hauptkachel_Mobil_Details.png',full_page=True)
    print('Main mobile live partial update, preserved details and no overflow: PASS')
    browser.close()
