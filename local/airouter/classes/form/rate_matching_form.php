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

namespace local_airouter\form;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/formslib.php');

/**
 * Says how the rates are matched to the model a provider reports.
 *
 * Kept apart from the token estimation settings, which can never change where a
 * request goes. This one can: it decides whether a request has a cost at all, and a
 * budget in money or a limit on somebody's key is measured in those costs.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class rate_matching_form extends \moodleform {
    #[\Override]
    protected function definition(): void {
        $mform = $this->_form;

        $mform->addElement(
            'advcheckbox',
            'matchundated',
            get_string('rates:matchundated', 'local_airouter'),
            get_string('rates:matchundated:label', 'local_airouter'),
        );
        $mform->setType('matchundated', PARAM_BOOL);
        $mform->addHelpButton('matchundated', 'rates:matchundated', 'local_airouter');

        $this->add_action_buttons(false, get_string('savechanges'));
    }
}
