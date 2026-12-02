import pg from 'pg';

export const db = new pg.Pool({ connectionString: process.env.DATABASE_URL, max: 4, connectionTimeoutMillis: 5000 });
db.on('error', (error) => console.error(error.message));
