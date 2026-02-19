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

$string['pluginname'] = 'Stage File Proxy';
$string['stagefileproxy:manage'] = 'Manage Stage File Proxy settings';

$string['role'] = 'Environment role';
$string['role_desc'] = 'Whether this site is the file source (PROD) or fetches files from the source (UAT). Must be set in config on both sites for the proxy to work.';
$string['role_disabled'] = 'Disabled';
$string['role_source'] = 'Source (PROD) — this site serves files to UAT';
$string['role_consumer'] = 'Consumer (UAT) — this site fetches missing files from PROD';

$string['secret'] = 'Shared secret';
$string['secret_desc'] = 'Must be identical on both PROD and UAT. Used to verify requests. Required when role is source or consumer.';

$string['allowed_ips'] = 'Allowed IPs (source only)';
$string['allowed_ips_desc'] = 'Comma-separated list of IPs allowed to request files from this site (UAT server outbound IPs). Only used when role is Source. Leave empty to allow any IP when the secret is correct.';

$string['origin'] = 'Source (PROD) URL';
$string['origin_desc'] = 'Base URL of the source site (e.g. https://prod.example.com). Used when role is Consumer. No trailing slash. If fetch URL is empty, origin/local/stagefileproxy/fetch.php is used.';

$string['fetch_url'] = 'Source fetch URL';
$string['fetch_url_desc'] = 'Full URL of the source fetch endpoint (e.g. https://prod.example.com/local/stagefileproxy/fetch.php). Used when role is Consumer. Leave empty to use origin + /local/stagefileproxy/fetch.php.';

$string['proxy_username'] = 'PROD proxy username';
$string['proxy_username_desc'] = 'Optional: a PROD user to log in as when fetching files (avoids needing $CFG->forcelogin = false on PROD). Leave empty to use secret header only.';

$string['proxy_password'] = 'PROD proxy password';
$string['proxy_password_desc'] = 'Password for the PROD proxy user. Required if proxy username is set.';

$string['cache'] = 'Cache fetched files';
$string['cache_desc'] = 'If enabled, files fetched from the remote site will be stored in dataroot/local_stagefileproxy_cache/ for future requests.';
