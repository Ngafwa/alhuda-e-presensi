/**
 * Al-Huda E-Presensi & SPK DCMSort - Frontend Vanilla JavaScript
 * Berkomunikasi dengan REST API PHP & Basis Data MySQL
 */
(function () {
  'use strict';

  const state = {
    user: null,
    dashboard: null,
    activeCategoryFilter: 'ALL',
    activeQrSessionId: null,
    qrInterval: null,
  };

  function $(id) {
    return document.getElementById(id);
  }

  function escapeHtml(value) {
    return String(value ?? '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  async function apiFetch(url, options = {}) {
    const config = {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers: { Accept: 'application/json' },
    };
    if (options.body !== undefined) {
      config.headers['Content-Type'] = 'application/json';
      config.body = JSON.stringify(options.body);
    }
    const res = await fetch(url, config);
    const data = await res.json().catch(() => ({}));
    if (!res.ok) {
      throw new Error(data.message || 'Terjadi kesalahan saat menghubungi server PHP.');
    }
    return data;
  }

  function formatDateTime(ms) {
    const d = new Date(Number(ms));
    return d.toLocaleString('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function updateClock() {
    const el = $('login-clock');
    if (el) {
      el.textContent = new Date().toLocaleTimeString('id-ID', {
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
      });
    }
  }

  function showApp(user) {
    state.user = user;
    $('login-view').classList.add('hidden');
    $('app-view').classList.remove('hidden');
    $('user-name').textContent = user.fullName;
    $('user-role').textContent = `${user.role} · ${user.username}`;
    if (user.role !== 'ADMIN') {
      $('nav-admin').classList.add('hidden');
    } else {
      $('nav-admin').classList.remove('hidden');
    }
    loadDashboard();
    loadSessions();
    if (user.role === 'ADMIN') {
      loadUsers();
    }
  }

  function showLogin() {
    state.user = null;
    if (state.qrInterval) {
      clearInterval(state.qrInterval);
      state.qrInterval = null;
    }
    $('app-view').classList.add('hidden');
    $('login-view').classList.remove('hidden');
  }

  async function checkSession() {
    try {
      const res = await apiFetch('api/auth.php?action=me');
      if (res.user) {
        showApp(res.user);
      } else {
        showLogin();
      }
    } catch {
      showLogin();
    }
  }

  async function loadDashboard() {
    const classId = $('filter-class').value;
    const qs = classId ? `?classId=${encodeURIComponent(classId)}` : '';
    try {
      const data = await apiFetch(`api/dashboard.php${qs}`);
      state.dashboard = data;
      renderClassSelectors(data.classes || []);
      renderKpis(data.kpi, data.dcmsort);
      renderDcmSort(data.dcmsort);
      renderAuditLogs(data.auditLogs || []);
    } catch (err) {
      alert(err.message);
    }
  }

  function renderClassSelectors(classes) {
    const filterEl = $('filter-class');
    const prevFilter = filterEl.value;
    filterEl.innerHTML = '<option value="">Semua Kelas</option>';
    const sessSelect = $('session-class');
    const newClassSelect = $('new-class');
    sessSelect.innerHTML = '';
    newClassSelect.innerHTML = '<option value="">-- Kelas (untuk Siswa) --</option>';

    classes.forEach((c) => {
      const opt = `<option value="${c.id}">${escapeHtml(c.name)} (${escapeHtml(c.academicYear)})</option>`;
      filterEl.insertAdjacentHTML('beforeend', opt);
      sessSelect.insertAdjacentHTML('beforeend', opt);
      newClassSelect.insertAdjacentHTML('beforeend', opt);
    });
    if (prevFilter) filterEl.value = prevFilter;
  }

  function renderKpis(kpi, dcm) {
    $('kpi-grid').innerHTML = `
      <div class="kpi-card">
        <span>Total Siswa Dievaluasi</span>
        <strong>${kpi.totalStudents}</strong>
      </div>
      <div class="kpi-card">
        <span>Tingkat Kehadiran</span>
        <strong>${kpi.attendanceRate}%</strong>
      </div>
      <div class="kpi-card">
        <span>Total Alpha / Terlambat</span>
        <strong>${kpi.alpha} / ${kpi.terlambat}</strong>
      </div>
      <div class="kpi-card">
        <span>Prioritas Tinggi (Cl3)</span>
        <strong style="color:#b91c1c">${dcm.highPriorityCount} Siswa</strong>
      </div>
    `;
  }

  function renderDcmSort(dcm) {
    $('dcmsort-meta').textContent =
      `Rasio z = ${dcm.ratioZ} · Interval u = ${dcm.unitIntervalU} · Batas U(b1) = ${dcm.thresholds.b1.toFixed(4)} · Batas U(b2) = ${dcm.thresholds.b2.toFixed(4)}`;

    $('dcmsort-tiers').innerHTML = `
      <div class="tier-card tier-high ${state.activeCategoryFilter === 'PRIORITAS_TINGGI' ? 'active' : ''}" data-cat="PRIORITAS_TINGGI">
        <span class="badge badge-high">Cl3 · Prioritas Tinggi</span>
        <strong>${dcm.highPriorityCount} Siswa</strong>
        <p class="muted">Utilitas U(a) &ge; ${dcm.thresholds.b2.toFixed(4)} (Konseling BK &amp; Panggil Wali)</p>
      </div>
      <div class="tier-card tier-med ${state.activeCategoryFilter === 'PRIORITAS_SEDANG' ? 'active' : ''}" data-cat="PRIORITAS_SEDANG">
        <span class="badge badge-med">Cl2 · Prioritas Sedang</span>
        <strong>${dcm.mediumPriorityCount} Siswa</strong>
        <p class="muted">${dcm.thresholds.b1.toFixed(4)} &le; U(a) &lt; ${dcm.thresholds.b2.toFixed(4)} (Pembinaan Wali Kelas)</p>
      </div>
      <div class="tier-card tier-good ${state.activeCategoryFilter === 'DISIPLIN_BAIK' ? 'active' : ''}" data-cat="DISIPLIN_BAIK">
        <span class="badge badge-good">Cl1 · Disiplin Baik</span>
        <strong>${dcm.goodDisciplineCount} Siswa</strong>
        <p class="muted">U(a) &lt; ${dcm.thresholds.b1.toFixed(4)} (Pertahankan Kedisiplinan)</p>
      </div>
    `;

    document.querySelectorAll('#dcmsort-tiers .tier-card').forEach((card) => {
      card.addEventListener('click', () => {
        const cat = card.getAttribute('data-cat');
        state.activeCategoryFilter = state.activeCategoryFilter === cat ? 'ALL' : cat;
        renderDcmSort(state.dashboard.dcmsort);
      });
    });

    // Matriks kriteria
    $('criteria-tbody').innerHTML = dcm.criteria
      .map(
        (c) => `
      <tr>
        <td class="mono"><strong>${escapeHtml(c.code)}</strong></td>
        <td>${escapeHtml(c.name)}</td>
        <td>${escapeHtml(c.type)}</td>
        <td>R${c.rankOrder}</td>
        <td>${c.blankCardsAfterRank === null ? '-' : c.blankCardsAfterRank}</td>
        <td class="mono">${Number(c.nonNormalizedWeight).toFixed(4)}</td>
        <td class="mono"><strong>${Number(c.weight).toFixed(4)} (${(c.weight * 100).toFixed(2)}%)</strong></td>
      </tr>`
      )
      .join('');

    // Profil Batas (Limiting Profiles)
    $('profiles-tbody').innerHTML = dcm.limitingProfiles
      .map(
        (p) => `
      <tr>
        <td class="mono"><strong>${escapeHtml(p.code)}</strong></td>
        <td>${escapeHtml(p.label)}</td>
        <td>${p.rawValues.c1} kali</td>
        <td>${p.rawValues.c2} kali</td>
        <td>${p.rawValues.c3}%</td>
        <td>${p.rawValues.c4} kali</td>
        <td class="mono"><strong>${Number(p.globalUtility).toFixed(4)}</strong></td>
      </tr>`
      )
      .join('');

    // Tabel klasifikasi siswa
    const rows = dcm.rankings.filter(
      (r) => state.activeCategoryFilter === 'ALL' || r.category === state.activeCategoryFilter
    );
    $('rankings-tbody').innerHTML = rows
      .map((r) => {
        const badgeClass =
          r.classCode === 'Cl3'
            ? 'badge-high'
            : r.classCode === 'Cl2'
            ? 'badge-med'
            : 'badge-good';
        return `
        <tr>
          <td class="mono">${r.rank}</td>
          <td class="mono">${escapeHtml(r.nis)}</td>
          <td><strong>${escapeHtml(r.fullName)}</strong></td>
          <td>${escapeHtml(r.className)}</td>
          <td class="mono">${r.alphaCount}</td>
          <td class="mono">${r.terlambatCount}</td>
          <td class="mono">${r.attendanceRate}%</td>
          <td class="mono">${r.izinSakitCount}</td>
          <td class="mono"><strong>${Number(r.globalUtility).toFixed(4)}</strong></td>
          <td><span class="badge ${badgeClass}">${escapeHtml(r.categoryLabel)}</span></td>
          <td>${escapeHtml(r.recommendation)}</td>
        </tr>`;
      })
      .join('');
  }

  function renderAuditLogs(logs) {
    $('audit-tbody').innerHTML = logs
      .map(
        (l) => `
      <tr>
        <td class="mono">${formatDateTime(l.createdAt)}</td>
        <td>${escapeHtml(l.action)}</td>
        <td class="mono">${escapeHtml(l.reasonCode)}</td>
        <td>${escapeHtml(l.userName || '-')}</td>
        <td>${escapeHtml(l.detail)}</td>
        <td class="mono">${escapeHtml(l.clientIp || '-')}</td>
      </tr>`
      )
      .join('');
  }

  async function loadSessions() {
    try {
      const data = await apiFetch('api/sessions.php?action=list');
      const sessions = data.sessions || [];
      const scanSel = $('scan-session-id');
      scanSel.innerHTML = sessions
        .map(
          (s) =>
            `<option value="${s.id}">#${s.id} · ${escapeHtml(s.className)} · ${escapeHtml(s.subjectName)} (${s.status})</option>`
        )
        .join('');

      $('sessions-tbody').innerHTML = sessions
        .map(
          (s) => `
        <tr>
          <td class="mono">#${s.id}</td>
          <td>${escapeHtml(s.className)}</td>
          <td>${escapeHtml(s.subjectName)}</td>
          <td>${escapeHtml(s.teacherName)}</td>
          <td><span class="badge ${s.status === 'ACTIVE' ? 'badge-good' : 'badge-med'}">${s.status}</span></td>
          <td class="mono">${s.presentCount}/${s.totalStudents}</td>
          <td>
            ${
              s.status === 'ACTIVE'
                ? `<button type="button" class="btn btn-secondary" data-qr-id="${s.id}" style="height:28px;font-size:12px;">Lihat QR</button>
                   <button type="button" class="btn btn-danger-sm" data-close-id="${s.id}">Tutup Sesi</button>`
                : '<span class="muted">Selesai</span>'
            }
          </td>
        </tr>`
        )
        .join('');

      document.querySelectorAll('[data-qr-id]').forEach((btn) => {
        btn.addEventListener('click', () => startQrPolling(Number(btn.getAttribute('data-qr-id'))));
      });
      document.querySelectorAll('[data-close-id]').forEach((btn) => {
        btn.addEventListener('click', () => closeSession(Number(btn.getAttribute('data-close-id'))));
      });
    } catch {
      // Abaikan jika sesi belum tersedia
    }
  }

  async function startQrPolling(sessionId) {
    state.activeQrSessionId = sessionId;
    if (state.qrInterval) clearInterval(state.qrInterval);

    const fetchQr = async () => {
      try {
        const res = await apiFetch(`api/sessions.php?action=qr&sessionId=${sessionId}`);
        $('active-qr-box').classList.remove('hidden');
        $('qr-token-text').textContent = res.qr.token;
        const sec = Math.ceil(res.qr.remainingMs / 1000);
        $('qr-countdown').textContent = `Sesi #${sessionId} · Slot #${res.qr.slot} · Rotasi berikutnya dalam ~${sec} detik`;
      } catch {
        clearInterval(state.qrInterval);
      }
    };

    await fetchQr();
    state.qrInterval = setInterval(fetchQr, 5000);
  }

  async function closeSession(sessionId) {
    try {
      await apiFetch('api/sessions.php?action=close', {
        method: 'POST',
        body: { sessionId },
      });
      if (state.activeQrSessionId === sessionId && state.qrInterval) {
        clearInterval(state.qrInterval);
        $('active-qr-box').classList.add('hidden');
      }
      await loadSessions();
      await loadDashboard();
    } catch (err) {
      alert(err.message);
    }
  }

  async function loadUsers() {
    try {
      const data = await apiFetch('api/admin.php?action=users');
      $('users-tbody').innerHTML = (data.users || [])
        .map(
          (u) => `
        <tr>
          <td class="mono">${u.id}</td>
          <td><strong>${escapeHtml(u.fullName)}</strong></td>
          <td class="mono">${escapeHtml(u.username)}</td>
          <td>${escapeHtml(u.email)}</td>
          <td><span class="badge badge-good">${escapeHtml(u.role)}</span></td>
          <td>${escapeHtml(u.className || '-')}</td>
        </tr>`
        )
        .join('');
    } catch {
      // Abaikan jika bukan admin
    }
  }

  // Event Listeners
  $('login-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const errEl = $('login-error');
    errEl.classList.add('hidden');
    try {
      const res = await apiFetch('api/auth.php?action=login', {
        method: 'POST',
        body: {
          identifier: $('login-identifier').value.trim(),
          password: $('login-password').value,
        },
      });
      showApp(res.user);
    } catch (err) {
      errEl.textContent = err.message;
      errEl.classList.remove('hidden');
    }
  });

  $('logout-btn').addEventListener('click', async () => {
    await apiFetch('api/auth.php?action=logout', { method: 'POST' }).catch(() => {});
    showLogin();
  });

  document.querySelectorAll('.nav-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
      const target = btn.getAttribute('data-tab');
      document.querySelectorAll('.nav-btn').forEach((b) => b.classList.remove('active'));
      btn.classList.add('active');
      document.querySelectorAll('.tab-panel').forEach((p) => p.classList.add('hidden'));
      $(`tab-${target}`).classList.remove('hidden');
    });
  });

  $('filter-class').addEventListener('change', loadDashboard);
  $('refresh-dashboard').addEventListener('click', loadDashboard);
  $('toggle-matrix-btn').addEventListener('click', () => {
    $('dcmsort-matrix').classList.toggle('hidden');
  });

  $('open-session-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await apiFetch('api/sessions.php?action=open', {
        method: 'POST',
        body: {
          classId: Number($('session-class').value),
          subjectName: $('session-subject').value.trim(),
          durationMinutes: Number($('session-duration').value),
          lateAfterMinutes: Number($('session-late').value),
        },
      });
      await loadSessions();
      startQrPolling(res.sessionId);
    } catch (err) {
      alert(err.message);
    }
  });

  $('scan-nis-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fb = $('scan-feedback');
    fb.className = 'alert hidden';
    try {
      const res = await apiFetch('api/sessions.php?action=scan', {
        method: 'POST',
        body: {
          sessionId: Number($('scan-session-id').value),
          nis: $('scan-nis').value.trim(),
          status: $('scan-status').value,
          note: $('scan-note').value.trim(),
        },
      });
      fb.textContent = res.message;
      fb.className = 'alert alert-success';
      $('scan-nis').value = '';
      $('scan-note').value = '';
      await loadDashboard();
      await loadSessions();
    } catch (err) {
      fb.textContent = err.message;
      fb.className = 'alert alert-danger';
    }
  });

  $('create-user-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const fb = $('admin-feedback');
    fb.className = 'alert hidden';
    try {
      const res = await apiFetch('api/admin.php?action=create_user', {
        method: 'POST',
        body: {
          fullName: $('new-fullname').value.trim(),
          username: $('new-username').value.trim(),
          email: $('new-email').value.trim(),
          password: $('new-password').value,
          role: $('new-role').value,
          classId: $('new-class').value || null,
        },
      });
      fb.textContent = res.message;
      fb.className = 'alert alert-success';
      e.target.reset();
      await loadUsers();
      await loadDashboard();
    } catch (err) {
      fb.textContent = err.message;
      fb.className = 'alert alert-danger';
    }
  });

  setInterval(updateClock, 1000);
  updateClock();
  checkSession();
})();
