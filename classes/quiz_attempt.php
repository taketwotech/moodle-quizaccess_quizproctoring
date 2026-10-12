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
 * Local name for the quiz attempt class.
 *
 * Moodle 4.0 and 4.1 define quiz_attempt in mod/quiz/attemptlib.php.
 * Moodle 4.2 (2023042400) and later autoload mod_quiz\quiz_attempt.
 * The alias stays in this component so the plugin does not declare a class
 * inside the mod_quiz namespace. $plugin->supported in version.php still
 * covers 4.0 through 5.2.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2020 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring;

defined('MOODLE_INTERNAL') || die();

global $CFG;

if (!class_exists(__NAMESPACE__ . '\\quiz_attempt', false)) {
    // Moodle 4.2 introduced the namespaced attempt class.
    if ((int) $CFG->version >= 2023042400) {
        class_alias('\\mod_quiz\\quiz_attempt', __NAMESPACE__ . '\\quiz_attempt');
    } else {
        require_once($CFG->dirroot . '/mod/quiz/attemptlib.php');
        class_alias('\\quiz_attempt', __NAMESPACE__ . '\\quiz_attempt');
    }
}
