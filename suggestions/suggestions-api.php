<?php

const BATCH_MAX = 100;
const API_BYTES_MAX = 2000000;

function send_json(int $status, array $data): void
{
    http_response_code($status);
    header("Content-Type: application/json; charset=UTF-8");
    header("X-Content-Type-Options: nosniff");
    header("Cache-Control: no-store");
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function require_method(string ...$allowed): void
{
    if (!in_array($_SERVER["REQUEST_METHOD"], $allowed, true))
    {
        header("Allow: " . implode(", ", $allowed));
        send_json(405, ["error" => "Method not allowed."]);
    }
}

function read_json(): array
{
    $type = strtolower(trim(explode(";", $_SERVER["CONTENT_TYPE"] ?? "")[0]));

    if ($type !== "application/json")
    {
        send_json(415, ["error" => "Send the request as Content-Type: application/json."]);
    }

    $raw = file_get_contents("php://input", false, null, 0, API_BYTES_MAX + 1);

    if (strlen($raw) > API_BYTES_MAX)
    {
        send_json(413, ["error" => "Request body is too large."]);
    }

    $data = json_decode($raw, true, 8);

    if (!is_array($data))
    {
        send_json(400, ["error" => "Request body is not a valid JSON object or array."]);
    }

    return $data;
}

function require_admin_login(): void
{
    $username = $_SERVER["HTTP_X_ADMIN_USERNAME"] ?? "";
    $password = $_SERVER["HTTP_X_ADMIN_PASSWORD"] ?? "";

    if ($username === "" || $password === "")
    {
        send_json(401, ["error" => "Send your admin login in the X-Admin-Username and X-Admin-Password headers."]);
    }

    [, $error] = check_login($username, $password);

    if ($error !== null)
    {
        send_json(http_response_code() === 429 ? 429 : 401, ["error" => $error]);
    }
}

function api_list(PDO $db): void
{
    require_method("GET", "HEAD");

    $page = filter_input(INPUT_GET, "p", FILTER_VALIDATE_INT) ?: 1;
    [$sort, $category] = list_options($_GET);
    $result = fetch_page($db, $page, $sort, $category);
    $suggestions = [];

    foreach ($result["suggestions"] as $row)
    {
        $suggestions[] = [
            "id"            => (int)$row["id"],
            "title"         => $row["title"],
            "category"      => $row["category"],
            "body"          => $row["body"],
            "suggestor"     => $row["suggestor"],
            "team"          => (bool)$row["team"],
            "created_at"    => $row["datetime"],
            "added"         => (bool)$row["added"],
            "added_version" => $row["added_version"],
            "assigned_to"   => $row["assigned_to"],
            "priority"      => $row["priority"],
            "comment_count" => (int)$row["comment_count"],
            "upvotes"       => (int)$row["upvotes"],
            "downvotes"     => (int)$row["downvotes"],
        ];
    }

    send_json(200, [
        "page"        => $result["current"],
        "pages"       => $result["pages"],
        "suggestions" => $suggestions,
    ]);
}

function api_submit(PDO $db): void
{
    require_method("POST");

    $data = read_json();
    $team = ($data["team"] ?? false) === true;

    if ($team)
    {
        require_admin_login();
    }

    [$suggestion, $errors] = validate_suggestion($data);

    if ($errors)
    {
        send_json(422, ["errors" => $errors]);
    }

    $ipHash = hash("sha256", $_SERVER["REMOTE_ADDR"] ?? "");

    $db->exec("BEGIN IMMEDIATE");

    if (!$team && is_rate_limited($db, $ipHash, RATE_LIMIT))
    {
        $db->exec("ROLLBACK");
        send_json(429, ["error" => "You're submitting too quickly. Please try again in a few minutes."]);
    }

    $id = insert_suggestion($db, $suggestion, $team);
    $db->prepare("INSERT INTO throttle (ip_hash, created_at) VALUES (?, ?)")
       ->execute([$ipHash, time()]);
    $db->exec("COMMIT");

    send_json(201, ["id" => $id]);
}

function api_batchsubmit(PDO $db): void
{
    require_method("POST");
    require_admin_login();

    $data = read_json();
    $items = $data["suggestions"] ?? null;

    if (!is_array($items) || !$items || array_values($items) !== $items)
    {
        send_json(422, ["error" => "Send a non-empty \"suggestions\" array."]);
    }

    if (count($items) > BATCH_MAX)
    {
        send_json(422, ["error" => "At most " . BATCH_MAX . " suggestions per request."]);
    }

    $clean = [];
    $failed = [];

    foreach ($items as $index => $item)
    {
        [$suggestion, $errors] = validate_suggestion(is_array($item) ? $item : []);
        $clean[] = [$suggestion, ($item["team"] ?? false) === true];

        if ($errors)
        {
            $failed[] = ["index" => $index, "errors" => $errors];
        }
    }

    if ($failed)
    {
        send_json(422, ["error" => "Nothing was saved.", "failed" => $failed]);
    }

    $ids = [];
    $db->beginTransaction();

    foreach ($clean as [$suggestion, $team])
    {
        $ids[] = insert_suggestion($db, $suggestion, $team);
    }

    $db->commit();

    send_json(201, ["ids" => $ids]);
}

function handle_api(PDO $db, string $action): void
{
    ["list" => "api_list", "submit" => "api_submit", "batchsubmit" => "api_batchsubmit"][$action]($db);
}
