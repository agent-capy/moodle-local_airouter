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

use local_airouter\rule;

/**
 * Where one person's request for one action, from one placement, would go now.
 *
 * It is an expectation, not a promise. Budgets are spent, rules switched on and off and
 * keys turned down by the provider, and none of that is known until a request is made.
 * What it does promise is that it was worked out by the same code a request is.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class route_preview {
    /** @var string The router decides, by the site's rules. */
    public const STATE_ROUTER = 'router';

    /** @var string Moodle decides, by its provider order. */
    public const STATE_MOODLE = 'moodle';

    /** @var string The request would not be answered. */
    public const STATE_NOWHERE = 'nowhere';

    /** @var string The person would not be offered the action here at all. */
    public const STATE_NOTOFFERED = 'notoffered';

    /** @var string No rule claimed it and the site declines what no rule claims. */
    public const REASON_DECLINED = 'declined';

    /** @var string A budget that would have carried it has been spent. */
    public const REASON_BUDGETSPENT = 'budgetspent';

    /** @var string A key it would be paid with is registered and cannot be read. */
    public const REASON_UNREADABLEKEY = 'unreadablekey';

    /** @var string The router has nowhere it could send it. */
    public const REASON_NOTARGET = 'notarget';

    /** @var string The router is asked to answer an action it has no code for. */
    public const REASON_NOPROCESSOR = 'noprocessor';

    /** @var string Moodle has no provider set up for the action. */
    public const REASON_NOPROVIDER = 'noprovider';

    /** @var string AI is switched off where the request would be made. */
    public const OFF_IN_CONTEXT = 'context';

    /**
     * Constructor.
     *
     * @param string $actionclass The action.
     * @param string $placement The placement it would be asked from.
     * @param string $state One of the STATE_ constants.
     * @param route_step[] $steps Where it would be sent, in the order tried.
     * @param string|null $reason One of the REASON_ constants, when it would not be answered.
     * @param string[] $notoffered Why the action is not offered here: placement_check
     *                             problems, or OFF_IN_CONTEXT.
     * @param bool $budgetdependent Whether a budget could change where it goes.
     * @param bool $lengthdependent Whether the length of the text could change where it goes.
     */
    public function __construct(
        /** @var string The action. */
        public readonly string $actionclass,
        /** @var string The placement. */
        public readonly string $placement,
        /** @var string The state. */
        public readonly string $state,
        /** @var route_step[] Where it would be sent. */
        public readonly array $steps = [],
        /** @var string|null Why it would not be answered. */
        public readonly ?string $reason = null,
        /** @var string[] Why it is not offered here. */
        public readonly array $notoffered = [],
        /** @var bool Whether a budget could change it. */
        public readonly bool $budgetdependent = false,
        /** @var bool Whether the length of the text could change it. */
        public readonly bool $lengthdependent = false,
    ) {
    }

    /**
     * Where the request would be sent first.
     *
     * @return route_step|null The step, or null when it would be sent nowhere.
     */
    public function get_first(): ?route_step {
        return $this->steps[0] ?? null;
    }

    /**
     * Where it would be sent if the first provider failed, in the order tried.
     *
     * @return route_step[] The steps after the first.
     */
    public function get_fallbacks(): array {
        return array_slice($this->steps, 1);
    }

    /**
     * Whether any step is paid with a key somebody brought.
     *
     * @return bool True when a course key or the person's own key would pay.
     */
    public function uses_brought_key(): bool {
        foreach ($this->steps as $step) {
            if ($step->keysource !== rule::KEYSOURCE_SITE) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the person's own key would pay at any step.
     *
     * @return bool True when it would.
     */
    public function uses_own_key(): bool {
        foreach ($this->steps as $step) {
            if ($step->keysource === rule::KEYSOURCE_USER) {
                return true;
            }
        }

        return false;
    }
}
