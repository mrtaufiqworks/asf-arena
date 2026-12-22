# ASF ARENA — Data Dictionary (MySQL operational database)

Generated from `database/schema/mysql.sql`. All timestamps are UTC; money is integer **sen**. Columns ending in `_key` are *active keys* (NULL when inactive) used for partial uniqueness. **No raw MyKad, phone, private e-mail, SPM index number, emergency contact or health declaration is stored in MySQL** — those live encrypted in the Private Vault (Google Sheets) and are referenced by `vault_ref`.

Tables: 72

## `settings`

| Column | Type | Constraints / default |
|---|---|---|
| `skey` | VARCHAR(100) | NOT NULL PRIMARY KEY |
| `svalue` | TEXT | NULL |
| `updated_at` | DATETIME | NULL |
| `updated_by` | BIGINT UNSIGNED | NULL |

## `permissions`

| Column | Type | Constraints / default |
|---|---|---|
| `code` | VARCHAR(80) | NOT NULL PRIMARY KEY |
| `description` | VARCHAR(255) | NOT NULL |

## `role_permissions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `role` | VARCHAR(20) | NOT NULL |
| `permission_code` | VARCHAR(80) | NOT NULL |

Constraints: `CONSTRAINT uq_role_perm UNIQUE (role, permission_code)`; `CONSTRAINT fk_rp_perm FOREIGN KEY (permission_code) REFERENCES permissions(code)`

## `identities`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `mykad_fp` | CHAR(64) | NOT NULL |
| `fp_key_version` | SMALLINT | NOT NULL DEFAULT 1 |
| `birth_year` | SMALLINT | NOT NULL |
| `full_name` | VARCHAR(150) | NOT NULL |
| `vault_ref` | CHAR(32) | NOT NULL |
| `sync_status` | VARCHAR(20) | NOT NULL DEFAULT 'pending' |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_identity_public UNIQUE (public_id)`; `CONSTRAINT uq_identity_fp UNIQUE (mykad_fp)`; `CONSTRAINT uq_identity_vault UNIQUE (vault_ref)`

## `users`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `role` | VARCHAR(20) | NOT NULL |
| `display_name` | VARCHAR(150) | NOT NULL |
| `email_lookup` | CHAR(64) | NOT NULL |
| `email_hint` | VARCHAR(80) | NOT NULL |
| `vault_ref` | CHAR(32) | NOT NULL |
| `status` | VARCHAR(30) | NOT NULL |
| `identity_id` | BIGINT UNSIGNED | NULL |
| `photo_document_id` | BIGINT UNSIGNED | NULL |
| `email_verified_at` | DATETIME | NULL |
| `approved_at` | DATETIME | NULL |
| `approved_by` | BIGINT UNSIGNED | NULL |
| `mfa_enabled` | TINYINT | NOT NULL DEFAULT 0 |
| `locale` | VARCHAR(5) | NOT NULL DEFAULT 'ms' |
| `last_login_at` | DATETIME | NULL |
| `created_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_user_public UNIQUE (public_id)`; `CONSTRAINT uq_user_email UNIQUE (email_lookup)`; `CONSTRAINT fk_user_identity FOREIGN KEY (identity_id) REFERENCES identities(id)`

## `auth_credentials`

| Column | Type | Constraints / default |
|---|---|---|
| `user_id` | BIGINT UNSIGNED | NOT NULL PRIMARY KEY |
| `password_hash` | VARCHAR(255) | NOT NULL |
| `password_changed_at` | DATETIME | NOT NULL |
| `mfa_secret_enc` | TEXT | NULL |
| `mfa_pending_secret_enc` | TEXT | NULL |
| `mfa_recovery_hashes` | TEXT | NULL |
| `mfa_last_counter` | BIGINT | NULL |
| `failed_count` | INT | NOT NULL DEFAULT 0 |
| `locked_until` | DATETIME | NULL |

Constraints: `CONSTRAINT fk_cred_user FOREIGN KEY (user_id) REFERENCES users(id)`

## `user_permissions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `user_id` | BIGINT UNSIGNED | NOT NULL |
| `permission_code` | VARCHAR(80) | NOT NULL |
| `effect` | VARCHAR(5) | NOT NULL |
| `granted_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_user_perm UNIQUE (user_id, permission_code)`; `CONSTRAINT fk_up_user FOREIGN KEY (user_id) REFERENCES users(id)`; `CONSTRAINT fk_up_perm FOREIGN KEY (permission_code) REFERENCES permissions(code)`

## `email_tokens`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `user_id` | BIGINT UNSIGNED | NULL |
| `identity_id` | BIGINT UNSIGNED | NULL |
| `purpose` | VARCHAR(20) | NOT NULL |
| `token_hash` | CHAR(64) | NOT NULL |
| `expires_at` | DATETIME | NOT NULL |
| `used_at` | DATETIME | NULL |
| `attempts` | INT | NOT NULL DEFAULT 0 |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_email_token UNIQUE (token_hash)`

## `sessions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | CHAR(64) | NOT NULL PRIMARY KEY |
| `user_id` | BIGINT UNSIGNED | NULL |
| `data` | MEDIUMTEXT | NOT NULL |
| `ip_hash` | CHAR(64) | NULL |
| `user_agent` | VARCHAR(255) | NULL |
| `created_at` | BIGINT | NOT NULL |
| `last_activity` | BIGINT | NOT NULL |

## `rate_limits`

| Column | Type | Constraints / default |
|---|---|---|
| `bucket` | CHAR(64) | NOT NULL PRIMARY KEY |
| `window_start` | BIGINT | NOT NULL |
| `hits` | INT | NOT NULL |

## `audit_logs`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `occurred_at` | DATETIME | NOT NULL |
| `actor_user_id` | BIGINT UNSIGNED | NULL |
| `actor_role` | VARCHAR(20) | NULL |
| `action` | VARCHAR(80) | NOT NULL |
| `resource_type` | VARCHAR(50) | NULL |
| `resource_id` | VARCHAR(64) | NULL |
| `edition_id` | BIGINT UNSIGNED | NULL |
| `outcome` | VARCHAR(20) | NOT NULL |
| `reason` | TEXT | NULL |
| `request_id` | CHAR(32) | NULL |
| `ip_hash` | CHAR(64) | NULL |
| `before_json` | MEDIUMTEXT | NULL |
| `after_json` | MEDIUMTEXT | NULL |
| `prev_hash` | CHAR(64) | NOT NULL |
| `hash` | CHAR(64) | NOT NULL |

## `editions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `year` | SMALLINT | NOT NULL |
| `name` | VARCHAR(120) | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL DEFAULT 'draft' |
| `is_published` | TINYINT | NOT NULL DEFAULT 0 |
| `is_historical` | TINYINT | NOT NULL DEFAULT 0 |
| `start_date` | DATE | NULL |
| `end_date` | DATE | NULL |
| `certificates_published` | TINYINT | NOT NULL DEFAULT 0 |
| `policy_reviewed_at` | DATETIME | NULL |
| `policy_reviewed_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_edition_public UNIQUE (public_id)`; `CONSTRAINT uq_edition_year UNIQUE (year)`

## `competition_rule_versions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NULL |
| `version` | INT | NOT NULL |
| `rules_json` | MEDIUMTEXT | NOT NULL |
| `note` | VARCHAR(255) | NULL |
| `created_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_rule_version UNIQUE (edition_id, category_id, version)`; `CONSTRAINT fk_rule_edition FOREIGN KEY (edition_id) REFERENCES editions(id)`

## `categories`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `code` | VARCHAR(20) | NOT NULL |
| `name` | VARCHAR(80) | NOT NULL |
| `birth_year` | SMALLINT | NOT NULL |
| `max_teams` | INT | NOT NULL DEFAULT 16 |
| `group_count` | INT | NOT NULL DEFAULT 4 |
| `teams_per_group` | INT | NOT NULL DEFAULT 4 |
| `sort_order` | INT | NOT NULL DEFAULT 0 |

Constraints: `CONSTRAINT uq_category_code UNIQUE (edition_id, code)`; `CONSTRAINT fk_category_edition FOREIGN KEY (edition_id) REFERENCES editions(id)`

## `registration_windows`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `wtype` | VARCHAR(20) | NOT NULL |
| `starts_at` | DATETIME | NOT NULL |
| `ends_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_window UNIQUE (edition_id, wtype)`; `CONSTRAINT fk_window_edition FOREIGN KEY (edition_id) REFERENCES editions(id)`

## `schools`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `name` | VARCHAR(150) | NOT NULL |
| `name_normalized` | VARCHAR(150) | NOT NULL |
| `school_type` | VARCHAR(10) | NOT NULL |
| `state` | VARCHAR(40) | NULL |
| `is_active` | TINYINT | NOT NULL DEFAULT 1 |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_school_norm UNIQUE (name_normalized)`

## `school_aliases`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `school_id` | BIGINT UNSIGNED | NOT NULL |
| `alias` | VARCHAR(150) | NOT NULL |
| `alias_normalized` | VARCHAR(150) | NOT NULL |

Constraints: `CONSTRAINT uq_alias_norm UNIQUE (alias_normalized)`; `CONSTRAINT fk_alias_school FOREIGN KEY (school_id) REFERENCES schools(id)`

## `documents`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `owner_type` | VARCHAR(30) | NOT NULL |
| `owner_id` | BIGINT UNSIGNED | NOT NULL |
| `category` | VARCHAR(30) | NOT NULL |
| `store` | VARCHAR(10) | NOT NULL |
| `store_ref` | VARCHAR(200) | NULL |
| `mime` | VARCHAR(80) | NOT NULL |
| `size_bytes` | BIGINT | NOT NULL |
| `sha256` | CHAR(64) | NOT NULL |
| `is_encrypted` | TINYINT | NOT NULL DEFAULT 1 |
| `sync_status` | VARCHAR(20) | NOT NULL DEFAULT 'pending' |
| `uploaded_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |
| `delete_after` | DATETIME | NULL |
| `retention_hold` | TINYINT | NOT NULL DEFAULT 0 |
| `retention_hold_reason` | VARCHAR(255) | NULL |
| `deleted_at` | DATETIME | NULL |

Constraints: `CONSTRAINT uq_document_public UNIQUE (public_id)`

## `consents`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `identity_id` | BIGINT UNSIGNED | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `ctype` | VARCHAR(30) | NOT NULL |
| `granted` | TINYINT | NOT NULL |
| `text_version` | VARCHAR(20) | NOT NULL |
| `recorded_at` | DATETIME | NOT NULL |
| `recorded_via` | VARCHAR(20) | NOT NULL |

Constraints: `CONSTRAINT fk_consent_identity FOREIGN KEY (identity_id) REFERENCES identities(id)`

## `teams`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `school_id` | BIGINT UNSIGNED | NOT NULL |
| `name` | VARCHAR(80) | NOT NULL |
| `logo_path` | VARCHAR(200) | NULL |
| `logo_document_id` | BIGINT UNSIGNED | NULL |
| `home_colour` | VARCHAR(40) | NOT NULL |
| `away_colour` | VARCHAR(40) | NOT NULL |
| `manager_name` | VARCHAR(120) | NOT NULL |
| `manager_vault_ref` | CHAR(32) | NOT NULL |
| `captain_user_id` | BIGINT UNSIGNED | NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `registration_seq` | BIGINT | NOT NULL |
| `school_key` | BIGINT UNSIGNED | NULL |
| `captain_key` | BIGINT UNSIGNED | NULL |
| `fee_snapshot_sen` | BIGINT | NOT NULL |
| `deposit_snapshot_sen` | BIGINT | NOT NULL |
| `balance_deadline` | DATETIME | NULL |
| `squad_status` | VARCHAR(20) | NOT NULL DEFAULT 'open' |
| `squad_confirmed_at` | DATETIME | NULL |
| `squad_approved_at` | DATETIME | NULL |
| `squad_approved_by` | BIGINT UNSIGNED | NULL |
| `status_reason` | VARCHAR(255) | NULL |
| `submitted_at` | DATETIME | NOT NULL |
| `approved_at` | DATETIME | NULL |
| `approved_by` | BIGINT UNSIGNED | NULL |
| `created_via` | VARCHAR(20) | NOT NULL DEFAULT 'captain' |
| `version` | INT | NOT NULL DEFAULT 1 |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_team_public UNIQUE (public_id)`; `CONSTRAINT uq_team_school_cat UNIQUE (category_id, school_key)`; `CONSTRAINT uq_team_captain_edition UNIQUE (edition_id, captain_key)`; `CONSTRAINT fk_team_edition FOREIGN KEY (edition_id) REFERENCES editions(id)`; `CONSTRAINT fk_team_category FOREIGN KEY (category_id) REFERENCES categories(id)`; `CONSTRAINT fk_team_school FOREIGN KEY (school_id) REFERENCES schools(id)`; `CONSTRAINT fk_team_captain FOREIGN KEY (captain_user_id) REFERENCES users(id)`

## `team_window_overrides`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `wtype` | VARCHAR(20) | NOT NULL |
| `open_until` | DATETIME | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT fk_two_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `captain_change_requests`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `new_user_id` | BIGINT UNSIGNED | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `requested_by` | BIGINT UNSIGNED | NOT NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `decided_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT fk_ccr_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `player_registrations`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `identity_id` | BIGINT UNSIGNED | NOT NULL |
| `vault_ref` | CHAR(32) | NOT NULL |
| `classification` | VARCHAR(10) | NOT NULL |
| `original_school_id` | BIGINT UNSIGNED | NULL |
| `original_school_text` | VARCHAR(150) | NULL |
| `original_school_norm` | VARCHAR(150) | NOT NULL |
| `spm_year` | SMALLINT | NOT NULL |
| `jersey_home` | SMALLINT | NOT NULL |
| `jersey_away` | SMALLINT | NOT NULL |
| `position_primary` | VARCHAR(5) | NULL |
| `position_secondary` | VARCHAR(5) | NULL |
| `designation` | VARCHAR(20) | NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `eligibility_status` | VARCHAR(20) | NOT NULL DEFAULT 'pending' |
| `eligibility_reasons` | TEXT | NULL |
| `sync_status` | VARCHAR(20) | NOT NULL DEFAULT 'pending' |
| `photo_document_id` | BIGINT UNSIGNED | NULL |
| `spm_document_id` | BIGINT UNSIGNED | NULL |
| `mykad_document_id` | BIGINT UNSIGNED | NULL |
| `public_photo_path` | VARCHAR(200) | NULL |
| `publish_consent` | TINYINT | NOT NULL DEFAULT 0 |
| `rejection_reason` | VARCHAR(255) | NULL |
| `submitted_via` | VARCHAR(20) | NOT NULL |
| `identity_key` | BIGINT UNSIGNED | NULL |
| `home_key` | SMALLINT | NULL |
| `away_key` | SMALLINT | NULL |
| `approved_by` | BIGINT UNSIGNED | NULL |
| `approved_at` | DATETIME | NULL |
| `version` | INT | NOT NULL DEFAULT 1 |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_preg_public UNIQUE (public_id)`; `CONSTRAINT uq_preg_identity_edition UNIQUE (edition_id, identity_key)`; `CONSTRAINT uq_preg_home_jersey UNIQUE (team_id, home_key)`; `CONSTRAINT uq_preg_away_jersey UNIQUE (team_id, away_key)`; `CONSTRAINT fk_preg_team FOREIGN KEY (team_id) REFERENCES teams(id)`; `CONSTRAINT fk_preg_identity FOREIGN KEY (identity_id) REFERENCES identities(id)`; `CONSTRAINT fk_preg_category FOREIGN KEY (category_id) REFERENCES categories(id)`

## `player_invitations`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `token_hash` | CHAR(64) | NOT NULL |
| `label` | VARCHAR(80) | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `expires_at` | DATETIME | NOT NULL |
| `used_at` | DATETIME | NULL |
| `used_registration_id` | BIGINT UNSIGNED | NULL |
| `revoked_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_invite_token UNIQUE (token_hash)`; `CONSTRAINT uq_invite_public UNIQUE (public_id)`; `CONSTRAINT fk_invite_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `player_amendments`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NULL |
| `atype` | VARCHAR(20) | NOT NULL |
| `payload_json` | TEXT | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `requested_by` | BIGINT UNSIGNED | NOT NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `decision_note` | VARCHAR(255) | NULL |
| `decided_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_amend_public UNIQUE (public_id)`; `CONSTRAINT fk_amend_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `payment_submissions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `kind` | VARCHAR(20) | NOT NULL |
| `amount_sen` | BIGINT | NOT NULL |
| `method` | VARCHAR(10) | NOT NULL |
| `reference_text` | VARCHAR(80) | NULL |
| `related_type` | VARCHAR(20) | NULL |
| `related_id` | BIGINT UNSIGNED | NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `idempotency_key` | CHAR(64) | NOT NULL |
| `submitted_by` | BIGINT UNSIGNED | NOT NULL |
| `submitted_at` | DATETIME | NOT NULL |
| `reviewed_by` | BIGINT UNSIGNED | NULL |
| `reviewed_at` | DATETIME | NULL |
| `review_note` | VARCHAR(255) | NULL |

Constraints: `CONSTRAINT uq_pay_public UNIQUE (public_id)`; `CONSTRAINT uq_pay_idem UNIQUE (idempotency_key)`; `CONSTRAINT fk_pay_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `payment_evidence`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `submission_id` | BIGINT UNSIGNED | NOT NULL |
| `document_id` | BIGINT UNSIGNED | NOT NULL |

Constraints: `CONSTRAINT fk_pe_sub FOREIGN KEY (submission_id) REFERENCES payment_submissions(id)`; `CONSTRAINT fk_pe_doc FOREIGN KEY (document_id) REFERENCES documents(id)`

## `ledger_entries`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `entry_type` | VARCHAR(20) | NOT NULL |
| `amount_sen` | BIGINT | NOT NULL |
| `source_type` | VARCHAR(30) | NOT NULL |
| `source_id` | BIGINT UNSIGNED | NULL |
| `note` | VARCHAR(255) | NULL |
| `created_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_ledger_source UNIQUE (entry_type, source_type, source_id)`; `CONSTRAINT fk_ledger_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `receipts`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `receipt_no` | VARCHAR(30) | NOT NULL |
| `submission_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `amount_sen` | BIGINT | NOT NULL |
| `issued_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_receipt_no UNIQUE (receipt_no)`; `CONSTRAINT uq_receipt_sub UNIQUE (submission_id)`; `CONSTRAINT uq_receipt_public UNIQUE (public_id)`; `CONSTRAINT fk_receipt_sub FOREIGN KEY (submission_id) REFERENCES payment_submissions(id)`

## `financial_penalties`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `amount_sen` | BIGINT | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT fk_fine_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `refunds`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `source_type` | VARCHAR(20) | NOT NULL |
| `source_id` | BIGINT UNSIGNED | NOT NULL |
| `amount_sen` | BIGINT | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `note` | VARCHAR(255) | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |
| `processed_by` | BIGINT UNSIGNED | NULL |
| `processed_at` | DATETIME | NULL |

Constraints: `CONSTRAINT uq_refund_source UNIQUE (source_type, source_id)`; `CONSTRAINT fk_refund_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `venues`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `name` | VARCHAR(120) | NOT NULL |
| `address` | VARCHAR(255) | NULL |
| `lat` | DECIMAL(10,7) | NULL |
| `lng` | DECIMAL(10,7) | NULL |
| `checkin_radius_m` | INT | NOT NULL DEFAULT 300 |

Constraints: `CONSTRAINT fk_venue_edition FOREIGN KEY (edition_id) REFERENCES editions(id)`

## `fields`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `venue_id` | BIGINT UNSIGNED | NOT NULL |
| `code` | VARCHAR(10) | NOT NULL |
| `name` | VARCHAR(80) | NOT NULL |
| `is_active` | TINYINT | NOT NULL DEFAULT 1 |

Constraints: `CONSTRAINT uq_field_code UNIQUE (venue_id, code)`; `CONSTRAINT fk_field_venue FOREIGN KEY (venue_id) REFERENCES venues(id)`

## `comp_groups`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `code` | VARCHAR(5) | NOT NULL |
| `sort_order` | INT | NOT NULL DEFAULT 0 |

Constraints: `CONSTRAINT uq_group_code UNIQUE (category_id, code)`; `CONSTRAINT fk_group_category FOREIGN KEY (category_id) REFERENCES categories(id)`

## `group_memberships`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `group_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `draw_order` | INT | NOT NULL |

Constraints: `CONSTRAINT uq_gm_team UNIQUE (team_id)`; `CONSTRAINT fk_gm_group FOREIGN KEY (group_id) REFERENCES comp_groups(id)`; `CONSTRAINT fk_gm_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `matches`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `stage` | VARCHAR(10) | NOT NULL |
| `division` | VARCHAR(10) | NULL |
| `group_id` | BIGINT UNSIGNED | NULL |
| `bracket_code` | VARCHAR(20) | NULL |
| `match_no` | INT | NOT NULL |
| `home_team_id` | BIGINT UNSIGNED | NULL |
| `away_team_id` | BIGINT UNSIGNED | NULL |
| `home_source` | VARCHAR(30) | NULL |
| `away_source` | VARCHAR(30) | NULL |
| `field_id` | BIGINT UNSIGNED | NULL |
| `scheduled_at` | DATETIME | NULL |
| `scheduled_end_at` | DATETIME | NULL |
| `status` | VARCHAR(30) | NOT NULL |
| `status_before_interrupt` | VARCHAR(30) | NULL |
| `home_jersey_set` | VARCHAR(5) | NULL |
| `away_jersey_set` | VARCHAR(5) | NULL |
| `half_duration_s` | INT | NOT NULL |
| `period` | SMALLINT | NOT NULL DEFAULT 0 |
| `period_started_ms` | BIGINT | NULL |
| `period_elapsed_ms` | BIGINT | NOT NULL DEFAULT 0 |
| `is_paused` | TINYINT | NOT NULL DEFAULT 0 |
| `kickoff_at` | DATETIME | NULL |
| `ended_at` | DATETIME | NULL |
| `home_score` | INT | NOT NULL DEFAULT 0 |
| `away_score` | INT | NOT NULL DEFAULT 0 |
| `so_home` | INT | NULL |
| `so_away` | INT | NULL |
| `winner_team_id` | BIGINT UNSIGNED | NULL |
| `loser_team_id` | BIGINT UNSIGNED | NULL |
| `result_type` | VARCHAR(20) | NULL |
| `result_version` | INT | NOT NULL DEFAULT 1 |
| `interruption_reason` | VARCHAR(255) | NULL |
| `finalized_at` | DATETIME | NULL |
| `finalized_by` | BIGINT UNSIGNED | NULL |
| `reopen_count` | INT | NOT NULL DEFAULT 0 |
| `is_published` | TINYINT | NOT NULL DEFAULT 1 |
| `version` | INT | NOT NULL DEFAULT 1 |
| `created_at` | DATETIME | NOT NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_match_public UNIQUE (public_id)`; `CONSTRAINT uq_match_no UNIQUE (category_id, match_no)`; `CONSTRAINT fk_match_category FOREIGN KEY (category_id) REFERENCES categories(id)`; `CONSTRAINT fk_match_home FOREIGN KEY (home_team_id) REFERENCES teams(id)`; `CONSTRAINT fk_match_away FOREIGN KEY (away_team_id) REFERENCES teams(id)`; `CONSTRAINT fk_match_field FOREIGN KEY (field_id) REFERENCES fields(id)`

## `marshal_assignments`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `user_id` | BIGINT UNSIGNED | NOT NULL |
| `assigned_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_ma UNIQUE (match_id, user_id)`; `CONSTRAINT fk_ma_match FOREIGN KEY (match_id) REFERENCES matches(id)`; `CONSTRAINT fk_ma_user FOREIGN KEY (user_id) REFERENCES users(id)`

## `checkin_sessions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `venue_id` | BIGINT UNSIGNED | NOT NULL |
| `checkin_day` | DATE | NOT NULL |
| `secret_enc` | TEXT | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `opened_by` | BIGINT UNSIGNED | NOT NULL |
| `opened_at` | DATETIME | NOT NULL |
| `closes_at` | DATETIME | NOT NULL |
| `closed_at` | DATETIME | NULL |

Constraints: `CONSTRAINT uq_cs_public UNIQUE (public_id)`; `CONSTRAINT fk_cs_venue FOREIGN KEY (venue_id) REFERENCES venues(id)`

## `checkin_scans`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `session_id` | BIGINT UNSIGNED | NOT NULL |
| `scan_token_hash` | CHAR(64) | NOT NULL |
| `qr_slot` | BIGINT | NOT NULL |
| `device_hash` | CHAR(64) | NOT NULL |
| `location_ok` | TINYINT | NOT NULL DEFAULT 0 |
| `distance_m` | INT | NULL |
| `created_at` | DATETIME | NOT NULL |
| `location_deadline` | DATETIME | NOT NULL |
| `entry_deadline` | DATETIME | NULL |
| `used_at` | DATETIME | NULL |
| `outcome` | VARCHAR(20) | NULL |

Constraints: `CONSTRAINT uq_scan_token UNIQUE (scan_token_hash)`; `CONSTRAINT fk_scan_session FOREIGN KEY (session_id) REFERENCES checkin_sessions(id)`

## `attendance`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `checkin_day` | DATE | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `method` | VARCHAR(10) | NOT NULL |
| `session_id` | BIGINT UNSIGNED | NULL |
| `device_key` | CHAR(64) | NULL |
| `recorded_by` | BIGINT UNSIGNED | NULL |
| `reason` | VARCHAR(255) | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_att_player_day UNIQUE (checkin_day, registration_id)`; `CONSTRAINT uq_att_device_day UNIQUE (checkin_day, device_key)`; `CONSTRAINT fk_att_reg FOREIGN KEY (registration_id) REFERENCES player_registrations(id)`

## `lineups`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `version` | INT | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `goalkeeper_registration_id` | BIGINT UNSIGNED | NOT NULL |
| `submitted_by` | BIGINT UNSIGNED | NOT NULL |
| `submitted_at` | DATETIME | NOT NULL |
| `decided_at` | DATETIME | NULL |
| `confirmed_by_user_id` | BIGINT UNSIGNED | NULL |
| `confirmed_by_registration_id` | BIGINT UNSIGNED | NULL |
| `decision_note` | VARCHAR(255) | NULL |

Constraints: `CONSTRAINT uq_lineup_version UNIQUE (match_id, team_id, version)`; `CONSTRAINT fk_lineup_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `lineup_players`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `lineup_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |

Constraints: `CONSTRAINT uq_lp UNIQUE (lineup_id, registration_id)`; `CONSTRAINT fk_lp_lineup FOREIGN KEY (lineup_id) REFERENCES lineups(id)`

## `match_player_states`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `state` | VARCHAR(20) | NOT NULL |
| `started` | TINYINT | NOT NULL DEFAULT 0 |
| `is_goalkeeper` | TINYINT | NOT NULL DEFAULT 0 |
| `first_half_locked` | TINYINT | NOT NULL DEFAULT 0 |
| `fill_vacancy` | TINYINT | NOT NULL DEFAULT 0 |

Constraints: `CONSTRAINT uq_mps UNIQUE (match_id, registration_id)`; `CONSTRAINT fk_mps_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `match_participation`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `in_period` | SMALLINT | NOT NULL |
| `in_elapsed_s` | INT | NOT NULL |
| `out_period` | SMALLINT | NULL |
| `out_elapsed_s` | INT | NULL |

Constraints: `CONSTRAINT fk_mp_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `match_events`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `seq` | INT | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NULL |
| `registration_id` | BIGINT UNSIGNED | NULL |
| `related_registration_id` | BIGINT UNSIGNED | NULL |
| `etype` | VARCHAR(30) | NOT NULL |
| `period` | SMALLINT | NOT NULL |
| `elapsed_s` | INT | NULL |
| `minute_display` | SMALLINT | NULL |
| `server_ts_ms` | BIGINT | NOT NULL |
| `client_op_id` | CHAR(36) | NULL |
| `status` | VARCHAR(10) | NOT NULL DEFAULT 'active' |
| `corrects_event_id` | BIGINT UNSIGNED | NULL |
| `void_reason` | VARCHAR(255) | NULL |
| `voided_by` | BIGINT UNSIGNED | NULL |
| `voided_at` | DATETIME | NULL |
| `note` | VARCHAR(255) | NULL |
| `meta_json` | TEXT | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_event_public UNIQUE (public_id)`; `CONSTRAINT uq_event_seq UNIQUE (match_id, seq)`; `CONSTRAINT uq_event_client_op UNIQUE (client_op_id)`; `CONSTRAINT fk_event_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `substitution_opportunities`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `kind` | VARCHAR(10) | NOT NULL |
| `opportunity_no` | INT | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `period` | SMALLINT | NOT NULL |
| `elapsed_s` | INT | NOT NULL |
| `reason` | VARCHAR(255) | NULL |
| `client_op_id` | CHAR(36) | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_subop_client UNIQUE (client_op_id)`; `CONSTRAINT fk_subop_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `substitution_items`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `opportunity_id` | BIGINT UNSIGNED | NOT NULL |
| `out_registration_id` | BIGINT UNSIGNED | NULL |
| `in_registration_id` | BIGINT UNSIGNED | NOT NULL |
| `fills_vacancy` | TINYINT | NOT NULL DEFAULT 0 |

Constraints: `CONSTRAINT fk_subitem_op FOREIGN KEY (opportunity_id) REFERENCES substitution_opportunities(id)`

## `suspensions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `stype` | VARCHAR(20) | NOT NULL |
| `matches_total` | INT | NOT NULL |
| `matches_served` | INT | NOT NULL DEFAULT 0 |
| `source` | VARCHAR(20) | NOT NULL |
| `source_match_id` | BIGINT UNSIGNED | NULL |
| `auto_key` | VARCHAR(80) | NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `reason` | VARCHAR(255) | NULL |
| `created_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_susp_auto UNIQUE (auto_key)`; `CONSTRAINT fk_susp_reg FOREIGN KEY (registration_id) REFERENCES player_registrations(id)`

## `suspension_service`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `suspension_id` | BIGINT UNSIGNED | NOT NULL |
| `match_id` | BIGINT UNSIGNED | NOT NULL |

Constraints: `CONSTRAINT uq_ss UNIQUE (suspension_id, match_id)`; `CONSTRAINT fk_ss_susp FOREIGN KEY (suspension_id) REFERENCES suspensions(id)`

## `blacklists`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `target_type` | VARCHAR(10) | NOT NULL |
| `identity_id` | BIGINT UNSIGNED | NULL |
| `school_id` | BIGINT UNSIGNED | NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `starts_at` | DATETIME | NOT NULL |
| `ends_at` | DATETIME | NOT NULL |
| `revoked_at` | DATETIME | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

## `sanctions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `target_type` | VARCHAR(10) | NOT NULL |
| `target_id` | BIGINT UNSIGNED | NOT NULL |
| `stype` | VARCHAR(20) | NOT NULL |
| `ref_id` | BIGINT UNSIGNED | NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `incident_id` | BIGINT UNSIGNED | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

## `penalty_shootouts`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `initial_kicks` | INT | NOT NULL |
| `sudden_death` | TINYINT | NOT NULL |
| `first_team_id` | BIGINT UNSIGNED | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `winner_team_id` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_so_match UNIQUE (match_id)`; `CONSTRAINT fk_so_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `penalty_kicks`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `shootout_id` | BIGINT UNSIGNED | NOT NULL |
| `seq` | INT | NOT NULL |
| `round_no` | INT | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `scored` | TINYINT | NOT NULL |
| `client_op_id` | CHAR(36) | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_pk_round UNIQUE (shootout_id, team_id, round_no)`; `CONSTRAINT uq_pk_seq UNIQUE (shootout_id, seq)`; `CONSTRAINT uq_pk_client UNIQUE (client_op_id)`; `CONSTRAINT fk_pk_so FOREIGN KEY (shootout_id) REFERENCES penalty_shootouts(id)`

## `result_confirmations`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `result_version` | INT | NOT NULL |
| `decision` | VARCHAR(10) | NOT NULL |
| `reason` | VARCHAR(255) | NULL |
| `user_id` | BIGINT UNSIGNED | NOT NULL |
| `via_admin_exception` | TINYINT | NOT NULL DEFAULT 0 |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_rc UNIQUE (match_id, team_id, result_version)`; `CONSTRAINT fk_rc_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `point_deductions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `points` | INT | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `voided_at` | DATETIME | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT fk_pd_team FOREIGN KEY (team_id) REFERENCES teams(id)`

## `lots_draws`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `group_id` | BIGINT UNSIGNED | NOT NULL |
| `team_ids_key` | VARCHAR(255) | NOT NULL |
| `order_json` | TEXT | NOT NULL |
| `reason` | VARCHAR(255) | NOT NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_lots UNIQUE (group_id, team_ids_key)`

## `awards`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `category_id` | BIGINT UNSIGNED | NOT NULL |
| `atype` | VARCHAR(30) | NOT NULL |
| `division` | VARCHAR(10) | NULL |
| `team_id` | BIGINT UNSIGNED | NULL |
| `registration_id` | BIGINT UNSIGNED | NULL |
| `value_text` | VARCHAR(120) | NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `note` | VARCHAR(255) | NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `updated_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_award UNIQUE (category_id, atype, division)`; `CONSTRAINT fk_award_category FOREIGN KEY (category_id) REFERENCES categories(id)`

## `certificates`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `verify_ref` | CHAR(32) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `identity_id` | BIGINT UNSIGNED | NOT NULL |
| `registration_id` | BIGINT UNSIGNED | NOT NULL |
| `ctype` | VARCHAR(20) | NOT NULL |
| `award_id` | BIGINT UNSIGNED | NULL |
| `title` | VARCHAR(160) | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `issued_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_cert_public UNIQUE (public_id)`; `CONSTRAINT uq_cert_verify UNIQUE (verify_ref)`; `CONSTRAINT uq_cert_unique UNIQUE (registration_id, ctype, award_id)`

## `appeals`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `suspension_id` | BIGINT UNSIGNED | NOT NULL |
| `reason` | TEXT | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `decision_note` | TEXT | NULL |
| `submitted_by` | BIGINT UNSIGNED | NOT NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `decided_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_appeal_public UNIQUE (public_id)`; `CONSTRAINT fk_appeal_susp FOREIGN KEY (suspension_id) REFERENCES suspensions(id)`

## `protests`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `team_id` | BIGINT UNSIGNED | NOT NULL |
| `match_id` | BIGINT UNSIGNED | NOT NULL |
| `reason` | TEXT | NOT NULL |
| `fee_sen` | BIGINT | NOT NULL |
| `payment_submission_id` | BIGINT UNSIGNED | NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `decision_note` | TEXT | NULL |
| `submitted_by` | BIGINT UNSIGNED | NOT NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `decided_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_protest_public UNIQUE (public_id)`; `CONSTRAINT uq_protest_team_match UNIQUE (team_id, match_id)`; `CONSTRAINT fk_protest_match FOREIGN KEY (match_id) REFERENCES matches(id)`

## `incidents`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `edition_id` | BIGINT UNSIGNED | NOT NULL |
| `match_id` | BIGINT UNSIGNED | NULL |
| `itype` | VARCHAR(30) | NOT NULL |
| `description` | TEXT | NOT NULL |
| `status` | VARCHAR(20) | NOT NULL |
| `decision_note` | TEXT | NULL |
| `reported_by` | BIGINT UNSIGNED | NOT NULL |
| `decided_by` | BIGINT UNSIGNED | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_incident_public UNIQUE (public_id)`

## `case_evidence`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `case_type` | VARCHAR(10) | NOT NULL |
| `case_id` | BIGINT UNSIGNED | NOT NULL |
| `document_id` | BIGINT UNSIGNED | NOT NULL |

Constraints: `CONSTRAINT fk_ce_doc FOREIGN KEY (document_id) REFERENCES documents(id)`

## `notifications`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `user_id` | BIGINT UNSIGNED | NOT NULL |
| `ntype` | VARCHAR(40) | NOT NULL |
| `title` | VARCHAR(160) | NOT NULL |
| `body` | VARCHAR(500) | NULL |
| `link` | VARCHAR(200) | NULL |
| `dedupe_key` | CHAR(64) | NOT NULL |
| `read_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_notif_dedupe UNIQUE (dedupe_key)`; `CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id)`

## `delivery_queue`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `channel` | VARCHAR(10) | NOT NULL |
| `user_id` | BIGINT UNSIGNED | NULL |
| `identity_id` | BIGINT UNSIGNED | NULL |
| `template` | VARCHAR(40) | NOT NULL |
| `payload_json` | TEXT | NOT NULL |
| `dedupe_key` | CHAR(64) | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `attempts` | INT | NOT NULL DEFAULT 0 |
| `next_attempt_at` | DATETIME | NOT NULL |
| `last_error` | VARCHAR(255) | NULL |
| `created_at` | DATETIME | NOT NULL |
| `sent_at` | DATETIME | NULL |

Constraints: `CONSTRAINT uq_delivery_dedupe UNIQUE (dedupe_key)`

## `push_subscriptions`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `user_id` | BIGINT UNSIGNED | NOT NULL |
| `endpoint_hash` | CHAR(64) | NOT NULL |
| `endpoint` | TEXT | NOT NULL |
| `p256dh` | VARCHAR(200) | NOT NULL |
| `auth_secret` | VARCHAR(100) | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_push_endpoint UNIQUE (endpoint_hash)`; `CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id)`

## `announcements`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NULL |
| `title_ms` | VARCHAR(160) | NOT NULL |
| `title_en` | VARCHAR(160) | NOT NULL |
| `body_ms` | TEXT | NOT NULL |
| `body_en` | TEXT | NOT NULL |
| `audience` | VARCHAR(20) | NOT NULL |
| `audience_ids` | VARCHAR(500) | NULL |
| `is_public` | TINYINT | NOT NULL DEFAULT 0 |
| `is_pinned` | TINYINT | NOT NULL DEFAULT 0 |
| `published_at` | DATETIME | NULL |
| `created_by` | BIGINT UNSIGNED | NOT NULL |
| `created_at` | DATETIME | NOT NULL |

## `sponsors`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `edition_id` | BIGINT UNSIGNED | NULL |
| `name` | VARCHAR(120) | NOT NULL |
| `tier` | VARCHAR(20) | NOT NULL |
| `logo_path` | VARCHAR(200) | NULL |
| `url` | VARCHAR(255) | NULL |
| `sort_order` | INT | NOT NULL DEFAULT 0 |
| `is_active` | TINYINT | NOT NULL DEFAULT 1 |

## `integration_outbox`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `idempotency_key` | CHAR(64) | NOT NULL |
| `kind` | VARCHAR(20) | NOT NULL |
| `target_ref` | VARCHAR(64) | NOT NULL |
| `payload_enc` | MEDIUMTEXT | NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `attempts` | INT | NOT NULL DEFAULT 0 |
| `next_attempt_at` | DATETIME | NOT NULL |
| `last_error` | VARCHAR(255) | NULL |
| `created_at` | DATETIME | NOT NULL |
| `done_at` | DATETIME | NULL |

Constraints: `CONSTRAINT uq_outbox_idem UNIQUE (idempotency_key)`

## `data_requests`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `public_id` | CHAR(26) | NOT NULL |
| `identity_id` | BIGINT UNSIGNED | NOT NULL |
| `rtype` | VARCHAR(15) | NOT NULL |
| `details_enc` | TEXT | NOT NULL |
| `status` | VARCHAR(15) | NOT NULL |
| `submitted_via` | VARCHAR(15) | NOT NULL |
| `handled_by` | BIGINT UNSIGNED | NULL |
| `handled_at` | DATETIME | NULL |
| `outcome_note` | VARCHAR(255) | NULL |
| `created_at` | DATETIME | NOT NULL |

Constraints: `CONSTRAINT uq_dr_public UNIQUE (public_id)`

## `job_runs`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `job` | VARCHAR(40) | NOT NULL |
| `started_at` | DATETIME | NOT NULL |
| `finished_at` | DATETIME | NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `note` | VARCHAR(500) | NULL |

## `backups`

| Column | Type | Constraints / default |
|---|---|---|
| `id` | BIGINT UNSIGNED | NOT NULL AUTO_INCREMENT PRIMARY KEY |
| `file_name` | VARCHAR(120) | NOT NULL |
| `size_bytes` | BIGINT | NOT NULL |
| `sha256` | CHAR(64) | NOT NULL |
| `status` | VARCHAR(10) | NOT NULL |
| `verified_at` | DATETIME | NULL |
| `created_at` | DATETIME | NOT NULL |

## `schema_migrations`

| Column | Type | Constraints / default |
|---|---|---|
| `version` | VARCHAR(40) | NOT NULL PRIMARY KEY |
| `applied_at` | DATETIME | NOT NULL |

