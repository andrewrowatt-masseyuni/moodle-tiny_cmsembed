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
 * Chooser of CMS content: a type for a new embed, or an activity of the course.
 *
 * @module      tiny_cmsembed/chooser
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import Modal from 'core/modal';
import ModalEvents from 'core/modal_events';
import Notification from 'core/notification';
import Templates from 'core/templates';
import {get_string as getString} from 'core/str';
import {component} from './common';
import {getContextId} from './options';
import {getChoices} from './repository';

/**
 * Asks the user what to add.
 *
 * @param {TinyMCE} editor
 * @returns {Promise<Object|null>} The data of the chosen button (choice, type, typename and, for an activity, cmid,
 *     name and tokenname), or null if the chooser was closed.
 */
export const choose = async(editor) => {
    const body = getChoices(getContextId(editor)).then((choices) => Templates.render('tiny_cmsembed/chooser', {
        ...choices,
        hastypes: choices.types.length > 0,
        hasactivities: choices.activities.length > 0,
    }));
    body.catch(Notification.exception);

    const modal = await Modal.create({
        title: getString('choosertitle', component),
        body,
        large: true,
        removeOnClose: true,
        show: true,
    });

    return new Promise((resolve) => {
        let chosen = null;
        modal.getRoot()[0].addEventListener('click', (event) => {
            const button = event.target.closest('[data-cmsembed-choice]');
            if (!button) {
                return;
            }
            event.preventDefault();
            chosen = {...button.dataset};
            modal.hide();
        });
        modal.getRoot().on(ModalEvents.hidden, () => resolve(chosen));
    });
};
