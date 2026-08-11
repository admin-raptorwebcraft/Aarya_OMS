/* Aarya IMS: Smile Hospitality — app scripts */
(function () {
  'use strict';

  // Password visibility toggles
  document.querySelectorAll('.eye-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var input = document.getElementById(btn.getAttribute('data-target'));
      if (!input) return;
      var show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      btn.querySelector('i').className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });
  });

  // Mobile sidebar toggle
  var sidebar = document.getElementById('appSidebar');
  var openBtn = document.getElementById('sidebarToggle');
  if (sidebar && openBtn) {
    openBtn.addEventListener('click', function () {
      sidebar.classList.toggle('show');
      var bd = document.getElementById('sidebarBackdrop');
      if (sidebar.classList.contains('show')) {
        if (!bd) {
          bd = document.createElement('div');
          bd.id = 'sidebarBackdrop';
          bd.className = 'sidebar-backdrop';
          bd.addEventListener('click', function () { sidebar.classList.remove('show'); bd.remove(); });
          document.body.appendChild(bd);
        }
      } else if (bd) { bd.remove(); }
    });
  }

  // Auto-dismiss alerts
  document.querySelectorAll('.alert[data-auto-dismiss]').forEach(function (a) {
    setTimeout(function () {
      var close = a.querySelector('.btn-close');
      if (close) close.click();
    }, 4500);
  });

  // Confirm links with data-confirm
  document.querySelectorAll('form[data-confirm], a[data-confirm]').forEach(function (el) {
    el.addEventListener('submit', function (e) {
      if (!confirm(el.getAttribute('data-confirm') || 'Are you sure?')) e.preventDefault();
    });
    el.addEventListener('click', function (e) {
      if (el.tagName === 'A' && !confirm(el.getAttribute('data-confirm') || 'Are you sure?')) e.preventDefault();
    });
  });
})();
