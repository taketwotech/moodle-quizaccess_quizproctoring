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
 * Move proctoring images from the site data directory into Moodle's file storage.
 *
 * Safe to stop and safe to re-run. Images are copied, not moved, and the
 * reports read both locations, so the site keeps working throughout.
 *
 *   php cli/migrate_images.php --dry-run
 *   php cli/migrate_images.php
 *
 * @package    quizaccess_quizproctoring
 * @subpackage quizproctoring
 * @copyright  2026 Mahendra Soni <ms@taketwotechnologies.com> {@link https://taketwotechnologies.com}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);

require(__DIR__ . '/../../../../../config.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->dirroot . '/mod/quiz/accessrule/quizproctoring/lib.php');

[$options, $unrecognised] = cli_get_params(
    [
        'help' => false,
        'dry-run' => false,
        'batch' => 500,
        'max' => 0,
    ],
    ['h' => 'help', 'n' => 'dry-run']
);

if ($unrecognised) {
    cli_error(get_string('cliunknowoption', 'core_admin', implode(PHP_EOL . '  ', $unrecognised)));
}

if ($options['help']) {
    cli_writeln("
Move ProctorLink images from the site data directory into Moodle's file storage.

Images are copied, never moved, and both locations stay readable, so this can be
stopped at any point and run again later.

Options:
  -h, --help       Show this help
  -n, --dry-run    Count what would move without writing anything
      --batch=N    Rows per batch (default 500)
      --max=N      Stop after N rows have been looked at (default: no limit)
");
    exit(0);
}

$batch = max(1, (int) $options['batch']);
$max = max(0, (int) $options['max']);
$dryrun = !empty($options['dry-run']);

if ($dryrun) {
    cli_writeln('Dry run: nothing will be written.');
}

$totals = ['moved' => 0, 'skipped' => 0, 'missing' => 0, 'failed' => 0, 'seen' => 0];
$cursor = [];

while (true) {
    $thisbatch = $batch;
    if ($max > 0) {
        $thisbatch = min($thisbatch, $max - $totals['seen']);
        if ($thisbatch < 1) {
            break;
        }
    }

    $result = quizaccess_quizproctoring_migrate_images($thisbatch, $dryrun, $cursor);
    if (empty($result['seen'])) {
        break;
    }
    foreach (['moved', 'skipped', 'missing', 'failed', 'seen'] as $key) {
        $totals[$key] += $result[$key];
    }
    $cursor = $result['cursor'];
    cli_writeln(sprintf(
        'looked at %d, stored %d, already stored %d, not on disk %d, failed %d',
        $totals['seen'],
        $totals['moved'],
        $totals['skipped'],
        $totals['missing'],
        $totals['failed']
    ));
}

cli_writeln('');
cli_writeln(sprintf(
    'Done. %d rows looked at: %d stored, %d already stored, %d not on disk, %d failed.',
    $totals['seen'],
    $totals['moved'],
    $totals['skipped'],
    $totals['missing'],
    $totals['failed']
));
if ($totals['failed'] > 0) {
    cli_writeln('Failed rows keep their file on disk and still render. Re-running will try them again.');
}
exit(0);
