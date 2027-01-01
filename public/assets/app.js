/* OpenWealth progressive slider enhancement (M2 Task 3 slice 3C2).
 * Deferred, local, dependency-free. Synchronizes the range preview and the
 * exact number input of each [data-slider-field] on "input" events only.
 * The distinct submitted names and the native min/max/step constraints are
 * preserved; without JavaScript both native inputs remain fully usable.
 * Authoritative results always come from PHP: no network, storage, dynamic
 * code execution, HTML injection or financial calculation lives in this
 * file. Static file checks are not real-browser evidence (3D is the separate
 * manual activity). */

(function () {
  'use strict';

  function syncField(field) {
    var range = field.querySelector('[data-slider-range]');
    var number = field.querySelector('[data-slider-number]');
    if (!range || !number) {
      return;
    }
    range.addEventListener('input', function () {
      number.value = range.value;
    });
    number.addEventListener('input', function () {
      if (number.value !== '') {
        range.value = number.value;
      }
    });
  }

  var fields = document.querySelectorAll('[data-slider-field]');
  for (var i = 0; i < fields.length; i += 1) {
    syncField(fields[i]);
  }
}());
