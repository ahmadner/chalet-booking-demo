<?php
require_once __DIR__ . '/db.php';

$db     = chalet_db();
$action = $_GET['action'] ?? '';
$in     = json_decode(file_get_contents('php://input') ?: '[]', true) ?: [];

function valid_range(?string $a, ?string $b): array
{
    $re = '/^\d{4}-\d{2}-\d{2}$/';
    if (!$a || !$b || !preg_match($re, $a) || !preg_match($re, $b)) {
        json_out(['error' => 'Pick check-in and check-out dates.'], 422);
    }
    $today = date('Y-m-d');
    if ($a < $today) {
        json_out(['error' => 'Check-in cannot be in the past.'], 422);
    }
    if ($b <= $a) {
        json_out(['error' => 'Check-out must be after check-in.'], 422);
    }
    if ((strtotime($b) - strtotime($a)) / 86400 > 14) {
        json_out(['error' => 'Maximum stay is 14 nights.'], 422);
    }
    return [$a, $b];
}

function overlap(PDO $db, int $chaletId, string $a, string $b): bool
{
    $q = $db->prepare("SELECT 1 FROM bookings WHERE chalet_id = ? AND status != 'cancelled' AND check_in < ? AND check_out > ? LIMIT 1");
    $q->execute([$chaletId, $b, $a]);
    return (bool) $q->fetch();
}

function find_chalet(PDO $db, int $id): array
{
    $q = $db->prepare('SELECT * FROM chalets WHERE id = ?');
    $q->execute([$id]);
    return $q->fetch() ?: json_out(['error' => 'Chalet not found'], 404);
}

function pick_extras(PDO $db, array $ids): array
{
    $ids = array_values(array_filter(array_map('intval', $ids)));
    if (!$ids) {
        return [];
    }
    $q = $db->prepare('SELECT * FROM extras WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
    $q->execute($ids);
    return $q->fetchAll();
}

function require_admin(): void
{
    if (!chalet_is_admin()) {
        json_out(['error' => 'Sign in as admin first.'], 401);
    }
}

switch ($action) {
    case 'list':
        $guests = max(1, (int) ($_GET['guests'] ?? 1));
        $a = $_GET['in'] ?? '';
        $b = $_GET['out'] ?? '';
        $rows = $db->prepare('SELECT * FROM chalets WHERE capacity >= ? ORDER BY rating DESC, price_weekday');
        $rows->execute([$guests]);
        $list = [];
        foreach ($rows->fetchAll() as $c) {
            $c['amenities'] = json_decode($c['amenities'], true);
            $c['available'] = ($a && $b && $b > $a) ? !overlap($db, (int) $c['id'], $a, $b) : null;
            $list[] = $c;
        }
        json_out(['chalets' => $list]);

    case 'chalet':
        $q = $db->prepare('SELECT * FROM chalets WHERE slug = ?');
        $q->execute([$_GET['slug'] ?? '']);
        $c = $q->fetch() ?: json_out(['error' => 'Chalet not found'], 404);
        $c['amenities'] = json_decode($c['amenities'], true);
        $b = $db->prepare("SELECT check_in, check_out FROM bookings WHERE chalet_id = ? AND status != 'cancelled' AND check_out >= date('now') ORDER BY check_in");
        $b->execute([$c['id']]);
        $booked = [];
        foreach ($b->fetchAll() as $r) {
            for ($d = new DateTime($r['check_in']); $d->format('Y-m-d') < $r['check_out']; $d->modify('+1 day')) {
                $booked[] = $d->format('Y-m-d');
            }
        }
        $c['booked'] = array_values(array_unique($booked));
        $c['extras'] = $db->query('SELECT * FROM extras ORDER BY id')->fetchAll();
        json_out($c);

    case 'quote':
        [$a, $b] = valid_range($in['check_in'] ?? null, $in['check_out'] ?? null);
        $c = find_chalet($db, (int) ($in['chalet_id'] ?? 0));
        $quote = chalet_price($c, $a, $b, pick_extras($db, (array) ($in['extras'] ?? [])));
        $quote['available'] = !overlap($db, (int) $c['id'], $a, $b);
        json_out($quote);

    case 'book':
        csrf_check();
        if (!rate_limit('chalet_book', 5, 300)) {
            json_out(['error' => 'Too many bookings from this browser. Try again in a few minutes.'], 429);
        }
        [$a, $b] = valid_range($in['check_in'] ?? null, $in['check_out'] ?? null);
        $c = find_chalet($db, (int) ($in['chalet_id'] ?? 0));
        $name  = trim((string) ($in['name'] ?? ''));
        $phone = trim((string) ($in['phone'] ?? ''));
        $email = trim((string) ($in['email'] ?? ''));
        $guests = (int) ($in['guests'] ?? 0);
        $errors = [];
        if (mb_strlen($name) < 3 || mb_strlen($name) > 60) $errors['name'] = 'Enter a name (3 to 60 characters).';
        if (!preg_match('/^\+?[0-9 ]{7,18}$/', $phone)) $errors['phone'] = 'Enter a valid phone number.';
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email.';
        if ($guests < 1 || $guests > (int) $c['capacity']) $errors['guests'] = "This chalet fits up to {$c['capacity']} guests.";
        if ($errors) {
            json_out(['error' => 'Please fix the highlighted fields.', 'fields' => $errors], 422);
        }
        $extras = pick_extras($db, (array) ($in['extras'] ?? []));
        $quote  = chalet_price($c, $a, $b, $extras);
        $db->exec('BEGIN IMMEDIATE');
        if (overlap($db, (int) $c['id'], $a, $b)) {
            $db->exec('ROLLBACK');
            json_out(['error' => 'Sorry, someone just booked part of these dates. Pick other dates.'], 409);
        }
        $code = chalet_code();
        $db->prepare("INSERT INTO bookings (code,chalet_id,guest_name,phone,email,guests,check_in,check_out,extras,total,status,source,created_at)
            VALUES (?,?,?,?,?,?,?,?,?,?, 'pending','web', datetime('now'))")
           ->execute([$code, $c['id'], $name, $phone, $email, $guests, $a, $b, json_encode(array_column($extras, 'name')), $quote['total']]);
        $db->exec('COMMIT');
        $_SESSION['chalet_mine'][] = $code;
        json_out(['ok' => true, 'code' => $code, 'total' => $quote['total'], 'chalet' => $c['name'], 'check_in' => $a, 'check_out' => $b]);

    case 'admin_login':
        csrf_check();
        if (!rate_limit('chalet_login', 8, 300)) {
            json_out(['error' => 'Too many attempts. Wait a few minutes.'], 429);
        }
        if (hash_equals(CHALET_ADMIN_USER, (string) ($in['user'] ?? '')) && hash_equals(CHALET_ADMIN_PASS, (string) ($in['pass'] ?? ''))) {
            session_regenerate_id(true);
            $_SESSION['chalet_admin'] = true;
            json_out(['ok' => true]);
        }
        json_out(['error' => 'Wrong username or password.'], 401);

    case 'admin_logout':
        csrf_check();
        unset($_SESSION['chalet_admin']);
        json_out(['ok' => true]);

    case 'admin_bookings':
        require_admin();
        $where = [];
        $args = [];
        if (!empty($_GET['status'])) { $where[] = 'b.status = ?'; $args[] = $_GET['status']; }
        if (!empty($_GET['chalet'])) { $where[] = 'b.chalet_id = ?'; $args[] = (int) $_GET['chalet']; }
        if (($_GET['when'] ?? '') === 'upcoming') { $where[] = "b.check_out >= date('now')"; }
        if (($q = trim((string) ($_GET['q'] ?? ''))) !== '') { $where[] = '(b.guest_name LIKE ? OR b.code LIKE ?)'; array_push($args, "%$q%", "%$q%"); }
        $st = $db->prepare('SELECT b.*, c.name chalet FROM bookings b JOIN chalets c ON c.id = b.chalet_id'
            . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY b.check_in ASC LIMIT 200');
        $st->execute($args);
        json_out(['bookings' => $st->fetchAll(), 'chalets' => $db->query('SELECT id, name FROM chalets')->fetchAll()]);

    case 'admin_status':
        require_admin();
        csrf_check();
        $status = $in['status'] ?? '';
        if (!in_array($status, ['pending', 'confirmed', 'cancelled'], true)) {
            json_out(['error' => 'Invalid status'], 422);
        }
        $db->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$status, (int) ($in['id'] ?? 0)]);
        json_out(['ok' => true]);

    case 'admin_stats':
        require_admin();
        $month = date('Y-m');
        $stats = $db->query("SELECT
            SUM(status='pending') pending,
            SUM(status='confirmed' AND check_in >= date('now')) upcoming,
            SUM(CASE WHEN status='confirmed' AND strftime('%Y-%m', check_in) = '$month' THEN total ELSE 0 END) revenue_month,
            SUM(source='web') web_bookings
            FROM bookings")->fetch();
        $occ = $db->query("SELECT c.name, ROUND(100.0 * COALESCE(SUM(MIN(julianday(b.check_out), julianday('now','+30 day')) - MAX(julianday(b.check_in), julianday('now','start of day'))),0) / 30) pct
            FROM chalets c LEFT JOIN bookings b ON b.chalet_id = c.id AND b.status != 'cancelled'
              AND b.check_out > date('now') AND b.check_in < date('now','+30 day')
            GROUP BY c.id ORDER BY pct DESC")->fetchAll();
        json_out(['stats' => $stats, 'occupancy' => $occ]);

    default:
        json_out(['error' => 'Unknown action'], 400);
}
