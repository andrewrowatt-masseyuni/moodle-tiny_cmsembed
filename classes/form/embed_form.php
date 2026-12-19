<?php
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

namespace tiny_cmsembed\form;

use context;
use core_customfield\data_controller;
use core_customfield\field_controller;
use core_form\dynamic_form;
use filter_cmsembed\local\embed;
use filter_cmsembed\local\picture;
use filter_cmsembed\local\token;
use filter_cmsembed\local\types;
use filter_cmsembed\local\value_formatter;
use mod_cms\local\model\cms_types;
use moodle_url;
use tiny_cmsembed\local\helper;
use tiny_cmsembed\local\picture_files;

/**
 * Edits the values of a new embed: the custom fields and the list of its CMS type.
 *
 * It has the elements of mod_cms's activity form, made by the same custom field data controllers. Instead of being
 * saved, the values go back to the editor in the JSON of the embed. Rich text editors upload into the draft area of
 * the editor the embed is in, so their files are saved with the rest of the text. Pictures are copied there.
 *
 * Arguments: contextid (of the editor), type (idnumber), draftitemid (of the editor, or 0 if it has no files) and token
 * (the JSON of the embed being edited, or empty for a new one).
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class embed_form extends dynamic_form {
    /** Prefix of the list elements, in place of customfield_. */
    const LIST_PREFIX = 'cmsembedlist_';
    /** Name of the repeat count of the list. */
    const LIST_REPEATS = 'cmsembedlist_repeats';
    /** Name of the button that adds a list row. */
    const LIST_ADD = 'cmsembedlist_add';
    /** Name of the buttons that remove a list row. */
    const LIST_DELETE = 'cmsembedlist_delete';
    /** Rows in the list of a new embed, as in mod_cms. */
    const DEFAULT_NUM_ROWS = 2;

    /** @var cms_types|null The CMS type. */
    protected ?cms_types $type = null;

    /** @var value_formatter|null Makes the data controllers. */
    protected ?value_formatter $formatter = null;

    /**
     * The context of the editor.
     *
     * @return context
     */
    protected function get_context_for_dynamic_submission(): context {
        return context::instance_by_id($this->optional_param('contextid', 0, PARAM_INT));
    }

    /**
     * Checks that the user can make embeds.
     */
    protected function check_access_for_dynamic_submission(): void {
        require_capability('tiny/cmsembed:use', $this->get_context_for_dynamic_submission());
        $this->get_type();
    }

    /**
     * The URL of the page the form is on.
     *
     * @return moodle_url
     */
    protected function get_page_url_for_dynamic_submission(): moodle_url {
        return $this->get_context_for_dynamic_submission()->get_url();
    }

    /**
     * The CMS type of the embed.
     *
     * @return cms_types
     */
    protected function get_type(): cms_types {
        if ($this->type === null) {
            $type = types::get_by_idnumber($this->optional_param('type', '', PARAM_TEXT));
            if (!$type || !types::is_embeddable($type)) {
                throw new \moodle_exception('error:typenotembeddable', 'tiny_cmsembed');
            }
            $this->type = $type;
        }
        return $this->type;
    }

    /**
     * Makes the data controllers of the type.
     *
     * @return value_formatter
     */
    protected function get_formatter(): value_formatter {
        if ($this->formatter === null) {
            $this->formatter = new value_formatter($this->get_type(), $this->get_context_for_dynamic_submission());
        }
        return $this->formatter;
    }

    /**
     * The embed being edited, from the arguments.
     *
     * @return token
     */
    protected function get_token(): token {
        $type = $this->get_type()->get('idnumber');
        $token = token::from_json($this->optional_param('token', '', PARAM_RAW));
        if (!$token || $token->is_reference() || $token->type !== $type) {
            $token = token::new_embed($type);
        }
        return $token;
    }

    /**
     * The draft area of the editor, or 0 if it has none.
     *
     * @return int
     */
    protected function get_draftitemid(): int {
        return $this->optional_param('draftitemid', 0, PARAM_INT);
    }

    /**
     * Whether the type uses a datasource.
     *
     * @param string $name The short name of the datasource.
     * @return bool
     */
    protected function uses_datasource(string $name): bool {
        return in_array($name, $this->get_type()->get('datasources'));
    }

    /**
     * The custom fields of the embed.
     *
     * @return field_controller[]
     */
    protected function get_fields(): array {
        return $this->uses_datasource('fields') ? $this->get_formatter()->get_fields() : [];
    }

    /**
     * The columns of the list of the embed.
     *
     * @return field_controller[]
     */
    protected function get_columns(): array {
        return $this->uses_datasource('userlist') ? $this->get_formatter()->get_columns() : [];
    }

    /**
     * A data controller for a field, with a value or the field's default.
     *
     * @param field_controller $field
     * @param array $values Values by short name.
     * @return data_controller
     */
    protected function make_data(field_controller $field, array $values): data_controller {
        $shortname = $field->get('shortname');
        $value = array_key_exists($shortname, $values) ? $values[$shortname] : null;
        return $this->get_formatter()->make_data($field, $value, true);
    }

    /**
     * The name of a list element, from the name of the custom field element.
     *
     * @param data_controller $data
     * @return string
     */
    protected static function list_element_name(data_controller $data): string {
        return preg_replace('/^customfield_/', self::LIST_PREFIX, $data->get_form_element_name());
    }

    /**
     * Whether a field is rich text.
     *
     * @param field_controller $field
     * @return bool
     */
    protected static function is_editor(field_controller $field): bool {
        return $field->get('type') === 'textarea';
    }

    /**
     * Whether a field is a picture that can't be changed, as the editor has no files.
     *
     * @param field_controller $field
     * @return bool
     */
    protected function is_unavailable_picture(field_controller $field): bool {
        return picture::is_picture($field) && !$this->get_draftitemid();
    }

    /**
     * Makes the row shown for a picture that can't be changed.
     *
     * @param field_controller $field
     * @param string $name The name that the element of the field would have.
     * @return \HTML_QuickForm_element
     */
    protected function make_unavailable_picture(field_controller $field, string $name): \HTML_QuickForm_element {
        return $this->_form->createElement(
            'static',
            $name . '_unavailable',
            $field->get_formatted_name(),
            get_string('picturesunavailable', 'tiny_cmsembed')
        );
    }

    /**
     * Defines the form.
     */
    protected function definition() {
        $mform = $this->_form;
        $args = ['contextid' => PARAM_INT, 'type' => PARAM_TEXT, 'draftitemid' => PARAM_INT, 'token' => PARAM_RAW];
        foreach ($args as $name => $paramtype) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $paramtype);
        }

        $this->define_fields();
        $this->define_list();
    }

    /**
     * Adds the custom fields, as core_customfield\handler::instance_form_definition() does.
     */
    protected function define_fields(): void {
        $mform = $this->_form;
        $lastcategoryid = null;
        foreach ($this->get_fields() as $field) {
            $category = $field->get_category();
            if ($category->get('id') != $lastcategoryid) {
                $lastcategoryid = $category->get('id');
                $mform->addElement('header', 'category_' . $lastcategoryid, $category->get_formatted_name());
                $mform->setExpanded('category_' . $lastcategoryid);
            }
            $data = $this->make_data($field, []);
            $name = $data->get_form_element_name();
            if ($this->is_unavailable_picture($field)) {
                $mform->addElement($this->make_unavailable_picture($field, $name));
                continue;
            }
            $data->instance_form_definition($mform);
            // A number that is worked out, not typed in, has no element of that name.
            $element = $mform->elementExists($name) ? $mform->getElement($name) : null;
            if (self::is_editor($field) && !$this->get_draftitemid()) {
                $element->setMaxfiles(0);
            }
            $descriptionrow = $this->add_description($field, $name, $element);
            if ($descriptionrow) {
                $mform->addElement($descriptionrow);
            }
        }
    }

    /**
     * Adds the list, as mod_cms\local\datasource\userlist::instance_form_definition() does.
     */
    protected function define_list(): void {
        $columns = $this->get_columns();
        if (!$columns) {
            return;
        }
        $mform = $this->_form;

        // The custom field elements are made in a scratch form, and renamed for the list.
        $scratch = new \MoodleQuickForm('cmsembedscratch', 'post', '');
        $repeatable = [];
        $repeatoptions = [];
        foreach ($columns as $column) {
            $data = $this->make_data($column, []);
            $cfname = $data->get_form_element_name();
            $name = self::list_element_name($data);
            if ($this->is_unavailable_picture($column)) {
                $repeatable[] = $this->make_unavailable_picture($column, $name);
                continue;
            }
            $data->instance_form_definition($scratch);
            $element = $scratch->getElement($cfname);
            $element->setName($name);
            if (self::is_editor($column) && !$this->get_draftitemid()) {
                $element->setMaxfiles(0);
            }
            $repeatable[] = $element;
            $descriptionrow = $this->add_description($column, $name, $element);
            if ($descriptionrow) {
                $repeatable[] = $descriptionrow;
            }
            $repeatoptions[$name] = [
                'type' => $scratch->getCleanType($cfname, 0),
                'default' => $this->form_value($column, $data),
            ];
            if ($column->get_configdata_property('required')) {
                $repeatoptions[$name]['rule'] = 'required';
            }
        }
        $repeatable[] = $mform->createElement('submit', self::LIST_DELETE, get_string('listremoverow', 'tiny_cmsembed'), [], false);

        $config = $this->get_type()->get_custom_data('userlist_config');
        $heading = trim((string) ($config->heading ?? ''));
        $mform->addElement(
            'header',
            'cmsembedlist',
            $heading !== '' ? format_string($heading) : get_string('userlist:listdata', 'mod_cms')
        );
        $mform->setExpanded('cmsembedlist');

        $this->repeat_elements(
            $repeatable,
            count($this->get_token()->list) ?: self::DEFAULT_NUM_ROWS,
            $repeatoptions,
            self::LIST_REPEATS,
            self::LIST_ADD,
            1,
            get_string('listaddrow', 'tiny_cmsembed'),
            true,
            self::LIST_DELETE
        );
    }

    /**
     * Shows the description of a field in the label of its element, under the field's name.
     *
     * The label of a date is also its legend, where HTML would be read out as text, so a date gets a row below it instead.
     *
     * @param field_controller $field
     * @param string $name The name of the element.
     * @param \HTML_QuickForm_element|null $element The element, or null if the field doesn't have one.
     * @return \HTML_QuickForm_element|null The row to add after the element, if the description isn't in the label.
     */
    protected function add_description(
        field_controller $field,
        string $name,
        ?\HTML_QuickForm_element $element
    ): ?\HTML_QuickForm_element {
        $description = $this->get_field_description($field);
        if ($description === '') {
            return null;
        }
        if (!$element || $element instanceof \HTML_QuickForm_group) {
            return $this->_form->createElement('static', $name . '_static', '', $description);
        }
        $element->setLabel($element->getLabel() . \html_writer::span(
            $description,
            'tiny-cmsembed-field-desc d-block small text-muted fw-normal mb-1'
        ));
        return null;
    }

    /**
     * The description of a field, as the custom field handler shows it.
     *
     * @param field_controller $field
     * @return string HTML.
     */
    protected function get_field_description(field_controller $field): string {
        $record = $field->to_record();
        if (!strlen(trim((string) $record->description))) {
            return '';
        }
        $context = $field->get_handler()->get_configuration_context();
        $text = file_rewrite_pluginfile_urls(
            $record->description,
            'pluginfile.php',
            $context->id,
            'core_customfield',
            'description',
            $record->id
        );
        return format_text($text, $record->descriptionformat, ['context' => $context]);
    }

    /**
     * The value of a field's element.
     *
     * @param field_controller $field
     * @param data_controller $data
     * @return mixed
     */
    protected function form_value(field_controller $field, data_controller $data) {
        $value = $data->get_value();
        if (self::is_editor($field)) {
            return ['text' => (string) $value, 'format' => FORMAT_HTML, 'itemid' => $this->get_draftitemid()];
        }
        return $value;
    }

    /**
     * The value of a field's element, from the values of the embed.
     *
     * @param field_controller $field
     * @param array $values Values by short name.
     * @return mixed
     */
    protected function load_value(field_controller $field, array $values) {
        if (picture::is_picture($field)) {
            // A submitted file manager already has its draft area.
            $load = $this->get_draftitemid() && !$this->is_submitted();
            return $load ? picture_files::load($values[$field->get('shortname')] ?? '') : 0;
        }
        return $this->form_value($field, $this->make_data($field, $values));
    }

    /**
     * The value to keep in the embed for a picture.
     *
     * @param field_controller $field
     * @param mixed $value The submitted value: the draft area of its file manager.
     * @param array $original The values of the embed being edited, by short name.
     * @return string
     */
    protected function embed_picture(field_controller $field, $value, array $original): string {
        if ($this->is_unavailable_picture($field)) {
            // It wasn't in the form, so it stays as it was.
            $kept = $original[$field->get('shortname')] ?? '';
            return picture::get_url($kept) === '' ? '' : $kept;
        }
        return picture_files::save((int) $value, $this->get_draftitemid());
    }

    /**
     * The value to keep in the embed, from the value of a field's element.
     *
     * @param data_controller $data
     * @param mixed $value
     * @return mixed
     */
    protected static function embed_value(data_controller $data, $value) {
        if (is_array($value)) {
            $value = $value['text'] ?? '';
        }
        $value = value_formatter::normalise_value($data->datafield(), $value);
        // Null would mean the default value: an empty number is kept as empty.
        return $value ?? '';
    }

    /**
     * Loads the values of the embed into the form.
     */
    public function set_data_for_dynamic_submission(): void {
        $token = $this->get_token();
        $data = [
            'contextid' => $this->get_context_for_dynamic_submission()->id,
            'type' => $this->get_type()->get('idnumber'),
            'draftitemid' => $this->get_draftitemid(),
            'token' => $this->optional_param('token', '', PARAM_RAW),
        ];
        foreach ($this->get_fields() as $field) {
            $name = $this->make_data($field, [])->get_form_element_name();
            $data[$name] = $this->load_value($field, $token->fields);
        }
        foreach ($token->list as $rownum => $row) {
            foreach ($this->get_columns() as $column) {
                $name = self::list_element_name($this->make_data($column, []));
                $data[$name . "[$rownum]"] = $this->load_value($column, $row);
            }
        }
        $this->set_data($data);
    }

    /**
     * The submitted list, as rows of element values by column short name, without the removed rows.
     *
     * @param array $data Submitted data.
     * @return array[]
     */
    protected function get_submitted_rows(array $data): array {
        $deleted = $data[self::LIST_DELETE . '-hidden'] ?? [];
        $rows = [];
        $count = (int) ($data[self::LIST_REPEATS] ?? 0);
        for ($i = 0; $i < $count; $i++) {
            if (!empty($deleted[$i])) {
                continue;
            }
            $row = [];
            foreach ($this->get_columns() as $column) {
                $name = self::list_element_name($this->make_data($column, []));
                $row[$column->get('shortname')] = $data[$name][$i] ?? null;
            }
            $rows[$i] = $row;
        }
        return $rows;
    }

    /**
     * Validates the values, as the custom fields do.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        foreach ($this->get_fields() as $field) {
            $fielddata = $this->make_data($field, []);
            // Field types read their element without checking it is there.
            if (array_key_exists($fielddata->get_form_element_name(), $data)) {
                $errors = array_merge($errors, $fielddata->instance_form_validation($data, $files));
            }
        }
        foreach ($this->get_submitted_rows($data) as $rownum => $row) {
            foreach ($this->get_columns() as $column) {
                $columndata = $this->make_data($column, []);
                $cfname = $columndata->get_form_element_name();
                $columnerrors = $columndata->instance_form_validation(
                    [$cfname => $row[$column->get('shortname')]],
                    $files
                );
                foreach ($columnerrors as $error) {
                    $errors[self::list_element_name($columndata) . "[$rownum]"] = $error;
                }
            }
        }
        return $errors;
    }

    /**
     * Makes the embed from the submitted values.
     *
     * @return array The JSON of the embed (token), its name, and its rendering for the editor (html).
     */
    public function process_dynamic_submission(): array {
        $data = (array) $this->get_data();
        $original = $this->get_token();
        $fields = [];
        foreach ($this->get_fields() as $field) {
            $fielddata = $this->make_data($field, []);
            $name = $fielddata->get_form_element_name();
            if (picture::is_picture($field)) {
                $fields[$field->get('shortname')] = $this->embed_picture($field, $data[$name] ?? 0, $original->fields);
            } else if (array_key_exists($name, $data)) {
                $fields[$field->get('shortname')] = self::embed_value($fielddata, $data[$name]);
            }
        }
        $rows = [];
        foreach ($this->get_submitted_rows($data) as $rownum => $row) {
            $values = [];
            foreach ($this->get_columns() as $column) {
                $value = $row[$column->get('shortname')];
                if (picture::is_picture($column)) {
                    $values[$column->get('shortname')] = $this->embed_picture($column, $value, $original->list[$rownum] ?? []);
                } else if ($value !== null) {
                    $values[$column->get('shortname')] = self::embed_value($this->make_data($column, []), $value);
                }
            }
            $rows[] = $values;
        }

        $token = token::new_embed($this->get_type()->get('idnumber'), $fields, $rows);
        $context = $this->get_context_for_dynamic_submission();
        $coursecontext = $context->get_course_context(false);
        $result = embed::render($token, $context, $coursecontext ? (int) $coursecontext->instanceid : 0);
        return [
            'token' => $token->to_json(),
            'name' => helper::plain_text($result->name),
            'html' => helper::preview_html($result, $token),
        ];
    }
}
