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
 * One provider a request would be sent to, in the order it would be tried.
 *
 * Holds what a person may be shown and nothing else. The instance a step was read from
 * may carry a decrypted key, so the instance itself is not kept.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class route_step {
    /**
     * Constructor.
     *
     * @param int $providerid The provider instance.
     * @param string $provider Its name, as the administrator gave it.
     * @param string|null $model The model it would be asked for, or null when its
     *                           settings name none.
     * @param string $keysource Whose key would pay, one of the rule key sources.
     */
    public function __construct(
        /** @var int The provider instance. */
        public readonly int $providerid,
        /** @var string Its name. */
        public readonly string $provider,
        /** @var string|null The model. */
        public readonly ?string $model,
        /** @var string Whose key would pay. */
        public readonly string $keysource,
    ) {
    }
}
