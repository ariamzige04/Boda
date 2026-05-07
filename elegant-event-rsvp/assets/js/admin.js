(function () {

  function bootResponsiveTables() {
    document.querySelectorAll('.eer-admin-wrap .eer-table').forEach(function (table) {
      var headers = Array.prototype.slice.call(table.querySelectorAll('thead th')).map(function (th) {
        return (th.textContent || '').replace(/\s+/g, ' ').trim();
      });

      table.querySelectorAll('tbody tr').forEach(function (row) {
        Array.prototype.slice.call(row.children).forEach(function (cell, index) {
          if (!cell.hasAttribute('data-label')) {
            cell.setAttribute('data-label', headers[index] || '');
          }
        });
      });
    });
  }

  function syncInviteRoster(root) {
    if (!root) return;

    var form = root.closest('form') || document;
    var maxInput = form.querySelector('#max_guests');
    var distributionInput = form.querySelector('#distribution_mode');
    var visibilityOption = form.querySelector('[data-eer-roster-visibility-option]');
    var rows = root.querySelectorAll('[data-eer-roster-row]');
    var isIndividual = !distributionInput || distributionInput.value === 'individual';
    var max = parseInt(maxInput && maxInput.value ? maxInput.value : '1', 10);

    if (!max || max < 1) max = 1;
    if (max > 99) max = 99;

    root.style.display = isIndividual ? '' : 'none';
    if (visibilityOption) {
      visibilityOption.style.display = isIndividual ? '' : 'none';
      visibilityOption.querySelectorAll('input, select, textarea').forEach(function (field) {
        field.disabled = !isIndividual;
      });
    }

    rows.forEach(function (row) {
      var index = parseInt(row.getAttribute('data-eer-roster-row') || '0', 10);
      var isVisibleRow = isIndividual && index > 0 && index <= max;
      row.style.display = isVisibleRow ? '' : 'none';
      row.querySelectorAll('input, select, textarea').forEach(function (field) {
        field.disabled = !isVisibleRow;
      });
    });
  }

  function bootInviteRosters() {
    document.querySelectorAll('[data-eer-invite-roster]').forEach(function (root) {
      var form = root.closest('form') || document;
      var maxInput = form.querySelector('#max_guests');
      var distributionInput = form.querySelector('#distribution_mode');

      syncInviteRoster(root);

      if (maxInput && !maxInput.getAttribute('data-eer-roster-bound')) {
        maxInput.setAttribute('data-eer-roster-bound', '1');
        maxInput.addEventListener('input', function () { syncInviteRoster(root); });
        maxInput.addEventListener('change', function () { syncInviteRoster(root); });
      }

      if (distributionInput && !distributionInput.getAttribute('data-eer-roster-bound')) {
        distributionInput.setAttribute('data-eer-roster-bound', '1');
        distributionInput.addEventListener('change', function () { syncInviteRoster(root); });
      }
    });
  }

  function fallbackCopy(text) {
    var textarea = document.createElement('textarea');
    textarea.value = text;
    textarea.setAttribute('readonly', 'readonly');
    textarea.style.position = 'fixed';
    textarea.style.top = '-9999px';
    document.body.appendChild(textarea);
    textarea.select();

    try {
      document.execCommand('copy');
    } finally {
      document.body.removeChild(textarea);
    }

    return Promise.resolve();
  }

  function copyToClipboard(text) {
    if (navigator.clipboard && navigator.clipboard.writeText) {
      return navigator.clipboard.writeText(text);
    }
    return fallbackCopy(text);
  }

  function bootCopyButtons() {
    document.querySelectorAll('[data-eer-copy]').forEach(function (button) {
      if (button.getAttribute('data-eer-copy-bound')) return;
      button.setAttribute('data-eer-copy-bound', '1');

      button.addEventListener('click', function () {
        var text = button.getAttribute('data-eer-copy') || '';
        var originalText = button.textContent;
        if (!text) return;

        copyToClipboard(text).then(function () {
          button.textContent = 'Copiado';
          setTimeout(function () {
            button.textContent = originalText;
          }, 1600);
        }).catch(function () {
          window.prompt('Copia este enlace:', text);
        });
      });
    });
  }

  function openShareModal(modal) {
    if (!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('eer-share-modal-open');
    var close = modal.querySelector('[data-eer-share-close]');
    if (close) close.focus();
  }

  function closeShareModal(modal) {
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('eer-share-modal-open');
  }

  function bootShareModals() {
    document.addEventListener('click', function (event) {
      var openButton = event.target.closest('[data-eer-share-target]');
      if (openButton) {
        event.preventDefault();
        openShareModal(document.getElementById(openButton.getAttribute('data-eer-share-target')));
        return;
      }

      var closeButton = event.target.closest('[data-eer-share-close]');
      if (closeButton) {
        event.preventDefault();
        closeShareModal(closeButton.closest('.eer-share-modal'));
        return;
      }

      if (event.target.classList && event.target.classList.contains('eer-share-modal')) {
        closeShareModal(event.target);
      }
    });

    document.addEventListener('keydown', function (event) {
      if (event.key !== 'Escape') return;
      document.querySelectorAll('.eer-share-modal.is-open').forEach(closeShareModal);
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    bootResponsiveTables();
    bootInviteRosters();
    bootCopyButtons();
    bootShareModals();
  });
})();
