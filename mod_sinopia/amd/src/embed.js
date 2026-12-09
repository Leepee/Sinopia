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
 * Loads an embedded Assessment rubric when it is opened on the course page, recording the view.
 *
 * One listener on the document handles every embedded rubric, including ones added to the page
 * later by course editing.
 *
 * @module     mod_sinopia/embed
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';
import {exception as displayException} from 'core/notification';
import {init as initFullscreen} from 'gradingform_sinopia/fullscreen';

let initialised = false;

/**
 * Loads the rubric into an opened details element.
 *
 * @param {HTMLDetailsElement} details
 */
const load = async(details) => {
    details.dataset.sinopiaLoaded = 'loading';
    const region = details.querySelector('[data-region="mod-sinopia-content"]');
    try {
        const [result] = await Promise.all(fetchMany([{
            methodname: 'mod_sinopia_view_rubric',
            args: {cmid: Number(details.dataset.sinopiaCmid)},
        }]));
        region.innerHTML = result.html;
        details.dataset.sinopiaLoaded = 'done';
        region.querySelectorAll('[data-region="sinopia-rubric"]').forEach((rubric) => {
            initFullscreen(`#${rubric.id}`);
        });
    } catch (error) {
        delete details.dataset.sinopiaLoaded;
        displayException(error);
    }
};

/**
 * Starts listening for embedded rubrics being opened.
 */
export const init = () => {
    if (initialised) {
        return;
    }
    initialised = true;
    // The toggle event does not bubble, so listen in the capture phase.
    document.addEventListener('toggle', (e) => {
        const details = e.target;
        if (details instanceof HTMLDetailsElement && details.open && details.dataset.sinopiaCmid &&
                !details.dataset.sinopiaLoaded) {
            load(details);
        }
    }, true);
};
