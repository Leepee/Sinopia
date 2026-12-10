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
 * English strings for the Sinopia rubric grading method.
 *
 * @package    gradingform_sinopia
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['actions'] = 'Actions';
$string['addband'] = 'Add band';
$string['addcriterion'] = 'Add criterion';
$string['banddefault'] = 'Default';
$string['bandmax'] = 'To';
$string['bandmin'] = 'From';
$string['bandname'] = 'Band';
$string['calculatedmark'] = 'Calculated mark';
$string['classification'] = 'Classification';
$string['commentfor'] = 'Comment on {$a}';
$string['confirmregrade'] = 'I understand that existing grades will be flagged for review';
$string['criterion'] = 'Marking criteria';
$string['criteriondescription'] = 'Description';
$string['criteriontitle'] = 'Criterion title';
$string['definesinopia'] = 'Define Sinopia rubric';
$string['deleteband'] = 'Delete band';
$string['deletecriterion'] = 'Delete';
$string['description'] = 'Description';
$string['descriptor'] = 'Descriptor';
$string['duplicatecriterion'] = 'Duplicate';
$string['editorneedsjs'] = 'The rubric editor needs JavaScript. Please enable it, or import the rubric from a file.';
$string['err_banddefault'] = 'The default mark of band {$a->band} must be inside its range.';
$string['err_bandname'] = 'Band {$a} needs a name.';
$string['err_bandoverlap'] = 'Bands {$a->a} and {$a->b} overlap. Each mark must belong to one band only.';
$string['err_bandrange'] = 'Band {$a->band} needs a range between 0 and 100, with "From" no higher than "To".';
$string['err_confirmregrade'] = 'These changes affect how marks are calculated. Tick the box to confirm that existing grades will be flagged for review.';
$string['err_criteriontitle'] = 'Criterion {$a} needs a title.';
$string['err_filetoobig'] = 'The file is too large. The limit is 2 MB.';
$string['err_invaliddata'] = 'The rubric data could not be read.';
$string['err_markfor'] = 'Enter a mark between 0 and 100 for "{$a}".';
$string['err_markmissing'] = 'Every criterion needs a mark between 0 and 100.';
$string['err_newerformat'] = 'This file was exported by a newer version of Sinopia. Please update the plugin to import it.';
$string['err_nobands'] = 'The rubric needs at least one band.';
$string['err_nocriteria'] = 'The rubric needs at least one criterion.';
$string['err_noheaderrow'] = 'No rubric was found in the file. The spreadsheet needs a column headed "Marking criteria".';
$string['err_notsinopiajson'] = 'This JSON file is not a Sinopia rubric export.';
$string['err_override'] = 'The override mark must be between 0 and 100.';
$string['err_toolong'] = '{$a->field} is longer than {$a->max} characters.';
$string['err_toomanybands'] = 'A rubric can have at most {$a} bands.';
$string['err_toomanycriteria'] = 'A rubric can have at most {$a} criteria.';
$string['err_unreadablefile'] = 'The file could not be read. Check that it is a valid Excel, CSV or JSON file.';
$string['err_unsupportedfile'] = 'Only Excel (.xlsx), CSV (.csv) and JSON (.json) files are supported.';
$string['err_weight'] = 'Criterion "{$a}" needs a weighting between 0 and 100.';
$string['err_weightsum'] = 'Weightings must add up to 100%. They currently add up to {$a}%.';
$string['exitfullscreen'] = 'Exit full screen';
$string['export_criteria'] = 'Marking criteria';
$string['export_csv'] = 'Export CSV';
$string['export_json'] = 'Export JSON';
$string['export_outcomes'] = 'MLOs';
$string['export_weighting'] = 'Weighting';
$string['export_xlsx'] = 'Export Excel';
$string['field_bandname'] = 'Band name';
$string['field_classification'] = 'Classification';
$string['field_criteriondescription'] = 'Criterion description';
$string['field_criteriontitle'] = 'Criterion title';
$string['field_description'] = 'Description';
$string['field_descriptor'] = 'Descriptor';
$string['field_name'] = 'Name';
$string['field_outcomes'] = 'Learning outcomes';
$string['field_summary'] = 'Band summary';
$string['finalmark'] = 'Final mark';
$string['fullscreen'] = 'Full screen';
$string['importedreview'] = 'Imported "{$a}". Review the rubric below, then save it.';
$string['importerrors'] = 'The file could not be imported:';
$string['importfile'] = 'Import from file';
$string['importhelp'] = 'Upload an Excel (.xlsx), CSV or JSON file. Spreadsheets use the marking rubric template layout: a row headed "Marking criteria", "Weighting" and "MLOs", with the bands (for example "6 (60-69) Merit") two rows above. Leave the weighting column empty to turn weighting off. The rubric opens in the editor so you can check it before saving.';
$string['insertbandafter'] = 'Insert after';
$string['keepbands'] = 'Update the current rubric in place';
$string['keepbands_help'] = 'Matches the imported bands and criteria to the current ones by position, so that marks already given stay linked to them. Leave this unticked to replace the rubric completely.';
$string['markfor'] = 'Mark for {$a}';
$string['markinginstructions'] = 'Choose a band to fill in its default mark, then adjust the mark within the band if needed.';
$string['markoutof100'] = 'Mark (0-100)';
$string['movedown'] = 'Move down';
$string['moveup'] = 'Move up';
$string['name'] = 'Name';
$string['needregrade'] = 'The rubric has changed since this was marked. Please review the marks and save again.';
$string['newband'] = 'New band';
$string['newcriterion'] = 'New criterion';
$string['nodefinition'] = 'This activity has no Sinopia rubric yet.';
$string['option_alwaysshowdefinition'] = 'Show the rubric to students before marking';
$string['option_alwaysshowdefinition_help'] = 'Students can open the rubric from the activity before they submit and before they are marked.';
$string['option_enableoverride'] = 'Allow markers to override the final mark';
$string['option_enableoverride_help'] = 'Markers can type a final mark that replaces the one calculated from the criteria.';
$string['option_showmarksstudent'] = 'Show criterion marks to students';
$string['option_showmarksstudent_help'] = 'Students see the mark given for each criterion and the calculated mark, not only the selected bands.';
$string['option_showremarksstudent'] = 'Show criterion comments to students';
$string['option_showremarksstudent_help'] = 'Students see the comment written against each criterion.';
$string['option_useweighting'] = 'Use weighting';
$string['option_useweighting_help'] = 'Give each criterion a percentage weighting, adding up to 100%. When this is off, every criterion counts equally.';
$string['options'] = 'Options';
$string['outcomes'] = 'MLOs';
$string['overridemark'] = 'Override mark';
$string['overridemark_help'] = 'Leave empty to use the calculated mark.';
$string['pluginname'] = 'Sinopia rubric';
$string['previewrubric'] = 'Rubric preview';
$string['previewrubricof'] = 'Rubric: {$a}';
$string['privacy:metadata:fill'] = 'Marks and comments given for each criterion of a Sinopia rubric.';
$string['privacy:metadata:fill:bandid'] = 'The band the mark falls in.';
$string['privacy:metadata:fill:instanceid'] = 'The grading instance.';
$string['privacy:metadata:fill:mark'] = 'The mark given for the criterion.';
$string['privacy:metadata:fill:remark'] = 'The comment given for the criterion.';
$string['privacy:metadata:inst'] = 'The calculated and override marks of a Sinopia rubric.';
$string['privacy:metadata:inst:calculatedmark'] = 'The mark calculated from the criteria.';
$string['privacy:metadata:inst:instanceid'] = 'The grading instance.';
$string['privacy:metadata:inst:overridemark'] = 'The mark entered by the marker in place of the calculated mark.';
$string['regradewarning'] = 'Some students have already been marked with this rubric. Changing bands\' ranges, criteria or weightings will flag their grades for review. Changing only wording does not.';
$string['resizepanels'] = 'Resize the grading panel. Drag, or use the arrow keys; double-click or press Enter for half and half.';
$string['rubric'] = 'Rubric';
$string['rubricfile'] = 'Rubric file';
$string['rubricsaved'] = 'Rubric saved.';
$string['saveandmakeready'] = 'Save rubric and make it ready';
$string['saveasdraft'] = 'Save as draft';
$string['selected'] = 'Selected';
$string['status'] = 'Current status';
$string['summary'] = 'Summary';
$string['weighting'] = 'Weighting';
$string['weighttotal'] = 'Weightings total {$a}%';
$string['weighttotalwarning'] = 'Weightings total {$a}%. They must add up to 100%.';
