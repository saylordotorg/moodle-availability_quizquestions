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
 * Availability condition: quiz question responses.
 *
 * Blocks access until a learner has answered every specified question slot
 * in a chosen quiz with a state of gradedright or gradedpartial.
 *
 * @package   availability_quizquestions
 * @copyright 2024 Contributors
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace availability_quizquestions;

defined('MOODLE_INTERNAL') || die();

/**
 * Availability condition based on quiz question responses.
 *
 * Storage format (JSON saved in the availability tree):
 *   { "type": "quizquestions", "cmid": <int>, "slots": "<raw-string>" }
 *
 * "cmid"  – course-module id of the quiz activity (not the quiz instance id).
 * "slots" – raw user-entered slot specification, e.g. "1-3, 5, 11".
 */
class condition extends \core_availability\condition {

    /** @var int Course-module id of the selected quiz activity (0 = not configured). */
    protected int $cmid;

    /** @var string Raw slot specification as entered by the teacher. */
    protected string $slotsraw;

    /** @var int[] Sorted, unique, normalised slot numbers derived from $slotsraw. */
    protected array $slots;

    /**
     * In-request static cache.
     * Key format: "<userid>_<quizid>_<slot1>,<slot2>,..."
     * Value: ['has_attempt' => bool, 'missing' => int[]]
     *
     * @var array<string, array{has_attempt: bool, missing: int[]}>
     */
    private static array $cache = [];

    // -------------------------------------------------------------------------
    // Construction / serialisation
    // -------------------------------------------------------------------------

    /**
     * Constructor.
     *
     * Tolerates missing or malformed fields so that older saved data does not
     * cause fatal errors.
     *
     * @param \stdClass $structure Decoded JSON object from the availability tree.
     */
    public function __construct(\stdClass $structure) {
        $this->cmid     = isset($structure->cmid)  ? (int)$structure->cmid      : 0;
        $this->slotsraw = isset($structure->slots) ? (string)$structure->slots  : '';
        $this->slots    = self::parse_slots($this->slotsraw);
    }

    /**
     * Returns the JSON-serialisable object that will be stored in the availability tree.
     *
     * @return \stdClass
     */
    public function save(): \stdClass {
        return (object)[
            'type'  => 'quizquestions',
            'cmid'  => $this->cmid,
            'slots' => $this->slotsraw,
        ];
    }

    // -------------------------------------------------------------------------
    // Core availability check
    // -------------------------------------------------------------------------

    /**
     * Determines whether this condition is currently satisfied for the given user.
     *
     * The condition is satisfied when every normalised slot in the learner's most
     * recent finished quiz attempt has a state of gradedright or gradedpartial.
     *
     * {@inheritdoc}
     *
     * @param bool                    $not        True when the condition is negated.
     * @param \core_availability\info $info       Availability context (modinfo, user, …).
     * @param bool                    $grabthelot True when bulk pre-loading is requested.
     * @param int                     $userid     ID of the user being checked.
     * @return bool
     */
    public function is_available($not, \core_availability\info $info, $grabthelot, $userid): bool {
        // Invalid or incomplete configuration: treat condition as never met.
        if (!$this->cmid || empty($this->slots)) {
            $available = false;
            return $not ? !$available : $available;
        }

        $quizid = $this->get_quiz_id($info->get_modinfo());
        if (!$quizid) {
            $available = false;
            return $not ? !$available : $available;
        }

        $result    = self::get_slot_result($userid, $quizid, $this->slots);
        $available = $result['has_attempt'] && count($result['missing']) === 0;

        return $not ? !$available : $available;
    }

    // -------------------------------------------------------------------------
    // Description
    // -------------------------------------------------------------------------

    /**
     * Returns a human-readable description of this condition.
     *
     * When a specific user is identified via $info, the description is
     * user-specific: it tells the learner exactly which slots are still missing,
     * or that they need to submit an attempt first.
     *
     * When the condition is negated ($not = true) a generic description is
     * returned (per-user detail is not meaningful for the negated form).
     *
     * {@inheritdoc}
     *
     * @param bool                    $full Whether the full (non-summary) version is requested.
     * @param bool                    $not  Whether the condition is negated.
     * @param \core_availability\info $info Availability context.
     * @return string HTML fragment.
     */
    public function get_description($full, $not, \core_availability\info $info): string {
        $modinfo  = $info->get_modinfo();
        $userid   = $info->get_user_id();
        $quizname = $this->get_quiz_name($modinfo);

        $a = (object)[
            'quiz'  => $quizname,
            'slots' => implode(', ', $this->slots),
        ];

        if ($not) {
            // Negated form: generic description (e.g. "available until answered").
            return get_string('requires_not_quizquestions', 'availability_quizquestions', $a);
        }

        // No user context or incomplete configuration: generic description.
        if (!$userid || !$this->cmid || empty($this->slots)) {
            return get_string('requires_quizquestions', 'availability_quizquestions', $a);
        }

        $quizid = $this->get_quiz_id($modinfo);
        if (!$quizid) {
            return get_string('requires_quizquestions', 'availability_quizquestions', $a);
        }

        // Delegate to the static callback so external callers can reuse the logic.
        $params = [
            'cmid'  => $this->cmid,
            'slots' => implode(',', $this->slots),
        ];
        return self::get_description_callback_value($modinfo, $info->get_context(), $params);
    }

    /**
     * Returns a short debug string summarising the condition's configuration.
     *
     * @return string
     */
    protected function get_debug_string(): string {
        return 'cmid=' . $this->cmid . ' slots=[' . implode(',', $this->slots) . ']';
    }

    // -------------------------------------------------------------------------
    // Static description callback (user-specific "what is still missing")
    // -------------------------------------------------------------------------

    /**
     * Builds the user-specific "still missing" description fragment.
     *
     * This is a public static callback so that it can be invoked from outside
     * the condition (e.g. from a renderer or a deferred/lazy description marker).
     *
     * Expected $params keys:
     *   - cmid  (int)    : course-module id of the quiz.
     *   - slots (string) : comma-separated normalised slot numbers, e.g. "1,2,3,5".
     *
     * @param \course_modinfo $modinfo  Course module info (provides current user).
     * @param \context        $context  Context of the activity being restricted.
     * @param array           $params   Parameters built in get_description().
     * @return string HTML fragment, or empty string on failure.
     */
    public static function get_description_callback_value(
        \course_modinfo $modinfo,
        \context $context,
        array $params
    ): string {

        $userid = $modinfo->get_user_id();
        $cmid   = isset($params['cmid'])  ? (int)$params['cmid']      : 0;
        $slots  = isset($params['slots']) ? (string)$params['slots']  : '';

        if (!$userid || !$cmid || $slots === '') {
            return '';
        }

        $slots = array_values(array_filter(array_map('intval', explode(',', $slots))));
        if (empty($slots)) {
            return '';
        }

        // Resolve quiz name and instance id from course modinfo.
        try {
            $cm       = $modinfo->get_cm($cmid);
            $quizid   = (int)$cm->instance;
            $quizname = $cm->get_formatted_name();
        } catch (\moodle_exception $e) {
            return '';
        }

        $a = (object)[
            'quiz'  => $quizname,
            'slots' => implode(', ', $slots),
        ];

        $result = self::get_slot_result($userid, $quizid, $slots);

        if (!$result['has_attempt']) {
            return get_string('callback_noattempt', 'availability_quizquestions', $a);
        }

        if (!empty($result['missing'])) {
            $a->slots = implode(', ', $result['missing']);
            return get_string('callback_slotsleft', 'availability_quizquestions', $a);
        }

        return get_string('callback_alldone', 'availability_quizquestions', $a);
    }

    // -------------------------------------------------------------------------
    // Internal helpers
    // -------------------------------------------------------------------------

    /**
     * Executes (or returns a cached result for) the two-query check:
     *   1. Find the most recent finished attempt's question-usage id.
     *   2. Retrieve the state of every required slot from that attempt.
     *
     * The result is cached per (userid, quizid, sorted-slots) for the lifetime
     * of the current PHP request to avoid redundant queries when multiple
     * activities share the same condition on a single page.
     *
     * @param int   $userid  ID of the user.
     * @param int   $quizid  Quiz instance id (not cmid).
     * @param int[] $slots   Sorted, normalised slot numbers.
     * @return array{has_attempt: bool, missing: int[]}
     *   'has_attempt' – true when at least one finished attempt exists.
     *   'missing'     – slot numbers that are not gradedright/gradedpartial;
     *                   empty array means all required slots are satisfied.
     */
    private static function get_slot_result(int $userid, int $quizid, array $slots): array {
        global $DB;

        // Build a deterministic cache key.
        $cachekey = $userid . '_' . $quizid . '_' . implode(',', $slots);
        if (array_key_exists($cachekey, self::$cache)) {
            return self::$cache[$cachekey];
        }

        // --- Query 1: most recent finished attempt ----------------------------
        $attempts = $DB->get_records_sql(
            "SELECT uniqueid
               FROM {quiz_attempts}
              WHERE quiz   = :quizid
                AND userid = :userid
                AND state  = 'finished'
              ORDER BY timefinish DESC, id DESC",
            ['quizid' => $quizid, 'userid' => $userid],
            0,  // offset
            1   // limit: only the single latest row
        );

        if (empty($attempts)) {
            $result = ['has_attempt' => false, 'missing' => $slots];
            self::$cache[$cachekey] = $result;
            return $result;
        }

        $attempt = reset($attempts);
        $uniqueid = (int)$attempt->uniqueid;

        // --- Query 2: slot states in one IN() pass ---------------------------
        [$insql, $inparams] = $DB->get_in_or_equal($slots, SQL_PARAMS_NAMED, 'slot');
        $sql = "SELECT slot, state
                  FROM {question_attempts}
                 WHERE questionusageid = :qubaid
                   AND slot $insql";

        $rows = $DB->get_records_sql($sql, array_merge(['qubaid' => $uniqueid], $inparams));

        // Acceptable states.
        $acceptable = ['gradedright' => true, 'gradedpartial' => true];

        // Collect slots that are not yet acceptable.
        $missing = [];
        foreach ($slots as $slot) {
            $row = $rows[$slot] ?? null; // keyed by slot (first column) by get_records_sql.
            if (!$row || !isset($acceptable[$row->state])) {
                $missing[] = $slot;
            }
        }
        sort($missing);

        $result = ['has_attempt' => true, 'missing' => $missing];
        self::$cache[$cachekey] = $result;
        return $result;
    }

    /**
     * Derives the quiz instance id from the stored course-module id.
     *
     * @param \course_modinfo $modinfo
     * @return int Quiz instance id, or 0 if the CM cannot be found.
     */
    private function get_quiz_id(\course_modinfo $modinfo): int {
        try {
            return (int)$modinfo->get_cm($this->cmid)->instance;
        } catch (\moodle_exception $e) {
            return 0;
        }
    }

    /**
     * Returns the formatted display name of the quiz activity.
     *
     * Falls back to the quiz plugin name if the CM cannot be resolved.
     *
     * @param \course_modinfo $modinfo
     * @return string Plain text (already formatted, suitable for embedding in HTML).
     */
    private function get_quiz_name(\course_modinfo $modinfo): string {
        try {
            return $modinfo->get_cm($this->cmid)->get_formatted_name();
        } catch (\moodle_exception $e) {
            return get_string('pluginname', 'quiz');
        }
    }

    // -------------------------------------------------------------------------
    // Slot parsing
    // -------------------------------------------------------------------------

    /**
     * Converts a slot specification string into a sorted, unique int[].
     *
     * Accepted formats (comma-separated):
     *   - Single positive integer, e.g. "5"
     *   - Inclusive range of positive integers, e.g. "1-3"
     *
     * Empty tokens, whitespace, non-positive numbers, and malformed tokens are
     * silently ignored so that partial/legacy data never causes a fatal error.
     *
     * @param string $raw Raw user-entered specification, e.g. "1-3, 5, 11".
     * @return int[] Sorted unique slot numbers; may be empty.
     */
    public static function parse_slots(string $raw): array {
        $slots = [];

        foreach (explode(',', $raw) as $token) {
            $token = trim($token);
            if ($token === '') {
                continue;
            }

            if (preg_match('/^(\d+)-(\d+)$/', $token, $m)) {
                // Range token e.g. "1-3".
                $from = (int)$m[1];
                $to   = (int)$m[2];
                if ($from > 0 && $to >= $from) {
                    for ($i = $from; $i <= $to; $i++) {
                        $slots[] = $i;
                    }
                }
                // else: invalid range (non-positive or inverted) – silently skip.

            } elseif (preg_match('/^\d+$/', $token)) {
                // Single number token.
                $n = (int)$token;
                if ($n > 0) {
                    $slots[] = $n;
                }
            }
            // else: malformed token – silently ignore.
        }

        $slots = array_unique($slots);
        sort($slots, SORT_NUMERIC);
        return array_values($slots);
    }
}
