#!/usr/bin/env python3
"""Regenerate the neutral light color overrides for ForecastEngine's tile CSS.
Keep severe-weather colours and forecast model line colours unchanged.
"""
from pathlib import Path
import re, colorsys
import tinycss2

root = Path(__file__).resolve().parents[1]
source = (root/'libs/ForecastEngine.php').read_text(encoding='utf-8')
start = source.index('private function dwCSS(): string')
css_start = source.index('<style>', start) + len('<style>')
css_end = source.index('</style>', css_start)
css = source[css_start:css_end]
pat = re.compile(r'#([0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})(?![0-9a-fA-F])')


def components(h):
    if len(h) in (3, 4):
        h = ''.join(v*2 for v in h)
    if len(h)==8:
        h=h[:6]
    return [int(h[i:i+2],16) for i in (0,2,4)]


def neutral(rgb):
    hi=max(rgb);lo=min(rgb)
    return hi-lo<=36 or (hi-lo <= hi*0.14 and hi-lo < 46)


def recolor(h, property_name):
    rgb=components(h)
    if not neutral(rgb):return '#'+h
    mean=sum(rgb)/3
    name=property_name.lower()
    if name in ('color','fill','stroke'):
        if mean < 120:
            return '#364458'
        if mean < 174:
            return '#586778'
        if mean < 218:
            return '#47596C'
        return '#243245'
    if name.startswith('background') or name in ('background','box-shadow'):
        if mean < 28:return '#F7F9FC'
        if mean < 43:return '#FFFFFF'
        if mean < 70:return '#EDF2F7'
        return '#E6EBF1'
    if 'border' in name or name in ('outline','outline-color','scrollbar-color'):
        return '#D5DEE8'
    return '#'+h

skip_selector = re.compile(r'(?i)\.dwx-warn-level-[1-5]|\.dwx-warning\.dwx-l[1-5]|\.dwx-warn-state-(active|clear|error)|\.dwx-warnings-state-(active|clear|error)|\.dwx-mc-state-(expired|unavailable|disabled|cached_after_failure)\s+\.dwx-mc-status')
props={'color','fill','stroke','background','background-color','border','border-color','border-top','border-bottom','border-left','border-right','outline','outline-color','scrollbar-color','box-shadow'}


def convert(rule_list):
    out=[]
    for rule in rule_list:
        if rule.type=='at-rule':
            if rule.content is not None:
                nested=convert(tinycss2.parse_rule_list(rule.content,skip_whitespace=True,skip_comments=True))
                if nested:out.append('@'+rule.at_keyword+' '+tinycss2.serialize(rule.prelude).strip()+'{'+nested+'}')
            continue
        if rule.type!='qualified-rule':continue
        selector=tinycss2.serialize(rule.prelude).strip()
        if skip_selector.search(selector) or re.search(r'(?i)\.dwx-warning(?!s)|\.dwx-warn-state', selector):continue
        changed=[]
        for declaration in tinycss2.parse_declaration_list(rule.content,skip_whitespace=True,skip_comments=True):
            if declaration.type!='declaration':continue
            name=declaration.lower_name
            if name not in props:continue
            value=tinycss2.serialize(declaration.value).strip()
            converted=pat.sub(lambda m:recolor(m.group(1),name),value)
            if converted!=value:
                changed.append(name+':'+converted+('!important' if declaration.important else ''))
        if changed:out.append(selector+'{'+ ';'.join(changed) +';}')
    return '\n'.join(out)

result=convert(tinycss2.parse_stylesheet(css,skip_comments=True,skip_whitespace=True))
light=Path(root/'libs/LightTheme.css')
light.write_text('/* Generated neutral color overrides for Light Mode. */\n'+result+'\n',encoding='utf-8')
print('Generated',light,'size:',len(result),'characters;',result.count('{'),'rules')
