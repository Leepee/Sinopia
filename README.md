# Sinopia

A rubric system for Moodle that emphasises good rubric design. It is made of two plugins:

| Plugin | Installs to | What it does |
|---|---|---|
| `gradingform_sinopia` (**Sinopia rubric**) | `grade/grading/form/sinopia` | A new advanced grading method, alongside Moodle's Rubric and Marking guide. |
| `mod_sinopia` (**Assessment rubric**) | `mod/sinopia` | An activity that shows an assignment's Sinopia rubric to students, and records who viewed it and when. |

Both plugins support Moodle 4.5 LTS and later, and have been tested on Moodle 4.5 and 5.3.

## Sinopia rubric (grading method)

Choose it under **Assignment > Advanced grading > Change active grading method > Sinopia rubric**. Admins who want Sinopia instead of the core rubric can disable "Rubric" under *Site administration > Plugins > Advanced grading methods > Manage advanced grading methods*.

* **Bands (columns)** carry a name, a mark range out of 100, a default mark, a classification and summary adjectives. For example: `6`, `60–69`, default `65`, `Merit`, "Competent, good, effective". The default mark is the middle of the range, rounded up, and teachers can change it.
* **Criteria (rows)** carry a title, a description, an optional weighting and the module learning outcomes (MLOs) they map to. Teachers can add, duplicate, reorder and delete criteria and bands.
* **Weighting is optional.** When it is on, weights must add up to 100%. When it is off, every criterion counts equally.
* **Marking.** Clicking a band fills in its default mark, and clicking it again clears it. The marker can then type any mark within the band, or outside it, in which case the matching band is selected automatically. There is a comment box for each criterion; overall feedback goes in the assignment's own feedback comments. The overall mark is the weighted mean of the criterion marks, **rounded up** to a whole number. Markers can override the final mark, and this can be switched off per rubric. The result is scaled to the assignment's maximum grade.
* **Full width.** The editor and preview pages use the full width of the window. Every rubric has a **Full screen** button, including the narrow assignment grader, and pressing Escape leaves full screen. In the assignment grader the grading panel takes half the screen (instead of 30%) when the assignment uses Sinopia. Markers can drag the divider between the panels (or focus it and use the arrow keys; double-click or Enter resets it), and the width is remembered in their browser. Moodle 5.0+ has its own divider, so there Sinopia only remembers the width. The width overrides only rely on the class names Boost and Boost-based themes share; other themes still get a working rubric that scrolls sideways.
* **Students** see the completed rubric with their grade and feedback. Options control whether they see criterion marks and comments, and whether they can see the rubric before marking.
* **Marking workflow, marker allocation and blind marking** work as normal, because Sinopia is a standard grading method.
* **Changes after marking.** If a teacher changes bands, criteria or weights after students have been marked, Moodle asks them to confirm. Existing grades are then flagged for the marker to review. Changing only wording does not flag grades.

### Import, export and templates

* **Export** a rubric as Excel (.xlsx), CSV or JSON from the editor.
* **Import** a rubric from the same formats. Spreadsheets use the familiar marking rubric layout:
  * a row headed `Marking criteria | Weighting | MLOs`
  * band headers such as `6 (60-69) Merit` two rows above it
  * adjectives in the row between.

  Extra sheets, such as an instructions tab, are ignored. Weights can be fractions (`0.25`) or percentages (`25%`). An empty weighting column turns weighting off. The imported rubric opens in the editor so it can be checked before saving.
* **Site template.** Admins can upload a default rubric template under *Site administration > Plugins > Activity modules > Assessment rubric*. New rubrics start from it, and teachers can then edit anything. Without a template file, rubrics start with ten bands (0–19 to 100) and four example criteria.
* **Rolling over to a new year.** Course backup/restore and import carry rubrics, marks and the activity links across. Moodle's own "Create from template" and "reuse a form I have used before" also work.

## Assessment rubric (activity)

Add **Assessment rubric** to a course and link it to an assignment that uses a Sinopia rubric. It can show the rubric:

* **On its own page**, using the full window width, or
* **On the course page**, folded away until a student opens it. The rubric loads only when it is opened, so course pages stay fast.

**Who viewed it, and when.** Every opening, on either page, does three things:
* It fires a standard `course_module_viewed` event, so Moodle's Logs, Activity report, Participation report and any log-based engagement tool include it.
* It counts towards "Student must view this activity" completion, which records the date.
* It updates the activity's own **Rubric views** report: first viewed, last viewed and number of views for every student. The report can be downloaded and filtered by group. It keeps working after the site's log retention period has removed old log entries.

## Security, privacy and performance

* Rubric text is stored as plain text (tags are removed when saving) and escaped on display. Spreadsheet exports neutralise formula-like cells, and imports are size-limited (2 MB, 300 rows, 40 columns) and read as data only.
* Pages check login, the course and module context, and capabilities: `moodle/grade:managegradingforms` to edit, `mod/sinopia:view` and `mod/sinopia:viewreport`. Exports need the session key.
* The Privacy API (GDPR) is implemented for marks, comments and view records. Course reset can clear view records.
* A rubric loads in four small queries, whatever its size. View tracking is one row per student per activity.

## Development

* Coding style: `moodle-extra` (phpcs clean).
* Tests: `vendor/bin/phpunit --testsuite gradingform_sinopia_testsuite` and `mod_sinopia_testsuite`.
* JavaScript: ES modules in `amd/src`, built with `grunt amd` from a Moodle checkout.
* CI: GitHub Actions with moodle-plugin-ci, covering both plugins on Moodle 4.5 (PostgreSQL, MariaDB) and 5.3.

To install from this repository, copy `gradingform_sinopia` to `grade/grading/form/sinopia` and `mod_sinopia` to `mod/sinopia` (on Moodle 5.1 and later, both under `public/`), then visit the admin notifications page.

## Licence

GNU GPL v3 or later, see [LICENSE](LICENSE).
