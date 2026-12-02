import { randomInt } from 'node:crypto';
import { db } from './db.js';
import { admin, id, member, notice, send, text, today, validDate } from './app.js';
import { cards, date, field, form, h, link, section } from './views.js';

const rounds = ['1/32', '1/16', '1/8', '1/4', 'Demie', 'Finale'];
const open = 'Inscriptions ouvertes';
const active = 'En cours';
const done = 'Terminé';
const hidden = (name, value) => `<input type="hidden" name="${name}" value="${h(value)}">`;
const select = (name, label, options) => `<label>${label} <select name="${name}">${options.map(([value, name]) =>
  `<option value="${h(value)}">${h(name)}</option>`).join('')}</select></label>`;
const player = (prenom, nom) => [prenom, nom].filter(Boolean).join(' ');
const matchInfo = (m) => `<strong>${h(m.tour)}</strong> · ${h(m.premier)} – ${h(m.second ?? 'Exempt')}
  ${m.prevu_le ? `<br>Prévu le ${h(m.prevu_le.replace('T', ' '))}` : ''}
  ${m.gagnant ? `<br>Vainqueur : ${h(m.gagnant)}` : ''} ${h(m.score)}`;
const matchSql = `SELECT m.*,t.nom AS tournoi,a.prenom AS premier,b.prenom AS second,g.prenom AS gagnant
  FROM matchs m JOIN tournois t ON t.id=m.tournoi_id JOIN adherents a ON a.id=m.joueur1_id
  LEFT JOIN adherents b ON b.id=m.joueur2_id LEFT JOIN adherents g ON g.id=m.vainqueur_id`;
const list = (items) => items.length ? `<ul>${items.map((item) => `<li>${item}</li>`).join('')}</ul>` : '<p>Aucun élément pour le moment.</p>';

export function tournamentRoutes(app) {
  app.get('/tournois', async (req, res) => {
    const { rows } = await db.query('SELECT * FROM tournois ORDER BY id DESC');
    send(req, res, section('Tournois du club', rows.length ? cards(rows.map((t) => `<div id="tournoi-${t.id}">
      <p class="meta-actualite"><span>${h(t.statut)}</span></p><h2>${h(t.nom)}</h2>
      <p>Saison ${h(t.saison)} ${t.date_tournoi ? ' · ' + date(t.date_tournoi) : ''}</p>
      ${t.fin_inscriptions ? `<p>Fin des inscriptions le ${date(t.fin_inscriptions)}</p>` : ''}
      ${t.statut === open && (!t.fin_inscriptions || t.fin_inscriptions >= today())
        ? req.user ? form(req, '/tournois/' + t.id + '/inscription', '', 'M’inscrire') : link('/connexion', 'Se connecter pour s’inscrire') : ''}
      <p>${link('/tournois/' + t.id + '/resultats', 'Tableau et résultats')}</p></div>`)) : '<p>Aucun tournoi pour le moment.</p>'));
  });

  app.post('/tournois/:id/inscription', member, async (req, res) => {
    const tournoi = id(req.params.id);
    // Le verrou du tournoi sérialise l’inscription et la fermeture du tableau.
    const result = await db.query(`WITH ouvert AS (
      SELECT id FROM tournois WHERE id=$1 AND statut=$2 AND (fin_inscriptions IS NULL OR fin_inscriptions >= $3) FOR UPDATE
      ) INSERT INTO inscriptions_tournoi (tournoi_id,adherent_id) SELECT id,$4 FROM ouvert
      ON CONFLICT (tournoi_id,adherent_id) DO NOTHING`, [tournoi, open, today(), req.user.id]);
    return result.rowCount ? res.redirect(303, '/mes-tournois') : notice(req, res, 'Tournoi fermé ou inscription déjà enregistrée.', 409);
  });

  app.get('/tournois/:id/resultats', async (req, res) => {
    const tournoi = id(req.params.id);
    const { rows: [t] } = await db.query('SELECT nom FROM tournois WHERE id=$1', [tournoi]);
    if (!t) return notice(req, res, 'Tournoi introuvable', 404);
    const { rows } = await db.query(matchSql + ' WHERE m.tournoi_id=$1 ORDER BY m.id', [tournoi]);
    send(req, res, section(t.nom, `<h2>Tableau et résultats</h2>${list(rows.map(matchInfo))}`));
  });

  app.get('/calendrier', async (req, res) => {
    const { rows } = await db.query(`SELECT id,nom,date_tournoi AS jour,'Tournoi' AS type FROM tournois WHERE date_tournoi >= $1
      UNION ALL SELECT id,nom,fin_inscriptions,'Fin des inscriptions' FROM tournois WHERE fin_inscriptions >= $1
      ORDER BY jour,id`, [today()]);
    send(req, res, section('Calendrier', list(rows.map((t) => `${date(t.jour)} · ${h(t.type)} · ${link('/tournois#tournoi-' + t.id, t.nom)}`))));
  });

  app.get('/mes-tournois', member, async (req, res) => {
    const [entries, matches] = await Promise.all([
      db.query(`SELECT t.* FROM tournois t JOIN inscriptions_tournoi i ON i.tournoi_id=t.id WHERE i.adherent_id=$1 ORDER BY t.id DESC`, [req.user.id]),
      db.query(matchSql + ' WHERE $1 IN (m.joueur1_id,m.joueur2_id) ORDER BY m.prevu_le NULLS LAST,m.id', [req.user.id])
    ]);
    send(req, res, section('Mes tournois', `<h2>Mes inscriptions</h2>${list(entries.rows.map((t) =>
      `${link('/tournois#tournoi-' + t.id, t.nom)} · ${h(t.statut)}`))}<h2>Mes matchs</h2>
      ${list(matches.rows.map((m) => `${h(m.tournoi)} · ${matchInfo(m)}`))}`));
  });
}

export function adminRoutes(app) {
  app.use('/admin', admin);
  app.get('/admin', async (req, res) => {
    const [people, tournaments, reservations] = await Promise.all([
      db.query('SELECT id,prenom,nom,email,role FROM adherents ORDER BY nom,prenom'),
      db.query('SELECT * FROM tournois ORDER BY id DESC'),
      db.query(`SELECT r.*,a.prenom,a.nom FROM reservations r JOIN adherents a ON a.id=r.adherent_id
        ORDER BY r.date_resa DESC,r.heure_debut DESC LIMIT 10`)
    ]);
    send(req, res, section('Administration du club', `
      <section class="carte-actualite"><h2>Publier une actualité</h2>
      ${form(req, '/admin/actualites', field('titre', 'Titre', 'text', 'required maxlength="200"') +
        '<label>Contenu <textarea name="contenu" rows="6" required maxlength="12000"></textarea></label>', 'Publier l’actualité')}</section>
      <section class="carte-actualite"><h2>Créer un tournoi</h2>
      ${form(req, '/admin/tournois', field('nom', 'Nom du tournoi', 'text', 'required maxlength="150"') +
        field('saison', 'Saison', 'text', `required maxlength="30" value="${today().slice(0, 4)}"`) +
        field('date_tournoi', 'Date du tournoi', 'date') + field('fin_inscriptions', 'Fin des inscriptions', 'date'), 'Créer le tournoi')}
      <h3>Tournois</h3>${list(tournaments.rows.map((t) => `${link('/admin/tournois/' + t.id, t.nom)} · ${h(t.statut)}`))}</section>
      <section class="carte-actualite" id="gestion-acces"><h2>Gestion des accès</h2>
      ${list(people.rows.map((u) => `${h(player(u.prenom,u.nom))} · ${h(u.email)} · ${h(u.role)}
        ${u.id === req.user.id ? '' : form(req, '/admin/roles', hidden('adherent', u.id) +
          hidden('role', u.role === 'Admin' ? 'Joueur' : 'Admin'), u.role === 'Admin' ? 'Retirer les droits admin' : 'Rendre administrateur')}`))}</section>
      <section class="carte-actualite"><h2>Dernières réservations</h2>${list(reservations.rows.map((r) =>
        `${h(player(r.prenom,r.nom))} · Court ${r.court_id} · ${date(r.date_resa)} à ${h(r.heure_debut)}`))}</section>`));
  });

  app.post('/admin/roles', async (req, res) => {
    const target = id(req.body.adherent);
    const role = req.body.role;
    if (!target || target === req.user.id || !['Admin', 'Joueur'].includes(role)) return notice(req, res, 'Changement de rôle invalide');
    await db.query(`UPDATE adherents AS cible SET role=$1 FROM adherents AS auteur
      WHERE cible.id=$2 AND auteur.id=$3 AND auteur.role='Admin' AND cible.id<>auteur.id`, [role, target, req.user.id]);
    res.redirect(303, '/admin#gestion-acces');
  });

  app.post('/admin/actualites', async (req, res) => {
    const titre = text(req.body.titre, 200);
    const contenu = text(req.body.contenu, 12000);
    if (!titre || !contenu) return notice(req, res, 'Renseigne le titre et le contenu.');
    const { rows: [article] } = await db.query("INSERT INTO actualites (titre,categorie,date_publication,contenu) VALUES ($1,'Vie du club',$2,$3) RETURNING id",
      [titre, today(), contenu]);
    res.redirect(303, '/actualites/' + article.id);
  });

  app.post('/admin/tournois', async (req, res) => {
    const nom = text(req.body.nom, 150);
    const saison = text(req.body.saison, 30);
    const jour = req.body.date_tournoi || null;
    const fin = req.body.fin_inscriptions || null;
    if (!nom || !saison || (jour && (!validDate(jour) || jour < today())) ||
      (fin && (!validDate(fin) || fin < today() || (jour && fin > jour)))) return notice(req, res, 'Vérifie le nom, la saison et les dates du tournoi.');
    const { rows: [t] } = await db.query('INSERT INTO tournois (nom,saison,statut,date_tournoi,fin_inscriptions) VALUES ($1,$2,$3,$4,$5) RETURNING id',
      [nom, saison, open, jour, fin]);
    res.redirect(303, '/admin/tournois/' + t.id);
  });

  app.get('/admin/tournois/:id', async (req, res) => {
    const tournoi = id(req.params.id);
    const url = '/admin/tournois/' + tournoi;
    const [tournament, entries, matches] = await Promise.all([
      db.query('SELECT * FROM tournois WHERE id=$1', [tournoi]),
      db.query(`SELECT a.id,a.prenom,a.nom FROM adherents a JOIN inscriptions_tournoi i ON i.adherent_id=a.id WHERE tournoi_id=$1 ORDER BY a.nom`, [tournoi]),
      db.query(matchSql + ' WHERE m.tournoi_id=$1 ORDER BY m.id', [tournoi])
    ]);
    const t = tournament.rows[0];
    if (!t) return notice(req, res, 'Tournoi introuvable', 404);
    const options = entries.rows.map((a) => [a.id, player(a.prenom,a.nom)]);
    send(req, res, section(t.nom, `<p>${h(t.statut)} · Saison ${h(t.saison)}</p><h2>Inscrits (${entries.rowCount})</h2>${list(options.map(([, n]) => h(n)))}
      ${t.statut === open ? form(req, url + '/fermer', '', 'Fermer les inscriptions') : ''}
      ${t.statut !== done && !matches.rowCount && entries.rowCount >= 2 ? form(req, url + '/generer', '', 'Générer le premier tour') : ''}
      ${t.statut === active ? form(req, url + '/terminer', '', 'Terminer le tournoi') : ''}
      ${t.statut === active && options.length ? `<h2>Ajouter un match</h2>${form(req, url + '/match',
        select('tour', 'Tour', rounds.map((r) => [r,r])) + select('joueur1', 'Joueur 1', options) +
        select('joueur2', 'Joueur 2', [['', 'Exempt'], ...options]), 'Ajouter')}` : ''}
      <h2>Tableau</h2>${list(matches.rows.map((m) => matchInfo(m) + (t.statut === active ? form(req, url + '/horaire', hidden('match', m.id) +
        field('prevu_le', 'Horaire', 'datetime-local', `required value="${h((m.prevu_le ?? '').replace(' ', 'T'))}"`), 'Programmer') +
        (m.joueur2_id ? form(req, url + '/score', hidden('match', m.id) + select('vainqueur', 'Vainqueur', [[m.joueur1_id,m.premier],[m.joueur2_id,m.second]]) +
        field('score', 'Score', 'text', `required maxlength="50" value="${h(m.score)}"`), 'Enregistrer le score') : '') : '')))}`));
  });

  app.post('/admin/tournois/:id/:action', async (req, res) => {
    const tournoi = id(req.params.id);
    const client = await db.connect();
    let committed = false;
    try {
      await client.query('BEGIN');
      const { rows: [t] } = await client.query('SELECT statut FROM tournois WHERE id=$1 FOR UPDATE', [tournoi]);
      if (!t) return notice(req, res, 'Tournoi introuvable', 404);
      const result = await changeTournament(client, req, tournoi, t.statut);
      if (!result) return notice(req, res, 'Cette action est impossible avec l’état actuel du tournoi.', 409);
      await client.query('COMMIT');
      committed = true;
      return res.redirect(303, '/admin/tournois/' + tournoi);
    } finally {
      try {
        if (!committed) await client.query('ROLLBACK');
      } finally {
        client.release();
      }
    }
  });
}

async function changeTournament(client, req, tournoi, status) {
  const action = req.params.action;
  if (action === 'fermer' && status === open) return client.query('UPDATE tournois SET statut=$1 WHERE id=$2', [active, tournoi]);
  if (action === 'generer' && [open, active].includes(status)) {
    const existing = await client.query('SELECT 1 FROM matchs WHERE tournoi_id=$1 LIMIT 1', [tournoi]);
    const { rows } = await client.query('SELECT adherent_id FROM inscriptions_tournoi WHERE tournoi_id=$1', [tournoi]);
    const ids = rows.map((r) => r.adherent_id);
    if (existing.rowCount || ids.length < 2 || ids.length > 64) return false;
    for (let index = ids.length - 1; index > 0; index--) {
      const other = randomInt(index + 1);
      [ids[index], ids[other]] = [ids[other], ids[index]];
    }
    const size = 2 ** Math.ceil(Math.log2(ids.length));
    const round = rounds[rounds.length - Math.log2(size)];
    const byes = size - ids.length;
    for (let i = 0; i < size / 2; i++) {
      const first = ids[i];
      const second = i < byes ? null : ids[size / 2 + i - byes];
      await client.query('INSERT INTO matchs (tournoi_id,tour,joueur1_id,joueur2_id,vainqueur_id) VALUES ($1,$2,$3,$4,$5)',
        [tournoi, round, first, second, second === null ? first : null]);
    }
    return client.query('UPDATE tournois SET statut=$1 WHERE id=$2', [active, tournoi]);
  }
  if (status !== active) return false;
  const match = id(req.body.match);
  if (action === 'terminer') return (await client.query(`UPDATE tournois SET statut=$1 WHERE id=$2
    AND EXISTS (SELECT 1 FROM matchs WHERE tournoi_id=$2 AND tour='Finale' AND vainqueur_id IS NOT NULL AND joueur2_id IS NOT NULL)
    AND NOT EXISTS (SELECT 1 FROM matchs WHERE tournoi_id=$2 AND vainqueur_id IS NULL)`, [done, tournoi])).rowCount;
  if (action === 'match') {
    const { tour } = req.body;
    const first = id(req.body.joueur1);
    const second = id(req.body.joueur2);
    if (!rounds.includes(tour) || !first || first === second) return false;
    const players = await client.query('SELECT adherent_id FROM inscriptions_tournoi WHERE tournoi_id=$1 AND adherent_id IN ($2,$3)', [tournoi, first, second]);
    if (players.rowCount !== (second ? 2 : 1)) return false;
    return client.query('INSERT INTO matchs (tournoi_id,tour,joueur1_id,joueur2_id,vainqueur_id) VALUES ($1,$2,$3,$4,$5)',
      [tournoi, tour, first, second || null, second ? null : first]);
  }
  if (action === 'score') {
    const winner = id(req.body.vainqueur);
    const score = text(req.body.score, 50);
    return score && (await client.query(`UPDATE matchs SET score=$1,vainqueur_id=$2 WHERE id=$3 AND tournoi_id=$4
      AND joueur2_id IS NOT NULL AND $2 IN (joueur1_id,joueur2_id)`, [score, winner, match, tournoi])).rowCount;
  }
  if (action === 'horaire') {
    const slot = text(req.body.prevu_le, 16);
    return /^\d{4}-\d{2}-\d{2}T(?:[01]\d|2[0-3]):[0-5]\d$/.test(slot) && validDate(slot.slice(0, 10)) &&
      (await client.query('UPDATE matchs SET prevu_le=$1 WHERE id=$2 AND tournoi_id=$3', [slot, match, tournoi])).rowCount;
  }
  return false;
}
