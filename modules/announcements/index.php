<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/bootstrap.php';
requirePermission('announcements.view');
$pageTitle = 'Announcements';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrfVerify();
    $action = inputStr('action');

    if ($action === 'save') {
        $id = inputInt('id');
        requirePermission($id ? 'announcements.edit' : 'announcements.create');
        $data = [
            'title' => inputStr('title'),
            'category' => inputStr('category') ?: null,
            'content' => inputStr('content'),
            'expiration_date' => inputStr('expiration_date') ?: null,
        ];
        $existing = $id ? db()->prepare("SELECT image FROM announcements WHERE id=?") : null;
        if ($existing) { $existing->execute([$id]); $existing = $existing->fetch(); }

        $removeImage = inputStr('remove_image') === '1';
        $newImagePath = null;
        $uploadError = null;
        if (!empty($_FILES['image']['name'])) {
            try {
                $newImagePath = secureUpload($_FILES['image'], UPLOAD_PROFILE_IMAGE_TYPES, 'announcements', 5 * 1024 * 1024);
            } catch (UploadRejected $e) {
                $uploadError = $e->getMessage();
            }
        }

        $validationError = null;
        if ($data['title'] === '' || $data['content'] === '') {
            $validationError = 'Title and content are required.';
        } elseif (mb_strlen($data['title']) > 200 || ($data['category'] !== null && mb_strlen($data['category']) > 100)) {
            $validationError = 'Title must be 200 characters or fewer and category 100 or fewer.';
        } elseif ($data['expiration_date'] !== null && !isValidDate($data['expiration_date'])) {
            $validationError = 'Please enter a valid expiration date.';
        } elseif ($uploadError) {
            $validationError = $uploadError;
        } elseif ($id && !recordExists('announcements', $id)) {
            $validationError = 'That announcement no longer exists.';
        }

        if ($validationError !== null) {
            // Never leave a freshly uploaded file orphaned on disk when the save is rejected.
            if ($newImagePath) deleteUpload($newImagePath);
            flash('error', $validationError);
        } elseif ($id) {
            $data['image'] = $newImagePath ?: ($removeImage ? null : ($existing['image'] ?? null));
            db()->prepare("UPDATE announcements SET title=?, category=?, content=?, expiration_date=?, image=? WHERE id=?")
                ->execute([...array_values($data), $id]);
            // Remove the replaced image only after the row points at the new one.
            if (($newImagePath || $removeImage) && !empty($existing['image'])) {
                deleteUpload($existing['image']);
            }
            auditLog('Announcements', 'Update', $id, null, $data);
            flash('success', 'Announcement updated.');
        } else {
            $data['image'] = $newImagePath;
            db()->prepare("INSERT INTO announcements (title, category, content, expiration_date, image, author_id, status) VALUES (?,?,?,?,?,?, 'Draft')")
                ->execute([...array_values($data), $_SESSION['user_id']]);
            auditLog('Announcements', 'Create', (int)db()->lastInsertId(), null, $data);
            flash('success', 'Announcement saved as draft.');
        }
    } elseif (in_array($action, ['publish', 'unpublish', 'delete'], true)) {
        requirePermission($action === 'delete' ? 'announcements.delete' : 'announcements.edit');
        $id = inputInt('id');
        if (!recordExists('announcements', $id)) {
            flash('error', 'That announcement no longer exists.');
        } else {
            if ($action === 'publish') {
                db()->prepare("UPDATE announcements SET status='Published', published_at=NOW() WHERE id=?")->execute([$id]);
                flash('success', 'Announcement published.');
            } elseif ($action === 'unpublish') {
                db()->prepare("UPDATE announcements SET status='Unpublished' WHERE id=?")->execute([$id]);
                flash('success', 'Announcement unpublished.');
            } else {
                $img = db()->prepare("SELECT image FROM announcements WHERE id=?");
                $img->execute([$id]);
                $img = $img->fetchColumn();
                db()->prepare("DELETE FROM announcements WHERE id=?")->execute([$id]);
                if ($img) deleteUpload($img);
                flash('success', 'Announcement deleted.');
            }
            auditLog('Announcements', ucfirst($action), $id);
        }
    }
    redirect('index.php');
}

$rows = db()->query("SELECT a.*, u.full_name author FROM announcements a LEFT JOIN users u ON u.id=a.author_id ORDER BY a.created_at DESC")->fetchAll();
require_once __DIR__ . '/../../includes/header.php';
?>
<div class="stagger space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div><h2 class="text-lg font-semibold text-gray-800">Announcements</h2><p class="text-sm text-gray-400">Publish barangay news for the public landing page.</p></div>
    <?php if (userHasPermission('announcements.create')): ?>
      <button onclick="openModal()" class="btn btn-primary"><i class="fa-solid fa-plus"></i> New Announcement</button>
    <?php endif; ?>
  </div>

  <div class="card overflow-hidden">
    <?php if (!$rows): ?>
      <div class="p-10 text-center text-gray-400"><i class="fa-regular fa-folder-open text-3xl mb-3"></i><p>No announcements yet.</p></div>
    <?php else: ?>
      <div class="overflow-x-auto">
      <table class="responsive-table">
        <thead><tr><th>Title</th><th>Category</th><th>Author</th><th>Status</th><th>Created</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $a): ?>
          <?php
            // Displayed status only: a 'Published' row whose expiration_date has
            // passed is already excluded from the public landing page query (see
            // index.php), but the stored `status` column is never mutated to
            // reflect that automatically. Without this, admins see "Published"
            // in this table while the item is invisible on the live site with
            // no indication why. Compute what the public actually sees instead.
            $isLapsed = $a['status'] === 'Published' && !empty($a['expiration_date']) && $a['expiration_date'] < date('Y-m-d');
            $displayStatus = $isLapsed ? 'Expired' : $a['status'];
          ?>
          <tr>
            <td class="font-medium"><?= e($a['title']) ?></td>
            <td><?= e($a['category'] ?? '—') ?></td>
            <td><?= e($a['author'] ?? '—') ?></td>
            <td>
              <span class="badge <?= statusBadgeClass($displayStatus) ?>"><?= e($displayStatus) ?></span>
              <?php if ($isLapsed): ?>
                <span class="text-[11px] text-gray-400 block mt-0.5">Expired <?= date('M d, Y', strtotime($a['expiration_date'])) ?> — hidden from public site</span>
              <?php endif; ?>
            </td>
            <td class="text-gray-400"><?= date('M d, Y', strtotime($a['created_at'])) ?></td>
            <td>
              <div class="flex items-center gap-2">
                <?php if (userHasPermission('announcements.edit')): ?>
                  <button onclick="openModal(<?= e(jsonAttr($a)) ?>)" class="text-brand-600 hover:text-brand-800" title="Edit"><i class="fa-solid fa-pen"></i></button>
                  <?php if ($a['status'] !== 'Published'): ?>
                    <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                      <button type="submit" onclick="return confirmAction(event,{title:'Publish this announcement?',icon:'question',confirmText:'Publish'})" class="text-emerald-600 hover:text-emerald-800" title="Publish"><i class="fa-solid fa-bullhorn"></i></button>
                    </form>
                  <?php else: ?>
                    <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="unpublish"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                      <button type="submit" onclick="return confirmAction(event,{title:'Unpublish this announcement?',confirmText:'Unpublish'})" class="text-gray-500 hover:text-gray-700" title="Unpublish"><i class="fa-solid fa-eye-slash"></i></button>
                    </form>
                  <?php endif; ?>
                <?php endif; ?>
                <?php if (userHasPermission('announcements.delete')): ?>
                  <form method="POST" class="inline"><?= csrfField() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
                    <button type="submit" onclick="return confirmAction(event,{title:'Permanently delete this announcement?',text:'This action cannot be undone.',danger:true,confirmText:'Delete'})" class="text-red-500 hover:text-red-700" title="Delete"><i class="fa-solid fa-trash"></i></button>
                  </form>
                <?php endif; ?>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      </div>
    <?php endif; ?>
  </div>
</div>

<div id="annModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
  <div class="card w-full max-w-lg p-6 anim-fade-up max-h-[90vh] overflow-y-auto">
    <h3 class="font-semibold text-gray-800 mb-4" id="annModalTitle">New Announcement</h3>
    <form method="POST" enctype="multipart/form-data" class="space-y-3" id="annForm">
      <?= csrfField() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="a_id"><input type="hidden" name="remove_image" id="a_remove_image" value="0">
      <div>
        <label class="block text-xs font-medium text-gray-500 mb-1">Image</label>
        <div class="flex items-center gap-3">
          <div class="w-20 h-20 rounded-lg bg-gray-100 border border-gray-200 flex items-center justify-center overflow-hidden shrink-0">
            <img id="a_image_preview" src="" alt="" class="w-full h-full object-cover hidden">
            <i id="a_image_placeholder" class="fa-regular fa-image text-2xl text-gray-300"></i>
          </div>
          <div class="flex-1 flex flex-wrap items-center gap-2">
            <label class="btn btn-secondary cursor-pointer text-xs">
              <i class="fa-solid fa-upload"></i> Choose Image
              <input type="file" name="image" id="a_image_input" accept=".jpg,.jpeg,.png,.webp" class="hidden" onchange="previewAnnImage(this)">
            </label>
            <button type="button" id="a_image_remove_btn" onclick="clearAnnImage()" class="text-xs text-red-500 hover:text-red-700 hidden">Remove</button>
          </div>
        </div>
        <p class="text-[11px] text-gray-400 mt-1">Shown on the public landing page. JPG, PNG, or WebP, up to 5MB.</p>
      </div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Title *</label><input required name="title" id="a_title" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Category</label><input name="category" id="a_category" class="w-full border rounded-lg px-3 py-2 text-sm" placeholder="e.g. Health, Advisory"></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Content *</label><textarea required name="content" id="a_content" rows="5" class="w-full border rounded-lg px-3 py-2 text-sm"></textarea></div>
      <div><label class="block text-xs font-medium text-gray-500 mb-1">Expiration Date</label><input type="date" name="expiration_date" id="a_expiration" class="w-full border rounded-lg px-3 py-2 text-sm"></div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal()" class="btn btn-secondary">Cancel</button>
        <button type="submit" class="btn btn-primary">Save as Draft</button>
      </div>
    </form>
  </div>
</div>
<script>
function previewAnnImage(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  document.getElementById('a_remove_image').value = '0';
  const reader = new FileReader();
  reader.onload = e => {
    const img = document.getElementById('a_image_preview');
    img.src = e.target.result;
    img.classList.remove('hidden');
    document.getElementById('a_image_placeholder').classList.add('hidden');
    document.getElementById('a_image_remove_btn').classList.remove('hidden');
  };
  reader.readAsDataURL(file);
}
function clearAnnImage() {
  document.getElementById('a_image_input').value = '';
  document.getElementById('a_remove_image').value = '1';
  document.getElementById('a_image_preview').classList.add('hidden');
  document.getElementById('a_image_preview').src = '';
  document.getElementById('a_image_placeholder').classList.remove('hidden');
  document.getElementById('a_image_remove_btn').classList.add('hidden');
}
function openModal(data) {
  document.getElementById('annModalTitle').textContent = data ? 'Edit Announcement' : 'New Announcement';
  document.getElementById('a_id').value = data ? data.id : '';
  document.getElementById('a_title').value = data ? data.title : '';
  document.getElementById('a_category').value = data ? (data.category || '') : '';
  document.getElementById('a_content').value = data ? data.content : '';
  document.getElementById('a_expiration').value = data ? (data.expiration_date || '') : '';
  document.getElementById('a_image_input').value = '';
  document.getElementById('a_remove_image').value = '0';
  const preview = document.getElementById('a_image_preview');
  const placeholder = document.getElementById('a_image_placeholder');
  const removeBtn = document.getElementById('a_image_remove_btn');
  if (data && data.image) {
    preview.src = window.APP_BASE_URL + '/' + data.image;
    preview.classList.remove('hidden');
    placeholder.classList.add('hidden');
    removeBtn.classList.remove('hidden');
  } else {
    preview.classList.add('hidden');
    preview.src = '';
    placeholder.classList.remove('hidden');
    removeBtn.classList.add('hidden');
  }
  const m = document.getElementById('annModal'); m.classList.remove('hidden'); m.classList.add('flex');
}
function closeModal() { const m = document.getElementById('annModal'); m.classList.add('hidden'); m.classList.remove('flex'); }
</script>
<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
