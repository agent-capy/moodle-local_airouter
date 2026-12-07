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

use core_ai\provider as ai_provider;
use local_airouter\action_factory;
use local_airouter\candidate;
use local_airouter\evaluation_context;
use local_airouter\model_catalog;
use local_airouter\rule;
use local_airouter\rule_evaluator;
use local_airouter\rule_repository;
use local_airouter\setup\placement_check;
use local_airouter\setup\route_inspection;
use local_airouter\setup\route_inspector;
use local_airouter\target_resolver;

/**
 * Works out where a person's own requests in a course would go, provider and model.
 *
 * A teacher could not tell which provider, which model and whose key a press of the
 * button would use: the answer is the site's default, unless a rule sends the course
 * somewhere else, or a key the course or the person brought takes over, and only the
 * router knows which of those wins. So the router is asked. Nothing here decides a
 * route of its own: a request that is not routed is asked of Moodle's provider order
 * the way Moodle asks it, and one that is routed is asked of the same resolver a
 * request is, with the person, the course and the placement a request would carry.
 *
 * Nothing is written and nothing is sent. Resolving a route paid with a brought key
 * decrypts the key, as a request would; only the names of the provider and the model
 * leave this class.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class route_previewer {
    /** @var string The condition that compares spending with a budget. */
    protected const BUDGET = 'budget';

    /** @var string The condition that compares the length of the text. */
    protected const LENGTH = 'promptlength';

    /** @var model_catalog Where the model an instance would be asked for is read. */
    protected model_catalog $catalog;

    /**
     * Constructor.
     *
     * @param \moodle_database $db The database.
     * @param int|null $now The moment to judge rule windows at, or null for now.
     */
    public function __construct(
        /** @var \moodle_database The database. */
        protected readonly \moodle_database $db,
        /** @var int|null The moment to judge rule windows at. */
        protected readonly ?int $now = null,
    ) {
        $this->catalog = new model_catalog();
    }

    /**
     * The actions Moodle's placements offer, with the placements that offer each.
     *
     * Only Moodle's own actions are listed. They are the ones a placement offers on a
     * standard site, and they can be stood in for without writing anything: the actions
     * that carry a file need one to exist before they can be built.
     *
     * @return array<string, string[]> Placement components, keyed by action class.
     */
    public static function get_offered_actions(): array {
        $offered = [];
        foreach (array_keys(\core_component::get_plugin_list('aiplacement')) as $name) {
            $class = "\\aiplacement_{$name}\\placement";
            if (!class_exists($class) || !method_exists($class, 'get_action_list')) {
                continue;
            }
            foreach ($class::get_action_list() as $actionclass) {
                $actionclass = ltrim((string) $actionclass, '\\');
                if (str_starts_with($actionclass, 'core_ai\\aiactions\\') && class_exists($actionclass)) {
                    $offered[$actionclass][] = 'aiplacement_' . $name;
                }
            }
        }

        return $offered;
    }

    /**
     * Where each action the placements offer would go, for one person in one course.
     *
     * @param int $courseid The course.
     * @param int $userid The person, who is the one asking.
     * @return route_preview[] One per action and placement offering it.
     */
    public function preview_course(int $courseid, int $userid): array {
        $context = \context_course::instance($courseid);
        $previews = [];
        foreach (self::get_offered_actions() as $actionclass => $placements) {
            foreach ($placements as $placement) {
                $previews[] = $this->preview($actionclass, $placement, $context, $userid);
            }
        }

        return $previews;
    }

    /**
     * Where one action, asked from one placement, would go.
     *
     * @param string $actionclass The action.
     * @param string $placement The placement component it would be asked from.
     * @param \context $context Where it would be asked.
     * @param int $userid The person asking.
     * @return route_preview The answer.
     */
    public function preview(string $actionclass, string $placement, \context $context, int $userid): route_preview {
        $actionclass = ltrim($actionclass, '\\');

        // A route is no use to somebody who is not offered the button. Moodle decides
        // that, and the same questions are asked here that the rule tester asks.
        $notoffered = placement_check::problems($placement, $actionclass, $context, $userid);
        $manager = \core\di::get(\core_ai\manager::class);
        // Moodle 5.1 added a switch for AI in each course and activity. Moodle 5.0 has
        // none, and there nothing more is asked.
        if (
            $notoffered === []
            && method_exists($manager, 'is_action_enabled_in_context')
            && !$manager->is_action_enabled_in_context($context, $actionclass)
        ) {
            $notoffered[] = route_preview::OFF_IN_CONTEXT;
        }
        if ($notoffered !== []) {
            return new route_preview($actionclass, $placement, route_preview::STATE_NOTOFFERED, notoffered: $notoffered);
        }

        // Whether the router or Moodle decides is the router's own answer, the one its
        // setup screens give.
        $applied = (new route_inspector($this->db, $this->now))->inspect($actionclass)->applied;
        if ($applied === route_inspection::APPLIED_NO_PROCESSOR) {
            return new route_preview(
                $actionclass,
                $placement,
                route_preview::STATE_NOWHERE,
                reason: route_preview::REASON_NOPROCESSOR,
            );
        }
        if ($applied !== route_inspection::APPLIED_ROUTED) {
            return $this->moodle_route($actionclass, $placement);
        }

        return $this->router_route($actionclass, $placement, $context, $userid);
    }

    /**
     * Where Moodle would send an action it handles itself.
     *
     * Moodle tries every provider able to carry the action, in the provider order, until
     * one answers, on the site's own key.
     *
     * @param string $actionclass The action.
     * @param string $placement The placement.
     * @return route_preview The answer.
     */
    protected function moodle_route(string $actionclass, string $placement): route_preview {
        $providers = \core\di::get(\core_ai\manager::class)->get_providers_for_actions([$actionclass], true);
        $steps = [];
        foreach ($providers[$actionclass] ?? [] as $instance) {
            $steps[] = $this->step($instance, $actionclass, rule::KEYSOURCE_SITE);
        }

        return $steps === []
            ? new route_preview($actionclass, $placement, route_preview::STATE_NOWHERE, reason: route_preview::REASON_NOPROVIDER)
            : new route_preview($actionclass, $placement, route_preview::STATE_MOODLE, $steps);
    }

    /**
     * Where the router would send an action routed through it.
     *
     * @param string $actionclass The action.
     * @param string $placement The placement.
     * @param \context $context Where it would be asked.
     * @param int $userid The person asking.
     * @return route_preview The answer.
     */
    protected function router_route(string $actionclass, string $placement, \context $context, int $userid): route_preview {
        // The text is left empty. Nothing about the route depends on what it says, and
        // what its length could change is said below rather than guessed at.
        $action = action_factory::make($actionclass, (int) $context->id, $userid, '');
        $evaluation = new evaluation_context($action, placement: $placement);

        $resolver = target_resolver::for_site();
        $candidates = $resolver->get_candidates($action, $evaluation);
        [$budget, $length] = $this->dependence($evaluation, $resolver->get_matched_rule());

        if ($candidates === []) {
            $reason = match (true) {
                $resolver->get_unreadable_key() !== null => route_preview::REASON_UNREADABLEKEY,
                $resolver->was_budget_spent() => route_preview::REASON_BUDGETSPENT,
                $resolver->was_declined() => route_preview::REASON_DECLINED,
                default => route_preview::REASON_NOTARGET,
            };

            return new route_preview(
                $actionclass,
                $placement,
                route_preview::STATE_NOWHERE,
                reason: $reason,
                budgetdependent: $budget,
                lengthdependent: $length,
            );
        }

        // A candidate paid with a brought key is a copy of the instance carrying the key
        // and the model its owner chose, so the model read from it is the one asked for.
        $steps = array_map(
            fn(candidate $candidate): route_step => $this->step($candidate->target, $actionclass, $candidate->keysource),
            $candidates,
        );

        return new route_preview(
            $actionclass,
            $placement,
            route_preview::STATE_ROUTER,
            $steps,
            budgetdependent: $budget,
            lengthdependent: $length,
        );
    }

    /**
     * What may be shown of one provider a request would be sent to.
     *
     * @param ai_provider $instance The instance, which may carry a decrypted key.
     * @param string $actionclass The action.
     * @param string $keysource Whose key would pay.
     * @return route_step The step.
     */
    protected function step(ai_provider $instance, string $actionclass, string $keysource): route_step {
        return new route_step(
            (int) $instance->id,
            (string) $instance->name,
            $this->catalog->get_site_model($instance, $actionclass),
            $keysource,
        );
    }

    /**
     * Whether a budget, or the length of the text, could send this request elsewhere.
     *
     * A rule is in play when it is switched on and everything it asks of the request is
     * met except, at most, a budget or a length. Only the rules up to the one that
     * claimed the request are looked at: a rule below it would only be reached if that
     * one stopped applying, and that one is looked at too.
     *
     * @param evaluation_context $evaluation What the rules were told.
     * @param rule|null $chosen The rule that claimed the request, if one did.
     * @return bool[] Whether a budget could, and whether the length could.
     */
    protected function dependence(evaluation_context $evaluation, ?rule $chosen): array {
        $repository = new rule_repository($this->db);
        $trace = (new rule_evaluator($repository))->trace($evaluation, $this->now);
        $conditions = $repository->get_conditions_for(array_keys($trace));
        $chosenid = $chosen === null ? null : (int) $chosen->get('id');

        $budget = false;
        $length = false;
        foreach ($trace as $id => $entry) {
            if ($entry['active'] && array_diff($entry['unmet'], [self::BUDGET, self::LENGTH]) === []) {
                $types = array_keys($conditions[$id] ?? []);
                $budget = $budget || in_array(self::BUDGET, $types, true);
                $length = $length || in_array(self::LENGTH, $types, true);
            }
            if ((int) $id === $chosenid) {
                break;
            }
        }

        return [$budget, $length];
    }
}
