<?php
declare(strict_types=1);
require __DIR__.'/MockSymcon.php';
require __DIR__.'/../DWDWeather/module.php';
function themeCheck(bool $ok, string $msg): void {
    if (!$ok) throw new RuntimeException('Theme test failure: '.$msg);
    echo "OK: $msg\n";
}
$mod=new DWDWeather(9876);
$props=(new ReflectionProperty(IPSModuleStrict::class,'properties'))->getValue($mod);
themeCheck($props['DW_UI_THEME']==='dark'&&$props['DW_UI_ACCENT']==='#E3BB75','Existing installations remain dark/gold by default');
$form=json_decode(file_get_contents(__DIR__.'/../DWDWeather/form.json'),true,512,JSON_THROW_ON_ERROR);
$appearance=null;
foreach($form['elements'] as $element){
    if(str_contains($element['caption']??'','Dark / Light'))$appearance=$element;
}
themeCheck(is_array($appearance) && count($appearance['items'])>=3,'Theme selection is present in instance configuration');
$select=array_values(array_filter($appearance['items'],static fn($e)=>($e['name']??'')==='DW_UI_THEME'));
$picker=array_values(array_filter($appearance['items'],static fn($e)=>($e['name']??'')==='DW_UI_ACCENT'));
themeCheck(($select[0]['type']??'')==='Select' && count($select[0]['options'])===2,'Dark and Light Mode choices');
themeCheck(($picker[0]['type']??'')==='SelectColor' && ($picker[0]['allowTransparent']??true)===false,'Native Symcon accent color picker without transparent');
$rules=new ReflectionMethod($mod,'dwThemeCSSRules');
$accent=new ReflectionMethod($mod,'dwThemeAccent');
$dark=$rules->invoke($mod);
themeCheck(str_contains($dark,'color-scheme:dark')&&!str_contains($dark,'Generated neutral'),'Dark theme leaves original tile palette intact');
themeCheck(str_contains($dark,'--dwd-accent:#E3BB75'),'Default gold accent');
$valid=[
  'DW_ORT'=>'Testort','DW_LAT'=>50.7,'DW_LON'=>12.8,'DW_WARNCELL_ID'=>'114521000',
  'DW_WARNGEBIET_NAME'=>'Erzgebirgskreis','DW_PV_KWP'=>6.7,'DW_PV_TILT'=>45,
  'DW_PV_AZIMUTH'=>45,'DW_PV_PR'=>.82,'DW_PV_ID_TAGESERTRAG'=>16425,
  'DW_PV_ID_GESAMTERTRAG'=>49528,'DW_PV_ID_LEISTUNG'=>23727,
  'DW_PV_UNIT_TAGESERTRAG'=>'Wh','DW_PV_UNIT_GESAMTERTRAG'=>'Wh','DW_PV_UNIT_LEISTUNG'=>'W',
];
foreach($valid as $key=>$value)$mod->SetTestProperty($key,$value);
$mod->ApplyChanges();
$mod->MeasureTick();
$tileId=$mod->GetIDForIdent('DWD_KACHEL_24H');
$before=(string)GetValue($tileId);
themeCheck(str_contains($before,'data-dwd-theme="1"'),'Standalone tile contains theme CSS');
$cat=IPS_GetObjectIDByIdent('DWD_PV_IST_STATE_JSON',$mod->InstanceID);
if($cat!==false)SetValue((int)$cat,'{"saved":"keep"}');
$fingerprint=$mod->ReadAttributeString('ConfigFingerprint');
$mod->SetTestProperty('DW_UI_THEME','light');
$mod->SetTestProperty('DW_UI_ACCENT','#43A047');
$mod->ApplyChanges();
$light=$rules->invoke($mod);
$after=(string)GetValue($tileId);
themeCheck(str_contains($light,'color-scheme:light')&&str_contains($light,'#F7F9FC')&&str_contains($light,'#D5DEE8'),'Light theme contains light panels/text/borders');
themeCheck(str_contains($light,'--dwd-accent:#43A047'),'Selected accent used in CSS');
themeCheck(!str_contains($after,'--dwd-accent:#E3BB75')&&str_contains($after,'--dwd-accent:#43A047'),'Cached independent tile recolored on ApplyChanges');
themeCheck(substr_count($after,'data-dwd-theme="1"')===1,'Cached HTML does not accumulate duplicate theme CSS');
themeCheck($mod->ReadAttributeString('ConfigFingerprint')===$fingerprint,'Theme changes do not clear PV/model learning caches');
if($cat!==false)themeCheck(GetValue((int)$cat)==='{"saved":"keep"}','Saved PV history unchanged after theme toggle');
$dashboard=$mod->GetVisualizationTile();
themeCheck(str_contains($dashboard,'<style id="dwm-instance-theme">') && str_contains($dashboard,'color-scheme:light'),'Dashboard initially renders in light mode');
themeCheck(!str_contains($dashboard,'__DWD_THEME_CSS__'),'No missing theme placeholder');
themeCheck(str_contains($dashboard,'\"appearance_css\"') || str_contains($dashboard,'"appearance_css"'),'Dashboard payload contains theme updates');
themeCheck(str_contains($light,'.dwx-warnings-state-active') && str_contains($light,'var(--dwx-warn-tint)'),'Official warning severity backgrounds preserved');
$mod->SetTestProperty('DW_UI_ACCENT','#123456;body{color:red}');
themeCheck($accent->invoke($mod)==='#E3BB75','Malicious and malformed colors fall back to safe default');
$mod->SetTestProperty('DW_UI_ACCENT','#FFFFFF');
$bright=$rules->invoke($mod);
themeCheck(str_contains($bright,'--dwd-accent:#FFFFFF')&& !str_contains($bright,'--dwd-accent-ink:#FFFFFF'),'Accent text meets contrast on light background');
$mod->SetTestProperty('DW_UI_THEME','dark');
$mod->SetTestProperty('DW_UI_ACCENT','#141414');
$darkAccent=$rules->invoke($mod);
themeCheck(str_contains($darkAccent,'--dwd-accent:#141414')&&!str_contains($darkAccent,'--dwd-accent-ink:#141414'),'Dark accent brightened for readability');
echo 'All appearance tests passed.\n';
