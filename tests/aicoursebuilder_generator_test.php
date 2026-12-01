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
 * Tests how AI Course Builder's questions are saved.
 *
 * @package    mod_aiknowledgecheck
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_aiknowledgecheck;

use mod_aiknowledgecheck\aicoursebuilder\generator;
use mod_aiknowledgecheck\external\save_questions;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/webservice/tests/helpers.php');

/**
 * The Course Builder adapter saves the right answer and each option's explanation.
 *
 * The service sends options as plain text, the explanations as a separate list and the right answer as
 * correctAnswer. Saved as they came, every question had the first option marked as right and no feedback.
 *
 * @runTestsInSeparateProcesses
 * @covers \mod_aiknowledgecheck\aicoursebuilder\generator
 */
final class aicoursebuilder_generator_test extends \externallib_advanced_testcase {
    /**
     * A question in the shape the Knowledge Check service returns.
     *
     * @param int $n
     * @return array
     */
    private function service_question(int $n): array {
        return [
            'question' => "Question $n?",
            'options' => ["A$n", "B$n", "C$n", "D$n"],
            'explanations' => ["Why A$n", "Why B$n", "Why C$n", "Why D$n"],
            'correctAnswer' => $n % 4,
            'topicIndex' => $n % 2,
        ];
    }

    /**
     * The right answer and the explanations survive the conversion.
     */
    public function test_for_saving_keeps_answer_and_explanations(): void {
        $saved = generator::for_saving([$this->service_question(2)]);
        $this->assertCount(1, $saved);
        $this->assertSame(2, $saved[0]['correctIndex']);
        $this->assertSame(['text' => 'C2', 'explanation' => 'Why C2'], $saved[0]['options'][2]);
        $this->assertSame('Why A2', $saved[0]['options'][0]['explanation']);
        $this->assertSame(0, $saved[0]['topicIndex']);
    }

    /**
     * Saved questions mark the right option and keep its feedback.
     */
    public function test_saved_questions_mark_the_right_answer(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $kc = $this->getDataGenerator()->create_module('aiknowledgecheck', ['course' => $course->id]);
        $questions = array_map(static function ($question) {
            unset($question['topicIndex']);
            return $question;
        }, generator::for_saving(array_map([$this, 'service_question'], range(0, 5))));
        save_questions::execute($kc->cmid, json_encode($questions));
        $rows = $DB->get_records('aiknowledgecheck_questions', ['aiknowledgecheckid' => $kc->id], 'questionnumber ASC');
        $this->assertCount(6, $rows);
        foreach (array_values($rows) as $n => $row) {
            $want = $n % 4;
            $this->assertEquals($want, (int)$row->correctanswer, "Question $n");
            $this->assertSame('Why ' . chr(65 + $want) . $n, trim((string)$row->{'feedback' . ($want + 1)}));
        }
    }
}
