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

use filter_cmsembed\local\picture;

/**
 * Moves the files of picture fields between the form and the text that the embed is in.
 *
 * The file manager of a picture field has a draft area of its own, which nothing saves. The file is copied from there to
 * the draft area of the editor, which is saved with the text. To edit the embed it is copied the other way.
 *
 * @package    tiny_cmsembed
 * @copyright  2026 Andrew Rowatt <A.J.Rowatt@massey.ac.nz>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class picture_files {
    /**
     * Copies the picture of an embed to a new draft area, for a file manager.
     *
     * @param mixed $value The value in the embed.
     * @return int The item id of the draft area, or 0 if there is no picture: the file manager then makes its own.
     */
    public static function load($value): int {
        $file = self::find_draft_file(picture::get_url($value));
        if (!$file) {
            return 0;
        }
        $itemid = file_get_unused_draft_itemid();
        self::copy_to_draft($file, $itemid);
        return $itemid;
    }

    /**
     * Copies the picture in a file manager to the draft area of the editor.
     *
     * @param int $itemid The draft area of the file manager.
     * @param int $editoritemid The draft area of the editor.
     * @return string The value for the embed, or an empty string if there is no picture.
     */
    public static function save(int $itemid, int $editoritemid): string {
        global $USER;
        if (!$itemid || !$editoritemid) {
            return '';
        }
        $contextid = \context_user::instance($USER->id)->id;
        $files = get_file_storage()->get_area_files($contextid, 'user', 'draft', $itemid, 'id', false);
        if (!$files) {
            return '';
        }
        $file = self::copy_to_draft(reset($files), $editoritemid);
        return picture::make_value(
            \moodle_url::make_draftfile_url($editoritemid, $file->get_filepath(), $file->get_filename())
        );
    }

    /**
     * Copies a file to a draft area of the user, with another name if a different file there has its name.
     *
     * @param \stored_file $file
     * @param int $itemid
     * @return \stored_file The file in the draft area.
     */
    protected static function copy_to_draft(\stored_file $file, int $itemid): \stored_file {
        global $USER;
        $fs = get_file_storage();
        $area = [\context_user::instance($USER->id)->id, 'user', 'draft', $itemid, '/'];
        $existing = $fs->get_file(...[...$area, $file->get_filename()]);
        if ($existing && $existing->get_contenthash() === $file->get_contenthash()) {
            return $existing;
        }
        return $fs->create_file_from_storedfile([
            'contextid' => $area[0],
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $fs->get_unused_filename(...[...$area, $file->get_filename()]),
        ], $file);
    }

    /**
     * The file that a link to a draft file of the user is to.
     *
     * @param string $url
     * @return \stored_file|null Null if it is another link, or the file is gone.
     */
    protected static function find_draft_file(string $url): ?\stored_file {
        global $CFG, $USER;
        // The path is a parameter on sites without slash arguments.
        $path = rawurldecode(str_replace('/draftfile.php?file=', '/draftfile.php', $url));
        $contextid = \context_user::instance($USER->id)->id;
        $prefix = "$CFG->wwwroot/draftfile.php/$contextid/user/draft/";
        if (!str_starts_with($path, $prefix)) {
            return null;
        }
        [$itemid, $filename] = explode('/', substr($path, strlen($prefix)), 2) + [1 => ''];
        $file = get_file_storage()->get_file($contextid, 'user', 'draft', (int) $itemid, '/', $filename);
        return $file && !$file->is_directory() ? $file : null;
    }
}
