<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// Abusive PSR12 rule : adds useless spaces in string concatenation.
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceBefore
// phpcs:disable PSR12.Operators.OperatorSpacing.NoSpaceAfter

namespace tool_moodleload\external;

use external_api;
use external_function_parameters;
use external_multiple_structure;
use external_single_structure;
use external_value;

/**
 * Web service functions preparing the load test material : course backups and users.
 *
 * The material is uploaded through webservice/upload.php into a draft area, committed here into a file area of
 * the system context, then used by the two other functions. Only one file is kept per purpose.
 *
 * @package    tool_moodleload
 * @copyright  2026 Valery Fremaux <valery.fremaux@gmail.com>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class setup_api extends external_api {
    /** @var string[] Purposes a committed file can have. */
    const PURPOSES = ['testcourse', 'testusers'];

    /** @var string Component of the file areas holding the committed files. */
    const FILECOMPONENT = 'app_moodleload';

    /** @var string Capability required to call the functions. */
    const CAPABILITY = 'tool/moodleload:setuptests';

    /** @var string[] Columns the users CSV file must contain. */
    const REQUIRED_COLUMNS = ['username', 'firstname', 'lastname', 'email'];

    /** @var int Number of enrolment slots (enrol1..enrol4) of the users CSV file. */
    const ENROL_SLOTS = 4;

    // Commit.
    /**
     * Describes the parameters of commit().
     * @return external_function_parameters
     */
    public static function commit_parameters(): external_function_parameters {
        return new external_function_parameters([
            'draftitemid' => new external_value(PARAM_INT, 'Draft item id of the uploaded file.'),
            'purpose' => new external_value(PARAM_ALPHA, 'Purpose of the file : testcourse or testusers.'),
        ]);
    }

    /**
     * Commits the single file of a draft area as the load test material of a purpose.
     * The file replaces the previous one of the same purpose.
     *
     * @param int $draftitemid draft item id of the upload.
     * @param string $purpose testcourse or testusers.
     * @return array the committed file.
     */
    public static function commit(int $draftitemid, string $purpose): array {
        global $USER;

        $params = self::validate_parameters(self::commit_parameters(), [
            'draftitemid' => $draftitemid,
            'purpose' => $purpose,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability(self::CAPABILITY, $context);

        if (!in_array($params['purpose'], self::PURPOSES, true)) {
            throw new \moodle_exception('setupbadpurpose', 'tool_moodleload');
        }

        $fs = get_file_storage();
        $usercontext = \context_user::instance($USER->id);
        $draftfiles = $fs->get_area_files($usercontext->id, 'user', 'draft', $params['draftitemid'], 'id', false);
        if (count($draftfiles) !== 1) {
            throw new \moodle_exception('setupsinglefile', 'tool_moodleload');
        }
        $draft = reset($draftfiles);

        // Only one file per purpose at a time : the previous one is replaced.
        $fs->delete_area_files($context->id, self::FILECOMPONENT, $params['purpose'], 0);
        $stored = $fs->create_file_from_storedfile([
            'contextid' => $context->id,
            'component' => self::FILECOMPONENT,
            'filearea' => $params['purpose'],
            'itemid' => 0,
            'filepath' => '/',
            'filename' => $draft->get_filename(),
        ], $draft);
        $fs->delete_area_files($usercontext->id, 'user', 'draft', $params['draftitemid']);

        return [
            'storedfileid' => (int)$stored->get_id(),
            'purpose' => $params['purpose'],
            'filename' => $stored->get_filename(),
            'filesize' => (int)$stored->get_filesize(),
        ];
    }

    /**
     * Describes the return value of commit().
     * @return external_single_structure
     */
    public static function commit_returns(): external_single_structure {
        return new external_single_structure([
            'storedfileid' => new external_value(PARAM_INT, 'Id of the committed file.'),
            'purpose' => new external_value(PARAM_ALPHA, 'Purpose of the file.'),
            'filename' => new external_value(PARAM_TEXT, 'Name of the file.'),
            'filesize' => new external_value(PARAM_INT, 'Size of the file in bytes.'),
        ]);
    }

    // Restore_course.
    /**
     * Describes the parameters of restore_course().
     * @return external_function_parameters
     */
    public static function restore_course_parameters(): external_function_parameters {
        return new external_function_parameters([
            'storedfileid' => new external_value(PARAM_INT, 'Id of the committed course backup (purpose testcourse).'),
            'categoryid' => new external_value(
                PARAM_INT,
                'Id of the category receiving the course. 0 : the category of the load tests.',
                VALUE_DEFAULT,
                0
            ),
        ]);
    }

    /**
     * Restores a committed course backup into a category. A course with the same shortname is deleted first,
     * so that the test material is updated.
     *
     * @param int $storedfileid id of the committed backup.
     * @param int $categoryid id of the target category, 0 for the category of the load tests.
     * @return array the restored course.
     */
    public static function restore_course(int $storedfileid, int $categoryid = 0): array {
        global $CFG, $DB, $USER;
        require_once($CFG->dirroot.'/course/lib.php');
        require_once($CFG->dirroot.'/backup/util/includes/restore_includes.php');

        $params = self::validate_parameters(self::restore_course_parameters(), [
            'storedfileid' => $storedfileid,
            'categoryid' => $categoryid,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability(self::CAPABILITY, $context);

        $file = self::get_committed_file($params['storedfileid'], 'testcourse');
        $category = \core_course_category::get($params['categoryid'] ?: self::get_test_category_id());
        require_capability('moodle/course:create', $category->get_context());
        require_capability('moodle/restore:restorecourse', $category->get_context());

        $tempdir = 'app_moodleload_restore_'.$file->get_id().'_'.time();
        $backuppath = make_backup_temp_directory($tempdir);
        try {
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), $backuppath);
            $info = self::read_backup_information($backuppath);

            // Update of the test material : the course restored by a previous run is replaced.
            $existing = $DB->get_record('course', ['shortname' => $info->shortname]);
            if ($existing) {
                delete_course($existing, false);
            }

            $courseid = \restore_dbops::create_new_course($info->fullname, $info->shortname, $category->id);
            $controller = new \restore_controller(
                $tempdir,
                $courseid,
                \backup::INTERACTIVE_NO,
                \backup::MODE_GENERAL,
                $USER->id,
                \backup::TARGET_NEW_COURSE
            );
            $controller->execute_precheck();
            $precheck = $controller->get_precheck_results();
            if (array_key_exists('errors', $precheck)) {
                $controller->destroy();
                delete_course($courseid, false);
                throw new \moodle_exception('setupbadbackup', 'tool_moodleload');
            }
            $controller->execute_plan();
            $controller->destroy();
        } finally {
            fulldelete($backuppath);
        }

        return [
            'courseid' => (int)$courseid,
            'shortname' => $info->shortname,
            'categoryid' => (int)$category->id,
        ];
    }

    /**
     * Describes the return value of restore_course().
     * @return external_single_structure
     */
    public static function restore_course_returns(): external_single_structure {
        return new external_single_structure([
            'courseid' => new external_value(PARAM_INT, 'Id of the restored course.'),
            'shortname' => new external_value(PARAM_TEXT, 'Shortname of the restored course.'),
            'categoryid' => new external_value(PARAM_INT, 'Id of the category of the course.'),
        ]);
    }

    // Bulk_create_install_users.
    /**
     * Describes the parameters of bulk_create_install_users().
     * @return external_function_parameters
     */
    public static function bulk_create_install_users_parameters(): external_function_parameters {
        return new external_function_parameters([
            'storedfileid' => new external_value(PARAM_INT, 'Id of the committed users CSV file (purpose testusers).'),
        ]);
    }

    /**
     * Creates or updates the users listed in a committed CSV file. Users are matched on their username.
     * Then, for each slot 1 to 4, a row can enrol the user : enrol<n> (enrolment method, installed and enabled),
     * enrolcourse<n> (course shortname), role<n> (role shortname) and groupname<n> (group, created when missing).
     * A failing user or enrolment is reported and does not stop the other rows.
     *
     * @param int $storedfileid id of the committed CSV file.
     * @return array counts of created, updated and enrolled, and the rows in error.
     */
    public static function bulk_create_install_users(int $storedfileid): array {
        global $CFG;
        require_once($CFG->libdir.'/enrollib.php');

        $params = self::validate_parameters(self::bulk_create_install_users_parameters(), [
            'storedfileid' => $storedfileid,
        ]);
        $context = \context_system::instance();
        self::validate_context($context);
        require_capability(self::CAPABILITY, $context);

        $file = self::get_committed_file($params['storedfileid'], 'testusers');
        $rows = self::parse_csv($file->get_content());

        $result = ['created' => 0, 'updated' => 0, 'enrolled' => 0, 'errors' => []];
        foreach ($rows as $line => $row) {
            try {
                $saved = self::save_user($row);
                $result[$saved->action]++;
            } catch (\moodle_exception $ex) {
                $result['errors'][] = ['line' => $line, 'message' => $ex->getMessage()];
                continue;
            }

            for ($slot = 1; $slot <= self::ENROL_SLOTS; $slot++) {
                if (trim($row['enrol'.$slot] ?? '') === '') {
                    continue;
                }
                try {
                    self::enrol_slot((int)$saved->userid, $row, $slot);
                    $result['enrolled']++;
                } catch (\moodle_exception $ex) {
                    $result['errors'][] = ['line' => $line, 'message' => $ex->getMessage()];
                }
            }
        }
        return $result;
    }

    /**
     * Describes the return value of bulk_create_install_users().
     * @return external_single_structure
     */
    public static function bulk_create_install_users_returns(): external_single_structure {
        return new external_single_structure([
            'created' => new external_value(PARAM_INT, 'Number of created users.'),
            'updated' => new external_value(PARAM_INT, 'Number of updated users.'),
            'enrolled' => new external_value(PARAM_INT, 'Number of enrolments made.'),
            'errors' => new external_multiple_structure(
                new external_single_structure([
                    'line' => new external_value(PARAM_INT, 'Line of the file.'),
                    'message' => new external_value(PARAM_TEXT, 'Reason of the error.'),
                ]),
                'Rows which could not be saved.'
            ),
        ]);
    }

    // Helpers.
    /**
     * Gets a committed file, checking it is in the expected file area of the system context.
     *
     * @param int $fileid id of the stored file.
     * @param string $purpose expected purpose.
     * @return \stored_file
     */
    protected static function get_committed_file(int $fileid, string $purpose): \stored_file {
        $context = \context_system::instance();
        $file = get_file_storage()->get_file_by_id($fileid);
        $expected = $file
            && !$file->is_directory()
            && (int)$file->get_contextid() === (int)$context->id
            && $file->get_component() === self::FILECOMPONENT
            && $file->get_filearea() === $purpose;
        if (!$expected) {
            throw new \moodle_exception('setupnofile', 'tool_moodleload');
        }
        return $file;
    }

    /**
     * Reads the course identity from the moodle_backup.xml file of an extracted backup.
     *
     * @param string $path directory of the extracted backup.
     * @return \stdClass shortname and fullname.
     */
    public static function read_backup_information(string $path): \stdClass {
        $xmlfile = $path.'/moodle_backup.xml';
        $xml = is_readable($xmlfile) ? simplexml_load_file($xmlfile, null, LIBXML_NONET) : false;
        if ($xml === false || !isset($xml->information)) {
            throw new \moodle_exception('setupbadbackup', 'tool_moodleload');
        }

        $info = new \stdClass();
        $info->shortname = trim((string)$xml->information->original_course_shortname);
        $info->fullname = trim((string)$xml->information->original_course_fullname);
        if ($info->shortname === '') {
            throw new \moodle_exception('setupbadbackup', 'tool_moodleload');
        }
        if ($info->fullname === '') {
            $info->fullname = $info->shortname;
        }
        return $info;
    }

    /**
     * Parses the users CSV content. The separator is ';' or ',' (whichever the header uses most).
     * The first line is the header ; each returned row is indexed by its line number in the file.
     *
     * @param string $content the file content.
     * @return array rows keyed by line number, each row an array column => value.
     */
    public static function parse_csv(string $content): array {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content);
        $lines = preg_split('/\r\n|\r|\n/', $content);

        $headerline = '';
        foreach ($lines as $line) {
            if (trim($line) !== '') {
                $headerline = $line;
                break;
            }
        }
        if ($headerline === '') {
            return [];
        }

        $delimiter = substr_count($headerline, ';') > substr_count($headerline, ',') ? ';' : ',';
        $header = array_map(fn($name) => strtolower(trim($name)), str_getcsv($headerline, $delimiter));
        $missing = array_diff(self::REQUIRED_COLUMNS, $header);
        if (!empty($missing)) {
            throw new \moodle_exception('setupcsvcolumns', 'tool_moodleload', '', implode(', ', $missing));
        }

        $rows = [];
        $headerfound = false;
        foreach ($lines as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            if (!$headerfound) {
                $headerfound = true;
                continue;
            }
            $values = str_getcsv($line, $delimiter);
            $row = [];
            foreach ($header as $position => $name) {
                $row[$name] = isset($values[$position]) ? trim($values[$position]) : '';
            }
            $rows[$index + 1] = $row;
        }
        return $rows;
    }

    /**
     * Creates the user of a row, or updates it when the username already exists.
     *
     * @param array $row the row of the CSV file.
     * @return \stdClass the action ('created' or 'updated') and the user id.
     */
    protected static function save_user(array $row): \stdClass {
        global $CFG, $DB;

        $username = \core_text::strtolower($row['username']);
        if ($username === '') {
            throw new \moodle_exception('setuprowerror', 'tool_moodleload', '', 'username');
        }
        if (!validate_email($row['email'])) {
            throw new \moodle_exception('setuprowerror', 'tool_moodleload', '', $row['email']);
        }

        $conditions = ['username' => $username, 'mnethostid' => $CFG->mnet_localhost_id, 'deleted' => 0];
        $existing = $DB->get_record('user', $conditions);
        $user = $existing ?: (object)[
            'username' => $username,
            'auth' => 'manual',
            'confirmed' => 1,
            'mnethostid' => $CFG->mnet_localhost_id,
        ];
        foreach (['firstname', 'lastname', 'email', 'city', 'country'] as $field) {
            if (isset($row[$field]) && $row[$field] !== '') {
                $user->$field = $row[$field];
            }
        }
        $password = $row['password'] ?? '';

        if ($existing) {
            if ($password !== '') {
                $user->password = $password;
            }
            user_update_user($user, $password !== '', false);
            return (object)['action' => 'updated', 'userid' => (int)$existing->id];
        }

        if (empty($user->firstname) || empty($user->lastname)) {
            throw new \moodle_exception('setuprowerror', 'tool_moodleload', '', $username);
        }
        $user->password = ($password !== '') ? $password : generate_password(20);
        $userid = user_create_user($user, true, false);
        return (object)['action' => 'created', 'userid' => (int)$userid];
    }

    /**
     * Enrols the user in the course of a slot, with the role of the slot, and adds it to the group of the slot.
     *
     * @param int $userid the user to enrol.
     * @param array $row the row of the CSV file.
     * @param int $slot the slot number (1 to ENROL_SLOTS).
     */
    protected static function enrol_slot(int $userid, array $row, int $slot): void {
        global $DB;

        $enrolname = strtolower(trim($row['enrol'.$slot]));
        $plugin = enrol_get_plugin($enrolname);
        if (!$plugin || !enrol_is_enabled($enrolname)) {
            throw new \moodle_exception('setupenrolmethod', 'tool_moodleload', '', $enrolname);
        }

        $shortname = trim($row['enrolcourse'.$slot] ?? '');
        $course = ($shortname !== '') ? $DB->get_record('course', ['shortname' => $shortname]) : false;
        if (!$course || (int)$course->id === SITEID) {
            throw new \moodle_exception('setupcoursenotfound', 'tool_moodleload', '', $shortname);
        }

        $rolename = trim($row['role'.$slot] ?? '');
        if ($rolename === '') {
            throw new \moodle_exception('setupenrolnorole', 'tool_moodleload');
        }
        $role = $DB->get_record('role', ['shortname' => $rolename]);
        if (!$role) {
            throw new \moodle_exception('setuprolenotfound', 'tool_moodleload', '', $rolename);
        }

        $instance = self::get_enrol_instance($plugin, $course, $enrolname);
        $plugin->enrol_user($instance, $userid, (int)$role->id);

        $groupname = trim($row['groupname'.$slot] ?? '');
        if ($groupname !== '') {
            groups_add_member(self::get_or_create_group((int)$course->id, $groupname), $userid);
        }
    }

    /**
     * Gets the enabled instance of an enrolment method in a course, adding a default one when the course has none.
     *
     * @param \enrol_plugin $plugin the enrolment method.
     * @param \stdClass $course the course.
     * @param string $enrolname the name of the method.
     * @return \stdClass the enrolment instance.
     */
    protected static function get_enrol_instance(\enrol_plugin $plugin, \stdClass $course, string $enrolname): \stdClass {
        global $DB;

        $conditions = ['courseid' => $course->id, 'enrol' => $enrolname, 'status' => ENROL_INSTANCE_ENABLED];
        $instances = $DB->get_records('enrol', $conditions, 'sortorder, id', '*', 0, 1);
        if (!$instances) {
            if (!$plugin->can_add_instance($course->id)) {
                throw new \moodle_exception('setupenrolinstance', 'tool_moodleload', '', $enrolname);
            }
            $plugin->add_default_instance($course);
            $instances = $DB->get_records('enrol', $conditions, 'sortorder, id', '*', 0, 1);
            if (!$instances) {
                throw new \moodle_exception('setupenrolinstance', 'tool_moodleload', '', $enrolname);
            }
        }
        return reset($instances);
    }

    /**
     * Gets the id of a group of a course, creating the group when it does not exist.
     *
     * @param int $courseid the course.
     * @param string $name the group name.
     * @return int the group id.
     */
    protected static function get_or_create_group(int $courseid, string $name): int {
        global $CFG;
        require_once($CFG->dirroot.'/group/lib.php');

        $groupid = groups_get_group_by_name($courseid, $name);
        if ($groupid) {
            return (int)$groupid;
        }
        return (int)groups_create_group((object)[
            'courseid' => $courseid,
            'name' => $name,
            'description' => '',
            'descriptionformat' => FORMAT_HTML,
        ]);
    }

    /**
     * Gets the id of the category of the load tests : the one recorded at install, or the top level category
     * carrying the name of the load tests in the site language.
     *
     * @return int the category id.
     */
    protected static function get_test_category_id(): int {
        global $CFG, $DB;

        $categoryid = (int)get_config('tool_moodleload', 'provisionedcategoryid');
        if ($categoryid && $DB->record_exists('course_categories', ['id' => $categoryid])) {
            return $categoryid;
        }
        $name = get_string('moodleloadcategoryname', 'tool_moodleload', null, $CFG->lang);
        $category = $DB->get_record('course_categories', ['name' => $name, 'parent' => 0]);
        if (!$category) {
            throw new \moodle_exception('setupnocategory', 'tool_moodleload');
        }
        return (int)$category->id;
    }
}
