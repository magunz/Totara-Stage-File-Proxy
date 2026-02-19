# Stage File Proxy (Totara / Moodle)

[![License: GPL v3](https://img.shields.io/badge/License-GPLv3-blue.svg)](https://www.gnu.org/licenses/gpl-3.0)
[![Totara](https://img.shields.io/badge/Totara-13%2B-orange)](https://www.totara.com)

**local_stagefileproxy** — Fetch missing `pluginfile.php` content from PROD on demand so UAT/DEV can run without syncing all files. Same plugin on both sites; behaviour is controlled by config (role: source vs consumer). No core changes.

---

## Table of contents

- [Features](#features)
- [How it works](#how-it-works)
- [Request flow (UAT ↔ PROD)](#request-flow-uat--prod)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Web server (UAT only)](#web-server-uat-only)
- [Security](#security)
- [Credits](#credits)
- [License](#license)

---

## Features

- **Single plugin** on PROD and UAT — install once, configure per site with **role** (source / consumer).
- **No core edits** — uses server rewrite and plugin endpoints only.
- **Secret + optional IP restriction** on PROD so only your UAT server can pull files.
- **Optional disk cache** on UAT so repeated misses are served from local cache.
- **Standard pluginfile path** supported on the source endpoint; optional service-account fallback for other paths.

---

## How it works

| Role | Site | What the plugin does |
|------|------|----------------------|
| **Source** | PROD | Exposes `/local/stagefileproxy/fetch.php`. Validates `X-Stage-File-Proxy` secret (and optional allowed IPs), then streams the file from Totara file storage. |
| **Consumer** | UAT | Receives `/pluginfile.php` requests (via rewrite). Tries local file first via internal core pluginfile; on 404, fetches from PROD at `origin/local/stagefileproxy/fetch.php` with the secret header, then streams (and optionally caches) to the user. |
| **Disabled** | Either | Plugin does nothing: no remote fetch on UAT; fetch endpoint returns 503 on PROD. |

The **secret** must be identical on both sites. **Allowed IPs** (optional) are configured only on PROD and limit which IPs can call the fetch endpoint.

---

## Request flow (UAT ↔ PROD)

```mermaid
sequenceDiagram
    autonumber
    participant User
    participant UAT as UAT (Consumer)
    participant Local as Local storage
    participant PROD as PROD (Source)

    User->>UAT: GET /pluginfile.php/context/component/.../file
    UAT->>UAT: Rewrite → pluginfile_proxy.php
    UAT->>Local: Internal: core_pluginfile.php (try local)

    alt File found locally
        Local-->>UAT: 200 + file
        UAT-->>User: 200 + file
    else File not found (404)
        Local-->>UAT: 404
        UAT->>UAT: Optional: check disk cache
        alt Cache hit
            UAT-->>User: 200 + file (from cache)
        else Cache miss
            UAT->>PROD: GET fetch.php/path + X-Stage-File-Proxy header
            PROD->>PROD: role = source? secret OK? IP allowed?
            alt Valid
                PROD->>PROD: get_file_storage() → send_stored_file()
                PROD-->>UAT: 200 + file
                UAT->>UAT: Optional: save to cache
                UAT-->>User: 200 + file
            else Invalid
                PROD-->>UAT: 403 Forbidden
                UAT-->>User: 404
            end
        end
    end
```

**Key points:**

1. **UAT** always tries local (and optional cache) first; PROD is only used on miss.
2. **PROD** fetch endpoint is the same plugin URL: `origin + /local/stagefileproxy/fetch.php` (or custom `fetch_url`).
3. **Secret** is sent in the `X-Stage-File-Proxy` header and must match PROD config.
4. **Allowed IPs** on PROD (optional) restrict which IP can call the fetch endpoint.

---

## Requirements

- Totara 13+ (or Moodle 3.x with compatible file API)
- PHP 7.4+
- On UAT: web server able to rewrite `/pluginfile.php` to the plugin and to restrict `core_pluginfile.php` to localhost

---

## Installation

1. Copy the plugin into `local/stagefileproxy/` in your Totara/Moodle codebase (same path on **both** PROD and UAT).
2. Visit **Site administration → Notifications** and complete the upgrade.
3. Configure each site (see [Configuration](#configuration)).
4. On **UAT only**, configure the web server (see [Web server (UAT only)](#web-server-uat-only)).

---

## Configuration

Set options in **Site administration → Plugins → Local plugins → Stage File Proxy** or in each site’s `config.php` (`$CFG->stagefileproxy_*`).

### PROD (source)

| Setting | Required | Description |
|---------|----------|-------------|
| **role** | Yes | `source` |
| **secret** | Yes | Shared secret (same value as on UAT). |
| **allowed_ips** | No | Comma-separated IPs allowed to call the fetch endpoint (e.g. UAT server outbound IP). Empty = any IP when secret matches. |

Example `config.php`:

```php
$CFG->stagefileproxy_role = 'source';
$CFG->stagefileproxy_secret = 'your-shared-secret';
$CFG->stagefileproxy_allowed_ips = ['1.2.3.4'];  // optional
```

### UAT (consumer)

| Setting | Required | Description |
|---------|----------|-------------|
| **role** | Yes | `consumer` |
| **secret** | Yes | Same value as on PROD. |
| **origin** | Yes | PROD base URL (e.g. `https://prod.example.com`), no trailing slash. |
| **fetch_url** | No | Override fetch endpoint (default: `origin + /local/stagefileproxy/fetch.php`). |
| **cache** | No | Cache fetched files in dataroot. |
| **proxy_username** / **proxy_password** | No | Fallback: log in to PROD and use pluginfile.php for non-standard paths. |
| **log_enabled** / **log_path** | No | Log requests and fetch results. |

Example `config.php`:

```php
$CFG->stagefileproxy_role = 'consumer';
$CFG->stagefileproxy_secret = 'your-shared-secret';
$CFG->stagefileproxy_origin = 'https://prod.example.com';
$CFG->stagefileproxy_fetch_url = '';   // optional
$CFG->stagefileproxy_cache = true;
$CFG->stagefileproxy_log_enabled = true;
$CFG->stagefileproxy_log_path = '/path/to/local_stagefileproxy.log';
```

---

## Web server (UAT only)

- **Rewrite** `/pluginfile.php` to `/local/stagefileproxy/pluginfile_proxy.php`, preserving path and query string.
- **Restrict** `/local/stagefileproxy/core_pluginfile.php` to localhost (`127.0.0.1`, `::1`) so only the proxy can call it.

**Apache example:**

```apache
RewriteEngine On
RewriteRule ^pluginfile\.php(/.*)?$  /local/stagefileproxy/pluginfile_proxy.php$1 [L,QSA]

<Location "/local/stagefileproxy/core_pluginfile.php">
    Require ip 127.0.0.1 ::1
</Location>
```

Adjust paths if your Totara root is in a subdirectory (e.g. `/totara/`).

**Nginx:** Add a `location` for `pluginfile.php` that passes to the proxy script and preserves `PATH_INFO` and query string; add a separate `location` for `core_pluginfile.php` with `allow 127.0.0.1; deny all;`.

---

## Security

- Use a **strong shared secret** and keep it out of public version control.
- On PROD, set **allowed_ips** to your UAT server’s outbound IP(s) when possible.
- Use **HTTPS** for `origin` and all traffic between UAT and PROD.
- **Do not** enable the consumer role on production; use this only for UAT/DEV/staging.

---

## Credits

**Marco Guidetti** (Synapsys NZ)

---

## License

GPL v3. See [LICENSE](https://www.gnu.org/licenses/gpl-3.0) or the plugin’s `COPYING` file.

Copyright © 2025 Synapsys NZ.
