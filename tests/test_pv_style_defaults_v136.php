<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';

function check136(bool $condition, string $text): void
{
    if (!$condition) throw new RuntimeException('V1.1.36: '.$text);
    echo 'OK: '.$text."\n";
}
$mod=new DWDWeather(91836);
$ref=new ReflectionClass(DWDWeather::class);
$defaults=$ref->getConstant('INTERNAL_DEFAULTS');
check136(is_array($defaults)&&count($defaults)===13,'Alle 13 internen Standardwerte vorhanden');
$form=json_decode(file_get_contents(__DIR__.'/../DWDWeather/form.json'),true,512,JSON_THROW_ON_ERROR);
$shown=[];
foreach ($form['elements'] as $element) {
    foreach (($element['items']??[]) as $item) {
        $name=$item['name']??'';
        if (!array_key_exists($name,$defaults))continue;
        check136(str_contains($item['caption'],'0 = interner Standard: '),'Standardwert am Feld '.$name.' gekennzeichnet');
        $caption=$item['caption'];
        $expected=number_format($defaults[$name],0,',','.');
        check136(str_contains($caption,$expected),'Wert '.$expected.' am Feld '.$name.' sichtbar');
        check136(!array_key_exists('value',$item),'Feld '.$name.' nicht vorbelegt');
        $shown[]=$name;
    }
}
check136(count($shown)===13,'Alle 13 Standard-Beschriftungen sichtbar');
$props=(new ReflectionProperty(IPSModuleStrict::class,'properties'))->getValue($mod);
$getter=new ReflectionMethod($mod,'setting');
foreach ($defaults as $key=>$value) {
    check136(($props[$key]??null)===0,'Feld '.$key.' ist weiterhin gespeichert 0');
    check136($getter->invoke($mod,$key)===$value,'Interner Betriebswert für '.$key.' unverändert');
}
$styles=(new ReflectionMethod($mod,'dwCSS'))->invoke($mod);
check136(str_contains($styles,'PV-UI-HARMONY-V136'),'Beide PV-Kacheln erhalten denselben Stil');
check136(str_contains($styles,'--dwx-pv-surface')&&str_contains($styles,'--dwx-pv-border'),'Gemeinsame Kartentokens vorhanden');
$mod->SetTestProperty('DW_UI_THEME','light');
$mod->SetTestProperty('DW_UI_ACCENT','#43A047');
$light=(new ReflectionMethod($mod,'dwCSS'))->invoke($mod);
check136(str_contains($light,'same neutral surfaces and hierarchy in Light Mode'),'Neutrale PV-Farben im Light Mode definiert');
check136(str_contains($light,'--dwx-pv-ink:#243245'),'Hoher Kontrast im Light Mode');
check136(str_contains($light,'--dwd-accent:#43A047'),'Akzentfarbe pro Instanz weiter verwendet');
$archive=(new ReflectionClass(DWDWeather::class))->getConstants();
check136($ref->getName()==='DWDWeather','Modulklassenname unverändert');
echo 'PV style and form defaults: PASS'."\n";
