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
 * Moves embeds up and down.
 *
 * Ported from the move controls of tiny_c4l (tiny_c4l/move): an embed swaps places with the element before or after
 * it, in a single undo step, keeping the selection. Unlike C4L components, embeds can be moved inside any block (such
 * as a table cell), not only at the top level of the text.
 *
 * @module      tiny_cmsembed/move
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The element an embed would swap places with.
 *
 * @param {Element} wrapper
 * @param {string} direction up or down
 * @returns {Element|null}
 */
const getSibling = (wrapper, direction) => {
    let sibling = direction === 'up' ? wrapper.previousElementSibling : wrapper.nextElementSibling;
    // Skip the editor's own elements, such as the caret placeholders around non-editable blocks.
    while (sibling && sibling.hasAttribute('data-mce-bogus')) {
        sibling = direction === 'up' ? sibling.previousElementSibling : sibling.nextElementSibling;
    }
    return sibling;
};

/**
 * Whether an embed can move.
 *
 * @param {Element} wrapper
 * @param {string} direction up or down
 * @returns {boolean}
 */
export const canMove = (wrapper, direction) => !!getSibling(wrapper, direction);

/**
 * Moves an embed past the element before or after it.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 * @param {string} direction up or down
 */
export const moveEmbed = (editor, wrapper, direction) => {
    const parent = wrapper.parentNode;
    const sibling = getSibling(wrapper, direction);
    if (!parent || !sibling) {
        return;
    }
    const bookmark = editor.selection.getBookmark(2);
    editor.undoManager.transact(() => {
        if (direction === 'up') {
            parent.insertBefore(wrapper, sibling);
        } else {
            parent.insertBefore(sibling, wrapper);
        }
    });
    try {
        editor.selection.moveToBookmark(bookmark);
    } catch (e) {
        // The bookmark may be invalid if the moved subtree contained the selection and the editor relocated it.
    }
    editor.nodeChanged();
};
