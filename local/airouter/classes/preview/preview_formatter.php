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

use local_airouter\managed_policy;
use local_airouter\rule;

/**
 * Puts the routes of one person in one course into words.
 *
 * Written for the person who asks, not for an administrator: it names the provider and
 * the model and says whose key pays, and leaves out the rules, the budgets and the
 * settings that led there, which are the administrator's to read on their own screens.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class preview_formatter {
    /**
     * The routes as a table, one row per action and placement.
     *
     * @param route_preview[] $previews The routes.
     * @return \html_table The table.
     */
    public static function table(array $previews): \html_table {
        $table = new \html_table();
        $table->attributes['class'] = 'generaltable';
        $table->head = [
            get_string('routes:action', 'local_airouter'),
            get_string('routes:placement', 'local_airouter'),
            get_string('routes:provider', 'local_airouter'),
            get_string('routes:model', 'local_airouter'),
            get_string('routes:payer', 'local_airouter'),
            get_string('routes:fallback', 'local_airouter'),
        ];

        foreach ($previews as $preview) {
            $row = [
                s(managed_policy::label_for($preview->actionclass)),
                s(get_string('pluginname', $preview->placement)),
            ];
            $first = $preview->get_first();
            if ($first === null) {
                // One sentence across the columns a route would have filled.
                $cell = new \html_table_cell(self::why_nowhere($preview));
                $cell->colspan = 4;
                $row[] = $cell;
            } else {
                $row[] = s($first->provider);
                $row[] = self::model($first);
                $row[] = self::payer($first->keysource);
                $row[] = self::fallbacks($preview);
            }
            $table->data[] = new \html_table_row($row);
        }

        return $table;
    }

    /**
     * What the person should also know, for the routes shown.
     *
     * Each note is given only when one of the routes it is about is on the page. A page
     * that always carried every warning would be read as boilerplate.
     *
     * @param route_preview[] $previews The routes.
     * @param \moodle_url $keysurl Where the person tries their own keys.
     * @return string[] The notes, as HTML.
     */
    public static function notes(array $previews, \moodle_url $keysurl): array {
        $notes = [];
        $moodle = [];
        foreach ($previews as $preview) {
            if ($preview->state === route_preview::STATE_MOODLE) {
                $moodle[$preview->actionclass] = managed_policy::label_for($preview->actionclass);
            }
        }
        if ($moodle !== []) {
            $notes[] = get_string('routes:note:moodle', 'local_airouter', s(implode(', ', $moodle)));
        }

        if (self::any($previews, static fn(route_preview $preview): bool => $preview->budgetdependent)) {
            $notes[] = get_string('routes:note:budget', 'local_airouter');
        }
        if (self::any($previews, static fn(route_preview $preview): bool => $preview->lengthdependent)) {
            $notes[] = get_string('routes:note:length', 'local_airouter');
        }
        if (self::any($previews, static fn(route_preview $preview): bool => $preview->uses_brought_key())) {
            $notes[] = get_string('routes:note:brought', 'local_airouter');
        }
        if (self::any($previews, static fn(route_preview $preview): bool => $preview->uses_own_key())) {
            $notes[] = get_string('routes:note:ownkey', 'local_airouter', $keysurl->out());
        }

        return $notes;
    }

    /**
     * Whose key pays, in the words of the person asking.
     *
     * @param string $keysource One of the rule key sources.
     * @return string The words.
     */
    public static function payer(string $keysource): string {
        return match ($keysource) {
            rule::KEYSOURCE_USER => get_string('routes:payer:user', 'local_airouter'),
            rule::KEYSOURCE_COURSE => get_string('routes:payer:course', 'local_airouter'),
            default => get_string('routes:payer:site', 'local_airouter'),
        };
    }

    /**
     * The model a step would ask for.
     *
     * @param route_step $step The step.
     * @return string The model, escaped, or words saying the provider decides.
     */
    public static function model(route_step $step): string {
        return $step->model === null ? get_string('routes:model:unknown', 'local_airouter') : s($step->model);
    }

    /**
     * Where the request would be sent if the first provider failed.
     *
     * The next provider is tried when the first fails, with one exception the router
     * makes on purpose: a brought key the provider refuses ends the request there.
     *
     * @param route_preview $preview The route.
     * @return string The providers in the order tried, as HTML.
     */
    protected static function fallbacks(route_preview $preview): string {
        $items = [];
        foreach ($preview->get_fallbacks() as $step) {
            $items[] = get_string('routes:fallback:item', 'local_airouter', (object) [
                'provider' => s($step->provider),
                'model' => self::model($step),
                'payer' => self::payer($step->keysource),
            ]);
        }

        if ($items === []) {
            return get_string('routes:fallback:none', 'local_airouter');
        }

        $fallbacks = implode(' &rarr; ', $items);
        // A brought key that the provider turns down ends the request: the next target
        // is tried only for other failures. Said on the row, because the row is where the
        // next target is named.
        if ($preview->uses_brought_key()) {
            $fallbacks .= ' ' . \html_writer::tag('em', get_string('routes:fallback:brought', 'local_airouter'));
        }

        return $fallbacks;
    }

    /**
     * Why a request would be sent nowhere, or why the action is not offered.
     *
     * @param route_preview $preview The route.
     * @return string The sentence, as HTML.
     */
    protected static function why_nowhere(route_preview $preview): string {
        if ($preview->state === route_preview::STATE_NOTOFFERED) {
            $why = array_map(
                static fn(string $problem): string => get_string('routes:notoffered:' . $problem, 'local_airouter'),
                $preview->notoffered,
            );

            return get_string('routes:notoffered', 'local_airouter', implode(' ', $why));
        }

        return get_string('routes:reason:' . ($preview->reason ?? route_preview::REASON_NOTARGET), 'local_airouter');
    }

    /**
     * Whether any route has a property.
     *
     * @param route_preview[] $previews The routes.
     * @param callable $test The property.
     * @return bool True when one has it.
     */
    protected static function any(array $previews, callable $test): bool {
        foreach ($previews as $preview) {
            if ($test($preview)) {
                return true;
            }
        }

        return false;
    }
}
