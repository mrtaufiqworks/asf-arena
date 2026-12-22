# ASF ARENA — JSON API

The application is server-rendered; JSON endpoints exist for live data, the Marshal console, check-in and notifications. The complete route list with guards is in `API_ROUTES.md`.

## Conventions
* Base URL: the site origin (e.g. `https://fiestav1.my`). Same-origin only; no CORS.
* Authentication: session cookie (`asf_sid`). State-changing calls require header `X-CSRF-Token: <token from <meta name="csrf-token">>` and `Content-Type: application/json`.
* Errors: `{"ok": false, "error": "<translated message>", "code": "<rule.key>"}` with HTTP 4xx; validation errors: `422` + `{"fields": {"field": ["message"]}}`; step-up needed: `403` + `"code": "step_up"`.
* Times are UTC; `*_ms` values are epoch milliseconds from the server clock.

## Public (no session, cacheable, PII-free)
### `GET /api/public/live?edition=YYYY`
Matches that are live or changed in the last 30 minutes. Supports `If-None-Match` → `304`.
```json
{"server_ms": 1800000000000, "matches": [{"pid": "01J…", "no": 12, "stage": "group", "division": null, "status": "second_half", "version": 41,
  "scheduled_at": "2027-03-01 01:30:00", "home": {"name": "…", "logo": "/media/logos/….png", "score": 2, "so": null}, "away": {…},
  "clock": {"seconds": 1234, "running": true, "half": 900, "period": 2, "server_ms": 1800000000000},
  "events": [{"id": "01J…", "seq": 3, "type": "goal", "side": "home", "minute": 7, "player": "NAME", "related": null, "jersey": 10}], "finalized": false}]}
```
### `GET /api/public/match/{publicId}`
Same object for one match plus confirmed line-ups (`home.lineup[]`, `home.subs[]`: name, jersey, state, gk, import flag).

## Marshal console (roles: Super Admin/Admin/Marshal; permission `match.operate`; Marshal must be assigned unless `match.operate_any`)
| Method & path | Body | Notes |
|---|---|---|
| `GET /api/match/{id}/console?v={version}` | — | Returns `{"ok":true,"state":{…}}` or `{"ok":true,"unchanged":true,"version":n}` when `v` equals the current version |
| `POST /api/match/{id}/prepare` | `{"home_set":"home|away","away_set":"home|away"}` | Kit selection; moves status to `preparation` |
| `POST /api/match/{id}/lineup` | `{"team_id":1,"starters":[ids…],"goalkeeper":id}` | 9–11 starters; GK among starters; players must be eligible & checked in |
| `POST /api/match/{id}/lineup-teammate` | `{"lineup_id":1,"teammate_id":id,"reason":"…"}` | Confirmation by a teammate when the captain is absent |
| `POST /api/match/{id}/control` | `{"action":"kickoff|pause|resume|end_period|second_half|interrupt|resume_interruption|finalize", "reason":"…", "half_minutes":"…"}` | `interrupt`/`resume_interruption` need `reason`; `finalize` with reason only for Admins on disputed results |
| `POST /api/match/{id}/event` | `{"type":"goal|own_goal|penalty_goal|penalty_missed|yellow|second_yellow|red|injury|misconduct","team_id":1,"registration_id":id,"related_id":id|null,"note":"…","leaves_field":0|1,"client_op_id":"uuid"}` | Idempotent per `client_op_id`; minute from server clock |
| `POST /api/match/{id}/event/void` | `{"event_id":id,"reason":"…"}` | Recalculates score, states and discipline |
| `POST /api/match/{id}/substitution` | `{"team_id":1,"kind":"normal|injury|fill","pairs":[{"out":id|null,"in":id}],"reason":"…","client_op_id":"uuid"}` | Atomic; quota/no re-entry/vacancy rules enforced |
| `POST /api/match/{id}/substitution/revert` | `{"opportunity_id":id,"reason":"…"}` | Latest opportunity only |
| `POST /api/match/{id}/shootout` | `{"action":"start","first_team_id":1}` · `{"action":"kick","team_id":1,"registration_id":id,"scored":1,"client_op_id":"uuid"}` · `{"action":"void_last","reason":"…"}` | |

`state` object (abridged): `id, no, stage, status, version, period, paused, half, clock{seconds,running,half,period,server_ms}, score[h,a], so[h,a], interruption, teams.home|away{id,name,colours,jersey_set,lineup{id,version,status,players[],gk,note},roster[{id,name,n,photo,state,started,gk,locked,reason,import,captain}],quota{normal_used,normal_max,normal_left,vacancies,on_field},confirmed}, suggest{home,away,clash}, events[…], subs[…], shootout{status,first_team_id,initial,winner_team_id,kicks[]}, can_admin, confirmations_complete, server_ms`. Roster entries never include MyKad, phone or e-mail.

## Check-in
| Method & path | Who | Notes |
|---|---|---|
| `GET /c/{qrToken}` | Player | Validates the rotating token; starts a 60 s scan session in the player's cookie session; redirects to `/checkin` |
| `POST /checkin/locate` | Player | `{"lat":3.07,"lng":101.51,"accuracy":20}` → `{"ok":true}` or `403 checkin.outside_radius / checkin.location_imprecise` |
| `POST /checkin/submit` | Player (form) | `mykad` field; generic failure message on mismatch |
| `GET /api/checkin/{sessionId}/token` | Staff (`checkin.operate`) | `{"open":true,"url":"https://…/c/…","expires_in":7,"rotate":10,"count":53}` |
| `GET /api/checkin/manual-search?team_id=&q=` | Staff (`checkin.manual`) | Name/jersey search → `{"rows":[{id,name,team,home,away,photo,eligibility,checked}]}` |
| `POST /api/checkin/manual` | Staff (`checkin.manual`) | `{"registration_id":id,"reason":"…"}` |

## Account
| Method & path | Notes |
|---|---|
| `GET /api/notifications/latest` | `{"title","body","link","unread"}` — used by the service worker after a payload-less push |
| `POST /api/push/subscribe` | `{"endpoint":"https://…","keys":{"p256dh":"…","auth":"…"}}` (known push-service hosts only) |
| `POST /api/push/unsubscribe` | `{"endpoint":"…"}` |
| `GET /api/captain/attendance` | Captain: today's check-in status of own squad |
