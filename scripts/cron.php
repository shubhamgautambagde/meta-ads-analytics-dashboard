<?php
declare(strict_types=1);
/* CLI cron: prints pacing/fatigue summary per account. Email is NOT connected,
   so nothing is sent — wire your provider here deliberately. Usage: php scripts/cron.php */
if(PHP_SAPI!=='cli'){ http_response_code(403); exit('CLI only'); }
require dirname(__DIR__).'/app/lib.php';
$pdo=db();
foreach($pdo->query('SELECT * FROM ad_accounts WHERE status=\'active\'')->fetchAll() as $a){
    $mStart=date('Y-m-01');
    $tot=aggregate(total_rows(fetch_snapshots($pdo,(int)$a['id'],$mStart,today())));
    $p=pacing($tot['spend_minor'],(int)$a['monthly_budget_minor'],$mStart,today());
    echo $a['name'].': MTD spend '.fmt_money($tot['spend_minor'],$a['currency']).' pacing='.$p['status']
        .' projected='.fmt_money($p['projected_minor'],$a['currency'])."\n";
}
echo "Done. (Email alerts not connected — summary printed only.)\n";
