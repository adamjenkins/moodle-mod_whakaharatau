<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_whakaharatau\local;

use context_module;
use mod_whakaharatau\form\fade_slider;
use mod_whakaharatau\output\player;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Tests of the picture size (fitted or a set width) and of the card with no picture.
 *
 * @package    mod_whakaharatau
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(instance_settings::class)]
#[CoversClass(fade_slider::class)]
#[CoversClass(player::class)]
final class picture_size_test extends \advanced_testcase {
    /**
     * Load lib.php.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/whakaharatau/lib.php');
        parent::setUpBeforeClass();
    }

    /**
     * A course and an activity.
     *
     * @param array $settings instance settings
     * @return array [course, instance record, cmid]
     */
    private function setup_activity(array $settings = []): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course(['summary' => '']);
        $created = $this->getDataGenerator()->create_module('whakaharatau', ['course' => $course->id] + $settings);
        return [$course, $DB->get_record('whakaharatau', ['id' => $created->id], '*', MUST_EXIST), (int) $created->cmid];
    }

    /**
     * The start screen's data and its rendered HTML.
     *
     * @param \stdClass $course course
     * @param \stdClass $instance whakaharatau record
     * @param int $cmid course module id
     * @return array [template data, HTML]
     */
    private function render_start(\stdClass $course, \stdClass $instance, int $cmid): array {
        global $PAGE;
        $renderer = $PAGE->get_renderer('core');
        $cm = get_fast_modinfo($course)->get_cm($cmid);
        $data = (new player($instance, $cm, false))->export_for_template($renderer);
        return [$data, $renderer->render_from_template('mod_whakaharatau/player', $data)];
    }

    /**
     * Built in, the picture is fitted (60% at most); the site's defaults replace that for new activities.
     *
     * @return void
     */
    public function test_defaults(): void {
        $this->resetAfterTest();
        [, $instance] = $this->setup_activity();
        $this->assertEquals([1, 60], [$instance->picturefit, $instance->picturewidth]);

        set_config('picturefit', 0, 'whakaharatau');
        set_config('picturewidth', 45, 'whakaharatau');
        $defaults = instance_settings::get_defaults();
        $this->assertSame([0, 45], [$defaults['picturefit'], $defaults['picturewidth']]);
        [, $second] = $this->setup_activity(['picturefit' => $defaults['picturefit'],
            'picturewidth' => $defaults['picturewidth']]);
        $this->assertEquals([0, 45], [$second->picturefit, $second->picturewidth]);
    }

    /**
     * A set width is kept between 20% and 80%; a fitted picture grows to 60% whatever width is stored.
     *
     * @return void
     */
    public function test_range_and_player_values(): void {
        $this->resetAfterTest();
        [, $instance] = $this->setup_activity(['picturefit' => 0, 'picturewidth' => 95]);
        $this->assertEquals(80, $instance->picturewidth);
        [, $instance] = $this->setup_activity(['picturefit' => 0, 'picturewidth' => 3]);
        $this->assertEquals(20, $instance->picturewidth);

        $set = instance_settings::get_picture_size((object) ['picturefit' => 0, 'picturewidth' => 35]);
        $this->assertSame(['picturefit' => false, 'picturewidth' => 35], $set);
        $fitted = instance_settings::get_picture_size((object) ['picturefit' => 1, 'picturewidth' => 35]);
        $this->assertSame(['picturefit' => true, 'picturewidth' => 60], $fitted);
        // A record from before the setting (no columns yet): fitted.
        $this->assertTrue(instance_settings::get_picture_size((object) [])['picturefit']);

        foreach (['20', '55', '80'] as $good) {
            $this->assertNull(fade_slider::validate($good, 20, 80), $good);
        }
        foreach (['19', '81', '', 'abc', '5.5', '-30'] as $bad) {
            $this->assertSame('Enter a whole number from 20 to 80.', fade_slider::validate($bad, 20, 80), $bad);
        }
        // The fade fields keep their own range and message.
        $this->assertSame('Enter a whole number from 0 to 50.', fade_slider::validate('51'));
        $this->assertNull(fade_slider::validate('0'));
    }

    /**
     * The player carries the size as a class and a custom property; with no picture the card has no picture column.
     *
     * @return void
     */
    public function test_rendered_player(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $this->setAdminUser();
        [$course, $instance, $cmid] = $this->setup_activity(['picturefit' => 0, 'picturewidth' => 42]);

        // No slides and no cover: no figure, and the text takes the whole card.
        [$data, $html] = $this->render_start($course, $instance, $cmid);
        $this->assertSame([false, 42], [$data['picturefit'], $data['picturewidth']]);
        $this->assertStringContainsString('mod-whakaharatau-picture-set', $html);
        $this->assertStringContainsString('--mwh-picture-width: 42%;', $html);
        $this->assertStringContainsString('mod-whakaharatau-start mod-whakaharatau-nopicture', $html);
        $this->assertStringNotContainsString('mod-whakaharatau-figure', $html);
        $this->assertStringNotContainsString('[[', $html);

        // A cover: the figure is back.
        $modgen = $this->getDataGenerator()->get_plugin_generator('mod_whakaharatau');
        slides::save_file_from_string(context_module::instance($cmid), slides::AREA_COVER, 0, $modgen->get_png());
        [, $html] = $this->render_start($course, $instance, $cmid);
        $this->assertStringContainsString('mod-whakaharatau-figure', $html);
        $this->assertStringNotContainsString('mod-whakaharatau-nopicture', $html);

        // Fitted.
        $instance->picturefit = 1;
        [, $html] = $this->render_start($course, $instance, $cmid);
        $this->assertStringContainsString('mod-whakaharatau-picture-fit', $html);
        $this->assertStringContainsString('--mwh-picture-width: 60%;', $html);
    }

    /**
     * A slide renders its figure only when it has a picture; the status line is hidden from screen readers, which
     * hear the full result from the live region.
     *
     * @return void
     */
    public function test_rendered_slide(): void {
        global $PAGE;
        $this->resetAfterTest();
        $PAGE->set_url('/');
        $renderer = $PAGE->get_renderer('core');
        $context = [
            'idprefix' => 'mod-whakaharatau-1', 'slideid' => 5, 'slidelabel' => 'Slide 1 of 1', 'showprogress' => 0,
            'number' => 1, 'count' => 1, 'percent' => 100, 'imageurl' => '', 'alttext' => '', 'fadeside' => 15,
            'fadebottom' => 10, 'prompthtml' => '', 'promptlang' => '', 'promptaudiourl' => '', 'exitlabel' => 'Exit',
            'nextlabel' => 'Next slide', 'options' => [],
        ];
        $html = $renderer->render_from_template('mod_whakaharatau/player_slide', $context);
        $this->assertStringContainsString('mod-whakaharatau-nopicture', $html);
        $this->assertStringNotContainsString('mod-whakaharatau-figure', $html);
        $this->assertMatchesRegularExpression('/data-region="status" aria-hidden="true"/', $html);

        $context['imageurl'] = 'https://example.com/a.png';
        $html = $renderer->render_from_template('mod_whakaharatau/player_slide', $context);
        $this->assertStringContainsString('mod-whakaharatau-figure', $html);
        $this->assertStringNotContainsString('mod-whakaharatau-nopicture', $html);
    }

    /**
     * The short results shown to sighted learners are the te reo phrases the client chose (GitHub issue #4).
     *
     * @return void
     */
    public function test_short_result_strings(): void {
        $this->assertSame('Āe, tika ka pai', get_string('statuscorrect', 'mod_whakaharatau'));
        $this->assertSame('Kāo, tēnā anō', get_string('statuswrong', 'mod_whakaharatau'));
        $this->assertSame('Kāo', get_string('statuswrongfinal', 'mod_whakaharatau'));
    }
}
