<?php

const COMMENT_MAX = 2000;
const COMMENT_LIMIT = 10;

function find_suggestion(PDO $db, int $id): ?array
{
    $query = $db->prepare("SELECT id, title, body, suggestor, created_at,
                                  added, added_version, assigned_to, priority,
                                  (SELECT category FROM suggestion_categories sc
                                   WHERE sc.suggestion_id = suggestions.id) AS category,
                                  EXISTS (SELECT 1 FROM team_suggestions t
                                          WHERE t.suggestion_id = suggestions.id) AS team,
                                  (SELECT COUNT(*) FROM votes v
                                   WHERE v.suggestion_id = suggestions.id AND v.value = 1) AS upvotes,
                                  (SELECT COUNT(*) FROM votes v
                                   WHERE v.suggestion_id = suggestions.id AND v.value = -1) AS downvotes
                           FROM suggestions WHERE id = ?");
    $query->execute([$id]);
    $row = $query->fetch();

    return $row ? with_dates($row) : null;
}

function fetch_comments(PDO $db, int $suggestionId): array
{
    $query = $db->prepare("SELECT id, name, body, created_at,
                                  EXISTS (SELECT 1 FROM team_comments t
                                          WHERE t.comment_id = comments.id) AS team
                           FROM comments
                           WHERE suggestion_id = ? ORDER BY id");
    $query->execute([$suggestionId]);

    return array_map("with_dates", $query->fetchAll());
}

function handle_view(PDO $db, int $id): void
{
    global $twig;

    $method = $_SERVER["REQUEST_METHOD"];

    if (!in_array($method, ["GET", "HEAD", "POST"], true))
    {
        header("Allow: GET, HEAD, POST");
        show_error(405);
    }

    $suggestion = find_suggestion($db, $id);

    if ($suggestion === null)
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
            header("Location: /suggestions/" . $id, true, 303);
            exit;
        }

        $form = ["name" => post_field("name"), "body" => post_field("body")];

        foreach (["name" => ["name", NAME_MAX], "body" => ["comment", COMMENT_MAX]] as $field => [$label, $max])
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

            if (!$asTeam && is_rate_limited($db, $key, COMMENT_LIMIT))
            {
                $db->exec("ROLLBACK");
                http_response_code(429);
                $errors[] = "You're commenting too quickly. Please try again in a few minutes.";
            }
            else
            {
                $insert = $db->prepare("INSERT INTO comments (suggestion_id, name, body, created_at)
                                        SELECT id, ?, ?, ? FROM suggestions WHERE id = ?");
                $insert->execute([$form["name"], $form["body"], time(), $id]);

                if ($asTeam && $insert->rowCount() === 1)
                {
                    $db->prepare("INSERT INTO team_comments (comment_id) VALUES (?)")
                       ->execute([(int)$db->lastInsertId()]);
                }

                $db->prepare("INSERT INTO throttle (ip_hash, created_at) VALUES (?, ?)")
                   ->execute([$key, time()]);
                $db->exec("COMMIT");

                header("Location: /suggestions/" . $id . "?commented=1", true, 303);
                exit;
            }
        }
    }

    echo $twig->render("suggestions-view.html.twig", [
        "s"         => $suggestion,
        "my_vote"   => my_votes($db)[$id] ?? 0,
        "comments"  => fetch_comments($db, $id),
        "form"      => $form,
        "csrf"      => $isTeam ? $_SESSION["csrf"] : null,
        "asTeam"    => $asTeam,
        "errors"    => $errors,
        "commented" => isset($_GET["commented"]),
        "submitted" => isset($_GET["submitted"]),
        "limits"    => ["name" => NAME_MAX, "body" => COMMENT_MAX],
    ]);
}
