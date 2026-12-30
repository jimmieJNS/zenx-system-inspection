<?php
if (!defined('IS_ADMIN_FLAG') && !is_file('includes/application_top.php')) { die('Illegal Access'); }
/**
 * zenX System Inspection — admin (Tools > zenX System Inspection).
 * Read-only store health dashboard with a copy/download text report
 * (secrets are never collected) and section settings.
 * Original zenX code.
 */
require 'includes/application_top.php';
require_once __DIR__ . '/includes/classes/ZenxSystemInspectionManager.php';

function zsi_e($v) { return ZenxSystemInspectionManager::e($v); }

// zen_href_link() already returns &amp;-escaped URLs; escaping again turns
// &tab= into amp;tab= and the tab never arrives. Normalize to one level.
function zsi_link(string $params): string
{
    return htmlspecialchars(
        html_entity_decode(zen_href_link(FILENAME_ZENX_SYSTEM_INSPECTION, $params), ENT_QUOTES, 'UTF-8'),
        ENT_QUOTES, 'UTF-8');
}
function zsi_redirect(string $params): void
{
    // Raw & in the Location header — never the &amp;-escaped form.
    zen_redirect(html_entity_decode(zen_href_link(FILENAME_ZENX_SYSTEM_INSPECTION, $params), ENT_QUOTES, 'UTF-8'));
}
function zsi_check_token(): bool
{
    return !empty($_POST['securityToken']) && isset($_SESSION['securityToken'])
        && hash_equals((string)$_SESSION['securityToken'], (string)$_POST['securityToken']);
}

$tabs = [
    'dashboard' => 'Dashboard',
    'additions' => 'Additions & Anomalies',
    'extensions' => 'PHP Extensions',
    'permissions' => 'File Permissions',
    'configuration' => 'Configuration',
    'database' => 'Database',
    'security' => 'Security',
    'report' => 'Report',
    'settings' => 'Settings',
];
$tab = (string)($_GET['tab'] ?? 'dashboard');
if (!isset($tabs[$tab])) $tab = 'dashboard';
$action = (string)($_GET['action'] ?? ($_POST['action'] ?? ''));
$token = $_SESSION['securityToken'] ?? '';
$enabled = ZenxSystemInspectionManager::boolSetting('ZENX_SYSTEM_INSPECTION_ENABLED', true);

// ---- Download text report (secrets never collected, redaction always on) ----
if ($action === 'download_report') {
    if (!$enabled) {
        $messageStack->add_session('zenX System Inspection is disabled in Settings.', 'error');
        zsi_redirect('tab=settings');
    }
    if (empty($_GET['securityToken']) || !isset($_SESSION['securityToken'])
        || !hash_equals((string)$_SESSION['securityToken'], (string)$_GET['securityToken'])) {
        $messageStack->add_session('Security token mismatch', 'error');
        zsi_redirect('tab=report');
    }
    $text = ZenxSystemInspectionManager::reportText(ZenxSystemInspectionManager::sections());
    $name = 'zenx-system-inspection-' . date('Ymd-His') . '.txt';
    header('Content-Type: text/plain; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . strlen($text));
    header('X-Content-Type-Options: nosniff');
    echo $text;
    exit;
}

// ---- Save settings ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'save_settings') {
    if (!zsi_check_token()) {
        $messageStack->add_session('Security token mismatch', 'error');
        zsi_redirect('tab=settings');
    }
    global $db;
    $keys = array_merge(['ZENX_SYSTEM_INSPECTION_ENABLED'],
        array_column(ZenxSystemInspectionManager::sectionToggles(), 0));
    $boolFn = "zen_cfg_select_option(['true', 'false'], ";
    foreach ($keys as $key) {
        if (!isset($_POST[$key])) continue;
        $value = $_POST[$key] === 'true' ? 'true' : 'false';
        $exists = $db->Execute("SELECT configuration_id FROM " . TABLE_CONFIGURATION
            . " WHERE configuration_key = '" . zen_db_input($key) . "' LIMIT 1");
        if (!$exists->EOF) {
            $db->Execute("UPDATE " . TABLE_CONFIGURATION
                . " SET configuration_value = '" . zen_db_input($value) . "', last_modified = NOW()"
                . " WHERE configuration_key = '" . zen_db_input($key) . "'");
        } else {
            $group = $db->Execute("SELECT configuration_group_id FROM " . TABLE_CONFIGURATION_GROUP
                . " WHERE configuration_group_title = 'zenX System Inspection' LIMIT 1");
            $groupId = !$group->EOF ? (int)$group->fields['configuration_group_id'] : 1;
            $db->Execute("INSERT INTO " . TABLE_CONFIGURATION
                . " (configuration_title, configuration_key, configuration_value, configuration_description,"
                . " configuration_group_id, sort_order, date_added, set_function)"
                . " VALUES ('" . zen_db_input($key) . "', '" . zen_db_input($key) . "', '" . zen_db_input($value)
                . "', '', " . $groupId . ", 99, NOW(), '" . zen_db_input($boolFn) . "')");
        }
    }
    $messageStack->add_session('zenX System Inspection settings saved.', 'success');
    zsi_redirect('tab=settings');
}

$sections = $enabled ? ZenxSystemInspectionManager::sections() : [];
$healthSections = $sections;
unset($healthSections['additions']); // hundreds of info rows would swamp the counts
$health = ZenxSystemInspectionManager::healthSummary($healthSections);

function zsi_badge(string $status): string
{
    $map = ['ok' => ['bg-success', 'OK'], 'warn' => ['bg-warning text-dark', 'Check'],
            'bad' => ['bg-danger', 'Problem'], 'info' => ['bg-secondary', 'Info']];
    [$cls, $label] = $map[$status] ?? $map['info'];
    return '<span class="badge ' . $cls . '">' . $label . '</span>';
}
function zsi_render_section(array $section): void
{
    ?>
    <div class="card mb-4"><div class="card-body">
      <h2 class="h5"><?= zsi_e($section['title']) ?></h2>
      <div class="table-responsive">
      <table class="table table-sm table-striped align-middle mb-0">
        <thead><tr><th style="width:28%">Item</th><th>Value</th><th style="width:10%">Status</th><th style="width:34%">Notes / fix</th></tr></thead>
        <tbody>
        <?php foreach ($section['rows'] as $r) { ?>
          <tr>
            <td><?= zsi_e($r['label']) ?></td>
            <td style="word-break:break-word"><?= zsi_e($r['value']) ?></td>
            <td><?= zsi_badge($r['status']) ?></td>
            <td class="text-muted small"><?= zsi_e($r['note']) ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      </div>
    </div></div>
    <?php
}
?>
<!doctype html>
<html <?php echo HTML_PARAMS; ?>>
<head>
<?php require DIR_WS_INCLUDES . 'admin_html_head.php'; ?>
<style>
.zsi-admin .zsi-report { width: 100%; min-height: 420px; font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
  font-size: .82rem; white-space: pre; }
</style>
</head>
<body>
<?php require DIR_WS_INCLUDES . 'header.php'; ?>
<div class="container-fluid zsi-admin">
  <h1 class="h3">zenX System Inspection <small class="text-muted"><?= ZenxSystemInspectionManager::VERSION ?></small></h1>
  <p class="text-muted">Read-only store health check — versions, PHP extensions, file permissions,
     configuration, plugins, database, security, and additions/anomalies versus a default install. Nothing on the store is changed.
     Passwords, keys and tokens are never collected or shown.</p>

  <ul class="nav nav-tabs mb-3">
    <?php foreach ($tabs as $key => $label) { ?>
    <li class="nav-item"><a class="nav-link<?= $tab === $key ? ' active' : '' ?>"
      href="<?= zsi_link('tab=' . $key) ?>"><?= zsi_e($label) ?></a></li>
    <?php } ?>
  </ul>

<?php if (!$enabled && $tab !== 'settings') { ?>
  <div class="alert alert-warning">zenX System Inspection is disabled. Turn it back on in
    <a href="<?= zsi_link('tab=settings') ?>">Settings</a>.</div>

<?php } elseif ($tab === 'dashboard') { ?>
  <div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($health['ok']) ?></div>
      <div class="text-muted small">Checks OK</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($health['warn']) ?></div>
      <div class="text-muted small">Worth checking</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($health['bad']) ?></div>
      <div class="text-muted small">Problems</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($health['info']) ?></div>
      <div class="text-muted small">Info items</div>
    </div></div></div>
  </div>
  <?php if (isset($sections['overview'])) zsi_render_section($sections['overview']); ?>
  <?php
    // Problems/warnings across every enabled section, up front.
    $attention = [];
    foreach ($sections as $key => $section) {
        if ($key === 'overview') continue;
        foreach ($section['rows'] as $r) {
            if ($key === 'additions' && $r['label'] !== 'Anomalies vs default install') continue;
            if ($r['status'] === 'warn' || $r['status'] === 'bad') {
                $attention[] = ['section' => $section['title']] + $r;
            }
        }
    }
  ?>
  <div class="card mb-4"><div class="card-body">
    <h2 class="h5">Needs attention</h2>
    <?php if (!$attention) { ?>
      <p class="text-muted mb-0">Nothing flagged. Every enabled section is clean.</p>
    <?php } else { ?>
    <div class="table-responsive">
    <table class="table table-sm table-striped align-middle mb-0">
      <thead><tr><th>Section</th><th>Item</th><th>Value</th><th>Status</th><th>Notes / fix</th></tr></thead>
      <tbody>
      <?php foreach ($attention as $r) { ?>
        <tr><td><?= zsi_e($r['section']) ?></td><td><?= zsi_e($r['label']) ?></td>
          <td style="word-break:break-word"><?= zsi_e($r['value']) ?></td>
          <td><?= zsi_badge($r['status']) ?></td>
          <td class="text-muted small"><?= zsi_e($r['note']) ?></td></tr>
      <?php } ?>
      </tbody>
    </table>
    </div>
    <?php } ?>
  </div></div>


<?php } elseif ($tab === 'additions') {
    if (!isset($sections['additions'])) {
        echo '<div class="alert alert-info">Additions &amp; Anomalies section is turned off in Settings.</div>';
    } else {
        $diff = ZenxSystemInspectionManager::additionsReport();
?>
  <div class="card mb-3"><div class="card-body">
    <p class="mb-1">This store is presently using Zen Cart version
      <strong><?= zsi_e($diff['zc_version']) ?></strong></p>
    <p class="text-muted mb-0">This report shows additions or anomalies, indicating differences
      from a default Zen Cart install (baseline: default Zen Cart <?= zsi_e($diff['baseline_version']) ?>,
      including the plugins bundled with Zen Cart itself). Additions are normally your plugins and
      customizations. Anomalies are items that look broken or leftover — missing files, orphaned
      settings, registrations pointing at nothing.</p>
  </div></div>
  <div class="row g-3 mb-3">
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($diff['summary']['anomalies']) ?></div>
      <div class="text-muted small">Anomalies</div>
    </div></div></div>
    <div class="col-6 col-md-3"><div class="card"><div class="card-body">
      <div class="h4 mb-0"><?= number_format($diff['summary']['additions']) ?></div>
      <div class="text-muted small">Additions</div>
    </div></div></div>
    <div class="col-12 col-md-6"><div class="card"><div class="card-body">
      <label class="form-label small text-muted mb-1" for="zsiDiffFilter">Filter items</label>
      <input type="search" class="form-control" id="zsiDiffFilter"
             placeholder="Type to filter — e.g. zenx, table name, module code">
    </div></div></div>
  </div>
  <?php foreach ($diff['groups'] as $group) {
      $count = count($group['rows']);
      $open = $group['kind'] === 'anomaly' || $count <= 25;
  ?>
  <details class="card mb-3 zsi-diff-group"<?= $open ? ' open' : '' ?>>
    <summary class="card-header" style="cursor:pointer">
      <strong><?= zsi_e($group['title']) ?></strong>
      <span class="badge <?= $group['kind'] === 'anomaly' ? ($count ? 'bg-warning text-dark' : 'bg-success') : 'bg-secondary' ?> ms-2"><?= number_format($count) ?></span>
    </summary>
    <div class="card-body">
    <?php if (!$count) { ?>
      <p class="text-muted mb-0">None found.</p>
    <?php } else { ?>
      <div class="table-responsive">
      <table class="table table-sm table-striped align-middle mb-0">
        <thead><tr><th style="width:34%">Item</th><th>Detail</th><th style="width:10%">Status</th><th style="width:30%">Notes</th></tr></thead>
        <tbody>
        <?php foreach ($group['rows'] as $r) { ?>
          <tr class="zsi-diff-row">
            <td style="word-break:break-word"><?= zsi_e($r['label']) ?></td>
            <td style="word-break:break-word"><?= zsi_e($r['value']) ?></td>
            <td><?= zsi_badge($r['status']) ?></td>
            <td class="text-muted small"><?= zsi_e($r['note']) ?></td>
          </tr>
        <?php } ?>
        </tbody>
      </table>
      </div>
    <?php } ?>
    </div>
  </details>
  <?php } ?>
  <script>
  document.getElementById('zsiDiffFilter').addEventListener('input', function () {
    var q = this.value.trim().toLowerCase();
    document.querySelectorAll('.zsi-diff-group').forEach(function (group) {
      var visible = 0;
      group.querySelectorAll('.zsi-diff-row').forEach(function (row) {
        var show = q === '' || row.textContent.toLowerCase().indexOf(q) !== -1;
        row.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      group.style.display = (q === '' || visible > 0) ? '' : 'none';
      if (q !== '' && visible > 0) group.open = true;
    });
  });
  </script>
  <?php } ?>

<?php } elseif ($tab === 'extensions') { ?>
  <?php if (isset($sections['extensions'])) zsi_render_section($sections['extensions']);
        else echo '<div class="alert alert-info">PHP Extensions section is turned off in Settings.</div>'; ?>

<?php } elseif ($tab === 'permissions') { ?>
  <?php if (isset($sections['permissions'])) zsi_render_section($sections['permissions']);
        else echo '<div class="alert alert-info">File Permissions section is turned off in Settings.</div>'; ?>

<?php } elseif ($tab === 'configuration') { ?>
  <?php if (isset($sections['configuration'])) zsi_render_section($sections['configuration']); ?>
  <?php if (isset($sections['plugins'])) zsi_render_section($sections['plugins']); ?>
  <?php if (!isset($sections['configuration']) && !isset($sections['plugins']))
        echo '<div class="alert alert-info">Configuration and Plugin Inventory sections are turned off in Settings.</div>'; ?>

<?php } elseif ($tab === 'database') { ?>
  <?php if (isset($sections['database'])) zsi_render_section($sections['database']);
        else echo '<div class="alert alert-info">Database section is turned off in Settings.</div>'; ?>

<?php } elseif ($tab === 'security') { ?>
  <?php if (isset($sections['security'])) zsi_render_section($sections['security']);
        else echo '<div class="alert alert-info">Security Checks section is turned off in Settings.</div>'; ?>

<?php } elseif ($tab === 'report') {
    $report = ZenxSystemInspectionManager::reportText($sections);
?>
  <p class="text-muted">Plain-text report of every enabled section — safe to paste into a support
     request. Passwords, keys and tokens are never included.</p>
  <p>
    <a class="btn btn-primary" href="<?= zsi_link('tab=report&action=download_report&securityToken=' . urlencode($token)) ?>">Download report (.txt)</a>
    <button type="button" class="btn btn-outline-secondary" id="zsiCopyBtn">Copy report</button>
    <span class="text-muted small" id="zsiCopyMsg"></span>
  </p>
  <textarea class="form-control zsi-report" id="zsiReportText" readonly><?= zsi_e($report) ?></textarea>
  <script>
  document.getElementById('zsiCopyBtn').addEventListener('click', function () {
    var ta = document.getElementById('zsiReportText');
    var msg = document.getElementById('zsiCopyMsg');
    function done() { msg.textContent = 'Copied.'; }
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(ta.value).then(done, function () {
        ta.select(); document.execCommand('copy'); done();
      });
    } else {
      ta.select(); document.execCommand('copy'); done();
    }
  });
  </script>

<?php } elseif ($tab === 'settings') {
    $settingRows = array_merge(
        ['ZENX_SYSTEM_INSPECTION_ENABLED' => 'System Inspection enabled (master switch)'],
        array_combine(array_column(ZenxSystemInspectionManager::sectionToggles(), 0),
                      array_map(static fn($t) => 'Show ' . $t[1] . ' section',
                                ZenxSystemInspectionManager::sectionToggles())));
?>
  <form method="post" action="<?= zsi_link('tab=settings&action=save_settings') ?>">
    <input type="hidden" name="securityToken" value="<?= zsi_e($token) ?>">
    <div class="card"><div class="card-body">
      <h2 class="h5">Settings</h2>
      <p class="text-muted">Choose which sections run and appear in the report.
         Credential redaction is always on — secrets are never collected,
         so there is nothing to turn off.</p>
      <?php foreach ($settingRows as $key => $label) {
          $on = ZenxSystemInspectionManager::boolSetting($key, true); ?>
      <div class="row g-2 align-items-center mb-2">
        <label class="col-md-6 form-label mb-0" for="zsi-<?= zsi_e($key) ?>"><?= zsi_e($label) ?></label>
        <div class="col-md-3">
          <select class="form-select" id="zsi-<?= zsi_e($key) ?>" name="<?= zsi_e($key) ?>">
            <option value="true"<?= $on ? ' selected' : '' ?>>true</option>
            <option value="false"<?= !$on ? ' selected' : '' ?>>false</option>
          </select>
        </div>
      </div>
      <?php } ?>
      <button class="btn btn-primary mt-2">Save settings</button>
    </div></div>
  </form>
<?php } ?>
</div>
<?php require DIR_WS_INCLUDES . 'footer.php'; ?>
</body>
</html>
<?php require DIR_WS_INCLUDES . 'application_bottom.php'; ?>
