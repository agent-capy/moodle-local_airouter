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
 * Where the person's own AI requests in a course would go: provider, model and payer.
 *
 * Only ever about the person looking. What a route is depends on who asks, their roles
 * and their keys, and somebody else's is not theirs to see; an administrator asking
 * about somebody else has the rule tester.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_airouter\preview\preview_formatter;
use local_airouter\preview\route_access;
use local_airouter\preview\route_previewer;

$courseid = optional_param('courseid', 0, PARAM_INT);

if ($courseid > 0 && $courseid !== (int) SITEID) {
    $course = get_course($courseid);
    require_login($course);
    $context = context_course::instance($course->id);
    if (!route_access::is_shown()) {
        throw new moodle_exception('routes:disabled', 'local_airouter');
    }
    require_capability(route_access::CAPABILITY, $context);
    $url = new moodle_url('/local/airouter/myroutes.php', ['courseid' => $course->id]);
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('incourse');
    $PAGE->set_heading(format_string($course->fullname));
} else {
    require_login();
    $courseid = 0;
    $context = context_user::instance($USER->id);
    if (!route_access::is_shown()) {
        throw new moodle_exception('routes:disabled', 'local_airouter');
    }
    $url = new moodle_url('/local/airouter/myroutes.php');
    $PAGE->set_context($context);
    $PAGE->set_pagelayout('standard');
    $PAGE->set_heading(fullname($USER));
}

$heading = get_string('routes:heading', 'local_airouter');
$PAGE->set_url($url);
$PAGE->set_title($heading);

$courses = route_access::get_courses((int) $USER->id);
if ($courseid > 0 && !isset($courses[$courseid])) {
    // Reached from a course the person can see their routes in without being enrolled,
    // as a manager can. It is offered in the list all the same.
    $courses[$courseid] = $course;
}

echo $OUTPUT->header();
echo $OUTPUT->heading($heading);
echo html_writer::tag('p', get_string('routes:intro', 'local_airouter'));

if ($courses !== []) {
    $options = [];
    foreach ($courses as $id => $option) {
        $options[$id] = format_string($option->fullname, true, ['context' => context_course::instance($id)]);
    }
    $select = new single_select(new moodle_url('/local/airouter/myroutes.php'), 'courseid', $options, $courseid ?: '');
    $select->set_label(get_string('routes:course', 'local_airouter'));
    echo $OUTPUT->render($select);
}

if ($courseid === 0) {
    echo $OUTPUT->notification(
        get_string($courses === [] ? 'routes:nocourses' : 'routes:choose', 'local_airouter'),
        'info',
        false,
    );
    echo $OUTPUT->footer();
    exit;
}

$previews = (new route_previewer($DB))->preview_course($courseid, (int) $USER->id);
if ($previews === []) {
    echo $OUTPUT->notification(get_string('routes:noactions', 'local_airouter'), 'info', false);
} else {
    echo html_writer::table(preview_formatter::table($previews));
    $notes = preview_formatter::notes($previews, new moodle_url('/local/airouter/keys.php'));
    if ($notes !== []) {
        echo html_writer::alist($notes);
    }
}

echo $OUTPUT->footer();
