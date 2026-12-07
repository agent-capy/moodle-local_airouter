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

namespace local_airouter\setup;

/**
 * Whether one person, in one place, would be offered the button for an action.
 *
 * Moodle decides this, not the router: Moodle's own placements show a button when the
 * placement is switched on, the person holds the placement's capability for that
 * action where they are, some provider is set up for the action, and the placement has
 * the action switched on. The same four questions are asked here about the person the
 * administrator chose, rather than about the administrator looking at the page.
 *
 * Only Moodle's own placements are known to work this way. Whether a person has
 * accepted the AI policy is asked later, when they use the button, and is not part of
 * this.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class placement_check {
    /** @var string The placement is switched off. */
    public const PLACEMENT_OFF = 'placementoff';

    /** @var string The placement does not offer the action. */
    public const NOT_OFFERED = 'notoffered';

    /** @var string The person lacks the placement's capability for the action there. */
    public const NO_CAPABILITY = 'nocapability';

    /** @var string No provider is set up for the action. */
    public const NO_PROVIDER = 'noprovider';

    /** @var string The placement has the action switched off. */
    public const ACTION_OFF = 'actionoff';

    /**
     * Why the button would not be shown, or nothing when it would.
     *
     * @param string $placement The placement component, such as aiplacement_editor.
     * @param string $actionclass The action.
     * @param \context $context Where the person would be.
     * @param int $userid The person.
     * @return string[] Reasons, in words for an administrator; empty when the button would be shown.
     */
    public static function reasons(string $placement, string $actionclass, \context $context, int $userid): array {
        return array_map(
            static fn(string $problem): string => $problem === self::NO_CAPABILITY
                ? get_string('ruletest:button:nocapability', 'local_airouter', self::capability($placement, $actionclass))
                : get_string('ruletest:button:' . $problem, 'local_airouter'),
            self::problems($placement, $actionclass, $context, $userid),
        );
    }

    /**
     * The same answer, as constants, for a screen that puts it in its own words.
     *
     * @param string $placement The placement component, such as aiplacement_editor.
     * @param string $actionclass The action.
     * @param \context $context Where the person would be.
     * @param int $userid The person.
     * @return string[] Some of the constants above; empty when the button would be shown.
     */
    public static function problems(string $placement, string $actionclass, \context $context, int $userid): array {
        [$type, $name] = \core_component::normalize_component($placement);
        $plugininfo = \core_plugin_manager::resolve_plugininfo_class($type);
        if (!$plugininfo::is_plugin_enabled($name)) {
            return [self::PLACEMENT_OFF];
        }

        $capability = self::capability($placement, $actionclass);
        if (!get_capability_info($capability)) {
            return [self::NOT_OFFERED];
        }

        $manager = \core\di::get(\core_ai\manager::class);
        $problems = [];
        if (!has_capability($capability, $context, $userid)) {
            $problems[] = self::NO_CAPABILITY;
        }
        if (!$manager->is_action_available($actionclass)) {
            $problems[] = self::NO_PROVIDER;
        }
        if (!$manager->is_action_enabled($placement, $actionclass)) {
            $problems[] = self::ACTION_OFF;
        }

        return $problems;
    }

    /**
     * The capability a placement asks for before it offers an action.
     *
     * @param string $placement The placement component.
     * @param string $actionclass The action.
     * @return string The capability name.
     */
    protected static function capability(string $placement, string $actionclass): string {
        [$type, $name] = \core_component::normalize_component($placement);

        return "{$type}/{$name}:" . $actionclass::get_basename();
    }
}
