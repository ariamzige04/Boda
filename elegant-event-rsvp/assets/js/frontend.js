(function () {
  function getAttendanceStatus(form) {
    return form ? form.querySelector('input[name="attendance_status"]:checked') : null;
  }

  function syncRosterChecklist(form) {
    if (!form) return;
    var status = getAttendanceStatus(form);
    var checklist = form.querySelector('[data-eer-roster-checklist]');
    var guestCountInput = form.querySelector('input[name="guest_count"][data-eer-guest-count]');
    if (!checklist || !guestCountInput || !status) return;

    var enabled = status.value === 'yes';
    var checkedCount = 0;
    checklist.querySelectorAll('input[type="checkbox"]').forEach(function (field) {
      field.disabled = !enabled;
      if (enabled && field.checked) checkedCount++;

      var row = field.closest('.eer-check-row');
      if (row) {
        row.querySelectorAll('[data-eer-optional-name]').forEach(function (nameInput) {
          nameInput.disabled = !enabled || !field.checked;
        });
      }
    });
    guestCountInput.value = enabled ? String(checkedCount) : '0';
  }

  function setGuestCountState(form) {
    var status = getAttendanceStatus(form);
    var guests = form.querySelector('select[name="guest_count"]');
    if (status && guests) {
      guests.disabled = status.value !== 'yes';
    }
    syncRosterChecklist(form);
  }

  function setMessage(box, message, type) {
    if (!box) return;
    box.className = 'eer-response eer-response-' + type;
    box.textContent = message || '';
  }

  function getRecaptchaToken(siteKey) {
    return new Promise(function (resolve) {
      if (!siteKey || typeof grecaptcha === 'undefined' || !grecaptcha.execute) {
        resolve('');
        return;
      }
      grecaptcha.ready(function () {
        grecaptcha.execute(siteKey, { action: 'eer_submit_rsvp' }).then(function (token) {
          resolve(token || '');
        }).catch(function () {
          resolve('');
        });
      });
    });
  }

  function getSharedLockKey(form) {
    if (!form) return '';
    var eventId = form.getAttribute('data-event-id') || '';
    var inviteCode = form.getAttribute('data-invite-code') || '';
    if (!eventId || !inviteCode) return '';
    return 'eer_shared_lock_' + eventId + '_' + inviteCode.toUpperCase();
  }

  function isSharedSingleForm(form) {
    return form && form.getAttribute('data-distribution-mode') === 'shared' && form.getAttribute('data-usage-mode') === 'single';
  }

  function disableSharedSingleForm(form, message) {
    if (!form) return;
    var response = form.querySelector('.eer-response');
    form.querySelectorAll('input, select, button, textarea').forEach(function (field) {
      if (field.type === 'hidden') return;
      field.disabled = true;
    });
    setMessage(
      response,
      message || ((window.EER_FRONTEND && EER_FRONTEND.strings && EER_FRONTEND.strings.sharedDeviceLocked) || 'Este dispositivo ya registró una confirmación con este enlace.'),
      'error'
    );
  }

  function applyClientSideSharedLocks() {
    document.querySelectorAll('.eer-form').forEach(function (form) {
      setGuestCountState(form);
      if (!isSharedSingleForm(form)) return;
      var key = getSharedLockKey(form);
      if (!key) return;
      try {
        if (window.localStorage && window.localStorage.getItem(key) === '1') {
          disableSharedSingleForm(form);
        }
      } catch (e) {
        // Ignore localStorage failures.
      }
    });
  }

  document.addEventListener('change', function (event) {
    if (event.target.matches('input[name="attendance_status"], [data-eer-roster-checklist] input[type="checkbox"]')) {
      var form = event.target.closest('.eer-form');
      if (form) setGuestCountState(form);
    }
  });

  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (!form.matches('.eer-form')) return;
    event.preventDefault();

    var submit = form.querySelector('.eer-submit');
    var response = form.querySelector('.eer-response');
    var originalText = submit ? submit.textContent : '';
    var lockApplied = false;

    setGuestCountState(form);
    setMessage(response, '', 'neutral');

    if (submit) {
      submit.disabled = true;
      submit.textContent = (window.EER_FRONTEND && EER_FRONTEND.strings && EER_FRONTEND.strings.sending) || 'Enviando...';
    }

    getRecaptchaToken(window.EER_FRONTEND ? EER_FRONTEND.siteKey : '').then(function (token) {
      var data = new FormData(form);
      data.append('recaptcha_token', token || '');

      return fetch((window.EER_FRONTEND && EER_FRONTEND.ajaxUrl) || '', {
        method: 'POST',
        credentials: 'same-origin',
        body: data
      });
    }).then(function (res) {
      return res.json().catch(function () {
        return { success: false, data: { message: 'Respuesta no válida.' } };
      });
    }).then(function (json) {
      if (json && json.success) {
        var payload = json.data || {};
        setMessage(response, payload.message || 'Gracias.', 'success');

        if (payload.lock_device && isSharedSingleForm(form)) {
          var key = getSharedLockKey(form);
          try {
            if (window.localStorage && key) {
              window.localStorage.setItem(key, '1');
            }
          } catch (e) {
            // Ignore localStorage failures.
          }
          disableSharedSingleForm(form, payload.message || 'Gracias.');
          lockApplied = true;
          return;
        }

        if (payload.mode !== 'updated') {
          form.reset();
          var statusYes = form.querySelector('input[name="attendance_status"][value="yes"]');
          if (statusYes) statusYes.checked = true;
          setGuestCountState(form);
        }
      } else {
        setMessage(response, (json && json.data && json.data.message) || ((window.EER_FRONTEND && EER_FRONTEND.strings && EER_FRONTEND.strings.genericError) || 'Ocurrió un error.'), 'error');
      }
    }).catch(function () {
      setMessage(response, ((window.EER_FRONTEND && EER_FRONTEND.strings && EER_FRONTEND.strings.genericError) || 'Ocurrió un error.'), 'error');
    }).finally(function () {
      if (submit && !lockApplied) {
        submit.disabled = false;
        submit.textContent = originalText || ((window.EER_FRONTEND && EER_FRONTEND.strings && EER_FRONTEND.strings.submitLabel) || 'Enviar');
      }
    });
  });

  document.addEventListener('DOMContentLoaded', function () {
    applyClientSideSharedLocks();
  });
})();
