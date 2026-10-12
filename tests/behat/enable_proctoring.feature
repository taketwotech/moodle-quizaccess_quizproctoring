@quizaccess @quizaccess_quizproctoring
Feature: Enable ProctorLink on a quiz
  In order to proctor a quiz
  As a teacher
  I need to turn proctoring on and choose a mode

  Background:
    Given the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "activities" exist:
      | activity | course | section | name   |
      | quiz     | C1     | 1       | Quiz 1 |

  Scenario: Proctoring can be switched on and set to verify later
    Given I am on the "Quiz 1" "quiz activity editing" page logged in as admin
    And I expand all fieldsets
    When I set the field "Enable proctoring with this quiz" to "Yes"
    And I set the field "Proctoring mode" to "Verify later"
    And I press "Save and return to course"
    And I am on the "Quiz 1" "quiz activity editing" page
    And I expand all fieldsets
    Then the field "Enable proctoring with this quiz" matches value "Yes"
    And the field "Proctoring mode" matches value "Verify later"
