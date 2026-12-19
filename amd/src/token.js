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
 * <div class="cmsembed"><span class="nolink" data-cmsembed="{cmsembed:JSON}">Name</span></div>, as in
 * filter_cmsembed\local\token. The JSON of a new embed is made by the server (tiny_cmsembed\form\embed_form); this makes
 * that of references.
 *
 * Where a text is cleaned, such as a forum post, the attribute is removed. The block is then not an embed any more, just
 * text with the name that the embed had.
 *
 * @module      tiny_cmsembed/token
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

export const WRAPPER_CLASS = 'cmsembed';
const TOKEN_ATTRIBUTE = 'data-cmsembed';
const PREFIX = '{cmsembed:';
const VERSION = 1;

/**
 * The span holding the token of an embed.
 *
 * @param {Element} wrapper
 * @returns {Element|null}
 */
const getTokenSpan = (wrapper) => wrapper.querySelector(`:scope > span[${TOKEN_ATTRIBUTE}]`);

/**
 * Whether a node is the block of an embed.
 *
 * @param {Node} node
 * @returns {boolean}
 */
export const isWrapper = (node) => !!node && node.nodeType === 1 && node.classList.contains(WRAPPER_CLASS)
    && !!getTokenSpan(node);

/**
 * The block of the embed that a node is in, or is.
 *
 * @param {Node} node
 * @returns {Element|null}
 */
export const findWrapper = (node) => {
    let element = node && node.closest ? node.closest(`.${WRAPPER_CLASS}`) : null;
    // A preview can have the block of an embed that was cleaned, in the embed's rich text.
    while (element && !isWrapper(element)) {
        element = element.parentElement ? element.parentElement.closest(`.${WRAPPER_CLASS}`) : null;
    }
    return element;
};

/**
 * The JSON of an embed.
 *
 * @param {Element} wrapper
 * @returns {string|null} Null if the block has no token.
 */
export const getJson = (wrapper) => {
    const span = getTokenSpan(wrapper);
    const text = span ? span.getAttribute(TOKEN_ATTRIBUTE).trim() : '';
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
 * Writes an embed to its span.
 *
 * @param {Element} span
 * @param {string} json
 * @param {string} label
 */
const writeToken = (span, json, label) => {
    span.setAttribute(TOKEN_ATTRIBUTE, `${PREFIX}${json}}`);
    span.textContent = label;
};

/**
 * Replaces the JSON and the name of an embed.
 *
 * @param {Element} wrapper
 * @param {string} json
 * @param {string} label The name of the embed. Not empty, as the editor removes empty spans.
 */
export const setToken = (wrapper, json, label) => writeToken(getTokenSpan(wrapper), json, label);

/**
 * Makes the block of an embed.
 *
 * @param {Document} doc
 * @param {string} json
 * @param {string} label The name of the embed. Not empty, as the editor removes empty spans.
 * @returns {Element}
 */
export const makeWrapper = (doc, json, label) => {
    const wrapper = doc.createElement('div');
    wrapper.className = WRAPPER_CLASS;
    const span = doc.createElement('span');
    span.className = 'nolink';
    writeToken(span, json, label);
    wrapper.appendChild(span);
    return wrapper;
};

/**
 * The JSON of a reference to a CMS activity. Tags are escaped, as the server does.
 *
 * @param {number} cmid The course module id.
 * @param {string} type The idnumber of its CMS type.
 * @param {string} name Its name, as stored.
 * @returns {string}
 */
export const referenceJson = (cmid, type, name) => JSON.stringify({v: VERSION, type, cmid, name})
    .replace(/</g, '\\u003C')
    .replace(/>/g, '\\u003E');
