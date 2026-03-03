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
 * Language strings for availability_quizquestions.
 *
 * @package   availability_quizquestions
 * @copyright 2024 Contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

// Plugin identity.
$string['pluginname'] = 'Quiz question restriction';
$string['title'] = 'Quiz questions';
$string['description'] = 'Restrict access until the learner correctly answers specified questions in a quiz.';

// Condition editor UI labels.
$string['label_quiz'] = 'Quiz';
$string['label_slots'] = 'Question slots';
$string['help_slots'] = 'Comma-separated slot numbers, optionally with ranges, e.g. "1-3, 5, 11". '
    . 'A slot is satisfied when answered correctly or partially correctly.';

// Form validation errors (returned by YUI fillErrors and checked server-side).
$string['error_selectquiz'] = 'You must select a quiz.';
$string['error_invalidslots'] = 'Please enter a valid slot specification (e.g. "1-3, 5, 11").';

// Generic condition description (non-user-specific, used in editor and $not form).
// Placeholders: {$a->quiz} = quiz name (italicised), {$a->slots} = slot list.
$string['requires_quizquestions'] = 'questions <b>{$a->slots}</b> in quiz <i>{$a->quiz}</i> are correctly answered';
$string['requires_not_quizquestions'] = 'questions <b>{$a->slots}</b> in quiz <i>{$a->quiz}</i> are not all correctly answered';

// User-specific callback description strings.
// Shown when the condition is blocking a specific learner.

// No finished attempt found.
$string['callback_noattempt'] = 'Submit a completed attempt for quiz <i>{$a->quiz}</i> '
    . '(required questions: <b>{$a->slots}</b>).';

// Attempt exists but some slots are still missing.
$string['callback_slotsleft'] = 'In quiz <i>{$a->quiz}</i>, the following questions still need to be '
    . 'answered correctly or partially correctly: <b>{$a->slots}</b>.';

// All required slots have been met (displayed when condition is satisfied).
$string['callback_alldone'] = 'All required questions in quiz <i>{$a->quiz}</i> have been answered correctly.';

// Privacy.
$string['privacy:metadata'] = 'The Quiz question restriction availability condition plugin does not store any personal data.';
