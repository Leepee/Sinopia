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

namespace mod_sinopia\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Assessment rubric activity: it stores when each user viewed the rubric.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * Describes the personal data stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('sinopia_views', [
            'userid' => 'privacy:metadata:views:userid',
            'firstviewed' => 'privacy:metadata:views:firstviewed',
            'lastviewed' => 'privacy:metadata:views:lastviewed',
            'viewcount' => 'privacy:metadata:views:viewcount',
        ], 'privacy:metadata:views');
        return $collection;
    }

    /**
     * Contexts holding data about a user.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'sinopia'
                  JOIN {sinopia_views} v ON v.sinopiaid = cm.instance
                 WHERE v.userid = :userid";
        $contextlist = new contextlist();
        $contextlist->add_from_sql($sql, ['contextlevel' => CONTEXT_MODULE, 'userid' => $userid]);
        return $contextlist;
    }

    /**
     * Users with data in a context.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $context = $userlist->get_context();
        if (!$context instanceof \context_module) {
            return;
        }
        $sql = "SELECT v.userid
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'sinopia'
                  JOIN {sinopia_views} v ON v.sinopiaid = cm.instance
                 WHERE cm.id = :cmid";
        $userlist->add_from_sql('userid', $sql, ['cmid' => $context->instanceid]);
    }

    /**
     * Exports a user's view history.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if (!$context instanceof \context_module) {
                continue;
            }
            $instanceid = self::instance_id($context);
            if (!$instanceid) {
                continue;
            }
            $view = $DB->get_record('sinopia_views', ['sinopiaid' => $instanceid, 'userid' => $userid]);
            if (!$view) {
                continue;
            }
            $data = helper::get_context_data($context, $contextlist->get_user());
            helper::export_context_files($context, $contextlist->get_user());
            $data->firstviewed = transform::datetime($view->firstviewed);
            $data->lastviewed = transform::datetime($view->lastviewed);
            $data->viewcount = $view->viewcount;
            writer::with_context($context)->export_data([], $data);
        }
    }

    /**
     * Deletes all view history in a context.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $DB;
        if ($context instanceof \context_module && $instanceid = self::instance_id($context)) {
            $DB->delete_records('sinopia_views', ['sinopiaid' => $instanceid]);
        }
    }

    /**
     * Deletes a user's view history in the given contexts.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context instanceof \context_module && $instanceid = self::instance_id($context)) {
                $DB->delete_records('sinopia_views', ['sinopiaid' => $instanceid, 'userid' => $userid]);
            }
        }
    }

    /**
     * Deletes the view history of several users in one context.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        global $DB;
        $context = $userlist->get_context();
        if (!$context instanceof \context_module || !($instanceid = self::instance_id($context))) {
            return;
        }
        $userids = $userlist->get_userids();
        if (empty($userids)) {
            return;
        }
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['sinopiaid'] = $instanceid;
        $DB->delete_records_select('sinopia_views', "sinopiaid = :sinopiaid AND userid $insql", $params);
    }

    /**
     * The Assessment rubric id of a module context, or 0 if it is another kind of activity.
     *
     * @param \context_module $context
     * @return int
     */
    protected static function instance_id(\context_module $context): int {
        global $DB;
        $sql = "SELECT cm.instance
                  FROM {course_modules} cm
                  JOIN {modules} m ON m.id = cm.module AND m.name = 'sinopia'
                 WHERE cm.id = :cmid";
        return (int) $DB->get_field_sql($sql, ['cmid' => $context->instanceid]);
    }
}
