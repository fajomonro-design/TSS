import express from 'express';
import bcrypt from 'bcryptjs';
import { createHash, randomBytes, timingSafeEqual } from 'node:crypto';
import { fileURLToPath } from 'node:url';
import { db } from './db.js';
import { adminRoutes, tournamentRoutes } from './tournois.js';
import { articles, articlePage, cards, date, external, field, form, h, link, page, section } from './views.js';

const app = express();
app.disable('x-powered-by');
app.use(express.static(fileURLToPath(new URL('./public', import.meta.url))));
app.use(express.urlencoded({ extended: false, limit: '32kb' }));
const token = () => randomBytes(32).toString('hex');
const hash = (value) => createHash('sha256').update(value).digest('hex');
const cookie = (req, name) => req.headers.cookie?.match(new RegExp(`(?:^|; *)${name}=([a-f0-9]{64})(?=;|$)`))?.[1];
const options = { httpOnly: true, secure: process.env.NODE_ENV === 'production' || !!process.env.VERCEL, sameSite: 'lax', path: '/' };
export const today = () => new Intl.DateTimeFormat('sv-SE', { timeZone: 'Europe/Paris' }).format(new Date());
export const validDate = (str) => typeof str === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(str) &&
  Number.isFinite(Date.parse(str)) && new Date(str).toISOString().slice(0, 10) === str;
export const text = (value, max) => typeof value === 'string' && value.trim().length <= max ? value.trim() : '';
export const id = (value) => /^\d{1,10}$/.test(value ?? '') && Number(value) <= 2147483647 ? Number(value) : 0;
export const send = (req, res, body, status = 200) => res.status(status).send(page(req, body));
export const notice = (req, res, message, status = 400) => send(req, res, section(message, link('/', 'Retour à l’accueil')), status);
export const member = (req, res, next) => req.user ? next() : res.redirect('/connexion');
export const admin = (req, res, next) => req.user?.role === 'Admin' ? next() : notice(req, res, 'Accès réservé à l’administration', 403);

app.use(async (req, res, next) => {
  res.set('Cache-Control', 'private, no-store');
  res.set('X-Content-Type-Options', 'nosniff');
  res.set('Referrer-Policy', 'same-origin');
  if (!process.env.DATABASE_URL) return notice(req, res, 'Base de données à configurer', 503);
  req.sessionToken = cookie(req, 'tennis_session');
  if (req.sessionToken) {
    const { rows } = await db.query(`SELECT a.id,a.nom,a.prenom,a.email,a.role,a.classement_fft,a.points
      FROM sessions s JOIN adherents a ON a.id=s.adherent_id WHERE s.cle=$1 AND s.expire_le>CURRENT_TIMESTAMP`, [hash(req.sessionToken)]);
    req.user = rows[0];
  }
  const supplied = cookie(req, 'tennis_csrf');
  req.csrf = supplied ?? token();
  if (req.method === 'POST') {
    const value = req.body?.csrf;
    if (!supplied || typeof value !== 'string' || !/^[a-f0-9]{64}$/.test(value) ||
        !timingSafeEqual(Buffer.from(value), Buffer.from(supplied))) return notice(req, res, 'Formulaire expiré. Recharge la page.', 403);
  }
  if (!supplied) res.cookie('tennis_csrf', req.csrf, options);
  next();
});

async function session(req, res, userId) {
  if (req.sessionToken) await db.query('DELETE FROM sessions WHERE cle=$1', [hash(req.sessionToken)]);
  await db.query('DELETE FROM sessions WHERE expire_le<=CURRENT_TIMESTAMP');
  const key = token();
  await db.query("INSERT INTO sessions VALUES ($1,$2,CURRENT_TIMESTAMP + INTERVAL '7 days')", [hash(key), userId]);
  res.cookie('tennis_session', key, { ...options, maxAge: 604800000 });
  res.cookie('tennis_csrf', token(), options);
}

app.get('/', async (req, res) => {
  const [news, tournaments] = await Promise.all([
    db.query('SELECT * FROM actualites ORDER BY date_publication DESC,id DESC LIMIT 3'),
    db.query("SELECT * FROM tournois WHERE statut='Inscriptions ouvertes' AND (fin_inscriptions IS NULL OR fin_inscriptions >= $1) ORDER BY id DESC", [today()])
  ]);
  send(req, res, `<main><section class="hero-club"><div class="container"><p class="surtitre">Tennis club de Saint-Soupplets</p>
  <h1>Le tennis<br>près de chez vous.</h1><p>Réservez votre court, retrouvez les tournois et suivez les évolutions du tennis.</p>
  <div class="actions-adhesion">${link('/reservation', 'Réserver un court', 'bouton-accent')}
  ${link(req.user ? '/profil' : '/rejoindre', req.user ? 'Mon profil' : 'Rejoindre le club', 'bouton-contour')}</div></div></section>
  ${tournaments.rowCount ? `<section class="container section-club" id="important"><h2>À ne pas manquer</h2>
  ${cards(tournaments.rows.map((t) => `<p class="meta-actualite"><span>Inscriptions ouvertes</span></p>
  <h3>${link('/tournois#tournoi-' + t.id, t.nom)}</h3><p>Saison ${h(t.saison)}</p>`))}</section>` : ''}
  <section class="container section-club"><div class="section-entete"><h2>Actualités du club</h2>
  ${link('/actualites', 'Toutes les actualités →')}</div>${articles(news.rows)}</section>
  <section class="container section-club section-tournois"><div><h2>Tournois du club</h2><p>Consultez les prochaines épreuves et inscrivez-vous depuis votre compte.</p></div>
  ${link('/tournois', 'Voir les tournois', 'btn-primary')}</section></main>`);
});
app.get('/actualites', async (req, res) => {
  const veille = req.query.rubrique === 'veille';
  const { rows } = await db.query('SELECT * FROM actualites' + (veille ? ' WHERE categorie=$1' : '') + ' ORDER BY date_publication DESC,id DESC',
    veille ? ['Veille technologique'] : []);
  send(req, res, section(veille ? 'Veille technologique' : 'Actualités', `<p>${link('/actualites', 'Toutes les actualités')} ·
  ${link('/actualites?rubrique=veille', 'Veille technologique')}</p>${articles(rows)}`));
});
app.get('/actualites/:id', async (req, res) => {
  const { rows: [article] } = await db.query('SELECT * FROM actualites WHERE id=$1', [id(req.params.id)]);
  return article ? send(req, res, articlePage(article)) : notice(req, res, 'Article introuvable', 404);
});
app.get('/rejoindre', (req, res) => send(req, res, section('Rejoindre le club',
  `<p>Crée ton compte pour accéder à ton espace et t’inscrire aux tournois.</p>
   <div class="actions-adhesion">${link('/inscription', 'Créer un compte', 'btn-primary')}${link('/connexion', 'Se connecter')}</div>`)));

function accountForm(req, register, message = '') {
  return section(register ? 'Créer un compte' : 'Connexion', `<div class="carte-actualite">
  ${message ? `<p role="alert">${h(message)}</p>` : ''}${form(req, register ? '/inscription' : '/connexion',
  (register ? field('prenom', 'Prénom', 'text', 'required maxlength="100"') + field('nom', 'Nom', 'text', 'required maxlength="100"') : '') +
  field('email', 'Adresse email', 'email', 'required maxlength="254"') +
  field('password', 'Mot de passe', 'password', register ? 'required minlength="10" autocomplete="new-password"' : 'required autocomplete="current-password"'),
  register ? 'Créer mon compte' : 'Se connecter')}
  <p>${link(register ? '/connexion' : '/inscription', register ? 'Déjà inscrit ?' : 'Créer un compte')}</p></div>`);
}
for (const [path, register] of [['/connexion', false], ['/inscription', true]]) {
  app.get(path, (req, res) => req.user ? res.redirect('/profil') : send(req, res, accountForm(req, register)));
  app.post(path, async (req, res) => {
    const email = text(req.body.email, 254).toLowerCase();
    const password = typeof req.body.password === 'string' ? req.body.password : '';
    const invalid = (message) => send(req, res, accountForm(req, register, message), 400);
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || !password ||
        Buffer.byteLength(password) > 72 || password.includes('\0')) return invalid('Vérifie ton adresse email et ton mot de passe.');
    const key = hash(path + ':' + (req.headers['x-vercel-forwarded-for'] ?? req.socket.remoteAddress) + ':' + email);
    await db.query('DELETE FROM tentatives WHERE expire_le<=CURRENT_TIMESTAMP');
    const { rows: [attempt] } = await db.query(`INSERT INTO tentatives VALUES ($1,1,CURRENT_TIMESTAMP + INTERVAL '15 minutes')
      ON CONFLICT(cle) DO UPDATE SET nombre=tentatives.nombre+1 RETURNING nombre`, [key]);
    if (attempt.nombre > 10) return notice(req, res, 'Trop de tentatives. Réessaie dans quelques minutes.', 429);
    if (register) {
      const prenom = text(req.body.prenom, 100);
      const nom = text(req.body.nom, 100);
      if (!prenom || !nom || password.length < 10) return invalid('Renseigne ton nom, ton prénom et un mot de passe d’au moins 10 caractères.');
      const { rows: [user] } = await db.query(`INSERT INTO adherents (nom,prenom,email,password)
        VALUES ($1,$2,$3,$4) ON CONFLICT(email) DO NOTHING RETURNING id`, [nom, prenom, email, await bcrypt.hash(password, 12)]);
      if (!user) return invalid('Inscription impossible avec cette adresse.');
      await session(req, res, user.id);
      return res.redirect(303, '/profil');
    }
    const { rows: [user] } = await db.query('SELECT id,password,role FROM adherents WHERE email=$1', [email]);
    const digest = user?.password.replace(/^\$2y\$/, '$2b$') ?? '$2b$12$4yaQOgtBw4V0cOcbukf1C.NIIguRuX/qtIkU3IWhnVrUIKxC6ukjW';
    if (!(await bcrypt.compare(password, digest)) || !user) return invalid('Adresse email ou mot de passe incorrect.');
    await session(req, res, user.id);
    res.redirect(303, user.role === 'Admin' ? '/admin' : '/profil');
  });
}
app.post('/deconnexion', async (req, res) => {
  if (req.sessionToken) await db.query('DELETE FROM sessions WHERE cle=$1', [hash(req.sessionToken)]);
  res.clearCookie('tennis_session', options);
  res.redirect(303, '/');
});
app.get('/profil', member, async (req, res) => {
  const user = req.user;
  const { rows } = await db.query('SELECT * FROM reservations WHERE adherent_id=$1 ORDER BY date_resa DESC,heure_debut DESC', [user.id]);
  send(req, res, section('Mon profil', `<p>${h(user.prenom)} ${h(user.nom)} · ${h(user.email)}</p>
  <p>Classement FFT ${h(user.classement_fft)} · ${h(user.points)} points</p>
  <h2>Mes réservations</h2>${rows.length ? `<ul>${rows.map((r) => `<li>Court ${r.court_id} · ${date(r.date_resa)} · ${h(r.heure_debut)} à ${h(r.heure_fin)}</li>`).join('')}</ul>` : '<p>Aucune réservation.</p>'}
  ${link('/mes-tournois', 'Mes tournois')}`));
});
const hours = ['09:00', '10:00', '11:00', '14:00', '15:00', '16:00', '17:00'];
app.get('/reservation', member, (req, res) => {
  const url = external(process.env.LIEN_RESERVATION);
  send(req, res, section('Réserver un court', url ? link(url, 'Ouvrir les réservations du club', 'btn-primary') : `
  ${req.query.etat === 'ok' ? '<p role="status">Réservation confirmée.</p>' : ''}
  ${form(req, '/reservation', '<label>Court <select name="court"><option>1</option><option>2</option></select></label>' +
  field('jour', 'Date', 'date', `required min="${today()}"`) +
  `<label>Heure <select name="heure">${hours.map((hour) => `<option>${hour}</option>`).join('')}</select></label>`, 'Réserver')}`));
});
app.post('/reservation', member, async (req, res) => {
  if (external(process.env.LIEN_RESERVATION)) return res.redirect(303, '/reservation');
  const { court, jour, heure } = req.body;
  const local = new Intl.DateTimeFormat('fr-FR', { timeZone: 'Europe/Paris', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(new Date());
  if (!['1', '2'].includes(court) || !validDate(jour) || !hours.includes(heure) ||
      jour < today() || (jour === today() && heure <= local)) return notice(req, res, 'Choisis un créneau à venir.');
  const fin = String(Number(heure.slice(0, 2)) + 1).padStart(2, '0') + ':00';
  const result = await db.query(`INSERT INTO reservations (adherent_id,court_id,date_resa,heure_debut,heure_fin)
    VALUES ($1,$2,$3,$4,$5) ON CONFLICT (court_id,date_resa,heure_debut) DO NOTHING`, [req.user.id, court, jour, heure, fin]);
  return result.rowCount ? res.redirect(303, '/reservation?etat=ok') : notice(req, res, 'Ce créneau est déjà réservé.', 409);
});

tournamentRoutes(app);
adminRoutes(app);
app.use((req, res) => notice(req, res, 'Page introuvable', 404));
app.use((error, req, res, next) => {
  console.error(error.code ?? error.message);
  if (res.headersSent) return next(error);
  if (error.status === 413) return notice(req, res, 'Formulaire trop volumineux', 413);
  notice(req, res, 'Service temporairement indisponible', 500);
});

if (!process.env.VERCEL && process.argv[1] === fileURLToPath(import.meta.url)) {
  app.listen(process.env.PORT ?? 3000, () => console.log('Site démarré.'));
}
export default app;
