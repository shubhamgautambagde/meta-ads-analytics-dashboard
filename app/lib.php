<?php
declare(strict_types=1);
/* Meta Ads Analytics Dashboard — core library.
   Descriptive use only: "Meta", "Facebook" and "Instagram" are trademarks of
   their owner; this independent tool is not affiliated with or endorsed by Meta.
   Money is stored as integer minor units (paise/cents). Conversions are stored
   as integer milli-units (x1000) because attributed results can be fractional.
   No config.php => labelled SQLite demo with seeded SAMPLE data. */
function app_root(): string { return dirname(__DIR__); }
function e($v): string { return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function now_utc(): string { return gmdate('Y-m-d H:i:s'); }
function today(): string { return gmdate('Y-m-d'); }
function load_config(): ?array { $f=app_root().'/config.php'; if(is_file($f)){$c=require $f; if(is_array($c)) return $c;} return null; }
function is_demo(): bool { return load_config()===null; }
function valid_tz(string $tz): bool { return in_array($tz, timezone_identifiers_list(), true); }

/* ---------- exact money / number parsing ---------- */
/** Parse a money string to integer minor units, exact decimal math, half-up. */
function parse_money_minor(string $s): ?int {
    $s = trim(str_replace([',',"\u{00A0}"], '', $s));
    $s = preg_replace('/^(INR|USD|EUR|GBP|Rs\.?|₹|\$|€|£)\s*/iu', '', $s) ?? $s;
    $s = preg_replace('/\s*(INR|USD|EUR|GBP)$/iu', '', $s) ?? $s;
    if ($s==='' || $s==='-' || $s==='—') return null;
    if (!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $s, $m)) return null;
    $minor = (int)$m[2]*100;
    $frac = $m[3] ?? '';
    if ($frac!=='') {
        $minor += (int)str_pad(substr($frac,0,2),2,'0');
        if (strlen($frac)>2 && (int)$frac[2]>=5) $minor++; // half-up
    }
    return $m[1]==='-' ? -$minor : $minor;
}
function fmt_money(int $minor, string $cur='INR'): string {
    $neg = $minor<0; $a=abs($minor);
    return ($neg?'-':'').$cur.' '.number_format(intdiv($a,100)).'.'.str_pad((string)($a%100),2,'0',STR_PAD_LEFT);
}
function parse_int_loose(string $s): ?int {
    $s=trim(str_replace([',',"\u{00A0}",' '],'',$s));
    if($s===''||$s==='-'||$s==='—') return null;
    if(!preg_match('/^-?\d+(?:\.\d+)?$/',$s)) return null;
    return (int)round((float)$s);
}
/** Conversions to milli-units exactly. */
function parse_milli(string $s): ?int {
    $s=trim(str_replace([',',"\u{00A0}",' '],'',$s));
    if($s===''||$s==='-'||$s==='—') return null;
    if(!preg_match('/^(-?)(\d+)(?:\.(\d+))?$/',$s,$m)) return null;
    $v=(int)$m[2]*1000; $f=$m[3]??'';
    if($f!==''){ $v+=(int)str_pad(substr($f,0,3),3,'0'); if(strlen($f)>3&&(int)$f[3]>=5)$v++; }
    return $m[1]==='-'?-$v:$v;
}
function fmt_conv(int $milli): string {
    $whole=intdiv($milli,1000); $rem=abs($milli%1000);
    if($rem===0) return number_format($whole);
    return number_format($whole).'.'.rtrim(str_pad((string)$rem,3,'0',STR_PAD_LEFT),'0');
}

/* ---------- metrics (null = not computable, never fake 0) ---------- */
function m_ctr(int $clicks,int $impr): ?float { return $impr>0 ? $clicks/$impr*100 : null; }       // %
function m_cpc(int $spendMinor,int $clicks): ?float { return $clicks>0 ? $spendMinor/$clicks : null; } // minor
function m_cpm(int $spendMinor,int $impr): ?float { return $impr>0 ? $spendMinor/$impr*1000 : null; } // minor
function m_cpa(int $spendMinor,int $convMilli): ?float { return $convMilli>0 ? $spendMinor/($convMilli/1000) : null; }
function m_roas(int $valueMinor,int $spendMinor): ?float { return $spendMinor>0 ? $valueMinor/$spendMinor : null; }
function m_freq(int $impr,int $reach): ?float { return $reach>0 ? $impr/$reach : null; }
function fmt_pct(?float $v,int $d=2): string { return $v===null?'—':number_format($v,$d).'%'; }
function fmt_ratio(?float $v,int $d=2): string { return $v===null?'—':number_format($v,$d).'x'; }
function fmt_money_f(?float $minor,string $cur='INR'): string { return $minor===null?'—':fmt_money((int)round($minor),$cur); }
function delta_pct(float $cur,float $prev): ?float { return $prev==0.0 ? null : ($cur-$prev)/abs($prev)*100; }

/** Aggregate raw snapshot rows into totals + derived metrics. */
function aggregate(array $rows): array {
    $t=['impressions'=>0,'reach'=>0,'clicks'=>0,'spend_minor'=>0,'conversions_milli'=>0,'value_minor'=>0,'rows'=>count($rows)];
    foreach($rows as $r){ foreach(['impressions','reach','clicks','spend_minor','conversions_milli','value_minor'] as $k) $t[$k]+=(int)$r[$k]; }
    $t['ctr']=m_ctr($t['clicks'],$t['impressions']); $t['cpc']=m_cpc($t['spend_minor'],$t['clicks']);
    $t['cpm']=m_cpm($t['spend_minor'],$t['impressions']); $t['cpa']=m_cpa($t['spend_minor'],$t['conversions_milli']);
    $t['roas']=m_roas($t['value_minor'],$t['spend_minor']); $t['frequency']=m_freq($t['impressions'],$t['reach']);
    $t['conv_rate']= $t['clicks']>0 ? ($t['conversions_milli']/1000)/$t['clicks']*100 : null;
    return $t;
}
/**
 * Non-overlapping aggregation: a period may contain both total rows
 * (breakdown_type='none') and breakdown slices of the SAME spend. Summing
 * both double-counts. Prefer 'none'; else use the single breakdown type
 * with the most spend (its slices partition the total).
 */
function total_rows(array $rows): array {
    $none=array_values(array_filter($rows,fn($r)=>($r['breakdown_type']??'none')==='none'));
    if($none) return $none;
    $byType=[];
    foreach($rows as $r) $byType[$r['breakdown_type']][]=$r;
    $best=[];$bestSpend=-1;
    foreach($byType as $grp){ $s=array_sum(array_map(fn($r)=>(int)$r['spend_minor'],$grp)); if($s>$bestSpend){$bestSpend=$s;$best=$grp;} }
    return $best;
}
function breakdown_type_of(array $dims): string {
    $on=[]; foreach(['placement','age_band','gender','device'] as $k) if(trim((string)($dims[$k]??''))!=='') $on[]=$k;
    return $on?implode('+',$on):'none';
}
/** Group rows by a key field, aggregate each, sort by spend desc. */
function group_agg(array $rows,string $key): array {
    $g=[]; foreach($rows as $r){ $k=(string)($r[$key]??''); if($k==='')$k='(not set)'; $g[$k][]=$r; }
    $out=[]; foreach($g as $k=>$grp){ $a=aggregate($grp); $a['label']=$k; $out[]=$a; }
    usort($out,fn($a,$b)=>$b['spend_minor']<=>$a['spend_minor']); return $out;
}

/* ---------- fatigue / pacing / funnel / findings ---------- */
/** Fatigue: frequency high AND CTR fell >=20% second half vs first half. */
function fatigue_flag(array $first,array $second,float $freqThreshold=3.0): array {
    $a=aggregate($first); $b=aggregate($second);
    $freq=$b['frequency']; $ctrDrop=null;
    if($a['ctr']!==null && $b['ctr']!==null && $a['ctr']>0) $ctrDrop=($a['ctr']-$b['ctr'])/$a['ctr']*100;
    $flag = $freq!==null && $freq>=$freqThreshold && $ctrDrop!==null && $ctrDrop>=20.0;
    $watch = !$flag && $freq!==null && $freq>=$freqThreshold;
    return ['fatigued'=>$flag,'watch'=>$watch,'frequency'=>$freq,'ctr_first'=>$a['ctr'],'ctr_second'=>$b['ctr'],'ctr_drop_pct'=>$ctrDrop];
}
/** Split rows into first/second half by date midpoint of the period. */
function split_halves(array $rows,string $from,string $to): array {
    $mid=date('Y-m-d',(int)((strtotime($from)+strtotime($to))/2));
    $f=[];$s=[]; foreach($rows as $r){ if($r['metric_date']<=$mid)$f[]=$r; else $s[]=$r; }
    return [$f,$s,$mid];
}
function pacing(int $spendMinor,int $monthlyBudgetMinor,string $monthStart,string $asOf): array {
    $daysInMonth=(int)date('t',strtotime($monthStart));
    $elapsed=max(1,min($daysInMonth,(int)date('j',strtotime($asOf))));
    $frac=$elapsed/$daysInMonth;
    $expected=$monthlyBudgetMinor*$frac;
    $projected=$frac>0?$spendMinor/$frac:0;
    $ratio=$expected>0?$spendMinor/$expected:null;
    $status='no_budget';
    if($monthlyBudgetMinor>0){ $status = $ratio===null?'no_budget':($ratio>1.10?'over':($ratio<0.90?'under':'on_track')); }
    $remaining=$monthlyBudgetMinor-$spendMinor; $daysLeft=max(0,$daysInMonth-$elapsed);
    return ['days_in_month'=>$daysInMonth,'elapsed_days'=>$elapsed,'elapsed_frac'=>$frac,
      'expected_minor'=>(int)round($expected),'projected_minor'=>(int)round($projected),
      'pace_ratio'=>$ratio,'status'=>$status,'remaining_minor'=>$remaining,'days_left'=>$daysLeft,
      'daily_needed_minor'=>$daysLeft>0?(int)round(max(0,$remaining)/$daysLeft):0];
}
function funnel(array $tot): array {
    $impr=$tot['impressions'];$clicks=$tot['clicks'];$conv=$tot['conversions_milli']/1000;
    return [
      ['stage'=>'Impressions','value'=>$impr,'rate'=>null],
      ['stage'=>'Clicks','value'=>$clicks,'rate'=>$impr>0?$clicks/$impr*100:null],
      ['stage'=>'Conversions','value'=>$conv,'rate'=>$clicks>0?$conv/$clicks*100:null],
    ];
}
/** Rule-based findings. Each: severity(high|med|low|good), title, detail. */
function findings(array $tot,array $byAd,array $fatigueByAd,array $pace,string $cur): array {
    $out=[];
    if($tot['rows']===0){ $out[]=['severity'=>'med','title'=>'No data in this period','detail'=>'Import a Meta Ads Manager CSV export or add manual entries for the selected dates.']; return $out; }
    if($tot['spend_minor']>0 && $tot['conversions_milli']===0)
        $out[]=['severity'=>'high','title'=>'Spend with zero recorded conversions','detail'=>fmt_money($tot['spend_minor'],$cur).' spent and no conversions recorded — check pixel/CAPI events and the Results column in your export before judging the campaign.'];
    if($tot['roas']!==null && $tot['roas']<1 && $tot['spend_minor']>0)
        $out[]=['severity'=>'high','title'=>'ROAS below 1.0x','detail'=>'Recorded conversion value is less than spend ('.fmt_ratio($tot['roas']).'). Verify value tracking, then pause or fix the weakest ads.'];
    if($tot['roas']!==null && $tot['roas']>=3)
        $out[]=['severity'=>'good','title'=>'Strong ROAS '.fmt_ratio($tot['roas']),'detail'=>'Consider a careful budget increase (10–20% steps) on the best ad sets while watching frequency.'];
    if($tot['impressions']>=1000 && $tot['ctr']!==null && $tot['ctr']<0.5)
        $out[]=['severity'=>'med','title'=>'Low overall CTR '.fmt_pct($tot['ctr']),'detail'=>'Below 0.50% on meaningful volume — refresh creative hooks, first 3 seconds of video, and headline clarity.'];
    foreach($fatigueByAd as $ad=>$f){
        if($f['fatigued']) $out[]=['severity'=>'high','title'=>'Creative fatigue likely: '.$ad,'detail'=>'Frequency '.number_format((float)$f['frequency'],2).' with CTR down '.number_format((float)$f['ctr_drop_pct'],1).'% ('.fmt_pct($f['ctr_first']).' → '.fmt_pct($f['ctr_second']).'). Rotate in fresh creative or broaden the audience.'];
        elseif($f['watch']) $out[]=['severity'=>'med','title'=>'High frequency watch: '.$ad,'detail'=>'Frequency '.number_format((float)$f['frequency'],2).' — CTR has not collapsed yet, but prepare replacement creative.'];
    }
    if(($pace['status']??'')==='over')
        $out[]=['severity'=>'high','title'=>'Budget pacing over','detail'=>'Spend is '.number_format((float)$pace['pace_ratio']*100).'% of the expected pace; projected month-end '.fmt_money($pace['projected_minor'],$cur).'.'];
    if(($pace['status']??'')==='under')
        $out[]=['severity'=>'low','title'=>'Budget pacing under','detail'=>'Spend is behind pace; projected month-end '.fmt_money($pace['projected_minor'],$cur).'. Check delivery, approvals and audience size.'];
    if(count($byAd)>=2){
        $best=null; foreach($byAd as $a){ if($a['conversions_milli']>0 && ($best===null||$a['cpa']<$best['cpa'])) $best=$a; }
        if($best) $out[]=['severity'=>'good','title'=>'Most efficient ad: '.$best['label'],'detail'=>'CPA '.fmt_money_f($best['cpa'],$cur).' on '.fmt_money($best['spend_minor'],$cur).' spend. Study its creative angle before scaling.'];
        $worst=null; foreach($byAd as $a){ if($a['spend_minor']>0 && $a['conversions_milli']===0 && ($worst===null||$a['spend_minor']>$worst['spend_minor'])) $worst=$a; }
        if($worst && $worst['spend_minor']>=max(50000,(int)($tot['spend_minor']*0.1)))
            $out[]=['severity'=>'med','title'=>'No-conversion spend: '.$worst['label'],'detail'=>fmt_money($worst['spend_minor'],$cur).' spent with no conversions in this period.'];
    }
    if(!$out) $out[]=['severity'=>'good','title'=>'No red flags from the rules','detail'=>'Metrics are within the configured thresholds for this period. Keep monitoring frequency and CPA.'];
    return $out;
}

/* ---------- CSV import (Meta Ads Manager export tolerant) ---------- */
function norm_header(string $h): string {
    $h=strtolower(trim($h)); $h=str_replace("\xEF\xBB\xBF",'',$h);
    $h=preg_replace('/\([^)]*\)/','',$h)??$h; // drop "(INR)", "(%)" etc.
    $h=preg_replace('/[^a-z0-9]+/','_',$h)??$h; return trim($h,'_');
}
function header_map(array $headers): array {
    $aliases=[
      'date'=>['day','date','reporting_starts','start_date','starts'],
      'date_end'=>['reporting_ends','end_date','ends'],
      'campaign'=>['campaign_name','campaign'],
      'adset'=>['ad_set_name','adset_name','ad_set','adset'],
      'ad'=>['ad_name','ad'],
      'creative'=>['creative_name','creative','ad_creative_name'],
      'account'=>['account_name','ad_account_name','account'],
      'impressions'=>['impressions','impr'],
      'reach'=>['reach'],
      'clicks'=>['link_clicks','clicks_all','clicks','outbound_clicks'],
      'spend'=>['amount_spent','spend','cost','amount_spent_inr','amount_spent_usd'],
      'conversions'=>['results','conversions','purchases','leads','result'],
      'value'=>['purchase_conversion_value','conversion_value','purchases_conversion_value','revenue','result_value','total_conversion_value'],
      'placement'=>['placement','publisher_platform','platform_position'],
      'age'=>['age','age_band'],
      'gender'=>['gender'],
      'device'=>['impression_device','device','device_platform'],
    ];
    $map=[];
    foreach($headers as $i=>$h){ $n=norm_header((string)$h);
        foreach($aliases as $field=>$list){ if(!isset($map[$field]) && in_array($n,$list,true)){ $map[$field]=$i; break; } }
    }
    return $map;
}
function parse_date_loose(string $s): ?string {
    $s=trim($s); if($s==='') return null;
    foreach(['Y-m-d','Y/m/d','d/m/Y','d-m-Y','m/d/Y','d M Y','M d, Y','d.m.Y','Y-m-d H:i:s'] as $f){
        $d=DateTimeImmutable::createFromFormat('!'.$f,$s);
        if($d && $d->format($f)===$s) return $d->format('Y-m-d');
    }
    $t=strtotime($s); return $t?date('Y-m-d',$t):null;
}
/** Parse CSV text into normalized rows + errors. Pure function (unit-tested). */
function parse_ads_csv(string $text): array {
    $text=str_replace(["\r\n","\r"],"\n",$text);
    $lines=array_values(array_filter(explode("\n",$text),fn($l)=>trim($l)!==''));
    if(count($lines)<2) return ['rows'=>[],'errors'=>['CSV needs a header row and at least one data row.'],'map'=>[]];
    $headers=str_getcsv(array_shift($lines));
    $map=header_map($headers);
    $errors=[];
    foreach(['spend','impressions'] as $req) if(!isset($map[$req])) $errors[]="Missing required column: $req (Amount spent / Impressions).";
    if(!isset($map['date'])) $errors[]='Missing date column (Day / Date / Reporting starts).';
    if($errors) return ['rows'=>[],'errors'=>$errors,'map'=>$map];
    $get=function(array $cells,string $f) use($map): string { return isset($map[$f])?trim((string)($cells[$map[$f]]??'')):''; };
    $rows=[];
    foreach($lines as $ln=>$line){
        $cells=str_getcsv($line);
        $date=parse_date_loose($get($cells,'date'));
        if($date===null){ $errors[]='Row '.($ln+2).': unparseable date "'.substr($get($cells,'date'),0,30).'" — skipped.'; continue; }
        $spend=parse_money_minor($get($cells,'spend'));
        if($spend===null){ $errors[]='Row '.($ln+2).': unparseable spend — skipped.'; continue; }
        $rows[]=[
          'metric_date'=>$date,
          'campaign'=>$get($cells,'campaign')!==''?$get($cells,'campaign'):'(no campaign)',
          'adset'=>$get($cells,'adset')!==''?$get($cells,'adset'):'(no ad set)',
          'ad'=>$get($cells,'ad')!==''?$get($cells,'ad'):'(no ad)',
          'creative'=>$get($cells,'creative'),
          'placement'=>$get($cells,'placement'),'age_band'=>$get($cells,'age'),
          'gender'=>$get($cells,'gender'),'device'=>$get($cells,'device'),
          'impressions'=>parse_int_loose($get($cells,'impressions'))??0,
          'reach'=>parse_int_loose($get($cells,'reach'))??0,
          'clicks'=>parse_int_loose($get($cells,'clicks'))??0,
          'spend_minor'=>$spend,
          'conversions_milli'=>parse_milli($get($cells,'conversions'))??0,
          'value_minor'=>parse_money_minor($get($cells,'value'))??0,
        ];
    }
    return ['rows'=>$rows,'errors'=>$errors,'map'=>$map];
}
function sample_csv(): string {
    return "Day,Campaign name,Ad set name,Ad name,Impressions,Reach,Link clicks,Amount spent (INR),Results,Purchase conversion value\n"
      ."2026-12-01,Sample Diwali Sale,Sample Broad 25-44,Sample Video A,12000,9000,180,2450.50,14,18900.00\n"
      ."2026-12-02,Sample Diwali Sale,Sample Broad 25-44,Sample Video A,13500,9800,205,2680.00,17,22400.00\n";
}

/* ---------- DB ---------- */
function db(): PDO {
    static $pdo=null; if($pdo instanceof PDO) return $pdo;
    $cfg=load_config();
    if($cfg && ($cfg['driver']??'')==='mysql'){
        $dsn=sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$cfg['host'],(int)($cfg['port']??3306),$cfg['database']);
        $pdo=new PDO($dsn,$cfg['username'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
        $pdo->exec("SET time_zone='+00:00'"); return $pdo;
    }
    $path=getenv('APP_DB_PATH')?:(app_root().'/storage/demo.sqlite');
    $fresh=!is_file($path);
    $pdo=new PDO('sqlite:'.$path,null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA foreign_keys=ON'); $pdo->exec('PRAGMA journal_mode=WAL');
    if($fresh){ create_schema_sqlite($pdo); seed_demo($pdo); }
    return $pdo;
}
function create_schema_sqlite(PDO $pdo): void {
    foreach([
    "CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS users(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,email TEXT NOT NULL UNIQUE,password_hash TEXT NOT NULL,role TEXT NOT NULL DEFAULT 'manager',is_active INTEGER NOT NULL DEFAULT 1,created_at TEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS ad_accounts(id INTEGER PRIMARY KEY AUTOINCREMENT,owner_id INTEGER NOT NULL,name TEXT NOT NULL,external_id TEXT DEFAULT '',currency TEXT NOT NULL DEFAULT 'INR',timezone TEXT NOT NULL DEFAULT 'Asia/Kolkata',monthly_budget_minor INTEGER NOT NULL DEFAULT 0,status TEXT NOT NULL DEFAULT 'active',notes TEXT DEFAULT '',is_sample INTEGER NOT NULL DEFAULT 0,created_at TEXT NOT NULL,updated_at TEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS campaigns(id INTEGER PRIMARY KEY AUTOINCREMENT,account_id INTEGER NOT NULL,name TEXT NOT NULL,objective TEXT DEFAULT '',status TEXT NOT NULL DEFAULT 'active',created_at TEXT NOT NULL,UNIQUE(account_id,name))",
    "CREATE TABLE IF NOT EXISTS ad_sets(id INTEGER PRIMARY KEY AUTOINCREMENT,campaign_id INTEGER NOT NULL,name TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'active',created_at TEXT NOT NULL,UNIQUE(campaign_id,name))",
    "CREATE TABLE IF NOT EXISTS ads(id INTEGER PRIMARY KEY AUTOINCREMENT,ad_set_id INTEGER NOT NULL,name TEXT NOT NULL,creative_name TEXT DEFAULT '',format TEXT DEFAULT '',status TEXT NOT NULL DEFAULT 'active',created_at TEXT NOT NULL,UNIQUE(ad_set_id,name))",
    "CREATE TABLE IF NOT EXISTS metric_snapshots(id INTEGER PRIMARY KEY AUTOINCREMENT,account_id INTEGER NOT NULL,campaign_id INTEGER,ad_set_id INTEGER,ad_id INTEGER,metric_date TEXT NOT NULL,breakdown_type TEXT NOT NULL DEFAULT 'none',placement TEXT DEFAULT '',age_band TEXT DEFAULT '',gender TEXT DEFAULT '',device TEXT DEFAULT '',impressions INTEGER NOT NULL DEFAULT 0,reach INTEGER NOT NULL DEFAULT 0,clicks INTEGER NOT NULL DEFAULT 0,spend_minor INTEGER NOT NULL DEFAULT 0,conversions_milli INTEGER NOT NULL DEFAULT 0,value_minor INTEGER NOT NULL DEFAULT 0,source TEXT NOT NULL DEFAULT 'manual',batch_id TEXT DEFAULT '',is_sample INTEGER NOT NULL DEFAULT 0,created_by INTEGER,created_at TEXT NOT NULL,UNIQUE(account_id,campaign_id,ad_set_id,ad_id,metric_date,breakdown_type,placement,age_band,gender,device))",
    "CREATE INDEX IF NOT EXISTS idx_snap_acct_date ON metric_snapshots(account_id,metric_date)",
    "CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY AUTOINCREMENT,account_id INTEGER NOT NULL,created_by INTEGER,name TEXT NOT NULL,period_from TEXT NOT NULL,period_to TEXT NOT NULL,summary TEXT NOT NULL,created_at TEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS audit_logs(id INTEGER PRIMARY KEY AUTOINCREMENT,actor TEXT DEFAULT '',action TEXT NOT NULL,detail TEXT DEFAULT '',created_at TEXT NOT NULL)",
    "CREATE TABLE IF NOT EXISTS rate_limits(id INTEGER PRIMARY KEY AUTOINCREMENT,bucket TEXT NOT NULL,ip_hash TEXT NOT NULL,created_at TEXT NOT NULL)",
    "CREATE INDEX IF NOT EXISTS idx_rate ON rate_limits(bucket,ip_hash,created_at)",
    ] as $s) $pdo->exec($s);
}
function setting(PDO $pdo,string $k,string $d=''): string { $st=$pdo->prepare('SELECT v FROM settings WHERE k=?');$st->execute([$k]);$v=$st->fetchColumn();return $v===false?$d:(string)$v; }
function set_setting(PDO $pdo,string $k,string $v): void {
    if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='mysql') $pdo->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)')->execute([$k,$v]);
    else $pdo->prepare('INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v')->execute([$k,$v]);
}
function audit(PDO $pdo,string $actor,string $action,string $detail=''): void {
    $pdo->prepare('INSERT INTO audit_logs(actor,action,detail,created_at) VALUES(?,?,?,?)')->execute([$actor,$action,substr($detail,0,500),now_utc()]);
}
function rate_limited(PDO $pdo,string $bucket,string $ip,int $max,int $windowSec): bool {
    $hash=hash('sha256',$ip); $since=gmdate('Y-m-d H:i:s',time()-$windowSec);
    $st=$pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket=? AND ip_hash=? AND created_at>?');$st->execute([$bucket,$hash,$since]);
    if((int)$st->fetchColumn()>=$max) return true;
    $pdo->prepare('INSERT INTO rate_limits(bucket,ip_hash,created_at) VALUES(?,?,?)')->execute([$bucket,$hash,now_utc()]);
    return false;
}

/* ---------- hierarchy upsert + snapshot insert ---------- */
function upsert_campaign(PDO $pdo,int $accountId,string $name): int {
    $st=$pdo->prepare('SELECT id FROM campaigns WHERE account_id=? AND name=?');$st->execute([$accountId,$name]);
    $id=$st->fetchColumn(); if($id) return (int)$id;
    $pdo->prepare('INSERT INTO campaigns(account_id,name,created_at) VALUES(?,?,?)')->execute([$accountId,$name,now_utc()]);
    return (int)$pdo->lastInsertId();
}
function upsert_adset(PDO $pdo,int $campaignId,string $name): int {
    $st=$pdo->prepare('SELECT id FROM ad_sets WHERE campaign_id=? AND name=?');$st->execute([$campaignId,$name]);
    $id=$st->fetchColumn(); if($id) return (int)$id;
    $pdo->prepare('INSERT INTO ad_sets(campaign_id,name,created_at) VALUES(?,?,?)')->execute([$campaignId,$name,now_utc()]);
    return (int)$pdo->lastInsertId();
}
function upsert_ad(PDO $pdo,int $adsetId,string $name,string $creative=''): int {
    $st=$pdo->prepare('SELECT id FROM ads WHERE ad_set_id=? AND name=?');$st->execute([$adsetId,$name]);
    $id=$st->fetchColumn();
    if($id){ if($creative!=='') $pdo->prepare('UPDATE ads SET creative_name=? WHERE id=? AND creative_name=\'\'')->execute([$creative,(int)$id]); return (int)$id; }
    $pdo->prepare('INSERT INTO ads(ad_set_id,name,creative_name,created_at) VALUES(?,?,?,?)')->execute([$adsetId,$name,$creative,now_utc()]);
    return (int)$pdo->lastInsertId();
}
/** Insert or replace one snapshot (re-import of same slice replaces, never double-counts). Returns 'inserted'|'updated'. */
function upsert_snapshot(PDO $pdo,int $accountId,array $r,string $source,?int $userId,string $batch='',int $isSample=0): string {
    $cid=upsert_campaign($pdo,$accountId,$r['campaign']);
    $sid=upsert_adset($pdo,$cid,$r['adset']);
    $aid=upsert_ad($pdo,$sid,$r['ad'],$r['creative']??'');
    $bt=breakdown_type_of($r);
    $st=$pdo->prepare('SELECT id FROM metric_snapshots WHERE account_id=? AND campaign_id=? AND ad_set_id=? AND ad_id=? AND metric_date=? AND breakdown_type=? AND placement=? AND age_band=? AND gender=? AND device=?');
    $st->execute([$accountId,$cid,$sid,$aid,$r['metric_date'],$bt,$r['placement']??'',$r['age_band']??'',$r['gender']??'',$r['device']??'']);
    $existing=$st->fetchColumn();
    $vals=[$r['impressions'],$r['reach'],$r['clicks'],$r['spend_minor'],$r['conversions_milli'],$r['value_minor']];
    if($existing){
        $pdo->prepare('UPDATE metric_snapshots SET impressions=?,reach=?,clicks=?,spend_minor=?,conversions_milli=?,value_minor=?,source=?,batch_id=? WHERE id=?')
            ->execute([...$vals,$source,$batch,(int)$existing]);
        return 'updated';
    }
    $pdo->prepare('INSERT INTO metric_snapshots(account_id,campaign_id,ad_set_id,ad_id,metric_date,breakdown_type,placement,age_band,gender,device,impressions,reach,clicks,spend_minor,conversions_milli,value_minor,source,batch_id,is_sample,created_by,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)')
        ->execute([$accountId,$cid,$sid,$aid,$r['metric_date'],$bt,$r['placement']??'',$r['age_band']??'',$r['gender']??'',$r['device']??'',...$vals,$source,$batch,$isSample,$userId,now_utc()]);
    return 'inserted';
}
function fetch_snapshots(PDO $pdo,int $accountId,string $from,string $to): array {
    $st=$pdo->prepare('SELECT s.*,c.name AS campaign_name,aset.name AS adset_name,a.name AS ad_name,a.creative_name AS creative_name
        FROM metric_snapshots s LEFT JOIN campaigns c ON c.id=s.campaign_id LEFT JOIN ad_sets aset ON aset.id=s.ad_set_id LEFT JOIN ads a ON a.id=s.ad_id
        WHERE s.account_id=? AND s.metric_date BETWEEN ? AND ? ORDER BY s.metric_date');
    $st->execute([$accountId,$from,$to]); return $st->fetchAll();
}
function can_access_account(array $user,array $account): bool {
    return $user['role']==='admin' || (int)$account['owner_id']===(int)$user['id'];
}
function get_account(PDO $pdo,int $id): ?array { $st=$pdo->prepare('SELECT * FROM ad_accounts WHERE id=?');$st->execute([$id]);$r=$st->fetch();return $r?:null; }

/* ---------- SVG charts ---------- */
function svg_bar_chart(array $labels,array $values,string $title,string $color='#4f46e5'): string {
    if(!$values) return '<p class="muted">No data to chart.</p>';
    $w=720;$h=220;$pad=36;$max=max($values); if($max<=0)$max=1;
    $bw=($w-$pad*2)/count($values);
    $s='<svg viewBox="0 0 '.$w.' '.$h.'" role="img" aria-label="'.e($title).'" class="chart">';
    $s.='<line x1="'.$pad.'" y1="'.($h-$pad).'" x2="'.($w-$pad).'" y2="'.($h-$pad).'" stroke="#cbd5e1"/>';
    foreach($values as $i=>$v){
        $bh=($h-$pad*2)*($v/$max); $x=$pad+$i*$bw+2; $y=$h-$pad-$bh;
        $s.='<rect x="'.round($x,1).'" y="'.round($y,1).'" width="'.round(max(2,$bw-4),1).'" height="'.round($bh,1).'" rx="3" fill="'.$color.'"><title>'.e($labels[$i].': '.number_format((float)$v,2)).'</title></rect>';
        if(count($values)<=31 && $i%max(1,(int)ceil(count($values)/10))===0)
            $s.='<text x="'.round($x+$bw/2,1).'" y="'.($h-$pad+16).'" font-size="10" text-anchor="middle" fill="#64748b">'.e(substr((string)$labels[$i],5)).'</text>';
    }
    return $s.'</svg>';
}
function svg_hbars(array $items,string $cur): string { // items: label + spend_minor
    if(!$items) return '<p class="muted">No breakdown data. Import a CSV that includes this breakdown column.</p>';
    $max=max(array_map(fn($i)=>$i['spend_minor'],$items)); if($max<=0)$max=1;
    $s='<div class="hbars">';
    foreach($items as $i){ $pct=round($i['spend_minor']/$max*100,1);
        $s.='<div class="hbar"><span>'.e($i['label']).'</span><div class="track"><div class="fill" style="width:'.$pct.'%"></div></div><b>'.e(fmt_money($i['spend_minor'],$cur)).'</b></div>'; }
    return $s.'</div>';
}

/* ---------- demo seed (SAMPLE data, clearly labelled) ---------- */
function seed_demo(PDO $pdo): void {
    foreach(['app_name'=>'AdLens Analytics','currency'=>'INR','timezone'=>'Asia/Kolkata','sample_data'=>'1','freq_threshold'=>'3'] as $k=>$v) set_setting($pdo,$k,$v);
    $now=now_utc();
    $mk=function($name,$email,$pass,$role) use($pdo,$now){
        $pdo->prepare('INSERT INTO users(name,email,password_hash,role,created_at) VALUES(?,?,?,?,?)')
            ->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),$role,$now]); return (int)$pdo->lastInsertId(); };
    $admin=$mk('Demo Admin','admin@demo.local','Admin@123','admin');
    $mgr=$mk('Demo Manager','manager@demo.local','Manager@123','manager');
    $viewer=$mk('Demo Viewer','viewer@demo.local','Viewer@123','viewer');
    $pdo->prepare('INSERT INTO ad_accounts(owner_id,name,external_id,currency,timezone,monthly_budget_minor,status,notes,is_sample,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,1,?,?)')
        ->execute([$mgr,'Sample Store — Main Account','act_0000000000 (sample)','INR','Asia/Kolkata',15000000,'active','Fictional SAMPLE account. Replace with your real ad account record.', $now,$now]);
    $acct=(int)$pdo->lastInsertId();
    $pdo->prepare('INSERT INTO ad_accounts(owner_id,name,external_id,currency,timezone,monthly_budget_minor,status,notes,is_sample,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,1,?,?)')
        ->execute([$viewer,'Sample Clinic — Leads (Sample)','act_1111111111 (sample)','INR','Asia/Kolkata',6000000,'active','Fictional SAMPLE lead-gen account.', $now,$now]);
    $acct2=(int)$pdo->lastInsertId();
    // Deterministic 28 days ending today so pacing/comparison/fatigue all show.
    // Ad "Sample Video A" fatigues: CTR decays, frequency climbs.
    $ads=[
      // campaign, adset, ad, creative, baseImpr, baseCtr%, cpcMinor, convRate%, aovMinor, ctrDecay/day, freqStart
      ['Sample Sales — Core','Sample Broad 25-44','Sample Video A','UGC Video A (sample)',14000,1.60,1400,7.0,129900,0.035,1.6],
      ['Sample Sales — Core','Sample Broad 25-44','Sample Carousel B','Carousel B (sample)',9000,1.10,1100,5.0,99900,0.0,1.4],
      ['Sample Retargeting','Sample Site Visitors 180d','Sample Offer Static','Offer Static (sample)',3500,2.40,900,12.0,149900,0.0,2.2],
      ['Sample Prospecting','Sample Lookalike 1%','Sample Reel C','Reel C (sample)',11000,0.85,1600,3.5,89900,0.0,1.2],
    ];
    for($d=27;$d>=0;$d--){
        $date=date('Y-m-d',strtotime("-$d days"));
        $age=27-$d; $weekend=in_array(date('N',strtotime($date)),['6','7'],true)?1.15:1.0;
        foreach($ads as $i=>[$camp,$adset,$ad,$creative,$baseImpr,$ctr,$cpc,$cvr,$aov,$decay,$freq0]){
            $wave=1+0.12*sin($age/3+$i);
            $impr=(int)round($baseImpr*$wave*$weekend);
            $effCtr=max(0.15,$ctr*(1-$decay*$age));
            $clicks=max(0,(int)round($impr*$effCtr/100));
            $spend=$clicks*$cpc;
            $convMilli=(int)round($clicks*$cvr/100*1000);
            $value=(int)round($convMilli/1000*$aov);
            $freq=$freq0+($decay>0? $age*0.14 : $age*0.02);
            $reach=max(1,(int)round($impr/$freq));
            $row=['metric_date'=>$date,'campaign'=>$camp,'adset'=>$adset,'ad'=>$ad,'creative'=>$creative,
              'placement'=>'','age_band'=>'','gender'=>'','device'=>'','impressions'=>$impr,'reach'=>$reach,
              'clicks'=>$clicks,'spend_minor'=>$spend,'conversions_milli'=>$convMilli,'value_minor'=>$value];
            upsert_snapshot($pdo,$acct,$row,'sample',$mgr,'seed',1);
            // Placement breakdown slices of the same day (partition, sums to total)
            foreach([['Facebook Feed',0.55],['Instagram Feed',0.30],['Instagram Reels',0.15]] as [$pl,$share]){
                $r2=$row; $r2['placement']=$pl;
                $r2['impressions']=(int)round($impr*$share); $r2['reach']=(int)round($reach*$share);
                $r2['clicks']=(int)round($clicks*$share); $r2['spend_minor']=(int)round($spend*$share);
                $r2['conversions_milli']=(int)round($convMilli*$share); $r2['value_minor']=(int)round($value*$share);
                upsert_snapshot($pdo,$acct,$r2,'sample',$mgr,'seed',1);
            }
            if($d%7===0){ // weekly age/gender/device slices (sample)
                foreach([['age_band','25-34',0.45],['age_band','35-44',0.35],['age_band','18-24',0.20],
                         ['gender','female',0.52],['gender','male',0.48],
                         ['device','mobile',0.88],['device','desktop',0.12]] as [$k,$v,$share]){
                    $r2=$row; $r2[$k]=$v;
                    $r2['impressions']=(int)round($impr*$share);$r2['reach']=(int)round($reach*$share);
                    $r2['clicks']=(int)round($clicks*$share);$r2['spend_minor']=(int)round($spend*$share);
                    $r2['conversions_milli']=(int)round($convMilli*$share);$r2['value_minor']=(int)round($value*$share);
                    upsert_snapshot($pdo,$acct,$r2,'sample',$mgr,'seed',1);
                }
            }
        }
        // Second account: simple lead campaign
        $impr=(int)round(6000*(1+0.1*sin($age/4))); $clicks=(int)round($impr*0.012);
        upsert_snapshot($pdo,$acct2,['metric_date'=>$date,'campaign'=>'Sample Lead Gen','adset'=>'Sample City Radius','ad'=>'Sample Lead Ad','creative'=>'Lead Form (sample)',
          'placement'=>'','age_band'=>'','gender'=>'','device'=>'','impressions'=>$impr,'reach'=>(int)round($impr/1.8),'clicks'=>$clicks,
          'spend_minor'=>$clicks*2200,'conversions_milli'=>(int)round($clicks*0.18*1000),'value_minor'=>0],'sample',$admin,'seed',1);
    }
    audit($pdo,'system','seed','Demo SAMPLE data seeded');
}
