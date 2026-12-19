# CMS content for TinyMCE (tiny_cmsembed)

Adds and edits mod_cms content, such as an *Assignment dashboard*, inside a
TinyMCE text: a Label, a Page, a Book chapter or any other text in a course
that Moodle filters but doesn't clean. In a forum post, for example, only the
content's name is shown. The content is shown on the page by the filter *CMS
embeds* (`filter_cmsembed`); see its README for how embeds are stored and shown,
and where they work.
mod_cms itself is not changed.

Requires Moodle 4.5, mod_cms 2024090322 and filter_cmsembed.

## Adding content

The **CMS content** button (in the toolbar's content group, and in the
*Insert* menu) opens a chooser with two sections:

- **Add new** lists the CMS types that can keep their content in the text
  (visible types; all types for users with `mod/cms:seeall`). Choosing one
  opens a form with the type's fields and list rows. The content is saved
  in the text.
- **Add existing** lists the course's CMS activities the user can see, with
  chips for hidden and stealth ones. Choosing one adds a reference to it.
  It's empty outside a course.

The embed goes after the block the cursor is in, or replaces it if that
block is an empty paragraph.

## In the editor

Each embed is a block that can't be typed into. It shows:

- a bar with the type, the name (and an *Activity* chip for a reference),
  and buttons to **Move up**, **Move down**, **Insert space above**, **Insert
  space below**, **Edit** and **Remove**. Moving swaps the block with the block
  before or after it, as the C4L plugin's move does. Inserting space adds an
  empty paragraph on that side of the embed and puts the cursor in it, as the
  C4L plugin does for accordions: use it to type before an embed that starts the
  text, or between two embeds;
- a live preview, rendered by the server as the filter renders it on the
  page.

Selecting an embed (click it, or move to it with the keyboard) also shows a
toolbar with the same buttons. Double-click an embed to edit it.

The bar and preview are never saved: the text holds only the embed's block,
with its JSON in an attribute and its name as text. The editor's word count still includes their text (but not a
preview's style sheets, which are moved into the editor's head).

- **Edit** on content kept in the text opens the form again. Saving updates
  the embed in one undo step.
- **Edit** on a reference opens the activity's settings in a new tab. When
  you come back to the editor's tab, the previews of references are
  refreshed.

Images in rich-text fields are uploaded to the host text's draft area, so
they are saved and backed up with the text. A text with no file area, such
as a section name, can't take images.

Picture fields (`customfield_picture`) have a file manager in the form, with a
draft area of its own that nothing saves. When the form is submitted, the
picture is copied to the host text's draft area, and it is copied back when the
embed is edited (`local\picture_files`). In a text with no file area the form
says that pictures can't be changed, and keeps those the embed has.

Until the text is saved, those images are draft files. `format_text()`
changes links to draft files into `brokenfile.php#` links, so that none
show on a page before their text is saved. Previews change the links back
for the user's own draft area (`helper::preview_html()`), which only that
user can read. On the page, the saved text links to its own files.

## Permissions

The button shows only if the filter is turned on (it is off when it is
installed: see its README) and the user has
`tiny/cmsembed:use` in the editor's context. By default editing teachers and
managers have it, as with `moodle/course:manageactivities`. The web services
check the same capability.

## Tests

```
vendor/bin/phpunit --test-suffix=_test.php lib/editor/tiny/plugins/cmsembed/tests
vendor/bin/behat --config <behat.yml> --tags=@tiny_cmsembed
```

The Behat context adds `I scroll the "<editor>" TinyMCE editor into view`. A
click in the editor's iframe reaches its target only when the editor is on
screen, because the driver scrolls the iframe to the element but not the
page to the iframe. Without it the click goes nowhere and the step passes
anyway.
