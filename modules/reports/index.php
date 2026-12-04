<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('reports.view');

/**
 * Reports & Analytics (Feature 4)
 * --------------------------------
 * Reuses existing tables only. Each report type builds its own filtered
 * query; filters (date range / purok / status) are optional and only
 * applied when the corresponding column exists on that report.
 * Export: CSV, Excel (SpreadsheetML XML), and PDF — all built with zero
 * external dependencies (see includes/xls-export.php and
 * includes/pdf-lite.php), plus browser Print (CSS).
 */

$report = inputStr('report', 'population');
$dateFrom = inputStr('date_from');
$dateTo = inputStr('date_to');
$purokId = inputInt('purok_id');
$status = inputStr('status');

$puroks = db()->query("SELECT id, purok_name FROM puroks WHERE status='Active' ORDER BY purok_number")->fetchAll();

function applyDateRange(string $sql, string $column, string $from, string $to, array &$params): string
{
    if ($from !== '') { $sql .= " AND $column >= :date_from"; $params['date_from'] = $from; }
    if ($to !== '')   { $sql .= " AND $column <= :date_to";   $params['date_to'] = $to . ' 23:59:59'; }
    return $sql;
}

$columns = [];
$rows = [];
$title = '';

switch ($report) {
    case 'population':
        $title = 'Population Report';
        $sql = "SELECT r.resident_code, CONCAT(r.first_name,' ',r.last_name) name, r.gender, r.civil_status,
                       TIMESTAMPDIFF(YEAR, r.birth_date, CURDATE()) age, p.purok_name,
                       r.senior_citizen_status, r.pwd_status, r.solo_parent_status, r.four_ps_status, r.voter_status, r.resident_status
                FROM residents r LEFT JOIN puroks p ON p.id = r.purok_id WHERE 1=1";
        $params = [];
        if ($purokId) { $sql .= " AND r.purok_id = :purok_id"; $params['purok_id'] = $purokId; }
        if ($status !== '') { $sql .= " AND r.resident_status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'r.date_registered', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY r.last_name LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['resident_code'=>'Resident ID','name'=>'Name','gender'=>'Gender','age'=>'Age','civil_status'=>'Civil Status','purok_name'=>'Purok','resident_status'=>'Status'];

        $summary = [
            'Total' => count($rows),
            'Male' => count(array_filter($rows, fn($r) => $r['gender'] === 'Male')),
            'Female' => count(array_filter($rows, fn($r) => $r['gender'] === 'Female')),
            'Senior Citizens' => count(array_filter($rows, fn($r) => $r['senior_citizen_status'])),
            'PWD' => count(array_filter($rows, fn($r) => $r['pwd_status'])),
            'Solo Parents' => count(array_filter($rows, fn($r) => $r['solo_parent_status'])),
            '4Ps Beneficiaries' => count(array_filter($rows, fn($r) => $r['four_ps_status'])),
            'Registered Voters' => count(array_filter($rows, fn($r) => $r['voter_status'] === 'Registered')),
        ];
        break;

    case 'certificates':
        $title = 'Certificate Requests Report';
        // Fee is the amount actually charged on the request (cr.amount), not the
        // certificate type's *current* fee — a later fee change must not rewrite
        // historical revenue totals.
        $sql = "SELECT cr.request_number, CONCAT(r.first_name,' ',r.last_name) resident, ct.certificate_name, cr.amount AS fee,
                       cr.status, cr.requested_at, cr.released_at
                FROM certificate_requests cr
                JOIN residents r ON r.id = cr.resident_id
                JOIN certificate_types ct ON ct.id = cr.certificate_type_id WHERE 1=1";
        $params = [];
        if ($status !== '') { $sql .= " AND cr.status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'cr.requested_at', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY cr.requested_at DESC LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['request_number'=>'Request #','resident'=>'Resident','certificate_name'=>'Type','fee'=>'Fee','status'=>'Status','requested_at'=>'Requested'];
        $summary = [
            'Total Requests' => count($rows),
            'Pending' => count(array_filter($rows, fn($r) => $r['status'] === 'Pending')),
            'Approved' => count(array_filter($rows, fn($r) => $r['status'] === 'Approved')),
            'Released' => count(array_filter($rows, fn($r) => $r['status'] === 'Released')),
            'Total Fees (Released)' => '₱' . number_format((float)array_sum(array_map(fn($r) => $r['status'] === 'Released' ? (float)$r['fee'] : 0, $rows)), 2),
        ];
        break;

    case 'assistance':
        $title = 'Assistance Report';
        $sql = "SELECT ar.assistance_number, CONCAT(r.first_name,' ',r.last_name) resident, at.name assistance_type,
                       ar.amount, ar.quantity, ar.status, ar.date_given
                FROM assistance_records ar
                JOIN residents r ON r.id = ar.resident_id
                JOIN assistance_types at ON at.id = ar.assistance_type_id WHERE 1=1";
        $params = [];
        if ($status !== '') { $sql .= " AND ar.status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'ar.date_given', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY ar.date_given DESC LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['assistance_number'=>'Ref #','resident'=>'Resident','assistance_type'=>'Type','amount'=>'Amount','quantity'=>'Qty','status'=>'Status','date_given'=>'Date'];
        $summary = [
            'Total Records' => count($rows),
            'Distributed' => count(array_filter($rows, fn($r) => $r['status'] === 'Distributed')),
            'Pending' => count(array_filter($rows, fn($r) => $r['status'] === 'Pending')),
            'Total Amount' => '₱' . number_format((float)array_sum(array_column($rows, 'amount')), 2),
        ];
        break;

    case 'blotter':
        $title = 'Blotter Cases Report';
        $sql = "SELECT bc.blotter_number, bc.incident_type, CONCAT(r.first_name,' ',r.last_name) complainant,
                       bc.case_status, bc.incident_date, bc.reported_date
                FROM blotter_cases bc LEFT JOIN residents r ON r.id = bc.complainant_id WHERE 1=1";
        $params = [];
        if ($status !== '') { $sql .= " AND bc.case_status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'bc.reported_date', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY bc.reported_date DESC LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['blotter_number'=>'Case #','incident_type'=>'Type','complainant'=>'Complainant','case_status'=>'Status','reported_date'=>'Reported'];
        $summary = [
            'Total Cases' => count($rows),
            'Open' => count(array_filter($rows, fn($r) => $r['case_status'] === 'Open')),
            'Settled' => count(array_filter($rows, fn($r) => $r['case_status'] === 'Settled')),
            'Closed' => count(array_filter($rows, fn($r) => $r['case_status'] === 'Closed')),
        ];
        break;

    case 'disaster':
        $title = 'Disaster & Evacuation Report';
        $sql = "SELECT disaster_number, disaster_type, affected_area, affected_families, affected_residents, status, disaster_date
                FROM disaster_records WHERE 1=1";
        $params = [];
        if ($status !== '') { $sql .= " AND status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'disaster_date', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY disaster_date DESC LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['disaster_number'=>'Disaster #','disaster_type'=>'Type','affected_area'=>'Area','affected_families'=>'Families','affected_residents'=>'Residents','status'=>'Status','disaster_date'=>'Date'];
        $summary = [
            'Total Disaster Events' => count($rows),
            'Ongoing' => count(array_filter($rows, fn($r) => $r['status'] === 'Ongoing')),
            'Total Affected Families' => array_sum(array_column($rows, 'affected_families')),
            'Total Affected Residents' => array_sum(array_column($rows, 'affected_residents')),
        ];
        break;

    case 'business':
        $title = 'Business Report';
        $sql = "SELECT b.business_name, b.business_type, CONCAT(r.first_name,' ',r.last_name) owner,
                       b.permit_number, b.status, b.registration_date, b.expiration_date, p.purok_name
                FROM businesses b LEFT JOIN residents r ON r.id = b.owner_resident_id
                LEFT JOIN puroks p ON p.id = b.purok_id WHERE 1=1";
        $params = [];
        if ($purokId) { $sql .= " AND b.purok_id = :purok_id"; $params['purok_id'] = $purokId; }
        if ($status !== '') { $sql .= " AND b.status = :status"; $params['status'] = $status; }
        $sql = applyDateRange($sql, 'b.registration_date', $dateFrom, $dateTo, $params);
        $sql .= " ORDER BY b.business_name LIMIT 2000";
        $stmt = db()->prepare($sql); $stmt->execute($params); $rows = $stmt->fetchAll();
        $columns = ['business_name'=>'Business','business_type'=>'Type','owner'=>'Owner','permit_number'=>'Permit #','status'=>'Status','expiration_date'=>'Expires'];
        $today = date('Y-m-d');
        $soon = date('Y-m-d', strtotime('+30 days'));
        $summary = [
            'Total Businesses' => count($rows),
            'Active' => count(array_filter($rows, fn($r) => $r['status'] === 'Active')),
            'Expiring in 30 Days' => count(array_filter($rows, fn($r) => $r['expiration_date'] && $r['expiration_date'] >= $today && $r['expiration_date'] <= $soon)),
            'Expired' => count(array_filter($rows, fn($r) => $r['status'] === 'Expired')),
        ];
        break;

    default:
        $report = 'population';
        redirect(url('modules/reports/index.php'));
}

// CSV export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    requirePermission('reports.export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $report . '_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, array_values($columns));
    foreach ($rows as $row) {
        fputcsv($out, array_map(fn($k) => spreadsheetSafe($row[$k] ?? ''), array_keys($columns)));
    }
    fclose($out);
    auditLog('Reports', 'Export CSV: ' . $report);
    exit;
}

// Excel export (Feature 4) — real SpreadsheetML XML, see includes/xls-export.php
if (isset($_GET['export']) && $_GET['export'] === 'xls') {
    requirePermission('reports.export');
    require_once __DIR__ . '/../../includes/xls-export.php';
    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $report . '_report_' . date('Ymd_His') . '.xls"');
    $meta = 'Generated ' . date('M d, Y g:i A') . ' by ' . (currentUser()['full_name'] ?? '') .
            ($dateFrom || $dateTo ? ' — Range: ' . ($dateFrom ?: 'Beginning') . ' to ' . ($dateTo ?: 'Present') : '');
    xlsExportTable($title, $title, $meta, $summary, $columns, $rows);
    auditLog('Reports', 'Export Excel: ' . $report);
    exit;
}

// PDF export (Feature 4) — real PDF bytes, no external dependency, see includes/pdf-lite.php
if (isset($_GET['export']) && $_GET['export'] === 'pdf') {
    requirePermission('reports.export');
    require_once __DIR__ . '/../../includes/pdf-lite.php';
    $meta = 'Generated ' . date('M d, Y g:i A') . ' by ' . (currentUser()['full_name'] ?? '') .
            ($dateFrom || $dateTo ? ' — Range: ' . ($dateFrom ?: 'Beginning') . ' to ' . ($dateTo ?: 'Present') : '');
    $pdf = pdfExportTable($title, $meta, $summary, $columns, $rows);
    $pdf->output($report . '_report_' . date('Ymd_His') . '.pdf');
    auditLog('Reports', 'Export PDF: ' . $report);
    exit;
}

$isPrint = isset($_GET['print']);
$pageTitle = $title;
require_once __DIR__ . '/../../includes/header.php';

$reportTabs = [
    'population' => ['Population', 'fa-people-group'],
    'certificates' => ['Certificates', 'fa-file-lines'],
    'assistance' => ['Assistance', 'fa-hand-holding-heart'],
    'blotter' => ['Blotter', 'fa-gavel'],
    'disaster' => ['Disaster', 'fa-house-flood-water'],
    'business' => ['Business', 'fa-store'],
];

$statusOptionsByReport = [
    'population' => ['Active','Archived','Deceased','Moved Out'],
    'certificates' => ['Pending','Under Review','Approved','Ready for Pickup','Released','Rejected','Cancelled'],
    'assistance' => ['Pending','Approved','Distributed','Rejected'],
    'blotter' => ['Open','Under Investigation','Scheduled for Hearing','Settled','Referred','Closed'],
    'disaster' => ['Ongoing','Contained','Resolved'],
    'business' => ['Active','Expired','Revoked','Pending'],
];
$statusOptions = $statusOptionsByReport[$report] ?? [];
$showPurokFilter = in_array($report, ['population', 'business'], true);

$qs = $_GET; unset($qs['export'], $qs['print']);
function buildQs(array $qs, array $extra): string { return http_build_query(array_merge($qs, $extra)); }
?>
<div class="stagger space-y-5<?= $isPrint ? ' print:p-0' : '' ?>">
  <div class="flex flex-wrap gap-2 <?= $isPrint ? 'hidden' : '' ?>">
    <?php foreach ($reportTabs as $key => [$label, $icon]): ?>
      <a href="<?= e(url('modules/reports/index.php?' . buildQs(['report'=>$key], []))) ?>"
         class="px-4 py-2 rounded-lg text-sm font-medium flex items-center gap-2 <?= $report === $key ? 'bg-brand-600 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' ?>">
        <i class="fa-solid <?= $icon ?>"></i> <?= e($label) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="card p-5 <?= $isPrint ? 'hidden' : '' ?>">
    <form method="GET" class="grid sm:grid-cols-2 lg:grid-cols-5 gap-3 items-end">
      <input type="hidden" name="report" value="<?= e($report) ?>">
      <div>
        <label class="text-xs text-gray-500 font-medium">Date From</label>
        <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm mt-1">
      </div>
      <div>
        <label class="text-xs text-gray-500 font-medium">Date To</label>
        <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm mt-1">
      </div>
      <?php if ($showPurokFilter): ?>
      <div>
        <label class="text-xs text-gray-500 font-medium">Purok</label>
        <select name="purok_id" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm mt-1">
          <option value="">All Puroks</option>
          <?php foreach ($puroks as $p): ?>
            <option value="<?= $p['id'] ?>" <?= $purokId === (int)$p['id'] ? 'selected' : '' ?>><?= e($p['purok_name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <?php if ($statusOptions): ?>
      <div>
        <label class="text-xs text-gray-500 font-medium">Status</label>
        <select name="status" class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm mt-1">
          <option value="">All Statuses</option>
          <?php foreach ($statusOptions as $s): ?>
            <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e($s) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <?php endif; ?>
      <div class="flex gap-2">
        <button type="submit" class="px-4 py-2 bg-brand-600 hover:bg-brand-700 text-white text-sm font-medium rounded-lg"><i class="fa-solid fa-filter"></i> Filter</button>
        <a href="<?= e(url('modules/reports/index.php?report=' . $report)) ?>" class="px-4 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-medium rounded-lg">Reset</a>
      </div>
    </form>
  </div>

  <div class="card p-5 print:shadow-none print:border-0">
    <div class="flex items-center justify-between mb-4">
      <div>
        <h2 class="font-bold text-lg text-gray-800"><?= e($title) ?></h2>
        <p class="text-xs text-gray-400">
          <?= $dateFrom || $dateTo ? e(($dateFrom ?: 'Beginning') . ' — ' . ($dateTo ?: 'Present')) : 'All dates' ?>
          · Generated <?= date('M d, Y g:i A') ?> by <?= e(currentUser()['full_name'] ?? '') ?>
        </p>
      </div>
      <div class="flex gap-2 <?= $isPrint ? 'hidden' : '' ?>">
        <?php if (userHasPermission('reports.export')): ?>
        <a href="<?= e(url('modules/reports/index.php?' . buildQs($qs, ['export'=>'pdf']))) ?>" class="px-3 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-medium rounded-lg"><i class="fa-solid fa-file-pdf"></i> PDF</a>
        <a href="<?= e(url('modules/reports/index.php?' . buildQs($qs, ['export'=>'xls']))) ?>" class="px-3 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium rounded-lg"><i class="fa-solid fa-file-excel"></i> Excel</a>
        <a href="<?= e(url('modules/reports/index.php?' . buildQs($qs, ['export'=>'csv']))) ?>" class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-medium rounded-lg"><i class="fa-solid fa-file-csv"></i> CSV</a>
        <?php endif; ?>
        <button onclick="window.print()" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-medium rounded-lg"><i class="fa-solid fa-print"></i> Print</button>
      </div>
    </div>

    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
      <?php foreach ($summary as $label => $val): ?>
        <div class="bg-gray-50 rounded-lg p-3">
          <p class="text-lg font-bold text-gray-800"><?= is_numeric($val) ? number_format((float)$val) : e((string)$val) ?></p>
          <p class="text-xs text-gray-500"><?= e($label) ?></p>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if (!$rows): ?>
      <p class="text-sm text-gray-400 text-center py-8">No records match these filters.</p>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="responsive-table w-full text-sm">
          <thead><tr><?php foreach ($columns as $label) echo '<th>' . e($label) . '</th>'; ?></tr></thead>
          <tbody>
          <?php foreach ($rows as $row): ?>
            <tr>
              <?php foreach (array_keys($columns) as $key): ?>
                <td><?= e((string)($row[$key] ?? '—')) ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="text-xs text-gray-400 mt-3"><?= count($rows) ?> row(s)<?= count($rows) === 2000 ? ' (capped at 2,000 — narrow your filters for a complete export)' : '' ?></p>
    <?php endif; ?>
  </div>
</div>
<style media="print">
  #sidebar, header, .print\:hidden, [class*="hidden"] { }
  aside, header.sticky, nav { display: none !important; }
</style>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
