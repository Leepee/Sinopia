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
 * Lets markers resize the grading panel of the assignment grader, and remembers the width in this browser.
 *
 * Moodle 5.0 and later have their own divider, so only the remembered width is added there.
 * Moodle 4.4 and 4.5 get a divider from this module.
 *
 * @module     gradingform_sinopia/graderpanel
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

const STORAGE_KEY = 'gradingform_sinopia/gradersplit';
const DEFAULT_SPLIT = 50;
const MIN_SPLIT = 20;
const MAX_SPLIT = 85;
const KEY_STEP = 2;

/**
 * The split saved in this browser, as the percentage of the screen given to the submission.
 *
 * @returns {Number}
 */
const loadSplit = () => {
    try {
        const value = Number(window.localStorage.getItem(STORAGE_KEY));
        if (value >= MIN_SPLIT && value <= MAX_SPLIT) {
            return value;
        }
    } catch (e) {
        // Storage can be blocked; the default is fine then.
    }
    return DEFAULT_SPLIT;
};

/**
 * Saves the split in this browser.
 *
 * @param {Number} value
 */
const saveSplit = (value) => {
    try {
        window.localStorage.setItem(STORAGE_KEY, String(Math.round(value * 10) / 10));
    } catch (e) {
        // Not remembered when storage is blocked.
    }
};

/**
 * Keeps a split within the allowed range.
 *
 * @param {Number} value
 * @returns {Number}
 */
const clamp = (value) => Math.min(MAX_SPLIT, Math.max(MIN_SPLIT, value));

/**
 * Remembers the width set with Moodle's own divider (Moodle 5.0 and later).
 */
const rememberCoreSplit = () => {
    const root = document.documentElement;
    const read = () => parseFloat(getComputedStyle(root).getPropertyValue('--mod-assign-panel-split'));
    const restore = (value = loadSplit()) => root.style.setProperty('--mod-assign-panel-split', value + '%');
    restore();
    new MutationObserver(() => {
        const value = read();
        // Collapsing a panel sets 0 or 100; that is not a width to remember.
        if (value >= MIN_SPLIT && value <= MAX_SPLIT) {
            saveSplit(value);
        }
    }).observe(root, {attributes: true, attributeFilter: ['style']});
    // Moodle's "default layout" button goes back to 70%; use the marker's width instead.
    // Read the width before Moodle's handler runs, because the observer would then save 70.
    document.addEventListener('click', (e) => {
        if (e.target.closest('[data-region="grade-actions"] .collapse-none')) {
            const keep = loadSplit();
            setTimeout(() => restore(keep), 0);
        }
    }, true);
};

/**
 * Adds a divider between the submission and grading panels (Moodle 4.4 and 4.5).
 *
 * @param {HTMLElement} gradepanel
 * @param {String} label accessible name of the divider
 */
const addDivider = (gradepanel, label) => {
    const root = document.documentElement;
    const rtl = root.dir === 'rtl';
    const divider = document.createElement('div');
    divider.className = 'sinopia-grader-resizer';
    divider.setAttribute('role', 'separator');
    divider.setAttribute('aria-orientation', 'vertical');
    divider.setAttribute('aria-label', label);
    divider.setAttribute('aria-valuemin', String(MIN_SPLIT));
    divider.setAttribute('aria-valuemax', String(MAX_SPLIT));
    divider.title = label;
    divider.tabIndex = 0;
    // After the grading panel, so Moodle's "review panel + grading panel" rules still match.
    gradepanel.after(divider);

    const apply = (value) => {
        const split = clamp(value);
        root.style.setProperty('--sinopia-grader-split', split + '%');
        divider.setAttribute('aria-valuenow', String(Math.round(split)));
        return split;
    };
    let split = apply(loadSplit());

    const fromPointer = (e) => {
        const percent = (e.clientX / root.clientWidth) * 100;
        return rtl ? 100 - percent : percent;
    };

    divider.addEventListener('pointerdown', (e) => {
        if (e.button !== 0) {
            return;
        }
        e.preventDefault();
        divider.setPointerCapture(e.pointerId);
        document.body.classList.add('sinopia-grader-resizing');
    });
    divider.addEventListener('pointermove', (e) => {
        if (divider.hasPointerCapture(e.pointerId)) {
            split = apply(fromPointer(e));
        }
    });
    const end = (e) => {
        if (divider.hasPointerCapture(e.pointerId)) {
            divider.releasePointerCapture(e.pointerId);
        }
        if (document.body.classList.contains('sinopia-grader-resizing')) {
            document.body.classList.remove('sinopia-grader-resizing');
            saveSplit(split);
        }
    };
    divider.addEventListener('pointerup', end);
    divider.addEventListener('pointercancel', end);

    // Double-click goes back to half and half.
    divider.addEventListener('dblclick', () => {
        split = apply(DEFAULT_SPLIT);
        saveSplit(split);
    });

    divider.addEventListener('keydown', (e) => {
        const step = rtl ? -KEY_STEP : KEY_STEP;
        let next = null;
        if (e.key === 'ArrowLeft') {
            next = split - step;
        } else if (e.key === 'ArrowRight') {
            next = split + step;
        } else if (e.key === 'Home') {
            next = MIN_SPLIT;
        } else if (e.key === 'End') {
            next = MAX_SPLIT;
        } else if (e.key === 'Enter') {
            next = DEFAULT_SPLIT;
        }
        if (next !== null) {
            e.preventDefault();
            split = apply(next);
            saveSplit(split);
        }
    });
};

/**
 * Sets up the grader panels once per page.
 *
 * @param {String} label accessible name of the divider
 */
export const init = (label) => {
    const gradepanel = document.querySelector('[data-region="grade-panel"]');
    const reviewpanel = document.querySelector('[data-region="review-panel"]');
    if (!gradepanel || !reviewpanel || document.body.dataset.sinopiaGraderPanel) {
        return;
    }
    document.body.dataset.sinopiaGraderPanel = '1';
    if (document.querySelector('[data-region="resizer"]')) {
        rememberCoreSplit();
    } else {
        addDivider(gradepanel, label);
    }
};
