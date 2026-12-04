<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('events.view');
$pageTitle = 'Events';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');
    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'events.edit' : 'events.create');
        $data = [
            'title' => inputStr('title'),
            'venue' => inputStr('venue') ?: null,
            'event_date' => inputStr('event_date'),
            'start_time' => inputStr('start_time') ?: null,
            'description' => inputStr('description') ?: null,
        ];
        if ($data['title'] === '' || $data['event_date'] === '') {
            flash('error', 'Title and date are required.');
        } elseif (!isValidDate($data['event_date'])) {
            flash('error', 'Please enter a valid event date.');
        } elseif ($data['start_time'] !== null && !isValidTime($data['start_time'])) {
            flash('error', 'Please enter a valid start time.');
        } elseif (mb_strlen($data['title']) > 200) {
            flash('error', 'Title must be 200 characters or fewer.');
        } elseif ($id && !recordExists('events', $id)) {
            flash('error', 'That event no longer exists.');
        } elseif ($id) {
            db()->prepare("UPDATE events SET title=?, venue=?, event_date=?, start_time=?, description=? WHERE id=?")
                ->execute([...array_values($data), $id]);
            auditLog('Events', 'Update', $id);
            flash('success', 'Event updated.');
        } else {
            $code = generateUniqueCode('events', 'event_code', 'EVT', 4);
            try {
                db()->prepare("INSERT INTO events (event_code, title, venue, event_date, start_time, description, organizer_id, status) VALUES (?,?,?,?,?,?,?,'Upcoming')")
                    ->execute([$code, ...array_values($data), $_SESSION['user_id']]);
                auditLog('Events', 'Create', (int)db()->lastInsertId());
                flash('success', 'Event created.');
            } catch (PDOException $e) {
                flash('error', 'Could not save the event due to a system error. Please try again.');
            }
        }
    } elseif ($action === 'cancel') {
        requirePermission('events.delete');
        $id = inputInt('id');
        if (!recordExists('events', $id)) {
            flash('error', 'That event no longer exists.');
        } else {
            db()->prepare("UPDATE events SET status='Cancelled' WHERE id=?")->execute([$id]);
            auditLog('Events', 'Cancel', $id);
            flash('success', 'Event cancelled.');
        }
    }
    redirect('index.php');
}

$events = db()->query("SELECT * FROM events ORDER BY event_date DESC")->fetchAll();
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Events</h2><p class="text-sm text-gray-400">Manage community events shown on the public site.</p></div>
    <?php if (userHasPermission('events.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> Add Event</button>
    <?php endif; ?>
  </div>
  <div class="card overflow-hidden">
    <?php if (!$events): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-calendar text-3xl mb-3"></i><p>No events yet.</p></div>
    <?php else: ?>
    <div class="overflow-x-auto"><table class="responsive-table">
      <thead><tr><th>Title</th><th>Date</th><th>Venue</th><th>Status</th><th>Actions</th></tr></thead>
      <tbody>
      <?php foreach ($events as $ev): ?>
        <tr>
          <td class="font-medium"><?= e($ev['title']) ?></td>
          <td><?= date('M d, Y', strtotime($ev['event_date'])) ?></td>
          <td><?= e($ev['venue'] ?? '—') ?></td>
          <td><span class="badge <?= statusBadgeClass($ev['status']) ?>"><?= e($ev['status']) ?></span></td>
          <td>
            <div class="flex gap-2">
              <?php if (userHasPermission('events.edit')): ?>
                <button onclick="openModal(<?= e(jsonAttr($ev)) ?>)" class="text-brand-600 hover:text-brand-800"><i class="fa-solid fa-pen"></i></button>
              <?php endif; ?>
              <?php if ($ev['status'] === 'Upcoming' && userHasPermission('events.delete')): ?>
                <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$ev['id'] ?>">
                  <button type="submit" onclick="return confirmAction(event,{title:'Cancel this event?',danger:true,confirmText:'Cancel Event'})" class="text-red-500 hover:text-red-700"><i class="fa-solid fa-ban"></i></button>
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
</div>
<div id="evModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-md p-6 anim-fade-up">
    <h3 class="font-semibold text-gray-800 mb-4" id="evModalTitle">Add Event</h3>
    <form method="POST" class="space-y-3">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="e_id">
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Title *</label><input required name="title" id="e_title" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Date *</label><input required type="date" name="event_date" id="e_date" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
        <div><label class="block text-xs font-medium text-gray-500 mb-1">Time</label><input type="time" name="start_time" id="e_time" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Venue</label><input name="venue" id="e_venue" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Description</label><textarea name="description" id="e_desc" rows="3" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save</button>
      </div>
    </form>
  </div>
</div>
<script>
function openModal(data) {
  document.getElementById('evModalTitle').textContent = data ? 'Edit Event' : 'Add Event';
  document.getElementById('e_id').value = data ? data.id : '';
  document.getElementById('e_title').value = data ? data.title : '';
  document.getElementById('e_date').value = data ? data.event_date : '';
  document.getElementById('e_time').value = data ? (data.start_time || '') : '';
  document.getElementById('e_venue').value = data ? (data.venue || '') : '';
  document.getElementById('e_desc').value = data ? (data.description || '') : '';
  const m = document.getElementById('evModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('evModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
