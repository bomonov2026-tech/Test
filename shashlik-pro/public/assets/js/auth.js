/* SHASHLIK PRO — kirish, parolni unutdim, parolni tiklash formalari. */
(function () {
  'use strict';
  var SHP = window.SHP;
  if (!SHP) return;

  function formAlert(form, msg, ok) {
    var box = SHP.$('.form-alert', form);
    if (!box) return;
    box.textContent = msg || '';
    box.classList.toggle('is-ok', !!ok);
    box.hidden = !msg;
  }

  function bindSubmit(form, handler) {
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var btn = SHP.$('button[type="submit"]', form);
      SHP.showFieldErrors(form, {});
      formAlert(form, '');
      SHP.busy(btn, true);
      Promise.resolve()
        .then(function () { return handler(form); })
        .catch(function (err) {
          if (err && err.fields && Object.keys(err.fields).length) {
            SHP.showFieldErrors(form, err.fields);
          }
          formAlert(form, SHP.errorMessage(err));
        })
        .finally(function () { SHP.busy(btn, false); });
    });
  }

  function values(form) {
    var out = {};
    Array.prototype.forEach.call(form.elements, function (el) {
      if (el.name) out[el.name] = el.value;
    });
    return out;
  }

  // Kirish
  var login = document.getElementById('login-form');
  if (login) {
    bindSubmit(login, function (form) {
      var v = values(form);
      if (!v.identifier.trim() || !v.password) {
        var e = new SHP.ApiError(422, 'VALIDATION_FAILED', 'Barcha maydonlarni to‘ldiring.', {
          identifier: v.identifier.trim() ? '' : 'Majburiy maydon.',
          password: v.password ? '' : 'Majburiy maydon.',
        });
        throw e;
      }
      return SHP.post('/auth/login', { identifier: v.identifier.trim(), password: v.password }).then(function () {
        window.location.replace(SHP.base + '/');
      });
    });
  }

  // Parolni unutdim (havola so‘rash)
  var forgot = document.getElementById('forgot-form');
  if (forgot) {
    bindSubmit(forgot, function (form) {
      return SHP.post('/auth/password/forgot', { identifier: values(form).identifier.trim() }).then(function (res) {
        formAlert(form, res.data && res.data.message, true);
      });
    });
  }

  // Yangi parol (token bilan)
  var reset = document.getElementById('reset-form');
  if (reset) {
    var token = reset.getAttribute('data-token') || '';
    // Tokenni manzil satridan olib tashlaymiz (tarixda va ekran ko‘rinishida qolmasin).
    if (window.history && window.history.replaceState) {
      window.history.replaceState(null, '', SHP.base + '/reset');
    }
    bindSubmit(reset, function (form) {
      var v = values(form);
      if (v.password !== v.password_confirm) {
        throw new SHP.ApiError(422, 'VALIDATION_FAILED', 'Parollar mos kelmadi.', {
          password_confirm: 'Parollar bir xil emas.',
        });
      }
      return SHP.post('/auth/password/reset', { token: token, password: v.password }).then(function (res) {
        formAlert(reset, res.data && res.data.message, true);
        reset.reset();
        setTimeout(function () { window.location.replace(SHP.base + '/login'); }, 1400);
      });
    });
  }
})();
