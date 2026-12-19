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

namespace tiny_cmsembed\local;

use filter_cmsembed\local\embed;
use filter_cmsembed\local\token;

/**
 * Helpers for tiny_cmsembed.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class helper {
    /**
     * The HTML that previews an embed in the editor: the embed, or a notice saying why it isn't shown.
     *
     * In the editor, images in the embed's rich-text values are still in the user's draft area. format_text() turns
     * links to draft files into broken ones, so that none show on a page before the text is saved. Here they are the
     * user's own, so they are linked again. Once the text is saved they are links to the text's own files.
     *
     * @param \stdClass $result As \filter_cmsembed\local\embed::render() returns it.
     * @param token|null $token The embed.
     * @return string
     */
    public static function preview_html(\stdClass $result, ?token $token): string {
        global $CFG, $USER;
        if ($result->status !== embed::STATUS_OK) {
            return embed::render_notice($result, $token);
        }
        $draft = '/' . \context_user::instance($USER->id)->id . '/user/draft/';
        return str_replace(
            '"' . $CFG->wwwroot . '/brokenfile.php#' . $draft,
            '"' . $CFG->wwwroot . '/draftfile.php' . $draft,
            $result->html
        );
    }

    /**
     * Plain text from formatted text, such as a name from format_string().
     *
     * The editor shows it as text, and templates escape it, so it must not be HTML.
     *
     * @param string $formatted
     * @return string
     */
    public static function plain_text(string $formatted): string {
        return trim(html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
