<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Config;
use App\Core\DB;
use App\Core\HttpException;
use App\Core\Response;
use App\Export\Pdf;
use App\Export\Spreadsheet;

/**
 * Operational reports with role scoping:
 *  Admin (report.view) — all; Captain — own team only; Marshal — assigned match reports/sheets.
 * Restricted personal data is excluded from ordinary reports; the restricted contact
 * export requires report.restricted + step-up and is audited.
 */
final class ReportService
{
    public const REPORTS = [
        'teams' => ['scope' => 'admin'], 'captains' => ['scope' => 'admin'], 'players' => ['scope' => 'team'],
        'alumni' => ['scope' => 'team'], 'imports' => ['scope' => 'team'], 'payments_deposit' => ['scope' => 'team'],
        'payments_full' => ['scope' => 'team'], 'outstanding' => ['scope' => 'team'], 'attendance' => ['scope' => 'team'],
        'first_eleven' => ['scope' => 'team'], 'substitutions' => ['scope' => 'team'], 'discipline' => ['scope' => 'team'],
        'suspensions' => ['scope' => 'team'], 'standings' => ['scope' => 'public'], 'fixtures' => ['scope' => 'public'],
        'results' => ['scope' => 'public'], 'player_stats' => ['scope' => 'public'], 'awards' => ['scope' => 'public'],
        'overall' => ['scope' => 'admin'], 'audit' => ['scope' => 'audit'], 'contacts_restricted' => ['scope' => 'restricted'],
    ];

    /** Resolve the caller's scope: null team => all teams (Admin). */
    public static function scopeFor(array $user, string $code): ?int
    {
        $scope = self::REPORTS[$code]['scope'] ?? throw new HttpException(404);
        if ($scope === 'audit') {
            if (!PermissionService::has($user, 'system.audit')) {
                throw new HttpException(403);
            }
            return null;
        }
        if ($scope === 'restricted') {
            if (!PermissionService::has($user, 'report.restricted')) {
                throw new HttpException(403);
            }
            AuthService::requireStepUp();
            return null;
        }
        if (PermissionService::has($user, 'report.view')) {
            return null;
        }
        if ($user['role'] === 'captain' && in_array($scope, ['team', 'public'], true)) {
            return (int)Policy::captainTeam($user)['id'];
        }
        throw new HttpException(403);
    }

    /** @return array{title:string,columns:array,rows:array,widths:array} */
    public static function build(string $code, int $editionId, ?int $categoryId, ?int $teamId): array
    {
        $db = DB::connection();
        $p = ['e' => $editionId];
        $cat = $categoryId ? ' AND t.category_id = ' . (int)$categoryId : '';
        $team = $teamId ? ' AND t.id = ' . (int)$teamId : '';
        $title = t('report.' . $code);
        switch ($code) {
            case 'teams':
                $rows = $db->all("SELECT t.registration_seq, t.name, s.name AS school, c.code, t.status, t.squad_status, (SELECT COUNT(*) FROM player_registrations p WHERE p.team_id = t.id AND p.status = 'approved') AS players, (SELECT COUNT(*) FROM player_registrations p WHERE p.team_id = t.id AND p.status = 'approved' AND p.classification = 'import') AS imports, u.display_name FROM teams t JOIN schools s ON s.id = t.school_id JOIN categories c ON c.id = t.category_id LEFT JOIN users u ON u.id = t.captain_user_id WHERE t.edition_id = :e $cat $team ORDER BY c.code, t.registration_seq", $p);
                return self::out($title, ['#', 'Team', 'School', 'Cat', 'Status', 'Squad', 'Players', 'Imports', 'Captain'], array_map(fn($r) => [$r['registration_seq'], $r['name'], $r['school'], $r['code'], t('status.' . $r['status']), t('status.' . $r['squad_status']), (int)$r['players'], (int)$r['imports'], $r['display_name']], $rows), [10, 38, 50, 14, 22, 24, 14, 14, 40]);
            case 'captains':
                $rows = $db->all("SELECT t.name, c.code, u.display_name, u.status FROM teams t JOIN categories c ON c.id = t.category_id JOIN users u ON u.id = t.captain_user_id WHERE t.edition_id = :e $cat ORDER BY c.code, t.name", $p);
                return self::out($title, ['Team', 'Cat', 'Captain', 'Account'], array_map(fn($r) => [$r['name'], $r['code'], $r['display_name'], t('status.' . $r['status'])], $rows), [60, 20, 80, 30]);
            case 'players':
            case 'alumni':
            case 'imports':
                $cls = $code === 'alumni' ? " AND p.classification = 'alumni'" : ($code === 'imports' ? " AND p.classification = 'import'" : '');
                $rows = $db->all("SELECT t.name AS team, i.full_name, p.classification, p.jersey_home, p.jersey_away, COALESCE(s.name, p.original_school_text) AS school, p.status, p.eligibility_status, p.designation FROM player_registrations p JOIN teams t ON t.id = p.team_id JOIN identities i ON i.id = p.identity_id LEFT JOIN schools s ON s.id = p.original_school_id WHERE p.edition_id = :e AND p.status NOT IN ('removed','withdrawn') $cat $team $cls ORDER BY t.name, p.jersey_home", $p);
                return self::out($title, ['Team', 'Name', 'Type', 'H#', 'A#', 'Original school', 'Status', 'Eligibility'], array_map(fn($r) => [$r['team'], $r['full_name'] . ($r['designation'] === 'captain' ? ' (C)' : ''), t('class.' . $r['classification']), (int)$r['jersey_home'], (int)$r['jersey_away'], $r['school'], t('status.' . $r['status']), t('status.' . $r['eligibility_status'])], $rows), [38, 58, 18, 10, 10, 58, 22, 24]);
            case 'payments_deposit':
            case 'payments_full':
                $kind = $code === 'payments_deposit' ? 'deposit' : 'full';
                $rows = $db->all("SELECT t.name, ps.amount_sen, ps.method, ps.status, ps.submitted_at, ps.reviewed_at, r.receipt_no FROM payment_submissions ps JOIN teams t ON t.id = ps.team_id LEFT JOIN receipts r ON r.submission_id = ps.id WHERE t.edition_id = :e AND ps.kind = '$kind' $cat $team ORDER BY ps.submitted_at", $p);
                return self::out($title, ['Team', 'Amount', 'Method', 'Status', 'Submitted', 'Reviewed', 'Receipt'], array_map(fn($r) => [$r['name'], money_rm($r['amount_sen']), t('pay.' . $r['method']), t('status.' . $r['status']), kl($r['submitted_at']), kl($r['reviewed_at']), $r['receipt_no'] ?? '—'], $rows), [50, 25, 22, 22, 35, 35, 28]);
            case 'outstanding':
                $out = [];
                foreach ($db->all("SELECT * FROM teams t WHERE t.edition_id = :e AND t.status IN ('submitted','approved') $cat $team ORDER BY t.name", $p) as $t) {
                    $s = PaymentService::summary($t);
                    if ($s['outstanding'] > 0 || $s['fines_outstanding'] > 0) {
                        $out[] = [$t['name'], money_rm($s['fee']), money_rm($s['paid_fees']), money_rm($s['outstanding']), money_rm($s['fines_outstanding']), kl($t['balance_deadline'], 'd M Y')];
                    }
                }
                return self::out($title, ['Team', 'Fee', 'Paid', 'Outstanding', 'Fines', 'Deadline'], $out, [60, 25, 25, 28, 25, 30]);
            case 'attendance':
                $rows = $db->all("SELECT a.checkin_day, t.name, p.jersey_home, i.full_name, a.method, a.created_at FROM attendance a JOIN player_registrations p ON p.id = a.registration_id JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = a.team_id WHERE a.edition_id = :e $cat $team ORDER BY a.checkin_day, t.name, p.jersey_home", $p);
                return self::out($title, ['Date', 'Team', '#', 'Name', 'Method', 'Time'], array_map(fn($r) => [$r['checkin_day'], $r['name'], (int)$r['jersey_home'], $r['full_name'], t('checkin.method_' . $r['method']), kl($r['created_at'], 'H:i')], $rows), [24, 45, 10, 65, 20, 18]);
            case 'first_eleven':
                $rows = $db->all("SELECT m.match_no, m.home_team_id, m.home_jersey_set, m.away_jersey_set, t.id AS tid, t.name, l.version, l.status, l.id AS lid, l.goalkeeper_registration_id FROM lineups l JOIN matches m ON m.id = l.match_id JOIN teams t ON t.id = l.team_id WHERE m.edition_id = :e AND l.status <> 'superseded' $cat $team ORDER BY m.match_no", $p);
                $out = [];
                foreach ($rows as $r) {
                    $col = ((int)$r['tid'] === (int)$r['home_team_id'] ? $r['home_jersey_set'] : $r['away_jersey_set']) === 'away' ? 'jersey_away' : 'jersey_home';
                    $nums = array_map(fn($x) => ((int)$x['id'] === (int)$r['goalkeeper_registration_id'] ? 'GK' : '') . $x[$col], $db->all("SELECT p.id, p.jersey_home, p.jersey_away FROM lineup_players lp JOIN player_registrations p ON p.id = lp.registration_id WHERE lp.lineup_id = :l ORDER BY p.$col", ['l' => $r['lid']]));
                    $out[] = [(int)$r['match_no'], $r['name'], (int)$r['version'], t('status.' . $r['status']), implode(', ', $nums)];
                }
                return self::out($title, ['Match', 'Team', 'Ver', 'Status', 'Starting jerseys'], $out, [16, 50, 12, 25, 120]);
            case 'substitutions':
                $rows = $db->all("SELECT m.match_no, t.name, o.kind, o.opportunity_no, o.elapsed_s, o.reason, o.status, io.full_name AS out_name, ii.full_name AS in_name FROM substitution_opportunities o JOIN substitution_items si ON si.opportunity_id = o.id JOIN matches m ON m.id = o.match_id JOIN teams t ON t.id = o.team_id LEFT JOIN player_registrations po ON po.id = si.out_registration_id LEFT JOIN identities io ON io.id = po.identity_id JOIN player_registrations pi ON pi.id = si.in_registration_id JOIN identities ii ON ii.id = pi.identity_id WHERE m.edition_id = :e $cat $team ORDER BY m.match_no, o.id", $p);
                return self::out($title, ['Match', 'Team', 'Kind', 'No', 'Out', 'In', 'Min', 'Status'], array_map(fn($r) => [(int)$r['match_no'], $r['name'], t('sub.' . $r['kind']), (int)$r['opportunity_no'], $r['out_name'] ?? '—', $r['in_name'], intdiv((int)$r['elapsed_s'], 60) + 1, t('status.' . $r['status'])], $rows), [14, 40, 22, 10, 50, 50, 12, 20]);
            case 'discipline':
                $rows = $db->all("SELECT m.match_no, t.name, i.full_name, e.etype, e.minute_display, e.status FROM match_events e JOIN matches m ON m.id = e.match_id JOIN player_registrations p ON p.id = e.registration_id JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = p.team_id WHERE m.edition_id = :e AND e.etype IN ('yellow','second_yellow','red','misconduct') AND e.status = 'active' $cat $team ORDER BY m.match_no, e.seq", $p);
                return self::out($title, ['Match', 'Team', 'Player', 'Event', 'Min'], array_map(fn($r) => [(int)$r['match_no'], $r['name'], $r['full_name'], t('event.' . $r['etype']), $r['minute_display'] ?? '—'], $rows), [16, 50, 70, 35, 14]);
            case 'suspensions':
                $rows = $db->all("SELECT t.name, i.full_name, s.stype, s.matches_total, s.matches_served, s.status, s.source FROM suspensions s JOIN player_registrations p ON p.id = s.registration_id JOIN identities i ON i.id = p.identity_id JOIN teams t ON t.id = s.team_id WHERE s.edition_id = :e AND s.status <> 'recalculated' $cat $team ORDER BY t.name", $p);
                return self::out($title, ['Team', 'Player', 'Type', 'Total', 'Served', 'Status', 'Source'], array_map(fn($r) => [$r['name'], $r['full_name'], t('susp.' . $r['stype']), (int)$r['matches_total'], (int)$r['matches_served'], t('status.' . $r['status']), t('susp_src.' . $r['source'])], $rows), [45, 60, 25, 14, 14, 22, 30]);
            case 'standings':
                $out = [];
                foreach ($db->all('SELECT g.id, g.code, c.code AS cat FROM comp_groups g JOIN categories c ON c.id = g.category_id WHERE c.edition_id = :e' . ($categoryId ? ' AND c.id = ' . (int)$categoryId : '') . ' ORDER BY c.sort_order, g.sort_order', $p) as $g) {
                    foreach (CompetitionService::standings((int)$g['id'])['rows'] as $r) {
                        $out[] = [$g['cat'] . ' ' . $g['code'], $r['pos'], $r['team']['name'], $r['p'], $r['w'], $r['d'], $r['l'], $r['gf'], $r['ga'], $r['gd'], $r['pts']];
                    }
                }
                return self::out($title, ['Group', 'Pos', 'Team', 'P', 'W', 'D', 'L', 'GF', 'GA', 'GD', 'Pts'], $out, [24, 12, 60, 12, 12, 12, 12, 12, 12, 12, 14]);
            case 'fixtures':
            case 'results':
                $teamF = $teamId ? ' AND (m.home_team_id = ' . (int)$teamId . ' OR m.away_team_id = ' . (int)$teamId . ')' : '';
                $catF = $categoryId ? ' AND m.category_id = ' . (int)$categoryId : '';
                $done = $code === 'results' ? " AND m.status IN ('finalized','walkover')" : '';
                $rows = $db->all("SELECT m.*, th.name AS hn, ta.name AS an, f.name AS field, c.code AS cat FROM matches m JOIN categories c ON c.id = m.category_id LEFT JOIN teams th ON th.id = m.home_team_id LEFT JOIN teams ta ON ta.id = m.away_team_id LEFT JOIN fields f ON f.id = m.field_id WHERE m.edition_id = :e $catF $teamF $done ORDER BY m.scheduled_at, m.match_no", $p);
                if ($code === 'fixtures') {
                    return self::out($title, ['No', 'Cat', 'Stage', 'Home', 'Away', 'Date/time', 'Field', 'Status'], array_map(fn($r) => [(int)$r['match_no'], $r['cat'], t('stage.' . $r['stage']) . ($r['division'] ? ' ' . strtoupper($r['division']) : ''), $r['hn'] ?? $r['home_source'], $r['an'] ?? $r['away_source'], kl($r['scheduled_at']), $r['field'] ?? '—', t('status.' . $r['status'])], $rows), [12, 14, 32, 45, 45, 35, 22, 24]);
                }
                return self::out($title, ['No', 'Cat', 'Home', 'Score', 'Away', 'Type'], array_map(fn($r) => [(int)$r['match_no'], $r['cat'], $r['hn'], $r['home_score'] . ' - ' . $r['away_score'] . ($r['so_home'] !== null ? ' (' . $r['so_home'] . '-' . $r['so_away'] . ' pen)' : ''), $r['an'], t('result.' . ($r['result_type'] ?? 'normal'))], $rows), [12, 14, 55, 35, 55, 30]);
            case 'player_stats':
                $rows = [];
                foreach (($categoryId ? [['id' => $categoryId]] : EditionService::categories($editionId)) as $c) {
                    foreach (StatsService::players((int)$c['id'], $teamId, true) as $r) {
                        $rows[] = [$r['full_name'], $r['team_name'], $r['apps'], $r['starts'], $r['goals'], $r['assists'], $r['own_goals'], $r['yellow'], $r['red'], $r['minutes'] . ($r['minutes_complete'] ? '' : '*')];
                    }
                }
                usort($rows, fn($a, $b) => $b[4] <=> $a[4]);
                return self::out($title, ['Player', 'Team', 'App', 'Start', 'G', 'A', 'OG', 'Y', 'R', 'Min'], $rows, [60, 45, 12, 12, 10, 10, 10, 10, 10, 15]);
            case 'awards':
                $rows = [];
                foreach (EditionService::categories($editionId) as $c) {
                    foreach (AwardService::list((int)$c['id'], false) as $a) {
                        $rows[] = [$c['code'], t('award.' . $a['atype']) . ($a['division'] ? ' — ' . strtoupper($a['division']) : ''), $a['team_name'] ?? $a['player_name'] ?? '—', $a['player_team'] ?? '', $a['value_text'] ?? '', t('status.' . $a['status'])];
                    }
                }
                return self::out($title, ['Cat', 'Award', 'Winner', 'Team', 'Value', 'Status'], $rows, [14, 55, 55, 40, 20, 20]);
            case 'overall':
                $e = EditionService::find($editionId);
                $tot = EditionService::structureTotals($editionId);
                $rows = [
                    ['Edition', $e['name']], ['Categories', $tot['categories']], ['Configured team slots', $tot['teams']],
                    ['Approved teams', (int)$db->val("SELECT COUNT(*) FROM teams WHERE edition_id = :e AND status = 'approved'", $p)],
                    ['Approved players', (int)$db->val("SELECT COUNT(*) FROM player_registrations WHERE edition_id = :e AND status = 'approved'", $p)],
                    ['Matches (configured structure)', $tot['matches']],
                    ['Matches finalized', (int)$db->val("SELECT COUNT(*) FROM matches WHERE edition_id = :e AND status IN ('finalized','walkover')", $p)],
                    ['Goals (finalized)', (int)$db->val("SELECT COUNT(*) FROM match_events e JOIN matches m ON m.id = e.match_id WHERE m.edition_id = :e AND e.status = 'active' AND e.etype IN ('goal','penalty_goal','own_goal') AND m.status IN ('finalized')", $p)],
                    ['Fees collected (verified)', money_rm((int)$db->val("SELECT COALESCE(SUM(amount_sen),0) FROM payment_submissions ps JOIN teams t ON t.id = ps.team_id WHERE t.edition_id = :e AND ps.status = 'approved'", $p))],
                    ['Divisional champions (configured)', $tot['champions']],
                ];
                foreach ($db->all("SELECT a.atype, a.division, c.code, t.name FROM awards a JOIN categories c ON c.id = a.category_id LEFT JOIN teams t ON t.id = a.team_id WHERE a.edition_id = :e AND a.atype = 'champion' AND a.status = 'published'", $p) as $a) {
                    $rows[] = ['Champion ' . $a['code'] . ' ' . strtoupper((string)$a['division']), $a['name']];
                }
                return self::out($title, ['Item', 'Value'], $rows, [90, 90]);
            case 'audit':
                $rows = $db->all('SELECT occurred_at, actor_role, action, resource_type, resource_id, outcome, reason FROM audit_logs ORDER BY id DESC LIMIT 5000');
                return self::out($title, ['Time (MYT)', 'Role', 'Action', 'Resource', 'Outcome', 'Reason'], array_map(fn($r) => [kl($r['occurred_at'], 'Y-m-d H:i:s'), $r['actor_role'], $r['action'], trim($r['resource_type'] . ' ' . $r['resource_id']), $r['outcome'], mb_substr((string)$r['reason'], 0, 80)], $rows), [32, 20, 50, 50, 20, 60]);
            case 'contacts_restricted':
                $rows = [];
                foreach ($db->all("SELECT p.*, t.name AS team, i.full_name FROM player_registrations p JOIN teams t ON t.id = p.team_id JOIN identities i ON i.id = p.identity_id WHERE p.edition_id = :e AND p.status = 'approved' $cat $team ORDER BY t.name, p.jersey_home", $p) as $r) {
                    $d = PlayerService::privateDetails($r);
                    $rows[] = [$r['team'], $r['full_name'], $d['phone'] ?? '', $d['email'] ?? '', $d['emergency_name'] ?? '', $d['emergency_phone'] ?? ''];
                }
                AuditService::log('report.restricted_export', 'edition', $editionId, ['edition_id' => $editionId, 'after' => ['rows' => count($rows)]]);
                return self::out($title, ['Team', 'Name', 'Phone', 'Email', 'Emergency contact', 'Emergency phone'], $rows, [40, 55, 28, 55, 45, 28]);
        }
        throw new HttpException(404);
    }

    private static function out(string $title, array $cols, array $rows, array $widths = []): array
    {
        return ['title' => $title, 'columns' => $cols, 'rows' => $rows, 'widths' => $widths ?: array_fill(0, count($cols), 270 / max(1, count($cols)))];
    }

    public static function render(array $report, string $format, string $editionName): Response
    {
        $base = preg_replace('/[^a-z0-9]+/i', '-', strtolower($report['title'])) . '-' . gmdate('Ymd');
        switch ($format) {
            case 'csv':
                return Response::download(Spreadsheet::csv($report['columns'], $report['rows']), $base . '.csv', 'text/csv; charset=utf-8');
            case 'xlsx':
                return Response::download(Spreadsheet::xlsx($report['title'], $report['columns'], $report['rows'], 'ASF ARENA — ' . $editionName . ' — ' . $report['title']), $base . '.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            case 'pdf':
                $pdf = self::brandedPdf($report['title'], $editionName, true);
                $widths = $report['widths'];
                $scale = 267 / max(1, array_sum($widths));
                $widths = array_map(fn($w) => $w * $scale, $widths);
                $pdf->table(15, 38, $report['columns'], $report['rows'], $widths, function (Pdf $p) use ($report, $editionName) {
                    self::header($p, $report['title'], $editionName);
                    return 38;
                });
                return Response::download($pdf->output(), $base . '.pdf', 'application/pdf', true);
        }
        throw new HttpException(400);
    }

    public static function brandedPdf(string $title, string $edition, bool $landscape): Pdf
    {
        $pdf = new Pdf();
        $pdf->addPage($landscape);
        self::header($pdf, $title, $edition);
        return $pdf;
    }

    public static function header(Pdf $pdf, string $title, string $edition): void
    {
        $pdf->fillColor(11, 31, 58);
        $pdf->rect(0, 0, $pdf->width(), 26);
        $pdf->fillColor(200, 162, 74);
        $pdf->rect(0, 26, $pdf->width(), 1.2);
        $logo = (string)SettingsService::get('logo_path', '');
        $x = 15;
        if ($logo && preg_match('#^/media/branding/[a-z0-9]{26}\.(jpg|png)$#', $logo) && is_file(Config::publicPath(ltrim($logo, '/')))) {
            $pdf->image((string)file_get_contents(Config::publicPath(ltrim($logo, '/'))), 12, 4, 18, 18);
            $x = 34;
        }
        $pdf->font(true, 15);
        $pdf->textColor(255, 255, 255);
        $pdf->text($x, 12, 'ASF ARENA');
        $pdf->font(false, 9);
        $pdf->textColor(200, 162, 74);
        $pdf->text($x, 18, 'ALL STARS FIESTA — ' . $edition);
        $pdf->font(true, 12);
        $pdf->textColor(255, 255, 255);
        $pdf->textRight($pdf->width() - 12, 12, $title);
        $pdf->font(false, 8);
        $pdf->textColor(220, 220, 220);
        $pdf->textRight($pdf->width() - 12, 18, 'Generated ' . kl(now_utc(), 'd M Y H:i') . ' MYT');
        $pdf->textColor(20, 20, 20);
    }

    // ---------------------------------------------------------------- official sheets

    public static function teamSheet(array $team): string
    {
        $db = DB::connection();
        $e = EditionService::find((int)$team['edition_id']);
        $pdf = self::brandedPdf('Team Sheet', $e['name'], false);
        $pdf->font(true, 14);
        $pdf->text(15, 38, $team['name']);
        $pdf->font(false, 9);
        $pdf->text(15, 44, SchoolService::name((int)$team['school_id']) . '  ·  Home: ' . $team['home_colour'] . '  ·  Away: ' . $team['away_colour'] . '  ·  Manager: ' . $team['manager_name']);
        $rows = array_map(fn($r) => [(int)$r['jersey_home'], (int)$r['jersey_away'], $r['full_name'] . ($r['designation'] === 'captain' ? ' (C)' : ''), t('class.' . $r['classification']), $r['position_primary'] ?? '', t('status.' . $r['status']), ''], array_filter(PlayerService::teamRoster((int)$team['id']), fn($r) => $r['status'] === 'approved'));
        $pdf->table(15, 50, ['H#', 'A#', 'Name', 'Type', 'Pos', 'Status', 'Signature'], $rows, [12, 12, 70, 20, 12, 22, 32]);
        return $pdf->output();
    }

    /** Printable emergency Match Sheet (both squads + blank event grid). */
    public static function matchSheet(array $m): string
    {
        $db = DB::connection();
        $e = EditionService::find((int)$m['edition_id']);
        $pdf = self::brandedPdf('Match Sheet #' . $m['match_no'], $e['name'], false);
        $y = 36;
        foreach (['home', 'away'] as $side) {
            $tid = $m[$side . '_team_id'];
            if (!$tid) {
                continue;
            }
            $team = TeamService::find((int)$tid);
            $col = $m[$side . '_jersey_set'] === 'away' ? 'jersey_away' : 'jersey_home';
            $pdf->font(true, 11);
            $pdf->text(15, $y, strtoupper($side) . ': ' . $team['name'] . '  (' . ($m[$side . '_jersey_set'] ?? 'home') . ' kit)');
            $rows = array_map(fn($r) => [(int)$r[$col], $r['full_name'], '', '', '', ''], array_filter(PlayerService::teamRoster((int)$tid), fn($r) => $r['status'] === 'approved'));
            $y = $pdf->table(15, $y + 3, ['#', 'Name', 'XI', 'Goals', 'Cards', 'Sub'], $rows, [12, 80, 15, 25, 25, 23]) + 8;
        }
        $pdf->font(false, 9);
        $pdf->text(15, min($y, 280), 'Referee: ____________________   Marshal: ____________________   Home Captain: ____________   Away Captain: ____________');
        return $pdf->output();
    }

    /** Official Match Report PDF from authoritative records. */
    public static function matchReport(array $m): string
    {
        $snap = MatchService::snapshot((int)$m['id']);
        $e = EditionService::find((int)$m['edition_id']);
        $pdf = self::brandedPdf('Match Report #' . $m['match_no'], $e['name'], false);
        $pdf->font(true, 16);
        $pdf->textCenter(42, $snap['home']['name'] . '   ' . $snap['home']['score'] . ' - ' . $snap['away']['score'] . '   ' . $snap['away']['name']);
        $pdf->font(false, 9);
        $sub = t('stage.' . $m['stage']) . ($m['division'] ? ' ' . strtoupper($m['division']) : '') . '  ·  ' . kl($m['kickoff_at'] ?? $m['scheduled_at']) . '  ·  ' . t('status.' . $m['status']);
        if ($snap['home']['so'] !== null) {
            $sub .= '  ·  Penalties ' . $snap['home']['so'] . '-' . $snap['away']['so'];
        }
        $pdf->textCenter(49, $sub);
        $events = array_map(fn($ev) => [$ev['minute'] !== null ? $ev['minute'] . "'" : '—', $ev['side'] ? strtoupper($ev['side']) : '', t('event.' . $ev['type']), ($ev['jersey'] !== null ? '#' . $ev['jersey'] . ' ' : '') . ($ev['player'] ?? ''), $ev['related'] ?? ''], $snap['events']);
        $y = $pdf->table(15, 56, ['Min', 'Side', 'Event', 'Player', 'Related'], $events, [14, 16, 40, 60, 50]) + 8;
        foreach (['home', 'away'] as $side) {
            if ($y > 250) {
                $pdf->addPage();
                $y = 20;
            }
            $pdf->font(true, 10);
            $pdf->text(15, $y, $snap[$side]['name'] . ' — Starting');
            $rows = array_map(fn($p) => ['#' . $p['n'], $p['name'] . ($p['gk'] ? ' (GK)' : ''), t('state.' . $p['state'])], $snap[$side]['lineup']);
            $y = $pdf->table(15, $y + 2, ['#', 'Name', 'Final state'], $rows, [15, 110, 55]) + 6;
        }
        $so = ShootoutService::state((int)$m['id']);
        if ($so['kicks']) {
            $pdf->font(true, 10);
            $pdf->text(15, $y, 'Penalty shootout');
            $pdf->table(15, $y + 2, ['#', 'Round', 'Team', 'Player', 'Result'], array_map(fn($k) => [$k['seq'], $k['round_no'], (int)$k['team_id'] === (int)$m['home_team_id'] ? 'HOME' : 'AWAY', $k['full_name'], $k['scored'] ? 'Scored' : 'Missed'], $so['kicks']), [12, 18, 20, 90, 40]);
        }
        return $pdf->output();
    }

    public static function receipt(array $receipt): string
    {
        $db = DB::connection();
        $s = $db->one('SELECT * FROM payment_submissions WHERE id = :id', ['id' => $receipt['submission_id']]);
        $team = TeamService::find((int)$receipt['team_id']);
        $e = EditionService::find((int)$team['edition_id']);
        $pdf = self::brandedPdf('Official Receipt', $e['name'], false);
        $pdf->font(true, 20);
        $pdf->text(15, 45, 'RECEIPT ' . $receipt['receipt_no']);
        $pdf->font(false, 11);
        $y = 58;
        foreach ([['Received from', $team['name']], ['Purpose', t('pay.kind_' . $s['kind'])], ['Amount', money_rm($receipt['amount_sen'])], ['Method', t('pay.' . $s['method'])], ['Payer reference', $s['reference_text'] ?? '—'], ['Verified on', kl($s['reviewed_at'])], ['Issued', kl($receipt['issued_at'])]] as [$k, $v]) {
            $pdf->font(false, 10);
            $pdf->textColor(110, 110, 110);
            $pdf->text(15, $y, $k);
            $pdf->font(true, 11);
            $pdf->textColor(20, 20, 20);
            $pdf->text(70, $y, (string)$v);
            $y += 9;
        }
        $pdf->font(false, 8);
        $pdf->textColor(110, 110, 110);
        $pdf->paragraph(15, $y + 10, 180, 'This receipt was generated automatically after manual verification of the payment evidence. Registration payments are non-refundable after the deposit has been paid, in accordance with the ALL STARS FIESTA rules. Ref: ' . $receipt['public_id']);
        return $pdf->output();
    }
}
