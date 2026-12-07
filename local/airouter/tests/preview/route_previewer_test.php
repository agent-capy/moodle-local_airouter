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

use core_ai\aiactions\explain_text;
use core_ai\aiactions\generate_image;
use core_ai\aiactions\generate_text;
use core_ai\aiactions\summarise_text;
use core_ai\manager;
use core_ai\provider as ai_provider;
use local_airouter\eligibility_policy;
use local_airouter\key;
use local_airouter\key_repository;
use local_airouter\managed_policy;
use local_airouter\provider;
use local_airouter\rule;
use local_airouter\rule_repository;
use local_airouter\setup\placement_check;
use local_airouter\target_settings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixtures/mock/provider.php');
require_once(__DIR__ . '/../fixtures/modelled/provider.php');
require_once(__DIR__ . '/../fixtures/modelled/helper.php');
require_once(__DIR__ . '/../fixtures/modelled/model.php');

/**
 * Tests for telling a person where their own requests in a course would go.
 *
 * What these hold is that the answer is the router's: the provider, the model and the
 * payer named are the ones a request from that person, in that course, from that
 * placement, would be given, whether the site's default decides, a rule for the course
 * does, or a key the course or the person brought takes over.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(route_previewer::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(route_preview::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(route_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(placement_check::class)]
final class route_previewer_test extends \advanced_testcase {
    /** @var manager The manager a placement would be given. */
    protected manager $manager;

    /** @var \stdClass The course the requests are made in. */
    protected \stdClass $course;

    /** @var \stdClass A teacher in it. */
    protected \stdClass $teacher;

    #[\Override]
    public function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->manager = \core\di::get(manager::class);
        // A new site has both of Moodle's placements switched off.
        \core\plugininfo\aiplacement::enable_plugin('editor', 1);
        \core\plugininfo\aiplacement::enable_plugin('courseassist', 1);
        $this->course = $this->getDataGenerator()->create_course();
        $this->teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
    }

    /**
     * A provider instance answering the four text and image actions with one model.
     *
     * @param string $name Its name.
     * @param string|null $model The model each action names, or null for none.
     * @return ai_provider The instance.
     */
    protected function target(string $name, ?string $model): ai_provider {
        $actionconfig = [];
        foreach ([generate_text::class, generate_image::class, summarise_text::class, explain_text::class] as $action) {
            $actionconfig[$action] = ['enabled' => true, 'settings' => $model === null ? [] : ['model' => $model]];
        }

        return $this->manager->create_provider_instance(
            classname: \aiprovider_mock\provider::class,
            name: $name,
            enabled: true,
            config: ['scenario' => \aiprovider_mock\provider::SUCCESS],
            actionconfig: $actionconfig,
        );
    }

    /**
     * A provider instance that lists its models, using alpha to generate text.
     *
     * @param string $name Its name.
     * @return ai_provider The instance.
     */
    protected function modelled(string $name): ai_provider {
        return $this->manager->create_provider_instance(
            classname: \aiprovider_modelled\provider::class,
            name: $name,
            enabled: true,
            config: ['apikey' => 'the-sites-key'],
            actionconfig: [generate_text::class => ['enabled' => true, 'settings' => ['model' => 'alpha']]],
        );
    }

    /**
     * A rule delegating to one target.
     *
     * @param int $targetid Where it delegates.
     * @param array $conditions Its conditions, keyed by type.
     * @param string $keysource Whose key pays.
     * @return rule The rule.
     */
    protected function rule(int $targetid, array $conditions = [], string $keysource = rule::KEYSOURCE_SITE): rule {
        global $DB;

        $rule = new rule();
        $rule->set('name', 'Rule to ' . $targetid);
        $rule->set('targetid', $targetid);
        $rule->set('keysource', $keysource);

        return (new rule_repository($DB))->save($rule, $conditions);
    }

    /**
     * Route these actions through the router, with this default target.
     *
     * @param ai_provider|null $default The default target, or null for none.
     * @param string[] $actions The actions routed.
     */
    protected function route(?ai_provider $default, array $actions = [generate_text::class, summarise_text::class]): void {
        set_config('defaulttarget', $default === null ? 0 : $default->id, 'local_airouter');
        managed_policy::set_managed_actions($actions);
    }

    /**
     * Where a request would go.
     *
     * @param string $action The action.
     * @param string $placement The placement it is asked from.
     * @param \stdClass|null $user Who asks; the teacher if not said.
     * @param \stdClass|null $course Where; the course if not said.
     * @return route_preview The answer.
     */
    protected function preview(
        string $action = generate_text::class,
        string $placement = 'aiplacement_editor',
        ?\stdClass $user = null,
        ?\stdClass $course = null,
    ): route_preview {
        global $DB;

        return (new route_previewer($DB))->preview(
            $action,
            $placement,
            \context_course::instance(($course ?? $this->course)->id),
            (int) ($user ?? $this->teacher)->id,
        );
    }

    /**
     * The steps of a route, as provider, model and payer.
     *
     * @param route_preview $preview The route.
     * @return string[] One line per step.
     */
    protected static function steps(route_preview $preview): array {
        return array_map(
            static fn(route_step $step): string => "{$step->provider} | " . ($step->model ?? '-') . " | {$step->keysource}",
            $preview->steps,
        );
    }

    public function test_an_action_left_to_moodle_goes_where_moodle_would_send_it(): void {
        $this->target('First', 'model-one');
        $this->target('Second', 'model-two');

        $preview = $this->preview();

        $this->assertSame(route_preview::STATE_MOODLE, $preview->state);
        // Moodle tries them in its provider order, and the next one if the first fails.
        $this->assertSame(['First | model-one | site', 'Second | model-two | site'], self::steps($preview));
    }

    public function test_a_routed_action_goes_to_the_default_target_on_the_sites_key(): void {
        $this->target('First', 'model-one');
        $default = $this->target('Default', 'model-default');
        $this->route($default);

        $preview = $this->preview();

        $this->assertSame(route_preview::STATE_ROUTER, $preview->state);
        $this->assertSame(['Default | model-default | site'], self::steps($preview));
        $this->assertFalse($preview->uses_brought_key());
    }

    public function test_a_rule_for_the_course_takes_over_from_the_default(): void {
        $default = $this->target('Default', 'model-default');
        $course = $this->target('For the course', 'model-course');
        $this->route($default);
        $this->rule((int) $course->id, ['course' => ['courseids' => [$this->course->id]]]);
        $other = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->enrol_user($this->teacher->id, $other->id, 'editingteacher');

        // The default stands behind the rule, because unclaimed requests go to it.
        $this->assertSame(
            ['For the course | model-course | site', 'Default | model-default | site'],
            self::steps($this->preview()),
        );
        $this->assertSame(['Default | model-default | site'], self::steps($this->preview(course: $other)));
    }

    public function test_a_key_the_course_registered_pays_where_its_rule_applies(): void {
        global $DB;

        $default = $this->target('Default', 'model-default');
        $paid = $this->target('Paid by the course', 'model-course');
        (new target_settings($DB))->set_key_field((int) $paid->id, 'apikey');
        $this->route($default);
        $this->rule((int) $paid->id, [], rule::KEYSOURCE_COURSE);
        (new key_repository($DB))->save(key::SCOPE_COURSE, (int) $this->course->id, (int) $paid->id, 'the-course-key');

        $preview = $this->preview();

        // A brought key is not followed by the site's own key.
        $this->assertSame(['Paid by the course | model-course | course'], self::steps($preview));
        $this->assertTrue($preview->uses_brought_key());
        $this->assertFalse($preview->uses_own_key());
    }

    public function test_the_persons_own_key_and_the_model_they_chose_are_what_is_shown(): void {
        global $DB;

        $default = $this->target('Default', 'model-default');
        $own = $this->modelled('Brought');
        $settings = new target_settings($DB);
        $settings->set_key_field((int) $own->id, 'apikey');
        $settings->set_model_choice((int) $own->id, true);
        (new eligibility_policy())->save(eligibility_policy::ACCESS_EVERYBODY, []);
        $this->route($default);
        $this->rule((int) $own->id, [], rule::KEYSOURCE_USER);
        $keys = new key_repository($DB);
        $keys->set_models($keys->save(key::SCOPE_USER, (int) $this->teacher->id, (int) $own->id, 'their-own-key'), [
            generate_text::class => 'beta',
        ]);
        $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');

        $preview = $this->preview();

        // The model the owner chose, not the site's alpha.
        $this->assertSame(['Brought | beta | user'], self::steps($preview));
        $this->assertTrue($preview->uses_own_key());
        // Somebody with no key of their own is passed on, as their request would be.
        $this->assertSame(['Default | model-default | site'], self::steps($this->preview(user: $student)));
    }

    public function test_the_sites_model_is_shown_where_the_owner_may_not_choose(): void {
        global $DB;

        $own = $this->modelled('Brought');
        (new target_settings($DB))->set_key_field((int) $own->id, 'apikey');
        (new eligibility_policy())->save(eligibility_policy::ACCESS_EVERYBODY, []);
        $this->route(null);
        $this->rule((int) $own->id, [], rule::KEYSOURCE_USER);
        $keys = new key_repository($DB);
        $keys->set_models($keys->save(key::SCOPE_USER, (int) $this->teacher->id, (int) $own->id, 'their-own-key'), [
            generate_text::class => 'beta',
        ]);

        $this->assertSame(['Brought | alpha | user'], self::steps($this->preview()));
    }

    public function test_a_provider_whose_settings_name_no_model_is_said_to_decide(): void {
        $this->target('Silent', null);

        $this->assertNull($this->preview()->get_first()->model);
    }

    public function test_a_request_that_would_not_be_answered_says_why(): void {
        $this->target('Default', 'model-default');
        $this->route(null);
        set_config('nomatch', provider::NOMATCH_DECLINE, 'local_airouter');

        $preview = $this->preview();

        $this->assertSame(route_preview::STATE_NOWHERE, $preview->state);
        $this->assertSame(route_preview::REASON_DECLINED, $preview->reason);
        $this->assertNull($preview->get_first());
    }

    public function test_a_rule_for_one_placement_applies_only_to_what_is_asked_from_it(): void {
        $default = $this->target('Default', 'model-default');
        $assist = $this->target('For course assist', 'model-assist');
        $this->route($default);
        $this->rule((int) $assist->id, ['placement' => ['placements' => ['aiplacement_courseassist']]]);

        $assisted = $this->preview(summarise_text::class, 'aiplacement_courseassist');
        $edited = $this->preview(generate_text::class, 'aiplacement_editor');

        $this->assertSame('For course assist', $assisted->get_first()->provider);
        $this->assertSame('Default', $edited->get_first()->provider);
    }

    public function test_a_rule_the_length_of_the_text_could_bring_in_is_pointed_out(): void {
        $default = $this->target('Default', 'model-default');
        $long = $this->target('For long texts', 'model-long');
        $this->route($default);

        $this->assertFalse($this->preview()->lengthdependent);

        $this->rule((int) $long->id, ['promptlength' => ['operator' => 'gte', 'characters' => 1000]]);
        $preview = $this->preview();

        // Asked with no text, the rule does not apply; a long text would be claimed by it.
        $this->assertSame('Default', $preview->get_first()->provider);
        $this->assertTrue($preview->lengthdependent);
        $this->assertFalse($preview->budgetdependent);
    }

    public function test_a_rule_for_another_course_is_not_pointed_out(): void {
        $default = $this->target('Default', 'model-default');
        $long = $this->target('For long texts', 'model-long');
        $this->route($default);
        $other = $this->getDataGenerator()->create_course();
        $this->rule((int) $long->id, [
            'course' => ['courseids' => [$other->id]],
            'promptlength' => ['operator' => 'gte', 'characters' => 1000],
        ]);

        // However long the text, a request in this course is not that rule's.
        $this->assertFalse($this->preview()->lengthdependent);
    }

    public function test_routing_switched_off_hands_the_action_back_to_moodle(): void {
        $default = $this->target('Default', 'model-default');
        $this->route($default);
        set_config(managed_policy::SWITCH, 0, 'local_airouter');

        $this->assertSame(route_preview::STATE_MOODLE, $this->preview()->state);
    }

    public function test_an_action_the_person_is_not_offered_says_why_instead(): void {
        global $DB;

        $this->target('Default', 'model-default');
        $role = (int) $DB->get_field('role', 'id', ['shortname' => 'editingteacher']);
        assign_capability(
            'aiplacement/editor:generate_text',
            CAP_PROHIBIT,
            $role,
            \context_course::instance($this->course->id),
        );

        $preview = $this->preview();

        $this->assertSame(route_preview::STATE_NOTOFFERED, $preview->state);
        $this->assertSame([placement_check::NO_CAPABILITY], $preview->notoffered);
        $this->assertSame([], $preview->steps);

        \core\plugininfo\aiplacement::enable_plugin('editor', 0);
        $this->assertSame([placement_check::PLACEMENT_OFF], $this->preview()->notoffered);
    }

    public function test_a_course_with_ai_switched_off_says_so(): void {
        global $DB;

        if (!method_exists($this->manager, 'is_action_enabled_in_context')) {
            $this->markTestSkipped('Moodle 5.0 has no switch for AI in a course.');
        }
        $this->target('Default', 'model-default');
        $DB->set_field('course', 'enableaitools', 0, ['id' => $this->course->id]);

        $this->assertSame([route_preview::OFF_IN_CONTEXT], $this->preview()->notoffered);
    }

    public function test_every_action_moodles_placements_offer_is_listed_once_per_placement(): void {
        global $DB;

        $this->target('Default', 'model-default');

        $previews = (new route_previewer($DB))->preview_course((int) $this->course->id, (int) $this->teacher->id);

        $listed = array_map(
            static fn(route_preview $preview): string => $preview->placement . ' ' . $preview->actionclass,
            $previews,
        );
        sort($listed);
        $this->assertSame([
            'aiplacement_courseassist ' . explain_text::class,
            'aiplacement_courseassist ' . summarise_text::class,
            'aiplacement_editor ' . generate_image::class,
            'aiplacement_editor ' . generate_text::class,
        ], $listed);
    }

    public function test_nothing_is_written_and_nothing_sent(): void {
        global $DB;

        $default = $this->target('Default', 'model-default');
        $own = $this->modelled('Brought');
        (new target_settings($DB))->set_key_field((int) $own->id, 'apikey');
        (new eligibility_policy())->save(eligibility_policy::ACCESS_EVERYBODY, []);
        $this->route($default);
        $this->rule((int) $own->id, [], rule::KEYSOURCE_USER);
        (new key_repository($DB))->save(key::SCOPE_USER, (int) $this->teacher->id, (int) $own->id, 'their-own-key');
        $tables = ['local_airouter_request', 'local_airouter_attempt', 'ai_action_register', 'files'];
        $before = array_map(static fn(string $table): int => $DB->count_records($table), $tables);

        (new route_previewer($DB))->preview_course((int) $this->course->id, (int) $this->teacher->id);

        $this->assertSame($before, array_map(static fn(string $table): int => $DB->count_records($table), $tables));
    }
}
