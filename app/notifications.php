<?php
require_once __DIR__.'/commun.php';
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
function tssReply(array $data,int $status=200): never { http_response_code($status); echo json_encode($data,JSON_THROW_ON_ERROR); exit; }
function tssEndpoint(string $url): bool {
 $u=parse_url($url); if (!$u || ($u['scheme']??'')!=='https' || isset($u['user']) || isset($u['pass']) || isset($u['fragment']) || (isset($u['port']) && $u['port']!==443) || strlen($url)>2048) return false;
 $h=strtolower($u['host']??'');
 return in_array($h,['fcm.googleapis.com','updates.push.services.mozilla.com','push.services.mozilla.com','web.push.apple.com','wns.windows.com'],true) || str_ends_with($h,'.push.apple.com') || str_ends_with($h,'.notify.windows.com');
}
function tssKey(string $value,int $bytes): bool {
 if (!preg_match('/^[A-Za-z0-9_-]+$/D',$value)) return false;
 $raw=base64_decode(strtr($value,'-_','+/'),true); return $raw!==false && strlen($raw)===$bytes;
}
function tssDeliver(PDO $pdo): array {
 $pub=getenv('VAPID_PUBLIC_KEY'); $private=getenv('VAPID_PRIVATE_KEY'); $subject=getenv('VAPID_SUBJECT');
 if (!$pub || !$private || !$subject) throw new RuntimeException('VAPID non configuré');
 require_once dirname(__DIR__).'/vendor/autoload.php';
 $push=new \Minishlink\WebPush\WebPush(['VAPID'=>['subject'=>$subject,'publicKey'=>$pub,'privateKey'=>$private]],['TTL'=>3600],8,['allow_redirects'=>false]);
 $pdo->exec("DELETE FROM tss_push_jobs WHERE created_at < now()-interval '24 hours' OR attempts>=5");
 // Réserver un lot sans collision entre deux fonctions Vercel.
 $pdo->beginTransaction();
 try {
  $rows=$pdo->query("SELECT j.*,s.endpoint,s.p256dh,s.auth FROM tss_push_jobs j JOIN tss_push_subscriptions s ON s.id=j.subscription_id WHERE j.next_at<=now() ORDER BY j.id LIMIT 30 FOR UPDATE OF j SKIP LOCKED")->fetchAll();
  $lease=$pdo->prepare("UPDATE tss_push_jobs SET next_at=now()+interval '5 minutes',attempts=attempts+1 WHERE id=?");
  foreach($rows as $r) $lease->execute([$r['id']]);
  $pdo->commit();
 } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
 // Un envoi par endpoint dans chaque flush, pour associer les rapports sans ambiguïté.
 $lookup=[]; $del=$pdo->prepare('DELETE FROM tss_push_jobs WHERE id=?');
 foreach($rows as $r){
  if(isset($lookup[$r['endpoint']])) { $pdo->prepare('UPDATE tss_push_jobs SET next_at=now(),attempts=attempts-1 WHERE id=?')->execute([$r['id']]);continue; }
  if(!tssEndpoint($r['endpoint'])){$del->execute([$r['id']]);continue;}
  $subscription=\Minishlink\WebPush\Subscription::create(['endpoint'=>$r['endpoint'],'publicKey'=>$r['p256dh'],'authToken'=>$r['auth'],'contentEncoding'=>'aes128gcm']);
  $push->queueNotification($subscription,json_encode(['title'=>$r['title'],'body'=>$r['body'],'url'=>$r['path'],'tag'=>'tss-'.$r['id']],JSON_THROW_ON_ERROR));
  $lookup[$r['endpoint']]=$r;
 }
 $sent=0;
 foreach($push->flush() as $report){
  $r=$lookup[(string)$report->getEndpoint()]??null;if(!$r)continue;
  if($report->isSuccess()){$del->execute([$r['id']]);$sent++;}
  elseif($report->isSubscriptionExpired()){$pdo->prepare('DELETE FROM tss_push_subscriptions WHERE id=?')->execute([$r['subscription_id']]);}
 }
 return ['sent'=>$sent,'pending'=>(int)$pdo->query('SELECT count(*) FROM tss_push_jobs WHERE next_at<=now()')->fetchColumn()];
}
try {
 if($pdo->getAttribute(PDO::ATTR_DRIVER_NAME)!=='pgsql') tssReply(['error'=>'Neon requis'],503);
 $cron=getenv('CRON_SECRET');
 if($_SERVER['REQUEST_METHOD']==='GET' && $cron && hash_equals('Bearer '.$cron,$_SERVER['HTTP_AUTHORIZATION']??'')) tssReply(tssDeliver($pdo));
 if($_SERVER['REQUEST_METHOD']!=='POST')tssReply(['error'=>'Méthode interdite'],405);
 if(session_status()===PHP_SESSION_NONE)session_start();actualiserRole($pdo);
 if(empty($_SESSION['user_id']))tssReply(['error'=>'Connexion requise'],401);
 if(empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'],$_SERVER['HTTP_X_CSRF_TOKEN']??''))tssReply(['error'=>'Session expirée'],403);
 $uid=(int)$_SESSION['user_id'];$admin=($_SESSION['role']??'')==='Admin';session_write_close();
 $raw=file_get_contents('php://input',false,null,0,8193);if(strlen($raw)>8192)tssReply(['error'=>'Requête trop grande'],413);
 $data=json_decode($raw,true,32,JSON_THROW_ON_ERROR);$action=$data['action']??'';
 if($action==='dispatch'){if(!$admin)tssReply(['error'=>'Interdit'],403);tssReply(tssDeliver($pdo));}
 $ep=$data['subscription']['endpoint']??$data['endpoint']??'';if(!is_string($ep)||!tssEndpoint($ep))tssReply(['error'=>'Service push non pris en charge'],400);
 $hash=hash('sha256',$ep);
 if($action==='unsubscribe'){$pdo->prepare('DELETE FROM tss_push_subscriptions WHERE endpoint_hash=? AND adherent_id=?')->execute([$hash,$uid]);tssReply(['ok'=>true]);}
 if($action!=='subscribe')tssReply(['error'=>'Action inconnue'],400);
 $p=$data['subscription']['keys']['p256dh']??'';$a=$data['subscription']['keys']['auth']??'';
 if(!is_string($p)||!is_string($a)||!tssKey($p,65)||!tssKey($a,16))tssReply(['error'=>'Clés invalides'],400);
 $pdo->beginTransaction();
 $pdo->prepare('DELETE FROM tss_push_subscriptions WHERE endpoint_hash=? AND adherent_id<>?')->execute([$hash,$uid]);
 $pdo->prepare('INSERT INTO tss_push_subscriptions(adherent_id,endpoint_hash,endpoint,p256dh,auth) VALUES(?,?,?,?,?) ON CONFLICT(endpoint_hash) DO UPDATE SET p256dh=EXCLUDED.p256dh,auth=EXCLUDED.auth WHERE tss_push_subscriptions.adherent_id=EXCLUDED.adherent_id')->execute([$uid,$hash,$ep,$p,$a]);
 $pdo->commit();tssReply(['ok'=>true]);
} catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();error_log('TSS push: '.$e->getCode());tssReply(['error'=>'Notifications indisponibles. Vérifiez la configuration.'],503);}
