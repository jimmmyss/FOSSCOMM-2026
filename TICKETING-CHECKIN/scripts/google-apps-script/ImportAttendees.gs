/**
 * FOSSCOMM 2026 — Google Sheet attendee import (PER SUBMISSION)
 *
 * One row at a time: fires only when a new form submission lands in the sheet.
 *
 * Setup
 * 1. Open the Google Sheet linked to your Form (Responses).
 * 2. Extensions → Apps Script, paste this file.
 * 3. In Project Settings → Script properties, add FORMS_IMPORT_KEY with the
 *    server's forms_import_key value. Do not put the key in this source file.
 *    Adjust NAME_HEADERS / EMAIL_HEADERS only if your question titles change.
 * 4. Triggers (clock icon) → Add trigger:
 *      Function: onFormSubmit
 *      Event source: From spreadsheet
 *      Event type: On form submit
 * 5. Set SEND_EMAIL = true if you want the registration pass emailed on each submit.
 *
 * Only name and email are sent. Greek names are converted to Greeklish on the server.
 */

var API_URL = 'https://registration.fosscomm.gr/api/forms_import.php';

// Set true to email the registration pass after each import.
var SEND_EMAIL = false;
// Emits diagnostic details to Apps Script's Executions log. Avoid logging secrets.
var DEBUG_IMPORT = true;

// First matching header wins. Add your Form question titles here.
var NAME_HEADERS = [
  'Name',
  'Full name',
  'Full Name',
  'Ονοματεπώνυμο',
  'Ονοματεπωνυμο'
];

var EMAIL_HEADERS = [
  'Email',
  'E-mail',
  'Email Address',
  'Ηλεκτρονικό ταχυδρομείο',
  'Email address'
];

function onFormSubmit(e) {
  var named = (e && e.namedValues) ? e.namedValues : {};
  logImport_('start', 'Form submit event received', {
    has_event: !!e,
    has_named_values: !!(e && e.namedValues),
    headers: Object.keys(named),
    values: named
  }, null);
  var attendee = extractAttendeeFromNamedValues(named);
  logImport_('extracted', 'Parsed submission fields', {
    name_present: !!attendee.name,
    email_present: !!attendee.email,
    email_valid: isValidEmail_(attendee.email),
    email: attendee.email
  }, null);

  if (!attendee.email || !attendee.name) {
    logImport_('skip', 'Missing name or email', named, null);
    return;
  }

  if (!isValidEmail_(attendee.email)) {
    logImport_('skip', 'Invalid email address: ' + attendee.email, attendee, null);
    return;
  }

  try {
    var response = postAttendee_(attendee);
    logImport_(response.success ? 'ok' : 'error', attendee.email, attendee, response);
  } catch (err) {
    logImport_('exception', String(err && err.stack ? err.stack : err), {
      name_present: !!attendee.name,
      email: attendee.email
    }, null);
    throw err;
  }
}

function extractAttendeeFromNamedValues(named) {
  var email = firstNonEmpty_(named, EMAIL_HEADERS);
  var name = firstNonEmpty_(named, NAME_HEADERS);

  return {
    name: String(name || '').replace(/\s+/g, ' ').trim(),
    email: String(email || '').trim().toLowerCase()
  };
}

/** Basic syntax check; the server independently validates with PHP FILTER_VALIDATE_EMAIL. */
function isValidEmail_(email) {
  var value = String(email || '').trim();
  if (!value || value.length > 254 || /\s/.test(value)) return false;

  var at = value.lastIndexOf('@');
  if (at <= 0 || at !== value.indexOf('@') || at === value.length - 1) return false;

  var local = value.substring(0, at);
  var domain = value.substring(at + 1);
  if (local.length > 64 || local.charAt(0) === '.' || local.charAt(local.length - 1) === '.' || local.indexOf('..') !== -1) return false;
  if (!/^[A-Za-z0-9.!#$%&'*+/=?^_`{|}~-]+$/.test(local)) return false;
  if (domain.length > 253 || domain.indexOf('.') === -1) return false;

  var labels = domain.split('.');
  for (var i = 0; i < labels.length; i++) {
    if (!labels[i] || labels[i].length > 63 || !/^[A-Za-z0-9](?:[A-Za-z0-9-]*[A-Za-z0-9])?$/.test(labels[i])) return false;
  }
  return /^[A-Za-z]{2,}$/.test(labels[labels.length - 1]);
}

function firstNonEmpty_(named, headers) {
  var keys = Object.keys(named);
  for (var h = 0; h < headers.length; h++) {
    var expected = normalizeHeader_(headers[h]);
    for (var k = 0; k < keys.length; k++) {
      var key = keys[k];
      // Google Forms may append a multi-line explanation to a question title.
      // Match the question's leading title rather than requiring exact equality.
      if (normalizeHeader_(key).indexOf(expected) !== 0) continue;
      var value = named[key];
      if (Object.prototype.toString.call(value) === '[object Array]') {
        value = value[0];
      }
      value = String(value || '').trim();
      if (value) return value;
    }
  }
  return '';
}

function normalizeHeader_(value) {
  return String(value || '')
    .replace(/[\r\n]+/g, ' ')
    .replace(/\s+/g, ' ')
    .trim()
    .toLowerCase();
}

function postAttendee_(attendee) {
  var apiKey = PropertiesService.getScriptProperties().getProperty('FORMS_IMPORT_KEY');
  if (!apiKey) throw new Error('Missing FORMS_IMPORT_KEY in Apps Script project properties');

  var response = UrlFetchApp.fetch(API_URL, {
    method: 'post',
    contentType: 'application/json; charset=UTF-8',
    headers: { 'X-API-KEY': apiKey },
    payload: JSON.stringify({
      name: attendee.name,
      email: attendee.email,
      send_email: SEND_EMAIL
    }),
    muteHttpExceptions: true
  });

  var text = response.getContentText();
  var parsed = {};
  try {
    parsed = JSON.parse(text);
  } catch (err) {
    parsed = { success: false, message: text };
  }
  parsed.http_code = response.getResponseCode();
  return parsed;
}

function logImport_(status, message, payload, response) {
  if (!DEBUG_IMPORT) return;
  console.log(JSON.stringify({
    time: new Date().toISOString(),
    status: status,
    message: message,
    payload: payload,
    response: response
  }));
}
