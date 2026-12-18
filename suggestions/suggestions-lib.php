<?php

require_once __DIR__ . "/suggestions-comments.php";

const TITLE_MAX = 100;
const BODY_MAX = 4000;
const PER_PAGE = 25;
const RATE_LIMIT = 10;
const PER_CATEGORY = 5;

const CATEGORIES = [
    "general" => "Skymu program in general",
    "skype4"  => "Skype 4 theme",
    "skype5"  => "Skype 5 theme",
    "skype6"  => "Skype 6 theme",
    "skype7"  => "Skype 7 theme",
    "website" => "Skymu website",
    "plugins" => "Plugins (Discord, Matrix, Tox etc.)",
    "discord" => "Skymu Discord server",
];

const SORTS = [
    "top" => "Most upvoted",
    "new" => "Newest",
];

$twig->addGlobal("categories", CATEGORIES);

function open_database(): PDO
{
    $db = open_sqlite(__DIR__ . "/suggestions.sqlite");

    $db->exec("CREATE TABLE IF NOT EXISTS suggestions (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        title      TEXT    NOT NULL,
        body       TEXT    NOT NULL,
        suggestor  TEXT    NOT NULL,
        created_at INTEGER NOT NULL,

        added         INTEGER NOT NULL DEFAULT 0 CHECK (added IN (0, 1)),
        added_version TEXT,
        assigned_to   TEXT,
        priority      TEXT CHECK (priority IN ('urgent', 'todo', 'backlog', 'not planned'))
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS comments (
        id            INTEGER PRIMARY KEY AUTOINCREMENT,
        suggestion_id INTEGER NOT NULL,
        name          TEXT    NOT NULL,
        body          TEXT    NOT NULL,
        created_at    INTEGER NOT NULL
    )");
    $db->exec("CREATE INDEX IF NOT EXISTS comments_suggestion ON comments (suggestion_id)");

    $db->exec("CREATE TABLE IF NOT EXISTS team_suggestions (suggestion_id INTEGER PRIMARY KEY)");
    $db->exec("CREATE TABLE IF NOT EXISTS team_comments (comment_id INTEGER PRIMARY KEY)");

    $db->exec("CREATE TABLE IF NOT EXISTS votes (
        suggestion_id INTEGER NOT NULL,
        voter         TEXT    NOT NULL,
        value         INTEGER NOT NULL CHECK (value IN (-1, 1)),
        PRIMARY KEY (suggestion_id, voter)
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS vote_salt (id INTEGER PRIMARY KEY, salt TEXT NOT NULL)");

    $db->exec("CREATE TABLE IF NOT EXISTS suggestion_categories (
        suggestion_id INTEGER PRIMARY KEY,
        category      TEXT    NOT NULL
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS throttle (
        ip_hash    TEXT    NOT NULL,
        created_at INTEGER NOT NULL
    )");

    return $db;
}

function validate_suggestion(array $input): array
{
    $limits = ["title" => TITLE_MAX, "suggestor" => NAME_MAX, "body" => BODY_MAX];
    $labels = ["title" => "title", "suggestor" => "name", "body" => "suggestion"];
    $clean = [];
    $errors = [];

    foreach ($limits as $field => $max)
    {
        $clean[$field] = clean_text($input[$field] ?? "");

        if ($clean[$field] === "")
        {
            $errors[] = "Please enter a " . $labels[$field] . ".";
        }
        else if (mb_strlen($clean[$field], "UTF-8") > $max)
        {
            $errors[] = "Your " . $labels[$field] . " must be $max characters or fewer.";
        }
    }

    $clean["category"] = clean_text($input["category"] ?? "");

    if (!isset(CATEGORIES[$clean["category"]]))
    {
        $errors[] = "Please choose a category.";
    }

    return [$clean, $errors];
}

function insert_suggestion(PDO $db, array $suggestion, bool $team = false): int
{
    $db->prepare("INSERT INTO suggestions (title, body, suggestor, created_at) VALUES (?, ?, ?, ?)")
       ->execute([$suggestion["title"], $suggestion["body"], $suggestion["suggestor"], time()]);

    $id = (int)$db->lastInsertId();

    $db->prepare("INSERT INTO suggestion_categories (suggestion_id, category) VALUES (?, ?)")
       ->execute([$id, $suggestion["category"]]);

    if ($team)
    {
        $db->prepare("INSERT INTO team_suggestions (suggestion_id) VALUES (?)")->execute([$id]);
    }

    return $id;
}

function with_dates(array $row): array
{
    $row["date"] = gmdate("j F Y", (int)$row["created_at"]);
    $row["datetime"] = gmdate("c", (int)$row["created_at"]);

    return $row;
}

function fetch_page(PDO $db, int $current, string $sort = "new", ?string $category = null,
                    int $perPage = PER_PAGE): array
{
    $where = "";
    $params = [];

    if ($category === "none")
    {
        $where = "WHERE id NOT IN (SELECT suggestion_id FROM suggestion_categories)";
    }
    else if ($category !== null)
    {
        $where = "WHERE id IN (SELECT suggestion_id FROM suggestion_categories WHERE category = ?)";
        $params = [$category];
    }

    $order = $sort === "top" ? "upvotes DESC, downvotes ASC, id DESC" : "id DESC";

    $count = $db->prepare("SELECT COUNT(*) FROM suggestions $where");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $pages = max(1, (int)ceil($total / $perPage));
    $current = max(1, min($current, $pages));

    $query = $db->prepare("SELECT id, title, body, suggestor, created_at,
                                  added, added_version, assigned_to, priority,
                                  (SELECT category FROM suggestion_categories sc
                                   WHERE sc.suggestion_id = suggestions.id) AS category,
                                  (SELECT COUNT(*) FROM comments c
                                   WHERE c.suggestion_id = suggestions.id) AS comment_count,
                                  EXISTS (SELECT 1 FROM team_suggestions t
                                          WHERE t.suggestion_id = suggestions.id) AS team,
                                  (SELECT COUNT(*) FROM votes v
                                   WHERE v.suggestion_id = suggestions.id AND v.value = 1) AS upvotes,
                                  (SELECT COUNT(*) FROM votes v
                                   WHERE v.suggestion_id = suggestions.id AND v.value = -1) AS downvotes
                           FROM suggestions
                           $where
                           ORDER BY $order LIMIT ? OFFSET ?");

    foreach (array_merge($params, [$perPage, ($current - 1) * $perPage]) as $i => $value)
    {
        $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $query->execute();

    $suggestions = array_map("with_dates", $query->fetchAll());

    return ["suggestions" => $suggestions, "current" => $current, "pages" => $pages, "total" => $total];
}

function list_options(array $input): array
{
    $sort = clean_text($input["sort"] ?? "");
    $category = clean_text($input["category"] ?? "");

    return [
        isset(SORTS[$sort]) ? $sort : "top",
        isset(CATEGORIES[$category]) || $category === "none" ? $category : null,
    ];
}
