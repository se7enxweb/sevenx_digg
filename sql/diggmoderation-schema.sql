-- sevenx_digg story moderation (MySQL / MariaDB). Install once:
--   mysql <database> < extension/sevenx_digg/sql/diggmoderation-schema.sql
-- Every statement can run again: the tables are only created when they are missing.

-- One row per member and story: the reason he gave. action_id 0: open; otherwise the action the report led to
-- (a report that led to an action is kept with it, and the member may report the story again after a revert).
CREATE TABLE IF NOT EXISTS digg_moderation_report (
  id int(11) NOT NULL AUTO_INCREMENT,
  contentobject_id int(11) NOT NULL DEFAULT 0,
  node_id int(11) NOT NULL DEFAULT 0,
  user_id int(11) NOT NULL DEFAULT 0,
  reason varchar(32) NOT NULL DEFAULT '',
  created int(11) NOT NULL DEFAULT 0,
  action_id int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY digg_moderation_report_member (contentobject_id, user_id, action_id),
  KEY digg_moderation_report_open (action_id, contentobject_id),
  KEY digg_moderation_report_created (created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per action: taken at the threshold (created_by 0) or by a moderator from the mail or the admin view.
-- state: what is needed to revert it (the parent the story was moved from, whether it was hidden), as JSON.
-- status: done (in force), flagged (nothing changed, waits for the moderator), reverted, closed (a later action
-- of the moderator replaced it).
CREATE TABLE IF NOT EXISTS digg_moderation_action (
  id int(11) NOT NULL AUTO_INCREMENT,
  contentobject_id int(11) NOT NULL DEFAULT 0,
  node_id int(11) NOT NULL DEFAULT 0,
  reason varchar(32) NOT NULL DEFAULT '',
  action varchar(32) NOT NULL DEFAULT '',
  target_node_id int(11) NOT NULL DEFAULT 0,
  state text,
  counts text,
  status varchar(16) NOT NULL DEFAULT 'done',
  created int(11) NOT NULL DEFAULT 0,
  created_by int(11) NOT NULL DEFAULT 0,
  changed int(11) NOT NULL DEFAULT 0,
  changed_by int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY digg_moderation_action_object (contentobject_id, status),
  KEY digg_moderation_action_created (created)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The spent nonces of the mail's action links: a link works once. Rows past their expiry may be deleted.
CREATE TABLE IF NOT EXISTS digg_moderation_token (
  nonce char(32) NOT NULL,
  expiry int(11) NOT NULL DEFAULT 0,
  used int(11) NOT NULL DEFAULT 0,
  user_id int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (nonce),
  KEY digg_moderation_token_expiry (expiry)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
