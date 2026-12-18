<?php

/**
 * Platform detection for the Skymu download button and /download redirect
 */

const NIGHTLY_PREFIX = "/nightly/";
const RELEASE_PREFIX = "/download/";

function client_hint(string $name): string
{
    $key = "HTTP_" . strtoupper(str_replace("-", "_", $name));
    return strtolower(trim($_SERVER[$key] ?? "", "\" "));
}

function send_client_hint_headers(): void
{
    header("Accept-CH: Sec-CH-Prefers-Color-Scheme, Sec-CH-UA-Arch, Sec-CH-UA-Bitness");
    header("Critical-CH: Sec-CH-UA-Arch, Sec-CH-UA-Bitness");
    header("Vary: Sec-CH-Prefers-Color-Scheme, Sec-CH-UA-Arch, Sec-CH-UA-Bitness, Sec-CH-UA-Platform, User-Agent", false);
    header("Cache-Control: no-cache");
}

function build_path(string $os, string $arch): string
{
    return RELEASE_PREFIX . $os . "/" . $arch;
}

function build_label(string $os, string $arch): string
{
    $osNames = [
        "windows" => "Windows",
        "macos"   => "macOS",
        "linux"   => "Linux",
    ];
    $archNames = [
        "x64"     => "x64",
        "x86"     => "x86",
        "ARM64"   => "ARM64",
        "arm64"   => "ARM64",
        "intel"   => "Intel",
        "silicon" => "Apple Silicon",
    ];
    return "Download for " . $osNames[$os] . " (" . ($archNames[$arch] ?? $arch) . ")";
}

/**
 * Returns ["os", "arch", "label", "path"] or null when the visitor is on an
 * unsupported or unknown platform (mobile, ChromeOS, 32-bit ARM/Linux, ...).
 */
function detect_platform(): ?array
{
    // Manual override for testing, e.g. /?platform=windows-arm64
    $overrides = [
        "windows-x64"   => ["windows", "x64"],
        "windows-x86"   => ["windows", "x86"],
        "windows-arm64" => ["windows", "ARM64"],
        "macos-intel"   => ["macos",   "intel"],
        "macos-silicon" => ["macos",   "silicon"],
        "linux-x64"     => ["linux",   "x64"],
        "linux-arm64"   => ["linux",   "arm64"],
    ];
    $forced = strtolower($_GET["platform"] ?? "");
    if ($forced !== "" && isset($overrides[$forced])) {
        [$os, $arch] = $overrides[$forced];
        return [
            "os"    => $os,
            "arch"  => $arch,
            "label" => build_label($os, $arch),
            "path"  => build_path($os, $arch),
        ];
    }

    $ua = $_SERVER["HTTP_USER_AGENT"] ?? "";

    if (client_hint("Sec-CH-UA-Mobile") === "?1"
        || preg_match('/Android|iPhone|iPad|iPod|CrOS/i', $ua)) {
        return null;
    }

    $hintPlatform = client_hint("Sec-CH-UA-Platform");
    $hintArch     = client_hint("Sec-CH-UA-Arch");     // "x86" or "arm"
    $hintBits     = client_hint("Sec-CH-UA-Bitness"); // "64" or "32"

    // --- OS ---
    $os = match (true) {
        $hintPlatform === "windows"                  => "windows",
        $hintPlatform === "macos"                    => "macos",
        $hintPlatform === "linux"                    => "linux",
        stripos($ua, "Windows") !== false            => "windows",
        stripos($ua, "Macintosh") !== false
            || stripos($ua, "Mac OS X") !== false    => "macos",
        stripos($ua, "Linux") !== false
            || stripos($ua, "X11") !== false         => "linux",
        default                                      => null,
    };

    if ($os === null) {
        return null;
    }

    switch ($os) {
        case "windows":
            if ($hintArch === "arm") {
                $arch = "ARM64"; 
            } elseif ($hintArch === "x86") {
                $arch = $hintBits === "32" ? "x86" : "x64";
            } elseif (preg_match('/ARM64|aarch64/i', $ua)) {
                $arch = "ARM64";
            } elseif (preg_match('/Win64|WOW64|x64|amd64/i', $ua)) {
                $arch = "x64";
            } else {
                $arch = "x86";
            }
            break;

        case "macos":
            if ($hintArch === "x86") {
                $arch = "intel";
            } else {
                // Safari/Firefox always claim "Intel", so when we can't tell,
                // assume Apple Silicon (the vast majority of current Macs).
                $arch = "silicon";
            }
            break;

        case "linux":
            if (preg_match('/i[3-6]86|armv[67]/i', $ua) && $hintArch === "") {
                return null; // no 32-bit builds
            }
            if ($hintArch === "arm" || preg_match('/aarch64|arm64|armv8/i', $ua)) {
                $arch = "arm64";
            } else {
                $arch = "x64";
            }
            break;
    }

    return [
        "os"    => $os,
        "arch"  => $arch,
        "label" => build_label($os, $arch),
        "path"  => build_path($os, $arch),
    ];
}

function handle_download(): void
{
    send_client_hint_headers();

    $platform = detect_platform();

    header("Cache-Control: no-store");
    header("Location: " . ($platform["path"] ?? "/downloads"), true, 302);
    exit;
}