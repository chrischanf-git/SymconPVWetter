from pathlib import Path
from playwright.sync_api import sync_playwright
raw=Path('/mnt/data/DWD_Hauptkachel_V1_1_22_Vorschau.html').read_text(encoding='utf-8')
with sync_playwright() as pw:
    browser=pw.chromium.launch(headless=True,executable_path='/usr/bin/chromium',args=['--no-sandbox','--disable-dev-shm-usage'])
    for width in [1140,390]:
        page=browser.new_page(viewport={'width':width,'height':820})
        errors=[]
        page.on('pageerror',lambda err:errors.append(str(err)))
        page.set_content(raw,wait_until='load')
        page.evaluate('choose("models")')
        page.screenshot(path=f'/mnt/data/DWD_Hauptkachel_V1_1_22_Modelle_{width}px.png',full_page=True)
        print(width,page.locator('#dwm-detailtitle').inner_text(),page.locator('.dwx-mcv2').count(),page.locator('.dwx-mc-source').count(),errors)
        if errors: raise RuntimeError(errors)
        page.close()
    browser.close()
