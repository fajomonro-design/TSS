BEGIN;
ALTER TABLE tournois ADD COLUMN IF NOT EXISTS tableau_manuel TEXT;
CREATE TABLE IF NOT EXISTS tss_push_subscriptions (
 id BIGSERIAL PRIMARY KEY, adherent_id BIGINT NOT NULL REFERENCES adherents(id) ON DELETE CASCADE,
 endpoint_hash CHAR(64) UNIQUE NOT NULL, endpoint TEXT NOT NULL, p256dh TEXT NOT NULL, auth TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS tss_push_jobs (
 id BIGSERIAL PRIMARY KEY, subscription_id BIGINT NOT NULL REFERENCES tss_push_subscriptions(id) ON DELETE CASCADE,
 title TEXT NOT NULL, body TEXT NOT NULL, path TEXT NOT NULL,
 created_at TIMESTAMPTZ NOT NULL DEFAULT now(), next_at TIMESTAMPTZ NOT NULL DEFAULT now(), attempts INT NOT NULL DEFAULT 0
);
CREATE INDEX IF NOT EXISTS tss_push_due ON tss_push_jobs(next_at,id);
CREATE OR REPLACE FUNCTION tss_enqueue(who BIGINT[], title_text TEXT, body_text TEXT, link_text TEXT) RETURNS void LANGUAGE sql AS $$
 INSERT INTO tss_push_jobs(subscription_id,title,body,path)
 SELECT id,title_text,body_text,link_text FROM tss_push_subscriptions WHERE who IS NULL OR adherent_id=ANY(who);
$$;
CREATE OR REPLACE FUNCTION tss_new_tournament() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
 IF NEW.statut='Inscriptions ouvertes' THEN
  PERFORM tss_enqueue(NULL,'Nouveau tournoi','Les inscriptions sont ouvertes. Consultez le tournoi.', '/tournois.php#tournoi-'||NEW.id);
 END IF;
 RETURN NEW;
END;$$;
DROP TRIGGER IF EXISTS tss_new_tournament ON tournois;
CREATE TRIGGER tss_new_tournament AFTER INSERT ON tournois FOR EACH ROW EXECUTE FUNCTION tss_new_tournament();
CREATE OR REPLACE FUNCTION tss_legacy_match() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE link_text TEXT; who BIGINT[];
BEGIN
 IF EXISTS(SELECT 1 FROM tournois WHERE id=NEW.tournoi_id AND tableau_manuel IS NOT NULL) THEN RETURN NEW; END IF;
 link_text := '/tournois.php?vue=resultats&id='||NEW.tournoi_id;
 who := ARRAY[NEW.joueur1_id,NEW.joueur2_id]::BIGINT[];
 IF NEW.prevu_le IS NOT NULL AND (NEW.prevu_le IS DISTINCT FROM OLD.prevu_le OR NEW.joueur1_id IS DISTINCT FROM OLD.joueur1_id OR NEW.joueur2_id IS DISTINCT FROM OLD.joueur2_id) THEN
  PERFORM tss_enqueue(who,'Horaire de match','Un horaire de match est disponible ou a changé.',link_text);
 END IF;
 IF NEW.vainqueur_id IS NOT NULL AND (NEW.score IS DISTINCT FROM OLD.score OR NEW.vainqueur_id IS DISTINCT FROM OLD.vainqueur_id) THEN
  PERFORM tss_enqueue(who,'Résultat de match','Le résultat de votre rencontre est disponible.',link_text);
 END IF;
 RETURN NEW;
END;$$;
DROP TRIGGER IF EXISTS tss_legacy_match ON matchs;
CREATE TRIGGER tss_legacy_match AFTER UPDATE ON matchs FOR EACH ROW EXECUTE FUNCTION tss_legacy_match();
-- PHP encode les matchs sous forme de tableau ou d'objet si des indices ont été supprimés.
CREATE OR REPLACE FUNCTION tss_json_items(doc JSONB) RETURNS TABLE(k TEXT,v JSONB) LANGUAGE sql IMMUTABLE AS $$
 SELECT key,value FROM jsonb_each(CASE WHEN jsonb_typeof(doc)='object' THEN doc ELSE '{}'::jsonb END)
 UNION ALL SELECT (ordinality-1)::text,value FROM jsonb_array_elements(CASE WHEN jsonb_typeof(doc)='array' THEN doc ELSE '[]'::jsonb END) WITH ORDINALITY;
$$;
CREATE OR REPLACE FUNCTION tss_slot_member(state JSONB, slot TEXT) RETURNS BIGINT LANGUAGE plpgsql IMMUTABLE AS $$
DECLARE idx INT; p JSONB;
BEGIN
 IF slot IS NULL OR slot !~ '^[pm][0-9]+$' THEN RETURN NULL; END IF;
 idx := substring(slot from 2)::int;
 IF left(slot,1)='m' THEN
  SELECT v INTO p FROM tss_json_items(state->'games') WHERE k=idx::text;
  idx := (p->>'winner')::int;
 END IF;
 RETURN (state->'players'->idx->>'adherent')::bigint;
END;$$;
CREATE OR REPLACE FUNCTION tss_manual_match() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE state JSONB; before_state JSONB; game RECORD; prev JSONB; who BIGINT[]; prior BIGINT[]; link_text TEXT;
BEGIN
 IF NEW.tableau_manuel IS NULL OR NEW.tableau_manuel IS NOT DISTINCT FROM OLD.tableau_manuel THEN RETURN NEW; END IF;
 state:=NEW.tableau_manuel::jsonb; before_state:=COALESCE(OLD.tableau_manuel::jsonb,'{}'::jsonb);
 link_text:='/tournois.php?vue=resultats&id='||NEW.id;
 FOR game IN SELECT * FROM tss_json_items(state->'games') LOOP
  SELECT v INTO prev FROM tss_json_items(before_state->'games') WHERE k=game.k;
  who:=ARRAY[tss_slot_member(state,game.v->'slots'->>0),tss_slot_member(state,game.v->'slots'->>1)];
  prior:=ARRAY[tss_slot_member(before_state,prev->'slots'->>0),tss_slot_member(before_state,prev->'slots'->>1)];
  IF game.v->>'horaire' IS NOT NULL AND (game.v->>'horaire' IS DISTINCT FROM prev->>'horaire' OR who IS DISTINCT FROM prior) THEN
   PERFORM tss_enqueue(who,'Horaire de match','Un horaire de match est disponible ou a changé.',link_text);
  END IF;
  IF game.v->>'winner' IS NOT NULL AND (game.v->'sets' IS DISTINCT FROM prev->'sets' OR game.v->>'winner' IS DISTINCT FROM prev->>'winner') THEN
   PERFORM tss_enqueue(who,'Résultat de match','Le résultat de votre rencontre est disponible.',link_text);
  END IF;
 END LOOP;
 RETURN NEW;
END;$$;
DROP TRIGGER IF EXISTS tss_manual_match ON tournois;
CREATE TRIGGER tss_manual_match AFTER UPDATE OF tableau_manuel ON tournois FOR EACH ROW EXECUTE FUNCTION tss_manual_match();
COMMIT;
