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
 * Marking behaviour for Sinopia rubrics.
 *
 * Choosing a band fills in that band's default mark; typing a mark selects the band it falls in.
 * The calculated and final marks update as the marker works. The server repeats every calculation,
 * so this module only improves the experience.
 *
 * @module     gradingform_sinopia/marking
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const EPSILON = 0.000001;

/**
 * Rounds up to a whole number, ignoring floating point noise. Mirrors calculator::round_up().
 *
 * @param {Number} value
 * @returns {Number}
 */
const roundUp = (value) => Math.ceil(Math.round(value * 1e6) / 1e6 - EPSILON);

/**
 * Reads a mark between 0 and 100 from an input.
 *
 * @param {HTMLInputElement|null} input
 * @returns {Number|null}
 */
const readMark = (input) => {
    if (!input) {
        return null;
    }
    const text = input.value.trim().replace(',', '.');
    if (text === '' || isNaN(Number(text))) {
        return null;
    }
    const mark = Number(text);
    return (mark >= 0 && mark <= 100) ? mark : null;
};

/**
 * Highlights the chosen cell in a criterion.
 *
 * @param {HTMLElement} criterion
 */
const refreshSelection = (criterion) => {
    criterion.querySelectorAll('.sinopia-cell').forEach((cell) => {
        const radio = cell.querySelector('.sinopia-band-radio');
        cell.classList.toggle('sinopia-selected', !!(radio && radio.checked));
    });
};

/**
 * Checks the band that contains the criterion's mark, or clears the choice when none does.
 *
 * @param {HTMLElement} criterion
 */
const selectBandForMark = (criterion) => {
    const mark = readMark(criterion.querySelector('.sinopia-mark-input'));
    criterion.querySelectorAll('.sinopia-cell').forEach((cell) => {
        const radio = cell.querySelector('.sinopia-band-radio');
        if (!radio) {
            return;
        }
        const min = Number(cell.dataset.min);
        const max = Number(cell.dataset.max);
        radio.checked = mark !== null && mark >= min - EPSILON && mark <= max + EPSILON;
    });
    refreshSelection(criterion);
};

/**
 * Recalculates the calculated and final marks. Mirrors calculator::calculated_mark().
 *
 * @param {HTMLElement} root
 */
const recalculate = (root) => {
    const useWeighting = root.dataset.useweighting === '1';
    let total = 0;
    let weightSum = 0;
    let complete = true;
    root.querySelectorAll('.sinopia-criterion').forEach((criterion) => {
        const mark = readMark(criterion.querySelector('.sinopia-mark-input'));
        if (mark === null) {
            complete = false;
            return;
        }
        const weight = useWeighting ? Number(criterion.dataset.weight || 0) : 1;
        total += mark * weight;
        weightSum += weight;
    });
    const calculated = (complete && weightSum > 0) ? roundUp(total / weightSum) : null;
    const override = readMark(root.querySelector('.sinopia-override-input'));
    const final = override !== null ? roundUp(override) : calculated;

    const calculatedRegion = root.querySelector('[data-region="sinopia-calculated"]');
    if (calculatedRegion) {
        calculatedRegion.textContent = calculated === null ? '-' : String(calculated);
    }
    const finalRegion = root.querySelector('[data-region="sinopia-final"]');
    if (finalRegion) {
        finalRegion.textContent = final === null ? '-' : String(final);
    }
};

/**
 * Clears a criterion's band and mark.
 *
 * @param {HTMLElement} root
 * @param {HTMLInputElement} radio the chosen band
 */
const clearBand = (root, radio) => {
    const criterion = radio.closest('.sinopia-criterion');
    radio.checked = false;
    const input = criterion.querySelector('.sinopia-mark-input');
    if (input) {
        input.value = '';
        input.dispatchEvent(new Event('change', {bubbles: true}));
    }
    refreshSelection(criterion);
    recalculate(root);
};

/**
 * Sets up a rubric for marking.
 *
 * @param {String} selector CSS selector of the rubric root
 */
export const init = (selector) => {
    const root = document.querySelector(selector);
    if (!root || root.dataset.sinopiaMarking) {
        return;
    }
    root.dataset.sinopiaMarking = '1';

    root.addEventListener('change', (e) => {
        const target = e.target;
        const criterion = target.closest('.sinopia-criterion');
        if (target.classList.contains('sinopia-band-radio') && criterion) {
            const cell = target.closest('.sinopia-cell');
            const input = criterion.querySelector('.sinopia-mark-input');
            if (input && cell) {
                const current = readMark(input);
                const min = Number(cell.dataset.min);
                const max = Number(cell.dataset.max);
                // Keep a mark the marker already typed if it is inside the chosen band.
                if (current === null || current < min || current > max) {
                    input.value = cell.dataset.default;
                    input.dispatchEvent(new Event('change', {bubbles: true}));
                }
            }
            refreshSelection(criterion);
            recalculate(root);
        }
    });

    root.addEventListener('input', (e) => {
        const target = e.target;
        if (target.classList.contains('sinopia-mark-input')) {
            selectBandForMark(target.closest('.sinopia-criterion'));
            recalculate(root);
        } else if (target.classList.contains('sinopia-override-input')) {
            recalculate(root);
        }
    });

    // Clicking anywhere in a cell chooses its band. Clicking the chosen band again clears it.
    root.addEventListener('click', (e) => {
        const cell = e.target.closest('.sinopia-cell');
        const radio = cell ? cell.querySelector('.sinopia-band-radio') : null;
        if (!radio || e.target === radio || e.target.closest('a')) {
            // A click on the radio itself (from the keyboard) is left to the browser.
            return;
        }
        // Handle the label and the radio here too, because a radio cannot be unchecked natively.
        e.preventDefault();
        radio.focus({preventScroll: true});
        if (radio.checked) {
            clearBand(root, radio);
        } else {
            radio.checked = true;
            radio.dispatchEvent(new Event('change', {bubbles: true}));
        }
    });

    // Space on a chosen band clears it, matching a click.
    root.addEventListener('keydown', (e) => {
        const radio = e.target;
        if (e.key === ' ' && radio.classList.contains('sinopia-band-radio') && radio.checked) {
            e.preventDefault();
            clearBand(root, radio);
        }
    });

    root.querySelectorAll('.sinopia-criterion').forEach(refreshSelection);
    recalculate(root);
};
