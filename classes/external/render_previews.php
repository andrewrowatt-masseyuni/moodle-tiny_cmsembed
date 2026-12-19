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
use filter_cmsembed\local\embed;
use filter_cmsembed\local\token;
use filter_cmsembed\local\types;
use tiny_cmsembed\local\helper;

/**
 * Renders embeds for the editor, as the filter renders them on the page.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class render_previews extends external_api {
    /**
     * Describes the parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'contextid' => new external_value(PARAM_INT, 'The context of the editor'),
            'tokens' => new external_multiple_structure(
                new external_value(PARAM_RAW, 'The JSON of an embed'),
                'The embeds to render'
            ),
        ]);
    }

    /**
     * Renders the embeds.
     *
     * @param int $contextid
     * @param string[] $tokens
     * @return array
     */
    public static function execute(int $contextid, array $tokens): array {
        [
            'contextid' => $contextid,
            'tokens' => $tokens,
        ] = self::validate_parameters(self::execute_parameters(), ['contextid' => $contextid, 'tokens' => $tokens]);
        $context = \context::instance_by_id($contextid);
        self::validate_context($context);
        require_capability('tiny/cmsembed:use', $context);

        return array_map(fn(string $json) => self::render_preview($json, $context), $tokens);
    }

    /**
     * Renders one embed.
     *
     * @param string $json
     * @param \context $context
     * @return array
     */
    public static function render_preview(string $json, \context $context): array {
        $coursecontext = $context->get_course_context(false);
        $courseid = $coursecontext ? (int) $coursecontext->instanceid : 0;

        $token = token::from_json($json);
        $result = embed::render($token, $context, $courseid);
        $type = $token ? types::get_by_idnumber($token->type) : null;
        $cm = $result->cm;
        return [
            'status' => $result->status,
            'html' => helper::preview_html($result, $token),
            'typename' => $type ? helper::plain_text(format_string($type->get('name'))) : '',
            'name' => helper::plain_text($result->name),
            'reference' => $token && $token->is_reference(),
            'cmid' => $cm ? (int) $cm->id : 0,
            'hidden' => $cm && !$cm->visible,
        ];
    }

    /**
     * Describes the return value.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(self::preview_structure());
    }

    /**
     * Describes a rendered embed.
     *
     * @return external_single_structure
     */
    public static function preview_structure(): external_single_structure {
        return new external_single_structure([
            'status' => new external_value(PARAM_ALPHA, 'ok, or why the embed is not shown'),
            'html' => new external_value(PARAM_RAW, 'The embed, or a notice saying why it is not shown'),
            'typename' => new external_value(PARAM_TEXT, 'The name of its CMS type'),
            'name' => new external_value(PARAM_TEXT, 'The name of the embed'),
            'reference' => new external_value(PARAM_BOOL, 'Whether it is a reference to an activity'),
            'cmid' => new external_value(PARAM_INT, 'The course module id of the referenced activity, or 0'),
            'hidden' => new external_value(PARAM_BOOL, 'Whether the referenced activity is hidden from students'),
        ]);
    }
}
