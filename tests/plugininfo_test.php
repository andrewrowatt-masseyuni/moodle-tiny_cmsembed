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

namespace tiny_cmsembed;

/**
 * Tests for when the plugin is offered in the editor.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \tiny_cmsembed\plugininfo
 */
final class plugininfo_test extends \advanced_testcase {
    /**
     * The plugin is offered to teachers once the filter, which is off when it is installed, is turned on.
     */
    public function test_is_enabled(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $context = \context_course::instance($course->id);
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $this->setUser($teacher);
        $this->assertFalse(plugininfo::is_enabled($context, [], []));

        filter_set_global_state('cmsembed', TEXTFILTER_ON);
        // Core keeps the filters that are on for the length of a request.
        \cache::make_from_params(\cache_store::MODE_REQUEST, 'core_filter', 'global_filters')->purge();
        $this->assertTrue(plugininfo::is_enabled($context, [], []));

        $this->setUser($student);
        $this->assertFalse(plugininfo::is_enabled($context, [], []));
    }
}
