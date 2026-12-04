<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
// Printing/issuing a certificate is a step above just viewing the tracker
// list — same permission level as processing a request (Secretary and up).
requirePermission('certificates.process');

$id = inputInt('id');
$req = db()->prepare(
    "SELECT cr.*, ct.certificate_name, ct.description certificate_description,
            r.first_name, r.middle_name, r.last_name, r.suffix, r.birth_date, r.civil_status,
            r.nationality, r.gender, r.purok_id, r.household_id,
            p.purok_number, p.purok_name,
            h.house_number, h.street,
            proc.full_name processed_by_name, appr.full_name approved_by_name, rel.full_name released_by_name
     FROM certificate_requests cr
     JOIN certificate_types ct ON ct.id = cr.certificate_type_id
     JOIN residents r ON r.id = cr.resident_id
     LEFT JOIN puroks p ON p.id = r.purok_id
     LEFT JOIN households h ON h.id = r.household_id
     LEFT JOIN users proc ON proc.id = cr.processed_by
     LEFT JOIN users appr ON appr.id = cr.approved_by
     LEFT JOIN users rel ON rel.id = cr.released_by
     WHERE cr.id = ?"
);
$req->execute([$id]);
$req = $req->fetch();

if (!$req) {
    http_response_code(404);
    die('Certificate request not found.');
}

// A certificate is an official document: it may only be generated once the
// request has actually been approved. Previously any request — including
// Pending, Rejected or Cancelled ones — could be printed and handed out.
if (!in_array($req['status'], ['Approved', 'Ready for Pickup', 'Released'], true)) {
    flash('error', 'Request ' . $req['request_number'] . ' is "' . $req['status'] . '". A certificate can only be printed after the request is approved.');
    redirect(url('modules/certificates/index.php'));
}

$settings = systemSettings();

auditLog('Certificates', 'Print', $id);

// --- Derived display values ---
$fullName = trim($req['first_name'] . ' ' . ($req['middle_name'] ? $req['middle_name'][0] . '. ' : '') . $req['last_name'] . ($req['suffix'] ? ' ' . $req['suffix'] : ''));
$fullNameUpper = mb_strtoupper($fullName);

$birthDate = new DateTime($req['birth_date']);
$age = $birthDate->diff(new DateTime())->y;

$address = trim(($req['house_number'] ? $req['house_number'] . ' ' : '') . ($req['street'] ?? ''));
$purokLabel = $req['purok_name'] ? ('Purok ' . $req['purok_number'] . ' (' . $req['purok_name'] . ')') : '';
$fullAddress = trim(implode(', ', array_filter([$address, $purokLabel, $settings['barangay_name'] ?? null, $settings['municipality_city'] ?? null, $settings['province'] ?? null])));

$civilStatusLower = strtolower($req['civil_status'] ?? 'single');
$genderPronoun = $req['gender'] === 'Female' ? 'her' : 'his';

// A short, per-type certifying clause. Falls back to a generic clause for
// any type not listed here (e.g. custom "Other" entries added later).
$clauses = [
    'Barangay Clearance' => "is a resident of good moral character and standing in this barangay, with no derogatory record on file as of the date of this certification.",
    'Certificate of Residency' => "is a bonafide resident of this barangay, and has been residing at the address indicated above.",
    'Certificate of Indigency' => "belongs to an indigent family in this barangay, and to the best of our knowledge does not have sufficient income to meet {$genderPronoun} family's basic needs.",
    'Certificate of Good Moral Character' => "is, to the best of our knowledge, a person of good moral character and has not been involved in any activity contrary to law, morals, and good customs while residing in this barangay.",
    'Business Clearance' => "is granted clearance by this barangay to operate a business within its jurisdiction, subject to compliance with all applicable local ordinances and regulations.",
    'Certificate of Low Income' => "belongs to a low-income household in this barangay, based on the records and information available to this office.",
];
$clause = $clauses[$req['certificate_name']] ?? ("is a resident of this barangay and this certification is issued upon " . ($req['gender'] === 'Female' ? 'her' : 'his') . " request for whatever legal purpose it may serve.");

$isIssued = in_array($req['status'], ['Approved', 'Ready for Pickup', 'Released'], true);
$issueDate = $req['released_at'] ? new DateTime($req['released_at']) : new DateTime();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($req['certificate_name']) ?> — <?= e($req['request_number']) ?></title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<style>
  * { box-sizing: border-box; }
  body { font-family: Georgia, 'Times New Roman', serif; background: #e5e7eb; margin: 0; color: #1f2937; }
  .toolbar { position: sticky; top: 0; z-index: 10; background: #111827; color: #fff; padding: .75rem 1.25rem; display: flex; align-items: center; justify-content: space-between; gap: 1rem; font-family: 'Plus Jakarta Sans', Arial, sans-serif; }
  .toolbar a, .toolbar button { font-family: inherit; font-size: .85rem; border: none; border-radius: .5rem; padding: .55rem 1rem; cursor: pointer; text-decoration: none; display: inline-flex; align-items: center; gap: .4rem; }
  .toolbar .back { background: transparent; color: #cbd5e1; }
  .toolbar .print-btn { background: #16a34a; color: #fff; font-weight: 600; }
  .sheet-wrap { display: flex; justify-content: center; padding: 2rem 1rem 3rem; }
  .sheet { background: #fff; width: 8.5in; min-height: 11in; padding: .9in 1in; box-shadow: 0 4px 24px rgba(0,0,0,.15); position: relative; }
  .letterhead { display: flex; align-items: center; gap: 1rem; border-bottom: 3px double #14532d; padding-bottom: .9rem; margin-bottom: 1.6rem; }
  .letterhead img, .letterhead .logo-fallback { width: 70px; height: 70px; border-radius: 999px; object-fit: cover; border: 1px solid #d1d5db; flex-shrink: 0; }
  .logo-fallback { display: flex; align-items: center; justify-content: center; background: #f0fdf4; color: #14532d; font-size: 1.6rem; }
  .letterhead .text { flex: 1; text-align: center; }
  .letterhead .rep { font-size: .72rem; letter-spacing: .04em; color: #4b5563; text-transform: uppercase; }
  .letterhead .name { font-size: 1.3rem; font-weight: bold; color: #14532d; margin: .15rem 0; }
  .letterhead .addr { font-size: .78rem; color: #4b5563; }
  .cert-title { text-align: center; margin: 2.2rem 0 .3rem; }
  .cert-title h1 { font-size: 1.9rem; letter-spacing: .08em; margin: 0; text-decoration: underline; text-underline-offset: 6px; }
  .control-no { text-align: center; font-size: .75rem; color: #6b7280; margin-bottom: 2rem; font-family: 'Plus Jakarta Sans', Arial, sans-serif; }
  .body-text { font-size: 1.05rem; line-height: 2; text-align: justify; text-indent: 3em; margin-bottom: 1.6rem; }
  .body-text strong { text-decoration: underline; }
  .purpose-box { font-size: 1.05rem; line-height: 1.8; margin: 1.6rem 0; padding: .9rem 1.1rem; border-left: 3px solid #14532d; background: #f9fafb; }
  .issued-line { font-size: 1.05rem; line-height: 2; text-align: justify; text-indent: 3em; }
  .sign-block { margin-top: 3.5rem; display: flex; justify-content: flex-end; }
  .sign-block .box { text-align: center; width: 280px; }
  .sign-block .name { font-weight: bold; border-top: 1px solid #1f2937; padding-top: .35rem; margin-top: 3.2rem; font-size: .95rem; }
  .sign-block .title { font-size: .8rem; color: #4b5563; }
  .footer-meta { margin-top: 3rem; padding-top: .8rem; border-top: 1px solid #e5e7eb; font-size: .7rem; color: #9ca3af; display: flex; justify-content: space-between; font-family: 'Plus Jakarta Sans', Arial, sans-serif; }
  .watermark { position: absolute; top: 45%; left: 50%; transform: translate(-50%,-50%) rotate(-28deg); font-size: 3.4rem; font-weight: 900; color: rgba(220,38,38,.16); letter-spacing: .1em; pointer-events: none; white-space: nowrap; font-family: Arial, sans-serif; }
  @media print {
    .toolbar { display: none; }
    body { background: #fff; }
    .sheet-wrap { padding: 0; }
    .sheet { box-shadow: none; width: auto; min-height: 0; padding: .6in .8in; }
    @page { size: letter; margin: 0; }
  }
</style>
</head>
<body>

<div class="toolbar">
  <a href="<?= e(url('modules/certificates/index.php')) ?>" class="back"><i class="fa-solid fa-arrow-left"></i> Back to Certificate Requests</a>
  <button type="button" class="print-btn" onclick="window.print()"><i class="fa-solid fa-print"></i> Print Certificate</button>
</div>

<div class="sheet-wrap">
  <div class="sheet">
    <?php if (!$isIssued): ?>
      <div class="watermark">NOT YET APPROVED</div>
    <?php elseif ($req['status'] === 'Released'): ?>
      <div class="watermark" style="color:rgba(22,101,52,.12)">RELEASED</div>
    <?php endif; ?>

    <div class="letterhead">
      <?php if (!empty($settings['barangay_logo'])): ?>
        <img src="<?= e(url($settings['barangay_logo'])) ?>" alt="Barangay seal">
      <?php else: ?>
        <div class="logo-fallback"><i class="fa-solid fa-building-shield"></i></div>
      <?php endif; ?>
      <div class="text">
        <p class="rep">Republic of the Philippines</p>
        <?php if (!empty($settings['province']) || !empty($settings['municipality_city'])): ?>
          <p class="rep"><?= e(implode(' • ', array_filter([$settings['province'] ?? null, $settings['municipality_city'] ?? null]))) ?></p>
        <?php endif; ?>
        <p class="name"><?= e($settings['barangay_name'] ?? 'Barangay') ?></p>
        <p class="addr"><?= e($settings['address'] ?? '') ?><?= !empty($settings['contact_number']) ? ' • ' . e($settings['contact_number']) : '' ?></p>
      </div>
      <?php if (!empty($settings['barangay_logo'])): ?><img src="<?= e(url($settings['barangay_logo'])) ?>" alt="" style="visibility:hidden"><?php else: ?><div class="logo-fallback" style="visibility:hidden"></div><?php endif; ?>
    </div>

    <div class="cert-title">
      <h1><?= e(mb_strtoupper($req['certificate_name'])) ?></h1>
    </div>
    <p class="control-no">Control No. <?= e($req['request_number']) ?></p>

    <p class="body-text">
      TO WHOM IT MAY CONCERN:
    </p>
    <p class="body-text">
      This is to certify that <strong><?= e($fullNameUpper) ?></strong>, <?= (int)$age ?> years old, <?= e($civilStatusLower) ?>,
      <?= e($req['nationality'] ?: 'Filipino') ?> citizen, <?= $fullAddress ? 'residing at ' . e($fullAddress) . ',' : '' ?>
      <?= e($clause) ?>
    </p>

    <p class="issued-line">
      This certification is issued upon the request of the above-named person for the following purpose:
    </p>
    <div class="purpose-box"><?= nl2br(e($req['purpose'])) ?></div>

    <p class="issued-line">
      Issued this <?= e($issueDate->format('jS')) ?> day of <?= e($issueDate->format('F, Y')) ?> at the Office of the Barangay,
      <?= e($settings['barangay_name'] ?? 'this barangay') ?><?= !empty($settings['municipality_city']) ? ', ' . e($settings['municipality_city']) : '' ?>.
    </p>

    <div class="sign-block">
      <div class="box">
        <p class="name"><?= e(mb_strtoupper($settings['barangay_captain_name'] ?? 'Barangay Captain')) ?></p>
        <p class="title">Punong Barangay</p>
      </div>
    </div>

    <div class="footer-meta">
      <span>Fee Paid: &#8369;<?= number_format((float)$req['amount'], 2) ?></span>
      <span>
        <?php if ($req['approved_by_name']): ?>Approved by <?= e($req['approved_by_name']) ?><?php endif; ?>
        <?php if ($req['released_by_name']): ?> · Released by <?= e($req['released_by_name']) ?><?php endif; ?>
      </span>
      <span>Status: <?= e($req['status']) ?></span>
    </div>
  </div>
</div>

</body>
</html>
