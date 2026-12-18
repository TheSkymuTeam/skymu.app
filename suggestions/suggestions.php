<?php

require_once dirname(__DIR__) . "/admin/common.php";
require_once __DIR__ . "/suggestions-lib.php";
require_once __DIR__ . "/suggestions-api.php";
require_once __DIR__ . "/suggestions-votes.php";

function handle_submit(PDO $db): void
{
    global $twig;

    $method = $_SERVER["REQUEST_METHOD"];

    if (!in_array($method, ["GET", "HEAD", "POST"], true))
    {
        header("Allow: GET, HEAD, POST");
        show_error(405);
    }

    $preset = clean_text($_GET["category"] ?? "");
    $form = ["title" => "", "body" => "", "suggestor" => "",
             "category" => isset(CATEGORIES[$preset]) ? $preset : ""];
    $errors = [];
    $isTeam = is_team_session();
    $asTeam = $method === "POST" ? isset($_POST["team"]) : $isTeam;

    if ($method === "POST")
    {
        if (!is_same_origin())
        {
            show_error(403);
        }

        if (post_field("website") !== "")
        {
            header("Location: /suggestions", true, 303);
            exit;
        }

        [$form, $errors] = validate_suggestion($_POST);

        if ($asTeam && !has_team_token())
        {
            $errors[] = "Your team login has expired. Log in again, or untick \"Post as team member\".";
        }

        if (!$errors)
        {
            $ipHash = hash("sha256", $_SERVER["REMOTE_ADDR"] ?? "");

            $db->exec("BEGIN IMMEDIATE");

            if (!$asTeam && is_rate_limited($db, $ipHash, RATE_LIMIT))
            {
                $db->exec("ROLLBACK");
                http_response_code(429);
                $errors[] = "You're submitting too quickly. Please try again in a few minutes.";
            }
            else
            {
                $id = insert_suggestion($db, $form, $asTeam);
                $db->prepare("INSERT INTO throttle (ip_hash, created_at) VALUES (?, ?)")
                   ->execute([$ipHash, time()]);
                $db->exec("COMMIT");

                header("Location: /suggestions/" . $id . "?submitted=1", true, 303);
                exit;
            }
        }
    }

    echo $twig->render("suggestions-submit.html.twig", [
        "form"   => $form,
        "csrf"   => $isTeam ? $_SESSION["csrf"] : null,
        "asTeam" => $asTeam,
        "errors" => $errors,
        "limits" => ["title" => TITLE_MAX, "suggestor" => NAME_MAX, "body" => BODY_MAX],
    ]);
}

function handle_list(PDO $db): void
{
    global $twig;

    [$sort, $category] = list_options($_GET);
    $current = filter_input(INPUT_GET, "p", FILTER_VALIDATE_INT) ?: 1;
    $labels = CATEGORIES + ["none" => "Uncategorised"];

    $counts = $db->query("SELECT COALESCE(c.category, 'none'), COUNT(*)
                          FROM suggestions s
                          LEFT JOIN suggestion_categories c ON c.suggestion_id = s.id
                          GROUP BY 1")->fetchAll(PDO::FETCH_KEY_PAIR);

    $sections = [];
    $paging = ["current" => 1, "pages" => 1];

    foreach ($category !== null ? [$category] : array_keys($labels) as $slug)
    {
        $result = $category !== null
            ? fetch_page($db, $current, $sort, $slug)
            : fetch_page($db, 1, $sort, $slug, PER_CATEGORY);

        if ($category !== null)
        {
            $paging = ["current" => $result["current"], "pages" => $result["pages"]];
        }

        if ($result["total"] > 0 || $category !== null)
        {
            $sections[] = ["slug" => $slug, "label" => $labels[$slug],
                           "total" => $result["total"], "suggestions" => $result["suggestions"]];
        }
    }

    echo $twig->render("suggestions.html.twig", $paging + [
        "sections" => $sections,
        "counts"   => $counts,
        "sort"     => $sort,
        "sorts"    => SORTS,
        "category" => $category,
        "my_votes" => my_votes($db),
    ]);
}

$path = trim((string)parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH), "/");

$api = preg_match('#(?:^|/)api/(list|submit|batchsubmit)$#', $path, $match) ? $match[1] : null;

try
{
    $db = open_database();

    if ($api !== null)
    {
        handle_api($db, $api);
    }
    else if (preg_match('#(?:^|/)suggestions/([0-9]{1,18})/vote$#', $path, $match))
    {
        handle_vote($db, (int)$match[1]);
    }
    else if (preg_match('#(?:^|/)suggestions/([0-9]{1,18})$#', $path, $match))
    {
        handle_view($db, (int)$match[1]);
    }
    else if (substr($path, -7) === "/submit")
    {
        handle_submit($db);
    }
    else
    {
        handle_list($db);
    }
}
catch (Throwable $e)
{
    error_log("suggestions.php: " . $e->getMessage());

    if ($api !== null)
    {
        send_json(500, ["error" => "An unexpected error occurred."]);
    }

    show_error(500);
}
