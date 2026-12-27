/**
 * PostVault Admin Controller (Vanilla ES6, zero jQuery dependency).
 */
(function () {
  'use strict';

  const cfg = window.PostVaultConfig || {};
  const t = cfg.i18n || {};

  let activeJobId = 0;
  let isPaused = false;
  let pollingActive = false;

  const qs = (sel, root = document) => root.querySelector(sel);
  const qsa = (sel, root = document) => Array.from(root.querySelectorAll(sel));

  function esc(str) {
    const div = document.createElement('div');
    div.textContent = str == null ? '' : String(str);
    return div.innerHTML;
  }

  function toast(message, type = 'info') {
    const stack = qs('#pv-toasts');
    if (!stack) return;
    const iconMap = {
      success: 'ri-checkbox-circle-line',
      error: 'ri-error-warning-line',
      warning: 'ri-alert-line',
      info: 'ri-information-line',
    };
    const el = document.createElement('div');
    el.className = 'pv-toast is-' + type;
    el.innerHTML = `<i class="${iconMap[type] || iconMap.info}"></i><span>${esc(message)}</span>`;
    stack.appendChild(el);
    setTimeout(() => {
      el.style.opacity = '0';
      el.style.transition = 'opacity .25s ease';
      setTimeout(() => el.remove(), 260);
    }, 4200);
  }

  function openModal(title, html) {
    const modal = qs('#pv-modal');
    if (!modal) return;
    qs('#pv-modal-title').textContent = title;
    qs('#pv-modal-body').innerHTML = html;
    modal.hidden = false;
  }

  function closeModal() {
    const modal = qs('#pv-modal');
    if (modal) modal.hidden = true;
  }

  async function api(action, params = {}) {
    const body = new URLSearchParams();
    body.set('action', 'postvault_' + action);
    body.set('nonce', cfg.nonce || '');
    Object.keys(params).forEach((k) => {
      const val = params[k];
      body.set(k, typeof val === 'object' && val !== null ? JSON.stringify(val) : String(val));
    });

    const res = await fetch(cfg.ajaxUrl, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
      body: body.toString(),
    });

    const json = await res.json();
    if (!res.ok || !json.success) {
      throw new Error((json.data && json.data.message) || t.errorGeneric || 'Request failed');
    }
    return json.data;
  }

  function switchTab(slug) {
    qsa('.pv-tab').forEach((btn) => {
      const active = btn.dataset.tab === slug;
      btn.classList.toggle('is-active', active);
      btn.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    qsa('.pv-panel').forEach((panel) => {
      panel.classList.toggle('is-active', panel.dataset.panel === slug);
    });
    const url = new URL(window.location.href);
    url.searchParams.set('tab', slug);
    window.history.replaceState({}, '', url.toString());
  }

  function collectExportOptions() {
    const form = qs('#pv-export-form');
    if (!form) return {};

    const fd = new FormData(form);
    const getAll = (key) => fd.getAll(key).map(String);
    const getBool = (key) => {
      const el = form.querySelector(`[name="${key}"]`);
      return el ? el.checked : false;
    };

    return {
      label: String(fd.get('label') || '').trim(),
      post_types: getAll('post_types[]'),
      post_statuses: getAll('post_statuses[]'),
      date_from: String(fd.get('date_from') || ''),
      date_to: String(fd.get('date_to') || ''),
      search: String(fd.get('search') || '').trim(),
      category_ids: getAll('category_ids[]').map(Number).filter(Boolean),
      author_ids: getAll('author_ids[]').map(Number).filter(Boolean),
      include_taxonomies: getBool('include_taxonomies'),
      include_authors: getBool('include_authors'),
      include_author_email: getBool('include_author_email'),
      include_comments: getBool('include_comments'),
      include_seo: getBool('include_seo'),
      include_acf: getBool('include_acf'),
      include_meta: getBool('include_meta'),
      keep_original_content: getBool('keep_original_content'),
      include_media: getBool('include_media'),
      extract_featured: getBool('extract_featured'),
      extract_content_images: getBool('extract_content_images'),
      extract_srcset: getBool('extract_srcset'),
      extract_galleries: getBool('extract_galleries'),
      extract_css_bg: getBool('extract_css_bg'),
      extract_linked_media: getBool('extract_linked_media'),
      download_external: getBool('download_external'),
      media_layout: String(fd.get('media_layout') || 'date'),
      media_variant_mode: String(fd.get('media_variant_mode') || 'referenced'),
      rewrite_media_base: String(fd.get('rewrite_media_base') || '/media/'),
      rewrite_urls: getBool('rewrite_urls'),
      formats: getAll('formats[]'),
      batch_size: Number(fd.get('batch_size') || cfg.defaultBatch || 25),
      media_batch_size: Number(fd.get('media_batch_size') || 20),
      sql_table_prefix: String(fd.get('sql_table_prefix') || 'pv_'),
      include_importer_kit: getBool('include_importer_kit'),
      include_per_post_json: getBool('include_per_post_json'),
    };
  }

  function renderProgress(p) {
    const box = qs('#pv-progress-box');
    if (!box) return;
    box.hidden = false;
    qs('#pv-progress-phase').textContent = p.phase_label || p.phase;
    qs('#pv-progress-pct').textContent = (p.percent || 0) + '%';
    qs('#pv-progress-bar').style.width = (p.percent || 0) + '%';
    qs('#pv-stat-posts').textContent = `${p.processed_posts || 0}/${p.total_posts || 0}`;
    qs('#pv-stat-media').textContent = `${p.processed_media || 0}/${p.total_media || 0}`;
    qs('#pv-stat-missing').textContent = String(p.missing_media || 0);

    const btnPause = qs('#pv-btn-pause');
    const btnResume = qs('#pv-btn-resume');
    const btnCancel = qs('#pv-btn-cancel');
    const completeBox = qs('#pv-complete-box');

    if (p.status === 'completed') {
      btnPause.hidden = true;
      btnResume.hidden = true;
      btnCancel.hidden = true;
      const dlUrl = `${cfg.downloadUrl}?action=postvault_download&job_id=${encodeURIComponent(p.job_id)}&_wpnonce=${encodeURIComponent(cfg.downloadNonce)}`;
      completeBox.hidden = false;
      completeBox.innerHTML = `
        <div><strong><i class="ri-checkbox-circle-line"></i> ${esc(t.jobCompleted || 'Completed')}</strong></div>
        <div class="pv-mono" style="margin:6px 0;word-break:break-all;">${esc(p.archive_filename || '')}</div>
        <a href="${esc(dlUrl)}" class="pv-btn pv-btn-sm pv-btn-primary">
          <i class="ri-download-2-line"></i><span>${esc(t.download || 'Download')}</span>
        </a>
      `;
    } else if (p.status === 'paused') {
      btnPause.hidden = true;
      btnResume.hidden = false;
      btnCancel.hidden = false;
    } else if (p.status === 'failed' || p.status === 'cancelled') {
      btnPause.hidden = true;
      btnResume.hidden = true;
      btnCancel.hidden = true;
      completeBox.hidden = false;
      completeBox.innerHTML = `<i class="ri-error-warning-line"></i> ${esc(p.error_message || p.status)}`;
    } else {
      btnPause.hidden = false;
      btnResume.hidden = true;
      btnCancel.hidden = false;
      completeBox.hidden = true;
    }
  }

  async function runTickLoop() {
    if (pollingActive || !activeJobId || isPaused) return;
    pollingActive = true;
    const startBtn = qs('#pv-btn-start-export');
    if (startBtn) startBtn.disabled = true;

    try {
      while (activeJobId && !isPaused) {
        const progress = await api('tick_job', { job_id: activeJobId });
        renderProgress(progress);
        if (progress.done) {
          if (progress.status === 'completed') {
            toast(t.jobCompleted || 'Backup completed.', 'success');
          } else if (progress.status === 'failed') {
            toast(progress.error_message || t.jobFailed || 'Export failed.', 'error');
          }
          activeJobId = 0;
          break;
        }
        await new Promise((r) => setTimeout(r, 120));
      }
    } catch (err) {
      toast(err.message || t.errorGeneric, 'error');
    } finally {
      pollingActive = false;
      if (startBtn) startBtn.disabled = false;
    }
  }

  function bindEvents() {
    qsa('.pv-tab, .pv-tab-trigger').forEach((el) => {
      el.addEventListener('click', () => switchTab(el.dataset.tab));
    });

    qsa('[data-modal-close]').forEach((el) => {
      el.addEventListener('click', closeModal);
    });

    // Dry-run preview
    const dryBtn = qs('#pv-btn-dry-run');
    if (dryBtn) {
      dryBtn.addEventListener('click', async () => {
        const box = qs('#pv-dry-run-box');
        dryBtn.disabled = true;
        toast(t.runningDryRun || 'Auditing...', 'info');
        try {
          const data = await api('dry_run', { options: collectExportOptions() });
          box.hidden = false;
          let issuesHtml = '';
          if (data.missing_count > 0) {
            const list = data.missing_items.slice(0, 6).map((m) => `<li class="pv-mono" style="word-break:break-all;">#${esc(m.post_id)}: ${esc(m.url)}</li>`).join('');
            issuesHtml = `<div style="margin-top:8px;color:#b45309;"><strong><i class="ri-file-warning-line"></i> Missing (${data.missing_count})</strong><ul style="margin:4px 0 0;padding-inline-start:18px;">${list}</ul></div>`;
          } else {
            issuesHtml = `<div style="margin-top:8px;color:#047857;"><i class="ri-checkbox-circle-line"></i> ${esc(t.noIssues || 'No missing media detected.')}</div>`;
          }
          const sampledNote = data.is_sampled ? `<div class="pv-sub-meta">${esc(t.sampledNotice || '')}</div>` : '';
          box.innerHTML = `
            <strong><i class="ri-eye-line"></i> ${esc(t.dryRunComplete || 'Dry-Run Audit')}</strong>
            ${sampledNote}
            <div class="pv-dry-run-metrics">
              <div><span>Posts</span><strong>${esc(data.total_matching)}</strong></div>
              <div><span>Media</span><strong>${esc(data.unique_media_count)}</strong></div>
              <div><span>Est. Size</span><strong class="pv-ltr-num">${esc(data.estimated_size_human)}</strong></div>
              <div><span>External</span><strong>${esc(data.external_count)}</strong></div>
            </div>
            ${issuesHtml}
          `;
          if (data.sample_post) {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'pv-btn pv-btn-sm pv-btn-outline';
            btn.style.marginTop = '10px';
            btn.innerHTML = '<i class="ri-code-s-slash-line"></i><span>Sample JSON</span>';
            btn.addEventListener('click', () => {
              openModal('Sample Export JSON', `<pre class="pv-code" dir="ltr"><code>${esc(JSON.stringify(data.sample_post, null, 2))}</code></pre>`);
            });
            box.appendChild(btn);
          }
          toast(t.dryRunComplete || 'Audit complete.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        } finally {
          dryBtn.disabled = false;
        }
      });
    }

    // Start export job
    const exportForm = qs('#pv-export-form');
    if (exportForm) {
      exportForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (pollingActive) return;
        toast(t.startingExport || 'Starting...', 'info');
        try {
          const started = await api('start_job', { options: collectExportOptions() });
          activeJobId = started.job_id;
          isPaused = false;
          renderProgress(started);
          runTickLoop();
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    // Pause / Resume / Cancel
    const pauseBtn = qs('#pv-btn-pause');
    if (pauseBtn) {
      pauseBtn.addEventListener('click', async () => {
        if (!activeJobId) return;
        isPaused = true;
        const p = await api('pause_job', { job_id: activeJobId });
        renderProgress(p);
        toast(t.jobPaused || 'Paused.', 'warning');
      });
    }

    const resumeBtn = qs('#pv-btn-resume');
    if (resumeBtn) {
      resumeBtn.addEventListener('click', async () => {
        if (!activeJobId) return;
        const p = await api('resume_job', { job_id: activeJobId });
        isPaused = false;
        renderProgress(p);
        toast(t.jobResumed || 'Resumed.', 'info');
        runTickLoop();
      });
    }

    const cancelBtn = qs('#pv-btn-cancel');
    if (cancelBtn) {
      cancelBtn.addEventListener('click', async () => {
        if (!activeJobId) return;
        isPaused = true;
        await api('cancel_job', { job_id: activeJobId });
        renderProgress({ status: 'cancelled', phase_label: t.jobCancelled || 'Cancelled', percent: 0 });
        activeJobId = 0;
        toast(t.jobCancelled || 'Cancelled.', 'warning');
      });
    }

    // Dashboard resume banner
    qsa('.pv-resume-banner-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const jid = Number(btn.dataset.jobId || 0);
        if (!jid) return;
        switchTab('export');
        const p = await api('resume_job', { job_id: jid });
        activeJobId = jid;
        isPaused = false;
        renderProgress(p);
        runTickLoop();
      });
    });

    // Archive search
    const arcSearch = qs('#pv-archive-search');
    if (arcSearch) {
      arcSearch.addEventListener('input', () => {
        const q = arcSearch.value.trim().toLowerCase();
        qsa('#pv-archives-table tbody tr').forEach((row) => {
          const hay = row.dataset.search || '';
          row.style.display = q === '' || hay.includes(q) ? '' : 'none';
        });
      });
    }

    // Verify integrity
    qsa('.pv-verify-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const jid = Number(btn.dataset.jobId || 0);
        toast(t.verifying || 'Verifying...', 'info');
        try {
          const res = await api('verify_archive', { job_id: jid });
          if (res.ok) {
            toast(`${t.verifyOk || 'Integrity OK'} (${res.verified}/${res.file_count})`, 'success');
          } else {
            toast(res.message || t.verifyFail || 'Failed', 'error');
          }
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    });

    // Inspect archive report
    qsa('.pv-report-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const jid = Number(btn.dataset.jobId || 0);
        try {
          const report = await api('read_report', { job_id: jid });
          openModal('Archive Report #' + jid, `<pre class="pv-code" dir="ltr"><code>${esc(JSON.stringify(report, null, 2))}</code></pre>`);
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    });

    // Delete archive
    qsa('.pv-delete-archive-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!window.confirm(t.confirmDeleteArchive || 'Delete archive?')) return;
        const jid = Number(btn.dataset.jobId || 0);
        try {
          await api('delete_archive', { job_id: jid });
          const row = qs(`[data-archive-row="${jid}"]`);
          if (row) row.remove();
          toast('Archive deleted.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    });

    // Save schedule
    const schForm = qs('#pv-schedule-form');
    if (schForm) {
      schForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(schForm);
        try {
          await api('save_schedule', {
            name: String(fd.get('name') || ''),
            recurrence: String(fd.get('recurrence') || 'daily'),
            notify_email: String(fd.get('notify_email') || ''),
            retention_keep: Number(fd.get('retention_keep') || 7),
            retention_days: Number(fd.get('retention_days') || 30),
            is_active: schForm.querySelector('[name="is_active"]').checked ? 1 : 0,
            options: collectExportOptions(),
          });
          toast(t.saved || 'Saved.', 'success');
          window.location.reload();
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    qsa('.pv-run-schedule-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        try {
          const res = await api('run_schedule_now', { id: Number(btn.dataset.id || 0) });
          toast('Scheduled job #' + res.job_id + ' started.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    });

    qsa('.pv-delete-schedule-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        if (!window.confirm(t.confirmDeleteSchedule || 'Delete schedule?')) return;
        const id = Number(btn.dataset.id || 0);
        try {
          await api('delete_schedule', { id });
          const row = qs(`[data-schedule-row="${id}"]`);
          if (row) row.remove();
          toast('Schedule deleted.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    });

    // Logs filter / clear
    const filterLogsBtn = qs('#pv-btn-filter-logs');
    if (filterLogsBtn) {
      filterLogsBtn.addEventListener('click', async () => {
        try {
          const res = await api('filter_logs', {
            level: qs('#pv-log-level').value,
            search: qs('#pv-log-search').value,
          });
          const tbody = qs('#pv-logs-tbody');
          if (!res.logs || !res.logs.length) {
            tbody.innerHTML = '<tr><td colspan="4" class="pv-empty-cell">-</td></tr>';
            return;
          }
          tbody.innerHTML = res.logs.map((l) => {
            const badge = l.level === 'error' ? 'danger' : (l.level === 'warning' ? 'warning' : (l.level === 'success' ? 'success' : 'info'));
            return `<tr>
              <td><span class="pv-badge pv-badge-${badge}">${esc(l.level)}</span></td>
              <td class="pv-ltr-num">${l.job_id > 0 ? '#' + esc(l.job_id) : '-'}</td>
              <td>${esc(l.message)}</td>
              <td class="pv-ltr-num">${esc(l.created_at)}</td>
            </tr>`;
          }).join('');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    const clearLogsBtn = qs('#pv-btn-clear-logs');
    if (clearLogsBtn) {
      clearLogsBtn.addEventListener('click', async () => {
        if (!window.confirm(t.confirmClearLogs || 'Clear logs?')) return;
        try {
          await api('clear_logs', { older_than_days: 0 });
          qs('#pv-logs-tbody').innerHTML = '<tr><td colspan="4" class="pv-empty-cell">-</td></tr>';
          toast('Logs cleared.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    // Settings
    const settingsForm = qs('#pv-settings-form');
    if (settingsForm) {
      settingsForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(settingsForm);
        try {
          await api('save_settings', {
            ui_locale: String(fd.get('ui_locale') || 'auto'),
            white_label_name: String(fd.get('white_label_name') || ''),
            default_batch_size: Number(fd.get('default_batch_size') || 25),
            default_media_batch_size: Number(fd.get('default_media_batch_size') || 20),
            auto_cleanup_tmp_hours: Number(fd.get('auto_cleanup_tmp_hours') || 24),
            use_jalali_dates: settingsForm.querySelector('[name="use_jalali_dates"]').checked ? 1 : 0,
            delete_data_on_uninstall: settingsForm.querySelector('[name="delete_data_on_uninstall"]').checked ? 1 : 0,
          });
          toast(t.saved || 'Saved.', 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    // License
    const licForm = qs('#pv-license-form');
    if (licForm) {
      licForm.addEventListener('submit', async (e) => {
        e.preventDefault();
        const fd = new FormData(licForm);
        try {
          const res = await api('activate_license', {
            license_provider: String(fd.get('license_provider') || 'unrestricted'),
            license_key: String(fd.get('license_key') || ''),
            license_api_url: String(fd.get('license_api_url') || ''),
          });
          const badge = qs('#pv-license-badge');
          if (badge) {
            badge.textContent = res.status;
            badge.className = 'pv-badge pv-badge-' + (res.valid ? 'success' : 'warning');
          }
          const msg = qs('#pv-license-msg');
          if (msg) msg.textContent = res.message;
          toast(res.message, res.valid ? 'success' : 'warning');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    const deactBtn = qs('#pv-btn-deactivate-license');
    if (deactBtn) {
      deactBtn.addEventListener('click', async () => {
        try {
          const res = await api('deactivate_license');
          const badge = qs('#pv-license-badge');
          if (badge) {
            badge.textContent = res.status;
            badge.className = 'pv-badge pv-badge-warning';
          }
          toast(res.message, 'info');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    const cleanupBtn = qs('#pv-btn-cleanup-tmp');
    if (cleanupBtn) {
      cleanupBtn.addEventListener('click', async () => {
        try {
          const res = await api('cleanup_tmp');
          toast(`Removed ${res.removed} temporary directory(s).`, 'success');
        } catch (err) {
          toast(err.message, 'error');
        }
      });
    }

    // Copy snippet buttons
    qsa('.pv-copy-btn').forEach((btn) => {
      btn.addEventListener('click', async () => {
        const target = qs('#' + btn.dataset.copyTarget);
        if (!target) return;
        try {
          await navigator.clipboard.writeText(target.textContent || '');
          toast(t.copied || 'Copied.', 'success');
        } catch (_) {
          toast(t.errorGeneric || 'Copy failed.', 'error');
        }
      });
    });
  }

  document.addEventListener('DOMContentLoaded', bindEvents);
})();
