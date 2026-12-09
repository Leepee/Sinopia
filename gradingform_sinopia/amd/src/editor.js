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
 * Grid editor for Sinopia rubrics.
 *
 * The rubric lives as JSON in a hidden form field. This module draws an editable grid from it,
 * writes every change back into the field, and the server cleans and validates it on save.
 *
 * @module     gradingform_sinopia/editor
 * @copyright  2026 Lee
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';

const STRING_KEYS = [
    'criterion', 'weighting', 'outcomes', 'actions', 'addcriterion', 'addband', 'deletecriterion', 'deleteband',
    'moveup', 'movedown', 'bandname', 'bandmin', 'bandmax', 'banddefault', 'classification', 'summary',
    'criteriontitle', 'criteriondescription', 'descriptor', 'weighttotal', 'weighttotalwarning', 'insertbandafter',
    'duplicatecriterion', 'newcriterion', 'newband',
];

let str = {};

/**
 * Creates an element.
 *
 * @param {String} tag
 * @param {Object} attrs attributes; "text" sets textContent, "class" sets className
 * @param {Array} children
 * @returns {HTMLElement}
 */
const el = (tag, attrs = {}, children = []) => {
    const node = document.createElement(tag);
    Object.entries(attrs).forEach(([key, value]) => {
        if (value === null || value === undefined || value === false) {
            return;
        }
        if (key === 'text') {
            node.textContent = value;
        } else if (key === 'class') {
            node.className = value;
        } else {
            node.setAttribute(key, value === true ? '' : value);
        }
    });
    children.forEach((child) => child && node.appendChild(child));
    return node;
};

/**
 * Default mark for a range: the middle, rounded up. Mirrors calculator::default_mark().
 *
 * @param {Number} min
 * @param {Number} max
 * @returns {Number}
 */
const defaultMark = (min, max) => Math.ceil(Math.round((min + max) / 2 * 1e6) / 1e6 - 0.000001);

/**
 * The editor for one rubric.
 */
class Editor {
    /**
     * @param {HTMLElement} root container for the grid
     * @param {HTMLInputElement} field hidden field holding the JSON
     * @param {HTMLInputElement|null} weightingToggle the "use weighting" checkbox
     */
    constructor(root, field, weightingToggle) {
        this.root = root;
        this.field = field;
        this.weightingToggle = weightingToggle;
        try {
            this.data = JSON.parse(field.value || '{}');
        } catch (e) {
            this.data = {};
        }
        this.data.options = this.data.options || {};
        this.data.bands = Array.isArray(this.data.bands) ? this.data.bands : [];
        this.data.criteria = Array.isArray(this.data.criteria) ? this.data.criteria : [];
        this.data.criteria.forEach((c) => {
            c.descriptors = Array.isArray(c.descriptors) ? c.descriptors : [];
        });
        this.render();
        this.root.addEventListener('input', (e) => this.onInput(e));
        this.root.addEventListener('click', (e) => this.onClick(e));
        if (this.weightingToggle) {
            this.weightingToggle.addEventListener('change', () => {
                this.data.options.useweighting = this.weightingToggle.checked ? 1 : 0;
                this.render();
            });
        }
        field.form.addEventListener('submit', () => this.save());
    }

    /**
     * Whether weights are in use.
     *
     * @returns {Boolean}
     */
    useWeighting() {
        if (this.weightingToggle) {
            return this.weightingToggle.checked;
        }
        return !!Number(this.data.options.useweighting);
    }

    /**
     * Writes the data back into the hidden field.
     */
    save() {
        this.data.options.useweighting = this.useWeighting() ? 1 : 0;
        this.field.value = JSON.stringify(this.data);
    }

    /**
     * Draws the whole grid.
     *
     * @param {String|null} focusKey data-focus value of the element to focus afterwards
     */
    render(focusKey = null) {
        const weighting = this.useWeighting();
        const table = el('table', {'class': 'sinopia-table sinopia-editor-table'});
        const headRow = el('tr', {}, [
            el('th', {scope: 'col', 'class': 'sinopia-criterion-head', text: str.criterion}),
            weighting ? el('th', {scope: 'col', 'class': 'sinopia-weight-head', text: str.weighting}) : null,
            el('th', {scope: 'col', 'class': 'sinopia-outcomes-head', text: str.outcomes}),
        ]);
        this.data.bands.forEach((band, b) => headRow.appendChild(this.bandHeader(band, b)));
        headRow.appendChild(el('th', {scope: 'col', 'class': 'sinopia-actions-head', text: str.actions}));
        table.appendChild(el('thead', {}, [headRow]));

        const body = el('tbody');
        this.data.criteria.forEach((criterion, c) => body.appendChild(this.criterionRow(criterion, c, weighting)));
        table.appendChild(body);

        const scroll = el('div', {'class': 'sinopia-scroll'}, [table]);
        const toolbar = el('div', {'class': 'sinopia-editor-toolbar d-flex flex-wrap align-items-center mt-2'}, [
            el('button', {type: 'button', 'class': 'btn btn-secondary mr-2 me-2 mb-2', 'data-action': 'add-criterion',
                text: str.addcriterion}),
            el('button', {type: 'button', 'class': 'btn btn-secondary mr-2 me-2 mb-2', 'data-action': 'add-band',
                text: str.addband}),
            weighting ? el('span', {'class': 'sinopia-weight-total mb-2 ml-auto ms-auto', 'data-region': 'weight-total',
                'aria-live': 'polite'}) : null,
        ]);

        this.root.replaceChildren(scroll, toolbar);
        this.updateWeightTotal();
        this.save();
        if (focusKey) {
            const target = this.root.querySelector(`[data-focus="${focusKey}"]`);
            if (target) {
                target.focus();
            }
        }
    }

    /**
     * Header cell with the editable fields of a band.
     *
     * @param {Object} band
     * @param {Number} b index
     * @returns {HTMLElement}
     */
    bandHeader(band, b) {
        const field = (key, label, type = 'text', extra = {}) => {
            const id = `sinopia-band-${b}-${key}`;
            const input = type === 'textarea'
                ? el('textarea', {id, 'class': 'form-control form-control-sm', rows: 2, 'data-band': b, 'data-key': key,
                    'data-focus': `band-${b}-${key}`, ...extra})
                : el('input', {id, type, 'class': 'form-control form-control-sm', 'data-band': b, 'data-key': key,
                    'data-focus': `band-${b}-${key}`, ...extra});
            input.value = band[key] === null || band[key] === undefined ? '' : band[key];
            return el('div', {'class': `sinopia-field sinopia-field-${key}`}, [
                el('label', {'for': id, 'class': 'small mb-0', text: label}), input,
            ]);
        };
        const numberAttrs = {min: 0, max: 100, step: 'any', inputmode: 'decimal'};
        return el('th', {scope: 'col', 'class': 'sinopia-band-head sinopia-band-edit'}, [
            field('name', str.bandname, 'text', {maxlength: 100}),
            el('div', {'class': 'sinopia-range-fields d-flex'}, [
                field('minmark', str.bandmin, 'number', numberAttrs),
                field('maxmark', str.bandmax, 'number', numberAttrs),
                field('defaultmark', str.banddefault, 'number', numberAttrs),
            ]),
            field('classification', str.classification, 'text', {maxlength: 255}),
            field('summary', str.summary, 'textarea'),
            el('div', {'class': 'sinopia-band-actions'}, [
                el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 mr-2 me-2', 'data-action': 'insert-band',
                    'data-band': b, text: str.insertbandafter}),
                el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 text-danger', 'data-action': 'delete-band',
                    'data-band': b, text: str.deleteband,
                    'aria-label': `${str.deleteband}: ${band.name || b + 1}`}),
            ]),
        ]);
    }

    /**
     * Row with the editable fields of a criterion.
     *
     * @param {Object} criterion
     * @param {Number} c index
     * @param {Boolean} weighting
     * @returns {HTMLElement}
     */
    criterionRow(criterion, c, weighting) {
        const label = criterion.title || `${str.criterion} ${c + 1}`;
        const textarea = (key, aria, rows = 3, extra = {}) => {
            const node = el('textarea', {'class': 'form-control form-control-sm', rows, 'data-criterion': c, 'data-key': key,
                'aria-label': aria, 'data-focus': `crit-${c}-${key}`, ...extra});
            node.value = criterion[key] || '';
            return node;
        };
        const title = el('input', {type: 'text', 'class': 'form-control form-control-sm sinopia-title-input',
            'data-criterion': c, 'data-key': 'title', 'aria-label': `${str.criteriontitle} ${c + 1}`,
            placeholder: str.criteriontitle, 'data-focus': `crit-${c}-title`});
        title.value = criterion.title || '';
        const row = el('tr', {'class': 'sinopia-criterion'}, [
            el('th', {scope: 'row', 'class': 'sinopia-criterion-cell'}, [
                title,
                textarea('description', `${str.criteriondescription}: ${label}`, 3, {placeholder: str.criteriondescription}),
            ]),
        ]);
        if (weighting) {
            const weight = el('input', {type: 'number', 'class': 'form-control form-control-sm', min: 0, max: 100,
                step: 'any', inputmode: 'decimal', 'data-criterion': c, 'data-key': 'weight',
                'aria-label': `${str.weighting}: ${label}`, 'data-focus': `crit-${c}-weight`});
            weight.value = criterion.weight === null || criterion.weight === undefined ? '' : criterion.weight;
            row.appendChild(el('td', {'class': 'sinopia-weight'}, [el('div', {'class': 'input-group input-group-sm'}, [
                weight, el('span', {'class': 'input-group-text', text: '%'}),
            ])]));
        }
        row.appendChild(el('td', {'class': 'sinopia-outcomes'}, [textarea('outcomes', `${str.outcomes}: ${label}`, 3)]));
        this.data.bands.forEach((band, b) => {
            const node = el('textarea', {'class': 'form-control form-control-sm', rows: 5, 'data-criterion': c,
                'data-descriptor': b, 'aria-label': `${str.descriptor}: ${label}, ${band.name || b + 1}`,
                'data-focus': `crit-${c}-desc-${b}`});
            node.value = criterion.descriptors[b] || '';
            row.appendChild(el('td', {'class': 'sinopia-cell'}, [node]));
        });
        const last = this.data.criteria.length - 1;
        row.appendChild(el('td', {'class': 'sinopia-actions'}, [
            el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 d-block', 'data-action': 'move-up',
                'data-criterion': c, disabled: c === 0, text: str.moveup, 'aria-label': `${str.moveup}: ${label}`}),
            el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 d-block', 'data-action': 'move-down',
                'data-criterion': c, disabled: c === last, text: str.movedown, 'aria-label': `${str.movedown}: ${label}`}),
            el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 d-block', 'data-action': 'duplicate-criterion',
                'data-criterion': c, text: str.duplicatecriterion, 'aria-label': `${str.duplicatecriterion}: ${label}`}),
            el('button', {type: 'button', 'class': 'btn btn-link btn-sm p-0 d-block text-danger',
                'data-action': 'delete-criterion', 'data-criterion': c, text: str.deletecriterion,
                'aria-label': `${str.deletecriterion}: ${label}`}),
        ]));
        return row;
    }

    /**
     * Shows the sum of the weights, warning when it is not 100.
     */
    updateWeightTotal() {
        const region = this.root.querySelector('[data-region="weight-total"]');
        if (!region) {
            return;
        }
        const total = this.data.criteria.reduce((sum, c) => sum + (Number(c.weight) || 0), 0);
        const rounded = Math.round(total * 100) / 100;
        const ok = Math.abs(rounded - 100) < 0.01;
        region.textContent = ok ? str.weighttotal.replace('{$a}', rounded) : str.weighttotalwarning.replace('{$a}', rounded);
        region.classList.toggle('text-danger', !ok);
        region.classList.toggle('text-success', ok);
    }

    /**
     * Copies typed values into the data.
     *
     * @param {Event} e
     */
    onInput(e) {
        const target = e.target;
        const key = target.dataset.key;
        if (target.dataset.band !== undefined && key) {
            const band = this.data.bands[Number(target.dataset.band)];
            let value = target.value;
            if (target.type === 'number') {
                value = target.value === '' ? null : Number(target.value);
            }
            band[key] = value;
            if ((key === 'minmark' || key === 'maxmark') && band.minmark !== null && band.maxmark !== null) {
                // Keep the default in the middle of the band unless the teacher has set it inside the range.
                const input = this.root.querySelector(`[data-band="${target.dataset.band}"][data-key="defaultmark"]`);
                if (band.defaultmark === null || band.defaultmark < band.minmark || band.defaultmark > band.maxmark) {
                    band.defaultmark = defaultMark(Number(band.minmark), Number(band.maxmark));
                    if (input) {
                        input.value = band.defaultmark;
                    }
                }
            }
        } else if (target.dataset.criterion !== undefined) {
            const criterion = this.data.criteria[Number(target.dataset.criterion)];
            if (target.dataset.descriptor !== undefined) {
                criterion.descriptors[Number(target.dataset.descriptor)] = target.value;
            } else if (key === 'weight') {
                criterion.weight = target.value === '' ? null : Number(target.value);
                this.updateWeightTotal();
            } else if (key) {
                criterion[key] = target.value;
            }
        }
        this.save();
    }

    /**
     * Handles the add, move and delete buttons.
     *
     * @param {Event} e
     */
    onClick(e) {
        const button = e.target.closest('[data-action]');
        if (!button || !this.root.contains(button)) {
            return;
        }
        const action = button.dataset.action;
        const c = Number(button.dataset.criterion);
        const b = Number(button.dataset.band);
        const criteria = this.data.criteria;
        const bands = this.data.bands;
        let focus = null;
        switch (action) {
            case 'add-criterion':
                criteria.push(this.newCriterion());
                focus = `crit-${criteria.length - 1}-title`;
                break;
            case 'duplicate-criterion': {
                const copy = JSON.parse(JSON.stringify(criteria[c]));
                delete copy.id;
                criteria.splice(c + 1, 0, copy);
                focus = `crit-${c + 1}-title`;
                break;
            }
            case 'delete-criterion':
                criteria.splice(c, 1);
                focus = criteria.length ? `crit-${Math.max(0, c - 1)}-title` : null;
                break;
            case 'move-up':
                if (c > 0) {
                    [criteria[c - 1], criteria[c]] = [criteria[c], criteria[c - 1]];
                    focus = `crit-${c - 1}-title`;
                }
                break;
            case 'move-down':
                if (c < criteria.length - 1) {
                    [criteria[c + 1], criteria[c]] = [criteria[c], criteria[c + 1]];
                    focus = `crit-${c + 1}-title`;
                }
                break;
            case 'add-band':
                bands.push(this.newBand());
                criteria.forEach((criterion) => criterion.descriptors.push(''));
                focus = `band-${bands.length - 1}-name`;
                break;
            case 'insert-band':
                bands.splice(b + 1, 0, this.newBand());
                criteria.forEach((criterion) => criterion.descriptors.splice(b + 1, 0, ''));
                focus = `band-${b + 1}-name`;
                break;
            case 'delete-band':
                bands.splice(b, 1);
                criteria.forEach((criterion) => criterion.descriptors.splice(b, 1));
                focus = bands.length ? `band-${Math.max(0, b - 1)}-name` : null;
                break;
            default:
                return;
        }
        e.preventDefault();
        this.render(focus);
    }

    /**
     * A blank criterion.
     *
     * @returns {Object}
     */
    newCriterion() {
        return {title: '', description: '', outcomes: '', weight: null, descriptors: this.data.bands.map(() => '')};
    }

    /**
     * A blank band.
     *
     * @returns {Object}
     */
    newBand() {
        return {name: str.newband, classification: '', summary: '', minmark: null, maxmark: null, defaultmark: null};
    }
}

/**
 * Starts the editor.
 *
 * @param {String} rootSelector container for the grid
 * @param {String} fieldName name of the hidden field holding the JSON
 */
export const init = async(rootSelector, fieldName) => {
    const root = document.querySelector(rootSelector);
    const field = document.querySelector(`input[name="${fieldName}"]`);
    if (!root || !field) {
        return;
    }
    const values = await getStrings(STRING_KEYS.map((key) => ({key, component: 'gradingform_sinopia'})));
    STRING_KEYS.forEach((key, i) => {
        str[key] = values[i];
    });
    const toggle = field.form.querySelector('input[type="checkbox"][name="useweighting"]');
    new Editor(root, field, toggle);
};
