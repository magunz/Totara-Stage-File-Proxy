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
 * Source (PROD) fetch endpoint. Serves pluginfile paths when this site is the file source.
 * Validates X-Stage-File-Proxy secret and optional allowed IPs. Only active when role is "source".
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('NON_RETURNABLE_SCRIPT', true);

// Bootstrap Totara (plugin is under server/local/pluginname/, so server config is two levels up).
$serverroot = dirname(__DIR__, 2);
require_once($serverroot . '/config.php');
require_once($CFG->libdir . '/filelib.php');
require_once(__DIR__ . '/lib.php');

$role = local_stagefileproxy_get_role();
$secret = local_stagefileproxy_get_secret();

if ($role !== 'source' || $secret === '') {
    http_response_code(503);
    header('Content-Type: text/plain');
    exit('Stage File Proxy source not enabled.');
}

$proxy_header = isset($_SERVER['HTTP_X_STAGE_FILE_PROXY']) ? $_SERVER['HTTP_X_STAGE_FILE_PROXY'] : '';
if ($proxy_header !== $secret) {
    http_response_code(403);
    header('Content-Type: text/plain');
    exit('Forbidden');
}

$allowed_ips = local_stagefileproxy_get_allowed_ips();
if (!empty($allowed_ips)) {
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '';
    if (!in_array($ip, $allowed_ips, true)) {
        http_response_code(403);
        header('Content-Type: text/plain');
        exit('Forbidden');
    }
}

$path = isset($_SERVER['PATH_INFO']) ? trim($_SERVER['PATH_INFO'], '/') : '';
if ($path === '') {
    http_response_code(404);
    header('Content-Type: text/plain');
    exit('File not found');
}

$args = explode('/', $path);
if (count($args) < 5) {
    send_file_not_found();
}

$contextid = (int) $args[0];
$component = clean_param($args[1], PARAM_COMPONENT);
$filearea = clean_param($args[2], PARAM_AREA);
$itemid = (int) $args[3];
$filename = array_pop($args);
$filepath = count($args) > 4 ? '/' . implode('/', array_slice($args, 4)) . '/' : '/';

if ($contextid <= 0 || $component === '' || $filearea === '') {
    send_file_not_found();
}

$fs = get_file_storage();
$file = $fs->get_file($contextid, $component, $filearea, $itemid, $filepath, $filename);
if (!$file || $file->is_directory()) {
    send_file_not_found();
}

\core\session\manager::write_close();
send_stored_file($file, 60 * 60, 0, false);
