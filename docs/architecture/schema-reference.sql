-- Buka Jalan — skema MySQL 8 turunan Blueprint v1.1 §10
-- ID: ULID CHAR(26). Timestamp UTC. Tampilan Asia/Jakarta.
-- Acuan untuk menulis Laravel migrations; bukan pengganti migration.

SET NAMES utf8mb4;

CREATE TABLE users (
  id CHAR(26) PRIMARY KEY,
  name VARCHAR(60) NOT NULL,
  email VARCHAR(120) NOT NULL,
  normalized_email VARCHAR(120) NOT NULL UNIQUE,
  email_verified_at TIMESTAMP NULL,
  status ENUM('active','disabled','deleted') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE email_verification_tokens (
  id CHAR(26) PRIMARY KEY,
  user_id CHAR(26) NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,         -- sha256, token asli tidak disimpan
  expires_at TIMESTAMP NOT NULL,               -- +30 menit
  used_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE products (
  id CHAR(26) PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,            -- hanya 'buka-jalan'
  name VARCHAR(120) NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active'
) ENGINE=InnoDB;

CREATE TABLE programs (
  id CHAR(26) PRIMARY KEY,
  product_id CHAR(26) NOT NULL,
  slug VARCHAR(60) NOT NULL,
  title VARCHAR(160) NOT NULL,
  starts_at TIMESTAMP NULL, ends_at TIMESTAMP NULL,
  timezone VARCHAR(40) NOT NULL DEFAULT 'Asia/Jakarta',
  status ENUM('draft','published','closed','archived') NOT NULL DEFAULT 'draft',
  registration_opens_at TIMESTAMP NULL, registration_closes_at TIMESTAMP NULL,
  joining_info TEXT NULL,                      -- link Zoom, hanya confirmed
  joining_info_released_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_program (product_id, slug),
  FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE labs (
  id CHAR(26) PRIMARY KEY,
  program_id CHAR(26) NOT NULL,
  code ENUM('career','skill','creator') NOT NULL,
  title VARCHAR(160) NOT NULL,
  output VARCHAR(240) NULL,
  capacity INT UNSIGNED NOT NULL,
  status ENUM('draft','open','full','closed') NOT NULL DEFAULT 'draft',
  UNIQUE KEY uq_lab (program_id, code),
  UNIQUE KEY uq_lab_program (id, program_id),  -- target composite FK
  FOREIGN KEY (program_id) REFERENCES programs(id)
) ENGINE=InnoDB;

CREATE TABLE agenda_items (
  id CHAR(26) PRIMARY KEY,
  program_id CHAR(26) NOT NULL,
  title VARCHAR(160) NOT NULL,
  starts_at TIMESTAMP NULL,
  duration_minutes SMALLINT UNSIGNED NULL,
  confirmation_status ENUM('tentative','confirmed') NOT NULL DEFAULT 'tentative',
  sort_order SMALLINT NOT NULL DEFAULT 0,
  FOREIGN KEY (program_id) REFERENCES programs(id)
) ENGINE=InnoDB;

CREATE TABLE registrations (
  id CHAR(26) PRIMARY KEY,
  user_id CHAR(26) NOT NULL,
  program_id CHAR(26) NOT NULL,
  lab_id CHAR(26) NOT NULL,
  status ENUM('pending_verification','confirmed','waitlisted','expired','cancelled') NOT NULL,
  confirmed_at TIMESTAMP NULL, cancelled_at TIMESTAMP NULL,
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_reg (user_id, program_id),
  KEY ix_lab_status (lab_id, status),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (lab_id, program_id) REFERENCES labs(id, program_id)
) ENGINE=InnoDB;

CREATE TABLE attendance (
  id CHAR(26) PRIMARY KEY,
  registration_id CHAR(26) NOT NULL,
  session_key VARCHAR(60) NOT NULL,
  status ENUM('not_recorded','attended','completed','absent') NOT NULL DEFAULT 'not_recorded',
  recorded_by CHAR(26) NULL, recorded_at TIMESTAMP NULL,
  UNIQUE KEY uq_att (registration_id, session_key),
  FOREIGN KEY (registration_id) REFERENCES registrations(id),
  FOREIGN KEY (recorded_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE passports (
  id CHAR(26) PRIMARY KEY,
  registration_id CHAR(26) NOT NULL UNIQUE,
  selected_path ENUM('career','skill','business','access','social_project') NULL,
  path_updated_at TIMESTAMP NULL,
  status ENUM('active','closed') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  FOREIGN KEY (registration_id) REFERENCES registrations(id)
) ENGINE=InnoDB;

CREATE TABLE path_history (
  id CHAR(26) PRIMARY KEY,
  passport_id CHAR(26) NOT NULL,
  previous_path VARCHAR(20) NULL,
  new_path VARCHAR(20) NOT NULL,
  changed_at TIMESTAMP NOT NULL,
  FOREIGN KEY (passport_id) REFERENCES passports(id)
) ENGINE=InnoDB;

CREATE TABLE mission_definitions (
  id CHAR(26) PRIMARY KEY,
  product_id CHAR(26) NOT NULL,
  code ENUM('explore','connect','start') NOT NULL,
  stamp_label VARCHAR(40) NOT NULL,            -- Explorer | Connector | Starter
  rule_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_mission (product_id, code, rule_version),
  FOREIGN KEY (product_id) REFERENCES products(id)
) ENGINE=InnoDB;

CREATE TABLE passport_stamps (
  id CHAR(26) PRIMARY KEY,
  passport_id CHAR(26) NOT NULL,
  mission_definition_id CHAR(26) NOT NULL,
  awarded_at TIMESTAMP NOT NULL,
  source_type VARCHAR(40) NOT NULL,            -- path_selection | attendance | action_plan
  source_id CHAR(26) NOT NULL,
  verified_by CHAR(26) NULL,                   -- wajib untuk connect
  revoked_at TIMESTAMP NULL,
  reason VARCHAR(240) NULL,
  UNIQUE KEY uq_stamp (passport_id, mission_definition_id),
  FOREIGN KEY (passport_id) REFERENCES passports(id),
  FOREIGN KEY (mission_definition_id) REFERENCES mission_definitions(id),
  FOREIGN KEY (verified_by) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE action_plans (
  id CHAR(26) PRIMARY KEY,
  passport_id CHAR(26) NOT NULL,
  version SMALLINT UNSIGNED NOT NULL,
  goal VARCHAR(120) NOT NULL,
  barrier VARCHAR(240) NULL,
  action VARCHAR(240) NOT NULL,
  due_date DATE NULL,
  support_needed VARCHAR(240) NULL,
  status ENUM('active','superseded') NOT NULL DEFAULT 'active',
  progress_status ENUM('not_started','in_progress','blocked','self_reported_done','verified','needs_revision')
    NOT NULL DEFAULT 'not_started',
  supersedes_id CHAR(26) NULL,
  created_at TIMESTAMP NULL, updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_plan (passport_id, version),
  FOREIGN KEY (passport_id) REFERENCES passports(id),
  FOREIGN KEY (supersedes_id) REFERENCES action_plans(id)
) ENGINE=InnoDB;

CREATE TABLE progress_updates (
  id CHAR(26) PRIMARY KEY,
  action_plan_id CHAR(26) NOT NULL,
  reporter_id CHAR(26) NOT NULL,
  reported_status ENUM('in_progress','blocked','self_reported_done') NOT NULL,
  note VARCHAR(500) NULL,
  submitted_at TIMESTAMP NOT NULL,
  evidence_ref VARCHAR(255) NULL,
  FOREIGN KEY (action_plan_id) REFERENCES action_plans(id),
  FOREIGN KEY (reporter_id) REFERENCES users(id)
) ENGINE=InnoDB;

-- append-only: jangan UPDATE/DELETE; pencabutan = baris baru decision='revoked'
CREATE TABLE verifications (
  id CHAR(26) PRIMARY KEY,
  progress_update_id CHAR(26) NOT NULL,
  reviewer_id CHAR(26) NOT NULL,
  decision ENUM('verified','needs_revision','revoked') NOT NULL,
  reason VARCHAR(500) NULL,
  verified_at TIMESTAMP NOT NULL,
  KEY ix_ver (progress_update_id, verified_at),
  FOREIGN KEY (progress_update_id) REFERENCES progress_updates(id),
  FOREIGN KEY (reviewer_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE follow_ups (
  id CHAR(26) PRIMARY KEY,
  passport_id CHAR(26) NOT NULL,
  checkpoint_days TINYINT UNSIGNED NOT NULL CHECK (checkpoint_days IN (7,30,90)),
  due_at TIMESTAMP NOT NULL,
  status ENUM('scheduled','responded','skipped','opted_out') NOT NULL DEFAULT 'scheduled',
  assigned_to CHAR(26) NULL,
  completed_at TIMESTAMP NULL,
  UNIQUE KEY uq_fu (passport_id, checkpoint_days),
  FOREIGN KEY (passport_id) REFERENCES passports(id),
  FOREIGN KEY (assigned_to) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE partners (
  id CHAR(26) PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  official_url VARCHAR(255) NULL,
  verification_status ENUM('unverified','verified','rejected') NOT NULL DEFAULT 'unverified',
  verified_at TIMESTAMP NULL,
  reviewer_id CHAR(26) NULL,
  FOREIGN KEY (reviewer_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE opportunities (
  id CHAR(26) PRIMARY KEY,
  program_id CHAR(26) NOT NULL,
  partner_id CHAR(26) NULL,
  category ENUM('career','skill','business') NOT NULL,
  title VARCHAR(160) NOT NULL,
  description TEXT NULL, output VARCHAR(240) NULL,
  eligibility TEXT NULL, cost_info VARCHAR(240) NULL,
  quota INT UNSIGNED NULL, location VARCHAR(160) NULL,
  deadline DATE NULL, source_url VARCHAR(255) NOT NULL, pic VARCHAR(120) NULL,
  status ENUM('draft','in_review','published','expired','archived') NOT NULL DEFAULT 'draft',
  last_verified_at TIMESTAMP NULL,
  KEY ix_opp (program_id, status, category),
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (partner_id) REFERENCES partners(id)
) ENGINE=InnoDB;

CREATE TABLE assessments (
  id CHAR(26) PRIMARY KEY,
  registration_id CHAR(26) NOT NULL,
  schema_version VARCHAR(20) NOT NULL,
  answers_json JSON NOT NULL,
  submitted_at TIMESTAMP NOT NULL,
  FOREIGN KEY (registration_id) REFERENCES registrations(id)
) ENGINE=InnoDB;

CREATE TABLE consents (
  id CHAR(26) PRIMARY KEY,
  user_id CHAR(26) NOT NULL,
  purpose ENUM('service','follow_up','research_aggregate') NOT NULL,
  policy_version VARCHAR(20) NOT NULL,
  granted_at TIMESTAMP NOT NULL,
  withdrawn_at TIMESTAMP NULL,
  KEY ix_consent (user_id, purpose),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE role_assignments (
  id CHAR(26) PRIMARY KEY,
  user_id CHAR(26) NOT NULL,
  role ENUM('facilitator','follow_up_officer','program_manager','content_editor','super_admin','research_viewer') NOT NULL,
  scope_type ENUM('global','program','lab') NOT NULL,
  scope_id CHAR(26) NULL,
  UNIQUE KEY uq_role (user_id, role, scope_type, scope_id),
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE issue_logs (
  id CHAR(26) PRIMARY KEY,
  program_id CHAR(26) NOT NULL,
  issue_summary VARCHAR(500) NOT NULL,         -- tanpa detail identitas
  proposed_action VARCHAR(500) NULL,
  owner_id CHAR(26) NULL,
  due_at TIMESTAMP NULL,
  status ENUM('open','in_progress','done') NOT NULL DEFAULT 'open',
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE notification_outbox (
  id CHAR(26) PRIMARY KEY,
  event_key VARCHAR(120) NOT NULL UNIQUE,
  recipient_id CHAR(26) NOT NULL,
  channel ENUM('email') NOT NULL DEFAULT 'email',
  template VARCHAR(80) NOT NULL,
  status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at TIMESTAMP NULL,
  FOREIGN KEY (recipient_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE idempotency_keys (
  id CHAR(26) PRIMARY KEY,
  idem_key VARCHAR(120) NOT NULL,
  actor_ref VARCHAR(64) NOT NULL,
  route VARCHAR(160) NOT NULL,
  payload_sha256 CHAR(64) NOT NULL,
  response_status SMALLINT NOT NULL,
  response_body JSON NULL,
  expires_at TIMESTAMP NOT NULL,
  UNIQUE KEY uq_idem (idem_key, actor_ref, route)
) ENGINE=InnoDB;

CREATE TABLE audit_logs (
  id CHAR(26) PRIMARY KEY,
  actor_id CHAR(26) NULL,
  action VARCHAR(80) NOT NULL,
  resource_type VARCHAR(60) NOT NULL,
  resource_id CHAR(26) NULL,
  `timestamp` TIMESTAMP NOT NULL,
  request_id VARCHAR(64) NULL,
  safe_metadata JSON NULL                       -- tanpa email/token/free text
) ENGINE=InnoDB;

-- Seed
INSERT INTO products (id, slug, name, status) VALUES ('01JBUKAJALAN0000000000000P', 'buka-jalan', 'Buka Jalan', 'active');
INSERT INTO mission_definitions (id, product_id, code, stamp_label, rule_version) VALUES
 ('01JMISSIONEXPLORE000000001', '01JBUKAJALAN0000000000000P', 'explore', 'Explorer', 1),
 ('01JMISSIONCONNECT000000001', '01JBUKAJALAN0000000000000P', 'connect', 'Connector', 1),
 ('01JMISSIONSTART00000000001', '01JBUKAJALAN0000000000000P', 'start',   'Starter',   1);
