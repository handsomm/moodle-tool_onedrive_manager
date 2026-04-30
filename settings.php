<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Settings for the OneDrive Manager tool.
 *
 * @package    tool_onedrive_manager
 * @copyright  2026 Antigravity
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($hassiteconfig) {
    // Add settings page to the standard "Admin tools" category ('tools').
    $settings = new admin_settingpage('tool_onedrive_manager', get_string('settings', 'tool_onedrive_manager'));

    // Issuer setting.
    $issuers = core\oauth2\api::get_all_issuers();
    $options = [];
    foreach ($issuers as $issuer) {
        $options[$issuer->get('id')] = $issuer->get('name');
    }

    $settings->add(new admin_setting_configselect(
        'tool_onedrive_manager/issuerid',
        get_string('issuerid', 'tool_onedrive_manager'),
        get_string('issuerid_desc', 'tool_onedrive_manager'),
        0,
        $options
    ));

    $settings->add(new admin_setting_configcheckbox(
        'tool_onedrive_manager/teacheraccess',
        get_string('teacheraccess', 'tool_onedrive_manager'),
        get_string('teacheraccess_desc', 'tool_onedrive_manager'),
        1
    ));

    $ADMIN->add('tools', $settings);
}
