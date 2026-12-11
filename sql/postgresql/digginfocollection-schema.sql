-- sevenx_digg votes (PostgreSQL). Install once:
--   psql <database> -f extension/sevenx_digg/sql/postgresql/digginfocollection-schema.sql
-- The statements the kernel's eZDbSchema generates from sql/digginfocollection-schema.sql (the MySQL tables), with the
-- primary key in CREATE TABLE and IF NOT EXISTS, so every statement can run again. The sequences are named as the
-- kernel's PostgreSQL driver expects (<table>_id_seq); after rows are copied in from MySQL, set them past the highest id.

CREATE SEQUENCE IF NOT EXISTS digginfocollection_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS digginfocollection (
  contentobject_id integer DEFAULT 0 NOT NULL,
  created integer DEFAULT 0 NOT NULL,
  creator_id integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('digginfocollection_id_seq'::text) NOT NULL,
  modified integer DEFAULT 0,
  user_identifier character varying(34) DEFAULT NULL,
  PRIMARY KEY ( id )
);

CREATE INDEX IF NOT EXISTS digginfocollection_co_id_created ON digginfocollection USING btree ( contentobject_id, created );

CREATE SEQUENCE IF NOT EXISTS digginfocollection_attribute_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS digginfocollection_attribute (
  contentclass_attribute_id integer DEFAULT 0 NOT NULL,
  contentobject_attribute_id integer DEFAULT NULL,
  contentobject_id integer DEFAULT NULL,
  data_float real DEFAULT NULL,
  data_int integer DEFAULT NULL,
  data_text text,
  id integer DEFAULT nextval('digginfocollection_attribute_id_seq'::text) NOT NULL,
  informationcollection_id integer DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE INDEX IF NOT EXISTS digginfocollection_attr_cca_id ON digginfocollection_attribute USING btree ( contentclass_attribute_id );

CREATE INDEX IF NOT EXISTS digginfocollection_attr_co_id ON digginfocollection_attribute USING btree ( contentobject_id );

CREATE INDEX IF NOT EXISTS digginfocollection_attr_coa_id ON digginfocollection_attribute USING btree ( contentobject_attribute_id );

CREATE INDEX IF NOT EXISTS digginfocollection_attr_ic_id ON digginfocollection_attribute USING btree ( informationcollection_id );
