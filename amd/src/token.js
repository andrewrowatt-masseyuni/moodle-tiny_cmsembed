// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * The data of an embed, as it is kept in the text.
 *
 * <div class="cmsembed"><span class="nolink">{cmsembed:JSON}</span></div>, as in filter_cmsembed\local\token. The JSON
 * of a new embed is made by the server (tiny_cmsembed\form\embed_form); this makes that of references.
 *
 * @module      tiny_cmsembed/token
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const WRAPPER_CLASS = 'cmsembed';
const PREFIX = '{cmsembed:';
const VERSION = 1;

/**
 * Whether a node is the block of an embed.
 *
 * @param {Node} node
 * @returns {boolean}
 */
export const isWrapper = (node) => !!node && node.nodeType === 1 && node.classList.contains(WRAPPER_CLASS);

/**
 * The span holding the token of an embed.
 *
 * @param {Element} wrapper
 * @returns {Element|null}
 */
const getTokenSpan = (wrapper) => wrapper.querySelector('span.nolink');

/**
 * The JSON of an embed.
 *
 * @param {Element} wrapper
 * @returns {string|null} Null if the block has no token.
 */
export const getJson = (wrapper) => {
    const span = getTokenSpan(wrapper);
    const text = span ? span.textContent.trim() : '';
    if (!text.startsWith(PREFIX) || !text.endsWith('}')) {
        return null;
    }
    return text.slice(PREFIX.length, -1);
};

/**
 * The data of an embed.
 *
 * @param {Element} wrapper
 * @returns {Object|null}
 */
export const getData = (wrapper) => {
    const json = getJson(wrapper);
    if (json === null) {
        return null;
    }
    try {
        return JSON.parse(json);
    } catch (e) {
        return null;
    }
};

/**
 * Replaces the JSON of an embed.
 *
 * @param {Element} wrapper
 * @param {string} json
 */
export const setJson = (wrapper, json) => {
    getTokenSpan(wrapper).textContent = `${PREFIX}${json}}`;
};

/**
 * Makes the block of an embed.
 *
 * @param {Document} doc
 * @param {string} json
 * @returns {Element}
 */
export const makeWrapper = (doc, json) => {
    const wrapper = doc.createElement('div');
    wrapper.className = WRAPPER_CLASS;
    const span = doc.createElement('span');
    span.className = 'nolink';
    wrapper.appendChild(span);
    setJson(wrapper, json);
    return wrapper;
};

/**
 * The JSON of a reference to a CMS activity.
 *
 * @param {number} cmid The course module id.
 * @param {string} type The idnumber of its CMS type.
 * @param {string} name Its name, as stored.
 * @returns {string}
 */
export const referenceJson = (cmid, type, name) => JSON.stringify({v: VERSION, type, cmid, name});
