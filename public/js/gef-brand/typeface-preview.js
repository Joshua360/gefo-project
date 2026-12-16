/* GEF Typography Lab: typography variants are a local visual preference only. */
(function () {
  'use strict';
  var key = 'gef-design-typeface-preview';
  var valid = ['editorial', 'bricolage', 'syne', 'atelier', 'classic'];
  var value = 'editorial';
  try {
    var stored = window.localStorage.getItem(key);
    if (valid.indexOf(stored) !== -1) value = stored;
  } catch (error) { /* Browser may block local storage. */ }
  document.documentElement.setAttribute('data-gef-typeface', value);
  window.GEFTypefacePreview = {
    current: function () { return document.documentElement.getAttribute('data-gef-typeface') || 'editorial'; },
    choose: function (next) {
      if (valid.indexOf(next) === -1) return;
      document.documentElement.setAttribute('data-gef-typeface', next);
      try { window.localStorage.setItem(key, next); } catch (error) {}
      document.dispatchEvent(new CustomEvent('gef:typeface-changed', { detail: { typeface: next } }));
    },
    reset: function () { this.choose('editorial'); }
  };
}());
