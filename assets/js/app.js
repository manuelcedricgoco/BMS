// Barangay 7 Lumang Bayan — Global JS

document.addEventListener('DOMContentLoaded', () => {
  // Fade out the global loader
  const loader = document.getElementById('global-loader');
  if (loader) {
    setTimeout(() => {
      loader.style.opacity = '0';
      setTimeout(() => loader.remove(), 300);
    }, 250);
  }

  // Stagger portal entrance — this used to run on EVERY page load (any
  // sidebar click is a full page reload), so the header and main content
  // fade-in animation replayed on every single navigation, which read as
  // the page "blinking". It should really only play once, right after
  // login, same as the full-screen loader above (`$showEntryLoader`) —
  // `#global-loader` is only ever rendered in the markup on that one page,
  // so its presence is a reliable signal we're on that entrance load.
  if (loader) {
    document.querySelectorAll('.stagger').forEach(el => el.classList.add('anim-fade-up'));
  }

  // Sidebar (mobile off-canvas)
  const sidebar = document.getElementById('sidebar');
  const overlay = document.getElementById('sidebarOverlay');
  const openBtn = document.getElementById('sidebarToggle');
  const closeBtn = document.getElementById('sidebarClose');
  const collapseBtn = document.getElementById('sidebarCollapse');

  function openSidebar() {
    sidebar?.classList.add('open');
    overlay?.classList.remove('hidden');
  }
  function closeSidebar() {
    sidebar?.classList.remove('open');
    overlay?.classList.add('hidden');
  }
  openBtn?.addEventListener('click', openSidebar);
  closeBtn?.addEventListener('click', closeSidebar);
  overlay?.addEventListener('click', closeSidebar);

  collapseBtn?.addEventListener('click', () => {
    const isCollapsed = sidebar?.classList.toggle('collapsed');
    try { localStorage.setItem('sidebarCollapsed', isCollapsed ? '1' : '0'); } catch (e) {}
  });

  // Mobile nav (landing page)
  const navToggle = document.getElementById('navToggle');
  const mobileNav = document.getElementById('mobileNav');
  navToggle?.addEventListener('click', () => mobileNav?.classList.toggle('hidden'));

  initDropdowns();
  initSidebarScrollMemory();
  initSidebarTooltips();
  initModalDismiss();
});

/**
 * Every module's add/edit dialog is a full-screen overlay element whose id
 * ends in "Modal" and is shown by swapping `hidden` for `flex`. Give all of
 * them consistent, expected dismissal: Escape key and a click on the dimmed
 * backdrop (not inside the dialog card) both close the top-most open one.
 */
function initModalDismiss() {
  const openModals = () => Array.from(document.querySelectorAll('[id$="Modal"].flex'));
  const close = (m) => { m.classList.add('hidden'); m.classList.remove('flex'); };
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const list = openModals();
    if (list.length) close(list[list.length - 1]);
  });
  document.querySelectorAll('[id$="Modal"]').forEach(m => {
    m.addEventListener('mousedown', (e) => { if (e.target === m) close(m); });
    m.setAttribute('role', 'dialog');
    m.setAttribute('aria-modal', 'true');
  });
  // Focus the first field when a dialog opens, for keyboard users.
  const observer = new MutationObserver((muts) => {
    muts.forEach(mu => {
      const m = mu.target;
      if (m.classList.contains('flex')) {
        const first = m.querySelector('input:not([type=hidden]):not([disabled]), select, textarea');
        if (first && document.activeElement !== first) setTimeout(() => first.focus(), 30);
      }
    });
  });
  document.querySelectorAll('[id$="Modal"]').forEach(m => observer.observe(m, { attributes: true, attributeFilter: ['class'] }));
}

/**
 * Shows each nav link's label in a floating tooltip on hover, but only
 * while the sidebar is collapsed to icon-only mode (data-label is already
 * on every link — see includes/sidebar.php). Built in JS and appended to
 * <body>, positioned via getBoundingClientRect(), rather than a CSS ::after
 * on the link itself: the link lives inside #sidebar nav, which has
 * overflow-y-auto, and per the CSS overflow spec that forces overflow-x to
 * clip too — so a ::after positioned outside the link's box would just be
 * cut off and never actually visible.
 */
function initSidebarTooltips() {
  const sidebar = document.getElementById('sidebar');
  if (!sidebar) return;

  const tip = document.createElement('div');
  tip.className = 'sidebar-tooltip hidden';
  document.body.appendChild(tip);

  sidebar.querySelectorAll('nav a[data-label]').forEach(link => {
    link.addEventListener('mouseenter', () => {
      if (!sidebar.classList.contains('collapsed')) return;
      const rect = link.getBoundingClientRect();
      tip.textContent = link.dataset.label;
      tip.style.left = (rect.right + 8) + 'px';
      tip.style.top = (rect.top + rect.height / 2) + 'px';
      tip.style.transform = 'translateY(-50%)';
      tip.classList.remove('hidden');
    });
    link.addEventListener('mouseleave', () => tip.classList.add('hidden'));
  });

  // If the sidebar gets un-collapsed while a tooltip happens to be showing
  // (e.g. via the collapse button right after a hover), hide it immediately
  // rather than leaving a stale label floating on screen.
  document.getElementById('sidebarCollapse')?.addEventListener('click', () => tip.classList.add('hidden'));
}

/**
 * Every sidebar link is a normal <a href> that triggers a full page reload
 * (this app is server-rendered, not an SPA) — so each click tears down the
 * DOM, including the <nav id="sidebar"> scroll container, and rebuilds it
 * from scratch at scrollTop 0. That's what made the sidebar look like it
 * "reset to the top": you'd scroll down to e.g. the SYSTEM section, click a
 * link, and the freshly-loaded page's sidebar had no memory of where you
 * were, even though the link you clicked is right there in that same spot.
 *
 * Fix: remember the sidebar's scroll position across page loads (sessionStorage,
 * so it's per-tab/session and never sent to the server) and restore it
 * immediately after the new page's sidebar renders. We also save on every
 * link click (not just on unload) since a full navigation doesn't reliably
 * fire scroll/unload handlers in every browser.
 */
function initSidebarScrollMemory() {
  const nav = document.querySelector('#sidebar nav');
  if (!nav) return;
  const KEY = 'sidebarScrollTop';

  const saved = sessionStorage.getItem(KEY);
  if (saved !== null) nav.scrollTop = parseInt(saved, 10) || 0;

  nav.addEventListener('scroll', () => {
    sessionStorage.setItem(KEY, String(nav.scrollTop));
  }, { passive: true });

  // Belt-and-suspenders: also capture the position right as a nav link is
  // clicked, in case the scroll listener's last value hasn't been flushed
  // before the browser navigates away.
  nav.querySelectorAll('a[href]').forEach(link => {
    link.addEventListener('click', () => {
      sessionStorage.setItem(KEY, String(nav.scrollTop));
    });
  });
}

/**
 * Shared registry so header dropdowns (notifications, profile menu, and any
 * future ones) never end up open at the same time. Each dropdown registers
 * a close() function; opening one closes every other first, and a single
 * outside-click / Escape listener closes whichever is open. This replaces
 * the old per-dropdown "stopPropagation + own document listener" approach,
 * which had a real bug: stopPropagation() on one trigger silently blocked
 * the *other* dropdown's outside-click listener from ever running, so two
 * panels could end up open and visually overlapping at once.
 */
const openDropdowns = [];
function registerDropdown(trigger, panel, onOpen) {
  function isOpen() { return !panel.classList.contains('hidden'); }
  function close() { panel.classList.add('hidden'); }
  function open() {
    openDropdowns.forEach(d => d !== api && d.close());
    panel.classList.remove('hidden');
    onOpen?.();
  }
  const api = { close, isOpen };
  openDropdowns.push(api);

  trigger.addEventListener('click', (e) => {
    e.stopPropagation();
    isOpen() ? close() : open();
  });
  panel.addEventListener('click', (e) => e.stopPropagation());
  return api;
}

function initDropdowns() {
  initNotifications();
  initProfileMenu();
  document.addEventListener('click', () => openDropdowns.forEach(d => d.close()));
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') openDropdowns.forEach(d => d.close()); });
}

/** Header notification bell: fetches real notifications from modules/notifications.php */
function initNotifications() {
  const btn = document.getElementById('notifBtn');
  const panel = document.getElementById('notifPanel');
  const list = document.getElementById('notifList');
  const badge = document.getElementById('notifBadge');
  const markAllBtn = document.getElementById('notifMarkAll');
  if (!btn || !panel || typeof window.APP_BASE_URL === 'undefined') return;

  const endpoint = window.APP_BASE_URL + '/modules/notifications.php';
  let loaded = false;

  function renderBadge(count) {
    if (count > 0) {
      badge.textContent = count > 99 ? '99+' : String(count);
      badge.classList.remove('hidden');
    } else {
      badge.classList.add('hidden');
    }
  }

  function renderList(items) {
    if (!items.length) {
      list.innerHTML = '<div class="px-4 py-8 text-center text-sm text-gray-400"><i class="fa-regular fa-bell-slash text-2xl mb-2 block"></i>No notifications yet.</div>';
      return;
    }
    list.innerHTML = items.map(n => `
      <a href="#" data-id="${Number(n.id)}" data-link="${escapeHtml(n.link || '')}" class="notif-item flex gap-3 px-4 py-3 text-sm hover:bg-gray-50 ${n.is_read ? '' : 'bg-brand-50/60'}">
        <span class="w-8 h-8 rounded-full bg-brand-100 text-brand-700 flex items-center justify-center shrink-0 mt-0.5"><i class="fa-solid ${escapeHtml(n.icon || 'fa-bell')} text-xs"></i></span>
        <span class="min-w-0 flex-1">
          <span class="block font-medium text-gray-700 truncate">${n.title}</span>
          ${n.message ? `<span class="block text-gray-500 text-xs mt-0.5 line-clamp-2">${n.message}</span>` : ''}
          <span class="block text-gray-400 text-[11px] mt-1">${escapeHtml(n.time_ago)}</span>
        </span>
        ${n.is_read ? '' : '<span class="w-2 h-2 rounded-full bg-brand-600 shrink-0 mt-1.5"></span>'}
      </a>
    `).join('');
  }

  function escapeHtml(s) {
    return (s || '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
  }

  function load() {
    fetch(endpoint + '?action=list')
      .then(r => r.json())
      .then(data => {
        if (!data.ok) return;
        renderBadge(data.unread);
        const items = data.notifications.map(n => ({ ...n, title: escapeHtml(n.title), message: escapeHtml(n.message) }));
        renderList(items);
        loaded = true;
      })
      .catch(() => { list.innerHTML = '<div class="px-4 py-6 text-center text-sm text-red-400">Could not load notifications.</div>'; });
  }

  registerDropdown(btn, panel, () => { if (!loaded) load(); });

  list.addEventListener('click', (e) => {
    const item = e.target.closest('.notif-item');
    if (!item) return;
    e.preventDefault();
    const id = item.dataset.id;
    const link = item.dataset.link;
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: `action=mark_read&id=${encodeURIComponent(id)}&csrf_token=${encodeURIComponent(window.CSRF_TOKEN)}`
    }).then(r => r.json()).then(data => {
      if (data.ok) renderBadge(data.unread);
    }).catch(() => {}).finally(() => {
      // Only follow app-relative links (server-generated), never arbitrary URLs.
      if (link && link.startsWith('/') && !link.startsWith('//')) window.location.href = link;
      else { loaded = false; load(); }
    });
  });

  markAllBtn?.addEventListener('click', (e) => {
    e.stopPropagation();
    fetch(endpoint, {
      method: 'POST',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
      body: `action=mark_all_read&csrf_token=${encodeURIComponent(window.CSRF_TOKEN)}`
    }).then(r => r.json()).then(() => { loaded = false; load(); renderBadge(0); });
  });

  // Keep the unread badge current in the background without opening the panel.
  load();
  setInterval(() => {
    fetch(endpoint + '?action=list&poll=1').then(r => r.json()).then(data => data.ok && renderBadge(data.unread)).catch(() => {});
  }, 60000);
}

/** Header profile dropdown (View/Edit Profile, Change Password, Logout) */
function initProfileMenu() {
  const btn = document.getElementById('profileBtn');
  const panel = document.getElementById('profilePanel');
  if (!btn || !panel) return;
  registerDropdown(btn, panel);
}

/**
 * SweetAlert2 loads from a CDN (see includes/header.php). If that request
 * is ever blocked or fails (offline dev server, ad-blocker, flaky network,
 * corporate proxy, etc.), `Swal` is undefined and every button that goes
 * through it — Publish, Unpublish, Delete, Logout — silently does nothing:
 * preventDefault() has already stopped the form submit, then the very next
 * line throws "Swal is not defined" and the rest of the handler never runs.
 * There's no visible error to the user, it just looks dead. Fall back to a
 * plain native confirm() in that case so the action still goes through.
 */
function hasSwal() { return typeof Swal !== 'undefined'; }

function confirmLogout(evt) {
  evt.preventDefault();
  const form = evt.currentTarget.closest('form') || document.getElementById('logoutForm');
  if (!hasSwal()) {
    if (confirm('Log out? You will need to sign in again to access the portal.')) form.submit();
    return false;
  }
  Swal.fire({
    title: 'Log out?',
    text: 'You will need to sign in again to access the portal.',
    icon: 'question',
    showCancelButton: true,
    confirmButtonText: 'Logout',
    cancelButtonText: 'Cancel',
    buttonsStyling: false,
    reverseButtons: true,
    customClass: {
      popup: 'swal-modern',
      icon: 'swal-modern-icon swal-modern-icon-question',
      title: 'swal-modern-title',
      htmlContainer: 'swal-modern-text',
      actions: 'swal-modern-actions',
      confirmButton: 'btn btn-danger',
      cancelButton: 'btn btn-secondary',
    },
  }).then(res => { if (res.isConfirmed) form.submit(); });
  return false;
}

/**
 * Generic confirm-then-submit for dangerous actions.
 * Usage: <button onclick="confirmAction(event, {title, text, icon, confirmText, danger})">
 * The button must be inside a <form> that posts to the action endpoint.
 */
function confirmAction(evt, opts) {
  evt.preventDefault();
  // Capture these now, synchronously, while the event is still live. By the
  // time Swal's promise resolves (after the user clicks Confirm), the click
  // event has already finished dispatching and evt.currentTarget is null —
  // that's what threw "Cannot set properties of null (setting 'disabled')"
  // and killed the handler before it ever reached form.submit().
  const btn = evt.currentTarget;
  const form = btn.closest('form');
  if (!hasSwal()) {
    if (confirm(opts.title || 'Are you sure?')) {
      btn.disabled = true;
      form.submit();
    }
    return false;
  }
  Swal.fire({
    title: opts.title || 'Are you sure?',
    text: opts.text || 'This action cannot be undone.',
    icon: opts.icon || 'warning',
    showCancelButton: true,
    confirmButtonText: opts.confirmText || 'Confirm',
    cancelButtonText: 'Cancel',
    buttonsStyling: false,
    reverseButtons: true,
    customClass: {
      popup: 'swal-modern',
      icon: `swal-modern-icon swal-modern-icon-${opts.icon || 'warning'}`,
      title: 'swal-modern-title',
      htmlContainer: 'swal-modern-text',
      actions: 'swal-modern-actions',
      confirmButton: opts.danger ? 'btn btn-danger' : 'btn btn-primary',
      cancelButton: 'btn btn-secondary',
    },
  }).then(res => {
    if (res.isConfirmed) {
      btn.disabled = true;
      btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin"></i> Processing...';
      form.submit();
    }
  });
  return false;
}

function toast(icon, message) {
  if (!hasSwal()) { return; }
  Swal.fire({
    toast: true,
    position: 'top-end',
    icon,
    title: message,
    showConfirmButton: false,
    timer: 2500,
    timerProgressBar: true,
    customClass: { popup: 'swal-modern-toast' },
  });
}

// ---- Global Search (Feature 1) ----
(function () {
  const input = document.getElementById('globalSearchInput');
  const panel = document.getElementById('globalSearchResults');
  if (!input || !panel) return;

  let debounceTimer = null;
  let currentController = null;

  function escapeHtml(str) {
    const d = document.createElement('div');
    d.textContent = str ?? '';
    return d.innerHTML;
  }

  function render(data) {
    if (!data.results || data.results.length === 0) {
      panel.innerHTML = '<div class="px-4 py-6 text-center text-sm text-gray-400">No matches found.</div>';
      panel.classList.remove('hidden');
      return;
    }
    let html = '';
    data.results.forEach(group => {
      html += `<div class="px-3 pt-3 pb-1 text-[10.5px] font-bold tracking-wide text-gray-400 uppercase">${escapeHtml(group.category)}</div>`;
      group.items.forEach(item => {
        html += `<a href="${escapeHtml(item.url)}" class="flex items-center justify-between gap-2 px-4 py-2 hover:bg-gray-50 text-sm">
          <span class="min-w-0">
            <span class="block font-medium text-gray-800 truncate">${escapeHtml(item.title)}</span>
            ${item.subtitle ? `<span class="block text-xs text-gray-400 truncate">${escapeHtml(item.subtitle)}</span>` : ''}
          </span>
          ${item.status ? `<span class="badge shrink-0">${escapeHtml(item.status)}</span>` : ''}
        </a>`;
      });
    });
    html += `<a href="${window.APP_BASE_URL}/modules/search.php?q=${encodeURIComponent(input.value)}" class="block text-center px-4 py-2.5 text-sm font-medium text-brand-600 hover:bg-gray-50 border-t border-gray-100">View all results</a>`;
    panel.innerHTML = html;
    panel.classList.remove('hidden');
  }

  input.addEventListener('input', () => {
    const q = input.value.trim();
    clearTimeout(debounceTimer);
    if (q.length < 2) {
      panel.classList.add('hidden');
      return;
    }
    debounceTimer = setTimeout(() => {
      if (currentController) currentController.abort();
      currentController = new AbortController();
      fetch(`${window.APP_BASE_URL}/modules/search.php?ajax=1&q=${encodeURIComponent(q)}`, { signal: currentController.signal })
        .then(r => r.json())
        .then(render)
        .catch(() => {});
    }, 250);
  });

  document.addEventListener('click', (e) => {
    if (!panel.contains(e.target) && e.target !== input) {
      panel.classList.add('hidden');
    }
  });
})();
