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
 * Lets a rubric fill the whole browser window, for marking or reading in narrow layouts.
 *
 * The rubric stays in place in the page (and in its form), only its styling changes,
 * so nothing typed is lost when switching.
 *
 * @module     gradingform_sinopia/fullscreen
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const FULL = 'sinopia-is-fullscreen';

/**
 * Switches a rubric in or out of full screen.
 *
 * @param {HTMLElement} root
 * @param {Boolean} on
 */
const toggle = (root, on) => {
    root.classList.toggle(FULL, on);
    document.body.classList.toggle('sinopia-body-fullscreen', on);
    const button = root.querySelector('[data-action="sinopia-fullscreen"]');
    if (button) {
        button.setAttribute('aria-pressed', on ? 'true' : 'false');
        button.focus();
    }
};

/**
 * Sets up the full screen button of a rubric.
 *
 * @param {String} selector CSS selector of the rubric root, or of a container holding rubrics
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.sinopiaFullscreen) {
        return;
    }
    root.dataset.sinopiaFullscreen = '1';
    root.addEventListener('click', (e) => {
        const button = e.target.closest('[data-action="sinopia-fullscreen"]');
        if (button && root.contains(button) && button.closest('[data-region]') === root) {
            e.preventDefault();
            toggle(root, !root.classList.contains(FULL));
        }
    });
    root.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && root.classList.contains(FULL)) {
            e.preventDefault();
            e.stopPropagation();
            toggle(root, false);
        }
    });
};
