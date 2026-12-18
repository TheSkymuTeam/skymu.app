<?php

require_once __DIR__ . "/vendor/autoload.php";

use Twig\Environment;
use Twig\Loader\FilesystemLoader;

$code = (int)($_SERVER["REDIRECT_STATUS"] ?? 500);

if ($code < 400 && isset($_GET["code"]) && ctype_digit((string)$_GET["code"]))
{
    $code = (int)$_GET["code"];
}

if ($code < 400 || $code > 599)
{
    $code = 404;
}

$statuses = [
    400 => ["Bad Request", "The request could not be understood."],
    401 => ["Unauthorized", "Authentication is required."],
    402 => ["Payment Required", "Payment is required."],
    403 => ["Forbidden", "Access denied."],
    404 => ["Page not found", "Page not found"],
    405 => ["Method Not Allowed", "This action is not allowed."],
    408 => ["Request Timeout", "The request timed out."],
    409 => ["Conflict", "A conflict occurred."],
    410 => ["Gone", "This resource is no longer available."],
    418 => ["I'm a Teapot", "The server refuses to brew coffee."],
    429 => ["Too Many Requests", "Please try again later."],
    500 => ["Internal Server Error", "An unexpected error occurred."],
    501 => ["Not Implemented", "This feature is not available."],
    502 => ["Bad Gateway", "An upstream server returned an invalid response."],
    503 => ["Service Unavailable", "The service is temporarily unavailable."],
    504 => ["Gateway Timeout", "An upstream server timed out."],
];

if (isset($statuses[$code]))
{
    [$title, $message] = $statuses[$code];
}
else if ($code >= 500)
{
    $title = "Server Error";
    $message = "The server encountered an error.";
}
else
{
    $title = "Client Error";
    $message = "There is a problem with the request.";
}

if (!isset($twig))
{
    $twig = new Environment(
        new FilesystemLoader(__DIR__ . "/templates"),
        ["cache" => false]
    );

    require_once __DIR__ . "/styleselect.php";
    $twig->addGlobal("style", choose_style(__DIR__ . "/css"));
}

http_response_code($code);

try
{
    echo $twig->render("error.html.twig", [
        "code"    => $code,
        "title"   => $title,
        "message" => $message,
    ]);
}
catch (Throwable $e)
{
    header("Content-Type: text/plain; charset=UTF-8");
    echo "Error $code: $title";
}