<?php

const AD_COMMENT_MAX = 2000;
const AD_COMMENT_LIMIT = 10;

function fetch_ad_comments(PDO $db, int $adId): array
{
    $query = $db->prepare("SELECT id, name, body, created_at,
                                  EXISTS (SELECT 1 FROM team_comments t
                                          WHERE t.comment_id = comments.id) AS team
                           FROM comments
                           WHERE ad_id = ? ORDER BY id");
    $query->execute([$adId]);

    return array_map("ad_with_dates", $query->fetchAll());
}

function handle_ad_view(PDO $db, int $id): void
{
    global $twig;

    $method = $_SERVER["REQUEST_METHOD"];

    if (!in_array($method, ["GET", "HEAD", "POST"], true))
    {
        header("Allow: GET, HEAD, POST");
        show_error(405);
    }

    $ad = find_ad($db, $id);

    if ($ad === null)
    {
        show_error(404);
    }

    $form = ["name" => "", "body" => ""];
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
            header("Location: /ads/" . $id, true, 303);
            exit;
        }

        $form = ["name" => post_field("name"), "body" => post_field("body")];

        foreach (["name" => ["name", NAME_MAX], "body" => ["comment", AD_COMMENT_MAX]] as $field => [$label, $max])
        {
            if ($form[$field] === "")
            {
                $errors[] = "Please enter a $label.";
            }
            else if (mb_strlen($form[$field], "UTF-8") > $max)
            {
                $errors[] = "Your $label must be $max characters or fewer.";
            }
        }

        if ($asTeam && !has_team_token())
        {
            $errors[] = "Your team login has expired. Log in again, or untick \"Post as team member\".";
        }

        if (!$errors)
        {
            $key = "comment:" . hash("sha256", $_SERVER["REMOTE_ADDR"] ?? "");

            $db->exec("BEGIN IMMEDIATE");

            if (!$asTeam && is_rate_limited($db, $key, AD_COMMENT_LIMIT))
            {
                $db->exec("ROLLBACK");
                http_response_code(429);
                $errors[] = "You're commenting too quickly. Please try again in a few minutes.";
            }
            else
            {
                $insert = $db->prepare("INSERT INTO comments (ad_id, name, body, created_at)
                                        SELECT id, ?, ?, ? FROM ads WHERE id = ?");
                $insert->execute([$form["name"], $form["body"], time(), $id]);

                if ($asTeam && $insert->rowCount() === 1)
                {
                    $db->prepare("INSERT INTO team_comments (comment_id) VALUES (?)")
                       ->execute([(int)$db->lastInsertId()]);
                }

                $db->prepare("INSERT INTO throttle (ip_hash, created_at) VALUES (?, ?)")
                   ->execute([$key, time()]);
                $db->exec("COMMIT");

                header("Location: /ads/" . $id . "?commented=1", true, 303);
                exit;
            }
        }
    }

    echo $twig->render("ads-view.html.twig", [
        "ad"        => $ad,
        "my_vote"   => my_ad_votes($db)[$id] ?? 0,
        "comments"  => fetch_ad_comments($db, $id),
        "form"      => $form,
        "csrf"      => $isTeam ? $_SESSION["csrf"] : null,
        "asTeam"    => $asTeam,
        "errors"    => $errors,
        "commented" => isset($_GET["commented"]),
        "submitted" => isset($_GET["submitted"]),
        "limits"    => ["name" => NAME_MAX, "body" => AD_COMMENT_MAX],
    ]);
}
