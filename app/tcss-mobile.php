<?php
function tssMobileNav(string $page,bool $connecte): void {
 $links=[['/index.php','Accueil','house',$page==='index.php'],['/tournois.php','Tournois','trophy',str_starts_with($page,'tournois.php')]];
 if($url=urlReservation())$links[]=[$url,'Réserver','calendar-days',false];
 $links[]=[$connecte?'/espace-membre.php':'/compte.php','Profil','user',str_starts_with($page,'espace-membre.php')||str_starts_with($page,'compte.php')];
 if($connecte&&($_SESSION['role']??'')==='Admin')$links[]=['/admin.php','Admin','gear',str_starts_with($page,'admin.php')];
 echo '<nav class="tss-mobile-nav" aria-label="Navigation mobile">';foreach($links as [$url,$label,$icon,$active]){echo '<a href="'.htmlspecialchars($url,ENT_QUOTES,'UTF-8').'"'.($active?' aria-current="page"':'').'><i aria-hidden="true" class="fa-solid fa-'.$icon.'"></i><span>'.$label.'</span></a>';}echo '</nav>';
}
function tssAppPanel(): void {
 $connected=!empty($_SESSION['user_id']);$key=$connected?(getenv('VAPID_PUBLIC_KEY')?:''):'';
 if($connected)$_SESSION['csrf']??=bin2hex(random_bytes(32));
 $admin=$connected&&($_SESSION['role']??'')==='Admin'&&basename($_SERVER['SCRIPT_NAME']??'')==='admin.php';
 $h=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
 ?>
 <section class="container tss-app-panel" data-tss-app data-key="<?= $h($key) ?>" data-csrf="<?= $h($connected?$_SESSION['csrf']:'') ?>" data-admin="<?= $admin?'1':'0' ?>">
 <button type="button" class="btn-primary" data-install hidden>Installer TCSS</button>
 <?php if($connected): ?><button type="button" class="btn-primary" data-enable hidden>Activer les notifications</button> <button type="button" data-disable hidden>Désactiver les notifications</button><small>Notifications de tournois et de vos matchs sur cet appareil. Sur un téléphone partagé, désactivez-les avant de vous déconnecter.</small><?php endif; ?>
 <p role="status" aria-live="polite"></p></section><script src="/tss-app.js" defer></script>
 <?php
}
