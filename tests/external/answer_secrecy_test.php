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

namespace mod_whakaharatau\external;

use core_external\external_api;
use mod_whakaharatau\local\attempt;
use mod_whakaharatau\local\instance_settings;
use mod_whakaharatau\local\slides;
use PHPUnit\Framework\Attributes\CoversClass;

/**
 * Walks whole attempts through the web service layer and checks that no response reveals the correct
 * option of a slide before that slide is finished, and that writes need the attempt capability.
 *
 * @package    mod_whakaharatau
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
#[CoversClass(start_attempt::class)]
#[CoversClass(get_attempt_state::class)]
#[CoversClass(submit_answer::class)]
#[CoversClass(finish_attempt::class)]
#[CoversClass(player_api::class)]
final class answer_secrecy_test extends \core_external\tests\externallib_testcase {
    /**
     * A course, an activity with three 4-option slides and a student.
     *
     * @param array $settings instance settings
     * @return array [course, instance, student]
     */
    private function setup_activity(array $settings): array {
        $generator = $this->getDataGenerator();
        $course = $generator->create_course(['summary' => '']);
        $instance = $generator->create_module('whakaharatau', ['course' => $course->id] + $settings);
        /** @var \mod_whakaharatau_generator $modgen */
        $modgen = $generator->get_plugin_generator('mod_whakaharatau');
        foreach ([0, 2, 3] as $correct) {
            $modgen->create_slide(['whakaharatauid' => $instance->id, 'options' => 4, 'correct' => $correct]);
        }
        $student = $generator->create_and_enrol($course, 'student');
        return [$course, $instance, $student];
    }

    /**
     * Assert that a cleaned response says nothing about the correct option of the unfinished slides.
     *
     * @param array $response cleaned response with 'state' and optionally 'slides'
     * @param int[] $finished ids of slides finished so far
     * @return void
     */
    private function assert_no_leak(array $response, array $finished): void {
        foreach ($response['state']['slides'] as $slide) {
            if (in_array($slide['slideid'], $finished, true)) {
                continue;
            }
            $this->assertNull($slide['correct'], 'unfinished slide ' . $slide['slideid']);
            foreach ($slide['options'] as $option) {
                $this->assertContains($option['state'], ['none', 'wrong', 'chosen']);
            }
        }
        foreach ($response['slides'] ?? [] as $slide) {
            $this->assertArrayNotHasKey('iscorrect', $slide);
            foreach ($slide['options'] as $option) {
                $this->assertSame(['clip', 'number', 'audiourl', 'transcript'], array_keys($option));
            }
        }
        $this->assertStringNotContainsString('iscorrect', json_encode($response));
    }

    /**
     * Play a whole attempt through the externals: two wrong tries then the right one on each slide.
     *
     * @param array $settings instance settings
     * @return void
     */
    private function play_through(array $settings): void {
        [, $instance, $student] = $this->setup_activity($settings);
        $this->setUser($student);
        $response = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $attemptid = $response['state']['attemptid'];
        $finished = [];
        $this->assert_no_leak($response, $finished);

        $guard = 0;
        while (!$response['state']['finished'] && $guard++ < 20) {
            $state = $response['state'];
            $slide = $state['slides'][$state['position']];
            $correct = attempt::get_by_id($attemptid)->get_clip(slides::get_correct_optionid($slide['slideid']));
            $wrong = array_values(array_filter(
                array_column($slide['options'], 'clip'),
                fn($clip) => $clip !== $correct
            ));
            $done = false;
            foreach ([$wrong[0], $wrong[1], $correct] as $clip) {
                $response = external_api::clean_returnvalue(
                    submit_answer::execute_returns(),
                    submit_answer::execute($attemptid, $slide['slideid'], $clip)
                );
                if ($response['slidefinished']) {
                    $finished[] = $slide['slideid'];
                    $done = true;
                } else {
                    $this->assertNull($response['correctclip']);
                }
                $this->assert_no_leak($response, $finished);

                // A fresh state read agrees.
                $read = external_api::clean_returnvalue(
                    get_attempt_state::execute_returns(),
                    get_attempt_state::execute($attemptid, [])
                );
                $this->assert_no_leak($read, $finished);
                if ($done) {
                    break;
                }
            }
            if (!empty($response['summary']) || $response['state']['roundcomplete']) {
                break;
            }
        }
        $this->assertCount(3, $finished);
    }

    public function test_practice_never_leaks(): void {
        $this->resetAfterTest();
        $this->play_through([]);
    }

    public function test_test_with_three_tries_never_leaks(): void {
        $this->resetAfterTest();
        $this->play_through(['mode' => instance_settings::MODE_TEST, 'triesperslide' => 3,
            'slidescore' => instance_settings::SLIDESCORE_PARTIAL]);
    }

    public function test_writes_need_attempt_capability(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $student] = $this->setup_activity([]);
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $attemptid = $start['state']['attemptid'];
        $slide = $start['state']['slides'][0];

        $context = \context_module::instance($instance->cmid);
        $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/whakaharatau:attempt', CAP_PROHIBIT, $studentroleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->assertFalse(has_capability('mod/whakaharatau:attempt', $context, $student));

        try {
            submit_answer::execute($attemptid, $slide['slideid'], $slide['options'][0]['clip']);
            $this->fail('Exception expected for submit_answer');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        try {
            finish_attempt::execute($attemptid, false);
            $this->fail('Exception expected for finish_attempt');
        } catch (\required_capability_exception $e) {
            $this->assertSame('nopermissions', $e->errorcode);
        }
        // Reading the state stays possible (view only).
        $read = get_attempt_state::execute($attemptid, []);
        $this->assertSame($attemptid, $read['state']['attemptid']);
        $this->assertSame(0, $DB->count_records('whakaharatau_response', ['attemptid' => $attemptid]));
    }

    public function test_view_capability_needed(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $student] = $this->setup_activity([]);
        $context = \context_module::instance($instance->cmid);
        $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/whakaharatau:view', CAP_PROHIBIT, $studentroleid, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->setUser($student);
        // Without mod/whakaharatau:view the activity is not available to the user at all.
        $this->expectException(\moodle_exception::class);
        start_attempt::execute((int) $instance->cmid, false, 0);
    }

    /**
     * Every scalar value in a response.
     *
     * @param array $response response
     * @return array
     */
    private static function values(array $response): array {
        $values = [];
        array_walk_recursive($response, function ($value) use (&$values): void {
            $values[] = $value;
        });
        return $values;
    }

    /**
     * Option ids rise in the order the teacher entered the clips, so none may reach the learner: not as a value, and not
     * in the address of a clip.
     *
     * @return void
     */
    public function test_no_option_id_reaches_the_learner(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $student] = $this->setup_activity(['mode' => instance_settings::MODE_TEST]);
        $optionids = array_map('intval', $DB->get_fieldset_sql(
            'SELECT o.id FROM {whakaharatau_option} o JOIN {whakaharatau_slide} s ON s.id = o.slideid
              WHERE s.whakaharatauid = ?',
            [$instance->id]
        ));
        $this->assertCount(12, $optionids);
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $attemptid = $start['state']['attemptid'];
        $this->assertCount(4, $start['slides'][0]['options']);
        $values = self::values($start);
        foreach ($optionids as $optionid) {
            $this->assertNotContains($optionid, $values, 'option id sent as a value');
            $this->assertDoesNotMatchRegularExpression(
                '~/' . $optionid . '(/|"|$)~m',
                implode("\n", array_filter($values, 'is_string')),
                'option id in an address'
            );
        }

        // Nor after an answer, nor in the review.
        $slide = $start['state']['slides'][0];
        $answered = external_api::clean_returnvalue(
            submit_answer::execute_returns(),
            submit_answer::execute($attemptid, $slide['slideid'], $slide['options'][0]['clip'])
        );
        $finished = external_api::clean_returnvalue(
            finish_attempt::execute_returns(),
            finish_attempt::execute($attemptid, true)
        );
        $this->assertCount(3, $finished['review']);
        $this->assertSame([$slide['options'][0]['clip']], $finished['review'][0]['chosen']);
        $this->assertNotNull($finished['review'][0]['correctclip']);
        $this->assertSame([], array_intersect($optionids, array_filter(self::values($answered), 'is_int')));
        $this->assertSame([], array_intersect($optionids, array_filter(self::values($finished), 'is_int')));
    }

    /**
     * Transcripts shown before answering are listed in the learner's order, not the teacher's.
     *
     * @return void
     */
    public function test_transcripts_after_an_answer_keep_the_learners_order(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $student] = $this->setup_activity(['transcriptsbefore' => 1]);
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $attemptid = $start['state']['attemptid'];
        $slideid = $start['state']['slides'][0]['slideid'];
        // A known order that is not the teacher's.
        $reversed = array_reverse(array_map('intval', array_keys(slides::get_options($slideid))));
        $orders = json_decode($DB->get_field('whakaharatau_attempt', 'optionorder', ['id' => $attemptid]), true);
        $orders[(string) $slideid] = $reversed;
        $DB->set_field('whakaharatau_attempt', 'optionorder', json_encode($orders), ['id' => $attemptid]);

        $transcripts = attempt::get_by_id($attemptid)->get_visible_transcripts($slideid);
        $this->assertSame($reversed, array_column($transcripts, 'optionid'));
    }

    /**
     * A clip removed during an attempt does not move the learner's choice to another clip.
     *
     * @return void
     */
    public function test_removed_clip_does_not_shift_the_choice(): void {
        global $DB;
        $this->resetAfterTest();
        [, $instance, $student] = $this->setup_activity(['optionorder' => 0, 'shuffle' => 0]);
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $slide = $start['state']['slides'][0];
        $options = array_values(slides::get_options($slide['slideid']));
        slides::delete_option(\context_module::instance($instance->cmid), (int) $options[1]->id);

        submit_answer::execute($start['state']['attemptid'], $slide['slideid'], $slide['options'][2]['clip']);
        $this->assertSame(
            (int) $options[2]->id,
            (int) $DB->get_field('whakaharatau_response', 'optionid', ['attemptid' => $start['state']['attemptid']])
        );
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('errorwrongslide', 'mod_whakaharatau'));
        submit_answer::execute($start['state']['attemptid'], $slide['slideid'], $slide['options'][1]['clip']);
    }

    /**
     * Clips are served to the owner of the attempt; the address with the option id is for staff.
     *
     * @return void
     */
    public function test_clips_are_served_through_the_learners_own_attempt(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/whakaharatau/lib.php');
        $this->resetAfterTest();
        [$course, $instance, $student] = $this->setup_activity([]);
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'teacher');
        $cm = get_coursemodule_from_id('whakaharatau', $instance->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $slideid = $start['slides'][0]['slideid'];
        $url = $start['slides'][0]['options'][0]['audiourl'];
        $this->assertSame(1, preg_match('~/mod_whakaharatau/attemptaudio/(.+)$~', $url, $matches));
        $args = explode('/', $matches[1]);
        $this->assertCount(5, $args);

        $file = whakaharatau_get_served_file($cm, $context, 'attemptaudio', $args);
        $this->assertNotNull($file);
        $this->assertSame('optionaudio', $file->get_filearea());
        $this->assertSame($slideid, (int) slides::get_option((int) $file->get_itemid())->slideid);
        // A made-up name, a slide of the wrong number, and too short a path.
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'attemptaudio', [$args[0], $args[1],
            (string) $file->get_itemid(), $args[3], $args[4]]));
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'attemptaudio', [$args[0], '0', $args[2], $args[3],
            $args[4]]));
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'attemptaudio', [$args[0], $args[4]]));

        // The same address in another activity is refused.
        $second = $this->getDataGenerator()->create_module('whakaharatau', ['course' => $course->id]);
        $secondcm = get_coursemodule_from_id('whakaharatau', $second->cmid, 0, false, MUST_EXIST);
        $this->assertNull(whakaharatau_get_served_file(
            $secondcm,
            \context_module::instance($secondcm->id),
            'attemptaudio',
            $args
        ));

        $direct = [(string) $file->get_itemid(), '1', $file->get_filename()];
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'optionaudio', $direct));
        $this->setUser($other);
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'attemptaudio', $args));
        $this->setUser($teacher);
        $this->assertNull(whakaharatau_get_served_file($cm, $context, 'attemptaudio', $args));
        $this->assertNotNull(whakaharatau_get_served_file($cm, $context, 'optionaudio', $direct));
    }

    /**
     * The file callback itself refuses a learner an option's audio by option id.
     *
     * @return void
     */
    public function test_pluginfile_refuses_learners_clips_by_option_id(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/whakaharatau/lib.php');
        $this->resetAfterTest();
        [$course, $instance, $student] = $this->setup_activity([]);
        $cm = get_coursemodule_from_id('whakaharatau', $instance->cmid, 0, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);
        $slideid = (int) array_key_first(slides::get_slides((int) $instance->id));
        $optionid = (int) array_key_first(slides::get_options($slideid));
        $file = slides::get_file($context, slides::AREA_AUDIO, $optionid);
        $this->setUser($student);
        $this->assertFalse(whakaharatau_pluginfile(
            $course,
            $cm,
            $context,
            'optionaudio',
            [(string) $optionid, '1', $file->get_filename()],
            false,
            ['dontdie' => true]
        ));
    }

    public function test_state_ignores_slides_of_other_activities(): void {
        $this->resetAfterTest();
        [$course, $instance, $student] = $this->setup_activity([]);
        $other = $this->getDataGenerator()->create_module('whakaharatau', ['course' => $course->id]);
        /** @var \mod_whakaharatau_generator $modgen */
        $modgen = $this->getDataGenerator()->get_plugin_generator('mod_whakaharatau');
        $foreign = $modgen->create_slide(['whakaharatauid' => $other->id]);

        $this->setUser($student);
        $start = external_api::clean_returnvalue(
            start_attempt::execute_returns(),
            start_attempt::execute((int) $instance->cmid, false, 0)
        );
        $read = external_api::clean_returnvalue(
            get_attempt_state::execute_returns(),
            get_attempt_state::execute($start['state']['attemptid'], [(int) $foreign->id])
        );
        $this->assertSame([], $read['slides']);
    }
}
