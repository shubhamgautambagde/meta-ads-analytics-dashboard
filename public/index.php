<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/lib.php';
$pdo=db();
session_set_cookie_params(['httponly'=>true,'samesite'=>'Lax','secure'=>(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')]);
session_start();
if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32));
function csrf(): string { return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">'; }
function check_csrf(): void { if(!hash_equals($_SESSION['csrf']??'',(string)($_POST['csrf']??''))){ http_response_code(419); exit('CSRF check failed. Go back and retry.'); } }
function flash(string $m,string $t='ok'): void { $_SESSION['flash'][]=[$t,$m]; }
function redirect(string $url): never { header('Location: '.$url); exit; }
function user(): ?array { global $pdo; if(empty($_SESSION['uid'])) return null;
    $st=$pdo->prepare('SELECT * FROM users WHERE id=? AND is_active=1');$st->execute([(int)$_SESSION['uid']]);$u=$st->fetch();return $u?:null; }
$me=user();
$page=(string)($_GET['page']??'home');
$appName=setting($pdo,'app_name','AdLens Analytics');

function layout(string $title,string $body): void {
    global $me,$appName,$page;
    $nav=$me
      ? '<a href="?page=dashboard">Dashboard</a><a href="?page=accounts">Ad accounts</a><a href="?page=import">Import CSV</a><a href="?page=manual">Manual entry</a><a href="?page=campaigns">Campaigns</a><a href="?page=creatives">Creatives</a><a href="?page=breakdowns">Breakdowns</a><a href="?page=reports">Reports</a><a href="?page=integrations">Integrations</a>'
        .($me['role']==='admin'?'<a href="?page=admin">Admin</a><a href="?page=settings">Settings</a>':'')
        .'<span class="who">'.e($me['name']).' ('.e($me['role']).')</span><form method="post" action="?page=logout" class="inline">'.csrf().'<button class="btn ghost sm">Log out</button></form>'
      : '<a href="?page=home">Home</a><a href="?page=pricing">Pricing</a><a href="?page=faq">FAQ</a><a href="?page=login">Log in</a><a class="btn sm" href="?page=register">Register</a>';
    $flashes='';
    foreach($_SESSION['flash']??[] as [$t,$m]) $flashes.='<div class="flash '.e($t).'">'.e($m).'</div>';
    unset($_SESSION['flash']);
    $demo=is_demo()?'<div class="demo-banner">DEMO MODE — SQLite with SAMPLE data. Add config.php (see installer) for production MySQL. Sample figures are fictional.</div>':'';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
      .'<title>'.e($title).' · '.e($appName).'</title><meta name="description" content="Track Meta ad campaign performance, creative breakdowns, fatigue and budget pacing from Ads Manager CSV exports.">'
      .'<link rel="stylesheet" href="assets/style.css"></head><body>'
      .'<header class="top"><a class="brand" href="?page='.($me?'dashboard':'home').'">◈ '.e($appName).'</a><nav>'.$nav.'</nav></header>'
      .$demo.'<main class="wrap">'.$flashes.$body.'</main>'
      .'<footer class="foot">Independent analytics tool. “Meta”, “Facebook” and “Instagram” are trademarks of their owner; not affiliated with or endorsed by Meta. '
      .'<a href="?page=privacy">Privacy</a> · <a href="?page=terms">Terms</a> · <a href="?page=faq">Help</a></footer>'
      .'<script src="assets/app.js" defer></script></body></html>';
}
function require_login(): array { global $me; if(!$me) redirect('?page=login'); return $me; }
function my_accounts(): array { global $pdo,$me;
    if($me['role']==='admin'){ return $pdo->query('SELECT * FROM ad_accounts ORDER BY name')->fetchAll(); }
    $st=$pdo->prepare('SELECT * FROM ad_accounts WHERE owner_id=? ORDER BY name');$st->execute([(int)$me['id']]);return $st->fetchAll(); }
function selected_account(): ?array {
    $accts=my_accounts(); if(!$accts) return null;
    $id=(int)($_REQUEST['account_id']??0);
    foreach($accts as $a) if((int)$a['id']===$id) return $a;
    return $accts[0];
}
function period(): array {
    $to=(string)($_REQUEST['to']??today()); $from=(string)($_REQUEST['from']??date('Y-m-d',strtotime('-27 days')));
    if(!parse_date_loose($from)) $from=date('Y-m-d',strtotime('-27 days'));
    if(!parse_date_loose($to)) $to=today();
    if($from>$to) [$from,$to]=[$to,$from];
    return [$from,$to];
}
function filter_bar(array $acct,string $from,string $to,string $pageName): string {
    $opts=''; foreach(my_accounts() as $a) $opts.='<option value="'.(int)$a['id'].'"'.((int)$a['id']===(int)$acct['id']?' selected':'').'>'.e($a['name']).($a['is_sample']?' [SAMPLE]':'').'</option>';
    return '<form method="get" class="filters"><input type="hidden" name="page" value="'.e($pageName).'">'
      .'<label>Ad account <select name="account_id">'.$opts.'</select></label>'
      .'<label>From <input type="date" name="from" value="'.e($from).'"></label>'
      .'<label>To <input type="date" name="to" value="'.e($to).'"></label>'
      .'<button class="btn sm">Apply</button>'
      .'<span class="quick"><a href="?page='.e($pageName).'&account_id='.(int)$acct['id'].'&from='.date('Y-m-d',strtotime('-6 days')).'&to='.today().'">7d</a> '
      .'<a href="?page='.e($pageName).'&account_id='.(int)$acct['id'].'&from='.date('Y-m-d',strtotime('-27 days')).'&to='.today().'">28d</a> '
      .'<a href="?page='.e($pageName).'&account_id='.(int)$acct['id'].'&from='.date('Y-m-01').'&to='.today().'">This month</a></span></form>'
      .'<p class="muted">Account timezone: '.e($acct['timezone']).' · Currency: '.e($acct['currency']).' · Attribution window is whatever your export used — shown here as imported; this tool does not change it. Estimated metrics (e.g. reach/frequency) are labelled as imported.</p>';
}
function metric_cards(array $t,string $cur): string {
    $cards=[
      ['Spend',fmt_money($t['spend_minor'],$cur)],['Impressions',number_format($t['impressions'])],
      ['Reach (est.)',number_format($t['reach'])],['Clicks',number_format($t['clicks'])],
      ['CTR',fmt_pct($t['ctr'])],['CPC',fmt_money_f($t['cpc'],$cur)],['CPM',fmt_money_f($t['cpm'],$cur)],
      ['Conversions',fmt_conv($t['conversions_milli'])],['CPA',fmt_money_f($t['cpa'],$cur)],
      ['Conv. value',fmt_money($t['value_minor'],$cur)],['ROAS',fmt_ratio($t['roas'])],
      ['Frequency (est.)',$t['frequency']===null?'—':number_format($t['frequency'],2)],
    ];
    $s='<section class="cards">'; foreach($cards as [$k,$v]) $s.='<div class="card"><span>'.e($k).'</span><strong>'.e($v).'</strong></div>';
    return $s.'</section>';
}
function agg_table(array $groups,string $cur,string $firstCol): string {
    if(!$groups) return '<p class="muted">No data for this period. Import a CSV or add manual entries.</p>';
    $s='<div class="tablewrap"><table><thead><tr><th>'.e($firstCol).'</th><th>Spend</th><th>Impr.</th><th>Clicks</th><th>CTR</th><th>CPC</th><th>CPM</th><th>Conv.</th><th>CPA</th><th>ROAS</th><th>Freq.</th></tr></thead><tbody>';
    foreach($groups as $g){
        $s.='<tr><td>'.e($g['label']).'</td><td>'.e(fmt_money($g['spend_minor'],$cur)).'</td><td>'.number_format($g['impressions']).'</td><td>'.number_format($g['clicks']).'</td>'
          .'<td>'.fmt_pct($g['ctr']).'</td><td>'.fmt_money_f($g['cpc'],$cur).'</td><td>'.fmt_money_f($g['cpm'],$cur).'</td>'
          .'<td>'.fmt_conv($g['conversions_milli']).'</td><td>'.fmt_money_f($g['cpa'],$cur).'</td><td>'.fmt_ratio($g['roas']).'</td>'
          .'<td>'.($g['frequency']===null?'—':number_format($g['frequency'],2)).'</td></tr>';
    }
    return $s.'</tbody></table></div>';
}

/* ---------------- public pages ---------------- */
if($page==='home' && !$me){
    layout('Meta Ads Analytics', '<section class="hero"><h1>Meta ads performance, without spreadsheet pain.</h1>'
      .'<p>Import your Meta Ads Manager CSV export and instantly see spend, CTR, CPC, CPM, CPA, ROAS and frequency by campaign, ad set, ad and creative — with fatigue flags, budget pacing, placement / age / gender / device breakdowns, period comparison and client-ready exports.</p>'
      .'<p><a class="btn" href="?page=register">Create free account</a> <a class="btn ghost" href="?page=login">Log in</a></p>'
      .(is_demo()?'<p class="muted">Demo logins (sample data): admin@demo.local / Admin@123 · manager@demo.local / Manager@123 · viewer@demo.local / Viewer@123</p>':'')
      .'</section><section class="grid3">'
      .'<div class="panel"><h3>CSV-first, honest sync</h3><p>Works today with Ads Manager exports. The Meta Marketing API is <b>not connected</b> in this build — no fake sync, ever.</p></div>'
      .'<div class="panel"><h3>Fatigue &amp; pacing alerts</h3><p>High frequency with falling CTR flags tired creative; pacing projects month-end spend against your budget.</p></div>'
      .'<div class="panel"><h3>Exact money math</h3><p>Spend stored in minor units; re-importing the same slice replaces it instead of double-counting.</p></div></section>');
    exit;
}
if($page==='pricing'){
    layout('Pricing','<h1>Pricing <span class="tag">SAMPLE pricing — owner to set real prices</span></h1>'
      .'<section class="grid3">'
      .'<div class="panel"><h3>Starter (sample)</h3><p class="price">₹999/mo</p><p>1 ad account · CSV import · 90-day history</p></div>'
      .'<div class="panel"><h3>Agency (sample)</h3><p class="price">₹2,999/mo</p><p>10 ad accounts · breakdowns · client reports</p></div>'
      .'<div class="panel"><h3>Scale (sample)</h3><p class="price">₹7,999/mo</p><p>Unlimited accounts · seats · priority support</p></div></section>'
      .'<p class="muted">Payments are <b>not connected</b>. These sample prices are placeholders, not an offer.</p>');
    exit;
}
if($page==='faq'){
    layout('FAQ','<h1>FAQ &amp; help</h1>'
      .'<h3>How do I export from Ads Manager?</h3><p>Ads Manager → select account &amp; date range → Columns: include Amount spent, Impressions, Reach, Link clicks, Results and conversion value → Breakdown: by Day (and optionally Placement / Age / Gender / Device) → Export as CSV. Then use Import CSV here.</p>'
      .'<h3>Will re-importing double-count?</h3><p>No. The same account/campaign/ad set/ad/date/breakdown slice is replaced. Totals never sum total rows together with their breakdown slices.</p>'
      .'<h3>Is the Meta API connected?</h3><p>Not in this build — see Integrations. Nothing is synced automatically and no spend can be changed from here.</p>'
      .'<h3>Why is ROAS/CPA “—”?</h3><p>It is not computable (zero spend or zero conversions). We show “—” instead of a fake zero.</p>');
    exit;
}
if($page==='privacy'||$page==='terms'){
    layout(ucfirst($page),'<h1>'.ucfirst($page).' <span class="tag">placeholder — owner/legal review required</span></h1>'
      .'<p>This placeholder must be replaced by the owner before production use. In short: this tool stores ad performance aggregates you import, account records you create, and your login. It does not collect audience personal data and cannot change ad spend.</p>');
    exit;
}

/* ---------------- auth ---------------- */
if($page==='register'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        if(rate_limited($pdo,'register',$_SERVER['REMOTE_ADDR']??'',10,3600)){ flash('Too many attempts. Try later.','err'); redirect('?page=register'); }
        $name=trim((string)$_POST['name']); $email=strtolower(trim((string)$_POST['email'])); $pass=(string)$_POST['password'];
        if($name===''||!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($pass)<8){ flash('Enter a name, valid email and a password of 8+ characters.','err'); redirect('?page=register'); }
        $st=$pdo->prepare('SELECT id FROM users WHERE email=?');$st->execute([$email]);
        if($st->fetch()){ flash('That email is already registered.','err'); redirect('?page=register'); }
        $pdo->prepare('INSERT INTO users(name,email,password_hash,role,created_at) VALUES(?,?,?,?,?)')
            ->execute([$name,$email,password_hash($pass,PASSWORD_DEFAULT),'manager',now_utc()]);
        $_SESSION['uid']=(int)$pdo->lastInsertId(); session_regenerate_id(true);
        audit($pdo,$email,'register',''); flash('Welcome! Create your first ad account record.'); redirect('?page=accounts');
    }
    layout('Register','<h1>Register</h1><form method="post" class="form">'.csrf()
      .'<label>Name <input name="name" required></label><label>Email <input name="email" type="email" required></label>'
      .'<label>Password (8+ chars) <input name="password" type="password" required minlength="8"></label>'
      .'<button class="btn">Create account</button></form>');
    exit;
}
if($page==='login'){
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        if(rate_limited($pdo,'login',$_SERVER['REMOTE_ADDR']??'',15,900)){ flash('Too many login attempts. Wait and retry.','err'); redirect('?page=login'); }
        $email=strtolower(trim((string)$_POST['email']));
        $st=$pdo->prepare('SELECT * FROM users WHERE email=? AND is_active=1');$st->execute([$email]);$u=$st->fetch();
        if($u && password_verify((string)$_POST['password'],$u['password_hash'])){
            $_SESSION['uid']=(int)$u['id']; session_regenerate_id(true);
            audit($pdo,$email,'login',''); redirect('?page=dashboard');
        }
        flash('Invalid email or password.','err'); redirect('?page=login');
    }
    layout('Log in','<h1>Log in</h1><form method="post" class="form">'.csrf()
      .'<label>Email <input name="email" type="email" required></label>'
      .'<label>Password <input name="password" type="password" required></label>'
      .'<button class="btn">Log in</button></form>'
      .(is_demo()?'<p class="muted">Demo: admin@demo.local / Admin@123 · manager@demo.local / Manager@123 · viewer@demo.local / Viewer@123 (sample data)</p>':'')
      .'<p class="muted">Password reset by email is <b>not connected</b> — an admin can reset passwords from the Admin page.</p>');
    exit;
}
if($page==='logout' && $_SERVER['REQUEST_METHOD']==='POST'){ check_csrf(); $_SESSION=[]; session_destroy(); redirect('?page=home'); }
if($page==='home'){ redirect('?page=dashboard'); }
$me=require_login();
$readOnly = $me['role']==='viewer';

/* ---------------- dashboard ---------------- */
if($page==='dashboard'){
    $acct=selected_account();
    if(!$acct){ layout('Dashboard','<h1>Dashboard</h1><p>No ad account records yet.</p><p><a class="btn" href="?page=accounts">Add an ad account</a></p>'); exit; }
    [$from,$to]=period(); $cur=$acct['currency'];
    $rows=fetch_snapshots($pdo,(int)$acct['id'],$from,$to);
    $trows=total_rows($rows); $tot=aggregate($trows);
    // daily series
    $byDay=[]; foreach($trows as $r) $byDay[$r['metric_date']][]=$r; ksort($byDay);
    $labels=array_keys($byDay); $spends=array_map(fn($g)=>aggregate($g)['spend_minor']/100,array_values($byDay));
    $ctrs=array_map(fn($g)=>aggregate($g)['ctr']??0,array_values($byDay));
    // fatigue per ad
    [$first,$second]=split_halves($trows,$from,$to);
    $adsList=array_unique(array_map(fn($r)=>$r['ad_name']??'(no ad)',$trows));
    $fatigue=[]; $freqTh=(float)setting($pdo,'freq_threshold','3');
    foreach($adsList as $ad){
        $f=array_values(array_filter($first,fn($r)=>($r['ad_name']??'')===$ad));
        $s=array_values(array_filter($second,fn($r)=>($r['ad_name']??'')===$ad));
        if($f&&$s) $fatigue[$ad]=fatigue_flag($f,$s,$freqTh);
    }
    // pacing: current month spend
    $mStart=date('Y-m-01'); $mRows=total_rows(fetch_snapshots($pdo,(int)$acct['id'],$mStart,today()));
    $pace=pacing(aggregate($mRows)['spend_minor'],(int)$acct['monthly_budget_minor'],$mStart,today());
    // period comparison: previous equal-length period
    $len=(int)((strtotime($to)-strtotime($from))/86400)+1;
    $pTo=date('Y-m-d',strtotime($from.' -1 day')); $pFrom=date('Y-m-d',strtotime($pTo.' -'.($len-1).' days'));
    $prev=aggregate(total_rows(fetch_snapshots($pdo,(int)$acct['id'],$pFrom,$pTo)));
    $byAd=group_agg($trows,'ad_name');
    $finds=findings($tot,$byAd,$fatigue,$pace,$cur);
    $body='<h1>Dashboard — '.e($acct['name']).($acct['is_sample']?' <span class="tag">SAMPLE</span>':'').'</h1>'.filter_bar($acct,$from,$to,'dashboard')
      .metric_cards($tot,$cur)
      .'<section class="grid2"><div class="panel"><h3>Daily spend ('.e($cur).')</h3>'.svg_bar_chart($labels,$spends,'Daily spend').'</div>'
      .'<div class="panel"><h3>Daily CTR %</h3>'.svg_bar_chart($labels,$ctrs,'Daily CTR','#0d9488').'</div></section>';
    // funnel
    $body.='<section class="panel"><h3>Funnel</h3><div class="funnel">';
    $maxV=max(1,$tot['impressions']);
    foreach(funnel($tot) as $stg){
        $w=max(4,min(100,$stg['value']/$maxV*100));
        $body.='<div class="fstage"><span>'.e($stg['stage']).'</span><div class="track"><div class="fill" style="width:'.$w.'%"></div></div><b>'.number_format((float)$stg['value']).'</b>'
          .($stg['rate']!==null?'<em>'.fmt_pct($stg['rate']).' of previous</em>':'').'</div>';
    }
    $body.='</div></section>';
    // pacing + comparison
    $body.='<section class="grid2"><div class="panel"><h3>Budget pacing — '.date('F Y').'</h3>';
    if((int)$acct['monthly_budget_minor']<=0) $body.='<p class="muted">No monthly budget set for this account. Edit the account to enable pacing.</p>';
    else $body.='<p>Budget <b>'.fmt_money((int)$acct['monthly_budget_minor'],$cur).'</b> · Spent MTD <b>'.fmt_money(aggregate($mRows)['spend_minor'],$cur).'</b></p>'
      .'<p>Status: <span class="pill '.e($pace['status']).'">'.e(str_replace('_',' ',$pace['status'])).'</span> '
      .number_format($pace['elapsed_frac']*100).'% of month elapsed · expected by now '.fmt_money($pace['expected_minor'],$cur).'</p>'
      .'<p>Projected month-end: <b>'.fmt_money($pace['projected_minor'],$cur).'</b> · Remaining '.fmt_money($pace['remaining_minor'],$cur)
      .' over '.$pace['days_left'].' days ('.fmt_money($pace['daily_needed_minor'],$cur).'/day needed)</p>';
    $body.='</div><div class="panel"><h3>Period comparison</h3><p class="muted">'.e($from).' → '.e($to).' vs '.e($pFrom).' → '.e($pTo).'</p><div class="tablewrap"><table><thead><tr><th>Metric</th><th>Current</th><th>Previous</th><th>Change</th></tr></thead><tbody>';
    $cmp=[['Spend',fmt_money($tot['spend_minor'],$cur),fmt_money($prev['spend_minor'],$cur),delta_pct($tot['spend_minor'],$prev['spend_minor'])],
      ['Impressions',number_format($tot['impressions']),number_format($prev['impressions']),delta_pct($tot['impressions'],$prev['impressions'])],
      ['Clicks',number_format($tot['clicks']),number_format($prev['clicks']),delta_pct($tot['clicks'],$prev['clicks'])],
      ['CTR',fmt_pct($tot['ctr']),fmt_pct($prev['ctr']),($tot['ctr']!==null&&$prev['ctr']!==null)?delta_pct($tot['ctr'],$prev['ctr']):null],
      ['CPA',fmt_money_f($tot['cpa'],$cur),fmt_money_f($prev['cpa'],$cur),($tot['cpa']!==null&&$prev['cpa']!==null)?delta_pct($tot['cpa'],$prev['cpa']):null],
      ['Conversions',fmt_conv($tot['conversions_milli']),fmt_conv($prev['conversions_milli']),delta_pct($tot['conversions_milli'],$prev['conversions_milli'])],
      ['ROAS',fmt_ratio($tot['roas']),fmt_ratio($prev['roas']),($tot['roas']!==null&&$prev['roas']!==null)?delta_pct($tot['roas'],$prev['roas']):null]];
    foreach($cmp as [$k,$c,$p,$d]) $body.='<tr><td>'.e($k).'</td><td>'.e($c).'</td><td>'.e($p).'</td><td>'.($d===null?'—':(($d>=0?'▲ ':'▼ ').number_format(abs($d),1).'%')).'</td></tr>';
    $body.='</tbody></table></div></div></section>';
    // findings
    $body.='<section class="panel"><h3>Findings &amp; recommendations</h3>';
    foreach($finds as $f) $body.='<div class="finding '.e($f['severity']).'"><b>'.e($f['title']).'</b><p>'.e($f['detail']).'</p></div>';
    $body.='</section>';
    // fatigue table
    if($fatigue){
        $body.='<section class="panel"><h3>Creative fatigue check (frequency ≥ '.e((string)$freqTh).' + CTR drop ≥ 20%)</h3><div class="tablewrap"><table><thead><tr><th>Ad</th><th>Frequency</th><th>CTR first half</th><th>CTR second half</th><th>CTR change</th><th>Status</th></tr></thead><tbody>';
        foreach($fatigue as $ad=>$f) $body.='<tr><td>'.e($ad).'</td><td>'.($f['frequency']===null?'—':number_format($f['frequency'],2)).'</td><td>'.fmt_pct($f['ctr_first']).'</td><td>'.fmt_pct($f['ctr_second']).'</td><td>'.($f['ctr_drop_pct']===null?'—':number_format(-$f['ctr_drop_pct'],1).'%').'</td><td>'.($f['fatigued']?'<span class="pill over">Fatigued</span>':($f['watch']?'<span class="pill under">Watch</span>':'<span class="pill on_track">OK</span>')).'</td></tr>';
        $body.='</tbody></table></div></section>';
    }
    $body.='<p><a class="btn ghost" href="?page=export&account_id='.(int)$acct['id'].'&from='.e($from).'&to='.e($to).'">Export CSV</a> '
      .'<a class="btn ghost" href="?page=reports&account_id='.(int)$acct['id'].'">Save client report</a></p>';
    layout('Dashboard',$body); exit;
}

/* ---------------- ad accounts CRUD ---------------- */
if($page==='accounts'){
    if($_SERVER['REQUEST_METHOD']==='POST' && !$readOnly){
        check_csrf(); $action=(string)($_POST['action']??'save');
        if($action==='delete'){
            $id=(int)$_POST['id']; $a=get_account($pdo,$id);
            if($a && can_access_account($me,$a)){
                $pdo->prepare('DELETE FROM metric_snapshots WHERE account_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM reports WHERE account_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM campaigns WHERE account_id=?')->execute([$id]);
                $pdo->prepare('DELETE FROM ad_accounts WHERE id=?')->execute([$id]);
                audit($pdo,$me['email'],'account_delete',$a['name']); flash('Account record and its imported data deleted.');
            } else flash('Not allowed.','err');
            redirect('?page=accounts');
        }
        $id=(int)($_POST['id']??0);
        $name=trim((string)$_POST['name']); $cur=strtoupper(trim((string)$_POST['currency']))?:'INR';
        $tz=trim((string)$_POST['timezone']); if(!valid_tz($tz)) $tz='Asia/Kolkata';
        $budget=parse_money_minor((string)$_POST['monthly_budget'])??0;
        if($name===''||!preg_match('/^[A-Z]{3}$/',$cur)){ flash('Name and a 3-letter currency code are required.','err'); redirect('?page=accounts'); }
        if($id){
            $a=get_account($pdo,$id);
            if(!$a||!can_access_account($me,$a)){ flash('Not allowed.','err'); redirect('?page=accounts'); }
            $pdo->prepare('UPDATE ad_accounts SET name=?,external_id=?,currency=?,timezone=?,monthly_budget_minor=?,status=?,notes=?,updated_at=? WHERE id=?')
                ->execute([$name,trim((string)$_POST['external_id']),$cur,$tz,max(0,$budget),in_array($_POST['status'],['active','paused','archived'],true)?$_POST['status']:'active',trim((string)$_POST['notes']),now_utc(),$id]);
            flash('Account updated.');
        } else {
            $pdo->prepare('INSERT INTO ad_accounts(owner_id,name,external_id,currency,timezone,monthly_budget_minor,status,notes,is_sample,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,0,?,?)')
                ->execute([(int)$me['id'],$name,trim((string)$_POST['external_id']),$cur,$tz,max(0,$budget),'active',trim((string)$_POST['notes']),now_utc(),now_utc()]);
            audit($pdo,$me['email'],'account_create',$name); flash('Ad account record created. Now import a CSV export.');
        }
        redirect('?page=accounts');
    }
    $edit=null; if(isset($_GET['edit'])){ $a=get_account($pdo,(int)$_GET['edit']); if($a&&can_access_account($me,$a)) $edit=$a; }
    $body='<h1>Ad accounts</h1><p class="muted">Records of the ad accounts you manage. Connecting via Meta OAuth/API is <b>not connected</b> — data arrives by CSV import or manual entry.</p>';
    $body.='<div class="tablewrap"><table><thead><tr><th>Name</th><th>External ID</th><th>Currency</th><th>Timezone</th><th>Monthly budget</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach(my_accounts() as $a){
        $body.='<tr><td>'.e($a['name']).($a['is_sample']?' <span class="tag">SAMPLE</span>':'').'</td><td>'.e($a['external_id']).'</td><td>'.e($a['currency']).'</td><td>'.e($a['timezone']).'</td><td>'.fmt_money((int)$a['monthly_budget_minor'],$a['currency']).'</td><td>'.e($a['status']).'</td>'
          .'<td><a href="?page=dashboard&account_id='.(int)$a['id'].'">View</a>'.($readOnly?'':' · <a href="?page=accounts&edit='.(int)$a['id'].'">Edit</a>'
          .' <form method="post" class="inline" data-confirm="Delete this account record and all its imported data?">'.csrf().'<input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="'.(int)$a['id'].'"><button class="linkbtn danger">Delete</button></form>').'</td></tr>';
    }
    $body.='</tbody></table></div>';
    if(!$readOnly){
        $v=$edit??['id'=>0,'name'=>'','external_id'=>'','currency'=>'INR','timezone'=>'Asia/Kolkata','monthly_budget_minor'=>0,'status'=>'active','notes'=>''];
        $body.='<section class="panel"><h3>'.($edit?'Edit account':'Add ad account').'</h3><form method="post" class="form grid">'.csrf()
          .'<input type="hidden" name="id" value="'.(int)$v['id'].'">'
          .'<label>Name <input name="name" required value="'.e($v['name']).'"></label>'
          .'<label>External ad account ID (optional) <input name="external_id" value="'.e($v['external_id']).'" placeholder="act_1234567890"></label>'
          .'<label>Currency <input name="currency" maxlength="3" value="'.e($v['currency']).'"></label>'
          .'<label>Timezone <input name="timezone" value="'.e($v['timezone']).'"></label>'
          .'<label>Monthly budget (major units) <input name="monthly_budget" inputmode="decimal" value="'.e(number_format($v['monthly_budget_minor']/100,2,'.','')).'"></label>'
          .'<label>Status <select name="status">'; foreach(['active','paused','archived'] as $s) $body.='<option'.($v['status']===$s?' selected':'').'>'.$s.'</option>';
        $body.='</select></label><label>Notes <input name="notes" value="'.e($v['notes']).'"></label>'
          .'<button class="btn">'.($edit?'Save changes':'Create account').'</button></form></section>';
    }
    layout('Ad accounts',$body); exit;
}

/* ---------------- CSV import ---------------- */
if($page==='sample_csv'){
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="sample-ads-export.csv"');
    echo sample_csv(); exit;
}
if($page==='import'){
    $acct=selected_account();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        if($readOnly){ flash('Viewer role is read-only.','err'); redirect('?page=import'); }
        if(!$acct){ flash('Create an ad account first.','err'); redirect('?page=accounts'); }
        $text=trim((string)($_POST['csv_text']??''));
        if(!empty($_FILES['csv_file']['tmp_name'])){
            $f=$_FILES['csv_file'];
            if($f['error']!==UPLOAD_ERR_OK || $f['size']>5*1024*1024){ flash('Upload failed or file over 5 MB.','err'); redirect('?page=import&account_id='.(int)$acct['id']); }
            if(!preg_match('/\.(csv|txt)$/i',(string)$f['name'])){ flash('Only .csv files are accepted.','err'); redirect('?page=import&account_id='.(int)$acct['id']); }
            $text=(string)file_get_contents($f['tmp_name']);
        }
        if($text===''){ flash('Choose a CSV file or paste CSV text.','err'); redirect('?page=import&account_id='.(int)$acct['id']); }
        $parsed=parse_ads_csv($text);
        if(!$parsed['rows']){ flash('Import failed: '.implode(' ',$parsed['errors']),'err'); redirect('?page=import&account_id='.(int)$acct['id']); }
        $batch=bin2hex(random_bytes(6)); $ins=0;$upd=0;
        $pdo->beginTransaction();
        try{ foreach($parsed['rows'] as $r){ upsert_snapshot($pdo,(int)$acct['id'],$r,'csv_import',(int)$me['id'],$batch)==='inserted'?$ins++:$upd++; } $pdo->commit(); }
        catch(Throwable $ex){ $pdo->rollBack(); flash('Import failed safely, nothing saved: '.$ex->getMessage(),'err'); redirect('?page=import'); }
        audit($pdo,$me['email'],'csv_import',"$ins inserted, $upd updated into {$acct['name']}");
        flash("Import complete: $ins inserted, $upd updated (re-import replaces, never double-counts).".($parsed['errors']?' Skipped: '.implode(' ',$parsed['errors']):''));
        redirect('?page=dashboard&account_id='.(int)$acct['id']);
    }
    if(!$acct){ layout('Import','<h1>Import CSV</h1><p>Create an ad account record first.</p><a class="btn" href="?page=accounts">Add account</a>'); exit; }
    [$from,$to]=period();
    $opts=''; foreach(my_accounts() as $a) $opts.='<option value="'.(int)$a['id'].'"'.((int)$a['id']===(int)$acct['id']?' selected':'').'>'.e($a['name']).'</option>';
    layout('Import CSV','<h1>Import Meta Ads Manager CSV</h1>'
      .'<p>Export with <b>Breakdown: Day</b> and columns Amount spent, Impressions, Reach, Link clicks, Results, conversion value. '
      .'Optional breakdown columns (Placement, Age, Gender, Impression device) are stored as slices and never double-counted in totals. '
      .'Header names, currency symbols, commas and common date formats are tolerated. <a href="?page=sample_csv">Download sample CSV</a>.</p>'
      .($readOnly?'<p class="flash err">Viewer role is read-only.</p>':
      '<form method="post" enctype="multipart/form-data" class="form">'.csrf()
      .'<label>Ad account <select name="account_id">'.$opts.'</select></label>'
      .'<label>CSV file (max 5 MB) <input type="file" name="csv_file" accept=".csv,text/csv"></label>'
      .'<label>…or paste CSV text <textarea name="csv_text" rows="8" placeholder="Day,Campaign name,..."></textarea></label>'
      .'<button class="btn">Import</button></form>'));
    exit;
}

/* ---------------- manual entry ---------------- */
if($page==='manual'){
    $acct=selected_account();
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        if($readOnly||!$acct){ flash('Not allowed or no account.','err'); redirect('?page=manual'); }
        $date=parse_date_loose((string)$_POST['metric_date']);
        $spend=parse_money_minor((string)$_POST['spend']);
        if(!$date||$spend===null||trim((string)$_POST['campaign'])===''){ flash('Date, campaign and a valid spend are required.','err'); redirect('?page=manual&account_id='.(int)$acct['id']); }
        $r=['metric_date'=>$date,'campaign'=>trim((string)$_POST['campaign']),'adset'=>trim((string)($_POST['adset']??''))?:'(no ad set)',
          'ad'=>trim((string)($_POST['ad']??''))?:'(no ad)','creative'=>trim((string)($_POST['creative']??'')),
          'placement'=>trim((string)($_POST['placement']??'')),'age_band'=>trim((string)($_POST['age_band']??'')),
          'gender'=>trim((string)($_POST['gender']??'')),'device'=>trim((string)($_POST['device']??'')),
          'impressions'=>max(0,parse_int_loose((string)($_POST['impressions']??''))??0),
          'reach'=>max(0,parse_int_loose((string)($_POST['reach']??''))??0),
          'clicks'=>max(0,parse_int_loose((string)($_POST['clicks']??''))??0),
          'spend_minor'=>$spend,'conversions_milli'=>max(0,parse_milli((string)($_POST['conversions']??''))??0),
          'value_minor'=>parse_money_minor((string)($_POST['value']??''))??0];
        $res=upsert_snapshot($pdo,(int)$acct['id'],$r,'manual',(int)$me['id']);
        audit($pdo,$me['email'],'manual_entry',$r['campaign'].' '.$date);
        flash('Manual entry '.$res.'.'); redirect('?page=dashboard&account_id='.(int)$acct['id'].'&from='.$date.'&to='.$date);
    }
    if(!$acct){ layout('Manual entry','<h1>Manual entry</h1><p>Create an ad account first.</p>'); exit; }
    $opts=''; foreach(my_accounts() as $a) $opts.='<option value="'.(int)$a['id'].'"'.((int)$a['id']===(int)$acct['id']?' selected':'').'>'.e($a['name']).'</option>';
    layout('Manual entry','<h1>Manual performance entry</h1><p class="muted">One day, one ad. Leave breakdown fields empty for a total row; fill one (e.g. Placement) for a breakdown slice.</p>'
      .($readOnly?'<p class="flash err">Viewer role is read-only.</p>':
      '<form method="post" class="form grid">'.csrf()
      .'<label>Ad account <select name="account_id">'.$opts.'</select></label>'
      .'<label>Date <input type="date" name="metric_date" required value="'.today().'"></label>'
      .'<label>Campaign <input name="campaign" required></label><label>Ad set <input name="adset"></label>'
      .'<label>Ad <input name="ad"></label><label>Creative name <input name="creative"></label>'
      .'<label>Impressions <input name="impressions" inputmode="numeric" value="0"></label>'
      .'<label>Reach (est.) <input name="reach" inputmode="numeric" value="0"></label>'
      .'<label>Clicks <input name="clicks" inputmode="numeric" value="0"></label>'
      .'<label>Spend ('.e($acct['currency']).') <input name="spend" inputmode="decimal" required></label>'
      .'<label>Conversions <input name="conversions" inputmode="decimal" value="0"></label>'
      .'<label>Conversion value <input name="value" inputmode="decimal" value="0"></label>'
      .'<label>Placement (optional) <input name="placement"></label><label>Age band (optional) <input name="age_band"></label>'
      .'<label>Gender (optional) <input name="gender"></label><label>Device (optional) <input name="device"></label>'
      .'<button class="btn">Save entry</button></form>'));
    exit;
}

/* ---------------- campaigns / creatives / breakdowns ---------------- */
if(in_array($page,['campaigns','creatives','breakdowns'],true)){
    $acct=selected_account();
    if(!$acct){ layout('Data','<h1>No ad account yet</h1><p><a class="btn" href="?page=accounts">Add account</a></p>'); exit; }
    [$from,$to]=period(); $cur=$acct['currency'];
    $rows=fetch_snapshots($pdo,(int)$acct['id'],$from,$to); $trows=total_rows($rows);
    $body='<h1>'.ucfirst($page).' — '.e($acct['name']).'</h1>'.filter_bar($acct,$from,$to,$page);
    if($page==='campaigns'){
        $body.='<h3>By campaign</h3>'.agg_table(group_agg($trows,'campaign_name'),$cur,'Campaign')
              .'<h3>By ad set</h3>'.agg_table(group_agg($trows,'adset_name'),$cur,'Ad set')
              .'<h3>By ad</h3>'.agg_table(group_agg($trows,'ad_name'),$cur,'Ad');
    } elseif($page==='creatives'){
        foreach($trows as &$r) if(trim((string)($r['creative_name']??''))==='') $r['creative_name']=$r['ad_name'];
        unset($r);
        $body.='<p class="muted">Creative performance comparison (falls back to ad name when no creative name was imported).</p>'
              .agg_table(group_agg($trows,'creative_name'),$cur,'Creative');
    } else {
        foreach([['placement','Placement'],['age_band','Age'],['gender','Gender'],['device','Device']] as [$field,$label]){
            $slice=array_values(array_filter($rows,fn($r)=>trim((string)($r[$field]??''))!==''));
            $groups=group_agg($slice,$field);
            $body.='<section class="panel"><h3>'.$label.' breakdown</h3>'.svg_hbars($groups,$cur).agg_table($groups,$cur,$label).'</section>';
        }
        $body.='<p class="muted">Breakdown slices partition the same spend — they are shown per dimension and never added into dashboard totals twice. Age/gender/device slices in demo data are weekly samples.</p>';
    }
    layout(ucfirst($page),$body); exit;
}

/* ---------------- export + reports ---------------- */
if($page==='export'){
    $acct=selected_account(); if(!$acct){ http_response_code(404); exit('No account'); }
    [$from,$to]=period();
    $rows=total_rows(fetch_snapshots($pdo,(int)$acct['id'],$from,$to));
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="ads-export-'.$from.'-'.$to.'.csv"');
    $out=fopen('php://output','w');
    fputcsv($out,['Date','Campaign','Ad set','Ad','Creative','Impressions','Reach','Clicks','CTR %','Spend','Currency','CPC','CPM','Conversions','CPA','Conversion value','ROAS','Frequency','Source']);
    foreach($rows as $r){ $a=aggregate([$r]);
        fputcsv($out,[$r['metric_date'],$r['campaign_name'],$r['adset_name'],$r['ad_name'],$r['creative_name'],$r['impressions'],$r['reach'],$r['clicks'],
          $a['ctr']===null?'':round($a['ctr'],4),number_format($r['spend_minor']/100,2,'.',''),$acct['currency'],
          $a['cpc']===null?'':round($a['cpc']/100,2),$a['cpm']===null?'':round($a['cpm']/100,2),
          fmt_conv((int)$r['conversions_milli']),$a['cpa']===null?'':round($a['cpa']/100,2),
          number_format($r['value_minor']/100,2,'.',''),$a['roas']===null?'':round($a['roas'],4),
          $a['frequency']===null?'':round($a['frequency'],4),$r['source'].($r['is_sample']?' (SAMPLE)':'')]);
    }
    fclose($out); exit;
}
if($page==='reports'){
    $acct=selected_account();
    if($_SERVER['REQUEST_METHOD']==='POST' && $acct && !$readOnly){
        check_csrf(); [$from,$to]=period();
        $tot=aggregate(total_rows(fetch_snapshots($pdo,(int)$acct['id'],$from,$to)));
        $name=trim((string)$_POST['name'])?:('Client report '.$from.' to '.$to);
        $summary=json_encode(['account'=>$acct['name'],'currency'=>$acct['currency'],'sample'=>(bool)$acct['is_sample'],
          'spend'=>fmt_money($tot['spend_minor'],$acct['currency']),'impressions'=>$tot['impressions'],'clicks'=>$tot['clicks'],
          'ctr'=>fmt_pct($tot['ctr']),'cpc'=>fmt_money_f($tot['cpc'],$acct['currency']),'conversions'=>fmt_conv($tot['conversions_milli']),
          'cpa'=>fmt_money_f($tot['cpa'],$acct['currency']),'roas'=>fmt_ratio($tot['roas'])],JSON_PRETTY_PRINT);
        $pdo->prepare('INSERT INTO reports(account_id,created_by,name,period_from,period_to,summary,created_at) VALUES(?,?,?,?,?,?,?)')
            ->execute([(int)$acct['id'],(int)$me['id'],$name,$from,$to,$summary,now_utc()]);
        flash('Report saved.'); redirect('?page=reports&account_id='.(int)$acct['id']);
    }
    if(!$acct){ layout('Reports','<h1>Reports</h1><p>No ad account yet.</p>'); exit; }
    [$from,$to]=period();
    $st=$pdo->prepare('SELECT r.*,u.name AS by_name FROM reports r LEFT JOIN users u ON u.id=r.created_by WHERE r.account_id=? ORDER BY r.id DESC');
    $st->execute([(int)$acct['id']]); $reports=$st->fetchAll();
    $body='<h1>Client reports — '.e($acct['name']).'</h1>'.filter_bar($acct,$from,$to,'reports');
    if(!$readOnly) $body.='<form method="post" class="form">'.csrf().'<input type="hidden" name="account_id" value="'.(int)$acct['id'].'">'
      .'<input type="hidden" name="from" value="'.e($from).'"><input type="hidden" name="to" value="'.e($to).'">'
      .'<label>Report name <input name="name" placeholder="Client report '.e($from).' to '.e($to).'"></label><button class="btn">Save report for this period</button></form>';
    $body.='<p><a class="btn ghost" href="?page=export&account_id='.(int)$acct['id'].'&from='.e($from).'&to='.e($to).'">Download CSV for this period</a> '
      .'<button class="btn ghost" onclick="window.print()">Print / save PDF</button></p>';
    if(!$reports) $body.='<p class="muted">No saved reports yet.</p>';
    foreach($reports as $r){
        $sum=json_decode($r['summary'],true)?:[];
        $body.='<section class="panel report"><h3>'.e($r['name']).(!empty($sum['sample'])?' <span class="tag">SAMPLE DATA</span>':'').'</h3>'
          .'<p class="muted">'.e($r['period_from']).' → '.e($r['period_to']).' · by '.e($r['by_name']??'').' · '.e($r['created_at']).' UTC</p><div class="tablewrap"><table><tbody>';
        foreach($sum as $k=>$v){ if($k==='sample') continue; $body.='<tr><th>'.e(ucfirst(str_replace('_',' ',$k))).'</th><td>'.e(is_array($v)?json_encode($v):$v).'</td></tr>'; }
        $body.='</tbody></table></div></section>';
    }
    layout('Reports',$body); exit;
}

/* ---------------- integrations / settings / admin ---------------- */
if($page==='integrations'){
    layout('Integrations','<h1>Integrations</h1><section class="grid2">'
      .'<div class="panel"><h3>Meta Marketing API / OAuth <span class="tag warn">NOT CONNECTED</span></h3>'
      .'<p>Automatic sync is not enabled in this build. To enable it, the owner must create a Meta app, pass App Review for the required read-only ads scopes, configure OAuth redirect + encrypted token storage, and add credentials server-side. Until then, use CSV import — no data is synced and no spend can be changed from here.</p>'
      .'<button class="btn" disabled>Connect Meta account (not connected)</button></div>'
      .'<div class="panel"><h3>Payments <span class="tag warn">NOT CONNECTED</span></h3><p>No payment gateway is connected. Pricing shown is sample pricing only.</p>'
      .'<button class="btn" disabled>Upgrade plan (not connected)</button></div>'
      .'<div class="panel"><h3>Email alerts <span class="tag warn">NOT CONNECTED</span></h3><p>Findings appear on the dashboard. Email delivery (SMTP/provider) is not configured, so no alert emails are sent and password reset is admin-assisted.</p></div>'
      .'<div class="panel"><h3>CSV import <span class="tag ok">WORKING</span></h3><p>Ads Manager CSV import, manual entry and CSV export work fully offline of any API.</p><a class="btn" href="?page=import">Import CSV</a></div>'
      .'</section>');
    exit;
}
if($page==='settings'){
    if($me['role']!=='admin'){ http_response_code(403); layout('Forbidden','<h1>Admins only</h1>'); exit; }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf();
        set_setting($pdo,'app_name',trim((string)$_POST['app_name'])?:'AdLens Analytics');
        $ft=(float)$_POST['freq_threshold']; set_setting($pdo,'freq_threshold',(string)max(1,min(20,$ft)));
        audit($pdo,$me['email'],'settings',''); flash('Settings saved.'); redirect('?page=settings');
    }
    layout('Settings','<h1>Settings</h1><form method="post" class="form">'.csrf()
      .'<label>App name <input name="app_name" value="'.e($appName).'"></label>'
      .'<label>Fatigue frequency threshold <input name="freq_threshold" inputmode="decimal" value="'.e(setting($pdo,'freq_threshold','3')).'"></label>'
      .'<button class="btn">Save</button></form><p class="muted">Brand colour is set in public/assets/style.css (--brand). Currency/timezone are per ad account.</p>');
    exit;
}
if($page==='admin'){
    if($me['role']!=='admin'){ http_response_code(403); layout('Forbidden','<h1>Admins only</h1>'); exit; }
    if($_SERVER['REQUEST_METHOD']==='POST'){
        check_csrf(); $action=(string)$_POST['action']; $uid=(int)$_POST['user_id'];
        if($action==='toggle' && $uid!==(int)$me['id']) $pdo->prepare('UPDATE users SET is_active=1-is_active WHERE id=?')->execute([$uid]);
        if($action==='role' && in_array($_POST['role'],['admin','manager','viewer'],true) && $uid!==(int)$me['id'])
            $pdo->prepare('UPDATE users SET role=? WHERE id=?')->execute([$_POST['role'],$uid]);
        if($action==='reset' && strlen((string)$_POST['password'])>=8)
            $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash((string)$_POST['password'],PASSWORD_DEFAULT),$uid]);
        audit($pdo,$me['email'],'admin_'.$action,'user '.$uid); flash('Done.'); redirect('?page=admin');
    }
    $users=$pdo->query('SELECT * FROM users ORDER BY id')->fetchAll();
    $logs=$pdo->query('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50')->fetchAll();
    $body='<h1>Admin</h1><h3>Users</h3><div class="tablewrap"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Active</th><th>Actions</th></tr></thead><tbody>';
    foreach($users as $u){
        $body.='<tr><td>'.e($u['name']).'</td><td>'.e($u['email']).'</td><td>'.e($u['role']).'</td><td>'.($u['is_active']?'yes':'no').'</td><td>'
          .'<form method="post" class="inline">'.csrf().'<input type="hidden" name="action" value="role"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><select name="role">';
        foreach(['admin','manager','viewer'] as $r) $body.='<option'.($u['role']===$r?' selected':'').'>'.$r.'</option>';
        $body.='</select><button class="btn ghost sm">Set role</button></form> '
          .'<form method="post" class="inline">'.csrf().'<input type="hidden" name="action" value="toggle"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><button class="btn ghost sm">Toggle active</button></form> '
          .'<form method="post" class="inline">'.csrf().'<input type="hidden" name="action" value="reset"><input type="hidden" name="user_id" value="'.(int)$u['id'].'"><input name="password" type="password" placeholder="New password" minlength="8"><button class="btn ghost sm">Reset</button></form>'
          .'</td></tr>';
    }
    $body.='</tbody></table></div><h3>Audit log (latest 50)</h3><div class="tablewrap"><table><thead><tr><th>When (UTC)</th><th>Actor</th><th>Action</th><th>Detail</th></tr></thead><tbody>';
    foreach($logs as $l) $body.='<tr><td>'.e($l['created_at']).'</td><td>'.e($l['actor']).'</td><td>'.e($l['action']).'</td><td>'.e($l['detail']).'</td></tr>';
    layout('Admin',$body.'</tbody></table></div>'); exit;
}
http_response_code(404);
layout('Not found','<h1>404 — page not found</h1><p><a href="?page=dashboard">Go to dashboard</a></p>');
