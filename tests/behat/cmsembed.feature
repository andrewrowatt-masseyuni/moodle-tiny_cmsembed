@editor @editor_tiny @tiny @tiny_cmsembed @filter_cmsembed
Feature: Add CMS content in the TinyMCE editor
  To show CMS content types in labels, pages and books
  As a teacher
  I need to add and edit CMS content in the editor

  Background:
    Given the following "courses" exist:
      | shortname | fullname |
      | C1        | Course 1 |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Teacher   | 1        |
      | student1 | Student   | 1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
    And the "cmsembed" filter is "on"
    And the CMS embed test type exists
    And the following "activities" exist:
      | activity | name      | course | content           | contentformat |
      | page     | PageName1 | C1     | <p>Page start</p> | 1             |

  @javascript
  Scenario: A teacher adds new CMS content, edits it and moves it, and students see it
    Given I am on the PageName1 "page activity editing" page logged in as teacher1
    When I click on the "CMS content" button for the "Page content" TinyMCE editor
    And I click on "Test dashboard" "button" in the "Add CMS content" "dialogue"
    And I set the field "Title" in the "Add Test dashboard" "dialogue" to "Week 1 essay"
    And I set the field "Choice" in the "Add Test dashboard" "dialogue" to "Gamma"
    And I set the field "id_cmsembedlist_label_0" in the "Add Test dashboard" "dialogue" to "First row"
    And I click on "Save changes" "button" in the "Add Test dashboard" "dialogue"
    And I switch to the "Page content" TinyMCE editor iframe
    Then I should see "Week 1 essay" in the ".cmsembed-editor-preview" "css_element"
    And I should see "Test dashboard" in the ".cmsembed-editor-bar" "css_element"
    And "Page start" "text" should appear before "Week 1 essay" "text"
    And I click on "Move up" "button" in the ".cmsembed-editor-bar" "css_element"
    And "Week 1 essay" "text" should appear before "Page start" "text"
    And I click on "Edit" "button" in the ".cmsembed-editor-bar" "css_element"
    And I switch to the main frame
    And the field "Title" in the "Edit Test dashboard" "dialogue" matches value "Week 1 essay"
    And I set the field "Title" in the "Edit Test dashboard" "dialogue" to "Week 2 essay"
    And I click on "Save changes" "button" in the "Edit Test dashboard" "dialogue"
    And I switch to the "Page content" TinyMCE editor iframe
    And I should see "Week 2 essay" in the ".cmsembed-editor-preview" "css_element"
    And I switch to the main frame
    And I press "Save and display"
    And I should see "Week 2 essay"
    And I should see "Gamma"
    And I should see "First row"
    And I should not see "cmsembed:"
    And "Week 2 essay" "text" should appear before "Page start" "text"
    And I log out
    And I am on the PageName1 "page activity" page logged in as student1
    And I should see "Week 2 essay"
    And I should see "First row"

  @javascript
  Scenario: A teacher adds an existing CMS activity, and removes CMS content
    Given a CMS embed test activity exists in course "C1"
    And I am on the PageName1 "page activity editing" page logged in as teacher1
    When I click on the "CMS content" button for the "Page content" TinyMCE editor
    And I click on "[data-cmsembed-choice='existing']" "css_element" in the "Add CMS content" "dialogue"
    And I switch to the "Page content" TinyMCE editor iframe
    Then I should see "Row B" in the ".cmsembed-editor-preview" "css_element"
    And I should see "Activity" in the ".cmsembed-editor-bar" "css_element"
    And I switch to the main frame
    And I press "Save and display"
    And I should see "Row B"
    And I should see "Gamma"
    And I am on the PageName1 "page activity editing" page
    And I scroll the "Page content" TinyMCE editor into view
    And I switch to the "Page content" TinyMCE editor iframe
    And I should see "Row B" in the ".cmsembed-editor-preview" "css_element"
    # Selecting the embed first leaves a copy of it out of view until the selection moves.
    And I click on ".cmsembed-editor-preview" "css_element"
    And I click on "Remove" "button" in the ".cmsembed-editor-bar" "css_element"
    And ".cmsembed" "css_element" should not exist
    And I switch to the main frame
    And I press "Save and display"
    And I should see "Page start"
    And I should not see "Row B"

  @javascript
  Scenario: A teacher inserts space above and below CMS content, and types in it
    Given a CMS embed test activity exists in course "C1"
    And I am on the PageName1 "page activity editing" page logged in as teacher1
    When I click on the "CMS content" button for the "Page content" TinyMCE editor
    And I click on "[data-cmsembed-choice='existing']" "css_element" in the "Add CMS content" "dialogue"
    And I scroll the "Page content" TinyMCE editor into view
    And I switch to the "Page content" TinyMCE editor iframe
    And I should see "Row B" in the ".cmsembed-editor-preview" "css_element"
    # With the buttons of its bar, once it starts the text.
    And I click on "Move up" "button" in the ".cmsembed-editor-bar" "css_element"
    And the "disabled" attribute of ".cmsembed-editor-up" "css_element" should be set
    And I click on "Insert space above" "button" in the ".cmsembed-editor-bar" "css_element"
    And the "disabled" attribute of ".cmsembed-editor-up" "css_element" should not be set
    And I type "Bar above"
    And I click on "Insert space below" "button" in the ".cmsembed-editor-bar" "css_element"
    And I type "Bar below"
    Then "Bar above" "text" should appear before "Row B" "text"
    And "Row B" "text" should appear before "Bar below" "text"
    And "Bar below" "text" should appear before "Page start" "text"
    # With the toolbar shown when it is selected.
    And I click on ".cmsembed-editor-preview" "css_element"
    And I switch to the main frame
    And I click on "Insert space above" "button" in the ".tox-pop" "css_element"
    And I switch to the "Page content" TinyMCE editor iframe
    And I type "Toolbar above"
    And I click on ".cmsembed-editor-preview" "css_element"
    And I switch to the main frame
    And I click on "Insert space below" "button" in the ".tox-pop" "css_element"
    And I switch to the "Page content" TinyMCE editor iframe
    And I type "Toolbar below"
    And I switch to the main frame
    And I press "Save and display"
    And "Bar above" "text" should appear before "Toolbar above" "text"
    And "Toolbar above" "text" should appear before "Row B" "text"
    And "Row B" "text" should appear before "Toolbar below" "text"
    And "Toolbar below" "text" should appear before "Bar below" "text"
    And "Bar below" "text" should appear before "Page start" "text"

  @javascript
  Scenario: CMS content whose data was removed, as in a forum post, is ordinary text in the editor
    Given the following "activities" exist:
      | activity | name      | course | content                                                               | contentformat |
      | page     | PageName2 | C1     | <div class="cmsembed"><span class="nolink">Teaching team</span></div> | 1             |
    When I am on the PageName2 "page activity editing" page logged in as teacher1
    And I switch to the "Page content" TinyMCE editor iframe
    Then I should see "Teaching team"
    And ".cmsembed-editor-bar" "css_element" should not exist
    And I switch to the main frame
    And I press "Save and display"
    And I should see "Teaching team"
