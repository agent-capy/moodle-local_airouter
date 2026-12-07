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

use core_ai\aiactions\generate_text;
use core_ai\aiactions\summarise_text;
use local_airouter\rule;
use local_airouter\setup\placement_check;

/**
 * Tests for the words a person is shown about where their requests go.
 *
 * @package    local_airouter
 * @copyright  2026 UDAGAWA Mitsuru
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(preview_formatter::class)]
final class preview_formatter_test extends \advanced_testcase {
    /**
     * The cells of the one row a route makes, as text.
     *
     * @param route_preview $preview The route.
     * @return string[] The cells.
     */
    protected static function row(route_preview $preview): array {
        $row = preview_formatter::table([$preview])->data[0];

        return array_map(
            static fn($cell): string => $cell instanceof \html_table_cell ? (string) $cell->text : (string) $cell,
            $row->cells,
        );
    }

    public function test_a_route_names_the_provider_the_model_and_the_payer_then_the_fallbacks(): void {
        $preview = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_USER),
            new route_step(5, 'sakura ai', 'gpt-oss-120b', rule::KEYSOURCE_USER),
        ]);

        $row = self::row($preview);

        $this->assertSame('Claude', $row[2]);
        $this->assertSame('claude-opus-5', $row[3]);
        $this->assertSame(get_string('routes:payer:user', 'local_airouter'), $row[4]);
        $this->assertStringStartsWith(get_string('routes:fallback:item', 'local_airouter', (object) [
            'provider' => 'sakura ai',
            'model' => 'gpt-oss-120b',
            'payer' => get_string('routes:payer:user', 'local_airouter'),
        ]), $row[5]);
    }

    public function test_the_next_target_of_a_brought_key_is_said_not_to_follow_a_refused_key(): void {
        $brought = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_COURSE),
            new route_step(5, 'sakura ai', 'gpt-oss-120b', rule::KEYSOURCE_COURSE),
        ]);
        $site = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_SITE),
            new route_step(5, 'sakura ai', 'gpt-oss-120b', rule::KEYSOURCE_SITE),
        ]);
        $alone = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_USER),
        ]);
        $refused = get_string('routes:fallback:brought', 'local_airouter');

        // The router stops when a provider turns a brought key down, and tries the next
        // target only for other failures; the site's own key is not stopped that way.
        $this->assertStringContainsString($refused, self::row($brought)[5]);
        $this->assertStringNotContainsString($refused, self::row($site)[5]);
        $this->assertSame(get_string('routes:fallback:none', 'local_airouter'), self::row($alone)[5]);
    }

    public function test_names_given_on_the_site_are_shown_as_text(): void {
        $preview = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_MOODLE, [
            new route_step(4, '<b>Lab</b>', 'm<1>', rule::KEYSOURCE_SITE),
        ]);

        $row = self::row($preview);

        $this->assertSame('&lt;b&gt;Lab&lt;/b&gt;', $row[2]);
        $this->assertSame('m&lt;1&gt;', $row[3]);
        $this->assertSame(get_string('routes:fallback:none', 'local_airouter'), $row[5]);
    }

    public function test_a_model_the_settings_do_not_name_is_said_to_be_the_providers(): void {
        $preview = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_MOODLE, [
            new route_step(4, 'Azure', null, rule::KEYSOURCE_SITE),
        ]);

        $this->assertSame(get_string('routes:model:unknown', 'local_airouter'), self::row($preview)[3]);
    }

    public function test_a_request_sent_nowhere_says_why_across_the_row(): void {
        $preview = new route_preview(
            generate_text::class,
            'aiplacement_editor',
            route_preview::STATE_NOWHERE,
            reason: route_preview::REASON_DECLINED,
        );

        $row = preview_formatter::table([$preview])->data[0]->cells;

        $this->assertCount(3, $row);
        $this->assertSame(4, $row[2]->colspan);
        $this->assertSame(get_string('routes:reason:declined', 'local_airouter'), $row[2]->text);
    }

    public function test_an_action_not_offered_says_why_in_the_persons_words(): void {
        $preview = new route_preview(
            generate_text::class,
            'aiplacement_editor',
            route_preview::STATE_NOTOFFERED,
            notoffered: [placement_check::NO_CAPABILITY, route_preview::OFF_IN_CONTEXT],
        );

        $this->assertSame(get_string('routes:notoffered', 'local_airouter', implode(' ', [
            get_string('routes:notoffered:nocapability', 'local_airouter'),
            get_string('routes:notoffered:context', 'local_airouter'),
        ])), self::row($preview)[2]);
    }

    public function test_every_reason_and_problem_has_words(): void {
        $manager = get_string_manager();
        foreach (['declined', 'budgetspent', 'unreadablekey', 'notarget', 'noprocessor', 'noprovider'] as $reason) {
            $this->assertTrue($manager->string_exists('routes:reason:' . $reason, 'local_airouter'), $reason);
        }
        $constants = (new \ReflectionClass(placement_check::class))->getConstants();
        foreach ([...array_values($constants), route_preview::OFF_IN_CONTEXT] as $problem) {
            $this->assertTrue($manager->string_exists('routes:notoffered:' . $problem, 'local_airouter'), $problem);
        }
    }

    public function test_notes_are_given_only_for_what_is_on_the_page(): void {
        $url = new \moodle_url('/local/airouter/keys.php');
        $plain = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_SITE),
        ]);

        $this->assertSame([], preview_formatter::notes([$plain], $url));

        $own = new route_preview(summarise_text::class, 'aiplacement_courseassist', route_preview::STATE_ROUTER, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_USER),
        ], budgetdependent: true);
        $moodle = new route_preview(generate_text::class, 'aiplacement_editor', route_preview::STATE_MOODLE, [
            new route_step(4, 'Claude', 'claude-opus-5', rule::KEYSOURCE_SITE),
        ]);

        $this->assertSame([
            get_string('routes:note:moodle', 'local_airouter', s(generate_text::get_name())),
            get_string('routes:note:budget', 'local_airouter'),
            get_string('routes:note:brought', 'local_airouter'),
            get_string('routes:note:ownkey', 'local_airouter', $url->out()),
        ], preview_formatter::notes([$own, $moodle], $url));
    }
}
