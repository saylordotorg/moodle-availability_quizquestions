YUI.add('moodle-availability_quizquestions-form', function (Y, NAME) {

/**
 * JavaScript for form editing quiz question conditions.
 *
 * @module moodle-availability_quizquestions-form
 */
M.availability_quizquestions = M.availability_quizquestions || {};

/**
 * @class M.availability_quizquestions.form
 * @extends M.core_availability.plugin
 */
M.availability_quizquestions.form = Y.Object(M.core_availability.plugin);

/**
 * Quiz course-module objects available for selection.
 * Each element: { cmid: <int>, name: <string> }
 *
 * @property quizzes
 * @type Array
 */
M.availability_quizquestions.form.quizzes = null;

/**
 * Initialises this plugin.
 *
 * @method initInner
 * @param {Array} quizzes Array of objects containing cmid => name
 */
M.availability_quizquestions.form.initInner = function(quizzes) {
    this.quizzes = quizzes;
};

M.availability_quizquestions.form.getNode = function(json) {
    // Build quiz select options. Names are pre-escaped by format_string on
    // the PHP side so they can be inserted directly into HTML.
    var html = '<span class="d-flex flex-wrap align-items-center gap-2">' +
            '<label><span class="pe-3">' +
            M.util.get_string('label_quiz', 'availability_quizquestions') +
            '</span>' +
            '<select name="cmid" class="custom-select">' +
            '<option value="0">' +
            M.util.get_string('error_selectquiz', 'availability_quizquestions') +
            '</option>';
    for (var i = 0; i < this.quizzes.length; i++) {
        var quiz = this.quizzes[i];
        html += '<option value="' + quiz.cmid + '">' + quiz.name + '</option>';
    }
    html += '</select></label>' +
            ' <label><span class="pe-3">' +
            M.util.get_string('label_slots', 'availability_quizquestions') +
            '</span>' +
            '<input type="text" name="slots" size="20" placeholder="1-3, 5, 11" /></label>' +
            '<div class="form-text text-muted w-100">' +
            M.util.get_string('help_slots', 'availability_quizquestions') +
            '</div></span>';

    var node = Y.Node.create('<span>' + html + '</span>');

    // Restore saved values if editing an existing condition.
    if (json.cmid !== undefined &&
            node.one('select[name=cmid] > option[value=' + json.cmid + ']')) {
        node.one('select[name=cmid]').set('value', '' + json.cmid);
    }
    if (json.slots !== undefined) {
        node.one('input[name=slots]').set('value', json.slots);
    }

    // Add event handlers (first time only, using delegation so listeners are
    // not duplicated when multiple conditions of this type exist on the page).
    if (!M.availability_quizquestions.form.addedEvents) {
        M.availability_quizquestions.form.addedEvents = true;
        var root = Y.one('.availability-field');
        root.delegate('change', function() {
            M.core_availability.form.update();
        }, '.availability_quizquestions select, .availability_quizquestions input');
        root.delegate('keyup', function() {
            M.core_availability.form.update();
        }, '.availability_quizquestions input');
    }

    return node;
};

M.availability_quizquestions.form.fillValue = function(value, node) {
    var cmid = parseInt(node.one('select[name=cmid]').get('value'), 10);
    value.cmid  = isNaN(cmid) ? 0 : cmid;
    value.slots = node.one('input[name=slots]').get('value');
};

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
 * Validates that a slot specification string contains at least one valid token
 * and no invalid tokens.
 *
 * Valid tokens (comma-separated, whitespace ignored):
 *   - Single positive integer, e.g. "5"
 *   - Inclusive range where start <= end, e.g. "1-3"
 *
 * @param  {string} spec  Raw slot specification.
 * @return {boolean}
 */
function isValidSlotSpec(spec) {
    var tokens = spec.split(',');
    var hasValid = false;
    for (var i = 0; i < tokens.length; i++) {
        var token = tokens[i].trim();
        if (token === '') {
            continue;
        }
        var rangeMatch = token.match(/^(\d+)-(\d+)$/);
        if (rangeMatch) {
            var from = parseInt(rangeMatch[1], 10);
            var to   = parseInt(rangeMatch[2], 10);
            if (from > 0 && to >= from) {
                hasValid = true;
            } else {
                return false;
            }
        } else if (/^\d+$/.test(token)) {
            var n = parseInt(token, 10);
            if (n > 0) {
                hasValid = true;
            } else {
                return false;
            }
        } else {
            return false;
        }
    }
    return hasValid;
}


}, '@VERSION@', {"requires": ["base", "node", "event", "moodle-core_availability-form"]});
