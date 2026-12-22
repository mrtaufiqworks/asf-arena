# ASF ARENA — Assumptions Register & Open Decisions

Items below were **not** explicitly confirmed by the organisers, or the sources were ambiguous. Each has a safe, configurable default. Items listed in `RulesService::POLICY_DEFAULTS` **block activation of a new edition** until an Admin marks them as reviewed (*Editions → Policies to review*), so they cannot silently go live.

| # | Topic | Default implemented | Why / source | Where to change | Blocks activation |
|---|---|---|---|---|---|
| AS-01 | Fewer than 9 players on the field (injuries/red cards) | Match is **interrupted for Admin review**; no automatic walkover | Susulan D02 says "not an automatic walkover" but does not say what happens | Admin match page: apply decision / resume | Yes (`below_minimum_action`) |
| AS-02 | Shoot-out still level after initial kicks | **Sudden death** | Susulan F04 "akan ada result" implies continuation | Rules: `shootout_sudden_death` | Yes |
| AS-03 | Shoot-out takers | Any player in the team's match squad except sent-off or suspended players | Susulan F05 "sesiapa dari team dia" | Rules: `shootout_eligibility` | Yes |
| AS-04 | Fair Play points | Yellow 1, second yellow 3, direct red 4, yellow then direct red 5; lowest wins; ties → Admin | Susulan G05 says "system" but no weights given | Rules: fair-play weights | Yes |
| AS-05 | Slot allocation when demand exceeds 16 | Verified payment first, then submission time; others waitlisted | C07 allows a waitlist; order not specified | Rules: `slot_allocation` | Yes |
| AS-06 | Third-place match duration and kicks | 15 + 15 min; 5 initial kicks | M02/M09 do not mention the 3rd-place match | Rules: durations / kicks | Yes |
| AS-07 | Do walkovers count towards serving suspensions? | **No** | L08/L09 answered "tidak" for both winner and loser | Rules: `walkovers_count_for_discipline` | Yes |
| AS-08 | Private vault retention | 730 days after the edition ends | Only document retention (180 days) was specified (W16) | System → Retention | No |
| AS-09 | Check-in location accuracy limit | GPS accuracy must be ≤ 500 m in addition to the 300 m radius | Prevents coarse IP-based locations from passing | Code constant in `CheckinService::locate` | No |
| AS-10 | Previous QR slot | Accepted for one extra rotation (≈10–20 s) so scans at the boundary don't fail | Usability | `CheckinService::scan` | No |
| AS-11 | Login lockout | Account locked after 5 consecutive failures (configurable), lock 15–60 min progressive; rate limits 10 attempts per account and 20 per IP per 15 min | Not specified | System → Security | No |
| AS-12 | Session lifetime | 30 min idle, 12 h absolute; re-authentication for sensitive actions valid 5 min | Not specified | `.env` | No |
| AS-13 | Upload limits | Documents/images 5 MB (G07); protest video 50 MB | Video size not specified | `.env VIDEO_MAX_MB` | No |
| AS-14 | Visual theme | Navy #0B1F3A + gold #C8A24A, light/dark | The ASF 2027 poster (X03) was not provided | System → Branding (logo, banner, colours) | No |
| AS-15 | Domain layout | Production at `fiestav1.my` (Susulan H06); Testing at `testing.fiestav1.my` (assumed) | Testing host not specified | `.env APP_URL` | No |
| AS-16 | Blacklist duration | Fixed period chosen per case (no default lifetime) | Susulan E04 | Discipline → Blacklist | No |
| AS-17 | Schedule buffer between matches on a field | 10 min (auto-scheduler only; manual scheduling not restricted) | P07 says no minimum rest for teams; field turnover still needed | Rules: `schedule_buffer_minutes` | No |
| AS-18 | Certificates timing | Generated and published when an Admin enables them for an edition | Q08 "bila admin dah set" | Awards → Certificates | No |
| AS-19 | SPM index number | Free text (required, up to 40 characters), no format check; stored encrypted in the vault | Susulan A05 | `PlayerRules` | No |
| AS-20 | Both teams absent in a **knockout** | Admin must decide (no team advances automatically) | M14 says unlikely; F03 covers group stage only | Admin match decision | No |

## Superseded or conflicting answers (resolved)

| Conflict | Resolution |
|---|---|
| B05/B06 (Vice Captain account) vs R01 / Susulan A01 | No Vice Captain account. |
| D09 (2-day slot reservation) vs Susulan B02 | Payment evidence is required at team registration; no reservation timer. |
| N01.14 (Man of the Match) vs Q01.09/Q07 and Susulan F06 | No Man of the Match. |
| N02 (unanswered) vs Susulan F01 | Event minute recorded automatically but optional. |
| M01 "30 minit" | Interpreted as 15 + 15 (stated in the answer). Final 30 + 30. |
| D10 vs Susulan B03 | No refunds after withdrawal or non-payment; slot released. |
| Master prompt items not present in the checklist | Master prompt prevails (e.g. Argon2id, MFA for Admins, encrypted vault, audit hash chain). |

## Items intentionally not built (decisions)
Formation selection (I05), on-field captain (I07), position-swap records (J08), clean sheets (N08), Man of the Match (Q07), Best Defender/Midfielder/Forward, Best Captain, Team of the Tournament, gallery and suspended-players page (S01), WhatsApp notifications (T03), payment gateway (D04), extra time/injury time (M04, M08), player accounts (R02), Finance/Registration/Discipline officer roles, referee and medic roles (R01).
