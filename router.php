<?php

require __DIR__ . "/vendor/autoload.php";

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use League\CommonMark\CommonMarkConverter;

$loader = new FilesystemLoader(__DIR__ . "/templates");

$twig = new Environment($loader, [
    // XXX(omega): change to true when developing
    "cache" => false
]);

require __DIR__ . "/platform.php";
require __DIR__ . "/styleselect.php";
$twig->addGlobal("style", choose_style(__DIR__ . "/css"));

$markdown = new CommonMarkConverter();

$path = parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH);
$path = trim($path, "/");

if ($path == "")
{
    $scene = ["chat", "call"][random_int(0, 1)];
    $heroLight = "client-" . $scene . "-light.png";
    $heroDark = "client-" . $scene . "-dark.png";

    $prefersDark = ($_SERVER["HTTP_SEC_CH_PREFERS_COLOR_SCHEME"] ?? "") === "dark";

    send_client_hint_headers();

    $platform = detect_platform();

    echo $twig->render("index.html.twig", [
        "hero_light"     => $heroLight,
        "hero_dark"      => $heroDark,
        "hero_default"   => $prefersDark ? $heroDark : $heroLight,
        "download_label" => $platform["label"] ?? null,
    ]);
    exit;
}

$path = preg_replace("/[^A-Za-z0-9_\/-]/", "", $path);

if ($path === "download")
{
    handle_download();
}

$file = __DIR__ . "/pages/" . $path . ".md";

if (!is_file($file))
{
    http_response_code(404);
    $_SERVER["REDIRECT_STATUS"] = 404;
    require __DIR__ . "/error.php";
    exit;
}

$pageTitle = ucwords(str_replace('-', ' ', $path));
$markdownText = file_get_contents($file);
$html = $markdown->convert($markdownText);
if (is_object($html))
    $html = $html->getContent();

echo $twig->render("page.html.twig", [
    "content" => $html,
    "page" => $pageTitle
]);