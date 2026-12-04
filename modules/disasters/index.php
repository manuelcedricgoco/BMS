<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('disasters.view');
$pageTitle = 'Disaster & Evacuation';

$tab = inputStr('tab', 'disasters');
if (!in_array($tab, ['disasters', 'centers', 'records'], true)) $tab = 'disasters';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');

    if ($action === 'save_disaster') {
        requirePermission('disasters.create');
        $type = inputStr('disaster_type');
        $area = inputStr('affected_area') ?: null;
        $families = inputInt('affected_families', 0);
        $residentsCount = inputInt('affected_residents', 0);
        $date = inputStr('disaster_date');
        $desc = inputStr('description') ?: null;
        if ($type === '' || $date === '') {
            flash('error', 'Disaster type and date are required.');
        } elseif (!isValidDate($date) || $date > date('Y-m-d')) {
            flash('error', 'Please enter a valid disaster date (not in the future).');
        } elseif ($families < 0 || $residentsCount < 0) {
            flash('error', 'Affected families and residents cannot be negative.');
        } else {
            $num = generateUniqueCode('disaster_records', 'disaster_number', 'DIS', 4);
            db()->prepare("INSERT INTO disaster_records (disaster_number, disaster_type, affected_area, affected_families, affected_residents, disaster_date, description) VALUES (?,?,?,?,?,?,?)")
                ->execute([$num, $type, $area, $families, $residentsCount, $date, $desc]);
            auditLog('Disasters', 'Create', (int)db()->lastInsertId());
            flash('success', 'Disaster record ' . $num . ' logged.');
        }
    } elseif ($action === 'disaster_status') {
        requirePermission('disasters.edit');
        $id = inputInt('id'); $status = inputStr('status');
        if (!recordExists('disaster_records', $id)) {
            flash('error', 'That disaster record no longer exists.');
        } elseif (in_array($status, ['Ongoing','Contained','Resolved'], true)) {
            db()->prepare("UPDATE disaster_records SET status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Disasters', 'StatusChange:' . $status, $id);
            flash('success', 'Disaster status updated.');
        }
    } elseif ($action === 'delete_disaster') {
        requirePermission('disasters.delete');
        $id = inputInt('id');
        if (!recordExists('disaster_records', $id)) {
            flash('error', 'That disaster record no longer exists.');
        } else {
            $inUse = db()->prepare("SELECT COUNT(*) c FROM evacuation_records WHERE disaster_id=?");
            $inUse->execute([$id]);
            if ((int)$inUse->fetch()['c'] > 0) {
                flash('error', 'Cannot delete: this disaster has linked evacuation records.');
            } else {
                db()->prepare("DELETE FROM disaster_records WHERE id=?")->execute([$id]);
                auditLog('Disasters', 'Delete', $id);
                flash('success', 'Disaster record removed.');
            }
        }

    } elseif ($action === 'save_center') {
        requirePermission('disasters.create');
        $name = inputStr('center_name');
        $location = inputStr('location') ?: null;
        $facilityId = inputInt('facility_id');
        $cap = inputInt('maximum_capacity', 0);
        if ($name === '') {
            flash('error', 'Center name is required.');
        } elseif ($cap < 0) {
            flash('error', 'Maximum capacity cannot be negative.');
        } elseif ($facilityId && !recordExists('facilities', $facilityId)) {
            flash('error', 'The selected facility no longer exists.');
        } else {
            db()->prepare("INSERT INTO evacuation_centers (facility_id, center_name, location, maximum_capacity) VALUES (?,?,?,?)")
                ->execute([$facilityId ?: null, $name, $location, $cap]);
            auditLog('Disasters', 'CreateCenter', (int)db()->lastInsertId());
            flash('success', 'Evacuation center added.');
        }
    } elseif ($action === 'center_status') {
        requirePermission('disasters.edit');
        $id = inputInt('id'); $status = inputStr('status');
        if (!recordExists('evacuation_centers', $id)) {
            flash('error', 'That evacuation center no longer exists.');
        } elseif (in_array($status, ['Open','Closed','Full'], true)) {
            db()->prepare("UPDATE evacuation_centers SET status=? WHERE id=?")->execute([$status, $id]);
            auditLog('Disasters', 'CenterStatus:' . $status, $id);
            flash('success', 'Center status updated.');
        }
    } elseif ($action === 'delete_center') {
        requirePermission('disasters.delete');
        $id = inputInt('id');
        $activeHere = db()->prepare("SELECT COUNT(*) FROM evacuation_records WHERE evacuation_center_id=? AND status='Active'");
        $activeHere->execute([$id]);
        if (!recordExists('evacuation_centers', $id)) {
            flash('error', 'That evacuation center no longer exists.');
        } elseif ((int)$activeHere->fetchColumn() > 0) {
            flash('error', 'This center still has households checked in. Check them out before removing the center.');
        } else {
            db()->beginTransaction();
            try {
                db()->prepare("DELETE FROM evacuation_records WHERE evacuation_center_id=?")->execute([$id]);
                db()->prepare("DELETE FROM evacuation_centers WHERE id=?")->execute([$id]);
                db()->commit();
                auditLog('Disasters', 'DeleteCenter', $id);
                flash('success', 'Evacuation center removed.');
            } catch (PDOException $e) {
                db()->rollBack();
                flash('error', 'Could not delete the evacuation center due to a system error. Please try again.');
            }
        }

    } elseif ($action === 'save_record') {
        requirePermission('disasters.create');
        $centerId = inputInt('evacuation_center_id');
        $householdId = inputInt('household_id');
        $disasterId = inputInt('disaster_id');
        $count = inputInt('family_members_count', 1);
        if (!$centerId || !$householdId) {
            flash('error', 'Evacuation center and household are required.');
        } elseif ($count === null || $count < 1 || $count > 100) {
            // A zero/negative head-count used to be accepted and would *reduce*
            // the center's occupant count on check-in.
            flash('error', 'Family members count must be between 1 and 100.');
        } elseif (!recordExists('households', $householdId)) {
            flash('error', 'The selected household no longer exists.');
        } elseif ($disasterId && !recordExists('disaster_records', $disasterId)) {
            flash('error', 'The selected disaster record no longer exists.');
        } else {
            db()->beginTransaction();
            try {
                // Lock the center row so two simultaneous check-ins cannot both
                // pass the capacity check and overfill it.
                $c = db()->prepare("SELECT id, center_name, status, maximum_capacity, current_occupants FROM evacuation_centers WHERE id=? FOR UPDATE");
                $c->execute([$centerId]);
                $center = $c->fetch();
                $dup = db()->prepare("SELECT ec.center_name FROM evacuation_records er JOIN evacuation_centers ec ON ec.id = er.evacuation_center_id
                                      WHERE er.household_id=? AND er.status='Active' LIMIT 1");
                $dup->execute([$householdId]);
                $alreadyIn = $dup->fetchColumn();

                if (!$center) {
                    db()->rollBack();
                    flash('error', 'The selected evacuation center no longer exists.');
                } elseif ($center['status'] === 'Closed') {
                    db()->rollBack();
                    flash('error', $center['center_name'] . ' is closed and cannot accept evacuees.');
                } elseif ($alreadyIn !== false) {
                    db()->rollBack();
                    flash('error', 'This household is already checked in at ' . $alreadyIn . '. Check it out first.');
                } elseif ((int)$center['maximum_capacity'] > 0 && (int)$center['current_occupants'] + $count > (int)$center['maximum_capacity']) {
                    db()->rollBack();
                    $left = max(0, (int)$center['maximum_capacity'] - (int)$center['current_occupants']);
                    flash('error', $center['center_name'] . ' only has room for ' . $left . ' more person(s). Choose another center.');
                } else {
                    db()->prepare("INSERT INTO evacuation_records (evacuation_center_id, household_id, disaster_id, family_members_count) VALUES (?,?,?,?)")
                        ->execute([$centerId, $householdId, $disasterId ?: null, $count]);
                    $newId = (int)db()->lastInsertId();
                    $newOcc = (int)$center['current_occupants'] + $count;
                    $full = (int)$center['maximum_capacity'] > 0 && $newOcc >= (int)$center['maximum_capacity'];
                    db()->prepare("UPDATE evacuation_centers SET current_occupants = ?, status = ? WHERE id=?")
                        ->execute([$newOcc, $full ? 'Full' : $center['status'], $centerId]);
                    db()->commit();
                    auditLog('Disasters', 'CreateEvacRecord', $newId);
                    flash('success', 'Household checked in to ' . $center['center_name'] . ($full ? ' (the center is now full).' : '.'));
                }
            } catch (PDOException $e) {
                if (db()->inTransaction()) db()->rollBack();
                flash('error', 'Could not check in the household due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'check_out') {
        requirePermission('disasters.edit');
        $id = inputInt('id');
        $rec = db()->prepare("SELECT * FROM evacuation_records WHERE id=?"); $rec->execute([$id]); $rec = $rec->fetch();
        if (!$rec) {
            flash('error', 'That evacuation record no longer exists.');
        } elseif ($rec['status'] === 'Active') {
            db()->beginTransaction();
            try {
                db()->prepare("UPDATE evacuation_records SET status='Left', date_left=NOW() WHERE id=? AND status='Active'")->execute([$id]);
                // Free the space; a center that was automatically marked Full
                // re-opens once it has room again.
                db()->prepare("UPDATE evacuation_centers
                               SET current_occupants = GREATEST(0, current_occupants - ?),
                                   status = IF(status = 'Full' AND (maximum_capacity = 0 OR GREATEST(0, current_occupants - ?) < maximum_capacity), 'Open', status)
                               WHERE id=?")
                    ->execute([$rec['family_members_count'], $rec['family_members_count'], $rec['evacuation_center_id']]);
                db()->commit();
                auditLog('Disasters', 'CheckOut', $id);
                flash('success', 'Household checked out.');
            } catch (PDOException $e) {
                db()->rollBack();
                flash('error', 'Could not check out the household due to a system error. Please try again.');
            }
        }
    }
    redirect('index.php?tab=' . $tab);
}

require_once __DIR__ . '/../../includes/header.php';

$tabs = ['disasters' => 'Disaster Records', 'centers' => 'Evacuation Centers', 'records' => 'Evacuation Records'];
?>
<div class="stagger space-y-5">
  <div><h2 class="text-lg font-semibold text-gray-800">Disaster & Evacuation</h2><p class="text-sm text-gray-400">Track disasters, evacuation centers, and household check-ins.</p></div>

  <div class="card p-2 flex gap-1 w-fit">
    <?php foreach ($tabs as $key => $label): ?>
      <a href="?tab=<?= $key ?>" class="px-4 py-2 rounded-lg text-sm font-medium <?= $tab === $key ? 'bg-brand-600 text-white' : 'text-gray-500 hover:bg-gray-100' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </div>

  <?php if ($tab === 'disasters'):
    $disasters = db()->query("SELECT * FROM disaster_records ORDER BY disaster_date DESC, id DESC LIMIT 100")->fetchAll();
  ?>
    <div class="flex justify-end">
      <?php if (userHasPermission('disasters.create')): ?><button onclick="openModal('dModal')" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Log Disaster</button><?php endif; ?>
    </div>
    <div class="card overflow-hidden">
      <?php if (!$disasters): ?>
        <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No disaster records yet.</p></div>
      <?php else: ?>
      <div class="overflow-x-auto"><table class="responsive-table">
        <thead><tr><th>Disaster #</th><th>Type</th><th>Affected Area</th><th>Families</th><th>Residents</th><th>Date</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($disasters as $d): ?>
          <tr>
            <td class="font-medium"><?= e($d['disaster_number']) ?></td>
            <td><?= e($d['disaster_type']) ?></td>
            <td><?= e($d['affected_area'] ?? '—') ?></td>
            <td><?= (int)$d['affected_families'] ?></td>
            <td><?= (int)$d['affected_residents'] ?></td>
            <td><?= e($d['disaster_date']) ?></td>
            <td><span class="badge <?= statusBadgeClass($d['status']) ?>"><?= e($d['status']) ?></span></td>
            <td>
              <div class="flex items-center gap-2">
                <?php if (userHasPermission('disasters.edit')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="disaster_status"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach (['Ongoing','Contained','Resolved'] as $s): ?><option value="<?= $s ?>" <?= $d['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
                  </select>
                </form>
                <?php endif; ?>
                <?php if (userHasPermission('disasters.delete')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="delete_disaster"><input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <button onclick="return confirmAction(event,{title:'Delete this disaster record?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>

    <div id="dModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
      <div class="card w-full max-w-lg p-6 anim-fade-up">
        <h3 class="font-semibold text-gray-800 mb-4">Log a Disaster</h3>
        <form method="POST" class="grid sm:grid-cols-2 gap-3">
          <?= csrfField() ?><input type="hidden" name="action" value="save_disaster">
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Disaster Type *</label><input required name="disaster_type" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Typhoon, Flood, Fire"></div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Date *</label><input required type="date" name="disaster_date" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Affected Area</label><input name="affected_area" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Affected Families</label><input type="number" min="0" name="affected_families" value="0" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Affected Residents</label><input type="number" min="0" name="affected_residents" value="0" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div class="sm:col-span-2"><label class="block text-xs font-medium text-gray-500 mb-1">Description</label><textarea name="description" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
          <div class="sm:col-span-2 flex justify-end gap-2 pt-2">
            <button type="button" onclick="closeModal('dModal')" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Save</button>
          </div>
        </form>
      </div>
    </div>

  <?php elseif ($tab === 'centers'):
    $centers = db()->query("SELECT ec.*, f.facility_name FROM evacuation_centers ec LEFT JOIN facilities f ON f.id = ec.facility_id ORDER BY ec.center_name")->fetchAll();
    $facilities = db()->query("SELECT id, facility_name FROM facilities WHERE status='Active' ORDER BY facility_name")->fetchAll();
  ?>
    <div class="flex justify-end">
      <?php if (userHasPermission('disasters.create')): ?><button onclick="openModal('cModal')" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Center</button><?php endif; ?>
    </div>
    <div class="card overflow-hidden">
      <?php if (!$centers): ?>
        <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No evacuation centers yet.</p></div>
      <?php else: ?>
      <div class="overflow-x-auto"><table class="responsive-table">
        <thead><tr><th>Center</th><th>Facility</th><th>Location</th><th>Occupancy</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($centers as $c): ?>
          <tr>
            <td class="font-medium"><?= e($c['center_name']) ?></td>
            <td><?= e($c['facility_name'] ?? '—') ?></td>
            <td><?= e($c['location'] ?? '—') ?></td>
            <td><?= (int)$c['current_occupants'] ?> / <?= (int)$c['maximum_capacity'] ?></td>
            <td><span class="badge <?= statusBadgeClass($c['status']) ?>"><?= e($c['status']) ?></span></td>
            <td>
              <div class="flex items-center gap-2">
                <?php if (userHasPermission('disasters.edit')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="center_status"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <select name="status" onchange="this.form.submit()" class="border rounded text-xs px-1 py-1">
                    <?php foreach (['Open','Closed','Full'] as $s): ?><option value="<?= $s ?>" <?= $c['status']===$s?'selected':'' ?>><?= $s ?></option><?php endforeach; ?>
                  </select>
                </form>
                <?php endif; ?>
                <?php if (userHasPermission('disasters.delete')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="delete_center"><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                  <button onclick="return confirmAction(event,{title:'Delete this evacuation center?',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-trash"></i></button>
                </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>

    <div id="cModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
      <div class="card w-full max-w-md p-6 anim-fade-up">
        <h3 class="font-semibold text-gray-800 mb-4">Add Evacuation Center</h3>
        <form method="POST" class="space-y-3">
          <?= csrfField() ?><input type="hidden" name="action" value="save_center">
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Center Name *</label><input required name="center_name" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Linked Facility</label>
            <select name="facility_id" class="w-full border rounded-lg px-3 py-2 text-sm">
              <option value="">— None —</option>
              <?php foreach ($facilities as $f): ?><option value="<?= (int)$f['id'] ?>"><?= e($f['facility_name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Location</label><input name="location" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Maximum Capacity</label><input type="number" min="0" name="maximum_capacity" value="0" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" onclick="closeModal('cModal')" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Save</button>
          </div>
        </form>
      </div>
    </div>

  <?php else:
    $records = db()->query(
      "SELECT er.*, ec.center_name, h.household_number, dr.disaster_type
       FROM evacuation_records er
       JOIN evacuation_centers ec ON ec.id = er.evacuation_center_id
       JOIN households h ON h.id = er.household_id
       LEFT JOIN disaster_records dr ON dr.id = er.disaster_id
       ORDER BY er.date_entered DESC LIMIT 100"
    )->fetchAll();
    $centersList = db()->query("SELECT id, center_name, maximum_capacity, current_occupants FROM evacuation_centers WHERE status = 'Open' ORDER BY center_name")->fetchAll();
    // Households already checked in somewhere are left out of the picker.
    $householdsList = db()->query("SELECT h.id, h.household_number FROM households h
        WHERE h.status='Active' AND NOT EXISTS (SELECT 1 FROM evacuation_records er WHERE er.household_id = h.id AND er.status='Active')
        ORDER BY h.household_number")->fetchAll();
    $disastersList = db()->query("SELECT id, disaster_number, disaster_type FROM disaster_records WHERE status='Ongoing' ORDER BY disaster_date DESC")->fetchAll();
  ?>
    <div class="flex justify-end">
      <?php if (userHasPermission('disasters.create')): ?><button onclick="openModal('rModal')" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Check In Household</button><?php endif; ?>
    </div>
    <div class="card overflow-hidden">
      <?php if (!$records): ?>
        <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No evacuation records yet.</p></div>
      <?php else: ?>
      <div class="overflow-x-auto"><table class="responsive-table">
        <thead><tr><th>Household</th><th>Center</th><th>Disaster</th><th>Members</th><th>Entered</th><th>Left</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($records as $r): ?>
          <tr>
            <td class="font-medium"><?= e($r['household_number']) ?></td>
            <td><?= e($r['center_name']) ?></td>
            <td><?= e($r['disaster_type'] ?? '—') ?></td>
            <td><?= (int)$r['family_members_count'] ?></td>
            <td><?= e($r['date_entered']) ?></td>
            <td><?= e($r['date_left'] ?? '—') ?></td>
            <td><span class="badge <?= statusBadgeClass($r['status']) ?>"><?= e($r['status']) ?></span></td>
            <td>
              <?php if ($r['status'] === 'Active' && userHasPermission('disasters.edit')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="check_out"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button onclick="return confirmAction(event,{title:'Check out this household?',confirmText:'Check Out'})" class="btn btn-secondary !py-1 !px-2 text-xs">Check Out</button>
                </form>
              <?php else: ?><span class="text-gray-300 text-xs">—</span><?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </div>

    <div id="rModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
      <div class="card w-full max-w-md p-6 anim-fade-up">
        <h3 class="font-semibold text-gray-800 mb-4">Check In Household</h3>
        <form method="POST" class="space-y-3">
          <?= csrfField() ?><input type="hidden" name="action" value="save_record">
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Evacuation Center *</label>
            <select required name="evacuation_center_id" class="w-full border rounded-lg px-3 py-2 text-sm">
              <option value="">Select center</option>
              <?php foreach ($centersList as $c): ?><option value="<?= (int)$c['id'] ?>"><?= e($c['center_name']) ?><?= (int)$c['maximum_capacity'] > 0 ? ' — ' . max(0, (int)$c['maximum_capacity'] - (int)$c['current_occupants']) . ' slot(s) left' : '' ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Household *</label>
            <select required name="household_id" class="w-full border rounded-lg px-3 py-2 text-sm">
              <option value="">Select household</option>
              <?php foreach ($householdsList as $h): ?><option value="<?= (int)$h['id'] ?>"><?= e($h['household_number']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Related Disaster</label>
            <select name="disaster_id" class="w-full border rounded-lg px-3 py-2 text-sm">
              <option value="">— None —</option>
              <?php foreach ($disastersList as $d): ?><option value="<?= (int)$d['id'] ?>"><?= e($d['disaster_number'].' - '.$d['disaster_type']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div><label class="block text-xs font-medium text-gray-500 mb-1">Family Members</label><input type="number" min="1" name="family_members_count" value="1" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
          <div class="flex justify-end gap-2 pt-2">
            <button type="button" onclick="closeModal('rModal')" class="btn btn-secondary">Cancel</button>
            <button type="submit" class="btn btn-primary">Check In</button>
          </div>
        </form>
      </div>
    </div>
  <?php endif; ?>
</div>
<script>
function openModal(id) { const m = document.getElementById(id); m.classList.remove('hidden'); m.classList.add('flex'); }
function closeModal(id) { const m = document.getElementById(id); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
