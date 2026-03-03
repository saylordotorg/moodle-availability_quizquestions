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
 * Frontend (PHP side of the YUI editor widget) for availability_quizquestions.
 *
 * @package   availability_quizquestions
 * @copyright 2024 Contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace availability_quizquestions;

defined('MOODLE_INTERNAL') || die();

/**
 * Frontend class for availability_quizquestions.
 *
 * Provides the data that the YUI condition-editor widget needs:
 *   - an ordered list of quiz course-module objects in the current course, and
 *   - the language string keys required by the widget.
 */
class frontend extends \core_availability\frontend {

    /**
     * Returns the initialisation parameters passed to the YUI module's initInner().
     *
     * The single element of the returned array is an array of plain objects,
     * each with:
     *   - cmid (int)    : course-module id of a quiz activity.
     *   - name (string) : formatted display name of that quiz.
     *
     * Quizzes are returned in course order (as they appear in get_instances_of).
     * All quiz activities are included regardless of their visibility so that
     * a teacher editing a condition can always reference any quiz in the course.
     *
     * @param \stdClass       $course  Current course record.
     * @param \cm_info|null   $cm      The activity being edited (may be null for sections).
     * @param \section_info|null $section The section being edited (may be null).
     * @return array Positional array whose sole element is the quiz list.
     */
    protected function get_javascript_init_params($course, $cm = null, $section = null): array {
        $modinfo = get_fast_modinfo($course);
        $quizzes = [];

        foreach ($modinfo->get_instances_of('quiz') as $quizcm) {
            $quizzes[] = (object)[
                'cmid' => (int)$quizcm->id,
                'name' => format_string($quizcm->name, true, ['context' => \context_course::instance($course->id)]),
            ];
        }

        // The YUI initInner receives exactly one argument: the quiz array.
        return [$quizzes];
    }

    /**
     * Returns the language string identifiers (from this plugin's lang file)
     * that the YUI widget requires.
     *
     * These strings are fetched from the server and made available in JavaScript
     * via M.util.get_string(key, 'availability_quizquestions').
     * The 'title' string is handled automatically by the core availability
     * framework and must NOT be included here.
     *
     * @return string[]
     */
    protected function get_javascript_strings(): array {
        return [
            'label_quiz',
            'label_slots',
            'help_slots',
            'error_selectquiz',
            'error_invalidslots',
        ];
    }

    /**
     * Prevents teachers from adding this condition when the course has no quiz
     * activities, since there would be nothing to select.
     *
     * @param \stdClass       $course
     * @param \cm_info|null   $cm
     * @param \section_info|null $section
     * @return bool False when there are no quiz activities in the course.
     */
    public function allow_add($course, $cm = null, $section = null): bool {
        $modinfo = get_fast_modinfo($course);
        return !empty($modinfo->get_instances_of('quiz'));
    }
}
