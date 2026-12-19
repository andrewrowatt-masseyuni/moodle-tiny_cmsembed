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
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use filter_cmsembed\local\resolver;
use filter_cmsembed\local\types;
use tiny_cmsembed\local\helper;
use mod_cms\local\model\cms_types;

/**
 * Lists what can be embedded: the CMS types for new embeds, and the CMS activities of the course.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_choices extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context of the editor'),
        ]);
    }

    /**
     * Lists the CMS types and activities.
     *
     * @param int $contextid
     * @return array
     */
    public static function execute(int $contextid): array {
        global $OUTPUT;

        ['contextid' => $contextid] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid]);
        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('tiny/cmsembed:use', $context);

        $defaulticon = $OUTPUT->image_url('monologo', 'mod_cms')->out(false);
        $types = [];
        foreach (types::get_embeddable_types($context) as $type) {
            $icon = $type->get_type_icon();
            $types[] = [
                'idnumber' => $type->get('idnumber'),
                'name' => helper::plain_text(format_string($type->get('name'), true, ['context' => \context_system::instance()])),
                'description' => format_text(
                    $type->get('description'),
                    $type->get('descriptionformat'),
                    ['context' => \context_system::instance()]
                ),
                'iconurl' => $icon ? $icon->out(false) : $defaulticon,
                'hasicon' => (bool) $icon,
            ];
        }

        $activities = [];
        $coursecontext = $context->get_course_context(false);
        if ($coursecontext) {
            $courseid = (int) $coursecontext->instanceid;
            $modinfo = get_fast_modinfo($courseid);
            $course = $modinfo->get_course();
            $typeidnumbers = resolver::get_type_idnumbers($courseid);
            $typenames = [];
            foreach (cms_types::get_records() as $type) {
                $typenames[$type->get('idnumber')] = helper::plain_text(format_string($type->get('name')));
            }
            foreach ($modinfo->get_instances_of('cms') as $cm) {
                if (!$cm->uservisible) {
                    continue;
                }
                $typeidnumber = $typeidnumbers[$cm->instance] ?? '';
                $activities[] = [
                    'cmid' => $cm->id,
                    'name' => helper::plain_text($cm->get_formatted_name()),
                    'tokenname' => $cm->name,
                    'type' => $typeidnumber,
                    'typename' => $typenames[$typeidnumber] ?? '',
                    'iconurl' => $cm->get_icon_url()->out(false),
                    'section' => helper::plain_text(get_section_name($course, $cm->sectionnum)),
                    'hidden' => !$cm->visible,
                    'stealth' => $cm->visible && $cm->is_stealth(),
                ];
            }
        }

        return [
            'types' => $types,
            'activities' => $activities,
            'hascourse' => (bool) $coursecontext,
        ];
    }

    /**
     * Describes the return value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'types' => new external_multiple_structure(new external_single_structure([
                'idnumber' => new external_value(PARAM_TEXT, 'The idnumber of the type'),
                'name' => new external_value(PARAM_TEXT, 'The name of the type'),
                'description' => new external_value(PARAM_RAW, 'The description of the type, as HTML'),
                'iconurl' => new external_value(PARAM_URL, 'The icon of the type, or the CMS icon'),
                'hasicon' => new external_value(PARAM_BOOL, 'Whether the type has its own icon'),
            ]), 'The CMS types that can be added as new embeds'),
            'activities' => new external_multiple_structure(new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'The course module id'),
                'name' => new external_value(PARAM_TEXT, 'The name of the activity, formatted'),
                'tokenname' => new external_value(PARAM_TEXT, 'The name of the activity, as stored'),
                'type' => new external_value(PARAM_TEXT, 'The idnumber of its type'),
                'typename' => new external_value(PARAM_TEXT, 'The name of its type'),
                'iconurl' => new external_value(PARAM_URL, 'The icon of the activity'),
                'section' => new external_value(PARAM_TEXT, 'The name of its section'),
                'hidden' => new external_value(PARAM_BOOL, 'Whether it is hidden from students'),
                'stealth' => new external_value(PARAM_BOOL, 'Whether it is available but not shown on the course page'),
            ]), 'The CMS activities of the course that the user can see'),
            'hascourse' => new external_value(PARAM_BOOL, 'Whether the editor is in a course, so activities can be embedded'),
        ]);
    }
}
