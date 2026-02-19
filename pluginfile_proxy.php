<?php
// This file is part of Totara LMS
//
// This program is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with this program.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Stage File Proxy entry point. Receives requests to /pluginfile.php (via server rewrite).
 * Tries local file first via internal request to core_pluginfile.php; on 404 fetches from PROD.
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('NON_RETURNABLE_SCRIPT', true);

$serverroot = dirname(__DIR__, 2);
require_once($serverroot . '/config.php');
require_once($CFG->libdir . '/weblib.php');
require_once(__DIR__ . '/lib.php');

$is_consumer = (local_stagefileproxy_get_role() === 'consumer');

$relativepath = get_file_argument();
if ($relativepath === false || $relativepath === '') {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
}

// Ensure path starts with / for internal call.
$pathwithslash = (strpos($relativepath, '/') === 0) ? $relativepath : '/' . $relativepath;
$relativepath = ltrim($pathwithslash, '/');

local_stagefileproxy_log('request: ' . $relativepath);

$forcedownload = optional_param('forcedownload', 0, PARAM_BOOL);
$preview = optional_param('preview', null, PARAM_ALPHANUMEXT);
$theme = optional_param('theme', null, PARAM_THEME);
$queryparams = [
    'forcedownload' => $forcedownload,
];
if ($preview !== null) {
    $queryparams['preview'] = $preview;
}
if ($theme !== null) {
    $queryparams['theme'] = $theme;
}

// Build internal URL to the real pluginfile logic (same server, localhost).
$parsed = parse_url($CFG->wwwroot);
$path = isset($parsed['path']) ? $parsed['path'] : '';
$port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
$internalbase = 'http://127.0.0.1' . $port . $path;
$internalurl = $internalbase . '/local/stagefileproxy/core_pluginfile.php/' . $relativepath;
if (!empty($queryparams)) {
    $internalurl .= '?' . http_build_query($queryparams);
}

$context = stream_context_create([
    'http' => [
        'method' => 'GET',
        'follow_location' => 0,
        'timeout' => 15,
        'ignore_errors' => true,
    ],
]);

$fp = @fopen($internalurl, 'rb', false, $context);
if ($fp === false) {
    if ($is_consumer && local_stagefileproxy_fetch_and_stream($relativepath, $queryparams)) {
        exit;
    }
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
}

$meta = stream_get_meta_data($fp);
$response_headers = isset($meta['wrapper_data']) ? $meta['wrapper_data'] : [];
$http_code = 0;
foreach ($response_headers as $line) {
    if (preg_match('#^HTTP/\S+\s+(\d+)#i', $line, $m)) {
        $http_code = (int) $m[1];
        break;
    }
}

if ($http_code === 200) {
    local_stagefileproxy_log('from_local: ' . $relativepath);
    $forward_headers = ['content-type', 'content-length', 'content-disposition', 'cache-control', 'expires'];
    foreach ($response_headers as $line) {
        if (preg_match('#^([^:]+):\s*(.+)$#i', trim($line), $m)) {
            $name = strtolower($m[1]);
            if (in_array($name, $forward_headers, true)) {
                header($m[1] . ': ' . $m[2]);
            }
        }
    }
    while (!feof($fp)) {
        echo fread($fp, 8192);
        if (function_exists('flush')) {
            flush();
        }
    }
    fclose($fp);
    exit;
}

fclose($fp);

// Local returned non-200 (404, 400, 5xx etc.); try cache then remote (only when consumer).
local_stagefileproxy_log('local_' . $http_code . '_trying_remote_or_cache: ' . $relativepath);
$try_remote = ($http_code >= 400) && $is_consumer;
if ($try_remote && local_stagefileproxy_fetch_and_stream($relativepath, $queryparams)) {
    exit;
}

http_response_code($http_code >= 400 ? $http_code : 404);
header('Content-Type: text/plain');
exit('File not found');
