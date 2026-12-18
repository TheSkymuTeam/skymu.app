<?php

require_once __DIR__ . "/board-comments.php";

const AD_NAME_MAX = 40;
const AD_LINK_MAX = 300;
const AD_NOTES_MAX = 1000;
const AD_RATE_LIMIT = 5;
const AD_PER_PAGE = 25;
const AD_MAX_BYTES = 1048576;

const AD_SIZES = ["300x250", "640x420", "650x90"];

const AD_FORMATS = [
    IMAGETYPE_PNG => "png",
    IMAGETYPE_GIF => "gif",
];

const AD_STATUSES = [
    "unreviewed" => "Unreviewed",
    "approved"   => "Approved",
    "denied"     => "Denied",
];

const AD_SORTS = [
    "top" => "Most upvoted",
    "new" => "Newest",
];

function ad_root(): string
{
    return SITE_ROOT . "/ads";
}

function ad_list_path(): string
{
    return ad_root() . "/list.json";
}

function ad_file_name(string $name, string $format): string
{
    return ad_slug($name) . "." . $format;
}

function ad_public_path(string $size, string $name, string $format): string
{
    return "/ads/" . $size . "/" . ad_file_name($name, $format);
}

function ad_slug(string $name): string
{
    return str_replace(" ", "-", strtolower($name));
}

function ad_upload_dir(): string
{
    return __DIR__ . "/uploads";
}

function ad_upload_path(int $id, string $size, string $format): string
{
    return ad_upload_dir() . "/" . $id . "-" . $size . "." . $format;
}

function open_ad_database(): PDO
{
    $db = open_sqlite(__DIR__ . "/submissions.sqlite");

    $db->exec("CREATE TABLE IF NOT EXISTS ads (
        id          INTEGER PRIMARY KEY AUTOINCREMENT,
        name        TEXT    NOT NULL,
        slug        TEXT    NOT NULL,
        creator     TEXT    NOT NULL,
        link        TEXT    NOT NULL,
        format      TEXT    NOT NULL CHECK (format IN ('png', 'gif')),
        notes       TEXT    NOT NULL DEFAULT '',
        status      TEXT    NOT NULL DEFAULT 'unreviewed'
                            CHECK (status IN ('unreviewed', 'approved', 'denied')),
        created_at  INTEGER NOT NULL
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS ad_images (
        ad_id INTEGER NOT NULL,
        size  TEXT    NOT NULL,
        bytes INTEGER NOT NULL,
        PRIMARY KEY (ad_id, size)
    )");

    $db->exec("CREATE TABLE IF NOT EXISTS comments (
        id         INTEGER PRIMARY KEY AUTOINCREMENT,
        ad_id      INTEGER NOT NULL,
        name       TEXT    NOT NULL,
        body       TEXT    NOT NULL,
        created_at INTEGER NOT NULL
    )");
    $db->exec("CREATE INDEX IF NOT EXISTS comments_ad ON comments (ad_id)");

    $db->exec("CREATE TABLE IF NOT EXISTS team_ads (ad_id INTEGER PRIMARY KEY)");
    $db->exec("CREATE TABLE IF NOT EXISTS team_comments (comment_id INTEGER PRIMARY KEY)");

    $db->exec("CREATE TABLE IF NOT EXISTS votes (
        ad_id INTEGER NOT NULL,
        voter TEXT    NOT NULL,
        value INTEGER NOT NULL CHECK (value IN (-1, 1)),
        PRIMARY KEY (ad_id, voter)
    )");
    $db->exec("CREATE TABLE IF NOT EXISTS vote_salt (id INTEGER PRIMARY KEY, salt TEXT NOT NULL)");

    $db->exec("CREATE TABLE IF NOT EXISTS throttle (
        ip_hash    TEXT    NOT NULL,
        created_at INTEGER NOT NULL
    )");

    return $db;
}

function ad_with_dates(array $row): array
{
    $row["date"] = gmdate("j F Y", (int)$row["created_at"]);
    $row["datetime"] = gmdate("c", (int)$row["created_at"]);

    return $row;
}

function read_ads_list(): array
{
    $path = ad_list_path();

    if (!is_file($path))
    {
        return [];
    }

    $list = json_decode((string)file_get_contents($path), true);

    return is_array($list) ? array_values(array_filter($list, "is_array")) : [];
}

function ads_list_has_name(string $name): bool
{
    foreach (read_ads_list() as $entry)
    {
        if (is_string($entry["Name"] ?? null) && ad_slug($entry["Name"]) === ad_slug($name))
        {
            return true;
        }
    }

    return false;
}

function validate_ad(PDO $db, array $input, array $files): array
{
    $clean = [];
    $errors = [];

    $clean["name"] = preg_replace('/ {2,}/', " ", clean_text($input["name"] ?? ""));
    $clean["creator"] = clean_text($input["creator"] ?? "");
    $clean["link"] = clean_text($input["link"] ?? "");
    $clean["notes"] = clean_text($input["notes"] ?? "");

    if ($clean["name"] === "")
    {
        $errors[] = "Please enter a name for the ad.";
    }
    else if (mb_strlen($clean["name"], "UTF-8") > AD_NAME_MAX)
    {
        $errors[] = "The ad name must be " . AD_NAME_MAX . " characters or fewer.";
    }
    else if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9 ._-]*$/', $clean["name"]))
    {
        $errors[] = "The ad name can only use letters, numbers, spaces, dots, dashes and underscores.";
    }
    else
    {
        $slug = ad_slug($clean["name"]);
        $taken = $db->prepare("SELECT COUNT(*) FROM ads WHERE slug = ? AND status != 'denied'");
        $taken->execute([$slug]);

        if ((int)$taken->fetchColumn() > 0 || ads_list_has_name($clean["name"]))
        {
            $errors[] = "An ad with that name already exists. Please choose a different name.";
        }
    }

    if ($clean["creator"] === "")
    {
        $errors[] = "Please enter the name to credit the ad to.";
    }
    else if (mb_strlen($clean["creator"], "UTF-8") > NAME_MAX)
    {
        $errors[] = "The credit name must be " . NAME_MAX . " characters or fewer.";
    }

    $scheme = strtolower((string)parse_url($clean["link"], PHP_URL_SCHEME));

    if ($clean["link"] === "")
    {
        $errors[] = "Please enter the link the ad should point to.";
    }
    else if (mb_strlen($clean["link"], "UTF-8") > AD_LINK_MAX
          || !in_array($scheme, ["http", "https"], true)
          || !filter_var($clean["link"], FILTER_VALIDATE_URL))
    {
        $errors[] = "The link must be a full web address starting with http:// or https://.";
    }

    if (mb_strlen($clean["notes"], "UTF-8") > AD_NOTES_MAX)
    {
        $errors[] = "Your notes must be " . AD_NOTES_MAX . " characters or fewer.";
    }

    [$images, $format, $imageErrors] = validate_ad_images($files);

    $clean["format"] = $format;

    return [$clean, $images, array_merge($errors, $imageErrors)];
}

function validate_ad_images(array $files): array
{
    $images = [];
    $formats = [];
    $errors = [];

    foreach (AD_SIZES as $size)
    {
        $file = $files["image_" . $size] ?? null;

        if (!is_array($file) || !isset($file["error"]) || is_array($file["error"])
            || $file["error"] === UPLOAD_ERR_NO_FILE)
        {
            continue;
        }

        $label = "The $size image";

        if ($file["error"] === UPLOAD_ERR_INI_SIZE || $file["error"] === UPLOAD_ERR_FORM_SIZE)
        {
            $errors[] = "$label is too large. The limit is 1 MB per file.";
            continue;
        }

        if ($file["error"] !== UPLOAD_ERR_OK || !is_uploaded_file($file["tmp_name"]))
        {
            $errors[] = "$label could not be uploaded. Please try again.";
            continue;
        }

        if ($file["size"] > AD_MAX_BYTES || filesize($file["tmp_name"]) > AD_MAX_BYTES)
        {
            $errors[] = "$label is too large. The limit is 1 MB per file.";
            continue;
        }

        $info = @getimagesize($file["tmp_name"]);

        if ($info === false || !isset(AD_FORMATS[$info[2]]))
        {
            $errors[] = "$label must be a PNG or GIF file.";
            continue;
        }

        if ($info[0] . "x" . $info[1] !== $size)
        {
            $errors[] = "$label must be exactly $size pixels, but it is " . $info[0] . "x" . $info[1] . ".";
            continue;
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file["tmp_name"]);

        if (!in_array($mime, ["image/png", "image/gif"], true))
        {
            $errors[] = "$label must be a PNG or GIF file.";
            continue;
        }

        $formats[AD_FORMATS[$info[2]]] = true;
        $images[$size] = ["tmp" => $file["tmp_name"], "bytes" => (int)filesize($file["tmp_name"]),
                          "format" => AD_FORMATS[$info[2]]];
    }

    if (!$images && !$errors)
    {
        $errors[] = "Please upload at least one image: 650x90, 640x420 or 300x250.";
    }

    if (count($formats) > 1)
    {
        $errors[] = "All of an ad's images must use the same format. Use only PNG or only GIF.";
    }

    return [$images, (string)(array_key_first($formats) ?? ""), $errors];
}

function insert_ad(PDO $db, array $ad, array $images, bool $team = false): ?int
{
    $db->prepare("INSERT INTO ads (name, slug, creator, link, format, notes, created_at)
                  VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$ad["name"], ad_slug($ad["name"]), $ad["creator"], $ad["link"],
                  $ad["format"], $ad["notes"], time()]);

    $id = (int)$db->lastInsertId();

    if (!is_dir(ad_upload_dir()) && !mkdir(ad_upload_dir(), 0755, true) && !is_dir(ad_upload_dir()))
    {
        return null;
    }

    $stored = [];

    foreach ($images as $size => $image)
    {
        $target = ad_upload_path($id, $size, $ad["format"]);

        if (!move_uploaded_file($image["tmp"], $target))
        {
            foreach ($stored as $file)
            {
                @unlink($file);
            }

            return null;
        }

        @chmod($target, 0644);
        $stored[] = $target;

        $db->prepare("INSERT INTO ad_images (ad_id, size, bytes) VALUES (?, ?, ?)")
           ->execute([$id, $size, $image["bytes"]]);
    }

    if ($team)
    {
        $db->prepare("INSERT INTO team_ads (ad_id) VALUES (?)")->execute([$id]);
    }

    return $id;
}

function ad_select(): string
{
    return "SELECT id, name, slug, creator, link, format, notes, status, created_at,
                   EXISTS (SELECT 1 FROM team_ads t WHERE t.ad_id = ads.id) AS team,
                   (SELECT COUNT(*) FROM comments c WHERE c.ad_id = ads.id) AS comment_count,
                   (SELECT COUNT(*) FROM votes v WHERE v.ad_id = ads.id AND v.value = 1) AS upvotes,
                   (SELECT COUNT(*) FROM votes v WHERE v.ad_id = ads.id AND v.value = -1) AS downvotes
            FROM ads";
}

function attach_ad_sizes(PDO $db, array $ads): array
{
    foreach ($ads as &$ad)
    {
        $query = $db->prepare("SELECT size FROM ad_images WHERE ad_id = ?");
        $query->execute([$ad["id"]]);
        $have = $query->fetchAll(PDO::FETCH_COLUMN);
        $ad["sizes"] = array_values(array_filter(AD_SIZES, fn($size) => in_array($size, $have, true)));
        $ad["format_label"] = strtoupper($ad["format"]);
        $ad = ad_with_dates($ad);
    }

    return $ads;
}

function find_ad(PDO $db, int $id): ?array
{
    $query = $db->prepare(ad_select() . " WHERE id = ?");
    $query->execute([$id]);
    $row = $query->fetch();

    return $row ? attach_ad_sizes($db, [$row])[0] : null;
}

function ad_list_options(array $input): array
{
    $sort = clean_text($input["sort"] ?? "");
    $status = clean_text($input["status"] ?? "");

    return [
        isset(AD_SORTS[$sort]) ? $sort : "top",
        isset(AD_STATUSES[$status]) ? $status : null,
    ];
}

function fetch_ads_page(PDO $db, int $current, string $sort = "new", ?string $status = null,
                        int $perPage = AD_PER_PAGE): array
{
    $where = $status !== null ? "WHERE status = ?" : "";
    $params = $status !== null ? [$status] : [];

    $order = $sort === "top" ? "upvotes DESC, downvotes ASC, id DESC" : "id DESC";

    $count = $db->prepare("SELECT COUNT(*) FROM ads $where");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $pages = max(1, (int)ceil($total / $perPage));
    $current = max(1, min($current, $pages));

    $query = $db->prepare(ad_select() . " $where ORDER BY $order LIMIT ? OFFSET ?");

    foreach (array_merge($params, [$perPage, ($current - 1) * $perPage]) as $i => $value)
    {
        $query->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }

    $query->execute();

    return ["ads" => attach_ad_sizes($db, $query->fetchAll()), "current" => $current,
            "pages" => $pages, "total" => $total];
}

function delete_ad_submission(PDO $db, int $id): void
{
    $query = $db->prepare("SELECT size FROM ad_images WHERE ad_id = ?");
    $query->execute([$id]);
    $sizes = $query->fetchAll(PDO::FETCH_COLUMN);

    $format = $db->prepare("SELECT format FROM ads WHERE id = ?");
    $format->execute([$id]);
    $format = $format->fetchColumn();

    if ($format !== false)
    {
        foreach ($sizes as $size)
        {
            if (in_array($size, AD_SIZES, true))
            {
                @unlink(ad_upload_path($id, $size, $format));
            }
        }
    }

    $db->prepare("DELETE FROM team_comments WHERE comment_id IN
                  (SELECT id FROM comments WHERE ad_id = ?)")->execute([$id]);
    $db->prepare("DELETE FROM comments WHERE ad_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM votes WHERE ad_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM team_ads WHERE ad_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM ad_images WHERE ad_id = ?")->execute([$id]);
    $db->prepare("DELETE FROM ads WHERE id = ?")->execute([$id]);
}
