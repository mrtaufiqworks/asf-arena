# ASF ARENA — Entity Relationship Diagram

Generated from foreign keys in `database/schema/mysql.sql`. Render with any Mermaid viewer (GitHub renders it natively).

```mermaid
erDiagram
  settings {
    varchar skey
    text svalue
    datetime updated_at
    bigintunsigned updated_by
  }
  permissions {
    varchar code
    varchar description
  }
  role_permissions {
    bigintunsigned id
    varchar role
    varchar permission_code
  }
  identities {
    bigintunsigned id
    char public_id
    char mykad_fp
    smallint fp_key_version
    smallint birth_year
    varchar full_name
    char vault_ref
    varchar sync_status
  }
  users {
    bigintunsigned id
    char public_id
    varchar role
    varchar display_name
    char email_lookup
    varchar email_hint
    char vault_ref
    varchar status
  }
  auth_credentials {
    bigintunsigned user_id
    varchar password_hash
    datetime password_changed_at
    text mfa_secret_enc
    text mfa_pending_secret_enc
    text mfa_recovery_hashes
    bigint mfa_last_counter
    int failed_count
  }
  user_permissions {
    bigintunsigned id
    bigintunsigned user_id
    varchar permission_code
    varchar effect
    bigintunsigned granted_by
    datetime created_at
  }
  email_tokens {
    bigintunsigned id
    bigintunsigned user_id
    bigintunsigned identity_id
    varchar purpose
    char token_hash
    datetime expires_at
    datetime used_at
    int attempts
  }
  sessions {
    char id
    bigintunsigned user_id
    mediumtext data
    char ip_hash
    varchar user_agent
    bigint created_at
    bigint last_activity
  }
  rate_limits {
    char bucket
    bigint window_start
    int hits
  }
  audit_logs {
    bigintunsigned id
    datetime occurred_at
    bigintunsigned actor_user_id
    varchar actor_role
    varchar action
    varchar resource_type
    varchar resource_id
    bigintunsigned edition_id
  }
  editions {
    bigintunsigned id
    char public_id
    smallint year
    varchar name
    varchar status
    tinyint is_published
    tinyint is_historical
    date start_date
  }
  competition_rule_versions {
    bigintunsigned id
    bigintunsigned edition_id
    bigintunsigned category_id
    int version
    mediumtext rules_json
    varchar note
    bigintunsigned created_by
    datetime created_at
  }
  categories {
    bigintunsigned id
    bigintunsigned edition_id
    varchar code
    varchar name
    smallint birth_year
    int max_teams
    int group_count
    int teams_per_group
  }
  registration_windows {
    bigintunsigned id
    bigintunsigned edition_id
    varchar wtype
    datetime starts_at
    datetime ends_at
  }
  schools {
    bigintunsigned id
    varchar name
    varchar name_normalized
    varchar school_type
    varchar state
    tinyint is_active
    datetime created_at
  }
  school_aliases {
    bigintunsigned id
    bigintunsigned school_id
    varchar alias
    varchar alias_normalized
  }
  documents {
    bigintunsigned id
    char public_id
    varchar owner_type
    bigintunsigned owner_id
    varchar category
    varchar store
    varchar store_ref
    varchar mime
  }
  consents {
    bigintunsigned id
    bigintunsigned identity_id
    bigintunsigned edition_id
    varchar ctype
    tinyint granted
    varchar text_version
    datetime recorded_at
    varchar recorded_via
  }
  teams {
    bigintunsigned id
    char public_id
    bigintunsigned edition_id
    bigintunsigned category_id
    bigintunsigned school_id
    varchar name
    varchar logo_path
    bigintunsigned logo_document_id
  }
  team_window_overrides {
    bigintunsigned id
    bigintunsigned team_id
    varchar wtype
    datetime open_until
    varchar reason
    bigintunsigned created_by
    datetime created_at
  }
  captain_change_requests {
    bigintunsigned id
    bigintunsigned team_id
    bigintunsigned new_user_id
    varchar reason
    varchar status
    bigintunsigned requested_by
    bigintunsigned decided_by
    datetime decided_at
  }
  player_registrations {
    bigintunsigned id
    char public_id
    bigintunsigned edition_id
    bigintunsigned category_id
    bigintunsigned team_id
    bigintunsigned identity_id
    char vault_ref
    varchar classification
  }
  player_invitations {
    bigintunsigned id
    char public_id
    bigintunsigned team_id
    char token_hash
    varchar label
    bigintunsigned created_by
    datetime expires_at
    datetime used_at
  }
  player_amendments {
    bigintunsigned id
    char public_id
    bigintunsigned team_id
    bigintunsigned registration_id
    varchar atype
    text payload_json
    varchar reason
    varchar status
  }
  payment_submissions {
    bigintunsigned id
    char public_id
    bigintunsigned team_id
    varchar kind
    bigint amount_sen
    varchar method
    varchar reference_text
    varchar related_type
  }
  payment_evidence {
    bigintunsigned id
    bigintunsigned submission_id
    bigintunsigned document_id
  }
  ledger_entries {
    bigintunsigned id
    bigintunsigned team_id
    bigintunsigned edition_id
    varchar entry_type
    bigint amount_sen
    varchar source_type
    bigintunsigned source_id
    varchar note
  }
  receipts {
    bigintunsigned id
    char public_id
    varchar receipt_no
    bigintunsigned submission_id
    bigintunsigned team_id
    bigint amount_sen
    datetime issued_at
  }
  financial_penalties {
    bigintunsigned id
    bigintunsigned team_id
    bigint amount_sen
    varchar reason
    varchar status
    bigintunsigned created_by
    datetime created_at
  }
  refunds {
    bigintunsigned id
    bigintunsigned team_id
    varchar source_type
    bigintunsigned source_id
    bigint amount_sen
    varchar status
    varchar note
    bigintunsigned created_by
  }
  venues {
    bigintunsigned id
    bigintunsigned edition_id
    varchar name
    varchar address
    decimal lat
    decimal lng
    int checkin_radius_m
  }
  fields {
    bigintunsigned id
    bigintunsigned venue_id
    varchar code
    varchar name
    tinyint is_active
  }
  comp_groups {
    bigintunsigned id
    bigintunsigned category_id
    varchar code
    int sort_order
  }
  group_memberships {
    bigintunsigned id
    bigintunsigned group_id
    bigintunsigned team_id
    int draw_order
  }
  matches {
    bigintunsigned id
    char public_id
    bigintunsigned edition_id
    bigintunsigned category_id
    varchar stage
    varchar division
    bigintunsigned group_id
    varchar bracket_code
  }
  marshal_assignments {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned user_id
    bigintunsigned assigned_by
    datetime created_at
  }
  checkin_sessions {
    bigintunsigned id
    char public_id
    bigintunsigned edition_id
    bigintunsigned venue_id
    date checkin_day
    text secret_enc
    varchar status
    bigintunsigned opened_by
  }
  checkin_scans {
    bigintunsigned id
    bigintunsigned session_id
    char scan_token_hash
    bigint qr_slot
    char device_hash
    tinyint location_ok
    int distance_m
    datetime created_at
  }
  attendance {
    bigintunsigned id
    bigintunsigned edition_id
    date checkin_day
    bigintunsigned registration_id
    bigintunsigned team_id
    varchar method
    bigintunsigned session_id
    char device_key
  }
  lineups {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned team_id
    int version
    varchar status
    bigintunsigned goalkeeper_registration_id
    bigintunsigned submitted_by
    datetime submitted_at
  }
  lineup_players {
    bigintunsigned id
    bigintunsigned lineup_id
    bigintunsigned registration_id
  }
  match_player_states {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned team_id
    bigintunsigned registration_id
    varchar state
    tinyint started
    tinyint is_goalkeeper
    tinyint first_half_locked
  }
  match_participation {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned registration_id
    smallint in_period
    int in_elapsed_s
    smallint out_period
    int out_elapsed_s
  }
  match_events {
    bigintunsigned id
    char public_id
    bigintunsigned match_id
    int seq
    bigintunsigned team_id
    bigintunsigned registration_id
    bigintunsigned related_registration_id
    varchar etype
  }
  substitution_opportunities {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned team_id
    varchar kind
    int opportunity_no
    varchar status
    smallint period
    int elapsed_s
  }
  substitution_items {
    bigintunsigned id
    bigintunsigned opportunity_id
    bigintunsigned out_registration_id
    bigintunsigned in_registration_id
    tinyint fills_vacancy
  }
  suspensions {
    bigintunsigned id
    bigintunsigned edition_id
    bigintunsigned category_id
    bigintunsigned team_id
    bigintunsigned registration_id
    varchar stype
    int matches_total
    int matches_served
  }
  suspension_service {
    bigintunsigned id
    bigintunsigned suspension_id
    bigintunsigned match_id
  }
  blacklists {
    bigintunsigned id
    varchar target_type
    bigintunsigned identity_id
    bigintunsigned school_id
    varchar reason
    datetime starts_at
    datetime ends_at
    datetime revoked_at
  }
  sanctions {
    bigintunsigned id
    bigintunsigned edition_id
    varchar target_type
    bigintunsigned target_id
    varchar stype
    bigintunsigned ref_id
    varchar reason
    bigintunsigned incident_id
  }
  penalty_shootouts {
    bigintunsigned id
    bigintunsigned match_id
    int initial_kicks
    tinyint sudden_death
    bigintunsigned first_team_id
    varchar status
    bigintunsigned winner_team_id
    datetime created_at
  }
  penalty_kicks {
    bigintunsigned id
    bigintunsigned shootout_id
    int seq
    int round_no
    bigintunsigned team_id
    bigintunsigned registration_id
    tinyint scored
    char client_op_id
  }
  result_confirmations {
    bigintunsigned id
    bigintunsigned match_id
    bigintunsigned team_id
    int result_version
    varchar decision
    varchar reason
    bigintunsigned user_id
    tinyint via_admin_exception
  }
  point_deductions {
    bigintunsigned id
    bigintunsigned category_id
    bigintunsigned team_id
    int points
    varchar reason
    datetime voided_at
    bigintunsigned created_by
    datetime created_at
  }
  lots_draws {
    bigintunsigned id
    bigintunsigned group_id
    varchar team_ids_key
    text order_json
    varchar reason
    bigintunsigned created_by
    datetime created_at
  }
  awards {
    bigintunsigned id
    bigintunsigned edition_id
    bigintunsigned category_id
    varchar atype
    varchar division
    bigintunsigned team_id
    bigintunsigned registration_id
    varchar value_text
  }
  certificates {
    bigintunsigned id
    char public_id
    char verify_ref
    bigintunsigned edition_id
    bigintunsigned identity_id
    bigintunsigned registration_id
    varchar ctype
    bigintunsigned award_id
  }
  appeals {
    bigintunsigned id
    char public_id
    bigintunsigned team_id
    bigintunsigned suspension_id
    text reason
    varchar status
    text decision_note
    bigintunsigned submitted_by
  }
  protests {
    bigintunsigned id
    char public_id
    bigintunsigned team_id
    bigintunsigned match_id
    text reason
    bigint fee_sen
    bigintunsigned payment_submission_id
    varchar status
  }
  incidents {
    bigintunsigned id
    char public_id
    bigintunsigned edition_id
    bigintunsigned match_id
    varchar itype
    text description
    varchar status
    text decision_note
  }
  case_evidence {
    bigintunsigned id
    varchar case_type
    bigintunsigned case_id
    bigintunsigned document_id
  }
  notifications {
    bigintunsigned id
    bigintunsigned user_id
    varchar ntype
    varchar title
    varchar body
    varchar link
    char dedupe_key
    datetime read_at
  }
  delivery_queue {
    bigintunsigned id
    varchar channel
    bigintunsigned user_id
    bigintunsigned identity_id
    varchar template
    text payload_json
    char dedupe_key
    varchar status
  }
  push_subscriptions {
    bigintunsigned id
    bigintunsigned user_id
    char endpoint_hash
    text endpoint
    varchar p256dh
    varchar auth_secret
    datetime created_at
  }
  announcements {
    bigintunsigned id
    bigintunsigned edition_id
    varchar title_ms
    varchar title_en
    text body_ms
    text body_en
    varchar audience
    varchar audience_ids
  }
  sponsors {
    bigintunsigned id
    bigintunsigned edition_id
    varchar name
    varchar tier
    varchar logo_path
    varchar url
    int sort_order
    tinyint is_active
  }
  integration_outbox {
    bigintunsigned id
    char idempotency_key
    varchar kind
    varchar target_ref
    mediumtext payload_enc
    varchar status
    int attempts
    datetime next_attempt_at
  }
  data_requests {
    bigintunsigned id
    char public_id
    bigintunsigned identity_id
    varchar rtype
    text details_enc
    varchar status
    varchar submitted_via
    bigintunsigned handled_by
  }
  job_runs {
    bigintunsigned id
    varchar job
    datetime started_at
    datetime finished_at
    varchar status
    varchar note
  }
  backups {
    bigintunsigned id
    varchar file_name
    bigint size_bytes
    char sha256
    varchar status
    datetime verified_at
    datetime created_at
  }
  schema_migrations {
    varchar version
    datetime applied_at
  }
  permissions ||--o{ role_permissions : "permission_code"
  identities ||--o{ users : "identity_id"
  users ||--o{ auth_credentials : "user_id"
  users ||--o{ user_permissions : "user_id"
  permissions ||--o{ user_permissions : "permission_code"
  editions ||--o{ competition_rule_versions : "edition_id"
  editions ||--o{ categories : "edition_id"
  editions ||--o{ registration_windows : "edition_id"
  schools ||--o{ school_aliases : "school_id"
  identities ||--o{ consents : "identity_id"
  editions ||--o{ teams : "edition_id"
  categories ||--o{ teams : "category_id"
  schools ||--o{ teams : "school_id"
  users ||--o{ teams : "captain_user_id"
  teams ||--o{ team_window_overrides : "team_id"
  teams ||--o{ captain_change_requests : "team_id"
  teams ||--o{ player_registrations : "team_id"
  identities ||--o{ player_registrations : "identity_id"
  categories ||--o{ player_registrations : "category_id"
  teams ||--o{ player_invitations : "team_id"
  teams ||--o{ player_amendments : "team_id"
  teams ||--o{ payment_submissions : "team_id"
  payment_submissions ||--o{ payment_evidence : "submission_id"
  documents ||--o{ payment_evidence : "document_id"
  teams ||--o{ ledger_entries : "team_id"
  payment_submissions ||--o{ receipts : "submission_id"
  teams ||--o{ financial_penalties : "team_id"
  teams ||--o{ refunds : "team_id"
  editions ||--o{ venues : "edition_id"
  venues ||--o{ fields : "venue_id"
  categories ||--o{ comp_groups : "category_id"
  comp_groups ||--o{ group_memberships : "group_id"
  teams ||--o{ group_memberships : "team_id"
  categories ||--o{ matches : "category_id"
  teams ||--o{ matches : "home_team_id"
  teams ||--o{ matches : "away_team_id"
  fields ||--o{ matches : "field_id"
  matches ||--o{ marshal_assignments : "match_id"
  users ||--o{ marshal_assignments : "user_id"
  venues ||--o{ checkin_sessions : "venue_id"
  checkin_sessions ||--o{ checkin_scans : "session_id"
  player_registrations ||--o{ attendance : "registration_id"
  matches ||--o{ lineups : "match_id"
  lineups ||--o{ lineup_players : "lineup_id"
  matches ||--o{ match_player_states : "match_id"
  matches ||--o{ match_participation : "match_id"
  matches ||--o{ match_events : "match_id"
  matches ||--o{ substitution_opportunities : "match_id"
  substitution_opportunities ||--o{ substitution_items : "opportunity_id"
  player_registrations ||--o{ suspensions : "registration_id"
  suspensions ||--o{ suspension_service : "suspension_id"
  matches ||--o{ penalty_shootouts : "match_id"
  penalty_shootouts ||--o{ penalty_kicks : "shootout_id"
  matches ||--o{ result_confirmations : "match_id"
  teams ||--o{ point_deductions : "team_id"
  categories ||--o{ awards : "category_id"
  suspensions ||--o{ appeals : "suspension_id"
  matches ||--o{ protests : "match_id"
  documents ||--o{ case_evidence : "document_id"
  users ||--o{ notifications : "user_id"
  users ||--o{ push_subscriptions : "user_id"
```

Only the first 8 columns of each table are shown in the diagram; see DATA_DICTIONARY.md for full definitions.
