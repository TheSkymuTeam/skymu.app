<?php

const SKYPISH_MIN = [
    "chrome"  => "79",    
    "firefox" => "75",
    "safari"  => "11.1",
    "ios"     => "11.3",  
    "opera"   => "66",
];

const ORIGINAL_MIN = [
    "msie"     => "5.5",
    "edgehtml" => "12",   
    "chrome"   => "1",
    "firefox"  => "1",
    "safari"   => "3",
    "ios"      => "1",
    "opera"    => "7",
    "gecko"    => "1.0",  
];

const STYLE_CHAIN = ["skypish", "original", "basic"];

function browser_info($ua)
{
    $ver = '(\d+(?:\.\d+)*)';

    if ($ua === "") {
        return null;
    }

    if (preg_match('/\b(?:iPhone|iPad|iPod)\b.*?\bOS (\d+)[_.](\d+)/', $ua, $m)) {
        return ["name" => "ios", "version" => $m[1] . "." . $m[2]];
    }
    if (preg_match('/\b(?:iPhone|iPad|iPod)\b/', $ua)) {
        return ["name" => "ios", "version" => "1"];
    }

    if (preg_match('/\bOPR\/' . $ver . '/', $ua, $m)) {
        return ["name" => "opera", "version" => $m[1]];
    }
    if (preg_match('/\bOpera[\/ ]' . $ver . '/', $ua, $m)) {
        $v = $m[1];
        if (preg_match('/\bVersion\/' . $ver . '/', $ua, $mv)) {
            $v = $mv[1]; 
        }
        return ["name" => "opera", "version" => $v];
    }

    if (preg_match('/\bEdge\/' . $ver . '/', $ua, $m)) {
        return ["name" => "edgehtml", "version" => $m[1]];
    }
    if (preg_match('/\bEdg(?:A)?\/' . $ver . '/', $ua, $m)) {
        return ["name" => "edge", "version" => $m[1]];
    }

    if (preg_match('/\bFirefox\/' . $ver . '/', $ua, $m)) {
        return ["name" => "firefox", "version" => $m[1]];
    }

    if (preg_match('/\b(?:Chrome|Chromium)\/' . $ver . '/', $ua, $m)) {
        return ["name" => "chrome", "version" => $m[1]];
    }

    if (preg_match('/\bVersion\/' . $ver . '.*\bSafari\//', $ua, $m)) {
        return ["name" => "safari", "version" => $m[1]];
    }

    if (preg_match('/\bMSIE ' . $ver . '/', $ua, $m)) {
        return ["name" => "msie", "version" => $m[1]];
    }
    if (preg_match('/\bTrident\/.*\brv:' . $ver . '/', $ua, $m)) {
        return ["name" => "msie", "version" => $m[1]]; // IE 11
    }

    if (preg_match('/\brv:' . $ver . '[^)]*\)\s*Gecko\//', $ua, $m)) {
        return ["name" => "gecko", "version" => $m[1]];
    }

    return null;
}

function meets_minimum($browser, array $min)
{
    return $browser !== null
        && isset($min[$browser["name"]])
        && version_compare($browser["version"], $min[$browser["name"]], ">=");
}

function detect_style($ua)
{
    $browser = browser_info($ua);

    if (meets_minimum($browser, SKYPISH_MIN)) {
        return "skypish";
    }
    if (meets_minimum($browser, ORIGINAL_MIN)) {
        return "original";
    }
    return "basic";
}

function choose_style($cssDir)
{
	header("Vary: User-Agent");

    if (isset($_GET["style"]) && is_string($_GET["style"])
        && preg_match('/^[A-Za-z0-9_-]+$/', $_GET["style"])
        && is_file($cssDir . "/" . $_GET["style"] . ".css"))
    {
        return $_GET["style"];
    }
	
	return "skypish"; // omega: this is unreliable, for now let's just return Skypish

    $want = detect_style($_SERVER["HTTP_USER_AGENT"] ?? "");

    foreach (array_slice(STYLE_CHAIN, array_search($want, STYLE_CHAIN, true)) as $name) {
        if ($name === "basic" || is_file($cssDir . "/" . $name . ".css")) {
            return $name;
        }
    }
    return "basic";
}