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
 * Stage File Proxy - fetch missing pluginfile from PROD on demand (no core hacks).
 *
 * @package    local_stagefileproxy
 * @copyright  2025 Synapsys NZ
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_stagefileproxy';
$plugin->version   = 2025021800;
$plugin->requires  = 2017050500;
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '1.0.0';
