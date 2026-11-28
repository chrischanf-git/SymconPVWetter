<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
$module=new DWDWeather(98112);
$svgMethod=new ReflectionMethod($module,'dwWeekIcon');
$weatherMethod=new ReflectionMethod($module,'dwWeather');

$cases = [
    [51, 'Leichter Nieselregen', 'rain'],
    [61, 'Leichter Regen', 'rain'],
    [63, 'Regen', 'rain'],
    [65, 'Starker Regen', 'rain'],
    [80, 'Leichter Regenschauer', 'showers'],
    [81, 'Regenschauer', 'showers'],
    [82, 'Starker Regenschauer', 'showers'],
    [71, 'Leichter Schneefall', 'snow'],
    [73, 'Schnee', 'snow'],
    [75, 'Starker Schneefall', 'snow'],
    [85, 'Leichter Schneeschauer', 'snow-showers'],
    [86, 'Starker Schneeschauer', 'snow-showers'],
    [68, 'Leichter Schneeregen', 'sleet'],
    [83, 'Leichter Schneeregenschauer', 'sleet'],
    [95, 'Gewitter', 'storm'],
];
$output=[];
foreach ($cases as [$code,$description,$type]) {
    [$emoji,$caption]=$weatherMethod->invoke($module,(float)$code,65.0);
    if ($caption!==$description) throw new RuntimeException("Falsche DWD-Zuordnung fuer $code: $caption");
    $html=$svgMethod->invoke($module,$caption);
    if (!str_contains($html,'is-'.$type.'"') || !str_contains($html,'<svg') || !str_contains($html,'</svg>')) {
        throw new RuntimeException("Falscher Icon-Typ fuer $code / $caption");
    }
    $output[$code]=$html;
}
if (substr_count($output[71],'data-snowflake="user-reference"') !== 1 ||
    substr_count($output[73],'data-snowflake="user-reference"') !== 2 ||
    substr_count($output[75],'data-snowflake="user-reference"') !== 3 ||
    substr_count($output[85],'data-snowflake="user-reference"') !== 2 ||
    substr_count($output[86],'data-snowflake="user-reference"') !== 3) {
    throw new RuntimeException('Schneeflocken-Anzahl passt nicht zur Staerke');
}
$svgSource=(string)file_get_contents(__DIR__.'/../DWDWeather/assets/snowflake.svg');
if (!preg_match('/<path[^>]*d="([^"]+)"/', $svgSource, $match)) throw new RuntimeException('Referenzschneeflocke fehlt');
foreach ([71,73,75,85,86] as $code) {
    if (!str_contains($output[$code],'d="'.$match[1].'"')) throw new RuntimeException('Flockengeometrie stimmt nicht: '.$code);
}
foreach ([61,63,65] as $code) {
    if (!str_contains($output[$code],'stroke="#86c4ea"')) throw new RuntimeException('Regen muss Striche nutzen');
}
foreach ([80,81,82] as $code) {
    if (!str_contains($output[$code],'fill="#82c9f2"')) throw new RuntimeException('Schauer muss dickere Tropfen nutzen');
}
if ($output[61]===$output[80] || $output[71]===$output[85]) throw new RuntimeException('Regen/Schauer bzw. Schnee/Schauer zu aehnlich');
$light=$svgMethod->invoke($module,'Leicht bewölkt');
$cloudy=$svgMethod->invoke($module,'Bewölkt');
if (!str_contains($light,'translate(3.5 2)') || !str_contains($cloudy,'translate(-1 0)') ||
    !str_contains($light,'M13 5l1.55-1.55') || !str_contains($cloudy,'mask="url(#dwx-weather-mask-')) {
    throw new RuntimeException('Bewoelkungs-Icons aus Version 1.1.3 nicht erhalten');
}
$cards='';
$examples = [
    ['Heiter','Heiter','Sonne'],
    ['Leicht bewölkt','Leicht bewölkt','Wenig Wolken'],
    ['Bewölkt','Bewölkt','Mehr Wolken'],
    ['Bedeckt','Bedeckt','Ohne Sonne'],
    ['Leichter Regen','Leichter Regen','2 feine Linien'],
    ['Regen','Regen','3 feine Linien'],
    ['Starker Regen','Starker Regen','4 feine Linien'],
    ['Leichter Regenschauer','Leichter Regenschauer','2 dicke Tropfen'],
    ['Regenschauer','Regenschauer','3 dicke Tropfen'],
    ['Starker Regenschauer','Starker Regenschauer','4 dicke Tropfen'],
    ['Leichter Schneefall','Leichter Schneefall','1 Flocke'],
    ['Schnee','Schnee','2 Flocken'],
    ['Starker Schneefall','Starker Schneefall','3 Flocken'],
    ['Leichter Schneeschauer','Leichter Schneeschauer','2 versetzte Flocken'],
    ['Starker Schneeschauer','Starker Schneeschauer','3 versetzte Flocken'],
    ['Schneeregen','Schneeregen','Flocke und Regen'],
    ['Gewitter','Gewitter','Blitz'],
    ['Nebel','Nebel','Dunst'],
];
foreach ($examples as [$name,$label,$note]) {
    $svg=$svgMethod->invoke($module,$name);
    $cards.='<article class="icon-card"><h3>'.htmlspecialchars($label,ENT_QUOTES,'UTF-8').'</h3>' .
        '<div class="icon-large">'.$svg.'</div>' .
        '<div class="icon-small"><span>29 px</span>'.$svgMethod->invoke($module,$name).'</div>' .
        '<p>'.htmlspecialchars($note,ENT_QUOTES,'UTF-8').'</p></article>';
}
$html='<!doctype html><html lang="de"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">' .
    '<title>DWD Wettericons 1.1.4</title><style>' .
    '*{box-sizing:border-box}body{margin:0;background:#0b0d10;color:#e8edf3;font:14px system-ui,-apple-system,Segoe UI,sans-serif}' .
    'main{max-width:1170px;margin:0 auto;padding:30px 20px 50px}.eyebrow{font-size:11px;letter-spacing:.17em;color:#d0b478}' .
    'h1{font-size:30px;letter-spacing:-1px;margin:9px 0 8px}header p{color:#98a4b2;max-width:760px;line-height:1.5;margin:0 0 22px}' .
    '.grid{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));gap:10px}.icon-card{border:1px solid #30363e;background:#181c20;border-radius:7px;padding:12px;min-width:0}' .
    '.icon-card h3{font-size:12px;min-height:30px;line-height:1.3;margin:0}.icon-card p{font-size:11px;min-height:23px;color:#a3acb8;margin:9px 0 0}' .
    '.icon-large{height:105px;display:flex;align-items:center;justify-content:center}.icon-large .dwx-week-icon svg{width:79px;height:79px}' .
    '.icon-small{border-top:1px solid #323841;display:flex;gap:12px;justify-content:center;align-items:center;height:45px;color:#9ba9b8;font-size:10px}' .
    '.icon-small .dwx-week-icon svg{width:29px;height:29px}' .
    '.dwx-week-icon{display:flex;align-items:center;justify-content:center}.dwx-week-icon svg{fill:none;stroke:#e6bf77;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}' .
    '.dwx-week-icon.is-rain svg,.dwx-week-icon.is-showers svg,.dwx-week-icon.is-snow svg,.dwx-week-icon.is-snow-showers svg,.dwx-week-icon.is-sleet svg{stroke:#b9c5d0}' .
    '.dwx-week-icon.is-fog svg,.dwx-week-icon.is-cloud svg{stroke:#b9c5d0}' .
    '@media(max-width:1000px){.grid{grid-template-columns:repeat(4,1fr)}}@media(max-width:650px){.grid{grid-template-columns:repeat(2,1fr)}main{padding:22px 12px}h1{font-size:25px}}' .
    '</style></head><body><main><header><span class="eyebrow">DWD WETTER &amp; PV · V1.1.4</span><h1>Niederschlag &amp; Wettericons</h1>' .
    '<p>Alle Wettericons direkt aus dem Modulrenderer. Gleichmäßiger Regen wird mit feinen Strichen dargestellt, Schauer mit kräftigen Tropfen; Schneefall und Schneeschauer mit unterschiedlich vielen Schneeflocken aus deiner Vorlage. Unter jedem Icon die tatsächliche Kachelgröße.</p></header>' .
    '<section class="grid">'.$cards.'</section></main></body></html>';
file_put_contents(getenv('DWD_ICON_PREVIEW_OUT') ?: sys_get_temp_dir().'/DWD_Wettericons_V1_1_4_Vorschau.html', $html);
echo "Wettericon-Tests: PASS\n";
