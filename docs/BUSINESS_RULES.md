# ASF ARENA — Business Rules (as implemented)

Source priority used when sources disagreed: **Master prompt > Soalan Susulan (follow-up answers) > Requirements Checklist**. ASF rules are not merged with FF ARENA rules. Values marked ⚙ are stored per edition/category in a versioned rule set (`competition_rule_versions`) and can be changed by an Admin with a mandatory reason; finalized matches are not re-scored by later rule changes. Items marked 🔶 are configurable defaults that still need organiser confirmation (see ASSUMPTIONS_REGISTER.md).

## 1. Editions, categories, structure
| Rule | Value | Ref |
|---|---|---|
| Categories | One per exact birth year: ASF06 = born 2006, ASF07 = born 2007 (for 2027) ⚙ | Master, A07 |
| Teams per category | 16 ⚙ (4 groups × 4) | A03, O01–O02 |
| One team per school per category | Enforced by unique active key | A04 |
| Team name | Free text, locked after approval (Admin can change) | A05, C06 |
| Editions | Unlimited; copy settings from a previous edition (no personal data copied); archive makes data read-only | A02, Y08, Y09 |
| Past editions (2025, 2026) | Entered manually as historical records; public site shows the selected edition only | A08, Susulan H04 |
| Format | Carnival (group stage then knockouts) | P10 |

## 2. Accounts & roles
* Roles: **Super Admin, Admin, Marshal, Captain, Public**. No Vice Captain account, no player accounts (Susulan A01, R01–R02).
* Captain: e-mail sign-up, e-mail verification, profile photo, Admin approval before registering a team (B01–B04). Same account reused across editions (B09).
* Captain is registered automatically as an **Alumni** player of the represented school and must complete the player profile (B08, F10, Susulan A02).
* Captain change requires Admin approval; the new captain must be an approved Alumni player of the squad with an approved account (B07).
* Staff accounts are created by Admins via e-mail invitation; Admin roles must enrol TOTP MFA; per-user permission grant/deny overrides (R06, R09).
* Self-service password reset (R10). Generic sign-in errors; progressive lockout after repeated failures.

## 3. Registration windows ⚙
Four phases with Admin-set start/end (Malaysia time): Team registration, Player registration, Player amendment, Final squad confirmation. Phases may overlap. Admin can reopen a window for one team until a chosen time (E01–E08).

## 4. Fees & payments ⚙
| Rule | Value | Ref |
|---|---|---|
| Entry fee | RM1,800 ⚙ | D01 |
| Deposit | RM900 ⚙ | D02, Susulan B01 |
| Payment timing | Payment evidence is uploaded **with** the team registration (no 2-day reservation) | Susulan B02 (supersedes D09) |
| Methods | Bank transfer or DuitNow QR; multiple evidence files (PDF/JPG/PNG ≤ 5 MB each) | D04, D05, G06–G07 |
| Pay in full directly | Allowed | D08 |
| Verification | Manual by Admin; ledger entry and numbered PDF receipt generated | D06, D07 |
| Balance deadline | Set by Admin; reminders sent; overdue teams flagged for Admin action | D03, T07 |
| Withdrawal / non-payment | No refunds of any amount paid; slot released | D10, D11, Susulan B03 |
| Security deposit | None | D12 |
| Fines | Admin can issue fines (ledger), waive with reason | D13 |
| Must be fully paid (fees + fines) before playing | A line-up cannot be submitted for a team with outstanding fees or fines (Admin waives fines or records payment first) | Susulan B05 |
| Player registration allowed after | Deposit verified | C08 |
| Waitlist | When slots are full; ordered by verified payment then submission time 🔶 | C07 |

## 5. Squad & eligibility ⚙
| Rule | Value | Ref |
|---|---|---|
| Squad size | 11–25 | F01, F02 |
| Imports | Max 5 per squad; no on-field import limit | F03, F05 |
| Alumni | School written on the SPM certificate | F06, F07, F09 |
| Import origin | Any school (incl. SMK) **except** a school that has a team in the **same category**; if that school registers later, the import is removed (Admin notified) | F04, Susulan A03, A04, A06 |
| Birth year | Exact birth year of the category (derived from MyKad, cross-checked with date of birth) | Master |
| Player data (G01) | Required: full name (auto UPPERCASE), MyKad (12 digits, auto-format), phone, e-mail, original school, SPM year, SPM index no. (free format), SPM certificate, photo, Alumni/Import (system decides), home & away jersey, emergency contact name & phone, health declaration, data-use consent, rules declaration. Optional: MyKad copy, primary/secondary position | G01–G04, G11, Susulan A05 |
| Who fills in | Captain, or the player through a single-use expiring invitation link | G08 |
| Verification | Each player verified individually by Admin; rejected players can be corrected and resubmitted | G09, G10 |
| Re-use across editions | Same MyKad identity re-used; previous record pre-fills; may represent a different school in a later edition as Import | F08, F11, G12 |
| Jersey change after lock | Via amendment request approved by Admin | G13 |
| Blacklist | Fixed period (not lifetime by default) | V10, Susulan E04 |

## 6. Daily check-in ⚙
| Rule | Value | Ref |
|---|---|---|
| Session times | Opened/closed by staff per venue and day | H01 |
| QR | Server-signed token rotating every 10 s; previous slot accepted at the boundary | Master |
| Location | Requested immediately after scanning; must be ≤ 300 m from the venue (configurable); accuracy ≤ 500 m | H07, Susulan C01 |
| MyKad entry window | 60 s after scanning | H02 |
| Limits | One check-in per player per day and one per device per day; **no IP limit** | H03, H04, H12 |
| Manual check-in | Admin/Marshal, reason mandatory, audited | H05, H06 |
| Suspended / injured / late players | May check in; suspension enforced at line-up/substitution | H09–H11 |
| Captain | Checks in like any player | H13 |
| Device | Phone or computer | Susulan C02 |
| Identity display | Marshals see name, photo, jersey numbers and eligibility only; no success screen photo on the player's phone | H14, Susulan C03, H01 |
| Live attendance for Captain | Yes (auto-refresh) | H08 |

## 7. Line-ups (First Eleven)
* Minimum 9, maximum 11 starters; one goalkeeper must be chosen; no formation and no on-field captain selection (I01, I05–I07).
* The Marshal enters the line-up given physically by the Captain; the Captain confirms or rejects in the portal; if the Captain is absent a teammate confirms in front of the Marshal (reason recorded) (I02, I03, I11, Susulan D05).
* All other eligible, checked-in players are substitutes automatically; the registered Captain can be a substitute (I04, I08).
* Line-up can be changed before kick-off (new version, re-confirmation) (I09).
* Players suspended for the first half may be listed but are locked until the second half (I12).
* Marshal selects kit sets; when colours clash the **home** team changes (I13, I14). Line-ups are public once confirmed (I15).

## 8. Substitutions
* Normal: **2 opportunities** per team per match; unlimited players per opportunity; half-time substitutions count as an opportunity; goalkeeper changes use the same quota; no re-entry after a normal substitution (J01–J07, J10, Susulan D04).
* Injury substitutions: separate unlimited quota; reason mandatory; Marshal/Admin records directly (no referee/medic approval); a player removed for injury cannot return in that match; substitutes need not be "unused" first (K01–K09, Susulan D03).
* Late arrivals can fill vacancies (team started with fewer than 11) **without** using an opportunity (Susulan D01).
* A sent-off player cannot be replaced (L13). A red card to a substitute on the bench does not reduce players on the field (Susulan E02).
* Corrections: the latest substitution can be reverted with a reason if no later events depend on it (J09).
* Position swaps are not recorded (J08).

## 9. Match timing & control ⚙
| Rule | Value | Ref |
|---|---|---|
| Group & QF/SF/3rd | 15 + 15 min | M01, M02 |
| Final | 30 + 30 min | M02 |
| Half-time | 2–5 min | M03 |
| Injury / extra time | None; knockout draws go straight to penalties | M04, M08 |
| Timer | Counts up from 00:00; pause/resume; Start 1st half / End 1st half / Start 2nd half / Full time buttons | M05–M07, Susulan F07 |
| Walkover | 3–0 after a 5-minute grace period; both absent = 0 points each (knockout: Admin decides) | M11, M12, M14, Susulan F03 |
| Below minimum (fewer than 9 players) | Match **interrupted for Admin review** — no automatic walkover | M13, Susulan D02 |
| Weather/other interruption | Resume remaining time; Admin may shorten the half | M15 |
| Fights | Admin decides the result (with referee input) | M16 |

## 10. Penalty shoot-out ⚙
* Initial kicks: QF **3**, SF **5**, Final **5** (3rd place 5 🔶); then sudden death 🔶 (M09, Susulan F04).
* Every kicker recorded; takers may be any player of the team's match squad except sent-off or suspended players (M10, Susulan F05).
* Shoot-out goals do not count for the Golden Boot (Susulan G03).

## 11. Results
* Both Captains confirm the result after the match; a dispute sends it to Admin (M17, Susulan F02).
* The Marshal finalizes once both confirmations are in; Admins can finalize disputed results, apply decisions, reopen finalized results with a mandatory reason; standings, statistics, suspensions and brackets are recalculated (M18, Y06, Y07).
* Live scores and events are public; a PDF match report is generated (M19, M20).

## 12. Events & statistics
* Recorded events: goal (with optional assist), own goal, penalty goal, penalty missed, yellow, second yellow, direct red, normal/injury substitution, injury, interruption, misconduct. Shots, corners, fouls, saves and possession are not recorded. **No Man of the Match** (N01, Q07, Susulan F06).
* Minute is taken automatically from the server clock; it is optional rather than mandatory (N02–N03, Susulan F01).
* Marshals correct mistakes by voiding with a reason (N04).
* Player statistics per tournament and across editions; minutes played calculated automatically; no clean-sheet statistic; live top-scorer table (N05–N09).

## 13. Discipline ⚙
| Situation | Consequence |
|---|---|
| Yellow cards in two **consecutive matches the player played** (e.g. M1 and M3 when not playing M2 do not count as consecutive) | Suspended for the **first half** of the next match; count resets, history kept (L01–L04) |
| Second yellow in a match (red) | 1-match suspension |
| Direct red | 2-match suspension |
| Overlapping penalties from the same match (e.g. yellow then two yellows) | Only the **heaviest** applies (L11, L12, Susulan E01) |
| Carry-over | Yellows and pending suspensions carry from group stage to knockouts; not to the next edition (L05, L06, L10) |
| Serving | A match the team plays counts even if the player is absent (L07); **walkovers do not count** (L08, L09) |
| Bench players | Can receive cards (L14) |
| Serious offences | Admin sanctions: additional matches, fines, point deductions, disqualification (player/team), blacklist for a period (L15, V08–V10) |
| Appeals | Through the system; suspension stays in force while under review (L16, Susulan E03) |
| Notifications | Captain notified automatically; suspended list not published (L17, L18) |

## 14. Standings & knockouts ⚙
* Points 3/1/0; tie-breakers in order: points → goal difference → goals for → head-to-head → fair play → drawing of lots (O06, O07).
* Group draw automatic or manual; fixtures auto-generated or manual; Admin may reschedule; clashes of team and field are detected (O03–O05, P04, P05, P08).
* Divisions: **LEGEND** = ranks 1–2 (QF, SF, 3rd place, Final), **MASTER** = rank 3 (SF, 3rd, Final), **AMATEUR** = rank 4 (SF, 3rd, Final). Pairings are editable by Admin; winners advance automatically; a 3rd-place match is played in every division (O08–O15, Susulan G01).
* Point deductions by Admin (O16); captains and public may view the bracket at any time (O17).

## 15. Venues & scheduling
Multiple venues, each with fields (2 by default); ASF06 and ASF07 may play at the same time; minimum rest between matches is not enforced; Marshal double-booking produces a warning only (P01–P07). Captains and Marshals are notified of schedule changes (P09, T11).

## 16. Protests, appeals, incidents
* Protests by Captains within **1 hour** after the match ends; fee **RM800** ⚙ paid with evidence; refunded only if upheld; evidence: photos, documents, video (V01–V05, Susulan B04).
* Marshal incident reports (fighting, impersonation, unauthorised participation, misconduct, rule violation, abandonment, other) with evidence (V06, V07).

## 17. Awards & certificates
* Champion (per division), Runner-up, Third place, Golden Boot (automatic, all group + knockout matches, no shoot-out goals; ties decided by Admin), Golden Glove (Admin decides using system records), MVP (Admin), Fair Play (system, discipline points; ties decided by Admin). Awards per age category, not per division for individual awards (Q01–Q06, Susulan G02–G06).
* Digital participation and award certificates, enabled by the Admin; players without accounts download with MyKad + e-mail OTP; public verification by reference code (Q08, Q09, Susulan H03).

## 18. Notifications
In-app, e-mail and phone push (no WhatsApp). Triggers include team/player approval or rejection, payment reminders, window deadlines, upcoming matches, line-up/result confirmation, suspensions, schedule changes, marshal assignments and announcements to all or selected captains/teams/categories (T01–T11).

## 19. Privacy & retention ⚙
Documents deleted automatically **180 days** after the edition ends (unless on legal/case hold); name, team and statistics are kept. Private vault records are deleted after a configurable period (default 730 days 🔶). Players may request access, correction or deletion through the public form with e-mail verification (W16, W17, Susulan H05).
