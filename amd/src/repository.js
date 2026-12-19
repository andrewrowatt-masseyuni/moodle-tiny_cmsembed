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
 * Tiny CMS embed web service calls.
 *
 * @module      tiny_cmsembed/repository
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {call as fetchMany} from 'core/ajax';

/**
 * Lists the CMS types for new embeds, and the CMS activities of the course.
 *
 * @param {number} contextid The context of the editor.
 * @returns {Promise<Object>}
 */
export const getChoices = (contextid) => fetchMany([{
    methodname: 'tiny_cmsembed_get_choices',
    args: {contextid},
}])[0];

/**
 * Renders embeds as they are shown on the page.
 *
 * @param {number} contextid The context of the editor.
 * @param {string[]} tokens The JSON of each embed.
 * @returns {Promise<Object[]>}
 */
export const renderPreviews = (contextid, tokens) => fetchMany([{
    methodname: 'tiny_cmsembed_render_previews',
    args: {contextid, tokens},
}])[0];
