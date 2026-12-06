<?php
declare(strict_types=1);

/**
 * Wetter-Archiv for the existing DWDWeather instance.
 * Numeric child variables are logged by Symcon's Archive Control; no database,
 * no extra DWD requests and no changes to the PV learning archive.
 * All future weather values are explicitly labelled as forecasts (not measured).
 */
trait DWDWeatherArchive
{
    private function dwArchiveFields(): array
    {
        return [
            'TEMP_IST'      => ['property'=>'DW_ARCHIVE_TEMP_IST','label'=>'Außentemperatur Ist (°C)','key'=>null,'min'=>-60,'max'=>65,'digits'=>2],
            'TEMP_PROGNOSE' => ['property'=>'DW_ARCHIVE_TEMP_PROGNOSE','label'=>'MOSMIX Temperatur nächste Stunde (°C)','key'=>'temp','min'=>-60,'max'=>65,'digits'=>2],
            'REGEN'         => ['property'=>'DW_ARCHIVE_REGEN','label'=>'MOSMIX Niederschlag nächste Stunde (mm)','key'=>'rain','min'=>0,'max'=>200,'digits'=>2],
            'REGEN_PROB'    => ['property'=>'DW_ARCHIVE_REGEN_PROB','label'=>'MOSMIX Regenrisiko nächste Stunde (%)','key'=>'prob','min'=>0,'max'=>100,'digits'=>1],
            'SONNEN_MIN'    => ['property'=>'DW_ARCHIVE_SONNEN_MIN','label'=>'MOSMIX Sonnenschein nächste Stunde (min)','key'=>'sun','min'=>0,'max'=>3600,'digits'=>1],
            'WIND'          => ['property'=>'DW_ARCHIVE_WIND','label'=>'MOSMIX Wind nächste Stunde (km/h)','key'=>'wind','min'=>0,'max'=>350,'digits'=>1],
            'WOLKEN'        => ['property'=>'DW_ARCHIVE_WOLKEN','label'=>'MOSMIX Bewölkung nächste Stunde (%)','key'=>'cloud','min'=>0,'max'=>100,'digits'=>1],
            'GHI'           => ['property'=>'DW_ARCHIVE_GHI','label'=>'MOSMIX Globalstrahlung nächste Stunde (W/m²)','key'=>'ghi','min'=>0,'max'=>1500,'digits'=>1],
        ];
    }

    private function dwArchiveIsSelected(string $key): bool
    {
        $fields=$this->dwArchiveFields();
        return isset($fields[$key]) && $this->ReadPropertyBoolean($fields[$key]['property']);
    }

    private function dwArchiveControlValid(int $archive): bool
    {
        if ($archive<=0 || !IPS_InstanceExists($archive)) return false;
        return in_array($archive,IPS_GetInstanceListByModuleID('{43192F0B-135B-4CE7-A0A7-1475603F3060}'),true);
    }

    /** Called after ApplyChanges/ensureVariables; no existing PV data are deleted. */
    private function dwWeatherArchiveConfigure(): void
    {
        $old=json_decode($this->ReadAttributeString('WeatherArchiveManaged'),true);
        if(!is_array($old))$old=[];
        $enabled=$this->ReadPropertyBoolean('DW_ARCHIVE_ENABLED');
        $archive=(int)$this->ReadPropertyInteger('DW_ARCHIVE_ID');
        $valid=$enabled&&$this->dwArchiveControlValid($archive);
        $desired=[];
        if($valid){
            $cat=@IPS_GetObjectIDByIdent('DWD_WETTER_ARCHIV',$this->InstanceID);
            if($cat===false){
                $cat=IPS_CreateCategory();
                IPS_SetParent($cat,$this->InstanceID);
                IPS_SetIdent($cat,'DWD_WETTER_ARCHIV');
                IPS_SetName($cat,'Wetter-Archiv');
            }
            foreach($this->dwArchiveFields() as $key=>$field){
                $ident='DWD_ARCHIV_'.$key;
                $id=@IPS_GetObjectIDByIdent($ident,$cat);
                if(!$this->dwArchiveIsSelected($key)){
                    if($id!==false) IPS_SetHidden($id,true);
                    continue;
                }
                if($id===false){
                    $id=IPS_CreateVariable(2);
                    IPS_SetParent($id,$cat);
                    IPS_SetIdent($id,$ident);
                    IPS_SetName($id,$field['label']);
                }
                IPS_SetHidden($id,false);
                $desired[(string)$id]=$archive;
            }
        }elseif($enabled){
            $this->SendDebug('Wetter-Archiv','Bitte eine vorhandene Archive-Control-Instanz wählen.',0);
        }
        // Stop logging only variables that this module itself previously managed.
        $dirty=[];
        foreach($old as $id=>$archiveId){
            $id=(int)$id;$archiveId=(int)$archiveId;
            if(isset($desired[(string)$id]) && $desired[(string)$id]===$archiveId)continue;
            if($this->dwArchiveControlValid($archiveId)&&IPS_VariableExists($id)){
                if(AC_GetLoggingStatus($archiveId,$id)){
                    AC_SetLoggingStatus($archiveId,$id,false);$dirty[$archiveId]=true;
                }
            }
        }
        foreach($desired as $id=>$archiveId){
            $id=(int)$id;
            if(!AC_GetLoggingStatus($archiveId,$id)){
                AC_SetLoggingStatus($archiveId,$id,true);
                // Standard aggregate: average/min/max; rainfall forecast is a
                // per-hour predicted quantity, NOT a cumulative counter.
                if(!isset($old[(string)$id])) AC_SetAggregationType($archiveId,$id,0);
                $dirty[$archiveId]=true;
            }
        }
        foreach(array_keys($dirty) as $archiveId) IPS_ApplyChanges((int)$archiveId);
        if($desired!==$old){
            $this->WriteAttributeString('WeatherArchiveManaged',json_encode($desired,JSON_THROW_ON_ERROR));
            $this->WriteAttributeInteger('WeatherArchiveSnapshotHour',0);
        }
    }

    private function dwWeatherArchiveCategory(): int
    {
        if(!$this->ReadPropertyBoolean('DW_ARCHIVE_ENABLED') ||
            !$this->dwArchiveControlValid((int)$this->ReadPropertyInteger('DW_ARCHIVE_ID')))return 0;
        $cat=@IPS_GetObjectIDByIdent('DWD_WETTER_ARCHIV',$this->InstanceID);
        return $cat===false?0:(int)$cat;
    }

    private function dwWeatherArchiveWrite(string $fieldKey,$raw): bool
    {
        if(!is_numeric($raw))return false;
        $value=(float)$raw;
        if(!is_finite($value))return false;
        $fields=$this->dwArchiveFields();
        if(!isset($fields[$fieldKey])||!$this->dwArchiveIsSelected($fieldKey))return false;
        $schema=$fields[$fieldKey];
        if($value<$schema['min'] || $value>$schema['max'])return false;
        $cat=$this->dwWeatherArchiveCategory();if($cat<=0)return false;
        $id=@IPS_GetObjectIDByIdent('DWD_ARCHIV_'.$fieldKey,$cat);
        if($id===false)return false;
        if($fieldKey==='SONNEN_MIN')$value/=60.0; // MOSMIX SunD1 comes as seconds
        $value=round($value,$schema['digits']);
        // Trigger only on changes, reducing archive and CPU activity.
        $this->dwSetIfDifferent((int)$id,$value);
        return true;
    }

    /** Run after the existing once-per-hour forecast row has been resolved. */
    private function dwWeatherArchiveCaptureMOS(?array $nextHour, bool $isFresh): void
    {
        if(!$isFresh || !$nextHour || !$this->dwWeatherArchiveCategory())return;
        $hour=(int)floor(time()/3600);
        if($this->ReadAttributeInteger('WeatherArchiveSnapshotHour')===$hour)return;
        $written=false;
        foreach($this->dwArchiveFields() as $name=>$field){
            if($name==='TEMP_IST' || !$this->dwArchiveIsSelected($name))continue;
            $written=$this->dwWeatherArchiveWrite($name,$nextHour[$field['key']]??null)||$written;
        }
        if($written)$this->WriteAttributeInteger('WeatherArchiveSnapshotHour',$hour);
    }

    /** Update from the existing 60-second sensor mean; no new sensor polling. */
    private function dwWeatherArchiveCaptureActual(array $reading): void
    {
        if(!$this->dwArchiveIsSelected('TEMP_IST'))return;
        if((int)($reading['validCount']??0)<1 || !isset($reading['mean']) || !is_numeric($reading['mean']))return;
        $this->dwWeatherArchiveWrite('TEMP_IST',$reading['mean']);
    }
}
