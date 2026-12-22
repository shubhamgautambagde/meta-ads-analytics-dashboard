<?php
declare(strict_types=1);
/* Unit tests: php tests/run_tests.php  (uses a temp SQLite DB, never touches demo data) */
putenv('APP_DB_PATH='.sys_get_temp_dir().'/ads_test_'.getmypid().'.sqlite');
require dirname(__DIR__).'/app/lib.php';
$pass=0;$fail=0;
function ok($cond,string $name){ global $pass,$fail; if($cond){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name\n";} }
function eq($a,$b,string $name){ ok($a===$b,$name.' ('.var_export($a,true).' vs '.var_export($b,true).')'); }
function near($a,$b,string $name){ ok($a!==null&&abs($a-$b)<0.0001,$name.' ('.var_export($a,true).' vs '.$b.')'); }

// money parsing exactness
eq(parse_money_minor('2450.50'),245050,'money plain');
eq(parse_money_minor('₹1,23,456.78'),12345678,'money INR symbol+commas');
eq(parse_money_minor('INR 999'),99900,'money code prefix');
eq(parse_money_minor('10.005'),1001,'money half-up');
eq(parse_money_minor('10.004'),1000,'money round down');
eq(parse_money_minor('-5.25'),-525,'money negative');
eq(parse_money_minor('abc'),null,'money invalid');
eq(parse_money_minor(''),null,'money empty');
eq(fmt_money(12345678,'INR'),'INR 123,456.78','fmt money');
eq(parse_milli('14.5'),14500,'conv milli');
eq(fmt_conv(14500),'14.5','fmt conv');
eq(parse_int_loose('12,000'),12000,'int commas');

// metrics
near(m_ctr(180,12000),1.5,'CTR');
eq(m_ctr(5,0),null,'CTR zero impressions null');
near(m_cpc(245050,180),1361.3889,'CPC minor');
near(m_cpm(245050,12000),20420.8333,'CPM minor');
near(m_cpa(245050,14000),17503.5714,'CPA minor');
near(m_roas(1890000,245050),7.7127,'ROAS');
near(m_freq(12000,9000),1.3333,'frequency');
eq(m_roas(100,0),null,'ROAS zero spend null');
near(delta_pct(120,100),20.0,'delta up');
eq(delta_pct(120,0),null,'delta prev zero null');

// aggregate + non-overlapping totals
$row=fn($bt,$spend,$extra=[])=>(array_merge(['breakdown_type'=>$bt,'impressions'=>1000,'reach'=>800,'clicks'=>20,'spend_minor'=>$spend,'conversions_milli'=>2000,'value_minor'=>50000],$extra));
$rows=[$row('none',100000),$row('placement',60000,['placement'=>'FB']),$row('placement',40000,['placement'=>'IG'])];
eq(aggregate(total_rows($rows))['spend_minor'],100000,'totals prefer none, no double count');
eq(aggregate(total_rows([$row('placement',60000),$row('placement',40000)]))['spend_minor'],100000,'totals from placement slices');
eq(breakdown_type_of(['placement'=>'FB']),'placement','breakdown type');
eq(breakdown_type_of([]),'none','breakdown none');
$g=group_agg([$row('none',500,['campaign_name'=>'A']),$row('none',900,['campaign_name'=>'B'])],'campaign_name');
eq($g[0]['label'],'B','group sorted by spend desc');

// CSV parsing tolerance
$csv="Day,Campaign name,Ad set name,Ad name,Impressions,Reach,Link clicks,\"Amount spent (INR)\",Results,Purchase conversion value,Placement\n"
 ."01/12/2026,Sample Sale,Broad,Video A,\"12,000\",\"9,000\",180,\"2,450.50\",14,\"18,900.00\",Facebook Feed\n"
 ."2026-12-02,Sample Sale,Broad,Video A,13500,9800,205,2680,17.5,22400,Instagram Feed\n"
 ."bad-date,Sample Sale,Broad,Video A,1,1,1,10,0,0,\n";
$p=parse_ads_csv($csv);
eq(count($p['rows']),2,'csv rows parsed');
eq($p['rows'][0]['metric_date'],'2026-12-01','csv d/m/Y date');
eq($p['rows'][0]['spend_minor'],245050,'csv spend minor');
eq($p['rows'][1]['conversions_milli'],17500,'csv fractional conversions');
eq($p['rows'][0]['placement'],'Facebook Feed','csv placement');
ok(count($p['errors'])>=1,'csv bad row reported');
eq(parse_ads_csv("Foo,Bar\n1,2\n")['rows'],[],'csv missing columns rejected');
eq(norm_header('Amount spent (INR)'),'amount_spent','header norm');
eq(parse_date_loose('Dec 1, 2026'),'2026-12-01','date M d Y');
eq(parse_date_loose('nonsense'),null,'date invalid');

// fatigue
$mk=fn($impr,$reach,$clicks)=>[['impressions'=>$impr,'reach'=>$reach,'clicks'=>$clicks,'spend_minor'=>1000,'conversions_milli'=>0,'value_minor'=>0]];
$f=fatigue_flag($mk(10000,8000,200),$mk(10000,2500,100)); // CTR 2%->1%, freq 4
ok($f['fatigued'],'fatigue flagged');
$f2=fatigue_flag($mk(10000,8000,200),$mk(10000,8000,190));
ok(!$f2['fatigued']&&!$f2['watch'],'no fatigue when healthy');
$f3=fatigue_flag($mk(10000,8000,200),$mk(10000,2500,195));
ok($f3['watch'],'high freq watch only');

// pacing (Dec has 31 days; on 16th elapsed 16/31)
$pace=pacing(9000000,15000000,'2026-12-01','2026-12-16');
eq($pace['status'],'over','pacing over');
ok($pace['projected_minor']>15000000,'pacing projection');
eq(pacing(100,0,'2026-12-01','2026-12-16')['status'],'no_budget','pacing no budget');
eq(pacing(7741935,15000000,'2026-12-01','2026-12-16')['status'],'on_track','pacing on track');

// funnel + findings
$tot=aggregate([$row('none',100000)]);
$fn=funnel($tot); eq($fn[0]['stage'],'Impressions','funnel stage'); near($fn[1]['rate'],2.0,'funnel click rate');
$zero=aggregate([$row('none',100000,['conversions_milli'=>0,'value_minor'=>0])]);
$finds=findings($zero,[],[],pacing(0,0,'2026-12-01','2026-12-16'),'INR');
ok(str_contains($finds[0]['title'],'zero recorded conversions'),'finding zero conversions');
ok(str_contains(findings(aggregate([]),[],[],[],'INR')[0]['title'],'No data'),'finding no data');

// DB: seed, ownership, upsert replace
$pdo=db();
ok((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()>=3,'seed users');
$acct=$pdo->query('SELECT * FROM ad_accounts ORDER BY id LIMIT 1')->fetch();
ok((int)$acct['is_sample']===1,'seed account labelled sample');
$mgr=$pdo->query("SELECT * FROM users WHERE email='manager@demo.local'")->fetch();
ok(password_verify('Manager@123',$mgr['password_hash']),'demo login hash verifies');
ok(can_access_account($mgr,$acct),'owner can access');
$viewer=$pdo->query("SELECT * FROM users WHERE email='viewer@demo.local'")->fetch();
ok(!can_access_account($viewer,$acct),'non-owner cannot access (IDOR guard)');
$before=(int)$pdo->query('SELECT COUNT(*) FROM metric_snapshots')->fetchColumn();
$r=['metric_date'=>'2026-01-05','campaign'=>'T','adset'=>'S','ad'=>'A','creative'=>'C','placement'=>'','age_band'=>'','gender'=>'','device'=>'',
    'impressions'=>100,'reach'=>80,'clicks'=>2,'spend_minor'=>5000,'conversions_milli'=>1000,'value_minor'=>20000];
eq(upsert_snapshot($pdo,(int)$acct['id'],$r,'manual',1),'inserted','snapshot inserted');
$r['spend_minor']=7000;
eq(upsert_snapshot($pdo,(int)$acct['id'],$r,'manual',1),'updated','re-import updates same slice');
eq((int)$pdo->query('SELECT COUNT(*) FROM metric_snapshots')->fetchColumn(),$before+1,'no double-count row');
$snap=fetch_snapshots($pdo,(int)$acct['id'],'2026-01-05','2026-01-05');
eq((int)$snap[0]['spend_minor'],7000,'updated spend stored');
ok(str_contains(svg_bar_chart(['2026-12-01'],[10.0],'t'),'<svg'),'svg chart renders');
eq(e('<script>'),'&lt;script&gt;','escaping');

echo "\n$pass passed, $fail failed\n";
@unlink(getenv('APP_DB_PATH'));
exit($fail?1:0);
