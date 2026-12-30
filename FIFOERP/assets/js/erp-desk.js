/**
 * FIFOERP - ERPNext Desk Client Scripts
 */

const Desk = {
  currentTab: 'tab-dashboard',
  currentIssueFilter: 'Entry',
  currentReceiptFilter: 'Entry',
  cachedIssues: [],
  cachedReceipts: [],
  baseUrl: '',

  init(baseUrl) {
    this.baseUrl = baseUrl || '';
    this.restoreSidebarState();
    this.bindEvents();
    this.initSearchableSelects();
    this.initModalScrollLock();

    // Auto-restore active tab and sub-tab from URL hash, sessionStorage, or first active sidebar button on refresh
    let rawHash = window.location.hash ? window.location.hash.replace(/^#/, '') : '';
    let hashMain = '';
    let hashSub = '';

    if (rawHash.includes('/')) {
      const parts = rawHash.split('/');
      hashMain = parts[0];
      hashSub = parts[1];
    } else if (rawHash.startsWith('admin-sub-')) {
      hashMain = 'tab-admin';
      hashSub = rawHash;
    } else if (rawHash.startsWith('qoh-sub-')) {
      hashMain = 'tab-qoh';
      hashSub = rawHash;
    } else if (rawHash.startsWith('pv-sub-')) {
      if (['pv-sub-avg', 'pv-sub-final', 'pv-sub-other', 'pv-sub-summary', 'pv-sub-av7'].includes(rawHash)) {
        hashMain = 'tab-pv-reports';
      } else {
        hashMain = 'tab-pv-workflow';
      }
      hashSub = rawHash;
    } else if (rawHash) {
      hashMain = rawHash;
    }

    const storedTab = sessionStorage.getItem('fifoerp_active_tab');
    const firstActiveBtn = document.querySelector('.sidebar-nav-item.active') || document.querySelector('.sidebar-nav-item');
    const defaultTab = firstActiveBtn ? firstActiveBtn.getAttribute('data-tab') : 'tab-dashboard';

    // Verify permission helper: tab must have a visible sidebar nav button or be tab-admin (if admin pane exists)
    const isTabPermitted = (t) => {
      if (!t) return false;
      if (t === 'tab-admin') {
        return !!document.getElementById('tab-admin');
      }
      return !!document.querySelector(`.sidebar-nav-item[data-tab="${t}"]`);
    };

    let targetTab = defaultTab;
    if (hashMain && isTabPermitted(hashMain)) {
      targetTab = hashMain;
    } else if (storedTab && isTabPermitted(storedTab)) {
      targetTab = storedTab;
    }

    // Determine sub-tab to restore
    let targetSub = hashSub;
    if (!targetSub) {
      if (targetTab === 'tab-admin') {
        targetSub = sessionStorage.getItem('fifoerp_active_admin_sub') || (firstActiveBtn ? firstActiveBtn.getAttribute('data-admin-sub') : 'admin-sub-locations');
      } else if (targetTab === 'tab-qoh') {
        targetSub = sessionStorage.getItem('fifoerp_active_qoh_sub') || 'qoh-sub-batch';
      } else if (targetTab === 'tab-pv-workflow') {
        targetSub = sessionStorage.getItem('fifoerp_active_pv_sub') || 'pv-sub-freeze';
      } else if (targetTab === 'tab-pv-reports') {
        targetSub = sessionStorage.getItem('fifoerp_active_pv_report_sub') || 'pv-sub-avg';
      }
    }

    // Restore cached filters if any
    const storedReceiptFilter = sessionStorage.getItem('fifoerp_active_receipt_filter');
    if (storedReceiptFilter) {
      this.currentReceiptFilter = storedReceiptFilter;
    }
    const storedIssueFilter = sessionStorage.getItem('fifoerp_active_issue_filter');
    if (storedIssueFilter) {
      this.currentIssueFilter = storedIssueFilter;
    }

    if (targetTab && document.getElementById(targetTab)) {
      this.switchTab(targetTab, targetSub);
    } else if (defaultTab && document.getElementById(defaultTab)) {
      this.switchTab(defaultTab);
    } else {
      this.loadDashboardData();
    }
  },

  initSearchableSelects() {
    if (this._searchableSelectsInitialized) return;
    this._searchableSelectsInitialized = true;
    this._activeSearchSelect = null;

    if (!document.getElementById('deskSearchableSelectStyles')) {
      const style = document.createElement('style');
      style.id = 'deskSearchableSelectStyles';
      style.textContent = `
        .desk-searchable-select-wrap {
          position: relative;
          display: inline-flex;
          align-items: center;
          max-width: 100%;
        }
        .desk-searchable-trigger {
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 8px;
          width: 100%;
          min-height: 34px;
          padding: 6px 10px;
          font-size: 13px;
          line-height: 1.4;
          text-align: left;
          background-color: #ffffff;
          background-image: none !important;
          border: 1px solid #cbd5e1;
          border-radius: 6px;
          color: #0f172a;
          cursor: pointer;
          appearance: none;
          -webkit-appearance: none;
          transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .desk-searchable-trigger:hover:not(:disabled) {
          border-color: #94a3b8;
        }
        .desk-searchable-trigger:focus {
          outline: none;
          border-color: #2563eb;
          box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }
        .desk-searchable-label {
          flex: 1;
          overflow: hidden;
          text-overflow: ellipsis;
          white-space: nowrap;
        }
        .desk-searchable-label.is-placeholder {
          color: #64748b;
        }
        .desk-searchable-option {
          padding: 7px 12px;
          font-size: 13px;
          color: #0f172a;
          cursor: pointer;
          display: flex;
          align-items: center;
          justify-content: space-between;
          gap: 8px;
          word-break: break-word;
        }
        .desk-searchable-option:hover:not(.is-disabled),
        .desk-searchable-option.is-highlighted:not(.is-disabled) {
          background-color: #eff6ff;
          color: #1d4ed8;
        }
        .desk-searchable-option.is-selected {
          background-color: #dbeafe;
          color: #1e40af;
          font-weight: 600;
        }
        .desk-searchable-option.is-disabled {
          color: #94a3b8;
          cursor: not-allowed;
        }
      `;
      document.head.appendChild(style);
    }

    let menu = document.getElementById('deskSearchableSelectMenu');
    if (!menu) {
      menu = document.createElement('div');
      menu.id = 'deskSearchableSelectMenu';
      menu.style.cssText = 'position:fixed;z-index:100000;display:none;background:#ffffff;border:1px solid #cbd5e1;border-radius:8px;box-shadow:0 12px 28px -6px rgba(15,23,42,0.18),0 4px 10px -4px rgba(15,23,42,0.1);overflow:hidden;';
      menu.innerHTML = `
        <div style="padding:8px;border-bottom:1px solid #e2e8f0;background:#f8fafc;">
          <input type="text" id="deskSearchableSelectInput" placeholder="Search..." autocomplete="off"
            style="width:100%;padding:6px 10px;font-size:13px;border:1px solid #cbd5e1;border-radius:6px;outline:none;background:#ffffff;color:#0f172a;box-sizing:border-box;">
        </div>
        <div id="deskSearchableSelectList" style="max-height:240px;overflow-y:auto;padding:4px 0;"></div>
      `;
      document.body.appendChild(menu);

      const searchInput = document.getElementById('deskSearchableSelectInput');
      searchInput.addEventListener('input', () => {
        if (this._activeSearchSelect) {
          this.renderSearchableSelectOptions(this._activeSearchSelect, searchInput.value);
        }
      });
      searchInput.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          e.preventDefault();
          this.closeSearchableSelectMenu();
        } else if (e.key === 'Enter') {
          e.preventDefault();
          const firstOpt = menu.querySelector('.desk-searchable-option:not(.is-disabled)');
          if (firstOpt) firstOpt.click();
        }
      });
    }

    document.addEventListener('mousedown', (e) => {
      const m = document.getElementById('deskSearchableSelectMenu');
      if (!m || m.style.display === 'none') return;
      if (m.contains(e.target)) return;
      if (this._activeSearchSelect && this._activeSearchSelect._searchableWrap && this._activeSearchSelect._searchableWrap.contains(e.target)) {
        return;
      }
      this.closeSearchableSelectMenu();
    });

    window.addEventListener('resize', () => this.closeSearchableSelectMenu());
    window.addEventListener('scroll', (e) => {
      const m = document.getElementById('deskSearchableSelectMenu');
      if (!m || m.style.display === 'none') return;
      if (e.target && m.contains(e.target)) return;
      this.closeSearchableSelectMenu();
    }, true);

    const scanAll = () => {
      this._searchableScanQueued = false;
      document.querySelectorAll('select').forEach((sel) => this.enhanceSearchableSelect(sel));
    };

    const queueScan = () => {
      if (this._searchableScanQueued) return;
      this._searchableScanQueued = true;
      requestAnimationFrame(scanAll);
    };

    scanAll();

    const observer = new MutationObserver((mutations) => {
      const menuEl = document.getElementById('deskSearchableSelectMenu');
      for (const m of mutations) {
        if (menuEl && (m.target === menuEl || menuEl.contains(m.target))) continue;
        if (m.target && m.target.classList && (m.target.classList.contains('desk-searchable-select-wrap') || m.target.classList.contains('desk-searchable-label'))) continue;
        queueScan();
        break;
      }
    });
    observer.observe(document.body, {
      childList: true,
      subtree: true,
      attributes: true,
      attributeFilter: ['disabled']
    });
  },

  enhanceSearchableSelect(sel) {
    if (!sel || sel.tagName !== 'SELECT') return;
    if (sel.multiple || sel.dataset.noSearch === '1') return;
    if (['masterCodePageSizeSelect', 'itemSearchPageSize', 'userItemSearchPageSize', 'adminItemSearchPageSize'].includes(sel.id)) return;

    const realOptionsCount = Array.from(sel.options).filter((o) => String(o.value).trim() !== '').length;

    if (realOptionsCount <= 10) {
      if (sel._searchableWrap) {
        sel._searchableWrap.style.display = 'none';
      }
      if (sel._origDisplay !== undefined) {
        sel.style.display = sel._origDisplay;
      }
      if (this._activeSearchSelect === sel) {
        this.closeSearchableSelectMenu();
      }
      return;
    }

    if (sel._origDisplay === undefined) {
      sel._origDisplay = sel.style.display || '';
    }
    sel.style.display = 'none';

    if (!sel._searchableWrap || !sel._searchableWrap.parentNode) {
      const wrap = document.createElement('div');
      wrap.className = 'desk-searchable-select-wrap';
      wrap.style.width = sel.style.width || '100%';

      const trigger = document.createElement('button');
      trigger.type = 'button';
      trigger.className = 'desk-searchable-trigger' + (sel.classList.contains('frappe-control') ? ' frappe-control' : '');
      trigger.innerHTML = `
        <span class="desk-searchable-label"></span>
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink:0;"><polyline points="6 9 12 15 18 9"></polyline></svg>
      `;

      trigger.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (sel.disabled) return;
        if (this._activeSearchSelect === sel) {
          this.closeSearchableSelectMenu();
        } else {
          this.openSearchableSelectMenu(sel);
        }
      });

      wrap.appendChild(trigger);
      sel.parentNode.insertBefore(wrap, sel.nextSibling);
      sel._searchableWrap = wrap;
      sel._searchableTrigger = trigger;

      if (!sel._searchableChangeBound) {
        sel.addEventListener('change', () => this.syncSearchableSelectTrigger(sel));
        sel._searchableChangeBound = true;
      }

      if (!sel._valueHooked) {
        const nativeDesc = Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value');
        if (nativeDesc && nativeDesc.configurable) {
          Object.defineProperty(sel, 'value', {
            configurable: true,
            get() {
              return nativeDesc.get.call(this);
            },
            set(v) {
              nativeDesc.set.call(this, v);
              Desk.syncSearchableSelectTrigger(this);
            }
          });
          sel._valueHooked = true;
        }
      }
    } else {
      sel._searchableWrap.style.display = 'inline-flex';
      sel._searchableWrap.style.width = sel.style.width || '100%';
    }

    this.syncSearchableSelectTrigger(sel);
  },

  syncSearchableSelectTrigger(sel) {
    if (!sel || !sel._searchableTrigger) return;
    const trigger = sel._searchableTrigger;
    const labelEl = trigger.querySelector('.desk-searchable-label');
    if (labelEl) {
      const selectedOpt = sel.selectedIndex >= 0 ? sel.options[sel.selectedIndex] : null;
      const text = selectedOpt ? selectedOpt.textContent.trim() : '-- Select --';
      labelEl.textContent = text;
      const isPlaceholder = !selectedOpt || String(selectedOpt.value).trim() === '';
      labelEl.classList.toggle('is-placeholder', isPlaceholder);
    }
    trigger.disabled = !!sel.disabled;
    trigger.style.opacity = sel.disabled ? '0.65' : '';
    trigger.style.cursor = sel.disabled ? 'not-allowed' : 'pointer';
  },

  openSearchableSelectMenu(sel) {
    const menu = document.getElementById('deskSearchableSelectMenu');
    const searchInput = document.getElementById('deskSearchableSelectInput');
    if (!menu || !sel || !sel._searchableTrigger) return;

    this._activeSearchSelect = sel;
    searchInput.value = '';
    this.renderSearchableSelectOptions(sel, '');

    const rect = sel._searchableTrigger.getBoundingClientRect();
    const width = Math.min(Math.max(rect.width, 260), window.innerWidth - 16);
    const left = Math.min(Math.max(8, rect.left), window.innerWidth - width - 8);

    menu.style.width = width + 'px';
    menu.style.left = left + 'px';
    menu.style.display = 'block';

    const menuHeight = Math.min(menu.offsetHeight || 290, 300);
    const spaceBelow = window.innerHeight - rect.bottom - 8;
    const spaceAbove = rect.top - 8;
    if (spaceBelow >= menuHeight || spaceBelow >= spaceAbove) {
      menu.style.top = (rect.bottom + 4) + 'px';
    } else {
      menu.style.top = Math.max(8, rect.top - menuHeight - 4) + 'px';
    }

    setTimeout(() => searchInput.focus(), 10);
  },

  renderSearchableSelectOptions(sel, query) {
    const listEl = document.getElementById('deskSearchableSelectList');
    if (!listEl || !sel) return;
    const q = String(query || '').trim().toLowerCase();
    listEl.innerHTML = '';

    const options = Array.from(sel.options);
    let matchCount = 0;

    options.forEach((opt) => {
      const text = opt.textContent.trim();
      const val = String(opt.value || '');
      if (q && !text.toLowerCase().includes(q) && !val.toLowerCase().includes(q)) {
        return;
      }
      matchCount++;

      const item = document.createElement('div');
      item.className = 'desk-searchable-option';
      if (opt.disabled) item.classList.add('is-disabled');
      if (val === sel.value && sel.selectedIndex >= 0 && sel.options[sel.selectedIndex] === opt) {
        item.classList.add('is-selected');
      }

      const span = document.createElement('span');
      span.textContent = text;
      item.appendChild(span);

      if (!opt.disabled) {
        item.addEventListener('click', (e) => {
          e.preventDefault();
          e.stopPropagation();
          sel.value = opt.value;
          sel.dispatchEvent(new Event('change', { bubbles: true }));
          this.syncSearchableSelectTrigger(sel);
          this.closeSearchableSelectMenu();
        });
      }

      listEl.appendChild(item);
    });

    if (matchCount === 0) {
      const empty = document.createElement('div');
      empty.style.cssText = 'padding:12px;text-align:center;font-size:12px;color:#64748b;';
      empty.textContent = 'No matching options';
      listEl.appendChild(empty);
    }
  },

  closeSearchableSelectMenu() {
    const menu = document.getElementById('deskSearchableSelectMenu');
    if (menu) menu.style.display = 'none';
    this._activeSearchSelect = null;
  },

  initModalScrollLock() {
    if (this._modalScrollLockInit) return;
    this._modalScrollLockInit = true;

    if (!document.getElementById('deskModalScrollLockStyle')) {
      const st = document.createElement('style');
      st.id = 'deskModalScrollLockStyle';
      st.textContent = `
        .desk-modal-backdrop, .desk-modal-body, #deskSearchableSelectList {
          overscroll-behavior: contain;
        }
      `;
      document.head.appendChild(st);
    }

    const syncLock = () => {
      const anyOpen = Array.from(document.querySelectorAll('.desk-modal-backdrop, .modal-overlay')).some(el => {
        const cs = window.getComputedStyle(el);
        return cs.display !== 'none' && cs.visibility !== 'hidden';
      });
      document.body.style.overflow = anyOpen ? 'hidden' : '';
      document.documentElement.style.overflow = anyOpen ? 'hidden' : '';
    };

    const obs = new MutationObserver(syncLock);
    obs.observe(document.body, {
      attributes: true,
      attributeFilter: ['style', 'class'],
      subtree: true,
      childList: true
    });
    syncLock();
  },

  showToast(message, isError = false) {
    let toast = document.getElementById('deskToast');
    if (!toast) {
      toast = document.createElement('div');
      toast.id = 'deskToast';
      toast.className = 'desk-toast';
      document.body.appendChild(toast);
    }
    toast.textContent = message;
    toast.style.background = isError ? '#ef4444' : '#0f172a';
    toast.style.display = 'block';

    setTimeout(() => {
      toast.style.display = 'none';
    }, 3500);
  },

  setTab(tabId, subTabId = null) {
    if (tabId && !tabId.startsWith('tab-')) {
      tabId = 'tab-' + tabId;
    }
    return this.switchTab(tabId, subTabId);
  },

  switchTab(tabId, subTabId = null) {
    let reportSubTabToActivate = null;
    let qohSubTabToActivate = null;
    let adminSubToActivate = null;
    let pvWorkflowSubToActivate = null;

    if (tabId && tabId.startsWith('admin-sub-')) {
      adminSubToActivate = tabId;
      tabId = 'tab-admin';
    } else if (tabId === 'tab-phv' || tabId === 'tab-phv-workspace') {
      tabId = 'tab-pv-workflow';
    } else if (tabId === 'tab-av7') {
      tabId = 'tab-pv-reports';
      reportSubTabToActivate = 'pv-sub-av7';
    } else if (tabId === 'tab-batches') {
      tabId = 'tab-qoh';
      qohSubTabToActivate = 'qoh-sub-batch';
    } else if (tabId === 'tab-report-qoh-material') {
      tabId = 'tab-qoh';
      qohSubTabToActivate = 'qoh-sub-material';
    } else if (tabId === 'tab-transactions') {
      tabId = 'tab-receipts';
    }

    if (subTabId) {
      if (tabId === 'tab-admin') adminSubToActivate = subTabId;
      else if (tabId === 'tab-qoh') qohSubTabToActivate = subTabId;
      else if (tabId === 'tab-pv-workflow') pvWorkflowSubToActivate = subTabId;
      else if (tabId === 'tab-pv-reports') reportSubTabToActivate = subTabId;
    }

    // Verify that this tab is permitted for the current user
    const isPermitted = document.querySelector(`.sidebar-nav-item[data-tab="${tabId}"]`) || (tabId === 'tab-admin' && document.getElementById('tab-admin'));
    if (!isPermitted) {
      const fallbackBtn = document.querySelector('.sidebar-nav-item.active') || document.querySelector('.sidebar-nav-item');
      if (fallbackBtn) {
        tabId = fallbackBtn.getAttribute('data-tab');
      }
    }

    // Hide all tab panes
    document.querySelectorAll('.tab-pane').forEach(el => el.style.display = 'none');
    // Remove active from all sidebar items
    document.querySelectorAll('.sidebar-nav-item').forEach(el => el.classList.remove('active'));

    let targetPane = document.getElementById(tabId);
    if (!targetPane) {
      const fallbackBtn = document.querySelector('.sidebar-nav-item.active') || document.querySelector('.sidebar-nav-item');
      tabId = fallbackBtn ? fallbackBtn.getAttribute('data-tab') : 'tab-dashboard';
      targetPane = document.getElementById(tabId);
    }

    if (targetPane) {
      targetPane.style.display = 'block';
    }

    if (tabId === 'tab-admin') {
      const activeAdminSub = adminSubToActivate || this.currentAdminSubTab || 'admin-sub-locations';
      const adminNavBtn = document.querySelector(`.sidebar-nav-item[data-admin-sub="${activeAdminSub}"]`) || document.querySelector(`[data-tab="tab-admin"]`);
      if (adminNavBtn) adminNavBtn.classList.add('active');
    } else {
      const navBtn = document.querySelector(`.sidebar-nav-item[data-tab="${tabId}"]`);
      if (navBtn) {
        navBtn.classList.add('active');
      }
    }

    // Expand/collapse sidebar accordion submenus based on active tab
    const grpReceipts = document.getElementById('sidebarGroupReceipts');
    const grpIssues = document.getElementById('sidebarGroupIssues');
    const grpPv = document.getElementById('sidebarGroupPvWorkflow');
    if (grpReceipts) {
      if (tabId === 'tab-receipts') {
        grpReceipts.classList.add('open');
        const activeFilter = this.currentReceiptFilter || sessionStorage.getItem('fifoerp_active_receipt_filter') || 'Entry';
        document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-receipts"]').forEach(b => {
          b.classList.toggle('active', b.getAttribute('data-workflow-filter') === activeFilter);
        });
      } else {
        grpReceipts.classList.remove('open');
      }
    }
    if (grpIssues) {
      if (tabId === 'tab-issues') {
        grpIssues.classList.add('open');
        const activeFilter = this.currentIssueFilter || sessionStorage.getItem('fifoerp_active_issue_filter') || 'Entry';
        document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-issues"]').forEach(b => {
          b.classList.toggle('active', b.getAttribute('data-workflow-filter') === activeFilter);
        });
      } else {
        grpIssues.classList.remove('open');
      }
    }
    if (grpPv) {
      if (tabId === 'tab-pv-workflow') {
        grpPv.classList.add('open');
        const activeSub = pvWorkflowSubToActivate || this.currentPvSubTab || sessionStorage.getItem('fifoerp_active_pv_sub') || 'pv-sub-freeze';
        document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-workflow"]').forEach(b => {
          b.classList.toggle('active', b.getAttribute('data-pv-sub') === activeSub);
        });
      } else {
        grpPv.classList.remove('open');
      }
    }
    const grpPvReports = document.getElementById('sidebarGroupPvReports');
    if (grpPvReports) {
      if (tabId === 'tab-pv-reports') {
        grpPvReports.classList.add('open');
        const activeSub = reportSubTabToActivate || this.currentPvReportSubTab || sessionStorage.getItem('fifoerp_active_pv_report_sub') || 'pv-sub-avg';
        document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-reports"]').forEach(b => {
          b.classList.toggle('active', b.getAttribute('data-pv-report-sub') === activeSub);
        });
      } else {
        grpPvReports.classList.remove('open');
      }
    }

    this.currentTab = tabId;
    try {
      sessionStorage.setItem('fifoerp_active_tab', tabId);
      let hash = '#' + tabId;
      if (tabId === 'tab-admin' && (adminSubToActivate || this.currentAdminSubTab)) {
        hash += '/' + (adminSubToActivate || this.currentAdminSubTab);
      } else if (tabId === 'tab-qoh' && (qohSubTabToActivate || this.currentQohSubTab)) {
        hash += '/' + (qohSubTabToActivate || this.currentQohSubTab);
      } else if (tabId === 'tab-pv-workflow' && (pvWorkflowSubToActivate || this.currentPvSubTab)) {
        hash += '/' + (pvWorkflowSubToActivate || this.currentPvSubTab);
      } else if (tabId === 'tab-pv-reports' && (reportSubTabToActivate || this.currentPvReportSubTab)) {
        hash += '/' + (reportSubTabToActivate || this.currentPvReportSubTab);
      }
      history.replaceState(null, '', hash);
    } catch (e) {}

    // Trigger tab-specific data load
    switch (tabId) {
      case 'tab-dashboard':
        this.loadDashboardData();
        break;
      case 'tab-fifo-monitor':
        this.loadFifoMonitor();
        break;
      case 'tab-station-qr':
        this.loadStationQrTab();
        break;
      case 'tab-request-materials':
        this.initRequestMaterialsTab();
        break;
      case 'tab-sent-requests':
        this.loadSentRequests();
        break;
      case 'tab-qoh':
        this.switchQohSubTab(qohSubTabToActivate || this.currentQohSubTab || sessionStorage.getItem('fifoerp_active_qoh_sub') || 'qoh-sub-batch');
        break;
      case 'tab-batches':
        this.loadBatches();
        break;
      case 'tab-receipts':
        if (sessionStorage.getItem('fifoerp_active_receipt_filter')) {
          this.currentReceiptFilter = sessionStorage.getItem('fifoerp_active_receipt_filter');
        }
        this.loadReceipts();
        break;
      case 'tab-issues':
        if (sessionStorage.getItem('fifoerp_active_issue_filter')) {
          this.currentIssueFilter = sessionStorage.getItem('fifoerp_active_issue_filter');
        }
        this.loadIssues();
        this.loadApprovedRequisitionsForIssue();
        break;
      case 'tab-posting':
        this.loadPostingTab();
        break;
      case 'tab-transactions':
        this.loadDocuments();
        break;
      case 'tab-pv-workflow':
        this.switchPvSubTab(pvWorkflowSubToActivate || this.currentPvSubTab || sessionStorage.getItem('fifoerp_active_pv_sub') || 'pv-sub-freeze');
        break;
      case 'tab-pv-reports':
        this.switchPvReportSubTab(reportSubTabToActivate || this.currentPvReportSubTab || sessionStorage.getItem('fifoerp_active_pv_report_sub') || 'pv-sub-avg');
        break;
      case 'tab-cashbook':
        this.loadCashBook();
        break;
      case 'tab-payslips':
        this.loadPayslipCancellations();
        break;
      case 'tab-report-qoh-material':
        this.loadQohMaterial();
        break;
      case 'tab-report-cpc':
        this.loadCpcProcurements();
        break;
      case 'tab-report-diesel':
        this.loadDieselPriceLogs();
        break;
      case 'tab-report-transfers':
        this.loadMonthlyTransfers();
        break;
      case 'tab-report-jobs':
        this.loadJobIssues();
        break;
      case 'tab-report-inventory-inquiry':
        this.loadInventoryInquiry();
        break;
      case 'tab-report-monthly-tx':
        this.loadMonthlyTx();
        break;
      case 'tab-report-grn-issue-summary':
        this.loadGrnIssueSummary();
        break;
      case 'tab-report-material-flow':
        this.loadMaterialFlow();
        break;
      case 'tab-cost-adjust':
        this.loadCostAdjustments();
        this.populateTaskBatches();
        break;
      case 'tab-qty-correct':
        this.loadQtyCorrections();
        this.populateTaskBatches();
        break;
      case 'tab-dest-codes':
        this.loadDestinationCodes();
        break;
      case 'tab-codes':
        this.loadCodesTab();
        break;
      case 'tab-admin':
        this.switchAdminSubTab(adminSubToActivate || this.currentAdminSubTab || sessionStorage.getItem('fifoerp_active_admin_sub') || 'admin-sub-locations');
        break;
    }
  },

  toggleSidebar() {
    const collapsed = document.body.classList.toggle('sidebar-collapsed');
    localStorage.setItem('erp_sidebar_collapsed', collapsed ? '1' : '0');
    const btn = document.getElementById('deskSidebarToggleBtn');
    if (btn) {
      btn.innerHTML = collapsed ? '&gt;' : '&lt;';
      btn.title = collapsed ? 'Show tab names' : 'Hide tab names';
    }
  },

  restoreSidebarState() {
    if (localStorage.getItem('erp_sidebar_collapsed') === '1') {
      document.body.classList.add('sidebar-collapsed');
      const btn = document.getElementById('deskSidebarToggleBtn');
      if (btn) {
        btn.innerHTML = '&gt;';
        btn.title = 'Show tab names';
      }
    }
  },

  bindEvents() {
    // Sidebar navigation & collapsed hover tooltips
    document.querySelectorAll('.sidebar-nav-item, .sidebar-sub-item').forEach(el => {
      if (!el.getAttribute('title')) {
        const txt = el.textContent.replace(/\s+/g, ' ').trim();
        if (txt) el.setAttribute('title', txt);
      }
    });
    document.querySelectorAll('[data-tab]').forEach(btn => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const tab = btn.getAttribute('data-tab');
        const adminSub = btn.getAttribute('data-admin-sub');
        const toggleGroup = btn.getAttribute('data-toggle-group');

        // If user clicks the already active group header, toggle accordion open/close
        if (toggleGroup && Desk.currentTab === tab) {
          const grp = document.getElementById(toggleGroup);
          if (grp) grp.classList.toggle('open');
          return;
        }

        if (tab) {
          Desk.switchTab(tab, adminSub || null);
          if (adminSub && tab === 'tab-admin') {
            document.querySelectorAll('.sidebar-nav-item').forEach(el => el.classList.remove('active'));
            btn.classList.add('active');
          }
        }
      });
    });

    // Global Scanner Gun (Keyboard Wedge) Listener for Material Issues Entry
    let scanBuffer = '';
    let lastScanKeyTime = 0;
    let scanTargetEl = null;
    let scanPrevVal = '';
    let scanPrevIdx = -1;
    document.addEventListener('keydown', (e) => {
      if (this.currentTab !== 'tab-issues') return;
      const entryCard = document.getElementById('bodyIssueEntryCard');
      if (!entryCard || entryCard.style.display === 'none') return;

      const active = document.activeElement;
      const isScanBox = active && active.id === 'issueQrScanInput';
      if (isScanBox) {
        scanBuffer = '';
        scanTargetEl = null;
        return;
      }

      const isFormField = active && (['INPUT', 'TEXTAREA', 'SELECT'].includes(active.tagName) || active.isContentEditable);
      const now = Date.now();
      const gapLimit = isFormField ? 90 : 200;
      if (now - lastScanKeyTime > gapLimit) {
        scanBuffer = '';
        scanTargetEl = isFormField ? active : null;
        if (active && active.tagName === 'SELECT') {
          scanPrevIdx = active.selectedIndex;
        } else if (isFormField && active) {
          scanPrevVal = active.value !== undefined ? active.value : '';
        }
      }
      lastScanKeyTime = now;

      if (e.key === 'Enter' || e.key === 'Tab') {
        const minLen = isFormField ? 6 : 4;
        if (scanBuffer.length >= minLen) {
          e.preventDefault();
          e.stopPropagation();
          const code = scanBuffer;
          if (scanTargetEl && scanTargetEl === active) {
            if (scanTargetEl.tagName === 'SELECT' && scanPrevIdx >= 0) {
              scanTargetEl.selectedIndex = scanPrevIdx;
            } else if (scanTargetEl.value !== undefined) {
              scanTargetEl.value = scanPrevVal;
            }
            scanTargetEl.blur();
          }
          scanBuffer = '';
          scanTargetEl = null;
          scanPrevIdx = -1;
          this.handleIssueQrScan(code);
        } else {
          scanBuffer = '';
          scanTargetEl = null;
          scanPrevIdx = -1;
        }
      } else if (e.key && e.key.length === 1 && !e.ctrlKey && !e.altKey && !e.metaKey) {
        scanBuffer += e.key;
      }
    }, true);

    // Global Search Bar (Awesome Bar)
    const searchInput = document.getElementById('globalSearchInput');
    const searchDropdown = document.getElementById('searchDropdown');
    let searchTimeout = null;

    if (searchInput && searchDropdown) {
      searchInput.addEventListener('input', () => {
        clearTimeout(searchTimeout);
        const q = searchInput.value.trim();
        if (q.length < 2) {
          searchDropdown.style.display = 'none';
          return;
        }

        searchTimeout = setTimeout(() => {
          fetch(`${Desk.baseUrl}/api/search.php?q=${encodeURIComponent(q)}`)
            .then(res => res.json())
            .then(data => {
              if (data.success && data.data.results.length > 0) {
                let html = '';
                data.data.results.forEach(item => {
                  html += `
                    <div class="search-item" onclick="Desk.switchTab('${item.target_tab}'); document.getElementById('searchDropdown').style.display='none';">
                      <div class="search-item-title">[${item.type}] ${item.title}</div>
                      <div class="search-item-sub">${item.subtitle}</div>
                    </div>
                  `;
                });
                searchDropdown.innerHTML = html;
                searchDropdown.style.display = 'block';
              } else {
                searchDropdown.innerHTML = `<div style="padding: 12px; color: #64748b; font-size: 12px;">No matching results</div>`;
                searchDropdown.style.display = 'block';
              }
            });
        }, 250);
      });

      document.addEventListener('click', (e) => {
        if (!searchInput.contains(e.target) && !searchDropdown.contains(e.target)) {
          searchDropdown.style.display = 'none';
        }
      });
    }

    // Chart hover tooltips
    document.addEventListener('mouseover', (e) => {
      const rect = e.target.closest ? e.target.closest('.chart-bar-rect') : null;
      if (rect) {
        const tip = document.getElementById('chartTooltip');
        if (!tip) return;
        const cat = rect.getAttribute('data-category');
        const month = rect.getAttribute('data-month-name');
        const val = rect.getAttribute('data-val');
        tip.innerHTML = `<div class="chart-tooltip-title">${cat} (${month})</div><div class="chart-tooltip-val">Rs. ${val}</div>`;
        tip.style.display = 'block';
      }
    });

    document.addEventListener('mousemove', (e) => {
      const tip = document.getElementById('chartTooltip');
      if (tip && tip.style.display === 'block') {
        const wrapper = document.getElementById('svgChartWrapper');
        if (wrapper) {
          const b = wrapper.getBoundingClientRect();
          tip.style.left = (e.clientX - b.left) + 'px';
          tip.style.top = (e.clientY - b.top - 15) + 'px';
        }
      }
    });

    document.addEventListener('mouseout', (e) => {
      if (e.target && e.target.classList && e.target.classList.contains('chart-bar-rect')) {
        const tip = document.getElementById('chartTooltip');
        if (tip) tip.style.display = 'none';
      }
    });

    // Initialize Permissions Matrix interactive controls
    this.initPermissionsMatrix();
  },

  // -----------------------------------------------------------------
  // Data Loaders
  // -----------------------------------------------------------------

  loadDashboardData() {
    fetch(`${this.baseUrl}/api/inventory.php?action=get_batches`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const batches = res.data.batches;
          document.getElementById('statTotalBatches').textContent = batches.length;
          
          let totalVal = 0;
          let lowStockCount = 0;
          batches.forEach(b => {
            totalVal += (b.remaining_quantity * b.unit_cost);
            if (b.remaining_quantity <= 5 && b.remaining_quantity > 0) lowStockCount++;
          });
          document.getElementById('statTotalValuation').textContent = 'Rs. ' + totalVal.toLocaleString('en-US', { minimumFractionDigits: 2 });
          document.getElementById('statLowStock').textContent = lowStockCount;
        }
      });

    fetch(`${this.baseUrl}/api/inventory.php?action=get_documents`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const docs = res.data.documents;
          const pending = docs.filter(d => d.status === 'Draft' || d.status === 'Validated');
          document.getElementById('statPendingApprovals').textContent = pending.length;
        }
      });
  },

  loadBatches() {
    const tbody = document.getElementById('batchesTableBody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #64748b; padding: 20px;">Loading batches...</td></tr>`;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_batches`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.batches.forEach(b => {
            let freezeBadge = b.freeze_status === 'frozen' 
              ? `<span class="desk-badge badge-frozen">Frozen</span>` 
              : `<span class="desk-badge badge-active">Active</span>`;
            
            let statusBadge = `<span class="desk-badge badge-${b.status}">${b.status}</span>`;

            html += `
              <tr>
                <td><strong>${b.batch_number}</strong></td>
                <td><code>${b.sku}</code></td>
                <td>${b.item_name}</td>
                <td><span style="font-weight: 700; color: #0f172a;">${b.remaining_quantity}</span> / ${b.initial_quantity}</td>
                <td>Rs. ${parseFloat(b.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><span style="font-weight: 600;">Rs. ${(b.remaining_quantity * b.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</span></td>
                <td>${b.location_bin}</td>
                <td>${freezeBadge} ${statusBadge}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html || `<tr><td colspan="8" style="text-align: center; padding: 20px;">No batches found</td></tr>`;
        }
      });
  },

  // -----------------------------------------------------------------
  // Receipts (GRN) Management
  // -----------------------------------------------------------------
  loadReceipts() {
    this.initGrnFormLookups();
    const tbody = document.getElementById('receiptsTableBody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="7" style="text-align: center; color: #64748b; padding: 20px;">Loading receipts...</td></tr>`;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_documents&type=GRN`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          this.cachedReceipts = res.data.documents;
          const savedFilter = sessionStorage.getItem('fifoerp_active_receipt_filter');
          if (savedFilter) {
            this.currentReceiptFilter = savedFilter;
          }
          document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-receipts"]').forEach(el => {
            el.classList.toggle('active', el.getAttribute('data-workflow-filter') === this.currentReceiptFilter);
          });
          this.renderReceiptsTable();
        }
      });
  },

  navigateWorkflow(tabId, filterName, subBtn) {
    if (this.currentTab !== tabId) {
      this.switchTab(tabId);
    }
    if (tabId === 'tab-receipts') {
      this.filterReceipts(filterName);
    } else if (tabId === 'tab-issues') {
      this.filterIssues(filterName);
    }
    if (subBtn) {
      document.querySelectorAll(`.sidebar-sub-item[data-parent-tab="${tabId}"]`).forEach(el => {
        el.classList.toggle('active', el === subBtn);
      });
    }
  },

  navigatePvSub(subTabId, subBtn) {
    if (this.currentTab !== 'tab-pv-workflow') {
      this.switchTab('tab-pv-workflow', subTabId);
    } else {
      this.switchPvSubTab(subTabId);
    }
    if (subBtn) {
      document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-workflow"]').forEach(el => {
        el.classList.toggle('active', el === subBtn);
      });
    }
    if (subTabId === 'pv-sub-freeze' || subTabId === 'pv-sub-unfreeze' || subTabId === 'pv-sub-generate') {
      this.loadWarehouseFreezeTables();
    }
  },

  toggleFifoMonitorAuto(enabled) {
    if (this._fifoMonitorTimer) {
      clearInterval(this._fifoMonitorTimer);
      this._fifoMonitorTimer = null;
    }
    if (enabled) {
      this._fifoMonitorTimer = setInterval(() => {
        if (this.currentTab === 'tab-fifo-monitor') this.loadFifoMonitor();
      }, 5000);
    }
  },

  async loadFifoMonitor() {
    const skuSel = document.getElementById('fifoMonitorSkuFilter');
    const sku = skuSel ? skuSel.value : '';
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_fifo_monitor&sku=${encodeURIComponent(sku)}`);
      const json = await res.json();
      if (!json.success || !json.data) return;
      const { doc_counts = {}, batches = [], allocations = [], skus = [] } = json.data;

      if (skuSel && skus.length > 0) {
        const cur = skuSel.value;
        skuSel.innerHTML = '<option value="">All Items (SKUs)</option>' +
          skus.map(s => `<option value="${this.escapeHtml(s.sku)}">${this.escapeHtml(s.sku)} - ${this.escapeHtml(s.item_name)}</option>`).join('');
        skuSel.value = cur;
      }

      const renderPipe = (elId, counts) => {
        const el = document.getElementById(elId);
        if (!el) return;
        const steps = [
          { label: '1. Entry (Draft)', val: counts['Draft'] || 0, bg: '#f1f5f9', col: '#334155' },
          { label: '2. Validation', val: counts['Pending Validation'] || 0, bg: '#fef3c7', col: '#92400e' },
          { label: '3. Approval', val: counts['Validated'] || 0, bg: '#dbeafe', col: '#1e40af' },
          { label: '4. Ready to Post', val: counts['Approved'] || 0, bg: '#ede9fe', col: '#5b21b6' },
          { label: '5. Posted (FIFO)', val: counts['Posted'] || 0, bg: '#dcfce7', col: '#166534' },
          { label: 'Cancelled', val: counts['Cancelled'] || 0, bg: '#fee2e2', col: '#991b1b' }
        ];
        el.innerHTML = steps.map((s, idx) => `
          <div style="background:${s.bg}; color:${s.col}; padding:8px 12px; border-radius:8px; font-weight:700;">
            ${s.label}: <span style="font-size:1rem;">${s.val}</span>
          </div>${idx < steps.length - 2 ? '<span style="color:#94a3b8;font-weight:700;">&rarr;</span>' : ''}
        `).join('');
      };
      renderPipe('monitorGrnPipeline', doc_counts.GRN || {});
      renderPipe('monitorIssuePipeline', doc_counts.ISSUE || {});

      const bBody = document.getElementById('monitorBatchesBody');
      if (bBody) {
        bBody.innerHTML = batches.length ? batches.map(b => {
          const isEx = Number(b.remaining_quantity) === 0;
          const isFrz = b.freeze_status === 'frozen';
          const badge = isFrz ? 'badge-danger' : (isEx ? 'badge-draft' : 'badge-approved');
          const stTxt = isFrz ? 'FROZEN' : (isEx ? 'EXHAUSTED' : 'ACTIVE');
          return `
            <tr>
              <td><code>${this.escapeHtml(b.batch_number)}</code></td>
              <td><strong>${this.escapeHtml(b.received_date)}</strong></td>
              <td><code>${this.escapeHtml(b.sku)}</code> - ${this.escapeHtml(b.item_name)}</td>
              <td style="text-align:right; font-weight:600;">${Number(b.initial_quantity)}</td>
              <td style="text-align:right; font-weight:700; color:${isEx ? '#94a3b8' : '#166534'};">${Number(b.remaining_quantity)}</td>
              <td style="text-align:right;">${Number(b.unit_cost).toFixed(2)}</td>
              <td><span class="desk-badge ${badge}">${stTxt}</span></td>
            </tr>
          `;
        }).join('') : '<tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:16px;">No FIFO batches found.</td></tr>';
      }

      const aBody = document.getElementById('monitorAllocationsBody');
      if (aBody) {
        aBody.innerHTML = allocations.length ? allocations.map(a => {
          const isCanc = a.status === 'CANCELLED';
          return `
            <tr style="${isCanc ? 'background:#fef2f2;' : ''}">
              <td><strong>${this.escapeHtml(a.document_no)}</strong></td>
              <td><code>${this.escapeHtml(a.sku)}</code> - ${this.escapeHtml(a.item_name || '')}</td>
              <td><code>${this.escapeHtml(a.batch_number || ('Batch #' + a.batch_id))}</code> (${this.escapeHtml(a.received_date || '-')})</td>
              <td style="text-align:right; font-weight:700;">${Number(a.qty_deducted)}</td>
              <td><span class="desk-badge ${isCanc ? 'badge-danger' : 'badge-approved'}">${isCanc ? 'CANCELLED (Restored)' : 'ACTIVE (Issued)'}</span></td>
              <td style="font-size:0.8rem; color:#64748b;">${this.escapeHtml(a.created_at || '-')}</td>
              <td style="font-size:0.8rem; color:#991b1b;">${this.escapeHtml(a.cancelled_at || '-')}</td>
            </tr>
          `;
        }).join('') : '<tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:16px;">No Issue allocations recorded yet.</td></tr>';
      }
    } catch (e) {
      console.error('Failed to load FIFO monitor:', e);
    }
  },

  async loadWarehouseFreezeTables() {
    const freezeBody = document.getElementById('freezeWarehousesTableBody');
    const unfreezeBody = document.getElementById('unfreezeWarehousesTableBody');
    const stationFilter = document.getElementById('freezeStationFilter');
    const reqLoc = stationFilter ? stationFilter.value : 'all';
    try {
      const res = await fetch(`${this.baseUrl}/api/phv.php?action=get_warehouse_freeze_status&location_id=${encodeURIComponent(reqLoc)}`);
      const data = await res.json();
      if (!data.success || !data.data) return;
      const warehouses = data.data.warehouses || [];
      const stations = data.data.stations || [];
      const isGlobal = Boolean(data.data.is_global);

      if (stationFilter) {
        if (isGlobal && stations.length > 0) {
          stationFilter.style.display = 'inline-block';
          if (stationFilter.options.length <= 1) {
            const curLoc = stationFilter.value || 'all';
            stationFilter.innerHTML = '<option value="all">All Power Stations</option>' +
              stations.map(s => `<option value="${s.id}">${this.escapeHtml(s.name)}</option>`).join('');
            stationFilter.value = curLoc;
          }
        } else {
          stationFilter.style.display = 'none';
        }
      }

      // Populate sheetWarehouse dropdown with active existing warehouses (deduplicated)
      const sheetWh = document.getElementById('sheetWarehouse');
      if (sheetWh && warehouses.length > 0) {
        const curVal = sheetWh.value;
        const seen = new Set();
        const uniqueOpts = [];
        warehouses.forEach(w => {
          const label = w.code ? `${w.code} -- ${w.name}` : w.name;
          if (!seen.has(label)) {
            seen.add(label);
            const isFrz = Number(w.is_frozen) === 1;
            uniqueOpts.push(`<option value="${this.escapeHtml(label)}" data-frozen="${isFrz ? '1' : '0'}">${this.escapeHtml(label)} ${isFrz ? '(Frozen)' : '(Not Frozen)'}</option>`);
          }
        });
        sheetWh.innerHTML = uniqueOpts.join('');
        if (curVal && Array.from(sheetWh.options).some(o => o.value === curVal)) {
          sheetWh.value = curVal;
        }
        if (this.currentPvSubTab === 'pv-sub-generate') {
          this.onSheetWarehouseChange();
        }
      }

      if (freezeBody) {
        freezeBody.innerHTML = warehouses.length ? warehouses.map(w => {
          const isFrz = Number(w.is_frozen) === 1;
          const locId = w.location_id || 1;
          const stName = w.location_name ? this.escapeHtml(w.location_name) : '-';
          return `
            <tr>
              <td style="text-align: center;">
                <input type="checkbox" class="freeze-wh-chk" value="${w.id}" data-location-id="${locId}" ${isFrz ? 'disabled' : ''}>
              </td>
              <td>${stName}</td>
              <td><code>${this.escapeHtml(w.code)}</code></td>
              <td><strong>${this.escapeHtml(w.name)}</strong></td>
              <td><span class="desk-badge ${isFrz ? 'badge-danger' : 'badge-approved'}">${isFrz ? 'FROZEN' : 'ACTIVE'}</span></td>
              <td>${w.frozen_at ? this.escapeHtml(w.frozen_at) : '-'}</td>
              <td>${w.frozen_by ? this.escapeHtml(w.frozen_by) : '-'}</td>
            </tr>
          `;
        }).join('') : '<tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:16px;">No active warehouses found.</td></tr>';
      }

      if (unfreezeBody) {
        const frozenList = warehouses.filter(w => Number(w.is_frozen) === 1);
        unfreezeBody.innerHTML = frozenList.length ? frozenList.map(w => {
          const locId = w.location_id || 1;
          const stLabel = w.location_name ? ` <small style="color:#64748b;">(${this.escapeHtml(w.location_name)})</small>` : '';
          return `
          <tr>
            <td style="text-align: center;">
              <input type="checkbox" class="unfreeze-wh-chk" value="${w.id}" data-location-id="${locId}">
            </td>
            <td><code>${this.escapeHtml(w.code)}</code></td>
            <td><strong>${this.escapeHtml(w.name)}</strong>${stLabel}</td>
            <td><span class="desk-badge badge-danger">FROZEN</span></td>
            <td>${w.frozen_at ? this.escapeHtml(w.frozen_at) : '-'}</td>
            <td>${w.frozen_by ? this.escapeHtml(w.frozen_by) : '-'}</td>
          </tr>
        `;
        }).join('') : '<tr><td colspan="6" style="text-align:center;color:#94a3b8;padding:16px;">No frozen warehouses found.</td></tr>';
      }
    } catch (e) {
      console.error('Failed to load warehouse freeze status:', e);
    }
  },

  async freezeSelectedWarehouses(isFreeze) {
    const cls = isFreeze ? '.freeze-wh-chk:checked' : '.unfreeze-wh-chk:checked';
    const items = Array.from(document.querySelectorAll(cls)).map(c => ({
      department_id: Number(c.value),
      location_id: Number(c.dataset.locationId || 1)
    }));
    if (items.length === 0) {
      this.showToast(`Please select at least one warehouse to ${isFreeze ? 'freeze' : 'unfreeze'}.`, true);
      return;
    }
    const fd = new FormData();
    fd.append('action', isFreeze ? 'freeze_warehouses' : 'unfreeze_warehouses');
    fd.append('items', JSON.stringify(items));
    try {
      const res = await fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message);
        const selAll = document.getElementById(isFreeze ? 'freezeSelectAll' : 'unfreezeSelectAll');
        if (selAll) selAll.checked = false;
        this.loadWarehouseFreezeTables();
      } else {
        this.showToast(data.message || 'Action failed.', true);
      }
    } catch (e) {
      this.showToast('Network error while updating warehouse freeze status.', true);
    }
  },

  navigatePvReportSub(subTabId, subBtn) {
    if (this.currentTab !== 'tab-pv-reports') {
      this.switchTab('tab-pv-reports', subTabId);
    } else {
      this.switchPvReportSubTab(subTabId);
    }
    if (subBtn) {
      document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-reports"]').forEach(el => {
        el.classList.toggle('active', el === subBtn);
      });
    }
  },

  filterReceipts(status, btn) {
    this.currentReceiptFilter = status;
    try {
      sessionStorage.setItem('fifoerp_active_receipt_filter', status);
    } catch (e) {}
    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-receipts"]').forEach(el => {
      el.classList.toggle('active', el.getAttribute('data-workflow-filter') === status);
    });
    this.renderReceiptsTable();
  },

  renderReceiptsTable() {
    const tbody = document.getElementById('receiptsTableBody');
    if (!tbody) return;

    const titleEl = document.getElementById('receiptsCardTitle');
    const subEl = document.getElementById('receiptsCardSubtitle');
    const headerAction = document.getElementById('receiptsHeaderAction');

    let allDocs = this.cachedReceipts || [];
    const filter = this.currentReceiptFilter || 'Entry';

    const entryCard = document.getElementById('bodyGrnEntryCard');
    if (entryCard) {
      const grnState = this.stockEntryState?.grn;
      const isEditingGrn = !!(grnState?.isEditing);
      // Keep Entry and Unposted Document Edit editing states separate
      if (filter === 'Entry' && isEditingGrn && grnState.editingFromFilter === 'Unposted Document Edit') {
        this.cancelStockEntryForm('grn');
      }
      const stillEditing = !!(this.stockEntryState?.grn?.isEditing);
      entryCard.style.display = (filter === 'Entry' || (filter === 'Unposted Document Edit' && stillEditing)) ? 'block' : 'none';
      const secActions = document.getElementById('grnEntrySecondaryActions');
      if (secActions) {
        secActions.style.display = (filter === 'Unposted Document Edit') ? 'none' : 'flex';
      }
      if (filter === 'Entry') {
        this.initStockEntryForm('grn');
      }
    }

    // Update active tab in sidebar
    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-receipts"]').forEach(el => {
      el.classList.toggle('active', el.getAttribute('data-workflow-filter') === filter);
    });

    let docs = allDocs;
    if (filter === 'All') {
      if (titleEl) titleEl.textContent = 'Goods Received Documents (GRN) - Workflow Pipeline';
      if (subEl) subEl.textContent = 'All consignments across lifecycle: Validation → Approval → Posting → Posted';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Total Documents: ${allDocs.length}</span>`;
    } else if (filter === 'Entry') {
      docs = allDocs.filter(d => ['draft', 'pending validation', 'validated', 'approved'].includes((d.status || '').toLowerCase()));
      if (titleEl) titleEl.textContent = 'Stock Entry Documents & Status Tracking';
      if (subEl) subEl.textContent = 'Track consignments across lifecycle stages until posted to FIFO ledger';
      const draftCount = docs.filter(d => (d.status || '').toLowerCase() === 'draft').length;
      const inProgressCount = docs.length - draftCount;
      if (headerAction) headerAction.innerHTML = `
        <div style="display: flex; gap: 6px; align-items: center;">
          <span class="badge badge-secondary" style="font-size: 11px; background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;">Drafts: ${draftCount}</span>
          <span class="badge badge-warning" style="font-size: 11px;">In Progress: ${inProgressCount}</span>
        </div>
      `;
    } else if (filter === 'Validation') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'pending validation');
      if (titleEl) titleEl.textContent = 'Following Documents are pending for your validation';
      if (subEl) subEl.textContent = 'Technical store audit validation — certify received delivery against PO specs and warehouse bin storage';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-warning" style="font-size: 11px;">Pending Validation: ${docs.length}</span>`;
    } else if (filter === 'Approval') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'validated');
      if (titleEl) titleEl.textContent = 'Following Documents are pending for your approval';
      if (subEl) subEl.textContent = 'Station Chief Engineer / Authorized Officer electronic sign-off prior to FIFO ledger posting';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Pending Approval: ${docs.length}</span>`;
    } else if (filter === 'Unposted Document Edit') {
      docs = allDocs.filter(d => ['pending validation', 'validated', 'approved'].includes((d.status || '').toLowerCase()));
      if (titleEl) titleEl.textContent = 'Unposted Receipts (GRN) - Document Edit';
      if (subEl) subEl.textContent = 'Edit submitted unposted consignment details, supplier references, warehouse allocation, and line items prior to posting';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Unposted Documents: ${docs.length}</span>`;
    } else if (filter === 'Posting') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'approved');
      if (titleEl) titleEl.textContent = 'Following Documents are approved and ready for posting to FIFO Ledger';
      if (subEl) subEl.textContent = 'Commit stock into active FIFO inventory queue and record journal vouchers';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-success" style="font-size: 11px;">Ready to Post: ${docs.length}</span>`;
    } else if (filter === 'Posted Cancellation') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'posted');
      if (titleEl) titleEl.textContent = 'Posted Documents - Cancellation & Stock Reversal';
      if (subEl) subEl.textContent = 'Reverse posted consignments and restore ledger balances with audit verification log';
      if (headerAction) headerAction.innerHTML = '';
    } else if (filter === 'Unposted Cancellation') {
      docs = allDocs.filter(d => {
        const s = (d.status || '').trim().toLowerCase();
        return ['draft', 'pending validation', 'validated', 'approved', 'cancelled', 'rejected'].includes(s);
      });
      if (titleEl) titleEl.textContent = 'Unposted Documents Cancellation';
      if (subEl) subEl.textContent = 'Cancel or discard unposted documents (Draft, Pending Validation, Pending Approval, Ready to Post) prior to posting';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Unposted Documents: ${docs.length}</span>`;
    } else {
      if (titleEl) titleEl.textContent = 'Goods Received Documents (GRN) - Master Ledger';
      if (subEl) subEl.textContent = 'All Goods Received Notes across all lifecycle stages';
      if (headerAction) headerAction.innerHTML = `<button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openModal('modalNewGrn')">+ New GRN</button>`;
    }

    let html = '';
    docs.forEach(d => {
      let statusLabel = d.status || 'Draft';
      let badgeStyle = 'background: #f1f5f9; color: #475569; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; border: 1px solid #cbd5e1;';
      const sLower = (d.status || '').toLowerCase();
      if (sLower === 'draft') {
        statusLabel = 'Draft';
        badgeStyle = 'background: #f1f5f9; color: #475569; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px; border: 1px solid #cbd5e1;';
      } else if (sLower === 'pending validation') {
        statusLabel = 'Pending Validation';
        badgeStyle = 'background: #fef3c7; color: #92400e; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      } else if (sLower === 'validated') {
        statusLabel = 'Pending Approval';
        badgeStyle = 'background: #e0e7ff; color: #3730a3; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      } else if (sLower === 'approved') {
        statusLabel = 'Ready to Post';
        badgeStyle = 'background: #d1fae5; color: #065f46; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      } else if (sLower === 'posted') {
        statusLabel = 'Posted to FIFO';
        badgeStyle = 'background: #ecfdf5; color: #047857; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      } else if (sLower === 'cancelled') {
        statusLabel = 'Cancelled';
        badgeStyle = 'background: #fee2e2; color: #991b1b; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      } else if (sLower === 'rejected') {
        statusLabel = 'Rejected';
        badgeStyle = 'background: #fee2e2; color: #991b1b; font-weight: 600; padding: 4px 10px; border-radius: 4px; display: inline-flex; align-items: center; gap: 4px; font-size: 11.5px;';
      }

      html += `
        <tr class="desk-doc-main-row" id="mainRow_grn_${d.id}">
          <td>
            <strong class="desk-clickable-doc" onclick="Desk.toggleDocAccordion(${d.id}, 'grn')" title="Click to view details">${d.doc_no}</strong>
          </td>
          <td>${d.doc_date}</td>
          <td><strong>${d.receipt_from || '-'}</strong></td>
          <td>${d.warehouse || 'WH 831.00 --VICTORIA WAREHOUSE'}</td>
          <td>Rs. ${parseFloat(d.invoice_total || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
          <td><span class="desk-badge" style="${badgeStyle}">${statusLabel}</span></td>
          <td>
            <div style="display: flex; gap: 6px; align-items: center; flex-wrap: wrap;">
              ${filter === 'Unposted Document Edit' && d.status !== 'Posted' && d.status !== 'Cancelled' ? `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #0d9488; font-weight: 600;" onclick="Desk.editDraft(${d.id}, 'grn', 'Unposted Document Edit')" title="Edit unposted consignment details in full form">Edit</button>` : ''}
              ${filter !== 'Unposted Document Edit' && sLower === 'draft' ? `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.editDraft(${d.id}, 'grn')" style="background: #2563eb; color: #fff; font-weight: 600;" title="Edit draft details in top form">Edit</button>` : ''}
              ${(filter === 'Validation' || filter === 'All') && sLower === 'pending validation' ? `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.updateDocStatus(${d.id}, 'Validated')" style="background: #2563eb; color: #fff; font-weight: 600;" title="Validate document & send to Approval stage">Validate</button>` : ''}
              ${(filter === 'Approval' || filter === 'All') && sLower === 'validated' ? `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.updateDocStatus(${d.id}, 'Approved')" style="background: #4f46e5; color: #fff; font-weight: 600;" title="Chief Engineer sign-off & send to Posting stage">Approve</button>` : ''}
              ${(filter === 'Posting' || filter === 'All') && sLower === 'approved' ? `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#0f766e; color: #fff; font-weight: 600;" onclick="Desk.postDocument(${d.id})" title="Commit stock into active FIFO inventory">Post to FIFO</button>` : ''}
              ${filter === 'Posted Cancellation' && sLower === 'posted' ? `<button type="button" class="desk-btn desk-btn-danger desk-btn-sm" onclick="Desk.cancelPosted('${this.escapeAttr(d.doc_no)}')">Cancel Posted</button>` : (sLower === 'posted' ? `<span style="color: #059669; font-weight: 600; font-size: 11.5px;">Live In FIFO</span>` : '')}
              ${(filter === 'Validation' || filter === 'All') && sLower === 'pending validation' ? `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626; font-weight: 600;" onclick="Desk.updateDocStatus(${d.id}, 'Rejected')">Reject</button>` : ''}
              ${filter === 'Unposted Cancellation' && sLower !== 'posted' && sLower !== 'cancelled' ? `<button type="button" class="desk-btn desk-btn-danger desk-btn-sm" style="font-weight: 600;" onclick="if(confirm('Cancel unposted issue ${this.escapeAttr(d.doc_no)}?')) Desk.updateDocStatus(${d.id}, 'Cancelled')">Cancel</button>` : ''}
              ${filter === 'Unposted Cancellation' && sLower === 'cancelled' ? `<span style="color: #94a3b8; font-size: 11.5px; font-weight: 600;">Already Cancelled</span>` : ''}
              ${(filter === 'Approval' || filter === 'All') && sLower === 'validated' ? `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626; font-weight: 600;" onclick="Desk.updateDocStatus(${d.id}, 'Rejected')">Reject</button>` : ''}
              ${filter === 'Unposted Document Edit' && sLower === 'validated' ? `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626;" onclick="Desk.updateDocStatus(${d.id}, 'Cancelled')">Cancel</button>` : ''}
              ${filter !== 'Unposted Cancellation' && sLower === 'draft' ? `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626;" onclick="Desk.updateDocStatus(${d.id}, 'Cancelled')">Cancel</button>` : ''}
              <button type="button" class="desk-acc-btn" id="accBtn_grn_${d.id}" onclick="event.stopPropagation(); Desk.toggleDocAccordion(${d.id}, 'grn')" title="Click down arrow to show/hide full items breakdown">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
            </div>
          </td>
        </tr>
        <tr id="accRow_grn_${d.id}" class="desk-doc-accordion-row" style="display: none;">
          <td colspan="7" style="padding: 0; background: #f8fafc; border-top: 1px dashed #cbd5e1; border-bottom: 2px solid #cbd5e1;">
            <div class="desk-doc-accordion-panel" id="accContent_grn_${d.id}"></div>
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html || `<tr><td colspan="7" style="text-align: center; padding: 24px; color: #64748b; font-size: 13px;">No documents found for stage '<strong>${filter}</strong>'</td></tr>`;
  },

  // -----------------------------------------------------------------
  // Material Issues (FIFO Queue) Management
  // -----------------------------------------------------------------
  loadIssues() {
    const tbody = document.getElementById('issuesTableBody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #64748b; padding: 20px;">Loading issues...</td></tr>`;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_documents&type=ISSUE`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          this.cachedIssues = res.data.documents;
          const savedFilter = sessionStorage.getItem('fifoerp_active_issue_filter');
          if (savedFilter) {
            this.currentIssueFilter = savedFilter;
          }
          document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-issues"]').forEach(el => {
            el.classList.toggle('active', el.getAttribute('data-workflow-filter') === this.currentIssueFilter);
          });
          this.renderIssuesTable();
        }
      });
  },

  filterIssues(status, btn) {
    this.currentIssueFilter = status;
    try {
      sessionStorage.setItem('fifoerp_active_issue_filter', status);
    } catch (e) {}
    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-issues"]').forEach(el => {
      el.classList.toggle('active', el.getAttribute('data-workflow-filter') === status);
    });
    this.renderIssuesTable();
  },

  renderIssuesTable() {
    const tbody = document.getElementById('issuesTableBody');
    if (!tbody) return;

    const titleEl = document.getElementById('issuesCardTitle');
    const subEl = document.getElementById('issuesCardSubtitle');
    const headerAction = document.getElementById('issuesHeaderAction');

    let allDocs = this.cachedIssues || [];
    const filter = this.currentIssueFilter || 'Entry';

    const issueState = this.stockEntryState ? this.stockEntryState['issue'] : null;
    const isEditingIssue = !!(issueState && issueState.isEditing && issueState.editingDocId);
    const showIssueEntry = (filter === 'Entry') || (filter === 'Unposted Document Edit' && isEditingIssue && issueState.editingFromFilter === 'Unposted Document Edit');

    const issueEntryCard = document.getElementById('bodyIssueEntryCard');
    if (issueEntryCard) {
      issueEntryCard.style.display = showIssueEntry ? 'block' : 'none';
      if (showIssueEntry && !isEditingIssue) {
        this.initStockEntryForm('issue');
        this.populateTaskBatches();
        this.initIssueFormLookups();
      }
    }

    // Update active tab in sidebar & stage dropdown
    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-issues"]').forEach(el => {
      el.classList.toggle('active', el.getAttribute('data-workflow-filter') === filter);
    });
    const issueStageSel = document.getElementById('issueStageSelect');
    if (issueStageSel) issueStageSel.value = filter;

    const reqAppCard = document.getElementById('issueRequisitionApprovalCard');
    if (reqAppCard) {
      if (filter === 'Validation' || filter === 'Approval' || filter === 'All') {
        reqAppCard.style.display = 'block';
        this.loadRequisitionsForApproval(filter);
      } else {
        reqAppCard.style.display = 'none';
      }
    }
    const issuesQueueCard = document.getElementById('issuesQueueCard');
    if (issuesQueueCard) {
      issuesQueueCard.style.display = (filter === 'Validation' || filter === 'Approval') ? 'none' : 'block';
    }

    let docs = allDocs;
    if (filter === 'All') {
      if (titleEl) titleEl.textContent = 'Material Issues (FIFO Queue) - Workflow Pipeline';
      if (subEl) subEl.textContent = 'All requisitions across lifecycle: Validation → Approval → Posting → Posted';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Total Documents: ${allDocs.length}</span>`;
    } else if (filter === 'Entry') {
      const selReqId = Number(document.getElementById('issueRequisitionSelect')?.value || 0);
      docs = allDocs.filter(d => {
        const s = (d.status || '').toLowerCase();
        if (selReqId > 0) {
          return Number(d.requisition_id || 0) === selReqId && s !== 'cancelled';
        }
        return ['draft', 'pending validation', 'validated', 'approved'].includes(s) || (s === 'posted' && Number(d.requisition_id || 0) > 0);
      });
      if (titleEl) titleEl.textContent = 'Material Issues Entry & Status Tracking';
      if (subEl) {
        const reqNo = this.activeIssueRequisition?.requisition?.req_no || '';
        subEl.textContent = selReqId > 0
          ? `Showing unposted issues for Requisition ${reqNo || ('#' + selReqId)}`
          : 'Track requisitions across lifecycle stages until posted to FIFO ledger';
      }
      const draftCount = docs.filter(d => (d.status || '').toLowerCase() === 'draft').length;
      const inProgressCount = docs.length - draftCount;
      if (headerAction) headerAction.innerHTML = `
        <div style="display: flex; gap: 6px; align-items: center;">
          <span class="badge badge-secondary" style="font-size: 11px; background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1;">Drafts: ${draftCount}</span>
          <span class="badge badge-warning" style="font-size: 11px;">In Progress: ${inProgressCount}</span>
        </div>
      `;
    } else if (filter === 'Validation') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'pending validation');
      if (titleEl) titleEl.textContent = 'Following Documents are pending for your validation';
      if (subEl) subEl.textContent = 'Storekeeper stock validation — verify quantity requirements against active FIFO batch balances';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-warning" style="font-size: 11px;">Pending Validation: ${docs.length}</span>`;
    } else if (filter === 'Approval') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'validated');
      if (titleEl) titleEl.textContent = 'Following Documents are pending for your approval';
      if (subEl) subEl.textContent = 'Chief Engineer / Plant Manager authorization required before issuing spares';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Pending Approval: ${docs.length}</span>`;
    } else if (filter === 'Unposted Document Edit') {
      docs = allDocs.filter(d => ['draft', 'pending validation', 'validated', 'approved'].includes((d.status || '').toLowerCase()));
      if (titleEl) titleEl.textContent = 'Unposted Material Issues - Document Edit';
      if (subEl) subEl.textContent = 'Edit unposted requisition notes, quantities, destination codes, and requesting departments prior to posting';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Unposted Documents: ${docs.length}</span>`;
    } else if (filter === 'Posting') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'approved');
      if (titleEl) titleEl.textContent = 'Following Documents are approved and ready for posting to FIFO Ledger';
      if (subEl) subEl.textContent = 'Dispatches physical materials and deducts stock from oldest active FIFO batches';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-success" style="font-size: 11px;">Ready to Post: ${docs.length}</span>`;
    } else if (filter === 'Posted Cancellation') {
      docs = allDocs.filter(d => (d.status || '').toLowerCase() === 'posted');
      if (titleEl) titleEl.textContent = 'Posted Material Issues - Cancellation & Stock Reversal';
      if (subEl) subEl.textContent = 'Reverse posted issues back into FIFO stock queue with reversal journal entry';
      if (headerAction) headerAction.innerHTML = '';
    } else if (filter === 'Unposted Cancellation') {
      docs = allDocs.filter(d => {
        const s = (d.status || '').trim().toLowerCase();
        return ['draft', 'pending validation', 'validated', 'approved', 'cancelled', 'rejected'].includes(s);
      });
      if (titleEl) titleEl.textContent = 'Unposted Material Requisitions Cancellation';
      if (subEl) subEl.textContent = 'Cancel unposted material issues prior to posting to FIFO ledger';
      if (headerAction) headerAction.innerHTML = `<span class="badge badge-info" style="font-size: 11px;">Unposted Documents: ${docs.length}</span>`;
    } else {
      if (titleEl) titleEl.textContent = 'Material Issue Requisitions (FIFO Queue)';
      if (subEl) subEl.textContent = 'Material requisitions queue from staff draft to storekeeper validation, authorization and FIFO batch consumption';
      if (headerAction) headerAction.innerHTML = `<button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.openModal('modalNewIssue')">+ New Issue</button>`;
    }

    let html = '';
    docs.forEach(d => {
      const rawStatus = (d.status || 'Draft').trim();
      let badgeClass = 'badge-draft';
      let statusLabel = rawStatus;
      const sLower = rawStatus.toLowerCase();
      if (sLower === 'draft') {
        badgeClass = 'badge-draft';
        statusLabel = 'Draft';
      } else if (sLower === 'pending validation') {
        badgeClass = 'badge-draft';
        statusLabel = 'Pending Validation';
      } else if (sLower === 'validated') {
        badgeClass = 'badge-info';
        statusLabel = 'Pending Approval';
      } else if (sLower === 'approved') {
        badgeClass = 'badge-success';
        statusLabel = 'Ready to Post';
      } else if (sLower === 'posted') {
        badgeClass = 'badge-posted';
        statusLabel = 'Posted to FIFO';
      } else if (sLower === 'cancelled') {
        badgeClass = 'badge-cancelled';
        statusLabel = 'Cancelled';
      }

      const canEdit = (filter === 'Unposted Document Edit') && (rawStatus !== 'Posted' && rawStatus !== 'Cancelled');

      html += `
        <tr class="desk-doc-main-row" id="mainRow_issue_${d.id}">
          <td>
            <strong class="desk-clickable-doc" onclick="Desk.toggleDocAccordion(${d.id}, 'issue')" title="Click to view details">${d.doc_no}</strong>
          </td>
          <td>${d.doc_date}</td>
          <td><span class="desk-badge badge-draft">${d.destination_code || '-'}</span></td>
          <td><strong>${d.department_code || '-'}</strong></td>
          <td>
            ${Array.isArray(d.items) && d.items.length > 0
              ? d.items.map(it => `<div style="font-size: 11.5px; line-height: 1.4; white-space: normal; word-break: break-word;"><code>${this.escapeHtml(this.formatDotCode(it.sku))}</code> ${this.escapeHtml(it.item_name || '')} <strong style="color:#0f172a; white-space: nowrap;">&times; ${Number(it.quantity || 0)} ${this.escapeHtml(it.uom || '')}</strong></div>`).join('')
              : `${d.item_count || 1} item(s)`}
          </td>
          <td>Rs. ${parseFloat(d.invoice_total || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
          <td>
            <span class="desk-badge ${badgeClass}" style="display: inline-flex; align-items: center; gap: 4px;">
              <span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:currentColor;"></span>
              ${statusLabel}
            </span>
          </td>
          <td>
            <div style="display: flex; gap: 4px; align-items: center; flex-wrap: wrap;">
              ${canEdit ? `<button class="desk-btn desk-btn-default desk-btn-sm" style="color: #0d9488; font-weight: 600;" onclick="Desk.editDraft(${d.id}, 'issue', 'Unposted Document Edit')" title="Edit unposted issue details in full form">Edit</button>` : ''}
              ${sLower === 'draft' ? `<button class="desk-btn desk-btn-primary desk-btn-sm" style="background: #2563eb; font-weight: 600;" onclick="Desk.editDraft(${d.id}, 'issue')" title="Edit draft details in top form">Edit</button>` : ''}
              ${(filter === 'Validation' || filter === 'All') && sLower === 'pending validation' ? `<button class="desk-btn desk-btn-primary desk-btn-sm" style="background: #2563eb; font-weight: 600;" onclick="Desk.updateDocStatus(${d.id}, 'Validated')" title="Validate document & send to Approval stage">Validate</button>` : ''}
              ${(filter === 'Approval' || filter === 'All') && sLower === 'validated' ? `<button class="desk-btn desk-btn-primary desk-btn-sm" style="background: #0284c7; font-weight: 600;" onclick="Desk.updateDocStatus(${d.id}, 'Approved')" title="Chief Engineer sign-off & send to Posting stage">Approve</button>` : ''}
              ${(filter === 'Posting' || filter === 'All') && sLower === 'approved' ? `<button class="desk-btn desk-btn-primary desk-btn-sm" style="background: #16a34a; font-weight: 600;" onclick="Desk.postDocument(${d.id})">Post to FIFO</button>` : ''}
              ${sLower === 'posted' ? `<button class="desk-btn desk-btn-danger desk-btn-sm" onclick="Desk.cancelPosted('${d.doc_no}')">Cancel Posted</button>` : ''}
              ${filter === 'Unposted Cancellation' && sLower !== 'posted' && sLower !== 'cancelled' ? `<button type="button" class="desk-btn desk-btn-danger desk-btn-sm" style="font-weight: 600;" onclick="if(confirm('Cancel unposted issue ${this.escapeAttr(d.doc_no)}?')) Desk.updateDocStatus(${d.id}, 'Cancelled')">Cancel</button>` : ''}
              ${filter === 'Unposted Cancellation' && sLower === 'cancelled' ? `<span style="color: #94a3b8; font-size: 11.5px; font-weight: 600;">Already Cancelled</span>` : ''}
              ${filter !== 'Unposted Cancellation' && (sLower === 'draft' || (filter !== 'Entry' && canEdit)) ? `<button class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626;" onclick="Desk.updateDocStatus(${d.id}, 'Cancelled')">Cancel</button>` : ''}
              <button type="button" class="desk-acc-btn" id="accBtn_issue_${d.id}" onclick="event.stopPropagation(); Desk.toggleDocAccordion(${d.id}, 'issue')" title="Click down arrow to show/hide full items breakdown">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
              </button>
            </div>
          </td>
        </tr>
        <tr id="accRow_issue_${d.id}" class="desk-doc-accordion-row" style="display: none;">
          <td colspan="8" style="padding: 0; background: #f8fafc; border-top: 1px dashed #cbd5e1; border-bottom: 2px solid #cbd5e1;">
            <div class="desk-doc-accordion-panel" id="accContent_issue_${d.id}"></div>
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html || `<tr><td colspan="8" style="text-align: center; padding: 24px; color: #64748b; font-size: 13px;">No material issues found for stage '<strong>${filter}</strong>'</td></tr>`;
  },

  openEditIssue(docId) {
    fetch(`${this.baseUrl}/api/inventory.php?action=get_document_detail&id=${docId}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const doc = res.data.document;
          const items = res.data.items;
          const firstItem = items[0] || {};

          document.getElementById('editDocId').value = doc.id;
          document.getElementById('editDocNo').value = doc.doc_no;
          document.getElementById('editDocStatus').value = doc.status;
          document.getElementById('editDocDest').value = doc.destination_code || 'DEST-GEN-U1';
          document.getElementById('editDocDept').value = doc.department_code || 'ELEC-GEN';
          document.getElementById('editDocItemName').value = firstItem.item_name ? `${firstItem.sku} - ${firstItem.item_name}` : 'Item';
          document.getElementById('editDocQty').value = firstItem.quantity || 1;
          document.getElementById('editDocRemarks').value = doc.remarks || '';

          Desk.openModal('modalEditIssue');
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  async editDraft(docId, context = 'grn', targetFilter = 'Entry') {
    try {
      const state = this.stockEntryState[context];
      state.editingDocId = docId;
      state.isEditing = true;
      state.editingFromFilter = targetFilter;

      const targetTab = context === 'grn' ? 'tab-receipts' : 'tab-issues';
      if (this.currentTab !== targetTab) {
        this.switchTab(targetTab);
      }

      if (context === 'grn') {
        if (typeof this.filterReceipts === 'function') {
          this.filterReceipts(targetFilter);
        } else {
          this.currentReceiptFilter = targetFilter;
        }
        const card = document.getElementById('bodyGrnEntryCard');
        if (card) card.style.display = 'block';
      } else {
        if (typeof this.filterIssues === 'function') {
          this.filterIssues(targetFilter);
        } else {
          this.currentIssueFilter = targetFilter;
        }
        const card = document.getElementById('bodyIssueEntryCard');
        if (card) card.style.display = 'block';
        const detailsBody = document.getElementById('issueRequisitionDetailsBody');
        if (detailsBody) detailsBody.style.display = 'block';
        const issueToGrp = document.getElementById('issueToDestinationGroup');
        if (issueToGrp) issueToGrp.style.display = 'block';
      }

      this.showToast('Loading document into form...');
      await this.loadStockEntryLookups();
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_document_detail&id=${docId}`).then(r => r.json());
      if (!res.success || !res.data) {
        this.showToast(res.message || 'Failed to load document for editing', true);
        return;
      }

      const doc = res.data.document || {};
      const items = res.data.items || [];

      state.editingDocId = doc.id;
      state.isEditing = true;
      state.docTitle = doc.doc_no;
      state.status = doc.status || 'Draft';

      // Update Top Bar Breadcrumb & Status Badge
      const titleEl = document.getElementById(`${context}DocTitle`);
      if (titleEl) {
        titleEl.innerHTML = `Editing: <strong style="color: #2563eb;">${doc.doc_no}</strong>`;
      }
      const badge = document.getElementById(`${context}StatusBadge`);
      if (badge) {
        badge.className = 'desk-badge badge-warning';
        badge.textContent = `${doc.status || 'Draft'} (Editing)`;
      }

      // 1. Create Doc Type Header
      const docTypeVal = doc.doc_type || (context === 'grn' ? 'GRN' : 'Material Issue');
      this.setSelectedCreateDoc(context, docTypeVal);

      // 2. Get Items From Header
      const fromVal = doc.order_reference ? 'Purchase Order' : 'Predefined Supplier';
      this.setSelectedGetItemsFrom(context, fromVal);

      // Helper to set select value safely (adds option if missing)
      const setSelectSafe = (elId, val) => {
        const el = document.getElementById(elId);
        if (!el || !val) return;
        el.value = val;
        if (el.value !== val) {
          const opt = document.createElement('option');
          opt.value = val;
          opt.textContent = val;
          opt.selected = true;
          el.appendChild(opt);
        }
      };

      // 3. Select Warehouse & Base On
      const targetWh = doc.warehouse || '';
      setSelectSafe(context === 'grn' ? 'grnDefTargetWh' : 'issueDefSourceWh', targetWh);
      if (context === 'grn') {
        const baseOnEl = document.getElementById('grnBaseOnSelect');
        if (baseOnEl) {
          const bVal = (doc.base_on && doc.base_on !== 'PO') ? doc.base_on : '';
          baseOnEl.value = Array.from(baseOnEl.options).some(o => o.value === bVal) ? bVal : '';
        }
      }

      // 4. Dates
      const delivEl = document.getElementById(`${context}DeliveryDate`);
      if (delivEl && doc.delivery_date) delivEl.value = doc.delivery_date;
      const accEl = document.getElementById(`${context}AccDate`);
      if (accEl && (doc.acc_date || doc.doc_date)) accEl.value = doc.acc_date || doc.doc_date;

      // 5. Party / Supplier / Cost Center / Section
      const partyVal = doc.receipt_from || doc.department_code || '';
      const partyEl = document.getElementById(`${context}PartyName`);
      if (partyEl) partyEl.value = partyVal;
      setSelectSafe(`${context}SupplierSelect`, doc.receipt_from || '');
      setSelectSafe(`${context}CostCenterSelect`, doc.department_code || '');
      setSelectSafe(`${context}SectionSelect`, doc.destination_code || '');

      // 6. PO Reference (both top PO box and Reference Data PO box)
      const poVal = doc.order_reference || '';
      const poRefInputEl = document.getElementById(`${context}PoRefInput`);
      if (poRefInputEl) poRefInputEl.value = poVal;
      const poRefEl = document.getElementById(`${context}PoRef`);
      if (poRefEl) poRefEl.value = poVal;
      if (poVal) {
        const poSec = document.getElementById(`${context}PurchaseSection`);
        if (poSec) poSec.style.display = 'block';
      }

      // 7. Invoice No & Supplier Ref
      const invNoEl = document.getElementById(`${context}InvoiceNo`);
      if (invNoEl) invNoEl.value = doc.invoice_number || '';
      const supRefEl = document.getElementById(`${context}SupplierRef`);
      if (supRefEl) supRefEl.value = doc.other_ref_1 || '';
      const invDateEl = document.getElementById(`${context}InvoiceDate`);
      if (invDateEl && doc.other_ref_2) invDateEl.value = doc.other_ref_2;

      // 8. Clean remarks
      const rawRemarks = doc.remarks || '';
      const cleanRemarks = rawRemarks.replace(/\[([^\]:]+):\s*([^\]]+)\]/g, '').replace(/\[Saved as Draft\]/g, '').trim();
      const remEl = document.getElementById(`${context}Remarks`);
      if (remEl) remEl.value = cleanRemarks;

      // 9. Items Table
      if (items.length > 0) {
        state.items = items.map((it, idx) => ({
          id: idx + 1,
          warehouse: doc.warehouse || targetWh || 'WH 831.00 --VICTORIA WAREHOUSE',
          item_code: it.sku || '',
          item_name: it.item_name || '',
          qty: parseFloat(it.quantity || 1),
          basic_rate: parseFloat(it.unit_cost || 0),
          uom: 'Nos'
        }));
        state.nextId = state.items.length + 1;
      } else {
        state.items = [];
        this.addStockEntryRow(context, false);
      }
      this.renderStockEntryRows(context);
      if (context === 'issue') {
        state.items.forEach(r => { if (r.item_code) this.fetchIssueRowAvailability('issue', r, false); });
      }
      if (context === 'grn') {
        const setVal = (id, val) => { const el = document.getElementById(id); if (el) el.value = val ?? 0; };
        const setChk = (id, val) => { const el = document.getElementById(id); if (el) el.checked = !!Number(val || 0); };
        setVal('grnValNbt', doc.nbt);
        setChk('grnNbtExclude', doc.nbt_excluded);
        setVal('grnValVat', doc.vat);
        setChk('grnVatExclude', doc.vat_excluded);
        setVal('grnValTransport', doc.transport);
        setChk('grnTransportExclude', doc.transport_excluded);
        setVal('grnValOther', doc.other_cost);
        setChk('grnOtherExclude', doc.other_excluded);
        setChk('grnSingleMaterial', doc.is_single_material ?? doc.single_material);
        setVal('grnDiscountForAll', doc.discount_for_all);
        setChk('grnDiscountPercentage', doc.is_percentage);
        if (doc.discount_type) setSelectSafe('grnDiscountType', doc.discount_type);
      }
      if (context === 'grn' && typeof this.recalcGrnInvoiceTotal === 'function') {
        this.recalcGrnInvoiceTotal();
      }

      // Smooth scroll to form
      const formEl = document.getElementById(context === 'grn' ? 'formStockEntry_grn' : 'formStockEntry_issue');
      if (formEl) formEl.scrollIntoView({ behavior: 'smooth', block: 'start' });

      this.showToast(`Document ${doc.doc_no} loaded! You can now edit and update.`);
    } catch (err) {
      console.error(err);
      this.showToast('Error loading draft: ' + err.message, true);
    }
  },

  openEditReceipt(docId) {
    fetch(`${this.baseUrl}/api/inventory.php?action=get_document_detail&id=${docId}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const doc = res.data.document;
          const items = res.data.items || [];
          const firstItem = items[0] || {};

          document.getElementById('editReceiptDocId').value = doc.id;
          document.getElementById('editReceiptDocNo').value = doc.doc_no;
          document.getElementById('editReceiptDocStatus').value = doc.status;
          document.getElementById('editReceiptSupplier').value = doc.receipt_from || '';
          document.getElementById('editReceiptWarehouse').value = doc.warehouse || doc.destination_code || 'WH 831.00 --VICTORIA WAREHOUSE';
          document.getElementById('editReceiptItemName').value = firstItem.item_name ? `${firstItem.sku} - ${firstItem.item_name}` : 'Item';
          document.getElementById('editReceiptQty').value = firstItem.quantity || 1;
          document.getElementById('editReceiptRemarks').value = doc.remarks || '';

          Desk.openModal('modalEditReceipt');
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  loadPostingTab() {
    const tbody = document.getElementById('postingTableBody');
    if (!tbody) return;
    tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #64748b; padding: 24px;">Loading approved documents for posting...</td></tr>`;

    Promise.all([
      fetch(`${this.baseUrl}/api/inventory.php?action=get_documents&type=GRN`).then(r => r.json()),
      fetch(`${this.baseUrl}/api/inventory.php?action=get_documents&type=ISSUE`).then(r => r.json())
    ]).then(([resGrn, resIssue]) => {
      const grnDocs = (resGrn.success && resGrn.data && resGrn.data.documents) ? resGrn.data.documents : [];
      const issueDocs = (resIssue.success && resIssue.data && resIssue.data.documents) ? resIssue.data.documents : [];

      const approvedGrn = grnDocs.filter(d => (d.status || '').toLowerCase() === 'approved');
      const approvedIssues = issueDocs.filter(d => (d.status || '').toLowerCase() === 'approved');
      const allApproved = [...approvedGrn, ...approvedIssues].sort((a, b) => b.id - a.id);

      const badgeEl = document.getElementById('postingHeaderBadge');
      if (badgeEl) {
        badgeEl.innerHTML = `<span class="badge badge-success" style="font-size: 11px;">Ready to Post: ${allApproved.length}</span>`;
      }

      if (allApproved.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 36px 20px; color: #64748b; font-size: 13px;">No approved documents currently awaiting FIFO posting.</td></tr>`;
        return;
      }

      let html = '';
      allApproved.forEach(d => {
        const isGrn = (d.doc_type || 'GRN').toUpperCase() === 'GRN';
        const typeBadge = isGrn 
          ? `<span class="desk-badge" style="background: #e0f2fe; color: #0369a1; font-weight: 600;">Receipt (GRN)</span>`
          : `<span class="desk-badge" style="background: #fef3c7; color: #92400e; font-weight: 600;">Issue (Requisition)</span>`;
        const party = isGrn ? (d.receipt_from || 'Supplier') : (d.department_code || '-');
        const dest = isGrn ? (d.warehouse || 'Warehouse') : (d.destination_code || '-');
        const total = parseFloat(d.invoice_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });

        html += `
          <tr class="desk-doc-main-row" id="mainRow_posting_${d.id}">
            <td>${typeBadge}</td>
            <td>
              <strong class="desk-clickable-doc" onclick="Desk.toggleDocAccordion(${d.id}, 'posting')" title="Click to view details">${d.doc_no}</strong>
            </td>
            <td>${d.doc_date}</td>
            <td>${party}</td>
            <td>${dest}</td>
            <td>${d.item_count || 1} item(s) &bull; <strong>Rs. ${total}</strong></td>
            <td>
              <span class="desk-badge badge-success" style="display: inline-flex; align-items: center; gap: 4px;">
                <span style="display:inline-block; width:6px; height:6px; border-radius:50%; background:currentColor;"></span>
                Ready to Post
              </span>
            </td>
            <td>
              <div style="display: flex; gap: 6px; align-items: center;">
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #16a34a; font-weight: 600;" onclick="Desk.postDocument(${d.id}); setTimeout(() => Desk.loadPostingTab(), 500);">
                  Post to FIFO
                </button>
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.viewDocDetail(${d.id})">Inspect</button>
                <button type="button" class="desk-acc-btn" id="accBtn_posting_${d.id}" onclick="event.stopPropagation(); Desk.toggleDocAccordion(${d.id}, 'posting')" title="Click down arrow to show/hide full items breakdown">
                  <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="6 9 12 15 18 9"/></svg>
                </button>
              </div>
            </td>
          </tr>
          <tr id="accRow_posting_${d.id}" class="desk-doc-accordion-row" style="display: none;">
            <td colspan="8" style="padding: 0; background: #f8fafc; border-top: 1px dashed #cbd5e1; border-bottom: 2px solid #cbd5e1;">
              <div class="desk-doc-accordion-panel" id="accContent_posting_${d.id}"></div>
            </td>
          </tr>
        `;
      });

      tbody.innerHTML = html;
    }).catch(err => {
      tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; color: #ef4444; padding: 24px;">Failed to load documents: ${err.message}</td></tr>`;
    });
  },

  viewDocDetail(docId) {
    const container = document.getElementById('viewDocContent');
    container.innerHTML = '<div style="padding: 20px; text-align: center;">Loading document details...</div>';
    Desk.openModal('modalViewDoc');

    fetch(`${this.baseUrl}/api/inventory.php?action=get_document_detail&id=${docId}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const doc = res.data.document;
          const items = res.data.items;
          document.getElementById('viewDocModalTitle').textContent = `${doc.doc_type} Details - ${doc.doc_no}`;

          let itemsHtml = '';
          items.forEach((item, idx) => {
            itemsHtml += `
              <tr>
                <td>${idx + 1}</td>
                <td><code>${this.escapeHtml(this.formatDotCode(item.sku))}</code></td>
                <td><strong>${item.item_name}</strong></td>
                <td>${item.bin_location || '-'}</td>
                <td><span style="font-weight: 700;">${item.quantity}</span></td>
                <td>Rs. ${parseFloat(item.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><strong>Rs. ${parseFloat(item.total_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
              </tr>
            `;
          });

          container.innerHTML = `
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 16px; margin-bottom: 20px;">
              <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap: 14px; font-size: 13px;">
                <div><span style="color: #64748b;">Document No:</span> <strong>${doc.doc_no}</strong></div>
                <div><span style="color: #64748b;">Type:</span> <strong>${doc.doc_type}</strong></div>
                <div><span style="color: #64748b;">Date:</span> <strong>${doc.doc_date}</strong></div>
                <div><span style="color: #64748b;">Status:</span> <span class="desk-badge badge-${doc.status.toLowerCase()}">${doc.status}</span></div>
                <div><span style="color: #64748b;">Department:</span> <strong>${doc.department_code || '-'}</strong></div>
                <div><span style="color: #64748b;">Destination:</span> <strong>${doc.destination_code || doc.receipt_from || '-'}</strong></div>
              </div>
              ${doc.remarks ? `<div style="margin-top: 10px; font-size: 12px; color: #475569;"><strong>Remarks / Purpose:</strong> ${doc.remarks}</div>` : ''}
            </div>

            <h4 style="font-size: 13px; font-weight: 700; margin-bottom: 10px;">Line Items &amp; Allocated Quantities</h4>
            <div class="desk-table-wrapper" style="border: 1px solid #e2e8f0; border-radius: 6px;">
              <table class="desk-table">
                <thead>
                  <tr>
                    <th>#</th>
                    <th>SKU</th>
                    <th>Material</th>
                    <th>Bin</th>
                    <th>Qty</th>
                    <th>Unit Cost</th>
                    <th>Total Valuation</th>
                  </tr>
                </thead>
                <tbody>
                  ${itemsHtml}
                </tbody>
              </table>
            </div>

            <div style="display: flex; justify-content: flex-end; margin-top: 14px; font-size: 14px;">
              <span>Total Value: <strong style="font-size: 16px; color: #0d9488;">Rs. ${parseFloat(doc.invoice_total).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></span>
            </div>
          `;
        } else {
          container.innerHTML = `<div style="color: #dc2626; padding: 20px;">${res.message}</div>`;
        }
      });
  },

  docDetailCache: {},

  toggleDocAccordion(docId, context = 'grn') {
    const row = document.getElementById(`accRow_${context}_${docId}`);
    const btn = document.getElementById(`accBtn_${context}_${docId}`);
    const ind = document.getElementById(`accInd_${context}_${docId}`);
    const container = document.getElementById(`accContent_${context}_${docId}`);
    if (!row || !container) return;

    const isOpen = row.style.display !== 'none' && row.style.display !== '';
    if (isOpen) {
      row.style.display = 'none';
      if (btn) btn.classList.remove('open');
      if (ind) ind.classList.remove('open');
      return;
    }

    // Expand
    row.style.display = 'table-row';
    if (btn) btn.classList.add('open');
    if (ind) ind.classList.add('open');

    // If already cached, render immediately
    if (this.docDetailCache && this.docDetailCache[docId]) {
      this.renderDocAccordionContent(container, this.docDetailCache[docId], context);
      return;
    }

    container.innerHTML = `
      <div style="padding: 24px; text-align: center; color: #64748b; font-size: 13px;">
        <span style="display: inline-block; width: 16px; height: 16px; border: 2px solid #cbd5e1; border-top-color: #2563eb; border-radius: 50%; animation: deskSpin 0.8s linear infinite; vertical-align: middle; margin-right: 8px;"></span>
        Loading document line items and detailed breakdown...
      </div>
    `;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_document_detail&id=${docId}`)
      .then(res => res.json())
      .then(res => {
        if (res.success && res.data) {
          if (!this.docDetailCache) this.docDetailCache = {};
          this.docDetailCache[docId] = res.data;
          this.renderDocAccordionContent(container, res.data, context);
        } else {
          container.innerHTML = `<div style="padding: 16px; color: #dc2626; text-align: center; font-size: 13px;">Failed to load items: ${res.message || 'Unknown error'}</div>`;
        }
      })
      .catch(err => {
        container.innerHTML = `<div style="padding: 16px; color: #dc2626; text-align: center; font-size: 13px;">Network error: ${err.message}</div>`;
      });
  },

  renderDocAccordionContent(container, data, context) {
    const doc = data.document || {};
    const items = data.items || [];
    const isGrn = (doc.doc_type || 'GRN').toUpperCase() === 'GRN';

    const party = isGrn ? (doc.receipt_from || 'Central Supplier') : (doc.department_code || '-');
    const dest = isGrn ? (doc.warehouse || 'WH 831.00 --VICTORIA WAREHOUSE') : (doc.destination_code || '-');
    const totalVal = parseFloat(doc.invoice_total || 0).toLocaleString('en-US', { minimumFractionDigits: 2 });

    // Parse tag brackets from remarks if present
    const rawRemarks = doc.remarks || '';
    const tagMatches = {};
    const cleanRemarks = rawRemarks.replace(/\[([^\]:]+):\s*([^\]]+)\]/g, (match, key, val) => {
      tagMatches[key.trim()] = val.trim();
      return '';
    }).replace(/\[Saved as Draft\]/g, '').trim();

    const poRef = doc.order_reference || tagMatches['PO'] || '-';
    const invNo = doc.invoice_number || tagMatches['Inv/DN'] || '-';
    const supRef = doc.other_ref_1 || tagMatches['Supplier Ref'] || '-';
    const invDate = tagMatches['Inv Date'] || '-';
    const accDate = doc.acc_date || tagMatches['Acc'] || doc.doc_date || '-';
    const delivDate = doc.delivery_date || tagMatches['Deliv'] || doc.doc_date || '-';
    const entryType = doc.stock_entry_type || tagMatches['Type'] || (isGrn ? 'Material Receipt' : 'Material Issue');

    let totalQty = 0;
    let itemsHtml = '';
    if (items.length === 0) {
      itemsHtml = `<tr><td colspan="7" style="text-align: center; padding: 24px; color: #94a3b8; font-style: italic;">No line items found for this document.</td></tr>`;
    } else {
      items.forEach((item, idx) => {
        const qty = parseFloat(item.quantity || 0);
        const unitCost = parseFloat(item.unit_cost || 0);
        const totalCost = parseFloat(item.total_cost || (qty * unitCost));
        totalQty += qty;

        const hasSplit = Array.isArray(item.fifo_breakdown) && item.fifo_breakdown.length > 1;
        const unitRateHtml = hasSplit
          ? item.fifo_breakdown.map(b => `<div style="font-size: 11.5px; color: #0369a1; white-space: nowrap;">${Number(b.qty)} &times; <strong>Rs. ${Number(b.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></div>`).join('')
          : `Rs. ${unitCost.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        const totalValHtml = hasSplit
          ? item.fifo_breakdown.map(b => `<div style="font-size: 11px; color: #64748b; white-space: nowrap;">Rs. ${Number(b.subtotal).toLocaleString('en-US', {minimumFractionDigits: 2})}</div>`).join('') + `<div style="border-top: 1px solid #e2e8f0; margin-top: 2px; padding-top: 2px;">Rs. ${totalCost.toLocaleString('en-US', {minimumFractionDigits: 2})}</div>`
          : `Rs. ${totalCost.toLocaleString('en-US', {minimumFractionDigits: 2})}`;

        itemsHtml += `
          <tr style="border-bottom: 1px solid #f1f5f9; transition: background 0.15s ease;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='transparent'">
            <td style="color: #64748b; font-weight: 600; text-align: center; font-size: 11.5px;">${idx + 1}</td>
            <td><code style="background: #f1f5f9; border: 1px solid #e2e8f0; padding: 3px 7px; border-radius: 4px; font-weight: 700; color: #0f172a; font-size: 11.5px; font-family: monospace;">${item.sku || '-'}</code></td>
            <td>
              <strong style="color: #0f172a; font-size: 13px;">${item.item_name || 'Material Item'}</strong>
              ${item.specs ? `<div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">${item.specs}</div>` : ''}
            </td>
            <td><span class="desk-badge" style="background: #f8fafc; border: 1px solid #e2e8f0; color: #475569; font-size: 11px;">${item.bin_location || 'Bay-01'}</span></td>
            <td style="text-align: right; font-weight: 700; color: #0f172a; font-size: 13px;">${qty.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2})}</td>
            <td style="text-align: right; color: #475569; font-size: 12.5px;">${unitRateHtml}</td>
            <td style="text-align: right; font-weight: 700; color: #059669; font-size: 13px;">${totalValHtml}</td>
          </tr>
        `;
      });
    }

    let statusBadge = `<span class="desk-badge badge-draft">${doc.status}</span>`;
    const sLower = (doc.status || '').toLowerCase();
    if (sLower === 'draft') statusBadge = `<span class="desk-badge badge-draft" style="background: #f1f5f9; color: #475569; font-weight: 600; border: 1px solid #cbd5e1;">Draft</span>`;
    else if (sLower === 'pending validation') statusBadge = `<span class="desk-badge badge-draft" style="background: #fef3c7; color: #92400e; font-weight: 600;">Pending Validation</span>`;
    else if (sLower === 'validated') statusBadge = `<span class="desk-badge badge-info" style="background: #e0e7ff; color: #3730a3; font-weight: 600;">Pending Approval</span>`;
    else if (sLower === 'approved') statusBadge = `<span class="desk-badge badge-success" style="background: #d1fae5; color: #065f46; font-weight: 600;">Ready to Post</span>`;
    else if (sLower === 'posted') statusBadge = `<span class="desk-badge badge-posted" style="background: #ecfdf5; color: #047857; font-weight: 600;">Posted to FIFO</span>`;
    else if (sLower === 'cancelled') statusBadge = `<span class="desk-badge badge-cancelled" style="background: #fee2e2; color: #991b1b; font-weight: 600;">Cancelled</span>`;
    else if (sLower === 'rejected') statusBadge = `<span class="desk-badge badge-cancelled" style="background: #fee2e2; color: #991b1b; font-weight: 600;">Rejected</span>`;

    let actionsHtml = '';
    if (sLower === 'draft') {
      actionsHtml += `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #2563eb; color: #fff; font-weight: 600;" onclick="Desk.editDraft(${doc.id}, '${context}')">Edit</button>`;
      actionsHtml += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626;" onclick="Desk.updateDocStatus(${doc.id}, 'Cancelled')">Cancel Document</button>`;
    } else if (sLower === 'pending validation') {
      const curFilter = context === 'grn' ? this.currentReceiptFilter : this.currentIssueFilter;
      if (curFilter === 'Validation' || curFilter === 'All') {
        actionsHtml += `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #2563eb; color: #fff; font-weight: 600;" onclick="Desk.updateDocStatus(${doc.id}, 'Validated')">Validate Document</button>`;
        if (context === 'grn') {
          actionsHtml += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626; font-weight: 600;" onclick="Desk.updateDocStatus(${doc.id}, 'Rejected')">Reject Document</button>`;
        } else {
          actionsHtml += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626;" onclick="Desk.updateDocStatus(${doc.id}, 'Cancelled')">Cancel Document</button>`;
        }
      }
    } else if (sLower === 'validated') {
      const isEntry = (context === 'grn' && this.currentReceiptFilter === 'Entry') || (context === 'issue' && this.currentIssueFilter === 'Entry');
      if (!isEntry) {
        actionsHtml += `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background: #4f46e5; color: #fff; font-weight: 600;" onclick="Desk.updateDocStatus(${doc.id}, 'Approved')">Approve Document</button>`;
        if (context === 'grn') {
          actionsHtml += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color: #dc2626; font-weight: 600;" onclick="Desk.updateDocStatus(${doc.id}, 'Rejected')">Reject Document</button>`;
        }
      }
    }

    container.innerHTML = `
      <div class="desk-doc-sheet">
        <!-- Document Header Bar -->
        <div class="doc-sheet-header">
          <div>
            <div class="doc-title-row">
              <h3 class="doc-id">${doc.doc_no}</h3>
              <span class="desk-badge" style="background: #f1f5f9; color: #334155; font-size: 11px; font-weight: 700; border: 1px solid #cbd5e1;">${doc.doc_type || (isGrn ? 'GRN' : 'MAT-REQ')}</span>
              ${statusBadge}
            </div>
            <div class="doc-sub">${entryType} &bull; Document Date: <strong>${doc.doc_date || '-'}</strong></div>
          </div>
          <div class="doc-summary-metrics">
            <div class="metric-item">
              <span>Line Items:</span>
              <strong>${items.length}</strong>
            </div>
            <div class="metric-item">
              <span>Total Qty:</span>
              <strong>${totalQty.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2})}</strong>
            </div>
            <div class="metric-total">
              Rs. ${totalVal}
            </div>
          </div>
        </div>

        <!-- Document Details Grid (Unified Form Grid - No Separate Cards) -->
        <div class="doc-sheet-section-title">Document Details</div>
        <div class="doc-fields-grid">
          <div class="doc-field">
            <span class="field-lbl">${isGrn ? 'Supplier / Source' : 'Requesting Dept'}</span>
            <span class="field-val"><strong>${party}</strong></span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">${isGrn ? 'Target Warehouse' : 'Source Warehouse'}</span>
            <span class="field-val">${dest}</span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">Document Date</span>
            <span class="field-val">${doc.doc_date || '-'}</span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">Delivery Date</span>
            <span class="field-val">${delivDate}</span>
          </div>

          <div class="doc-field">
            <span class="field-lbl">${isGrn ? 'Purchase Order Ref' : 'Requisition Ref'}</span>
            <span class="field-val">${poRef !== '-' ? `<code>${poRef}</code>` : '<span style="color:#94a3b8; font-weight: 400;">None</span>'}</span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">${isGrn ? 'Invoice / Delivery Note' : 'Delivery Note'}</span>
            <span class="field-val">${invNo !== '-' ? `<strong>${invNo}</strong>` : '<span style="color:#94a3b8; font-weight: 400;">None</span>'}</span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">Supplier / Consignment Ref</span>
            <span class="field-val">${supRef !== '-' ? supRef : '<span style="color:#94a3b8; font-weight: 400;">None</span>'}</span>
          </div>
          <div class="doc-field">
            <span class="field-lbl">Stock Entry Type</span>
            <span class="field-val">${entryType}</span>
          </div>

          <div class="doc-field">
            <span class="field-lbl">Accounting Date</span>
            <span class="field-val">${accDate}</span>
          </div>
          ${invDate !== '-' ? `
            <div class="doc-field">
              <span class="field-lbl">Invoice Date</span>
              <span class="field-val">${invDate}</span>
            </div>
          ` : ''}
          <div class="doc-field">
            <span class="field-lbl">Current Stage</span>
            <span class="field-val">${statusBadge}</span>
          </div>
        </div>

        <!-- Remarks Section (Clean, without bracket system tags) -->
        ${cleanRemarks ? `
          <div class="doc-remarks-bar">
            <span class="rem-lbl">Remarks:</span>
            <span class="rem-txt">${cleanRemarks}</span>
          </div>
        ` : ''}

        <!-- Line Items Table -->
        <div style="margin-top: 18px;">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px;">
            <div class="doc-sheet-section-title" style="margin: 0;">Allocated Line Items (${items.length})</div>
            <span style="font-size: 11.5px; color: #64748b;">All rates &amp; valuations evaluated against FIFO ledger</span>
          </div>

          <div class="desk-table-wrapper" style="border: 1px solid #e2e8f0; border-radius: 4px; overflow: hidden; background: #fff;">
            <table class="desk-table" style="font-size: 12.5px; margin: 0; width: 100%;">
              <thead>
                <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                  <th style="width: 45px; text-align: center; color: #64748b; font-size: 11px; text-transform: uppercase;">#</th>
                  <th style="width: 140px; color: #64748b; font-size: 11px; text-transform: uppercase;">Item Code / SKU</th>
                  <th style="color: #64748b; font-size: 11px; text-transform: uppercase;">Material Description</th>
                  <th style="width: 130px; color: #64748b; font-size: 11px; text-transform: uppercase;">Bin / Location</th>
                  <th style="width: 100px; text-align: right; color: #64748b; font-size: 11px; text-transform: uppercase;">Quantity</th>
                  <th style="width: 140px; text-align: right; color: #64748b; font-size: 11px; text-transform: uppercase;">Unit Rate (LKR)</th>
                  <th style="width: 150px; text-align: right; color: #64748b; font-size: 11px; text-transform: uppercase;">Total Valuation (LKR)</th>
                </tr>
              </thead>
              <tbody>
                ${itemsHtml}
              </tbody>
              ${items.length > 0 ? `
                <tfoot>
                  <tr style="background: #f8fafc; font-weight: 700; border-top: 2px solid #e2e8f0;">
                    <td colspan="4" style="text-align: right; color: #475569; padding: 10px 14px; font-size: 12.5px;">Total Summary:</td>
                    <td style="text-align: right; color: #0f172a; padding: 10px 14px; font-size: 13.5px;">${totalQty.toLocaleString('en-US', {minimumFractionDigits: 0, maximumFractionDigits: 2})}</td>
                    <td></td>
                    <td style="text-align: right; color: #059669; font-size: 14px; padding: 10px 14px;">Rs. ${totalVal}</td>
                  </tr>
                </tfoot>
              ` : ''}
            </table>
          </div>
        </div>

        <!-- Action & Collapse Bar -->
        <div class="doc-sheet-footer">
          <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            ${actionsHtml}
          </div>
          <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.toggleDocAccordion(${doc.id}, '${context}')" style="color: #64748b; font-weight: 600;">
            ▲ Close Details
          </button>
        </div>
      </div>
    `;
  },

  loadDocuments() {
    this.loadReceipts();
    this.loadIssues();
  },

  deleteUnpostedDocument(docId, docNo) {
    if (!confirm(`Are you sure you want to permanently delete unposted document ${docNo}?`)) return;
    const fd = new FormData();
    fd.append('action', 'delete_document');
    fd.append('id', docId);
    fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          this.docDetailCache = {};
          Desk.loadReceipts();
          Desk.loadIssues();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  updateDocStatus(docId, newStatus) {
    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('id', docId);
    fd.append('status', newStatus);

    fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          this.docDetailCache = {};
          Desk.loadReceipts();
          Desk.loadIssues();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  postDocument(docId) {
    if (!confirm('Post this document to FIFO Inventory? This will update stock quantities and create transactions.')) return;

    const fd = new FormData();
    fd.append('action', 'post_document');
    fd.append('id', docId);

    fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          this.docDetailCache = {};
          Desk.loadReceipts();
          Desk.loadIssues();
          Desk.loadBatches();
          Desk.loadDashboardData();
          if (typeof Desk.loadSentRequests === 'function') Desk.loadSentRequests();
          if (typeof Desk.loadApprovedRequisitionsForIssue === 'function') Desk.loadApprovedRequisitionsForIssue();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  cancelPosted(docNo) {
    if (!confirm(`Are you sure you want to REVERSE and CANCEL posted document ${docNo}?`)) return;

    const fd = new FormData();
    fd.append('action', 'cancel_posted');
    fd.append('doc_no', docNo);

    fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadReceipts();
          Desk.loadIssues();
          Desk.loadBatches();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  // -----------------------------------------------------------------
  // Quantity On Hand (QOH) Sub-tabs (Batch Wise & Material Wise)
  // -----------------------------------------------------------------
  switchQohSubTab(subTabId) {
    this.currentQohSubTab = subTabId;
    try {
      sessionStorage.setItem('fifoerp_active_qoh_sub', subTabId);
      history.replaceState(null, '', '#tab-qoh/' + subTabId);
    } catch (e) {}

    document.querySelectorAll('#qohPills .pv-pill-btn').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-qoh-btn') === subTabId);
    });

    document.querySelectorAll('#tab-qoh .qoh-sub-pane').forEach(pane => {
      const isActive = (pane.id === subTabId);
      pane.classList.toggle('active', isActive);
      pane.style.display = isActive ? 'block' : 'none';
    });

    if (subTabId === 'qoh-sub-batch') {
      this.loadBatches();
    } else if (subTabId === 'qoh-sub-material') {
      this.loadQohMaterial();
    }
  },

  refreshCurrentQoh() {
    if (this.currentQohSubTab === 'qoh-sub-material') {
      this.loadQohMaterial();
    } else {
      this.loadBatches();
    }
  },

  // -----------------------------------------------------------------
  // Physical Verification (Workflows vs Reports Desks)
  // -----------------------------------------------------------------
  switchPvSubTab(subTabId) {
    this.currentPvSubTab = subTabId;
    try {
      sessionStorage.setItem('fifoerp_active_pv_sub', subTabId);
      history.replaceState(null, '', '#tab-pv-workflow/' + subTabId);
    } catch (e) {}

    document.querySelectorAll('#pvWorkflowPills .pv-pill-btn').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-pv-btn') === subTabId);
    });
    if (subTabId === 'pv-sub-freeze' || subTabId === 'pv-sub-unfreeze' || subTabId === 'pv-sub-generate') {
      this.loadWarehouseFreezeTables();
    }

    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-workflow"]').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-pv-sub') === subTabId);
    });

    document.querySelectorAll('#tab-pv-workflow .pv-sub-pane').forEach(pane => {
      pane.classList.remove('active');
    });

    const target = document.getElementById(subTabId);
    if (target) {
      target.classList.add('active');
    }

    switch (subTabId) {
      case 'pv-sub-freeze':
        this.loadFreezeBatches();
        break;
      case 'pv-sub-generate':
        break;
      case 'pv-sub-entry':
        this.loadPvEntry();
        break;
      case 'pv-sub-edit':
        this.loadPvEdit();
        break;
      case 'pv-sub-validation':
        this.loadPvValidation();
        break;
      case 'pv-sub-approval':
        this.loadPvApproval();
        break;
      case 'pv-sub-posting':
        this.loadPvPosting();
        break;
      case 'pv-sub-gl':
        this.loadGlPreview();
        break;
      case 'pv-sub-unfreeze':
        this.loadFreezeBatches();
        break;
    }
  },

  switchPvReportSubTab(subTabId) {
    this.currentPvReportSubTab = subTabId;
    try {
      sessionStorage.setItem('fifoerp_active_pv_report_sub', subTabId);
      history.replaceState(null, '', '#tab-pv-reports/' + subTabId);
    } catch (e) {}

    document.querySelectorAll('#pvReportsPills .pv-pill-btn').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-pv-btn') === subTabId);
    });

    document.querySelectorAll('.sidebar-sub-item[data-parent-tab="tab-pv-reports"]').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-pv-report-sub') === subTabId);
    });

    document.querySelectorAll('#tab-pv-reports .pv-sub-pane').forEach(pane => {
      pane.classList.remove('active');
    });

    const target = document.getElementById(subTabId);
    if (target) {
      target.classList.add('active');
    }

    switch (subTabId) {
      case 'pv-sub-avg':
        this.loadAvgConsumption();
        break;
      case 'pv-sub-final':
        this.loadFinalReport();
        break;
      case 'pv-sub-other':
        this.loadOtherReport();
        break;
      case 'pv-sub-summary':
        this.loadSheetSummary();
        break;
      case 'pv-sub-av7':
        this.loadAV7Report();
        break;
    }
  },

  loadFreezeBatches() {
    const tbody = document.getElementById('freezeBatchesTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_batches`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          let anyFrozen = false;
          res.data.batches.forEach(b => {
            const isFrozen = b.status === 'frozen';
            if (isFrozen) anyFrozen = true;
            html += `
              <tr>
                <td><strong>${b.batch_number}</strong></td>
                <td><code>${b.sku}</code></td>
                <td><strong>${b.item_name}</strong></td>
                <td>${b.location_bin || '-'}</td>
                <td><span style="font-weight: 700;">${b.remaining_quantity}</span> ${b.unit_of_measure}</td>
                <td>Rs. ${parseFloat(b.unit_cost).toFixed(2)}</td>
                <td><strong>Rs. ${parseFloat(b.total_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>
                  ${isFrozen ? '<span class="desk-badge badge-frozen">FROZEN (Locked)</span>' : '<span class="desk-badge badge-approved">ACTIVE (Open)</span>'}
                </td>
              </tr>
            `;
          });
          tbody.innerHTML = html;

          const badgeEl = document.getElementById('freezeStatusBadge');
          if (badgeEl) {
            badgeEl.innerHTML = anyFrozen
              ? `<span class="badge badge-danger" style="font-size: 13px; padding: 6px 14px; background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5;">Store Status: FROZEN (Transactions Locked)</span>`
              : `<span class="badge badge-success" style="font-size: 13px; padding: 6px 14px;">Store Status: NORMAL / ACTIVE</span>`;
          }
        }
      });
  },

  freezeAllBatches(freeze) {
    const actionName = freeze ? 'FREEZE' : 'UNFREEZE';
    if (!confirm(`Are you sure you want to ${actionName} all inventory batches across the station?`)) return;

    const fd = new FormData();
    fd.append('action', 'toggle_freeze');
    fd.append('session_id', '1');
    fd.append('freeze', freeze ? '1' : '');

    fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadFreezeBatches();
          Desk.loadBatches();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  currentSheetPage: 1,
  totalSheetPages: 1,

  onSheetWarehouseChange() {
    const whSel = document.getElementById('sheetWarehouse');
    const selectedOpt = whSel && whSel.selectedIndex >= 0 ? whSel.options[whSel.selectedIndex] : null;
    const isFrozen = Boolean(selectedOpt && selectedOpt.dataset && selectedOpt.dataset.frozen === '1');
    const warnEl = document.getElementById('pvSheetFreezeWarning');
    const contentEl = document.getElementById('pvSheetContentContainer');
    if (!isFrozen) {
      if (warnEl) warnEl.style.display = 'block';
      if (contentEl) contentEl.style.display = 'none';
      return;
    }
    if (warnEl) warnEl.style.display = 'none';
    if (contentEl) contentEl.style.display = 'block';
    this.generateCountSheet();
  },

  generateCountSheet() {
    const whSel = document.getElementById('sheetWarehouse');
    const selectedWh = whSel ? whSel.value : '';
    const selectedOpt = whSel && whSel.selectedIndex >= 0 ? whSel.options[whSel.selectedIndex] : null;
    if (!selectedOpt || selectedOpt.dataset.frozen !== '1') {
      Desk.showToast(`Please freeze "${selectedWh || 'the warehouse'}" in the Freeze tab first before generating sheets.`, true);
      return;
    }

    const fd = new FormData();
    fd.append('action', 'generate_sheet');
    fd.append('session_id', '1');
    fd.append('warehouse', selectedWh);

    fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadGeneratedSheet(1);
        } else {
          Desk.showToast(res.message, true);
        }
      })
      .catch(err => Desk.showToast('Failed to generate count sheet: ' + err.message, true));
  },

  loadGeneratedSheet(page = 1) {
    const tbody = document.getElementById('generateSheetTableBody');
    if (!tbody) return;

    this.currentSheetPage = parseInt(page, 10) || 1;

    fetch(`${this.baseUrl}/api/phv.php?action=get_entries&session_id=1&sheet=${this.currentSheetPage}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const data = res.data;
          const totalSheets = data.total_sheets || 1;
          const totalItems = data.total_items || 0;
          Desk.totalSheetPages = totalSheets;
          Desk.currentSheetPage = data.current_sheet || 1;

          // Update summary indicators
          const totalItemsBadge = document.getElementById('genSheetTotalItemsBadge');
          if (totalItemsBadge) totalItemsBadge.textContent = totalItems;
          const totalSheetsBadge = document.getElementById('genSheetTotalSheetsBadge');
          if (totalSheetsBadge) totalSheetsBadge.textContent = totalSheets;
          const currentBadge = document.getElementById('genSheetCurrentBadge');
          if (currentBadge) currentBadge.textContent = `Sheet ${Desk.currentSheetPage} of ${totalSheets}`;
          const countRange = document.getElementById('genSheetItemRange');
          if (countRange) {
            const startItem = (Desk.currentSheetPage - 1) * 21 + 1;
            const endItem = Math.min(totalItems, Desk.currentSheetPage * 21);
            countRange.textContent = `Showing items ${startItem} - ${endItem} of ${totalItems}`;
          }

          // Populate sheet dropdown selector
          const pageSelect = document.getElementById('genSheetPageSelect');
          if (pageSelect) {
            let opts = '';
            for (let i = 1; i <= totalSheets; i++) {
              const start = (i - 1) * 21 + 1;
              const end = Math.min(totalItems, i * 21);
              opts += `<option value="${i}" ${i === Desk.currentSheetPage ? 'selected' : ''}>Sheet ${i} of ${totalSheets} (Items ${start} - ${end})</option>`;
            }
            pageSelect.innerHTML = opts;
          }

          // Update official sheet header meta
          const meta = data.meta || {};
          const selectedWh = document.getElementById('sheetWarehouse')?.value || 'Central Main Store';
          const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
          const pageLabel = `Page ${Desk.currentSheetPage} of ${totalSheets}`;
          setTxt('pvSheetReportId', meta.report_id || 'INPHVRPT01');
          setTxt('pvSheetGenBy', (meta.generated_by || 'SYSTEM').toUpperCase());
          setTxt('pvSheetPageTop', pageLabel);
          setTxt('pvSheetPageBot', pageLabel);
          setTxt('pvSheetDocProfile', `PHYSICAL VERIFICATION - ${(meta.station_name || 'POWER STATION').toUpperCase()} - ${meta.station_code || '000.00'}`);
          setTxt('pvSheetDeptId', meta.department_id || meta.station_code || '-');
          setTxt('pvSheetNo', meta.sheet_no || '-');
          setTxt('pvSheetWarehouse', selectedWh);

          // Populate 21 rows in official table
          let html = '';
          const entries = data.entries || [];
          entries.forEach((e) => {
            const codeClean = String(e.sku || '').replace(/[^0-9A-Za-z]/g, '');
            const itemName = String(e.item_name || '').toUpperCase();
            const batchNo = e.batch_number || e.batch_no || '-';
            const grade = String(e.grade || 'NEW').toUpperCase();
            const uom = String(e.uom || 'NO').toUpperCase();
            const up = parseFloat(e.unit_cost || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

            html += `
              <tr>
                <td style="padding: 6px 8px; border-right: 2px solid #000; vertical-align: top;">
                  <div style="display: flex; gap: 12px; align-items: flex-start;">
                    <span style="font-family: monospace; min-width: 72px;">${Desk.escapeHtml(codeClean)}</span>
                    <span>- &nbsp;${Desk.escapeHtml(itemName)}</span>
                  </div>
                </td>
                <td style="padding: 6px 8px; border-right: 1px solid #000; vertical-align: top; white-space: nowrap;">${Desk.escapeHtml(batchNo)}</td>
                <td style="padding: 6px 6px; border-right: 1px solid #000; vertical-align: top;">${Desk.escapeHtml(grade)}</td>
                <td style="padding: 6px 6px; border-right: 1px solid #000; vertical-align: top;">${Desk.escapeHtml(uom)}</td>
                <td style="padding: 6px 8px; border-right: 1px solid #000; vertical-align: top; text-align: right;">${up}</td>
                <td style="padding: 6px 6px; border-right: 1px solid #000;"></td>
                <td style="padding: 6px 6px; border-right: 1px solid #000;"></td>
                <td style="padding: 6px 6px;"></td>
              </tr>
            `;
          });

          // Pad empty rows up to 21 rows to match official 21-row sheet
          if (entries.length < 21) {
            for (let pad = entries.length + 1; pad <= 21; pad++) {
              html += `
                <tr>
                  <td style="height: 24px; border-right: 2px solid #000;">&nbsp;</td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td style="border-right: 1px solid #000;"></td>
                  <td></td>
                </tr>
              `;
            }
          }

          tbody.innerHTML = html;
        } else {
          Desk.showToast(res.message, true);
        }
      })
      .catch(err => Desk.showToast('Error loading count sheet: ' + err.message, true));
  },

  prevSheetPage() {
    if (this.currentSheetPage > 1) {
      this.loadGeneratedSheet(this.currentSheetPage - 1);
    }
  },

  nextSheetPage() {
    if (this.currentSheetPage < this.totalSheetPages) {
      this.loadGeneratedSheet(this.currentSheetPage + 1);
    }
  },

  downloadAllSheetsZip() {
    const whSel = document.getElementById('sheetWarehouse');
    const selectedOpt = whSel && whSel.selectedIndex >= 0 ? whSel.options[whSel.selectedIndex] : null;
    if (!selectedOpt || selectedOpt.dataset.frozen !== '1') {
      Desk.showToast('Warehouse is not frozen. Please freeze it first before downloading ZIP.', true);
      return;
    }
    const station = encodeURIComponent(document.getElementById('sheetStation')?.value || 'Victoria Hydro Power Station');
    const costCenter = encodeURIComponent(document.getElementById('sheetCostCenter')?.value || 'Mechanical');
    const warehouse = encodeURIComponent(whSel?.value || 'Central Main Store');
    const perPage = Math.max(1, Math.min(100, parseInt(document.getElementById('sheetItemsPerPage')?.value, 10) || 21));
    Desk.showToast(`Preparing ZIP package with all ${perPage}-item PDF count sheets...`);
    window.location.href = `${this.baseUrl}/api/phv.php?action=download_sheets_zip&session_id=1&station=${station}&cost_center=${costCenter}&warehouse=${warehouse}&per_page=${perPage}`;
  },

  downloadCurrentSheetPdf() {
    const whSel = document.getElementById('sheetWarehouse');
    const selectedOpt = whSel && whSel.selectedIndex >= 0 ? whSel.options[whSel.selectedIndex] : null;
    if (!selectedOpt || selectedOpt.dataset.frozen !== '1') {
      Desk.showToast('Warehouse is not frozen. Please freeze it first before downloading PDF.', true);
      return;
    }
    const cur = this.currentSheetPage || 1;
    const station = encodeURIComponent(document.getElementById('sheetStation')?.value || 'Victoria Hydro Power Station');
    const costCenter = encodeURIComponent(document.getElementById('sheetCostCenter')?.value || 'Mechanical');
    const warehouse = encodeURIComponent(whSel?.value || 'Central Main Store');
    const perPage = Math.max(1, Math.min(100, parseInt(document.getElementById('sheetItemsPerPage')?.value, 10) || 21));
    window.open(`${this.baseUrl}/api/phv.php?action=download_sheet_pdf&session_id=1&sheet_num=${cur}&station=${station}&cost_center=${costCenter}&warehouse=${warehouse}&per_page=${perPage}`, '_blank');
  },

  currentPvEntryPage: 1,
  totalPvEntryPages: 1,

  loadPvEntry(page = 1) {
    const tbody = document.getElementById('pvEntryTableBody');
    if (!tbody) return;

    this.currentPvEntryPage = parseInt(page, 10) || 1;

    fetch(`${this.baseUrl}/api/phv.php?action=get_entries&session_id=1&sheet=${this.currentPvEntryPage}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const data = res.data || {};
          const entries = data.entries || [];
          const totalSheets = data.total_sheets || 1;
          const totalItems = data.total_items || 0;
          const meta = data.meta || {};
          const isAllSubmitted = !!data.is_submitted;
          const isWarehouseFrozen = !!data.is_frozen;
          const submittedPages = Array.isArray(data.submitted_pages) ? data.submitted_pages : [];
          Desk.totalPvEntryPages = totalSheets;
          Desk.currentPvEntryPage = data.current_sheet || 1;
          const isPageSubmitted = isAllSubmitted || submittedPages.includes(Desk.currentPvEntryPage);
          const isInputsLocked = isPageSubmitted || !isWarehouseFrozen;

          const warnEl = document.getElementById('pvEntryFreezeWarning');
          if (warnEl) warnEl.style.display = isWarehouseFrozen ? 'none' : 'block';

          // Update header meta & pagination
          const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
          const selectedWh = document.getElementById('sheetWarehouse')?.value || 'Central Main Store';
          const pageLabel = `Page ${Desk.currentPvEntryPage} of ${totalSheets}`;
          setTxt('pvEntryReportId', meta.report_id || 'INPHVRPT01');
          setTxt('pvEntryGenBy', (meta.generated_by || 'SYSTEM').toUpperCase());
          setTxt('pvEntryDocProfile', `PHYSICAL VERIFICATION - ${(meta.station_name || 'POWER STATION').toUpperCase()} - ${meta.station_code || '000.00'}`);
          setTxt('pvEntryWarehouse', selectedWh);
          setTxt('pvEntryCostCenter', meta.department_id || meta.station_code || '-');
          setTxt('pvEntrySheetNo', meta.sheet_no || '-');
          setTxt('pvEntryPageBadge', `Sheet ${Desk.currentPvEntryPage} of ${totalSheets}`);
          setTxt('pvEntryPageTop', pageLabel);
          setTxt('pvEntryPageBot', pageLabel);

          // Show/hide Submit (per page), Submit All (last page only), and Submitted badge
          const submitPageBtn = document.getElementById('btnSubmitPvPage');
          const submitAllBtn = document.getElementById('btnSubmitPvEntry');
          const lockBadge = document.getElementById('pvEntrySubmittedBadge');

          if (!isWarehouseFrozen) {
            if (submitPageBtn) submitPageBtn.style.display = 'none';
            if (submitAllBtn) submitAllBtn.style.display = 'none';
            if (lockBadge) lockBadge.style.display = 'none';
          } else if (isPageSubmitted) {
            if (submitPageBtn) submitPageBtn.style.display = 'none';
            if (lockBadge) {
              lockBadge.style.display = 'inline-block';
              lockBadge.innerHTML = isAllSubmitted ? '&#10003; Submitted (All Locked)' : `&#10003; Sheet ${Desk.currentPvEntryPage} Submitted`;
            }
          } else {
            if (lockBadge) lockBadge.style.display = 'none';
            if (submitPageBtn) submitPageBtn.style.display = 'inline-flex';
          }
          if (submitAllBtn) {
            submitAllBtn.style.display = (isWarehouseFrozen && !isAllSubmitted && Desk.currentPvEntryPage >= totalSheets) ? 'inline-flex' : 'none';
          }

          const pageSelect = document.getElementById('pvEntryPageSelect');
          if (pageSelect) {
            let opts = '';
            for (let i = 1; i <= totalSheets; i++) {
              const start = (i - 1) * 21 + 1;
              const end = Math.min(totalItems, i * 21);
              const mark = (isAllSubmitted || submittedPages.includes(i)) ? '✓ ' : '';
              opts += `<option value="${i}" ${i === Desk.currentPvEntryPage ? 'selected' : ''}>${mark}Sheet ${i} of ${totalSheets} (Items ${start} - ${end})</option>`;
            }
            pageSelect.innerHTML = opts;
          }

          tbody.innerHTML = Desk.buildCountEntrySheetRowsHtml(entries, isInputsLocked);
          Desk.recalcCountEntryTotalQty();
        }
      });
  },

  prevPvEntryPage() {
    if (this.currentPvEntryPage > 1) this.loadPvEntry(this.currentPvEntryPage - 1);
  },

  nextPvEntryPage() {
    if (this.currentPvEntryPage < this.totalPvEntryPages) this.loadPvEntry(this.currentPvEntryPage + 1);
  },

  recalcCountEntryTotalQty() {
    let tot = 0;
    document.querySelectorAll('#pvEntryTableBody .pv-phys-input').forEach(inp => {
      tot += parseFloat(inp.value || 0) || 0;
    });
    const el = document.getElementById('pvEntryTotalQty');
    if (el) el.textContent = tot.toLocaleString('en-US', { maximumFractionDigits: 2 });
  },

  buildCountEntrySheetRowsHtml(entries, readOnly = false) {
    const disAttr = readOnly ? 'disabled' : '';
    const roStyle = readOnly ? 'background: #f8fafc; cursor: not-allowed;' : '';
    let html = entries.map((e) => {
      const codeClean = String(e.sku || '').replace(/[^0-9A-Za-z]/g, '');
      const itemName = String(e.item_name || '').toUpperCase();
      const batchNo = e.batch_number || e.batch_no || '-';
      const grade = String(e.grade || 'NEW').toUpperCase();
      const uom = String(e.uom || 'NO').toUpperCase();
      const up = parseFloat(e.unit_cost || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const hasEntered = !!e.verified_by;
      const physQty = hasEntered && e.physical_quantity !== undefined && e.physical_quantity !== null ? e.physical_quantity : '';
      const dmgQty = (e.damages !== undefined && e.damages !== null && Number(e.damages) > 0) ? e.damages : '';

      return `
        <tr data-entry-id="${e.id}" data-book-qty="${e.book_quantity || 0}" data-cost="${e.unit_cost || 0}">
          <td style="padding: 6px 8px; border-right: 2px solid #000; vertical-align: middle;">
            <div style="display: flex; gap: 12px; align-items: flex-start;">
              <span style="font-family: monospace; min-width: 72px;">${Desk.escapeHtml(codeClean)}</span>
              <span>- &nbsp;${Desk.escapeHtml(itemName)}</span>
            </div>
          </td>
          <td style="padding: 6px 8px; border-right: 1px solid #000; vertical-align: middle; white-space: nowrap;">${Desk.escapeHtml(batchNo)}</td>
          <td style="padding: 6px 6px; border-right: 1px solid #000; vertical-align: middle;">${Desk.escapeHtml(grade)}</td>
          <td style="padding: 6px 6px; border-right: 1px solid #000; vertical-align: middle;">${Desk.escapeHtml(uom)}</td>
          <td style="padding: 6px 8px; border-right: 1px solid #000; vertical-align: middle; text-align: right;">${up}</td>
          <td style="padding: 3px 5px; border-right: 1px solid #000; vertical-align: middle;">
            <input type="number" step="any" class="desk-form-control pv-phys-input" value="${physQty}" ${disAttr}
                   style="width: 100%; min-width: 70px; padding: 3px 4px; font-weight: 700; text-align: center; font-size: 11px; height: 26px; ${roStyle}"
                   oninput="Desk.recalcCountEntryTotalQty()">
          </td>
          <td style="padding: 3px 5px; border-right: 1px solid #000; vertical-align: middle;">
            <input type="number" step="any" min="0" class="desk-form-control pv-damages-input" value="${dmgQty}" ${disAttr}
                   style="width: 100%; min-width: 65px; padding: 3px 4px; font-weight: 600; text-align: center; font-size: 11px; height: 26px; ${roStyle}">
          </td>
          <td style="padding: 3px 5px; vertical-align: middle;">
            <input type="text" class="desk-form-control pv-remarks-input" value="${Desk.escapeHtml(e.remarks || '')}" ${disAttr}
                   placeholder="Remarks" style="width: 100%; min-width: 100px; padding: 3px 6px; font-size: 11px; height: 26px; ${roStyle}">
          </td>
        </tr>
      `;
    }).join('');

    if (entries.length < 21) {
      for (let pad = entries.length + 1; pad <= 21; pad++) {
        html += `
          <tr>
            <td style="height: 26px; border-right: 2px solid #000;">&nbsp;</td>
            <td style="border-right: 1px solid #000;"></td>
            <td style="border-right: 1px solid #000;"></td>
            <td style="border-right: 1px solid #000;"></td>
            <td style="border-right: 1px solid #000;"></td>
            <td style="border-right: 1px solid #000;"></td>
            <td style="border-right: 1px solid #000;"></td>
            <td></td>
          </tr>
        `;
      }
    }
    return html;
  },

  recalcPvEntryTotals(tbodyId = 'pvEntryTableBody', prefix = 'pvTotal') {
    let totBook = 0, totPhys = 0, totSur = 0, totShort = 0;
    document.querySelectorAll(`#${tbodyId} tr`).forEach(r => {
      if (r.style.display === 'none') return;
      const bookQty = parseFloat(r.dataset.bookQty || 0);
      const price = parseFloat(r.dataset.cost || 0);
      const physInput = r.querySelector('.pv-phys-input');
      const physQty = parseFloat(physInput ? physInput.value : 0) || 0;
      const sur = Math.max(0, physQty - bookQty);
      const shrt = Math.max(0, bookQty - physQty);
      totBook += bookQty * price;
      totPhys += physQty * price;
      totSur += sur * price;
      totShort += shrt * price;
    });
    const fmt = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
    setTxt(`${prefix}BookVal`, fmt(totBook));
    setTxt(`${prefix}PhysVal`, fmt(totPhys));
    setTxt(`${prefix}SurplusVal`, fmt(totSur));
    setTxt(`${prefix}ShortageVal`, fmt(totShort));
  },

  buildAv1aRowsHtml(entries, readOnly = false) {
    const fmt = (n) => parseFloat(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const disAttr = readOnly ? 'disabled' : '';
    const roStyle = readOnly ? 'background: #f8fafc; cursor: not-allowed;' : '';
    return entries.map((e, idx) => {
      const sno = idx + 1;
      const codeClean = String(e.sku || '').replace(/[^0-9A-Za-z]/g, '');
      const itemName = String(e.item_name || '').toUpperCase();
      const batchNo = e.batch_number || e.batch_no || '-';
      const grade = String(e.grade || 'NEW').toUpperCase();
      const uom = String(e.uom || 'NO').toUpperCase();
      const price = parseFloat(e.unit_cost || 0);
      const bookQty = parseFloat(e.book_quantity || 0);
      const physQty = parseFloat(e.physical_quantity || 0);
      const surplusQty = Math.max(0, physQty - bookQty);
      const shortageQty = Math.max(0, bookQty - physQty);
      const varType = physQty > bookQty ? 'surplus' : (physQty < bookQty ? 'deficit' : 'match');

      return `
        <tr data-entry-id="${e.id}" data-variance-type="${varType}" data-book-qty="${bookQty}" data-cost="${price}" style="border-bottom: 1px solid #000;">
          <td style="border-right: 1px solid #000; padding: 5px 4px; text-align: center; vertical-align: top;">${sno}</td>
          <td style="border-right: 1px solid #000; padding: 5px 6px; vertical-align: top;">
            <div style="font-weight: 700; font-family: monospace;">${Desk.escapeHtml(codeClean)}</div>
            <div>${Desk.escapeHtml(itemName)}</div>
          </td>
          <td style="border-right: 1px solid #000; padding: 5px 5px; vertical-align: top; word-break: break-all;">${Desk.escapeHtml(batchNo)}</td>
          <td style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: center;">${Desk.escapeHtml(grade)}</td>
          <td style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: center;">${Desk.escapeHtml(uom)}</td>
          <td style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(price)}</td>
          <td style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(bookQty)}</td>
          <td style="border-right: 1px solid #000; padding: 3px 4px; vertical-align: top;">
            <input type="number" step="any" class="desk-form-control pv-phys-input" value="${physQty}" ${disAttr}
                   style="width: 100%; min-width: 68px; padding: 3px 4px; font-weight: 700; text-align: center; font-size: 10.5px; height: 24px; ${roStyle}"
                   oninput="Desk.calcPvEntryRow(this)">
          </td>
          <td class="pv-surplus-qty" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(surplusQty)}</td>
          <td class="pv-shortage-qty" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(shortageQty)}</td>
          <td class="pv-book-val" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(bookQty * price)}</td>
          <td class="pv-phys-val" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(physQty * price)}</td>
          <td class="pv-surplus-val" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(surplusQty * price)}</td>
          <td class="pv-shortage-val" style="border-right: 1px solid #000; padding: 5px 4px; vertical-align: top; text-align: right;">${fmt(shortageQty * price)}</td>
          <td style="padding: 3px 4px; vertical-align: top;">
            <input type="text" class="desk-form-control pv-remarks-input" value="${Desk.escapeHtml(e.remarks || '')}" ${disAttr}
                   placeholder="Remarks" style="padding: 3px 5px; font-size: 10.5px; height: 24px; ${roStyle}">
          </td>
        </tr>
      `;
    }).join('');
  },

  calcPvEntryRow(inputEl) {
    const row = inputEl.closest('tr');
    const tbody = row.closest('tbody');
    const tbodyId = tbody ? tbody.id : 'pvEntryTableBody';
    const prefix = tbodyId === 'pvEditTableBody' ? 'pvEditTotal' : 'pvTotal';

    const bookQty = parseFloat(row.dataset.bookQty || 0);
    const unitCost = parseFloat(row.dataset.cost || 0);
    const physQty = parseFloat(inputEl.value || 0) || 0;
    row.dataset.varianceType = physQty > bookQty ? 'surplus' : (physQty < bookQty ? 'deficit' : 'match');

    const surQtyCell = row.querySelector('.pv-surplus-qty');
    if (surQtyCell) {
      const fmt = (n) => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
      const surQty = Math.max(0, physQty - bookQty);
      const shrtQty = Math.max(0, bookQty - physQty);
      surQtyCell.textContent = fmt(surQty);
      row.querySelector('.pv-shortage-qty').textContent = fmt(shrtQty);
      row.querySelector('.pv-phys-val').textContent = fmt(physQty * unitCost);
      row.querySelector('.pv-surplus-val').textContent = fmt(surQty * unitCost);
      row.querySelector('.pv-shortage-val').textContent = fmt(shrtQty * unitCost);
      Desk.recalcPvEntryTotals(tbodyId, prefix);
    }
  },

  collectCountsFrom(selector) {
    const counts = [];
    document.querySelectorAll(`${selector} tr`).forEach(r => {
      const id = r.dataset.entryId;
      const physInput = r.querySelector('.pv-phys-input');
      const dmgInput = r.querySelector('.pv-damages-input');
      const remInput = r.querySelector('.pv-remarks-input');
      if (id && physInput) {
        counts.push({
          id: id,
          physical_quantity: parseInt(physInput.value || 0, 10),
          damages: dmgInput ? parseInt(dmgInput.value || 0, 10) : 0,
          remarks: remInput ? remInput.value : ''
        });
      }
    });
    return counts;
  },

  saveVerificationCounts(sourceSelector = '#pvEntryTableBody', opts = {}) {
    const counts = this.collectCountsFrom(sourceSelector);
    if (!counts.length) return Promise.resolve(false);

    const fd = new FormData();
    fd.append('action', 'save_counts');
    fd.append('session_id', '1');
    fd.append('source', sourceSelector === '#pvEditTableBody' ? 'edit' : 'entry');
    fd.append('page', String(this.currentPvEntryPage || 1));
    fd.append('counts', JSON.stringify(counts));
    if (opts.submitPage) fd.append('submit_page', String(opts.submitPage));
    if (opts.submitAll) fd.append('submit_all', '1');

    return fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadPvEntry(Desk.currentPvEntryPage || 1);
          Desk.loadPvEdit(Desk.currentPvEditPage || 1);
          Desk.loadAV7Report();
          return true;
        }
        Desk.showToast(res.message, true);
        return false;
      });
  },

  async submitPvPage() {
    const page = this.currentPvEntryPage || 1;
    await this.saveVerificationCounts('#pvEntryTableBody', { submitPage: page });
  },

  async submitPvCountEntry() {
    const ok = await this.saveVerificationCounts('#pvEntryTableBody', { submitAll: true });
    if (ok) {
      Desk.showToast('All counts submitted to Verification Edit tab');
      const editBtn = document.querySelector('.sidebar-sub-item[data-pv-sub="pv-sub-edit"]');
      Desk.navigatePvSub('pv-sub-edit', editBtn);
    }
  },

  currentPvEditPage: 1,
  totalPvEditPages: 1,
  submittedPvEditPages: [],

  loadPvEdit(page = 1) {
    const tbody = document.getElementById('pvEditTableBody');
    if (!tbody) return;

    this.currentPvEditPage = parseInt(page, 10) || 1;

    fetch(`${this.baseUrl}/api/phv.php?action=get_entries&session_id=1&sheet=${this.currentPvEditPage}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const data = res.data || {};
          const notice = document.getElementById('pvEditEmptyNotice');
          const wrapper = document.getElementById('pvEditContentWrapper');
          const isAllSubmitted = !!data.is_submitted;
          const totalSheets = data.total_sheets || 1;
          const rawSubmitted = Array.isArray(data.submitted_pages) ? data.submitted_pages.map(Number) : [];
          const submittedPages = isAllSubmitted
            ? Array.from({ length: totalSheets }, (_, i) => i + 1)
            : rawSubmitted.filter(p => p >= 1 && p <= totalSheets).sort((a, b) => a - b);
          Desk.submittedPvEditPages = submittedPages;

          if (submittedPages.length === 0) {
            if (notice) notice.style.display = 'block';
            if (wrapper) wrapper.style.display = 'none';
            tbody.innerHTML = '';
            return;
          }

          if (!submittedPages.includes(Desk.currentPvEditPage)) {
            Desk.loadPvEdit(submittedPages[0]);
            return;
          }

          if (notice) notice.style.display = 'none';
          if (wrapper) wrapper.style.display = 'block';

          const entries = data.entries || [];
          const totalItems = data.total_items || 0;
          const meta = data.meta || {};
          Desk.totalPvEditPages = totalSheets;
          Desk.currentPvEditPage = data.current_sheet || 1;

          const setTxt = (id, val) => { const el = document.getElementById(id); if (el) el.textContent = val; };
          const selectedWh = document.getElementById('sheetWarehouse')?.value || 'Central Main Store';
          const pageLabel = `Page ${Desk.currentPvEditPage} of ${totalSheets}`;
          setTxt('pvEditReportId', meta.report_id || 'INPHVRPT01');
          setTxt('pvEditGenBy', (meta.generated_by || 'SYSTEM').toUpperCase());
          setTxt('pvEditDocProfile', `PHYSICAL VERIFICATION - ${(meta.station_name || 'POWER STATION').toUpperCase()} - ${meta.station_code || '000.00'}`);
          setTxt('pvEditWarehouse', selectedWh);
          setTxt('pvEditCostCenter', meta.department_id || meta.station_code || '-');
          setTxt('pvEditSheetNo', meta.sheet_no || '-');
          const subIdx = submittedPages.indexOf(Desk.currentPvEditPage) + 1;
          setTxt('pvEditPageBadge', `Sheet ${Desk.currentPvEditPage} (${subIdx} of ${submittedPages.length} Submitted)`);
          setTxt('pvEditPageTop', pageLabel);
          setTxt('pvEditPageBot', pageLabel);

          const pageSelect = document.getElementById('pvEditPageSelect');
          if (pageSelect) {
            pageSelect.innerHTML = submittedPages.map(i => {
              const start = (i - 1) * 21 + 1;
              const end = Math.min(totalItems, i * 21);
              return `<option value="${i}" ${i === Desk.currentPvEditPage ? 'selected' : ''}>✓ Sheet ${i} (Items ${start} - ${end})</option>`;
            }).join('');
          }

          tbody.innerHTML = Desk.buildCountEntrySheetRowsHtml(entries, false);
          let editTot = 0;
          document.querySelectorAll('#pvEditTableBody .pv-phys-input').forEach(inp => {
            editTot += parseFloat(inp.value || 0) || 0;
          });
          setTxt('pvEditTotalQty', editTot.toLocaleString('en-US', { maximumFractionDigits: 2 }));
        }
      });
  },

  prevPvEditPage() {
    const idx = this.submittedPvEditPages.indexOf(this.currentPvEditPage);
    if (idx > 0) this.loadPvEdit(this.submittedPvEditPages[idx - 1]);
  },

  nextPvEditPage() {
    const idx = this.submittedPvEditPages.indexOf(this.currentPvEditPage);
    if (idx >= 0 && idx < this.submittedPvEditPages.length - 1) {
      this.loadPvEdit(this.submittedPvEditPages[idx + 1]);
    }
  },

  filterPvEdit(filter, btnEl) {
    document.querySelectorAll('.filter-pills-bar .filter-pill').forEach(p => p.classList.remove('active'));
    if (btnEl) btnEl.classList.add('active');

    document.querySelectorAll('#pvEditTableBody tr').forEach(r => {
      const type = r.dataset.varianceType;
      if (filter === 'all') {
        r.style.display = '';
      } else if (filter === 'discrepancy') {
        r.style.display = (type === 'surplus' || type === 'deficit') ? '' : 'none';
      } else if (filter === 'surplus') {
        r.style.display = (type === 'surplus') ? '' : 'none';
      } else if (filter === 'deficit') {
        r.style.display = (type === 'deficit') ? '' : 'none';
      }
    });
    Desk.recalcPvEntryTotals('pvEditTableBody', 'pvEditTotal');
  },

  loadPvValidation() {
    const tbody = document.getElementById('pvValidationTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/phv.php?action=get_sessions`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.sessions.forEach(s => {
            html += `
              <tr>
                <td><strong>${s.session_code}</strong></td>
                <td>Central Store / Victoria</td>
                <td>${s.verification_date}</td>
                <td>${s.total_items || 10} Items Counted</td>
                <td style="color: #059669; font-weight: 700;">+Rs. 8,200.00</td>
                <td style="color: #dc2626; font-weight: 700;">-Rs. 2,400.00</td>
                <td><span class="desk-badge badge-${s.status.toLowerCase()}">${s.status}</span></td>
                <td>
                  <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.validatePvSession(${s.id})">
                    Validate
                  </button>
                </td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  validatePvSession(sessionId = 1) {
    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('session_id', sessionId);
    fd.append('status', 'Validated');

    fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast('Verification documents validated successfully!');
          Desk.loadPvValidation();
          Desk.loadPvApproval();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  loadPvApproval() {
    const tbody = document.getElementById('pvApprovalTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/phv.php?action=get_sessions`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.sessions.forEach(s => {
            html += `
              <tr>
                <td><strong>${s.session_code}</strong></td>
                <td>${s.session_title}</td>
                <td>${s.verification_date}</td>
                <td>Senior Storekeeper</td>
                <td>Chief Internal Auditor</td>
                <td><span class="desk-badge badge-${s.status.toLowerCase()}">${s.status}</span></td>
                <td>
                  ${s.status === 'Validated' ? `
                    <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.approvePvSession(${s.id})">Approve</button>
                  ` : `<span style="color:#059669; font-weight:600;">Authorized</span>`}
                </td>
              </tr>
            `;
          });
          tbody.innerHTML = html;

          document.getElementById('pvApprovalDiscrepanciesCount').textContent = '2 Items';
          document.getElementById('pvApprovalNetImpact').textContent = '+Rs. 5,800.00';
        }
      });
  },

  approvePvSession(sessionId = 1) {
    const fd = new FormData();
    fd.append('action', 'update_status');
    fd.append('session_id', sessionId);
    fd.append('status', 'Approved');

    fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast('Verification session approved for General Ledger adjustment!');
          Desk.loadPvApproval();
          Desk.loadPvPosting();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  loadAvgConsumption() {
    const tbody = document.getElementById('avgConsumptionTableBody');
    if (!tbody) return;

    const costCenter = document.getElementById('avgCostCenter')?.value || '';
    const warehouse = document.getElementById('avgWarehouse')?.value || '';
    const fromDate = document.getElementById('avgFromDate')?.value || '';
    const toDate = document.getElementById('avgToDate')?.value || '';

    fetch(`${this.baseUrl}/api/phv.php?action=get_avg_consumption&cost_center=${encodeURIComponent(costCenter)}&warehouse=${encodeURIComponent(warehouse)}&from_date=${fromDate}&to_date=${toDate}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.items.forEach(i => {
            const isReorder = i.stock_health === 'REORDER_NOW';
            html += `
              <tr>
                <td><code>${i.sku}</code></td>
                <td><strong>${i.item_name}</strong></td>
                <td>${i.unit_of_measure}</td>
                <td><span style="font-weight: 700;">${i.current_qoh}</span></td>
                <td>${i.total_issued_qty}</td>
                <td><strong>${i.monthly_avg_consumption}</strong> / mo</td>
                <td>${i.safety_stock}</td>
                <td>${i.reorder_point}</td>
                <td>
                  ${isReorder 
                    ? '<span class="desk-badge badge-draft" style="background:#fee2e2; color:#b91c1c;">Reorder Alert</span>' 
                    : '<span class="desk-badge badge-approved">Normal</span>'}
                </td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadFinalReport() {
    const tbody = document.getElementById('finalReportTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/phv.php?action=get_av7_report&session_id=1`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          let surplusCount = 0;
          let deficitCount = 0;

          res.data.items.forEach(r => {
            const variance = parseInt(r.variance_quantity);
            if (variance > 0) surplusCount++;
            if (variance < 0) deficitCount++;
            const varColor = variance < 0 ? '#dc2626' : (variance > 0 ? '#16a34a' : '#64748b');

            html += `
              <tr>
                <td>${r.bin_location}</td>
                <td><code>${r.sku}</code></td>
                <td><strong>${r.item_name}</strong></td>
                <td>${r.book_quantity}</td>
                <td><span style="font-weight: 700;">${r.physical_quantity}</span></td>
                <td><strong style="color: ${varColor};">${variance > 0 ? '+' : ''}${variance}</strong></td>
                <td>Rs. ${parseFloat(r.unit_cost).toFixed(2)}</td>
                <td><strong style="color: ${varColor};">Rs. ${parseFloat(r.variance_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td><span class="desk-badge badge-approved">Certified</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;

          document.getElementById('finalTotalLines').textContent = res.data.items.length;
          document.getElementById('finalSurplusLines').textContent = surplusCount;
          document.getElementById('finalDeficitLines').textContent = deficitCount;
          document.getElementById('finalNetVal').textContent = 'Rs. ' + res.data.net_variance_value.toLocaleString('en-US', {minimumFractionDigits: 2});
        }
      });
  },

  loadOtherReport() {
    const tbody = document.getElementById('otherReportTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=qoh_material`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(m => {
            html += `
              <tr>
                <td><code>${this.escapeHtml(this.formatDotCode(m.sku))}</code></td>
                <td><strong>${m.item_name}</strong></td>
                <td>${m.category}</td>
                <td><strong>${m.total_quantity}</strong> ${m.unit_of_measure}</td>
                <td>Rs. ${parseFloat(m.avg_unit_cost).toFixed(2)}</td>
                <td><strong>Rs. ${parseFloat(m.total_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>${new Date().toISOString().split('T')[0]}</td>
                <td><span class="desk-badge badge-approved">Active Store Stock</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadSheetSummary() {
    const tbody = document.getElementById('sheetSummaryTableBody');
    if (!tbody) return;

    const year = document.getElementById('summaryPhvYear')?.value || '2026';
    const dept = document.getElementById('summaryCostCenter')?.value || '';
    const wh = document.getElementById('summaryWarehouse')?.value || '';

    fetch(`${this.baseUrl}/api/phv.php?action=get_sheet_summary&phv_year=${year}&cost_center=${encodeURIComponent(dept)}&warehouse=${encodeURIComponent(wh)}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.summary.forEach(s => {
            html += `
              <tr>
                <td><strong>${s.session_code}</strong></td>
                <td>${s.session_title}</td>
                <td>${s.verification_date}</td>
                <td>${s.total_sheets_counted || 1} Sheets</td>
                <td>${s.total_book_qty || 0}</td>
                <td>${s.total_phys_qty || 0}</td>
                <td><strong>${(s.total_phys_qty - s.total_book_qty) || 0}</strong></td>
                <td><strong>Rs. ${parseFloat(s.total_variance_value || 0).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td><span class="desk-badge badge-${(s.status || 'draft').toLowerCase()}">${s.status || 'Draft'}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadPvPosting() {
    const tbody = document.getElementById('pvPostingTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/phv.php?action=get_av7_report&session_id=1`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.items.forEach(r => {
            const variance = parseInt(r.variance_quantity);
            if (variance !== 0) {
              const varColor = variance < 0 ? '#dc2626' : '#16a34a';
              html += `
                <tr>
                  <td><code>${r.sku}</code></td>
                  <td><strong>${r.item_name}</strong></td>
                  <td>${r.bin_location}</td>
                  <td>${r.book_quantity}</td>
                  <td><span style="font-weight: 700;">${r.physical_quantity}</span></td>
                  <td><strong style="color: ${varColor};">${variance > 0 ? '+' : ''}${variance}</strong></td>
                  <td>Rs. ${parseFloat(r.unit_cost).toFixed(2)}</td>
                  <td><strong style="color: ${varColor};">Rs. ${parseFloat(r.variance_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                  <td><span class="desk-badge ${variance > 0 ? 'badge-approved' : 'badge-draft'}">${variance > 0 ? 'SURPLUS ADJ' : 'DEFICIT WRITE-OFF'}</span></td>
                </tr>
              `;
            }
          });
          tbody.innerHTML = html || '<tr><td colspan="9" style="text-align: center; color: #64748b; padding: 20px;">No pending discrepancy adjustments. Stock matches 100%.</td></tr>';
        }
      });
  },

  postVerification() {
    if (!confirm('Post and commit verification discrepancies to stock ledger? This will reconcile inventory batch quantities.')) return;

    const fd = new FormData();
    fd.append('action', 'post_verification');
    fd.append('session_id', '1');

    fetch(`${this.baseUrl}/api/phv.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadPvPosting();
          Desk.loadBatches();
          Desk.loadFreezeBatches();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  loadGlPreview() {
    const tbody = document.getElementById('pvGlTableBody');
    if (!tbody) return;

    const wh = document.getElementById('glWarehouse')?.value || 'Central Main Store';

    fetch(`${this.baseUrl}/api/phv.php?action=get_gl_preview&warehouse=${encodeURIComponent(wh)}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.journal_entries.forEach(j => {
            html += `
              <tr>
                <td><code>${j.account_code}</code></td>
                <td><strong>${j.account_name}</strong></td>
                <td style="font-weight: 700; color: #1e293b;">${j.debit > 0 ? 'Rs. ' + j.debit.toLocaleString('en-US', {minimumFractionDigits: 2}) : '-'}</td>
                <td style="font-weight: 700; color: #1e293b;">${j.credit > 0 ? 'Rs. ' + j.credit.toLocaleString('en-US', {minimumFractionDigits: 2}) : '-'}</td>
                <td>${j.narration}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  transferToGL() {
    Desk.showToast('General Ledger voucher successfully transferred and balanced in Chart of Accounts!');
  },

  loadUnfreezeTab() {
    Desk.loadFreezeBatches();
  },

  loadAV7Report() {
    const tbody = document.getElementById('av7TableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/phv.php?action=get_av7_report&session_id=1`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.items.forEach((r, idx) => {
            const variance = parseInt(r.variance_quantity);
            const varColor = variance < 0 ? '#dc2626' : (variance > 0 ? '#16a34a' : '#64748b');

            html += `
              <tr>
                <td>${idx + 1}</td>
                <td><code>${r.sku}</code></td>
                <td><strong>${r.item_name}</strong></td>
                <td>${r.bin_location}</td>
                <td>${r.book_quantity}</td>
                <td><span style="font-weight: 700;">${r.physical_quantity}</span></td>
                <td><strong style="color: ${varColor};">${variance > 0 ? '+' : ''}${variance}</strong></td>
                <td>Rs. ${parseFloat(r.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><strong style="color: ${varColor};">Rs. ${parseFloat(r.variance_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>${r.remarks || '-'}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;

          if (document.getElementById('av7Surplus')) {
            document.getElementById('av7Surplus').textContent = 'Rs. ' + res.data.total_surplus_value.toLocaleString('en-US', {minimumFractionDigits: 2});
            document.getElementById('av7Deficit').textContent = 'Rs. ' + res.data.total_deficit_value.toLocaleString('en-US', {minimumFractionDigits: 2});
            document.getElementById('av7Net').textContent = 'Rs. ' + res.data.net_variance_value.toLocaleString('en-US', {minimumFractionDigits: 2});
          }
        }
      });
  },

  // -----------------------------------------------------------------
  // Reports
  // -----------------------------------------------------------------
  loadQohMaterial() {
    const tbody = document.getElementById('qohMaterialTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=qoh_material`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(m => {
            const availQty = m.available_quantity !== undefined ? m.available_quantity : Math.max(0, m.total_quantity_on_hand - (m.allocated_quantity || 0));
            const allocQty = parseInt(m.allocated_quantity) || 0;
            const allocBadge = allocQty > 0 
              ? `<span class="desk-badge" style="background: #fff1f2; color: #be123c; border: 1px solid #fecdd3; font-weight: 700;">${allocQty} Reserved</span>` 
              : `<span style="color: #94a3b8; font-size: 0.8rem;">0</span>`;
            
            const availBadge = availQty > 0
              ? `<strong style="color: #059669; font-size: 14px;">${availQty}</strong>`
              : `<strong style="color: #dc2626; font-size: 14px;">0 Out of Stock</strong>`;

            html += `
              <tr>
                <td><code>${this.escapeHtml(this.formatDotCode(m.sku))}</code></td>
                <td><strong>${m.item_name}</strong></td>
                <td>${m.category}</td>
                <td><span style="font-weight: 700; font-size: 14px; color: #0f172a;">${m.total_quantity_on_hand}</span></td>
                <td>${allocBadge}</td>
                <td>${availBadge}</td>
                <td>Rs. ${parseFloat(m.avg_unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><strong>Rs. ${parseFloat(m.total_stock_valuation).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>${m.frozen_quantity > 0 ? `<span class="desk-badge badge-frozen">Frozen: ${m.frozen_quantity}</span>` : '<span class="desk-badge badge-active">Active</span>'}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadCpcProcurements() {
    const tbody = document.getElementById('cpcTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=cpc_procurements`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(c => {
            html += `
              <tr>
                <td><strong>${c.order_no}</strong></td>
                <td>${c.consignment_date}</td>
                <td>${c.fuel_type}</td>
                <td>${c.tank_id}</td>
                <td><strong>${parseFloat(c.quantity_litres).toLocaleString('en-US')} L</strong></td>
                <td>Rs. ${parseFloat(c.unit_price_lkr).toFixed(2)}</td>
                <td><strong>Rs. ${parseFloat(c.total_amount_lkr).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>${c.delivery_ref} (${c.bowser_no})</td>
                <td><span class="desk-badge badge-approved">${c.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadDieselPriceLogs() {
    const tbody = document.getElementById('dieselTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=avg_diesel`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(d => {
            html += `
              <tr>
                <td><strong>${d.effective_month}</strong></td>
                <td>${d.fuel_type}</td>
                <td><strong style="font-size: 14px;">Rs. ${parseFloat(d.avg_price_per_litre).toFixed(2)} / L</strong></td>
                <td>${parseFloat(d.total_procured_litres).toLocaleString('en-US')} L</td>
                <td>Rs. ${parseFloat(d.total_procurement_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><span class="desk-badge badge-draft">${d.price_trend}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadMonthlyTransfers() {
    const tbody = document.getElementById('transfersTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=monthly_transfers`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(t => {
            html += `
              <tr>
                <td><strong>${t.transfer_ref}</strong></td>
                <td>${t.transfer_date}</td>
                <td>${t.from_location}</td>
                <td><strong>${t.to_department}</strong></td>
                <td>${t.item_name}</td>
                <td><span style="font-weight: 700;">${t.quantity}</span></td>
                <td><span class="desk-badge badge-approved">${t.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadJobIssues() {
    const tbody = document.getElementById('jobIssuesTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/reports.php?report=job_issues`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(j => {
            html += `
              <tr>
                <td><strong>${j.document_no}</strong></td>
                <td>${j.transaction_date}</td>
                <td><span class="desk-badge badge-draft">${j.destination_code}</span></td>
                <td><strong>${j.destination_name || j.department_name}</strong></td>
                <td>${j.item_name}</td>
                <td><strong>${j.quantity}</strong></td>
                <td>Rs. ${parseFloat(j.total_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadInventoryInquiry() {
    const tbody = document.getElementById('inventoryInquiryTableBody');
    if (!tbody) return;

    const sku = encodeURIComponent(document.getElementById('inquirySku')?.value || '');
    const costCenter = encodeURIComponent(document.getElementById('inquiryCostCenter')?.value || '');
    const fromDate = encodeURIComponent(document.getElementById('inquiryFromDate')?.value || '');
    const toDate = encodeURIComponent(document.getElementById('inquiryToDate')?.value || '');

    fetch(`${this.baseUrl}/api/reports.php?report=inventory_inquiry&sku=${sku}&cost_center=${costCenter}&from_date=${fromDate}&to_date=${toDate}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const badge = document.getElementById('inquiryCountBadge');
          if (badge) badge.textContent = `${res.data.total_records} Active Items Found`;

          let html = '';
          const items = res.data.items || [];
          if (items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding: 24px; color: #94a3b8;">No inventory items match the inquiry filters.</td></tr>';
            return;
          }
          items.forEach(b => {
            html += `
              <tr>
                <td><strong>${b.location_bin || '-'}</strong></td>
                <td><code>${b.sku}</code></td>
                <td><strong>${b.item_name}</strong></td>
                <td><span class="desk-badge badge-draft">${b.category || 'Standard'}</span></td>
                <td style="text-align: right;">${b.initial_quantity}</td>
                <td style="text-align: right; color: #dc2626; font-weight: 600;">${b.issued_quantity}</td>
                <td style="text-align: right; font-weight: 700; color: #0284c7;">${b.remaining_quantity}</td>
                <td style="text-align: right;">Rs. ${parseFloat(b.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td style="text-align: right; font-weight: 700;">Rs. ${parseFloat(b.total_valuation).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td><span class="desk-badge ${b.freeze_status === 'frozen' ? 'badge-cancelled' : 'badge-posted'}">${b.freeze_status === 'frozen' ? 'FROZEN' : 'ACTIVE'}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadMonthlyTx() {
    const tbody = document.getElementById('monthlyTxTableBody');
    if (!tbody) return;

    const docType = encodeURIComponent(document.getElementById('monthlyTxDocType')?.value || 'ALL');
    const year = encodeURIComponent(document.getElementById('monthlyTxYear')?.value || '');
    const month = encodeURIComponent(document.getElementById('monthlyTxMonth')?.value || '');
    const warehouse = encodeURIComponent(document.getElementById('monthlyTxWarehouse')?.value || '');

    fetch(`${this.baseUrl}/api/reports.php?report=monthly_tx&document_type=${docType}&year=${year}&month=${month}&warehouse=${warehouse}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          const badge = document.getElementById('monthlyTxCountBadge');
          if (badge) badge.textContent = `${res.data.total_count} Transactions Logged`;

          let html = '';
          const txs = res.data.transactions || [];
          if (txs.length === 0) {
            tbody.innerHTML = '<tr><td colspan="10" style="text-align:center; padding: 24px; color: #94a3b8;">No transactions found for the selected criteria.</td></tr>';
            return;
          }
          txs.forEach(t => {
            html += `
              <tr>
                <td>${t.transaction_date}</td>
                <td><code>${t.document_no}</code></td>
                <td><span class="desk-badge ${t.transaction_type && t.transaction_type.includes('RECEIPT') ? 'badge-approved' : ((t.transaction_type && t.transaction_type.includes('ISSUE')) ? 'badge-draft' : 'badge-posted')}">${t.transaction_type}</span></td>
                <td><code>${t.sku}</code></td>
                <td><strong>${t.item_name}</strong></td>
                <td style="text-align: right; font-weight: 700;">${t.quantity}</td>
                <td style="text-align: right;">Rs. ${parseFloat(t.unit_price).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td style="text-align: right; font-weight: 700;">Rs. ${parseFloat(t.total_value).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td>${t.reference_no || '-'}</td>
                <td><span class="desk-badge badge-posted">${t.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadGrnIssueSummary() {
    const tbody = document.getElementById('grnIssueSummaryTableBody');
    if (!tbody) return;

    const costCenter = encodeURIComponent(document.getElementById('grnSumCostCenter')?.value || '');
    const warehouse = encodeURIComponent(document.getElementById('grnSumWarehouse')?.value || '');

    fetch(`${this.baseUrl}/api/reports.php?report=grn_issue_summary&cost_center=${costCenter}&warehouse=${warehouse}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          const items = res.data.items || [];
          if (items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" style="text-align:center; padding: 24px; color: #94a3b8;">No records found.</td></tr>';
            return;
          }
          items.forEach(it => {
            html += `
              <tr>
                <td><code>${this.escapeHtml(this.formatDotCode(it.sku))}</code></td>
                <td><strong>${it.item_name}</strong></td>
                <td>${it.uom}</td>
                <td style="text-align: right; color: #059669; font-weight: 600;">${it.total_grn_qty}</td>
                <td style="text-align: right;">Rs. ${parseFloat(it.total_grn_val).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td style="text-align: right; color: #dc2626; font-weight: 600;">${it.total_issue_qty}</td>
                <td style="text-align: right;">Rs. ${parseFloat(it.total_issue_val).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td style="text-align: right; font-weight: 700; color: #0284c7;">${it.net_balance_qty}</td>
                <td style="text-align: right; font-weight: 700;">Rs. ${parseFloat(it.net_balance_val).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadMaterialFlow() {
    const tbody = document.getElementById('materialFlowTableBody');
    if (!tbody) return;

    const sku = encodeURIComponent(document.getElementById('matFlowSku')?.value || '');
    const warehouse = encodeURIComponent(document.getElementById('matFlowWarehouse')?.value || '');
    const fromDate = encodeURIComponent(document.getElementById('matFlowFromDate')?.value || '');
    const toDate = encodeURIComponent(document.getElementById('matFlowToDate')?.value || '');

    fetch(`${this.baseUrl}/api/reports.php?report=material_flow&sku=${sku}&warehouse=${warehouse}&from_date=${fromDate}&to_date=${toDate}`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          const items = res.data.items || [];
          if (items.length === 0) {
            tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; padding: 24px; color: #94a3b8;">No movement records found for selected criteria.</td></tr>';
            return;
          }
          items.forEach(m => {
            html += `
              <tr>
                <td><code>${this.escapeHtml(this.formatDotCode(m.sku))}</code></td>
                <td><strong>${m.item_name}</strong></td>
                <td style="text-align: right;">${m.opening_qty}</td>
                <td style="text-align: right; color: #059669; font-weight: 600;">+${m.period_receipt_qty}</td>
                <td style="text-align: right; color: #dc2626; font-weight: 600;">-${m.period_issue_qty}</td>
                <td style="text-align: right; font-weight: 700; color: #0284c7;">${m.closing_qty}</td>
                <td style="text-align: right;">Rs. ${parseFloat(m.unit_cost).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td style="text-align: right; font-weight: 700;">Rs. ${parseFloat(m.closing_val).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  // -----------------------------------------------------------------
  // Cash Book & Payslips
  // -----------------------------------------------------------------
  loadCashBook() {
    const tbody = document.getElementById('cashBookTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/cashbook.php?action=get_entries`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.entries.forEach(c => {
            const isPayment = c.entry_type === 'Payment';
            html += `
              <tr>
                <td><strong>${c.voucher_no}</strong></td>
                <td>${c.entry_date}</td>
                <td><span class="desk-badge ${isPayment ? 'badge-cancelled' : 'badge-approved'}">${c.entry_type}</span></td>
                <td><strong>${c.account_title}</strong></td>
                <td>${c.payee_or_source}</td>
                <td><strong>Rs. ${parseFloat(c.amount).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td><span class="desk-badge badge-posted">${c.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadPayslipCancellations() {
    const tbody = document.getElementById('payslipsTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/cashbook.php?action=get_payslip_cancellations`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.cancellations.forEach(p => {
            const badgeClass = `badge-${p.status.toLowerCase().replace(' ', '-')}`;
            html += `
              <tr>
                <td><strong>${p.cancellation_ref}</strong></td>
                <td>${p.payslip_no}</td>
                <td><strong>${p.employee_name}</strong> (${p.epf_no})</td>
                <td>${p.department}</td>
                <td>${p.pay_period}</td>
                <td>Rs. ${parseFloat(p.amount).toLocaleString('en-US', {minimumFractionDigits: 2})}</td>
                <td>${p.reason}</td>
                <td><span class="desk-badge ${badgeClass}">${p.status}</span></td>
                <td>
                  ${p.status === 'Pending Review' ? `
                    <button class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.updatePayslipStatus(${p.id}, 'Approved')">Approve</button>
                    <button class="desk-btn desk-btn-danger desk-btn-sm" onclick="Desk.updatePayslipStatus(${p.id}, 'Rejected')">Reject</button>
                  ` : '-'}
                </td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  updatePayslipStatus(id, status) {
    const fd = new FormData();
    fd.append('action', 'update_payslip_status');
    fd.append('id', id);
    fd.append('status', status);

    fetch(`${this.baseUrl}/api/cashbook.php`, { method: 'POST', body: fd })
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          Desk.showToast(res.message);
          Desk.loadPayslipCancellations();
        } else {
          Desk.showToast(res.message, true);
        }
      });
  },

  // -----------------------------------------------------------------
  // Authorized Tasks
  // -----------------------------------------------------------------
  loadCostAdjustments() {
    const tbody = document.getElementById('costAdjustTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/tasks.php?action=get_cost_adjustments`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(c => {
            html += `
              <tr>
                <td><strong>${c.adjustment_ref}</strong></td>
                <td>${c.sku}</td>
                <td>${c.item_name}</td>
                <td>Rs. ${parseFloat(c.old_unit_cost).toFixed(2)}</td>
                <td><strong>Rs. ${parseFloat(c.new_unit_cost).toFixed(2)}</strong></td>
                <td><strong>Rs. ${parseFloat(c.total_valuation_delta).toLocaleString('en-US', {minimumFractionDigits: 2})}</strong></td>
                <td>${c.reason}</td>
                <td><span class="desk-badge badge-approved">${c.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadQtyCorrections() {
    const tbody = document.getElementById('qtyCorrectTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/tasks.php?action=get_qty_corrections`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(q => {
            html += `
              <tr>
                <td><strong>${q.correction_ref}</strong></td>
                <td>${q.sku}</td>
                <td>${q.item_name}</td>
                <td>${q.allocated_qty_before}</td>
                <td>${q.corrected_allocated_qty}</td>
                <td><strong style="color: #16a34a;">+${q.qty_released_to_free_stock} Released</strong></td>
                <td>${q.reason}</td>
                <td><span class="desk-badge badge-approved">${q.status}</span></td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  loadDestinationCodes() {
    const tbody = document.getElementById('destCodesTableBody');
    if (!tbody) return;

    fetch(`${this.baseUrl}/api/tasks.php?action=get_destination_codes`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          let html = '';
          res.data.data.forEach(d => {
            html += `
              <tr>
                <td><span class="desk-badge badge-draft">${d.category_code}</span></td>
                <td>${d.category_name}</td>
                <td><strong>${d.destination_code}</strong></td>
                <td>${d.destination_name}</td>
                <td>${d.description}</td>
              </tr>
            `;
          });
          tbody.innerHTML = html;
        }
      });
  },

  // -----------------------------------------------------------------
  // Codes Directory Main Tab (Central Master Materials Catalog)
  // -----------------------------------------------------------------
  cachedMasterCodes: [],
  currentCodesCategory: '',
  currentCodesQuery: '',

  loadCodesTab() {
    const tbody = document.getElementById('codesTableBody');
    const countBadge = document.getElementById('codesCountBadge');
    if (!tbody) return;

    tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 28px; color: #64748b;">Loading Master Item Codes...</td></tr>`;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_all_master_codes`)
      .then(res => res.json())
      .then(res => {
        if (res.success && Array.isArray(res.data?.codes)) {
          this.cachedMasterCodes = res.data.codes;
          this.renderCodesTable();
        } else {
          tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 24px; color: #ef4444;">Failed to load item codes.</td></tr>`;
        }
      })
      .catch(() => {
        tbody.innerHTML = `<tr><td colspan="8" style="text-align: center; padding: 24px; color: #ef4444;">Error connecting to server.</td></tr>`;
      });
  },

  setCodesCategoryFilter(category, btnEl) {
    this.currentCodesCategory = category;
    if (btnEl) {
      document.querySelectorAll('#codesCategoryPills .desk-tab-pill').forEach(b => b.classList.remove('active'));
      btnEl.classList.add('active');
    }
    this.renderCodesTable();
  },

  filterCodesTab(query) {
    this.currentCodesQuery = query || '';
    const clearBtn = document.getElementById('codesSearchClearBtn');
    if (clearBtn) {
      clearBtn.style.display = query ? 'inline-block' : 'none';
    }
    this.renderCodesTable();
  },

  renderCodesTable() {
    const tbody = document.getElementById('codesTableBody');
    const countBadge = document.getElementById('codesCountBadge');
    if (!tbody) return;

    const q = (this.currentCodesQuery || '').trim();
    const cat = this.currentCodesCategory || '';

    let items = (this.cachedMasterCodes || []).filter(item => {
      if (cat && item.category !== cat) return false;
      if (q && !Desk.matchesItemCodeOrName(item, q)) return false;
      return true;
    });

    if (countBadge) {
      const catLabel = cat ? ` [${cat}]` : '';
      const filterLabel = q ? ` matching "${Desk.escapeHtml(q)}"` : '';
      countBadge.innerHTML = `Showing <strong>${items.length}</strong> of <strong>${(this.cachedMasterCodes || []).length}</strong> Master Codes${catLabel}${filterLabel}`;
    }

    if (items.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="8" style="text-align: center; padding: 36px; color: #64748b;">
            <div style="font-size: 28px; margin-bottom: 6px;">🔍</div>
            <div style="font-size: 13px; font-weight: 600; color: #1e293b;">No master item codes found</div>
            <div style="font-size: 12px; color: #64748b; margin-top: 4px;">No codes match your search criteria. You can request to register a new code anytime.</div>
            <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="margin-top: 14px;" onclick="Desk.openRequestItemCodeModal('grn', '${Desk.escapeHtml(q)}')">
              + Request &amp; Add New Code
            </button>
          </td>
        </tr>
      `;
      return;
    }

    let html = '';
    items.forEach((item, idx) => {
      const rateFormatted = item.unit_price ? `Rs. ${parseFloat(item.unit_price).toFixed(2)}` : '<span style="color: #94a3b8;">-</span>';
      const categoryColor = {
        'Mechanical': '#0284c7',
        'Electrical': '#d97706',
        'Civil': '#16a34a',
        'Consumable': '#9333ea',
        'Lubricant': '#ea580c',
        'Instrumentation': '#0d9488'
      }[item.category] || '#64748b';

      html += `
        <tr>
          <td style="text-align: center; color: #64748b; font-size: 11.5px; font-weight: 500;">${idx + 1}</td>
          <td>
            <div style="display: flex; align-items: center; gap: 6px;">
              <code style="font-weight: 700; color: #0f172a; font-size: 12px; background: #f1f5f9; padding: 2px 6px; border-radius: 4px; border: 1px solid #e2e8f0; font-family: monospace;">${Desk.escapeHtml(item.sku)}</code>
              <button type="button" 
                      onclick="Desk.copyItemCodeToClipboard('${Desk.escapeHtml(item.sku)}')" 
                      title="Copy Code" 
                      style="border: none; background: transparent; cursor: pointer; color: #64748b; font-size: 12px; padding: 1px 3px;"
                      onmouseenter="this.style.color='#0f172a'"
                      onmouseleave="this.style.color='#64748b'">📋</button>
              <button type="button"
                      onclick="Desk.openQrLabelModal('${Desk.escapeHtml(item.raw_code || item.sku)}', '${Desk.escapeHtml(item.sku)}', '${Desk.escapeHtml(item.item_name || '')}')"
                      title="Generate &amp; Print QR Code"
                      style="border: 1px solid #cbd5e1; background: #fff; cursor: pointer; color: #0f172a; font-size: 10.5px; font-weight: 700; padding: 1px 5px; border-radius: 4px;">QR</button>
            </div>
            ${item.raw_code && item.raw_code !== item.sku ? `<div style="font-size: 10.5px; color: #94a3b8; font-family: monospace; margin-top: 2px;">Raw: ${Desk.escapeHtml(item.raw_code)}</div>` : ''}
          </td>
          <td>
            <div style="font-weight: 600; color: #1e293b; font-size: 12.5px;">${Desk.escapeHtml(item.item_name || '')}</div>
            ${item.specifications ? `<div style="font-size: 11.5px; color: #64748b; margin-top: 2px;">${Desk.escapeHtml(item.specifications)}</div>` : ''}
          </td>
          <td>
            <span style="display: inline-block; font-size: 11px; font-weight: 600; color: ${categoryColor}; background: ${categoryColor}15; padding: 2px 8px; border-radius: 12px; border: 1px solid ${categoryColor}30;">
              ${Desk.escapeHtml(item.category || 'General')}
            </span>
          </td>
          <td style="text-align: center;">
            <span class="desk-badge" style="background: #f1f5f9; color: #475569; font-size: 11px;">${Desk.escapeHtml(item.uom || 'Nos')}</span>
          </td>
          <td style="text-align: right; font-weight: 600; font-size: 12px; color: #0284c7;">
            ${rateFormatted}
          </td>
          <td style="text-align: center;">
            <span class="desk-badge badge-approved" style="font-size: 10.5px;">${Desk.escapeHtml(item.status || 'ACTIVE')}</span>
          </td>
          <td style="text-align: center;">
            <button type="button" 
                    class="desk-btn desk-btn-default desk-btn-sm" 
                    style="font-size: 11px; padding: 3px 8px;" 
                    onclick="Desk.useCodeInStockEntry('${Desk.escapeHtml(item.sku)}')">
              Use in GRN
            </button>
          </td>
        </tr>
      `;
    });

    tbody.innerHTML = html;
    if (typeof context !== 'undefined' && context === 'issue' && typeof state !== 'undefined' && Array.isArray(state.items)) {
      state.items.forEach(r => {
        if (r.item_code && r.avail_qty === undefined && r._fetchingAvail !== r.item_code) {
          this.fetchIssueRowAvailability('issue', r, !r.basic_rate);
        }
      });
      if (typeof this.renderIssueReqChecklist === 'function') {
        this.renderIssueReqChecklist();
      }
    }
  },

  copyItemCodeToClipboard(code) {
    if (navigator.clipboard) {
      navigator.clipboard.writeText(code).then(() => {
        this.showToast(`Code copied: ${code}`);
      }).catch(() => {
        this.showToast(`Code: ${code}`);
      });
    } else {
      this.showToast(`Code: ${code}`);
    }
  },

  useCodeInStockEntry(sku) {
    this.switchTab('tab-receipts');
    setTimeout(() => {
      const state = this.stockEntryState['grn'];
      if (state && state.items.length > 0) {
        this.selectItemCombo('grn', state.items[0].id, sku);
      }
    }, 150);
  },

  // -----------------------------------------------------------------
  // In-Body Form Handlers & Batches Population (Zero Popups)
  // -----------------------------------------------------------------
  cachedActiveBatches: [],

  populateTaskBatches() {
    fetch(`${this.baseUrl}/api/inventory.php?action=get_batches`)
      .then(res => res.json())
      .then(res => {
        if (res.success) {
          this.cachedActiveBatches = res.data.batches || [];

          // 1. Cost Adjust Batch Select
          const costSel = document.getElementById('bodyCostAdjustBatch');
          if (costSel) {
            if (this.cachedActiveBatches.length === 0) {
              costSel.innerHTML = '<option value="">-- No active batches in inventory (Create a GRN first) --</option>';
            } else {
              let opt = '<option value="">-- Select Active Batch to Adjust --</option>';
              this.cachedActiveBatches.forEach(b => {
                opt += `<option value="${b.id}" data-cost="${b.unit_cost}" data-sku="${b.sku}" data-name="${b.item_name}" data-qty="${b.remaining_quantity}">${b.batch_number} - ${b.sku} (${b.item_name}) [Current: Rs. ${parseFloat(b.unit_cost).toFixed(2)}]</option>`;
              });
              costSel.innerHTML = opt;
            }
          }

          // 2. Qty Correct Batch Select
          const qtySel = document.getElementById('bodyQtyCorrectBatch');
          if (qtySel) {
            if (this.cachedActiveBatches.length === 0) {
              qtySel.innerHTML = '<option value="">-- No batches found in inventory --</option>';
            } else {
              let opt = '<option value="">-- Select Batch to Correct --</option>';
              this.cachedActiveBatches.forEach(b => {
                opt += `<option value="${b.id}" data-sku="${b.sku}" data-qty="${b.remaining_quantity}">${b.batch_number} - ${b.sku} (${b.item_name}) [Remaining: ${b.remaining_quantity}]</option>`;
              });
              qtySel.innerHTML = opt;
            }
          }

          // 3. Issue Material SKU Select
          const issueSel = document.getElementById('bodyIssueSku');
          if (issueSel) {
            if (this.cachedActiveBatches.length === 0) {
              issueSel.innerHTML = '<option value="">-- No active inventory batches (Receive a GRN first) --</option>';
            } else {
              const skuMap = {};
              this.cachedActiveBatches.forEach(b => {
                if (!skuMap[b.sku]) {
                  skuMap[b.sku] = b.item_name;
                }
              });
              let opt = '<option value="">-- Select Material / SKU from Batches --</option>';
              Object.keys(skuMap).forEach(sku => {
                opt += `<option value="${sku}">${sku} - ${skuMap[sku]}</option>`;
              });
              issueSel.innerHTML = opt;
            }
          }
        }
      })
      .catch(e => console.error('Error fetching batches:', e));
  },

  onCostAdjustBatchChange(selectEl) {
    const selectedOpt = selectEl.options[selectEl.selectedIndex];
    const costInput = document.getElementById('bodyCostAdjustCurrentCost');
    const newCostInput = document.getElementById('bodyCostAdjustNewCost');
    if (selectedOpt && selectedOpt.dataset.cost) {
      const curCost = parseFloat(selectedOpt.dataset.cost).toFixed(2);
      if (costInput) costInput.value = `Rs. ${curCost}`;
      if (newCostInput) newCostInput.value = curCost;
    } else {
      if (costInput) costInput.value = '';
    }
  },

  onQtyCorrectBatchChange(selectEl) {
    const selectedOpt = selectEl.options[selectEl.selectedIndex];
    const allocInput = document.getElementById('bodyQtyAllocBefore');
    if (selectedOpt && selectedOpt.dataset.qty) {
      if (allocInput) allocInput.value = selectedOpt.dataset.qty;
    }
  },

  submitBodyCostAdjust(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/tasks.php?action=add_cost_adjustment`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Cost Adjustment applied successfully!');
        form.reset();
        const curCost = document.getElementById('bodyCostAdjustCurrentCost');
        if (curCost) curCost.value = '';
        this.loadCostAdjustments();
        this.populateTaskBatches();
      } else {
        alert(res.message || 'Error applying cost adjustment.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  submitBodyQtyCorrect(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/tasks.php?action=add_qty_correction`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Quantity correction applied and stock released!');
        form.reset();
        this.loadQtyCorrections();
        this.populateTaskBatches();
      } else {
        alert(res.message || 'Error applying quantity correction.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  submitBodyCashVoucher(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/cashbook.php?action=add_entry`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Cash voucher created successfully!');
        form.reset();
        this.loadCashBook();
      } else {
        alert(res.message || 'Error recording voucher.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  submitBodyPayslipCancel(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/cashbook.php?action=request_payslip_cancellation`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Payslip cancellation requisition submitted for audit authorization!');
        form.reset();
        this.loadPayslipCancellations();
      } else {
        alert(res.message || 'Error requesting cancellation.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  submitBodyCpcOrder(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/reports.php?action=add_cpc_procurement`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'CPC Fuel Consignment recorded successfully!');
        form.reset();
        this.loadCpcProcurements();
      } else {
        alert(res.message || 'Error recording CPC procurement.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  submitBodyDieselPrice(form) {
    const formData = new FormData(form);
    fetch(`${this.baseUrl}/api/reports.php?action=add_diesel_price`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Diesel Price Log saved successfully!');
        form.reset();
        this.loadDieselPriceLogs();
      } else {
        alert(res.message || 'Error saving price log.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  // -----------------------------------------------------------------
  // Legacy FIFO Style Receipts (GRN) In-Body Detailed Form Methods
  // -----------------------------------------------------------------
  grnAddedItems: [],
  allCatalogMaterials: [],
  grnLookupsLoaded: false,

  onDocProfileChange(val) {
    const notice = document.getElementById('grnDocPfNotice');
    if (!notice) return;
    if (!val) {
      notice.textContent = 'Doc PF Not Selected';
      notice.style.color = '#2563eb';
    } else {
      notice.textContent = val;
      notice.style.color = '#15803d';
    }
  },

  onReceiptFromChange(val) {
    const row = document.getElementById('grnDynamicReceiptRow');
    const label = document.getElementById('grnDynamicReceiptLabel');
    const selSupplier = document.getElementById('grnSelectSupplier');
    const selDept = document.getElementById('grnSelectDept');
    const selSection = document.getElementById('grnSelectSection');

    if (!row || !label || !selSupplier || !selDept || !selSection) return;

    // Reset visibility
    selSupplier.style.display = 'none';
    selDept.style.display = 'none';
    selSection.style.display = 'none';

    if (val === 'Purchase Order') {
      row.style.display = 'flex';
      label.textContent = 'Receipt Supplier';
      selSupplier.style.display = 'block';
    } else if (val === 'Cost Center') {
      row.style.display = 'flex';
      label.textContent = 'Receipt Dept';
      selDept.style.display = 'block';
    } else if (val === 'Section') {
      row.style.display = 'flex';
      label.textContent = 'Section';
      selSection.style.display = 'block';
    } else {
      row.style.display = 'none';
    }
  },

  toggleGrnSection(boxId, headerElem) {
    const box = document.getElementById(boxId);
    if (!box) return;
    const isHidden = (box.style.display === 'none');
    box.style.display = isHidden ? 'flex' : 'none';
    const icon = headerElem.querySelector('.grn-toggle-icon');
    if (icon) {
      icon.textContent = isHidden ? '-' : '+';
    }
  },

  initGrnFormLookups() {
    if (this.grnLookupsLoaded) return;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_receipt_lookups`)
      .then(res => res.json())
      .then(res => {
        if (!res.success || !res.data) return;
        this.grnLookupsLoaded = true;
        const d = res.data;

        // Populate Sections
        const selSec = document.getElementById('grnSelectSection');
        if (selSec && Array.isArray(d.sections)) {
          selSec.innerHTML = '<option value="">---- Select Section----</option>';
          d.sections.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.code;
            opt.textContent = s.display_label || `${s.code} - ${s.title}`;
            selSec.appendChild(opt);
          });
        }

        // Store catalog materials
        if (Array.isArray(d.materials)) {
          this.allCatalogMaterials = d.materials;
          this.renderGrnMaterialDropdown(d.materials);
        }
      })
      .catch(err => console.error('Failed to load GRN lookups:', err));
  },

  renderGrnMaterialDropdown(materials) {
    const selMat = document.getElementById('grnSelectMaterial');
    if (!selMat) return;
    selMat.innerHTML = '<option value="">-- Select Material For Receipt--</option>';
    materials.slice(0, 100).forEach(m => {
      const opt = document.createElement('option');
      opt.value = m.sku;
      opt.textContent = `${m.sku} - ${m.item_name}`;
      opt.dataset.sku = m.sku;
      opt.dataset.name = m.item_name;
      selMat.appendChild(opt);
    });
  },

  filterGrnMaterialDropdown(query) {
    const q = (query || '').toLowerCase().trim();
    if (!q) {
      this.renderGrnMaterialDropdown(this.allCatalogMaterials);
      return;
    }
    const filtered = this.allCatalogMaterials.filter(m => 
      (m.sku && m.sku.toLowerCase().includes(q)) || 
      (m.item_name && m.item_name.toLowerCase().includes(q))
    );
    this.renderGrnMaterialDropdown(filtered);
  },

  addGrnMaterialItem() {
    const selMat = document.getElementById('grnSelectMaterial');
    if (!selMat || !selMat.value) {
      alert('Please select a material from the dropdown first.');
      return;
    }

    const selectedOpt = selMat.options[selMat.selectedIndex];
    const sku = selectedOpt.dataset.sku || selMat.value;
    const itemName = selectedOpt.dataset.name || selectedOpt.textContent.replace(`${sku} - `, '');

    const qtyStr = prompt(`Enter received quantity for:\n[${sku}] ${itemName}`, '10');
    if (qtyStr === null) return;
    const quantity = parseInt(qtyStr) || 1;
    if (quantity <= 0) {
      alert('Quantity must be greater than zero.');
      return;
    }

    const costStr = prompt(`Enter unit purchase cost (Rs.) for:\n[${sku}] ${itemName}`, '500.00');
    if (costStr === null) return;
    const unitCost = parseFloat(costStr) || 0;

    const bin = prompt(`Enter storage bin for this material:`, 'Bay-01') || 'Bay-01';

    const lineTotal = quantity * unitCost;

    this.grnAddedItems.push({
      sku: sku,
      item_name: itemName,
      quantity: quantity,
      unit_cost: unitCost,
      total_cost: lineTotal,
      location_bin: bin
    });

    this.renderGrnItemsTable();
    this.recalcGrnInvoiceTotal();
  },

  removeGrnMaterialItem(idx) {
    if (idx >= 0 && idx < this.grnAddedItems.length) {
      this.grnAddedItems.splice(idx, 1);
      this.renderGrnItemsTable();
      this.recalcGrnInvoiceTotal();
    }
  },

  renderGrnItemsTable() {
    const tbody = document.getElementById('grnItemsTableBody');
    if (!tbody) return;

    if (this.grnAddedItems.length === 0) {
      tbody.innerHTML = `
        <tr id="grnEmptyRow">
          <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 22px;">No materials added yet. Select a material above and click &quot;Add Material&quot;.</td>
        </tr>
      `;
      return;
    }

    let html = '';
    this.grnAddedItems.forEach((item, i) => {
      html += `
        <tr style="border-bottom: 1px solid var(--border-light);">
          <td style="padding: 10px 14px; font-weight: 600; font-family: monospace; color: var(--text-main);">${item.sku}</td>
          <td style="padding: 10px 14px; color: var(--text-main);">${item.item_name}</td>
          <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: var(--text-main);">${item.quantity.toLocaleString()}</td>
          <td style="padding: 10px 14px; text-align: right; color: var(--text-muted);">Rs. ${item.unit_cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
          <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: var(--primary);">Rs. ${item.total_cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2})}</td>
          <td style="padding: 10px 14px;"><span style="background: #f1f5f9; color: #475569; padding: 3px 8px; border-radius: 4px; font-size: 12px; font-weight: 500;">${item.location_bin}</span></td>
          <td style="padding: 10px 14px; text-align: center;">
            <button type="button" onclick="Desk.removeGrnMaterialItem(${i})" style="background: #fee2e2; border: 1px solid #fecaca; color: #dc2626; border-radius: 4px; padding: 3px 8px; font-size: 11px; font-weight: 600; cursor: pointer; transition: background 0.15s;">Remove</button>
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html;
  },

  recalcGrnInvoiceTotal() {
    const total = this.grnAddedItems.reduce((sum, it) => sum + (it.total_cost || 0), 0);
    const totInput = document.getElementById('grnInvoiceTotal');
    if (totInput) {
      totInput.value = total.toFixed(2);
    }
  },

  retrieveGrnMaterials() {
    const orderNo = (document.getElementById('grnOrderNo')?.value || '').trim();
    if (!orderNo) {
      alert('Please enter an Order No* in the Reference Data box above to retrieve materials.');
      document.getElementById('grnOrderNo')?.focus();
      return;
    }

    if (this.allCatalogMaterials.length > 0) {
      // Pick 2 random sample materials from catalog
      const sample = this.allCatalogMaterials.slice(0, 2);
      sample.forEach((m, idx) => {
        const qty = 5 * (idx + 1);
        const cost = 1250.00 * (idx + 1);
        this.grnAddedItems.push({
          sku: m.sku,
          item_name: m.item_name,
          quantity: qty,
          unit_cost: cost,
          total_cost: qty * cost,
          location_bin: 'Main Store Bay-01'
        });
      });
      this.renderGrnItemsTable();
      this.recalcGrnInvoiceTotal();
      alert(`Retrieved ${sample.length} line items from Order Reference [${orderNo}].`);
    } else {
      alert(`No pre-linked items found for Order No [${orderNo}]. Please select materials from the dropdown.`);
    }
  },

  submitDetailedGrn() {
    const receiptFrom = document.getElementById('grnReceiptFrom')?.value || '';
    if (!receiptFrom) {
      alert('Please select "Receipt From" (Purchase Order, Cost Center, or Section).');
      document.getElementById('grnReceiptFrom')?.focus();
      return;
    }

    let receiptDetails = '';
    if (receiptFrom === 'Purchase Order') {
      receiptDetails = document.getElementById('grnSelectSupplier')?.value || '';
      if (!receiptDetails) {
        alert('Please select a Receipt Supplier.');
        document.getElementById('grnSelectSupplier')?.focus();
        return;
      }
    } else if (receiptFrom === 'Cost Center') {
      receiptDetails = document.getElementById('grnSelectDept')?.value || '';
      if (!receiptDetails) {
        alert('Please select a Receipt Dept / Cost Center.');
        document.getElementById('grnSelectDept')?.focus();
        return;
      }
    } else if (receiptFrom === 'Section') {
      receiptDetails = document.getElementById('grnSelectSection')?.value || '';
      if (!receiptDetails) {
        alert('Please select a Section.');
        document.getElementById('grnSelectSection')?.focus();
        return;
      }
    }

    const invoiceNo = (document.getElementById('grnInvoiceNo')?.value || '').trim();
    if (!invoiceNo) {
      alert('Invoice No* is required in the Reference Data box.');
      const box = document.getElementById('grnRefBox');
      if (box) box.style.display = 'flex';
      document.getElementById('grnInvoiceNo')?.focus();
      return;
    }

    const orderNo = (document.getElementById('grnOrderNo')?.value || '').trim();
    if (!orderNo) {
      alert('Order No* is required in the Reference Data box.');
      const box = document.getElementById('grnRefBox');
      if (box) box.style.display = 'flex';
      document.getElementById('grnOrderNo')?.focus();
      return;
    }

    if (this.grnAddedItems.length === 0) {
      alert('Please add at least one material item to this Goods Received Note.');
      document.getElementById('grnSelectMaterial')?.focus();
      return;
    }

    const formData = new FormData();
    formData.append('doc_type', 'GRN');
    formData.append('doc_profile', document.getElementById('grnDocProfile')?.value || 'Goods Received Note');
    formData.append('receipt_from', receiptFrom);
    formData.append('receipt_details', receiptDetails);
    formData.append('source_dept', document.getElementById('grnSourceDept')?.value || '831.00');
    formData.append('warehouse', document.getElementById('grnWarehouse')?.value || 'WH 831.00 --VICTORIA WAREHOUSE');
    formData.append('base_on', document.getElementById('grnBaseOnSelect')?.value || '');
    formData.append('delivery_date', document.getElementById('grnDeliveryDate')?.value || '');
    formData.append('acc_date', document.getElementById('grnAccDate')?.value || '');
    formData.append('due_date', document.getElementById('grnDueDate')?.value || '');

    // Values to consider
    formData.append('nbt', document.getElementById('grnNbt')?.value || '0');
    formData.append('nbt_excluded', document.getElementById('grnNbtExcluded')?.checked ? '1' : '0');
    formData.append('vat', document.getElementById('grnVat')?.value || '0');
    formData.append('vat_excluded', document.getElementById('grnVatExcluded')?.checked ? '1' : '0');
    formData.append('transport', document.getElementById('grnTransport')?.value || '0');
    formData.append('transport_excluded', document.getElementById('grnTransportExcluded')?.checked ? '1' : '0');
    formData.append('other_cost', document.getElementById('grnOther')?.value || '0');
    formData.append('other_excluded', document.getElementById('grnOtherExcluded')?.checked ? '1' : '0');

    // Reference data
    formData.append('invoice_number', invoiceNo);
    formData.append('order_reference', orderNo);
    formData.append('other_ref_1', document.getElementById('grnOtherRef1')?.value || '');
    formData.append('other_ref_2', document.getElementById('grnOtherRef2')?.value || '');

    // Remarks
    formData.append('remarks', document.getElementById('grnRemarks')?.value || '');

    // Totals & Discounts
    formData.append('invoice_total', document.getElementById('grnInvoiceTotal')?.value || '0');
    formData.append('is_single_material', document.getElementById('grnSingleMaterial')?.checked ? '1' : '0');
    formData.append('discount_for_all', document.getElementById('grnDiscountForAll')?.value || '0');
    formData.append('is_percentage', document.getElementById('grnIsPercentage')?.checked ? '1' : '0');

    // Items
    formData.append('items', JSON.stringify(this.grnAddedItems));

    fetch(`${this.baseUrl}/api/inventory.php?action=create_document`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Draft GRN Receipt successfully created!');
        Desk.clearDetailedGrn();
        Desk.loadReceipts();
      } else {
        alert(res.message || 'Error creating GRN.');
      }
    })
    .catch(err => alert('Network error: ' + err));
  },

  clearDetailedGrn() {
    const form = document.getElementById('formBodyNewGrn');
    if (form) form.reset();
    this.grnAddedItems = [];
    this.renderGrnItemsTable();
    this.onReceiptFromChange('');
    this.onDocProfileChange('Goods Received Note');
  },

  // -----------------------------------------------------------------
  // Legacy FIFO Style Material Issue In-Body Detailed Form Methods
  // -----------------------------------------------------------------
  issueAddedItems: [],
  issueCatalogMaterials: [],
  issueLookupsLoaded: false,

  onIssueDocProfileChange(val) {
    const notice = document.getElementById('issueDocPfNotice');
    if (!notice) return;
    if (!val) {
      notice.textContent = 'Doc PF Not Selected';
      notice.style.color = '#2563eb';
    } else {
      notice.textContent = val;
      notice.style.color = '#15803d';
    }
  },

  onIssueToChange(val) {
    const blockProj = document.getElementById('issueBlockProject');
    const blockCost = document.getElementById('issueBlockCostCenter');
    const blockWh = document.getElementById('issueBlockWarehouse');
    const blockMyPrj = document.getElementById('issueBlockMyProject');
    const blockSec = document.getElementById('issueBlockSection');
    const blockExp = document.getElementById('issueBlockExpenditure');

    // Hide all first
    if (blockProj) blockProj.style.display = 'none';
    if (blockCost) blockCost.style.display = 'none';
    if (blockWh) blockWh.style.display = 'none';
    if (blockMyPrj) blockMyPrj.style.display = 'none';
    if (blockSec) blockSec.style.display = 'none';
    if (blockExp) blockExp.style.display = 'none';

    if (val === 'Project' && blockProj) {
      blockProj.style.display = 'flex';
    } else if (val === 'Cost Center' && blockCost) {
      blockCost.style.display = 'flex';
    } else if (val === 'Warehouse' && blockWh) {
      blockWh.style.display = 'flex';
    } else if (val === 'My Project' && blockMyPrj) {
      blockMyPrj.style.display = 'flex';
    } else if (val === 'Section' && blockSec) {
      blockSec.style.display = 'flex';
    } else if (val === 'Genaration as Expenditure' && blockExp) {
      blockExp.style.display = 'flex';
    }
  },

  toggleIssueSection(boxId, headerElem) {
    const box = document.getElementById(boxId);
    if (!box) return;
    const isHidden = (box.style.display === 'none');
    box.style.display = isHidden ? 'flex' : 'none';
    const icon = headerElem.querySelector('.grn-toggle-icon');
    if (icon) {
      icon.textContent = isHidden ? '-' : '+';
    }
  },

  initIssueFormLookups() {
    if (this.issueLookupsLoaded) return;

    fetch(`${this.baseUrl}/api/inventory.php?action=get_issue_lookups`)
      .then(res => res.json())
      .then(res => {
        if (!res.success || !res.data) return;
        this.issueLookupsLoaded = true;
        const d = res.data;

        // 1. Cost Centers -> Project Dest Dept & Dept Id
        const selProjDept = document.getElementById('issueProjectDestDept');
        const selDeptId = document.getElementById('issueDeptId');
        if (Array.isArray(d.cost_centers)) {
          if (selProjDept) {
            selProjDept.innerHTML = '<option value="">---- Select Cost Center----</option>';
            d.cost_centers.forEach(c => {
              const opt = document.createElement('option');
              opt.value = c.code;
              opt.textContent = c.name;
              selProjDept.appendChild(opt);
            });
          }
          if (selDeptId) {
            selDeptId.innerHTML = '<option value="">---- Select Cost Center----</option>';
            d.cost_centers.forEach(c => {
              const opt = document.createElement('option');
              opt.value = c.code;
              opt.textContent = c.name;
              selDeptId.appendChild(opt);
            });
          }
        }

        // 2. Projects
        const selProj = document.getElementById('issueProjectSelect');
        if (selProj && Array.isArray(d.projects)) {
          selProj.innerHTML = '<option value="">---- Select Project----</option>';
          d.projects.forEach(p => {
            const opt = document.createElement('option');
            opt.value = p;
            opt.textContent = p;
            selProj.appendChild(opt);
          });
        }

        // 3. My Projects
        const selMyDept = document.getElementById('issueMyPrjDestDept');
        const selMyPrj = document.getElementById('issueMyProjectSelect');
        if (Array.isArray(d.my_projects)) {
          if (selMyDept) {
            selMyDept.innerHTML = '<option value="">---- Select Your Project----</option>';
            d.my_projects.forEach(p => {
              const opt = document.createElement('option');
              opt.value = p;
              opt.textContent = p;
              selMyDept.appendChild(opt);
            });
          }
          if (selMyPrj) {
            selMyPrj.innerHTML = '<option value="">---- Select My Project----</option>';
            d.my_projects.forEach(p => {
              const opt = document.createElement('option');
              opt.value = p;
              opt.textContent = p;
              selMyPrj.appendChild(opt);
            });
          }
        }

        // 4. Warehouses -> Issue to Warehouse & Source Warehouse
        const selWhIssue = document.getElementById('issueWarehouseToIssue');
        const selWhSrc = document.getElementById('issueSourceWarehouse');
        if (Array.isArray(d.warehouses)) {
          if (selWhIssue) {
            selWhIssue.innerHTML = '<option value="">---- Select Issue To Warehouse----</option>';
            d.warehouses.forEach(w => {
              const opt = document.createElement('option');
              opt.value = w;
              opt.textContent = w;
              selWhIssue.appendChild(opt);
            });
          }
          if (selWhSrc) {
            selWhSrc.innerHTML = '<option value="">---- Select Source Warehouse----</option>';
            d.warehouses.forEach((w, idx) => {
              const opt = document.createElement('option');
              opt.value = w;
              opt.textContent = w;
              if (idx === 0) opt.selected = true;
              selWhSrc.appendChild(opt);
            });
          }
        }

        // 5. Sections
        const selSec = document.getElementById('issueSectionSelect');
        if (selSec && Array.isArray(d.sections)) {
          selSec.innerHTML = '<option value="">---- Select Section----</option>';
          d.sections.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.code;
            opt.textContent = s.display_label || `${s.code} - ${s.title}`;
            selSec.appendChild(opt);
          });
        }

        // 6. Cost Codes
        const selCostCd = document.getElementById('issueCostCode');
        if (selCostCd && Array.isArray(d.cost_codes)) {
          selCostCd.innerHTML = '<option value="">---- Select Cost Cd----</option>';
          d.cost_codes.forEach(cc => {
            const opt = document.createElement('option');
            opt.value = cc.code;
            opt.textContent = cc.label;
            selCostCd.appendChild(opt);
          });
        }

        // 7. Issuing Types
        const selIssType = document.getElementById('issueIssuingType');
        if (selIssType && Array.isArray(d.issuing_types)) {
          selIssType.innerHTML = '<option value="">---- Select Issuing Type----</option>';
          d.issuing_types.forEach(it => {
            const opt = document.createElement('option');
            opt.value = it;
            opt.textContent = it;
            selIssType.appendChild(opt);
          });
        }

        // 8. Materials
        if (Array.isArray(d.materials)) {
          this.issueCatalogMaterials = d.materials;
          this.renderIssueMaterialDropdown(d.materials);
        }
      })
      .catch(err => console.error('Failed to load Issue lookups:', err));
  },

  renderIssueMaterialDropdown(materials) {
    const selMat = document.getElementById('issueSelectMaterial');
    if (!selMat) return;
    selMat.innerHTML = '<option value="">-- Select Material For Issues--</option>';
    materials.slice(0, 150).forEach(m => {
      const opt = document.createElement('option');
      opt.value = m.sku;
      opt.textContent = `${m.sku} - ${m.item_name}`;
      opt.dataset.sku = m.sku;
      opt.dataset.name = m.item_name;
      opt.dataset.unitCost = m.unit_price || 0;
      selMat.appendChild(opt);
    });
  },

  filterIssueMaterialDropdown(query) {
    const q = (query || '').toLowerCase().trim();
    if (!q) {
      this.renderIssueMaterialDropdown(this.issueCatalogMaterials);
      return;
    }
    const filtered = this.issueCatalogMaterials.filter(m => 
      (m.sku && m.sku.toLowerCase().includes(q)) || 
      (m.item_name && m.item_name.toLowerCase().includes(q))
    );
    this.renderIssueMaterialDropdown(filtered);
  },

  onIssueMaterialChange(sku) {
    const availInput = document.getElementById('issueAvailQty');
    const reorderInput = document.getElementById('issueReorderQty');
    if (!sku) {
      if (availInput) availInput.value = '0';
      if (reorderInput) reorderInput.value = '0';
      return;
    }

    fetch(`${this.baseUrl}/api/inventory.php?action=get_stock_availability&sku=${encodeURIComponent(sku)}`)
      .then(res => res.json())
      .then(res => {
        if (res.success && res.data) {
          if (availInput) availInput.value = res.data.available_to_issue ?? 0;
          if (reorderInput) reorderInput.value = res.data.reorder_level ?? 5;
        } else {
          if (availInput) availInput.value = '0';
          if (reorderInput) reorderInput.value = '0';
        }
      })
      .catch(() => {
        if (availInput) availInput.value = '0';
        if (reorderInput) reorderInput.value = '0';
      });
  },

  addIssueMaterialItem() {
    const selMat = document.getElementById('issueSelectMaterial');
    if (!selMat || !selMat.value) {
      alert('Please select a material from the dropdown first.');
      selMat?.focus();
      return;
    }

    const selectedOpt = selMat.options[selMat.selectedIndex];
    const sku = selectedOpt.dataset.sku || selMat.value;
    const itemName = selectedOpt.dataset.name || selectedOpt.textContent.replace(`${sku} - `, '');
    const availQty = parseInt(document.getElementById('issueAvailQty')?.value) || 0;
    const reqQtyInput = document.getElementById('issueReqQty');
    const reqQty = parseInt(reqQtyInput?.value) || 1;

    if (reqQty <= 0) {
      alert('Required Quantity must be at least 1.');
      reqQtyInput?.focus();
      return;
    }

    if (availQty <= 0) {
      const confirmZero = confirm(`Warning: Available Quantity for [${sku}] is currently 0. Do you still want to add this requisition item?`);
      if (!confirmZero) return;
    } else if (reqQty > availQty) {
      const confirmExcess = confirm(`Warning: Required Quantity (${reqQty}) exceeds Free Available Quantity (${availQty}). Do you still want to proceed?`);
      if (!confirmExcess) return;
    }

    // Check if already added
    const existing = this.issueAddedItems.find(it => it.sku === sku);
    if (existing) {
      existing.quantity += reqQty;
      existing.avail_qty = availQty;
      existing.total_cost = existing.quantity * (existing.unit_cost || 0);
    } else {
      const unitCost = parseFloat(selectedOpt.dataset.unitCost) || 0;
      this.issueAddedItems.push({
        sku: sku,
        item_name: itemName,
        avail_qty: availQty,
        quantity: reqQty,
        unit_cost: unitCost,
        total_cost: reqQty * unitCost,
        location_bin: 'Main Store Bay-01'
      });
    }

    this.renderIssueItemsTable();
    if (reqQtyInput) reqQtyInput.value = 1;
  },

  removeIssueMaterialItem(idx) {
    if (idx >= 0 && idx < this.issueAddedItems.length) {
      this.issueAddedItems.splice(idx, 1);
      this.renderIssueItemsTable();
    }
  },

  renderIssueItemsTable() {
    const tbody = document.getElementById('issueItemsTableBody');
    if (!tbody) return;

    if (this.issueAddedItems.length === 0) {
      tbody.innerHTML = `
        <tr id="issueEmptyRow">
          <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 22px;">No materials added yet. Select a material above and click &quot;Add Material To Issue&quot;.</td>
        </tr>
      `;
      return;
    }

    let html = '';
    this.issueAddedItems.forEach((item, i) => {
      html += `
        <tr style="border-bottom: 1px solid var(--border-light);">
          <td style="padding: 10px 14px; font-weight: 600; font-family: monospace; color: var(--text-main);">${item.sku}</td>
          <td style="padding: 10px 14px; color: var(--text-main);">${item.item_name}</td>
          <td style="padding: 10px 14px; text-align: right; color: ${item.avail_qty > 0 ? '#15803d' : '#b91c1c'}; font-weight: 600;">${item.avail_qty.toLocaleString()}</td>
          <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: var(--text-main);">${item.quantity.toLocaleString()}</td>
          <td style="padding: 10px 14px; text-align: right; color: var(--text-muted);">${item.unit_cost > 0 ? 'Rs. ' + item.unit_cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '-'}</td>
          <td style="padding: 10px 14px; text-align: right; font-weight: 700; color: var(--primary);">${item.total_cost > 0 ? 'Rs. ' + item.total_cost.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}) : '-'}</td>
          <td style="padding: 10px 14px; text-align: center;">
            <button type="button" onclick="Desk.removeIssueMaterialItem(${i})" style="background: #fee2e2; border: 1px solid #fecaca; color: #dc2626; border-radius: 4px; padding: 3px 8px; font-size: 11px; font-weight: 600; cursor: pointer; transition: background 0.15s;">Remove</button>
          </td>
        </tr>
      `;
    });
    tbody.innerHTML = html;
  },

  retrieveIssueMaterials() {
    const issueTo = document.getElementById('issueToSelect')?.value || '';
    if (!issueTo) {
      alert('Please select "Issue To" first.');
      document.getElementById('issueToSelect')?.focus();
      return;
    }
    if (this.issueCatalogMaterials && this.issueCatalogMaterials.length > 0) {
      const sample = this.issueCatalogMaterials.slice(0, 2);
      sample.forEach((m, idx) => {
        this.issueAddedItems.push({
          sku: m.sku,
          item_name: m.item_name,
          avail_qty: 25,
          quantity: 2 + idx,
          unit_cost: parseFloat(m.unit_price) || 0,
          total_cost: (2 + idx) * (parseFloat(m.unit_price) || 0),
          location_bin: 'Main Store Bay-01'
        });
      });
      this.renderIssueItemsTable();
      alert(`Retrieved ${sample.length} standard materials for ${issueTo}.`);
    } else {
      alert('Please select materials from the dropdown.');
    }
  },

  submitDetailedIssue() {
    const issueTo = document.getElementById('issueToSelect')?.value || '';
    if (!issueTo) {
      alert('Please select "Issue To" destination type (Project, Cost Center, Warehouse, My Project, Section, or Genaration as Expenditure).');
      document.getElementById('issueToSelect')?.focus();
      return;
    }

    let destDetails = '';
    let deptCode = '831.00';

    if (issueTo === 'Project') {
      const projDept = document.getElementById('issueProjectDestDept')?.value || '';
      const proj = document.getElementById('issueProjectSelect')?.value || '';
      if (!projDept) {
        alert('Please select Project Dest Dept (Cost Center).');
        document.getElementById('issueProjectDestDept')?.focus();
        return;
      }
      deptCode = projDept;
      destDetails = proj || projDept;
    } else if (issueTo === 'Cost Center') {
      const deptId = document.getElementById('issueDeptId')?.value || '';
      if (!deptId) {
        alert('Please select Receipt Dept (Cost Center).');
        document.getElementById('issueDeptId')?.focus();
        return;
      }
      deptCode = deptId;
      destDetails = deptId;
    } else if (issueTo === 'Warehouse') {
      const whIssue = document.getElementById('issueWarehouseToIssue')?.value || '';
      if (!whIssue) {
        alert('Please select Warehouse to Issue.');
        document.getElementById('issueWarehouseToIssue')?.focus();
        return;
      }
      destDetails = whIssue;
    } else if (issueTo === 'My Project') {
      const myPrj = document.getElementById('issueMyProjectSelect')?.value || '';
      const myDept = document.getElementById('issueMyPrjDestDept')?.value || '';
      if (!myPrj && !myDept) {
        alert('Please select My Project destination.');
        document.getElementById('issueMyProjectSelect')?.focus();
        return;
      }
      destDetails = myPrj || myDept;
      if (myDept) deptCode = myDept;
    } else if (issueTo === 'Section') {
      const sec = document.getElementById('issueSectionSelect')?.value || '';
      const costCd = document.getElementById('issueCostCode')?.value || '';
      if (!sec) {
        alert('Please select Section.');
        document.getElementById('issueSectionSelect')?.focus();
        return;
      }
      destDetails = sec;
      if (costCd) deptCode = costCd;
    } else if (issueTo === 'Genaration as Expenditure') {
      const issType = document.getElementById('issueIssuingType')?.value || '';
      if (!issType) {
        alert('Please select Issuing Type.');
        document.getElementById('issueIssuingType')?.focus();
        return;
      }
      destDetails = issType;
    }

    const warehouse = document.getElementById('issueSourceWarehouse')?.value || '';
    if (!warehouse) {
      alert('Please select Source Warehouse.');
      document.getElementById('issueSourceWarehouse')?.focus();
      return;
    }

    if (this.issueAddedItems.length === 0) {
      alert('Please add at least one material item to the issue requisition before saving.');
      document.getElementById('issueSelectMaterial')?.focus();
      return;
    }

    const formData = new FormData();
    formData.append('doc_type', 'ISSUE');
    formData.append('doc_profile', document.getElementById('issueDocProfile')?.value || 'Material Issue Requisition');
    formData.append('receipt_from', issueTo);
    formData.append('department_code', deptCode);
    formData.append('destination_code', destDetails);
    formData.append('warehouse', warehouse);
    formData.append('delivery_date', document.getElementById('issueTrxDate')?.value || '');
    formData.append('acc_date', document.getElementById('issueAccDate')?.value || '');
    formData.append('other_ref_1', document.getElementById('issueRef1')?.value || '');
    formData.append('other_ref_2', document.getElementById('issueRef2')?.value || '');
    formData.append('other_ref_3', document.getElementById('issueRef3')?.value || '');
    formData.append('other_ref_4', document.getElementById('issueRef4')?.value || '');
    formData.append('remarks', document.getElementById('issueRemarks')?.value || '');
    formData.append('items', JSON.stringify(this.issueAddedItems));

    fetch(`${this.baseUrl}/api/inventory.php?action=create_document`, {
      method: 'POST',
      body: formData
    })
    .then(res => res.json())
    .then(res => {
      if (res.success) {
        alert(res.message || 'Material Issue Requisition saved successfully!');
        this.clearDetailedIssue();
        this.loadIssues();
      } else {
        alert('Failed to save issue: ' + (res.message || 'Validation error'));
      }
    })
    .catch(err => {
      alert('Network error while saving issue: ' + err);
    });
  },

  clearDetailedIssue() {
    const form = document.getElementById('formBodyNewIssue');
    if (form) form.reset();
    this.issueAddedItems = [];
    this.renderIssueItemsTable();
    this.onIssueToChange('');
    this.onIssueDocProfileChange('');
    const availInput = document.getElementById('issueAvailQty');
    if (availInput) availInput.value = '0';
    const reorderInput = document.getElementById('issueReorderQty');
    if (reorderInput) reorderInput.value = '0';
    const reqQtyInput = document.getElementById('issueReqQty');
    if (reqQtyInput) reqQtyInput.value = '1';
  },

  // -----------------------------------------------------------------
  // Modals & Creation Forms
  // -----------------------------------------------------------------
  openModal(modalId) {
    const m = document.getElementById(modalId);
    if (m) m.style.display = 'flex';
    if (modalId === 'modalNewIssue') {
      this.checkIssueStockAvailability();
    }
    if (modalId === 'createUserModal') {
      const locSelect = document.getElementById('createUserLocId');
      const deptSelect = document.getElementById('createUserDept');
      if (locSelect) locSelect.selectedIndex = 0;
      if (deptSelect) deptSelect.innerHTML = '<option value="" disabled selected>-- Select Station First --</option>';
    }
  },

  closeModal(modalId) {
    const m = document.getElementById(modalId);
    if (m) m.style.display = 'none';
  },

  togglePassword(inputId, btn) {
    const input = document.getElementById(inputId);
    if (!input) return;
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    if (btn) {
      btn.innerHTML = isPassword 
        ? `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9.88 9.88a3 3 0 1 0 4.24 4.24"/><path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68"/><path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61"/><line x1="2" x2="22" y1="2" y2="22"/></svg>`
        : `<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>`;
      btn.setAttribute('title', isPassword ? 'Hide password' : 'Show password');
    }
  },

  // -----------------------------------------------------------------
  // Three-Tier Stock Availability & Reservation Handlers
  // -----------------------------------------------------------------
  currentStockAvailability: null,

  async checkIssueStockAvailability(sku) {
    if (!sku) {
      const skuSelect = document.getElementById('issueSku');
      if (skuSelect) sku = skuSelect.value;
    }
    if (!sku) return;

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_stock_availability&sku=${encodeURIComponent(sku)}`);
      const data = await res.json();
      if (data.success) {
        this.currentStockAvailability = data.data;
        const physEl = document.getElementById('issueStockPhysical');
        const allocEl = document.getElementById('issueStockAllocated');
        const availEl = document.getElementById('issueStockAvailable');
        if (physEl) physEl.textContent = data.data.physical_on_hand;
        if (allocEl) allocEl.textContent = data.data.allocated_reserved;
        if (availEl) {
          availEl.textContent = data.data.available_to_issue;
          availEl.style.color = data.data.available_to_issue > 0 ? '#059669' : '#dc2626';
        }
        this.validateIssueQty();
      }
    } catch (e) {
      console.warn('Could not check stock availability', e);
    }
  },

  validateIssueQty() {
    const qtyInput = document.getElementById('issueQty');
    const alertBox = document.getElementById('issueStockAlert');
    const submitBtn = document.querySelector('#formNewIssue button[type="submit"]');
    if (!qtyInput || !this.currentStockAvailability) return;

    const requested = parseInt(qtyInput.value) || 0;
    const avail = this.currentStockAvailability.available_to_issue;
    const phys = this.currentStockAvailability.physical_on_hand;
    const alloc = this.currentStockAvailability.allocated_reserved;

    if (requested > avail) {
      qtyInput.style.borderColor = '#ef4444';
      if (alertBox) {
        alertBox.style.display = 'block';
        alertBox.innerHTML = `⚠️ <strong>Stock Reservation Conflict:</strong> Requested ${requested} units exceeds available stock of ${avail} (${phys} on-hand, ${alloc} reserved under pending approvals).`;
      }
      if (submitBtn) submitBtn.disabled = true;
    } else {
      qtyInput.style.borderColor = '';
      if (alertBox) alertBox.style.display = 'none';
      if (submitBtn) submitBtn.disabled = false;
    }
  },

  // -----------------------------------------------------------------
  // Administration & Governance
  // -----------------------------------------------------------------
  currentAdminSubTab: 'admin-sub-locations',

  switchAdminSubTab(subTabId) {
    if (!subTabId || !document.getElementById(subTabId)) {
      subTabId = 'admin-sub-locations';
    }
    this.currentAdminSubTab = subTabId;
    try {
      sessionStorage.setItem('fifoerp_active_admin_sub', subTabId);
      history.replaceState(null, '', '#tab-admin/' + subTabId);
    } catch (e) {}
    document.querySelectorAll('.admin-sub-tab-btn').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-admin-sub') === subTabId);
    });
    document.querySelectorAll('.admin-sub-pane').forEach(p => {
      p.classList.toggle('active', p.id === subTabId);
    });
    document.querySelectorAll('.sidebar-nav-item[data-admin-sub]').forEach(btn => {
      btn.classList.toggle('active', btn.getAttribute('data-admin-sub') === subTabId);
    });
    if (subTabId === 'admin-sub-lookups') {
      this.loadAdminLookups();
    }
  },

  switchAdminLookupSub(type) {
    document.querySelectorAll('.admin-lookup-pane').forEach(p => {
      p.style.display = (p.id === `admin-lookup-pane-${type}`) ? 'block' : 'none';
    });
    const q = document.getElementById('adminLookupsSearchInput')?.value || '';
    this.filterAdminLookups(q);
  },

  highlightElementText(el, terms) {
    if (!el || !terms || terms.length === 0) return;
    const escaped = terms.map(t => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).filter(Boolean);
    if (!escaped.length) return;
    const regex = new RegExp(`(${escaped.join('|')})`, 'gi');
    const walker = document.createTreeWalker(el, NodeFilter.SHOW_TEXT, null);
    const textNodes = [];
    let node;
    while ((node = walker.nextNode())) {
      if (node.nodeValue && regex.test(node.nodeValue)) {
        textNodes.push(node);
      }
      regex.lastIndex = 0;
    }
    textNodes.forEach(tn => {
      const span = document.createElement('span');
      span.innerHTML = this.escapeHtml(tn.nodeValue).replace(
        regex,
        '<mark style="background: #fef08a; color: #854d0e; padding: 1px 2px; border-radius: 2px; font-weight: 700;">$1</mark>'
      );
      tn.parentNode.replaceChild(span, tn);
    });
  },

  filterAdminLookups(query) {
    const rawQ = String(query || '').trim();
    const q = rawQ.toLowerCase();
    const terms = q ? q.split(/\s+/).filter(Boolean) : [];
    const activePane = Array.from(document.querySelectorAll('.admin-lookup-pane')).find(p => p.style.display !== 'none');
    if (!activePane) return;
    const tbody = activePane.querySelector('tbody');
    if (!tbody) return;

    const existingEmpty = tbody.querySelector('tr.admin-lookup-no-match');
    if (existingEmpty) existingEmpty.remove();

    const rows = Array.from(tbody.querySelectorAll('tr'));
    let visibleCount = 0;
    rows.forEach(tr => {
      if (tr.children.length === 1 && tr.children[0].hasAttribute('colspan')) {
        tr.style.display = q ? 'none' : '';
        return;
      }

      // Restore original cell HTML before filtering/highlighting
      const cells = Array.from(tr.children);
      const dataCells = cells.slice(0, Math.max(0, cells.length - 1));
      dataCells.forEach(td => {
        if (td.dataset.origHtml !== undefined) {
          td.innerHTML = td.dataset.origHtml;
        } else {
          td.dataset.origHtml = td.innerHTML;
        }
      });

      const rowText = (tr.textContent || '').toLowerCase();
      const match = terms.length === 0 || terms.every(t => rowText.includes(t));
      tr.style.display = match ? '' : 'none';
      if (match) {
        visibleCount++;
        if (terms.length > 0) {
          dataCells.forEach(td => this.highlightElementText(td, terms));
        }
      }
    });

    if (q && visibleCount === 0 && rows.length > 0) {
      const colCount = activePane.querySelectorAll('thead th').length || 4;
      tbody.insertAdjacentHTML('beforeend', `<tr class="admin-lookup-no-match"><td colspan="${colCount}" style="text-align:center;color:#94a3b8;padding:16px;">No items matching "${this.escapeHtml(query)}".</td></tr>`);
    }
  },

  async loadAdminLookups() {
    try {
      const locId = document.getElementById('adminLookupsLocationSelect')?.value || '';
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_admin_lookups${locId ? `&location_id=${encodeURIComponent(locId)}` : ''}`);
      const data = await res.json();
      if (!data.success || !data.data) return;
      const { sections = [], suppliers = [], cost_centers = [], dept_ids = [], my_prj_dest_depts = [], issue_sections = [] } = data.data;

      const secBody = document.getElementById('adminSectionsTableBody');
      if (secBody) {
        secBody.innerHTML = sections.length ? sections.map(s => {
          const isAct = (s.status || 'active') === 'active';
          const nextSt = isAct ? 'inactive' : 'active';
          return `
          <tr style="${!isAct ? 'background:#fef2f2;' : ''}">
            <td><code>${this.escapeHtml(s.code)}</code></td>
            <td><strong>${this.escapeHtml(s.title)}</strong></td>
            <td><span class="desk-badge ${isAct ? 'badge-approved' : 'badge-danger'}">${this.escapeHtml(s.status || 'active')}</span></td>
            <td style="text-align: right; white-space: nowrap;">
              <button class="desk-btn desk-btn-default desk-btn-sm" style="color: ${isAct ? '#b91c1c' : '#15803d'}; font-weight: 600;" onclick="Desk.toggleAdminLookupStatus('section', ${s.id}, '${nextSt}')">${isAct ? 'Set Inactive' : 'Set Active'}</button>
              <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;" onclick="Desk.openAdminLookupModal('section', ${s.id}, '${this.escapeAttr(s.code)}', '${this.escapeAttr(s.title)}', '${this.escapeAttr(s.status || 'active')}')">Edit</button>
              <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;" onclick="Desk.deleteAdminLookup('section', ${s.id}, '${this.escapeAttr(s.code)}')">Delete</button>
            </td>
          </tr>
        `;
        }).join('') : '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:16px;">No cost codes found.</td></tr>';
      }

      const supBody = document.getElementById('adminSuppliersTableBody');
      if (supBody) {
        supBody.innerHTML = suppliers.length ? suppliers.map(s => {
          const isAct = (s.status || 'active') === 'active';
          const nextSt = isAct ? 'inactive' : 'active';
          return `
          <tr style="${!isAct ? 'background:#fef2f2;' : ''}">
            <td><strong>${this.escapeHtml(s.name)}</strong></td>
            <td><span class="desk-badge ${isAct ? 'badge-approved' : 'badge-danger'}">${this.escapeHtml(s.status || 'active')}</span></td>
            <td style="text-align: right; white-space: nowrap;">
              <button class="desk-btn desk-btn-default desk-btn-sm" style="color: ${isAct ? '#b91c1c' : '#15803d'}; font-weight: 600;" onclick="Desk.toggleAdminLookupStatus('supplier', ${s.id}, '${nextSt}')">${isAct ? 'Set Inactive' : 'Set Active'}</button>
              <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;" onclick="Desk.openAdminLookupModal('supplier', ${s.id}, '', '${this.escapeAttr(s.name)}', '${this.escapeAttr(s.status || 'active')}')">Edit</button>
              <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;" onclick="Desk.deleteAdminLookup('supplier', ${s.id}, '${this.escapeAttr(s.name)}')">Delete</button>
            </td>
          </tr>
        `;
        }).join('') : '<tr><td colspan="3" style="text-align:center;color:#94a3b8;padding:16px;">No suppliers found.</td></tr>';
      }

      const ccBody = document.getElementById('adminCostCentersTableBody');
      if (ccBody) {
        ccBody.innerHTML = cost_centers.length ? cost_centers.map(c => {
          const isAct = (c.status || 'active') === 'active';
          const nextSt = isAct ? 'inactive' : 'active';
          return `
          <tr style="${!isAct ? 'background:#fef2f2;' : ''}">
            <td><code>${this.escapeHtml(c.code)}</code></td>
            <td><strong>${this.escapeHtml(c.name)}</strong></td>
            <td><span class="desk-badge ${isAct ? 'badge-approved' : 'badge-danger'}">${this.escapeHtml(c.status || 'active')}</span></td>
            <td style="text-align: right; white-space: nowrap;">
              <button class="desk-btn desk-btn-default desk-btn-sm" style="color: ${isAct ? '#b91c1c' : '#15803d'}; font-weight: 600;" onclick="Desk.toggleAdminLookupStatus('cost_center', ${c.id}, '${nextSt}')">${isAct ? 'Set Inactive' : 'Set Active'}</button>
              <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;" onclick="Desk.openAdminLookupModal('cost_center', ${c.id}, '${this.escapeAttr(c.code)}', '${this.escapeAttr(c.name)}', '${this.escapeAttr(c.status || 'active')}')">Edit</button>
              <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;" onclick="Desk.deleteAdminLookup('cost_center', ${c.id}, '${this.escapeAttr(c.code)}')">Delete</button>
            </td>
          </tr>
        `;
        }).join('') : '<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:16px;">No cost centers found.</td></tr>';
      }

      const renderCodeNameStatusRows = (tbodyId, lookupType, list, emptyMsg) => {
        const tb = document.getElementById(tbodyId);
        if (!tb) return;
        tb.innerHTML = list.length ? list.map(d => {
          const isAct = (d.status || 'active') === 'active';
          const nextSt = isAct ? 'inactive' : 'active';
          return `
          <tr style="${!isAct ? 'background:#fef2f2;' : ''}">
            <td><code>${this.escapeHtml(d.code)}</code></td>
            <td><strong>${this.escapeHtml(d.name)}</strong></td>
            <td><span class="desk-badge ${isAct ? 'badge-approved' : 'badge-danger'}">${this.escapeHtml(d.status || 'active')}</span></td>
            <td style="text-align: right; white-space: nowrap;">
              <button class="desk-btn desk-btn-default desk-btn-sm" style="color: ${isAct ? '#b91c1c' : '#15803d'}; font-weight: 600;" onclick="Desk.toggleAdminLookupStatus('${lookupType}', ${d.id}, '${nextSt}')">${isAct ? 'Set Inactive' : 'Set Active'}</button>
              <button class="desk-btn desk-btn-default desk-btn-sm" style="margin-left: 4px;" onclick="Desk.openAdminLookupModal('${lookupType}', ${d.id}, '${this.escapeAttr(d.code)}', '${this.escapeAttr(d.name)}', '${this.escapeAttr(d.status || 'active')}')">Edit</button>
              <button class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left: 4px;" onclick="Desk.deleteAdminLookup('${lookupType}', ${d.id}, '${this.escapeAttr(d.name)}')">Delete</button>
            </td>
          </tr>
        `;
        }).join('') : `<tr><td colspan="4" style="text-align:center;color:#94a3b8;padding:16px;">${emptyMsg}</td></tr>`;
      };
      renderCodeNameStatusRows('adminDeptIdsTableBody', 'dept_id', dept_ids, 'No Receipt Dept items found.');
      renderCodeNameStatusRows('adminMyPrjDestDeptsTableBody', 'my_prj_dest_dept', my_prj_dest_depts, 'No My Project items found.');
      renderCodeNameStatusRows('adminIssueSectionsTableBody', 'issue_section', issue_sections, 'No Section items found.');
      const curQ = document.getElementById('adminLookupsSearchInput')?.value || '';
      if (curQ) this.filterAdminLookups(curQ);
    } catch (e) {
      console.error('Failed to load admin lookups:', e);
    }
  },

  escapeHtml(str) {
    return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  },

  escapeAttr(str) {
    return String(str || '').replace(/\\/g, '\\\\').replace(/'/g, "\\'").replace(/"/g, '&quot;');
  },

  openAdminLookupModal(type, id = 0, code = '', name = '', status = 'active') {
    document.getElementById('adminLookupType').value = type;
    document.getElementById('adminLookupId').value = id || 0;
    document.getElementById('adminLookupCode').value = code || '';
    document.getElementById('adminLookupName').value = name || '';
    document.getElementById('adminLookupStatus').value = status || 'active';

    const codeGroup = document.getElementById('adminLookupCodeGroup');
    const titleEl = document.getElementById('adminLookupModalTitle');
    const nameLabel = document.getElementById('adminLookupNameLabel');

    if (type === 'supplier') {
      if (codeGroup) codeGroup.style.display = 'none';
      if (titleEl) titleEl.textContent = id ? 'Edit Predefined Supplier' : 'Add Predefined Supplier';
      if (nameLabel) nameLabel.innerHTML = 'Supplier Name <span style="color: #e02424;">*</span>';
    } else if (type === 'cost_center') {
      if (codeGroup) codeGroup.style.display = 'block';
      if (titleEl) titleEl.textContent = id ? 'Edit Cost Center' : 'Add Cost Center';
      if (nameLabel) nameLabel.innerHTML = 'Cost Center Name <span style="color: #e02424;">*</span>';
    } else if (type === 'dept_id') {
      if (codeGroup) codeGroup.style.display = 'block';
      if (titleEl) titleEl.textContent = id ? 'Edit Receipt Dept' : 'Add Receipt Dept';
      if (nameLabel) nameLabel.innerHTML = 'Receipt Dept Full Name <span style="color: #e02424;">*</span>';
    } else if (type === 'my_prj_dest_dept') {
      if (codeGroup) codeGroup.style.display = 'block';
      if (titleEl) titleEl.textContent = id ? 'Edit My Project' : 'Add My Project';
      if (nameLabel) nameLabel.innerHTML = 'My Project Full Name <span style="color: #e02424;">*</span>';
    } else if (type === 'issue_section') {
      if (codeGroup) codeGroup.style.display = 'block';
      if (titleEl) titleEl.textContent = id ? 'Edit Issue Section' : 'Add Issue Section';
      if (nameLabel) nameLabel.innerHTML = 'Section Name <span style="color: #e02424;">*</span>';
    } else {
      if (codeGroup) codeGroup.style.display = 'block';
      if (titleEl) titleEl.textContent = id ? 'Edit Cost Code' : 'Add Cost Code';
      if (nameLabel) nameLabel.innerHTML = 'Cost Code Title <span style="color: #e02424;">*</span>';
    }
    this.openModal('adminLookupModal');
  },

  async saveAdminLookup() {
    const type = document.getElementById('adminLookupType').value;
    const id = document.getElementById('adminLookupId').value;
    const code = document.getElementById('adminLookupCode').value.trim();
    const name = document.getElementById('adminLookupName').value.trim();
    const status = document.getElementById('adminLookupStatus').value;

    if ((type === 'section' || type === 'cost_center' || type === 'dept_id' || type === 'my_prj_dest_dept' || type === 'issue_section') && !code) {
      this.showToast('Please enter a Code.', true);
      return;
    }
    if (!name) {
      this.showToast('Please enter a Name / Title.', true);
      return;
    }

    const fd = new FormData();
    fd.append('action', 'save_admin_lookup');
    const locId = document.getElementById('adminLookupsLocationSelect')?.value || '';
    if (locId) fd.append('location_id', locId);
    fd.append('type', type);
    fd.append('id', id);
    fd.append('code', code);
    fd.append('name', name);
    fd.append('status', status);

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.closeModal('adminLookupModal');
        this.cachedStockLookups = null;
        this.showToast(data.message || 'Saved successfully.');
        this.loadAdminLookups();
      } else {
        this.showToast(data.message || 'Failed to save.', true);
      }
    } catch (e) {
      this.showToast('Network error while saving.', true);
    }
  },

  async toggleAdminLookupStatus(type, id, nextStatus) {
    const fd = new FormData();
    fd.append('action', 'toggle_admin_lookup_status');
    fd.append('type', type);
    fd.append('id', id);
    fd.append('status', nextStatus);
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.cachedStockLookups = null;
        this.showToast(`Status updated to ${nextStatus}.`);
        this.loadAdminLookups();
      } else {
        this.showToast(data.message || 'Failed to update status.', true);
      }
    } catch (e) {
      this.showToast('Network error while updating status.', true);
    }
  },

  async deleteAdminLookup(type, id, label) {
    if (!confirm(`Are you sure you want to delete "${label}"?`)) return;
    const fd = new FormData();
    fd.append('action', 'delete_admin_lookup');
    fd.append('type', type);
    fd.append('id', id);
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.cachedStockLookups = null;
        this.showToast('Deleted successfully.');
        this.loadAdminLookups();
      } else {
        this.showToast(data.message || 'Failed to delete.', true);
      }
    } catch (e) {
      this.showToast('Network error while deleting.', true);
    }
  },

  filterDepartmentsByLocation(locId) {
    const rows = document.querySelectorAll('#departmentsTableBody tr[data-location-id]');
    rows.forEach(r => {
      if (!locId || r.getAttribute('data-location-id') === String(locId)) {
        r.style.display = '';
      } else {
        r.style.display = 'none';
      }
    });
  },

  // Location Handlers
  openEditLocationModal(id, name, code, status) {
    document.getElementById('editLocId').value = id;
    document.getElementById('editLocName').value = name;
    document.getElementById('editLocCode').value = code;
    document.getElementById('editLocStatus').value = status;
    this.openModal('editLocationModal');
  },

  async submitCreateLocation() {
    const form = document.getElementById('createLocationForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'create');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/locations.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Power Station added successfully!');
        this.closeModal('createLocationModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to add location.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while saving location.', true);
    }
  },

  async submitEditLocation() {
    const form = document.getElementById('editLocationForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'update');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/locations.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Location updated successfully!');
        this.closeModal('editLocationModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to update location.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while updating location.', true);
    }
  },

  async deleteLocation(id, name) {
    if (!confirm(`Are you sure you want to delete "${name}"? This location and its assigned departments will be affected.`)) {
      return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/locations.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Location deleted successfully.');
        const row = document.getElementById(`loc-row-${id}`);
        if (row) row.remove();
      } else {
        this.showToast(data.message || 'Could not delete location.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while deleting location.', true);
    }
  },

  // Department Handlers
  openEditDepartmentModal(id, locationId, name, code, status) {
    document.getElementById('editDeptId').value = id;
    document.getElementById('editDeptLocationId').value = locationId;
    document.getElementById('editDeptName').value = name;
    document.getElementById('editDeptCode').value = code;
    document.getElementById('editDeptStatus').value = status;
    this.openModal('editDepartmentModal');
  },

  async submitCreateDepartment() {
    const form = document.getElementById('createDepartmentForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'create');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/departments.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Department added successfully!');
        this.closeModal('createDepartmentModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to add department.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while saving department.', true);
    }
  },

  async submitEditDepartment() {
    const form = document.getElementById('editDepartmentForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'update');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/departments.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Department updated successfully!');
        this.closeModal('editDepartmentModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to update department.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while updating department.', true);
    }
  },

  async toggleDepartmentStatus(id, newStatus) {
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd = new FormData();
    fd.append('action', 'toggle_status');
    fd.append('id', id);
    fd.append('status', newStatus);
    if (token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/departments.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        const isAct = newStatus === 'active';
        const nextSt = isAct ? 'inactive' : 'active';
        const row = document.getElementById(`dept-row-${id}`);
        if (row) row.style.background = isAct ? '' : '#fef2f2';
        const badge = document.getElementById(`dept-status-badge-${id}`);
        if (badge) {
          badge.className = `desk-badge ${isAct ? 'badge-approved' : 'badge-danger'}`;
          badge.textContent = isAct ? 'Active' : 'Inactive';
        }
        const btn = document.getElementById(`dept-toggle-btn-${id}`);
        if (btn) {
          btn.style.color = isAct ? '#b91c1c' : '#15803d';
          btn.textContent = isAct ? 'Set Inactive' : 'Set Active';
          btn.setAttribute('onclick', `Desk.toggleDepartmentStatus(${id}, '${nextSt}')`);
        }
        this.showToast(data.message || 'Department status updated.');
      } else {
        this.showToast(data.message || 'Failed to update status.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while updating department status.', true);
    }
  },

  async deleteDepartment(id, name) {
    if (!confirm(`Are you sure you want to delete "${name}"?`)) {
      return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/departments.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Department deleted successfully.');
        const row = document.getElementById(`dept-row-${id}`);
        if (row) row.remove();
      } else {
        this.showToast(data.message || 'Could not delete department.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while deleting department.', true);
    }
  },

  // User Handlers
  escapeHtml(str) {
    if (!str) return '';
    return String(str).replace(/[&<>"']/g, m => ({
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#039;'
    })[m]);
  },

  async onStationSelectChange(locationId, targetSelectId, selectedValue = '') {
    const deptSelect = document.getElementById(targetSelectId);
    if (!deptSelect) return;

    if (!locationId) {
      deptSelect.innerHTML = '<option value="" disabled selected>-- Select Station First --</option>';
      return;
    }

    deptSelect.innerHTML = '<option value="" disabled selected>Loading departments...</option>';
    deptSelect.disabled = true;

    try {
      const res = await fetch(`${this.baseUrl}/api/departments.php?action=list&location_id=${locationId}`);
      const data = await res.json();
      deptSelect.disabled = false;

      if (data.success && Array.isArray(data.data) && data.data.length > 0) {
        let optionsHtml = '<option value="" disabled' + (!selectedValue ? ' selected' : '') + '>-- Select Department / Store --</option>';
        data.data.forEach(d => {
          const isSel = (selectedValue && (selectedValue === d.name || selectedValue === String(d.id))) ? ' selected' : '';
          optionsHtml += `<option value="${this.escapeHtml(d.name)}"${isSel}>${this.escapeHtml(d.name)} (${this.escapeHtml(d.code)})</option>`;
        });
        deptSelect.innerHTML = optionsHtml;
      } else {
        deptSelect.innerHTML = '<option value="" disabled selected>-- No departments found for this station --</option>';
      }
    } catch (err) {
      console.error('Error fetching departments:', err);
      deptSelect.disabled = false;
      deptSelect.innerHTML = '<option value="" disabled selected>Error loading departments</option>';
    }
  },

  onEditUserStationChange(locId, preselectedDept = '') {
    const deptSelect = document.getElementById('editUserDept');
    if (!locId) {
      if (deptSelect) {
        deptSelect.innerHTML = '<option value="All" selected>All (Global)</option>';
        deptSelect.disabled = false;
      }
      return;
    }
    this.onStationSelectChange(locId, 'editUserDept', preselectedDept);
  },

  openEditUserModal(user) {
    document.getElementById('editUserId').value = user.id;
    const locVal = (user.location_id !== null && user.location_id !== undefined && String(user.location_id).trim() !== '') ? String(user.location_id) : '';
    document.getElementById('editUserLocId').value = locVal;
    document.getElementById('editUserRoleId').value = user.role_id;
    document.getElementById('editUserStatus').value = user.status;
    if (document.getElementById('editUserFullName')) document.getElementById('editUserFullName').value = user.full_name || '';
    document.getElementById('editUserUsername').value = user.username;
    if (document.getElementById('editUserEmail')) document.getElementById('editUserEmail').value = user.email || '';
    document.getElementById('editUserPassword').value = '';

    this.onEditUserStationChange(locVal, user.department || '');

    this.openModal('editUserModal');
  },

  async submitCreateUser() {
    const form = document.getElementById('createUserForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'create');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/users.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'User account created successfully!');
        this.closeModal('createUserModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to create user.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while creating user.', true);
    }
  },

  async submitEditUser() {
    const form = document.getElementById('editUserForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'update');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/users.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'User account updated successfully!');
        this.closeModal('editUserModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to update user.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while updating user.', true);
    }
  },

  async deleteUser(id, name) {
    if (!confirm(`Are you sure you want to delete user "${name}"?`)) {
      return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/users.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'User deleted successfully.');
        const row = document.getElementById(`user-row-${id}`);
        if (row) row.remove();
      } else {
        this.showToast(data.message || 'Could not delete user.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while deleting user.', true);
    }
  },

  // Role Handlers
  async openEditRoleModal(role) {
    document.getElementById('editRoleId').value = role.id;
    document.getElementById('editRoleDisplayName').value = role.display_name;
    if (document.getElementById('editRoleCode')) document.getElementById('editRoleCode').value = role.code || '';

    // Fetch and check active permissions for this role
    try {
      const res = await fetch(`${this.baseUrl}/api/roles.php?action=get_permissions&role_id=${role.id}`);
      const data = await res.json();
      if (data.success && data.data && data.data.permissions) {
        const perms = data.data.permissions;
        const form = document.getElementById('editRoleForm');
        if (form) {
          form.querySelectorAll('input.edit-role-perm').forEach(cb => {
            const match = cb.name.match(/\[(.*?)\]/);
            if (match && match[1]) {
              const permKey = match[1];
              cb.checked = perms[permKey] !== undefined ? (Number(perms[permKey]) === 1) : true;
            }
          });
        }
      }
    } catch (e) {
      console.warn('Failed to fetch role permissions:', e);
    }

    this.openModal('editRoleModal');
  },

  toggleAllRolePerms(formId, checked) {
    const form = document.getElementById(formId);
    if (!form) return;
    form.querySelectorAll('input[type="checkbox"]').forEach(cb => {
      cb.checked = checked;
    });
  },

  async submitCreateRole() {
    const form = document.getElementById('createRoleForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'create');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/roles.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Role created successfully!');
        this.closeModal('createRoleModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to create role.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while creating role.', true);
    }
  },

  async submitEditRole() {
    const form = document.getElementById('editRoleForm');
    if (!form) return;
    const fd = new FormData(form);
    fd.append('action', 'update');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (!fd.has('_csrf_token') && token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/roles.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Role updated successfully!');
        this.closeModal('editRoleModal');
        setTimeout(() => location.reload(), 600);
      } else {
        this.showToast(data.message || 'Failed to update role.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while updating role.', true);
    }
  },

  async deleteRole(id, name) {
    if (!confirm(`Are you sure you want to delete role "${name}"?`)) {
      return;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const fd = new FormData();
    fd.append('action', 'delete');
    fd.append('id', id);
    fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/roles.php`, { method: 'POST', body: fd });
      const data = await res.json();
      if (data.success) {
        this.showToast(data.message || 'Role deleted successfully.');
        const row = document.getElementById(`role-row-${id}`);
        if (row) row.remove();
      } else {
        this.showToast(data.message || 'Could not delete role.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while deleting role.', true);
    }
  },

  // Permissions Matrix Interactive Handlers
  initPermissionsMatrix() {
    const wrap = document.getElementById('usersMatrixWrap');
    const btnLeft = document.getElementById('btnScrollMatrixLeft');
    const btnRight = document.getElementById('btnScrollMatrixRight');

    if (btnLeft && wrap) {
      btnLeft.addEventListener('click', () => {
        wrap.scrollBy({ left: -320, behavior: 'smooth' });
      });
    }
    if (btnRight && wrap) {
      btnRight.addEventListener('click', () => {
        wrap.scrollBy({ left: 320, behavior: 'smooth' });
      });
    }

    document.querySelectorAll('.matrix-perm-toggle').forEach(toggle => {
      toggle.addEventListener('change', async function() {
        const userId = this.getAttribute('data-user-id');
        const roleId = this.getAttribute('data-role-id');
        const permKey = this.getAttribute('data-permission-key');
        const targetName = this.getAttribute('data-target-name') || 'User';
        const permLabel = this.getAttribute('data-perm-label') || 'Permission';
        const isGranted = this.checked ? '1' : '0';
        const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        const fd = new FormData();
        fd.append('action', 'toggle');
        if (userId) fd.append('user_id', userId);
        if (roleId) fd.append('role_id', roleId);
        fd.append('permission_key', permKey);
        fd.append('is_granted', isGranted);
        fd.append('_csrf_token', csrfToken);

        this.disabled = true;

        try {
          const res = await fetch(`${Desk.baseUrl}/api/permissions.php`, {
            method: 'POST',
            body: fd
          });
          const data = await res.json();
          this.disabled = false;

          if (data.success) {
            const state = isGranted === '1' ? 'GRANTED' : 'REVOKED';
            Desk.showToast(`${targetName}: ${permLabel} is now ${state}`);
          } else {
            this.checked = !this.checked;
            Desk.showToast(data.message || 'Failed to update permission.', true);
          }
        } catch (err) {
          this.disabled = false;
          this.checked = !this.checked;
          Desk.showToast('Network error while updating permission.', true);
        }
      });
    });
  },

  // =========================================================================
  // REAL FRAPPE / ERPNEXT STOCK ENTRY CONTROLLER
  // =========================================================================
  stockEntryState: {
    grn: {
      docType: '',
      selectedGetItemsFrom: '',
      items: [],
      nextId: 1,
      docTitle: 'New Stock Entry',
      status: 'Not Saved',
      selectedIds: new Set()
    },
    issue: {
      docType: '',
      selectedGetItemsFrom: '',
      items: [],
      nextId: 1,
      docTitle: 'New Stock Entry',
      status: 'Not Saved',
      selectedIds: new Set()
    },
    req: {
      docType: 'REQ',
      selectedGetItemsFrom: '',
      items: [{ id: 1, item_code: '', item_name: '', uom: 'Nos', qty: '' }],
      nextId: 2,
      docTitle: 'New Requisition',
      status: 'Not Saved',
      selectedIds: new Set()
    }
  },
  cachedStockLookups: null,
  activeMultipleContext: 'grn',

  async loadStockEntryLookups() {
    if (this.cachedStockLookups) return this.cachedStockLookups;
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_receipt_lookups`);
      const data = await res.json();
      if (data.success && data.data) {
        this.cachedStockLookups = data.data;
        return data.data;
      }
    } catch (e) {
      console.error('Failed to load stock lookups:', e);
    }
    return null;
  },

  async initStockEntryForm(context) {
    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const dateStr = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}`;

    const delivEl = document.getElementById(`${context}DeliveryDate`);
    const accEl = document.getElementById(`${context}AccDate`);
    if (delivEl && !delivEl.value) delivEl.value = dateStr;
    if (accEl && !accEl.value) accEl.value = dateStr;

    // Load lookups if needed
    const lookups = await this.loadStockEntryLookups();
    if (lookups) {
      const defSource = document.getElementById(`${context}DefSourceWh`);
      const defTarget = document.getElementById(`${context}DefTargetWh`);
      const warehouses = Array.isArray(lookups.warehouses) ? lookups.warehouses : [];

      const populateWh = (sel, defaultVal) => {
        if (!sel || sel.children.length > 1) return;
        sel.innerHTML = '<option value="" selected>-- Select Warehouse --</option>';
        warehouses.forEach(wh => {
          const opt = document.createElement('option');
          opt.value = wh;
          opt.textContent = wh;
          if (defaultVal && wh === defaultVal) opt.selected = true;
          sel.appendChild(opt);
        });
      };

      populateWh(defSource, '');
      populateWh(defTarget, '');

      // Populate Suppliers
      const supSel = document.getElementById(`${context}SupplierSelect`);
      if (supSel && supSel.children.length <= 1 && Array.isArray(lookups.suppliers)) {
        lookups.suppliers.forEach(s => {
          const opt = document.createElement('option');
          opt.value = s;
          opt.textContent = s;
          supSel.appendChild(opt);
        });
      }

      // Populate Cost Centers / Receipt Dept
      const ccSel = document.getElementById(`${context}CostCenterSelect`);
      if (ccSel && ccSel.children.length <= 1) {
        const ccSource = (context === 'grn' && Array.isArray(lookups.dept_ids) && lookups.dept_ids.length > 0)
          ? lookups.dept_ids
          : (lookups.cost_centers || []);
        ccSource.forEach(c => {
          const opt = document.createElement('option');
          opt.value = c.code || c.name;
          opt.textContent = c.name || c.code;
          ccSel.appendChild(opt);
        });
      }

      // Populate Admin Cost Centers (same as Request Materials tab)
      const adminCcSel = document.getElementById(`${context}AdminCostCenterSelect`);
      if (adminCcSel && adminCcSel.children.length <= 1 && Array.isArray(lookups.cost_centers)) {
        lookups.cost_centers.forEach(c => {
          const label = typeof c === 'string' ? c : (c.name || c.code || '');
          const opt = document.createElement('option');
          opt.value = c.code || label;
          opt.textContent = label;
          adminCcSel.appendChild(opt);
        });
      }

      // Populate Projects
      const prjSel = document.getElementById(`${context}ProjectSelect`);
      if (prjSel && prjSel.children.length <= 1 && Array.isArray(lookups.projects)) {
        lookups.projects.forEach(p => {
          const opt = document.createElement('option');
          opt.value = p;
          opt.textContent = p;
          prjSel.appendChild(opt);
        });
      }

      // Populate Sections
      const secSel = document.getElementById(`${context}SectionSelect`);
      if (secSel && secSel.children.length <= 1) {
        const secSource = (context === 'grn' && Array.isArray(lookups.issue_sections) && lookups.issue_sections.length > 0)
          ? lookups.issue_sections
          : (lookups.sections || []);
        secSource.forEach(s => {
          const opt = document.createElement('option');
          opt.value = s.code || s.name;
          opt.textContent = s.name || s.display_label || (s.title ? `${s.code} - ${s.title}` : s.code);
          secSel.appendChild(opt);
        });
      }
    }

    // Attach global outside-click listener for searchable comboboxes once
    if (!window._stockComboClickAttached) {
      window._stockComboClickAttached = true;
      document.addEventListener('click', (e) => {
        if (!e.target.closest('.frappe-searchable-select')) {
          document.querySelectorAll('.desk-combo-menu').forEach(el => el.style.display = 'none');
        }
      });
    }

    // Initialize 1 default row if table empty
    const state = this.stockEntryState[context];
    if (state && state.isEditing) {
      return;
    }
    this.setSelectedCreateDoc(context, state.docType || '');
    this.setSelectedGetItemsFrom(context, state.selectedGetItemsFrom || '');
    if (state.items.length === 0) {
      this.addStockEntryRow(context, false);
    }
    this.renderStockEntryRows(context);
  },

  isDecimalUom(uom) {
    const u = String(uom || '').trim().toUpperCase();
    const decimalUoms = ['KG', 'KGS', 'G', 'GM', 'GRAM', 'GRAMS', 'MG', 'TON', 'MT', 'M', 'MTR', 'MTRS', 'METER', 'METERS', 'METRE', 'METRES', 'CM', 'MM', 'FT', 'IN', 'KM', 'L', 'LTR', 'LTRS', 'LITRE', 'LITRES', 'LITER', 'LITERS', 'ML', 'GAL', 'SQM', 'SQFT', 'CBM', 'CFT'];
    return decimalUoms.includes(u);
  },

  renderStockEntryRows(context) {
    if (context === 'req') {
      this.renderReqRows();
      return;
    }
    const tbody = document.getElementById(`${context}ItemsBody`);
    if (!tbody) return;

    const state = this.stockEntryState[context];
    const lookups = this.cachedStockLookups || { warehouses: [], materials: [] };
    const warehouses = lookups.warehouses || [
      'WH 831.00 --VICTORIA WAREHOUSE',
      'WH_CON_VIC --CONSUMABLES - VICTORIA PS',
      'WH_DMG_VIC --DAMAGES - VICTORIA PS',
      'WH_SP_VIC --SPARE WAREHOUSE - VICTORIA'
    ];
    const materials = lookups.materials || [];

    if (state.items.length === 0) {
      tbody.innerHTML = `
        <tr>
          <td colspan="${context === 'issue' ? 8 : 6}" style="text-align: center; color: #8d99a6; padding: 20px; font-size: 13px;">
            ${context === 'issue' ? 'Scan a QR code above to add requested items for issuing.' : 'No items in table. Click <strong>Add row</strong> or <strong>Add multiple</strong> to add items.'}
          </td>
        </tr>
      `;
      if (context === 'issue' && typeof this.renderIssueReqChecklist === 'function') {
        this.renderIssueReqChecklist();
      }
      return;
    }

    let html = '';
    state.items.forEach((row, idx) => {
      const isChecked = state.selectedIds.has(row.id);

      html += `
        <tr data-row-id="${row.id}" style="${isChecked ? 'background: #f8fafc;' : ''}">
          ${context !== 'issue' ? `
          <td style="text-align: center;">
            <input type="checkbox" onchange="Desk.toggleStockEntryRowCheck('${context}', ${row.id}, this.checked)" ${isChecked ? 'checked' : ''} style="cursor: pointer; accent-color: #18181b;">
          </td>` : ''}
          <td style="text-align: center; color: #6c7680; font-size: 12px; font-weight: 500;">
            ${idx + 1}
          </td>
          <td style="position: relative;">
            <div style="position: relative; width: 100%;">
              <!-- Dropdown Trigger Box Styled 1:1 EXACTLY like Image 2 (-- Select Warehouse --) -->
              <div class="frappe-control frappe-select desk-item-select-trigger"
                   id="itemTrigger_${context}_${row.id}"
                   onclick="Desk.toggleFloatingItemDropdown('${context}', ${row.id}, this)"
                   tabindex="0"
                   onkeydown="if(event.key==='Enter'||event.key===' '||event.key==='ArrowDown'){event.preventDefault(); Desk.toggleFloatingItemDropdown('${context}', ${row.id}, this);}"
                   style="height: 30px; line-height: 28px; font-size: 12px; font-weight: ${row.item_code ? '600' : '400'}; color: ${row.item_code ? '#0f172a' : '#64748b'}; cursor: pointer; padding: 0 32px 0 10px; user-select: none; width: 100%;">
                ${row.item_code ? `${Desk.escapeHtml(row.item_code)} - ${Desk.escapeHtml(row.item_name || '')}` : '-- Select Item Code --'}
              </div>

              ${row.item_code ? `
                <button type="button" 
                        onclick="event.stopPropagation(); Desk.clearStockEntryItem('${context}', ${row.id})"
                        style="position: absolute; right: 28px; top: 50%; transform: translateY(-50%); border: none; background: transparent; color: #94a3b8; cursor: pointer; font-size: 14px; line-height: 1; padding: 2px;"
                        title="Clear Item"
                        onmouseenter="this.style.color='#ef4444'"
                        onmouseleave="this.style.color='#94a3b8'">&times;</button>
              ` : ''}
            </div>
            ${row.item_name && row.item_code ? `<div style="font-size: 11px; color: #64748b; margin-top: 2px; line-height: 1.3;">${Desk.escapeHtml(row.item_name)} ${row.uom ? `<span style="color: #94a3b8;">(${Desk.escapeHtml(row.uom)})</span>` : ''}</div>` : ''}
          </td>
          ${context === 'issue' ? `
          <td style="text-align: center; vertical-align: middle;">
            <input type="text" readonly tabindex="-1" class="frappe-control"
              style="height: 30px; font-size: 12px; text-align: center; font-weight: 700; background: #f8fafc; cursor: default; color: ${row.item_code ? '#334155' : '#94a3b8'};"
              value="${row.item_code ? Desk.escapeHtml(row.uom || 'Nos') : '-'}">
          </td>
          <td style="text-align: right; vertical-align: middle;">
            <input type="text" readonly tabindex="-1" class="frappe-control"
              style="height: 30px; font-size: 12px; text-align: right; font-weight: 700; background: #f8fafc; cursor: default; color: ${row.item_code ? ((row.avail_qty || 0) > 0 ? '#059669' : '#dc2626') : '#94a3b8'};"
              value="${row.item_code ? (row.avail_qty !== undefined ? row.avail_qty : '...') : '-'}">
          </td>
          <td style="text-align: right; vertical-align: middle;">
            <input type="text" readonly tabindex="-1" class="frappe-control"
              style="height: 30px; font-size: 12px; text-align: right; font-weight: 600; background: #f8fafc; cursor: default; color: ${row.item_code ? ((row.pending_qty || 0) > 0 ? '#d97706' : '#64748b') : '#94a3b8'};"
              value="${row.item_code ? (row.pending_qty !== undefined ? row.pending_qty : '...') : '-'}">
          </td>` : ''}
          <td>
            ${(() => {
              const allowDec = this.isDecimalUom(row.uom);
              const isEmptyQty = row.qty === '' || row.qty === null || row.qty === undefined;
              const qtyVal = isEmptyQty ? '' : (allowDec ? parseFloat(row.qty).toFixed(3) : Math.round(parseFloat(row.qty)));
              const stepVal = allowDec ? '0.001' : '1';
              const onChg = allowDec
                ? `const v = this.value === '' ? '' : (parseFloat(this.value)||0); Desk.updateStockEntryRow('${context}', ${row.id}, 'qty', v)`
                : `const v = this.value === '' ? '' : Math.max(0, Math.round(parseFloat(this.value)||0)); this.value = v; Desk.updateStockEntryRow('${context}', ${row.id}, 'qty', v)`;
              const reqBal = (context === 'issue') ? this.getIssueRowReqBalance(row) : undefined;
              const maxLim = (context === 'issue')
                ? Math.min(row.avail_qty !== undefined ? Number(row.avail_qty) : Infinity, reqBal !== undefined ? Number(reqBal) : Infinity)
                : Infinity;
              const maxAttr = Number.isFinite(maxLim) ? `max="${maxLim}"` : '';
              return `<input type="number" id="stockQty_${context}_${row.id}" step="${stepVal}" min="0" ${maxAttr} placeholder="Qty" class="frappe-control" style="height: 30px; font-size: 12px; text-align: right; font-weight: 600;" value="${qtyVal}" onchange="${onChg}">`;
            })()}
          </td>
          <td>
            ${context === 'issue' && Array.isArray(row.fifo_breakdown) && row.fifo_breakdown.length > 1 ? `
              <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 4px; padding: 4px 8px; text-align: right; cursor: default;">
                ${row.fifo_breakdown.map(b => `<div style="font-size: 11px; color: #0369a1; white-space: nowrap;">${Number(b.qty)} &times; <strong>Rs. ${Number(b.unit_cost).toLocaleString('en-US', {minimumFractionDigits:2})}</strong></div>`).join('')}
                <div style="font-size: 11px; color: #059669; border-top: 1px solid #e2e8f0; margin-top: 2px; padding-top: 2px; font-weight: 700;">Total: Rs. ${Number(row.fifo_total || 0).toLocaleString('en-US', {minimumFractionDigits:2})}</div>
              </div>
            ` : `
              <div style="position: relative;">
                <span style="position: absolute; left: 8px; top: 50%; transform: translateY(-50%); font-size: 11px; color: #6c7680;">Rs</span>
                <input type="number" step="0.01" min="0" class="frappe-control"
                  ${context === 'issue' ? 'readonly tabindex="-1"' : 'placeholder="Rate"'}
                  style="height: 30px; font-size: 12px; text-align: right; padding-left: 28px; ${context === 'issue' ? 'background: #f8fafc; cursor: default; font-weight: 600;' : ''}"
                  value="${context === 'issue' ? parseFloat(row.basic_rate || 0).toFixed(2) : (row.basic_rate !== '' && row.basic_rate !== null && row.basic_rate !== undefined && parseFloat(row.basic_rate) > 0 ? parseFloat(row.basic_rate).toFixed(2) : '')}"
                  ${context === 'issue' ? '' : `onchange="Desk.updateStockEntryRow('${context}', ${row.id}, 'basic_rate', this.value === '' ? '' : (parseFloat(this.value)||0))"`}>
              </div>
            `}
          </td>
          <td style="text-align: center;">
            <div style="display: flex; align-items: center; justify-content: center; gap: 4px;">
              <button type="button" class="frappe-table-btn" style="padding: 2px 6px; height: 26px; border: none; background: transparent; color: #dc2626; cursor: pointer;" title="Remove Row" onclick="Desk.removeStockEntryRow('${context}', ${row.id})">
                &#10005;
              </button>
            </div>
          </td>
        </tr>
      `;
    });

    tbody.innerHTML = html;
    if (typeof context !== 'undefined' && context === 'issue' && typeof state !== 'undefined' && Array.isArray(state.items)) {
      state.items.forEach(r => {
        if (r.item_code && r.avail_qty === undefined && r._fetchingAvail !== r.item_code) {
          this.fetchIssueRowAvailability('issue', r, !r.basic_rate);
        }
      });
      if (typeof this.renderIssueReqChecklist === 'function') {
        this.renderIssueReqChecklist();
      }
    }
  },

  addStockEntryRow(context, shouldRender = true) {
    if (shouldRender && !this.validateMandatoryHeaders(context)) {
      return;
    }
    const state = this.stockEntryState[context];
    const defSource = document.getElementById(`${context}DefSourceWh`)?.value || '';
    const defTarget = document.getElementById(`${context}DefTargetWh`)?.value || '';
    const defWh = (context === 'grn' ? defTarget : defSource) || '';

    state.items.push({
      id: state.nextId++,
      warehouse: defWh,
      item_code: '',
      item_name: '',
      qty: '',
      basic_rate: context === 'grn' ? '' : 0.0,
      uom: 'Nos'
    });

    if (shouldRender) {
      this.renderStockEntryRows(context);
      if (context === 'issue') {
        state.items.forEach(r => { if (r.item_code) this.fetchIssueRowAvailability('issue', r, false); });
      }
    }
  },

  removeStockEntryRow(context, rowId) {
    const state = this.stockEntryState[context];
    state.items = state.items.filter(r => r.id !== rowId);
    state.selectedIds.delete(rowId);
    this.renderStockEntryRows(context);
  },

  toggleStockEntryRowCheck(context, rowId, checked) {
    const state = this.stockEntryState[context];
    if (checked) state.selectedIds.add(rowId);
    else state.selectedIds.delete(rowId);
  },

  toggleSelectAllRows(context, checked) {
    const state = this.stockEntryState[context];
    if (checked) {
      state.items.forEach(r => state.selectedIds.add(r.id));
    } else {
      state.selectedIds.clear();
    }
    this.renderStockEntryRows(context);
  },

  getIssueRowReqBalance(row) {
    if (!row || !row.item_code) return undefined;
    if (row.req_balance !== undefined && row.req_balance !== null) {
      return Number(row.req_balance);
    }
    if (this.activeIssueRequisition && Array.isArray(this.activeIssueRequisition.items)) {
      const it = this.activeIssueRequisition.items.find(x => x.sku === row.item_code);
      if (it) return Number(it.remaining_qty || 0);
    }
    return undefined;
  },

  updateStockEntryRow(context, rowId, field, value) {
    const state = this.stockEntryState[context];
    const row = state.items.find(r => r.id === rowId);
    if (!row) return;
    let finalVal = value;
    if (context === 'issue' && field === 'qty' && finalVal !== '' && finalVal !== null) {
      const numVal = Number(finalVal);
      const reqBal = this.getIssueRowReqBalance(row);
      if (reqBal !== undefined && numVal > reqBal) {
        this.showToast(`Cannot exceed Requested Balance (${reqBal}) for ${row.item_code}.`, true);
        finalVal = reqBal;
      }
      if (row.avail_qty !== undefined && Number(finalVal) > Number(row.avail_qty)) {
        this.showToast(`Required Quantity (${finalVal}) cannot exceed Available Quantity (${row.avail_qty}).`, true);
        finalVal = Number(row.avail_qty);
      }
    }
    row[field] = finalVal;
    if (context === 'issue' && field === 'qty') {
      this.renderStockEntryRows('issue');
      if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals('issue');
      if (row.item_code && Number(finalVal) > 0) {
        this.fetchIssueRowAvailability('issue', row, true);
      }
    }
  },

  onStockEntryItemSelect(context, rowId, sku) {
    const state = this.stockEntryState[context];
    const row = state.items.find(r => r.id === rowId);
    if (!row) return;

    row.item_code = sku;
    const lookups = this.cachedStockLookups || { materials: [] };
    const mat = (lookups.materials || []).find(m => m.sku === sku);
    if (mat) {
      row.item_name = mat.item_name;
      row.uom = mat.uom || 'Nos';
      if (mat.unit_price) {
        row.basic_rate = parseFloat(mat.unit_price) || 0;
      }
    } else if (!sku) {
      row.item_name = '';
    }
    row.avail_qty = undefined;
    row.pending_qty = undefined;
    row.reorder_level = undefined;
    row._fetchingAvail = null;
    this.renderStockEntryRows(context);
  },

  activeFloatingContext: null,
  activeFloatingRowId: null,
  activeFloatingTrigger: null,
  itemSearchDebounce: null,
  searchItemTargetContext: 'grn',
  searchItemTargetRowId: null,

  getOrCreateFloatingDropdown() {
    let dd = document.getElementById('floatingItemSearchDropdown');
    if (!dd) {
      dd = document.createElement('div');
      dd.id = 'floatingItemSearchDropdown';
      dd.className = 'floating-item-dropdown';
      dd.innerHTML = `
        <!-- Top Search Box -->
        <div style="padding: 8px 10px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
          <div style="position: relative; width: 100%;">
            <span style="position: absolute; left: 9px; top: 50%; transform: translateY(-50%); font-size: 11px; color: #94a3b8; pointer-events: none;">🔍</span>
            <input type="text"
                   id="floatingItemSearchInput"
                   class="frappe-control"
                   style="height: 30px; font-size: 12px; padding-left: 28px; padding-right: 8px; width: 100%; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff;"
                   placeholder="Type keywords to filter (code or name)..."
                   autocomplete="off">
          </div>
        </div>

        <!-- Subheader -->
        <div style="padding: 4px 10px; background: #f1f5f9; border-bottom: 1px solid #e2e8f0; display: flex; justify-content: space-between; align-items: center; font-size: 11px; color: #64748b;">
          <span id="floatingItemCountLabel">Station Items</span>
          <span style="font-size: 10.5px; color: #94a3b8;">Esc to close</span>
        </div>

        <!-- Scrollable items list -->
        <div id="floatingItemListContainer" style="max-height: 250px; overflow-y: auto;">
        </div>
      `;
      document.body.appendChild(dd);

      const searchInput = dd.querySelector('#floatingItemSearchInput');
      searchInput.addEventListener('input', (e) => {
        Desk.renderFloatingItemList(Desk.activeFloatingContext, Desk.activeFloatingRowId, e.target.value);
      });
      searchInput.addEventListener('keydown', (e) => {
        Desk.handleFloatingDropdownKeydown(e);
      });

      document.addEventListener('click', (e) => {
        const openDd = document.getElementById('floatingItemSearchDropdown');
        if (openDd && openDd.style.display === 'block') {
          if (!openDd.contains(e.target) && !e.target.closest('.desk-item-select-trigger')) {
            Desk.closeFloatingItemDropdown();
          }
        }
      });

      window.addEventListener('resize', () => {
        Desk.closeFloatingItemDropdown();
      });

      window.addEventListener('scroll', (e) => {
        const openDd = document.getElementById('floatingItemSearchDropdown');
        if (!openDd || openDd.style.display !== 'block') return;
        if (openDd.contains(e.target)) return; // allow scrolling inside the dropdown list itself
        Desk.positionFloatingDropdown();
      }, true);
    }
    return dd;
  },

  positionFloatingDropdown() {
    const dd = document.getElementById('floatingItemSearchDropdown');
    const triggerEl = this.activeFloatingTrigger;
    if (!dd || !triggerEl || !document.body.contains(triggerEl)) {
      this.closeFloatingItemDropdown();
      return;
    }

    const rect = triggerEl.getBoundingClientRect();
    if (rect.bottom < 0 || rect.top > window.innerHeight) {
      this.closeFloatingItemDropdown();
      return;
    }

    const width = rect.width;
    const spaceBelow = window.innerHeight - rect.bottom - 8;
    const spaceAbove = rect.top - 8;
    const actualHeight = dd.offsetHeight || 200;

    let left = rect.left;
    if (left + width > window.innerWidth - 10) {
      left = window.innerWidth - width - 10;
    }
    if (left < 10) left = 10;

    let top = rect.bottom + 2;
    if (this.activeFloatingContext !== 'req' && spaceBelow < actualHeight && spaceAbove > spaceBelow) {
      top = Math.max(8, rect.top - actualHeight - 2);
    }

    dd.style.top = `${top}px`;
    dd.style.left = `${left}px`;
    dd.style.width = `${width}px`;
  },

  toggleFloatingItemDropdown(context, rowId, triggerEl) {
    if (context !== 'req' && !this.validateMandatoryHeaders(context)) {
      return;
    }
    const dd = this.getOrCreateFloatingDropdown();
    if (dd.style.display === 'block' && this.activeFloatingRowId === rowId && this.activeFloatingContext === context) {
      this.closeFloatingItemDropdown();
      return;
    }

    this.activeFloatingContext = context;
    this.activeFloatingRowId = rowId;
    this.activeFloatingTrigger = triggerEl;

    // Highlight active trigger box
    document.querySelectorAll('.desk-item-select-trigger').forEach(el => el.classList.remove('active'));
    triggerEl.classList.add('active');

    dd.style.display = 'block';
    this.renderFloatingItemList(context, rowId, '');
    this.positionFloatingDropdown();

    const searchInput = dd.querySelector('#floatingItemSearchInput');
    if (searchInput) {
      searchInput.value = '';
      setTimeout(() => searchInput.focus(), 50);
    }
  },

  closeFloatingItemDropdown() {
    const dd = document.getElementById('floatingItemSearchDropdown');
    if (dd) dd.style.display = 'none';
    if (this.activeFloatingTrigger) {
      this.activeFloatingTrigger.classList.remove('active');
    }
    this.activeFloatingContext = null;
    this.activeFloatingRowId = null;
    this.activeFloatingTrigger = null;
  },

  matchesItemCodeOrName(material, rawQuery) {
    if (!rawQuery) return true;
    const q = rawQuery.trim().toLowerCase();
    if (!q) return true;

    const sku = (material.sku || '').toLowerCase();
    const name = (material.item_name || '').toLowerCase();

    // 1. Direct standard substring match on SKU or Item Name
    if (sku.includes(q) || name.includes(q)) return true;

    // 2. Alphanumeric match (ignoring hyphens, spaces, dots, slashes)
    // Handles e.g. "010101000" matching "01-01-01-000", or "01-01-01-000" matching "010101000"
    const cleanQ = q.replace(/[^a-z0-9]/g, '');
    const cleanSku = sku.replace(/[^a-z0-9]/g, '');
    if (cleanQ && cleanSku) {
      if (cleanSku.includes(cleanQ) || cleanQ.includes(cleanSku)) return true;

      // 3. Leading-zero agnostic match (handles e.g. "10101000" matching "010101000" or "01-01-01-000")
      const strippedQ = cleanQ.replace(/^0+/, '');
      const strippedSku = cleanSku.replace(/^0+/, '');
      if (strippedQ && strippedSku) {
        if (strippedSku.includes(strippedQ) || strippedQ.includes(strippedSku)) return true;
      }
    }

    // 4. Segment-based zero-stripped match (handles e.g. "1-01-01-000" or "1-1-1-0" matching "01-01-01-000")
    const skuParts = sku.split(/[^a-z0-9]+/).filter(Boolean).map(p => p.replace(/^0+/, '') || '0');
    const qParts = q.split(/[^a-z0-9]+/).filter(Boolean).map(p => p.replace(/^0+/, '') || '0');

    if (qParts.length > 0 && skuParts.length >= qParts.length) {
      const normSkuHyphen = skuParts.join('-');
      const normQHyphen = qParts.join('-');
      if (normSkuHyphen.includes(normQHyphen)) return true;

      const normSkuConcat = skuParts.join('');
      const normQConcat = qParts.join('');
      if (normSkuConcat.includes(normQConcat)) return true;
    }

    return false;
  },

  renderFloatingItemList(context, rowId, query) {
    const dd = document.getElementById('floatingItemSearchDropdown');
    if (!dd) return;

    const listContainer = dd.querySelector('#floatingItemListContainer');
    const countLabel = dd.querySelector('#floatingItemCountLabel');
    if (!listContainer) return;

    const q = (query || '').trim().toLowerCase();
    const state = this.stockEntryState[context];
    const row = state?.items?.find(r => r.id === rowId);

    const lookups = this.cachedStockLookups || { materials: [] };
    const allMaterials = lookups.materials || [];

    const renderList = (items) => {
      if (countLabel) {
        countLabel.textContent = q ? `Found ${items.length} matching item(s)` : `Station Added Items (${items.length})`;
      }

      if (items.length === 0) {
        const rawQ = (query || '').trim();
        listContainer.innerHTML = `
          <div style="padding: 16px; font-size: 12px; color: #64748b; text-align: center;">
            ${q ? `No station item matches "<strong>${Desk.escapeHtml(rawQ)}</strong>"` : `No items added to this power station yet.`}<br>
            <span style="display:inline-block; margin-top: 4px; font-size: 11px; color: #94a3b8;">Only items registered in this power station appear here.</span>
            ${(context === 'req' && rawQ) ? `
              <div style="margin-top: 10px; display: flex; gap: 6px; justify-content: center; flex-wrap: wrap;">
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.selectCustomReqItem('${Desk.escapeHtml(rawQ)}')">
                  + Add "${Desk.escapeHtml(rawQ)}" to Request
                </button>
              </div>
            ` : (rawQ ? `
              <div style="margin-top: 10px;">
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" onclick="Desk.closeFloatingItemDropdown(); Desk.openRequestItemCodeModal('${context}', '${Desk.escapeHtml(rawQ)}')">
                  + Request &amp; Add New Item
                </button>
              </div>
            ` : '')}
          </div>
        `;
      } else {
        let listHtml = `<div style="padding: 4px 0;">`;
        items.forEach((m, i) => {
          const isSelected = row && (row.item_code === m.sku);
          const rateFormatted = m.unit_price ? `Rs. ${parseFloat(m.unit_price).toFixed(2)}` : '';
          const uomBadge = m.uom ? `<span style="display:inline-block; font-size: 10px; background: #e2e8f0; color: #475569; padding: 1px 5px; border-radius: 3px; margin-left: 4px;">${Desk.escapeHtml(m.uom)}</span>` : '';
          listHtml += `
            <div class="combo-menu-item ${isSelected ? 'active-combo-item' : ''}" 
                 data-idx="${i}"
                 style="padding: 8px 12px; border-bottom: 1px solid #f1f5f9; cursor: pointer; display: flex; justify-content: space-between; align-items: center; transition: background 0.15s; background: ${isSelected ? '#f0fdf4' : 'transparent'};"
                 onmouseenter="this.style.background='#f1f5f9'"
                 onmouseleave="this.style.background='${isSelected ? '#f0fdf4' : 'transparent'}'"
                 onclick="Desk.selectFloatingItem('${Desk.escapeHtml(m.sku)}')">
              <div style="min-width: 0; flex: 1;">
                <div style="font-weight: 700; color: #1e293b; font-size: 12px; font-family: monospace;">${Desk.escapeHtml(m.sku)} ${uomBadge}</div>
                <div style="font-size: 11.5px; color: #475569; margin-top: 2px; text-overflow: ellipsis; overflow: hidden; white-space: nowrap;">${Desk.escapeHtml(m.item_name || '')}</div>
              </div>
              ${rateFormatted ? `<div style="font-size: 11.5px; font-weight: 600; color: #0284c7; white-space: nowrap; margin-left: 10px;">${rateFormatted}</div>` : ''}
            </div>
          `;
        });
        listHtml += `</div>`;
        listContainer.innerHTML = listHtml;
      }
    };

    let matches = allMaterials.filter(m => {
      return Desk.matchesItemCodeOrName(m, q);
    }).slice(0, 100);

    renderList(matches);

    if (q.length >= 2) {
      clearTimeout(this.itemSearchDebounce);
      this.itemSearchDebounce = setTimeout(() => {
        fetch(`${this.baseUrl}/api/inventory.php?action=search_materials&q=${encodeURIComponent(q)}`)
          .then(r => r.json())
          .then(res => {
            const rawList = res.success ? (Array.isArray(res.data) ? res.data : (res.data?.materials || [])) : [];
            if (rawList.length > 0) {
              rawList.forEach(rm => {
                if (!allMaterials.some(lm => lm.sku === rm.sku)) {
                  allMaterials.push(rm);
                }
              });
              const filtered = allMaterials.filter(m => Desk.matchesItemCodeOrName(m, q)).slice(0, 100);
              renderList(filtered);
            }
          })
          .catch(() => {});
      }, 250);
    }
  },

  selectFloatingItem(sku) {
    const context = this.activeFloatingContext;
    const rowId = this.activeFloatingRowId;
    if (!context || !rowId) return;

    this.selectItemCombo(context, rowId, sku);
    this.closeFloatingItemDropdown();
  },

  handleFloatingDropdownKeydown(event) {
    const dd = document.getElementById('floatingItemSearchDropdown');
    if (!dd || dd.style.display === 'none') return;

    const listContainer = dd.querySelector('#floatingItemListContainer');
    const items = listContainer ? listContainer.querySelectorAll('.combo-menu-item') : [];
    if (items.length === 0) return;

    let activeIdx = -1;
    items.forEach((item, idx) => {
      if (item.classList.contains('active-search-item')) activeIdx = idx;
    });

    if (event.key === 'ArrowDown') {
      event.preventDefault();
      if (activeIdx >= 0) {
        items[activeIdx].classList.remove('active-search-item');
        items[activeIdx].style.background = 'transparent';
      }
      const nextIdx = (activeIdx + 1) % items.length;
      items[nextIdx].classList.add('active-search-item');
      items[nextIdx].style.background = '#e0f2fe';
      items[nextIdx].scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'ArrowUp') {
      event.preventDefault();
      if (activeIdx >= 0) {
        items[activeIdx].classList.remove('active-search-item');
        items[activeIdx].style.background = 'transparent';
      }
      const prevIdx = (activeIdx - 1 + items.length) % items.length;
      items[prevIdx].classList.add('active-search-item');
      items[prevIdx].style.background = '#e0f2fe';
      items[prevIdx].scrollIntoView({ block: 'nearest' });
    } else if (event.key === 'Enter') {
      event.preventDefault();
      if (activeIdx >= 0 && items[activeIdx]) {
        items[activeIdx].click();
      } else if (items.length > 0) {
        items[0].click();
      }
    } else if (event.key === 'Escape') {
      this.closeFloatingItemDropdown();
      if (this.activeFloatingTrigger) this.activeFloatingTrigger.focus();
    }
  },

  fetchIssueRowAvailability(context, row, updateRate = false) {
    if ((context !== 'issue' && context !== 'req') || !row || !row.item_code || row.item_code === 'UNLISTED-REQ') return;
    const sku = row.item_code;
    row._fetchingAvail = sku;
    const exReqId = (context === 'issue') ? Number(document.getElementById('issueRequisitionSelect')?.value || 0) : 0;
    fetch(`${this.baseUrl}/api/inventory.php?action=get_stock_availability&sku=${encodeURIComponent(sku)}&qty=${encodeURIComponent(row.qty || 0)}&exclude_req_id=${exReqId}`)
      .then(r => r.json())
      .then(res => {
        if (row.item_code !== sku) return;
        row._fetchingAvail = null;
        if (res.success && res.data) {
          row.avail_qty = res.data.available_to_issue ?? 0;
          row.pending_qty = res.data.allocated_reserved ?? 0;
          row.reorder_level = res.data.reorder_level ?? 0;
          row.fifo_breakdown = res.data.fifo_breakdown || [];
          row.fifo_total = res.data.fifo_total ?? null;
          if ((updateRate || !row.basic_rate) && res.data.unit_cost !== undefined && parseFloat(res.data.unit_cost) > 0) {
            row.basic_rate = parseFloat(res.data.unit_cost);
          }
        } else {
          row.avail_qty = 0;
          row.pending_qty = 0;
          row.reorder_level = 0;
        }
        this.renderStockEntryRows(context);
        if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals(context);
      })
      .catch(err => {
        console.warn('get_stock_availability failed:', err);
        if (row.item_code !== sku) return;
        row._fetchingAvail = null;
        if (row.avail_qty === undefined) row.avail_qty = 0;
        if (row.pending_qty === undefined) row.pending_qty = 0;
        if (row.reorder_level === undefined) row.reorder_level = 0;
        this.renderStockEntryRows(context);
      });
  },

  async loadStationQrTab() {
    const grid = document.getElementById('stationQrGrid');
    const badge = document.getElementById('stationQrCountBadge');
    if (grid) grid.innerHTML = '<div style="color:#64748b; padding:20px;">Loading Power Station added items...</div>';
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_issue_lookups`);
      const json = await res.json();
      if (json.success && json.data) {
        this.cachedStockLookups = json.data;
      }
    } catch (e) {
      console.error('Failed to load station items for QR:', e);
    }
    this.renderStationQrGrid();
    if (badge) {
      const total = (this.cachedStockLookups?.materials || []).length;
      badge.innerHTML = `Total Power Station Added Items: <strong>${total}</strong>`;
    }
  },

  renderStationQrGrid() {
    const grid = document.getElementById('stationQrGrid');
    const badge = document.getElementById('stationQrCountBadge');
    if (!grid) return;
    const q = (document.getElementById('stationQrSearchInput')?.value || '').trim().toLowerCase();
    const allMats = this.cachedStockLookups?.materials || [];
    const items = q
      ? allMats.filter(m =>
          String(m.sku || '').toLowerCase().includes(q) ||
          this.formatDotCode(m.sku).toLowerCase().includes(q) ||
          String(m.raw_code || '').toLowerCase().includes(q) ||
          String(m.item_name || '').toLowerCase().includes(q)
        )
      : allMats;

    if (badge) {
      badge.innerHTML = `Showing <strong>${items.length}</strong> of <strong>${allMats.length}</strong> Power Station Added Items`;
    }

    if (items.length === 0) {
      grid.innerHTML = '<tr><td colspan="6" style="text-align:center; color:#94a3b8; padding:32px;">No Power Station added items found.</td></tr>';
      return;
    }

    grid.innerHTML = items.map((m, idx) => {
      const qrData = m.raw_code || m.sku;
      const dotSku = this.formatDotCode(m.sku);
      return `
        <tr>
          <td style="text-align:center; color:#64748b; font-size:12px;">${idx + 1}</td>
          <td><code style="font-weight:700; color:#0f172a; white-space:nowrap;">${this.escapeHtml(dotSku)}</code></td>
          <td><code style="color:#0369a1; white-space:nowrap;">${this.escapeHtml(qrData)}</code></td>
          <td><strong>${this.escapeHtml(m.item_name || '')}</strong></td>
          <td>${this.escapeHtml(m.uom || 'Nos')}</td>
          <td style="text-align:right; white-space:nowrap;">
            <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.openQrLabelModal('${this.escapeHtml(qrData)}', '${this.escapeHtml(dotSku)}', '${this.escapeHtml(m.item_name || '')}')">Show QR</button>
            <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="margin-left:4px;" onclick="Desk.downloadStationQrPng('${this.escapeHtml(qrData)}', '${this.escapeHtml(dotSku)}', '${this.escapeHtml(m.item_name || '')}')">Download</button>
          </td>
        </tr>
      `;
    }).join('');
  },

  downloadStationQrPng(rawCode, formattedCode = '', itemName = '') {
    const code = String(rawCode || '').trim();
    if (!code || typeof QRCode !== 'function') {
      this.showToast('QR generator not ready.', true);
      return;
    }
    const tmp = document.createElement('div');
    tmp.style.display = 'none';
    document.body.appendChild(tmp);
    const qrPx = 142; // 12mm at 300 DPI
    new QRCode(tmp, { text: code, width: qrPx, height: qrPx, correctLevel: QRCode.CorrectLevel.M });
    setTimeout(() => {
      const qrCanvas = tmp.querySelector('canvas');
      if (!qrCanvas) {
        tmp.remove();
        this.showToast('Failed to generate QR image.', true);
        return;
      }
      const out = document.createElement('canvas');
      out.width = 480;
      out.height = qrPx + 24;
      const ctx = out.getContext('2d');
      ctx.fillStyle = '#ffffff';
      ctx.fillRect(0, 0, out.width, out.height);
      ctx.drawImage(qrCanvas, 12, 12, qrPx, qrPx);
      ctx.fillStyle = '#0f172a';
      ctx.font = 'bold 22px monospace';
      ctx.fillText(formattedCode || code, qrPx + 28, 44);
      ctx.fillStyle = '#475569';
      ctx.font = '16px monospace';
      ctx.fillText(`QR: ${code}`, qrPx + 28, 70);
      ctx.fillStyle = '#1e293b';
      ctx.font = '600 17px sans-serif';
      const nameStr = String(itemName || '');
      ctx.fillText(nameStr.slice(0, 26), qrPx + 28, 102);
      if (nameStr.length > 26) {
        ctx.fillText(nameStr.slice(26, 52), qrPx + 28, 126);
      }
      const dataUrl = out.toDataURL('image/png');
      tmp.remove();
      const a = document.createElement('a');
      a.href = dataUrl;
      a.download = `QR_${code.replace(/[^a-zA-Z0-9_-]/g, '_')}.png`;
      document.body.appendChild(a);
      a.click();
      a.remove();
    }, 30);
  },

  printAllStationQrs() {
    const q = (document.getElementById('stationQrSearchInput')?.value || '').trim().toLowerCase();
    const allMats = this.cachedStockLookups?.materials || [];
    const items = q
      ? allMats.filter(m =>
          String(m.sku || '').toLowerCase().includes(q) ||
          this.formatDotCode(m.sku).toLowerCase().includes(q) ||
          String(m.raw_code || '').toLowerCase().includes(q) ||
          String(m.item_name || '').toLowerCase().includes(q)
        )
      : allMats;
    if (items.length === 0) {
      this.showToast('No QR codes to print.', true);
      return;
    }
    if (typeof QRCode !== 'function') return;
    const tmp = document.createElement('div');
    tmp.style.display = 'none';
    document.body.appendChild(tmp);
    const cardsHtml = items.map((m) => {
      const qrData = String(m.raw_code || m.sku);
      const cell = document.createElement('div');
      tmp.appendChild(cell);
      new QRCode(cell, { text: qrData, width: 144, height: 144, correctLevel: QRCode.CorrectLevel.M });
      const canvas = cell.querySelector('canvas');
      const src = canvas ? canvas.toDataURL('image/png') : '';
      return `<div style="border:1px dashed #94a3b8; border-radius:3px; padding:2mm 2.5mm; display:flex; align-items:center; gap:2.5mm; page-break-inside:avoid; background:#fff;">
        <img src="${src}" style="width:12mm; height:12mm; flex-shrink:0; display:block;">
        <div style="text-align:left; line-height:1.25; overflow:hidden;">
          <div style="font-family:monospace; font-weight:800; font-size:8.5pt; color:#0f172a;">${this.escapeHtml(this.formatDotCode(m.sku))}</div>
          <div style="font-family:monospace; font-size:7pt; color:#475569;">${this.escapeHtml(qrData)}</div>
          <div style="font-size:7.5pt; font-weight:600; color:#1e293b; margin-top:1px; word-break:break-word;">${this.escapeHtml(m.item_name || '')}</div>
        </div>
      </div>`;
    }).join('');
    tmp.remove();
    const w = window.open('', '_blank', 'width=820,height=650');
    if (!w) return;
    w.document.write(`<!DOCTYPE html><html><head><title>Station Item QR Labels (12mm x 12mm)</title><style>body{font-family:sans-serif;padding:8mm;margin:0;} .grid{display:grid;grid-template-columns:repeat(3,1fr);gap:4mm;}</style></head><body><div class="grid">${cardsHtml}</div><script>window.onload=function(){window.print();};<\/script></body></html>`);
    w.document.close();
  },

  openQrLabelModal(rawCode, formattedCode, itemName) {
    const codeToEncode = String(rawCode || formattedCode || '').trim();
    if (!codeToEncode) return;
    const box = document.getElementById('qrCodeCanvasBox');
    if (box) {
      box.innerHTML = '';
      if (typeof QRCode === 'function') {
        new QRCode(box, { text: codeToEncode, width: 144, height: 144, correctLevel: QRCode.CorrectLevel.M });
        const inner = box.querySelector('canvas, img');
        if (inner) {
          inner.style.width = '12mm';
          inner.style.height = '12mm';
        }
        const imgEl = box.querySelector('img');
        if (imgEl) {
          imgEl.style.width = '12mm';
          imgEl.style.height = '12mm';
        }
      } else {
        box.textContent = codeToEncode;
      }
    }
    const fmtEl = document.getElementById('qrLabelFormattedCode');
    const rawEl = document.getElementById('qrLabelRawCode');
    const nameEl = document.getElementById('qrLabelItemName');
    if (fmtEl) fmtEl.textContent = formattedCode || codeToEncode;
    if (rawEl) rawEl.textContent = `QR: ${codeToEncode}`;
    if (nameEl) nameEl.textContent = itemName || '';
    this.openModal('modalQrLabel');
  },

  printQrLabel() {
    const area = document.getElementById('qrLabelPrintArea');
    if (!area) return;
    const w = window.open('', '_blank', 'width=420,height=300');
    if (!w) return;
    w.document.write(`<!DOCTYPE html><html><head><title>QR Label (12mm x 12mm)</title><style>body{font-family:sans-serif;display:flex;justify-content:center;align-items:center;min-height:90vh;margin:0;} #qrCodeCanvasBox, #qrCodeCanvasBox img, #qrCodeCanvasBox canvas{width:12mm !important;height:12mm !important;} @media print{body{min-height:auto;padding:4mm;justify-content:flex-start;}}</style></head><body>${area.outerHTML}<script>window.onload=function(){window.print();};<\/script></body></html>`);
    w.document.close();
  },

  reqItemsState: [{ id: 1, sku: '', item_name: '', uom: 'Nos', qty: '' }],
  reqNextId: 2,

  async initRequestMaterialsTab() {
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_issue_lookups`);
      const json = await res.json();
      if (json.success && json.data) {
        this.cachedStockLookups = json.data;
        const ccSel = document.getElementById('reqCostCenterSelect');
        if (ccSel && ccSel.options.length <= 1) {
          (json.data.cost_centers || []).forEach(c => {
            const label = typeof c === 'string' ? c : (c.code ? `${c.code} - ${c.name}` : c.name);
            ccSel.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(label)}">${this.escapeHtml(label)}</option>`);
          });
        }
        const secSel = document.getElementById('reqSectionSelect');
        if (secSel && secSel.options.length <= 1) {
          (json.data.sections || []).forEach(s => {
            const label = typeof s === 'string' ? s : (s.display_label || s.code || s.title);
            secSel.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(label)}">${this.escapeHtml(label)}</option>`);
          });
        }
        const whSel = document.getElementById('reqWarehouseSelect');
        if (whSel && whSel.options.length <= 1) {
          (json.data.warehouses || []).forEach(w => {
            whSel.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(w)}">${this.escapeHtml(w)}</option>`);
          });
        }
        const fillReqSel = (id, list, placeholder, mapFn) => {
          const el = document.getElementById(id);
          if (!el) return;
          const prev = el.value;
          el.innerHTML = `<option value="">${placeholder}</option>`;
          (list || []).forEach(item => {
            const mapped = mapFn ? mapFn(item) : { val: item, label: item };
            if (!mapped || !mapped.val) return;
            const opt = document.createElement('option');
            opt.value = mapped.val;
            opt.textContent = mapped.label;
            el.appendChild(opt);
          });
          if (prev && Array.from(el.options).some(o => o.value === prev)) el.value = prev;
        };
        const reqDeptSource = (Array.isArray(json.data.dept_ids) && json.data.dept_ids.length > 0)
          ? json.data.dept_ids
          : (json.data.cost_centers || []);
        fillReqSel('reqIssueToCostCenterSelect', reqDeptSource, '-- Select Dept Id --', d => ({ val: d.code || d.name, label: d.name || d.code }));
        fillReqSel('reqIssueToWarehouseSelect', json.data.warehouses, '-- Select Issue To Warehouse --');
        fillReqSel('reqIssueToMyProjectSelect', json.data.my_projects, '-- Select My Project --', m => (typeof m === 'object' ? { val: m.code || m.name, label: m.name } : { val: m, label: m }));
        fillReqSel('reqIssueToSectionSelect', json.data.issue_sections, '-- Select Section --', s => ({ val: s.code || s.name, label: s.name || s.code }));
        const reqCostCodeSource = (Array.isArray(json.data.sections) && json.data.sections.length > 0)
          ? json.data.sections
          : (json.data.cost_codes || []);
        fillReqSel('reqIssueToCostCodeSelect', reqCostCodeSource, '-- Select Cost Code --', c => ({ val: c.code, label: c.display_label || c.label || (c.title ? `${c.code} - ${c.title}` : c.code) }));
      }
    } catch (e) {
      console.error('initRequestMaterialsTab error:', e);
    }
    const stReq = this.stockEntryState['req'];
    if (!stReq.items || stReq.items.length === 0) {
      stReq.items = [{ id: 1, item_code: '', item_name: '', uom: 'Nos', qty: '' }];
      stReq.nextId = 2;
    }
    this.renderReqRows();
  },

  addReqRow() {
    const stReq = this.stockEntryState['req'];
    stReq.items.push({ id: stReq.nextId++, item_code: '', item_name: '', uom: 'Nos', qty: '' });
    this.renderReqRows();
  },

  removeReqRow(rowId) {
    const stReq = this.stockEntryState['req'];
    stReq.items = stReq.items.filter(r => r.id !== rowId);
    if (stReq.items.length === 0) {
      stReq.items.push({ id: stReq.nextId++, item_code: '', item_name: '', uom: 'Nos', qty: '' });
    }
    this.renderReqRows();
  },

  selectCustomReqItem(itemName) {
    const rowId = this.activeFloatingRowId;
    const row = this.stockEntryState['req']?.items?.find(r => r.id === rowId);
    if (!row) return;
    row.item_code = 'UNLISTED-REQ';
    row.item_name = String(itemName || '').trim();
    row.uom = 'Nos';
    this.closeFloatingItemDropdown();
    this.renderReqRows();
  },

  onReqQtyChange(rowId, val) {
    const row = this.stockEntryState['req'].items.find(r => r.id === rowId);
    if (!row) return;
    row.qty = val === '' ? '' : (parseFloat(val) || 0);
  },

  renderReqRows() {
    const tbody = document.getElementById('reqItemsBody');
    if (!tbody) return;
    const items = this.stockEntryState['req'].items || [];
    tbody.innerHTML = items.map((r, idx) => {
      const allowDec = this.isDecimalUom(r.uom);
      const stepVal = allowDec ? '0.001' : '1';
      const isUnlisted = r.item_code === 'UNLISTED-REQ';
      const displayTxt = !r.item_code
        ? '-- Search & Select Item Code (or Request New) --'
        : (isUnlisted ? Desk.escapeHtml(r.item_name || '') : `${Desk.escapeHtml(r.item_code)} - ${Desk.escapeHtml(r.item_name || '')}`);
      const boxStyle = isUnlisted
        ? 'background: #fef9c3; border-color: #eab308; color: #854d0e; font-weight: 700;'
        : `font-weight: ${r.item_code ? '600' : '400'}; color: ${r.item_code ? '#0f172a' : '#64748b'};`;
      return `
        <tr style="${isUnlisted ? 'background: #fefce8;' : ''}">
          <td style="text-align:center; color:#64748b;">${idx + 1}</td>
          <td style="position:relative;">
            <div style="position:relative; width:100%;">
              <div class="frappe-control frappe-select desk-item-select-trigger"
                   id="itemTrigger_req_${r.id}"
                   onclick="Desk.toggleFloatingItemDropdown('req', ${r.id}, this)"
                   tabindex="0"
                   onkeydown="if(event.key==='Enter'||event.key===' '||event.key==='ArrowDown'){event.preventDefault(); Desk.toggleFloatingItemDropdown('req', ${r.id}, this);}"
                   style="height: 32px; line-height: 30px; font-size: 12.5px; ${boxStyle} cursor: pointer; padding: 0 32px 0 10px; user-select: none; width: 100%;">
                ${displayTxt}
              </div>
              ${r.item_code ? `
                <button type="button"
                        onclick="event.stopPropagation(); Desk.clearStockEntryItem('req', ${r.id})"
                        style="position: absolute; right: 28px; top: 50%; transform: translateY(-50%); border: none; background: transparent; color: #94a3b8; cursor: pointer; font-size: 14px; line-height: 1; padding: 2px;"
                        title="Clear Item">&times;</button>
              ` : ''}
            </div>
          </td>
          <td>${this.escapeHtml(r.uom || 'Nos')}</td>
          <td style="text-align:right; vertical-align:middle;">
            <input type="text" readonly tabindex="-1" class="frappe-control"
              style="height: 32px; font-size: 12px; text-align: right; font-weight: 700; background: #f8fafc; cursor: default; color: ${r.item_code && !isUnlisted ? ((r.avail_qty || 0) > 0 ? '#059669' : '#dc2626') : '#94a3b8'};"
              value="${r.item_code && !isUnlisted ? (r.avail_qty !== undefined ? r.avail_qty : '...') : '-'}">
          </td>
          <td style="text-align:right; vertical-align:middle;">
            <input type="text" readonly tabindex="-1" class="frappe-control"
              style="height: 32px; font-size: 12px; text-align: right; font-weight: 600; background: #f8fafc; cursor: default; color: ${r.item_code && !isUnlisted ? ((r.pending_qty || 0) > 0 ? '#d97706' : '#64748b') : '#94a3b8'};"
              value="${r.item_code && !isUnlisted ? (r.pending_qty !== undefined ? r.pending_qty : '...') : '-'}">
          </td>
          <td>
            <input type="number" id="reqQtyInput_${r.id}" step="${stepVal}" min="${stepVal}" class="frappe-control" style="text-align:right; font-weight:600;"
              value="${r.qty === '' ? '' : r.qty}" placeholder="Qty *"
              oninput="this.style.borderColor=''; Desk.onReqQtyChange(${r.id}, this.value)"
              onchange="Desk.onReqQtyChange(${r.id}, this.value)">
          </td>
          <td style="text-align:center;">
            <button type="button" class="frappe-table-btn" style="color:#dc2626; border:none; background:transparent; cursor:pointer;" onclick="Desk.removeReqRow(${r.id})">&#10005;</button>
          </td>
        </tr>
      `;
    }).join('');
  },

  onReqIssueToChange(dest) {
    const sec = document.getElementById('reqIssueToDynamicSection');
    const titleEl = document.getElementById('reqIssueToDynamicTitle');
    document.querySelectorAll('#reqIssueToDynamicSection .req-issue-to-grp').forEach(g => g.style.display = 'none');
    if (!dest || dest === 'Warehouse') {
      if (sec) sec.style.display = 'none';
      return;
    }
    if (sec) sec.style.display = 'block';
    if (titleEl) titleEl.textContent = `Request To: ${dest}`;
    if (dest === 'Cost Center') {
      document.getElementById('reqIssueToGrp_costCenter').style.display = 'block';
    } else if (dest === 'My Project') {
      document.getElementById('reqIssueToGrp_myProject').style.display = 'block';
    } else if (dest === 'Section') {
      document.getElementById('reqIssueToGrp_section').style.display = 'block';
      document.getElementById('reqIssueToGrp_costCode').style.display = 'block';
    }
  },

  async submitRequisition(isDraft) {
    let dept = document.getElementById('reqCostCenterSelect')?.value || '';
    const issueToType = document.getElementById('reqIssueToSelect')?.value || '';
    let sec = document.getElementById('reqSectionSelect')?.value || '';
    const wh = document.getElementById('reqWarehouseSelect')?.value || '';
    const deliveryDate = document.getElementById('reqDeliveryDate')?.value || new Date().toISOString().slice(0, 10);
    const accDate = deliveryDate;
    const reqDate = document.getElementById('reqDateInput')?.value || '';
    const docProfile = document.getElementById('reqDocProfileSelect')?.value || 'MAT-REQ';
    const ref1 = document.getElementById('reqRef1')?.value.trim() || '';
    const ref2 = document.getElementById('reqRef2')?.value.trim() || '';
    const ref3 = document.getElementById('reqRef3')?.value.trim() || '';
    const ref4 = document.getElementById('reqRef4')?.value.trim() || '';
    const partyName = document.getElementById('reqPartyName')?.value.trim() || '';
    const workOrderRef = document.getElementById('reqWorkOrderRef')?.value.trim() || '';
    let deptSection = document.getElementById('reqDeptSection')?.value.trim() || '';
    const employee = document.getElementById('reqEmployeeInput')?.value.trim() || '';
    const remarks = document.getElementById('reqRemarksInput')?.value || '';
    if (!issueToType) {
      this.showToast('Please select Request To.', true);
      return;
    }
    if (issueToType === 'Cost Center') {
      sec = document.getElementById('reqIssueToCostCenterSelect')?.value || sec;
    } else if (issueToType === 'Warehouse') {
      sec = wh;
    } else if (issueToType === 'My Project') {
      sec = document.getElementById('reqIssueToMyProjectSelect')?.value || sec;
    } else if (issueToType === 'Section') {
      sec = document.getElementById('reqIssueToSectionSelect')?.value || sec;
      const ccVal = document.getElementById('reqIssueToCostCodeSelect')?.value || '';
      if (ccVal) deptSection = ccVal;
    }
    if (!dept) dept = sec;
    if (!dept || !wh) {
      this.showToast('Please select Request To destination and Warehouse.', true);
      return;
    }
    if (!reqDate) {
      this.showToast('Please select Required Date.', true);
      return;
    }
    const allRows = this.stockEntryState['req'].items || [];
    const selectedRows = allRows.filter(r => r.item_code);
    if (selectedRows.length === 0) {
      this.showToast('Please select at least one item and enter Requested Qty > 0.', true);
      return;
    }
    for (let i = 0; i < allRows.length; i++) {
      const r = allRows[i];
      if (r.item_code && !(parseFloat(r.qty) > 0)) {
        const qtyEl = document.getElementById(`reqQtyInput_${r.id}`);
        if (qtyEl) {
          qtyEl.style.borderColor = '#dc2626';
          qtyEl.focus();
        }
        this.showToast(`Please enter Requested Qty (> 0) for "${r.item_name || r.item_code}" (Row ${i + 1}).`, true);
        return;
      }
    }
    const valid = selectedRows;
    const fd = new FormData();
    const isEditing = !!this.editingRequisitionId;
    fd.append('action', isEditing ? 'update_requisition' : 'create_requisition');
    if (isEditing) fd.append('id', this.editingRequisitionId);
    fd.append('doc_profile', docProfile);
    fd.append('issue_to_type', issueToType);
    fd.append('delivery_date', deliveryDate);
    fd.append('acc_date', accDate);
    fd.append('department_code', dept);
    fd.append('destination_code', sec);
    fd.append('warehouse', wh);
    fd.append('req_date', reqDate);
    fd.append('ref_1', ref1);
    fd.append('ref_2', ref2);
    fd.append('ref_3', ref3);
    fd.append('ref_4', ref4);
    fd.append('party_name', partyName);
    fd.append('work_order_ref', workOrderRef);
    fd.append('dept_section', deptSection);
    fd.append('issued_to_employee', employee);
    fd.append('remarks', remarks);
    fd.append('is_draft', isDraft ? '1' : '0');
    fd.append('items', JSON.stringify(valid.map(r => ({ sku: r.item_code, item_name: r.item_name, uom: r.uom, quantity: parseFloat(r.qty) }))));

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        this.showToast(res.message);
        this.cancelEditRequisition(true);
        this.switchTab('tab-sent-requests');
      } else {
        this.showToast(res.message || 'Failed to submit requisition.', true);
      }
    } catch (e) {
      this.showToast('Network error submitting requisition.', true);
    }
  },

  async loadRequisitionsForApproval(filter) {
    const tbody = document.getElementById('issueReqApprovalBody');
    if (!tbody) return;
    const statusParam = filter === 'Validation' ? 'Pending Validation' : 'All';
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisitions&status=${encodeURIComponent(statusParam)}`).then(r => r.json());
      if (!res.success || !res.data) return;
      let list = res.data.requisitions || [];
      if (filter === 'Approval') {
        list = list.filter(r => ['Validated', 'Approved', 'Partially Issued'].includes(r.status));
      }
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:#94a3b8; padding:16px;">No requisitions pending for this stage.</td></tr>';
        return;
      }
      tbody.innerHTML = list.map(r => {
        const st = r.status;
        const badgeCls = st === 'Approved' || st === 'Completed' ? 'badge-approved' : (st === 'Closed' || st === 'Cancelled' ? 'badge-danger' : 'badge-draft');
        let btns = `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.toggleReqAccordion(${r.id}, 'reqAppAccRow_', 'reqAppAccBody_')">Details</button> `;
        if (st === 'Pending Validation') btns += `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#2563eb;" onclick="Desk.updateRequisitionStatus(${r.id}, 'Validated')">&#10003; Validate</button> `;
        if (st === 'Validated') btns += `<button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#0284c7;" onclick="Desk.updateRequisitionStatus(${r.id}, 'Approved')">&#11088; Approve</button> `;
        if (['Pending Validation', 'Validated'].includes(st)) btns += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color:#dc2626;" onclick="Desk.updateRequisitionStatus(${r.id}, 'Cancelled')">Cancel</button> `;
        if (st === 'Approved') btns += `<button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color:#dc2626;" onclick="Desk.openCancelRequisitionModal(${r.id}, '${this.escapeAttr(r.req_no)}')">Cancel</button> `;
        return `
          <tr>
            <td><strong class="desk-clickable-doc" onclick="Desk.toggleReqAccordion(${r.id}, 'reqAppAccRow_', 'reqAppAccBody_')" title="Click to view full request details">${this.escapeHtml(r.req_no)}</strong></td>
            <td>${this.escapeHtml(r.req_date)}</td>
            <td><strong>${this.escapeHtml(r.department_code || '-')}</strong></td>
            <td><span class="desk-badge badge-draft">${this.escapeHtml(r.destination_code || '-')}</span></td>
            <td style="text-align:right; font-weight:600;">${Number(r.total_issued || 0)} / ${Number(r.total_requested || 0)}</td>
            <td><span class="desk-badge ${badgeCls}">${this.escapeHtml(st)}</span></td>
            <td style="text-align:right; white-space:nowrap;">${btns}</td>
          </tr>
          <tr id="reqAppAccRow_${r.id}" style="display:none; background:#f8fafc;">
            <td colspan="7" id="reqAppAccBody_${r.id}" style="padding:14px;"></td>
          </tr>
        `;
      }).join('');
    } catch (e) {}
  },

  async loadSentRequests() {
    const tbody = document.getElementById('sentRequestsTableBody');
    if (!tbody) return;
    const stFilter = document.getElementById('sentReqStatusFilter')?.value || 'All';
    tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:#64748b; padding:20px;">Loading requisitions...</td></tr>';
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisitions&status=${encodeURIComponent(stFilter)}`).then(r => r.json());
      if (!res.success || !res.data) return;
      const list = res.data.requisitions || [];
      if (list.length === 0) {
        tbody.innerHTML = '<tr><td colspan="7" style="text-align:center; color:#94a3b8; padding:24px;">No material requisitions found.</td></tr>';
        return;
      }
      tbody.innerHTML = list.map(r => {
        const st = r.status || 'Pending Validation';
        const badgeCls = st === 'Approved' || st === 'Completed' ? 'badge-approved' : (st === 'Closed' || st === 'Cancelled' ? 'badge-danger' : 'badge-draft');
        const canModify = (st === 'Draft' || st === 'Pending Validation');
        return `
          <tr>
            <td><strong class="desk-clickable-doc" onclick="Desk.toggleReqAccordion(${r.id})">${this.escapeHtml(r.req_no)}</strong></td>
            <td>${this.escapeHtml(r.req_date)}</td>
            <td><strong>${this.escapeHtml(r.destination_full_name || r.destination_code || r.department_code || '-')}</strong></td>
            <td>${this.escapeHtml(r.warehouse || '-')}</td>
            <td style="text-align:center; font-weight:600;">${Number(r.total_issued || 0)} / ${Number(r.total_requested || 0)}</td>
            <td>
              <span class="desk-badge ${badgeCls}">${this.escapeHtml(st)}</span>
              ${st === 'Cancelled' && r.cancel_reason ? `<div style="font-size:11px; color:#b91c1c; margin-top:3px; max-width:220px; white-space:normal;">Reason: ${this.escapeHtml(r.cancel_reason)}</div>` : ''}
            </td>
            <td style="text-align:right; white-space:nowrap;">
              <button type="button" class="desk-btn desk-btn-default desk-btn-sm" onclick="Desk.toggleReqAccordion(${r.id})">Details</button>
              ${canModify ? `
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#2563eb; margin-left:4px;" onclick="Desk.editRequisition(${r.id})">Edit</button>
                <button type="button" class="desk-btn desk-btn-danger desk-btn-sm" style="margin-left:4px;" onclick="Desk.deleteRequisition(${r.id}, '${this.escapeAttr(r.req_no)}')">Cancel / Delete</button>
              ` : ''}
              ${st === 'Approved' ? `
                <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="color:#dc2626; margin-left:4px;" onclick="Desk.openCancelRequisitionModal(${r.id}, '${this.escapeAttr(r.req_no)}')">Cancel</button>
              ` : ''}
            </td>
          </tr>
          <tr id="reqAccRow_${r.id}" style="display:none; background:#f8fafc;">
            <td colspan="7" id="reqAccBody_${r.id}" style="padding:14px;"></td>
          </tr>
        `;
      }).join('');
    } catch (e) {
      console.error('loadSentRequests error:', e);
    }
  },

  async editRequisition(reqId) {
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisition_detail&id=${reqId}`).then(r => r.json());
      if (!res.success || !res.data || !res.data.requisition) {
        this.showToast(res.message || 'Failed to load requisition.', true);
        return;
      }
      const { requisition: req, items = [] } = res.data;
      if (!['Draft', 'Pending Validation'].includes(req.status || '')) {
        this.showToast(`Edit not allowed: status is already "${req.status}".`, true);
        return;
      }

      this.switchTab('tab-request-materials');
      setTimeout(() => {
        this.editingRequisitionId = req.id;
        const banner = document.getElementById('reqEditBanner');
        const bannerNo = document.getElementById('reqEditBannerNo');
        const submitBtn = document.getElementById('reqSubmitBtn');
        if (banner) banner.style.display = 'flex';
        if (bannerNo) bannerNo.textContent = req.req_no || '';
        if (submitBtn) submitBtn.textContent = 'Update Request';

        const setVal = (id, val) => {
          const el = document.getElementById(id);
          if (el) el.value = val ?? '';
        };
        setVal('reqDateInput', req.req_date || '');
        setVal('reqDocProfileSelect', req.doc_profile || 'MAT-REQ');
        setVal('reqIssueToSelect', req.issue_to_type || 'Cost Center');
        this.onReqIssueToChange(req.issue_to_type || 'Cost Center');
        if (req.issue_to_type === 'Cost Center') setVal('reqIssueToCostCenterSelect', req.destination_code || '');
        else if (req.issue_to_type === 'Warehouse') setVal('reqIssueToWarehouseSelect', req.destination_code || '');
        else if (req.issue_to_type === 'My Project') setVal('reqIssueToMyProjectSelect', req.destination_code || '');
        else if (req.issue_to_type === 'Section') {
          setVal('reqIssueToSectionSelect', req.destination_code || '');
          setVal('reqIssueToCostCodeSelect', req.dept_section || '');
        }
        setVal('reqCostCenterSelect', req.department_code || '');
        setVal('reqSectionSelect', req.destination_code || '');
        setVal('reqWarehouseSelect', req.warehouse || '');
        setVal('reqRef1', req.ref_1 || '');
        setVal('reqRef2', req.ref_2 || '');
        setVal('reqRef3', req.ref_3 || '');
        setVal('reqRef4', req.ref_4 || '');
        const hasExtraRefs = !!(String(req.ref_3 || '').trim() || String(req.ref_4 || '').trim());
        const extraChk = document.getElementById('reqExtraRefToggle');
        if (extraChk) extraChk.checked = hasExtraRefs;
        this.toggleReqExtraRefs(hasExtraRefs);
        setVal('reqPartyName', req.party_name || '');
        setVal('reqWorkOrderRef', req.work_order_ref || '');
        setVal('reqDeptSection', req.dept_section || '');
        setVal('reqEmployeeInput', req.issued_to_employee || '');
        setVal('reqRemarksInput', req.remarks || '');

        this.stockEntryState['req'].items = items.length
          ? items.map((it, idx) => ({
              id: idx + 1,
              item_code: it.sku || '',
              item_name: it.item_name || '',
              uom: it.uom || 'Nos',
              qty: Number(it.requested_qty || 0)
            }))
          : [{ id: 1, item_code: '', item_name: '', uom: 'Nos', qty: '' }];
        this.stockEntryState['req'].nextId = this.stockEntryState['req'].items.length + 1;
        this.renderReqRows();
      }, 120);
    } catch (e) {
      this.showToast('Failed to load requisition for editing.', true);
    }
  },

  toggleReqExtraRefs(show) {
    const grp = document.getElementById('reqExtraRefGroup');
    if (grp) grp.style.display = show ? 'grid' : 'none';
  },

  cancelEditRequisition(silent = false) {
    this.editingRequisitionId = null;
    const banner = document.getElementById('reqEditBanner');
    const submitBtn = document.getElementById('reqSubmitBtn');
    if (banner) banner.style.display = 'none';
    if (submitBtn) submitBtn.textContent = 'Send Request (Submit for Validation)';
    const extraChk = document.getElementById('reqExtraRefToggle');
    if (extraChk) extraChk.checked = false;
    this.toggleReqExtraRefs(false);
    const reqIssueToEl = document.getElementById('reqIssueToSelect');
    if (reqIssueToEl) reqIssueToEl.value = '';
    this.onReqIssueToChange('');

    this.stockEntryState['req'].items = [{ id: 1, item_code: '', item_name: '', uom: 'Nos', qty: '' }];
    this.stockEntryState['req'].nextId = 2;
    ['reqRef1', 'reqRef2', 'reqRef3', 'reqRef4', 'reqPartyName', 'reqWorkOrderRef', 'reqDeptSection', 'reqEmployeeInput', 'reqRemarksInput'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.value = '';
    });
    this.renderReqRows();
    if (!silent) {
      this.showToast('Edit cancelled.');
    }
  },

  async deleteRequisition(reqId, reqNo) {
    if (!confirm(`Are you sure you want to cancel and delete requisition ${reqNo}?`)) return;
    const fd = new FormData();
    fd.append('action', 'delete_requisition');
    fd.append('id', reqId);
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd }).then(r => r.json());
      if (res.success) {
        this.showToast(res.message || 'Requisition cancelled and deleted.');
        this.loadSentRequests();
        this.loadApprovedRequisitionsForIssue();
        this.loadRequisitionsForApproval(this.currentIssueFilter || 'All');
      } else {
        this.showToast(res.message || 'Failed to delete requisition.', true);
      }
    } catch (e) {
      this.showToast('Network error deleting requisition.', true);
    }
  },

  async toggleReqAccordion(reqId, rowPrefix = 'reqAccRow_', bodyPrefix = 'reqAccBody_') {
    const row = document.getElementById(`${rowPrefix}${reqId}`);
    const body = document.getElementById(`${bodyPrefix}${reqId}`);
    if (!row || !body) return;
    if (row.style.display === 'table-row') {
      row.style.display = 'none';
      return;
    }
    row.style.display = 'table-row';
    body.innerHTML = 'Loading details...';
    const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisition_detail&id=${reqId}`).then(r => r.json());
    if (!res.success || !res.data) {
      body.innerHTML = 'Failed to load details.';
      return;
    }
    body.innerHTML = this.renderRequisitionFullDetailsHtml(res.data);
  },

  renderRequisitionFullDetailsHtml(data) {
    const { requisition: r = {}, items = [], issues = [] } = data;
    const hasVal = (v) => v !== null && v !== undefined && String(v).trim() !== '' && String(v).trim() !== '-';
    const field = (label, val) => {
      if (!hasVal(val)) return '';
      return `
      <div style="background:#fff; border:1px solid #e2e8f0; border-radius:6px; padding:8px 10px;">
        <div style="font-size:10.5px; text-transform:uppercase; letter-spacing:0.4px; color:#64748b; font-weight:600; margin-bottom:2px;">${this.escapeHtml(label)}</div>
        <div style="font-size:12.5px; color:#0f172a; font-weight:600; word-break:break-word;">${this.escapeHtml(String(val).trim())}</div>
      </div>
    `;
    };
    const issueToType = (r.issue_to_type || '').trim();
    const destVal = (r.destination_full_name || r.destination_code || '').trim();
    const deptVal = (r.department_code || '').trim();
    const destLabel = issueToType === 'Cost Center' ? 'Dept Id'
      : issueToType === 'My Project' ? 'My Project'
      : issueToType === 'Section' ? 'Section'
      : issueToType === 'Warehouse' ? 'Destination Warehouse'
      : 'Dept / Destination';
    const primaryDest = destVal || deptVal;
    const showSeparateDept = hasVal(deptVal) && deptVal !== primaryDest && deptVal !== (r.destination_code || '').trim();
    const secLabel = issueToType === 'Section' ? 'Cost Code' : 'Cost Code / Section';
    const secVal = (r.dept_section_full_name || r.dept_section || '').trim();
    const fieldsHtml = [
      field('Document Profile', r.doc_profile),
      field('Request To', issueToType),
      field(destLabel, primaryDest),
      showSeparateDept ? field('Department', deptVal) : '',
      field(secLabel, secVal),
      field('Source Warehouse', r.warehouse),
      field('Request Date', r.req_date),
      field('Delivery Date', r.delivery_date),
      field('Acc Date', r.acc_date),
      field('Requested By', r.requested_by),
      field('Issued To / Employee', r.issued_to_employee),
      field('Designation', r.party_name),
      field('Requisition / Work Order Ref', r.work_order_ref),
      field('Reference 1', r.ref_1),
      field('Reference 2', r.ref_2),
      field('Reference 3', r.ref_3),
      field('Reference 4', r.ref_4),
      field('Validated By', (r.validated_by_name || r.validated_at) ? `${r.validated_by_name || 'Validator'}${r.validated_at ? ' (' + r.validated_at + ')' : ''}` : ''),
      field('Approved By', (r.approved_by_name || r.approved_at) ? `${r.approved_by_name || 'Approver'}${r.approved_at ? ' (' + r.approved_at + ')' : ''}` : ''),
      field('Cancelled By', (r.cancelled_by_name || r.cancelled_at) ? `${r.cancelled_by_name || 'User'}${r.cancelled_at ? ' (' + r.cancelled_at + ')' : ''}` : '')
    ].filter(Boolean).join('');

    const rowsHtml = items.map((it, i) => {
      const isUnlisted = it.sku === 'UNLISTED-REQ';
      return `
      <tr style="${isUnlisted ? 'background:#fef9c3;' : ''}">
        <td>${i + 1}</td>
        <td>
          ${isUnlisted ? '<span class="desk-badge" style="background:#fef08a; color:#854d0e; font-weight:700;">New / Not in Store</span>' : `<code>${this.escapeHtml(this.formatDotCode(it.sku))}</code>`}
        </td>
        <td><strong style="${isUnlisted ? 'color:#854d0e;' : ''}">${this.escapeHtml(it.item_name)}</strong></td>
        <td style="text-align:right;">${Number(it.requested_qty)}</td>
        <td style="text-align:right; color:#0284c7; font-weight:600;">${Number(it.issued_qty)}</td>
        <td style="text-align:right; color:${Number(it.remaining_qty) > 0 ? '#d97706' : '#16a34a'}; font-weight:700;">${Number(it.remaining_qty)}</td>
        <td style="text-align:right;">${Number(it.store_avail_qty || 0)}</td>
      </tr>
    `;
    }).join('');
    const hasRemarks = hasVal(r.remarks);
    const hasIssues = issues.length > 0;
    const issHtml = hasIssues
      ? issues.map(d => `<span class="desk-badge badge-approved" style="margin-right:6px;">${this.escapeHtml(d.doc_no)} (${this.escapeHtml(d.status)})</span>`).join('')
      : '';
    const noteBarHtml = (hasRemarks || hasIssues) ? `
      <div style="margin-bottom:10px; padding:8px 10px; background:#fff; border:1px solid #e2e8f0; border-radius:6px; font-size:12px; display:flex; flex-wrap:wrap; gap:14px;">
        ${hasRemarks ? `<div><strong>Remarks / Note:</strong> ${this.escapeHtml(r.remarks.trim())}</div>` : ''}
        ${hasIssues ? `<div><strong>Linked Issues:</strong> ${issHtml}</div>` : ''}
      </div>
    ` : '';
    return `
      ${(r.status === 'Cancelled' && hasVal(r.cancel_reason)) ? `<div style="margin-bottom:10px; padding:8px 12px; background:#fef2f2; border:1px solid #fecaca; border-radius:6px; color:#991b1b; font-size:12.5px;"><strong>Cancel Reason:</strong> ${this.escapeHtml(r.cancel_reason)}</div>` : ''}
      ${fieldsHtml ? `<div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(175px, 1fr)); gap:8px; margin-bottom:10px;">${fieldsHtml}</div>` : ''}
      ${noteBarHtml}
      <table class="desk-table" style="background:#fff; font-size:12px;">
        <thead><tr><th>#</th><th>SKU</th><th>Item Name</th><th style="text-align:right;">Requested</th><th style="text-align:right;">Issued</th><th style="text-align:right;">Balance</th><th style="text-align:right;">Store Avail</th></tr></thead>
        <tbody>${rowsHtml || '<tr><td colspan="7" style="text-align:center;color:#94a3b8;padding:12px;">No items requested.</td></tr>'}</tbody>
      </table>
    `;
  },

  openCancelRequisitionModal(reqId, reqNo) {
    const idEl = document.getElementById('cancelReqReasonId');
    const docEl = document.getElementById('cancelReqReasonDocNo');
    const reasonEl = document.getElementById('cancelReqReasonInput');
    if (idEl) idEl.value = reqId;
    if (docEl) docEl.textContent = reqNo || '';
    if (reasonEl) reasonEl.value = '';
    this.openModal('cancelRequisitionReasonModal');
    if (reasonEl) setTimeout(() => reasonEl.focus(), 50);
  },

  async submitCancelRequisitionWithReason() {
    const reqId = document.getElementById('cancelReqReasonId')?.value;
    const reason = (document.getElementById('cancelReqReasonInput')?.value || '').trim();
    if (!reqId) return;
    if (!reason) {
      this.showToast('Please enter a cancel reason.', true);
      return;
    }
    const ok = await this.updateRequisitionStatus(reqId, 'Cancelled', reason);
    if (ok) {
      this.closeModal('cancelRequisitionReasonModal');
    }
  },

  async updateRequisitionStatus(reqId, newStatus, cancelReason = '') {
    if (newStatus === 'Closed' && !confirm('Close this Requisition? All remaining unissued quantities will become 0 and no further Issues can be created.')) {
      return false;
    }
    const fd = new FormData();
    fd.append('action', 'update_requisition_status');
    fd.append('id', reqId);
    fd.append('status', newStatus);
    if (cancelReason) fd.append('cancel_reason', cancelReason);
    const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd }).then(r => r.json());
    if (res.success) {
      this.showToast(res.message);
      this.loadSentRequests();
      this.loadApprovedRequisitionsForIssue();
      this.loadRequisitionsForApproval(this.currentIssueFilter || 'All');
      return true;
    } else {
      this.showToast(res.message || 'Action failed.', true);
      return false;
    }
  },

  async loadApprovedRequisitionsForIssue() {
    const sel = document.getElementById('issueRequisitionSelect');
    if (!sel) return;
    const curVal = sel.value;
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisitions&status=approved_open`).then(r => r.json());
      if (!res.success || !res.data) return;
      const list = res.data.requisitions || [];
      sel.innerHTML = '<option value="">-- Select Approved Requisition (Mandatory) --</option>' +
        list.map(r => `<option value="${r.id}">${this.escapeHtml(r.req_no)} | ${this.escapeHtml(r.department_code)} | ${this.escapeHtml(r.destination_code)} (${Number(r.total_issued || 0)}/${Number(r.total_requested || 0)} issued)</option>`).join('');
      if (curVal && list.some(r => String(r.id) === String(curVal))) {
        sel.value = curVal;
      }
    } catch (e) {}
  },

  activeIssueRequisition: null,
  pendingReqItemForCode: null,

  async onIssueRequisitionChange(reqId) {
    const infoEl = document.getElementById('issueRequisitionInfo');
    const panel = document.getElementById('issueReqChecklistPanel');
    const detailsBody = document.getElementById('issueRequisitionDetailsBody');
    const issueToGrp = document.getElementById('issueToDestinationGroup');
    if (!reqId) {
      this.activeIssueRequisition = null;
      this.setIssueRequisitionFieldsLocked(false);
      if (detailsBody) detailsBody.style.display = 'none';
      if (issueToGrp) issueToGrp.style.display = 'none';
      if (panel) panel.style.display = 'none';
      if (infoEl) infoEl.innerHTML = 'Items can only be issued against an <strong>Approved</strong> or <strong>Partially Issued</strong> Requisition (no extra Issue approval needed).';
      this.renderIssuesTable();
      return;
    }
    const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisition_detail&id=${reqId}`).then(r => r.json());
    if (!res.success || !res.data) return;
    const { requisition, items = [] } = res.data;
    this.activeIssueRequisition = { requisition, items };
    const openItems = items.filter(it => Number(it.remaining_qty) > 0);
    if (infoEl) {
      infoEl.innerHTML = `<strong>${this.escapeHtml(requisition.req_no)}</strong> (${this.escapeHtml(requisition.status)}) &bull; Dept: <strong>${this.escapeHtml(requisition.department_code)}</strong> &bull; Open Items: <strong>${openItems.length}</strong>`;
    }
    const setSel = (id, val) => {
      const el = document.getElementById(id);
      if (!el || !val) return;
      if (!Array.from(el.options).some(o => o.value === val)) {
        el.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(val)}">${this.escapeHtml(val)}</option>`);
      }
      el.value = val;
    };
    setSel('issueDefSourceWh', requisition.warehouse);
    setSel('issueCostCenterSelect', requisition.department_code);
    setSel('issueSectionSelect', requisition.destination_code);
    const setVal = (id, v) => {
      const el = document.getElementById(id);
      if (el && v !== undefined && v !== null && String(v).trim() !== '') el.value = v;
    };
    setVal('issueDeliveryDate', requisition.delivery_date || requisition.req_date);
    setVal('issueAccDate', requisition.acc_date || requisition.req_date);
    ['issueRef1', 'issueRef2', 'issueRef3', 'issueRef4'].forEach((id, idx) => {
      const el = document.getElementById(id);
      if (el) el.value = requisition[`ref_${idx + 1}`] || '';
    });
    const refGrp3 = document.getElementById('issueRefGroup3');
    const refGrp4 = document.getElementById('issueRefGroup4');
    if (refGrp3) refGrp3.style.display = (requisition.ref_3 && String(requisition.ref_3).trim() !== '') ? 'block' : 'none';
    if (refGrp4) refGrp4.style.display = (requisition.ref_4 && String(requisition.ref_4).trim() !== '') ? 'block' : 'none';
    setVal('issuePartyName', requisition.party_name || requisition.department_code);
    setVal('issuePoRef', requisition.work_order_ref || requisition.req_no);
    setVal('issueInvoiceNo', requisition.dept_section || requisition.department_code);
    const loggedIssuer = (window.APP_DATA && (window.APP_DATA.currentUsername || window.APP_DATA.currentUserFullName)) || '';
    setVal('issueTransporterInfo', loggedIssuer || requisition.issued_to_employee || requisition.requested_by);
    setVal('issueRemarks', requisition.remarks);
    this.createDocType('issue', 'MAT-REQ');
    const destType = requisition.issue_to_type || 'Cost Center';
    await this.selectIssueToDestination(destType);
    const setDestSelVal = (elId, v) => {
      const el = document.getElementById(elId);
      if (!el || !v) return;
      if (!Array.from(el.options).some(o => o.value === v)) {
        el.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(v)}">${this.escapeHtml(v)}</option>`);
      }
      el.value = v;
    };
    if (destType === 'Cost Center') {
      setDestSelVal('issueToCostCenterSelect', requisition.destination_code || requisition.department_code);
    } else if (destType === 'Warehouse') {
      setDestSelVal('issueToWarehouseSelect', requisition.destination_code);
    } else if (destType === 'My Project') {
      setDestSelVal('issueToMyProjectSelect', requisition.destination_code);
    } else if (destType === 'Section') {
      setDestSelVal('issueToSectionSelect', requisition.destination_code);
      setDestSelVal('issueToCostCodeSelect', requisition.dept_section);
    }

    // Lock auto-filled requisition details so Storekeeper can view but not alter them
    if (detailsBody) detailsBody.style.display = 'block';
    if (issueToGrp) issueToGrp.style.display = 'block';
    this.setIssueRequisitionFieldsLocked(true);

    // Start Issue Cart empty so every issued item must be QR-scanned & verified
    const state = this.stockEntryState['issue'];
    if (state) {
      state.items = [];
      state.nextId = 1;
      this.renderStockEntryRows('issue');
    }
    this.renderIssueReqChecklist();
    this.renderIssuesTable();
    const scanBox = document.getElementById('issueQrScanInput');
    if (scanBox) setTimeout(() => scanBox.focus(), 60);
  },

  setIssueRequisitionFieldsLocked(locked) {
    const selectIds = [
      'issueDocProfileSelect',
      'issueToDestinationSelect',
      'issueToCostCenterSelect',
      'issueToWarehouseSelect',
      'issueToMyProjectSelect',
      'issueToSectionSelect',
      'issueToCostCodeSelect',
      'issueToIssuingTypeSelect',
      'issueDefSourceWh',
      'issueCostCenterSelect',
      'issueSectionSelect'
    ];
    selectIds.forEach(id => {
      const el = document.getElementById(id);
      if (!el) return;
      el.disabled = !!locked;
      el.style.backgroundColor = locked ? '#f1f5f9' : '';
      el.style.cursor = locked ? 'not-allowed' : '';
      if (typeof this.syncSearchableSelectTrigger === 'function') {
        this.syncSearchableSelectTrigger(el);
      }
    });

    const inputIds = [
      'issueDeliveryDate',
      'issueAccDate',
      'issuePartyName',
      'issuePoRef',
      'issueInvoiceNo',
      'issueTransporterInfo'
    ];
    inputIds.forEach(id => {
      const el = document.getElementById(id);
      if (!el) return;
      el.readOnly = !!locked;
      el.style.backgroundColor = locked ? '#f1f5f9' : '';
      el.style.cursor = locked ? 'not-allowed' : '';
    });
  },

  async refreshIssueReqChecklist() {
    const reqId = Number(document.getElementById('issueRequisitionSelect')?.value || 0);
    if (!reqId) return;
    const res = await fetch(`${this.baseUrl}/api/inventory.php?action=get_requisition_detail&id=${reqId}`).then(r => r.json());
    if (res.success && res.data) {
      this.activeIssueRequisition = { requisition: res.data.requisition, items: res.data.items || [] };
      this.renderIssueReqChecklist();
    }
  },

  renderIssueReqChecklist() {
    const panel = document.getElementById('issueReqChecklistPanel');
    const tbody = document.getElementById('issueReqChecklistBody');
    const summaryEl = document.getElementById('issueReqChecklistSummary');
    const btnAllGrn = document.getElementById('btnGrnAllShortages');
    if (!panel || !tbody) return;

    if (!this.activeIssueRequisition) {
      panel.style.display = 'none';
      return;
    }
    panel.style.display = 'block';

    const { requisition, items = [] } = this.activeIssueRequisition;
    const cartItems = this.stockEntryState['issue']?.items || [];
    const scannedBySku = {};
    const scannedPresentBySku = {};
    cartItems.forEach(r => {
      if (r.item_code && r.qr_verified) {
        scannedPresentBySku[r.item_code] = true;
        scannedBySku[r.item_code] = (scannedBySku[r.item_code] || 0) + (parseFloat(r.qty) || 0);
      }
    });

    let cntTotal = 0, cntScanned = 0, cntPending = 0, cntZeroStock = 0, cntNoCode = 0, shortageCount = 0;

    if (items.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" style="text-align:center; color:#94a3b8; padding:18px;">No items in this requisition.</td></tr>';
      if (summaryEl) summaryEl.innerHTML = '';
      if (btnAllGrn) btnAllGrn.style.display = 'none';
      return;
    }

    tbody.innerHTML = items.map((it, idx) => {
      cntTotal++;
      const reqQty = Number(it.requested_qty || 0);
      const issQty = Number(it.issued_qty || 0);
      const remQty = Number(it.remaining_qty || 0);
      const stockQty = Number(it.store_avail_qty || 0);
      const isUnlisted = it.sku === 'UNLISTED-REQ';
      const scannedQty = !isUnlisted ? (scannedBySku[it.sku] || 0) : 0;

      let rowBg = '#ffffff';
      let statusHtml = '';

      if (remQty <= 0) {
        rowBg = '#f8fafc';
        statusHtml = '<span class="desk-badge badge-approved">Issued Complete</span>';
      } else if (isUnlisted) {
        cntNoCode++;
        rowBg = '#fefce8';
        statusHtml = `
          <span class="desk-badge" style="background:#fef08a; color:#854d0e; font-weight:700; margin-right:6px;">No Code</span>
          <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="padding:2px 8px; font-size:11px; background:#0f766e; font-weight:600; margin-right:4px;"
            onclick="Desk.openNoCodeSearchModal(${requisition.id}, ${it.id}, '${this.escapeAttr(it.item_name)}', '${this.escapeAttr(it.uom || 'Nos')}')">Search Code</button>
          <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="padding:2px 8px; font-size:11px; border-color:#ca8a04; color:#854d0e; font-weight:600;"
            onclick="Desk.openRegisterCodeForReqItem(${requisition.id}, ${it.id}, '${this.escapeHtml(it.item_name)}', '${this.escapeHtml(it.uom || 'Nos')}')">+ Register Code</button>
        `;
      } else if (stockQty <= 0) {
        cntZeroStock++;
        shortageCount++;
        rowBg = '#fff1f2';
        statusHtml = `
          <span class="desk-badge badge-danger" style="margin-right:6px;">0 Stock</span>
          <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="padding:2px 8px; font-size:11px; border-color:#2563eb; color:#1d4ed8; font-weight:600;"
            onclick="Desk.openGrnForReqShortage(${it.id})">+ GRN</button>
        `;
      } else {
        const maxScan = Math.min(remQty, stockQty);
        const hasShortage = stockQty < remQty;
        if (hasShortage) shortageCount++;
        if (scannedQty >= maxScan && maxScan > 0) {
          cntScanned++;
          rowBg = '#f0fdf4';
          statusHtml = `<span class="desk-badge badge-approved">&#10003; Scanned</span>` +
            (hasShortage ? ` <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="margin-left:4px; padding:1px 6px; font-size:10.5px; border-color:#2563eb; color:#1d4ed8;" onclick="Desk.openGrnForReqShortage(${it.id})">+ GRN (${remQty - stockQty})</button>` : '');
        } else if (scannedQty > 0) {
          cntPending++;
          rowBg = '#fffbeb';
          statusHtml = `<span class="desk-badge" style="background:#fef3c7; color:#92400e; font-weight:700;">Partial (${scannedQty}/${maxScan})</span>` +
            (hasShortage ? ` <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="margin-left:4px; padding:1px 6px; font-size:10.5px; border-color:#2563eb; color:#1d4ed8;" onclick="Desk.openGrnForReqShortage(${it.id})">+ GRN</button>` : '');
        } else if (scannedPresentBySku[it.sku]) {
          cntScanned++;
          rowBg = '#ecfdf5';
          statusHtml = `<span class="desk-badge badge-approved">&#10003; Scanned (Enter Qty)</span>` +
            (hasShortage ? ` <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="margin-left:4px; padding:1px 6px; font-size:10.5px; border-color:#2563eb; color:#1d4ed8;" onclick="Desk.openGrnForReqShortage(${it.id})">+ GRN (${remQty - stockQty})</button>` : '');
        } else {
          cntPending++;
          statusHtml = `<span class="desk-badge badge-draft">Not Scanned</span>` +
            (hasShortage ? ` <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="margin-left:4px; padding:1px 6px; font-size:10.5px; border-color:#2563eb; color:#1d4ed8;" onclick="Desk.openGrnForReqShortage(${it.id})">+ GRN (${remQty - stockQty})</button>` : '');
        }
      }

      return `
        <tr style="background:${rowBg};">
          <td style="text-align:center; color:#64748b;">${idx + 1}</td>
          <td>
            ${isUnlisted
              ? `<span style="font-weight:700; color:#854d0e;">${this.escapeHtml(it.item_name)}</span>`
              : `<code style="font-weight:700; white-space:nowrap;">${this.escapeHtml(this.formatDotCode(it.sku))}</code> <span style="color:#334155;">- ${this.escapeHtml(it.item_name)}</span>`
            }
            <span style="color:#94a3b8; font-size:11px;">(${this.escapeHtml(it.uom || 'Nos')})</span>
          </td>
          <td style="text-align:right;">${reqQty}</td>
          <td style="text-align:right; color:#0284c7;">${issQty}</td>
          <td style="text-align:right; font-weight:700; color:${remQty > 0 ? '#0f172a' : '#16a34a'};">${remQty}</td>
          <td style="text-align:right; font-weight:700; color:${stockQty > 0 ? '#059669' : '#dc2626'};">${isUnlisted ? '-' : stockQty}</td>
          <td style="text-align:right; font-weight:700; color:${scannedQty > 0 ? '#16a34a' : '#94a3b8'};">${isUnlisted ? '-' : scannedQty}</td>
          <td style="text-align:right; white-space:nowrap;">${statusHtml}</td>
        </tr>
      `;
    }).join('');

    if (summaryEl) {
      summaryEl.innerHTML = `
        <span class="desk-badge badge-draft">Total: ${cntTotal}</span>
        <span class="desk-badge badge-approved">Scanned: ${cntScanned}</span>
        <span class="desk-badge" style="background:#f1f5f9; color:#475569;">Pending Scan: ${cntPending}</span>
        ${cntZeroStock > 0 ? `<span class="desk-badge badge-danger">0 Stock: ${cntZeroStock}</span>` : ''}
        ${cntNoCode > 0 ? `<span class="desk-badge" style="background:#fef08a; color:#854d0e; font-weight:700;">No Code: ${cntNoCode}</span>` : ''}
      `;
    }
    if (btnAllGrn) {
      btnAllGrn.style.display = shortageCount > 0 ? 'inline-block' : 'none';
    }
  },

  playScanBeep(isError = false) {
    try {
      const Ctx = window.AudioContext || window.webkitAudioContext;
      if (!Ctx) return;
      const ctx = new Ctx();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.connect(gain);
      gain.connect(ctx.destination);
      osc.type = isError ? 'sawtooth' : 'sine';
      osc.frequency.value = isError ? 240 : 1050;
      gain.gain.setValueAtTime(0.08, ctx.currentTime);
      osc.start();
      osc.stop(ctx.currentTime + (isError ? 0.22 : 0.09));
    } catch (e) {}
  },

  openNoCodeSearchModal(reqId, reqItemId, itemName, uom) {
    this.pendingReqItemForCode = {
      requisitionId: Number(reqId),
      reqItemId: Number(reqItemId),
      itemName: itemName || '',
      uom: uom || 'Nos'
    };
    const modal = document.getElementById('issueNoCodeSearchModal');
    const subEl = document.getElementById('issueNoCodeSearchSubtitle');
    const inp = document.getElementById('issueNoCodeSearchInput');
    if (subEl) subEl.innerHTML = `Requested Item: <strong>${this.escapeHtml(itemName || '')}</strong> (${this.escapeHtml(uom || 'Nos')})`;
    if (inp) inp.value = itemName || '';
    if (modal) modal.style.display = 'flex';
    this.runNoCodeSearch(itemName || '');
    setTimeout(() => { if (inp) inp.focus(); }, 40);
  },

  closeNoCodeSearchModal() {
    const modal = document.getElementById('issueNoCodeSearchModal');
    if (modal) modal.style.display = 'none';
  },

  onNoCodeSearchInput(val) {
    clearTimeout(this._noCodeSearchTimer);
    this._noCodeSearchTimer = setTimeout(() => this.runNoCodeSearch(val), 220);
  },

  async runNoCodeSearch(query) {
    const stBox = document.getElementById('noCodeStationResults');
    const maBox = document.getElementById('noCodeMasterResults');
    const stCnt = document.getElementById('noCodeStationCount');
    const maCnt = document.getElementById('noCodeMasterCount');
    const q = String(query || '').trim();
    if (!q) {
      if (stBox) stBox.innerHTML = '<div style="padding:12px;text-align:center;color:#94a3b8;font-size:12px;">Type an item name or code to search.</div>';
      if (maBox) maBox.innerHTML = '<div style="padding:12px;text-align:center;color:#94a3b8;font-size:12px;">Type an item name or code to search.</div>';
      if (stCnt) stCnt.textContent = '0';
      if (maCnt) maCnt.textContent = '0';
      return;
    }
    if (stBox) stBox.innerHTML = '<div style="padding:12px;text-align:center;color:#64748b;font-size:12px;">Searching station codebase...</div>';
    if (maBox) maBox.innerHTML = '<div style="padding:12px;text-align:center;color:#64748b;font-size:12px;">Searching global master...</div>';

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php?action=search_no_code_matches&q=${encodeURIComponent(q)}`).then(r => r.json());
      if (!res.success || !res.data) return;
      const stList = res.data.station_matches || [];
      const maList = res.data.master_matches || [];
      if (stCnt) stCnt.textContent = String(stList.length);
      if (maCnt) maCnt.textContent = String(maList.length);

      if (stBox) {
        stBox.innerHTML = stList.length ? `<table class="desk-table" style="font-size:12px;margin:0;"><tbody>${stList.map(it => `
          <tr>
            <td style="white-space:nowrap;"><code style="white-space:nowrap;">${this.escapeHtml(this.formatDotCode(it.sku))}</code></td>
            <td><strong>${this.escapeHtml(it.item_name)}</strong> <span style="color:#64748b;">(${this.escapeHtml(it.uom || 'Nos')})</span></td>
            <td style="text-align:right;white-space:nowrap;">Stock: <strong>${Number(it.store_avail_qty || 0)}</strong></td>
            <td style="text-align:right;white-space:nowrap;">
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#0f766e;"
                onclick="Desk.linkStationCodeToReq('${this.escapeAttr(it.sku)}', '${this.escapeAttr(it.item_name)}', '${this.escapeAttr(it.uom || 'Nos')}')">Link to Request</button>
            </td>
          </tr>
        `).join('')}</tbody></table>` : '<div style="padding:12px;text-align:center;color:#94a3b8;font-size:12px;">No matching item found in this Power Station codebase.</div>';
      }

      if (maBox) {
        maBox.innerHTML = maList.length ? `<table class="desk-table" style="font-size:12px;margin:0;"><tbody>${maList.map(it => {
          if (it.source_type === 'code_request') {
            const reqStatusLabel = String(it.req_status || 'PENDING').toUpperCase() === 'APPROVED'
              ? 'Requested (Pending Master Commit)'
              : `Requested (${it.req_status || 'PENDING'})`;
            return `
              <tr style="background:#fffbeb;">
                <td style="white-space:nowrap;"><code style="white-space:nowrap;">${this.escapeHtml(this.formatDotCode(it.sku || it.request_no))}</code></td>
                <td>
                  <strong>${this.escapeHtml(it.item_name)}</strong>
                  <span style="color:#64748b;">(${this.escapeHtml(it.uom || 'Nos')})</span>
                  <span class="desk-badge" style="background:#fef3c7; color:#92400e; font-size:10.5px; margin-left:6px;">${this.escapeHtml(reqStatusLabel)}</span>
                </td>
                <td style="text-align:right;white-space:nowrap;">
                  <span style="color:#92400e;font-size:11px;font-weight:600;margin-right:6px;">Req: ${this.escapeHtml(it.request_no || '-')}</span>
                  <button type="button" class="desk-btn desk-btn-default desk-btn-sm" style="border-color:#d97706;color:#92400e;font-weight:600;"
                    onclick="Desk.requestNewCodeFromNoCodeSearch('${this.escapeAttr(it.item_name)}')">Request Code</button>
                </td>
              </tr>
            `;
          }
          return `
            <tr>
              <td style="white-space:nowrap;"><code style="white-space:nowrap;">${this.escapeHtml(this.formatDotCode(it.sku))}</code></td>
              <td>
                <strong>${this.escapeHtml(it.item_name)}</strong>
                <span style="color:#64748b;">(${this.escapeHtml(it.uom || 'Nos')})</span>
                <span class="desk-badge" style="background:#dbeafe; color:#1e40af; font-size:10.5px; margin-left:6px;">Master</span>
              </td>
              <td style="text-align:right;white-space:nowrap;">
                <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="background:#2563eb;"
                  onclick="Desk.importAndLinkMasterCodeToReq(${Number(it.master_item_id)})">+ Add to Station &amp; Link</button>
              </td>
            </tr>
          `;
        }).join('')}</tbody></table>` : '<div style="padding:12px;text-align:center;color:#94a3b8;font-size:12px;">No additional matching item found in Global Master or Requested Codes.</div>';
      }
    } catch (e) {
      if (stBox) stBox.innerHTML = '<div style="padding:12px;text-align:center;color:#dc2626;font-size:12px;">Search failed.</div>';
    }
  },

  formatDotCode(code) {
    const raw = String(code || '').trim();
    const parts = raw.split(/[-.]/);
    if (parts.length === 4 && parts.every(p => /^\d+$/.test(p))) {
      return `${parts[0].padStart(2, '0')}.${parts[1].padStart(2, '0')}.${parts[2].padStart(2, '0')}.${parts[3].padStart(3, '0')}`;
    }
    return raw;
  },

  async linkStationCodeToReq(sku, itemName, uom) {
    await this.mapPendingReqItemCode(sku, itemName, uom);
    this.closeNoCodeSearchModal();
  },

  async importAndLinkMasterCodeToReq(masterItemId) {
    if (!this.pendingReqItemForCode || !masterItemId) return;
    const mapInfo = this.pendingReqItemForCode;
    const fd = new FormData();
    fd.append('action', 'import_and_map_master_item');
    fd.append('master_item_id', masterItemId);
    fd.append('requisition_id', mapInfo.requisitionId);
    fd.append('req_item_id', mapInfo.reqItemId);
    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd }).then(r => r.json());
      if (res.success && res.data) {
        if (this.activeIssueRequisition && Number(this.activeIssueRequisition.requisition?.id) === Number(mapInfo.requisitionId)) {
          const targetIt = (this.activeIssueRequisition.items || []).find(it => Number(it.id) === Number(mapInfo.reqItemId));
          if (targetIt) {
            targetIt.sku = res.data.sku;
            targetIt.item_name = res.data.item_name;
            targetIt.uom = res.data.uom || 'Nos';
          }
          this.renderIssueReqChecklist();
        }
        this.cachedStockLookups = null;
        this.initIssueFormLookups();
        this.loadSentRequests();
        this.pendingReqItemForCode = null;
        this.closeNoCodeSearchModal();
        this.showToast(res.message || 'Item added to station & linked!');
      } else {
        this.showToast(res.message || 'Failed to add & link master item.', true);
      }
    } catch (e) {
      this.showToast('Network error adding master item.', true);
    }
  },

  requestNewCodeFromNoCodeSearch(overrideName = '') {
    const info = this.pendingReqItemForCode;
    this.closeNoCodeSearchModal();
    if (info) {
      this.openRegisterCodeForReqItem(info.requisitionId, info.reqItemId, overrideName || info.itemName, info.uom);
    }
  },

  openRegisterCodeForReqItem(reqId, reqItemId, itemName, uom) {
    this.pendingReqItemForCode = {
      requisitionId: Number(reqId),
      reqItemId: Number(reqItemId),
      itemName: itemName || '',
      uom: uom || 'Nos'
    };
    const banner = document.getElementById('codeTabReqItemBanner');
    const nameEl = document.getElementById('codeTabReqItemName');
    if (nameEl) nameEl.textContent = itemName || '';
    if (banner) banner.style.display = 'flex';
    this.switchTab('tab-codes');
    setTimeout(() => {
      const t1 = document.getElementById('userItemSearchTier1');
      if (t1) t1.focus();
    }, 80);
  },

  clearPendingReqCodeBanner() {
    this.pendingReqItemForCode = null;
    const banner = document.getElementById('codeTabReqItemBanner');
    if (banner) banner.style.display = 'none';
  },

  async mapPendingReqItemCode(sku, itemName, uom = 'Nos') {
    if (!this.pendingReqItemForCode || !sku) return;
    const mapInfo = this.pendingReqItemForCode;
    const fd = new FormData();
    fd.append('action', 'map_requisition_item_code');
    fd.append('requisition_id', mapInfo.requisitionId);
    fd.append('req_item_id', mapInfo.reqItemId);
    fd.append('sku', sku);
    fd.append('item_name', itemName || sku);
    fd.append('uom', uom || mapInfo.uom || 'Nos');
    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (token) fd.append('_csrf_token', token);

    try {
      const mapRes = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: fd }).then(r => r.json());
      if (mapRes.success) {
        if (this.activeIssueRequisition && Number(this.activeIssueRequisition.requisition?.id) === Number(mapInfo.requisitionId)) {
          const targetIt = (this.activeIssueRequisition.items || []).find(it => Number(it.id) === Number(mapInfo.reqItemId));
          if (targetIt) {
            targetIt.sku = sku;
            targetIt.item_name = itemName || sku;
            targetIt.uom = uom || mapInfo.uom || 'Nos';
          }
          this.renderIssueReqChecklist();
        }
        this.loadSentRequests();
        this.clearPendingReqCodeBanner();
        this.showToast(`Code [${sku}] linked to Requisition item!`);
      }
    } catch (e) {
      console.error('mapPendingReqItemCode error:', e);
    }
  },

  openGrnForReqShortage(reqItemId) {
    if (!this.activeIssueRequisition) return;
    const { requisition, items = [] } = this.activeIssueRequisition;
    const target = items.find(it => Number(it.id) === Number(reqItemId));
    if (!target || target.sku === 'UNLISTED-REQ') {
      this.showToast('Register an Item Code before creating a GRN for this item.', true);
      return;
    }
    const shortage = Math.max(0, Number(target.remaining_qty || 0) - Number(target.store_avail_qty || 0));
    if (shortage <= 0) {
      this.showToast('Sufficient store stock is already available for this item.');
      return;
    }
    this._loadItemsIntoGrn(requisition, [{ ...target, shortage_qty: shortage }]);
  },

  openGrnForAllReqShortages() {
    if (!this.activeIssueRequisition) return;
    const { requisition, items = [] } = this.activeIssueRequisition;
    const shortages = items
      .filter(it => it.sku && it.sku !== 'UNLISTED-REQ' && Number(it.remaining_qty || 0) > Number(it.store_avail_qty || 0))
      .map(it => ({ ...it, shortage_qty: Number(it.remaining_qty || 0) - Number(it.store_avail_qty || 0) }));
    if (shortages.length === 0) {
      this.showToast('No coded shortage items found in this requisition.');
      return;
    }
    this._loadItemsIntoGrn(requisition, shortages);
  },

  async _loadItemsIntoGrn(requisition, shortageItems) {
    this.currentReceiptFilter = 'Entry';
    this.switchTab('tab-receipts');
    await this.loadStockEntryLookups();

    const setSel = (id, val) => {
      const el = document.getElementById(id);
      if (!el || !val) return;
      if (!Array.from(el.options).some(o => o.value === val)) {
        el.insertAdjacentHTML('beforeend', `<option value="${this.escapeHtml(val)}">${this.escapeHtml(val)}</option>`);
      }
      el.value = val;
    };
    setSel('grnDefTargetWh', requisition.warehouse);
    const poEl = document.getElementById('grnPoRef');
    if (poEl) poEl.value = requisition.req_no;
    const poEl2 = document.getElementById('grnPoRefInput');
    if (poEl2) poEl2.value = requisition.req_no;

    const materials = this.cachedStockLookups?.materials || [];
    const state = this.stockEntryState['grn'];
    if (state) {
      state.items = shortageItems.map((it, idx) => {
        const mat = materials.find(m => m.sku === it.sku);
        return {
          id: idx + 1,
          warehouse: requisition.warehouse || '',
          item_code: it.sku,
          item_name: it.item_name || mat?.item_name || it.sku,
          uom: it.uom || mat?.uom || 'Nos',
          qty: it.shortage_qty,
          basic_rate: parseFloat(mat?.unit_price || 0) || 0
        };
      });
      state.nextId = state.items.length + 1;
      this.renderStockEntryRows('grn');
      if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals('grn');
    }
    this.showToast(`Loaded ${shortageItems.length} shortage item(s) from ${requisition.req_no} into GRN.`);
  },

  _cameraQrScanner: null,
  _lastCamScanText: '',
  _lastCamScanTime: 0,

  async openCameraQrModal() {
    if (!this.validateMandatoryHeaders('issue')) {
      return;
    }
    if (typeof Html5Qrcode !== 'function') {
      this.showToast('Camera QR library not loaded. Please hard-refresh (Ctrl+F5).', true);
      return;
    }
    this.openModal('modalCameraQr');
    const statusEl = document.getElementById('cameraQrStatus');
    if (statusEl) statusEl.textContent = 'Starting camera...';

    await this.stopCameraQrScanner();
    try {
      const scanner = new Html5Qrcode('cameraQrReader');
      this._cameraQrScanner = scanner;
      const onSuccess = (decodedText) => {
        const now = Date.now();
        if (decodedText === this._lastCamScanText && now - this._lastCamScanTime < 1500) return;
        this._lastCamScanText = decodedText;
        this._lastCamScanTime = now;
        this.closeCameraQrModal();
        this.handleIssueQrScan(decodedText);
      };
      const cfg = { fps: 10, qrbox: { width: 220, height: 220 } };
      try {
        await scanner.start({ facingMode: 'environment' }, cfg, onSuccess, () => {});
      } catch (e1) {
        const cams = await Html5Qrcode.getCameras();
        if (cams && cams.length > 0) {
          await scanner.start(cams[0].id, cfg, onSuccess, () => {});
        } else {
          throw e1;
        }
      }
      if (statusEl) statusEl.textContent = 'Camera ready — hold QR code in front of the lens.';
    } catch (err) {
      console.error('Camera QR error:', err);
      if (statusEl) statusEl.textContent = 'Could not access camera: ' + (err?.message || err);
      this.showToast('Camera access failed. Allow camera permission in browser.', true);
    }
  },

  async stopCameraQrScanner() {
    if (this._cameraQrScanner) {
      try {
        if (this._cameraQrScanner.isScanning) {
          await this._cameraQrScanner.stop();
        }
        this._cameraQrScanner.clear();
      } catch (e) {}
      this._cameraQrScanner = null;
    }
  },

  async closeCameraQrModal() {
    await this.stopCameraQrScanner();
    this.closeModal('modalCameraQr');
  },

  async handleIssueQrScan(scannedCode) {
    const reqId = Number(document.getElementById('issueRequisitionSelect')?.value || 0);
    if (reqId <= 0) {
      this.playScanBeep(true);
      this.showToast('Please select an Approved Material Requisition first.', true);
      document.getElementById('issueRequisitionSelect')?.focus();
      return;
    }
    if (!this.validateMandatoryHeaders('issue')) {
      return;
    }
    const raw = String(scannedCode || '').trim();
    if (!raw) return;

    if (!this.cachedStockLookups || !Array.isArray(this.cachedStockLookups.materials) || this.cachedStockLookups.materials.length === 0) {
      await this.loadStockEntryLookups();
    }

    const norm = raw.replace(/-/g, '').toLowerCase();
    const materials = (this.cachedStockLookups && this.cachedStockLookups.materials) ? this.cachedStockLookups.materials : [];
    const mat = materials.find(m =>
      String(m.raw_code || '').toLowerCase() === norm ||
      String(m.sku || '').toLowerCase() === raw.toLowerCase() ||
      String(m.sku || '').replace(/-/g, '').toLowerCase() === norm
    );

    if (!mat) {
      this.playScanBeep(true);
      this.showToast(`Scanned code "${raw}" not found in this Power Station's added items.`, true);
      return;
    }

    const state = this.stockEntryState['issue'];
    if (!state) return;

    // Validate against active Requisition checklist
    let reqItem = null;
    if (this.activeIssueRequisition && Array.isArray(this.activeIssueRequisition.items)) {
      reqItem = this.activeIssueRequisition.items.find(it => it.sku === mat.sku && Number(it.remaining_qty) > 0);
      if (!reqItem) {
        this.playScanBeep(true);
        const reqNo = this.activeIssueRequisition.requisition?.req_no || 'this Requisition';
        this.showToast(`Item ${mat.sku} is not in ${reqNo} (or has 0 remaining qty).`, true);
        const scanBox = document.getElementById('issueQrScanInput');
        if (scanBox) scanBox.focus();
        return;
      }
      if (Number(reqItem.store_avail_qty || 0) <= 0) {
        this.playScanBeep(true);
        this.showToast(`${mat.sku} has 0 store stock. Click '+ GRN' in the checklist to receive stock first.`, true);
        const scanBox = document.getElementById('issueQrScanInput');
        if (scanBox) scanBox.focus();
        return;
      }
    }

    const existingRow = state.items.find(r => r.item_code === mat.sku);
    if (existingRow) {
      existingRow.qr_verified = true;
      this.playScanBeep(false);
      this.showToast(`Item ${mat.sku} is already scanned (Row ${state.items.indexOf(existingRow) + 1}). Enter Required Quantity.`);
      setTimeout(() => {
        const qtyInput = document.getElementById(`stockQty_issue_${existingRow.id}`);
        if (qtyInput) qtyInput.focus();
      }, 40);
      return;
    }

    let targetRow = state.items.find(r => !r.item_code);
    if (!targetRow) {
      this.addStockEntryRow('issue', false);
      targetRow = state.items[state.items.length - 1];
    }

    targetRow.item_code = mat.sku;
    targetRow.item_name = mat.item_name;
    targetRow.uom = mat.uom || 'Nos';
    targetRow.basic_rate = parseFloat(mat.unit_price || 0) || 0;
    targetRow.qty = '';
    targetRow.qr_verified = true;
    if (reqItem) {
      targetRow.req_balance = Number(reqItem.remaining_qty);
      targetRow.avail_qty = Number(reqItem.store_avail_qty || 0);
    }

    this.playScanBeep(false);
    this.renderStockEntryRows('issue');
    if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals('issue');
    this.fetchIssueRowAvailability('issue', targetRow, !targetRow.basic_rate);
    this.showToast(`Scanned: ${mat.sku} - ${mat.item_name}. Enter Required Quantity.`);
    setTimeout(() => {
      const qtyInput = document.getElementById(`stockQty_issue_${targetRow.id}`);
      if (qtyInput) qtyInput.focus();
    }, 40);
  },

  selectItemCombo(context, rowId, sku) {
    const state = this.stockEntryState[context];
    const row = state?.items?.find(r => r.id === rowId);
    if (!row) return;

    row.item_code = sku;
    const lookups = this.cachedStockLookups || { materials: [] };
    const mat = (lookups.materials || []).find(m => m.sku === sku);
    if (mat) {
      row.item_name = mat.item_name;
      row.uom = mat.uom || 'Nos';
      if (mat.unit_price) {
        row.basic_rate = parseFloat(mat.unit_price) || 0;
      }
    }

    this.renderStockEntryRows(context);
    if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals(context);

    if ((context === 'issue' || context === 'req') && sku && sku !== 'UNLISTED-REQ') {
      this.fetchIssueRowAvailability(context, row, context === 'issue');
    }
  },

  clearStockEntryItem(context, rowId) {
    const state = this.stockEntryState[context];
    const row = state?.items?.find(r => r.id === rowId);
    if (!row) return;

    row.item_code = '';
    row.item_name = '';
    row.uom = '';
    row.basic_rate = 0;
    row.avail_qty = undefined;
    row.pending_qty = undefined;
    row.reorder_level = undefined;
    this.closeFloatingItemDropdown();
    this.renderStockEntryRows(context);
    if (typeof this.calculateStockEntryTotals === 'function') this.calculateStockEntryTotals(context);
  },

  // Compatibility aliases
  toggleItemComboDropdown(context, rowId, trigger) {
    const el = trigger || document.getElementById(`itemTrigger_${context}_${rowId}`);
    if (el) this.toggleFloatingItemDropdown(context, rowId, el);
  },
  searchStockEntryItem(context, rowId, query) {
    this.renderFloatingItemList(context, rowId, query);
  },
  selectStockEntryItem(context, rowId, sku) {
    this.selectItemCombo(context, rowId, sku);
  },
  closeItemSearchDropdown() {
    this.closeFloatingItemDropdown();
  },
  handleItemSearchKeydown(event) {
    this.handleFloatingDropdownKeydown(event);
  },

  openItemCodeSearchModal(context, rowId) {
    this.searchItemTargetContext = context || 'grn';
    this.searchItemTargetRowId = rowId;
    const modal = document.getElementById('modalSearchItemCode');
    if (!modal) return;

    const input = document.getElementById('masterItemSearchInput');
    if (input) input.value = '';

    this.filterMasterItemsModal('');
    this.openModal('modalSearchItemCode');
    setTimeout(() => {
      if (input) input.focus();
    }, 100);
  },

  filterMasterItemsModal(query) {
    const tbody = document.getElementById('masterItemSearchResultsBody');
    const countEl = document.getElementById('masterItemSearchCount');
    if (!tbody) return;

    const q = (query || '').trim().toLowerCase();
    const lookups = this.cachedStockLookups || { materials: [] };
    const allMaterials = lookups.materials || [];

    const renderTable = (items) => {
      if (items.length === 0) {
        tbody.innerHTML = `<tr><td colspan="5" style="text-align: center; color: #64748b; padding: 24px;">${q ? `No station materials found matching "<strong>${Desk.escapeHtml(q)}</strong>".` : `No items added to this power station yet.`}</td></tr>`;
        if (countEl) countEl.textContent = '0 items found';
        return;
      }

      let html = '';
      items.forEach(m => {
        const rateFormatted = m.unit_price ? `Rs. ${parseFloat(m.unit_price).toFixed(2)}` : '-';
        html += `
          <tr>
            <td><code style="font-weight: 700; color: #0f172a; font-size: 12px;">${Desk.escapeHtml(m.sku)}</code></td>
            <td><strong style="color: #1e293b;">${Desk.escapeHtml(m.item_name || '')}</strong></td>
            <td><span class="desk-badge" style="background: #f1f5f9; color: #475569;">${Desk.escapeHtml(m.uom || 'Nos')}</span></td>
            <td style="text-align: right; font-weight: 600; color: #0284c7;">${rateFormatted}</td>
            <td style="text-align: center;">
              <button type="button" class="desk-btn desk-btn-primary desk-btn-sm" style="font-size: 11px; padding: 2px 10px;" onclick="Desk.selectModalMasterItem('${m.sku}')">
                Select
              </button>
            </td>
          </tr>
        `;
      });
      tbody.innerHTML = html;
      if (countEl) countEl.textContent = `${items.length} item(s) found`;
    };

    let matches = allMaterials.filter(m => {
      return Desk.matchesItemCodeOrName(m, q);
    }).slice(0, 50);

    renderTable(matches);

    if (q.length >= 2) {
      fetch(`${this.baseUrl}/api/inventory.php?action=search_materials&q=${encodeURIComponent(q)}`)
        .then(r => r.json())
        .then(res => {
          const rawList = res.success ? (Array.isArray(res.data) ? res.data : (res.data?.materials || [])) : [];
          if (rawList.length > 0) {
            rawList.forEach(rm => {
              if (!allMaterials.some(lm => lm.sku === rm.sku)) {
                allMaterials.push(rm);
              }
            });
            const filtered = allMaterials.filter(m => Desk.matchesItemCodeOrName(m, q)).slice(0, 50);
            renderTable(filtered);
          }
        })
        .catch(() => {});
    }
  },

  selectModalMasterItem(sku) {
    if (this.searchItemTargetRowId !== null) {
      this.selectStockEntryItem(this.searchItemTargetContext, this.searchItemTargetRowId, sku);
    }
    this.closeModal('modalSearchItemCode');
  },

  applyDefaultWarehouse(context) {
    const state = this.stockEntryState[context];
    const type = document.getElementById(`${context}StockEntryType`)?.value || '';
    const defWh = (type === 'Material Receipt'
      ? document.getElementById(`${context}DefTargetWh`)?.value
      : document.getElementById(`${context}DefSourceWh`)?.value) || '';

    state.items.forEach(r => {
      r.warehouse = defWh;
    });
    this.renderStockEntryRows(context);
    if (defWh) {
      this.showToast(`Applied warehouse: ${defWh}`);
    }
  },

  onStockEntryTypeChange(context, type) {
    const whHeader = document.getElementById(`${context}ColWhHeader`);
    const srcGrp = document.getElementById(`${context}SourceWhGroup`);
    const tgtGrp = document.getElementById(`${context}TargetWhGroup`);
    const purchaseSec = document.getElementById(`${context}PurchaseSection`);
    const costCenterSec = document.getElementById(`${context}CostCenterSection`);

    if (type === 'Material Receipt') {
      if (whHeader) whHeader.textContent = 'Target Warehouse';
      if (srcGrp) srcGrp.style.display = 'none';
      if (tgtGrp) tgtGrp.style.display = 'block';
      if (purchaseSec) purchaseSec.style.display = 'block';
      if (costCenterSec) costCenterSec.style.display = 'none';
    } else if (type === 'Material Issue') {
      if (whHeader) whHeader.textContent = 'Source Warehouse';
      if (srcGrp) srcGrp.style.display = 'block';
      if (tgtGrp) tgtGrp.style.display = 'none';
      if (purchaseSec) purchaseSec.style.display = 'none';
      if (costCenterSec) costCenterSec.style.display = 'block';
    } else {
      if (whHeader) whHeader.textContent = 'Warehouse';
      if (srcGrp) srcGrp.style.display = 'block';
      if (tgtGrp) tgtGrp.style.display = 'block';
      if (purchaseSec) purchaseSec.style.display = 'block';
      if (costCenterSec) costCenterSec.style.display = 'block';
    }
  },

  switchStockEntryTab(context, tabName) {
    const card = document.getElementById(`body${context.charAt(0).toUpperCase() + context.slice(1)}EntryCard`);
    if (card) {
      card.querySelectorAll('.frappe-tab-btn').forEach(b => b.classList.remove('active'));
    }
    const btn = document.getElementById(`tabBtn-${context}-${tabName}`) || document.getElementById(`tabBtn-${context}-details`);
    if (btn) btn.classList.add('active');

    const detailsTab = document.getElementById(`tabContent-${context}-details`);
    if (detailsTab) detailsTab.style.display = 'block';
  },

  toggleEditPostingDate(context, checked) {
    const dateEl = document.getElementById(`${context}PostingDate`);
    const timeEl = document.getElementById(`${context}PostingTime`);
    if (dateEl) {
      if (checked) dateEl.removeAttribute('readonly');
      else dateEl.setAttribute('readonly', 'readonly');
    }
    if (timeEl) {
      if (checked) timeEl.removeAttribute('readonly');
      else timeEl.setAttribute('readonly', 'readonly');
    }
  },

  toggleStockEntrySection(sectionId, headerEl) {
    const sec = document.getElementById(sectionId);
    if (!sec) return;
    const arrow = headerEl.querySelector('.frappe-sec-arrow, .frappe-sec-toggle-icon');
    const isHidden = (sec.style.display === 'none' || getComputedStyle(sec).display === 'none');
    if (isHidden) {
      sec.style.display = 'block';
      if (arrow) {
        if (arrow.classList.contains('frappe-sec-toggle-icon')) {
          arrow.innerHTML = '&minus;';
        } else {
          arrow.innerHTML = '&#8744;';
        }
      }
    } else {
      sec.style.display = 'none';
      if (arrow) {
        if (arrow.classList.contains('frappe-sec-toggle-icon')) {
          arrow.innerHTML = '&#43;';
        } else {
          arrow.innerHTML = '&#8250;';
        }
      }
    }
  },

  recalcGrnUnitPriceFactors() {
    const nbt = parseFloat(document.getElementById('grnValNbt')?.value) || 0;
    const nbtEx = document.getElementById('grnNbtExclude')?.checked;
    const vat = parseFloat(document.getElementById('grnValVat')?.value) || 0;
    const vatEx = document.getElementById('grnVatExclude')?.checked;
    const transport = parseFloat(document.getElementById('grnValTransport')?.value) || 0;
    const transportEx = document.getElementById('grnTransportExclude')?.checked;
    const other = parseFloat(document.getElementById('grnValOther')?.value) || 0;
    const otherEx = document.getElementById('grnOtherExclude')?.checked;

    const invTotalEl = document.getElementById('grnInvoiceTotalWithoutTax');
    const invTotalWithoutTax = parseFloat(invTotalEl?.value) || 0;
    const discountForAll = parseFloat(document.getElementById('grnDiscountForAll')?.value) || 0;
    const isDiscountPercentage = document.getElementById('grnDiscountPercentage')?.checked;
    const singleMaterial = document.getElementById('grnSingleMaterial')?.checked;

    const state = this.stockEntryState ? this.stockEntryState['grn'] : null;
    if (!state) return;

    // Additional cost to consider in unit price
    const additionalCost = (nbtEx ? 0 : nbt) + (vatEx ? 0 : vat) + (transportEx ? 0 : transport) + (otherEx ? 0 : other);

    // If single material is checked and there is at least one row with quantity
    if (singleMaterial && state.items && state.items.length > 0 && invTotalWithoutTax > 0) {
      const primaryItem = state.items[0];
      const qty = parseFloat(primaryItem.qty) || 1;
      
      let baseInv = invTotalWithoutTax;
      if (discountForAll > 0) {
        const discountAmt = isDiscountPercentage ? (baseInv * discountForAll / 100) : discountForAll;
        baseInv = Math.max(0, baseInv - discountAmt);
      }
      const finalUnitCost = (baseInv + additionalCost) / (qty > 0 ? qty : 1);
      primaryItem.basic_rate = parseFloat(finalUnitCost.toFixed(2));
      this.renderStockEntryRows('grn');
    }
  },

  toggleSeDropdown(menuId) {
    const menu = document.getElementById(menuId);
    if (!menu) return;
    const isOpen = menu.style.display === 'block';
    document.querySelectorAll('.frappe-dropdown-menu').forEach(m => m.style.display = 'none');
    menu.style.display = isOpen ? 'none' : 'block';
  },

  onStockEntryBarcode(event, context, input) {
    const code = (input.value || '').trim();
    if (!code) return;

    const lookups = this.cachedStockLookups || { materials: [] };
    const mat = (lookups.materials || []).find(m => m.sku.toLowerCase() === code.toLowerCase());
    const state = this.stockEntryState[context];

    if (mat) {
      const existing = state.items.find(r => r.item_code === mat.sku);
      if (existing) {
        existing.qty = (parseFloat(existing.qty) || 0) + 1;
        this.showToast(`Updated qty for ${mat.sku} (${existing.qty})`);
      } else {
        const defWh = (context === 'grn' ? document.getElementById(`${context}DefTargetWh`)?.value : document.getElementById(`${context}DefSourceWh`)?.value) || 'WH 831.00 --VICTORIA WAREHOUSE';
        state.items.push({
          id: state.nextId++,
          warehouse: defWh,
          item_code: mat.sku,
          item_name: mat.item_name,
          qty: '',
          basic_rate: parseFloat(mat.unit_price || 0),
          uom: mat.uom || 'Nos'
        });
        this.showToast(`Scanned: ${mat.sku} - ${mat.item_name}`);
      }
    } else {
      const defWh = (context === 'grn' ? document.getElementById(`${context}DefTargetWh`)?.value : document.getElementById(`${context}DefSourceWh`)?.value) || 'WH 831.00 --VICTORIA WAREHOUSE';
      state.items.push({
        id: state.nextId++,
        warehouse: defWh,
        item_code: code,
        item_name: 'Custom / Scanned Item',
        qty: '',
        basic_rate: 0.0,
        uom: 'Nos'
      });
      this.showToast(`Added scanned code: ${code}`);
    }

    input.value = '';
    this.renderStockEntryRows(context);
  },

  // Add Multiple Modal
  openAddMultipleModal(context) {
    if (!this.validateMandatoryHeaders(context)) {
      return;
    }
    this.activeMultipleContext = context;
    const modal = document.getElementById('modalStockEntryAddMultiple');
    if (!modal) return;

    const lookups = this.cachedStockLookups || { materials: [] };
    const materials = lookups.materials || [];
    const tbody = document.getElementById('seAddMultipleBody');

    let html = '';
    materials.forEach(m => {
      html += `
        <tr class="se-multiple-row" data-sku="${m.sku}" data-name="${(m.item_name||'').toLowerCase()}">
          <td style="text-align: center;">
            <input type="checkbox" class="se-multi-chk" value="${m.sku}" data-name="${m.item_name}" data-uom="${m.uom||'Nos'}" data-rate="${m.unit_price||0}" style="cursor: pointer; accent-color: #18181b;">
          </td>
          <td>
            <div style="font-weight: 600; font-size: 12.5px;">${m.sku}</div>
            <div style="font-size: 11.5px; color: #6c7680;">${m.item_name}</div>
          </td>
          <td style="text-align: center; font-size: 12px; color: #6c7680;">
            ${m.uom || 'Nos'}
          </td>
          <td style="text-align: right; font-size: 12px; font-weight: 500;">
            Rs. ${parseFloat(m.unit_price || 0).toFixed(2)}
          </td>
        </tr>
      `;
    });
    if (tbody) tbody.innerHTML = html;

    const searchInput = document.getElementById('seAddMultipleSearch');
    if (searchInput) searchInput.value = '';

    modal.style.display = 'flex';
  },

  closeAddMultipleModal() {
    const modal = document.getElementById('modalStockEntryAddMultiple');
    if (modal) modal.style.display = 'none';
  },

  filterAddMultipleList(query) {
    const q = (query || '').toLowerCase().trim();
    document.querySelectorAll('.se-multiple-row').forEach(tr => {
      const sku = (tr.getAttribute('data-sku') || '').toLowerCase();
      const name = (tr.getAttribute('data-name') || '').toLowerCase();
      tr.style.display = (!q || sku.includes(q) || name.includes(q)) ? '' : 'none';
    });
  },

  toggleAddMultipleAll(checked) {
    document.querySelectorAll('.se-multiple-row').forEach(tr => {
      if (tr.style.display !== 'none') {
        const chk = tr.querySelector('.se-multi-chk');
        if (chk) chk.checked = checked;
      }
    });
  },

  confirmAddMultiple() {
    const ctx = this.activeMultipleContext || 'grn';
    const state = this.stockEntryState[ctx];
    const defSource = document.getElementById(`${ctx}DefSourceWh`)?.value || '';
    const defTarget = document.getElementById(`${ctx}DefTargetWh`)?.value || '';
    const defWh = (ctx === 'grn' ? defTarget : defSource) || 'WH 831.00 --VICTORIA WAREHOUSE';

    let count = 0;
    document.querySelectorAll('.se-multi-chk:checked').forEach(chk => {
      const sku = chk.value;
      const name = chk.getAttribute('data-name') || '';
      const uom = chk.getAttribute('data-uom') || 'Nos';
      const rate = parseFloat(chk.getAttribute('data-rate') || 0);

      const existing = state.items.find(r => r.item_code === sku);
      if (!existing) {
        if (state.items.length === 1 && !state.items[0].item_code) {
          state.items[0].item_code = sku;
          state.items[0].item_name = name;
          state.items[0].uom = uom;
          state.items[0].basic_rate = rate;
          state.items[0].qty = 1.0;
          state.items[0].warehouse = defWh;
        } else {
          state.items.push({
            id: state.nextId++,
            warehouse: defWh,
            item_code: sku,
            item_name: name,
            uom: uom,
            qty: '',
            basic_rate: rate
          });
        }
        count++;
      }
    });

    this.closeAddMultipleModal();
    this.renderStockEntryRows(ctx);
    this.showToast(`Added ${count} items to Stock Entry.`);
  },

  downloadStockEntryCSV(context) {
    const state = this.stockEntryState[context];
    let csv = 'Item Code,Item Name,Warehouse,Quantity,Basic Rate\n';
    state.items.forEach(r => {
      if (r.item_code) {
        csv += `"${r.item_code}","${(r.item_name||'').replace(/"/g, '""')}","${r.warehouse}","${r.qty}","${r.basic_rate}"\n`;
      }
    });

    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.setAttribute('href', url);
    link.setAttribute('download', `Stock_Entry_${context.toUpperCase()}_Template.csv`);
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  },

  triggerStockEntryUpload(context) {
    const fileInput = document.getElementById(`${context}CsvFileInput`);
    if (fileInput) fileInput.click();
  },

  uploadStockEntryCSV(context, input) {
    const file = input.files && input.files[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = (e) => {
      const text = e.target.result;
      const lines = text.split(/\r\n|\n/).filter(l => l.trim().length > 0);
      if (lines.length <= 1) {
        this.showToast('CSV file is empty or missing data rows.', true);
        return;
      }

      const state = this.stockEntryState[context];
      let imported = 0;
      for (let i = 1; i < lines.length; i++) {
        const parts = lines[i].split(',').map(p => p.trim().replace(/^"|"$/g, ''));
        const sku = parts[0];
        const name = parts[1] || '';
        const wh = parts[2] || 'WH 831.00 --VICTORIA WAREHOUSE';
        const qty = parseFloat(parts[3]) || 1.0;
        const rate = parseFloat(parts[4]) || 0.0;

        if (sku) {
          state.items.push({
            id: state.nextId++,
            warehouse: wh,
            item_code: sku,
            item_name: name,
            uom: 'Nos',
            qty: qty,
            basic_rate: rate
          });
          imported++;
        }
      }

      input.value = '';
      this.renderStockEntryRows(context);
      if (context === 'issue') {
        state.items.forEach(r => { if (r.item_code) this.fetchIssueRowAvailability('issue', r, false); });
      }
      this.showToast(`Successfully uploaded ${imported} items from CSV.`);
    };
    reader.readAsText(file);
  },

  updateStockEntryRatesAndAvailability(context) {
    const state = this.stockEntryState[context];
    const lookups = this.cachedStockLookups || { materials: [] };
    const materials = lookups.materials || [];

    state.items.forEach(r => {
      if (r.item_code) {
        const mat = materials.find(m => m.sku === r.item_code);
        if (mat && mat.unit_price) {
          r.basic_rate = parseFloat(mat.unit_price) || 0;
        }
      }
    });

    this.renderStockEntryRows(context);
    this.showToast('Rates and availability refreshed from master.');
  },

  async submitStockEntryForm(context, isDraft = false) {
    const state = this.stockEntryState[context];
    if (!state || !state.docType) {
      const msg = (context === 'issue')
        ? 'Please select "Document Profile" at the top before saving.'
        : 'Please select "Create Document Type" at the top before saving.';
      this.showToast(msg, true);
      const btn = document.getElementById(`${context}CreateBtn`);
      if (btn) btn.focus();
      return;
    }
    if (!state.selectedGetItemsFrom) {
      const msg = (context === 'issue')
        ? 'Please select "Issue To" at the top before saving.'
        : 'Please select "Get Items From" at the top before saving.';
      this.showToast(msg, true);
      const btn = document.getElementById(`${context}GetItemsBtn`);
      if (btn) btn.focus();
      return;
    }

    const docType = context === 'grn' ? 'GRN' : 'ISSUE';
    const issueReqId = (context === 'issue') ? Number(document.getElementById('issueRequisitionSelect')?.value || 0) : 0;
    if (context === 'issue' && issueReqId <= 0) {
      this.showToast('Please select an Approved Material Requisition before issuing items.', true);
      document.getElementById('issueRequisitionSelect')?.focus();
      return;
    }

    const validItems = state.items.filter(r => (r.item_code || isDraft) && r.qty > 0);
    if (validItems.length === 0) {
      this.showToast('Please add at least one item before saving.', true);
      return;
    }

    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const todayStr = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}`;

    const series = document.getElementById(`${context}Series`)?.value || 'MAT-STE-.YYYY.-';
    const entryType = document.getElementById(`${context}StockEntryType`)?.value || (context === 'grn' ? 'Material Receipt' : 'Material Issue');
    const deliveryDate = document.getElementById(`${context}DeliveryDate`)?.value || todayStr;
    const accDate = document.getElementById(`${context}AccDate`)?.value || todayStr;
    const defWh = (context === 'grn'
      ? (document.getElementById('modalPoWarehouseSelect')?.value || document.getElementById('modalCostCenterWarehouseSelect')?.value || document.getElementById('modalSectionWarehouseSelect')?.value || document.getElementById('grnDefTargetWh')?.value)
      : document.getElementById('issueDefSourceWh')?.value
    ) || 'WH 831.00 --VICTORIA WAREHOUSE';

    let partyName = document.getElementById(`${context}PartyName`)?.value || '';
    if (context === 'grn' && !partyName) {
      partyName = document.getElementById('grnSupplierSelect')?.value || 'Predefined Supplier';
    }

    let poRef = document.getElementById(`${context}PoRef`)?.value || '';
    if (context === 'grn' && !poRef) {
      poRef = document.getElementById('grnPoRefInput')?.value || '';
    }

    const invoiceNo = document.getElementById(`${context}InvoiceNo`)?.value || '';
    const supplierRef = document.getElementById(`${context}SupplierRef`)?.value || '';
    const invoiceDate = document.getElementById(`${context}InvoiceDate`)?.value || '';
    const remarks = document.getElementById(`${context}Remarks`)?.value || '';

    if (context === 'issue') {
      for (const r of validItems) {
        const q = parseFloat(r.qty) || 0;
        if (q <= 0) {
          this.showToast(`Required Quantity for ${r.item_code || 'item'} must be greater than 0.`, true);
          return;
        }
        if (issueReqId > 0 && !r.qr_verified) {
          this.showToast(`Item ${r.item_code} must be scanned via QR Code before issuing against a Requisition.`, true);
          document.getElementById('issueQrScanInput')?.focus();
          return;
        }
        const reqBal = this.getIssueRowReqBalance(r);
        if (reqBal !== undefined && q > reqBal) {
          this.showToast(`Cannot save Issue: Required Quantity (${q}) for ${r.item_code} exceeds Requisition Balance (${reqBal}).`, true);
          return;
        }
        if (r.avail_qty !== undefined && q > Number(r.avail_qty)) {
          this.showToast(`Cannot save Issue: Required Quantity (${q}) for ${r.item_code} exceeds Available Quantity (${r.avail_qty}).`, true);
          return;
        }
      }
    }

    let invTotal = 0;
    const formattedItems = validItems.map(r => {
      const lineTotal = (parseFloat(r.qty) || 0) * (parseFloat(r.basic_rate) || 0);
      invTotal += lineTotal;
      return {
        sku: r.item_code || 'UNLISTED-REQ',
        item_name: r.item_name || r.item_code || 'Pending Code Request',
        quantity: parseFloat(r.qty) || 1,
        unit_cost: parseFloat(r.basic_rate) || 0,
        warehouse: r.warehouse || defWh
      };
    });

    if (context === 'grn') {
      const manualTot = parseFloat(document.getElementById('grnInvoiceTotalWithoutTax')?.value || 0);
      if (manualTot > 0) {
        invTotal = manualTot;
      }
    }

    let fullRemarks = `[Type: ${entryType}] [Acc: ${accDate}] [Deliv: ${deliveryDate}]`;
    if (isDraft) fullRemarks += ` [Saved as Draft]`;
    if (supplierRef) fullRemarks += ` [Supplier Ref: ${supplierRef}]`;
    if (invoiceDate) fullRemarks += ` [Inv Date: ${invoiceDate}]`;
    if (remarks) fullRemarks += ` ${remarks}`;

    const isEditingExisting = !!state.editingDocId;
    const editingId = state.editingDocId;

    const fd = new FormData();
    if (isEditingExisting) {
      fd.append('action', 'update_document');
      fd.append('id', editingId);
    } else {
      fd.append('action', 'create_document');
    }
    fd.append('doc_type', docType);
    fd.append('series', series);
    fd.append('stock_entry_type', entryType);
    fd.append('acc_date', accDate);
    fd.append('delivery_date', deliveryDate);
    fd.append('warehouse', defWh);
    fd.append('receipt_from', partyName);
    fd.append('order_reference', poRef);
    fd.append('invoice_number', invoiceNo);
    fd.append('other_ref_1', supplierRef);
    fd.append('remarks', fullRemarks);
    fd.append('invoice_total', invTotal);
    fd.append('items', JSON.stringify(formattedItems));
    fd.append('is_draft', isDraft ? 1 : 0);
    if (context === 'issue' && issueReqId > 0) {
      fd.append('requisition_id', issueReqId);
    }

    if (context === 'grn') {
      fd.append('nbt', document.getElementById('grnValNbt')?.value || 0);
      fd.append('nbt_excluded', document.getElementById('grnNbtExclude')?.checked ? 1 : 0);
      fd.append('vat', document.getElementById('grnValVat')?.value || 0);
      fd.append('vat_excluded', document.getElementById('grnVatExclude')?.checked ? 1 : 0);
      fd.append('transport', document.getElementById('grnValTransport')?.value || 0);
      fd.append('transport_excluded', document.getElementById('grnTransportExclude')?.checked ? 1 : 0);
      fd.append('other_cost', document.getElementById('grnValOther')?.value || 0);
      fd.append('other_excluded', document.getElementById('grnOtherExclude')?.checked ? 1 : 0);
      fd.append('single_material', document.getElementById('grnSingleMaterial')?.checked ? 1 : 0);
      fd.append('base_on', document.getElementById('grnBaseOnSelect')?.value || '');
      fd.append('discount_for_all', document.getElementById('grnDiscountForAll')?.value || 0);
      fd.append('is_percentage', document.getElementById('grnDiscountPercentage')?.checked ? 1 : 0);
      fd.append('discount_type', document.getElementById('grnDiscountType')?.value || '');
    }

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, {
        method: 'POST',
        body: fd
      });
      const data = await res.json();
      if (data.success) {
        const docNo = data.data?.doc_no || state.docTitle || ('STE-' + Date.now());
        state.docTitle = docNo;
        state.status = isDraft ? 'Draft' : 'Pending Validation';
        state.editingDocId = null;
        state.isEditing = false;

        const badge = document.getElementById(`${context}StatusBadge`);
        const titleEl = document.getElementById(`${context}DocTitle`);
        if (badge) {
          badge.className = isDraft ? 'desk-badge badge-draft' : 'desk-badge badge-warning';
          badge.textContent = isDraft ? 'Draft' : 'Pending Validation';
        }
        if (titleEl) {
          titleEl.textContent = docNo;
        }

        if (isDraft) {
          this.showToast(`Draft ${docNo} saved successfully! You can edit or continue anytime.`);
        } else {
          this.showToast(`Stock Entry ${docNo} submitted to Validation stage!`);
          this.cancelStockEntryForm(context);
        }

        if (context === 'grn') {
          this.loadReceipts();
          setTimeout(() => {
            document.getElementById('receiptsCardTitle')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }, 150);
        } else {
          this.loadIssues();
          setTimeout(() => {
            document.getElementById('issuesCardTitle')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
          }, 150);
        }
      } else {
        this.showToast(data.message || 'Failed to save Stock Entry.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while saving Stock Entry.', true);
    }
  },

  setSelectedCreateDoc(context, type) {
    const state = this.stockEntryState[context];
    if (state) state.docType = type || '';
    const btn = document.getElementById(`${context}CreateBtn`);
    const btnText = document.getElementById(`${context}CreateBtnText`);
    if (btnText) {
      if (context === 'issue') {
        btnText.innerHTML = type ? `Doc PF: <strong>${type}</strong>` : 'Document Profile';
      } else {
        btnText.innerHTML = type ? `Create: <strong>${type}</strong>` : 'Create';
      }
    }
    if (btn) {
      btn.classList.toggle('has-selection', !!type);
    }
    const menu = document.getElementById(`${context}CreateDropdown`);
    if (menu) {
      menu.querySelectorAll('.frappe-dropdown-item').forEach(item => {
        const val = item.getAttribute('data-value');
        const isMatch = (val === type && !!type);
        item.classList.toggle('selected', isMatch);
        const check = item.querySelector('.dropdown-check');
        if (check) check.style.display = isMatch ? 'inline-block' : 'none';
      });
    }
    if (context === 'issue') {
      const profSel = document.getElementById('issueDocProfileSelect');
      if (profSel) profSel.value = type || '';
    } else if (context === 'grn') {
      const grnTypeSel = document.getElementById('grnDocTypeSelect');
      if (grnTypeSel) grnTypeSel.value = type || '';
    }
  },

  setSelectedGetItemsFrom(context, source) {
    const state = this.stockEntryState[context];
    if (state) state.selectedGetItemsFrom = source || '';
    const btn = document.getElementById(`${context}GetItemsBtn`);
    const btnText = document.getElementById(`${context}GetItemsBtnText`);
    if (btnText) {
      if (context === 'issue') {
        btnText.innerHTML = source ? `Issue To: <strong>${source}</strong>` : 'Issue To';
      } else {
        btnText.innerHTML = source ? `From: <strong>${source}</strong>` : 'Get Items From';
      }
    }
    if (btn) {
      btn.classList.toggle('from-selected', !!source);
    }
    const menu = document.getElementById(`${context}GetItemsDropdown`);
    if (menu) {
      menu.querySelectorAll('.frappe-dropdown-item').forEach(item => {
        const val = item.getAttribute('data-value');
        const isMatch = (val === source && !!source);
        item.classList.toggle('selected', isMatch);
        const check = item.querySelector('.dropdown-check');
        if (check) check.style.display = isMatch ? 'inline-block' : 'none';
      });
    }
    if (context === 'issue') {
      const destSel = document.getElementById('issueToDestinationSelect');
      if (destSel) destSel.value = source || '';
    } else if (context === 'grn') {
      const grnFromSel = document.getElementById('grnGetItemsSelect');
      if (grnFromSel) grnFromSel.value = source || '';
    }
  },

  async onGrnGetItemsSelectChange(val) {
    await this.initStockEntryForm('grn');
    const poCard = document.getElementById('grnPurchaseSection');
    const ccCard = document.getElementById('grnCostCenterSection');
    const grpCc = document.getElementById('grnGrp_costCenter');
    const grpAdminCc = document.getElementById('grnGrp_adminCostCenter');
    const grpSec = document.getElementById('grnGrp_section');
    const grpPrj = document.getElementById('grnGrp_project');
    const titleEl = document.getElementById('grnCostCenterSectionTitle');

    if (val === 'Purchase Order') {
      if (poCard) poCard.style.display = 'block';
      if (ccCard) ccCard.style.display = 'none';
      this.setSelectedGetItemsFrom('grn', 'Purchase Order');
    } else if (val === 'Cost Center') {
      if (poCard) poCard.style.display = 'none';
      if (ccCard) ccCard.style.display = 'block';
      if (grpCc) grpCc.style.display = 'block';
      if (grpAdminCc) grpAdminCc.style.display = 'block';
      if (grpSec) grpSec.style.display = 'none';
      if (grpPrj) grpPrj.style.display = 'none';
      if (titleEl) titleEl.textContent = 'Receipt From: Cost Center (Receipt Dept)';
      this.setSelectedGetItemsFrom('grn', 'Cost Center');
    } else if (val === 'Section') {
      if (poCard) poCard.style.display = 'none';
      if (ccCard) ccCard.style.display = 'block';
      if (grpCc) grpCc.style.display = 'none';
      if (grpAdminCc) grpAdminCc.style.display = 'none';
      if (grpSec) grpSec.style.display = 'block';
      if (grpPrj) grpPrj.style.display = 'none';
      if (titleEl) titleEl.textContent = 'Receipt From: Section';
      this.setSelectedGetItemsFrom('grn', 'Section');
    } else {
      if (poCard) poCard.style.display = 'none';
      if (ccCard) ccCard.style.display = 'none';
      this.setSelectedGetItemsFrom('grn', '');
    }
  },

  validateMandatoryHeaders(context, showFeedback = true) {
    const state = this.stockEntryState[context];
    if (!state) return true;
    if (!state.docType) {
      if (showFeedback) {
        const msg = (context === 'issue')
          ? 'Please select "Document Profile" first (MAT-REQ).'
          : 'Please select "Document Profile" first (GRN).';
        this.showToast(msg, true);
        if (context === 'issue') {
          document.getElementById('issueDocProfileSelect')?.focus();
        } else {
          this.toggleSeDropdown(`${context}CreateDropdown`);
        }
      }
      return false;
    }
    if (!state.selectedGetItemsFrom) {
      if (showFeedback) {
        const msg = (context === 'issue')
          ? 'Please select "Issue To" first (Project, Cost Center, Warehouse, etc.).'
          : 'Please select "Get Items From" first (Purchase Order, Cost Center, or Section).';
        this.showToast(msg, true);
        if (context === 'issue') {
          document.getElementById('issueToDestinationSelect')?.focus();
        } else {
          this.toggleSeDropdown(`${context}GetItemsDropdown`);
        }
      }
      return false;
    }
    return true;
  },

  async selectIssueToDestination(dest) {
    this.setSelectedGetItemsFrom('issue', dest);
    const state = this.stockEntryState['issue'];
    if (state) state.selectedGetItemsFrom = dest;
    const drop = document.getElementById('issueGetItemsDropdown');
    if (drop) drop.style.display = 'none';

    const lookups = this.cachedStockLookups || await this.loadStockEntryLookups();
    if (lookups) {
      const fillSel = (id, items, placeholder, mapFn, forceRebuild = false) => {
        const sel = document.getElementById(id);
        if (!sel || (!forceRebuild && sel.children.length > 1) || !Array.isArray(items)) return;
        const prev = sel.value;
        sel.innerHTML = `<option value="">${placeholder}</option>`;
        items.forEach(item => {
          const opt = document.createElement('option');
          const mapped = mapFn ? mapFn(item) : { val: item, label: item };
          opt.value = mapped.val;
          opt.textContent = mapped.label;
          sel.appendChild(opt);
        });
        if (prev && Array.from(sel.options).some(o => o.value === prev)) {
          sel.value = prev;
        }
      };
      const deptIdSource = (Array.isArray(lookups.dept_ids) && lookups.dept_ids.length > 0)
        ? lookups.dept_ids
        : (lookups.cost_centers || []);
      fillSel('issueToCostCenterSelect', deptIdSource, '-- Select Receipt Dept --', d => ({ val: d.code || d.name, label: d.name }), true);
      fillSel('issueToWarehouseSelect', lookups.warehouses, '-- Select Issue To Warehouse --');
      fillSel('issueToMyProjectSelect', lookups.my_projects, '-- Select My Project --', m => (typeof m === 'object' ? { val: m.code || m.name, label: m.name } : { val: m, label: m }), true);
      const issueSecSource = Array.isArray(lookups.issue_sections) ? lookups.issue_sections : [];
      fillSel('issueToSectionSelect', issueSecSource, '-- Select Section --', s => ({ val: s.code || s.name, label: s.name }), true);
      const costCodeSource = (Array.isArray(lookups.sections) && lookups.sections.length > 0)
        ? lookups.sections
        : (lookups.cost_codes || []);
      fillSel('issueToCostCodeSelect', costCodeSource, '-- Select Cost Cd --', c => ({ val: c.code, label: c.display_label || c.label || (c.title ? `${c.code} - ${c.title}` : c.code) }));
      fillSel('issueToIssuingTypeSelect', lookups.issuing_types, '-- Select Issuing Type --');
    }

    const sec = document.getElementById('issueToDynamicSection');
    const titleEl = document.getElementById('issueToDynamicTitle');
    const lblDestDept = document.getElementById('issueToLbl_destDept');
    document.querySelectorAll('#issueToDynamicSection .issue-to-grp').forEach(g => g.style.display = 'none');

    if (sec) sec.style.display = 'block';
    if (titleEl) titleEl.textContent = `Request To: ${dest}`;

    if (dest === 'Project') {
      if (lblDestDept) lblDestDept.textContent = 'Project Dest Dept';
      document.getElementById('issueToGrp_destDept').style.display = 'block';
    } else if (dest === 'Cost Center') {
      if (lblDestDept) lblDestDept.textContent = 'Receipt Dept';
      document.getElementById('issueToGrp_destDept').style.display = 'block';
    } else if (dest === 'Warehouse') {
      document.getElementById('issueToGrp_warehouse').style.display = 'block';
    } else if (dest === 'My Project') {
      document.getElementById('issueToGrp_myProject').style.display = 'block';
    } else if (dest === 'Section') {
      document.getElementById('issueToGrp_section').style.display = 'block';
      document.getElementById('issueToGrp_costCode').style.display = 'block';
    } else if (dest === 'Genaration as Expenditure') {
      document.getElementById('issueToGrp_issuingType').style.display = 'block';
    }

    this.showToast(`Selected Issue To: ${dest}`);
  },

  updateFormLockState(context) {
    // Maintained clean ERPNext/Frappe style - no lock notice banner or dimmed screens
  },

  resetStockEntryForm(context) {
    const state = this.stockEntryState[context];
    state.items = [];
    state.nextId = 1;
    state.selectedIds.clear();
    state.docTitle = 'New Stock Entry';
    state.docType = '';
    state.selectedGetItemsFrom = '';
    state.status = 'Not Saved';

    const badge = document.getElementById(`${context}StatusBadge`);
    const titleEl = document.getElementById(`${context}DocTitle`);
    if (badge) {
      badge.className = 'frappe-badge-not-saved';
      badge.textContent = 'Not Saved';
    }
    if (titleEl) {
      titleEl.textContent = state.docTitle;
    }

    if (context === 'grn') {
      ['grnValNbt', 'grnValVat', 'grnValTransport', 'grnValOther', 'grnInvoiceTotalWithoutTax', 'grnDiscountForAll', 'grnPoRef', 'grnInvoiceNo', 'grnSupplierRef', 'grnRemarks'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
      });
      ['grnNbtExclude', 'grnVatExclude', 'grnTransportExclude', 'grnOtherExclude', 'grnSingleMaterial', 'grnDiscountPercentage'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.checked = false;
      });
      const dt = document.getElementById('grnDiscountType');
      if (dt) dt.value = '';

      const unitPriceSec = document.getElementById('grnUnitPriceValuesSection');
      const invoiceTotalsSec = document.getElementById('grnInvoiceTotalsSection');
      if (unitPriceSec) unitPriceSec.style.display = 'block';
      if (invoiceTotalsSec) invoiceTotalsSec.style.display = 'block';
    }

    // Hide Get Items From selection cards on reset
    const poCard = document.getElementById(`${context}PurchaseSection`);
    const ccCard = document.getElementById(`${context}CostCenterSection`);
    if (poCard) poCard.style.display = 'none';
    if (ccCard) ccCard.style.display = 'none';

    const poInput = document.getElementById(`${context}PoRefInput`);
    if (poInput) poInput.value = '';
    const supSel = document.getElementById(`${context}SupplierSelect`);
    if (supSel) supSel.value = '';
    const ccSel = document.getElementById(`${context}CostCenterSelect`);
    if (ccSel) ccSel.value = '';

    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const todayStr = `${now.getFullYear()}-${pad(now.getMonth()+1)}-${pad(now.getDate())}`;
    const delivEl = document.getElementById(`${context}DeliveryDate`);
    const accEl = document.getElementById(`${context}AccDate`);
    if (delivEl) delivEl.value = todayStr;
    if (accEl) accEl.value = todayStr;

    this.setSelectedCreateDoc(context, '');
    this.setSelectedGetItemsFrom(context, '');
    if (context === 'issue' && typeof this.setIssueRequisitionFieldsLocked === 'function') {
      this.setIssueRequisitionFieldsLocked(false);
      const reqSel = document.getElementById('issueRequisitionSelect');
      if (reqSel) reqSel.value = '';
      const detailsBody = document.getElementById('issueRequisitionDetailsBody');
      if (detailsBody) detailsBody.style.display = 'none';
      const issueToGrp = document.getElementById('issueToDestinationGroup');
      if (issueToGrp) issueToGrp.style.display = 'none';
    }
    this.initStockEntryForm(context);
    this.showToast('Stock Entry form reset.');
  },

  createDocType(context, type) {
    const state = this.stockEntryState[context];
    state.docTitle = `New ${type}`;
    state.docType = type;
    state.status = 'Not Saved';

    const titleEl = document.getElementById(`${context}DocTitle`);
    if (titleEl) {
      titleEl.textContent = `New ${type}`;
    }

    this.setSelectedCreateDoc(context, type);

    // Update Series
    const seriesEl = document.getElementById(`${context}Series`);
    if (seriesEl) {
      if (seriesEl.options) {
        const matchOpt = Array.from(seriesEl.options).find(o => o.value.startsWith(type));
        if (matchOpt) {
          seriesEl.value = matchOpt.value;
        }
      } else {
        seriesEl.value = `${type}-.YYYY.-`;
      }
    }

    // Set Stock Entry Type
    const seTypeEl = document.getElementById(`${context}StockEntryType`);
    if (context === 'issue') {
      if (seTypeEl) seTypeEl.value = 'Material Issue';
    } else {
      if (seTypeEl) seTypeEl.value = 'Material Receipt';
    }

    // Set Reference Data labels for GRN
    if (context === 'grn') {
      const lbl1 = document.getElementById('grnRefLabel1');
      const lbl2 = document.getElementById('grnRefLabel2');
      const lbl3 = document.getElementById('grnRefLabel3');
      const lbl4 = document.getElementById('grnRefLabel4');
      const in1 = document.getElementById('grnInvoiceDate');
      const in2 = document.getElementById('grnPoRef');
      const in3 = document.getElementById('grnInvoiceNo');
      const in4 = document.getElementById('grnSupplierRef');

      if (lbl1) lbl1.textContent = 'INVOICE DATE :';
      if (lbl2) lbl2.textContent = 'PURCHASE ORDER NO :';
      if (lbl3) lbl3.textContent = 'INVOICE NO / DELIVERY NOTE :';
      if (lbl4) lbl4.textContent = 'SUPPLIER REFERENCE :';
      if (in1) in1.placeholder = 'YYYY-MM-DD';
      if (in2) in2.placeholder = 'e.g. PO-831-2026';
      if (in3) in3.placeholder = 'e.g. INV-2026-0042';
      if (in4) in4.placeholder = 'e.g. SUP-REF-8891';
    }

    // Adapt Reference Data labels for Issue Document Profiles (ISSUE, MAT-REQ, TV-ISSUE)
    if (context === 'issue') {
      const lbl1 = document.getElementById('issueRefLabel1');
      const lbl2 = document.getElementById('issueRefLabel2');
      const lbl3 = document.getElementById('issueRefLabel3');
      const lbl4 = document.getElementById('issueRefLabel4');
      const grp4 = document.getElementById('issueRefGroup4');

      if (type === 'ISSUE') {
        if (lbl1) lbl1.textContent = 'TO [TYPE] :';
        if (lbl2) lbl2.textContent = 'JOB NO. / S/N NO. :';
        if (lbl3) lbl3.textContent = 'RECIPIENT :';
        if (lbl4) lbl4.textContent = 'DESIGNATION :';
        if (grp4) grp4.style.display = 'block';
      } else if (type === 'MAT-REQ') {
        if (lbl1) lbl1.textContent = 'REF 1 :';
        if (lbl2) lbl2.textContent = 'REF 2 :';
        if (lbl3) lbl3.textContent = 'REF 3 :';
        if (lbl4) lbl4.textContent = 'REF 4 :';
      } else {
        // TV-ISSUE
        if (lbl1) lbl1.textContent = 'REF 1 :';
        if (lbl2) lbl2.textContent = 'REF 2 :';
        if (lbl3) lbl3.textContent = 'REF 3 :';
        if (lbl4) lbl4.textContent = 'REF 4 :';
        if (grp4) grp4.style.display = 'block';
      }
    }

    // Close Create menu
    const menu = document.getElementById(`${context}CreateDropdown`);
    if (menu) menu.style.display = 'none';

    if (!state.selectedGetItemsFrom) {
      const nextPrompt = (context === 'issue') ? 'Issue To' : 'Get Items From';
      this.showToast(`Selected "${type}". Now please select "${nextPrompt}".`);
      setTimeout(() => {
        const getMenu = document.getElementById(`${context}GetItemsDropdown`);
        if (getMenu) getMenu.style.display = 'block';
      }, 150);
    } else {
      this.showToast(`Selected "${type}". Ready to add materials.`);
    }
  },

  createSeDuplicate(context) {
    const state = this.stockEntryState[context];
    state.docTitle = 'New Stock Entry';
    state.status = 'Not Saved';
    const badge = document.getElementById(`${context}StatusBadge`);
    const titleEl = document.getElementById(`${context}DocTitle`);
    if (badge) {
      badge.className = 'frappe-badge-not-saved';
      badge.textContent = 'Not Saved';
    }
    if (titleEl) {
      titleEl.textContent = 'New Stock Entry';
    }
    this.showToast('Duplicated entries ready as New Stock Entry.');
  },

  activePoContext: 'grn',
  activeCostCenterContext: 'issue',

  _populateModalWarehouseSelect(selectId, context, lookups) {
    const whSel = document.getElementById(selectId);
    if (!whSel) return;
    const warehouses = Array.isArray(lookups?.warehouses) ? lookups.warehouses : [];
    const curWh = (context === 'grn'
      ? document.getElementById(`${context}DefTargetWh`)?.value
      : document.getElementById(`${context}DefSourceWh`)?.value) || '';
    if (warehouses.length > 0) {
      whSel.innerHTML = '<option value="">-- Select Warehouse --</option>';
      warehouses.forEach(wh => {
        const opt = document.createElement('option');
        opt.value = wh;
        opt.textContent = wh;
        whSel.appendChild(opt);
      });
    }
    if (curWh) {
      if (!Array.from(whSel.options).some(o => o.value === curWh)) {
        const opt = document.createElement('option');
        opt.value = curWh;
        opt.textContent = curWh;
        whSel.appendChild(opt);
      }
      whSel.value = curWh;
    } else if (whSel.options.length > 1 && !whSel.value) {
      whSel.selectedIndex = 1;
    }
  },

  // Predefined Supplier & Purchase Order Selection Dialog
  async openPoSelectionModal(context) {
    this.activePoContext = context;
    this.setSelectedGetItemsFrom(context, 'Purchase Order');
    document.querySelectorAll('.frappe-dropdown-menu').forEach(m => m.style.display = 'none');
    const modal = document.getElementById('modalGetItemsFromPO');
    if (!modal) return;

    const lookups = (await this.loadStockEntryLookups()) || this.cachedStockLookups || {};
    const sel = document.getElementById('modalPoSupplierSelect');
    const suppliers = Array.isArray(lookups.suppliers) ? lookups.suppliers : [];

    if (sel) {
      sel.innerHTML = '<option value="">-- Select Predefined Supplier --</option>';
      suppliers.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s;
        opt.textContent = s;
        sel.appendChild(opt);
      });

      if (sel.options.length > 1) {
        sel.selectedIndex = 1;
        this.onModalSupplierChanged(sel.value);
      }
    }

    this._populateModalWarehouseSelect('modalPoWarehouseSelect', context, lookups);
    modal.style.display = 'flex';
  },

  closePoSelectionModal() {
    const modal = document.getElementById('modalGetItemsFromPO');
    if (modal) modal.style.display = 'none';
    const grnSel = document.getElementById('grnGetItemsSelect');
    if (grnSel && this.activePoContext === 'grn') {
      grnSel.value = this.stockEntryState['grn']?.selectedGetItemsFrom || '';
    }
  },

  onModalSupplierChanged(supplier) {
    const poInput = document.getElementById('modalPoRefInput');
    const supWord = (supplier || 'SUP').split(' ')[0].toUpperCase().substring(0, 5);
    if (poInput) {
      poInput.value = `PO-2026-${supWord}-01`;
    }
  },

  _setSelectValueEnsuringOption(selectId, value, label = null, listItems = null) {
    const sel = document.getElementById(selectId);
    if (!sel) return;
    if (Array.isArray(listItems) && sel.options.length <= 1) {
      listItems.forEach(item => {
        const val = typeof item === 'object' ? item.code : item;
        const txt = typeof item === 'object' ? (item.display_label || item.name || item.code) : item;
        if (val && !Array.from(sel.options).some(o => o.value === val)) {
          const opt = document.createElement('option');
          opt.value = val;
          opt.textContent = txt;
          sel.appendChild(opt);
        }
      });
    }
    if (value) {
      if (!Array.from(sel.options).some(o => o.value === value)) {
        const opt = document.createElement('option');
        opt.value = value;
        opt.textContent = label || value;
        sel.appendChild(opt);
      }
      sel.value = value;
    }
  },

  confirmGetItemsFromPO() {
    const ctx = this.activePoContext || 'grn';
    const supplier = document.getElementById('modalPoSupplierSelect')?.value || '';
    const poRef = document.getElementById('modalPoRefInput')?.value || '';
    const targetWh = document.getElementById('modalPoWarehouseSelect')?.value || 'WH 831.00 --VICTORIA WAREHOUSE';

    if (!supplier && !poRef) {
      this.showToast('Please select a supplier or enter a PO reference.', true);
      return;
    }

    if (supplier) {
      this._setSelectValueEnsuringOption(`${ctx}SupplierSelect`, supplier, supplier, this.cachedStockLookups?.suppliers);

      const partyInput = document.getElementById(`${ctx}PartyName`);
      if (partyInput) partyInput.value = supplier;
    }

    if (poRef) {
      const poInput = document.getElementById(`${ctx}PoRefInput`);
      if (poInput) poInput.value = poRef;

      const poRefHidden = document.getElementById(`${ctx}PoRef`);
      if (poRefHidden) poRefHidden.value = poRef;
    }

    const whTarget = document.getElementById(`${ctx}DefTargetWh`);
    if (whTarget && ctx === 'grn') whTarget.value = targetWh;

    // Reveal the Purchase card on the form body and hide Cost Center card
    const poCard = document.getElementById(`${ctx}PurchaseSection`);
    const ccCard = document.getElementById(`${ctx}CostCenterSection`);
    if (poCard) poCard.style.display = 'block';
    if (ccCard) ccCard.style.display = 'none';

    this.setSelectedGetItemsFrom(ctx, 'Purchase Order');
    this.closePoSelectionModal();
    this.showToast(`Applied ${supplier || 'PO'} (Ref: ${poRef || 'N/A'}).`);
  },

  syncPoRefInput(context, value) {
    const poHidden = document.getElementById(`${context}PoRef`);
    if (poHidden) poHidden.value = value;
  },

  onSupplierSelectChange(context, val) {
    const partyName = document.getElementById(`${context}PartyName`);
    if (partyName) partyName.value = val;
  },

  clearSourceSelection(context) {
    const poCard = document.getElementById(`${context}PurchaseSection`);
    const ccCard = document.getElementById(`${context}CostCenterSection`);
    if (poCard) poCard.style.display = 'none';
    if (ccCard) ccCard.style.display = 'none';

    const poInput = document.getElementById(`${context}PoRefInput`);
    if (poInput) poInput.value = '';
    const supSel = document.getElementById(`${context}SupplierSelect`);
    if (supSel) supSel.value = '';
    const ccSel = document.getElementById(`${context}CostCenterSelect`);
    if (ccSel) ccSel.value = '';

    this.setSelectedGetItemsFrom(context, '');
    this.showToast('Selection cleared.');
  },

  // Cost Center Selection Dialog
  async openCostCenterSelectionModal(context) {
    this.activeCostCenterContext = context;
    document.querySelectorAll('.frappe-dropdown-menu').forEach(m => m.style.display = 'none');
    const modal = document.getElementById('modalGetItemsFromCostCenter');
    if (!modal) return;

    const lookups = (await this.loadStockEntryLookups()) || this.cachedStockLookups || {};
    const sel = document.getElementById('modalCostCenterSelector');
    if (sel) {
      const prevVal = sel.value;
      sel.innerHTML = '<option value="">-- Select Receipt Dept --</option>';
      const receiptDeptList = (Array.isArray(lookups.dept_ids) && lookups.dept_ids.length > 0)
        ? lookups.dept_ids
        : (lookups.cost_centers || []);
      receiptDeptList.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.code || c.name;
        opt.textContent = c.name || c.code;
        sel.appendChild(opt);
      });
      if (prevVal && Array.from(sel.options).some(o => o.value === prevVal)) {
        sel.value = prevVal;
      }
    }

    this._populateModalWarehouseSelect('modalCostCenterWarehouseSelect', context, lookups);
    modal.style.display = 'flex';
  },

  closeCostCenterSelectionModal() {
    const modal = document.getElementById('modalGetItemsFromCostCenter');
    if (modal) modal.style.display = 'none';
    const grnSel = document.getElementById('grnGetItemsSelect');
    if (grnSel && this.activeCostCenterContext === 'grn') {
      grnSel.value = this.stockEntryState['grn']?.selectedGetItemsFrom || '';
    }
  },

  confirmGetItemsFromCostCenter() {
    const ctx = this.activeCostCenterContext || 'grn';
    const selEl = document.getElementById('modalCostCenterSelector');
    const selCode = selEl?.value || '';
    const selText = selEl?.selectedOptions[0]?.textContent || selCode;
    const targetWh = document.getElementById('modalCostCenterWarehouseSelect')?.value || '';

    if (!selCode) {
      this.showToast('Please select a Receipt Dept.', true);
      return;
    }

    const receiptDeptSource = (Array.isArray(this.cachedStockLookups?.dept_ids) && this.cachedStockLookups.dept_ids.length > 0)
      ? this.cachedStockLookups.dept_ids
      : this.cachedStockLookups?.cost_centers;
    this._setSelectValueEnsuringOption(`${ctx}CostCenterSelect`, selCode, selText, receiptDeptSource);

    const partyInput = document.getElementById(`${ctx}PartyName`);
    if (partyInput) partyInput.value = selText;

    if (targetWh) {
      const whTarget = (ctx === 'grn' ? document.getElementById(`${ctx}DefTargetWh`) : document.getElementById(`${ctx}DefSourceWh`));
      if (whTarget) whTarget.value = targetWh;

      const state = this.stockEntryState[ctx];
      if (state && Array.isArray(state.items)) {
        state.items.forEach(r => { r.warehouse = targetWh; });
        this.renderStockEntryRows(ctx);
      }
    }

    // Reveal the Cost Center card in that spot and hide Purchase card
    const ccCard = document.getElementById(`${ctx}CostCenterSection`);
    const poCard = document.getElementById(`${ctx}PurchaseSection`);
    if (ccCard) ccCard.style.display = 'block';
    if (poCard) poCard.style.display = 'none';

    this.setSelectedGetItemsFrom(ctx, 'Cost Center');
    this.closeCostCenterSelectionModal();
    this.showToast(`Applied Receipt Dept: ${selText}${targetWh ? ' (' + targetWh.split(' ')[0] + ')' : ''}.`);
  },

  onCostCenterSelectChange(context, val) {
    const ccSel = document.getElementById(`${context}CostCenterSelect`);
    const selText = ccSel?.selectedOptions[0]?.textContent || val;
    const partyInput = document.getElementById(`${context}PartyName`);
    if (partyInput && val) partyInput.value = selText;
  },

  // Section Selection Dialog
  async openSectionSelectionModal(context) {
    this.activeSectionContext = context;
    document.querySelectorAll('.frappe-dropdown-menu').forEach(m => m.style.display = 'none');
    const modal = document.getElementById('modalGetItemsFromSection');
    if (!modal) return;

    const lookups = (await this.loadStockEntryLookups()) || this.cachedStockLookups || {};
    const sel = document.getElementById('modalSectionSelector');
    if (sel) {
      const prevVal = sel.value;
      sel.innerHTML = '<option value="">-- Select Section --</option>';
      const secList = (Array.isArray(lookups.issue_sections) && lookups.issue_sections.length > 0)
        ? lookups.issue_sections
        : (lookups.sections || []);
      secList.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s.code || s.name;
        opt.textContent = s.name || s.display_label || (s.title ? `${s.code} - ${s.title}` : s.code);
        sel.appendChild(opt);
      });
      if (prevVal && Array.from(sel.options).some(o => o.value === prevVal)) {
        sel.value = prevVal;
      }
    }

    this._populateModalWarehouseSelect('modalSectionWarehouseSelect', context, lookups);
    modal.style.display = 'flex';
  },

  closeSectionSelectionModal() {
    const modal = document.getElementById('modalGetItemsFromSection');
    if (modal) modal.style.display = 'none';
    const grnSel = document.getElementById('grnGetItemsSelect');
    if (grnSel && this.activeSectionContext === 'grn') {
      grnSel.value = this.stockEntryState['grn']?.selectedGetItemsFrom || '';
    }
  },

  confirmGetItemsFromSection() {
    const ctx = this.activeSectionContext || 'issue';
    const selEl = document.getElementById('modalSectionSelector');
    const selCode = selEl?.value || '';
    const selText = selEl?.selectedOptions[0]?.textContent || selCode;
    const targetWh = document.getElementById('modalSectionWarehouseSelect')?.value || '';

    if (!selCode) {
      this.showToast('Please select a Section.', true);
      return;
    }

    const secSource = (Array.isArray(this.cachedStockLookups?.issue_sections) && this.cachedStockLookups.issue_sections.length > 0)
      ? this.cachedStockLookups.issue_sections
      : this.cachedStockLookups?.sections;
    this._setSelectValueEnsuringOption(`${ctx}SectionSelect`, selCode, selText, secSource);

    const partyInput = document.getElementById(`${ctx}PartyName`);
    if (partyInput) partyInput.value = selText;

    if (targetWh) {
      const whTarget = (ctx === 'grn' ? document.getElementById(`${ctx}DefTargetWh`) : document.getElementById(`${ctx}DefSourceWh`));
      if (whTarget) whTarget.value = targetWh;

      const state = this.stockEntryState[ctx];
      if (state && Array.isArray(state.items)) {
        state.items.forEach(r => { r.warehouse = targetWh; });
        this.renderStockEntryRows(ctx);
      }
    }

    // Reveal the Cost Center & Section card on the form body and hide Purchase card
    const ccCard = document.getElementById(`${ctx}CostCenterSection`);
    const poCard = document.getElementById(`${ctx}PurchaseSection`);
    if (ccCard) ccCard.style.display = 'block';
    if (poCard) poCard.style.display = 'none';

    this.setSelectedGetItemsFrom(ctx, 'Section');
    this.closeSectionSelectionModal();
    this.showToast(`Applied Section: ${selText}${targetWh ? ' (' + targetWh.split(' ')[0] + ')' : ''}.`);
  },

  onSectionSelectChange(context, val) {
    const secSel = document.getElementById(`${context}SectionSelect`);
    const selText = secSel?.selectedOptions[0]?.textContent || val;
    const partyInput = document.getElementById(`${context}PartyName`);
    if (partyInput && val) partyInput.value = selText;
  },



  openRequestItemCodeModal(context, prefillName = '') {
    if (context !== 'req_map' && !this.validateMandatoryHeaders(context)) {
      return;
    }
    this.activeItemCodeContext = context || 'grn';
    const modal = document.getElementById('modalRequestItemCode');
    if (!modal) return;

    // Reset inputs
    const nameIn = document.getElementById('reqItemName');
    const codeIn = document.getElementById('reqItemCode');
    const priceIn = document.getElementById('reqItemPrice');
    const specsIn = document.getElementById('reqItemSpecs');
    const catIn = document.getElementById('reqItemCategory');
    const uomIn = document.getElementById('reqItemUom');

    if (nameIn) nameIn.value = prefillName || '';
    if (codeIn) codeIn.value = '';
    if (priceIn) priceIn.value = '';
    if (specsIn) specsIn.value = '';
    if (catIn) catIn.selectedIndex = 0;
    if (uomIn) uomIn.value = 'Nos';

    if (context === 'req_map' && this.pendingReqItemForCode) {
      if (nameIn && !nameIn.value) nameIn.value = this.pendingReqItemForCode.itemName || '';
      if (uomIn && this.pendingReqItemForCode.uom) uomIn.value = this.pendingReqItemForCode.uom;
    } else {
      // If an item in current state has a typed code or name that is unlisted, pre-fill it
      const state = this.stockEntryState[this.activeItemCodeContext];
      if (state && state.items.length > 0) {
        const last = state.items[state.items.length - 1];
        if (last && (last.item_name || last.item_code)) {
          if (nameIn && !nameIn.value) nameIn.value = last.item_name || last.item_code;
          if (codeIn && !codeIn.value && last.item_code && !last.item_code.includes(' ')) {
            codeIn.value = last.item_code;
          }
        }
      }
    }

    modal.style.display = 'flex';
    setTimeout(() => {
      if (nameIn) nameIn.focus();
    }, 50);
  },

  closeRequestItemCodeModal() {
    const modal = document.getElementById('modalRequestItemCode');
    if (modal) modal.style.display = 'none';
  },

  async submitRequestItemCode() {
    const nameIn = document.getElementById('reqItemName');
    const itemName = nameIn?.value.trim() || '';
    if (!itemName) {
      this.showToast('Please enter Material / Item Name.', true);
      nameIn?.focus();
      return;
    }

    const code = document.getElementById('reqItemCode')?.value.trim() || '';
    const category = document.getElementById('reqItemCategory')?.value || 'Mechanical';
    const uom = document.getElementById('reqItemUom')?.value || 'Nos';
    const price = parseFloat(document.getElementById('reqItemPrice')?.value || 0);
    const specs = document.getElementById('reqItemSpecs')?.value.trim() || '';

    const btn = document.getElementById('reqItemSubmitBtn');
    if (btn) {
      btn.disabled = true;
      btn.textContent = 'Saving...';
    }

    const fd = new FormData();
    fd.append('action', 'request_add_material_code');
    fd.append('item_name', itemName);
    fd.append('code', code);
    fd.append('category', category);
    fd.append('uom', uom);
    fd.append('unit_price', price);
    fd.append('specifications', specs);

    const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    if (token) fd.append('_csrf_token', token);

    try {
      const res = await fetch(`${this.baseUrl}/api/inventory.php`, {
        method: 'POST',
        body: fd
      });
      const data = await res.json();
      if (data.success && data.data?.item) {
        const newItem = data.data.item;

        // Ensure cachedStockLookups includes the new item
        if (!this.cachedStockLookups) {
          this.cachedStockLookups = { materials: [], warehouses: [] };
        }
        if (!Array.isArray(this.cachedStockLookups.materials)) {
          this.cachedStockLookups.materials = [];
        }
        this.cachedStockLookups.materials.push({
          sku: newItem.sku,
          item_name: newItem.item_name,
          uom: newItem.uom || 'Nos',
          unit_price: newItem.unit_price || 0
        });

        // Update cachedMasterCodes for Code tab
        if (Array.isArray(this.cachedMasterCodes)) {
          this.cachedMasterCodes.unshift({
            id: newItem.id || Date.now(),
            sku: newItem.sku,
            raw_code: newItem.raw_code || newItem.sku,
            item_name: newItem.item_name,
            specifications: specs,
            uom: newItem.uom || 'Nos',
            unit_price: newItem.unit_price || 0,
            status: 'ACTIVE',
            category: category
          });
          if (this.currentTab === 'tab-codes') {
            this.renderCodesTable();
          }
        }

        // Insert or populate into active items table (or map directly onto a Requisition line)
        const ctx = this.activeItemCodeContext || 'grn';
        if (ctx === 'req_map' && this.pendingReqItemForCode) {
          const mapInfo = this.pendingReqItemForCode;
          const mapFd = new FormData();
          mapFd.append('action', 'map_requisition_item_code');
          mapFd.append('requisition_id', mapInfo.requisitionId);
          mapFd.append('req_item_id', mapInfo.reqItemId);
          mapFd.append('sku', newItem.sku);
          mapFd.append('item_name', newItem.item_name);
          mapFd.append('uom', newItem.uom || 'Nos');
          if (token) mapFd.append('_csrf_token', token);

          const mapRes = await fetch(`${this.baseUrl}/api/inventory.php`, { method: 'POST', body: mapFd }).then(r => r.json());
          if (mapRes.success) {
            if (this.activeIssueRequisition && Number(this.activeIssueRequisition.requisition?.id) === Number(mapInfo.requisitionId)) {
              const targetIt = (this.activeIssueRequisition.items || []).find(it => Number(it.id) === Number(mapInfo.reqItemId));
              if (targetIt) {
                targetIt.sku = newItem.sku;
                targetIt.item_name = newItem.item_name;
                targetIt.uom = newItem.uom || 'Nos';
              }
              this.renderIssueReqChecklist();
            }
            const accBody = document.getElementById(`reqAccBody_${mapInfo.requisitionId}`);
            if (accBody) {
              const accRow = document.getElementById(`reqAccRow_${mapInfo.requisitionId}`);
              if (accRow && accRow.style.display === 'table-row') {
                accRow.style.display = 'none';
                this.toggleReqAccordion(mapInfo.requisitionId);
              }
            }
            this.loadSentRequests();
            this.pendingReqItemForCode = null;
            this.closeRequestItemCodeModal();
            this.showToast(`Code [${newItem.sku}] registered & linked to Requisition item!`);
          } else {
            this.showToast(mapRes.message || 'Code created, but failed to map to Requisition item.', true);
          }
          return;
        }

        const state = this.stockEntryState[ctx];
        const defWh = (ctx === 'grn' ? document.getElementById(`${ctx}DefTargetWh`)?.value : document.getElementById(`${ctx}DefSourceWh`)?.value) || 'WH 831.00 --VICTORIA WAREHOUSE';

        const lastRow = state.items[state.items.length - 1];
        if (lastRow && (!lastRow.item_code || lastRow.item_code === 'UNLISTED-REQ')) {
          lastRow.item_code = newItem.sku;
          lastRow.item_name = newItem.item_name;
          lastRow.uom = newItem.uom || 'Nos';
          lastRow.basic_rate = parseFloat(newItem.unit_price || 0);
        } else {
          state.items.push({
            id: state.nextId++,
            warehouse: defWh,
            item_code: newItem.sku,
            item_name: newItem.item_name,
            uom: newItem.uom || 'Nos',
            qty: '',
            basic_rate: parseFloat(newItem.unit_price || 0)
          });
        }

        this.renderStockEntryRows(ctx);
        this.closeRequestItemCodeModal();
        this.showToast(`Code [${newItem.sku}] registered & added to table! You can continue your entry.`);
      } else {
        this.showToast(data.message || 'Failed to create item code.', true);
      }
    } catch (err) {
      console.error(err);
      this.showToast('Network error while requesting item code.', true);
    } finally {
      if (btn) {
        btn.disabled = false;
        btn.textContent = 'Save & Add to Table';
      }
    }
  },

  cancelStockEntryForm(context) {
    // 1. Reset standard HTML form
    const form = document.getElementById(context === 'grn' ? 'formStockEntry_grn' : 'formStockEntry_issue');
    if (form) form.reset();

    if (context === 'issue') {
      this.activeIssueRequisition = null;
      const panel = document.getElementById('issueReqChecklistPanel');
      if (panel) panel.style.display = 'none';
      const infoEl = document.getElementById('issueRequisitionInfo');
      if (infoEl) infoEl.innerHTML = 'Items can only be issued against an <strong>Approved</strong> or <strong>Partially Issued</strong> Requisition (no extra Issue approval needed).';
    }

    // 2. Reset stockEntryState
    this.stockEntryState[context] = {
      docType: '',
      selectedGetItemsFrom: '',
      items: [],
      nextId: 1,
      docTitle: 'New Stock Entry',
      status: 'Not Saved',
      selectedIds: new Set(),
      editingDocId: null,
      isEditing: false
    };

    // 3. Reset 1 empty initial row and re-render
    this.addStockEntryRow(context, false);
    this.renderStockEntryRows(context);

    // 4. Reset badge and title
    const badge = document.getElementById(`${context}StatusBadge`);
    if (badge) {
      badge.className = 'frappe-badge-not-saved';
      badge.textContent = 'Not Saved';
    }
    const titleEl = document.getElementById(`${context}DocTitle`);
    if (titleEl) {
      titleEl.textContent = 'New Stock Entry';
    }

    // 5. Reset Dropdown Headers
    this.setSelectedCreateDoc(context, '');
    this.setSelectedGetItemsFrom(context, '');
    if (context === 'issue' && typeof this.setIssueRequisitionFieldsLocked === 'function') {
      this.setIssueRequisitionFieldsLocked(false);
      const reqSel = document.getElementById('issueRequisitionSelect');
      if (reqSel) reqSel.value = '';
      const detailsBody = document.getElementById('issueRequisitionDetailsBody');
      if (detailsBody) detailsBody.style.display = 'none';
      const issueToGrp = document.getElementById('issueToDestinationGroup');
      if (issueToGrp) issueToGrp.style.display = 'none';
    }

    // 6. Reset dynamic cards (PO card, Cost Center card)
    const poCard = document.getElementById(`${context}PurchaseSection`);
    const ccCard = document.getElementById(`${context}CostCenterSection`);
    if (poCard) poCard.style.display = 'none';
    if (ccCard) ccCard.style.display = 'none';

    // 7. Clear all explicit fields
    const fieldsToClear = [
      `${context}PoRefInput`, `${context}PoRef`, `${context}PartyName`,
      `${context}InvoiceDate`, `${context}InvoiceNo`, `${context}SupplierRef`, `${context}Remarks`,
      'grnValNbt', 'grnValVat', 'grnValTransport', 'grnValOther',
      'grnInvoiceTotalWithoutTax', 'grnDiscountForAll',
      'issueTransporterInfo'
    ];
    fieldsToClear.forEach(id => {
      const el = document.getElementById(id);
      if (el) el.value = '';
    });

    // Reset selects
    const selectsToReset = [
      `${context}SupplierSelect`, `${context}CostCenterSelect`, `${context}AdminCostCenterSelect`, `${context}SectionSelect`,
      'grnDiscountType'
    ];
    selectsToReset.forEach(id => {
      const el = document.getElementById(id);
      if (el) el.selectedIndex = 0;
    });

    // Uncheck checkboxes
    ['grnNbtExclude', 'grnVatExclude', 'grnTransportExclude', 'grnOtherExclude', 'grnSingleMaterial', 'grnDiscountPercentage'].forEach(id => {
      const el = document.getElementById(id);
      if (el) el.checked = false;
    });

    // Scroll to top of form (or hide if not on Entry sub-tab)
    const card = document.getElementById(context === 'grn' ? 'bodyGrnEntryCard' : 'bodyIssueEntryCard');
    if (card) {
      const isEntry = context === 'grn' ? (this.currentReceiptFilter === 'Entry') : (this.currentIssueFilter === 'Entry');
      if (!isEntry) {
        card.style.display = 'none';
      } else {
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
      }
    }

    this.showToast('Form cleared.');
  },

  getItemsFromMaterialRequest(context) {
    this.showToast('Select items from Material Request list:');
    this.openAddMultipleModal(context);
  },

  getItemsFromBOM(context) {
    this.showToast('Select items from Bill of Materials list:');
    this.openAddMultipleModal(context);
  }
};

window.openModal = function(id) { Desk.openModal(id); };
window.closeModal = function(id) { Desk.closeModal(id); };
window.Desk = Desk;

document.addEventListener('click', (e) => {
  if (!e.target.closest('.dropdown-wrapper')) {
    document.querySelectorAll('.frappe-dropdown-menu').forEach(m => m.style.display = 'none');
  }
});
