<?php
// Les identifiants pN désignent les inscrits, mN les gagnants des matchs précédents.
function inscritTableau(array $etat, string $place): ?int
{
    $i = (int) substr($place, 1);
    return $place[0] === 'p' ? $i : ($etat['games'][$i]['winner'] ?? null);
}

function placesTableau(array $etat): array
{
    $libres = [];
    foreach ($etat['players'] as $i => $joueur) { $libres['p'.$i] = true; }
    foreach ($etat['games'] as $i => $match) {
        unset($libres[$match['slots'][0]], $libres[$match['slots'][1]]);
        $libres['m'.$i] = true;
    }
    return $libres;
}

function operationTableau(array &$etat, array $post): string
{
    $action = $post['operation'] ?? '';
    if ($action === 'ouvrir') { return 'Tableau ouvert à la composition.'; }
    if ($action === 'joueur') {
        $nom = trim((string) ($post['nom'] ?? ''));
        $rang = trim((string) ($post['rang'] ?? ''));
        if ($nom === '' || $rang === '' || strlen($nom) > 280 || strlen($rang) > 120) {
            throw new DomainException('Indiquez le nom et le classement du joueur.');
        }
        $etat['players'][] = ['name'=>$nom, 'rank'=>$rang, 'adherent'=>null];
        return 'Joueur ajouté.';
    }
    $libres = placesTableau($etat);
    if ($action === 'creer') {
        $a = (string) ($post['premier'] ?? '');
        $b = (string) ($post['second'] ?? '');
        if ($a === $b || !isset($libres[$a], $libres[$b])) {
            throw new DomainException('Choisissez deux places distinctes et disponibles.');
        }
        $etat['games'][] = ['slots'=>[$a, $b]];
        return 'Rencontre créée.';
    }
    if ($action === 'terminer') {
        $racine = array_key_first($libres);
        if (count($libres) !== 1 || $racine[0] !== 'm' || inscritTableau($etat,$racine) === null) {
            throw new DomainException('Reliez tous les inscrits et validez la finale avant de terminer.');
        }
        return 'Tournoi terminé.';
    }
    $id = filter_var($post['match'] ?? null,FILTER_VALIDATE_INT);
    if ($id === false || !isset($etat['games'][$id])) { throw new DomainException('Match introuvable.'); }
    $match = &$etat['games'][$id];
    if ($action === 'retirer') {
        if (!isset($libres['m'.$id]) || isset($match['winner'])) {
            throw new DomainException('Ce match est déjà joué ou relié au tour suivant.');
        }
        // Garder les numéros stables après une suppression.
        unset($etat['games'][$id]);
        return 'Rencontre retirée.';
    }
    if ($action === 'horaire') {
        $date = (string) ($post['horaire'] ?? '');
        $jour = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$date);
        if (isset($match['winner']) || !$jour || $jour->format('Y-m-d\TH:i') !== $date) {
            throw new DomainException('Horaire invalide ou match déjà joué.');
        }
        $match['horaire'] = $date;
        return 'Horaire enregistré.';
    }
    if ($action !== 'score') { throw new DomainException('Action inconnue.'); }
    foreach ($etat['games'] as $suivant) {
        if (in_array('m'.$id,$suivant['slots'],true) && isset($suivant['winner'])) {
            throw new DomainException('Le match suivant a déjà été joué.');
        }
    }
    $joueurs = array_map(fn($p)=>inscritTableau($etat,$p),$match['slots']);
    $score = trim((string) ($post['score'] ?? ''));
    if (in_array(null,$joueurs,true) || !preg_match('~^\d{1,2}[-/]\d{1,2}(?:\s+\d{1,2}[-/]\d{1,2}){0,4}$~D',$score)) {
        throw new DomainException('Les deux joueurs doivent être connus. Exemple de score : 6-4 3-6 10-8.');
    }
    $sets = [];
    $bilan = 0;
    foreach (preg_split('/\s+/',$score) as $set) {
        [$a,$b] = array_map('intval',preg_split('~[-/]~',$set));
        if ($a === $b) { throw new DomainException('Chaque set doit avoir un gagnant.'); }
        $sets[] = [$a,$b];
        $bilan += $a <=> $b;
    }
    if (!$bilan) { throw new DomainException('Le score doit départager les joueurs.'); }
    $match['sets'] = $sets;
    $match['winner'] = $joueurs[$bilan > 0 ? 0 : 1];
    return 'Score enregistré et vainqueur qualifié.';
}

function tourManuel(PDO $pdo,int $id): ?array
{
    $q=$pdo->prepare('SELECT * FROM tournois WHERE id=?');
    $q->execute([$id]);
    return $q->fetch() ?: null;
}

function etatManuel(PDO $pdo,array $t): array
{
    if (isset($t['tableau_manuel'])) { return json_decode($t['tableau_manuel'],true,512,JSON_THROW_ON_ERROR); }
    $q=$pdo->prepare("SELECT a.id AS adherent, a.prenom || ' ' || a.nom AS name, a.classement_fft AS rank FROM inscriptions_tournoi i JOIN adherents a ON a.id=i.adherent_id WHERE i.tournoi_id=? ORDER BY a.id");
    $q->execute([$t['id']]);
    return ['players'=>$q->fetchAll(PDO::FETCH_ASSOC),'games'=>[], 'revision'=>0];
}

// Les rencontres entre adhérents alimentent aussi leur espace membre.
function synchroniserRencontres(PDO $pdo,int $id,array &$etat,array $avant): void
{
    foreach ($avant['games'] as $i=>$ancien) {
        if (isset($ancien['db']) && !isset($etat['games'][$i])) {
            $pdo->prepare('DELETE FROM matchs WHERE tournoi_id=? AND id=?')->execute([$id,$ancien['db']]);
        }
    }
    foreach ($etat['games'] as $i=>&$m) {
        $membres=[];
        foreach ($m['slots'] as $place) {
            $joueur=inscritTableau($etat,$place);
            $membres[]=$etat['players'][$joueur]['adherent'] ?? null;
        }
        if (in_array(null,$membres,true)) {
            if (isset($m['db'])) {
                $pdo->prepare('DELETE FROM matchs WHERE tournoi_id=? AND id=?')->execute([$id,$m['db']]);
                unset($m['db']);
            }
            continue;
        }
        $gagnant=$etat['players'][$m['winner'] ?? -1]['adherent'] ?? null;
        $score=implode(' ',array_map(fn($s)=>implode('-',$s),$m['sets'] ?? []));
        $heure=isset($m['horaire']) ? str_replace('T',' ',$m['horaire']) : null;
        $args=[$membres[0],$membres[1],$gagnant,$score,$heure,$id];
        if (isset($m['db'])) {
            if (($avant['games'][$i] ?? []) === $m && !array_filter($m['slots'],fn($p)=>inscritTableau($avant,$p)!==inscritTableau($etat,$p))) { continue; }
            $pdo->prepare('UPDATE matchs SET joueur1_id=?, joueur2_id=?, vainqueur_id=?,score=?,prevu_le=? WHERE tournoi_id=? AND id=?')->execute([...$args,$m['db']]);
        } else {
            $q=$pdo->prepare('INSERT INTO matchs (joueur1_id,joueur2_id,vainqueur_id,score,prevu_le,tournoi_id,tour) VALUES(?,?,?,?,?,?,?) RETURNING id');
            $q->execute([...$args,'Match '.($i+1)]);
            $m['db']=(int)$q->fetchColumn();
        }
    }
    unset($m);
}

function gererManuel(PDO $pdo,array $t): void
{
    $id=(int)$t['id'];
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        $pg=$pdo->getAttribute(PDO::ATTR_DRIVER_NAME)==='pgsql';
        $pdo->exec($pg?'BEGIN':'BEGIN IMMEDIATE');
        try {
            if (!array_key_exists('tableau_manuel',$t)) {
                if ($pg) { $pdo->exec('ALTER TABLE tournois ADD COLUMN IF NOT EXISTS tableau_manuel TEXT'); }
                elseif (!array_key_exists('tableau_manuel',tourManuel($pdo,$id))) { $pdo->exec('ALTER TABLE tournois ADD COLUMN tableau_manuel TEXT'); }
            }
            if ($pg) { $pdo->prepare('SELECT id FROM tournois WHERE id=? FOR UPDATE')->execute([$id]); }
            $t=tourManuel($pdo,$id);
            if (!$t || $t['statut']==='Terminé') { throw new DomainException('Tournoi indisponible.'); }
            $etat=etatManuel($pdo,$t);
            if (($_POST['version'] ?? '') !== (string)$etat['revision']) { throw new DomainException('Un autre admin a modifié le tableau. Vérifiez la nouvelle version.'); }
            if (!isset($t['tableau_manuel']) && ($_POST['operation'] ?? '') !== 'ouvrir') { throw new DomainException('Ouvrez d’abord la composition.'); }
            $avant=$etat;
            $message=operationTableau($etat,$_POST);
            synchroniserRencontres($pdo,$id,$etat,$avant);
            $etat['revision']++;
            $statut=$_POST['operation']==='terminer'?'Terminé':'En cours';
            $pdo->prepare('UPDATE tournois SET tableau_manuel=?,statut=? WHERE id=?')->execute([json_encode($etat,JSON_THROW_ON_ERROR),$statut,$id]);
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            $message=$e instanceof DomainException?$e->getMessage():'Enregistrement impossible. Vérifiez les droits de la base Neon.';
            if (!($e instanceof DomainException)) { error_log('Tableau manuel : '.$e->getCode()); }
        }
        $_SESSION['message_tableau']=$message;
        header('Location: admin.php?vue=tournoi&id='.$id,true,303);
        return;
    }
    afficherManuel($pdo,$t,true);
}

function libellePlace(array $etat,string $place): string
{
    $i=inscritTableau($etat,$place);
    if ($i===null) { return 'Vainqueur du match '.(1+(int)substr($place,1)); }
    $p=$etat['players'][$i];
    return $p['name'].' · '.($p['rank'] ?: 'NC');
}

function afficherManuel(PDO $pdo,array $t,bool $admin): void
{
    $etat=etatManuel($pdo,$t);
    $ouvert=isset($t['tableau_manuel']);
    $edition=$admin && $t['statut']!=='Terminé';
    $libres=placesTableau($etat);
    $h=fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $champs=static function(string $op,?int $match=null) use($etat,$h){
        echo '<input type="hidden" name="csrf" value="'.$h($_SESSION['csrf']).'"><input type="hidden" name="version" value="'.$etat['revision'].'"><input type="hidden" name="operation" value="'.$h($op).'">';
        if ($match!==null) { echo '<input type="hidden" name="match" value="'.$match.'">'; }
    };
    $tours=[]; $niveaux=[]; $verrouilles=[];
    foreach ($etat['games'] as $i=>$m) {
        $niveau=1;
        foreach ($m['slots'] as $p) {
            if ($p[0]==='m') {
                $parent=(int)substr($p,1);
                $niveau=max($niveau,$niveaux[$parent]+1);
                if (isset($m['winner'])) { $verrouilles[$parent]=true; }
            }
        }
        $niveaux[$i]=$niveau;
        $tours[$niveau][]=$i;
    }
    afficherEntete($pdo);
    ?>
    <main class="container section-club">
    <a href="<?= $admin?'admin.php':'tournois.php' ?>">← <?= $admin?'Back-office':'Tournois' ?></a>
    <h1><?= $h($t['nom']) ?></h1><p><?= $h($t['statut']) ?> · <?= count($etat['players']) ?> inscrits</p>
    <?php if ($admin && isset($_SESSION['message_tableau'])): ?>
        <p role="status"><?= $h($_SESSION['message_tableau']) ?></p><?php unset($_SESSION['message_tableau']); ?>
    <?php endif; ?>
    <?php if ($edition && !$ouvert): ?>
    <form method="post"><?php $champs('ouvrir'); ?>
        <button class="btn-primary">Clore les inscriptions et composer le tableau</button>
    </form>
    <?php elseif ($edition): ?>
    <div class="tc-outils">
    <details><summary>Inscrits et ajout d’un joueur</summary>
    <ul><?php foreach ($etat['players'] as $p): ?><li><?= $h($p['name'].' · '.$p['rank']) ?></li><?php endforeach; ?></ul>
    <form method="post"><?php $champs('joueur'); ?><label>Nom du joueur <input name="nom" maxlength="70" required></label>
    <label>Classement FFT <input name="rang" list="rangs" value="NC" maxlength="30" required></label>
    <datalist id="rangs"><?php foreach (explode(' ','NC 40/2 40/1 40 30/5 30/4 30/3 30/2 30/1 30 15/5 15/4 15/3 15/2 15/1 15 5/6 4/6 3/6 2/6 1/6 0 -2/6 -4/6 -15') as $rang): ?><option><?= $rang ?></option><?php endforeach; ?>
    <?php foreach (['Top 100 messieurs','Top 60 messieurs','Top 60 dames','Top 40 dames'] as $rang): ?><option><?= $rang ?></option><?php endforeach; ?>
    <?php for ($n=1;$n<=100;$n++): ?><option>N° <?= $n ?></option><?php endfor; ?></datalist>
    <button class="btn-primary">Ajouter au tournoi</button></form></details>
    <?php if (count($libres)>=2): ?>
    <form method="post"><?php $champs('creer'); ?>
    <?php foreach (['premier','second'] as $k): ?><label><?= $k==='premier'?'Première place':'Deuxième place' ?><select name="<?= $k ?>" required><option value="">Choisir</option>
    <?php foreach (array_keys($libres) as $p): ?><option value="<?= $p ?>"><?= $h(libellePlace($etat,$p)) ?></option><?php endforeach; ?></select></label><?php endforeach; ?>
    <button class="btn-primary">Créer le match</button></form>
    <?php elseif (count($libres)===1 && array_key_first($libres)[0]==='m' && inscritTableau($etat,array_key_first($libres))!==null): ?>
    <form method="post"><?php $champs('terminer'); ?><button class="btn-primary">Terminer le tournoi</button></form>
    <?php endif; ?></div>
    <?php endif; ?>
    <?php if (!$tours): ?><p>Aucune rencontre programmée.</p><?php endif; ?>
    <div class="tc-scroll" tabindex="0" aria-label="Tableau des rencontres"><div class="tc-board">
    <?php foreach ($tours as $n=>$ids): ?><section><h2>Tour <?= $n ?></h2><div class="tc-round">
    <?php foreach ($ids as $i): $m=$etat['games'][$i]; ?>
    <article id="tc-match-<?= $i ?>"><strong>Match <?= $i+1 ?></strong>
    <?php foreach ($m['slots'] as $j=>$p): $gagne=isset($m['winner']) && inscritTableau($etat,$p)===$m['winner']; ?>
    <div class="tc-joueur <?= $gagne?'tc-gagne':'' ?>" <?= $p[0]==='m'?'data-source="'.(int)substr($p,1).'"':'' ?>>
    <span><?= $gagne?'✓ ':'' ?><?= $h(libellePlace($etat,$p)) ?></span>
    <?php foreach ($m['sets'] ?? [] as $set): ?><b><?= (int)$set[$j] ?></b><?php endforeach; ?></div>
    <?php endforeach; ?>
    <?php if (isset($m['horaire'])): ?><small><?= $h(date('d/m/Y à H:i',strtotime($m['horaire']))) ?></small><?php endif; ?>
    <?php if ($edition): ?>
    <?php if (!isset($verrouilles[$i]) && inscritTableau($etat,$m['slots'][0])!==null && inscritTableau($etat,$m['slots'][1])!==null): ?>
    <details><summary><?= isset($m['winner'])?'Corriger le score':'Saisir le score' ?></summary>
    <form method="post"><?php $champs('score',$i); ?><label>Sets dans l’ordre des joueurs<input name="score" placeholder="6-4 3-6 10-8" required maxlength="80" value="<?= $h(implode(' ',array_map(fn($s)=>implode('-',$s),$m['sets'] ?? []))) ?>"></label><button>Valider le score</button></form></details>
    <?php endif; ?>
    <?php if (!isset($m['winner'])): ?><details><summary>Organisation</summary><form method="post"><?php $champs('horaire',$i); ?><label>Horaire<input type="datetime-local" name="horaire" value="<?= $h($m['horaire'] ?? '') ?>" required></label><button>Programmer</button></form>
    <?php if (isset($libres['m'.$i])): ?><form method="post"><?php $champs('retirer',$i); ?><button>Retirer ce match</button></form><?php endif; ?></details><?php endif; ?>
    <?php endif; ?></article><?php endforeach; ?></div></section><?php endforeach; ?></div></div>
    </main>
    <style>
    .tc-scroll{overflow:auto}.tc-board{display:flex;position:relative;width:max-content;min-width:100%;gap:44px;padding:12px 0}.tc-board section{width:270px;display:flex;flex-direction:column;z-index:1}.tc-round{display:flex;flex-direction:column;gap:14px;justify-content:space-around;flex:1}.tc-board article,.tc-outils{padding:16px;border:1px solid #ced8cc;border-radius:12px;background:white}.tc-outils{margin:18px 0}.tc-outils form,.tc-board form{display:flex;align-items:end;flex-wrap:wrap;gap:10px;margin:12px 0}.tc-board input,.tc-outils select{max-width:100%}.tc-board label,.tc-outils label{display:grid}.tc-joueur{display:flex;align-items:center;gap:8px;padding:8px 4px;border-bottom:1px solid #e1e9df}.tc-joueur span{flex:1}.tc-gagne{background:#e2f1bd}.tc-board summary,.tc-outils summary{cursor:pointer;padding:7px 0}.tc-board svg{position:absolute;inset:0;pointer-events:none}
    </style>
    <script defer src="/tableau-liens.js"></script>
    <?php afficherPied();
}
