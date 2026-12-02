from pathlib import Path
from playwright.sync_api import sync_playwright
url=Path('/mnt/data/DWD_Modelle_V1_1_21_Vorschau.html').as_uri()
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
    for width,name in [(1160,'Desktop'),(390,'Mobil'),(320,'Schmal')]:
        page=browser.new_page(viewport={'width':width,'height':900},device_scale_factor=1)
        page.set_content(Path('/mnt/data/DWD_Modelle_V1_1_21_Vorschau.html').read_text(encoding='utf-8'),wait_until='load')
        page.wait_for_timeout(350)
        for state in (['active','cache'] if width==1160 else ['active']):
            if state!='active': page.get_by_role('button',name='Cache nach Fehler').click()
            page.screenshot(path=f'/mnt/data/DWD_Modelle_V1_1_21_{name}{"_Cache" if state!="active" else ""}.png',full_page=True)
            metrics=page.evaluate('''() => ({docW:document.documentElement.scrollWidth,clientW:document.documentElement.clientWidth,bodyW:document.body.scrollWidth,sourceWidth:document.querySelector('.dwx-mc-sources')?.getBoundingClientRect().width,cardW:document.querySelector('.dwx-mc-source')?.getBoundingClientRect().width,chartW:document.querySelector('.dwx-mc-scroll')?.getBoundingClientRect().width,viewport:window.innerWidth,forms:document.querySelectorAll('form.dwx-action-form').length})''')
            print(name,state,metrics)
        page.close()
    browser.close()
