<?php

require __DIR__ . "/vendor/autoload.php";

use Twig\Environment;
use Twig\Loader\FilesystemLoader;

// Must match server.php
const USERS_DB_FILE = __DIR__ . "/directory/data/sessions.sqlite";
const USERS_PING_TIMEOUT = 120;

$twig = new Environment(new FilesystemLoader(__DIR__ . "/templates"), [
    "cache" => false
]);

require __DIR__ . "/styleselect.php";
$twig->addGlobal("style", choose_style(__DIR__ . "/css"));

function format_duration($seconds)
{
    $seconds = max(0, (int)$seconds);
    if ($seconds < 60) return $seconds . "s";
    $m = intdiv($seconds, 60);
    if ($m < 60) return $m . "m";
    $h = intdiv($m, 60);
    if ($h < 24) return $h . "h " . ($m % 60) . "m";
    return intdiv($h, 24) . "d " . ($h % 24) . "h";
}

$path = trim(parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH), "/");
$isSearch = strcasecmp(rtrim($path, "/"), "users/search") === 0;

$query = "";
if ($isSearch) {
    $query = isset($_GET["q"]) && is_string($_GET["q"]) ? trim($_GET["q"]) : "";
    $query = mb_substr($query, 0, 100);
    if ($query === "") {
        header("Location: /users", true, 302);
        exit;
    }
}

$rows = [];
$error = null;

if (is_file(USERS_DB_FILE)) {
    try {
        $pdo = new PDO("sqlite:" . USERS_DB_FILE, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec("PRAGMA busy_timeout = 5000");

        $cutoff = time() - USERS_PING_TIMEOUT;

        if ($isSearch) {
            $like = "%" . str_replace(["\\", "%", "_"], ["\\\\", "\\%", "\\_"], $query) . "%";
            $st = $pdo->prepare(
                "SELECT * FROM sessions
                 WHERE online = 1 AND last_ping >= :c
                   AND (username LIKE :q ESCAPE '\\' OR display_name LIKE :q ESCAPE '\\')
                 ORDER BY last_ping DESC
                 LIMIT 100"
            );
            $st->execute([":c" => $cutoff, ":q" => $like]);
        } else {
            $st = $pdo->prepare(
                "SELECT * FROM sessions
                 WHERE online = 1 AND last_ping >= :c
                 ORDER BY last_ping DESC"
            );
            $st->execute([":c" => $cutoff]);
        }

        $now = time();
        foreach ($st->fetchAll() as $r) {
            $connected = $r["connected_at"] !== null ? (int)$r["connected_at"] : null;
            $rows[] = [
                "display_name" => $r["display_name"] !== null && $r["display_name"] !== "" ? $r["display_name"] : "-",
                "username"     => $r["username"] !== null && $r["username"] !== "" ? $r["username"] : "-",
                "plugin"       => $r["plugin"] ?? "-",
                "version"      => trim(($r["skymu_build_version"] ?? "") . " " . ($r["skymu_build_codename"] ?? "")) ?: "-",
                "connected"    => $connected !== null ? gmdate("Y-m-d H:i", $connected) . " UTC" : "Unknown",
                "online_for"   => $connected !== null ? format_duration($now - $connected) : "Unknown",
            ];
        }
    } catch (Exception $e) {
        http_response_code(503);
        $error = "The user list is temporarily unavailable.";
    }
}

header("Cache-Control: no-cache");

echo $twig->render("users.html.twig", [
    "query"     => $query,
    "users"     => $rows,
    "count"     => count($rows),
    "error"     => $error,
]);