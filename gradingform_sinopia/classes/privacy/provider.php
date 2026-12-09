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

namespace gradingform_sinopia\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\writer;

/**
 * Privacy provider for the Sinopia rubric grading method.
 *
 * Marks and comments are stored per grading instance; the grading subsystem asks this plugin to
 * export or delete them for the instances that belong to a user.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements \core_grading\privacy\gradingform_provider_v2, \core_privacy\local\metadata\provider {
    /**
     * Describes the personal data stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('gradingform_sinopia_fill', [
            'instanceid' => 'privacy:metadata:fill:instanceid',
            'bandid' => 'privacy:metadata:fill:bandid',
            'mark' => 'privacy:metadata:fill:mark',
            'remark' => 'privacy:metadata:fill:remark',
        ], 'privacy:metadata:fill');
        $collection->add_database_table('gradingform_sinopia_inst', [
            'instanceid' => 'privacy:metadata:inst:instanceid',
            'feedback' => 'privacy:metadata:inst:feedback',
            'calculatedmark' => 'privacy:metadata:inst:calculatedmark',
            'overridemark' => 'privacy:metadata:inst:overridemark',
        ], 'privacy:metadata:inst');
        return $collection;
    }

    /**
     * Exports the marks and comments of one grading instance.
     *
     * @param \context $context
     * @param int $instanceid
     * @param array $subcontext
     */
    public static function export_gradingform_instance_data(\context $context, int $instanceid, array $subcontext) {
        global $DB;
        $sql = "SELECT f.id, c.title AS criterion, b.name AS band, b.classification, f.mark, f.remark AS comment
                  FROM {gradingform_sinopia_fill} f
                  JOIN {gradingform_sinopia_crit} c ON c.id = f.criterionid
             LEFT JOIN {gradingform_sinopia_band} b ON b.id = f.bandid
                 WHERE f.instanceid = :instanceid
              ORDER BY c.sortorder";
        $criteria = array_values(array_map(function ($record) {
            unset($record->id);
            return $record;
        }, $DB->get_records_sql($sql, ['instanceid' => $instanceid])));
        $overall = $DB->get_record(
            'gradingform_sinopia_inst',
            ['instanceid' => $instanceid],
            'feedback, calculatedmark, overridemark'
        );
        if ($criteria || $overall) {
            $subcontext = array_merge($subcontext, [get_string('rubric', 'gradingform_sinopia'), $instanceid]);
            writer::with_context($context)->export_data($subcontext, (object) [
                'criteria' => $criteria,
                'overallfeedback' => $overall ? $overall->feedback : null,
                'calculatedmark' => $overall ? $overall->calculatedmark : null,
                'overridemark' => $overall ? $overall->overridemark : null,
            ]);
        }
    }

    /**
     * Deletes the marks and comments of the given grading instances.
     *
     * @param array $instanceids
     */
    public static function delete_gradingform_for_instances(array $instanceids) {
        global $DB;
        if (empty($instanceids)) {
            return;
        }
        $DB->delete_records_list('gradingform_sinopia_fill', 'instanceid', $instanceids);
        $DB->delete_records_list('gradingform_sinopia_inst', 'instanceid', $instanceids);
    }
}
