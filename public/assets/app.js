let currentPolicy = null;
let currentRecommendations = [];
let lastOutputDir = '';
let browserTargetInputId = null;
let browserCurrentPath = '';
let browserParentPath = null;
let confirmResolver = null;

function escapeHtml(str) {
    return String(str ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

let currentLang = 'id';

function t(key, fallback = '') {
    const dict = (window.PHPX_I18N && window.PHPX_I18N[currentLang]) || (window.PHPX_I18N && window.PHPX_I18N.en) || {};
    return dict[key] || fallback || key;
}

/* ---------------- THEME (LIGHT / DARK) ---------------- */
function applyTheme(theme) {
    document.documentElement.setAttribute('data-theme', theme);
    try {
        localStorage.setItem('phpx-theme', theme);
    } catch (_) {}
    const label = document.querySelector('#themeToggle .theme-label');
    if (label) {
        label.textContent = theme === 'dark' ? t('theme.light', 'Light Mode') : t('theme.dark', 'Dark Mode');
    }
}

function initTheme() {
    const current = document.documentElement.getAttribute('data-theme') || 'dark';
    applyTheme(current);
    const btn = document.getElementById('themeToggle');
    if (btn) {
        btn.addEventListener('click', () => {
            const now = document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
            applyTheme(now);
        });
    }
}

/* ---------------- TOAST & CONFIRM ---------------- */
function showToast(message, type = 'info') {
    const container = document.getElementById('toastContainer');
    if (!container) return;

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;
    toast.innerHTML = `
        <span>${escapeHtml(message)}</span>
        <button type="button" class="toast-close" aria-label="Dismiss">&times;</button>
    `;

    const dismiss = () => {
        if (toast.parentNode) toast.remove();
    };
    toast.querySelector('.toast-close').addEventListener('click', dismiss);
    container.appendChild(toast);
    setTimeout(dismiss, 4500);
}

function askConfirm(message, title = 'Confirm Action', okLabel = 'Confirm') {
    return new Promise(resolve => {
        confirmResolver = resolve;
        document.getElementById('confirmModalTitle').textContent = title;
        document.getElementById('confirmModalMessage').textContent = message;
        document.getElementById('confirmModalOk').textContent = okLabel;
        document.getElementById('confirmModal').classList.remove('hidden');
    });
}

function resolveConfirm(result) {
    document.getElementById('confirmModal').classList.add('hidden');
    if (confirmResolver) {
        const fn = confirmResolver;
        confirmResolver = null;
        fn(result);
    }
}

/* ---------------- API & LOADING HELPERS ---------------- */
async function api(url, options = {}) {
    const res = await fetch(url, {
        headers: { 'Content-Type': 'application/json' },
        ...options,
    });
    const json = await res.json();
    if (!json.ok) {
        throw new Error(json.error || 'Request failed');
    }
    return json.data;
}

async function withLoading(buttonId, loadingText, fn) {
    const btn = document.getElementById(buttonId);
    const originalHtml = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = `<span class="spinner" aria-hidden="true"></span><span>${escapeHtml(loadingText)}</span>`;
    }
    try {
        return await fn();
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = originalHtml;
        }
    }
}

async function copyElementText(elementId, btn) {
    const el = document.getElementById(elementId);
    if (!el) return;
    const text = el.textContent || '';
    try {
        await navigator.clipboard.writeText(text);
        const orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => { btn.textContent = orig; }, 1500);
        showToast('Copied to clipboard.', 'ok');
    } catch (_) {
        showToast('Unable to copy to clipboard.', 'err');
    }
}

/* ---------------- TABS ---------------- */
function switchTab(name) {
    document.querySelectorAll('.tab').forEach(b => {
        const active = b.dataset.tab === name;
        b.classList.toggle('active', active);
        b.setAttribute('aria-selected', active ? 'true' : 'false');
    });
    document.querySelectorAll('.panel').forEach(p => {
        p.classList.toggle('active', p.id === 'tab-' + name);
    });
    try {
        localStorage.setItem('phpx-active-tab', name);
    } catch (_) {}
}

document.querySelectorAll('.tab').forEach(btn => {
    btn.addEventListener('click', () => switchTab(btn.dataset.tab));
});

/* ---------------- KEY MANAGER ---------------- */
async function loadKeys() {
    try {
        const data = await api('/api/keys');
        const keys = data.keys || [];

        const optionsHtml = keys.length
            ? keys.map(k => `<option value="${escapeHtml(k.name)}">${escapeHtml(k.name)} (${escapeHtml(k.key_id.slice(0, 8))}...)</option>`).join('')
            : '<option value="">-- No key profiles yet --</option>';

        document.getElementById('encodeKeySelect').innerHTML = optionsHtml;
        document.getElementById('licKeySelect').innerHTML = optionsHtml;

        const listEl = document.getElementById('keysList');
        if (!keys.length) {
            listEl.innerHTML = '<div class="empty-state">No key profiles created yet. Create one above to get started.</div>';
            return;
        }

        listEl.innerHTML = keys.map(k => `
            <div class="key-row">
                <div>
                    <div class="key-title">
                        <strong>${escapeHtml(k.name)}</strong>
                        <span class="badge">ID: ${escapeHtml(k.key_id)}</span>
                    </div>
                    <div class="muted">${escapeHtml(k.description || 'No description')} &bull; Created ${escapeHtml(k.created_at)}</div>
                </div>
                <div class="btn-group">
                    <button type="button" class="btn btn-secondary btn-sm" onclick="exportKey('${escapeHtml(k.name)}')">Loader Config</button>
                    <button type="button" class="btn btn-danger btn-sm" onclick="deleteKey('${escapeHtml(k.name)}')">Delete</button>
                </div>
            </div>
        `).join('');
    } catch (e) {
        showToast(e.message, 'err');
    }
}

async function createKey() {
    const name = document.getElementById('newKeyName').value.trim();
    const description = document.getElementById('newKeyDesc').value.trim();
    if (!name) {
        showToast('Please enter a key profile name.', 'warn');
        return;
    }

    await withLoading('btnCreateKey', 'Generating...', async () => {
        try {
            const res = await api('/api/keys/create', {
                method: 'POST',
                body: JSON.stringify({ name, description }),
            });
            document.getElementById('newKeyName').value = '';
            document.getElementById('newKeyDesc').value = '';
            document.getElementById('keyExportIni').textContent = res.loader.ini;
            document.getElementById('keyExportCard').classList.remove('hidden');
            await loadKeys();
            showToast(`Key profile "${name}" created.`, 'ok');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

async function exportKey(name) {
    try {
        const res = await api('/api/keys/export?name=' + encodeURIComponent(name));
        document.getElementById('keyExportIni').textContent = res.ini;
        const card = document.getElementById('keyExportCard');
        card.classList.remove('hidden');
        card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    } catch (e) {
        showToast(e.message, 'err');
    }
}

async function deleteKey(name) {
    const ok = await askConfirm(`Delete key profile "${name}"? Existing builds encrypted with this key cannot be decrypted without it.`, 'Delete Key Profile', 'Delete');
    if (!ok) return;
    try {
        await api('/api/keys/delete', { method: 'POST', body: JSON.stringify({ name }) });
        await loadKeys();
        showToast(`Key profile "${name}" deleted.`, 'ok');
    } catch (e) {
        showToast(e.message, 'err');
    }
}

/* ---------------- ENCODE PROJECT ---------------- */
async function scanProject() {
    const sourceDir = document.getElementById('sourceDir').value.trim();
    if (!sourceDir) {
        showToast('Please select a Target PHP Project Directory.', 'warn');
        return;
    }

    await withLoading('btnScan', 'Scanning...', async () => {
        try {
            const data = await api('/api/scan', {
                method: 'POST',
                body: JSON.stringify({ source_dir: sourceDir }),
            });
            currentPolicy = data.policy;
            currentRecommendations = data.recommendations || [];

            document.getElementById('scanBadges').innerHTML = `
                <span class="badge">Framework: ${escapeHtml(data.framework)}</span>
                <span class="badge badge-ok">PHP Files: ${escapeHtml(data.php_files_count)}</span>
                <span class="badge badge-neutral">Assets: ${escapeHtml(data.other_files_count)}</span>
            `;
            document.getElementById('aiNotes').textContent = data.ai_notes || 'Review or override per-file protection modes before building.';

            renderScanWarnings(data.syntax_errors || [], data.reflection_files || []);
            renderPolicyTable();

            document.getElementById('scanResultCard').classList.remove('hidden');
            showToast(`Scanned ${data.php_files_count} PHP files (${data.framework}).`, 'ok');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

function renderScanWarnings(syntaxErrors, reflectionFiles) {
    const el = document.getElementById('scanWarnings');
    if (!syntaxErrors.length && !reflectionFiles.length) {
        el.classList.add('hidden');
        el.innerHTML = '';
        return;
    }

    const parts = [];
    if (syntaxErrors.length) {
        const items = syntaxErrors.slice(0, 5).map(err => `<li><code>${escapeHtml(err.path || err)}</code>${err.error ? ': ' + escapeHtml(err.error) : ''}</li>`).join('');
        parts.push(`<div class="alert alert-err mb-1"><strong>Syntax errors detected (${syntaxErrors.length}):</strong><ul>${items}</ul></div>`);
    }
    if (reflectionFiles.length) {
        const items = reflectionFiles.slice(0, 5).map(f => `<li><code>${escapeHtml(f)}</code></li>`).join('');
        parts.push(`<div class="alert alert-warn"><strong>Reflection / dynamic calls detected (${reflectionFiles.length} files):</strong><ul>${items}</ul></div>`);
    }
    el.innerHTML = parts.join('');
    el.classList.remove('hidden');
}

function renderPolicyTable() {
    const search = (document.getElementById('policySearch')?.value || '').trim().toLowerCase();
    const modeFilter = document.getElementById('policyModeFilter')?.value || 'all';
    const overrides = (currentPolicy && currentPolicy.file_overrides) ? currentPolicy.file_overrides : {};

    const filtered = currentRecommendations.filter(rec => {
        const effectiveMode = overrides[rec.path] || rec.mode;
        if (modeFilter !== 'all' && effectiveMode !== modeFilter) return false;
        if (search && !rec.path.toLowerCase().includes(search) && !(rec.reason || '').toLowerCase().includes(search)) {
            return false;
        }
        return true;
    });

    const countEl = document.getElementById('policyCount');
    if (countEl) {
        countEl.textContent = `${filtered.length} of ${currentRecommendations.length} files`;
    }

    const tbody = document.getElementById('policyTableBody');
    if (!filtered.length) {
        tbody.innerHTML = `<tr><td colspan="3" class="muted" style="text-align:center; padding:1.5rem;">No matching files.</td></tr>`;
        return;
    }

    tbody.innerHTML = filtered.map(rec => {
        const effectiveMode = overrides[rec.path] || rec.mode;
        const safePathAttr = escapeHtml(rec.path);
        return `
            <tr>
                <td><code>${safePathAttr}</code></td>
                <td class="muted">${escapeHtml(rec.reason)}</td>
                <td>
                    <select class="mode-select" data-mode="${escapeHtml(effectiveMode)}" data-path="${safePathAttr}" onchange="overrideFileMode(this)">
                        ${['encrypt', 'obfuscate', 'preserve', 'exclude'].map(m =>
                            `<option value="${m}" ${effectiveMode === m ? 'selected' : ''}>${m}</option>`
                        ).join('')}
                    </select>
                </td>
            </tr>
        `;
    }).join('');
}

function overrideFileMode(selectEl) {
    if (!currentPolicy) return;
    const path = selectEl.getAttribute('data-path');
    const mode = selectEl.value;
    selectEl.setAttribute('data-mode', mode);
    currentPolicy.file_overrides = currentPolicy.file_overrides || {};
    currentPolicy.file_overrides[path] = mode;
}

async function encodeProject() {
    const sourceDir = document.getElementById('sourceDir').value.trim();
    const outputDir = document.getElementById('outputDir').value.trim();
    const keyName = document.getElementById('encodeKeySelect').value;

    if (!sourceDir || !outputDir || !keyName) {
        showToast('Source directory, Output directory, and Key profile are required.', 'warn');
        return;
    }

    await withLoading('btnEncode', 'Encoding...', async () => {
        try {
            const data = await api('/api/encode', {
                method: 'POST',
                body: JSON.stringify({
                    source_dir: sourceDir,
                    output_dir: outputDir,
                    key_name: keyName,
                    policy: currentPolicy,
                    distribution_strategy: document.getElementById('optStrategy')?.value || 'native',
                    obfuscate_before_encrypt: document.getElementById('optObfuscate').checked,
                    require_license: document.getElementById('optRequireLicense').checked,
                }),
            });

            lastOutputDir = data.output || outputDir;
            const s = data.stats;
            const v = data.validation;

            document.getElementById('encodeSummary').innerHTML = `
                <div class="alert ${data.success ? 'alert-ok' : 'alert-err'}">
                    <strong>${data.success ? 'BUILD &amp; VALIDATION PASSED' : 'BUILD FAILED'}</strong>
                    &mdash; Framework: <strong>${escapeHtml(data.framework)}</strong>, Strategy: <code>${escapeHtml(data.strategy || 'native')}</code>, Key ID: <code>${escapeHtml(data.key_id)}</code>
                    <div class="mt-1 small-text">Output: <code>${escapeHtml(data.output)}</code>${data.runtime_file ? ` &bull; Runtime: <code>${escapeHtml(data.runtime_file)}</code>` : ''}</div>
                </div>
                <div class="kpi-grid">
                    <div class="kpi-card"><div class="kpi-label">Encrypted</div><div class="kpi-value">${escapeHtml(s.encrypted)}</div></div>
                    <div class="kpi-card"><div class="kpi-label">Obfuscated</div><div class="kpi-value">${escapeHtml(s.obfuscated)}</div></div>
                    <div class="kpi-card"><div class="kpi-label">Preserved</div><div class="kpi-value">${escapeHtml(s.preserved)}</div></div>
                    <div class="kpi-card"><div class="kpi-label">Excluded</div><div class="kpi-value">${escapeHtml(s.excluded)}</div></div>
                    <div class="kpi-card"><div class="kpi-label">Assets Copied</div><div class="kpi-value">${escapeHtml(s.assets_copied)}</div></div>
                    <div class="kpi-card"><div class="kpi-label">Verified</div><div class="kpi-value">${escapeHtml(v.verified)}/${escapeHtml(v.total_protected)}</div></div>
                </div>
            `;
            const card = document.getElementById('encodeResultCard');
            card.classList.remove('hidden');
            card.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            showToast(data.success ? 'Build & validation passed!' : 'Build finished with validation errors.', data.success ? 'ok' : 'err');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

function jumpToInspect() {
    if (lastOutputDir) {
        document.getElementById('inspectPath').value = lastOutputDir;
    }
    switchTab('inspect');
    if (lastOutputDir) {
        verifyBuild();
    }
}

/* ---------------- LICENSE MANAGER ---------------- */
function setLicExpiry(value) {
    document.getElementById('licExpires').value = value;
}

async function createLicense() {
    const keyName = document.getElementById('licKeySelect').value;
    if (!keyName) {
        showToast('Please create or select a signing key profile first.', 'warn');
        return;
    }

    await withLoading('btnCreateLicense', 'Generating...', async () => {
        try {
            const data = await api('/api/license/create', {
                method: 'POST',
                body: JSON.stringify({
                    key_name: keyName,
                    type: document.getElementById('licType').value,
                    customer: document.getElementById('licCustomer').value,
                    domains: document.getElementById('licDomains').value,
                    expires_at: document.getElementById('licExpires').value,
                    grace_days: parseInt(document.getElementById('licGrace').value || '0', 10),
                    save_path: document.getElementById('licSavePath').value,
                }),
            });
            const out = document.getElementById('licOutput');
            out.textContent = (data.saved_to ? `Saved to: ${data.saved_to}\n\n` : '') + data.license;
            document.getElementById('licOutputWrap').classList.remove('hidden');
            showToast(data.saved_to ? `License saved to ${data.saved_to}` : 'Signed license generated.', 'ok');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

async function checkLicense() {
    await withLoading('btnCheckLicense', 'Verifying...', async () => {
        try {
            const data = await api('/api/license/check', {
                method: 'POST',
                body: JSON.stringify({
                    license_path: document.getElementById('licCheckPath').value,
                    license_content: document.getElementById('licCheckContent').value,
                    domain: document.getElementById('licCheckDomain').value,
                }),
            });

            const summaryEl = document.getElementById('licCheckSummary');
            const p = data.payload || {};
            const alertClass = data.valid ? (data.status === 'grace_period' ? 'alert-warn' : 'alert-ok') : 'alert-err';
            summaryEl.innerHTML = `
                <div class="alert ${alertClass}">
                    <strong>${data.valid ? 'LICENSE VALID' : 'LICENSE INVALID'}</strong>
                    &mdash; Status: <code>${escapeHtml(data.status)}</code>
                    ${data.reason ? `<div class="small-text mt-1">${escapeHtml(data.reason)}</div>` : ''}
                    ${p.customer ? `<div class="small-text mt-1">Customer: <strong>${escapeHtml(p.customer)}</strong> &bull; Type: <strong>${escapeHtml(p.type || '-')}</strong></div>` : ''}
                </div>
            `;
            summaryEl.classList.remove('hidden');

            document.getElementById('licCheckOutput').textContent = JSON.stringify(data, null, 2);
            document.getElementById('licCheckOutputWrap').classList.remove('hidden');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

/* ---------------- INSPECT & VERIFY ---------------- */
async function verifyBuild() {
    const path = document.getElementById('inspectPath').value.trim();
    if (!path) {
        showToast('Please enter a directory path to verify.', 'warn');
        return;
    }

    await withLoading('btnVerifyBuild', 'Verifying...', async () => {
        try {
            const data = await api('/api/verify', {
                method: 'POST',
                body: JSON.stringify({ path }),
            });
            const summaryEl = document.getElementById('inspectSummary');
            summaryEl.innerHTML = `
                <div class="alert ${data.valid ? 'alert-ok' : 'alert-err'}">
                    <strong>${data.valid ? 'DIRECTORY VERIFIED' : 'VERIFICATION FAILED'}</strong>
                    &mdash; ${escapeHtml(data.verified)} of ${escapeHtml(data.total_protected)} protected files verified (${escapeHtml(data.failed)} failed).
                </div>
            `;
            summaryEl.classList.remove('hidden');

            document.getElementById('inspectOutput').textContent = JSON.stringify(data, null, 2);
            document.getElementById('inspectOutputWrap').classList.remove('hidden');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

async function inspectFile() {
    const path = document.getElementById('inspectPath').value.trim();
    if (!path) {
        showToast('Please enter a file path to inspect.', 'warn');
        return;
    }

    await withLoading('btnInspectFile', 'Inspecting...', async () => {
        try {
            const data = await api('/api/inspect', {
                method: 'POST',
                body: JSON.stringify({ path }),
            });
            const summaryEl = document.getElementById('inspectSummary');
            if (!data.protected) {
                summaryEl.innerHTML = `<div class="alert alert-warn"><strong>Unprotected File:</strong> <code>${escapeHtml(data.path)}</code> is not a PHPX protected payload.</div>`;
            } else {
                summaryEl.innerHTML = `
                    <div class="alert ${data.signature_valid === false ? 'alert-err' : 'alert-ok'}">
                        <strong>PHPX Protected File (v${escapeHtml(data.version)})</strong>
                        &mdash; Key ID: <code>${escapeHtml(data.key_id)}</code> &bull;
                        Signature: <strong>${data.signature_valid === true ? 'Valid' : (data.signature_valid === false ? 'Invalid' : 'Unknown Key')}</strong> &bull;
                        Ciphertext: <strong>${escapeHtml(data.ciphertext_bytes)} bytes</strong>
                    </div>
                `;
            }
            summaryEl.classList.remove('hidden');

            document.getElementById('inspectOutput').textContent = JSON.stringify(data, null, 2);
            document.getElementById('inspectOutputWrap').classList.remove('hidden');
        } catch (e) {
            showToast(e.message, 'err');
        }
    });
}

/* ---------------- DIRECTORY BROWSER ---------------- */
async function openBrowser(targetId) {
    browserTargetInputId = targetId;
    const current = document.getElementById(targetId).value.trim();
    document.getElementById('browserModal').classList.remove('hidden');
    await loadDirectory(current || null);
}

function closeBrowser() {
    document.getElementById('browserModal').classList.add('hidden');
}

async function loadDirectory(path) {
    try {
        const q = path ? ('?path=' + encodeURIComponent(path)) : '';
        const data = await api('/api/browse' + q);
        browserCurrentPath = data.current;
        browserParentPath = data.parent;
        document.getElementById('browserCurrentPath').value = browserCurrentPath;
        document.getElementById('btnBrowserUp').disabled = !browserParentPath;

        const list = document.getElementById('browserList');
        list.innerHTML = data.directories.length
            ? data.directories.map(d => `
                <div class="browser-item" data-path="${escapeHtml(d.path)}" onclick="loadDirectory(this.getAttribute('data-path'))">
                    <span class="browser-item-name">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                        <span>${escapeHtml(d.name)}</span>
                    </span>
                    ${d.is_php_project ? '<span class="badge badge-ok">PHP Project</span>' : ''}
                </div>
            `).join('')
            : '<div class="browser-item muted">No subdirectories</div>';
    } catch (e) {
        if (path) await loadDirectory(null);
        else showToast(e.message, 'err');
    }
}

function browseUp() {
    if (browserParentPath) loadDirectory(browserParentPath);
}

async function createFolderInBrowser() {
    const name = document.getElementById('browserNewFolder').value.trim();
    if (!name) return;
    try {
        const res = await api('/api/mkdir', {
            method: 'POST',
            body: JSON.stringify({ parent: browserCurrentPath, name }),
        });
        document.getElementById('browserNewFolder').value = '';
        await loadDirectory(res.path);
        showToast(`Created folder "${name}".`, 'ok');
    } catch (e) {
        showToast(e.message, 'err');
    }
}

function selectBrowserDirectory() {
    if (browserTargetInputId) {
        document.getElementById(browserTargetInputId).value = browserCurrentPath;
        if (browserTargetInputId === 'sourceDir') {
            const outputInput = document.getElementById('outputDir');
            if (outputInput && !outputInput.value.trim()) {
                outputInput.value = browserCurrentPath.replace(/\/+$/, '') + '-dist';
            }
        }
    }
    closeBrowser();
}

/* ---------------- MODAL KEYBOARD / BACKDROP ---------------- */
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') {
        if (!document.getElementById('confirmModal').classList.contains('hidden')) {
            resolveConfirm(false);
        } else if (!document.getElementById('browserModal').classList.contains('hidden')) {
            closeBrowser();
        }
    }
});

document.getElementById('browserModal').addEventListener('click', e => {
    if (e.target.id === 'browserModal') closeBrowser();
});

document.getElementById('confirmModal').addEventListener('click', e => {
    if (e.target.id === 'confirmModal') resolveConfirm(false);
});

/* ---------------- EXTENSIONS ---------------- */
function formatBytes(bytes) {
    if (!Number.isFinite(bytes) || bytes < 1024) return `${bytes || 0} B`;
    const kb = bytes / 1024;
    if (kb < 1024) return `${kb.toFixed(1)} KB`;
    return `${(kb / 1024).toFixed(2)} MB`;
}

async function loadExtensions() {
    const listEl = document.getElementById('extensionsList');
    if (!listEl) return;

    try {
        const data = await api('/api/extensions');
        const exts = data.extensions || [];
        if (!exts.length) {
            listEl.innerHTML = '<div class="empty-state">No compiled extension binaries found in <code>ext/build</code>. Run <code>ext/build.sh</code> to compile.</div>';
            return;
        }

        listEl.innerHTML = exts.map(ext => `
            <div class="key-row">
                <div>
                    <div class="key-title">
                        <strong>PHP ${escapeHtml(ext.php_version)} Loader</strong>
                        <span class="badge">${escapeHtml(ext.filename)}</span>
                        <span class="badge badge-neutral">${escapeHtml(formatBytes(ext.size_bytes))}</span>
                        ${ext.is_current_php ? '<span class="badge badge-ok">Current PHP</span>' : ''}
                    </div>
                    <div class="muted small-text">
                        SHA-256: <code>${escapeHtml(ext.sha256.slice(0, 16))}...</code> &bull; Updated ${escapeHtml(ext.modified_at)}
                    </div>
                </div>
                <div class="btn-group">
                    <a class="btn btn-primary btn-sm" href="/api/extensions/download?target=${encodeURIComponent(ext.target)}" download="${escapeHtml(ext.filename)}">
                        Download ${escapeHtml(ext.filename)}
                    </a>
                </div>
            </div>
        `).join('');
    } catch (e) {
        listEl.innerHTML = `<div class="alert alert-err">${escapeHtml(e.message)}</div>`;
    }
}

function applyLanguage(lang) {
    const i18n = window.PHPX_I18N || {};
    if (!i18n[lang]) lang = 'id';
    currentLang = lang;
    document.documentElement.setAttribute('lang', lang);

    try {
        localStorage.setItem('phpx-lang', lang);
        localStorage.setItem('phpx-docs-lang', lang);
    } catch (_) {}

    const select = document.getElementById('globalLangSelect');
    if (select && select.value !== lang) {
        select.value = lang;
    }

    document.querySelectorAll('[data-i18n]').forEach(el => {
        const key = el.getAttribute('data-i18n');
        const val = t(key);
        if (val) el.textContent = val;
    });

    document.querySelectorAll('[data-i18n-html]').forEach(el => {
        const key = el.getAttribute('data-i18n-html');
        const val = t(key);
        if (val) el.innerHTML = val;
    });

    document.querySelectorAll('[data-i18n-placeholder]').forEach(el => {
        const key = el.getAttribute('data-i18n-placeholder');
        const val = t(key);
        if (val) el.setAttribute('placeholder', val);
    });

    const currentTheme = document.documentElement.getAttribute('data-theme') || 'dark';
    applyTheme(currentTheme);
    renderDocs(lang);
}

function selectStrategy(strategy) {
    const input = document.getElementById('optStrategy');
    if (input) input.value = strategy;
    document.querySelectorAll('#strategyCards .strategy-card').forEach(card => {
        const active = card.getAttribute('data-strategy') === strategy;
        card.classList.toggle('active', active);
        card.setAttribute('aria-checked', active ? 'true' : 'false');
    });
}

function initLanguage() {
    const select = document.getElementById('globalLangSelect');
    if (select) {
        select.addEventListener('change', () => applyLanguage(select.value));
    }
    let savedLang = 'id';
    try {
        savedLang = localStorage.getItem('phpx-lang') || localStorage.getItem('phpx-docs-lang') || 'id';
    } catch (_) {}
    applyLanguage(savedLang);
}

/* ---------------- DOCS ---------------- */
function renderDocs(lang) {
    const docs = window.PHPX_DOCS || {};
    const entry = docs[lang] || docs.en;
    if (!entry) return;

    document.getElementById('docsTitle').textContent = entry.title;
    document.getElementById('docsSubtitle').textContent = entry.subtitle;

    const container = document.getElementById('docsContent');
    container.innerHTML = entry.sections.map((sec, idx) => {
        const listHtml = sec.list && sec.list.length
            ? `<ul class="docs-list">${sec.list.map(item => `<li>${item}</li>`).join('')}</ul>`
            : '';
        const codeId = `docsCode_${idx}`;
        const codeHtml = sec.code
            ? `<div class="code-wrap mt-1">
                    <div class="code-toolbar">
                        <span class="small-text muted">${escapeHtml(entry.label)}</span>
                        <button type="button" class="btn btn-secondary btn-xs" onclick="copyElementText('${codeId}', this)">${escapeHtml(t('btn.copy', 'Copy'))}</button>
                    </div>
                    <pre id="${codeId}" class="code-block">${escapeHtml(sec.code)}</pre>
               </div>`
            : '';
        return `
            <div class="docs-section">
                <h3>${escapeHtml(sec.title)}</h3>
                <p>${sec.body}</p>
                ${listHtml}
                ${codeHtml}
            </div>
        `;
    }).join('');
}

/* ---------------- STATUS ---------------- */
async function loadStatus() {
    const pillsEl = document.getElementById('statusPills');
    const detailsEl = document.getElementById('statusDetails');
    if (!detailsEl) return;

    try {
        const s = await api('/api/status');
        if (pillsEl) {
            pillsEl.innerHTML = `
                <span class="pill">
                    <span class="dot dot-neutral"></span>
                    PHP ${escapeHtml(s.php_version)}
                </span>
                <span class="pill ${s.loader_loaded ? 'pill-ok' : 'pill-warn'}">
                    <span class="dot ${s.loader_loaded ? 'dot-ok' : 'dot-warn'}"></span>
                    Loader: ${s.loader_loaded ? 'Loaded' : 'Not Loaded'}
                </span>
                <span class="pill ${s.sodium_loaded ? 'pill-ok' : 'pill-err'}">
                    <span class="dot ${s.sodium_loaded ? 'dot-ok' : 'dot-err'}"></span>
                    Sodium: ${s.sodium_loaded ? 'Ready' : 'Missing'}
                </span>
            `;
        }

        detailsEl.innerHTML = `
            <div class="kpi-card">
                <div class="kpi-label">PHP Version</div>
                <div class="kpi-value">${escapeHtml(s.php_version)}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">PHPX Loader</div>
                <div class="kpi-value">${s.loader_loaded ? 'Loaded' : 'Not Loaded'}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Sodium Extension</div>
                <div class="kpi-value">${s.sodium_loaded ? 'Ready' : 'Missing'}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">JSON Extension</div>
                <div class="kpi-value">${s.json_loaded ? 'Ready' : 'Missing'}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">SAPI / OS</div>
                <div class="kpi-value" style="font-size:1rem;">${escapeHtml(s.php_sapi || '-')} &bull; ${escapeHtml(s.os || '-')}</div>
            </div>
            <div class="kpi-card">
                <div class="kpi-label">Key Profiles</div>
                <div class="kpi-value">${escapeHtml(s.keys_count ?? 0)}</div>
            </div>
        `;
    } catch (e) {
        showToast(e.message, 'err');
    }
}

/* ---------------- INIT ---------------- */
initTheme();
initLanguage();
try {
    const savedTab = localStorage.getItem('phpx-active-tab');
    if (savedTab && document.getElementById('tab-' + savedTab)) {
        switchTab(savedTab);
    }
} catch (_) {}
loadKeys();
loadExtensions();
loadStatus();
