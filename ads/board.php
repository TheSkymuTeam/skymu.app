<?php

require_once dirname(__DIR__) . "/admin/common.php";
require_once __DIR__ . "/board-lib.php";
require_once __DIR__ . "/board-votes.php";

function handle_ad_submit(PDO $db): void
{
    global $twig;

    $method = $_SERVER["REQUEST_METHOD"];

    if (!in_array($method, ["GET", "HEAD", "POST"], true))
    {
        header("Allow: GET, HEAD, POST");
        show_error(405);
    }

    $form = ["name" => "", "creator" => "", "link" => "", "notes" => ""];
    $errors = [];
    $isTeam = is_team_session();
    $asTeam = $method === "POST" ? isset($_POST["team"]) : $isTeam;

    if ($method === "POST")
    {
        if (!is_same_origin())
        {
            show_error(403);
        }

        if (!$_POST && !$_FILES && (int)($_SERVER["CONTENT_LENGTH"] ?? 0) > 0)
        {
            $errors[] = "Your upload was too large. Each image can be 1 MB at most.";
        }
        else
        {
            if (post_field("website") !== "")
            {
                header("Location: /ads", true, 303);
                exit;
            }

            [$form, $images, $errors] = validate_ad($db, $_POST, $_FILES);

            if ($asTeam && !has_team_token())
            {
                $errors[] = "Your team login has expired. Log in again, or untick \"Post as team member\".";
            }

            if (!$errors)
            {
                $ipHash = hash("sha256", $_SERVER["REMOTE_ADDR"] ?? "");

                $db->exec("BEGIN IMMEDIATE");

                if (!$asTeam && is_rate_limited($db, $ipHash, AD_RATE_LIMIT))
                {
                    $db->exec("ROLLBACK");
                    http_response_code(429);
                    $errors[] = "You're submitting too quickly. Please try again in a few minutes.";
                }
                else
                {
                    $id = insert_ad($db, $form, $images, $asTeam);

                    if ($id === null)
                    {
                        $db->exec("ROLLBACK");
                        error_log("board.php: could not store uploaded images");
                        http_response_code(500);
                        $errors[] = "Your images could not be saved. Please try again later.";
                    }
                    else
                    {
                        $db->prepare("INSERT INTO throttle (ip_hash, created_at) VALUES (?, ?)")
                           ->execute([$ipHash, time()]);
                        $db->exec("COMMIT");

                        header("Location: /ads/" . $id . "?submitted=1", true, 303);
                        exit;
                    }
                }
            }

            $form = ["name" => clean_text($_POST["name"] ?? ""), "creator" => clean_text($_POST["creator"] ?? ""),
                     "link" => clean_text($_POST["link"] ?? ""), "notes" => clean_text($_POST["notes"] ?? "")];
        }
    }

    echo $twig->render("ads-submit.html.twig", [
        "form"   => $form,
        "csrf"   => $isTeam ? $_SESSION["csrf"] : null,
        "asTeam" => $asTeam,
        "errors" => $errors,
        "sizes"  => AD_SIZES,
        "limits" => ["name" => AD_NAME_MAX, "creator" => NAME_MAX, "link" => AD_LINK_MAX, "notes" => AD_NOTES_MAX],
    ]);
}

function handle_ad_list(PDO $db): void
{
    global $twig;

    [$sort, $status] = ad_list_options($_GET);
    $current = filter_input(INPUT_GET, "p", FILTER_VALIDATE_INT) ?: 1;

    $counts = $db->query("SELECT status, COUNT(*) FROM ads GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

    echo $twig->render("ads.html.twig", fetch_ads_page($db, $current, $sort, $status) + [
        "counts"   => $counts,
        "total_all" => array_sum($counts),
        "sort"     => $sort,
        "sorts"    => AD_SORTS,
        "status"   => $status,
        "my_votes" => my_ad_votes($db),
    ]);
}

function handle_ad_image(PDO $db, int $id, string $size): void
{
    if (!in_array($_SERVER["REQUEST_METHOD"], ["GET", "HEAD"], true))
    {
        header("Allow: GET, HEAD");
        show_error(405);
    }

    $query = $db->prepare("SELECT a.format FROM ads a
                           JOIN ad_images i ON i.ad_id = a.id
                           WHERE a.id = ? AND i.size = ?");
    $query->execute([$id, $size]);
    $format = $query->fetchColumn();

    if ($format === false || !in_array($size, AD_SIZES, true))
    {
        show_error(404);
    }

    $path = ad_upload_path($id, $size, $format);

    if (!is_file($path))
    {
        show_error(404);
    }

    header("Content-Type: image/" . $format);
    header("Content-Length: " . filesize($path));
    header("X-Content-Type-Options: nosniff");
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header("Cache-Control: public, max-age=3600");
    readfile($path);
    exit;
}

$path = trim((string)parse_url($_SERVER["REQUEST_URI"], PHP_URL_PATH), "/");

try
{
    $db = open_ad_database();

    if (preg_match('#(?:^|/)ads/image/([0-9]{1,18})/([0-9]{2,4}x[0-9]{2,4})$#', $path, $match))
    {
        handle_ad_image($db, (int)$match[1], $match[2]);
    }
    else if (preg_match('#(?:^|/)ads/([0-9]{1,18})/vote$#', $path, $match))
    {
        handle_ad_vote($db, (int)$match[1]);
    }
    else if (preg_match('#(?:^|/)ads/([0-9]{1,18})$#', $path, $match))
    {
        handle_ad_view($db, (int)$match[1]);
    }
    else if (preg_match('#(?:^|/)ads/submit$#', $path))
    {
        handle_ad_submit($db);
    }
    else
    {
        handle_ad_list($db);
    }
}
catch (Throwable $e)
{
    error_log("board.php: " . $e->getMessage());
    show_error(500);
}
