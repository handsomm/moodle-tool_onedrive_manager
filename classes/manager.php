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
 * Global OneDrive Management class for tool_onedrive_manager.
 *
 * @package    tool_onedrive_manager
 * @copyright  2026 Antigravity
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace tool_onedrive_manager;

use core\oauth2\api;
use curl;
use Exception;
use stdClass;

/**
 * Global OneDrive Management class.
 */
class manager {
    /** @var string The root folder name in OneDrive. */
    const ROOT_FOLDER = 'MoodleUploads';

    /**
     * Get the configured OAuth 2.0 issuer ID.
     *
     * @return int
     */
    protected function get_issuer_id() {
        // First try the new centralized setting.
        $issuerid = get_config('tool_onedrive_manager', 'issuerid');
        if (!$issuerid) {
            // Fallback to the old block setting for backward compatibility during migration.
            $issuerid = get_config('block_onedrive_manager', 'issuerid');
        }
        return (int)$issuerid;
    }

    /**
     * Get the OAuth system client.
     *
     * @return \core\oauth2\client|false
     */
    public function get_system_oauth_client() {
        $issuerid = $this->get_issuer_id();
        if (!$issuerid) {
            return false;
        }

        $issuer = api::get_issuer($issuerid);
        if (!$issuer) {
            return false;
        }

        return api::get_system_oauth_client($issuer);
    }

    /**
     * Get the REST service instance.
     *
     * @return \tool_onedrive_manager\rest|false
     */
    public function get_service() {
        $client = $this->get_system_oauth_client();
        if (!$client) {
            return false;
        }

        return new rest($client);
    }

    /**
     * Check if the system is connected to OneDrive.
     *
     * @return bool
     */
    public function is_connected() {
        $client = $this->get_system_oauth_client();
        return $client && $client->is_logged_in();
    }

    /**
     * Get or create the root MoodleUploads folder.
     *
     * @return string|false Folder ID.
     */
    public function get_root_folder_id() {
        $service = $this->get_service();
        if (!$service) {
            return false;
        }

        try {
            $response = $service->call('get_item_by_path', ['fullpath' => urlencode(self::ROOT_FOLDER)]);
            return $response->id;
        } catch (Exception $e) {
            // Folder doesn't exist, create it.
            try {
                $response = $service->call('create_folder', [
                    'parentid' => 'root',
                ], json_encode([
                    'name' => self::ROOT_FOLDER,
                    'folder' => new stdClass(),
                    '@microsoft.graph.conflictBehavior' => 'fail',
                ]));
                return $response->id;
            } catch (Exception $ex) {
                return false;
            }
        }
    }

    /**
     * Get or create the folder for a specific user.
     *
     * @param string|null $username The username, or null for current user.
     * @return string|false Folder ID.
     */
    public function get_user_folder_id($username = null) {
        global $USER;
        $service = $this->get_service();
        if (!$service) {
            return false;
        }

        $rootid = $this->get_root_folder_id();
        if (!$rootid) {
            return false;
        }

        if ($username === null) {
            $username = $USER->username;
        }
        $username = clean_param($username, PARAM_ALPHANUMEXT);
        $fullpath = self::ROOT_FOLDER . '/' . $username;

        try {
            $response = $service->call('get_item_by_path', ['fullpath' => urlencode($fullpath)]);
            return $response->id;
        } catch (Exception $e) {
            try {
                $response = $service->call('create_folder', [
                    'parentid' => $rootid,
                ], json_encode([
                    'name' => $username,
                    'folder' => new stdClass(),
                    '@microsoft.graph.conflictBehavior' => 'fail',
                ]));
                return $response->id;
            } catch (Exception $ex) {
                return false;
            }
        }
    }

    /**
     * List files in a user's folder.
     *
     * @param string|null $username The username, or null for current user.
     * @return array
     */
    public function list_files($username = null) {
        $service = $this->get_service();
        if (!$service) {
            return [];
        }

        $folderid = $this->get_user_folder_id($username);
        if (!$folderid) {
            return [];
        }

        try {
            $response = $service->call('list', [
                'parent' => $folderid,
                '$select' => 'id,name,size,lastModifiedDateTime,webUrl,folder,@microsoft.graph.downloadUrl',
            ]);
        } catch (Exception $e) {
            return [];
        }

        $files = [];
        if (isset($response->value)) {
            foreach ($response->value as $item) {
                if (isset($item->folder)) {
                    continue; // Skip folders.
                }
                $files[] = [
                    'id' => $item->id,
                    'name' => $item->name,
                    'size' => $item->size,
                    'modified' => strtotime($item->lastModifiedDateTime),
                    'url' => $item->webUrl,
                    'downloadurl' => $item->{'@microsoft.graph.downloadUrl'} ?? '',
                ];
            }
        }
        return $files;
    }

    /**
     * Upload a file to OneDrive.
     *
     * @param string $filepath Local path to file.
     * @param string $filename Name to save as in OneDrive.
     * @param string $mimetype Mime type.
     * @return string|false OneDrive Item ID.
     */
    public function upload_file($filepath, $filename, $mimetype) {
        $service = $this->get_service();
        if (!$service) {
            return false;
        }

        $folderid = $this->get_user_folder_id();
        if (!$folderid) {
            return false;
        }

        try {
            // Create upload session.
            $response = $service->call('create_upload', [
                'parentid' => $folderid,
                'filename' => urlencode($filename),
            ], json_encode([
                'item' => [
                    '@microsoft.graph.conflictBehavior' => 'rename',
                ],
            ]));

            if (empty($response->uploadUrl)) {
                return false;
            }

            $uploadurl = $response->uploadUrl;
            $filesize = filesize($filepath);

            // Upload chunks.
            $handle = fopen($filepath, 'rb');
            $chunksize = 3276800; // 3.125 MiB (must be multiple of 320 KiB).

            $c = new curl();
            $curr = 0;
            while (!feof($handle)) {
                $content = fread($handle, $chunksize);
                $end = $curr + strlen($content) - 1;
                $range = "bytes $curr-$end/$filesize";

                $c->setHeader("Content-Range: $range");
                $c->setHeader("Content-Length: " . strlen($content));

                $result = $c->put($uploadurl, $content);
                $curr = $end + 1;

                $resp = json_decode($result);
                if (isset($resp->id)) {
                    fclose($handle);
                    return $resp->id;
                }
            }
            fclose($handle);
            return false;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Download a file from OneDrive.
     *
     * @param string $fileid OneDrive file ID.
     * @param string $destination Local path to save the file.
     * @return bool
     */
    public function download_file($fileid, $destination) {
        $service = $this->get_service();
        if (!$service) {
            return false;
        }

        try {
            $response = $service->call('get', [
                'fileid' => $fileid,
            ]);

            if (empty($response->{'@microsoft.graph.downloadUrl'})) {
                return false;
            }

            $downloadurl = $response->{'@microsoft.graph.downloadUrl'};
            $c = new curl();
            $options = [
                'filepath' => $destination,
                'timeout' => 30,
                'followlocation' => true,
                'maxredirs' => 10,
            ];
            $result = $c->download_one($downloadurl, null, $options);

            return (bool)$result;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Search for files in the user's OneDrive folder.
     *
     * @param string $searchtext
     * @return array
     */
    public function search_files($searchtext) {
        $files = $this->list_files();
        $filtered = [];
        $searchtext = strtolower($searchtext);
        foreach ($files as $file) {
            if (strpos(strtolower($file['name']), $searchtext) !== false) {
                $filtered[] = $file;
            }
        }
        return $filtered;
    }

    /**
     * Delete a file from OneDrive.
     *
     * @param string $fileid OneDrive file ID.
     * @return bool
     */
    public function delete_file($fileid) {
        $service = $this->get_service();
        if (!$service) {
            return false;
        }

        try {
            $service->call('delete', [
                'fileid' => $fileid,
            ]);
            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Get a list of users the current user can manage files for.
     *
     * @return array Array of user objects (id, username, fullname).
     */
    public function get_accessible_users() {
        global $USER, $DB;

        $users = [];

        // Always include self.
        $users[] = (object)[
            'id' => $USER->id,
            'username' => $USER->username,
            'fullname' => fullname($USER),
        ];

        $syscontext = \context_system::instance();
        $accessibleusers = [];

        if (has_capability('block/onedrive_manager:viewallfiles', $syscontext)) {
            // Admin can see everyone.
            $allusers = $DB->get_records(
                'user',
                ['deleted' => 0, 'suspended' => 0],
                'lastname, firstname',
                'id, username, firstname, lastname'
            );
            foreach ($allusers as $u) {
                if ((int)$u->id === (int)$USER->id) {
                    continue;
                }
                $accessibleusers[$u->id] = (object)[
                    'id' => $u->id,
                    'username' => $u->username,
                    'fullname' => fullname($u),
                ];
            }
        } else {
            // Check per course for teacher capability.
            $mycourses = enrol_get_my_courses();
            $teachercourseids = [];

            foreach ($mycourses as $course) {
                if (has_capability('block/onedrive_manager:viewstudentfiles', \context_course::instance($course->id))) {
                    $teachercourseids[] = $course->id;
                }
            }

            if (!empty($teachercourseids)) {
                $studentroleids = array_keys(get_archetype_roles('student'));
                if (empty($studentroleids)) {
                    return $users; // No student roles defined on site.
                }

                [$insql, $params] = $DB->get_in_or_equal($teachercourseids, SQL_PARAMS_NAMED, 'cid');
                [$roleinsql, $roleparams] = $DB->get_in_or_equal($studentroleids, SQL_PARAMS_NAMED, 'rid');
                $params = array_merge($params, $roleparams);

                // Get only users with Student roles in these courses.
                $sql = "SELECT DISTINCT u.id, u.username, u.firstname, u.lastname
                        FROM {user} u
                        JOIN {role_assignments} ra ON ra.userid = u.id
                        JOIN {context} c ON c.id = ra.contextid
                        WHERE c.contextlevel = " . CONTEXT_COURSE . "
                        AND c.instanceid $insql
                        AND ra.roleid $roleinsql
                        AND u.deleted = 0
                        AND u.suspended = 0";

                $students = $DB->get_records_sql($sql, $params);
                foreach ($students as $s) {
                    if ((int)$s->id === (int)$USER->id) {
                        continue;
                    }
                    $accessibleusers[$s->id] = (object)[
                        'id' => $s->id,
                        'username' => $s->username,
                        'fullname' => fullname($s),
                    ];
                }
            }
        }

        // Convert keyed array to indexed array.
        $users = array_values($accessibleusers);

        // Always include the current user at the top.
        array_unshift($users, (object)[
            'id' => $USER->id,
            'username' => $USER->username,
            'fullname' => fullname($USER) . ' (Me)',
        ]);

        return $users;
    }
}
