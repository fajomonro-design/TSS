export const h = (value) => String(value ?? '').replace(/[&<>"']/g, (char) =>
  ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[char]);
export const link = (url, label, css = '') => `<a class="${h(css)}" href="${h(url)}">${h(label)}</a>`;
export const field = (name, label, type = 'text', options = '') =>
  `<label class="form-group">${h(label)}<input name="${name}" type="${type}" ${options}></label>`;
export const button = (label) => `<button class="btn-primary" type="submit">${h(label)}</button>`;
export const form = (req, action, fields, label) =>
  `<form action="${action}" method="post"><input type="hidden" name="csrf" value="${h(req.csrf)}">${fields}${button(label)}</form>`;
export const section = (title, body) => `<main class="container section-club"><h1>${h(title)}</h1>${body}</main>`;
export const cards = (items) => `<div class="cartes-actualites">${items.map((item) => `<article class="carte-actualite">${item}</article>`).join('')}</div>`;
export const date = (value) => /^\d{4}-\d{2}-\d{2}$/.test(value ?? '') ? value.split('-').reverse().join('/') : h(value);
export const external = (value) => /^https:\/\/[^\s]+$/i.test(value ?? '') ? value : '';
const image = (value) => /^images\/[a-z\d-]+\.webp$/.test(value ?? '') ? `<img class="photo-actualite" src="/${value}" alt="" loading="lazy">` : '';
export const articles = (rows) => rows.length ? cards(rows.map((article) => `${image(article.image_url)}
  <p class="meta-actualite"><span>${h(article.categorie)}</span> <time>${date(article.date_publication)}</time></p>
  <h3>${link('/actualites/' + article.id, article.titre)}</h3>`)) : '<p>Aucun article publié pour le moment.</p>';
export const articlePage = (article) => section(article.titre, `${image(article.image_url)}
  <p>${date(article.date_publication)} · ${h(article.categorie)}</p>
  <div style="white-space:pre-wrap">${h(article.contenu)}</div>
  ${external(article.source_url) ? `<p>${link(article.source_url, 'Lire la source')}</p>` : ''}`);
export function page(req, body) {
  const nav = [['/', 'Accueil'], ['/actualites', 'Actualités'], ['/tournois', 'Tournois'], ['/calendrier', 'Calendrier']];
  if (req.user) nav.push(['/profil', 'Mon profil'], ['/mes-tournois', 'Mes tournois'], ['/reservation', 'Réserver']);
  if (req.user?.role === 'Admin') nav.push(['/admin', 'Back-office']);
  if (!req.user) nav.push(['/rejoindre', 'Rejoindre le club'], ['/connexion', 'Connexion']);
  return `<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Tennis Club de Saint-Soupplets</title><link rel="stylesheet" href="/style.css"></head><body>
  <header class="entete-club"><div class="container barre-club"><a class="marque-club" href="/">
  <img src="/Tennis.png" alt="" width="52" height="52"><span>Tennis Club<br>Saint-Soupplets</span></a>
  <nav aria-label="Navigation principale">${nav.map(([url, label]) => link(url, label)).join('')}
  ${req.user ? form(req, '/deconnexion', '', 'Déconnexion') : ''}</nav></div></header>
  ${body}<footer class="pied-club"><div class="container barre-club"><strong>Tennis Club de Saint-Soupplets</strong>
  ${link('/actualites?rubrique=veille', 'Veille technologique')}</div></footer></body></html>`;
}
