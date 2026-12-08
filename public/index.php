<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Phpx\Web\WebController;

$uriPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if (str_starts_with($uriPath, '/api/')) {
    (new WebController())->handleApi($uriPath, $method);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PHPX — PHP Source Code Protection</title>
    <link rel="icon" type="image/svg+xml" href="/assets/phpx-icon.svg?v=<?= filemtime(__DIR__ . '/assets/phpx-icon.svg') ?>">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('phpx-theme');
                var prefersDark = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
                var theme = saved || (prefersDark ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch (e) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>
    <link rel="stylesheet" href="/assets/app.css?v=<?= filemtime(__DIR__ . '/assets/app.css') ?>">
</head>
<body>
<div class="app-shell">
    <header class="topbar">
        <div class="brand">
            <img class="brand-logo" src="/assets/phpx-logo.svg?v=<?= filemtime(__DIR__ . '/assets/phpx-logo.svg') ?>" alt="PHPx" height="44">
            <div class="subtitle" data-i18n="app.subtitle">PHP Source Code Protection &amp; Native Loader</div>
        </div>

        <div class="topbar-right">
            <select id="globalLangSelect" class="lang-select-header" aria-label="Language" title="Language">
                <option value="id">ID — Indonesia</option>
                <option value="en">EN — English</option>
                <option value="th">TH — ภาษาไทย</option>
                <option value="ja">JP — 日本語</option>
                <option value="zh">ZH — 中文</option>
                <option value="es">ES — Español</option>
            </select>
            <button type="button" class="theme-toggle" id="themeToggle" aria-label="Toggle dark mode" title="Toggle light/dark theme">
                <svg class="icon-sun" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="4"/>
                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/>
                </svg>
                <svg class="icon-moon" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/>
                </svg>
                <span class="theme-label">Theme</span>
            </button>
        </div>
    </header>

    <nav class="tabs" role="tablist" aria-label="PHPX Sections">
        <button type="button" class="tab active" data-tab="encode" role="tab" aria-selected="true">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
            <span data-i18n="tab.encode">Encode Project</span>
        </button>
        <button type="button" class="tab" data-tab="keys" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.777-7.777zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"/></svg>
            <span data-i18n="tab.keys">Key Manager</span>
        </button>
        <button type="button" class="tab" data-tab="license" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><path d="M9 15l2 2 4-4"/></svg>
            <span data-i18n="tab.license">License Manager</span>
        </button>
        <button type="button" class="tab" data-tab="inspect" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
            <span data-i18n="tab.inspect">Inspect &amp; Verify</span>
        </button>
        <button type="button" class="tab" data-tab="extensions" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            <span data-i18n="tab.extensions">Extensions</span>
        </button>
        <button type="button" class="tab" data-tab="docs" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/></svg>
            <span data-i18n="tab.docs">Docs</span>
        </button>
        <button type="button" class="tab" data-tab="status" role="tab" aria-selected="false">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="22 12 18 12 15 21 9 3 6 12 2 12"/></svg>
            <span data-i18n="tab.status">Status</span>
        </button>
    </nav>

    <main class="content">
        <!-- TAB 1: ENCODE PROJECT -->
        <section id="tab-encode" class="panel active">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="encode.step1.title">Select Target Project &amp; Output Directory</h2>
                        <p class="card-desc" data-i18n="encode.step1.desc">Choose your PHP source directory, build destination, and encryption profile.</p>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="field">
                        <label for="sourceDir" data-i18n="encode.source_dir">Target PHP Project Directory</label>
                        <div class="input-row">
                            <input type="text" id="sourceDir" placeholder="/home/adihidayat/sites/my-project" autocomplete="off">
                            <button type="button" class="btn btn-secondary" onclick="openBrowser('sourceDir')" data-i18n="btn.browse">Browse</button>
                        </div>
                    </div>
                    <div class="field">
                        <label for="outputDir" data-i18n="encode.output_dir">Output Directory (dist)</label>
                        <div class="input-row">
                            <input type="text" id="outputDir" placeholder="/home/adihidayat/sites/my-project-dist" autocomplete="off">
                            <button type="button" class="btn btn-secondary" onclick="openBrowser('outputDir')" data-i18n="btn.browse">Browse</button>
                        </div>
                    </div>
                </div>

                <div class="grid-2 mt-1">
                    <div class="field">
                        <label for="encodeKeySelect" data-i18n="encode.key_profile">Encryption Key Profile</label>
                        <div class="input-row">
                            <select id="encodeKeySelect"></select>
                            <button type="button" class="btn btn-secondary" onclick="switchTab('keys')" title="Create or manage keys">+ Key</button>
                        </div>
                    </div>
                    <div class="field">
                        <label data-i18n="encode.options">Protection Options</label>
                        <div class="options-grid">
                            <label class="option-card">
                                <input type="checkbox" id="optObfuscate" checked>
                                <span data-i18n="encode.opt_obfuscate">Obfuscate before encrypt</span>
                            </label>
                            <label class="option-card">
                                <input type="checkbox" id="optRequireLicense">
                                <span data-i18n="encode.opt_license">Require offline license</span>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="field mt-1">
                    <label data-i18n="encode.strategy">Distribution Strategy</label>
                    <input type="hidden" id="optStrategy" value="native">
                    <div class="strategy-grid" id="strategyCards" role="radiogroup" aria-label="Distribution Strategy">
                        <button type="button" class="strategy-card active" data-strategy="native" role="radio" aria-checked="true" onclick="selectStrategy('native')">
                            <strong data-i18n="encode.strategy_native">Native Extension</strong>
                            <p class="strategy-desc" data-i18n="encode.strategy_hint_native">Requires phpx.so. Highest protection for VPS &amp; dedicated servers.</p>
                        </button>
                        <button type="button" class="strategy-card" data-strategy="pure_php" role="radio" aria-checked="false" onclick="selectStrategy('pure_php')">
                            <strong data-i18n="encode.strategy_pure">Pure PHP Runtime</strong>
                            <p class="strategy-desc" data-i18n="encode.strategy_hint_pure">No extension required; works on shared hosting with more limited protection.</p>
                        </button>
                        <button type="button" class="strategy-card" data-strategy="hybrid" role="radio" aria-checked="false" onclick="selectStrategy('hybrid')">
                            <strong data-i18n="encode.strategy_hybrid">Hybrid Runtime</strong>
                            <p class="strategy-desc" data-i18n="encode.strategy_hint_hybrid">Native extension primary runtime with automatic Pure PHP fallback on shared hosting.</p>
                        </button>
                    </div>
                </div>

                <div class="form-actions-bar">
                    <button type="button" class="btn btn-secondary" id="btnScan" onclick="scanProject()" data-i18n="encode.btn_scan">Scan Project</button>
                    <button type="button" class="btn btn-primary" id="btnEncode" onclick="encodeProject()" data-i18n="encode.btn_encode">Encode &amp; Build</button>
                </div>
            </div>

            <div id="scanResultCard" class="card hidden">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="encode.step2.title">Project Analysis &amp; Protection Policy</h2>
                        <p class="card-desc" id="aiNotes" data-i18n="encode.step2.desc">Review or override per-file protection modes before building.</p>
                    </div>
                    <div id="scanBadges" class="badge-group"></div>
                </div>

                <div id="scanWarnings" class="hidden mb-1"></div>

                <div class="table-toolbar">
                    <div class="input-row search-wrap">
                        <input type="text" id="policySearch" placeholder="Filter files by path or reason..." data-i18n-placeholder="encode.filter_placeholder" oninput="renderPolicyTable()">
                    </div>
                    <div class="filter-controls">
                        <select id="policyModeFilter" onchange="renderPolicyTable()" aria-label="Filter by mode">
                            <option value="all" data-i18n="encode.all_modes">All modes</option>
                            <option value="encrypt">encrypt</option>
                            <option value="obfuscate">obfuscate</option>
                            <option value="preserve">preserve</option>
                            <option value="exclude">exclude</option>
                        </select>
                        <span class="muted small-text" id="policyCount"></span>
                    </div>
                </div>

                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th data-i18n="encode.th_path">File Path</th>
                            <th data-i18n="encode.th_reason">Reason</th>
                            <th style="width: 150px;" data-i18n="encode.th_mode">Mode</th>
                        </tr>
                        </thead>
                        <tbody id="policyTableBody"></tbody>
                    </table>
                </div>
            </div>

            <div id="encodeResultCard" class="card hidden">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="encode.step3.title">Build &amp; Validation Report</h2>
                        <p class="card-desc" data-i18n="encode.step3.desc">Summary of encoded files and cryptographic verification.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnJumpInspect" onclick="jumpToInspect()" data-i18n="encode.btn_inspect_out">Inspect Output</button>
                </div>
                <div id="encodeSummary"></div>
            </div>
        </section>

        <!-- TAB 2: KEY MANAGER -->
        <section id="tab-keys" class="panel">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="keys.create.title">Create New Encryption &amp; Signing Key</h2>
                        <p class="card-desc" data-i18n="keys.create.desc">Generate an isolated AEAD encryption keypair and Ed25519 license signing keypair.</p>
                    </div>
                </div>
                <div class="grid-3">
                    <div class="field">
                        <label for="newKeyName" data-i18n="keys.name">Key Profile Name</label>
                        <input type="text" id="newKeyName" placeholder="e.g. my-app-prod">
                    </div>
                    <div class="field">
                        <label for="newKeyDesc" data-i18n="keys.desc">Description (optional)</label>
                        <input type="text" id="newKeyDesc" placeholder="Production key for MyApp">
                    </div>
                    <div class="field actions-right">
                        <label class="sr-only">Create</label>
                        <button type="button" class="btn btn-primary" id="btnCreateKey" onclick="createKey()" data-i18n="keys.btn_create">Generate Key</button>
                    </div>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="keys.list.title">Existing Key Profiles</h2>
                        <p class="card-desc" data-i18n-html="keys.list.desc">Manage key profiles stored in <code>storage/keys</code>.</p>
                    </div>
                </div>
                <div id="keysList"></div>
            </div>

            <div id="keyExportCard" class="card hidden">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="keys.export.title">Runtime Loader Configuration (php.ini)</h2>
                        <p class="card-desc" data-i18n-html="keys.export.desc">Add these directives to the target server's <code>php.ini</code>. Private signing keys are never included.</p>
                    </div>
                    <div class="btn-group">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="switchTab('extensions')">Download .so</button>
                        <button type="button" class="btn btn-secondary btn-sm" onclick="copyElementText('keyExportIni', this)" data-i18n="btn.copy">Copy</button>
                        <button type="button" class="btn btn-ghost btn-sm" onclick="document.getElementById('keyExportCard').classList.add('hidden')" data-i18n="btn.close">Close</button>
                    </div>
                </div>
                <pre id="keyExportIni" class="code-block"></pre>
            </div>
        </section>

        <!-- TAB 3: LICENSE MANAGER -->
        <section id="tab-license" class="panel">
            <div class="grid-2">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 data-i18n="lic.create.title">Generate Offline License (.lic)</h2>
                            <p class="card-desc" data-i18n="lic.create.desc">Issue a signed offline license bound to domains and expiration.</p>
                        </div>
                    </div>
                    <div class="field">
                        <label for="licKeySelect" data-i18n="lic.signing_key">Signing Key Profile</label>
                        <select id="licKeySelect"></select>
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <label for="licType" data-i18n="lic.type">License Type</label>
                            <select id="licType">
                                <option value="commercial">Commercial</option>
                                <option value="private">Private</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="licCustomer" data-i18n="lic.customer">Customer / Owner</label>
                            <input type="text" id="licCustomer" value="Internal">
                        </div>
                    </div>
                    <div class="field">
                        <label for="licDomains" data-i18n="lic.domains">Allowed Domains (comma-separated, optional)</label>
                        <input type="text" id="licDomains" placeholder="app.example.com, *.example.test">
                    </div>
                    <div class="grid-2">
                        <div class="field">
                            <label for="licExpires" data-i18n="lic.expires">Expires At (e.g. +1 year or 2027-12-31)</label>
                            <input type="text" id="licExpires" placeholder="+1 year">
                            <div class="chip-row">
                                <button type="button" class="chip" onclick="setLicExpiry('+30 days')">+30 days</button>
                                <button type="button" class="chip" onclick="setLicExpiry('+6 months')">+6 months</button>
                                <button type="button" class="chip" onclick="setLicExpiry('+1 year')">+1 year</button>
                                <button type="button" class="chip" onclick="setLicExpiry('')" data-i18n="lic.no_expiry">No expiry</button>
                            </div>
                        </div>
                        <div class="field">
                            <label for="licGrace" data-i18n="lic.grace">Grace Period (days)</label>
                            <input type="number" id="licGrace" value="7" min="0">
                        </div>
                    </div>
                    <div class="field">
                        <label for="licSavePath" data-i18n="lic.save_path">Save To Path (optional)</label>
                        <input type="text" id="licSavePath" placeholder="/home/adihidayat/sites/my-project-dist/license.lic">
                    </div>
                    <button type="button" class="btn btn-primary mt-1" id="btnCreateLicense" onclick="createLicense()" data-i18n="lic.btn_create">Generate Signed License</button>

                    <div id="licOutputWrap" class="code-wrap hidden mt-1">
                        <div class="code-toolbar">
                            <span class="small-text muted">Signed License Output</span>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="copyElementText('licOutput', this)" data-i18n="btn.copy">Copy</button>
                        </div>
                        <pre id="licOutput" class="code-block"></pre>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header">
                        <div>
                            <h2 data-i18n="lic.verify.title">Verify License File</h2>
                            <p class="card-desc" data-i18n="lic.verify.desc">Validate signature, domain authorization, and expiration.</p>
                        </div>
                    </div>
                    <div class="field">
                        <label for="licCheckPath" data-i18n="lic.check_path">License File Path</label>
                        <input type="text" id="licCheckPath" placeholder="/path/to/license.lic">
                    </div>
                    <div class="field">
                        <label for="licCheckContent" data-i18n="lic.check_content">Or Paste License JSON</label>
                        <textarea id="licCheckContent" rows="6" placeholder='{"format":"phpx-license-v1",...}'></textarea>
                    </div>
                    <div class="field">
                        <label for="licCheckDomain" data-i18n="lic.check_domain">Test Domain (optional)</label>
                        <input type="text" id="licCheckDomain" placeholder="app.example.com">
                    </div>
                    <button type="button" class="btn btn-secondary mt-1" id="btnCheckLicense" onclick="checkLicense()" data-i18n="lic.btn_check">Verify License</button>

                    <div id="licCheckSummary" class="hidden mt-1"></div>
                    <div id="licCheckOutputWrap" class="code-wrap hidden mt-1">
                        <div class="code-toolbar">
                            <span class="small-text muted">Raw Verification JSON</span>
                            <button type="button" class="btn btn-secondary btn-xs" onclick="copyElementText('licCheckOutput', this)" data-i18n="btn.copy">Copy</button>
                        </div>
                        <pre id="licCheckOutput" class="code-block"></pre>
                    </div>
                </div>
            </div>
        </section>

        <!-- TAB 4: INSPECT & VERIFY -->
        <section id="tab-inspect" class="panel">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="inspect.title">Verify Build Directory or Inspect Protected File</h2>
                        <p class="card-desc" data-i18n="inspect.desc">Verify AEAD integrity across a dist directory or inspect metadata of a single PHPX file.</p>
                    </div>
                </div>
                <div class="input-row inspect-row">
                    <input type="text" id="inspectPath" placeholder="/home/adihidayat/sites/my-project-dist" autocomplete="off">
                    <button type="button" class="btn btn-secondary" onclick="openBrowser('inspectPath')" data-i18n="btn.browse">Browse</button>
                    <button type="button" class="btn btn-secondary" id="btnVerifyBuild" onclick="verifyBuild()" data-i18n="inspect.btn_verify">Verify Directory</button>
                    <button type="button" class="btn btn-primary" id="btnInspectFile" onclick="inspectFile()" data-i18n="inspect.btn_file">Inspect File</button>
                </div>

                <div id="inspectSummary" class="hidden mt-1"></div>
                <div id="inspectOutputWrap" class="code-wrap hidden mt-1">
                    <div class="code-toolbar">
                        <span class="small-text muted">Raw JSON Output</span>
                        <button type="button" class="btn btn-secondary btn-xs" onclick="copyElementText('inspectOutput', this)" data-i18n="btn.copy">Copy</button>
                    </div>
                    <pre id="inspectOutput" class="code-block"></pre>
                </div>
            </div>
        </section>

        <!-- TAB 5: EXTENSIONS -->
        <section id="tab-extensions" class="panel">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n-html="ext.title">Download PHPX Native Loader Extension (<code>phpx.so</code>)</h2>
                        <p class="card-desc" data-i18n-html="ext.desc">Prebuilt Linux x86_64/ARM64 loader binaries from <code>ext/build</code> for target PHP versions.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" onclick="loadExtensions()" data-i18n="btn.refresh">Refresh</button>
                </div>
                <div id="extensionsList"></div>
            </div>

            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="ext.guide.title">Quick Installation Guide</h2>
                        <p class="card-desc" data-i18n-html="ext.guide.desc">Enable the downloaded extension in your target server's <code>php.ini</code> alongside your Key Manager config.</p>
                    </div>
                </div>
                <div class="code-wrap">
                    <div class="code-toolbar">
                        <span class="small-text muted">php.ini &amp; Verification</span>
                        <button type="button" class="btn btn-secondary btn-xs" onclick="copyElementText('extInstallSnippet', this)" data-i18n="btn.copy">Copy</button>
                    </div>
                    <pre id="extInstallSnippet" class="code-block">; 1. Copy downloaded .so to your PHP extension_dir (or a fixed path)
extension=/path/to/phpx.so

; 2. Add public/decryption keys from Key Manager -> Loader Config
; phpx.keys=...

; 3. Verify loaded module:
; php -m | grep phpx</pre>
                </div>
            </div>
        </section>

        <!-- TAB 6: DOCS -->
        <section id="tab-docs" class="panel">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 id="docsTitle">Documentation</h2>
                        <p class="card-desc" id="docsSubtitle"></p>
                    </div>
                </div>
                <div id="docsContent"></div>
            </div>
        </section>

        <!-- TAB 7: STATUS -->
        <section id="tab-status" class="panel">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h2 data-i18n="status.title">System &amp; Extension Status</h2>
                        <p class="card-desc" data-i18n="status.desc">Runtime environment, native PHPX loader, and cryptographic extension health.</p>
                    </div>
                    <button type="button" class="btn btn-secondary btn-sm" id="btnRefreshStatus" onclick="loadStatus()" data-i18n="btn.refresh">Refresh</button>
                </div>

                <div class="status-pills mb-1" id="statusPills">
                    <span class="pill">
                        <span class="dot dot-neutral"></span>
                        PHP <?= htmlspecialchars(PHP_VERSION) ?>
                    </span>
                    <span class="pill <?= extension_loaded('phpx') ? 'pill-ok' : 'pill-warn' ?>">
                        <span class="dot <?= extension_loaded('phpx') ? 'dot-ok' : 'dot-warn' ?>"></span>
                        Loader: <?= extension_loaded('phpx') ? 'Loaded' : 'Not Loaded' ?>
                    </span>
                    <span class="pill <?= extension_loaded('sodium') ? 'pill-ok' : 'pill-err' ?>">
                        <span class="dot <?= extension_loaded('sodium') ? 'dot-ok' : 'dot-err' ?>"></span>
                        Sodium: <?= extension_loaded('sodium') ? 'Ready' : 'Missing' ?>
                    </span>
                </div>

                <div id="statusDetails" class="kpi-grid"></div>
            </div>
        </section>
    </main>
</div>

<!-- DIRECTORY BROWSER MODAL -->
<div id="browserModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="browserModalTitle">
    <div class="modal-dialog">
        <div class="modal-header">
            <h3 id="browserModalTitle" data-i18n="modal.browser.title">Select Directory</h3>
            <button type="button" class="btn-close" onclick="closeBrowser()" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <div class="input-row mb-1">
                <input type="text" id="browserCurrentPath" readonly aria-label="Current directory path">
                <button type="button" class="btn btn-secondary" id="btnBrowserUp" onclick="browseUp()" data-i18n="modal.browser.up">Up</button>
            </div>
            <div class="input-row mb-1">
                <input type="text" id="browserNewFolder" placeholder="New folder name..." onkeydown="if(event.key==='Enter'){event.preventDefault();createFolderInBrowser();}">
                <button type="button" class="btn btn-secondary" onclick="createFolderInBrowser()" data-i18n="modal.browser.new_folder">New Folder</button>
            </div>
            <div id="browserList" class="browser-list"></div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="closeBrowser()" data-i18n="btn.cancel">Cancel</button>
            <button type="button" class="btn btn-primary" onclick="selectBrowserDirectory()" data-i18n="modal.browser.use">Use This Directory</button>
        </div>
    </div>
</div>

<!-- CONFIRM MODAL -->
<div id="confirmModal" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
    <div class="modal-dialog modal-sm">
        <div class="modal-header">
            <h3 id="confirmModalTitle" data-i18n="modal.confirm.title">Confirm Action</h3>
            <button type="button" class="btn-close" onclick="resolveConfirm(false)" aria-label="Close">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmModalMessage" class="confirm-message"></p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" onclick="resolveConfirm(false)" data-i18n="btn.cancel">Cancel</button>
            <button type="button" class="btn btn-danger" id="confirmModalOk" onclick="resolveConfirm(true)" data-i18n="btn.confirm">Confirm</button>
        </div>
    </div>
</div>

<!-- TOAST CONTAINER -->
<div id="toastContainer" class="toast-container" aria-live="polite"></div>

<script src="/assets/docs.js?v=<?= filemtime(__DIR__ . '/assets/docs.js') ?>"></script>
<script src="/assets/app.js?v=<?= filemtime(__DIR__ . '/assets/app.js') ?>"></script>
</body>
</html>
