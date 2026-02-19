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
 * Admin settings for Stage File Proxy.
 * Note: Main config is via config.php ($CFG->stagefileproxy_*). These settings allow overriding from the UI if desired.
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    $settings = new admin_settingpage('local_stagefileproxy', get_string('pluginname', 'local_stagefileproxy'));

    $settings->add(new admin_setting_configselect(
        'local_stagefileproxy/role',
        get_string('role', 'local_stagefileproxy'),
        get_string('role_desc', 'local_stagefileproxy'),
        '',
        [
            '' => get_string('role_disabled', 'local_stagefileproxy'),
            'source' => get_string('role_source', 'local_stagefileproxy'),
            'consumer' => get_string('role_consumer', 'local_stagefileproxy'),
        ]
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_stagefileproxy/secret',
        get_string('secret', 'local_stagefileproxy'),
        get_string('secret_desc', 'local_stagefileproxy'),
        ''
    ));

    $settings->add(new admin_setting_configtextarea(
        'local_stagefileproxy/allowed_ips',
        get_string('allowed_ips', 'local_stagefileproxy'),
        get_string('allowed_ips_desc', 'local_stagefileproxy'),
        '',
        PARAM_RAW,
        3,
        60
    ));

    $settings->add(new admin_setting_configtext(
        'local_stagefileproxy/origin',
        get_string('origin', 'local_stagefileproxy'),
        get_string('origin_desc', 'local_stagefileproxy'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configtext(
        'local_stagefileproxy/fetch_url',
        get_string('fetch_url', 'local_stagefileproxy'),
        get_string('fetch_url_desc', 'local_stagefileproxy'),
        '',
        PARAM_URL
    ));

    $settings->add(new admin_setting_configtext(
        'local_stagefileproxy/proxy_username',
        get_string('proxy_username', 'local_stagefileproxy'),
        get_string('proxy_username_desc', 'local_stagefileproxy'),
        '',
        PARAM_USERNAME
    ));

    $settings->add(new admin_setting_configpasswordunmask(
        'local_stagefileproxy/proxy_password',
        get_string('proxy_password', 'local_stagefileproxy'),
        get_string('proxy_password_desc', 'local_stagefileproxy'),
        ''
    ));

    $settings->add(new admin_setting_configcheckbox(
        'local_stagefileproxy/cache',
        get_string('cache', 'local_stagefileproxy'),
        get_string('cache_desc', 'local_stagefileproxy'),
        0
    ));

    $ADMIN->add('localplugins', $settings);
}
