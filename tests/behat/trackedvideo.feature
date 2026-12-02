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
      | Video link or embed code        | <script>alert(1)</script> |
      | Recording duration (minutes)    | 60                        |
      | Required viewing time (minutes) | 45                        |
    Then I should see "No iframe was found in the embed code."
    And I set the field "Video link or embed code" to "<iframe src='https://evil.example/v'></iframe>"
    And I press "Save and display"
    And I should see "Videos from evil.example are not allowed on this site."
    And I set the field "Video link or embed code" to "<div><iframe src='https://www.youtube-nocookie.com/embed/abc123' title='Week 3 recording' onload='alert(1)'></iframe></div><script>alert(2)</script>"
    And I press "Preview video"
    And "iframe[src^='https://www.youtube-nocookie.com/embed/abc123?enablejsapi=1'][title='Week 3 recording']" "css_element" should exist
    And "iframe[onload]" "css_element" should not exist
    And I should see "Other code in the embed code (2 element(s)"
    And I set the field "Required viewing time (minutes)" to "1.5"
    And I press "Save and display"
    And I should see "Enter a whole number of minutes from 0 to 10080."
    And I set the field "Required viewing time (minutes)" to "45"
    And I press "Save and display"
    And "iframe[src^='https://www.youtube-nocookie.com/embed/abc123?enablejsapi=1'][title='Week 3 recording']" "css_element" should exist
    And I should see "Your time on this page is not recorded"
    And I should not see "Viewing time:"

  Scenario: A teacher sets a grade with grade steps for the minutes watched
    Given I log in as "teacher1"
    When I add a "trackedvideo" activity to course "Course 1" section "1" and I fill the form with:
      | Name                            | Graded clip                                                                        |
      | Video link or embed code        | <iframe src='https://www.youtube-nocookie.com/embed/abc123' title='Clip'></iframe> |
      | Recording duration (minutes)    | 20                                                                                 |
      | Required viewing time (minutes) | 10                                                                                 |
      | grade[modgrade_type]            | Point                                                                              |
      | grade[modgrade_point]           | 10                                                                                 |
      | Grade by                        | Grade steps (minutes watched)                                                      |
      | gradestepminutes[0]             | 10                                                                                 |
      | gradesteppercent[0]             | 100                                                                                |
      | gradestepminutes[1]             | 5                                                                                  |
      | gradesteppercent[1]             | 100                                                                                |
    Then I should see "A step with more minutes must give more of the grade than the steps before it."
    And I set the field "gradesteppercent[1]" to "50"
    And I press "Save and return to course"
    And I am on the "Graded clip" "trackedvideo activity editing" page
    And the following fields match these values:
      | grade[modgrade_point] | 10                            |
      | Grade by              | Grade steps (minutes watched) |
      | gradestepminutes[0]   | 5                             |
      | gradesteppercent[0]   | 50                            |
      | gradestepminutes[1]   | 10                            |
      | gradesteppercent[1]   | 100                           |
      | gradestepminutes[2]   |                               |
    And I am on the "Course 1" "grades > Grader report > View" page
    And I should see "Graded clip"

  Scenario: A teacher without the manage capability keeps the embed code but can change other settings
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 5 video | C1     | tv5      | 45              |
    And the following "permission overrides" exist:
      | capability             | permission | role           | contextlevel    | reference |
      | mod/trackedvideo:manage | Prohibit   | editingteacher | Activity module | tv5       |
    And the following config values are set as admin:
      | allowedhosts | player.vimeo.com | mod_trackedvideo |
    When I am on the "Week 5 video" "trackedvideo activity editing" page logged in as "teacher1"
    Then "Preview video" "button" should not exist
    And I set the field "Name" to "Week 5 video renamed"
    And I press "Save and display"
    And I should see "Week 5 video renamed"

  Scenario: Students cannot open the viewing report
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 6 video | C1     | tv6      | 45              |
    When I am on the "Week 6 video" "trackedvideo activity" page logged in as "student1"
    Then "Viewing report" "link" should not exist
    And I should see "Viewing time: 0 of 45 minutes"

  Scenario: A video from a host that is no longer allowed is not shown
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 3 video | C1     | tv1      | 45              |
    And the following config values are set as admin:
      | allowedhosts | player.vimeo.com | mod_trackedvideo |
    When I am on the "Week 3 video" "trackedvideo activity" page logged in as "student1"
    Then I should see "This recording is unavailable at the moment, so your viewing time is not being counted."
    And I should see "Viewing time: 0 of 45 minutes"
    And I should not see "This activity records how long you have this page open"
    And "iframe" "css_element" should not exist
    And I am on the "Week 3 video" "trackedvideo activity" page logged in as "teacher1"
    And I should see "Videos from www.youtube-nocookie.com are not allowed on this site."
    And I should see "Learners' viewing time is not being counted until the video can be shown again."
    And I navigate to "Viewing report" in current page administration
    And I should see "Learners' viewing time is not being counted until the video can be shown again."

  @javascript
  Scenario: For a YouTube video the player is the evidence: no time counts while the video is not playing
    Given the following "activities" exist:
      | activity     | name       | course | idnumber | requiredminutes | completion | completionrequiredtime | completionwatchpercent |
      | trackedvideo | Short clip | C1     | tv2      | 1               | 2          | 1                      | 65                     |
    When I am on the "Short clip" "trackedvideo activity" page logged in as "student1"
    Then I should see "Viewing time counts while the video plays."
    And I should see "65% of the video is needed for completion" in the "[data-region='progress']" "css_element"
    And I wait "35" seconds
    And I should see "Viewing time: 0 of 1 minutes"
    And I am on the "Short clip" "trackedvideo activity" page logged in as "teacher1"
    And I navigate to "Viewing report" in current page administration
    And I should see "Viewing time counts while the video plays."
    And I should not see "If the player cannot report playback, time with the page showing counts instead."
    And I should see "Watched (%) is the share of the video each learner has played"
    And I should see "Watched (%)" in the "table.generaltable" "css_element"
    And I should see "Check" in the "table.generaltable" "css_element"
    And I should see "Watched parts" in the "table.generaltable" "css_element"

  @javascript
  Scenario: Page time accumulates to completion, survives a return visit and shows in the report
    # A host whose player does not report playback: the time on the page is the measure.
    Given the following config values are set as admin:
      | allowedhosts | media.example.com | mod_trackedvideo |
    And the following "activities" exist:
      | activity     | name       | course | idnumber | requiredminutes | completion | completionrequiredtime | embedcode                                                                    |
      | trackedvideo | Short clip | C1     | tv2      | 1               | 2          | 1                      | <iframe src="https://media.example.com/embed/1" title="Short clip"></iframe> |
    When I am on the "Short clip" "trackedvideo activity" page logged in as "student1"
    Then I should see "Viewing time: 0 of 1 minutes"
    And I should see "Incomplete" in the "[data-region='status']" "css_element"
    And I should not see "Watched:"
    And I should see "This activity records how long you have this page open, for activity completion."
    And I should see "Viewing time counts while the page is open, whether the video is playing or not."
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
    And I should see "Viewing time is added up over all of each learner's visits."
    And I should not see "Watched (%)"
    And I should see "Sam Student"
    And I should see "Zoe Zero"
    And "Download" "button" should exist
    And I set the field "Completion status" to "Complete"
    And I should see "Sam Student"
    And I should not see "Zoe Zero"
    And I click on "Reset" "link" in the "Sam Student" "table_row"
    And I press "Continue"
    And I should see "Viewing time reset for 1 user(s)."
    And I set the field "Completion status" to "Incomplete"
    And I should see "Sam Student"
    And I should see "Zoe Zero"

  @javascript @accessibility
  Scenario: The activity page meets accessibility standards
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes |
      | trackedvideo | Week 4 video | C1     | tv3      | 45              |
    When I am on the "Week 4 video" "trackedvideo activity" page logged in as "student1"
    Then the page should meet accessibility standards

  @javascript
  Scenario: A teacher resets viewing time with the keyboard only
    # A host whose player does not report playback, so the page time counts without playing anything.
    Given the following config values are set as admin:
      | allowedhosts | media.example.com | mod_trackedvideo |
    And the following "activities" exist:
      | activity     | name         | course | idnumber | requiredminutes | completion | completionrequiredtime | embedcode                                                                |
      | trackedvideo | Week 7 video | C1     | tv7      | 45              | 2          | 1                      | <iframe src="https://media.example.com/embed/7" title="Week 7"></iframe> |
    And I am on the "Week 7 video" "trackedvideo activity" page logged in as "student1"
    And I wait "20" seconds
    And I am on the "Week 7 video" "trackedvideo activity" page logged in as "teacher1"
    And I navigate to "Viewing report" in current page administration
    And I should see "Sam Student"
    When I press tab key in "Download" "button"
    Then the focused element is "Reset everyone's viewing time" "button"
    And I press the enter key
    And I should see "Reset the viewing time of every user on this activity to zero?"
    # "press tab key in" clicks first: start from the message text, which is not a control.
    And I press tab key in "Reset the viewing time of every user on this activity to zero?" "text"
    And the focused element is "Cancel" "button"
    And I press the tab key
    And the focused element is "Continue" "button"
    And I press the enter key
    And I should see "Viewing time reset for 1 user(s)."

  @javascript
  Scenario: The admin can switch off each YouTube and Vimeo feature
    Given I log in as "admin"
    And I navigate to "Plugins > Activity modules > Tracked video" in site administration
    And I should see "Read the video length automatically"
    And I should see "Continue where learners left off"
    And I should see "Show watched parts in the viewing report"
    And I should see "Count only while the page is showing"
    And I should see "Use time on the page when the player cannot report"
    And the field "Use time on the page when the player cannot report" matches value "0"
    And the field "Count only while the page is showing" matches value "0"
    And I should see "Player size"
    And I set the field "Show watched parts in the viewing report" to "0"
    And I press "Save changes"
    And I should see "Changes saved"
    And the following "activities" exist:
      | activity     | name | course | idnumber |
      | trackedvideo | Clip | C1     | tv9      |
    When I am on the "Clip" "trackedvideo activity" page logged in as "teacher1"
    And I navigate to "Viewing report" in current page administration
    Then I should see "Watched (%)" in the "table.generaltable" "css_element"
    And I should not see "Watched parts"

  Scenario: A teacher pastes a Vimeo link and gets the Vimeo player at the chosen size
    Given the following config values are set as admin:
      | allowedhosts | player.vimeo.com | mod_trackedvideo |
    And I log in as "teacher1"
    When I add a "trackedvideo" activity to course "Course 1" section "1" and I fill the form with:
      | Name                         | Week 4 recording                       |
      | Video link or embed code     | https://vimeo.com/123456789/abcdef1234 |
      | Recording duration (minutes) | 60                                     |
      | Player size                  | Medium (640 px)                        |
    And I am on the "Week 4 recording" "trackedvideo activity" page
    Then "iframe[src^='https://player.vimeo.com/video/123456789?h=abcdef1234']" "css_element" should exist
    And ".mod-trackedvideo-size-medium iframe" "css_element" should exist
    And I am on the "Week 4 recording" "trackedvideo activity editing" page
    And the following fields match these values:
      | completionwatchpercent | 65 |

  Scenario: A teacher changes the percentage required from the viewing report
    Given the following "activities" exist:
      | activity     | name         | course | idnumber | durationminutes | completion | completionwatchpercent |
      | trackedvideo | Week 8 video | C1     | tv8      | 60              | 2          | 65                     |
    When I am on the "Week 8 video" "trackedvideo activity" page logged in as "teacher1"
    And I navigate to "Viewing report" in current page administration
    And I press "Change the percentage required"
    And I should see "65%"
    And I set the field "New percentage" to "101"
    And I press "Change the percentage required"
    And I should see "Enter a whole number from 1 to 100."
    And I set the field "New percentage" to "50"
    And I press "Change the percentage required"
    Then I should see "The percentage required is now 50%. 0 learner(s) became complete."
    And I am on the "Week 8 video" "trackedvideo activity" page logged in as "student1"
    And I should see "Watch 50% of the video"
