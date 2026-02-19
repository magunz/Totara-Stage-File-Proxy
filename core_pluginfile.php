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
 * Internal core bridge: runs the real pluginfile logic (same as root pluginfile.php).
 * Only for use by the proxy via internal request; must be restricted to localhost.
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('NO_DEBUG_DISPLAY', true);
define('NON_RETURNABLE_SCRIPT', true);

$serverroot = dirname(__DIR__, 2);
require_once($serverroot . '/config.php');
require_once($CFG->libdir . '/filelib.php');

$relativepath = get_file_argument();
$forcedownload = optional_param('forcedownload', 0, PARAM_BOOL);
$preview = optional_param('preview', null, PARAM_ALPHANUMEXT);
$theme = optional_param('theme', null, PARAM_THEME);

try {
    file_pluginfile($relativepath, $forcedownload, $preview, $theme);
} catch (Exception $e) {
    // File record exists but content missing on disk (e.g. storedfilecannotread) -> 404 so proxy can fetch from remote.
    $code = method_exists($e, 'get_errorcode') ? $e->get_errorcode() : '';
    if (in_array($code, ['storedfilecannotread', 'storedfilecannotreadfile'], true) || strpos($e->getMessage(), 'Cannot read file') !== false) {
        http_response_code(404);
        header('Content-Type: text/plain');
        exit('File not found');
    }
    throw $e;
}
