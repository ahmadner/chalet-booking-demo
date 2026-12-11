<?php
/**
 * Shared helpers for the ahmadner.top demo apps.
 * Every demo keeps its SQLite database outside the web root and
 * rebuilds it from seed data every 24 hours, so visitors can click
 * around freely and nothing real is ever stored.
 */
declare(strict_types=1);

const DEMO_OWNER     = 'Ahmad Nueirat';
const DEMO_SERVICES  = 'https://services.ahmadner.top/';
const DEMO_PORTFOLIO = 'https://ahmadner.github.io/';
const DEMO_RESET_SEC = 86400;

ini_set('display_errors', '0');
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
}

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: SAMEORIGIN');

function data_dir(): string
{
    // public_html/<demo>/ -> up four levels is the account home (outside the web root).
    $home = dirname(__DIR__, 4);
    $dir  = (is_dir($home . '/domains') ? $home : sys_get_temp_dir()) . '/demo-data';
    if (!is_dir($dir)) {
        mkdir($dir, 0700, true);
    }
    return $dir;
}

/**
 * Open (and if needed rebuild) a demo database.
 * $build receives a fresh PDO and must create the schema and seed it.
 */
function demo_db(string $name, callable $build): PDO
{
    static $pool = [];
    if (isset($pool[$name])) {
        return $pool[$name];
    }
    $file  = data_dir() . "/{$name}.sqlite";
    $stamp = data_dir() . "/{$name}.stamp";
    $stale = is_file($file) && (!is_file($stamp) || time() - filemtime($stamp) > DEMO_RESET_SEC);
    if ($stale) {
        foreach (['', '-wal', '-shm'] as $suffix) {
            @unlink($file . $suffix);
        }
    }
    $fresh = !is_file($file);
    $pdo   = new PDO('sqlite:' . $file, null, null, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA journal_mode = WAL;');
    if ($fresh) {
        $pdo->beginTransaction();
        $build($pdo);
        $pdo->commit();
        touch(data_dir() . "/{$name}.stamp");
    }
    return $pool[$name] = $pdo;
}

function next_reset(string $name): string
{
    $stamp = data_dir() . "/{$name}.stamp";
    $left  = is_file($stamp) ? max(0, DEMO_RESET_SEC - (time() - filemtime($stamp))) : DEMO_RESET_SEC;
    return sprintf('%dh %02dm', intdiv($left, 3600), intdiv($left % 3600, 60));
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function csrf_check(): void
{
    $sent = $_POST['_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    if (!hash_equals(csrf_token(), (string) $sent)) {
        json_out(['error' => 'Session expired, reload the page.'], 419);
    }
}

function json_out($data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

/** Simple per-session rate limit: max $max hits per $window seconds for $key. */
function rate_limit(string $key, int $max, int $window = 60): bool
{
    $now = time();
    $hits = array_filter($_SESSION['rl'][$key] ?? [], fn ($t) => $t > $now - $window);
    if (count($hits) >= $max) {
        return false;
    }
    $hits[] = $now;
    $_SESSION['rl'][$key] = array_values($hits);
    return true;
}

/** Deterministic pseudo-random generator so seed data is identical after every reset. */
function seeded(int $seed): callable
{
    mt_srand($seed);
    return fn (int $min, int $max) => mt_rand($min, $max);
}

function demo_head(string $title, string $desc, string $accent = '#4f46e5'): void
{
    $t = h($title);
    $d = h($desc);
    echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$t}</title>
<meta name="description" content="{$d}">
<meta name="robots" content="index,follow">
<meta property="og:title" content="{$t}">
<meta property="og:description" content="{$d}">
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'><rect width='32' height='32' rx='8' fill='%23111827'/><text x='16' y='22' font-size='16' text-anchor='middle' fill='white' font-family='Arial' font-weight='700'>AN</text></svg>">
<link rel="stylesheet" href="style.css">
<style>:root{--accent:{$accent}}</style>
</head>
<body>
HTML;
}

function demo_banner(string $db, string $stack): void
{
    $reset = h(next_reset($db));
    $stack = h($stack);
    $svc = DEMO_SERVICES;
    $pf  = DEMO_PORTFOLIO;
    echo <<<HTML
<div class="demo-bar">
  <span><strong>Live demo</strong> &middot; seeded fake data &middot; resets in {$reset}</span>
  <span class="demo-stack">{$stack}</span>
  <span class="demo-links"><a href="{$pf}" target="_blank" rel="noopener">Ahmad Nueirat</a><a class="demo-hire" href="{$svc}">Hire me &rarr;</a></span>
</div>
HTML;
}

function demo_repo(): string
{
    $map = [
        'academy' => 'ustudy-academy-demo', 'chalet' => 'chalet-booking-demo', 'skinapi' => 'skin-analysis-api-demo',
        'chatbot' => 'telegram-bot-demo', 'library' => 'ufq-library-demo',
    ];
    $dir = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
    return isset($map[$dir]) ? 'https://github.com/ahmadner/' . $map[$dir] : 'https://github.com/ahmadner';
}

function demo_foot(): void
{
    $y = date('Y');
    $svc = DEMO_SERVICES;
    $pf  = DEMO_PORTFOLIO;
    $gh  = demo_repo();
    echo <<<HTML
<footer class="demo-foot">
  <p>Built by <a href="{$pf}" target="_blank" rel="noopener">Ahmad Nueirat</a>, Full Stack Developer &amp; DevOps Engineer. All names, people and numbers here are fictional.</p>
  <p><a href="{$gh}" target="_blank" rel="noopener">Source code on GitHub</a> &middot; <a href="{$svc}">Services &amp; pricing</a> &middot; <a href="{$svc}#demos">More demos</a> &middot; &copy; {$y}</p>
</footer>
</body>
</html>
HTML;
}
