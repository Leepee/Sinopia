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

/**
 * English strings for the Assessment rubric activity.
 *
 * @package    mod_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['assignment'] = 'Assignment';
$string['assignment_help'] = 'The assignment whose Sinopia rubric this activity shows. The assignment must use "Sinopia rubric" as its grading method, and the rubric must be saved as ready.';
$string['assignmentnotsinopia'] = '{$a} (no Sinopia rubric yet)';
$string['chooseassignment'] = 'Choose an assignment...';
$string['defaulttemplate'] = 'Default rubric template';
$string['defaulttemplate_desc'] = 'New Sinopia rubrics start from this template. Upload an Excel (.xlsx), CSV or JSON file in the marking rubric layout (see the import help on the rubric editor). Teachers can change everything after the template is applied. Without a file, rubrics start with ten bands from 0 to 100 and four example criteria.';
$string['display'] = 'Display';
$string['display_embed'] = 'On the course page';
$string['display_help'] = 'On its own page: students follow a link to a full-width page.

On the course page: the rubric sits on the course page, folded away until a student opens it. It also has a link to the full-width page.';
$string['display_page'] = 'On its own page';
$string['err_assignment'] = 'Choose an assignment in this course.';
$string['firstviewed'] = 'First viewed';
$string['gotoassignment'] = 'Go to {$a}';
$string['lastviewed'] = 'Last viewed';
$string['loading'] = 'Loading rubric...';
$string['modulename'] = 'Assessment rubric';
$string['modulename_help'] = 'Shows the Sinopia rubric of an assignment to students, on its own full-width page or on the course page, so they can see how their work will be marked.

Teachers can see who has opened the rubric and when.';
$string['modulename_link'] = 'mod/sinopia/view';
$string['modulenameplural'] = 'Assessment rubrics';
$string['notviewed'] = 'Not viewed';
$string['openfullpage'] = 'Open the rubric on its own page';
$string['pluginadministration'] = 'Assessment rubric administration';
$string['pluginname'] = 'Assessment rubric';
$string['privacy:metadata:views'] = 'When each user first and last viewed an Assessment rubric, and how often.';
$string['privacy:metadata:views:firstviewed'] = 'When the user first viewed the rubric.';
$string['privacy:metadata:views:lastviewed'] = 'When the user last viewed the rubric.';
$string['privacy:metadata:views:userid'] = 'The user who viewed the rubric.';
$string['privacy:metadata:views:viewcount'] = 'How many times the user viewed the rubric.';
$string['resetviews'] = 'Delete rubric view records';
$string['rubricnotavailable'] = 'The rubric is not available yet.';
$string['rubricnotavailable_teacher'] = 'There is no ready Sinopia rubric to show. Check that the linked assignment uses "Sinopia rubric" as its grading method, and that the rubric has been saved as ready.';
$string['showrubric'] = 'Show rubric: {$a}';
$string['sinopia:addinstance'] = 'Add an Assessment rubric';
$string['sinopia:view'] = 'View an Assessment rubric';
$string['sinopia:viewreport'] = 'See who has viewed an Assessment rubric';
$string['viewcount'] = 'Views';
$string['viewed'] = 'Viewed';
$string['viewreport'] = 'Rubric views';
$string['viewreport_help'] = 'Students who can see this rubric, and when they opened it (on its own page or on the course page). Views are kept until the course is reset, even after the site\'s logs are cleaned up.';
$string['views'] = 'views';
