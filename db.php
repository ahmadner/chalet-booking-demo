<?php
require_once __DIR__ . '/_common.php';

const CHALET_ADMIN_USER = 'demo';
const CHALET_ADMIN_PASS = 'demo1234';

function chalet_db(): PDO
{
    return demo_db('chalet', function (PDO $db) {
        $db->exec(<<<SQL
CREATE TABLE chalets (
  id INTEGER PRIMARY KEY, slug TEXT UNIQUE NOT NULL, name TEXT NOT NULL, location TEXT NOT NULL,
  description TEXT NOT NULL, capacity INTEGER NOT NULL, bedrooms INTEGER NOT NULL,
  price_weekday INTEGER NOT NULL, price_weekend INTEGER NOT NULL, rating REAL NOT NULL,
  amenities TEXT NOT NULL, hue INTEGER NOT NULL
);
CREATE TABLE extras (id INTEGER PRIMARY KEY, name TEXT NOT NULL, price INTEGER NOT NULL, per TEXT NOT NULL CHECK (per IN ('stay','night')));
CREATE TABLE bookings (
  id INTEGER PRIMARY KEY, code TEXT UNIQUE NOT NULL, chalet_id INTEGER NOT NULL REFERENCES chalets(id),
  guest_name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT NOT NULL, guests INTEGER NOT NULL,
  check_in TEXT NOT NULL, check_out TEXT NOT NULL, extras TEXT NOT NULL DEFAULT '[]',
  total INTEGER NOT NULL, status TEXT NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','confirmed','cancelled')),
  source TEXT NOT NULL DEFAULT 'seed', created_at TEXT NOT NULL
);
CREATE INDEX idx_book_range ON bookings(chalet_id, check_in, check_out);
SQL);
        $chalets = [
            ['Olive Grove Retreat', 'Jericho', 'Stone chalet among olive trees with a heated pool and a shaded majlis.', 12, 3, 140, 190, 4.9, ['Heated pool', 'BBQ area', 'Wi-Fi', 'Parking', 'Kids playground'], 95],
            ['Sunset Ridge Villa', 'Ramallah hills', 'Hilltop villa with a sunset terrace, fire pit and a large garden.', 16, 4, 180, 240, 4.8, ['Infinity pool', 'Fire pit', 'Wi-Fi', 'Smart TV', 'Parking'], 25],
            ['Palm Court Chalet', 'Jericho', 'Family chalet with a palm-lined courtyard and a separate kids pool.', 10, 2, 110, 150, 4.7, ['Pool', 'Kids pool', 'BBQ area', 'Air conditioning'], 160],
            ['Cedar Cabin', 'Birzeit', 'Cozy wooden cabin for small groups, with a jacuzzi and mountain view.', 6, 2, 90, 125, 4.9, ['Jacuzzi', 'Fireplace', 'Wi-Fi', 'Coffee corner'], 130],
            ['Blue Lagoon House', 'Dead Sea road', 'Modern house with a large pool, sound system and an outdoor kitchen.', 20, 5, 220, 300, 4.6, ['Large pool', 'Sound system', 'Outdoor kitchen', 'Parking', 'Wi-Fi'], 205],
            ['Desert Rose Lodge', 'Jericho', 'Quiet lodge with a covered pool, ideal for winter weekends.', 8, 2, 100, 140, 4.8, ['Covered pool', 'Heating', 'BBQ area', 'Board games'], 340],
        ];
        $cq = $db->prepare('INSERT INTO chalets (slug,name,location,description,capacity,bedrooms,price_weekday,price_weekend,rating,amenities,hue) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        foreach ($chalets as $c) {
            $slug = trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($c[0])), '-');
            $c[8] = json_encode($c[8]);
            $cq->execute(array_merge([$slug], $c));
        }
        $eq = $db->prepare('INSERT INTO extras (name, price, per) VALUES (?,?,?)');
        foreach ([['Pool heating', 25, 'night'], ['BBQ kit and charcoal', 15, 'stay'], ['Final cleaning', 30, 'stay'], ['Late checkout (6 PM)', 35, 'stay'], ['Breakfast tray', 40, 'night']] as $e) {
            $eq->execute($e);
        }

        $first = ['Sami', 'Huda', 'Tariq', 'Noor', 'Basel', 'Dana', 'Fadi', 'Leen', 'Majd', 'Reem', 'Ziad', 'Salma'];
        $last  = ['Odeh', 'Barghouti', 'Shaheen', 'Khalil', 'Mansour', 'Hamdan', 'Saad', 'Najjar'];
        $rand  = seeded(2408);
        $bq = $db->prepare('INSERT INTO bookings (code,chalet_id,guest_name,phone,email,guests,check_in,check_out,extras,total,status,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
        $today = new DateTimeImmutable('today');
        foreach ($db->query('SELECT * FROM chalets')->fetchAll() as $c) {
            $day = $rand(-20, 3);
            while ($day < 75) {
                $nights = $rand(1, 3);
                $in  = $today->modify("$day day");
                $out = $in->modify("+$nights day");
                $name = $first[$rand(0, 11)] . ' ' . $last[$rand(0, 7)];
                $total = chalet_price($c, $in->format('Y-m-d'), $out->format('Y-m-d'))['nights_total'];
                $status = $in < $today ? 'confirmed' : ['confirmed', 'confirmed', 'confirmed', 'confirmed', 'confirmed', 'pending'][$rand(0, 5)];
                $bq->execute([
                    chalet_code($rand), $c['id'], $name, '+970 59 ' . $rand(100, 999) . ' ' . $rand(1000, 9999),
                    strtolower(str_replace(' ', '.', $name)) . '@example.com', $rand(2, (int) $c['capacity']),
                    $in->format('Y-m-d'), $out->format('Y-m-d'), '[]', $total, $status,
                    $in->modify('-' . $rand(3, 30) . ' day')->format('Y-m-d H:i:s'),
                ]);
                $day += $nights + $rand(1, 6);
            }
        }
    });
}

function chalet_code(?callable $rand = null): string
{
    $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = 'CH-';
    for ($i = 0; $i < 6; $i++) {
        $s .= $abc[$rand ? $rand(0, 31) : random_int(0, 31)];
    }
    return $s;
}

/** Thursday and Friday nights use the weekend rate. */
function chalet_price(array $chalet, string $in, string $out, array $extras = []): array
{
    $d1 = new DateTimeImmutable($in);
    $d2 = new DateTimeImmutable($out);
    $nights = [];
    for ($d = $d1; $d < $d2; $d = $d->modify('+1 day')) {
        $weekend = in_array((int) $d->format('N'), [4, 5], true);
        $nights[] = ['date' => $d->format('Y-m-d'), 'weekend' => $weekend, 'price' => (int) ($weekend ? $chalet['price_weekend'] : $chalet['price_weekday'])];
    }
    $nightsTotal = array_sum(array_column($nights, 'price'));
    $lines = [];
    foreach ($extras as $e) {
        $amount = $e['per'] === 'night' ? $e['price'] * count($nights) : (int) $e['price'];
        $lines[] = ['name' => $e['name'], 'amount' => $amount];
    }
    $extrasTotal = array_sum(array_column($lines, 'amount'));
    return [
        'nights' => $nights, 'nights_total' => $nightsTotal, 'extras' => $lines,
        'extras_total' => $extrasTotal, 'total' => $nightsTotal + $extrasTotal,
    ];
}

function chalet_is_admin(): bool
{
    return !empty($_SESSION['chalet_admin']);
}
