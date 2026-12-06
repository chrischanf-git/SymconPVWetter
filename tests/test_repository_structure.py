#!/usr/bin/env python3
"""Check the root folder rules imposed by IP-Symcon's PHP module loader.

Every non-hidden root directory that isn't an explicitly permitted helper
folder is interpreted as a module and therefore must contain module.json.
Reference: https://www.symcon.de/de/service/dokumentation/entwicklerbereich/sdk-tools/sdk-php/struktur/
"""

from pathlib import Path
import json
import sys

ROOT = Path(__file__).resolve().parents[1]
EXEMPT = {'libs', 'docs', 'imgs', 'tests', 'actions'}
INVALID = []
MODULES = []

for directory in sorted(ROOT.iterdir()):
    if not directory.is_dir() or directory.name.startswith('.'):
        continue
    if directory.name in EXEMPT:
        continue
    descriptor = directory / 'module.json'
    if not descriptor.is_file():
        INVALID.append(f"{directory.name}/: missing module.json")
        continue
    try:
        module = json.loads(descriptor.read_text(encoding='utf-8'))
    except (ValueError, UnicodeDecodeError) as exc:
        INVALID.append(f"{directory.name}/module.json: invalid JSON: {exc}")
        continue
    if not isinstance(module, dict) or not module.get('id') or not module.get('name'):
        INVALID.append(f"{directory.name}/module.json: missing required id or name")
        continue
    MODULES.append(directory.name)

library = ROOT / 'library.json'
if not library.exists():
    INVALID.append('library.json missing at repository root')
else:
    try:
        data = json.loads(library.read_text(encoding='utf-8'))
        if not isinstance(data, dict) or not data.get('id'):
            INVALID.append('library.json: missing library id')
    except (ValueError, UnicodeDecodeError) as exc:
        INVALID.append(f'library.json: invalid JSON: {exc}')

if 'DWDWeather' not in MODULES:
    INVALID.append('DWDWeather module was not detected')

if INVALID:
    print('IP-Symcon repository structure FAILED:')
    for issue in INVALID:
        print('  -', issue)
    sys.exit(1)

print('IP-Symcon repository structure OK; modules:', ', '.join(MODULES))
