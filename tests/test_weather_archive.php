<?php
declare(strict_types=1);
require __DIR__.'/../DWDWeather/WeatherArchive.php';
$GLOBALS['objects']=[501=>['kind'=>'instance','parent'=>0,'ident'=>'archive']];
$GLOBALS['log'] = [];$GLOBALS['values']=[];$GLOBALS['changes']=[];$GLOBALS['nextid']=1000;
function IPS_InstanceExists(int $id):bool{return isset($GLOBALS['objects'][$id])&&$GLOBALS['objects'][$id]['kind']==='instance';}
function IPS_GetInstanceListByModuleID(string $guid):array{return [501];}
function IPS_GetObjectIDByIdent(string $ident,int $parent){foreach($GLOBALS['objects'] as $id=>$row){if(($row['parent']??null)===$parent&&($row['ident']??'')===$ident)return $id;}return false;}
function IPS_CreateCategory():int{$id=++$GLOBALS['nextid'];$GLOBALS['objects'][$id]=['kind'=>'category'];return $id;}
function IPS_CreateVariable(int $type):int{$id=++$GLOBALS['nextid'];$GLOBALS['objects'][$id]=['kind'=>'variable','type'=>$type];$GLOBALS['values'][$id]=0.0;return $id;}
function IPS_SetParent(int $id,int $parent):void{$GLOBALS['objects'][$id]['parent']=$parent;}
function IPS_SetIdent(int $id,string $ident):void{$GLOBALS['objects'][$id]['ident']=$ident;}
function IPS_SetName(int $id,string $name):void{$GLOBALS['objects'][$id]['name']=$name;}
function IPS_SetHidden(int $id,bool $hidden):void{$GLOBALS['objects'][$id]['hidden']=$hidden;}
function IPS_VariableExists(int $id):bool{return ($GLOBALS['objects'][$id]['kind']??'')==='variable';}
function AC_GetLoggingStatus(int $archive,int $id):bool{return (bool)($GLOBALS['log'][$archive][$id]??false);}
function AC_SetLoggingStatus(int $archive,int $id,bool $val):bool{$GLOBALS['log'][$archive][$id]=$val;return true;}
function AC_SetAggregationType(int $archive,int $id,int $val):bool{$GLOBALS['types'][$archive][$id]=$val;return true;}
function IPS_ApplyChanges(int $id):void{$GLOBALS['changes'][]=$id;}
function GetValue(int $id){return $GLOBALS['values'][$id]??0.0;}
function SetValue(int $id,$value):void{$GLOBALS['values'][$id]=$value;}
class FakeModule{
 use DWDWeatherArchive;
 public int $InstanceID=801;
 public array $props=[];
 private array $attr=['WeatherArchiveManaged'=>'{}','WeatherArchiveSnapshotHour'=>0];
 public function ReadPropertyBoolean(string $key):bool{return (bool)($this->props[$key]??false);}
 public function ReadPropertyInteger(string $key):int{return (int)($this->props[$key]??0);}
 public function ReadAttributeString(string $key):string{return (string)$this->attr[$key];}
 public function ReadAttributeInteger(string $key):int{return (int)$this->attr[$key];}
 public function WriteAttributeString(string $key,string $v):void{$this->attr[$key]=$v;}
 public function WriteAttributeInteger(string $key,int $v):void{$this->attr[$key]=$v;}
 public function SendDebug(string $tag,string $text,int $fmt):void{}
 public function dwSetIfDifferent(int $id,$value):void{if(GetValue($id)!==$value)SetValue($id,$value);}
 public function applyArchive():void{$this->dwWeatherArchiveConfigure();}
 public function capture(array $values,bool $fresh):void{$this->dwWeatherArchiveCaptureMOS($values,$fresh);}
 public function actual(array $values):void{$this->dwWeatherArchiveCaptureActual($values);}
}
function ok(bool $pass,string $msg):void{if(!$pass)throw new RuntimeException($msg);echo 'OK '.$msg."\n";}
$m=new FakeModule();$m->applyArchive();ok(count($GLOBALS['objects'])===1,'default leaves archive untouched');
$m->props=['DW_ARCHIVE_ENABLED'=>true,'DW_ARCHIVE_ID'=>501,'DW_ARCHIVE_TEMP_IST'=>true,'DW_ARCHIVE_TEMP_PROGNOSE'=>true,'DW_ARCHIVE_REGEN'=>true,'DW_ARCHIVE_GHI'=>true];$m->applyArchive();
$cat=IPS_GetObjectIDByIdent('DWD_WETTER_ARCHIV',801);
ok($cat!==false,'weather archive category created under weather module');
$temp=IPS_GetObjectIDByIdent('DWD_ARCHIV_TEMP_PROGNOSE',$cat);$rain=IPS_GetObjectIDByIdent('DWD_ARCHIV_REGEN',$cat);$actual=IPS_GetObjectIDByIdent('DWD_ARCHIV_TEMP_IST',$cat);
ok(AC_GetLoggingStatus(501,$temp)&&AC_GetLoggingStatus(501,$rain)&&AC_GetLoggingStatus(501,$actual),'only selected values logged');
$m->capture(['temp'=>7.75,'rain'=>1.25,'ghi'=>750],true);
ok(GetValue($temp)===7.75&&GetValue($rain)===1.25,'forecast snapshot written');
$m->capture(['temp'=>99,'rain'=>45,'ghi'=>1700],true);
ok(GetValue($temp)===7.75,'same hour cannot duplicate');
$m->actual(['mean'=>3.625,'validCount'=>2]);
ok(GetValue($actual)===3.63,'fresh actual sensor mean captured');
$m->actual(['mean'=>29,'validCount'=>0]);ok(GetValue($actual)===3.63,'invalid actual sensor is not archived');
$m->props['DW_ARCHIVE_REGEN']=false;$m->applyArchive();ok(!AC_GetLoggingStatus(501,$rain),'deselected field logging stops');
ok(IPS_GetObjectIDByIdent('DWD_ARCHIV_REGEN',$cat)===$rain,'deselected history variable preserved');
$m->props['DW_ARCHIVE_ENABLED']=false;$m->applyArchive();ok(!AC_GetLoggingStatus(501,$temp),'disabling archive stops managed logging');
ok(IPS_GetObjectIDByIdent('DWD_WETTER_ARCHIV',801)===$cat,'disabling does not delete category');
echo 'Weather archive tests: PASS'."\n";
