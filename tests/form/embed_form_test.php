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

use filter_cmsembed\local\token;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/filter/cmsembed/tests/fixtures/test_type.php');

/**
 * Tests for the form of new embeds.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cmsembed\form\embed_form
 */
final class embed_form_test extends \advanced_testcase {
    use \filter_cmsembed_test_type;

    /**
     * Submits the form.
     *
     * @param array $data Submitted data, with the arguments.
     * @return embed_form
     */
    protected function submit(array $data): embed_form {
        // The session key is checked in the request, as in mock_ajax_submit().
        $_POST = ['sesskey' => sesskey()];
        $form = new embed_form(null, null, 'post', '', [], true, embed_form::mock_generate_submit_keys($data), true);
        $form->set_data_for_dynamic_submission();
        return $form;
    }

    /**
     * The values submitted are kept in the embed as they would be stored for an activity.
     */
    public function test_new_embed(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->create_test_type();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $context = \context_course::instance($course->id);
        $draftitemid = file_get_unused_draft_itemid();

        $form = $this->submit([
            'contextid' => $context->id,
            'type' => 'testdashboard',
            'draftitemid' => $draftitemid,
            'token' => '',
            'customfield_title' => 'My title',
            'customfield_body_editor' => ['text' => '<p>Body</p>', 'format' => FORMAT_HTML, 'itemid' => $draftitemid],
            'customfield_choice' => 2,
            'customfield_due' => ['enabled' => 1, 'day' => 14, 'month' => 3, 'year' => 2026],
            'customfield_count' => '',
            'cmsembedlist_repeats' => 3,
            'cmsembedlist_label' => ['First', 'Removed', 'Third'],
            'cmsembedlist_note_editor' => [
                ['text' => '<p>One</p>', 'format' => FORMAT_HTML, 'itemid' => $draftitemid],
                ['text' => '', 'format' => FORMAT_HTML, 'itemid' => $draftitemid],
                ['text' => '<p>Three</p>', 'format' => FORMAT_HTML, 'itemid' => $draftitemid],
            ],
            'cmsembedlist_kind' => [1, 1, 2],
            'cmsembedlist_delete-hidden' => [1 => 1],
        ]);
        $this->assertTrue($form->is_validated());
        $result = $form->process_dynamic_submission();

        $token = token::from_json($result['token']);
        $this->assertSame('testdashboard', $token->type);
        $this->assertSame('My title', $token->fields['title']);
        $this->assertSame('<p>Body</p>', $token->fields['body']);
        $this->assertSame(2, $token->fields['choice']);
        $this->assertSame(make_timestamp(2026, 3, 14), $token->fields['due']);
        $this->assertSame('', $token->fields['count']);
        $this->assertSame([
            ['label' => 'First', 'note' => '<p>One</p>', 'kind' => 1],
            ['label' => 'Third', 'note' => '<p>Three</p>', 'kind' => 2],
        ], $token->list);
        $this->assertSame('My title', $result['name']);
        $this->assertStringContainsString('<p class="choice">Beta</p>', $result['html']);
        $this->assertStringContainsString('<p class="count"></p>', $result['html']);
    }

    /**
     * Editing an embed loads its values, which are saved again as they were.
     */
    public function test_edit_round_trip(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $original = $this->create_test_token($type);

        $args = [
            'contextid' => \context_course::instance($course->id)->id,
            'type' => 'testdashboard',
            'draftitemid' => 0,
            'token' => $original->to_json(),
        ];
        $form = new embed_form(null, null, 'post', '', [], true, $args, true);
        $form->set_data_for_dynamic_submission();
        // The values the form shows.
        $mform = (fn() => $this->_form)->call($form);
        $shown = $mform->exportValues();
        $this->assertSame('Essay one & "more"', $shown['customfield_title']);
        $this->assertEquals(3, $shown['customfield_choice']);
        $this->assertSame($original->fields['body'], $shown['customfield_body_editor']['text']);
        $this->assertEquals($original->fields['due'], $shown['customfield_due']);
        $this->assertEquals(42, $shown['customfield_count']);
        $this->assertEquals(2, $shown['cmsembedlist_repeats']);
        $this->assertSame(['Row A', 'Row B'], $shown['cmsembedlist_label']);
        $this->assertSame('<p>Note <em>B</em></p>', $shown['cmsembedlist_note_editor'][1]['text']);
        $this->assertEquals([1, 2], $shown['cmsembedlist_kind']);

        // Submitted as they are, they give the same embed.
        $date = usergetdate($original->fields['due']);
        $submitted = array_merge($args, $shown, [
            'customfield_due' => ['enabled' => 1, 'day' => $date['mday'], 'month' => $date['mon'], 'year' => $date['year']],
        ]);
        $form = $this->submit($submitted);
        $this->assertTrue($form->is_validated());
        $token = token::from_json($form->process_dynamic_submission()['token']);
        $this->assertSame($original->fields['title'], $token->fields['title']);
        $this->assertSame($original->fields['body'], $token->fields['body']);
        $this->assertSame($original->fields['choice'], $token->fields['choice']);
        $this->assertSame($original->fields['due'], $token->fields['due']);
        $this->assertEquals($original->fields['count'], $token->fields['count']);
        $this->assertSame($original->list, $token->list);
    }

    /**
     * Required values are checked.
     */
    public function test_validation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $fields = \mod_cms\customfield\cmsfield_handler::create($type->get('id'))->get_fields();
        $choice = array_values(array_filter($fields, fn($field) => $field->get('shortname') === 'choice'))[0];
        $choice->set('configdata', json_encode(['required' => 1] + $choice->get('configdata')));
        $choice->save();

        $form = $this->submit([
            'contextid' => \context_course::instance($course->id)->id,
            'type' => 'testdashboard',
            'draftitemid' => 0,
            'token' => '',
            'customfield_choice' => 0,
        ]);
        $this->assertFalse($form->is_validated());
    }

    /**
     * The descriptions of the fields and of the list's columns are shown in the form.
     */
    public function test_descriptions(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $handlers = [
            \mod_cms\customfield\cmsfield_handler::create($type->get('id')),
            \mod_cms\customfield\cmsuserlist_handler::create($type->get('id')),
        ];
        foreach ($handlers as $handler) {
            foreach ($handler->get_fields() as $field) {
                $shortname = $field->get('shortname');
                $field->set('description', $shortname === 'title' ? '' : "<p>About <em>$shortname</em></p>");
                $field->set('descriptionformat', FORMAT_HTML);
                $field->save();
            }
        }

        $args = [
            'contextid' => \context_course::instance($course->id)->id,
            'type' => 'testdashboard',
            'draftitemid' => 0,
            'token' => '',
        ];
        $form = new embed_form(null, null, 'post', '', [], true, $args, true);
        $form->set_data_for_dynamic_submission();
        $mform = (fn() => $this->_form)->call($form);

        // In the label, under the name, in each row of the list too.
        $names = [
            'body' => 'customfield_body_editor',
            'choice' => 'customfield_choice',
            'count' => 'customfield_count',
            'label' => 'cmsembedlist_label[0]',
            'note' => 'cmsembedlist_note_editor[1]',
            'kind' => 'cmsembedlist_kind[1]',
        ];
        foreach ($names as $shortname => $name) {
            $label = $mform->getElement($name)->getLabel();
            $this->assertStringStartsWith(ucfirst($shortname) . '<span class="tiny-cmsembed-field-desc', $label);
            $this->assertStringContainsString("<p>About <em>$shortname</em></p>", $label);
            $this->assertFalse($mform->elementExists($name . '_static'));
        }
        $this->assertSame('Title', $mform->getElement('customfield_title')->getLabel());
        // A date has it in a row below.
        $this->assertSame('Due', $mform->getElement('customfield_due')->getLabel());
        $this->assertStringContainsString(
            '<p>About <em>due</em></p>',
            $mform->getElement('customfield_due_static')->toHtml()
        );
        $this->assertStringNotContainsString('&lt;span', $form->render());
    }

    /**
     * Types that need an activity can't be used.
     */
    public function test_unsupported_type(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->create_test_type('withroles', 'fields,roles');

        $this->expectException(\moodle_exception::class);
        $this->submit([
            'contextid' => \context_course::instance($course->id)->id,
            'type' => 'withroles',
        ]);
    }
}
