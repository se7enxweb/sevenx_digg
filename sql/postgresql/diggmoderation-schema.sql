-- sevenx_digg story moderation (PostgreSQL). Install once:
--   psql <database> -f extension/sevenx_digg/sql/postgresql/diggmoderation-schema.sql
-- The statements the kernel's eZDbSchema generates from sql/diggmoderation-schema.sql (MySQL / MariaDB), with the
-- primary key in CREATE TABLE and IF NOT EXISTS, so every statement can run again. See that file for what the tables
-- hold.

CREATE SEQUENCE IF NOT EXISTS digg_moderation_report_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS digg_moderation_report (
  action_id integer DEFAULT 0 NOT NULL,
  contentobject_id integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('digg_moderation_report_id_seq'::text) NOT NULL,
  node_id integer DEFAULT 0 NOT NULL,
  reason character varying(32) DEFAULT ''::character varying NOT NULL,
  user_id integer DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE INDEX IF NOT EXISTS digg_moderation_report_created ON digg_moderation_report USING btree ( created );

CREATE UNIQUE INDEX IF NOT EXISTS digg_moderation_report_member ON digg_moderation_report USING btree ( contentobject_id, user_id, action_id );

CREATE INDEX IF NOT EXISTS digg_moderation_report_open ON digg_moderation_report USING btree ( action_id, contentobject_id );

CREATE SEQUENCE IF NOT EXISTS digg_moderation_action_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS digg_moderation_action (
  "action" character varying(32) DEFAULT ''::character varying NOT NULL,
  changed integer DEFAULT 0 NOT NULL,
  changed_by integer DEFAULT 0 NOT NULL,
  contentobject_id integer DEFAULT 0 NOT NULL,
  counts text,
  created integer DEFAULT 0 NOT NULL,
  created_by integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('digg_moderation_action_id_seq'::text) NOT NULL,
  node_id integer DEFAULT 0 NOT NULL,
  reason character varying(32) DEFAULT ''::character varying NOT NULL,
  state text,
  status character varying(16) DEFAULT 'done'::character varying NOT NULL,
  target_node_id integer DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE INDEX IF NOT EXISTS digg_moderation_action_created ON digg_moderation_action USING btree ( created );

CREATE INDEX IF NOT EXISTS digg_moderation_action_object ON digg_moderation_action USING btree ( contentobject_id, status );

CREATE TABLE IF NOT EXISTS digg_moderation_token (
  expiry integer DEFAULT 0 NOT NULL,
  nonce character(32) DEFAULT ''::bpchar NOT NULL,
  used integer DEFAULT 0 NOT NULL,
  user_id integer DEFAULT 0 NOT NULL,
  PRIMARY KEY ( nonce )
);

CREATE INDEX IF NOT EXISTS digg_moderation_token_expiry ON digg_moderation_token USING btree ( expiry );
