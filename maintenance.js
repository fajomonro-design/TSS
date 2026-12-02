import { readFile } from 'node:fs/promises';
import { DatabaseSync } from 'node:sqlite';
import { db } from './db.js';

const tables = ['adherents', 'actualites', 'tournois', 'classements', 'inscriptions_tournoi', 'matchs', 'reservations'];
const [command, argument] = process.argv.slice(2);
let client;
let source;
try {
  if (!process.env.DATABASE_URL) throw new Error('Renseigne DATABASE_URL.');
  client = await db.connect();
  await client.query('BEGIN');
  if (command === 'init') {
    await client.query(await readFile(new URL('./schema.sql', import.meta.url), 'utf8'));
    if (argument !== '--sans-veille') {
      const articles = JSON.parse(await readFile(new URL('./veille.json', import.meta.url), 'utf8'));
      await client.query('LOCK TABLE actualites IN SHARE ROW EXCLUSIVE MODE');
      for (const article of articles) {
        const { titre, categorie, date_publication, contenu, image_url, source_url } = article;
        await client.query(`INSERT INTO actualites (titre,categorie,date_publication,contenu,image_url,source_url)
          SELECT $1,$2,$3,$4,$5,$6 WHERE NOT EXISTS (SELECT 1 FROM actualites WHERE source_url=$6)`,
        [titre, categorie, date_publication, contenu, image_url, source_url]);
      }
    }
  } else if (command === 'admin' && argument) {
    const result = await client.query("UPDATE adherents SET role='Admin' WHERE email=$1", [argument.trim().toLowerCase()]);
    if (!result.rowCount) throw new Error('Inscris ce compte sur le site avant de lui attribuer le rôle Admin.');
  } else if (command === 'import' && argument) {
    source = new DatabaseSync(argument, { readOnly: true });
    source.exec('BEGIN');
    await client.query(`LOCK TABLE ${tables.join(',')} IN SHARE ROW EXCLUSIVE MODE`);
    for (const table of tables) {
      if ((await client.query(`SELECT 1 FROM ${table} LIMIT 1`)).rowCount) throw new Error('La base cible doit être vide. Initialise-la avec --sans-veille.');
      const metadata = await client.query(`SELECT * FROM ${table} LIMIT 0`);
      const columns = metadata.fields.map(({ name }) => name).join(',');
      const parameters = metadata.fields.map((_, index) => '$' + (index + 1)).join(',');
      for (const row of source.prepare(`SELECT ${columns} FROM ${table}`).iterate()) {
        if (table === 'adherents') row.email = row.email.trim().toLowerCase();
        await client.query(`INSERT INTO ${table} (${columns}) VALUES (${parameters})`, metadata.fields.map(({ name }) => row[name]));
      }
      const result = await client.query(`SELECT COALESCE(MAX(id), 0)+1 AS next_id FROM ${table}`);
      await client.query(`ALTER TABLE ${table} ALTER COLUMN id RESTART WITH ${Number(result.rows[0].next_id)}`);
    }
  } else {
    throw new Error('Commandes disponibles : init, admin adresse@email.fr, import fichier.sqlite.');
  }
  await client.query('COMMIT');
  console.log('Opération terminée.');
} catch (error) {
  if (client) await client.query('ROLLBACK');
  console.error(error.code ? `Échec de l’opération (code ${error.code}).` : error.message);
  process.exitCode = 1;
} finally {
  source?.close();
  client?.release();
  await db.end();
}
