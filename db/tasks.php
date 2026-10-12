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
 * Task definition for quizaccess_quizproctoring
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2024 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die;

$tasks = [
    [
        'classname' => 'quizaccess_quizproctoring\task\check_get_user_info',
        'blocking' => 0,
        'minute' => '0',
        'hour' => '0,12',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Every two minutes: the gap between an exam ending and a reviewer
        // seeing the analysis is the thing customers notice, and one request
        // serves the whole site however many attempts finished.
        'classname' => 'quizaccess_quizproctoring\task\pull_verdicts',
        'blocking' => 0,
        'minute' => '*/2',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        // Every five minutes: a reviewer opening the list minutes after an exam
        // should find it sorted, and scoring is a few queries per attempt.
        'classname' => 'quizaccess_quizproctoring\task\score_attempts',
        'blocking' => 0,
        'minute' => '*/5',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
    [
        'classname' => 'quizaccess_quizproctoring\task\verify_later_images',
        'blocking' => 0,
        'minute' => '*',
        'hour' => '*',
        'day' => '*',
        'month' => '*',
        'dayofweek' => '*',
    ],
];
