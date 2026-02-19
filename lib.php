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
 * Stage File Proxy - fetch from remote and stream.
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Get the current site role: 'source' (PROD), 'consumer' (UAT), or '' (disabled).
 * Reads from plugin config then $CFG->stagefileproxy_role.
 *
 * @return string 'source'|'consumer'|''
 */
function local_stagefileproxy_get_role() {
    global $CFG;
    $role = get_config('local_stagefileproxy', 'role');
    if ($role === false || $role === '') {
        $role = isset($CFG->stagefileproxy_role) ? $CFG->stagefileproxy_role : '';
    }
    $role = strtolower(trim($role));
    return ($role === 'source' || $role === 'consumer') ? $role : '';
}

/**
 * Get the shared secret (both sites must set the same value).
 *
 * @return string
 */
function local_stagefileproxy_get_secret() {
    global $CFG;
    $secret = get_config('local_stagefileproxy', 'secret');
    if ($secret === false || $secret === '') {
        $secret = isset($CFG->stagefileproxy_secret) ? $CFG->stagefileproxy_secret : '';
    }
    return (string) $secret;
}

/**
 * Get allowed IPs for the source (PROD) endpoint. Only used when role is 'source'.
 *
 * @return array List of IP strings
 */
function local_stagefileproxy_get_allowed_ips() {
    global $CFG;
    $raw = get_config('local_stagefileproxy', 'allowed_ips');
    if ($raw === false || $raw === '') {
        $raw = isset($CFG->stagefileproxy_allowed_ips) && is_array($CFG->stagefileproxy_allowed_ips)
            ? $CFG->stagefileproxy_allowed_ips
            : (isset($CFG->stagefileproxy_allowed_ips) && is_string($CFG->stagefileproxy_allowed_ips)
                ? $CFG->stagefileproxy_allowed_ips
                : [];
    }
    if (is_array($raw)) {
        return array_values(array_filter(array_map('trim', $raw)));
    }
    $list = array_map('trim', preg_split('/[\s,]+/', $raw, -1, PREG_SPLIT_NO_EMPTY));
    return array_values(array_filter($list));
}

/**
 * Append a line to the plugin log file.
 * Path: $CFG->stagefileproxy_log_path if set, else $CFG->dataroot . '/local_stagefileproxy.log'.
 * Logging is skipped if $CFG->stagefileproxy_log_enabled is false.
 *
 * @param string $message One line to log (no newline needed).
 */
function local_stagefileproxy_log($message) {
    global $CFG;
    if (isset($CFG->stagefileproxy_log_enabled) && !$CFG->stagefileproxy_log_enabled) {
        return;
    }
    $logfile = !empty($CFG->stagefileproxy_log_path)
        ? $CFG->stagefileproxy_log_path
        : ($CFG->dataroot . '/local_stagefileproxy.log');
    $line = date('Y-m-d H:i:s') . ' ' . $message . "\n";
    $ok = @file_put_contents($logfile, $line, FILE_APPEND | LOCK_EX);
    if ($ok === false && !empty($CFG->stagefileproxy_log_path)) {
        $ok = @file_put_contents($CFG->dataroot . '/local_stagefileproxy.log', $line, FILE_APPEND | LOCK_EX);
    }
    if ($ok === false) {
        @file_put_contents('/tmp/local_stagefileproxy.log', $line, FILE_APPEND | LOCK_EX);
    }
}

/**
 * Whether disk cache is enabled (config or $CFG).
 *
 * @return bool
 */
function local_stagefileproxy_cache_enabled() {
    global $CFG;
    $cache = get_config('local_stagefileproxy', 'cache');
    if ($cache === false) {
        $cache = isset($CFG->stagefileproxy_cache) ? (bool) $CFG->stagefileproxy_cache : false;
    } else {
        $cache = (bool) $cache;
    }
    return $cache;
}

/**
 * Get the base cache path for a relative path (no .bin / .meta suffix).
 * Uses dataroot/local_stagefileproxy_cache/{first2}/{hash}.
 *
 * @param string $relativepath Path after pluginfile.php/
 * @return string Full path prefix for cache file (caller adds .bin or .meta).
 */
function local_stagefileproxy_get_cache_path($relativepath) {
    global $CFG;
    $hash = md5($relativepath);
    $dir = $CFG->dataroot . '/local_stagefileproxy_cache/' . substr($hash, 0, 2);
    if (!is_dir($dir)) {
        @mkdir($dir, 0777, true);
    }
    return $dir . '/' . $hash;
}

/**
 * If cache is enabled and the file exists in cache, send headers and body and return true.
 *
 * @param string $relativepath Path after pluginfile.php/
 * @return bool True if served from cache (caller should exit).
 */
function local_stagefileproxy_serve_from_cache($relativepath) {
    global $CFG;
    if (!local_stagefileproxy_cache_enabled()) {
        return false;
    }
    $base = local_stagefileproxy_get_cache_path($relativepath);
    $bin = $base . '.bin';
    $meta = $base . '.meta';
    if (!is_readable($bin) || !is_readable($meta)) {
        return false;
    }
    $headers = @json_decode(file_get_contents($meta), true);
    if (!is_array($headers)) {
        return false;
    }
    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
    readfile($bin);
    local_stagefileproxy_log('from_cache: ' . $bin . ' (request: ' . $relativepath . ')');
    return true;
}

/**
 * Get a valid PROD session cookie by logging in with proxy username/password.
 * Caches the cookie in dataroot for 50 minutes to avoid logging in on every request.
 *
 * @param string $origin PROD base URL (no trailing slash)
 * @return string Cookie header value (e.g. "TotaraSession=abc...") or empty on failure
 */
function local_stagefileproxy_get_prod_session_cookie($origin) {
    global $CFG;

    $username = get_config('local_stagefileproxy', 'proxy_username');
    if ($username === false || $username === '') {
        $username = isset($CFG->stagefileproxy_proxy_username) ? $CFG->stagefileproxy_proxy_username : '';
    }
    $password = get_config('local_stagefileproxy', 'proxy_password');
    if ($password === false || $password === '') {
        $password = isset($CFG->stagefileproxy_proxy_password) ? $CFG->stagefileproxy_proxy_password : '';
    }
    if ($username === '' || $password === '') {
        return '';
    }

    $cachefile = $CFG->dataroot . '/local_stagefileproxy_session.txt';
    $cache_ttl = 3000; // 50 minutes
    if (is_readable($cachefile)) {
        $content = @file_get_contents($cachefile);
        if ($content !== false) {
            $lines = explode("\n", trim($content), 2);
            if (count($lines) >= 2 && (int) $lines[0] > time()) {
                return $lines[1];
            }
        }
    }

    $loginurl = $origin . '/login/index.php';
    $cookies = '';

    // Step 1: GET login page to obtain session cookie and logintoken (CSRF).
    $ctx1 = stream_context_create([
        'http' => ['method' => 'GET', 'follow_location' => 0, 'timeout' => 15],
        'ssl' => ['verify_peer' => true],
    ]);
    $body = @file_get_contents($loginurl, false, $ctx1);
    $first_headers = isset($http_response_header) ? $http_response_header : [];
    if ($body === false) {
        local_stagefileproxy_log('fetch_remote_failed: could not get login page');
        return '';
    }
    if (preg_match_all('#Set-Cookie:\s*([^;\r\n]+)#i', implode("\n", $first_headers), $m)) {
        $cookies = implode('; ', array_map('trim', $m[1]));
    }
    $logintoken = '';
    if (preg_match('#name=["\']logintoken["\']\s+value=["\']([^"\']+)["\']#i', $body, $tokenm)) {
        $logintoken = $tokenm[1];
    } elseif (preg_match('#value=["\']([^"\']+)["\']\s+name=["\']logintoken["\']#i', $body, $tokenm)) {
        $logintoken = $tokenm[1];
    }

    // Step 2: POST login with username, password, logintoken.
    $postdata = 'username=' . rawurlencode($username) . '&password=' . rawurlencode($password);
    if ($logintoken !== '') {
        $postdata .= '&logintoken=' . rawurlencode($logintoken);
    }
    $ctx2 = stream_context_create([
        'http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/x-www-form-urlencoded\r\nContent-Length: " . strlen($postdata) . "\r\nCookie: $cookies\r\n",
            'content' => $postdata,
            'follow_location' => 0,
            'timeout' => 15,
        ],
        'ssl' => ['verify_peer' => true],
    ]);
    $body2 = @file_get_contents($loginurl, false, $ctx2);
    $response_headers2 = isset($http_response_header) ? $http_response_header : [];
    $session_cookie = '';
    if (preg_match_all('#Set-Cookie:\s*([^;\r\n]+)#i', implode("\n", $response_headers2), $m2)) {
        $session_cookie = implode('; ', array_map('trim', $m2[1]));
    }
    if ($session_cookie === '') {
        local_stagefileproxy_log('fetch_remote_failed: proxy login failed (no session cookie)');
        return '';
    }

    @file_put_contents($cachefile, (time() + $cache_ttl) . "\n" . $session_cookie, LOCK_EX);
    return $session_cookie;
}

/**
 * Fetch the given pluginfile path from the configured remote (PROD) and stream it to the client.
 * Uses proxy username/password to log in to PROD (no $CFG->forcelogin change on PROD needed).
 * Falls back to X-Stage-File-Proxy header if no credentials set.
 *
 * @param string $relativepath Path part after pluginfile.php/ (e.g. 210982/block_html/content/file.png)
 * @param array  $queryparams  Query params to forward (forcedownload, preview, theme)
 * @return bool True if we streamed the file and the caller should exit; false if proxy disabled or fetch failed
 */
function local_stagefileproxy_fetch_and_stream($relativepath, array $queryparams = []) {
    global $CFG;

    if (local_stagefileproxy_get_role() !== 'consumer') {
        return false;
    }

    local_stagefileproxy_log('fetch_remote: ' . $relativepath);

    if (local_stagefileproxy_serve_from_cache($relativepath)) {
        return true;
    }

    $fetch_url = get_config('local_stagefileproxy', 'fetch_url');
    if ($fetch_url === false || $fetch_url === '') {
        $fetch_url = isset($CFG->stagefileproxy_fetch_url) ? $CFG->stagefileproxy_fetch_url : '';
    }
    if ($fetch_url === '') {
        $origin_default = get_config('local_stagefileproxy', 'origin');
        if ($origin_default === false || $origin_default === '') {
            $origin_default = isset($CFG->stagefileproxy_origin) ? $CFG->stagefileproxy_origin : '';
        }
        if ($origin_default !== '') {
            $fetch_url = rtrim($origin_default, '/') . '/local/stagefileproxy/fetch.php';
        }
    }
    $use_fetch_endpoint = !empty($fetch_url);

    if (!$use_fetch_endpoint) {
        $origin = get_config('local_stagefileproxy', 'origin');
        if (empty($origin)) {
            $origin = isset($CFG->stagefileproxy_origin) ? $CFG->stagefileproxy_origin : '';
        }
        if (empty($origin)) {
            local_stagefileproxy_log('fetch_remote_failed: no origin or fetch_url (request: ' . $relativepath . ')');
            return false;
        }
        $origin = rtrim($origin, '/');
        $url = $origin . '/pluginfile.php/' . $relativepath;
    } else {
        $url = rtrim($fetch_url, '/') . '/' . $relativepath;
    }
    if (!empty($queryparams)) {
        $url .= '?' . http_build_query($queryparams);
    }

    $headers = [];
    if ($use_fetch_endpoint) {
        $secret = local_stagefileproxy_get_secret();
        if ($secret !== '') {
            $headers[] = 'X-Stage-File-Proxy: ' . $secret;
        }
    } else {
        $origin_for_cookie = isset($origin) ? $origin : (get_config('local_stagefileproxy', 'origin') ?: ($CFG->stagefileproxy_origin ?? ''));
        $origin_for_cookie = rtrim($origin_for_cookie, '/');
        $cookie = local_stagefileproxy_get_prod_session_cookie($origin_for_cookie);
        if ($cookie !== '') {
            $headers[] = 'Cookie: ' . $cookie;
        } else {
            $secret = local_stagefileproxy_get_secret();
            if ($secret !== '') {
                $headers[] = 'X-Stage-File-Proxy: ' . $secret;
            }
        }
    }

    $max_redirects = 5;
    $redirects = 0;
    $body = '';
    $headers_to_send = [];
    $forward_headers = ['content-type', 'content-length', 'content-disposition', 'cache-control', 'expires'];

    while ($redirects <= $max_redirects) {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'follow_location' => 0,
                'timeout' => 30,
            ],
            'ssl' => [
                'verify_peer' => true,
            ],
        ]);

        $fp = @fopen($url, 'rb', false, $context);
        if ($fp === false) {
            local_stagefileproxy_log('fetch_remote_failed: fopen failed (request: ' . $relativepath . ')');
            return false;
        }

        $meta = stream_get_meta_data($fp);
        $response_headers = isset($meta['wrapper_data']) ? $meta['wrapper_data'] : [];
        $http_code = 0;
        $location = '';
        foreach ($response_headers as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d+)#i', $line, $m)) {
                $http_code = (int) $m[1];
            }
            if (preg_match('#^Location:\s*(.+)$#i', trim($line), $m)) {
                $location = trim($m[1]);
            }
        }

        $body = '';
        while (!feof($fp)) {
            $body .= fread($fp, 8192);
        }
        fclose($fp);

        if ($http_code >= 301 && $http_code <= 303 && $location !== '') {
            $redirects++;
            if ($redirects > $max_redirects) {
                local_stagefileproxy_log('fetch_remote_failed: too many redirects (request: ' . $relativepath . ')');
                return false;
            }
            $url = $location;
            if (strpos($url, 'http') !== 0) {
                $parsed = parse_url($origin);
                $url = ($parsed['scheme'] ?? 'https') . '://' . ($parsed['host'] ?? '') . (strpos($url, '/') === 0 ? $url : '/' . $url);
            }
            local_stagefileproxy_log('fetch_remote: following redirect ' . $redirects . ' to ' . $url . ' (request: ' . $relativepath . ')');
            continue;
        }

        if ($http_code !== 200) {
            local_stagefileproxy_log('fetch_remote_failed: HTTP ' . $http_code . ' (request: ' . $relativepath . ')');
            return false;
        }

        $headers_to_send = [];
        foreach ($response_headers as $line) {
            if (preg_match('#^([^:]+):\s*(.+)$#i', trim($line), $m)) {
                $name = strtolower(trim($m[1]));
                if (in_array($name, $forward_headers, true)) {
                    $headers_to_send[$m[1]] = trim($m[2]);
                }
            }
        }
        $content_type = isset($headers_to_send['Content-Type']) ? $headers_to_send['Content-Type'] : (isset($headers_to_send['content-type']) ? $headers_to_send['content-type'] : '');
        if (stripos($content_type, 'text/html') !== false) {
            local_stagefileproxy_log('fetch_remote_failed: got HTML instead of file (likely login page) (request: ' . $relativepath . ')');
            return false;
        }
        break;
    }

    if (local_stagefileproxy_cache_enabled()) {
        $base = local_stagefileproxy_get_cache_path($relativepath);
        $bin = $base . '.bin';
        $metafile = $base . '.meta';
        if (@file_put_contents($metafile, json_encode($headers_to_send), LOCK_EX) !== false &&
            @file_put_contents($bin, $body, LOCK_EX) !== false) {
            local_stagefileproxy_log('cached_at: ' . $bin . ' (request: ' . $relativepath . ')');
        }
    }

    foreach ($headers_to_send as $name => $value) {
        header($name . ': ' . $value);
    }
    echo $body;
    return true;
}
