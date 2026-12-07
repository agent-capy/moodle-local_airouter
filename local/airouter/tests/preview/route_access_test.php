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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/airouter/lib.php');

/**
 * Tests for who is told where their own requests go, and where they find it.
 *
 * Nothing is shown until the site says so, nobody is shown anybody else's, and the
 * profile offers the page only to somebody the page would let in.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(route_access::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('local_airouter_myprofile_navigation')]
final class route_access_test extends \advanced_testcase {
    /** @var \stdClass A course. */
    protected \stdClass $course;

    /** @var \stdClass A teacher in it. */
    protected \stdClass $teacher;

    /** @var \stdClass A student in it. */
    protected \stdClass $student;

    #[\Override]
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * The link the profile offers, if any.
     *
     * @param \stdClass $user Whose profile it is.
     * @param bool $iscurrentuser Whether they are the one looking.
     * @param \stdClass|null $course The course it is viewed in.
     * @return \moodle_url|null The link to the page, or null when there is none.
     */
    protected function link(\stdClass $user, bool $iscurrentuser = true, ?\stdClass $course = null): ?\moodle_url {
        $tree = new \core_user\output\myprofile\tree();
        local_airouter_myprofile_navigation($tree, $user, $iscurrentuser, $course);
        $node = $tree->nodes['local_airouter_routes'] ?? null;

        return $node?->url;
    }

    public function test_nothing_is_shown_until_the_site_says_so(): void {
        $this->assertFalse(route_access::is_shown());
        $this->assertFalse(route_access::can_view((int) $this->course->id, (int) $this->teacher->id));
        $this->assertSame([], route_access::get_courses((int) $this->teacher->id));
        $this->assertNull($this->link($this->teacher));
    }

    public function test_teachers_may_see_theirs_and_learners_only_when_a_role_says_so(): void {
        global $DB;

        set_config(route_access::SETTING, 1, 'local_airouter');

        $this->assertTrue(route_access::can_view((int) $this->course->id, (int) $this->teacher->id));
        $this->assertSame([(int) $this->course->id], array_keys(route_access::get_courses((int) $this->teacher->id)));
        $this->assertFalse(route_access::can_view((int) $this->course->id, (int) $this->student->id));
        $this->assertSame([], route_access::get_courses((int) $this->student->id));

        $student = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
        assign_capability(route_access::CAPABILITY, CAP_ALLOW, $student, \context_system::instance());

        $this->assertTrue(route_access::can_view((int) $this->course->id, (int) $this->student->id));
    }

    public function test_the_front_page_is_not_a_course_to_see_this_in(): void {
        set_config(route_access::SETTING, 1, 'local_airouter');

        $this->assertFalse(route_access::can_view(SITEID, (int) get_admin()->id));
    }

    public function test_the_profile_offers_the_page_to_its_owner_only(): void {
        set_config(route_access::SETTING, 1, 'local_airouter');

        $this->assertTrue($this->link($this->teacher)->compare(new \moodle_url('/local/airouter/myroutes.php')));
        $this->assertNull($this->link($this->teacher, false));
        // Nor to somebody with no course to see it in.
        $this->assertNull($this->link($this->student));
    }

    public function test_the_profile_in_a_course_opens_the_page_on_that_course(): void {
        set_config(route_access::SETTING, 1, 'local_airouter');

        $url = $this->link($this->teacher, true, $this->course);

        $this->assertSame((int) $this->course->id, (int) $url->get_param('courseid'));
        $this->assertNull($this->link($this->student, true, $this->course));
    }
}
