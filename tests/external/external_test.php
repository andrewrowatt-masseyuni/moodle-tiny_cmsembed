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

namespace tiny_cmsembed\external;

use core_external\external_api;
use filter_cmsembed\local\token;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/filter/cmsembed/tests/fixtures/test_type.php');
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * Tests for the web services of tiny_cmsembed.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cmsembed\external\get_choices
 * @covers     \tiny_cmsembed\external\render_previews
 * @covers     \tiny_cmsembed\local\helper
 */
final class external_test extends \externallib_advanced_testcase {
    use \filter_cmsembed_test_type;

    /**
     * Teachers get the embeddable types and the activities they can see.
     */
    public function test_get_choices(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $this->create_test_type('withroles', 'fields,roles');
        $visible = $this->create_test_activity($type, $course->id);
        $hidden = $this->create_test_activity($type, $course->id, ['visible' => 0]);
        $label = $this->getDataGenerator()->create_module('label', ['course' => $course->id]);

        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));
        $result = external_api::clean_returnvalue(
            get_choices::execute_returns(),
            get_choices::execute(\context_module::instance($label->cmid)->id)
        );

        $this->assertTrue($result['hascourse']);
        $this->assertSame(['testdashboard'], array_column($result['types'], 'idnumber'));
        $this->assertEqualsCanonicalizing(
            [$visible->coursemodule, $hidden->coursemodule],
            array_column($result['activities'], 'cmid')
        );
        $activities = array_column($result['activities'], null, 'cmid');
        $this->assertTrue($activities[$hidden->coursemodule]['hidden']);
        $this->assertFalse($activities[$visible->coursemodule]['hidden']);
        $this->assertSame('testdashboard', $activities[$visible->coursemodule]['type']);
        $this->assertSame('Test dashboard', $activities[$visible->coursemodule]['typename']);
    }

    /**
     * Outside a course there are no activities.
     */
    public function test_get_choices_outside_course(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->create_test_type();
        $result = get_choices::execute(\context_system::instance()->id);
        $this->assertFalse($result['hascourse']);
        $this->assertSame([], $result['activities']);
        $this->assertCount(1, $result['types']);
    }

    /**
     * Students can't use the services.
     */
    public function test_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));
        $contextid = \context_course::instance($course->id)->id;

        $this->expectException(\required_capability_exception::class);
        get_choices::execute($contextid);
    }

    /**
     * Students can't render previews.
     */
    public function test_render_previews_capability(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'student'));

        $this->expectException(\required_capability_exception::class);
        render_previews::execute(\context_course::instance($course->id)->id, []);
    }

    /**
     * Previews are rendered as the filter renders them, with a notice when they can't be shown.
     */
    public function test_render_previews(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $activity = $this->create_test_activity($type, $course->id, ['visible' => 0]);
        $name = get_fast_modinfo($course)->get_cm($activity->coursemodule)->name;
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $tokens = [
            $this->create_test_token($type)->to_json(),
            token::reference($activity->coursemodule, 'testdashboard', $name)->to_json(),
            '{"v":1,"type":"missingtype","fields":{}}',
            'not json',
        ];
        $result = external_api::clean_returnvalue(
            render_previews::execute_returns(),
            render_previews::execute(\context_course::instance($course->id)->id, $tokens)
        );

        $this->assertSame(['ok', 'ok', 'unknowntype', 'invalid'], array_column($result, 'status'));
        $this->assertStringContainsString('class="testdashboard"', $result[0]['html']);
        $this->assertSame('Essay one & "more"', $result[0]['name']);
        $this->assertSame('Test dashboard', $result[0]['typename']);
        $this->assertFalse($result[0]['reference']);
        $this->assertTrue($result[1]['reference']);
        $this->assertEquals($activity->coursemodule, $result[1]['cmid']);
        $this->assertTrue($result[1]['hidden']);
        $this->assertStringContainsString('filter-cmsembed-notice', $result[2]['html']);
    }

    /**
     * Images in the user's draft area show in previews, as they do in the editor. Those in others' don't.
     */
    public function test_render_previews_draft_images(): void {
        global $CFG;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $type = $this->create_test_type();
        $other = $this->getDataGenerator()->create_user();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->setUser($teacher);

        $mine = $CFG->wwwroot . '/draftfile.php/' . \context_user::instance($teacher->id)->id . '/user/draft/123/photo.jpg';
        $theirs = $CFG->wwwroot . '/draftfile.php/' . \context_user::instance($other->id)->id . '/user/draft/456/photo.jpg';
        [$fields, $rows] = $this->get_test_values();
        $fields['body'] = '<p><img src="' . $mine . '" alt="Mine"><img src="' . $theirs . '" alt="Theirs"></p>';
        $json = token::new_embed('testdashboard', $fields, $rows)->to_json();

        $result = external_api::clean_returnvalue(
            render_previews::execute_returns(),
            render_previews::execute(\context_course::instance($course->id)->id, [$json])
        );

        $this->assertStringContainsString('src="' . $mine . '"', $result[0]['html']);
        $this->assertStringNotContainsString('src="' . $theirs . '"', $result[0]['html']);
        $this->assertStringContainsString('/brokenfile.php#/' . \context_user::instance($other->id)->id, $result[0]['html']);
    }
}
