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

namespace tool_onedrive_manager\privacy;

/**
 * Privacy Subsystem for OneDrive Manager tool.
 *
 * @package    tool_onedrive_manager
 * @copyright  2026 Antigravity
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
use core_privacy\local\metadata\collection;

/**
 * Privacy Subsystem for OneDrive Manager tool.
 *
 * @package    tool_onedrive_manager
 * @copyright  2026 Antigravity
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\null_provider,
    \core_privacy\local\metadata\provider {

    /**
     * Returns metadata about the data being stored by this plugin.
     *
     * @param collection $collection The collection of metadata.
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_external_location_link(
            'https://www.microsoft.com/en-us/privacystatement/default.aspx',
            ['data' => 'privacy:external:onedrive'],
            'privacy:external:onedrive'
        );

        return $collection;
    }

    /**
     * Get the language string identifier with the component name to explain why this plugin stores no data.
     *
     * @return  string
     */
    public static function get_reason() : string {
        return 'privacy:metadata';
    }
}
