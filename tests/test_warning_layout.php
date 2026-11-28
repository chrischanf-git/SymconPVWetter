<?php
declare(strict_types=1);
require __DIR__ . '/MockSymcon.php';
require __DIR__ . '/../DWDWeather/module.php';
$mod = new DWDWeather(9005);
$mod->SetTestProperty('DW_ORT', 'Musterort');
$mod->SetTestProperty('DW_WARNGEBIET_NAME', 'Musterlandkreis');
$reflection = new ReflectionMethod($mod, 'dwWarningHtml');
$validTime=time()-5*60;
$warn=[
    ['level'=>4,'headline'=>'Unwetter vor Starkregen & Wind','event'=>'Starkregen',
     'regionName'=>'Musterlandkreis','start'=>time()-600,'end'=>time()+7200,
     'description'=>'Es wird Starkregen <script>alert(1)</script> erwartet.',
     'instruction'=>'Bitte Keller schützen und Fenster schließen.'],
    ['level'=>2,'headline'=>'Frostgefahr','event'=>'Frost','regionName'=>'Musterlandkreis',
     'start'=>time()+3600,'end'=>time()+10800, 'description'=>'Frost möglich.', 'instruction'=>''],
];
$active=$reflection->invoke($mod,$warn,true,$validTime);
$clear=$reflection->invoke($mod,[],true,$validTime);
$stale=$reflection->invoke($mod,[],false,time()-7200);
$staleCached=$reflection->invoke($mod,$warn,false,time()-7200);
$check = static function (bool $condition, string $msg): void {
    if(!$condition) throw new RuntimeException('Fehlgeschlagen: '.$msg);
    echo 'OK: '.$msg."\n";
};
$check(str_contains($active,'2 Warnmeldungen'),'Anzahl aktiver Meldungen sichtbar');
$check(str_contains($active,'dwx-warn-level-4') && str_contains($active,'dwx-warn-level-2'),'Warnfarben pro Schweregrad vorhanden');
$check(str_contains($active,'Beginn')&&str_contains($active,'Ende')&&str_contains($active,'Frostgefahr'),'Vollständige Zeitangaben und Warnungen vorhanden');
$check(str_contains($active,'<details class="dwx-warnings-more" open>'),'Schwerste Warnung anfangs offen');
$check(str_contains($active,'Bitte Keller schützen'),'Verhaltensempfehlung vorhanden');
$check(!str_contains($active,'<script>alert(1)</script>')&&str_contains($active,'&lt;script&gt;'),'DWD-Text gegen HTML-Injektion escaped');
$check(str_contains($clear,'Aktuell warnungsfrei') && !str_contains($clear,'<article class="dwx-warnings-entry'),'Nur bei gueltigen leeren Daten Entwarnung');
$check(str_contains($stale,'Warnstatus derzeit ungeprüft')&&!str_contains($stale,'Aktuell warnungsfrei'),'Bei Abruffehler keine Entwarnung');
$check(str_contains($staleCached,'Zuletzt gespeicherte Warnmeldungen (ungeprüft)'),'Cache bei Fehler deutlich als unbestätigt gekennzeichnet');
$check(str_contains($active,'Musterort')&&str_contains($active,'Musterlandkreis'),'Ortsname aus der Konfiguration gelesen');
$check(str_contains($active,'Amtliche Warnkarte')&&str_contains($active,'Deutscher Wetterdienst'),'Quelle und amtlicher Link verfügbar');
