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
 * A renderable page or fragment backed by a mustache template.
 *
 * @package    quizaccess_quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace quizaccess_quizproctoring\output;

use core\output\named_templatable;
use core\output\renderable;
use core\output\renderer_base;

/**
 * Renderable template context.
 *
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class page implements named_templatable, renderable {
    /** @var string Template name, including the component. */
    private $templatename;

    /** @var array Template context. */
    private $data;

    /**
     * Create a page from a template name and context.
     *
     * @param string $templatename Template name, including the component
     * @param array $data Template context
     */
    public function __construct(string $templatename, array $data) {
        $this->templatename = $templatename;
        $this->data = $data;
    }

    /**
     * Export the context for the template.
     *
     * @param renderer_base $output Renderer
     * @return array
     */
    public function export_for_template(renderer_base $output): array {
        return $this->data;
    }

    /**
     * Template that renders this page.
     *
     * @param renderer_base $renderer Renderer
     * @return string
     */
    public function get_template_name(renderer_base $renderer): string {
        return $this->templatename;
    }

    /**
     * Wrap already-rendered header cells for a template.
     *
     * Help icons are HTML from the core renderer, so the template prints them unescaped.
     *
     * @param string[] $headers Header HTML
     * @return array
     */
    public static function headers(array $headers): array {
        $cells = [];
        foreach ($headers as $html) {
            $cells[] = ['html' => $html];
        }
        return $cells;
    }

    /**
     * Strings DataTables uses for the report tables.
     *
     * @return array
     */
    public static function datatable_strings(): array {
        $component = 'quizaccess_quizproctoring';
        return [
            'search' => get_string('datatablesearch', $component),
            'lengthMenu' => get_string('datatablelengthmenu', $component),
            'info' => get_string('datatableinfo', $component),
            'infoEmpty' => get_string('datatableinfoempty', $component),
            'infoFiltered' => get_string('datatableinfofiltered', $component),
            'emptyTable' => get_string('datatableempty', $component),
            'zeroRecords' => get_string('datatablezerorecords', $component),
            'paginate' => [
                'first' => get_string('datatablefirst', $component),
                'last' => get_string('datatablelast', $component),
                'next' => get_string('datatablenext', $component),
                'previous' => get_string('datatableprevious', $component),
            ],
        ];
    }
}
