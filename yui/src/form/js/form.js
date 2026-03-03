/**
 * YUI form module for availability_quizquestions.
 *
 * Renders the condition editor widget inside the "Restrict access" form and
 * handles reading/writing the condition's JSON value.
 *
 * @module     moodle-availability_quizquestions-form
 * @copyright  2024 Contributors
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

YUI.add('moodle-availability_quizquestions-form', function(Y, NAME) {

    // Namespace guard.
    M.availability_quizquestions = M.availability_quizquestions || {};

    /**
     * List of quiz course-module objects supplied by PHP's get_javascript_init_params().
     * Each element: { cmid: <int>, name: <string> }
     *
     * @type {Array}
     */
    var quizzes = null;

    /**
     * Availability plugin object.  Inherits from M.core_availability.plugin.
     */
    M.availability_quizquestions.form = Y.Object(M.core_availability.plugin);

    /**
     * Called by the core availability framework after the YUI module loads.
     * Receives the single argument returned by PHP's get_javascript_init_params().
     *
     * @param {Array} quizList Array of { cmid, name } objects.
     */
    M.availability_quizquestions.form.initInner = function(quizList) {
        quizzes = quizList;
    };

    /**
     * Builds and returns the DOM node for this condition's editor widget.
     *
     * Called by the core availability framework when the teacher adds or
     * edits a condition of this type.  If json already contains saved values
     * (cmid / slots) those values are restored into the form controls.
     *
     * @param  {Object} json  Current saved value (may be empty for a new condition).
     * @return {Y.Node}       The rendered editor widget node.
     */
    M.availability_quizquestions.form.getNode = function(json) {

        // --- Build HTML ---------------------------------------------------
        var strings = {
            labelQuiz:    M.util.get_string('label_quiz',    'availability_quizquestions'),
            labelSlots:   M.util.get_string('label_slots',   'availability_quizquestions'),
            helpSlots:    M.util.get_string('help_slots',    'availability_quizquestions'),
            chooseQuiz:   M.util.get_string('error_selectquiz', 'availability_quizquestions')
        };

        // Quiz select.
        var optionsHtml = '<option value="0">' +
            Y.Escape.html(strings.chooseQuiz) +
            '</option>';

        for (var i = 0; i < quizzes.length; i++) {
            optionsHtml += '<option value="' + quizzes[i].cmid + '">' +
                Y.Escape.html(quizzes[i].name) +
                '</option>';
        }

        var html =
            '<span class="availability-quizquestions">' +
                '<label class="availability-quizquestions-quiz">' +
                    Y.Escape.html(strings.labelQuiz) + ' ' +
                    '<select name="cmid">' +
                        optionsHtml +
                    '</select>' +
                '</label>' +
                ' ' +
                '<label class="availability-quizquestions-slots">' +
                    Y.Escape.html(strings.labelSlots) + ' ' +
                    '<input type="text" name="slots" size="20" ' +
                        'placeholder="1-3, 5, 11" />' +
                '</label>' +
                '<span class="availability-quizquestions-help form-text text-muted">' +
                    Y.Escape.html(strings.helpSlots) +
                '</span>' +
            '</span>';

        var node = Y.Node.create('<span>' + html + '</span>');

        // --- Restore saved values -----------------------------------------
        if (json.cmid !== undefined && json.cmid !== null) {
            node.one('select[name=cmid]').set('value', String(json.cmid));
        }
        if (json.slots !== undefined && json.slots !== null) {
            node.one('input[name=slots]').set('value', json.slots);
        }

        // --- Change handlers ----------------------------------------------
        // Any change must notify the core availability form so it can
        // re-validate and update the serialised restriction tree.
        var triggerUpdate = function() {
            M.core_availability.form.update();
        };

        node.one('select[name=cmid]').on('change', triggerUpdate);
        node.one('input[name=slots]').on('change', triggerUpdate);
        node.one('input[name=slots]').on('keyup',  triggerUpdate);

        return node;
    };

    /**
     * Reads the current widget values and writes them into the condition's
     * JSON value object.
     *
     * Called by the core availability framework whenever the form is saved or
     * needs to be re-serialised.
     *
     * @param {Object}  value  The condition value object to populate.
     * @param {Y.Node}  node   The widget node returned by getNode().
     */
    M.availability_quizquestions.form.fillValue = function(value, node) {
        var cmid = parseInt(node.one('select[name=cmid]').get('value'), 10);
        value.cmid  = isNaN(cmid) ? 0 : cmid;
        value.slots = node.one('input[name=slots]').get('value');
    };

    /**
     * Validates the widget and appends error string keys to the errors array
     * for any problems found.
     *
     * Error key format: "componentname:stringkey" (no "availability_" prefix in
     * the component part of the key – the framework prepends it automatically;
     * however the full component is required here for correct string lookup).
     *
     * @param {Array}   errors  Accumulator array; push error keys onto this.
     * @param {Y.Node}  node    The widget node returned by getNode().
     */
    M.availability_quizquestions.form.fillErrors = function(errors, node) {
        var cmid = parseInt(node.one('select[name=cmid]').get('value'), 10);
        if (isNaN(cmid) || cmid === 0) {
            errors.push('availability_quizquestions:error_selectquiz');
        }

        var slots = node.one('input[name=slots]').get('value').trim();
        if (slots === '' || !isValidSlotSpec(slots)) {
            errors.push('availability_quizquestions:error_invalidslots');
        }
    };

    /**
     * Sets focus to the first interactive control after the teacher adds a new
     * condition of this type.
     *
     * @param {Y.Node} node The widget node returned by getNode().
     */
    M.availability_quizquestions.form.focusAfterAdd = function(node) {
        node.one('select[name=cmid]').focus();
    };

    // -------------------------------------------------------------------------
    // Private helpers
    // -------------------------------------------------------------------------

    /**
     * Returns true when the slot specification string contains at least one
     * valid token and no invalid tokens.
     *
     * Valid tokens (comma-separated):
     *   - A single positive integer, e.g. "5"
     *   - An inclusive range of positive integers where start <= end, e.g. "1-3"
     *
     * Whitespace around tokens is ignored.  An empty string is invalid.
     *
     * @param  {string} spec  The raw slot specification.
     * @return {boolean}
     */
    function isValidSlotSpec(spec) {
        var tokens = spec.split(',');
        var hasValid = false;

        for (var i = 0; i < tokens.length; i++) {
            var token = tokens[i].trim();
            if (token === '') {
                // Skip empty tokens produced by trailing commas, etc.
                continue;
            }

            var rangeMatch = token.match(/^(\d+)-(\d+)$/);
            if (rangeMatch) {
                var from = parseInt(rangeMatch[1], 10);
                var to   = parseInt(rangeMatch[2], 10);
                if (from > 0 && to >= from) {
                    hasValid = true;
                } else {
                    // Non-positive or inverted range: invalid.
                    return false;
                }
            } else if (/^\d+$/.test(token)) {
                var n = parseInt(token, 10);
                if (n > 0) {
                    hasValid = true;
                } else {
                    // Zero is not a valid slot number.
                    return false;
                }
            } else {
                // Unrecognised token format.
                return false;
            }
        }

        return hasValid;
    }

}, '@VERSION@', {
    requires: [
        'base',
        'node',
        'event',
        'escape',
        'moodle-core_availability-form'
    ]
});
