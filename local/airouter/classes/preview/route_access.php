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

namespace local_airouter\preview;

/**
 * Who may see where their own AI requests go, and in which courses.
 *
 * Two things decide it. The site decides whether people are shown this at all: it names
 * the providers by the names the administrator gave them, and that is the site's to
 * disclose. A capability then decides who, course by course, so that a site that wants
 * learners to see it too only has to say so in a role. The profile link and the page
 * ask the same questions here, so that the link is never offered to somebody the page
 * would turn away.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class route_access {
    /** @var string The capability, held in a course, to see one's own routes there. */
    public const CAPABILITY = 'local/airouter:viewownroutes';

    /** @var string The setting that shows routes to people at all. */
    public const SETTING = 'showroutes';

    /**
     * Whether the site shows people where their requests go.
     *
     * @return bool True when it does. Off until an administrator turns it on.
     */
    public static function is_shown(): bool {
        return (bool) get_config('local_airouter', self::SETTING);
    }

    /**
     * Whether somebody may see where their own requests in one course go.
     *
     * @param int $courseid The course.
     * @param int $userid The person.
     * @return bool True when they may.
     */
    public static function can_view(int $courseid, int $userid): bool {
        // SITEID is read from the database, and so may be defined as a string.
        if (!self::is_shown() || $courseid === (int) SITEID) {
            return false;
        }

        return has_capability(self::CAPABILITY, \context_course::instance($courseid), $userid);
    }

    /**
     * The courses somebody is enrolled in and may see their own routes in.
     *
     * @param int $userid The person.
     * @return \stdClass[] The courses, keyed by id. Empty while the site shows nothing.
     */
    public static function get_courses(int $userid): array {
        if (!self::is_shown()) {
            return [];
        }

        $courses = [];
        foreach (enrol_get_all_users_courses($userid, true) as $course) {
            if (self::can_view((int) $course->id, $userid)) {
                $courses[(int) $course->id] = $course;
            }
        }

        return $courses;
    }
}
