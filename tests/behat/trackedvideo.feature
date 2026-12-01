@mod @mod_trackedvideo
Feature: Show an embedded video, record time on the page and report it
  In order to see who has spent the required time on a recording
  As a teacher
  I need learners' page time recorded, completed and reported

  Background:
    Given the following config values are set as admin:
      | allowedhosts | www.youtube-nocookie.com | mod_trackedvideo |
    And the following "courses" exist:
      | fullname | shortname | enablecompletion |
      | Course 1 | C1        | 1                |
    And the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | Terry     | Teacher  |
      | student1 | Sam       | Student  |
      | student2 | Zoe       | Zero     |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | C1     | editingteacher |
      | student1 | C1     | student        |
      | student2 | C1     | student        |

  Scenario: A teacher pastes embed code, gets useful errors, previews it and saves
    Given I log in as "teacher1"
    When I add a "trackedvideo" activity to course "Course 1" section "1" and I fill the form with:
      | Name                            | Week 3 lecture            |
      | Video embed code                | <script>alert(1)</script> |
      | Required viewing time (minutes) | 45                        |
    Then I should see "No iframe was found in the embed code."
    And I set the field "Video embed code" to "<iframe src='https://evil.example/v'></iframe>"
    And I press "Save and display"
    And I should see "Videos from evil.example are not allowed on this site."
    And I set the field "Video embed code" to "<div><iframe src='https://www.youtube-nocookie.com/embed/abc123' title='Week 3 recording' onload='alert(1)'></iframe></div><script>alert(2)</script>"
    And I press "Preview video"
    And "iframe[src='https://www.youtube-nocookie.com/embed/abc123'][title='Week 3 recording']" "css_element" should exist
    And "iframe[onload]" "css_element" should not exist
    And I should see "Other code in the embed code (2 element(s)"
    And I press "Save and display"
    And "iframe[src='https://www.youtube-nocookie.com/embed/abc123'][title='Week 3 recording']" "css_element" should exist
    And I should see "Viewing time: 0 of 45 minutes"

  Scenario: A video from a host that is no longer allowed is not shown
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 3 video | C1     | tv1      | 45              |
    And the following config values are set as admin:
      | allowedhosts | player.vimeo.com | mod_trackedvideo |
    When I am on the "Week 3 video" "trackedvideo activity" page logged in as "student1"
    Then I should see "Videos from www.youtube-nocookie.com are not allowed on this site."
    And "iframe" "css_element" should not exist

  @javascript
  Scenario: Page time accumulates to completion, survives a return visit and shows in the report
    Given the following "activities" exist:
      | activity     | name       | course | idnumber | requiredminutes | completion | completionrequiredtime |
      | trackedvideo | Short clip | C1     | tv2      | 1               | 2          | 1                      |
    When I am on the "Short clip" "trackedvideo activity" page logged in as "student1"
    Then I should see "Viewing time: 0 of 1 minutes"
    And I should see "Incomplete" in the "[data-region='status']" "css_element"
    And I should see "This activity records how long you have this page open"
    And I wait "80" seconds
    And I should see "Viewing time: 1 of 1 minutes"
    And I should see "Complete" in the "[data-region='status']" "css_element"
    And I should not see "Incomplete" in the "[data-region='status']" "css_element"
    And I am on "Course 1" course homepage
    And I am on the "Short clip" "trackedvideo activity" page
    And I should see "Viewing time: 1 of 1 minutes"
    And I should see "Complete" in the "[data-region='status']" "css_element"
    And I am on the "Short clip" "trackedvideo activity" page logged in as "teacher1"
    And I navigate to "Viewing report" in current page administration
    And I should see "Viewing time (page time) is the time each learner has had this activity page open"
    And I should see "Sam Student"
    And I should see "Zoe Zero"
    And "Download" "button" should exist
    And I set the field "Completion status" to "Complete"
    And I should see "Sam Student"
    And I should not see "Zoe Zero"

  @javascript @accessibility
  Scenario: The activity page meets accessibility standards
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 4 video | C1     | tv3      | 45              |
    When I am on the "Week 4 video" "trackedvideo activity" page logged in as "student1"
    Then the page should meet accessibility standards
