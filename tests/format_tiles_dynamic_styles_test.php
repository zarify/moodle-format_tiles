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

/**
 * Unit tests for the Tiles dynamic CSS output.
 *
 * @package    format_tiles
 * @copyright  2026 David Watson {@link http://evolutioncode.uk}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace format_tiles;

defined('MOODLE_INTERNAL') || die();

/**
 * Unit tests for the Tiles dynamic CSS output.
 *
 * @package    format_tiles
 * @copyright  2026 David Watson {@link http://evolutioncode.uk}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\format_tiles\local\dynamic_styles::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\format_tiles\hooks\output\standard_head_html_prepend::class)]
final class format_tiles_dynamic_styles_test extends \advanced_testcase {
    /**
     * The custom CSS admin setting is rendered inside a style element, so it must not be able
     * to close that element (or the surrounding script) and inject markup.
     */
    public function test_customcss_cannot_break_out_of_style_tag(): void {
        global $OUTPUT;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['format' => 'tiles'], ['createsections' => true]);
        set_config(
            'customcss',
            'body { color: red; }</style><script>alert(1)</script>',
            'format_tiles'
        );

        $css = $OUTPUT->render_from_template(
            'format_tiles/dynamic_styles',
            \format_tiles\local\dynamic_styles::data_for_template($course->id)
        );

        $this->assertStringContainsString('body { color: red; }', $css);
        $this->assertFalse(stripos($css, '</style'));
        $this->assertFalse(stripos($css, '</script'));
    }

    /**
     * The palette must repoint the high contrast text colour in dark mode, so tiles stay readable.
     */
    public function test_dark_mode_palette_repoints_high_contrast_text(): void {
        global $OUTPUT;
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course(['format' => 'tiles'], ['createsections' => true]);

        $css = $OUTPUT->render_from_template(
            'format_tiles/dynamic_styles',
            \format_tiles\local\dynamic_styles::data_for_template($course->id)
        );

        $this->assertStringContainsString('[data-bs-theme="dark"]', $css);
        $this->assertStringContainsString('--format-tiles-high-contrast-black: #f8f9fa', $css);
        $this->assertMatchesRegularExpression('/--format-tiles-colour: rgb\(/', $css);
    }

    /**
     * Dynamic CSS rendering must work directly via get_tiles_dynamic_css() using the namespaced Mustache engine.
     */
    public function test_get_tiles_dynamic_css_renders_course_styles(): void {
        global $PAGE;
        $this->resetAfterTest();

        set_config('followthemecolour', 0, 'format_tiles');
        set_config('customcss', '.custom-rule { opacity: 1; }</style><script>alert(1)</script>', 'format_tiles');

        $course = $this->getDataGenerator()->create_course(
            ['format' => 'tiles', 'basecolour' => '#009681'],
            ['createsections' => true]
        );
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);

        $css = \format_tiles\local\dynamic_styles::get_tiles_dynamic_css();

        $this->assertStringContainsString('--format-tiles-colour-elems: 0,150,129;', $css);
        $this->assertStringContainsString('--format-tiles-colour: rgb(0,150,129);', $css);
        $this->assertStringContainsString('[data-bs-theme="dark"]', $css);
        $this->assertStringContainsString('.custom-rule { opacity: 1; }', $css);
        $this->assertFalse(stripos($css, '</style'));
        $this->assertFalse(stripos($css, '</script'));
    }

    /**
     * The standard_head_html_prepend hook must inject the dynamic style tag on a tiles course page.
     */
    public function test_standard_head_html_prepend_injects_dynamic_css(): void {
        global $PAGE;
        $this->resetAfterTest();

        set_config('followthemecolour', 0, 'format_tiles');

        $course = $this->getDataGenerator()->create_course(
            ['format' => 'tiles', 'basecolour' => '#009681'],
            ['createsections' => true]
        );
        $PAGE = new \moodle_page();
        $PAGE->set_course($course);
        $PAGE->set_url('/course/view.php', ['id' => $course->id]);

        $hook = new \core\hook\output\before_standard_head_html_generation($PAGE->get_renderer('core'));
        \format_tiles\hooks\output\standard_head_html_prepend::callback($hook);

        $output = $hook->get_output();
        $this->assertStringContainsString('<style id="format-tiles-dynamic-css">', $output);
        $this->assertStringContainsString('--format-tiles-colour: rgb(0,150,129);', $output);
    }

    /**
     * Dynamic styles must not depend on legacy Mustache v2 class aliases (e.g. Mustache_Engine).
     *
     * Moodle 5.2+ bundles Mustache 3 under the Mustache\ namespace and core_component does not load
     * mustache/src/compat.php, so legacy Mustache_* aliases fail on production installs without Composer's vendor/.
     */
    public function test_dynamic_styles_does_not_use_legacy_mustache_class_aliases(): void {
        $this->assertTrue(class_exists(\Mustache\Engine::class));

        $reflection = new \ReflectionClass(\format_tiles\local\dynamic_styles::class);
        $tokens = token_get_all(file_get_contents($reflection->getFileName()));
        $legacyreferences = [];

        foreach ($tokens as $token) {
            if (!is_array($token)) {
                continue;
            }
            if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
                if (preg_match('/(?:^|\\\\)Mustache_/', $token[1])) {
                    $legacyreferences[] = $token[1] . ' (line ' . $token[2] . ')';
                }
            }
        }

        $this->assertSame(
            [],
            $legacyreferences,
            'dynamic_styles.php must use namespaced \\Mustache\\* classes instead of legacy aliases: '
                . implode(', ', $legacyreferences)
        );
    }
}
