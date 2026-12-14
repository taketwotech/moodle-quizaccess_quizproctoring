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

namespace quizaccess_quizproctoring;

/**
 * Carries a JSON payload out of a service function.
 *
 * Early responses used to echo and exit. External functions have to return
 * the payload so core/ajax can wrap it.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ajax_result extends \Exception {
    /** @var array */
    public $payload;

    /**
     * Store the payload that the external function should return.
     *
     * @param array $payload Response returned to the browser
     */
    public function __construct(array $payload) {
        $this->payload = $payload;
        parent::__construct('ajax_result');
    }
}
