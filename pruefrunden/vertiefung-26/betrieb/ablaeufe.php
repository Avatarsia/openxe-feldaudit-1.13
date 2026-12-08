<?php
function datev($app,$test) {
    $app->settings += ['buchhaltung_berater'=>'99','buchhaltung_mandant'=>'11','buchhaltung_wj_beginn'=>'0101','buchhaltung_sachkontenlaenge'=>4];
    $app->post=['von'=>'2025-01-01','bis'=>'2025-01-31','submit'=>'Download','rechnung'=>1,'verbindlichkeit'=>1,'format'=>'UTF-8'];
    $run=function()use($app){
        ob_start();
        try { stopped(fn()=>(new Exportbuchhaltung($app,true))->ExportBuchhaltungList(),'ExitXentral'); }
        finally { $csv=ob_get_clean(); }
        $rows=[];
        foreach(explode("\r\n",$csv) as $line){
            $r=str_getcsv($line,';','"','');
            if(in_array($r[10]??'',['R-21','V-22'],true)) $rows[$r[10]]=['betrag'=>$r[0],'konto'=>$r[6],'gegenkonto'=>$r[7]];
        }
        equal(count($rows),2);
        return $rows;
    };
    $main=$run();
    equal($main['R-21']['konto'],'2018-12345');
    equal($main['V-22']['gegenkonto'],'4980');
    if($test==='konto'){
        $app->DB->Update("UPDATE verbindlichkeit_position SET kontorahmen=0 WHERE id=24");
        $missing=$run()['V-22']['gegenkonto'];
        equal($missing,'');
        $app->DB->Update("UPDATE verbindlichkeit_position SET kontorahmen=1 WHERE id=24");
        $app->DB->Update("UPDATE kontorahmen SET sachkonto='4901' WHERE id=1");
        $control=$run()['V-22']['gegenkonto'];
        equal($control,'4901');
    }else{
        $app->DB->Update("UPDATE adresse SET kundennummer_buchhaltung='12345' WHERE id=1");
        $control=$run()['R-21']['konto'];
        equal($control,'12345');
    }
    return ['csv_buchungen'=>$main,'positivkontrolle'=>$control]+(isset($missing)?['ohne_positionskonto'=>$missing]:[]);
}
probe('F03175','steuer_standardkonto_aufwendungen',['0','1'],fn($a)=>datev($a,'konto'));
probe('F03180','steuer_anpassung_kundennummer',['','2018-'],fn($a)=>datev($a,'praefix'));

function weiter($a){
    $a->get=['module'=>'auftrag','action'=>'produktion','id'=>8];
    $order=new Auftrag($a);
    $dispatcher=(new ReflectionClass(Application::class))->newInstanceWithoutConstructor();
    $dispatcher->ActionHandlerList=$a->actions;
    $dispatcher->caller=$order;
    $before=$a->DB->Select('SELECT COUNT(*) FROM produktion WHERE auftragid=8');
    $dispatcher->ActionHandlerListen($a);
    $after=$a->DB->Select('SELECT COUNT(*) FROM produktion WHERE auftragid=8');
    equal([(int)$before,(int)$after],[0,0]);
    equal(isset($a->actions['produktion']),false);
    equal(isset($a->actions['lieferschein']),true);
    $a->get=['module'=>'auftrag','action'=>'list'];
    $a->post=['ausfuehren'=>'ausfuehren','sel_aktion'=>'stapelproduktionweiter','auswahl'=>[8]];
    $batch=null;
    try { $order->AuftragList(); } catch(Error $e){$batch=$e->getMessage();}
    equal($batch,'Call to undefined method Auftrag::AuftragProduktion()');
    equal((int)$a->DB->Select('SELECT COUNT(*) FROM produktion WHERE auftragid=8'),0);
    return ['action_registriert'=>false,'lieferschein_registriert'=>true,'vorher'=>(int)$before,'nachher'=>(int)$after,'stapelverarbeitung'=>$batch];
}
probe('F03260','disableproductionautostart',['0','1'],fn($a)=>weiter($a));
probe('F03263','disablecreateproductiononextern',['0','1'],function($a){
    $matrix=[];
    foreach([0,1] as $extern){
        $a->DB->Update("UPDATE artikel SET externeproduktion=$extern WHERE id=7");
        $route=weiter($a);
        $pid=41+$extern;
        $a->DB->Update("INSERT INTO produktion(id,status,belegnr,projekt,standardlager,unterlistenexplodieren) VALUES($pid,'angelegt','M-$pid',1,5,1)");
        $a->DB->Update("UPDATE artikel SET externeproduktion=$extern WHERE id=11");
        $a->post=['submit'=>'planen','artikel_planen'=>'ART-7','artikel_planen_menge'=>2];
        $a->DB->rendergrenze=true;
        try { stopped(fn()=>(new Produktion($a,true))->produktion_edit($pid),'Produktion gespeichert, vor Rendering'); }
        finally { $a->DB->rendergrenze=false; }
        $positionen=$a->DB->SelectArr("SELECT artikel,menge,stuecklistestufe FROM produktion_position WHERE produktion=$pid ORDER BY stuecklistestufe DESC");
        equal(array_map('intval',array_column($positionen,'artikel')),[7,11]);
        $kinder=(int)$a->DB->Select("SELECT COUNT(*) FROM produktion WHERE teilproduktionvon=$pid OR parent=$pid");
        equal($kinder,0);
        $matrix[]=['artikel_extern'=>$extern,'manuelle_planung'=>$positionen,'neue_unterproduktionen'=>$kinder]+$route;
    }
    return $matrix;
});
function fertigung($a,$action,$menge){
    $a->DB->rendergrenze=true;
    $a->post=['submit'=>$action,'menge_produzieren'=>$menge];
    try{stopped(fn()=>(new Produktion($a,true))->produktion_edit(4),'Produktion gespeichert, vor Rendering');}
    finally{$a->DB->rendergrenze=false;}
}
probe('F03261','closesubproductions',['0','1'],function($a){
    fertigung($a,'abschliessen',0);
    $rows=$a->DB->SelectArr('SELECT id,status,teilproduktionvon FROM produktion ORDER BY id');
    equal(array_column($rows,'status'),['abgeschlossen','freigegeben']);
    return $rows;
});
probe('F03262','produktionskorrektur_nichtverwenden',['0','1'],function($a){
    fertigung($a,'produzieren',3);
    equal((int)$a->DB->Select('SELECT mengeerfolgreich FROM produktion WHERE id=4'),3);
    $mengen=$a->DB->SelectArr('SELECT artikel,menge,geliefert_menge FROM produktion_position WHERE produktion=4 ORDER BY id');
    equal((int)$mengen[0]['menge'],2); equal((int)$mengen[0]['geliefert_menge'],3);
    equal((int)$mengen[1]['geliefert_menge'],6);
    return ['positionen'=>$mengen,'lageraufrufe'=>$a->calls];
});
probe('F03268','wareneingangscanverhalten',['','nurseriennummern','erstseriennummern','abwechselnd'],function($a){
    $a->get=['wareneingang'=>12];
    $sn=new Seriennummern($a,true);
    $a->post=['submit'=>'hinzufuegen','eingabescanwe'=>'SN-1001'];
    $sn->seriennummern_enter();
    $a->post=['submit'=>'hinzufuegen','eingabescanwe'=>'SN-1002','seriennummern'=>$a->tpl['SERIENNUMMERN']];
    $sn->seriennummern_enter();
    $scan=trim($a->tpl['SERIENNUMMERN']);
    equal($scan,"SN-1001\nSN-1002");
    $a->post=['submit'=>'wareneingangzuordnen','auswahl'=>[14],'seriennummern'=>$scan];
    $sn->seriennummern_enter();
    $rows=$a->DB->SelectArr("SELECT s.seriennummer,s.eingelagert,p.beleg_position FROM seriennummern s JOIN seriennummern_beleg_position p ON p.seriennummer=s.id WHERE p.beleg_typ='wareneingang' ORDER BY s.seriennummer");
    equal(array_column($rows,'seriennummer'),['SN-1001','SN-1002']);
    equal($a->tpl['EINGABE_HIDDEN'],'hidden');
    return ['gescannt'=>$scan,'gebucht'=>$rows,'eingabe_ausgeblendet'=>true];
});
probe('F03273','wareneingangdmsdrucker',['0','1'],function($a){
    $a->settings['wareneingang_gross']='1';
    $a->get=['id'=>12,'action'=>'paketetikett'];
    $we=new Wareneingang($a,true);
    $we->WareneingangPaketEtikett();
    equal($a->tpl['TAB1'],'wareneingangpaketannahme_tab4.tpl');
    equal(count($a->calls),0);
    $template=$a->tpl['TAB1'];
    $visible=preg_replace('/<!--.*?-->/s','',file_get_contents('content/'.$template));
    equal(stripos($visible,'Paket notieren')!==false,true);
    $a->get=['posid'=>14,'menge'=>3];
    stopped(fn()=>$we->WareneingangEtikettenNachdrucken(),'ExitXentral');
    $job=$a->calls[0];
    equal([$job['kennung'],(int)$job['anzahl'],$job['druckercode'],$job['id']],['WE-TEST',3,27,7]);
    return ['beleg_etikett_template'=>$template,'beleg_druckauftraege'=>0,'paketnummer_handschriftlich'=>true,'artikel_nachdruck'=>$job];
});
probe('F03283','wiedervorlage_mitarbeiter',['0','1'],function($a){
    $a->get=['module'=>'adresse','action'=>'brief','id'=>1];
    $_POST=['datumerinnerung'=>'07.01.2025','uhrzeiterinnerung'=>'08:00'];
    $result=[];
    foreach(['M-02','2018-12345'] as $nummer){
        $a->post=['bearbeiter'=>$nummer,'adresse_mitarbeiter'=>$nummer,'betreff'=>'Rueckruf','projekt'=>'DEMO','datum'=>'02.01.2025','uhrzeit'=>'08:00'];
        $id=controller(Adresse::class,$a)->AdresseBriefSaveWiedervorlage();
        $result[$nummer]=$a->DB->SelectRow("SELECT adresse,adresse_mitarbeiter,bearbeiter FROM wiedervorlage WHERE id=".(int)$id);
    }
    equal((int)$result['M-02']['adresse_mitarbeiter'],2);
    equal((int)$result['2018-12345']['adresse_mitarbeiter'],0);
    equal((int)$result['M-02']['bearbeiter'],2);
    equal((int)$result['2018-12345']['bearbeiter'],0);
    return $result;
});
probe('F03284','versandzentrum_bild',['0','1'],function($a){
    $a->shopgrenze=true;
    $a->get=['id'=>19,'lieferschein'=>9];
    $a->post=['submit'=>'hinzufuegen','artikel'=>'ART-7'];
    $run=function()use($a){
        $a->tpl=[];
        stopped(fn()=>(new Versandpakete($a,true))->versandpakete_add(),'Packmaske befuellt');
        equal($a->tpl['GESCANNTERARTIKELTEXT'],'ART-7 - Pruefartikel');
        return ['rest'=>(int)$a->tpl['GESCANNTERARTIKELRESTMENGE'],'img'=>($a->tpl['ARTIKELBILD']??'')];
    };
    $with=$run();
    equal(str_contains($with['img'],'action=send&id=51'),true);
    $a->DB->Update("UPDATE datei_stichwoerter SET subjekt='Technik' WHERE datei=51");
    $without=$run(); equal($without['img'],'');
    return ['mit_shopbild'=>$with,'ohne_shopbild'=>$without];
});
probe('F03287','proformainvoice_juststorgearticles',['0','1'],function($a){
    $rows=[];
    $a->DB->Update("UPDATE projekt SET create_proformainvoice=1 WHERE id=1");
    $a->DB->Update("UPDATE auftrag SET projekt=1,ust_befreit=2,land='CH' WHERE id=8");
    $a->DB->Update("INSERT INTO auftrag_position(auftrag,artikel,menge) VALUES(8,15,1)");
    $types=$a->DB->SelectArr('SELECT a.lagerartikel,ap.menge FROM auftrag_position ap INNER JOIN artikel a ON a.id=ap.artikel WHERE ap.auftrag=8 ORDER BY a.id');
    equal(array_map('intval',array_column($types,'lagerartikel')),[1,0]);
    equal($a->ModulVorhanden('proformarechnung'),false);
    foreach([0,1] as $just){
        $a->post=['elementid'=>8,'just_strorage'=>$just];
        $r=(new Auftrag($a,true))->HandleCreateProforma();
        $rows[]=['lagerartikel_im_dialog'=>$just,'userparameter'=>$a->param['proforma_just_storage'],'status'=>$r->getStatusCode(),'antwort'=>json_decode($r->getContent(),true)];
        equal($r->getStatusCode(),400);
    }
    return ['exportprojekt'=>1,'zielland'=>'CH','auftragspositionen'=>$types,'dialog'=>$rows];
});
probe('F03336','kommissionskonsignationslager',['','Prueflager'],function($a){
    $a->get=['id'=>12];
    $output=[];
    equal($a->ModulVorhanden('kommissionskonsignationslager'),false);
    foreach([[false,false],[true,false],[true,true]] as [$module,$bestand]){
        if($bestand) $a->DB->Insert("INSERT INTO kommissionskonsignationslager_positionen(lieferschein_position,menge,ausgelagert) VALUES(17,2,0)");
        $a->addon=$module;
        $a->widgetgrenze=true;
        $widget=(new ReflectionClass(WidgetRetoure::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(WidgetRetoure::class,'app'))->setValue($widget,$a);
        $widget->form=$a;
        $a->tpl=[];
        stopped(fn()=>$widget->ExtendsForm(),'Retourenfeld gesetzt');
        $render=$a->tpl['KOMMISSIONIERLAGER']??null;
        equal($render,$module ? ($a->settings['kommissionskonsignationslager'] ?: 'Kommissions-/Konsignationslager') : null);
        $a->widgetgrenze=false;
        foreach(['wareneingang_kunde','wareneingang_kunderetoure'] as $table){
            $query=(new Wareneingang($a,true))->TableSearch($a,$table,['sql','where']);
            $read=str_contains($query['sql'],'komm.menge');
            equal($read,$module && $bestand);
            $label=$a->settings['kommissionskonsignationslager'] ?: 'Kommissions-/Konsignationslager';
            equal(str_contains($query['sql'],'<i>('.$label.')</i>'),$module && $bestand);
            try{$rows=$a->DB->SelectArr($query['sql'].' WHERE '.$query['where']); $actual=array_column($rows,'beschreibung');}
            catch(PDOException $e){
                $expectedError=$module && $bestand && $table==='wareneingang_kunderetoure' ? 1064 : 1054;
                equal($e->errorInfo[1],$expectedError);
                if($expectedError===1054) equal(str_contains($e->errorInfo[2],'lieferscheinpos'),true);
                $actual=['sqlstate'=>$e->errorInfo[0],'mariadb'=>$e->errorInfo[1],'fehler'=>$e->errorInfo[2]];
            }
            $output[]=['modul_simuliert'=>$module,'lagerposition_vorhanden'=>$bestand,'retouren_widget_label'=>$render,'tabelle'=>$table,'label_im_sql'=>$read ? $label : null,'abfrage'=>$actual];
        }
    }
    return $output;
});
probe('F04885','placetel_shared_secret',['','lokale-markierung'],function($a){
    $a->settings+=['placetel_list_apikey'=>'TEST','placetel_list_accounts'=>'audit:SIP-777'];
    $a->post=['telefon'=>'+49 (0)30 1234'];
    $page=new Placetel($a,true);
    $page->PlacetelList();
    $o=$GLOBALS['transport'];
    parse_str($o[CURLOPT_POSTFIELDS],$fields);
    equal($fields,['target'=>'0049301234','sipuid'=>'SIP-777','api_key'=>'TEST']);
    equal($o[CURLOPT_URL],'https://api.placetel.de/api/initiateCall.json');
    $a->settings['placetel_list_accounts']='audit:SIP-888';
    $page->PlacetelList();
    parse_str($GLOBALS['transport'][CURLOPT_POSTFIELDS],$kontrolle);
    equal($kontrolle['sipuid'],'SIP-888');
    $page->PlacetelEinstellungen();
    $users=$GLOBALS['transport'];
    equal($users[CURLOPT_URL],'https://api.placetel.de/api/getVoIPUsers.json');
    parse_str($users[CURLOPT_POSTFIELDS],$usersForm);
    equal($usersForm,['api_key'=>'TEST']);
    return ['url'=>$o[CURLOPT_URL],'formular'=>$fields,'kontrolle_sipuid'=>$kontrolle['sipuid'],'kontoabfrage'=>$usersForm,'netzwerkaufrufe'=>0];
});
