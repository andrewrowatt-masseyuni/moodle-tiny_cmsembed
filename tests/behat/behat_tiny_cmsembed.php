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

/**
 * Steps for tiny_cmsembed.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../../../behat/behat_base.php');
require_once(__DIR__ . '/../../../../tests/behat/editor_tiny_helpers.php');
require_once(__DIR__ . '/../../../../../../../filter/cmsembed/tests/fixtures/test_type.php');

/**
 * Steps for tiny_cmsembed.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_tiny_cmsembed extends behat_base {
    use editor_tiny_helpers;
    use filter_cmsembed_test_type;

    /**
     * Creates the CMS type used to test embeds: "Test dashboard", with fields Title, Body, Choice, Due and Count, and
     * a list with columns Label, Note and Kind.
     *
     * @Given /^the CMS embed test type exists$/
     */
    public function the_cms_embed_test_type_exists(): void {
        $this->create_test_type();
    }

    /**
     * Creates an activity of the test type in a course, with the test values (its title is: Essay one & "more").
     *
     * @Given /^a CMS embed test activity exists in course "(?P<shortname_string>(?:[^"]|\\")*)"$/
     * @param string $shortname
     */
    public function a_cms_embed_test_activity_exists_in_course(string $shortname): void {
        global $DB;
        $courseid = $DB->get_field('course', 'id', ['shortname' => $shortname], MUST_EXIST);
        $type = \filter_cmsembed\local\types::get_by_idnumber('testdashboard');
        $this->create_test_activity($type, $courseid);
    }

    /**
     * Scrolls a TinyMCE editor into the middle of the window.
     *
     * A click on an element in the editor's iframe only reaches it when the editor is in view: the driver scrolls the
     * iframe to the element, but not the page to the iframe.
     *
     * @When /^I scroll the "(?P<editorlocator_string>(?:[^"]|\\")*)" TinyMCE editor into view$/
     * @param string $editorlocator
     */
    public function i_scroll_the_tinymce_editor_into_view(string $editorlocator): void {
        $this->require_tiny_tags();
        $editorid = $this->get_textarea_for_locator($editorlocator)->getAttribute('id');
        $this->evaluate_javascript_for_editor($editorid, <<<EOF
            instance.getContainer().scrollIntoView({block: 'center'});
            resolve(true);
            EOF);
    }
}
