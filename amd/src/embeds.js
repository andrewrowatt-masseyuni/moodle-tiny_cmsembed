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
 * Embeds in the editor: a live preview of each, with buttons to move it, insert space around it, edit and remove it.
 *
 * In the text an embed is only its block and token (see tiny_cmsembed/token). In the editor the block is not editable,
 * and gets a bar of buttons and a preview rendered by the server, as the filter renders it on the page. Both are
 * marked as bogus, so the editor never saves them.
 *
 * @module      tiny_cmsembed/embeds
 * @copyright   2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license     http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import ModalForm from 'core_form/modalform';
import Notification from 'core/notification';
import {get_strings as getStrings} from 'core/str';
import {getDraftItemId, registerPlaceholderSelectors} from 'editor_tiny/options';
import {component} from './common';
import {getContextId} from './options';
import {renderPreviews} from './repository';
import {choose} from './chooser';
import {canMove, moveEmbed} from './move';
import * as Token from './token';

const BAR_CLASS = 'cmsembed-editor-bar';
const PREVIEW_CLASS = 'cmsembed-editor-preview';
const ACTION_ATTRIBUTE = 'data-cmsembed-action';
const STYLE_ATTRIBUTE = 'data-cmsembed-style';
const CONTENT_EVENTS = 'SetContent Undo Redo';
const FORM_CLASS = 'tiny_cmsembed\\form\\embed_form';

/** @type {Object} The content of each button's icon, by action. The space ones are those of C4L accordions. */
const ICONS = {
    up: '<path fill="currentColor" d="M8 3.5 2.5 9l1.06 1.06L8 5.62l4.44 4.44L13.5 9z"/>',
    down: '<path fill="currentColor" d="M8 12.5 13.5 7l-1.06-1.06L8 10.38 3.56 5.94 2.5 7z"/>',
    spaceabove: '<path fill="currentColor" d="M7.25 1h1.5v2h2v1.5h-2v2h-1.5v-2h-2V3h2z"/>' +
        '<rect x="1.75" y="8.75" width="12.5" height="5.5" rx="1" fill="none" stroke="currentColor" stroke-width="1.5"/>',
    spacebelow: '<rect x="1.75" y="1.75" width="12.5" height="5.5" rx="1" fill="none" stroke="currentColor" ' +
        'stroke-width="1.5"/><path fill="currentColor" d="M7.25 9.5h1.5v2h2V13h-2v2h-1.5v-2h-2v-1.5h2z"/>',
    edit: '<path fill="currentColor" d="M11.7 1.3a1 1 0 0 1 1.4 0l1.6 1.6a1 1 0 0 1 0 1.4L5.4 13.6 1.5 14.5l.9-3.9zM3.3 11.5' +
        'l-.4 1.6 1.6-.4 7.6-7.6-1.2-1.2z"/>',
    remove: '<path fill="currentColor" d="M6 1h4l.5 1H14v1.5H2V2h3.5zM3 4.5h10l-.8 10.5H3.8zm3 2v6h1.2v-6zm2.8 0v6H10v-6z"/>',
};

/**
 * An icon.
 *
 * @param {string} action One of ICONS.
 * @param {number} size In pixels.
 * @returns {string}
 */
const getIcon = (action, size) => `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" width="${size}" ` +
    `height="${size}" aria-hidden="true">${ICONS[action]}</svg>`;

/** @type {Object} Strings, loaded once. */
let strings = null;

/**
 * Loads the strings.
 *
 * @returns {Promise<Object>}
 */
export const loadStrings = async() => {
    if (!strings) {
        const keys = ['loading', 'edit', 'editactivity', 'remove', 'moveup', 'movedown', 'spaceabove',
            'spacebelow', 'reference', 'hidden', 'edittitle', 'addtitle'];
        const values = await getStrings(keys.map((key) => ({key, component})));
        strings = Object.fromEntries(keys.map((key, index) => [key, values[index]]));
    }
    return strings;
};

/**
 * What is known of each editor: rendered previews by JSON, the last rendering of each block, and whether activities
 * are being edited in another tab.
 *
 * @type {WeakMap<TinyMCE, Object>}
 */
const editors = new WeakMap();

/**
 * The state of an editor.
 *
 * @param {TinyMCE} editor
 * @returns {Object}
 */
const getState = (editor) => {
    if (!editors.has(editor)) {
        editors.set(editor, {previews: new Map(), rendered: new WeakMap(), editingactivity: false});
    }
    return editors.get(editor);
};

/**
 * Changes the editor's document without making an undo level, or marking the text as changed.
 *
 * @param {TinyMCE} editor
 * @param {Function} change
 */
const decorateQuietly = (editor, change) => {
    const wasDirty = editor.isDirty();
    editor.undoManager.ignore(change);
    if (!wasDirty) {
        editor.setDirty(false);
    }
};

/**
 * The blocks of the embeds in the editor.
 *
 * @param {TinyMCE} editor
 * @returns {Element[]}
 */
const getWrappers = (editor) => Array.from(editor.getBody().querySelectorAll(`.${Token.WRAPPER_CLASS}`))
    .filter((wrapper) => Token.isWrapper(wrapper) && !wrapper.parentElement.closest(`.${PREVIEW_CLASS}`));

/**
 * Makes a button of the bar.
 *
 * @param {Document} doc
 * @param {string} action
 * @param {string} label
 * @returns {Element}
 */
const makeButton = (doc, action, label) => {
    const button = doc.createElement('button');
    button.type = 'button';
    button.tabIndex = -1;
    button.className = `cmsembed-editor-button cmsembed-editor-${action}`;
    button.setAttribute(ACTION_ATTRIBUTE, action);
    button.setAttribute('aria-label', label);
    button.title = label;
    button.innerHTML = getIcon(action, 14);
    return button;
};

/**
 * Adds the bar and the preview to an embed's block, if it doesn't have them.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 * @returns {boolean} Whether the preview has to be rendered.
 */
const decorate = (editor, wrapper) => {
    const doc = editor.getDoc();
    wrapper.contentEditable = 'false';
    if (!wrapper.querySelector(`:scope > .${BAR_CLASS}`)) {
        const bar = doc.createElement('div');
        bar.className = BAR_CLASS;
        bar.setAttribute('data-mce-bogus', 'all');
        const label = doc.createElement('span');
        label.className = 'cmsembed-editor-label';
        bar.appendChild(label);
        const buttons = doc.createElement('span');
        buttons.className = 'cmsembed-editor-buttons';
        buttons.appendChild(makeButton(doc, 'up', strings.moveup));
        buttons.appendChild(makeButton(doc, 'down', strings.movedown));
        buttons.appendChild(makeButton(doc, 'spaceabove', strings.spaceabove));
        buttons.appendChild(makeButton(doc, 'spacebelow', strings.spacebelow));
        buttons.appendChild(makeButton(doc, 'edit', strings.edit));
        buttons.appendChild(makeButton(doc, 'remove', strings.remove));
        bar.appendChild(buttons);
        wrapper.insertBefore(bar, wrapper.firstChild);
    }
    if (wrapper.querySelector(`:scope > .${PREVIEW_CLASS}`)) {
        return false;
    }
    const preview = doc.createElement('div');
    preview.className = PREVIEW_CLASS;
    preview.setAttribute('data-mce-bogus', 'all');
    wrapper.appendChild(preview);

    const cached = getState(editor).previews.get(Token.getJson(wrapper));
    if (cached) {
        showPreview(editor, wrapper, cached);
        return false;
    }
    preview.textContent = strings.loading;
    return true;
};

/**
 * Moves the style sheets of a preview into the editor's head, once each.
 *
 * They apply to the whole document wherever they are, as on the page. Out of the body, the word count leaves them out.
 *
 * @param {TinyMCE} editor
 * @param {Element} preview
 */
const moveStyles = (editor, preview) => {
    const head = editor.getDoc().head;
    const added = new Set([...head.querySelectorAll(`style[${STYLE_ATTRIBUTE}]`)].map((style) => style.textContent));
    preview.querySelectorAll('style').forEach((style) => {
        if (!added.has(style.textContent)) {
            added.add(style.textContent);
            const copy = style.cloneNode(true);
            copy.setAttribute(STYLE_ATTRIBUTE, '');
            head.appendChild(copy);
        }
        style.remove();
    });
};

/**
 * Shows a rendered embed in its block.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 * @param {Object} rendered As tiny_cmsembed_render_previews returns it.
 */
const showPreview = (editor, wrapper, rendered) => {
    getState(editor).rendered.set(wrapper, rendered);
    const preview = wrapper.querySelector(`:scope > .${PREVIEW_CLASS}`);
    if (preview) {
        preview.innerHTML = rendered.html;
        moveStyles(editor, preview);
    }
    const label = wrapper.querySelector(`:scope > .${BAR_CLASS} .cmsembed-editor-label`);
    if (label) {
        const doc = editor.getDoc();
        label.replaceChildren();
        const type = doc.createElement('span');
        type.className = 'cmsembed-editor-type';
        type.textContent = rendered.typename;
        label.appendChild(type);
        if (rendered.name && rendered.name !== rendered.typename) {
            const name = doc.createElement('span');
            name.className = 'cmsembed-editor-name';
            name.textContent = rendered.name;
            label.appendChild(name);
        }
        const chips = rendered.reference ? [strings.reference] : [];
        if (rendered.hidden) {
            chips.push(strings.hidden);
        }
        chips.forEach((text) => {
            const chip = doc.createElement('span');
            chip.className = 'cmsembed-editor-chip';
            chip.textContent = text;
            label.appendChild(chip);
        });
    }
    const edit = wrapper.querySelector(`:scope > .${BAR_CLASS} [${ACTION_ATTRIBUTE}="edit"]`);
    if (edit) {
        const canedit = rendered.reference ? rendered.cmid > 0 : rendered.status !== 'invalid';
        edit.disabled = !canedit;
        const title = rendered.reference ? strings.editactivity : strings.edit;
        edit.title = title;
        edit.setAttribute('aria-label', title);
    }
};

/**
 * Renders the previews of embeds.
 *
 * @param {TinyMCE} editor
 * @param {Element[]} wrappers
 */
const renderWrappers = async(editor, wrappers) => {
    const items = wrappers.map((wrapper) => ({wrapper, json: Token.getJson(wrapper)}))
        .filter((item) => item.json !== null);
    if (!items.length) {
        return;
    }
    try {
        const results = await renderPreviews(getContextId(editor), items.map((item) => item.json));
        const state = getState(editor);
        decorateQuietly(editor, () => {
            results.forEach((rendered, index) => {
                state.previews.set(items[index].json, rendered);
                showPreview(editor, items[index].wrapper, rendered);
            });
        });
    } catch (error) {
        Notification.exception(error);
    }
};

/**
 * Decorates the embeds that are not, and renders their previews.
 *
 * @param {TinyMCE} editor
 */
const refresh = (editor) => {
    if (editor.mode && typeof editor.mode.get === 'function' && editor.mode.get() === 'readonly') {
        return;
    }
    const torender = [];
    decorateQuietly(editor, () => {
        getWrappers(editor).forEach((wrapper) => {
            if (decorate(editor, wrapper)) {
                torender.push(wrapper);
            }
        });
    });
    renderWrappers(editor, torender);
};

/**
 * Renders the references again, as their activities may have been changed in another tab.
 *
 * @param {TinyMCE} editor
 */
const refreshReferences = (editor) => {
    const state = getState(editor);
    const wrappers = getWrappers(editor).filter((wrapper) => {
        const data = Token.getData(wrapper);
        return data && data.cmid;
    });
    wrappers.forEach((wrapper) => state.previews.delete(Token.getJson(wrapper)));
    renderWrappers(editor, wrappers);
};

/**
 * The block an embed goes after: the block of the text, or of a table cell, that has the caret.
 *
 * @param {TinyMCE} editor
 * @returns {Element|null}
 */
const getInsertionBlock = (editor) => {
    const body = editor.getBody();
    let node = editor.selection.getNode();
    while (node && node !== body && node.parentNode !== body && !['TD', 'TH', 'LI'].includes(node.parentNode.nodeName)) {
        node = node.parentNode;
    }
    return node && node !== body ? node : null;
};

/**
 * Makes an empty paragraph, kept open by the editor's own filler, which is never saved.
 *
 * @param {Document} doc
 * @returns {Element}
 */
const makeParagraph = (doc) => {
    const paragraph = doc.createElement('p');
    paragraph.innerHTML = '<br data-mce-bogus="1">';
    return paragraph;
};

/**
 * Adds an embed after the block with the caret.
 *
 * @param {TinyMCE} editor
 * @param {string} json
 * @param {string} label Its name.
 * @param {Object|null} rendered Its preview, if already rendered.
 */
const insertEmbed = (editor, json, label, rendered) => {
    const doc = editor.getDoc();
    const wrapper = Token.makeWrapper(doc, json, label);
    if (rendered) {
        getState(editor).previews.set(json, rendered);
    }
    editor.undoManager.transact(() => {
        const block = getInsertionBlock(editor);
        if (!block) {
            editor.getBody().appendChild(wrapper);
        } else if (block.nodeName === 'P' && block.textContent.trim() === '' && !block.querySelector('img, iframe')) {
            block.replaceWith(wrapper);
        } else {
            block.after(wrapper);
        }
        // Something to type in after it.
        if (!wrapper.nextElementSibling) {
            wrapper.after(makeParagraph(doc));
        }
    });
    refresh(editor);
    editor.selection.select(wrapper);
    editor.nodeChanged();
};

/**
 * Opens the form of a new embed.
 *
 * @param {TinyMCE} editor
 * @param {string} type The idnumber of the CMS type.
 * @param {string} title
 * @param {string} json The JSON of the embed being edited, or empty for a new one.
 * @returns {Promise<Object>} What the form returns: token (the JSON), name and html.
 */
const openForm = (editor, type, title, json) => new Promise((resolve) => {
    const form = new ModalForm({
        formClass: FORM_CLASS,
        args: {
            contextid: getContextId(editor),
            type,
            draftitemid: getDraftItemId(editor) || 0,
            token: json,
        },
        modalConfig: {title, large: true},
        returnFocus: editor.getContainer(),
    });
    form.addEventListener(form.events.FORM_SUBMITTED, (event) => resolve(event.detail));
    form.show();
});

/**
 * Asks what to add, then adds it.
 *
 * @param {TinyMCE} editor
 */
export const addContent = async(editor) => {
    const bookmark = editor.selection.getBookmark(2);
    const chosen = await choose(editor);
    if (!chosen) {
        return;
    }
    if (chosen.cmsembedChoice === 'existing') {
        editor.selection.moveToBookmark(bookmark);
        const json = Token.referenceJson(Number(chosen.cmid), chosen.type, chosen.tokenname);
        insertEmbed(editor, json, chosen.name || chosen.typename || chosen.type, null);
        return;
    }
    const title = strings.addtitle.replace('{$a}', chosen.typename);
    const result = await openForm(editor, chosen.type, title, '');
    editor.focus();
    editor.selection.moveToBookmark(bookmark);
    insertEmbed(editor, result.token, result.name || chosen.typename || chosen.type, {
        status: 'ok',
        html: result.html,
        name: result.name,
        typename: chosen.typename,
        reference: false,
        cmid: 0,
        hidden: false,
    });
};

/**
 * Edits an embed: in the form for a new embed, or in the settings of the activity for a reference.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 */
const editEmbed = async(editor, wrapper) => {
    const state = getState(editor);
    const rendered = state.rendered.get(wrapper) || {};
    const data = Token.getData(wrapper);
    if (!data) {
        return;
    }
    if (data.cmid) {
        if (rendered.cmid) {
            state.editingactivity = true;
            window.open(`${M.cfg.wwwroot}/course/modedit.php?update=${rendered.cmid}`, '_blank');
        }
        return;
    }
    const title = strings.edittitle.replace('{$a}', rendered.typename || data.type);
    const result = await openForm(editor, data.type, title, Token.getJson(wrapper));
    const newrendered = {...rendered, status: 'ok', html: result.html, name: result.name};
    state.previews.set(result.token, newrendered);
    const label = result.name || rendered.typename || data.type;
    editor.undoManager.transact(() => Token.setToken(wrapper, result.token, label));
    decorateQuietly(editor, () => showPreview(editor, wrapper, newrendered));
    editor.nodeChanged();
};

/**
 * Removes an embed.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 */
const removeEmbed = (editor, wrapper) => {
    // The editor keeps a copy of a selected block, out of view, until the selection moves.
    const sibling = wrapper.nextElementSibling || wrapper.previousElementSibling;
    editor.undoManager.transact(() => {
        if (sibling) {
            editor.selection.select(sibling, true);
            editor.selection.collapse(true);
        }
        wrapper.remove();
    });
    editor.nodeChanged();
};

/**
 * Inserts an empty paragraph above or below an embed, and puts the caret in it.
 *
 * Without it, an embed at the start or end of the text, or next to another embed, leaves nowhere to type on that side.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 * @param {string} where above or below
 */
const insertSpace = (editor, wrapper, where) => {
    const paragraph = makeParagraph(editor.getDoc());
    editor.undoManager.transact(() => {
        if (where === 'above') {
            wrapper.before(paragraph);
        } else {
            wrapper.after(paragraph);
        }
    });
    editor.focus();
    editor.selection.setCursorLocation(paragraph, 0);
    editor.selection.scrollIntoView(paragraph);
    editor.nodeChanged();
};

/**
 * Enables the move buttons that can move.
 *
 * @param {Element} wrapper
 */
const updateMoveButtons = (wrapper) => {
    ['up', 'down'].forEach((direction) => {
        const button = wrapper.querySelector(`:scope > .${BAR_CLASS} [${ACTION_ATTRIBUTE}="${direction}"]`);
        if (button) {
            button.disabled = !canMove(wrapper, direction);
        }
    });
};

/**
 * Does what a button of an embed does.
 *
 * @param {TinyMCE} editor
 * @param {Element} wrapper
 * @param {string} action up, down, spaceabove, spacebelow, edit or remove
 */
const doAction = (editor, wrapper, action) => {
    if (action === 'up' || action === 'down') {
        moveEmbed(editor, wrapper, action);
        updateMoveButtons(wrapper);
    } else if (action === 'spaceabove' || action === 'spacebelow') {
        insertSpace(editor, wrapper, action === 'spaceabove' ? 'above' : 'below');
        // There is now something on that side to move past.
        updateMoveButtons(wrapper);
    } else if (action === 'edit') {
        editEmbed(editor, wrapper).catch(Notification.exception);
    } else if (action === 'remove') {
        removeEmbed(editor, wrapper);
    }
};

/**
 * Adds a toolbar with the same buttons when an embed is selected, for keyboard users.
 *
 * @param {TinyMCE} editor
 */
const addContextToolbar = (editor) => {
    const selected = () => Token.findWrapper(editor.selection.getNode());
    const buttons = {
        up: {icon: 'chevron-up', tooltip: strings.moveup},
        down: {icon: 'chevron-down', tooltip: strings.movedown},
        spaceabove: {icon: `${component}_spaceabove`, tooltip: strings.spaceabove},
        spacebelow: {icon: `${component}_spacebelow`, tooltip: strings.spacebelow},
        edit: {icon: 'edit-block', tooltip: strings.edit},
        remove: {icon: 'remove', tooltip: strings.remove},
    };
    ['spaceabove', 'spacebelow'].forEach((action) => {
        editor.ui.registry.addIcon(`${component}_${action}`, getIcon(action, 24));
    });
    Object.entries(buttons).forEach(([action, config]) => {
        editor.ui.registry.addButton(`${component}_${action}`, {
            ...config,
            onAction: () => {
                const wrapper = selected();
                if (wrapper) {
                    doAction(editor, wrapper, action);
                }
            },
            onSetup: (api) => {
                const update = () => {
                    const wrapper = selected();
                    const moves = action === 'up' || action === 'down';
                    api.setEnabled(!!wrapper && (!moves || canMove(wrapper, action)));
                };
                update();
                editor.on('NodeChange', update);
                return () => editor.off('NodeChange', update);
            },
        });
    });
    editor.ui.registry.addContextToolbar(component, {
        predicate: (node) => Token.isWrapper(node),
        items: Object.keys(buttons).map((action) => `${component}_${action}`).join(' '),
        position: 'node',
        scope: 'node',
    });
};

/**
 * Sets up embeds in an editor. The strings must have been loaded.
 *
 * @param {TinyMCE} editor
 */
export const setup = (editor) => {
    registerPlaceholderSelectors(editor, [`.${Token.WRAPPER_CLASS}`]);
    addContextToolbar(editor);

    editor.on('PreInit', () => {
        editor.contentCSS.push(`${M.cfg.wwwroot}/lib/editor/tiny/plugins/cmsembed/editor.css`);
        // The block is made non-editable in the editor only.
        editor.serializer.addNodeFilter('div', (nodes) => {
            nodes.forEach((node) => {
                if ((node.attr('class') || '').split(/\s+/).includes(Token.WRAPPER_CLASS)) {
                    node.attr('contenteditable', null);
                }
            });
        });
    });

    editor.on('init', () => {
        refresh(editor);
        editor.on(CONTENT_EVENTS, () => refresh(editor));

        const body = editor.getBody();
        body.addEventListener('mouseover', (event) => {
            const wrapper = Token.findWrapper(event.target);
            if (wrapper) {
                updateMoveButtons(wrapper);
            }
        });
        // Buttons act on mouse down, before the editor selects the block.
        body.addEventListener('mousedown', (event) => {
            const button = event.target.closest && event.target.closest(`[${ACTION_ATTRIBUTE}]`);
            if (!button || event.button !== 0) {
                return;
            }
            event.preventDefault();
            event.stopPropagation();
            const wrapper = Token.findWrapper(button);
            if (button.disabled || !wrapper) {
                return;
            }
            doAction(editor, wrapper, button.getAttribute(ACTION_ATTRIBUTE));
        });
        body.addEventListener('dblclick', (event) => {
            const wrapper = Token.findWrapper(event.target);
            if (wrapper && !event.target.closest(`[${ACTION_ATTRIBUTE}]`)) {
                event.preventDefault();
                editEmbed(editor, wrapper).catch(Notification.exception);
            }
        });
        // An activity edited in another tab is shown as it now is when coming back.
        window.addEventListener('focus', () => {
            const state = getState(editor);
            if (state.editingactivity) {
                state.editingactivity = false;
                refreshReferences(editor);
            }
        });
    });
};
