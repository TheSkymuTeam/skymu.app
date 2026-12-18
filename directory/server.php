<?php
/*
 * Skymu user count server 
 * PHP 7.4+ SQLite WAL
 * Endpoints: GET /token, POST /set_status, POST /ping, GET /list (alias /users), GET /search?q=, GET /count
 */

define('DB_FILE', __DIR__ . '/data/sessions.sqlite');
define('ARCHIVE_FILE', __DIR__ . '/data/archive.jsonl');
define('PING_TIMEOUT', 120);   // seconds without a ping before a user counts as offline
define('SESSION_TTL', 86400);  // delete sessions idle longer than this
define('UNUSED_TTL', 600);     // delete tokens never registered via /set_status

function send_json($data, $status = 200)
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function read_json_body()
{
    $data = json_decode(file_get_contents('php://input'), true);
    if (!is_array($data)) {
        send_json(array('error' => 'Invalid JSON'), 400);
    }
    return $data;
}

function clean_str($v, $max = 100)
{
    if (!is_string($v)) return null;
    return preg_match('/^.{0,' . $max . '}/us', $v, $m) ? $m[0] : null;
}

function archive_append($entry)
{
    $fp = @fopen(ARCHIVE_FILE, 'ab');
    if (!$fp) return;
    if (flock($fp, LOCK_EX)) {
        fwrite($fp, json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
        fflush($fp);
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

function archive_close($id, $ts)
{
    $fp = @fopen(ARCHIVE_FILE, 'c+');
    if (!$fp) return;
    if (flock($fp, LOCK_EX)) {
        $content = stream_get_contents($fp);
        $pos = strrpos($content, '{"id":"' . $id . '"');
        if ($pos !== false && ($pos === 0 || $content[$pos - 1] === "\n")) {
            $end = strpos($content, "\n", $pos);
            if ($end === false) $end = strlen($content);
            $entry = json_decode(substr($content, $pos, $end - $pos), true);
            if (is_array($entry)) {
                $entry['disconnected_at'] = (int)$ts;
                $line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
                $new = substr($content, 0, $pos) . $line . substr($content, $end);
                rewind($fp);
                fwrite($fp, $new);
                ftruncate($fp, strlen($new));
                fflush($fp);
            }
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
}

function db()
{
    static $pdo = null;
    if ($pdo) return $pdo;

    $dir = dirname(DB_FILE);
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) {
        send_json(array('error' => 'Could not create data directory'), 500);
    }
    // Keep the DB from being downloaded on Apache hosts
    if (!is_file($dir . '/.htaccess')) {
        @file_put_contents($dir . '/.htaccess', "Require all denied\nDeny from all\n");
    }

    try {
        $pdo = new PDO('sqlite:' . DB_FILE, null, null, array(
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ));
        $pdo->exec('PRAGMA busy_timeout = 5000');   // wait for locks instead of failing
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        $pdo->exec('CREATE TABLE IF NOT EXISTS sessions (
            token TEXT PRIMARY KEY,
            display_name TEXT, username TEXT, identifier TEXT, plugin TEXT,
            skymu_build_codename TEXT, skymu_build_version TEXT,
            connected_at INTEGER,
            archive_id TEXT,
            online INTEGER NOT NULL DEFAULT 0,
            registered INTEGER NOT NULL DEFAULT 0,
            last_ping INTEGER NOT NULL
        )');
        $cols = array_column($pdo->query('PRAGMA table_info(sessions)')->fetchAll(), 'name');
        if (!in_array('archive_id', $cols, true)) {
            $pdo->exec('ALTER TABLE sessions ADD COLUMN archive_id TEXT');
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS idx_sessions_ping ON sessions(last_ping)');
    } catch (Exception $e) {
        send_json(array('error' => 'Database unavailable'), 500);
    }

    // Occasional cleanup (~1 in 20 requests) instead of on every request
    if (mt_rand(1, 20) === 1) {
        $now = time();
        $st = $pdo->prepare('SELECT token, archive_id, last_ping FROM sessions WHERE last_ping < :a OR (registered = 0 AND last_ping < :b)');
        $st->execute(array(':a' => $now - SESSION_TTL, ':b' => $now - UNUSED_TTL));
        $del = $pdo->prepare('DELETE FROM sessions WHERE token = :t AND last_ping = :p');
        foreach ($st->fetchAll() as $r) {
            $del->execute(array(':t' => $r['token'], ':p' => $r['last_ping']));
            if ($del->rowCount() === 1 && $r['archive_id'] !== null) {
                archive_close($r['archive_id'], $r['last_ping']);
            }
        }
    }
    return $pdo;
}

function cutoff() { return time() - PING_TIMEOUT; }

function online_count()
{
    $st = db()->prepare('SELECT COUNT(*) FROM sessions WHERE online = 1 AND last_ping >= :c');
    $st->execute(array(':c' => cutoff()));
    return (int)$st->fetchColumn();
}

function user_row($r)
{
    return array(
        'display_name' => $r['display_name'],
        'username' => $r['username'],
        'plugin' => $r['plugin'],
        'skymu_build_codename' => $r['skymu_build_codename'],
        'skymu_build_version' => $r['skymu_build_version'],
        'online' => true,
        'connected_at' => $r['connected_at'] !== null ? (int)$r['connected_at'] : 'unknown',
        'last_ping' => (int)$r['last_ping'],
    );
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
foreach (array('/userver', '/directory') as $prefix) {
    if (strpos($path, $prefix) === 0) {
        $path = substr($path, strlen($prefix));
        break;
    }
}
$path = rtrim($path, '/');
if ($path === '') $path = '/';

/* GET /token */
if ($method === 'GET' && $path === '/token') {
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO sessions (token, last_ping) VALUES (:t, :n)')
        ->execute(array(':t' => $token, ':n' => time()));
    send_json(array('token' => $token));
}

/* POST /set_status */
if ($method === 'POST' && $path === '/set_status') {
    $data = read_json_body();

    if (!isset($data['token']) || !array_key_exists('online', $data)) {
        send_json(array('error' => 'Missing token or online field'), 400);
    }
    if (!is_bool($data['online'])) {
        send_json(array('error' => 'The online field must be a boolean'), 400);
    }
    if (!is_string($data['token'])) {
        send_json(array('error' => 'Invalid token'), 401);
    }

    $display_name = clean_str(isset($data['display_name']) ? $data['display_name'] : null);
    $username = clean_str(isset($data['username']) ? $data['username'] : null);
    $identifier = clean_str(isset($data['identifier']) ? $data['identifier'] : null, 200);
    $plugin = clean_str(isset($data['plugin']) ? $data['plugin'] : null);
    $codename = clean_str(isset($data['skymu_build_codename']) ? $data['skymu_build_codename'] : null);
    $version = clean_str(isset($data['skymu_build_version']) ? $data['skymu_build_version'] : null);

    $sel = db()->prepare('SELECT archive_id, last_ping FROM sessions WHERE token = :t');
    $sel->execute(array(':t' => $data['token']));
    $row = $sel->fetch();
    if (!$row) {
        send_json(array('error' => 'Invalid token'), 401);
    }

    $now = time();
    $archive_id = $row['archive_id'];
    $connected_at = null;

    if ($data['online']) {
        if ($archive_id !== null && (int)$row['last_ping'] < cutoff()) {
            archive_close($archive_id, $row['last_ping']);
            $archive_id = null;
        }
        if ($archive_id === null) {
            $archive_id = bin2hex(random_bytes(8));
            $connected_at = $now;
            archive_append(array(
                'id' => $archive_id,
                'display_name' => $display_name,
                'username' => $username,
                'identifier' => $identifier,
                'plugin' => $plugin,
                'skymu_build_codename' => $codename,
                'skymu_build_version' => $version,
                'connected_at' => $connected_at,
            ));
        }
    } elseif ($archive_id !== null) {
        archive_close($archive_id, $now);
        $archive_id = null;
    }

    $st = db()->prepare('UPDATE sessions SET
        display_name = :dn, username = :un, identifier = :id, plugin = :pl,
        skymu_build_codename = :cn, skymu_build_version = :ver,
        online = :on, registered = 1, connected_at = COALESCE(:ca, connected_at),
        archive_id = :aid, last_ping = :now
        WHERE token = :t');
    $st->execute(array(
        ':dn' => $display_name,
        ':un' => $username,
        ':id' => $identifier,
        ':pl' => $plugin,
        ':cn' => $codename,
        ':ver' => $version,
        ':ca' => $connected_at,
        ':on' => $data['online'] ? 1 : 0,
        ':aid' => $archive_id,
        ':now' => $now,
        ':t' => $data['token'],
    ));

    if ($st->rowCount() === 0) {
        send_json(array('error' => 'Invalid token'), 401);
    }

    send_json(array('success' => true, 'online' => $data['online'], 'total_online' => online_count()));
}

/* POST /ping */
if ($method === 'POST' && $path === '/ping') {
    $data = read_json_body();
    if (empty($data['token']) || !is_string($data['token'])) {
        send_json(array('error' => 'Missing token field'), 400);
    }

    $st = db()->prepare('UPDATE sessions SET last_ping = :now WHERE token = :t');
    $st->execute(array(':now' => time(), ':t' => $data['token']));
    if ($st->rowCount() === 0) {
        send_json(array('error' => 'Invalid token'), 401);
    }

    $st = db()->prepare('SELECT online FROM sessions WHERE token = :t');
    $st->execute(array(':t' => $data['token']));
    send_json(array('success' => true, 'online' => (bool)$st->fetchColumn(), 'timestamp' => microtime(true)));
}

/* GET /list (and /users, which the header comment used to advertise) */
if ($method === 'GET' && ($path === '/list' || $path === '/users')) {
    $st = db()->prepare('SELECT * FROM sessions WHERE online = 1 AND last_ping >= :c ORDER BY last_ping DESC');
    $st->execute(array(':c' => cutoff()));
    $users = array_map('user_row', $st->fetchAll());
    send_json(array('online_count' => count($users), 'users' => $users, 'timestamp' => microtime(true)));
}

/* GET /search?q=term */
if ($method === 'GET' && $path === '/search') {
    $q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';
    if ($q === '') {
        send_json(array('error' => 'Missing search query parameter q'), 400);
    }
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';

    $st = db()->prepare("SELECT * FROM sessions
        WHERE online = 1 AND last_ping >= :c
          AND (username LIKE :q ESCAPE '\\' OR display_name LIKE :q ESCAPE '\\')
        LIMIT 100");
    $st->execute(array(':c' => cutoff(), ':q' => $like));
    $users = array_map('user_row', $st->fetchAll());
    send_json(array('online_count' => count($users), 'users' => $users, 'timestamp' => microtime(true)));
}

/* GET /count */
if ($method === 'GET' && $path === '/count') {
    send_json(array('type' => 'user_count', 'count' => online_count()));
}

if ($path === '/ws') {
    send_json(array('error' => 'WebSockets are not supported by this PHP shared-hosting version. Poll GET /count instead.'), 501);
}

send_json(array('error' => 'Not found'), 404);