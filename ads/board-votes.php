<?php

function ad_voter_id(PDO $db): string
{
    $db->prepare("INSERT OR IGNORE INTO vote_salt (id, salt) VALUES (1, ?)")
       ->execute([bin2hex(random_bytes(32))]);
    $salt = $db->query("SELECT salt FROM vote_salt WHERE id = 1")->fetchColumn();

    return hash_hmac("sha256", $_SERVER["REMOTE_ADDR"] ?? "", $salt);
}

function my_ad_votes(PDO $db): array
{
    $query = $db->prepare("SELECT ad_id, value FROM votes WHERE voter = ?");
    $query->execute([ad_voter_id($db)]);

    return $query->fetchAll(PDO::FETCH_KEY_PAIR);
}

function handle_ad_vote(PDO $db, int $id): void
{
    if ($_SERVER["REQUEST_METHOD"] !== "POST")
    {
        header("Allow: POST");
        show_error(405);
    }

    if (!is_same_origin())
    {
        show_error(403);
    }

    $value = ["up" => 1, "down" => -1][post_field("vote")] ?? null;

    if ($value === null)
    {
        show_error(400);
    }

    if (find_ad($db, $id) === null)
    {
        show_error(404);
    }

    $voter = ad_voter_id($db);

    $db->exec("BEGIN IMMEDIATE");

    $query = $db->prepare("SELECT value FROM votes WHERE ad_id = ? AND voter = ?");
    $query->execute([$id, $voter]);

    if ((int)$query->fetchColumn() === $value)
    {
        $db->prepare("DELETE FROM votes WHERE ad_id = ? AND voter = ?")->execute([$id, $voter]);
    }
    else
    {
        $db->prepare("INSERT OR REPLACE INTO votes (ad_id, voter, value) VALUES (?, ?, ?)")
           ->execute([$id, $voter, $value]);
    }

    $db->exec("COMMIT");

    if (post_field("from") === "list")
    {
        [$sort, $status] = ad_list_options($_POST);
        $query = http_build_query(array_filter([
            "sort"   => $sort,
            "status" => $status,
            "p"      => max(1, (int)post_field("p")),
        ]));
        header("Location: /ads/?" . $query . "#a" . $id, true, 303);
    }
    else
    {
        header("Location: /ads/" . $id, true, 303);
    }

    exit;
}
